<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

/**
 * Times how long the server takes to return the page's HTML. This is not the browser's DOM load time,
 * which needs a real browser. Cold caches and local dev servers make it noisy, so it is most useful against a deployed site.
 */
class PageTimingValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'timing';

    private const DEFAULT_WARN_SECONDS = 1.0;
    private const DEFAULT_BAD_SECONDS  = 3.0;

    public function validate( PageSnapshotModel $snapshot ): array {
        $warn = $this->float_flag( 'timing-warn', self::DEFAULT_WARN_SECONDS );
        $bad = $this->float_flag( 'timing-bad', self::DEFAULT_BAD_SECONDS );

        if ( $snapshot->fetch_time > $bad ) {
            return [ $this->bad( 'very_slow', sprintf( 'The HTML took %.2fs to fetch, over the %gs limit.', $snapshot->fetch_time, $bad ) ) ];
        }

        if ( $snapshot->fetch_time > $warn ) {
            return [ $this->warning( 'slow', sprintf( 'The HTML took %.2fs to fetch, over the %gs target.', $snapshot->fetch_time, $warn ) ) ];
        }

        return [];
    }
}
