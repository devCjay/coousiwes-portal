<?php

namespace App\Notifications;

use App\Support\EmailTemplate;
use App\Support\MailConfiguration;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupervisorCoordinatorPromotionNotification extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        MailConfiguration::apply();

        $replacements = [
            'name' => $notifiable->name,
            'email' => $notifiable->email,
            'login_url' => route('login.coordinator'),
        ];
        $body = EmailTemplate::lines(
            'supervisor_coordinator_promotion',
            "Your COOU SIWES account has been assigned the SIWES Coordinator role.\n\nYour existing supervisor email and password remain valid. Use the coordinator portal link below to access coordinator activities.",
            $replacements,
        );

        return (new MailMessage)
            ->subject(EmailTemplate::subject('supervisor_coordinator_promotion', 'COOU SIWES Coordinator Role Added', $replacements))
            ->greeting("Hello {$notifiable->name},")
            ->lines($body)
            ->action('Open Coordinator Portal', route('login.coordinator'));
    }
}
