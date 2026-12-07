<?php
// Mail an die Verteiler (Eltern, Team) mit dem Link des Tages.
//
// - Den Server trägt die Technik ein; das Passwort steht danach auf keiner
//   Seite, nicht in der Datensicherung, nicht im Verlauf.
// - Die Karte „Mail“ der Leitung steht nur mit Server da; die Knöpfe „Mail an
//   die Eltern“ und „Mail an das Team“ nur mit Absender und eingetragenem Verteiler.
// - Die Vorlage füllt Datum, Bereich und Link aus; der Link steht immer in der Mail.
// - Gesendet wird nur, was die Leitung abschickt, nur an einen der zwei
//   Verteiler; im Verlauf steht wann und an welchen, nie der Text.
// - Kein Zeilenumbruch in Betreff, Name oder Adresse (keine eingeschleusten
//   Kopfzeilen).
// - Scheitert das Senden: ein Satz für die Leitung, der Fehler bei der Technik,
//   ohne Passwort.
// - Das Gespräch mit dem Server (EHLO, STARTTLS, AUTH, MAIL, RCPT, DATA) über
//   ein lokales Paar von Strömen, ohne Netz.
// - Die Datenbank bekommt keinen neuen Aufbau.
//
// Kein Test schickt eine echte Mail und keiner ruft einen echten Server auf:
// Notbetreuung::setzeMailSender ersetzt das Senden, und durch die Seiten (php-cgi)
// geht nur, was vor dem Senden abgelehnt wird. Nur erfundene Namen und Werte,
// Adressen nur unter example.org.

declare(strict_types=1);

/**
 * Klasse und Hilfen von test_seiten, test_technik und test_technik_aussehen
 * (SeitenApp, enthaelt, technikApp, aussehenMeldung …). Erst beim Laufen laden:
 * diese Datei kommt vor ihnen an die Reihe.
 */
function mailHilfen(): void
{
    if (!function_exists('aussehenMeldung')) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_technik_aussehen.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
}

const MAIL_SERVER = 'smtp.example.org';
const MAIL_BENUTZER = 'leitung@example.org';
const MAIL_PASSWORT = 'pw_beispiel_erfunden_4711';
const MAIL_ABSENDER = 'leitung@example.org';
const MAIL_ELTERN = 'eltern-verteiler@example.org';
const MAIL_TEAM = 'team-verteiler@example.org';

/** Ein Sender, der nur aufschreibt, was gesendet würde. */
final class MailMitschrift
{
    /** @var array<int,array{smtp:array,name:string,von:string,an:string,betreff:string,text:string}> */
    public array $gesendet = [];
    public ?Throwable $fehler = null;

    public function __invoke(array $smtp, string $name, string $von, string $an, string $betreff, string $text): void
    {
        $this->gesendet[] = ['smtp' => $smtp, 'name' => $name, 'von' => $von, 'an' => $an, 'betreff' => $betreff, 'text' => $text];
        if ($this->fehler !== null) {
            throw $this->fehler;
        }
    }
}

/** Eine App mit erfundenen Kindern, Mitschrift statt Senden, auf Wunsch mit Server und Leitung (Absender, beide Verteiler). */
function mailApp(bool $server = true, bool $leitung = true, ?MailMitschrift &$mit = null): Notbetreuung
{
    $nb = neueApp();
    $mit = new MailMitschrift();
    $nb->setzeMailSender($mit);
    beispielKinder($nb, 4, 4, 6);
    if ($server) {
        $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', MAIL_BENUTZER, MAIL_PASSWORT, false, zeit('2026-12-01 09:00'));
        if ($leitung) {
            $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, Mail::BETREFF_VORGABE, Mail::TEXT_VORGABE, zeit('2026-12-01 09:01'));
        }
    }
    return $nb;
}

function mailAnsicht(Notbetreuung $nb, string $wann = '2026-12-02 07:30'): Ansicht
{
    return new Ansicht($nb, zeit($wann), str_repeat('a', 64));
}

function mailTechnikSeite(Notbetreuung $nb): string
{
    return mailAnsicht($nb)->technik(['fehler' => []], 'http://notbetreuung.test/', null);
}

/** Die Karte „Mail (SMTP)“ der Technik. */
function mailTechnikKarte(string $html): string
{
    $a = strpos($html, '<h2>Mail (SMTP)</h2>');
    wahr($a !== false, 'Karte „Mail (SMTP)“ der Technik');
    return substr($html, (int) $a, (int) strpos($html, '</section>', (int) $a) - (int) $a);
}

/**
 * Ein Gespräch mit einem erfundenen Server über ein lokales Paar von Strömen:
 * die Antworten des Servers liegen schon bereit, danach steht da, was die App
 * geschickt hat. Kein Netz.
 *
 * @param array<int,string> $antworten Zeilen des Servers (ohne CRLF)
 * @return array{gesendet:string,fehler:?string,tls:int}
 */
function mailGespraech(array $antworten, bool $starttls, string $benutzer, string $passwort, string $nachricht, bool $schweigt = false): array
{
    $paar = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    wahr(is_array($paar), 'Ein lokales Paar von Strömen');
    [$app, $server] = $paar;
    fwrite($server, implode("\r\n", $antworten) . "\r\n");
    if (!$schweigt) {
        // Nach den Antworten legt der Server auf (die App liest dann das Ende); sonst schweigt er.
        stream_socket_shutdown($server, STREAM_SHUT_WR);
    }
    stream_set_timeout($app, 1);
    $tls = 0;
    $fehler = null;
    try {
        Mail::gespraech($app, $starttls ? static function () use (&$tls): void {
            $tls++;
        } : null, $benutzer, $passwort, MAIL_ABSENDER, MAIL_ELTERN, $nachricht);
    } catch (MailFehler $e) {
        $fehler = $e->getMessage();
    }
    fclose($app);
    $gesendet = (string) stream_get_contents($server);
    fclose($server);
    return ['gesendet' => $gesendet, 'fehler' => $fehler, 'tls' => $tls];
}

// ------------------------------------------------------------ ohne Seiten

test('Senden: die Leitung schickt genau Betreff und Text an genau den Verteiler, mit den Angaben der Technik; im Verlauf nur wann und an wen', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:40');
    $nb->mailSenden('eltern', 'Notbetreuung heute', "Hallo,\nder Link: https://notbetreuung.test/l/abc", $jetzt);
    gleich(1, count($mit->gesendet), 'Genau eine Mail');
    $m = $mit->gesendet[0];
    gleich([MAIL_ELTERN, MAIL_ABSENDER, 'Kita Beispiel', 'Notbetreuung heute', "Hallo,\nder Link: https://notbetreuung.test/l/abc"],
        [$m['an'], $m['von'], $m['name'], $m['betreff'], $m['text']], 'Genau das, was die Leitung abschickt');
    gleich(['server' => MAIL_SERVER, 'port' => 587, 'art' => 'starttls', 'benutzer' => MAIL_BENUTZER, 'passwort' => MAIL_PASSWORT], $m['smtp'], 'Die Angaben der Technik');
    $nb->mailSenden('team', 'Für das Team', 'Text fürs Team', $jetzt->modify('+1 minute'));
    gleich(MAIL_TEAM, $mit->gesendet[1]['an'], 'Das Team bekommt seine Mail an seinen Verteiler');

    // Im Verlauf: wann und an welchen Verteiler, nie Text, Betreff, Adresse oder Passwort.
    $verlauf = $nb->technikVerlauf(3);
    gleich(['mail_team', 'mail_eltern'], [$verlauf[0]['was'], $verlauf[1]['was']]);
    gleich('2026-12-02 07:41:00', $verlauf[0]['zeit']);
    $roh = $nb->einstellung('technik_verlauf');
    foreach (['Notbetreuung heute', 'Hallo', 'Text fürs Team', MAIL_ELTERN, MAIL_TEAM, MAIL_PASSWORT, 'https://'] as $nicht) {
        enthaeltNicht($nicht, $roh, 'Nicht im Verlauf');
    }
    $einst = mailAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null);
    enthaelt('Mail an die Eltern gesendet durch die Leitung', $einst, 'Die Leitung sieht es unter „Schritte der Technik“');
    enthaelt('Mail an das Team gesendet durch die Leitung', mailTechnikSeite($nb), 'Die Technik sieht es');
    enthaelt('Zuletzt per Mail: 02.12.2026, 07:41 Uhr an das Team · 02.12.2026, 07:40 Uhr an die Eltern',
        mailAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null), 'Beim Link auf der Seite „Tag“');

    // Ohne Verteiler, ohne Absender, unbekannter Verteiler: nichts geht raus.
    $nb->setzeMailLeitung('', MAIL_ABSENDER, MAIL_ELTERN, '', Mail::BETREFF_VORGABE, Mail::TEXT_VORGABE, $jetzt);
    gleich('Für das Team ist kein Verteiler eingetragen. Das machst du unter Einstellungen, Karte „Mail“.', wirft(static function () use ($nb, $jetzt): void {
        $nb->mailSenden('team', 'Betreff', 'Text', $jetzt);
    }));
    wirft(static function () use ($nb, $jetzt): void {
        $nb->mailSenden('alle', 'Betreff', 'Text', $jetzt);
    }, 'Kein dritter Verteiler');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->mailSenden('eltern', '', 'Text', $jetzt);
    }, 'Ohne Betreff');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->mailSenden('eltern', 'Betreff', "  \n ", $jetzt);
    }, 'Ohne Text');
    gleich(2, count($mit->gesendet), 'Abgelehnt geht nichts raus');
});

test('Nie von selbst: Auslösen, Gelb und freie Plätze schicken keine Mail', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->setzeGelb('2026-12-02', true, 'Vielleicht', '2026-12-02');
    $tagId = $nb->ausloesen('2026-12-02', 'U3', 2, $jetzt);
    $nb->ausloesen('2026-12-03', 'UE3', 2, $jetzt);
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $nb->schritt($tagId, $sicher[0], 'abgabe', 'eltern', $jetzt);
    $nb->sperren($tagId, $jetzt);
    gleich([], $mit->gesendet, 'Keine Mail ohne Knopfdruck der Leitung');
});

test('Vorlage: Datum, Bereich und Link werden eingesetzt; fehlt {link}, steht der Link unten; die Leitung kann alles ändern', function (): void {
    mailHilfen();
    $nb = mailApp();
    $link = 'https://notbetreuung.test/l/beispiel';
    $leer = $nb->mailEntwurf('2026-12-02', $link);
    gleich('Notbetreuung am Mittwoch, 2. Dezember 2026', $leer['betreff']);
    enthaelt('für Mittwoch, 2. Dezember 2026 (U3 und Ü3):', $leer['text'], 'Kein Bereich rot: alle Bereiche');
    enthaelt("\n\n" . $link . "\n\n", $leer['text'], 'Der Link steht in der Mail');
    $nb->ausloesen('2026-12-02', 'UE3', 2, zeit('2026-12-02 07:00'));
    enthaelt('(Ü3):', $nb->mailEntwurf('2026-12-02', $link)['text'], 'Nur Ü3 rot');
    foreach (Mail::PLATZHALTER as $p) {
        enthaeltNicht($p, implode(' ', $nb->mailEntwurf('2026-12-02', $link)), 'Kein Platzhalter bleibt stehen: ' . $p);
    }

    // Eigene Vorlage ohne {link}: der Link kommt unten an.
    $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, 'Rot: {bereich} am {datum}', "Liebe Eltern,\r\nbitte schaut in die Liste.", zeit('2026-12-02 07:10'));
    $eigen = $nb->mailEntwurf('2026-12-02', $link);
    gleich('Rot: Ü3 am Mittwoch, 2. Dezember 2026', $eigen['betreff']);
    gleich("Liebe Eltern,\nbitte schaut in die Liste.\n\n" . $link, $eigen['text'], 'Zeilen als \n, der Link unten');
    gleich("Liebe Eltern,\nbitte schaut in die Liste.", $nb->mailText(), 'Die Vorlage bleibt, wie die Leitung sie schreibt');
    // Zurück zur Vorgabe: dann steht nichts Eigenes mehr in der Datenbank.
    $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, Mail::BETREFF_VORGABE, Mail::TEXT_VORGABE, zeit('2026-12-02 07:11'));
    gleich(['', ''], [$nb->einstellung('mail_betreff'), $nb->einstellung('mail_text')]);

    // Die Seite „Tag“: der Entwurf steht ausgefüllt in den Feldern, je Link (heute, morgen).
    $tag = mailAnsicht($nb, '2026-12-02 07:30')->adminTag('2026-12-02', '2026-12-02', null, 'https://notbetreuung.test');
    gleich(2, substr_count($tag, '<summary>Mail an die Eltern</summary>'), 'Heute und morgen je ein Knopf für die Eltern');
    gleich(2, substr_count($tag, '<summary>Mail an das Team</summary>'), 'und für das Team');
    $heute = Notbetreuung::linkAnzeige($nb->elternLink('2026-12-02', zeit('2026-12-02 07:30')));
    enthaelt('value="Notbetreuung am Mittwoch, 2. Dezember 2026"', $tag, 'Betreff ausgefüllt');
    enthaelt(e('https://notbetreuung.test/l/' . $heute), substr($tag, (int) strpos($tag, '<textarea name="text"')), 'Der Link des Tages im Text');
    enthaelt('name="link_datum" value="2026-12-03"', $tag, 'Der Link für morgen hat seine eigene Mail');
    enthaelt('Geht an den Verteiler ' . MAIL_ELTERN . ', von ' . MAIL_ABSENDER . '.', $tag);
});

test('Knöpfe nur mit Verteiler, Karte „Mail“ nur mit Server', function (): void {
    mailHilfen();
    // Ohne Server: keine Karte, keine Knöpfe; die Leitung kann nichts speichern.
    $nb = mailApp(false, false, $mit);
    gleich(false, strpos(mailAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null), '<h2>Mail</h2>') !== false, 'Ohne Server keine Karte');
    enthaeltNicht('Mail an die', mailAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null));
    gleich('Mail ist noch nicht eingerichtet. Das macht die Person, die die Technik betreut.', wirft(static function () use ($nb): void {
        $nb->setzeMailLeitung('', MAIL_ABSENDER, MAIL_ELTERN, '', 'B', 'T', zeit('2026-12-02 07:00'));
    }));

    // Mit Server, ohne Eintrag der Leitung: die Karte, aber keine Knöpfe.
    $nb = mailApp(true, false);
    $einst = mailAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null);
    enthaelt('<h2>Mail</h2>', $einst, 'Mit Server die Karte');
    enthaelt('name="absender"', $einst);
    enthaelt('<textarea name="text" rows="9"', $einst, 'Die Vorlage zum Ändern');
    enthaeltNicht('Mail an die', mailAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null), 'Ohne Absender und Verteiler keine Knöpfe');

    // Nur der Verteiler der Eltern: nur sein Knopf.
    $nb->setzeMailLeitung('', MAIL_ABSENDER, MAIL_ELTERN, '', Mail::BETREFF_VORGABE, Mail::TEXT_VORGABE, zeit('2026-12-02 07:00'));
    $tag = mailAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null);
    enthaelt('<summary>Mail an die Eltern</summary>', $tag);
    enthaeltNicht('Mail an das Team', $tag, 'Ohne Verteiler des Teams kein Knopf');
    gleich([true, false], [$nb->mailBereit('eltern'), $nb->mailBereit('team')]);
    // Die Hilfe nennt nur den Knopf, der dasteht.
    $hilfe = implode(' ', mailAnsicht($nb)->hilfeTexte()['mail_tag'][1]);
    enthaelt('„Mail an die Eltern“ öffnet beim Link', $hilfe);
    enthaeltNicht('„Mail an das Team“', $hilfe);
    gleich(1, substr_count($tag, '<p class="hilfe-zeile">Mail an die Verteiler '), 'Die Zeile mit „?“ beim Link');
    enthaeltNicht('Mail an die Verteiler', mailAnsicht(mailApp(false, false))->adminTag('2026-12-02', '2026-12-02', null), 'Ohne Mail keine Zeile dafür');
    enthaeltNicht('Mail an', implode(' ', mailAnsicht(mailApp(false, false))->hilfeTexte()['eltern_link'][1]), 'Der Text zum Link nennt keine Mail-Knöpfe');

    // Ausgetragen durch die Technik: Karte und Knöpfe weg, Absender und Verteiler bleiben.
    $nb->setzeMailServer('', '', 'starttls', '', '', false, zeit('2026-12-02 07:05'));
    enthaeltNicht('Mail an die', mailAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null));
    enthaeltNicht('<h2>Mail</h2>', mailAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null));
    gleich(MAIL_ELTERN, $nb->mailVerteiler('eltern'));
});

test('Kein Zeilenumbruch in Betreff, Name oder Adresse: keine eingeschleusten Kopfzeilen', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    foreach (["Rot\r\nBcc: fremd@example.org", "Rot\nBcc: fremd@example.org", "Rot\rBcc: fremd@example.org"] as $betreff) {
        gleich('Der Betreff darf nur eine Zeile haben.', wirft(static function () use ($nb, $betreff, $jetzt): void {
            $nb->mailSenden('eltern', $betreff, 'Text', $jetzt);
        }), 'Betreff mit Umbruch');
    }
    gleich([], $mit->gesendet, 'Nichts gesendet');
    $vorher = [$nb->mailName(), $nb->mailAbsender(), $nb->mailVerteiler('eltern'), $nb->mailVerteiler('team')];
    foreach ([
        ["Kita\r\nBcc: fremd@example.org", MAIL_ABSENDER, MAIL_ELTERN, ''],
        ['Kita', MAIL_ABSENDER . "\r\nBcc: fremd@example.org", MAIL_ELTERN, ''],
        ['Kita', MAIL_ABSENDER, MAIL_ELTERN . "\nBcc: fremd@example.org", ''],
        ['Kita', MAIL_ABSENDER, MAIL_ELTERN, "team@example.org\r\n"],
        ['Kita', MAIL_ABSENDER, 'eltern@example.org, fremd@example.org', ''],
        ['Kita', MAIL_ABSENDER, 'Eltern <eltern@example.org>', ''],
        ['Kita', 'keine-adresse', MAIL_ELTERN, ''],
    ] as [$name, $von, $eltern, $team]) {
        wirft(static function () use ($nb, $name, $von, $eltern, $team, $jetzt): void {
            $nb->setzeMailLeitung($name, $von, $eltern, $team, Mail::BETREFF_VORGABE, Mail::TEXT_VORGABE, $jetzt);
        }, 'Abgelehnt: ' . json_encode([$name, $von, $eltern, $team]));
    }
    gleich($vorher, [$nb->mailName(), $nb->mailAbsender(), $nb->mailVerteiler('eltern'), $nb->mailVerteiler('team')], 'Nichts gespeichert');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeMailLeitung('Kita', MAIL_ABSENDER, MAIL_ELTERN, '', "Rot\nBcc: x@example.org", Mail::TEXT_VORGABE, $jetzt);
    }, 'Vorlage des Betreffs mit Umbruch');

    // Auch Mail::nachricht selbst lässt keinen Umbruch durch, wer sie auch aufruft.
    foreach ([
        ["Kita\nBcc: x@example.org", MAIL_ABSENDER, MAIL_ELTERN, 'Betreff'],
        ['Kita', MAIL_ABSENDER, MAIL_ELTERN . "\r\nBcc: x@example.org", 'Betreff'],
        ['Kita', MAIL_ABSENDER, MAIL_ELTERN, "Betreff\r\nBcc: x@example.org"],
    ] as [$name, $von, $an, $betreff]) {
        wirft(static function () use ($name, $von, $an, $betreff): void {
            Mail::nachricht($name, $von, $an, $betreff, 'Text', zeit('2026-12-02 07:00'));
        }, 'nachricht lehnt ab');
    }

    // Die Nachricht: genau diese Kopfzeilen, Umlaute kodiert, der Text in Zeilen.
    $n = Mail::nachricht('Kita Beispiel, Leitung', MAIL_ABSENDER, MAIL_ELTERN, 'Notbetreuung für Ü3: Bcc: x@example.org', "Hallo,\n.eine Zeile mit Punkt\nÄpfel", zeit('2026-12-02 07:00'));
    [$kopf, $rumpf] = explode("\r\n\r\n", $n, 2);
    $namen = array_map(static function (string $zeile): string {
        return (string) strstr($zeile, ':', true);
    }, array_values(array_filter(explode("\r\n", $kopf), static function (string $zeile): bool {
        return $zeile !== '' && $zeile[0] !== ' ';
    })));
    gleich(['Date', 'From', 'To', 'Subject', 'Message-ID', 'MIME-Version', 'Content-Type', 'Content-Transfer-Encoding'], $namen, 'Genau diese Kopfzeilen, keine dazu');
    enthaelt('From: "Kita Beispiel, Leitung" <' . MAIL_ABSENDER . '>', $kopf);
    enthaelt('To: ' . MAIL_ELTERN, $kopf);
    enthaelt('Subject: =?UTF-8?B?', $kopf, 'Betreff mit Umlaut kodiert');
    enthaeltNicht('Bcc', $kopf, 'Was im Betreff steht, bleibt im kodierten Betreff');
    enthaelt('Content-Type: text/plain; charset=UTF-8', $kopf);
    gleich("Hallo,\r\n.eine Zeile mit Punkt\r\n=C3=84pfel\r\n", $rumpf, 'Text als quoted-printable mit CRLF');
    preg_match_all('/=\?UTF-8\?B\?([^?]+)\?=/', $kopf, $m);
    gleich('Notbetreuung für Ü3: Bcc: x@example.org', implode('', array_map('base64_decode', $m[1])), 'Der Betreff kommt unverändert an');
    foreach (explode("\r\n", $n) as $zeile) {
        wahr(strlen($zeile) <= 998, 'Keine Zeile über 998 Zeichen');
    }
    // Ein langer Betreff mit Umlauten: mehrere Stücke, keins über 75 Zeichen, kein Zeichen geteilt.
    $lang = str_repeat('Übergröße Äpfel ', 12);
    $kopf = explode("\r\n\r\n", Mail::nachricht('', MAIL_ABSENDER, MAIL_ELTERN, $lang, 'Text', zeit('2026-12-02 07:00')), 2)[0];
    preg_match_all('/=\?UTF-8\?B\?[^?]+\?=/', $kopf, $m);
    wahr(count($m[0]) > 1, 'Mehrere Stücke');
    foreach ($m[0] as $stueck) {
        wahr(strlen($stueck) <= 75, 'Stück höchstens 75 Zeichen');
        wahr(preg_match('//u', base64_decode(substr($stueck, 10, -2))) === 1, 'Jedes Stück ist für sich gültiges UTF-8');
    }
    enthaelt('From: ' . MAIL_ABSENDER . "\r\n", $kopf, 'Ohne Name nur die Adresse');
});

test('Senden scheitert: die Leitung bekommt einen Satz, die Technik sieht den Fehler ohne Passwort; der Verlauf sagt „nicht gesendet“', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $mit->fehler = new MailFehler('Server antwortet 550 bei Empfänger');
    gleich('Die Mail an die Eltern ist nicht gesendet. Den Fehler sieht die Technik. Versuch es später noch einmal oder schick den Link selbst.',
        wirft(static function () use ($nb, $jetzt): void {
            $nb->mailSenden('eltern', 'Betreff', 'Text', $jetzt);
        }));
    gleich(['zeit' => '2026-12-02 07:00:00', 'art' => 'Server antwortet 550 bei Empfänger'], $nb->mailLetzterFehler());
    gleich('mail_eltern_fehler', $nb->technikVerlauf(1)[0]['was']);
    $technik = mailTechnikSeite($nb);
    enthaelt('Letzter Fehler beim Senden: 02.12.2026, 07:00 Uhr: Server antwortet 550 bei Empfänger.', mailTechnikKarte($technik));
    enthaelt('Mail an die Eltern nicht gesendet, Fehler beim Senden', $technik);
    enthaelt('Zuletzt per Mail: 02.12.2026, 07:00 Uhr an die Eltern (nicht gesendet)', mailAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null));

    // Ein anderer Fehler: eine allgemeine Art, nie seine Meldung (sie könnte das Passwort enthalten).
    $mit->fehler = new RuntimeException('geheim ' . MAIL_PASSWORT);
    wirft(static function () use ($nb, $jetzt): void {
        $nb->mailSenden('team', 'Betreff', 'Text', $jetzt);
    });
    gleich('Fehler beim Senden', $nb->mailLetzterFehler()['art'] ?? null);
    enthaeltNicht(MAIL_PASSWORT, $nb->einstellung('mail_fehler'));
    enthaeltNicht(MAIL_PASSWORT, mailTechnikSeite($nb));

    // Probe der Technik: an die Absender-Adresse, mit Fehler ein klarer Satz.
    $mit->fehler = new MailFehler('Anmeldung abgelehnt (535): Benutzer oder Passwort stimmt nicht');
    gleich('Die Probe ist nicht gesendet: Anmeldung abgelehnt (535): Benutzer oder Passwort stimmt nicht.', wirft(static function () use ($nb, $jetzt): void {
        $nb->mailProbe($jetzt);
    }));
    $mit->fehler = null;
    $nb->mailProbe($jetzt);
    $probe = $mit->gesendet[count($mit->gesendet) - 1];
    gleich([MAIL_ABSENDER, 'Probe der Notbetreuung'], [$probe['an'], $probe['betreff']], 'Die Probe geht an den Absender, nicht an einen Verteiler');
    gleich('mail_probe', $nb->technikVerlauf(1)[0]['was']);
    // Ohne Absender keine Probe.
    $ohne = mailApp(true, false);
    gleich('Die Probe geht an die Absender-Adresse der Leitung. Die hat sie noch nicht eingetragen.', wirft(static function () use ($ohne, $jetzt): void {
        $ohne->mailProbe($jetzt);
    }));
});

test('Das Passwort steht auf keiner Seite, nicht in der Datensicherung, nicht im Verlauf', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt);
    $nb->mailSenden('eltern', 'Betreff', 'Text', $jetzt);
    $seiten = [
        'technik' => mailTechnikSeite($nb),
        'einstellungen' => mailAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null),
        'tag' => mailAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null),
        'kinder' => mailAnsicht($nb)->adminKinder(null),
        'datenschutz' => mailAnsicht($nb)->datenschutz(),
    ];
    foreach ($seiten as $name => $html) {
        enthaeltNicht(MAIL_PASSWORT, $html, 'Nicht auf ' . $name);
        enthaeltNicht('pw_beispiel', $html, 'Auch kein Teil davon auf ' . $name);
    }
    $karte = mailTechnikKarte($seiten['technik']);
    enthaelt('Passwort: ist eingetragen.', $karte, 'Die Technik sieht nur, dass eins eingetragen ist');
    enthaelt('Passwort neu setzen (leer lassen = es bleibt)', $karte);
    enthaelt('<input type="password" name="passwort" maxlength="' . Mail::PASSWORT_MAX . '" autocomplete="new-password">', $karte, 'Das Feld bleibt leer');
    enthaelt('name="passwort_entfernen"', $karte);
    enthaelt('value="' . MAIL_SERVER . '"', $karte, 'Der Server steht im Feld');
    enthaelt('Probe senden', $karte);
    enthaeltNicht(MAIL_PASSWORT, $nb->einstellung('technik_verlauf'), 'Nicht im Verlauf');

    // Die Datensicherung: ohne Passwort; Server, Benutzer, Absender, Verteiler und Vorlage bleiben.
    $ordner = sys_get_temp_dir() . '/nb-mail-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    $datei = $ordner . '/sicherung.sqlite';
    try {
        $nb->sicherungSchreiben($datei);
        $roh = (string) file_get_contents($datei);
        wahr(strpos($roh, MAIL_PASSWORT) === false && strpos($roh, 'pw_beispiel') === false, 'Nicht in der Datei der Sicherung');
        $kopie = new Notbetreuung(nb_db_oeffnen($datei));
        wahr(!$kopie->mailPasswortGesetzt(), 'In der Kopie kein Passwort');
        gleich([MAIL_SERVER, MAIL_BENUTZER, MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM], [$kopie->mailServer(), $kopie->mailBenutzer(), $kopie->mailAbsender(),
            $kopie->mailVerteiler('eltern'), $kopie->mailVerteiler('team')], 'Der Rest bleibt');
        $kopie = null;
        gleich(MAIL_PASSWORT, $nb->einstellung('mail_passwort'), 'Im Original bleibt es');
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $rest) {
            unlink($rest);
        }
        rmdir($ordner);
    }

    // Neu setzen, leer lassen, entfernen; jeder Schritt im Verlauf, nie das Passwort.
    $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', MAIL_BENUTZER, '', false, $jetzt);
    gleich(MAIL_PASSWORT, $nb->einstellung('mail_passwort'), 'Leer gelassen: es bleibt');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', MAIL_BENUTZER, 'neu_erfunden', true, $jetzt);
    }, 'Nicht beides');
    $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', MAIL_BENUTZER, '', true, $jetzt);
    wahr(!$nb->mailPasswortGesetzt(), 'Entfernt');
    enthaelt('Passwort: keins.', mailTechnikKarte(mailTechnikSeite($nb)));
    gleich('mail_passwort_entfernt', $nb->technikVerlauf(1)[0]['was']);
});

test('Prüfungen der Technik: nur ein Rechnername, Port 1 bis 65535 (leer = 587), STARTTLS oder TLS; abgelehnt wird nichts gespeichert', function (): void {
    mailHilfen();
    $nb = mailApp(false, false);
    $jetzt = zeit('2026-12-02 07:00');
    foreach ([
        ['https://smtp.example.org', '587', 'starttls'],
        ['smtp.example.org:587', '587', 'starttls'],
        ['smtp', '587', 'starttls'],
        ["smtp.example.org\r\nX", '587', 'starttls'],
        ['smtp.example.org', '0', 'starttls'],
        ['smtp.example.org', '70000', 'starttls'],
        ['smtp.example.org', '58a', 'starttls'],
        ['smtp.example.org', '25', 'keine'],
    ] as [$server, $port, $art]) {
        wirft(static function () use ($nb, $server, $port, $art, $jetzt): void {
            $nb->setzeMailServer($server, $port, $art, '', '', false, $jetzt);
        }, 'Abgelehnt: ' . json_encode([$server, $port, $art]));
    }
    wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', 'mit leerzeichen', '', false, $jetzt);
    }, 'Benutzer mit Leerzeichen');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', MAIL_BENUTZER, "pw\nzwei", false, $jetzt);
    }, 'Passwort mit Umbruch');
    gleich('', $nb->einstellung('mail_server') . $nb->einstellung('mail_passwort') . $nb->einstellung('technik_verlauf'), 'Nichts gespeichert, nichts im Verlauf');

    $nb->setzeMailServer(' SMTP.Example.org ', '', 'tls', '', '', false, $jetzt);
    gleich([MAIL_SERVER, 587, 'tls', ''], [$nb->mailServer(), $nb->mailPort(), $nb->mailArt(), $nb->mailBenutzer()], 'Klein geschrieben, Port 587');
    gleich('mail_server', $nb->technikVerlauf(1)[0]['was']);
    $nb->setzeMailServer(MAIL_SERVER, '587', 'tls', '', '', false, $jetzt);
    gleich(1, count($nb->technikVerlauf()), 'Unverändert: kein neuer Eintrag');
    $nb->setzeMailServer('', '', 'starttls', '', '', false, $jetzt);
    gleich([false, 'mail_entfernt'], [$nb->mailEingerichtet(), $nb->technikVerlauf(1)[0]['was']], 'Ausgetragen');
});

test('Das Gespräch mit dem Server: STARTTLS, Anmeldung, Absender, Empfänger, Nachricht mit Punkt am Zeilenanfang; ohne Netz', function (): void {
    mailHilfen();
    $nachricht = Mail::nachricht('Kita', MAIL_ABSENDER, MAIL_ELTERN, 'Betreff', "Hallo\n.Punkt\n..zwei", zeit('2026-12-02 07:00'));
    $gut = ['220 smtp.example.org bereit', '250-smtp.example.org', '250-STARTTLS', '250 8BITMIME',
        '220 los', '250-smtp.example.org', '250-AUTH LOGIN PLAIN', '250 SIZE 1000000',
        '235 angemeldet', '250 ok', '250 ok', '354 weiter', '250 angenommen', '221 tschüss'];
    $g = mailGespraech($gut, true, MAIL_BENUTZER, MAIL_PASSWORT, $nachricht);
    gleich(null, $g['fehler'], 'Kein Fehler');
    gleich(1, $g['tls'], 'Nach STARTTLS einmal die Verschlüsselung gestartet');
    $zeilen = explode("\r\n", $g['gesendet']);
    wahr(preg_match('/^EHLO \S+$/', $zeilen[0]) === 1, 'EHLO');
    gleich('STARTTLS', $zeilen[1]);
    wahr(preg_match('/^EHLO \S+$/', $zeilen[2]) === 1, 'EHLO nach STARTTLS');
    gleich('AUTH PLAIN ' . base64_encode("\0" . MAIL_BENUTZER . "\0" . MAIL_PASSWORT), $zeilen[3], 'Anmeldung mit PLAIN');
    gleich(['MAIL FROM:<' . MAIL_ABSENDER . '>', 'RCPT TO:<' . MAIL_ELTERN . '>', 'DATA'], array_slice($zeilen, 4, 3));
    enthaelt("\r\n\r\nHallo\r\n..Punkt\r\n...zwei\r\n.\r\nQUIT\r\n", $g['gesendet'], 'Punkte am Zeilenanfang verdoppelt, Ende mit einem Punkt');
    wahr(strpos($g['gesendet'], MAIL_PASSWORT) === false, 'Das Passwort geht nur kodiert raus');

    // Nur LOGIN: Benutzer und Passwort einzeln.
    $login = ['220 bereit', '250-x', '250-STARTTLS', '250 OK', '220 los', '250-x', '250 AUTH LOGIN', '334 VXNlcm5hbWU6', '334 UGFzc3dvcmQ6', '235 ok',
        '250 ok', '250 ok', '354 weiter', '250 ok', '221 ok'];
    $g = mailGespraech($login, true, MAIL_BENUTZER, MAIL_PASSWORT, $nachricht);
    gleich(null, $g['fehler']);
    $zeilen = explode("\r\n", $g['gesendet']);
    gleich(['AUTH LOGIN', base64_encode(MAIL_BENUTZER), base64_encode(MAIL_PASSWORT)], array_slice($zeilen, 3, 3), 'Anmeldung mit LOGIN');

    // Fehlerfälle des Servers: je eine kurze Art, nie mit Passwort.
    $faelle = [
        'Kein STARTTLS' => [['220 bereit', '250 nur das'], 'Server bietet kein STARTTLS an'],
        'Passwort falsch' => [['220 bereit', '250-x', '250-STARTTLS', '250 OK', '220 los', '250-x', '250 AUTH PLAIN', '535 nein'], 'Anmeldung abgelehnt (535): Benutzer oder Passwort stimmt nicht'],
        'Keine Anmeldung' => [['220 bereit', '250-x', '250-STARTTLS', '250 OK', '220 los', '250 x'], 'Server bietet keine Anmeldung mit PLAIN oder LOGIN an'],
        'Empfänger abgelehnt' => [['220 bereit', '250-x', '250-STARTTLS', '250 OK', '220 los', '250-x', '250 AUTH PLAIN', '235 ok', '250 ok', '550 gibt es nicht'], 'Server antwortet 550 bei Empfänger'],
        'Begrüßung abgelehnt' => [['554 nicht mit dir'], 'Server antwortet 554 bei Begrüßung'],
        'Abbruch' => [['220 bereit'], 'Verbindung abgebrochen'],
        'Unsinn' => [['HTTP/1.1 400 Bad Request'], 'unverständliche Antwort'],
    ];
    foreach ($faelle as $was => [$antworten, $art]) {
        $g = mailGespraech($antworten, true, MAIL_BENUTZER, MAIL_PASSWORT, $nachricht);
        gleich($art, $g['fehler'], $was);
        wahr(strpos((string) $g['fehler'], MAIL_PASSWORT) === false, $was . ': kein Passwort im Fehler');
    }
    // Schweigt der Server, gilt die Grenze der Zeit (im Test kürzer gestellt).
    gleich('keine Antwort in ' . Mail::SEKUNDEN . ' Sekunden', mailGespraech(['220 bereit'], true, MAIL_BENUTZER, MAIL_PASSWORT, $nachricht, true)['fehler'], 'Server schweigt');
});

test('Die Datenbank bekommt keinen neuen Aufbau: Mail sind Zeilen bei den Einstellungen', function (): void {
    mailHilfen();
    $nb = neueApp();
    $schema = static function () use ($nb): array {
        $r = new ReflectionMethod(Notbetreuung::class, 'alle');
        return $r->invoke($nb, "SELECT type, name, sql FROM sqlite_master ORDER BY name");
    };
    $vorher = $schema();
    $stand = $nb->datenbankStand();
    $mit = new MailMitschrift();
    $nb->setzeMailSender($mit);
    $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', MAIL_BENUTZER, MAIL_PASSWORT, false, zeit('2026-12-02 07:00'));
    $nb->setzeMailLeitung('Kita', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, Mail::BETREFF_VORGABE, Mail::TEXT_VORGABE, zeit('2026-12-02 07:00'));
    $nb->mailSenden('eltern', 'Betreff', 'Text', zeit('2026-12-02 07:01'));
    $nb->mailProbe(zeit('2026-12-02 07:02'));
    gleich($vorher, $schema(), 'Aufbau unverändert');
    gleich($stand, $nb->datenbankStand(), 'Stand der Datenbank unverändert');
});

// ------------------------------------------------------------ mit Seiten (php-cgi), nie mit Senden

test('Durch die Seiten: die Technik trägt den Server ein, das Passwort ist danach nirgends zu sehen; die Leitung trägt Absender und Verteiler ein, die Knöpfe stehen da', function (): void {
    mailHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('<h2>Mail (SMTP)</h2>', $technik);
    enthaelt('nicht eingetragen, es geht keine Mail raus.', $technik);

    // Ungültig: ein klarer Satz, nichts gespeichert.
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'mail_server', 'server' => 'https://smtp.example.org', 'port' => '587', 'art' => 'starttls', 'benutzer' => '', 'passwort' => '']));
    gleich('fehler: Trag beim Server nur seinen Namen ein, ohne https:// und ohne Port, zum Beispiel smtp.example.org.', $meldung);
    gleich('', $app->nb()->mailServer());
    // Probe ohne Server: ein Satz, kein Senden.
    gleich('fehler: Trag bitte zuerst den Server ein.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'mail_probe'])));

    // Gültig mit Passwort: gespeichert, das Passwort danach nicht mehr zu sehen.
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'mail_server', 'server' => MAIL_SERVER, 'port' => '465', 'art' => 'tls', 'benutzer' => MAIL_BENUTZER, 'passwort' => MAIL_PASSWORT]));
    enthaelt('ok: Mail ist gespeichert.', $meldung);
    $nb = $app->nb();
    gleich([MAIL_SERVER, 465, 'tls', MAIL_BENUTZER, MAIL_PASSWORT], [$nb->mailServer(), $nb->mailPort(), $nb->mailArt(), $nb->mailBenutzer(), $nb->einstellung('mail_passwort')]);
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('Passwort: ist eingetragen.', $technik);
    enthaelt('Für „Probe senden“ braucht es zuerst die Absender-Adresse der Leitung.', $technik, 'Ohne Absender keine Probe');
    gleich('fehler: Die Probe geht an die Absender-Adresse der Leitung. Die hat sie noch nicht eingetragen.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'mail_probe'])));

    // Die Leitung: Karte da, Absender und nur der Verteiler der Eltern.
    $app->anmelden('l');
    $einst = $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'];
    enthaelt('<h2>Mail</h2>', $einst);
    $felder = ['aktion' => 'mail', 'seite' => 'einstellungen', 'name' => 'Kita Beispiel', 'absender' => MAIL_ABSENDER, 'eltern' => MAIL_ELTERN, 'team' => '',
        'betreff' => Mail::BETREFF_VORGABE, 'text' => Mail::TEXT_VORGABE];
    $antwort = $app->anfrage('l', 'POST', '/admin', ['eltern' => "x@example.org\r\nBcc: y@example.org"] + $felder + ['schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    enthaelt('fehler: Der Verteiler der Eltern ist keine gültige Mail-Adresse.', aussehenMeldung($app, 'l', $antwort), 'Umbruch in der Adresse abgelehnt');
    $antwort = $app->anfrage('l', 'POST', '/admin', $felder + ['schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    enthaelt('ok: Gespeichert. Auf der Seite „Tag“', aussehenMeldung($app, 'l', $antwort));
    gleich([MAIL_ABSENDER, MAIL_ELTERN, ''], [$app->nb()->mailAbsender(), $app->nb()->mailVerteiler('eltern'), $app->nb()->mailVerteiler('team')]);

    // Die Seite „Tag“: der Knopf für die Eltern mit dem Link, keiner für das Team.
    $tag = $app->anfrage('l', 'GET', '/admin')['text'];
    enthaelt('<summary>Mail an die Eltern</summary>', $tag);
    enthaeltNicht('Mail an das Team', $tag);
    $link = Notbetreuung::linkAnzeige($app->nb()->elternLink(nb_jetzt()->format('Y-m-d'), nb_jetzt()));
    enthaelt('/l/' . $link, substr($tag, (int) strpos($tag, '<textarea name="text"')), 'Der Link des Tages im Text der Mail');

    // Senden, das vor dem Senden abgelehnt wird (nie ein echter Server): Team ohne Verteiler,
    // unbekannter Verteiler, alter Link, leerer Betreff, Umbruch im Betreff.
    $heute = nb_jetzt()->format('Y-m-d');
    $senden = ['aktion' => 'mail_senden', 'seite' => 'tag', 'an' => 'eltern', 'link_datum' => $heute, 'betreff' => 'Betreff', 'text' => 'Text'];
    $faelle = [
        'Team ohne Verteiler' => [['an' => 'team'], 'fehler: Für das Team ist kein Verteiler eingetragen.'],
        'Unbekannter Verteiler' => [['an' => 'alle'], 'fehler: Diesen Verteiler gibt es nicht.'],
        'Fremde Adresse statt Verteiler' => [['an' => 'fremd@example.org'], 'fehler: Diesen Verteiler gibt es nicht.'],
        'Alter Link' => [['link_datum' => nb_tag_weiter($heute, -1)], 'fehler: Dieser Link gilt nicht mehr.'],
        'Leerer Betreff' => [['betreff' => ''], 'fehler: Schreib bitte einen Betreff.'],
        'Umbruch im Betreff' => [['betreff' => "Rot\r\nBcc: fremd@example.org"], 'fehler: Der Betreff darf nur eine Zeile haben.'],
        'Leerer Text' => [['text' => ' '], 'fehler: Schreib bitte einen Text für die Mail.'],
    ];
    foreach ($faelle as $was => [$anders, $erwartet]) {
        $antwort = $app->anfrage('l', 'POST', '/admin', $anders + $senden + ['schutz' => $app->schutz('l', '/admin')]);
        enthaelt($erwartet, aussehenMeldung($app, 'l', $antwort), $was);
    }
    gleich('', $app->nb()->einstellung('mail_fehler'), 'Nichts versucht zu senden');
    foreach ($app->nb()->technikVerlauf() as $eintrag) {
        wahr(!in_array($eintrag['was'], ['mail_eltern', 'mail_team', 'mail_eltern_fehler', 'mail_team_fehler', 'mail_probe'], true), 'Kein Senden im Verlauf');
    }

    // Auf keiner Seite steht das Passwort, nicht in der Sicherung.
    foreach ([['t', '/technik'], ['l', '/admin'], ['l', '/admin?seite=einstellungen'], ['e', '/datenschutz']] as [$geraet, $weg]) {
        enthaeltNicht(MAIL_PASSWORT, $app->anfrage($geraet, 'GET', $weg)['text'], 'Kein Passwort auf ' . $weg);
    }
    $sicherung = technikRoh($app, 't', '/technik', ['aktion' => 'sicherung']);
    wahr(technikIstDatei($sicherung), 'Die Sicherung kommt als Datei');
    wahr(strpos($sicherung['text'], MAIL_PASSWORT) === false, 'Kein Passwort in der Datensicherung');
});

test('Durch die Seiten: die Leitung kann den Server nicht setzen, die Technik keine Mail an die Verteiler schicken; ohne Anmeldung oder Formular-Schutz nichts', function (): void {
    mailHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    $app = technikApp($cgi);
    $app->anfrage('fremd', 'GET', '/technik');
    $app->nb()->setzeMailServer(MAIL_SERVER, '587', 'starttls', MAIL_BENUTZER, MAIL_PASSWORT, false, zeit('2026-12-02 07:00'));
    $stand = static function () use ($app): array {
        $nb = $app->nb();
        $werte = [];
        foreach (['mail_server', 'mail_port', 'mail_art', 'mail_benutzer', 'mail_passwort', 'mail_absender', 'mail_eltern', 'mail_team', 'mail_fehler', 'technik_verlauf'] as $name) {
            $werte[$name] = $nb->einstellung($name);
        }
        return $werte;
    };
    $vorher = $stand();
    $server = ['aktion' => 'mail_server', 'server' => 'fremd.example.org', 'port' => '25', 'art' => 'starttls', 'benutzer' => 'fremd', 'passwort' => 'fremd_erfunden'];
    $leitung = ['aktion' => 'mail', 'name' => 'Fremd', 'absender' => 'fremd@example.org', 'eltern' => 'fremd@example.org', 'team' => '', 'betreff' => 'B', 'text' => 'T'];
    $senden = ['aktion' => 'mail_senden', 'an' => 'eltern', 'link_datum' => nb_jetzt()->format('Y-m-d'), 'betreff' => '', 'text' => 'T'];

    // Die Leitung baut die Anfrage der Technik nach: unbekannter Schritt.
    $app->anmelden('l');
    $antwort = $app->anfrage('l', 'POST', '/admin', $server + ['seite' => 'einstellungen', 'schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    gleich('fehler: Unbekannter Schritt.', aussehenMeldung($app, 'l', $antwort));
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'l', technikRoh($app, 'l', '/technik', $server, '/admin')), 'Mit Sitzung der Leitung an /technik');
    // Die Technik kann die Schritte der Leitung nicht.
    technikAnmelden($app, 't');
    gleich('fehler: Unbekannter Schritt.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', $leitung)));
    gleich('fehler: Unbekannter Schritt.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', $senden)));
    // Ohne Sitzung, mit gültigem Schutz.
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', technikRoh($app, 'fremd', '/technik', $server)));
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', technikRoh($app, 'fremd', '/technik', ['aktion' => 'mail_probe'])));
    $app->anfrage('fremd', 'GET', '/admin');
    foreach ([$leitung, $senden] as $felder) {
        $antwort = $app->anfrage('fremd', 'POST', '/admin', $felder + ['seite' => 'einstellungen', 'schutz' => $app->schutz('fremd', '/admin')]);
        enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', $antwort));
    }
    // Mit Sitzung, ohne gültigen Schutz.
    enthaelt('Das Formular war abgelaufen', aussehenMeldung($app, 't', $app->anfrage('t', 'POST', '/technik', $server + ['schutz' => str_repeat('a', 64)])));
    enthaelt('Das Formular war abgelaufen', aussehenMeldung($app, 'l', $app->anfrage('l', 'POST', '/admin', $leitung + ['seite' => 'einstellungen', 'schutz' => str_repeat('a', 64)])));
    $app->anfrage('l', 'POST', '/admin', $leitung + ['seite' => 'einstellungen']);
    gleich($vorher, $stand(), 'Nichts geändert, nichts im Verlauf');
});
