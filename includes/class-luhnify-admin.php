<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Luhnify_Admin
{
    public const STYLE_OPTION = 'luhnify_style';

    private Luhnify_Client $client;

    public function __construct(Luhnify_Client $client)
    {
        $this->client = $client;
    }

    public function hooks(): void
    {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_init', [$this, 'handle_actions']);
        add_action('admin_init', [$this, 'register_privacy_policy']);
    }

    public function register_menu(): void
    {
        add_menu_page(
            'Luhnify',
            'Luhnify',
            'manage_options',
            'luhnify-connector',
            [$this, 'render_page'],
            'dashicons-shield-alt',
            58
        );
    }

    /**
     * Suggested text for the site's privacy policy (Settings > Privacy).
     */
    public function register_privacy_policy(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content  = '<p>' . esc_html__(
            'When a visitor uses the Luhnify document validator, the country, document type and document number they type are sent from this site to Luhnify to validate the document. No other visitor data is sent by this plugin.',
            'luhnify-connector'
        ) . '</p>';
        $content .= '<p>' . esc_html__(
            'When the site administrator connects the plugin, the administrator email address, the site URL, and the name and company name entered in the registration form are sent to Luhnify to create the account.',
            'luhnify-connector'
        ) . '</p>';
        $content .= '<p>' . sprintf(
            /* translators: 1: Luhnify privacy policy URL, 2: Luhnify terms URL */
            esc_html__('See the Luhnify privacy policy (%1$s) and terms of service (%2$s).', 'luhnify-connector'),
            esc_url(LUHNIFY_PRIVACY_URL),
            esc_url(LUHNIFY_TERMS_URL)
        ) . '</p>';

        wp_add_privacy_policy_content('Luhnify Connector', wp_kses_post($content));
    }

    /**
     * @return array{border: string, focus: string, valid: string, invalid: string, radius: int}
     */
    public static function style_defaults(): array
    {
        return [
            'border'  => '#cbd5e1',
            'focus'   => '#2563eb',
            'valid'   => '#16a34a',
            'invalid' => '#dc2626',
            'radius'  => 8,
        ];
    }

    /**
     * Only hex colors and a bounded integer survive; nothing else can reach the frontend CSS.
     *
     * @param  array<string, mixed>  $raw
     * @return array{border: string, focus: string, valid: string, invalid: string, radius: int}
     */
    public static function sanitize_style(array $raw): array
    {
        $defaults = self::style_defaults();
        $clean    = $defaults;

        foreach (['border', 'focus', 'valid', 'invalid'] as $key) {
            if (isset($raw[$key]) && is_string($raw[$key])) {
                $color = sanitize_hex_color($raw[$key]);
                if (is_string($color) && $color !== '') {
                    $clean[$key] = $color;
                }
            }
        }

        if (isset($raw['radius'])) {
            $clean['radius'] = max(0, min(32, (int) $raw['radius']));
        }

        return $clean;
    }

    public function handle_actions(): void
    {
        if (!is_admin() || !current_user_can('manage_options')) {
            return;
        }

        $pageUrl = admin_url('admin.php?page=luhnify-connector');

        if (isset($_POST['luhnify_register_submit'])) {
            check_admin_referer('luhnify_register_nonce');

            $name      = trim(sanitize_text_field((string) wp_unslash($_POST['name'] ?? '')));
            $legalName = trim(sanitize_text_field((string) wp_unslash($_POST['legal_name'] ?? '')));
            $consent   = !empty($_POST['luhnify_consent']);

            if ($name === '' || $legalName === '') {
                $this->flash_error(__('Name and Company / Legal name fields are required.', 'luhnify-connector'));
                wp_safe_redirect($pageUrl);
                exit;
            }

            if (!$consent) {
                $this->flash_error(__('You must accept the data transfer to Luhnify to register this site.', 'luhnify-connector'));
                wp_safe_redirect($pageUrl);
                exit;
            }

            // The first contact with Luhnify happens here, after explicit consent.
            $regToken = $this->client->get_or_refresh_registration_token(true);
            if (is_wp_error($regToken)) {
                $this->flash_error($regToken->get_error_message());
                wp_safe_redirect($pageUrl);
                exit;
            }

            $registered = $this->client->register_installation($regToken, $name, $legalName);
            if (is_wp_error($registered)) {
                $this->flash_error($registered->get_error_message());
                wp_safe_redirect($pageUrl);
                exit;
            }

            $this->flash_success(__('Installation registered. Check your email to complete verification.', 'luhnify-connector'));
            wp_safe_redirect($pageUrl);
            exit;
        }

        if (isset($_POST['luhnify_verify_submit'])) {
            check_admin_referer('luhnify_verify_nonce');

            $validationToken = trim(sanitize_text_field((string) wp_unslash($_POST['validation_token'] ?? '')));
            if ($validationToken === '') {
                $this->flash_error(__('Please enter the validation token.', 'luhnify-connector'));
                wp_safe_redirect($pageUrl);
                exit;
            }

            $verified = $this->client->verify_installation($validationToken);
            if (is_wp_error($verified)) {
                $this->flash_error($verified->get_error_message());
            } else {
                $this->flash_success(__('Connection verified successfully.', 'luhnify-connector'));
            }

            wp_safe_redirect($pageUrl);
            exit;
        }

        if (isset($_POST['luhnify_open_panel_submit'])) {
            check_admin_referer('luhnify_open_panel_nonce');

            $handoffUrl = $this->client->get_panel_handoff_url();
            if (is_wp_error($handoffUrl)) {
                $this->flash_error($handoffUrl->get_error_message());
                wp_safe_redirect($pageUrl);
                exit;
            }

            set_transient('luhnify_handoff_url_' . get_current_user_id(), $handoffUrl, 60);
            wp_safe_redirect($pageUrl);
            exit;
        }

        if (isset($_POST['luhnify_reset_submit'])) {
            check_admin_referer('luhnify_reset_nonce');
            $this->client->reset_connection();
            $this->flash_success(__('Connection state reset.', 'luhnify-connector'));
            wp_safe_redirect($pageUrl);
            exit;
        }

        if (isset($_POST['luhnify_save_style_submit'])) {
            check_admin_referer('luhnify_save_style_nonce');

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized in sanitize_style().
            $rawStyle = isset($_POST['luhnify_style']) && is_array($_POST['luhnify_style']) ? wp_unslash($_POST['luhnify_style']) : [];

            update_option(self::STYLE_OPTION, self::sanitize_style($rawStyle), false);
            $this->flash_success(__('Appearance saved.', 'luhnify-connector'));

            wp_safe_redirect($pageUrl);
            exit;
        }

        if (isset($_POST['luhnify_reset_style_submit'])) {
            check_admin_referer('luhnify_reset_style_nonce');

            delete_option(self::STYLE_OPTION);
            $this->flash_success(__('Appearance reset to default.', 'luhnify-connector'));

            wp_safe_redirect($pageUrl);
            exit;
        }
    }

    public function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $userId     = get_current_user_id();
        $errorMsg   = get_transient('luhnify_flash_error_' . $userId);
        $successMsg = get_transient('luhnify_flash_success_' . $userId);
        $handoffUrl = get_transient('luhnify_handoff_url_' . $userId);

        if ($errorMsg) {
            delete_transient('luhnify_flash_error_' . $userId);
        }
        if ($successMsg) {
            delete_transient('luhnify_flash_success_' . $userId);
        }
        if ($handoffUrl) {
            delete_transient('luhnify_handoff_url_' . $userId);
        }
        ?>
        <div class="wrap">
            <h1>Luhnify</h1>

            <?php if (is_string($successMsg) && $successMsg !== '') : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html($successMsg); ?></p></div>
            <?php endif; ?>

            <?php if (is_string($errorMsg) && $errorMsg !== '') : ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html($errorMsg); ?></p></div>
            <?php endif; ?>

            <?php if (!$this->client->is_registered()) : ?>
                <?php $this->render_registration_form(); ?>
            <?php elseif (!$this->client->is_connected()) : ?>
                <?php $this->render_verification_form(); ?>
            <?php else : ?>
                <?php $this->render_connected_dashboard(is_string($handoffUrl) ? $handoffUrl : null); ?>
                <?php $this->render_style_form(); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private function render_registration_form(): void
    {
        $email            = $this->client->get_wp_email();
        $siteUrl          = $this->client->get_site_url();
        $defaultLegalName = (string) get_bloginfo('name');
        ?>
        <p><?php echo esc_html__('Complete your organization details to link this site with Luhnify.', 'luhnify-connector'); ?></p>

        <form method="post" action="">
            <?php wp_nonce_field('luhnify_register_nonce'); ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="luhnify_email"><?php echo esc_html__('Email', 'luhnify-connector'); ?></label></th>
                    <td>
                        <input id="luhnify_email" type="email" class="regular-text"
                               value="<?php echo esc_attr($email); ?>" readonly disabled>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="luhnify_site_url"><?php echo esc_html__('Site URL', 'luhnify-connector'); ?></label></th>
                    <td>
                        <input id="luhnify_site_url" type="url" class="regular-text"
                               value="<?php echo esc_attr($siteUrl); ?>" readonly disabled>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="luhnify_name"><?php echo esc_html__('Name', 'luhnify-connector'); ?></label></th>
                    <td>
                        <input name="name" id="luhnify_name" type="text" class="regular-text" required>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="luhnify_legal_name"><?php echo esc_html__('Company / Legal name', 'luhnify-connector'); ?></label></th>
                    <td>
                        <input name="legal_name" id="luhnify_legal_name" type="text" class="regular-text"
                               value="<?php echo esc_attr($defaultLegalName); ?>" required>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__('Consent', 'luhnify-connector'); ?></th>
                    <td>
                        <label for="luhnify_consent">
                            <input name="luhnify_consent" id="luhnify_consent" type="checkbox" value="1" required>
                            <?php
                            echo wp_kses(
                                sprintf(
                                    /* translators: 1: Luhnify terms URL, 2: Luhnify privacy policy URL */
                                    __('I agree to send the email, site URL, name and company shown above to Luhnify (luhnify.com) to create my account, and I accept the <a href="%1$s" target="_blank" rel="noopener noreferrer">Terms of Service</a> and the <a href="%2$s" target="_blank" rel="noopener noreferrer">Privacy Policy</a>.', 'luhnify-connector'),
                                    esc_url(LUHNIFY_TERMS_URL),
                                    esc_url(LUHNIFY_PRIVACY_URL)
                                ),
                                ['a' => ['href' => [], 'target' => [], 'rel' => []]]
                            );
                            ?>
                        </label>
                        <p class="description"><?php echo esc_html__('Nothing is sent to Luhnify until you submit this form.', 'luhnify-connector'); ?></p>
                    </td>
                </tr>
            </table>

            <?php submit_button(__('Register site in Luhnify', 'luhnify-connector'), 'primary', 'luhnify_register_submit'); ?>
        </form>
        <?php
    }

    private function render_verification_form(): void
    {
        // Read-only prefill from the email link. The action itself is a nonce-protected POST.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $prefill = isset($_GET['luhnify_validation_token']) ? sanitize_text_field(wp_unslash($_GET['luhnify_validation_token'])) : '';
        ?>
        <p>
            <?php
            printf(
                /* translators: %s: site administrator email */
                esc_html__('We sent a verification link to %s.', 'luhnify-connector'),
                '<strong>' . esc_html($this->client->get_wp_email()) . '</strong>'
            );
            ?>
        </p>
        <p>
            <?php
            echo esc_html(
                $prefill !== ''
                    ? __('Your validation token is filled in below. Click "Verify connection" to finish.', 'luhnify-connector')
                    : __('Open the link from your email, or paste the validation token here:', 'luhnify-connector')
            );
            ?>
        </p>

        <form method="post" action="">
            <?php wp_nonce_field('luhnify_verify_nonce'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="luhnify_validation_token"><?php echo esc_html__('Validation token', 'luhnify-connector'); ?></label></th>
                    <td>
                        <input name="validation_token" id="luhnify_validation_token" type="text" class="regular-text"
                               value="<?php echo esc_attr($prefill); ?>" required>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Verify connection', 'luhnify-connector'), 'primary', 'luhnify_verify_submit'); ?>
        </form>

        <form method="post" action="" style="margin-top: 12px;">
            <?php wp_nonce_field('luhnify_reset_nonce'); ?>
            <?php submit_button(__('Cancel and return to registration', 'luhnify-connector'), 'secondary', 'luhnify_reset_submit'); ?>
        </form>
        <?php
    }

    private function render_connected_dashboard(?string $handoffUrl): void
    {
        $subscription = $this->client->get_subscription();
        $confirmReset = 'return confirm(' . wp_json_encode(__('Reset the connection? You will need to register this site again.', 'luhnify-connector')) . ');';
        ?>
        <?php if ($handoffUrl) : ?>
            <div class="notice notice-info">
                <p>
                    <?php echo esc_html__('Link ready:', 'luhnify-connector'); ?>
                    <a href="<?php echo esc_url($handoffUrl); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary">
                        <?php echo esc_html__('Open Luhnify panel in new tab', 'luhnify-connector'); ?>
                    </a>
                </p>
            </div>
        <?php endif; ?>

        <div style="display:flex; gap:10px; align-items:center; margin-bottom:16px;">
            <form method="post" action="" style="margin:0;">
                <?php wp_nonce_field('luhnify_open_panel_nonce'); ?>
                <?php submit_button(__('Generate panel access', 'luhnify-connector'), 'primary', 'luhnify_open_panel_submit', false); ?>
            </form>

            <form method="post" action="" style="margin:0;">
                <?php wp_nonce_field('luhnify_reset_nonce'); ?>
                <?php submit_button(__('Reset connection', 'luhnify-connector'), 'secondary', 'luhnify_reset_submit', false, ['onclick' => $confirmReset]); ?>
            </form>
        </div>

        <hr>
        <h2><?php echo esc_html__('Subscription and usage', 'luhnify-connector'); ?></h2>

        <?php if (is_wp_error($subscription)) : ?>
            <div class="notice notice-error">
                <p><?php echo esc_html($subscription->get_error_message()); ?></p>
            </div>
        <?php else : ?>
            <?php
            // /wordpress/subscription returns these keys at the top level.
            $used      = (int) ($subscription['used'] ?? 0);
            $limit     = isset($subscription['limit']) ? (int) $subscription['limit'] : null;
            $pct       = isset($subscription['usage_percent']) ? (float) $subscription['usage_percent'] : null;
            $unlimited = !empty($subscription['unlimited']);
            ?>
            <table class="widefat striped" style="max-width: 640px;">
                <tbody>
                <tr>
                    <th><?php echo esc_html__('Plan', 'luhnify-connector'); ?></th>
                    <td><?php echo esc_html((string) ($subscription['plan'] ?? __('No plan', 'luhnify-connector'))); ?></td>
                </tr>
                <tr>
                    <th><?php echo esc_html__('Status', 'luhnify-connector'); ?></th>
                    <td><?php echo esc_html((string) ($subscription['status'] ?? __('N/A', 'luhnify-connector'))); ?></td>
                </tr>
                <tr>
                    <th><?php echo esc_html__('Usage', 'luhnify-connector'); ?></th>
                    <td>
                        <?php
                        if ($unlimited) {
                            echo esc_html(number_format_i18n($used) . ' / ' . __('Unlimited', 'luhnify-connector'));
                        } elseif ($limit !== null) {
                            echo esc_html(number_format_i18n($used) . ' / ' . number_format_i18n($limit) . ($pct !== null ? ' (' . number_format_i18n($pct, 1) . '%)' : ''));
                            if ($pct !== null) {
                                printf(
                                    '<br><progress max="100" value="%s" style="width:100%%;max-width:280px;"></progress>',
                                    esc_attr((string) min(100, max(0, $pct)))
                                );
                            }
                        } else {
                            echo esc_html(number_format_i18n($used));
                        }
                        ?>
                    </td>
                </tr>
                <tr>
                    <th><?php echo esc_html__('Overlimit allowed', 'luhnify-connector'); ?></th>
                    <td><?php echo !empty($subscription['overlimit_allowed']) ? esc_html__('Yes', 'luhnify-connector') : esc_html__('No', 'luhnify-connector'); ?></td>
                </tr>
                </tbody>
            </table>
        <?php endif; ?>
        <?php
    }

    private function flash_error(string $message): void
    {
        set_transient('luhnify_flash_error_' . get_current_user_id(), $message, 30);
    }

    private function flash_success(string $message): void
    {
        set_transient('luhnify_flash_success_' . get_current_user_id(), $message, 30);
    }

    private function render_style_form(): void
    {
        $saved = get_option(self::STYLE_OPTION, []);
        $style = self::sanitize_style(is_array($saved) ? $saved : []);
        $fields = [
            'border'  => __('Border color', 'luhnify-connector'),
            'focus'   => __('Focus color', 'luhnify-connector'),
            'valid'   => __('Valid color', 'luhnify-connector'),
            'invalid' => __('Invalid color', 'luhnify-connector'),
        ];
        ?>
        <hr style="margin-top: 28px;">
        <h2><?php echo esc_html__('Validator appearance', 'luhnify-connector'); ?></h2>
        <p class="description">
            <?php echo esc_html__('Customize the colors and corner radius of the document validator.', 'luhnify-connector'); ?>
        </p>

        <form method="post" action="">
            <?php wp_nonce_field('luhnify_save_style_nonce'); ?>
            <table class="form-table" role="presentation">
                <?php foreach ($fields as $key => $label) : ?>
                    <tr>
                        <th scope="row"><label for="luhnify_style_<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                        <td>
                            <input type="color"
                                   id="luhnify_style_<?php echo esc_attr($key); ?>"
                                   name="luhnify_style[<?php echo esc_attr($key); ?>]"
                                   value="<?php echo esc_attr($style[$key]); ?>">
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <th scope="row"><label for="luhnify_style_radius"><?php echo esc_html__('Corner radius (px)', 'luhnify-connector'); ?></label></th>
                    <td>
                        <input type="number" min="0" max="32" step="1" class="small-text"
                               id="luhnify_style_radius"
                               name="luhnify_style[radius]"
                               value="<?php echo esc_attr((string) $style['radius']); ?>">
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Save appearance', 'luhnify-connector'), 'primary', 'luhnify_save_style_submit', false); ?>
        </form>

        <?php if (is_array($saved) && $saved !== []) : ?>
            <form method="post" action="" style="margin-top: 10px;">
                <?php wp_nonce_field('luhnify_reset_style_nonce'); ?>
                <?php submit_button(__('Reset to default styles', 'luhnify-connector'), 'secondary', 'luhnify_reset_style_submit', false); ?>
            </form>
        <?php endif; ?>
        <?php
    }
}
