<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One notification type for every in-app and email alert. */
class Notice extends Notification
{
    use Queueable;

    public function __construct(
        public string $title,
        public string $body = '',
        public ?string $url = null,
        public string $kind = 'general', // due, grade, message, announcement, board, automation
    ) {}

    public function via(object $notifiable): array
    {
        $channels = [];
        if ($notifiable->wantsNotification('app_'.$this->kind) && $notifiable->wantsNotification('app')) {
            $channels[] = 'database';
        }
        if ($notifiable->wantsNotification('email_'.$this->kind) && $notifiable->wantsNotification('email')) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title)->greeting('Hi '.$notifiable->name.',')->line($this->body ?: $this->title);
        if ($this->url) {
            $mail->action('Open in LearnBoard', $this->url);
        }

        return $mail;
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'kind' => $this->kind];
    }
}
