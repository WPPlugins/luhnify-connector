<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Luhnify_Client
{
    private const OPT_API_KEY              = 'luhnify_api_key';
    private const OPT_INSTALL_TOKEN        = 'luhnify_install_token';
    private const OPT_REG_TOKEN            = 'luhnify_registration_token';
    private const OPT_REG_TOKEN_EXPIRES_AT = 'luhnify_registration_token_expires_at';

    public function get_api_base_url(): string
    {
        $base = defined('LUHNIFY_API_BASE_URL') ? LUHNIFY_API_BASE_URL : 'https://luhnify.com';

        /**
         * Allows overriding the API base URL in local/testing environments via filter.
         */
        $filtered = (string) apply_filters('luhnify_api_base_url', $base);

        return rtrim($filtered !== '' ? $filtered : $base, '/');
    }

    public function get_site_url(): string
    {
        return home_url('/');
    }

    public function get_wp_email(): string
    {
        return sanitize_email((string) get_option('admin_email', ''));
    }

    public function get_api_key(): string
    {
        return (string) get_option(self::OPT_API_KEY, '');
    }

    public function get_install_token(): string
    {
        return (string) get_option(self::OPT_INSTALL_TOKEN, '');
    }

    public function is_registered(): bool
    {
        return $this->get_install_token() !== '';
    }

    public function is_connected(): bool
    {
        return $this->is_registered() && $this->get_api_key() !== '';
    }

    public function reset_connection(): void
    {
        delete_option(self::OPT_API_KEY);
        delete_option(self::OPT_INSTALL_TOKEN);
        delete_option(self::OPT_REG_TOKEN);
        delete_option(self::OPT_REG_TOKEN_EXPIRES_AT);
    }

    /**
     * @return string|WP_Error
     */
    public function get_or_refresh_registration_token(bool $forceRefresh = false)
    {
        $existingToken = (string) get_option(self::OPT_REG_TOKEN, '');
        $expiresAt     = (int) get_option(self::OPT_REG_TOKEN_EXPIRES_AT, 0);

        if (!$forceRefresh && $existingToken !== '' && time() < ($expiresAt - 15)) {
            return $existingToken;
        }

        $email   = $this->get_wp_email();
        $siteUrl = $this->get_site_url();

        if ($email === '' || $siteUrl === '') {
            return new WP_Error(
                'luhnify_missing_wp_data',
                __('Could not retrieve WordPress email or site URL.', 'luhnify-connector')
            );
        }

        $response = wp_remote_post($this->get_api_base_url() . '/wordpress/token', [
            'timeout' => 15,
            'headers' => [
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'email'    => $email,
                'site_url' => $siteUrl,
            ]),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['registration_token'])) {
            $message = is_array($body) && !empty($body['message'])
                ? (string) $body['message']
                : __('Could not obtain registration token from Luhnify.', 'luhnify-connector');

            return new WP_Error('luhnify_token_error', $message, ['status' => $code, 'body' => $body]);
        }

        $token     = sanitize_text_field((string) $body['registration_token']);
        $expiresIn = isset($body['expires_in']) ? max(30, (int) $body['expires_in']) : 300;

        update_option(self::OPT_REG_TOKEN, $token, false);
        update_option(self::OPT_REG_TOKEN_EXPIRES_AT, time() + $expiresIn, false);

        return $token;
    }

    /**
     * @return true|WP_Error
     */
    public function register_installation(string $registrationToken, string $name, string $legalName)
    {
        $email   = $this->get_wp_email();
        $siteUrl = $this->get_site_url();

        $response = wp_remote_post($this->get_api_base_url() . '/wordpress/register', [
            'timeout' => 15,
            'headers' => [
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'email'              => $email,
                'site_url'           => $siteUrl,
                'registration_token' => $registrationToken,
                'name'               => $name,
                'legal_name'         => $legalName,
            ]),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['install_token'])) {
            $message = is_array($body) && !empty($body['message'])
                ? (string) $body['message']
                : __('Error registering installation in Luhnify.', 'luhnify-connector');

            return new WP_Error('luhnify_register_error', $message, ['status' => $code, 'body' => $body]);
        }

        update_option(self::OPT_INSTALL_TOKEN, sanitize_text_field((string) $body['install_token']), false);
        delete_option(self::OPT_REG_TOKEN);
        delete_option(self::OPT_REG_TOKEN_EXPIRES_AT);

        return true;
    }

    /**
     * @return true|WP_Error
     */
    public function verify_installation(string $validationToken)
    {
        $installToken = $this->get_install_token();

        if ($installToken === '') {
            return new WP_Error(
                'luhnify_missing_install_token',
                __('No prior install_token found to verify.', 'luhnify-connector')
            );
        }

        $response = wp_remote_post($this->get_api_base_url() . '/wordpress/verify', [
            'timeout' => 15,
            'headers' => [
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'install_token'    => $installToken,
                'validation_token' => $validationToken,
            ]),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['api_key'])) {
            $message = is_array($body) && !empty($body['message'])
                ? (string) $body['message']
                : __('Could not verify validation token.', 'luhnify-connector');

            return new WP_Error('luhnify_verify_error', $message, ['status' => $code, 'body' => $body]);
        }

        update_option(self::OPT_API_KEY, sanitize_text_field((string) $body['api_key']), false);

        return true;
    }

    public function sync_api_key(): bool
    {
        $installToken = $this->get_install_token();
        if ($installToken === '') {
            return false;
        }

        $lockKey = 'luhnify_sync_lock_' . md5($installToken);
        if (get_transient($lockKey)) {
            return false;
        }
        set_transient($lockKey, 1, 10);

        $response = wp_remote_post($this->get_api_base_url() . '/wordpress/sync-key', [
            'timeout' => 10,
            'headers' => [
                'Accept'          => 'application/json',
                'X-INSTALL-TOKEN' => $installToken,
                'X-SITE-URL'      => $this->get_site_url(),
            ],
        ]);

        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['api_key'])) {
            return false;
        }

        update_option(self::OPT_API_KEY, sanitize_text_field((string) $body['api_key']), false);
        delete_transient($lockKey);

        return true;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>|WP_Error
     */
    public function authenticated_request(string $method, string $path, array $args = [], bool $isRetry = false)
    {
        if (!$this->is_connected()) {
            return new WP_Error(
                'luhnify_not_connected',
                __('The plugin is not connected to Luhnify yet.', 'luhnify-connector')
            );
        }

        $url = $this->get_api_base_url() . '/' . ltrim($path, '/');

        $headers = array_merge([
            'Accept'          => 'application/json',
            'X-API-KEY'       => $this->get_api_key(),
            'X-INSTALL-TOKEN' => $this->get_install_token(),
            'X-SITE-URL'      => $this->get_site_url(),
        ], $args['headers'] ?? []);

        $requestArgs = array_merge($args, [
            'method'  => strtoupper($method),
            'headers' => $headers,
            'timeout' => $args['timeout'] ?? 15,
        ]);

        $response = wp_remote_request($url, $requestArgs);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code === 401 && !$isRetry && $this->sync_api_key()) {
            return $this->authenticated_request($method, $path, $args, true);
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300) {
            $message = is_array($body) && !empty($body['message'])
                ? (string) $body['message']
                : __('Error communicating with Luhnify.', 'luhnify-connector');

            return new WP_Error('luhnify_http_error', $message, ['status' => $code, 'body' => $body]);
        }

        return is_array($body) ? $body : [];
    }

    /**
     * @return array<string, mixed>|WP_Error
     */
    public function get_subscription()
    {
        return $this->authenticated_request('GET', 'wordpress/subscription');
    }

    /**
     * @return string|WP_Error
     */
    public function get_panel_handoff_url()
    {
        $data = $this->authenticated_request('POST', 'wordpress/panel-link');

        if (is_wp_error($data)) {
            return $data;
        }

        if (!empty($data['url']) && is_string($data['url'])) {
            return esc_url_raw($data['url']);
        }

        if (!empty($data['handoff_url']) && is_string($data['handoff_url'])) {
            return esc_url_raw($data['handoff_url']);
        }

        if (!empty($data['token']) && is_string($data['token'])) {
            $rootUrl = preg_replace('#/api$#', '', $this->get_api_base_url());
            return esc_url_raw(rtrim((string) $rootUrl, '/') . '/auth/handoff/' . rawurlencode($data['token']));
        }

        return new WP_Error(
            'luhnify_invalid_panel_link',
            __('The /wordpress/panel-link response did not include a valid link.', 'luhnify-connector')
        );
    }

    /**
     * @return array<int, array<string, mixed>>|WP_Error
     */
    public function get_countries()
    {
        $cacheKey = 'luhnify_countries_v1';
        $cached   = get_transient($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $data = $this->authenticated_request('GET', 'api/v1/countries');
        if (is_wp_error($data)) {
            return $data;
        }

        // array_is_list() requires PHP 8.1; the plugin supports 8.0.
        $isList    = $data === [] || array_keys($data) === range(0, count($data) - 1);
        $countries = $isList ? $data : (is_array($data['data'] ?? null) ? $data['data'] : []);
        set_transient($cacheKey, $countries, 12 * HOUR_IN_SECONDS);

        return $countries;
    }

    /**
     * @return array<string, mixed>|WP_Error
     */
    public function get_country_documents(string $countryCode)
    {
        $code = strtolower(trim($countryCode));
        if ($code === '') {
            return new WP_Error(
                'luhnify_missing_country',
                __('You must provide a country code.', 'luhnify-connector')
            );
        }

        $cacheKey = 'luhnify_country_docs_' . md5($code);
        $cached   = get_transient($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $data = $this->authenticated_request('GET', 'api/v1/countries/' . rawurlencode($code) . '/documents');
        if (is_wp_error($data)) {
            return $data;
        }

        set_transient($cacheKey, $data, 12 * HOUR_IN_SECONDS);

        return $data;
    }

    /**
     * @return array<string, mixed>|WP_Error
     */
    public function validate_document(string $countryCode, string $documentType, string $documentNumber)
    {
        return $this->authenticated_request('POST', 'api/v1/validate', [
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'country_code'    => strtolower(trim($countryCode)),
                'document_type'   => strtolower(trim($documentType)),
                'document_number' => trim($documentNumber),
            ]),
        ]);
    }
}