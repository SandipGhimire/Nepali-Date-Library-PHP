<?php

declare(strict_types=1);

namespace NepaliDateLibrary\Tests;

use LogicException;
use NepaliDateLibrary\Helper\NepaliConstants;
use NepaliDateLibrary\NepaliDate;
use PHPUnit\Framework\TestCase;

use function NepaliDateLibrary\ADtoBS;
use function NepaliDateLibrary\BStoAD;

class RobustDate extends NepaliDate
{
    /** @var NepaliConstants */
    public static $calendar;

    protected static function constants(): NepaliConstants
    {
        return self::$calendar;
    }
}

class LabelledDate extends NepaliDate
{
    /** @var string */
    public $label;

    public function __construct(string $label, $date)
    {
        parent::__construct($date);
        $this->label = $label;
    }
}

class IgnoringDate extends NepaliDate
{
    public function __construct()
    {
        parent::__construct(2070, 0, 1);
    }
}

class SubclassRobustnessTest extends TestCase
{
    public function testAnyUtcOffsetKeepsTheRequestedDay(): void
    {
        $hour = 3600000;
        foreach ([-12 * $hour, -5 * $hour, -1, 0, 20700000, 24 * $hour - 1, 24 * $hour, 30 * $hour] as $offset) {
            RobustDate::$calendar = NepaliConstants::define(['utcOffsetMs' => $offset]);
            $message = "offset {$offset}";
            $this->assertSame('2081/1/15', (string) new RobustDate(2081, 0, 15), $message);
            $this->assertSame('2081/1/15', (string) new RobustDate('2081-01-15'), $message);
            $this->assertSame('1976/1/1', (string) new RobustDate(1976, 0, 1), $message);
            $this->assertSame('2100/12/31', (string) new RobustDate(2100, 11, 31), $message);
            $this->assertSame('1976/1/1', (string) new RobustDate(RobustDate::minimum()), $message);
            $this->assertSame('2100/12/31', (string) new RobustDate(RobustDate::maximum()), $message);
            $this->assertSame('2081/2/15', (string) (new RobustDate(2081, 0, 15))->addMonths(1), $message);
            $this->assertSame('2081/1/31', (string) (new RobustDate(2081, 0, 15))->endOfMonth(), $message);
            $this->assertSame(6, (new RobustDate(2081, 0, 1))->getDay(), $message);
            $this->assertSame(NepaliDate::getCalendarDays(2081, 0), RobustDate::getCalendarDays(2081, 0), $message);
            $this->assertSame('2024-04-13', BStoAD('2081-01-01', RobustDate::class), $message);
            $this->assertSame('2081-01-01', ADtoBS('2024-04-13', RobustDate::class), $message);
        }
    }

    public function testEnglishDateKeepsMillisecondsBefore1970(): void
    {
        foreach ([-1600646400000, -1000000000877, -1, 0, 1, 1700000000123] as $ms) {
            $date = new NepaliDate($ms);
            $english = $date->getEnglishDate();
            $this->assertSame($ms, $english->getTimestamp() * 1000 + (int) $english->format('v'));
            $this->assertSame($ms, (new NepaliDate($english))->getTime());
        }
    }

    public function testFailedSetLeavesTheDateUntouched(): void
    {
        $date = new NepaliDate(2081, 0, 1);
        $time = $date->getTime();
        try {
            $date->set(2100, 11, 40);
            $this->fail('Expected an exception');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame($time, $date->getTime());
            $this->assertSame('2081/1/1', (string) $date);
        }
    }

    public function testClonedConstantsAreAnIndependentCalendar(): void
    {
        $calendar = clone NepaliDate::getConstants();
        $calendar->dateMap[] = ['year' => 2101, 'days' => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31]];
        $calendar->monthEn[0] = 'First';
        RobustDate::$calendar = $calendar;

        $this->assertSame('First 2101', (new RobustDate(2101, 0, 1))->format('MMMM YYYY'));
        $this->assertFalse(NepaliDate::isValid(2101, 0, 1));

        $second = clone $calendar;
        $second->monthEn[0] = 'Second';
        RobustDate::$calendar = $second;
        $this->assertSame('Second', (new RobustDate(2101, 0, 1))->format('MMMM'));
        $this->assertSame('Baisakh', (new NepaliDate(2081, 0, 1))->format('MMMM'));
    }

    public function testProcessedConstantsAreReadOnly(): void
    {
        RobustDate::$calendar = NepaliConstants::define(['monthEn' => array_fill(0, 12, 'Month')]);
        foreach ([NepaliDate::class => 'Baisakh', RobustDate::class => 'Month'] as $class => $name) {
            $constants = $class::getConstants();
            $constants->monthEn[0] = 'X';
            $constants->dateMap[0]['days'][0] = 1;
            $this->assertSame($name, (new $class(2081, 0, 1))->format('MMMM'));
            $this->assertSame(31, $constants->dateMap[0]['days'][0]);
            $this->assertTrue(isset($constants->epoch));
            try {
                $constants->epoch = 0;
                $this->fail('Expected an exception');
            } catch (LogicException $e) {
                $this->assertStringContainsStringCompat('read-only', $e->getMessage());
            }
        }
    }

    public function testUnknownConstantsAreRejected(): void
    {
        $this->assertFalse(isset(NepaliDate::getConstants()->nope));
        $this->expectException(LogicException::class);
        NepaliConstants::define()->nope = 1;
    }

    public function testSubclassWithItsOwnConstructor(): void
    {
        $date = new LabelledDate('x', gmmktime(0, 0, 0, 4, 13, 2024) * 1000);
        $cases = [
            ['2081/1/1', $date->clone()],
            ['2081/1/2', $date->addDays(1)],
            ['2081/2/1', $date->addMonths(1)],
            ['2082/1/1', $date->addYears(1)],
            ['2081/1/1', $date->startOfDay()],
            ['2081/1/1', $date->endOfDay()],
            ['2080/12/25', $date->startOfWeek()],
            ['2081/1/1', $date->endOfWeek()],
            ['2081/1/1', $date->startOfMonth()],
            ['2081/1/31', $date->endOfMonth()],
            ['2081/1/1', $date->startOfYear()],
            ['2081/12/31', $date->endOfYear()],
        ];
        foreach ($cases as [$expected, $result]) {
            $this->assertInstanceOf(LabelledDate::class, $result);
            $this->assertSame('x', $result->label);
            $this->assertSame($expected, (string) $result);
        }
        $this->assertSame(6, $date->getWeeksInMonth());
        $this->assertSame('2081/1/1', (string) $date);
        $this->assertSame(NepaliDate::getCurrentFiscalYear(), LabelledDate::getCurrentFiscalYear());
        $this->assertSame(NepaliDate::getCalendarDays(2081, 0), LabelledDate::getCalendarDays(2081, 0));
    }

    public function testStaticHelpersNeverReturnAWrongDateSilently(): void
    {
        $this->expectException(LogicException::class);
        IgnoringDate::getQuarter(1, 2081);
    }

    public function testFiscalQuarterDatesUseTheInstance(): void
    {
        $cases = [
            ['2080-01-05', '2080/1/1', '2080/3/31'],
            ['2081-05-15', '2081/4/1', '2081/6/30'],
            ['2081-07-01', '2081/7/1', '2081/9/29'],
            ['2081-12-31', '2081/10/1', '2081/12/31'],
        ];
        foreach ($cases as [$input, $start, $end]) {
            $date = new NepaliDate($input);
            $quarter = $date->getCurrentFiscalYearQuarterDates();
            $this->assertSame([$start, $end], [(string) $quarter['start'], (string) $quarter['end']]);
            $fiscalYear = $date->getMonth() < 3 ? $date->getYear() - 1 : $date->getYear();
            $same = NepaliDate::getFiscalYearQuarter($date->getCurrentFiscalYearQuarter(), $fiscalYear);
            $this->assertSame($same['start']->getTime(), $quarter['start']->getTime());
            $this->assertSame($same['end']->getTime(), $quarter['end']->getTime());
        }

        RobustDate::$calendar = NepaliConstants::define(['dateMap' => [['year' => 3000, 'days' => array_fill(0, 12, 30)]], 'epoch' => 0]);
        $far = (new RobustDate(3000, 0, 5))->getCurrentFiscalYearQuarterDates();
        $this->assertSame('3000/3/30', (string) $far['end']);
    }

    /** assertStringContainsString() does not exist in PHPUnit 7 (PHP 7.1). */
    private function assertStringContainsStringCompat(string $needle, string $haystack): void
    {
        $this->assertNotFalse(strpos($haystack, $needle), "'{$haystack}' does not contain '{$needle}'");
    }
}
