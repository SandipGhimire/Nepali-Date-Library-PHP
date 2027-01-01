<?php

declare(strict_types=1);

namespace NepaliDateLibrary;

use DateTimeImmutable;
use DateTimeZone;
use NepaliDateLibrary\Helper\Utils;
use RuntimeException;
use Throwable;

/**
 * Makes sure the class handed to the converters is NepaliDate or one of its subclasses.
 *
 * @param string $dateClass
 * @return class-string<NepaliDate>
 */
function resolveDateClass(string $dateClass): string
{
    if (!is_a($dateClass, NepaliDate::class, true)) {
        throw new \InvalidArgumentException("{$dateClass} must be " . NepaliDate::class . ' or a subclass of it');
    }

    return $dateClass;
}

/**
 * Converts an Anno Domini (AD) date to a Bikram Sambat (BS) date.
 *
 * Mirrors NodeJS/src/Helper/DateConverter.ts's ADtoBS().
 *
 * @param string $adDate The AD date in "YYYY-MM-DD" format.
 * @param class-string<NepaliDate> $dateClass Optional NepaliDate subclass whose calendar data should be used.
 * @return string The corresponding BS date in "YYYY-MM-DD" format.
 */
function ADtoBS(string $adDate, string $dateClass = NepaliDate::class): string
{
    $dateClass = resolveDateClass($dateClass);

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $adDate) !== 1) {
        throw new \InvalidArgumentException('Invalid date format. Expected format: YYYY-MM-DD');
    }

    $ad = DateTimeImmutable::createFromFormat('!Y-m-d', $adDate, new DateTimeZone('UTC'));
    // createFromFormat() rolls days that do not exist over into the next month, so compare the result.
    if ($ad === false || $ad->format('Y-m-d') !== $adDate) {
        throw new \InvalidArgumentException("Invalid date input '{$adDate}'");
    }

    try {
        $nepaliDate = new $dateClass(
            $ad->getTimestamp() * 1000 + Utils::dayShiftMs($dateClass::getConstants()->utcOffsetMs)
        );
        return $nepaliDate->format('YYYY-MM-DD');
    } catch (Throwable $err) {
        throw new RuntimeException('Failed to convert AD to BS', 0, $err);
    }
}

/**
 * Converts a Bikram Sambat (BS) date to an Anno Domini (AD) date.
 *
 * Mirrors NodeJS/src/Helper/DateConverter.ts's BStoAD().
 *
 * @param string $bsDate The BS date in "YYYY-MM-DD" format.
 * @param class-string<NepaliDate> $dateClass Optional NepaliDate subclass whose calendar data should be used.
 * @return string The corresponding AD date in "YYYY-MM-DD" format.
 */
function BStoAD(string $bsDate, string $dateClass = NepaliDate::class): string
{
    $dateClass = resolveDateClass($dateClass);

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $bsDate) !== 1) {
        throw new \InvalidArgumentException('Invalid date format. Expected format: YYYY-MM-DD');
    }

    try {
        $nepaliDateInstance = new $dateClass($bsDate);
        $wallClockMs = $nepaliDateInstance->getTime() + $nepaliDateInstance->getConstants()->utcOffsetMs;

        return gmdate('Y-m-d', (int) floor($wallClockMs / 1000));
    } catch (Throwable $err) {
        throw new RuntimeException('Failed to convert BS to AD', 0, $err);
    }
}
