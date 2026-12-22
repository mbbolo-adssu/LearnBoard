@use('App\Support\Ui')
<!DOCTYPE html>
<html lang="en" class="no-js">
<script>document.documentElement.className = 'js';(function(){var t=null;try{t=localStorage.getItem('lb-theme')||(document.cookie.match(/(?:^|; )lb-theme=(light|dark)/)||[])[1]}catch(e){}if(t!=='light'&&t!=='dark')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.theme=t;})();</script>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}LearnBoard</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;700&display=swap">
    <meta name="theme-color" content="#063D14">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/icons/apple-touch-icon.png') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="LearnBoard">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="color-scheme" content="light dark">
    <meta name="lb-user" content="{{ auth()->id() }}">
    <meta name="lb-sw" content="{{ asset('sw.js') }}">
    <meta name="lb-ping" content="{{ route('offline.ping') }}">
    <meta name="lb-downloads" content="{{ route('offline.index') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=43">
</head>
<body>
<a href="#main" class="skip">Skip to content</a>
@php($me = auth()->user())
@php($unread = $me->unreadNotifications()->count())
<div class="app">
    <div class="nav-backdrop" aria-hidden="true"></div>
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <a href="{{ route('dashboard') }}" class="brand">{{ Ui::lockup('reversed', 30, 'Plan. Track. Learn.', 1) }}</a>
        <nav class="nav">
            <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>{{ Ui::icon('home') }} Home</a>
            <a href="{{ route('courses.index') }}" @class(['active' => request()->routeIs('courses.*', 'lessons.*', 'assignments.*', 'quizzes.*', 'gradebook.*', 'attendance.*', 'discussions.*', 'enrollments.*', 'ai.*')])>{{ Ui::icon('book') }} Courses</a>
            <a href="{{ route('boards.index') }}" @class(['active' => request()->routeIs('boards.*', 'automations.*')])>{{ Ui::icon('board') }} Boards</a>
            <a href="{{ route('calendar') }}" @class(['active' => request()->routeIs('calendar')])>{{ Ui::icon('calendar') }} Calendar</a>
            <a href="{{ route('announcements.index') }}" @class(['active' => request()->routeIs('announcements.*')])>{{ Ui::icon('megaphone') }} Announcements @if ($annUnread = \App\Models\Announcement::unreadCount(auth()->user()))<span class="nav-count" aria-label="{{ $annUnread }} unread">{{ $annUnread > 99 ? '99+' : $annUnread }}</span>@endif</a>
            @if ($me->isStudent())
                <a href="{{ route('reports.student', $me) }}" @class(['active' => request()->routeIs('reports.*')])>{{ Ui::icon('chart') }} My progress</a>
            @else
                <a href="{{ route('reports.index') }}" @class(['active' => request()->routeIs('reports.*')])>{{ Ui::icon('chart') }} Reports</a>
            @endif
            @if ($me->isAdmin())
                <div class="nav-label">Administration</div>
                <a href="{{ route('admin.users.index') }}" @class(['active' => request()->routeIs('admin.users.*')])>{{ Ui::icon('users') }} Users</a>
                <a href="{{ route('admin.academic') }}" @class(['active' => request()->routeIs('admin.academic')])>{{ Ui::icon('school') }} Academic setup</a>
                <a href="{{ route('admin.audit') }}" @class(['active' => request()->routeIs('admin.audit')])>{{ Ui::icon('shield') }} Audit log</a>
                <a href="{{ route('admin.ai.usage') }}" @class(['active' => request()->routeIs('admin.ai.*')])>{{ Ui::icon('sparkle') }} AI usage</a>
                <a href="{{ route('admin.privacy') }}" @class(['active' => request()->routeIs('admin.privacy*')])>{{ Ui::icon('lock') }} Data privacy</a>
                <a href="{{ route('admin.trash') }}" @class(['active' => request()->routeIs('admin.trash')])>{{ Ui::icon('trash') }} Trash</a>
                @if ($me->isSuperAdmin())
                    <a href="{{ route('admin.settings') }}" @class(['active' => request()->routeIs('admin.settings')])>{{ Ui::icon('settings') }} Settings</a>
                @endif
            @endif
        </nav>
        <div class="site-foot" style="margin-top:auto"><a href="{{ route('privacy.notice') }}">Privacy notice</a><div class="copy">{{ Ui::copyright() }}</div></div>
    </aside>

    <div class="main">
        <header class="topbar">
            <button class="btn btn-ghost btn-sm menu-btn" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="sidebar"><span class="nav" style="display:contents">{{ Ui::icon('menu') }}</span></button>
            <form class="search search-wrap" action="{{ route('search') }}" method="get" role="search">
                <label for="q" class="sr-only">Search</label>
                <input id="q" type="search" name="q" value="{{ request('q') }}" placeholder="Search courses, lessons, boards…" aria-keyshortcuts="/"><span class="kbd" aria-hidden="true">/</span>
            </form>
            <button type="button" class="cmdk-btn" data-cmdk-open aria-keyshortcuts="Meta+K Control+K">{{ Ui::icon('arrow') }}<span>Jump to…</span><span class="kbd" data-kbd-mod>Ctrl K</span></button>
            <div class="spacer"></div>
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="Switch to dark mode" title="Dark mode"><span class="i-moon">{{ Ui::icon('moon') }}</span><span class="i-sun">{{ Ui::icon('sun') }}</span></button>
            <details class="dd">
                <summary class="bell" aria-label="Notifications{{ $unread ? ', '.$unread.' unread' : '' }}">{{ Ui::icon('bell') }}@if ($unread)<span class="dot">{{ $unread > 9 ? '9+' : $unread }}</span>@endif</summary>
                <div class="dd-panel">
                    <div class="row between" style="padding:.3rem .5rem .5rem"><strong>Notifications</strong>
                        @if ($unread)<form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn-link small">Mark all read</button></form>@endif
                    </div>
                    @forelse ($me->notifications()->limit(6)->get() as $n)
                        <a class="n {{ $n->read_at ? '' : 'unread' }}" href="{{ route('notifications.open', $n->id) }}">
                            <div style="font-weight:600">{{ $n->data['title'] ?? '' }}</div>
                            <div class="small muted">{{ \Illuminate\Support\Str::limit($n->data['body'] ?? '', 80) }} · {{ $n->created_at->diffForHumans() }}</div>
                        </a>
                    @empty
                        <p class="muted small" style="padding:.5rem">You're all caught up.</p>
                    @endforelse
                    <a class="n center small" href="{{ route('notifications.index') }}">See all</a>
                </div>
            </details>
            <details class="dd">
                <summary class="row" style="gap:.5rem" aria-label="Account menu">{{ Ui::avatar($me) }}<span class="user-name"><span class="un-name">{{ $me->name }}</span><span class="un-role">{{ $me->roleLabel() }}</span></span></summary>
                <div class="dd-panel user-menu" style="width:220px">
                    <div class="small muted" style="padding:.3rem .6rem">{{ $me->roleLabel() }}</div>
                    <a href="{{ route('profile.edit') }}">Profile and security</a>
                    <a href="{{ route('privacy.center') }}">Privacy center</a>
                    <a href="{{ route('offline.index') }}">Offline and downloads</a>
                    <button type="button" data-install-app hidden>Install the app</button>
                    <form method="post" action="{{ route('logout') }}">@csrf<button>Sign out</button></form>
                </div>
            </details>
        </header>

        <main id="main" class="content" tabindex="-1">
            @if (session('status'))
                <div class="flash flash-ok" role="status" @unless (session('undo')) data-autohide @endunless><span>{{ session('status') }}</span>
                    <span class="row" style="gap:.4rem">@if (session('undo'))<form method="post" action="{{ session('undo') }}">@csrf<button class="btn btn-sm btn-secondary">Undo</button></form>@endif
                    <button type="button" class="flash-close" aria-label="Dismiss">×</button></span>
                </div>
            @endif
            @if ($errors->any())
                <div class="flash flash-err" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            {{ $slot }}
        </main>
    </div>
</div>
<dialog class="cmdk" aria-label="Jump to a page">
    <div class="cmdk-box" role="combobox" aria-expanded="true" aria-haspopup="listbox" aria-owns="cmdk-list">
        <div class="cmdk-input">{{ Ui::icon('search') }}<input type="text" id="cmdk-q" placeholder="Jump to a page, course or tab…" autocomplete="off" aria-autocomplete="list" aria-controls="cmdk-list"><span class="kbd">Esc</span></div>
        <ul id="cmdk-list" class="cmdk-list" role="listbox" aria-label="Results"></ul>
        <div class="cmdk-foot small"><span><span class="kbd">↑</span> <span class="kbd">↓</span> to move</span><span><span class="kbd">Enter</span> to open</span><span class="muted">Try “ITCC grades”</span></div>
    </div>
</dialog>
<script type="application/json" id="cmdk-data" data-search="{{ route('search') }}">@json(\App\Support\CommandPalette::for($me))</script>
<script src="{{ asset('js/app.js') }}?v=20" defer></script>
<script src="{{ asset('js/offline-db.js') }}?v=1" defer></script>
<script src="{{ asset('js/offline.js') }}?v=2" defer></script>
</body>
</html>
