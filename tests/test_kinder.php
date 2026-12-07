<?php
// Kinderliste: Startwert neuer Kinder, Wechsel des Bereichs, doppelte Vornamen, Import, Kommentare.

declare(strict_types=1);

test('Ein neues Kind startet mit dem Durchschnitt seines Bereichs', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 2, 2, 4);
    $u3 = array_merge($ids['eulen'], $ids['igel']);
    setzeZaehler($nb, $u3[0], 2);
    setzeZaehler($nb, $u3[1], 4);
    setzeZaehler($nb, $u3[2], 3);
    setzeZaehler($nb, $u3[3], 5);
    foreach ($ids['fuechse'] as $id) {
        setzeZaehler($nb, $id, 10);
    }
    gleich(3.5, $nb->durchschnitt('U3'));
    $eulen = (int) $nb->kind($u3[0])['gruppe_id'];
    $neu = $nb->kindAnlegen('Neu', '', $eulen);
    gleich(3.5, zaehler($nb, $neu), 'Durchschnitt von U3, nicht null und nicht der von Ü3');
    gleich(null, $nb->kind($neu)['letzter_platz']);
});

test('Das erste Kind eines Bereichs startet bei 0', function (): void {
    $nb = neueApp();
    $gruppe = $nb->gruppeAnlegen('Eulen', 'U3');
    $kind = $nb->kindAnlegen('E01', '', $gruppe);
    gleich(0.0, zaehler($nb, $kind));
});

test('Ein Kind, das von U3 nach Ü3 wechselt, startet mit dem Durchschnitt von Ü3', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 2, 2, 4);
    $wechsler = $ids['eulen'][0];
    setzeZaehler($nb, $wechsler, 9);
    $werte = [1, 2, 2, 4];
    foreach ($ids['fuechse'] as $i => $id) {
        setzeZaehler($nb, $id, $werte[$i]);
    }
    $fuechse = (int) $nb->kind($ids['fuechse'][0])['gruppe_id'];
    $kind = $nb->kind($wechsler);
    $nb->kindAendern($wechsler, (string) $kind['vorname'], '', $fuechse, true);
    gleich('UE3', $nb->kind($wechsler)['bereich']);
    gleich(2.25, zaehler($nb, $wechsler), 'Durchschnitt der vier Füchse; der alte Zähler 9 gilt nicht mehr');

    // Ein Wechsel der Gruppe im selben Bereich ändert den Zähler nicht.
    $anderes = $ids['eulen'][1];
    setzeZaehler($nb, $anderes, 7);
    $igel = (int) $nb->kind($ids['igel'][0])['gruppe_id'];
    $k = $nb->kind($anderes);
    $nb->kindAendern($anderes, (string) $k['vorname'], '', $igel, true);
    gleich(7.0, zaehler($nb, $anderes));
});

test('Wechsel in den anderen Bereich geht nicht, solange das Kind an einem nicht gezählten Tag einen Platz hat; im selben Bereich schon', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 2, 2, 4);
    $fuechse = (int) $nb->kind($ids['fuechse'][0])['gruppe_id'];
    $igel = (int) $nb->kind($ids['igel'][0])['gruppe_id'];
    $tag = $nb->ausloesen('2026-12-08', 'U3', 4, zeit('2026-12-07 09:00')); // vier U3-Kinder, alle mit sicherem Platz
    $kind = $ids['eulen'][0];
    wahr(in_array($kind, mitPlatz($nb, $tag), true), 'Das Kind hat einen Platz');
    $vorher = $nb->kind($kind);
    $frei = $nb->frei($nb->tagNachId($tag));

    $meldung = wirft(function () use ($nb, $kind, $vorher, $fuechse): void {
        $nb->kindAendern($kind, (string) $vorher['vorname'], '', $fuechse, true);
    }, 'Wechsel nach Ü3 mit Platz an einem offenen Tag');
    gleich('E01 steht noch bei einem Tag, der nicht geschlossen ist (08.12.2026). '
        . 'In eine Gruppe des anderen Bereichs geht es, sobald der Tag geschlossen und gezählt ist.', $meldung);
    gleich('U3', $nb->kind($kind)['bereich'], 'Bereich unverändert');
    gleich($frei, $nb->frei($nb->tagNachId($tag)), 'Kein Geisterplatz');

    // Im selben Bereich (Eulen -> Igel) geht es; der Platz bleibt gültig.
    $nb->kindAendern($kind, (string) $vorher['vorname'], '', $igel, true);
    gleich('Igel', $nb->kind($kind)['gruppe']);

    // Nach dem Schließen und Zählen geht auch der Wechsel des Bereichs.
    $nb->schliessen(zeit('2026-12-08 18:00'));
    $nb->kindAendern($kind, (string) $vorher['vorname'], '', $fuechse, true);
    gleich('UE3', $nb->kind($kind)['bereich']);
});

test('Gleiche Vornamen brauchen einen Zusatz', function (): void {
    $nb = neueApp();
    $eulen = $nb->gruppeAnlegen('Eulen', 'U3');
    $igel = $nb->gruppeAnlegen('Igel', 'U3');
    $fuechse = $nb->gruppeAnlegen('Füchse', 'UE3');
    $nb->kindAnlegen('Mohn', '', $eulen);
    wirft(function () use ($nb, $igel): void {
        $nb->kindAnlegen('Mohn', '', $igel);
    }, 'gleicher Vorname im selben Bereich ohne Zusatz');
    $zweites = $nb->kindAnlegen('Mohn', 'B.', $igel);
    gleich('Mohn B.', nb_kindname($nb->kind($zweites)));
    $nb->kindAnlegen('Mohn', '', $fuechse);
    gleich(3, count($nb->kinder()));
    wirft(function () use ($nb, $eulen): void {
        $nb->kindAnlegen('   ', '', $eulen);
    }, 'leerer Vorname');
});

test('Ein neues Kind: die alte Spalte haelfte bekommt immer den festen Wert A', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 9, 10, 0);
    foreach (array_merge($ids['eulen'], $ids['igel']) as $id) {
        gleich('A', (string) $nb->kind($id)['haelfte']);
    }
});

test('Ein ausgetragenes Kind bekommt keinen Platz mehr und zählt nicht zum Durchschnitt', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 0, 0, 12);
    $weg = $ids['fuechse'][0];
    setzeZaehler($nb, $weg, 12);
    $kind = $nb->kind($weg);
    $nb->kindAendern($weg, (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    gleich(0.0, $nb->durchschnitt('UE3'));
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    gleich(10, count(mitPlatz($nb, $tag)));
    wahr(!in_array($weg, mitPlatz($nb, $tag), true));
    gleich(11, count($nb->uebersicht($nb->tagNachId($tag))['kinder']), 'es steht nicht mehr auf der Liste');
});

test('Import: Überschrift je Gruppe, ein Kind je Zeile', function (): void {
    $nb = neueApp();
    $text = "# Kinderliste\n\n## Eulen (U3)\n- Mohn\n- Farn; K.\n* Farn; T.\n1. Raps\n\n## Igel (u3)\nTanne\n\n## Füchse (Ü3)\n- Mohn\n- Pappel;;b;2;2026-11-20\n";
    $ergebnis = $nb->importieren($text);
    gleich(true, $ergebnis['zaehler_ueberlesen'], 'die Zeile mit Pappel hat einen Zähler');
    gleich(7, $ergebnis['neu']);
    gleich(0, $ergebnis['vorhanden']);
    gleich(3, $ergebnis['gruppen']);
    gleich(1, count($ergebnis['fehler']), 'die Überschrift ohne Bereich wird gemeldet');
    gleich(5, count($nb->kinder('U3')));
    gleich(2, count($nb->kinder('UE3')));

    $namen = [];
    foreach ($nb->kinder() as $kind) {
        $namen[] = $kind['gruppe'] . ': ' . nb_kindname($kind);
    }
    wahr(in_array('Eulen: Farn K.', $namen, true));
    wahr(in_array('Eulen: Farn T.', $namen, true));
    wahr(in_array('Igel: Tanne', $namen, true));

    foreach ($nb->kinder('UE3') as $kind) {
        if ($kind['vorname'] === 'Pappel') {
            // Eine ältere Zeile: die Hälfte b wird übergangen.
            gleich('A', $kind['haelfte']);
            gleich(0.0, (float) $kind['zaehler'], 'der Zähler 2 aus der Liste ist überlesen: Durchschnitt von Ü3');
            gleich('2026-11-20', $kind['letzter_platz']);
        }
    }

    // Noch einmal einspielen: nichts wird doppelt.
    $nochmal = $nb->importieren($text);
    gleich(0, $nochmal['neu']);
    gleich(7, $nochmal['vorhanden']);
    gleich(0, $nochmal['gruppen']);
    gleich(7, count($nb->kinder()));
});

test('Import: eine Zeile je Kind mit Bereich und Gruppe', function (): void {
    $nb = neueApp();
    $text = "Bereich;Gruppe;Vorname;Zusatz\nU3;Eulen;Mohn;\nU3;Igel;Raps\nÜ3;Füchse;Pappel;L.\nU3;Eulen;Mohn;\nX9;Eulen;Falsch\n";
    $ergebnis = $nb->importieren($text);
    gleich(3, $ergebnis['neu']);
    gleich(1, $ergebnis['vorhanden'], 'die doppelte Zeile');
    gleich(3, $ergebnis['gruppen']);
    gleich(1, count($ergebnis['fehler']), 'die Zeile mit unbekanntem Bereich');
    gleich(3, count($nb->gruppen()));
    gleich(false, $ergebnis['zaehler_ueberlesen'], 'keine Spalte Zähler');
});

test('Import: neue Zeilen ohne Hälfte; ältere Zeilen mit A oder B gehen weiter; eine Zahl an fünfter Stelle ist der Zähler', function (): void {
    $nb = neueApp();
    $text = "Bereich;Gruppe;Vorname;Zusatz;Zähler;letzter Platz\n"
        . "U3;Eulen;Ahorn;;0;2026-11-20\n"   // neu: Zähler und letzter Platz
        . "U3;Eulen;Birke;;;2026-11-21\n"    // neu: ohne Zähler
        . "U3;Eulen;Zeder;;a;;2026-11-22\n"  // älter: Hälfte a, ohne Zähler
        . "U3;Eulen;Eibe;;B;5;2026-11-23\n"  // älter: Hälfte B, mit Zähler
        . "U3;Eulen;Fichte;;7\n"             // neu: nur der Zähler
        . "## Igel (U3)\n- Lärche;;b;;2026-11-24\n- Mispel;;3;2026-11-25\n- Nelke\n";
    $ergebnis = $nb->importieren($text);
    gleich([], $ergebnis['fehler']);
    gleich(8, $ergebnis['neu']);
    gleich(true, $ergebnis['zaehler_ueberlesen']);
    $kinder = [];
    foreach ($nb->kinder('U3') as $kind) {
        $kinder[(string) $kind['vorname']] = [(string) $kind['gruppe'], $kind['letzter_platz'], (float) $kind['zaehler'], (string) $kind['haelfte']];
    }
    ksort($kinder);
    gleich([
        'Ahorn' => ['Eulen', '2026-11-20', 0.0, 'A'],
        'Birke' => ['Eulen', '2026-11-21', 0.0, 'A'],
        'Eibe' => ['Eulen', '2026-11-23', 0.0, 'A'],
        'Fichte' => ['Eulen', null, 0.0, 'A'],
        'Lärche' => ['Igel', '2026-11-24', 0.0, 'A'],
        'Mispel' => ['Igel', '2026-11-25', 0.0, 'A'],
        'Nelke' => ['Igel', null, 0.0, 'A'],
        'Zeder' => ['Eulen', '2026-11-22', 0.0, 'A'],
    ], $kinder, 'Gruppe und letzter Platz stimmen; jede Zahl an fünfter Stelle wurde als Zähler überlesen');
    $nur = $nb->importieren("U3;Eulen;Ulme;;A\nU3;Eulen;Buche;;b\n");
    gleich(2, $nur['neu']);
    gleich(false, $nur['zaehler_ueberlesen'], 'eine ältere Zeile nur mit der Hälfte hat keinen Zähler');
    $zahl = $nb->importieren("U3;Eulen;Tanne;;0\n");
    gleich(true, $zahl['zaehler_ueberlesen'], 'eine Zahl an fünfter Stelle ist der Zähler, auch die 0');
    // Ein falsches Datum an der Stelle des letzten Platzes wird gemeldet, wie bisher.
    $falsch = $nb->importieren("U3;Eulen;Wacholder;;A;1;gestern\n");
    gleich(1, count($falsch['fehler']));
});

test('Import: eine Spalte Zähler wird überlesen; neue Kinder starten mit dem Durchschnitt, vorhandene behalten ihren Zähler', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 2, 2, 2);
    // U3 vorher: 1, 2, 3, 6 (Durchschnitt 3); Ü3: 10, 10.
    foreach ([[$ids['eulen'][0], 1.0], [$ids['eulen'][1], 2.0], [$ids['igel'][0], 3.0], [$ids['igel'][1], 6.0]] as [$id, $wert]) {
        setzeZaehler($nb, $id, $wert);
    }
    foreach ($ids['fuechse'] as $id) {
        setzeZaehler($nb, $id, 10.0);
    }
    $text = "Bereich;Gruppe;Vorname;Zusatz;Hälfte;Zähler;letzter Platz\n"
        . "U3;Eulen;Ahorn;;A;0;2026-11-20\n"
        . "U3;Eulen;E01;;A;99\n";
    $ergebnis = $nb->importieren($text);
    gleich(1, $ergebnis['neu']);
    gleich(1, $ergebnis['vorhanden']);
    gleich([], $ergebnis['fehler'], 'die Zeilen mit Zähler werden angenommen');
    gleich(true, $ergebnis['zaehler_ueberlesen']);
    $ahorn = null;
    foreach ($nb->kinder('U3') as $kind) {
        if ($kind['vorname'] === 'Ahorn') {
            $ahorn = $kind;
        }
    }
    wahr($ahorn !== null, 'Ahorn ist angelegt');
    gleich(3.0, (float) $ahorn['zaehler'], 'Durchschnitt von U3, nicht die 0 aus der Liste');
    gleich('2026-11-20', $ahorn['letzter_platz'], 'der letzte Platz gilt weiter');
    gleich(1.0, zaehler($nb, $ids['eulen'][0]), 'E01 behält seinen Zähler, nicht die 99 aus der Liste');
});

test('Import: Gruppen können 9 Kinder haben, nichts ist fest eingebaut', function (): void {
    $nb = neueApp();
    $zeilen = ['## Spatzen (U3)'];
    for ($i = 1; $i <= 9; $i++) {
        $zeilen[] = '- S' . $i;
    }
    $zeilen[] = '## Dachse (Ü3)';
    for ($i = 1; $i <= 23; $i++) {
        $zeilen[] = '- D' . $i;
    }
    $ergebnis = $nb->importieren(implode("\r\n", $zeilen));
    gleich(32, $ergebnis['neu']);
    gleich([], $ergebnis['fehler']);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    gleich(9, count(mitPlatz($nb, $tag, 'sicher')), 'bei 9 Kindern gibt es 9 sichere Plätze');
    gleich(3, $nb->frei($nb->tagNachId($tag)));
});

test('Kommentare des Tages: schreiben und löschen', function (): void {
    $nb = neueApp();
    $a = $nb->kommentarAnlegen('2026-12-02', 'Eltern von E01', "Wir kommen erst um 9.\nDanke!", zeit('2026-12-02 07:50'));
    $nb->kommentarAnlegen('2026-12-02', 'Leitung', 'Bitte bis 8:30 da sein.', zeit('2026-12-02 07:55'));
    $nb->kommentarAnlegen('2026-12-03', 'Leitung', 'Anderer Tag', zeit('2026-12-03 07:55'));
    gleich(2, count($nb->kommentare('2026-12-02')));
    gleich('Eltern von E01', $nb->kommentare('2026-12-02')[0]['von']);
    $nb->kommentarLoeschen($a);
    gleich(1, count($nb->kommentare('2026-12-02')));
    gleich('Leitung', $nb->kommentare('2026-12-02')[0]['von']);
    wirft(function () use ($nb): void {
        $nb->kommentarAnlegen('2026-12-02', 'Leitung', "  \n ", zeit('2026-12-02 08:00'));
    }, 'leerer Kommentar');
    wirft(function () use ($nb): void {
        $nb->kommentarAnlegen('2026-12-02', 'Leitung', str_repeat('ä', 501), zeit('2026-12-02 08:00'));
    }, 'zu langer Kommentar');
    $nb->kommentarAnlegen('2026-12-02', 'Leitung', str_repeat('ä', 500), zeit('2026-12-02 08:00'));
});

test('Abwesenheiten: eintragen, prüfen, löschen', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 2, 0, 0);
    $kind = $ids['eulen'][0];
    $id = $nb->abwesenheitAnlegen($kind, '2026-12-01', '2026-12-05', 'Urlaub');
    wahr(isset($nb->abwesendAm('2026-12-01')[$kind]));
    wahr(isset($nb->abwesendAm('2026-12-05')[$kind]));
    wahr(!isset($nb->abwesendAm('2026-12-06')[$kind]));
    gleich(1, count($nb->abwesenheiten('2026-12-03')));
    gleich(0, count($nb->abwesenheiten('2026-12-06')));
    wirft(function () use ($nb, $kind): void {
        $nb->abwesenheitAnlegen($kind, '2026-12-05', '2026-12-01');
    }, 'Ende vor Anfang');
    wirft(function () use ($nb, $kind): void {
        $nb->abwesenheitAnlegen($kind, '2026-02-30', '2026-03-01');
    }, 'ungültiges Datum');
    $nb->abwesenheitLoeschen($id);
    wahr(!isset($nb->abwesendAm('2026-12-03')[$kind]));
});

// ---------------------------------------------- Kalender der Leitung

/** @return array<int,string> Einträge eines Kindes als "von..bis grund", sortiert */
function eintraege(Notbetreuung $nb, int $kind): array
{
    $liste = [];
    foreach ($nb->abwesenheiten('2000-01-01') as $a) {
        if ((int) $a['kind_id'] === $kind) {
            $liste[] = $a['von'] . '..' . $a['bis'] . ' ' . $a['grund'];
        }
    }
    sort($liste);
    return $liste;
}

test('Kalender: Punkt setzen und wieder entfernen', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 2, 0, 0)['eulen'][0];
    $nb->abwesenheitSetzen($kind, '2026-12-03', '2026-12-03', 'abwesend');
    wahr(isset($nb->abwesendAm('2026-12-03')[$kind]));
    gleich(['2026-12-03..2026-12-03 abwesend'], eintraege($nb, $kind));
    gleich('abwesend', $nb->abwesenheitenRaster('2026-12-01', '2026-12-31')[$kind]['2026-12-03']);
    $nb->abwesenheitSetzen($kind, '2026-12-03', '2026-12-03', 'frei');
    gleich([], eintraege($nb, $kind));
    wahr(!isset($nb->abwesendAm('2026-12-03')[$kind]));
    // Entfernen, wo nichts steht, ist kein Fehler.
    $nb->abwesenheitSetzen($kind, '2026-12-03', '2026-12-04', 'frei');
    gleich([], eintraege($nb, $kind));
});

test('Kalender: Bereich über ein Wochenende, überlappende Bereiche ohne doppelte oder halbe Einträge', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 2, 0, 0)['eulen'];
    $kind = $ids[0];
    // Freitag bis Montag: ein Eintrag, das Wochenende gehört dazu.
    $nb->abwesenheitSetzen($kind, '2026-12-04', '2026-12-07', 'abwesend');
    gleich(['2026-12-04..2026-12-07 abwesend'], eintraege($nb, $kind));
    // Rückwärts gezogen (Ende vor Anfang) geht genauso.
    $nb->abwesenheitSetzen($kind, '2026-12-09', '2026-12-08', 'abwesend');
    gleich(['2026-12-04..2026-12-09 abwesend'], eintraege($nb, $kind), 'stößt an: ein Eintrag');
    // Noch einmal dasselbe: bleibt ein Eintrag.
    $nb->abwesenheitSetzen($kind, '2026-12-05', '2026-12-08', 'abwesend');
    gleich(['2026-12-04..2026-12-09 abwesend'], eintraege($nb, $kind), 'kein doppelter Eintrag');
    // Mitten heraus entfernen: davor und dahinter bleibt abwesend stehen.
    $nb->abwesenheitSetzen($kind, '2026-12-07', '2026-12-08', 'frei');
    gleich(
        ['2026-12-04..2026-12-06 abwesend', '2026-12-09..2026-12-09 abwesend'],
        eintraege($nb, $kind)
    );
    // Und wieder hinein: aus drei Stücken wird ein Eintrag.
    $nb->abwesenheitSetzen($kind, '2026-12-07', '2026-12-08', 'abwesend');
    gleich(['2026-12-04..2026-12-09 abwesend'], eintraege($nb, $kind));
    // Über alles hinweg entfernen, ein Rest bleibt vorn.
    $nb->abwesenheitSetzen($kind, '2026-12-05', '2026-12-31', 'frei');
    gleich(['2026-12-04..2026-12-04 abwesend'], eintraege($nb, $kind));
    wahr(isset($nb->abwesendAm('2026-12-04')[$kind]));
    wahr(!isset($nb->abwesendAm('2026-12-05')[$kind]));
    // Das andere Kind ist nie berührt worden.
    gleich([], eintraege($nb, $ids[1]));
});

test('Kalender: alte Einträge mit freiem Grund bleiben und zeigen sich als abwesend', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 1, 0, 0)['eulen'][0];
    $nb->abwesenheitAnlegen($kind, '2026-12-01', '2026-12-10', 'Urlaub');
    $raster = $nb->abwesenheitenRaster('2026-12-08', '2026-12-31');
    gleich('abwesend', $raster[$kind]['2026-12-08']);
    wahr(!isset($raster[$kind]['2026-12-11']), 'nach dem Ende nichts');
    wahr(!isset($raster[$kind]['2026-12-07']), 'vor dem Fenster nichts');
    // Ein Tag in der Mitte wird entfernt: der alte Eintrag bleibt davor und dahinter mit seinem Grund.
    $nb->abwesenheitSetzen($kind, '2026-12-05', '2026-12-05', 'frei');
    gleich(
        ['2026-12-01..2026-12-04 Urlaub', '2026-12-06..2026-12-10 Urlaub'],
        eintraege($nb, $kind)
    );
});

test('Kalender: „krank" gibt es nicht mehr; ein alter Eintrag „krank" zählt als abwesend', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 1, 0, 0)['eulen'][0];
    wirft(function () use ($nb, $kind): void {
        $nb->abwesenheitSetzen($kind, '2026-12-01', '2026-12-01', 'krank');
    }, 'krank wird nicht mehr angenommen');
    gleich([], eintraege($nb, $kind));
    // So stand es früher in der Datenbank.
    $nb->abwesenheitAnlegen($kind, '2026-12-02', '2026-12-03', 'krank');
    gleich('abwesend', $nb->abwesenheitenRaster('2026-12-01', '2026-12-31')[$kind]['2026-12-02']);
    wahr(isset($nb->abwesendAm('2026-12-03')[$kind]), 'wird beim Auslösen weiter übersprungen');
    // Mit einem Klick auf den Punkt geht auch er weg.
    $nb->abwesenheitSetzen($kind, '2026-12-02', '2026-12-03', 'frei');
    gleich([], eintraege($nb, $kind));
});

test('Kalender: ungültige Angaben werden abgelehnt', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 1, 0, 0)['eulen'][0];
    wirft(function () use ($nb, $kind): void {
        $nb->abwesenheitSetzen($kind, '2026-12-01', '2026-12-01', 'Urlaub');
    }, 'unbekannte Art');
    wirft(function () use ($nb, $kind): void {
        $nb->abwesenheitSetzen($kind, '2026-02-30', '2026-03-01', 'abwesend');
    }, 'ungültiges Datum');
    wirft(function () use ($nb, $kind): void {
        $nb->abwesenheitSetzen($kind, '2026-01-01', '2028-01-01', 'abwesend');
    }, 'zu langer Zeitraum');
    wirft(function () use ($nb): void {
        $nb->abwesenheitSetzen(99999, '2026-12-01', '2026-12-01', 'abwesend');
    }, 'Kind gibt es nicht');
    gleich([], eintraege($nb, $kind));
});

test('Kalender: Werktage der nächsten drei Monate', function (): void {
    $tage = nb_werktage('2026-12-02', 3);
    gleich('2026-12-02', $tage[0]);
    gleich('2027-03-02', $tage[count($tage) - 1]);
    wahr(!in_array('2026-12-05', $tage, true), 'kein Samstag');
    wahr(!in_array('2026-12-06', $tage, true), 'kein Sonntag');
    wahr(in_array('2026-12-25', $tage, true), 'Feiertage bleiben drin');
    gleich(65, count($tage));
    // Start am Wochenende: der erste Tag ist der Montag danach.
    gleich('2026-12-07', nb_werktage('2026-12-05', 3)[0]);
    // Monatsende: 30.11. + 3 Monate endet im Februar, nicht im März.
    $tage = nb_werktage('2026-11-30', 3);
    gleich('2027-02-26', $tage[count($tage) - 1]);
    gleich('2026-12-10', nb_tag_weiter('2026-12-08', 2));
    gleich('2026-11-30', nb_tag_weiter('2026-12-01', -1));
});
