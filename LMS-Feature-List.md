# LearnBoard: LMS Feature List

*Plan. Track. Learn.*

A learning management system with a monday.com-style concept, plus AI.

Stack: Laravel 13, MySQL. Audience: school / university.

**Concept:** each course has a planner board that builds itself from the course (18 weeks of lessons, activities, quizzes, exams and online classes, plus the instructor’s to-dos), and each student sees it as their own roadmap. Team boards handle group projects. Customizable boards, multiple views, automations and dashboards sit on top as advanced tools, with optional AI assistance.

**Roles:** SA = Super Admin, AD = Admin/Registrar, IN = Instructor, ST = Student, PA = Parent/Guardian, All = every role.

**Out of scope (by choice):** payments and subscriptions, SCORM/xAPI, certificates.

| # | Module | Feature | Description | Roles | Priority |
|---|---|---|---|---|---|
| 1 | Accounts | Registration and login | Sign up and sign in with email and password | All | Must |
| 2 | Accounts | Password reset and email verification | Self-service recovery and verified emails | All | Must |
| 3 | Accounts | Profile management | Edit name, photo, contact info, timezone | All | Must |
| 4 | Accounts | Bulk user import | Create many accounts from a CSV | SA, AD | Must |
| 5 | Accounts | SSO login | Sign in with school Google or Microsoft accounts | All | Nice |
| 6 | Users and roles | Role-based access control | Assign roles that decide what each user can see and do | SA, AD | Must |
| 7 | Users and roles | Activate, deactivate, archive users | Disable accounts without deleting history | SA, AD | Must |
| 8 | Users and roles | Custom roles and permissions | Build roles such as Teaching Assistant | SA | Nice |
| 9 | Users and roles | Impersonate user | Support staff view the system as another user | SA | Nice |
| 10 | Academic structure | Programs and departments | Manage degree programs and departments | AD | Must |
| 11 | Academic structure | Academic terms | Define semesters and school years | AD | Must |
| 12 | Academic structure | Sections and class groups | Group students into sections per course | AD, IN | Must |
| 13 | Academic structure | Enrollment management | Enroll manually, in bulk, or by enrollment code | AD, IN, ST | Must |
| 14 | Academic structure | Prerequisites and capacity limits | Block enrollment unless rules are met | AD | Nice |
| 15 | Academic structure | Parent–student linking | Connect guardians to their children's accounts | AD, PA | Nice |
| 16 | Boards | Boards | Course planner built from the course's content (live cards per week; instructor to-dos; student roadmap), team boards for group work, and customizable boards for anything else | AD, IN, ST (limited) | Must |
| 17 | Boards | Groups and items | Rows grouped by week, module or class | AD, IN | Must |
| 18 | Boards | Custom columns | Status, person, date, number, text, file, rating, progress | AD, IN | Must |
| 19 | Boards | Table, Kanban and Calendar views | Switch how the same board data is shown | AD, IN, ST | Must |
| 20 | Boards | Timeline/Gantt view | Show items across a schedule | AD, IN | Nice |
| 21 | Boards | Item detail panel | One place for updates, files, comments and activity per item | All | Must |
| 22 | Boards | Filters, sort, search, saved views | Find items fast and save personal views | All | Must |
| 23 | Boards | Board permissions | Set view, edit or private access per board | AD, IN | Must |
| 24 | Boards | Board templates | Save and reuse a board layout across courses | AD, IN | Must |
| 25 | Boards | Subitems and dependencies | Break work into steps and link related items | IN, ST | Nice |
| 26 | Boards | Formula and connect-boards columns | Calculate values and link data across boards | AD, IN | Nice |
| 27 | Boards | Drag-and-drop and bulk edit | Reorder and update many items at once | AD, IN | Nice |
| 28 | Automations | Trigger-action rules | "When status changes or a date arrives, then notify, assign or move" | AD, IN | Must |
| 29 | Automations | Recurring automations | Scheduled reminders and repeating tasks | AD, IN | Must |
| 30 | Automations | Automation recipes library | Prebuilt rules to switch on, such as late-work alerts | AD, IN | Nice |
| 31 | Automations | Automation log and on/off control | See what ran and pause rules | AD, IN | Must |
| 32 | Automations | Webhook actions | Send events to outside systems | SA, AD | Nice |
| 33 | Courses and content | Course creation | Set title, description, outline and settings | IN, AD | Must |
| 34 | Courses and content | Modules and lessons | Organize content into ordered units | IN | Must |
| 35 | Courses and content | Content types | Text, files, video, links and embeds | IN | Must |
| 36 | Courses and content | Media and file library | Central storage for reusable files | IN, AD | Must |
| 37 | Courses and content | Course progress tracking | Mark lessons complete and show percent done | IN, ST | Must |
| 38 | Courses and content | Course clone and archive | Reuse last term's course or retire it | IN, AD | Must |
| 39 | Courses and content | Release conditions and scheduling | Unlock content by date or completion | IN | Nice |
| 40 | Courses and content | Course catalog and search | Browse and find courses | ST, AD | Nice |
| 41 | Assignments and quizzes | Assignment creation | Instructions, attachments, due dates and points | IN | Must |
| 42 | Assignments and quizzes | Assignment submission | Submit by file, text or link | ST | Must |
| 43 | Assignments and quizzes | Late and resubmission rules | Penalties, grace periods, extra attempts | IN | Nice |
| 44 | Assignments and quizzes | Quizzes | Multiple choice, true/false, short answer | IN, ST | Must |
| 45 | Assignments and quizzes | Timed attempts and attempt limits | Control time and number of tries | IN | Must |
| 46 | Assignments and quizzes | Auto-grading | Score objective questions automatically | IN, ST | Must |
| 47 | Assignments and quizzes | Question bank and randomization | Reuse questions and shuffle them per student | IN | Nice |
| 48 | Assignments and quizzes | Rubrics | Criteria-based scoring | IN, ST | Nice |
| 49 | Assignments and quizzes | Plagiarism check | Check submissions through an external service | IN | Nice |
| 50 | Grading | Gradebook | Per-course grid of every student's scores | IN, AD, ST, PA | Must |
| 51 | Grading | Grading scales and weights | Set letter scales and category weights | AD, IN | Must |
| 52 | Grading | Feedback on submissions | Comments and annotations returned to students | IN, ST | Must |
| 53 | Grading | Grade export | Download grades as CSV or PDF | IN, AD | Must |
| 54 | Grading | Grade lock and finalization | Freeze final grades at term end | AD | Nice |
| 55 | Attendance | Attendance tracking | Mark present, absent or late per session | IN, AD, ST | Must |
| 56 | Online classes and video | Schedule online classes | Create Zoom, Meet or Teams links from a course | IN | Must |
| 57 | Online classes and video | Join from course or calendar | One-click entry to an online class | ST, IN | Must |
| 58 | Online classes and video | Video lesson hosting | Upload or embed video lessons | IN, ST | Must |
| 59 | Online classes and video | Recording links | Attach session recordings to the course | IN, ST | Nice |
| 60 | Online classes and video | Auto attendance from online classes | Import who joined into attendance | IN | Nice |
| 61 | Online classes and video | Built-in video conferencing | Run classes inside the LMS | IN, ST | Nice |
| 62 | Communication | Announcements | Course-wide and system-wide posts | IN, AD, SA | Must |
| 63 | Communication | Comments and @mentions | Discuss on any board item or lesson | All | Must |
| 64 | Communication | Discussion forums | Threaded course discussions | IN, ST | Must |
| 65 | Communication | In-app and email notifications | Alerts for due dates, grades, messages | All | Must |
| 66 | Communication | Notification preferences | Choose which alerts to receive and how | All | Nice |
| 67 | Communication | Direct messaging | Private messages between users | All | Nice |
| 68 | Calendar | Unified calendar | Due dates, classes and events in one view | All | Must |
| 69 | Calendar | Reminders | Scheduled nudges before deadlines | ST, IN | Must |
| 70 | Calendar | iCal/Google Calendar sync | Show LMS events in outside calendars | ST, IN | Nice |
| 71 | Dashboards | Role-based home dashboards | Each role sees what matters to them | All | Must |
| 72 | Dashboards | Board-driven widgets | Charts and counters built from board data | AD, IN | Must |
| 73 | Dashboards | Custom dashboard builder | Arrange and save your own widgets | AD, IN | Nice |
| 74 | Reports | Student progress report | Completion, grades and activity per student | IN, AD, ST, PA | Must |
| 75 | Reports | Course analytics | Completion, engagement and grade distribution | IN, AD | Must |
| 76 | Reports | Attendance report | Attendance by student, section or date range | IN, AD | Must |
| 77 | Reports | Enrollment report | Headcount by program, term and section | AD, SA | Must |
| 78 | Reports | Report export | Download any report as CSV, Excel or PDF | IN, AD, SA | Must |
| 79 | Reports | Audit log report | Who did what and when | SA, AD | Must |
| 80 | Reports | At-risk student alerts | Flag low activity or failing grades (predictions in #132) | IN, AD | Nice |
| 81 | Reports | Instructor activity report | Grading turnaround and course upkeep | AD | Nice |
| 82 | Reports | Scheduled report emails | Send reports on a recurring schedule | AD, SA | Nice |
| 83 | Mobile and offline | Responsive web interface | Full use on phones and tablets | All | Must |
| 84 | Mobile and offline | Mobile REST API | Token-secured API for a mobile client | SA | Must |
| 85 | Mobile and offline | Push notifications | Alerts delivered to phones | All | Nice |
| 86 | Mobile and offline | Offline content access | Download lessons to read without internet | ST | Nice |
| 87 | Mobile and offline | Offline submission queue | Draft work offline and sync later | ST | Nice |
| 88 | Mobile and offline | Native mobile app | Dedicated iOS and Android app | All | Nice |
| 89 | Security | Authorization policies | Enforce role and ownership checks on every record | SA | Must |
| 90 | Security | Two-factor authentication | Required for SA, AD and IN; optional for ST and PA | All | Must |
| 91 | Security | Password policy and login throttling | Strong hashing, complexity rules, lockout after failures | All | Must |
| 92 | Security | Session management | See devices, expire sessions, force logout | All, SA | Must |
| 93 | Security | Audit logging | Record sensitive actions such as grade changes and role edits | SA, AD | Must |
| 94 | Security | Web attack protection | CSRF, XSS and SQL-injection defenses | SA | Must |
| 95 | Security | Secure file uploads | Type and size limits, private storage, safe downloads | SA | Must |
| 96 | Security | Encryption | HTTPS everywhere and encryption of sensitive data at rest | SA | Must |
| 97 | Security | API rate limiting | Prevent abuse of login and API endpoints | SA | Must |
| 98 | Security | Backup and restore | Scheduled database and file backups | SA | Must |
| 99 | Security | Data privacy tools | Consent records, data export and deletion requests | SA, AD | Must |
| 100 | Security | Soft delete and recovery | Restore accidentally deleted records | SA, AD | Must |
| 101 | Security | Malware scan on uploads | Scan submitted files | SA | Nice |
| 102 | Security | IP allowlist for admin | Limit admin access to trusted networks | SA | Nice |
| 103 | Administration | System settings | Email, timezone, locale and storage settings | SA | Must |
| 104 | Administration | Data import and export | Move users, courses and grades in and out | SA, AD | Must |
| 105 | Administration | Institution branding | Logo, colors and custom domain | SA | Nice |
| 106 | Administration | Multi-language support | Translate the interface | SA | Nice |
| 107 | Administration | Public API and webhooks | Let other systems read and write LMS data | SA | Nice |
| 108 | AI foundation | AI provider settings | Connect an AI model provider and set usage limits per institution | SA | Must |
| 109 | AI foundation | AI access controls | Turn AI on or off per role, course or assignment | SA, AD, IN | Must |
| 110 | AI foundation | AI usage and cost tracking | See requests, tokens and spend by user, course and feature | SA, AD | Must |
| 111 | AI foundation | AI audit log | Record AI prompts, outputs and who triggered them | SA, AD | Must |
| 112 | AI foundation | Privacy protection for AI | Mask personal data before it is sent to the model, and block use of data for training | SA | Must |
| 113 | AI foundation | AI content labels | Mark anything AI-generated so users can tell | All | Must |
| 114 | AI foundation | Human approval for grades | AI can suggest scores but never post a final grade without an instructor | IN, AD | Must |
| 115 | AI for students | AI course tutor | Answers questions using only that course's own materials | ST | Must |
| 116 | AI for students | AI study aids | Summaries, flashcards and practice quizzes from lessons | ST | Nice |
| 117 | AI for students | Personalized learning path | Recommends what to study next based on progress and results | ST, IN | Nice |
| 118 | AI for students | AI draft feedback | Gives writing feedback on a draft before submission, without grading it | ST | Nice |
| 119 | AI for students | Semantic search | Finds content by meaning, not just keywords | All | Nice |
| 120 | AI for instructors | AI quiz generation | Creates questions and answer keys from lesson content | IN | Must |
| 121 | AI for instructors | AI content drafting | Drafts lesson outlines, descriptions and activities | IN | Nice |
| 122 | AI for instructors | AI rubric generation | Builds a rubric from an assignment description | IN | Nice |
| 123 | AI for instructors | AI grading suggestions | Proposes scores and reasons for the instructor to accept or change | IN | Nice |
| 124 | AI for instructors | AI feedback drafts | Drafts comments on submissions for the instructor to edit | IN | Nice |
| 125 | AI for instructors | AI message drafting | Drafts announcements and replies to students | IN, AD | Nice |
| 126 | AI for instructors | Auto captions and transcripts | Creates captions and text transcripts for video lessons | IN, ST | Nice |
| 127 | AI for instructors | AI translation | Translates course content and notifications | IN, ST | Nice |
| 128 | AI for boards | AI board builder | Generates a board from a plain-language description | AD, IN | Nice |
| 129 | AI for boards | AI automation builder | Turns "remind students when work is 2 days late" into a rule | AD, IN | Nice |
| 130 | AI for boards | AI column autofill | Fills columns by summarizing, categorizing or extracting from item text | AD, IN | Nice |
| 131 | AI for boards | AI board and dashboard assistant | Answers questions about board and report data, such as "who is behind this week?" | AD, IN | Nice |
| 132 | AI reports | Predictive at-risk detection | Predicts which students may fail or drop out | IN, AD | Nice |
| 133 | AI reports | AI report summaries | Writes plain-language summaries of a report | AD, IN | Nice |
| 134 | AI integrity | Academic integrity signals | Flags possible AI misuse or copying for human review, with no automatic penalties | IN, AD | Nice |
| 135 | AI support | AI help assistant | In-app help for how to use the LMS | All | Nice |
| 136 | Outcomes and curriculum | Learning outcomes mapping | Link course outcomes to program outcomes and assessments | AD, IN | Nice |
| 137 | Outcomes and curriculum | Competency tracking | Show each student's mastery of skills across courses | IN, AD, ST | Nice |
| 138 | Outcomes and curriculum | Curriculum map | Visual map of how courses build toward a program | AD | Nice |
| 139 | Adaptive learning | Adaptive paths | Content and quiz difficulty adjust to each student's results | ST, IN | Nice |
| 140 | Adaptive learning | Prerequisite skill checks | Diagnostic quiz that routes students to remedial or advanced material | ST, IN | Nice |
| 141 | Engagement | Gamification | Points, badges, levels and streaks tied to progress | ST, IN | Nice |
| 142 | Engagement | Leaderboards (opt-in) | Class rankings that students can choose to join | ST | Nice |
| 143 | Collaboration | Group projects | Team boards with shared tasks, files and member contribution tracking | IN, ST | Must |
| 144 | Collaboration | Peer review | Students review each other's work using a rubric | IN, ST | Nice |
| 145 | Collaboration | Shared whiteboard | Real-time sketching and brainstorming in a class | IN, ST | Nice |
| 146 | Collaboration | Study groups | Student-created groups with chat and shared notes | ST | Nice |
| 147 | Assessment integrity | Online proctoring | Webcam and screen monitoring during exams, flagged for human review | IN, AD | Nice |
| 148 | Assessment integrity | Secure exam mode | Locked browser, tab-switch detection, question pools | IN | Nice |
| 149 | Assessment integrity | Oral and video submissions | Students record spoken answers and presentations | IN, ST | Nice |
| 150 | Student services | Academic advising | Advisors track student plans, notes and meetings | AD, ST | Nice |
| 151 | Student services | Support ticketing | Students and staff raise issues and track resolution on a board | All | Nice |
| 152 | Student services | Early-intervention workflows | Automated outreach and case boards for at-risk students | IN, AD | Nice |
| 153 | Student services | Student e-portfolio | Students collect and showcase their best work | ST, IN | Nice |
| 154 | Feedback | Course evaluation surveys | Anonymous end-of-term feedback on courses and instructors | ST, AD | Must |
| 155 | Feedback | Polls and quick surveys | In-class polls and short pulse checks | IN, ST | Nice |
| 156 | Research and capstone | Thesis/capstone tracking | Milestone boards, adviser feedback and panel scheduling | ST, IN, AD | Nice |
| 157 | Research and capstone | Document version history | Compare and restore earlier versions of submitted files | ST, IN | Nice |
| 158 | Resources | Digital library | Shared e-books, papers and links, searchable by course | All | Nice |
| 159 | Resources | Resource booking | Reserve rooms, labs or equipment | ST, IN, AD | Nice |
| 160 | Accessibility | Accessibility compliance | Keyboard navigation, screen-reader support, contrast settings (WCAG) | All | Must |
| 161 | Accessibility | Read-aloud and dyslexia-friendly display | Text-to-speech and readable fonts | ST | Nice |
| 162 | Accessibility | Accommodations manager | Extra time and alternate formats applied per student | AD, IN | Nice |
| 163 | Integrations | LTI support | Plug in third-party learning tools | SA | Nice |
| 164 | Integrations | Student information system sync | Sync students, courses and grades with the school's records system | SA, AD | Nice |
| 165 | Integrations | Cloud storage integration | Attach files from Google Drive or OneDrive | ST, IN | Nice |
| 166 | Integrations | Zapier/Make connectors | No-code links to other apps | SA, AD | Nice |
| 167 | Platform | Multi-campus / multi-tenant | Separate campuses or schools with their own settings and data | SA | Nice |
| 168 | Platform | Feature flags | Turn modules on or off per campus or role | SA | Nice |
| 169 | Platform | Queue and job monitoring | See background jobs, retries and failures | SA | Nice |
| 170 | Platform | Health and uptime monitoring | Alerts on slow pages, errors and storage limits | SA | Nice |
| 171 | Advanced analytics | Learning analytics warehouse | Reporting database separate from the live app | SA, AD | Nice |
| 172 | Advanced analytics | Cohort comparison | Compare outcomes across terms, sections or programs | AD, IN | Nice |
| 173 | Advanced analytics | Content effectiveness | Show which lessons and questions help or confuse students | IN | Nice |
| 174 | Advanced analytics | Engagement heatmaps | Visualize when and where students are active | IN, AD | Nice |
| 175 | Advanced AI | AI curriculum assistant | Suggests gaps and overlaps across courses | AD, IN | Nice |
| 176 | Advanced AI | Voice tutor | Spoken Q&A with the course tutor | ST | Nice |
| 177 | Advanced AI | AI-generated lesson videos and slides | Builds slides and narrated explainers from lesson text | IN | Nice |
| 178 | Advanced AI | Automatic quiz difficulty calibration | Adjusts question difficulty from real student results | IN | Nice |
| 179 | Advanced AI | Bias and fairness review | Checks AI outputs and predictions for uneven treatment across groups | SA, AD | Nice |

## Branding

### Brand idea
LearnBoard makes school work visible and organized. The tagline's three words become the brand's three-part system: **Plan** (indigo), **Track** (teal), **Learn** (coral).

### Personality and voice
- **Personality:** clear, encouraging, organized, and a bit playful.
- **Voice:** short, active, friendly. It speaks to people directly and avoids jargon.
- **Examples:**
  - Empty board: "Nothing planned yet. Add your first lesson."
  - Late work: "2 items need attention."
  - Completion: "Course complete. Nice work."

### Colors

| Role | Name | Hex |
|---|---|---|
| Primary | Indigo (Plan) | `#4F46E5` |
| Secondary | Teal (Track) | `#14B8A6` |
| Accent | Coral (Learn) | `#FF6B5B` |
| Text and dark UI | Ink Navy | `#1E2A4A` |
| Background | Cloud | `#F7F8FC` |

Status colors are the core of the board look, so keep them consistent everywhere:

| Status | Hex |
|---|---|
| Done | `#22A06B` |
| In progress | `#F5A623` |
| In review | `#7C5CFF` |
| Late / stuck | `#E5484D` |
| Not started | `#9AA3B2` |

Check text contrast on every status pill so the app meets accessibility requirements (see #160).

### Typography
- **Headings:** Plus Jakarta Sans, bold.
- **Body and tables:** Inter.
- Both are free on Google Fonts.

### Logo concept
- **Mark:** a rounded square with three columns of different heights, like a board or a progress bar. The columns are indigo, teal and coral, one for each word of the tagline.
- **Wordmark:** "LearnBoard" in Plus Jakarta Sans, with the capital B kept as the point of emphasis.
- **Small version:** the three-column mark alone, for the favicon and app icon.
- **Dark version:** white wordmark on Ink Navy.

### UI style
- Rounded corners (8–12 px), soft shadows and plenty of white space.
- Colored status pills as the main visual element.
- Illustrations: simple flat shapes, no photos of people.
- Icons: outline style with a consistent stroke weight.

### Short brand copy
- **One-liner:** LearnBoard is the learning platform where every course, class and learner has a board.
- **Elevator line:** Plan courses, track progress and help every student learn, with boards, automations and AI built in.

## Assumptions

- There is no Teaching Assistant role. It would come in through #8.
- The Parent role appears only in Nice-to-have features, except shared views such as the gradebook (#50) and progress report (#74).
- AI is optional, controlled by administrators, and any AI model provider can be used (#108).
- AI never finalizes grades without an instructor (#114).
- Rows 136–179 are advanced suggestions. All of them are included here for review; remove any you don't want.
