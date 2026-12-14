<?php

namespace App\Console\Commands;

use App\Jobs\SendThirdPartyEmergencyRequestEmailJob;
use App\Mail\ThirdPartyExpiryMail;
use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Faza 4: mjesečni podsjetnik službi ZNR i PPZ (Šef PPZ / PPZ).
 *
 *  - lica kojima obuka o mjerama zaštite ističe u narednih DAYS dana
 *    (gleda se najkasniji valid_until zaključene edukacije; ko je već obnovio, nije na spisku)
 *  - najave (Obrazac 8.4.01.5) kojima period važenja ističe u narednih DAYS dana
 *
 * Mail se šalje sinhrono (kao podsjetnik za ljekarske preglede), queue worker ne treba.
 */
class SendThirdPartyExpiryMail extends Command
{
    public const DAYS = 30;

    protected $signature = 'app:send-third-party-expiry-mail {--dry-run : Samo ispiši spisak, bez slanja maila}';

    protected $description = 'Treća lica: mail Šef PPZ/PPZ o obukama i najavama koje ističu u narednih 30 dana';

    public function handle(): int
    {
        $today = Carbon::today();
        $until = $today->copy()->addDays(self::DAYS);

        $persons = $this->expiringTrainings($today, $until);
        $announcements = $this->expiringAnnouncements($today, $until);

        $this->info(sprintf('Obuke koje ističu: %d, najave koje ističu: %d (%s – %s).',
            $persons->count(), $announcements->count(), $today->format('d.m.Y.'), $until->format('d.m.Y.')));

        if ($persons->isEmpty() && $announcements->isEmpty()) {
            $this->info('Nema ništa za prijaviti, mail nije poslan.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            foreach ($persons as $p) {
                $this->line(' - obuka: '.$p['full_name'].' ('.$p['company'].') do '.$p['valid_until']->format('d.m.Y.'));
            }
            foreach ($announcements as $a) {
                $this->line(' - najava: '.($a['form_number'] ?: '#'.$a['id']).' '.$a['company'].' do '.$a['valid_to']->format('d.m.Y.'));
            }

            return self::SUCCESS;
        }

        $emails = SendThirdPartyEmergencyRequestEmailJob::recipientEmails();
        if ($emails === []) {
            $this->warn('Nema korisnika s funkcijom Šef PPZ / PPZ i ispravnim emailom.');
            Log::warning('Treća lica: mjesečni podsjetnik nije poslan, nema primalaca.');

            return self::SUCCESS;
        }

        Mail::to($emails)->send(new ThirdPartyExpiryMail($persons->all(), $announcements->all(), $today, $until));

        Log::info('Treća lica: mjesečni podsjetnik poslan', [
            'to' => $emails,
            'persons' => $persons->count(),
            'announcements' => $announcements->count(),
        ]);
        $this->info('Mail poslan: '.implode(', ', $emails));

        return self::SUCCESS;
    }

    /**
     * Aktivna lica čiji najkasniji valid_until (zaključena edukacija) pada u [today, until].
     */
    private function expiringTrainings(Carbon $today, Carbon $until): Collection
    {
        $latest = DB::table('third_party_training_person as tp')
            ->join('third_party_trainings as t', 't.id', '=', 'tp.training_id')
            ->whereNotNull('t.protocol_number')
            ->where('t.protocol_number', '<>', '')
            ->whereNotNull('tp.valid_until')
            ->groupBy('tp.third_party_id')
            ->havingRaw('max(tp.valid_until) between ? and ?', [$today->toDateString(), $until->toDateString()])
            ->selectRaw('tp.third_party_id, max(tp.valid_until) as valid_until')
            ->pluck('valid_until', 'third_party_id');

        if ($latest->isEmpty()) {
            return collect();
        }

        $activeAnnouncementIds = DB::table('announcement_person as ap')
            ->join('third_party_announcements as a', 'a.id', '=', 'ap.announcement_id')
            ->whereNull('a.deleted_at')
            ->whereIn('ap.third_party_id', $latest->keys()->all())
            ->whereDate('a.valid_to', '>=', $today->toDateString())
            ->groupBy('ap.third_party_id')
            ->selectRaw('ap.third_party_id, max(a.valid_to) as valid_to')
            ->pluck('valid_to', 'third_party_id');

        return ThirdParty::query()
            ->whereIn('id', $latest->keys()->all())
            ->where('active', true)
            ->with('company:id,name')
            ->get()
            ->map(fn (ThirdParty $p) => [
                'id' => (int) $p->id,
                'full_name' => $p->full_name,
                'id_card_number' => $p->id_card_number,
                'company' => $p->company?->name,
                'valid_until' => Carbon::parse($latest[$p->id])->startOfDay(),
                'announcement_valid_to' => isset($activeAnnouncementIds[$p->id]) ? Carbon::parse($activeAnnouncementIds[$p->id]) : null,
            ])
            ->sortBy([['valid_until', 'asc'], ['full_name', 'asc']])
            ->values();
    }

    private function expiringAnnouncements(Carbon $today, Carbon $until): Collection
    {
        return ThirdPartyAnnouncement::query()
            ->whereDate('valid_to', '>=', $today->toDateString())
            ->whereDate('valid_to', '<=', $until->toDateString())
            ->with('company:id,name')
            ->withCount(['persons', 'vehicles'])
            ->orderBy('valid_to')
            ->orderBy('id')
            ->get()
            ->map(fn (ThirdPartyAnnouncement $a) => [
                'id' => (int) $a->id,
                'form_number' => $a->form_number,
                'company' => $a->company?->name,
                'service' => $a->service,
                'valid_from' => $a->valid_from,
                'valid_to' => $a->valid_to,
                'persons_count' => (int) $a->persons_count,
                'vehicles_count' => (int) $a->vehicles_count,
            ])
            ->values();
    }
}
