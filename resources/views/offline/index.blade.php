@use('App\Support\Ui')
<x-layouts.app title="Offline and downloads">
    <div class="off-head">
        <div>
            <h1>Offline and downloads</h1>
            <p class="muted">Keep courses on this device and keep working when the connection is weak or gone. Work you submit offline is sent when you're back online.</p>
        </div>
        <span class="off-status" data-net-status><span class="lb-net-dot" aria-hidden="true"></span><span data-net-label>Checking…</span></span>
    </div>

    <noscript><div class="flash flash-err">Offline mode needs JavaScript turned on.</div></noscript>
    <div class="flash flash-err" data-off-unsupported hidden>This browser can't keep pages for offline use. Use a recent Chrome, Edge, Firefox or Safari.</div>

    <div class="grid grid-main">
        <div>
            <section class="card" id="queue" aria-labelledby="queue-h">
                <div class="card-head">
                    <div><h2 id="queue-h">Waiting to send</h2><p class="small muted" style="margin:0">Submissions and "mark complete" you did while offline.</p></div>
                    <button type="button" class="btn btn-sm btn-secondary" data-queue-send hidden>{{ Ui::icon('refresh') }} Send now</button>
                </div>
                <ul class="off-queue" data-queue-list></ul>
                <div class="off-empty" data-queue-empty>{{ Ui::icon('check') }}<div><strong>Nothing waiting.</strong><span class="small muted">When you submit work without a connection, it's kept here and sent automatically.</span></div></div>
            </section>

            <section class="card" aria-labelledby="courses-h">
                <div class="card-head">
                    <div><h2 id="courses-h">Your courses</h2><p class="small muted" style="margin:0">Saving keeps a course's lessons, assignments and files on this device. Saved pages refresh whenever you open them online.</p></div>
                </div>
                @if ($courses->isEmpty())
                    <p class="muted">You have no active courses yet.</p>
                @else
                    <ul class="off-courses">
                        @foreach ($courses as $c)
                            <li class="off-course">
                                <span class="off-code">{{ $c->code }}</span>
                                <div class="grow">
                                    <a href="{{ route('courses.show', $c) }}" class="off-title">{{ $c->title }}</a>
                                    <div class="small muted" data-offline-meta="{{ $c->id }}">Not saved on this device</div>
                                </div>
                                <span class="badge badge-green" data-offline-chip="{{ $c->id }}" hidden>{{ Ui::icon('check') }} Saved</span>
                                <div class="off-actions">
                                    <button type="button" class="btn btn-sm lb-save-btn" data-save-offline="{{ route('offline.course', $c) }}" data-course-id="{{ $c->id }}" data-saved-label="Update" hidden>{{ Ui::icon('download') }}<span class="lb-save-label">Save for offline</span></button>
                                    <button type="button" class="btn btn-sm btn-ghost" data-remove-offline="{{ $c->id }}" data-offline-chip="{{ $c->id }}" hidden aria-label="Remove {{ $c->code }} from this device">{{ Ui::icon('trash') }}</button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div>
            <section class="card off-install" aria-labelledby="install-h">
                <div class="off-install-ico">{{ Ui::icon('phone') }}</div>
                <h2 id="install-h">Install LearnBoard</h2>
                <p class="small muted">Open it from your home screen like an app, full screen, even with no signal.</p>
                <div data-install-done hidden><p class="lb-ok">{{ Ui::icon('check') }} You're using the installed app.</p></div>
                <button type="button" class="btn" data-install-app hidden>{{ Ui::icon('download') }} Install the app</button>
                <div data-install-ios hidden>
                    <p class="small"><strong>On iPhone or iPad (Safari):</strong></p>
                    <ol class="small off-steps"><li>Tap the <strong>Share</strong> button.</li><li>Choose <strong>Add to Home Screen</strong>.</li><li>Tap <strong>Add</strong>.</li></ol>
                </div>
                <div data-install-other hidden>
                    <p class="small"><strong>On Android (Chrome):</strong> open the <strong>⋮</strong> menu and tap <strong>Install app</strong> or <strong>Add to Home screen</strong>.</p>
                    <p class="small muted" style="margin:0">On a computer, use the install icon in the address bar.</p>
                </div>
            </section>

            <section class="card" aria-labelledby="storage-h">
                <h2 id="storage-h">Storage on this device</h2>
                <div class="off-meter" aria-hidden="true"><span data-storage-bar></span></div>
                <p class="small" data-storage-text>Checking…</p>
                <p class="small muted" data-persist-text></p>
                <div class="row" style="gap:.5rem;flex-wrap:wrap">
                    <button type="button" class="btn btn-sm btn-secondary" data-persist hidden>Keep my downloads</button>
                    <button type="button" class="btn btn-sm btn-danger" data-wipe>Remove everything from this device</button>
                </div>
            </section>

            <section class="card" aria-labelledby="works-h">
                <h2 id="works-h">What works offline</h2>
                <ul class="off-works">
                    <li class="yes">{{ Ui::icon('check') }} Read saved lessons and open their files</li>
                    <li class="yes">{{ Ui::icon('check') }} Write and submit assignments (sent later)</li>
                    <li class="yes">{{ Ui::icon('check') }} Mark lessons complete (sent later)</li>
                    <li class="yes">{{ Ui::icon('check') }} Your drafts are kept as you type</li>
                    <li class="no">{{ Ui::icon('close') }} Quizzes and exams need a connection</li>
                    <li class="no">{{ Ui::icon('close') }} Videos and online classes need a connection</li>
                </ul>
            </section>

            <p class="small muted off-privacy">{{ Ui::icon('lock') }} <span>Saved copies stay only on this device and are deleted when you sign out. On a shared or borrowed device, don't save courses. <a href="{{ route('privacy.notice') }}#offline">Privacy notice</a></span></p>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var app = window.LBApp, $ = function (s) { return document.querySelector(s); };
        if (!app || !('caches' in window) || !('indexedDB' in window)) { $('[data-off-unsupported]').hidden = false; return; }

        function net() {
            var on = navigator.onLine, el = $('[data-net-status]');
            el.classList.toggle('is-off', !on);
            $('[data-net-label]').textContent = on ? 'Online' : 'Offline';
        }
        addEventListener('online', net); addEventListener('offline', net); net();

        // Waiting to send
        function paintQueue(items) {
            var list = $('[data-queue-list]');
            list.innerHTML = items.map(function (i) {
                var back = i.url.replace(/\/(submit|complete)$/, '');
                return '<li class="off-q' + (i.error ? ' is-error' : '') + '"><span class="off-q-ico">' + (i.error ? '!' : '<span class="lb-spin"></span>') + '</span>' +
                    '<div class="grow"><a href="' + app.esc(back) + '">' + app.esc(i.label) + '</a><div class="small muted">' +
                    (i.error ? 'Not accepted: ' + app.esc(i.error) : 'Kept ' + app.esc(app.when(i.savedAt)) + (i.rows.some(function (r) { return r.f; }) ? ' · with a file' : '')) +
                    '</div></div><button type="button" class="btn btn-sm btn-ghost" data-queue-del="' + i.id + '" aria-label="Delete ' + app.esc(i.label) + '">Delete</button></li>';
            }).join('');
            $('[data-queue-empty]').hidden = items.length > 0;
            $('[data-queue-send]').hidden = !items.some(function (i) { return !i.error; });
        }
        document.addEventListener('lb:queue-changed', function (e) { paintQueue(e.detail || []); });
        app.refreshPending();
        $('[data-queue-send]').addEventListener('click', function () { navigator.onLine ? app.sync() : alert('You are offline. It will be sent automatically when you are back online.'); });
        $('[data-queue-list]').addEventListener('click', function (e) {
            var b = e.target.closest('[data-queue-del]');
            if (b && confirm('Delete this from the device? It has not been sent.')) app.removeQueued(+b.dataset.queueDel);
        });

        // Saved courses
        function paintCourses() {
            var idx = app.index();
            document.querySelectorAll('[data-offline-meta]').forEach(function (el) {
                var c = idx.courses[el.dataset.offlineMeta];
                el.textContent = c ? c.pages + ' pages · ' + c.files + ' files · ' + app.bytes(c.bytes) + ' · saved ' + app.when(c.savedAt) : 'Not saved on this device';
            });
            storage();
        }
        document.addEventListener('lb:saved-changed', paintCourses); paintCourses();

        // Storage
        function storage() {
            if (!navigator.storage || !navigator.storage.estimate) { $('[data-storage-text]').textContent = 'This browser does not report storage use.'; return; }
            navigator.storage.estimate().then(function (e) {
                var pct = e.quota ? Math.min(100, e.usage / e.quota * 100) : 0;
                $('[data-storage-bar]').style.width = Math.max(pct, e.usage ? 1 : 0) + '%';
                $('[data-storage-text]').innerHTML = '<strong>' + app.bytes(e.usage) + '</strong> used' + (e.quota ? ' of about ' + app.bytes(e.quota) + ' available' : '');
            });
            if (navigator.storage.persisted) navigator.storage.persisted().then(function (p) {
                $('[data-persist]').hidden = p;
                $('[data-persist-text]').textContent = p ? 'Protected: the browser won\'t remove your downloads to free up space.' : 'If the phone runs low on space, the browser may remove downloads. Tap below to keep them.';
            });
        }
        $('[data-persist]').addEventListener('click', function () {
            navigator.storage.persist().then(function (ok) { if (!ok) alert('The browser did not allow it. Installing the app usually helps.'); storage(); });
        });
        $('[data-wipe]').addEventListener('click', function () {
            if (!confirm('Remove all saved courses, pages and unsent work from this device?')) return;
            app.wipe().then(function () { location.reload(); });
        });

        // Install
        var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        function install() {
            var can = app.canInstall();
            $('[data-install-done]').hidden = !app.standalone;
            $('[data-install-ios]').hidden = app.standalone || can || !ios;
            $('[data-install-other]').hidden = app.standalone || can || ios;
        }
        install(); addEventListener('beforeinstallprompt', function () { setTimeout(install); }); document.addEventListener('lb:installed', function () { app.standalone = true; install(); });
    });
    </script>
</x-layouts.app>
