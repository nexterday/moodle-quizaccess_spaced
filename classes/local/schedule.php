<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace quizaccess_spaced\local;

/**
 * Distances and dates of the rounds. Knows neither the database nor a person.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schedule {
    /** @var string Distances a new plan starts with. */
    public const DEFAULT = '2,7,21,60';
    /** @var int Most distances a plan can have. */
    public const MAX_DISTANCES = 30;
    /** @var int Longest distance between two rounds, in days. */
    public const MAX_DAYS = 1000;

    /**
     * Read distances typed by a person, such as "2, 7, 21, 60".
     *
     * @param string $text
     * @return int[]|null days between the rounds, null when the text cannot be read
     */
    public static function parse(string $text): ?array {
        $parts = preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts || count($parts) > self::MAX_DISTANCES) {
            return null;
        }
        $days = [];
        foreach ($parts as $part) {
            if (!preg_match('/^[0-9]{1,4}$/', $part) || (int)$part < 1 || (int)$part > self::MAX_DAYS) {
                return null;
            }
            $days[] = (int)$part;
        }
        return $days;
    }

    /**
     * The first moment of the day that lies a number of days after another moment.
     *
     * Counted on the calendar of the person and not in steps of 86400 seconds: on the day the clocks
     * change, a day has 23 or 25 hours, and a round would otherwise open an hour early or late.
     *
     * @param int $time
     * @param int $days
     * @param \DateTimeZone $zone time zone of the person
     * @return int
     */
    public static function day_after(int $time, int $days, \DateTimeZone $zone): int {
        return (new \DateTimeImmutable('@' . $time))->setTimezone($zone)->modify("+$days days")->setTime(0, 0)->getTimestamp();
    }

    /**
     * How many midnights lie between two moments.
     *
     * @param int $from
     * @param int $to
     * @param \DateTimeZone $zone
     * @return int 0 on the same day
     */
    public static function days_between(int $from, int $to, \DateTimeZone $zone): int {
        // Dates without a time of day, in a zone without summer time, are always whole days apart.
        $date = fn(int $time) => (new \DateTimeImmutable('@' . $time))->setTimezone($zone)->format('Y-m-d');
        $utc = new \DateTimeZone('UTC');
        return (int)(new \DateTimeImmutable($date($from), $utc))->diff(new \DateTimeImmutable($date($to), $utc))->format('%r%a');
    }

    /**
     * The same time of day a number of days later or earlier. For dates that are the same moment for a whole class.
     *
     * @param int $time
     * @param int $days negative for earlier
     * @param \DateTimeZone $zone
     * @return int
     */
    public static function shift(int $time, int $days, \DateTimeZone $zone): int {
        return (new \DateTimeImmutable('@' . $time))->setTimezone($zone)->modify(sprintf('%+d days', $days))->getTimestamp();
    }
}
