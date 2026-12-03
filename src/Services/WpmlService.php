<?php

namespace OnionWordpressDeveloperToolbox\Services;

use WP_Post;

/**
 * What WPML and the SEOPress helper plugins say about a post's language and markets
 */
class WpmlService {

    // The helper plugins keep their suppressed markets in these options, as market code => true
    private const SUPPRESSED_MARKET_OPTIONS = [
        'onion_seopress_helper_suppressed_markets',
        'pr_seopress_helper_suppressed_markets',
    ];

    /** @var array<string,?WP_Post> Homepage per language code */
    private array $homepages = [];

    public function __construct(
        private HttpService $http_service,
        private UrlService $urls
    ) {}

    public function is_active(): bool {
        return has_filter( 'wpml_active_languages' ) !== false;
    }

    /**
     * @return string[] Lowercase language codes hidden in the WPML settings
     */
    public function hidden_languages(): array {
        $settings = get_option( 'icl_sitepress_settings' );

        return array_map( 'strtolower', (array) ( $settings['hidden_languages'] ?? [] ) );
    }

    /**
     * @return string[] Lowercase market codes suppressed in either SEOPress helper
     */
    public function suppressed_markets(): array {
        $markets = [];
        foreach ( self::SUPPRESSED_MARKET_OPTIONS as $option ) {
            $markets = array_merge( $markets, array_keys( (array) ( get_option( $option ) ?: [] ) ) );
        }

        return array_values( array_unique( array_map( 'strtolower', $markets ) ) );
    }

    public function language_of( WP_Post $post ): string {
        $language = apply_filters(
            'wpml_element_language_code',
            null,
            [ 'element_id' => $post->ID, 'element_type' => 'post_' . $post->post_type ]
        );

        return $language ? strtolower( (string) $language ) : '';
    }

    /**
     * Language and market details for a post, in the shape PageSnapshotModel expects
     *
     * @param bool $with_markets Work out every market's URL for the post. Costs a permalink per market, so only when needed
     * @return array{language:string, language_tags:string[], locale:string, markets:array}
     */
    public function describe( WP_Post $post, bool $with_markets ): array {
        $details = [ 'language' => '', 'language_tags' => [], 'locale' => get_locale(), 'markets' => [] ];

        if ( ! $this->is_active() ) {
            return $details;
        }

        $own = $this->language_of( $post );
        $details['language'] = $own;
        $details['language_tags'] = $own ? [ $own ] : [];

        $active = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );
        $active = is_array( $active ) ? $active : [];
        $hidden = array_merge( $this->hidden_languages(), $this->suppressed_markets() );

        $markets = [];
        foreach ( $active as $code => $language ) {
            $code = strtolower( (string) $code );
            $locale = (string) ( $language['default_locale'] ?? '' );
            $market = [
                'codes'  => array_values( array_unique( array_filter( [
                    $code,
                    strtolower( (string) ( $language['tag'] ?? '' ) ),
                    strtolower( str_replace( '_', '-', $locale ) ),
                ] ) ) ),
                'url'    => null,
                'home'   => null,
                'hidden' => in_array( $code, $hidden, true ),
            ];

            if ( $code === $own && $locale ) {
                $details['locale'] = $locale;
            }
            if ( $code === $own ) {
                $details['language_tags'] = $market['codes'];
            }

            if ( $with_markets ) {
                $market['url'] = $this->translated_url( $post, $code, $own );
                $market['home'] = $this->home_url_for( $code );
            }

            $markets[ $code ] = $market;
        }

        // Hidden languages are not offered to visitors, but must still be recognised if they leak out
        foreach ( $hidden as $code ) {
            $markets[ $code ] ??= [ 'codes' => [ $code ], 'url' => null, 'home' => null, 'hidden' => true ];
        }

        $details['markets'] = $markets;

        return $details;
    }

    /**
     * The static homepage a path is the home of, e.g. "/" or "/en" or "/en-us/", in any market. Null if the path is not a home.
     * url_to_postid() cannot do this: it only recognises the home page as a full URL, and not per language.
     */
    public function homepage_for_path( string $path ): ?WP_Post {
        $homepage_id = (int) get_option( 'page_on_front' );
        if ( get_option( 'show_on_front' ) !== 'page' || ! $homepage_id ) {
            return null;
        }

        $wanted = rtrim( (string) strtok( $path, '?' ), '/' );
        if ( $wanted === '' ) {
            $homepage = get_post( $homepage_id );

            return $homepage instanceof WP_Post ? $homepage : null;
        }

        $active = $this->is_active() ? apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] ) : [];
        foreach ( array_keys( is_array( $active ) ? $active : [] ) as $code ) {
            $homepage = $this->homepage_in( strtolower( (string) $code ) );
            if ( $homepage && rtrim( (string) parse_url( $this->http_service->get_post_permalink( $homepage ), PHP_URL_PATH ), '/' ) === $wanted ) {
                return $homepage;
            }
        }

        return null;
    }

    private function homepage_in( string $code ): ?WP_Post {
        if ( array_key_exists( $code, $this->homepages ) ) {
            return $this->homepages[ $code ];
        }

        $homepage = null;
        $homepage_id = (int) get_option( 'page_on_front' );
        if ( get_option( 'show_on_front' ) === 'page' && $homepage_id ) {
            $translated_id = apply_filters( 'wpml_object_id', $homepage_id, 'page', false, $code );
            $translated = $translated_id ? get_post( (int) $translated_id ) : null;
            $homepage = $translated instanceof WP_Post && $translated->post_status === 'publish' ? $translated : null;
        }

        return $this->homepages[ $code ] = $homepage;
    }

    /**
     * The home page of a market. wpml_permalink() returns the bare site root for a language's home,
     * so the translated homepage's own permalink is used where there is one.
     */
    private function home_url_for( string $code ): ?string {
        $homepage = $this->homepage_in( $code );
        if ( $homepage ) {
            return $this->http_service->get_post_permalink( $homepage );
        }

        $home = apply_filters( 'wpml_permalink', home_url( '/' ), $code, true );

        return $home ? ( $this->urls->to_local_url( (string) $home ) ?? (string) $home ) : null;
    }

    private function translated_url( WP_Post $post, string $code, string $own ): ?string {
        $translated_id = $code === $own
            ? $post->ID
            : apply_filters( 'wpml_object_id', $post->ID, $post->post_type, false, $code );

        $translated = $translated_id ? get_post( (int) $translated_id ) : null;
        if ( ! $translated instanceof WP_Post || $translated->post_status !== 'publish' ) {
            return null;
        }

        return $this->http_service->get_post_permalink( $translated );
    }
}
