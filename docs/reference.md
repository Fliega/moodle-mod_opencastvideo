# Opencast Video: reference

## Features

### Learners

- Camera and slides side by side, one of them large, or sound only to save data
- Transcript that follows the video; a click on a sentence jumps to it
- One search over everything that was said or shown in the videos of the course
- Private notes at a moment of the video, with the slide as a picture, to download as PDF or Markdown
- Questions at a moment, with replies, votes and a message when somebody answers
- Key moments: the class sees which parts many have marked
- Resume on any device; progress is kept during an outage and sent later
- Podcast address for the recordings of a course

### Teachers

- Upload of camera and slides by drag and drop, in pieces that survive a lost connection
- Several clips become one video with chapters
- Chapters suggested from the titles on the slides
- Polls that stop the video and ask one question
- Report with the parts that are watched again and the places where people stop
- Completion and grade by the share that was really watched
- Links to a moment, a code for pages and books, and links for guests that end by themselves
- Summary, cards and translated captions as a draft from an AI service, released only by a teacher

### Administrators

- Connection check that also tells whether video files can be opened without a login
- Signed addresses, made by Moodle or by Opencast
- Teachers can only use series of their own courses
- Removal of recordings some time after the end of a course, with a message to the teachers before
- Everything beyond playing and uploading can be switched off

## Compatibility

| | |
| --- | --- |
| Component | `mod_opencastvideo` |
| Install path | `mod/opencastvideo` (`public/mod/opencastvideo` in Moodle 5.1 and later) |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Opencast | 13 or later with the External API; tested with Opencast 19 |
| Release | 1.0.2 (stable) |
| Player | Paella Player 2, included |

## Configuration

| Setting | Default | Purpose |
| --- | --- | --- |
| Signed addresses | Off | Must fit to the settings of Opencast |
| Largest recording | 4 GB | Moodle keeps the files until Opencast has them |
| Workflow | `schedule-and-upload` | Processing after an upload |
| Workflow for joining clips | Empty | Needed to join several clips; a workflow is included in `opencast/` |
| Podcasts | On | Secret address for each learner, ends with the enrolment |
| Guest links | Off | Teachers may give one video to people without an account |
| Days after the end of the course | 0 (keep) | When recordings are hidden or taken away |
| AI service | Off | AI provider of Moodle, or a service with an OpenAI compatible interface |

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `mod/opencastvideo:view` | Student, teachers, manager | Watch videos |
| `mod/opencastvideo:participate` | Student, teachers, manager | Notes, questions, polls, key moments |
| `mod/opencastvideo:usepodcast` | Student, teachers, manager | Own podcast address |
| `mod/opencastvideo:answer` | Teachers, manager | Answer, resolve and delete questions |
| `mod/opencastvideo:viewanalytics` | Teachers, manager | Watch report |
| `mod/opencastvideo:manage` | Editing teacher, manager | Chapters and polls |
| `mod/opencastvideo:upload` | Editing teacher, manager | Upload recordings |
| `mod/opencastvideo:createguestlink` | Editing teacher, manager | Links for guests |
| `mod/opencastvideo:generateai` | Editing teacher, manager | Texts from the AI service |
| `mod/opencastvideo:addinstance` | Editing teacher, manager | Add the activity |
| `mod/opencastvideo:useanyvideo` | Manager | Use every video and series in Opencast |

## Security and privacy

- The password of Opencast stays on the server. Browsers get only addresses of single files, signed for a limited time if
  signing is switched on.
- With separate groups, questions, replies, moments, poll results and the report show only the own groups. The curve of the class above
  the time bar counts everybody, has no names and appears from five people on.
- Notes are private. Teachers see totals of polls, never who chose what.
- Watch progress, notes, questions, votes and podcast addresses are part of privacy exports and are deleted on request.
- Nothing goes to an AI service unless an administrator switches it on and a teacher asks for a text. Then the captions are
  sent, no names, notes or questions of learners.
- Podcast and guest addresses are secrets in a link. They are stored as a hash, can be ended, and end by themselves.

## Backup and restore

Backups contain settings, chapters, polls and released texts and, with user data, notes, questions, votes and progress. The
recording itself stays in Opencast. After a restore, the activity shows its video only if the person who restores it may use it.

## Accessibility

The plugin is developed against WCAG 2.2 AA. All parts can be used with the keyboard, the transcript is text, and the curve of
the report is also a table. Automated checks with axe cover the main pages. They do not replace a review by people who use
assistive technology. Captions have to come with the recording or from a workflow of Opencast.

## Known limitations

- Watch progress shows what was played. It does not prove attention, and somebody with technical knowledge can send wrong
  progress for their own account within the time that has passed.
- The transcript, the search and the AI texts need captions. Slides and their texts need a workflow that finds slides; the
  standard workflows of Opencast do this.
- Uploads go through Moodle and need free space there until Opencast has the files.
- The Moodle App opens the activity in the browser. Videos cannot be downloaded in the app.
- Live streams are not supported.
- Taking a recording off the servers affects every place where it is used.
