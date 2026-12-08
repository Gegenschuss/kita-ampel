<?php
// Breite Bildschirme: was sich ohne Browser prüfen lässt.
//
// - Die Hüllen und Klassen für den Aufbau stehen auf den Seiten (Eltern bei Rot, Leitung je Seite, Kinder je Gruppe).
// - Die Reihenfolge im HTML bleibt, wie sie war: am Handy ändert sich dadurch nichts.
// - app.css nennt die neuen Klassen nur innerhalb von @media (min-width: ...).
// - Leitung und Technik angemeldet ab 60rem ohne Höchstbreite; Anmeldung, Eltern und Vorgabe bleiben schmal.
// - In public/ liegt keine neue Datei, die Seiten haben kein style-Attribut und kein <style>.

declare(strict_types=1);

/** Eigene kleine Helfer: test_seiten.php wird bei "php tests/run.php desktop" nicht geladen. */
function desktopHat(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) !== false, ($was !== '' ? $was . ': ' : '') . 'erwartet ' . zeige($nadel));
}

function desktopNicht(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) === false, ($was !== '' ? $was . ': ' : '') . zeige($nadel) . ' darf nicht vorkommen');
}

/** Ein Tag in der Zukunft, damit er offen ist, egal wann der Test läuft. */
function desktopDatum(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->modify('+2 days')->format('Y-m-d');
}

function desktopJetzt(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
}

/** Position eines Stücks im HTML; der Test schlägt fehl, wenn es fehlt. */
function desktopStelle(string $html, string $nadel, int $ab = 0): int
{
    $stelle = strpos($html, $nadel, $ab);
    if ($stelle === false) {
        throw new Fehlschlag('erwartet im HTML: ' . zeige($nadel));
    }
    return $stelle;
}

function desktopOhneStil(string $html, string $seite): void
{
    wahr(strpos($html, ' style=') === false, $seite . ': kein style-Attribut');
    wahr(stripos($html, '<style') === false, $seite . ': kein eingebettetes <style>');
}

/**
 * app.css ohne die Blöcke @media (min-width: ...): das, was am Handy gilt.
 * Zählt geschweifte Klammern, damit verschachtelte Regeln mitgehen.
 */
function desktopCssOhneBreit(string $css): string
{
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    $aus = '';
    $i = 0;
    $laenge = strlen($css);
    while ($i < $laenge) {
        if (preg_match('~@media\s*\(\s*min-width\s*:[^{]*\{~A', $css, $m, 0, $i) === 1) {
            $tiefe = 1;
            $j = $i + strlen($m[0]);
            while ($j < $laenge && $tiefe > 0) {
                if ($css[$j] === '{') {
                    $tiefe++;
                } elseif ($css[$j] === '}') {
                    $tiefe--;
                }
                $j++;
            }
            if ($tiefe !== 0) {
                throw new Fehlschlag('app.css: ein @media-Block ist nicht geschlossen');
            }
            $i = $j;
            continue;
        }
        $aus .= $css[$i];
        $i++;
    }
    return $aus;
}

/**
 * Alle Höchstbreiten für main und .haus-innen: [Selektor => [Werte]], je Teil von app.css.
 * $teil: 'handy' = außerhalb von @media (min-width: ...), 'breit' = nur darin.
 */
function desktopHoechstbreiten(string $css, string $teil): array
{
    if ($teil === 'handy') {
        $quelle = desktopCssOhneBreit($css);
    } else {
        // Nur der Inhalt der Blöcke @media (min-width: ...).
        preg_match_all('~@media\s*\(\s*min-width\s*:[^{]*\{((?:[^{}]*\{[^{}]*\})*)\s*\}~', (string) preg_replace('~/\*.*?\*/~s', '', $css), $bloecke);
        $quelle = implode("\n", $bloecke[1]);
    }
    $aus = [];
    preg_match_all('~([^{}]+)\{([^{}]*)\}~', $quelle, $regeln, PREG_SET_ORDER);
    foreach ($regeln as $regel) {
        if (preg_match('~(?:^|;)\s*max-width\s*:\s*([^;]+?)\s*(?:;|$)~', $regel[2], $m) !== 1) {
            continue;
        }
        foreach (explode(',', $regel[1]) as $selektor) {
            $selektor = trim((string) preg_replace('~\s+~', ' ', $selektor));
            if (preg_match('~(^| )(main|\.haus-innen)$~', $selektor) === 1) {
                $aus[$selektor][] = $m[1];
            }
        }
    }
    return $aus;
}

test('Eltern bei Rot: eine Hülle für zwei Spalten, die Reihenfolge im HTML bleibt wie am Handy', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 4, 4, 6);
    $datum = desktopDatum();
    $jetzt = desktopJetzt();
    $nb->ausloesen($datum, 'U3', 6, $jetzt);
    $nb->ausloesen($datum, 'UE3', 4, $jetzt);
    $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Danke!', $jetzt);
    $heute = $jetzt->format('Y-m-d');
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->eltern('/', $datum, $heute, [$datum], [$ids['eulen'][0]], null);

    desktopHat('class="ampel-rot"', $html);
    $raster = desktopStelle($html, '<div class="rot-raster">');
    $ampel = desktopStelle($html, '<section class="karte ampel rot">');
    $mein = desktopStelle($html, '<section class="karte mein">');
    $listen = desktopStelle($html, '<div class="listen">');
    $u3 = desktopStelle($html, '<section class="karte bereich">', $listen);
    $ue3 = desktopStelle($html, '<section class="karte bereich">', $u3 + 1);
    $kommentare = desktopStelle($html, '<h2>Kommentare</h2>');
    $faq = desktopStelle($html, '<section class="karte faq">');
    $fuss = desktopStelle($html, '<footer class="fuss">');
    wahr($raster < $ampel && $ampel < $mein && $mein < $listen && $listen < $u3 && $u3 < $ue3 && $ue3 < $kommentare,
        'Reihenfolge wie bisher: Ampel, Mein Kind, Listen, Kommentare');
    wahr($kommentare < $faq && $faq < $fuss, 'Fragen und Antworten und der Fuß stehen danach');

    // Die Listen sind ein Block für sich, die Hülle endet vor den Fragen und Antworten.
    $zwischen = substr($html, $listen, $kommentare - $listen);
    gleich(1, substr_count($zwischen, '<div class="listen">'));
    $ende = strrpos(substr($html, 0, $faq), '</div>');
    wahr($ende !== false && $ende > $kommentare, 'Die Hülle schließt nach den Kommentaren');
    gleich(substr_count($html, '<div'), substr_count($html, '</div>'), 'Jedes div ist geschlossen');
    desktopOhneStil($html, 'Eltern bei Rot');
});

test('Eltern bei Grün und Gelb: ohne Hülle, die Klasse der Farbe steht am body', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 2, 2);
    $jetzt = desktopJetzt();
    $heute = $jetzt->format('Y-m-d');
    $datum = desktopDatum();
    $ansicht = new Ansicht($nb, $jetzt, str_repeat('a', 64));

    $gruen = $ansicht->eltern('/', $datum, $heute, [], [], null);
    desktopHat('<body class="ampel-gruen">', $gruen);
    desktopNicht('rot-raster', $gruen);
    desktopNicht('class="listen"', $gruen);
    desktopHat('<section class="karte faq">', $gruen);
    desktopOhneStil($gruen, 'Grün');

    $nb->setzeGelb($datum, true, 'Vielleicht', $heute);
    $gelb = $ansicht->eltern('/', $datum, $heute, [], [], null);
    desktopHat('<body class="ampel-gelb">', $gelb);
    desktopNicht('rot-raster', $gelb);
    desktopOhneStil($gelb, 'Gelb');
});

test('Leitung: jede Seite trägt ihre Klasse am body, die Kinder stehen je Gruppe in einem eigenen Block', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 3, 2, 4);
    $jetzt = desktopJetzt();
    $heute = $jetzt->format('Y-m-d');
    $datum = desktopDatum();
    $nb->ausloesen($datum, 'U3', 3, $jetzt);
    $ansicht = new Ansicht($nb, $jetzt, str_repeat('a', 64));

    $seiten = [
        'tag' => $ansicht->adminTag($datum, $heute, null),
        'kinder' => $ansicht->adminKinder(null),
        'kalender' => $ansicht->adminKalender($heute, null),
        'einstellungen' => $ansicht->adminEinstellungen('http://notbetreuung.test/', null),
    ];
    foreach ($seiten as $name => $html) {
        wahr(preg_match('~<body class="leitung seite-' . $name . '( breit)?">~', $html) === 1, 'Klasse am body der Seite ' . $name);
        gleich(substr_count($html, '<div'), substr_count($html, '</div>'), 'Jedes div ist geschlossen auf ' . $name);
        desktopOhneStil($html, 'Seite ' . $name);
    }
    desktopHat('<body class="leitung seite-kalender breit">', $seiten['kalender'], 'Der Kalender behält seine volle Breite');

    // Tag: Datum, Ampel, U3, Ü3, Verlauf, Kommentare stehen als Karten direkt nacheinander (paarweise auf breiten Bildschirmen).
    $tag = $seiten['tag'];
    wahr(desktopStelle($tag, '<section class="karte ampel') < desktopStelle($tag, '<section class="karte bereich">'), 'Erst die Ampel, dann die Bereiche');
    gleich(2, substr_count($tag, '<section class="karte bereich">'), 'U3 und Ü3');

    // Kinder: drei Gruppen, je ein Block mit Überschrift, alle in einer Hülle.
    $kinder = $seiten['kinder'];
    $huelle = desktopStelle($kinder, '<div class="gruppen-spalten">');
    gleich(1, substr_count($kinder, '<div class="gruppen-spalten">'));
    gleich(3, substr_count($kinder, '<div class="gruppe-spalte"><h3>'), 'Eulen, Igel, Füchse je ein Block');
    wahr($huelle < desktopStelle($kinder, '<div class="gruppe-spalte"><h3>Eulen') && desktopStelle($kinder, '<h3>Neues Kind</h3>') > strrpos($kinder, '<div class="gruppe-spalte">'), 'Neues Kind steht nach den Gruppen');

    // Ohne Kinder gibt es keine leere Hülle.
    $leer = (new Ansicht(neueApp(), $jetzt, str_repeat('a', 64)))->adminKinder(null);
    desktopNicht('class="gruppen-spalten"', $leer);
    gleich(substr_count($leer, '<div'), substr_count($leer, '</div>'), 'Ohne Kinder: jedes div ist geschlossen');
});

test('app.css: die Regeln für breite Fenster stehen nur in @media (min-width: ...)', function (): void {
    $css = (string) file_get_contents(nb_wurzel() . '/public/app.css');
    wahr(preg_match_all('~@media\s*\(\s*min-width\s*:\s*[\d.]+rem\s*\)~', $css) >= 1, 'Es gibt Regeln für breite Fenster');
    $handy = desktopCssOhneBreit($css);
    foreach (['.rot-raster', '.listen', '.gruppen-spalten', '.gruppe-spalte', 'seite-tag', 'seite-kinder', 'seite-einstellungen', 'seite-kalender'] as $neu) {
        wahr(strpos($handy, $neu) === false, $neu . ' kommt nur in Regeln für breite Fenster vor');
    }
    // Außerhalb der breiten Regeln gibt es nur die eine Regel für schmale Fenster (und die fürs Drucken des Aushangs).
    gleich(1, preg_match_all('~@media(?!\s+print)~', $handy), 'Außerhalb der breiten Regeln nur @media (max-width: 34rem) und @media print');
    gleich(1, preg_match_all('~@media\s+print~', $handy), 'Eine Regel fürs Drucken (Aushang)');
    desktopHat('@media (max-width: 34rem)', $handy);
    gleich(substr_count($css, '{'), substr_count($css, '}'), 'Klammern in app.css');
    // Nichts von außen
    wahr(preg_match('~@import|url\(|https?://~i', $css) !== 1, 'app.css lädt nichts von außen');
});

test('app.css: die kurze Zeile zum neuesten Kommentar steht nur am Handy, ab 60rem ist sie ausgeblendet', function (): void {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(nb_wurzel() . '/public/app.css'));
    // Der Block @media (min-width: 60rem), bis zu seiner schließenden Klammer.
    $start = desktopStelle($css, '@media (min-width: 60rem)');
    $i = strpos($css, '{', $start) + 1;
    $tiefe = 1;
    for ($j = $i; $j < strlen($css) && $tiefe > 0; $j++) {
        $tiefe += $css[$j] === '{' ? 1 : ($css[$j] === '}' ? -1 : 0);
    }
    $breit = substr($css, $i, $j - $i);
    wahr(preg_match('~(^|[\s}])\.kommentar-kurz\s*\{\s*display\s*:\s*none\s*;?\s*\}~', $breit) === 1, 'Ab 60rem: .kommentar-kurz { display: none; }');
    $handy = desktopCssOhneBreit($css);
    desktopHat('.kommentar-kurz', $handy, 'Am Handy hat die Zeile ihr Aussehen');
    wahr(preg_match('~\.kommentar-kurz\s*\{[^}]*display\s*:\s*none~', $handy) !== 1, 'Am Handy ist die Zeile nicht ausgeblendet');
});

test('Leitung und Technik angemeldet: ab 60rem ohne Höchstbreite; Anmeldung, Eltern und Vorgabe bleiben schmal', function (): void {
    $css = (string) file_get_contents(nb_wurzel() . '/public/app.css');
    $breit = desktopHoechstbreiten($css, 'breit');
    $handy = desktopHoechstbreiten($css, 'handy');

    // Ab 60rem: die angemeldeten Seiten von Leitung und Technik ohne festen Wert, Kopf und Inhalt gleich.
    foreach (['tag', 'kinder', 'einstellungen', 'technik'] as $seite) {
        foreach (['main', '.haus-innen'] as $teil) {
            gleich(['none'], $breit['body.seite-' . $seite . ' ' . $teil] ?? [], 'seite-' . $seite . ' ' . $teil . ': keine Höchstbreite');
        }
    }
    foreach ($breit + $handy as $selektor => $werte) {
        if (preg_match('~seite-|\.breit~', $selektor) === 1) {
            gleich(['none'], array_values(array_unique($werte)), $selektor . ': keine Höchstbreite mit festem Wert');
        }
    }
    // Der Kalender schon unter 60rem über die volle Breite, Kopf und Inhalt gleich.
    gleich(['none'], $handy['body.leitung.breit main'] ?? [], 'Kalender: Inhalt');
    gleich(['none'], $handy['body.leitung.breit .haus-innen'] ?? [], 'Kalender: Kopf');

    // Unverändert: Vorgabe 40rem, Leitung (und alle Anmelde-Seiten) 52rem, Eltern ab 60rem 46rem / 74rem.
    gleich(['40rem'], $handy['main'] ?? [], 'Vorgabe main');
    gleich(['40rem'], $handy['.haus-innen'] ?? [], 'Vorgabe Kopf');
    gleich(['52rem'], $handy['body.leitung main'] ?? [], 'Leitung main');
    gleich(['52rem'], $handy['body.leitung .haus-innen'] ?? [], 'Leitung Kopf');
    foreach (['ampel-gruen' => '46rem', 'ampel-gelb' => '46rem', 'ampel-rot' => '74rem'] as $farbe => $wert) {
        gleich([$wert], $breit['body.' . $farbe . ' main'] ?? [], $farbe . ' main');
        gleich([$wert], $breit['body.' . $farbe . ' .haus-innen'] ?? [], $farbe . ' Kopf');
    }
    // Sonst setzt keine Regel eine Höchstbreite für main oder den Kopf.
    $bekannt = ['main', '.haus-innen', 'body.leitung main', 'body.leitung .haus-innen', 'body.leitung.breit main', 'body.leitung.breit .haus-innen',
        'body.ampel-gruen main', 'body.ampel-gruen .haus-innen', 'body.ampel-gelb main', 'body.ampel-gelb .haus-innen', 'body.ampel-rot main', 'body.ampel-rot .haus-innen',
        'body.seite-tag main', 'body.seite-tag .haus-innen', 'body.seite-kinder main', 'body.seite-kinder .haus-innen',
        'body.seite-einstellungen main', 'body.seite-einstellungen .haus-innen', 'body.seite-technik main', 'body.seite-technik .haus-innen'];
    gleich([], array_values(array_diff(array_keys($breit + $handy), $bekannt)), 'Keine weitere Regel für die Breite');

    // Die Anmelde-Seiten tragen nur „leitung“: keine Seiten-Klasse, die sie breit macht.
    $nb = neueApp();
    $ansicht = new Ansicht($nb, desktopJetzt(), str_repeat('a', 64));
    $anmelden = [
        'Anmeldung der Leitung' => $ansicht->adminAnmeldung(null),
        'Erstes Passwort der Leitung' => $ansicht->adminErsterStart(true, null),
        'Leitung noch nicht eingerichtet' => $ansicht->adminErsterStart(false, null),
        'Anmeldung der Technik' => $ansicht->technikAnmeldung(null),
        'Erster Start der Technik' => $ansicht->technikErsterStart(true, null),
        'Technik noch nicht eingerichtet' => $ansicht->technikErsterStart(false, null),
    ];
    foreach ($anmelden as $was => $html) {
        desktopHat('<body class="leitung">', $html, $was);
    }
});

test('public/ enthält keine neue Datei', function (): void {
    $dateien = array_map('basename', glob(nb_wurzel() . '/public/*') ?: []);
    sort($dateien);
    // Dazu kopieren.js, das kleine eigene Skript für „Kopieren“ in der Karte „Link für die Eltern“.
    // Dazu hinweis.js, das kleine eigene Skript für den Hinweis auf den Rundgang oben auf der Eltern-Seite.
    // Das Logo liegt im Ordner der Kita, nicht mehr hier.
    gleich(['app.css', 'hinweis.js', 'index.php', 'kalender.js', 'kopieren.js', 'robots.txt'], $dateien);
});
