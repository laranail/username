<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

/** Tells the holder their username must be changed. It never carries the moderation reason. */
final class UsernameChangeRequiredNotification extends Notification
{
    use Queueable;

    /** @param list<string> $channels */
    public function __construct(private readonly array $channels = ['mail', 'database']) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('laranail/username::alerts.required_subject'))
            ->line(__('laranail/username::alerts.required_line'));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'username_change_required'];
    }
}
