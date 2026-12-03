<?php

namespace OnionWordpressDeveloperToolbox\Validators\Page;

use OnionWordpressDeveloperToolbox\Models\PageFindingModel;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

/**
 * Finds titles and meta descriptions shared by several pages of the same language. Needs the whole run,
 * so findings come from finish().
 */
class PageDuplicatesValidator extends PageValidator {
    protected const CATEGORY_PREFIX = 'duplicates';

    private const EXAMPLES = 3;

    private array $seen = []; // 'title'|'description' => language|text => URLs

    public function validate( PageSnapshotModel $snapshot ): array {
        $title = $snapshot->xpath()->query( '//head/title' )->item( 0 );
        $values = [
            'title'       => $title ? $snapshot->normalise( $title->textContent ) : '',
            'description' => $snapshot->metas( 'name', 'description' )[0] ?? '',
        ];

        // The same text on different markets (en-gb and en-us) is expected, so group within a language
        foreach ( $values as $kind => $text ) {
            if ( $text !== '' ) {
                $this->seen[ $kind ][ $snapshot->language . '|' . mb_strtolower( $text ) ][] = $snapshot->url;
            }
        }

        return [];
    }

    public function finish(): array {
        $findings = [];
        foreach ( $this->seen as $kind => $groups ) {
            foreach ( $groups as $key => $urls ) {
                if ( count( $urls ) < 2 ) {
                    continue;
                }

                [ $language, $text ] = explode( '|', $key, 2 );
                foreach ( $urls as $url ) {
                    $others = array_values( array_diff( $urls, [ $url ] ) );
                    $findings[] = new PageFindingModel(
                        static::CATEGORY_PREFIX . '_' . $kind,
                        PageFindingModel::SEVERITY_WARNING,
                        sprintf(
                            'The %s "%s" is shared with %d other page(s)%s, e.g. %s.',
                            $kind,
                            mb_strimwidth( $text, 0, 80, '...' ),
                            count( $others ),
                            $language ? sprintf( ' in "%s"', $language ) : '',
                            implode( ', ', array_slice( $others, 0, self::EXAMPLES ) )
                        ),
                        $url
                    );
                }
            }
        }

        return $findings;
    }
}
