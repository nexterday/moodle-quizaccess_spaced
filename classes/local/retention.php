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
 * What a class still knows: the average result of each question, round by round.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class retention {
    /**
     * Averages over the people that may be seen.
     *
     * @param \cm_info|\stdClass $cm
     * @param int $group
     * @return array[] name and averages (number of the round => average from 0 to 1 and count) for each question
     */
    public static function by_question($cm, int $group = 0): array {
        global $DB;
        // Without a finished round there is nothing to add up. The answer is cheap, the large query is not.
        $any = 'SELECT 1 FROM {quizaccess_spaced_plan} p JOIN {quizaccess_spaced_round} r ON r.planid = p.id
                 WHERE p.quizid = ? AND r.state = ?';
        if (!$DB->record_exists_sql($any, [$cm->instance, engine::DONE])) {
            return [];
        }
        [$people, $params] = people::sql($cm, $group);
        // Versions of a question belong together, and questions drawn at random are told apart by their entry in the bank.
        $sql = "SELECT " . $DB->sql_concat('qv.questionbankentryid', "'-'", 'r.number') . " AS id,
                       qv.questionbankentryid AS entry, r.number, MAX(q.name) AS name,
                       AVG(st.fraction) AS average, COUNT(st.id) AS answers
                  FROM {quizaccess_spaced_plan} p
                  JOIN ($people) people ON people.id = p.userid
                  JOIN {quizaccess_spaced_round} r ON r.planid = p.id AND r.state = :done
                  JOIN {quiz_attempts} a ON a.id = r.attemptid AND a.state = :finished
                  JOIN {question_attempts} qa ON qa.questionusageid = a.uniqueid AND qa.maxmark > 0
                  JOIN {question} q ON q.id = qa.questionid
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_attempt_steps} st ON st.questionattemptid = qa.id AND st.fraction IS NOT NULL
                       AND st.sequencenumber = (
                           SELECT MAX(last.sequencenumber) FROM {question_attempt_steps} last WHERE last.questionattemptid = qa.id)
                 WHERE p.quizid = :quizid
              GROUP BY qv.questionbankentryid, r.number
              ORDER BY qv.questionbankentryid, r.number";
        $params += ['done' => engine::DONE, 'finished' => \mod_quiz\quiz_attempt::FINISHED, 'quizid' => $cm->instance];
        $questions = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $questions[$row->entry]['name'] = $row->name;
            $questions[$row->entry]['rounds'][(int)$row->number] = [
                'average' => min(1.0, max(0.0, (float)$row->average)),
                'answers' => (int)$row->answers,
            ];
        }
        return array_values($questions);
    }
}
