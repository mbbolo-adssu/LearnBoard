@php
    $ext = strtoupper(pathinfo($name, PATHINFO_EXTENSION));
    $sizeLabel = $size < 1048576 ? max(1, round($size / 1024)).' KB' : round($size / 1048576, 1).' MB';
    $textOnly = in_array($mode, ['doc', 'slides', 'sheets'], true) && ! in_array(strtolower($ext), ['csv'], true);
@endphp
<!DOCTYPE html>
<html lang="en">
<script>(function(){var t=null;try{t=localStorage.getItem('lb-theme')||(document.cookie.match(/(?:^|; )lb-theme=(light|dark)/)||[])[1]}catch(e){}if(t!=='light'&&t!=='dark')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.theme=t;})();</script>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $name }} · Preview · LearnBoard</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=39">
</head>
<body @class(['fp-page', 'fp-embed' => $embed, 'fp-fill' => in_array($mode, ['pdf'], true)])>
    @unless ($embed)
        <header class="fp-bar">
            <span class="file-ico sm" aria-hidden="true">{{ \Illuminate\Support\Str::limit($ext, 4, '') ?: 'FILE' }}</span>
            <strong class="fp-name">{{ $name }}</strong>
            <span class="muted small">{{ $sizeLabel }}</span>
            <span class="spacer"></span>
            <a class="btn btn-sm" href="{{ $downloadUrl }}">Download</a>
        </header>
    @endunless

    <main class="fp-body fp-{{ $mode }}">
        @if ($textOnly)
            <p class="fp-note">Quick preview: the text only. Download the file to see its layout, pictures and formatting.</p>
        @endif

        @switch($mode)
            @case('pdf')
                <iframe class="fp-frame" src="{{ $inlineUrl }}#view=FitH" title="{{ $name }}"></iframe>
                @break

            @case('image')
                <div class="fp-image"><img src="{{ $inlineUrl }}" alt="{{ $name }}"></div>
                @break

            @case('audio')
                <div class="fp-audio"><span class="file-ico k-audio" aria-hidden="true">{{ $ext }}</span><strong>{{ $name }}</strong><audio controls preload="metadata" src="{{ $inlineUrl }}"></audio></div>
                @break

            @case('text')
                <pre class="fp-text">{{ $data['body'] }}</pre>
                @if ($data['cut'])<p class="fp-note">Only the start of this file is shown. Download it to see the rest.</p>@endif
                @break

            @case('doc')
                <article class="fp-doc">
                    @forelse ($data as $p)
                        @if ($p['kind'] === 'h1')<h1>{{ $p['text'] }}</h1>
                        @elseif ($p['kind'] === 'h2')<h2>{{ $p['text'] }}</h2>
                        @elseif ($p['kind'] === 'h3')<h3>{{ $p['text'] }}</h3>
                        @elseif ($p['kind'] === 'li')<p class="fp-li">{{ $p['text'] }}</p>
                        @else<p>{{ $p['text'] }}</p>@endif
                    @empty
                        <p class="muted">This document has no text to show. It may contain only pictures.</p>
                    @endforelse
                </article>
                @break

            @case('slides')
                <div class="fp-slides">
                    @forelse ($data as $i => $s)
                        <section class="fp-slide" aria-label="Slide {{ $i + 1 }}">
                            <span class="fp-slide-n">{{ $i + 1 }}</span>
                            <div class="fp-slide-card">
                                @if ($s['title'] !== '')<h2>{{ $s['title'] }}</h2>@else<h2 class="muted">Slide {{ $i + 1 }}</h2>@endif
                                @if ($s['lines'])<ul>@foreach ($s['lines'] as $l)<li>{{ $l }}</li>@endforeach</ul>@elseif ($s['title'] === '')<p class="muted small">No text on this slide (pictures or shapes only).</p>@endif
                            </div>
                            @if ($s['notes'])<div class="fp-notes"><b>Speaker notes</b>@foreach ($s['notes'] as $l)<p>{{ $l }}</p>@endforeach</div>@endif
                        </section>
                    @empty
                        <p class="muted">No slides found in this file.</p>
                    @endforelse
                </div>
                @break

            @case('sheets')
                @if (count($data))
                    <div class="fp-tabs" role="tablist">
                        @foreach ($data as $i => $sheet)
                            <button type="button" role="tab" aria-selected="{{ $i ? 'false' : 'true' }}" aria-controls="sheet-{{ $i }}" @class(['active' => ! $i]) data-fp-sheet="{{ $i }}">{{ $sheet['name'] ?: 'Sheet '.($i + 1) }}</button>
                        @endforeach
                    </div>
                @endif
                @foreach ($data as $i => $sheet)
                    <div class="fp-sheet" id="sheet-{{ $i }}" role="tabpanel" @if ($i) hidden @endif>
                        @if (empty($sheet['rows']))
                            <p class="muted">This sheet is empty.</p>
                        @else
                            <div class="fp-grid-wrap"><table class="fp-grid">
                                <thead><tr><th></th>@foreach ($sheet['rows'][0] as $c => $_)<th>{{ $c < 26 ? chr(65 + $c) : chr(64 + intdiv($c, 26)).chr(65 + $c % 26) }}</th>@endforeach</tr></thead>
                                <tbody>@foreach ($sheet['rows'] as $r => $row)<tr><th>{{ $r + 1 }}</th>@foreach ($row as $cell)<td @class(['num' => is_numeric($cell)])>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
                            </table></div>
                            @if (count($sheet['rows']) >= 200)<p class="fp-note">Only the first 200 rows are shown.</p>@endif
                        @endif
                    </div>
                @endforeach
                @break

            @case('archive')
                <p class="small muted">{{ number_format($data['total']) }} {{ $data['total'] === 1 ? 'item' : 'items' }} in this ZIP file. Download it to open them.</p>
                <ul class="fp-zip">
                    @foreach ($data['items'] as $it)
                        <li><span>{{ $it['name'] }}</span><span class="muted small">{{ $it['size'] < 1048576 ? max(1, round($it['size'] / 1024)).' KB' : round($it['size'] / 1048576, 1).' MB' }}</span></li>
                    @endforeach
                </ul>
                @break

            @default
                <div class="fp-none">
                    <span class="file-ico" aria-hidden="true">{{ \Illuminate\Support\Str::limit($ext, 4, '') ?: 'FILE' }}</span>
                    <h2>No preview for this file</h2>
                    <p class="muted">{{ $note ?? 'This type of file can’t be shown in the browser.' }}</p>
                    <a class="btn" href="{{ $downloadUrl }}">Download {{ $name }}</a>
                </div>
        @endswitch
    </main>
    @if ($mode === 'sheets' && count($data) > 1)
        <script>
            document.querySelectorAll('[data-fp-sheet]').forEach(function (b) {
                b.addEventListener('click', function () {
                    document.querySelectorAll('[data-fp-sheet]').forEach(function (x) { var on = x === b; x.classList.toggle('active', on); x.setAttribute('aria-selected', on); document.getElementById('sheet-' + x.dataset.fpSheet).hidden = !on; });
                });
            });
        </script>
    @endif
</body>
</html>
