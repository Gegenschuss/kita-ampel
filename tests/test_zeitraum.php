<?php
// Mehrere Tage rot setzen und wieder aufheben, ein Link für die rote Strecke.
//
// - Zeitraum beim Auslösen („Rot bis“): Tag für Tag, ältester zuerst; Samstag,
//   Sonntag und schon rote Tage werden übersprungen. Jeder Tag wird für sich
//   verteilt: wer an einem Tag einen Platz hat, rückt am nächsten etwas nach hinten.
// - „Morgen auch rot“: der nächste Werktag mit Bereich und Plätzen des Tages.
// - „Rot aufheben“ und „Rot aufheben ab diesem Tag“: nur offene, nicht gezählte
//   Tage desselben Bereichs; die Verteilung späterer Tage bleibt.
// - Rote Strecke: ein Link gilt bis 24 Uhr ihres letzten Tages (Sa/So dazwischen
//   überbrückt), bei jedem Aufruf berechnet; bei einzelnen Tagen wie bisher.
//
// Feste Uhr (zeit()), feste Quelle für das Los (losQuelle). Nur erfundene Namen
// (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher oder in einem
// Wegwerf-Ordner. 2026-12-07 ist ein Montag.

declare(strict_types=1);

/** Alle ausgelösten Daten eines Bereichs, aufsteigend. @return array<int,string> */
function zrDaten(Notbetreuung $nb, string $bereich): array
{
    $daten = [];
    foreach ($nb->letzteDaten() as $datum) {
        if ($nb->tag($datum, $bereich) !== null) {
            $daten[] = $datum;
        }
    }
    sort($daten);
    return $daten;
}

/** Eine App mit Kindern (alle Zähler 0) und fester Quelle für das Los. */
function zrApp(): Notbetreuung
{
    $nb = neueApp();
    $nb->setzeZufall(losQuelle(4711));
    beispielKinder($nb, 6, 6, 8);
    return $nb;
}

/** Die Kinder mit Platz an einem Tag (Datum, Bereich). @return array<int,int> */
function zrPlatz(Notbetreuung $nb, string $datum, string $bereich): array
{
    return mitPlatz($nb, (int) $nb->tag($datum, $bereich)['id']);
}

// ------------------------------------------------------- Zeitraum

test('Zeitraum: Mo–Fr legt 5 rote Tage an; über ein Wochenende ohne Sa/So; ein schon roter Tag wird übersprungen, nicht verdoppelt', function (): void {
    $jetzt = zeit('2026-12-04 09:00');
    $nb = zrApp();
    $ergebnis = $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, $jetzt);
    gleich(['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'], $ergebnis['angelegt']);
    gleich([], $ergebnis['schon']);
    gleich($ergebnis['angelegt'], zrDaten($nb, 'U3'), 'Fünf rote Tage');
    gleich([], zrDaten($nb, 'UE3'), 'Der andere Bereich bleibt grün');

    // Do bis Di: Sa und So fallen weg.
    $nb = zrApp();
    $ergebnis = $nb->zeitraumAusloesen('2026-12-10', '2026-12-15', 'UE3', 4, $jetzt);
    gleich(['2026-12-10', '2026-12-11', '2026-12-14', '2026-12-15'], $ergebnis['angelegt']);
    gleich('gruen', $nb->ampel('2026-12-12'), 'Samstag bleibt grün');
    gleich('gruen', $nb->ampel('2026-12-13'), 'Sonntag bleibt grün');

    // Mittwoch ist schon rot: er bleibt, wie er ist, und kommt nicht doppelt.
    $nb = zrApp();
    $mittwoch = $nb->ausloesen('2026-12-09', 'U3', 2, $jetzt);
    $vorher = mitPlatz($nb, $mittwoch);
    $ergebnis = $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, $jetzt);
    gleich(['2026-12-07', '2026-12-08', '2026-12-10', '2026-12-11'], $ergebnis['angelegt']);
    gleich(['2026-12-09'], $ergebnis['schon']);
    gleich(5, count(zrDaten($nb, 'U3')), 'Fünf Tage, keiner doppelt');
    gleich($mittwoch, (int) $nb->tag('2026-12-09', 'U3')['id'], 'Derselbe Mittwoch');
    gleich(2, (int) $nb->tag('2026-12-09', 'U3')['plaetze'], 'Mit seinen Plätzen');
    gleich($vorher, mitPlatz($nb, $mittwoch), 'Und seiner Verteilung');

    // Alles schon rot, nur Wochenende, Ende vor Anfang, zu lang: eine Meldung, nichts angelegt.
    wirft(static function () use ($nb, $jetzt): void {
        $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, $jetzt);
    }, 'Alles schon rot');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->zeitraumAusloesen('2026-12-12', '2026-12-13', 'U3', 3, $jetzt);
    }, 'Nur Samstag und Sonntag');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->zeitraumAusloesen('2026-12-18', '2026-12-17', 'U3', 3, $jetzt);
    }, 'Ende vor Anfang');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->zeitraumAusloesen('2026-12-14', nb_tag_weiter('2026-12-14', Notbetreuung::ZEITRAUM_TAGE), 'U3', 3, $jetzt);
    }, 'Zu lang');
    gleich(5, count(zrDaten($nb, 'U3')), 'Nichts dazugekommen');
});

test('Zeitraum: wer am ersten Tag einen Platz hat, steht am zweiten hinter Kindern mit gleichem Zähler ohne Platz', function (): void {
    $nb = zrApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 3, $jetzt);
    $mo = zrPlatz($nb, '2026-12-07', 'U3');
    $di = zrPlatz($nb, '2026-12-08', 'U3');
    $mi = zrPlatz($nb, '2026-12-09', 'U3');
    gleich(3, count($mo));
    gleich(3, count($di));
    gleich([], array_values(array_intersect($mo, $di)), 'Am Dienstag niemand vom Montag');
    gleich([], array_values(array_intersect($di, $mi)), 'Am Mittwoch niemand vom Dienstag');
    gleich([], array_values(array_intersect($mo, $mi)), 'Am Mittwoch niemand vom Montag (12 Kinder, 3 Plätze)');
    // Gespeichert ist nichts: die Zähler steigen erst beim Schließen.
    foreach (array_merge($mo, $di, $mi) as $kind) {
        gleich(0.0, zaehler($nb, $kind), 'Zähler unverändert');
    }
    // Dieselbe Quelle für das Los, dieselbe Verteilung.
    $noch = zrApp();
    $noch->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 3, $jetzt);
    gleich($mo, zrPlatz($noch, '2026-12-07', 'U3'), 'Feste Quelle, gleiches Los');
});

test('„Morgen auch rot“: der nächste Werktag mit Bereich und Plätzen des Tages; Freitag führt zum Montag', function (): void {
    $nb = zrApp();
    $jetzt = zeit('2026-12-04 09:00');
    $fr = $nb->ausloesen('2026-12-04', 'UE3', 3, $jetzt);
    $nb->plaetzeAendern($fr, 4);
    $mo = $nb->tagNachId($nb->morgenAuchRot($fr, $jetzt));
    gleich('2026-12-07', (string) $mo['datum'], 'Freitag → Montag');
    gleich('UE3', (string) $mo['bereich']);
    gleich(4, (int) $mo['plaetze'], 'Die Plätze, wie sie jetzt am Tag stehen');
    gleich(null, $nb->tag('2026-12-05', 'UE3'));
    gleich(null, $nb->tag('2026-12-07', 'U3'), 'Der andere Bereich bleibt');
    gleich([], array_values(array_intersect(mitPlatz($nb, $fr), mitPlatz($nb, (int) $mo['id']))), 'Wer Freitag einen Platz hat, steht Montag hinten');
    $di = $nb->tagNachId($nb->morgenAuchRot((int) $mo['id'], $jetzt));
    gleich('2026-12-08', (string) $di['datum'], 'Montag → Dienstag');
    wirft(static function () use ($nb, $mo, $jetzt): void {
        $nb->morgenAuchRot((int) $mo['id'], $jetzt);
    }, 'Schon rot: nicht doppelt');
    wirft(static function () use ($nb, $fr): void {
        $nb->morgenAuchRot($fr, zeit('2026-12-08 09:00'));
    }, 'Der nächste Werktag ist vorbei');
    gleich('2026-12-07', Notbetreuung::naechsterWerktag('2026-12-05'), 'Samstag → Montag');
    gleich('2026-12-07', Notbetreuung::naechsterWerktag('2026-12-06'), 'Sonntag → Montag');
});

// ------------------------------------------------------- Aufheben

test('Rot aufheben (ab diesem Tag): nur offene, nicht gezählte Tage desselben Bereichs; gesperrte und geschlossene bleiben', function (): void {
    $nb = zrApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, $jetzt);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'UE3', 3, $jetzt);
    $id = static function (string $datum, string $bereich = 'U3') use ($nb): int {
        return (int) $nb->tag($datum, $bereich)['id'];
    };
    // Donnerstag gesperrt (gezählt), Montag geschlossen (gezählt).
    $nb->sperren($id('2026-12-10'), $jetzt);
    $nb->sperren($id('2026-12-07'), $jetzt);
    sqlTun($nb, "UPDATE tage SET status = 'geschlossen' WHERE id = ?", [$id('2026-12-07')]);

    wirft(static function () use ($nb, $id): void {
        $nb->tagLoeschen($id('2026-12-10'));
    }, 'Gesperrt: bleibt');
    wirft(static function () use ($nb, $id): void {
        $nb->rotAufhebenAb($id('2026-12-07'));
    }, 'Geschlossen: bleibt, auch „ab diesem Tag“');
    gleich(5, count(zrDaten($nb, 'U3')), 'Nichts aufgehoben');

    // Ab Dienstag: Di, Mi, Fr gehen; Do (gesperrt) bleibt; Montag davor und Ü3 bleiben.
    $ergebnis = $nb->rotAufhebenAb($id('2026-12-08'));
    gleich(['2026-12-08', '2026-12-09', '2026-12-11'], $ergebnis['aufgehoben']);
    gleich(['2026-12-10'], $ergebnis['geblieben']);
    gleich(['2026-12-07', '2026-12-10'], zrDaten($nb, 'U3'));
    gleich(['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'], zrDaten($nb, 'UE3'), 'Ü3 bleibt ganz');

    // Ein Tag: nur dieser.
    $nb->tagLoeschen($id('2026-12-09', 'UE3'));
    gleich(['2026-12-07', '2026-12-08', '2026-12-10', '2026-12-11'], zrDaten($nb, 'UE3'));
    // Ein gezählter, wieder geöffneter Tag ist erst nach dem Zurücknehmen der Zählung offen und nicht gezählt.
    $nb->wiederOeffnen($id('2026-12-10'), $jetzt);
    gleich(['aufgehoben' => ['2026-12-10'], 'geblieben' => []], $nb->rotAufhebenAb($id('2026-12-10')));
});

test('Nach dem Aufheben zeigt die Ampel Grün (oder Gelb); die Verteilung späterer Tage bleibt unverändert', function (): void {
    $nb = zrApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, $jetzt);
    $nb->setzeGelb('2026-12-10', true, 'Vielleicht', '2026-12-04');
    $vorher = [];
    foreach (['2026-12-09', '2026-12-10', '2026-12-11'] as $d) {
        $vorher[$d] = zrPlatz($nb, $d, 'U3');
    }
    // Ein Tag in der Mitte: Dienstag.
    $nb->tagLoeschen((int) $nb->tag('2026-12-08', 'U3')['id']);
    gleich('gruen', $nb->ampel('2026-12-08'), 'Dienstag wieder grün');
    foreach ($vorher as $d => $plaetze) {
        gleich($plaetze, zrPlatz($nb, $d, 'U3'), 'Verteilung am ' . $d . ' bleibt');
    }
    // Ab Donnerstag.
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-10', 'U3')['id']);
    gleich('gelb', $nb->ampel('2026-12-10'), 'Donnerstag: wieder Gelb, wie eingeschaltet');
    gleich('gruen', $nb->ampel('2026-12-11'), 'Freitag: wieder grün');
    gleich($vorher['2026-12-09'], zrPlatz($nb, '2026-12-09', 'U3'), 'Mittwoch bleibt, wie er war');
    gleich('rot', $nb->ampel('2026-12-07'));
});

// ------------------------------------------------------- Link für die rote Strecke

test('Link: Mo–Fr rot, der Link vom Montag öffnet Di bis Fr und gilt am Samstag nicht mehr; ebenso das Gerät', function (): void {
    $nb = zrApp();
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, zeit('2026-12-04 09:00'));
    $montag = zeit('2026-12-07 07:00');
    $code = $nb->elternLink('2026-12-07', $montag);
    $geraet = $nb->elternZugang('2026-12-07');
    foreach (['2026-12-07 23:59', '2026-12-08 00:00', '2026-12-09 12:00', '2026-12-10 08:00', '2026-12-11 23:59'] as $wann) {
        gleich('2026-12-07', $nb->elternLinkPruefen($code, zeit($wann)), 'Link gilt ' . $wann);
        gleich('2026-12-07', $nb->elternZugangGilt($geraet, zeit($wann)), 'Gerät gilt ' . $wann);
    }
    gleich(null, $nb->elternLinkPruefen($code, zeit('2026-12-12 00:00')), 'Samstag: Link abgelaufen');
    gleich(null, $nb->elternZugangGilt($geraet, zeit('2026-12-12 00:00')), 'Samstag: Gerät gesperrt');
    gleich('2026-12-11', $nb->elternLinkGiltBis('2026-12-07'));
    // Morgen in derselben Strecke: derselbe Link, auch an jedem weiteren Tag.
    gleich($code, $nb->elternLink('2026-12-08', $montag), 'Der Link für morgen ist der von heute');
    gleich($code, $nb->elternLink('2026-12-10', zeit('2026-12-09 18:00')), 'Mittwochabend: der für Donnerstag ist derselbe');
    gleich($code, $nb->elternLink('2026-12-11', zeit('2026-12-11 07:00')), 'Freitag: derselbe');
    // Am Freitag ist der Link für Samstag ein neuer (Samstag ist nicht rot).
    wahr($nb->elternLink('2026-12-12', zeit('2026-12-11 07:00')) !== $code, 'Samstag: ein anderer Link');
});

test('Link: Fr und Mo rot, der Link vom Freitag gilt auch Sa, So und Mo; am Di nicht mehr', function (): void {
    $nb = zrApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->ausloesen('2026-12-11', 'UE3', 3, $jetzt);
    $nb->ausloesen('2026-12-14', 'U3', 3, $jetzt);
    $freitag = zeit('2026-12-11 07:00');
    $code = $nb->elternLink('2026-12-11', $freitag);
    $geraet = $nb->elternZugang('2026-12-11');
    foreach (['2026-12-12 10:00', '2026-12-13 10:00', '2026-12-14 23:59'] as $wann) {
        gleich('2026-12-11', $nb->elternLinkPruefen($code, zeit($wann)), 'Link gilt ' . $wann);
        gleich('2026-12-11', $nb->elternZugangGilt($geraet, zeit($wann)), 'Gerät gilt ' . $wann);
    }
    gleich(null, $nb->elternLinkPruefen($code, zeit('2026-12-15 00:00')), 'Dienstag: abgelaufen');
    gleich(null, $nb->elternZugangGilt($geraet, zeit('2026-12-15 00:00')), 'Dienstag: Gerät gesperrt');
    gleich($code, $nb->elternLink('2026-12-12', $freitag), 'Der Samstag dazwischen gehört zur Strecke');
    gleich($code, $nb->elternLink('2026-12-14', zeit('2026-12-13 19:00')), 'Sonntagabend: der für Montag ist derselbe');
    // Ohne den Montag endet der Link wie bisher am Freitag um 24 Uhr.
    $nb->tagLoeschen((int) $nb->tag('2026-12-14', 'U3')['id']);
    gleich(null, $nb->elternLinkPruefen($code, zeit('2026-12-12 00:00')), 'Montag aufgehoben: Samstag abgelaufen');
    gleich('2026-12-11', $nb->elternLinkPruefen($code, zeit('2026-12-11 23:59')));
});

test('Link: Mo–Fr rot, dann Do und Fr aufgehoben: der Link vom Montag gilt am Donnerstag nicht mehr; ein neuer roter Tag verlängert', function (): void {
    $nb = zrApp();
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, zeit('2026-12-04 09:00'));
    $code = $nb->elternLink('2026-12-07', zeit('2026-12-07 07:00'));
    $geraet = $nb->elternZugang('2026-12-07');
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-10', 'U3')['id']);
    gleich('2026-12-07', $nb->elternLinkPruefen($code, zeit('2026-12-09 23:59')), 'Mittwoch gilt er noch');
    gleich(null, $nb->elternLinkPruefen($code, zeit('2026-12-10 00:00')), 'Donnerstag nicht mehr');
    gleich(null, $nb->elternZugangGilt($geraet, zeit('2026-12-10 08:00')), 'Das Gerät auch nicht');
    // Kommt der Donnerstag (anderer Bereich) am Mittwoch wieder dazu, gilt der Link wieder länger.
    $nb->ausloesen('2026-12-10', 'UE3', 3, zeit('2026-12-09 15:00'));
    gleich('2026-12-07', $nb->elternLinkPruefen($code, zeit('2026-12-10 08:00')), 'Ein Bereich reicht');
    gleich('2026-12-10', $nb->elternLinkGiltBis('2026-12-08'));
});

test('Link erneuern in einer Strecke: alter Link und alte Geräte sofort nicht mehr, der neue gilt für den Rest der Strecke', function (): void {
    $nb = zrApp();
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, zeit('2026-12-04 09:00'));
    $alt = $nb->elternLink('2026-12-07', zeit('2026-12-07 07:00'));
    $altesGeraet = $nb->elternZugang('2026-12-07');
    $mittwoch = zeit('2026-12-09 10:00');
    gleich($alt, $nb->elternLink('2026-12-10', $mittwoch), 'Vorher: morgen derselbe');
    $neu = $nb->elternLinkErneuern('2026-12-10', $mittwoch); // „Link erneuern“ für morgen erneuert die ganze Strecke
    wahr($neu !== $alt);
    gleich(null, $nb->elternLinkPruefen($alt, $mittwoch), 'Alter Link gilt nicht mehr');
    gleich(null, $nb->elternZugangGilt($altesGeraet, $mittwoch), 'Altes Gerät gesperrt');
    gleich($neu, $nb->elternLink('2026-12-09', $mittwoch), 'Heute: der neue');
    gleich($neu, $nb->elternLink('2026-12-10', $mittwoch), 'Morgen: der neue');
    $datum = (string) $nb->elternLinkPruefen($neu, $mittwoch);
    $neuesGeraet = $nb->elternZugang($datum);
    gleich($datum, $nb->elternZugangGilt($neuesGeraet, zeit('2026-12-11 23:59')), 'Neues Gerät bis Freitag');
    gleich(null, $nb->elternZugangGilt($neuesGeraet, zeit('2026-12-12 00:00')), 'Samstag nicht mehr');
    gleich(null, $nb->elternLinkPruefen($neu, zeit('2026-12-12 00:00')));
    // Es bleibt ein einziger Link gespeichert.
    gleich(1, count((array) json_decode($nb->einstellung('eltern_links'), true)));
});

// ------------------------------------------------------- Seiten (feste Uhr, direkt gerendert)

test('Karte „Link für die Eltern“: „gilt bis Fr, 11.12.“; liegt morgen in derselben Strecke, ein Link für beide Tage', function (): void {
    $nb = zrApp();
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 3, zeit('2026-12-04 09:00'));
    $montag = zeit('2026-12-07 07:00');
    $html = (new Ansicht($nb, $montag, str_repeat('a', 64)))->adminTag('2026-12-07', '2026-12-07', null, 'https://notbetreuung.test');
    $code = Notbetreuung::linkAnzeige($nb->elternLink('2026-12-07', $montag));
    enthaelt('Gilt bis Fr, 11.12., 24 Uhr', $html);
    enthaelt('morgen ist es derselbe Link', $html);
    gleich(1, substr_count($html, '<span class="link-text"'), 'Ein Link');
    enthaelt('>https://notbetreuung.test/l/' . $code . '</span>', $html);
    gleich(1, substr_count($html, 'value="link_erneuern"'), 'Ein „Link erneuern“');

    // Sonntag: heute nicht rot, morgen beginnt die Strecke. Zwei Links, der für morgen gilt bis Freitag.
    $sonntag = zeit('2026-12-06 19:00');
    $html = (new Ansicht($nb, $sonntag, str_repeat('a', 64)))->adminTag('2026-12-06', '2026-12-06', null, 'https://notbetreuung.test');
    gleich(2, substr_count($html, '<span class="link-text"'), 'Zwei Links');
    enthaelt('Gilt heute bis 24 Uhr.', $html);
    enthaelt('Gilt ab sofort bis Fr, 11.12., 24 Uhr', $html);

    // Ein einzelner roter Tag: wie bisher.
    $einzeln = zrApp();
    $einzeln->ausloesen('2026-12-09', 'U3', 3, zeit('2026-12-04 09:00'));
    $html = (new Ansicht($einzeln, zeit('2026-12-09 07:00'), str_repeat('a', 64)))->adminTag('2026-12-09', '2026-12-09', null, 'https://notbetreuung.test');
    enthaelt('Gilt heute bis 24 Uhr.', $html);
    enthaelt('Gilt ab sofort bis morgen 24 Uhr.', $html);
    gleich(2, substr_count($html, '<span class="link-text"'));
});

test('Eltern-Seite: die Leiste der Tage steht über der Ampel, der gezeigte Tag ist markiert', function (): void {
    $nb = zrApp();
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 3, zeit('2026-12-04 09:00'));
    $montag = zeit('2026-12-07 07:00');
    $daten = $nb->datenAb('2026-12-07');
    $ansicht = new Ansicht($nb, $montag, str_repeat('a', 64));
    $html = $ansicht->eltern('/', '2026-12-08', '2026-12-07', $daten, [], null);
    $leiste = strpos($html, '<nav class="tage reiter" aria-label="Tage zum Ansehen">');
    wahr($leiste !== false, 'Die Leiste ist da');
    wahr($leiste < strpos($html, '<h2>Ampel auf'), 'Über der Ampel');
    enthaelt('<a href="/?tag=2026-12-08" class="aktiv" aria-current="page">', $html, 'Der gezeigte Tag ist markiert');
    enthaelt('<a href="/">', $html, 'Heute steht darin');
    enthaelt('<a href="/?tag=2026-12-09">', $html);
    gleich(1, substr_count($html, 'aria-current="page"'), 'Nur ein Tag markiert');
    // Heute gezeigt: heute markiert.
    $html = $ansicht->eltern('/', '2026-12-07', '2026-12-07', $daten, [], null);
    enthaelt('<a href="/" class="aktiv" aria-current="page">', $html);
});

test('Fragen und Antworten: bei „Und Geschwister?“ steht der Satz wörtlich', function (): void {
    $nb = zrApp();
    $html = (new Ansicht($nb, zeit('2026-12-07 07:00'), str_repeat('a', 64)))->eltern('/', '2026-12-07', '2026-12-07', [], [], null);
    enthaelt('Und Geschwister?', $html);
    enthaelt('Jedes Kind zählt für sich. Bekommt nur eins deiner Kinder einen Platz, kannst du ihn abgeben, oder du fragst die Leitung, '
        . 'ob sie dem Geschwisterkind einen freien Platz gibt. Du kannst auf einem Gerät mehrere Kinder auswählen.', $html);
});

test('Seite „Tag“: „Rot bis“ im Formular, „Morgen auch rot“ mit Fenster für „rot“, „Rot aufheben“ und „ab diesem Tag“', function (): void {
    $nb = zrApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 3, $jetzt);
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-07', '2026-12-04', null);
    enthaelt('<input type="date" name="bis_tag" min="2026-12-07"', $html, 'Ü3 noch nicht ausgelöst: „Rot bis“');
    enthaeltNicht('value="morgen_rot"', $html, 'Dienstag ist für U3 schon rot');
    enthaelt('<summary>Rot aufheben</summary>', $html);
    enthaelt('value="tag_loeschen"', $html);
    enthaelt('value="rot_aufheben_ab"', $html);
    enthaelt('auch für 08.12.2026, 09.12.2026.', $html, 'Die späteren Tage stehen da');
    // Am letzten Tag: „Morgen auch rot“, kein „ab diesem Tag“.
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-09', '2026-12-04', null);
    enthaelt('value="morgen_rot"', $html);
    enthaelt('U3 auch am ' . nb_datum_lang('2026-12-10') . ' auslösen?', $html);
    enthaelt('name="bestaetigung" required pattern=', $html, 'Erst nach „rot“');
    enthaeltNicht('value="rot_aufheben_ab"', $html);
    // Gesperrt: kein „Rot aufheben“.
    $nb->sperren((int) $nb->tag('2026-12-09', 'U3')['id'], $jetzt);
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-09', '2026-12-04', null);
    enthaeltNicht('<summary>Rot aufheben</summary>', $html);
    enthaeltNicht('value="tag_loeschen"', $html);
});

test('Hilfe und Handbuch beschreiben den Zeitraum, „Morgen auch rot“, das Aufheben und den Link für die rote Strecke', function (): void {
    $texte = (new Ansicht(neueApp(), zeit('2026-12-07 07:00'), ''))->hilfeTexte();
    $hilfe = '';
    foreach ($texte as [$titel, $saetze]) {
        $hilfe .= ' ' . implode(' ', $saetze);
    }
    foreach (['„Rot bis“', '„Morgen auch rot“', '„Rot aufheben“', 'bis 24 Uhr des letzten'] as $stelle) {
        enthaelt($stelle, $hilfe, 'Hilfe');
    }
    $readme = (string) file_get_contents(nb_wurzel() . '/docs/HANDBUCH.md');
    foreach (['Rot bis', 'Morgen auch rot', 'Rot aufheben ab diesem Tag', 'Rote Strecke'] as $stelle) {
        enthaelt($stelle, $readme, 'Handbuch');
    }
});

// ------------------------------------------------------- über php-cgi

if (!class_exists('SeitenApp', false)) {
    // Nur Klasse und Hilfen von test_seiten.php, seine Tests laufen hier nicht mit.
    $zrVorher = $GLOBALS['nb_tests'];
    require_once __DIR__ . '/test_seiten.php';
    $GLOBALS['nb_tests'] = $zrVorher;
}
/** Eine Zeile Set-Cookie für $name aus einer Antwort ('' = keine). */
function zrKeksZeile(array $antwort, string $name): string
{
    foreach ($antwort['kopf'] as $zeile) {
        if (stripos($zeile, 'Set-Cookie: ' . $name . '=') === 0) {
            return $zeile;
        }
    }
    return '';
}

/** Ist das die offene Eltern-Seite (eine Ampel)? */
function zrOffen(string $html): bool
{
    return strpos($html, '<h2>Ampel auf ') !== false && strpos($html, 'class="karte gesperrt"') === false;
}

/** Nur die Karte „Link für die Eltern“ aus einer Seite der Leitung. */
function zrKarteAus(string $html): string
{
    $anfang = strpos($html, '<section class="karte eltern-link">');
    $ende = $anfang === false ? false : strpos($html, '</section>', $anfang);
    return $ende === false ? '' : substr($html, $anfang, $ende - $anfang);
}

$cgi = seitenCgi();
if ($cgi === null) {
    test('Die Seitentests von test_zeitraum', static function (): void {
        uebersprungen('php-cgi fehlt');
    });
    return;
}

test('Seiten: Zeitraum, „Morgen auch rot“ und „Rot aufheben ab diesem Tag“ über die Formulare der Leitung', function () use ($cgi) {
    // php-cgi kennt keine gestellte Uhr: die Daten liegen in der Zukunft, die Erwartungen folgen aus ihnen.
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $von = seitenDatum();
    $bis = nb_tag_weiter($von, 6); // sieben Tage: immer fünf Werktage
    $werktage = [];
    for ($d = $von; $d <= $bis; $d = nb_tag_weiter($d, 1)) {
        if (!Notbetreuung::istWochenende($d)) {
            $werktage[] = $d;
        }
    }
    gleich(5, count($werktage));
    $seite = '/admin?seite=tag&datum=' . $von;
    $felder = ['aktion' => 'ausloesen', 'seite' => 'tag', 'datum' => $von, 'bereich' => 'UE3', 'plaetze' => '4', 'bis_tag' => $bis];
    $text = $app->schicken('l', $seite, $felder)['text'];
    enthaelt('Zum Auslösen tippe rot in das Feld.', $text, 'Ohne „rot“ nichts');
    gleich([], zrDaten($app->nb(), 'UE3'));
    $text = $app->schicken('l', $seite, $felder + ['bestaetigung' => 'rot'])['text'];
    enthaelt('Rot an 5 Tagen: ' . implode(', ', array_map('nb_datum_kurz', $werktage)) . '.', $text);
    $nb = $app->nb();
    gleich($werktage, zrDaten($nb, 'UE3'));

    // „Morgen auch rot“ am letzten Tag.
    $letzter = end($werktage);
    $tagId = (int) $nb->tag($letzter, 'UE3')['id'];
    $naechster = Notbetreuung::naechsterWerktag($letzter);
    $text = $app->schicken('l', '/admin?seite=tag&datum=' . $letzter, ['aktion' => 'morgen_rot', 'seite' => 'tag', 'datum' => $letzter, 'tag_id' => (string) $tagId])['text'];
    enthaelt('Zum Auslösen tippe rot in das Feld.', $text);
    gleich(null, $app->nb()->tag($naechster, 'UE3'));
    $text = $app->schicken('l', '/admin?seite=tag&datum=' . $letzter, ['aktion' => 'morgen_rot', 'seite' => 'tag', 'datum' => $letzter, 'tag_id' => (string) $tagId, 'bestaetigung' => 'rot'])['text'];
    enthaelt('Ü3 ist auch am ' . nb_datum_lang($naechster) . ' ausgelöst, mit 4 Plätzen.', $text);
    gleich(4, (int) $app->nb()->tag($naechster, 'UE3')['plaetze']);

    // „Rot aufheben ab diesem Tag“ ab dem zweiten Werktag; der erste bleibt.
    $zweiter = $werktage[1];
    $felder = ['aktion' => 'rot_aufheben_ab', 'seite' => 'tag', 'datum' => $zweiter, 'tag_id' => (string) $app->nb()->tag($zweiter, 'UE3')['id']];
    enthaelt('Setze bitte das Häkchen', $app->schicken('l', '/admin?seite=tag&datum=' . $zweiter, $felder)['text']);
    $text = $app->schicken('l', '/admin?seite=tag&datum=' . $zweiter, $felder + ['sicher' => '1'])['text'];
    enthaelt('Rot ist aufgehoben für ', $text);
    gleich([$werktage[0]], zrDaten($app->nb(), 'UE3'));
    gleich('gruen', $app->nb()->ampel($zweiter));
    gleich(false, strpos($text, 'Weiter rot für den anderen Bereich'));

    // Bleibt der andere Bereich rot, sagen es beide Meldungen.
    $app->nb()->ausloesen($zweiter, 'UE3', 1, nb_jetzt());
    $app->nb()->ausloesen($zweiter, 'U3', 1, nb_jetzt());
    $felder = ['aktion' => 'rot_aufheben_ab', 'seite' => 'tag', 'datum' => $zweiter, 'tag_id' => (string) $app->nb()->tag($zweiter, 'UE3')['id'], 'sicher' => '1'];
    enthaelt('Weiter rot für den anderen Bereich: ' . nb_datum_kurz($zweiter) . '.', $app->schicken('l', '/admin?seite=tag&datum=' . $zweiter, $felder)['text']);
    $app->nb()->ausloesen($zweiter, 'UE3', 1, nb_jetzt());
    $felder = ['aktion' => 'tag_loeschen', 'seite' => 'tag', 'datum' => $zweiter, 'tag_id' => (string) $app->nb()->tag($zweiter, 'UE3')['id'], 'sicher' => '1'];
    enthaelt('Rot ist für diesen Tag aufgehoben. U3 ist an dem Tag weiter rot.', $app->schicken('l', '/admin?seite=tag&datum=' . $zweiter, $felder)['text']);

    // „Rot aufheben“ für den ersten.
    $felder = ['aktion' => 'tag_loeschen', 'seite' => 'tag', 'datum' => $werktage[0], 'tag_id' => (string) $app->nb()->tag($werktage[0], 'UE3')['id'], 'sicher' => '1'];
    enthaelt('Rot ist für diesen Tag aufgehoben.', $app->schicken('l', $seite, $felder)['text']);
    gleich([], zrDaten($app->nb(), 'UE3'));
});

test('Seiten: das Cookie des Geräts läuft bis zum Ende der roten Strecke und wird länger, wenn ein roter Tag dazukommt', function () use ($cgi) {
    // php-cgi kennt keine gestellte Uhr: heute ist der echte Tag, die Erwartungen folgen aus ihm.
    $app = new SeitenApp($cgi);
    $app->mitZugang = false;
    $nb = $app->nb();
    beispielKinder($nb, 3, 3, 4);
    $jetzt = nb_jetzt();
    $heute = $jetzt->format('Y-m-d');
    $zweiter = Notbetreuung::naechsterWerktag($heute);
    $nb->ausloesen($heute, 'UE3', 3, $jetzt);
    $nb->ausloesen($zweiter, 'UE3', 3, $jetzt);
    $antwort = $app->anfrage('e', 'GET', $app->link());
    gleich(303, $antwort['status']);
    $zone = nb_zeitzone();
    enthaelt('expires=' . gmdate('D, d M Y H:i:s', Notbetreuung::tagesEnde($zweiter, $zone)) . ' GMT', zrKeksZeile($antwort, 'nb_l'), 'Bis zum Ende der Strecke');
    // Ein dritter roter Tag: beim nächsten Aufruf läuft das Cookie bis dahin.
    $dritter = Notbetreuung::naechsterWerktag($zweiter);
    $app->nb()->ausloesen($dritter, 'U3', 3, $jetzt);
    $seite = $app->anfrage('e', 'GET', '/');
    wahr(zrOffen($seite['text']));
    enthaelt('expires=' . gmdate('D, d M Y H:i:s', Notbetreuung::tagesEnde($dritter, $zone)) . ' GMT', zrKeksZeile($seite, 'nb_l'), 'Verlängert');
    // Die Karte der Leitung zeigt einen Link für heute und morgen.
    $app->anmelden('l');
    $karte = zrKarteAus($app->anfrage('l', 'GET', '/admin?seite=tag')['text']);
    gleich(1, substr_count($karte, '<span class="link-text"'), 'Ein Link für die Strecke');
    // Ohne Strecke (ein einzelner Tag) setzt / kein Cookie neu, wie bisher.
    $einzeln = new SeitenApp($cgi);
    $einzeln->mitZugang = false;
    beispielKinder($einzeln->nb(), 3, 3, 4);
    $einzeln->nb()->ausloesen($heute, 'UE3', 3, $jetzt);
    $einzeln->anfrage('e', 'GET', $einzeln->link());
    gleich('', zrKeksZeile($einzeln->anfrage('e', 'GET', '/'), 'nb_l'), 'Einzelner Tag: kein neues Cookie');
});
