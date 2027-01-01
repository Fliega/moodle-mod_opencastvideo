@mod @mod_opencastvideo @javascript
Feature: Teachers add and prepare videos
  In order to use recordings in my course
  As a teacher
  I need to choose, upload and prepare them without help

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
    And the Opencast series is used in course "ALGO"

  Scenario: Add a video that is in Opencast already
    Given I log in as "teacher"
    When I add a opencastvideo activity to course "Algorithms & Co." section "1"
    And I set the field "Name" to "Sorting & more"
    And I set the field "Video" to "Sorting lists"
    And I press "Save and display"
    Then I should see "Sorting & more"
    And I should see "Welcome to this short lecture about sorting."
    And I should not see "Internal meeting"

  @accessibility
  Scenario: Chapters and a poll appear for learners
    Given the following "activities" exist:
      | activity      | name      | course | idnumber | oceventid     |
      | opencastvideo | Lecture 1 | ALGO   | v1       | video-sorting |
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as teacher
    And I follow "Studio"
    When I click on "Suggest from slides" "button"
    And I click on "Save chapters" "button"
    Then I should see "Saved."
    And I click on "Add poll" "button"
    And I set the field with xpath "//input[@aria-label='Time of the poll']" to "0:02"
    And I set the field "Question" to "Is that clear?"
    And I set the field "Answer 1" to "Yes"
    And I set the field "Answer 2" to "No"
    And I click on "Save poll" "button"
    And I should see "Is that clear?" in the "[data-region='pollrows']" "css_element"
    And the page should meet accessibility standards
    And I log out
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    And I should see "Merge sort" in the "[data-region='chapters']" "css_element"
    And I play the video
    And I should see "Is that clear?"
    And the video should be paused
    And I click on "No" "button" in the "[data-region='overlay']" "css_element"
    And I should see "100%" in the "[data-region='overlay']" "css_element"

  @accessibility
  Scenario: A series of others is shown, but takes no uploads
    Given the following "activities" exist:
      | activity      | name     | course | idnumber | displaymode | ocseriesid        | oceventid |
      | opencastvideo | Lectures | ALGO   | v1       | series      | series-algorithms |           |
    When I am on the "Lectures" "opencastvideo activity" page logged in as teacher
    And I follow "Studio"
    Then I should see "This activity shows a series that belongs to others"
    And I should not see "Upload a recording"
    And the page should meet accessibility standards

  Scenario: Upload a recording into an empty activity
    Given the following "activities" exist:
      | activity      | name      | course | idnumber | oceventid |
      | opencastvideo | Lecture 7 | ALGO   | v7       | -         |
    And I am on the "Lecture 7" "opencastvideo activity" page logged in as teacher
    When I follow "Upload a video"
    And I choose the recording "presenter.mp4" for the upload
    And I set the field "Title" to "Heaps & queues"
    And I click on "Upload" "button" in the "[data-region='uploaddetails']" "css_element"
    Then I should see "Heaps & queues" in the "[data-region='uploads']" "css_element"
    And I should see "Waiting to be sent to Opencast"
    And I run all adhoc tasks
    And I run the scheduled task "\mod_opencastvideo\task\sync_videos"
    And I log out
    And I am on the "Lecture 7" "opencastvideo activity" page logged in as anna
    And I play the video

  Scenario: A guest watches with a link, and the link can be ended
    Given the following config values are set as admin:
      | guestlinks | 1 | mod_opencastvideo |
    And the following "activities" exist:
      | activity      | name      | course | idnumber | oceventid     |
      | opencastvideo | Lecture 1 | ALGO   | v1       | video-sorting |
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as teacher
    And I follow "Studio"
    When I set the field "Who is it for?" to "External examiner"
    And I click on "Create link" "button"
    And I should see "Copy it now."
    And I open the address in "guestlink" without a login
    Then I should see "Sorting lists"
    And I should see "This link works until"
    And I play the video
    And I should not see "Lecture 1"

  @accessibility
  Scenario: The report shows who has watched
    Given the following "activities" exist:
      | activity      | name      | course | idnumber | oceventid     |
      | opencastvideo | Lecture 1 | ALGO   | v1       | video-sorting |
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as anna
    And I play the video
    And I wait until the video is at second 12
    And I am on "Algorithms & Co." course homepage
    And I log out
    When I am on the "Lecture 1" "opencastvideo activity" page logged in as teacher
    And I navigate to "Watch report" in current page administration
    Then I should see "Anna Muster"
    And I should see "Where people stay, come back and leave"
    And the page should meet accessibility standards

  Scenario: The video plays inside of another page
    Given the following "activities" exist:
      | activity      | name      | course | idnumber | oceventid     |
      | opencastvideo | Lecture 1 | ALGO   | v1       | video-sorting |
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as teacher
    And I follow "Studio"
    When I open the page of the embed code
    And I play the video
    Then I should see 2 streams of the video

  Scenario: Chapters and the chosen recording stay on the page when the login has ended
    Given the following "activities" exist:
      | activity      | name      | course | idnumber | oceventid     |
      | opencastvideo | Lecture 1 | ALGO   | v1       | video-sorting |
      | opencastvideo | Lecture 7 | ALGO   | v7       | -             |
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as teacher
    And I follow "Studio"
    And I click on "Add chapter" "button"
    And I set the field "Title of the chapter" to "Why p<0.05 & n>30"
    When the session of "teacher" ends during the video
    And I click on "Save chapters" "button"
    Then I should see "You are not logged in any more" in the "[data-region='toast']" "css_element"
    And the field "Title of the chapter" matches value "Why p<0.05 & n>30"
    And I am on the "Lecture 7" "opencastvideo activity" page logged in as teacher
    And I follow "Upload a video"
    And I choose the recording "presenter.mp4" for the upload
    And the session of "teacher" ends during the video
    And I click on "Upload" "button" in the "[data-region='uploaddetails']" "css_element"
    And I should see "You are not logged in any more" in the ".modal-body" "css_element"
    And I click on "OK" "button" in the ".modal-dialog" "css_element"
    And I should see "presenter.mp4" in the "[data-region='clips']" "css_element"

  Scenario: With separate groups the report shows a teacher only the own group
    Given the following "users" exist:
      | username | firstname | lastname |
      | ben      | Ben       | Okafor   |
      | tutor    | Tara      | Tutor    |
    And the following "course enrolments" exist:
      | user  | course | role    |
      | ben   | ALGO   | student |
      | tutor | ALGO   | teacher |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | ALGO   | GA       |
      | Group B | ALGO   | GB       |
    And the following "group members" exist:
      | user  | group |
      | anna  | GA    |
      | tutor | GA    |
      | ben   | GB    |
    And the following "activities" exist:
      | activity      | name      | course | idnumber | oceventid     | groupmode |
      | opencastvideo | Lecture 1 | ALGO   | v1       | video-sorting | 1         |
    When I am on the "Lecture 1" "opencastvideo activity" page logged in as tutor
    And I navigate to "Watch report" in current page administration
    Then I should see "Anna Muster"
    And I should not see "Ben Okafor"
    And I am on the "Lecture 1" "opencastvideo activity" page logged in as teacher
    And I navigate to "Watch report" in current page administration
    And I should see "Ben Okafor"
