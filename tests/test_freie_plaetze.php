<?php
// Vergabe der freien Plätze umschaltbar: Sofort, Losen, Der Reihe nach.
//
// - „Sofort“ (Vorgabe) verhält sich wie bisher; ein Tag ohne Angabe gilt als „Sofort“.
// - „Losen“ und „Der Reihe nach“: Anmelden und Zurücknehmen bis zum Ende des Anmeldens,
//   in der Zeit nimmt niemand einen freien Platz sofort; dann wird genau einmal vergeben.
// - Gleich viele oder weniger Anmeldungen als Plätze: alle. Mehr: Los bzw. Zähler, letzter Platz, Los.
// - Danach gilt „wer zuerst kommt“, auch für übrige Plätze. Abgeben und Weitergeben bleiben.
// - Umschalten ändert keinen laufenden Tag. Versteckte Namen bleiben versteckt.
// - Das Los ist im Test steuerbar, in der App random_int.
//
// Nur erfundene Namen.

declare(strict_types=1);

const FP_FOERMLICH = '/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u';

/** Eine Quelle für das Los mit festem Startwert (kleiner Zufallsgenerator, unabhängig von PHP). */
function fpZufall(int $start): callable
{
    $stand = $start;
    return static function (int $min, int $max) use (&$stand): int {
        $stand = ($stand * 1103515245 + 12345) % 2147483648;
        return $min + intdiv($stand, 65536) % ($max - $min + 1);
    };
}

function fpCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

function fpStand(Notbetreuung $nb, int $tagId, int $kindId): string
{
    foreach ($nb->uebersicht($nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((int) $kind['id'] === $kindId) {
            return (string) $kind['stand'];
        }
    }
    return '';
}

function fpHat(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) !== false, ($was !== '' ? $was . ': ' : '') . 'erwartet ' . zeige($nadel));
}

function fpNicht(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) === false, ($was !== '' ? $was . ': ' : '') . zeige($nadel) . ' darf nicht vorkommen');
}

function fpDuzt(string $html, string $was): void
{
    $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (preg_match(FP_FOERMLICH, $text, $m) === 1) {
        throw new Fehlschlag($was . ': förmliche Anrede „' . $m[0] . '“');
    }
}

/** @return array<string,int> Status der Anmeldungen je Kind */
function fpAnmeldungen(Notbetreuung $nb, int $tagId): array
{
    $status = [];
    foreach ($nb->anmeldungen($tagId) as $a) {
        $status[(int) $a['kind_id']] = (string) $a['status'];
    }
    return $status;
}

function fpVergabeZeilen(Notbetreuung $nb, int $tagId): int
{
    $n = 0;
    foreach ($nb->verlauf($tagId) as $eintrag) {
        if ((string) $eintrag['aktion'] === 'vergabe') {
            $n++;
        }
    }
    return $n;
}

/**
 * U3 mit 16 Kindern (Eulen, Igel) und 12 Plätzen: 10 sichere Plätze, 2 freie, 6 Kinder ohne Platz.
 * Ausgelöst am 02.12.2026 um 07:00, Anmelden bis 08:00 (Vorgabe 60 Minuten).
 *
 * @return array{0:Notbetreuung,1:array,2:int,3:array<int,int>,4:array<int,int>}
 */
function fpTag(string $art, int $start = 7, int $plaetze = 12): array
{
    $nb = neueApp();
    $ids = beispielKinder($nb, 8, 8, 4);
    $nb->setzeVergabe($art, 60);
    $nb->setzeZufall(fpZufall($start));
    $tag = $nb->ausloesen('2026-12-02', 'U3', $plaetze, zeit('2026-12-02 07:00'));
    return [$nb, $ids, $tag, mitPlatz($nb, $tag, 'sicher'), mitPlatz($nb, $tag, 'ohne')];
}

// ------------------------------------------------------------- Sofort

test('Sofort ist die Vorgabe: Auslösen wie bisher, freie Plätze sofort, kein Anmelden; ein Tag ohne Angabe gilt als Sofort', function (): void {
    $db = nb_db_oeffnen(':memory:');
    $nb = new Notbetreuung($db);
    $nb->setzeNamenVerstecken(false); // die Fragen und Antworten mit sichtbaren Namen (neue Datenbank: versteckt)
    gleich('sofort', $nb->vergabeArt(), 'Vorgabe');
    gleich(60, $nb->anmeldenMinuten(), 'Vorgabe Minuten');
    beispielKinder($nb, 8, 8, 4);
    $jetzt = zeit('2026-12-02 07:00');
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, $jetzt);
    $zeile = $nb->tagNachId($tag);
    gleich('sofort', (string) $zeile['vergabe']);
    gleich(null, $zeile['anmelden_bis'], 'kein Ende des Anmeldens');
    gleich(false, $nb->anmeldenLaeuft($zeile));
    $ohne = mitPlatz($nb, $tag, 'ohne');
    $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', $jetzt);
    gleich('not', fpStand($nb, $tag, $ohne[0]), 'Wer zuerst kommt, bekommt den Platz');
    wahr(strpos(wirft(function () use ($nb, $tag, $ohne, $jetzt) {
        $nb->anmelden($tag, $ohne[1], $jetzt);
    }), 'kein Anmelden') !== false, 'Anmelden gibt es bei Sofort nicht');
    wirft(function () use ($nb, $tag, $jetzt) {
        $nb->jetztVergeben($tag, $jetzt);
    }, 'Nichts zu vergeben');

    // Eltern-Seite: wie bisher
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->eltern('/', '2026-12-02', '2026-12-02', [], [$ohne[1]], null);
    fpHat('1 Platz ist frei. Wer zuerst kommt, bekommt ihn.', $html);
    fpHat('Freien Platz nehmen', $html);
    fpNicht('anmelden', $html, 'Kein Anmelden');
    fpNicht('Vergabe', $html, 'Keine Vergabe');
    gleich(16, substr_count($html, '<details class="zeile">'), 'Fragen und Antworten wie bisher');

    // Ein Tag eines älteren Stands (ohne Angabe) gilt als Sofort.
    $db->exec('UPDATE tage SET vergabe = NULL');
    gleich('sofort', $nb->artVon($nb->tagNachId($tag)));
    $nb->schritt($tag, $ohne[1], 'notplatz', 'eltern', $jetzt);
    gleich('not', fpStand($nb, $tag, $ohne[1]));
    $nb->schliessen(zeit('2026-12-02 18:00'));
    gleich(1.0, zaehler($nb, $ohne[1]), 'gezählt wie bisher');
});

// ------------------------------------------------------- Losen: Anmelden

test('Losen: Anmelden und Zurücknehmen bis zum Ende; in der Zeit nimmt niemand einen freien Platz sofort; der Server prüft das Kind', function (): void {
    [$nb, $ids, $tag, $sicher, $ohne] = fpTag('losen');
    $zeile = $nb->tagNachId($tag);
    gleich('losen', (string) $zeile['vergabe']);
    gleich('2026-12-02 08:00:00', (string) $zeile['anmelden_bis'], 'Vorgabe: 60 Minuten nach dem Auslösen');
    gleich(true, $nb->anmeldenLaeuft($zeile));
    gleich(2, $nb->frei($zeile), 'Die sicheren Plätze wie bisher, 2 frei');
    gleich(10, count($sicher));
    $jetzt = zeit('2026-12-02 07:10');

    // Eltern nehmen keinen freien Platz sofort.
    $meldung = wirft(function () use ($nb, $tag, $ohne, $jetzt) {
        $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', $jetzt);
    }, 'Notplatz sofort');
    fpHat('heute um 08:00 Uhr vergeben', $meldung);
    fpHat('Melde dein Kind', $meldung);
    gleich(2, $nb->frei($nb->tagNachId($tag)));

    $nb->anmelden($tag, $ohne[0], $jetzt);
    $nb->anmelden($tag, $ohne[1], $jetzt);
    fpHat('schon angemeldet', wirft(function () use ($nb, $tag, $ohne, $jetzt) {
        $nb->anmelden($tag, $ohne[0], $jetzt);
    }));
    $nb->abmelden($tag, $ohne[1], zeit('2026-12-02 07:20'));
    gleich([$ohne[0] => true], $nb->angemeldet($tag));
    wirft(function () use ($nb, $tag, $ohne, $jetzt) {
        $nb->abmelden($tag, $ohne[1], $jetzt);
    }, 'Zweimal zurücknehmen');
    $nb->anmelden($tag, $ohne[1], zeit('2026-12-02 07:30'));
    gleich(2, count($nb->angemeldet($tag)), 'Wieder angemeldet');

    // Nur Kinder ohne Platz, nicht abwesend, nicht gestrichen, aus dem Bereich, auf der Liste.
    fpHat('hat schon einen Platz', wirft(function () use ($nb, $tag, $sicher, $jetzt) {
        $nb->anmelden($tag, $sicher[0], $jetzt);
    }));
    wirft(function () use ($nb, $tag, $ids, $jetzt) {
        $nb->anmelden($tag, $ids['fuechse'][0], $jetzt);
    }, 'Anderer Bereich');
    $nb->abwesenheitSetzen($ohne[2], '2026-12-02', '2026-12-02', 'abwesend');
    fpHat('abwesend', wirft(function () use ($nb, $tag, $ohne, $jetzt) {
        $nb->anmelden($tag, $ohne[2], $jetzt);
    }));
    $kind = $nb->kind($ohne[3]);
    $nb->kindAendern($ohne[3], (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    wirft(function () use ($nb, $tag, $ohne, $jetzt) {
        $nb->anmelden($tag, $ohne[3], $jetzt);
    }, 'Ausgetragen');
    // gestrichen: ein sicheres Kind wird gestrichen, danach kann es sich nicht anmelden
    $nb->schritt($tag, $sicher[9], 'streichen', 'leitung', $jetzt);
    fpHat('gestrichen', wirft(function () use ($nb, $tag, $sicher, $jetzt) {
        $nb->anmelden($tag, $sicher[9], $jetzt);
    }));

    // Am Ende ist Schluss, auch bevor die Vergabe gelaufen ist.
    $ende = zeit('2026-12-02 08:00');
    fpHat('vorbei', wirft(function () use ($nb, $tag, $ohne, $ende) {
        $nb->anmelden($tag, $ohne[4], $ende);
    }));
    wirft(function () use ($nb, $tag, $ohne, $ende) {
        $nb->abmelden($tag, $ohne[0], $ende);
    }, 'Zurücknehmen nach dem Ende');
    gleich(2, count($nb->angemeldet($tag)), 'Nichts geändert');
});

test('Losen: gleich viele oder weniger Anmeldungen als Plätze: alle bekommen einen; übrige Plätze nimmt danach, wer zuerst kommt', function (): void {
    [$nb, , $tag, , $ohne] = fpTag('losen');
    $nb->anmelden($tag, $ohne[0], zeit('2026-12-02 07:05'));
    gleich(0, $nb->vergabenNachholen(zeit('2026-12-02 07:59')), 'Vor dem Ende passiert nichts');
    gleich(1, $nb->vergabenNachholen(zeit('2026-12-02 08:00')), 'Zum Ende wird vergeben');
    gleich('not', fpStand($nb, $tag, $ohne[0]));
    gleich(['platz'], array_values(fpAnmeldungen($nb, $tag)));
    gleich('alle', $nb->vergabeWie($nb->tagNachId($tag)));
    gleich(1, fpVergabeZeilen($nb, $tag), 'Ein Eintrag im Verlauf');
    gleich(1, $nb->frei($nb->tagNachId($tag)), 'Ein Platz ist übrig');
    // Der übrige Platz: wer zuerst kommt
    $nb->schritt($tag, $ohne[1], 'notplatz', 'eltern', zeit('2026-12-02 08:01'));
    gleich('not', fpStand($nb, $tag, $ohne[1]));
    // Anmelden geht nicht mehr
    fpHat('schon vergeben', wirft(function () use ($nb, $tag, $ohne) {
        $nb->anmelden($tag, $ohne[2], zeit('2026-12-02 08:02'));
    }));

    // Genau so viele Anmeldungen wie Plätze
    [$nb, , $tag, , $ohne] = fpTag('losen');
    $nb->anmelden($tag, $ohne[3], zeit('2026-12-02 07:05'));
    $nb->anmelden($tag, $ohne[5], zeit('2026-12-02 07:06'));
    $nb->vergabenNachholen(zeit('2026-12-02 08:00'));
    gleich([$ohne[3], $ohne[5]], mitPlatz($nb, $tag, 'not'));
    gleich('alle', $nb->vergabeWie($nb->tagNachId($tag)));
    $html = (new Ansicht($nb, zeit('2026-12-02 08:05'), str_repeat('a', 64)))->adminTag('2026-12-02', '2026-12-02', null);
    fpHat('Alle Angemeldeten haben einen Platz bekommen.', $html);
});

test('Losen: mehr Anmeldungen als Plätze: das Los entscheidet; fester Startwert = gleiches Ergebnis; Zählen wie beim Notplatz', function (): void {
    $gewinner = [];
    foreach (range(1, 12) as $start) {
        [$nb, , $tag, , $ohne] = fpTag('losen', $start);
        foreach ($ohne as $i => $kindId) {
            $nb->anmelden($tag, $kindId, zeit('2026-12-02 07:1' . $i));
        }
        $nb->schliessen(zeit('2026-12-02 08:00'));
        $mit = mitPlatz($nb, $tag, 'not');
        gleich(2, count($mit), 'Genau die 2 freien Plätze');
        $status = fpAnmeldungen($nb, $tag);
        gleich(2, count(array_keys($status, 'platz', true)));
        gleich(4, count(array_keys($status, 'leer', true)));
        foreach ($mit as $kindId) {
            gleich('platz', $status[$kindId]);
        }
        gleich('los', $nb->vergabeWie($nb->tagNachId($tag)));
        $gewinner[$start] = $mit;
    }
    // Gleicher Startwert, gleiches Ergebnis
    [$nb, , $tag, , $ohne] = fpTag('losen', 5);
    foreach ($ohne as $i => $kindId) {
        $nb->anmelden($tag, $kindId, zeit('2026-12-02 07:1' . $i));
    }
    $nb->schliessen(zeit('2026-12-02 08:00'));
    gleich($gewinner[5], mitPlatz($nb, $tag, 'not'), 'Fester Startwert');
    // Verschiedene Startwerte: das Los trifft verschiedene Kinder
    $alle = [];
    foreach ($gewinner as $mit) {
        $alle = array_merge($alle, $mit);
    }
    wahr(count(array_unique($alle)) > 2, 'Das Los wählt nicht immer dieselben');

    // Verlauf der Leitung: wer angemeldet war, wie vergeben wurde, die Reihenfolge
    $html = (new Ansicht($nb, zeit('2026-12-02 08:05'), str_repeat('a', 64)))->adminTag('2026-12-02', '2026-12-02', null);
    fpHat('Vergabe der freien Plätze · U3', $html);
    fpHat('das Los hat entschieden', $html);
    fpHat('<ol class="reihenfolge">', $html);
    gleich(2, substr_count($html, '· Platz bekommen</li>'));
    gleich(4, substr_count($html, '· leer ausgegangen</li>'));
    foreach ($ohne as $kindId) {
        fpHat('<strong>' . e(nb_kindname($nb->kind($kindId))) . '</strong>', $html, 'Jedes angemeldete Kind steht im Verlauf');
    }
    fpHat('freien Platz bei der Vergabe bekommen <span class="leise">· Vergabe</span>', $html);

    // Wer leer ausgeht, sieht einen freundlichen Satz; wer gewonnen hat, sieht es auch.
    $leer = array_values(array_diff($ohne, $gewinner[5]));
    $ansicht = new Ansicht($nb, zeit('2026-12-02 08:05'), str_repeat('a', 64));
    $eltern = $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], [$leer[0]], null);
    fpHat('hat es diesmal leider nicht gereicht', $eltern);
    fpHat('Die freien Plätze wurden heute um 08:00 Uhr vergeben', $eltern);
    fpDuzt($eltern, 'Eltern nach der Vergabe');
    fpHat('einen freien Platz bekommen', $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], [$gewinner[5][0]], null));

    // Ein Platz aus dem Los zählt wie jeder genutzte Platz; wer leer ausgeht, zählt nicht.
    $vorher = [];
    foreach ($ohne as $kindId) {
        $vorher[$kindId] = zaehler($nb, $kindId);
    }
    $nb->schliessen(zeit('2026-12-02 18:00'));
    foreach ($ohne as $kindId) {
        $plus = in_array($kindId, $gewinner[5], true) ? 1.0 : 0.0;
        gleich($vorher[$kindId] + $plus, zaehler($nb, $kindId), 'Zähler');
    }
});

// ------------------------------------------------------- Der Reihe nach

test('Der Reihe nach: der niedrigste Zähler, dann die längste Zeit ohne Platz, erst dann das Los', function (): void {
    $reihen = [];
    foreach (range(1, 16) as $start) {
        $nb = neueApp();
        $gruppe = $nb->gruppeAnlegen('Eulen', 'U3');
        for ($i = 1; $i <= 10; $i++) {
            $nb->kindAnlegen(sprintf('E%02d', $i), '', $gruppe);
        }
        // Diese fünf haben einen hohen Zähler und bekommen keinen sicheren Platz.
        $k1 = $nb->kindAnlegen('Kiefer', '', $gruppe, null);
        $k2 = $nb->kindAnlegen('Lärche', '', $gruppe, '2026-11-20');
        $k3 = $nb->kindAnlegen('Mispel', '', $gruppe, '2026-11-01');
        $k4 = $nb->kindAnlegen('Nelke', '', $gruppe, null);
        $k5 = $nb->kindAnlegen('Olive', '', $gruppe, null);
        foreach ([$k1, $k2, $k3, $k4, $k5] as $k) {
            setzeZaehler($nb, $k, 9.0);
        }
        $nb->setzeVergabe('reihe', 60);
        $nb->setzeZufall(fpZufall($start));
        $tag = $nb->ausloesen('2026-12-02', 'U3', 13, zeit('2026-12-02 07:00'));
        gleich([$k1, $k2, $k3, $k4, $k5], mitPlatz($nb, $tag, 'ohne'));
        gleich(3, $nb->frei($nb->tagNachId($tag)));
        // Jetzt die Zähler für die Vergabe: K1 2, die anderen 0.
        setzeZaehler($nb, $k1, 2.0);
        foreach ([$k2, $k3, $k4, $k5] as $k) {
            setzeZaehler($nb, $k, 0.0);
        }
        foreach ([$k1, $k2, $k3, $k4, $k5] as $i => $k) {
            $nb->anmelden($tag, $k, zeit('2026-12-02 07:1' . $i));
        }
        $nb->vergabenNachholen(zeit('2026-12-02 08:00'));
        gleich([$k3, $k4, $k5], mitPlatz($nb, $tag, 'not'), 'Gewinner bei Startwert ' . $start);
        gleich('reihe', $nb->vergabeWie($nb->tagNachId($tag)));
        $rang = [];
        foreach ($nb->anmeldungen($tag) as $a) {
            $rang[(int) $a['rang']] = (int) $a['kind_id'];
        }
        ksort($rang);
        gleich($k3, $rang[3], 'Zähler gleich, länger her als K2');
        gleich($k2, $rang[4], 'Zähler 0, letzter Platz neuer');
        gleich($k1, $rang[5], 'Der höchste Zähler zuletzt, auch wenn er noch nie einen Platz hatte');
        $reihen[] = $rang[1] === $k4 ? 'K4 vorn' : 'K5 vorn';
        // Der Zähler zur Zeit der Vergabe steht im Verlauf
        $html = (new Ansicht($nb, zeit('2026-12-02 08:05'), str_repeat('a', 64)))->adminTag('2026-12-02', '2026-12-02', null);
        fpHat('<strong>Kiefer</strong> (Eulen) <span class="leise">· Zähler 2 · zuletzt noch nie', $html);
        fpHat('<strong>Lärche</strong> (Eulen) <span class="leise">· Zähler 0 · zuletzt 20.11.2026', $html);
        fpHat('Vorn war, wer bisher am seltensten einen Platz hatte', $html);
    }
    // Bei vollem Gleichstand (K4, K5: Zähler 0, noch nie) entscheidet das Los: mal der eine, mal der andere vorn.
    gleich(['K4 vorn', 'K5 vorn'], array_values(array_unique(array_merge(['K4 vorn', 'K5 vorn'], $reihen))));
    wahr(in_array('K4 vorn', $reihen, true) && in_array('K5 vorn', $reihen, true), 'Beide Reihenfolgen kommen vor');
});

test('Vergabe als Rechnung: alle bei genug Plätzen, Los mit fester Quelle, Reihe stabil; eine falsche Quelle fällt auf', function (): void {
    $kinder = [];
    foreach ([[1, 0, null], [2, 1, null], [3, 0, '2026-11-01'], [4, 0, null]] as [$id, $z, $l]) {
        $kinder[] = ['id' => $id, 'zaehler' => $z, 'letzter_platz' => $l];
    }
    $nie = static function (int $a, int $b): int {
        throw new Fehlschlag('Bei genug Plätzen wird nicht gelost');
    };
    $e = Vergabe::verteilen($kinder, 4, 'losen', $nie);
    gleich('alle', $e['wie']);
    gleich([1, 2, 3, 4], array_column($e['reihe'], 'id'), 'In der Reihenfolge des Anmeldens');
    gleich('alle', Vergabe::verteilen($kinder, 9, 'reihe', $nie)['wie']);

    $los1 = Vergabe::verteilen($kinder, 2, 'losen', fpZufall(3));
    $los2 = Vergabe::verteilen($kinder, 2, 'losen', fpZufall(3));
    gleich('los', $los1['wie']);
    gleich(array_column($los1['reihe'], 'id'), array_column($los2['reihe'], 'id'), 'Gleicher Startwert, gleiches Los');
    $ids = array_column($los1['reihe'], 'id');
    sort($ids);
    gleich([1, 2, 3, 4], $ids, 'Jedes Kind genau einmal');

    $reihe = Vergabe::verteilen($kinder, 2, 'reihe', fpZufall(3));
    gleich('reihe', $reihe['wie']);
    $ids = array_column($reihe['reihe'], 'id');
    gleich([3, 2], [$ids[2], $ids[3]], 'Zähler 0 mit letztem Platz, dann Zähler 1');
    $vorn = [$ids[0], $ids[1]];
    sort($vorn);
    gleich([1, 4], $vorn, 'Zähler 0 und noch nie vorn');

    try {
        Vergabe::verteilen($kinder, 1, 'losen', static function (int $a, int $b): int {
            return $b + 1;
        });
        throw new Fehlschlag('Eine Zahl außerhalb des Bereichs muss auffallen');
    } catch (RuntimeException $e) {
        fpHat('außerhalb', $e->getMessage());
    }
    gleich('sofort', Vergabe::art(null));
    gleich('sofort', Vergabe::art('irgendwas'));
    gleich('reihe', Vergabe::art('reihe'));
});

test('Das Los in der App ist echt zufällig (random_int): ohne eingesetzte Quelle nicht immer dasselbe Ergebnis', function (): void {
    $quelle = (string) file_get_contents(nb_wurzel() . '/src/Notbetreuung.php');
    fpHat('return random_int($min, $max);', $quelle, 'Vorgabe der Quelle');
    $ergebnisse = [];
    for ($lauf = 0; $lauf < 25; $lauf++) {
        $nb = neueApp();
        beispielKinder($nb, 8, 8, 0);
        $nb->setzeVergabe('losen', 60);
        $tag = $nb->ausloesen('2026-12-02', 'U3', 11, zeit('2026-12-02 07:00'));
        foreach (mitPlatz($nb, $tag, 'ohne') as $kindId) {
            $nb->anmelden($tag, $kindId, zeit('2026-12-02 07:10'));
        }
        $nb->vergabenNachholen(zeit('2026-12-02 08:00'));
        $ergebnisse[] = implode(',', mitPlatz($nb, $tag, 'not'));
    }
    // 7 Angemeldete, 1 Platz: dass 25 Läufe zufällig alle gleich ausgehen, ist praktisch ausgeschlossen (1 : 7^24).
    wahr(count(array_unique($ergebnisse)) > 1, 'Verschiedene Ergebnisse');
});

// ------------------------------------------------------------ Genau einmal

test('Genau einmal: ein viel späterer Aufruf vergibt und schließt danach; ein zweiter Aufruf und „Jetzt vergeben“ tun nichts mehr', function (): void {
    [$nb, , $tag, , $ohne] = fpTag('losen');
    foreach ($ohne as $i => $kindId) {
        $nb->anmelden($tag, $kindId, zeit('2026-12-02 07:1' . $i));
    }
    // Niemand ruft die Seite auf, bis zum nächsten Morgen.
    gleich(1, $nb->schliessen(zeit('2026-12-03 09:00')), 'Der Tag wird geschlossen');
    $zeile = $nb->tagNachId($tag);
    gleich('geschlossen', (string) $zeile['status']);
    gleich('2026-12-03 09:00:00', (string) $zeile['vergeben_am'], 'Vor dem Schließen vergeben');
    $mit = mitPlatz($nb, $tag, 'not');
    gleich(2, count($mit));
    foreach ($mit as $kindId) {
        gleich(1.0, zaehler($nb, $kindId), 'Der Platz aus dem Los zählt');
    }
    gleich(2, fpVergabeZeilen($nb, $tag));
    $vorher = fpAnmeldungen($nb, $tag);

    gleich(0, $nb->schliessen(zeit('2026-12-03 09:01')));
    gleich(0, $nb->vergabenNachholen(zeit('2026-12-03 09:02')));
    fpHat('schon vergeben', wirft(function () use ($nb, $tag) {
        $nb->jetztVergeben($tag, zeit('2026-12-03 09:03'));
    }));
    gleich(2, fpVergabeZeilen($nb, $tag), 'Kein zweites Mal');
    gleich($vorher, fpAnmeldungen($nb, $tag));
    foreach ($mit as $kindId) {
        gleich(1.0, zaehler($nb, $kindId), 'Nicht doppelt gezählt');
    }
});

test('Genau einmal mit zwei Verbindungen: die zweite findet die Vergabe gemacht; sechs Prozesse gleichzeitig vergeben einmal', function (): void {
    fpCgi(); // lädt SeitenApp (Wegwerf-Ordner, räumt sich selbst auf); php-cgi selbst wird hier nicht gebraucht
    $app = new SeitenApp('');
    $pfad = $app->ordner . '/app.sqlite';
    $eins = new Notbetreuung(nb_db_oeffnen($pfad));
    beispielKinder($eins, 8, 8, 4);
    $eins->setzeVergabe('losen', 60);
    $tag = $eins->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:00'));
    foreach (mitPlatz($eins, $tag, 'ohne') as $kindId) {
        $eins->anmelden($tag, $kindId, zeit('2026-12-02 07:10'));
    }
    $zwei = new Notbetreuung(nb_db_oeffnen($pfad));
    // Beide haben den Tag gelesen, bevor vergeben wurde.
    gleich(true, $zwei->anmeldenLaeuft($zwei->tagNachId($tag)));
    gleich(true, $eins->anmeldenLaeuft($eins->tagNachId($tag)));
    $eins->jetztVergeben($tag, zeit('2026-12-02 07:30'));
    fpHat('schon vergeben', wirft(function () use ($zwei, $tag) {
        $zwei->jetztVergeben($tag, zeit('2026-12-02 07:30'));
    }));
    gleich(0, $zwei->vergabenNachholen(zeit('2026-12-02 08:00')));
    gleich(2, fpVergabeZeilen($zwei, $tag));

    // Ein zweiter Tag (Ü3: 4 + 8 Kinder, 11 Plätze, 1 frei, 2 ohne Platz), echte Prozesse gleichzeitig nach dem Ende des Anmeldens.
    $fuechse = (int) $eins->kind(beispielKinderIds($eins, 'UE3')[0])['gruppe_id'];
    for ($i = 1; $i <= 8; $i++) {
        setzeZaehler($eins, $eins->kindAnlegen(sprintf('G%02d', $i), '', $fuechse), 5.0);
    }
    $tag2 = $eins->ausloesen('2026-12-02', 'UE3', 11, zeit('2026-12-02 07:00'));
    $ohne2 = mitPlatz($eins, $tag2, 'ohne');
    gleich(1, $eins->frei($eins->tagNachId($tag2)));
    gleich(2, count($ohne2));
    foreach ($ohne2 as $kindId) {
        $eins->anmelden($tag2, $kindId, zeit('2026-12-02 07:10'));
    }
    $code = 'require ' . var_export(nb_wurzel() . '/src/start.php', true) . ';'
        . '$nb = new Notbetreuung(nb_db_oeffnen(' . var_export($pfad, true) . '));'
        . 'echo $nb->vergabenNachholen(new DateTimeImmutable("2026-12-02 08:30", new DateTimeZone("Europe/Berlin")));';
    $laeufe = [];
    for ($i = 0; $i < 6; $i++) {
        $rohre = [];
        $lauf = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
        wahr(is_resource($lauf), 'Prozess startet');
        $laeufe[] = [$lauf, $rohre];
    }
    $summe = 0;
    foreach ($laeufe as [$lauf, $rohre]) {
        $aus = (string) stream_get_contents($rohre[1]);
        $fehler = (string) stream_get_contents($rohre[2]);
        fclose($rohre[1]);
        fclose($rohre[2]);
        proc_close($lauf);
        gleich('', trim($fehler), 'Keine Fehlerausgabe');
        $summe += (int) trim($aus);
    }
    gleich(1, $summe, 'Von sechs gleichzeitigen Aufrufen vergibt genau einer');
    $drei = new Notbetreuung(nb_db_oeffnen($pfad));
    gleich(1, fpVergabeZeilen($drei, $tag2), 'Ein Platz, ein Eintrag');
    gleich(1, count(mitPlatz($drei, $tag2, 'not')));
    $raenge = array_column($drei->anmeldungen($tag2), 'rang');
    sort($raenge);
    gleich(range(1, count($ohne2)), array_map('intval', $raenge), 'Jeder Rang genau einmal');
});

/** @return array<int,int> Kinder eines Bereichs */
function beispielKinderIds(Notbetreuung $nb, string $bereich): array
{
    return array_map('intval', array_column($nb->kinder($bereich), 'id'));
}

// ------------------------------------------ Abgeben und Weitergeben im Fenster

test('Während des Anmeldens: Abgeben vergrößert die Vergabe, Weitergeben an ein angemeldetes Kind erledigt seine Anmeldung', function (): void {
    [$nb, , $tag, $sicher, $ohne] = fpTag('losen');
    $jetzt = zeit('2026-12-02 07:10');
    foreach ([0, 1, 2, 3] as $i) {
        $nb->anmelden($tag, $ohne[$i], $jetzt);
    }
    // Abgeben: der Platz kommt zu den freien Plätzen, die vergeben werden.
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', $jetzt);
    gleich(3, $nb->frei($nb->tagNachId($tag)));
    // Den eigenen, gerade abgegebenen Platz kann man wieder nehmen; einen anderen freien nicht.
    $nb->schritt($tag, $sicher[1], 'abgabe', 'eltern', $jetzt);
    $nb->schritt($tag, $sicher[1], 'notplatz', 'eltern', $jetzt);
    gleich('sicher', fpStand($nb, $tag, $sicher[1]), 'Der eigene Platz ist wieder da (wie bisher bei „Platz doch wieder nehmen“)');
    gleich(3, $nb->frei($nb->tagNachId($tag)));
    // Tauschen: ein sicheres Kind gibt direkt an ein angemeldetes weiter.
    $nb->weitergeben($tag, $sicher[2], $ohne[0], 'eltern', $jetzt);
    gleich('not', fpStand($nb, $tag, $ohne[0]));
    gleich('erledigt', fpAnmeldungen($nb, $tag)[$ohne[0]], 'Die Anmeldung ist erledigt');
    gleich(3, $nb->frei($nb->tagNachId($tag)), 'Weitergeben ändert die freien Plätze nicht');
    // Die Leitung gibt einem angemeldeten Kind einen Platz: auch erledigt.
    $nb->schritt($tag, $ohne[1], 'notplatz', 'leitung', $jetzt);
    gleich('erledigt', fpAnmeldungen($nb, $tag)[$ohne[1]]);
    gleich(2, $nb->frei($nb->tagNachId($tag)));
    // Wer abgegeben hat, kann sich selbst anmelden.
    $nb->anmelden($tag, $sicher[2], $jetzt);

    $nb->vergabenNachholen(zeit('2026-12-02 08:00'));
    $status = fpAnmeldungen($nb, $tag);
    gleich('erledigt', $status[$ohne[0]]);
    gleich('erledigt', $status[$ohne[1]]);
    gleich(2, count(array_keys($status, 'platz', true)), 'Die 2 freien Plätze (einer davon abgegeben) gehen an Angemeldete');
    gleich(1, count(array_keys($status, 'leer', true)));
    gleich(0, $nb->frei($nb->tagNachId($tag)));
    gleich(2, fpVergabeZeilen($nb, $tag));

    // Danach: ein frei werdender Platz geht an den, der zuerst kommt; niemand rückt nach.
    $leer = array_keys($status, 'leer', true)[0];
    $nb->schritt($tag, $sicher[3], 'abgabe', 'eltern', zeit('2026-12-02 09:00'));
    gleich('ohne', fpStand($nb, $tag, $leer), 'Kein automatisches Nachrücken');
    gleich(1, $nb->frei($nb->tagNachId($tag)));
    $nb->schritt($tag, $ohne[5], 'notplatz', 'eltern', zeit('2026-12-02 09:01'));
    gleich('not', fpStand($nb, $tag, $ohne[5]), 'Wer zuerst kommt (auch ohne Anmeldung)');
    fpHat('kein Platz mehr frei', wirft(function () use ($nb, $tag, $leer) {
        $nb->schritt($tag, $leer, 'notplatz', 'eltern', zeit('2026-12-02 09:02'));
    }));
    // Die Leitung nimmt einen Platz aus der Vergabe zurück wie jeden Schritt.
    $eintrag = null;
    foreach ($nb->verlauf($tag) as $zeile) {
        if ((string) $zeile['aktion'] === 'vergabe' && $zeile['neuester'] === true) {
            $eintrag = $zeile;
        }
    }
    wahr($eintrag !== null, 'Ein Eintrag aus der Vergabe');
    fpHat('eigenen Schritte', wirft(function () use ($nb, $eintrag) {
        $nb->zurueck((int) $eintrag['id'], 'eltern', [(int) $eintrag['kind_id']], zeit('2026-12-02 09:03'));
    }), 'Eltern nehmen die Vergabe nicht zurück');
    $nb->zurueck((int) $eintrag['id'], 'leitung', [], zeit('2026-12-02 09:03'));
    wahr(in_array(fpStand($nb, $tag, (int) $eintrag['kind_id']), ['ohne', 'abgegeben'], true), 'Platz zurückgenommen');
});

test('Sperren während des Anmeldens: erst wird vergeben, dann gesperrt und gezählt', function (): void {
    [$nb, , $tag, , $ohne] = fpTag('reihe');
    $nb->anmelden($tag, $ohne[0], zeit('2026-12-02 07:10'));
    $nb->sperren($tag, zeit('2026-12-02 07:30'));
    $zeile = $nb->tagNachId($tag);
    gleich('gesperrt', (string) $zeile['status']);
    gleich('2026-12-02 07:30:00', (string) $zeile['vergeben_am']);
    gleich('not', fpStand($nb, $tag, $ohne[0]));
    gleich(1.0, zaehler($nb, $ohne[0]) - (float) $nb->anmeldungen($tag)[0]['zaehler_damals'], 'gezählt');
});

// ------------------------------------------------------------ Umschalten

test('Umschalten ändert einen laufenden Tag nicht; es gilt ab dem nächsten Auslösen', function (): void {
    [$nb, , $tag, , $ohne] = fpTag('losen');
    $nb->setzeVergabe('sofort', 60);
    $zeile = $nb->tagNachId($tag);
    gleich('losen', $nb->artVon($zeile), 'Der Tag merkt sich seine Art');
    gleich(true, $nb->anmeldenLaeuft($zeile));
    wirft(function () use ($nb, $tag, $ohne) {
        $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 07:20'));
    }, 'Weiter kein sofortiger Platz');
    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 6, zeit('2026-12-02 07:20'));
    gleich('sofort', $nb->artVon($nb->tagNachId($ue3)), 'Das nächste Auslösen nimmt die neue Art');
    gleich(null, $nb->tagNachId($ue3)['anmelden_bis']);
    $nb->setzeVergabe('reihe', 30);
    gleich('losen', $nb->artVon($nb->tagNachId($tag)));
    gleich('2026-12-02 08:00:00', (string) $nb->tagNachId($tag)['anmelden_bis'], 'Auch die Uhrzeit bleibt');
    foreach ($ohne as $kindId) {
        $nb->anmelden($tag, $kindId, zeit('2026-12-02 07:30'));
    }
    $nb->vergabenNachholen(zeit('2026-12-02 08:00'));
    gleich('los', $nb->vergabeWie($nb->tagNachId($tag)), 'Vergeben wird nach der Art des Tages');

    // Fragen und Antworten folgen dem Tag: U3 Losen, Ü3 Sofort, je mit dem Bereich
    $html = (new Ansicht($nb, zeit('2026-12-02 08:05'), str_repeat('a', 64)))->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    fpHat('<strong>U3:</strong> Nach dem Auslösen nimmt ihn niemand sofort.', $html);
    fpHat('<strong>Ü3:</strong> Wer zuerst kommt, bekommt ihn: bei „Mein Kind“ mit „Freien Platz nehmen“.', $html);
});

test('Auslösen: Ende des Anmeldens vorbelegt (jetzt + Minuten), eigene Uhrzeit; nicht vorbei, nicht nach dem Schließen', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 8, 8, 4);
    $nb->setzeVergabe('reihe', 45);
    gleich('2026-12-02 07:45', $nb->anmeldenBisVorschlag(zeit('2026-12-02 07:00')));
    foreach (['2026-12-02 06:59' => 'vorbei', '2026-12-02 07:00' => 'vorbei', '2026-12-02 18:00' => 'bevor der Tag schließt',
        '2026-12-02 19:30' => 'bevor der Tag schließt', '2026-12-02 25:00' => 'Datum und Uhrzeit', 'morgen' => 'Datum und Uhrzeit'] as $bis => $teil) {
        fpHat($teil, wirft(function () use ($nb, $bis) {
            $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:00'), $bis);
        }, 'Ende ' . $bis), 'Ende ' . $bis);
    }
    gleich(null, $nb->tag('2026-12-02', 'U3'), 'Nichts ausgelöst');
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:00'), '2026-12-02T09:30');
    gleich('2026-12-02 09:30:00', (string) $nb->tagNachId($tag)['anmelden_bis']);
    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 6, zeit('2026-12-02 07:00'));
    gleich('2026-12-02 07:45:00', (string) $nb->tagNachId($ue3)['anmelden_bis'], 'Ohne Angabe: die Vorgabe');
    // Am Abend vorher für den nächsten Morgen
    $morgen = $nb->ausloesen('2026-12-03', 'U3', 12, zeit('2026-12-02 20:00'), '2026-12-03 07:30');
    gleich('2026-12-03 07:30:00', (string) $nb->tagNachId($morgen)['anmelden_bis']);
    // Vorschlag nach dem Schließen: abgelehnt, wenn keine Uhrzeit angegeben ist
    fpHat('bevor der Tag schließt', wirft(function () use ($nb) {
        $nb->ausloesen('2026-12-04', 'U3', 12, zeit('2026-12-04 17:30'));
    }));

    wirft(function () use ($nb) {
        $nb->setzeVergabe('wuerfeln', 60);
    }, 'Unbekannte Art');
    wirft(function () use ($nb) {
        $nb->setzeVergabe('losen', 0);
    }, '0 Minuten');
    wirft(function () use ($nb) {
        $nb->setzeVergabe('losen', 1441);
    }, 'Mehr als ein Tag');
});

test('Anmelden bis: feste Uhrzeit als Vorgabe; vorbei oder nach dem Schließen wie Minuten; mehrere Tage ein Ende', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 8, 8, 4);
    // Vorgabe: Minuten, an bestehenden Kitas ändert sich nichts
    gleich('minuten', $nb->anmeldenArt(), 'Vorgabe Art');
    gleich('08:00', $nb->anmeldenUhrzeit(), 'Vorgabe Uhrzeit');
    $nb->setzeVergabe('losen', 45);
    gleich('minuten', $nb->anmeldenArt(), 'Ohne Angabe bleibt die Art');
    gleich('2026-12-02 07:45', $nb->anmeldenBisVorschlag(zeit('2026-12-02 07:00'), '2026-12-02'), 'Minuten');

    // Feste Uhrzeit: am roten Tag, auch wenn am Abend vorher ausgelöst wird
    $nb->setzeVergabe('losen', 45, 'uhrzeit', '08:15');
    gleich('uhrzeit', $nb->anmeldenArt());
    gleich('08:15', $nb->anmeldenUhrzeit());
    gleich('2026-12-02 08:15', $nb->anmeldenBisVorschlag(zeit('2026-12-02 07:00'), '2026-12-02'), 'Uhrzeit heute');
    gleich('2026-12-02 08:15', $nb->anmeldenBisVorschlag(zeit('2026-12-02 07:00')), 'Ohne Datum: heute');
    gleich('2026-12-03 08:15', $nb->anmeldenBisVorschlag(zeit('2026-12-02 20:00'), '2026-12-03'), 'Uhrzeit am roten Tag');
    // Schon vorbei: jetzt + Minuten
    gleich('2026-12-02 09:45', $nb->anmeldenBisVorschlag(zeit('2026-12-02 09:00'), '2026-12-02'), 'Vorbei');
    gleich('2026-12-02 09:00', $nb->anmeldenBisVorschlag(zeit('2026-12-02 08:15'), '2026-12-02'), 'Genau jetzt gilt als vorbei');

    // Auslösen ohne Angabe nimmt den Vorschlag, „Morgen auch rot“ die Uhrzeit des nächsten Tages
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:00'));
    gleich('2026-12-02 08:15:00', (string) $nb->tagNachId($tag)['anmelden_bis'], 'Auslösen ohne Angabe');
    $morgen = $nb->morgenAuchRot($tag, zeit('2026-12-02 20:00'));
    gleich('2026-12-03 08:15:00', (string) $nb->tagNachId($morgen)['anmelden_bis'], 'Morgen auch rot');
    // Rot bis über mehrere Tage: ein Ende für alle Tage, die Uhrzeit des ersten
    $nb->zeitraumAusloesen('2026-12-03', '2026-12-07', 'UE3', 6, zeit('2026-12-02 20:00'));
    foreach (['2026-12-03', '2026-12-04', '2026-12-07'] as $datum) {
        gleich('2026-12-03 08:15:00', (string) $nb->tag($datum, 'UE3')['anmelden_bis'], 'Zeitraum ' . $datum);
    }
    // Eine eigene Uhrzeit beim Auslösen geht weiter vor
    $eigen = $nb->ausloesen('2026-12-08', 'U3', 12, zeit('2026-12-02 20:00'), '2026-12-08 09:30');
    gleich('2026-12-08 09:30:00', (string) $nb->tagNachId($eigen)['anmelden_bis'], 'Eigene Uhrzeit');

    // Nach dem Schließen (die Schließzeit wurde später früher gestellt): jetzt + Minuten
    $nb->setzeSchliesszeit('08:15');
    gleich('2026-12-09 07:45', $nb->anmeldenBisVorschlag(zeit('2026-12-09 07:00'), '2026-12-09'), 'Uhrzeit gleich Schließzeit');
    $nb->setzeSchliesszeit('08:00');
    gleich('2026-12-09 07:45', $nb->anmeldenBisVorschlag(zeit('2026-12-09 07:00'), '2026-12-09'), 'Uhrzeit nach dem Schließen');
    fpHat('vor dem Schließen um 08:00 Uhr', wirft(function () use ($nb) {
        $nb->setzeVergabe('losen', 45, 'uhrzeit', '');
    }, 'Gespeicherte Uhrzeit nach dem Schließen'));
    $nb->setzeSchliesszeit('18:00');

    // Ungültig: nichts wird gespeichert
    foreach (['25:00', '8:00', '08:60', 'acht', '08:00:00'] as $falsch) {
        fpHat('zum Beispiel 08:00', wirft(function () use ($nb, $falsch) {
            $nb->setzeVergabe('reihe', 30, 'uhrzeit', $falsch);
        }, 'Uhrzeit ' . $falsch), 'Uhrzeit ' . $falsch);
    }
    fpHat('vor dem Schließen um 18:00 Uhr', wirft(function () use ($nb) {
        $nb->setzeVergabe('reihe', 30, 'uhrzeit', '18:00');
    }, 'Uhrzeit beim Schließen'));
    wirft(function () use ($nb) {
        $nb->setzeVergabe('reihe', 30, 'stunden', '08:00');
    }, 'Unbekannte Art bei Anmelden bis');
    gleich('losen', $nb->vergabeArt(), 'Nach einem Fehler bleibt die Vergabe');
    gleich('08:15', $nb->anmeldenUhrzeit(), 'Nach einem Fehler bleibt die Uhrzeit');
    gleich(45, $nb->anmeldenMinuten(), 'Nach einem Fehler bleiben die Minuten');

    // Zurück auf Minuten: die Uhrzeit bleibt gespeichert, der Vorschlag ist wieder jetzt + Minuten
    $nb->setzeVergabe('losen', 30, 'minuten', '');
    gleich('minuten', $nb->anmeldenArt());
    gleich('08:15', $nb->anmeldenUhrzeit());
    gleich('2026-12-09 07:30', $nb->anmeldenBisVorschlag(zeit('2026-12-09 07:00'), '2026-12-09'));
    // Eine kaputte gespeicherte Einstellung fällt auf die Vorgabe zurück
    $nb->setze('anmelden_art', 'quatsch');
    $nb->setze('anmelden_uhrzeit', '99:99');
    gleich('minuten', $nb->anmeldenArt(), 'Kaputte Art');
    gleich('08:00', $nb->anmeldenUhrzeit(), 'Kaputte Uhrzeit');
});

test('Anmelden bis: Einstellungen zeigen die Auswahl, das Formular zum Auslösen die feste Uhrzeit, die Hilfe die Art', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 8, 8, 4);
    $nb->setzeVergabe('losen', 60);
    $ansicht = new Ansicht($nb, zeit('2026-12-02 20:00'), str_repeat('a', 64));
    $seite = $ansicht->adminEinstellungen('', null);
    fpHat('<input type="radio" name="anmelden_art" value="minuten" checked required>', $seite, 'Vorgabe Minuten');
    fpHat('<input type="radio" name="anmelden_art" value="uhrzeit" required>', $seite);
    fpHat('name="minuten" min="1" max="1440" value="60"', $seite);
    fpHat('<input type="time" name="uhrzeit" value="08:00" required>', $seite);
    fpDuzt($seite, 'Einstellungen');
    fpHat('name="bis_datum" value="2026-12-02"', $ansicht->adminTag('2026-12-03', '2026-12-02', null), 'Minuten: jetzt + 60, heute');

    $nb->setzeVergabe('losen', 60, 'uhrzeit', '07:30');
    $ansicht = new Ansicht($nb, zeit('2026-12-02 20:00'), str_repeat('a', 64));
    $seite = $ansicht->adminEinstellungen('', null);
    fpHat('<input type="radio" name="anmelden_art" value="uhrzeit" checked required>', $seite, 'Uhrzeit gewählt');
    fpHat('<input type="time" name="uhrzeit" value="07:30" required>', $seite);
    $form = $ansicht->adminTag('2026-12-03', '2026-12-02', null);
    fpHat('name="bis_datum" value="2026-12-03"', $form, 'Uhrzeit: der rote Tag');
    fpHat('name="bis_zeit" value="07:30"', $form, 'Uhrzeit: die feste Uhrzeit');
    $hilfe = implode(' ', $ansicht->hilfeTexte()['vergabe'][1]);
    fpHat('zurzeit bis 07:30 Uhr am roten Tag', $hilfe);
    wahr(nb_laenge($hilfe) <= 600, 'Hilfe kurz (höchstens 600 Zeichen), auch mit fester Uhrzeit');
    fpDuzt($hilfe, 'Hilfe');
    // Bei Losen sehen die Eltern in den Fragen die übliche Uhrzeit
    $tag = $nb->ausloesen('2026-12-03', 'U3', 12, zeit('2026-12-02 20:00'));
    $eltern = (new Ansicht($nb, zeit('2026-12-03 07:00'), str_repeat('a', 64)))->eltern('/', '2026-12-03', '2026-12-03', [], [], null);
    fpHat('üblich ist 07:30 Uhr', $eltern);
    gleich('2026-12-03 07:30:00', (string) $nb->tagNachId($tag)['anmelden_bis']);
});

// ------------------------------------------------------------ Datenbank

test('Datenbank: ein Stand 2 bekommt die Spalten und die Tabelle dazu, die Daten bleiben; Auslösen zurücknehmen entfernt die Anmeldungen', function (): void {
    $db = nb_db_oeffnen(':memory:');
    $nb = new Notbetreuung($db);
    beispielKinder($nb, 8, 8, 4);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:00'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    // Den Stand ohne die Spalten der Vergabe nachstellen.
    foreach (['vergabe', 'anmelden_bis', 'vergeben_am'] as $spalte) {
        $db->exec('ALTER TABLE tage DROP COLUMN ' . $spalte);
    }
    $db->exec('DROP TABLE anmeldungen');
    $db->exec('PRAGMA user_version = 2');
    $alt = $nb->tagNachId($tag);
    wahr(!array_key_exists('vergabe', $alt), 'alter Stand');
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    $neu = $nb->tagNachId($tag);
    foreach (['vergabe', 'anmelden_bis', 'vergeben_am'] as $spalte) {
        gleich(null, $neu[$spalte], 'neue Spalte leer: ' . $spalte);
        unset($neu[$spalte]);
    }
    gleich($alt, $neu, 'Der Tag ist sonst unverändert');
    gleich('sofort', $nb->artVon($nb->tagNachId($tag)), 'Ohne Angabe: Sofort');
    gleich([], $nb->anmeldungen($tag), 'Die Tabelle ist da');
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn(), 'Ein zweiter Aufruf ändert nichts');

    // Ein älterer Stand legt Tage ohne die neuen Spalten an: sie gelten als Sofort.
    $db->exec("INSERT INTO tage (datum, bereich, plaetze, haelfte_vorn, status, gezaehlt, ausgeloest_am) VALUES ('2026-12-03', 'UE3', 3, 'A', 'offen', 0, '2026-12-03 07:00:00')");
    $alterTag = (int) $db->lastInsertId();
    $nb->schritt($alterTag, beispielKinderIds($nb, 'UE3')[0], 'notplatz', 'eltern', zeit('2026-12-03 07:05'));
    gleich('not', fpStand($nb, $alterTag, beispielKinderIds($nb, 'UE3')[0]), 'Wer zuerst kommt');

    // Auslösen zurücknehmen nimmt die Anmeldungen mit.
    $nb->setzeVergabe('losen', 60);
    $t = $nb->ausloesen('2026-12-04', 'U3', 12, zeit('2026-12-04 07:00'));
    $nb->anmelden($t, mitPlatz($nb, $t, 'ohne')[0], zeit('2026-12-04 07:05'));
    $nb->tagLoeschen($t);
    gleich(0, (int) $db->query('SELECT COUNT(*) FROM anmeldungen')->fetchColumn());
});

// ------------------------------------------------------- Seiten der Eltern

test('Eltern-Seite während des Anmeldens: Knopf, „Vergabe …“ und Zahlen je Bereich, Liste der Angemeldeten; Fragen und Antworten je Art', function (): void {
    [$nb, $ids, $tag, , $ohne] = fpTag('losen');
    $nb->setzeVergabe('losen', 60);
    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 3, zeit('2026-12-02 07:00'));
    $jetzt = zeit('2026-12-02 07:20');
    $nb->anmelden($tag, $ohne[1], $jetzt);
    $ansicht = new Ansicht($nb, $jetzt, str_repeat('a', 64));
    $html = $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], [$ohne[0]], null);
    fpHat('Für einen freien Platz anmelden', $html);
    fpNicht('Freien Platz nehmen', $html, 'Kein sofortiger Platz');
    fpHat('<strong>Vergabe heute um 08:00 Uhr</strong> · 1 Anmeldung für 2 freie Plätze.', $html, 'U3');
    fpHat('<strong>Vergabe heute um 08:00 Uhr</strong> · 0 Anmeldungen für 0 freie Plätze.', $html, 'Ü3');
    fpHat('<h3>Für einen freien Platz angemeldet</h3>', $html);
    fpHat(e(nb_kindname($nb->kind($ohne[1]))) . ' <span class="leise">', $html, 'Alle sehen, wer angemeldet ist');
    fpNicht('Wer zuerst kommt, bekommt ihn.</p>', substr($html, (int) strpos($html, '<div class="listen">'), (int) strpos($html, '<h2>Kommentare</h2>') - (int) strpos($html, '<div class="listen">')), 'Kein „wer zuerst kommt“ in den Listen');
    fpDuzt($html, 'Eltern im Anmelden');

    $nb->anmelden($tag, $ohne[0], $jetzt);
    $html = $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], [$ohne[0]], null);
    fpHat('Anmeldung zurücknehmen', $html);
    fpHat('<span class="marke angemeldet">angemeldet</span>', $html);
    fpHat('2 Anmeldungen für 2 freie Plätze', $html);

    // Fragen und Antworten: je Art eigener Text, passend zu den Regeln
    $faq = substr($html, (int) strpos($html, '<section class="karte faq">'));
    fpHat('Gibt es mehr, entscheidet das Los.', $faq);
    fpHat('üblich sind 60 Minuten danach', $faq);
    fpHat('bekommen alle Angemeldeten einen Platz', $faq);
    fpHat('Wer angemeldet ist, sehen alle auf der Liste.', $faq);
    fpHat('<summary>Was passiert nach der Vergabe?</summary>', $faq);
    fpHat('bekommt ihn, wer zuerst kommt', $faq);
    fpHat('Niemand rückt von selbst nach', $faq);
    fpHat('<summary>Kann ich abgeben oder weitergeben, solange das Anmelden läuft?</summary>', $faq);
    fpHat('kommt er zu den freien Plätzen, die am Ende vergeben werden', $faq);
    fpHat('Ein freier Platz, den dein Kind nimmt, zählt genauso wie jeder andere Platz.', $faq);
    // Die Texte zu den Plätzen vom Auslösen, Abgeben und Weitergeben bleiben
    fpHat('Die Plätze, die gleich beim Auslösen vergeben werden, gehen an die Kinder, die bisher am seltensten einen Platz hatten.', $faq);
    fpHat('<summary>Was passiert, wenn ich den Platz abgebe?</summary>', $faq);
    fpHat('<summary>Kann ich den Platz direkt an ein bestimmtes Kind geben?</summary>', $faq);
    gleich(18, substr_count($html, '<details class="zeile">'), '16 Fragen wie bisher und 2 zur Vergabe');
    preg_match_all('~<details class="zeile"><summary>.*?</summary><p>(.*?)</p></details>~s', $faq, $antworten);
    foreach ($antworten[1] as $antwort) {
        fpDuzt($antwort, 'Antwort');
    }

    // Der Reihe nach: eigener Text
    $nb->setzeVergabe('reihe', 30);
    $gruen = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->eltern('/', '2026-12-09', '2026-12-02', [], [], null);
    fpHat('Gibt es mehr, bekommt den Platz, wer bisher am seltensten einen Platz hatte (derselbe Zähler wie beim Auslösen). '
        . 'Bei Gleichstand ist vorn, wer am längsten keinen Platz hatte. Erst dann entscheidet das Los.', $gruen, 'Bei Grün die eingestellte Art');
    fpHat('üblich sind 30 Minuten danach', $gruen);
    $nb->setzeVergabe('sofort', 30);
    $gruen = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->eltern('/', '2026-12-09', '2026-12-02', [], [], null);
    fpNicht('Was passiert nach der Vergabe?', $gruen, 'Sofort: keine Fragen zur Vergabe');
    gleich(16, substr_count($gruen, '<details class="zeile">'));
});

test('Namen versteckt: während des Anmeldens nur Zahlen, kein Name eines angemeldeten Kindes im Quelltext; die Leitung sieht alle', function (): void {
    [$nb, , $tag, , $ohne] = fpTag('losen');
    $nb->setzeNamenVerstecken(true);
    $jetzt = zeit('2026-12-02 07:20');
    foreach ([1, 2, 3] as $i) {
        $nb->anmelden($tag, $ohne[$i], $jetzt);
    }
    $ansicht = new Ansicht($nb, $jetzt, str_repeat('a', 64));
    foreach ([[], [$ohne[0]]] as $auswahl) {
        $html = $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], $auswahl, null);
        fpHat('3 Anmeldungen für 2 freie Plätze', $html, 'Die Zahlen');
        fpNicht('Für einen freien Platz angemeldet</h3>', $html, 'Keine Liste');
        foreach ([1, 2, 3] as $i) {
            $name = (string) $nb->kind($ohne[$i])['vorname'];
            fpNicht('>' . $name . '<', $html, 'Name eines angemeldeten Kindes');
            fpNicht(' ' . $name . ' ', $html, 'Name eines angemeldeten Kindes');
            fpNicht($name, $html, 'Name eines angemeldeten Kindes');
        }
    }
    fpHat('Auf der Seite steht nur, wie viele angemeldet sind, keine Namen.', $html);
    $leitung = $ansicht->adminTag('2026-12-02', '2026-12-02', null);
    foreach ([1, 2, 3] as $i) {
        fpHat(e(nb_kindname($nb->kind($ohne[$i]))) . ' <span class="leise">(', $leitung, 'Die Leitung sieht die Namen');
    }
    fpHat('Jetzt vergeben', $leitung);
});

// --------------------------------------------------- Seiten durch php-cgi

test('Seiten: Leitung stellt „Losen“ ein und löst mit Uhrzeit aus, Eltern melden sich an und nehmen zurück, „Jetzt vergeben“', function (): void {
    $cgi = fpCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->nb()->setzeSchliesszeit('18:00'); // der Test prüft eine Uhrzeit nach 18 Uhr
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $tagSeite = '/admin?seite=tag&datum=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);

    // Einstellungen: Vorgabe Sofort, umschalten auf Losen
    $seite = $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'];
    fpHat('<h2>So werden freie Plätze vergeben</h2>', $seite);
    fpHat('<input type="radio" name="art" value="sofort" checked required>', $seite, 'Vorgabe Sofort');
    fpHat('<strong>Losen:</strong>', $seite);
    fpHat('<strong>Der Reihe nach:</strong>', $seite);
    fpHat('name="minuten" min="1" max="1440" value="60"', $seite);
    fpNicht('name="bis_zeit"', $app->anfrage('l', 'GET', $tagSeite)['text'], 'Bei Sofort ist das Auslösen wie bisher');
    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'vergabe', 'seite' => 'einstellungen', 'art' => 'losen', 'minuten' => '60'])['text'];
    fpHat('ab dem nächsten Auslösen', $seite);
    fpHat('<input type="radio" name="art" value="losen" checked required>', $seite);
    fpDuzt($seite, 'Einstellungen');
    // „Anmelden bis“: feste Uhrzeit speichern; eine ungültige wird abgelehnt
    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'vergabe', 'seite' => 'einstellungen', 'art' => 'losen', 'minuten' => '60', 'anmelden_art' => 'uhrzeit', 'uhrzeit' => '25:00'])['text'];
    fpHat('zum Beispiel 08:00', $seite, 'Ungültige Uhrzeit');
    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'vergabe', 'seite' => 'einstellungen', 'art' => 'losen', 'minuten' => '60', 'anmelden_art' => 'uhrzeit', 'uhrzeit' => '07:15'])['text'];
    fpHat('<input type="radio" name="anmelden_art" value="uhrzeit" checked required>', $seite, 'Feste Uhrzeit gespeichert');
    fpHat('<input type="time" name="uhrzeit" value="07:15" required>', $seite);
    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'vergabe', 'seite' => 'einstellungen', 'art' => 'losen', 'minuten' => '60', 'anmelden_art' => 'minuten', 'uhrzeit' => '07:15'])['text'];
    fpHat('<input type="radio" name="anmelden_art" value="minuten" checked required>', $seite, 'Zurück auf Minuten');

    // Auslösen: Uhrzeit vorbelegt, eine andere gesetzt
    $seite = $app->anfrage('l', 'GET', $tagSeite)['text'];
    fpHat('name="bis_datum"', $seite);
    fpHat('name="bis_zeit"', $seite);
    $seite = $app->schicken('l', $tagSeite, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11', 'bis_datum' => $datum, 'bis_zeit' => '19:00'])['text'];
    fpHat('bevor der Tag schließt', $seite, 'Nach dem Schließen abgelehnt');
    $seite = $app->schicken('l', $tagSeite, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11', 'bis_datum' => $datum, 'bis_zeit' => '08:00'])['text'];
    fpHat('anmelden', $seite);
    fpHat('Freie Plätze: <strong>Losen</strong>', $seite);
    fpHat('Anmelden bis ' . nb_datum_kurz($datum) . ' um 08:00 Uhr', $seite);
    fpHat('Jetzt vergeben', $seite);
    fpDuzt($seite, 'Seite Tag');
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    gleich(2, count($ohne));
    gleich(1, $nb->frei($nb->tagNachId($tagId)));

    // Eltern
    $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[0]]]);
    $seite = $app->anfrage('e', 'GET', $link)['text'];
    fpHat('Für einen freien Platz anmelden', $seite);
    fpHat('<strong>Vergabe am ' . nb_datum_kurz($datum) . ' um 08:00 Uhr</strong> · 0 Anmeldungen für 1 freien Platz.', $seite);
    $seite = $app->schicken('e', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]])['text'];
    fpHat('Melde dein Kind bitte bis dahin dafür an', $seite, 'Kein sofortiger Platz');
    $seite = $app->schicken('e', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]])['text'];
    fpHat('Dein Kind ist angemeldet.', $seite);
    fpHat('Anmeldung zurücknehmen', $seite);
    fpHat('1 Anmeldung für 1 freien Platz', $seite);
    fpDuzt($seite, 'Eltern angemeldet');
    $seite = $app->schicken('e', $link, ['aktion' => 'abmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]])['text'];
    fpHat('Die Anmeldung ist zurückgenommen.', $seite);
    fpHat('0 Anmeldungen', $seite);
    $app->schicken('e', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]]);
    // Ein fremdes Kind meldet niemand an
    $seite = $app->schicken('e', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[1]])['text'];
    fpHat('zuerst dein Kind', $seite);
    $app->schicken('e2', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[1]]]);
    $app->schicken('e2', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[1]]);

    // Leitung: wer angemeldet ist, dann „Jetzt vergeben“
    $seite = $app->anfrage('l', 'GET', $tagSeite)['text'];
    fpHat('2 Anmeldungen für 1 freien Platz', $seite);
    $seite = $app->schicken('l', $tagSeite, ['aktion' => 'jetzt_vergeben', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId])['text'];
    fpHat('Die freien Plätze sind vergeben.', $seite);
    fpHat('Vergabe der freien Plätze · Ü3', $seite);
    fpHat('(vorzeitig)', $seite);
    fpHat('das Los hat entschieden', $seite);
    $seite = $app->schicken('l', $tagSeite, ['aktion' => 'jetzt_vergeben', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId])['text'];
    fpHat('schon vergeben', $seite, 'Ein zweites Mal nicht');
    $nb = $app->nb();
    gleich(1, count(mitPlatz($nb, $tagId, 'not')));
    $gewinner = mitPlatz($nb, $tagId, 'not')[0];
    $geraet = $gewinner === $ohne[0] ? ['e', 'e2'] : ['e2', 'e'];
    fpHat('einen freien Platz bekommen', $app->anfrage($geraet[0], 'GET', $link)['text']);
    $seite = $app->anfrage($geraet[1], 'GET', $link)['text'];
    fpHat('hat es diesmal leider nicht gereicht', $seite);
    fpDuzt($seite, 'Leer ausgegangen');
});

test('Seiten: ist das Ende erreicht, vergibt der nächste Aufruf irgendeiner Seite, auch viel später, und nur einmal', function (): void {
    $cgi = fpCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'vergabe', 'seite' => 'einstellungen', 'art' => 'reihe', 'minuten' => '60']);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11', 'bis_datum' => $datum, 'bis_zeit' => '08:00']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    foreach (mitPlatz($nb, $tagId, 'ohne') as $kindId) {
        $nb->anmelden($tagId, $kindId, new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')));
    }
    // Das Ende des Anmeldens liegt schon lange zurück (die Uhr der Seiten lässt sich nicht stellen).
    $db = nb_db_oeffnen($app->ordner . '/app.sqlite');
    $db->exec("UPDATE tage SET anmelden_bis = '2026-01-05 08:00:00' WHERE id = " . $tagId);
    gleich(null, $app->nb()->tagNachId($tagId)['vergeben_am']);
    $seite = $app->anfrage('x', 'GET', '/');
    gleich(200, $seite['status']);
    $nb = $app->nb();
    wahr((string) $nb->tagNachId($tagId)['vergeben_am'] !== '', 'Vergeben beim Aufruf der Startseite');
    gleich(1, fpVergabeZeilen($nb, $tagId));
    gleich('reihe', $nb->vergabeWie($nb->tagNachId($tagId)));
    $app->anfrage('x', 'GET', '/');
    $app->anfrage('l', 'GET', '/admin');
    gleich(1, fpVergabeZeilen($app->nb(), $tagId), 'Kein zweites Mal');
});

/** Die Antwort auf „Wie viele Plätze gibt es bei einer Notbetreuung?“ auf der Eltern-Seite. */
function fpAntwortPlaetze(string $html): string
{
    $faq = substr($html, (int) strpos($html, '<section class="karte faq">'));
    preg_match('~<summary>Wie viele Plätze gibt es bei einer Notbetreuung\?</summary><p>(.*?)</p>~s', $faq, $treffer);
    return $treffer[1] ?? '';
}

test('Fragen und Antworten bei Rot: die Antwort zu den Plätzen nennt zuerst die Platzzahl des Tages je ausgelöstem Bereich', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 8, 8, 4);
    $jetzt = zeit('2026-12-02 07:00');
    $seite = static function (string $datum) use ($nb, $jetzt): string {
        return (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->eltern('/', $datum, '2026-12-02', [], [], null);
    };
    $ueblich = 'Die Leitung legt die Zahl für jeden Tag fest, getrennt für U3 und Ü3. Üblich sind 12 Plätze für U3 und 15 Plätze für Ü3. '
        . 'Bis zu 10 davon werden gleich beim Auslösen vergeben, die übrigen sind freie Plätze. Gibt es an einem Tag 10 Plätze oder weniger, werden alle Plätze gleich beim Auslösen vergeben.';

    // Grün und Gelb: die Antwort Zeichen für Zeichen wie bisher
    $html = $seite('2026-12-02');
    gleich($ueblich, fpAntwortPlaetze($html), 'Grün');
    fpNicht('An diesem Tag gibt es', $html, 'Grün');
    gleich(16, substr_count($html, '<details class="zeile">'), 'Grün: Zahl der Fragen');
    $nb->setzeGelb('2026-12-02', true, '', '2026-12-02');
    $html = $seite('2026-12-02');
    gleich('gelb', $nb->ampel('2026-12-02'));
    gleich($ueblich, fpAntwortPlaetze($html), 'Gelb');
    fpNicht('An diesem Tag gibt es', $html, 'Gelb');
    gleich(16, substr_count($html, '<details class="zeile">'), 'Gelb: Zahl der Fragen');

    // Rot, nur U3 ausgelöst (auch heute heißt es „An diesem Tag“)
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 14, $jetzt);
    $html = $seite('2026-12-02');
    gleich('An diesem Tag gibt es 14 Plätze für U3. ' . $ueblich, fpAntwortPlaetze($html), 'Nur U3');
    gleich(16, substr_count($html, '<details class="zeile">'), 'Nur U3: Zahl der Fragen');

    // Rot mit U3 und Ü3
    $nb->ausloesen('2026-12-02', 'UE3', 15, $jetzt);
    $html = $seite('2026-12-02');
    gleich('An diesem Tag gibt es 14 Plätze für U3 und 15 Plätze für Ü3. ' . $ueblich, fpAntwortPlaetze($html), 'U3 und Ü3');
    gleich(16, substr_count($html, '<details class="zeile">'), 'U3 und Ü3: Zahl der Fragen');

    // Die Leitung ändert die Platzzahl am Tag: die neue Zahl steht da
    $nb->plaetzeAendern($u3, 13);
    gleich('An diesem Tag gibt es 13 Plätze für U3 und 15 Plätze für Ü3. ' . $ueblich, fpAntwortPlaetze($seite('2026-12-02')), 'Geänderte Platzzahl');

    // Ein anderer Tag mit genau einem Platz, nur Ü3
    $nb->ausloesen('2026-12-03', 'UE3', 1, $jetzt);
    gleich('An diesem Tag gibt es 1 Platz für Ü3. ' . $ueblich, fpAntwortPlaetze($seite('2026-12-03')), 'Ein Platz');
});
