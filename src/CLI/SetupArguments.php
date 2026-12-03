<?php
	namespace App\CLI;

	/**
	 * Arguments of the setup command: what to install and whether to overwrite the existing files.
	 *
	 * An instance is created only by parse(), so its values are always valid, and it can't be changed.
	 */
	class SetupArguments {

		/**
		 * @var string  Type selectable with --only that doesn't copy files
		 */
		private const string DATABASE_TYPE = "database";

		/**
		 * @var array  Types selectable with --only that copy files, as type => copyResources() key
		 */
		private const array RESOURCE_TYPES = [
			"config" => "config",
			"views" => "views",
			"locales" => "locales",
			"public" => "src",
			"cronjobs" => "additional"
		];

		/**
		 * @param      bool   $force    Whether --force has been given
		 * @param      array  $modules  Selected modules, class names keyed by module name
		 * @param      array  $types    Selected types
		 */
		private function __construct(
			public readonly bool $force,
			public readonly array $modules,
			private readonly array $types
		) {}

		/**
		 * Reads the command arguments. Without --module and --only everything is selected.
		 *
		 * @param      array  $arguments          Arguments after the command name
		 * @param      array  $installed_modules  Module class names, keyed by module name
		 *
		 * @throws     \InvalidArgumentException  If an argument, a module or a type is unknown
		 *
		 * @return     self
		 */
		public static function parse(array $arguments, array $installed_modules): self {
			//the values accepted by --only: the database and the types that copy files
			$available_types = [
				self::DATABASE_TYPE,
				...array_keys(self::RESOURCE_TYPES)
			];
			$force = false;
			$module_names = [];
			$types = [];
			foreach($arguments as $argument) {
				//--force is the only argument without a value
				if($argument === "--force") {
					$force = true;
					continue;
				}
				//splits "--name=value" on the first "=", the value is empty when there's no "="
				[$name, $value] = array_pad(explode("=", $argument, 2), 2, "");
				//--module and --only can be repeated, their values add up
				if($name === "--module") {
					array_push($module_names, ...self::parseList($name, $value, array_keys($installed_modules)));
					continue;
				}
				if($name === "--only") {
					array_push($types, ...self::parseList($name, $value, $available_types));
					continue;
				}
				throw new \InvalidArgumentException('Unknown argument "' . $argument . '"');
			}
			//the selected modules keep the order of the installed ones, not the one of the argument
			$modules = empty($module_names) ? $installed_modules : array_intersect_key($installed_modules, array_flip($module_names));
			return new self($force, $modules, empty($types) ? $available_types : $types);
		}

		/**
		 * Tells whether the database has to be installed.
		 */
		public function includesDatabase(): bool {
			return in_array(self::DATABASE_TYPE, $this->types, true);
		}

		/**
		 * Translates the selected types into the keys used to copy the files.
		 * The database has no key, so the list is empty when it's the only selected type.
		 *
		 * @return     array  copyResources() keys of the selected types
		 */
		public function resourceKeys(): array {
			return array_values(array_intersect_key(self::RESOURCE_TYPES, array_flip($this->types)));
		}

		/**
		 * Splits a comma separated value and checks that every item is allowed.
		 *
		 * @throws     \InvalidArgumentException  If the list is empty or has an unknown item
		 */
		private static function parseList(string $argument_name, string $value, array $allowed_items): array {
			//removes the spaces around the items and the empty ones, as in "A, B,"
			$items = array_filter(array_map("trim", explode(",", $value)));
			//array_diff() returns the items that aren't allowed
			if(empty($items) || !empty(array_diff($items, $allowed_items))) {
				throw new \InvalidArgumentException(
					'Invalid value "' . $value . '" for ' . $argument_name . ", available: " . implode(", ", $allowed_items)
				);
			}
			//reindexes the keys, array_filter() can leave gaps
			return array_values($items);
		}
	}
