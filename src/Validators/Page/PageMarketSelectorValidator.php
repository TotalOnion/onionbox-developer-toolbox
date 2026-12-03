<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use DOMElement;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

/**
 * Checks the market selector lists every visible market, links to the equivalent page where there is
 * one, and does not list hidden or suppressed markets. The links themselves are not requested.
 */
class PageMarketSelectorValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'market_selector';

    // Pass --market-selector=none for a site without one, or your own XPath selecting the <a> elements
    public const DEFAULT_SELECTOR = "//*[contains(concat(' ', normalize-space(@class), ' '), ' market-selector ')]//a[@href]";

    public function validate( PageSnapshotModel $snapshot ): array {
        $selector = (string) ( $this->flags['market-selector'] ?? self::DEFAULT_SELECTOR );
        $visible = array_filter( $snapshot->markets, fn( array $market ) => ! $market['hidden'] );
        if ( $selector === 'none' || count( $visible ) < 2 ) {
            return [];
        }

        $nodes = @$snapshot->xpath()->query( $selector );
        if ( ! $nodes || ! $nodes->length ) {
            return [ $this->bad( 'missing', sprintf( 'No market selector links found using "%s".', $selector ) ) ];
        }

        $urls = $snapshot->urls;
        $findings = [];
        $links = []; // comparable path => true; the selector is usually on the page more than once
        foreach ( $nodes as $node ) {
            // A custom --market-selector XPath may select something other than an <a>
            if ( ! $node instanceof DOMElement ) {
                continue;
            }

            $href = trim( $node->getAttribute( 'href' ) );
            $absolute = $href === '' || $href[0] === '#' ? null : $urls->resolve( $snapshot->url, $href );
            if ( ! $absolute ) {
                $findings[] = $this->bad( 'invalid_link', sprintf( 'Market selector has a link with an empty or invalid href "%s".', $href ) );
                continue;
            }
            $links[ $urls->comparable( $absolute ) ] = $absolute;
        }

        // Matching a link to a market by its path only works when markets live in directories (/en-us/)
        $homes = [];
        foreach ( $snapshot->markets as $code => $market ) {
            if ( $market['home'] ) {
                $homes[ $code ] = rtrim( $urls->comparable( $market['home'] ), '/' ) . '/';
            }
        }
        if ( in_array( '/', $homes, true ) ) {
            return $findings;
        }

        foreach ( $snapshot->markets as $code => $market ) {
            if ( ! isset( $homes[ $code ] ) ) {
                continue;
            }

            $market_links = array_filter( $links, fn( $absolute, $path ) => $this->belongs_to( $path, $code, $homes ), ARRAY_FILTER_USE_BOTH );

            if ( $market['hidden'] ) {
                if ( $market_links ) {
                    $findings[] = $this->bad( 'hidden_market', sprintf( 'Market selector links to market "%s", which is hidden or suppressed.', $code ) );
                }
                continue;
            }

            // Selectors usually show the current market as plain text rather than a link
            if ( $code === $snapshot->language ) {
                continue;
            }

            if ( ! $market_links ) {
                $findings[] = $this->bad( 'missing_market', sprintf( 'Market selector has no link to market "%s".', $code ) );
            } elseif ( $market['url'] !== null && ! isset( $market_links[ $urls->comparable( $market['url'] ) ] ) ) {
                $findings[] = $this->warning( 'not_equivalent_page', sprintf( 'Market selector links market "%s" to %s rather than the equivalent page %s.', $code, reset( $market_links ), $market['url'] ) );
            }
        }

        return $findings;
    }

    /**
     * The market whose home path is the longest prefix of the link path owns the link
     *
     * @param array<string,string> $homes market code => home path with a trailing slash
     */
    private function belongs_to( string $path, string $code, array $homes ): bool {
        $path = rtrim( $path, '/' ) . '/';
        $best = null;
        foreach ( $homes as $candidate => $home ) {
            if ( str_starts_with( $path, $home ) && ( $best === null || strlen( $home ) > strlen( $homes[ $best ] ) ) ) {
                $best = $candidate;
            }
        }

        return $best === $code;
    }
}
