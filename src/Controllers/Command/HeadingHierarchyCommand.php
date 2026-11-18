<?php

namespace OnionWordpressDeveloperToolbox\Controllers\Command;

use WP_CLI;
use WP_Http;
use WP_Post;
use OnionWordpressDeveloperToolbox\Exceptions\WpDatabaseException;
use OnionWordpressDeveloperToolbox\Models\HeadingModel;
use OnionWordpressDeveloperToolbox\Services\DatabaseService;
use OnionWordpressDeveloperToolbox\Validators\Headings\HeadingHierarchyValidator;

class HeadingHierarchyCommand extends AbstractCommandController
{
    const COMMAND_NAME = 'heading-hierarchy';

    private const LOG_AS_BAD      = 'bad';
    private const LOG_AS_WARNING  = 'warning';

    private const FAIL_ON_NONE    = 'none';
    private const FAIL_ON_BAD     = 'bad';
    private const FAIL_ON_WARNING = 'warning';

    private const HTTP_ERROR_RULE = 'http_error';
    private const REQUEST_TIMEOUT = 30;

    protected array $flags = [
        'ignore-local-config'        => false,
        'progress'                   => false,
        'target-post-types'          => null,
        'target-path'                => null,
        'target-ids'                 => null,
        'exclude-suppressed-markets' => false,
        'max-h1-length'              => 70,
        'fail-on'                    => self::FAIL_ON_NONE,
        'format'                     => AbstractCommandController::OUTPUT_FORMAT_DEFAULT,
        'verbose'                    => false,
        'vverbose'                   => false,
    ];

    // Counts for the summary; 'rules' is the number of issues per rule
    private array $summary = [
        'pages_checked'     => 0,
        'pages_ok'          => 0,
        'pages_skipped'     => 0,
        'pages_with_issues' => 0,
        'rules'             => [],
    ];

    private array $hidden_languages = []; // WPML hidden language codes

    private ?DatabaseService $database_service;
    private ?HeadingHierarchyValidator $validator = null;

    /**
     * @inheritDoc
     */
    public function __construct( $pluginName, $version ) {
        $this->database_service = new DatabaseService;
        parent::__construct( $pluginName, $version );
    }

    /**
     * Checks that the <h1>-<h6> headings in each page's main content form a correct hierarchy for SEO:
     * one h1, no skipped levels, no empty, hidden or duplicated headings.
     *
     * Only the <main> content is checked. Headings in the header, nav, footer and aside are reported
     * as ignored. With no target flags, every published post of every public post type is checked,
     * except noindex posts and posts in WPML hidden languages.
     *
     * [--ignore-local-config]
     * : Don't parse the .onionbox-config.json
     *
     * [--progress]
     * : Output a % progress
     *
     * [--target-post-types=<post-type>...]
     * : Test all of a post type. Pass in a csv to do multiple
     *
     * [--target-path=<path>]
     * : Test a specific path or full URL, e.g. /about-us/ or https://redbreastwhiskey.test/about-us/
     *
     * [--target-ids=<ids>...]
     * : Test a specific post ID. Pass in a csv for multiple.
     *
     * [--exclude-suppressed-markets]
     * : By default markets hidden with SEOPress Helper are scanned. Excluding them will skip them in the audit.
     *
     * [--max-h1-length=<characters>]
     * : An h1 longer than this is a warning. Defaults to 70
     *
     * [--fail-on=<none|bad|warning>]
     * : Exit with code 1 if any issue at this severity (or worse) is found, so a pipeline can fail. Defaults to none
     *
     * [--format=<stdout|json>]
     * : Whether the output should be to console or as a json file. Json format is always verbose.
     *
     * [--verbose]
     * : Show passes as well as failures, and extra info in general.
     *
     * [--vverbose]
     * : Also print each page's heading outline
     */
    public function __invoke( array $args, array $flags ):void
    {
        // Large sites have thousands of pages; don't let PHP stop the crawl part way
        @set_time_limit( 0 );

        parent::__invoke( $args, $flags );

        if ( ! $this->validate_flags() ) {
            $this->output( self::OUTPUT_AS_ERROR, 'Invalid flag settings', self::IS_FATAL );
        }

        $this->validator = new HeadingHierarchyValidator( (int) $this->flags['max-h1-length'] );

        $wpml_settings = get_option( 'icl_sitepress_settings' );
        $this->hidden_languages = array_map( 'strtolower', (array) ( $wpml_settings['hidden_languages'] ?? [] ) );

        try {
            $targets = $this->get_targets();
        } catch ( WpDatabaseException $e ) {
            $this->output( self::OUTPUT_AS_ERROR, sprintf( 'Failed to load targets. Error %s', $e->getMessage() ), self::IS_FATAL );
            return;
        }

        if ( ! $targets ) {
            $this->output( self::OUTPUT_AS_WARNING, 'No matching targets found' );
            return;
        }

        $total_targets = count( $targets );
        $this->output( self::OUTPUT_AS_LOG, sprintf( 'Checking %d targets', $total_targets ) );

        foreach ( array_values( $targets ) as $position => $post ) {
            $this->test_post( $post );

            if ( $this->flags['progress'] ) {
                $this->output( self::OUTPUT_AS_LOG, sprintf( '%0.01f%%', ( 100 / $total_targets ) * ( $position + 1 ) ) );
            }
        }

        $this->finish();
    }

    protected function validate_flags():bool {
        if ( ! parent::validate_flags() ) {
            return false;
        }

        if ( ! in_array( $this->flags['fail-on'], [ self::FAIL_ON_NONE, self::FAIL_ON_BAD, self::FAIL_ON_WARNING ], true ) ) {
            return false;
        }

        return (int) $this->flags['max-h1-length'] > 0;
    }

    /**
     * Resolve the selection flags to posts. Like ldjson, the first of path, post types, ids wins.
     *
     * @return WP_Post[]
     * @throws WpDatabaseException
     */
    private function get_targets(): array {
        if ( $this->flags['target-path'] ) {
            // get_post_by_url() needs a path, and the user may have pasted a full URL
            $parts = parse_url( (string) $this->flags['target-path'] );
            $path = '/' . ltrim( (string) ( $parts['path'] ?? '' ), '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );

            // url_to_postid() only recognises the home page as a full URL, not as "/"
            $front_page = $path === '/' && get_option( 'show_on_front' ) === 'page' ? get_post( (int) get_option( 'page_on_front' ) ) : null;
            if ( $front_page instanceof WP_Post ) {
                return [ $front_page ];
            }

            return [ $this->database_service->get_post_by_url( $path ) ];
        }

        $post_types = $this->csv_to_array( $this->flags['target-post-types'] );
        if ( ! $post_types && $this->flags['target-ids'] ) {
            $ids = array_filter( $this->csv_to_array( $this->flags['target-ids'] ), 'ctype_digit' );

            return $this->database_service->get_posts_by_ids( array_map( 'intval', $ids ) );
        }

        if ( $post_types ) {
            $unknown = array_filter( $post_types, fn( $post_type ) => ! post_type_exists( $post_type ) );
            if ( $unknown ) {
                $this->output( self::OUTPUT_AS_WARNING, sprintf( 'Unknown post types ignored: %s', implode( ', ', $unknown ) ) );
                $post_types = array_values( array_diff( $post_types, $unknown ) );
            }
        } else {
            $post_types = array_values( array_diff( get_post_types( [ 'public' => true ] ), [ 'attachment' ] ) );
        }

        if ( ! $post_types ) {
            return [];
        }

        $posts = $this->database_service->get_posts_by_types( $post_types, (bool) $this->flags['exclude-suppressed-markets'] );

        return array_values( array_filter( $posts, fn( WP_Post $post ) => ! $this->is_excluded_from_seo( $post ) ) );
    }

    /**
     * Pages search engines are told to ignore, or that are in a hidden WPML language, need no SEO audit
     */
    private function is_excluded_from_seo( WP_Post $post ): bool {
        if ( get_post_meta( $post->ID, '_seopress_robots_index', true ) === 'yes' ) {
            return true;
        }

        if ( ! $this->hidden_languages ) {
            return false;
        }

        $language = apply_filters(
            'wpml_element_language_code',
            null,
            [ 'element_id' => $post->ID, 'element_type' => 'post_' . $post->post_type ]
        );

        return $language && in_array( strtolower( $language ), $this->hidden_languages, true );
    }

    private function test_post( WP_Post $post ): void {
        $url = $this->http_service->get_post_permalink( $post );
        $page = [
            'url'       => $url,
            'post_id'   => $post->ID,
            'post_type' => $post->post_type,
            'issues'    => [],
        ];

        if ( $post->post_status !== 'publish' ) {
            $this->summary['pages_skipped']++;
            $this->output( self::OUTPUT_AS_LOG, sprintf( '%s: Skipped, status is "%s".', $url, $post->post_status ) );
            return;
        }

        $this->summary['pages_checked']++;
        if ( $this->flags['verbose'] ) {
            $this->output( self::OUTPUT_AS_LOG, sprintf( '%s: Info: Checking', $url ) );
        }

        $response = $this->http_service->get(
            // Percent-encode non-ASCII characters, e.g. "/ko-kr/제품/", so WP_Http accepts the URL
            preg_replace_callback( '/[^\x20-\x7f]/', fn( $match ) => rawurlencode( $match[0] ), $url ),
            [ 'timeout' => self::REQUEST_TIMEOUT ]
        );

        if ( is_wp_error( $response ) ) {
            $this->record_issue( $page, self::HTTP_ERROR_RULE, self::LOG_AS_BAD, sprintf( 'Failed to load the page. Error "%s".', $response->get_error_message() ) );
        } elseif ( (int) $response['response']['code'] !== WP_Http::OK ) {
            $this->record_issue( $page, self::HTTP_ERROR_RULE, self::LOG_AS_BAD, sprintf( 'Gave a %d response, expected 200.', $response['response']['code'] ) );
        } else {
            $result = $this->validator->analyse( (string) $response['body'] );

            foreach ( $result['issues'] as $issue ) {
                $this->record_issue( $page, $issue['rule'], $issue['severity'], $issue['message'], $issue['heading_index'] );
            }

            if ( $result['ignored'] && $this->flags['verbose'] ) {
                $this->output( self::OUTPUT_AS_LOG, sprintf( '%s: Info: %d headings in the header, nav, footer, aside or outside <main> were not checked.', $url, $result['ignored'] ) );
            }

            if ( $this->flags['vverbose'] ) {
                foreach ( $result['headings'] as $heading ) {
                    $this->output( self::OUTPUT_AS_LOG, sprintf( '%s%s %s%s', str_repeat( '  ', $heading->level - 1 ), 'H' . $heading->level, $heading->text, $heading->region !== HeadingModel::REGION_MAIN ? ' (not checked)' : '' ) );
                }
            }
        }

        if ( $page['issues'] ) {
            $this->summary['pages_with_issues']++;
        } else {
            $this->summary['pages_ok']++;
            $this->json_output['stats']['good']++;
            if ( $this->flags['verbose'] ) {
                $this->output( self::OUTPUT_AS_LOG, sprintf( '%s: passed.', $url ) );
            }
        }
    }

    /**
     * Count an issue, print it and add it to the page and the JSON output
     *
     * @param array $page The page being tested, updated with the issue
     * @param string $log_as 'bad' or 'warning'
     * @param int|null $heading_index Position of the heading among all headings on the page, if the issue is about one
     */
    private function record_issue( array &$page, string $rule, string $log_as, string $message, ?int $heading_index = null ): void {
        $page['issues'][] = $rule;

        $this->summary['rules'][ $rule ] = ( $this->summary['rules'][ $rule ] ?? 0 ) + 1;
        $this->json_output['issues'][] = [
            'severity'  => $log_as,
            'category'  => $rule,
            'url'       => $page['url'],
            'post_id'   => $page['post_id'],
            'post_type' => $page['post_type'],
            'message'   => $message,
            'heading_index' => $heading_index,
        ];
        $this->json_output['stats'][ $log_as ]++;

        if ( $log_as === self::LOG_AS_WARNING ) {
            $this->output( self::OUTPUT_AS_WARNING, sprintf( '%s: warning: %s', $page['url'], $message ) );
        } else {
            $this->output( self::OUTPUT_AS_ERROR, sprintf( '%s: has errors: %s', $page['url'], $message ) );
        }
    }

    /**
     * Print the summary and exit with 1 if --fail-on says so
     */
    private function finish(): void {
        $this->json_output['summary'] = $this->summary;
        $stats = $this->json_output['stats'];

        if ( $this->flags['format'] === self::OUTPUT_FORMAT_STDOUT ) {
            $this->output( self::OUTPUT_AS_LOG, sprintf(
                'Checked %d pages (%d skipped, %d with issues).',
                $this->summary['pages_checked'],
                $this->summary['pages_skipped'],
                $this->summary['pages_with_issues']
            ) );

            $labels = HeadingHierarchyValidator::RULE_LABELS + [ self::HTTP_ERROR_RULE => 'Page could not be loaded' ];
            foreach ( $this->summary['rules'] as $rule => $count ) {
                $this->output( self::OUTPUT_AS_LOG, sprintf( '  %s: %d', $labels[ $rule ] ?? $rule, $count ) );
            }

            $this->output( self::OUTPUT_AS_LOG, sprintf( 'Good: %d  Warnings: %d  Bad: %d', $stats['good'], $stats['warning'], $stats['bad'] ) );
        }

        $fail_on = $this->flags['fail-on'];
        if (
            ( $fail_on === self::FAIL_ON_BAD && $stats['bad'] > 0 )
            || ( $fail_on === self::FAIL_ON_WARNING && ( $stats['bad'] + $stats['warning'] ) > 0 )
        ) {
            // The JSON output is still printed by __destruct on shutdown
            WP_CLI::halt( 1 );
        }
    }

    /**
     * Flags arrive as a csv string from the CLI, but may be an array from the local config
     *
     * @return string[]
     */
    private function csv_to_array( mixed $value ): array {
        if ( ! is_array( $value ) ) {
            $value = explode( ',', (string) $value );
        }

        return array_values( array_filter( array_map( 'trim', $value ), fn( $item ) => $item !== '' ) );
    }
}
