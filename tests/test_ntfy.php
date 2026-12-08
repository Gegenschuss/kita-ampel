<?php
// Mitteilung über Ntfy, wenn ein Tag auf Rot springt.
//
// - Rot, eingeschaltet, Server eingetragen: genau eine Nachricht mit genau dem
//   Text der Leitung an das Thema, einmal je Datum (nicht je Bereich).
// - Aus, kein Server, Gelb, freie Plätze: nichts.
// - Scheitert das Senden: Rot ist trotzdem geschaltet, die Leitung sieht
//   „nicht gesendet“, die Technik den Fehler (ohne Schlüssel).
// - Die Nachricht ist nur der Text: kein Kindername, kein Link, keine IP.
// - Der Zugangs-Schlüssel steht auf keiner Seite, nicht in der Datensicherung,
//   nicht im Verlauf.
// - Nur https://; den Server setzt nur die Technik, Ein / Aus und Text nur die
//   Leitung; ohne Anmeldung oder Formular-Schutz wird nichts gespeichert.
// - Die drei Sätze zum Senden: der neue Wortlaut steht da, der alte nirgends.
// - Ohne eigenen Server gilt ntfy.sh (Ntfy::SERVER_VORGABE): das Thema allein
//   richtet ein, gesendet wird an https://ntfy.sh, in der Datenbank steht kein
//   Server. Die Karte der Technik warnt vor einem kurzen Thema.
//
// Kein Test ruft einen echten Server auf: Notbetreuung::setzeNtfySender ersetzt
// das Senden, und durch die Seiten (php-cgi) wird nie ausgelöst und keine
// Probe mit eingetragenem Server geschickt. Nur erfundene Namen und Werte
// (Gruppen Eulen, Igel, Füchse; Schlüssel tk_beispiel…), IPs nur aus den
// Bereichen für Dokumentation.

declare(strict_types=1);

/**
 * Klasse und Hilfen von test_seiten, test_technik und test_technik_aussehen
 * (SeitenApp, enthaelt, technikApp, aussehenMeldung …). Erst beim Laufen laden:
 * diese Datei kommt vor ihnen an die Reihe. Bei „php tests/run.php ntfy“ laufen
 * deren Tests nicht mit.
 */
function ntfyHilfen(): void
{
    if (!function_exists('aussehenMeldung')) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_technik_aussehen.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
}

/** php-cgi für die Seitentests, oder null (dann übersprungen, und das wird gesagt). */
function ntfyCgi(): ?string
{
    ntfyHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    return $cgi;
}

const NTFY_ADRESSE = 'https://ntfy.example.org';
const NTFY_THEMA = 'beispiel-kita_rot-7x3q';
const NTFY_SCHLUESSEL = 'tk_beispiel_erfunden_0815';

/** Ein Sender, der nur aufschreibt, was gesendet würde. */
final class NtfyMitschrift
{
    /** @var array<int,array{adresse:string,thema:string,schluessel:string,text:string}> */
    public array $gesendet = [];
    /** Wirft beim Senden, wenn gesetzt. */
    public ?Throwable $fehler = null;

    public function __invoke(string $adresse, string $thema, string $schluessel, string $text): void
    {
        $this->gesendet[] = ['adresse' => $adresse, 'thema' => $thema, 'schluessel' => $schluessel, 'text' => $text];
        if ($this->fehler !== null) {
            throw $this->fehler;
        }
    }
}

/** Eine App mit erfundenen Kindern, Mitschrift statt Senden, auf Wunsch mit Server, Schlüssel und eingeschaltet. */
function ntfyApp(bool $server = true, bool $an = true, ?NtfyMitschrift &$mit = null): Notbetreuung
{
    $nb = neueApp();
    $mit = new NtfyMitschrift();
    $nb->setzeNtfySender($mit);
    beispielKinder($nb, 4, 4, 6);
    if ($server) {
        $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, NTFY_SCHLUESSEL, false, zeit('2026-12-01 09:00'));
        if ($an) {
            $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, zeit('2026-12-01 09:01'));
        }
    }
    return $nb;
}

function ntfyAnsicht(Notbetreuung $nb, string $wann = '2026-12-02 07:30'): Ansicht
{
    return new Ansicht($nb, zeit($wann), str_repeat('a', 64));
}

function ntfyTechnikSeite(Notbetreuung $nb): string
{
    return ntfyAnsicht($nb)->technik(['fehler' => []], 'http://notbetreuung.test/', null);
}

// ------------------------------------------------------------ ohne Seiten

test('Rot, eingeschaltet, Server: genau eine Nachricht mit genau dem Text an das Thema; am selben Tag nicht noch einmal', function (): void {
    ntfyHilfen();
    $nb = ntfyApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt);
    gleich([['adresse' => NTFY_ADRESSE, 'thema' => NTFY_THEMA, 'schluessel' => NTFY_SCHLUESSEL, 'text' => 'Achtung! Ampel auf Rot. Checkt eure Mails!']], $mit->gesendet, 'Genau eine Nachricht');
    gleich('gesendet', $nb->ntfyStandAm('2026-12-02')['stand'] ?? null, 'Für den Tag gemerkt');
    // Der zweite Bereich am selben Tag: keine zweite Nachricht.
    $nb->ausloesen('2026-12-02', 'UE3', 3, $jetzt->modify('+5 minutes'));
    gleich(1, count($mit->gesendet), 'Ü3 am selben Tag sendet nicht noch einmal');
    // Zurücknehmen und neu auslösen am selben Tag: auch nicht.
    $nb->tagLoeschen((int) $nb->tag('2026-12-02', 'U3')['id']);
    $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt->modify('+10 minutes'));
    gleich(1, count($mit->gesendet), 'Neu ausgelöst am selben Tag: nicht noch einmal');
    // Ein anderer Tag: wieder eine Nachricht, mit dem geänderten Text.
    $nb->setzeNtfyLeitung(true, 'Rot! Schaut bitte in die Liste.', $jetzt);
    $nb->ausloesen('2026-12-03', 'U3', 3, $jetzt->modify('+15 minutes'));
    gleich(2, count($mit->gesendet), 'Ein anderer Tag sendet');
    gleich('Rot! Schaut bitte in die Liste.', $mit->gesendet[1]['text'], 'Genau der neue Text');
    // Ohne Schlüssel: der Sender bekommt einen leeren.
    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, '', true, $jetzt);
    $nb->ausloesen('2026-12-04', 'U3', 3, $jetzt->modify('+20 minutes'));
    gleich('', $mit->gesendet[2]['schluessel'], 'Ohne Schlüssel');
    // Die Meldung für die Leitung nach dem Auslösen und der Satz am Tag.
    enthaelt('Mitteilung über Ntfy: gesendet (07:00 Uhr).', ntfyAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null));
});

test('Aus, kein Server, Gelb, freie Plätze: es geht nichts raus', function (): void {
    ntfyHilfen();
    // Server da, aber ausgeschaltet.
    $nb = ntfyApp(true, false, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt);
    gleich([], $mit->gesendet, 'Ausgeschaltet');
    gleich(null, $nb->ntfyStandAm('2026-12-02'), 'Nichts gemerkt');
    // Eingeschaltet, dann der Server ausgetragen: aus.
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, $jetzt);
    $nb->setzeNtfyServer('', '', '', false, $jetzt);
    wahr(!$nb->ntfyAn() && !$nb->ntfySchluesselGesetzt(), 'Ausgetragen: aus und ohne Schlüssel');
    $nb->ausloesen('2026-12-03', 'U3', 3, $jetzt);
    gleich([], $mit->gesendet, 'Kein Server');

    // Kein Server, nie eingetragen.
    $nb = ntfyApp(false, false, $mit);
    $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt);
    gleich([], $mit->gesendet, 'Nie eingetragen');

    // Eingeschaltet: Gelb, ein freier Platz, Schritte der Eltern, Schließen senden nichts.
    $nb = ntfyApp(true, true, $mit);
    $nb->setzeGelb('2026-12-05', true, 'Vielleicht morgen', '2026-12-02');
    gleich([], $mit->gesendet, 'Gelb');
    gleich(null, $nb->ntfyBeiRot('2026-12-05', $jetzt), 'Gelb ist kein Rot');
    $tagId = $nb->ausloesen('2026-12-02', 'U3', 5, $jetzt);
    gleich(1, count($mit->gesendet), 'Rot: eine');
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $nb->schritt($tagId, $sicher[0], 'abgabe', 'eltern', $jetzt->modify('+1 minute'), '192.0.2.10');
    $nb->sperren($tagId, $jetzt->modify('+3 minutes'));
    gleich(1, count($mit->gesendet), 'Freier Platz, Schritte, Sperren: nichts mehr');
});

test('Senden scheitert: Rot ist geschaltet, die Leitung sieht „nicht gesendet“, die Technik den Fehler ohne Schlüssel', function (): void {
    ntfyHilfen();
    $nb = ntfyApp(true, true, $mit);
    $mit->fehler = new NtfyFehler('Server nicht erreichbar');
    $jetzt = zeit('2026-12-02 07:00');
    $tagId = $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt);
    wahr($tagId > 0 && $nb->ampel('2026-12-02') === 'rot', 'Rot ist geschaltet');
    gleich(3, count(mitPlatz($nb, $tagId)), 'Die sicheren Plätze sind vergeben');
    gleich('fehler', $nb->ntfyStandAm('2026-12-02')['stand'] ?? null);
    gleich(['zeit' => '2026-12-02 07:00:00', 'art' => 'Server nicht erreichbar'], $nb->ntfyLetzterFehler());

    $tag = ntfyAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null);
    enthaelt('Mitteilung über Ntfy: nicht gesendet (07:00 Uhr). Den Fehler sieht die Technik.', $tag, 'Die Leitung sieht es am Tag');
    enthaeltNicht('Server nicht erreichbar', $tag, 'Die Art des Fehlers steht bei der Technik');
    $technik = ntfyTechnikSeite($nb);
    enthaelt('Letzter Fehler beim Senden: 02.12.2026, 07:00 Uhr: Server nicht erreichbar.', $technik, 'Die Technik sieht den Fehler');

    // Ein anderer Fehler (nicht vom Senden selbst): eine allgemeine Art, nie seine Meldung.
    $mit->fehler = new RuntimeException('geheim ' . NTFY_SCHLUESSEL);
    $nb->ausloesen('2026-12-02', 'UE3', 3, $jetzt->modify('+5 minutes'));
    gleich(2, count($mit->gesendet), 'Nach einem Fehler versucht das nächste Auslösen am Tag es noch einmal');
    gleich('Fehler beim Senden', $nb->ntfyLetzterFehler()['art'] ?? null);
    enthaeltNicht(NTFY_SCHLUESSEL, ntfyTechnikSeite($nb), 'Kein Schlüssel im Fehler');
    enthaeltNicht(NTFY_SCHLUESSEL, $nb->einstellung('ntfy_fehler'));

    // Klappt es dann, steht „gesendet“, und danach geht nichts mehr raus.
    $mit->fehler = null;
    $nb->tagLoeschen((int) $nb->tag('2026-12-02', 'UE3')['id']);
    $nb->ausloesen('2026-12-02', 'UE3', 3, $jetzt->modify('+10 minutes'));
    gleich('gesendet', $nb->ntfyStandAm('2026-12-02')['stand'] ?? null);
    $nb->tagLoeschen((int) $nb->tag('2026-12-02', 'UE3')['id']);
    $nb->ausloesen('2026-12-02', 'UE3', 3, $jetzt->modify('+15 minutes'));
    gleich(3, count($mit->gesendet), 'Gesendet ist gesendet');

    // Probe der Technik mit Fehler: ein klarer Satz, Fehler gemerkt.
    $mit->fehler = new NtfyFehler('Server antwortet 403: Schlüssel fehlt oder stimmt nicht');
    $satz = wirft(static function () use ($nb, $jetzt): void {
        $nb->ntfyProbe($jetzt->modify('+20 minutes'));
    });
    gleich('Die Probe ist nicht gesendet: Server antwortet 403: Schlüssel fehlt oder stimmt nicht.', $satz);
});

test('Die Nachricht ist nur der Text: kein Kindername, kein Link, keine IP, auch wenn Kinder angemeldet sind', function (): void {
    ntfyHilfen();
    $nb = ntfyApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->setzeVergabe('losen', 60);
    // Der Link des Tages und Schritte der Eltern mit IP gibt es schon.
    $link = $nb->elternLink('2026-12-02', $jetzt);
    $nb->kommentarAnlegen('2026-12-02', 'Eltern von E01', 'Danke!', $jetzt, '198.51.100.7');
    $nb->ausloesen('2026-12-02', 'U3', 2, $jetzt, '2026-12-02 08:00');
    $nb->ausloesen('2026-12-03', 'UE3', 2, $jetzt, '2026-12-02 08:00');
    gleich(2, count($mit->gesendet));
    $namen = array_column($nb->kinder(), 'vorname');
    wahr(count($namen) === 14, 'Es gibt erfundene Kinder');
    foreach ($mit->gesendet as $n) {
        gleich(Ntfy::TEXT_VORGABE, $n['text'], 'Genau der Text');
        foreach ($namen as $name) {
            enthaeltNicht($name, $n['text'], 'Kein Kindername');
        }
        foreach (['Eulen', 'Igel', 'Füchse', $link, Notbetreuung::linkAnzeige($link), 'http', '://', '/l', '198.51.100', '2026', '02.12', 'U3', 'Ü3'] as $nicht) {
            enthaeltNicht($nicht, $n['text'], 'Nichts angehängt');
        }
        gleich(NTFY_THEMA, $n['thema'], 'Das Thema ist das eingetragene');
    }
    // Die Leitung kann keine Platzhalter nutzen: was sie schreibt, geht genau so raus.
    $nb->setzeNtfyLeitung(true, 'Rot am {datum} für {name}', $jetzt);
    $nb->ausloesen('2026-12-04', 'U3', 2, $jetzt, '2026-12-02 08:00');
    gleich('Rot am {datum} für {name}', $mit->gesendet[2]['text'], 'Keine Platzhalter');
});

test('Der Zugangs-Schlüssel steht auf keiner Seite, nicht in der Datensicherung, nicht im Verlauf', function (): void {
    ntfyHilfen();
    $nb = ntfyApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt);
    gleich(NTFY_SCHLUESSEL, $mit->gesendet[0]['schluessel'], 'Gesendet wird mit Schlüssel');
    $ansicht = ntfyAnsicht($nb);
    $seiten = [
        'technik' => ntfyTechnikSeite($nb),
        'einstellungen' => ntfyAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null),
        'tag' => ntfyAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null),
        'kinder' => ntfyAnsicht($nb)->adminKinder(null),
        'datenschutz' => $ansicht->datenschutz(),
    ];
    foreach ($seiten as $name => $html) {
        enthaeltNicht(NTFY_SCHLUESSEL, $html, 'Nicht auf ' . $name);
        enthaeltNicht('tk_beispiel', $html, 'Auch kein Teil davon auf ' . $name);
    }
    enthaelt('Zugangs-Schlüssel: ist eingetragen.', $seiten['technik'], 'Die Technik sieht nur, dass einer eingetragen ist');
    enthaelt('Zugangs-Schlüssel neu setzen (leer lassen = er bleibt)', $seiten['technik']);
    enthaelt('name="schluessel_entfernen"', $seiten['technik']);
    enthaeltNicht(NTFY_SCHLUESSEL, $nb->einstellung('technik_verlauf'), 'Nicht im Verlauf');
    enthaeltNicht(NTFY_SCHLUESSEL, $nb->einstellung('ntfy_gesendet'));

    // Die Datensicherung: ohne Schlüssel; Server, Thema, Text und Ein / Aus bleiben.
    $ordner = sys_get_temp_dir() . '/nb-ntfy-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    $datei = $ordner . '/sicherung.sqlite';
    try {
        $nb->sicherungSchreiben($datei);
        $roh = (string) file_get_contents($datei);
        wahr(strpos($roh, NTFY_SCHLUESSEL) === false && strpos($roh, 'tk_beispiel') === false, 'Nicht in der Datei der Sicherung');
        $kopie = new Notbetreuung(nb_db_oeffnen($datei));
        wahr(!$kopie->ntfySchluesselGesetzt(), 'In der Kopie kein Schlüssel');
        gleich([NTFY_ADRESSE, NTFY_THEMA, true], [$kopie->ntfyAdresse(), $kopie->ntfyThema(), $kopie->ntfyAn()], 'Der Rest bleibt');
        $kopie = null;
        gleich(NTFY_SCHLUESSEL, $nb->einstellung('ntfy_schluessel'), 'Im Original bleibt er');
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $rest) {
            unlink($rest);
        }
        rmdir($ordner);
    }
});

test('Prüfungen: nur https://, Thema aus Buchstaben, Ziffern, - und _, Text nicht leer und höchstens 200 Zeichen; abgelehnt wird nichts gespeichert', function (): void {
    ntfyHilfen();
    $nb = ntfyApp(false, false, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    foreach (['http://ntfy.example.org', 'ntfy.example.org', 'ftp://ntfy.example.org', 'https://', 'https://nutzer:pw@ntfy.example.org',
        'https://ntfy.example.org/?x=1', 'https://ntfy.example.org/#a', 'https://ntfy example.org', 'javascript:alert(1)'] as $falsch) {
        enthaelt('https://', wirft(static function () use ($nb, $falsch, $jetzt): void {
            $nb->setzeNtfyServer($falsch, NTFY_THEMA, '', false, $jetzt);
        }, $falsch), 'Klarer Satz: ' . $falsch);
    }
    enthaelt('zu lang', wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeNtfyServer('https://' . str_repeat('a', Ntfy::ADRESSE_MAX) . '.org', NTFY_THEMA, '', false, $jetzt);
    }), 'Zu lange Adresse');
    gleich('Die Adresse des Servers muss mit https:// beginnen, zum Beispiel https://ntfy.example.org.', wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeNtfyServer('http://ntfy.example.org', NTFY_THEMA, '', false, $jetzt);
    }));
    foreach (['', 'mit leer', 'ümlaut', 'a/b', 'a.b', str_repeat('a', Ntfy::THEMA_MAX + 1)] as $falsch) {
        wirft(static function () use ($nb, $falsch, $jetzt): void {
            $nb->setzeNtfyServer(NTFY_ADRESSE, $falsch, '', false, $jetzt);
        }, 'Thema ' . $falsch);
    }
    $meldung = wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, "tk_beispiel mit leer", false, $jetzt);
    });
    enthaeltNicht('tk_beispiel', $meldung, 'Die Meldung nennt den Schlüssel nicht');
    gleich('', $nb->einstellung('ntfy_adresse') . $nb->ntfyThema() . $nb->einstellung('ntfy_schluessel') . $nb->einstellung('technik_verlauf'), 'Nichts gespeichert');
    // Ohne Server kann die Leitung nichts einschalten.
    wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, $jetzt);
    }, 'Leitung ohne Server');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->ntfyProbe($jetzt);
    }, 'Probe ohne Server');
    gleich([], $mit->gesendet);

    // Gültig: Port und Pfad erlaubt, Schrägstrich am Ende fällt weg.
    $nb->setzeNtfyServer(' https://ntfy.example.org:8443/mitteilung/ ', 'Kita_rot-1', '', false, $jetzt);
    gleich('https://ntfy.example.org:8443/mitteilung', $nb->ntfyAdresse());
    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, '', false, $jetzt);
    gleich(NTFY_ADRESSE, $nb->ntfyAdresse());
    // Der Text: leer, zu lang, Zeilen werden eine Zeile.
    wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeNtfyLeitung(true, "  \n ", $jetzt);
    }, 'leer');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeNtfyLeitung(true, str_repeat('ä', Ntfy::TEXT_MAX + 1), $jetzt);
    }, 'zu lang');
    wahr(!$nb->ntfyAn(), 'Abgelehnt: nicht eingeschaltet');
    $nb->setzeNtfyLeitung(true, str_repeat('ä', Ntfy::TEXT_MAX), $jetzt);
    $nb->setzeNtfyLeitung(true, "Rot!\nBitte\tschauen.", $jetzt);
    gleich('Rot! Bitte schauen.', $nb->ntfyText(), 'Reiner Text in einer Zeile');
    gleich('Achtung! Ampel auf Rot. Checkt eure Mails!', Ntfy::TEXT_VORGABE, 'Die Vorgabe');
    gleich(5, Ntfy::SEKUNDEN, 'Gewartet wird höchstens wenige Sekunden');
});

test('Verlauf: Server, Schlüssel und Probe der Technik, Ein / Aus und Text der Leitung, ohne Schlüssel und Text', function (): void {
    ntfyHilfen();
    $nb = ntfyApp(false, false, $mit);
    $t = zeit('2026-12-02 10:00');
    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, NTFY_SCHLUESSEL, false, $t);
    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, '', false, $t->modify('+1 minute')); // nichts geändert
    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, '', true, $t->modify('+2 minutes'));
    $nb->setzeNtfyLeitung(true, 'Ein erfundener Text', $t->modify('+3 minutes'));
    $nb->setzeNtfyLeitung(false, 'Ein erfundener Text', $t->modify('+4 minutes'));
    $nb->ntfyProbe($t->modify('+5 minutes'));
    $nb->setzeNtfyServer('', '', '', false, $t->modify('+6 minutes'));
    gleich(
        ['ntfy_entfernt', 'ntfy_probe', 'ntfy_aus', 'ntfy_text', 'ntfy_an', 'ntfy_schluessel_entfernt', 'ntfy_schluessel_gesetzt', 'ntfy_server'],
        array_column($nb->technikVerlauf(), 'was')
    );
    gleich(1, count($mit->gesendet), 'Die Probe sendet einmal, auch ausgeschaltet');
    gleich('Ein erfundener Text', $mit->gesendet[0]['text'], 'Die Probe nimmt den Text der Leitung');
    $einst = ntfyAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null);
    foreach ([
        '10:00 Uhr</span> <span class="was">Ntfy: Server oder Thema eingetragen durch die Technik',
        '10:00 Uhr</span> <span class="was">Ntfy: Zugangs-Schlüssel gesetzt durch die Technik',
        '10:02 Uhr</span> <span class="was">Ntfy: Zugangs-Schlüssel entfernt durch die Technik',
        '10:03 Uhr</span> <span class="was">Ntfy eingeschaltet durch die Leitung',
        '10:03 Uhr</span> <span class="was">Ntfy: Text geändert durch die Leitung',
        '10:04 Uhr</span> <span class="was">Ntfy ausgeschaltet durch die Leitung',
        '10:05 Uhr</span> <span class="was">Ntfy: Probe gesendet durch die Technik',
        '10:06 Uhr</span> <span class="was">Ntfy: Server ausgetragen durch die Technik',
    ] as $zeile) {
        enthaelt($zeile, $einst, 'Die Leitung sieht es');
    }
    foreach ([NTFY_SCHLUESSEL, 'Ein erfundener Text', 'ntfy.example.org', NTFY_THEMA] as $nicht) {
        enthaeltNicht($nicht, $nb->einstellung('technik_verlauf'), 'Nicht im Verlauf: ' . $nicht);
    }
});

test('Die Karte „Ntfy senden“ der Leitung steht nur mit Server da, mit Vorgabe und dem Satz zu Namen', function (): void {
    ntfyHilfen();
    $ohne = ntfyAnsicht(ntfyApp(false, false))->adminEinstellungen('http://notbetreuung.test/', null);
    enthaeltNicht('Ntfy senden', $ohne, 'Ohne Server keine Karte');
    $nb = ntfyApp(true, false);
    $einst = ntfyAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null);
    enthaelt('<h2>Ntfy senden</h2>', $einst);
    enthaelt('value="Achtung! Ampel auf Rot. Checkt eure Mails!"', $einst, 'Vorgabe im Feld');
    enthaelt('maxlength="200"', $einst);
    enthaelt('Schreib bitte keine Namen hinein', $einst, 'Der Satz unter dem Feld');
    enthaelt('Zurzeit <strong>ausgeschaltet</strong>', $einst);
    foreach (['ntfy.example.org', NTFY_THEMA, 'name="adresse"', 'name="schluessel"'] as $nicht) {
        enthaeltNicht($nicht, $einst, 'Die Leitung sieht Server, Thema und Schlüssel nicht');
    }
    $nb->setzeNtfyLeitung(true, 'Rot <b>& "so"</b>', zeit('2026-12-02 10:00'));
    $einst = ntfyAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null);
    enthaelt('value="Rot &lt;b&gt;&amp; &quot;so&quot;&lt;/b&gt;"', $einst, 'Maskiert');
    enthaelt('Zurzeit <strong>eingeschaltet</strong>', $einst);
});

test('Die Datenbank bekommt keinen neuen Aufbau: Ntfy sind Zeilen bei den Einstellungen', function (): void {
    ntfyHilfen();
    $nb = neueApp();
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $schema = static function () use ($db): array {
        return $db->query('SELECT type, name, sql FROM sqlite_master ORDER BY type, name')->fetchAll(PDO::FETCH_ASSOC);
    };
    $vorher = $schema();
    $stand = $nb->datenbankStand();
    $mit = new NtfyMitschrift();
    $nb->setzeNtfySender($mit);
    beispielKinder($nb, 2, 2, 2);
    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, NTFY_SCHLUESSEL, false, zeit('2026-12-02 07:00'));
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, zeit('2026-12-02 07:00'));
    $nb->ausloesen('2026-12-02', 'U3', 2, zeit('2026-12-02 07:00'));
    $nb->ntfyProbe(zeit('2026-12-02 07:01'));
    gleich($vorher, $schema(), 'Aufbau unverändert');
    gleich($stand, $nb->datenbankStand(), 'Stand der Datenbank unverändert');
});

test('Die drei Sätze zum Senden: der neue Wortlaut steht da, der alte nirgends', function (): void {
    ntfyHilfen();
    // Bei Rot geht auch eine Mail an die Verteiler: die Sätze nennen sie.
    $neu1 = 'Es gibt keine Konten, und deine E-Mail-Adresse kennt die Seite nicht. Dir persönlich schreibt sie nie. '
        . 'Springt die Ampel auf Rot, kann die App eine Mail mit dem Link des Tages an den Verteiler der Eltern schicken; sie kennt dafür nur die Adresse des Verteilers. '
        . 'Bei Rot kann die Seite außerdem eine kurze Mitteilung über Ntfy senden, wenn die Leitung das eingeschaltet hat.';
    $neu2 = 'Niemand rückt von selbst nach: die Seite meldet sich nicht, wenn ein Platz frei wird, und ein Kind bekäme sonst einen Platz, ohne dass seine Eltern es merken.';
    $neu3 = 'Beim Programmieren der App hat eine KI geholfen. Die App selbst nutzt keine KI. Nach außen schickt sie nur zweierlei: bei Rot eine kurze Mitteilung über Ntfy, wenn die Leitung das eingeschaltet hat, und eine Mail mit dem Link des Tages an die Verteiler der Kita, wenn die Leitung sie eingetragen hat. Darin stehen nur der Text der Leitung und der Link, nichts von dem, was du hier eingibst. An einen KI-Anbieter geht nichts.';
    $alt = [
        'Es gibt keine Konten und keine E-Mail-Adressen, und die Seite verschickt nichts.',
        'Niemand rückt von selbst nach: die Seite verschickt nichts',
        'Die App selbst nutzt keine KI und schickt nichts nach außen',
        'schickt nichts nach außen',
        'die Seite verschickt nichts,',
        // Bis zur Mail an die Verteiler (stimmt nicht mehr, seit die Leitung sie schicken kann)
        'Es gibt keine Konten und keine E-Mail-Adressen.',
        'Die Seite verschickt nichts an dich.',
        'Nach außen schickt sie nur eines',
        'Darin steht nur ein fester Text der Leitung',
        // Bis die Mail bei Rot von selbst rausging (vorher nur auf Knopfdruck der Leitung)
        'Von selbst schreibt sie dir nichts.',
        'Die Leitung kann von hier aus eine Mail',
        'wenn die Leitung sie abschickt',
        'aber nur auf ihren Knopfdruck, nie von selbst',
        // Der Satz bis zur Vorbereitung des Uploads (klang, als hätte die KI nur am Rand mitgemacht)
        'Die KI hat nur beim Programmieren geholfen.',
    ];
    $nb = ntfyApp(false, false);
    $faq = new ReflectionMethod(Ansicht::class, 'faq');
    $fragen = $faq->invoke(ntfyAnsicht($nb), false, ['' => 'losen']);
    // Der Wortlaut ohne Tags: „Ntfy“ ist ein Link zur Seite von ntfy.
    enthaelt('Mitteilung über ' . linkNachAussen('https://ntfy.sh', 'Ntfy') . ' senden', $fragen, 'Eltern-Seite, Was merkt sich die Seite?: Link zu ntfy');
    $text = html_entity_decode(strip_tags($fragen), ENT_QUOTES, 'UTF-8');
    enthaelt('Was merkt sich die Seite?', $text);
    enthaelt('Was passiert nach der Vergabe?', $text);
    enthaelt($neu1, $text, 'Eltern-Seite, Was merkt sich die Seite?');
    enthaelt($neu2, $text, 'Eltern-Seite, Was passiert nach der Vergabe?');
    gleich($neu3, Ansicht::KI_SATZ, 'Datenschutz-Seite, die Zeile ganz unten');
    $datenschutz = html_entity_decode(strip_tags(ntfyAnsicht($nb)->datenschutz()), ENT_QUOTES, 'UTF-8');
    gleich(1, substr_count($datenschutz, $neu3), 'Der neue Satz steht einmal auf der Seite „Datenschutz“');
    // Der alte Wortlaut: in keiner Seite und nirgends im Code der App.
    $code = '';
    foreach (glob(nb_wurzel() . '/src/*.php') ?: [] as $datei) {
        $code .= (string) file_get_contents($datei);
    }
    foreach ($alt as $satz) {
        enthaeltNicht($satz, $text, 'Alt, Eltern-Seite: ' . $satz);
        enthaeltNicht($satz, $datenschutz, 'Alt, Datenschutz: ' . $satz);
        enthaeltNicht($satz, $code, 'Alt, im Code: ' . $satz);
    }
});

test('Links nach außen: die Seite von ntfy überall, wo Ntfy für Menschen genannt wird, die App in den Läden in der Anleitung; nur <a href> ohne Referrer, nichts geladen', function (): void {
    ntfyHilfen();
    $seite = linkNachAussen('https://ntfy.sh', 'Ntfy');
    $nb = ntfyApp(true, true);
    $ansicht = ntfyAnsicht($nb);
    $faq = (new ReflectionMethod(Ansicht::class, 'faq'))->invoke($ansicht, false, ['' => 'sofort']);
    $teile = [
        'Eltern-Anleitung' => [Ansicht::ntfyKarte(true, NTFY_ADRESSE, NTFY_THEMA), [$seite,
            linkNachAussen('https://apps.apple.com/app/ntfy/id1625396347', 'App Store'),
            linkNachAussen('https://play.google.com/store/apps/details?id=io.heckel.ntfy', 'Google Play')]],
        'Fragen und Antworten' => [$faq, [$seite]],
        'Datenschutz' => [$ansicht->datenschutz(), [mitNtfyLink(e(Ansicht::KI_SATZ))]],
        // Der Link zur Eltern-Seite ist die eigene Adresse, kein fremder Server.
        'Leitung, Karte „Ntfy senden“' => [str_replace('http://notbetreuung.test/', '/', $ansicht->adminEinstellungen('http://notbetreuung.test/', null)),['diesen Text über ' . $seite . '.']],
        'Technik, Karte „Ntfy“' => [ntfyTechnikSeite($nb), ['Ohne eigenen Server geht sie über ' . linkNachAussen('https://ntfy.sh', 'ntfy.sh') . ';']],
    ];
    foreach ($teile as $was => [$html, $links]) {
        foreach ($links as $link) {
            enthaelt($link, $html, $was);
        }
        gleich([], fremdeVerweise($html), $was . ': sonst nichts nach außen');
        // Jeder Link nach außen genau so: <a href="…" rel="noopener noreferrer">, kein weiteres Attribut.
        gleich(substr_count($html, 'href="https://'), preg_match_all('~<a href="https://[^"]+" rel="noopener noreferrer">~', $html), $was . ': jeder Link nach außen ohne Referrer');
    }
    // Ohne Ntfy (nicht eingetragen) steht der Link nur in den Texten, die Ntfy immer nennen.
    $ohne = ntfyAnsicht(ntfyApp(false, false));
    // Fest unten auf jeder Seite steht nur der Link zum Quellcode (tests/test_datenschutz.php); sonst nichts.
    $quellcode = Ansicht::linkNachAussen(Ansicht::QUELLCODE, 'Quellcode auf GitHub');
    $einst = $ohne->adminEinstellungen('http://notbetreuung.test/', null);
    gleich(1, substr_count($einst, $quellcode), 'Leitung ohne Ntfy: unten der Link zum Quellcode');
    enthaeltNicht('https://', str_replace($quellcode, '', $einst), 'Leitung ohne Ntfy: sonst kein Link nach außen');
});

test('Ohne eigenen Server gilt ntfy.sh: nur das Thema richtet Ntfy ein, gesendet wird an https://ntfy.sh; in der Datenbank steht kein Server', function (): void {
    ntfyHilfen();
    $nb = ntfyApp(false, false, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    gleich('https://ntfy.sh', Ntfy::SERVER_VORGABE, 'Die Vorgabe');
    wahr(!$nb->ntfyEingerichtet(), 'Ohne Thema nicht eingerichtet');
    gleich(Ntfy::SERVER_VORGABE, $nb->ntfyAdresse(), 'Ohne Eintrag ntfy.sh');

    // Nur das Thema, das Server-Feld leer: eingerichtet, die Leitung kann einschalten.
    $nb->setzeNtfyServer('', NTFY_THEMA, '', false, $jetzt);
    wahr($nb->ntfyEingerichtet(), 'Mit Thema eingerichtet');
    gleich(['', '', Ntfy::SERVER_VORGABE], [$nb->einstellung('ntfy_adresse'), $nb->ntfyEigenerServer(), $nb->ntfyAdresse()], 'Kein Server gespeichert, gesendet wird an ntfy.sh');
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, $jetzt);
    $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt);
    gleich([['adresse' => 'https://ntfy.sh', 'thema' => NTFY_THEMA, 'schluessel' => '', 'text' => Ntfy::TEXT_VORGABE]], $mit->gesendet, 'Bei Rot an ntfy.sh');
    $nb->ntfyProbe($jetzt);
    gleich('https://ntfy.sh', $mit->gesendet[1]['adresse'] ?? null, 'Die Probe auch');

    // ntfy.sh von Hand eingetragen (groß, mit Schrägstrich): gilt als Vorgabe, gespeichert wird nichts.
    $nb->setzeNtfyServer(' https://NTFY.sh/ ', NTFY_THEMA, '', false, $jetzt);
    gleich(['', ''], [$nb->einstellung('ntfy_adresse'), $nb->ntfyEigenerServer()], 'ntfy.sh ist die Vorgabe');
    // Ein eigener Server: gespeichert und gesendet wird dorthin.
    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, '', false, $jetzt);
    gleich([NTFY_ADRESSE, NTFY_ADRESSE], [$nb->ntfyEigenerServer(), $nb->ntfyAdresse()]);
    $nb->ausloesen('2026-12-03', 'U3', 3, $jetzt);
    gleich(NTFY_ADRESSE, $mit->gesendet[2]['adresse'] ?? null, 'An den eigenen Server');
    // Wieder leer: zurück zu ntfy.sh, Thema und Einschalten bleiben.
    $nb->setzeNtfyServer('', NTFY_THEMA, '', false, $jetzt);
    gleich([Ntfy::SERVER_VORGABE, true], [$nb->ntfyAdresse(), $nb->ntfyAn()], 'Leer = ntfy.sh, weiter eingeschaltet');

    // Ein Eintrag aus der Zeit vor der Vorgabe (ntfy.sh steht in der Datenbank): gilt wie leer.
    $nb->setze('ntfy_adresse', 'https://ntfy.sh');
    gleich(['', Ntfy::SERVER_VORGABE], [$nb->ntfyEigenerServer(), $nb->ntfyAdresse()]);

    // Nur https:// bleibt Pflicht, auch ohne Thema; das Thema ist Pflicht, auch mit Server.
    foreach (['http://ntfy.sh', 'http://ntfy.example.org', 'ntfy.sh'] as $falsch) {
        enthaelt('https://', wirft(static function () use ($nb, $falsch, $jetzt): void {
            $nb->setzeNtfyServer($falsch, NTFY_THEMA, '', false, $jetzt);
        }, $falsch));
    }
    wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeNtfyServer(NTFY_ADRESSE, '', '', false, $jetzt);
    }, 'Server ohne Thema');
    gleich([NTFY_THEMA, true], [$nb->ntfyThema(), $nb->ntfyAn()], 'Abgelehnt: nichts geändert');
    // Thema und Server leer: ausgetragen.
    $nb->setzeNtfyServer('', '', '', false, $jetzt);
    wahr(!$nb->ntfyEingerichtet() && !$nb->ntfyAn(), 'Ausgetragen');
});

test('Technik-Karte „Ntfy“: Thema zuerst, Server-Feld leer bei ntfy.sh, Rat zum geschützten Thema, eigener Server mit Akku und upstream-base-url', function (): void {
    ntfyHilfen();
    $nb = ntfyApp(false, false, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $seite = ntfyTechnikSeite($nb);
    enthaelt('nicht eingetragen, es geht nichts raus.', $seite);
    enthaelt('Nimm ein geschütztes Thema', $seite);
    enthaeltNicht('Nimm einen langen Namen', $seite, 'Der alte Rat steht nicht mehr da');
    enthaelt('Ohne Schutz kann jeder, der den Namen kennt, selbst etwas an alle Eltern schicken', $seite);
    enthaelt('nicht auf der Ampel ohne Link', $seite);
    enthaelt('Eigener Server (freiwillig, nur https://; leer = ntfy.sh)', $seite);
    enthaelt('placeholder="https://ntfy.example.org" value=""', $seite, 'Leeres Feld');
    enthaelt('<code>upstream-base-url</code>', $seite);
    enthaelt('etwas mehr Akku', $seite);
    wahr(strpos($seite, 'name="thema"') < strpos($seite, 'name="adresse"'), 'Das Thema steht vor dem Server');

    $nb->setzeNtfyServer('', NTFY_THEMA, '', false, $jetzt);
    $seite = ntfyTechnikSeite($nb);
    enthaelt('eingetragen, über ntfy.sh, die Leitung hat es ausgeschaltet.', $seite);
    enthaelt('placeholder="https://ntfy.example.org" value=""', $seite, 'Bei ntfy.sh bleibt das Feld leer');
    enthaelt('Probe senden', $seite, 'Mit Thema gibt es die Probe');

    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, '', false, $jetzt);
    $seite = ntfyTechnikSeite($nb);
    enthaelt('eingetragen, über den eigenen Server, die Leitung hat es ausgeschaltet.', $seite);
    enthaelt('value="' . NTFY_ADRESSE . '"', $seite);
    gleich([], $mit->gesendet, 'Nichts gesendet');
});

// ------------------------------------------------------------ mit Seiten (php-cgi), nie mit Senden

test('Durch die Seiten: die Technik trägt den Server ein (http:// abgelehnt), der Schlüssel ist danach nirgends zu sehen; die Leitung schaltet ein', function (): void {
    $cgi = ntfyCgi();
    if ($cgi === null) {
        return;
    }
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('<h2>Ntfy</h2>', $technik);
    enthaelt('nicht eingetragen, es geht nichts raus.', $technik);
    enthaeltNicht('Probe senden', $technik, 'Ohne Server keine Probe');

    // http:// wird mit einem klaren Satz abgelehnt, nichts gespeichert.
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'ntfy_server', 'adresse' => 'http://ntfy.example.org', 'thema' => NTFY_THEMA, 'schluessel' => NTFY_SCHLUESSEL]));
    gleich('fehler: Die Adresse des Servers muss mit https:// beginnen, zum Beispiel https://ntfy.example.org.', $meldung);
    gleich('', $app->nb()->einstellung('ntfy_adresse') . $app->nb()->ntfyThema() . $app->nb()->einstellung('ntfy_schluessel'));
    // Eine Probe ohne Thema: ein Satz, kein Senden.
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'ntfy_probe']));
    gleich('fehler: Trag bitte zuerst den Namen des Themas ein.', $meldung);

    // https:// mit Schlüssel: gespeichert, der Schlüssel danach nicht mehr zu sehen.
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'ntfy_server', 'adresse' => NTFY_ADRESSE, 'thema' => NTFY_THEMA, 'schluessel' => NTFY_SCHLUESSEL]));
    enthaelt('ok: Ntfy ist gespeichert.', $meldung);
    $nb = $app->nb();
    gleich([NTFY_ADRESSE, NTFY_THEMA, NTFY_SCHLUESSEL, false], [$nb->ntfyAdresse(), $nb->ntfyThema(), $nb->einstellung('ntfy_schluessel'), $nb->ntfyAn()]);
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('Zugangs-Schlüssel: ist eingetragen.', $technik);
    enthaelt('Probe senden', $technik);
    enthaelt('value="' . NTFY_ADRESSE . '"', $technik, 'Die Adresse steht im Feld');

    // Die Leitung: Karte da, einschalten und Text setzen.
    $app->anmelden('l');
    $einst = $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'];
    enthaelt('<h2>Ntfy senden</h2>', $einst);
    $antwort = $app->anfrage('l', 'POST', '/admin', ['aktion' => 'ntfy', 'seite' => 'einstellungen', 'an' => '1', 'text' => 'Rot! Bitte Mails lesen.', 'schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    enthaelt('ok: Gespeichert. Springt die Ampel auf Rot', aussehenMeldung($app, 'l', $antwort));
    gleich([true, 'Rot! Bitte Mails lesen.'], [$app->nb()->ntfyAn(), $app->nb()->ntfyText()]);

    // Auf keiner Seite steht der Schlüssel.
    foreach ([['t', '/technik'], ['l', '/admin'], ['l', '/admin?seite=einstellungen'], ['l', '/admin?seite=kinder'], ['e', '/datenschutz']] as [$geraet, $weg]) {
        enthaeltNicht(NTFY_SCHLUESSEL, $app->anfrage($geraet, 'GET', $weg)['text'], 'Kein Schlüssel auf ' . $weg);
    }
    // Die Datensicherung zum Herunterladen: ohne Schlüssel.
    $sicherung = technikRoh($app, 't', '/technik', ['aktion' => 'sicherung']);
    wahr(technikIstDatei($sicherung), 'Die Sicherung kommt als Datei');
    wahr(strpos($sicherung['text'], NTFY_SCHLUESSEL) === false && strpos($sicherung['text'], 'tk_beispiel') === false, 'Kein Schlüssel in der Datensicherung');

    // Schlüssel entfernen.
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'ntfy_server', 'adresse' => NTFY_ADRESSE, 'thema' => NTFY_THEMA, 'schluessel' => '', 'schluessel_entfernen' => '1']));
    enthaelt('ok:', $meldung);
    wahr(!$app->nb()->ntfySchluesselGesetzt(), 'Entfernt');
    enthaelt('Zugangs-Schlüssel: keiner.', $app->anfrage('t', 'GET', '/technik')['text']);

    // Server-Feld leer: ntfy.sh, die Leitung bleibt eingeschaltet.
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'ntfy_server', 'adresse' => '', 'thema' => NTFY_THEMA, 'schluessel' => '']));
    enthaelt('ok: Ntfy ist gespeichert.', $meldung);
    gleich(['', Ntfy::SERVER_VORGABE, true], [$app->nb()->einstellung('ntfy_adresse'), $app->nb()->ntfyAdresse(), $app->nb()->ntfyAn()]);
    enthaelt('eingetragen, über ntfy.sh', $app->anfrage('t', 'GET', '/technik')['text']);
});

test('Durch die Seiten: die Leitung kann den Server nicht setzen, die Technik nicht einschalten; ohne Anmeldung oder Formular-Schutz nichts gespeichert', function (): void {
    $cgi = ntfyCgi();
    if ($cgi === null) {
        return;
    }
    $app = technikApp($cgi);
    $app->anfrage('fremd', 'GET', '/technik');
    $nb = $app->nb();
    $nb->setzeNtfyServer(NTFY_ADRESSE, NTFY_THEMA, NTFY_SCHLUESSEL, false, zeit('2026-12-02 07:00'));
    $stand = static function () use ($app): array {
        $nb = $app->nb();
        $werte = [];
        foreach (['ntfy_adresse', 'ntfy_thema', 'ntfy_schluessel', 'ntfy_an', 'ntfy_text', 'technik_verlauf'] as $name) {
            $werte[$name] = $nb->einstellung($name);
        }
        return $werte;
    };
    $vorher = $stand();
    $server = ['aktion' => 'ntfy_server', 'adresse' => 'https://fremd.example.org', 'thema' => 'fremd', 'schluessel' => 'tk_beispiel_fremd'];
    $leitung = ['aktion' => 'ntfy', 'an' => '1', 'text' => 'Fremder Text'];

    // Die Leitung baut die Anfrage der Technik von Hand nach: unbekannter Schritt, auch an /technik nicht angemeldet.
    $app->anmelden('l');
    $antwort = $app->anfrage('l', 'POST', '/admin', $server + ['seite' => 'einstellungen', 'schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    gleich('fehler: Unbekannter Schritt.', aussehenMeldung($app, 'l', $antwort));
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'l', technikRoh($app, 'l', '/technik', $server, '/admin')), 'Mit Sitzung der Leitung an /technik');
    // Die Technik kann den Schritt der Leitung nicht.
    technikAnmelden($app, 't');
    gleich('fehler: Unbekannter Schritt.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', $leitung)));
    // Ohne Sitzung, mit gültigem Schutz.
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', technikRoh($app, 'fremd', '/technik', $server)));
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', technikRoh($app, 'fremd', '/technik', ['aktion' => 'ntfy_probe'])));
    $app->anfrage('fremd', 'GET', '/admin');
    $antwort = $app->anfrage('fremd', 'POST', '/admin', $leitung + ['seite' => 'einstellungen', 'schutz' => $app->schutz('fremd', '/admin')]);
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', $antwort));
    // Mit Sitzung, ohne gültigen Schutz.
    enthaelt('Das Formular war abgelaufen', aussehenMeldung($app, 't', $app->anfrage('t', 'POST', '/technik', $server + ['schutz' => str_repeat('a', 64)])));
    $app->anfrage('t', 'POST', '/technik', $server);
    enthaelt('Das Formular war abgelaufen', aussehenMeldung($app, 'l', $app->anfrage('l', 'POST', '/admin', $leitung + ['seite' => 'einstellungen', 'schutz' => str_repeat('a', 64)])));
    $app->anfrage('l', 'POST', '/admin', $leitung + ['seite' => 'einstellungen']);
    gleich($vorher, $stand(), 'Nichts geändert, nichts im Verlauf');
});
