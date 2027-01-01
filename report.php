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

/**
 * Where the people stand in the rounds of a quiz, for staff.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\system_report_factory;
use mod_quiz\quiz_settings;
use quizaccess_spaced\form\exempt_form;
use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\people;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\settings;
use quizaccess_spaced\output\staff_page;
use quizaccess_spaced\reportbuilder\local\systemreports\participants;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$userid = optional_param('userid', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('quizaccess/spaced:viewreport', $context);

$url = new moodle_url('/mod/quiz/accessrule/spaced/report.php', ['id' => $cm->id]);
$quiz = quiz_settings::create($cm->instance)->get_quiz();
if (!settings::from_quiz($quiz)) {
    redirect(new moodle_url('/mod/quiz/view.php', ['id' => $cm->id]), get_string('notspaced', 'quizaccess_spaced'));
}
$now = \core\di::get(\core\clock::class)->time();

$PAGE->set_url($url);
$PAGE->set_title(get_string('report', 'quizaccess_spaced') . moodle_page::TITLE_SEPARATOR . format_string($quiz->name));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('report', 'quizaccess_spaced'), $url);
$PAGE->activityheader->disable();

if ($action !== '') {
    require_capability('quizaccess/spaced:exempt', $context);
    // The id in the address can be anybody: it has to be a person that this member of staff may see.
    if ($userid && !people::can_see($cm, $userid)) {
        throw new required_capability_exception($context, 'quizaccess/spaced:exempt', 'nopermissions', '');
    }
    $user = $userid ? core_user::get_user($userid, '*', MUST_EXIST) : null;
}

if ($action === 'open' && $user) {
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        $done = planner::open_now($quiz, $context, $user, $now);
        redirect($url, get_string($done ? 'openednow' : 'nochange', 'quizaccess_spaced'));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('opennowconfirm', 'quizaccess_spaced', s(fullname($user))),
        new moodle_url($url, ['action' => 'open', 'userid' => $user->id, 'confirm' => 1]),
        $url,
    );
    echo $OUTPUT->footer();
    die;
}

if ($action === 'unexempt') {
    require_sesskey();
    $row = $DB->get_record(
        exemption::TABLE,
        ['id' => required_param('exemption', PARAM_INT), 'quizid' => $quiz->id],
        '*',
        MUST_EXIST,
    );
    $groups = people::groups($cm);
    $mine = $row->userid ? people::can_see($cm, $row->userid) : ($groups === null || in_array((int)$row->groupid, $groups, true));
    if (!$mine) {
        throw new required_capability_exception($context, 'quizaccess/spaced:exempt', 'nopermissions', '');
    }
    exemption::remove($quiz, $context, $row, $now);
    redirect($url, get_string('exemptionremoved', 'quizaccess_spaced'));
}

if ($action === 'exempt') {
    $groups = array_map(
        fn($group) => format_string($group->name, true, ['context' => $context]),
        groups_get_activity_allowed_groups($cm),
    );
    if (!$user && !$groups) {
        redirect($url, get_string('nogroups', 'quizaccess_spaced'));
    }
    $form = new exempt_form($url, ['name' => $user ? fullname($user) : null, 'groups' => $groups]);
    $form->set_data(['id' => $cm->id, 'userid' => $userid]);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        // A select field only accepts the groups it offers.
        exemption::add($quiz, $context, $user ? $user->id : 0, $user ? 0 : (int)$data->groupid, $data->reason, $now);
        redirect($url, get_string('exemptionadded', 'quizaccess_spaced'));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('exempt', 'quizaccess_spaced'));
    $form->display();
    echo $OUTPUT->footer();
    die;
}

$group = (int)groups_get_activity_group($cm, true);
$report = system_report_factory::create(participants::class, $context, '', '', 0, ['group' => $group]);
$page = new staff_page($cm, $context, $group);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'quizaccess_spaced'));
groups_print_activity_menu($cm, $url);
if (people::groups($cm, $group) === []) {
    echo $OUTPUT->notification(get_string('nogroupofyours', 'quizaccess_spaced'), \core\output\notification::NOTIFY_INFO, false);
} else {
    echo $report->output();
    echo $OUTPUT->render_from_template('quizaccess_spaced/staff', $page->export_for_template($OUTPUT));
}
echo $OUTPUT->footer();
