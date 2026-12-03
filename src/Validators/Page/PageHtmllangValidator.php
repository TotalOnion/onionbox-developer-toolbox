<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

class PageHtmllangValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'htmllang';

    public function validate( PageSnapshotModel $snapshot ): array {
        $lang = trim( (string) $snapshot->xpath()->evaluate( 'string(//html/@lang)' ) );
        if ( $lang === '' ) {
            return [ $this->bad( 'missing', 'The <html> element has no lang attribute.' ) ];
        }

        $expected = $snapshot->language_tags;
        if ( $snapshot->locale !== '' ) {
            $expected[] = $this->normalise( $snapshot->locale );
        }
        $expected = array_values( array_unique( $expected ) );
        if ( ! $expected ) {
            return [];
        }

        $actual = $this->normalise( $lang );
        if ( in_array( $actual, $expected, true ) ) {
            return [];
        }

        // en vs en-us is a region difference; en vs ko is the wrong language
        $primaries = array_map( fn( string $tag ) => explode( '-', $tag )[0], $expected );
        if ( in_array( explode( '-', $actual )[0], $primaries, true ) ) {
            return [ $this->warning( 'region_mismatch', sprintf( '<html lang="%s"> differs in region from the page language (%s).', $lang, implode( ' or ', $expected ) ) ) ];
        }

        return [ $this->bad( 'mismatch', sprintf( '<html lang="%s"> does not match the page language (%s).', $lang, implode( ' or ', $expected ) ) ) ];
    }

    private function normalise( string $tag ): string {
        return strtolower( str_replace( '_', '-', trim( $tag ) ) );
    }
}
