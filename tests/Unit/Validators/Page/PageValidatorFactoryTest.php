<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Exceptions\CliException;
use OnionWordpressDeveloperToolbox\Validators\Page\PageValidator;
use OnionWordpressDeveloperToolbox\Validators\Page\PageValidatorFactory;
use PHPUnit\Framework\TestCase;

class PageValidatorFactoryTest extends TestCase
{
    private PageValidatorFactory $factory;

    protected function setUp(): void {
        $this->factory = new PageValidatorFactory();
    }

    public function test_every_available_check_builds_a_validator(): void {
        // Catches a check that was added to the list but not wired to a class
        foreach ( PageValidatorFactory::AVAILABLE_CHECKS as $check ) {
            $this->assertInstanceOf( PageValidator::class, $this->factory->instance( $check ), $check );
        }
    }

    public function test_runs_every_check_except_images_by_default(): void {
        $expected = array_values( array_diff( PageValidatorFactory::AVAILABLE_CHECKS, [ 'images' ] ) );

        $this->assertSame( $expected, $this->factory->resolve( null ) );
        $this->assertSame( $expected, $this->factory->resolve( '' ) );
    }

    public function test_all_includes_images(): void {
        $this->assertSame( PageValidatorFactory::AVAILABLE_CHECKS, $this->factory->resolve( 'all' ) );
    }

    public function test_runs_only_the_checks_asked_for_without_adding_the_defaults(): void {
        $this->assertSame( [ 'images' ], $this->factory->resolve( 'images' ) );
    }

    public function test_skip_removes_checks_from_the_defaults_and_from_all(): void {
        $this->assertNotContains( 'duplicates', $this->factory->resolve( null, 'duplicates' ) );
        $this->assertNotContains( 'images', $this->factory->resolve( 'all', 'images,timing' ) );
        $this->assertNotContains( 'timing', $this->factory->resolve( 'all', 'images,timing' ) );
    }

    public function test_accepts_a_csv_with_spaces_and_capitals_or_an_array_from_the_config(): void {
        $this->assertSame( [ 'headings', 'meta' ], $this->factory->resolve( ' Headings , META ' ) );
        $this->assertSame( [ 'headings' ], $this->factory->resolve( [ 'headings', 'meta' ], [ 'meta' ] ) );
    }

    public function test_lists_a_check_once_however_often_it_is_named(): void {
        $this->assertSame( [ 'meta' ], $this->factory->resolve( 'meta,meta' ) );
    }

    public function test_rejects_an_unknown_check_and_lists_the_valid_ones(): void {
        $this->expectException( CliException::class );
        $this->expectExceptionMessage( 'Unknown check "bogus". Available checks: headings' );

        $this->factory->resolve( 'headings,bogus' );
    }

    public function test_rejects_an_unknown_check_in_skip_checks_too(): void {
        // A typo there would otherwise silently skip nothing
        $this->expectException( CliException::class );

        $this->factory->resolve( null, 'duplicate' );
    }

    public function test_refuses_to_build_a_validator_for_an_unknown_check(): void {
        $this->expectException( CliException::class );

        $this->factory->instance( 'bogus' );
    }
}
