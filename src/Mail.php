<?php
// Mail an die Verteiler: Springt ein Tag auf Rot, schickt die App von selbst
// an den Verteiler der Eltern und an den des Teams je eine eigene Mail
// (Notbetreuung::mailBeiRot): Betreff, Text und Abbinder gleich, aber nur die
// Eltern bekommen ihren Link des Tages. Das Team bekommt den Team-Link (nur zum
// Lesen), wenn die Leitung einen angelegt hat, sonst keinen Link; mit dem Link
// der Eltern könnte man Plätze ändern.
// Den Mail-Server (SMTP) trägt die Technik ein, Absender, Verteiler, Text und
// Abbinder die Leitung (siehe Notbetreuung, Abschnitt Mail). Nie an einzelne
// Eltern: die App kennt nur die Adressen der zwei Verteiler.
//
// Der Betreff ist fest („Notbetreuung 08.12.2026“, bei mehreren roten Tagen auf
// einmal „Notbetreuung 08.12. bis 10.12.2026“), damit Eltern und Team im
// Mailprogramm eine Filterregel anlegen können. Der Link steht immer fett
// zwischen dem Text und dem Abbinder (beim Team mit einem festen Satz davor);
// die Leitung kann ihn nicht ändern. Darum
// ist die Mail multipart/alternative: reiner Text und dasselbe als schlichtes
// HTML, ohne Bild und ohne etwas, das nachgeladen wird.
//
// Ein kleiner eigener SMTP-Teil ohne Composer, weil die PHP-Funktion „mail“ ein
// Mailprogramm auf dem Server braucht. Immer verschlüsselt: STARTTLS (Port 587) oder TLS
// (Port 465), Anmeldung mit AUTH PLAIN oder LOGIN, Text in UTF-8.
//
// Mail::senden() ist neben Ntfy::senden() die zweite und letzte Stelle der App,
// die etwas nach außen schickt. tests/test_datenschutz.php („Kein Aufruf nach
// außen“) lässt in dieser Datei genau eine Stelle zu (die Verbindung zum Server). In
// den Tests ersetzt Notbetreuung::setzeMailSender() das Senden; kein Test ruft
// einen echten Server auf (das Gespräch prüfen sie über ein lokales Paar von
// Strömen, siehe Mail::gespraech()).

declare(strict_types=1);

/** Ein Fehler beim Senden. Die Meldung ist eine kurze Art des Fehlers, nie mit Passwort oder Text. */
final class MailFehler extends RuntimeException
{
}

final class Mail
{
    /** So lange wartet das Senden höchstens auf die Verbindung und auf jede Antwort des Servers, in Sekunden. */
    public const SEKUNDEN = 10;
    public const PORT_VORGABE = 587;
    /** Die zwei Arten der Verschlüsselung; ohne geht nichts raus. */
    public const ARTEN = ['starttls' => 'STARTTLS (meist Port 587)', 'tls' => 'TLS (meist Port 465)'];
    /** Die zwei Verteiler: Schlüssel => wie die Seiten ihn nennen. */
    public const VERTEILER = ['eltern' => 'die Eltern', 'team' => 'das Team'];

    public const SERVER_MAX = 200;
    public const BENUTZER_MAX = 200;
    public const PASSWORT_MAX = 200;
    public const ADRESSE_MAX = 254;
    public const NAME_MAX = 100;
    public const BETREFF_MAX = 200;
    public const TEXT_MAX = 5000;
    /** So lang darf die ganze Mail als reiner Text höchstens sein: Text, Abholzeiten, Link und Abbinder. */
    public const NACHRICHT_MAX = 8000;

    /** Platzhalter in Text und Abbinder. Den Link setzt die App selbst, er ist kein Platzhalter. */
    public const PLATZHALTER = ['{datum}', '{bereich}', '{abholung}'];
    /**
     * Der feste Betreff; {datum} ist der rote Tag als 08.12.2026, bei
     * mehreren Tagen die Strecke als 08.12. bis 10.12.2026. Niemand ändert
     * ihn (Filterregeln: Anfang immer „Notbetreuung “).
     */
    public const BETREFF = 'Notbetreuung {datum}';
    public const TEXT_VORGABE = "Hallo,\n\nfür {datum} ist die Notbetreuung ausgelöst ({bereich}). "
        . "Hier ist der Link dazu. Gib ihn bitte nicht weiter.";
    public const ABBINDER_VORGABE = "Viele Grüße\nDie Leitung";
    /** In der Mail an das Team vor dem Team-Link (ihn setzt die App statt des Links der Eltern). */
    public const TEAM_LINK_SATZ = 'Für das Team der Team-Link, nur zum Lesen:';
    /** In der Mail an das Team statt eines Links, solange die Leitung keinen Team-Link angelegt hat. */
    public const TEAM_OHNE_LINK_SATZ = 'Den Link für die Eltern bekommen nur die Eltern. Einen Team-Link gibt es noch nicht.';
    public const ABBINDER_MAX = 1000;

    /**
     * Der feste Betreff für einen Tag "2026-12-08": „Notbetreuung 08.12.2026“.
     * Mit einem späteren letzten Tag $bis die Strecke: „Notbetreuung 08.12.
     * bis 10.12.2026“, über den Jahreswechsel mit Jahr bei beiden:
     * „Notbetreuung 30.12.2026 bis 02.01.2027“.
     */
    public static function betreff(string $datum, ?string $bis = null): string
    {
        $tage = nb_datum_kurz($datum);
        if ($bis !== null && $bis > $datum && nb_datum_kurz($bis) !== '') {
            $erster = substr($datum, 0, 4) === substr($bis, 0, 4) ? substr($tage, 0, 6) : $tage;
            $tage = $erster . ' bis ' . nb_datum_kurz($bis);
        }
        return str_replace('{datum}', $tage, self::BETREFF);
    }

    // ------------------------------------------------------------ Prüfen

    /** Der Name des Servers: nur ein Rechnername, ohne https:// und ohne Port. */
    public static function serverPruefen(string $roh): string
    {
        $server = strtolower(trim($roh));
        if (strlen($server) > self::SERVER_MAX
            || preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)+$/', $server) !== 1) {
            throw new Hinweis('Trag beim Server nur seinen Namen ein, ohne https:// und ohne Port, zum Beispiel smtp.example.org.');
        }
        return $server;
    }

    public static function portPruefen(string $roh): int
    {
        $port = trim($roh);
        if ($port === '') {
            return self::PORT_VORGABE;
        }
        if (preg_match('/^[0-9]{1,5}$/', $port) !== 1 || (int) $port < 1 || (int) $port > 65535) {
            throw new Hinweis('Der Port ist eine Zahl von 1 bis 65535, meist 587 (STARTTLS) oder 465 (TLS).');
        }
        return (int) $port;
    }

    public static function artPruefen(string $roh): string
    {
        if (!isset(self::ARTEN[$roh])) {
            throw new Hinweis('Wähl bitte STARTTLS oder TLS.');
        }
        return $roh;
    }

    /** Der Benutzer beim Server: sichtbare Zeichen ohne Leerzeichen, meist die Mail-Adresse. */
    public static function benutzerPruefen(string $roh): string
    {
        $benutzer = trim($roh);
        if ($benutzer !== '' && (strlen($benutzer) > self::BENUTZER_MAX || preg_match('/^[\x21-\x7e]+$/', $benutzer) !== 1)) {
            throw new Hinweis('Der Benutzer darf nur Buchstaben, Ziffern und Satzzeichen ohne Leerzeichen enthalten (höchstens ' . self::BENUTZER_MAX . ' Zeichen).');
        }
        return $benutzer;
    }

    /** Das Passwort für den Server: kein Steuerzeichen, kein Zeilenumbruch. Die Meldung nennt es nie. */
    public static function passwortPruefen(string $roh): string
    {
        if (strlen($roh) > self::PASSWORT_MAX || preg_match('//u', $roh) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $roh) === 1) {
            throw new Hinweis('Das Passwort darf keine Zeilenumbrüche oder Steuerzeichen enthalten (höchstens ' . self::PASSWORT_MAX . ' Zeichen).');
        }
        return $roh;
    }

    /** Eine Mail-Adresse (Absender oder Verteiler); '' bleibt ''. Ein Zeilenumbruch fällt immer durch. */
    public static function adressePruefen(string $roh, string $was): string
    {
        $adresse = trim($roh, " \t");
        if ($adresse === '') {
            return '';
        }
        if (strlen($adresse) > self::ADRESSE_MAX || preg_match('/[\x00-\x20\x7f<>"]/', $adresse) === 1
            || filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) {
            throw new Hinweis($was . ' ist keine gültige Mail-Adresse. Beispiel: kita@example.org.');
        }
        return $adresse;
    }

    /** Der Name des Absenders: eine Zeile, höchstens NAME_MAX Zeichen, darf leer sein. */
    public static function namePruefen(string $roh): string
    {
        $name = self::eineZeile($roh, 'Der Name des Absenders');
        if (nb_laenge($name) > self::NAME_MAX) {
            throw new Hinweis('Der Name des Absenders ist zu lang (höchstens ' . self::NAME_MAX . ' Zeichen).');
        }
        return $name;
    }

    /** Der Betreff: eine Zeile, nicht leer, höchstens BETREFF_MAX Zeichen. */
    public static function betreffPruefen(string $roh): string
    {
        $betreff = self::eineZeile($roh, 'Der Betreff');
        if ($betreff === '') {
            throw new Hinweis('Schreib bitte einen Betreff.');
        }
        if (nb_laenge($betreff) > self::BETREFF_MAX) {
            throw new Hinweis('Der Betreff ist zu lang (höchstens ' . self::BETREFF_MAX . ' Zeichen).');
        }
        return $betreff;
    }

    /** Der Text: reiner Text mit Zeilen, nicht leer, höchstens TEXT_MAX Zeichen. Zeilenenden als \n. */
    public static function textPruefen(string $roh, int $max = self::TEXT_MAX): string
    {
        $text = nb_text(str_replace(["\r\n", "\r"], "\n", $roh));
        if ($text === null) {
            throw new Hinweis('Im Text steht ein Zeichen, das die App nicht lesen kann.');
        }
        if ($text === '') {
            throw new Hinweis('Schreib bitte einen Text für die Mail.');
        }
        if (nb_laenge($text) > $max) {
            throw new Hinweis('Der Text ist zu lang (höchstens ' . $max . ' Zeichen).');
        }
        return $text;
    }

    /** Text oder Abbinder der Leitung: ohne {link}, den setzt die App selbst. */
    private static function ohneLink(string $text, string $was): string
    {
        if (stripos($text, '{link}') !== false) {
            throw new Hinweis('Den Link setzt die App selbst, fett zwischen Text und Abbinder. Nimm {link} bitte aus ' . $was . ' heraus.');
        }
        return $text;
    }

    /** Der Text der Leitung für die Mail bei Rot (vor dem Link). */
    public static function vorlageTextPruefen(string $roh): string
    {
        return self::ohneLink(self::textPruefen($roh), 'dem Text');
    }

    /** Der Abbinder (Gruß unter dem Link): reiner Text mit Zeilen, darf leer sein. */
    public static function abbinderPruefen(string $roh): string
    {
        $text = nb_text(str_replace(["\r\n", "\r"], "\n", $roh));
        if ($text === null) {
            throw new Hinweis('Im Abbinder steht ein Zeichen, das die App nicht lesen kann.');
        }
        if (nb_laenge($text) > self::ABBINDER_MAX) {
            throw new Hinweis('Der Abbinder ist zu lang (höchstens ' . self::ABBINDER_MAX . ' Zeichen).');
        }
        return self::ohneLink($text, 'dem Abbinder');
    }

    /**
     * Eine alte Vorlage mit {link} (aus der Zeit, als die Leitung den Link selbst setzte) ohne Verlust teilen: was davor
     * steht, wird der Text, was danach steht, der Abbinder. Ohne {link} stand
     * der Link unten: alles wird der Text, der Abbinder bleibt leer.
     *
     * @return array{text:string,abbinder:string}
     */
    public static function vorlageTeilen(string $alt): array
    {
        $alt = str_replace(["\r\n", "\r"], "\n", $alt);
        $stelle = stripos($alt, '{link}');
        if ($stelle === false) {
            return ['text' => trim($alt), 'abbinder' => ''];
        }
        $rest = str_ireplace('{link}', '', substr($alt, $stelle + strlen('{link}')));
        return ['text' => trim(substr($alt, 0, $stelle)), 'abbinder' => trim($rest)];
    }

    /** Eine Zeile ohne Zeilenumbruch: der Schutz gegen eingeschleuste Kopfzeilen. */
    private static function eineZeile(string $roh, string $was): string
    {
        if (preg_match('/[\r\n]/', $roh) === 1) {
            throw new Hinweis($was . ' darf nur eine Zeile haben.');
        }
        $text = nb_text($roh);
        if ($text === null) {
            throw new Hinweis($was . ' enthält ein Zeichen, das die App nicht lesen kann.');
        }
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Die fertige Mail: Text der Leitung, darunter die Abholzeiten (steht
     * {abholung} nicht im Text oder Abbinder; ohne Abholzeit fällt {abholung}
     * samt Leerzeile davor weg), dann der Link (mit 'link_satz' davor einen
     * festen Satz; ein leerer Link fällt weg, dann steht nur der Satz da), dann
     * der Abbinder. Link und Satz setzt immer die App. 'text' ist der reine Text, 'html' dasselbe als
     * schlichtes HTML mit dem Link fett und klickbar (ohne Bild, ohne
     * Nachladen), 'betreff' der feste Betreff (mit 'betreff_bis' für eine
     * Strecke vom ersten bis zum letzten Tag).
     *
     * @param array{datum:string,bereich:string,link:string,link_satz?:string,abholung?:array<int,string>,betreff_datum:string,betreff_bis?:string} $werte
     * @return array{betreff:string,text:string,html:string}
     */
    public static function ausfuellen(string $text, string $abbinder, array $werte): array
    {
        $abholung = array_values($werte['abholung'] ?? []);
        $teile = ['text' => trim($text), 'abbinder' => trim($abbinder)];
        if ($abholung !== [] && strpos($teile['text'] . $teile['abbinder'], '{abholung}') === false) {
            $teile['text'] .= "\n\n{abholung}";
        }
        $ersetzen = ['{datum}' => $werte['datum'], '{bereich}' => $werte['bereich'], '{abholung}' => implode("\n", $abholung)];
        foreach ($teile as $name => $wert) {
            if ($abholung === []) {
                $wert = (string) preg_replace('/\n\n\{abholung\}(?=\n|$)/', '', $wert);
            }
            $teile[$name] = trim(strtr($wert, $ersetzen));
        }
        $link = trim((string) $werte['link']);
        $satz = trim((string) ($werte['link_satz'] ?? ''));
        $mitte = implode("\n", array_filter([$satz, $link], static function (string $teil): bool {
            return $teil !== '';
        }));
        $reinerText = $teile['text'] . ($mitte === '' ? '' : "\n\n" . $mitte) . ($teile['abbinder'] === '' ? '' : "\n\n" . $teile['abbinder']);
        $absaetze = static function (string $text): string {
            $html = '';
            foreach (preg_split('/\n{2,}/', $text) ?: [] as $absatz) {
                if (trim($absatz) !== '') {
                    $html .= '<p>' . nl2br(htmlspecialchars($absatz, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . "</p>\n";
                }
            }
            return $html;
        };
        $l = htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = "<!DOCTYPE html>\n<html lang=\"de\"><head><meta charset=\"utf-8\"></head><body>\n"
            . $absaetze($teile['text'])
            . ($satz === '' ? '' : '<p>' . htmlspecialchars($satz, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>\n")
            . ($link === '' ? '' : '<p><strong><a href="' . $l . '">' . $l . "</a></strong></p>\n")
            . $absaetze($teile['abbinder'])
            . "</body></html>\n";
        return ['betreff' => self::betreff($werte['betreff_datum'], $werte['betreff_bis'] ?? null), 'text' => $reinerText, 'html' => $html];
    }

    // ------------------------------------------------------------ Nachricht

    /**
     * Die ganze Nachricht nach RFC 5322: Kopfzeilen, Leerzeile, Text als
     * quoted-printable in UTF-8, Zeilenenden CRLF. Mit $html wird sie
     * multipart/alternative: zuerst der reine Text, dann das HTML (beide
     * quoted-printable; die Grenze beginnt mit „=_“, das quoted-printable nie
     * enthält). Adressen, Name und Betreff werden hier noch einmal geprüft:
     * kein Zeilenumbruch kommt in eine Kopfzeile.
     */
    public static function nachricht(string $vonName, string $von, string $an, string $betreff, string $text, DateTimeImmutable $jetzt, ?string $html = null): string
    {
        $von = self::adressePruefen($von, 'Der Absender');
        $an = self::adressePruefen($an, 'Der Verteiler');
        if ($von === '' || $an === '') {
            throw new Hinweis('Es fehlt eine Adresse.');
        }
        $vonName = self::namePruefen($vonName);
        $betreff = self::betreffPruefen($betreff);
        $text = self::textPruefen($text, self::NACHRICHT_MAX);
        $domain = substr($von, (int) strrpos($von, '@') + 1);
        $kopf = [
            'Date: ' . $jetzt->format('D, d M Y H:i:s O'),
            'From: ' . ($vonName === '' ? $von : self::kodiert($vonName, 6) . ' <' . $von . '>'),
            'To: ' . $an,
            'Subject: ' . self::kodiert($betreff, 9),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
        ];
        $qp = static function (string $inhalt): string {
            return quoted_printable_encode(str_replace(["\r\n", "\n"], ["\n", "\r\n"], $inhalt));
        };
        if ($html === null) {
            $kopf[] = 'Content-Type: text/plain; charset=UTF-8';
            $kopf[] = 'Content-Transfer-Encoding: quoted-printable';
            return implode("\r\n", $kopf) . "\r\n\r\n" . $qp($text) . "\r\n";
        }
        if (nb_text($html) === null || strlen($html) > 8 * self::NACHRICHT_MAX) {
            throw new Hinweis('Die Mail ist zu lang oder enthält ein Zeichen, das die App nicht lesen kann.');
        }
        $grenze = '=_' . bin2hex(random_bytes(12));
        $kopf[] = 'Content-Type: multipart/alternative; boundary="' . $grenze . '"';
        $teil = static function (string $art, string $inhalt) use ($grenze, $qp): string {
            return '--' . $grenze . "\r\n" . 'Content-Type: ' . $art . '; charset=UTF-8' . "\r\n"
                . 'Content-Transfer-Encoding: quoted-printable' . "\r\n\r\n" . $qp($inhalt) . "\r\n";
        };
        return implode("\r\n", $kopf) . "\r\n\r\n"
            . $teil('text/plain', $text) . $teil('text/html', $html) . '--' . $grenze . "--\r\n";
    }

    /**
     * Ein Text für eine Kopfzeile: reines ASCII ohne Sonderzeichen bleibt, wie
     * es ist (Namen in Anführungszeichen), sonst Stücke „=?UTF-8?B?…?=“ nach
     * RFC 2047, je höchstens 75 Zeichen, ohne ein Zeichen zu teilen.
     */
    private static function kodiert(string $text, int $belegt): string
    {
        if (preg_match('/^[\x20-\x7e]*$/', $text) === 1 && strlen($text) + $belegt <= 78 && strpos($text, '=?') === false) {
            return $belegt === 6 && preg_match('/^[A-Za-z0-9 !#$%&\'*+\-\/=?^_`{|}~]*$/', $text) !== 1
                ? '"' . addcslashes($text, '"\\') . '"'
                : $text;
        }
        $stuecke = [];
        $stueck = '';
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $zeichen) {
            // 12 Zeichen Rahmen „=?UTF-8?B?“ und „?=“; Base64 macht aus 3 Bytes 4 Zeichen.
            if ($stueck !== '' && 12 + 4 * (int) ceil((strlen($stueck) + strlen($zeichen)) / 3) > 75) {
                $stuecke[] = $stueck;
                $stueck = '';
            }
            $stueck .= $zeichen;
        }
        $stuecke[] = $stueck;
        return implode("\r\n ", array_map(static function (string $s): string {
            return '=?UTF-8?B?' . base64_encode($s) . '?=';
        }, $stuecke));
    }

    // ------------------------------------------------------------ Senden

    /**
     * Schickt die Mail über den Server der Technik ($html: der zweite Teil
     * als HTML, null = nur reiner Text). $smtp: server, port, art
     * ('starttls' oder 'tls'), benutzer ('' = ohne Anmeldung), passwort.
     * Prüft das Zertifikat des Servers. Wirft MailFehler mit einer kurzen Art
     * des Fehlers (nie mit Passwort oder Text), Hinweis bei ungültigen Angaben.
     *
     * @param array{server:string,port:int,art:string,benutzer:string,passwort:string} $smtp
     */
    public static function senden(array $smtp, string $vonName, string $von, string $an, string $betreff, string $text, ?string $html = null): void
    {
        $nachricht = self::nachricht($vonName, $von, $an, $betreff, $text, new DateTimeImmutable('now'), $html);
        $server = self::serverPruefen($smtp['server']);
        $art = self::artPruefen($smtp['art']);
        $ziel = ($art === 'tls' ? 'tls://' : 'tcp://') . $server . ':' . (int) $smtp['port'];
        $strom = @stream_socket_client($ziel, $nummer, $meldung, self::SEKUNDEN);
        if ($strom === false) {
            throw new MailFehler($art === 'tls' ? 'Server nicht erreichbar oder TLS klappt nicht' : 'Server nicht erreichbar');
        }
        try {
            stream_set_timeout($strom, self::SEKUNDEN);
            $tls = static function ($s) use ($server): void {
                self::nichtsUngelesen($s);
                stream_context_set_option($s, ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $server]]);
                $methode = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0);
                if (@stream_socket_enable_crypto($s, true, $methode) !== true) {
                    throw new MailFehler('STARTTLS klappt nicht (Zertifikat oder Verschlüsselung)');
                }
            };
            self::gespraech($strom, $art === 'starttls' ? $tls : null, $smtp['benutzer'], $smtp['passwort'], $von, $an, $nachricht);
        } finally {
            fclose($strom);
        }
    }

    /**
     * Vor dem Verschlüsseln darf nichts mehr ungelesen sein: Was der Server vorher
     * im Klartext schickte, gälte sonst danach als Antwort der geprüften Verbindung.
     *
     * @param resource $strom
     */
    public static function nichtsUngelesen($strom): void
    {
        if ((int) (stream_get_meta_data($strom)['unread_bytes'] ?? 0) > 0) {
            throw new MailFehler('STARTTLS klappt nicht (unerwartete Antwort)');
        }
    }

    /**
     * Das Gespräch mit dem Server auf einem offenen Strom. $tls startet nach
     * „STARTTLS“ die Verschlüsselung (null = die Verbindung ist schon TLS). Die
     * Tests rufen es mit einem lokalen Paar von Strömen auf, ohne Netz.
     *
     * @param resource $strom
     * @param (callable(resource):void)|null $tls
     */
    public static function gespraech($strom, ?callable $tls, string $benutzer, string $passwort, string $von, string $an, string $nachricht): void
    {
        self::antwort($strom, [220], 'Begrüßung');
        $name = self::ehloName();
        $faehig = self::befehl($strom, 'EHLO ' . $name, [250], 'EHLO');
        if ($tls !== null) {
            if (!self::kann($faehig, 'STARTTLS')) {
                throw new MailFehler('Server bietet kein STARTTLS an');
            }
            self::befehl($strom, 'STARTTLS', [220], 'STARTTLS');
            $tls($strom);
            $faehig = self::befehl($strom, 'EHLO ' . $name, [250], 'EHLO');
        }
        if ($benutzer !== '') {
            $wege = self::authWege($faehig);
            if (in_array('PLAIN', $wege, true)) {
                self::befehl($strom, 'AUTH PLAIN ' . base64_encode("\0" . $benutzer . "\0" . $passwort), [235], 'Anmeldung');
            } elseif (in_array('LOGIN', $wege, true)) {
                self::befehl($strom, 'AUTH LOGIN', [334], 'Anmeldung');
                self::befehl($strom, base64_encode($benutzer), [334], 'Anmeldung');
                self::befehl($strom, base64_encode($passwort), [235], 'Anmeldung');
            } else {
                throw new MailFehler('Server bietet keine Anmeldung mit PLAIN oder LOGIN an');
            }
        }
        self::befehl($strom, 'MAIL FROM:<' . $von . '>', [250], 'Absender');
        self::befehl($strom, 'RCPT TO:<' . $an . '>', [250, 251], 'Empfänger');
        self::befehl($strom, 'DATA', [354], 'DATA');
        // Punkt am Zeilenanfang verdoppeln, damit keine Zeile die Nachricht beendet.
        $daten = (string) preg_replace('/^\./m', '..', $nachricht);
        self::schreiben($strom, $daten . ".\r\n");
        self::antwort($strom, [250], 'Nachricht');
        try {
            self::befehl($strom, 'QUIT', [221], 'QUIT');
        } catch (MailFehler $e) {
            // Die Mail ist angenommen; ein Fehler beim Verabschieden ändert daran nichts.
        }
    }

    /** Ein Name für EHLO: der Rechnername, wenn er wie einer aussieht, sonst eine Adresse in eckigen Klammern. */
    private static function ehloName(): string
    {
        $name = strtolower((string) gethostname());
        return preg_match('/^[a-z0-9\-]+(?:\.[a-z0-9\-]+)+$/', $name) === 1 ? $name : '[127.0.0.1]';
    }

    /** @param array<int,string> $zeilen */
    private static function kann(array $zeilen, string $was): bool
    {
        foreach ($zeilen as $zeile) {
            if (strtoupper(trim($zeile)) === $was) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int,string> $zeilen
     * @return array<int,string>
     */
    private static function authWege(array $zeilen): array
    {
        foreach ($zeilen as $zeile) {
            if (preg_match('/^AUTH[ =](.*)$/i', trim($zeile), $m) === 1) {
                return array_map('strtoupper', preg_split('/\s+/', trim($m[1])) ?: []);
            }
        }
        return [];
    }

    /**
     * @param resource $strom
     * @param array<int,int> $erwartet
     * @return array<int,string>
     */
    private static function befehl($strom, string $zeile, array $erwartet, string $schritt): array
    {
        self::schreiben($strom, $zeile . "\r\n");
        return self::antwort($strom, $erwartet, $schritt);
    }

    /** @param resource $strom */
    private static function schreiben($strom, string $daten): void
    {
        while ($daten !== '') {
            $n = @fwrite($strom, $daten);
            if ($n === false || $n === 0) {
                throw new MailFehler('Verbindung abgebrochen');
            }
            $daten = substr($daten, $n);
        }
    }

    /**
     * Liest eine Antwort des Servers (auch über mehrere Zeilen) und prüft den
     * Code. Gibt den Text der Zeilen ohne Code zurück.
     *
     * @param resource $strom
     * @param array<int,int> $erwartet
     * @return array<int,string>
     */
    private static function antwort($strom, array $erwartet, string $schritt): array
    {
        $zeilen = [];
        for ($n = 0; $n < 100; $n++) {
            $zeile = fgets($strom, 2048);
            if ($zeile === false) {
                $daten = stream_get_meta_data($strom);
                throw new MailFehler(!empty($daten['timed_out']) ? 'keine Antwort in ' . self::SEKUNDEN . ' Sekunden' : 'Verbindung abgebrochen');
            }
            if (preg_match('/^([0-9]{3})([ \-]?)(.*)$/', rtrim($zeile, "\r\n"), $m) !== 1) {
                throw new MailFehler('unverständliche Antwort');
            }
            $zeilen[] = $m[3];
            if ($m[2] !== '-') {
                $code = (int) $m[1];
                if (!in_array($code, $erwartet, true)) {
                    if ($schritt === 'Anmeldung' && $code === 535) {
                        throw new MailFehler('Anmeldung abgelehnt (535): Benutzer oder Passwort stimmt nicht');
                    }
                    throw new MailFehler('Server antwortet ' . $code . ' bei ' . $schritt);
                }
                return $zeilen;
            }
        }
        throw new MailFehler('unverständliche Antwort');
    }
}
