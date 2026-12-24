<?php
// Mail an die Verteiler (Eltern, Team) mit dem Link des Tages.
//
// - Springt ein Tag auf Rot, geht die Mail von selbst an beide Verteiler, je
//   Verteiler eine eigene: einmal je Datum, bei einem Zeitraum einmal für die
//   Strecke; liegt der Tag weiter weg als morgen, am Vortag. Den Link der
//   Eltern bekommen nur die Eltern; das Team den Team-Link oder keinen.
// - Der Betreff ist fest („Notbetreuung 08.12.2026“); Text und Abbinder setzt
//   die Leitung, den Link setzt die App fett dazwischen (multipart/alternative).
// - Ein Fehler beim Senden hält das Auslösen nicht auf; die Seite „Tag“ zeigt
//   ihn, „Nochmal senden“ schickt dieselbe Mail noch einmal.
// - Alte Vorlagen mit {link} werden ohne Verlust in Text und Abbinder geteilt.
// - Den Server trägt die Technik ein; das Passwort steht danach auf keiner
//   Seite, nicht in der Datensicherung, nicht im Verlauf. Die Technik hat kein
//   Feld für Text, Abbinder oder Betreff.
// - Kein Zeilenumbruch in Betreff, Name oder Adresse (keine eingeschleusten
//   Kopfzeilen).
// - Das Gespräch mit dem Server (EHLO, STARTTLS, AUTH, MAIL, RCPT, DATA) über
//   ein lokales Paar von Strömen, ohne Netz.
// - Die Datenbank bekommt keinen neuen Aufbau.
//
// Kein Test schickt eine echte Mail und keiner ruft einen echten Server auf:
// Notbetreuung::setzeMailSender ersetzt das Senden, und durch die Seiten (php-cgi)
// geht nur, was vor dem Senden abgelehnt wird (dort wird nie ein Tag rot, solange
// ein Verteiler eingetragen ist). Nur erfundene Namen und Werte, Adressen nur
// unter example.org und .test.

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

const MAIL_ADRESSE_APP = 'https://notbetreuung.test';

/** Ein Sender, der nur aufschreibt, was gesendet würde. */
final class MailMitschrift
{
    /** @var array<int,array{smtp:array,name:string,von:string,an:string,betreff:string,text:string,html:?string}> */
    public array $gesendet = [];
    public ?Throwable $fehler = null;
    /** Nur an diese Adresse scheitert das Senden (mit $fehler); null = an jede. */
    public ?string $fehlerAn = null;

    public function __invoke(array $smtp, string $name, string $von, string $an, string $betreff, string $text, ?string $html = null): void
    {
        $this->gesendet[] = ['smtp' => $smtp, 'name' => $name, 'von' => $von, 'an' => $an, 'betreff' => $betreff, 'text' => $text, 'html' => $html];
        if ($this->fehler !== null && ($this->fehlerAn === null || $this->fehlerAn === $an)) {
            throw $this->fehler;
        }
    }

    /** @return array<int,string> an welche Adressen gesendet wurde */
    public function an(): array
    {
        return array_column($this->gesendet, 'an');
    }
}

/**
 * Eine App mit erfundenen Kindern, Mitschrift statt Senden, der Adresse der App
 * (wie sie Web bei Schritten der Leitung setzt), auf Wunsch mit Server und
 * Leitung (Absender, beide Verteiler, Text und Abbinder wie vorgeschlagen).
 */
function mailApp(bool $server = true, bool $leitung = true, ?MailMitschrift &$mit = null): Notbetreuung
{
    $nb = neueApp();
    $mit = new MailMitschrift();
    $nb->setzeMailSender($mit);
    $nb->setzeAdresse(MAIL_ADRESSE_APP);
    beispielKinder($nb, 4, 4, 6);
    if ($server) {
        $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', MAIL_BENUTZER, MAIL_PASSWORT, false, zeit('2026-12-01 09:00'));
        if ($leitung) {
            $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, zeit('2026-12-01 09:01'));
        }
    }
    return $nb;
}

/** Die Meldung zu einem abgelehnten Mail-Formular: die Seite kommt gleich als Antwort, ohne Weiterleitung. */
function mailAbgelehnt(array $antwort): string
{
    gleich(200, $antwort['status'], 'Abgelehnt: die Seite kommt gleich');
    wahr(preg_match('~<p class="meldung (ok|fehler)" role="status">(.*?)</p>~s', $antwort['text'], $m) === 1, 'Mit einer Meldung');
    return $m[1] . ': ' . html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
}

/** Der Link für die Eltern zu $datum, wie er in der Mail steht. */
function mailLink(Notbetreuung $nb, string $datum, string $wann): string
{
    return MAIL_ADRESSE_APP . '/l/' . Notbetreuung::linkAnzeige($nb->elternLink($datum, zeit($wann)));
}

/** Ein Teil einer Nachricht (text/plain oder text/html), quoted-printable entschlüsselt. */
function mailTeil(string $nachricht, string $art): string
{
    wahr(preg_match('~Content-Type: ' . preg_quote($art, '~') . '; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n(.*?)\r\n--=_~s', $nachricht, $m) === 1, 'Teil ' . $art);
    return str_replace("\r\n", "\n", quoted_printable_decode($m[1]));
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

test('Fester Betreff: „Notbetreuung“ und das Datum, eine Konstante; die Leitung hat kein Feld dafür', function (): void {
    mailHilfen();
    gleich('Notbetreuung {datum}', Mail::BETREFF, 'Die Konstante');
    gleich('Notbetreuung 08.12.2026', Mail::betreff('2026-12-08'), 'Das Beispiel aus dem Auftrag');
    gleich('Notbetreuung 02.12.2026', mailApp()->mailEntwurf('2026-12-02', 'https://notbetreuung.test/l/x')['betreff']);
    $einst = mailAnsicht(mailApp())->adminEinstellungen('http://notbetreuung.test/', null);
    enthaelt('Betreff (setzt die App, fest): „Notbetreuung“ und das Datum des roten Tages, zum Beispiel <strong>Notbetreuung 03.12.2026</strong>; '
        . 'sind mehrere Tage auf einmal rot, der erste bis letzte Tag, zum Beispiel <strong>Notbetreuung 03.12. bis 05.12.2026</strong>.', $einst);
    enthaelt('Damit kannst du im Mailprogramm eine Filterregel anlegen', $einst);
    enthaeltNicht('name="betreff"', $einst, 'Kein Feld für den Betreff');
});

test('Betreff bei mehreren roten Tagen: der erste bis letzte Tag, das Jahr nur am Ende, über den Jahreswechsel bei beiden', function (): void {
    mailHilfen();
    // Ein Tag: wie bisher.
    gleich('Notbetreuung 08.12.2026', Mail::betreff('2026-12-08', null));
    gleich('Notbetreuung 08.12.2026', Mail::betreff('2026-12-08', '2026-12-08'), 'Letzter Tag = erster Tag');
    gleich('Notbetreuung 08.12.2026', Mail::betreff('2026-12-08', '2026-12-07'), 'Ein letzter Tag davor zählt nicht');
    gleich('Notbetreuung 08.12.2026', Mail::betreff('2026-12-08', 'kein Datum'), 'Ein ungültiger letzter Tag zählt nicht');
    // Strecke im selben Jahr: der erste Tag ohne Jahr.
    gleich('Notbetreuung 08.12. bis 10.12.2026', Mail::betreff('2026-12-08', '2026-12-10'), 'Das Beispiel aus dem Auftrag');
    gleich('Notbetreuung 28.01. bis 02.02.2027', Mail::betreff('2027-01-28', '2027-02-02'), 'Über ein Monatsende');
    // Über den Jahreswechsel: das Jahr bei beiden.
    gleich('Notbetreuung 30.12.2026 bis 02.01.2027', Mail::betreff('2026-12-30', '2027-01-02'), 'Das Beispiel aus dem Auftrag');
    $link = 'https://notbetreuung.test/l/x';
    gleich('Notbetreuung 30.12.2026 bis 04.01.2027', mailApp()->mailEntwurf('2026-12-30', $link, '2027-01-04')['betreff'], 'Der Entwurf');
    gleich('Notbetreuung 02.12.2026', mailApp()->mailEntwurf('2026-12-02', $link, '2026-12-01')['betreff'], 'Der Entwurf, letzter Tag davor');
    // Der Anfang bleibt für Filterregeln immer gleich.
    foreach ([Mail::betreff('2026-12-08'), Mail::betreff('2026-12-08', '2026-12-10'), Mail::betreff('2026-12-30', '2027-01-02')] as $betreff) {
        wahr(strpos($betreff, 'Notbetreuung ') === 0, 'Anfang „Notbetreuung “: ' . $betreff);
    }
    // Hilfe und FAQ nennen beide Formen.
    enthaelt('„Notbetreuung 08.12.2026“', Ansicht::MAIL_BETREFF_SATZ);
    enthaelt('„Notbetreuung 08.12. bis 10.12.2026“', Ansicht::MAIL_BETREFF_SATZ);
});

test('Strecke über den Jahreswechsel: eine Mail, Betreff mit Jahr bei beiden Tagen', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $ergebnis = $nb->zeitraumAusloesen('2026-12-30', '2027-01-05', 'U3', 2, zeit('2026-12-30 07:00'));
    $letzter = $ergebnis['angelegt'][count($ergebnis['angelegt']) - 1];
    wahr(substr($letzter, 0, 4) === '2027', 'Der letzte Tag liegt im neuen Jahr: ' . $letzter);
    gleich([MAIL_ELTERN, MAIL_TEAM], $mit->an(), 'Eine Mail je Verteiler');
    gleich('Notbetreuung 30.12.2026 bis ' . nb_datum_kurz($letzter), $mit->gesendet[0]['betreff']);
    gleich($mit->gesendet[0]['betreff'], $mit->gesendet[1]['betreff'], 'Beide Verteiler gleich');
});

test('Bei Rot von selbst: je Verteiler eine eigene Mail, fester Betreff, mit den Angaben der Technik; im Verlauf nur wann und an wen', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:40');
    $tagId = $nb->ausloesen('2026-12-02', 'U3', 2, $jetzt);
    gleich('rot', $nb->ampel('2026-12-02'));
    gleich([MAIL_ELTERN, MAIL_TEAM], $mit->an(), 'Je Verteiler eine eigene Mail, keine Adresse der anderen Liste');
    [$eltern, $team] = $mit->gesendet;
    gleich([MAIL_ABSENDER, 'Kita Beispiel', 'Notbetreuung 02.12.2026'], [$eltern['von'], $eltern['name'], $eltern['betreff']]);
    gleich($eltern['betreff'], $team['betreff'], 'Derselbe Betreff');
    $link = mailLink($nb, '2026-12-02', '2026-12-02 07:40');
    enthaeltNicht($link, $team['text'] . $team['html'], 'Das Team bekommt den Link der Eltern nicht');
    gleich("Hallo,\n\nfür Mittwoch, 2. Dezember 2026 ist die Notbetreuung ausgelöst (U3). Hier ist der Link dazu. Gib ihn bitte nicht weiter.\n\n"
        . $link . "\n\nViele Grüße\nDie Leitung", $eltern['text'], 'Text, Link, Abbinder');
    enthaelt('<p><strong><a href="' . $link . '">' . $link . '</a></strong></p>', (string) $eltern['html'], 'Der Link fett im HTML-Teil');
    gleich(['server' => MAIL_SERVER, 'port' => 587, 'art' => 'starttls', 'benutzer' => MAIL_BENUTZER, 'passwort' => MAIL_PASSWORT], $eltern['smtp'], 'Die Angaben der Technik');

    // Im Verlauf: wann und an welchen Verteiler, nie Text, Betreff, Adresse oder Passwort.
    $verlauf = $nb->technikVerlauf(2);
    gleich(['mail_team', 'mail_eltern'], [$verlauf[0]['was'], $verlauf[1]['was']]);
    gleich('2026-12-02 07:40:00', $verlauf[0]['zeit']);
    $roh = $nb->einstellung('technik_verlauf');
    foreach (['Notbetreuung', 'Hallo', MAIL_ELTERN, MAIL_TEAM, MAIL_PASSWORT, 'https://'] as $nicht) {
        enthaeltNicht($nicht, $roh, 'Nicht im Verlauf');
    }
    enthaelt('Mail an die Eltern gesendet', mailAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null), 'Die Leitung sieht es unter „Schritte der Technik“');
    enthaelt('Mail an das Team gesendet', mailTechnikSeite($nb), 'Die Technik sieht es');

    // Die Seite „Tag“: der Stand statt der Formulare, dazu „Nochmal senden“.
    $tag = mailAnsicht($nb, '2026-12-02 07:45')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP);
    enthaelt('<p class="leise">Mail gesendet um 07:40 Uhr an die Eltern und das Team.</p>', $tag);
    enthaelt('name="aktion" value="mail_nochmal"', $tag);
    enthaelt('>Nochmal senden</button>', $tag);
    enthaeltNicht('<details class="mail">', $tag, 'Keine Formulare für die Mail mehr');
    enthaeltNicht('name="betreff"', $tag, 'Kein Feld für den Betreff');
    enthaelt('Zuletzt per Mail: 02.12.2026, 07:40 Uhr an das Team · 02.12.2026, 07:40 Uhr an die Eltern', $tag, 'Beim Link auf der Seite „Tag“');
    wahr($tagId > 0, 'Der Tag ist angelegt');
});

test('Mail an das Team: nie der Link der Eltern; mit Team-Link steht der darin, ohne keiner; die Mail an die Eltern bleibt, wie sie war', function (): void {
    mailHilfen();
    $elternLinks = static function (string $mail): int {
        return preg_match_all('~/l/~', $mail);
    };

    // Ohne Team-Link: die Mail ans Team hat den Text und den Abbinder, aber keinen Link.
    $nb = mailApp(true, true, $mit);
    $nb->ausloesen('2026-12-02', 'U3', 2, zeit('2026-12-02 07:40'));
    [$eltern, $team] = $mit->gesendet;
    gleich([MAIL_ELTERN, MAIL_TEAM], [$eltern['an'], $team['an']]);
    $link = mailLink($nb, '2026-12-02', '2026-12-02 07:40');
    gleich("Hallo,\n\nfür Mittwoch, 2. Dezember 2026 ist die Notbetreuung ausgelöst (U3). Hier ist der Link dazu. Gib ihn bitte nicht weiter.\n\n"
        . $link . "\n\nViele Grüße\nDie Leitung", $eltern['text'], 'Die Mail an die Eltern unverändert');
    gleich("Hallo,\n\nfür Mittwoch, 2. Dezember 2026 ist die Notbetreuung ausgelöst (U3). Hier ist der Link dazu. Gib ihn bitte nicht weiter.\n\n"
        . Mail::TEAM_OHNE_LINK_SATZ . "\n\nViele Grüße\nDie Leitung", $team['text'], 'Ans Team: derselbe Text, statt des Links ein Satz');
    gleich(0, $elternLinks($team['text'] . $team['html']), 'Kein Link der Eltern ans Team');
    gleich(0, preg_match_all('~https?://~', $team['text'] . $team['html']), 'Ohne Team-Link gar kein Link');
    enthaelt('<p>' . e(Mail::TEAM_OHNE_LINK_SATZ) . '</p>', (string) $team['html']);
    $tag = mailAnsicht($nb, '2026-12-02 07:45')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP);
    enthaelt('Die Mail an das Team hat denselben Text, aber keinen Link', $tag, 'Die Seite „Tag“ sagt, was das Team bekommt');
    enthaelt('Darunter in der Mail an die Eltern, nur zum Ansehen:', $tag);

    // Mit Team-Link: er steht fett darin, mit dem festen Satz davor; „Nochmal senden“ gibt jedem seine eigene Mail.
    $code = $nb->teamLinkNeu(zeit('2026-12-02 07:50'));
    $teamLink = MAIL_ADRESSE_APP . '/team/' . $code;
    $nb->mailNochmal('2026-12-02', zeit('2026-12-02 07:55'));
    [$eltern2, $team2] = array_slice($mit->gesendet, 2);
    gleich([MAIL_ELTERN, MAIL_TEAM], [$eltern2['an'], $team2['an']]);
    gleich($eltern['text'], $eltern2['text'], 'Nochmal: die Eltern bekommen ihre Mail wie zuvor');
    enthaelt("\n\n" . Mail::TEAM_LINK_SATZ . "\n" . $teamLink . "\n\nViele Grüße", $team2['text'], 'Der Team-Link mit dem Satz davor');
    enthaelt('<p><strong><a href="' . $teamLink . '">' . $teamLink . '</a></strong></p>', (string) $team2['html'], 'Der Team-Link fett und klickbar');
    gleich(0, $elternLinks($team2['text'] . $team2['html']), 'Nochmal: kein Link der Eltern ans Team');
    enthaeltNicht('/team/', $eltern2['text'] . $eltern2['html'], 'Die Eltern bekommen den Team-Link nicht');
    $tag = mailAnsicht($nb, '2026-12-02 08:00')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP);
    enthaelt('statt dieses Links aber den Team-Link, der nur zum Lesen ist', $tag);

    // Das Nachholen (der Tag liegt weiter weg als morgen): auch dort jedem seine eigene Mail.
    $nb2 = mailApp(true, true, $mit2);
    $code2 = $nb2->teamLinkNeu(zeit('2026-12-02 06:00'));
    $nb2->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-02 07:00'));
    gleich([], $mit2->gesendet, 'Noch kein Link, noch keine Mail');
    $nb2->schliessen(zeit('2026-12-06 00:05'));
    [$e, $t] = $mit2->gesendet;
    gleich([MAIL_ELTERN, MAIL_TEAM], [$e['an'], $t['an']]);
    enthaelt(mailLink($nb2, '2026-12-07', '2026-12-06 00:05'), $e['text'], 'Die Eltern mit ihrem Link');
    gleich(0, $elternLinks($t['text'] . $t['html']), 'Nachgeholt: kein Link der Eltern ans Team');
    enthaelt(MAIL_ADRESSE_APP . '/team/' . $code2, $t['text'], 'Nachgeholt: der Team-Link');

    // Nur das Team eingetragen: keine Mail mit dem Link der Eltern, auch nicht beim Fehler-Nochmal.
    $nb3 = mailApp(true, false, $mit3);
    $nb3->setzeMailLeitung('', MAIL_ABSENDER, '', MAIL_TEAM, Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, zeit('2026-12-01 09:00'));
    $nb3->ausloesen('2026-12-02', 'U3', 2, zeit('2026-12-02 07:00'));
    gleich([MAIL_TEAM], $mit3->an());
    gleich(0, $elternLinks($mit3->gesendet[0]['text'] . $mit3->gesendet[0]['html']), 'Nur das Team: kein Link der Eltern');
});

test('Nur einmal je Datum: der zweite Bereich, Gelb, freie Plätze und Sperren schicken keine neue; ein neuer roter Tag schon', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->setzeGelb('2026-12-02', true, 'Vielleicht', '2026-12-02');
    gleich([], $mit->gesendet, 'Gelb schickt keine Mail');
    $tagId = $nb->ausloesen('2026-12-02', 'U3', 2, $jetzt);
    gleich(2, count($mit->gesendet));
    $nb->ausloesen('2026-12-02', 'UE3', 2, $jetzt->modify('+5 minutes'));
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $nb->schritt($tagId, $sicher[0], 'abgabe', 'eltern', $jetzt);
    $nb->sperren($tagId, $jetzt);
    $nb->schliessen($jetzt->modify('+1 hour'));
    gleich(2, count($mit->gesendet), 'Für dasselbe Datum keine zweite Mail');
    gleich(null, $nb->mailBeiRot('2026-12-02', $jetzt), 'Auch ein zweiter Aufruf nicht');
    // Ein Tag, der nicht rot ist: nichts.
    gleich(null, $nb->mailBeiRot('2026-12-03', $jetzt));
    // Der nächste rote Tag bekommt seine eigene Mail.
    $nb->ausloesen('2026-12-03', 'U3', 2, $jetzt);
    gleich(['Notbetreuung 03.12.2026', 'Notbetreuung 03.12.2026'], array_column(array_slice($mit->gesendet, 2), 'betreff'));
    // Läuft das Senden gerade (in einer anderen Anfrage), geht nichts doppelt raus.
    $nb->setze('mail_gesendet', (string) json_encode(['2026-12-02' => ['zeit' => '2026-12-02 07:59:30', 'bis' => '2026-12-02', 'an' => ['eltern' => 'sendet', 'team' => 'sendet'], 'fehler' => '']]));
    gleich(null, $nb->mailBeiRot('2026-12-02', zeit('2026-12-02 08:00')), 'Sperre gegen doppeltes Senden');
    gleich(4, count($mit->gesendet));
});

test('Strecke: mehrere Tage auf einmal: eine Mail je Verteiler, Betreff mit dem ersten bis letzten Tag, der Text nennt den ersten bis letzten; der Stand gilt für jeden Tag', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $ergebnis = $nb->zeitraumAusloesen('2026-12-02', '2026-12-08', 'U3', 2, $jetzt);
    gleich(['2026-12-02', '2026-12-03', '2026-12-04', '2026-12-07', '2026-12-08'], $ergebnis['angelegt']);
    gleich('2026-12-02', $ergebnis['mail']);
    gleich([MAIL_ELTERN, MAIL_TEAM], $mit->an(), 'Eine Mail je Verteiler für die ganze Strecke');
    gleich('Notbetreuung 02.12. bis 08.12.2026', $mit->gesendet[0]['betreff'], 'Der erste bis letzte Tag im Betreff');
    gleich($mit->gesendet[0]['betreff'], $mit->gesendet[1]['betreff'], 'Beide Verteiler gleich');
    enthaelt('für Mittwoch, 2. Dezember 2026 bis Dienstag, 8. Dezember 2026 ist die Notbetreuung ausgelöst (U3)', $mit->gesendet[0]['text']);
    enthaelt(mailLink($nb, '2026-12-02', '2026-12-02 07:00'), $mit->gesendet[0]['text'], 'Der Link gilt für die ganze Strecke');
    gleich('2026-12-02', $nb->mailStandAm('2026-12-07')['datum'] ?? null, 'Ein späterer Tag der Strecke gehört zur selben Mail');
    $tag = mailAnsicht($nb, '2026-12-03 07:00')->adminTag('2026-12-03', '2026-12-03', null, MAIL_ADRESSE_APP);
    enthaelt('Mail gesendet am 02.12.2026 um 07:00 Uhr an die Eltern und das Team.', $tag, 'Am nächsten Tag: mit Datum');

    // „Nochmal senden“ an einem späteren Tag der Strecke: derselbe Betreff wie die erste Mail.
    $nb->mailNochmal('2026-12-03', zeit('2026-12-03 07:00'));
    gleich([MAIL_ELTERN, MAIL_TEAM], array_slice($mit->an(), 2), 'Nochmal an beide');
    gleich(['Notbetreuung 02.12. bis 08.12.2026', 'Notbetreuung 02.12. bis 08.12.2026'], array_column(array_slice($mit->gesendet, 2), 'betreff'), 'Derselbe Betreff wie die erste Mail');
    enthaelt('für Mittwoch, 2. Dezember 2026 bis Dienstag, 8. Dezember 2026', $mit->gesendet[2]['text'], 'Derselbe Text');
    $mit->gesendet = array_slice($mit->gesendet, 0, 2);

    // Ein Zeitraum für den anderen Bereich über schon gemailte Tage: die Mail für den ersten neuen Tag.
    $nb->ausloesen('2026-12-09', 'UE3', 2, $jetzt);
    gleich(2, count($mit->gesendet), 'Weiter weg als morgen: noch keine Mail');
    $ergebnis = $nb->zeitraumAusloesen('2026-12-02', '2026-12-03', 'UE3', 2, $jetzt);
    gleich(null, $ergebnis['mail'], 'Beide Tage gehören zur Strecke, die ihre Mail schon hat (einmal je Datum, nicht je Bereich)');
    $nb->ausloesen('2026-12-04', 'UE3', 2, $jetzt);
    gleich(2, count($mit->gesendet), 'Auch ein einzelner Tag der Strecke nicht');
});

test('Weiter weg als morgen: die Mail wartet auf den Link und geht am Vortag raus; ist der Tag nicht mehr rot, entfällt sie', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-02 07:00'));
    gleich([], $mit->gesendet, 'Noch kein Link, noch keine Mail');
    gleich(['eltern' => 'wartet', 'team' => 'wartet'], $nb->mailStandAm('2026-12-07')['an'] ?? null);
    gleich('Die Mail an die Eltern und das Team geht am 06.12.2026 raus, sobald es den Link gibt.',
        Ansicht::mailStandSatz((array) $nb->mailStandAm('2026-12-07'), zeit('2026-12-02 07:00')));
    $nb->schliessen(zeit('2026-12-05 23:59'));
    gleich([], $mit->gesendet, 'Zwei Tage vorher noch nicht');
    // Der erste Aufruf am Vortag (oder der tägliche Lauf) schickt sie, mit dem Link für morgen.
    $nb->schliessen(zeit('2026-12-06 00:05'));
    gleich([MAIL_ELTERN, MAIL_TEAM], $mit->an());
    gleich('Notbetreuung 07.12.2026', $mit->gesendet[0]['betreff']);
    enthaelt(mailLink($nb, '2026-12-07', '2026-12-06 00:05'), $mit->gesendet[0]['text']);
    $nb->schliessen(zeit('2026-12-06 08:00'));
    gleich(2, count($mit->gesendet), 'Nur einmal');
    gleich(['eltern' => 'gesendet', 'team' => 'gesendet'], $nb->mailStandAm('2026-12-07')['an'] ?? null);

    // Ein roter Tag, der vor dem Vortag wieder aufgehoben wird: keine Mail.
    $tagId = $nb->ausloesen('2026-12-14', 'U3', 2, zeit('2026-12-06 08:00'));
    $nb->tagLoeschen($tagId, zeit('2026-12-08 08:00'));
    $nb->schliessen(zeit('2026-12-13 07:00'));
    gleich(2, count($mit->gesendet), 'Nicht mehr rot: die Mail entfällt');
    gleich([], $nb->mailStandAm('2026-12-14')['an'] ?? [], 'und wartet nicht mehr');
});

test('Fehler: das Auslösen geht trotzdem, die Seite „Tag“ zeigt den Fehler, „Nochmal senden“ schickt nur an den gescheiterten Verteiler', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $mit->fehler = new MailFehler('Server antwortet 550 bei Empfänger');
    $mit->fehlerAn = MAIL_TEAM;
    $tagId = $nb->ausloesen('2026-12-02', 'U3', 2, $jetzt);
    wahr($nb->tagNachId($tagId) !== null && $nb->ampel('2026-12-02') === 'rot', 'Der Tag ist trotzdem rot');
    gleich(['eltern' => 'gesendet', 'team' => 'fehler'], $nb->mailStandAm('2026-12-02')['an'] ?? null);
    gleich(['zeit' => '2026-12-02 07:00:00', 'art' => 'Server antwortet 550 bei Empfänger'], $nb->mailLetzterFehler());
    gleich('mail_team_fehler', $nb->technikVerlauf(1)[0]['was']);
    $tag = mailAnsicht($nb, '2026-12-02 07:05')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP);
    enthaelt('<p class="meldung fehler">Mail gesendet um 07:00 Uhr an die Eltern. Mail an das Team nicht gesendet: Server antwortet 550 bei Empfänger.</p>', $tag);
    enthaelt('Zuletzt per Mail: 02.12.2026, 07:00 Uhr an das Team (nicht gesendet)', $tag);
    $technik = mailTechnikSeite($nb);
    enthaelt('Letzter Fehler beim Senden: 02.12.2026, 07:00 Uhr: Server antwortet 550 bei Empfänger.', mailTechnikKarte($technik));
    enthaelt('Mail an das Team nicht gesendet, Fehler beim Senden', $technik);

    // Scheitert es wieder, ein Satz für die Leitung; klappt es, nur an das Team.
    gleich('Die Mail ist nicht an alle gesendet. Den Fehler siehst du oben bei der Mail. Versuch es später noch einmal oder schick den Link selbst.',
        wirft(static function () use ($nb): void {
            $nb->mailNochmal('2026-12-02', zeit('2026-12-02 07:10'));
        }));
    gleich([MAIL_ELTERN, MAIL_TEAM, MAIL_TEAM], $mit->an(), 'Nur an den gescheiterten Verteiler');
    $mit->fehler = null;
    $nb->mailNochmal('2026-12-02', zeit('2026-12-02 07:20'));
    gleich([MAIL_ELTERN, MAIL_TEAM, MAIL_TEAM, MAIL_TEAM], $mit->an());
    gleich(['eltern' => 'gesendet', 'team' => 'gesendet'], $nb->mailStandAm('2026-12-02')['an'] ?? null);
    gleich($mit->gesendet[1]['text'], $mit->gesendet[3]['text'], 'Dieselbe feste Mail an das Team');
    // Alles gesendet: „Nochmal senden“ schickt an beide.
    $nb->mailNochmal('2026-12-02', zeit('2026-12-02 07:30'));
    gleich([MAIL_ELTERN, MAIL_TEAM], array_slice($mit->an(), 4));
    gleich('mail_team', $nb->technikVerlauf(1)[0]['was']);
    gleich('mail_nochmal', $nb->technikVerlauf(3)[2]['was'], '„Nochmal senden“ steht im Verlauf');
    // Nur für heute und morgen, nur bei Rot.
    gleich('Dieser Link gilt nicht mehr. Lade die Seite bitte neu.', wirft(static function () use ($nb): void {
        $nb->mailNochmal('2026-12-01', zeit('2026-12-02 07:30'));
    }));
    gleich('An diesem Tag ist keine Notbetreuung ausgelöst. Die Mail geht nur bei Rot raus.', wirft(static function () use ($nb): void {
        $nb->mailNochmal('2026-12-03', zeit('2026-12-02 07:30'));
    }));

    // Ein anderer Fehler: eine allgemeine Art, nie seine Meldung (sie könnte das Passwort enthalten).
    $mit->fehler = new RuntimeException('geheim ' . MAIL_PASSWORT);
    $mit->fehlerAn = null;
    $nb->ausloesen('2026-12-03', 'U3', 2, zeit('2026-12-02 08:00'));
    gleich('Fehler beim Senden', $nb->mailLetzterFehler()['art'] ?? null);
    enthaeltNicht(MAIL_PASSWORT, $nb->einstellung('mail_fehler'));
    enthaeltNicht(MAIL_PASSWORT, $nb->einstellung('mail_gesendet'));
    enthaeltNicht(MAIL_PASSWORT, mailTechnikSeite($nb));
    // Das nächste Auslösen an diesem Datum versucht es noch einmal (wie Ntfy).
    $mit->fehler = null;
    $nb->ausloesen('2026-12-03', 'UE3', 2, zeit('2026-12-02 08:10'));
    gleich(['eltern' => 'gesendet', 'team' => 'gesendet'], $nb->mailStandAm('2026-12-03')['an'] ?? null);

    // Ohne Adresse der App (nie ein Schritt der Leitung im Netz): kein Link, also keine Mail, ein Fehler.
    $ohne = neueApp();
    $ohne->setzeMailSender($mit2 = new MailMitschrift());
    $ohne->setzeMailServer(MAIL_SERVER, '587', 'starttls', '', '', false, $jetzt);
    $ohne->setzeMailLeitung('', MAIL_ABSENDER, MAIL_ELTERN, '', Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, $jetzt);
    beispielKinder($ohne, 2, 2, 2);
    $ohne->ausloesen('2026-12-02', 'U3', 1, $jetzt);
    gleich([], $mit2->gesendet);
    gleich('Adresse der App unbekannt', $ohne->mailStandAm('2026-12-02')['fehler'] ?? null);

    // Probe der Technik: an die Absender-Adresse, nur reiner Text, mit Fehler ein klarer Satz.
    $mit->fehler = new MailFehler('Anmeldung abgelehnt (535): Benutzer oder Passwort stimmt nicht');
    gleich('Die Probe ist nicht gesendet: Anmeldung abgelehnt (535): Benutzer oder Passwort stimmt nicht.', wirft(static function () use ($nb, $jetzt): void {
        $nb->mailProbe($jetzt);
    }));
    $mit->fehler = null;
    $nb->mailProbe($jetzt);
    $probe = $mit->gesendet[count($mit->gesendet) - 1];
    gleich([MAIL_ABSENDER, 'Probe der Notbetreuung', null], [$probe['an'], $probe['betreff'], $probe['html']], 'Die Probe geht an den Absender, nicht an einen Verteiler');
    gleich('mail_probe', $nb->technikVerlauf(1)[0]['was']);
    $leer = mailApp(true, false);
    gleich('Die Probe geht an die Absender-Adresse der Leitung. Die hat sie noch nicht eingetragen.', wirft(static function () use ($leer, $jetzt): void {
        $leer->mailProbe($jetzt);
    }));
});

test('Verteiler leer: nur an den eingetragenen; ohne Verteiler, ohne Absender oder ohne Server keine Mail und kein Stand', function (): void {
    mailHilfen();
    $nb = mailApp(true, false, $mit);
    $nb->setzeMailLeitung('', MAIL_ABSENDER, '', MAIL_TEAM, Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, zeit('2026-12-01 09:00'));
    $nb->ausloesen('2026-12-02', 'U3', 2, zeit('2026-12-02 07:00'));
    gleich([MAIL_TEAM], $mit->an(), 'Nur an das Team');
    gleich(['team' => 'gesendet'], $nb->mailStandAm('2026-12-02')['an'] ?? null);
    enthaelt('Mail gesendet um 07:00 Uhr an das Team.', mailAnsicht($nb, '2026-12-02 07:05')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP));

    foreach (['ohne Verteiler', 'ohne Absender', 'ohne Server'] as $was) {
        $leer = mailApp($was !== 'ohne Server', false, $mitLeer);
        if ($was === 'ohne Verteiler') {
            $leer->setzeMailLeitung('', MAIL_ABSENDER, '', '', Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, zeit('2026-12-01 09:00'));
        }
        $leer->ausloesen('2026-12-02', 'U3', 2, zeit('2026-12-02 07:00'));
        $leer->zeitraumAusloesen('2026-12-03', '2026-12-04', 'U3', 2, zeit('2026-12-02 07:00'));
        gleich([], $mitLeer->gesendet, $was . ': keine Mail');
        gleich('', $leer->einstellung('mail_gesendet'), $was . ': kein Stand');
        $tag = mailAnsicht($leer, '2026-12-02 07:05')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP);
        enthaeltNicht('mail_nochmal', $tag, $was . ': kein Knopf');
        enthaeltNicht('Mail an die Verteiler', $tag, $was . ': keine Zeile mit „?“');
        gleich('Es ist kein Verteiler eingetragen. Das machst du unter Einstellungen, Karte „Mail“.', wirft(static function () use ($leer): void {
            $leer->mailNochmal('2026-12-02', zeit('2026-12-02 07:10'));
        }), $was);
    }
    // Server ausgetragen: Karte und Knopf weg, Absender und Verteiler bleiben.
    $nb->setzeMailServer('', '', 'starttls', '', '', false, zeit('2026-12-02 08:00'));
    enthaeltNicht('mail_nochmal', mailAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null));
    enthaeltNicht('<h2>Mail</h2>', mailAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null));
    gleich(MAIL_TEAM, $nb->mailVerteiler('team'));
    $nb->ausloesen('2026-12-03', 'U3', 2, zeit('2026-12-02 08:00'));
    gleich([MAIL_TEAM], $mit->an(), 'Ohne Server keine weitere Mail');
});

test('Text und Abbinder: Datum, Bereich und Abholzeiten werden eingesetzt; der Link steht immer dazwischen und lässt sich nicht ändern', function (): void {
    mailHilfen();
    $nb = mailApp();
    $link = 'https://notbetreuung.test/l/beispiel';
    $leer = $nb->mailEntwurf('2026-12-02', $link);
    enthaelt('für Mittwoch, 2. Dezember 2026 ist die Notbetreuung ausgelöst (U3 und Ü3).', $leer['text'], 'Kein Bereich rot: alle Bereiche');
    $nb->ausloesen('2026-12-02', 'UE3', 2, zeit('2026-12-02 07:00'));
    enthaelt('(Ü3).', $nb->mailEntwurf('2026-12-02', $link)['text'], 'Nur Ü3 rot');
    foreach (Mail::PLATZHALTER as $p) {
        enthaeltNicht($p, implode(' ', $nb->mailEntwurf('2026-12-02', $link)), 'Kein Platzhalter bleibt stehen: ' . $p);
    }

    // Eigener Text und Abbinder: der Link kommt dazwischen, auf eigener Zeile.
    $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, "Liebe Eltern,\r\nbitte schaut am {datum} in die Liste.", "Bis bald\r\nEure Kita", zeit('2026-12-02 07:10'));
    $eigen = $nb->mailEntwurf('2026-12-02', $link);
    gleich("Liebe Eltern,\nbitte schaut am Mittwoch, 2. Dezember 2026 in die Liste.\n\n" . $link . "\n\nBis bald\nEure Kita", $eigen['text'], 'Text, Link, Abbinder; Zeilen als \n');
    gleich('Notbetreuung 02.12.2026', $eigen['betreff'], 'Der Betreff bleibt fest');
    gleich(["Liebe Eltern,\nbitte schaut am {datum} in die Liste.", "Bis bald\nEure Kita"], [$nb->mailText(), $nb->mailAbbinder()]);
    // Abbinder leer: dann steht der Link am Ende.
    $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, 'Hallo', '', zeit('2026-12-02 07:11'));
    gleich("Hallo\n\n" . $link, $nb->mailEntwurf('2026-12-02', $link)['text']);
    // {link} geht nicht mehr, weder im Text noch im Abbinder: den Link setzt die App.
    foreach ([['Hier: {link}', 'Grüße'], ['Hallo', 'Link {LINK}']] as [$text, $abbinder]) {
        enthaelt('Den Link setzt die App selbst', (string) wirft(static function () use ($nb, $text, $abbinder): void {
            $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, $text, $abbinder, zeit('2026-12-02 07:12'));
        }));
    }
    gleich(['Hallo', ''], [$nb->mailText(), $nb->mailAbbinder()], 'Abgelehnt: nichts gespeichert');
    // Zurück zum Vorschlag: der Text steht dann nicht mehr eigens in der Datenbank; der Abbinder wie vorgeschlagen.
    $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, zeit('2026-12-02 07:13'));
    gleich(['', Mail::ABBINDER_VORGABE], [$nb->einstellung('mail_text'), $nb->mailAbbinder()]);
    gleich("Viele Grüße\nDie Leitung", Mail::ABBINDER_VORGABE, 'Die Vorgabe des Abbinders');

    // Die Karte „Mail“: Text und Abbinder zum Ändern, kein Feld für Betreff oder Link.
    $einst = mailAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null);
    enthaelt('<textarea name="text" rows="6" maxlength="' . Mail::TEXT_MAX . '" required>' . e(Mail::TEXT_VORGABE) . '</textarea>', $einst);
    enthaelt('<textarea name="abbinder" rows="3" maxlength="' . Mail::ABBINDER_MAX . '">' . e(Mail::ABBINDER_VORGABE) . '</textarea>', $einst);
    enthaelt('Unter dem Text setzt die App den Link des Tages, fett und auf eigener Zeile; den kannst du nicht ändern.', $einst);
    enthaeltNicht('name="link"', $einst);
    // „Nochmal senden“ nimmt nur den Text des Tages: kein Feld für Betreff, Link oder Abbinder.
    $nb->setzeAdresse(MAIL_ADRESSE_APP);
    $tag = mailAnsicht($nb, '2026-12-02 07:30')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP);
    $a = (int) strpos($tag, '<div class="mail">');
    $form = substr($tag, $a, (int) strpos($tag, '</form>', $a) - $a);
    preg_match_all('/name="([^"]+)"/', $form, $m);
    gleich(['schutz', 'seite', 'datum', 'aktion', 'link_datum', 'text', 'nur_speichern'], $m[1], 'Nur der Text, kein Betreff, kein Link, kein Abbinder');
});

test('Text nur für einen Tag: auf der Seite „Tag“ geändert, gilt er nur für diesen roten Tag; Link und Abbinder nur zum Ansehen; „Nochmal senden“ schickt ihn', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->ausloesen('2026-12-02', 'U3', 2, zeit('2026-12-02 07:00'));
    $nb->ausloesen('2026-12-03', 'U3', 2, zeit('2026-12-02 07:00'));
    $link = mailLink($nb, '2026-12-02', '2026-12-02 07:00');
    gleich(4, count($mit->gesendet), 'Die Mails bei Rot (je Tag) mit dem Text unter Einstellungen');

    // Die Karte: der Text zum Ändern, darunter der Link fett und der Abbinder, nur zum Ansehen.
    $tag = mailAnsicht($nb, '2026-12-02 07:05')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP);
    $a = (int) strpos($tag, '<div class="mail">');
    $kasten = substr($tag, $a, (int) strpos($tag, '</form>', $a) - $a);
    enthaelt('<textarea name="text" rows="6" maxlength="' . Mail::TEXT_MAX . '" required>' . e(Mail::TEXT_VORGABE) . '</textarea>', $kasten);
    enthaelt('Änderst du ihn hier, gilt er nur für diesen Tag.', $kasten);
    enthaelt('<p><strong>' . e($link) . '</strong></p>', $kasten, 'Der Link fett, nur zum Ansehen');
    enthaelt("<p>Viele Grüße<br>\nDie Leitung</p>", $kasten, 'Der Abbinder, nur zum Ansehen');
    enthaelt('>Nochmal senden</button>', $kasten);
    enthaelt('name="nur_speichern" value="1">Nur speichern</button>', $kasten);
    gleich(1, substr_count($kasten, '<textarea'), 'Nur der Text lässt sich ändern');

    // Ändern und senden: die Mail hat den neuen Text, Link und Abbinder wie immer.
    $neu = "Liebe Eltern,\n\nheute ({datum}) gibt es nur die Notbetreuung.";
    $nb->setzeMailTextAm('2026-12-02', $neu, zeit('2026-12-02 07:10'));
    $nb->mailNochmal('2026-12-02', zeit('2026-12-02 07:10'));
    $mail = $mit->gesendet[4]['text'];
    wahr(strpos($mail, "Liebe Eltern,\n\nheute (Mittwoch, 2. Dezember 2026) gibt es nur die Notbetreuung.") === 0, 'Der Text des Tages, mit Datum');
    enthaelt("\n\n" . $link . "\n\nViele Grüße\nDie Leitung", $mail, 'Link und Abbinder unverändert');
    enthaeltNicht('Hier ist der Link dazu', $mail, 'Nicht der Text unter Einstellungen');
    gleich(Mail::TEXT_VORGABE, $nb->mailText(), 'Der Text unter Einstellungen bleibt');
    gleich('mail_text_tag', $nb->technikVerlauf(4)[3]['was'], 'Im Verlauf, ohne Text');
    enthaeltNicht('Liebe Eltern', $nb->einstellung('technik_verlauf'));

    // Die Karte zeigt den eigenen Text; der nächste Tag hat wieder den Text unter Einstellungen.
    $tag = mailAnsicht($nb, '2026-12-02 07:15')->adminTag('2026-12-02', '2026-12-02', null, MAIL_ADRESSE_APP);
    enthaelt('required>' . e($neu) . '</textarea>', $tag);
    enthaelt('Das ist der eigene Text für diesen Tag.', $tag);
    gleich(Mail::TEXT_VORGABE, $nb->mailTextAm('2026-12-03'));
    $nb->mailNochmal('2026-12-03', zeit('2026-12-02 07:20'));
    enthaelt('Hier ist der Link dazu', $mit->gesendet[6]['text'], 'Morgen: der Text unter Einstellungen');

    // Wieder der Text unter Einstellungen: der eigene fällt weg. Ein Text mit {link} wird abgelehnt.
    $nb->setzeMailTextAm('2026-12-02', Mail::TEXT_VORGABE, zeit('2026-12-02 07:25'));
    wahr(!$nb->mailTextAmEigen('2026-12-02'), 'Kein eigener Text mehr');
    enthaelt('Den Link setzt die App selbst', (string) wirft(static function () use ($nb): void {
        $nb->setzeMailTextAm('2026-12-02', 'Hier: {link}', zeit('2026-12-02 07:26'));
    }));
    // Nur heute und morgen, nur bei Rot.
    gleich('Dieser Link gilt nicht mehr. Lade die Seite bitte neu.', wirft(static function () use ($nb): void {
        $nb->setzeMailTextAm('2026-12-01', 'Alt', zeit('2026-12-02 07:30'));
    }));
    $nb->setzeMailTextAm('2026-12-03', 'Für morgen', zeit('2026-12-02 07:30'));
    gleich('Für morgen', $nb->mailTextAm('2026-12-03'));
    // Am Tag danach fällt der Text von gestern beim nächsten Ändern heraus.
    $nb->ausloesen('2026-12-04', 'U3', 2, zeit('2026-12-03 07:00'));
    $nb->setzeMailTextAm('2026-12-04', 'Für Freitag', zeit('2026-12-03 07:10'));
    gleich(['2026-12-03', '2026-12-04'], array_keys((array) json_decode($nb->einstellung('mail_text_tag'), true)), 'Vergangene Tage fallen heraus');
    gleich('An diesem Tag ist keine Notbetreuung ausgelöst. Die Mail geht nur bei Rot raus.', wirft(static function () use ($nb): void {
        $nb->setzeMailTextAm('2026-12-05', 'Samstag', zeit('2026-12-04 07:10'));
    }));
});

test('Beide Teile der Mail: multipart/alternative mit reinem Text und schlichtem HTML; der Link fett, kein Bild, nichts zum Nachladen', function (): void {
    mailHilfen();
    $nb = mailApp();
    $nb->ausloesen('2026-12-02', 'U3', 2, zeit('2026-12-02 07:00'), null, false, '14:00');
    $link = 'https://notbetreuung.test/l/ABCD-2345';
    $nb->setzeMailLeitung('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, "Hallo <b>alle</b> & \"Äpfel\",\n.Punkt am Anfang", "Viele Grüße\nDie Leitung", zeit('2026-12-02 07:10'));
    $mail = $nb->mailEntwurf('2026-12-02', $link);
    $n = Mail::nachricht('Kita Beispiel', MAIL_ABSENDER, MAIL_ELTERN, $mail['betreff'], $mail['text'], zeit('2026-12-02 07:00'), $mail['html']);
    [$kopf, $rumpf] = explode("\r\n\r\n", $n, 2);
    wahr(preg_match('/^Content-Type: multipart\/alternative; boundary="(=_[0-9a-f]{24})"$/m', $kopf, $g) === 1, 'multipart/alternative mit Grenze');
    $grenze = $g[1];
    enthaeltNicht('Content-Transfer-Encoding', $kopf, 'Die Art der Kodierung steht in den Teilen');
    gleich(3, substr_count($rumpf, '--' . $grenze), 'Zwei Teile und das Ende');
    wahr(strpos($rumpf, 'text/plain') < strpos($rumpf, 'text/html'), 'Zuerst der reine Text, dann das HTML');
    wahr(substr($rumpf, -strlen('--' . $grenze . "--\r\n")) === '--' . $grenze . "--\r\n", 'Ende der Teile');
    gleich($mail['text'], mailTeil($n, 'text/plain'), 'Der Text-Teil kommt unverändert an');
    enthaelt("\n\n" . $link . "\n\n", mailTeil($n, 'text/plain'), 'Der Link auf eigener Zeile');
    $html = mailTeil($n, 'text/html');
    gleich($mail['html'], $html, 'Der HTML-Teil kommt unverändert an');
    enthaelt('<p><strong><a href="' . $link . '">' . $link . '</a></strong></p>', $html, 'Der Link fett und klickbar');
    enthaelt('Hallo &lt;b&gt;alle&lt;/b&gt; &amp; &quot;Äpfel&quot;,<br>', $html, 'Der Text der Leitung bleibt Text');
    enthaelt('<p>U3: Abholung bis 14:00</p>', $html);
    enthaelt("<p>Viele Grüße<br>\nDie Leitung</p>", $html, 'Der Abbinder unter dem Link');
    wahr(strpos($html, $link) < strpos($html, 'Viele Grüße') && strpos($html, 'Hallo') < strpos($html, $link), 'Text, Link, Abbinder');
    foreach (['<img', 'src=', '<link', '<script', '<style', 'url(', 'http://'] as $nicht) {
        enthaeltNicht($nicht, $html, 'Nichts zum Nachladen: ' . $nicht);
    }
    gleich(2, preg_match_all('~https?://~', $html), 'Keine andere Adresse: nur der Link, im href und als Text');
    // Ohne HTML (die Probe) bleibt sie reiner Text.
    enthaelt('Content-Type: text/plain; charset=UTF-8', Mail::nachricht('', MAIL_ABSENDER, MAIL_ELTERN, 'Probe', 'Text', zeit('2026-12-02 07:00')));
});

test('Umzug alter Vorlagen: Text mit {link} wird ohne Verlust Text und Abbinder; die alte Vorlage und der alte Betreff bleiben stehen', function (): void {
    mailHilfen();
    gleich(['text' => "Hallo,\n\nhier ist der Link für {datum}:", 'abbinder' => "Gib ihn bitte nicht weiter.\n\nViele Grüße\nDie Leitung"],
        Mail::vorlageTeilen("Hallo,\r\n\r\nhier ist der Link für {datum}:\r\n\r\n{link}\r\n\r\nGib ihn bitte nicht weiter.\r\n\r\nViele Grüße\r\nDie Leitung"));
    gleich(['text' => "Liebe Eltern,\nschaut rein.", 'abbinder' => ''], Mail::vorlageTeilen("Liebe Eltern,\nschaut rein."), 'Ohne {link} stand der Link unten');
    gleich(['text' => 'Vorher', 'abbinder' => "Nachher\n\nnoch mal"], Mail::vorlageTeilen("Vorher {link} Nachher\n\n{link}noch mal"), 'Ein zweites {link} fällt weg');

    $ordner = sys_get_temp_dir() . '/nb-mail-umzug-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    try {
        $faelle = [
            'mit {link}' => ["Hallo {bereich},\n\n{link}\n\n{abholung}\n\nGrüße", "Hallo {bereich},", "{abholung}\n\nGrüße"],
            'ohne {link}' => ["Liebe Eltern,\nschaut rein.", "Liebe Eltern,\nschaut rein.", ''],
            'mit {link} am Anfang' => ["{link}\n\nGrüße", '', 'Grüße'],
        ];
        foreach ($faelle as $was => [$alt, $text, $abbinder]) {
            $datei = $ordner . '/' . md5($was) . '.sqlite';
            $db = nb_db_oeffnen($datei);
            $db->exec("INSERT INTO einstellungen (name, wert) VALUES ('mail_text', " . $db->quote($alt) . "), ('mail_betreff', 'Rot am {datum}')");
            $db = null;
            $nb = new Notbetreuung(nb_db_oeffnen($datei));
            gleich([$text, $abbinder, $alt, 'Rot am {datum}'], [$nb->einstellung('mail_text'), $nb->mailAbbinder(), $nb->einstellung('mail_text_alt'), $nb->einstellung('mail_betreff')], $was);
            if ($text === '') {
                gleich(Mail::TEXT_VORGABE, $nb->mailText(), $was . ': ohne Text gilt der Vorschlag');
            }
            // Ein zweites Öffnen ändert nichts, auch nicht, nachdem die Leitung den Text geändert hat.
            $nb->setze('mail_text', 'Neu');
            $nb = new Notbetreuung(nb_db_oeffnen($datei));
            gleich(['Neu', $abbinder, $alt], [$nb->einstellung('mail_text'), $nb->mailAbbinder(), $nb->einstellung('mail_text_alt')], $was . ': ein zweites Öffnen ändert nichts');
            gleich(NB_DB_STAND, $nb->datenbankStand(), 'Kein neuer Stand der Datenbank');
            $nb = null;
        }
        // Die Vorgabe (mail_text leer): nichts zu teilen, der Abbinder ist der vorgeschlagene.
        $datei = $ordner . '/vorgabe.sqlite';
        $nb = new Notbetreuung(nb_db_oeffnen($datei));
        $nb = new Notbetreuung(nb_db_oeffnen($datei));
        gleich(['', Mail::ABBINDER_VORGABE, ''], [$nb->einstellung('mail_text'), $nb->mailAbbinder(), $nb->einstellung('mail_text_alt')]);
        // Ein neuer Text der Leitung mit dem vorgeschlagenen Abbinder ist keine alte Vorlage.
        $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', '', '', false, zeit('2026-12-01 09:00'));
        $nb->setzeMailLeitung('', MAIL_ABSENDER, MAIL_ELTERN, '', 'Eigener Text', Mail::ABBINDER_VORGABE, zeit('2026-12-01 09:01'));
        $nb = new Notbetreuung(nb_db_oeffnen($datei));
        gleich(['Eigener Text', Mail::ABBINDER_VORGABE, ''], [$nb->einstellung('mail_text'), $nb->mailAbbinder(), $nb->einstellung('mail_text_alt')]);
        $nb = null;
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $rest) {
            unlink($rest);
        }
        rmdir($ordner);
    }
});

test('Technik-Seite: nur der Mail-Server, kein Feld für Text, Abbinder oder Betreff', function (): void {
    mailHilfen();
    $karte = mailTechnikKarte(mailTechnikSeite(mailApp()));
    foreach (['text', 'abbinder', 'betreff', 'eltern', 'team', 'absender'] as $feld) {
        enthaeltNicht('name="' . $feld . '"', $karte, 'Kein Feld ' . $feld);
    }
    enthaeltNicht('<textarea', $karte);
    enthaelt('Absender, Verteiler und den Text trägt die Leitung in ihren Einstellungen ein.', $karte);
    gleich([], array_values(array_filter(['text', 'abbinder', 'betreff'], static function (string $feld): bool {
        return strpos(mailTechnikSeite(mailApp()), 'name="' . $feld . '"') !== false;
    })), 'Auch sonst auf der Seite der Technik nicht');
});

test('Kein Zeilenumbruch in Betreff, Name oder Adresse: keine eingeschleusten Kopfzeilen', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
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
            $nb->setzeMailLeitung($name, $von, $eltern, $team, Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, $jetzt);
        }, 'Abgelehnt: ' . json_encode([$name, $von, $eltern, $team]));
    }
    gleich($vorher, [$nb->mailName(), $nb->mailAbsender(), $nb->mailVerteiler('eltern'), $nb->mailVerteiler('team')], 'Nichts gespeichert');
    gleich([], $mit->gesendet, 'Nichts gesendet');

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

test('Das Passwort steht auf keiner Seite, nicht in der Datensicherung, nicht im Verlauf', function (): void {
    mailHilfen();
    $nb = mailApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt);
    gleich(2, count($mit->gesendet), 'Bei Rot gesendet');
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
    $nb->setzeAdresse(MAIL_ADRESSE_APP);
    $nb->setzeMailLeitung('Kita', MAIL_ABSENDER, MAIL_ELTERN, MAIL_TEAM, Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, zeit('2026-12-02 07:00'));
    beispielKinder($nb, 2, 2, 2);
    $nb->zeitraumAusloesen('2026-12-02', '2026-12-08', 'U3', 1, zeit('2026-12-02 07:01'));
    $nb->mailNochmal('2026-12-02', zeit('2026-12-02 07:02'));
    gleich(4, count($mit->gesendet));
    $nb->mailProbe(zeit('2026-12-02 07:02'));
    gleich($vorher, $schema(), 'Aufbau unverändert');
    gleich($stand, $nb->datenbankStand(), 'Stand der Datenbank unverändert');
});

// ------------------------------------------------------------ mit Seiten (php-cgi), nie mit Senden

test('Durch die Seiten: die Technik trägt den Server ein, das Passwort ist danach nirgends zu sehen; die Leitung trägt Absender und Verteiler ein, die Knöpfe stehen da', function (): void {
    mailHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('<h2>Mail (SMTP)</h2>', $technik);
    enthaelt('nicht eingetragen, es geht keine Mail raus.', $technik);

    // Ungültig: ein klarer Satz, nichts gespeichert.
    $antwort = technikRoh($app, 't', '/technik', ['aktion' => 'mail_server', 'server' => 'https://smtp.example.org', 'port' => '587', 'art' => 'starttls', 'benutzer' => '', 'passwort' => '']);
    gleich(200, $antwort['status'], 'Die Seite kommt gleich als Antwort, mit den Eingaben');
    enthaelt('<p class="meldung fehler" role="status">Trag beim Server nur seinen Namen ein, ohne https:// und ohne Port, zum Beispiel smtp.example.org.</p>', $antwort['text']);
    enthaelt('value="https://smtp.example.org"', $antwort['text']);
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
        'text' => Mail::TEXT_VORGABE, 'abbinder' => Mail::ABBINDER_VORGABE];
    $antwort = $app->anfrage('l', 'POST', '/admin', ['eltern' => "x@example.org\r\nBcc: y@example.org"] + $felder + ['schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    // Abgelehnt: die Seite kommt gleich als Antwort, mit den Eingaben im Formular.
    gleich(200, $antwort['status']);
    enthaelt('<p class="meldung fehler" role="status">Der Verteiler der Eltern ist keine gültige Mail-Adresse.', $antwort['text'], 'Umbruch in der Adresse abgelehnt');
    $antwort = $app->anfrage('l', 'POST', '/admin', $felder + ['schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    enthaelt('ok: Gespeichert. Springt ein Tag auf Rot, geht die Mail von selbst', aussehenMeldung($app, 'l', $antwort));
    // {link} im Text: abgelehnt, nichts gespeichert.
    $antwort = $app->anfrage('l', 'POST', '/admin', ['text' => 'Hier: {link}'] + $felder + ['schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    enthaelt('<p class="meldung fehler" role="status">Den Link setzt die App selbst', $antwort['text']);
    gleich(Mail::TEXT_VORGABE, $app->nb()->mailText());
    gleich([MAIL_ABSENDER, MAIL_ELTERN, ''], [$app->nb()->mailAbsender(), $app->nb()->mailVerteiler('eltern'), $app->nb()->mailVerteiler('team')]);

    // Die Seite „Tag“ ohne roten Tag: kein Stand, kein Knopf, keine Formulare zum Schreiben einer Mail.
    $tag = $app->anfrage('l', 'GET', '/admin')['text'];
    enthaeltNicht('mail_nochmal', $tag);
    enthaeltNicht('<summary>Mail an die Eltern</summary>', $tag);

    // „Nochmal senden“, das vor dem Senden abgelehnt wird (nie ein echter Server): alter Link, kein Rot;
    // ein mitgeschickter Betreff oder Text ändert daran nichts.
    $heute = nb_jetzt()->format('Y-m-d');
    $senden = ['aktion' => 'mail_nochmal', 'seite' => 'tag', 'link_datum' => $heute, 'betreff' => 'Eigener Betreff', 'text' => 'Eigener Text'];
    $faelle = [
        'Alter Link' => [['link_datum' => nb_tag_weiter($heute, -1)], 'fehler: Dieser Link gilt nicht mehr.'],
        'Kein Datum' => [['link_datum' => 'alle'], 'fehler: Dieser Link gilt nicht mehr.'],
        'Kein Rot' => [[], 'fehler: An diesem Tag ist keine Notbetreuung ausgelöst.'],
        'Der alte Schritt' => [['aktion' => 'mail_senden', 'an' => 'eltern'], 'fehler: Unbekannter Schritt.'],
    ];
    foreach ($faelle as $was => [$anders, $erwartet]) {
        $antwort = $app->anfrage('l', 'POST', '/admin', $anders + $senden + ['schutz' => $app->schutz('l', '/admin')]);
        enthaelt($erwartet, isset($anders['aktion']) ? aussehenMeldung($app, 'l', $antwort) : mailAbgelehnt($antwort), $was);
    }
    gleich('', $app->nb()->einstellung('mail_fehler'), 'Nichts versucht zu senden');
    gleich('', $app->nb()->einstellung('mail_text_tag'), 'Abgelehnt: auch kein Text für den Tag gespeichert');
    // „Nur speichern“ prüft dasselbe zuerst.
    $antwort = $app->anfrage('l', 'POST', '/admin', ['nur_speichern' => '1'] + $senden + ['schutz' => $app->schutz('l', '/admin')]);
    enthaelt('fehler: An diesem Tag ist keine Notbetreuung ausgelöst.', mailAbgelehnt($antwort));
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
        uebersprungen('php-cgi fehlt');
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
    $leitung = ['aktion' => 'mail', 'name' => 'Fremd', 'absender' => 'fremd@example.org', 'eltern' => 'fremd@example.org', 'team' => '', 'text' => 'T', 'abbinder' => 'A'];
    $senden = ['aktion' => 'mail_nochmal', 'link_datum' => nb_jetzt()->format('Y-m-d')];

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
