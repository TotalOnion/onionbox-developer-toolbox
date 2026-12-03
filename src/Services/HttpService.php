<?php

namespace OnionWordpressDeveloperToolbox\Services;

use \WP_Error;
use \WP_Http;
use OnionWordpressDeveloperToolbox\Exceptions\WpHttpException;
use WP_Post;

class HttpService {
    private ?WP_Http $request;
    private string $base_url                         = '';
    private bool $has_scanned_for_suppressed_markets = false;
    private array $suppressed_markets                = [];
    private string $user_agent                       = ONION_WORDPRESS_DEVELOPER_TOOLBOX_USER_AGENT . ' (v' . ONION_WORDPRESS_DEVELOPER_TOOLBOX_VERSION . ')';
    private array $default_headers                   = [];

    public function __construct() {
        $this->request = new WP_Http;

        /* don't use get_site_url() as that can be forced to be the true domain on sites split over multiple instances.
         * The value of base_url can also be set using the set_base_url() method. This is used when the base_url is loaded
         * from the .onionbox-config.json file.
         */
        if ( 
            ($_ENV['LANDO_APP_NAME'] ?? false)
            && ($_ENV['LANDO_DOMAIN'] ?? false)
        ) {
            $this->base_url = sprintf( 'https://%s.%s', $_ENV['LANDO_APP_NAME'], $_ENV['LANDO_DOMAIN'] );
        } else {
            $this->base_url = $this->enforce_https( get_option( 'siteurl' ) );
        }
    }

    public function get_base_url(): string {
        return $this->base_url;
    }

    public function set_base_url( string $base_url ): void {
        $this->base_url = $base_url;
    }

    public static function enforce_https( string $url ): string
    {
        return str_replace('http://', 'https://', $url);
    }

    public function set_default_headers( array $default_headers ): void {
        $this->default_headers = $default_headers;
    } 

    public function get_post_permalink( WP_Post $post ):string {
        return $this->enforce_https(
            preg_replace(
                '/https?:\/\/([^\/]+)/',
                $this->get_base_url(),
                $this->get_language_aware_permalink( $post )
            )
        );
    }

    /**
     * Resolve a permalink in the post's own WPML language.
     *
     * get_permalink() uses the current request language, so translated posts
     * otherwise resolve to the default-language URL and scrape the wrong page.
     */
    private function get_language_aware_permalink( WP_Post $post ): string {
        $language = apply_filters(
            'wpml_element_language_code',
            null,
            array(
                'element_id'   => $post->ID,
                'element_type' => 'post_' . $post->post_type,
            )
        );

        if ( ! $language ) {
            return get_permalink( $post );
        }

        $original_language = apply_filters( 'wpml_current_language', null );
        do_action( 'wpml_switch_language', $language );
        $permalink = get_permalink( $post );
        do_action( 'wpml_switch_language', $original_language );

        return $permalink;
    }

    public function url_is_suppressed( string $url ):bool {
        if ( $this->has_scanned_for_suppressed_markets && empty( $this->suppressed_markets ) ) {
            return false;
        }

        if ( ! is_plugin_active( 'onion-seopress-helper/onion-seopress-helper.php' ) ) {
            $this->has_scanned_for_suppressed_markets = true;
            return false;
        }

        if ( ! $this->has_scanned_for_suppressed_markets ) {
            $suppressed_markets = get_option( ONION_SEOPRESS_HELPER_NAME . '_suppressed_markets' );
            $this->has_scanned_for_suppressed_markets = true;
            if ( !is_array( $suppressed_markets ) || empty( $suppressed_markets ) ) {
                return false;
            }

            $this->suppressed_markets = array_keys( $suppressed_markets );
        }

        foreach ( $this->suppressed_markets as $suppressed_market ) {
            if ( preg_match( '/\/'. $suppressed_market . '\//', $url ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a URL is valid to make requests to
     * 
     * @param string $url The Fully qualified URL to test
     * @return bool
     * @throws WpHttpException
     */
    public static function is_target_url_valid( string $url ):bool {
        if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
            throw new WpHttpException(
                sprintf(
                    'URL "%s" is not valid.',
                    $url,
                )
            );
        }

        return true;
    }

    /**
     * Check URLs for internationalisation like "/ko-kr/제풅-라인업/발렌타인-17년/" and return it urlencoded
     * 
     * @param string $url
     * @return string $sanitized_url
     */
    public static function international_url_sanitize( string $url ): string {
        $path_parts = parse_url( $url );
        if ( ! $path_parts ) {
            throw new WpHttpException(
                sprintf(
                    'parse_url() failed for URL "%s".',
                    $url,
                )
            );
        }
        $path_parts['path'] = preg_replace_callback('/[^\x20-\x7f]/', fn($match) => urlencode($match[0]), $path_parts['path']);

        return self::enforce_https( sprintf(
            '%s://%s%s',
            $path_parts['scheme'],
            $path_parts['host'],
            $path_parts['path'],
        ) );
    }

    /**
     * Check URLs for internationalisation like "/ko-kr/%EC%A0%9C%ED%92%85-%EB%9D%BC%EC%9D%B8%EC%97%85/%EB%B0%9C%EB%A0%8C%ED%83%80%EC%9D%B8-17%EB%85%84/" and return it in human readable form
     * 
     * @param string $url
     * @return string $sanitized_url
     */
    public function international_url_humanize( string $url ): string {
        $path_parts = parse_url( $url );
        if ( ! $path_parts ) {
            throw new WpHttpException(
                sprintf(
                    'parse_url() failed for URL "%s".',
                    $url,
                )
            );
        }
        $path_parts['path'] = preg_replace_callback('/%([A-Fa-f0-9]{2})/', fn($match) => urldecode($match[0]), $path_parts['path']);

        return $this->enforce_https( sprintf(
            '%s://%s%s',
            $path_parts['scheme'],
            $path_parts['host'],
            $path_parts['path'],
        ) );
    }

    /**
     * Add in things like the plugin user-agent, and headers loaded from the local config,
     * and add them in to the options used by the get() and post() methods.
     */
    private function hydrate_request_options( array $options ): array{
        if ( ! ( $options['user-agent'] ?? false ) ) {
            $options['user-agent'] = $this->user_agent;
        }

        $options['headers'] = array_merge(
            $this->default_headers,
            $options['headers'] ?? []
        );

        return $options;
    }

    /**
     * Wrapper for WP_Http
     * 
     * @param string       $url     The request URL.
	 * @param string|array $options Optional. Override the defaults.
     * @return array|WP_Error Array containing 'headers', 'body', 'response', 'cookies', 'filename'.
	 *                        A WP_Error instance upon error. See WP_Http::response() for details.
     */
    public function get( string $url, string|array $options = [] ): array|WP_Error {
        $url     = $this->enforce_https( $url );
        $options = $this->hydrate_request_options( $options );

        // relax SSL verification for local hosts.
        if ( ! array_key_exists( 'sslverify', $options ) && $this->is_local_host_url( $url ) ) {
            $options['sslverify'] = false;
        }

        return $this->request->get( $url, $options );
    }

    private function is_local_host_url( string $url ): bool {
        $parts = parse_url( $url );
        $host = strtolower( $parts['host'] ?? '' );

        if ( ! $host ) {
            return false;
        }

        if ( in_array( $host, [ 'localhost', '127.0.0.1' ], true ) ) {
            return true;
        }

        if ( preg_match( '/(^|\.)test$/', $host ) ) {
            return true;
        }

        if ( in_array( strtolower( (string) ( $_ENV['PANTHEON_ENVIRONMENT'] ?? '' ) ), [ 'local', 'lando' ], true ) ) {
            return true;
        }

        return false;
    }

    /**
	 * Wrapper for WP_Http
	 *
	 * @param string       $url     The request URL.
	 * @param string|array $options Optional. Override the defaults.
	 * @return array|WP_Error Array containing 'headers', 'body', 'response', 'cookies', 'filename'.
	 *                        A WP_Error instance upon error. See WP_Http::response() for details.
	 */
	public function post( $url, $options = array() ) {
        return $this->request->post(
            $this->enforce_https( $url ),
            $this->hydrate_request_options( $options )
        );
    }
}
