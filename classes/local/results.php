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

use mod_quiz\question\display_options;
use mod_quiz\quiz_attempt;

/**
 * What a person may know about the result of an attempt.
 *
 * The next date can tell a result: if it comes early, the round was weak. So a result that is hidden from
 * the person must not reach the plan at all. This class is the only way to it.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class results {
    /** @var array|null Grade item and hidden state of the person, read once. */
    private ?array $gradebook = null;

    /**
     * Results of one person in one quiz.
     *
     * @param \stdClass $quiz the quiz with the dates that hold for this person
     * @param int $userid
     */
    public function __construct(
        /** @var \stdClass The quiz. */
        private readonly \stdClass $quiz,
        /** @var int The person. */
        private readonly int $userid,
    ) {
    }

    /**
     * Part of the marks that was reached, if the person may see it now.
     *
     * @param \stdClass $attempt row of quiz_attempts
     * @return float|null from 0 to 1, null when there is no result yet or it is hidden
     */
    public function fraction(\stdClass $attempt): ?float {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        if ($attempt->state !== quiz_attempt::FINISHED || $attempt->sumgrades === null || $this->quiz->sumgrades <= 0) {
            return null;
        }
        $options = display_options::make_from_quiz($this->quiz, quiz_attempt_state($this->quiz, $attempt));
        if ($options->marks < \question_display_options::MARK_AND_MAX || $this->gradebook()['hidden']) {
            return null;
        }
        return min(1.0, max(0.0, $attempt->sumgrades / $this->quiz->sumgrades));
    }

    /**
     * Whether somebody still has to grade the attempt.
     *
     * @param \stdClass $attempt
     * @return bool
     */
    public function is_waiting(\stdClass $attempt): bool {
        return $attempt->state === quiz_attempt::SUBMITTED || $attempt->sumgrades === null;
    }

    /**
     * Whether an attempt passes. Without a grade to pass every attempt does.
     *
     * @param \stdClass $attempt
     * @return bool false as well while the result is hidden
     */
    public function passes(\stdClass $attempt): bool {
        $fraction = $this->fraction($attempt);
        // Floats: 0.6 * 100 must not miss a limit of 60.
        return $fraction !== null && $fraction * $this->quiz->grade >= $this->gradebook()['pass'] - 0.000005;
    }

    /**
     * What the gradebook says about this quiz and this person.
     *
     * @return array pass and hidden
     */
    private function gradebook(): array {
        global $CFG;
        if ($this->gradebook === null) {
            require_once($CFG->libdir . '/gradelib.php');
            $item = \grade_item::fetch([
                'itemtype' => 'mod',
                'itemmodule' => 'quiz',
                'iteminstance' => $this->quiz->id,
                'itemnumber' => 0,
                'courseid' => $this->quiz->course,
            ]);
            $grade = $item ? \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->userid]) : false;
            if ($grade) {
                $grade->grade_item = $item;
            }
            $this->gradebook = [
                'pass' => $item ? (float)$item->gradepass : 0.0,
                'hidden' => ($item && $item->is_hidden()) || ($grade && $grade->is_hidden()),
            ];
        }
        return $this->gradebook;
    }
}
