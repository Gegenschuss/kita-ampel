<?php
// Eigener Zugang „Technik“.
//
// - Eigenes Passwort (erstes aus der Env-Datei, TECHNIK_PASSWORT), eigenes
//   Cookie, eigene Sitzung, eigene Bremse; strikt getrennt von der Leitung,
//   auch mit vertauschten Cookie-Namen.
// - Ihre Karten: Passwort der Leitung neu setzen, Adresse für die Eltern,
//   Stand der App (mit den letzten Fehlern), Datensicherung herunterladen,
//   Logo, Farben, Datenschutz (die eigenen Tests dazu: test_technik_aussehen.php).
// - Jeder Schritt braucht Sitzung und Formular-Schutz; die Datensicherung gibt
//   es nur so, und jeder Abruf steht im Verlauf, den auch die Leitung sieht.
// - Die Leitung findet keinen Link zur Technik und kein Feld für ihr Passwort.
// - Die Datenbank bekommt keinen neuen Stand, keine neue Tabelle, keine Spalte.
//
// Nur erfundene Namen (Gruppen Eulen, Füchse), jede Datenbank im Speicher oder
// in einem Wegwerf-Ordner. Die Test-Passwörter sind erkennbar erfunden.

declare(strict_types=1);

if (!class_exists('SeitenApp', false)) {
    // Nur Klasse und Hilfen, wenn test_seiten nicht mitläuft (php tests/run.php technik); seine Tests nicht.
    $technikVorher = $GLOBALS['nb_tests'];
    require_once __DIR__ . '/test_seiten.php';
    $GLOBALS['nb_tests'] = $technikVorher;
}

const TECHNIK_TEST_PASSWORT = 'erfunden-technik-0815';

/** Eine App mit Leitung und Technik; das Technik-Passwort kommt wie live aus der Env-Datei. */
function technikApp(string $cgi, bool $mitTechnik = true): SeitenApp
{
    $app = new SeitenApp($cgi);
    if ($mitTechnik) {
        file_put_contents($app->ordner . '/env', "TECHNIK_PASSWORT=" . TECHNIK_TEST_PASSWORT . "\n", FILE_APPEND);
    }
    return $app;
}

function technikAnmelden(SeitenApp $app, string $geraet, string $passwort = TECHNIK_TEST_PASSWORT): array
{
    return $app->schicken($geraet, '/technik', ['aktion' => 'login', 'passwort' => $passwort]);
}

/** Ist das der Bereich der Technik (angemeldet)? */
function technikImBereich(string $html): bool
{
    return strpos($html, '<h2>Datensicherung herunterladen</h2>') !== false;
}

/** Einen Schritt mit gültigem Formular-Schutz (aus einer Seite, die das Gerät sehen darf) schicken, ohne der Weiterleitung zu folgen. */
function technikRoh(SeitenApp $app, string $geraet, string $adresse, array $felder, string $schutzVon = '/technik'): array
{
    $felder['schutz'] = $app->schutz($geraet, $schutzVon);
    return $app->anfrage($geraet, 'POST', $adresse, $felder);
}

function technikKopf(array $antwort, string $name): string
{
    foreach ($antwort['kopf'] as $zeile) {
        if (stripos($zeile, $name . ':') === 0) {
            return trim(substr($zeile, strlen($name) + 1));
        }
    }
    return '';
}

function technikIstDatei(array $antwort): bool
{
    return strncmp($antwort['text'], "SQLite format 3\0", 16) === 0
        || stripos(technikKopf($antwort, 'Content-Disposition'), 'attachment') !== false;
}

/** @return array<int,string> Ordner der Datensicherung im Temp-Ordner des Systems (der Test-Prozess und php-cgi) */
function technikTempOrdner(): array
{
    $orte = array_unique([rtrim(sys_get_temp_dir(), '/'), '/tmp']);
    $ordner = [];
    foreach ($orte as $ort) {
        $ordner = array_merge($ordner, glob($ort . '/' . Web::SICHERUNG_ORDNER . '*') ?: []);
    }
    sort($ordner);
    return $ordner;
}

/** @return array<int,string> Ordner der Datensicherung im Daten-Ordner einer App */
function technikSicherungOrdner(SeitenApp $app): array
{
    return glob($app->ordner . '/' . Web::SICHERUNG_ORDNER . '*') ?: [];
}

$cgi = seitenCgi();

test('Technik: Passwort, Fehlversuche, Sitzung (ohne Seiten)', function (): void {
    $nb = neueApp();
    wahr(!$nb->technikPasswortGesetzt(), 'Anfangs kein Passwort');
    gleich(14, Notbetreuung::TECHNIK_PASSWORT_MIN, 'Technik: mindestens 14 Zeichen, länger als die Leitung');
    wahr(Notbetreuung::TECHNIK_PASSWORT_MIN > Notbetreuung::ADMIN_PASSWORT_MIN, 'Technik länger als die Leitung');
    wirft(static function () use ($nb): void {
        $nb->setzeTechnikPasswort(str_repeat('x', Notbetreuung::TECHNIK_PASSWORT_MIN - 1));
    }, 'zu kurz');
    wirft(static function () use ($nb): void {
        $nb->setzeTechnikPasswort(str_repeat('x', 201));
    }, 'zu lang');
    $nb->setzeAdminPasswort('erfunden-leitung-4711');
    wirft(static function () use ($nb): void {
        $nb->setzeTechnikPasswort('erfunden-leitung-4711');
    }, 'nicht dasselbe wie das der Leitung');
    $nb->setzeTechnikPasswort(TECHNIK_TEST_PASSWORT);
    wahr($nb->technikPasswortStimmt(TECHNIK_TEST_PASSWORT));
    wahr(!$nb->technikPasswortStimmt('erfunden-leitung-4711'), 'Das Passwort der Leitung öffnet die Technik nicht');
    wahr(!$nb->adminPasswortStimmt(TECHNIK_TEST_PASSWORT), 'Das Passwort der Technik öffnet die Leitung nicht');
    wahr(strpos($nb->einstellung('technik_hash'), TECHNIK_TEST_PASSWORT) === false, 'Nur ein Hash');

    // Sitzungen: kein Geheimnis passt an beiden Türen.
    $jetzt = time();
    $leitung = $nb->sitzungAnlegen($jetzt);
    $technik = $nb->technikSitzungAnlegen($jetzt);
    wahr($nb->sitzungGueltig($leitung, $jetzt) && $nb->technikSitzungGueltig($technik, $jetzt));
    wahr(!$nb->technikSitzungGueltig($leitung, $jetzt), 'Sitzung der Leitung gilt nicht für die Technik');
    wahr(!$nb->sitzungGueltig($technik, $jetzt), 'Sitzung der Technik gilt nicht für die Leitung');
    wahr(!$nb->technikSitzungGueltig($technik, $jetzt + Notbetreuung::TECHNIK_SITZUNG_STUNDEN * 3600 + 1), 'Die Sitzung der Technik endet');

    // Neues Passwort der Leitung: die Leitung ist abgemeldet, die Technik bleibt.
    $nb->leitungPasswortNeu('erfunden-leitung-neu-1', zeit('2026-12-02 10:00'));
    wahr(!$nb->sitzungGueltig($leitung, $jetzt), 'Leitung abgemeldet');
    wahr($nb->technikSitzungGueltig($technik, $jetzt), 'Technik bleibt angemeldet');
    wahr(!$nb->adminPasswortStimmt('erfunden-leitung-4711') && $nb->adminPasswortStimmt('erfunden-leitung-neu-1'));
    wirft(static function () use ($nb): void {
        $nb->leitungPasswortNeu(TECHNIK_TEST_PASSWORT, zeit('2026-12-02 10:05'));
    }, 'nicht dasselbe wie das der Technik');
    gleich([['zeit' => '2026-12-02 10:00:00', 'was' => 'leitung_passwort']], $nb->technikVerlauf(), 'Steht im Verlauf, ohne Passwort');

    // Neues Passwort der Technik: alle Sitzungen der Technik enden, die der Leitung bleiben.
    $leitung = $nb->sitzungAnlegen($jetzt);
    $nb->setzeTechnikPasswort('erfunden-technik-neu-2');
    wahr(!$nb->technikSitzungGueltig($technik, $jetzt), 'Technik abgemeldet');
    wahr($nb->sitzungGueltig($leitung, $jetzt), 'Leitung bleibt angemeldet');

    // Die Leitung ändert ihr eigenes Passwort: die Technik bleibt angemeldet.
    $technik = $nb->technikSitzungAnlegen($jetzt);
    $nb->setzeAdminPasswort('erfunden-leitung-neu-3');
    wahr($nb->technikSitzungGueltig($technik, $jetzt), 'Technik bleibt angemeldet, wenn die Leitung ihr Passwort ändert');
});

test('Technik: die Bremse zählt für sich (dieselben Zahlen wie bei der Leitung)', function (): void {
    $nb = neueApp();
    $t = 1_800_000_000;
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        $nb->fehlversuch('technik', '203.0.113.7', $t);
    }
    wahr($nb->gebremst('technik', '203.0.113.7', $t + 1), 'Technik gebremst');
    wahr(!$nb->gebremst('admin', '203.0.113.7', $t + 1), 'Leitung nicht gebremst');
    wahr(!$nb->gebremst('technik', '203.0.113.7', $t + Notbetreuung::BREMSE_MINUTEN * 60 + 1), 'Nach einer Viertelstunde wieder frei');
    gleich(15, Notbetreuung::BREMSE_MINUTEN, 'Eine Viertelstunde Pause');
});

test('Fehler-Datei: ohne Eingaben (also ohne Namen), begrenzt, neueste zuerst', function (): void {
    $alt = getenv('APP_DATA_DIR');
    $ordner = sys_get_temp_dir() . '/nb-fehler-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    putenv('APP_DATA_DIR=' . $ordner);
    try {
        gleich([], nb_fehler_lesen(), 'Ohne Datei keine Fehler');
        nb_fehler_merken(new RuntimeException('Failed to parse time string (Erfundenname) at position 0 (E)'));
        nb_fehler_merken(new Hinweis('Mohnblume (Eulen) gibt es schon.'));
        nb_fehler_merken(new RuntimeException('Kind "Erfundenname" und \'Zweitname\' und „Drittname“ nicht gefunden'));
        nb_fehler_merken(new PDOException('SQLSTATE[HY000]: General error: 5 database is locked'));
        $inhalt = (string) file_get_contents($ordner . '/fehler.log');
        foreach (['Erfundenname', 'Zweitname', 'Drittname', 'Mohnblume'] as $name) {
            wahr(strpos($inhalt, $name) === false, $name . ' steht nicht in der Datei');
        }
        $fehler = nb_fehler_lesen();
        gleich(4, count($fehler));
        gleich('PDOException', $fehler[0]['art'], 'Neueste zuerst');
        gleich('SQLSTATE[HY000]: General error: 5 database is locked', $fehler[0]['meldung'], 'Meldungen ohne Eingaben bleiben');
        gleich('(Meldung für Menschen, weggelassen)', $fehler[2]['meldung']);
        wahr(preg_match('~^tests/test_technik\.php:\d+$~', $fehler[0]['stelle']) === 1, 'Stelle im Code: ' . $fehler[0]['stelle']);
        wahr(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $fehler[0]['zeit']) === 1, 'Zeit');
        gleich(['art', 'meldung', 'stelle', 'zeit'], (static function (array $z): array {
            $k = array_keys($z);
            sort($k);
            return $k;
        })(json_decode((string) strtok($inhalt, "\n"), true)), 'Nur Zeit, Art, Meldung, Stelle');

        // Begrenzte Größe: die Datei wächst nicht über NB_FEHLER_MAX_BYTES.
        for ($i = 0; $i < 700; $i++) {
            nb_fehler_merken(new RuntimeException('Fehler Nummer ' . $i . ' ' . str_repeat('x', 100)));
        }
        clearstatcache();
        wahr(filesize($ordner . '/fehler.log') <= NB_FEHLER_MAX_BYTES, 'Höchstens ' . NB_FEHLER_MAX_BYTES . ' Bytes, ist ' . filesize($ordner . '/fehler.log'));
        wahr(strpos(nb_fehler_lesen(1)[0]['meldung'], 'Fehler Nummer 699') === 0, 'Der neueste bleibt');
        gleich(20, count(nb_fehler_lesen(20)));
    } finally {
        putenv($alt === false ? 'APP_DATA_DIR' : 'APP_DATA_DIR=' . $alt);
    }
});

test('Technik-Seite (ohne Server): ihre Karten, keine Tages-Seiten, alles maskiert, duzt', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 2);
    $nb->setzeAdminPasswort('erfunden-leitung-4711');
    $nb->setzeTechnikPasswort(TECHNIK_TEST_PASSWORT);
    $datum = '2026-12-01';
    $tag = $nb->ausloesen($datum, 'U3', 2, zeit('2026-12-01 07:00'));
    $nb->sperren($tag, zeit('2026-12-01 17:30'));
    $stand = [
        'version' => NB_VERSION, 'eingespielt' => 'abc1234', 'datenbank_stand' => $nb->datenbankStand(), 'php' => PHP_VERSION,
        'groesse' => 50_000, 'geschlossen' => $nb->zuletztGeschlossen(),
        'fehler' => [['zeit' => '2026-12-02 09:00:00', 'art' => 'RuntimeException', 'meldung' => '<script>x</script> & "…"', 'stelle' => 'src/Web.php:1']],
    ];
    $html = (new Ansicht($nb, zeit('2026-12-02 10:00'), str_repeat('a', 64)))->technik($stand, 'http://notbetreuung.test/', null);
    foreach (['Passwort der Leitung neu setzen', 'Adresse für die Eltern', 'Stand der App', 'Datensicherung herunterladen', 'Logo', 'Farben', 'Datenschutz', 'Ntfy', 'Mail (SMTP)', 'Passwort der Technik ändern', 'Abmelden'] as $karte) {
        enthaelt('<h2>' . $karte . '</h2>', $html);
    }
    enthaelt('value="http://notbetreuung.test/"', $html, 'Die Adresse für die Eltern');
    enthaelt('Version:</span> <span class="umbruch">' . NB_VERSION . ', eingespielt als Stand abc1234', $html);
    enthaelt('Stand der Datenbank:</span> <span class="umbruch">7<', $html);
    enthaelt('49 KB', $html, 'Größe in verständlicher Form');
    enthaelt('01.12.2026 (U3), gesperrt am 01.12.2026 um 17:30 Uhr', $html, 'Zuletzt geschlossen');
    enthaelt('&lt;script&gt;x&lt;/script&gt; &amp; &quot;…&quot;', $html, 'Fehler maskiert');
    enthaeltNicht('<script>x', $html);
    enthaelt('Die Datei enthält die Namen der Kinder.', $html, 'Warnung bei der Datensicherung');
    enthaelt('<body class="leitung seite-technik">', $html, 'Aufbau für breite Bildschirme wie bei den Einstellungen');
    gleich(substr_count($html, '<div'), substr_count($html, '</div>'), 'Jedes div ist geschlossen');
    foreach (['class="reiter"', '/admin', 'E01', 'Eulen', 'Platz', 'ausloesen', 'hilfe-knopf'] as $nicht) {
        enthaeltNicht($nicht, $html, 'Keine Tages-Seiten, keine Kinder, keine Plätze');
    }
    // Jede Karte erklärt in ein, zwei Sätzen, was sie tut.
    $doc = new DOMDocument();
    $alt = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($alt);
    $x = new DOMXPath($doc);
    $karten = $x->query('//section[contains(concat(" ", normalize-space(@class), " "), " karte ")]');
    gleich(11, $karten->length, 'Elf Karten');
    foreach ($karten as $karte) {
        $titel = trim((string) $x->query('./h2', $karte)->item(0)?->textContent);
        wahr($x->query('./p[not(@class)]', $karte)->length >= 1, 'Karte „' . $titel . '“ hat einen erklärenden Satz');
    }
    foreach ([
        $html,
        (new Ansicht($nb, zeit('2026-12-02 10:00'), str_repeat('a', 64)))->technikAnmeldung(['art' => 'fehler', 'text' => 'Das Passwort stimmt nicht.']),
        (new Ansicht($nb, zeit('2026-12-02 10:00'), str_repeat('a', 64)))->technikErsterStart(true, null),
        (new Ansicht($nb, zeit('2026-12-02 10:00'), str_repeat('a', 64)))->technikErsterStart(false, null),
    ] as $seite) {
        $text = html_entity_decode(strip_tags($seite), ENT_QUOTES, 'UTF-8');
        wahr(preg_match('/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u', $text, $m) !== 1, 'Duzt (' . ($m[0] ?? '') . ')');
    }
    // Erster Start lokal: ein Formular; nicht lokal: nur der freundliche Satz.
    $lokal = (new Ansicht($nb, zeit('2026-12-02 10:00'), str_repeat('a', 64)))->technikErsterStart(true, null);
    enthaelt('name="aktion" value="erstpasswort"', $lokal);
    $fern = (new Ansicht($nb, zeit('2026-12-02 10:00'), str_repeat('a', 64)))->technikErsterStart(false, null);
    enthaelt('Dieser Zugang wird am Server eingerichtet.', $fern);
    enthaeltNicht('<form', $fern);
    enthaeltNicht('TECHNIK_PASSWORT', $fern);
});

test('Leitung: kein Link zur Technik, kein Feld für ihr Passwort, ein Link zur Eltern-Seite; der Verlauf der Technik steht da', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 1, 2);
    $nb->setzeTechnikPasswort(TECHNIK_TEST_PASSWORT);
    $jetzt = zeit('2026-12-02 10:00');
    $heute = $jetzt->format('Y-m-d');
    $seiten = [
        'tag' => (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag($heute, $heute, null),
        'kinder' => (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminKinder(null),
        'kalender' => (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminKalender($heute, null),
        'einstellungen' => (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminEinstellungen('http://notbetreuung.test/', null),
        'anmeldung' => (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminAnmeldung(null),
    ];
    foreach ($seiten as $name => $html) {
        wahr(preg_match('~<a\b[^>]*>[^<]*Technik[^<]*</a>~iu', $html) !== 1, $name . ': kein Link mit dem Wort Technik');
        wahr(preg_match('~(href|action)="[^"]*technik~i', $html) !== 1, $name . ': kein Link und kein Formular zur Technik');
        wahr(preg_match('~name="[^"]*technik[^"]*"|value="technik_passwort"~i', $html) !== 1, $name . ': kein Feld für das Technik-Passwort');
    }
    $einst = $seiten['einstellungen'];
    enthaelt('<a href="http://notbetreuung.test/">Eltern-Seite öffnen</a>', $einst);
    enthaeltNicht('class="link" readonly', $einst, 'Die Karte mit der Adresse ist umgezogen');
    enthaelt('<h2>Schritte der Technik</h2>', $einst);
    enthaelt('Bisher nichts.', $einst);
    $nb->technikVermerken('sicherung', zeit('2026-12-02 09:15'));
    $einst = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminEinstellungen('http://notbetreuung.test/', null);
    enthaelt('02.12.2026, 09:15 Uhr</span> <span class="was">Datensicherung durch die Technik</span>', $einst, 'Die Leitung sieht den Abruf');
});

test('Die Datenbank bekommt keinen neuen Stand, keine Tabelle, keine Spalte', function (): void {
    $nb = neueApp();
    $schema = static function (Notbetreuung $nb): array {
        $r = new ReflectionProperty(Notbetreuung::class, 'db');
        $db = $r->getValue($nb);
        return $db->query("SELECT type, name, sql FROM sqlite_master ORDER BY type, name")->fetchAll(PDO::FETCH_ASSOC);
    };
    $vorher = $schema($nb);
    $nb->setzeAdminPasswort('erfunden-leitung-4711');
    $nb->setzeTechnikPasswort(TECHNIK_TEST_PASSWORT);
    $nb->technikSitzungAnlegen(time());
    $nb->leitungPasswortNeu('erfunden-leitung-neu-1', zeit('2026-12-02 10:00'));
    $nb->technikVermerken('sicherung', zeit('2026-12-02 10:01'));
    gleich($vorher, $schema($nb), 'Aufbau unverändert');
    gleich(7, $nb->datenbankStand(), 'Stand der Datenbank wie bisher (7)');
});

if ($cgi === null) {
    test('Die Seitentests der Technik', static function (): void {
        uebersprungen('php-cgi fehlt');
    });
    return;
}

test('Technik: erstes Passwort aus der Env-Datei; ohne Passwort nur ein Satz; Kopfzeilen wie bei der Leitung', function () use ($cgi) {
    $app = technikApp($cgi, false);
    $seite = $app->anfrage('t', 'GET', '/technik');
    gleich(200, $seite['status']);
    enthaelt('Dieser Zugang wird am Server eingerichtet.', $seite['text']);
    enthaeltNicht('name="passwort"', $seite['text']);
    // Nicht lokal setzt auch ein abgeschicktes Formular kein Passwort.
    $antwort = technikRoh($app, 't', '/technik', ['aktion' => 'erstpasswort', 'passwort' => TECHNIK_TEST_PASSWORT, 'passwort2' => TECHNIK_TEST_PASSWORT], '/admin');
    gleich(303, $antwort['status']);
    wahr(!$app->nb()->technikPasswortGesetzt(), 'Nicht lokal: kein Passwort gesetzt');

    // Dasselbe Passwort wie die Leitung wird nicht übernommen.
    file_put_contents($app->ordner . '/env', 'TECHNIK_PASSWORT=' . $app->passwort . "\n", FILE_APPEND);
    try {
        $app->anfrage('t', 'GET', '/technik');
        throw new Fehlschlag('Erwartet: ein Eintrag in error_log');
    } catch (Fehlschlag $e) {
        // php-cgi gibt error_log auf der Fehlerausgabe aus: ein Hinweis für die Technik, ohne das Passwort.
        enthaelt('TECHNIK_PASSWORT nicht übernommen: Nimm bitte ein anderes Passwort als das der Leitung.', $e->getMessage());
        enthaeltNicht($app->passwort, $e->getMessage(), 'Kein Passwort im Protokoll');
    }
    wahr(!$app->nb()->technikPasswortGesetzt(), 'Gleiches Passwort wie die Leitung nicht übernommen');

    $app = technikApp($cgi);
    $seite = $app->anfrage('t', 'GET', '/technik');
    enthaelt('<h2>Anmelden</h2>', $seite['text']);
    enthaelt('name="passwort"', $seite['text']);
    $kopf = implode("\n", $seite['kopf']);
    foreach (['X-Robots-Tag: noindex, nofollow, noarchive', "Content-Security-Policy: default-src 'none'", 'Cache-Control: no-store', 'X-Frame-Options: DENY', 'Referrer-Policy: no-referrer'] as $zeile) {
        enthaelt($zeile, $kopf, 'Kopfzeile');
    }
    enthaelt('<meta name="robots" content="noindex', $seite['text']);
    gleich(200, $app->anfrage('t', 'GET', '/technik/')['status']);
    wahr(strpos((string) file_get_contents($app->ordner . '/app.sqlite'), TECHNIK_TEST_PASSWORT) === false, 'Passwort nicht im Klartext in der Datenbank');
});

test('Technik: anmelden, eigenes Cookie nur unter /technik, abmelden', function () use ($cgi) {
    $app = technikApp($cgi);
    $seite = technikAnmelden($app, 't', 'falsch-falsch-falsch');
    enthaelt('Das Passwort stimmt nicht', $seite['text']);
    wahr(!technikImBereich($seite['text']));

    $felder = ['aktion' => 'login', 'passwort' => TECHNIK_TEST_PASSWORT, 'schutz' => $app->schutz('t', '/technik')];
    $antwort = $app->anfrage('t', 'POST', '/technik', $felder);
    $keks = '';
    foreach ($antwort['kopf'] as $zeile) {
        if (stripos($zeile, 'Set-Cookie: nb_t=') === 0) {
            $keks = $zeile;
        }
    }
    wahr($keks !== '', 'Cookie nb_t gesetzt');
    wahr(stripos($keks, 'path=/technik') !== false && stripos($keks, 'HttpOnly') !== false && stripos($keks, 'SameSite=Lax') !== false, 'Pfad /technik, HttpOnly, SameSite: ' . $keks);
    wahr(stripos($keks, 'expires') === false, 'Endet mit dem Browser');
    gleich('', $app->keks('t', 'nb_a'), 'Kein Cookie der Leitung');

    $seite = $app->anfrage('t', 'GET', '/technik');
    wahr(technikImBereich($seite['text']), 'Angemeldet: der Bereich');
    enthaelt('value="http://notbetreuung.test/"', $seite['text'], 'Adresse für die Eltern');

    $seite = $app->schicken('t', '/technik', ['aktion' => 'logout']);
    wahr(!technikImBereich($seite['text']), 'Nach dem Abmelden wieder die Anmeldung');
    enthaelt('<h2>Anmelden</h2>', $seite['text']);
});

test('Getrennt: Sitzung der Leitung öffnet die Technik nicht, die der Technik nicht die Leitung, auch mit vertauschtem Cookie', function () use ($cgi) {
    $app = technikApp($cgi);
    $kinder = static function () use ($app): int {
        return count($app->nb()->kinder(null, false));
    };

    // Leitung angemeldet: /technik zeigt nur die Anmeldung, das Passwort der Leitung gilt dort nicht.
    $app->anmelden('l');
    $seite = $app->anfrage('l', 'GET', '/technik');
    wahr(!technikImBereich($seite['text']), 'Leitung sieht den Bereich nicht');
    enthaelt('<h2>Anmelden</h2>', $seite['text']);
    $seite = technikAnmelden($app, 'l', $app->passwort);
    enthaelt('Das Passwort stimmt nicht', $seite['text'], 'Passwort der Leitung an der Technik');
    wahr(!technikImBereich($seite['text']));
    // Schritte der Technik mit einer Sitzung der Leitung tun nichts.
    $hashLeitung = $app->nb()->einstellung('admin_hash');
    $antwort = technikRoh($app, 'l', '/technik', ['aktion' => 'leitung_passwort', 'neu' => 'erfunden-leitung-neu-1', 'neu2' => 'erfunden-leitung-neu-1']);
    gleich(303, $antwort['status']);
    gleich($hashLeitung, $app->nb()->einstellung('admin_hash'), 'Passwort der Leitung unverändert');
    $antwort = technikRoh($app, 'l', '/technik', ['aktion' => 'sicherung']);
    wahr(!technikIstDatei($antwort), 'Keine Datensicherung mit der Sitzung der Leitung');
    // Cookie der Leitung unter dem Namen der Technik
    $app->keksSetzen('l', 'nb_t', $app->keks('l', 'nb_a'));
    wahr(!technikImBereich($app->anfrage('l', 'GET', '/technik')['text']), 'Vertauschtes Cookie: kein Bereich');
    $antwort = technikRoh($app, 'l', '/technik', ['aktion' => 'sicherung']);
    wahr(!technikIstDatei($antwort), 'Vertauschtes Cookie: keine Datensicherung');

    // Technik angemeldet: /admin zeigt nur die Anmeldung, das Passwort der Technik gilt dort nicht.
    technikAnmelden($app, 't');
    $seite = $app->anfrage('t', 'GET', '/admin');
    enthaeltNicht('class="reiter"', $seite['text'], 'Technik sieht die Leitung nicht');
    enthaelt('name="passwort"', $seite['text']);
    $seite = $app->schicken('t', '/admin', ['aktion' => 'login', 'passwort' => TECHNIK_TEST_PASSWORT]);
    enthaelt('Das Passwort stimmt nicht', $seite['text'], 'Passwort der Technik an der Leitung');
    // Schritte der Leitung mit einer Sitzung der Technik tun nichts (Formular und JSON).
    $seite = $app->schicken('t', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    enthaelt('Melde dich bitte neu an', $seite['text']);
    gleich(0, $kinder(), 'Nichts importiert');
    $antwort = $app->anfrage('t', 'POST', '/admin', ['antwort' => 'json', 'aktion' => 'abwesend_setzen', 'schutz' => $app->schutz('t', '/admin'), 'kind_id' => '1', 'von' => '2026-12-03', 'bis' => '2026-12-03', 'art' => 'setzen']);
    gleich(403, $antwort['status'], 'JSON-Weg der Leitung');
    // Cookie der Technik unter dem Namen der Leitung
    $app->keksSetzen('t', 'nb_a', $app->keks('t', 'nb_t'));
    enthaeltNicht('class="reiter"', $app->anfrage('t', 'GET', '/admin')['text'], 'Vertauschtes Cookie: keine Seiten der Leitung');
    $seite = $app->schicken('t', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    enthaelt('Melde dich bitte neu an', $seite['text']);
    $antwort = $app->anfrage('t', 'POST', '/admin', ['antwort' => 'json', 'aktion' => 'abwesend_setzen', 'schutz' => $app->schutz('t', '/admin'), 'kind_id' => '1', 'von' => '2026-12-03', 'bis' => '2026-12-03', 'art' => 'setzen']);
    gleich(403, $antwort['status'], 'Vertauschtes Cookie: JSON-Weg der Leitung');
    gleich(0, $kinder(), 'Nichts importiert');

    // Die Technik hat keine Schritte der Leitung: an /technik geschickt, tun sie nichts.
    $app->keksSetzen('t', 'nb_a', '');
    $seite = $app->schicken('t', '/technik', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    enthaelt('Unbekannter Schritt', $seite['text']);
    $seite = $app->schicken('t', '/technik', ['aktion' => 'admin_passwort', 'alt' => $app->passwort, 'neu' => 'erfunden-leitung-neu-2', 'neu2' => 'erfunden-leitung-neu-2']);
    enthaelt('Unbekannter Schritt', $seite['text']);
    gleich(0, $kinder(), 'Nichts importiert');
    // Die Leitung kann das Passwort der Technik nicht ändern.
    $hashTechnik = $app->nb()->einstellung('technik_hash');
    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'technik_passwort', 'seite' => 'einstellungen', 'alt' => TECHNIK_TEST_PASSWORT, 'neu' => 'erfunden-technik-neu-3', 'neu2' => 'erfunden-technik-neu-3']);
    enthaelt('Unbekannter Schritt', $seite['text']);
    gleich($hashTechnik, $app->nb()->einstellung('technik_hash'), 'Passwort der Technik unverändert');
});

test('Technik: jeder Schritt ohne Sitzung oder ohne Formular-Schutz tut nichts', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->anfrage('fremd', 'GET', '/technik'); // erster Aufruf: die Passwörter kommen aus der Env-Datei
    $nb = $app->nb();
    $vorher = [$nb->einstellung('admin_hash'), $nb->einstellung('technik_hash'), $nb->einstellung('technik_verlauf')];
    $schritte = [
        ['aktion' => 'leitung_passwort', 'neu' => 'erfunden-leitung-neu-1', 'neu2' => 'erfunden-leitung-neu-1'],
        ['aktion' => 'technik_passwort', 'alt' => TECHNIK_TEST_PASSWORT, 'neu' => 'erfunden-technik-neu-1', 'neu2' => 'erfunden-technik-neu-1'],
        ['aktion' => 'sicherung'],
    ];
    // Ohne Sitzung, mit gültigem Schutz
    foreach ($schritte as $felder) {
        $antwort = technikRoh($app, 'fremd', '/technik', $felder);
        gleich(303, $antwort['status'], $felder['aktion'] . ' ohne Sitzung');
        wahr(!technikIstDatei($antwort), $felder['aktion'] . ' ohne Sitzung: keine Datei');
        enthaelt('Melde dich bitte neu an', $app->anfrage('fremd', 'GET', $antwort['ziel'])['text']);
    }
    // Mit Sitzung, ohne Schutz (fremd ausgelöstes Formular)
    technikAnmelden($app, 't');
    foreach (array_merge($schritte, [['aktion' => 'logout']]) as $felder) {
        $antwort = $app->anfrage('t', 'POST', '/technik', $felder + ['schutz' => str_repeat('a', 64)]);
        gleich(303, $antwort['status'], $felder['aktion'] . ' ohne Schutz');
        wahr(!technikIstDatei($antwort), $felder['aktion'] . ' ohne Schutz: keine Datei');
        enthaelt('Das Formular war abgelaufen', $app->anfrage('t', 'GET', $antwort['ziel'])['text']);
        $antwort = $app->anfrage('t', 'POST', '/technik', $felder);
        wahr(!technikIstDatei($antwort), $felder['aktion'] . ' ganz ohne Schutz: keine Datei');
    }
    wahr(technikImBereich($app->anfrage('t', 'GET', '/technik')['text']), 'Abmelden ohne Schutz hat nicht abgemeldet');
    $nb = $app->nb();
    gleich($vorher, [$nb->einstellung('admin_hash'), $nb->einstellung('technik_hash'), $nb->einstellung('technik_verlauf')], 'Nichts geändert, nichts im Verlauf');
});

test('Datensicherung: nur mit Technik-Sitzung und Schutz; eine gültige Datei ohne Anmeldungen und Passwörter; steht im Verlauf', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'eltern_passwort', 'seite' => 'einstellungen', 'an' => '1', 'passwort' => 'erfunden-eltern']);
    $nb = $app->nb();
    $nb->fehlversuch('admin', '198.51.100.1', time());
    gleich(14, count($nb->kinder(null, false)));
    $tempVorher = technikTempOrdner();

    // Ohne Anmeldung, mit Sitzung der Leitung, per bloßem Aufruf der Adresse: keine Datei.
    wahr(!technikIstDatei(technikRoh($app, 'fremd', '/technik', ['aktion' => 'sicherung'])), 'Ohne Anmeldung');
    wahr(!technikIstDatei(technikRoh($app, 'l', '/technik', ['aktion' => 'sicherung'])), 'Mit Sitzung der Leitung');
    wahr(!technikIstDatei(technikRoh($app, 'l', '/admin', ['aktion' => 'sicherung', 'seite' => 'einstellungen'], '/admin')), 'Bei der Leitung gibt es den Schritt nicht');
    technikAnmelden($app, 't');
    foreach (['/technik?aktion=sicherung', '/technik?aktion=sicherung&schutz=' . $app->schutz('t', '/technik')] as $adresse) {
        $antwort = $app->anfrage('t', 'GET', $adresse);
        wahr(!technikIstDatei($antwort), 'Bloßer Aufruf ' . $adresse);
        wahr(technikImBereich($antwort['text']), 'Bloßer Aufruf zeigt nur die Seite');
    }
    gleich([], $nb->technikVerlauf(), 'Bisher kein Abruf im Verlauf');

    // Mit Technik-Sitzung und Schutz: die Datei
    $antwort = technikRoh($app, 't', '/technik', ['aktion' => 'sicherung']);
    gleich(200, $antwort['status']);
    gleich('application/vnd.sqlite3', technikKopf($antwort, 'Content-Type'));
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    wahr(preg_match('~^attachment; filename="notbetreuung-sicherung-' . $heute . '-\d{4}\.sqlite"$~', technikKopf($antwort, 'Content-Disposition')) === 1, 'Download mit Datum: ' . technikKopf($antwort, 'Content-Disposition'));
    enthaelt('no-store', technikKopf($antwort, 'Cache-Control'), 'Nicht zwischenspeicherbar');
    gleich((string) strlen($antwort['text']), technikKopf($antwort, 'Content-Length'), 'Ganze Datei');
    wahr(strncmp($antwort['text'], "SQLite format 3\0", 16) === 0, 'Eine SQLite-Datei');

    $datei = $app->ordner . '/heruntergeladen.sqlite'; // nur im Wegwerf-Ordner dieses Tests
    file_put_contents($datei, $antwort['text']);
    $kopie = new PDO('sqlite:' . $datei);
    $kopie->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    gleich('ok', $kopie->query('PRAGMA integrity_check')->fetchColumn(), 'Datei in Ordnung');
    gleich(7, (int) $kopie->query('PRAGMA user_version')->fetchColumn(), 'Stand der Datenbank (7)');
    gleich(14, (int) $kopie->query('SELECT COUNT(*) FROM kinder')->fetchColumn(), 'Alle Kinder darin');
    gleich(0, (int) $kopie->query('SELECT COUNT(*) FROM sitzungen')->fetchColumn(), 'Keine Sitzungen');
    gleich(0, (int) $kopie->query('SELECT COUNT(*) FROM versuche')->fetchColumn(), 'Keine Fehlversuche');
    $einst = $kopie->query('SELECT name, wert FROM einstellungen')->fetchAll(PDO::FETCH_KEY_PAIR);
    gleich('', $einst['admin_hash'], 'Kein Passwort der Leitung');
    wahr(!isset($einst['technik_hash']), 'Kein Passwort der Technik');
    wahr(strlen($einst['geheim']) === 64 && $einst['geheim'] !== $nb->einstellung('geheim'), 'Ein neues Geheimnis');
    gleich($nb->einstellung('eltern_passwort_hash'), $einst['eltern_passwort_hash'], 'Das Eltern-Passwort bleibt (sonst stünde die Eltern-Seite offen)');
    foreach ([$nb->einstellung('admin_hash'), $nb->einstellung('technik_hash')] as $hash) {
        wahr(strpos($antwort['text'], $hash) === false, 'Kein Passwort-Hash irgendwo in der Datei');
    }
    $kopie = null;
    // Mit der Datei läuft die App: Leitung und Technik richten sich neu ein wie beim ersten Start.
    $zurueck = new Notbetreuung(nb_db_oeffnen($datei));
    gleich(14, count($zurueck->kinder(null, false)));
    wahr(!$zurueck->adminPasswortGesetzt() && !$zurueck->technikPasswortGesetzt() && $zurueck->elternPasswortAn());

    // Verlauf: ein Eintrag, die Leitung sieht ihn; die Kopie liegt nicht mehr im Temp-Ordner.
    $verlauf = $app->nb()->technikVerlauf();
    gleich(1, count($verlauf));
    gleich('sicherung', $verlauf[0]['was']);
    enthaelt('Datensicherung durch die Technik', $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'], 'Die Leitung sieht den Abruf');
    enthaelt('Datensicherung durch die Technik', $app->anfrage('t', 'GET', '/technik')['text']);
    gleich($tempVorher, technikTempOrdner(), 'Nichts im Temp-Ordner des Systems');
    gleich([], technikSicherungOrdner($app), 'Die Kopie im Daten-Ordner ist wieder weg');
    // Ein Rest eines hart abgebrochenen Abrufs (älter als eine Stunde) und ein frischer (ein laufender Abruf):
    // der nächste Abruf räumt nur den alten weg.
    $alt = $app->ordner . '/' . Web::SICHERUNG_ORDNER . 'alt0000000000000';
    $frisch = $app->ordner . '/' . Web::SICHERUNG_ORDNER . 'frisch0000000000';
    foreach ([$alt, $frisch] as $rest) {
        mkdir($rest, 0700);
        file_put_contents($rest . '/sicherung.sqlite', 'Rest');
    }
    touch($alt, time() - Web::SICHERUNG_REST_SEKUNDEN - 60);
    // Zweiter Abruf: zweiter Eintrag
    wahr(technikIstDatei(technikRoh($app, 't', '/technik', ['aktion' => 'sicherung'])));
    gleich(2, count($app->nb()->technikVerlauf()), 'Jeder Abruf steht im Verlauf');
    gleich([$frisch], technikSicherungOrdner($app), 'Der alte Rest ist weg, der frische bleibt');
    unlink($frisch . '/sicherung.sqlite');
    rmdir($frisch);
});

test('Passwort der Leitung neu setzen: altes gilt nicht mehr, neues gilt, die Leitung ist abgemeldet, die Technik nicht', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->anmelden('l');
    $app->anmelden('l2');
    technikAnmelden($app, 't');

    $seite = $app->schicken('t', '/technik', ['aktion' => 'leitung_passwort', 'neu' => 'erfunden-leitung-neu-1', 'neu2' => 'erfunden-leitung-anders']);
    enthaelt('nicht gleich', $seite['text']);
    $seite = $app->schicken('t', '/technik', ['aktion' => 'leitung_passwort', 'neu' => 'kurz', 'neu2' => 'kurz']);
    enthaelt('mindestens ' . Notbetreuung::ADMIN_PASSWORT_MIN . ' Zeichen', $seite['text']);
    $seite = $app->schicken('t', '/technik', ['aktion' => 'leitung_passwort', 'neu' => TECHNIK_TEST_PASSWORT, 'neu2' => TECHNIK_TEST_PASSWORT]);
    enthaelt('anderes Passwort als das der Technik', $seite['text']);
    enthaelt('class="reiter"', $app->anfrage('l', 'GET', '/admin')['text'], 'Bis hier ist die Leitung noch angemeldet');

    $seite = $app->schicken('t', '/technik', ['aktion' => 'leitung_passwort', 'neu' => 'erfunden-leitung-neu-1', 'neu2' => 'erfunden-leitung-neu-1']);
    enthaelt('Das Passwort der Leitung ist neu gesetzt', $seite['text']);
    wahr(technikImBereich($seite['text']), 'Die Technik bleibt angemeldet');
    foreach (['l', 'l2'] as $geraet) {
        enthaeltNicht('class="reiter"', $app->anfrage($geraet, 'GET', '/admin')['text'], 'Gerät ' . $geraet . ' der Leitung ist abgemeldet');
    }
    $seite = $app->schicken('l', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort]);
    enthaelt('Das Passwort stimmt nicht', $seite['text'], 'Das alte gilt nicht mehr');
    $seite = $app->schicken('l', '/admin', ['aktion' => 'login', 'passwort' => 'erfunden-leitung-neu-1']);
    enthaelt('class="reiter"', $seite['text'], 'Das neue gilt');
    $einst = $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'];
    enthaelt('Passwort der Leitung neu gesetzt durch die Technik', $einst, 'Steht im Verlauf, die Leitung sieht es');
    enthaeltNicht('erfunden-leitung-neu-1', $einst, 'Ohne Passwort');
    wahr(strpos((string) $app->nb()->einstellung('technik_verlauf'), 'erfunden') === false, 'Kein Passwort im Verlauf');
});

test('Passwort der Technik ändern: nur mit dem bisherigen, andere Geräte der Technik sind abgemeldet', function () use ($cgi) {
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    technikAnmelden($app, 't2');
    $seite = $app->schicken('t', '/technik', ['aktion' => 'technik_passwort', 'alt' => 'falsch-falsch-falsch', 'neu' => 'erfunden-technik-neu-1', 'neu2' => 'erfunden-technik-neu-1']);
    enthaelt('Das bisherige Passwort stimmt nicht', $seite['text']);
    $seite = $app->schicken('t', '/technik', ['aktion' => 'technik_passwort', 'alt' => TECHNIK_TEST_PASSWORT, 'neu' => $app->passwort, 'neu2' => $app->passwort]);
    enthaelt('anderes Passwort als das der Leitung', $seite['text']);
    $seite = $app->schicken('t', '/technik', ['aktion' => 'technik_passwort', 'alt' => TECHNIK_TEST_PASSWORT, 'neu' => 'erfunden-technik-neu-1', 'neu2' => 'erfunden-technik-neu-1']);
    enthaelt('Das Passwort der Technik ist geändert', $seite['text']);
    wahr(technikImBereich($seite['text']), 'Dieses Gerät bleibt angemeldet');
    wahr(!technikImBereich($app->anfrage('t2', 'GET', '/technik')['text']), 'Das andere Gerät ist abgemeldet');
    enthaelt('Das Passwort stimmt nicht', technikAnmelden($app, 't3')['text'], 'Das alte gilt nicht mehr');
    wahr(technikImBereich(technikAnmelden($app, 't3', 'erfunden-technik-neu-1')['text']), 'Das neue gilt');
    gleich([], $app->nb()->technikVerlauf(), 'Das eigene Passwort steht nicht im Verlauf der Leitung');
});

test('Bremse: nach 5 Fehlversuchen eine Viertelstunde Pause für die Technik; die Leitung bleibt unberührt und umgekehrt', function () use ($cgi) {
    $app = technikApp($cgi);
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        enthaelt('Das Passwort stimmt nicht', technikAnmelden($app, 't', 'falsch-falsch-' . $i)['text']);
    }
    $seite = technikAnmelden($app, 't');
    enthaelt(e(Ansicht::ANMELDUNG_GEBREMST_SATZ), $seite['text']);
    wahr(!technikImBereich($seite['text']), 'Auch das richtige Passwort hilft in der Pause nicht');
    $app->anmelden('l'); // dieselbe Adresse, die Leitung kommt herein

    $app = technikApp($cgi);
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        $app->schicken('l', '/admin', ['aktion' => 'login', 'passwort' => 'falsch-falsch-' . $i]);
    }
    enthaelt('Zu viele Versuche', $app->schicken('l', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort])['text'], 'Leitung gebremst');
    wahr(technikImBereich(technikAnmelden($app, 't')['text']), 'Die Technik kommt herein');
});

test('Stand der App über die Seite; die Fehler-Datei liegt im Daten-Ordner und ist von außen nicht abrufbar', function () use ($cgi) {
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    $seite = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('Version:</span> <span class="umbruch">' . NB_VERSION . '<', $seite);
    enthaelt('Stand der Datenbank:</span> <span class="umbruch">7<', $seite);
    enthaelt('Zuletzt ein Tag geschlossen:</span> <span class="umbruch">noch nie', $seite);
    enthaelt('Keine Fehler gemerkt.', $seite);
    wahr(preg_match('~Größe der Datenbank:</span> <span class="umbruch">\d+ KB~', $seite) === 1, 'Größe in KB');

    // Ein Fehler: die Datenbank-Datei ist kaputt. Die Seite sagt nur „hat nicht geklappt“, die Datei merkt ihn.
    $kaputt = technikApp($cgi);
    file_put_contents($kaputt->ordner . '/app.sqlite', str_repeat('kein sqlite ', 200));
    $kaputt->mitZugang = false; // den Link holen ginge mit der kaputten Datei nicht; die Anfrage selbst bleibt dieselbe
    try {
        $kaputt->anfrage('e', 'GET', '/');
        throw new Fehlschlag('Mit kaputter Datenbank erwartet: ein Fehler');
    } catch (Fehlschlag $e) {
        // php-cgi gibt error_log auf der Fehlerausgabe aus; die Testhilfe meldet das.
        enthaelt('Notbetreuung: PDOException', $e->getMessage(), 'error_log wie bisher');
        enthaeltNicht($kaputt->ordner, $e->getMessage(), 'error_log: kein voller Pfad');
        wahr(preg_match('~ in src/[A-Za-z]+\.php:\d+~', $e->getMessage()) === 1, 'error_log: Stelle ab dem Ordner der App');
    }
    $fehler = (string) file_get_contents($kaputt->ordner . '/fehler.log');
    $zeile = json_decode((string) strtok($fehler, "\n"), true);
    gleich('PDOException', $zeile['art'] ?? null, 'Art');
    wahr(preg_match('~^src/[A-Za-z]+\.php:\d+$~', (string) ($zeile['stelle'] ?? '')) === 1, 'Stelle im Code');

    // In einer laufenden App zeigt die Technik die gemerkten Fehler, maskiert.
    file_put_contents($app->ordner . '/fehler.log', json_encode(['zeit' => '2026-12-02 09:00:00', 'art' => 'RuntimeException', 'meldung' => '<b>x</b>', 'stelle' => 'src/Web.php:1']) . "\n");
    $seite = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('&lt;b&gt;x&lt;/b&gt;', $seite);
    enthaeltNicht('<b>x</b>', $seite);

    // Von außen: keine Adresse liefert die Datei.
    foreach (['/fehler.log', '/data/fehler.log', '/technik/fehler.log', '/../data/fehler.log'] as $adresse) {
        $antwort = $app->anfrage('fremd', 'GET', $adresse);
        wahr(strpos($antwort['text'], 'RuntimeException') === false, $adresse . ' liefert die Datei nicht');
    }
    wahr(strpos(nb_fehler_datei(), nb_wurzel() . '/public') !== 0, 'Die Datei liegt nicht unter public/');
});

test('Die Eltern-Seite kennt die Technik nicht', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    technikAnmelden($app, 'e'); // auch ein Gerät, das bei der Technik angemeldet ist
    $seite = $app->anfrage('e', 'GET', '/')['text'];
    gleich(0, preg_match('/technik/i', $seite), 'Das Wort Technik steht nicht auf der Eltern-Seite');
});
