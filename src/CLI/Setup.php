<?php
	namespace App\CLI;

	use App\System\CLI\Command;
	use App\System\CLI\Console;

	/**
	 * Runs the setup of the modules registered in the project.
	 *
	 * Optional methods of a module, called in two phases:
	 *   1. setupOptions()         values to ask: ["option_name" => ["label" => string, "secret" => bool]]
	 *      setupDatabase($options)  installs the schema
	 *      setup($options)          copies the files
	 *   2. afterSetup($modules)   runs when all the tables exist, receives the selected modules and returns
	 *                             (array or generator) the lines to print, "warning" as key for a warning
	 *
	 * Options are read from the stdin ("Module.option_name=value") when there's no terminal, otherwise asked.
	 *
	 * Arguments:
	 *   --module=First,Second  installs only these modules
	 *   --only=first,second    installs only these types (see SetupArguments), database includes phase 2
	 *   --force                overwrites the files already present in the project
	 */
	class Setup extends Command {

		private Console $console;

		/**
		 * @var array  Option values read from the stdin, keyed "Module.option_name"
		 */
		private array $provided_values = [];

		private SetupArguments $setup_arguments;

		public function description(): string {
			return "Runs the setup of the modules [--module=A,B] [--only=database,config,views,locales,public,cronjobs] [--force]";
		}

		public function handle(Console $console, array $arguments): int {
			$this->console = $console;
			try {
				$this->setup_arguments = SetupArguments::parse($arguments, \App\System\Project::get()->getModules()->all());
			}
			catch(\InvalidArgumentException $exception) {
				$console->failure($exception->getMessage());
				return 1;
			}
			$this->provided_values = $console->isInteractive() ? [] : $console->readStdinPairs();
			return $this->run();
		}

		/**
		 * Runs both phases, stopping at the first failure. Returns the exit code.
		 */
		private function run(): int {
			$started_at = microtime(true);
			$completed_modules = [];
			$this->console->line();
			$this->console->title("Monti", "module setup");
			$this->console->line();
			foreach($this->setup_arguments->modules as $module_name => $controller_class) {
				$module_controller = new $controller_class();
				$runs_database = $this->setup_arguments->includesDatabase() && method_exists($module_controller, "setupDatabase");
				$runs_resources = !empty($this->setup_arguments->resourceKeys()) && method_exists($module_controller, "setup");
				if(!$runs_database && !$runs_resources) {
					continue;
				}
				//one copier for every module, so what it reports belongs to that module only
				$resource_copier = new \App\System\ResourceCopier($this->setup_arguments->force, $this->setup_arguments->resourceKeys());
				if($module_controller instanceof \App\System\MVC\Controller) {
					$module_controller->setResourceCopier($resource_copier);
				}
				try {
					$option_values = $this->collectOptions($module_name, $module_controller);
					if($runs_database) {
						$module_controller->setupDatabase($option_values);
					}
					if($runs_resources) {
						$module_controller->setup($option_values);
					}
				}
				catch(\Throwable $exception) {
					$this->reportFailure($module_name, $exception, $completed_modules);
					return 1;
				}
				$completed_modules[] = $module_name;
				$this->console->success($module_name, $this->describeWork($runs_database, $runs_resources, $resource_copier->copiedFilesCount()));
				$this->reportKeptFiles($resource_copier->keptFiles());
			}
			$is_after_setup_printed = false;
			//second phase on every module: an unselected one can have work to do for the selected ones
			$after_setup_controller_classes = $this->setup_arguments->includesDatabase() ? \App\System\Project::get()->getModules() : [];
			foreach($after_setup_controller_classes as $module_name => $controller_class) {
				$module_controller = new $controller_class();
				if(!method_exists($module_controller, "afterSetup")) {
					continue;
				}
				try {
					foreach($module_controller->afterSetup($this->setup_arguments->modules) as $line_type => $line) {
						if(!$is_after_setup_printed) {
							$this->console->line();
							$is_after_setup_printed = true;
						}
						if($line_type === "warning") {
							$this->console->warning($line);
							continue;
						}
						$this->console->success($line);
					}
				}
				catch(\Throwable $exception) {
					$this->reportFailure($module_name . " (after setup)", $exception, $completed_modules);
					return 1;
				}
			}
			$this->console->line();
			$this->console->success(
				count($completed_modules) . " module(s) set up",
				sprintf("%.1fs", microtime(true) - $started_at)
			);
			$this->console->line();
			return 0;
		}

		/**
		 * Describes what has been done for a module.
		 */
		private function describeWork(bool $ran_database, bool $ran_resources, int $copied_files_count): string {
			$work_descriptions = [];
			if($ran_database) {
				$work_descriptions[] = "database";
			}
			if($ran_resources) {
				$work_descriptions[] = $copied_files_count === 0 ? "no files copied" : $copied_files_count . " file(s) copied";
			}
			return implode(", ", $work_descriptions);
		}

		/**
		 * Warns about the files not overwritten because different from the module ones.
		 */
		private function reportKeptFiles(array $kept_files): void {
			foreach($kept_files as $file_path) {
				$this->console->warning("Kept the existing file " . $file_path . " (use --force to overwrite it)");
			}
		}

		/**
		 * Gets the values of the options declared by a module.
		 *
		 * @throws     \Exception  If a value is missing and there's no terminal to ask it
		 */
		private function collectOptions(string $module_name, object $module_controller): array {
			if(!method_exists($module_controller, "setupOptions")) {
				return [];
			}
			$option_values = [];
			foreach($module_controller->setupOptions() as $option_name => $option_definition) {
				$option_key = $module_name . "." . $option_name;
				if(isset($this->provided_values[$option_key])) {
					$option_values[$option_name] = $this->provided_values[$option_key];
					continue;
				}
				if(!$this->console->isInteractive()) {
					throw new \Exception('Missing option "' . $option_key . '" and no terminal available to ask it');
				}
				$option_values[$option_name] = $this->console->ask($option_definition["label"] ?? $option_name, $option_definition["secret"] ?? false);
			}
			return $option_values;
		}

		/**
		 * Prints why the setup stopped and which modules were completed.
		 */
		private function reportFailure(string $module_name, \Throwable $exception, array $completed_modules): void {
			$this->console->failure($module_name, $exception->getMessage());
			$this->console->error();
			$this->console->failure(
				"Setup stopped",
				"completed before the failure: " . (empty($completed_modules) ? "none" : implode(", ", $completed_modules))
			);
			$this->console->error();
		}
	}
