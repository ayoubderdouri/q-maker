<?php

namespace App\\Mail;

use Illuminate\\Bus\\Queueable;
use Illuminate\\Mail\\Mailable;
use Illuminate\\Mail\\Mailables\\Content;
use Illuminate\\Mail\\Mailables\\Envelope;
use Illuminate\\Queue\\SerializesModels;

class SurveyParticipantInvitation extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $surveyTitle,
        public readonly string $participantName,
        public readonly string $shareUrl,
        public readonly string $accessCode,
        public readonly string $accessMode,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Invitation : '.$this->surveyTitle);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.survey-participant-invitation',
        );
    }
}
