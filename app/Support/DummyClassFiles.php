<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Module;
use App\Models\User;

/**
 * Made-up files for the dummy class (php artisan dummy:class): lesson slides, handouts, reading guides and
 * practice sheets; activity instructions and rubrics; and one file per student submission. All content is
 * fictional and written for an Introduction to Computing class; student files carry dummy names only.
 */
class DummyClassFiles
{
    public function __construct(private Course $course) {}

    private function head(): string
    {
        return $this->course->code.' · '.$this->course->title;
    }

    private static function lc(string $s): string
    {
        return preg_match('/^[A-Z]{2,}/', $s) ? $s : lcfirst($s);
    }

    private static function weeks(Module $m): string
    {
        return trim(explode('·', (string) $m->summary)[0]);
    }

    /** Short unit name without the "Unit n:" prefix. */
    private static function unit(Module $m): string
    {
        return trim(preg_replace('/^Unit\s+\d+:\s*/', '', $m->title));
    }

    /** @return array{0: string, 1: string} [file name, bytes] */
    public function slides(Module $m, array $topics): array
    {
        $slides = [['title' => $m->title, 'bullets' => [$this->head(), self::weeks($m), 'Agusan del Sur State University']]];
        $slides[] = ['title' => 'Learning outcomes', 'bullets' => array_map(fn ($t) => 'Explain '.self::lc($t).' in your own words', $topics)];
        foreach ($topics as $t) {
            $slides[] = ['title' => $t, 'bullets' => [
                'What '.self::lc($t).' means and why it matters',
                'Examples at school, at home and at work',
                'Key terms to remember for the quiz',
                'Discuss: where have you seen this in your community?',
            ]];
        }
        $slides[] = ['title' => 'Check your understanding', 'bullets' => [
            'Explain '.self::lc($topics[0]).' to a classmate in two sentences.',
            'Give one real example of '.self::lc($topics[count($topics) - 1]).'.',
            'Bring your questions to the LAB session.',
        ]];

        return [preg_replace('/^Unit\s+(\d+):.*/', 'Unit $1 slides', $m->title).' - '.self::unit($m).'.pptx', OfficeFiles::pptx($slides, $this->course->instructor?->name ?? 'LearnBoard')];
    }

    /** @return array{0: string, 1: string} */
    public function handout(Module $m, array $topics): array
    {
        $blocks = [['title', $m->title.' - Handout'], ['p', $this->head().' · '.self::weeks($m)], ['h1', 'Learning outcomes']];
        foreach ($topics as $t) {
            $blocks[] = ['li', 'Describe '.self::lc($t).' and give an example.'];
        }
        foreach ($topics as $t) {
            $blocks[] = ['h1', $t];
            $blocks[] = ['p', $t.' is one of the building blocks of this unit. Read the lecture notes, then write a short definition in your notebook using your own words. '
                .'Look for one example at home or in the computer laboratory, and be ready to share it in class.'];
            $blocks[] = ['p', 'Guide questions: What is it? Where is it used? What could go wrong if it is missing or misused?'];
        }
        $blocks[] = ['h1', 'Before the next class'];
        $blocks[] = ['li', 'Finish the lessons in this unit on LearnBoard.'];
        $blocks[] = ['li', 'Answer the short quiz before the due date.'];

        return [preg_replace('/^Unit\s+(\d+):.*/', 'Unit $1 handout', $m->title).'.pdf', OfficeFiles::pdf($blocks, $m->title.' - Handout')];
    }

    /** @return array{0: string, 1: string} */
    public function readingGuide(Module $m, array $topics): array
    {
        $blocks = [['title', 'Reading guide: '.self::unit($m)], ['p', $this->head().' · '.self::weeks($m)],
            ['p', 'Use this guide while reading the lessons. Answer the questions in your notebook; they are not graded but they prepare you for the quiz.']];
        foreach ($topics as $i => $t) {
            $blocks[] = ['h1', ($i + 1).'. '.$t];
            $blocks[] = ['li', 'Define '.self::lc($t).'.'];
            $blocks[] = ['li', 'List two examples you have seen or used.'];
            $blocks[] = ['li', 'Why is it important for a computing student to understand this?'];
        }
        $blocks[] = ['h2', 'Reminder'];
        $blocks[] = ['p', 'Bring this guide to the LAB session. Your instructor may call on you to share an answer.'];

        return [preg_replace('/^Unit\s+(\d+):.*/', 'Unit $1 reading guide', $m->title).'.docx', OfficeFiles::docx($blocks, $this->course->instructor?->name ?? 'LearnBoard')];
    }

    /** Practice spreadsheets for the units that use them. @return array{0: string, 1: string}|null */
    public function practiceSheet(Module $m): ?array
    {
        if (str_starts_with($m->title, 'Unit 3')) {
            $rows = [['Decimal', 'Binary', 'Octal', 'Hexadecimal']];
            foreach ([0, 1, 2, 5, 8, 10, 15, 16, 25, 32, 64, 100, 127, 128, 200, 255] as $n) {
                $rows[] = [$n, decbin($n), decoct($n), strtoupper(dechex($n))];
            }
            $quiz = [['Convert this', 'To', 'Your answer'], ['45 (decimal)', 'Binary', ''], ['1101 (binary)', 'Decimal', ''], ['FF (hex)', 'Decimal', ''], ['77 (decimal)', 'Hexadecimal', '']];

            return ['Number systems practice.xlsx', OfficeFiles::xlsx(['Conversion table' => $rows, 'Try these' => $quiz])];
        }
        if (str_starts_with($m->title, 'Unit 4')) {
            $items = [['Bond paper (1 ream)', 1, 260], ['Printer ink', 2, 350], ['USB flash drive 32 GB', 1, 299], ['Internet load (monthly)', 1, 499], ['Notebooks', 4, 45], ['Ballpens (box)', 1, 120]];
            $rows = [['Item', 'Quantity', 'Unit price (PHP)', 'Total (PHP)']];
            foreach ($items as [$name, $q, $p]) {
                $rows[] = [$name, $q, $p, $q * $p];
            }
            $rows[] = ['Grand total', '', '', array_sum(array_map(fn ($i) => $i[1] * $i[2], $items))];

            return ['Spreadsheet practice - school supplies budget.xlsx', OfficeFiles::xlsx(['Budget' => $rows, 'Instructions' => [['Step', 'What to do'], [1, 'Recreate this table in your own spreadsheet.'], [2, 'Use =B2*C2 for each total and =SUM() for the grand total.'], [3, 'Format the prices with two decimals.']]])];
        }

        return null;
    }

    /** @return array<int, array{0: string, 1: string}> instructions (and a rubric for performance tasks) */
    public function activityFiles(Assignment $a): array
    {
        $criteria = $this->criteria($a);
        $doc = [['title', $a->title], ['p', $this->head().' · Due '.$a->due_at->format('l, F j, Y g:i A')], ['h1', 'Instructions'], ['p', (string) $a->instructions],
            ['h1', 'What to submit'], ['li', 'Upload your file on LearnBoard before the due date.'], ['li', 'Use the file name format: Lastname_Firstname - '.$a->title.'.'],
            ['li', 'Late work is accepted with a '.$a->late_penalty_percent.'% deduction.'], ['h1', 'How it is graded (100 points)']];
        foreach ($criteria as [$c, $pts]) {
            $doc[] = ['li', $c.' - '.$pts.' points'];
        }
        $files = [[$a->title.' - instructions.docx', OfficeFiles::docx($doc, $this->course->instructor?->name ?? 'LearnBoard')]];
        if ($a->category === 'performance_task') {
            $rows = [['Criteria', 'Points', 'Excellent', 'Good', 'Fair', 'Needs work']];
            foreach ($criteria as [$c, $pts]) {
                $rows[] = [$c, $pts, $pts, (int) round($pts * 0.8), (int) round($pts * 0.6), (int) round($pts * 0.4)];
            }
            $rows[] = ['Total', 100, '', '', '', ''];
            $files[] = [$a->title.' - rubric.xlsx', OfficeFiles::xlsx(['Rubric' => $rows])];
        }

        return $files;
    }

    private function criteria(Assignment $a): array
    {
        return match (true) {
            str_contains($a->title, 'Presentation') => [['Content and accuracy', 40], ['Organization', 20], ['Visual design', 20], ['Delivery', 20]],
            str_contains($a->title, 'Reflection') => [['Insight', 40], ['Use of examples', 30], ['Organization', 20], ['Grammar and mechanics', 10]],
            default => [['Completeness', 30], ['Accuracy', 30], ['Creativity', 20], ['Neatness and format', 20]],
        };
    }

    /**
     * One student's file for an activity: a slide deck, a PDF or a document, depending on the activity.
     *
     * @return array{0: string, 1: string} [file name, bytes]
     */
    public function submission(Assignment $a, User $s, ?array $pool = null): array
    {
        $name = preg_replace('/[^A-Za-z]+/', '', $s->last_name ?? 'Student').'_'.preg_replace('/[^A-Za-z]+/', '', $s->first_name ?? '');
        $base = $name.' - '.preg_replace('/[^\w\- ]+/', '', $a->title);
        $pool = $pool ?: $this->pool($a->title);
        // Each student picks different sentences, the same ones every run
        $pick = fn (int $n) => collect($pool)->sortBy(fn ($line) => crc32($s->email.$a->id.$line))->take($n)->values()->all();

        if (str_contains($a->title, 'Presentation')) {
            $points = $pick(6);
            $slides = [['title' => $a->title, 'bullets' => [$s->name, $s->year_section ?: 'BSIT - 1A', $this->head()]]];
            foreach (array_chunk($points, 2) as $i => $pair) {
                $slides[] = ['title' => ['Overview', 'How it works', 'Benefits and risks'][$i] ?? 'More', 'bullets' => $pair];
            }
            $slides[] = ['title' => 'Thank you', 'bullets' => ['Questions?']];

            return [$base.'.pptx', OfficeFiles::pptx($slides, $s->name)];
        }

        $blocks = [['title', $a->title], ['p', $s->name.' · '.($s->year_section ?: 'BSIT - 1A').' · '.$this->course->code]];
        foreach ($pick(4) as $i => $para) {
            if ($i === 0) {
                $blocks[] = ['h1', 'Introduction'];
            } elseif ($i === 2) {
                $blocks[] = ['h1', 'Discussion'];
            }
            $blocks[] = ['p', $para];
        }
        $blocks[] = ['h1', 'Conclusion'];
        $blocks[] = ['p', 'This activity helped me understand the topic better and see how it applies outside the classroom.'];

        if (preg_match('/Infographic|Diagram|Timeline|Cycle/', $a->title)) {
            return [$base.'.pdf', OfficeFiles::pdf($blocks, $a->title)];
        }

        return [$base.'.docx', OfficeFiles::docx($blocks, $s->name)];
    }

    /** Sentences a student might write for each activity. */
    private function pool(string $title): array
    {
        $pools = [
            'Timeline' => ['First generation computers (1940s–1950s) used vacuum tubes and filled whole rooms.', 'Second generation computers used transistors, which made them smaller and more reliable.', 'Third generation computers used integrated circuits, so many transistors fit on one chip.', 'Fourth generation computers use microprocessors; the personal computer belongs here.', 'The fifth generation focuses on artificial intelligence and natural language.', 'Each generation made computers faster, cheaper and easier to use.'],
            'Hardware' => ['The keyboard and mouse are input devices because they send data into the computer.', 'The monitor and printer are output devices.', 'The CPU is the brain of the computer; it processes the instructions.', 'RAM holds data while the computer is on, while the SSD keeps files when it is off.', 'Windows is system software, while the word processor is application software.', 'An antivirus program is a utility that protects the system.'],
            'Data Processing' => ['Input: the student fills in the enrollment form.', 'Processing: the registrar checks the subjects and computes the fees.', 'Storage: the record is saved in the school database.', 'Output: the student receives the certificate of registration.', 'Feedback: errors in the form are corrected and processed again.', 'The cycle repeats every semester.'],
            'Portfolio' => ['I formatted my document with headings, page numbers and a table of contents.', 'My spreadsheet computes the totals with SUM and the average with AVERAGE.', 'My five-slide presentation uses one idea per slide and large readable text.', 'I learned to save my files with clear names in organized folders.', 'Using styles made formatting the whole document faster.', 'I checked my work using print preview before submitting.'],
            'Network' => ['The laboratory uses a star topology with a switch at the center.', 'Each computer connects to the switch using a UTP cable.', 'The router connects the laboratory network to the Internet.', 'The access point lets laptops and phones join through Wi-Fi.', 'The laboratory network is a LAN because it covers one room.', 'A firewall on the router blocks unwanted traffic.'],
            'Phishing' => ['A message asking for my password with an urgent warning is phishing.', 'Misspelled sender addresses are a common warning sign.', 'Legitimate offices do not ask for passwords through e-mail or chat.', 'I hover over links to check the real address before clicking.', 'Prizes I never joined for are usually a trick.', 'When in doubt, I contact the office directly using its official page.'],
            'Infographic' => ['Use a strong, unique password for every account.', 'Turn on two-step verification on e-mail and social media.', 'Think before you click on links and attachments.', 'Update your phone and computer regularly.', 'Do not share personal information with strangers online.', 'Back up your important files.'],
            'Industries' => ['In agriculture, farmers use mobile apps to check weather and market prices.', 'Sensors can measure soil moisture and tell when to irrigate.', 'Drones help map rice fields and spot problems early.', 'Online selling lets farmers reach buyers in other provinces.', 'The challenge is the cost of devices and weak Internet signal in rural areas.', 'Training farmers to use the tools is as important as the technology itself.'],
            'Research' => ['Cloud computing lets people store files and run programs on remote servers.', 'Services like online document editors run in the cloud.', 'Schools save money because they do not need to buy their own servers.', 'Files can be opened from any device with Internet access.', 'The risks are data privacy and depending on a stable connection.', 'Strong passwords and two-step verification reduce the risks.'],
            'Citizenship' => ['Our campaign slogan is "Think before you post."', 'We remind students that what they post online stays online.', 'We encourage respectful comments and reporting cyberbullying.', 'We teach how to check if a news story is true before sharing it.', 'Our poster will be displayed near the computer laboratory.', 'Being a good digital citizen protects ourselves and others.'],
            'Proposal' => ['The problem: our barangay has no easy way to announce schedules for health check-ups.', 'Many residents miss the announcements posted on the barangay hall.', 'We propose a simple SMS and social media announcement system.', 'The system will be managed by the barangay secretary.', 'Expected result: more residents attend the check-ups.', 'We will test it with one purok first.'],
            'Project' => ['We built a simple website that lists the barangay health schedules.', 'Residents can also receive text reminders.', 'We tested the prototype with ten residents and collected feedback.', 'Most testers found it easy to use on their phones.', 'We fixed the date format after the first round of testing.', 'Next, we will train the barangay staff to update the schedules.'],
            'Reflection' => ['In ten years, computing will change education through personalized online learning.', 'Teachers may use AI tools to check work and give faster feedback.', 'Students in far places can attend classes online if Internet access improves.', 'There will be new jobs that we cannot imagine today.', 'We must also think about privacy and fair access for everyone.', 'I want to be ready by learning continuously and using technology responsibly.'],
        ];
        foreach ($pools as $key => $p) {
            if (stripos($title, $key) !== false) {
                return $p;
            }
        }

        return $pools[match (true) {
            stripos($title, 'Matching') !== false => 'Hardware',
            stripos($title, 'Cybersecurity') !== false => 'Infographic',
            stripos($title, 'Technology-Based') !== false => 'Project',
            default => 'Reflection',
        }];
    }
}
