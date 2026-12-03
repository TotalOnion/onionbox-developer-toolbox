<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Exceptions\CliException;

class PageValidatorFactory {

    private const VALIDATOR_NAMESPACE = 'OnionWordpressDeveloperToolbox\Validators\Page\\';

    private const VALIDATOR_CLASSES = [
        self::CHECK_HEADINGS        => 'PageHeadingValidator',
        self::CHECK_CANONICAL       => 'PageCanonicalValidator',
        self::CHECK_HREFLANG        => 'PageHreflangValidator',
        self::CHECK_MARKET_SELECTOR => 'PageMarketSelectorValidator',
        self::CHECK_META            => 'PageMetaValidator',
        self::CHECK_OPENGRAPH       => 'PageOpengraphValidator',
        self::CHECK_TWITTER         => 'PageTwitterValidator',
        self::CHECK_ROBOTS          => 'PageRobotsValidator',
        self::CHECK_HTMLLANG        => 'PageHtmllangValidator',
        self::CHECK_DUPLICATES      => 'PageDuplicatesValidator',
        self::CHECK_TIMING          => 'PageTimingValidator',
        self::CHECK_IMAGES          => 'PageImagesValidator',
    ];

    public const CHECK_HEADINGS        = 'headings';
    public const CHECK_CANONICAL       = 'canonical';
    public const CHECK_HREFLANG        = 'hreflang';
    public const CHECK_MARKET_SELECTOR = 'market-selector';
    public const CHECK_META            = 'meta';
    public const CHECK_OPENGRAPH       = 'opengraph';
    public const CHECK_TWITTER         = 'twitter';
    public const CHECK_ROBOTS          = 'robots';
    public const CHECK_HTMLLANG        = 'htmllang';
    public const CHECK_DUPLICATES      = 'duplicates';
    public const CHECK_TIMING          = 'timing';
    public const CHECK_IMAGES          = 'images';

    public const AVAILABLE_CHECKS = [
        self::CHECK_HEADINGS,
        self::CHECK_CANONICAL,
        self::CHECK_HREFLANG,
        self::CHECK_MARKET_SELECTOR,
        self::CHECK_META,
        self::CHECK_OPENGRAPH,
        self::CHECK_TWITTER,
        self::CHECK_ROBOTS,
        self::CHECK_HTMLLANG,
        self::CHECK_DUPLICATES,
        self::CHECK_TIMING,
        self::CHECK_IMAGES,
    ];

    // Everything that only reads the page. Images makes a request per image, so it has to be asked for.
    public const DEFAULT_CHECKS = [
        self::CHECK_HEADINGS,
        self::CHECK_CANONICAL,
        self::CHECK_HREFLANG,
        self::CHECK_MARKET_SELECTOR,
        self::CHECK_META,
        self::CHECK_OPENGRAPH,
        self::CHECK_TWITTER,
        self::CHECK_ROBOTS,
        self::CHECK_HTMLLANG,
        self::CHECK_DUPLICATES,
        self::CHECK_TIMING,
    ];

    public const CHECKS_ALL = 'all';

    /**
     * Work out which checks to run
     *
     * @param string|array|null $checks Csv of check names, 'all', or null for the defaults
     * @param string|array|null $skip Csv of check names to remove from the result
     * @return string[]
     * @throws CliException On an unknown check name
     */
    public function resolve( string|array|null $checks, string|array|null $skip = null ): array {
        $requested = $this->to_list( $checks );
        if ( ! $requested ) {
            $names = self::DEFAULT_CHECKS;
        } elseif ( $requested === [ self::CHECKS_ALL ] ) {
            $names = self::AVAILABLE_CHECKS;
        } else {
            $names = $requested;
        }

        $skipped = $this->to_list( $skip );
        foreach ( array_merge( $names, $skipped ) as $name ) {
            if ( ! in_array( $name, self::AVAILABLE_CHECKS, true ) ) {
                throw new CliException( sprintf( 'Unknown check "%s". Available checks: %s, or "all".', $name, implode( ', ', self::AVAILABLE_CHECKS ) ) );
            }
        }

        return array_values( array_unique( array_diff( $names, $skipped ) ) );
    }

    /**
     * @param string[] $names Check names, from resolve()
     * @return PageValidator[]
     */
    public function instances( array $names ): array {
        return array_map( fn( string $name ) => $this->instance( $name ), $names );
    }

    public function instance( string $name ): PageValidator {
        if ( ! in_array( $name, self::AVAILABLE_CHECKS, true ) ) {
            throw new CliException( sprintf( 'No validator found for check "%s"', $name ) );
        }

        $classname = self::VALIDATOR_NAMESPACE . self::VALIDATOR_CLASSES[ $name ];

        return new $classname();
    }

    private function to_list( string|array|null $value ): array {
        if ( ! is_array( $value ) ) {
            $value = explode( ',', (string) $value );
        }

        return array_values( array_filter( array_map( fn( $item ) => strtolower( trim( (string) $item ) ), $value ), fn( $item ) => $item !== '' ) );
    }
}
