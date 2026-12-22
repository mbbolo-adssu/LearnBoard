{{-- Privacy notice body (RA 10173 Sec. 16(a), 18; IRR Sec. 34(a)). Text is editable in Settings. --}}
@php $school = \App\Models\Setting::get('school.name', 'the school'); $extra = \App\Support\Privacy::setting('notice_extra', ''); @endphp
<div class="prose">
<p><strong>{{ $school }}</strong> (the personal information controller) uses LearnBoard to run its courses. We respect your privacy and protect your personal data under the <strong>Data Privacy Act of 2012 (Republic Act No. 10173)</strong>, its Implementing Rules and Regulations, and the issuances of the National Privacy Commission (NPC). This notice explains what we collect, why, who sees it, how long we keep it and what your rights are. Notice version <strong>{{ $version }}</strong>.</p>

<h2>What we collect and why</h2>
<div class="table-wrap"><table class="table"><thead><tr><th>Activity</th><th>Personal data</th><th>Purpose</th><th>Legal basis</th><th>Kept for</th></tr></thead><tbody>
@foreach ($activities as $a)
    <tr><td><strong>{{ $a['name'] }}</strong>@if ($a['sensitive'])<div class="small muted">Includes education records (sensitive personal information)</div>@endif</td><td class="small">{{ $a['data'] }}</td><td class="small">{{ $a['purpose'] }}</td><td class="small">{{ $a['basis'] }}</td><td class="small">{{ $a['retention'] }}</td></tr>
@endforeach
</tbody></table></div>
<p class="small muted">We collect only what we need for these purposes (proportionality). We do not sell personal data and we do not use it for advertising.</p>

<h2>Who receives your data</h2>
<ul>
    <li><strong>Inside the school:</strong> your instructors, the registrar and administrators see what they need for their role. A linked parent or guardian sees grades, attendance and progress.</li>
    <li><strong>AI provider (only if you or your guardian consent):</strong> questions you type into AI features go to Anthropic, PBC, outside the Philippines, after emails and phone numbers are removed. They are not used to train AI models. You can withdraw consent at any time in the Privacy center.</li>
    <li><strong>Service providers:</strong> email delivery and web font delivery act on our instructions under data sharing or outsourcing agreements.</li>
    <li><strong>Google (only if you choose Continue with Google):</strong> Google confirms who you are and sends us your name, email address and Google account ID. We do not receive your Google password, contacts or files, and we do not keep Google access tokens.</li>
    <li><strong>Government:</strong> only when required by law, such as CHED, DepEd or a court order.</li>
</ul>

<h2>How we protect it</h2>
<p>Encrypted connections, encrypted sessions, two-factor sign-in for staff, role-based access, private file storage, masking of personal data sent to AI, and an audit log of sensitive actions (Sec. 20). If a personal data breach puts you at real risk, we notify you and the NPC within 72 hours of finding out (NPC Circular 16-03).</p>

<h2>Your rights as a data subject</h2>
<ul>
    <li><strong>To be informed</strong> that your data is being processed, through this notice (Sec. 16(a), (b)).</li>
    <li><strong>To object</strong> to processing that is based on consent or legitimate interest (Sec. 16(b)).</li>
    <li><strong>To access</strong> your data and learn how it is used (Sec. 16(c)). Download a copy any time from the Privacy center.</li>
    <li><strong>To correct</strong> inaccurate or incomplete data (Sec. 16(d)).</li>
    <li><strong>To erasure or blocking</strong> of data that is no longer needed, unlawfully obtained or used without consent (Sec. 16(e)). Academic records the school must keep by law are kept, but can be separated from your name where the law allows.</li>
    <li><strong>To damages</strong> for inaccurate, false or unlawfully obtained data (Sec. 16(f)).</li>
    <li><strong>To data portability:</strong> get your data in a common machine-readable format (Sec. 18).</li>
    <li><strong>To file a complaint</strong> with the National Privacy Commission (Sec. 16(b), IRR Sec. 34(a)) at <a href="https://privacy.gov.ph" rel="noopener">privacy.gov.ph</a>.</li>
</ul>
<p>Students under 18 exercise these rights through a parent or guardian, who also gives consent on their behalf.</p>

<h2>Cookies</h2>
<p>LearnBoard uses only cookies that are needed to sign you in and keep your session secure, plus one that remembers light or dark mode. There are no advertising or tracking cookies.</p>

<h2 id="offline">Offline copies on your device</h2>
<p>To work with a weak or no connection, LearnBoard keeps the pages you open, and the courses you choose to <strong>Save for offline</strong>, in your browser on your own device. Work you submit while offline is also kept there until it can be sent. These copies are not shared with anyone. They are deleted when you sign out, when another person signs in on the same device, or when you choose <strong>Remove everything from this device</strong>. Sign-in, account, privacy and administration pages are never kept. On a shared or borrowed device, do not save courses, and always sign out.</p>

<h2>Contact our Data Protection Officer</h2>
<p><strong>{{ $dpo['name'] }}</strong>
    @if ($dpo['email'])<br>Email: <a href="mailto:{{ $dpo['email'] }}">{{ $dpo['email'] }}</a>@endif
    @if ($dpo['phone'])<br>Phone: {{ $dpo['phone'] }}@endif
    @if ($dpo['address'])<br>{{ $dpo['address'] }}@endif
</p>
@if ($extra)<div class="card" style="background:var(--cloud)">{!! nl2br(e($extra)) !!}</div>@endif
</div>
