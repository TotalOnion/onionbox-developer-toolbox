<?php

namespace OnionWordpressDeveloperToolbox\Validators\LdJson;

use OnionWordpressDeveloperToolbox\Validators\FieldValidators\FieldValidatorFactory;

class LdJsonAnswerValidator extends AbstractLdJsonValidator {
    protected const SCHEMA_NAME = 'Answer';
    protected const REQUIRED_FIELDS = [
        'text' => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_STRING ] ],
    ];
}
