<?php

namespace OnionWordpressDeveloperToolbox\Validators\LdJson;

use OnionWordpressDeveloperToolbox\Validators\FieldValidators\FieldValidatorFactory;

class LdJsonFaqPageValidator extends AbstractLdJsonValidator {
    protected const SCHEMA_NAME = 'FAQPage';
    protected const REQUIRED_FIELDS = [
        'mainEntity' => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_ARRAY, 'array_element_type' => [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_SCHEMA, 'schema' => 'Question' ] ] ],
    ];
}
