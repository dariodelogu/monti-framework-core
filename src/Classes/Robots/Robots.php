<?php
	namespace App\Classes\Robots;

	use App\System\Project;
	use App\System\Translation\Language;

	class Robots {

		/**
		 * @var        array  Rules by path
		 */
		private array $rules = [];

		/**
		 * @var        array  Free lines added after the rules
		 */
		private array $lines = [];

		/**
		 * Allows a path, replacing its previous rule.
		 *
		 * @param      string  $path          The path without language
		 * @param      bool    $has_language  Whether the path takes the language prefix
		 */
		public function allow(string $path, bool $has_language = true) {
			$this->setRule("Allow", $path, $has_language);
		}

		/**
		 * Disallows a path, replacing its previous rule.
		 *
		 * @param      string  $path          The path without language
		 * @param      bool    $has_language  Whether the path takes the language prefix
		 */
		public function disallow(string $path, bool $has_language = true) {
			$this->setRule("Disallow", $path, $has_language);
		}

		/**
		 * Removes the rule of a path.
		 *
		 * @param      string  $path   The path without language
		 */
		public function remove(string $path) {
			unset($this->rules[$path]);
		}

		/**
		 * Adds a free line after the rules.
		 *
		 * @param      string  $line   The line
		 */
		public function addLine(string $line) {
			$this->lines[] = $line;
		}

		public function render(): string {
			$output = [
				"User-agent: *"
			];
			foreach($this->rules as $path => $rule) {
				foreach($this->localizedPaths($path, $rule["has_language"]) as $localized_path) {
					$output[] = $rule["directive"] . ": " . $localized_path;
				}
			}
			return implode("\n", array_merge($output, $this->lines)) . "\n";
		}

		/**
		 * @param      string  $directive  "Allow" or "Disallow"
		 * @param      string  $path  The path without language
		 * @param      bool  $has_language  Whether the path takes the language prefix
		 */
		private function setRule(string $directive, string $path, bool $has_language) {
			$this->rules[$path] = [
				"directive" => $directive,
				"has_language" => $has_language
			];
		}

		/**
		 * The path in every language, if it takes the prefix.
		 */
		private function localizedPaths(string $path, bool $has_language): array {
			if(!$has_language || !Language::urlPrefixEnabled()) {
				return [
					$path
				];
			}
			$paths = [];
			foreach(Project::get()->getLanguages() as $language) {
				$paths[] = Language::localizePath($path, $language);
			}
			return $paths;
		}
	}