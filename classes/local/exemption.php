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
 * People who may start at any time although the quiz is spaced, alone or as a group, with a reason.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class exemption {
    /** @var string Table of the exemptions. */
    public const TABLE = 'quizaccess_spaced_exempt';

    /**
     * Condition for people who are not exempt, for queries over many plans.
     *
     * @param string $quiz field with the id of the quiz
     * @param string $user field with the id of the person
     * @return string
     */
    public static function sql_not_exempt(string $quiz, string $user): string {
        return 'NOT EXISTS (
                    SELECT 1
                      FROM {' . self::TABLE . "} ex
                 LEFT JOIN {groups_members} exgm ON exgm.groupid = ex.groupid
                     WHERE ex.quizid = $quiz AND (ex.userid = $user OR exgm.userid = $user))";
    }

    /**
     * Whether a person is exempt in a quiz.
     *
     * @param int $quizid
     * @param int $userid
     * @return bool
     */
    public static function applies(int $quizid, int $userid): bool {
        global $DB;
        $sql = 'SELECT 1
                  FROM {' . self::TABLE . '} ex
             LEFT JOIN {groups_members} gm ON gm.groupid = ex.groupid AND gm.userid = :member
                 WHERE ex.quizid = :quizid AND (ex.userid = :userid OR gm.id IS NOT NULL)';
        return $DB->record_exists_sql($sql, ['member' => $userid, 'quizid' => $quizid, 'userid' => $userid]);
    }

    /**
     * Let a person or a group through.
     *
     * @param \stdClass $quiz
     * @param \context_module $context
     * @param int $userid 0 for a group
     * @param int $groupid 0 for a person
     * @param string $reason
     * @param int $now
     */
    public static function add(
        \stdClass $quiz,
        \context_module $context,
        int $userid,
        int $groupid,
        string $reason,
        int $now,
    ): void {
        global $DB, $USER;
        $key = ['quizid' => $quiz->id, 'userid' => $userid ?: null, 'groupid' => $groupid ?: null];
        if (($userid > 0) === ($groupid > 0) || $DB->record_exists(self::TABLE, $key)) {
            return;
        }
        $id = $DB->insert_record(self::TABLE, $key + [
            'reason' => \core_text::substr($reason, 0, 255),
            'usermodified' => $USER->id,
            'timecreated' => $now,
        ]);
        \quizaccess_spaced\event\exemption_created::create([
            'context' => $context,
            'objectid' => $id,
            'relateduserid' => $userid ?: null,
            'other' => ['quizid' => $quiz->id, 'groupid' => $groupid],
        ])->trigger();
    }

    /**
     * End an exemption. For the people concerned it was like a pause: nothing counts as missed.
     *
     * @param \stdClass $quiz
     * @param \context_module $context
     * @param \stdClass $row
     * @param int $now
     */
    public static function remove(\stdClass $quiz, \context_module $context, \stdClass $row, int $now): void {
        global $DB;
        $userids = $row->userid ? [$row->userid] : $DB->get_fieldset('groups_members', 'userid', ['groupid' => $row->groupid]);
        $DB->delete_records(self::TABLE, ['id' => $row->id]);
        foreach ($userids as $userid) {
            if (!self::applies($quiz->id, $userid)) {
                planner::after_exemption($quiz, \core_user::get_user($userid, '*', MUST_EXIST), (int)$row->timecreated, $now);
            }
        }
        \quizaccess_spaced\event\exemption_deleted::create([
            'context' => $context,
            'objectid' => $row->id,
            'relateduserid' => $row->userid ?: null,
            'other' => ['quizid' => $quiz->id, 'groupid' => (int)$row->groupid],
        ])->trigger();
    }
}
