<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Attendance summary (current month to date, today included) for one
 * company. $data comes from App\Services\Attendance\DailySummaryEmail::build().
 *
 * Sent from the platform address (MAIL_FROM_ADDRESS) as
 * "<Company> via <MAIL_FROM_NAME>", with Reply-To set to the company's email
 * so replies reach the company, not the no-reply mailbox.
 */
class DailyAttendanceSummaryMail extends Mailable
{
    public function __construct(public array $data) {}

    public function envelope(): Envelope
    {
        $company = (string) $this->data['company']['name'];
        $replyTo = $this->data['company']['email'] ?? null;

        return new Envelope(
            from: new Address((string) config('mail.from.address'), $company.' via '.config('mail.from.name')),
            replyTo: $replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? [new Address($replyTo, $company)] : [],
            subject: 'Attendance Summary – '.$this->data['period']['month'].' ('.$this->data['period']['label'].') – '.$company,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'client.emails.daily-attendance-summary');
    }
}
