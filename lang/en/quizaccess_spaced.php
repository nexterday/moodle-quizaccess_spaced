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
 * English texts of spaced quiz rounds.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['alldone'] = 'All rounds of this quiz are over ({$a}). There is nothing more to do here.';
$string['description'] = 'This quiz comes back in {$a->total} rounds. Days between them: {$a->distances}.';
$string['distances'] = 'Days between the rounds';
$string['distances_help'] = 'How many days pass from one round to the next, for example 2, 7, 21, 60. That makes five rounds: the first attempt and four more. A round opens at the start of the day.';
$string['enabled'] = 'Spread over several rounds';
$string['enabled_help'] = 'The same quiz opens again in growing distances. Between two rounds it stays closed and says when it opens next. An attempt that is running is never interrupted. Switching this off opens the quiz again and keeps the plans of the people.';
$string['errorattempts'] = 'These rounds need attempts: {$a->needed}. The quiz allows: {$a->allowed}. Set "Attempts allowed" to unlimited or to a higher number.';
$string['errordistances'] = 'Write whole numbers of days separated by commas, for example 2, 7, 21, 60. Up to {$a->count} numbers from 1 to {$a->days}.';
$string['errorpass'] = 'Set a "Grade to pass" for this quiz, or let the plan begin with the first attempt.';
$string['errorwindow'] = 'Write a whole number of days from 0 to {$a->days}. With 0 a round stays open until it is done.';
$string['everybody'] = 'People who have begun';
$string['everybody_help'] = 'Without the tick, new settings hold only for people who have not begun. With it, the next round of everybody gets a new date. Rounds that are over stay as they are, and nobody misses a round through the change.';
$string['everybody_label'] = 'Change their plans too. In the middle of a plan now: {$a}';
$string['examdate'] = 'Day of the exam';
$string['hintgrademethod'] = 'The grade is taken from the last attempt, so a weak round can lower it. "Highest grade" avoids that.';
$string['hintrandom'] = 'Each round shows the same questions. Questions drawn at random from a category train the subject instead of the answers.';
$string['nextround'] = 'Round {$a->round} of {$a->total} opens on {$a->date}.';
$string['nexttoolate'] = 'Round {$a->round} of {$a->total} would open on {$a->date}, but the quiz closes before that day.';
$string['panelbegin'] = 'Round 1 of {$a->total} begins with your first attempt.';
$string['paneldone'] = 'All {$a->total} rounds are over.';
$string['panelmissed'] = 'Round {$a} has passed. The plan simply goes on.';
$string['panelopen'] = 'Round {$a->round} of {$a->total} is open.';
$string['panelopenuntil'] = 'Round {$a->round} of {$a->total} is open until {$a->closes}.';
$string['panelwait'] = 'Next: round {$a->round} of {$a->total} on {$a->opens}.';
$string['pluginname'] = 'Spaced quiz rounds';
$string['preset'] = 'Plan';
$string['preset_exam'] = 'Exam in six weeks: five rounds before a date, the same days for everybody';
$string['preset_fresh'] = 'Keep it fresh: again after 2, 7, 21 and 60 days';
$string['preset_help'] = 'A ready-made plan for a situation. Choose "Own plan" to set the days yourself. In "Keep it fresh" a round stays open for 7 days, in "Exam in six weeks" for up to 5 and in "Yearly training" for 30.';
$string['preset_own'] = 'Own plan';
$string['preset_yearly'] = 'Yearly training: once a year, five times';
$string['privacy:metadata'] = 'Spaced quiz rounds stores the settings of a quiz and nothing about a person.';
$string['spaced:manage'] = 'Change the rounds of a quiz';
$string['start_attempt'] = 'With the first attempt of each person';
$string['start_date'] = 'On a date, the same days for everybody';
$string['start_exam'] = 'Counted back from an exam, the same days for everybody';
$string['start_pass'] = 'With the first attempt that passes';
$string['startdate'] = 'Date';
$string['startdate_help'] = 'The day of round 1, or the day of the exam. Counted back from an exam, the last round opens two days before it.';
$string['startmode'] = 'Round 1 begins';
$string['startmode_help'] = 'With the first attempt, each person has own dates. With the first attempt that passes, people practise freely until they pass and the rounds start then. This counts only once the person may see the result. With a date, the whole class has the same days, and rounds that were over before somebody joined are left out.';
$string['step_ahead'] = 'Round {$a->round}: {$a->date}.';
$string['step_done'] = 'Round {$a->round}: done on {$a->date}.';
$string['step_missed'] = 'Round {$a->round}: passed, {$a->date}.';
$string['step_now'] = 'Round {$a->round}: open now.';
$string['step_skipped'] = 'Round {$a->round}: left out.';
$string['strftimedaymonth'] = '%d %b';
$string['taskupdateplans'] = 'Update the plans of spaced quiz rounds';
$string['today'] = 'Today';
$string['windowdays'] = 'Days a round stays open';
$string['windowdays_help'] = 'After this many days a round that was not done is over and the plan goes on with the next one. With 0 a round waits until it is done.';
