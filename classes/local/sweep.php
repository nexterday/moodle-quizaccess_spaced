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
use mod_quiz\quiz_settings;

/**
 * Brings plans up to date for people who are not looking: an attempt was handed in, a round has closed,
 * somebody is new in a class with fixed days.
 *
 * Runs again and again over what has changed since the last run. Whatever it does not reach in time it finds again.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sweep {
    /** @var int Plans in one run at most. */
    private const LIMIT = 20000;
    /** @var int Seconds that two runs overlap. */
    private const OVERLAP = 60;
    /** @var \stdClass[] Quizzes of this run by id, false when one is gone. */
    private array $quizzes = [];
    /** @var int Plans looked at. */
    private int $count = 0;

    /**
     * Prepare a run.
     *
     * @param int $now
     * @param int $seconds how long it may take
     */
    public function __construct(
        /** @var int The moment of this run. */
        private readonly int $now,
        /** @var int How long it may take. */
        private readonly int $seconds = 240,
    ) {
    }

    /**
     * Do everything that is due.
     *
     * @return int number of plans looked at
     */
    public function run(): int {
        $this->changed_attempts();
        $this->closed_rounds();
        $this->new_people();
        $this->changed_quizzes();
        return $this->count;
    }

    /**
     * People whose attempts have changed since the last run.
     */
    private function changed_attempts(): void {
        global $DB;
        $from = (int)get_config('quizaccess_spaced', 'lastsync');
        $sql = "SELECT qa.id, qa.quiz AS quizid, qa.userid, qa.timemodified
                  FROM {quiz_attempts} qa
                  JOIN {quizaccess_spaced} s ON s.quizid = qa.quiz AND s.enabled = 1
                 WHERE " . exemption::sql_not_exempt('qa.quiz', 'qa.userid') . "
                       AND qa.timemodified >= :from AND qa.preview = 0 AND qa.state <> :notstarted
              ORDER BY qa.timemodified, qa.id";
        $params = ['from' => $from, 'notstarted' => quiz_attempt::NOT_STARTED];
        [$complete, $last] = $this->each($DB->get_recordset_sql($sql, $params, 0, self::LIMIT));
        set_config('lastsync', $complete ? max($from, $this->now - self::OVERLAP) : max($from, $last), 'quizaccess_spaced');
    }

    /**
     * Rounds that closed without an attempt.
     */
    private function closed_rounds(): void {
        global $DB;
        $sql = "SELECT r.id, p.quizid, p.userid
                  FROM {quizaccess_spaced_round} r
                  JOIN {quizaccess_spaced_plan} p ON p.id = r.planid
                  JOIN {quizaccess_spaced} s ON s.quizid = p.quizid AND s.enabled = 1
                 WHERE " . exemption::sql_not_exempt('p.quizid', 'p.userid') . "
                       AND p.state = :active AND r.state = :next AND r.attemptid IS NULL AND r.closes > 0 AND r.closes <= :now
              ORDER BY r.closes, r.id";
        $params = ['next' => engine::NEXT, 'now' => $this->now, 'active' => plan::ACTIVE];
        $this->each($DB->get_recordset_sql($sql, $params, 0, self::LIMIT));
    }

    /**
     * People in a class with fixed days who have no plan yet.
     */
    private function new_people(): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal([settings::START_DATE, settings::START_EXAM], SQL_PARAMS_NAMED);
        foreach ($DB->get_fieldset_select('quizaccess_spaced', 'quizid', "enabled = 1 AND startmode $in", $params) as $quizid) {
            if (!$cm = get_coursemodule_from_instance('quiz', $quizid)) {
                continue;
            }
            $context = \context_module::instance($cm->id);
            [$enrolled, $params] = get_enrolled_sql($context, 'mod/quiz:attempt', 0, true);
            $sql = "SELECT u.id, :quiz AS quizid, u.id AS userid
                      FROM ($enrolled) u
                     WHERE " . exemption::sql_not_exempt((string)(int)$quizid, 'u.id') . " AND NOT EXISTS (
                           SELECT 1 FROM {quizaccess_spaced_plan} p WHERE p.quizid = :quizid AND p.userid = u.id)";
            $this->each($DB->get_recordset_sql($sql, $params + ['quiz' => $quizid, 'quizid' => $quizid], 0, self::LIMIT));
        }
    }

    /**
     * People with attempts in a quiz that was saved or restored within a day, and who have no next round.
     *
     * Their attempts can be old, so the search for changed attempts does not find them. Without this, somebody who took
     * the quiz before the rounds were switched on would hear nothing until the next visit.
     */
    private function changed_quizzes(): void {
        global $DB;
        $sql = "SELECT qa.quiz AS quizid, qa.userid, MAX(qa.timemodified) AS timemodified
                  FROM {quiz_attempts} qa
                  JOIN {quizaccess_spaced} s ON s.quizid = qa.quiz AND s.enabled = 1 AND s.timemodified >= :saved
                 WHERE " . exemption::sql_not_exempt('qa.quiz', 'qa.userid') . "
                       AND qa.preview = 0 AND qa.state <> :notstarted
                       AND NOT EXISTS (
                           SELECT 1
                             FROM {quizaccess_spaced_plan} p
                        LEFT JOIN {quizaccess_spaced_round} r ON r.planid = p.id AND r.state = :next
                            WHERE p.quizid = qa.quiz AND p.userid = qa.userid AND (p.state <> :active OR r.id IS NOT NULL))
              GROUP BY qa.quiz, qa.userid
              ORDER BY qa.quiz, qa.userid";
        $params = [
            'saved' => $this->now - DAYSECS,
            'notstarted' => quiz_attempt::NOT_STARTED,
            'next' => engine::NEXT,
            'active' => plan::ACTIVE,
        ];
        $this->each($DB->get_recordset_sql($sql, $params, 0, self::LIMIT));
    }

    /**
     * Bring one plan per row up to date.
     *
     * @param \moodle_recordset $rows with quizid and userid, closed afterwards
     * @return array whether all rows were reached, and the last timemodified
     */
    private function each(\moodle_recordset $rows): array {
        $end = \core\di::get(\core\clock::class)->time() + $this->seconds;
        $seen = 0;
        $last = 0;
        $complete = true;
        foreach ($rows as $row) {
            if (\core\di::get(\core\clock::class)->time() > $end) {
                $complete = false;
                break;
            }
            $this->one((int)$row->quizid, (int)$row->userid);
            $last = (int)($row->timemodified ?? 0);
            $seen++;
        }
        $rows->close();
        return [$complete && $seen < self::LIMIT, $last];
    }

    /**
     * Bring one plan up to date. A fault in one of them does not hold up the others.
     *
     * @param int $quizid
     * @param int $userid
     */
    public function one(int $quizid, int $userid): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/lib.php');
        try {
            $this->quizzes[$quizid] ??= quiz_settings::create($quizid)->get_quiz();
            $user = \core_user::get_user($userid, 'id, timezone, deleted');
            if ($user && !$user->deleted && !exemption::applies($quizid, $userid)) {
                planner::current(quiz_update_effective_access(clone($this->quizzes[$quizid]), $userid), $user, $this->now);
            }
            $this->count++;
        } catch (\Throwable $e) {
            debugging("Plan of user $userid in quiz $quizid: " . $e->getMessage(), DEBUG_NORMAL);
        }
    }
}
