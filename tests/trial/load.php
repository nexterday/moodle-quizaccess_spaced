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
 * Opens a round for 2,000 people in the same minute and measures the background run and the page of the quiz.
 *
 * Only for a test site. Run it with the folder of the site: MOODLE_SITE=/path/to/moodle php path/to/load.php
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(getenv('MOODLE_SITE') . '/config.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

use mod_quiz\quiz_settings;
use quizaccess_spaced\local\calendar;
use quizaccess_spaced\local\messenger;
use quizaccess_spaced\local\retention;
use quizaccess_spaced\local\sweep;

$CFG->noemailever = true;
$options = getopt('', ['people::']);
$people = (int)($options['people'] ?? 2000);
\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$course = $generator->create_course(['fullname' => 'Mechanics for everybody', 'shortname' => 'LOAD' . time()]);
$noon = (new DateTimeImmutable('today 12:00', new DateTimeZone(core_date::get_server_timezone())))->getTimestamp();
$quiz = $generator->create_module('quiz', [
    'course' => $course->id, 'name' => 'Forces', 'attempts' => 0, 'grade' => 10, 'spaced_enabled' => 1,
    'spaced_distances' => '2,7,21', 'spaced_windowdays' => 3, 'spaced_startmode' => 'date',
    'spaced_startdate' => usergetmidnight($noon),
]);

// People without the slow generator: only what an enrolment needs.
$enrol = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
$role = $DB->get_field('role', 'id', ['shortname' => 'student']);
$context = context_course::instance($course->id);
$stamp = time();
$users = [];
for ($i = 0; $i < $people; $i++) {
    $users[] = [
        'username' => "load$stamp-$i", 'firstname' => 'Person', 'lastname' => (string)$i, 'email' => "load$stamp-$i@example.com",
        'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id, 'timecreated' => $stamp,
    ];
}
$DB->insert_records('user', $users);
$ids = $DB->get_fieldset_select('user', 'id', $DB->sql_like('username', '?'), ["load$stamp-%"]);
$DB->insert_records('user_enrolments', array_map(fn($id) => ['enrolid' => $enrol->id, 'userid' => $id, 'status' => 0], $ids));
$DB->insert_records('role_assignments', array_map(
    fn($id) => ['roleid' => $role, 'contextid' => $context->id, 'userid' => $id, 'timemodified' => $stamp],
    $ids,
));

$measure = function (string $name, Closure $do) use ($DB): void {
    $reads = $DB->perf_get_reads();
    $writes = $DB->perf_get_writes();
    $start = microtime(true);
    $result = $do();
    printf(
        "%-34s %7.2f s %7d reads %7d writes  %s\n",
        $name,
        microtime(true) - $start,
        $DB->perf_get_reads() - $reads,
        $DB->perf_get_writes() - $writes,
        is_scalar($result) ? $result : '',
    );
};
$measure('new plans', fn() => (new sweep($noon))->run());
$measure('same again, nothing to do', fn() => (new sweep($noon))->run());
$measure('calendar entries', fn() => calendar::update());
$measure('calendar, nothing to do', fn() => calendar::update());
$measure('messages', fn() => (new messenger($noon, 600))->run());
$measure('messages, nothing to do', fn() => (new messenger($noon, 600))->run());
$user = core_user::get_user($ids[0]);
\core\session\manager::set_user($user);
quiz_settings::create($quiz->id, $user->id)->get_access_manager($noon)->prevent_new_attempt(0, false);
$measure('gate of one person', fn() => count(
    quiz_settings::create($quiz->id, $user->id)->get_access_manager($noon)->prevent_new_attempt(0, false),
));
$measure('description of one person', fn() => count(
    quiz_settings::create($quiz->id, $user->id)->get_access_manager($noon)->describe_rules(),
));
\core\session\manager::set_user(get_admin());
$cm = get_coursemodule_from_id('quiz', $quiz->cmid);
$measure('results by question', fn() => count(retention::by_question($cm)));
echo "cmid $quiz->cmid\n";
