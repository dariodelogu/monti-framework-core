<?php
	namespace App\System;

	/**
	 * Copies the resources of the modules into the project.
	 *
	 * The copy is idempotent and doesn't destroy the customizations of the project. For every file:
	 *   - missing in the destination: it's copied
	 *   - present with the same content: nothing happens
	 *   - present with a different content: it's kept and reported, or overwritten if the copy is forced
	 * Directories are merged file by file: the files existing only in the destination are never removed.
	 *
	 * Usage:
	 *   $resource_copier = new ResourceCopier($force, $selected_keys);  by default nothing is overwritten
	 *                                                                   and every key is copied
	 *   $resource_copier->copy($key, $source, $destination);            once for every resource
	 *   $resource_copier->copiedFilesCount();
	 *   $resource_copier->keptFiles();
	 *
	 * The count and the kept files cover all the copies made by the instance.
	 */
	class ResourceCopier {

		private int $copied_files_count = 0;

		/**
		 * @var array  Files not copied because already present with a different content
		 */
		private array $kept_files = [];

		/**
		 * @param      bool        $force          Whether to overwrite the existing files
		 * @param      array|null  $selected_keys  copyResources() keys to copy, null to copy all of them
		 */
		public function __construct(
			private readonly bool $force = false,
			private readonly ?array $selected_keys = null
		) {}

		/**
		 * Copies a file or a directory. Nothing happens if its key isn't selected or the source doesn't exist.
		 *
		 * @param      string  $key          copyResources() key of the resource
		 * @param      string  $source       The source path
		 * @param      string  $destination  The destination path
		 *
		 * @throws     \RuntimeException  If a directory or a file can't be written
		 */
		public function copy(string $key, string $source, string $destination): void {
			//a module doesn't need to have every resource, so a missing source isn't an error
			if(!$this->isSelected($key) || !file_exists($source)) {
				return;
			}
			if(is_dir($source)) {
				$this->copyDirectory($source, $destination);
				return;
			}
			$this->copyFile($source, $destination);
		}

		public function copiedFilesCount(): int {
			return $this->copied_files_count;
		}

		/**
		 * @return     array  Paths of the files not overwritten because different from the source
		 */
		public function keptFiles(): array {
			return $this->kept_files;
		}

		/**
		 * Tells whether the resources with the given key have to be copied.
		 */
		private function isSelected(string $key): bool {
			//null means no selection, while an empty array selects nothing
			if($this->selected_keys === null) {
				return true;
			}
			//the third argument makes the comparison strict, on the type too
			return in_array($key, $this->selected_keys, true);
		}

		/**
		 * Copies the content of a directory, recursively. Empty directories are created too.
		 */
		private function copyDirectory(string $source, string $destination): void {
			$this->createDirectory($destination);
			//content_of() returns the names of the files and directories, without "." and ".."
			foreach(content_of($source) as $entry) {
				$entry_source = $source . "/" . $entry;
				$entry_destination = $destination . "/" . $entry;
				//a subdirectory is copied by calling this same method on it
				if(is_dir($entry_source)) {
					$this->copyDirectory($entry_source, $entry_destination);
					continue;
				}
				$this->copyFile($entry_source, $entry_destination);
			}
		}

		/**
		 * Decides whether a file has to be written, kept or ignored.
		 */
		private function copyFile(string $source, string $destination): void {
			//nothing to preserve, the file is written even without force
			if(!file_exists($destination)) {
				$this->writeFile($source, $destination);
				return;
			}
			//identical files are neither copied nor reported, there's nothing to change
			if($this->haveSameContent($source, $destination)) {
				return;
			}
			//the existing file differs, it may have been customized: only force can overwrite it
			if(!$this->force) {
				$this->kept_files[] = $destination;
				return;
			}
			$this->writeFile($source, $destination);
		}

		/**
		 * Compares the content only: dates and permissions are ignored.
		 */
		private function haveSameContent(string $first_file, string $second_file): bool {
			//two files with the same hash have the same content
			return hash_file("sha256", $first_file) === hash_file("sha256", $second_file);
		}

		/**
		 * Writes the file, replacing the existing one, and counts it.
		 *
		 * @throws     \RuntimeException  If the file or its directory can't be written
		 */
		private function writeFile(string $source, string $destination): void {
			//the destination of a single file may be in a directory that doesn't exist yet
			$this->createDirectory(dirname($destination));
			//@ hides the PHP warning, the failure is reported by the exception
			if(!@copy($source, $destination)) {
				throw new \RuntimeException('Unable to copy "' . $source . '" to "' . $destination . '"');
			}
			$this->copied_files_count++;
		}

		/**
		 * Creates a directory with its missing parents, if it doesn't exist yet.
		 *
		 * @throws     \RuntimeException  If the directory can't be created
		 */
		private function createDirectory(string $path): void {
			if(is_dir($path)) {
				return;
			}
			//the second is_dir() covers a directory created in the meantime by another process
			if(!@mkdir($path, recursive: true) && !is_dir($path)) {
				throw new \RuntimeException('Unable to create the directory "' . $path . '"');
			}
		}
	}
