# Listing for the Moodle Marketplace

## Name

Opencast Video: lecture recordings, transcript, notes

## Short summary

Lecture recordings from Opencast as a Moodle activity: slides and camera side by side, searchable transcript, chapters, private notes, questions, polls, upload and watch report. Needs an Opencast server. For Moodle 4.5 to 5.3.

## Description

Week 3, minute 32. That is where the lecturer explained capacity, but the student looking for it two days before the exam does not know that. They have six recordings of ninety minutes and a vague memory.

With Opencast Video they type "capacity" and get the sentences in which the word was said and the slides on which it stood, in all recordings of the course. One click, and the lecture plays from there. The plugin is a Moodle activity for schools and universities that keep their recordings in Opencast.

**First question: do you have Opencast?**

You need an Opencast server, version 13 or later, with its External API. The plugin does not include one, and without it there is nothing to play. It is not made or endorsed by the Opencast project. If you have no Opencast and only want to show a few files, the File or Page activity of Moodle will do.

**Watching, listening, writing down**

They see slides and camera next to each other, make one of them larger, or only listen. The transcript runs along. When a slide matters, one click puts it into their notes, together with the moment. The notes are private and can be downloaded as a PDF before the exam. If something is unclear, they ask at that second of the video, and others can say that they have the same question.

**Where the class stops watching**

A curve of the recording. Where it rises, people have played the part again; perhaps the explanation was too fast. Where it falls, they have stopped watching.

You can let the activity complete when a share of the video was watched. 80 to 90 percent is sensible, because hardly anybody watches the last seconds. Jumping to the end does not count, and playing a part twice counts once. It is still only a record of what was played. Somebody may have been making coffee.

Recordings are uploaded in Moodle: drop camera and slides into the page. After a lost connection the upload goes on where it stopped. A poll can stop the video and ask one question; you see the totals, never who chose what.

**Connecting the two servers**

Under Site administration > Plugins > Activity modules > Opencast Video, enter the address, the user name and the password of an Opencast account. Then select Check the connection. It tells you what is missing. No other Moodle plugin is required. Cron must run every minute, and uploads need free space in Moodle until Opencast has them.

**Please read this before you go live**

Unless your Opencast uses signed addresses, anybody who knows the address of a video file can open it without a login. Signing is off in the plugin until you set it up, because both sides must match. The connection check tells you which case you have, and the guide describes the steps.

**What will not work**

- live streams
- transcript and search for a recording without captions
- slides, if your Opencast workflow does not detect them
- downloads in the Moodle app, which opens the activity in the browser

I tested with Opencast 19 and a course of 302 test learners. Other versions of Opencast, iPhones and hundreds of people at once have not been tried.

**Who gets to know what**

Watch progress, notes, questions, votes and podcast addresses are stored in Moodle, and the Privacy API exports and deletes them. The browser loads the video directly from Opencast, so that server sees the network address of the viewer, but no name. With an upload, it gets the title and the presenter.

Summaries and translated captions from an AI service are possible, but off. If an administrator switches them on and a teacher asks for one, the captions are sent. Students see the text only after the teacher has released it.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Opencast Video. Slides and camera side by side. A search for the word capacity finds one slide and two spoken sentences, and the last one jumps to minute 32:27 of the lecture.
2. A lecture video in a Moodle course with slides and speaker side by side, the transcript beside it, and 45 percent watched of a goal of 85.
3. Notes that belong to a moment of the video. One of them holds the slide that was visible at that time.
4. A short question during the video: is the recurrence clear? Teachers see only the totals.
5. A search through all videos of the course. The word capacity is found in what was said and on the slides, with the time of each place.
6. The watch report for teachers: 257 of 302 learners have started, 61 percent reached the end, and a chart shows which parts were played again.

## Tags

opencast, video, lecture recording, lecture capture, transcript, video notes, video analytics, podcast

## Links

- Source code: https://fliega.github.io/#plugin=moodle-mod_opencastvideo
- Documentation: https://github.com/Fliega/moodle-mod_opencastvideo#readme
- Issue tracker: https://github.com/Fliega/moodle-mod_opencastvideo/issues
