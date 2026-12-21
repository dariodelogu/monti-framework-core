<?php
    namespace App\System\Router;

    class Route {
		/**
		 * @var array $methods The HTTP methods supported by the route.
		 */
		private array $methods;

		/**
		 * @var string $path The path of the route.
		 */
		private string $path;

		/**
		 * @var callable|string $handler The handler for the route.
		 */
		private $handler;

		/**
		 * @var string|null $name The name of the route.
		 */
		private ?string $name = null;

		/**
		 * @var array $middlewares The list of middlewares applied to the route, each one is ["class" => string, "parameters" => array].
		 */
		private array $middlewares = [];

		/**
		 * @var RouteGroup|null $group The route group the route belongs to.
		 */
		private ?RouteGroup $group = null;

		/**
		 * @var string|null $namespace The namespace of the route.
		 */
		private ?string $namespace = null;

		/**
		 * @var array $params The parameters for the route.
		 */
		private array $params = [];

		/**
		 * @var bool $has_language Whether the URL can take the language prefix.
		 */
		private bool $has_language = true;

		/**
		 * @var string $registration_language The language active when the route was registered, the one of its translated path.
		 */
		private string $registration_language;

		/**
		 * Constructor for the Route class.
		 *
		 * @param array $methods The HTTP methods supported by the route.
		 * @param string $path The path of the route.
		 * @param callable|string $handler The handler for the route.
		 */
		public function __construct(array $methods, string $path, $handler) {
			$this->methods = $methods;
			$this->path = $path;
			$this->handler = $handler;
			$this->registration_language = \App\System\Translation\Language::get();
		}

		/**
		 * Get the HTTP methods supported by the route.
		 *
		 * @return array The HTTP methods supported by the route.
		 */
		public function getMethods() {
			return $this->methods;
		}

		/**
		 * Get the handler for the route.
		 *
		 * @return callable|string The handler for the route.
		 */
		public function getHandler() {
			return $this->handler;
		}

		/**
		 * Set the name of the route.
		 *
		 * @param string $name The name of the route.
		 * @return self The current Route instance.
		 */
		public function name(string $name): self {
			$this->name = $name;
			return $this;
		}

		/**
		 * Excludes the route from the language prefix.
		 *
		 * @return self
		 */
		public function withoutLanguage(): self {
			$this->has_language = false;
			return $this;
		}

		/**
		 * Whether neither the route nor its groups exclude the language prefix.
		 *
		 * @return bool
		 */
		public function usesLanguage(): bool {
			if(!$this->has_language) {
				return false;
			}
			$group = $this->group;
			while($group) {
				if(!$group->usesLanguage()) {
					return false;
				}
				$group = $group->getParent();
			}
			return true;
		}

		/**
		 * Adds a middleware. The arguments are passed to its constructor, string keys as named arguments.
		 *
		 * @param string $middleware The middleware class.
		 * @param mixed ...$arguments The constructor arguments.
		 * @return self
		 */
		public function middleware(string $middleware, mixed ...$arguments) {
			$this->middlewares[] = [
				"class" => $middleware,
				"parameters" => $arguments
			];
			return $this;
		}

		/**
		 * Merge the middlewares from a route group.
		 *
		 * @param RouteGroup $group The route group to merge middlewares from.
		 */
		public function mergeGroupMiddlewares(RouteGroup $group): void {
			$this->middlewares = array_merge($group->getMiddlewares(), $this->middlewares);
		}

		/**
		 * Get the list of middlewares applied to the route.
		 *
		 * @return array The list of middlewares, each one is ["class" => string, "parameters" => array].
		 */
		public function getMiddlewares() {
			return $this->middlewares;
		}

		/**
		 * Set the namespace for the route.
		 *
		 * @param string|null $namespace The namespace to set.
		 * @return self The current Route instance.
		 */
		public function namespace(?string $namespace) {
			$this->namespace = $namespace;
			return $this;
		}

		/**
		 * Get the namespace of the route.
		 *
		 * @return string|null The namespace of the route.
		 */
		public function getNamespace() {
			return $this->namespace;
		}

		/**
		 * Get the name of the route.
		 *
		 * @return string|null The name of the route.
		 */
		public function getName() {
			return $this->name;
		}

		/**
		 * Set the route group the route belongs to.
		 *
		 * @param RouteGroup $group The route group to set.
		 */
		public function setGroup(RouteGroup $group) {
			$this->group = $group;
		}

		/**
		 * Get the route group the route belongs to.
		 *
		 * @return RouteGroup|null The route group the route belongs to.
		 */
		public function getGroup() {
			return $this->group;
		}

		/**
		 * Set the path of the route.
		 *
		 * @param string $path The path to set.
		 */
		public function setPath(string $path) {
			$this->path = $path;
		}

		/**
		 * Get the path of the route.
		 *
		 * @return string The path of the route.
		 */
		public function getPath() {
			return $this->path;
		}

		/**
		 * Set the parameters for the route.
		 *
		 * @param array $params The parameters to set.
		 */
		public function setParams(array $params) {
			$this->params = $params;
		}

		/**
		 * Get the parameters for the route.
		 *
		 * @return array The parameters for the route.
		 */
		public function getParams() {
			return $this->params;
		}

		/**
		 * Generate the URL for the route.
		 *
		 * @param string|null $language The language code of the prefix, the active one by default.
		 * @return string The generated URL.
		 * @throws \RuntimeException If a required parameter is missing.
		 */
		public function toUrl(?string $language = null) {
			$usedParams = [];
			$params = $this->getParams();
			$placeholders = [];

			//every placeholder becomes a token: its regex can contain brackets and braces
			$path = preg_replace_callback('/\{\s*([a-zA-Z_][a-zA-Z0-9_-]*)\s*(?::([^{}]*(?:\{(?:[^{}]*)\}[^{}]*)*))?\}/', function($matches) use (&$placeholders) {
				$placeholders[] = $matches[1];
				return "\x00" . (count($placeholders) - 1) . "\x00";
			}, $this->getPath());

			//optional segments, from the innermost: kept only when all their params are given
			//every pass removes at least one segment: the brackets limit the passes
			$max_passes = substr_count($path, "[");
			for($pass = 0; $pass < $max_passes; $pass++) {
				$path = preg_replace_callback('/\[([^\[\]]*)\]/', function($matches) use ($params, $placeholders) {
					preg_match_all('/\x00(\d+)\x00/', $matches[1], $tokens);
					if(empty($tokens[1])) {
						return "";
					}
					foreach($tokens[1] as $index) {
						if(!isset($params[$placeholders[$index]])) {
							return "";
						}
					}
					return $matches[1];
				}, $path, -1, $replaced_segments);
				if($replaced_segments === 0) {
					break;
				}
			}

			//the tokens left are required or given
			$path = preg_replace_callback('/\x00(\d+)\x00/', function($matches) use ($params, $placeholders, &$usedParams) {
				$key = $placeholders[$matches[1]];
				if(!isset($params[$key])) {
					throw new \RuntimeException("Required parameter '" . $key . "' is missing for route " . $this->name . ".");
				}
				$usedParams[] = $key;
				return rawurlencode($params[$key]);
			}, $path);

			//Extra parameters to query string
			$extraParams = array_diff_key($params, array_flip($usedParams));
			if(!empty($extraParams)) {
				$path .= '?' . http_build_query($extraParams);
			}

			if($this->usesLanguage()) {
				$path = \App\System\Translation\Language::localizePath($path, $language);
			}

			return $path;
		}

		/**
		 * URL of the route in another language, with the same name and params.
		 * Route paths can be translated, so the routes are registered again in a temporary Router.
		 *
		 * @param string $language The language code.
		 * @return string|null The URL, null if the route doesn't exist in that language or has no name.
		 */
		public function toUrlUsingLang(string $language): ?string {
			//the path is already in the requested language
			if($language === $this->registration_language) {
				return $this->toUrl($language);
			}

			//without a name the translated route can't be found
			if($this->name === null) {
				return null;
			}

			$original_router = Router::$instance;
			$original_language = \Language::get();
			$url = null;

			try {
				Router::$instance = new Router();
				\Language::set($language, true);

				include(\App\System\Project::mainRoutesPath());
				$project_routes = \App\System\Project::projectRoutesPath();
				if(file_exists($project_routes)) {
					include $project_routes;
				}
				foreach(\App\System\Project::get()->getModules() as $fqcn) {
					(new $fqcn())->load_routes();
				}

				try {
					$url = Router::$instance->urlFor($this->name, $this->params);
				}
				catch(\Exception) {}
			}
			finally {
				//restored also if the registration of the routes fails
				Router::$instance = $original_router;
				\Language::set($original_language, true);
			}

			return $url;
		}
	}