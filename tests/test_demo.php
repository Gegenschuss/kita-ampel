<?php
// Die Demo (docs/demo/) und die Bilder von README und Handbuch (docs/bilder/), wie
// docs/demo-erzeugen.php sie erzeugt hat:
// - jede Seite öffnet sich ohne PHP und ohne Netz: kein Skript, nichts von
//   außen, jeder Link zeigt auf eine Datei der Demo (nur der Link zum Quellcode
//   unten bleibt echt), Formulare speichern nichts, oben steht „Demo, nichts
//   wird gespeichert.“ mit der Leiste zu allen Seiten;
// - nur Beispieldaten: die Kinder sind genau die aus bin/beispieldaten.php,
//   IP-Adressen nur aus den Bereichen für Dokumentation, Adressen nur aus den
//   Bereichen für Beispiele;
// - README und docs/HANDBUCH.md zeigen jedes Bild mit einem relativen Pfad, und
//   die Bilder sind zusammen höchstens 2 MB groß.
// Die Suche nach den Wörtern der echten Kita (tests/test_trennung.php) geht
// ohnehin über alle Dateien, auch über docs/.

declare(strict_types=1);

/** Der Link zum Quellcode unten auf jeder Seite: in der Demo echt, genau so. */
const DEMO_QUELLCODE_LINK = '<a href="https://github.com/Gegenschuss/kita-ampel" rel="noopener noreferrer">Quellcode auf GitHub</a>';

/**
 * Die zwei Demos: Kürzel => [Startseite, Ziele der Leiste oben in dieser Reihenfolge (das letzte: der kleine
 * Link zur anderen Demo), Text der Leiste]. Eine Seite gehört zu der Demo, deren Leiste sie nennt (Tagesseiten
 * wie ihre Seite); Datenschutz und Impressum gehören zu beiden.
 */
const DEMO_TEILE = [
    'eltern' => ['index.html', ['index.html', 'tag-2026-12-10.html', 'tag-2026-12-11.html', 'leitung-tag.html'],
        'Demo, nichts wird gespeichert. | Eltern: Rot · Gelb · Grün | Zur Demo für Leitung und Technik →'],
    'leitung' => ['leitung-tag.html', [
        'leitung-tag.html', 'leitung-kinder.html', 'leitung-kalender.html', 'leitung-einstellungen.html', 'leitung-aushang.html',
        'team.html', 'technik.html', 'index.html',
    ], 'Demo, nichts wird gespeichert. | Leitung: Tag · Kinder · Abwesend · Einstellungen · Aushang | Team | Technik | Zur Demo für Eltern →'],
];

/** Zu welcher Demo eine Seite gehört (Kürzel aus DEMO_TEILE); null = zu beiden. */
function demoTeilVon(string $name): ?string
{
    if (in_array($name, ['datenschutz.html', 'impressum.html'], true)) {
        return null;
    }
    return preg_match('/^(index|tag-.*)\\.html$/', $name) === 1 ? 'eltern' : 'leitung';
}

/**
 * Jede Seite der App für Eltern, Leitung und Team (dazu die Technik), Adresse =>
 * Datei der Demo. Kommt in der App eine Seite dazu, gehört sie hierher und in die
 * Leiste der Demo (DEMO_LEISTE in docs/demo-erzeugen.php).
 */
const DEMO_APP_SEITEN = [
    '/' => 'index.html',
    '/admin?seite=tag' => 'leitung-tag.html',
    '/admin?seite=kinder' => 'leitung-kinder.html',
    '/admin?seite=kalender' => 'leitung-kalender.html',
    '/admin?seite=einstellungen' => 'leitung-einstellungen.html',
    '/admin/aushang' => 'leitung-aushang.html',
    '/team/' => 'team.html',
    '/technik' => 'technik.html',
];

/** Adressen der App ohne eigenen Platz in der Leiste, mit dem Grund. */
const DEMO_OHNE_LEISTE = [
    '/index.php' => 'dieselbe Seite wie /',
    '/l' => 'Hinweis ohne Link, keine eigene Seite',
    '/l/' => 'der Link des Tages öffnet die Eltern-Seite (/)',
    '/admin' => 'die Leitung, Reiter einzeln in DEMO_APP_SEITEN',
    '/admin/eltern' => 'Knopf der Leitung, öffnet die Eltern-Seite (/)',
    '/datenschutz' => 'steht im Fuß jeder Seite',
    '/impressum' => 'steht im Fuß jeder Seite',
];

/**
 * Die Seiten der früheren Rundgänge (heute entfernt): Weiterleitungen ohne Leiste auf die Startseite
 * ihrer Demo, Datei => Ziel. Der allererste Rundgang (rundgang-1.html bis -6.html) und Leitung und Technik
 * führen zur Demo für Leitung und Technik, der Rundgang Eltern zur Demo für Eltern.
 */
const DEMO_WEITERLEITUNGEN = [
    'rundgang-1.html' => 'leitung-tag.html', 'rundgang-2.html' => 'leitung-tag.html', 'rundgang-3.html' => 'leitung-tag.html',
    'rundgang-4.html' => 'leitung-tag.html', 'rundgang-5.html' => 'leitung-tag.html', 'rundgang-6.html' => 'leitung-tag.html',
    'rundgang-eltern-1.html' => 'index.html', 'rundgang-eltern-2.html' => 'index.html', 'rundgang-eltern-3.html' => 'index.html',
    'rundgang-eltern-4.html' => 'index.html', 'rundgang-eltern-5.html' => 'index.html',
    'rundgang-leitung-1.html' => 'leitung-tag.html', 'rundgang-leitung-2.html' => 'leitung-tag.html', 'rundgang-leitung-3.html' => 'leitung-tag.html',
    'rundgang-leitung-4.html' => 'leitung-tag.html', 'rundgang-leitung-5.html' => 'leitung-tag.html', 'rundgang-leitung-6.html' => 'leitung-tag.html',
    'rundgang-leitung-7.html' => 'leitung-tag.html', 'rundgang-leitung-8.html' => 'leitung-tag.html',
    'rundgang-technik-1.html' => 'leitung-tag.html', 'rundgang-technik-2.html' => 'leitung-tag.html', 'rundgang-technik-3.html' => 'leitung-tag.html',
    'rundgang-technik-4.html' => 'leitung-tag.html',
];

/** Einen Ordner mit allem darin löschen (nur unter dem Temp-Ordner). */
function demoOrdnerWeg(string $ordner): void
{
    if (strpos($ordner, rtrim(sys_get_temp_dir(), '/') . '/nb-demo-test-') !== 0 || !is_dir($ordner)) {
        return;
    }
    $alles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ordner, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($alles as $eintrag) {
        $eintrag->isDir() && !$eintrag->isLink() ? rmdir($eintrag->getPathname()) : unlink($eintrag->getPathname());
    }
    rmdir($ordner);
}

/** @return array<string,string> Dateiname => Inhalt der Seiten der Demo (ohne die Weiterleitungen) */
function demoSeitenLesen(): array
{
    $seiten = [];
    foreach (glob(nb_wurzel() . '/docs/demo/*.html') ?: [] as $datei) {
        if (isset(DEMO_WEITERLEITUNGEN[basename($datei)])) {
            continue;
        }
        $seiten[basename($datei)] = (string) file_get_contents($datei);
    }
    ksort($seiten);
    return $seiten;
}

/** Die Seite ohne den Link zum Quellcode; er steht genau einmal da. */
function demoOhneQuellcode(string $html, string $name): string
{
    gleich(1, substr_count($html, DEMO_QUELLCODE_LINK), $name . ': der Link zum Quellcode genau einmal, echt');
    gleich(0, substr_count($html, 'Entwickelt von'), $name . ': kein „Entwickelt von …“');
    return str_replace(DEMO_QUELLCODE_LINK, '', $html);
}

/** Die Leiste oben einer Seite der Demo ('' = keine). */
function demoLeisteLesen(string $html): string
{
    return preg_match('#<body[^>]*><nav class="demo-hinweis"[^>]*>.*?</nav>#s', $html, $m) === 1 ? $m[0] : '';
}

/** @return array<int,string> die Namen aus bin/beispieldaten.php („Emma; K.“ als „Emma“) */
function demoBeispielNamen(): array
{
    $text = (string) file_get_contents(nb_wurzel() . '/bin/beispieldaten.php');
    preg_match_all('/^- ([^;\n]+)/mu', $text, $m);
    $namen = array_map('trim', $m[1]);
    sort($namen);
    return $namen;
}

test('Demo: jede Seite ohne Skript und ohne Netz, alle Links auf Dateien der Demo, Formulare speichern nichts, Hinweis oben', function (): void {
    $seiten = demoSeitenLesen();
    wahr(isset($seiten['index.html']), 'docs/demo/index.html');
    wahr(count($seiten) >= 8, 'Eltern, Leitung, Technik und Datenschutz');
    wahr(is_file(nb_wurzel() . '/docs/demo/app.css'), 'das CSS liegt bei der Demo');
    foreach ($seiten as $name => $html) {
        $html = demoOhneQuellcode($html, $name);
        wahr(strpos($html, '<strong>Demo, nichts wird gespeichert.</strong>') !== false, $name . ': Hinweis oben');
        gleich(0, preg_match('/<script\b/i', $html), $name . ': kein Skript');
        gleich(0, preg_match('/\bsrc="(?!data:)/i', $html), $name . ': nichts wird nachgeladen');
        gleich(substr_count($html, '<form'), substr_count($html, '<form onsubmit="return false"'), $name . ': kein Formular schickt etwas ab');
        preg_match_all('/\b(?:href|action|formaction)="([^"]*)"/', $html, $m);
        foreach ($m[1] as $ziel) {
            $ziel = html_entity_decode($ziel, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($ziel === '' || $ziel[0] === '#') {
                continue;
            }
            gleich(0, preg_match('#^([a-z]+:|//|/)#i', $ziel), $name . ': Link ' . $ziel . ' bleibt in der Demo');
            $datei = explode('#', explode('?', $ziel)[0])[0];
            wahr(is_file(nb_wurzel() . '/docs/demo/' . $datei), $name . ': Link ' . $ziel . ' zeigt auf eine Datei der Demo');
        }
        preg_match_all('/<link\b[^>]*>/i', $html, $m);
        gleich(['<link rel="stylesheet" href="app.css">'], array_values(array_unique($m[0])), $name . ': nur das eigene CSS');
    }
    foreach (DEMO_TEILE as [$start, $ziele]) {
        foreach (array_merge($ziele, ['datenschutz.html', 'impressum.html']) as $ziel) {
            wahr(strpos($seiten[$start], 'href="' . $ziel . '"') !== false, 'Von der Startseite ' . $start . ' aus erreichbar: ' . $ziel);
        }
    }
});

test('Demo: bleibt gleich, egal an welchem Tag und auf welchem Rechner sie entsteht (feste PHP-Version, feste Uhr)', function (): void {
    $skript = (string) file_get_contents(nb_wurzel() . '/docs/demo-erzeugen.php');
    gleich(0, preg_match('/PHP_(MAJOR|MINOR)_VERSION|PHP_VERSION\b/', $skript), 'keine PHP-Version des Rechners');
    gleich(0, preg_match('/\btime\(\)|new DateTimeImmutable\(\s*[\'"]now/', $skript), 'keine echte Uhr');
    gleich(0, preg_match('/->schliessen\(\$jetzt\)/', $skript), 'Schließen mit fester Uhr auch fürs Aufräumen');
    preg_match("/const DEMO_PHP = '([0-9.]+)';/", $skript, $m);
    wahr(isset($m[1]), 'DEMO_PHP steht fest');
    $technik = demoSeitenLesen()['technik.html'] ?? '';
    wahr(strpos($technik, 'PHP:</span> <span class="umbruch">' . ($m[1] ?? '?') . '</span>') !== false, 'technik.html zeigt die feste PHP-Version');
});

test('Demo: zwei getrennte Demos, jede Seite zeigt oben nur die Leiste ihrer Demo (Eltern: Eltern; Leitung und Technik: Leitung | Team | Technik), am Ende klein der Link zur anderen Demo, die aktuelle Seite hervorgehoben', function (): void {
    $seiten = demoSeitenLesen();
    foreach (DEMO_TEILE as [$start, $ziele]) {
        foreach ($ziele as $ziel) {
            wahr(isset($seiten[$ziel]), 'Ziel der Leiste ist eine Datei der Demo: ' . $ziel);
        }
    }
    $alleZiele = array_merge(...array_column(DEMO_TEILE, 1));
    foreach ($seiten as $name => $html) {
        $leiste = demoLeisteLesen($html);
        wahr($leiste !== '', $name . ': die Leiste steht gleich am Anfang von <body>');
        gleich(1, substr_count($html, 'class="demo-hinweis"'), $name . ': genau eine Leiste');
        $teil = demoTeilVon($name);
        preg_match_all('/\bhref="([^"]*)"/', $leiste, $m);
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<span', ' | <span', $leiste)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $text = str_replace("\u{a0}", ' ', $text);
        if ($teil === null) {
            // Datenschutz und Impressum gehören zu beiden Demos: die Leiste nennt nur die zwei Startseiten.
            gleich(['index.html', 'leitung-tag.html'], $m[1], $name . ': nur die zwei Demos');
            gleich('Demo, nichts wird gespeichert. | Demo für Eltern · Demo für Leitung und Technik', $text, $name . ': Text der Leiste');
            continue;
        }
        [, $ziele, $erwarteterText] = DEMO_TEILE[$teil];
        gleich($ziele, $m[1], $name . ': nur die Ziele der ' . $teil . '-Demo, in dieser Reihenfolge');
        gleich($erwarteterText, $text, $name . ': Text der Leiste');
        // Der Link zur anderen Demo steht am Ende, klein und nach rechts gerückt.
        $andere = DEMO_TEILE[$teil === 'eltern' ? 'leitung' : 'eltern'][0];
        wahr(preg_match('#<span style="margin-left:auto;font-size:\.85em"><a href="' . preg_quote($andere, '#') . '" style="color:\#fff;outline-color:\#fff">Zur Demo für [^<]+</a></span></nav>$#', $leiste) === 1, $name . ': am Ende klein der Link zur anderen Demo');
        // Hervorgehoben: die Seite selbst (page); eine Tagesseite der Leitung als „Tag“ (true); sonst keine.
        preg_match_all('/<a href="([^"]*)" aria-current="(page|true)" style="[^"]*font-weight:700/', $leiste, $m);
        $erwartet = in_array($name, $alleZiele, true) ? [[$name], ['page']]
            : (strpos($name, 'leitung-tag-') === 0 ? [['leitung-tag.html'], ['true']] : [[], []]);
        gleich($erwartet, [$m[1], $m[2]], $name . ': hervorgehoben');
        gleich(count($erwartet[0]), substr_count($leiste, 'aria-current='), $name . ': nichts sonst hervorgehoben');
    }
    // Kein Wort wird zerrissen: zwischen den Links ein festes Leerzeichen vor „·“, die Leiste bricht nur zwischen Teilen um.
    wahr(strpos(demoLeisteLesen($seiten['index.html']), "\u{a0}· ") !== false, 'Festes Leerzeichen vor „·“');
    wahr(strpos(demoLeisteLesen($seiten['index.html']), 'flex-wrap:wrap') !== false, 'Die Leiste darf umbrechen');
});

test('Demo: neu erzeugt gleicht sie Datei für Datei docs/demo/ (Parität mit der App; sonst php docs/demo-erzeugen.php)', function (): void {
    $temp = rtrim(sys_get_temp_dir(), '/') . '/nb-demo-test-' . bin2hex(random_bytes(6));
    mkdir($temp . '/tmp', 0700, true);
    mkdir($temp . '/demo', 0700);
    file_put_contents($temp . '/demo/eigenes.txt', 'bleibt');
    try {
        // Eigener Prozess mit schmaler Umgebung: nichts aus dem Testlauf (Uhr, Datenbank, Kita) wirkt hinein.
        $umgebung = ['PATH' => (string) getenv('PATH'), 'TMPDIR' => $temp . '/tmp/', 'LANG' => 'C'];
        $befehl = [PHP_BINARY, nb_wurzel() . '/docs/demo-erzeugen.php', '--ziel=' . $temp . '/demo'];
        $prozess = proc_open($befehl, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre, nb_wurzel(), $umgebung);
        wahr(is_resource($prozess), 'docs/demo-erzeugen.php startet');
        $aus = (string) stream_get_contents($rohre[1]) . (string) stream_get_contents($rohre[2]);
        fclose($rohre[1]);
        fclose($rohre[2]);
        gleich(0, proc_close($prozess), 'docs/demo-erzeugen.php --ziel läuft durch: ' . trim($aus));

        gleich('bleibt', (string) @file_get_contents($temp . '/demo/eigenes.txt'), 'Eine eigene Datei im Zielordner bleibt');
        unlink($temp . '/demo/eigenes.txt');
        $neu = [];
        foreach (glob($temp . '/demo/*') ?: [] as $datei) {
            $neu[basename($datei)] = (string) file_get_contents($datei);
        }
        $alt = [];
        foreach (glob(nb_wurzel() . '/docs/demo/*') ?: [] as $datei) {
            $alt[basename($datei)] = (string) file_get_contents($datei);
        }
        wahr(isset($neu['index.html'], $neu['app.css']), 'Die neue Demo hat index.html und app.css');
        $anders = [];
        foreach (array_unique(array_merge(array_keys($neu), array_keys($alt))) as $name) {
            if (!isset($alt[$name])) {
                $anders[] = $name . ' (fehlt in docs/demo)';
            } elseif (!isset($neu[$name])) {
                $anders[] = $name . ' (gibt es nicht mehr)';
            } elseif ($alt[$name] !== $neu[$name]) {
                $anders[] = $name;
            }
        }
        sort($anders);
        gleich([], $anders, 'docs/demo/ ist veraltet, neu erzeugen mit php docs/demo-erzeugen.php; abweichend');
    } finally {
        demoOrdnerWeg($temp);
    }
});

test('Demo: die Leiste verlinkt jede Seite der App für Eltern, Leitung und Team (Liste der Seiten, Namen wie die Reiter der App)', function (): void {
    $seiten = demoSeitenLesen();
    // Die Leisten beider Demos zusammen (je die ihrer Startseite).
    $leiste = demoLeisteLesen($seiten['index.html'] ?? '') . demoLeisteLesen($seiten['leitung-tag.html'] ?? '');
    preg_match_all('/<a href="([^"]*)"[^>]*>([^<]*)<\/a>/', $leiste, $m);
    $inLeiste = array_combine($m[1], array_map(static fn (string $t): string => html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[2]));
    foreach (DEMO_APP_SEITEN as $adresse => $datei) {
        wahr(isset($seiten[$datei]), 'Seite der App ' . $adresse . ' gibt es in der Demo: ' . $datei);
        wahr(isset($inLeiste[$datei]), 'Seite der App ' . $adresse . ' steht in der Leiste: ' . $datei);
    }

    // Die Liste deckt die App ab: jeder Reiter der Leitung und jede Adresse aus Web::verteilen.
    $reiter = (new ReflectionClassConstant(Web::class, 'SEITEN'))->getValue();
    foreach ($reiter as $schluessel) {
        wahr(isset(DEMO_APP_SEITEN['/admin?seite=' . $schluessel]), 'Reiter der Leitung „' . $schluessel . '“ steht in der Liste der Seiten');
    }
    $web = (string) file_get_contents(nb_wurzel() . '/src/Web.php');
    $start = strpos($web, 'private function verteilen(): void');
    $ende = strpos($web, 'private function nichtGefunden(): void');
    wahr($start !== false && $ende !== false, 'Web::verteilen gefunden');
    $verteilen = substr($web, (int) $start, (int) $ende - (int) $start);
    preg_match_all("~\\\$pfad === '(/[^']*)'~", $verteilen, $a);
    preg_match_all('~preg_match\(\'\~\^(/[a-z]+/)~', $verteilen, $b);
    // „/technik/“ ist dieselbe Seite wie „/technik“; „/l/…“ und „/team/…“ bleiben mit Strich (dahinter steht der Schlüssel).
    $adressen = [];
    foreach (array_merge($a[1], $b[1]) as $pfad) {
        $adressen[] = $pfad === '/' || in_array($pfad, $b[1], true) ? $pfad : rtrim($pfad, '/');
    }
    $adressen = array_values(array_unique($adressen));
    wahr(in_array('/team/', $adressen, true) && in_array('/admin/aushang', $adressen, true), 'Adressen aus Web::verteilen gelesen');
    foreach ($adressen as $adresse) {
        wahr(isset(DEMO_APP_SEITEN[$adresse]) || isset(DEMO_OHNE_LEISTE[$adresse]),
            'Adresse der App ' . $adresse . ' steht in DEMO_APP_SEITEN (und in der Leiste) oder in DEMO_OHNE_LEISTE');
    }

    // Die Leitung heißt in der Leiste wie die Reiter der App (aus der Seite „Tag“ der Demo).
    preg_match('#<nav class="reiter"[^>]*>(.*?)</nav>#s', $seiten['leitung-tag.html'] ?? '', $nav);
    preg_match_all('/<a href="([^"]*)"[^>]*>([^<]*)<\/a>/', $nav[1] ?? '', $r);
    gleich(count($reiter), count($r[1]), 'So viele Reiter wie Seiten der Leitung');
    foreach ($r[1] as $i => $datei) {
        gleich(html_entity_decode($r[2][$i], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $inLeiste[$datei] ?? '(fehlt)', 'Leiste nennt ' . $datei . ' wie der Reiter der App');
    }
});

test('Demo: nur Beispieldaten (Kinder aus bin/beispieldaten.php, IP-Adressen und Adressen nur aus den Bereichen für Beispiele)', function (): void {
    $seiten = demoSeitenLesen();
    $namen = demoBeispielNamen();
    gleich(39, count($namen), 'bin/beispieldaten.php nennt 39 Kinder');

    // Die Seite „Kinder“ der Leitung nennt alle Kinder der Demo: genau die Beispiel-Kinder.
    preg_match_all('/name="vorname" value="([^"]*)"/', $seiten['leitung-kinder.html'] ?? '', $m);
    $demo = array_map(static fn (string $n): string => html_entity_decode($n, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[1]);
    sort($demo);
    gleich($namen, $demo, 'Kinder der Demo');

    foreach ($seiten as $name => $html) {
        $html = demoOhneQuellcode($html, $name);
        // Die Auswahl der Eltern nennt nur Beispiel-Kinder.
        preg_match_all('/name="kinder\[\]" value="\d+"(?: checked)?> ([^<]+)<\/label>/u', $html, $m);
        foreach ($m[1] as $kind) {
            wahr(in_array(explode(' ', trim(html_entity_decode($kind, ENT_QUOTES | ENT_HTML5, 'UTF-8')))[0], $namen, true), $name . ': ' . $kind . ' ist ein Beispiel-Kind');
        }
        preg_match_all('/\b\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b/', strip_tags($html), $m);
        foreach (array_unique($m[0]) as $ip) {
            wahr(preg_match('/^(192\.0\.2|198\.51\.100|203\.0\.113)\.\d{1,3}$/', $ip) === 1, $name . ': IP ' . $ip . ' aus einem Bereich für Dokumentation');
        }
        // Einzige Ausnahme: der Quelltext der App (Lizenz-Satz auf der Datenschutz-Seite), keine Adresse einer Kita.
        $html = str_replace(Ansicht::LIZENZ_SATZ, '', $html);
        preg_match_all('#https?://([A-Za-z0-9.-]+)#', $html, $m);
        foreach (array_unique($m[1]) as $host) {
            wahr(preg_match('/(^|\.)example(\.(org|com|net))?$/', $host) === 1, $name . ': Adresse ' . $host . ' ist eine Beispiel-Adresse');
        }
    }
});

/** Der Kasten oben auf einer Startseite der Demo, leer, wenn es keinen gibt. */
function demoStartKastenLesen(string $html): string
{
    return preg_match('#<section class="demo-start"[^>]*>.*?</section>#s', $html, $m) === 1 ? $m[0] : '';
}

test('Demo: keine Rundgänge mehr; die zwei Startseiten zeigen oben „Probier mal“ und den Weg zur anderen Demo, danach klickt man frei herum', function (): void {
    $seiten = demoSeitenLesen();
    // Keine Seite eines Rundgangs, keine Abdunkelung, kein Kasten eines Schritts, kein Ziel eines Schritts.
    foreach ($seiten as $name => $html) {
        gleich(false, strpos($name, 'rundgang-') === 0, $name . ': keine Seite eines Rundgangs');
        foreach (['demo-rundgang', 'demo-dunkel', 'data-demo-ziel', 'id="hier"', 'Rundgang'] as $teil) {
            gleich(false, strpos($html, $teil), $name . ': kein ' . $teil);
        }
    }
    $skript = (string) file_get_contents(nb_wurzel() . '/docs/demo-erzeugen.php');
    foreach (['DEMO_DUNKEL', 'demoRundgangKasten', 'demoSchrittLink', '#hier'] as $teil) {
        gleich(false, strpos($skript, $teil), 'docs/demo-erzeugen.php: kein ' . $teil);
    }

    // Die zwei Startseiten: gleich unter der Leiste der Kasten mit „Probier mal“ (zwei, drei Zeilen, du-Form) und dem Weg
    // zur anderen Demo; sonst keine Links im Kasten.
    foreach (DEMO_TEILE as $teil => [$start]) {
        $html = $seiten[$start];
        $kasten = demoStartKastenLesen($html);
        wahr($kasten !== '' && strpos($html, '</nav>' . $kasten) !== false, $start . ': der Kasten steht gleich unter der Leiste');
        gleich(1, substr_count($html, 'class="demo-start"'), $start . ': genau ein Kasten');
        $titel = $teil === 'eltern' ? 'Demo für Eltern' : 'Demo für Leitung und Technik';
        wahr(strpos($kasten, '<strong>' . $titel . '. Probier mal:</strong>') !== false, $start . ': „' . $titel . '. Probier mal:“');
        $zeilen = substr_count($kasten, '<li>');
        wahr($zeilen >= 2 && $zeilen <= 3, $start . ': zwei, drei Zeilen „Probier mal“ (' . $zeilen . ')');
        gleich(0, preg_match('/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u', strip_tags($kasten)), $start . ': du-Form im Kasten');
        preg_match_all('/<a href="([^"]*)"[^>]*>([^<]*)<\/a>/', $kasten, $m);
        $andere = DEMO_TEILE[$teil === 'eltern' ? 'leitung' : 'eltern'][0];
        gleich([$andere], $m[1], $start . ': im Kasten nur der Weg zur anderen Demo');
        wahr(strpos(html_entity_decode((string) ($m[2][0] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'Zur Demo für ') === 0, $start . ': „Zur Demo für …“');
    }
    // Was „Probier mal“ nennt, gibt es auf den Seiten der Demo.
    foreach (['>Platz abgeben<', '>Platz weitergeben<', '>Tausch anbieten<', 'So geht', 'Fragen und Antworten ('] as $teil) {
        wahr(strpos($seiten['index.html'], $teil) !== false, 'index.html: ' . $teil);
    }
    wahr(strpos($seiten['leitung-tag.html'], 'So geht') !== false && strpos($seiten['technik.html'], 'So geht') !== false, 'Tag und Technik: „So geht’s“');
    wahr(strpos(demoLeisteLesen($seiten['leitung-tag.html']), '>Abwesend<') !== false, 'Leiste der Leitung: „Abwesend“');
});

test('Demo: die alten Seiten der Rundgänge leiten ohne Skript auf die Startseite ihrer Demo weiter', function (): void {
    $alte = array_map('basename', glob(nb_wurzel() . '/docs/demo/rundgang-*.html') ?: []);
    $erwartet = array_keys(DEMO_WEITERLEITUNGEN);
    sort($alte);
    sort($erwartet);
    gleich($erwartet, $alte, 'Genau diese alten Seiten gibt es noch');
    foreach (DEMO_WEITERLEITUNGEN as $name => $ziel) {
        $html = (string) file_get_contents(nb_wurzel() . '/docs/demo/' . $name);
        wahr(strpos($html, '<meta http-equiv="refresh" content="0; url=' . $ziel . '">') !== false, $name . ': leitet weiter auf ' . $ziel);
        wahr(is_file(nb_wurzel() . '/docs/demo/' . $ziel), $name . ': das Ziel gibt es');
        gleich(0, preg_match('/<script\b/i', $html), $name . ': kein Skript');
        preg_match_all('/\bhref="([^"]*)"/', $html, $m);
        gleich([$ziel], $m[1], $name . ': nur ein Link, auf die Startseite, nichts nach außen');
        wahr(strpos($html, 'frei herumklicken') !== false, $name . ': sagt, dass es den Rundgang nicht mehr gibt');
    }
});

function demoGezeigteBilder(string $text): array
{
    preg_match_all('/!\[[^\]]*\]\(([^)\s]+)\)|<img src="([^"]+)"/', $text, $m);
    return array_values(array_filter(array_map(static fn (string $a, string $b): string => $a !== '' ? $a : $b, $m[1], $m[2])));
}

test('README und Handbuch: zeigen jedes Bild aus docs/bilder mit relativem Pfad, Bilder zusammen höchstens 2 MB; Demo-Link, Absatz zu docs/demo-erzeugen.php', function (): void {
    $readme = (string) file_get_contents(nb_wurzel() . '/README.md');
    $handbuch = (string) file_get_contents(nb_wurzel() . '/docs/HANDBUCH.md');
    // Die README liegt im Hauptordner, das Handbuch in docs/: dieselben Bilder, je relativ zur eigenen Datei.
    $gezeigt = ['README' => [demoGezeigteBilder($readme), 'docs/bilder/', ''], 'Handbuch' => [demoGezeigteBilder($handbuch), 'bilder/', 'docs/']];
    foreach ($gezeigt as $wo => [$pfade, $vorne, $ordner]) {
        wahr(count($pfade) >= 4, $wo . ' zeigt Bilder');
        foreach ($pfade as $pfad) {
            wahr(strpos($pfad, $vorne) === 0, $wo . ': ' . $pfad . ': relativ, unter ' . $vorne);
            wahr(is_file(nb_wurzel() . '/' . $ordner . $pfad), $wo . ': ' . $pfad . ': die Datei gibt es');
        }
    }
    $summe = 0;
    $bilder = glob(nb_wurzel() . '/docs/bilder/*.png') ?: [];
    wahr(count($bilder) > 0, 'Bilder in docs/bilder');
    foreach ($bilder as $datei) {
        gleich("\x89PNG", (string) file_get_contents($datei, false, null, 0, 4), basename($datei) . ' ist ein PNG');
        wahr(in_array('docs/bilder/' . basename($datei), $gezeigt['README'][0], true), basename($datei) . ' steht in der README');
        wahr(in_array('bilder/' . basename($datei), $gezeigt['Handbuch'][0], true), basename($datei) . ' steht im Handbuch');
        $summe += (int) filesize($datei);
    }
    wahr($summe <= 2 * 1024 * 1024, 'Bilder zusammen ' . $summe . ' Byte, höchstens 2 MB');
    wahr(strpos($handbuch, 'php docs/demo-erzeugen.php') !== false, 'Handbuch sagt, wie Demo und Bilder neu entstehen');
    wahr(strpos($readme, 'docs/demo/index.html') !== false, 'README nennt die Demo zum Öffnen ohne Netz');
    wahr(strpos($handbuch, '](demo/index.html)') !== false, 'Handbuch verlinkt die Demo relativ');
    // Die Adressen der Demo im Netz stehen nur als die zwei Verweise unten in der README, jeder genau einmal:
    // [demo] (die Demo für Eltern) und [demo-leitung] (die Demo für Leitung und Technik, Start auf der Seite „Tag“).
    gleich(1, preg_match_all('/^\[demo\]: \S+$/m', $readme), 'README: genau ein Verweis [demo]');
    gleich(1, preg_match_all('/^\[demo-leitung\]: \S+$/m', $readme), 'README: genau ein Verweis [demo-leitung]');
    preg_match('/^\[demo\]: (\S+)$/m', $readme, $demo);
    preg_match('/^\[demo-leitung\]: (\S+)$/m', $readme, $leitung);
    gleich(($demo[1] ?? '') . 'leitung-tag.html', $leitung[1] ?? '', 'README: [demo-leitung] ist die Seite der Leitung in derselben Demo');
    preg_match_all('~https?://[^\s)<>"]*/demo/[^\s)<>"]*~', $readme, $m);
    gleich([$demo[1] ?? '', $leitung[1] ?? ''], $m[0], 'README: die Adressen der Demo nur in diesen zwei Verweisen, je genau einmal');
    gleich(0, preg_match('/^\[[^\]]+\]: \S*\/demo\//m', str_replace([$demo[0] ?? '', $leitung[0] ?? ''], '', $readme)), 'README: kein weiterer Verweis auf die Demo');
    wahr(strpos($readme, '[Demo für Eltern][demo]') !== false, 'README: Link „Demo für Eltern“');
    wahr(strpos($readme, '[Demo für Leitung und Technik][demo-leitung]') !== false, 'README: Link „Demo für Leitung und Technik“');
    wahr(strpos($handbuch, '[Demo für Eltern](demo/index.html)') !== false && strpos($handbuch, '[Demo für Leitung und Technik](demo/leitung-tag.html)') !== false, 'Handbuch: die zwei Demos');
    wahr(strpos($readme, '(docs/HANDBUCH.md') !== false && strpos($handbuch, '(../README.md)') !== false, 'README und Handbuch verweisen aufeinander');
});

test('Bilder in README und Handbuch: zeigen die App wie echt, ohne Leiste der Demo und ohne den Kasten der Startseiten', function (): void {
    // Die Seite fürs Bild: docs/demo-bild.php macht aus einer Seite der Demo eine ohne die Teile, die es nur in der Demo gibt.
    $datei = nb_wurzel() . '/docs/demo-bild.php';
    wahr(is_file($datei), 'docs/demo-bild.php baut die Seite fürs Bild');
    require_once $datei;
    $skript = (string) file_get_contents(nb_wurzel() . '/docs/demo-erzeugen.php');
    wahr(strpos($skript, "require __DIR__ . '/demo-bild.php';") !== false, 'docs/demo-erzeugen.php lädt docs/demo-bild.php');
    wahr(strpos($skript, 'demoBildQuelle(') !== false, 'demoBilder fotografiert die Seite aus demoBildQuelle');
    gleich(false, strpos($skript, "'file://' . \$demo . '/' . \$seite"), 'demoBilder fotografiert keine Seite aus docs/demo direkt');
    foreach (demoSeitenLesen() as $name => $html) {
        $bild = demoBildQuelle($html);
        foreach (['demo-hinweis', 'demo-start', 'neu-hier', 'Demo, nichts wird gespeichert.', 'Probier mal', 'Demo für Eltern', 'Zur Demo für'] as $teil) {
            gleich(false, strpos($bild, $teil), $name . ': fürs Bild ohne ' . $teil);
        }
        // Sonst bleibt die Seite gleich: nur die Teile der Demo fallen weg.
        $leiste = preg_match('#<nav class="demo-hinweis"[^>]*>.*?</nav>#s', $html, $m) === 1 ? $m[0] : '';
        gleich(strlen($html) - strlen($leiste) - strlen(demoStartKastenLesen($html)), strlen($bild), $name . ': sonst gleich');
    }
});

test('Bilder: oben keine schwarze Leiste der Demo (#222), auch kein altes Bild', function (): void {
    if (!function_exists('imagecreatefromstring')) {
        uebersprungen('GD fehlt');
    }
    foreach (glob(nb_wurzel() . '/docs/bilder/*.png') ?: [] as $png) {
        $bild = imagecreatefromstring((string) file_get_contents($png));
        wahr($bild !== false, basename($png) . ' lässt sich lesen');
        $breite = imagesx($bild);
        $dunkel = 0;
        for ($x = 0; $x < $breite; $x++) {
            $farbe = imagecolorsforindex($bild, imagecolorat($bild, $x, 2));
            $dunkel += $farbe['red'] < 60 && $farbe['green'] < 60 && $farbe['blue'] < 60 ? 1 : 0;
        }
        wahr($dunkel * 2 < $breite, basename($png) . ': oben keine schwarze Leiste der Demo (' . $dunkel . ' von ' . $breite . ' Punkten dunkel), neu erzeugen mit php docs/demo-erzeugen.php');
    }
});

test('Eltern-Seite: oben der Hinweis „Neu hier?“ mit Link auf die Demo für Eltern (einmal je Gerät, ✕ schließt ihn, ohne Skript keiner); in der Demo selbst fällt er weg', function (): void {
    // App: der Hinweis steht oben auf der Eltern-Seite, versteckt, bis das Skript ihn zeigt.
    $nb = neueApp();
    $nb->setzeGelb('2026-12-07', true, '', '2026-12-07');
    $ansicht = new Ansicht($nb, zeit('2026-12-07 07:30'), str_repeat('a', 64));
    $hinweis = '<aside class="neu-hier" id="neu-hier" hidden><p>Neu hier? '
        . '<a href="' . Ansicht::DEMO_ELTERN . '" rel="noopener noreferrer" target="_blank">Probier die Demo aus.</a></p>'
        . '<button type="button" class="zu" aria-label="Hinweis schließen">✕</button></aside>';
    gleich('https://gegenschuss.github.io/kita-ampel/demo/', Ansicht::DEMO_ELTERN, 'Link auf die öffentliche Demo für Eltern (ihre Startseite)');
    foreach (['2026-12-07' => 'gelb', '2026-12-08' => 'grün'] as $datum => $farbe) {
        $html = $ansicht->eltern('/', $datum, '2026-12-07', ['2026-12-07'], [], null);
        gleich(1, substr_count($html, $hinweis), 'Eltern-Seite (' . $farbe . '): der Hinweis genau einmal, versteckt (ohne Skript keiner)');
        wahr(strpos($html, '<main>' . $hinweis . '<header class="kopf">') !== false, 'Eltern-Seite (' . $farbe . '): oben, vor der Überschrift');
        gleich(1, substr_count($html, '<script src="/hinweis.js" defer></script>'), 'Eltern-Seite (' . $farbe . '): das eigene Skript');
        gleich(false, stripos($html, 'rundgang'), 'Eltern-Seite (' . $farbe . '): kein Rundgang mehr');
    }
    gleich(false, strpos($ansicht->adminKinder(null), 'neu-hier'), 'Seite der Leitung: kein Hinweis');
    // Das Skript: zeigt ihn nur, wenn sich der Browser noch nichts gemerkt hat, merkt es sich sofort (also einmal je Gerät),
    // ✕ schließt ihn; kein Cookie, nichts nach außen.
    $js = (string) file_get_contents(nb_wurzel() . '/public/hinweis.js');
    $pruefen = strpos($js, 'localStorage.getItem(schluessel) !== null');
    $merken = strpos($js, "localStorage.setItem(schluessel, '1')");
    $zeigen = strpos($js, 'hinweis.hidden = false;');
    $schliessen = strpos($js, 'hinweis.hidden = true;');
    wahr($pruefen !== false && $merken !== false && $zeigen !== false && $schliessen !== false, 'hinweis.js: prüfen, merken, zeigen, schließen');
    wahr($pruefen < $merken && $merken < $zeigen && $zeigen < $schliessen, 'hinweis.js: erst prüfen und merken, dann zeigen; ✕ schließt');
    wahr(strpos($js, "getElementById('neu-hier')") !== false && strpos($js, "querySelector('.zu')") !== false, 'hinweis.js: findet Hinweis und ✕');
    gleich(0, preg_match('~https?://|fetch\(|XMLHttpRequest|document\.cookie|eval\(~i', $js), 'hinweis.js: kein Cookie, lädt und schickt nichts');
    $css = (string) file_get_contents(nb_wurzel() . '/public/app.css');
    wahr(strpos($css, '.neu-hier[hidden] { display: none; }') !== false, 'app.css: versteckt bleibt versteckt');
    gleich(false, strpos($css, 'rundgang'), 'app.css: nichts mehr vom Rundgang');

    // Demo: der Hinweis zeigt auf die Demo selbst, darum steht er dort auf keiner Seite.
    foreach (demoSeitenLesen() as $name => $html) {
        gleich(false, strpos($html, 'neu-hier'), $name . ': kein Hinweis „Neu hier?“ in der Demo');
    }
});
