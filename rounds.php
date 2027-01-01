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
 * The rounds of the current person in one quiz, with the pause.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_quiz\quiz_settings;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\settings;
use quizaccess_spaced\output\rounds_page;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

$cmid = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/quiz:attempt', $context);

$url = new moodle_url('/mod/quiz/accessrule/spaced/rounds.php', ['id' => $cm->id]);
$quiz = quiz_settings::create($cm->instance, $USER->id)->get_quiz();
if (!settings::from_quiz($quiz)) {
    redirect(new moodle_url('/mod/quiz/view.php', ['id' => $cm->id]), get_string('notspaced', 'quizaccess_spaced'));
}
$now = \core\di::get(\core\clock::class)->time();

if ($action !== '') {
    require_sesskey();
    $done = match ($action) {
        'pause' => planner::pause($quiz, $USER, $now),
        'resume' => planner::resume($quiz, $USER, $now),
        default => throw new moodle_exception('invalidparameter', 'debug'),
    };
    $text = get_string($done ? $action . 'd' : 'nochange', 'quizaccess_spaced');
    redirect($url, $text, null, $done ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_INFO);
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('myrounds', 'quizaccess_spaced') . moodle_page::TITLE_SEPARATOR . format_string($quiz->name));
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add(get_string('myrounds', 'quizaccess_spaced'));
$PAGE->activityheader->disable();

$plan = planner::current($quiz, $USER, $now);
$results = planner::results($quiz, $USER->id, $plan);
$page = new rounds_page($plan, $now, core_date::get_user_timezone_object(), $cm->id, $results);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('myrounds', 'quizaccess_spaced'));
echo $OUTPUT->render_from_template('quizaccess_spaced/rounds', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
