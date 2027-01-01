# Test plan

How to repeat the tests of Opencast Video, take over testing, or find the cause of a fault.

| Tester | Date | Plugin version | Moodle, PHP, database | Opencast | Browser and device | Site |
| --- | --- | --- | --- | --- | --- | --- |
| | | | | | | |

Boxes in the repository stay empty. Copy the file and tick your own copy.

- [Setup](#setup)
- [Test data](#test-data)
- [Automatic tests](#automatic-tests)
- [Smoke test](#smoke-test)
- [Cases](#cases)
- [Trial with a full class](#trial-with-a-full-class)
- [Figures](#figures)
- [Finding the cause of a fault](#finding-the-cause-of-a-fault)

## Setup

- Moodle 4.5 (lowest version) and 5.3 (highest version), PHP 8.3, PostgreSQL 17; unit tests also on MariaDB 11.8 and MySQL 8.4.
- Opencast 19, for example the image `quay.io/opencast/allinone:19` with OpenSearch. URL signing is on, see the
  [guide](GUIDE.md#protecting-the-files). Copy `opencast/moodle-join-clips.yaml` to `etc/workflows`.
- Chrome and Firefox. A real iPhone or iPad with Safari if there is one.
- Cron every minute, developer debugging on.
- In Moodle: the address of Opencast has to be allowed under *HTTP security*. Settings of the plugin: signing with a shared key,
  guest links on, `moodle-join-clips` as workflow for joining, `fast` under *More workflows*.

## Test data

| What | Details |
| --- | --- |
| Course | *Algorithms & Data Structures*, short name ALGO, end date in three months, completion on |
| Sarah Jenkins (`teacher`) | Editing teacher |
| Noah Okafor (`tutor`) | Non-editing teacher |
| Lena Fischer (`student`), Amir Rahimi (`student2`) | Students |
| One learner named `<b>Ann</b> A & B` | Shows whether names are escaped |
| Recording *Dynamic Programming & Knapsack* | Under 2 minutes, camera and slides, 7 slides, English captions |
| Recordings *Hash Tables*, *Minimum Spanning Trees*, *Sorting in Linear Time* | About 20 seconds each, same series |
| Recording *Exam Review* | 30 minutes, about 370 sentences in the captions |
| Four clips | Two of the camera, two of the slides, 12 seconds each, with `camera` and `slides` in the names |
| Series | *CS-301 Algorithms & Data Structures* with all recordings |

Activities: *Lecture 11: Dynamic programming* (one video, goal 85 percent, grade 100), *All recordings of this term* (series),
*Course videos* (all course videos), *Lab introduction* (no video yet).

`tests/manual/class.php` enrols a class and gives it progress, questions, votes and marks:

```bash
php mod/opencastvideo/tests/manual/class.php --course=ALGO --learners=300
```

Use it on test sites only.

## Automatic tests

From the root of Moodle, with [PHPUnit](https://moodledev.io/general/development/tools/phpunit) and
[Behat](https://moodledev.io/general/development/tools/behat) set up. The tests bring a small server that answers like Opencast,
so no real one is needed.

```bash
vendor/bin/phpunit --testsuite mod_opencastvideo_testsuite
vendor/bin/phpunit --filter test_separate_groups mod/opencastvideo/tests/local/interactions_test.php
php admin/tool/behat/cli/run.php --tags=@mod_opencastvideo
php admin/tool/behat/cli/run.php --tags=@mod_opencastvideo --name="Chapters and a poll"
```

The tests of the JavaScript need only Node 22.15 or newer, no Moodle and no other package. From the folder of the plugin, in a clone
of the repository:

```bash
node --test 'tests/js/*.test.mjs'
```

A pass ends with `OK (... tests, ... assertions)` and with all scenarios passed; a run with skipped tests is not a pass. Static
checks run with [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/), see `.github/workflows/ci.yml`.

Cases marked **(auto)** have an automatic test for the main path. Try them by hand too before a release: the tests do not see
layout, sound or a real server.

## Smoke test

About 15 minutes, on a site that is set up.

- [ ] The connection check is green on every line.
- [ ] Lena opens *Lecture 11*, presses play, and sees slides and camera with sound.
- [ ] The transcript marks the sentence that is spoken. A click on another sentence jumps there.
- [ ] A search for `knapsack` in the transcript leaves only sentences with this word.
- [ ] *Slide to notes* saves a note with the right slide.
- [ ] A question appears in the list with the time of the video.
- [ ] After reloading the page, *Resume at* offers the last position.
- [ ] *Course videos* finds `capacity` in spoken text and on a slide, and opens the video at that place.
- [ ] Sarah uploads one short file to *Lab introduction* and gets a message when it is ready.
- [ ] *Suggest from slides* makes chapters, and Lena sees them.
- [ ] A poll stops the video, takes an answer and shows the result.
- [ ] The watch report shows Lena with her share.
- [ ] A guest link plays in a private window. After *End link* it does not.
- [ ] Phone, 390 pixels wide: no sideways scrolling, all buttons can be reached.
- [ ] No errors in the browser console and in the log of the web server.

## Cases

### Connection and settings (administrator)

- [ ] **TP-01 Wrong password.** Enter a wrong password and check the connection. The page says that Opencast does not accept the
  user name or the password, and does not show the password. **(auto)**
- [ ] **TP-02 Unprotected files.** Switch signing off in Opencast and in Moodle. The check warns that the file opens for everybody.
  Open the address of a video file in a private window to confirm it. **(auto)**
- [ ] **TP-03 Wrong key.** Change one character of the key. The check names the status and tells what to compare. Restore the key.
- [ ] **TP-04 Missing workflow.** Enter `does-not-exist` as workflow. The check names it. **(auto)**
- [ ] **TP-05 Blocked address.** Put the network of Opencast back on the *cURL blocked hosts list*. The check reports the problem
  and does not load forever.

### Watching (Lena)

- [ ] **TP-10 Layouts.** Make the slides large, then the camera, then show both again. Go to full screen and back. The bar of the
  player stays inside the picture.
- [ ] **TP-11 Resume.** Watch to about 0:40 and close the tab. Open the page on another device: *Resume at 0:40*, a few seconds
  more or less. **(auto)**
- [ ] **TP-12 Jumping does not count.** Drag to the end and let the last seconds play. The share stays below 20 percent and the
  activity is not completed. **(auto)**
- [ ] **TP-13 Goal.** Watch *Lecture 11* until the ring shows 85 percent. The activity is completed and the grade is 100. Watch a
  part again: nothing goes down. **(auto)**
- [ ] **TP-14 Double speed.** Play at 2x to the end. All parts count, also the first 40 seconds. **(auto)**
- [ ] **TP-15 Listen only.** The picture goes off, the sound goes on, the transcript still follows. Switch back at the same place.
- [ ] **TP-16 Skip pauses.** In *Lecture 11* there is a pause after "Pause here if you need a moment" that is shorter than
  15 seconds: it is not skipped. Take a recording with a longer gap in the captions: it is skipped, with a message.
- [ ] **TP-17 Link to a moment.** Copy a link at 0:35 and open it in a new tab: the video offers 0:35.
- [ ] **TP-18 No captions.** Open the joined clips. There is no tab *Transcript*, and *Notes* is open.
- [ ] **TP-19 Series.** *All recordings of this term* lists all recordings, newest at the end, with length and progress. At the end
  of one the next is offered.
- [ ] **TP-20 Video on two screens.** Open the same video in two tabs and play both. The share is not counted twice, and no error
  appears.
- [ ] **TP-21 Long pause.** Set *Valid for* to 60 seconds. Pause for two minutes and play on: the video goes on after a moment.
  Restore the setting.

### Notes, questions, polls, key moments

- [ ] **TP-30 Slide to notes.** Press it a moment after a slide has changed. The saved picture is the new slide. **(auto)**
- [ ] **TP-31 Export.** Download the notes as PDF and as Markdown. Times, texts and slides are there; `<b>` and `&` are shown as
  written. **(auto)**
- [ ] **TP-32 Notes are private.** Sarah and Amir find no trace of Lena's note, also not in the report. **(auto)**
- [ ] **TP-33 Question and reply.** Lena asks at 0:30, Sarah replies and marks it as answered. Both get a message whose link opens
  the question. **(auto)**
- [ ] **TP-34 Rights on questions.** Amir can reply to Lena's question, but not delete it or mark it as answered. **(auto)**
- [ ] **TP-35 Separate groups.** Set the activity to separate groups, with Lena in A and Amir in B. Amir does not see the question,
  the marks or the name of Lena. Noah, in no group, sees no learners. **(auto)**
- [ ] **TP-77 Replies in separate groups.** As TP-35. Sarah asks a question, Lena replies. Amir sees the question but not the reply,
  and poll results and key moments count only his own group. **(auto)**
- [ ] **TP-36 Poll in Firefox.** Move the mouse over the answers and click one. The answer is taken; the button of Firefox for
  picture-in-picture does not appear over the card. **(auto)**
- [ ] **TP-37 Poll in full screen.** The page leaves full screen and shows the poll.
- [ ] **TP-38 Changed poll.** Change the answers of a poll that has votes. The page warns, and the votes start again.
- [ ] **TP-39 Key moments.** Three learners mark the same half minute. The line below the video is highest there. Taking a mark back
  lowers it. **(auto)**

### Upload and preparation (Sarah)

- [ ] **TP-40 Camera and slides.** Drop two files with `camera` and `slides` in their names. Both are recognised. After processing
  the video has two pictures. **(auto)**
- [ ] **TP-41 Four clips.** Drop two clips of the camera and two of the slides and enter titles. The result has the length of both
  parts and a chapter for each camera clip.
- [ ] **TP-42 Lost connection.** Switch the network off in the middle of an upload of at least 200 MB and on again after a minute.
  It goes on where it stopped. **(auto for the server)**
- [ ] **TP-43 Leaving the page.** Close the tab during an upload: the browser asks. After leaving, the parts are deleted by the
  next cleaning.
- [ ] **TP-44 Not a video.** Rename a text file to `lecture.mp4` and upload it. The upload fails with a message, and the activity
  still works.
- [ ] **TP-45 Opencast is down.** Stop Opencast, upload, start it after five minutes. The upload arrives by itself. **(auto)**
- [ ] **TP-46 New recording for the same activity.** Until it is ready, learners see the old one. **(auto)**
- [ ] **TP-47 Foreign series.** Sarah searches for a series that is used only in another course: it is not offered. A changed
  request with its id is refused. **(auto)**
- [ ] **TP-78 Upload into a central series.** A manager adds an activity with a series that was made outside of the course. Sarah sees
  the videos, and her studio says that the series belongs to others instead of offering an upload. **(auto)**
- [ ] **TP-79 Colleague was faster.** Sarah uploads a new recording for an activity. While Opencast works on it, Noah chooses another
  video in the settings. The choice of Noah stays. **(auto)**
- [ ] **TP-48 Chapters.** Enter `4:5`, `abc`, and a time after the end. Each is refused beside the field.
- [ ] **TP-49 AI draft.** Ask for a summary. Lena does not see it until it is released, and no longer after *Take back*. The
  service gets no names. **(auto)**

### Report, completion, sharing

- [ ] **TP-50 Curve.** Lena plays 0:30 to 0:50 three times. The curve shows it, and the part is listed under *Watched again and
  again*. **(auto)**
- [ ] **TP-51 Download.** The CSV opens in a spreadsheet. A name that starts with `=` is not run as a formula. **(auto)**
- [ ] **TP-52 Guest link.** Works in a private window, shows only this video, no questions and no names. It ends on the date and
  after *End link*. With guest links switched off for the site, old links stop too. **(auto)**
- [ ] **TP-53 Embedded video.** Paste the code into a page. Lena can watch it, a visitor without a login cannot. With the activity
  hidden, nobody without the right can. **(auto)**
- [ ] **TP-54 Podcast.** Add the address to a podcast app. Titles, dates and sound are right. After the enrolment ends the feed is
  gone. **(auto)**

### Courses, roles and data

- [ ] **TP-60 Outsider.** A person who is not in the course opens the pages of the activity, the report, the captions and the
  previews by their address: each is refused. **(auto)**
- [ ] **TP-61 Hidden activity.** Learners cannot open it, and it is missing in the search and in the podcast. **(auto)**
- [ ] **TP-62 Restriction by date.** The activity is greyed out on the course page, and its videos are not found by the search.
- [ ] **TP-63 Copy and restore.** Duplicate the activity, and restore a backup with user data into a new course. Chapters, polls,
  notes, questions and progress are there and belong to the right persons. Without user data there is nothing personal. **(auto)**
- [ ] **TP-64 Restore without rights.** Somebody without access to the series restores the backup: the activity has no video, and
  the log of the restore says so. **(auto)**
- [ ] **TP-65 Reset.** Reset the course with the data of this plugin. Progress, notes, questions and votes are gone, chapters stay.
  **(auto)**
- [ ] **TP-66 Privacy.** Export and delete the data of Lena. The export has notes, questions, votes and progress. Afterwards nothing
  of Lena is left. **(auto)**
- [ ] **TP-67 End of the course.** Set 30 days and an end of the course 25 days ago: Sarah gets one message. With 31 days the
  activity is hidden. Courses without an end date stay as they are. **(auto)**
- [ ] **TP-87 Notice for a hidden activity.** As TP-67 with a hidden activity: Sarah gets the message too. If no teacher is active in
  the course, the administrator gets it. **(auto)**
- [ ] **TP-68 Deleted recording.** Delete a video in Opencast. Learners see *This video is not available*, the page has no error,
  and notes can still be read.
- [ ] **TP-88 Recording taken back.** Retract a video in Opencast. Neither the transcript nor the address of the captions with a guest
  link gives any text. **(auto)**
- [ ] **TP-69 Unused recording.** Delete an activity, wait a week and run the daily task. The captions of its video are gone from the
  database of Moodle, the recording is still in Opencast, and a new activity with it works at once. **(auto)**

### Failures

- [ ] **TP-70 No network while watching.** Switch the network off for three minutes. The part in the buffer plays on, a message
  says that progress will be sent later, and it is sent after the connection is back.
- [ ] **TP-71 Ended session.** Delete the session cookie while the video plays. The video goes on, and a message says that
  the progress cannot be saved without a login. No other page opens. **(auto)**
- [ ] **TP-72 Opencast hangs.** Let the server accept connections without answering. The page opens after the time limit of the
  settings, with a message. Known videos open from what Moodle has stored. **(auto for errors)**
- [ ] **TP-73 503 from Opencast.** As before, with an error status. No page shows a stack trace. **(auto)**
- [ ] **TP-74 Typed text and an ended session.** Lena writes the note `p<0.05 & n>30`, logs out in another tab and saves. The
  text stays in the field, and a message asks for a login. The same without a network, with a question and a reply. As Sarah:
  chapters, a poll, a guest link and a corrected AI text. **(auto)**
- [ ] **TP-75 Upload and an ended session.** Sarah logs out in another tab while a large file is sent. The upload stops with
  *You are not logged in any more*, and the page stays open with the files in the form. **(auto)**
- [ ] **TP-76 Wrong address of a guest link.** Change one character of a guest link. The page says that the link does not work, without
  a title of the video. **(auto)**
- [ ] **TP-89 Progress that nobody has watched.** As Lena, call `mod_opencastvideo_save_progress` a few hundred times in a
  row from the browser console, each time with other pieces of the 30-minute recording. The share stays near zero. **(auto)**
- [ ] **TP-90 Video without a length.** Publish a recording whose length Opencast gives as 0. It plays, the share stays 0, no
  page shows an error. **(auto)**
- [ ] **TP-91 Certificate.** Give Opencast a certificate it has signed itself. The check of the connection fails and nothing
  is uploaded. Make it known to PHP (`curl.cainfo`): the check is green. **(auto for the refusal)**
- [ ] **TP-92 Opencast away for an hour.** Stop Opencast, upload, start it after an hour and let cron run. The recording
  arrives once.
- [ ] **TP-93 Answer lost at the end.** Let a proxy cut the answer of `/ingest/ingest`. Cron tries again; the recording is
  there once. **(auto)**
- [ ] **TP-94 Activity deleted while the recording waits.** Upload without cron, delete the activity, run cron. The recording
  is in the series of the course. **(auto)**
- [ ] **TP-95 Stop while waiting.** Switch the network off during an upload. *No connection. Trying again.* appears. *Stop*,
  confirmed, ends it at once, and the files stay in the form. **(auto)**
- [ ] **TP-96 Moodle does not answer.** Block `service.php` in the browser, then search in *Course videos*, mark a key
  moment, change the language of the transcript and vote for a question. Each place says so in a sentence, no button stays
  grey, no window opens. **(auto)**
- [ ] **TP-97 Reply and vote.** Sarah types half a reply and gives another question a vote. Her text is still there. A double
  click counts once. **(auto)**
- [ ] **TP-98 Chapters while saving.** With a slow network, press *Save chapters* and go on typing. The text stays and can be
  saved. **(auto)**
- [ ] **TP-99 One video in two activities.** Write a note in each and delete one activity. Note, slide and transcript of the
  other stay, also after the daily task. **(auto)**
- [ ] **TP-100 Backup on another site.** Restore with learners where the video is unknown, and where Opencast is switched
  off. Both end without an error; the teacher reads that the video is missing. **(auto)**
- [ ] **TP-101 Exchanged video.** Make a guest link, then choose another video. The old link does not show the new one.
  **(auto)**

### Look and use

- [ ] **TP-80 Widths.** Look at watch page, course videos, studio, report and settings at 390, 768, 1366 and 1920 pixels. Nothing is
  cut off, overlaps or scrolls sideways.
- [ ] **TP-81 Dark mode.** The same pages in dark mode of Moodle 5.3. Texts, fields, curve and cards can be read.
- [ ] **TP-82 Keyboard only.** Start the video, open each tab, write a note, answer a poll and search. The focus is always visible.
- [ ] **TP-83 Long texts.** Title with 255 characters, name with 100 characters, question with 3,000 characters and one word of
  200 letters. The layout holds.
- [ ] **TP-84 Right to left.** Switch to Arabic or Hebrew. Tabs, transcript and lists are mirrored; the line of the video runs from
  left to right like the player.
- [ ] **TP-85 Less movement.** Switch on "reduce motion" in the system: the transcript jumps instead of sliding.
- [ ] **TP-86 Magnified text.** 200 percent zoom at 1280 pixels: everything can be used.

## Trial with a full class

Repeat before a release that changes the report, the course page, the search or progress.

1. Create the data with `class.php` for 300 learners in 6 groups. About 86 of 100 have started, 62 of 100 watch to the end, and four
   parts are repeated often. The 30-minute recording gets 60 questions with 2 to 25 votes each.
2. As Sarah: open the watch report of the long recording, sort by share, change the page of the table, download the CSV, change to
   one group. As Noah with separate groups: only the own group.
3. As Lena: open the watch page of the long recording with 60 questions, search the transcript for `row`, search *Course videos*
   for `knapsack`.
4. As manager: back up the course with user data and restore it to a new one.
5. Let 30 learners send progress at the same time.

A pass: every page under one second on the server, the number of database queries does not grow with the learners, no entry in the
log of the web server, and the copy has the same number of notes, questions, votes and progress rows as the course.

## Figures

Version 1.0.0, December 2026. Moodle 5.3 with PHP 8.3 (built-in server, six workers) and PostgreSQL 17 in containers on an Apple
laptop with ten cores. Course with 302 learners, recording of 30 minutes with 60 questions. Times are for the server only.

| What | Time | Database queries |
| --- | --- | --- |
| Watch page | 0.10 to 0.12 s | 38 to 39 |
| Course videos | 0.10 s | 42 |
| Series | 0.10 s | 38 |
| Studio | 0.19 s | 53 |
| Watch report, first page, page 5, sorted by share | 0.14 s | 66 |
| Watch report as tutor with separate groups | 0.13 s | 62 |
| CSV with 302 rows | 0.11 s | |
| Search in all videos | 0.06 s | |
| Questions of the long recording | 0.12 s | |
| 30 learners send progress at the same time | all saved after 0.53 s | |

| Backup and restore with user data | Course | Copy |
| --- | --- | --- |
| Progress rows | 777 | 777 |
| Questions, replies, polls and marks | 300 | 300 |
| Votes | 1,589 | 1,589 |
| Chapters | 14 | 14 |

The restore took 3.7 seconds. A copy without user data had the 3 polls and 14 chapters, and nothing of people.

## Finding the cause of a fault

| Where | What it tells |
| --- | --- |
| *Check the connection* in the settings | Account, roles, workflows, protection of the files |
| Developer debugging | Messages of the plugin contain method, path and status of the request to Opencast |
| *Reports > Task logs* | `send_upload`, `sync_videos`, `retention` and `write_enrichment` |
| Network tools of the browser | 403 or 410 for a video file: key, id, or the clocks of the servers differ |
| Table `opencastvideo_uploads` | `status`, `attempts` and `error` of an upload |
| Table `opencastvideo_events` | What Moodle knows about a video; `status` is `ready`, `processing`, `failed` or `missing` |
| Table `opencastvideo_analytics` | `segments` has one character for each 10 seconds: how often it was watched |

A bug report needs the versions of plugin, Moodle, PHP, database and Opencast, the role, the steps, what was expected, and the
text of the error. Remove the name of the server, tokens and signed addresses.
