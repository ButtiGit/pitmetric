<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UnrecognizedLoginNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public bool $mobile,
        public ?string $ipAddress,
        public string $occurredAt,
    ) {
        $this->onConnection('deferred');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('PitMetric security alert: new sign-in'))
            ->greeting(__('New sign-in detected'))
            ->line(__('Your account was accessed from a browser, device or network we did not recently recognize.'))
            ->line($this->mobile ? __('Sign-in method: mobile app') : __('Sign-in method: browser'))
            ->line(__('Time: :time', ['time' => $this->occurredAt]))
            ->line(__('Network address: :ip', ['ip' => $this->ipAddress ?? __('Unknown')]))
            ->line(__('If this was you, you do not need to do anything. A browser update or network change can also trigger this alert.'))
            ->line(__('If this was not you, review your connected devices, revoke unfamiliar sessions, and change your password immediately.'))
            ->action(__('Review account security'), route('security.edit'));
    }
}
