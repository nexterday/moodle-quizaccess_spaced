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

use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\settings;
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

    /**
     * A course was reset. Without attempts there are no rounds, and class dates move with the course.
     *
     * @param \core\event\course_reset_ended $event
     */
    public static function course_reset_ended(\core\event\course_reset_ended $event): void {
        global $DB;
        $options = $event->other['reset_options'] ?? [];
        $shift = empty($options['reset_start_date'])
            ? 0 : (int)$options['reset_start_date'] - (int)($options['reset_start_date_old'] ?? $options['reset_start_date']);
        $sql = 'SELECT s.* FROM {quizaccess_spaced} s JOIN {quiz} q ON q.id = s.quizid WHERE q.course = ?';
        foreach ($DB->get_records_sql($sql, [$event->courseid]) as $row) {
            if (!empty($options['reset_quiz_user_overrides'])) {
                $DB->delete_records_select(exemption::TABLE, 'quizid = ? AND userid IS NOT NULL', [$row->quizid]);
            }
            if (!empty($options['reset_quiz_group_overrides'])) {
                $DB->delete_records_select(exemption::TABLE, 'quizid = ? AND groupid IS NOT NULL', [$row->quizid]);
            }
            if ($shift && $row->startdate) {
                $row->startdate += $shift;
                $DB->set_field('quizaccess_spaced', 'startdate', $row->startdate, ['id' => $row->id]);
            }
            if (!empty($options['reset_quiz_attempts'])) {
                planner::delete_quiz((int)$row->quizid);
            } else if ($shift && $row->startdate) {
                // People who have not begun get the new days. The others keep the ones they know.
                $rules = settings::from_values(['window' => $row->windowdays, 'start' => $row->startmode, 'date' => $row->startdate]
                    + (array)$row);
                if ($rules) {
                    planner::rules_changed((int)$row->quizid, $rules, false, false);
                }
            }
        }
    }

    /**
     * A group is gone, and its exemptions with it.
     *
     * @param \core\event\group_deleted $event
     */
    public static function group_deleted(\core\event\group_deleted $event): void {
        global $DB;
        $DB->delete_records(exemption::TABLE, ['groupid' => $event->objectid]);
    }

    /**
     * A person is gone.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        planner::delete($DB->get_fieldset('quizaccess_spaced_plan', 'id', ['userid' => $event->objectid]));
        $DB->delete_records(exemption::TABLE, ['userid' => $event->objectid]);
    }
}
