<?php

namespace OnionWordpressDeveloperToolbox\Validators\LdJson;

use OnionWordpressDeveloperToolbox\Validators\FieldValidators\FieldValidatorFactory;

class LdJsonQuestionValidator extends AbstractLdJsonValidator {
    protected const SCHEMA_NAME = 'Question';
    protected const REQUIRED_FIELDS = [
        'name'           => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_STRING ] ],
        'answerCount'    => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_INT ] ],
        'acceptedAnswer' => [ [ 'field_type' => FieldValidatorFactory::FIELD_TYPE_SCHEMA, 'schema' => 'Answer' ] ],
    ];
}
