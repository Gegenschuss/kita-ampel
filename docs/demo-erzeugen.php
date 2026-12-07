<?php
// Demo und Bilder für die README neu erzeugen:   php docs/demo-erzeugen.php
// Nur die Demo, ohne Bilder:                     php docs/demo-erzeugen.php --ohne-bilder
//
// Ein Werkzeug für die Entwicklung, kein Teil der App: es liegt darum nicht in
// bin/ (dort steht nur, was die App im Betrieb braucht, und dort startet kein
// Code ein anderes Programm), sondern bei dem, was es erzeugt.
//
// Die Demo sind feste Seiten aus HTML und CSS in docs/demo/ (ohne PHP, ohne
// Datenbank, ohne Netz): ein Doppelklick auf docs/demo/index.html öffnet sie
// im Browser. Die Links zwischen den Seiten gehen, Formulare speichern nichts,
// Skripte gibt es keine. Oben steht „Demo, nichts wird gespeichert“.
//
// So entsteht sie:
// 1. Eine Wegwerf-Datenbank in einem neuen Temp-Ordner, gefüllt mit
//    bin/beispieldaten.php (nur erfundene Namen).
// 2. Ein fester Ablauf mit fester Uhr (Montag, 07.12.2026, 07:30): Rot von
//    Montag bis Mittwoch, Gelb am Donnerstag, ein paar Schritte der Eltern.
// 3. Die Seiten kommen aus denselben Funktionen, die die App im Betrieb
//    ausgibt (Ansicht), mit dieser festen Uhr. Die Links zeigen danach auf die
//    festen Dateien.
// 4. Mit einem Browser ohne Fenster, der schon auf dem Rechner ist (zuerst
//    chrome-headless-shell, sonst Chrome oder Chromium; einen anderen nennt
//    NB_CHROME), Bildschirmfotos der festen
//    Dateien (file://) nach docs/bilder/: zuerst Handy, dann Rechner. Fehlt der
//    Browser, sagt das Skript es und lässt die alten Bilder liegen.
//
// Ein zweiter Lauf ändert nichts: keine echte Uhrzeit, kein Zufall in den
// Dateien; eine Datei wird nur geschrieben, wenn sich ihr Inhalt ändert.
// Der Temp-Ordner bleibt liegen; das Skript nennt ihn am Ende.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/start.php';

/** Die feste Uhr der Demo: ein Montag früh, bevor die Vergabe der freien Plätze läuft. */
const DEMO_ZEIT = '2026-12-07 07:30';
const DEMO_HINWEIS = 'Demo, nichts wird gespeichert.';
/** Feste Links für die Eltern statt der zufälligen (gleiches Format). */
const DEMO_LINKS = ['ABCD2345', 'EFGH6789'];
/** Fester Team-Link statt des zufälligen (gleiches Format). */
const DEMO_TEAM_LINK = '0123456789abcdef0123456789abcdef';
/** Eine Adresse aus dem Bereich für Beispiele, nie eine echte. */
const DEMO_ADRESSE = 'https://notbetreuung.example';
/** IP-Adressen nur aus den Bereichen für Dokumentation. */
const DEMO_IP = ['192.0.2.10', '198.51.100.20', '203.0.113.30'];

/**
 * Die Bildschirmfotos: Datei => [Seite, Breite, Höhe, Pixel je Punkt].
 * Zuerst Handy, dann Rechner.
 */
const DEMO_BILDER = [
    'handy-eltern-rot.png' => ['index.html', 390, 844, 2],
    'handy-eltern-spaeter.png' => ['tag-2026-12-09.html', 390, 1180, 2],
    'handy-eltern-gelb.png' => ['tag-2026-12-10.html', 390, 844, 2],
    'handy-eltern-gruen.png' => ['tag-2026-12-11.html', 390, 844, 2],
    'handy-leitung-tag.png' => ['leitung-tag.html', 390, 1100, 2],
    'rechner-eltern-rot.png' => ['index.html', 1280, 860, 1],
    'rechner-leitung-tag.png' => ['leitung-tag.html', 1280, 860, 1],
    'rechner-leitung-einstellungen.png' => ['leitung-einstellungen.html', 1280, 860, 1],
    'rechner-technik.png' => ['technik.html', 1280, 860, 1],
];

$wurzel = dirname(__DIR__);
$ohneBilder = in_array('--ohne-bilder', $argv, true);
$temp = demoTempOrdner();
$geaendert = demoErzeugen($wurzel . '/docs/demo', $temp);
echo 'Demo: ' . $geaendert . ' Datei(en) geändert, docs/demo/index.html' . "\n";
if (!$ohneBilder) {
    $chrome = demoChrome();
    if ($chrome === null) {
        echo "Kein Browser ohne Fenster gefunden (Chrome oder Chromium, oder NB_CHROME). Die Bilder sind nicht neu.\n";
    } else {
        $bilder = demoBilder($chrome, $wurzel . '/docs/demo', $wurzel . '/docs/bilder', $temp);
        echo 'Bilder: ' . $bilder . ' Datei(en) geändert, docs/bilder/' . "\n";
    }
}
echo 'Temp-Ordner (Wegwerf-Datenbank, Browser-Profil): ' . $temp . "\n";
exit(0);

/** Ein neuer, leerer Temp-Ordner. */
function demoTempOrdner(): string
{
    $ordner = rtrim(sys_get_temp_dir(), '/') . '/nb-demo-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700, true);
    return $ordner;
}

/**
 * Die Seiten der Demo nach $ziel schreiben. Gibt zurück, wie viele Dateien sich
 * geändert haben (neu, anders oder entfernt).
 */
function demoErzeugen(string $ziel, string $temp): int
{
    $seiten = demoSeiten($temp);
    $seiten['app.css'] = (string) file_get_contents(dirname(__DIR__) . '/public/app.css');
    if (!is_dir($ziel)) {
        mkdir($ziel, 0755, true);
    }
    $geaendert = 0;
    foreach ($seiten as $name => $inhalt) {
        $geaendert += demoSchreiben($ziel . '/' . $name, $inhalt);
    }
    // Was ein früherer Lauf erzeugt hat und es nicht mehr gibt, fällt weg.
    foreach (glob($ziel . '/*') ?: [] as $datei) {
        if (!isset($seiten[basename($datei)]) && is_file($datei)) {
            unlink($datei);
            $geaendert++;
        }
    }
    return $geaendert;
}

/** Eine Datei nur schreiben, wenn sich ihr Inhalt ändert; 1 = geschrieben. */
function demoSchreiben(string $pfad, string $inhalt): int
{
    if (is_file($pfad) && (string) file_get_contents($pfad) === $inhalt) {
        return 0;
    }
    file_put_contents($pfad, $inhalt);
    chmod($pfad, 0644);
    return 1;
}

/**
 * Die Wegwerf-Datenbank mit den Beispieldaten und dem festen Ablauf; dann die
 * Seiten mit der festen Uhr.
 *
 * @return array<string,string> Dateiname => HTML
 */
function demoSeiten(string $temp): array
{
    // Nie der echte Ordner der Kita, nie die echte Datenbank, nie die Env-Datei.
    putenv('APP_KITA_DIR');
    unset($_SERVER['APP_KITA_DIR'], $_ENV['APP_KITA_DIR']);
    foreach (['APP_DATA_DIR' => $temp, 'APP_ENV_FILE' => $temp . '/keine-env', 'NB_TEST_ZEIT' => DEMO_ZEIT, 'APP_TIMEZONE' => 'Europe/Berlin'] as $name => $wert) {
        putenv($name . '=' . $wert);
        $_SERVER[$name] = $wert;
    }

    // 1. Beispieldaten, mit demselben Skript wie lokal.
    $aus = [];
    $code = 1;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/beispieldaten.php') . ' 2>&1', $aus, $code);
    if ($code !== 0) {
        fwrite(STDERR, "bin/beispieldaten.php ging nicht:\n" . implode("\n", $aus) . "\n");
        exit(1);
    }

    $pdo = nb_db_oeffnen(nb_db_pfad());
    $nb = new Notbetreuung($pdo);
    // Das Los mit festem Startwert (bei „Der Reihe nach“ nur bei Gleichstand).
    $stand = 12345;
    $nb->setzeZufall(static function (int $min, int $max) use (&$stand): int {
        $stand = ($stand * 1103515245 + 12345) % 2147483648;
        return $min + $stand % ($max - $min + 1);
    });
    // Eine neue Datenbank versteckt die Namen (Vorgabe); die Demo zeigt die Liste mit den erfundenen Namen.
    $nb->setzeNamenVerstecken(false);
    $jetzt = nb_jetzt();
    $heute = $jetzt->format('Y-m-d');
    $uhr = static fn (string $zeit): DateTimeImmutable => DateTimeImmutable::createFromFormat('!Y-m-d H:i', $zeit, nb_zeitzone());

    // 2. Der Ablauf: am Montag um 07:00 „Rot bis“ Mittwoch für U3, Ü3 nur am Montag; Gelb am Donnerstag.
    // Der Montag hat eine Abholzeit: Ü3 beim Auslösen, U3 danach am Tag.
    $nb->setzeVergabe('reihe', 60);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 8, $uhr('2026-12-07 07:00'), '2026-12-07 08:00');
    $nb->ausloesen('2026-12-07', 'UE3', 12, $uhr('2026-12-07 07:00'), '2026-12-07 08:00', true, '15:00');
    $nb->abholzeitAendern((int) ((array) $nb->tag('2026-12-07', 'U3'))['id'], '14:00');
    $nb->setzeGelb('2026-12-10', true, 'Mehrere Kolleginnen und Kollegen sind krank. Bitte überlegt schon, ob ihr am Donnerstag eine Betreuung habt.', $heute);
    // Mail an die Verteiler eingerichtet (nur Adressen unter example.org); die Demo sendet nie.
    $nb->setzeMailSender(static function (): void {
        throw new RuntimeException('Die Demo sendet keine Mail.');
    });
    $nb->setzeMailServer('smtp.example.org', '587', 'starttls', 'leitung@example.org', '', false, $uhr('2026-12-01 09:00'));
    $nb->setzeMailLeitung('Kita Beispiel', 'leitung@example.org', 'eltern@example.org', 'team@example.org', Mail::BETREFF_VORGABE, Mail::TEXT_VORGABE, $uhr('2026-12-01 09:05'));

    $montagU3 = (array) $nb->tag('2026-12-07', 'U3');
    $mitPlatz = demoKinder($nb, $montagU3, ['sicher', 'not']);
    $ohnePlatz = demoKinder($nb, $montagU3, ['ohne']);
    $nb->schritt((int) $montagU3['id'], $mitPlatz[1], 'abgabe', 'eltern', $uhr('2026-12-07 07:10'), DEMO_IP[0]);
    $nb->anmelden((int) $montagU3['id'], $ohnePlatz[0], $uhr('2026-12-07 07:15'), DEMO_IP[1]);
    $nb->anmelden((int) $montagU3['id'], $ohnePlatz[1], $uhr('2026-12-07 07:20'), DEMO_IP[2]);
    $nb->kommentarAnlegen('2026-12-07', 'Eltern von ' . nb_kindname($nb->kind($mitPlatz[0])), 'Wir kommen heute erst um 9 Uhr.', $uhr('2026-12-07 07:12'), DEMO_IP[0]);
    $nb->kommentarAnlegen('2026-12-07', 'Leitung', 'Danke fürs Abgeben! Der Platz geht um 8 Uhr an die Angemeldeten.', $uhr('2026-12-07 07:25'));
    $nb->schliessen($jetzt);

    // Die Links für die Eltern: wie in der App angelegt, dann durch feste ersetzt.
    $nb->elternLink($heute, $jetzt);
    $nb->elternLink(nb_tag_weiter($heute, 1), $jetzt);
    $roh = json_decode($nb->einstellung('eltern_links', '{}'), true);
    $fest = [];
    $codes = [];
    foreach (is_array($roh) ? $roh : [] as $datum => $code) {
        $codes[$code] ??= DEMO_LINKS[min(count($codes), count(DEMO_LINKS) - 1)];
        $fest[$datum] = $codes[$code];
    }
    ksort($fest);
    $pdo->prepare("UPDATE einstellungen SET wert = ? WHERE name = 'eltern_links'")->execute([json_encode($fest)]);

    // Der Team-Link: wie in der App angelegt (am Freitag davor), dann durch den festen ersetzt.
    $nb->teamLinkNeu($uhr('2026-12-04 16:00'));
    $nb->setze('team_link', DEMO_TEAM_LINK);

    // 3. Die Seiten, wie Web sie ausgibt, mit fester Uhr und festem Formular-Schutz.
    $ansicht = new Ansicht($nb, $jetzt, str_repeat('0', 64));
    $daten = array_values(array_unique(array_merge($nb->datenAb($heute), $nb->gelbDatenAb($heute))));
    sort($daten);
    $auswahl = [$mitPlatz[0]];
    $tage = array_merge($daten, ['2026-12-11']); // Freitag: grün
    $seiten = [];
    foreach ($tage as $datum) {
        $seiten[demoElternDatei($datum, $heute)] = $ansicht->eltern('/', $datum, $heute, $daten, $auswahl, null);
    }
    foreach ($tage as $datum) {
        $seiten[demoLeitungDatei($datum, $heute)] = $ansicht->adminTag($datum, $heute, null, DEMO_ADRESSE);
    }
    $seiten['leitung-kinder.html'] = $ansicht->adminKinder(null);
    $seiten['leitung-kalender.html'] = $ansicht->adminKalender($heute, null);
    $seiten['leitung-einstellungen.html'] = $ansicht->adminEinstellungen('/admin/eltern', null, DEMO_ADRESSE);
    $seiten['leitung-aushang.html'] = $ansicht->adminAushang(DEMO_ADRESSE . '/');
    $seiten['team.html'] = $ansicht->team();
    $seiten['technik.html'] = $ansicht->technik([
        'version' => NB_VERSION,
        'eingespielt' => '',
        'datenbank_stand' => $nb->datenbankStand(),
        'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
        'groesse' => 0,
        'geschlossen' => $nb->zuletztGeschlossen(),
        'fehler' => [],
    ], DEMO_ADRESSE . '/', null);
    $seiten['datenschutz.html'] = $ansicht->datenschutz();
    $seiten['impressum.html'] = $ansicht->impressum();

    $fertig = [];
    foreach ($seiten as $name => $html) {
        $fertig[$name] = demoUmbauen($html, $tage, $heute);
    }
    return $fertig;
}

/**
 * Die Kinder eines Tages mit einem dieser Stände, nach Nummer.
 *
 * @param array<int,string> $staende
 * @return array<int,int>
 */
function demoKinder(Notbetreuung $nb, array $tag, array $staende): array
{
    $ids = [];
    foreach ($nb->uebersicht($tag)['kinder'] as $kind) {
        if (in_array((string) $kind['stand'], $staende, true)) {
            $ids[] = (int) $kind['id'];
        }
    }
    sort($ids);
    return $ids;
}

function demoElternDatei(string $datum, string $heute): string
{
    return $datum === $heute ? 'index.html' : 'tag-' . $datum . '.html';
}

function demoLeitungDatei(string $datum, string $heute): string
{
    return $datum === $heute ? 'leitung-tag.html' : 'leitung-tag-' . $datum . '.html';
}

/**
 * Eine Adresse der App auf eine feste Datei der Demo. Was es in der Demo nicht
 * gibt (eine andere Seite der App, eine Adresse im Netz), wird „#“.
 *
 * @param array<int,string> $tage
 */
function demoZiel(string $adresse, array $tage, string $heute): string
{
    if ($adresse === '' || $adresse[0] === '#') {
        return $adresse;
    }
    $teile = parse_url($adresse);
    if ($teile === false || isset($teile['scheme']) || isset($teile['host'])) {
        return '#';
    }
    $pfad = $teile['path'] ?? '';
    parse_str($teile['query'] ?? '', $frage);
    $anker = isset($teile['fragment']) ? '#' . $teile['fragment'] : '';
    $datum = (string) ($frage['tag'] ?? $frage['datum'] ?? '');
    $datum = in_array($datum, $tage, true) ? $datum : $heute;
    switch ($pfad) {
        case '':
        case '/':
        case '/index.php':
        case '/admin/eltern':
            return demoElternDatei($pfad === '/admin/eltern' ? $heute : $datum, $heute) . $anker;
        case '/admin':
            $seite = (string) ($frage['seite'] ?? 'tag');
            if (in_array($seite, ['kinder', 'kalender', 'einstellungen'], true)) {
                return 'leitung-' . $seite . '.html' . $anker;
            }
            return demoLeitungDatei($datum, $heute) . $anker;
        case '/admin/aushang':
            return 'leitung-aushang.html';
        case '/technik':
            return 'technik.html' . $anker;
        case '/team/' . DEMO_TEAM_LINK:
            return 'team.html';
        case '/datenschutz':
            return 'datenschutz.html' . $anker;
        case '/impressum':
            return 'impressum.html' . $anker;
        case '/app.css':
            return 'app.css';
    }
    return '#';
}

/**
 * Das HTML einer Seite für die Demo: Links auf die festen Dateien, keine
 * Skripte, Formulare speichern nichts, oben der Hinweis mit den Seiten.
 *
 * @param array<int,string> $tage
 */
function demoUmbauen(string $html, array $tage, string $heute): string
{
    $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#s', '', $html);
    $html = (string) preg_replace('#<link rel="(manifest|icon|apple-touch-icon)"[^>]*>#', '', $html);
    $html = (string) preg_replace_callback(
        '#\b(href|action|formaction)="([^"]*)"#',
        static fn (array $m): string => $m[1] . '="' . e(demoZiel(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $tage, $heute)) . '"',
        $html
    );
    $html = (string) preg_replace('#<form\b#', '<form onsubmit="return false"', $html);
    $leiste = '<nav class="demo-hinweis" style="background:#222;color:#fff;padding:.5em 1em;font:14px/1.4 system-ui,sans-serif">'
        . '<strong>' . e(DEMO_HINWEIS) . '</strong> '
        . 'Eltern: <a style="color:#fff" href="index.html">Rot</a> · '
        . '<a style="color:#fff" href="tag-2026-12-10.html">Gelb</a> · '
        . '<a style="color:#fff" href="tag-2026-12-11.html">Grün</a> · '
        . 'Leitung: <a style="color:#fff" href="leitung-tag.html">Tag</a> · '
        . '<a style="color:#fff" href="technik.html">Technik</a></nav>';
    return (string) preg_replace('#<body([^>]*)>#', '<body$1>' . $leiste, $html, 1);
}

/** Ein Chrome oder Chromium, das schon auf dem Rechner ist; null, wenn keins da ist. */
function demoChrome(): ?string
{
    $orte = [];
    $eigen = getenv('NB_CHROME');
    if (is_string($eigen) && $eigen !== '') {
        $orte[] = $eigen;
    }
    // Zuerst die schlanke Fassung ohne Fenster (sie hält auch die Handy-Breite genau ein), z. B. von Playwright.
    foreach (glob((string) getenv('HOME') . '/Library/Caches/ms-playwright/chromium_headless_shell-*/chrome-headless-shell-*/chrome-headless-shell') ?: [] as $ort) {
        $orte[] = $ort;
    }
    foreach (glob((string) getenv('HOME') . '/.cache/ms-playwright/chromium_headless_shell-*/chrome-headless-shell-*/chrome-headless-shell') ?: [] as $ort) {
        $orte[] = $ort;
    }
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $ordner) {
        $orte[] = $ordner . '/chrome-headless-shell';
    }
    $orte[] = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
    $orte[] = '/Applications/Chromium.app/Contents/MacOS/Chromium';
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $ordner) {
        foreach (['chromium', 'chromium-browser', 'google-chrome', 'chrome'] as $name) {
            $orte[] = $ordner . '/' . $name;
        }
    }
    foreach ($orte as $ort) {
        if (is_file($ort) && is_executable($ort)) {
            return $ort;
        }
    }
    return null;
}

/** Die Bildschirmfotos der festen Dateien; gibt zurück, wie viele Bilder sich geändert haben. */
function demoBilder(string $chrome, string $demo, string $ziel, string $temp): int
{
    if (!is_dir($ziel)) {
        mkdir($ziel, 0755, true);
    }
    $geaendert = 0;
    foreach (DEMO_BILDER as $name => [$seite, $breite, $hoehe, $dichte]) {
        $datei = $temp . '/' . $name;
        $befehl = [
            $chrome, '--headless', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
            '--lang=de-DE', '--disable-extensions', '--disable-background-networking', '--disable-component-update', '--disable-sync',
            '--user-data-dir=' . $temp . '/browser',
            '--window-size=' . $breite . ',' . $hoehe, '--force-device-scale-factor=' . $dichte,
            '--screenshot=' . $datei, 'file://' . $demo . '/' . $seite,
        ];
        $lauf = proc_open($befehl, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
        if (!is_resource($lauf)) {
            fwrite(STDERR, "Der Browser ließ sich nicht starten.\n");
            return $geaendert;
        }
        fclose($rohre[0]);
        stream_get_contents($rohre[1]);
        stream_get_contents($rohre[2]);
        fclose($rohre[1]);
        fclose($rohre[2]);
        proc_close($lauf);
        if (!is_file($datei)) {
            fwrite(STDERR, 'Kein Bild für ' . $name . ".\n");
            continue;
        }
        $geaendert += demoSchreiben($ziel . '/' . $name, (string) file_get_contents($datei));
    }
    foreach (glob($ziel . '/*.png') ?: [] as $alt) {
        if (!isset(DEMO_BILDER[basename($alt)])) {
            unlink($alt);
            $geaendert++;
        }
    }
    return $geaendert;
}
