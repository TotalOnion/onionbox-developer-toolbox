<?php

namespace OnionWordpressDeveloperToolbox\Models;

class PageFindingModel {
    public const SEVERITY_BAD     = 'bad';
    public const SEVERITY_WARNING = 'warning';

    /**
     * @param string $category Summary key, prefixed with the check name e.g. "canonical_missing"
     * @param string|null $url Set when the finding is about a different URL than the page being checked
     */
    public function __construct(
        public readonly string $category,
        public readonly string $severity,
        public readonly string $message,
        public readonly ?string $url = null
    ){}
}
