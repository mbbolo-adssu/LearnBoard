# LearnBoard

*Plan. Track. Learn.* A learning management system with monday.com-style boards, automations and optional AI. Laravel 13, MySQL/MariaDB, server-rendered Blade with plain CSS and JavaScript (no build step).

## Run it

```bash
cp .env.example .env            # set DB_* for your MySQL
php artisan key:generate
php artisan migrate --seed      # demo data
php artisan serve               # http://localhost:8000
```

For reminders and date-based automations, run the scheduler every minute from cron:

```
* * * * * cd /path/to/LearnBoard && php artisan schedule:run >> /dev/null 2>&1
```

Tests: `php artisan test` (SQLite in memory). To test against MySQL: `DB_CONNECTION=mysql DB_DATABASE=learnboard_test php artisan test`.

### Demo accounts

Password for all: `LearnBoard2026`

| Role | Email |
|---|---|
| Super Admin | superadmin@learnboard.test |
| Admin / Registrar | registrar@learnboard.test |
| Instructor | instructor@learnboard.test |
| Student | student@learnboard.test |
| Parent | parent@learnboard.test (linked to the student) |

Two-factor sign-in is required for staff when `REQUIRE_STAFF_2FA=true` (the default in `.env.example`). The local `.env` turns it off so the demo accounts can sign in straight away.

### AI

AI is off until a Super Admin opens **Settings** and adds a Claude API key, turns AI on and chooses which roles may use it. The default model is `claude-opus-5-5`. Calls go through `app/Services/Ai/AiService.php`, which applies the role and course switches, the daily and monthly limits, and personal-data masking, and logs every request. The HTTP call itself is in `ClaudeDriver.php`. It can be replaced by the official `anthropic-ai/sdk` package once Composer is available.

## Sign in with Google

The sign-in and sign-up pages show **Continue with Google** once Google keys are set. Setup:

1. In Google Cloud Console → APIs & Services → Credentials, create an **OAuth client ID** of type *Web application*. On the OAuth consent screen, choose *Internal* if the school uses Google Workspace, so only school accounts can use it.
2. Under **Authorized redirect URIs**, add the callback for each address people use, for example `http://localhost:8000/auth/google/callback` and `https://learnboard.adssu.edu.ph/auth/google/callback`.
3. Put the keys in `.env`: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_ALLOWED_DOMAIN` (default `adssu.edu.ph`). Set `GOOGLE_REDIRECT_URI` only if Google must use one fixed callback.

How it decides:

- **Existing users** are matched by the Google account linked on their first Google sign-in, or else by the same email address, which Google must have verified. A LearnBoard account linked to one Google account cannot be used from another.
- **New users** get a student account only if self sign-up is on (Admin → Settings) and the email is on the allowed domain. Staff accounts still come from the registrar.
- **Same rules as password sign-in:** inactive accounts are refused, two-factor users enter their code, new users accept the privacy notice first, and every sign-in is in the audit log (method: google).
- LearnBoard asks Google only for the name, email and account id (scopes `openid email profile`). It stores the Google account id, not tokens or photos.

## Branding

LearnBoard for ADSSU uses the open book mark in ADSSU green `#0B5D1E` and gold `#C8961A`, with deep green `#063D14` for the wordmark and sidebar and mist `#F2F8F3` for the background. Headings and the wordmark use Space Grotesk ("Learn" medium, "Board" bold) and body text uses Inter. Status colours are unchanged. The mark and lockup come from `Ui::logo()` and `Ui::lockup()` in `app/Support/Ui.php`, and the palette is set at the top of `public/css/app.css`.

The logo is the mark and the word LearnBoard only. The university name is not drawn under it; it appears in the page text instead (the landing page, footers and page titles).

To show the official ADSSU logo beside the lockup on the sign-in, home and privacy pages, save it as `public/img/adssu-logo.png` (or `.svg`/`.webp`). The pages pick it up automatically.

## Data Privacy Act of 2012 (RA 10173)

| Requirement | Where |
|---|---|
| Right to be informed (Sec. 16(a)) | Public notice at `/privacy`, built from Settings and `config/privacy.php`. Everyone must acknowledge it before using the app, and again whenever a Super Admin publishes a new version. |
| Consent (Sec. 12(a), 13(a)) | AI features run only with opt-in consent, which can be withdrawn at any time. For students marked *under 18*, only a linked parent or guardian can consent. Consent history is append-only (`consent_records`). |
| Access and portability (Sec. 16(c), 18) | **Privacy center → Download my data** (JSON). |
| Correction, erasure, blocking, objection (Sec. 16(b), (d), (e)) | Requests filed in the Privacy center go to the DPO queue at **Administration → Data privacy**, with due dates and overdue flags. Erasure anonymizes the account and keeps academic records without the name. |
| Security and accountability (Sec. 20–21) | Audit log, including staff views of student reports. Personal data is masked before it goes to AI. |
| Breach notification (NPC Circular 16-03) | Breach register with a 72-hour countdown, NPC notification time, and notices to affected people. |
| Records of processing (IRR Sec. 26) | `config/privacy.php`, viewable and exportable as CSV from the Data privacy page. |
| Retention (Sec. 11(e)) | `php artisan privacy:prune` runs daily. It redacts old AI prompts, deletes old notifications, audit logs and reset tokens, and can erase long-inactive accounts. Periods are set in Settings. |

Before going live, the school still has to: appoint a Data Protection Officer and enter their details in Settings, register with the NPC if required, sign a data processing agreement with the AI provider, review `config/privacy.php` with the DPO, and have legal counsel check the notice text.

## Home pages

- **Landing page** (`/`, signed-out visitors): what LearnBoard does, a tour for each role, the 18-week semester and grade scale, and the privacy commitments. The school totals (courses, students, lessons, quizzes taken, check-ins) are counts only, cached for 10 minutes; no names or other personal data appear. Signed-in visitors go straight to Home.
- **Home** (`/dashboard`, every role) starts with a greeting banner with quick actions, plus a Monday–Sunday strip showing how much is due each day for students and instructors.
- **Right now** cards appear only when there's something to act on:
  - an open attendance check-in: students get *Check in*; instructors get *Show QR code*;
  - an online class that is live or starts within the hour;
  - a quiz that closes within 24 hours.
- **Students** also get a *Continue learning* card for their next lesson, and *Next up* grouped into Overdue, Today, This week and Later.

## Class lists and grade sheets

LearnBoard reads and writes the registrar's grade sheet layout. The header block has Course No., Descriptive Title, Course and Year, Semester, A.Y., Schedule and Gradesheet ID. The table columns are **No. | Student ID | Name of students (Last , First MI) | Course & Year | Final grade | Remarks | Email**, with **Male** and **Female** section rows.

**Import** (**Courses → Import class list**, or **People → Import class list** on a course):

1. Upload the sheet as `.xlsx` or `.csv`. Old `.xls` files have to be saved as `.xlsx` first.
2. Check the preview. Every row shows whether it will create an account, use an existing one, or be skipped, and why.
3. Confirm. New students get a student account with a link to set their password, and everyone is enrolled.

How rows are matched and handled:

- **Matching:** students are matched by email. If a Student ID already belongs to a different account, or the email belongs to staff, that row is skipped.
- **Existing accounts:** only blank details are filled in; nothing already on the account is overwritten.
- **Not imported:** grades in the file. The file itself is not stored.
- **New course from the sheet:** the import can also create the course from the sheet's Course No. and title.
- **Templates:** **Grade sheet template (.xlsx)** and a simple CSV (`Student ID, Last name, First name, MI, Sex, Course & Year, Email`).

**Export** (**Gradebook → Grade sheet**): the same layout filled in from the gradebook. It can be printed (A4 landscape) or downloaded as `.xlsx`.

- **Final grade:** each student's weighted percent, converted with the grading scale.
- **Remarks:** Passed, Failed (below the passing mark), No Grade (nothing graded yet) or Dropped.
- **Conditional:** always 0, because LearnBoard has no INC grade yet.
- **Settings:** the 1.00–5.00 scale (one click in Settings) and the passing mark (75 with that scale) are in **Settings → Grading scale**. Check the cut-offs against the university's official table.

`app/Support/Xlsx.php` is a small built-in `.xlsx` reader and writer, since this install has no Composer packages.

## Term grading (18-week semester)

A semester has 18 weeks, counted from the term's start date: the midterm examination is in week 9 and the final examination in week 18.

**Term grading:** set the gradebook to **Midterm and final term** to use term grading.

- Each term is graded with the grading criteria below.
- The semestral grade is Midterm 40% + Final term 60% (Sec. 86.3), worked out on grades as described below.
- Assignments and quizzes have a **Term** field. Work with no term is placed by its due date, using "Midterm ends on".
- Quizzes can count as a **Term exam**.

`php artisan db:seed --class=Itcc100Seeder` sets up ITCC 100 Introduction to Computing with term grading and one module per unit or exam across the 18 weeks. It is safe to run again.

## Grading system (college rules, Sec. 84–86)

- **Criteria** (set per course on the Grades tab → *Grading criteria*): **Course without laboratory:** quizzes, assignments and performance tasks 40%, requirement / project 20%, term exam 40%. **Course with laboratory:** quizzes and assignments 20%, performance task 20%, requirement / project 20%, term exam 40%. Assignments always count together with quizzes. **Custom weights** is still available. New courses start on the no-laboratory criteria with Midterm and final term grading.
- **Base grade (Sec. 85):** the college follows the 50% base grade, so earning half of the points is a passing 75 and full marks is 100 (`percent = 50 + raw ÷ 2`). Administrators can change it in Settings → Grading scale (0 turns it off).
- **Scale (Sec. 84):** 1.00 = 98–100 Excellent, 1.25 = 95–97 Superior, 1.50 = 92–94 Very Good, 1.75 = 89–91 Good, 2.00 = 86–88 Highly Satisfactory, 2.25 = 83–85 Satisfactory, 2.50 = 80–82 Better Than Average, 2.75 = 77–79 Average, 3.00 = 75–76 Passing, 4.00 = 73–74 Conditional, 5.00 = below 73 Failure.
- **Semestral grade:** each term's percent becomes a grade (for example 87.5 → 2.00), then Midterm grade × 40% + Final term grade × 60% gives a number such as 1.55, and the **transmutation table** turns it into the official grade (1.55 → 1.50).
- **INC, IP, DRP:** instructors choose **INC** (incomplete) or **IP** (in progress) in the Mark column of the gradebook; dropping a student shows **DRP**. They replace the grade on the grade sheet, in exports and in reports.
- **Remarks on the grade sheet:** 3.00 or better is Passed, 4.00 Conditional, 5.00 Failed. The Conditional count is filled in.
- Quiz pass lines and "below passing" warnings use the raw score that reaches 75 once the base grade is applied (50%).
- To apply it to an existing install: Settings → Grading scale → *Use the college scale*, passing mark 75, base grade 50.
## Quizzes and exams

**For instructors.** A quiz page has three tabs:

- **Questions:** build questions with the builder. Pick multiple choice, true/false or short answer. For multiple choice, type up to six choices and click the circle next to the correct one. For short answer, separate accepted answers with `|` (for example `CPU | processor`); capital letters and extra spaces are ignored. Use **Edit question**, the ↑/↓ arrows and ✕ to change, reorder and remove questions. AI drafting from lessons is still there. **▶ Preview** opens the quiz as students see it and checks your answer key, but saves nothing.
- **Results:** number of students who took it, class average and median, pass rate (at the 75% passing mark), highest/lowest score and average time. Also a score-spread chart (bars below passing are red), how each question went with the most common wrong answer, a **Re-teach these** list of the three hardest questions, and every attempt.
- **Settings:** title, instructions, time limit, attempts, closing date, term, shuffled questions and/or choices, files, and **Show correct answers**:
  - after they submit (default);
  - after each question (practice mode: the first answer to each question counts);
  - only after the quiz closes, which suits exams with retakes.

**For students.** The start page shows the number of questions, points, time and attempts left, plus the best score so far. The quiz shows one question at a time:

- answers are colour-coded tiles;
- there is a progress bar and a countdown ring that turns red in the last minute;
- a question map lets students jump around and flag questions;
- answers save as they go.

A review screen lists unanswered and flagged questions before submitting. Shortcuts: **A–F** or **1–6** to answer, **← →** to move, **Enter** for the next question. When time runs out, the saved answers are submitted. The result page shows the score ring with correct/wrong/blank counts and time taken, then each question with the right answer. It can be filtered to show only wrong answers.
## Attendance and QR check-in

**Instructors**
- **Starting:** on a course's **Attendance** tab, choose **QR check-in** and press **Start**. You also set how long check-in stays open and when arrivals count as late (default 15 minutes).
- **On the projector:** a QR code to show the class, with a 6-letter backup code, a live count of who has checked in and the latest arrivals (first name and last initial only). **Full screen** turns it into a projector view and keeps the screen awake.
- **Security:** the QR code and the code change every 30 seconds. Each stays valid for about a minute, so a photo sent to someone outside the room stops working.
- **During check-in:** **+5 min** extends it. **Close check-in** can mark everyone who did not check in as absent. Reopening lets latecomers in; late still counts from the first opening.
- **Class list:** on the same page you can change any mark (Present, Late, Absent, Excused) by hand, add a note, or mark all remaining students present or absent. Keyboard shortcuts: **P / L / A / E** on a focused row.
- **Overview:** class average, students below 80%, each meeting as a coloured bar, and every student's last 12 meetings as dots. Older meetings are under **Show all**.

**Students**
- **Checking in:** point the phone camera at the QR code. Students who aren't signed in yet can sign in first; the scan still counts for 15 minutes. Without a camera, they type the code on the course's Attendance page, or use **Scan** there on browsers with a built-in QR reader.
- **Who can check in:** only students enrolled in the course (and in the section, for section meetings). A second scan doesn't change the first mark.
- **Their page:** their attendance rate, counts, and every meeting with its mark and check-in time. Parents see the same for their children.

**Rate:** present and late count as attended. Excused meetings are left out.

**Privacy (RA 10173):** only the check-in time and the method (QR, code or by hand) are stored. There is no location, photo or device data.

**Phones must be able to reach the server.** The QR code links to the address the instructor opened LearnBoard with. "localhost" only works on that computer, so use the school server or the computer's network address on the same Wi-Fi. The projector warns when it's localhost.
## Calendar

**Calendar** in the sidebar shows every due date, exam, online class and assigned board task from your courses.

- **Month** view: each row shows its semester week ("Wk 9"), and the midterm and final exam weeks are shaded. Click a day to see everything on it in the side panel. On phones, days show coloured dots and the list appears below.
- **Agenda** view: the month as a list, day by day.
- **Colours:** activities green, quizzes gold, exams red, online classes blue, board items purple. Filter chips hide a type, and the course menu shows one course; both are remembered.
- **Your status on each item:** students see ✓ Submitted, their score, or Missing; instructors see how many submissions are waiting to be graded. The top of the page counts what is due, exams, classes and anything missing or waiting to be graded.
- **Coming up** lists the next 7 days.
- **Keyboard:** arrow keys move between days, T jumps to today, and [ and ] change the month.
- **Add to Google Calendar, Outlook or Apple:** copy your private link and subscribe to it. **Make a new link** stops the old one from working, if it was shared by mistake.

## Announcements

**Announcements** in the sidebar shows a red count of the ones you haven't read yet.

- **Reading:** new ones are marked **New** until you open the list or the announcement. Tabs show All, Unread, Pinned, Important, Scheduled and Posted by me. You can filter by course (or school-wide only) and search. **Mark all as read** clears the count.
- **Posting** (instructors for their own courses; administrators for any course or the whole school): choose who sees it (the form shows how many people will be notified), write a title and message, and optionally mark it **Important**, **Pin to the top**, or attach files. A live preview shows how it will look. Line breaks are kept, and links become clickable.
- **Schedule:** choose **Schedule** and pick a date and time. Until then, only you and the course's instructors can see it, and students cannot open its files. At that time everyone is notified (the scheduler runs `announcements:publish` every minute; opening the page also sends any that are due).
- **Seen by:** on your own posts, a bar shows how many of the class have read it. The announcement page also names the students who haven't seen it yet.
- **Editing:** the author, the course instructor or an administrator can edit, pin, unpin or delete a post. Editing something that has already gone out marks it "edited" and does not notify people again.
## Offline mode and the app

LearnBoard can be installed on a phone or computer and keeps working when the connection is weak or gone.

- **Install:** Android and computers: **Install the app** in the account menu, or on **Offline and downloads**. iPhone: Safari → Share → **Add to Home Screen**.
- **Save for offline:** the button on every course header keeps the course's lessons, assignments and files on the device. Only what that person may open is saved (no closed modules or unpublished work). Saved pages refresh whenever they are opened online.
- **Pages you open** are also kept (the last 60), except sign-in, account, privacy and administration pages.
- **When offline:** saved pages open with a banner showing when they were saved. Pages that aren't saved show an offline screen that lists what is.
- **Work done offline:** assignment submissions (text, link and file) and "Mark lesson complete" are kept on the device. They are sent automatically when the connection is back, and a "waiting to send" counter shows in the top bar. If the server refuses something (for example, it was already graded), the reason is shown and nothing is lost.
- **Lateness follows the time the work reaches the server.** The time it was written offline is shown to the teacher as a guide, because a phone's clock can be changed.
- **Drafts:** long answers are kept on the device as you type and restored after a dropped connection.
- **Privacy:** signing out deletes everything this account kept on the device (`Clear-Site-Data`, plus a JavaScript clean-up). Signing in as another person on the same device does the same. **Remove everything from this device** is on Offline and downloads.
- **Files:** `public/sw.js` (service worker), `public/js/offline.js` and `public/js/offline-db.js` (page side and on-device store), `public/offline.html`, `public/manifest.webmanifest` and `public/img/icons/`. After changing the service worker, bump `VERSION` in `sw.js`.
- **HTTPS is required** for offline mode on a real server; browsers allow it without HTTPS only on `localhost`. Phones that open the app by a local IP address over plain HTTP get the normal site, without offline mode.
## Boards

There are three kinds of board:

- **Course planner** (the course’s **Board** tab): the 18 weeks of the semester, each with its unit, its dates, attendance, and live cards for the week’s lessons, activities, quizzes, exams and online classes.
  - Nothing is typed twice. Change a due date and the card moves to its new week.
  - **Instructors** see class numbers on each card (“32/39 submitted · 12 to grade”, quiz averages, lessons finished) and can add their own **to-dos** to any week. To-dos are private to the course’s instructors. They are kept on the course’s planner board, which opens as a full board (table, kanban, calendar, automations) from **To-dos as a table**.
  - **Students** see the same weeks as their own roadmap: Done, Submitted, their score, Due, or Missing. **Parents** see their child’s.
  - Filter chips show only what needs attention, or one kind of card.
- **Team boards** for group work: the instructor makes one per team from an activity (**Team boards** on the activity page), picking the members; the first one picked leads.
  - Members add and update their tasks.
  - Everyone in the course can view a team board; only its members and the instructor can change it.
  - The panel at the top shows the linked activity, each member’s share of the work (finished tasks, tasks they own and updates they posted) and how far each stage (Plan, Build, Test and present) has got.
  - Students find their team on the activity page and under the Board tab.
- **Other boards** from the Boards page, for anything else: personal plans, department work, templates. A board made there for a course becomes a team board led by its maker.

Custom columns, views, automations and templates work on every board: they’re the advanced tools, not the starting point.

## Attachments

Instructors can attach files to **lessons**, **assignments** and **quizzes** (quiz files are on the quiz Settings tab):

- **Adding:** drag files onto the upload area or browse for them, several at a time. Each file can be up to 20 MB. To add a file used before, tick it under **Add from the course file library**.
- **Removing:** tick **Remove** next to a file, then save.
- **Preview:** **Preview** opens a file in a viewer on the page, with arrows to move between the item’s files. It’s on lessons, assignments and quizzes, on the files in the edit form, on student submissions in the grading panel, and on board updates.
  - PDFs, images and audio show as they are.
  - Word, PowerPoint and Excel files (.docx, .pptx, .xlsx and the OpenDocument versions) show their text, slides (with speaker notes) and cells, without formatting or pictures.
  - Text and CSV files show as they are; ZIP files list their contents.
  - Files picked for upload can be previewed before saving: PDF, images, audio, text and CSV.
  - The server reads every file itself; no file goes to an outside viewer such as Google or Microsoft. Older .doc, .ppt and .xls files can’t be previewed; download them instead.
- **For students:** students can preview and download every file. They only get files for items they can open: published assignments and quizzes, and lessons in modules that have opened. Nobody outside the course can open them.
- **File types:** PDF, PowerPoint, Word, Excel, OpenDocument, text/CSV, images, audio and ZIP/RAR/7z. To change the list, set `UPLOAD_MIMES` in `.env`. Programs and web pages are refused.
- **Videos are links, not uploads.** Video files are refused. For a video lesson, paste a YouTube, Vimeo or Google Drive link and it plays inside the lesson; other video sites get an "Open video" button.
- **Course copies** (**Copy to a new term**) keep the files.

## Interface shortcuts

- **Ctrl K** (⌘K on a Mac), or **Jump to…** in the top bar: open any page, course or course tab by typing, for example “ITCC grades”.
- **/** jumps to search.
- **Dark mode:** the moon/sun button in the top bar. It follows the device setting until someone picks, and the choice is remembered on that device.
- **Modules** on a course page can be collapsed. The choice is remembered per course, and the current week stays open.

## Dummy class data

`php artisan dummy:class` fills ITCC 100 with a made-up semester, for trying out the gradebook, grade sheet, dashboards, reports and file previews. It adds:

- 40 students, one of them dropped
- 11 quizzes and term exams, with graded attempts
- 13 performance tasks and projects, with graded submissions. Each submission has a file: a document, slide deck or PDF written in the student’s name
- 36 attendance sessions (LAB and LEC, weeks 1–18)
- 30 lessons, with completions
- 6 announcements (one pinned, two important), with who has read each
- 6 online classes (consultations and exam reviews), with made-up meeting links
- Unit files on the lessons: slides (.pptx), a handout (.pdf), a reading guide (.docx), and practice spreadsheets (.xlsx) for Units 3 and 4
- Instructions (.docx) on every activity, plus a rubric (.xlsx) on each performance task
- **Boards:**
  - The course planner gets the instructor’s own to-dos (book the lab, print exam papers, item analysis, encode grades) and an “After the semester” group with a few open wrap-up tasks. Lessons, activities, quizzes and online classes show on the planner by themselves. The board’s own columns and groups stay.
  - Each final-project team (8 teams of 4–5 students) gets a team board linked to the Digital/Technology-Based Project, with a leader and members, tasks in Plan / Build / Test and present, progress, comments with files (interview notes, test results), an instructor comment and an activity history. Weaker teams have tasks that are Stuck or In progress.

Details:

- **Telling it apart:** dummy students have `DM-` Student IDs and `@dummy.learnboard.test` emails. Their password is `LearnBoard2026`.
- **Repeat runs:** running it again replaces the earlier dummy data instead of adding more.
- **Other courses and sizes:** `php artisan dummy:class "CS101" --students=25`.
- **GE 13, GE 5 and ITPC 113** get their own quizzes, exams, activities, announcements and project ideas (Living in the IT Era, Ethics, Technopreneurship); any other course gets the ITCC 100 content.
- **Shared students:** the same student number is the same student in every course, so `php artisan dummy:class "GE 5"` enrolls the ITCC 100 students. Use `--from=41 --section="BSIT - 3A"` for a different group. Removing one course's data keeps the students other courses still have.
- **Files:** all content is made up and stored under `storage/app/private/dummy/<course id>`. They are real Office and PDF files, so they open in Word, PowerPoint and Excel as well as in the previewer.
- **Removing it:** `php artisan dummy:class --remove` (or `dummy:class "GE 5" --remove`) deletes everything it added to that course, files included. The course and its modules stay.

## What's built

Numbers refer to `LMS-Feature-List.md`.

**Must-haves:** 1–4, 6, 7, 10–13, 16–19, 21–24, 28, 29, 31, 33–38, 41, 42, 44–46, 50–53, 55–58, 62–65, 68, 69, 71, 72, 74–79, 83, 89–95, 97, 99, 100, 108–115, 120, 154.

**Nice-to-haves:** 15 parent linking, 20 timeline view, 27 drag-and-drop and bulk edit, 30 automation recipes, 39 release dates, 43 late rules, 54 grade lock, 59 recording links, 66 notification preferences, 70 iCal feed, 80 at-risk flags, 125 AI announcement drafting.

**Partial:**
- 78: reports export to CSV (opens in Excel). PDFs come from the browser's Print → Save as PDF.
- 103: system settings cover the school name, registration, grading scale and AI. Mail and storage settings live in `.env`.
- 104: CSV user import and grade/report exports only.
- 160: keyboard and screen-reader basics and contrast-checked status pills, but no formal WCAG audit.

**Not built yet (Must):**
- 84: mobile REST API
- 96: HTTPS and encryption at rest. These are deployment settings: HTTPS on the server, plus `SESSION_ENCRYPT=true`. Stored API keys and 2FA secrets are already encrypted.
- 98: backup and restore

**Not built:** the remaining nice-to-haves (5, 8, 9, 14, 25, 26, 32, 40, 47–49, 60, 61, 67, 73, 81, 82, 85–88, 101, 102, 105–107, 116–119, 121–124, 126–153, 155–179).

## Layout

- `app/Models`: users, academic structure, courses and content, assessments, boards, automations, audit and AI logs
- `app/Http/Controllers`: one controller per area; `Admin/` for administration
- `app/Services`: `AutomationEngine`, `Ai/AiService`, `Ai/ClaudeDriver`
- `app/Support`: grades, calendar events, CSV, TOTP (two-factor), uploads, notifications, view helpers
- `resources/views`: Blade pages; `components/layouts` holds the app and guest layouts
- `public/css/app.css`, `public/js/app.js`: brand styles and board interactions

Security notes: every record-level check goes through the gates in `AppServiceProvider` (`view-course`, `manage-course`, `view-board`, `edit-board`, `manage-board`). Uploads are stored privately and only served by `FileController` after an access check. Sensitive actions (grade changes, role changes, sign-ins, exports) are written to `audit_logs`.

## Class record

Every course has a **Class record** tab (teachers only): one sheet with the students down the side and every graded activity across the top, grouped by component (quizzes, performance tasks, project, exam). It follows the course's grading profile and the college's base grade and grade scale.

- **Type scores right in the sheet.** Click a cell and type. `Enter`/`↓` goes down, `Tab`/`→` goes across, `Esc` undoes. Scores save as you go ("Saving…" → "All changes saved"). You can paste a block copied from Excel. A score above the highest possible is refused.
- **Totals update live**: component total and %, term % and grade, semestral % and grade, remarks, and the class average and score counts at the bottom.
- **Views**: Midterm, Final term and Summary tabs (a single view for courses without terms). The student column and Grade column stay in view while scrolling.
- **Find who needs you**: "Needs attention" (conditional, failed, INC/IP/DRP), "Missing scores", and a search box.
- **INC / IP** can be set from the Mark column.
- **Excel** export and **Print** (landscape).
- Quiz and exam scores are read-only here; they come from the quiz attempts. A score typed here creates a graded record for a student who never submitted, with no notification to the student. Every change is written to the audit log.

**Manual scores and columns.** Quiz cells accept a typed score too; it replaces the student's best attempt, and clearing it goes back to the attempt. **Add column** creates a quiz, performance task, assignment, project or exam that exists only in the class record (students never see it; hover its title to remove it). It counts in the grades like any other activity.

**Export, import and templates.** On the class record, **Export** downloads the whole record as Excel; **Import** takes a spreadsheet back in. Download the blank template (your students and columns, no scores), fill it in, and upload it. Students are matched by Student ID or email when the sheet has them, otherwise by name; columns by title. A new title can become a new record-only column (with its component, grading period and highest possible score chosen in the preview). A preview shows every score that would be added or changed, rows that can't be matched and scores above the maximum, and nothing is saved until you press Apply. "Only fill empty cells" keeps existing scores. Totals, grades and remarks in the file are ignored; they are always calculated by LearnBoard. CSV works too. Each score written is recorded in the audit log.
