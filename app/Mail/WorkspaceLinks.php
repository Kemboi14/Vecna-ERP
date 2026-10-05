<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkspaceLinks extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<array{name: string, url: string}> $workspaces */
    public function __construct(public string $email, public array $workspaces)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Vecna workspace links');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.workspace-links', with: ['email' => $this->email, 'workspaces' => $this->workspaces]);
    }
}
