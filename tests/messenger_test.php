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
use quizaccess_spaced\local\calendar;
use quizaccess_spaced\local\messenger;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\sweep;
use quizaccess_spaced\output\overview_page;
use quizaccess_spaced\tests\spaced_testcase;

/**
 * Messages, calendar entries and the overview.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(messenger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(calendar::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(overview_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(planner::class)]
final class messenger_test extends spaced_testcase {
    /**
     * Let both tasks run and collect what was sent.
     *
     * @param string $time
     * @return \stdClass[]
     */
    private function messages(string $time): array {
        (new sweep(self::at($time)))->run();
        $sink = $this->redirectMessages();
        (new messenger(self::at($time)))->run();
        $messages = $sink->get_messages();
        $sink->close();
        return $messages;
    }

    /**
     * Days of the calendar entries of the student.
     *
     * @return string[]
     */
    private function days(): array {
        global $DB;
        $events = $DB->get_records('event', ['component' => 'quizaccess_spaced', 'userid' => $this->student->id], 'timestart');
        $day = fn($event) => userdate($event->timestart, '%Y-%m-%d', 99, false);
        return array_values(array_map(fn($event) => $event->name . ' ' . $day($event), $events));
    }

    public function test_one_message_when_it_opens_and_one_before_it_closes(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 3]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->assertCount(0, $this->messages('2027-03-02 12:00'));
        $this->assertCount(0, $this->messages('2027-03-03 00:10'), 'Nobody is woken up.');
        $messages = $this->messages('2027-03-03 07:05');
        $this->assertCount(1, $messages);
        $this->assertSame('A round is open: Ohm & Kirchhoff', $messages[0]->subject);
        $this->assertStringContainsString(
            'Round 2 of "Ohm & Kirchhoff" (Circuits A & B) is open. You have time until Friday, 5 March 2027.',
            $messages[0]->fullmessage,
        );
        $this->assertStringContainsString('Ohm &amp; Kirchhoff', $messages[0]->fullmessagehtml);
        $this->assertStringNotContainsString('&amp;amp;', $messages[0]->fullmessagehtml);
        $this->assertCount(0, $this->messages('2027-03-03 07:15'));
        $this->assertCount(0, $this->messages('2027-03-04 12:00'));
        $messages = $this->messages('2027-03-05 07:05');
        $this->assertCount(1, $messages);
        $this->assertSame('Last day for a round: Ohm & Kirchhoff', $messages[0]->subject);
        $this->assertCount(0, $this->messages('2027-03-05 12:00'));
    }

    public function test_done_round_is_not_mentioned(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 3]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->assertCount(1, $this->messages('2027-03-03 08:00'));
        $this->attempt($quiz, self::at('2027-03-03 10:00'));
        $this->assertCount(0, $this->messages('2027-03-05 08:00'));
    }

    public function test_several_quizzes_in_one_message(): void {
        foreach (['Ohm & Kirchhoff', 'p<0.05'] as $name) {
            $this->attempt($this->quiz(['name' => $name]), self::at('2027-03-01 10:00'));
        }
        $messages = $this->messages('2027-03-03 08:00');
        $this->assertCount(1, $messages);
        $this->assertSame('Quiz rounds for you: 2', $messages[0]->subject);
        $this->assertStringContainsString('/overview.php', $messages[0]->contexturl);
        $this->assertStringNotContainsString('<0.05', $messages[0]->fullmessagehtml);
    }

    public function test_cron_stands_still_for_two_days(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 4]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->assertCount(0, $this->messages('2027-03-02 12:00'));
        // Cron is back in the middle of round 2: one message about it, and not one for each day.
        $messages = $this->messages('2027-03-05 09:00');
        $this->assertCount(1, $messages);
        $this->assertSame('A round is open: Ohm & Kirchhoff', $messages[0]->subject);
        $this->assertCount(0, $this->messages('2027-03-05 09:10'));
    }

    public function test_morning_of_the_person(): void {
        global $DB;
        $DB->set_field('user', 'timezone', 'America/New_York', ['id' => $this->student->id]);
        $this->student = $DB->get_record('user', ['id' => $this->student->id]);
        $this->attempt($this->quiz(), self::at('2027-03-01 15:00'));
        $this->assertCount(0, $this->messages('2027-03-03 12:00'));
        $this->assertCount(1, $this->messages('2027-03-03 13:05'));
    }

    /**
     * Reasons not to write.
     *
     * @return array
     */
    public static function silences(): array {
        return [
            'hidden quiz' => ['hidden'],
            'hidden course' => ['course'],
            'suspended in the course' => ['suspended'],
            'paused' => ['paused'],
            'switched off for the quiz' => ['messages'],
            'rule off' => ['off'],
            'quiz closed' => ['closed'],
        ];
    }

    /**
     * Nobody hears of a round that cannot be started.
     *
     * @param string $why
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('silences')]
    public function test_silence(string $why): void {
        global $DB;
        $quiz = $this->quiz(['spaced_pauses' => 1]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        (new sweep(self::at('2027-03-01 11:00')))->run();
        match ($why) {
            'hidden' => set_coursemodule_visible($quiz->cmid, 0),
            'course' => course_change_visibility($this->course->id, false),
            'suspended' => $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->student->id]),
            'paused' => planner::pause(quiz_settings::create($quiz->id)->get_quiz(), $this->student, self::at('2027-03-02 10:00')),
            'messages' => $DB->set_field('quizaccess_spaced', 'messages', 0),
            'off' => $DB->set_field('quizaccess_spaced', 'enabled', 0),
            'closed' => $DB->set_field('quiz', 'timeclose', self::at('2027-03-02 10:00')),
        };
        $this->assertCount(0, $this->messages('2027-03-03 08:00'));
    }

    public function test_calendar_follows_the_plan(): void {
        global $DB;
        $quiz = $this->quiz(['spaced_pauses' => 1]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $run = function (string $time): void {
            (new sweep(self::at($time)))->run();
            calendar::update();
        };
        $run('2027-03-01 11:00');
        $this->assertSame(['Ohm & Kirchhoff: round 2 2027-03-03'], $this->days());
        $run('2027-03-01 11:10');
        $this->assertCount(1, $this->days());

        $fresh = quiz_settings::create($quiz->id)->get_quiz();
        planner::pause($fresh, $this->student, self::at('2027-03-02 10:00'));
        $run('2027-03-02 10:10');
        $this->assertSame([], $this->days());
        planner::resume($fresh, $this->student, self::at('2027-03-05 09:00'));
        $run('2027-03-05 09:10');
        $this->assertSame(['Ohm & Kirchhoff: round 2 2027-03-06'], $this->days());

        $DB->set_field('quizaccess_spaced_round', 'opens', self::at('2027-03-08'), ['state' => 'next']);
        calendar::update();
        $this->assertSame(['Ohm & Kirchhoff: round 2 2027-03-08'], $this->days());

        quiz_delete_instance($quiz->id);
        calendar::update();
        $this->assertSame([], $this->days());
    }

    public function test_calendar_leaves_other_entries_alone(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        \calendar_event::create((object)[
            'name' => 'Laboratory', 'eventtype' => 'user', 'userid' => $this->student->id, 'timestart' => time(),
        ], false);
        $this->attempt($this->quiz(), self::at('2027-03-01 10:00'));
        (new sweep(self::at('2027-03-01 11:00')))->run();
        calendar::update();
        $this->assertSame(1, calendar::remove(true));
        $this->assertSame(['Laboratory'], $DB->get_fieldset('event', 'name', []));
    }

    public function test_overview_sorts_and_hides(): void {
        global $PAGE;
        $open = $this->quiz(['name' => 'Open & late', 'spaced_distances' => '1,5']);
        $coming = $this->quiz(['name' => 'Coming', 'spaced_distances' => '9']);
        $hidden = $this->quiz(['name' => 'Hidden']);
        foreach ([$open, $coming, $hidden] as $quiz) {
            $this->attempt($quiz, self::at('2027-03-01 10:00'));
        }
        (new sweep(self::at('2027-03-01 11:00')))->run();
        set_coursemodule_visible($hidden->cmid, 0);
        $this->setUser($this->student);
        $output = $PAGE->get_renderer('core');
        $data = (new overview_page($this->student, self::at('2027-03-03 10:00')))->export_for_template($output);
        $this->assertSame(['Open now', 'Next'], array_column($data['groups'], 'title'));
        $this->assertSame('Open & late', $data['groups'][0]['cards'][0]['name']);
        $html = $output->render_from_template('quizaccess_spaced/overview', $data);
        $this->assertStringContainsString('Open &amp; late', $html);
        $this->assertStringNotContainsString('Hidden', $html);

        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->assertTrue((new overview_page($other, self::at('2027-03-03 10:00')))->export_for_template($output)['isempty']);
    }

    public function test_results_only_while_they_may_be_seen(): void {
        global $DB;
        $quiz = $this->quiz();
        $this->attempt($quiz, self::at('2027-03-01 10:00'), 1);
        $read = function () use ($quiz): array {
            $fresh = quiz_settings::create($quiz->id, $this->student->id)->get_quiz();
            return planner::results($fresh, $this->student->id, $this->plan($quiz, '2027-03-01 11:00'));
        };
        $this->assertSame([1 => 0.5], $read());
        $DB->set_field('quiz', 'reviewmarks', 0, ['id' => $quiz->id]);
        $this->assertSame([], $read());
    }
}
