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
 * Plays a term of twelve weeks with a class of 120 and compares what happened with what the plans promise.
 *
 * Only for a test site. It makes a course, people and attempts and leaves them there to look at.
 * Run it with the folder of the site: MOODLE_SITE=/path/to/moodle php path/to/term.php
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
require_once($CFG->dirroot . '/group/lib.php');

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quizaccess_spaced\local\calendar;
use quizaccess_spaced\local\messenger;
use quizaccess_spaced\local\planner;
use quizaccess_spaced\local\sweep;

$options = getopt('', ['people::', 'seed::']);
$people = (int)($options['people'] ?? 120);
mt_srand((int)($options['seed'] ?? 7));
$CFG->noemailever = true;
require_once($CFG->libdir . '/testing/classes/frozen_clock.php');
$clock = new frozen_clock();
\core\di::set(\core\clock::class, $clock);
\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$zone = new DateTimeZone(core_date::get_server_timezone());
$begin = (new DateTimeImmutable('today', $zone))->modify('-84 days');
$clock->set_to($begin->getTimestamp());

$course = $generator->create_course(['fullname' => 'Physics & Circuits, autumn', 'shortname' => 'TERM' . time()]);
$exam = $begin->modify('+80 days')->getTimestamp();
$plans = [
    'Units and prefixes' => ['spaced_preset' => 'fresh'],
    'Electric circuits' => ['spaced_preset' => 'exam', 'spaced_examdate' => $exam, 'spaced_startmode' => 'exam'],
    'Waves & sound' => [
        'spaced_distances' => '3,7,14,28', 'spaced_windowdays' => 4, 'spaced_adapt' => 'strong', 'spaced_missed' => 'sooner',
        'spaced_milestone' => 2, 'spaced_reward' => 'both', 'spaced_pauses' => 2,
    ],
];
$quizzes = [];
foreach ($plans as $name => $settings) {
    $quiz = $generator->create_module('quiz', $settings + [
        'course' => $course->id, 'name' => $name, 'attempts' => 0, 'grade' => 10,
        'groupmode' => SEPARATEGROUPS, 'spaced_enabled' => 1,
    ]);
    $bank = $generator->get_plugin_generator('core_question');
    $category = $bank->create_question_category(['contextid' => context_module::instance($quiz->cmid)->id]);
    for ($i = 1; $i <= 4; $i++) {
        $question = $bank->create_question('truefalse', null, ['category' => $category->id, 'name' => "$name $i"]);
        quiz_add_quiz_question($question->id, $quiz);
    }
    quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    $quizzes[] = $quiz->id;
    echo "cmid $quiz->cmid: $name\n";
}
$groups = [];
for ($i = 1; $i <= 6; $i++) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => "Lab $i"]);
}
// How likely somebody works on a day on which a round is open, and how much they know.
$types = [['eager', 90, 90], ['steady', 45, 75], ['late', 15, 60], ['rare', 4, 40]];
$class = [];
for ($i = 0; $i < $people; $i++) {
    $user = $generator->create_user(['timezone' => $i % 10 === 9 ? 'America/New_York' : '99', 'password' => 'Trial-2027-x']);
    $generator->enrol_user($user->id, $course->id, 'student');
    groups_add_member($groups[$i % 6], $user);
    $class[] = [$user, $types[$i % 4]];
}

$count = ['attempts' => 0, 'refused' => 0, 'messages' => 0, 'pauses' => 0, 'faults' => 0];
$fault = function (string $text) use (&$count): void {
    $count['faults']++;
    echo "FAULT $text\n";
};
$slowest = 0;
for ($day = 0; $day < 84; $day++) {
    foreach ([8, 14, 19] as $hour) {
        $now = $begin->modify("+$day days")->setTime($hour, 0)->getTimestamp();
        $clock->set_to($now);
        $start = microtime(true);
        (new sweep($now))->run();
        calendar::update();
        $count['messages'] += (new messenger($now))->run();
        $slowest = max($slowest, microtime(true) - $start);
        if ($hour !== 14) {
            continue;
        }
        foreach ($class as [$user, [, $likely, $knows]]) {
            foreach ($quizzes as $quizid) {
                if (mt_rand(1, 100) > $likely) {
                    continue;
                }
                \core\session\manager::set_user($user);
                $quizobj = quiz_settings::create($quizid, $user->id);
                $before = planner::current($quizobj->get_quiz(), $user, $now);
                $attempts = quiz_get_user_attempts($quizid, $user->id, 'finished', true);
                $last = end($attempts);
                $no = $quizobj->get_access_manager($now)->prevent_new_attempt(count($attempts), $last);
                $open = $before->verdict($now)->state === \quizaccess_spaced\local\verdict::OPEN;
                if ($open === (bool)$no) {
                    $fault("day $day user $user->id quiz $quizid: gate and plan disagree");
                }
                if ($no) {
                    $count['refused']++;
                    if (mt_rand(1, 400) === 1 && planner::pause($quizobj->get_quiz(), $user, $now)) {
                        $count['pauses']++;
                    } else if ($before->is_paused() && mt_rand(1, 5) === 1) {
                        planner::resume($quizobj->get_quiz(), $user, $now);
                    }
                    continue;
                }
                $new = quiz_prepare_and_start_new_attempt($quizobj, count($attempts) + 1, $last);
                $DB->set_field('quiz_attempts', 'timestart', $now, ['id' => $new->id]);
                $attempt = quiz_attempt::create($new->id);
                $answers = [];
                foreach ($attempt->get_slots() as $slot) {
                    $answers[$slot] = ['answer' => mt_rand(1, 100) <= $knows ? 1 : 0];
                }
                $attempt->process_submitted_actions($now + 300, false, $answers);
                $attempt->process_submit($now + 300, false);
                $attempt->process_grade_submission($now + 300);
                $count['attempts']++;
                $clock->set_to($now + 360);
                if (planner::current($quizobj->get_quiz(), $user, $now + 360)->verdict($now + 360)->state === 'open') {
                    $left = planner::current($quizobj->get_quiz(), $user, $now + 360);
                    if (!$left->verdict($now + 360)->extra) {
                        $fault("day $day user $user->id quiz $quizid: open again right after a round");
                    }
                }
                $clock->set_to($now);
            }
        }
        \core\session\manager::set_user(get_admin());
    }
}

// What has to hold in the tables at the end.
$checks = [
    'a round before the one it follows' => 'SELECT COUNT(1) FROM {quizaccess_spaced_round} a JOIN {quizaccess_spaced_round} b
        ON b.planid = a.planid AND b.number = a.number + 1 WHERE b.opens < a.opens',
    'more than one next round' => "SELECT COUNT(1) FROM (SELECT planid FROM {quizaccess_spaced_round} WHERE state = 'next'
        GROUP BY planid HAVING COUNT(1) > 1) x",
    'one attempt in two rounds' => 'SELECT COUNT(1) FROM (SELECT attemptid FROM {quizaccess_spaced_round}
        WHERE attemptid IS NOT NULL GROUP BY attemptid HAVING COUNT(1) > 1) x',
    'done without an attempt' => "SELECT COUNT(1) FROM {quizaccess_spaced_round} WHERE state = 'done' AND attemptid IS NULL",
    'missed with an attempt' => "SELECT COUNT(1) FROM {quizaccess_spaced_round} WHERE state = 'missed' AND attemptid IS NOT NULL",
    'calendar entry twice' => "SELECT COUNT(1) FROM (SELECT instance FROM {event} WHERE component = 'quizaccess_spaced'
        GROUP BY instance HAVING COUNT(1) > 1) x",
    'message told after the round' => 'SELECT COUNT(1) FROM {quizaccess_spaced_round} WHERE toldopen > closes AND closes > 0',
];
foreach ($checks as $name => $sql) {
    if ($found = $DB->count_records_sql($sql)) {
        $fault("$name: $found");
    }
}
[$in, $params] = $DB->get_in_or_equal($quizzes);
$sql = "SELECT r.state, COUNT(1) AS n FROM {quizaccess_spaced_round} r JOIN {quizaccess_spaced_plan} p ON p.id = r.planid
         WHERE p.quizid $in GROUP BY r.state";
foreach ($DB->get_records_sql($sql, $params) as $row) {
    $count["rounds $row->state"] = (int)$row->n;
}
$count['slowest background run, seconds'] = round($slowest, 2);
foreach ($count as $name => $value) {
    echo "$name: $value\n";
}
exit($count['faults'] ? 1 : 0);
