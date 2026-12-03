<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageRobotsValidator;

class PageRobotsValidatorTest extends PageValidatorTestCase
{
    private function categories_for( string $head, array $overrides = [] ): array {
        return $this->categories( new PageRobotsValidator(), $this->head( $head ), $overrides );
    }

    public function test_accepts_a_page_that_is_indexable_and_meant_to_be(): void {
        $this->assertSame( [], $this->categories_for( '' ) );
        $this->assertSame( [], $this->categories_for( '<meta name="robots" content="index, follow">' ) );
    }

    public function test_flags_a_noindex_nothing_asked_for(): void {
        $this->assertSame( [ 'robots_unexpected_noindex' ], $this->categories_for( '<meta name="robots" content="noindex, follow">' ) );
    }

    public function test_flags_a_noindex_sent_only_as_a_response_header(): void {
        $this->assertSame( [ 'robots_unexpected_noindex' ], $this->categories_for( '', [ 'headers' => [ 'x-robots-tag' => 'noindex' ] ] ) );
    }

    public function test_flags_a_noindex_addressed_to_googlebot_only(): void {
        $this->assertSame( [ 'robots_unexpected_noindex' ], $this->categories_for( '<meta name="googlebot" content="noindex">' ) );
    }

    public function test_treats_none_as_noindex_and_nofollow(): void {
        $this->assertSame(
            [ 'robots_unexpected_noindex', 'robots_nofollow' ],
            $this->categories_for( '<meta name="robots" content="none">' )
        );
    }

    public function test_accepts_a_noindex_the_cms_asked_for(): void {
        $this->assertSame( [], $this->categories_for( '<meta name="robots" content="noindex, nofollow">', [ 'noindex_expected' => true ] ) );
    }

    public function test_flags_a_page_the_cms_set_to_noindex_but_that_is_served_indexable(): void {
        $this->assertSame( [ 'robots_missing_noindex' ], $this->categories_for( '', [ 'noindex_expected' => true ] ) );
    }

    public function test_warns_about_nofollow_on_an_indexable_page(): void {
        $this->assertSame( [ 'robots_nofollow' ], $this->categories_for( '<meta name="robots" content="index, nofollow">' ) );
    }
}
