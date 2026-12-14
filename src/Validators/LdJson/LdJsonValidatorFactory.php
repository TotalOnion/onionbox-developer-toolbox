<?php

namespace OnionWordpressDeveloperToolbox\Validators\LdJson;

use EasyRdf\Graph;
use EasyRdf\RdfNamespace;
use OnionWordpressDeveloperToolbox\Exceptions\LdJsonException;

class LdJsonValidatorFactory {

    private const BASE_VALIDATOR_CLASSNAME = 'OnionWordpressDeveloperToolbox\Validators\LdJson\LdJson%sValidator';
    public const SET_AS_SUB_SCHEMA = true;

    public const VALIDATOR_TYPE_AGGREGATE_RATING = 'AggregateRating';
    public const VALIDATOR_TYPE_ANSWER           = 'Answer';
    public const VALIDATOR_TYPE_ARTICLE          = 'Article';
    public const VALIDATOR_TYPE_BRAND            = 'Brand';
    public const VALIDATOR_TYPE_CONTACT_POINT    = 'ContactPoint';
    public const VALIDATOR_TYPE_FAQ_PAGE         = 'FAQPage';
    public const VALIDATOR_TYPE_IMAGE_OBJECT     = 'ImageObject';
    public const VALIDATOR_TYPE_OFFER            = 'Offer';
    public const VALIDATOR_TYPE_ORGANIZATION     = 'Organization';
    public const VALIDATOR_TYPE_PERSON           = 'Person';
    public const VALIDATOR_TYPE_PRODUCT          = 'Product';
    public const VALIDATOR_TYPE_QUESTION         = 'Question';
    public const VALIDATOR_TYPE_RECIPE           = 'Recipe';
    public const VALIDATOR_TYPE_VIDEO_OBJECT     = 'VideoObject';
    public const VALIDATOR_TYPE_WEB_PAGE         = 'WebPage';
    public const VALIDATOR_TYPE_WEB_SITE         = 'WebSite';
    public const AVAILABLE_VALIDATORS            = [
        self::VALIDATOR_TYPE_ARTICLE,
        self::VALIDATOR_TYPE_ANSWER,
        self::VALIDATOR_TYPE_AGGREGATE_RATING,
        self::VALIDATOR_TYPE_BRAND,
        self::VALIDATOR_TYPE_CONTACT_POINT,
        self::VALIDATOR_TYPE_FAQ_PAGE,
        self::VALIDATOR_TYPE_IMAGE_OBJECT,
        self::VALIDATOR_TYPE_OFFER,
        self::VALIDATOR_TYPE_ORGANIZATION,
        self::VALIDATOR_TYPE_PERSON,
        self::VALIDATOR_TYPE_PRODUCT,
        self::VALIDATOR_TYPE_QUESTION,
        self::VALIDATOR_TYPE_RECIPE,
        self::VALIDATOR_TYPE_VIDEO_OBJECT,
        self::VALIDATOR_TYPE_WEB_PAGE,
        self::VALIDATOR_TYPE_WEB_SITE,
    ];

    private ?Graph $graph;

    public function __construct()
    {
        RdfNamespace::set('schema', 'https://schema.org/');
        RdfNamespace::set('rdfs', 'http://www.w3.org/2000/01/rdf-schema#');

        $this->graph = new Graph();
        $this->graph->parseFile(__DIR__ . '/schemaorg-current-https.ttl', 'turtle');
    }

    public function instance( array $ld_json, bool $is_sub_schema = false ):AbstractLdJsonValidator {
        if ( ! array_key_exists( '@type', $ld_json ) ) {
            throw new LdJsonException( 'No @type found in the ld+json' );
        }

        if ( ! in_array( $ld_json['@type'], self::AVAILABLE_VALIDATORS ) ) {
            throw new LdJsonException( sprintf( 'No validator found for @type %s', $ld_json['@type'] ) );
        }

        $classname = sprintf( self::BASE_VALIDATOR_CLASSNAME, $ld_json['@type'] );
        return new $classname( $this->graph, $ld_json, $is_sub_schema );
    }
}
