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

$string['alldone'] = 'All rounds are done ({$a}). There is nothing more to do here.';
$string['description'] = 'This quiz comes back in rounds. Rounds in all: {$a}';
$string['distances'] = 'Days between the rounds';
$string['distances_help'] = 'How many days pass from one round to the next, for example 2, 7, 21, 60. That makes five rounds: the first attempt and four more. A round opens at the start of the day.';
$string['enabled'] = 'Spread over several rounds';
$string['enabled_help'] = 'The same quiz opens again in growing distances. Between two rounds it stays closed and says when it opens next. An attempt that is running is never interrupted.';
$string['errorattempts'] = 'These rounds need attempts: {$a->needed}. The quiz allows: {$a->allowed}. Set "Attempts allowed" to unlimited or to a higher number.';
$string['errordistances'] = 'Write whole numbers of days separated by commas, for example 2, 7, 21, 60. Up to {$a->count} numbers from 1 to {$a->days}.';
$string['nextround'] = 'Round {$a->round} of {$a->total} opens on {$a->date}.';
$string['nexttoolate'] = 'Round {$a->round} of {$a->total} would open on {$a->date}, but the quiz closes before that day.';
$string['pluginname'] = 'Spaced quiz rounds';
$string['privacy:metadata'] = 'Spaced quiz rounds stores the settings of a quiz and nothing about a person.';
$string['spaced:manage'] = 'Change the rounds of a quiz';
$string['startdate'] = 'First round for everybody on';
$string['startdate_help'] = 'Without a date, each person begins with the first attempt and the days are counted from there. With a date, the whole class has the same days.';
