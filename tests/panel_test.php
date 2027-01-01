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

namespace quizaccess_spaced;

use mod_quiz\quiz_settings;
use quizaccess_spaced\tests\spaced_testcase;

/**
 * What people read on the quiz page.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced\output\panel::class)]
final class panel_test extends spaced_testcase {
    /**
     * The description that the rule gives to a person.
     *
     * @param \stdClass $quiz
     * @param \stdClass $user
     * @param int $time
     * @return string
     */
    private function description(\stdClass $quiz, \stdClass $user, int $time): string {
        $this->setUser($user);
        $texts = quiz_settings::create($quiz->id, $user->id)->get_access_manager($time)->describe_rules();
        $this->assertCount(1, $texts);
        return reset($texts);
    }

    public function test_student_sees_the_line(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 3, 'spaced_distances' => '2,7,21']);
        $this->assertStringContainsString(
            'Round 1 of 4 begins with your first attempt.',
            $this->description($quiz, $this->student, self::at('2027-03-01 10:00')),
        );
        $this->setAdminUser();
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $html = $this->description($quiz, $this->student, self::at('2027-03-04 10:00'));
        $this->assertStringContainsString('Round 2 of 4 is open until Friday, 5 March 2027.', $html);
        $this->assertSame(4, substr_count($html, 'spaced-dot'));
        $this->assertSame(1, substr_count($html, 'spaced-step-now'));
        $this->assertStringContainsString('Round 1: done on 1 Mar.', $html);
        // Done today at the earliest, so seven days from 4 March and not from the 3rd.
        $this->assertStringContainsString('Round 3: 11 Mar.', $html);
        // The quiz prints it inside of a paragraph, which a block element would end.
        $this->assertDoesNotMatchRegularExpression('/<(div|p|ul|ol|h\d|section)\b/', $html);
        $this->assertStringContainsString(
            'Round 2 has passed. The plan simply goes on.',
            $this->description($quiz, $this->student, self::at('2027-03-07 10:00')),
        );
    }

    public function test_teacher_gets_words_and_hints_but_no_plan(): void {
        global $DB;
        $quiz = $this->quiz(['grademethod' => QUIZ_ATTEMPTLAST]);
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $html = $this->description($quiz, $teacher, self::at('2027-03-01 10:00'));
        $this->assertStringContainsString('comes back in 3 rounds. Days between them: 2, 7.', $html);
        $this->assertStringContainsString('last attempt', $html);
        $this->assertStringContainsString('at random', $html);
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_plan'));
    }
}
