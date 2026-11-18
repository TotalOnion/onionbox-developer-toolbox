<?php

namespace OnionWordpressDeveloperToolbox\Validators\Headings;

use DOMDocument;
use DOMElement;
use DOMXPath;
use OnionWordpressDeveloperToolbox\Models\HeadingModel;

/**
 * Extracts the heading outline of a page's main content and flags SEO hierarchy problems.
 * Pure HTML in, results out, so it can be tested without WordPress.
 */
class HeadingHierarchyValidator {
    public const SEVERITY_BAD     = 'bad';
    public const SEVERITY_WARNING = 'warning';

    public const RULE_MISSING_H1       = 'missing_h1';
    public const RULE_H1_OUTSIDE_MAIN  = 'h1_outside_main';
    public const RULE_MULTIPLE_H1      = 'multiple_h1';
    public const RULE_FIRST_NOT_H1     = 'first_not_h1';
    public const RULE_SKIPPED_LEVEL    = 'skipped_level';
    public const RULE_EMPTY_HEADING    = 'empty_heading';
    public const RULE_HIDDEN_HEADING   = 'hidden_heading';
    public const RULE_DUPLICATE        = 'duplicate_heading';
    public const RULE_LONG_H1          = 'long_h1';
    public const RULE_NO_MAIN_LANDMARK = 'no_main_landmark';

    public const RULE_SEVERITIES = [
        self::RULE_MISSING_H1       => self::SEVERITY_BAD,
        self::RULE_H1_OUTSIDE_MAIN  => self::SEVERITY_BAD,
        self::RULE_MULTIPLE_H1      => self::SEVERITY_WARNING,
        self::RULE_FIRST_NOT_H1     => self::SEVERITY_WARNING,
        self::RULE_SKIPPED_LEVEL    => self::SEVERITY_BAD,
        self::RULE_EMPTY_HEADING    => self::SEVERITY_BAD,
        self::RULE_HIDDEN_HEADING   => self::SEVERITY_WARNING,
        self::RULE_DUPLICATE        => self::SEVERITY_WARNING,
        self::RULE_LONG_H1          => self::SEVERITY_WARNING,
        self::RULE_NO_MAIN_LANDMARK => self::SEVERITY_WARNING,
    ];

    public const RULE_LABELS = [
        self::RULE_MISSING_H1       => 'Missing H1',
        self::RULE_H1_OUTSIDE_MAIN  => 'H1 outside main content',
        self::RULE_MULTIPLE_H1      => 'Multiple H1s',
        self::RULE_FIRST_NOT_H1     => 'First heading is not the H1',
        self::RULE_SKIPPED_LEVEL    => 'Skipped heading level',
        self::RULE_EMPTY_HEADING    => 'Empty heading',
        self::RULE_HIDDEN_HEADING   => 'Hidden heading',
        self::RULE_DUPLICATE        => 'Duplicate heading text',
        self::RULE_LONG_H1          => 'Overlong H1',
        self::RULE_NO_MAIN_LANDMARK => 'No <main> element',
    ];

    private const TEMPLATE_TAGS = [ 'header', 'nav', 'footer', 'aside' ];

    public function __construct( private int $max_h1_length = 70 ) {}

    /**
     * @return array{headings: HeadingModel[], issues: array<int, array{rule: string, severity: string, message: string, heading_index: ?int}>, ignored: int}
     *         'ignored' is the number of headings skipped because they are outside the main content.
     */
    public function analyse( string $html ): array {
        $result = [ 'headings' => [], 'issues' => [], 'ignored' => 0 ];

        $doc = $this->load( $html );
        if ( ! $doc ) {
            $this->add_issue( $result, self::RULE_MISSING_H1, 'The page has no HTML to read headings from.' );
            return $result;
        }

        $xpath = new DOMXPath( $doc );
        $has_main = $xpath->query( '//main | //*[@role="main"]' )->length > 0;

        $index = 0;
        foreach ( $xpath->query( '//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]' ) as $element ) {
            /** @var DOMElement $element */
            $region = $this->region_of( $element, $has_main );
            $result['headings'][] = new HeadingModel(
                $index++,
                (int) substr( $element->nodeName, 1 ),
                $this->text_of( $element ),
                $region,
                $this->is_hidden( $element )
            );
        }

        if ( ! $has_main ) {
            $this->add_issue( $result, self::RULE_NO_MAIN_LANDMARK, 'The page has no <main> element, so headings from everywhere outside header, nav, footer and aside were checked.' );
        }

        $result['ignored'] = count( array_filter(
            $result['headings'],
            fn( HeadingModel $heading ) => $heading->region !== HeadingModel::REGION_MAIN
        ) );

        $this->check_hierarchy( $result );

        return $result;
    }

    private function check_hierarchy( array &$result ): void {
        $in_main = array_values( array_filter(
            $result['headings'],
            fn( HeadingModel $heading ) => $heading->region === HeadingModel::REGION_MAIN
        ) );

        foreach ( $in_main as $heading ) {
            if ( $heading->is_hidden ) {
                $this->add_issue( $result, self::RULE_HIDDEN_HEADING, sprintf( 'Hidden <h%d> "%s" is ignored by the outline, but check it is not hiding content from users.', $heading->level, $heading->text ), $heading );
            }
        }

        // Hidden headings still sit in the markup, but an outline of them would mislead
        $visible = array_values( array_filter( $in_main, fn( HeadingModel $heading ) => ! $heading->is_hidden ) );

        foreach ( $visible as $heading ) {
            if ( $heading->text === '' ) {
                $this->add_issue( $result, self::RULE_EMPTY_HEADING, sprintf( 'Empty <h%d>: it has no text and no image alt text.', $heading->level ), $heading );
            }
        }

        $h1s = array_values( array_filter( $visible, fn( HeadingModel $heading ) => $heading->level === 1 ) );

        if ( ! $h1s ) {
            $h1_elsewhere = array_filter(
                $result['headings'],
                fn( HeadingModel $heading ) => $heading->level === 1 && ! $heading->is_hidden && $heading->region !== HeadingModel::REGION_MAIN
            );

            if ( $h1_elsewhere ) {
                $this->add_issue( $result, self::RULE_H1_OUTSIDE_MAIN, sprintf( 'The only <h1> ("%s") is outside the main content, in the header, nav, footer or aside.', reset( $h1_elsewhere )->text ), reset( $h1_elsewhere ) );
            } else {
                $this->add_issue( $result, self::RULE_MISSING_H1, 'The main content has no <h1>.' );
            }
        } else {
            if ( count( $h1s ) > 1 ) {
                $this->add_issue(
                    $result,
                    self::RULE_MULTIPLE_H1,
                    sprintf( '%d <h1> elements: "%s".', count( $h1s ), implode( '", "', array_map( fn( HeadingModel $heading ) => $heading->text, $h1s ) ) ),
                    $h1s[1]
                );
            }

            if ( $visible[0]->level !== 1 ) {
                $this->add_issue( $result, self::RULE_FIRST_NOT_H1, sprintf( 'The first heading is an <h%d> ("%s"), before the <h1>.', $visible[0]->level, $visible[0]->text ), $visible[0] );
            }

            foreach ( $h1s as $h1 ) {
                if ( mb_strlen( $h1->text ) > $this->max_h1_length ) {
                    $this->add_issue( $result, self::RULE_LONG_H1, sprintf( '<h1> is %d characters, over the %d recommended: "%s".', mb_strlen( $h1->text ), $this->max_h1_length, $h1->text ), $h1 );
                }
            }
        }

        // Only look for jumps down the outline; going back up (h4 to h2) is fine
        $previous = $visible ? $visible[0] : null;
        foreach ( array_slice( $visible, 1 ) as $heading ) {
            if ( $heading->level > $previous->level + 1 ) {
                $this->add_issue( $result, self::RULE_SKIPPED_LEVEL, sprintf( '<h%d> "%s" follows an <h%d>, skipping a level.', $heading->level, $heading->text, $previous->level ), $heading );
            }
            $previous = $heading;
        }

        $seen = [];
        foreach ( $visible as $heading ) {
            if ( $heading->text === '' ) {
                continue;
            }
            $key = $heading->level . '|' . mb_strtolower( $heading->text );
            $seen[ $key ][] = $heading;
        }
        foreach ( $seen as $matches ) {
            if ( count( $matches ) > 1 ) {
                $this->add_issue( $result, self::RULE_DUPLICATE, sprintf( '%d <h%d> elements share the text "%s".', count( $matches ), $matches[0]->level, $matches[0]->text ), $matches[1] );
            }
        }
    }

    private function add_issue( array &$result, string $rule, string $message, ?HeadingModel $heading = null ): void {
        $result['issues'][] = [
            'rule'          => $rule,
            'severity'      => self::RULE_SEVERITIES[ $rule ],
            'message'       => $message,
            'heading_index' => $heading?->index,
        ];
    }

    private function load( string $html ): ?DOMDocument {
        if ( ! trim( $html ) ) {
            return null;
        }

        $previous_libxml_setting = libxml_use_internal_errors( true );
        $doc = new DOMDocument();
        $loaded = $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous_libxml_setting );

        return $loaded ? $doc : null;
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

    private function text_of( DOMElement $element ): string {
        $text = $this->normalise( $element->textContent );
        if ( $text !== '' ) {
            return $text;
        }

        // A heading that is just an image is read by its alt text
        $alts = [];
        foreach ( $element->getElementsByTagName( 'img' ) as $image ) {
            $alts[] = $image->getAttribute( 'alt' );
        }

        return $this->normalise( implode( ' ', $alts ) );
    }

    private function normalise( string $text ): string {
        return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
    }
}
