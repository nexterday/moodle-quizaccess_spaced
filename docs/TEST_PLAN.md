# Test plan

For people who want to try the rule by hand, take over testing or trace a fault. The boxes stay empty here: tick them in your
own copy.

| Tester | Date | Plugin | Moodle, PHP, database | Browsers and devices |
|:--|:--|:--|:--|:--|
| | | | | |

## Test site

Moodle 5.0 to 5.3, PHP 8.2 to 8.4, PostgreSQL or MariaDB. A course "Circuits A & B" with the teacher `teacher`, the student
`mira` and a quiz "Ohm & Kirchhoff" with two true or false questions and unlimited attempts.

| Login | Role | What for |
|:--|:--|:--|
| `teacher`, `keller` | Editing teacher | Settings, staff page |
| `tutor` | Non-editing teacher, member of the group "Monday lab" only | Separate groups |
| `mira` | Student, "Monday lab" | Most cases |
| 22 more students | Student, half of them in "Tuesday lab" | A full table |

One person should be called `<b>Ann</b> O'Neil`. Her name has to read exactly like that on every page, in the download and in messages.

Time is the difficult part. Three ways to get past a few days: *Own plan* with the days `1, 1, 2`; the clock of a virtual test server; or the
unit tests, which set the time themselves. The cases that need more than a day are covered by unit tests as well.

## Smoke test

About fifteen minutes, after each installation or upgrade.

- [ ] TP-01 switch the rounds on for a quiz
- [ ] TP-02 three attempts are refused, unlimited is accepted
- [ ] TP-10 `mira` does round 1 and reads the day of round 2
- [ ] TP-15 two windows, one attempt
- [ ] TP-33 `teacher` sees the plan in words
- [ ] TP-48 `mira` pauses and goes on
- [ ] TP-51 `teacher` on *My rounds*: no permission
- [ ] TP-63 the calendar shows round 2 after cron
- [ ] TP-64 *My quiz rounds* in the profile
- [ ] TP-70 the table of the staff page, sorted and downloaded
- [ ] TP-71 `tutor` sees twelve people, in the download too
- [ ] TP-72 `mira` on the staff page: no permission
- [ ] TP-75 open a round early
- [ ] TP-80 duplicate the quiz

## Automatic tests

From the root of Moodle:

```
vendor/bin/phpunit --testsuite quizaccess_spaced_testsuite
```

A pass ends with `OK` and names no skipped test. The browser tests:

```
vendor/bin/behat --config <behat data>/behatrun/behat/behat.yml --tags=@quizaccess_spaced
```

A single unit test: add `--filter test_summer_time_does_not_move_the_day`. What each file covers:

| File in `tests/` | Cases |
|:--|:--|
| `rule_test.php` | The gate, two windows, web service, settings form |
| `schedule_test.php`, `planner_test.php` | Days, time zones, summer time, passed and deleted rounds, changed plans |
| `rhythm_test.php` | Result moves the date, hidden marks, rewards, extra attempt, pause |
| `panel_test.php` | The line on the quiz page, the words for teachers |
| `messenger_test.php` | Messages, calendar, overview |
| `staff_test.php` | Groups, exemptions, results by question, plans of the site |
| `lifecycle_test.php` | Backup, edited backup, reset, deletion, privacy |
| `behat/` | The pages in a browser, with accessibility checks |

## Setting up

- [ ] TP-01 `teacher` opens the settings of the quiz, *Extra restrictions on attempts*. *Spread over several rounds* is off and the
  other fields of the rule are hidden. Switch it on: the plan *Keep it fresh* is chosen and no field for days is shown.
- [ ] TP-02 Set *Attempts allowed* to 3 and save. The form names the five attempts that are needed. Set it to unlimited: it saves.
- [ ] TP-03 Choose *Own plan* and write "soon" into the days. The form says what it wants to read.
- [ ] TP-04 Save the quiz as a teacher without *Change the rounds of a quiz*. The fields are missing and the rounds stay as they were.

- [ ] TP-05 Choose *Exam in six weeks*: one date field is left, *Day of the exam*. Save with a day two months ahead. `mira` reads the
  day of round 1, which is 41 days before the exam.
- [ ] TP-07 Open *Show more* in the same section. All fields of the rounds still stand below their switch, in the order switch, plan, days,
  details.
- [ ] TP-06 Choose to begin with the first attempt that passes, without a grade to pass. The form asks for one.

## The gate

- [ ] TP-10 `mira` makes the first attempt. The quiz page then says on which day round 2 opens, and has no button to start.
- [ ] TP-11 With *Round 1 begins* on a date next week, `mira` reads that date instead of a button.
- [ ] TP-12 The same quiz with *Attempts allowed* 2: after the second attempt only "No more attempts are allowed" stands there.
- [ ] TP-13 The quiz closes before the next round: the page says that this round will not take place.
- [ ] TP-14 Change the days while `mira` is in the middle of an attempt. The attempt can be finished.
- [ ] TP-15 Start the same round from two windows at the same moment. There is one attempt, not two.
- [ ] TP-16 The Moodle App shows the same sentence as the page while a round is closed.
- [ ] TP-17 Switch on *Pre-create attempts*, open the quiz today and the first round in five days. No attempt can be started before that day.

## Plans over time

Use *Own plan*, days 1, 1, 2 and one day open, or set the clock of a test site forward.

- [ ] TP-20 Let round 2 pass. Afterwards the line has a dashed dot, the page says that the plan goes on, and round 3 has a date.
- [ ] TP-21 Begin round 2 ten minutes before midnight of its last day and finish after midnight. It counts as done.
- [ ] TP-22 Abandon an attempt in round 2 (time limit, *must be submitted before time expires*). Round 2 can be tried again.
- [ ] TP-23 Delete the last attempt of `mira` in the results of the quiz. That round is open again. Delete all of them: the plan begins again.
- [ ] TP-24 Change the days while `mira` waits for round 2. The date stays. Save again with *People who have begun* ticked: it changes.
- [ ] TP-25 Switch the rule off: the quiz is open. Switch it on again a week later: the next round counts from that day, none was missed.
- [ ] TP-29 Switch the rounds on for a quiz that `mira` finished last month. Without a visit of hers, the staff page shows her next round
  after the next cron run.
- [ ] TP-26 Enrol a student in the middle of a plan with the same days for everybody. Rounds that are over are left out, not missed.
- [ ] TP-27 Begin with a pass and hide the marks in the review options. The plan does not begin before `mira` may see the result.
- [ ] TP-28 Give `mira` the time zone of Auckland. Her rounds open at midnight there.

## Results, rewards and the pause

Use *Own plan*, which shows the fields for this part.

- [ ] TP-40 *Result moves the next round* on "clearly", eight days: after 100 % the next round is twelve days away, after 0 % four.
- [ ] TP-41 The same with the marks hidden in the review options, or the quiz hidden in the gradebook: eight days for everybody.
- [ ] TP-42 An essay question: the next round keeps its eight days until the teacher has graded, then it moves. Once its day has come it stays.
- [ ] TP-43 Reward after two rounds, *one missed round is forgiven*: do two, miss one. It shows a wave and the word "Forgiven".
- [ ] TP-44 Miss one first and do two afterwards: the missed one is forgiven then.
- [ ] TP-45 Reward *extra practice attempt*: after two rounds in time the quiz has its button again. After one attempt it is gone.
- [ ] TP-46 Press the button for the extra attempt in two windows. There is one attempt.
- [ ] TP-47 *A missed round* "brings the next round closer": after a missed one, eight days become four.
- [ ] TP-48 `mira` opens *My rounds* and pauses. The quiz says so. Two weeks later she goes on: nothing was missed, all dates moved by 14 days.
- [ ] TP-52 Click *Pause my rounds* and *Go on* right after it. No date has moved and the number of pauses left is the same.
- [ ] TP-49 The same in a plan with the same days for everybody: rounds of these weeks are left out, the others keep their day.
- [ ] TP-50 Open *My rounds* in two windows, pause in one, then press the button in the other. It says that nothing was changed.
- [ ] TP-51 `teacher` opens the address of *My rounds*: no permission.

## Messages, calendar and overview

Cron has to run. Both tasks run every ten minutes.

- [ ] TP-60 Round 2 of `mira` opens at midnight. At 7:00 her time one message arrives, not during the night. On the last day a second one, if
  she has not done it.
- [ ] TP-61 Two quizzes open on the same day: one message that names both and leads to *My quiz rounds*.
- [ ] TP-62 Hide the quiz, suspend `mira` in the course, or let her pause: no message.
- [ ] TP-63 The calendar of `mira` shows the day of the next round. It moves with a pause and goes when the round is done.
- [ ] TP-64 *My quiz rounds* in her profile: open rounds first, then the next ones, then finished plans. A hidden quiz is missing.
- [ ] TP-65 Another person opens the profile of `mira`: no link to her rounds.
- [ ] TP-66 *My rounds* shows the result of each round. Hide the marks in the review options: no results.
- [ ] TP-67 Choose German for `mira` while the site speaks English: message, date and calendar entry follow her language where it is translated.

## Staff

- [ ] TP-70 As `keller` follow *Rounds of the participants* on the quiz page. The table shows state, round, dates, rounds in time and missed
  ones. Filter for *Round open*, sort by *Opens*, download as CSV.
- [ ] TP-71 Separate groups: a tutor in the Monday lab sees only the Monday lab, in the table, the download, the exemptions and the results by
  question. Another group in the address shows nobody. A tutor without a group reads that there is nobody to show.
- [ ] TP-72 As `mira` open `report.php?id=...`: no permission. Same for `keller` with the id of a person outside of the course in the address of
  *Let through at any time*.
- [ ] TP-73 Let `mira` through with the reason "Exchange term". She can start at once and reads why. No messages and no calendar entry. End the
  exemption after the next round would have closed: nothing is missed, the round opens the next day at the earliest.
- [ ] TP-78 The form of an exemption says that the person can read the reason.
- [ ] TP-74 Let a group through, then move `mira` into it and out again.
- [ ] TP-75 *Open the next round now*: she can start, and the round still closes on its old day.
- [ ] TP-76 Results by question: compare one average with the results report of the quiz. A question waiting for a grade is left out.
- [ ] TP-77 Site administration, plans of this site: save `Weekly practice | 7, 7, 7 | 3`. It is in the list of plans. A line that cannot be read is
  refused with its text. Delete the line: a quiz that used it shows *Own plan* with the same days.

## Backup, reset, privacy, switching off

- [ ] TP-80 Duplicate the quiz: same plan, no rounds of people.
- [ ] TP-81 Back up the course with users and restore it as a new one: rounds, results and exemptions are there, `mira` can go on. No messages
  about rounds that were open before.
- [ ] TP-82 Reset the course with the quiz attempts and a start date one week later: no rounds, class dates one week later, calendar empty.
- [ ] TP-83 Delete a group that is exempt: the exemption is gone.
- [ ] TP-84 Ask for the data of `mira` with the privacy tools: rounds and the reason of her own exemption are in the export. Delete her data:
  plan, rounds and calendar entry are gone.
- [ ] TP-85 Switch the rounds off while `mira` waits: the quiz opens at once. Switch them on again: her rounds are still there.
- [ ] TP-86 Uninstall the plugin: quiz, attempts and grades stay, no calendar entry is left.

## The line on the quiz page

- [ ] TP-30 Look at the page with an open, a waiting, a passed and a finished round at 390 and 1366 pixels, light and dark.
- [ ] TP-31 Thirty rounds: small dots without dates, and the page does not scroll sideways on a phone.
- [ ] TP-32 A screen reader reads the line as one sentence per round.
- [ ] TP-33 `teacher` sees the plan in words instead of the line, and a hint when the grade comes from the last attempt.

## Real trial

Two scripts in `tests/trial/` play what nobody can wait for. Use a test site that may be thrown away: they make courses and people and leave
them there.

```
MOODLE_SITE=/path/to/moodle php tests/trial/term.php --people=120
MOODLE_SITE=/path/to/moodle php tests/trial/load.php --people=2000
```

- [ ] TP-90 A term. 120 students in six groups, one in ten living in New York, three quizzes with different plans, 84 days. Four kinds of
  students: eager, steady, late and rare. Cron runs three times a day. Each time somebody opens a quiz, the script compares what the quiz
  page allows with what the plan promises. Pass: `faults: 0`.
- [ ] TP-91 A lecture hall. One round opens for 2,000 people in the same minute. Pass: plans, calendar and messages are done within one
  interval of ten minutes, and the gate adds less than 0.1 seconds to the quiz page of one person.
- [ ] TP-92 Afterwards open the staff page of a quiz from TP-90 as a teacher and as a tutor of one lab: table, filter, download and results
  by question at 390 and 1366 pixels.
- [ ] TP-93 Stop cron for two days in the middle of a plan. Rounds still open on their day. When cron is back, each person gets one message
  and not one for each day.
- [ ] TP-94 Everything in the staff page with the keyboard only, including the menu of a row.

Measured figures are in the [test report](TEST_REPORT.md).

## Tracing a fault

| What somebody reports | Where to look |
|:--|:--|
| "The quiz does not open" | *Rounds of the participants*: state and day. Then *Attempts allowed*, the closing date of the quiz, and overrides |
| "My round opens on another day than my friend's" | Normal in a personal plan. Otherwise compare the time zones in both profiles |
| "I got no message" | Is cron running? The tasks *Update the plans of spaced quiz rounds* and *Tell people about open quiz rounds* in the task log, then the notification settings of the person. No message goes out at night |
| "A round is missing after I changed the days" | The form only changes the plans of people who have begun when the box for it is ticked |
| "The next round did not move after a bad result" | Marks hidden in the review options or in the gradebook, or a question still waiting for a grade |

A report needs the versions of Moodle and the plugin, the plan of the quiz, the time zone of the person, the day they expected and the day they saw.
