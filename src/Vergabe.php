<?php
// Die Regeln der fairen Vergabe als reine Rechnung: keine Datenbank, keine Uhr.

declare(strict_types=1);

final class Vergabe
{
    /**
     * Wie viele sichere Plätze es gibt: höchstens $sicher (die eingestellte
     * Zahl), nie mehr als Plätze oder anwesende Kinder. Bei $sicher oder
     * weniger Plätzen sind damit alle Plätze sichere Plätze.
     */
    public static function sichereAnzahl(int $plaetze, int $anwesend, int $sicher): int
    {
        return max(0, min($sicher, $plaetze, $anwesend));
    }

    /** Notplätze, die es an diesem Tag von Anfang an gibt, bei höchstens $sicher sicheren Plätzen. */
    public static function notplaetze(int $plaetze, int $sicher): int
    {
        return max(0, $plaetze - $sicher);
    }

    /**
     * Reihenfolge der Kinder für die sicheren Plätze.
     *
     * 1. niedrigster Zähler
     * 2. bei Gleichstand: wer am längsten keinen Platz hatte (noch nie = am längsten)
     * 3. bei vollem Gleichstand das Los
     *
     * Wie bei verteilen(): zuerst wird mit $zufall(min, max) gemischt, dann stabil
     * sortiert. So entscheidet das Los nur bei vollem Gleichstand.
     *
     * @param array<int,array<string,mixed>> $kinder je Kind: id, zaehler, letzter_platz
     * @param callable(int,int):int $zufall
     * @return array<int,array<string,mixed>>
     */
    public static function reihenfolge(array $kinder, callable $zufall): array
    {
        $kinder = self::mischen(array_values($kinder), $zufall);
        usort($kinder, [self::class, 'vergleichen']);
        return $kinder;
    }

    /**
     * Das Los: mischt mit $zufall(min, max) (Fisher-Yates).
     *
     * @param array<int,array<string,mixed>> $reihe
     * @param callable(int,int):int $zufall
     * @return array<int,array<string,mixed>>
     */
    private static function mischen(array $reihe, callable $zufall): array
    {
        for ($i = count($reihe) - 1; $i > 0; $i--) {
            $j = (int) $zufall(0, $i);
            if ($j < 0 || $j > $i) {
                throw new RuntimeException('Die Quelle für das Los liefert eine Zahl außerhalb des Bereichs.');
            }
            [$reihe[$i], $reihe[$j]] = [$reihe[$j], $reihe[$i]];
        }
        return $reihe;
    }

    /** Niedrigster Zähler zuerst, dann wer am längsten keinen Platz hatte (noch nie = am längsten). */
    private static function vergleichen(array $a, array $b): int
    {
        $za = (int) round(((float) $a['zaehler']) * 100);
        $zb = (int) round(((float) $b['zaehler']) * 100);
        if ($za !== $zb) {
            return $za <=> $zb;
        }
        $la = (string) ($a['letzter_platz'] ?? '');
        $lb = (string) ($b['letzter_platz'] ?? '');
        return $la === $lb ? 0 : (strcmp($la, $lb) < 0 ? -1 : 1);
    }

    /** So können die freien Plätze vergeben werden. */
    public const ARTEN = ['sofort', 'losen', 'reihe'];

    /** Die Art eines Tages; ein Tag ohne Angabe (älterer Stand) gilt als 'sofort'. */
    public static function art(?string $art): string
    {
        return in_array($art, self::ARTEN, true) ? (string) $art : 'sofort';
    }

    /**
     * Reihenfolge der Angemeldeten bei der Vergabe der freien Plätze.
     * Die ersten $plaetze bekommen einen Platz.
     *
     * - Gleich viele oder weniger Anmeldungen als Plätze: alle, in der Reihenfolge des Anmeldens ('alle').
     * - 'losen': das Los entscheidet ('los').
     * - 'reihe': der niedrigste Zähler, bei Gleichstand wer am längsten keinen Platz hatte
     *   (noch nie = am längsten), erst dann das Los ('reihe').
     *
     * Das Los mischt mit $zufall(min, max) (Fisher-Yates); in der App ist das random_int,
     * im Test eine Quelle mit festem Startwert. Für 'reihe' wird zuerst gemischt und dann
     * stabil sortiert: so entscheidet das Los nur bei vollem Gleichstand.
     *
     * @param array<int,array<string,mixed>> $angemeldet je Kind: id, zaehler, letzter_platz (in der Reihenfolge des Anmeldens)
     * @param callable(int,int):int $zufall
     * @return array{wie:string,reihe:array<int,array<string,mixed>>}
     */
    public static function verteilen(array $angemeldet, int $plaetze, string $art, callable $zufall): array
    {
        $reihe = array_values($angemeldet);
        if (count($reihe) <= max(0, $plaetze)) {
            return ['wie' => 'alle', 'reihe' => $reihe];
        }
        $reihe = self::mischen($reihe, $zufall);
        if (self::art($art) !== 'reihe') {
            return ['wie' => 'los', 'reihe' => $reihe];
        }
        // usort ist seit PHP 8.0 stabil: bei vollem Gleichstand bleibt die gemischte Reihenfolge.
        usort($reihe, [self::class, 'vergleichen']);
        return ['wie' => 'reihe', 'reihe' => $reihe];
    }

    /**
     * Startwert für neue Kinder: der Durchschnitt der Zähler des Bereichs,
     * auf zwei Stellen gerundet. Ohne Kinder 0.
     *
     * @param array<int,float|int|string> $zaehler
     */
    public static function durchschnitt(array $zaehler): float
    {
        if (count($zaehler) === 0) {
            return 0.0;
        }
        $summe = 0.0;
        foreach ($zaehler as $z) {
            $summe += (float) $z;
        }
        return round($summe / count($zaehler), 2);
    }
}
