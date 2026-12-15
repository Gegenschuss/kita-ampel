<?php
// Gesamtbremse für die Anmeldung von Leitung und Technik.
//
// - Nach GESAMT_VERSUCHE (50) Fehlversuchen einer Art in BREMSE_MINUTEN (15),
//   von beliebig vielen IPs zusammen, wartet jedes unbekannte Gerät; das
//   Passwort wird dann gar nicht geprüft (kein neuer Fehlversuch, auch das
//   richtige hilft nicht). Die Meldung ist dieselbe wie bei der Bremse je IP.
// - Ein bekanntes Gerät (schon einmal angemeldet, gemerkt nur als HMAC der
//   Kennung nb_g, je Art) kommt weiter durch; die Bremse je IP gilt für es wie bisher.
// - Höchstens GERAETE_MAX (20) Geräte je Art; GERAETE_TAGE (180) nach der
//   letzten Anmeldung ist ein Gerät vergessen (auch im täglichen Lauf gelöscht).
// - Der Verlauf der Technik zeigt das Anspringen, ohne IP, ohne neuen Eintrag alle 15
//   Minuten: ein Daueranschlag schreibt einen Eintrag mit Zähler fort. Die Geräte stehen nicht in der Sicherung.
// - Eltern-Passwort, Namens-Suche und Tages-Link bremsen weiter nur je IP.
// - Hilfe und „Datenschutz“ nennen die Zahlen aus den Konstanten.
//
// Jede Datenbank im Speicher oder in einem Wegwerf-Ordner. IPs nur aus den
// Bereichen für Dokumentation, Kennungen erfunden.

declare(strict_types=1);

/** Die Hilfen der Seitentests erst beim Lauf laden (wie test_bremse.php). */
function gbCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

const GB_TECHNIK_PASSWORT = 'erfunden-technik-6174';
const GB_GEBREMST = Ansicht::ANMELDUNG_GEBREMST_SATZ;

/** Eine erfundene Kennung des Browsers (wie nb_g: 32 Zeichen hex). */
function gbKennung(int $nr): string
{
    return str_pad(dechex($nr), 32, 'a', STR_PAD_LEFT);
}

/** $anzahl Fehlversuche, je einer von einer anderen IP (keine erreicht die Bremse je IP). */
function gbVieleIps(Notbetreuung $nb, string $art, int $anzahl, int $zeit, int $netz = 1): void
{
    for ($i = 0; $i < $anzahl; $i++) {
        $nb->fehlversuch($art, '198.51.' . $netz . '.' . ($i % 250 + 1), $zeit);
    }
}

/** @return array<int,array<string,mixed>> */
function gbZeilen(Notbetreuung $nb, string $sql): array
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

// ------------------------------------------------------------ ohne Seiten

test('Die Zahlen: 50 Fehlversuche in 15 Minuten, höchstens 20 Geräte je Art, 180 Tage', function (): void {
    gleich(50, Notbetreuung::GESAMT_VERSUCHE, 'Gesamtbremse');
    gleich(15, Notbetreuung::BREMSE_MINUTEN, 'Minuten');
    gleich(20, Notbetreuung::GERAETE_MAX, 'Geräte je Art');
    gleich(180, Notbetreuung::GERAETE_TAGE, 'Tage');
    gleich(['admin', 'technik'], Notbetreuung::GESAMT_ARTEN, 'Nur Leitung und Technik');
});

test('Gesamtbremse: 49 Fehlversuche von verschiedenen IPs noch nicht, der 50. schon; nach 15 Minuten wieder frei; je Art für sich', function (): void {
    $nb = neueApp();
    $zeit = 1_800_000_000;
    foreach (Notbetreuung::GESAMT_ARTEN as $nr => $art) {
        $fremd = gbKennung(100 + $nr);
        gbVieleIps($nb, $art, Notbetreuung::GESAMT_VERSUCHE - 1, $zeit, 1 + $nr);
        wahr(!$nb->gesamtGebremst($art, $fremd, $zeit + 1), $art . ': 49 noch nicht');
        $nb->fehlversuch($art, '203.0.113.' . (50 + $nr), $zeit);
        wahr($nb->gesamtGebremst($art, $fremd, $zeit + 1), $art . ': nach dem 50. gebremst');
        wahr($nb->gesamtGebremst($art, '', $zeit + 1), $art . ': ohne Kennung gebremst');
        wahr($nb->gesamtGebremst($art, $fremd, $zeit + Notbetreuung::BREMSE_MINUTEN * 60 - 1), $art . ': kurz vor 15 Minuten noch gebremst');
        wahr(!$nb->gesamtGebremst($art, $fremd, $zeit + Notbetreuung::BREMSE_MINUTEN * 60), $art . ': nach 15 Minuten wieder frei');
        // Keine der IPs ist je IP gebremst: es ist wirklich die Gesamtbremse.
        wahr(!$nb->gebremst($art, '198.51.' . (1 + $nr) . '.1', $zeit + 1), $art . ': keine IP je IP gebremst');
    }
    // Die Technik bremst die Leitung nicht und umgekehrt.
    $nb = neueApp();
    gbVieleIps($nb, 'technik', Notbetreuung::GESAMT_VERSUCHE, $zeit);
    wahr($nb->gesamtGebremst('technik', gbKennung(1), $zeit + 1), 'Technik gebremst');
    wahr(!$nb->gesamtGebremst('admin', gbKennung(1), $zeit + 1), 'Leitung nicht');
});

test('Gesamtbremse: ein bekanntes Gerät kommt durch, ein unbekanntes wartet; bekannt nur für seine Art', function (): void {
    $nb = neueApp();
    $zeit = 1_800_000_000;
    $leitung = gbKennung(7);
    $nb->geraetMerken('admin', $leitung, $zeit - 3600);
    gbVieleIps($nb, 'admin', 80, $zeit);
    gbVieleIps($nb, 'technik', 80, $zeit, 2);
    wahr($nb->geraetBekannt('admin', $leitung, $zeit), 'Bekannt für die Leitung');
    wahr(!$nb->gesamtGebremst('admin', $leitung, $zeit + 1), 'Das bekannte Gerät kommt durch');
    wahr($nb->gesamtGebremst('admin', gbKennung(8), $zeit + 1), 'Ein unbekanntes wartet');
    wahr(!$nb->geraetBekannt('technik', $leitung, $zeit), 'Für die Technik nicht bekannt');
    wahr($nb->gesamtGebremst('technik', $leitung, $zeit + 1), 'Bei der Technik wartet es');
    // Die Bremse je IP gilt für ein bekanntes Gerät wie bisher (Web fragt beide).
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        $nb->fehlversuch('admin', '192.0.2.70', $zeit);
    }
    wahr($nb->gebremst('admin', '192.0.2.70', $zeit + 1), 'Bekanntes Gerät: je IP weiter gebremst');
    // Gespeichert ist nur der HMAC, nie die Kennung.
    $zeilen = gbZeilen($nb, 'SELECT art, hash, zuletzt FROM geraete');
    gleich(1, count($zeilen));
    wahr(strpos((string) json_encode($zeilen), $leitung) === false, 'Die Kennung steht nirgends');
    wahr(preg_match('/^[a-f0-9]{64}$/', (string) $zeilen[0]['hash']) === 1 && $zeilen[0]['hash'] !== hash('sha256', $leitung), 'Ein HMAC, kein bloßer Hash');
    // Ohne Kennung merkt sich die App nichts; Eltern-Arten auch nicht.
    $nb->geraetMerken('admin', '', $zeit);
    $nb->geraetMerken('eltern', gbKennung(9), $zeit);
    gleich(1, count(gbZeilen($nb, 'SELECT hash FROM geraete')), 'Nichts dazu');
});

test('Geräte: nach 180 Tagen ohne Anmeldung vergessen; eine neue Anmeldung verlängert; der tägliche Lauf löscht', function (): void {
    $nb = neueApp();
    $tag = 86400;
    $start = 1_800_000_000;
    $nb->geraetMerken('admin', gbKennung(1), $start);
    $nb->geraetMerken('technik', gbKennung(2), $start);
    $grenze = $start + Notbetreuung::GERAETE_TAGE * $tag;
    wahr($nb->geraetBekannt('admin', gbKennung(1), $grenze - 1), 'Eine Sekunde vor 180 Tagen bekannt');
    wahr(!$nb->geraetBekannt('admin', gbKennung(1), $grenze), 'Nach 180 Tagen vergessen');
    gbVieleIps($nb, 'admin', Notbetreuung::GESAMT_VERSUCHE, $grenze);
    wahr($nb->gesamtGebremst('admin', gbKennung(1), $grenze + 1), 'Vergessen: wartet wie jedes unbekannte Gerät');

    // Eine neue Anmeldung nach 100 Tagen verlängert.
    $nb = neueApp();
    $nb->geraetMerken('admin', gbKennung(1), $start);
    $nb->geraetMerken('admin', gbKennung(1), $start + 100 * $tag);
    wahr($nb->geraetBekannt('admin', gbKennung(1), $grenze + 10 * $tag), 'Nach der zweiten Anmeldung weiter bekannt');
    gleich(1, count(gbZeilen($nb, 'SELECT hash FROM geraete')), 'Dieselbe Zeile');

    // Der tägliche Lauf löscht alte Geräte (Uhr wie bei den Fehlversuchen).
    $nb = neueApp();
    $nb->geraetMerken('admin', gbKennung(1), $start);
    $nb->geraetMerken('technik', gbKennung(2), $start + 10 * $tag);
    $nb->schliessen(zeit('2027-06-01 04:10'), $grenze);
    gleich([['art' => 'technik']], gbZeilen($nb, 'SELECT art FROM geraete'), 'Das alte ist weg, das jüngere bleibt');
});

test('Geräte: höchstens 20 je Art, die zuletzt angemeldeten bleiben; die andere Art zählt für sich', function (): void {
    $nb = neueApp();
    $zeit = 1_800_000_000;
    for ($i = 1; $i <= Notbetreuung::GERAETE_MAX + 5; $i++) {
        $nb->geraetMerken('admin', gbKennung($i), $zeit + $i);
    }
    $nb->geraetMerken('technik', gbKennung(1), $zeit);
    gleich(Notbetreuung::GERAETE_MAX, count(gbZeilen($nb, "SELECT hash FROM geraete WHERE art = 'admin'")), 'Höchstens 20 für die Leitung');
    gleich(1, count(gbZeilen($nb, "SELECT hash FROM geraete WHERE art = 'technik'")), 'Die Technik für sich');
    $jetzt = $zeit + 100;
    for ($i = 1; $i <= 5; $i++) {
        wahr(!$nb->geraetBekannt('admin', gbKennung($i), $jetzt), 'Die ältesten fünf sind vergessen: ' . $i);
    }
    for ($i = 6; $i <= Notbetreuung::GERAETE_MAX + 5; $i++) {
        wahr($nb->geraetBekannt('admin', gbKennung($i), $jetzt), 'Bekannt: ' . $i);
    }
    // Meldet sich ein altes wieder an, fällt das dann älteste heraus.
    $nb->geraetMerken('admin', gbKennung(1), $zeit + 50);
    wahr($nb->geraetBekannt('admin', gbKennung(1), $jetzt), 'Wieder bekannt');
    wahr(!$nb->geraetBekannt('admin', gbKennung(6), $jetzt), 'Das älteste ist heraus');
    gleich(Notbetreuung::GERAETE_MAX, count(gbZeilen($nb, "SELECT hash FROM geraete WHERE art = 'admin'")));
});

test('Eltern-Passwort, Namens-Suche und Tages-Link: keine Gesamtbremse, nur je IP wie bisher', function (): void {
    $nb = neueApp();
    $zeit = 1_800_000_000;
    foreach (['eltern', 'kind', Notbetreuung::LINK_ART] as $nr => $art) {
        gbVieleIps($nb, $art, 200, $zeit, 1 + $nr);
        wahr(!$nb->gesamtGebremst($art, gbKennung(1), $zeit + 1), $art . ': keine Gesamtbremse');
        wahr(!$nb->gebremst($art, '192.0.2.9', $zeit + 1), $art . ': eine neue IP nicht gebremst');
    }
    gleich([], $nb->technikVerlauf(), 'Nichts im Verlauf der Technik');
});

test('Verlauf der Technik: das Anspringen steht da, ohne IP, höchstens einmal je Art in 15 Minuten', function (): void {
    gbCgi(); // nur die Hilfen enthaelt() / enthaeltNicht()
    $nb = neueApp();
    $zeit = 1_800_000_000;
    gbVieleIps($nb, 'admin', Notbetreuung::GESAMT_VERSUCHE - 1, $zeit);
    gleich([], $nb->technikVerlauf(), '49: noch nichts');
    $nb->fehlversuch('admin', '203.0.113.99', $zeit);
    $verlauf = $nb->technikVerlauf();
    gleich(1, count($verlauf), 'Beim 50. ein Eintrag');
    gleich('gesamtbremse_admin', $verlauf[0]['was']);
    gleich((new DateTimeImmutable('@' . $zeit))->setTimezone(nb_zeitzone())->format('Y-m-d H:i:s'), $verlauf[0]['zeit'], 'Zeit des Anspringens');
    // Weitere Fehlversuche (z. B. eines bekannten Geräts) in derselben Viertelstunde: kein neuer Eintrag.
    gbVieleIps($nb, 'admin', 30, $zeit + Notbetreuung::BREMSE_MINUTEN * 60 - 1, 2);
    gleich(1, count($nb->technikVerlauf()), 'Höchstens einmal in 15 Minuten');
    // Ein Daueranschlag über Stunden bleibt ein Eintrag; der Zähler wächst, die Zeit des letzten Versuchs rückt vor.
    for ($m = 1; $m <= 8; $m++) {
        gbVieleIps($nb, 'admin', Notbetreuung::GESAMT_VERSUCHE, $zeit + $m * 600, 10 + $m);
    }
    gleich(1, count($nb->technikVerlauf()), 'Daueranschlag: weiter ein Eintrag');
    $dauer = $nb->technikVerlauf()[0];
    gleich($zeit + 8 * 600, $dauer['bis'] ?? 0, 'Zeit des letzten Versuchs');
    wahr(($dauer['n'] ?? 0) >= Notbetreuung::GESAMT_VERSUCHE + 8, 'Zähler wächst');
    // Die Technik bekommt ihren eigenen Eintrag.
    gbVieleIps($nb, 'technik', Notbetreuung::GESAMT_VERSUCHE, $zeit + 8 * 600 + 60, 3);
    gleich(['gesamtbremse_technik', 'gesamtbremse_admin'], array_column($nb->technikVerlauf(), 'was'), 'Technik für sich');
    // Später springt sie wieder an: ein neuer Eintrag.
    $spaeter = $zeit + 8 * 600 + 2 * Notbetreuung::BREMSE_MINUTEN * 60;
    gbVieleIps($nb, 'admin', Notbetreuung::GESAMT_VERSUCHE, $spaeter, 4);
    gleich(['gesamtbremse_admin', 'gesamtbremse_technik', 'gesamtbremse_admin'], array_column($nb->technikVerlauf(), 'was'), 'Nach einer Pause wieder');
    $roh = $nb->einstellung('technik_verlauf');
    foreach (['198.51.', '203.0.113.'] as $ip) {
        enthaeltNicht($ip, $roh, 'Keine IP im Verlauf');
    }
});

test('Sicherung: die bekannten Geräte stehen nicht darin; die zurückgeholte Datei läuft', function (): void {
    $ordner = sys_get_temp_dir() . '/nb-gb-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    try {
        $nb = new Notbetreuung(nb_db_oeffnen($ordner . '/app.sqlite'));
        $nb->geraetMerken('admin', gbKennung(1), 1_800_000_000);
        $nb->geraetMerken('technik', gbKennung(2), 1_800_000_000);
        gleich(2, count(gbZeilen($nb, 'SELECT hash FROM geraete')));
        $nb->sicherungSchreiben($ordner . '/kopie.sqlite');
        $kopie = new Notbetreuung(nb_db_oeffnen($ordner . '/kopie.sqlite'));
        gleich([], gbZeilen($kopie, 'SELECT hash FROM geraete'), 'Keine Geräte in der Kopie');
        gleich(7, $kopie->datenbankStand(), 'Kein neuer Stand der Datenbank');
        wahr(!$kopie->geraetBekannt('admin', gbKennung(1), 1_800_000_001), 'Nach dem Zurückholen unbekannt');
        $kopie = null;
        $nb = null;
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        rmdir($ordner);
    }
});

test('Datenbank: die Tabelle geraete kommt ohne neuen Stand dazu, auch in einer älteren Datei; ein zweites Öffnen ändert nichts', function (): void {
    $db = nb_db_oeffnen(':memory:');
    $spalten = array_map(static fn (array $z): string => (string) $z['name'], $db->query('PRAGMA table_info(geraete)')->fetchAll(PDO::FETCH_ASSOC));
    gleich(['art', 'hash', 'zuletzt'], $spalten);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    $ordner = sys_get_temp_dir() . '/nb-gb-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    try {
        // Eine Datei vom jetzigen Stand ohne die Tabelle (wie vor dieser Änderung).
        $alt = nb_db_oeffnen($ordner . '/app.sqlite');
        $alt->exec('DROP TABLE geraete');
        $alt = null;
        $db = nb_db_oeffnen($ordner . '/app.sqlite');
        $aufbau = $db->query("SELECT name, sql FROM sqlite_master ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
        wahr(isset($aufbau['geraete']), 'Beim Öffnen angelegt');
        gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn(), 'Stand bleibt 7');
        $db = null;
        $db = nb_db_oeffnen($ordner . '/app.sqlite');
        gleich($aufbau, $db->query("SELECT name, sql FROM sqlite_master ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR), 'Ein zweites Öffnen ändert nichts');
        $db = null;
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        rmdir($ordner);
    }
});

test('Texte: Hilfe der Leitung und „Datenschutz“ nennen die Zahlen aus den Konstanten', function (): void {
    gbCgi(); // nur die Hilfen enthaelt() / enthaeltNicht()
    $satz = Ansicht::gesamtbremseSatz();
    enthaelt(Notbetreuung::BREMSE_VERSUCHE . ' falschen Versuchen muss ein Gerät ' . Notbetreuung::BREMSE_MINUTEN . ' Minuten warten', $satz);
    enthaelt(Notbetreuung::GESAMT_VERSUCHE . ' falsche Versuche von allen Geräten zusammen', $satz);
    enthaelt('in den letzten ' . Notbetreuung::GERAETE_TAGE . ' Tagen', $satz);
    $nb = neueApp();
    $hilfe = (new Ansicht($nb, nb_jetzt(), str_repeat('a', 64)))->hilfeTexte();
    wahr(in_array($satz, $hilfe['admin_passwort'][1], true), 'Der Satz steht in der Hilfe „Admin-Passwort ändern“');
    $geraete = Ansicht::geraeteSatz();
    enthaelt('höchstens ' . Notbetreuung::GERAETE_MAX . ' Geräte für die Leitung und ' . Notbetreuung::GERAETE_MAX . ' für die Technik', $geraete);
    enthaelt(Notbetreuung::GERAETE_TAGE . ' Tage', $geraete);
    $seite = (new Ansicht($nb, nb_jetzt(), ''))->datenschutz();
    enthaelt(e($geraete), $seite, 'Auf der Seite „Datenschutz“');
    foreach (['Hash', 'HMAC', 'IP-Adressen zusammen'] as $wort) {
        enthaeltNicht($wort, $satz . $geraete, 'Kein Fachwort: ' . $wort);
    }
});

// ------------------------------------------------------------ Seiten

test('Seiten: 50 Fehlversuche von vielen IPs; das bekannte Gerät der Leitung kommt von einer neuen IP herein, ein neues wartet, ohne dass sein Passwort geprüft wird', function (): void {
    $cgi = gbCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->ip = '192.0.2.10';
    $app->anmelden('bekannt');
    $app->keksSetzen('bekannt', 'nb_a', ''); // abgemeldet, das Gerät bleibt bekannt
    $nb = $app->nb();
    gleich(1, count(gbZeilen($nb, "SELECT hash FROM geraete WHERE art = 'admin'")), 'Nach der Anmeldung gemerkt');
    gbVieleIps($nb, 'admin', Notbetreuung::GESAMT_VERSUCHE, time());
    $vorher = count(gbZeilen($nb, 'SELECT id FROM versuche'));

    // Ein neues Gerät von einer frischen IP: gebremst, mit dem richtigen wie mit einem falschen Passwort.
    $app->ip = '192.0.2.20';
    $seite = $app->schicken('neu', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort]);
    enthaelt(GB_GEBREMST, $seite['text'], 'Neues Gerät: dieselbe Meldung wie bei der Bremse je IP');
    enthaeltNicht('class="reiter"', $seite['text'], 'Nicht angemeldet');
    $seite = $app->schicken('neu', '/admin', ['aktion' => 'login', 'passwort' => 'falsch-falsch-falsch']);
    enthaelt(GB_GEBREMST, $seite['text']);
    enthaeltNicht('Das Passwort stimmt nicht', $seite['text'], 'Kein Hinweis, ob das Passwort stimmt');
    gleich($vorher, count(gbZeilen($nb, 'SELECT id FROM versuche')), 'Kein Passwort geprüft: kein neuer Fehlversuch');
    gleich(1, count(gbZeilen($nb, "SELECT hash FROM geraete WHERE art = 'admin'")), 'Das neue Gerät ist nicht gemerkt');

    // Das bekannte Gerät von einer neuen IP.
    $app->ip = '192.0.2.30';
    $seite = $app->schicken('bekannt', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort]);
    enthaelt('class="reiter"', $seite['text'], 'Das bekannte Gerät kommt herein');
    // Ein falsches Passwort wird bei ihm geprüft und zählt; nach 5 ist diese IP gebremst wie bisher.
    $app->keksSetzen('bekannt', 'nb_a', '');
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        enthaelt('Das Passwort stimmt nicht', $app->schicken('bekannt', '/admin', ['aktion' => 'login', 'passwort' => 'falsch-' . $i])['text'], 'Bekannt: falsch ' . ($i + 1));
    }
    enthaelt(GB_GEBREMST, $app->schicken('bekannt', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort])['text'], 'Bekannt: je IP gebremst wie bisher');

    // Der Verlauf der Technik zeigt das Anspringen.
    $verlauf = $nb->technikVerlauf();
    gleich('gesamtbremse_admin', $verlauf[0]['was'] ?? '', 'Im Verlauf der Technik');
    $app->ip = '192.0.2.31';
    enthaelt(GB_GEBREMST, $app->schicken('neu2', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort])['text'], 'Ein weiteres neues Gerät wartet auch');
});

test('Seiten: die Technik hat ihre eigene Gesamtbremse und eigene bekannte Geräte; der Verlauf zeigt das Anspringen', function (): void {
    $cgi = gbCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    file_put_contents($app->ordner . '/env', 'TECHNIK_PASSWORT=' . GB_TECHNIK_PASSWORT . "\n", FILE_APPEND);
    $app->ip = '192.0.2.40';
    $app->anmelden('leitung'); // als Leitung bekannt, nicht als Technik
    $angemeldet = $app->schicken('technik', '/technik', ['aktion' => 'login', 'passwort' => GB_TECHNIK_PASSWORT]);
    enthaelt('<h2>Datensicherung herunterladen</h2>', $angemeldet['text'], 'Technik angemeldet');
    $app->keksSetzen('technik', 'nb_t', '');
    $nb = $app->nb();
    gbVieleIps($nb, 'technik', Notbetreuung::GESAMT_VERSUCHE, time());

    $app->ip = '192.0.2.41';
    $seite = $app->schicken('leitung', '/technik', ['aktion' => 'login', 'passwort' => GB_TECHNIK_PASSWORT]);
    enthaelt(GB_GEBREMST, $seite['text'], 'Das Gerät der Leitung ist für die Technik unbekannt');
    $seite = $app->schicken('technik', '/technik', ['aktion' => 'login', 'passwort' => GB_TECHNIK_PASSWORT]);
    enthaelt('<h2>Datensicherung herunterladen</h2>', $seite['text'], 'Das bekannte Gerät der Technik kommt herein');
    enthaelt('Anmeldung der Technik gebremst: ' . Notbetreuung::GESAMT_VERSUCHE . ' falsche Passwörter in ' . Notbetreuung::BREMSE_MINUTEN . ' Minuten, neue Geräte warten', $seite['text'], 'Der Verlauf zeigt das Anspringen');
    enthaeltNicht('198.51.', $seite['text'], 'Ohne IP');
    // Die Leitung ist von der Gesamtbremse der Technik frei, auch auf einem neuen Gerät.
    $app->anmelden('leitung-neu');
});
