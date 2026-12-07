<?php
// QR-Code als SVG, im eigenen Code gerechnet: kein fremder Dienst, nichts wird geladen.
// In PHP neu geschrieben; Aufbau und mehrere Formeln folgen der QR-Code-Bibliothek
// von Project Nayuki (MIT-Lizenz). Copyright-Vermerk, Lizenztext und Adresse stehen
// in der Datei NOTICE im Hauptordner.
//
// Nur was der Aushang braucht: Byte-Modus (UTF-8), Fehlerkorrektur M (etwa 15 %
// des Codes dürfen fehlen), Version 1 bis 40, die beste der acht Masken.
// Der Ablauf folgt der Norm ISO/IEC 18004: Bits sammeln, in Blöcke teilen,
// je Block Reed-Solomon-Prüfwörter, verschränken, ins Raster legen, maskieren.

declare(strict_types=1);

final class Qr
{
    /** Prüfwörter je Block bei Fehlerkorrektur M, für Version 1 bis 40. */
    private const PRUEF_M = [
        10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26,
        26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28,
    ];

    /** Anzahl der Blöcke bei Fehlerkorrektur M, für Version 1 bis 40. */
    private const BLOECKE_M = [
        1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
        17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49,
    ];

    /** Die zwei Bits der Fehlerkorrektur M im Format-Feld. */
    private const STUFE_M = 0;

    /** Breite des hellen Rands rundum, in Modulen (die Norm will 4). */
    public const RAND = 4;

    /** @var array<int,array<int,bool>> Raster [Zeile][Spalte], true = dunkel */
    private array $feld = [];
    /** @var array<int,array<int,bool>> true = festes Muster, keine Daten */
    private array $fest = [];
    private int $groesse;

    private function __construct(int $version)
    {
        $this->groesse = $version * 4 + 17;
        $zeile = array_fill(0, $this->groesse, false);
        $this->feld = array_fill(0, $this->groesse, $zeile);
        $this->fest = array_fill(0, $this->groesse, $zeile);
    }

    /**
     * Das Raster für $text: Zeilen von oben, je Zeile die Module von links,
     * true = dunkel. Ohne Rand.
     *
     * @return array<int,array<int,bool>>
     */
    public static function raster(string $text): array
    {
        $version = self::version(strlen($text));
        $qr = new self($version);
        $qr->festeMuster($version);
        $qr->datenLegen(self::codewoerter($text, $version));

        $beste = null;
        $besteStrafe = PHP_INT_MAX;
        for ($maske = 0; $maske < 8; $maske++) {
            $probe = clone $qr;
            $probe->maskieren($maske);
            $probe->formatBits($maske);
            $strafe = $probe->strafe();
            if ($strafe < $besteStrafe) {
                $beste = $probe;
                $besteStrafe = $strafe;
            }
        }
        return $beste->feld;
    }

    /**
     * Der Code als SVG mit hellem Rand, zum Einbetten in HTML (dort braucht
     * <svg> kein xmlns; als eigene Datei gehört das xmlns von SVG
     * dazu). Ein Pfad, ein Modul = eine Einheit; die Größe setzt das CSS.
     * $titel: Text für Bildschirmleser.
     */
    public static function svg(string $text, string $titel = ''): string
    {
        $raster = self::raster($text);
        $n = count($raster);
        $pfad = '';
        foreach ($raster as $y => $zeile) {
            $x = 0;
            while ($x < $n) {
                if (!$zeile[$x]) {
                    $x++;
                    continue;
                }
                $start = $x;
                while ($x < $n && $zeile[$x]) {
                    $x++;
                }
                $pfad .= 'M' . $start . ' ' . $y . 'h' . ($x - $start) . 'v1h-' . ($x - $start) . 'z';
            }
        }
        $kante = $n + 2 * self::RAND;
        $titel = htmlspecialchars($titel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<svg class="qr" viewBox="-' . self::RAND . ' -' . self::RAND . ' ' . $kante . ' ' . $kante . '"'
            . ' shape-rendering="crispEdges" role="img"' . ($titel !== '' ? ' aria-label="' . $titel . '"' : '') . '>'
            . ($titel !== '' ? '<title>' . $titel . '</title>' : '')
            . '<rect x="-' . self::RAND . '" y="-' . self::RAND . '" width="' . $kante . '" height="' . $kante . '" fill="#fff"/>'
            . '<path d="' . $pfad . '" fill="#000"/></svg>';
    }

    // ------------------------------------------------------------ Rechnen

    /** Module für Daten und Prüfwörter in Version $v (ohne feste Muster). */
    private static function rohModule(int $v): int
    {
        $n = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $ausrichtung = intdiv($v, 7) + 2;
            $n -= (25 * $ausrichtung - 10) * $ausrichtung - 55;
            if ($v >= 7) {
                $n -= 36;
            }
        }
        return $n;
    }

    private static function datenWoerter(int $v): int
    {
        return intdiv(self::rohModule($v), 8) - self::PRUEF_M[$v - 1] * self::BLOECKE_M[$v - 1];
    }

    /** Die kleinste Version, in die $laenge Bytes passen. */
    private static function version(int $laenge): int
    {
        for ($v = 1; $v <= 40; $v++) {
            $bits = 4 + ($v <= 9 ? 8 : 16) + 8 * $laenge;
            if ($bits <= self::datenWoerter($v) * 8) {
                return $v;
            }
        }
        throw new InvalidArgumentException('Der Text ist zu lang für einen QR-Code.');
    }

    /**
     * Daten mit Kopf und Füllung, in Blöcke geteilt, je Block die Prüfwörter,
     * verschränkt: erst das 1. Datenwort jedes Blocks, dann das 2. usw., danach
     * die Prüfwörter genauso.
     *
     * @return array<int,int>
     */
    private static function codewoerter(string $text, int $v): array
    {
        $laenge = strlen($text);
        $bits = '0100' . str_pad(decbin($laenge), $v <= 9 ? 8 : 16, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $laenge; $i++) {
            $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
        }
        $platz = self::datenWoerter($v) * 8;
        $bits .= str_repeat('0', min(4, $platz - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $daten = array_map('bindec', str_split($bits, 8));
        for ($fuell = 0xEC; count($daten) < $platz / 8; $fuell ^= 0xEC ^ 0x11) {
            $daten[] = $fuell;
        }

        $bloecke = self::BLOECKE_M[$v - 1];
        $pruef = self::PRUEF_M[$v - 1];
        $roh = intdiv(self::rohModule($v), 8);
        $kurze = $bloecke - $roh % $bloecke;           // Blöcke mit einem Datenwort weniger
        $kurzLaenge = intdiv($roh, $bloecke) - $pruef;  // Datenwörter eines kurzen Blocks
        $teile = [];
        $pruefTeile = [];
        $stelle = 0;
        for ($b = 0; $b < $bloecke; $b++) {
            $n = $kurzLaenge + ($b < $kurze ? 0 : 1);
            $teil = array_slice($daten, $stelle, $n);
            $stelle += $n;
            $teile[] = $teil;
            $pruefTeile[] = self::reedSolomon($teil, $pruef);
        }
        $aus = [];
        for ($i = 0; $i <= $kurzLaenge; $i++) {
            foreach ($teile as $teil) {
                if ($i < count($teil)) {
                    $aus[] = $teil[$i];
                }
            }
        }
        for ($i = 0; $i < $pruef; $i++) {
            foreach ($pruefTeile as $teil) {
                $aus[] = $teil[$i];
            }
        }
        return $aus;
    }

    /** Multiplizieren im Körper GF(256) mit dem Polynom x^8 + x^4 + x^3 + x^2 + 1. */
    private static function mal(int $a, int $b): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($b >> $i) & 1) * $a;
        }
        return $z;
    }

    /**
     * Die $grad Prüfwörter zu $daten: der Rest der Division durch das
     * Generator-Polynom (x - a^0)(x - a^1)…(x - a^(grad-1)), a = 2.
     *
     * @param array<int,int> $daten
     * @return array<int,int>
     */
    private static function reedSolomon(array $daten, int $grad): array
    {
        $gen = array_fill(0, $grad, 0);
        $gen[$grad - 1] = 1;
        $wurzel = 1;
        for ($i = 0; $i < $grad; $i++) {
            for ($j = 0; $j < $grad; $j++) {
                $gen[$j] = self::mal($gen[$j], $wurzel);
                if ($j + 1 < $grad) {
                    $gen[$j] ^= $gen[$j + 1];
                }
            }
            $wurzel = self::mal($wurzel, 2);
        }
        $rest = array_fill(0, $grad, 0);
        foreach ($daten as $wort) {
            $faktor = $wort ^ array_shift($rest);
            $rest[] = 0;
            for ($j = 0; $j < $grad; $j++) {
                $rest[$j] ^= self::mal($gen[$j], $faktor);
            }
        }
        return $rest;
    }

    // ------------------------------------------------------------- Raster

    private function setzen(int $x, int $y, bool $dunkel): void
    {
        $this->feld[$y][$x] = $dunkel;
        $this->fest[$y][$x] = true;
    }

    /** Taktlinien, Suchmuster, Ausrichtungsmuster, Platz fürs Format, Versionsinfo. */
    private function festeMuster(int $v): void
    {
        $n = $this->groesse;
        for ($i = 0; $i < $n; $i++) {
            $this->setzen(6, $i, $i % 2 === 0);
            $this->setzen($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$mx, $my]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $mx + $dx;
                    $y = $my + $dy;
                    if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) {
                        $abstand = max(abs($dx), abs($dy));
                        $this->setzen($x, $y, $abstand !== 2 && $abstand !== 4);
                    }
                }
            }
        }
        $orte = self::ausrichtung($v);
        $letzte = count($orte) - 1;
        foreach ($orte as $i => $ay) {
            foreach ($orte as $j => $ax) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $letzte) || ($i === $letzte && $j === 0)) {
                    continue; // dort sitzen die Suchmuster
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->setzen($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->formatBits(0); // reserviert den Platz, die echte Maske kommt später
        if ($v >= 7) {
            $rest = $v;
            for ($i = 0; $i < 12; $i++) {
                $rest = ($rest << 1) ^ (($rest >> 11) * 0x1F25);
            }
            $bits = ($v << 12) | $rest;
            for ($i = 0; $i < 18; $i++) {
                $dunkel = (($bits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->setzen($a, $b, $dunkel);
                $this->setzen($b, $a, $dunkel);
            }
        }
    }

    /** @return array<int,int> Mitten der Ausrichtungsmuster (Zeilen und Spalten gleich) */
    private static function ausrichtung(int $v): array
    {
        if ($v === 1) {
            return [];
        }
        $anzahl = intdiv($v, 7) + 2;
        $schritt = $v === 32 ? 26 : intdiv($v * 4 + 4 + $anzahl * 2 - 3, $anzahl * 2 - 2) * 2;
        $orte = [];
        for ($i = 0, $ort = $v * 4 + 10; $i < $anzahl - 1; $i++, $ort -= $schritt) {
            array_unshift($orte, $ort);
        }
        array_unshift($orte, 6);
        return $orte;
    }

    /** Die 15 Format-Bits (Stufe M und Maske, mit BCH-Prüfung) an beide Stellen, dazu das dunkle Modul. */
    private function formatBits(int $maske): void
    {
        $daten = (self::STUFE_M << 3) | $maske;
        $rest = $daten;
        for ($i = 0; $i < 10; $i++) {
            $rest = ($rest << 1) ^ (($rest >> 9) * 0x537);
        }
        $bits = (($daten << 10) | $rest) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;
        $n = $this->groesse;
        for ($i = 0; $i <= 5; $i++) {
            $this->setzen(8, $i, $bit($i));
        }
        $this->setzen(8, 7, $bit(6));
        $this->setzen(8, 8, $bit(7));
        $this->setzen(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setzen(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setzen($n - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setzen(8, $n - 15 + $i, $bit($i));
        }
        $this->setzen(8, $n - 8, true);
    }

    /**
     * Die Codewörter im Zickzack: je zwei Spalten von rechts, abwechselnd
     * hinauf und hinunter, die Taktspalte 6 wird übersprungen.
     *
     * @param array<int,int> $woerter
     */
    private function datenLegen(array $woerter): void
    {
        $n = $this->groesse;
        $gesamt = count($woerter) * 8;
        $i = 0;
        for ($rechts = $n - 1; $rechts >= 1; $rechts -= 2) {
            if ($rechts === 6) {
                $rechts = 5;
            }
            $hinauf = (($rechts + 1) & 2) === 0;
            for ($schritt = 0; $schritt < $n; $schritt++) {
                $y = $hinauf ? $n - 1 - $schritt : $schritt;
                for ($j = 0; $j < 2; $j++) {
                    $x = $rechts - $j;
                    if (!$this->fest[$y][$x] && $i < $gesamt) {
                        $this->feld[$y][$x] = (($woerter[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function maskieren(int $maske): void
    {
        $n = $this->groesse;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($this->fest[$y][$x]) {
                    continue;
                }
                switch ($maske) {
                    case 0: $kippen = ($x + $y) % 2 === 0; break;
                    case 1: $kippen = $y % 2 === 0; break;
                    case 2: $kippen = $x % 3 === 0; break;
                    case 3: $kippen = ($x + $y) % 3 === 0; break;
                    case 4: $kippen = (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0; break;
                    case 5: $kippen = ($x * $y) % 2 + ($x * $y) % 3 === 0; break;
                    case 6: $kippen = (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0; break;
                    default: $kippen = (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0;
                }
                if ($kippen) {
                    $this->feld[$y][$x] = !$this->feld[$y][$x];
                }
            }
        }
    }

    /**
     * Strafpunkte nach der Norm (lange Reihen, 2x2-Flächen, Muster wie ein
     * Suchmuster, ungleich viel Dunkel). Die Maske mit den wenigsten gewinnt;
     * lesbar ist der Code mit jeder Maske, die Punkte machen ihn nur sicherer.
     */
    private function strafe(): int
    {
        $n = $this->groesse;
        $strafe = 0;
        $dunkel = 0;
        $muster = ['10111010000', '00001011101'];
        for ($a = 0; $a < $n; $a++) {
            $zeile = '';
            $spalte = '';
            for ($b = 0; $b < $n; $b++) {
                $zeile .= $this->feld[$a][$b] ? '1' : '0';
                $spalte .= $this->feld[$b][$a] ? '1' : '0';
            }
            $dunkel += substr_count($zeile, '1');
            foreach ([$zeile, $spalte] as $reihe) {
                if (preg_match_all('/0{5,}|1{5,}/', $reihe, $treffer) > 0) {
                    foreach ($treffer[0] as $lauf) {
                        $strafe += 3 + strlen($lauf) - 5;
                    }
                }
                for ($i = 0; $i + 11 <= $n; $i++) {
                    if (in_array(substr($reihe, $i, 11), $muster, true)) {
                        $strafe += 40;
                    }
                }
            }
        }
        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $f = $this->feld[$y][$x];
                if ($f === $this->feld[$y][$x + 1] && $f === $this->feld[$y + 1][$x] && $f === $this->feld[$y + 1][$x + 1]) {
                    $strafe += 3;
                }
            }
        }
        $gesamt = $n * $n;
        $strafe += max(0, intdiv(abs($dunkel * 20 - $gesamt * 10) + $gesamt - 1, $gesamt) - 1) * 10;
        return $strafe;
    }
}
