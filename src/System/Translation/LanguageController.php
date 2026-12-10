<?php
	namespace App\System\Translation;

	use App\System\Events\Manager;
	use App\System\Project;
	use App\System\Session;

	class LanguageController extends \App\System\MVC\Controller {

		/**
		 * Stores the chosen language and goes back to the page of the request.
		 *
		 * @param      string  $language  The language code
		 */
		public function change(string $language) {
			abort_if(!Project::get()->hasLanguage($language), 404);
			$url = $this->translateUrl($this->getOriginPage(), $language);
			Language::set($language, true);
			Language::setLanguageCookie($language);
			return redirect($url);
		}

		/**
		 * The page where the language was changed. The referer tells it for each tab: the history
		 * is shared by all of them, so it's only used when there is no referer.
		 *
		 * @return     array  The url of the page, with name and params of its route if it has one
		 */
		private function getOriginPage(): array {
			$referer_url = Language::getRefererUrl();
			if($referer_url === null) {
				//without history, the home
				return Session::get_history(-1) ?? [
					"url" => "/"
				];
			}
			//the routes are registered in the language of the referer, the active one
			$path = parse_url($referer_url, PHP_URL_PATH);
			$path = Language::getPathWithoutLanguage($path);
			$match = router()->matchRoute("GET", rtrim($path, "/") ?: "/");
			$route = $match["status"] === 200 ? $match["route"] : null;
			return [
				"name" => $route?->getName(),
				"params" => $match["params"],
				"url" => $referer_url
			];
		}

		/**
		 * URL of a visited page in another language.
		 * For pages without a named route, "language.onResolveUrl" listeners can set the url property;
		 * otherwise only the prefix changes.
		 *
		 * @param      array   $page      The history entry
		 * @param      string  $language  The language code
		 *
		 * @return     string
		 */
		private function translateUrl(array $page, string $language): string {
			if(!empty($page["name"])) {
				$route = router()->findByName($page["name"]);
				if($route) {
					$route->setParams($page["params"]);
					$url = $route->toUrlUsingLang($language);
					if($url !== null) {
						return $url;
					}
				}
			}
			$url_parts = explode("?", $page["url"], 2);
			$path = $url_parts[0];
			$query = $url_parts[1] ?? null;
			$path = Language::getPathWithoutLanguage($path);
			$resolution = (object)[
				//the router encodes the slashes of a parameter: the listeners need them back
				"path" => rawurldecode($path),
				"language" => $language,
				"url" => null
			];
			Manager::getEvent("language.onResolveUrl")->dispatch($resolution);
			if($resolution->url !== null) {
				return $resolution->url;
			}
			return Language::localizePath($path . ($query !== null ? "?" . $query : ""), $language);
		}
	}
