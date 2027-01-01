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
 * What the gate says to one person at one moment.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class verdict {
    /** @var string An attempt can be started. */
    public const OPEN = 'open';
    /** @var string The next round has a date and is not open yet. */
    public const WAIT = 'wait';
    /** @var string The person has paused the plan. */
    public const PAUSED = 'paused';
    /** @var string All rounds are over. */
    public const DONE = 'done';

    /**
     * Keep the answer together with the facts a message needs.
     *
     * @param string $state one of the constants
     * @param int $round number of the round this is about, from 1
     * @param int $total number of rounds of the plan
     * @param int $opens when that round opens or has opened, 0 when there is no date
     * @param int $closes when it closes, 0 when it stays open
     * @param bool $extra open for an extra practice attempt before that round
     */
    public function __construct(
        /** @var string One of the constants. */
        public readonly string $state,
        /** @var int Number of the round this is about, from 1. */
        public readonly int $round,
        /** @var int Number of rounds of the plan. */
        public readonly int $total,
        /** @var int When that round opens or has opened. */
        public readonly int $opens = 0,
        /** @var int When it closes, 0 when it stays open. */
        public readonly int $closes = 0,
        /** @var bool Open for an extra practice attempt before that round. */
        public readonly bool $extra = false,
    ) {
    }
}
