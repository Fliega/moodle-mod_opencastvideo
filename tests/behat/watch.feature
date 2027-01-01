@mod @mod_opencastvideo @javascript
Feature: Learners watch lectures and work with them
  In order to learn from a recording
  As a learner
  I need to watch, search, note and ask at the right moment

  Background:
    Given the Opencast test server is connected
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher  | Sarah     | Jenkins  |
      | anna     | Anna      | Muster   |
    And the following "courses" exist:
      | fullname         | shortname | enablecompletion |
      | Algorithms & Co. | ALGO      | 1                |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | ALGO   | editingteacher |
      | anna    | ALGO   | student        |
    And the following "activities" exist:
      | activity      | name            | course | idnumber | oceventid     | completion | completionwatchpct |
      | opencastvideo | Lecture 1       | ALGO   | v1       | video-sorting | 2          | 15                 |

  Scenario: Two streams play together, and the progress leads to completion
    Given I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    When I play the video
    Then I should see 2 streams of the video
    And I wait until the video is at second 12
    And I am on "Algorithms & Co." course homepage
    And I am on the "Lecture 1" "opencastvideo activity" page
    And I should see "Resume at 0:"
    And the "Watch 15% of the video" completion condition of "Lecture 1" is displayed as "done"

  Scenario: The transcript leads to a moment
    Given I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    Then I should see "Welcome to this short lecture about sorting."
    When I click on "Merge sort splits the list & joins the halves again" "button"
    Then I wait until the video is at second 21
    And I set the field "Search the transcript" to "summary"
    And I should see "use merge sort for long lists"
    And I should not see "Welcome to this short lecture"

  Scenario: Notes are private and keep the slide
    Given I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    And I play the video
    When I click on "Slide to notes" "button"
    Then I should see "Slide at 0:0"
    And I click on "[data-tab='notes']" "css_element"
    And "[data-pane='notes'] img" "css_element" should be visible
    And I set the field "Write a note for this moment" to "Remember n<5 & m>2"
    And I click on "Save" "button" in the "[data-pane='notes']" "css_element"
    And I should see "Remember n<5 & m>2" in the "[data-pane='notes']" "css_element"
    And I log out
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as teacher
    And I click on "[data-tab='notes']" "css_element"
    And I should not see "Remember"

  Scenario: A question at a moment is answered by the teacher
    Given I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    When I click on "[data-tab='questions']" "css_element"
    And I set the field "Ask about this moment" to "Why is n<5 & m>2 a problem?"
    And I click on "Ask" "button"
    Then I should see "Why is n<5 & m>2 a problem?" in the "[data-pane='questions']" "css_element"
    And I log out
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as teacher
    And I click on "[data-tab='questions']" "css_element"
    And I click on "Reply" "button"
    And I set the field "Write a reply" to "Because the list is short."
    And I click on "Send" "button"
    And I should see "Because the list is short."
    And I click on "Mark as answered" "button"
    And I should see "Answered" in the "[data-pane='questions']" "css_element"
    And I log out
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    And I click on "[data-tab='questions']" "css_element"
    And I should see "Because the list is short."

  Scenario: The search of the course finds what was said and shown
    Given the following "activities" exist:
      | activity      | name           | course | idnumber | oceventid    | displaymode | ocseriesid        |
      | opencastvideo | Course videos  | ALGO   | hub      |              | hub         |                   |
      | opencastvideo | All recordings | ALGO   | s1       |              | series      | series-algorithms |
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    And I should see "Merge sort splits the list"
    When I am on the "Course videos" "opencastvideo activity" page
    Then I should see "Lecture 1"
    And I should see "All recordings"
    And I set the field "Search in everything that was said or shown" to "halves"
    And I press the enter key
    And I should see "joins the halves again"
    And I am on the "All recordings" "opencastvideo activity" page
    And I should see "Graphs & trees"

  @accessibility
  Scenario: The page of a video is accessible
    Given I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    And I should see "Welcome to this short lecture about sorting."
    Then the page should meet accessibility standards
    And I play the video
    And I click on "[data-tab='questions']" "css_element"
    And the page should meet accessibility standards

  Scenario: What somebody has typed stays on the page when the login has ended
    Given I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    And I should see "Welcome to this short lecture about sorting."
    And I click on "[data-tab='notes']" "css_element"
    And I set the field "Write a note for this moment" to "Remember n<5 & m>2"
    When the session of "anna" ends during the video
    And I click on "Save" "button" in the "[data-pane='notes']" "css_element"
    Then I should see "You are not logged in any more" in the "[data-region='toast']" "css_element"
    And the field "Write a note for this moment" matches value "Remember n<5 & m>2"
    And I click on "[data-tab='questions']" "css_element"
    And I set the field "Ask about this moment" to "Is p<0.05 enough?"
    And I click on "Ask" "button"
    And the field "Ask about this moment" matches value "Is p<0.05 enough?"
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    And I click on "[data-tab='notes']" "css_element"
    And I set the field "Write a note for this moment" to "Remember n<5 & m>2"
    And I click on "Save" "button" in the "[data-pane='notes']" "css_element"
    And I should see "Remember n<5 & m>2" in the "[data-pane='notes'] .ocv-item" "css_element"
