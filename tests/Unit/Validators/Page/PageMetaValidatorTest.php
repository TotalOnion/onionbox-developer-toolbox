<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageMetaValidator;

class PageMetaValidatorTest extends PageValidatorTestCase
{
    private const GOOD_TITLE       = 'A perfectly reasonable page title for search';  // 44 characters
    private const GOOD_DESCRIPTION = 'A description that is long enough to be useful in search results, but not so long that it is cut.'; // 96

    private function categories_for( string $head, array $flags = [] ): array {
        return $this->categories( new PageMetaValidator(), $this->head( $head ), [], $flags );
    }

    private function meta( string $title, string $description ): string {
        return sprintf( '<title>%s</title><meta name="description" content="%s">', $title, $description );
    }

    public function test_accepts_a_title_and_description_of_sensible_length(): void {
        $this->assertSame( [], $this->categories_for( $this->meta( self::GOOD_TITLE, self::GOOD_DESCRIPTION ) ) );
    }

    public function test_flags_a_missing_title_and_description(): void {
        $this->assertSame( [ 'meta_title_missing', 'meta_description_missing' ], $this->categories_for( '' ) );
    }

    public function test_flags_an_empty_title_and_a_whitespace_only_description(): void {
        $this->assertSame(
            [ 'meta_title_empty', 'meta_description_empty' ],
            $this->categories_for( '<title>  </title><meta name="description" content="   ">' )
        );
    }

    public function test_warns_about_a_title_that_is_too_short_or_too_long(): void {
        $this->assertSame( [ 'meta_title_length' ], $this->categories_for( $this->meta( 'Short', self::GOOD_DESCRIPTION ) ) );
        $this->assertSame( [ 'meta_title_length' ], $this->categories_for( $this->meta( str_repeat( 'a', 61 ), self::GOOD_DESCRIPTION ) ) );
    }

    public function test_warns_about_a_description_that_is_too_short_or_too_long(): void {
        $this->assertSame( [ 'meta_description_length' ], $this->categories_for( $this->meta( self::GOOD_TITLE, 'Too short' ) ) );
        $this->assertSame( [ 'meta_description_length' ], $this->categories_for( $this->meta( self::GOOD_TITLE, str_repeat( 'a', 161 ) ) ) );
    }

    public function test_treats_the_length_limits_as_inclusive(): void {
        $this->assertSame( [], $this->categories_for( $this->meta( str_repeat( 'a', 30 ), str_repeat( 'a', 160 ) ) ) );
        $this->assertSame( [], $this->categories_for( $this->meta( str_repeat( 'a', 60 ), str_repeat( 'a', 70 ) ) ) );
    }

    public function test_lets_the_length_limits_be_configured(): void {
        $head = $this->meta( str_repeat( 'a', 61 ), self::GOOD_DESCRIPTION );

        $this->assertSame( [], $this->categories_for( $head, [ 'title-length-max' => 80 ] ) );
        $this->assertSame( [ 'meta_description_length' ], $this->categories_for( $this->meta( self::GOOD_TITLE, self::GOOD_DESCRIPTION ), [ 'description-length-max' => 90 ] ) );
    }

    public function test_counts_multibyte_characters_not_bytes(): void {
        // 30 characters but 90 bytes
        $this->assertSame( [], $this->categories_for( $this->meta( str_repeat( '제', 30 ), self::GOOD_DESCRIPTION ) ) );
    }

    public function test_warns_about_a_repeated_title_or_description_tag(): void {
        $head = $this->meta( self::GOOD_TITLE, self::GOOD_DESCRIPTION ) . '<title>Another</title><meta name="description" content="Another">';

        $this->assertSame( [ 'meta_title_multiple', 'meta_description_multiple' ], $this->categories_for( $head ) );
    }
}
