<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

/**
 * Checks the page's indexing directives (meta robots, googlebot and X-Robots-Tag) match what the site intends
 */
class PageRobotsValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'robots';

    public function validate( PageSnapshotModel $snapshot ): array {
        $directives = array_merge(
            $snapshot->metas( 'name', 'robots' ),
            $snapshot->metas( 'name', 'googlebot' ),
            [ $snapshot->header( 'x-robots-tag' ) ]
        );
        $directives = strtolower( implode( ',', $directives ) );

        $noindex  = (bool) preg_match( '/\b(noindex|none)\b/', $directives );
        $nofollow = (bool) preg_match( '/\b(nofollow|none)\b/', $directives );

        $findings = [];
        if ( $noindex && ! $snapshot->noindex_expected ) {
            $findings[] = $this->bad( 'unexpected_noindex', 'The page is noindex, so it will drop out of search results, but nothing says it should be.' );
        } elseif ( ! $noindex && $snapshot->noindex_expected ) {
            $findings[] = $this->bad( 'missing_noindex', 'The page is set to noindex in the CMS, but no noindex directive was served.' );
        }

        if ( $nofollow && ! $snapshot->noindex_expected ) {
            $findings[] = $this->warning( 'nofollow', 'The page is nofollow, so search engines will not follow its links.' );
        }

        return $findings;
    }
}
