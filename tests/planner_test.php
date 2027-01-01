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
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\sweep;
use quizaccess_spaced\tests\spaced_testcase;

/**
 * Plans and rounds over weeks, for one person and for a class.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced\local\planner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced\local\engine::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced\local\sweep::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced\local\results::class)]
final class planner_test extends spaced_testcase {
    public function test_missed_round_goes_on(): void {
        $quiz = $this->quiz(['spaced_distances' => '2,7,21', 'spaced_windowdays' => 3]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-01 11:00')));
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-05 23:59')));
        // Three days: 3, 4 and 5 March. The next seven days count from the last one.
        $this->assertSame('done missed next:2027-03-12', $this->short($this->plan($quiz, '2027-03-06 00:00')));
        // Nobody has looked for months, and the plan still comes to its end.
        $plan = $this->plan($quiz, '2027-12-01 10:00');
        $this->assertSame('done missed missed missed', $this->short($plan));
        $this->assertSame('done', $plan->row->state);
    }

    public function test_attempt_begun_in_time_counts(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 1]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $attempt = $this->start($quiz, self::at('2027-03-03 23:50'));
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-04 00:05')));
        $attempt->process_submit(self::at('2027-03-04 00:10'), false);
        $attempt->process_grade_submission(self::at('2027-03-04 00:10'));
        $this->assertSame('done done next:2027-03-11', $this->short($this->plan($quiz, '2027-03-04 00:11')));
    }

    public function test_reading_twice_changes_nothing(): void {
        global $DB;
        $quiz = $this->quiz(['spaced_windowdays' => 3]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->plan($quiz, '2027-03-02 10:00');
        $before = [$DB->get_records('quizaccess_spaced_plan'), $DB->get_records('quizaccess_spaced_round')];
        $writes = $DB->perf_get_writes();
        $this->plan($quiz, '2027-03-02 12:00');
        $this->assertSame($writes, $DB->perf_get_writes());
        $this->assertEquals($before, [$DB->get_records('quizaccess_spaced_plan'), $DB->get_records('quizaccess_spaced_round')]);
    }

    public function test_days_count_in_the_zone_of_the_person(): void {
        global $DB;
        $quiz = $this->quiz();
        $DB->set_field('user', 'timezone', 'Pacific/Auckland', ['id' => $this->student->id]);
        $this->student = $DB->get_record('user', ['id' => $this->student->id]);
        // In Auckland it is already 2 March, so round 2 opens there on 4 March at midnight.
        $this->attempt($quiz, self::at('2027-03-01 20:00'));
        $plan = $this->plan($quiz, '2027-03-01 21:00');
        $this->assertSame(strtotime('2027-03-04 00:00 Pacific/Auckland'), (int)$plan->next()->opens);
    }

    public function test_summer_time_does_not_move_the_day(): void {
        $quiz = $this->quiz(['spaced_distances' => '2']);
        $this->attempt($quiz, self::at('2027-03-27 10:00'));
        $this->assertSame(self::at('2027-03-29 00:00'), (int)$this->plan($quiz, '2027-03-27 11:00')->next()->opens);
    }

    public function test_plan_begins_with_the_first_pass(): void {
        $quiz = $this->quiz(['spaced_startmode' => 'pass', 'gradepass' => 60]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'), 1);
        $this->assertSame([], $this->plan($quiz, '2027-03-01 10:05')->rounds);
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-01 10:05')));
        $this->attempt($quiz, self::at('2027-03-01 11:00'));
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-01 11:05')));
    }

    public function test_hidden_result_does_not_begin_a_plan(): void {
        global $DB;
        $quiz = $this->quiz(['spaced_startmode' => 'pass', 'gradepass' => 60, 'spaced_windowdays' => 3]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $DB->set_field('quiz', 'reviewmarks', 0, ['id' => $quiz->id]);
        $this->assertSame([], $this->plan($quiz, '2027-03-02 10:00')->rounds);
        $DB->set_field('quiz', 'reviewmarks', 0x11110, ['id' => $quiz->id]);
        $item = \grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $quiz->id, 'courseid' => $quiz->course]);
        $item->set_hidden(1);
        $this->assertSame([], $this->plan($quiz, '2027-03-02 10:00')->rounds);
        // The days count from the moment it became visible, else round 2 would be missed already.
        $item->set_hidden(0);
        $this->assertSame('done next:2027-03-22', $this->short($this->plan($quiz, '2027-03-20 10:00')));
    }

    public function test_same_days_for_a_class(): void {
        $quiz = $this->quiz(['spaced_startmode' => 'date', 'spaced_startdate' => self::at('2027-03-01'), 'spaced_windowdays' => 2]);
        $this->assertSame('next:2027-03-01', $this->short($this->plan($quiz, '2027-02-20 10:00')));
        $this->attempt($quiz, self::at('2027-03-02 10:00'));
        // Two days after 1 March, not after the attempt.
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-02 11:00')));
        $this->assertSame('done missed next:2027-03-10', $this->short($this->plan($quiz, '2027-03-05 00:00')));
    }

    public function test_late_person_leaves_out_what_is_over(): void {
        $quiz = $this->quiz(['spaced_startmode' => 'date', 'spaced_startdate' => self::at('2027-03-01')]);
        $this->assertSame('skipped next:2027-03-03', $this->short($this->plan($quiz, '2027-03-08 10:00')));
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-08 10:00')));
    }

    public function test_counted_back_from_an_exam(): void {
        $quiz = $this->quiz(['spaced_preset' => 'exam', 'spaced_examdate' => self::at('2027-06-30')]);
        $plan = $this->plan($quiz, '2027-05-01 10:00');
        $zone = new \DateTimeZone('Europe/Zurich');
        $this->assertSame('next:2027-05-20', $this->short($plan));
        $forecast = $plan->forecast($zone, self::at('2027-05-01 10:00'));
        $this->assertSame(self::at('2027-06-28'), end($forecast));
        // The exam itself ends the last round at the latest.
        $this->assertSame(self::at('2027-06-30'), $plan->settings->fixed_closing(5));
    }

    public function test_deleted_attempt_opens_the_round_again(): void {
        // The observer waits for the end of the transaction, and a test that is rolled back never reaches it.
        $this->preventResetByRollback();
        $this->mock_clock_with_frozen(self::at('2027-03-08 09:00'));
        $quiz = $this->quiz(['spaced_windowdays' => 3]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $second = $this->attempt($quiz, self::at('2027-03-03 10:00'));
        $this->assertSame('done done next:2027-03-10', $this->short($this->plan($quiz, '2027-03-04 10:00')));
        $fresh = quiz_settings::create($quiz->id)->get_quiz();
        quiz_delete_attempt($second->get_attempt(), $fresh);
        $plan = $this->plan($quiz, '2027-03-08 10:00');
        $this->assertSame('done next:2027-03-03', $this->short($plan));
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-08 10:00')));
    }

    public function test_all_attempts_deleted_starts_again(): void {
        global $DB;
        $this->preventResetByRollback();
        $quiz = $this->quiz();
        $first = $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->plan($quiz, '2027-03-02 10:00');
        quiz_delete_attempt($first->get_attempt(), quiz_settings::create($quiz->id)->get_quiz());
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_plan'));
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_round'));
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-02 10:00')));
    }

    public function test_changed_settings_and_people_in_the_middle(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 3]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->plan($quiz, '2027-03-01 11:00');
        $this->assertSame(1, planner::count_active($quiz->id));
        $change = ['id' => $quiz->id, 'spaced_enabled' => 1, 'spaced_distances' => '5,5,5', 'spaced_windowdays' => 1];
        \quizaccess_spaced::save_settings((object)$change);
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-01 12:00')));
        \quizaccess_spaced::save_settings((object)($change + ['spaced_everybody' => 1]));
        // The new date has passed already. That is not the fault of the person: the round is open for a day.
        $plan = $this->plan($quiz, '2027-03-09 12:00');
        $this->assertSame('done next:2027-03-06', $this->short($plan));
        $this->assertSame(self::at('2027-03-10'), (int)$plan->next()->closes);
        $this->assertSame(4, $plan->settings->total());
    }

    public function test_switched_off_and_on(): void {
        global $DB;
        $quiz = $this->quiz(['spaced_windowdays' => 3]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->plan($quiz, '2027-03-01 11:00');
        \quizaccess_spaced::save_settings((object)['id' => $quiz->id, 'spaced_enabled' => 0]);
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-02 10:00')));
        \quizaccess_spaced::save_settings((object)[
            'id' => $quiz->id, 'spaced_enabled' => 1, 'spaced_distances' => '2,7', 'spaced_windowdays' => 3,
        ]);
        $DB->set_field('quizaccess_spaced', 'timechanged', self::at('2027-05-01 10:00'));
        // The days count from the day it came back. No round was missed in between.
        $this->assertSame('done next:2027-05-03', $this->short($this->plan($quiz, '2027-05-01 11:00')));
    }

    public function test_rule_comes_to_a_quiz_with_old_attempts(): void {
        global $DB;
        $quiz = $this->quiz(['spaced_enabled' => 0]);
        $this->attempt($quiz, self::at('2027-01-10 10:00'));
        $this->attempt($quiz, self::at('2027-01-20 10:00'));
        \quizaccess_spaced::save_settings((object)[
            'id' => $quiz->id, 'spaced_enabled' => 1, 'spaced_distances' => '2,7',
            'spaced_windowdays' => 3, 'spaced_adapt' => 'off',
        ]);
        $DB->set_field('quizaccess_spaced', 'timechanged', self::at('2027-03-01 10:00'));
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-01 11:00')));
    }

    public function test_task_keeps_plans_of_people_who_do_not_look(): void {
        global $DB;
        $late = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $personal = $this->quiz(['spaced_windowdays' => 3]);
        $class = $this->quiz([
            'spaced_startmode' => 'date', 'spaced_startdate' => self::at('2027-03-01'), 'spaced_windowdays' => 2,
        ]);
        $this->attempt($personal, self::at('2027-03-01 10:00'));
        (new sweep(self::at('2027-03-01 10:10')))->run();
        $this->assertSame(1, $DB->count_records('quizaccess_spaced_plan', ['quizid' => $personal->id]));
        $this->assertEqualsCanonicalizing(
            [$this->student->id, $late->id],
            $DB->get_fieldset('quizaccess_spaced_plan', 'userid', ['quizid' => $class->id]),
        );
        (new sweep(self::at('2027-03-06 00:10')))->run();
        $this->assertSame(1, $DB->count_records_sql(
            "SELECT COUNT(1) FROM {quizaccess_spaced_round} r JOIN {quizaccess_spaced_plan} p ON p.id = r.planid
              WHERE p.quizid = ? AND r.state = 'missed'",
            [$personal->id],
        ));
    }

    public function test_deleted_quiz_takes_the_plans_along(): void {
        global $DB;
        $quiz = $this->quiz();
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->plan($quiz, '2027-03-01 11:00');
        quiz_delete_instance($quiz->id);
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_plan') + $DB->count_records('quizaccess_spaced_round'));
    }

    public function test_switched_on_after_the_attempts(): void {
        global $DB;
        $quiz = $this->quiz();
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        set_config('lastsync', self::at('2027-04-01'), 'quizaccess_spaced');
        (new sweep(self::at('2027-04-10 10:00')))->run();
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_plan'));

        // The teacher saves the quiz. Nobody has to open it for the plans to begin.
        $DB->set_field('quizaccess_spaced', 'timemodified', self::at('2027-04-10 10:05'));
        $DB->set_field('quizaccess_spaced', 'timechanged', self::at('2027-04-10 10:05'));
        (new sweep(self::at('2027-04-10 10:10')))->run();
        $this->assertSame(1, $DB->count_records('quizaccess_spaced_round', ['state' => 'next']));
        $this->assertSame(0, (new sweep(self::at('2027-04-10 10:20')))->run());
    }
}
