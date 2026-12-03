<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageCanonicalValidator;

class PageCanonicalValidatorTest extends PageValidatorTestCase
{
    private function categories_for( string $head ): array {
        return $this->categories( new PageCanonicalValidator(), $this->head( $head ) );
    }

    public function test_flags_a_page_with_no_canonical(): void {
        $this->assertSame( [ 'canonical_missing' ], $this->categories_for( '' ) );
    }

    public function test_accepts_a_self_referencing_canonical_regardless_of_trailing_slash(): void {
        $this->assertSame( [], $this->categories_for( '<link rel="canonical" href="https://example.com/en/page">' ) );
    }

    public function test_flags_two_canonicals(): void {
        $this->assertSame(
            [ 'canonical_multiple' ],
            $this->categories_for( '<link rel="canonical" href="https://example.com/en/page/"><link rel="canonical" href="https://example.com/en/page/">' )
        );
    }

    public function test_warns_when_the_canonical_points_at_another_page(): void {
        $this->assertSame( [ 'canonical_not_self' ], $this->categories_for( '<link rel="canonical" href="https://example.com/en/other/">' ) );
    }

    public function test_warns_when_the_canonical_is_on_another_domain(): void {
        $this->assertSame( [ 'canonical_foreign_host' ], $this->categories_for( '<link rel="canonical" href="https://elsewhere.com/en/page/">' ) );
    }

    public function test_rejects_a_relative_or_empty_canonical(): void {
        $this->assertSame( [ 'canonical_invalid' ], $this->categories_for( '<link rel="canonical" href="/en/page/">' ) );
        $this->assertSame( [ 'canonical_invalid' ], $this->categories_for( '<link rel="canonical" href="">' ) );
    }

    public function test_finds_the_canonical_among_other_rel_values_and_in_any_case(): void {
        $this->assertSame( [], $this->categories_for( '<link rel="Canonical" href="https://example.com/en/page/">' ) );
        $this->assertSame( [ 'canonical_missing' ], $this->categories_for( '<link rel="canonical-ish" href="https://example.com/en/page/">' ) );
    }

    public function test_warns_when_the_canonical_is_outside_the_head(): void {
        $html = $this->head( '', '<main><h1>T</h1></main><link rel="canonical" href="https://example.com/en/page/">' );

        $this->assertSame( [ 'canonical_not_in_head' ], $this->categories( new PageCanonicalValidator(), $html ) );
    }
}
