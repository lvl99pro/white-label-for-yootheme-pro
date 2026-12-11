<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\WhiteLabel\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use WhiteLabel\Joomla\BrandLanguage;
use WhiteLabel\Joomla\JoomlaPlatform;
use WhiteLabel\Log;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class WhiteLabel extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // YOOtheme boots at onAfterInitialise with Priority::HIGH; run right after it.
        return ['onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL]];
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
}
