<?php

namespace App\Jobs;

use App\Mail\ThirdPartyEmergencyRequestMail;
use App\Models\ThirdPartyEmergencyRequest;
use App\Models\User;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Šalje mail o hitnom ulazu svim korisnicima s funkcijom Šef PPZ / PPZ.
 *
 * Kao i postojeći mailovi za izlaznice: pokreće se nakon HTTP odgovora
 * (dispatch()->afterResponse()), namjerno NIJE ShouldQueue, pa ne treba
 * queue worker.
 */
class SendThirdPartyEmergencyRequestEmailJob
{
    use Dispatchable, SerializesModels;

    public function __construct(public int $requestId)
    {
    }

    public function handle(): void
    {
        try {
            $request = ThirdPartyEmergencyRequest::query()->find($this->requestId);
            if (!$request) {
                return;
            }

            $emails = self::recipientEmails();
            if ($emails === []) {
                Log::warning('Hitni ulaz: nema korisnika s funkcijom Šef PPZ / PPZ i emailom', ['request_id' => $request->id]);

                return;
            }

            Mail::to($emails)->send(new ThirdPartyEmergencyRequestMail($request));

            Log::info('Hitni ulaz: mail poslan', ['request_id' => $request->id, 'to' => $emails]);
        } catch (\Throwable $e) {
            Log::error('Hitni ulaz: slanje maila nije uspjelo', [
                'request_id' => $this->requestId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** @return array<int, string> */
    public static function recipientEmails(): array
    {
        return User::query()
            ->whereIn('funkcija', ThirdPartyEmergencyRequest::APPROVER_FUNKCIJE)
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->pluck('email')
            ->map(fn ($e) => trim((string) $e))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();
    }
}
