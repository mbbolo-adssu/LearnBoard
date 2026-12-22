{{-- Opens a stored file in the preview dialog (or in a new tab without JavaScript). Needs: $type, $id, $name. Optional: $label, $class. --}}
@if (\App\Support\FilePreview::supports($name))
    <a class="{{ $class ?? 'btn btn-sm btn-ghost' }}" href="{{ route('files.preview', [$type, $id]) }}" target="_blank" rel="noopener"
       data-preview="{{ route('files.preview', [$type, $id]) }}" data-preview-name="{{ $name }}" data-preview-download="{{ route('files.download', [$type, $id]) }}"
       aria-label="Preview {{ $name }}">{{ \App\Support\Ui::icon('eye') }}<span>{{ $label ?? 'Preview' }}</span></a>
@endif
