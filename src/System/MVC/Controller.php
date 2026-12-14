<?php
namespace App\System\MVC;

class Controller {

    /**
     * @var        \App\System\ResourceCopier|null  Copier used by copyResources()
     */
    private ?\App\System\ResourceCopier $resource_copier = null;

    /**
     * Sets the copier used by copyResources().
     * @param      \App\System\ResourceCopier  $resource_copier  Copier to use
     */
    public function setResourceCopier(\App\System\ResourceCopier $resource_copier): void {
        $this->resource_copier = $resource_copier;
    }

    /**
     * Loads the module routes if the routes.php file exists in the module directory.
     *
     * @return void
     */
    public function load_routes() {
        $routes_path = $this->getDir() . "/routes.php";
        if(file_exists($routes_path)) {
            include $routes_path;
        }
    }

    /**
     * Gets the directory of the current class file.
     *
     * @return string The directory path.
     */
    public function getDir() {
        $reflection = new \ReflectionClass(get_class($this));
        return dirname($reflection->getFileName());
    }

    /**
     * Gets the short class name of the current class.
     *
     * @return string The class name.
     */
    public function getClassName() {
        $reflection = new \ReflectionClass(get_class($this));
        return $reflection->getShortName();
    }

    /**
     * Copies resources from the module to the destination.
     * Files already present in the project are not overwritten, see \App\System\ResourceCopier.
     *
     * @param string $namespace The namespace identifying the destination sub-paths.
     * @param array  $options {
     *     @type string $source      The source directory. Default is the module directory.
     *     @type array  $only        List of resource types to copy (e.g., ['views', 'locales', 'src', 'config', 'additional']).
     *     @type array  $additional  Additional files or directories to copy, as ['source_path' => 'relative_dest_path'].
     * }
     * @return void
     *
     * @throws \InvalidArgumentException If $namespace is empty.
     */
    public function copyResources(string $namespace, array $options = []): void
    {
        $namespace = trim($namespace);

        // Validates and normalizes the namespace string.
        if(empty($namespace)) {
            throw new \InvalidArgumentException(
                "Invalid resources namespace for controller {$this->getClassName()}"
            );
        }

        // Merges the provided options with the defaults.
        $options = array_merge([
            'source' => $this->getDir(),
            'only' => [],
            'additional' => [],
        ], $options);

        $resource_copier = $this->resource_copier ?? new \App\System\ResourceCopier();

        foreach($this->mapResources($namespace, $options) as $key => $paths) {
            if(!empty($options['only']) && !in_array($key, $options['only'], strict: true)) {
                continue;
            }

            foreach($paths as $source => $destination) {
                $resource_copier->copy($key, $source, $destination);
            }
        }
    }

    /**
     * Maps the resources of the module to their destinations in the project.
     * Destinations of $options['additional'] are relative to the namespace views directory.
     *
     * @param  string $namespace
     * @param  array  $options
     * @return array  copyResources() key => [source => destination]
     */
    private function mapResources(string $namespace, array $options): array
    {
        $source = $options['source'];
        $views_path = root_path("src/views/$namespace");

        $configs = [];
        foreach(glob("$source/config/*.php") ?: [] as $file) {
            $configs[$file] = root_path('config/' . basename($file));
        }

        $additional = [];
        foreach($options['additional'] as $from => $relative_destination) {
            $additional[$from] = "$views_path/$relative_destination";
        }

        return [
            'views' => [
                "$source/views" => $views_path,
            ],
            'locales' => [
                "$source/locales" => root_path("locales/$namespace"),
            ],
            'src' => [
                "$source/src" => public_path('src'),
            ],
            'config' => $configs,
            'additional' => $additional,
        ];
    }
}