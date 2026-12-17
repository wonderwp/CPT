<?php

namespace WonderWp\Component\CPT\Traits;

use WonderWp\Component\PluginSkeleton\ManagerInterface;

trait HasCustomPostTypeAutoloader
{
    /**
     * Customize discovery paths for custom post types.
     *
     * @param array $discoveryPaths
     * @return array
     */
    protected function resolveDiscoveryPaths(array $discoveryPaths): array
    {
        if (!$this->manager instanceof ManagerInterface) {
            throw new \LogicException(
                'CustomPostTypeService requires a manager to discover its post types. Call setManager() before autoload(), or register the service on "wwp.abstract_manager.run" as init.php does.'
            );
        }

        $discoveryPathsRoots = $this->manager->getConfig('discoveryPathsRoots', [
            'post-types' => rtrim($this->manager->getConfig('path.root') ?? '', DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR,
        ]);

        $discoverFolderSuffix = $this->manager->getConfig('customPostTypeService.discoverFolderSuffix', 'PostTypes');
        $defaultPaths         = $this->deductDefaultDiscoveryPaths($discoveryPathsRoots, $discoverFolderSuffix);

        return array_merge($defaultPaths, $discoveryPaths);
    }

    /**
     * After autoloading, register discovered custom post types.
     *
     * @param array    $result
     * @param array    $classNameFromFiles
     * @param array    $discoveryPaths
     * @param callable $successCallback
     * @param array    $excludedClasses
     *
     * @return array
     */
    protected function afterAutoload(
        array $result,
        array $classNameFromFiles,
        array $discoveryPaths,
        callable $successCallback,
        array $excludedClasses
    ): array {
        if (!empty($this->customPostTypes)) {
            $this->registerCustomPostTypes();
        }

        return $result;
    }
}


