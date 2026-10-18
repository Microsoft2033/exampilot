<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailVerificationOtp extends Notification
{
    use Queueable;

    public function __construct(public readonly string $code)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your ExamPilot verification code')
            ->greeting('Verify your ExamPilot email')
            ->line('Enter this one-time code on the verification page:')
            ->line($this->code)
            ->line('This code expires in 10 minutes and can only be used once.')
            ->salutation('The ExamPilot team');
    }
}
