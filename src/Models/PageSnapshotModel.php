<?php

namespace OnionWordpressDeveloperToolbox\Models;

use DOMDocument;
use DOMElement;
use DOMXPath;
use OnionWordpressDeveloperToolbox\Services\UrlService;

/**
 * One fetched page, plus what the validators need to know about its market. The DOM is parsed once and shared.
 */
class PageSnapshotModel {
    private const UPPER = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    private const LOWER = 'abcdefghijklmnopqrstuvwxyz';

    public readonly UrlService $urls;
    private ?DOMXPath $xpath = null;

    /**
     * @param string $url The URL that was requested (on the host we test against)
     * @param array<string,string|string[]> $headers Response headers, lowercase names
     * @param string $language WPML language code of the page, lowercase, or '' when WPML is not in use
     * @param string[] $language_tags Codes the page's market may appear as in hreflang / html lang, lowercase
     * @param string $locale e.g. en_US
     * @param array<string,array{codes:string[],url:?string,home:?string,hidden:bool}> $markets Every market by WPML code. 'url' is this page's translation, if any
     * @param bool $noindex_expected True when the page is meant to carry a noindex
     * @param float $fetch_time Seconds the request for the HTML took, until the whole body arrived
     */
    public function __construct(
        public readonly string $url,
        public readonly string $body,
        public readonly array $headers = [],
        ?UrlService $urls = null,
        public readonly string $language = '',
        public readonly array $language_tags = [],
        public readonly string $locale = '',
        public readonly array $markets = [],
        public readonly bool $noindex_expected = false,
        public readonly float $fetch_time = 0.0
    ) {
        $this->urls = $urls ?? new UrlService();
    }

    public function xpath(): DOMXPath {
        if ( $this->xpath ) {
            return $this->xpath;
        }

        $previous_libxml_setting = libxml_use_internal_errors( true );
        $doc = new DOMDocument();
        $loaded = trim( $this->body ) !== ''
            && $doc->loadHTML( '<?xml encoding="UTF-8">' . $this->body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous_libxml_setting );

        if ( ! $loaded ) {
            $doc = new DOMDocument();
        }

        return $this->xpath = new DOMXPath( $doc );
    }

    public function header( string $name ): string {
        $value = $this->headers[ strtolower( $name ) ] ?? '';

        return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
    }

    /**
     * content="" of every <meta> whose $attribute (name or property) equals $value, case-insensitively
     *
     * @return string[]
     */
    public function metas( string $attribute, string $value ): array {
        $query = sprintf(
            "//meta[translate(@%s,'%s','%s')='%s']",
            $attribute,
            self::UPPER,
            self::LOWER,
            strtolower( $value )
        );

        $contents = [];
        foreach ( $this->xpath()->query( $query ) as $meta ) {
            /** @var DOMElement $meta */
            $contents[] = $this->normalise( $meta->getAttribute( 'content' ) );
        }

        return $contents;
    }

    /**
     * <link> elements whose rel contains the token, e.g. "canonical" or "alternate"
     *
     * @return DOMElement[]
     */
    public function links_with_rel( string $token ): array {
        $query = sprintf(
            "//link[contains(concat(' ',translate(normalize-space(@rel),'%s','%s'),' '),' %s ')]",
            self::UPPER,
            self::LOWER,
            strtolower( $token )
        );

        return iterator_to_array( $this->xpath()->query( $query ), false );
    }

    public function canonical_href(): ?string {
        foreach ( $this->links_with_rel( 'canonical' ) as $link ) {
            $href = trim( $link->getAttribute( 'href' ) );
            if ( $href !== '' ) {
                return $href;
            }
        }

        return null;
    }

    public function normalise( string $text ): string {
        return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
    }
}
