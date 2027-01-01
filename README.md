<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Opencast Video. Slides and camera side by side. A search for the word capacity finds one slide and two spoken sentences, and the last one jumps to minute 32:27 of the lecture."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-mod_opencastvideo/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/GUIDE.md"><img src="docs/images/button-guide.svg" width="100" alt="Guide"></a>
<a href="docs/GUIDE.md#protecting-the-files"><img src="docs/images/button-protect.svg" width="164" alt="Protect the files"></a>
</p>

It was something about capacity, somewhere in the last three weeks. Learners type the word and land on the sentence, in any
recording of the course. This Moodle activity plays lectures from [Opencast](https://opencast.org) and puts the transcript,
chapters, private notes, questions and polls beside them.

**You need an Opencast server.** The plugin does not contain one, and it is not made or endorsed by the Opencast project.

> [!WARNING]
> Without signed addresses, everybody who knows the address of a video file can open it without a login. The connection check
> in the settings tells you whether this is the case, and the [guide](docs/GUIDE.md#protecting-the-files) how to change it.

<table>
<tr>
<td width="50%" valign="top">
<img src="docs/screenshots/watch.png" alt="A lecture in Moodle with slides, camera, chapters, the curve of the class and the transcript">
<br>Learners see slides and camera, or listen only. The transcript follows, and a slide goes into the notes with one click.
</td>
<td width="50%" valign="top">
<img src="docs/screenshots/report.png" alt="Watch report with the curve of the parts that are watched again">
<br>Teachers see which parts are watched again and where people stop. Completion counts what was played, not a jump to the end.
</td>
</tr>
</table>

<details>
<summary><b>Recording and uploading</b>: from Moodle to Opencast, in pieces that survive a lost connection</summary>

<br>

Camera and slides are dropped into the studio in Moodle. Several clips can become one video with chapters; for this, your
Opencast needs the workflow in `opencast/`. Recordings can be hidden or taken away some time after the end of a course, with a
message to the teachers before.

</details>

<details>
<summary><b>Is anything sent to an AI service?</b> Not unless an administrator switches it on and a teacher asks for a text.</summary>

<br>

Then the captions are sent, but no names, notes or questions of learners. Summaries, cards and translated captions come back as
drafts, and learners see them only after a teacher has released them.

</details>

<details>
<summary><b>Limits</b>: no live streams, no search without captions</summary>

<br>

- Transcript, search and AI texts need captions. Slides need a workflow that finds them; the standard workflows of Opencast do.
- Progress shows what was played. It does not prove attention.
- Uploads need free space in Moodle until Opencast has the files.
- The Moodle App opens the activity in the browser, without downloads.

</details>

### Connect it in three steps

1. Install the [ZIP](https://github.com/Fliega/moodle-mod_opencastvideo/releases) (Moodle 4.5 to 5.3; folder `mod/opencastvideo`, from 5.1 `public/mod/opencastvideo`).
2. Enter address, user name and password of Opencast under *Plugins > Activity modules > Opencast Video*. It has to be Opencast 13
   or later, with the External API.
3. Select *Check the connection*. It names what is missing.

## Quality

<details>
<summary>116 unit tests, and a course with 302 learners on a real Opencast 19. Not tried with other versions of Opencast, iPhones or hundreds of people at once.</summary>

<br>

| What | How much (version 1.0.1; the rows marked * were measured with 1.0.0) |
|---|---|
| Unit tests | 116 tests with 739 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 16 scenarios with 267 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks; in Firefox with version 1.0.0 |
| JavaScript | 80 tests of the scripts of the page with Node, among them slow, silent and refusing servers |
| Real server * | playing, upload, joining of clips, captions, slides and signed addresses with Opencast 19 |
| Realistic course * | 302 learners, a recording of 30 minutes, 60 questions, about 1,600 votes; pages in 0.10 to 0.19 seconds of server time |
| Same moment * | 30 learners sent their progress, all saved after 0.53 seconds |
| Backup * | restored in 3.7 seconds with 302 learners; without user data nothing personal in the copy |
| Access * | teacher, tutor, learners of two groups and outsiders on all pages |
| Outages * | Opencast refusing, silent or answering 503; network lost while watching, writing and uploading; session ended |
| Appearance * | 390 to 1920 pixels wide, light and dark, right-to-left |
| AI texts * | one local model (qwen2.5:7b through Ollama) |

Also not tested: iPads, screen readers with real users, podcast apps with a public address. The [test plan](docs/TEST_PLAN.md)
describes how to repeat the tests.

</details>

Paella Player (Educational Community License 2.0) and hls.js (Apache License 2.0) are included. Opencast is a project of the Apereo
Foundation.

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
