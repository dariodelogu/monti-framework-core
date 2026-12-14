<?php
	namespace App\System\Http;

	class AssetsController {

		private const ROOT_PATH = __DIR__ . "/../../src";

		/**
		 * The modification time in the URL lets browsers cache the files and still get every new version.
		 */
		public static function getUrl(string $path): string {
			return "/monti/src/" . $path . "?v=" . filemtime(self::ROOT_PATH . "/" . $path);
		}

		/**
		 * Sends a static file of the core and exits, 404 if missing.
		 * @param      string  $path  File path relative to the served folder
		 */
		public function show(string $path) {
			$root_path = realpath(self::ROOT_PATH);
			$file_path = realpath(self::ROOT_PATH . "/" . $path);
			//the second check stops the paths going out of the folder with ".."
			if($file_path === false || !str_starts_with($file_path, $root_path . DIRECTORY_SEPARATOR) || !is_file($file_path) || str_ends_with($file_path, ".php")) {
				abort(404);
			}
			$extension = \App\System\File::getExtensionFromString($file_path);
			header("Content-Type: " . \App\System\File::getMIME($extension));
			header("Cache-Control: public, max-age=31536000, immutable");
			header_remove("Pragma");
			header_remove("Expires");
			readfile($file_path);
			exit();
		}
	}