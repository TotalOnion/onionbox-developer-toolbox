<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use DOMElement;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

/**
 * Checks the hreflang alternates. The expected set is every market the post is translated into,
 * minus hidden and suppressed markets and any listed in --hreflang-ignore-languages.
 */
class PageHreflangValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'hreflang';

    private const VALID_CODE = '/^(x-default|[a-z]{2,3}(-[a-z]{4})?(-([a-z]{2}|\d{3}))?)$/';

    public function validate( PageSnapshotModel $snapshot ): array {
        $urls = $snapshot->urls;
        $visible_markets = array_filter( $snapshot->markets, fn( array $market ) => ! $market['hidden'] );

        $links = array_filter(
            $snapshot->links_with_rel( 'alternate' ),
            fn( DOMElement $link ) => $link->hasAttribute( 'hreflang' )
        );

        if ( ! $links ) {
            return count( $visible_markets ) > 1
                ? [ $this->bad( 'missing', sprintf( 'No hreflang tags, but the site has %d markets.', count( $visible_markets ) ) ) ]
                : [];
        }

        $findings = [];
        $found = []; // code => hrefs
        foreach ( $links as $link ) {
            $code = strtolower( trim( $link->getAttribute( 'hreflang' ) ) );
            $href = trim( $link->getAttribute( 'href' ) );

            if ( ! preg_match( self::VALID_CODE, $code ) ) {
                $findings[] = $this->bad( 'invalid_code', sprintf( 'hreflang "%s" is not a valid language code (expected e.g. "en", "en-us" or "x-default").', $code ) );
            }
            if ( ! preg_match( '#^https?://#i', $href ) ) {
                $findings[] = $this->bad( 'invalid_url', sprintf( 'hreflang "%s" has a href "%s" that is not an absolute http(s) URL.', $code, $href ) );
                continue;
            }
            $found[ $code ][] = $href;
        }

        foreach ( $found as $code => $hrefs ) {
            if ( count( $hrefs ) > 1 ) {
                $findings[] = $this->bad( 'duplicate', sprintf( 'hreflang "%s" appears %d times (%s).', $code, count( $hrefs ), implode( ', ', $hrefs ) ) );
            }
        }

        if ( ! isset( $found['x-default'] ) ) {
            $findings[] = $this->warning( 'x_default_missing', 'No hreflang="x-default" tag.' );
        }

        $page_path = $urls->comparable( $snapshot->url );
        // An x-default pointing at this very page already lists the page, so it needs no tag of its own language
        $default_is_this_page = in_array( $page_path, array_map( fn( string $href ) => $urls->comparable( $href ), $found['x-default'] ?? [] ), true );

        if ( $snapshot->language_tags ) {
            $has_self = $default_is_this_page;
            foreach ( $snapshot->language_tags as $tag ) {
                foreach ( $found[ $tag ] ?? [] as $href ) {
                    $has_self = $has_self || $urls->comparable( $href ) === $page_path;
                }
            }
            if ( ! $has_self ) {
                $findings[] = $this->bad( 'self_missing', sprintf( 'No hreflang tag points at this page itself (expected one of: %s).', implode( ', ', $snapshot->language_tags ) ) );
            }
        }

        $ignored = $this->csv_flag( 'hreflang-ignore-languages' );
        foreach ( $visible_markets as $code => $market ) {
            if ( $market['url'] === null || in_array( $code, $ignored, true ) ) {
                continue;
            }

            $present = array_values( array_intersect( $market['codes'], array_keys( $found ) ) );
            if ( ! $present ) {
                if ( $default_is_this_page && $urls->comparable( $market['url'] ) === $page_path ) {
                    continue;
                }

                $findings[] = $this->bad( 'missing_market', sprintf( 'No hreflang for market "%s" (expected %s -> %s).', $code, implode( ' or ', $market['codes'] ), $market['url'] ) );
                continue;
            }

            $expected_path = $urls->comparable( $market['url'] );
            $paths = array_map( fn( string $href ) => $urls->comparable( $href ), $found[ $present[0] ] );
            if ( ! in_array( $expected_path, $paths, true ) ) {
                $findings[] = $this->bad( 'wrong_url', sprintf( 'hreflang "%s" points to %s, but the translation is %s.', $present[0], $found[ $present[0] ][0], $market['url'] ) );
            }
        }

        foreach ( $snapshot->markets as $code => $market ) {
            if ( $market['hidden'] && array_intersect( $market['codes'], array_keys( $found ) ) ) {
                $findings[] = $this->bad( 'hidden_market', sprintf( 'hreflang for market "%s" is listed, but that market is hidden or suppressed.', $code ) );
            }
        }

        return $findings;
    }
}
