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

namespace quizaccess_spaced\output;

use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;
use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\people;
use quizaccess_spaced\local\retention;

/**
 * Below the table of people: exemptions, and what the class still knows.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class staff_page implements renderable, templatable {
    /**
     * Show one quiz.
     *
     * @param \cm_info $cm
     * @param \context_module $context
     * @param int $group chosen group, 0 for all
     */
    public function __construct(
        /** @var \cm_info The quiz. */
        private readonly \cm_info $cm,
        /** @var \context_module Its context. */
        private readonly \context_module $context,
        /** @var int Chosen group. */
        private readonly int $group,
    ) {
    }

    /**
     * Exemptions of people and groups that may be seen.
     *
     * @param bool $manage
     * @return array
     */
    private function exemptions(bool $manage): array {
        global $DB;
        [$sql, $params] = people::sql($this->cm, $this->group);
        $visible = $DB->get_records_sql(
            'SELECT ex.* FROM {' . exemption::TABLE . "} ex
              WHERE ex.quizid = :quizid AND (ex.userid IS NULL OR ex.userid IN (SELECT people.id FROM ($sql) people))
           ORDER BY ex.timecreated, ex.id",
            $params + ['quizid' => $this->cm->instance],
        );
        $groups = people::groups($this->cm, $this->group);
        $rows = [];
        foreach ($visible as $row) {
            if ($row->groupid && $groups !== null && !in_array((int)$row->groupid, $groups, true)) {
                continue;
            }
            $by = \core_user::get_user($row->usermodified);
            $rows[] = [
                'who' => $row->userid
                    ? fullname(\core_user::get_user($row->userid))
                    : format_string(groups_get_group_name($row->groupid), true, ['context' => $this->context, 'escape' => false]),
                'reason' => $row->reason,
                'by' => $by ? fullname($by) : '',
                'date' => userdate($row->timecreated, get_string('strftimedate', 'langconfig')),
                'remove' => $manage,
                'exemption' => (int)$row->id,
            ];
        }
        return $rows;
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $manage = has_capability('quizaccess/spaced:exempt', $this->context);
        $url = new \moodle_url('/mod/quiz/accessrule/spaced/report.php', ['id' => $this->cm->id]);
        $exemptions = $this->exemptions($manage);
        $marks = has_capability('mod/quiz:viewreports', $this->context);
        $questions = $marks ? retention::by_question($this->cm, $this->group) : [];
        $last = $questions ? max(array_map(fn($question) => max(array_keys($question['rounds'])), $questions)) : 0;
        $rows = [];
        foreach ($questions as $question) {
            $cells = [];
            for ($number = 1; $number <= $last; $number++) {
                $round = $question['rounds'][$number] ?? null;
                $cells[] = [
                    'number' => $number,
                    'has' => (bool)$round,
                    'percent' => $round ? (int)round($round['average'] * 100) : 0,
                    'answers' => $round['answers'] ?? 0,
                ];
            }
            $rows[] = [
                'name' => format_string($question['name'], true, ['context' => $this->context, 'escape' => false]),
                'cells' => $cells,
            ];
        }
        return [
            'url' => $url->out(false),
            'cmid' => $this->cm->id,
            'sesskey' => sesskey(),
            'hasexemptions' => (bool)$exemptions,
            'exemptions' => $exemptions,
            'groupurl' => $manage && groups_get_activity_groupmode($this->cm)
                ? (new \moodle_url($url, ['action' => 'exempt']))->out(false) : '',
            'marks' => $marks,
            'hasquestions' => (bool)$rows,
            'rounds' => $last ? array_map(fn($number) => ['number' => $number], range(1, $last)) : [],
            'questions' => $rows,
        ];
    }
}
