<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

/**
 * Checks the <title> and meta description are present, single and a sensible length. Lengths are in
 * characters, a rough stand-in for the pixel width search engines actually truncate at.
 */
class PageMetaValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'meta';

    private const DEFAULT_TITLE_MIN       = 30;
    private const DEFAULT_TITLE_MAX       = 60;
    private const DEFAULT_DESCRIPTION_MIN = 70;
    private const DEFAULT_DESCRIPTION_MAX = 160;

    public function validate( PageSnapshotModel $snapshot ): array {
        $findings = [];

        $titles = [];
        foreach ( $snapshot->xpath()->query( '//head/title' ) as $title ) {
            $titles[] = $snapshot->normalise( $title->textContent );
        }

        if ( ! $titles ) {
            $findings[] = $this->bad( 'title_missing', 'No <title> found in the <head>.' );
        } else {
            if ( count( $titles ) > 1 ) {
                $findings[] = $this->warning( 'title_multiple', sprintf( '%d <title> elements.', count( $titles ) ) );
            }
            $findings = array_merge( $findings, $this->check_length(
                'title',
                $titles[0],
                $this->int_flag( 'title-length-min', self::DEFAULT_TITLE_MIN ),
                $this->int_flag( 'title-length-max', self::DEFAULT_TITLE_MAX )
            ) );
        }

        $descriptions = $snapshot->metas( 'name', 'description' );
        if ( ! $descriptions ) {
            $findings[] = $this->bad( 'description_missing', 'No <meta name="description"> found.' );
        } else {
            if ( count( $descriptions ) > 1 ) {
                $findings[] = $this->warning( 'description_multiple', sprintf( '%d meta descriptions.', count( $descriptions ) ) );
            }
            $findings = array_merge( $findings, $this->check_length(
                'description',
                $descriptions[0],
                $this->int_flag( 'description-length-min', self::DEFAULT_DESCRIPTION_MIN ),
                $this->int_flag( 'description-length-max', self::DEFAULT_DESCRIPTION_MAX )
            ) );
        }

        return $findings;
    }

    private function check_length( string $name, string $value, int $min, int $max ): array {
        $length = mb_strlen( $value );

        if ( $length === 0 ) {
            return [ $this->bad( $name . '_empty', sprintf( 'The %s is empty.', $name ) ) ];
        }
        if ( $length < $min ) {
            return [ $this->warning( $name . '_length', sprintf( 'The %s is %d characters, under the %d recommended: "%s".', $name, $length, $min, $value ) ) ];
        }
        if ( $length > $max ) {
            return [ $this->warning( $name . '_length', sprintf( 'The %s is %d characters, over the %d recommended and may be truncated: "%s".', $name, $length, $max, $value ) ) ];
        }

        return [];
    }
}
