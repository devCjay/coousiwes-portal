<?php

namespace App\Notifications;

use App\Models\Assessment;
use App\Support\MailConfiguration;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AssessmentAppealNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Assessment $assessment,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        MailConfiguration::apply();

        $assessment = $this->assessment->loadMissing(['student.user']);
        $student = $assessment->student;
        $studentName = $student?->user?->name ?? 'N/A';
        $matricNo = $student?->matric_no ?? 'N/A';
        $score = $assessment->total_score.' / '.$assessment->max_score;

        return (new MailMessage)
            ->subject('Grade review requested for '.$studentName)
            ->greeting('Hello '.$notifiable->name.',')
            ->lines([
                'An administrator has requested a review of a student assessment grade.',
                'Student: '.$studentName,
                'Reg No: '.$matricNo,
                'Current score: '.$score,
                'Please review and update the assessment in your Supervisor portal.',
            ])
            ->action('Review Assessment', route('supervisor.assessments.index'));
    }
}
