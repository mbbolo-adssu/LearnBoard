<?php

namespace App\Support;

use App\Models\Course;
use App\Models\MediaFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Adds and removes the files on a lesson, assignment or quiz from its edit form. */
class Attachments
{
    public const MAX_FILES = 20;

    public static function rules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'attachments.*' => ['file', 'max:'.config('learnboard.upload_max_kb'), 'mimes:'.config('learnboard.upload_mimes'), function ($attr, $file, $fail) {
                $ext = strtolower($file->getClientOriginalExtension());
                if (in_array($ext, \App\Models\Attachment::VIDEO_EXTS, true) || str_starts_with((string) $file->getMimeType(), 'video/')) {
                    $fail('Videos are added as a link (YouTube, Vimeo or Google Drive), not uploaded: '.$file->getClientOriginalName().'.');
                }
            }],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
            'library_files' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'library_files.*' => ['integer'],
        ];
    }

    /** The form fields these rules cover, to keep them out of the model's own data. */
    public const FIELDS = ['attachments', 'remove_attachments', 'library_files'];

    /** @return int number of files added */
    public static function sync(Model $model, Request $request, ?Course $course, string $folder): int
    {
        if ($ids = $request->input('remove_attachments')) {
            $model->attachments()->whereIn('id', (array) $ids)->delete();
        }
        $position = (int) $model->attachments()->max('position');
        $added = 0;
        if ($course && ($ids = $request->input('library_files'))) {
            $media = MediaFile::whereIn('id', (array) $ids)
                ->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhere('course_id', $course->id))->get();
            foreach ($media as $m) {
                if (! $model->attachments()->where('path', $m->path)->exists()) {
                    $model->attachments()->create(['user_id' => $request->user()->id, 'name' => $m->name, 'path' => $m->path, 'mime' => $m->mime, 'size' => $m->size, 'position' => ++$position]);
                    $added++;
                }
            }
        }
        foreach ((array) $request->file('attachments', []) as $file) {
            [$path, $name] = Uploads::store($file, $folder);
            $meta = ['mime' => $file->getMimeType(), 'size' => $file->getSize()];
            $model->attachments()->create(['user_id' => $request->user()->id, 'name' => $name, 'path' => $path, 'position' => ++$position] + $meta);
            // Uploaded files also go to the course file library, so they can be reused on other items
            if ($course) {
                MediaFile::create(['user_id' => $request->user()->id, 'course_id' => $course->id, 'name' => $name, 'path' => $path] + $meta);
            }
            $added++;
        }

        return $added;
    }

    /** Files the user uploaded or that were used in this course, for "add from library". */
    public static function library(Course $course)
    {
        return MediaFile::where(fn ($q) => $q->where('user_id', auth()->id())->orWhere('course_id', $course->id))->latest()->limit(80)->get();
    }

    /** Copy the file list to another item (course copy); the stored files are shared. */
    public static function copy(Model $from, Model $to): void
    {
        foreach ($from->attachments as $a) {
            $to->attachments()->create($a->only('user_id', 'name', 'path', 'mime', 'size', 'position'));
        }
    }
}
