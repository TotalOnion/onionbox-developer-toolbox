<?php

namespace OnionWordpressDeveloperToolbox\Services;

/**
 * URL helpers shared by the page validators. WordPress-free apart from for_site(), so it can be unit tested.
 */
class UrlService {

    /**
     * @param string[] $own_hosts Hosts that count as "this site" (live domain, a staging or local domain, Lando etc.)
     * @param string $base_url The URL requests are made against, so a local run never hits the live site
     */
    public function __construct(
        private array $own_hosts = [],
        private string $base_url = ''
    ) {}

    public static function for_site( HttpService $http_service ): self {
        $base_url = $http_service->get_base_url();
        $hosts = [
            strtolower( (string) parse_url( $base_url, PHP_URL_HOST ) ),
            strtolower( (string) parse_url( home_url(), PHP_URL_HOST ) ),
            strtolower( (string) parse_url( (string) get_option( 'siteurl' ), PHP_URL_HOST ) ),
        ];

        return new self( array_values( array_unique( array_filter( $hosts ) ) ), $base_url );
    }

    public function is_own_host( string $url ): bool {
        $host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );

        return $host !== '' && in_array( $host, $this->own_hosts, true );
    }

    /**
     * Map a URL on any of this site's hosts to the base URL we test against. Null for other domains.
     */
    public function to_local_url( string $url ): ?string {
        $parts = parse_url( $url );
        if ( ! $parts || empty( $parts['host'] ) || ! $this->is_own_host( $url ) ) {
            return null;
        }

        return rtrim( $this->base_url, '/' )
            . ( $parts['path'] ?? '/' )
            . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
    }

    /**
     * Key for comparing URLs across hosts: decoded path without a trailing slash, plus the query
     */
    public function comparable( string $url ): string {
        $parts = parse_url( $url );
        $path = rawurldecode( $parts['path'] ?? '/' );

        return ( $path === '/' ? '/' : rtrim( $path, '/' ) )
            . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
    }

    /**
     * Resolve a (possibly relative) link against the page it was found on
     */
    public function resolve( string $base_url, string $link ): ?string {
        $link = trim( $link );
        if ( $link === '' ) {
            return null;
        }

        if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $link ) ) {
            return preg_match( '#^https?://#i', $link ) ? $link : null;
        }

        $base = parse_url( $base_url );
        if ( ! $base || empty( $base['host'] ) ) {
            return null;
        }
        $scheme = $base['scheme'] ?? 'https';
        $origin = $scheme . '://' . $base['host'] . ( isset( $base['port'] ) ? ':' . $base['port'] : '' );

        if ( str_starts_with( $link, '//' ) ) {
            return $scheme . ':' . $link;
        }

        $base_path = $base['path'] ?? '/';

        if ( $link[0] === '?' ) {
            return $origin . $base_path . $link;
        }

        if ( $link[0] === '/' ) {
            $path_and_query = $link;
        } else {
            $directory = substr( $base_path, 0, strrpos( $base_path, '/' ) + 1 );
            $path_and_query = $directory . $link;
        }

        // Collapse "." and ".." segments in the path
        [ $path, $query ] = array_pad( explode( '?', $path_and_query, 2 ), 2, null );
        $segments = [];
        foreach ( explode( '/', $path ) as $segment ) {
            if ( $segment === '..' ) {
                if ( count( $segments ) > 1 ) {
                    array_pop( $segments );
                }
            } elseif ( $segment !== '.' ) {
                $segments[] = $segment;
            }
        }
        $path = implode( '/', $segments );
        if ( preg_match( '#/\.\.?$#', $path_and_query ) ) {
            $path .= '/';
        }

        return $origin . ( str_starts_with( $path, '/' ) ? $path : '/' . $path ) . ( $query !== null ? '?' . $query : '' );
    }

    /**
     * Split a srcset into its URLs. URLs can contain commas (e.g. image CDN transforms),
     * so split on whitespace first as the HTML spec does.
     *
     * @return string[]
     */
    public function parse_srcset( string $srcset ): array {
        $urls = [];
        $length = strlen( $srcset );
        $position = 0;

        while ( $position < $length ) {
            while ( $position < $length && ( ctype_space( $srcset[ $position ] ) || $srcset[ $position ] === ',' ) ) {
                $position++;
            }
            if ( $position >= $length ) {
                break;
            }

            $start = $position;
            while ( $position < $length && ! ctype_space( $srcset[ $position ] ) ) {
                $position++;
            }
            $url = substr( $srcset, $start, $position - $start );

            // A URL ending in a comma has no descriptor
            if ( str_ends_with( $url, ',' ) ) {
                $urls[] = rtrim( $url, ',' );
                continue;
            }
            $urls[] = $url;

            // Skip the descriptor (e.g. "800w", "2x") up to the next comma
            while ( $position < $length && $srcset[ $position ] !== ',' ) {
                $position++;
            }
        }

        return array_values( array_filter( $urls ) );
    }
}
