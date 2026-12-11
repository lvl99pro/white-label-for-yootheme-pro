<?php

// Uninstall cleanup: removes the plugin's generated files (admin language file, translator strings,
// protected keys) from cache/whitelabel. Settings live in the plugin row, which Joomla removes itself.

declare(strict_types=1);

\defined('_JEXEC') || exit;

use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Filesystem\Folder;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(InstallerScriptInterface::class, new class () implements InstallerScriptInterface {
            public function install(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function update(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function uninstall(InstallerAdapter $adapter): bool
            {
                $dir = JPATH_ROOT . '/cache/whitelabel';
                if (is_dir($dir)) {
                    Folder::delete($dir);
                }

                return true;
            }

            public function preflight(string $type, InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function postflight(string $type, InstallerAdapter $adapter): bool
            {
                return true;
            }
        });
    }
};
