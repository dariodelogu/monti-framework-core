<?php
	namespace App\System;

	class Domain {

		/**
		 * Current host: the one of APP_URL, otherwise the one of the request.
		 *
		 * @return string|null Null if missing or malformed
		 */
		public static function getHost(): ?string {
			$configured_url = self::getConfiguredUrl();
			if($configured_url !== null) {
				return $configured_url["host"];
			}
			$request_host = \App\System\Env::get("HTTP_HOST", null);
			return self::isValidHost($request_host) ? $request_host : null;
		}

		/**
		 * Whether APP_URL holds a valid http or https address.
		 *
		 * @return bool
		 */
		public static function isConfigured(): bool {
			return self::getConfiguredUrl() !== null;
		}

		/**
		 * Origin of the site: APP_URL, otherwise built from the request.
		 * Set APP_URL in production: the Host header is chosen by the client.
		 * Without it, https is forced outside TESTING (TLS may end at the proxy).
		 *
		 * @return string
		 */
		public static function getOrigin(): string {
			$configured_url = self::getConfiguredUrl();
			if($configured_url !== null) {
				return $configured_url["scheme"] . "://" . $configured_url["host"];
			}
			$scheme = env_var("TESTING", false) ? self::getRequestScheme() : "https";
			return $scheme . "://" . self::getHost();
		}

		/**
		 * Scheme and host (with port) of APP_URL.
		 *
		 * @return array|null Null if missing or not a valid http URL
		 */
		private static function getConfiguredUrl(): ?array {
			$url_parts = parse_url((string)env_var("APP_URL", ""));
			if($url_parts === false) {
				return null;
			}
			$scheme = strtolower($url_parts["scheme"] ?? "");
			$host = $url_parts["host"] ?? "";
			if(isset($url_parts["port"])) {
				$host .= ":" . $url_parts["port"];
			}
			if(!in_array($scheme, ["http", "https"], true) || !self::isValidHost($host)) {
				return null;
			}
			return [
				"scheme" => $scheme,
				"host" => $host
			];
		}

		/**
		 * Request scheme, the one forwarded by the proxy first.
		 *
		 * @return string "http" or "https"
		 */
		private static function getRequestScheme(): string {
			$forwarded_scheme = (string)\App\System\Env::get("HTTP_X_FORWARDED_PROTO", "");
			$scheme = $forwarded_scheme !== "" ? explode(",", $forwarded_scheme)[0] : (string)\App\System\Env::get("REQUEST_SCHEME", "");
			return strtolower(trim($scheme)) === "https" ? "https" : "http";
		}

		/**
		 * Host name, IPv4 or bracketed IPv6, with optional port.
		 *
		 * @param mixed $host
		 *
		 * @return bool
		 */
		private static function isValidHost(mixed $host): bool {
			return is_string($host) && preg_match('/^([a-z0-9._-]+|\[[0-9a-f:.]+\])(:\d{1,5})?$/iD', $host) === 1;
		}
	}
