<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageHreflangValidator;

class PageHreflangValidatorTest extends PageValidatorTestCase
{
    private const OWN = [ 'language_tags' => [ 'en' ] ];

    /**
     * @param array<string,string> $tags hreflang code => href
     */
    private function page_with( array $tags ): string {
        return $this->head( implode( '', array_map(
            fn( $code, $href ) => sprintf( '<link rel="alternate" hreflang="%s" href="%s">', $code, $href ),
            array_keys( $tags ),
            $tags
        ) ) );
    }

    private function categories_for( array $tags, array $overrides = [], array $flags = [] ): array {
        return $this->categories(
            new PageHreflangValidator(),
            $this->page_with( $tags ),
            array_merge( [ 'markets' => $this->markets() ], self::OWN, $overrides ),
            $flags
        );
    }

    private function full_set(): array {
        return [
            'en'        => 'https://example.com/en/page/',
            'fr'        => 'https://example.com/fr/page/',
            'x-default' => 'https://example.com/en/page/',
        ];
    }

    public function test_accepts_a_tag_for_every_translated_market(): void {
        $this->assertSame( [], $this->categories_for( $this->full_set() ) );
    }

    public function test_flags_a_translated_market_with_no_hreflang(): void {
        $tags = $this->full_set();
        unset( $tags['fr'] );

        $this->assertSame( [ 'hreflang_missing_market' ], $this->categories_for( $tags ) );
    }

    public function test_does_not_expect_hreflang_for_a_market_without_a_translation(): void {
        $markets = $this->markets();
        $markets['fr']['url'] = null;
        $tags = $this->full_set();
        unset( $tags['fr'] );

        $this->assertSame( [], $this->categories_for( $tags, [ 'markets' => $markets ] ) );
    }

    public function test_flags_an_hreflang_that_points_at_the_wrong_page(): void {
        $tags = $this->full_set();
        $tags['fr'] = 'https://example.com/fr/other/';

        $this->assertSame( [ 'hreflang_wrong_url' ], $this->categories_for( $tags ) );
    }

    public function test_accepts_any_of_a_markets_possible_codes(): void {
        $markets = $this->markets();
        $markets['fr']['codes'] = [ 'fr', 'fr-fr' ];
        $tags = $this->full_set();
        unset( $tags['fr'] );
        $tags['fr-fr'] = 'https://example.com/fr/page/';

        $this->assertSame( [], $this->categories_for( $tags, [ 'markets' => $markets ] ) );
    }

    public function test_flags_a_hidden_market_that_is_listed(): void {
        $tags = $this->full_set();
        $tags['de'] = 'https://example.com/de/page/';

        $this->assertSame( [ 'hreflang_hidden_market' ], $this->categories_for( $tags ) );
    }

    public function test_leaves_out_markets_named_in_the_ignore_flag(): void {
        $tags = $this->full_set();
        unset( $tags['fr'] );

        $this->assertSame( [], $this->categories_for( $tags, [], [ 'hreflang-ignore-languages' => 'FR, it' ] ) );
    }

    public function test_counts_an_x_default_pointing_at_the_page_as_its_own_hreflang(): void {
        $tags = [ 'fr' => 'https://example.com/fr/page/', 'x-default' => 'https://example.com/en/page/' ];

        $this->assertSame( [], $this->categories_for( $tags ) );
    }

    public function test_still_flags_a_page_whose_x_default_points_somewhere_else(): void {
        $tags = [ 'fr' => 'https://example.com/fr/page/', 'x-default' => 'https://example.com/en/other/' ];

        $this->assertSame( [ 'hreflang_self_missing', 'hreflang_missing_market' ], $this->categories_for( $tags ) );
    }

    public function test_flags_a_page_that_does_not_reference_itself(): void {
        $tags = $this->full_set();
        $tags['en'] = 'https://example.com/en/other/';
        $tags['x-default'] = 'https://example.com/en/other/';

        $this->assertContains( 'hreflang_self_missing', $this->categories_for( $tags ) );
    }

    public function test_warns_about_a_missing_x_default(): void {
        $tags = $this->full_set();
        unset( $tags['x-default'] );

        $this->assertSame( [ 'hreflang_x_default_missing' ], $this->categories_for( $tags ) );
    }

    public function test_flags_an_invalid_language_code(): void {
        $tags = $this->full_set();
        $tags['english'] = 'https://example.com/en/page/';

        $this->assertSame( [ 'hreflang_invalid_code' ], $this->categories_for( $tags ) );
    }

    public function test_flags_a_relative_href(): void {
        $tags = $this->full_set();
        $tags['fr'] = '/fr/page/';

        $this->assertContains( 'hreflang_invalid_url', $this->categories_for( $tags ) );
    }

    public function test_flags_the_same_code_twice(): void {
        $html = $this->head(
            '<link rel="alternate" hreflang="en" href="https://example.com/en/page/">'
            . '<link rel="alternate" hreflang="en" href="https://example.com/en/page/?x=1">'
            . '<link rel="alternate" hreflang="x-default" href="https://example.com/en/page/">'
        );

        $this->assertContains( 'hreflang_duplicate', $this->categories( new PageHreflangValidator(), $html, self::OWN ) );
    }

    public function test_ignores_alternate_links_that_are_not_hreflang(): void {
        $html = $this->head( '<link rel="alternate" type="application/rss+xml" href="https://example.com/feed/">' );

        $this->assertSame( [ 'hreflang_missing' ], $this->categories( new PageHreflangValidator(), $html, [ 'markets' => $this->markets() ] ) );
    }

    public function test_only_wants_hreflang_on_a_site_with_several_visible_markets(): void {
        $this->assertSame( [ 'hreflang_missing' ], $this->categories( new PageHreflangValidator(), $this->head( '' ), [ 'markets' => $this->markets() ] ) );
        $this->assertSame( [], $this->categories( new PageHreflangValidator(), $this->head( '' ) ) );
    }
}
