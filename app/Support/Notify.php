<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\Notice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class Notify
{
    /** @param  User|iterable<User>  $users */
    public static function send(User|iterable $users, string $title, string $body = '', ?string $url = null, string $kind = 'general', bool $skipSelf = true): void
    {
        $users = Collection::wrap($users instanceof User ? [$users] : $users)
            ->filter(fn ($u) => $u instanceof User && $u->status === 'active')
            ->when($skipSelf && auth()->check(), fn ($c) => $c->reject(fn ($u) => $u->id === auth()->id()))
            ->unique('id');
        if ($users->isNotEmpty()) {
            Notification::send($users, new Notice($title, $body, $url, $kind));
        }
    }

    /** Notify users @mentioned in a text, e.g. "@Ana Cruz" or "@ana@school.edu". */
    public static function mentions(string $text, iterable $candidates, string $title, ?string $url): void
    {
        $mentioned = collect($candidates)->filter(function (User $u) use ($text) {
            return str_contains(mb_strtolower($text), '@'.mb_strtolower($u->name)) || str_contains(mb_strtolower($text), '@'.mb_strtolower($u->email));
        });
        self::send($mentioned, $title, mb_substr(strip_tags($text), 0, 200), $url, 'message');
    }
}
