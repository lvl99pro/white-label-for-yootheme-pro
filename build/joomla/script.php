<?php

// Uninstall cleanup: removes the plugin's generated files (admin language file, translator strings)
// from cache/whitelabel and its derived protected keys from YOOtheme's storage (the custom_data of
// the YOOtheme system plugin). Settings live in the plugin row, which Joomla removes itself.

declare(strict_types=1);

\defined('_JEXEC') || exit;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\DI\Container;
use Joomla\Database\DatabaseInterface;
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

                $db = Factory::getContainer()->get(DatabaseInterface::class);
                $element = 'yootheme';
                $folder = 'system';
                $query = $db->getQuery(true)
                    ->select($db->quoteName('custom_data'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('element') . ' = :element')
                    ->where($db->quoteName('folder') . ' = :folder')
                    ->bind(':element', $element)
                    ->bind(':folder', $folder);
                $storage = json_decode((string) $db->setQuery($query)->loadResult(), true);
                if (is_array($storage) && array_key_exists('whitelabel_protected_keys', $storage)) {
                    unset($storage['whitelabel_protected_keys']);
                    $data = (string) json_encode($storage, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    $update = $db->getQuery(true)
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('custom_data') . ' = :data')
                        ->where($db->quoteName('element') . ' = :element')
                        ->where($db->quoteName('folder') . ' = :folder')
                        ->bind(':data', $data)
                        ->bind(':element', $element)
                        ->bind(':folder', $folder);
                    $db->setQuery($update)->execute();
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
