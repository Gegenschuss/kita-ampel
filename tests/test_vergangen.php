<?php
// Rot setzen geht nur ab heute, und ein abgelaufener Link für die Eltern
// wird nicht wieder gültig.
//
// - Ein Tag vor heute lässt sich nicht auslösen, auch nicht als Zeitraum mit
//   „Rot bis“ (auch wenn nur das „von“ vor heute liegt). Nichts wird angelegt,
//   kein Zähler steigt.
// - Heute nach der Schließzeit ebenso: der Tag wäre sofort geschlossen und gezählt.
// - Die Seite eines vergangenen Tages zeigt statt des Formulars einen Satz;
//   „Rot bis“ beginnt frühestens heute.
// - Ein Link, dessen Strecke vorbei ist, gilt nicht wieder, wenn ein neuer
//   roter Tag an seine Strecke anschließt; beim Schließen eines Tages fallen
//   abgelaufene Links aus der Liste.
//
// Feste Uhr (zeit()). Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede
// Datenbank im Speicher oder in einem Wegwerf-Ordner. 2026-12-07 ist ein Montag.

declare(strict_types=1);

/** Die gespeicherten Links (Datum => Link). @return array<string,string> */
function vgLinks(Notbetreuung $nb): array
{
    return (array) json_decode($nb->einstellung('eltern_links'), true);
}

test('Rot setzen: ein Tag vor heute und ein Zeitraum, der vor heute beginnt, werden abgelehnt; nichts wird gezählt', function (): void {
    $nb = neueApp();
    $kinder = beispielKinder($nb, 6, 6, 6);
    $jetzt = zeit('2026-12-10 09:00'); // Donnerstag

    $meldung = wirft(function () use ($nb, $jetzt): void {
        $nb->ausloesen('2026-12-09', 'U3', 4, $jetzt);
    }, 'Gestern');
    gleich('Der 09.12.2026 ist schon vorbei. Rot setzen geht nur ab heute.', $meldung);
    wirft(function () use ($nb, $jetzt): void {
        $nb->zeitraumAusloesen('2026-11-23', '2026-12-04', 'U3', 4, $jetzt);
    }, 'Zeitraum ganz in der Vergangenheit');
    wirft(function () use ($nb, $jetzt): void {
        $nb->zeitraumAusloesen('2026-12-08', '2026-12-11', 'U3', 4, $jetzt);
    }, 'Zeitraum, dessen „von“ vor heute liegt');
    gleich([], $nb->ausgeloesteTage('2026-11-01', '2026-12-31'), 'Kein Tag angelegt');

    gleich(0, $nb->schliessen($jetzt), 'Beim nächsten Aufruf wird nichts geschlossen');
    $summe = 0.0;
    foreach (array_merge($kinder['eulen'], $kinder['igel']) as $id) {
        $summe += zaehler($nb, $id);
    }
    gleich(0.0, $summe, 'Kein Zähler ist gestiegen');

    // Ab heute geht es, bis kurz vor der Schließzeit.
    $nb->zeitraumAusloesen('2026-12-10', '2026-12-11', 'U3', 4, $jetzt);
    wahr($nb->tag('2026-12-10', 'U3') !== null && $nb->tag('2026-12-11', 'U3') !== null, 'Heute und morgen sind rot');
    $nb->ausloesen('2026-12-10', 'UE3', 4, zeit('2026-12-10 17:59'));
    wahr($nb->tag('2026-12-10', 'UE3') !== null, 'Heute um 17:59 geht es noch');
});

test('Rot setzen: heute nach der Schließzeit wird abgelehnt (auch als Zeitraum ab heute); ab morgen geht es; nichts wird gezählt', function (): void {
    $nb = neueApp();
    $kinder = beispielKinder($nb, 6, 6, 6);
    foreach (['2026-12-10 18:00', '2026-12-10 19:00', '2026-12-10 23:59'] as $wann) {
        $meldung = wirft(function () use ($nb, $wann): void {
            $nb->ausloesen('2026-12-10', 'U3', 4, zeit($wann));
        }, 'Heute um ' . substr($wann, 11));
        gleich('Heute ist die Schließzeit (18:00 Uhr) schon vorbei, der Tag wäre sofort geschlossen und gezählt. '
            . 'Rot setzen geht jetzt erst ab morgen.', $meldung);
        wirft(function () use ($nb, $wann): void {
            $nb->zeitraumAusloesen('2026-12-10', '2026-12-11', 'U3', 4, zeit($wann));
        }, 'Zeitraum ab heute um ' . substr($wann, 11));
    }
    gleich([], $nb->ausgeloesteTage('2026-11-01', '2026-12-31'), 'Kein Tag angelegt');
    gleich(0, $nb->schliessen(zeit('2026-12-10 19:05')), 'Nichts zu schließen');
    foreach (array_merge($kinder['eulen'], $kinder['igel']) as $id) {
        gleich(0.0, zaehler($nb, $id), 'Kein Zähler ist gestiegen');
    }

    // Eine spätere Schließzeit gilt: um 19:00 geht heute dann noch.
    $nb->setzeSchliesszeit('20:00');
    $nb->ausloesen('2026-12-10', 'U3', 4, zeit('2026-12-10 19:00'));
    wahr($nb->tag('2026-12-10', 'U3') !== null, 'Schließzeit 20:00: um 19:00 geht es');
    $nb->setzeSchliesszeit('18:00');
    // Morgen geht auch abends.
    $nb->ausloesen('2026-12-11', 'UE3', 4, zeit('2026-12-10 19:00'));
    $nb->zeitraumAusloesen('2026-12-11', '2026-12-14', 'U3', 4, zeit('2026-12-10 21:00'));
    wahr($nb->tag('2026-12-11', 'UE3') !== null && $nb->tag('2026-12-14', 'U3') !== null, 'Ab morgen geht es abends');
});

test('Seite eines vergangenen Tages: kein Formular zum Auslösen, „Rot bis“ beginnt frühestens heute', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $jetzt = zeit('2026-12-10 09:00');
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-09', '2026-12-10', null);
    wahr(substr_count($html, 'Nicht ausgelöst. Der Tag ist vorbei; rot setzen geht nur ab heute.') === 2, 'Der Satz steht in beiden Bereichen');
    wahr(strpos($html, 'name="bis_tag"') === false, 'Kein Formular für gestern');
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-10', '2026-12-10', null);
    wahr(strpos($html, 'name="bis_tag" min="2026-12-10"') !== false, 'Heute: das Formular, „Rot bis“ ab heute');
    wahr(strpos($html, 'Der Tag ist vorbei') === false, 'Heute: kein Satz');
});

test('Link: Mo rot, am Di früh kommt Di dazu: der Link vom Montag und sein Gerät gelten nicht wieder', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 06:00'));
    $code = $nb->elternLink('2026-12-07', zeit('2026-12-07 07:00'));
    $geraet = $nb->elternZugang('2026-12-07');
    $nb->schliessen(zeit('2026-12-07 18:30'));
    wahr($nb->elternLinkPruefen($code, zeit('2026-12-07 23:59')) !== null, 'Montag bis 24 Uhr gilt er');
    wahr($nb->elternLinkPruefen($code, zeit('2026-12-08 06:30')) === null, 'Dienstag früh: abgelaufen');

    // Dienstag 07:00: die Leitung setzt den Dienstag rot. Mo und Di sind jetzt eine Strecke.
    $nb->ausloesen('2026-12-08', 'U3', 2, zeit('2026-12-08 07:00'));
    wahr($nb->elternLinkPruefen($code, zeit('2026-12-08 07:05')) === null, 'Der Link vom Montag gilt nicht wieder');
    wahr($nb->elternZugangGilt($geraet, zeit('2026-12-08 07:05')) === null, 'Das Gerät vom Montag kommt nicht hinein');
    $neu = $nb->elternLink('2026-12-08', zeit('2026-12-08 07:05'));
    wahr($neu !== $code, 'Für Dienstag gibt es einen neuen Link');
    gleich(['2026-12-08' => $neu], vgLinks($nb), 'Gespeichert ist nur der neue');
});

test('Link: beim Schließen eines Tages fallen abgelaufene Links aus der Liste, laufende bleiben', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 06:00'));
    $nb->ausloesen('2026-12-09', 'U3', 2, zeit('2026-12-07 06:00'));
    $montag = $nb->elternLink('2026-12-07', zeit('2026-12-07 07:00'));
    $nb->schliessen(zeit('2026-12-07 18:30'));
    gleich(['2026-12-07' => $montag], vgLinks($nb), 'Montagabend: der Link gilt noch bis 24 Uhr');
    $nb->schliessen(zeit('2026-12-08 12:00'));
    gleich(['2026-12-07' => $montag], vgLinks($nb), 'Dienstag schließt kein Tag: der Eintrag steht noch (er gilt nicht)');
    wahr($nb->elternLinkPruefen($montag, zeit('2026-12-08 12:00')) === null);
    $nb->schliessen(zeit('2026-12-09 18:30'));
    gleich([], vgLinks($nb), 'Mittwochabend schließt ein Tag: der vom Montag ist weg');
    // Ein laufender Link bleibt beim Schließen: Fr rot, Link am Fr, Fr schließt.
    $nb->ausloesen('2026-12-11', 'U3', 2, zeit('2026-12-10 06:00'));
    $freitag = $nb->elternLink('2026-12-11', zeit('2026-12-11 07:00'));
    $nb->schliessen(zeit('2026-12-11 18:30'));
    gleich(['2026-12-11' => $freitag], vgLinks($nb), 'Freitagabend: der vom Freitag bleibt');
    wahr($nb->elternLinkPruefen($freitag, zeit('2026-12-11 20:00')) !== null, 'Der vom Freitag gilt bis 24 Uhr');
});

test('Seiten: „Rot setzen“ für gestern über das Formular der Leitung wird abgelehnt', function (): void {
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    $cgi = seitenCgi();
    if ($cgi === null) {
        return; // ohne php-cgi: wie test_seiten übersprungen
    }
    $app = new SeitenApp($cgi);
    $gestern = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->modify('-1 day')->format('Y-m-d');
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $gestern, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $gestern, 'bereich' => 'UE3', 'plaetze' => '11']);
    enthaelt('ist schon vorbei. Rot setzen geht nur ab heute.', $seite['text']);
    wahr($app->nb()->tag($gestern, 'UE3') === null, 'Kein Tag angelegt');
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $gestern, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $gestern, 'bis_tag' => seitenDatum(), 'bereich' => 'UE3', 'plaetze' => '11']);
    enthaelt('ist schon vorbei. Rot setzen geht nur ab heute.', $seite['text'], 'Auch mit „Rot bis“');
    gleich([], $app->nb()->ausgeloesteTage($gestern, seitenDatum()), 'Kein Tag angelegt');
});
