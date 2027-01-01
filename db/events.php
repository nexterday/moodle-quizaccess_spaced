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
 * Events that spaced quiz rounds listens to.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => \mod_quiz\event\attempt_deleted::class,
        'callback' => '\quizaccess_spaced\observer::attempt_deleted',
        // After the transaction: a fault here must not undo the work of the quiz.
        'internal' => false,
    ],
    [
        'eventname' => \core\event\course_reset_ended::class,
        'callback' => '\quizaccess_spaced\observer::course_reset_ended',
        'internal' => false,
    ],
    [
        'eventname' => \core\event\group_deleted::class,
        'callback' => '\quizaccess_spaced\observer::group_deleted',
        'internal' => false,
    ],
    [
        'eventname' => \core\event\user_deleted::class,
        'callback' => '\quizaccess_spaced\observer::user_deleted',
        'internal' => false,
    ],
];
