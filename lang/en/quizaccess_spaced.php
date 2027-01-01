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

$string['about'] = 'about {$a}';
$string['adapt'] = 'Result moves the next round';
$string['adapt_gentle'] = 'Gently: a quarter later or sooner';
$string['adapt_help'] = 'After a strong round (80 % or more) the next one comes later, after a weak one (below 50 %) sooner. This counts only when the person may see the marks, because the next date would give a hidden result away. Plans with the same days for everybody do not move.';
$string['adapt_off'] = 'No, the days stay as planned';
$string['adapt_strong'] = 'Clearly: half later or sooner';
$string['alldone'] = 'All rounds of this quiz are over ({$a}). There is nothing more to do here.';
$string['allrounds'] = 'All rounds';
$string['answers'] = 'Answers: {$a}';
$string['backtoquiz'] = 'Back to the quiz';
$string['calendar'] = 'Put the next round into the calendar';
$string['calendar_help'] = 'Each person sees the day of the next round in the own calendar. The entry moves with the plan and goes when the round is done.';
$string['description'] = 'This quiz comes back in {$a->total} rounds. Days between them: {$a->distances}.';
$string['distances'] = 'Days between the rounds';
$string['distances_help'] = 'How many days pass from one round to the next, for example 2, 7, 21, 60. That makes five rounds: the first attempt and four more. A round opens at the start of the day.';
$string['enabled'] = 'Spread over several rounds';
$string['enabled_help'] = 'The same quiz opens again in growing distances. Between two rounds it stays closed and says when it opens next. An attempt that is running is never interrupted. Switching this off opens the quiz again and keeps the plans of the people.';
$string['errorattempts'] = 'These rounds need attempts: {$a->needed}. The quiz allows: {$a->allowed}. Set "Attempts allowed" to unlimited or to a higher number.';
$string['errordistances'] = 'Write whole numbers of days separated by commas, for example 2, 7, 21, 60. Up to {$a->count} numbers from 1 to {$a->days}.';
$string['errorpass'] = 'Set a "Grade to pass" for this quiz, or let the plan begin with the first attempt.';
$string['errorsiteplan'] = 'This line cannot be read: {$a}';
$string['errorwindow'] = 'Write a whole number of days from 0 to {$a->days}. With 0 a round stays open until it is done.';
$string['event_exemption_created'] = 'Exemption from quiz rounds added';
$string['event_exemption_deleted'] = 'Exemption from quiz rounds removed';
$string['event_round_opened'] = 'Quiz round opened early';
$string['eventname'] = '{$a->quiz}: round {$a->round}';
$string['everybody'] = 'People who have begun';
$string['everybody_help'] = 'Without the tick, new settings hold only for people who have not begun. With it, the next round of everybody gets a new date. Rounds that are over stay as they are, and nobody misses a round through the change.';
$string['everybody_label'] = 'Change their plans too. In the middle of a plan now: {$a}';
$string['examdate'] = 'Day of the exam';
$string['exempt'] = 'Let through at any time';
$string['exemptgroup'] = 'Let a group through';
$string['exemptionadded'] = 'Done. The quiz is open without waiting.';
$string['exemptionremoved'] = 'The rounds count again. Nothing was missed in the meantime.';
$string['exemptions'] = 'Exemptions';
$string['exemptreason'] = 'Reason';
$string['exemptreasonnote'] = 'The person or the group concerned can read the reason on the quiz page. Please leave out anything private, such as an illness.';
$string['exemptwho'] = 'Person';
$string['extraleft'] = 'Extra practice attempts you can use between two rounds: {$a}';
$string['forgiveleft'] = 'Missed rounds that will be forgiven: {$a}';
$string['hintgrademethod'] = 'The grade is taken from the last attempt, so a weak round can lower it. "Highest grade" avoids that.';
$string['hintrandom'] = 'Each round shows the same questions. Questions drawn at random from a category train the subject instead of the answers.';
$string['intime'] = 'Rounds in time: {$a}';
$string['ispaused'] = 'You have paused your rounds. Go on under "My rounds" and the quiz opens again when the next round is due.';
$string['messagefooter'] = 'All my quiz rounds';
$string['messagelast'] = 'Round {$a->round} of "{$a->quiz}" ({$a->course}) is open until {$a->closes}.';
$string['messageopen'] = 'Round {$a->round} of "{$a->quiz}" ({$a->course}) is open.';
$string['messageprovider:round'] = 'A quiz round is open or closes soon';
$string['messages'] = 'Tell people about their rounds';
$string['messages_help'] = 'One message when a round opens and one on its last day, if it has not been done. Rounds of several quizzes come in one message. Nothing is sent between 21:00 and 7:00 in the time zone of the person.';
$string['messageuntil'] = 'Round {$a->round} of "{$a->quiz}" ({$a->course}) is open. You have time until {$a->closes}.';
$string['milestone'] = 'Rounds in time until a reward';
$string['milestone_0'] = 'No rewards';
$string['milestone_help'] = 'After this many rounds in time a person earns something that helps: a missed round is forgiven, or the quiz opens once more between two rounds for practice. There are no points and no ranking, and other students do not see it.';
$string['missed'] = 'A missed round';
$string['missed_counts'] = 'Takes one off on the way to the next reward';
$string['missed_go'] = 'Passes, and the plan goes on';
$string['missed_help'] = 'The plan never starts again from the beginning. Here you choose whether a missed round has another effect.';
$string['missed_sooner'] = 'Brings the next round closer: half the days';
$string['myrounds'] = 'My rounds';
$string['nextround'] = 'Round {$a->round} of {$a->total} opens on {$a->date}.';
$string['nexttoolate'] = 'Round {$a->round} of {$a->total} would open on {$a->date}, but the quiz closes before that day.';
$string['nochange'] = 'Nothing was changed. The page was out of date, or an attempt is still running.';
$string['noexemptions'] = 'Nobody is exempt from the rounds.';
$string['nogroupofyours'] = 'You are not in any group of this quiz, so there is nobody to show here.';
$string['nogroups'] = 'There is no group you can choose here.';
$string['nopauseleft'] = 'You have used all pauses of this plan.';
$string['notspaced'] = 'This quiz does not come back in rounds.';
$string['openednow'] = 'The round is open now.';
$string['opennow'] = 'Open the next round now';
$string['opennowconfirm'] = 'Open the next round of {$a} now? It still closes on the planned day.';
$string['openuntil'] = 'open until {$a}';
$string['overview'] = 'My quiz rounds';
$string['overview_coming'] = 'Next';
$string['overview_open'] = 'Open now';
$string['overview_over'] = 'Finished';
$string['overviewempty'] = 'You have no quiz rounds yet. They begin with the first attempt at a quiz that comes back in rounds.';
$string['overviewlink'] = 'All my quiz rounds';
$string['pacelater'] = 'The last round went well, so this one comes later.';
$string['pacesooner'] = 'This round comes sooner than planned, so that you can catch up.';
$string['panelbegin'] = 'Round 1 of {$a->total} begins with your first attempt.';
$string['paneldone'] = 'All {$a->total} rounds are over.';
$string['panelextra'] = 'You have earned an extra practice attempt. You can use it until then.';
$string['panelforgiven'] = 'Round {$a} has passed. It is forgiven, because you have been in time so often.';
$string['panelminutes'] = 'Minutes the last round took you: {$a}';
$string['panelmissed'] = 'Round {$a} has passed. The plan simply goes on.';
$string['panelopen'] = 'Round {$a->round} of {$a->total} is open.';
$string['panelopenuntil'] = 'Round {$a->round} of {$a->total} is open until {$a->closes}.';
$string['panelpaused'] = 'Your rounds are paused.';
$string['panelwait'] = 'Next: round {$a->round} of {$a->total} on {$a->opens}.';
$string['pause'] = 'Pause my rounds';
$string['paused'] = 'Your rounds are paused. Nothing opens and nothing is missed.';
$string['pausedsince'] = 'Paused since {$a}. Nothing opens and nothing is missed until you go on.';
$string['pausefixed'] = 'Ill or away? While you pause, no round counts as missed. Your course has the same days for everybody, so rounds of that time are left out afterwards. Pauses you have left: {$a}';
$string['pausepersonal'] = 'Ill or away? While you pause, no round counts as missed, and afterwards all your dates move by the days of the pause. Pauses you have left: {$a}';
$string['pauses'] = 'Pauses a student can take';
$string['pauses_0'] = 'None';
$string['pauses_help'] = 'For illness or holidays. A student pauses without giving a reason and goes on at any time.';
$string['pausetitle'] = 'Pause';
$string['people_closes'] = 'Closes';
$string['people_exempt'] = 'Exempt';
$string['people_intime'] = 'In time';
$string['people_missed'] = 'Missed';
$string['people_none'] = 'Not begun';
$string['people_open'] = 'Round open';
$string['people_opens'] = 'Opens';
$string['people_over'] = 'Finished';
$string['people_paused'] = 'Paused';
$string['people_round'] = 'Round';
$string['people_state'] = 'State';
$string['people_waiting'] = 'Waiting';
$string['pluginname'] = 'Spaced quiz rounds';
$string['preset'] = 'Plan';
$string['preset_exam'] = 'Exam in six weeks: five rounds before a date, the same days for everybody';
$string['preset_fresh'] = 'Keep it fresh: again after 2, 7, 21 and 60 days';
$string['preset_help'] = 'A ready-made plan for a situation. In "Keep it fresh" a round stays open for 7 days, in "Exam in six weeks" for up to 5 and in "Yearly training" for 30. Choose "Own plan" to set the days and everything else yourself.';
$string['preset_own'] = 'Own plan';
$string['preset_yearly'] = 'Yearly training: once a year, five times';
$string['privacy:metadata:calendar'] = 'The day of the next round is put into the calendar of the person.';
$string['privacy:metadata:exempt'] = 'People and groups who may start at any time.';
$string['privacy:metadata:exempt:reason'] = 'The reason that staff gave.';
$string['privacy:metadata:exempt:timecreated'] = 'When it was added.';
$string['privacy:metadata:exempt:userid'] = 'The person.';
$string['privacy:metadata:exempt:usermodified'] = 'The member of staff.';
$string['privacy:metadata:message'] = 'People are told when a round opens and on its last day.';
$string['privacy:metadata:plan'] = 'The rounds of one person in one quiz.';
$string['privacy:metadata:plan:pausedsince'] = 'When the person paused.';
$string['privacy:metadata:plan:pausesused'] = 'How many pauses were taken.';
$string['privacy:metadata:plan:rules'] = 'The days that held when the person began.';
$string['privacy:metadata:plan:state'] = 'Whether the rounds run, are paused or are finished.';
$string['privacy:metadata:plan:timecreated'] = 'When the plan began.';
$string['privacy:metadata:plan:userid'] = 'The person.';
$string['privacy:metadata:round'] = 'The rounds that are over, and the next one.';
$string['privacy:metadata:round:attemptid'] = 'The attempt that belongs to it.';
$string['privacy:metadata:round:closes'] = 'When it closes.';
$string['privacy:metadata:round:number'] = 'Number of the round.';
$string['privacy:metadata:round:opens'] = 'When it opens.';
$string['privacy:metadata:round:pace'] = 'How much sooner or later than planned the round comes.';
$string['privacy:metadata:round:state'] = 'Whether it was done in time or missed.';
$string['privacy:metadata:round:timedone'] = 'When it was done.';
$string['privacy:metadata:round:toldclose'] = 'When the person was told that it closes soon.';
$string['privacy:metadata:round:toldopen'] = 'When the person was told that it is open.';
$string['report'] = 'Rounds of the participants';
$string['resume'] = 'Go on';
$string['resumed'] = 'Your rounds go on.';
$string['retention'] = 'Results by question';
$string['retention_desc'] = 'Average result of each question in each round. It counts the people who did that round, so later rounds can have fewer answers. Questions that still need a grade are left out.';
$string['retentionempty'] = 'No round has been graded yet.';
$string['reward'] = 'Reward';
$string['reward_both'] = 'Both';
$string['reward_extra'] = 'An extra practice attempt between two rounds';
$string['reward_forgive'] = 'One missed round is forgiven';
$string['reward_help'] = 'A forgiven round counts as if it had not been missed. An extra practice attempt opens the quiz once more before the next round. With a limit of attempts, the quiz needs attempts for it.';
$string['rhythm'] = 'Your rhythm';
$string['roundnumber'] = 'Round {$a}';
$string['roundof'] = '{$a->round} of {$a->total}';
$string['siteplans'] = 'Plans of this site';
$string['siteplans_desc'] = 'One plan per line: name, days between the rounds, and days a round stays open (0 until it is done), separated by |. Example: Weekly practice | 7, 7, 7 | 3. Teachers find these plans beside the ready-made ones. A quiz keeps its days when a plan is changed or removed here.';
$string['spaced:exempt'] = 'Let people through the rounds of a quiz';
$string['spaced:manage'] = 'Change the rounds of a quiz';
$string['spaced:viewreport'] = 'See the rounds of the participants';
$string['start_attempt'] = 'With the first attempt of each person';
$string['start_date'] = 'On a date, the same days for everybody';
$string['start_exam'] = 'Counted back from an exam, the same days for everybody';
$string['start_pass'] = 'With the first attempt that passes';
$string['startdate'] = 'Date';
$string['startdate_help'] = 'The day of round 1, or the day of the exam. Counted back from an exam, the last round opens two days before it.';
$string['startmode'] = 'Round 1 begins';
$string['startmode_help'] = 'With the first attempt, each person has own dates. With the first attempt that passes, people practise freely until they pass and the rounds start then. This counts only once the person may see the result. With a date, the whole class has the same days, and rounds that were over before somebody joined are left out.';
$string['state_ahead'] = 'Ahead';
$string['state_done'] = 'Done';
$string['state_forgiven'] = 'Forgiven';
$string['state_missed'] = 'Passed';
$string['state_now'] = 'Open now';
$string['state_skipped'] = 'Left out';
$string['step_ahead'] = 'Round {$a->round}: {$a->date}.';
$string['step_done'] = 'Round {$a->round}: done on {$a->date}.';
$string['step_forgiven'] = 'Round {$a->round}: passed and forgiven, {$a->date}.';
$string['step_missed'] = 'Round {$a->round}: passed, {$a->date}.';
$string['step_now'] = 'Round {$a->round}: open now.';
$string['step_skipped'] = 'Round {$a->round}: left out.';
$string['strftimedaymonth'] = '%d %b';
$string['subjectlast'] = 'Last day for a round: {$a}';
$string['subjectmany'] = 'Quiz rounds for you: {$a}';
$string['subjectopen'] = 'A round is open: {$a}';
$string['tasksendmessages'] = 'Tell people about open quiz rounds';
$string['taskupdateplans'] = 'Update the plans of spaced quiz rounds';
$string['today'] = 'Today';
$string['togo_both'] = 'Rounds in time until one missed round is forgiven and you get an extra practice attempt: {$a}';
$string['togo_extra'] = 'Rounds in time until you get an extra practice attempt: {$a}';
$string['togo_forgive'] = 'Rounds in time until one missed round is forgiven: {$a}';
$string['unexempt'] = 'End the exemption';
$string['windowdays'] = 'Days a round stays open';
$string['windowdays_help'] = 'After this many days a round that was not done is over and the plan goes on with the next one. With 0 a round waits until it is done.';
$string['youareexempt'] = 'You can start at any time, without waiting for a round.';
