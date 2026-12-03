<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

class PageOpengraphValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'og';

    private const REQUIRED    = [ 'og:title', 'og:type', 'og:image', 'og:url' ];
    private const RECOMMENDED = [ 'og:description', 'og:site_name', 'og:locale' ];
    // Tags that may legitimately appear more than once
    private const REPEATABLE  = [ 'og:image', 'og:locale:alternate' ];

    public function validate( PageSnapshotModel $snapshot ): array {
        $findings = [];
        $tags = [];
        foreach ( array_merge( self::REQUIRED, self::RECOMMENDED ) as $tag ) {
            $tags[ $tag ] = $snapshot->metas( 'property', $tag );
        }

        $missing_required = array_keys( array_filter( $tags, fn( $values, $tag ) => ! $values && in_array( $tag, self::REQUIRED, true ), ARRAY_FILTER_USE_BOTH ) );
        if ( $missing_required ) {
            $findings[] = $this->bad( 'missing_required', sprintf( 'Missing required tags: %s.', implode( ', ', $missing_required ) ) );
        }

        $missing_recommended = array_keys( array_filter( $tags, fn( $values, $tag ) => ! $values && in_array( $tag, self::RECOMMENDED, true ), ARRAY_FILTER_USE_BOTH ) );
        if ( $missing_recommended ) {
            $findings[] = $this->warning( 'missing_recommended', sprintf( 'Missing recommended tags: %s.', implode( ', ', $missing_recommended ) ) );
        }

        foreach ( $tags as $tag => $values ) {
            if ( $values && ! array_filter( $values ) ) {
                $findings[] = $this->bad( 'empty', sprintf( '%s is present but empty.', $tag ) );
            }
            if ( count( $values ) > 1 && ! in_array( $tag, self::REPEATABLE, true ) ) {
                $findings[] = $this->warning( 'duplicate', sprintf( '%s appears %d times.', $tag, count( $values ) ) );
            }
        }

        foreach ( array_filter( $tags['og:image'] ) as $image ) {
            if ( ! preg_match( '#^https?://#i', $image ) ) {
                $findings[] = $this->bad( 'image_invalid', sprintf( 'og:image "%s" is not an absolute http(s) URL.', $image ) );
            }
        }

        $url = $tags['og:url'][0] ?? '';
        if ( $url !== '' ) {
            $expected = $snapshot->canonical_href() ?? $snapshot->url;
            if ( $snapshot->urls->comparable( $url ) !== $snapshot->urls->comparable( $expected ) ) {
                $findings[] = $this->warning( 'url_mismatch', sprintf( 'og:url %s does not match the canonical %s.', $url, $expected ) );
            }
        }

        $locale = $tags['og:locale'][0] ?? '';
        if ( $locale !== '' && $snapshot->locale !== '' && $this->normalise_locale( $locale ) !== $this->normalise_locale( $snapshot->locale ) ) {
            $findings[] = $this->warning( 'locale_mismatch', sprintf( 'og:locale "%s" does not match the page language "%s".', $locale, $snapshot->locale ) );
        }

        return $findings;
    }

    private function normalise_locale( string $locale ): string {
        return strtolower( str_replace( '-', '_', $locale ) );
    }
}
