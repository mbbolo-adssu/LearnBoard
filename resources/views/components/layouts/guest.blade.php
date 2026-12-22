@use('App\Support\Ui')
@props(['title' => null, 'split' => false, 'inlineErrors' => false])
{{-- Signed-out pages. $split: brand panel beside the form (sign in, sign up). $inlineErrors: the page shows its own field errors. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}LearnBoard</title>
    <script>(function(){var t=null;try{t=localStorage.getItem('lb-theme')||(document.cookie.match(/(?:^|; )lb-theme=(light|dark)/)||[])[1]}catch(e){}if(t!=='light'&&t!=='dark')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.theme=t;document.documentElement.className='js';})();</script>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;700&display=swap">
    <meta name="theme-color" content="#063D14">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/icons/apple-touch-icon.png') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="LearnBoard">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=43">
    <script src="{{ asset('js/auth.js') }}?v=1" defer></script>
</head>
<body class="auth-body">
<a class="skip" href="#main">Skip to the form</a>
<div @class(['auth-shell', 'is-split' => $split])>
    @if ($split)
        <aside class="auth-aside" aria-label="About LearnBoard">
            <div class="auth-aside-in">
                <a href="{{ url('/') }}" class="auth-aside-brand">{{ Ui::lockup('reversed', 40) }}</a>
                <div class="auth-pitch">
                    <p class="auth-eyebrow">Plan · Track · Learn</p>
                    <h2>Your whole semester on one clear board.</h2>
                    <p>Lessons, activities, quizzes and grades for every class, laid out week by week from Week 1 to finals.</p>
                    <ul class="auth-points">
                        <li><span>{{ Ui::icon('calendar') }}</span><div><strong>Course planner</strong>All 18 weeks, with what is due and what is done.</div></li>
                        <li><span>{{ Ui::icon('qr') }}</span><div><strong>QR attendance</strong>Scan the code in class to check in.</div></li>
                        <li><span>{{ Ui::icon('chart') }}</span><div><strong>Midterm and final grades</strong>See your progress as your work is checked.</div></li>
                        <li><span>{{ Ui::icon('shield') }}</span><div><strong>Private by design</strong>Handled under the Data Privacy Act of 2012.</div></li>
                    </ul>
                </div>
                <div class="auth-sample" aria-hidden="true">
                    <div class="auth-sample-head"><b>Week 5</b><span>Example</span></div>
                    <div class="auth-sample-row"><i class="ok"></i>Lesson: Operating systems<em>Done</em></div>
                    <div class="auth-sample-row"><i class="warn"></i>Activity: Spreadsheet basics<em>Due Fri</em></div>
                    <div class="auth-sample-row"><i class="info"></i>Quiz 3 · 15 items<em>Opens Mon</em></div>
                </div>
            </div>
        </aside>
    @endif
    <main class="auth-main" id="main">
        <div class="auth-top">
            <a href="{{ url('/') }}" class="auth-back">← Home</a>
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="Switch to dark mode" title="Dark mode"><span class="i-moon">{{ Ui::icon('moon') }}</span><span class="i-sun">{{ Ui::icon('sun') }}</span></button>
        </div>
        <div class="auth-panel">
            <div @class(['auth-panel-brand', 'only-narrow' => $split])>@include('partials.brand', ['size' => 48])</div>
            @if (session('status'))<div class="flash flash-ok" role="status">{{ session('status') }}</div>@endif
            @if ($errors->any() && ! $inlineErrors)<div class="flash flash-err" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            {{ $slot }}
        </div>
        <p class="auth-foot">{{ Ui::copyright() }} · Agusan del Sur State University · <a href="{{ route('privacy.notice') }}">Privacy notice</a></p>
    </main>
</div>
</body>
</html>
