<?php

namespace OnionWordpressDeveloperToolbox\Models;

class HeadingModel {
    public const REGION_MAIN     = 'main';
    public const REGION_TEMPLATE = 'template'; // header, nav, footer or aside
    public const REGION_OUTSIDE  = 'outside';  // in the page, but not in <main>

    public function __construct(
        public readonly int $index,
        public readonly int $level,
        public readonly string $text,
        public readonly string $region,
        public readonly bool $is_hidden
    ){}
}
