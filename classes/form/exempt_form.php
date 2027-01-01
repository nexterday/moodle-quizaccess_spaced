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

namespace quizaccess_spaced\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Asks why a person or a group may start at any time.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class exempt_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'exempt');
        $mform->setType('action', PARAM_ALPHA);
        if ($this->_customdata['name'] !== null) {
            $mform->addElement('hidden', 'userid');
            $mform->setType('userid', PARAM_INT);
            $mform->addElement('static', 'who', get_string('exemptwho', 'quizaccess_spaced'), s($this->_customdata['name']));
        } else {
            $mform->addElement('select', 'groupid', get_string('group'), $this->_customdata['groups']);
        }
        $mform->addElement('text', 'reason', get_string('exemptreason', 'quizaccess_spaced'), ['size' => 50, 'maxlength' => 255]);
        $mform->setType('reason', PARAM_TEXT);
        $mform->addRule('reason', null, 'required', null, 'client');
        $mform->addRule('reason', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $mform->addElement('static', 'reasonnote', '', get_string('exemptreasonnote', 'quizaccess_spaced'));
        $this->add_action_buttons(true, get_string('exempt', 'quizaccess_spaced'));
    }
}
