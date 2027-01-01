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

namespace quizaccess_spaced;

use quizaccess_spaced\local\sweep;

/**
 * Reacts to what a teacher takes away.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * An attempt was deleted. If it was the last one of a person, that round is open again.
     *
     * @param \mod_quiz\event\attempt_deleted $event
     */
    public static function attempt_deleted(\mod_quiz\event\attempt_deleted $event): void {
        global $DB;
        $quizid = (int)$event->other['quizid'];
        $userid = (int)$event->relateduserid;
        if ($DB->record_exists('quizaccess_spaced_plan', ['quizid' => $quizid, 'userid' => $userid])) {
            (new sweep(\core\di::get(\core\clock::class)->time()))->one($quizid, $userid);
        }
    }
}
