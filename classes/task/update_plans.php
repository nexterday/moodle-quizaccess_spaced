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

namespace quizaccess_spaced\task;

use quizaccess_spaced\local\calendar;
use quizaccess_spaced\local\sweep;

/**
 * Keeps the plans in step with the attempts for people who are not looking at the quiz.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_plans extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('taskupdateplans', 'quizaccess_spaced');
    }

    #[\Override]
    public function execute() {
        $count = (new sweep(\core\di::get(\core\clock::class)->time()))->run();
        mtrace("Plans looked at: $count");
        mtrace('Calendar entries changed: ' . calendar::update());
    }
}
