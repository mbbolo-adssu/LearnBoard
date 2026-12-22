{{-- Upload field for a lesson, assignment or quiz: current files (can be removed), drag-and-drop for new ones, and the course file library. --}}
@php($current = $model->exists ? $model->attachments : collect())
@php($library = ($library ?? collect())->reject(fn ($f) => $current->contains('path', $f->path)))
@php($maxMb = round(config('learnboard.upload_max_kb') / 1024))
<fieldset class="field attach-field">
    <legend>Attachments <span class="muted small" style="font-weight:500">· optional</span></legend>
    @if ($current->isNotEmpty())
        <ul class="attach-edit">
            @foreach ($current as $a)
                <li><span class="file-ico k-{{ $a->kind() }}" aria-hidden="true">{{ strtoupper(\Illuminate\Support\Str::limit($a->ext(), 4, '')) ?: 'FILE' }}</span>
                    <span class="grow"><a href="{{ $a->url() }}">{{ $a->name }}</a> <span class="small muted">{{ $a->sizeLabel() }}</span></span>
                    @include('partials.preview-button', ['type' => 'attachment', 'id' => $a->id, 'name' => $a->name])
                    <label class="check small attach-remove"><input type="checkbox" name="remove_attachments[]" value="{{ $a->id }}"> Remove</label></li>
            @endforeach
        </ul>
    @endif
    <label class="dropzone" data-dropzone data-max-kb="{{ config('learnboard.upload_max_kb') }}" data-max-files="{{ \App\Support\Attachments::MAX_FILES }}">
        <input type="file" name="attachments[]" multiple accept="{{ collect(explode(',', config('learnboard.upload_mimes')))->map(fn ($e) => '.'.$e)->implode(',') }}">
        <span class="dz-ico" aria-hidden="true">{{ \App\Support\Ui::icon('download') }}</span>
        <span class="dz-text"><strong>Drop files here</strong> or <u>browse</u></span>
        <span class="dz-hint">PDF, PowerPoint, Word, Excel, images, audio, ZIP · up to {{ $maxMb }} MB each · videos: paste a link instead</span>
    </label>
    <ul class="dz-list" aria-live="polite"></ul>
    @error('attachments')<div class="error">{{ $message }}</div>@enderror
    @foreach ($errors->get('attachments.*') as $messages)<div class="error">{{ $messages[0] }}</div>@endforeach
    @if ($library->isNotEmpty())
        <details class="attach-library"><summary>Add from the course file library ({{ $library->count() }})</summary>
            <div class="attach-library-list">
                @foreach ($library as $f)
                    @php($ext = strtolower(pathinfo($f->name, PATHINFO_EXTENSION)))
                    <label class="check"><input type="checkbox" name="library_files[]" value="{{ $f->id }}"><span class="file-ico sm k-{{ (new \App\Models\Attachment(['name' => $f->name]))->kind() }}" aria-hidden="true">{{ strtoupper(\Illuminate\Support\Str::limit($ext, 4, '')) }}</span> {{ $f->name }}</label>
                @endforeach
            </div></details>
    @endif
</fieldset>
