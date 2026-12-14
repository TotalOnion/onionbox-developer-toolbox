<?php

namespace OnionWordpressDeveloperToolbox\Validators\LdJson;

use OnionWordpressDeveloperToolbox\Validators\FieldValidators\FieldValidatorFactory;

class LdJsonVideoObjectValidator extends AbstractLdJsonValidator {
    protected const SCHEMA_NAME = 'VideoObject';
    protected const REQUIRED_FIELDS = [
        'name'         => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_STRING ] ],
        'description'  => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_STRING ] ],
        'thumbnailUrl' => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_URL ] ],
        'embedUrl'     => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_URL ] ],
    ];

    protected const OPTIONAL_FIELDS = [
        'uploadDate'   => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_DATE ] ],
    ];
}
