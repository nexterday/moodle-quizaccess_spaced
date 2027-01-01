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
use mod_quiz\quiz_settings;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\verdict;

/**
 * All quizzes in which a person has rounds: what is open now, what comes next, what is over.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class overview_page implements renderable, templatable {
    /**
     * Show the rounds of one person.
     *
     * @param \stdClass $user the current person
     * @param int $now
     */
    public function __construct(
        /** @var \stdClass The current person. */
        private readonly \stdClass $user,
        /** @var int The moment to show. */
        private readonly int $now,
    ) {
    }

    /**
     * Plans of quizzes that the person can see, sorted by what comes first.
     *
     * @return array[] open, coming and over, each with cards
     */
    private function groups(): array {
        global $DB;
        $zone = new \DateTimeZone(\core_date::get_user_timezone($this->user));
        $sql = 'SELECT p.quizid, q.course
                  FROM {quizaccess_spaced_plan} p
                  JOIN {quizaccess_spaced} s ON s.quizid = p.quizid AND s.enabled = 1
                  JOIN {quiz} q ON q.id = p.quizid
                 WHERE p.userid = ?';
        $groups = ['open' => [], 'coming' => [], 'over' => []];
        foreach ($DB->get_records_sql($sql, [$this->user->id]) as $row) {
            $cm = get_fast_modinfo($row->course, $this->user->id)->instances['quiz'][$row->quizid] ?? null;
            if (!$cm || !$cm->uservisible || !can_access_course($cm->get_course(), $this->user)) {
                continue;
            }
            $plan = planner::current(quiz_settings::create($row->quizid, $this->user->id)->get_quiz(), $this->user, $this->now);
            $verdict = $plan->verdict($this->now);
            $group = match ($verdict->state) {
                verdict::OPEN => $verdict->extra ? 'coming' : 'open',
                verdict::DONE => 'over',
                default => 'coming',
            };
            $coursecontext = \context_course::instance($row->course);
            $groups[$group][] = [
                'sort' => $group === 'open' ? ($verdict->closes ?: PHP_INT_MAX) : $verdict->opens,
                'name' => format_string($cm->name, true, ['context' => $cm->context, 'escape' => false]),
                'course' => format_string($cm->get_course()->fullname, true, ['context' => $coursecontext, 'escape' => false]),
                'url' => (new \moodle_url('/mod/quiz/view.php', ['id' => $cm->id]))->out(false),
                'panel' => (new panel(
                    $plan,
                    $this->now,
                    $zone,
                    new \moodle_url('/mod/quiz/accessrule/spaced/rounds.php', ['id' => $cm->id]),
                )),
            ];
        }
        return $groups;
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $groups = [];
        foreach ($this->groups() as $name => $cards) {
            if (!$cards) {
                continue;
            }
            \core_collator::asort_array_of_arrays_by_key($cards, 'sort', \core_collator::SORT_NUMERIC);
            $groups[] = [
                'title' => get_string("overview_$name", 'quizaccess_spaced'),
                'cards' => array_map(
                    fn($card) => ['panel' => $card['panel']->export_for_template($output)] + $card,
                    array_values($cards),
                ),
            ];
        }
        return ['groups' => $groups, 'isempty' => !$groups];
    }
}
