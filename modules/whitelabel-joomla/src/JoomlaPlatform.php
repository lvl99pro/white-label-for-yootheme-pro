<?php

declare(strict_types=1);

namespace WhiteLabel\Joomla;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use WhiteLabel\Platform;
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

    public function storedThemeConfig(): array
    {
        $id = (int) app(Config::class)->get('theme.id');
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id);
        $params = json_decode((string) $db->setQuery($query)->loadResult(), true);
        $config = is_array($params) ? json_decode((string) ($params['config'] ?? ''), true) : null;

        return is_array($config) ? $config : [];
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
    ];
}
