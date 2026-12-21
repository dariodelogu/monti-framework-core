<?php
	namespace App\System\Router;

	use FastRoute\RouteCollector;
	use FastRoute\Dispatcher;
	use function FastRoute\simpleDispatcher;

	use Laminas\Diactoros\Response;
	use Laminas\Diactoros\ServerRequestFactory;
	use Psr\Http\Message\ServerRequestInterface;
	use Psr\Http\Message\ResponseInterface;
	use Psr\Http\Server\RequestHandlerInterface;
	use App\System\Translation\Language;

	class Router implements RequestHandlerInterface {
		/**
		 * @var array $routes The list of registered routes.
		 */
		private array $routes = [];

		/**
		 * @var array $groups The list of route groups.
		 */
		private array $groups = [];

		/**
		 * @var Dispatcher $dispatcher The FastRoute dispatcher instance.
		 */
		private Dispatcher $dispatcher;

		/**
		 * @var Router|null $instance The singleton instance of the Router.
		 */
		public static $instance = null;

		/**
		 * Get or create the singleton instance of the Router.
		 *
		 * @return Router The singleton instance of the Router.
		 */
		public static function instance() {
			if (self::$instance === null || !(self::$instance instanceof \App\System\Router\Router)) {
				self::$instance = new \App\System\Router\Router();
			}
			return self::$instance;
		}

		/**
		 * Start the router, build the dispatcher, and handle the request.
		 */
		public static function start() {
			self::instance()->buildDispatcher();

			// Create PSR-7 request using Laminas Diactoros
			$response = self::instance()->handle(\App\System\Http\ServerRequest::get());

			// Emit the response
			http_response_code($response->getStatusCode());
			foreach ($response->getHeaders() as $name => $values) {
				foreach ($values as $value) {
					header("$name: $value", false);
				}
			}
			echo $response->getBody();
		}

		/**
		 * Add a GET route.
		 *
		 * @param string $path The route path.
		 * @param callable|string $handler The route handler.
		 * @return Route The created route instance.
		 */
		public function get(string $path, $handler): Route {
			return $this->add("GET", $path, $handler);
		}

		/**
		 * Add a POST route.
		 *
		 * @param string $path The route path.
		 * @param callable|string $handler The route handler.
		 * @return Route The created route instance.
		 */
		public function post(string $path, $handler): Route {
			return $this->add("POST", $path, $handler);
		}

		/**
		 * Add a PATCH route.
		 *
		 * @param string $path The route path.
		 * @param callable|string $handler The route handler.
		 * @return Route The created route instance.
		 */
		public function patch(string $path, $handler): Route {
			return $this->add("PATCH", $path, $handler);
		}

		/**
		 * Add a PUT route.
		 *
		 * @param string $path The route path.
		 * @param callable|string $handler The route handler.
		 * @return Route The created route instance.
		 */
		public function put(string $path, $handler): Route {
			return $this->add("PUT", $path, $handler);
		}

		/**
		 * Add a HEAD route.
		 *
		 * @param string $path The route path.
		 * @param callable|string $handler The route handler.
		 * @return Route The created route instance.
		 */
		public function head(string $path, $handler): Route {
			return $this->add("HEAD", $path, $handler);
		}

		/**
		 * Add a DELETE route.
		 *
		 * @param string $path The route path.
		 * @param callable|string $handler The route handler.
		 * @return Route The created route instance.
		 */
		public function delete(string $path, $handler): Route {
			return $this->add("DELETE", $path, $handler);
		}

		/**
		 * GET route that returns a view.
		 * @param      string  $url  The URL of the route.
		 * @param      string  $name  The name of the view.
		 * @param      array  $arguments  Optional arguments to pass to the view.
		 * @return     Route  The created route instance.
		 */
		public function view(string $url, string $name, array $arguments = []) {
			return $this->get($url, function() use ($name, $arguments) {
				return view($name, $arguments);
			});
		}

		/**
		 * Add a route to the router.
		 *
		 * @param string|array $methods HTTP methods (e.g., GET, POST).
		 * @param string $path The route path.
		 * @param callable|string $handler The route handler.
		 * @return Route The created route instance.
		 */
		public function add(string|array $methods, string $path, $handler): Route {
			if(is_string($methods)) {
				$methods = [$methods];
			}
			$methods = array_map("strtoupper", $methods);
			$route = new Route($methods, $path, $handler);
			$this->routes[] = $route;
			return $route;
		}

		/**
		 * Add a CSRF exception.
		 *
		 * @param string $exception The exception to add.
		 */
		public static function addCSRFException(string $exception) {
			CSRFVerifier::get()->addException($exception);
		}

		/**
		 * Get the current route.
		 *
		 * @return mixed The current route.
		 */
		public function currentRoute() {
			return \App\System\Env::get("current_route");
		}

		/**
		 * Create a route group with a common prefix.
		 *
		 * @param string $prefix The group prefix.
		 * @param callable $callback The callback to define group routes.
		 * @return RouteGroup The created route group instance.
		 */
		public function group(string $prefix, callable $callback): RouteGroup {
			$count = count($this->groups);
			$parent = $this->groups[$count - 1] ?? null;
			$group = new RouteGroup($prefix, $parent);
			$this->groups[] = $group;
			$callback($group, $this);

			// Fix route path building
			$search = array_search($group, $this->groups);
			if($search !== false) {
				unset($this->groups[$search]);
				$this->groups = array_values($this->groups);
			}
			return $group;
		}

		/**
		 * Build the route dispatcher.
		 */
		public function buildDispatcher(): void {
			$this->dispatcher = simpleDispatcher(function(RouteCollector $r) {
				foreach($this->routes as $route) {
					foreach($route->getMethods() as $m) {
						$r->addRoute($m, $route->getPath(), $route);
					}
				}
			});
		}

		/**
		 * Resolves handler and arguments of a route, injecting the ServerRequest where asked.
		 * @param      Route  $route  The route instance.
		 * @param      callable|string|array  $callable  Closure, "Class@method" or [class, method].
		 * @param      array  $request_params  The request parameters.
		 * @return     array  "is_class", "class", "method", "params" and "callable".
		 */
		private function parseCallable($route, $callable, $request_params) {
			$is_class = false;
			$class = null;
			$method = null;
			if(is_callable($callable)) {
				$reflect = new \ReflectionFunction($callable);
			}
			else if(is_string($callable) && str_contains($callable, '@')) {
				[$class, $method] = explode('@', $callable);
				if($route->getNamespace() !== null) {
					$class = $route->getNamespace() . "\\" . $class;
				}
				$reflect = new \ReflectionMethod($class, $method);
				$is_class = true;
			}
			else if(is_array($callable)) {
				$class = $callable[0];
				$method = $callable[1];
				$reflect = new \ReflectionMethod($class, $method);
				$is_class = true;
			}
			else {
				abort(500);
			}
			$callable_params = $reflect->getParameters();
			//sets optional params to null
			foreach($callable_params as $index => $param) {
				if(empty($request_params[$index])) {
					$request_params[$index] = null;
				}
			}
			foreach($callable_params as $index => $param) {
				//union and intersection types have no single name
				$type = $param->getType();
				if($type instanceof \ReflectionNamedType && $type->getName() === \App\System\Http\ServerRequest::class) {
					array_splice($request_params, $index, 0, [\App\System\Http\ServerRequest::get()]);
					break;
				}
			}
			return [
				"is_class" => $is_class,
				"class" => $class,
				"method" => $method,
				"params" => $request_params,
				"callable" => $callable
			];
		}

		/**
		 * The dispatcher must be already built, path without language.
		 * Returns "status" (200, 404 or 405), "route" and "params".
		 * @param      string  $method  HTTP method.
		 * @param      string  $path  Path without language.
		 * @return     array  "status" (200, 404 or 405), "route" and "params".
		 */
		public function matchRoute(string $method, string $path) {
			$info = $this->dispatcher->dispatch($method, $path);
			$result = [
				"status" => 200,
				"route" => $info[1] ?? null,
				//the handlers receive the values decoded
				"params" => array_map("rawurldecode", $info[2] ?? [])
			];
			if($info[0] == Dispatcher::NOT_FOUND) {
				$result["status"] = 404;
			}
			if($info[0] == Dispatcher::METHOD_NOT_ALLOWED) {
				$result["status"] = 405;
			}
			return $result;
		}

		/**
		 * Handle an incoming request.
		 *
		 * @param ServerRequestInterface $request The PSR-7 request.
		 * @return ResponseInterface The response generated by the route handler.
		 */
		#[\Override]
		public function handle(ServerRequestInterface $request): ResponseInterface {
			$method = $this->resolveMethod($request);

			// Normalize the path by removing the trailing slash, except for the root path
			$path = $request->getUri()->getPath();
			$path = rtrim($path, '/');
			$path = empty($path) ? '/' : $path;

			//routes don't include the language prefix
			$request_language = null;
			if(Language::urlPrefixEnabled()) {
				$split_path = Language::splitPath($path);
				$request_language = $split_path["language"];
				$path = $split_path["path"];
			}

			$dispatcher_result = $this->matchRoute($method, $path);

			if($dispatcher_result["status"] === 404) {
				\App\System\Events\Manager::getEvent("router.onNotFound")->dispatch($method, $path);
				abort(404, "Route not found");
			}
			abort_if($dispatcher_result["status"] === 405, 405);

			$route = $dispatcher_result["route"];
			if(Language::urlPrefixEnabled()) {
				$this->checkLanguagePrefix($route, $method, $path, $request_language);
			}
			$route->setParams($dispatcher_result["params"]);
			if($route->getGroup()) {
				$route->getGroup()->parseRoutes();
			}

			\App\System\Env::set("current_route", $route);
			\App\System\Events\Manager::getEvent("router.onRouteMatch")->dispatch($route);

			$parsed_callable = $this->parseCallable($route, $route->getHandler(), $route->getParams());

			$handler = new class($parsed_callable) implements RequestHandlerInterface {
				private $class = null;
				private $method = null;
				private $params = [];
				private $callable = null;

				public function __construct(array $parsed) {
					$this->class = $parsed["class"];
					$this->method = $parsed["method"];
					$this->params = $parsed["params"];
					$this->callable = $parsed["callable"];
				}

				public function handle(ServerRequestInterface $request): ResponseInterface {
					//the typed argument is the request as the middlewares left it
					foreach($this->params as $index => $param) {
						if($param instanceof \App\System\Http\ServerRequest && $request instanceof \App\System\Http\ServerRequest) {
							$this->params[$index] = $request;
						}
					}

					if($this->class === null && $this->callable !== null) {
						$response = ($this->callable)(...array_values($this->params));
					}
					else if($this->class !== null) {
						$method = $this->method;
						$response = (new $this->class)->$method(...array_values($this->params));
					}
					else {
						throw new \Exception("Invalid route handler");
					}
					return \App\System\Http\Response::parse($response);
				}
			};

			$middlewares_dispatcher = new MiddlewaresDispatcher($route->getMiddlewares(), $handler);
			$response = $middlewares_dispatcher->handle(\App\System\Http\ServerRequest::get());

			\App\System\Events\Manager::getEvent("router.onRouteHandled")->dispatch($route, $response);

			if($response instanceof \App\System\Http\RedirectResponse) {
				$response->send();
			}
			return $response;
		}

		/**
		 * "_method" overrides only a POST and only from the body: the CSRF token is checked on the real method,
		 * so a link must not turn a GET into a PATCH or a DELETE.
		 *
		 * @param ServerRequestInterface $request
		 * @return string
		 */
		private function resolveMethod(ServerRequestInterface $request): string {
			$real_method = $request->getMethod();
			if(strtoupper($real_method) !== "POST") {
				return $real_method;
			}
			$body = $request->getParsedBody();
			$method_override = is_array($body) ? ($body["_method"] ?? null) : null;
			return is_string($method_override) && $method_override !== "" ? strtoupper($method_override) : $real_method;
		}

		/**
		 * Applies the language prefix rules to the matched route.
		 * Only GET and HEAD are redirected, to not lose the method and the body of the others.
		 *
		 * localized route    GET /it/admin       executed
		 * localized route    GET /admin          302 to /{language}/admin, query string kept
		 * localized route    POST /contact       executed
		 * withoutLanguage()  GET /robots.txt     executed
		 * withoutLanguage()  GET /it/robots.txt  404
		 *
		 * @param Route $route The matched route.
		 * @param string $method The request method.
		 * @param string $path The path without language.
		 * @param string|null $request_language The language prefix of the request.
		 */
		private function checkLanguagePrefix(Route $route, string $method, string $path, ?string $request_language) {
			if(!$route->usesLanguage()) {
				abort_if($request_language !== null, 404, "Route not found");
				return;
			}
			if($request_language !== null || !in_array(strtoupper($method), ["GET", "HEAD"])) {
				return;
			}
			$query = \App\System\Http\ServerRequest::get()->getUri()->getQuery();
			$url = Language::localizePath($path) . ($query !== "" ? "?" . $query : "");
			//302 because the language depends on the visitor. send() exits, so flashed data are kept
			(new \App\System\Http\RedirectResponse($url))->send();
		}

		/**
		 * Find a route by its name.
		 *
		 * @param string $name The name of the route.
		 * @return Route|null A copy of the route, null if not found.
		 */
		public function findByName(string $name): ?Route {
			$all_routes = array_merge($this->routes, ...array_map(fn($g) => $g->getRoutes(), $this->groups));
			foreach($all_routes as $route) {
				if($route->getName() === $name) {
					return clone $route;
				}
			}
			return null;
		}

		/**
		 * Generate a URL for a named route.
		 *
		 * @param string $name The name of the route.
		 * @param array $params Optional parameters for the route.
		 * @return string The generated URL.
		 * @throws \Exception If the route is not found.
		 */
		public function urlFor(string $name, array $params = []): string {
			$route = $this->findByName($name);
			if(!$route) {
				throw new \Exception("Route '$name' not found");
			}
			$route->setParams($params);
			return $route->toUrl();
		}
	}