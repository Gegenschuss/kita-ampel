<?php
// Demo und Bilder für die README neu erzeugen:   php docs/demo-erzeugen.php
// Nur die Demo, ohne Bilder:                     php docs/demo-erzeugen.php --ohne-bilder
// Die Demo in einen anderen Ordner (ohne Bilder): php docs/demo-erzeugen.php --ziel=ORDNER
//   (so vergleicht tests/test_demo.php die Demo mit dem Stand der App)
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
//    bin/beispieldaten.php (gewöhnliche Vornamen, die Zuordnung ist erfunden).
// 2. Ein fester Ablauf mit fester Uhr (Montag, 07.12.2026, 07:30): Rot von
//    Montag bis Mittwoch, Gelb am Donnerstag, ein paar Schritte der Eltern.
// 3. Die Seiten kommen aus denselben Funktionen, die die App im Betrieb
//    ausgibt (Ansicht), mit dieser festen Uhr. Die Links zeigen danach auf die
//    festen Dateien. Es sind zwei Demos mit je eigener Leiste (DEMO_TEILE):
//    die für Eltern (Start index.html) und die für Leitung und Technik (Start
//    leitung-tag.html). Jede Startseite zeigt oben zwei, drei Zeilen „Probier
//    mal“ und den Weg zur anderen Demo; danach klickt man frei herum.
// 4. Die Rundgänge gibt es nicht mehr: ihre alten Seiten
//    (rundgang-1.html, rundgang-eltern-1.html, …) leiten ohne Skript auf die
//    Startseite ihrer Demo weiter, siehe DEMO_ALTE_RUNDGAENGE.
// 5. Mit einem Browser ohne Fenster, der schon auf dem Rechner ist (zuerst
//    chrome-headless-shell, sonst Chrome oder Chromium; einen anderen nennt
//    NB_CHROME), Bildschirmfotos der festen
//    Dateien (file://) nach docs/bilder/: zuerst Handy, dann Rechner. Fotografiert
//    wird je eine Kopie der Seite ohne Leiste und ohne Kasten der Startseite
//    (docs/demo-bild.php), damit die Bilder die App zeigen, wie sie
//    wirklich aussieht; die Kopie (.bild-*.html) liegt kurz neben der Seite und
//    geht gleich wieder weg. Fehlt der Browser, sagt das Skript es und lässt die
//    alten Bilder liegen.
//
// Ein zweiter Lauf ändert nichts, auch nicht an einem anderen Tag oder auf
// einem anderen Rechner: keine echte Uhrzeit, keine PHP-Version des Rechners,
// kein Zufall in den Dateien; eine Datei wird nur geschrieben, wenn sich ihr Inhalt ändert.
// Der Temp-Ordner bleibt liegen; das Skript nennt ihn am Ende.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/start.php';
require __DIR__ . '/demo-bild.php';

/** Die feste Uhr der Demo: ein Montag früh, eine halbe Stunde nach dem Auslösen. */
const DEMO_ZEIT = '2026-12-07 07:30';
const DEMO_HINWEIS = 'Demo, nichts wird gespeichert.';
/** Die PHP-Version auf der Seite Technik: fest, nicht die des Rechners, der die Demo erzeugt. */
const DEMO_PHP = '8.4';
/** Feste Links für die Eltern statt der zufälligen (gleiches Format). */
const DEMO_LINKS = ['ABCD2345', 'EFGH6789'];
/** Fester Team-Link statt des zufälligen (gleiches Format). */
const DEMO_TEAM_LINK = '0123456789abcdef0123456789abcdef';
/** Eine Adresse aus dem Bereich für Beispiele, nie eine echte. */
const DEMO_ADRESSE = 'https://notbetreuung.example';
/** IP-Adressen nur aus den Bereichen für Dokumentation. */
const DEMO_IP = ['192.0.2.10', '198.51.100.20', '203.0.113.30'];
/**
 * Die Seiten der früheren Rundgänge: heute Weiterleitungen auf die Startseite
 * ihrer Demo (DEMO_TEILE), damit alte Links nicht ins Leere gehen. Kürzel des
 * Rundgangs => [Zahl der Seiten, Demo]; '' = der allererste Rundgang
 * (rundgang-1.html bis rundgang-6.html).
 */
const DEMO_ALTE_RUNDGAENGE = ['' => [6, 'leitung'], 'eltern' => [5, 'eltern'], 'leitung' => [8, 'leitung'], 'technik' => [4, 'leitung']];
/** Kasten der Startseite: gut lesbar, auch am Handy. */
const DEMO_KASTEN_STIL = 'background:#fff4c2;color:#222;border-bottom:2px solid #222;padding:.8em 1em;font:16px/1.45 system-ui,sans-serif';

/**
 * Die zwei Demos: Kürzel => [Titel, Startseite]. Die Eltern bekommen ihre eigene
 * (ein Link, den man den Eltern geben kann), Leitung und Technik die andere.
 */
const DEMO_TEILE = [
    'eltern' => ['Demo für Eltern', 'index.html'],
    'leitung' => ['Demo für Leitung und Technik', 'leitung-tag.html'],
];

/**
 * Was man in einer Demo ausprobieren kann: zwei, drei kurze Zeilen „Probier
 * mal“ auf ihrer Startseite. Nur, was die Seiten der Demo wirklich zeigen.
 */
const DEMO_PROBIER_MAL = [
    'eltern' => [
        'Tipp oben auf einen Tag: Rot, Gelb oder Grün.',
        'Schau dir an, wie du den Platz deines Kindes abgibst, weitergibst oder einen Tausch anbietest.',
        'Lies unten „So geht’s“ und die „Fragen und Antworten“.',
    ],
    'leitung' => [
        'Schau dir den Tag an: wer einen Platz hat und wer abgegeben hat.',
        'Schau unter „Abwesend“, wo du ein krankes Kind einträgst.',
        'Öffne „So geht’s“ auf der Seite „Tag“ und auf der Seite „Technik“.',
    ],
];

/**
 * Die Leiste oben auf jeder Seite der Demo, je Demo: Gruppen [Name oder '', [Text => Datei]].
 * Gruppen ohne Namen sind eine einzelne Seite. Am Ende steht ein kleiner Link zur anderen Demo.
 */
const DEMO_LEISTE = [
    'eltern' => [
        ['Eltern', ['Rot' => 'index.html', 'Gelb' => 'tag-2026-12-10.html', 'Grün' => 'tag-2026-12-11.html']],
    ],
    'leitung' => [
        ['Leitung', [
            'Tag' => 'leitung-tag.html',
            'Kinder' => 'leitung-kinder.html',
            'Abwesend' => 'leitung-kalender.html',
            'Einstellungen' => 'leitung-einstellungen.html',
            'Aushang' => 'leitung-aushang.html',
        ]],
        ['', ['Team' => 'team.html']],
        ['', ['Technik' => 'technik.html']],
    ],
];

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
// Ein anderer Zielordner: nur die Demo; die Bilder in docs/bilder bleiben, wie sie sind.
$ziel = $wurzel . '/docs/demo';
foreach (array_slice($argv, 1) as $argument) {
    if (strpos($argument, '--ziel=') === 0 && $argument !== '--ziel=') {
        $ziel = rtrim(substr($argument, strlen('--ziel=')), '/');
        $ohneBilder = true;
    } elseif ($argument !== '--ohne-bilder') {
        fwrite(STDERR, 'Unbekannt: ' . $argument . "\nAufruf: php docs/demo-erzeugen.php [--ohne-bilder] [--ziel=ORDNER]\n");
        exit(2);
    }
}
$temp = demoTempOrdner();
$geaendert = demoErzeugen($ziel, $temp);
echo 'Demo: ' . $geaendert . ' Datei(en) geändert, ' . (strpos($ziel, $wurzel . '/') === 0 ? substr($ziel, strlen($wurzel) + 1) : $ziel) . '/index.html' . "\n";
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
    // Was ein früherer Lauf erzeugt hat und es nicht mehr gibt, fällt weg. Nur in docs/demo: in einem anderen Ordner liegt vielleicht Eigenes.
    foreach (realpath($ziel) === realpath(__DIR__ . '/demo') ? (glob($ziel . '/*') ?: []) : [] as $datei) {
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
    // 1. Eine Wegwerf-Datenbank mit den Beispieldaten.
    [$pdo, $nb] = demoDatenbank($temp);
    $jetzt = nb_jetzt();
    $heute = $jetzt->format('Y-m-d');
    $uhr = static fn (string $zeit): DateTimeImmutable => DateTimeImmutable::createFromFormat('!Y-m-d H:i', $zeit, nb_zeitzone());

    // 2. Der Ablauf: am Montag um 07:00 „Rot bis“ Mittwoch für U3, Ü3 nur am Montag; Gelb am Donnerstag.
    // Der Montag hat eine Abholzeit: Ü3 beim Auslösen, U3 danach am Tag.
    // Freie Plätze „sofort“, wie bei einer neuen Kita (Vorgabe): wer zuerst kommt, bekommt den Platz.
    $nb->setzeVergabe('sofort', 60);
    // Mail an die Verteiler eingerichtet (nur Adressen unter example.org), vor dem Auslösen: bei Rot geht sie
    // von selbst raus. Die Demo sendet nie: der Sender tut nichts, als wäre die Mail angekommen.
    $nb->setzeMailSender(static function (): void {
    });
    $nb->setzeAdresse(DEMO_ADRESSE);
    $nb->setzeMailServer('smtp.example.org', '587', 'starttls', 'leitung@example.org', '', false, $uhr('2026-12-01 09:00'));
    $nb->setzeMailLeitung('Kita Beispiel', 'leitung@example.org', 'eltern@example.org', 'team@example.org', Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, $uhr('2026-12-01 09:05'));
    // Der Team-Link: wie in der App angelegt (am Freitag davor), dann durch den festen ersetzt.
    $nb->teamLinkNeu($uhr('2026-12-04 16:00'));
    $nb->setze('team_link', DEMO_TEAM_LINK);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 8, $uhr('2026-12-07 07:00'));
    $nb->ausloesen('2026-12-07', 'UE3', 12, $uhr('2026-12-07 07:00'), null, true, '15:00');
    $nb->abholzeitAendern((int) ((array) $nb->tag('2026-12-07', 'U3'))['id'], '14:00');
    $nb->setzeGelb('2026-12-10', true, 'Mehrere Kolleginnen und Kollegen sind krank. Bitte überlegt schon, ob ihr am Donnerstag eine Betreuung habt.', $heute);

    $montagU3 = (array) $nb->tag('2026-12-07', 'U3');
    $mitPlatz = demoKinder($nb, $montagU3, ['sicher', 'not']);
    $ohnePlatz = demoKinder($nb, $montagU3, ['ohne']);
    // Zwei Plätze abgegeben, einer gleich wieder genommen: ein Platz ist noch frei.
    $nb->schritt((int) $montagU3['id'], $mitPlatz[1], 'abgabe', 'eltern', $uhr('2026-12-07 07:10'), DEMO_IP[0]);
    $nb->schritt((int) $montagU3['id'], $mitPlatz[2], 'abgabe', 'eltern', $uhr('2026-12-07 07:14'), DEMO_IP[2]);
    $nb->schritt((int) $montagU3['id'], $ohnePlatz[0], 'notplatz', 'eltern', $uhr('2026-12-07 07:15'), DEMO_IP[1]);
    $nb->kommentarAnlegen('2026-12-07', 'Eltern von ' . nb_kindname($nb->kind($mitPlatz[0])), 'Wir kommen heute erst um 9 Uhr.', $uhr('2026-12-07 07:12'), DEMO_IP[0]);
    $nb->kommentarAnlegen('2026-12-07', 'Leitung', 'Danke fürs Abgeben! Ein Platz ist noch frei: wer zuerst kommt, bekommt ihn.', $uhr('2026-12-07 07:25'));
    // Ein offenes Tauschangebot an das Kind der Auswahl: ein Kind mit Platz am Dienstag bietet ihn gegen dessen Platz am
    // Montag an. Die Tagesleiste der Eltern zeigt es als „Tauschangebot“; „Tausch anbieten“ bleibt daneben möglich.
    $dienstagU3 = (array) $nb->tag('2026-12-08', 'U3');
    $amMontag = demoKinder($nb, $montagU3, ['sicher', 'not', 'abgegeben']);
    $anbieter = array_values(array_diff(demoKinder($nb, $dienstagU3, ['sicher', 'not']), $amMontag));
    if (count($anbieter) > 0) {
        $nb->tauschAnbieten((int) $dienstagU3['id'], $anbieter[0], (int) $montagU3['id'], $mitPlatz[0], $uhr('2026-12-07 07:20'));
    }
    // Auch das Aufräumen beim Schließen nimmt die feste Uhr, nicht die echte.
    $nb->schliessen($jetzt, $jetzt->getTimestamp());

    // Die Links für die Eltern: wie in der App angelegt, dann durch feste ersetzt.
    demoElternLinks($pdo, $nb, [$heute, nb_tag_weiter($heute, 1)], $jetzt);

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
    $seiten['technik.html'] = demoTechnikSeite($ansicht, $nb);
    $seiten['datenschutz.html'] = $ansicht->datenschutz();
    $seiten['impressum.html'] = $ansicht->impressum();

    $fertig = [];
    foreach ($seiten as $name => $html) {
        $fertig[$name] = demoUmbauen($html, $tage, $heute, $name);
    }
    // Die zwei Startseiten (Eltern, Leitung und Technik): oben „Probier mal“ und der Weg zur anderen Demo.
    foreach (DEMO_TEILE as $teil => [, $start]) {
        $fertig[$start] = demoEinfuegen($fertig[$start], '</nav>', demoStartKasten($teil));
    }

    // 4. Die alten Seiten der Rundgänge leiten auf die Startseite ihrer Demo weiter.
    return $fertig + demoAlteRundgaenge();
}

/**
 * Eine Wegwerf-Datenbank im Ordner $ordner, gefüllt mit bin/beispieldaten.php
 * (demselben Skript wie lokal), mit festem Los und sichtbaren Namen. Die feste
 * Uhr gilt ab hier (NB_TEST_ZEIT).
 *
 * @return array{0:PDO,1:Notbetreuung}
 */
function demoDatenbank(string $ordner): array
{
    if (!is_dir($ordner)) {
        mkdir($ordner, 0700, true);
    }
    // Nie der echte Ordner der Kita, nie die echte Datenbank, nie die Env-Datei.
    putenv('APP_KITA_DIR');
    unset($_SERVER['APP_KITA_DIR'], $_ENV['APP_KITA_DIR']);
    foreach (['APP_DATA_DIR' => $ordner, 'APP_ENV_FILE' => $ordner . '/keine-env', 'NB_TEST_ZEIT' => DEMO_ZEIT, 'APP_TIMEZONE' => 'Europe/Berlin'] as $name => $wert) {
        putenv($name . '=' . $wert);
        $_SERVER[$name] = $wert;
    }
    $aus = [];
    $code = 1;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/beispieldaten.php') . ' 2>&1', $aus, $code);
    if ($code !== 0) {
        fwrite(STDERR, "bin/beispieldaten.php ging nicht:\n" . implode("\n", $aus) . "\n");
        exit(1);
    }
    $pdo = nb_db_oeffnen(nb_db_pfad());
    $nb = new Notbetreuung($pdo);
    // Das Los mit festem Startwert (beim Auslösen nur bei Gleichstand).
    $stand = 12345;
    $nb->setzeZufall(static function (int $min, int $max) use (&$stand): int {
        $stand = ($stand * 1103515245 + 12345) % 2147483648;
        return $min + $stand % ($max - $min + 1);
    });
    // Eine neue Datenbank versteckt die Namen (Vorgabe); die Demo zeigt die Liste mit den Beispiel-Namen.
    $nb->setzeNamenVerstecken(false);
    return [$pdo, $nb];
}

/**
 * Die Links für die Eltern an diesen Tagen: wie in der App angelegt, dann durch
 * die festen aus DEMO_LINKS ersetzt (gleiches Format).
 *
 * @param array<int,string> $daten
 */
function demoElternLinks(PDO $pdo, Notbetreuung $nb, array $daten, DateTimeImmutable $jetzt): void
{
    foreach ($daten as $datum) {
        $nb->elternLink($datum, $jetzt);
    }
    $roh = json_decode($nb->einstellung('eltern_links', '{}'), true);
    $fest = [];
    $codes = [];
    foreach (is_array($roh) ? $roh : [] as $datum => $code) {
        $codes[$code] ??= DEMO_LINKS[min(count($codes), count(DEMO_LINKS) - 1)];
        $fest[$datum] = $codes[$code];
    }
    ksort($fest);
    $pdo->prepare("UPDATE einstellungen SET wert = ? WHERE name = 'eltern_links'")->execute([json_encode($fest)]);
}

/** Die Seite „Technik“ mit festem Stand (feste PHP-Version, keine Fehler). */
function demoTechnikSeite(Ansicht $ansicht, Notbetreuung $nb): string
{
    return $ansicht->technik([
        'version' => NB_VERSION,
        'eingespielt' => '',
        'datenbank_stand' => $nb->datenbankStand(),
        'php' => DEMO_PHP,
        'groesse' => 122880, // fest, damit zwei Läufe gleich sind
        'geschlossen' => $nb->zuletztGeschlossen(),
        'fehler' => [],
    ], DEMO_ADRESSE . '/', null);
}

/**
 * Zu welcher Demo die Seite $name gehört (Kürzel aus DEMO_TEILE): die Demo, deren
 * Leiste sie nennt; eine Tagesseite wie die Seite des Tages. null für Seiten
 * beider Demos (Datenschutz, Impressum).
 */
function demoTeil(string $name): ?string
{
    if (strpos($name, 'leitung-tag-') === 0) {
        $name = 'leitung-tag.html';
    } elseif (strpos($name, 'tag-') === 0) {
        $name = 'index.html';
    }
    foreach (DEMO_LEISTE as $teil => $gruppen) {
        foreach ($gruppen as [, $links]) {
            if (in_array($name, $links, true)) {
                return $teil;
            }
        }
    }
    return null;
}

/**
 * Der Kasten oben auf der Startseite einer Demo ($teil): „Probier mal“ mit den
 * Zeilen aus DEMO_PROBIER_MAL, darunter klein der Weg zur anderen Demo. Danach
 * klickt man frei herum; Formulare speichern nichts.
 */
function demoStartKasten(string $teil): string
{
    $zeilen = '';
    foreach (DEMO_PROBIER_MAL[$teil] as $zeile) {
        $zeilen .= '<li>' . e($zeile) . '</li>';
    }
    [$andere] = array_values(array_diff(array_keys(DEMO_TEILE), [$teil]));
    $weg = $teil === 'eltern' ? 'Du bist Leitung oder kümmerst dich um die Technik?' : 'Du bist bei den Eltern?';
    return '<section class="demo-start" aria-label="So geht die Demo" style="' . DEMO_KASTEN_STIL . '">'
        . '<div style="max-width:40em;margin:0 auto">'
        . '<p style="margin:0 0 .3em"><strong>' . e(DEMO_TEILE[$teil][0]) . '. Probier mal:</strong></p>'
        . '<ul style="margin:0 0 .6em;padding-left:1.3em">' . $zeilen . '</ul>'
        . '<p style="margin:0;font-size:.9em">' . e($weg) . ' <a href="' . DEMO_TEILE[$andere][1] . '" style="color:#222">' . e('Zur ' . DEMO_TEILE[$andere][0] . ' →') . '</a></p>'
        . '</div></section>';
}

/**
 * Die alten Seiten der Rundgänge (DEMO_ALTE_RUNDGAENGE) als Weiterleitung auf
 * die Startseite ihrer Demo.
 *
 * @return array<string,string> Dateiname => HTML
 */
function demoAlteRundgaenge(): array
{
    $fertig = [];
    foreach (DEMO_ALTE_RUNDGAENGE as $kuerzel => [$anzahl, $teil]) {
        for ($n = 1; $n <= $anzahl; $n++) {
            $name = 'rundgang-' . ($kuerzel === '' ? '' : $kuerzel . '-') . $n . '.html';
            $fertig[$name] = demoWeiterleitung(DEMO_TEILE[$teil][1], DEMO_TEILE[$teil][0]);
        }
    }
    return $fertig;
}

/**
 * Eine alte Adresse, die es nicht mehr gibt, als kleine Seite, die gleich
 * weiterleitet (ohne Skript); der Link darunter geht auch ohne.
 */
function demoWeiterleitung(string $ziel, string $titel): string
{
    return "<!DOCTYPE html>\n<html lang=\"de\">\n<head>\n<meta charset=\"utf-8\">\n"
        . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
        . '<meta http-equiv="refresh" content="0; url=' . e($ziel) . '">' . "\n"
        . '<title>' . e($titel) . '</title>' . "\n</head>\n<body>\n"
        . '<p>Den Rundgang gibt es nicht mehr. Weiter zur <a href="' . e($ziel) . '">' . e($titel) . '</a>, dort kannst du frei herumklicken.</p>'
        . "\n</body>\n</html>\n";
}

/**
 * $neu in $html einsetzen: hinter das erste $wo (nach $ab, wenn angegeben),
 * oder mit $ersetzen statt $wo. Fehlt die Stelle, bricht das Skript ab: dann
 * hat sich die Seite der App geändert, und die Demo muss mit.
 */
function demoEinfuegen(string $html, string $wo, string $neu, string $ab = '', bool $ersetzen = false): string
{
    $start = $ab === '' ? 0 : strpos($html, $ab);
    $stelle = $start === false ? false : strpos($html, $wo, $start);
    if ($stelle === false) {
        fwrite(STDERR, 'Demo: Stelle nicht gefunden: ' . $wo . ($ab !== '' ? ' (nach ' . $ab . ')' : '') . "\n");
        exit(1);
    }
    return $ersetzen
        ? substr_replace($html, $neu, $stelle, strlen($wo))
        : substr_replace($html, $neu, $stelle + strlen($wo), 0);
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
 * gibt (eine andere Seite der App, eine Adresse im Netz), wird „#“. Nur der
 * Link zum Quellcode unten auf jeder Seite bleibt echt.
 *
 * @param array<int,string> $tage
 */
function demoZiel(string $adresse, array $tage, string $heute): string
{
    if ($adresse === '' || $adresse[0] === '#' || $adresse === Ansicht::QUELLCODE) {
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
 * Skripte, Formulare speichern nichts, oben der Hinweis mit den Seiten. Der
 * Hinweis „Neu hier?“ der Eltern-Seite fällt weg: er zeigt auf die Demo selbst.
 *
 * @param array<int,string> $tage
 */
function demoUmbauen(string $html, array $tage, string $heute, string $name): string
{
    $html = (string) preg_replace(DEMO_NEU_HIER, '', $html);
    $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#s', '', $html);
    $html = (string) preg_replace('#<link rel="(manifest|icon|apple-touch-icon)"[^>]*>#', '', $html);
    $html = (string) preg_replace_callback(
        '#\b(href|action|formaction)="([^"]*)"#',
        static fn (array $m): string => $m[1] . '="' . e(demoZiel(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $tage, $heute)) . '"',
        $html
    );
    $html = (string) preg_replace('#<form\b#', '<form onsubmit="return false"', $html);
    return (string) preg_replace('#<body([^>]*)>#', '<body$1>' . demoLeiste($name), $html, 1);
}

/**
 * Die schwarze Leiste oben: der Hinweis, dann die Gruppen der Demo, zu der die
 * Seite gehört (DEMO_LEISTE, demoTeil), jede mit einem senkrechten Strich links;
 * am Ende klein der Link zur anderen Demo. Eine Seite beider Demos (Datenschutz,
 * Impressum) nennt nur die zwei Demos. Am Handy bricht sie zwischen den Gruppen
 * und Links um, nie in einem Wort (vor „·“ und nach „Eltern:“ ein festes Leerzeichen). Die Seite $name ist fett und
 * aria-current="page"; eine Tagesseite der Leitung (leitung-tag-<datum>) zählt
 * als „Tag“ (aria-current="true"), eine andere Tagesseite der Eltern als keine.
 */
function demoLeiste(string $name): string
{
    $html = '<nav class="demo-hinweis" aria-label="Seiten der Demo" style="background:#222;color:#fff;padding:.5em 1em;'
        . 'font:14px/1.5 system-ui,sans-serif;display:flex;flex-wrap:wrap;align-items:baseline;gap:.3em 1.2em">'
        . '<strong>' . e(DEMO_HINWEIS) . '</strong>';
    // outline-color: der dunkle Rahmen für die Tastatur aus app.css wäre auf der schwarzen Leiste nicht zu sehen.
    $teil = demoTeil($name);
    $gruppen = $teil !== null ? DEMO_LEISTE[$teil] : [['', array_column(DEMO_TEILE, 1, 0)]];
    foreach ($gruppen as [$gruppe, $links]) {
        $teile = [];
        foreach ($links as $text => $datei) {
            $aktuell = $datei === $name ? 'page' : ($datei === 'leitung-tag.html' && strpos($name, 'leitung-tag-') === 0 ? 'true' : '');
            $teile[] = '<a href="' . e($datei) . '"'
                . ($aktuell !== '' ? ' aria-current="' . $aktuell . '" style="color:#fff;outline-color:#fff;font-weight:700;text-decoration-thickness:2px"' : ' style="color:#fff;outline-color:#fff"')
                . '>' . e($text) . '</a>';
        }
        $html .= '<span style="border-left:2px solid #888;padding-left:.7em">'
            . ($gruppe !== '' ? e($gruppe) . ":\u{a0}" : '') . implode("\u{a0}· ", $teile) . '</span>';
    }
    if ($teil !== null) {
        [$andere] = array_values(array_diff(array_keys(DEMO_TEILE), [$teil]));
        $html .= '<span style="margin-left:auto;font-size:.85em"><a href="' . DEMO_TEILE[$andere][1] . '" style="color:#fff;outline-color:#fff">'
            . e('Zur ' . DEMO_TEILE[$andere][0] . ' →') . '</a></span>';
    }
    return $html . '</nav>';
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
    // Reste eines abgebrochenen Laufs.
    foreach (glob($demo . '/.bild-*') ?: [] as $rest) {
        unlink($rest);
    }
    $geaendert = 0;
    foreach (DEMO_BILDER as $name => [$seite, $breite, $hoehe, $dichte]) {
        $datei = $temp . '/' . $name;
        // Fotografiert wird eine Kopie der Seite ohne Leiste und ohne Demo-Kästen (demoBildQuelle).
        // Sie liegt neben der Seite, damit app.css und das Logo gleich gefunden werden, und geht gleich wieder weg.
        $kopie = $demo . '/.bild-' . $seite;
        file_put_contents($kopie, demoBildQuelle((string) file_get_contents($demo . '/' . $seite)));
        try {
            demoFoto($chrome, $temp, $breite, $hoehe, $dichte, $datei, 'file://' . $kopie);
        } finally {
            if (is_file($kopie)) {
                unlink($kopie);
            }
        }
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

/** Ein Bildschirmfoto der Adresse mit dem Browser ohne Fenster nach $datei. */
function demoFoto(string $chrome, string $temp, int $breite, int $hoehe, int $dichte, string $datei, string $adresse): void
{
    $befehl = [
        $chrome, '--headless', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
        '--lang=de-DE', '--disable-extensions', '--disable-background-networking', '--disable-component-update', '--disable-sync',
        '--user-data-dir=' . $temp . '/browser',
        '--window-size=' . $breite . ',' . $hoehe, '--force-device-scale-factor=' . $dichte,
        '--screenshot=' . $datei, $adresse,
    ];
    $lauf = proc_open($befehl, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
    if (!is_resource($lauf)) {
        fwrite(STDERR, "Der Browser ließ sich nicht starten.\n");
        return;
    }
    fclose($rohre[0]);
    stream_get_contents($rohre[1]);
    stream_get_contents($rohre[2]);
    fclose($rohre[1]);
    fclose($rohre[2]);
    proc_close($lauf);
}
