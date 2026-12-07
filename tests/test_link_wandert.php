<?php
// Der Link für die Eltern bleibt, wenn die Leitung in einer roten Strecke
// einzelne Tage aufhebt.
//
// - Mo bis Fr rot, Link L: wird Mo aufgehoben, gilt L am Di bis Fr weiter, und
//   am Di entsteht kein neuer Link. Wird Mi aufgehoben, gilt L am Do und Fr
//   weiter. Werden Do und Fr aufgehoben, gilt L nur noch bis Mi.
// - Ein Gerät, das L schon geöffnet hatte, kommt danach weiter hinein; ein
//   Siegel zu einem fremden oder erneuerten Link gilt nicht.
// - „Link erneuern“ ersetzt L unter allen Daten und nennt in der Warnung das
//   Ende der Strecke; die Bestätigung beim Aufheben sagt, dass der Link bleibt.
// - Die Strecken für Kommentare, freie Plätze und Tausch rechnen weiter live
//   aus den roten Tagen.
//
// Feste Uhr (zeit()). Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede
// Datenbank im Speicher oder in einem Wegwerf-Ordner. 2026-12-07 ist ein Montag.

declare(strict_types=1);

/**
 * Klasse und Hilfen von test_seiten.php (SeitenApp, enthaelt …) erst beim Lauf
 * laden (wie test_kommentar_strecke.php): test_seiten.php kommt im Alphabet später.
 */
function lwCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

/** Mo 07.12. bis Fr 11.12. rot (Bereich $bereich), der Link L am Sonntagabend für Montag erzeugt. @return array{nb:Notbetreuung,code:string,geraet:string} */
function lwWoche(string $bereich = 'U3'): array
{
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', $bereich, 2, zeit('2026-12-04 09:00'));
    $code = $nb->elternLink('2026-12-07', zeit('2026-12-06 19:00'));
    return ['nb' => $nb, 'code' => $code, 'geraet' => $nb->elternZugang('2026-12-07')];
}

/** Die gespeicherten Links (Datum => Link). @return array<string,string> */
function lwLinks(Notbetreuung $nb): array
{
    return (array) json_decode($nb->einstellung('eltern_links'), true);
}

/** Gilt der Link um $wann (irgendein Tag als Treffer)? */
function lwGilt(Notbetreuung $nb, string $code, string $wann): bool
{
    return $nb->elternLinkPruefen($code, zeit($wann)) !== null;
}

/** Kommt das Gerät um $wann hinein? */
function lwGeraet(Notbetreuung $nb, string $geraet, string $wann): bool
{
    return $nb->elternZugangGilt($geraet, zeit($wann)) !== null;
}

/** Nur die Karte „Link für die Eltern“ aus einer Seite der Leitung. */
function lwKarte(string $html): string
{
    $anfang = strpos($html, '<section class="karte eltern-link">');
    $ende = $anfang === false ? false : strpos($html, '</section>', $anfang);
    return $ende === false ? '' : substr($html, $anfang, $ende - $anfang);
}

// ------------------------------------------------------- Der Link wandert mit

test('Mo bis Fr rot, Mo aufgehoben: der Link vom Sonntag gilt Di bis Fr weiter, am Di entsteht kein neuer', function (): void {
    ['nb' => $nb, 'code' => $code, 'geraet' => $geraet] = lwWoche();
    $nb->tagLoeschen((int) $nb->tag('2026-12-07', 'U3')['id']);
    foreach (['2026-12-06 21:00', '2026-12-07 12:00', '2026-12-08 07:00', '2026-12-09 12:00', '2026-12-11 23:59'] as $wann) {
        wahr(lwGilt($nb, $code, $wann), 'Link gilt ' . $wann);
        wahr(lwGeraet($nb, $geraet, $wann), 'Das Gerät vom Sonntag kommt hinein ' . $wann);
    }
    wahr(!lwGilt($nb, $code, '2026-12-12 00:00'), 'Samstag: abgelaufen');
    wahr(!lwGeraet($nb, $geraet, '2026-12-12 00:00'), 'Samstag: Gerät gesperrt');
    // Kein neuer Link: die Karte zeigt am Montag für morgen und am Dienstag für heute denselben.
    gleich($code, $nb->elternLink('2026-12-08', zeit('2026-12-07 07:00')), 'Montag: der für Dienstag ist L');
    gleich($code, $nb->elternLink('2026-12-08', zeit('2026-12-08 07:00')), 'Dienstag: L');
    gleich($code, $nb->elternLink('2026-12-11', zeit('2026-12-11 07:00')), 'Freitag: L');
    gleich(['2026-12-07' => $code, '2026-12-08' => $code], lwLinks($nb), 'L steht zusätzlich unter dem Dienstag');
    // Das Cookie des Geräts läuft bis zum Ende der Strecke, auch für das Datum vom Montag.
    gleich('2026-12-11', $nb->elternLinkGiltBis('2026-12-07'));
});

test('Mo bis Fr rot, Mo über „Rot aufheben ab diesem Tag“ in einem Bereich, der andere bleibt Di bis Fr rot: L gilt weiter', function (): void {
    ['nb' => $nb, 'code' => $code, 'geraet' => $geraet] = lwWoche();
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-11', 'UE3', 2, zeit('2026-12-04 09:00'));
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-07', 'U3')['id']);
    gleich([], array_values(array_filter(['2026-12-07', '2026-12-08', '2026-12-11'], static function (string $d) use ($nb): bool {
        return $nb->tag($d, 'U3') !== null;
    })), 'U3 ist ganz aufgehoben');
    wahr(lwGilt($nb, $code, '2026-12-10 08:00'), 'Do: L gilt (Ü3 ist rot)');
    wahr(lwGeraet($nb, $geraet, '2026-12-11 23:59'), 'Fr: das Gerät kommt hinein');
    gleich($code, $nb->elternLink('2026-12-08', zeit('2026-12-08 07:00')));
});

test('Mo bis Fr rot, Mi aufgehoben: L gilt Mo und Di, und am Do und Fr weiter; das Gerät auch', function (): void {
    ['nb' => $nb, 'code' => $code, 'geraet' => $geraet] = lwWoche();
    $nb->tagLoeschen((int) $nb->tag('2026-12-09', 'U3')['id']);
    foreach (['2026-12-07 12:00', '2026-12-08 23:59', '2026-12-10 08:00', '2026-12-11 23:59'] as $wann) {
        wahr(lwGilt($nb, $code, $wann), 'Link gilt ' . $wann);
        wahr(lwGeraet($nb, $geraet, $wann), 'Gerät gilt ' . $wann);
    }
    wahr(!lwGilt($nb, $code, '2026-12-12 00:00'), 'Samstag: abgelaufen');
    gleich($code, $nb->elternLink('2026-12-10', zeit('2026-12-09 18:00')), 'Mittwochabend: der für Donnerstag ist L');
    gleich(['2026-12-07' => $code, '2026-12-10' => $code], lwLinks($nb));
    gleich('2026-12-11', $nb->elternLinkGiltBis('2026-12-07'));
    // Mi selbst ist kein roter Tag mehr: dort gibt es wie an jedem anderen Tag einen eigenen Link.
    wahr($nb->elternLink('2026-12-09', zeit('2026-12-09 07:00')) !== $code, 'Mittwoch: eigener Link');
    gleich($code, $nb->elternLink('2026-12-10', zeit('2026-12-09 18:00')), 'L bleibt daneben für Donnerstag');
});

test('Mo bis Fr rot, Do und Fr aufgehoben: L gilt nur noch bis Mi, es wandert nichts', function (): void {
    ['nb' => $nb, 'code' => $code, 'geraet' => $geraet] = lwWoche();
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-10', 'U3')['id']);
    wahr(lwGilt($nb, $code, '2026-12-09 23:59'), 'Mittwoch gilt er noch');
    wahr(!lwGilt($nb, $code, '2026-12-10 00:00'), 'Donnerstag nicht mehr');
    wahr(!lwGeraet($nb, $geraet, '2026-12-10 08:00'), 'Das Gerät auch nicht');
    gleich(['2026-12-07' => $code], lwLinks($nb), 'Nur der eine Eintrag');
    gleich('2026-12-09', $nb->elternLinkGiltBis('2026-12-07'));
});

test('Zweimal aufgehoben (Mo, dann Di): L wandert weiter auf den Mittwoch', function (): void {
    ['nb' => $nb, 'code' => $code, 'geraet' => $geraet] = lwWoche();
    $nb->tagLoeschen((int) $nb->tag('2026-12-07', 'U3')['id']);
    $nb->tagLoeschen((int) $nb->tag('2026-12-08', 'U3')['id']);
    wahr(lwGilt($nb, $code, '2026-12-08 12:00'), 'Di (Vorabend des Mittwochs)');
    wahr(lwGilt($nb, $code, '2026-12-11 23:59'), 'Fr');
    wahr(lwGeraet($nb, $geraet, '2026-12-10 08:00'), 'Das Gerät vom Sonntag am Do');
    gleich($code, $nb->elternLink('2026-12-09', zeit('2026-12-09 07:00')));
});

test('Ein Tag ohne Rot und ein einzelner roter Tag: Aufheben ändert an den Links nichts', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $nb->ausloesen('2026-12-09', 'U3', 2, zeit('2026-12-04 09:00'));
    $heute = $nb->elternLink('2026-12-09', zeit('2026-12-09 07:00'));
    $morgen = $nb->elternLink('2026-12-10', zeit('2026-12-09 07:00'));
    $vorher = lwLinks($nb);
    $nb->tagLoeschen((int) $nb->tag('2026-12-09', 'U3')['id']);
    gleich($vorher, lwLinks($nb));
    gleich($heute, $nb->elternLink('2026-12-09', zeit('2026-12-09 07:00')));
    gleich($morgen, $nb->elternLink('2026-12-10', zeit('2026-12-09 07:00')));
});

// ------------------------------------------------------- Siegel und Erneuern

test('Siegel nach dem Wandern: nur derselbe Link zählt, ein fremder oder erneuerter nicht', function (): void {
    ['nb' => $nb, 'code' => $code, 'geraet' => $geraet] = lwWoche();
    // Ein Gerät mit dem Link vom Sonntag (ein anderer Link, kein roter Tag).
    $sonntag = $nb->elternLink('2026-12-06', zeit('2026-12-06 19:00'));
    wahr($sonntag !== $code);
    $fremd = $nb->elternZugang('2026-12-06');
    $nb->tagLoeschen((int) $nb->tag('2026-12-07', 'U3')['id']);
    wahr(lwGeraet($nb, $geraet, '2026-12-08 08:00'), 'Das Gerät mit L kommt hinein');
    wahr(!lwGeraet($nb, $fremd, '2026-12-08 08:00'), 'Das Gerät mit dem Link vom Sonntag nicht');
    // Ein Siegel einer anderen App (anderes Geheimnis) mit demselben Datum passt nicht.
    $andere = lwWoche()['nb'];
    $andere->tagLoeschen((int) $andere->tag('2026-12-07', 'U3')['id']);
    wahr(!lwGeraet($nb, $andere->elternZugang('2026-12-07'), '2026-12-08 08:00'), 'Siegel einer anderen App');
    // Verändert, ohne Siegel, Datum allein: nichts.
    foreach ([substr($geraet, 0, -1) . (substr($geraet, -1) === 'a' ? 'b' : 'a'), '2026-12-07', '2026-12-08.' . substr($geraet, 11)] as $wert) {
        wahr(!lwGeraet($nb, $wert, '2026-12-08 08:00'), 'gesperrt: ' . $wert);
    }
    // „Link erneuern“ (für morgen, am Montag) ersetzt L unter allen Daten.
    $montag = zeit('2026-12-07 10:00');
    $neu = $nb->elternLinkErneuern('2026-12-08', $montag);
    wahr($neu !== $code && $neu !== $sonntag, 'Der neue ist ein anderer');
    gleich(['2026-12-07' => $neu, '2026-12-08' => $neu], lwLinks($nb), 'L steht nirgends mehr');
    foreach (['2026-12-07 10:00', '2026-12-08 08:00', '2026-12-11 12:00'] as $wann) {
        wahr(!lwGilt($nb, $code, $wann), 'L gilt nicht mehr ' . $wann);
        wahr(!lwGeraet($nb, $geraet, $wann), 'Das alte Gerät ist draußen ' . $wann);
        wahr(lwGilt($nb, $neu, $wann), 'Der neue gilt ' . $wann);
    }
    gleich($neu, $nb->elternLink('2026-12-08', $montag));
    $neuesGeraet = $nb->elternZugang((string) $nb->elternLinkPruefen($neu, $montag));
    wahr(lwGeraet($nb, $neuesGeraet, '2026-12-11 23:59'), 'Neues Gerät bis Freitag');
});

test('„Link erneuern“ für heute nach dem Wandern über eine Lücke (Mi aufgehoben): auch Do und Fr bekommen den neuen', function (): void {
    ['nb' => $nb, 'code' => $code] = lwWoche();
    $nb->tagLoeschen((int) $nb->tag('2026-12-09', 'U3')['id']);
    $neu = $nb->elternLinkErneuern('2026-12-07', zeit('2026-12-07 07:00'));
    gleich(['2026-12-07' => $neu, '2026-12-10' => $neu], lwLinks($nb));
    wahr(!lwGilt($nb, $code, '2026-12-10 08:00'), 'L am Do nicht mehr');
    wahr(lwGilt($nb, $neu, '2026-12-10 08:00'), 'Der neue am Do');
});

// ------------------------------------------------------- Seite der Leitung

test('Link erneuern, nachdem die Strecke nach vorne gewachsen ist: auch der Link unter dem späteren Tag gilt nicht mehr', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    // Di bis Fr rot; am Montag früh holt die Leitung den Link für morgen (Di), dann wird auch Mo rot.
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-11', 'U3', 2, zeit('2026-12-06 20:00'));
    $montag = zeit('2026-12-07 07:00');
    $alt = $nb->elternLink('2026-12-08', $montag);
    $altGeraet = $nb->elternZugang('2026-12-08');
    $nb->ausloesen('2026-12-07', 'U3', 2, $montag);
    $heute = $nb->elternLink('2026-12-07', $montag);
    wahr($heute !== $alt, 'Für Mo ein zweiter Link');
    wahr(lwGilt($nb, $alt, '2026-12-07 07:05'), 'Die Karte zu öffnen ändert den ersten Link nicht');
    // Der erste Link ist in eine falsche Gruppe geraten: „Link erneuern“ (heute).
    $neu = $nb->elternLinkErneuern('2026-12-07', zeit('2026-12-07 07:10'));
    foreach (['2026-12-07 07:10', '2026-12-08 12:00', '2026-12-11 23:59'] as $wann) {
        wahr(!lwGilt($nb, $alt, $wann), 'Der Link unter Di gilt nicht mehr ' . $wann);
        wahr(!lwGilt($nb, $heute, $wann), 'Der Link unter Mo gilt nicht mehr ' . $wann);
        wahr(!lwGeraet($nb, $altGeraet, $wann), 'Das Gerät mit dem Link unter Di kommt nicht mehr hinein ' . $wann);
        wahr(lwGilt($nb, $neu, $wann), 'Der neue gilt ' . $wann);
    }
    wahr(!lwGilt($nb, $neu, '2026-12-12 00:00'), 'Samstag: abgelaufen');
    gleich(['2026-12-07' => $neu], lwLinks($nb), 'Gespeichert ist nur der neue, unter Mo');
    gleich($neu, $nb->elternLink('2026-12-08', zeit('2026-12-07 07:15')), 'Die Karte zeigt für morgen denselben');

    // „Link erneuern“ für morgen (Di), nachdem Mo dazukam: ebenso nur noch ein Link.
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-11', 'U3', 2, zeit('2026-12-05 20:00'));
    $alt = $nb->elternLink('2026-12-08', zeit('2026-12-07 06:00'));
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 06:10'));
    $neu = $nb->elternLinkErneuern('2026-12-08', zeit('2026-12-07 06:20'));
    wahr(!lwGilt($nb, $alt, '2026-12-08 12:00'), 'Erneuern für Di ersetzt den Link unter Di');
    wahr(lwGilt($nb, $neu, '2026-12-11 12:00'));
    gleich(1, count(array_unique(lwLinks($nb))), 'Nur noch ein Link');
});

test('Bestätigung beim Aufheben: „Der Link für die Eltern bleibt gleich.“, nur wenn rote Tage der Strecke bleiben', function (): void {
    lwCgi(); // enthaelt() und enthaeltNicht()
    $satz = 'Der Link für die Eltern bleibt gleich.';
    ['nb' => $nb] = lwWoche();
    $jetzt = zeit('2026-12-04 09:00');
    // Montag: einzeln bleibt Di bis Fr; „ab hier“ nimmt alles.
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-07', '2026-12-04', null);
    enthaelt('die anderen Tage bleiben, wie sie sind. ' . $satz . '</label>', $html);
    enthaelt('Gesperrte und geschlossene Tage bleiben.</label>', $html, '„ab hier“ am Montag: nichts bleibt');
    gleich(1, substr_count($html, $satz));
    // Mittwoch: beide Male bleiben Mo und Di.
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-09', '2026-12-04', null);
    gleich(2, substr_count($html, $satz));
    // Ein einzelner roter Tag: kein Satz.
    $einzeln = neueApp();
    $einzeln->ausloesen('2026-12-09', 'U3', 2, $jetzt);
    enthaeltNicht($satz, (new Ansicht($einzeln, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-09', '2026-12-04', null));
});

test('Karte „Link für die Eltern“: die Warnung bei „Link erneuern“ nennt das Ende der Strecke, auch nach einer Lücke', function (): void {
    lwCgi(); // enthaelt() und enthaeltNicht()
    ['nb' => $nb, 'code' => $code] = lwWoche();
    $html = lwKarte((new Ansicht($nb, zeit('2026-12-07 07:00'), str_repeat('a', 64)))->adminTag('2026-12-07', '2026-12-07', null, 'https://notbetreuung.test'));
    enthaelt('Der alte gilt dann sofort nicht mehr, auch nicht für die roten Tage bis Fr, 11.12., und nicht auf Geräten, die ihn schon geöffnet haben.', $html);
    // Mi aufgehoben, heute Di: der Link gilt heute bis 24 Uhr und dann wieder Do und Fr.
    $nb->tagLoeschen((int) $nb->tag('2026-12-09', 'U3')['id']);
    $dienstag = zeit('2026-12-08 07:00');
    $html = lwKarte((new Ansicht($nb, $dienstag, str_repeat('a', 64)))->adminTag('2026-12-08', '2026-12-08', null, 'https://notbetreuung.test'));
    enthaelt('value="https://notbetreuung.test/l/' . Notbetreuung::linkAnzeige($code) . '"', $html, 'Heute: L');
    enthaelt('Gilt heute bis 24 Uhr.', $html);
    enthaelt('auch nicht für die roten Tage bis Fr, 11.12., und nicht auf Geräten', $html);
    // Ein einzelner Tag: wie bisher, ohne Tag.
    $einzeln = neueApp();
    $html = lwKarte((new Ansicht($einzeln, zeit('2026-12-09 07:00'), str_repeat('a', 64)))->adminTag('2026-12-09', '2026-12-09', null, 'https://notbetreuung.test'));
    enthaelt('Der alte gilt dann sofort nicht mehr, auch nicht auf Geräten, die ihn schon geöffnet haben.', $html);
});

test('Hilfe, Fragen und Handbuch nennen, dass der Link beim Aufheben bleibt', function (): void {
    lwCgi(); // enthaelt() und enthaeltNicht()
    $hilfe = '';
    foreach ((new Ansicht(neueApp(), zeit('2026-12-07 07:00'), ''))->hilfeTexte() as [$titel, $saetze]) {
        $hilfe .= ' ' . implode(' ', $saetze);
    }
    enthaelt('auch wenn du einzelne aufhebst', $hilfe, 'Hilfe');
    ['nb' => $nb] = lwWoche();
    $html = (new Ansicht($nb, zeit('2026-12-07 07:00'), str_repeat('a', 64)))->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [], null);
    enthaelt('Der Link zur Eltern-Seite bleibt in dieser Zeit derselbe, auch wenn die Leitung einzelne Tage wieder aufhebt.', $html, 'Fragen');
    $readme = (string) file_get_contents(nb_wurzel() . '/docs/HANDBUCH.md');
    enthaelt('wandert der Link mit', $readme, 'Handbuch');
});

// ------------------------------------------------------- Strecken für Kommentare, Plätze und Tausch

test('Das Wandern ändert die Strecken nicht: Kommentare, freie Plätze und Tausch rechnen live aus den roten Tagen', function (): void {
    ['nb' => $ohne] = lwWoche();
    ['nb' => $mit] = lwWoche();
    $ohne->setze('eltern_links', '{}'); // dieselben Tage, ohne Link
    foreach ([$ohne, $mit] as $nb) {
        $nb->tagLoeschen((int) $nb->tag('2026-12-09', 'U3')['id']);
    }
    wahr(count(lwLinks($mit)) === 2, 'Mit Link: L ist gewandert');
    foreach (['2026-12-07', '2026-12-08', '2026-12-10', '2026-12-11'] as $datum) {
        gleich($ohne->rotStrecke($datum), $mit->rotStrecke($datum), 'Strecke für Kommentare ' . $datum);
        gleich($ohne->rotStrecke($datum, 'U3'), $mit->rotStrecke($datum, 'U3'), 'Strecke für freie Plätze ' . $datum);
    }
    gleich(['2026-12-10', '2026-12-11'], $mit->rotStrecke('2026-12-10'), 'Do und Fr sind eine eigene Strecke');
    gleich([], $mit->rotStrecke('2026-12-09'), 'Mi gehört zu keiner');
});

// ------------------------------------------------------- über php-cgi

test('Seiten: die Leitung hebt morgen auf, der Link für morgen bleibt, öffnet weiter und steht wieder auf der Karte', function (): void {
    $cgi = lwCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    // php-cgi kennt keine gestellte Uhr: heute ist der echte Tag, die Erwartungen folgen aus ihm.
    // Rot sind morgen und die zwei Tage danach (Kalendertage, eine Strecke an jedem Wochentag).
    $app = new SeitenApp($cgi);
    $app->mitZugang = false;
    $nb = $app->nb();
    beispielKinder($nb, 3, 3, 4);
    $jetzt = nb_jetzt();
    $morgen = nb_tag_weiter($jetzt->format('Y-m-d'), 1);
    for ($i = 0; $i < 3; $i++) {
        $nb->ausloesen(nb_tag_weiter($morgen, $i), 'UE3', 3, $jetzt);
    }
    $link = $app->link('morgen');
    gleich(303, $app->anfrage('e', 'GET', $link)['status'], 'Das Gerät öffnet den Link');
    $app->anmelden('l');
    $felder = ['aktion' => 'tag_loeschen', 'seite' => 'tag', 'datum' => $morgen, 'tag_id' => (string) $app->nb()->tag($morgen, 'UE3')['id'], 'sicher' => '1'];
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $morgen, $felder)['text'];
    enthaelt('Rot ist für diesen Tag aufgehoben.', $seite);
    gleich(null, $app->nb()->tag($morgen, 'UE3'));
    gleich($link, $app->link('morgen'), 'Kein neuer Link für morgen');
    gleich(nb_tag_weiter($morgen, 2), $app->nb()->elternLinkGiltBis($morgen), 'Er gilt bis zum Ende der Strecke');
    wahr(lwOffen($app->anfrage('e', 'GET', '/')['text']), 'Das Gerät kommt weiter hinein');
    gleich(303, $app->anfrage('neu', 'GET', $link)['status'], 'Der Link öffnet auf einem neuen Gerät');
    $karte = lwKarte($app->anfrage('l', 'GET', '/admin?seite=tag')['text']);
    enthaelt('/l/' . substr($link, 3) . '"', $karte, 'Die Karte zeigt denselben Link');
});

/** Ist das die offene Eltern-Seite (eine Ampel)? */
function lwOffen(string $html): bool
{
    return strpos($html, '<h2>Ampel auf ') !== false && strpos($html, 'class="karte gesperrt"') === false;
}
