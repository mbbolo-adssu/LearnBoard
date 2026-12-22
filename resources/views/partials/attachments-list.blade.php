{{-- Files on a lesson, assignment or quiz, with an in-page preview (PDF, images, audio, Office files, text) and download. Videos are links, not files. --}}
@if ($attachments->isNotEmpty())
    <section class="attach-list" aria-label="Attachments">
        <div class="attach-h"><span>📎 Attachments</span><span class="count-pill">{{ $attachments->count() }}</span></div>
        @foreach ($attachments as $a)
            <div class="attach">
                <span class="file-ico k-{{ $a->kind() }}" aria-hidden="true">{{ strtoupper(\Illuminate\Support\Str::limit($a->ext(), 4, '')) ?: 'FILE' }}</span>
                <div class="grow">@if ($a->canPreview())<a class="attach-name" href="{{ $a->previewUrl() }}" target="_blank" rel="noopener" data-preview="{{ $a->previewUrl() }}" data-preview-name="{{ $a->name }}" data-preview-download="{{ $a->url() }}">{{ $a->name }}</a>@else<a class="attach-name" href="{{ $a->url() }}">{{ $a->name }}</a>@endif
                    <div class="small muted">{{ $a->kindLabel() }}@if ($a->sizeLabel()) · {{ $a->sizeLabel() }}@endif</div></div>
                @include('partials.preview-button', ['type' => 'attachment', 'id' => $a->id, 'name' => $a->name, 'label' => $a->kind() === 'audio' ? 'Play' : 'Preview'])
                <a class="btn btn-sm btn-secondary" href="{{ $a->url() }}" aria-label="Download {{ $a->name }}">{{ \App\Support\Ui::icon('download') }}<span class="dl-label">Download</span></a>
            </div>
        @endforeach
    </section>
@endif
