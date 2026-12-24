<?php
// „So geht's“ je Rolle: eine zugeklappte Zeile mit kurzen, nummerierten Schritten.
//
// - Eltern: bei Grün, Gelb und Rot unten, vor „Fragen und Antworten“ und vor
//   „Mitteilung aufs Handy bei Rot“, im Stil dieser beiden (Karte mit Klappe).
// - Leitung: nur auf der Seite „Tag“, direkt unter dem Satz zum Zweck; zwei Teile
//   „Einmal einrichten“ und „Im Alltag“, dazu der Satz zum „?“.
// - Technik: oben auf der Seite, „Einrichten in 5 Schritten“, dazu das vergessene Passwort.
// - Je Teil 4 bis 6 Schritte, du-Form, keine förmliche Anrede.
// - Jeder Name in „…“ steht so auch in der App (Knopf, Reiter, Karte).
// - Zahlen und Uhrzeiten kommen aus den Einstellungen.
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher.

declare(strict_types=1);

function soGehtsJetzt(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
}

/** Ein Tag in der Zukunft (Werktag egal): bleibt offen, egal wann der Test läuft. */
function soGehtsDatum(int $tage = 2): string
{
    return soGehtsJetzt()->modify('+' . $tage . ' days')->format('Y-m-d');
}

function soGehtsAnsicht(Notbetreuung $nb): Ansicht
{
    return new Ansicht($nb, soGehtsJetzt(), str_repeat('a', 64));
}

function soGehtsXpath(string $html): DOMXPath
{
    $doc = new DOMDocument();
    $alt = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($alt);
    return new DOMXPath($doc);
}

function soGehtsKlasse(string $klasse): string
{
    return 'contains(concat(" ", normalize-space(@class), " "), " ' . $klasse . ' ")';
}

/** Die eine Zeile „So geht's“ einer Seite; prüft: genau eine, zugeklappt, Überschrift. */
function soGehtsZeile(string $html, string $was): DOMElement
{
    $x = soGehtsXpath($html);
    $zeilen = $x->query('//section[' . soGehtsKlasse('so-gehts') . ']');
    gleich(1, $zeilen->length, $was . ': genau eine Zeile „So geht\'s“');
    $zeile = $zeilen->item(0);
    $klappe = $x->query('./details[' . soGehtsKlasse('klappe') . ']', $zeile);
    gleich(1, $klappe->length, $was . ': eine Klappe');
    wahr(!$klappe->item(0)->hasAttribute('open'), $was . ': zugeklappt');
    gleich(Ansicht::SO_GEHTS, trim($x->query('./summary/h2', $klappe->item(0))->item(0)->textContent), $was . ': Überschrift');
    return $zeile;
}

/** Text der Zeile ohne Zeilenumbrüche. */
function soGehtsText(DOMElement $zeile): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $zeile->textContent));
}

/** Die Schritte je Teil. @return array<int,int> Anzahl Schritte je <ol> */
function soGehtsSchritte(DOMElement $zeile): array
{
    $anzahl = [];
    foreach ($zeile->getElementsByTagName('ol') as $ol) {
        $anzahl[] = $ol->getElementsByTagName('li')->length;
    }
    return $anzahl;
}

/**
 * Die Seite ohne die Zeile „So geht's“ und ohne die anderen Texte, die Knöpfe nur nennen (Fragen und Antworten,
 * Schritte für Ntfy, die „?“-Fenster): zum Prüfen, ob die genannten Namen wirklich auf der Seite stehen.
 */
function soGehtsOhneZeile(string $html): string
{
    return (string) preg_replace([
        '~<section class="(karte )?so-gehts">.*?</section>~s',
        '~<div class="fragen">.*?</section>~s',
        '~(<section class="karte ntfy-anleitung">.*?</summary>).*?</section>~s',
        '~<div class="hilfe"[^>]*>.*?</div>~s',
    ], ['', '', '$1', ''], $html);
}

/** Die Namen in „…“ einer Zeile, ohne ein „ …“ am Ende. @return array<int,string> */
function soGehtsNamen(string $text): array
{
    preg_match_all('/„([^“]+)“/u', $text, $m);
    return array_values(array_unique(array_map(static function (string $name): string {
        return trim((string) preg_replace('/\s*…$/u', '', $name));
    }, $m[1])));
}

function soGehtsEnthaelt(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) !== false, ($was !== '' ? $was . ': ' : '') . zeige($nadel) . ' fehlt in ' . zeige(substr($text, 0, 600)));
}

function soGehtsNicht(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) === false, ($was !== '' ? $was . ': ' : '') . zeige($nadel) . ' darf nicht vorkommen');
}

function soGehtsFoermlich(string $text, string $was): void
{
    wahr(preg_match('/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u', $text, $m) !== 1, $was . ': keine förmliche Anrede' . (isset($m[0]) ? ' („' . $m[0] . '“)' : ''));
    wahr(preg_match('/\b(du|dein|deine|deinem|deinen|deiner|dir|dich)\b/u', $text) === 1, $was . ': duzt');
}

/** Eine App mit roten Tagen: U3 heute+2 und heute+3 (Tauschen geht), Eltern-Mail und Ntfy nach Wunsch. */
function soGehtsRoteApp(string $art = 'sofort', bool $ntfy = true): array
{
    $nb = neueApp();
    $nb->setzeZufall(losQuelle(11));
    $ids = beispielKinder($nb, 6, 6, 14);
    $nb->setzeVergabe($art, 60);
    if ($ntfy) {
        $nb->setzeNtfySender(static function (): void {
        });
        $nb->setzeNtfyServer('', 'beispiel-thema', '', false, soGehtsJetzt());
        $nb->setzeNtfyLeitung(true, 'Notbetreuung', soGehtsJetzt());
    }
    $tag = $nb->ausloesen(soGehtsDatum(2), 'U3', 4, soGehtsJetzt());
    $nb->ausloesen(soGehtsDatum(3), 'U3', 4, soGehtsJetzt());
    return [$nb, $ids, $tag];
}

test('Eltern: „So geht\'s“ bei Grün, Gelb und Rot, zugeklappt, vor „Fragen und Antworten“ und „Mitteilung aufs Handy“', function (): void {
    [$nb, $ids, $tag] = soGehtsRoteApp();
    $heute = soGehtsJetzt()->format('Y-m-d');
    $gruen = soGehtsDatum(5);
    $gelb = soGehtsDatum(6);
    $nb->setzeGelb($gelb, true, 'Vielleicht', $heute);
    $mitPlatz = mitPlatz($nb, $tag, 'sicher');
    $seiten = [
        'Grün' => soGehtsAnsicht($nb)->eltern('/', $gruen, $heute, [], [], null),
        'Gelb' => soGehtsAnsicht($nb)->eltern('/', $gelb, $heute, [], [], null),
        'Rot ohne Auswahl' => soGehtsAnsicht($nb)->eltern('/', soGehtsDatum(2), $heute, [soGehtsDatum(2)], [], null),
        'Rot mit Kind' => soGehtsAnsicht($nb)->eltern('/', soGehtsDatum(2), $heute, [soGehtsDatum(2)], [$mitPlatz[0]], null),
    ];
    foreach ($seiten as $was => $html) {
        $zeile = soGehtsZeile($html, $was);
        wahr(strpos($zeile->getAttribute('class'), 'karte') !== false, $was . ': eine Karte wie „Fragen und Antworten“');
        $stelle = strpos($html, '<section class="karte so-gehts">');
        $faq = strpos($html, '<section class="karte faq">');
        $ntfy = strpos($html, '<section class="karte ntfy-anleitung">');
        wahr($faq !== false && $ntfy !== false, $was . ': Fragen und Antworten und Mitteilung aufs Handy stehen da');
        wahr($stelle < $faq && $faq < $ntfy, $was . ': „So geht\'s“ vor „Fragen und Antworten“, die vor „Mitteilung aufs Handy“');
        $schritte = soGehtsSchritte($zeile);
        gleich(1, count($schritte), $was . ': ein Teil');
        wahr($schritte[0] >= 4 && $schritte[0] <= 6, $was . ': 4 bis 6 Schritte, nicht ' . $schritte[0]);
        $text = soGehtsText($zeile);
        soGehtsFoermlich($text, $was);
        foreach (['Grün', 'Gelb', 'Rot', 'Link', '„Platz abgeben“', '„Platz tauschen …“', '„Platz direkt weitergeben an …“', '„Freien Platz nehmen“'] as $teil) {
            wahr(strpos($text, $teil) !== false, $was . ': ' . zeige($teil) . ' in ' . zeige($text));
        }
        // Der letzte Schritt springt zur Mitteilung aufs Handy; die Stelle gibt es genau einmal.
        gleich(1, substr_count($html, 'id="' . Ansicht::NTFY_ANKER . '"'), $was . ': Sprungziel einmal');
        $x = soGehtsXpath($html);
        $sprung = $x->query('//section[' . soGehtsKlasse('so-gehts') . ']//li[last()]/a[@href="#' . Ansicht::NTFY_ANKER . '"]');
        gleich(1, $sprung->length, $was . ': Sprung im letzten Schritt');
        gleich('„Mitteilung aufs Handy bei Rot“', $sprung->item(0)->textContent);
        wahr(stripos($html, 'hilfe') === false, $was . ': kein Hilfe-„?“ auf der Eltern-Seite');
    }
});

test('Eltern: jeder Knopf, den „So geht\'s“ nennt, steht so auf der Seite', function (): void {
    $heute = soGehtsJetzt()->format('Y-m-d');
    $datum = soGehtsDatum(2);
    // Sofort: mit Platz (abgeben, tauschen, weitergeben), ohne Platz bei einem freien Platz (nehmen).
    [$nb, , $tag] = soGehtsRoteApp('sofort');
    $sicher = mitPlatz($nb, $tag, 'sicher');
    $nb->schritt($tag, $sicher[1], 'abgabe', 'eltern', soGehtsJetzt());
    $ohne = [];
    foreach ($nb->uebersicht((array) $nb->tagNachId($tag))['kinder'] as $kind) {
        // Ohne Platz auch am Tag danach: sonst steht wegen der roten Strecke statt des Knopfs ein Satz.
        if ($kind['stand'] === 'ohne' && !in_array((int) $kind['id'], mitPlatz($nb, (int) $nb->tag(soGehtsDatum(3), 'U3')['id']), true)) {
            $ohne[] = (int) $kind['id'];
        }
    }
    $seiten = [
        soGehtsAnsicht($nb)->eltern('/', $datum, $heute, [$datum], [$sicher[0]], null),
        soGehtsAnsicht($nb)->eltern('/', $datum, $heute, [$datum], [$ohne[0]], null),
    ];
    // Losen: das Anmelden läuft.
    [$nb2, , $tag2] = soGehtsRoteApp('losen');
    $ohne2 = [];
    foreach ($nb2->uebersicht((array) $nb2->tagNachId($tag2))['kinder'] as $kind) {
        if ($kind['stand'] === 'ohne') {
            $ohne2[] = (int) $kind['id'];
        }
    }
    $losen = soGehtsAnsicht($nb2)->eltern('/', $datum, $heute, [$datum], [$ohne2[0]], null);
    $seiten[] = $losen;
    $text = soGehtsText(soGehtsZeile($seiten[0], 'Sofort')) . ' ' . soGehtsText(soGehtsZeile($losen, 'Losen'));
    $namen = soGehtsNamen($text);
    wahr(count($namen) >= 7, 'Es werden Knöpfe genannt (' . implode(', ', $namen) . ')');
    $alle = implode(' ', array_map('soGehtsOhneZeile', $seiten));
    foreach ($namen as $name) {
        wahr(strpos($alle, htmlspecialchars($name, ENT_QUOTES, 'UTF-8')) !== false, 'Steht auf der Seite: ' . zeige($name));
    }
});

test('Eltern: Art der Vergabe, „Anmelden bis“, Mail, Ntfy und versteckte Namen ändern den Text', function (): void {
    $heute = soGehtsJetzt()->format('Y-m-d');
    $text = static function (Notbetreuung $nb, bool $versteckt = false): string {
        $nb->setzeNamenVerstecken($versteckt);
        return soGehtsText(soGehtsZeile(soGehtsAnsicht($nb)->eltern('/', soGehtsDatum(5), soGehtsJetzt()->format('Y-m-d'), [], [], null), 'Grün'));
    };
    $nb = neueApp();
    beispielKinder($nb, 2, 2, 2);
    $t = $text($nb);
    wahr(strpos($t, '„Freien Platz nehmen“') !== false && strpos($t, 'anmelden') === false, 'Sofort: nehmen, kein Anmelden');
    wahr(strpos($t, 'schickt dir die Leitung den Link') !== false, 'Ohne Mail: die Leitung schickt den Link');
    wahr(strpos($t, 'Mitteilung aufs Handy') === false, 'Ohne Ntfy kein Hinweis darauf');
    gleich([5], soGehtsSchritte(soGehtsZeile(soGehtsAnsicht($nb)->eltern('/', soGehtsDatum(5), $heute, [], [], null), 'Grün')), 'Ohne Ntfy 5 Schritte');
    wahr(strpos($t, 'Wähl bei „Mein Kind“ dein Kind aus') !== false, 'Namen sichtbar: auswählen');
    wahr(strpos($text($nb, true), 'Gib bei „Mein Kind“ den Vornamen deines Kindes ein') !== false, 'Namen versteckt: eintippen');

    $nb->setzeVergabe('losen', 45, 'minuten');
    $t = $text($nb);
    wahr(strpos($t, '„Für einen freien Platz anmelden“') !== false && strpos($t, 'Freien Platz nehmen') === false, 'Losen: anmelden');
    wahr(strpos($t, 'üblich 45 Minuten lang nach dem Auslösen') !== false, 'Minuten aus den Einstellungen: ' . $t);
    $nb->setzeVergabe('reihe', 45, 'uhrzeit', '08:30');
    wahr(strpos($text($nb), 'üblich bis 08:30 Uhr') !== false, '„Anmelden bis“ mit fester Uhrzeit aus den Einstellungen');
    $nb->setzeVergabe('reihe', 45, 'uhrzeit', '10:15');
    wahr(strpos($text($nb), 'üblich bis 10:15 Uhr') !== false, 'Eine geänderte Uhrzeit erscheint im Text');

    $nb->setzeMailSender(static function (): void {
    });
    $nb->setzeMailServer('smtp.example.org', '587', 'starttls', '', '', false, soGehtsJetzt());
    $nb->setzeMailLeitung('Kita Beispiel', 'leitung@example.org', 'eltern@example.org', '', Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, soGehtsJetzt());
    wahr(strpos($text($nb), 'Bei Rot kommt der Link des Tages per Mail.') !== false, 'Mit Mail an die Eltern: per Mail');
});

test('Leitung: „So geht\'s“ nur auf „Tag“, direkt unter dem Satz zum Zweck, zwei Teile', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 3, 3, 3);
    $heute = soGehtsJetzt()->format('Y-m-d');
    $tag = soGehtsAnsicht($nb)->adminTag(soGehtsDatum(), $heute, null);
    $zeile = soGehtsZeile($tag, 'Tag');
    wahr(strpos($zeile->getAttribute('class'), 'karte') === false, 'Keine Karte: Karten der Leitung tragen ein „?“');
    $zweck = '<p class="seite-zweck">' . e(Ansicht::seitenZweck()['tag']) . '</p>';
    soGehtsEnthaelt($zweck . '<section class="so-gehts">', $tag, 'Direkt unter dem Satz zum Zweck');
    wahr(strpos($tag, '<section class="so-gehts">') < strpos($tag, '<section class="karte'), 'Vor der ersten Karte');
    $teile = [];
    foreach ($zeile->getElementsByTagName('h3') as $h3) {
        $teile[] = trim($h3->textContent);
    }
    gleich(['Einmal einrichten', 'Im Alltag'], $teile);
    foreach (soGehtsSchritte($zeile) as $i => $anzahl) {
        wahr($anzahl >= 4 && $anzahl <= 6, $teile[$i] . ': 4 bis 6 Schritte, nicht ' . $anzahl);
    }
    $text = soGehtsText($zeile);
    soGehtsFoermlich($text, 'Leitung');
    soGehtsEnthaelt('Das ? an jeder Karte erklärt sie genauer.', $text);
    foreach (['„Kinder“', '„Einstellungen“', '„Eltern-Passwort“', '„Team-Link anlegen“', '„Abwesend“', '„Ampel auf Gelb schalten“', '„U3 auslösen“', '„Ü3 auslösen“',
        '„Plätze“', '„Rot aufheben“', '„Tag sperren und zählen“'] as $teil) {
        soGehtsEnthaelt($teil, $text, 'Leitung nennt');
    }
    soGehtsNicht('Kalender', $text, 'Der Reiter heißt „Abwesend“');
    foreach (['kinder' => soGehtsAnsicht($nb)->adminKinder(null), 'kalender' => soGehtsAnsicht($nb)->adminKalender($heute, null),
        'einstellungen' => soGehtsAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null)] as $seite => $html) {
        soGehtsNicht('so-gehts', $html, $seite . ': nur auf „Tag“');
    }
});

test('Leitung: jeder Name, den „So geht\'s“ nennt, steht so auf ihren Seiten', function (): void {
    $heute = soGehtsJetzt()->format('Y-m-d');
    $nb = neueApp();
    beispielKinder($nb, 6, 6, 6);
    $seiten = [
        soGehtsAnsicht($nb)->adminTag(soGehtsDatum(), $heute, null), // noch nicht ausgelöst: Gelb, U3 auslösen, Ü3 auslösen
        soGehtsAnsicht($nb)->adminKinder(null),
        soGehtsAnsicht($nb)->adminKalender($heute, null),
        soGehtsAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null), // noch ohne Team-Link: „Team-Link anlegen“
    ];
    $text = soGehtsText(soGehtsZeile($seiten[0], 'Tag'));
    $nb->ausloesen(soGehtsDatum(), 'U3', 4, soGehtsJetzt());
    $seiten[] = soGehtsAnsicht($nb)->adminTag(soGehtsDatum(), $heute, null); // ausgelöst: Plätze, Rot aufheben, Tag sperren und zählen
    $alle = implode(' ', array_map('soGehtsOhneZeile', $seiten));
    $namen = soGehtsNamen($text);
    wahr(count($namen) >= 10, 'Es werden Namen genannt (' . implode(', ', $namen) . ')');
    foreach ($namen as $name) {
        wahr(strpos($alle, htmlspecialchars($name, ENT_QUOTES, 'UTF-8')) !== false, 'Steht auf den Seiten der Leitung: ' . zeige($name));
    }
});

test('Leitung: Plätze, Schließzeit und Mail kommen aus den Einstellungen', function (): void {
    $nb = neueApp();
    $nb->setzeSchliesszeit('17:30');
    $nb->setzeVorgabePlaetze('U3', 7);
    $nb->setzeVorgabePlaetze('UE3', 9);
    $teile = soGehtsAnsicht($nb)->soGehtsTexte()['leitung']['teile'];
    $text = implode(' ', array_merge(...array_values($teile)));
    soGehtsEnthaelt('zurzeit 7 für U3 und 9 für Ü3', $text);
    soGehtsEnthaelt('zurzeit 17:30 Uhr', $text);
    soGehtsEnthaelt('um 17:30 Uhr von selbst', $text);
    soGehtsEnthaelt('du schickst den Eltern den Link', $text, 'Ohne Mail');
    $nb->setzeSchliesszeit('16:45');
    $teile = soGehtsAnsicht($nb)->soGehtsTexte()['leitung']['teile'];
    soGehtsEnthaelt('um 16:45 Uhr von selbst', implode(' ', array_merge(...array_values($teile))), 'Neue Schließzeit');
});

test('Technik: „So geht\'s“ oben, „Einrichten in 5 Schritten“, jeder genannte Abschnitt steht auf der Seite', function (): void {
    $nb = neueApp();
    $stand = ['version' => NB_VERSION, 'eingespielt' => '', 'datenbank_stand' => $nb->datenbankStand(), 'php' => PHP_VERSION,
        'groesse' => 0, 'geschlossen' => null, 'fehler' => []];
    $html = soGehtsAnsicht($nb)->technik($stand, 'http://notbetreuung.test/', null);
    $zeile = soGehtsZeile($html, 'Technik');
    wahr(strpos($html, '<section class="so-gehts">') < strpos($html, '<section class="karte'), 'Oben, vor der ersten Karte');
    gleich('Einrichten in 5 Schritten', trim($zeile->getElementsByTagName('h3')->item(0)->textContent));
    gleich([5], soGehtsSchritte($zeile));
    $text = soGehtsText($zeile);
    soGehtsFoermlich($text, 'Technik');
    soGehtsEnthaelt('Hat die Leitung ihr Passwort vergessen, setzt du es hier neu', $text);
    $namen = soGehtsNamen($text);
    gleich(['Adresse für die Eltern', 'Mail (SMTP)', 'Ntfy', 'Logo', 'Farben', 'Passwort der Leitung neu setzen'], $namen);
    foreach ($namen as $name) {
        soGehtsEnthaelt('<h2>' . e($name) . '</h2>', soGehtsOhneZeile($html), 'Abschnitt auf der Seite');
    }
    soGehtsEnthaelt('Datensicherung', $text);
});

test('Die Texte: keine förmliche Anrede, kein „?“-Fenster, ohne Skript', function (): void {
    foreach ([false, true] as $versteckt) {
        foreach ([['' => 'sofort'], ['' => 'losen'], ['U3' => 'sofort', 'Ü3' => 'reihe']] as $arten) {
            foreach (soGehtsAnsicht(neueApp())->soGehtsTexte($versteckt, $arten) as $rolle => $text) {
                $alles = $text['schluss'];
                foreach ($text['teile'] as $schritte) {
                    $alles .= ' ' . implode(' ', $schritte);
                }
                soGehtsFoermlich($alles, $rolle);
            }
        }
    }
    $nb = neueApp();
    $html = soGehtsAnsicht($nb)->adminTag(soGehtsDatum(), soGehtsJetzt()->format('Y-m-d'), null);
    preg_match('~<section class="so-gehts">.*?</section>~s', $html, $m);
    wahr(isset($m[0]) && strpos($m[0], 'popover') === false && strpos($m[0], '<script') === false && strpos($m[0], 'onclick') === false, 'Nur <details>, kein Skript');
});

test('Demo (Regel 9): die drei Zeilen „So geht’s“ sind zu sehen, die Startseiten weisen darauf hin', function (): void {
    $demo = nb_wurzel() . '/docs/demo/';
    $lesen = static function (string $datei) use ($demo): string {
        wahr(is_file($demo . $datei), 'docs/demo/' . $datei . ' gibt es');
        return (string) file_get_contents($demo . $datei);
    };
    $h2 = '<h2>' . e(Ansicht::SO_GEHTS) . '</h2>';
    foreach (['index.html' => 'karte so-gehts', 'leitung-tag.html' => 'so-gehts', 'technik.html' => 'so-gehts'] as $datei => $klasse) {
        $html = $lesen($datei);
        gleich(1, substr_count($html, '<section class="' . $klasse . '">'), $datei . ': die Zeile einmal');
        soGehtsEnthaelt($h2, $html, $datei);
    }
    soGehtsNicht('so-gehts', $lesen('leitung-kinder.html'), 'Leitung nur auf „Tag“');
    soGehtsNicht('so-gehts', $lesen('team.html'), 'Team-Seite unverändert');
    // Die Startseiten nennen „So geht’s“ in „Probier mal“ (statt der früheren Rundgänge).
    soGehtsEnthaelt('„So geht’s“', $lesen('index.html'), 'Eltern-Start: „Probier mal“ nennt „So geht’s“');
    soGehtsEnthaelt('Öffne „So geht’s“ auf der Seite „Tag“ und auf der Seite „Technik“.', $lesen('leitung-tag.html'), 'Leitung-Start: „Probier mal“ nennt „So geht’s“');
});
