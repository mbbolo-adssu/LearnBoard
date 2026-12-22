@use('App\Support\Ui')
<!DOCTYPE html>
<html lang="en" class="no-js">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <script>document.documentElement.className = 'js';(function(){var t=null;try{t=localStorage.getItem('lb-theme')||(document.cookie.match(/(?:^|; )lb-theme=(light|dark)/)||[])[1]}catch(e){}if(t!=='light'&&t!=='dark')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.theme=t;})();</script>
    <title>LearnBoard · {{ Ui::schoolName() }}</title>
    <meta name="description" content="LearnBoard is the learning management system of {{ Ui::schoolName() }}: courses, lessons, quizzes, QR attendance and grades in one place.">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;700&display=swap">
    <meta name="theme-color" content="#063D14">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/icons/apple-touch-icon.png') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="LearnBoard">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=43">
</head>
<body class="lp">
<a class="skip" href="#main">Skip to content</a>

<header class="lp-nav" data-lp-nav>
    <div class="lp-wrap lp-nav-in">
        @include('partials.brand', ['size' => 40, 'class' => 'start', 'variant' => 'reversed'])
        <nav class="lp-links" aria-label="Page sections">
            <a href="#features">Features</a><a href="#roles">How it works</a><a href="#semester">Semester</a><a href="#app">Mobile app</a><a href="#privacy">Privacy</a>
        </nav>
        <div class="lp-nav-actions">
            <button type="button" class="icon-btn theme-toggle lp-theme" data-theme-toggle aria-label="Switch to dark mode" title="Dark mode"><span class="i-moon">{{ Ui::icon('moon') }}</span><span class="i-sun">{{ Ui::icon('sun') }}</span></button>
            <a class="btn btn-on-dark" href="{{ route('login') }}">Sign in</a>
            @if ($canRegister)<a class="btn btn-gold lp-hide-sm" href="{{ route('register') }}">Create account</a>@endif
        </div>
    </div>
</header>

<main id="main">
    {{-- Hero --}}
    <section class="lp-hero">
        <div class="lp-wrap lp-hero-in">
            <div class="lp-hero-copy">
                <span class="lp-pill"><i aria-hidden="true"></i>Learning management system of {{ Ui::schoolName() }}</span>
                <h1>Plan. Track.<br><span class="lp-grad">Learn.</span></h1>
                <p class="lp-lead">Courses, lessons, quizzes, attendance and grades for every class, in one place that works on any phone.</p>
                <div class="lp-cta">
                    <a class="btn btn-gold btn-lg" href="{{ route('login') }}">Sign in to LearnBoard {{ Ui::icon('arrow') }}</a>
                    @if ($canRegister)<a class="btn btn-on-dark btn-lg" href="{{ route('register') }}">Create an account</a>@else<a class="btn btn-on-dark btn-lg" href="#features">See what's inside</a>@endif
                </div>
                <ul class="lp-trust">
                    <li>{{ Ui::icon('shield') }} Data Privacy Act compliant</li>
                    <li>{{ Ui::icon('qr') }} QR attendance</li>
                    <li>{{ Ui::icon('sparkle') }} AI study help</li>
                    <li>{{ Ui::icon('wifi-off') }} Works offline</li>
                </ul>
            </div>

            {{-- Product preview (illustration, example data) --}}
            <div class="lp-stage" aria-hidden="true" data-lp-stage>
                <div class="lp-window">
                    <div class="lp-window-bar"><i></i><i></i><i></i><span>LearnBoard · Home</span></div>
                    <div class="lp-window-body">
                        <div class="lp-mini-eyebrow">Monday · Student</div>
                        <div class="lp-mini-h">Good morning, Ana</div>
                        <div class="lp-mini-kpis">
                            <div><b>2</b><span>Due this week</span></div>
                            <div class="good"><b>1.75</b><span>Average grade</span></div>
                            <div><b>18/24</b><span>Lessons done</span></div>
                        </div>
                        <div class="lp-mini-list">
                            <div><i class="d-quiz"></i><span>Quiz 3 · Networks</span><em class="tag-warn">Due today</em></div>
                            <div><i></i><span>Lab 2 · Spreadsheets</span><em>Thu</em></div>
                            <div><i class="d-done"></i><span>Read: The CPU</span><em class="tag-ok">Done</em></div>
                        </div>
                        <div class="lp-mini-progress"><span style="width:75%"></span></div>
                        <div class="lp-mini-foot">Introduction to Computing · 75% of lessons</div>
                    </div>
                </div>
                <div class="lp-float lp-float-qr">
                    <div class="lp-qr">{!! \App\Support\QrCode::svg('LearnBoard', 1, 'Example QR code') !!}</div>
                    <div><b>Checked in</b><span>Present · 7:58 AM</span></div>
                </div>
                <div class="lp-float lp-float-quiz">
                    <span class="qz-ring" style="--p:92;--c:#22A06B;--size:52px"><b>92<small>%</small></b></span>
                    <div><b>Quiz 3 submitted</b><span>11 of 12 correct</span></div>
                </div>
                <div class="lp-float lp-float-note"><span class="lp-note-dot"></span><div><b>New announcement</b><span>Midterm exam on week 9</span></div></div>
            </div>
        </div>

        <div class="lp-wrap">
            <dl class="lp-stats" data-lp-stats>
                @foreach ([['courses', 'Active courses'], ['students', 'Students'], ['lessons', 'Lessons'], ['quizzes', 'Quizzes taken'], ['checkins', 'Class check-ins']] as [$k, $label])
                    <div><dt>{{ $label }}</dt><dd data-count="{{ $stats[$k] }}">{{ number_format($stats[$k]) }}</dd></div>
                @endforeach
            </dl>
        </div>
    </section>

    {{-- Features --}}
    <section class="lp-section" id="features">
        <div class="lp-wrap">
            <div class="lp-head lp-reveal">
                <span class="lp-kicker">Features</span>
                <h2>Everything a class needs</h2>
                <p>From the first lesson to the final grade sheet, without juggling five different apps.</p>
            </div>
            <div class="lp-bento">
                <article class="lp-tile lp-tile-wide lp-reveal">
                    <div class="lp-tile-ico">{{ Ui::icon('list') }}</div>
                    <h3>Quizzes and exams</h3>
                    <p>One question at a time with big, colourful answer tiles, a timer, a question map and autosave. Students see their results right away; instructors see which questions to teach again.</p>
                    <div class="lp-answers" aria-hidden="true"><span class="c0"><b>A</b>Central Processing Unit</span><span class="c1"><b>B</b>Computer Power Unit</span><span class="c2"><b>C</b>Core Program Utility</span><span class="c3"><b>D</b>Control Panel Unit</span></div>
                </article>
                <article class="lp-tile lp-tile-qr lp-reveal">
                    <div class="lp-tile-ico">{{ Ui::icon('qr') }}</div>
                    <h3>QR attendance</h3>
                    <p>Project a code; students scan it with their phone camera. It changes every 30 seconds, so it can't be shared from outside the room.</p>
                    <div class="lp-scan" aria-hidden="true"><span class="lp-scan-n">36</span><span>of 39 checked in</span></div>
                </article>
                <article class="lp-tile lp-reveal">
                    <div class="lp-tile-ico">{{ Ui::icon('book') }}</div>
                    <h3>Courses and lessons</h3>
                    <p>Weekly modules with readings, slides, files and video links. Progress saves as students go.</p>
                </article>
                <article class="lp-tile lp-reveal">
                    <div class="lp-tile-ico">{{ Ui::icon('chart') }}</div>
                    <h3>Gradebook</h3>
                    <p>Midterm and final grades on the 1.00–5.00 scale, ready to export in the registrar's grade sheet format.</p>
                </article>
                <article class="lp-tile lp-reveal">
                    <div class="lp-tile-ico">{{ Ui::icon('board') }}</div>
                    <h3>Boards</h3>
                    <p>Plan a course or a project on boards with statuses, owners, due dates and automations.</p>
                </article>
                <article class="lp-tile lp-reveal">
                    <div class="lp-tile-ico">{{ Ui::icon('sparkle') }}</div>
                    <h3>AI tutor</h3>
                    <p>Students ask about their lessons; instructors draft questions and announcements, then review them.</p>
                </article>
                <article class="lp-tile lp-reveal">
                    <div class="lp-tile-ico">{{ Ui::icon('calendar') }}</div>
                    <h3>Calendar and online classes</h3>
                    <p>Every due date and Zoom, Meet or Teams class in one calendar, with one-click join.</p>
                </article>
                <article class="lp-tile lp-reveal">
                    <div class="lp-tile-ico">{{ Ui::icon('users') }}</div>
                    <h3>Parent view</h3>
                    <p>Parents and guardians see grades, attendance and missing work for their children.</p>
                </article>
            </div>
        </div>
    </section>

    {{-- Roles --}}
    <section class="lp-section lp-alt" id="roles">
        <div class="lp-wrap">
            <div class="lp-head lp-reveal">
                <span class="lp-kicker">How it works</span>
                <h2>Made for everyone at {{ Ui::schoolName() }}</h2>
            </div>
            <div class="lp-tabs" role="tablist" aria-label="Who are you?" data-lp-tabs>
                @foreach (['student' => 'Students', 'instructor' => 'Instructors', 'parent' => 'Parents', 'admin' => 'Administrators'] as $k => $label)
                    <button type="button" role="tab" id="tab-{{ $k }}" aria-controls="role-{{ $k }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @class(['active' => $loop->first])>{{ $label }}</button>
                @endforeach
            </div>
            @php($roles = [
                'student' => ['Your day at a glance', [['Sign in', 'Use your university email. Join a course with the enrollment code from your instructor.'], ['Learn week by week', 'Open lessons, files and videos, pick up where you left off, and save a course to read offline.'], ['Take quizzes and check in', 'Answer one question at a time; scan the QR code at the start of class.'], ['Watch your progress', 'See grades, feedback and attendance as soon as they are posted.']]],
                'instructor' => ['Less admin, more teaching', [['Set up the course', 'Modules for the 18-week semester, lessons, files and assignments.'], ['Build quizzes fast', 'Type the choices and click the right one, or draft questions from your lessons with AI.'], ['Take attendance in seconds', 'Project the QR code; the class list fills itself in.'], ['Grade and export', 'A grading queue, class analytics and the registrar grade sheet in one click.']]],
                'parent' => ['Stay in the loop', [['Get linked', 'The registrar links your account to your child\'s.'], ['See how they are doing', 'Grades, attendance and lesson progress for every course.'], ['Spot problems early', 'Missing work and low grades are flagged on your home page.'], ['Reach the teacher', 'Instructor contacts are one tap away.']]],
                'admin' => ['Run the whole school', [['Manage people and courses', 'Users, roles, programs, terms and sections in one place.'], ['Watch what matters', 'Privacy requests, courses without instructors and grading backlogs surface on your home page.'], ['Reports', 'Enrollment, attendance and grade reports, ready to export.'], ['Stay compliant', 'Consent records, data requests and breach logs for RA 10173.']]],
            ])
            @foreach ($roles as $k => [$title, $steps])
                <div class="lp-panel lp-reveal" role="tabpanel" id="role-{{ $k }}" aria-labelledby="tab-{{ $k }}" @unless ($loop->first) data-hidden @endunless>
                    <h3>{{ $title }}</h3>
                    <ol class="lp-steps">
                        @foreach ($steps as [$h, $p])<li><b>{{ $h }}</b><span>{{ $p }}</span></li>@endforeach
                    </ol>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Semester --}}
    <section class="lp-section" id="semester">
        <div class="lp-wrap lp-sem">
            <div class="lp-reveal">
                <span class="lp-kicker">Built for our calendar</span>
                <h2>An 18-week semester, the way we run it</h2>
                <p>Midterm exams in week 9, finals in week 18. Grades follow the university scale: <strong>Midterm 40% and Final 60%</strong>, on <strong>1.00 to 5.00</strong> with <strong>75%</strong> to pass.</p>
            </div>
            <div class="lp-weeks lp-reveal" aria-label="Semester of 18 weeks with the midterm exam in week 9 and the final exam in week 18">
                @for ($w = 1; $w <= 18; $w++)
                    <span @class(['exam' => in_array($w, [9, 18], true), 'mid' => $w <= 9]) style="--i:{{ $w }}"><b>{{ $w }}</b></span>
                @endfor
                <div class="lp-weeks-labels"><span>Week 1</span><span class="m">Midterm · wk 9</span><span class="f">Final · wk 18</span></div>
                <div class="lp-scale">
                    @foreach (['1.00' => '97–100%', '1.75' => '88%', '2.50' => '79%', '3.00' => '75% · passing', '5.00' => 'Below 75%'] as $g => $l)
                        <div @class(['fail' => $g === '5.00'])><b>{{ $g }}</b><span>{{ $l }}</span></div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- Offline-friendly mobile app (PWA) --}}
    <section class="lp-section lp-alt" id="app">
        <div class="lp-wrap lp-app">
            <div class="lp-app-copy lp-reveal">
                <span class="lp-kicker">Offline-friendly mobile app</span>
                <h2>Keeps working when the signal doesn't</h2>
                <p class="lp-app-lead">Install LearnBoard on your phone straight from the browser. Read saved lessons with no data, and submit work even when you're offline.</p>
                <ul class="lp-app-list">
                    <li><span class="lp-app-ico">{{ Ui::icon('phone') }}</span><div><b>Install in one tap</b><span>Add it to your home screen on Android or iPhone. It opens full screen like any app, with no app store and no large download.</span></div></li>
                    <li><span class="lp-app-ico">{{ Ui::icon('download') }}</span><div><b>Save courses for offline</b><span>Lessons, slides and handouts stay on your phone, ready at home, on the bus, or wherever the signal is weak.</span></div></li>
                    <li><span class="lp-app-ico">{{ Ui::icon('refresh') }}</span><div><b>Submit even with no signal</b><span>Your work is kept on the phone and sent automatically when you're back online. Long answers are saved as you type.</span></div></li>
                    <li><span class="lp-app-ico">{{ Ui::icon('lock') }}</span><div><b>Private to your phone</b><span>Saved copies stay on your device and are deleted when you sign out.</span></div></li>
                </ul>
                <div class="lp-app-cta">
                    <button type="button" class="btn btn-lg" data-lp-install hidden>{{ Ui::icon('download') }} Install the app</button>
                    <details class="lp-app-how">
                        <summary>How to install</summary>
                        <div class="lp-app-steps">
                            <div><b>Android (Chrome)</b><span>Open LearnBoard, tap <strong>⋮</strong>, then <strong>Install app</strong> or <strong>Add to Home screen</strong>.</span></div>
                            <div><b>iPhone or iPad (Safari)</b><span>Open LearnBoard, tap <strong>Share</strong>, then <strong>Add to Home Screen</strong>.</span></div>
                            <div><b>Computer</b><span>Click the install icon at the right of the address bar in Chrome or Edge.</span></div>
                        </div>
                    </details>
                </div>
            </div>

            {{-- Illustration with example data --}}
            <div class="lp-app-stage lp-reveal" aria-hidden="true">
                <div class="lp-phone">
                    <div class="lp-phone-screen">
                        <div class="lp-ph-status"><span>9:41</span><span class="lp-ph-sig">{{ Ui::icon('wifi-off') }}</span></div>
                        <div class="lp-ph-banner"><i></i><span><b>You're offline.</b> Saved pages still open.</span></div>
                        <div class="lp-ph-course">
                            <span class="lp-ph-chip">ITCC 100</span>
                            <b>Introduction to Computing</b>
                            <span class="lp-ph-saved">✓ Saved offline</span>
                        </div>
                        <div class="lp-ph-list">
                            <div><span class="lp-ph-file pdf">PDF</span><span>Unit 9 · Emerging technologies</span><em>✓</em></div>
                            <div><span class="lp-ph-file ppt">PPT</span><span>Unit 10 · Project slides</span><em>✓</em></div>
                            <div><span class="lp-ph-file doc">DOC</span><span>Reading guide</span><em>✓</em></div>
                        </div>
                        <div class="lp-ph-queue"><span class="lp-ph-spin"></span><div><b>1 waiting to send</b><span>Reflection paper · kept 9:32 AM</span></div></div>
                    </div>
                </div>
                <div class="lp-float lp-app-float"><span class="lp-app-ok">✓</span><div><b>Sent</b><span>Back online · Reflection paper</span></div></div>
                <span class="lp-app-ex">Example screen</span>
            </div>
        </div>
    </section>

    {{-- Privacy --}}
    <section class="lp-section" id="privacy">
        <div class="lp-wrap">
            <div class="lp-privacy lp-reveal">
                <div class="lp-privacy-ico" aria-hidden="true">{{ Ui::icon('shield') }}</div>
                <div>
                    <span class="lp-kicker light">Data Privacy Act of 2012 (RA 10173)</span>
                    <h2>Your information stays protected</h2>
                    <ul>
                        <li>We ask for your consent and explain how your data is used before you start.</li>
                        <li>Only your instructors, your linked parent and authorised staff can see your grades.</li>
                        <li>Uploaded files are private. Attendance stores the check-in time only, not your location.</li>
                        <li>You can download your data or ask for corrections at any time from the Privacy center.</li>
                    </ul>
                    <a class="btn btn-on-dark" href="{{ route('privacy.notice') }}">Read the privacy notice</a>
                </div>
            </div>
        </div>
    </section>

    {{-- Final call to action --}}
    <section class="lp-final">
        <div class="lp-wrap lp-reveal">
            <h2>Ready for class?</h2>
            <p>Sign in with your university account to see your courses.</p>
            <div class="lp-cta center">
                <a class="btn btn-gold btn-lg" href="{{ route('login') }}">Sign in</a>
                @if ($canRegister)<a class="btn btn-on-dark btn-lg" href="{{ route('register') }}">Create an account</a>@endif
            </div>
        </div>
    </section>
</main>

<footer class="lp-foot">
    <div class="lp-wrap lp-foot-in">
        <div>{{ Ui::lockup('color', 34, 'Plan. Track. Learn.', 1) }}</div>
        <p class="small muted">{{ Ui::copyright() }} · {{ Ui::schoolName() }} · Protected under the Data Privacy Act of 2012 · <a href="{{ route('privacy.notice') }}">Privacy notice</a></p>
    </div>
</footer>
<script src="{{ asset('js/app.js') }}?v=20" defer></script>
<script>
// Show "Install the app" where the browser offers it (Android, Chrome and Edge)
(function () { var b = document.querySelector('[data-lp-install]'), evt = null; if (!b) return;
  addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); evt = e; b.hidden = false; });
  b.addEventListener('click', function () { if (!evt) return; evt.prompt(); evt.userChoice.finally(function () { evt = null; b.hidden = true; }); });
  addEventListener('appinstalled', function () { b.hidden = true; });
})();
</script>
</body>
</html>
