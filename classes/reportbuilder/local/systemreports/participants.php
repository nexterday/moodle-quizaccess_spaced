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

namespace quizaccess_spaced\reportbuilder\local\systemreports;

use core\lang_string;
use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\action;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use core_reportbuilder\system_report;
use quizaccess_spaced\local\engine;
use quizaccess_spaced\local\exemption;
use quizaccess_spaced\local\people;
use quizaccess_spaced\local\plan;
use quizaccess_spaced\local\settings;

/**
 * Where each person stands in the rounds of one quiz.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class participants extends system_report {
    /** @var string[] States to filter for. */
    private const STATES = ['open', 'waiting', 'paused', 'over', 'none', 'exempt'];

    #[\Override]
    protected function can_view(): bool {
        $context = $this->get_context();
        return $context instanceof \context_module && has_capability('quizaccess/spaced:viewreport', $context);
    }

    #[\Override]
    protected function initialise(): void {
        $cm = get_coursemodule_from_id('quiz', $this->get_context()->instanceid, 0, false, MUST_EXIST);
        $quizid = (int)$cm->instance;
        $entity = new user();
        $u = $entity->get_table_alias('user');
        $this->set_main_table('user', $u);
        $this->add_entity($entity);

        // The group comes from the browser again with each page of the table, so it is checked here and not only on the page.
        [$sql, $params] = people::sql($cm, $this->get_parameter('group', 0, PARAM_INT));
        $names = [];
        foreach ($params as $name => $value) {
            $names[$name] = database::generate_param_name();
        }
        $sql = preg_replace_callback('/(?<!:):(\w+)/', fn($match) => ':' . ($names[$match[1]] ?? $match[1]), $sql);
        $this->add_base_condition_sql("$u.id IN (SELECT people.id FROM ($sql) people)", array_combine($names, $params));

        $this->add_join("LEFT JOIN {quizaccess_spaced_plan} spl ON spl.userid = $u.id AND spl.quizid = $quizid");
        // Somebody who is exempt has no next round: the stored one does not count at the moment.
        $free = exemption::sql_not_exempt((string)$quizid, "$u.id");
        $this->add_join("LEFT JOIN {quizaccess_spaced_round} snext ON snext.planid = spl.id AND snext.state = 'next' AND $free");
        $this->add_base_fields("$u.id");
        $this->add_own_columns($u, $quizid);
        $this->add_filters_from_entities(['user:fullname']);
        $options = [];
        foreach (self::STATES as $state) {
            $options[$state] = new lang_string("people_$state", 'quizaccess_spaced');
        }
        $this->add_filter((new filter(
            select::class,
            'state',
            new lang_string('people_state', 'quizaccess_spaced'),
            'user',
            $this->state_sql($u, $quizid),
        ))->set_options($options));
        $this->add_own_actions((int)$cm->id);
        $this->set_downloadable(true, get_string('report', 'quizaccess_spaced'));
    }

    /**
     * State of a person as one word.
     *
     * @param string $u alias of the person
     * @param int $quizid
     * @return string
     */
    private function state_sql(string $u, int $quizid): string {
        $now = \core\di::get(\core\clock::class)->time();
        $free = exemption::sql_not_exempt((string)$quizid, "$u.id");
        return "CASE WHEN NOT ($free) THEN 'exempt'
                     WHEN spl.id IS NULL THEN 'none'
                     WHEN spl.state = '" . plan::PAUSED . "' THEN 'paused'
                     WHEN snext.id IS NULL THEN 'over'
                     WHEN snext.opens <= $now THEN 'open'
                     ELSE 'waiting' END";
    }

    /**
     * Columns beside the name.
     *
     * @param string $u alias of the person
     * @param int $quizid
     */
    private function add_own_columns(string $u, int $quizid): void {
        $text = fn(string $key) => new lang_string($key, 'quizaccess_spaced');
        $column = fn(string $name, int $type) => (new column($name, $text("people_$name"), 'user'))
            ->set_type($type)->set_is_sortable(true);
        $count = fn(string $states) => "(SELECT COUNT(1) FROM {quizaccess_spaced_round} sr
                                          WHERE sr.planid = spl.id AND sr.state IN ($states))";
        $date = fn($value) => $value ? userdate($value, get_string('strftimedatetimeshort', 'langconfig')) : '';

        $this->add_columns_from_entities(['user:fullnamewithlink']);
        $this->add_column($column('state', column::TYPE_TEXT)
            ->add_field($this->state_sql($u, $quizid), 'spacedstate')
            ->add_callback(fn($value) => get_string("people_$value", 'quizaccess_spaced')));
        $this->add_column($column('round', column::TYPE_INTEGER)
            ->add_field('snext.number', 'nextnumber')->add_field('spl.rules', 'rules')->set_is_sortable(true, ['snext.number'])
            ->add_callback(function ($value, \stdClass $row): string {
                $total = $row->rules ? settings::from_json($row->rules)?->total() : null;
                return $value && $total ? get_string('roundof', 'quizaccess_spaced', ['round' => $value, 'total' => $total]) : '';
            }));
        $this->add_column($column('opens', column::TYPE_TIMESTAMP)->add_field('snext.opens', 'nextopens')->add_callback($date));
        $this->add_column($column('closes', column::TYPE_TIMESTAMP)->add_field('snext.closes', 'nextcloses')->add_callback($date));
        $this->add_column($column('intime', column::TYPE_INTEGER)->add_field($count("'" . engine::DONE . "'"), 'intime'));
        $missed = "'" . engine::MISSED . "', '" . engine::FORGIVEN . "'";
        $this->add_column($column('missed', column::TYPE_INTEGER)->add_field($count($missed), 'missed'));
        $this->set_initial_sort_column('user:fullnamewithlink', SORT_ASC);
    }

    /**
     * What staff can do for one person.
     *
     * @param int $cmid
     */
    private function add_own_actions(int $cmid): void {
        if (!has_capability('quizaccess/spaced:exempt', $this->get_context())) {
            return;
        }
        $this->add_base_fields('snext.opens AS baseopens, snext.attemptid AS baseattempt, spl.state AS basestate');
        $url = fn(string $action) => new \moodle_url(
            '/mod/quiz/accessrule/spaced/report.php',
            ['id' => $cmid, 'userid' => ':id', 'action' => $action],
        );
        $now = \core\di::get(\core\clock::class)->time();
        $this->add_action((new action(
            $url('open'),
            new \pix_icon('i/unlock', ''),
            [],
            false,
            new lang_string('opennow', 'quizaccess_spaced'),
        ))->add_callback(fn(\stdClass $row) => $row->baseopens > $now && $row->basestate === plan::ACTIVE));
        $this->add_action(new action(
            $url('exempt'),
            new \pix_icon('i/user', ''),
            [],
            false,
            new lang_string('exempt', 'quizaccess_spaced'),
        ));
    }
}
