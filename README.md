# Opencast Video for Moodle

A Moodle activity for lecture recordings from [Opencast](https://opencast.org). It plays camera and slides side by side and puts
the tools for learning beside them: a transcript that can be searched, chapters, private notes, questions and polls. Teachers
upload recordings without leaving Moodle, and see which parts of a lecture are watched again.

[![CI](https://github.com/Fliega/moodle-mod_opencastvideo/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-mod_opencastvideo/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-mod_opencastvideo?include_prereleases&label=release)](https://github.com/Fliega/moodle-mod_opencastvideo/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) · [Guide](docs/GUIDE.md) ·
[Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Lecture with slides, camera, chapters and transcript](docs/screenshots/watch.png)

The plugin needs an Opencast server. It does not contain one, and it is not made or endorsed by the Opencast project.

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

## Screenshots

| Notes with slides | Watch report |
| --- | --- |
| ![Notes of a learner with the picture of a slide](docs/screenshots/notes.png) | ![Curve of the parts that are watched again](docs/screenshots/report.png) |

| Course videos | Studio |
| --- | --- |
| ![Search over all videos of a course](docs/screenshots/search.png) | ![Upload of four clips that become one video](docs/screenshots/upload.png) |

| Poll | On a phone, dark mode |
| --- | --- |
| ![Poll over the stopped video](docs/screenshots/poll.png) | ![Video, tools and transcript on a phone](docs/screenshots/phone.png) |

## Compatibility

| | |
| --- | --- |
| Component | `mod_opencastvideo` |
| Install path | `mod/opencastvideo` (`public/mod/opencastvideo` in Moodle 5.1 and later) |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL, MariaDB and MySQL (tested) |
| Opencast | 13 or later with the External API; tested with Opencast 19 |
| Release | 1.0.0 (stable) |
| Player | Paella Player 2, included |

## Quality

Figures of version 1.0.0, measured in December 2026.

| What | How much |
| --- | --- |
| Unit tests | 82 tests with 532 checks, on Moodle 4.5 and 5.3, each on PostgreSQL, MariaDB and MySQL 8.4 |
| Browser tests | 13 scenarios with 206 steps, on Moodle 4.5 and 5.3, each in Chrome and Firefox, with accessibility checks (axe) of the main pages |
| Real server | Playing, upload, joining of clips, captions, slides and signed addresses with Opencast 19 |
| Realistic course | 302 learners, a recording of 30 minutes with 60 questions, 777 progress rows, about 1,600 votes |
| Server time with 302 learners | 0.10 to 0.19 seconds for watch page, course videos, studio and watch report, Moodle 5.3 on PostgreSQL |
| Many at once | 30 learners sent their progress at the same moment, all saved after 0.53 seconds |
| Backup and restore with 302 learners | Complete, restore in 3.7 seconds; without user data nothing personal in the copy |
| Access | Teacher, tutor, learners of two groups and outsiders on all pages: each sees only what the role and the group allow |
| Failures | Opencast refuses, answers with 503 or not at all; network lost while watching, writing and uploading; ended session |
| Appearance | Pages looked at from 390 to 1920 pixels wide, light and dark mode, mirrored for right-to-left languages |
| Help from AI | Tried with one local model (qwen2.5:7b through Ollama) |

Not tested: iPhones and iPads, screen readers with real users, podcast apps with a public address, other versions of Opencast,
and hundreds of people at the same moment. The figures do not replace a trial on your own site. How to repeat the tests is
described in the [test plan](docs/TEST_PLAN.md).

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-mod_opencastvideo/releases) and upload it under
   *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to the install path above.
2. Open *Site administration > Notifications* and complete the installation.
3. Enter address, user name and password of Opencast under *Site administration > Plugins > Activity modules > Opencast Video*.
4. Select *Check the connection*. It names what is missing, for example a workflow or the protection of the files.

> [!WARNING]
> Without signed addresses, everybody who knows the address of a video file can open it without a login. The connection check
> tells whether this is the case. The [guide](docs/GUIDE.md#protecting-the-files) describes the settings in Opencast.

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

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Tests: [test plan](docs/TEST_PLAN.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](http://fliega.com). Licensed under the [GNU General Public License v3](LICENSE) or later. Use at your
own risk.

Paella Player is licensed under the Educational Community License 2.0, hls.js under the Apache License 2.0. Details are in
[thirdpartylibs.xml](thirdpartylibs.xml). Opencast is a project of the Apereo Foundation.
