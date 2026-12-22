<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\BoardItemUpdate;
use App\Models\Lesson;
use App\Models\Submission;
use App\Support\FilePreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Every stored file is private and is only served here, after an access check (#95). */
class FileController extends Controller
{
    public function download(Request $request, string $type, int $id)
    {
        [$path, $name] = $this->resolve($request, $type, $id);
        $inline = $request->boolean('inline') && preg_match('/\.(pdf|png|jpe?g|gif|webp|mp3|wav|m4a|ogg|oga)$/i', $name);

        return $inline
            ? Storage::disk('local')->response($path, $name, ['X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'"])
            : Storage::disk('local')->download($path, $name, ['X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * In-page preview: PDF, images and audio as they are; Word, PowerPoint, Excel, CSV and text read here
     * and shown as text, slides or tables. Same access check as downloading. Shown inside the preview
     * dialog (?embed=1) or as a page of its own.
     */
    public function preview(Request $request, string $type, int $id)
    {
        [$path, $name] = $this->resolve($request, $type, $id);
        $result = FilePreview::supports($name)
            ? FilePreview::read(Storage::disk('local')->path($path), $name)
            : ['mode' => 'none', 'data' => null, 'note' => FilePreview::hint($name)];

        return response()->view('files.preview', $result + [
            'name' => $name,
            'size' => Storage::disk('local')->size($path),
            'inlineUrl' => route('files.download', [$type, $id, 'inline' => 1]),
            'downloadUrl' => route('files.download', [$type, $id]),
            'embed' => $request->boolean('embed'),
        ])->header('X-Content-Type-Options', 'nosniff')->header('Cache-Control', 'private, no-store')->header('X-Frame-Options', 'SAMEORIGIN');
    }

    /** @return array{0: string, 1: string} stored path and file name, after the access check */
    private function resolve(Request $request, string $type, int $id): array
    {
        $user = $request->user();
        [$path, $name] = match ($type) {
            'lesson' => $this->lesson($user, $id),
            'assignment' => $this->assignment($user, $id),
            'submission' => $this->submission($user, $id),
            'update' => $this->update($user, $id),
            'attachment' => $this->attachment($user, $id),
            default => abort(404),
        };
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return [$path, (string) $name];
    }

    /** Students see files only on items they can open: published assignments and quizzes, lessons in open modules. */
    private function attachment($user, int $id): array
    {
        $a = \App\Models\Attachment::findOrFail($id);
        $item = $a->attachable;
        abort_unless($item, 404);
        [$course, $visible] = match (true) {
            $item instanceof Lesson => [$item->module->course, $item->module->isAvailable()],
            $item instanceof Assignment, $item instanceof \App\Models\Quiz => [$item->course, (bool) $item->published],
            $item instanceof \App\Models\Announcement => [null, $item->canView($user)],
            default => abort(404),
        };
        if ($item instanceof \App\Models\Announcement) {
            abort_unless($visible, 403);

            return [$a->path, $a->name];
        }
        abort_unless($user->can('view-course', $course) && ($visible || $user->can('manage-course', $course)), 403);

        return [$a->path, $a->name];
    }

    private function lesson($user, int $id): array
    {
        $lesson = Lesson::with('module.course')->findOrFail($id);
        abort_unless($user->can('view-course', $lesson->module->course), 403);

        return [$lesson->file_path, $lesson->file_name];
    }

    private function assignment($user, int $id): array
    {
        $a = Assignment::with('course')->findOrFail($id);
        abort_unless($user->can('view-course', $a->course), 403);

        return [$a->attachment_path, $a->attachment_name];
    }

    private function submission($user, int $id): array
    {
        $s = Submission::with('assignment.course')->findOrFail($id);
        $isGuardian = $user->isParent() && $user->children()->whereKey($s->user_id)->exists();
        abort_unless($s->user_id === $user->id || $isGuardian || $user->can('manage-course', $s->assignment->course), 403);

        return [$s->file_path, $s->file_name];
    }

    private function update($user, int $id): array
    {
        $u = BoardItemUpdate::with('item.board')->findOrFail($id);
        abort_unless($u->item && $user->can('view-board', $u->item->board), 403);

        return [$u->file_path, $u->file_name];
    }
}
