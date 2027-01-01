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

use core_external\external_api;
use mod_quiz\access_manager;
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use mod_quiz\task\precreate_attempts;
use quizaccess_spaced\tests\spaced_testcase;

/**
 * The gate inside of a real quiz, beside the other rules.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced::class)]
final class rule_test extends spaced_testcase {
    public function test_rounds_open_one_after_the_other(): void {
        $quiz = $this->quiz();
        $first = self::at('2027-03-01 10:00');
        $this->assertSame([], $this->reasons($quiz, $first));

        $this->attempt($quiz, $first);
        $this->assertSame(['Round 2 of 3 opens on Wednesday, 3 March 2027.'], $this->reasons($quiz, $first + 60));
        $this->assertNotEmpty($this->reasons($quiz, self::at('2027-03-02 23:59')));
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-03 00:00')));

        $this->attempt($quiz, self::at('2027-03-04 09:00'));
        $this->assertSame(['Round 3 of 3 opens on Thursday, 11 March 2027.'], $this->reasons($quiz, self::at('2027-03-04 09:10')));

        $this->attempt($quiz, self::at('2027-03-11 09:00'));
        $this->assertSame(
            ['All rounds of this quiz are over (3). There is nothing more to do here.'],
            $this->reasons($quiz, self::at('2028-01-01 09:00')),
        );
    }

    public function test_abandoned_attempt_does_not_end_the_round(): void {
        $quiz = $this->quiz();
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $time = self::at('2027-03-03 10:00');
        $this->start($quiz, $time)->process_abandon($time, false);
        // Round 2 can be tried again. The abandoned attempt does not bring round 3 closer either.
        $this->assertSame([], $this->reasons($quiz, $time + HOURSECS));
        $this->attempt($quiz, $time + 2 * HOURSECS);
        $this->assertSame(['Round 3 of 3 opens on Wednesday, 10 March 2027.'], $this->reasons($quiz, $time + 3 * HOURSECS));
    }

    public function test_limit_of_attempts_stays_in_force(): void {
        $quiz = $this->quiz(['attempts' => 2]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->assertCount(1, $this->reasons($quiz, self::at('2027-03-01 11:00')));
        $this->attempt($quiz, self::at('2027-03-03 10:00'));
        // The gate would open on 10 March. It cannot lift the limit, and it does not promise a round that will never come.
        $expected = [get_string('nomoreattempts', 'quiz')];
        $this->assertSame($expected, $this->reasons($quiz, self::at('2027-03-04 10:00')));
        $this->assertSame($expected, $this->reasons($quiz, self::at('2027-03-20 10:00')));
    }

    public function test_quiz_closes_before_the_next_round(): void {
        $quiz = $this->quiz(['timeclose' => self::at('2027-03-05 12:00')]);
        $this->attempt($quiz, self::at('2027-03-04 10:00'));
        $this->assertSame(
            ['Round 2 of 3 would open on Saturday, 6 March 2027, but the quiz closes before that day.'],
            $this->reasons($quiz, self::at('2027-03-04 11:00')),
        );
        $this->setUser($this->student);
        $manager = quiz_settings::create($quiz->id, $this->student->id)->get_access_manager(self::at('2027-03-04 11:00'));
        $attempts = quiz_get_user_attempts($quiz->id, $this->student->id);
        $this->assertTrue($manager->is_finished(1, end($attempts)));
    }

    public function test_running_attempt_is_never_stopped(): void {
        $quiz = $this->quiz(['spaced_startmode' => 'date', 'spaced_startdate' => self::at('2027-03-01')]);
        $attempt = $this->start($quiz, self::at('2027-03-01 10:00'));
        // The teacher moves the start while somebody is working.
        \quizaccess_spaced::save_settings((object)[
            'id' => $quiz->id,
            'spaced_enabled' => 1,
            'spaced_distances' => '30',
            'spaced_startmode' => 'date', 'spaced_startdate' => self::at('2027-05-01'),
        ]);
        $this->setUser($this->student);
        $manager = quiz_settings::create($quiz->id, $this->student->id)->get_access_manager(self::at('2027-03-01 10:05'));
        $this->assertSame([], $manager->prevent_access());
        $this->assertFalse($manager->is_preflight_check_required($attempt->get_attemptid()));
    }

    public function test_prepared_attempt_waits_for_the_first_round(): void {
        global $DB;
        $open = time() + HOURSECS;
        $quiz = $this->quiz(['timeopen' => $open, 'spaced_startmode' => 'date', 'spaced_startdate' => $open + 5 * DAYSECS]);
        $this->assertSame(1, precreate_attempts::precreate_attempts_for_quiz($quiz->id, $this->course->id));
        $attempt = $DB->get_record('quiz_attempts', ['quiz' => $quiz->id], '*', MUST_EXIST);
        $this->assertSame(quiz_attempt::NOT_STARTED, $attempt->state);

        $this->setUser($this->student);
        $quizobj = quiz_settings::create($quiz->id, $this->student->id);
        $manager = $quizobj->get_access_manager($open + 60);
        [$currentid, , , $messages] = quiz_validate_new_attempt($quizobj, $manager, false, -1, false);
        // Moodle takes the prepared attempt for the current one and asks nobody whether a new one may start.
        $this->assertEquals($attempt->id, $currentid);
        $this->assertSame([], $messages);
        $this->assertTrue($manager->is_preflight_check_required($currentid));
        $errors = $manager->validate_preflight_check([], [], $currentid);
        $this->assertStringContainsString('Round 1 of 3 opens on', $errors['spaced_gate']);

        // Not get_access_manager(): the quiz object keeps the first one with its time.
        $manager = new access_manager($quizobj, $open + 5 * DAYSECS, false);
        $this->assertFalse($manager->is_preflight_check_required($currentid));
    }

    public function test_two_windows_start_one_attempt(): void {
        $quiz = $this->quiz();
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->setUser($this->student);
        $quizobj = quiz_settings::create($quiz->id, $this->student->id);
        // Both windows have passed the gate at the same moment and hold the same number of the attempt.
        quiz_prepare_and_start_new_attempt($quizobj, 2, false);
        $this->expectException(\dml_write_exception::class);
        quiz_prepare_and_start_new_attempt($quizobj, 2, false);
    }

    public function test_web_service_gives_the_sentence(): void {
        $quiz = $this->quiz();
        $this->attempt($quiz, time() - 60);
        $this->setUser($this->student);
        $result = \mod_quiz_external::start_attempt($quiz->id);
        $result = external_api::clean_returnvalue(\mod_quiz_external::start_attempt_returns(), $result);
        $this->assertSame([], array_filter((array)$result['attempt']));
        $this->assertStringContainsString('Round 2 of 3 opens on', $result['warnings'][0]['message']);

        $result = \mod_quiz_external::get_attempt_access_information($quiz->id);
        $this->assertStringContainsString('Round 2 of 3 opens on', $result['preventnewattemptreasons'][0]);
        $this->assertFalse($result['isfinished']);
    }

    public function test_web_service_refuses_a_prepared_attempt(): void {
        $quiz = $this->quiz(['timeopen' => time() + 60, 'spaced_startmode' => 'date', 'spaced_startdate' => time() + 5 * DAYSECS]);
        precreate_attempts::precreate_attempts_for_quiz($quiz->id, $this->course->id);
        $GLOBALS['DB']->set_field('quiz', 'timeopen', time() - 60, ['id' => $quiz->id]);
        $this->setUser($this->student);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('Round 1 of 3 opens on');
        \mod_quiz_external::start_attempt($quiz->id);
    }

    public function test_teacher_previews_at_any_time(): void {
        $quiz = $this->quiz(['spaced_startmode' => 'date', 'spaced_startdate' => time() + 5 * DAYSECS]);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $result = \mod_quiz_external::start_attempt($quiz->id);
        $this->assertEquals(1, $result['attempt']->preview);
    }

    public function test_settings_are_saved_kept_and_removed(): void {
        global $DB;
        $quiz = $this->quiz(['spaced_distances' => ' 2;  7,21']);
        $this->assertSame('2,7,21', $DB->get_field('quizaccess_spaced', 'distances', ['quizid' => $quiz->id]));

        // Somebody without the right saves the quiz: the form has no fields of this rule.
        \quizaccess_spaced::save_settings((object)['id' => $quiz->id]);
        $this->assertTrue($DB->record_exists('quizaccess_spaced', ['quizid' => $quiz->id]));

        \quizaccess_spaced::save_settings((object)['id' => $quiz->id, 'spaced_enabled' => 0]);
        $this->assertSame('0', $DB->get_field('quizaccess_spaced', 'enabled', ['quizid' => $quiz->id]));
        $this->attempt($quiz, time() - 60);
        $this->assertSame([], $this->reasons($quiz, time()));
    }

    public function test_deleted_quiz_leaves_nothing(): void {
        global $DB;
        $quiz = $this->quiz();
        quiz_delete_instance($quiz->id);
        $this->assertSame(0, $DB->count_records('quizaccess_spaced'));
    }

    public function test_form_wants_enough_attempts(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/mod_form.php');
        $form = $this->createStub(\mod_quiz_mod_form::class);
        $check = fn(array $data) => \quizaccess_spaced::validate_settings_form_fields([], $data + [
            'spaced_enabled' => 1,
            'spaced_distances' => '2,7',
        ], [], $form);
        $this->assertArrayHasKey('spaced_preset', $check(['attempts' => 2]));
        $this->assertSame([], $check(['attempts' => 3]));
        $this->assertSame([], $check(['attempts' => 0]));
        $this->assertArrayHasKey('spaced_distances', $check(['attempts' => 0, 'spaced_distances' => 'soon']));
        $this->assertSame([], $check(['attempts' => 1, 'spaced_enabled' => 0]));
        $this->assertArrayHasKey('spaced_windowdays', $check(['spaced_windowdays' => '-1']));
        $this->assertArrayHasKey('spaced_startmode', $check(['spaced_startmode' => 'pass', 'gradepass' => '0']));
        $this->assertSame([], $check(['spaced_startmode' => 'pass', 'gradepass' => '60']));
        // A preset wins over the fields it hides, whatever they hold.
        $this->assertSame([], $check(['spaced_preset' => 'fresh', 'spaced_distances' => 'soon']));
        $this->assertArrayHasKey('spaced_preset', $check(['spaced_preset' => 'fresh', 'attempts' => 4]));
    }
}
