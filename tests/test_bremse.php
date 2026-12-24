<?php
// Bremse bei Anmeldung, Tages-Link und Kommentaren.
//
// - Keine Grenze für alle zusammen unterhalb der Gesamtbremse: Fehlversuche fremder
//   IPs bremsen niemanden sonst (Leitung, Technik, Eltern-Passwort, Namens-Suche).
//   Die Gesamtbremse für Leitung und Technik (GESAMT_VERSUCHE) prüft
//   tests/test_gesamtbremse.php; die 40 Fehlversuche hier liegen darunter.
// - Je IP bleibt es bei BREMSE_VERSUCHE (5) in BREMSE_MINUTEN (15).
// - Tages-Link: je IP LINK_VERSUCHE (30) falsche Links in 15 Minuten.
// - Kommentare: KOMMENTARE_JE_TAG (300) zählt nur sichtbare; die Leitung ist
//   ausgenommen; Eltern höchstens KOMMENTARE_JE_IP (20) je IP in 15 Minuten.
// - Kein neuer Stand der Datenbank.
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher
// oder in einem Wegwerf-Ordner. IPs nur aus den Bereichen für Dokumentation.

declare(strict_types=1);

/** Die Hilfen der Seitentests erst beim Lauf laden (wie test_namen.php): test_seiten.php kommt im Alphabet später. */
function bremseCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

/** Die vier Stellen mit Passwort oder Namen. */
const BREMSE_ARTEN = ['admin', 'technik', 'eltern', 'kind'];
const BREMSE_TECHNIK_PASSWORT = 'erfunden-technik-bremse';
const BREMSE_ELTERN_PASSWORT = 'kastanie';
const BREMSE_LISTE = "## Eulen (U3)\n- Ahorn\n- Birke\n\n## Igel (U3)\n- Erle\n\n## Füchse (Ü3)\n- Buche\n- Dill\n";

/** Acht fremde IPs mit je BREMSE_VERSUCHE Fehlversuchen = 40 je Art. */
function bremseAchtFremde(Notbetreuung $nb, string $art, int $zeit): void
{
    for ($a = 1; $a <= 8; $a++) {
        for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
            $nb->fehlversuch($art, '198.51.100.' . $a, $zeit);
        }
    }
}

/** Ein Kommentar darf nicht gehen; die Ablehnung duzt und hat keine Fachwörter. */
function bremseAbgelehnt(callable $schreiben, string $erwartet, string $was): void
{
    $meldung = wirft($schreiben, $was);
    gleich($erwartet, $meldung, $was);
    foreach (['IP', 'Limit', 'Sie ', 'Ihr'] as $wort) {
        wahr(strpos($meldung, $wort) === false, $was . ': kein ' . $wort);
    }
}

const BREMSE_TAG_VOLL = 'Für diesen Tag gibt es schon sehr viele Kommentare. Sprich bitte die Leitung an.';
const BREMSE_IP_VOLL = 'Du hast gerade sehr viele Kommentare geschrieben. Warte bitte eine Viertelstunde, dann geht es wieder.';

// ------------------------------------------------------------ Anmeldung

test('Keine Grenze für alle: 40 Fehlversuche von acht fremden IPs bremsen eine neunte IP an keiner der vier Stellen', function (): void {
    $nb = neueApp();
    $zeit = 1_800_000_000;
    foreach (BREMSE_ARTEN as $art) {
        bremseAchtFremde($nb, $art, $zeit);
        wahr(!$nb->gebremst($art, '192.0.2.9', $zeit + 1), $art . ': die neunte IP ist nicht gebremst');
        wahr($nb->gebremst($art, '198.51.100.3', $zeit + 1), $art . ': eine der acht ist gebremst');
    }
    // Auch 1000 Fehlversuche von 200 IPs, keine davon an der Grenze: niemand ist gebremst.
    for ($a = 1; $a <= 200; $a++) {
        for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE - 1; $i++) {
            $nb->fehlversuch('admin', '203.0.113.' . $a, $zeit + 2);
        }
    }
    wahr(!$nb->gebremst('admin', '192.0.2.9', $zeit + 3), '800 Fehlversuche anderer: die neunte IP nicht gebremst');
});

test('Je IP: nach 5 Fehlversuchen an jeder der vier Stellen 15 Minuten Pause, dann wieder frei', function (): void {
    $nb = neueApp();
    $zeit = 1_800_000_000;
    gleich(5, Notbetreuung::BREMSE_VERSUCHE, 'Die Zahl bleibt 5');
    gleich(15, Notbetreuung::BREMSE_MINUTEN, 'Die Minuten bleiben 15');
    foreach (BREMSE_ARTEN as $art) {
        $ip = '192.0.2.' . (20 + array_search($art, BREMSE_ARTEN, true));
        for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE - 1; $i++) {
            $nb->fehlversuch($art, $ip, $zeit);
        }
        wahr(!$nb->gebremst($art, $ip, $zeit + 1), $art . ': 4 Fehlversuche noch nicht');
        $nb->fehlversuch($art, $ip, $zeit);
        wahr($nb->gebremst($art, $ip, $zeit + 1), $art . ': nach dem 5. gebremst');
        wahr($nb->gebremst($art, $ip, $zeit + Notbetreuung::BREMSE_MINUTEN * 60 - 1), $art . ': kurz vor 15 Minuten noch gebremst');
        wahr(!$nb->gebremst($art, $ip, $zeit + Notbetreuung::BREMSE_MINUTEN * 60), $art . ': nach 15 Minuten wieder frei');
        wahr(!$nb->gebremst($art, '192.0.2.99', $zeit + 1), $art . ': eine andere IP nicht gebremst');
    }
});

test('Seiten: 40 Fehlversuche von acht fremden IPs; eine neunte IP meldet sich als Leitung und Technik an, gibt das Eltern-Passwort ein und findet ein Kind', function (): void {
    $cgi = bremseCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    file_put_contents($app->ordner . '/env', 'TECHNIK_PASSWORT=' . BREMSE_TECHNIK_PASSWORT . "\n", FILE_APPEND);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => BREMSE_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'U3', 'plaetze' => '2']);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'eltern_passwort', 'seite' => 'einstellungen', 'an' => '1', 'passwort' => BREMSE_ELTERN_PASSWORT]);
    $nb = $app->nb();
    $igel = 0;
    foreach ($nb->gruppen() as $gruppe) {
        if ((string) $gruppe['name'] === 'Igel') {
            $igel = (int) $gruppe['id'];
        }
    }
    wahr($igel > 0, 'Gruppe Igel');

    // Acht fremde IPs, je 5 Fehlversuche an jeder Stelle (Uhr wie in der App: time()).
    foreach (BREMSE_ARTEN as $art) {
        bremseAchtFremde($nb, $art, time());
    }
    // Eine der acht ist über die Seiten an allen vier Stellen gebremst, auch mit dem richtigen Passwort oder Namen.
    $app->ip = '198.51.100.4';
    enthaelt('Zu viele Versuche', $app->schicken('g1', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort])['text'], 'Leitung: gebremst');
    enthaelt('Zu viele Versuche', $app->schicken('g1', '/technik', ['aktion' => 'login', 'passwort' => BREMSE_TECHNIK_PASSWORT])['text'], 'Technik: gebremst');
    enthaelt('Zu viele Versuche', $app->schicken('g2', '/', ['passwort' => BREMSE_ELTERN_PASSWORT])['text'], 'Eltern-Passwort: gebremst');

    // Die neunte IP.
    $app->ip = '192.0.2.9';
    $seite = $app->schicken('n', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort]);
    enthaelt('class="reiter"', $seite['text'], 'Leitung angemeldet');
    $seite = $app->schicken('n', '/technik', ['aktion' => 'login', 'passwort' => BREMSE_TECHNIK_PASSWORT]);
    enthaelt('<h2>Datensicherung herunterladen</h2>', $seite['text'], 'Technik angemeldet');
    $seite = $app->schicken('n', '/', ['passwort' => BREMSE_ELTERN_PASSWORT]);
    enthaeltNicht('name="passwort"', $seite['text'], 'Eltern-Passwort angenommen');
    $seite = $app->schicken('n', '/?tag=' . $datum, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => 'Erle', 'gruppe_id' => (string) $igel]);
    enthaelt('Gefunden: Erle', $seite['text'], 'Kind per Namen gefunden');

    // Die gebremste IP findet das Kind auch mit dem richtigen Namen nicht.
    $app->ip = '198.51.100.4';
    $nb->versucheLoeschen('eltern', '198.51.100.4'); // nur, damit sie bis zur Namens-Suche kommt
    $app->schicken('g3', '/', ['passwort' => BREMSE_ELTERN_PASSWORT]);
    $seite = $app->schicken('g3', '/?tag=' . $datum, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => 'Erle', 'gruppe_id' => (string) $igel]);
    enthaelt('Zu viele Versuche. Versuch es bitte in einer Viertelstunde noch einmal.', $seite['text'], 'Namens-Suche: gebremst');
    enthaeltNicht('Gefunden: Erle', $seite['text']);
});

// ------------------------------------------------------------ Tages-Link

test('Tages-Link: nach 30 falschen Links sind weitere falsche gebremst; eine andere IP kommt hinein; nach 15 Minuten wieder frei', function (): void {
    $nb = neueApp();
    $zeit = 1_800_000_000;
    gleich(30, Notbetreuung::LINK_VERSUCHE, 'Die Zahl ist 30');
    for ($i = 0; $i < Notbetreuung::LINK_VERSUCHE - 1; $i++) {
        $nb->fehlversuch(Notbetreuung::LINK_ART, '203.0.113.30', $zeit);
    }
    wahr(!$nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.30', $zeit + 1), '29: noch nicht gebremst');
    $nb->fehlversuch(Notbetreuung::LINK_ART, '203.0.113.30', $zeit);
    wahr($nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.30', $zeit + 1), '30: gebremst');
    wahr(!$nb->gebremst(Notbetreuung::LINK_ART, '192.0.2.31', $zeit + 1), 'eine andere IP nicht');
    wahr($nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.30', $zeit + Notbetreuung::BREMSE_MINUTEN * 60 - 1), 'kurz vor 15 Minuten noch gebremst');
    wahr(!$nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.30', $zeit + Notbetreuung::BREMSE_MINUTEN * 60), 'nach 15 Minuten wieder frei');
    // Die 30 gilt nur für den Link, nicht für die Passwörter.
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        $nb->fehlversuch('eltern', '203.0.113.31', $zeit);
    }
    wahr($nb->gebremst('eltern', '203.0.113.31', $zeit + 1), 'Eltern-Passwort: weiter nach 5');
});

test('Seiten: Tages-Link nach 30 falschen Links einer IP: falsche gebremst (freundlich, per du), der richtige kommt weiter durch; nach 300 auch er nicht; eine andere IP kommt hinein', function (): void {
    $cgi = bremseCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->mitZugang = false;
    $link = $app->link();
    $app->ip = '203.0.113.40';
    for ($i = 0; $i < Notbetreuung::LINK_VERSUCHE - 1; $i++) {
        $falsch = $app->anfrage('a', 'GET', '/l/' . Notbetreuung::linkAnzeige(Notbetreuung::linkErzeugen()));
        enthaelt(Ansicht::ABGELAUFEN_SATZ, $falsch['text'], 'Falscher Link ' . ($i + 1));
    }
    gleich(303, $app->anfrage('a', 'GET', $link)['status'], 'Nach 29 falschen öffnet der richtige Link');
    $app->anfrage('b', 'GET', '/l/' . Notbetreuung::linkAnzeige(Notbetreuung::linkErzeugen()));
    $gebremst = $app->anfrage('c', 'GET', '/l/' . Notbetreuung::linkAnzeige(Notbetreuung::linkErzeugen()));
    gleich(429, $gebremst['status'], 'Nach 30 falschen bekommt ein falscher Link von dieser IP 429');
    enthaelt('Zu viele Versuche. Bitte warte ein paar Minuten.', $gebremst['text']);
    enthaeltNicht('IP', strip_tags($gebremst['text']), 'Kein Fachwort');
    gleich(303, $app->anfrage('c2', 'GET', $link)['status'], 'Der richtige Link kommt trotz Bremse durch (alte Links im Kita-WLAN)');
    // Bis LINK_SPERRE falsche (31 sind es schon: auch gebremste zählen): dann wartet auch der richtige.
    $nb = $app->nb();
    for ($i = Notbetreuung::LINK_VERSUCHE + 1; $i < Notbetreuung::LINK_SPERRE; $i++) {
        $nb->fehlversuch(Notbetreuung::LINK_ART, '203.0.113.40', time());
    }
    gleich(429, $app->anfrage('e', 'GET', $link)['status'], 'Nach ' . Notbetreuung::LINK_SPERRE . ' falschen wartet auch der richtige');
    $app->ip = '192.0.2.41';
    gleich(303, $app->anfrage('d', 'GET', $link)['status'], 'Eine andere IP kommt hinein');
});

// ------------------------------------------------------------ Kommentare

test('Kommentare: 300 an einem Tag, einige gelöscht: es geht wieder; 300 sichtbare: Eltern nicht, die Leitung schon', function (): void {
    $nb = neueApp();
    $datum = '2026-12-02';
    $jetzt = zeit('2026-12-02 07:30');
    gleich(300, Notbetreuung::KOMMENTARE_JE_TAG, 'Die Zahl bleibt 300');
    $ids = [];
    for ($i = 0; $i < Notbetreuung::KOMMENTARE_JE_TAG; $i++) {
        $ids[] = $nb->kommentarAnlegen($datum, 'Leitung', 'Hinweis ' . $i, $jetzt->modify('-' . ($i + 20) . ' minutes'));
    }
    bremseAbgelehnt(static function () use ($nb, $datum, $jetzt): void {
        $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Danke!', $jetzt, '192.0.2.50');
    }, BREMSE_TAG_VOLL, '300 sichtbare: Eltern nicht');
    wahr($nb->kommentarAnlegen($datum, 'Leitung', 'Die Leitung schreibt weiter.', $jetzt) > 0, '300 sichtbare: die Leitung schon');
    gleich(301, count($nb->kommentare($datum)));

    foreach (array_slice($ids, 0, 5) as $id) {
        $nb->kommentarLoeschen($id);
    }
    // 296 sichtbar (300 + 1 der Leitung - 5): die Eltern schreiben wieder, bis 300 sichtbar sind.
    for ($i = 0; $i < 4; $i++) {
        $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Wieder da ' . $i, $jetzt, '192.0.2.51');
    }
    gleich(300, count($nb->kommentare($datum)));
    bremseAbgelehnt(static function () use ($nb, $datum, $jetzt): void {
        $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Einer zu viel', $jetzt, '192.0.2.52');
    }, BREMSE_TAG_VOLL, 'Wieder 300 sichtbare');
    // Ein anderer Tag ist davon frei.
    wahr($nb->kommentarAnlegen('2026-12-03', 'Eltern von E01', 'Morgen', $jetzt, '192.0.2.50') > 0, 'Anderer Tag');
});

test('Kommentare: der 21. einer IP in 15 Minuten wird abgelehnt; andere IP und Leitung schreiben weiter; nach 15 Minuten geht es wieder', function (): void {
    $nb = neueApp();
    $datum = '2026-12-02';
    $start = zeit('2026-12-02 07:30');
    gleich(20, Notbetreuung::KOMMENTARE_JE_IP, 'Die Zahl ist 20');
    for ($i = 0; $i < Notbetreuung::KOMMENTARE_JE_IP; $i++) {
        $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Nr. ' . $i, $start->modify('+' . ($i * 30) . ' seconds'), '203.0.113.60');
    }
    $danach = $start->modify('+10 minutes');
    bremseAbgelehnt(static function () use ($nb, $datum, $danach): void {
        $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Nr. 21', $danach, '203.0.113.60');
    }, BREMSE_IP_VOLL, 'Der 21. dieser IP');
    // Auch an einem anderen Tag nicht: gezählt wird je IP, nicht je Tag.
    bremseAbgelehnt(static function () use ($nb, $danach): void {
        $nb->kommentarAnlegen('2026-12-03', 'Eltern von E01', 'Nr. 21', $danach, '203.0.113.60');
    }, BREMSE_IP_VOLL, 'Der 21. dieser IP für einen anderen Tag');
    wahr($nb->kommentarAnlegen($datum, 'Eltern von I01', 'Andere IP', $danach, '203.0.113.61') > 0, 'Eine andere IP schreibt');
    wahr($nb->kommentarAnlegen($datum, 'Leitung', 'Leitung', $danach) > 0, 'Die Leitung schreibt');
    // IPv6 in anderer Schreibweise ist dieselbe IP.
    for ($i = 0; $i < Notbetreuung::KOMMENTARE_JE_IP; $i++) {
        $nb->kommentarAnlegen($datum, 'Eltern von F01', 'v6 ' . $i, $danach, '2001:db8::7');
    }
    bremseAbgelehnt(static function () use ($nb, $datum, $danach): void {
        $nb->kommentarAnlegen($datum, 'Eltern von F01', 'v6 zu viel', $danach, '2001:0db8:0000:0000:0000:0000:0000:0007');
    }, BREMSE_IP_VOLL, 'IPv6 lang geschrieben');

    // 15 Minuten nach dem ersten: der erste zählt nicht mehr.
    $spaeter = $start->modify('+' . Notbetreuung::BREMSE_MINUTEN . ' minutes');
    wahr($nb->kommentarAnlegen($datum, 'Eltern von E01', 'Wieder da', $spaeter, '203.0.113.60') > 0, 'Nach 15 Minuten geht es wieder');
});

test('Kommentare: gelöschte zählen für die Bremse je IP mit; ohne gültige IP zählen alle ohne IP zusammen, die Leitung bleibt frei', function (): void {
    $nb = neueApp();
    $datum = '2026-12-02';
    $jetzt = zeit('2026-12-02 07:30');
    for ($i = 0; $i < Notbetreuung::KOMMENTARE_JE_IP; $i++) {
        $nb->kommentarLoeschen($nb->kommentarAnlegen($datum, 'Eltern von E01', 'Nr. ' . $i, $jetzt, '198.51.100.70'));
    }
    gleich(0, count($nb->kommentare($datum)), 'Alle gelöscht');
    bremseAbgelehnt(static function () use ($nb, $datum, $jetzt): void {
        $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Noch einer', $jetzt, '198.51.100.70');
    }, BREMSE_IP_VOLL, 'Gelöschte zählen für die Bremse je IP');

    // Ohne IP (leer oder ungültig): ein gemeinsamer Zähler, die kleinere, sichere Lösung.
    for ($i = 0; $i < Notbetreuung::KOMMENTARE_JE_IP; $i++) {
        $nb->kommentarAnlegen($datum, 'Eltern von I01', 'Ohne ' . $i, $jetzt, $i % 2 === 0 ? '' : 'keine-ip');
    }
    bremseAbgelehnt(static function () use ($nb, $datum, $jetzt): void {
        $nb->kommentarAnlegen($datum, 'Eltern von I01', 'Ohne zu viel', $jetzt, '');
    }, BREMSE_IP_VOLL, 'Ohne IP: gemeinsam gebremst');
    wahr($nb->kommentarAnlegen($datum, 'Leitung', 'Die Leitung schreibt', $jetzt) > 0, 'Die Leitung bleibt frei');
    wahr($nb->kommentarAnlegen($datum, 'Eltern von F01', 'Mit IP', $jetzt, '198.51.100.71') > 0, 'Eltern mit IP bleiben frei');
});

test('Seiten: der 21. Kommentar einer IP wird freundlich abgelehnt; eine andere IP und die Leitung schreiben weiter', function (): void {
    $cgi = bremseCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => BREMSE_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'U3', 'plaetze' => '2']);
    $nb = $app->nb();
    $kind = (int) $nb->kinder()[0]['id'];
    $jetzt = nb_jetzt();
    for ($i = 0; $i < Notbetreuung::KOMMENTARE_JE_IP - 1; $i++) {
        $nb->kommentarAnlegen($datum, 'Eltern von Ahorn', 'Nr. ' . $i, $jetzt, '203.0.113.80');
    }
    $app->ip = '203.0.113.80';
    $app->schicken('e', '/?tag=' . $datum, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $kind]]);
    $seite = $app->schicken('e', '/?tag=' . $datum, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Der zwanzigste.']);
    enthaelt('Dein Kommentar steht jetzt bei den Kommentaren', $seite['text'], 'Der 20. geht');
    $seite = $app->schicken('e', '/?tag=' . $datum, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Der einundzwanzigste.']);
    enthaelt(BREMSE_IP_VOLL, $seite['text'], 'Der 21. wird abgelehnt');
    gleich(1, substr_count($seite['text'], 'Der einundzwanzigste.'), 'Der Text steht nur in der Meldung zum Kopieren, nicht bei den Kommentaren');
    enthaelt('Das war dein Text: „Der einundzwanzigste.“', $seite['text']);

    $app->ip = '192.0.2.81';
    $app->schicken('f', '/?tag=' . $datum, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $kind]]);
    $seite = $app->schicken('f', '/?tag=' . $datum, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Von woanders.']);
    enthaelt('Dein Kommentar steht jetzt bei den Kommentaren', $seite['text'], 'Eine andere IP schreibt');

    $app->ip = '203.0.113.80';
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'kommentar', 'seite' => 'tag', 'datum' => $datum, 'text' => 'Leitung schreibt.']);
    enthaelt('Dein Kommentar steht jetzt bei den Kommentaren', $seite['text'], 'Die Leitung schreibt, auch von derselben IP');
});

// ------------------------------------------------------------ Datenbank

test('Stand der Datenbank 7 (dazu die Spalte der sicheren Plätze am Tag, die Tabelle der Angebote zum Tauschen und die Abholzeit am Tag), Tabellen kommentare und versuche wie bisher', function (): void {
    $nb = neueApp();
    gleich(7, $nb->datenbankStand(), 'Stand der Datenbank');
    $db = nb_db_oeffnen(':memory:');
    $spalten = static function (string $tabelle) use ($db): array {
        return array_map(static fn (array $z): string => (string) $z['name'], $db->query('PRAGMA table_info(' . $tabelle . ')')->fetchAll(PDO::FETCH_ASSOC));
    };
    gleich(['id', 'datum', 'von', 'text', 'zeit', 'geloescht', 'ip'], $spalten('kommentare'));
    gleich(['id', 'art', 'ip', 'zeit'], $spalten('versuche'));
});
