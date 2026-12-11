<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\WhiteLabel\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use WhiteLabel\IconAssets;
use WhiteLabel\Joomla\BrandLanguage;
use WhiteLabel\Joomla\JoomlaPlatform;
use WhiteLabel\Log;
use WhiteLabel\SaveGuard;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class WhiteLabel extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots at onAfterInitialise with Priority::HIGH; run right after it.
            'onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL],
            'onExtensionBeforeSave' => 'onExtensionBeforeSave',
            'onBeforeCompileHead' => 'onBeforeCompileHead',
        ];
    }

    public function onAfterInitialise(): void
    {
        require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

        $app = $this->getApplication();

        // Admin labels do not depend on YOOtheme being booted in this request.
        if ($app->isClient('administrator')) {
            $platform = new JoomlaPlatform();
            $settings = $platform->settings();
            if ($settings->hasBrand()) {
                try {
                    BrandLanguage::load($app->getLanguage(), $settings->brand, $platform->cacheDir());
                } catch (\RuntimeException $e) {
                    Log::write('WARN', 'admin_language_unavailable', ['reason' => $e->getMessage()]);
                }
            }
        }

        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
    }

    /**
     * The agency icon on YOOtheme's administrator menu item and quick icon (`mod_yootheme_link`), which
     * render whether or not YOOtheme is booted in the request.
     */
    public function onBeforeCompileHead(): void
    {
        $app = $this->getApplication();
        $document = $app->getDocument();
        if (!$app->isClient('administrator') || !$document instanceof HtmlDocument) {
            return;
        }

        $platform = new JoomlaPlatform();
        $icon = $platform->settings()->icon;
        $url = $icon !== '' ? $platform->imageUrl($icon) : '';
        if ($url !== '') {
            $document->getWebAssetManager()->addInlineStyle(IconAssets::joomla($url));
        }
    }

    /**
     * Saves outside YOOtheme's customizer, which its `config.save` guard never sees:
     * - this plugin's own options (com_plugins): agency only, or a client could switch the guard off;
     * - a template style saved through com_templates (`jform[params][config]`): same guard as the
     *   customizer save.
     */
    public function onExtensionBeforeSave(BeforeSaveEvent $event): void
    {
        $table = $event->getItem();
        $platform = new JoomlaPlatform();

        if ($event->getContext() === 'com_plugins.plugin'
            && ($table->element ?? null) === 'whitelabel' && ($table->folder ?? null) === 'system'
            && !$platform->isAgency()) {
            Log::write('WARN', 'settings_change_refused', ['user' => $this->getApplication()->getIdentity()?->id]);
            $table->setError('White Label: only the agency may change these settings.');
            $event->addResult(false);

            return;
        }

        if ($event->getContext() !== 'com_templates.style' || ($table->template ?? null) !== 'yootheme'
            || !$platform->settings()->hideTechnical || !$platform->isClient()) {
            return;
        }

        $params = json_decode((string) ($table->params ?? ''), true);
        $config = is_array($params) && is_string($params['config'] ?? null) ? json_decode($params['config'], true) : null;
        if (!is_array($params) || !is_array($config)) {
            return;
        }

        // YOOtheme is not booted in com_templates requests: read its storage from the database.
        $keys = JoomlaPlatform::protectedKeys();
        $stored = JoomlaPlatform::styleConfig($event->getIsNew() ? 0 : (int) ($table->id ?? 0));
        $result = SaveGuard::apply($config, $stored, $keys);

        $params['config'] = json_encode($result['values'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $table->params = json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($result['reset'] !== []) {
            Log::write('WARN', 'protected_keys_reset', ['keys' => $result['reset'], 'via' => 'com_templates']);
        }
    }
}
