<?php

namespace OnionWordpressDeveloperToolbox\Validators\FieldValidators;

use OnionWordpressDeveloperToolbox\Exceptions\FieldValidatorException;

class FieldValidatorDate extends FieldValidatorAbstract {

    public function validate( mixed $value, array $flags = [] ):bool {
        if ( gettype( $value ) !== 'string' ) {
            throw new FieldValidatorException(
                sprintf( 'Field %s is expected to be an date string, but is %s', $this->key, gettype( $value ) )
            );
        }

        $date = \DateTimeImmutable::createFromFormat(DATE_ATOM, $value);
        if ( $date === false || $date->format(DATE_ATOM) !== $value ) {
            throw new FieldValidatorException(
                sprintf( 'Field %s is expected to be an date but fails to parse as one. Received "%s".', $this->key, gettype( $value ) )
            );
        }

        return $this->has_passed_validation = true;
    }
}
