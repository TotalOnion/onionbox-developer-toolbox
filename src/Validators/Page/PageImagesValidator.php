<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use DOMElement;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;
use OnionWordpressDeveloperToolbox\Services\HttpService;
use OnionWordpressDeveloperToolbox\Services\ResourceCheckService;

/**
 * Checks every image on the site's own domain (src, srcset, lazy-load data attributes, og:image and
 * twitter:image) gives a 200. Makes a request per distinct image, so it is not run by default.
 */
class PageImagesValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'images';

    private ?ResourceCheckService $resources = null;

    public function validate( PageSnapshotModel $snapshot ): array {
        $this->resources ??= new ResourceCheckService( new HttpService(), $snapshot->urls );

        $findings = [];
        foreach ( $this->collect_urls( $snapshot ) as $image ) {
            $result = $this->resources->check( $image );

            if ( $result['status'] === 'redirected' ) {
                $findings[] = $this->warning( 'redirected', sprintf( 'Image %s redirects (%d) to %s.', $image, $result['code'], $result['location'] ?: '?' ) );
            } elseif ( $result['status'] === 'broken' ) {
                $findings[] = $this->bad( 'broken', sprintf( 'Image %s %s.', $image, $result['message'] ) );
            }
        }

        return $findings;
    }

    /**
     * @return string[] Distinct full local URLs of images on this site's domain
     */
    public function collect_urls( PageSnapshotModel $snapshot ): array {
        $xpath = $snapshot->xpath();
        $urls = $snapshot->urls;

        $base_url = $snapshot->url;
        $base = $xpath->query( '//base[@href]' )->item( 0 );
        if ( $base instanceof DOMElement ) {
            $base_url = $urls->resolve( $snapshot->url, $base->getAttribute( 'href' ) ) ?: $snapshot->url;
        }

        $raw = [];
        foreach ( $xpath->query( '//img | //picture/source | //video[@poster]' ) as $element ) {
            /** @var DOMElement $element */
            foreach ( [ 'src', 'data-src', 'poster' ] as $attribute ) {
                if ( $element->hasAttribute( $attribute ) ) {
                    $raw[] = $element->getAttribute( $attribute );
                }
            }
            foreach ( [ 'srcset', 'data-srcset' ] as $attribute ) {
                if ( $element->hasAttribute( $attribute ) ) {
                    $raw = array_merge( $raw, $urls->parse_srcset( $element->getAttribute( $attribute ) ) );
                }
            }
        }

        $raw = array_merge(
            $raw,
            $snapshot->metas( 'property', 'og:image' ),
            $snapshot->metas( 'name', 'twitter:image' )
        );

        $images = [];
        foreach ( $raw as $link ) {
            $link = trim( $link );
            if ( $link === '' || preg_match( '/^(data|blob|about|javascript):/i', $link ) ) {
                continue;
            }

            $absolute = $urls->resolve( $base_url, $link );
            $local = $absolute ? $urls->to_local_url( preg_replace( '/#.*$/', '', $absolute ) ) : null;
            if ( $local ) {
                $images[ $local ] = true;
            }
        }

        return array_keys( $images );
    }
}
