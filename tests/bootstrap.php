<?php

// Tests only need the plugin's own classes, so no WordPress is loaded. Anything that calls WordPress functions is out of scope here.
spl_autoload_register( function ( string $class ) {
    $prefix = 'OnionWordpressDeveloperToolbox\\';
    if ( ! str_starts_with( $class, $prefix ) ) {
        return;
    }

    $file = dirname( __DIR__ ) . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
    if ( is_file( $file ) ) {
        require_once $file;
    }
} );

require_once __DIR__ . '/Unit/Validators/Page/PageValidatorTestCase.php';
