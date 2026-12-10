<?php

namespace App\Mail;

use App\Models\Bezeroa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

// Ongietorri-emaila, Odoo-k bezeroa baieztatu ondoren.
// ShouldQueue: send() egitean ez da berehala bidaltzen, ilaran uzten da (worker-ak bidaliko du).
class OngietorriMezua extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    // public propietateak automatikoki txantiloira pasatzen dira: $bezeroa.
    public function __construct(public Bezeroa $bezeroa)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Ongi etorri Bergarako Antzokira!',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.ongietorria',
        );
    }
}
