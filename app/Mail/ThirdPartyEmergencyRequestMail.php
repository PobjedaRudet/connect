<?php

namespace App\Mail;

use App\Models\ThirdPartyEmergencyRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/**
 * Mail službi ZNR i PPZ: zahtjev za hitni ulaz s linkovima Odobri / Odbij.
 * Linkovi su privremeno potpisani; za odluku se korisnik mora prijaviti i
 * imati funkciju Šef PPZ ili PPZ (provjera u ruti).
 */
class ThirdPartyEmergencyRequestMail extends Mailable
{
    use SerializesModels;

    public string $approveUrl;

    public string $rejectUrl;

    public string $listUrl;

    public function __construct(public ThirdPartyEmergencyRequest $emergencyRequest)
    {
        $expires = now()->addHours(ThirdPartyEmergencyRequest::LINK_VALID_HOURS);

        $this->approveUrl = URL::temporarySignedRoute('treca-lica.hitni.email', $expires, [
            'emergencyRequest' => $emergencyRequest->id,
            'decision' => 'odobri',
        ]);

        $this->rejectUrl = URL::temporarySignedRoute('treca-lica.hitni.email', $expires, [
            'emergencyRequest' => $emergencyRequest->id,
            'decision' => 'odbij',
        ]);

        $this->listUrl = route('treca-lica.hitni.index');
    }

    public function build(): self
    {
        $r = $this->emergencyRequest;

        return $this
            ->subject('Hitni ulaz: '.$r->full_name.' ('.$r->company_name.') — potrebno odobrenje')
            ->view('emails.treca_lica_hitni_zahtjev')
            ->with([
                'req' => $r,
                'approveUrl' => $this->approveUrl,
                'rejectUrl' => $this->rejectUrl,
                'listUrl' => $this->listUrl,
                'validHours' => ThirdPartyEmergencyRequest::LINK_VALID_HOURS,
            ]);
    }
}
