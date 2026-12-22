@use('App\Support\Ui')
{{-- ADSSU logo (when public/img/adssu-logo.* exists) beside the LearnBoard lockup with the university name --}}
<div class="school-brand {{ $class ?? '' }}">
    @if ($schoolLogo = Ui::schoolLogo())
        {{ $schoolLogo }}<span class="divider" aria-hidden="true"></span>
    @endif
    <a href="{{ url('/') }}" class="lockup-link" style="text-decoration:none">{{ Ui::lockup($variant ?? 'color', $size ?? 40) }}</a>
</div>
