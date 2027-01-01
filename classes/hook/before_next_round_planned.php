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

namespace quizaccess_spaced\hook;

/**
 * Lets other plugins choose when the next round of a personal plan opens.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Choose after how many days the next round of a person opens')]
#[\core\attribute\tags('quiz')]
final class before_next_round_planned {
    /**
     * Describe the round that is being planned.
     *
     * @param int $quizid
     * @param int $userid
     * @param int $number number of the round that is planned, from 2
     * @param float|null $fraction result of the round before from 0 to 1, null when missed, not graded or hidden from the person
     * @param int $days days that the plan would take
     */
    public function __construct(
        /** @var int The quiz. */
        public readonly int $quizid,
        /** @var int The person. */
        public readonly int $userid,
        /** @var int Number of the round that is planned. */
        public readonly int $number,
        /** @var float|null Result of the round before, null when the person may not know it. */
        public readonly ?float $fraction,
        /** @var int Days that the plan would take. */
        private int $days,
    ) {
    }

    /**
     * Days between the round before and this one.
     *
     * @return int
     */
    public function get_days(): int {
        return $this->days;
    }

    /**
     * Choose another distance.
     *
     * @param int $days at least one
     */
    public function set_days(int $days): void {
        $this->days = min(\quizaccess_spaced\local\schedule::MAX_DAYS, max(1, $days));
    }
}
