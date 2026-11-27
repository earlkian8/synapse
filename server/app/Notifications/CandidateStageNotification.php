<?php

namespace App\Notifications;

use App\Support\Recruitment\CandidateEmails;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a candidate where their application stands (ADR 0109): received, moved
 * on, hired, or turned down. Worded and gated by {@see CandidateEmails}, which
 * hands over finished text, so this class only lays it out.
 *
 * Mail only, sent on demand to the address on the application: a candidate is
 * not a user, has no inbox in the app and no notification preferences — the
 * off switches are HR's, on the stage, the posting and the move. Sent at once
 * (`notifyNow`), like every mail in this app, so no queue worker is needed.
 *
 * It comes from the company, not from SYNAPSE: the sender's display name is the
 * organisation's and replies go to its contact address when it has one.
 */
class CandidateStageNotification extends Notification
{
    public function __construct(
        public string $subject,
        public string $greeting,
        public string $body,
        public string $company,
        public ?string $replyTo = null,
        public ?string $actionUrl = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->from((string) config('mail.from.address'), $this->company)
            ->subject($this->subject)
            ->greeting($this->greeting);

        if (filled($this->replyTo)) {
            $message->replyTo($this->replyTo, $this->company);
        }

        // HR may write several paragraphs; each blank-line block is its own.
        foreach (preg_split('/\R{2,}/', $this->body) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $message->line(trim($paragraph));
            }
        }

        if ($this->actionUrl !== null) {
            $message->action('View the role', $this->actionUrl);
        }

        return $message->salutation("Kind regards,  \nThe {$this->company} hiring team");
    }
}
