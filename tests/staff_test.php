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

use core_reportbuilder\system_report_factory;
use mod_quiz\quiz_settings;
use quizaccess_spaced\local\calendar;
use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\messenger;
use quizaccess_spaced\local\people;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\preset;
use quizaccess_spaced\local\retention;
use quizaccess_spaced\local\sweep;
use quizaccess_spaced\output\staff_page;
use quizaccess_spaced\reportbuilder\local\systemreports\participants;
use quizaccess_spaced\tests\spaced_testcase;

/**
 * The page for staff: groups, exemptions, opening early, results by question, plans of the site.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(participants::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(exemption::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(people::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(retention::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(staff_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(planner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(preset::class)]
final class staff_test extends spaced_testcase {
    /**
     * The quiz as the access rules see it.
     *
     * @param \stdClass $quiz
     * @return \stdClass
     */
    private function fresh(\stdClass $quiz): \stdClass {
        return quiz_settings::create($quiz->id)->get_quiz();
    }

    /**
     * The table of people as the current person gets it.
     *
     * @param \stdClass $quiz
     * @param int $group
     * @return string
     */
    private function table(\stdClass $quiz, int $group = 0): string {
        global $PAGE;
        $context = \context_module::instance($quiz->cmid);
        $PAGE->set_url('/mod/quiz/accessrule/spaced/report.php', ['id' => $quiz->cmid]);
        $PAGE->set_context($context);
        return system_report_factory::create(participants::class, $context, '', '', 0, ['group' => $group])->output();
    }

    public function test_separate_groups(): void {
        $generator = $this->getDataGenerator();
        $quiz = $this->quiz(['groupmode' => SEPARATEGROUPS]);
        $other = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Noah', 'lastname' => 'Frei']);
        $teacher = $generator->create_and_enrol($this->course, 'teacher');
        $stranger = $generator->create_and_enrol($this->course, 'teacher');
        $mine = $generator->create_group(['courseid' => $this->course->id]);
        $theirs = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($mine, $this->student);
        groups_add_member($mine, $teacher);
        groups_add_member($theirs, $other);
        $cm = get_coursemodule_from_id('quiz', $quiz->cmid);

        $this->setUser($teacher);
        $html = $this->table($quiz);
        $this->assertStringContainsString('Mira Brandt', $html);
        $this->assertStringNotContainsString('Noah Frei', $html);
        $this->assertStringNotContainsString('Noah Frei', $this->table($quiz, $theirs->id), 'A group from the address is checked.');
        $this->assertTrue(people::can_see($cm, $this->student->id));
        $this->assertFalse(people::can_see($cm, $other->id));

        $this->setUser($stranger);
        $this->assertSame([], people::groups($cm));
        $this->assertStringNotContainsString('Mira Brandt', $this->table($quiz));
        $this->assertFalse(people::can_see($cm, $this->student->id));
        $this->assertSame([], retention::by_question($cm));

        $this->setAdminUser();
        $html = $this->table($quiz);
        $this->assertStringContainsString('Mira Brandt', $html);
        $this->assertStringContainsString('Noah Frei', $html);
    }

    public function test_students_get_no_table(): void {
        $quiz = $this->quiz();
        $this->setUser($this->student);
        $this->expectException(\core_reportbuilder\exception\report_access_exception::class);
        $this->table($quiz);
    }

    public function test_exempt_person(): void {
        global $DB;
        $quiz = $this->quiz(['spaced_windowdays' => 2]);
        $context = \context_module::instance($quiz->cmid);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        (new sweep(self::at('2027-03-01 11:00')))->run();
        $this->assertCount(1, $this->reasons($quiz, self::at('2027-03-02 10:00')));

        $events = $this->redirectEvents();
        $reason = 'Exchange term <b>';
        exemption::add($this->fresh($quiz), $context, $this->student->id, 0, $reason, self::at('2027-03-02 10:00'));
        exemption::add($this->fresh($quiz), $context, $this->student->id, 0, 'Twice', self::at('2027-03-02 10:00'));
        $this->assertCount(1, $events->get_events());
        $this->assertStringNotContainsString('Exchange', json_encode($events->get_events()[0]->get_data()));
        $events->close();
        $this->assertSame(1, $DB->count_records(exemption::TABLE));
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-02 10:00')));

        calendar::update();
        $this->assertSame(0, $DB->count_records('event', ['component' => 'quizaccess_spaced']));
        $sink = $this->redirectMessages();
        (new sweep(self::at('2027-03-08 10:00')))->run();
        (new messenger(self::at('2027-03-03 10:00')))->run();
        $this->assertSame(0, $sink->count());
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_round', ['state' => 'missed']));

        exemption::remove($this->fresh($quiz), $context, $DB->get_record(exemption::TABLE, []), self::at('2027-03-08 10:00'));
        $this->assertSame('done next:2027-03-09', $this->short($this->plan($quiz, '2027-03-08 10:00')));
        $this->assertCount(1, $this->reasons($quiz, self::at('2027-03-08 10:00')));
    }

    public function test_exempt_group(): void {
        $quiz = $this->quiz();
        $context = \context_module::instance($quiz->cmid);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        exemption::add($this->fresh($quiz), $context, 0, $group->id, 'Repeat the year', self::at('2027-03-01 12:00'));
        $this->assertCount(1, $this->reasons($quiz, self::at('2027-03-02 10:00')));
        groups_add_member($group, $this->student);
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-02 10:00')));
    }

    public function test_open_now(): void {
        $quiz = $this->quiz(['spaced_windowdays' => 2]);
        $context = \context_module::instance($quiz->cmid);
        $this->attempt($quiz, self::at('2027-03-01 10:00'));
        $closes = $this->plan($quiz, '2027-03-01 11:00')->next()->closes;
        $events = $this->redirectEvents();
        $this->assertTrue(planner::open_now($this->fresh($quiz), $context, $this->student, self::at('2027-03-02 09:00')));
        $this->assertFalse(planner::open_now($this->fresh($quiz), $context, $this->student, self::at('2027-03-02 09:01')));
        $this->assertCount(1, $events->get_events());
        $this->assertSame([], $this->reasons($quiz, self::at('2027-03-02 09:05')));
        $this->assertEquals($closes, $this->plan($quiz, '2027-03-02 09:05')->next()->closes);
        $this->attempt($quiz, self::at('2027-03-02 10:00'));
        $this->assertSame('done done next:2027-03-09', $this->short($this->plan($quiz, '2027-03-02 11:00')));
    }

    public function test_results_by_question(): void {
        $quiz = $this->quiz();
        $cm = get_coursemodule_from_id('quiz', $quiz->cmid);
        $this->assertSame([], retention::by_question($cm));
        $this->attempt($quiz, self::at('2027-03-01 10:00'), 1);
        (new sweep(self::at('2027-03-01 11:00')))->run();
        $this->attempt($quiz, self::at('2027-03-03 10:00'), 2);
        (new sweep(self::at('2027-03-03 11:00')))->run();
        $questions = array_column(retention::by_question($cm), 'rounds', 'name');
        $this->assertSame([1 => 1.0, 2 => 1.0], array_map(fn($round) => $round['average'], $questions['Voltage']));
        $this->assertSame([1 => 0.0, 2 => 1.0], array_map(fn($round) => $round['average'], $questions['Current']));
        $this->assertSame(1, $questions['Current'][2]['answers']);
    }

    public function test_page_below_the_table(): void {
        global $PAGE;
        $quiz = $this->quiz();
        $context = \context_module::instance($quiz->cmid);
        $cm = get_fast_modinfo($this->course)->get_cm($quiz->cmid);
        $this->attempt($quiz, self::at('2027-03-01 10:00'), 1);
        (new sweep(self::at('2027-03-01 11:00')))->run();
        exemption::add($this->fresh($quiz), $context, $this->student->id, 0, 'p<0.05 & more', self::at('2027-03-01 12:00'));
        $output = $PAGE->get_renderer('core');
        $data = (new staff_page($cm, $context, 0))->export_for_template($output);
        $html = $output->render_from_template('quizaccess_spaced/staff', $data);
        $this->assertStringContainsString('p&lt;0.05 &amp; more', $html);
        $this->assertStringContainsString('unexempt', $html);
        $this->assertStringContainsString('Voltage', $html);

        // Somebody without the right to see results gets no averages either.
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $roleid = $GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/quiz:viewreports', CAP_PROHIBIT, $roleid, $context);
        assign_capability('quizaccess/spaced:exempt', CAP_PROHIBIT, $roleid, $context);
        $this->setUser($teacher);
        $data = (new staff_page($cm, $context, 0))->export_for_template($output);
        $html = $output->render_from_template('quizaccess_spaced/staff', $data);
        $this->assertStringNotContainsString('Voltage', $html);
        $this->assertStringNotContainsString('unexempt', $html);
    }

    public function test_plans_of_the_site(): void {
        set_config('plans', "Weekly & short | 7, 7, 7 | 3\nbroken line\n\nDaily | 1,1 | 0", 'quizaccess_spaced');
        $menu = preset::menu();
        $key = array_search('Weekly &amp; short', $menu, true);
        $this->assertStringStartsWith('site', $key);
        $this->assertContains('Daily', $menu);
        $this->assertNotContains('broken line', $menu);
        $quiz = $this->quiz(['spaced_preset' => $key]);
        $this->assertSame('7,7,7', $this->fresh($quiz)->spaced_distances);
        $this->assertSame($key, $this->fresh($quiz)->spaced_preset);

        set_config('plans', '', 'quizaccess_spaced');
        $this->assertSame(preset::OWN, $this->fresh($quiz)->spaced_preset);
        $this->assertSame('7,7,7', $this->fresh($quiz)->spaced_distances);
    }

    public function test_lines_of_the_site_setting(): void {
        $setting = new \quizaccess_spaced\local\admin_setting_plans('quizaccess_spaced/plans', 'x', 'y', '', PARAM_TEXT);
        $this->assertTrue($setting->validate("Weekly | 7, 7 | 3\n"));
        $this->assertTrue($setting->validate(''));
        foreach (['Weekly', 'Weekly | x | 3', ' | 7 | 3', 'Weekly | 7 | -1', 'Weekly | 7 | 3 | 4'] as $line) {
            $this->assertIsString($setting->validate($line), $line);
        }
    }
}
