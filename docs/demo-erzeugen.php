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
//    leitung-tag.html). Jede Startseite bietet oben die Rundgänge ihrer Demo und
//    „Frei ansehen“, darunter den Weg zur anderen Demo.
// 4. Drei Rundgänge nach Rolle (rundgang-eltern-1.html, rundgang-leitung-1.html,
//    rundgang-technik-1.html und folgende): je eine eigene, frische
//    Wegwerf-Datenbank, der Ablauf mit den Methoden der App (auslösen, Platz
//    abgeben, freien Platz nehmen, …), nach jedem Schritt die Seite aus Ansicht;
//    siehe demoRundgaenge. Die alten Seiten rundgang-1.html bis rundgang-6.html
//    leiten auf den Rundgang Leitung weiter.
// 5. Mit einem Browser ohne Fenster, der schon auf dem Rechner ist (zuerst
//    chrome-headless-shell, sonst Chrome oder Chromium; einen anderen nennt
//    NB_CHROME), Bildschirmfotos der festen
//    Dateien (file://) nach docs/bilder/: zuerst Handy, dann Rechner. Fotografiert
//    wird je eine Kopie der Seite ohne Leiste, ohne Kasten der Startseite und ohne Kästen
//    der Rundgänge (docs/demo-bild.php), damit die Bilder die App zeigen, wie sie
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
/** Ntfy im Rundgang: eine Adresse aus dem Bereich für Beispiele; gesendet wird nie. */
const DEMO_NTFY = 'https://ntfy.example';
/** Die Rundgänge nach Rolle, in dieser Reihenfolge (am Ende führt jeder zum nächsten): Kürzel => Titel. */
const DEMO_RUNDGAENGE = ['eltern' => 'Eltern', 'leitung' => 'Leitung', 'technik' => 'Technik'];
/** So viele Plätze für U3 in den Rundgängen. */
const DEMO_RUNDGANG_PLAETZE = 8;
/** Die Seiten des früheren Rundgangs „Von Grün zu Rot“ (rundgang-1.html bis rundgang-6.html): heute Weiterleitungen. */
const DEMO_RUNDGANG_ALT = 6;
/** Kasten des Rundgangs und der Startseite: gut lesbar, auch am Handy. */
const DEMO_KASTEN_STIL = 'background:#fff4c2;color:#222;border-bottom:2px solid #222;padding:.8em 1em;font:16px/1.45 system-ui,sans-serif';
const DEMO_LINK_STIL = 'display:inline-block;padding:.45em .9em;border:2px solid #222;border-radius:.4em;font-weight:700;text-decoration:none;';
/**
 * Hervorhebung im Rundgang (ohne Skript): eine graue Fläche über der ganzen Seite (sie fängt keine Klicks), darüber
 * der Kasten des Schritts, eingeblendet wie eine Karte, und das Ziel des Schritts (der Knopf, auf den man tippen
 * soll) mit gelbem Rand. Jeder Link auf einen Schritt endet auf #hier (demoSchrittLink): der Browser scrollt das
 * Ziel (id="hier") nach oben, mit einem Viertel des Bildes darüber (scroll-margin-top); bei einem Schritt ohne
 * Ziel seinen Abschnitt (DEMO_STELLE_STIL). Der Kasten steht am Ende der Seite und bleibt beim Scrollen am unteren
 * Rand stehen (sticky): so verdeckt er nie das Ziel, auch nicht ganz unten auf der Seite, denn dort nimmt er seinen
 * eigenen Platz ein. Ist er am Handy zu hoch, scrollt er in sich (max-height).
 */
const DEMO_DUNKEL = '<div class="demo-dunkel" aria-hidden="true" style="position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1000;pointer-events:none"></div>';
const DEMO_RUNDGANG_STIL = 'position:sticky;bottom:.6em;z-index:1002;margin:.6em;max-height:60vh;overflow:auto;border:2px solid #222;border-radius:.6em;box-shadow:0 .3em 1.2em rgba(0,0,0,.45);';
const DEMO_ZIEL_STIL = 'position:relative;z-index:1001;box-shadow:0 0 0 4px #fff4c2,0 0 0 7px #222;scroll-margin-top:25vh';
/** Der Abschnitt eines Schritts ohne Ziel: der Browser scrollt ihn mit etwas Abstand nach oben. */
const DEMO_STELLE_STIL = 'scroll-margin-top:1em';

/**
 * Die zwei Demos: Kürzel => [Titel, Startseite]. Die Eltern bekommen ihre eigene
 * (ein Link, den man den Eltern geben kann), Leitung und Technik die andere.
 */
const DEMO_TEILE = [
    'eltern' => ['Demo für Eltern', 'index.html'],
    'leitung' => ['Demo für Leitung und Technik', 'leitung-tag.html'],
];

/**
 * Die Leiste oben auf jeder Seite der Demo, je Demo: Gruppen [Name oder '', [Text => Datei]].
 * Gruppen ohne Namen sind eine einzelne Seite. Am Ende steht ein kleiner Link zur anderen Demo.
 */
const DEMO_LEISTE = [
    'eltern' => [
        ['Rundgang', ['Eltern' => 'rundgang-eltern-1.html']],
        ['Eltern', ['Rot' => 'index.html', 'Gelb' => 'tag-2026-12-10.html', 'Grün' => 'tag-2026-12-11.html']],
    ],
    'leitung' => [
        ['Rundgang', ['Leitung' => 'rundgang-leitung-1.html', 'Technik' => 'rundgang-technik-1.html']],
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
    // Auch das Aufräumen beim Schließen nimmt die feste Uhr, nicht die echte.
    $nb->schliessen($jetzt, $jetzt->getTimestamp());

    // Die Links für die Eltern: wie in der App angelegt, dann durch feste ersetzt.
    demoElternLinks($pdo, $nb, [$heute, nb_tag_weiter($heute, 1)], $jetzt);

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
    $seiten['technik.html'] = demoTechnikSeite($ansicht, $nb);
    $seiten['datenschutz.html'] = $ansicht->datenschutz();
    $seiten['impressum.html'] = $ansicht->impressum();

    $fertig = [];
    foreach ($seiten as $name => $html) {
        $fertig[$name] = demoUmbauen($html, $tage, $heute, $name);
    }
    // Die zwei Startseiten (Eltern, Leitung und Technik): oben die Rundgänge ihrer Demo, als zweiter Weg „Frei ansehen“
    // (diese Seite und die Leiste), darunter der Weg zur anderen Demo.
    foreach (DEMO_TEILE as $teil => [, $start]) {
        $fertig[$start] = demoEinfuegen(demoEinfuegen($fertig[$start], '</nav>', demoStartKasten($teil)), '<main', ' id="frei"', '<main');
    }

    // 4. Die Rundgänge, je in einer eigenen, frischen Datenbank (siehe demoRundgaenge).
    return $fertig + demoRundgaenge($temp, $tage, $heute);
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

/**
 * Die drei Rundgänge nach Rolle (DEMO_RUNDGAENGE): je eine eigene, frische
 * Datenbank mit denselben Beispiel-Kindern und derselben festen Uhr. Der Ablauf
 * läuft Schritt für Schritt mit den Methoden der App (ausloesen, schritt, …),
 * und nach jedem Schritt hält Ansicht die Seite fest. Dateien
 * rundgang-<kürzel>-<n>.html; dazu die alten Seiten rundgang-1.html bis
 * rundgang-6.html als Weiterleitung auf den Rundgang Leitung.
 *
 * @param array<int,string> $tage die Tage der übrigen Demo (für die Links)
 * @return array<string,string> Dateiname => HTML
 */
function demoRundgaenge(string $temp, array $tage, string $heute): array
{
    $fertig = [];
    foreach (array_keys(DEMO_RUNDGAENGE) as $kuerzel) {
        $bauen = 'demoRundgang' . ucfirst($kuerzel);
        $fertig += demoRundgangFertig($kuerzel, $bauen($temp . '/rundgang-' . $kuerzel, $heute), $tage, $heute);
    }
    for ($n = 1; $n <= DEMO_RUNDGANG_ALT; $n++) {
        $fertig['rundgang-' . $n . '.html'] = demoWeiterleitung(demoSchrittLink('leitung', 1), 'Rundgang Leitung');
    }
    return $fertig;
}

/**
 * Die frische Datenbank eines Rundgangs: wer zuerst kommt, bekommt einen freien
 * Platz (Entscheidung 163); Ntfy und Mail sind eingerichtet und an, gesendet
 * wird nie (die Sender tun nichts).
 *
 * @return array{0:PDO,1:Notbetreuung,2:Closure,3:Closure} PDO, App, Uhr (Uhrzeit am Tag $heute), Ansicht zu einer Uhrzeit
 */
function demoRundgangDatenbank(string $ordner, string $heute): array
{
    [$pdo, $nb] = demoDatenbank($ordner);
    $uhr = static fn (string $zeit): DateTimeImmutable => DateTimeImmutable::createFromFormat('!Y-m-d H:i', $heute . ' ' . $zeit, nb_zeitzone());
    $ansicht = static fn (string $zeit): Ansicht => new Ansicht($nb, $uhr($zeit), str_repeat('0', 64));
    $nb->setzeVergabe('sofort', 60);
    $nb->setzeNtfySender(static function (): void {
    });
    $nb->setzeNtfyServer(DEMO_NTFY, 'kita-beispiel', '', false, $uhr('06:00'));
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, $uhr('06:00'));
    $nb->setzeMailSender(static function (): void {
    });
    $nb->setzeAdresse(DEMO_ADRESSE);
    $nb->setzeMailServer('smtp.example.org', '587', 'starttls', 'leitung@example.org', '', false, $uhr('06:00'));
    $nb->setzeMailLeitung('Kita Beispiel', 'leitung@example.org', 'eltern@example.org', 'team@example.org', Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, $uhr('06:00'));
    return [$pdo, $nb, $uhr, $ansicht];
}

/** Die Tage mit Rot oder Gelb ab heute (die Leiste der Tage auf der Eltern-Seite). @return array<int,string> */
function demoDaten(Notbetreuung $nb, string $heute): array
{
    $daten = array_values(array_unique(array_merge($nb->datenAb($heute), $nb->gelbDatenAb($heute))));
    sort($daten);
    return $daten;
}

/**
 * Rundgang Eltern: die Sicht einer Familie. Gelb am Morgen, um 7 Uhr Rot
 * (U3 heute und am Mittwoch, damit es einen Platz zum Tauschen gibt), Platz
 * abgeben, eine andere Familie nimmt ihn, zum Schluss die Mitteilung aufs Handy.
 *
 * Ein Schritt: html (Seite aus Ansicht), text (Satz im Kasten), auf (Klappen,
 * die offen stehen), knopf und ab (der Knopf, der weiterführt, gesucht nach ab;
 * er ist das Ziel, das hell bleibt), ziel (ein anderes Ziel als der Knopf: sein
 * Tag bis „>“), stelle (nur ohne Ziel: der Abschnitt, zu dem der Schritt scrollt,
 * siehe demoStelle).
 *
 * @return array<int,array<string,mixed>>
 */
function demoRundgangEltern(string $ordner, string $heute): array
{
    [, $nb, $uhr, $ansicht] = demoRundgangDatenbank($ordner, $heute);
    $schritte = [];

    // 1. Gelb: die Leitung warnt vor. Die Seite erklärt die Farben.
    $nb->setzeGelb($heute, true, 'Mehrere Kolleginnen und Kollegen sind krank. Um 7 Uhr wissen wir mehr.', $heute);
    $schritte[] = [
        'html' => $ansicht('06:45')->eltern('/', $heute, $heute, demoDaten($nb, $heute), [], null),
        'stelle' => '<section class="karte ampel',
        'text' => 'Das ist deine Seite. Grün heißt: alles normal. Gelb wie heute heißt: es kann eine Notbetreuung geben, du musst noch nichts tun. Rot heißt: Notbetreuung, schau nach deinem Kind.',
    ];

    // 2. Rot: die Leitung löst aus. Die Familie mit Platz öffnet ihre Seite.
    $tagId = $nb->ausloesen($heute, 'U3', DEMO_RUNDGANG_PLAETZE, $uhr('07:00'));
    $nb->ausloesen(nb_tag_weiter($heute, 2), 'U3', DEMO_RUNDGANG_PLAETZE, $uhr('07:00'));
    $tag = (array) $nb->tagNachId($tagId);
    $mitPlatz = demoKinder($nb, $tag, ['sicher']);
    $ohnePlatz = demoKinder($nb, $tag, ['ohne']);
    // Ein Kind mit Platz, das auch tauschen kann (sonst fehlt „Platz tauschen …“, und das Skript bricht ab).
    $abgeben = $mitPlatz[0];
    foreach ($mitPlatz as $id) {
        if (count($nb->tauschZiele($tag, $id)) > 0) {
            $abgeben = $id;
            break;
        }
    }
    $nehmen = $ohnePlatz[0];
    $a = e(nb_kindname((array) $nb->kind($abgeben)));
    $b = e(nb_kindname((array) $nb->kind($nehmen)));
    $daten = demoDaten($nb, $heute);
    $seite = $ansicht('07:05')->eltern('/', $heute, $heute, $daten, [$abgeben], null);
    $schritte[] = [
        'html' => $seite,
        'stelle' => '<section class="karte mein"',
        'text' => 'Um 7 Uhr löst die Leitung aus. Du bekommst eine Mitteilung aufs Handy oder eine Mail, der Link darin öffnet diese Seite. Rot, und ' . $a . ' hat einen Platz.',
    ];

    // 3. Den Platz abgeben, weitergeben oder tauschen: alles bei „Mein Kind“.
    $schritte[] = [
        'html' => $seite,
        'auf' => ['Platz direkt weitergeben an …', 'Platz tauschen …'],
        'knopf' => '<button type="submit" class="knopf zweit">Platz abgeben</button>',
        'ab' => 'name="aktion" value="abgabe"',
        'text' => 'Braucht ihr den Platz nicht? Gib ihn ab, gib ihn direkt an ein anderes Kind weiter oder tausch ihn gegen einen Platz an einem anderen roten Tag. Tipp auf <strong>Platz abgeben</strong>.',
    ];

    // 4. Eine Familie ohne Platz: ein Platz ist frei geworden.
    $nb->schritt($tagId, $abgeben, 'abgabe', 'eltern', $uhr('07:10'), DEMO_IP[0]);
    $schritte[] = [
        'html' => $ansicht('07:14')->eltern('/', $heute, $heute, $daten, [$nehmen], null),
        'knopf' => '<button type="submit" class="knopf">Freien Platz nehmen</button>',
        'ab' => 'name="aktion" value="notplatz"',
        'text' => 'Jetzt bist du bei der Familie von ' . $b . '. ' . $b . ' hat keinen Platz, aber gerade ist einer frei geworden. Tipp auf <strong>Freien Platz nehmen</strong>.',
    ];

    // 5. Platz genommen (Meldung der App); unten die Mitteilung aufs Handy, darüber die Fragen und Antworten.
    $nb->schritt($tagId, $nehmen, 'notplatz', 'eltern', $uhr('07:15'), DEMO_IP[1]);
    $schritte[] = [
        'html' => $ansicht('07:15')->eltern('/', $heute, $heute, $daten, [$nehmen], ['art' => 'ok', 'text' => 'Der Platz ist belegt.']),
        'stelle' => '<section class="karte ntfy-anleitung"',
        'auf' => ['<h2>Mitteilung aufs Handy bei Rot</h2>'],
        'text' => $b . ' hat den Platz. Damit du Rot nicht verpasst: ganz unten steht, wie die Mitteilung aufs Handy kommt. Darüber findest du „So geht’s“ mit allen Schritten zum Nachlesen und die Fragen und Antworten.',
    ];
    return $schritte;
}

/**
 * Rundgang Leitung: Kinder, Abwesend, Gelb, Auslösen (der Kern: von Grün zu
 * Rot), was die Eltern danach tun, Plätze ändern, Rot aufheben, den Tag
 * sperren, zum Schluss die Einstellungen.
 *
 * @return array<int,array<string,mixed>> siehe demoRundgangEltern
 */
function demoRundgangLeitung(string $ordner, string $heute): array
{
    [$pdo, $nb, $uhr, $ansicht] = demoRundgangDatenbank($ordner, $heute);
    demoElternLinks($pdo, $nb, [$heute, nb_tag_weiter($heute, 1)], $uhr('06:00'));
    $nb->teamLinkNeu($uhr('06:00'));
    $nb->setze('team_link', DEMO_TEAM_LINK);
    $schritte = [];

    // 1. Kinder: einzeln aufnehmen oder die Liste importieren.
    $schritte[] = [
        'html' => $ansicht('06:30')->adminKinder(null),
        'auf' => ['Kinderliste importieren'],
        'knopf' => '<button type="submit" class="knopf">Importieren</button>',
        'ab' => '<summary>Kinderliste importieren',
        'text' => 'Du bist die Leitung. Zuerst kommen die Kinder in die App: einzeln bei „Neues Kind“ oder als ganze Liste. Hier sind schon '
            . count($nb->kinder()) . ' Beispiel-Kinder drin. Tipp auf <strong>Importieren</strong>.',
    ];

    // 2. Abwesend: ein Kind aus U3 ist heute krank.
    $krank = 0;
    foreach ($nb->kinder() as $kind) {
        if ((string) $kind['bereich'] === 'U3') {
            $krank = (int) $kind['id'];
            break;
        }
    }
    $k = e(nb_kindname((array) $nb->kind($krank)));
    $html = demoEinfuegen($ansicht('06:40')->adminKalender($heute, null), '<option value="' . $krank . '"', ' selected', 'name="kind_id"');
    $schritte[] = [
        'html' => $html,
        'auf' => ['Abwesenheit von Hand eintragen'],
        'knopf' => '<button type="submit" class="knopf">Eintragen</button>',
        'ab' => '<summary>Abwesenheit von Hand eintragen',
        'text' => $k . ' ist heute krank. Trag das Kind als abwesend ein, in der Tabelle oder hier von Hand. Beim Auslösen wird es übersprungen '
            . 'und behält seinen Anspruch. Tipp auf <strong>Eintragen</strong>.',
    ];
    $nb->abwesenheitAnlegen($krank, $heute, $heute, 'abwesend');

    // 3. Gelb: es wird knapp. Der Hinweis für die Eltern steht schon im Feld.
    $hinweis = 'Mehrere Kolleginnen und Kollegen sind krank. Um 7 Uhr wissen wir mehr.';
    $html = demoEinfuegen($ansicht('06:45')->adminTag($heute, $heute, null, DEMO_ADRESSE), 'name="hinweis" maxlength="200" value=""', 'name="hinweis" maxlength="200" value="' . e($hinweis) . '"', '', true);
    $schritte[] = [
        'html' => $html,
        'knopf' => '<button type="submit" class="knopf zweit">Ampel auf Gelb schalten</button>',
        'text' => 'Kolleginnen fallen aus, es wird knapp. Schalte den Tag auf Gelb: Die Eltern sehen dann, dass es eine Notbetreuung geben kann. Tipp auf <strong>Ampel auf Gelb schalten</strong>. '
            . 'Die Schritte für jeden Tag stehen auch oben auf dieser Seite unter „So geht’s“.',
    ];
    $nb->setzeGelb($heute, true, $hinweis, $heute);

    // 4. Auslösen: das Formular für U3 ist ausgefüllt, im Fenster steht schon „rot“.
    $html = $ansicht('07:00')->adminTag($heute, $heute, ['art' => 'ok', 'text' => 'Die Ampel steht für die Eltern auf Gelb.'], DEMO_ADRESSE, false, ['bereich' => 'U3', 'plaetze' => (string) DEMO_RUNDGANG_PLAETZE]);
    $html = demoEinfuegen($html, 'name="bestaetigung"', ' value="rot"', 'id="ausloesen-U3"');
    $schritte[] = [
        'html' => $html,
        'knopf' => '<button type="submit" class="knopf warn">Auslösen</button>',
        'ab' => 'id="ausloesen-U3"',
        // „Auslösen“ steht im Fenster, das sich erst öffnet (es liegt dann über allem): hell bleibt zuerst „U3 auslösen“.
        'ziel' => '<button type="button" class="knopf" popovertarget="ausloesen-U3">',
        'text' => 'Um 7 Uhr ist klar: es reicht nicht. Du löst für U3 die Notbetreuung aus, ' . DEMO_RUNDGANG_PLAETZE
            . ' Plätze. Tipp bei U3 auf <strong>U3 auslösen</strong>, dann auf <strong>Auslösen</strong>.',
    ];

    // 5. Ausgelöst: die Plätze sind vergeben, Ntfy und Mail sind raus (Satz wie in Web nach dem Auslösen).
    $tagId = $nb->ausloesen($heute, 'U3', DEMO_RUNDGANG_PLAETZE, $uhr('07:01'));
    $mail = $nb->mailStandAm($heute);
    if ($mail === null) {
        fwrite(STDERR, "Demo: im Rundgang Leitung ging beim Auslösen keine Mail raus.\n");
        exit(1);
    }
    $schritte[] = [
        'html' => $ansicht('07:01')->adminTag($heute, $heute, ['art' => 'ok', 'text' => 'U3 ist ausgelöst. Die sicheren Plätze sind vergeben. Die Mitteilung über Ntfy ist gesendet. '
            . Ansicht::mailStandSatz($mail, $uhr('07:01'))], DEMO_ADRESSE),
        'stelle' => '<section class="karte bereich"',
        'text' => 'Die Ampel ist rot. Die App hat die Plätze sofort vergeben: vorn ist, wer bisher am seltensten einen Platz hatte, bei Gleichstand entscheidet das Los. '
            . 'Die Eltern bekommen eine Mitteilung über Ntfy und eine Mail. Die Demo sendet nichts.',
    ];

    // 6. Die Eltern sind dran: abgeben, nehmen, weitergeben. Die Leitung sieht es in Liste und Verlauf.
    $tag = (array) $nb->tagNachId($tagId);
    $mitPlatz = demoKinder($nb, $tag, ['sicher']);
    $ohnePlatz = demoKinder($nb, $tag, ['ohne']);
    $nb->schritt($tagId, $mitPlatz[0], 'abgabe', 'eltern', $uhr('07:10'), DEMO_IP[0]);
    $nb->schritt($tagId, $ohnePlatz[0], 'notplatz', 'eltern', $uhr('07:15'), DEMO_IP[1]);
    $nb->weitergeben($tagId, $mitPlatz[1], $ohnePlatz[1], 'eltern', $uhr('07:20'), DEMO_IP[2]);
    $schritte[] = [
        'html' => $ansicht('07:30')->adminTag($heute, $heute, null, DEMO_ADRESSE),
        'stelle' => '<h2>Verlauf</h2>',
        'text' => 'Jetzt sind die Eltern dran: Plätze abgeben, freie nehmen oder direkt weitergeben. Du siehst alles in der Liste bei U3 und hier im Verlauf.',
    ];

    // 7. Plätze ändern, Rot aufheben; am Ende des Tages sperren und zählen.
    $schritte[] = [
        'html' => $ansicht('16:30')->adminTag($heute, $heute, null, DEMO_ADRESSE),
        'auf' => ['Rot aufheben'],
        'knopf' => '<button type="submit" class="knopf">Tag sperren und zählen</button>',
        'ab' => '<section class="karte bereich"',
        'text' => 'Kommen Kolleginnen zurück, änderst du hier die Zahl der Plätze, oder du hebst Rot ganz auf. Am Ende des Tages tippst du auf <strong>Tag sperren und zählen</strong>: '
            . 'Dann ändern die Eltern nichts mehr, und wer einen Platz hatte, steht beim nächsten Mal weiter hinten.',
    ];

    // 8. Die Einstellungen: Aushang, Vergabe, Eltern-Passwort, Team-Link.
    $nb->sperren($tagId, $uhr('16:30'));
    $schritte[] = [
        'html' => $ansicht('16:35')->adminEinstellungen('/admin/eltern', null, DEMO_ADRESSE),
        'stelle' => '<h2>Aushang</h2>',
        'text' => 'In den Einstellungen druckst du den Aushang für die Eltern. Weiter unten legst du fest, wie freie Plätze vergeben werden, '
            . 'ob die Eltern ein Passwort brauchen und welchen Link das Team bekommt.',
    ];
    return $schritte;
}

/**
 * Rundgang Technik: alles auf der Seite „Technik“, je Schritt ein Abschnitt.
 *
 * @return array<int,array<string,mixed>> siehe demoRundgangEltern
 */
function demoRundgangTechnik(string $ordner, string $heute): array
{
    [, $nb, , $ansicht] = demoRundgangDatenbank($ordner, $heute);
    $html = demoTechnikSeite($ansicht('06:00'), $nb);
    return [
        [
            'html' => $html,
            'stelle' => '<section class="so-gehts"',
            'auf' => ['<h2>' . e(Ansicht::SO_GEHTS) . '</h2>'],
            'text' => 'Du kümmerst dich um die Technik. Oben steht „So geht’s“: Einrichten in 5 Schritten. Darunter steht die Adresse der App. Die Eltern öffnen sie mit dem Link des Tages, den die Leitung weitergibt.',
        ],
        [
            'html' => $html,
            'knopf' => '<button type="submit" class="knopf zweit">Probe senden</button>',
            'ab' => '<h2>Ntfy</h2>',
            'text' => 'Bei Rot gehen eine Mitteilung über Ntfy und eine Mail raus. Trag hier den Ntfy-Server ein und darunter den Mail-Server (SMTP). Tipp auf <strong>Probe senden</strong>.',
        ],
        [
            'html' => $html,
            'knopf' => '<button type="submit" class="knopf">Farben speichern</button>',
            'ab' => '<h2>Farben</h2>',
            'text' => 'Mit Logo und Farben sieht die App aus wie eure Kita. Lade das Logo hoch und wähl darunter die Farben. Tipp auf <strong>Farben speichern</strong>.',
        ],
        [
            'html' => $html,
            'stelle' => '<h2>Datensicherung herunterladen</h2>',
            'text' => 'Lade ab und zu eine Datensicherung herunter. Hat die Leitung ihr Passwort vergessen, setzt du es oben bei „Passwort der Leitung neu setzen“ neu.',
        ],
    ];
}

/** Die Seite „Technik“ mit festem Stand (feste PHP-Version, keine Fehler). */
function demoTechnikSeite(Ansicht $ansicht, Notbetreuung $nb): string
{
    return $ansicht->technik([
        'version' => NB_VERSION,
        'eingespielt' => '',
        'datenbank_stand' => $nb->datenbankStand(),
        'php' => DEMO_PHP,
        'groesse' => 0,
        'geschlossen' => $nb->zuletztGeschlossen(),
        'fehler' => [],
    ], DEMO_ADRESSE . '/', null);
}

/**
 * Die Schritte eines Rundgangs als feste Seiten: der Kasten (am Ende, er bleibt
 * unten stehen), die Seite dahinter abgedunkelt (DEMO_DUNKEL), die Klappen des
 * Schritts offen, und nur der Knopf des Schritts wird ein Link auf den
 * nächsten Schritt; er ist das Ziel und bleibt hell. Das Ziel trägt id="hier":
 * dorthin scrollt der Browser, weil jeder Link auf einen Schritt auf #hier endet.
 * Ein Schritt ohne Knopf hat kein Ziel: nur Kasten und Abdunkelung, id="hier"
 * sitzt an seinem Abschnitt (stelle). Alle anderen Formulare bleiben ohne
 * Wirkung wie in der übrigen Demo.
 *
 * @param array<int,array<string,mixed>> $schritte
 * @param array<int,string> $tage
 * @return array<string,string> Dateiname => HTML
 */
function demoRundgangFertig(string $kuerzel, array $schritte, array $tage, string $heute): array
{
    $anzahl = count($schritte);
    $fertig = [];
    foreach (array_values($schritte) as $i => $s) {
        $n = $i + 1;
        $name = demoRundgangDatei($kuerzel, $n);
        $html = demoUmbauen((string) $s['html'], $tage, $heute, $name);
        $html = demoEinfuegen($html, '</body>', demoRundgangKasten($kuerzel, $n, $anzahl, (string) $s['text']) . DEMO_DUNKEL . '</body>', '', true);
        foreach ($s['auf'] ?? [] as $klappe) {
            $html = demoAufklappen($html, (string) $klappe);
        }
        $knopf = (string) ($s['knopf'] ?? '');
        $ziel = (string) ($s['ziel'] ?? '');
        if (($knopf === '' && $ziel === '') !== isset($s['stelle'])) {
            fwrite(STDERR, 'Demo: Schritt ' . $n . ' des Rundgangs ' . $kuerzel . " braucht entweder ein Ziel (knopf, ziel) oder eine Stelle.\n");
            exit(1);
        }
        if (isset($s['stelle'])) {
            $html = demoStelle($html, (string) $s['stelle']);
        }
        if ($knopf !== '') {
            if ($n === $anzahl) {
                fwrite(STDERR, 'Demo: der letzte Schritt des Rundgangs ' . $kuerzel . " hat keinen nächsten Schritt für seinen Knopf.\n");
                exit(1);
            }
            // Nur dieser eine Knopf führt weiter, als Link im Aussehen des Knopfs; er ist das Ziel des Schritts und bleibt hell.
            preg_match('/class="([^"]*)"/', $knopf, $k);
            $link = '<a class="' . $k[1] . '" href="' . demoSchrittLink($kuerzel, $n + 1) . '"' . ($ziel === '' ? demoZielAttribute() : '') . '>' . strip_tags($knopf) . '</a>';
            $html = demoEinfuegen($html, $knopf, $link, (string) ($s['ab'] ?? ''), true);
        }
        if ($ziel !== '') {
            // Ein anderes Ziel als der Knopf (ein Tag, das mit „>“ endet): es bleibt hell.
            $html = demoEinfuegen($html, $ziel, substr($ziel, 0, -1) . demoZielAttribute() . '>', '', true);
        }
        $fertig[$name] = $html;
    }
    return $fertig;
}

/** Die Hervorhebung des Ziels eines Schritts (bleibt hell über der Abdunkelung); dorthin scrollt der Browser (id="hier"). */
function demoZielAttribute(): string
{
    return ' id="hier" data-demo-ziel style="' . DEMO_ZIEL_STIL . '"';
}

function demoRundgangDatei(string $kuerzel, int $n): string
{
    return 'rundgang-' . $kuerzel . '-' . $n . '.html';
}

/** Ein Link auf einen Schritt: auf #hier, damit der Browser gleich zum Ziel des Schritts scrollt. */
function demoSchrittLink(string $kuerzel, int $n): string
{
    return demoRundgangDatei($kuerzel, $n) . '#hier';
}

/** Der Rundgang nach $kuerzel in DEMO_RUNDGAENGE, nur in derselben Demo; null nach dem letzten. */
function demoNaechsterRundgang(string $kuerzel): ?string
{
    $alle = array_keys(DEMO_RUNDGAENGE);
    $i = array_search($kuerzel, $alle, true);
    $naechster = $i !== false && isset($alle[$i + 1]) ? $alle[$i + 1] : null;
    return $naechster !== null && demoTeil(demoRundgangDatei($naechster, 1)) === demoTeil(demoRundgangDatei($kuerzel, 1)) ? $naechster : null;
}

/**
 * Zu welcher Demo die Seite $name gehört (Kürzel aus DEMO_TEILE): die Demo, deren
 * Leiste sie nennt; eine Tagesseite wie die Seite des Tages, ein Schritt eines
 * Rundgangs wie sein erster Schritt. null für Seiten beider Demos (Datenschutz, Impressum).
 */
function demoTeil(string $name): ?string
{
    if (preg_match('/^rundgang-([a-z]+)-\\d+\\.html$/', $name, $r) === 1) {
        $name = demoRundgangDatei($r[1], 1);
    } elseif (strpos($name, 'leitung-tag-') === 0) {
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
 * Der Kasten auf jeder Seite eines Rundgangs (er bleibt unten stehen): „Rundgang
 * Eltern · Schritt n von m“, der Satz des Schritts mit „Zur Stelle“ (zurück zum
 * Ziel, wenn man weggescrollt hat), „Zurück“ und „Weiter“. Vor Schritt 1 kommt die Startseite seiner Demo; nach dem
 * letzten Schritt „Zum nächsten Rundgang“ (nur in derselben Demo: Leitung, dann Technik) und
 * „Jetzt frei herumklicken“ (auf der Startseite seiner Demo).
 */
function demoRundgangKasten(string $kuerzel, int $n, int $anzahl, string $text): string
{
    $weiss = DEMO_LINK_STIL . 'background:#fff;color:#222';
    $schwarz = DEMO_LINK_STIL . 'background:#222;color:#fff';
    $start = DEMO_TEILE[(string) demoTeil(demoRundgangDatei($kuerzel, 1))][1];
    $zurueck = $n === 1 ? [$start, '← Zum Start'] : [demoSchrittLink($kuerzel, $n - 1), '← Zurück'];
    $links = '<a href="' . $zurueck[0] . '" rel="prev" style="' . $weiss . '">' . e($zurueck[1]) . '</a>';
    $naechster = demoNaechsterRundgang($kuerzel);
    if ($n < $anzahl) {
        $links .= '<a href="' . demoSchrittLink($kuerzel, $n + 1) . '" rel="next" style="' . $schwarz . '">Weiter →</a>';
    } elseif ($naechster !== null) {
        $links .= '<a href="' . demoSchrittLink($naechster, 1) . '" rel="next" style="' . $schwarz . '">' . e('Zum nächsten Rundgang: ' . DEMO_RUNDGAENGE[$naechster] . ' →') . '</a>'
            . '<a href="' . $start . '#frei" style="' . $weiss . '">Jetzt frei herumklicken</a>';
    } else {
        $links .= '<a href="' . $start . '#frei" rel="next" style="' . $schwarz . '">Jetzt frei herumklicken →</a>';
    }
    return '<section class="demo-rundgang" aria-label="Rundgang ' . e(DEMO_RUNDGAENGE[$kuerzel]) . '" style="' . DEMO_RUNDGANG_STIL . DEMO_KASTEN_STIL . '">'
        . '<div style="max-width:40em;margin:0 auto">'
        . '<p style="margin:0 0 .3em;font-weight:700">Rundgang ' . e(DEMO_RUNDGAENGE[$kuerzel]) . ' · Schritt ' . $n . ' von ' . $anzahl . '</p>'
        . '<p style="margin:0 0 .7em">' . $text . ' <a href="#hier" style="color:#222;white-space:nowrap">Zur Stelle</a></p>'
        . '<p style="margin:0;display:flex;flex-wrap:wrap;gap:.6em">' . $links . '</p></div></section>';
}

/**
 * Der Kasten oben auf der Startseite einer Demo ($teil): ein Knopf je Rundgang
 * dieser Demo, daneben „Frei ansehen“, darunter klein der Weg zur anderen Demo.
 */
function demoStartKasten(string $teil): string
{
    $knoepfe = '';
    foreach (DEMO_RUNDGAENGE as $kuerzel => $titel) {
        if (demoTeil(demoRundgangDatei($kuerzel, 1)) === $teil) {
            $knoepfe .= '<a href="' . demoSchrittLink($kuerzel, 1) . '" style="' . DEMO_LINK_STIL . 'background:#222;color:#fff">' . e('Rundgang ' . $titel) . '</a>';
        }
    }
    $knoepfe .= '<a href="#frei" style="' . DEMO_LINK_STIL . 'background:#fff;color:#222">Frei ansehen</a>';
    [$andere] = array_values(array_diff(array_keys(DEMO_TEILE), [$teil]));
    $frage = $teil === 'eltern' ? '' : ' Wer bist du?';
    $weg = $teil === 'eltern' ? 'Du bist Leitung oder kümmerst dich um die Technik?' : 'Du bist bei den Eltern?';
    return '<section class="demo-start" aria-label="So geht die Demo" style="' . DEMO_KASTEN_STIL . '">'
        . '<div style="max-width:40em;margin:0 auto">'
        . '<p style="margin:0 0 .7em"><strong>' . e(DEMO_TEILE[$teil][0]) . '.' . $frage . '</strong> Der Rundgang zeigt dir in ein bis zwei Minuten, was du in der App tust.</p>'
        . '<p style="margin:0 0 .7em;display:flex;flex-wrap:wrap;gap:.6em">' . $knoepfe . '</p>'
        . '<p style="margin:0;font-size:.9em">' . e($weg) . ' <a href="' . DEMO_TEILE[$andere][1] . '" style="color:#222">' . e('Zur ' . DEMO_TEILE[$andere][0] . ' →') . '</a></p>'
        . '</div></section>';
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
        . '<title>' . e($titel) . ' · Demo</title>' . "\n</head>\n<body>\n"
        . '<p>Den Rundgang gibt es jetzt für Eltern, Leitung und Technik. Weiter zum <a href="' . e($ziel) . '">' . e($titel) . '</a> oder zum <a href="index.html">Start der Demo</a>.</p>'
        . "\n</body>\n</html>\n";
}

/**
 * Die Stelle eines Schritts ohne Ziel: id="hier" (mit scroll-margin) an den
 * Abschnitt (<section>), in dem $marke steht (oder der mit $marke beginnt).
 * Fehlt die Stelle, bricht das Skript ab.
 */
function demoStelle(string $html, string $marke): string
{
    $stelle = strpos($html, $marke);
    $start = $stelle === false ? false : strrpos(substr($html, 0, $stelle + strlen('<section')), '<section');
    if ($start === false) {
        fwrite(STDERR, 'Demo: Stelle nicht gefunden: ' . $marke . "\n");
        exit(1);
    }
    $ende = (int) strpos($html, '>', $start);
    if (preg_match('/ (id|style)=/', substr($html, $start, $ende - $start)) === 1) {
        fwrite(STDERR, 'Demo: der Abschnitt bei ' . $marke . " hat schon eine id oder einen style.\n");
        exit(1);
    }
    // Ans Ende des Tags: so findet eine Marke wie <section class="karte bereich" den Abschnitt weiter.
    return substr_replace($html, ' id="hier" style="' . DEMO_STELLE_STIL . '"', $ende, 0);
}

/** Die Klappe (<details>) mit dieser Überschrift (<summary>) offen. Fehlt sie, bricht das Skript ab. */
function demoAufklappen(string $html, string $summary): string
{
    $stelle = strpos($html, '<summary>' . $summary);
    $start = $stelle === false ? false : strrpos(substr($html, 0, $stelle), '<details');
    if ($start === false) {
        fwrite(STDERR, 'Demo: Klappe nicht gefunden: ' . $summary . "\n");
        exit(1);
    }
    return substr_replace($html, ' open', $start + strlen('<details'), 0);
}

/**
 * $neu in $html einsetzen: hinter das erste $wo (nach $ab, wenn angegeben),
 * oder mit $ersetzen statt $wo. Fehlt die Stelle, bricht das Skript ab: dann
 * hat sich die Seite der App geändert, und der Rundgang muss mit.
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
    // Der Hinweis oben auf der Eltern-Seite zeigt in der App auf die Demo im Netz, hier auf den Rundgang daneben.
    if ($adresse === Ansicht::RUNDGANG_ELTERN) {
        return demoSchrittLink('eltern', 1);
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
 * Skripte, Formulare speichern nichts, oben der Hinweis mit den Seiten; der
 * Hinweis auf den Rundgang Eltern sichtbar (auf den Seiten der Rundgänge keiner).
 *
 * @param array<int,string> $tage
 */
function demoUmbauen(string $html, array $tage, string $heute, string $name): string
{
    $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#s', '', $html);
    $html = (string) preg_replace('#<link rel="(manifest|icon|apple-touch-icon)"[^>]*>#', '', $html);
    $html = (string) preg_replace_callback(
        '#\b(href|action|formaction)="([^"]*)"#',
        static fn (array $m): string => $m[1] . '="' . e(demoZiel(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $tage, $heute)) . '"',
        $html
    );
    $html = (string) preg_replace('#<form\b#', '<form onsubmit="return false"', $html);
    // Der Hinweis auf den Rundgang (Eltern-Seite): ohne Skript zeigt die Demo ihn gleich (✕ schließt ihn über :target),
    // auf den Seiten der Rundgänge selbst nicht.
    $html = strpos($name, 'rundgang-') === 0
        ? (string) preg_replace(DEMO_RUNDGANG_HINWEIS, '', $html)
        : str_replace('<aside class="rundgang-hinweis" id="rundgang-hinweis" hidden>', '<aside class="rundgang-hinweis" id="rundgang-hinweis">', $html);
    return (string) preg_replace('#<body([^>]*)>#', '<body$1>' . demoLeiste($name), $html, 1);
}

/**
 * Die schwarze Leiste oben: der Hinweis, dann die Gruppen der Demo, zu der die
 * Seite gehört (DEMO_LEISTE, demoTeil), jede mit einem senkrechten Strich links;
 * am Ende klein der Link zur anderen Demo. Eine Seite beider Demos (Datenschutz,
 * Impressum) nennt nur die zwei Demos. Am Handy bricht sie zwischen den Gruppen
 * und Links um, nie in einem Wort (vor „·“ und nach „Eltern:“ ein festes Leerzeichen). Die Seite $name ist fett und
 * aria-current="page"; eine Tagesseite der Leitung (leitung-tag-<datum>) zählt
 * als „Tag“, eine Seite eines Rundgangs als dessen Rolle unter „Rundgang“ (beide aria-current="true"),
 * eine andere Tagesseite der Eltern als keine.
 */
function demoLeiste(string $name): string
{
    $html = '<nav class="demo-hinweis" aria-label="Seiten der Demo" style="background:#222;color:#fff;padding:.5em 1em;'
        . 'font:14px/1.5 system-ui,sans-serif;display:flex;flex-wrap:wrap;align-items:baseline;gap:.3em 1.2em">'
        . '<strong>' . e(DEMO_HINWEIS) . '</strong>';
    $teil = demoTeil($name);
    $gruppen = $teil !== null ? DEMO_LEISTE[$teil] : [['', array_column(DEMO_TEILE, 1, 0)]];
    foreach ($gruppen as [$gruppe, $links]) {
        $teile = [];
        foreach ($links as $text => $datei) {
            $aktuell = $datei === $name ? 'page' : (($datei === 'leitung-tag.html' && strpos($name, 'leitung-tag-') === 0)
                || (preg_match('/^rundgang-([a-z]+)-\\d+\\.html$/', $name, $r) === 1 && $datei === demoRundgangDatei($r[1], 1)) ? 'true' : '');
            $teile[] = '<a href="' . e(strpos($datei, 'rundgang-') === 0 ? $datei . '#hier' : $datei) . '"'
                . ($aktuell !== '' ? ' aria-current="' . $aktuell . '" style="color:#fff;font-weight:700;text-decoration-thickness:2px"' : ' style="color:#fff"')
                . '>' . e($text) . '</a>';
        }
        $html .= '<span style="border-left:2px solid #888;padding-left:.7em">'
            . ($gruppe !== '' ? e($gruppe) . ":\u{a0}" : '') . implode("\u{a0}· ", $teile) . '</span>';
    }
    if ($teil !== null) {
        [$andere] = array_values(array_diff(array_keys(DEMO_TEILE), [$teil]));
        $html .= '<span style="margin-left:auto;font-size:.85em"><a href="' . DEMO_TEILE[$andere][1] . '" style="color:#fff">'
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
