<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageHeadingValidator;

class PageHeadingValidatorTest extends PageValidatorTestCase
{
    private function categories_for( string $main_html, array $flags = [] ): array {
        return $this->categories( new PageHeadingValidator(), '<body>' . $main_html . '</body>', [], $flags );
    }

    public function test_accepts_a_correctly_nested_outline(): void {
        $this->assertSame( [], $this->categories_for( '<main><h1>Title</h1><h2>A</h2><h3>B</h3><h2>C</h2></main>' ) );
    }

    public function test_flags_a_page_with_no_h1(): void {
        $this->assertSame( [ 'heading_missing_h1' ], $this->categories_for( '<main><h2>A</h2></main>' ) );
    }

    public function test_flags_an_h1_that_only_exists_in_the_header(): void {
        $this->assertSame(
            [ 'heading_h1_outside_main' ],
            $this->categories_for( '<header><h1>Brand</h1></header><main><h2>A</h2></main>' )
        );
    }

    public function test_treats_a_header_inside_main_as_content(): void {
        $this->assertSame( [], $this->categories_for( '<main><article><header><h1>Title</h1></header></article></main>' ) );
    }

    public function test_warns_about_a_second_h1(): void {
        $this->assertSame( [ 'heading_multiple_h1' ], $this->categories_for( '<main><h1>One</h1><h1>Two</h1></main>' ) );
    }

    public function test_warns_when_a_lower_heading_comes_before_the_h1(): void {
        $this->assertSame( [ 'heading_first_not_h1' ], $this->categories_for( '<main><h2>A</h2><h1>Title</h1></main>' ) );
    }

    public function test_flags_a_skipped_level_but_not_climbing_back_up(): void {
        $this->assertSame(
            [ 'heading_skipped_level' ],
            $this->categories_for( '<main><h1>T</h1><h2>A</h2><h4>B</h4><h2>C</h2></main>' )
        );
    }

    public function test_flags_an_empty_heading(): void {
        $this->assertSame( [ 'heading_empty' ], $this->categories_for( '<main><h1>T</h1><h2> &nbsp; </h2></main>' ) );
    }

    public function test_reads_an_image_only_heading_by_its_alt_text(): void {
        $this->assertSame( [], $this->categories_for( '<main><h1><img src="a.png" alt="Logo"></h1></main>' ) );
        $this->assertSame( [ 'heading_empty' ], $this->categories_for( '<main><h1>T</h1><h2><img src="a.png" alt=""></h2></main>' ) );
    }

    public function test_empty_heading_message_says_where_the_heading_is(): void {
        $findings = $this->findings( new PageHeadingValidator(), '<body><main><h1>T</h1><h2>Cocktails</h2><h3></h3></main></body>' );

        $this->assertStringContainsString( 'heading 3 of 3, after H2 "Cocktails"', $findings[0]->message );
    }

    public function test_leaves_hidden_headings_out_of_the_outline(): void {
        // The hidden h3 would otherwise be a skipped level
        $this->assertSame(
            [ 'heading_hidden' ],
            $this->categories_for( '<main><h1>T</h1><div style="display:none"><h3>Hidden</h3></div></main>' )
        );
    }

    public function test_warns_about_duplicate_headings_at_the_same_level_ignoring_case(): void {
        $this->assertSame( [ 'heading_duplicate' ], $this->categories_for( '<main><h1>T</h1><h2>Same</h2><h2>same</h2></main>' ) );
    }

    public function test_does_not_call_the_same_text_at_different_levels_a_duplicate(): void {
        $this->assertSame( [], $this->categories_for( '<main><h1>Cocktails</h1><h2>Cocktails</h2></main>' ) );
    }

    public function test_warns_about_an_h1_over_the_length_limit_which_is_configurable(): void {
        $html = '<main><h1>' . str_repeat( 'a', 71 ) . '</h1></main>';

        $this->assertSame( [ 'heading_long_h1' ], $this->categories_for( $html ) );
        $this->assertSame( [], $this->categories_for( $html, [ 'max-h1-length' => 100 ] ) );
    }

    public function test_checks_the_whole_page_but_warns_when_there_is_no_main_element(): void {
        $this->assertSame(
            [ 'heading_no_main_landmark' ],
            $this->categories_for( '<nav><h2>Menu</h2></nav><div><h1>T</h1></div>' )
        );
    }

    public function test_ignores_headings_in_the_footer_and_other_template_regions(): void {
        $this->assertSame( [], $this->categories_for( '<main><h1>T</h1></main><footer><h4>Footer</h4></footer>' ) );
    }
}
