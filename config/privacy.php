<?php

/*
 | Record of Processing Activities (RA 10173, IRR Sec. 26 and NPC registration).
 | Review with the school's Data Protection Officer and adjust to actual practice.
 */
return [
    'activities' => [
        ['name' => 'Account management', 'purpose' => 'Create and secure user accounts; sign-in (including Sign in with Google), two-factor, password reset', 'subjects' => 'Students, parents/guardians, faculty, staff', 'data' => 'Name, email, phone, student number, photo, password hash, Google account ID (only if you sign in with Google), sign-in history, IP address', 'sensitive' => false, 'basis' => 'Contract / legitimate interest (Sec. 12(b), 12(f))', 'recipients' => 'Internal only', 'retention' => 'While the account is active; anonymized after the retention period for inactive accounts'],
        ['name' => 'Enrollment and academic structure', 'purpose' => 'Place students in courses, sections and terms', 'subjects' => 'Students', 'data' => 'Name (last, first, middle initial), student ID, sex, course and year, school email, program, courses, sections; taken from the registrar\'s class list (grade sheet)', 'sensitive' => true, 'basis' => 'Education records: Sec. 13(b) (required by law and regulation for academic records) and 13(f)', 'recipients' => 'Instructors of the course, registrar', 'retention' => 'As required for academic records under CHED/DepEd rules'],
        ['name' => 'Teaching, assessment and grading', 'purpose' => 'Deliver lessons, collect submissions, grade work, give feedback', 'subjects' => 'Students', 'data' => 'Submissions, quiz answers, scores, feedback, lesson progress, final grade and remarks on the grade sheet', 'sensitive' => true, 'basis' => 'Sec. 13(b), 13(f): education records needed for the academic relationship', 'recipients' => 'Instructor, registrar, linked parent/guardian (grades and progress only)', 'retention' => 'As required for academic records'],
        ['name' => 'Attendance', 'purpose' => 'Record class attendance', 'subjects' => 'Students', 'data' => 'Attendance status per session, notes', 'sensitive' => true, 'basis' => 'Sec. 13(b), 13(f)', 'recipients' => 'Instructor, registrar, linked guardian', 'retention' => 'As required for academic records'],
        ['name' => 'Communication and notifications', 'purpose' => 'Announcements, discussions, comments, email and in-app alerts', 'subjects' => 'All users', 'data' => 'Name, email, messages', 'sensitive' => false, 'basis' => 'Contract / legitimate interest (Sec. 12(b), 12(f))', 'recipients' => 'Course members; the school\'s email provider', 'retention' => 'Notifications: per retention setting; posts while the course exists'],
        ['name' => 'Boards and automations', 'purpose' => 'Plan and track course and project work', 'subjects' => 'All users', 'data' => 'Names on assigned items, comments, files, activity history', 'sensitive' => false, 'basis' => 'Legitimate interest (Sec. 12(f))', 'recipients' => 'Board members per board visibility', 'retention' => 'While the board exists'],
        ['name' => 'AI-assisted learning', 'purpose' => 'Course tutor, quiz and announcement drafting', 'subjects' => 'Students, faculty', 'data' => 'Questions typed by the user (emails and phone numbers removed), course materials', 'sensitive' => false, 'basis' => 'Consent (Sec. 12(a)); guardian consent for minors', 'recipients' => 'Anthropic, PBC (AI provider, outside the Philippines); covered by a data processing agreement; not used for model training', 'retention' => 'Prompt text redacted after the AI log retention period'],
        ['name' => 'Security and audit logging', 'purpose' => 'Detect misuse, investigate incidents, show accountability', 'subjects' => 'All users', 'data' => 'Actions taken, IP address, time', 'sensitive' => false, 'basis' => 'Legal obligation / legitimate interest (Sec. 12(c), 12(f)); Sec. 20 security measures', 'recipients' => 'Administrators, DPO', 'retention' => 'Per audit log retention setting'],
    ],

    'request_types' => [
        'access' => 'Access: see what personal data the school holds about me (Sec. 16(c))',
        'correction' => 'Correction: fix inaccurate or incomplete data (Sec. 16(d))',
        'erasure' => 'Erasure: delete or anonymize my data (Sec. 16(e))',
        'blocking' => 'Blocking: stop processing my data (Sec. 16(e))',
        'objection' => 'Objection: object to a specific use of my data (Sec. 16(b))',
        'portability' => 'Portability: get my data in a machine-readable file (Sec. 18)',
        'complaint' => 'Complaint or question for the Data Protection Officer',
    ],
];
