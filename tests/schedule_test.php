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

namespace quizaccess_spaced;

use quizaccess_spaced\local\schedule;
use quizaccess_spaced\local\settings;

/**
 * Distances and dates.
 *
 * @package    quizaccess_spaced
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(schedule::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(settings::class)]
final class schedule_test extends \basic_testcase {
    /**
     * Texts a person may type.
     *
     * @return array
     */
    public static function texts(): array {
        return [
            'commas' => ['2, 7, 21, 60', [2, 7, 21, 60]],
            'blanks and semicolons' => [' 2;7  21 ', [2, 7, 21]],
            'one distance' => ['365', [365]],
            'longest' => ['1000', [1000]],
            'too long' => ['1001', null],
            'zero' => ['0, 2', null],
            'negative' => ['-2', null],
            'half a day' => ['2.5', null],
            'words' => ['two', null],
            'empty' => ['', null],
            'only commas' => [',,', null],
            'thirty' => [implode(',', array_fill(0, 30, 1)), array_fill(0, 30, 1)],
            'thirty-one' => [implode(',', array_fill(0, 31, 1)), null],
        ];
    }

    /**
     * Only whole days within the limits are accepted.
     *
     * @param string $text
     * @param array|null $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('texts')]
    public function test_parse(string $text, ?array $expected): void {
        $this->assertSame($expected, schedule::parse($text));
    }

    /**
     * Days across both changes of the clock, in several zones.
     *
     * @return array
     */
    public static function days(): array {
        return [
            'plain' => ['Europe/Zurich', '2027-02-01 15:00', 2, '2027-02-03 00:00'],
            'summer time begins' => ['Europe/Zurich', '2027-03-27 23:30', 2, '2027-03-29 00:00'],
            'summer time ends' => ['Europe/Zurich', '2027-10-30 23:30', 2, '2027-11-01 00:00'],
            'just before midnight' => ['Europe/Zurich', '2027-02-01 23:59', 1, '2027-02-02 00:00'],
            'just after midnight' => ['Europe/Zurich', '2027-02-02 00:00', 1, '2027-02-03 00:00'],
            'end of a leap February' => ['Europe/Zurich', '2028-02-27 10:00', 2, '2028-02-29 00:00'],
            'far east' => ['Pacific/Auckland', '2027-04-03 10:00', 2, '2027-04-05 00:00'],
            'half an hour off' => ['Asia/Kolkata', '2027-02-01 10:00', 7, '2027-02-08 00:00'],
        ];
    }

    /**
     * A round opens at the start of the day, whatever the clock did in between.
     *
     * @param string $zone
     * @param string $from
     * @param int $days
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('days')]
    public function test_day_after(string $zone, string $from, int $days, string $expected): void {
        $zone = new \DateTimeZone($zone);
        $opens = schedule::day_after((new \DateTimeImmutable($from, $zone))->getTimestamp(), $days, $zone);
        $this->assertSame($expected, (new \DateTimeImmutable("@$opens"))->setTimezone($zone)->format('Y-m-d H:i'));
    }

    public function test_copy_of_the_rules_survives_and_is_checked(): void {
        $values = ['distances' => '2, 7', 'window' => 3, 'start' => 'date', 'date' => 1800000000];
        $settings = settings::from_values($values);
        $this->assertEquals($settings, settings::from_json($settings->to_json()));
        $this->assertSame(3, $settings->total());
        // A file of a backup can hold anything.
        $this->assertNull(settings::from_json('{"distances": ["2"], "start": "date"}'));
        $this->assertNull(settings::from_json('no json'));
        $this->assertNull(settings::from_values(['date' => 0] + $values));
        $this->assertSame('attempt', settings::from_values(['start' => 'never'] + $values)->start);
        $this->assertSame(0, settings::from_values(['window' => -5] + $values)->window);
    }
}
