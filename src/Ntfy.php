<?php
// Mitteilung über Ntfy: Springt ein Tag auf Rot, schickt die App einmal den
// Text der Leitung an ein Thema auf einem Ntfy-Server: ohne Eintrag ntfy.sh
// (SERVER_VORGABE), wahlweise ein eigener. Thema und Server trägt die Technik
// ein, Text und Ein / Aus die Leitung (siehe Notbetreuung, Abschnitt Ntfy).
//
// Ntfy::senden() ist neben Mail::senden() (Mail an die Verteiler) die einzige
// Stelle der App, die etwas nach außen schickt. tests/test_datenschutz.php („Kein
// Aufruf nach außen“) lässt hier genau diese eine Stelle zu. In den Tests ersetzt Notbetreuung::setzeNtfySender() sie; kein Test
// ruft einen echten Server auf.

declare(strict_types=1);

/** Ein Fehler beim Senden. Die Meldung ist eine kurze Art des Fehlers, nie mit Schlüssel oder Text. */
final class NtfyFehler extends RuntimeException
{
}

final class Ntfy
{
    /** So lange wartet das Senden höchstens beim Verbinden und bei jedem Warten auf Daten, in Sekunden (siehe senden). */
    public const SEKUNDEN = 5;
    /** Vorgabe für den Text der Leitung. */
    public const TEXT_VORGABE = 'Achtung! Ampel auf Rot. Checkt eure Mails!';
    /** Der Server, wenn die Technik keinen eigenen einträgt. Steht nur im Code, nicht in der Datenbank. */
    public const SERVER_VORGABE = 'https://ntfy.sh';
    public const TEXT_MAX = 200;
    public const THEMA_MAX = 64;
    public const ADRESSE_MAX = 200;
    public const SCHLUESSEL_MAX = 200;

    /**
     * Die Adresse des Servers: nur https://, ein Rechnername, wahlweise ein Port
     * und ein Pfad; keine Zugangsdaten, keine Abfrage, kein Anker. Ohne
     * Schrägstrich am Ende.
     */
    public static function adressePruefen(string $roh): string
    {
        $adresse = rtrim(trim($roh), '/');
        $fehler = 'Die Adresse des Servers muss mit https:// beginnen, zum Beispiel https://ntfy.example.org.';
        if (strlen($adresse) > self::ADRESSE_MAX) {
            throw new Hinweis('Die Adresse des Servers ist zu lang (höchstens ' . self::ADRESSE_MAX . ' Zeichen).');
        }
        if (stripos($adresse, 'https://') !== 0 || preg_match('#^https://[A-Za-z0-9.\-]+(?::[0-9]{1,5})?(?:/[A-Za-z0-9._~\-/]*)?$#', $adresse) !== 1) {
            throw new Hinweis($fehler);
        }
        $teile = parse_url($adresse);
        if (!is_array($teile) || ($teile['host'] ?? '') === '' || isset($teile['user']) || isset($teile['query']) || isset($teile['fragment'])) {
            throw new Hinweis($fehler);
        }
        return 'https://' . substr($adresse, 8);
    }

    /** Ist $adresse der Server der Vorgabe (ntfy.sh, auch groß geschrieben oder mit Schrägstrich am Ende)? */
    public static function istVorgabe(string $adresse): bool
    {
        return strtolower(rtrim(trim($adresse), '/')) === self::SERVER_VORGABE;
    }

    /** Der Name des Themas: nur Buchstaben, Ziffern, - und _, höchstens THEMA_MAX Zeichen. */
    public static function themaPruefen(string $roh): string
    {
        $thema = trim($roh);
        if (preg_match('/^[A-Za-z0-9_\-]{1,' . self::THEMA_MAX . '}$/', $thema) !== 1) {
            throw new Hinweis('Der Name des Themas darf nur Buchstaben, Ziffern, - und _ enthalten (höchstens ' . self::THEMA_MAX . ' Zeichen).');
        }
        return $thema;
    }

    /** Der Zugangs-Schlüssel: sichtbare Zeichen ohne Leerzeichen. Die Meldung nennt ihn nie. */
    public static function schluesselPruefen(string $roh): string
    {
        $schluessel = trim($roh);
        if (strlen($schluessel) > self::SCHLUESSEL_MAX || preg_match('/^[\x21-\x7e]+$/', $schluessel) !== 1) {
            throw new Hinweis('Der Zugangs-Schlüssel darf nur Buchstaben, Ziffern und Satzzeichen ohne Leerzeichen enthalten (höchstens ' . self::SCHLUESSEL_MAX . ' Zeichen).');
        }
        return $schluessel;
    }

    /** Der Text der Leitung: reiner Text in einer Zeile, nicht leer, höchstens TEXT_MAX Zeichen. */
    public static function textPruefen(string $roh): string
    {
        $text = nb_text($roh);
        if ($text === null) {
            throw new Hinweis('Im Text steht ein Zeichen, das die App nicht lesen kann.');
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            throw new Hinweis('Schreib bitte einen Text für die Mitteilung.');
        }
        if (nb_laenge($text) > self::TEXT_MAX) {
            throw new Hinweis('Der Text ist zu lang (höchstens ' . self::TEXT_MAX . ' Zeichen).');
        }
        return $text;
    }

    /**
     * Schickt $text als reinen Text an $adresse/$thema. Die Grenze SEKUNDEN
     * gilt für die Verbindung und jedes Warten auf Daten des Servers, nicht für
     * die Namensauflösung und nicht für die Mitteilung als Ganzes. Folgt keiner
     * Weiterleitung. Wirft NtfyFehler mit einer kurzen Art des Fehlers.
     */
    public static function senden(string $adresse, string $thema, string $schluessel, string $text): void
    {
        $kopf = "Content-Type: text/plain; charset=utf-8\r\nConnection: close\r\n";
        if ($schluessel !== '') {
            $kopf .= 'Authorization: Bearer ' . $schluessel . "\r\n";
        }
        $kontext = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => $kopf,
                'content' => $text,
                'timeout' => self::SEKUNDEN,
                'follow_location' => 0,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $strom = @fopen($adresse . '/' . rawurlencode($thema), 'r', false, $kontext);
        if ($strom === false) {
            throw new NtfyFehler('Server nicht erreichbar');
        }
        try {
            $daten = stream_get_meta_data($strom);
            if (!empty($daten['timed_out'])) {
                throw new NtfyFehler('keine Antwort in ' . self::SEKUNDEN . ' Sekunden');
            }
            $erste = is_array($daten['wrapper_data'] ?? null) ? (string) ($daten['wrapper_data'][0] ?? '') : '';
            if (preg_match('~^HTTP/\S+\s+([0-9]{3})~', $erste, $m) !== 1) {
                throw new NtfyFehler('unverständliche Antwort');
            }
            $code = (int) $m[1];
            if ($code === 401 || $code === 403) {
                throw new NtfyFehler('Server antwortet ' . $code . ': Schlüssel fehlt oder stimmt nicht');
            }
            if ($code < 200 || $code > 299) {
                throw new NtfyFehler('Server antwortet ' . $code);
            }
        } finally {
            fclose($strom);
        }
    }
}
