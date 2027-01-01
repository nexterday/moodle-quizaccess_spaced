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
 * Decides whether a person can start a round now.
 *
 * The gate only closes and opens. It never changes the quiz, its overrides or an attempt, so nothing is left
 * behind when the plugin goes. An attempt that is running is none of its business.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gate {
    /**
     * Ask the gate.
     *
     * @param int[] $distances days between the rounds
     * @param int $startdate opening of round 1, 0 when everybody starts on their own
     * @param int $done number of rounds behind this person
     * @param int $last when the last one ended, 0 for none
     * @param int $now
     * @param \DateTimeZone $zone time zone of the person
     * @return verdict
     */
    public static function ask(
        array $distances,
        int $startdate,
        int $done,
        int $last,
        int $now,
        \DateTimeZone $zone,
    ): verdict {
        $total = count($distances) + 1;
        if ($done >= $total) {
            return new verdict(verdict::DONE, $total, $total);
        }
        if ($done === 0) {
            $opens = $startdate;
        } else if ($startdate) {
            $opens = schedule::day_after($startdate, array_sum(array_slice($distances, 0, $done)), $zone);
        } else {
            $opens = schedule::day_after($last, $distances[$done - 1], $zone);
        }
        return $now < $opens
            ? new verdict(verdict::WAIT, $done + 1, $total, $opens)
            : new verdict(verdict::OPEN, $done + 1, $total);
    }
}
