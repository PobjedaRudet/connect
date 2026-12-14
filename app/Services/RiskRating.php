<?php

namespace App\Services;

use InvalidArgumentException;

class RiskRating
{
    /**
     * V (vjerovatnoća, red) × U (uticaj, kolona 1–5).
     *
     * @var array<int, array<int, string>>
     */
    private const MATRIX = [
        5 => [1 => 'SR', 2 => 'VR', 3 => 'VR', 4 => 'VVR', 5 => 'VVR'],
        4 => [1 => 'SR', 2 => 'SR', 3 => 'VR', 4 => 'VR', 5 => 'VVR'],
        3 => [1 => 'NR', 2 => 'SR', 3 => 'SR', 4 => 'VR', 5 => 'VR'],
        2 => [1 => 'NR', 2 => 'NR', 3 => 'SR', 4 => 'SR', 5 => 'VR'],
        1 => [1 => 'NR', 2 => 'NR', 3 => 'NR', 4 => 'SR', 5 => 'SR'],
    ];

    /**
     * @var array<string, string>
     */
    private const CONCLUSIONS = [
        'VVR' => 'Predstavlja neposrednu opasnost. Vjerovatnoća da će se neželjeni efekt dogoditi je veoma velika i mogla bi imati značajan uticaj. Zahtijeva neposrednu akciju.',
        'VR' => 'Zahtijeva pojačanu pažnju jer je vjerovatnoća da će se neželjeni efekt dogoditi.',
        'SR' => 'Postoji vjerovatnoća da će se neželjeni efekt dogoditi, ali ne predstavlja očekivanu opasnost.',
        'NR' => 'Vjerovatnoća da će se neželjeni efekt dogoditi je minimalna, a njegova eventualna pojava bi uzrokovala neznatan uticaj.',
    ];

    public function rate(int $probability, int $impact): string
    {
        $this->assertScale($probability, $impact);

        return self::MATRIX[$probability][$impact];
    }

    public function conclusion(string $rating): string
    {
        if (! isset(self::CONCLUSIONS[$rating])) {
            throw new InvalidArgumentException('Nepoznata ocjena rizika.');
        }

        return self::CONCLUSIONS[$rating];
    }

    /**
     * @return array<int, string>
     */
    public function probabilityLabels(): array
    {
        return [
            1 => 'Rijetko (<3%)',
            2 => 'Malo vjerovatno (3%–10%)',
            3 => 'Moguće (10%–50%)',
            4 => 'Vjerovatno (50%–90%)',
            5 => 'Gotovo sigurno (>90%)',
        ];
    }

    /**
     * @return array<int, string>
     */
    public function impactLabels(): array
    {
        return [
            1 => 'Neznatan',
            2 => 'Manji',
            3 => 'Srednji',
            4 => 'Ozbiljan',
            5 => 'Ekstremni',
        ];
    }

    /**
     * @return list<string>
     */
    public function standards(): array
    {
        return [
            'ISO 9001',
            'ISO 14001',
            'ISO 45001',
            'ISO 50001',
        ];
    }

    /**
     * Puna matrica za prikaz: V od 5 prema 1, U od 1 prema 5.
     *
     * @return array{
     *     probabilities: array<int, string>,
     *     impacts: array<int, string>,
     *     ratings: array<int, array<int, string>>
     * }
     */
    public function matrix(): array
    {
        return [
            'probabilities' => $this->probabilityLabels(),
            'impacts' => $this->impactLabels(),
            'ratings' => self::MATRIX,
        ];
    }

    private function assertScale(int $probability, int $impact): void
    {
        if ($probability < 1 || $probability > 5) {
            throw new InvalidArgumentException('Vjerovatnoća (V) mora biti od 1 do 5.');
        }

        if ($impact < 1 || $impact > 5) {
            throw new InvalidArgumentException('Uticaj (U) mora biti od 1 do 5.');
        }
    }
}
