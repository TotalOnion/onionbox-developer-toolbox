<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Services;

use OnionWordpressDeveloperToolbox\Services\UrlService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UrlServiceTest extends TestCase
{
    private UrlService $urls;

    protected function setUp(): void {
        // The live domain and a staging domain are both "this site"; requests go to the staging one
        $this->urls = new UrlService( [ 'www.example.com', 'staging.example.com' ], 'https://staging.example.com' );
    }

    public function test_maps_a_live_url_to_the_host_requests_are_made_against(): void {
        $this->assertSame( 'https://staging.example.com/en/page/?a=1', $this->urls->to_local_url( 'https://www.example.com/en/page/?a=1' ) );
    }

    public function test_does_not_map_other_domains(): void {
        $this->assertNull( $this->urls->to_local_url( 'https://other.com/en/page/' ) );
        $this->assertNull( $this->urls->to_local_url( '/en/page/' ) );
    }

    public function test_recognises_its_own_hosts_in_any_case(): void {
        $this->assertTrue( $this->urls->is_own_host( 'https://WWW.Example.com/' ) );
        $this->assertFalse( $this->urls->is_own_host( 'https://example.com/' ) );
    }

    public function test_compares_urls_ignoring_host_and_trailing_slash(): void {
        $this->assertSame( $this->urls->comparable( 'https://www.example.com/en/page/' ), $this->urls->comparable( 'https://example.com/en/page' ) );
    }

    public function test_compares_percent_encoded_and_plain_paths_as_equal(): void {
        $this->assertSame(
            $this->urls->comparable( 'https://example.com/en/a%20b/' ),
            $this->urls->comparable( 'https://example.com/en/a b/' )
        );
    }

    public function test_compares_urls_with_different_queries_as_different(): void {
        $this->assertNotSame( $this->urls->comparable( 'https://example.com/page/?a=1' ), $this->urls->comparable( 'https://example.com/page/?a=2' ) );
    }

    #[DataProvider( 'links' )]
    public function test_resolves_links_against_the_page_they_were_found_on( string $link, ?string $expected ): void {
        $this->assertSame( $expected, $this->urls->resolve( 'https://example.com/en/page/', $link ) );
    }

    public static function links(): array {
        return [
            'file in the same folder' => [ 'a.jpg', 'https://example.com/en/page/a.jpg' ],
            'parent folder'           => [ '../img/./a.jpg', 'https://example.com/en/img/a.jpg' ],
            'above the root'          => [ '../../../../a.jpg', 'https://example.com/a.jpg' ],
            'root relative'           => [ '/a.jpg', 'https://example.com/a.jpg' ],
            'protocol relative'       => [ '//cdn.example.com/a.jpg', 'https://cdn.example.com/a.jpg' ],
            'query only'              => [ '?page=2', 'https://example.com/en/page/?page=2' ],
            'already absolute'        => [ 'http://other.com/a.jpg', 'http://other.com/a.jpg' ],
            'mailto'                  => [ 'mailto:a@example.com', null ],
            'javascript'              => [ 'javascript:void(0)', null ],
            'empty'                   => [ '   ', null ],
        ];
    }

    #[DataProvider( 'srcsets' )]
    public function test_splits_a_srcset_into_its_urls( string $srcset, array $expected ): void {
        $this->assertSame( $expected, $this->urls->parse_srcset( $srcset ) );
    }

    public static function srcsets(): array {
        return [
            'width descriptors'          => [ 'a.jpg 400w, b.jpg 800w', [ 'a.jpg', 'b.jpg' ] ],
            'density descriptors'        => [ 'a.jpg 1x, b.jpg 2x', [ 'a.jpg', 'b.jpg' ] ],
            'no descriptors'             => [ 'a.jpg, b.jpg', [ 'a.jpg', 'b.jpg' ] ],
            'commas inside a cdn url'    => [ 'https://cdn.example.com/w_400,h_300/a.jpg 1x, b.jpg 2x', [ 'https://cdn.example.com/w_400,h_300/a.jpg', 'b.jpg' ] ],
            'extra whitespace'           => [ "  a.jpg   1x ,\n b.jpg 2x  ", [ 'a.jpg', 'b.jpg' ] ],
            'empty'                      => [ '', [] ],
        ];
    }
}
