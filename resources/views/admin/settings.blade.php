<x-layouts.app title="Settings">
    <div class="page-head"><h1>System settings</h1></div>
    <form method="post" action="{{ route('admin.settings.update') }}" class="grid grid-2">@csrf @method('put')
        <div>
            <div class="card"><h2>General</h2>
                <div class="field"><label for="school_name">School name</label><input id="school_name" type="text" name="school_name" value="{{ $values['school_name'] }}" required></div>
                <div class="form-row">
                    <div class="field"><label for="school_address">Address (grade sheet header)</label><input id="school_address" type="text" name="school_address" value="{{ $values['school_address'] }}" maxlength="200"></div>
                    <div class="field"><label for="school_website">Website</label><input id="school_website" type="text" name="school_website" value="{{ $values['school_website'] }}" maxlength="150"></div>
                    <div class="field"><label for="school_email">Office email</label><input id="school_email" type="email" name="school_email" value="{{ $values['school_email'] }}" maxlength="150"></div>
                </div>
                <div class="field"><label class="check"><input type="checkbox" name="allow_registration" value="1" @checked($values['allow_registration'] === '1')> Let students create their own accounts</label></div>
                <p class="small muted">Mail, timezone, storage and database settings are in the server's <code>.env</code> file.</p></div>
            <div class="card" id="two-step"><h2>Two-step verification</h2>
                <p class="small muted">People in the roles you tick must enter a code from an authenticator app each time they sign in, and set it up before they can continue. Anyone else can still turn it on for themselves in their profile.</p>
                <fieldset class="field"><legend>Require it for</legend>
                    @foreach (\App\Models\User::ROLES as $role => $label)
                        @php($c = $tfaCounts[$role] ?? null)
                        <label class="check"><input type="checkbox" name="tfa_roles[]" value="{{ $role }}" @checked(in_array($role, $values['tfa_roles'], true))>
                            {{ $label }} <span class="small muted">· {{ (int) ($c->on_count ?? 0) }} of {{ (int) ($c->total ?? 0) }} have it on</span></label>
                    @endforeach
                </fieldset>
                <p class="small muted">Turning it off for a role does not remove anyone's existing setup; people can then switch it off in their profile. To clear it for one person who lost their phone, open them in <a href="{{ route('admin.users.index') }}">Users</a>. Every change is recorded in the audit log.</p></div>
            <div class="card"><h2>Grading scale</h2>
                <div class="field"><label for="scale">One letter per line, with the minimum percent</label><textarea id="scale" name="scale" rows="10">{{ $values['scale'] }}</textarea>
                    <div class="hint">The first label is the highest grade. The default is the college's grading system (Sec. 84): 1.00 for 98–100 down to 3.00 for 75–76, 4.00 conditional (73–74) and 5.00 failure (below 73).</div>
                    <button type="button" class="btn btn-sm btn-ghost" data-fill="#scale" data-value="{{ \App\Support\Grades::PH_SCALE }}" style="margin-top:.4rem">Use the college scale (1.00–5.00)</button></div>
                <div class="field"><label for="passing_percent">Passing mark (percent)</label><input id="passing_percent" type="number" name="passing_percent" min="0" max="100" step="0.01" value="{{ $values['passing_percent'] }}" required style="max-width:8rem">
                    <div class="hint">The lowest percent that passes. It is 75 (grade 3.00) in the college's system; students below it show as Conditional or Failed on the grade sheet and are marked as at risk.</div></div>
                <div class="field"><label for="base_percent">Base grade (percent)</label><input id="base_percent" type="number" name="base_percent" min="0" max="90" step="1" value="{{ $values['base_percent'] }}" required style="max-width:8rem">
                    <div class="hint">The college follows the 50% base grade (Sec. 85): earning half of the points is a passing 75, and full marks is still 100. Use 0 to grade by the plain share of points.</div></div></div>
            <div class="card"><h2>Data privacy (RA 10173)</h2>
                <p class="small muted">These details appear in the public <a href="{{ route('privacy.notice') }}">privacy notice</a>. Every school that processes personal data must name a Data Protection Officer and register with the National Privacy Commission.</p>
                <div class="form-row">
                    <div class="field"><label for="dpo_name">Data Protection Officer</label><input type="text" id="dpo_name" name="dpo_name" value="{{ $values['dpo_name'] }}" required maxlength="150"></div>
                    <div class="field"><label for="dpo_email">DPO email</label><input id="dpo_email" type="email" name="dpo_email" value="{{ $values['dpo_email'] }}" maxlength="190"></div>
                </div>
                <div class="form-row">
                    <div class="field"><label for="dpo_phone">DPO phone</label><input type="text" id="dpo_phone" name="dpo_phone" value="{{ $values['dpo_phone'] }}" maxlength="50"></div>
                    <div class="field"><label for="pic_address">School address</label><input type="text" id="pic_address" name="pic_address" value="{{ $values['pic_address'] }}" maxlength="300"></div>
                </div>
                <div class="field"><label for="notice_extra">Extra text for the privacy notice (optional)</label><textarea id="notice_extra" name="notice_extra" rows="3" maxlength="5000">{{ $values['notice_extra'] }}</textarea></div>
                <div class="field"><label class="check"><input type="checkbox" name="notice_publish" value="1"> Publish as a new notice version (now {{ $values['notice_version'] }})</label>
                    <div class="hint">Everyone must read and acknowledge the notice again at their next sign-in. Use this when you change how personal data is used.</div></div>
                <h3>Retention</h3>
                <div class="form-row">
                    <div class="field"><label for="ret_ai">Redact AI prompts after (days)</label><input id="ret_ai" type="number" min="1" max="3650" name="ret_ai" value="{{ $values['ret_ai'] }}" required></div>
                    <div class="field"><label for="ret_notifications">Delete notifications after (days)</label><input id="ret_notifications" type="number" min="7" max="3650" name="ret_notifications" value="{{ $values['ret_notifications'] }}" required></div>
                </div>
                <div class="form-row">
                    <div class="field"><label for="ret_audit">Delete audit logs after (years)</label><input id="ret_audit" type="number" min="1" max="50" name="ret_audit" value="{{ $values['ret_audit'] }}" required></div>
                    <div class="field"><label for="ret_inactive">Erase inactive accounts after (years)</label><input id="ret_inactive" type="number" min="0" max="50" name="ret_inactive" value="{{ $values['ret_inactive'] }}" required><div class="hint">0 = never. Academic records stay, without the name.</div></div>
                </div>
                <div class="field"><label for="response_days">Reply to privacy requests within (working days)</label><input id="response_days" type="number" min="1" max="90" name="response_days" value="{{ $values['response_days'] }}" required>
                    <div class="hint">Sets the due date shown to the DPO and the person. Check the current NPC rules for the period that applies.</div></div>
            </div>
        </div>
        <div>
            <div class="card"><h2>✦ AI</h2>
                <div class="field"><label class="check"><input type="checkbox" name="ai_enabled" value="1" @checked($values['ai_enabled'] === '1')> Turn on AI features</label>
                    <div class="hint">Course tutor, quiz drafting and announcement drafting. Instructors can still switch AI off per course.</div></div>
                <div class="field"><label for="ai_api_key">Claude API key {{ $values['ai_has_key'] ? '(saved)' : '' }}</label><input id="ai_api_key" type="password" name="ai_api_key" autocomplete="off" placeholder="{{ $values['ai_has_key'] ? '•••••••• leave blank to keep' : 'sk-ant-…' }}">
                    <div class="hint">Stored encrypted. Get one at console.anthropic.com.</div>
                    @if ($values['ai_has_key'])<label class="check small" style="margin-top:.3rem"><input type="checkbox" name="ai_clear_key" value="1"> Remove the saved key</label>@endif</div>
                <div class="field"><label for="ai_model">Model</label><select id="ai_model" name="ai_model">@foreach ($models as $k => $v)<option value="{{ $k }}" @selected($values['ai_model'] === $k)>{{ $v }}</option>@endforeach</select></div>
                <fieldset class="field" style="border:0;padding:0"><legend style="font-weight:600;font-size:.9rem;margin-bottom:.3rem">Who can use AI</legend>
                    @foreach (\App\Models\User::ROLES as $k => $v)<label class="check"><input type="checkbox" name="ai_roles[]" value="{{ $k }}" @checked(in_array($k, $values['ai_roles'], true))> {{ $v }}</label>@endforeach</fieldset>
                <div class="form-row">
                    <div class="field"><label for="ai_daily">Requests per user per day</label><input id="ai_daily" type="number" name="ai_daily" value="{{ $values['ai_daily'] }}" min="0"><div class="hint">0 = no limit</div></div>
                    <div class="field"><label for="ai_budget">Monthly budget (USD)</label><input id="ai_budget" type="number" step="0.01" name="ai_budget" value="{{ $values['ai_budget'] }}" min="0"><div class="hint">0 = no limit</div></div>
                </div>
                <p class="small muted">Before anything is sent, emails and phone numbers are masked. Anthropic does not train models on API data. AI never posts grades: instructors review everything AI drafts.</p>
            </div>
            <button class="btn">Save settings</button>
        </div>
    </form>
</x-layouts.app>
