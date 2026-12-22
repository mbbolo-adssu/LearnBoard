<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use App\Support\Uploads;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\DecoratedAdapter;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Tests\TestCase;

/** With a bucket configured, uploads go to object storage and are still served only after the access check. */
class ObjectStorageUploadsTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');

        // Stand-in for a bucket: not a local adapter, so nothing can read it by file path
        $this->root = sys_get_temp_dir().'/lb-bucket-'.uniqid();
        $inner = new LocalFilesystemAdapter($this->root);
        $adapter = new class($inner) extends DecoratedAdapter {};
        Storage::set('s3', new FilesystemAdapter(new Filesystem($adapter), $adapter, ['throw' => true]));
        config(['filesystems.uploads' => 's3']);
    }

    protected function tearDown(): void
    {
        (new \Illuminate\Filesystem\Filesystem)->deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_a_bucket_setting_switches_uploads_to_object_storage(): void
    {
        $config = require base_path('config/filesystems.php');
        $this->assertSame('local', $config['uploads']); // tests pin UPLOADS_DISK=local

        $this->assertSame('s3', Uploads::diskName());
    }

    public function test_attachments_are_stored_in_the_bucket_and_served_after_the_access_check(): void
    {
        $course = Course::whereNotNull('instructor_id')->whereHas('modules')->firstOrFail();
        $teacher = User::findOrFail($course->instructor_id);
        $module = $course->modules()->first();
        $module->update(['available_from' => null]);

        $this->actingAs($teacher)->post(route('lessons.store', $course), [
            'module_id' => $module->id, 'title' => 'Bucket lesson', 'type' => 'file',
            'attachments' => [UploadedFile::fake()->createWithContent('roster.csv', "Name;Score\nSample A;9\n")],
        ])->assertRedirect();
        $file = Lesson::where('title', 'Bucket lesson')->firstOrFail()->attachments->first();

        Storage::disk('s3')->assertExists($file->path);
        Storage::disk('local')->assertMissing($file->path);

        // Download streams from the bucket; preview reads a temporary copy
        $this->get($file->url())->assertOk()->assertDownload('roster.csv');
        $this->get($file->previewUrl())->assertOk()->assertSeeInOrder(['Name', 'Score', 'Sample A', '9']);
        $this->assertSame([], glob(sys_get_temp_dir().'/lb-*') === false ? [] : array_filter(glob(sys_get_temp_dir().'/lb-*'), 'is_file'));

        // Someone outside the course gets nothing
        $outsider = User::create(['name' => 'Outside Student', 'email' => 'outside@example.test', 'password' => 'x-Long-pass-123', 'role' => 'student', 'status' => 'active']);
        $outsider->forceFill(['email_verified_at' => now(), 'privacy_ack_version' => \App\Support\Privacy::noticeVersion(), 'privacy_ack_at' => now()])->save();
        $this->actingAs($outsider)->get($file->url())->assertForbidden();
    }
}
