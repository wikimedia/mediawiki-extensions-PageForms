<?php

/**
 * @covers \PFFormPrinter
 * @covers \PFDateInput
 * @group Database
 */
class PFTimezoneTest extends MediaWikiIntegrationTestCase {

	private const HST_NOW = '2026-12-12 15:58:41';

	private function fixedHonoluluTime(): DateTimeImmutable {
		return new DateTimeImmutable( self::HST_NOW, new DateTimeZone( 'Pacific/Honolulu' ) );
	}

	private function invokeFormatTime( DateTimeImmutable $time, bool $includeTime, bool $includeTimezone ): string {
		$method = new ReflectionMethod( PFFormPrinter::class, 'formatTime' );
		return $method->invoke( null, $time, $includeTime, $includeTimezone );
	}

	protected function setUp(): void {
		parent::setUp();
		$this->setMwGlobals( [
			'wgLocaltimezone' => 'Pacific/Honolulu',
			'wgAmericanDates' => false,
			'wgPageForms24HourTime' => true,
		] );
	}

	public function testCurrentTimeIsFormattedEntirelyInWikiTimezone(): void {
		$this->assertSame(
			'2026-12-12 15:58:41 HST',
			$this->invokeFormatTime( $this->fixedHonoluluTime(), true, true )
		);
	}

	public function testCurrentTimeSupportsTwelveHourAmericanFormat(): void {
		$this->setMwGlobals( [
			'wgAmericanDates' => true,
			'wgPageForms24HourTime' => false,
		] );
		$monthName = PFFormUtils::getMonthNames()[11];

		$this->assertSame(
			"$monthName 12, 2026 03:58:41 PM HST",
			$this->invokeFormatTime( $this->fixedHonoluluTime(), true, true )
		);
	}

	public function testDateOnlyOmitsTimeAndTimezone(): void {
		$this->assertSame(
			'2026-12-12',
			$this->invokeFormatTime( $this->fixedHonoluluTime(), false, true )
		);
	}

	public function testPublicMethodDoesNotChangeProcessTimezone(): void {
		$serverTimezone = date_default_timezone_get();
		$actual = ( new PFFormPrinter() )->getStringForCurrentTime( true, true );

		$this->assertSame( $serverTimezone, date_default_timezone_get() );
		$this->assertStringEndsWith( ' HST', $actual );

		// formatTime() does not zero-pad the month or day, so strip the
		// " HST" suffix rather than taking a fixed 19 characters, which
		// would leave a trailing "H" that DateTime parses as a timezone.
		$parsed = DateTimeImmutable::createFromFormat(
			'Y-n-j H:i:s', substr( $actual, 0, -4 ), new DateTimeZone( 'Pacific/Honolulu' )
		);
		$this->assertLessThanOrEqual( 2, abs( $parsed->getTimestamp() - time() ) );
	}

	public function testParseDateNowUsesWikiTimezone(): void {
		$now = new DateTimeImmutable( 'now', PFUtils::getWikiTimezone() );
		$expected = [ $now->format( 'Y' ), $now->format( 'm' ), $now->format( 'j' ) ];

		$this->assertSame( $expected, PFDateInput::parseDate( 'now' ) );

		$withTime = PFDateInput::parseDate( 'now', true );
		$this->assertSame( $expected, array_slice( $withTime, 0, 3 ) );
		$parsed = DateTimeImmutable::createFromFormat(
			'Y-m-d H:i:s', implode( '-', $expected ) . ' ' . $withTime[3],
			new DateTimeZone( 'Pacific/Honolulu' )
		);
		$this->assertLessThanOrEqual( 2, abs( $parsed->getTimestamp() - time() ) );
	}

	public function testParseDateNowDoesNotChangeProcessTimezone(): void {
		$serverTimezone = date_default_timezone_get();
		PFDateInput::parseDate( 'now' );

		$this->assertSame( $serverTimezone, date_default_timezone_get() );
	}
}
