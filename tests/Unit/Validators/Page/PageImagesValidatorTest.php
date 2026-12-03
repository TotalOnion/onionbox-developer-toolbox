<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageImagesValidator;

/**
 * Only the choice of which URLs to request is covered. Requesting them needs WordPress.
 */
class PageImagesValidatorTest extends PageValidatorTestCase
{
    private function urls_in( string $head, string $body ): array {
        $urls = ( new PageImagesValidator() )->collect_urls( $this->snapshot( $this->head( $head, $body ) ) );
        sort( $urls );

        return $urls;
    }

    public function test_collects_src_srcset_and_lazy_load_attributes(): void {
        $urls = $this->urls_in( '', '<img src="https://example.com/a.jpg" srcset="https://example.com/b.jpg 1x, https://example.com/c.jpg 2x">'
            . '<img data-src="https://example.com/d.jpg" data-srcset="https://example.com/e.jpg 800w">' );

        $this->assertSame(
            [ 'https://example.com/a.jpg', 'https://example.com/b.jpg', 'https://example.com/c.jpg', 'https://example.com/d.jpg', 'https://example.com/e.jpg' ],
            $urls
        );
    }

    public function test_collects_picture_sources_video_posters_and_social_images(): void {
        $urls = $this->urls_in(
            '<meta property="og:image" content="https://example.com/og.jpg"><meta name="twitter:image" content="https://example.com/tw.jpg">',
            '<picture><source srcset="https://example.com/p.webp 800w"></picture><video poster="https://example.com/v.jpg"></video>'
        );

        $this->assertSame(
            [ 'https://example.com/og.jpg', 'https://example.com/p.webp', 'https://example.com/tw.jpg', 'https://example.com/v.jpg' ],
            $urls
        );
    }

    public function test_resolves_relative_urls_against_the_base_element(): void {
        $urls = $this->urls_in( '<base href="https://example.com/assets/">', '<img src="a.jpg"><img src="/b.jpg"><img src="//example.com/c.jpg">' );

        $this->assertSame(
            [ 'https://example.com/assets/a.jpg', 'https://example.com/b.jpg', 'https://example.com/c.jpg' ],
            $urls
        );
    }

    public function test_resolves_relative_urls_against_the_page_when_there_is_no_base(): void {
        $this->assertSame( [ 'https://example.com/en/page/a.jpg' ], $this->urls_in( '', '<img src="a.jpg">' ) );
    }

    public function test_skips_other_domains_and_inline_images(): void {
        $urls = $this->urls_in( '', '<img src="https://cdn.other.com/a.jpg"><img src="data:image/png;base64,AAAA"><img src="blob:https://example.com/x"><img src=""><img>' );

        $this->assertSame( [], $urls );
    }

    public function test_requests_an_image_once_however_often_it_appears(): void {
        $urls = $this->urls_in( '<meta property="og:image" content="https://example.com/a.jpg">', '<img src="https://example.com/a.jpg"><img src="https://example.com/a.jpg#frag">' );

        $this->assertSame( [ 'https://example.com/a.jpg' ], $urls );
    }

    public function test_keeps_a_cdn_transform_with_commas_in_its_srcset_url(): void {
        $urls = $this->urls_in( '', '<img srcset="https://example.com/cdn/w_400,h_300/a.jpg 1x">' );

        $this->assertSame( [ 'https://example.com/cdn/w_400,h_300/a.jpg' ], $urls );
    }
}
