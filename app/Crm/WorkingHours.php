<?php

declare(strict_types=1);

namespace App\Crm;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Our working days and hours (config bots.work, in the timezone of the platform).
 *
 * A ticket that arrives at night or on a day off is counted from the next working
 * hour, and "how long until we answered" is measured in working time only.
 */
final class WorkingHours
{
    /**
     * The moment itself when we are at work then; otherwise the next opening.
     */
    public static function next(CarbonInterface $moment): CarbonImmutable
    {
        $local = CarbonImmutable::instance($moment)->setTimezone(self::timezone());

        // Fourteen days ahead is more than any run of days off; the loop always ends.
        for ($day = 0; $day <= 14; $day++) {
            $date = $local->addDays($day);
            [$opens, $closes] = self::dayBounds($date);

            if ($opens === null) {
                continue;
            }

            if ($day === 0 && $local->gte($opens) && $local->lt($closes)) {
                return $local->setTimezone($moment->getTimezone());
            }

            if ($day > 0 || $local->lt($opens)) {
                return $opens->setTimezone($moment->getTimezone());
            }
        }

        return $local->setTimezone($moment->getTimezone());
    }

    public static function isOpen(CarbonInterface $moment): bool
    {
        return self::next($moment)->equalTo($moment);
    }

    /**
     * Working minutes between two moments; nights and days off are not counted.
     */
    public static function minutesBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $start = CarbonImmutable::instance($from)->setTimezone(self::timezone());
        $end = CarbonImmutable::instance($to)->setTimezone(self::timezone());

        if ($end->lte($start)) {
            return 0;
        }

        $seconds = 0;

        // Day by day; a year is the most that is ever counted.
        for ($date = $start->startOfDay(), $days = 0; $date->lte($end) && $days < 366; $date = $date->addDay(), $days++) {
            [$opens, $closes] = self::dayBounds($date);

            if ($opens === null) {
                continue;
            }

            $a = $opens->max($start);
            $b = $closes->min($end);

            if ($b->gt($a)) {
                $seconds += $a->diffInSeconds($b);
            }
        }

        return (int) round($seconds / 60);
    }

    /**
     * When we open and close on the day of the given moment; nulls for a day off.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private static function dayBounds(CarbonImmutable $date): array
    {
        $days = array_map('intval', (array) config('bots.work.days'));

        // ISO numbers: 1 is Monday, 7 is Sunday.
        if (! in_array($date->dayOfWeekIso, $days, true)) {
            return [null, null];
        }

        $opens = $date->setTimeFromTimeString((string) config('bots.work.from'));
        $closes = $date->setTimeFromTimeString((string) config('bots.work.to'));

        return $closes->gt($opens) ? [$opens, $closes] : [null, null];
    }

    private static function timezone(): string
    {
        return (string) config('bots.timezone');
    }
}
