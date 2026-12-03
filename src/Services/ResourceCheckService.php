<?php

namespace OnionWordpressDeveloperToolbox\Services;

/**
 * Checks what status a URL gives, once per run. Pages share most of their images, so results are cached.
 */
class ResourceCheckService {
    private const REQUEST_TIMEOUT = 30;
    private const MAX_REDIRECTS   = 5;

    private array $results = [];

    public function __construct(
        private HttpService $http_service,
        private UrlService $urls
    ) {}

    /**
     * @return array{status:string, code:int, location:string, message:string} status is 'ok', 'redirected' or 'broken'
     */
    public function check( string $url ): array {
        if ( isset( $this->results[ $url ] ) ) {
            return $this->results[ $url ];
        }

        // Only the status matters, so don't download whole images
        $response = $this->request( $url, 0 );
        $result = [ 'status' => 'ok', 'code' => 0, 'location' => '', 'message' => '' ];

        if ( is_wp_error( $response ) ) {
            $result['status'] = 'broken';
            $result['message'] = sprintf( 'failed to load: "%s"', $response->get_error_message() );
            return $this->results[ $url ] = $result;
        }

        $result['code'] = (int) wp_remote_retrieve_response_code( $response );

        if ( $result['code'] === 200 ) {
            return $this->results[ $url ] = $result;
        }

        if ( $result['code'] >= 300 && $result['code'] < 400 ) {
            $location = (string) wp_remote_retrieve_header( $response, 'location' );
            $result['location'] = $this->urls->resolve( $url, $location ) ?: $location;

            $final = $this->request( $url, self::MAX_REDIRECTS );
            $final_code = is_wp_error( $final ) ? 0 : (int) wp_remote_retrieve_response_code( $final );

            if ( $final_code === 200 ) {
                $result['status'] = 'redirected';
            } else {
                $result['status'] = 'broken';
                $result['message'] = sprintf(
                    'redirects (%d) to %s, which ends in %s',
                    $result['code'],
                    $result['location'] ?: '?',
                    $final_code ? 'a ' . $final_code : 'an error or a redirect loop'
                );
            }
            return $this->results[ $url ] = $result;
        }

        $result['status'] = 'broken';
        $result['message'] = sprintf( 'gave a %d', $result['code'] );
        return $this->results[ $url ] = $result;
    }

    private function request( string $url, int $redirects ): array|\WP_Error {
        return $this->http_service->get(
            $url,
            [ 'timeout' => self::REQUEST_TIMEOUT, 'redirection' => $redirects, 'limit_response_size' => 1024 ]
        );
    }
}
