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

A pass ends with `OK` and names no skipped test. The browser tests:

```
vendor/bin/behat --config <behat data>/behatrun/behat/behat.yml --tags=@quizaccess_spaced
```

## Setting up

- [ ] TP-01 `teacher` opens the settings of the quiz, *Extra restrictions on attempts*. *Spread over several rounds* is off and the
  other fields of the rule are hidden. Switch it on: the plan *Keep it fresh* is chosen and no field for days is shown.
- [ ] TP-02 Set *Attempts allowed* to 3 and save. The form names the five attempts that are needed. Set it to unlimited: it saves.
- [ ] TP-03 Choose *Own plan* and write "soon" into the days. The form says what it wants to read.
- [ ] TP-04 Save the quiz as a teacher without *Change the rounds of a quiz*. The fields are missing and the rounds stay as they were.

- [ ] TP-05 Choose *Exam in six weeks*: one date field is left, *Day of the exam*. Save with a day two months ahead. `mira` reads the
  day of round 1, which is 41 days before the exam.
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
- [ ] TP-26 Enrol a student in the middle of a plan with the same days for everybody. Rounds that are over are left out, not missed.
- [ ] TP-27 Begin with a pass and hide the marks in the review options. The plan does not begin before `mira` may see the result.
- [ ] TP-28 Give `mira` the time zone of Auckland. Her rounds open at midnight there.

## Results, rewards and the pause

Use *Own plan*. The fields for this part are under *Show more*.

- [ ] TP-40 *Result moves the next round* on "clearly", eight days: after 100 % the next round is twelve days away, after 0 % four.
- [ ] TP-41 The same with the marks hidden in the review options, or the quiz hidden in the gradebook: eight days for everybody.
- [ ] TP-42 An essay question: the next round keeps its eight days until the teacher has graded, then it moves. Once its day has come it stays.
- [ ] TP-43 Reward after two rounds, *one missed round is forgiven*: do two, miss one. It shows a wave and the word "Forgiven".
- [ ] TP-44 Miss one first and do two afterwards: the missed one is forgiven then.
- [ ] TP-45 Reward *extra practice attempt*: after two rounds in time the quiz has its button again. After one attempt it is gone.
- [ ] TP-46 Press the button for the extra attempt in two windows. There is one attempt.
- [ ] TP-47 *A missed round* "brings the next round closer": after a missed one, eight days become four.
- [ ] TP-48 `mira` opens *My rounds* and pauses. The quiz says so. Two weeks later she goes on: nothing was missed, all dates moved by 14 days.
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
