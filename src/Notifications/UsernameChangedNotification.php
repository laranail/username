<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the account holder their username changed. It names both handles because the recipient is
 * the one account entitled to see them, and "if this was not you" is the point of the alert.
 */
final class UsernameChangedNotification extends Notification
{
    use Queueable;

    /** @param list<string> $channels */
    public function __construct(
        public readonly ?string $from,
        public readonly string $to,
        public readonly string $origin,
        public readonly string $changedAt,
        private readonly array $channels = ['mail', 'database'],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('laranail/username::alerts.changed_subject'))
            ->line(__('laranail/username::alerts.changed_line', ['from' => $this->from ?? '-', 'to' => $this->to]))
            ->line(__('laranail/username::alerts.changed_warning'));
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return [
            'from'       => $this->from,
            'to'         => $this->to,
            'origin'     => $this->origin,
            'changed_at' => $this->changedAt,
        ];
    }
}
