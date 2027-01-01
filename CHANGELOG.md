# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [1.0.2] - 2027-01-01

### Changed

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## [1.0.1] - 2027-01-01

### Security

- Moodle did not check the certificates of Opencast and of the AI service, so that somebody between the servers could have read the
  password or the key. A certificate that the server of Moodle does not trust ends the connection now. Sites with a certificate
  authority of their own have to make it known to PHP (`curl.cainfo`). This holds for a separate server with the files of Opencast too.
- An empty "Longest time" for guest links allowed 90 days. It means the 30 days of the default now.
- Many quick reports in a row could count a video as watched that nobody had watched.

### Typed texts and ended sessions

- When the login had ended, saving a note, question, reply, chapter list, poll, guest link or AI text left the page for the login, and
  the text was gone. The page stays now, says what happened and keeps the text. A request without an answer ends after a minute.
- An open reply, and a note that was being changed, disappeared when something else was saved or a vote was given.
- Two quick clicks sent a poll or a guest link twice, or took a vote back at once.
- Chapters that were typed while the list was being saved were replaced by the older list.
- The studio loaded itself again while somebody was writing, because an upload or an AI text was ready.
- The search of the course opened one error window for each search while Moodle could not be reached.

### Uploads

- If the answer of Opencast got lost at the end, the next attempt sent the recording again, and it was in Opencast twice.
- Uploads were given up after a quarter of an hour without Opencast. Moodle goes on trying for about two hours now.
- An unexpected error, or a lost background task, left an upload waiting for ever. It ends with a message to the teacher now.
- A recording that was still waiting was lost when its activity was deleted. It goes to the series of the course now.
- With more than a hundred recordings in work, Moodle did not notice any more when the newer ones were ready.
- A server that took no data was asked again without end. An upload can be stopped now while it is waiting for the connection.

### Watching

- At double speed, one of the first pieces of a video was not counted.
- After an ended login the player said that the connection was at fault.
- A text from the AI service that failed for an unexpected reason was shown as being written for ever.
- A control character in the title of a video broke the podcast, and a very long media type stopped the update of a video.
- The list of a course said "1 videos".

## [1.0.0] - 2026-12-31

First release.

### Added

- Activity for one video, for a series, or for all videos of a course with one search
- Paella Player 2 with camera and slides, sound only, speeds, captions and links to a moment
- Transcript, slides, chapters, private notes with pictures of slides, questions, polls and key moments
- Upload in pieces to the Ingest API of Opencast, joining of several clips to one video with chapters
- Signed addresses for video files, connection check with a test of the protection
- Watch progress for completion and grade, report with a curve of the video and CSV download
- Podcast addresses for learners, guest links with an end, code for pages and books
- Summaries, cards and translated captions as drafts from an AI service, off by default
- Removal of recordings after the end of a course, with a message before
- Backup and restore, course reset and privacy support

[1.0.0]: https://github.com/Fliega/moodle-mod_opencastvideo/releases/tag/v1.0.0
