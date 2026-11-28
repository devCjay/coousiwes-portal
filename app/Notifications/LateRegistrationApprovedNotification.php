<?php

namespace App\Notifications;

use App\Support\EmailTemplate;
use App\Support\MailConfiguration;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LateRegistrationApprovedNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $regNo) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        MailConfiguration::apply();
        $replacements = ['name' => $notifiable->name, 'email' => $notifiable->email, 'reg_no' => $this->regNo, 'login_url' => route('login.student')];
        $fallback = "Your late registration payment has been verified. Your workshop fee has been marked as paid and an activation ticket has been assigned to your account.\n\nReg No: {reg_no}\nLogin email: {email}\nDefault password: {reg_no}\n\nPlease log in and complete your student registration.";

        return (new MailMessage)
            ->subject(EmailTemplate::subject('late_registration_approved', 'COOU SIWES Late Registration Approved', $replacements))
            ->greeting("Hello {$notifiable->name},")
            ->lines(EmailTemplate::lines('late_registration_approved', $fallback, $replacements))
            ->action('Login to Student Portal', route('login.student'));
    }
}
