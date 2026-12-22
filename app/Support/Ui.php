<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\HtmlString;

/** Small HTML helpers for Blade views. Everything user-supplied is escaped. */
class Ui
{
    public const STATUS = [
        'done' => ['Done', '#22A06B'],
        'progress' => ['In progress', '#F5A623'],
        'review' => ['In review', '#7C5CFF'],
        'late' => ['Late', '#E5484D'],
        'stuck' => ['Stuck', '#E5484D'],
        'not_started' => ['Not started', '#9AA3B2'],
    ];

    /** Status pill: tinted background, dark text, solid colour dot (passes WCAG AA contrast). */
    public static function pill(?string $label, ?string $color = null): HtmlString
    {
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $color) ? $color : '#9AA3B2';

        return new HtmlString('<span class="pill" style="--dot:'.$color.';--tint:'.$color.'26">'.e($label ?? '–').'</span>');
    }

    public static function status(string $key): HtmlString
    {
        [$label, $color] = self::STATUS[$key] ?? self::STATUS['not_started'];

        return self::pill($label, $color);
    }

    public static function avatar(?User $user, string $size = ''): HtmlString
    {
        if (! $user) {
            return new HtmlString('');
        }
        $inner = $user->avatar_path ? '<img src="'.e(route('profile.avatar', $user)).'" alt="">' : e($user->initials());

        return new HtmlString('<span class="avatar '.$size.'" title="'.e($user->name).'" aria-hidden="true">'.$inner.'</span>');
    }

    /** Due date with a plain-language countdown: overdue in red, within 2 days in amber. */
    public static function due(?\Illuminate\Support\Carbon $at, bool $done = false): HtmlString
    {
        if (! $at) {
            return new HtmlString('<span class="muted">No due date</span>');
        }
        $abs = e($at->format('D, M j · g:i A'));
        if ($done) {
            return new HtmlString('<span class="due">'.$abs.'</span>');
        }
        $rel = $at->isPast() ? 'Overdue by '.$at->diffForHumans(null, \Carbon\CarbonInterface::DIFF_ABSOLUTE, false, 1) : 'Due '.$at->diffForHumans(null, false, false, 1);
        $cls = $at->isPast() ? 'due-late' : ($at->lt(now()->addDays(2)) ? 'due-soon' : '');

        return new HtmlString('<span class="due '.$cls.'" title="'.$abs.'"><span class="due-rel">'.e($rel).'</span> <span class="due-abs">'.$abs.'</span></span>');
    }

    public static function ai(): HtmlString
    {
        return new HtmlString('<span class="badge badge-ai" title="Created with AI. Check it before relying on it.">✦ AI</span>');
    }

    /** Open book mark colours: [left page, right page, lines on left page, check on right page]. */
    public const MARK = [
        'color' => ['#0B5D1E', '#C8961A', '#FFFFFF', '#063D14'],
        'reversed' => ['#A6D9A9', '#E8C977', '#063D14', '#063D14'],
        'mono' => ['#14211A', '#14211A', '#FFFFFF', '#FFFFFF'],
        'icon' => ['#FFFFFF', '#E8C977', '#0B5D1E', '#0B5D1E'],
    ];

    /** The open book mark (40×32 grid): left page with lines, right page with a check. */
    public static function markShapes(string $variant = 'color'): string
    {
        [$l, $r, $lines, $check] = self::MARK[$variant] ?? self::MARK['color'];

        return '<path d="M2 4L18 7V30L2 27Z" fill="'.$l.'"/><path d="M22 7L38 4V27L22 30Z" fill="'.$r.'"/>'
            .'<path d="M6 11.6L14 13.1M6 16.6L14 18.1M6 21.6L11 22.5" stroke="'.$lines.'" stroke-width="2.4" stroke-linecap="round" fill="none"/>'
            .'<path d="M26 16.6L29 19.6L34.4 13.2" stroke="'.$check.'" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" fill="none"/>';
    }

    /** The mark alone; $size is its height in pixels. Variant "icon" gives the green rounded-square app icon. */
    public static function logo(int $size = 30, string $variant = 'color'): HtmlString
    {
        if ($variant === 'icon') {
            return new HtmlString('<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="11" fill="#0B5D1E"/><g transform="translate(6 9.6) scale(.9)">'.self::markShapes('icon').'</g></svg>');
        }

        return new HtmlString('<svg width="'.round($size * 40 / 32).'" height="'.$size.'" viewBox="0 0 40 32" aria-hidden="true">'.self::markShapes($variant).'</svg>');
    }

    /** Mark + "LearnBoard" wordmark, with the school name underneath when $tagline is given. */
    public static function lockup(string $variant = 'color', int $size = 40, ?string $tagline = null, ?int $taglineLines = null): HtmlString
    {
        $text = '<span class="wordmark" style="--wm:'.round($size * .85).'px"><span>Learn</span><b>Board</b></span>';
        if ($tagline) {
            $text .= self::tagline($tagline, $taglineLines ?? ($size >= 44 ? 1 : 2));
        }

        return new HtmlString('<span class="lockup lockup-'.e($variant).'">'.self::logo($size, $variant).'<span class="lockup-text">'.$text.'</span></span>');
    }

    /**
     * The school name under the wordmark, drawn as SVG text so every line is exactly as wide as "LearnBoard":
     * the SVG fills the wordmark's width and textLength sets the letter spacing to fit.
     */
    public static function tagline(string $name, int $lines = 1): HtmlString
    {
        $name = mb_strtoupper(trim($name));
        $words = preg_split('/\s+/', $name);
        if ($lines > 1 && count($words) > 1) {
            // Split where the two lines come out closest in length
            $best = null;
            for ($i = 1; $i < count($words); $i++) {
                $a = implode(' ', array_slice($words, 0, $i));
                $b = implode(' ', array_slice($words, $i));
                $diff = abs(mb_strlen($a) - mb_strlen($b));
                if ($best === null || $diff < $best[0]) {
                    $best = [$diff, [$a, $b]];
                }
            }
            $rows = $best[1];
        } else {
            $rows = [$name];
        }
        $longest = max(array_map('mb_strlen', $rows));
        // Font size in viewBox units (width 1000): roomy enough that the fit only ever adds spacing
        $fs = round(1000 / ($longest * .7 * (count($rows) === 1 ? 1.15 : 1.4)), 1);
        $lh = $fs * 1.32;
        $h = round($lh * (count($rows) - 1) + $fs * .74, 1);
        $svg = '';
        foreach ($rows as $i => $row) {
            $svg .= '<text x="0" y="'.round($fs * .74 + $lh * $i, 1).'" textLength="1000" lengthAdjust="spacing">'.e($row).'</text>';
        }

        return new HtmlString('<svg class="tagline" viewBox="0 0 1000 '.$h.'" preserveAspectRatio="xMinYMin meet" role="img" aria-label="'.e($name).'" style="font-size:'.$fs.'px">'.$svg.'</svg>');
    }

    /** The school's own logo, if one has been placed in public/img (adssu-logo.svg, .png or .webp). */
    public static function schoolLogo(): ?HtmlString
    {
        foreach (['svg', 'png', 'webp', 'jpg'] as $ext) {
            if (is_file(public_path("img/adssu-logo.$ext"))) {
                $name = \App\Models\Setting::get('school.name', 'Agusan del Sur State University');

                return new HtmlString('<img class="school-logo" src="'.asset("img/adssu-logo.$ext").'" alt="'.e($name).' logo">');
            }
        }

        return null;
    }

    /** Footer line: "© 2026 LearnBoard", becoming "© 2026–2027 LearnBoard" and so on in later years. */
    public static function copyright(): string
    {
        $year = (int) now()->year;

        return '© '.($year > 2026 ? '2026–'.$year : '2026').' LearnBoard';
    }

    public static function schoolName(): string
    {
        return \App\Models\Setting::get('school.name', 'Agusan del Sur State University');
    }

    public static function icon(string $name): HtmlString
    {
        $paths = [
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'home' => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
            'board' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M15 4v16"/>',
            'book' => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 19V5"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
            'pin' => '<path d="M9 4h6l-1 6 3 3H7l3-3-1-6z"/><path d="M12 13v7"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'paperclip' => '<path d="M21 11.5l-8.6 8.6a5 5 0 0 1-7.1-7.1l8.6-8.6a3.4 3.4 0 0 1 4.8 4.8l-8.6 8.6a1.7 1.7 0 0 1-2.4-2.4l7.9-7.9"/>',
            'alert' => '<path d="M12 3l10 18H2L12 3z"/><path d="M12 10v5M12 18h.01"/>',
            'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M16 8a5 5 0 0 1 0 8"/>',
            'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.5 3-6 7-6s7 2.5 7 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M22 20c0-3-2-5-5-5.8"/>',
            'school' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.5 3 3 6 3s6-1.5 6-3v-5"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
            'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
            'download' => '<path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/>',
            'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
            'sparkle' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
            'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
            'bell' => '<path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 0 0 4 0"/>',
            'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
            'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
            'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
            'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
            'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
            'chevron' => '<path d="M6 9l6 6 6-6"/>',
            'dots' => '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>',
            'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3M21 14v.01M14 21h3M21 17v4h-1M17 17h.01"/>',
            'camera' => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/>',
            'expand' => '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
            'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
            'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
            'pencil' => '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/>',
            'question' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7v.5M12 17h.01"/>',
            'video' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/>',
            'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
            'wifi-off' => '<path d="M2 8.5a15 15 0 0 1 4.2-2.7M9.5 4.9A15 15 0 0 1 22 8.5M5 12a10 10 0 0 1 3.6-2.2M14 9.6a10 10 0 0 1 5 2.4M8.5 15.5a5 5 0 0 1 7 0"/><path d="M12 19h.01M3 3l18 18"/>',
            'phone' => '<rect x="6.5" y="2.5" width="11" height="19" rx="2.5"/><path d="M11 18.5h2"/>',
            'refresh' => '<path d="M20 11a8 8 0 0 0-14.3-4.6L4 8M4 4v4h4M4 13a8 8 0 0 0 14.3 4.6L20 16M20 20v-4h-4"/>',
            'flag' => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
        ];

        return new HtmlString('<svg viewBox="0 0 24 24" aria-hidden="true">'.($paths[$name] ?? '').'</svg>');
    }

    /** Plain text with line breaks and links made clickable, safely escaped. */
    public static function text(?string $text): HtmlString
    {
        $html = nl2br(e((string) $text));
        $html = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $html);

        return new HtmlString($html);
    }

    public static function score(?float $score): string
    {
        return $score === null ? '–' : rtrim(rtrim(number_format($score, 2), '0'), '.');
    }
}
