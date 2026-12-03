<?php

namespace OnionWordpressDeveloperToolbox\Tests\Unit\Validators\Page;

use OnionWordpressDeveloperToolbox\Validators\Page\PageTimingValidator;

class PageTimingValidatorTest extends PageValidatorTestCase
{
    private function categories_for( float $seconds, array $flags = [] ): array {
        return $this->categories( new PageTimingValidator(), $this->head( '' ), [ 'fetch_time' => $seconds ], $flags );
    }

    public function test_accepts_a_fast_page(): void {
        $this->assertSame( [], $this->categories_for( 0.4 ) );
    }

    public function test_does_not_flag_a_page_that_takes_exactly_the_threshold(): void {
        $this->assertSame( [], $this->categories_for( 1.0 ) );
        $this->assertSame( [ 'timing_slow' ], $this->categories_for( 3.0 ) );
    }

    public function test_warns_over_one_second_and_fails_over_three(): void {
        $this->assertSame( [ 'timing_slow' ], $this->categories_for( 1.5 ) );
        $this->assertSame( [ 'timing_very_slow' ], $this->categories_for( 3.5 ) );
    }

    public function test_reports_only_the_worse_of_the_two_levels(): void {
        $this->assertCount( 1, $this->categories_for( 10.0 ) );
    }

    public function test_thresholds_are_configurable(): void {
        $this->assertSame( [], $this->categories_for( 1.5, [ 'timing-warn' => 2 ] ) );
        $this->assertSame( [ 'timing_very_slow' ], $this->categories_for( 2.5, [ 'timing-bad' => 2 ] ) );
    }

    public function test_message_gives_the_measured_time(): void {
        $findings = $this->findings( new PageTimingValidator(), $this->head( '' ), [ 'fetch_time' => 1.234 ] );

        $this->assertStringContainsString( '1.23s', $findings[0]->message );
    }
}
