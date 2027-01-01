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
use quizaccess_spaced\hook\before_next_round_planned;
use quizaccess_spaced\local\plan;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\settings;
use quizaccess_spaced\local\verdict;
use quizaccess_spaced\output\rounds_page;
use quizaccess_spaced\tests\spaced_testcase;

/**
 * Adapting, rewards, the extra attempt and the pause.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced\local\rhythm::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced\local\engine::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quizaccess_spaced\local\planner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(before_next_round_planned::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(rounds_page::class)]
final class rhythm_test extends spaced_testcase {
    /**
     * Result of a round and the day of the next one, eight days as planned.
     *
     * @return array
     */
    public static function results(): array {
        return [
            'strong, gentle' => ['gentle', 2, '2027-03-11'],
            'middle' => ['gentle', 1, '2027-03-09'],
            'weak, gentle' => ['gentle', 0, '2027-03-07'],
            'strong, clear' => ['strong', 2, '2027-03-13'],
            'weak, clear' => ['strong', 0, '2027-03-05'],
            'weak, off' => ['off', 0, '2027-03-09'],
        ];
    }

    /**
     * A result moves the next round.
     *
     * @param string $adapt
     * @param int $right
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('results')]
    public function test_result_moves_the_next_round(string $adapt, int $right, string $expected): void {
        $quiz = $this->quiz(['spaced_distances' => '8', 'spaced_adapt' => $adapt]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'), $right);
        $this->assertSame("done next:$expected", $this->short($this->plan($quiz, '2027-03-01 11:00')));
    }

    public function test_next_date_does_not_tell_a_hidden_result(): void {
        global $DB;
        $dates = [];
        foreach ([0, 2] as $right) {
            foreach (['review', 'gradebook'] as $hidden) {
                $quiz = $this->quiz(['spaced_distances' => '8', 'spaced_adapt' => 'strong']);
                $this->attempt($quiz, self::at('2027-03-01 10:00'), $right);
                // Afterwards, because the quiz shows its grade item again each time it grades.
                if ($hidden === 'review') {
                    $DB->set_field('quiz', 'reviewmarks', 0, ['id' => $quiz->id]);
                } else {
                    $item = ['itemmodule' => 'quiz', 'iteminstance' => $quiz->id, 'courseid' => $quiz->course];
                    \grade_item::fetch($item)->set_hidden(1);
                }
                $plan = $this->plan($quiz, '2027-03-01 11:00');
                $dates[] = $this->short($plan) . $plan->next()->pace;
            }
        }
        $this->assertSame(['done next:2027-03-09100'], array_values(array_unique($dates)));
    }

    public function test_result_that_comes_later(): void {
        global $DB;
        $quiz = $this->quiz(['spaced_distances' => '8', 'spaced_adapt' => 'strong']);
        $id = $this->attempt($quiz, self::at('2027-03-01 10:00'), 0)->get_attemptid();
        $DB->set_field('quiz_attempts', 'sumgrades', null, ['id' => $id]);
        $this->assertSame('done next:2027-03-09', $this->short($this->plan($quiz, '2027-03-01 11:00')));
        $DB->set_field('quiz_attempts', 'sumgrades', 0, ['id' => $id]);
        $plan = $this->plan($quiz, '2027-03-02 11:00');
        $this->assertSame('done next:2027-03-05', $this->short($plan));
        // Decided once. A changed mark does not move the date a second time.
        $DB->set_field('quiz_attempts', 'sumgrades', 2, ['id' => $id]);
        $this->assertSame('done next:2027-03-05', $this->short($this->plan($quiz, '2027-03-03 11:00')));
    }

    public function test_missed_round_brings_the_next_one_closer(): void {
        $quiz = $this->quiz(['spaced_distances' => '2,8', 'spaced_windowdays' => 1, 'spaced_missed' => 'sooner']);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->assertSame('done missed next:2027-03-07', $this->short($this->plan($quiz, '2027-03-05 10:00')));
    }

    /**
     * Runs of rounds and what they earn with a milestone after two.
     *
     * @return array
     */
    public static function runs(): array {
        return [
            'earned before' => ['done done missed next', 'go', 'done done forgiven next', 0, 2],
            'earned after' => ['done missed done next', 'go', 'done forgiven done next', 0, 2],
            'only the latest' => ['missed missed done done next', 'go', 'missed forgiven done done next', 0, 2],
            'one each' => ['done done missed missed next', 'go', 'done done forgiven missed next', 0, 2],
            'kept' => ['done done done next', 'go', 'done done done next', 1, 1],
            'counts' => ['done missed done next', 'counts', 'done missed done next', 0, 1],
            'not earned twice' => ['done done missed missed done next', 'counts', 'done done forgiven missed done next', 0, 2],
            'left out' => ['skipped done done next', 'go', 'skipped done done next', 1, 2],
        ];
    }

    /**
     * Forgiveness follows from the rounds alone, and working it out twice gives the same.
     *
     * @param string $before
     * @param string $missed
     * @param string $after
     * @param int $left
     * @param int $togo
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('runs')]
    public function test_runs(string $before, string $missed, string $after, int $left, int $togo): void {
        $settings = settings::from_values(['distances' => '1,1,1,1,1,1', 'milestone' => 2, 'missed' => $missed]);
        $rounds = array_map(fn($state) => (object)['state' => $state], explode(' ', $before));
        for ($i = 0; $i < 2; $i++) {
            $rhythm = \quizaccess_spaced\local\rhythm::of($rounds, $settings);
            $this->assertSame($after, implode(' ', array_column($rounds, 'state')));
            $this->assertSame([$left, $togo], [$rhythm->forgive, $rhythm->togo]);
        }
    }

    public function test_extra_attempt_opens_once(): void {
        $quiz = $this->quiz(['spaced_distances' => '2,7,7', 'spaced_milestone' => 2, 'spaced_reward' => 'extra', 'attempts' => 5]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->assertNotEmpty($this->reasons($quiz, self::at('2027-03-02 10:00')));
        $this->attempt($quiz, self::at('2027-03-03 10:00'));
        $this->assertTrue($this->plan($quiz, '2027-03-04 10:00')->verdict(self::at('2027-03-04 10:00'))->extra);
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-04 10:00')));
        // Used as soon as it is started. A second window finds the gate closed again.
        $this->start($quiz, self::at('2027-03-04 10:00'));
        $plan = $this->plan($quiz, '2027-03-04 10:05');
        $this->assertSame(verdict::WAIT, $plan->verdict(self::at('2027-03-04 10:05'))->state);
        $this->assertSame('done done next:2027-03-10', $this->short($plan));
    }

    public function test_extra_attempts_need_room_in_the_limit(): void {
        $settings = fn(string $reward) => settings::from_values(['distances' => '1,1,1,1', 'milestone' => 2, 'reward' => $reward]);
        $this->assertSame(5, $settings('forgive')->attempts_needed());
        $this->assertSame(7, $settings('both')->attempts_needed());
    }

    public function test_pause_moves_a_personal_plan(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 3, 'spaced_pauses' => 1]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $fresh = quiz_settings::create($quiz->id, $this->student->id)->get_quiz();
        $this->assertTrue(planner::pause($fresh, $this->student, self::at('2027-03-02 10:00')));
        $this->assertFalse(planner::pause($fresh, $this->student, self::at('2027-03-02 10:01')));
        // Two weeks later nothing was missed, and the gate says why it is closed.
        $this->assertStringContainsString('paused', $this->reasons($quiz, self::at('2027-03-16 09:00'))[0]);
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-16 09:00')));
        $this->assertTrue(planner::resume($fresh, $this->student, self::at('2027-03-16 09:00')));
        $plan = $this->plan($quiz, '2027-03-16 09:05');
        $this->assertSame('done next:2027-03-17', $this->short($plan));
        $this->assertSame(self::at('2027-03-20'), (int)$plan->next()->closes);
        $this->assertFalse(planner::resume($fresh, $this->student, self::at('2027-03-16 09:10')));
        $this->assertFalse(planner::pause($fresh, $this->student, self::at('2027-03-16 09:10')), 'No pause is left.');
    }

    public function test_pause_by_mistake_costs_nothing(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 3, 'spaced_pauses' => 1]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $fresh = quiz_settings::create($quiz->id, $this->student->id)->get_quiz();
        $this->assertTrue(planner::pause($fresh, $this->student, self::at('2027-03-02 10:00')));
        $this->assertTrue(planner::resume($fresh, $this->student, self::at('2027-03-02 10:01')));
        $plan = $this->plan($quiz, '2027-03-02 10:02');
        $this->assertSame('done next:2027-03-03', $this->short($plan));
        $this->assertSame(self::at('2027-03-06'), (int)$plan->next()->closes);
        // The pause is still there. Over midnight it counts, even if it was short.
        $this->assertTrue(planner::pause($fresh, $this->student, self::at('2027-03-02 23:55')));
        $this->assertTrue(planner::resume($fresh, $this->student, self::at('2027-03-03 00:05')));
        $this->assertSame('done next:2027-03-04', $this->short($this->plan($quiz, '2027-03-03 00:06')));
        $this->assertFalse(planner::pause($fresh, $this->student, self::at('2027-03-03 10:00')));
    }

    public function test_pause_leaves_out_days_of_a_class(): void {
        $quiz = $this->quiz([
            'spaced_startmode' => 'date', 'spaced_startdate' => self::at('2027-03-01'),
            'spaced_windowdays' => 2, 'spaced_pauses' => 2,
        ]);
        $fresh = quiz_settings::create($quiz->id, $this->student->id)->get_quiz();
        $this->assertTrue(planner::pause($fresh, $this->student, self::at('2027-02-28 10:00')));
        $this->assertTrue(planner::resume($fresh, $this->student, self::at('2027-03-07 10:00')));
        $this->assertSame('skipped skipped next:2027-03-10', $this->short($this->plan($quiz, '2027-03-07 10:00')));
    }

    public function test_no_pause_in_the_middle_of_an_attempt(): void {
        $quiz = $this->quiz(['spaced_pauses' => 2]);
        $this->start($quiz, self::at('2027-03-01 10:00'));
        $fresh = quiz_settings::create($quiz->id, $this->student->id)->get_quiz();
        $this->assertFalse(planner::pause($fresh, $this->student, self::at('2027-03-01 10:05')));
    }

    public function test_another_plugin_chooses_the_day(): void {
        $seen = [];
        $this->redirectHook(before_next_round_planned::class, function (before_next_round_planned $hook) use (&$seen): void {
            $seen = [$hook->number, $hook->fraction, $hook->get_days()];
            $hook->set_days(4);
        });
        $quiz = $this->quiz(['spaced_distances' => '8']);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $this->assertSame('done next:2027-03-05', $this->short($this->plan($quiz, '2027-03-01 11:00')));
        $this->assertSame([2, 1.0, 8], $seen);
    }

    public function test_page_shows_rounds_and_pause(): void {
        global $PAGE;
        $quiz = $this->quiz([
            'spaced_distances' => '2,7,7', 'spaced_milestone' => 2, 'spaced_pauses' => 2, 'spaced_windowdays' => 3,
        ]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $now = self::at('2027-03-03 10:00');
        $output = $PAGE->get_renderer('core');
        $page = new rounds_page($this->plan($quiz, $now), $now, new \DateTimeZone('Europe/Zurich'), $quiz->cmid);
        $data = $page->export_for_template($output);
        $this->assertSame(['Done', 'Open now', 'Ahead', 'Ahead'], array_column($data['rows'], 'state'));
        $this->assertSame('about Wednesday, 10 March 2027', $data['rows'][2]['date']);
        $this->assertSame('pause', $data['pause']['action']);
        $this->assertContains('Rounds in time until one missed round is forgiven: 1', $data['earned']);
        $html = $output->render_from_template('quizaccess_spaced/rounds', $data);
        $this->assertStringContainsString('name="sesskey"', $html);
    }
}
