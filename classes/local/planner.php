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
    private const FIELDS = ['number', 'opens', 'closes', 'attemptid', 'state', 'timedone', 'pace'];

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
        [$plan, $changed] = self::calculate($quiz, $settings, $user, $now);
        if (!$changed) {
            return $plan;
        }
        // The calculation is right even if it could not be stored. The next visit stores it.
        return self::locked($quiz->id, $user->id, function () use ($quiz, $settings, $user, $now) {
            [$plan, $changed] = self::calculate($quiz, $settings, $user, $now);
            return $changed ? self::store($plan, $quiz->id, $user->id, $now) : $plan;
        }) ?? $plan;
    }

    /**
     * Do something with a plan while nobody else changes it.
     *
     * Two windows or the scheduled task can arrive at the same moment. The one behind has to read again what the
     * first one wrote, so all reading belongs into the function.
     *
     * @param int $quizid
     * @param int $userid
     * @param \Closure $do
     * @return mixed what the function returns, null when the lock was not free in time
     */
    private static function locked(int $quizid, int $userid, \Closure $do): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('quizaccess_spaced')->get_lock("plan_{$quizid}_{$userid}", 5);
        if (!$lock) {
            return null;
        }
        try {
            return $do();
        } finally {
            $lock->release();
        }
    }

    /**
     * Stop the plan for a while. Nothing opens and nothing is missed until the person goes on.
     *
     * @param \stdClass $quiz
     * @param \stdClass $user
     * @param int $now
     * @return bool false when there is nothing to pause, no pause left, or an attempt is running
     */
    public static function pause(\stdClass $quiz, \stdClass $user, int $now): bool {
        self::current($quiz, $user, $now);
        return (bool)self::locked($quiz->id, $user->id, function () use ($quiz, $user, $now) {
            global $DB;
            [$plan] = self::calculate($quiz, settings::from_quiz($quiz), $user, $now);
            if (!$plan->row || $plan->is_paused() || !$plan->pauses_left() || !$plan->next() || $plan->next()->attemptid) {
                return false;
            }
            $DB->update_record(self::PLAN, [
                'id' => $plan->row->id,
                'state' => plan::PAUSED,
                'pausedsince' => $now,
                'pausesused' => $plan->row->pausesused + 1,
                'timemodified' => $now,
            ]);
            return true;
        });
    }

    /**
     * Go on after a pause.
     *
     * @param \stdClass $quiz
     * @param \stdClass $user
     * @param int $now
     * @return bool false when the plan is not paused
     */
    public static function resume(\stdClass $quiz, \stdClass $user, int $now): bool {
        return (bool)self::locked($quiz->id, $user->id, function () use ($quiz, $user, $now) {
            $settings = settings::from_quiz($quiz);
            [$plan] = self::calculate($quiz, $settings, $user, $now);
            if (!$plan->is_paused()) {
                return false;
            }
            $engine = self::engine($quiz, $plan->settings, $user);
            $rounds = $engine->resume($plan->rounds, self::attempts($quiz->id, $user->id), (int)$plan->row->pausedsince, $now);
            // Clicked by mistake, or needed for an hour only: nothing has moved, so the pause is not used up.
            $zone = \core_date::get_user_timezone_object($user);
            if (schedule::days_between((int)$plan->row->pausedsince, $now, $zone) === 0) {
                $plan->row->pausesused--;
            }
            $plan->row->pausedsince = 0;
            self::store(new plan($plan->settings, $rounds, $plan->row), $quiz->id, $user->id, $now);
            return true;
        });
    }

    /**
     * Open the next round of somebody before its day.
     *
     * @param \stdClass $quiz
     * @param \context_module $context
     * @param \stdClass $user
     * @param int $now
     * @return bool false when no round is waiting
     */
    public static function open_now(\stdClass $quiz, \context_module $context, \stdClass $user, int $now): bool {
        $quiz = quiz_update_effective_access(clone($quiz), $user->id);
        self::current($quiz, $user, $now);
        $roundid = self::locked($quiz->id, $user->id, function () use ($quiz, $user, $now) {
            global $DB;
            [$plan] = self::calculate($quiz, settings::from_quiz($quiz), $user, $now);
            $next = $plan->next();
            if (!$next || empty($next->id) || $plan->is_paused() || $next->opens <= $now) {
                return 0;
            }
            // It closes on its old day, so the person gets more time and not less.
            $DB->update_record(self::ROUND, ['id' => $next->id, 'opens' => $now, 'toldopen' => 0]);
            return $next->id;
        });
        if (!$roundid) {
            return false;
        }
        \quizaccess_spaced\event\round_opened::create([
            'context' => $context,
            'objectid' => $roundid,
            'relateduserid' => $user->id,
            'other' => ['quizid' => $quiz->id, 'groupid' => 0],
        ])->trigger();
        return true;
    }

    /**
     * Go on after an exemption, as after a pause.
     *
     * @param \stdClass $quiz
     * @param \stdClass $user
     * @param int $since
     * @param int $now
     */
    public static function after_exemption(\stdClass $quiz, \stdClass $user, int $since, int $now): void {
        $settings = settings::from_quiz($quiz);
        if (!$settings) {
            return;
        }
        self::locked($quiz->id, $user->id, function () use ($quiz, $settings, $user, $since, $now): void {
            global $DB;
            $row = $DB->get_record(self::PLAN, ['quizid' => $quiz->id, 'userid' => $user->id]);
            if (!$row || $row->state === plan::PAUSED) {
                return;
            }
            $rules = settings::from_json($row->rules) ?? $settings;
            $stored = $DB->get_records(self::ROUND, ['planid' => $row->id], 'number, id');
            $attempts = self::attempts($quiz->id, $user->id);
            $rounds = self::engine($quiz, $rules, $user)->resume($stored, $attempts, max($since, (int)$row->timecreated), $now);
            self::store(new plan($rules, $rounds, $row), $quiz->id, $user->id, $now);
        });
    }

    /**
     * Attempts that count: no previews, and none that Moodle has only prepared.
     *
     * @param int $quizid
     * @param int $userid
     * @return \stdClass[] by id, in their order
     */
    private static function attempts(int $quizid, int $userid): array {
        global $DB;
        return $DB->get_records_select(
            'quiz_attempts',
            'quiz = :quiz AND userid = :userid AND preview = 0 AND state <> :notstarted',
            ['quiz' => $quizid, 'userid' => $userid, 'notstarted' => quiz_attempt::NOT_STARTED],
            'attempt',
            'id, state, timestart, timefinish, sumgrades',
        );
    }

    /**
     * The calculation for one person, with the say of other plugins.
     *
     * @param \stdClass $quiz
     * @param settings $rules
     * @param \stdClass $user
     * @return engine
     */
    private static function engine(\stdClass $quiz, settings $rules, \stdClass $user): engine {
        $adjust = function (int $number, ?float $fraction, int $days) use ($quiz, $user): int {
            $hook = new \quizaccess_spaced\hook\before_next_round_planned($quiz->id, $user->id, $number, $fraction, $days);
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            return $hook->get_days();
        };
        $zone = new \DateTimeZone(\core_date::get_user_timezone($user));
        return new engine($rules, new results($quiz, $user->id), $zone, (int)$quiz->spaced_timechanged, $adjust);
    }

    /**
     * Read and calculate without writing.
     *
     * @param \stdClass $quiz
     * @param settings $settings
     * @param \stdClass $user
     * @param int $now
     * @return array the plan, and whether it differs from what is stored
     */
    private static function calculate(\stdClass $quiz, settings $settings, \stdClass $user, int $now): array {
        global $DB;
        $row = $DB->get_record(self::PLAN, ['quizid' => $quiz->id, 'userid' => $user->id]) ?: null;
        $stored = $row ? array_values($DB->get_records(self::ROUND, ['planid' => $row->id], 'number, id')) : [];
        $attempts = self::attempts($quiz->id, $user->id);
        $rules = ($row ? settings::from_json($row->rules) : null) ?? $settings;
        $paused = $row && $row->state === plan::PAUSED;
        $rounds = $paused ? $stored : self::engine($quiz, $rules, $user)->advance($stored, $attempts, $now);
        $extras = self::extras_used($rounds, $attempts, (int)$quiz->spaced_timechanged);
        $plan = new plan($rules, $rounds, $row, $extras, self::minutes($rounds, $attempts));
        return [$plan, !$paused && self::differs($stored, $rounds)];
    }

    /**
     * Attempts after round 1 that belong to no round: only an extra practice attempt can have opened the gate for them.
     *
     * @param \stdClass[] $rounds
     * @param \stdClass[] $attempts
     * @param int $since attempts before this moment were free
     * @return int
     */
    private static function extras_used(array $rounds, array $attempts, int $since): int {
        $done = array_filter(array_column($rounds, 'timedone'));
        if (!$done) {
            return 0;
        }
        $from = max($since, (int)min($done));
        $taken = array_column($rounds, 'attemptid', 'attemptid');
        // An abandoned attempt inside of a round is a failed try of that round and costs nothing.
        $inround = fn($attempt) => array_filter($rounds, fn($round) => $attempt->timestart >= $round->opens
            && $attempt->timestart < ($round->timedone ?: ($round->closes ?: PHP_INT_MAX)));
        return count(array_filter(
            $attempts,
            fn($attempt) => $attempt->timestart >= $from && !isset($taken[$attempt->id]) && !$inround($attempt),
        ));
    }

    /**
     * How long the last round took.
     *
     * @param \stdClass[] $rounds
     * @param \stdClass[] $attempts
     * @return int minutes, 0 when unknown or when the attempt was left open for hours
     */
    private static function minutes(array $rounds, array $attempts): int {
        foreach (array_reverse($rounds) as $round) {
            $attempt = $round->state === engine::DONE ? $attempts[$round->attemptid] ?? null : null;
            if ($attempt) {
                $seconds = $attempt->timefinish - $attempt->timestart;
                return $seconds > 0 && $seconds <= 2 * HOURSECS ? (int)ceil($seconds / MINSECS) : 0;
            }
        }
        return 0;
    }

    /**
     * Results of the rounds as far as the person may see them now.
     *
     * @param \stdClass $quiz
     * @param int $userid
     * @param plan $plan
     * @return float[] number of the round => part of the marks from 0 to 1
     */
    public static function results(\stdClass $quiz, int $userid, plan $plan): array {
        $attempts = self::attempts($quiz->id, $userid);
        $results = new results($quiz, $userid);
        $list = [];
        foreach ($plan->rounds as $round) {
            $attempt = $attempts[$round->attemptid ?? 0] ?? null;
            $fraction = $attempt ? $results->fraction($attempt) : null;
            if ($fraction !== null) {
                $list[$round->number] = $fraction;
            }
        }
        return $list;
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
            'pausesused' => 0,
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
        return new plan($plan->settings, $plan->rounds, $row, $plan->extrasused, $plan->minutes);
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
            calendar::forget($DB->get_fieldset_select(self::ROUND, 'id', "planid $in", $params));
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
            if ($plan->state === plan::PAUSED) {
                // Its dates move anyway when the person goes on.
                continue;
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
