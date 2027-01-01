# Guide

- [For learners](#for-learners)
- [For teachers](#for-teachers)
- [For administrators](#for-administrators)
- [When something does not work](#when-something-does-not-work)

## For learners

### Watching

Open the activity and press the large play button. If you have watched a part before, *Resume at* takes you back to where you
stopped. Camera and slides are shown side by side; the buttons on the pictures make one of them larger or hide it. On a phone
the player shows the slides first and stays at the top while you scroll.

The line below the video shows what you have watched, the chapters, the polls and the places other learners have marked. Click on
it to jump.

| Button | What it does |
| --- | --- |
| Listen only | Switches the picture off and saves data |
| Skip pauses | Jumps over pauses of more than 15 seconds. It appears only if the teacher allows it and the video has captions. |
| Copy link | Copies a link to this moment |
| Key moment | Marks this part as important. The class sees where most marks are, not who set them. |
| Slide to notes | Saves the slide of this moment to your notes |

Speed, volume, captions and full screen are in the bar of the player.

### Transcript, slides and summary

The transcript follows the video. Click on a sentence to jump to it, or type words into the search field. *Slides* shows all
slides as pictures. *Summary* appears if your teacher has released a summary or cards for learning. The cards can be downloaded
for Anki.

### Notes

Notes belong to a moment of the video. Only you can see them. Download them as PDF or Markdown at the bottom of the list.

### Questions

A question appears with your name for people of the course, at the moment you were watching. If somebody has asked the same, use
*I have this question too* instead of writing it again. You get a message when somebody replies.

### Progress

Moodle counts the parts you have really watched. Jumping to the end does not count as watching, and playing a part twice counts
once. If the activity has a goal, the ring beside the title shows how far you are. Without a connection the progress is kept
in the browser and sent later.

### Podcast

If your site allows it, the page *Course videos* gives you an own address for Apple Podcasts or another app that takes private
addresses. The address is only for you. It stops working when you leave the course. Spotify does not take private addresses.

## For teachers

### Adding a video

Add the activity *Opencast Video* and choose what to show:

| Choice | Use it for |
| --- | --- |
| One video | One recording with all tools |
| A series | Every recording of a series. New ones appear by themselves. |
| All course videos | One page with every video of the course, one search over everything and the podcast |

You find videos and series that are used in your courses. If the recording is not in Opencast yet, leave the field empty and
upload it in the *Studio*.

### Uploading

Drop the files into the *Studio*. Moodle recognises camera and slides by the file names; correct the choice if it is wrong.
Several clips become one video in the order of the list, and each camera clip starts a chapter with the title you enter. For this
your administrator has to set up a workflow.

Keep the page open until everything is sent. After a lost connection the upload goes on where it stopped. You get a message when
the video is ready. If you upload a new recording to an activity that has one, the old video stays until the new one is ready.

### Chapters and polls

*Suggest from slides* makes a chapter from each slide with a title. Check the titles, then save. Times are written as 4:05 or
1:04:05.

A poll stops the video and asks one question. You see only the totals, never who chose what. Learners may skip
a poll.

### Summary, cards and translations

If your site has an AI service, it writes a draft from the captions. Read and correct it: such texts can be wrong. Learners see
it only after *Save and release*. Cards can be downloaded as Moodle questions and imported into the question bank.

### Sharing

| Way | Who can watch |
| --- | --- |
| Link to a moment | Everybody who may open the activity |
| Code for a page, a book or a forum | The same people. Moodle checks it each time. |
| Guest link | **Everybody who has the link**, without a login, until it ends. Groups, dates and other restrictions do not apply. |

### Watch report

The report shows who has started, how much each learner has watched, and a curve of the video: where people stop and which parts
are played again. With separate groups you see your own groups. *CSV* downloads the table.

The figures show what was played, not whether somebody paid attention. Do not use them as the only proof of attendance.

### Completion and grade

*Learners must watch at least* completes the activity at a share you choose. With a grade, the full grade is reached at the same
share. 80 to 90 percent is a good value: almost nobody watches the last seconds.

### Keeping the recording

The site can take recordings away some time after the end of the course. You get a message seven days before and can choose
another time in the settings of the activity.

## For administrators

### What you need

- Opencast 13 or later with the External API. The plugin was tested with Opencast 19.
- One account in Opencast that may read events and series, ingest, and start workflows.
- Videos that are published to a channel of the External API, usually `engage-player` or `api`.
- Browsers of learners must reach the server that delivers the video files. Moodle must reach Opencast.

### Connecting

1. Open *Site administration > Plugins > Activity modules > Opencast Video*.
2. Enter the address, the user name and the password, and save.
3. Select *Check the connection*. The page shows whether the account works, whether the workflows exist, and whether video files
   are protected.

If Moodle refuses to connect to a server in your own network, look at *cURL blocked hosts list* and *cURL allowed ports list*
under *Site administration > Security > HTTP security*.

### Protecting the files

**Without signed addresses, everybody who knows the address of a video file can open it, also without a login.** Moodle then only
hides the address. The connection check tells you which case you have.

To protect the files, switch on URL signing in Opencast:

1. Set a key with an id and a secret in `org.opencastproject.security.urlsigning.provider.impl.GenericUrlSigningProvider.cfg`
   and the same key in `org.opencastproject.security.urlsigning.verifier.impl.UrlSigningVerifierImpl.cfg`.
2. Switch on the filter in `org.opencastproject.security.urlsigning.filter.UrlSigningFilter.cfg` and check that its patterns
   match the addresses of your files. Compare them with a real address: patterns from the documentation do not fit every
   installation.
3. If Opencast itself delivers the files, set `authentication.required=false` in
   `org.opencastproject.fsresources.StaticResourceServlet.cfg`. Otherwise it asks for a login although the address is signed. Do
   this only after signing works.
4. In Moodle choose *Moodle signs them with a shared key* and enter the id and the secret, or *Opencast signs them for the
   account*. The first way needs no request for each file and is faster.
5. Run the connection check again. It has to say that files can only be opened with a signed address.

*Valid for* must be longer than your longest recording. A learner who pauses for longer gets a new address without noticing.

### Uploads and joining clips

Moodle keeps an upload until Opencast has it. Plan free space in the data folder for the recordings that arrive at the same time.
Cron must run every minute.

To let teachers join several clips, copy `opencast/moodle-join-clips.yaml` of this plugin to `etc/workflows` of Opencast and enter
`moodle-join-clips` as *Workflow for joining clips*. If your site has its own workflow for uploads, change the `workflow-id` of the
last operation in the file.

### Who can use which series

Teachers can use series that belong to courses where they may edit. A new series is created with the first upload. If your
Opencast has roles for persons, enter the pattern as *Role of a person*; teachers can then also use series where Opencast lets
this role write. The capability *Use every video and series in Opencast* removes this limit; by default only managers have it.

Showing a series does not give the right to add recordings to it, because a new recording appears in every activity that shows the
series. Teachers can upload into series that an upload in one of their courses has made, and into series where Opencast lets their role
write. For all others, the studio says that the series belongs to others.

### AI service

Off by default. Choose the AI provider of Moodle, or a service with an OpenAI compatible interface, for example Ollama on your
own server. The captions of the video are sent to the service. Names of learners, notes and questions are not. With a service
outside your organisation, check first whether the recordings may be sent there: what people say in a lecture can be personal
data.

### Guest links and podcasts

Guest links are off by default. Whoever has a link can watch until it ends. Podcast addresses belong to one person and end with
the enrolment. Both are stored only as a hash.

### Keeping recordings

*Days after the end of the course* is 0 by default, so nothing is taken away. *Hide the activity* can be undone at any time. The
second choice also runs a workflow of Opencast that takes the publication back. This affects every place where the recording is
used.

### Backup, reset and privacy

- A backup holds the settings, chapters, polls and released texts. Notes, questions, votes and progress are added with user data.
  The video stays in Opencast; uploads that are not finished and links for guests and podcasts are never part of a backup.
- After a restore, the activity has its video only if the person who restores it may use that video.
- Resetting a course can delete progress, notes, questions, votes, podcast addresses and guest links.
- Exports and deletions through the privacy tools of Moodle cover everything the plugin stores about a person. Chapters and
  other material of a teacher stay without the name.

## When something does not work

| What you see | What to check |
| --- | --- |
| "Opencast cannot be reached right now" | Connection check, the cURL settings of Moodle, and the firewall between the servers |
| "Opencast does not let Moodle do this" | Rights of the account in Opencast |
| The page opens, but the video does not play | Open the network tools of the browser. Status 403 or 410 means that the key, the id or the clock of a server is wrong. |
| "This video has no transcript" | Whether captions were published to the channels in the settings |
| An upload stays at "Waiting to be sent" | Whether cron runs. The task is `\mod_opencastvideo\task\send_upload`. |
| A video is ready in Opencast, but not in Moodle | The task *Ask Opencast for new videos*, and the publication channels |
| "Opencast cannot be reached right now", although the server runs | Its certificate. Moodle accepts only certificates that its server trusts. With a certificate authority of your own, name its file in `curl.cainfo` in `php.ini`. |
| An upload waits while Opencast is away | Nothing. Moodle tries again for about two hours. |
| A poll or a chapter does not appear | Reload the page. Both are loaded with it. |
