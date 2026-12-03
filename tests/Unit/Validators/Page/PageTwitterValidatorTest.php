<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageTwitterValidator;

class PageTwitterValidatorTest extends PageValidatorTestCase
{
    private const OG_FALLBACKS = '<meta property="og:title" content="T"><meta property="og:description" content="D"><meta property="og:image" content="https://example.com/a.jpg">';
    private const OWN_TAGS     = '<meta name="twitter:title" content="T"><meta name="twitter:description" content="D"><meta name="twitter:image" content="https://example.com/a.jpg">';

    private function categories_for( string $head ): array {
        return $this->categories( new PageTwitterValidator(), $this->head( $head ) );
    }

    public function test_accepts_a_card_that_borrows_its_content_from_open_graph(): void {
        $this->assertSame( [], $this->categories_for( '<meta name="twitter:card" content="summary_large_image">' . self::OG_FALLBACKS ) );
    }

    public function test_accepts_a_card_with_its_own_twitter_tags_and_no_open_graph(): void {
        $this->assertSame( [], $this->categories_for( '<meta name="twitter:card" content="summary">' . self::OWN_TAGS ) );
    }

    public function test_flags_a_missing_card_type(): void {
        $this->assertSame( [ 'twitter_missing_card' ], $this->categories_for( self::OG_FALLBACKS ) );
    }

    public function test_flags_an_unknown_card_type(): void {
        $this->assertSame( [ 'twitter_invalid_card' ], $this->categories_for( '<meta name="twitter:card" content="huge">' . self::OG_FALLBACKS ) );
    }

    public function test_warns_once_per_tag_that_has_no_twitter_or_open_graph_value(): void {
        $this->assertSame(
            [ 'twitter_missing_tag', 'twitter_missing_tag', 'twitter_missing_tag' ],
            $this->categories_for( '<meta name="twitter:card" content="summary">' )
        );
    }

    public function test_flags_an_empty_twitter_tag_even_when_open_graph_could_fill_in(): void {
        $head = '<meta name="twitter:card" content="summary"><meta name="twitter:title" content="">' . self::OG_FALLBACKS;

        $this->assertSame( [ 'twitter_empty' ], $this->categories_for( $head ) );
    }

    public function test_flags_a_relative_image_url(): void {
        $head = '<meta name="twitter:card" content="summary">' . str_replace( 'https://example.com/a.jpg', '/a.jpg', self::OWN_TAGS ) . self::OG_FALLBACKS;

        $this->assertSame( [ 'twitter_image_invalid' ], $this->categories_for( $head ) );
    }

    public function test_warns_about_a_repeated_card_tag(): void {
        $head = '<meta name="twitter:card" content="summary"><meta name="twitter:card" content="summary">' . self::OG_FALLBACKS;

        $this->assertSame( [ 'twitter_duplicate' ], $this->categories_for( $head ) );
    }
}
