@mod @mod_quiz @quizaccess @quizaccess_spaced
Feature: A quiz that comes back in rounds
  In order to keep what was learnt
  As a student
  I need the same quiz again in growing distances

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | lehrer   | Jonas     | Keller   |
      | mira     | Mira      | Brandt   |
    And the following "courses" exist:
      | fullname       | shortname |
      | Circuits A & B | CIRC      |
    And the following "course enrolments" exist:
      | user   | course | role           |
      | lehrer | CIRC   | editingteacher |
      | mira   | CIRC   | student        |
    And the following "activities" exist:
      | activity | name            | course | idnumber | attempts |
      | quiz     | Ohm & Kirchhoff | CIRC   | ohm      | 0        |
    And the following "question categories" exist:
      | contextlevel    | reference | name    |
      | Activity module | ohm       | Voltage |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext                    |
      | Voltage          | truefalse | V1   | Voltage is measured in parallel |
    And quiz "Ohm & Kirchhoff" contains the following questions:
      | question | page |
      | V1       | 1    |

  @javascript
  Scenario: A teacher chooses a plan and a student waits for round 2
    Given I am on the "Ohm & Kirchhoff" "quiz activity editing" page logged in as "lehrer"
    And I expand all fieldsets
    And I should not see "Keep it fresh"
    When I set the field "Spread over several rounds" to "Yes"
    Then the field "Plan" matches value "Keep it fresh: again after 2, 7, 21 and 60 days"
    And I should not see "Days a round stays open"
    And I should not see "Day of the exam"
    And I set the field "Plan" to "Exam in six weeks: five rounds before a date, the same days for everybody"
    And I should see "Day of the exam"
    And I should not see "Round 1 begins"
    And I set the field "Plan" to "Own plan"
    And I set the following fields to these values:
      | Days between the rounds | 3, 10 |
      | Days a round stays open | 4     |
    And I press "Save and display"
    And I should see "This quiz comes back in 3 rounds. Days between them: 3, 10."
    And user "mira" has attempted "Ohm & Kirchhoff" with responses:
      | slot | response |
      | 1    | True     |
    And I am on the "Ohm & Kirchhoff" "quiz activity" page logged in as "mira"
    And I should see "Next: round 2 of 3 on"
    And I should see "Round 2 of 3 opens on"
    And "Re-attempt quiz" "button" should not exist
    And I follow "My rounds"
    And I should see "All rounds"
    And I press "Pause my rounds"
    And I should see "Your rounds are paused."
    And I press "Go on"
    And I should see "Your rounds go on."
    And I should see "Pauses you have left: 2"
    And I should see "100 %"
    And I follow "All my quiz rounds"
    And I should see "Circuits A & B"
    And I should see "Next: round 2 of 3 on"
    And I am on the "mira" "user > profile" page
    And I should see "My quiz rounds"

  Scenario: The plan needs enough attempts
    Given I am on the "Ohm & Kirchhoff" "quiz activity editing" page logged in as "lehrer"
    When I set the following fields to these values:
      | Spread over several rounds | Yes |
      | Attempts allowed           | 2   |
    And I press "Save and display"
    Then I should see "These rounds need attempts: 5. The quiz allows: 2."

  Scenario: A teacher has no rounds of their own
    Given I am on the "Ohm & Kirchhoff" "quiz activity editing" page logged in as "lehrer"
    And I set the field "Spread over several rounds" to "Yes"
    And I press "Save and display"
    Then I should see "This quiz comes back in 5 rounds"
    And "My rounds" "link" should not exist

  Scenario: Staff let somebody through and take it back
    Given the following "activities" exist:
      | activity | name    | course | idnumber | attempts | spaced_enabled | spaced_distances |
      | quiz     | Filters | CIRC   | sem      | 0        | 1              | 2, 7             |
    And I am on the "Filters" "quiz activity" page logged in as "lehrer"
    When I follow "Rounds of the participants"
    Then I should see "Not begun" in the "Mira Brandt" "table_row"
    And I press "Let through at any time" action in the "Mira Brandt" report row
    And I set the field "Reason" to "Exchange term"
    And I press "Let through at any time"
    And I should see "Done. The quiz is open without waiting."
    And I should see "Exempt" in the "Mira Brandt" "table_row"
    And I should see "Exchange term"
    And I press "End the exemption Mira Brandt"
    And I should see "Nobody is exempt from the rounds."

  @javascript @accessibility
  Scenario: The pages can be used by everybody
    Given the following "activities" exist:
      | activity | name    | course | idnumber | attempts | spaced_enabled | spaced_distances |
      | quiz     | Filters | CIRC   | filters  | 0        | 1              | 2, 7             |
    And quiz "Filters" contains the following questions:
      | question | page |
      | V1       | 1    |
    And user "mira" has attempted "Filters" with responses:
      | slot | response |
      | 1    | True     |
    When I am on the "Filters" "quiz activity" page logged in as "mira"
    Then the "region-main" "region" should meet accessibility standards
    And I follow "My rounds"
    And the "region-main" "region" should meet accessibility standards
    And I follow "All my quiz rounds"
    And the "region-main" "region" should meet accessibility standards
    And I am on the "Filters" "quiz activity" page logged in as "lehrer"
    And I follow "Rounds of the participants"
    And the "region-main" "region" should meet accessibility standards
