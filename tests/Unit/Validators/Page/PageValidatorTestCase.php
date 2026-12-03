<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageFindingModel;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;
use OnionWordpressDeveloperToolbox\Services\UrlService;
use OnionWordpressDeveloperToolbox\Validators\Page\PageValidator;
use PHPUnit\Framework\TestCase;

abstract class PageValidatorTestCase extends TestCase
{
    protected const PAGE_URL = 'https://example.com/en/page/';

    /**
     * @param array $overrides Any PageSnapshotModel argument: headers, language, language_tags, locale, markets, noindex_expected, fetch_time, url
     */
    protected function snapshot( string $html, array $overrides = [] ): PageSnapshotModel {
        return new PageSnapshotModel(
            $overrides['url'] ?? self::PAGE_URL,
            $html,
            $overrides['headers'] ?? [],
            new UrlService( [ 'example.com' ], 'https://example.com' ),
            $overrides['language'] ?? '',
            $overrides['language_tags'] ?? [],
            $overrides['locale'] ?? '',
            $overrides['markets'] ?? [],
            $overrides['noindex_expected'] ?? false,
            $overrides['fetch_time'] ?? 0.0
        );
    }

    /**
     * @return PageFindingModel[]
     */
    protected function findings( PageValidator $validator, string $html, array $overrides = [], array $flags = [] ): array {
        $validator->set_flags( $flags );

        return $validator->validate( $this->snapshot( $html, $overrides ) );
    }

    /**
     * @return string[] The category of each finding
     */
    protected function categories( PageValidator $validator, string $html, array $overrides = [], array $flags = [] ): array {
        return array_map(
            fn( PageFindingModel $finding ) => $finding->category,
            $this->findings( $validator, $html, $overrides, $flags )
        );
    }

    protected function head( string $head, string $body = '<main><h1>Title</h1></main>', string $html_attributes = 'lang="en"' ): string {
        return sprintf( '<html %s><head>%s</head><body>%s</body></html>', $html_attributes, $head, $body );
    }

    /**
     * An English page in a three market site: fr is translated, de is hidden. The page's own market is en.
     */
    protected function markets(): array {
        return [
            'en' => [ 'codes' => [ 'en' ], 'url' => 'https://example.com/en/page/', 'home' => 'https://example.com/en/', 'hidden' => false ],
            'fr' => [ 'codes' => [ 'fr' ], 'url' => 'https://example.com/fr/page/', 'home' => 'https://example.com/fr/', 'hidden' => false ],
            'de' => [ 'codes' => [ 'de' ], 'url' => null, 'home' => 'https://example.com/de/', 'hidden' => true ],
        ];
    }
}
