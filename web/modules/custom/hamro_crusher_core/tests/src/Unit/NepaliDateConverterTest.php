<?php

declare(strict_types=1);

namespace Drupal\Tests\hamro_crusher_core\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for NepaliDateConverter (no Drupal kernel required).
 *
 * @coversDefaultClass \Drupal\hamro_crusher_core\Service\NepaliDateConverter
 * @group hamro_crusher_core
 */
final class NepaliDateConverterTest extends TestCase {

  private NepaliDateConverter $converter;

  protected function setUp(): void {
    parent::setUp();
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(1_704_067_200);
    $this->converter = new NepaliDateConverter($time);
  }

  /**
   * @covers ::formatNpr
   */
  public function testFormatNprIndianGrouping(): void {
    $this->assertSame('रू 1,25,000.00', $this->converter->formatNpr(125000));
    $this->assertSame('रू 999.50', $this->converter->formatNpr(999.5));
    $this->assertSame('रू 12,34,567.89', $this->converter->formatNpr(1234567.89));
    $this->assertSame('-रू 1,000.00', $this->converter->formatNpr(-1000));
    $this->assertSame('1,25,000.00', $this->converter->formatNpr(125000, FALSE));
  }

  /**
   * @covers ::adToBs
   * @covers ::bsToAd
   */
  public function testAdBsRoundTripKnownEpoch(): void {
    $ad = new \DateTimeImmutable('1943-04-14', new \DateTimeZone('Asia/Kathmandu'));
    $bs = $this->converter->adToBs($ad);
    $this->assertSame(2000, $bs['year']);
    $this->assertSame(1, $bs['month']);
    $this->assertSame(1, $bs['day']);

    $back = $this->converter->bsToAd(2000, 1, 1);
    $this->assertSame('1943-04-14', $back->format('Y-m-d'));
  }

  /**
   * @covers ::fiscalYearLabelFromBs
   * @covers ::fiscalYearBounds
   */
  public function testFiscalYearShrawanToAshadh(): void {
    // Shrawan 1, 2081 → FY 2081/82.
    $this->assertSame('2081/82', $this->converter->fiscalYearLabelFromBs(2081, 4));
    // Ashadh (month 3) 2082 still FY 2081/82.
    $this->assertSame('2081/82', $this->converter->fiscalYearLabelFromBs(2082, 3));
    // Baishakh 2081 belongs to previous FY 2080/81.
    $this->assertSame('2080/81', $this->converter->fiscalYearLabelFromBs(2081, 1));

    $bounds = $this->converter->fiscalYearBounds(2081);
    $this->assertSame(4, $bounds['start']['month']);
    $this->assertSame(1, $bounds['start']['day']);
    $this->assertSame(2082, $bounds['end']['year']);
    $this->assertSame(3, $bounds['end']['month']);
    $this->assertSame('2081/82', $bounds['label']);
  }

  /**
   * Poush 2083 has 30 days, and the day after Mangsir 29 is Poush 1.
   *
   * @covers ::daysInMonth
   * @covers ::bsToAd
   * @covers ::adToBs
   */
  public function testPoush2083JoinsTheNextMonth(): void {
    $this->assertSame(29, $this->converter->daysInMonth(2083, 8));
    $this->assertSame(30, $this->converter->daysInMonth(2083, 9));

    $mangsirEnd = $this->converter->bsToAd(2083, 8, 29);
    $poushStart = $this->converter->bsToAd(2083, 9, 1);
    $poushEnd = $this->converter->bsToAd(2083, 9, 30);
    $maghStart = $this->converter->bsToAd(2083, 10, 1);

    $this->assertSame($mangsirEnd->modify('+1 day')->format('Y-m-d'), $poushStart->format('Y-m-d'));
    $this->assertSame($poushEnd->modify('+1 day')->format('Y-m-d'), $maghStart->format('Y-m-d'));
    $this->assertSame('2083-09-01', $this->converter->adToBs($poushStart)['formatted']);
    $this->assertSame('2083-10-01', $this->converter->adToBs($maghStart)['formatted']);
  }

}
