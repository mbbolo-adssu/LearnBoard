<?php

namespace Database\Seeders;

use App\Http\Controllers\CourseController;
use App\Models\Course;
use App\Models\Department;
use App\Models\Program;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * ITCC 100 Introduction to Computing (CCIS, 1st Sem A.Y. 2026-2027): term grading and one module per unit or exam
 * across the 18-week semester. Safe to run again: it updates instead of duplicating.
 *
 *   php artisan db:seed --class=Itcc100Seeder
 */
class Itcc100Seeder extends Seeder
{
    public function run(): void
    {
        $dept = Department::firstOrCreate(['code' => 'CCIS'], ['name' => 'College of Computing and Information Sciences']);
        $program = Program::firstOrCreate(['code' => 'BSIT'], ['department_id' => $dept->id, 'name' => 'BS Information Technology']);

        $term = Term::where('name', 'like', '1st Semester 2026%2027')->first()
            ?? Term::create(['name' => '1st Semester 2026–2027', 'starts_on' => '2026-08-10', 'ends_on' => '2026-12-13', 'is_current' => false]);
        $instructor = User::where('role', 'instructor')->orderBy('id')->first()
            ?? User::where('role', 'super_admin')->orderBy('id')->first();

        $course = Course::where('code', 'ITCC 100')->first();
        $isNew = ! $course;
        $course ??= new Course(['code' => 'ITCC 100']);
        $course->fill([
            'title' => 'Introduction to Computing',
            'description' => 'Introduction to Computing provides students with fundamental knowledge and understanding of computing concepts, technologies, and their applications in academic, professional, and everyday contexts. The course introduces the history and evolution of computers, computer hardware and software, data and information, operating systems, productivity tools, computer networks, the Internet, cybersecurity, information systems, and emerging technologies. It also explores the social, ethical, and responsible use of computing technologies, including digital citizenship, data privacy, intellectual property, and the impact of technology on individuals, organizations, and society. Through lectures, laboratory activities, case studies, collaborative tasks, and technology-based projects, students develop essential digital literacy, critical thinking, problem-solving, and responsible technology-use.',
            'program_id' => $program->id,
            'term_id' => $term->id,
            'instructor_id' => $course->instructor_id ?? $instructor?->id,
        ]);
        $course->settings = array_merge($course->settings ?? ['ai_enabled' => true, 'self_enroll' => false], [
            'grading_mode' => 'term',
            'term_weights' => ['midterm' => 40, 'final' => 60],
            'weights' => ['quiz' => 20, 'performance_task' => 20, 'project' => 20, 'assignment' => 0, 'exam' => 40],
            'midterm_ends_on' => null, // 18-week semester: midterm = weeks 1–9 (exam in week 9), final term = weeks 10–18
            'semester' => 'First Semester',
            'academic_year' => '2026-2027',
            'class_block' => 'BSIT - 1A',
            'schedule' => "LAB - T 08:00 AM - 11:00 AM (105 Computer Lab 3)\nLEC - W 05:00 PM - 07:00 PM (CCIS (ONLINE CLASS) 4)",
            'gradesheet_id' => '42002',
        ]);
        $course->save();

        if ($isNew && $instructor) {
            app(CourseController::class)->createCourseBoard($course, $instructor);
        }
        // One module per unit or exam across the 18-week semester, opening on its first week.
        // Rebuilt on every run unless lessons were already added to the modules.
        $hasLessons = \App\Models\Lesson::whereIn('module_id', $course->modules()->pluck('id'))->exists();
        if (! $hasLessons) {
            $course->modules()->delete();
            foreach ($this->units() as $i => [$from, $to, $title, $topics]) {
                $start = $course->weekStart($from);
                $end = $course->weekEnd($to);
                $weeks = $from === $to ? "Week {$from}" : "Weeks {$from}–{$to}";
                $dates = $start ? ' ('.$start->format('M j').' – '.$end->format('M j').')' : '';
                $course->modules()->create(['title' => $title, 'summary' => $weeks.$dates.' · '.$topics, 'position' => $i + 1, 'available_from' => $start]);
            }
        }
    }

    private function units(): array
    {
        return [
            [1, 2, 'Unit 1: Foundations of Computing', 'Definition of computing, history and evolution of computers, computer generations, types of computers, characteristics and applications, computing in everyday life.'],
            [3, 3, 'Unit 2: Computer Hardware and Software', 'System components, input, output, processing and storage devices, system, application and utility software, operating systems.'],
            [4, 4, 'Unit 3: Data, Information, and Digital Representation', 'Data and information, the data processing cycle, types of data, binary number system, bits and bytes, storage units, file types and formats.'],
            [5, 6, 'Unit 4: Operating Systems and Productivity Tools', 'OS functions, desktop and mobile OS, file and folder management, word processing, spreadsheets, presentations, cloud-based productivity tools.'],
            [7, 7, 'Unit 5: Computer Networks and the Internet', 'Network concepts, LAN/MAN/WAN, network devices, the Internet and the Web, IP addressing basics, Internet services, browsers and search engines, cloud computing.'],
            [8, 8, 'Unit 6: Cybersecurity and Digital Safety', 'Cyber threats, malware, phishing and social engineering, password security, multi-factor authentication, safe browsing, data protection.'],
            [9, 9, 'Midterm Examination', 'Covers Units 1–6. Midterm grade: 40% of the semestral grade.'],
            [10, 11, 'Unit 7: Information Systems and Computing Applications', 'Information systems; people, processes, data and technology; IT in education, healthcare, business, government and agriculture; digital transformation.'],
            [12, 13, 'Unit 8: Emerging Technologies', 'AI, IoT, big data, blockchain, cloud computing, virtual and augmented reality, robotics, emerging trends.'],
            [14, 15, 'Unit 9: Digital Citizenship, Ethics, and Social Responsibility', 'Digital citizenship and identity, social media responsibility, data privacy (RA 10173), intellectual property, copyright, software piracy, digital divide, responsible AI use.'],
            [16, 17, 'Unit 10: Integrated Computing Project', 'Problem identification, technology selection, solution design, research and evaluation, presentation, reflection.'],
            [18, 18, 'Final Examination', 'Covers Units 7–10. Final term grade: 60% of the semestral grade.'],
        ];
    }
}
