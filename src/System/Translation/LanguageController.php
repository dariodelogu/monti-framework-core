<?php
	namespace App\System\Translation;

	use App\System\Events\Manager;
	use App\System\Project;
	use App\System\Session;

	class LanguageController extends \App\System\MVC\Controller {

		/**
		 * Stores the chosen language and goes back to the previous page.
		 *
		 * @param      string  $language  The language code
		 */
		public function change(string $language) {
			abort_if(!Project::get()->hasLanguage($language), 404);
			$previous_page = Session::get_history(-1);
			$url = $previous_page
				? $this->translateUrl($previous_page, $language)
				: Language::localizePath("/", $language);
			Language::set($language, true);
			Language::setLanguageCookie($language);
			return redirect($url);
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
				"path" => $path,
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
