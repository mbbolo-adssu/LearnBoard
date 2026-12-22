@if ($r['mark'] === 'DRP')<span class="small muted">Dropped</span>
@elseif ($canEdit)<select class="rc-mark" data-rc-mark data-u="{{ $r['student']->id }}" aria-label="Mark for {{ $r['student']->name }}"><option value="">–</option><option value="INC" @selected($r['mark'] === 'INC')>INC</option><option value="IP" @selected($r['mark'] === 'IP')>IP</option></select>
@else<span class="small">{{ $r['mark'] ?? '' }}</span>@endif
