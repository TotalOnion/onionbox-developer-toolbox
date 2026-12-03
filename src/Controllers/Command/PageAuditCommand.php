<?php

namespace OnionWordpressDeveloperToolbox\Controllers\Command;

use WP_CLI;
use WP_Post;
use OnionWordpressDeveloperToolbox\Exceptions\CliException;
use OnionWordpressDeveloperToolbox\Exceptions\WpDatabaseException;
use OnionWordpressDeveloperToolbox\Models\PageFindingModel;
use OnionWordpressDeveloperToolbox\Services\DatabaseService;
use OnionWordpressDeveloperToolbox\Services\PageFetchService;
use OnionWordpressDeveloperToolbox\Services\RedirectionService;
use OnionWordpressDeveloperToolbox\Services\UrlService;
use OnionWordpressDeveloperToolbox\Services\WpmlService;
use OnionWordpressDeveloperToolbox\Validators\Page\PageValidator;
use OnionWordpressDeveloperToolbox\Validators\Page\PageValidatorFactory;

class PageAuditCommand extends AbstractCommandController
{
    const COMMAND_NAME = 'page-audit';

    private const FAIL_ON_NONE    = 'none';
    private const FAIL_ON_BAD     = 'bad';
    private const FAIL_ON_WARNING = 'warning';

    protected array $flags = [
        'ignore-local-config'        => false,
        'progress'                   => false,
        'target-post-types'          => null,
        'target-path'                => null,
        'target-ids'                 => null,
        'exclude-suppressed-markets' => false,
        'checks'                     => null,
        'skip-checks'                => null,
        'fail-on'                    => self::FAIL_ON_NONE,
        'format'                     => AbstractCommandController::OUTPUT_FORMAT_DEFAULT,
        'verbose'                    => false,
        'vverbose'                   => false,
    ];

    // Counts per category for the summary and the pipeline, added to as findings arrive
    private array $summary = [
        'pages_checked'     => 0,
        'pages_ok'          => 0,
        'pages_skipped'     => 0,
        'pages_with_issues' => 0,
    ];

    /** @var PageValidator[] */
    private array $validators = [];
    private bool $needs_markets = false;

    private ?DatabaseService $database_service;
    private ?PageFetchService $fetch_service = null;
    private ?WpmlService $wpml_service = null;

    /**
     * @inheritDoc
     */
    public function __construct( $pluginName, $version ) {
        $this->database_service = new DatabaseService;
        parent::__construct( $pluginName, $version );
        $this->json_output['issues'] = [];
    }

    /**
     * Audits pages for common on-page SEO issues. Each page is fetched once and every selected check runs
     * against it. With no target flags, every published post of every public post type is checked,
     * except noindex posts and posts in WPML hidden languages.
     *
     * Checks: headings, canonical, hreflang, market-selector, meta, opengraph, twitter, robots, htmllang,
     * duplicates, timing and images. All except images run by default. Images requests every image on the page,
     * so ask for it with --checks=images or --checks=all.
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
     * : Test a specific path or full URL, e.g. /about-us/ or https://www.example.com/about-us/
     *
     * [--target-ids=<ids>...]
     * : Test a specific post ID. Pass in a csv for multiple.
     *
     * [--exclude-suppressed-markets]
     * : By default markets hidden with SEOPress Helper are scanned. Excluding them will skip them in the audit.
     *
     * [--checks=<checks>]
     * : Csv of checks to run, or "all". Defaults to every check except images.
     *
     * [--skip-checks=<checks>]
     * : Csv of checks to leave out.
     *
     * [--fail-on=<none|bad|warning>]
     * : Exit with code 1 if any finding at this severity (or worse) is found, so a pipeline can fail. Defaults to none
     *
     * [--max-h1-length=<characters>]
     * : An h1 longer than this is a warning. Defaults to 70
     *
     * [--title-length-min=<characters>]
     * : A <title> shorter than this is a warning. Defaults to 30
     *
     * [--title-length-max=<characters>]
     * : A <title> longer than this is a warning. Defaults to 60
     *
     * [--description-length-min=<characters>]
     * : A meta description shorter than this is a warning. Defaults to 70
     *
     * [--description-length-max=<characters>]
     * : A meta description longer than this is a warning. Defaults to 160
     *
     * [--hreflang-ignore-languages=<codes>]
     * : Csv of WPML language codes that are deliberately left out of the hreflang tags.
     *
     * [--market-selector=<xpath>]
     * : XPath selecting the market selector's links. Pass "none" if the site has no market selector.
     *
     * [--timing-warn=<seconds>]
     * : The HTML taking longer than this to fetch is a warning. Defaults to 1
     *
     * [--timing-bad=<seconds>]
     * : The HTML taking longer than this to fetch is bad. Defaults to 3
     *
     * [--format=<stdout|json>]
     * : Whether the output should be to console or as a json file. Json format is always verbose.
     *
     * [--verbose]
     * : Show passes as well as failures, and extra info in general.
     *
     * [--vverbose]
     * : Print each URL as it is requested
     */
    public function __invoke( array $args, array $flags ):void
    {
        // Large sites have thousands of pages; don't let PHP stop the crawl part way
        @set_time_limit( 0 );

        parent::__invoke( $args, $flags );

        if ( ! $this->validate_flags() ) {
            $this->fail( sprintf(
                'Invalid flag settings: --format must be %s and --fail-on must be %s.',
                implode( ' or ', self::VALID_OUTPUT_FORMATS ),
                implode( ', ', [ self::FAIL_ON_NONE, self::FAIL_ON_BAD, self::FAIL_ON_WARNING ] )
            ) );
        }

        try {
            $factory = new PageValidatorFactory();
            $checks = $factory->resolve( $this->flags['checks'], $this->flags['skip-checks'] );
            $this->validators = $factory->instances( $checks );
        } catch ( CliException $e ) {
            $this->fail( $e->getMessage() );
        }

        foreach ( $this->validators as $validator ) {
            $validator->set_flags( $this->flags );
        }
        $this->needs_markets = (bool) array_intersect( $checks, [ PageValidatorFactory::CHECK_HREFLANG, PageValidatorFactory::CHECK_MARKET_SELECTOR ] );

        $urls = UrlService::for_site( $this->http_service );
        $this->wpml_service = new WpmlService( $this->http_service, $urls );
        $this->fetch_service = new PageFetchService( $this->http_service, $urls, $this->wpml_service, new RedirectionService );

        try {
            $targets = $this->get_targets();
        } catch ( WpDatabaseException $e ) {
            $this->fail( sprintf( 'Failed to load targets. Error %s', $e->getMessage() ) );
        }

        if ( ! $targets ) {
            $this->output( self::OUTPUT_AS_WARNING, 'No matching targets found' );
            return;
        }

        $total_targets = count( $targets );
        $this->output( self::OUTPUT_AS_LOG, sprintf( 'Checking %d targets with: %s', $total_targets, implode( ', ', $checks ) ) );

        foreach ( array_values( $targets ) as $position => $post ) {
            $this->test_post( $post );

            if ( $this->flags['progress'] ) {
                $this->output( self::OUTPUT_AS_LOG, sprintf( '%0.01f%%', ( 100 / $total_targets ) * ( $position + 1 ) ) );
            }
        }

        $this->finish();
    }

    /**
     * Stop with exit code 1. output() cannot be used: it prints nothing for an unknown --format, and in json
     * format it dies with exit code 0, which would let a pipeline pass.
     */
    private function fail( string $message ): void {
        if ( ( $this->flags['format'] ?? '' ) === self::OUTPUT_FORMAT_JSON ) {
            $this->json_output['log'][] = 'Error: ' . $message;
        }

        WP_CLI::error( $message );
    }

    protected function validate_flags():bool {
        if ( ! parent::validate_flags() ) {
            return false;
        }

        return in_array( $this->flags['fail-on'], [ self::FAIL_ON_NONE, self::FAIL_ON_BAD, self::FAIL_ON_WARNING ], true );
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

            // url_to_postid() cannot resolve a home page, such as "/" or "/en/"
            $homepage = $this->wpml_service->homepage_for_path( $path );
            if ( $homepage ) {
                return [ $homepage ];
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

        $hidden = $this->wpml_service->hidden_languages();

        return $hidden && in_array( $this->wpml_service->language_of( $post ), $hidden, true );
    }

    private function test_post( WP_Post $post ): void {
        $url = $this->http_service->get_post_permalink( $post );

        if ( $post->post_status !== 'publish' ) {
            $this->summary['pages_skipped']++;
            $this->output( self::OUTPUT_AS_LOG, sprintf( '%s: Skipped, status is "%s".', $url, $post->post_status ) );
            return;
        }

        $this->summary['pages_checked']++;
        if ( $this->flags['vverbose'] ) {
            $this->output( self::OUTPUT_AS_LOG, sprintf( 'GET %s', $url ) );
        } elseif ( $this->flags['verbose'] ) {
            $this->output( self::OUTPUT_AS_LOG, sprintf( '%s: Info: Checking', $url ) );
        }

        $fetched = $this->fetch_service->fetch( $post, $url, $this->needs_markets );
        $findings = $fetched['findings'];

        if ( $fetched['snapshot'] ) {
            foreach ( $this->validators as $validator ) {
                $findings = array_merge( $findings, $validator->validate( $fetched['snapshot'] ) );
            }
        }

        foreach ( $findings as $finding ) {
            $this->log_finding( $url, $finding );
        }

        if ( $findings ) {
            $this->summary['pages_with_issues']++;
            return;
        }

        $this->summary['pages_ok']++;
        $this->json_output['stats']['good']++;
        if ( $this->flags['verbose'] ) {
            $this->output( self::OUTPUT_AS_LOG, sprintf( '%s: passed.', $url ) );
        }
    }

    /**
     * Count a finding, print it and add it to the JSON output, in the same shape as the sitemap command
     */
    private function log_finding( string $page_url, PageFindingModel $finding ): void {
        $url = $finding->url ?? $page_url;

        $this->summary[ $finding->category ] = ( $this->summary[ $finding->category ] ?? 0 ) + 1;
        $this->json_output['issues'][] = [
            'severity' => $finding->severity,
            'category' => $finding->category,
            'url'      => $url,
            'message'  => $finding->message,
        ];
        $this->json_output['stats'][ $finding->severity ]++;

        if ( $finding->severity === PageFindingModel::SEVERITY_WARNING ) {
            $this->output( self::OUTPUT_AS_WARNING, sprintf( '%s: warning: %s', $url, $finding->message ) );
        } else {
            $this->output( self::OUTPUT_AS_ERROR, sprintf( '%s: has errors: %s', $url, $finding->message ) );
        }
    }

    /**
     * Run the checks that need every page first, print the summary and exit with 1 if --fail-on says so
     */
    private function finish(): void {
        foreach ( $this->validators as $validator ) {
            foreach ( $validator->finish() as $finding ) {
                $this->log_finding( $finding->url ?? '', $finding );
            }
        }

        $this->json_output['summary'] = $this->summary;
        $stats = $this->json_output['stats'];

        if ( $this->flags['format'] === self::OUTPUT_FORMAT_STDOUT ) {
            $this->output( self::OUTPUT_AS_LOG, '' );
            $this->output( self::OUTPUT_AS_LOG, sprintf(
                'Checked %d pages (%d skipped, %d with issues).',
                $this->summary['pages_checked'],
                $this->summary['pages_skipped'],
                $this->summary['pages_with_issues']
            ) );

            $categories = array_diff_key( $this->summary, array_flip( [ 'pages_checked', 'pages_ok', 'pages_skipped', 'pages_with_issues' ] ) );
            ksort( $categories );
            foreach ( $categories as $category => $count ) {
                $this->output( self::OUTPUT_AS_LOG, sprintf( '  %s: %d', $category, $count ) );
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
