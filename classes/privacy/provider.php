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

namespace quizaccess_spaced\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\planner;

/**
 * What the plugin knows about people: their rounds, and who let whom through.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $fields = fn(string $table, array $names) => array_combine(
            $names,
            array_map(fn($name) => "privacy:metadata:$table:$name", $names),
        );
        $collection->add_database_table(
            'quizaccess_spaced_plan',
            $fields('plan', ['userid', 'state', 'rules', 'pausedsince', 'pausesused', 'timecreated']),
            'privacy:metadata:plan',
        );
        $collection->add_database_table(
            'quizaccess_spaced_round',
            $fields('round', ['number', 'opens', 'closes', 'attemptid', 'state', 'timedone', 'pace', 'toldopen', 'toldclose']),
            'privacy:metadata:round',
        );
        $collection->add_database_table(
            exemption::TABLE,
            $fields('exempt', ['userid', 'reason', 'usermodified', 'timecreated']),
            'privacy:metadata:exempt',
        );
        $collection->add_subsystem_link('core_calendar', [], 'privacy:metadata:calendar');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:message');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $from = "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'";
        $list->add_from_sql(
            "$from JOIN {quizaccess_spaced_plan} p ON p.quizid = cm.instance WHERE p.userid = :userid",
            ['level' => CONTEXT_MODULE, 'userid' => $userid],
        );
        $list->add_from_sql(
            "$from JOIN {quizaccess_spaced_exempt} e ON e.quizid = cm.instance WHERE e.userid = :userid OR e.usermodified = :by",
            ['level' => CONTEXT_MODULE, 'userid' => $userid, 'by' => $userid],
        );
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $quizid = self::quizid($userlist->get_context());
        $userlist->add_from_sql('userid', 'SELECT userid FROM {quizaccess_spaced_plan} WHERE quizid = ?', [$quizid]);
        $sql = 'SELECT userid FROM {quizaccess_spaced_exempt} WHERE quizid = ? AND userid IS NOT NULL';
        $userlist->add_from_sql('userid', $sql, [$quizid]);
        $sql = 'SELECT usermodified FROM {quizaccess_spaced_exempt} WHERE quizid = ? AND usermodified > 0';
        $userlist->add_from_sql('usermodified', $sql, [$quizid]);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $date = fn($time) => $time ? transform::datetime($time) : null;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$quizid = self::quizid($context)) {
                continue;
            }
            $data = [];
            if ($plan = $DB->get_record('quizaccess_spaced_plan', ['quizid' => $quizid, 'userid' => $userid])) {
                $data['plan'] = [
                    'state' => $plan->state,
                    'rules' => json_decode($plan->rules),
                    'pausedsince' => $date($plan->pausedsince),
                    'pausesused' => (int)$plan->pausesused,
                    'timecreated' => $date($plan->timecreated),
                ];
                foreach ($DB->get_records('quizaccess_spaced_round', ['planid' => $plan->id], 'number, id') as $round) {
                    $data['rounds'][] = [
                        'number' => (int)$round->number,
                        'state' => $round->state,
                        'opens' => $date($round->opens),
                        'closes' => $date($round->closes),
                        'timedone' => $date($round->timedone),
                        'pace' => (int)$round->pace,
                        'toldopen' => $date($round->toldopen),
                        'toldclose' => $date($round->toldclose),
                    ];
                }
            }
            $select = 'quizid = :quizid AND (userid = :userid OR usermodified = :by)';
            $params = ['quizid' => $quizid, 'userid' => $userid, 'by' => $userid];
            foreach ($DB->get_records_select(exemption::TABLE, $select, $params, 'id') as $row) {
                // What somebody wrote about another person belongs to that person.
                $own = (int)$row->userid === $userid;
                $data['exemptions'][] = [
                    'own' => transform::yesno($own),
                    'reason' => $own ? $row->reason : null,
                    'timecreated' => $date($row->timecreated),
                ];
            }
            if ($data) {
                writer::with_context($context)->export_data([get_string('pluginname', 'quizaccess_spaced')], (object)$data);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($quizid = self::quizid($context)) {
            planner::delete_quiz($quizid);
            $DB->delete_records(exemption::TABLE, ['quizid' => $quizid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete($context, [(int)$contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete what is known about some people in one quiz.
     *
     * @param \context $context
     * @param int[] $userids
     */
    private static function delete(\context $context, array $userids): void {
        global $DB;
        $quizid = self::quizid($context);
        if (!$quizid || !$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['quizid'] = $quizid;
        planner::delete($DB->get_fieldset_select('quizaccess_spaced_plan', 'id', "quizid = :quizid AND userid $in", $params));
        $DB->delete_records_select(exemption::TABLE, "quizid = :quizid AND userid $in", $params);
        // An exemption for somebody else stays valid, without the name of the one who gave it.
        $DB->set_field_select(exemption::TABLE, 'usermodified', 0, "quizid = :quizid AND usermodified $in", $params);
    }

    /**
     * The quiz of a context.
     *
     * @param \context $context
     * @return int 0 when it is not a quiz
     */
    private static function quizid(\context $context): int {
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('quiz', $context->instanceid) : null;
        return $cm ? (int)$cm->instance : 0;
    }
}
