<?php
// Kern: Umgebung, Datenbank, Zeit, kleine Helfer. Keine Ausgabe, kein HTML.

declare(strict_types=1);

/**
 * Die Version der App. Die eine Stelle dafür: bei einer neuen Version
 * hier hochzählen. Den Stand der Datenbank zeigt die Technik daneben.
 */
const NB_VERSION = '0.1.0';
/** Der Stand der Datenbank (PRAGMA user_version), den dieser Code anlegt und kennt. */
const NB_DB_STAND = 7;

/**
 * Vorgabe: so viele Plätze je Bereich sind höchstens "sichere" Plätze.
 * Die Leitung stellt die Zahl je Bereich in den Einstellungen ein (Notbetreuung::sicherePlaetze);
 * ein ausgelöster Tag merkt sich seine Zahl, ein älterer Tag ohne Zahl rechnet mit dieser Vorgabe.
 */
const NB_SICHERE_PLAETZE_VORGABE = 10;

/** Die Datei mit den letzten Fehlern wird höchstens so groß, dann bleiben die neuesten Zeilen. */
const NB_FEHLER_MAX_BYTES = 65536;
const NB_FEHLER_BEHALTEN = 100;

/** Bereiche: Schlüssel in der Datenbank => Anzeige. */
const NB_BEREICHE = ['U3' => 'U3', 'UE3' => 'Ü3'];

/** Eine Meldung, die so an Eltern oder Leitung gezeigt werden darf. */
final class Hinweis extends RuntimeException
{
}

function nb_wurzel(): string
{
    return dirname(__DIR__);
}

/** Umgebungsangabe lesen (PHP-FPM reicht sie über $_SERVER oder getenv durch). */
function nb_umgebung(string $name): ?string
{
    $wert = $_SERVER[$name] ?? null;
    if (is_string($wert) && $wert !== '') {
        return $wert;
    }
    $wert = getenv($name);
    return ($wert === false || $wert === '') ? null : $wert;
}

/** Ordner der Datenbank: APP_DATA_DIR, sonst data/ im Repository. */
function nb_daten_ordner(): string
{
    $ordner = nb_umgebung('APP_DATA_DIR');
    if ($ordner === null) {
        return nb_wurzel() . '/data';
    }
    $ordner = rtrim($ordner, '/');
    return $ordner === '' ? '/' : $ordner;
}

/**
 * Was zu einer bestimmten Kita gehört, liegt nicht im Code, sondern in
 * einem eigenen Ordner (APP_KITA_DIR): das Logo (logo.png) und die Datei
 * kita.txt mit Zeilen NAME=… (Name der Kita, Bildtext des Logos) und
 * GEBAUT=… (ein eigener Satz der Kita, unten auf der Seite „Datenschutz“, etwa wer
 * die App gebaut hat; ohne ihn steht dort kein Name).
 * Ohne Angabe oder ohne Ordner: kein Logo, ein neutraler Name, kein eigener Satz.
 * Aus dem Ordner wird nur gelesen, nie Code ausgeführt.
 */
const NB_KITA_NAME_NEUTRAL = 'Kita';

function nb_kita_ordner(): ?string
{
    $ordner = nb_umgebung('APP_KITA_DIR');
    if ($ordner === null) {
        return null;
    }
    $ordner = rtrim($ordner, '/');
    return ($ordner !== '' && is_dir($ordner)) ? $ordner : null;
}

/** Größte Datei für ein hochgeladenes Logo (Bytes). */
const NB_LOGO_MAX_BYTES = 500 * 1024;

/**
 * Ein Logo, das die Technik hochlädt, liegt im Datenordner der App
 * (APP_DATA_DIR) unter diesem festen Namen mit .png oder .jpg; nie im Ordner der
 * Kita, den das Einspielen jedes Mal neu schreibt. Es geht vor logo.png aus
 * dem Ordner der Kita.
 */
const NB_LOGO_NAME = 'logo-hochgeladen';
const NB_LOGO_ENDUNGEN = ['png' => 'image/png', 'jpg' => 'image/jpeg'];

/**
 * Ist die Datei ein PNG oder JPEG? Erkannt an den ersten Bytes und an
 * getimagesize, nicht am Namen.
 *
 * @return array{breite:int,hoehe:int,typ:string}|null typ ist image/png oder image/jpeg
 */
function nb_bild_pruefen(string $pfad): ?array
{
    if (!is_file($pfad) || !is_readable($pfad)) {
        return null;
    }
    $anfang = (string) file_get_contents($pfad, false, null, 0, 8);
    if ($anfang === "\x89PNG\r\n\x1a\n") {
        $erwartet = IMAGETYPE_PNG;
        $typ = 'image/png';
    } elseif (substr($anfang, 0, 3) === "\xFF\xD8\xFF") {
        $erwartet = IMAGETYPE_JPEG;
        $typ = 'image/jpeg';
    } else {
        return null;
    }
    $groesse = @getimagesize($pfad);
    if (!is_array($groesse) || $groesse[2] !== $erwartet || $groesse[0] <= 0 || $groesse[1] <= 0) {
        return null;
    }
    return ['breite' => (int) $groesse[0], 'hoehe' => (int) $groesse[1], 'typ' => $typ];
}

/** @return array{pfad:string,breite:int,hoehe:int,typ:string}|null das hochgeladene Logo, falls es eins gibt */
function nb_logo_hochgeladen(): ?array
{
    foreach (NB_LOGO_ENDUNGEN as $endung => $typ) {
        $pfad = nb_daten_ordner() . '/' . NB_LOGO_NAME . '.' . $endung;
        $bild = nb_bild_pruefen($pfad);
        if ($bild !== null && $bild['typ'] === $typ) {
            return ['pfad' => $pfad] + $bild;
        }
    }
    return null;
}

/**
 * Ein Logo übernehmen: nur PNG oder JPEG, höchstens NB_LOGO_MAX_BYTES. Erst in
 * eine Datei im selben Ordner schreiben, dann umbenennen; ein Logo mit der
 * anderen Endung wird danach entfernt. Abgelehnt: nichts bleibt liegen.
 */
function nb_logo_speichern(string $quelle): void
{
    $groesse = is_file($quelle) ? filesize($quelle) : false;
    if ($groesse === false || $groesse <= 0) {
        throw new Hinweis('Wähl bitte eine Bild-Datei aus.');
    }
    if ($groesse > NB_LOGO_MAX_BYTES) {
        throw new Hinweis('Die Datei ist zu groß. Das Logo darf höchstens ' . nb_groesse(NB_LOGO_MAX_BYTES) . ' haben.');
    }
    $bild = nb_bild_pruefen($quelle);
    if ($bild === null) {
        throw new Hinweis('Das ist kein PNG- oder JPEG-Bild. Nimm bitte ein Logo als PNG oder JPEG.');
    }
    $endung = (string) array_search($bild['typ'], NB_LOGO_ENDUNGEN, true);
    $ordner = nb_daten_ordner();
    $neu = $ordner . '/' . NB_LOGO_NAME . '-neu-' . bin2hex(random_bytes(6)) . '.tmp';
    if (!@copy($quelle, $neu) || !@rename($neu, $ordner . '/' . NB_LOGO_NAME . '.' . $endung)) {
        @unlink($neu);
        throw new RuntimeException('Das Logo ließ sich nicht im Datenordner speichern.');
    }
    foreach (array_keys(NB_LOGO_ENDUNGEN) as $andere) {
        if ($andere !== $endung) {
            @unlink($ordner . '/' . NB_LOGO_NAME . '.' . $andere);
        }
    }
}

/** Das hochgeladene Logo entfernen; danach gilt wieder logo.png aus dem Ordner der Kita. Gab es eins? */
function nb_logo_entfernen(): bool
{
    $weg = false;
    foreach (array_keys(NB_LOGO_ENDUNGEN) as $endung) {
        $pfad = nb_daten_ordner() . '/' . NB_LOGO_NAME . '.' . $endung;
        if (is_file($pfad) && @unlink($pfad)) {
            $weg = true;
        }
    }
    return $weg;
}

/**
 * Das Favicon, das die Technik hochlädt: wie das hochgeladene Logo im
 * Datenordner unter festem Namen, als favicon.png oder favicon.ico, immer nur
 * eine Datei. Geprüft wird nur der Kopf der Datei, ohne Bild-Bibliothek.
 */
const NB_FAVICON_NAME = 'favicon';
const NB_FAVICON_ENDUNGEN = ['png' => 'image/png', 'ico' => 'image/x-icon'];
const NB_FAVICON_MAX_BYTES = 200 * 1024;
/** Kantenlänge eines PNG-Favicons (Bildpunkte). */
const NB_FAVICON_PNG_MIN = 32;
const NB_FAVICON_PNG_MAX = 512;
/** Kantenlänge der Bilder in einer ICO-Datei und ihre Zahl. */
const NB_FAVICON_ICO_MIN = 16;
const NB_FAVICON_ICO_MAX = 256;
const NB_FAVICON_ICO_BILDER = 10;
/** Ab dieser Kantenlänge ist ein PNG-Favicon auch das Symbol für den Home-Bildschirm. */
const NB_FAVICON_HOME_MIN = 180;

/**
 * Ist die Datei ein erlaubtes Favicon? PNG: Kennung und IHDR-Kopf,
 * quadratisch, NB_FAVICON_PNG_MIN bis NB_FAVICON_PNG_MAX. ICO: Kopf einer
 * Icon-Datei (keine Cursor-Datei), 1 bis NB_FAVICON_ICO_BILDER Einträge, jeder
 * quadratisch mit NB_FAVICON_ICO_MIN bis NB_FAVICON_ICO_MAX, ganz innerhalb der
 * Datei, seine Daten ein PNG oder ein BMP. Name und Typ der Anfrage zählen
 * nicht. Abgelehnt: ein Hinweis mit einem Satz.
 *
 * @return array{typ:string,kante:int} kante: beim PNG seine Kantenlänge, beim ICO die des größten Bildes
 */
function nb_favicon_pruefen(string $pfad): array
{
    $groesse = is_file($pfad) ? filesize($pfad) : false;
    if ($groesse === false || $groesse <= 0) {
        throw new Hinweis('Wähl bitte eine Bild-Datei aus.');
    }
    if ($groesse > NB_FAVICON_MAX_BYTES) {
        throw new Hinweis('Die Datei ist zu groß. Das Favicon darf höchstens ' . nb_groesse(NB_FAVICON_MAX_BYTES) . ' haben.');
    }
    $daten = (string) file_get_contents($pfad);
    $kein = 'Das ist kein PNG- oder ICO-Bild. Nimm bitte ein Favicon als PNG oder ICO.';
    if (strncmp($daten, "\x89PNG\r\n\x1a\n", 8) === 0) {
        if (strlen($daten) < 24 || substr($daten, 8, 8) !== "\x00\x00\x00\x0dIHDR") {
            throw new Hinweis($kein);
        }
        $masse = unpack('Nbreite/Nhoehe', $daten, 16);
        $breite = (int) $masse['breite'];
        $hoehe = (int) $masse['hoehe'];
        if ($breite !== $hoehe) {
            throw new Hinweis('Das Bild ist nicht quadratisch (' . $breite . ' × ' . $hoehe . ' Bildpunkte). Nimm bitte ein quadratisches Bild.');
        }
        if ($breite < NB_FAVICON_PNG_MIN || $breite > NB_FAVICON_PNG_MAX) {
            throw new Hinweis('Das Bild hat ' . $breite . ' Bildpunkte Kantenlänge. Nimm bitte ein Bild mit ' . NB_FAVICON_PNG_MIN . ' bis ' . NB_FAVICON_PNG_MAX . ' Bildpunkten.');
        }
        return ['typ' => 'image/png', 'kante' => $breite];
    }
    if (strlen($daten) < 6) {
        throw new Hinweis($kein);
    }
    $kopf = unpack('vreserviert/vtyp/vzahl', $daten);
    if ((int) $kopf['reserviert'] !== 0 || !in_array((int) $kopf['typ'], [1, 2], true)) {
        throw new Hinweis($kein);
    }
    if ((int) $kopf['typ'] === 2) {
        throw new Hinweis('Das ist eine Cursor-Datei, kein Icon. Nimm bitte ein Favicon als PNG oder ICO.');
    }
    $zahl = (int) $kopf['zahl'];
    if ($zahl < 1 || $zahl > NB_FAVICON_ICO_BILDER) {
        throw new Hinweis('Die ICO-Datei enthält ' . $zahl . ' Bilder. Erlaubt sind 1 bis ' . NB_FAVICON_ICO_BILDER . '.');
    }
    $verzeichnis = 6 + 16 * $zahl;
    if (strlen($daten) < $verzeichnis) {
        throw new Hinweis('Die ICO-Datei ist unvollständig. Nimm bitte eine andere Datei.');
    }
    $kante = 0;
    for ($i = 0; $i < $zahl; $i++) {
        $eintrag = unpack('Cbreite/Choehe/Cfarben/Creserviert/vebenen/vbits/Vlaenge/Vanfang', $daten, 6 + 16 * $i);
        $breite = (int) $eintrag['breite'] === 0 ? 256 : (int) $eintrag['breite'];
        $hoehe = (int) $eintrag['hoehe'] === 0 ? 256 : (int) $eintrag['hoehe'];
        if ($breite !== $hoehe) {
            throw new Hinweis('Ein Bild in der ICO-Datei ist nicht quadratisch (' . $breite . ' × ' . $hoehe . ' Bildpunkte). Nimm bitte nur quadratische Bilder.');
        }
        if ($breite < NB_FAVICON_ICO_MIN || $breite > NB_FAVICON_ICO_MAX) {
            throw new Hinweis('Ein Bild in der ICO-Datei hat ' . $breite . ' Bildpunkte Kantenlänge. Erlaubt sind ' . NB_FAVICON_ICO_MIN . ' bis ' . NB_FAVICON_ICO_MAX . '.');
        }
        $laenge = (int) $eintrag['laenge'];
        $anfang = (int) $eintrag['anfang'];
        if ($laenge <= 0 || $anfang < $verzeichnis || $anfang + $laenge > strlen($daten)) {
            throw new Hinweis('Ein Bild in der ICO-Datei reicht über das Ende der Datei hinaus. Nimm bitte eine andere Datei.');
        }
        $bild = substr($daten, $anfang, min($laenge, 8));
        $bmp = strlen($bild) >= 4 && in_array((int) unpack('V', $bild)[1], [40, 108, 124], true);
        if ($bild !== "\x89PNG\r\n\x1a\n" && !$bmp) {
            throw new Hinweis('Ein Bild in der ICO-Datei ist weder PNG noch BMP. Nimm bitte eine andere Datei.');
        }
        $kante = max($kante, $breite);
    }
    return ['typ' => 'image/x-icon', 'kante' => $kante];
}

/**
 * Das hochgeladene Favicon, falls es eins gibt. adresse: die feste Adresse
 * zum Format mit einem Stand, damit ein Browser nach dem Wechsel das neue lädt;
 * home: ein PNG ab NB_FAVICON_HOME_MIN, auch das Symbol für den Home-Bildschirm.
 *
 * @return array{pfad:string,typ:string,kante:int,adresse:string,stand:string,home:bool}|null
 */
function nb_favicon(): ?array
{
    foreach (NB_FAVICON_ENDUNGEN as $endung => $typ) {
        $pfad = nb_daten_ordner() . '/' . NB_FAVICON_NAME . '.' . $endung;
        if (!is_file($pfad)) {
            continue;
        }
        try {
            $bild = nb_favicon_pruefen($pfad);
        } catch (Hinweis $e) {
            continue;
        }
        if ($bild['typ'] !== $typ) {
            continue;
        }
        $stand = dechex((int) filemtime($pfad)) . dechex((int) filesize($pfad));
        return ['pfad' => $pfad] + $bild + [
            'adresse' => '/' . NB_FAVICON_NAME . '.' . $endung . '?v=' . $stand,
            'stand' => $stand,
            'home' => $typ === 'image/png' && $bild['kante'] >= NB_FAVICON_HOME_MIN,
        ];
    }
    return null;
}

/**
 * Ein Favicon übernehmen (geprüft mit nb_favicon_pruefen). Erst in eine Datei
 * im selben Ordner schreiben, dann umbenennen; ein Favicon im anderen Format
 * wird danach entfernt. Abgelehnt: nichts bleibt liegen.
 *
 * @return array{typ:string,kante:int}
 */
function nb_favicon_speichern(string $quelle): array
{
    $bild = nb_favicon_pruefen($quelle);
    $endung = (string) array_search($bild['typ'], NB_FAVICON_ENDUNGEN, true);
    $ordner = nb_daten_ordner();
    $neu = $ordner . '/' . NB_FAVICON_NAME . '-neu-' . bin2hex(random_bytes(6)) . '.tmp';
    if (!@copy($quelle, $neu) || !@rename($neu, $ordner . '/' . NB_FAVICON_NAME . '.' . $endung)) {
        @unlink($neu);
        throw new RuntimeException('Das Favicon ließ sich nicht im Datenordner speichern.');
    }
    foreach (array_keys(NB_FAVICON_ENDUNGEN) as $andere) {
        if ($andere !== $endung) {
            @unlink($ordner . '/' . NB_FAVICON_NAME . '.' . $andere);
        }
    }
    return $bild;
}

/** Das hochgeladene Favicon entfernen. Gab es eins? */
function nb_favicon_entfernen(): bool
{
    $weg = false;
    foreach (array_keys(NB_FAVICON_ENDUNGEN) as $endung) {
        $pfad = nb_daten_ordner() . '/' . NB_FAVICON_NAME . '.' . $endung;
        if (is_file($pfad) && @unlink($pfad)) {
            $weg = true;
        }
    }
    return $weg;
}

/**
 * Die Angaben der Kita. logo ist das hochgeladene Logo (Datenordner) oder,
 * ohne das, logo.png aus dem Ordner der Kita, jeweils mit Breite, Höhe, Typ und
 * der Adresse fürs Bild; null, wenn es kein lesbares Bild gibt. Ein
 * hochgeladenes Logo bekommt einen Stand in der Adresse, damit ein Browser
 * nach dem Wechsel das neue lädt.
 *
 * @return array{name:string,gebaut:string,logo:array{pfad:string,breite:int,hoehe:int,typ:string,adresse:string,hochgeladen:bool}|null}
 */
function nb_kita(): array
{
    $kita = ['name' => NB_KITA_NAME_NEUTRAL, 'gebaut' => '', 'logo' => null];
    $hoch = nb_logo_hochgeladen();
    if ($hoch !== null) {
        $stand = dechex((int) filemtime($hoch['pfad'])) . dechex((int) filesize($hoch['pfad']));
        $kita['logo'] = $hoch + ['adresse' => '/logo.png?v=' . $stand, 'hochgeladen' => true];
    }
    $ordner = nb_kita_ordner();
    if ($ordner === null) {
        return $kita;
    }
    $werte = nb_env_lesen($ordner . '/kita.txt');
    $name = trim(preg_replace('/\s+/u', ' ', $werte['NAME'] ?? '') ?? '');
    if ($name !== '') {
        $kita['name'] = $name;
    }
    $kita['gebaut'] = trim(preg_replace('/\s+/u', ' ', $werte['GEBAUT'] ?? '') ?? '');
    if ($kita['logo'] === null) {
        $pfad = $ordner . '/logo.png';
        $bild = nb_bild_pruefen($pfad);
        if ($bild !== null && $bild['typ'] === 'image/png') {
            $kita['logo'] = ['pfad' => $pfad] + $bild + ['adresse' => '/logo.png', 'hochgeladen' => false];
        }
    }
    return $kita;
}

function nb_db_pfad(): string
{
    return rtrim(nb_daten_ordner(), '/') . '/app.sqlite';
}

/** Env-Datei: APP_ENV_FILE, sonst .env im Repository, falls vorhanden. */
function nb_env_datei(): ?string
{
    $datei = nb_umgebung('APP_ENV_FILE');
    if ($datei !== null) {
        return $datei;
    }
    $lokal = nb_wurzel() . '/.env';
    return is_file($lokal) ? $lokal : null;
}

/**
 * Zeilen NAME=wert lesen. Leere Zeilen und Zeilen mit # werden übersprungen,
 * umschließende Anführungszeichen entfernt.
 *
 * @return array<string,string>
 */
function nb_env_lesen(?string $datei): array
{
    if ($datei === null || !is_file($datei) || !is_readable($datei)) {
        return [];
    }
    $zeilen = file($datei, FILE_IGNORE_NEW_LINES);
    if ($zeilen === false) {
        return [];
    }
    $werte = [];
    foreach ($zeilen as $zeile) {
        $zeile = trim($zeile);
        if ($zeile === '' || $zeile[0] === '#') {
            continue;
        }
        if (strncmp($zeile, 'export ', 7) === 0) {
            $zeile = ltrim(substr($zeile, 7));
        }
        $pos = strpos($zeile, '=');
        if ($pos === false || $pos === 0) {
            continue;
        }
        $name = trim(substr($zeile, 0, $pos));
        $wert = trim(substr($zeile, $pos + 1));
        $laenge = strlen($wert);
        if ($laenge >= 2) {
            $erstes = $wert[0];
            if (($erstes === '"' || $erstes === "'") && $wert[$laenge - 1] === $erstes) {
                $wert = substr($wert, 1, -1);
            }
        }
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1) {
            $werte[$name] = $wert;
        }
    }
    return $werte;
}

function nb_zeitzone(): DateTimeZone
{
    $name = nb_umgebung('APP_TIMEZONE');
    if ($name !== null) {
        try {
            return new DateTimeZone($name);
        } catch (Throwable $e) {
            // unbekannter Name: Vorgabe nehmen
        }
    }
    return new DateTimeZone('Europe/Berlin');
}

/**
 * Die aktuelle Zeit. Nur beim lokalen Ausprobieren (eingebauter PHP-Server oder
 * Kommandozeile) lässt sie sich mit NB_TEST_ZEIT="2026-12-02 18:05" vorgeben.
 */
function nb_jetzt(): DateTimeImmutable
{
    $zone = nb_zeitzone();
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
        $test = nb_umgebung('NB_TEST_ZEIT');
        if ($test !== null) {
            $zeit = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $test, $zone);
            if ($zeit !== false) {
                return $zeit;
            }
        }
    }
    return new DateTimeImmutable('now', $zone);
}

/** Datenbank öffnen und, falls nötig, anlegen. ':memory:' für Tests. */
function nb_db_oeffnen(string $pfad): PDO
{
    if ($pfad !== ':memory:') {
        $ordner = dirname($pfad);
        if (!is_dir($ordner) && !mkdir($ordner, 0770, true) && !is_dir($ordner)) {
            throw new RuntimeException('Der Daten-Ordner lässt sich nicht anlegen.');
        }
    }
    $db = new PDO('sqlite:' . $pfad);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA busy_timeout = 5000');
    // Gelöschtes und Überschriebenes (z. B. eine geleerte IP-Adresse) mit Nullen
    // überschreiben, damit es nicht lesbar in der Datei stehen bleibt. Gilt nur für diese
    // Verbindung, ändert die Datei und ihren Aufbau nicht.
    $db->exec('PRAGMA secure_delete = ON');
    nb_schema($db);
    return $db;
}

function nb_schema(PDO $db): void
{
    // Eine Datenbank aus einem neueren Stand der App: nicht anfassen. Dieser Code kennt ihren Aufbau
    // nicht und könnte sie beschädigen (etwa nach dem Zurückspielen eines älteren Codes).
    $stand = (int) $db->query('PRAGMA user_version')->fetchColumn();
    if ($stand > NB_DB_STAND) {
        throw new RuntimeException('Die Datenbank hat den Stand ' . $stand . ', dieser Code kennt nur bis Stand ' . NB_DB_STAND
            . '. Spiel bitte den neueren Code ein oder hol eine Sicherung zurück, die zu diesem Stand passt.');
    }
    // Bekannte Geräte von Leitung und Technik für die Gesamtbremse (Notbetreuung::geraetMerken):
    // je Art der HMAC der Kennung des Browsers und die Zeit der letzten Anmeldung. Nur eine neue
    // Tabelle, die fehlen darf, ohne neuen Stand: ältere Stände der App kennen sie nicht und laufen
    // weiter. Steht die Tabelle schon da, schreibt die Anweisung nichts. Nicht in der Sicherung.
    $db->exec(
        "CREATE TABLE IF NOT EXISTS geraete (
            art TEXT NOT NULL,
            hash TEXT NOT NULL,
            zuletzt INTEGER NOT NULL,
            PRIMARY KEY (art, hash)
        )"
    );
    $version = (int) $db->query('PRAGMA user_version')->fetchColumn();
    if ($version >= NB_DB_STAND) {
        nb_versuche_indizes($db);
        nb_mail_vorlage_umziehen($db);
        return;
    }
    $db->exec('BEGIN IMMEDIATE');
    try {
        $version = (int) $db->query('PRAGMA user_version')->fetchColumn();
        if ($version < 1) {
            $db->exec(
                "CREATE TABLE IF NOT EXISTS einstellungen (
                    name TEXT PRIMARY KEY,
                    wert TEXT NOT NULL
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS gruppen (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL,
                    bereich TEXT NOT NULL CHECK (bereich IN ('U3','UE3')),
                    position INTEGER NOT NULL DEFAULT 0
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS kinder (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    vorname TEXT NOT NULL,
                    zusatz TEXT NOT NULL DEFAULT '',
                    gruppe_id INTEGER NOT NULL REFERENCES gruppen(id),
                    haelfte TEXT NOT NULL CHECK (haelfte IN ('A','B')),
                    zaehler REAL NOT NULL DEFAULT 0,
                    letzter_platz TEXT,
                    aktiv INTEGER NOT NULL DEFAULT 1,
                    erstellt TEXT NOT NULL
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS abwesenheiten (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    kind_id INTEGER NOT NULL REFERENCES kinder(id),
                    von TEXT NOT NULL,
                    bis TEXT NOT NULL,
                    grund TEXT NOT NULL DEFAULT ''
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS tage (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    datum TEXT NOT NULL,
                    bereich TEXT NOT NULL CHECK (bereich IN ('U3','UE3')),
                    plaetze INTEGER NOT NULL,
                    haelfte_vorn TEXT NOT NULL CHECK (haelfte_vorn IN ('A','B')),
                    status TEXT NOT NULL DEFAULT 'offen' CHECK (status IN ('offen','gesperrt','geschlossen')),
                    gezaehlt INTEGER NOT NULL DEFAULT 0,
                    ausgeloest_am TEXT NOT NULL,
                    geschlossen_am TEXT,
                    UNIQUE (datum, bereich)
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS plaetze (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    tag_id INTEGER NOT NULL REFERENCES tage(id) ON DELETE CASCADE,
                    kind_id INTEGER NOT NULL REFERENCES kinder(id),
                    art TEXT NOT NULL CHECK (art IN ('sicher','not')),
                    status TEXT NOT NULL CHECK (status IN ('belegt','abgegeben','gestrichen')),
                    gezaehlt INTEGER NOT NULL DEFAULT 0,
                    letzter_vorher TEXT,
                    UNIQUE (tag_id, kind_id)
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS verlauf (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    tag_id INTEGER NOT NULL REFERENCES tage(id) ON DELETE CASCADE,
                    kind_id INTEGER NOT NULL REFERENCES kinder(id),
                    aktion TEXT NOT NULL,
                    wer TEXT NOT NULL CHECK (wer IN ('eltern','leitung')),
                    vorher TEXT NOT NULL DEFAULT '',
                    nachher TEXT NOT NULL DEFAULT '',
                    zeit TEXT NOT NULL,
                    zurueck INTEGER NOT NULL DEFAULT 0,
                    zurueck_wer TEXT,
                    zurueck_zeit TEXT
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS kommentare (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    datum TEXT NOT NULL,
                    von TEXT NOT NULL,
                    text TEXT NOT NULL,
                    zeit TEXT NOT NULL,
                    geloescht INTEGER NOT NULL DEFAULT 0
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS versuche (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    art TEXT NOT NULL,
                    ip TEXT NOT NULL,
                    zeit INTEGER NOT NULL
                )"
            );
            $db->exec(
                "CREATE TABLE IF NOT EXISTS sitzungen (
                    hash TEXT PRIMARY KEY,
                    bis INTEGER NOT NULL
                )"
            );
            $db->exec('CREATE INDEX IF NOT EXISTS idx_plaetze_kind ON plaetze (kind_id)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_verlauf_tag ON verlauf (tag_id)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_kommentare_datum ON kommentare (datum)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_abwesend_kind ON abwesenheiten (kind_id)');

            // Nur für eine neue Datenbank. „Namen verstecken“ ist hier an; eine bestehende Datenbank kommt
            // nie hierher und behält ihren Wert (ohne Zeile gilt dort weiter „aus“, Notbetreuung::namenVersteckt).
            $vorgaben = [
                'geheim' => bin2hex(random_bytes(32)),
                'namen_verstecken' => '1',
                'eltern_passwort_an' => '0',
                'eltern_passwort_hash' => '',
                'admin_hash' => '',
                'schliesszeit' => '18:00',
                'plaetze_U3' => '12',
                'plaetze_UE3' => '15',
            ];
            $einfuegen = $db->prepare('INSERT OR IGNORE INTO einstellungen (name, wert) VALUES (?, ?)');
            foreach ($vorgaben as $name => $wert) {
                $einfuegen->execute([$name, $wert]);
            }
            $db->exec('PRAGMA user_version = 1');
        }
        if ($version < 2) {
            // Wann die Leitung den Tag wieder geöffnet hat (leer = nicht wieder geöffnet).
            // Nur eine neue, leere Spalte: bestehende Daten bleiben, ältere Stände der App laufen damit weiter.
            $db->exec('ALTER TABLE tage ADD COLUMN wieder_offen_am TEXT');
            $db->exec('PRAGMA user_version = 2');
        }
        if ($version < 3) {
            // Wie die freien Plätze eines Tages vergeben werden. Nur Ergänzungen: drei neue, leere
            // Spalten am Tag und eine neue Tabelle. Ein Tag ohne Angabe gilt als „Sofort“ (wie bisher);
            // ältere Stände der App lesen und schreiben die Datei weiter (sie kennen die Spalten nicht und
            // lassen sie leer). Jede Spalte nur, wenn sie fehlt: so geht der Schritt auch auf einer Datei,
            // die schon einen Teil davon hat.
            $spalten = [];
            foreach ($db->query('PRAGMA table_info(tage)')->fetchAll(PDO::FETCH_ASSOC) as $spalte) {
                $spalten[(string) $spalte['name']] = true;
            }
            $neu = [
                'vergabe' => 'TEXT',        // 'sofort', 'losen', 'reihe'; leer = 'sofort'
                'anmelden_bis' => 'TEXT',   // Ende des Anmeldens "2026-12-02 08:00:00" (nur losen, reihe)
                'vergeben_am' => 'TEXT',    // wann die Vergabe gelaufen ist; leer = noch nicht
            ];
            foreach ($neu as $name => $art) {
                if (!isset($spalten[$name])) {
                    $db->exec('ALTER TABLE tage ADD COLUMN ' . $name . ' ' . $art);
                }
            }
            $db->exec(
                "CREATE TABLE IF NOT EXISTS anmeldungen (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    tag_id INTEGER NOT NULL REFERENCES tage(id) ON DELETE CASCADE,
                    kind_id INTEGER NOT NULL REFERENCES kinder(id),
                    status TEXT NOT NULL DEFAULT 'angemeldet',
                    zeit TEXT NOT NULL,
                    geaendert TEXT,
                    rang INTEGER,
                    zaehler_damals REAL,
                    letzter_damals TEXT,
                    UNIQUE (tag_id, kind_id)
                )"
            );
            $db->exec('PRAGMA user_version = 3');
        }
        if ($version < 4) {
            // Die IP-Adresse, von der ein Schritt der Eltern kam (nur die Leitung sieht sie,
            // nach Notbetreuung::IP_TAGE Tagen wird sie geleert). Nur Ergänzungen: neue, leere Spalten,
            // jede nur, wenn sie fehlt. Ältere Einträge haben keine IP; ältere Stände der App lesen und
            // schreiben die Datei weiter (sie kennen die Spalten nicht und lassen sie leer).
            $neu = [
                'verlauf' => ['ip', 'zurueck_ip'],          // der Schritt; das Zurücknehmen durch Eltern
                'kommentare' => ['ip'],                     // Kommentar der Eltern
                'anmeldungen' => ['ip', 'zurueck_ip'],      // Anmelden; Abmelden (Anmeldung zurückgenommen)
            ];
            foreach ($neu as $tabelle => $namen) {
                $spalten = [];
                foreach ($db->query('PRAGMA table_info(' . $tabelle . ')')->fetchAll(PDO::FETCH_ASSOC) as $spalte) {
                    $spalten[(string) $spalte['name']] = true;
                }
                foreach ($namen as $name) {
                    if (!isset($spalten[$name])) {
                        $db->exec('ALTER TABLE ' . $tabelle . ' ADD COLUMN ' . $name . ' TEXT');
                    }
                }
            }
            $db->exec('PRAGMA user_version = 4');
        }
        if ($version < 5) {
            // Wie viele Plätze eines Tages höchstens sichere Plätze sind (leer = ein älterer Tag, er
            // rechnet mit NB_SICHERE_PLAETZE_VORGABE). Nur eine neue, leere Spalte, und nur, wenn sie
            // fehlt: bestehende Daten bleiben, ältere Stände der App lesen und schreiben die Datei weiter.
            $spalten = [];
            foreach ($db->query('PRAGMA table_info(tage)')->fetchAll(PDO::FETCH_ASSOC) as $spalte) {
                $spalten[(string) $spalte['name']] = true;
            }
            if (!isset($spalten['sichere_plaetze'])) {
                $db->exec('ALTER TABLE tage ADD COLUMN sichere_plaetze INTEGER');
            }
            $db->exec('PRAGMA user_version = 5');
        }
        if ($version < 6) {
            // Offene Angebote zum Tauschen zweier Plätze an zwei Tagen (Notbetreuung::tauschAnbieten).
            // Nur eine neue Tabelle, nichts an den bestehenden; ältere Stände der App kennen sie nicht und
            // laufen weiter. Ein Angebot lebt nur, bis es angenommen, abgelehnt, zurückgezogen wird oder
            // verfällt; mit seinem Tag oder Kind geht es mit (ON DELETE CASCADE, auch für ältere Stände).
            // Je Kind und Tag höchstens ein offenes Angebot (UNIQUE). 'stand' ist der Stand beider Kinder an
            // beiden Tagen beim Anbieten: ändert er sich, gilt das Angebot nicht mehr.
            $db->exec(
                "CREATE TABLE IF NOT EXISTS tausch_angebote (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    von_tag_id INTEGER NOT NULL REFERENCES tage(id) ON DELETE CASCADE,
                    von_kind_id INTEGER NOT NULL REFERENCES kinder(id) ON DELETE CASCADE,
                    an_tag_id INTEGER NOT NULL REFERENCES tage(id) ON DELETE CASCADE,
                    an_kind_id INTEGER NOT NULL REFERENCES kinder(id) ON DELETE CASCADE,
                    stand TEXT NOT NULL,
                    zeit TEXT NOT NULL,
                    UNIQUE (von_tag_id, von_kind_id)
                )"
            );
            $db->exec('PRAGMA user_version = 6');
        }
        if ($version < 7) {
            // Bis wann die Eltern ihr Kind an diesem Tag in diesem Bereich abholen ("14:00"; leer = keine
            // Angabe). Gehört zum Tag und geht mit ihm. Nur eine neue, leere Spalte, und nur, wenn sie fehlt:
            // bestehende Daten bleiben, ältere Stände der App lesen und schreiben die Datei weiter.
            $spalten = [];
            foreach ($db->query('PRAGMA table_info(tage)')->fetchAll(PDO::FETCH_ASSOC) as $spalte) {
                $spalten[(string) $spalte['name']] = true;
            }
            if (!isset($spalten['abholen_bis'])) {
                $db->exec('ALTER TABLE tage ADD COLUMN abholen_bis TEXT');
            }
            $db->exec('PRAGMA user_version = 7');
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    nb_versuche_indizes($db);
    nb_mail_vorlage_umziehen($db);
}

/**
 * Zwei Indizes für die Fehlversuche: je Art und IP (Bremse je IP) und je Art (Gesamtbremse,
 * Aufräumen). Ohne neuen Stand: ältere Stände der App lassen sie liegen und laufen weiter;
 * stehen sie schon da, schreibt die Anweisung nichts.
 */
function nb_versuche_indizes(PDO $db): void
{
    $db->exec('CREATE INDEX IF NOT EXISTS idx_versuche_art_ip_zeit ON versuche (art, ip, zeit)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_versuche_art_zeit ON versuche (art, zeit)');
}

/**
 * Umzug der Mail-Vorlage (Mail bei Rot von selbst): Bis dahin hatte die Leitung eine Vorlage mit
 * dem Platzhalter {link}; jetzt setzt die App den Link selbst zwischen Text und
 * Abbinder. Eine eigene alte Vorlage (mail_text, ohne Zeile mail_abbinder)
 * wird ohne Verlust geteilt (Mail::vorlageTeilen): was vor {link} steht, wird
 * der Text, was danach steht, der Abbinder; ohne {link} stand der Link unten,
 * dann ist alles der Text und der Abbinder leer. Die alte Vorlage bleibt
 * unverändert als mail_text_alt stehen, gelöscht wird nichts (auch mail_betreff
 * nicht, das nicht mehr benutzt wird). Ohne neuen Stand der Datenbank, wie die
 * Indizes oben: es sind nur Zeilen bei den Einstellungen, ältere Stände der App
 * lesen sie weiter (sie hängen den Link dann unten an). Danach steht die Zeile
 * mail_abbinder da, ein zweiter Aufruf ändert nichts; neue Vorlagen schreibt
 * Notbetreuung::setzeMailLeitung immer mit dieser Zeile.
 */
function nb_mail_vorlage_umziehen(PDO $db): void
{
    $abfrage = $db->query("SELECT name, wert FROM einstellungen WHERE name IN ('mail_text', 'mail_abbinder')");
    $zeilen = $abfrage === false ? [] : $abfrage->fetchAll(PDO::FETCH_KEY_PAIR);
    $alt = (string) ($zeilen['mail_text'] ?? '');
    if ($alt === '' || array_key_exists('mail_abbinder', $zeilen)) {
        return;
    }
    $teile = Mail::vorlageTeilen($alt);
    $db->exec('BEGIN IMMEDIATE');
    try {
        $setzen = $db->prepare('INSERT INTO einstellungen (name, wert) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET wert = excluded.wert');
        $db->prepare('INSERT OR IGNORE INTO einstellungen (name, wert) VALUES (?, ?)')->execute(['mail_text_alt', $alt]);
        // Ein leerer Text (die alte Vorlage begann mit {link}) wäre ungültig: dann gilt der Vorschlag.
        $setzen->execute(['mail_text', $teile['text'] === Mail::TEXT_VORGABE ? '' : $teile['text']]);
        $setzen->execute(['mail_abbinder', $teile['abbinder']]);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

// ---------------------------------------------------------------- Texte

/** Ränder entfernen, Steuerzeichen raus; null bei ungültigem UTF-8. */
function nb_text(string $text): ?string
{
    if (preg_match('//u', $text) !== 1) {
        return null;
    }
    // Der Browser schickt einen Umbruch als zwei Zeichen, zählt ihn im Feld aber als eins.
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    if ($text === null) {
        return null;
    }
    $text = preg_replace('/^\s+|\s+$/u', '', $text);
    return $text === null ? null : $text;
}

/** Eine Zahl mit dem passenden Wort: nb_anzahl(1, 'Platz', 'Plätze') = „1 Platz“. */
function nb_anzahl(int $zahl, string $eins, string $mehr): string
{
    return $zahl . ' ' . ($zahl === 1 ? $eins : $mehr);
}

/** Länge in Zeichen (ohne die Erweiterung mbstring). */
function nb_laenge(string $text): int
{
    $n = preg_match_all('/./us', $text);
    return $n === false ? strlen($text) : $n;
}

function nb_datum_gueltig(string $datum): bool
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $datum, $m) !== 1) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** "U3", "Ü3", "ue3" ... => 'U3' oder 'UE3'; sonst null. */
function nb_bereich_lesen(string $text): ?string
{
    $text = trim($text);
    if (in_array($text, ['U3', 'u3'], true)) {
        return 'U3';
    }
    if (in_array($text, ['Ü3', 'ü3', 'UE3', 'Ue3', 'ue3'], true)) {
        return 'UE3';
    }
    return null;
}

function nb_bereich_name(string $bereich): string
{
    return NB_BEREICHE[$bereich] ?? $bereich;
}

/** Zähler anzeigen: ganze Zahl ohne Komma, sonst mit Komma. */
function nb_zahl(float $zahl): string
{
    $gerundet = round($zahl, 2);
    if (abs($gerundet - round($gerundet)) < 0.005) {
        return (string) (int) round($gerundet);
    }
    return str_replace('.', ',', rtrim(rtrim(number_format($gerundet, 2, '.', ''), '0'), '.'));
}

/** "Mittwoch, 2. Dezember 2026" */
function nb_datum_lang(string $datum): string
{
    $tage = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
    $monate = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August',
        'September', 'Oktober', 'November', 'Dezember'];
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $datum, new DateTimeZone('UTC'));
    if ($d === false) {
        return $datum;
    }
    return $tage[(int) $d->format('w')] . ', ' . (int) $d->format('j') . '. '
        . $monate[(int) $d->format('n')] . ' ' . $d->format('Y');
}

/** Datum um $tage Tage verschieben (auch rückwärts). */
function nb_tag_weiter(string $datum, int $tage): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $datum, new DateTimeZone('UTC'));
    if ($d === false) {
        return $datum;
    }
    return $d->modify(($tage >= 0 ? '+' : '') . $tage . ' days')->format('Y-m-d');
}

/**
 * Die Werktage (Montag bis Freitag) von $von bis einschließlich $von + $monate Monate.
 *
 * @return array<int,string>
 */
function nb_werktage(string $von, int $monate): array
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $von, new DateTimeZone('UTC'));
    if ($d === false) {
        return [];
    }
    // Monatsende beachten: 30.11. + 3 Monate ist der 28.02., nicht der 02.03.
    $ziel = $d->modify('first day of this month')->modify('+' . $monate . ' months');
    $tag = min((int) $d->format('j'), (int) $ziel->format('t'));
    $ende = $ziel->setDate((int) $ziel->format('Y'), (int) $ziel->format('n'), $tag);
    $tage = [];
    while ($d <= $ende) {
        if ((int) $d->format('N') <= 5) {
            $tage[] = $d->format('Y-m-d');
        }
        $d = $d->modify('+1 day');
    }
    return $tage;
}

/** "Mi" (Wochentag in zwei Buchstaben) */
function nb_wochentag_kurz(string $datum): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $datum, new DateTimeZone('UTC'));
    if ($d === false) {
        return '';
    }
    return ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) $d->format('w')];
}

/** "02.12.2026" */
function nb_datum_kurz(?string $datum): string
{
    if ($datum === null || !nb_datum_gueltig($datum)) {
        return '';
    }
    return substr($datum, 8, 2) . '.' . substr($datum, 5, 2) . '.' . substr($datum, 0, 4);
}

/**
 * Ein Zeitpunkt "2026-12-03 18:00" in Worten, von $heute aus gesehen:
 * "heute um 18:00 Uhr", "morgen um 18:00 Uhr", "am 05.12.2026 um 18:00 Uhr".
 * Hinter "bis" ohne "am" ($mitAm = false): "bis 05.12.2026 um 18:00 Uhr".
 */
function nb_wann(string $zeitpunkt, string $heute, bool $mitAm = true): string
{
    $datum = substr($zeitpunkt, 0, 10);
    $uhr = substr($zeitpunkt, 11, 5);
    if ($datum === $heute) {
        $tag = 'heute';
    } elseif ($datum === nb_tag_weiter($heute, 1)) {
        $tag = 'morgen';
    } else {
        $tag = ($mitAm ? 'am ' : '') . nb_datum_kurz($datum);
    }
    return $tag . ' um ' . $uhr . ' Uhr';
}

/** Uhrzeit "09:14" aus "2026-12-02 09:14:33". */
/**
 * Eine IP-Adresse zum Speichern: nur eine gültige IPv4- oder IPv6-Adresse,
 * in ihrer kurzen Schreibweise und höchstens 45 Zeichen lang; sonst null (keine IP).
 */
function nb_ip(?string $ip): ?string
{
    if ($ip === null || $ip === '' || strlen($ip) > 45 || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return null;
    }
    $binaer = inet_pton($ip);
    $kurz = $binaer !== false ? inet_ntop($binaer) : false;
    $ip = is_string($kurz) ? $kurz : $ip;
    return strlen($ip) <= 45 ? $ip : null;
}

function nb_uhrzeit(string $zeit): string
{
    return strlen($zeit) >= 16 ? substr($zeit, 11, 5) : $zeit;
}

/** Die Uhrzeit eines Schritts am Tag $datum; war der Schritt an einem anderen Tag, mit Wochentag und Datum davor. */
function nb_schrittzeit(string $zeit, string $datum): string
{
    return substr($zeit, 0, 10) === $datum || !nb_datum_gueltig(substr($zeit, 0, 10))
        ? nb_uhrzeit($zeit)
        : Notbetreuung::tagKurz(substr($zeit, 0, 10)) . ', ' . nb_uhrzeit($zeit);
}

/** Ein Zeichen unter U+0800 als UTF-8. */
function nb_zeichen(int $code): string
{
    return chr(0xC0 | ($code >> 6)) . chr(0x80 | ($code & 0x3F));
}

/**
 * Große Buchstaben mit Akzent => kleine (ohne mbstring): Latin-1 (Ä, Ö, Ü, É ...)
 * und Latin Extended-A (Ł, Š, Ž ...).
 *
 * @return array<string,string>
 */
function nb_grossklein(): array
{
    static $karte = null;
    if ($karte !== null) {
        return $karte;
    }
    $paare = [];
    for ($c = 0xC0; $c <= 0xDE; $c++) {
        if ($c !== 0xD7) {
            $paare[$c] = $c + 0x20;
        }
    }
    foreach ([[0x100, 0x12F], [0x132, 0x137], [0x139, 0x148], [0x14A, 0x177], [0x179, 0x17E]] as [$von, $bis]) {
        for ($c = $von; $c < $bis; $c += 2) {
            $paare[$c] = $c + 1;
        }
    }
    $karte = [];
    foreach ($paare as $gross => $klein) {
        $karte[nb_zeichen($gross)] = nb_zeichen($klein);
    }
    return $karte;
}

/**
 * Ein Name, wie er verglichen wird: ohne Ränder, Leerzeichen
 * zusammengefasst, Punkte wie Leerzeichen („Emma K.“ = „emma k“),
 * ohne Rücksicht auf Groß- und Kleinschreibung.
 */
function nb_vergleichsform(string $text): string
{
    $text = nb_text($text) ?? '';
    if (class_exists('Normalizer')) {
        $nfc = Normalizer::normalize($text, Normalizer::FORM_C);
        if (is_string($nfc)) {
            $text = $nfc;
        }
    }
    $text = trim((string) preg_replace('/[\s.]+/u', ' ', $text));
    return strtr(strtolower($text), nb_grossklein());
}

/** Anzeigename eines Kindes: Vorname und, falls vorhanden, Zusatz. */
function nb_kindname(array $kind): string
{
    $zusatz = (string) ($kind['zusatz'] ?? '');
    return $zusatz === '' ? (string) $kind['vorname'] : $kind['vorname'] . ' ' . $zusatz;
}

/** "48 KB", "1,4 MB" */
function nb_groesse(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' Byte';
    }
    if ($bytes < 1024 * 1024) {
        return (string) max(1, (int) round($bytes / 1024)) . ' KB';
    }
    return str_replace('.', ',', (string) round($bytes / (1024 * 1024), 1)) . ' MB';
}

// ---------------------------------------------------------------- Fehler

/**
 * Die Datei mit den letzten Fehlern: im Daten-Ordner, also nie unter
 * public/ und damit von außen nicht abrufbar.
 */
function nb_fehler_datei(): string
{
    return rtrim(nb_daten_ordner(), '/') . '/fehler.log';
}

/**
 * Die Meldung eines Fehlers, wie sie in die Datei darf: ohne Namen von Kindern.
 *
 * Namen kämen nur über Eingaben in eine Meldung. Meldungen für Menschen
 * (Hinweis) tragen solche Eingaben oft und werden ganz weggelassen; bei allen
 * anderen wird alles in Anführungszeichen und Klammern entfernt (dort setzt
 * PHP eingegebene Werte ein, z. B. „Failed to parse time string (…)“).
 */
function nb_fehler_text(Throwable $e): string
{
    if ($e instanceof Hinweis) {
        return '(Meldung für Menschen, weggelassen)';
    }
    $text = nb_text($e->getMessage()) ?? '';
    $text = (string) preg_replace(
        ['/"[^"]*"?/u', "/'[^']*'?/u", '/„[^“]*“?/u', '/«[^»]*»?/u', '/\([^)]*\)?/u', '/\[[^\]]*\b[a-z][^\]]*\]/u'],
        ['"…"', "'…'", '„…“', '«…»', '(…)', '[…]'],
        $text
    );
    // SQLSTATE-Kürzel wie [HY000] bleiben stehen, sie tragen keine Eingaben.
    $text = (string) preg_replace('/\s+/u', ' ', $text);
    if (strlen($text) > 300) {
        $text = substr($text, 0, 300);
        while ($text !== '' && preg_match('//u', $text) !== 1) {
            $text = substr($text, 0, -1); // nicht mitten in einem Zeichen abschneiden
        }
        $text .= ' …';
    }
    return $text;
}

/** Stelle im Code: "src/Web.php:44" (ab dem Ordner der App), sonst nur der Dateiname. */
function nb_fehler_stelle(Throwable $e): string
{
    $datei = $e->getFile();
    $wurzel = nb_wurzel() . '/';
    $datei = strncmp($datei, $wurzel, strlen($wurzel)) === 0 ? substr($datei, strlen($wurzel)) : basename($datei);
    return $datei . ':' . $e->getLine();
}

/**
 * Einen Fehler zusätzlich zu error_log in die eigene Datei schreiben: eine
 * Zeile je Fehler mit Zeit, Art, Meldung und Stelle. Die Datei bleibt klein:
 * wird sie zu groß, bleiben die neuesten Zeilen. Scheitert das Schreiben,
 * läuft die App trotzdem weiter.
 */
function nb_fehler_merken(Throwable $e, ?DateTimeImmutable $jetzt = null): void
{
    try {
        $zeile = json_encode([
            'zeit' => ($jetzt ?? new DateTimeImmutable('now', nb_zeitzone()))->format('Y-m-d H:i:s'),
            'art' => get_class($e),
            'meldung' => nb_fehler_text($e),
            'stelle' => nb_fehler_stelle($e),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($zeile)) {
            return;
        }
        $datei = nb_fehler_datei();
        if (!is_dir(dirname($datei))) {
            return;
        }
        $griff = @fopen($datei, 'c+');
        if ($griff === false) {
            return;
        }
        try {
            if (!flock($griff, LOCK_EX)) {
                return;
            }
            $inhalt = (string) stream_get_contents($griff);
            if (strlen($inhalt) + strlen($zeile) + 1 > NB_FEHLER_MAX_BYTES) {
                $zeilen = array_values(array_filter(explode("\n", $inhalt), 'strlen'));
                $inhalt = implode("\n", array_slice($zeilen, -(NB_FEHLER_BEHALTEN - 1))) . "\n";
                ftruncate($griff, 0);
                rewind($griff);
                fwrite($griff, $inhalt);
            }
            fseek($griff, 0, SEEK_END);
            fwrite($griff, $zeile . "\n");
            fflush($griff);
            flock($griff, LOCK_UN);
        } finally {
            fclose($griff);
        }
    } catch (Throwable $nebenbei) {
        // Die Fehler-Datei ist ein Zusatz; error_log hat den Fehler schon.
    }
}

/**
 * Die letzten Fehler aus der Datei, neueste zuerst.
 *
 * @return array<int,array{zeit:string,art:string,meldung:string,stelle:string}>
 */
function nb_fehler_lesen(int $hoechstens = 20): array
{
    $datei = nb_fehler_datei();
    if (!is_file($datei) || !is_readable($datei)) {
        return [];
    }
    $zeilen = file($datei, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($zeilen === false) {
        return [];
    }
    $fehler = [];
    foreach (array_reverse($zeilen) as $zeile) {
        $daten = json_decode($zeile, true);
        if (!is_array($daten)) {
            continue;
        }
        $fehler[] = [
            'zeit' => (string) ($daten['zeit'] ?? ''),
            'art' => (string) ($daten['art'] ?? ''),
            'meldung' => (string) ($daten['meldung'] ?? ''),
            'stelle' => (string) ($daten['stelle'] ?? ''),
        ];
        if (count($fehler) >= $hoechstens) {
            break;
        }
    }
    return $fehler;
}
