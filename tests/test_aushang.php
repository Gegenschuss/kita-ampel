<?php
// Der Aushang mit dem QR-Code der Hauptadresse.
//
// - Qr (src/Qr.php) rechnet den Code selbst. Der Test liest ihn auf eigenem Weg
//   zurück: Suchmuster, Format-Bits (Stufe M, gültige BCH-Prüfung), Maske
//   abziehen, Codewörter im Zickzack lesen, Reed-Solomon-Prüfung (alle Syndrome
//   null) und die Bytes im Byte-Modus = genau die Adresse.
// - Die Seite /admin/aushang: nur für die angemeldete Leitung, noindex, mit dem
//   Namen der Kita aus kita.txt, dem Code als SVG und der Adresse als Text.
//
// Ein echter Leser (Handy, Kamera) prüft das nicht; das ist einmal von Hand
// geschehen (siehe docs/HANDBUCH.md, Abschnitt Aushang).

declare(strict_types=1);

/** Die Helfer der Seitentests (enthaelt, SeitenApp), auch wenn nur dieser Test läuft. */
function aushangHilfen(): void
{
    if (!function_exists('enthaelt')) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_seiten.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
}

const AUSHANG_ADRESSE = 'https://notbetreuung.kita-beispiel.de/';

/** GF(256) mit x^8 + x^4 + x^3 + x^2 + 1, wie in der Norm; eigener Weg, nicht aus Qr. */
function aushangMal(int $a, int $b): int
{
    $z = 0;
    while ($b > 0) {
        if (($b & 1) === 1) {
            $z ^= $a;
        }
        $a <<= 1;
        if ($a & 0x100) {
            $a ^= 0x11D;
        }
        $b >>= 1;
    }
    return $z;
}

/**
 * Den Code zurücklesen: Stufe, Maske und die Codewörter (Version 1 bis 6, ein
 * Block bei M nur bis Version 3; der Test nimmt eine Adresse mit einem Block).
 *
 * @param array<int,array<int,bool>> $r
 * @return array{stufe:int,maske:int,woerter:array<int,int>}
 */
function aushangLesen(array $r): array
{
    $n = count($r);
    $v = intdiv($n - 17, 4);
    // Format-Bits, erste Kopie (Spalte 8 von oben, dann Zeile 8 nach links)
    $bits = 0;
    $orte = [];
    for ($i = 0; $i <= 5; $i++) {
        $orte[] = [8, $i];
    }
    $orte[] = [8, 7];
    $orte[] = [8, 8];
    $orte[] = [7, 8];
    for ($i = 9; $i < 15; $i++) {
        $orte[] = [14 - $i, 8];
    }
    foreach ($orte as $i => [$x, $y]) {
        $bits |= ($r[$y][$x] ? 1 : 0) << $i;
    }
    $bits ^= 0x5412;
    $daten = $bits >> 10;
    $rest = $daten << 10;
    for ($i = 14; $i >= 10; $i--) {
        if (($rest >> $i) & 1) {
            $rest ^= 0x537 << ($i - 10);
        }
    }
    gleich($bits & 0x3FF, $rest, 'Die Format-Bits haben eine gültige BCH-Prüfung');
    $stufe = $daten >> 3;
    $maske = $daten & 7;

    // Welche Module fest sind (Suchmuster mit Rand, Takt, Format, ein Ausrichtungsmuster ab Version 2)
    $fest = static function (int $x, int $y) use ($n, $v): bool {
        if (($x < 9 && $y < 9) || ($x >= $n - 8 && $y < 9) || ($x < 9 && $y >= $n - 8)) {
            return true;
        }
        if ($x === 6 || $y === 6) {
            return true;
        }
        if ($v >= 2) {
            $a = $n - 7;
            if (abs($x - $a) <= 2 && abs($y - $a) <= 2) {
                return true;
            }
        }
        return false;
    };
    $masken = [
        static fn (int $x, int $y): bool => ($x + $y) % 2 === 0,
        static fn (int $x, int $y): bool => $y % 2 === 0,
        static fn (int $x, int $y): bool => $x % 3 === 0,
        static fn (int $x, int $y): bool => ($x + $y) % 3 === 0,
        static fn (int $x, int $y): bool => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
        static fn (int $x, int $y): bool => ($x * $y) % 2 + ($x * $y) % 3 === 0,
        static fn (int $x, int $y): bool => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
        static fn (int $x, int $y): bool => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
    ];
    $bitfolge = '';
    for ($rechts = $n - 1; $rechts >= 1; $rechts -= 2) {
        if ($rechts === 6) {
            $rechts = 5;
        }
        $hinauf = (($rechts + 1) & 2) === 0;
        for ($s = 0; $s < $n; $s++) {
            $y = $hinauf ? $n - 1 - $s : $s;
            foreach ([$rechts, $rechts - 1] as $x) {
                if (!$fest($x, $y)) {
                    $bitfolge .= ($r[$y][$x] xor $masken[$maske]($x, $y)) ? '1' : '0';
                }
            }
        }
    }
    $woerter = array_map('bindec', str_split(substr($bitfolge, 0, intdiv(strlen($bitfolge), 8) * 8), 8));
    return ['stufe' => $stufe, 'maske' => $maske, 'woerter' => $woerter];
}

test('QR-Code: das SVG für eine Beispieladresse, Stufe M, Reed-Solomon stimmt, die Bytes sind genau die Adresse', function (): void {
    aushangHilfen();
    $r = Qr::raster(AUSHANG_ADRESSE);
    $n = count($r);
    gleich(29, $n, '38 Zeichen passen bei Stufe M in Version 3 (29 x 29)');
    foreach ($r as $zeile) {
        gleich($n, count($zeile), 'quadratisch');
    }
    // Die drei Suchmuster: außen dunkel, Ring hell, Kern dunkel
    foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as [$ox, $oy]) {
        for ($dy = 0; $dy < 7; $dy++) {
            for ($dx = 0; $dx < 7; $dx++) {
                $abstand = max(abs($dx - 3), abs($dy - 3));
                gleich($abstand !== 2, $r[$oy + $dy][$ox + $dx], 'Suchmuster bei ' . $ox . '/' . $oy);
            }
        }
    }
    gleich(true, $r[$n - 8][8], 'das immer dunkle Modul');

    $gelesen = aushangLesen($r);
    gleich(0, $gelesen['stufe'], 'Fehlerkorrektur M (Bits 00)');
    $w = $gelesen['woerter'];
    gleich(70, count($w), 'Version 3: 70 Codewörter');
    // Reed-Solomon: das ganze Codewort (44 Daten + 26 Prüfwörter) hat bei a^0 … a^25 den Wert null.
    for ($i = 0, $wurzel = 1; $i < 26; $i++, $wurzel = aushangMal($wurzel, 2)) {
        $wert = 0;
        foreach ($w as $wort) {
            $wert = aushangMal($wert, $wurzel) ^ $wort;
        }
        gleich(0, $wert, 'Syndrom ' . $i);
    }
    $bits = '';
    foreach (array_slice($w, 0, 44) as $wort) {
        $bits .= str_pad(decbin($wort), 8, '0', STR_PAD_LEFT);
    }
    gleich('0100', substr($bits, 0, 4), 'Byte-Modus');
    $laenge = bindec(substr($bits, 4, 8));
    $text = '';
    for ($i = 0; $i < $laenge; $i++) {
        $text .= chr(bindec(substr($bits, 12 + 8 * $i, 8)));
    }
    gleich(AUSHANG_ADRESSE, $text, 'Die Bytes im Code');

    $svg = Qr::svg(AUSHANG_ADRESSE, 'QR-Code');
    wahr(str_starts_with($svg, '<svg class="qr" viewBox="-4 -4 37 37"'), 'SVG mit Rand von 4 Modulen: ' . substr($svg, 0, 90));
    enthaelt('<path d="M', $svg);
    enthaelt('<title>QR-Code</title>', $svg);
    $dom = new DOMDocument();
    wahr($dom->loadXML($svg) === true, 'Das SVG ist sauberes XML');
    // Jedes dunkle Modul genau einmal im Pfad
    preg_match_all('/h(\d+)v1/', $svg, $m);
    $dunkel = 0;
    foreach ($r as $zeile) {
        $dunkel += count(array_filter($zeile));
    }
    gleich($dunkel, array_sum(array_map('intval', $m[1])), 'Fläche des Pfads = dunkle Module');
    enthaeltNicht('style=', $svg, 'kein style-Attribut (die Seiten erlauben kein Inline-CSS)');
});

test('QR-Code: längere Adressen nehmen größere Versionen, zu lang wird abgelehnt', function (): void {
    gleich(21, count(Qr::raster('http://a.b/')), 'kurz: Version 1');
    gleich(45, count(Qr::raster('https://x.example/' . str_repeat('a', 100))), 'Version 7 (mit Versionsinfo)');
    $abgelehnt = false;
    try {
        Qr::raster(str_repeat('a', 2400));
    } catch (InvalidArgumentException $e) {
        $abgelehnt = true;
    }
    wahr($abgelehnt, 'Mehr als 2331 Bytes passen bei M nicht');
});

test('Aushang: ohne Anmeldung nicht erreichbar; für die Leitung A4 mit Kita-Name, Code, Adresse und zwei Sätzen, noindex', function (): void {
    aushangHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    $app = new SeitenApp($cgi);
    $app->kita = testKitaOrdner(false);

    foreach (['GET', 'POST'] as $methode) {
        $seite = $app->anfrage('fremd', $methode, '/admin/aushang');
        gleich(303, $seite['status'], $methode . ' ohne Anmeldung');
        gleich('/admin', $seite['ziel'], $methode . ' führt zur Anmeldung');
        enthaeltNicht('<svg', $seite['text']);
    }

    $app->anmelden('l');
    $einstellungen = $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'];
    enthaelt('<a href="/admin/aushang">Aushang drucken</a>', $einstellungen, 'Der Punkt in den Einstellungen');

    $seite = $app->anfrage('l', 'GET', '/admin/aushang');
    gleich(200, $seite['status']);
    enthaelt('X-Robots-Tag: noindex, nofollow, noarchive', implode("\n", $seite['kopf']));
    enthaelt('<meta name="robots" content="noindex, nofollow, noarchive">', $seite['text']);
    enthaelt('<p class="aushang-kita">Kita Beispiel</p>', $seite['text'], 'Name aus kita.txt, nicht aus dem Code');
    enthaelt('<svg class="qr"', $seite['text']);
    enthaelt(Qr::svg('http://notbetreuung.test/', 'QR-Code: http://notbetreuung.test/'), $seite['text'], 'Der Code der Hauptadresse');
    enthaelt('<p class="aushang-adresse">http://notbetreuung.test/</p>', $seite['text']);
    foreach (Ansicht::AUSHANG_SAETZE as $satz) {
        enthaelt(e($satz), $seite['text']);
        wahr(preg_match('/\b(du|dein|deines|deinem)\b/u', $satz) === 1, 'duzt: ' . $satz);
    }
    enthaelt('class="karte nicht-drucken"', $seite['text'], 'Der Weg zurück kommt nicht aufs Papier');
    enthaeltNicht('Eltern-Passwort ist eingeschaltet', $seite['text']);
    gleich([], fremdeVerweise($seite['text']), 'Nichts von außen, kein fremder Dienst für den Code');
    enthaeltNicht('/l/', $seite['text'], 'Nie der Link des Tages');

    $css = (string) file_get_contents(nb_wurzel() . '/public/app.css');
    enthaelt('@page { size: A4;', $css);
    enthaelt('.nicht-drucken', $css);

    // Mit Eltern-Passwort ein Hinweis (nicht zum Drucken)
    $app->nb()->setzeElternPasswort(true, 'geheim-geheim');
    enthaelt('Eltern-Passwort ist eingeschaltet', $app->anfrage('l', 'GET', '/admin/aushang')['text']);
});
