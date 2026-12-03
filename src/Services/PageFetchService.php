<?php

namespace OnionWordpressDeveloperToolbox\Services;

use WP_Post;
use OnionWordpressDeveloperToolbox\Models\PageFindingModel;
use OnionWordpressDeveloperToolbox\Models\PageSnapshotModel;

/**
 * Fetches a post's permalink once and builds the snapshot every validator shares
 */
class PageFetchService {
    private const REQUEST_TIMEOUT = 30;
    private const MAX_REDIRECTS   = 5;

    private float $last_request_time = 0.0;

    public function __construct(
        private HttpService $http_service,
        private UrlService $urls,
        private WpmlService $wpml_service,
        private RedirectionService $redirection_service
    ) {}

    /**
     * @param bool $with_markets Whether the validators in use need every market's URL for the post
     * @return array{snapshot: ?PageSnapshotModel, findings: PageFindingModel[]} No snapshot when the page did not give a usable 200
     */
    public function fetch( WP_Post $post, string $url, bool $with_markets ): array {
        $response = $this->request( $url );

        $hops = [];
        $current = $url;
        while (
            ! is_wp_error( $response )
            && $this->is_redirect( $response )
            && count( $hops ) < self::MAX_REDIRECTS
        ) {
            $location = $this->location_of( $response, $current );
            $hops[] = [ 'code' => (int) wp_remote_retrieve_response_code( $response ), 'location' => $location ];

            $next = $location ? $this->urls->to_local_url( $location ) : null;
            if ( ! $next ) {
                break;
            }
            $current = $next;
            $response = $this->request( $current );
        }

        if ( $hops ) {
            return [ 'snapshot' => null, 'findings' => $this->redirect_findings( $url, $hops, $response ) ];
        }

        if ( is_wp_error( $response ) ) {
            return $this->failure( 'error', sprintf( 'Failed to load the page. Error "%s".', $response->get_error_message() ) );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code !== 200 ) {
            return $this->failure( 'status', sprintf( 'Gave a %d response, expected 200.', $code ) );
        }

        $content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );
        if ( ! preg_match( '#^(text/html|application/xhtml\+xml)\b#i', $content_type ) ) {
            return $this->failure( 'content_type', sprintf( 'Has content type "%s", expected text/html.', $content_type ?: 'unknown' ) );
        }

        $details = $this->wpml_service->describe( $post, $with_markets );

        $snapshot = new PageSnapshotModel(
            $url,
            (string) wp_remote_retrieve_body( $response ),
            $this->headers_of( $response ),
            $this->urls,
            $details['language'],
            $details['language_tags'],
            $details['locale'],
            $details['markets'],
            $this->noindex_expected( $post ),
            $this->last_request_time
        );

        return [ 'snapshot' => $snapshot, 'findings' => [] ];
    }

    /**
     * A permalink that redirects is bad unless a Redirection rule explains it, in which case the
     * sitemap and internal links should be pointed at the target
     */
    private function redirect_findings( string $url, array $hops, array|\WP_Error $final ): array {
        $first = $hops[0];
        $location_text = $first['location'] ?: 'an unknown location';
        $findings = [];

        $rule = $this->redirection_service->is_available() ? $this->redirection_service->find_matching_rule( $url ) : null;
        if ( $rule ) {
            $findings[] = new PageFindingModel(
                'http_redirect',
                PageFindingModel::SEVERITY_WARNING,
                sprintf( 'Redirects (%d) to %s via Redirection rule #%d (%s -> %s).', $first['code'], $location_text, $rule['id'], $rule['source'], $rule['target'] ?: '?' )
            );
        } else {
            $findings[] = new PageFindingModel(
                'http_redirect',
                PageFindingModel::SEVERITY_BAD,
                sprintf( 'Redirects (%d) to %s, and no Redirection rule matches it.', $first['code'], $location_text )
            );
        }

        if ( count( $hops ) > 1 ) {
            $findings[] = new PageFindingModel(
                'http_redirect_chain',
                PageFindingModel::SEVERITY_WARNING,
                sprintf( 'Redirect chain of %d hops, ending at %s.', count( $hops ), end( $hops )['location'] ?: 'an unknown location' )
            );
        }

        return $findings;
    }

    private function failure( string $key, string $message ): array {
        return [
            'snapshot' => null,
            'findings' => [ new PageFindingModel( 'http_' . $key, PageFindingModel::SEVERITY_BAD, $message ) ],
        ];
    }

    private function request( string $url ): array|\WP_Error {
        $started = microtime( true );
        $response = $this->http_service->get(
            $url,
            [ 'timeout' => self::REQUEST_TIMEOUT, 'redirection' => 0 ]
        );
        $this->last_request_time = microtime( true ) - $started;

        return $response;
    }

    private function is_redirect( array $response ): bool {
        $code = (int) wp_remote_retrieve_response_code( $response );

        return $code >= 300 && $code < 400;
    }

    private function location_of( array $response, string $request_url ): string {
        $location = wp_remote_retrieve_header( $response, 'location' );
        if ( is_array( $location ) ) {
            $location = end( $location );
        }
        if ( ! $location ) {
            return '';
        }

        $absolute = $this->urls->resolve( $request_url, (string) $location ) ?: (string) $location;

        return $this->urls->to_local_url( $absolute ) ?: $absolute;
    }

    private function headers_of( array $response ): array {
        $headers = wp_remote_retrieve_headers( $response );
        $headers = is_array( $headers ) ? $headers : $headers->getAll();

        return array_change_key_case( $headers, CASE_LOWER );
    }

    /**
     * SEOPress noindex on the post, or WordPress asking search engines to stay away from the whole site
     */
    private function noindex_expected( WP_Post $post ): bool {
        return get_post_meta( $post->ID, '_seopress_robots_index', true ) === 'yes'
            || (string) get_option( 'blog_public', '1' ) === '0';
    }
}
