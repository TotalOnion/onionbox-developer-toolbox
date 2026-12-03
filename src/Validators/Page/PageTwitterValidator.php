<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

class PageTwitterValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'twitter';

    private const VALID_CARDS = [ 'summary', 'summary_large_image', 'app', 'player' ];
    // Twitter falls back to the og: equivalent for these
    private const FALLBACKS   = [
        'twitter:title'       => 'og:title',
        'twitter:description' => 'og:description',
        'twitter:image'       => 'og:image',
    ];

    public function validate( PageSnapshotModel $snapshot ): array {
        $findings = [];

        $cards = $snapshot->metas( 'name', 'twitter:card' );
        if ( ! $cards ) {
            $findings[] = $this->bad( 'missing_card', 'No twitter:card tag found.' );
        } else {
            if ( count( $cards ) > 1 ) {
                $findings[] = $this->warning( 'duplicate', sprintf( 'twitter:card appears %d times.', count( $cards ) ) );
            }
            if ( ! in_array( strtolower( $cards[0] ), self::VALID_CARDS, true ) ) {
                $findings[] = $this->bad( 'invalid_card', sprintf( 'twitter:card "%s" is not one of: %s.', $cards[0], implode( ', ', self::VALID_CARDS ) ) );
            }
        }

        foreach ( self::FALLBACKS as $tag => $og_tag ) {
            $values = $snapshot->metas( 'name', $tag );
            if ( ! $values && ! array_filter( $snapshot->metas( 'property', $og_tag ) ) ) {
                $findings[] = $this->warning( 'missing_tag', sprintf( 'Neither %s nor %s is set.', $tag, $og_tag ) );
                continue;
            }
            if ( $values && ! array_filter( $values ) ) {
                $findings[] = $this->bad( 'empty', sprintf( '%s is present but empty.', $tag ) );
            }
        }

        foreach ( array_filter( $snapshot->metas( 'name', 'twitter:image' ) ) as $image ) {
            if ( ! preg_match( '#^https?://#i', $image ) ) {
                $findings[] = $this->bad( 'image_invalid', sprintf( 'twitter:image "%s" is not an absolute http(s) URL.', $image ) );
            }
        }

        return $findings;
    }
}
