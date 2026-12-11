<?php

declare(strict_types=1);

namespace WhiteLabel\Joomla;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use WhiteLabel\Platform;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\Settings;
use YOOtheme\Config;

use function YOOtheme\app;

/**
 * Joomla: settings are this plugin's params (its options form); locks are the WHITELABEL_*
 * constants, which an agency defines in defines.php / administrator/defines.php.
 * Agency = the ACL action `core.admin` (Super Users) unless WHITELABEL_AGENCY_CAP says otherwise.
 */
final class JoomlaPlatform implements Platform
{
    public const AGENCY_DEFAULT = 'core.admin';

    private ?Settings $settings = null;

    public function settings(): Settings
    {
        if ($this->settings === null) {
            $plugin = PluginHelper::getPlugin('system', 'whitelabel');
            $params = is_object($plugin) && isset($plugin->params) ? json_decode((string) $plugin->params, true) : [];
            $params = is_array($params) ? $params : [];

            $this->settings = Settings::from($params + [Settings::AGENCY_CAPABILITY => self::AGENCY_DEFAULT], self::locks());
        }

        return $this->settings;
    }

    public function isClient(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        // core.edit on com_templates is the permission YOOtheme checks to open the customizer.
        return $user !== null
            && $user->authorise('core.edit', 'com_templates')
            && !$user->authorise($this->settings()->agencyCapability);
    }

    public function isAgency(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        return $user !== null && $user->authorise($this->settings()->agencyCapability);
    }

    public function storedThemeConfig(): array
    {
        return self::styleConfig((int) app(Config::class)->get('theme.id'));
    }

    /**
     * Protected keys for saves outside the customizer (com_templates), where YOOtheme is not booted:
     * reads YOOtheme's storage straight from the custom_data of its system plugin.
     *
     * @return list<string>
     */
    public static function protectedKeys(): array
    {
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

        return ProtectedKeyStore::merge(is_array($storage) ? ($storage[ProtectedKeyStore::STORAGE_KEY] ?? null) : null);
    }

    /**
     * Theme config stored in a template style; `$id = 0` reads the site's default YOOtheme style
     * (the baseline for a new style a client creates, e.g. "Save as Copy").
     *
     * @return array<mixed>
     */
    public static function styleConfig(int $id): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__template_styles'));
        if ($id > 0) {
            $query->where($db->quoteName('id') . ' = :id')->bind(':id', $id);
        } else {
            $template = 'yootheme';
            $query->where($db->quoteName('client_id') . ' = 0')
                ->where($db->quoteName('template') . ' = :template')
                ->bind(':template', $template)
                ->order($db->quoteName('home') . ' DESC, ' . $db->quoteName('id'));
        }
        $params = json_decode((string) $db->setQuery($query, 0, 1)->loadResult(), true);
        $config = is_array($params) ? json_decode((string) ($params['config'] ?? ''), true) : null;

        return is_array($config) ? $config : [];
    }

    public function imageUrl(string $ref): string
    {
        return self::imagePath($ref, JPATH_ROOT) !== null
            ? rtrim(Uri::root(true), '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $ref)))
            : '';
    }

    /**
     * The file behind a `media` field value (a path under `images/`, Settings::validate), or null when
     * it is missing or resolves outside `images/` (e.g. through a symlink).
     */
    public static function imagePath(string $ref, string $root): ?string
    {
        if (!str_starts_with($ref, 'images/')) {
            return null;
        }
        $images = realpath($root . '/images');
        $file = realpath($root . '/' . $ref);

        return $images !== false && $file !== false && str_starts_with($file, $images . DIRECTORY_SEPARATOR) && is_file($file)
            ? $file
            : null;
    }

    public function cacheDir(): string
    {
        // Regenerated on demand, so Joomla's "Clear Cache" is harmless.
        return JPATH_ROOT . '/cache/whitelabel';
    }

    /** @return array<string, mixed> */
    public static function locks(): array
    {
        $locks = [];
        foreach (self::LOCKS as $constant => $field) {
            if (defined($constant)) {
                $locks[$field] = constant($constant);
            }
        }

        return $locks;
    }

    private const LOCKS = [
        'WHITELABEL_NAME' => Settings::BRAND,
        'WHITELABEL_HELP_URL' => Settings::HELP_URL,
        'WHITELABEL_HIDE_TECHNICAL' => Settings::HIDE_TECHNICAL,
        'WHITELABEL_HIDE_HELP' => Settings::HIDE_HELP,
        'WHITELABEL_AGENCY_CAP' => Settings::AGENCY_CAPABILITY,
        'WHITELABEL_LOGO' => Settings::LOGO,
        'WHITELABEL_ICON' => Settings::ICON,
    ];
}
