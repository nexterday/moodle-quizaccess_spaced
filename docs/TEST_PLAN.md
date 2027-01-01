# Test plan

For people who want to try the rule by hand, take over testing or trace a fault. The boxes stay empty here: tick them in your
own copy.

| Tester | Date | Plugin | Moodle, PHP, database | Browsers and devices |
|:--|:--|:--|:--|:--|
| | | | | |

## Test site

Moodle 5.0 to 5.3, PHP 8.2 to 8.4, PostgreSQL or MariaDB. A course "Circuits A & B" with the teacher `teacher`, the student
`mira` and a quiz "Ohm & Kirchhoff" with two true or false questions and unlimited attempts.

## Automatic tests

From the root of Moodle:

```
vendor/bin/phpunit --testsuite quizaccess_spaced_testsuite
```

A pass ends with `OK` and names no skipped test.

## Setting up

- [ ] TP-01 `teacher` opens the settings of the quiz, *Extra restrictions on attempts*. *Spread over several rounds* is off and the
  other fields of the rule are hidden. Switch it on: days 2, 7, 21, 60 are filled in.
- [ ] TP-02 Set *Attempts allowed* to 3 and save. The form names the five attempts that are needed. Set it to unlimited: it saves.
- [ ] TP-03 Write "soon" into the days. The form says what it wants to read.
- [ ] TP-04 Save the quiz as a teacher without *Change the rounds of a quiz*. The fields are missing and the rounds stay as they were.

## The gate

- [ ] TP-10 `mira` makes the first attempt. The quiz page then says on which day round 2 opens, and has no button to start.
- [ ] TP-11 With *First round for everybody on* next week, `mira` reads that date instead of a button.
- [ ] TP-12 The same quiz with *Attempts allowed* 2: after the second attempt only "No more attempts are allowed" stands there.
- [ ] TP-13 The quiz closes before the next round: the page says that this round will not take place.
- [ ] TP-14 Change the days while `mira` is in the middle of an attempt. The attempt can be finished.
- [ ] TP-15 Start the same round from two windows at the same moment. There is one attempt, not two.
- [ ] TP-16 The Moodle App shows the same sentence as the page while a round is closed.
- [ ] TP-17 Switch on *Pre-create attempts*, open the quiz today and the first round in five days. No attempt can be started before that day.
