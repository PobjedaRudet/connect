<?php

namespace App\Services;

use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use App\Models\ThirdPartyVisit;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Status trećeg lica na kapiji.
 *
 *  - not_announced     nema najave čiji period uključuje dan, ili je lice neaktivno
 *  - training_required nema zaključene obuke (s brojem protokola) ili je valid_until prošao
 *  - expiring          obuka važi još EXPIRING_DAYS dana ili manje
 *  - valid             sve u redu
 *
 * Uz status se vraća i da li lice trenutno ima otvorenu posjetu (u krugu je).
 */
class ThirdPartyStatusService
{
    public const NOT_ANNOUNCED = 'not_announced';

    public const TRAINING_REQUIRED = 'training_required';

    public const EXPIRING = 'expiring';

    public const VALID = 'valid';

    public const EXPIRING_DAYS = 30;

    /** Statusi s kojima je dozvoljen upis ulaza. */
    public const ENTRY_ALLOWED = [self::VALID, self::EXPIRING];

    /**
     * @return array{
     *     status: string,
     *     valid_until: ?Carbon,
     *     days_left: ?int,
     *     announcement: ?ThirdPartyAnnouncement,
     *     open_visit: ?ThirdPartyVisit,
     *     has_open_visit: bool,
     *     can_enter: bool
     * }
     */
    public function evaluate(ThirdParty $person, ?CarbonInterface $date = null): array
    {
        return $this->evaluateMany(collect([$person]), $date)[$person->id];
    }

    /**
     * Isto kao evaluate(), ali za više lica s fiksnim brojem upita (bez N+1):
     * aktivne najave (s vozilima), važenje obuke i otvorene posjete se učitavaju
     * jednim upitom za sva lica.
     *
     * @param  Collection<int, ThirdParty>  $persons
     * @return array<int, array> ključ je id lica
     */
    public function evaluateMany(Collection $persons, ?CarbonInterface $date = null): array
    {
        $persons = $persons->filter()->keyBy('id');
        if ($persons->isEmpty()) {
            return [];
        }

        $day = Carbon::parse(($date ?? Carbon::today())->toDateString())->startOfDay();
        $ids = $persons->keys()->all();

        $announcements = $this->activeAnnouncementsFor($ids, $day);
        $validUntil = $this->trainingValidUntilFor($ids);
        $openVisits = ThirdPartyVisit::query()
            ->whereIn('third_party_id', $ids)
            ->whereNull('exited_at')
            ->orderByDesc('entered_at')
            ->get()
            ->unique('third_party_id')
            ->keyBy('third_party_id');

        $result = [];
        foreach ($persons as $id => $person) {
            $announcement = $announcements[$id] ?? null;
            $until = $validUntil[$id] ?? null;
            $daysLeft = $until ? (int) $day->diffInDays($until, false) : null;
            $openVisit = $openVisits->get($id);

            $status = match (true) {
                !$person->active || $person->trashed() || $announcement === null => self::NOT_ANNOUNCED,
                $until === null || $daysLeft < 0 => self::TRAINING_REQUIRED,
                $daysLeft <= self::EXPIRING_DAYS => self::EXPIRING,
                default => self::VALID,
            };

            $result[$id] = [
                'status' => $status,
                'valid_until' => $until,
                'days_left' => $daysLeft,
                'announcement' => $announcement,
                'open_visit' => $openVisit,
                'has_open_visit' => $openVisit !== null,
                'can_enter' => in_array($status, self::ENTRY_ALLOWED, true) && $openVisit === null,
            ];
        }

        return $result;
    }

    public function status(ThirdParty $person, ?CarbonInterface $date = null): string
    {
        return $this->evaluate($person, $date)['status'];
    }

    public function hasOpenVisit(ThirdParty $person): bool
    {
        return ThirdPartyVisit::query()->where('third_party_id', $person->id)->whereNull('exited_at')->exists();
    }

    /**
     * Najava lica čiji period uključuje dan; kod više njih ona koja najduže važi.
     */
    public function activeAnnouncement(ThirdParty $person, ?CarbonInterface $date = null): ?ThirdPartyAnnouncement
    {
        return $person->announcements()
            ->active($date)
            ->orderByDesc('valid_to')
            ->orderByDesc('third_party_announcements.id')
            ->first();
    }

    /**
     * Najkasniji valid_until iz zaključenih edukacija (s brojem protokola).
     */
    public function trainingValidUntil(ThirdParty $person): ?Carbon
    {
        $value = DB::table('third_party_training_person as tp')
            ->join('third_party_trainings as t', 't.id', '=', 'tp.training_id')
            ->where('tp.third_party_id', $person->id)
            ->whereNotNull('t.protocol_number')
            ->where('t.protocol_number', '<>', '')
            ->whereNotNull('tp.valid_until')
            ->max('tp.valid_until');

        return $value ? Carbon::parse($value)->startOfDay() : null;
    }

    /**
     * Za svako lice najava čiji period uključuje dan (kod više njih ona koja najduže važi),
     * s učitanim vozilima.
     *
     * @param  array<int, int>  $personIds
     * @return array<int, ThirdPartyAnnouncement>
     */
    private function activeAnnouncementsFor(array $personIds, CarbonInterface $day): array
    {
        $rows = DB::table('announcement_person')
            ->whereIn('third_party_id', $personIds)
            ->get(['announcement_id', 'third_party_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $announcements = ThirdPartyAnnouncement::query()
            ->whereIn('id', $rows->pluck('announcement_id')->unique()->all())
            ->active($day)
            ->with('vehicles')
            ->orderByDesc('valid_to')
            ->orderByDesc('id')
            ->get()
            ->values();

        $rank = $announcements->pluck('id')->flip();
        $byId = $announcements->keyBy('id');
        $result = [];

        foreach ($rows->groupBy('third_party_id') as $personId => $links) {
            $best = $links->pluck('announcement_id')
                ->filter(fn ($id) => $rank->has($id))
                ->sortBy(fn ($id) => $rank[$id])
                ->first();

            if ($best !== null) {
                $result[(int) $personId] = $byId[$best];
            }
        }

        return $result;
    }

    /**
     * Najkasniji valid_until iz zaključenih edukacija, za više lica.
     *
     * @param  array<int, int>  $personIds
     * @return array<int, Carbon>
     */
    private function trainingValidUntilFor(array $personIds): array
    {
        return DB::table('third_party_training_person as tp')
            ->join('third_party_trainings as t', 't.id', '=', 'tp.training_id')
            ->whereIn('tp.third_party_id', $personIds)
            ->whereNotNull('t.protocol_number')
            ->where('t.protocol_number', '<>', '')
            ->whereNotNull('tp.valid_until')
            ->groupBy('tp.third_party_id')
            ->selectRaw('tp.third_party_id, max(tp.valid_until) as valid_until')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->third_party_id => Carbon::parse($r->valid_until)->startOfDay()])
            ->all();
    }
}
