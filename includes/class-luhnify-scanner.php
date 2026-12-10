<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Luhnify_Scanner
{
    private Luhnify_Client $client;

    public function __construct(Luhnify_Client $client)
    {
        $this->client = $client;
    }

    public function hooks(): void
    {
        add_shortcode('luhnify_validator', [$this, 'render_shortcode']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);

        add_action('wp_ajax_luhnify_get_countries', [$this, 'ajax_get_countries']);
        add_action('wp_ajax_nopriv_luhnify_get_countries', [$this, 'ajax_get_countries']);

        add_action('wp_ajax_luhnify_get_country_documents', [$this, 'ajax_get_country_documents']);
        add_action('wp_ajax_nopriv_luhnify_get_country_documents', [$this, 'ajax_get_country_documents']);

        add_action('wp_ajax_luhnify_validate', [$this, 'ajax_validate']);
        add_action('wp_ajax_nopriv_luhnify_validate', [$this, 'ajax_validate']);
    }

    public function register_assets(): void
    {
        wp_register_style(
                'luhnify-scan',
                LUHNIFY_WP_URL . 'assets/css/luhnify-scan.css',
                [],
                LUHNIFY_WP_VERSION
        );

        $savedStyle = get_option(Luhnify_Admin::STYLE_OPTION, []);
        if (is_array($savedStyle) && $savedStyle !== []) {
            $style = Luhnify_Admin::sanitize_style($savedStyle);
            wp_add_inline_style(
                'luhnify-scan',
                sprintf(
                    '.luhnify-validator{--luhnify-border:%1$s;--luhnify-focus:%2$s;--luhnify-valid:%3$s;--luhnify-invalid:%4$s;--luhnify-radius:%5$dpx;}',
                    $style['border'],
                    $style['focus'],
                    $style['valid'],
                    $style['invalid'],
                    $style['radius']
                )
            );
        }

        wp_register_script(
                'luhnify-scan',
                LUHNIFY_WP_URL . 'assets/js/luhnify-scan.js',
                [],
                LUHNIFY_WP_VERSION,
                true
        );

        wp_localize_script('luhnify-scan', 'LuhnifyScanConfig', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('luhnify_scan_nonce'),
                'i18n'    => [
                        'selectCountry'           => __('Select a country', 'luhnify-connector'),
                        'loadingCountries'        => __('Loading countries...', 'luhnify-connector'),
                        'errorLoadingCountries'   => __('Could not load countries.', 'luhnify-connector'),
                        'selectCountryFirst'      => __('Select a country first', 'luhnify-connector'),
                        'selectDocType'           => __('Select document type', 'luhnify-connector'),
                        'loadingDocTypes'         => __('Loading document types...', 'luhnify-connector'),
                        'errorLoadingDocTypes'    => __('Could not load document types.', 'luhnify-connector'),
                        'selectCountryAndDocType' => __('Select a country and document type before validating.', 'luhnify-connector'),
                        'invalidDocument'         => __('Invalid document.', 'luhnify-connector'),
                        'validationError'         => __('Could not validate document.', 'luhnify-connector'),
                        'networkError'            => __('Network error during validation.', 'luhnify-connector'),
                        'sessionExpired'          => __('The page has expired. Please reload it and try again.', 'luhnify-connector'),
                        'tooManyRequests'         => __('Too many requests. Please wait a moment and try again.', 'luhnify-connector'),
                ],
        ]);
    }

    /**
     * Usage: [luhnify_validator country="es" doc_type="dni" lock_country="1" lock_doc_type="1" name="customer_dni" required="1"]
     *
     * @param  array<string, string>  $atts
     */
    public function render_shortcode(array $atts = []): string
    {
        $atts = shortcode_atts([
                'country'       => '',
                'doc_type'      => '',
                'name'          => 'luhnify_document_number',
                'id'            => '',
                'required'      => '0',
                'lock_country'  => '0',
                'lock_doc_type' => '0',
        ], $atts, 'luhnify_validator');

        wp_enqueue_style('luhnify-scan');
        wp_enqueue_script('luhnify-scan');

        $uid         = $atts['id'] !== '' ? $atts['id'] : 'luhnify-' . wp_generate_uuid4();
        $countryVal  = strtolower(trim($atts['country']));
        $docTypeVal  = strtolower(trim($atts['doc_type']));
        $required    = $atts['required'] === '1' ? ' required' : '';
        $hideCountry = $atts['lock_country'] === '1' && $countryVal !== '';
        $hideDocType = $atts['lock_doc_type'] === '1' && $docTypeVal !== '';

        ob_start();
        ?>
        <div class="luhnify-validator"
             data-luhnify-default-country="<?php echo esc_attr($countryVal); ?>"
             data-luhnify-default-doc-type="<?php echo esc_attr($docTypeVal); ?>">

            <?php if ($hideCountry) : ?>
                <input type="hidden"
                       id="<?php echo esc_attr($uid . '_country'); ?>"
                       value="<?php echo esc_attr($countryVal); ?>"
                       data-luhnify-country-input />
            <?php else : ?>
                <div class="luhnify-row">
                    <label class="luhnify-label" for="<?php echo esc_attr($uid . '_country'); ?>">
                        <?php echo esc_html__('Country', 'luhnify-connector'); ?>
                    </label>
                    <select id="<?php echo esc_attr($uid . '_country'); ?>"
                            class="luhnify-control luhnify-country-select"
                            data-luhnify-country-input<?php echo $atts['lock_country'] === '1' ? ' disabled' : ''; ?>>
                        <option value=""><?php echo esc_html__('Loading countries...', 'luhnify-connector'); ?></option>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($hideDocType) : ?>
                <input type="hidden"
                       id="<?php echo esc_attr($uid . '_doc_type'); ?>"
                       value="<?php echo esc_attr($docTypeVal); ?>"
                       data-luhnify-doc-type-input />
            <?php else : ?>
                <div class="luhnify-row">
                    <label class="luhnify-label" for="<?php echo esc_attr($uid . '_doc_type'); ?>">
                        <?php echo esc_html__('Document type', 'luhnify-connector'); ?>
                    </label>
                    <select id="<?php echo esc_attr($uid . '_doc_type'); ?>"
                            class="luhnify-control luhnify-doc-type-select"
                            data-luhnify-doc-type-input<?php echo $atts['lock_doc_type'] === '1' ? ' disabled' : ''; ?>>
                        <option value=""><?php echo esc_html__('Select a country first', 'luhnify-connector'); ?></option>
                    </select>
                </div>
            <?php endif; ?>

            <div class="luhnify-row">
                <label class="luhnify-label" for="<?php echo esc_attr($uid . '_number'); ?>">
                    <?php echo esc_html__('Document number', 'luhnify-connector'); ?>
                </label>
                <div class="luhnify-input-wrap">
                    <input type="text"
                           id="<?php echo esc_attr($uid . '_number'); ?>"
                           name="<?php echo esc_attr($atts['name']); ?>"
                           class="luhnify-control luhnify-document-input"
                           data-luhnify-validate="1"<?php echo esc_attr($required); ?> />
                    <span class="luhnify-spinner" aria-hidden="true"></span>
                </div>
            </div>

            <div class="luhnify-feedback" aria-live="polite" hidden></div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    public function ajax_get_countries(): void
    {
        check_ajax_referer('luhnify_scan_nonce', 'nonce');

        $countries = $this->client->get_countries();
        if (is_wp_error($countries)) {
            wp_send_json_error(['message' => $countries->get_error_message()], 502);
        }

        wp_send_json_success($countries);
    }

    public function ajax_get_country_documents(): void
    {
        check_ajax_referer('luhnify_scan_nonce', 'nonce');

        $countryCode = strtolower(trim(sanitize_text_field((string) wp_unslash($_POST['country_code'] ?? ''))));
        if ($countryCode === '') {
            wp_send_json_error(['message' => __('Missing country_code.', 'luhnify-connector')], 400);
        }

        $docs = $this->client->get_country_documents($countryCode);
        if (is_wp_error($docs)) {
            wp_send_json_error(['message' => $docs->get_error_message()], 502);
        }

        wp_send_json_success($docs);
    }

    /**
     * Per-IP throttle. The AJAX endpoints are public by design (the validator runs for
     * visitors) and every validation consumes the site's quota, so abuse must be limited.
     */
    private function throttle(string $action, int $max, int $windowSeconds): void
    {
        $ip    = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $key   = 'luhnify_rl_' . $action . '_' . md5($ip);
        $count = (int) get_transient($key);

        if ($count >= $max) {
            wp_send_json_error(['message' => __('Too many requests. Please wait a moment and try again.', 'luhnify-connector')], 429);
        }

        set_transient($key, $count + 1, $windowSeconds);
    }

    public function ajax_validate(): void
    {
        check_ajax_referer('luhnify_scan_nonce', 'nonce');
        $this->throttle('validate', 20, MINUTE_IN_SECONDS);

        $countryCode    = strtolower(trim(sanitize_text_field((string) wp_unslash($_POST['country_code'] ?? ''))));
        $documentType   = strtolower(trim(sanitize_text_field((string) wp_unslash($_POST['document_type'] ?? ''))));
        $documentNumber = trim(sanitize_text_field((string) wp_unslash($_POST['document_number'] ?? '')));

        if ($countryCode === '' || $documentType === '' || $documentNumber === '') {
            wp_send_json_error([
                    'message' => __('country_code, document_type, and document_number are required.', 'luhnify-connector'),
            ], 400);
        }

        $result = $this->client->validate_document($countryCode, $documentType, $documentNumber);
        if (is_wp_error($result)) {
            wp_send_json_error([
                    'message' => $result->get_error_message(),
                    'data'    => $result->get_error_data(),
            ], 502);
        }

        wp_send_json_success($result);
    }
}