# Listing for the Moodle Marketplace

## Name

Opencast Video: lecture recordings, transcript, notes

## Short summary

Lecture recordings from Opencast as a Moodle activity: camera and slides side by side, searchable transcript, chapters, notes, questions, polls, upload and watch report. For Moodle 4.5 to 5.3.

## Description

Opencast Video adds lecture recordings from an Opencast server to a Moodle course. Students watch camera and slides side by side, search the transcript and write notes at a moment of the video. Teachers upload recordings without leaving Moodle and see which parts are watched again.

The plugin needs an Opencast server (version 13 or later) with its External API. It is a single activity and has no other dependencies. It is not made or endorsed by the Opencast project.

### For students

- Watch camera and slides together, make one of them large, or listen only.
- Click a sentence in the transcript to jump to it. Search all videos of the course, in what was said and in what stood on the slides.
- Save a slide with one click, add a note, and download all notes as PDF or Markdown before an exam.
- Ask a question at the exact second. Others can reply and support it.
- Mark key moments. The line below the video shows which parts the class has marked.
- Continue on another device where you stopped, or subscribe to the recordings as a private podcast.

### For teachers

- Drop camera and slides into the page. The upload goes on after a lost connection, and several clips can become one video with chapters.
- Take over chapters from the titles on the slides.
- Stop the video with a short poll and see the totals.
- Open the watch report to find parts that were watched again, and places where people stopped.
- Let Moodle complete and grade the activity by the share of the video that was really watched.
- Copy a link to a moment for the feedback of a quiz, or a code that shows the video in a page or book.

### For administrators

- A connection check names what is missing. It also tells whether video files can be opened without a login.
- Video files are opened with signed addresses that end after a set time.
- Teachers can only use the series of their own courses. Separate groups are respected in questions, marks and the report.
- Recordings can be hidden or taken away some time after the end of a course. Teachers get a message before.
- Podcasts, guest links and AI texts can be switched off.

### Outside service

Without an Opencast server the activity can be added, but it has no video to show. Moodle talks to Opencast with one service account whose password stays on the Moodle server. The browser loads the video files directly from Opencast. Names of students are not sent there.

### Privacy

Progress, notes, questions, votes and podcast addresses are stored in the database of your Moodle site. The Privacy API covers export and deletion. Notes are private, and teachers see only totals of polls. Guest links and podcast addresses are stored as a hash and can be ended.

### Setting up

1. Install the plugin and enter address, user name and password of Opencast.
2. Select Check the connection and follow its hints.
3. Add an Opencast Video activity to a course, then choose a recording or upload one.

### Optional help from AI

If an administrator switches it on, a teacher can ask for a summary, study cards or translated captions. It uses the AI provider of Moodle or a service with an OpenAI compatible interface, also one on your own server. Only the captions are sent, and students see a text only after the teacher has released it.

### Limits

- Transcript and search need captions, and slides need a workflow that finds them. Opencast makes both, depending on its workflows.
- Progress shows what was played. It does not prove attention.
- Live streams are not supported. In the Moodle App the activity opens in the browser.
- Uploads need free space on the Moodle server until Opencast has the files.

### Tests

Version 1.0.0 was checked with 82 unit tests on Moodle 4.5 and 5.3 (PostgreSQL, MariaDB and MySQL), 13 browser scenarios in Chrome and Firefox with accessibility checks, a real Opencast 19 server, and a course with 302 learners. These figures do not replace a trial on your own site.

## Tags

opencast, video, lecture recording, lecture capture, transcript, video notes, video analytics, podcast

## Links

- Source code: https://fliega.github.io/#plugin=moodle-mod_opencastvideo
- Documentation: https://github.com/Fliega/moodle-mod_opencastvideo#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_opencastvideo/issues
