<?php
	namespace App\System\Translation;

	class Language extends \App\System\MVC\Model {

		/**
		 * The currently active language.
		 * 
		 * @var string|null
		 */
		public static $active_language = null;

		/**
		 * Initializes the language setting the memorized language and start translator.
		 */
		public static function init() {
			self::set(self::get());
			Translator::init();
			//without a stored preference, the language of the URL becomes it
			if(self::urlPrefixEnabled() && self::getFromUrl() !== null && empty($_COOKIE["active_language"])) {
				self::setLanguageCookie(self::get());
			}
		}

		/**
		 * Determines the language. In order: URL and referring page (only with the URL prefix), cookie, HTTP header, default.
		 *
		 * @throws     \Exception  If the default language isn't available
		 * @return     string     The active language code
		 */
		public static function get() {
			if(empty(self::$active_language)) {
				$languages = \Project::get()->getLanguages();
				$default = \Project::get()->getDefaultLanguage();
				if(!in_array($default, $languages)) {
					throw new \Exception("The default language '" . $default . "' is not in app.languages.available");
				}
				$candidates = [];
				if(self::urlPrefixEnabled()) {
					$candidates[] = self::getFromUrl();
					$candidates[] = self::getFromReferer();
				}
				$candidates[] = $_COOKIE["active_language"] ?? null;
				$candidates[] = substr($_SERVER["HTTP_ACCEPT_LANGUAGE"] ?? "", 0, 2);
				$candidates[] = $default;
				foreach($candidates as $candidate) {
					if(in_array($candidate, $languages)) {
						self::$active_language = $candidate;
						break;
					}
				}
			}
			return self::$active_language;
		}

		/** Locale declared for the language in app.languages.available, used by Open Graph. */
		public static function getLocale(string $language): string {
			return config("app.languages.available", [
				"en" => "en_US"
			])[$language] ?? $language;
		}

		/**
		 * Whether the URLs have the language prefix: only with more than one available language.
		 *
		 * @return     bool
		 */
		public static function urlPrefixEnabled(): bool {
			return count(\Project::get()->getLanguages()) > 1;
		}

		/**
		 * Splits a path into language prefix and remaining path.
		 *
		 * @param      string  $path   The path, without query string
		 *
		 * @return     array   "language" (null if missing) and "path"
		 */
		public static function splitPath(string $path): array {
			$segments = explode("/", ltrim($path, "/"), 2);
			if(\App\System\Project::get()->hasLanguage($segments[0])) {
				return [
					"language" => $segments[0],
					"path" => "/" . ($segments[1] ?? "")
				];
			}
			return [
				"language" => null,
				"path" => $path
			];
		}

		/**
		 * Path without the language prefix, unchanged if the prefix is disabled.
		 *
		 * @param      string  $path   The path
		 *
		 * @return     string
		 */
		public static function getPathWithoutLanguage(string $path): string {
			if(!self::urlPrefixEnabled()) {
				return $path;
			}
			return self::splitPath($path)["path"];
		}

		/**
		 * Language prefix of a URL.
		 *
		 * @param      string|null  $url    A URL or path, the requested one by default
		 *
		 * @return     string|null
		 */
		public static function getFromUrl(?string $url = null): ?string {
			$url ??= $_SERVER["REQUEST_URI"] ?? "/";
			//parse_url() reads a path starting with // as a host
			if(str_starts_with($url, "/")) {
				$url = "/" . ltrim($url, "/");
			}
			$path = parse_url($url, PHP_URL_PATH) ?: "/";
			return self::splitPath($path)["language"];
		}

		/**
		 * Adds the language prefix to a path, if enabled.
		 *
		 * @param      string       $path      The path without language
		 * @param      string|null  $language  The language code, the active one by default
		 *
		 * @return     string
		 */
		public static function localizePath(string $path, ?string $language = null): string {
			if(!self::urlPrefixEnabled()) {
				return $path;
			}
			$path = "/" . ltrim($path, "/");
			//no trailing slash on the root
			if($path === "/" || str_starts_with($path, "/?") || str_starts_with($path, "/#")) {
				$path = substr($path, 1);
			}
			return "/" . ($language ?? self::get()) . $path;
		}

		/**
		 * Stores the language preference of the visitor.
		 *
		 * @param      string  $language  The language code
		 */
		public static function setLanguageCookie(string $language) {
			if(PHP_SAPI === "cli" || headers_sent()) {
				return;
			}
			$cookie_days = (int)config("app.languages.cookie_days", 365);
			setcookie("active_language", $language, time() + (60 * 60 * 24 * $cookie_days), "/");
		}

		/**
		 * Path and query of the referring page, if on this site.
		 *
		 * @return     string|null
		 */
		public static function getRefererUrl(): ?string {
			$referer = parse_url($_SERVER["HTTP_REFERER"] ?? "");
			if(empty($referer["host"])) {
				return null;
			}
			$referer_host = $referer["host"] . (isset($referer["port"]) ? ":" . $referer["port"] : "");
			if($referer_host !== ($_SERVER["HTTP_HOST"] ?? "")) {
				return null;
			}
			//a single initial slash: a path like //example.com would redirect to another site
			$path = "/" . ltrim($referer["path"] ?? "/", "/\\");
			$query = isset($referer["query"]) ? "?" . $referer["query"] : "";
			return $path . $query;
		}

		/**
		 * Language prefix of the referring page, if on this site.
		 *
		 * @return     string|null
		 */
		public static function getFromReferer(): ?string {
			$referer_url = self::getRefererUrl();
			if($referer_url === null) {
				return null;
			}
			return self::getFromUrl($referer_url);
		}

		/**
		 * Set the active language.
		 * Updates session, cookies, environment, and locale.
		 * 
		 * @param string $new            The new language code to set.
		 * @param bool   $skip_cookie    Whether to skip setting the cookie. Defaults to false. If used inside loops prevents buffer filling and causing the application to crash.
		 *
		 */
		public static function set(string $new, bool $skip_cookie = false) {
			$old = self::get();
			if($old == $new || !in_array($new, \Project::get()->getLanguages())) {
				// even on a no-op language change, translations must be loaded at least once:
				// callers (e.g. route registration) may run __() before Language::init() gets the chance to
				if(empty(Translator::$translations)) {
					Translator::init();
				}
				return null;
			}
			self::$active_language = $new;
			\App\System\Session::set('lang', $new);

			if(!$skip_cookie) {
				self::setLanguageCookie($new);
			}

			// Update environment and locale settings
			$locale = self::getLocale($new);
			putenv("LC_ALL=" . $locale);
			setlocale(LC_ALL, [
				$locale . ".UTF-8",
				$locale . ".utf8",
				$locale,
				$new
			]);
			//the decimal separator stays the point
			setlocale(LC_NUMERIC, "C");

			// Reinitialize the translator with the new language
			Translator::init();
		}
	}