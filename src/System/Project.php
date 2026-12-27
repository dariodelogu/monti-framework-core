<?php
	namespace App\System;

	class Project {

		/**
		 * @var        Project|null  Current project
		 */
		public static $instance = null;
		/**
		 * @var        array  Controller class names by module name
		 */
		public static array $modules = [];

		private static ?string $rootPath = null;

		/**
		 * @var        string  Name from config/app.php
		 */
		public readonly string $name;
		/**
		 * @var        string  Description from config/app.php
		 */
		public readonly string $description;

		/**
		 * Reads name and description from config/app.php.
		 */
		public function __construct() {
			$app_conf = \App\System\Config::get(root_path("config/app.php"), "", []);
			$this->name = $app_conf["name"] ?? "";
			$this->description = $app_conf["description"] ?? "";
		}

		/**
		 * Get the current project.
		 *
		 * @return     null|\App\System\Project
		 */
		public static function get(): Project {
			if(self::$instance === null) {
				self::$instance = new static();
			}
			return self::$instance;
		}

		/**
		 * Set the project's root path.
		 *
		 * This package is installed as a Composer dependency, so it has no reliable way to find the consuming project's root on its own. The entry point (public/index.php) is expected to call this, once, before anything that resolves paths (root_path(), public_path(), config(), ...) is used.
		 *
		 * @param      string  $path  The project's root path.
		 *
		 * @return     void
		 */
		public static function setRootPath(string $path): void {
			self::$rootPath = get_absolute_path($path);
		}

		/**
		 * Get the project's root path.
		 *
		 * @throws     \Exception  If the root path hasn't been set yet via setRootPath()
		 *
		 * @return     string
		 */
		public static function getRootPath(): string {
			if(self::$rootPath === null) {
				throw new \Exception("Project root path has not been set. Call Project::setRootPath() before resolving any path.");
			}
			return self::$rootPath;
		}

		/**
		 * Bootstraps the whole application: environment, error handling, session,
		 * modules, the project's own boot hook, routing and dispatch.
		 *
		 * @return     void
		 */
		public static function init(): void {
			self::bootstrap();
			//without it the links in the emails would be built with the Host header chosen by the client
			if(!\App\System\Domain::isConfigured()) {
				throw new \RuntimeException("APP_URL is not set in the .env file. Set the address of the site, for example APP_URL=https://www.example.com");
			}
			self::run();
		}

		/**
		 * Prepares the application without handling any request: environment, error handling,
		 * database connection, modules and the project's own boot hook.
		 * Used directly by non-HTTP entry points (e.g. the CLI).
		 *
		 * @return     void
		 */
		public static function bootstrap(): void {
			$env = parse_ini_file(root_path(".env"));
			//also the quoted "false" turns the testing mode off
			$env["TESTING"] = filter_var($env["TESTING"] ?? false, FILTER_VALIDATE_BOOLEAN);
			if($env["TESTING"]) {
				ini_set('display_errors', 1);
				ini_set('display_startup_errors', 1);
				error_reporting(E_ALL);
			}

			//ensures that vardumper also works with ajax requests and adds a reference to the file that calls it
			\Symfony\Component\VarDumper\VarDumper::setHandler(function(...$vars) {
				static $initialized = false;

				if(!$initialized && PHP_SAPI !== 'cli') {
					header("Content-Type: text/html; charset=utf-8");
					$initialized = true;
				}

				$cloner = new \Symfony\Component\VarDumper\Cloner\VarCloner();
				$dumper = PHP_SAPI === 'cli'
					? new \Symfony\Component\VarDumper\Dumper\CliDumper()
					: new \Symfony\Component\VarDumper\Dumper\HtmlDumper();

				$trace = debug_backtrace();
				$trace = array_filter($trace, fn($item) => !strpos(($item["file"] ?? ""), "var-dumper"));
				$item = reset($trace) ?? [
					"file" => "",
					"line" => ""
				];
				$output = '';
				$first_line = true;

				$dumper->dump(
					$cloner->cloneVar($vars[0]),
					function(string $line, int $depth) use (&$output, $item, &$first_line): void {
						if($first_line) {
							$line .= " " . $item["file"] . ":" . $item["line"];
							$first_line = false;
						}
						if($depth > -1) {
							$output .= str_repeat('  ', $depth) . $line . "\r\n";
						}
						$first_line = $depth < 0;
					}
				);
				echo $output;
			});

			// create a log channel
			$log = new \Monolog\Logger('app');
			$log->pushHandler(new \Monolog\Handler\StreamHandler(root_path('logs/app.log'), \Monolog\Level::Warning));

			$whoops = new \Whoops\Run;
			if(PHP_SAPI === 'cli') {
				$whoops->pushHandler(new \Whoops\Handler\PlainTextHandler);
			}
			else if($env["TESTING"]) {
				$whoops->pushHandler(new \Whoops\Handler\PrettyPageHandler);
			}
			else {
				//visitors must not see code, queries or session data: the details go only to the log
				ini_set('display_errors', 0);
				$whoops->pushHandler(new \Whoops\Handler\CallbackHandler(function() {
					//error page of the site; plain text if the page itself can't be shown
					try {
						abort(500);
					}
					catch(\Throwable $error) {
						echo "500 - Internal Server Error";
					}
					return \Whoops\Handler\Handler::QUIT;
				}));
			}
			$whoops->pushHandler(new \Whoops\Handler\CallbackHandler(function ($exception, $inspector, $run) use ($log) {
				$log->error(ExceptionLog::message($exception), [
					'file' => $exception->getFile(),
					'line' => $exception->getLine(),
					'trace' => ExceptionLog::trace($exception),
				]);
			}));
			$whoops->register();

			$env = array_merge($_SERVER, $env);
			\App\System\Env::setFromArray($env);

			class_alias(\App\System\Session::class, "Session");
			class_alias(\App\System\Document\Document::class, "Document");
			class_alias(\App\System\Database::class, "DB");
			class_alias(\App\System\Translation\Language::class, "Language");
			class_alias(\App\System\Domain::class, "Domain");
			class_alias(\App\System\Project::class, "Project");

			//a connection is opened only when it is used
			foreach(config("connections", []) as $connection_name => $connection_config) {
				\App\System\Database::addConnection($connection_config, $connection_name);
			}

			if(PHP_SAPI !== 'cli') {
				\App\System\Session::start();
			}

			//init modules
			self::initPackages();

			//project view paths are registered last so they take precedence over module defaults
			\App\System\MVC\View\View::initSourcePaths();
			\App\System\Translation\Language::init();

			//boot project
			self::boot();
		}

		/**
		 * Registers the routes, dispatches the current HTTP request and cleans the session flash data.
		 * Requires bootstrap() to have been called.
		 *
		 * @return     void
		 */
		public static function run(): void {
			//shared framework routes, shipped with this package
			include(self::mainRoutesPath());

			//project-specific routes
			$project_routes = self::projectRoutesPath();
			if(file_exists($project_routes)) {
				include $project_routes;
			}

			\App\System\Events\Manager::getEvent("router.onRouteHandled")->addListener(function($route, $response) {
				//a redirect isn't a page the user actually saw
				if($response instanceof \App\System\Http\RedirectResponse) {
					return;
				}
				\App\System\Session::push_history($route);
			});

			\App\System\Events\Manager::getEvent("system.onBooted")->dispatch();

			abort_if(!\App\System\Router\CSRFVerifier::get()->validateRequest(\App\System\Http\ServerRequest::get()), 403);
			\App\System\Router\Router::start();

			\App\System\Session::delete("messages");
			\App\System\Session::delete("inputs");
		}

		/**
		 * Initializes the installed modules, calling init() on their providers listed in cache/providers.php.
		 *
		 * A module declares its providers in its composer.json:
		 * ```json
		 * "extra": {
		 *     "monti-framework": {
		 *         "providers": [
		 *             "App\\Modules\\Admin\\Bootstrap"
		 *         ]
		 *     }
		 * }
		 * ```
		 *
		 * The project generates cache/providers.php with this script in its composer.json:
		 * ```json
		 * "scripts": {
		 *     "post-autoload-dump": [
		 *         "App\\System\\Composer\\DiscoveryScript::postAutoloadDump"
		 *     ]
		 * }
		 * ```
		 *
		 * Example of provider:
		 * ```php
		 * namespace App\Modules\Admin;
		 *
		 * class Bootstrap {
		 *     public function init() {
		 *         ...
		 *     }
		 * }
		 * ```
		 */
		public static function initPackages() {
			$cachePath = root_path('cache/providers.php');

			if(!is_file($cachePath)) {
				return false;
			}

			$classes = include $cachePath;

			foreach ($classes as $class) {
				$instance = new $class();
				$instance->init();
			}
		}

		/**
		 * Executes the project boot file if exists
		 */
		public static function boot() {
			$boot_file = root_path("src/boot.php");
			if(file_exists($boot_file)) {
				include $boot_file;
			}
		}

		/**
		 * Get the available languages for the project.
		 *
		 * @return array The codes of the available languages.
		 */
		public function getLanguages() {
			//declared as code => locale
			return array_keys(config("app.languages.available", [
				"en" => "en_US"
			]));
		}

		/**
		 * Check if the project supports a specific language.
		 *
		 * @param string $lang The language code to check (e.g., "en", "it").
		 * @return bool True if the language is supported, false otherwise.
		 */
		public function hasLanguage(string $lang) {
			return in_array($lang, $this->getLanguages());
		}

		/**
		 * Get the default language for the project.
		 *
		 * @return string The code of the default language.
		 */
		public function getDefaultLanguage() {
			//declared as code => locale
			return array_key_first(config("app.languages.default", [
				"en" => "en_US"
			]));
		}

		/**
		 * Get the project active modules
		 *
		 * @return \Illuminate\Support\Collection Module fully qualified class names, keyed by module name.
		 */
		public function getModules() {
			return collect(self::$modules);
		}

		/**
		 * Get if a project has a module
		 *
		 * @param string $module       The module to check for
		 * @return boolean			   True if the project has the module, false otherwise.
		 */
		public function hasModule(string $module) {
			return isset(self::$modules[$module]);
		}

		/**
		 * @param      string  $name  Module name
		 * @param      string  $fqcn  Class of its controller
		 */
		public static function pushModule(string $name, string $fqcn) {
			self::$modules[$name] = $fqcn;
		}

		/**
		 * Path to the framework's own shared routes.php, included once at boot.
		 *
		 * @return string
		 */
		public static function mainRoutesPath(): string {
			return __DIR__ . "/../routes.php";
		}

		/**
		 * Path to the project's own routes.php, if it has one.
		 *
		 * @return string
		 */
		public static function projectRoutesPath(): string {
			return root_path("src/routes.php");
		}
	}