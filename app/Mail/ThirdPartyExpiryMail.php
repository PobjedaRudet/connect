<?php

namespace App\Mail;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Mjesečni podsjetnik: obuke trećih lica i najave koje ističu (faza 4).
 */
class ThirdPartyExpiryMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array>  $persons
     * @param  array<int, array>  $announcements
     */
    public function __construct(
        public array $persons,
        public array $announcements,
        public CarbonInterface $periodFrom,
        public CarbonInterface $periodTo,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Treća lica: obuke i najave koje ističu do '.$this->periodTo->format('d.m.Y.'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.treca_lica_istek',
            with: [
                'persons' => $this->persons,
                'announcements' => $this->announcements,
                'from' => $this->periodFrom,
                'until' => $this->periodTo,
                'linkLica' => route('treca-lica.lica.index'),
                'linkNajave' => route('treca-lica.najave.index'),
            ],
        );
    }
}
