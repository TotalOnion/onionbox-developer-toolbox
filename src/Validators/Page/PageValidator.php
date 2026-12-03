<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageFindingModel;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

abstract class PageValidator {

    /** Prefix of every category this check reports, e.g. "canonical" for "canonical_missing" */
    protected const CATEGORY_PREFIX = '';

    protected array $flags = [];

    public function set_flags( array $flags ): void {
        $this->flags = $flags;
    }

    /**
     * @return PageFindingModel[]
     */
    abstract public function validate( PageSnapshotModel $snapshot ): array;

    /**
     * Findings that can only be known after every page has been seen
     *
     * @return PageFindingModel[]
     */
    public function finish(): array {
        return [];
    }

    protected function bad( string $key, string $message, ?string $url = null ): PageFindingModel {
        return new PageFindingModel( static::CATEGORY_PREFIX . '_' . $key, PageFindingModel::SEVERITY_BAD, $message, $url );
    }

    protected function warning( string $key, string $message, ?string $url = null ): PageFindingModel {
        return new PageFindingModel( static::CATEGORY_PREFIX . '_' . $key, PageFindingModel::SEVERITY_WARNING, $message, $url );
    }

    protected function int_flag( string $name, int $default ): int {
        $value = (int) ( $this->flags[ $name ] ?? $default );

        return $value > 0 ? $value : $default;
    }

    protected function float_flag( string $name, float $default ): float {
        $value = (float) ( $this->flags[ $name ] ?? $default );

        return $value > 0 ? $value : $default;
    }

    /**
     * @return string[] Lowercase items of a csv flag, which may also be an array when it came from the local config
     */
    protected function csv_flag( string $name ): array {
        $value = $this->flags[ $name ] ?? [];
        if ( ! is_array( $value ) ) {
            $value = explode( ',', (string) $value );
        }

        return array_values( array_filter( array_map( fn( $item ) => strtolower( trim( (string) $item ) ), $value ), fn( $item ) => $item !== '' ) );
    }
}
