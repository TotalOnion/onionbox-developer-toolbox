<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageOpengraphValidator;

class PageOpengraphValidatorTest extends PageValidatorTestCase
{
    private const FULL = '<meta property="og:title" content="T"><meta property="og:type" content="website">'
        . '<meta property="og:image" content="https://example.com/a.jpg"><meta property="og:url" content="https://example.com/en/page/">'
        . '<meta property="og:description" content="D"><meta property="og:site_name" content="S"><meta property="og:locale" content="en_US">';

    private function categories_for( string $head, array $overrides = [] ): array {
        return $this->categories( new PageOpengraphValidator(), $this->head( $head ), array_merge( [ 'locale' => 'en_US' ], $overrides ) );
    }

    public function test_accepts_a_complete_set_of_tags(): void {
        $this->assertSame( [], $this->categories_for( self::FULL ) );
    }

    public function test_names_the_missing_required_tags(): void {
        $findings = $this->findings( new PageOpengraphValidator(), $this->head( '<meta property="og:title" content="T">' ) );

        $this->assertSame( 'og_missing_required', $findings[0]->category );
        $this->assertStringContainsString( 'og:type, og:image, og:url', $findings[0]->message );
        $this->assertStringNotContainsString( 'og:title', $findings[0]->message );
    }

    public function test_only_warns_when_recommended_tags_are_missing(): void {
        $head = str_replace( [ '<meta property="og:description" content="D">', '<meta property="og:site_name" content="S">' ], '', self::FULL );
        $findings = $this->findings( new PageOpengraphValidator(), $this->head( $head ), [ 'locale' => 'en_US' ] );

        $this->assertSame( [ 'og_missing_recommended' ], array_column( $findings, 'category' ) );
        $this->assertSame( 'warning', $findings[0]->severity );
    }

    public function test_flags_a_tag_that_is_present_but_empty(): void {
        $this->assertSame( [ 'og_empty' ], $this->categories_for( str_replace( 'og:title" content="T"', 'og:title" content=""', self::FULL ) ) );
    }

    public function test_warns_when_og_url_differs_from_the_canonical(): void {
        $head = self::FULL . '<link rel="canonical" href="https://example.com/en/other/">';

        $this->assertSame( [ 'og_url_mismatch' ], $this->categories_for( $head ) );
    }

    public function test_compares_og_url_with_the_page_itself_when_there_is_no_canonical(): void {
        $head = str_replace( 'https://example.com/en/page/', 'https://example.com/en/elsewhere/', self::FULL );

        $this->assertSame( [ 'og_url_mismatch' ], $this->categories_for( $head ) );
    }

    public function test_treats_en_us_and_en_underscore_us_as_the_same_locale(): void {
        $this->assertSame( [], $this->categories_for( self::FULL, [ 'locale' => 'en-us' ] ) );
        $this->assertSame( [ 'og_locale_mismatch' ], $this->categories_for( self::FULL, [ 'locale' => 'fr_FR' ] ) );
    }

    public function test_does_not_check_the_locale_when_the_page_language_is_unknown(): void {
        $this->assertSame( [], $this->categories_for( self::FULL, [ 'locale' => '' ] ) );
    }

    public function test_flags_a_relative_image_url(): void {
        $this->assertSame( [ 'og_image_invalid' ], $this->categories_for( str_replace( 'https://example.com/a.jpg', '/a.jpg', self::FULL ) ) );
    }

    public function test_allows_several_images_but_warns_about_a_repeated_title(): void {
        $this->assertSame( [], $this->categories_for( self::FULL . '<meta property="og:image" content="https://example.com/b.jpg">' ) );
        $this->assertSame( [ 'og_duplicate' ], $this->categories_for( self::FULL . '<meta property="og:title" content="Again">' ) );
    }

    public function test_reads_tag_names_case_insensitively(): void {
        $this->assertSame( [], $this->categories_for( str_replace( 'property="og:title"', 'property="OG:Title"', self::FULL ) ) );
    }
}
