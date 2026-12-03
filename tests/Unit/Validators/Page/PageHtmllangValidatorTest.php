<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageHtmllangValidator;

class PageHtmllangValidatorTest extends PageValidatorTestCase
{
    private const US_ENGLISH = [ 'language_tags' => [ 'en-us', 'en' ], 'locale' => 'en_US' ];

    private function categories_for( string $html_attributes, array $overrides = self::US_ENGLISH ): array {
        return $this->categories( new PageHtmllangValidator(), $this->head( '', '', $html_attributes ), $overrides );
    }

    public function test_accepts_the_pages_language_in_any_case_or_separator(): void {
        $this->assertSame( [], $this->categories_for( 'lang="en-US"' ) );
        $this->assertSame( [], $this->categories_for( 'lang="en_us"' ) );
        $this->assertSame( [], $this->categories_for( 'lang="en"' ) );
    }

    public function test_flags_a_missing_lang_attribute(): void {
        $this->assertSame( [ 'htmllang_missing' ], $this->categories_for( '' ) );
    }

    public function test_warns_when_only_the_region_differs(): void {
        $this->assertSame( [ 'htmllang_region_mismatch' ], $this->categories_for( 'lang="en-GB"' ) );
    }

    public function test_flags_a_different_language(): void {
        $this->assertSame( [ 'htmllang_mismatch' ], $this->categories_for( 'lang="fr"' ) );
    }

    public function test_only_requires_the_attribute_when_the_pages_language_is_unknown(): void {
        $this->assertSame( [], $this->categories_for( 'lang="fr"', [] ) );
        $this->assertSame( [ 'htmllang_missing' ], $this->categories_for( '', [] ) );
    }
}
