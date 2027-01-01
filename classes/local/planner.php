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

use mod_quiz\quiz_attempt;

/**
 * Keeps the stored plans in step with the attempts.
 *
 * There is no observer in the transaction of the quiz: a fault here can never spoil an attempt. Instead the plan
 * is brought up to date whenever somebody looks at it, and by the scheduled task for everybody else.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class planner {
    /** @var string Table of the plans. */
    private const PLAN = 'quizaccess_spaced_plan';
    /** @var string Table of the rounds. */
    private const ROUND = 'quizaccess_spaced_round';
    /** @var string[] Fields of a round that can change. */
    private const FIELDS = ['number', 'opens', 'closes', 'attemptid', 'state', 'timedone'];

    /**
     * The plan of a person, brought up to date and stored.
     *
     * @param \stdClass $quiz quiz with the fields of this rule and the dates that hold for the person
     * @param \stdClass $user id and timezone
     * @param int $now
     * @return plan|null null when the quiz is not spaced
     */
    public static function current(\stdClass $quiz, \stdClass $user, int $now): ?plan {
        if (!$settings = settings::from_quiz($quiz)) {
            return null;
        }
        $zone = new \DateTimeZone(\core_date::get_user_timezone($user));
        [$plan, $changed] = self::calculate($quiz, $settings, $user->id, $zone, $now);
        if (!$changed) {
            return $plan;
        }
        // Two windows or the scheduled task can arrive at the same moment. The one behind reads again what the first one wrote.
        $lock = \core\lock\lock_config::get_lock_factory('quizaccess_spaced')->get_lock("plan_{$quiz->id}_{$user->id}", 5);
        if (!$lock) {
            // The calculation is right even if it could not be stored. The next visit stores it.
            return $plan;
        }
        try {
            [$plan, $changed] = self::calculate($quiz, $settings, $user->id, $zone, $now);
            return $changed ? self::store($plan, $quiz->id, $user->id, $now) : $plan;
        } finally {
            $lock->release();
        }
    }

    /**
     * Read and calculate without writing.
     *
     * @param \stdClass $quiz
     * @param settings $settings
     * @param int $userid
     * @param \DateTimeZone $zone
     * @param int $now
     * @return array the plan, and whether it differs from what is stored
     */
    private static function calculate(
        \stdClass $quiz,
        settings $settings,
        int $userid,
        \DateTimeZone $zone,
        int $now,
    ): array {
        global $DB;
        $row = $DB->get_record(self::PLAN, ['quizid' => $quiz->id, 'userid' => $userid]) ?: null;
        $stored = $row ? array_values($DB->get_records(self::ROUND, ['planid' => $row->id], 'number, id')) : [];
        $attempts = $DB->get_records_select(
            'quiz_attempts',
            'quiz = :quiz AND userid = :userid AND preview = 0 AND state <> :notstarted',
            ['quiz' => $quiz->id, 'userid' => $userid, 'notstarted' => quiz_attempt::NOT_STARTED],
            'attempt',
            'id, state, timestart, timefinish, sumgrades',
        );
        $rules = ($row ? settings::from_json($row->rules) : null) ?? $settings;
        $engine = new engine($rules, new results($quiz, $userid), $zone, (int)$quiz->spaced_timechanged);
        $rounds = $engine->advance($stored, $attempts, $now);
        return [new plan($rules, $rounds, $row), self::differs($stored, $rounds)];
    }

    /**
     * Whether two lists of rounds differ.
     *
     * @param \stdClass[] $before
     * @param \stdClass[] $after
     * @return bool
     */
    private static function differs(array $before, array $after): bool {
        $values = fn(array $rounds) => array_map(
            fn($round) => array_map(fn($field) => (string)$round->$field, self::FIELDS),
            array_values($rounds),
        );
        return $values($before) !== $values($after);
    }

    /**
     * Write a plan. Only called while the lock of the plan is held.
     *
     * @param plan $plan
     * @param int $quizid
     * @param int $userid
     * @param int $now
     * @return plan the stored plan
     */
    private static function store(plan $plan, int $quizid, int $userid, int $now): plan {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        if (!$plan->rounds) {
            // The only attempt was deleted: the person is at the beginning again.
            if ($plan->row) {
                self::delete([$plan->row->id]);
            }
            $transaction->allow_commit();
            return new plan($plan->settings, []);
        }
        $row = $plan->row ?? (object)[
            'quizid' => $quizid,
            'userid' => $userid,
            'rules' => $plan->settings->to_json(),
            'timecreated' => $now,
        ];
        $row->state = $plan->next() ? plan::ACTIVE : plan::DONE;
        $row->timemodified = $now;
        if (empty($row->id)) {
            $row->id = $DB->insert_record(self::PLAN, $row);
        } else {
            $DB->update_record(self::PLAN, $row);
        }
        $kept = [0];
        foreach ($plan->rounds as $round) {
            $round->planid = $row->id;
            if (empty($round->id)) {
                $round->id = $DB->insert_record(self::ROUND, $round);
            } else {
                $DB->update_record(self::ROUND, $round);
            }
            $kept[] = $round->id;
        }
        [$notin, $params] = $DB->get_in_or_equal($kept, SQL_PARAMS_NAMED, 'kept', false);
        $DB->delete_records_select(self::ROUND, "planid = :planid AND id $notin", $params + ['planid' => $row->id]);
        $transaction->allow_commit();
        return new plan($plan->settings, $plan->rounds, $row);
    }

    /**
     * Delete plans with everything that belongs to them.
     *
     * @param int[] $planids
     */
    public static function delete(array $planids): void {
        global $DB;
        foreach (array_chunk($planids, 1000) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select(self::ROUND, "planid $in", $params);
            $DB->delete_records_select(self::PLAN, "id $in", $params);
        }
    }

    /**
     * Delete all plans of a quiz.
     *
     * @param int $quizid
     */
    public static function delete_quiz(int $quizid): void {
        global $DB;
        self::delete($DB->get_fieldset(self::PLAN, 'id', ['quizid' => $quizid]));
    }

    /**
     * Plans of a quiz in which something has happened: an attempt, a round done or a round missed.
     *
     * @param int $quizid
     * @param bool $begun false for the others, which only hold dates
     * @return \stdClass[] plans by id
     */
    private static function plans(int $quizid, bool $begun): array {
        global $DB;
        $not = $begun ? '' : 'NOT';
        $sql = 'SELECT p.id, p.state, p.rules
                  FROM {' . self::PLAN . "} p
                 WHERE p.quizid = :quizid AND $not EXISTS (
                       SELECT 1
                         FROM {" . self::ROUND . '} r
                        WHERE r.planid = p.id AND (r.attemptid IS NOT NULL OR r.state IN (:done, :missed)))';
        return $DB->get_records_sql($sql, ['quizid' => $quizid, 'done' => engine::DONE, 'missed' => engine::MISSED]);
    }

    /**
     * How many people are in the middle of their plan.
     *
     * @param int $quizid
     * @return int
     */
    public static function count_active(int $quizid): int {
        return count(array_filter(self::plans($quizid, true), fn($plan) => $plan->state !== plan::DONE));
    }

    /**
     * The settings of a quiz were saved.
     *
     * People who have not begun get a new plan from the new rules the next time. In a plan with the same days for
     * everybody the rows exist before the first round, but hold nothing except dates, so they can go.
     *
     * @param int $quizid
     * @param settings $settings the new rules
     * @param bool $everybody also change the plans of people who have begun
     * @param bool $wasoff the rule was off until now
     */
    public static function rules_changed(int $quizid, settings $settings, bool $everybody, bool $wasoff): void {
        global $DB;
        self::delete(array_keys(self::plans($quizid, false)));
        if (!$everybody && !$wasoff) {
            return;
        }
        foreach (self::plans($quizid, true) as $plan) {
            if ($everybody && $old = settings::from_json($plan->rules)) {
                $DB->set_field(self::PLAN, 'rules', $settings->for_begun($old)->to_json(), ['id' => $plan->id]);
            }
            // Only the date of a round that nobody works on is thrown away. The engine gives a new one.
            $DB->delete_records_select(
                self::ROUND,
                'planid = :planid AND state = :next AND attemptid IS NULL',
                ['planid' => $plan->id, 'next' => engine::NEXT],
            );
        }
    }
}
