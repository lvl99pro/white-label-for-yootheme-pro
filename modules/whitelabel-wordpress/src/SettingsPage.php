<?php

declare(strict_types=1);

namespace WhiteLabel\Wordpress;

use WhiteLabel\Log;
use WhiteLabel\Settings;

/**
 * Settings → White Label. Visible only to the agency capability; hidden entirely when
 * WHITELABEL_HIDE_SETTINGS is true. Posts go through admin-post.php with a nonce.
 */
final class SettingsPage
{
    private const SLUG = 'whitelabel';
    private const ACTION = 'whitelabel_save';

    /** Media library picker for the logo and icon fields: stores the attachment ID. */
    private const PICKER = <<<'JS'
        document.querySelectorAll('.whitelabel-media').forEach((box) => {
            const input = box.querySelector('input[type=hidden]');
            const img = box.querySelector('img');
            const remove = box.querySelector('.whitelabel-remove');
            let frame;
            box.querySelector('.whitelabel-choose').addEventListener('click', (e) => {
                e.preventDefault();
                frame ??= wp.media({title: box.dataset.title, library: {type: 'image'}, multiple: false, button: {text: box.dataset.button}});
                frame.off('select').on('select', () => {
                    const a = frame.state().get('selection').first().toJSON();
                    input.value = String(a.id);
                    img.src = (a.sizes && a.sizes.medium ? a.sizes.medium : a).url;
                    img.hidden = false;
                    remove.hidden = false;
                });
                frame.open();
            });
            remove.addEventListener('click', (e) => {
                e.preventDefault();
                input.value = '';
                img.removeAttribute('src');
                img.hidden = true;
                remove.hidden = true;
            });
        });
        JS;

    public function __construct(private readonly WordpressPlatform $platform) {}

    public function addMenu(): void
    {
        if (self::hidden()) {
            return;
        }

        add_options_page(
            __('White Label', 'whitelabel'),
            __('White Label', 'whitelabel'),
            $this->platform->settings()->agencyCapability,
            self::SLUG,
            [$this, 'render'],
        );
    }

    /**
     * `admin_enqueue_scripts`: the media library picker, on this page only. The hook name is fixed
     * (Settings screen + slug); listeners are not shared instances, so it is not kept from addMenu.
     */
    public function enqueue(string $hook): void
    {
        if ($hook !== 'settings_page_' . self::SLUG) {
            return;
        }

        wp_enqueue_media();
        wp_register_script('whitelabel-settings', false, ['media-editor'], '1', true);
        wp_enqueue_script('whitelabel-settings');
        wp_add_inline_script('whitelabel-settings', self::PICKER);
    }

    /**
     * `pre_update_option_whitelabel`: wp-admin/options.php lets any `manage_options` user write any
     * option, so a client with that capability (when the agency capability is stricter) could switch
     * the guard off. Only the agency, or WP-CLI, may change the settings.
     */
    public function guardOption(mixed $value, mixed $old): mixed
    {
        if ((defined('WP_CLI') && WP_CLI) || current_user_can($this->platform->settings()->agencyCapability)) {
            return $value;
        }

        Log::write('WARN', 'settings_change_refused', ['user' => get_current_user_id()]);

        return $old;
    }

    public function save(): void
    {
        $settings = $this->platform->settings();

        if (self::hidden() || !current_user_can($settings->agencyCapability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'whitelabel'), 403);
        }
        check_admin_referer(self::ACTION);

        $input = [
            Settings::BRAND => isset($_POST['brand']) ? sanitize_text_field(wp_unslash($_POST['brand'])) : '',
            Settings::HELP_URL => isset($_POST['help_url']) ? trim(wp_unslash($_POST['help_url'])) : '',
            Settings::HIDE_TECHNICAL => isset($_POST['hide_technical']),
            Settings::HIDE_HELP => isset($_POST['hide_help']),
            Settings::LOGO => isset($_POST['logo']) ? sanitize_text_field(wp_unslash($_POST['logo'])) : '',
            Settings::ICON => isset($_POST['icon']) ? sanitize_text_field(wp_unslash($_POST['icon'])) : '',
        ];
        // The agency capability is a server-only setting (constant): a form field could lock the agency out.
        $input = array_diff_key($input, array_flip($settings->locked));
        $result = Settings::validate($input + $settings->toArray());
        // An ID is only valid if it names an image in this site's media library.
        foreach ([Settings::LOGO, Settings::ICON] as $field) {
            $id = $result['values'][$field];
            if (isset($input[$field]) && $id !== '' && $this->platform->imageUrl($id) === '' && !in_array($field, $result['errors'], true)) {
                $result['errors'][] = $field;
            }
        }

        $stored = get_option(WordpressPlatform::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        foreach (array_keys($input) as $field) {
            if (!in_array($field, $result['errors'], true)) {
                $stored[$field] = $result['values'][$field];
            }
        }
        update_option(WordpressPlatform::OPTION, $stored, false);
        $this->platform->refresh();

        Log::write('INFO', 'settings_saved', ['fields' => array_keys($input), 'rejected' => $result['errors'], 'user_id' => get_current_user_id()]);
        $this->redirect($result['errors'] === [] ? 'saved' : 'invalid', $result['errors']);
    }

    public function render(): void
    {
        $settings = $this->platform->settings();
        if (!current_user_can($settings->agencyCapability)) {
            return;
        }

        $notice = isset($_GET['whitelabel']) ? sanitize_key(wp_unslash($_GET['whitelabel'])) : '';
        $rejected = get_transient($this->errorKey());
        delete_transient($this->errorKey());

        echo '<div class="wrap"><h1>' . esc_html__('White Label', 'whitelabel') . '</h1>';

        if ($notice === 'saved') {
            $this->notice('success', __('Settings saved.', 'whitelabel'));
        } elseif ($notice === 'invalid') {
            $fields = is_array($rejected) ? implode(', ', array_map('strval', $rejected)) : '';
            $this->notice('error', sprintf(__('Some values were invalid and were not saved: %s.', 'whitelabel'), $fields));
        }

        echo '<p>' . esc_html__('Shows your brand instead of YOOtheme in the admin. Clients are users who can open the YOOtheme customizer but lack the agency capability:', 'whitelabel')
            . ' <code>' . esc_html($settings->agencyCapability) . '</code>.</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '"><table class="form-table" role="presentation">';

        $this->row(Settings::BRAND, __('Brand name', 'whitelabel'), sprintf(
            '<input type="text" id="whitelabel-brand" name="brand" class="regular-text" maxlength="%d" value="%s"%s>',
            Settings::MAX_BRAND,
            esc_attr($settings->brand),
            $this->lockAttr($settings, Settings::BRAND),
        ), __('Empty keeps the YOOtheme name.', 'whitelabel'), $settings);

        $this->row(Settings::HELP_URL, __('Help URL', 'whitelabel'), sprintf(
            '<input type="url" id="whitelabel-help_url" name="help_url" class="regular-text" placeholder="https://" value="%s"%s>',
            esc_attr($settings->helpUrl),
            $this->lockAttr($settings, Settings::HELP_URL),
        ), __('https only. Empty keeps the YOOtheme help link.', 'whitelabel'), $settings);

        $this->row(Settings::HIDE_TECHNICAL, __('Technical panels', 'whitelabel'), sprintf(
            '<label><input type="checkbox" id="whitelabel-hide_technical" name="hide_technical" value="1"%s%s> %s</label>',
            checked($settings->hideTechnical, true, false),
            $this->lockAttr($settings, Settings::HIDE_TECHNICAL),
            esc_html__('Hide API Key, Advanced, System Check and About from clients, and keep their values unchanged when clients save', 'whitelabel'),
        ), '', $settings);

        $this->row(Settings::HIDE_HELP, __('Help', 'whitelabel'), sprintf(
            '<label><input type="checkbox" id="whitelabel-hide_help" name="hide_help" value="1"%s%s> %s</label>',
            checked($settings->hideHelp, true, false),
            $this->lockAttr($settings, Settings::HIDE_HELP),
            esc_html__('Hide YOOtheme help videos and links from clients', 'whitelabel'),
        ), '', $settings);

        $this->row(
            Settings::LOGO,
            __('Logo', 'whitelabel'),
            $this->mediaControl($settings, Settings::LOGO),
            __('Shown at the top of the customizer sidebar, up to 40 pixels high. Empty shows the brand name.', 'whitelabel'),
            $settings,
        );

        $this->row(
            Settings::ICON,
            __('Admin icon', 'whitelabel'),
            $this->mediaControl($settings, Settings::ICON),
            __('Replaces the YOOtheme icon in the admin menu and admin bar. Only its shape is used, painted in the admin colours: use a square image with a transparent background.', 'whitelabel'),
            $settings,
        );

        echo '</table>';
        submit_button(__('Save Changes', 'whitelabel'));
        echo '</form></div>';
    }

    private function mediaControl(Settings $settings, string $field): string
    {
        $id = $field === Settings::LOGO ? $settings->logo : $settings->icon;
        $preview = $id !== '' ? wp_get_attachment_image_url((int) $id, 'medium') : false;
        $locked = $this->lockAttr($settings, $field);

        return sprintf(
            '<div class="whitelabel-media" data-title="%1$s" data-button="%2$s">'
            . '<input type="hidden" id="whitelabel-%3$s" name="%3$s" value="%4$s"%5$s>'
            . '<img src="%6$s" alt="" style="display:block;max-width:240px;max-height:64px;margin-bottom:8px;background:#f0f0f1"%7$s>'
            . '<button type="button" class="button whitelabel-choose"%5$s>%8$s</button> '
            . '<button type="button" class="button-link whitelabel-remove"%9$s%5$s>%10$s</button></div>',
            esc_attr__('Choose an image', 'whitelabel'),
            esc_attr__('Use this image', 'whitelabel'),
            esc_attr($field),
            esc_attr($id),
            $locked,
            esc_url(is_string($preview) ? $preview : ''),
            is_string($preview) ? '' : ' hidden',
            esc_html__('Choose image', 'whitelabel'),
            $id !== '' ? '' : ' hidden',
            esc_html__('Remove', 'whitelabel'),
        );
    }

    private function row(string $field, string $label, string $control, string $help, Settings $settings): void
    {
        $locked = $settings->isLocked($field)
            ? ' <p class="description">' . esc_html__('Locked in wp-config.php.', 'whitelabel') . '</p>'
            : '';
        $desc = $help !== '' ? '<p class="description">' . esc_html($help) . '</p>' : '';

        // $control is built above from escaped parts only.
        printf('<tr><th scope="row"><label for="whitelabel-%s">%s</label></th><td>%s%s%s</td></tr>', esc_attr($field), esc_html($label), $control, $desc, $locked);
    }

    private function lockAttr(Settings $settings, string $field): string
    {
        return $settings->isLocked($field) ? ' disabled' : '';
    }

    /** @param list<string> $rejected */
    private function redirect(string $notice, array $rejected): never
    {
        if ($rejected !== []) {
            set_transient($this->errorKey(), $rejected, 60);
        }

        wp_safe_redirect(add_query_arg(['page' => self::SLUG, 'whitelabel' => $notice], admin_url('options-general.php')));
        exit;
    }

    private function errorKey(): string
    {
        return 'whitelabel_error_' . get_current_user_id();
    }

    private function notice(string $type, string $message): void
    {
        printf('<div class="notice notice-%s"><p>%s</p></div>', esc_attr($type), esc_html($message));
    }

    private static function hidden(): bool
    {
        return defined('WHITELABEL_HIDE_SETTINGS') && WHITELABEL_HIDE_SETTINGS === true;
    }
}
