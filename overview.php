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
 * All rounds of the current person over all courses.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_spaced\output\overview_page;

require_once(__DIR__ . '/../../../../config.php');

require_login(null, false);
if (isguestuser()) {
    throw new moodle_exception('noguest');
}

// Only the own rounds: the page takes no id of a person.
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/mod/quiz/accessrule/spaced/overview.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('overview', 'quizaccess_spaced'));
$PAGE->set_heading(get_string('overview', 'quizaccess_spaced'));

$page = new overview_page($USER, \core\di::get(\core\clock::class)->time());
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('quizaccess_spaced/overview', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
