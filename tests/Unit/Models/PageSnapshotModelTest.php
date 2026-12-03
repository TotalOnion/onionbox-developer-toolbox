<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Models;

use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;
use PHPUnit\Framework\TestCase;

class PageSnapshotModelTest extends TestCase
{
    private function snapshot( string $body, array $headers = [] ): PageSnapshotModel {
        return new PageSnapshotModel( 'https://example.com/en/page/', $body, $headers );
    }

    public function test_finds_meta_tags_whatever_the_case_of_the_name_and_value(): void {
        $snapshot = $this->snapshot( '<head><META PROPERTY="OG:Title" CONTENT="Hello"><meta name="Description" content="D"></head>' );

        $this->assertSame( [ 'Hello' ], $snapshot->metas( 'property', 'og:title' ) );
        $this->assertSame( [ 'D' ], $snapshot->metas( 'name', 'description' ) );
    }

    public function test_returns_every_matching_meta_tag_and_collapses_whitespace_in_the_content(): void {
        $snapshot = $this->snapshot( "<head><meta name=\"description\" content=\"  one \n  two \"><meta name=\"description\" content=\"\"></head>" );

        $this->assertSame( [ 'one two', '' ], $snapshot->metas( 'name', 'description' ) );
    }

    public function test_meta_returns_an_empty_list_when_the_tag_is_absent(): void {
        $this->assertSame( [], $this->snapshot( '<head></head>' )->metas( 'name', 'description' ) );
    }

    public function test_finds_a_link_by_one_of_several_rel_tokens_but_not_by_a_longer_word(): void {
        $snapshot = $this->snapshot( '<head><link rel="Alternate stylesheet" href="a"><link rel="alternate-feed" href="b"></head>' );

        $links = $snapshot->links_with_rel( 'alternate' );

        $this->assertCount( 1, $links );
        $this->assertSame( 'a', $links[0]->getAttribute( 'href' ) );
    }

    public function test_canonical_href_skips_an_empty_canonical(): void {
        $snapshot = $this->snapshot( '<head><link rel="canonical" href=""><link rel="canonical" href="https://example.com/en/page/"></head>' );

        $this->assertSame( 'https://example.com/en/page/', $snapshot->canonical_href() );
        $this->assertNull( $this->snapshot( '<head></head>' )->canonical_href() );
    }

    public function test_reads_response_headers_case_insensitively_and_joins_repeated_ones(): void {
        $snapshot = $this->snapshot( '', [ 'x-robots-tag' => [ 'noindex', 'nofollow' ], 'content-type' => 'text/html' ] );

        $this->assertSame( 'noindex, nofollow', $snapshot->header( 'X-Robots-Tag' ) );
        $this->assertSame( '', $snapshot->header( 'x-missing' ) );
    }

    public function test_copes_with_an_empty_body(): void {
        $snapshot = $this->snapshot( '' );

        $this->assertSame( 0, $snapshot->xpath()->query( '//h1' )->length );
        $this->assertSame( [], $snapshot->metas( 'name', 'description' ) );
    }

    public function test_copes_with_broken_markup(): void {
        $snapshot = $this->snapshot( '<html><head><title>Broken<body><h1>Still found<div></h1><p>unclosed' );

        $this->assertSame( 1, $snapshot->xpath()->query( '//h1' )->length );
    }

    public function test_parses_the_document_only_once(): void {
        $snapshot = $this->snapshot( '<h1>x</h1>' );

        $this->assertSame( $snapshot->xpath(), $snapshot->xpath() );
    }
}
