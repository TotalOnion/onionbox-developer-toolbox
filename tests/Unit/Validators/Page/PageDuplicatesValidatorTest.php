<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageFindingModel;
use OnionWordpressDeveloperToolbox\Validators\Page\PageDuplicatesValidator;

class PageDuplicatesValidatorTest extends PageValidatorTestCase
{
    private PageDuplicatesValidator $validator;

    protected function setUp(): void {
        $this->validator = new PageDuplicatesValidator();
    }

    private function visit( string $url, string $language, string $title, string $description ): void {
        $head = ( $title !== '' ? "<title>$title</title>" : '' ) . ( $description !== '' ? "<meta name=\"description\" content=\"$description\">" : '' );
        $this->assertSame( [], $this->validator->validate( $this->snapshot( $this->head( $head ), [ 'url' => $url, 'language' => $language ] ) ) );
    }

    /**
     * @return string[] "category url" per finding
     */
    private function summary(): array {
        return array_map( fn( PageFindingModel $finding ) => $finding->category . ' ' . $finding->url, $this->validator->finish() );
    }

    public function test_reports_every_page_that_shares_a_title_within_a_language(): void {
        $this->visit( 'https://example.com/en/a/', 'en', 'Same title', 'Unique A' );
        $this->visit( 'https://example.com/en/b/', 'en', 'Same title', 'Unique B' );

        $this->assertSame(
            [ 'duplicates_title https://example.com/en/a/', 'duplicates_title https://example.com/en/b/' ],
            $this->summary()
        );
    }

    public function test_does_not_count_the_same_text_in_different_languages(): void {
        $this->visit( 'https://example.com/en/a/', 'en', 'Same title', 'A' );
        $this->visit( 'https://example.com/fr/a/', 'fr', 'Same title', 'B' );

        $this->assertSame( [], $this->summary() );
    }

    public function test_titles_and_descriptions_are_reported_separately_and_ignore_case(): void {
        $this->visit( 'https://example.com/en/a/', 'en', 'One', 'Shared description' );
        $this->visit( 'https://example.com/en/b/', 'en', 'Two', 'shared DESCRIPTION' );

        $this->assertSame(
            [ 'duplicates_description https://example.com/en/a/', 'duplicates_description https://example.com/en/b/' ],
            $this->summary()
        );
    }

    public function test_pages_with_no_title_or_description_are_not_duplicates_of_each_other(): void {
        $this->visit( 'https://example.com/en/a/', 'en', '', '' );
        $this->visit( 'https://example.com/en/b/', 'en', '', '' );

        $this->assertSame( [], $this->summary() );
    }

    public function test_message_names_the_other_pages_but_stops_at_three_examples(): void {
        foreach ( [ 'a', 'b', 'c', 'd', 'e', 'f' ] as $page ) {
            $this->visit( "https://example.com/en/$page/", 'en', 'Same title', "Unique $page" );
        }

        $first = $this->validator->finish()[0];

        $this->assertStringContainsString( '5 other page(s)', $first->message );
        $this->assertStringContainsString( 'https://example.com/en/b/', $first->message );
        $this->assertStringContainsString( 'https://example.com/en/d/', $first->message );
        $this->assertStringNotContainsString( 'https://example.com/en/e/', $first->message );
        $this->assertStringNotContainsString( 'https://example.com/en/f/', $first->message );
    }
}
