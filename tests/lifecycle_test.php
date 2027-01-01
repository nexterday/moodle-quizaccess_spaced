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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_quiz\quiz_settings;
use quizaccess_spaced\local\calendar;
use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\messenger;
use quizaccess_spaced\local\sweep;
use quizaccess_spaced\privacy\provider;
use quizaccess_spaced\tests\spaced_testcase;

/**
 * What happens to the rounds when quizzes, courses, groups and people come and go.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_quizaccess_spaced_subplugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_quizaccess_spaced_subplugin::class)]
final class lifecycle_test extends spaced_testcase {
    /**
     * A quiz with a round done, one waiting, a calendar entry and two exemptions.
     *
     * @param array $settings
     * @return \stdClass
     */
    private function full_quiz(array $settings = []): \stdClass {
        $quiz = $this->quiz($settings);
        $this->attempt($quiz, self::at('2027-03-01 10:00'), 1);
        (new sweep(self::at('2027-03-01 11:00')))->run();
        calendar::update();
        $context = \context_module::instance($quiz->cmid);
        $record = quiz_settings::create($quiz->id)->get_quiz();
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => 'Monday']);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        exemption::add($record, $context, $other->id, 0, 'Exchange & term', self::at('2027-03-01 12:00'));
        exemption::add($record, $context, 0, $group->id, 'Repeats the year', self::at('2027-03-01 12:00'));
        return $quiz;
    }

    /**
     * Back the course up and restore it as a new one.
     *
     * @param bool $users
     * @param \Closure|null $edit gets the text of quiz.xml and returns the changed one
     * @return \stdClass the new quiz
     */
    private function copy_course(bool $users, ?\Closure $edit = null): \stdClass {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
        );
        $backup->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $backup->get_plan()->get_setting('users')->set_value($users);
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();
        if ($edit) {
            $file = glob(make_backup_temp_directory($id) . '/activities/quiz_*/quiz.xml')[0];
            file_put_contents($file, $edit(file_get_contents($file)));
        }
        $target = \restore_dbops::create_new_course('Copy', 'COPY', $this->course->category);
        $restore = new \restore_controller(
            $id,
            $target,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE,
        );
        $restore->get_plan()->get_setting('users')->set_value($users);
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        return $DB->get_record('quiz', ['course' => $target], '*', MUST_EXIST);
    }

    public function test_backup_with_people(): void {
        global $DB;
        $quiz = $this->full_quiz(['spaced_windowdays' => 3, 'spaced_calendar' => 0]);
        $new = $this->copy_course(true);
        $this->assertSame('2,7', quiz_settings::create($new->id)->get_quiz()->spaced_distances);
        $this->assertEquals(0, $DB->get_field('quizaccess_spaced', 'calendar', ['quizid' => $new->id]));
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($new, '2027-03-01 12:00')));
        $round = $this->plan($new, '2027-03-01 12:00')->rounds[0];
        $this->assertSame($new->id, $DB->get_field('quiz_attempts', 'quiz', ['id' => $round->attemptid]));
        $exemptions = $DB->get_records(exemption::TABLE, ['quizid' => $new->id], 'id');
        $this->assertSame(['Exchange & term', 'Repeats the year'], array_column($exemptions, 'reason'));
        $this->assertSame(
            $this->course->id === $new->course ? '' : $new->course,
            $DB->get_field('groups', 'courseid', ['id' => end($exemptions)->groupid]),
        );
        $this->assertSame('done next:2027-03-03', $this->short($this->plan($quiz, '2027-03-01 12:00')));
    }

    public function test_backup_without_people(): void {
        global $DB;
        $this->full_quiz();
        $new = $this->copy_course(false);
        $this->assertSame('2,7', quiz_settings::create($new->id)->get_quiz()->spaced_distances);
        $this->assertFalse($DB->record_exists('quizaccess_spaced_plan', ['quizid' => $new->id]));
        $this->assertFalse($DB->record_exists(exemption::TABLE, ['quizid' => $new->id]));
    }

    public function test_edited_backup(): void {
        global $DB;
        $this->full_quiz();
        $new = $this->copy_course(true, fn($xml) => strtr($xml, [
            '<adapt>off</adapt>' => '<adapt>wild</adapt>',
            '<windowdays>0</windowdays>' => '<windowdays>-5</windowdays>',
            '<number>2</number>' => '<number>1</number>',
            '<reason>Exchange &amp; term</reason>' => '<reason>&lt;script&gt;alert(1)&lt;/script&gt;</reason>',
        ]));
        $quiz = quiz_settings::create($new->id)->get_quiz();
        $this->assertSame('off', $quiz->spaced_adapt);
        $this->assertEquals(0, $quiz->spaced_windowdays);
        $this->assertSame(1, $DB->count_records_sql(
            'SELECT COUNT(1)
               FROM {quizaccess_spaced_round} r
               JOIN {quizaccess_spaced_plan} p ON p.id = r.planid
              WHERE p.quizid = ?',
            [$new->id],
        ));
        $reasons = implode(' ', $DB->get_fieldset(exemption::TABLE, 'reason', ['quizid' => $new->id]));
        $this->assertStringNotContainsString('<script', $reasons);
    }

    public function test_broken_days_in_a_backup(): void {
        $this->full_quiz();
        $new = $this->copy_course(true, fn($xml) => str_replace('<distances>2,7</distances>', '<distances>x</distances>', $xml));
        $this->assertSame([], $this->reasons($new, self::at('2027-03-01 12:00')));
    }

    public function test_no_messages_after_a_restore(): void {
        $this->full_quiz();
        $new = $this->copy_course(true);
        $GLOBALS['DB']->set_field('quizaccess_spaced', 'messages', 0, ['quizid' => $this->other_quiz($new->id)]);
        $GLOBALS['DB']->set_field('quizaccess_spaced_round', 'toldopen', 1, ['state' => 'next']);
        $sink = $this->redirectMessages();
        (new messenger(self::at('2027-03-04 10:00')))->run();
        $this->assertSame(0, $sink->count());
    }

    /**
     * The quiz that is not the given one.
     *
     * @param int $quizid
     * @return int
     */
    private function other_quiz(int $quizid): int {
        return (int)$GLOBALS['DB']->get_field_select('quiz', 'id', 'id <> ?', [$quizid]);
    }

    public function test_course_reset(): void {
        global $DB;
        $this->preventResetByRollback();
        $quiz = $this->full_quiz();
        $fixed = $this->quiz(['spaced_startmode' => 'date', 'spaced_startdate' => self::at('2027-03-01')]);
        $this->assertSame(1, $DB->count_records('event', ['component' => 'quizaccess_spaced']));
        $old = (int)$DB->get_field('course', 'startdate', ['id' => $this->course->id]);
        reset_course_userdata((object)[
            'id' => $this->course->id,
            'courseid' => $this->course->id,
            'reset_start_date' => $old + 7 * DAYSECS,
            'reset_start_date_old' => $old,
            'reset_end_date_old' => 0,
            'reset_quiz_attempts' => 1,
            'reset_quiz_user_overrides' => 1,
        ]);
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_plan'));
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_round'));
        $this->assertSame(0, $DB->count_records('event', ['component' => 'quizaccess_spaced']));
        $this->assertSame(['Repeats the year'], $DB->get_fieldset(exemption::TABLE, 'reason', []));
        $this->assertEquals(self::at('2027-03-08'), $DB->get_field('quizaccess_spaced', 'startdate', ['quizid' => $fixed->id]));
        $this->assertTrue($DB->record_exists('quizaccess_spaced', ['quizid' => $quiz->id, 'enabled' => 1]));
    }

    public function test_group_and_person_deleted(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->full_quiz();
        groups_delete_group($DB->get_field_select(exemption::TABLE, 'groupid', 'groupid IS NOT NULL'));
        $this->assertSame(1, $DB->count_records(exemption::TABLE));
        delete_user($DB->get_record('user', ['id' => $this->student->id]));
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_plan'));
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_round'));
    }

    public function test_quiz_deleted(): void {
        global $DB;
        $quiz = $this->full_quiz();
        quiz_delete_instance($quiz->id);
        foreach (['', '_plan', '_round', '_exempt'] as $table) {
            $this->assertSame(0, $DB->count_records("quizaccess_spaced$table"), $table);
        }
        $this->assertSame(0, $DB->count_records('event', ['component' => 'quizaccess_spaced']));
    }

    public function test_privacy_export(): void {
        $quiz = $this->full_quiz();
        $context = \context_module::instance($quiz->cmid);
        $list = provider::get_contexts_for_userid($this->student->id);
        $this->assertSame([$context->id], array_map('intval', $list->get_contextids()));
        provider::export_user_data(new approved_contextlist($this->student, 'quizaccess_spaced', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'quizaccess_spaced')]);
        $this->assertSame(['done', 'next'], array_column($data->rounds, 'state'));
        $this->assertObjectNotHasProperty('exemptions', $data);

        // The one who gave the exemptions sees that, but not what was written about somebody else.
        writer::reset();
        provider::export_user_data(new approved_contextlist(get_admin(), 'quizaccess_spaced', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'quizaccess_spaced')]);
        $this->assertCount(2, $data->exemptions);
        $this->assertStringNotContainsString('Exchange', json_encode($data));
    }

    public function test_privacy_deletion(): void {
        global $DB;
        $quiz = $this->full_quiz();
        $context = \context_module::instance($quiz->cmid);
        $users = new userlist($context, 'quizaccess_spaced');
        provider::get_users_in_context($users);
        $this->assertCount(3, $users);

        provider::delete_data_for_user(new approved_contextlist($this->student, 'quizaccess_spaced', [$context->id]));
        $this->assertSame(0, $DB->count_records('quizaccess_spaced_round'));
        $this->assertSame(0, $DB->count_records('event', ['component' => 'quizaccess_spaced']));
        provider::delete_data_for_users(new approved_userlist($context, 'quizaccess_spaced', [get_admin()->id]));
        $this->assertSame(2, $DB->count_records(exemption::TABLE, ['usermodified' => 0]));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records(exemption::TABLE));
        $this->assertSame(1, $DB->count_records('quizaccess_spaced'));
    }
}
