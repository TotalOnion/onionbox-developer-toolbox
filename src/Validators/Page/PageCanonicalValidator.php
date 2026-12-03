<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use DOMElement;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

class PageCanonicalValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'canonical';

    public function validate( PageSnapshotModel $snapshot ): array {
        $links = $snapshot->links_with_rel( 'canonical' );
        if ( ! $links ) {
            return [ $this->bad( 'missing', 'No <link rel="canonical"> found.' ) ];
        }

        $findings = [];
        $hrefs = array_unique( array_map( fn( DOMElement $link ) => trim( $link->getAttribute( 'href' ) ), $links ) );
        if ( count( $links ) > 1 ) {
            $findings[] = $this->bad( 'multiple', sprintf( '%d canonical tags (%s); search engines may ignore them all.', count( $links ), implode( ', ', array_filter( $hrefs ) ) ?: 'all empty' ) );
        }

        if ( $links[0]->parentNode->nodeName !== 'head' ) {
            $findings[] = $this->warning( 'not_in_head', 'The canonical tag is not in the <head>, so search engines will ignore it.' );
        }

        $href = trim( $links[0]->getAttribute( 'href' ) );
        if ( $href === '' ) {
            return array_merge( $findings, [ $this->bad( 'invalid', 'The canonical href is empty.' ) ] );
        }

        if ( ! preg_match( '#^https?://#i', $href ) ) {
            return array_merge( $findings, [ $this->bad( 'invalid', sprintf( 'The canonical "%s" is not an absolute http(s) URL.', $href ) ) ] );
        }

        if ( ! $snapshot->urls->is_own_host( $href ) ) {
            return array_merge( $findings, [ $this->warning( 'foreign_host', sprintf( 'The canonical "%s" is on another domain.', $href ) ) ] );
        }

        if ( $snapshot->urls->comparable( $href ) !== $snapshot->urls->comparable( $snapshot->url ) ) {
            $findings[] = $this->warning( 'not_self', sprintf( 'The canonical points to %s rather than to this page. Check that is intended.', $href ) );
        }

        return $findings;
    }
}
