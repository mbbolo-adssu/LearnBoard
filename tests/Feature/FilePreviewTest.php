<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Submission;
use App\Models\User;
use App\Support\FilePreview;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Teachers (and students who can open the item) preview attached files in the page: PDF, Office files as text, sheets, CSV. */
class FilePreviewTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->course = Course::whereNotNull('instructor_id')->whereHas('modules')->firstOrFail();
        $this->teacher = User::findOrFail($this->course->instructor_id);
        $this->student = User::where('role', 'student')->firstOrFail();
        $this->course->enrollments()->firstOrCreate(['user_id' => $this->student->id], ['status' => 'active']);
    }

    /** Builds a small Office file (a ZIP of XML parts) with made-up content. */
    private function office(string $name, array $parts): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'lbp');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($parts as $p => $xml) {
            $zip->addFromString($p, $xml);
        }
        $zip->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    private function docx(): UploadedFile
    {
        $w = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';

        return $this->office('Lab guide.docx', ['word/document.xml' => '<?xml version="1.0"?><w:document '.$w.'><w:body>'
            .'<w:p><w:pPr><w:pStyle w:val="Title"/></w:pPr><w:r><w:t>Lab 3: Loops</w:t></w:r></w:p>'
            .'<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Objectives</w:t></w:r></w:p>'
            .'<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/></w:numPr></w:pPr><w:r><w:t>Write a for loop</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t xml:space="preserve">Submit &lt;script&gt; by </w:t></w:r><w:r><w:t>Friday.</w:t></w:r></w:p>'
            .'</w:body></w:document>']);
    }

    private function pptx(): UploadedFile
    {
        $a = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
        $slide = fn ($lines) => '<?xml version="1.0"?><p:sld '.$a.'><p:cSld><p:spTree>'.implode('', array_map(fn ($l) => '<p:sp><p:txBody><a:p><a:r><a:t>'.$l.'</a:t></a:r></a:p></p:txBody></p:sp>', $lines)).'</p:spTree></p:cSld></p:sld>';

        return $this->office('Week 2.pptx', [
            'ppt/slides/slide1.xml' => $slide(['What is a CPU?', 'Fetch', 'Decode', 'Execute']),
            'ppt/slides/slide2.xml' => $slide(['Memory', 'RAM vs storage']),
            'ppt/slides/slide10.xml' => $slide(['Summary']),
        ]);
    }

    private function xlsx(): UploadedFile
    {
        $s = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

        return $this->office('Scores.xlsx', [
            'xl/workbook.xml' => '<?xml version="1.0"?><workbook '.$s.'><sheets><sheet name="Quiz 1" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/sharedStrings.xml' => '<?xml version="1.0"?><sst '.$s.'><si><t>Item</t></si><si><t>Points</t></si><si><t>Question A</t></si></sst>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet '.$s.'><sheetData>'
                .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>'
                .'<row r="2"><c r="A2" t="s"><v>2</v></c><c r="C2"><v>12.5</v></c></row>'
                .'</sheetData></worksheet>',
        ]);
    }

    private function lessonWith(array $files): Lesson
    {
        $module = $this->course->modules()->first();
        $module->update(['available_from' => null]);
        $this->actingAs($this->teacher)->post(route('lessons.store', $this->course), [
            'module_id' => $module->id, 'title' => 'Preview lesson', 'type' => 'file', 'attachments' => $files,
        ])->assertRedirect();

        return Lesson::where('title', 'Preview lesson')->firstOrFail();
    }

    public function test_office_files_are_read_as_text_slides_and_sheets(): void
    {
        $lesson = $this->lessonWith([$this->docx(), $this->pptx(), $this->xlsx(), UploadedFile::fake()->createWithContent('roster.csv', "Name;Score\nSample A;9\n")]);
        [$doc, $deck, $book, $csv] = $lesson->attachments;

        $this->actingAs($this->teacher)->get($doc->previewUrl())->assertOk()
            ->assertSee('<h1>Lab 3: Loops</h1>', false)->assertSee('<h2>Objectives</h2>', false)
            ->assertSee('class="fp-li">Write a for loop', false)
            ->assertSee('Submit &lt;script&gt; by Friday.', false)->assertDontSee('<script> by', false)
            ->assertSee('Quick preview: the text only');

        // Slides in number order (10 after 2), first line as the title
        $this->get($deck->previewUrl().'?embed=1')->assertOk()->assertDontSee('fp-bar', false)
            ->assertSeeInOrder(['What is a CPU?', 'Fetch', 'Execute', 'Memory', 'Summary']);

        $this->get($book->previewUrl())->assertOk()->assertSee('Quiz 1')
            ->assertSeeInOrder(['Item', 'Points', 'Question A', '12.5']);

        $this->get($csv->previewUrl())->assertOk()->assertSeeInOrder(['Name', 'Score', 'Sample A', '9']);
    }

    public function test_pdf_and_unsupported_files(): void
    {
        $lesson = $this->lessonWith([UploadedFile::fake()->create('handout.pdf', 50, 'application/pdf'), UploadedFile::fake()->create('old.doc', 20, 'application/msword')]);
        [$pdf, $doc] = $lesson->attachments;

        $this->actingAs($this->teacher)->get($pdf->previewUrl())->assertOk()->assertSee($pdf->url(true), false);
        $this->assertFalse($doc->canPreview());
        $this->get(route('files.preview', ['attachment', $doc->id]))->assertOk()->assertSee('No preview for this file')->assertSee('Older Office files');

        // The lesson page offers Preview for the PDF only
        $this->get(route('lessons.show', [$this->course, $lesson]))->assertSee('Preview handout.pdf')->assertDontSee('Preview old.doc');
    }

    public function test_preview_uses_the_same_access_rules_as_download(): void
    {
        $lesson = $this->lessonWith([$this->docx()]);
        $file = $lesson->attachments->first();

        $this->actingAs($this->student)->get($file->previewUrl())->assertOk();

        $lesson->module->update(['available_from' => now()->addWeek()]);
        $this->actingAs($this->student)->get($file->previewUrl())->assertForbidden();
        $this->actingAs($this->teacher)->get($file->previewUrl())->assertOk();

        $outsider = User::create(['name' => 'Outside Student', 'email' => 'outside-preview@example.test', 'password' => 'x-Long-pass-123', 'role' => 'student', 'status' => 'active']);
        $outsider->forceFill(['email_verified_at' => now(), 'privacy_ack_version' => \App\Support\Privacy::noticeVersion(), 'privacy_ack_at' => now()])->save();
        $this->actingAs($outsider)->get($file->previewUrl())->assertForbidden();
    }

    public function test_teacher_previews_a_student_submission(): void
    {
        $assignment = Assignment::create(['course_id' => $this->course->id, 'title' => 'Lab 3 write-up', 'points' => 20, 'published' => true, 'due_at' => now()->addWeek(), 'category' => 'assignment']);
        $this->actingAs($this->student)->post(route('assignments.submit', [$this->course, $assignment]), ['file' => $this->docx()])->assertRedirect();
        $sub = Submission::where('assignment_id', $assignment->id)->where('user_id', $this->student->id)->firstOrFail();

        $this->actingAs($this->teacher)->get(route('assignments.show', [$this->course, $assignment, 'submission' => $sub->id]))
            ->assertOk()->assertSee(route('files.preview', ['submission', $sub->id]), false);
        $this->get(route('files.preview', ['submission', $sub->id]))->assertOk()->assertSee('Lab 3: Loops');

        $other = $this->course->students()->where('users.id', '!=', $this->student->id)->first();
        if ($other) {
            $this->actingAs($other)->get(route('files.preview', ['submission', $sub->id]))->assertForbidden();
        }
    }

    public function test_reader_refuses_broken_files_quietly(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'lbp');
        file_put_contents($path, 'not a zip');
        $this->assertSame('none', FilePreview::read($path, 'broken.docx')['mode']);
        $this->assertTrue(FilePreview::supports('A.PPTX'));
        $this->assertFalse(FilePreview::supports('setup.exe'));
    }
}
