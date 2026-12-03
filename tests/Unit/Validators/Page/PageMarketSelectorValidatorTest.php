<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageMarketSelectorValidator;

class PageMarketSelectorValidatorTest extends PageValidatorTestCase
{
    private function page_with_selector( array $hrefs ): string {
        return $this->head( '', '<main><h1>T</h1></main><div class="market-selector">'
            . implode( '', array_map( fn( $href ) => sprintf( '<a href="%s">x</a>', $href ), $hrefs ) )
            . '</div>' );
    }

    private function categories_for( string $html, array $overrides = [], array $flags = [] ): array {
        return $this->categories(
            new PageMarketSelectorValidator(),
            $html,
            array_merge( [ 'markets' => $this->markets(), 'language' => 'en' ], $overrides ),
            $flags
        );
    }

    public function test_accepts_links_to_the_equivalent_page_in_every_other_market(): void {
        $this->assertSame( [], $this->categories_for( $this->page_with_selector( [ 'https://example.com/fr/page/' ] ) ) );
    }

    public function test_does_not_require_a_link_to_the_current_market(): void {
        // Selectors usually show the current market as plain text
        $html = $this->page_with_selector( [ 'https://example.com/fr/page/' ] );

        $this->assertNotContains( 'market_selector_missing_market', $this->categories_for( $html ) );
    }

    public function test_flags_a_visible_market_with_no_link(): void {
        $this->assertSame(
            [ 'market_selector_missing_market' ],
            $this->categories_for( $this->page_with_selector( [ 'https://example.com/en/' ] ) )
        );
    }

    public function test_warns_when_a_market_links_to_its_home_instead_of_the_translation(): void {
        $this->assertSame(
            [ 'market_selector_not_equivalent_page' ],
            $this->categories_for( $this->page_with_selector( [ 'https://example.com/fr/' ] ) )
        );
    }

    public function test_flags_a_link_to_a_hidden_market(): void {
        $html = $this->page_with_selector( [ 'https://example.com/fr/page/', 'https://example.com/de/page/' ] );

        $this->assertSame( [ 'market_selector_hidden_market' ], $this->categories_for( $html ) );
    }

    public function test_reports_a_selector_with_no_links_at_all(): void {
        $this->assertSame( [ 'market_selector_missing' ], $this->categories_for( $this->head( '' ) ) );
    }

    public function test_flags_empty_and_hash_links(): void {
        $html = $this->page_with_selector( [ '', '#', 'https://example.com/fr/page/' ] );

        $this->assertSame( [ 'market_selector_invalid_link', 'market_selector_invalid_link' ], $this->categories_for( $html ) );
    }

    public function test_is_skipped_for_a_single_market_site_or_when_switched_off(): void {
        $single = [ 'en' => $this->markets()['en'] ];

        $this->assertSame( [], $this->categories_for( $this->head( '' ), [ 'markets' => $single ] ) );
        $this->assertSame( [], $this->categories_for( $this->head( '' ), [], [ 'market-selector' => 'none' ] ) );
    }

    public function test_uses_a_custom_xpath_for_a_differently_marked_up_selector(): void {
        $html = $this->head( '', '<main><h1>T</h1></main><ul id="markets"><li><a href="https://example.com/fr/page/">fr</a></li></ul>' );

        $this->assertSame( [], $this->categories_for( $html, [], [ 'market-selector' => '//ul[@id="markets"]//a[@href]' ] ) );
    }

    public function test_does_not_guess_markets_when_they_are_not_in_separate_directories(): void {
        // With every market at "/", a link cannot be matched to a market by its path
        $markets = $this->markets();
        foreach ( $markets as &$market ) {
            $market['home'] = 'https://example.com/';
        }

        $this->assertSame( [], $this->categories_for( $this->page_with_selector( [ 'https://example.com/?lang=fr' ] ), [ 'markets' => $markets ] ) );
    }
}
