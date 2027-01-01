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

namespace quizaccess_spaced\tests;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_spaced\local\plan;
use quizaccess_spaced\local\planner;

/**
 * Shared start of the tests: a course on circuits, a quiz with two questions and a student.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class spaced_testcase extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;
    /** @var \stdClass The student most tests are about. */
    protected \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setTimezone('Europe/Zurich');
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Circuits A & B']);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'firstname' => 'Mira',
            'lastname' => 'Brandt',
        ]);
    }

    /**
     * A quiz with two true or false questions.
     *
     * @param array $settings settings of the quiz and of the rule
     * @return \stdClass
     */
    protected function quiz(array $settings = []): \stdClass {
        $quiz = $this->getDataGenerator()->create_module('quiz', $settings + [
            'course' => $this->course->id,
            'name' => 'Ohm & Kirchhoff',
            'grade' => 100,
            'sumgrades' => 2,
            'attempts' => 0,
            'spaced_enabled' => 1,
            'spaced_distances' => '2, 7',
            // Off in most tests, so that each of them is about one thing.
            'spaced_adapt' => 'off',
            'spaced_milestone' => 0,
        ]);
        // The tests play at fixed dates. Without this, attempts before today would count as older than the rule.
        $GLOBALS['DB']->set_field('quizaccess_spaced', 'timechanged', 0, ['quizid' => $quiz->id]);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        foreach (['Voltage', 'Current'] as $name) {
            $question = $questions->create_question('truefalse', null, ['category' => $category->id, 'name' => $name]);
            quiz_add_quiz_question($question->id, $quiz);
        }
        quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        return $quiz;
    }

    /**
     * Start the next attempt of the student without asking any rule.
     *
     * @param \stdClass $quiz
     * @param int $time when it starts
     * @return quiz_attempt
     */
    protected function start(\stdClass $quiz, int $time): quiz_attempt {
        global $DB;
        $user = clone($GLOBALS['USER']);
        $this->setUser($this->student);
        $earlier = quiz_get_user_attempts($quiz->id, $this->student->id, 'all', true);
        $quizobj = quiz_settings::create($quiz->id, $this->student->id);
        $attempt = quiz_prepare_and_start_new_attempt($quizobj, count($earlier) + 1, end($earlier));
        $DB->set_field('quiz_attempts', 'timestart', $time, ['id' => $attempt->id]);
        $this->setUser($user);
        return quiz_attempt::create($attempt->id);
    }

    /**
     * A finished attempt of the student.
     *
     * @param \stdClass $quiz
     * @param int $time when it ends
     * @param int $right how many of the two questions are answered right
     * @return quiz_attempt
     */
    protected function attempt(\stdClass $quiz, int $time, int $right = 2): quiz_attempt {
        $user = clone($GLOBALS['USER']);
        $attempt = $this->start($quiz, $time - 300);
        $this->setUser($this->student);
        $answers = [];
        foreach ($attempt->get_slots() as $i => $slot) {
            $answers[$slot] = ['answer' => $i < $right ? 1 : 0];
        }
        $attempt->process_submitted_actions($time, false, $answers);
        $attempt->process_submit($time, false);
        $attempt->process_grade_submission($time);
        $this->setUser($user);
        return quiz_attempt::create($attempt->get_attemptid());
    }

    /**
     * What the quiz answers when the student wants a new attempt.
     *
     * @param \stdClass $quiz
     * @param int $time
     * @return string[] reasons to refuse
     */
    protected function reasons(\stdClass $quiz, int $time): array {
        $user = clone($GLOBALS['USER']);
        $this->setUser($this->student);
        $finished = quiz_get_user_attempts($quiz->id, $this->student->id, 'finished', true);
        $manager = quiz_settings::create($quiz->id, $this->student->id)->get_access_manager($time);
        $reasons = $manager->prevent_new_attempt(count($finished), end($finished));
        $this->setUser($user);
        return $reasons;
    }

    /**
     * The plan of the student at a moment.
     *
     * @param \stdClass $quiz
     * @param string|int $time
     * @return plan
     */
    protected function plan(\stdClass $quiz, string|int $time): plan {
        $fresh = quiz_settings::create($quiz->id, $this->student->id)->get_quiz();
        return planner::current($fresh, $this->student, is_int($time) ? $time : self::at($time));
    }

    /**
     * States and opening days of the rounds in short, for example "done missed next:2027-03-04".
     *
     * @param plan $plan
     * @return string
     */
    protected function short(plan $plan): string {
        return implode(' ', array_map(
            fn($round) => $round->state . ($round->state === 'next' ? ':' . userdate($round->opens, '%Y-%m-%d', 99, false) : ''),
            $plan->rounds,
        ));
    }

    /**
     * A moment in the time zone of the tests.
     *
     * @param string $text such as "2027-03-01 10:00"
     * @return int
     */
    protected static function at(string $text): int {
        return (new \DateTimeImmutable($text, new \DateTimeZone('Europe/Zurich')))->getTimestamp();
    }
}
