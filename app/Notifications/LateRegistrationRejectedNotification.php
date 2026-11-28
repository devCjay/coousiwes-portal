<?php

namespace App\Notifications;

use App\Support\EmailTemplate;
use App\Support\MailConfiguration;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LateRegistrationRejectedNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $applicantName) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        MailConfiguration::apply();
        $replacements = ['name' => $this->applicantName];
        $fallback = 'Your late registration payment receipt could not be verified at this time. Please contact the SIWES office for clarification.';

        return (new MailMessage)
            ->subject(EmailTemplate::subject('late_registration_rejected', 'COOU SIWES Late Registration Update', $replacements))
            ->greeting("Hello {$this->applicantName},")
            ->lines(EmailTemplate::lines('late_registration_rejected', $fallback, $replacements));
    }
}
