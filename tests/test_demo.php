<?php
// Die Demo (docs/demo/) und die Bilder von README und Handbuch (docs/bilder/), wie
// docs/demo-erzeugen.php sie erzeugt hat:
// - jede Seite öffnet sich ohne PHP und ohne Netz: kein Skript, nichts von
//   außen, jeder Link zeigt auf eine Datei der Demo, Formulare speichern nichts,
//   oben steht „Demo, nichts wird gespeichert.“;
// - nur Beispieldaten: die Kinder sind genau die aus bin/beispieldaten.php,
//   IP-Adressen nur aus den Bereichen für Dokumentation, Adressen nur aus den
//   Bereichen für Beispiele;
// - README und docs/HANDBUCH.md zeigen jedes Bild mit einem relativen Pfad, und
//   die Bilder sind zusammen höchstens 2 MB groß.
// Die Suche nach den Wörtern der echten Kita (tests/test_trennung.php) geht
// ohnehin über alle Dateien, auch über docs/.

declare(strict_types=1);

/** @return array<string,string> Dateiname => Inhalt der Seiten der Demo */
function demoSeitenLesen(): array
{
    $seiten = [];
    foreach (glob(nb_wurzel() . '/docs/demo/*.html') ?: [] as $datei) {
        $seiten[basename($datei)] = (string) file_get_contents($datei);
    }
    ksort($seiten);
    return $seiten;
}

/** @return array<int,string> die Namen aus bin/beispieldaten.php („Mohn; K.“ als „Mohn“) */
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
    $index = $seiten['index.html'];
    foreach (['tag-2026-12-10.html', 'tag-2026-12-11.html', 'leitung-tag.html', 'technik.html', 'datenschutz.html', 'impressum.html'] as $ziel) {
        wahr(strpos($index, 'href="' . $ziel . '"') !== false, 'Von der Startseite aus erreichbar: ' . $ziel);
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
        // Die Auswahl der Eltern nennt nur Beispiel-Kinder.
        preg_match_all('/name="kinder\[\]" value="\d+"(?: checked)?> ([^<]+)<\/label>/u', $html, $m);
        foreach ($m[1] as $kind) {
            wahr(in_array(explode(' ', trim(html_entity_decode($kind, ENT_QUOTES | ENT_HTML5, 'UTF-8')))[0], $namen, true), $name . ': ' . $kind . ' ist ein Beispiel-Kind');
        }
        preg_match_all('/\b\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b/', strip_tags($html), $m);
        foreach (array_unique($m[0]) as $ip) {
            wahr(preg_match('/^(192\.0\.2|198\.51\.100|203\.0\.113)\.\d{1,3}$/', $ip) === 1, $name . ': IP ' . $ip . ' aus einem Bereich für Dokumentation');
        }
        preg_match_all('#https?://([A-Za-z0-9.-]+)#', $html, $m);
        foreach (array_unique($m[1]) as $host) {
            wahr(preg_match('/(^|\.)example(\.(org|com|net))?$/', $host) === 1, $name . ': Adresse ' . $host . ' ist eine Beispiel-Adresse');
        }
    }
});

/**
 * Die Bilder, die eine Markdown-Datei zeigt (Markdown-Bilder und <img>), als Pfade, wie sie dort stehen.
 *
 * @return array<int,string>
 */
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
    // Die Adresse der Demo im Netz steht genau einmal, als Verweis unten in der README.
    gleich(1, preg_match_all('/^\[demo\]: \S+$/m', $readme), 'README: genau ein Verweis [demo]');
    gleich(1, preg_match_all('~https?://[^\s)<>"]*/demo/~', $readme), 'README: die Adresse der Demo genau einmal');
    wahr(strpos($readme, '[Demo ansehen][demo]') !== false, 'README: Link „Demo ansehen“');
    wahr(strpos($readme, '(docs/HANDBUCH.md') !== false && strpos($handbuch, '(../README.md)') !== false, 'README und Handbuch verweisen aufeinander');
});
