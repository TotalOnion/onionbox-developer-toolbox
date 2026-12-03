<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use DOMElement;
use OnionWordpressDeveloperToolbox\Models\HeadingModel;
use OnionWordpressDeveloperToolbox\Models\PageFindingModel;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

/**
 * Checks the heading outline of a page's <main> content: one h1, no skipped levels, no empty,
 * hidden or duplicated headings. Headings in header, nav, footer and aside are not checked.
 */
class PageHeadingValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'heading';

    private const TEMPLATE_TAGS = [ 'header', 'nav', 'footer', 'aside' ];
    private const DEFAULT_MAX_H1_LENGTH = 70;

    public function validate( PageSnapshotModel $snapshot ): array {
        $xpath = $snapshot->xpath();
        $has_main = $xpath->query( '//main | //*[@role="main"]' )->length > 0;

        $headings = [];
        foreach ( $xpath->query( '//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]' ) as $element ) {
            /** @var DOMElement $element */
            $headings[] = new HeadingModel(
                count( $headings ),
                (int) substr( $element->nodeName, 1 ),
                $this->text_of( $snapshot, $element ),
                $this->region_of( $element, $has_main ),
                $this->is_hidden( $element )
            );
        }

        $findings = [];
        if ( ! $has_main ) {
            $findings[] = $this->warning( 'no_main_landmark', 'The page has no <main> element, so headings from everywhere outside header, nav, footer and aside were checked.' );
        }

        return array_merge( $findings, $this->check_hierarchy( $headings ) );
    }

    /**
     * @param HeadingModel[] $headings Every heading on the page, in document order
     * @return PageFindingModel[]
     */
    private function check_hierarchy( array $headings ): array {
        $findings = [];
        $in_main = array_values( array_filter( $headings, fn( HeadingModel $heading ) => $heading->region === HeadingModel::REGION_MAIN ) );

        foreach ( $in_main as $heading ) {
            if ( $heading->is_hidden ) {
                $findings[] = $this->warning( 'hidden', sprintf( 'Hidden <h%d> "%s" is ignored by the outline, but check it is not hiding content from users.', $heading->level, $heading->text ) );
            }
        }

        // Hidden headings still sit in the markup, but an outline of them would mislead
        $visible = array_values( array_filter( $in_main, fn( HeadingModel $heading ) => ! $heading->is_hidden ) );

        foreach ( $visible as $heading ) {
            if ( $heading->text === '' ) {
                $findings[] = $this->bad( 'empty', sprintf( 'Empty <h%d>: it has no text and no image alt text %s.', $heading->level, $this->locate( $heading, $headings ) ) );
            }
        }

        $h1s = array_values( array_filter( $visible, fn( HeadingModel $heading ) => $heading->level === 1 ) );

        if ( ! $h1s ) {
            $h1_elsewhere = array_values( array_filter(
                $headings,
                fn( HeadingModel $heading ) => $heading->level === 1 && ! $heading->is_hidden && $heading->region !== HeadingModel::REGION_MAIN
            ) );

            $findings[] = $h1_elsewhere
                ? $this->bad( 'h1_outside_main', sprintf( 'The only <h1> ("%s") is outside the main content, in the header, nav, footer or aside.', $h1_elsewhere[0]->text ) )
                : $this->bad( 'missing_h1', 'The main content has no <h1>.' );
        } else {
            if ( count( $h1s ) > 1 ) {
                $findings[] = $this->warning(
                    'multiple_h1',
                    sprintf( '%d <h1> elements: "%s".', count( $h1s ), implode( '", "', array_map( fn( HeadingModel $heading ) => $heading->text, $h1s ) ) )
                );
            }

            if ( $visible[0]->level !== 1 ) {
                $findings[] = $this->warning( 'first_not_h1', sprintf( 'The first heading is an <h%d> ("%s"), before the <h1>.', $visible[0]->level, $visible[0]->text ) );
            }

            $max_length = $this->int_flag( 'max-h1-length', self::DEFAULT_MAX_H1_LENGTH );
            foreach ( $h1s as $h1 ) {
                if ( mb_strlen( $h1->text ) > $max_length ) {
                    $findings[] = $this->warning( 'long_h1', sprintf( '<h1> is %d characters, over the %d recommended: "%s".', mb_strlen( $h1->text ), $max_length, $h1->text ) );
                }
            }
        }

        // Only look for jumps down the outline; going back up (h4 to h2) is fine
        $previous = $visible ? $visible[0] : null;
        foreach ( array_slice( $visible, 1 ) as $heading ) {
            if ( $heading->level > $previous->level + 1 ) {
                $findings[] = $this->bad( 'skipped_level', sprintf( '<h%d> "%s" follows an <h%d>, skipping a level.', $heading->level, $heading->text, $previous->level ) );
            }
            $previous = $heading;
        }

        $seen = [];
        foreach ( $visible as $heading ) {
            if ( $heading->text !== '' ) {
                $seen[ $heading->level . '|' . mb_strtolower( $heading->text ) ][] = $heading;
            }
        }
        foreach ( $seen as $matches ) {
            if ( count( $matches ) > 1 ) {
                $findings[] = $this->warning( 'duplicate', sprintf( '%d <h%d> elements share the text "%s".', count( $matches ), $matches[0]->level, $matches[0]->text ) );
            }
        }

        return $findings;
    }

    /**
     * Where a heading sits on the page, so an empty one can be found among its neighbours
     *
     * @param HeadingModel[] $headings
     */
    private function locate( HeadingModel $heading, array $headings ): string {
        $position = sprintf( 'heading %d of %d', $heading->index + 1, count( $headings ) );
        $before = $headings[ $heading->index - 1 ] ?? null;
        if ( ! $before ) {
            return sprintf( '(%s)', $position );
        }

        return sprintf( '(%s, after H%d "%s")', $position, $before->level, mb_strimwidth( $before->text, 0, 40, '...' ) );
    }

    private function region_of( DOMElement $element, bool $has_main ): string {
        $in_template = false;
        for ( $node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode ) {
            if ( $node->nodeName === 'main' || strtolower( $node->getAttribute( 'role' ) ) === 'main' ) {
                // A <header> inside <main> (e.g. an article header) is still content
                return HeadingModel::REGION_MAIN;
            }
            if ( in_array( $node->nodeName, self::TEMPLATE_TAGS, true ) ) {
                $in_template = true;
            }
        }

        if ( $in_template ) {
            return HeadingModel::REGION_TEMPLATE;
        }

        return $has_main ? HeadingModel::REGION_OUTSIDE : HeadingModel::REGION_MAIN;
    }

    private function is_hidden( DOMElement $element ): bool {
        for ( $node = $element; $node instanceof DOMElement; $node = $node->parentNode ) {
            if (
                $node->hasAttribute( 'hidden' )
                || strtolower( $node->getAttribute( 'aria-hidden' ) ) === 'true'
                || preg_match( '/(display\s*:\s*none|visibility\s*:\s*hidden)/i', $node->getAttribute( 'style' ) )
                || $node->nodeName === 'template'
            ) {
                return true;
            }
        }

        return false;
    }

    private function text_of( PageSnapshotModel $snapshot, DOMElement $element ): string {
        $text = $snapshot->normalise( $element->textContent );
        if ( $text !== '' ) {
            return $text;
        }

        // A heading that is just an image is read by its alt text
        $alts = [];
        foreach ( $element->getElementsByTagName( 'img' ) as $image ) {
            $alts[] = $image->getAttribute( 'alt' );
        }

        return $snapshot->normalise( implode( ' ', $alts ) );
    }
}
