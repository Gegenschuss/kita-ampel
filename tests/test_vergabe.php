<?php
// Faire Vergabe: Zähler, Kalender, Abgabe, Notplatz, Gleichstand (zuletzt das Los), 10 oder weniger Plätze.

declare(strict_types=1);

test('Rechnung: bei 10 oder weniger Plätzen sind alle Plätze sicher', function (): void {
    gleich(8, Vergabe::sichereAnzahl(8, 20, 10));
    gleich(10, Vergabe::sichereAnzahl(10, 20, 10));
    gleich(10, Vergabe::sichereAnzahl(12, 20, 10));
    gleich(7, Vergabe::sichereAnzahl(12, 7, 10), 'nie mehr sichere Plätze als anwesende Kinder');
    gleich(0, Vergabe::notplaetze(8, 10));
    gleich(0, Vergabe::notplaetze(10, 10));
    gleich(2, Vergabe::notplaetze(12, 10));
    gleich(5, Vergabe::notplaetze(15, 10));
});

test('Rechnung: Reihenfolge nach Zähler, dann längste Zeit ohne Platz, bei vollem Gleichstand das Los', function (): void {
    $kinder = [
        ['id' => 1, 'zaehler' => 2, 'letzter_platz' => '2026-11-01', 'gruppe_pos' => 1, 'gruppe_id' => 1],
        ['id' => 2, 'zaehler' => 1, 'letzter_platz' => '2026-11-20', 'gruppe_pos' => 1, 'gruppe_id' => 1],
        ['id' => 3, 'zaehler' => 1, 'letzter_platz' => '2026-11-05', 'gruppe_pos' => 1, 'gruppe_id' => 1],
        ['id' => 4, 'zaehler' => 1, 'letzter_platz' => '2026-11-05', 'gruppe_pos' => 2, 'gruppe_id' => 2],
        ['id' => 5, 'zaehler' => 1, 'letzter_platz' => null, 'gruppe_pos' => 2, 'gruppe_id' => 2],
        ['id' => 6, 'zaehler' => 1, 'letzter_platz' => '2026-11-05', 'gruppe_pos' => 3, 'gruppe_id' => 3],
    ];
    $gesehen = [];
    for ($start = 1; $start <= 40; $start++) {
        $reihe = array_column(Vergabe::reihenfolge($kinder, losQuelle($start)), 'id');
        gleich($reihe, array_column(Vergabe::reihenfolge($kinder, losQuelle($start)), 'id'), 'gleiche Quelle, gleiche Reihenfolge');
        gleich(5, $reihe[0], 'noch nie einen Platz: ganz vorn');
        gleich([2, 1], array_slice($reihe, 4), 'der spätere letzte Platz und der höhere Zähler gehen weiter vor');
        $mitte = array_slice($reihe, 1, 3);
        $sortiert = $mitte;
        sort($sortiert);
        gleich([3, 4, 6], $sortiert, 'nur die drei im vollen Gleichstand tauschen');
        $gesehen[implode(',', $mitte)] = true;
    }
    gleich(6, count($gesehen), 'bei vollem Gleichstand entscheidet das Los, nicht die Reihenfolge der Liste: alle sechs Reihenfolgen kommen vor');
    $eins = array_column(Vergabe::reihenfolge($kinder, losQuelle(1)), 'id');
    $zwei = array_column(Vergabe::reihenfolge($kinder, losQuelle(2)), 'id');
    wahr($eins !== $zwei, 'zwei verschiedene Quellen, zwei verschiedene Reihenfolgen');
    $meldung = '';
    try {
        Vergabe::reihenfolge($kinder, static function (int $min, int $max): int {
            return $max + 1;
        });
    } catch (RuntimeException $e) {
        $meldung = $e->getMessage();
    }
    wahr($meldung !== '', 'eine Quelle außerhalb des Bereichs wird abgelehnt');
});

test('Auslösen: die Kinder mit dem niedrigsten Zähler bekommen die sicheren Plätze', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    // Alle Füchse haben schon einen Platz gehabt, nur F11 bis F20 nicht.
    foreach (array_slice($ids['fuechse'], 0, 10) as $id) {
        setzeZaehler($nb, $id, 1);
    }
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    $erwartet = array_slice($ids['fuechse'], 10, 10);
    gleich($erwartet, mitPlatz($nb, $tag, 'sicher'));
    gleich(5, $nb->frei($nb->tagNachId($tag)), 'fünf Notplätze sind frei');
    gleich([], mitPlatz($nb, $tag, 'not'));
});

test('U3 und Ü3 werden getrennt ausgelöst', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    gleich(1, count($nb->tageAm('2026-12-02')), 'nur U3 ist ausgelöst');
    gleich(10, count(mitPlatz($nb, $u3)));
    foreach (mitPlatz($nb, $u3) as $id) {
        wahr(in_array($id, array_merge($ids['eulen'], $ids['igel']), true), 'nur U3-Kinder');
    }
    wirft(function () use ($nb): void {
        $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:31'));
    }, 'zweimal auslösen');
    $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:32'));
    gleich(2, count($nb->tageAm('2026-12-02')));
});

test('Kalender-Punkt: ein Kind mit Punkt wird beim Auslösen übersprungen', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $fuechse = $ids['fuechse'];
    foreach (array_slice($fuechse, 2) as $id) {
        setzeZaehler($nb, $id, 1);
    }
    // F01 und F02 wären als Erste dran. F01 abwesend über mehrere Tage, F02 nur an dem Tag.
    $nb->abwesenheitSetzen($fuechse[0], '2026-12-01', '2026-12-04', 'abwesend');
    $nb->abwesenheitSetzen($fuechse[1], '2026-12-02', '2026-12-02', 'abwesend');
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    $mit = mitPlatz($nb, $tag);
    wahr(!in_array($fuechse[0], $mit, true), 'das abwesende Kind hat keinen Platz');
    wahr(!in_array($fuechse[1], $mit, true), 'das Kind mit dem einen Tag hat keinen Platz');
    gleich(10, count(mitPlatz($nb, $tag, 'sicher')));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich(0.0, zaehler($nb, $fuechse[0]), 'der Zähler bleibt');
    gleich(0.0, zaehler($nb, $fuechse[1]), 'der Zähler bleibt');
    // Punkt wieder weg: am nächsten Tag ist das Kind vorn dabei.
    $nb->abwesenheitSetzen($fuechse[0], '2026-12-03', '2026-12-04', 'frei');
    $tag2 = $nb->ausloesen('2026-12-03', 'UE3', 15, zeit('2026-12-03 07:30'));
    wahr(in_array($fuechse[0], mitPlatz($nb, $tag2, 'sicher'), true), 'ohne Punkt wieder sicher');
    wahr(in_array($fuechse[1], mitPlatz($nb, $tag2, 'sicher'), true), 'nach dem einen Tag wieder sicher');
});

test('Abwesenheit: das Kind wird übersprungen, sein Anspruch bleibt', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $fuechse = $ids['fuechse'];
    // F01 hätte als Erster einen sicheren Platz, ist aber krank.
    foreach (array_slice($fuechse, 1) as $id) {
        setzeZaehler($nb, $id, 1);
    }
    $nb->abwesenheitAnlegen($fuechse[0], '2026-12-02', '2026-12-03', 'krank');
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    wahr(!in_array($fuechse[0], mitPlatz($nb, $tag), true), 'das kranke Kind hat keinen Platz');
    gleich(10, count(mitPlatz($nb, $tag, 'sicher')), 'die 10 sicheren Plätze gehen an andere');
    wirft(function () use ($nb, $tag, $fuechse): void {
        $nb->schritt($tag, $fuechse[0], 'notplatz', 'eltern', zeit('2026-12-02 08:00'));
    }, 'Eltern eines abwesenden Kindes belegen keinen Notplatz');
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich(0.0, zaehler($nb, $fuechse[0]), 'der Zähler des kranken Kindes bleibt');

    // Am nächsten Notbetreuungstag ist es wieder da und steht vorn.
    $tag2 = $nb->ausloesen('2026-12-04', 'UE3', 15, zeit('2026-12-04 07:30'));
    wahr(in_array($fuechse[0], mitPlatz($nb, $tag2, 'sicher'), true), 'der Anspruch ist geblieben');
});

test('Abgabe: der Platz wird ein freier Notplatz, der Anspruch bleibt', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $abgeber = $sichere[0];
    gleich(2, $nb->frei($nb->tagNachId($tag)));
    $nb->schritt($tag, $abgeber, 'abgabe', 'eltern', zeit('2026-12-02 07:45'));
    gleich(3, $nb->frei($nb->tagNachId($tag)), 'der abgegebene Platz ist ein freier Notplatz');
    gleich([$abgeber], mitPlatz($nb, $tag, 'abgegeben'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich(0.0, zaehler($nb, $abgeber), 'wer abgibt, wird nicht gezählt');
    gleich(1.0, zaehler($nb, $sichere[1]), 'wer den Platz nutzt, wird gezählt');
});

test('Notplatz: wer zuerst kommt, und er zählt wie ein sicherer Platz', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $alle = array_merge($ids['eulen'], $ids['igel']);
    $ohne = array_values(array_diff($alle, mitPlatz($nb, $tag)));
    gleich(10, count($ohne));
    $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 07:40'));
    $nb->schritt($tag, $ohne[1], 'notplatz', 'eltern', zeit('2026-12-02 07:41'));
    gleich(0, $nb->frei($nb->tagNachId($tag)));
    wirft(function () use ($nb, $tag, $ohne): void {
        $nb->schritt($tag, $ohne[2], 'notplatz', 'eltern', zeit('2026-12-02 07:42'));
    }, 'der dritte bekommt keinen Notplatz mehr');
    wirft(function () use ($nb, $tag, $ohne): void {
        $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 07:43'));
    }, 'kein zweiter Platz für dasselbe Kind');
    gleich([$ohne[0], $ohne[1]], mitPlatz($nb, $tag, 'not'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich(1.0, zaehler($nb, $ohne[0]), 'der Notplatz zählt');
    gleich(0.0, zaehler($nb, $ohne[2]), 'ohne Platz kein Zähler');
});

test('10 oder weniger Plätze: alle sicher, keine Notplätze', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 8, zeit('2026-12-02 07:30'));
    gleich(8, count(mitPlatz($nb, $tag, 'sicher')), 'alle 8 Plätze sind sichere Plätze');
    gleich(0, $nb->frei($nb->tagNachId($tag)), 'kein Notplatz');
    $ohne = array_values(array_diff($ids['fuechse'], mitPlatz($nb, $tag)));
    wirft(function () use ($nb, $tag, $ohne): void {
        $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 07:40'));
    }, 'es wird kein Notplatz angeboten');

    $tag10 = $nb->ausloesen('2026-12-03', 'UE3', 10, zeit('2026-12-03 07:30'));
    gleich(10, count(mitPlatz($nb, $tag10, 'sicher')));
    gleich(0, $nb->frei($nb->tagNachId($tag10)), 'bei genau 10 Plätzen auch kein Notplatz');
});

test('Platzzahl ändern: nur die Notplätze ändern sich', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $nb->plaetzeAendern($tag, 14);
    gleich($sichere, mitPlatz($nb, $tag, 'sicher'), 'die sicheren Plätze bleiben');
    gleich(4, $nb->frei($nb->tagNachId($tag)));
    $nb->plaetzeAendern($tag, 10);
    gleich($sichere, mitPlatz($nb, $tag, 'sicher'));
    gleich(0, $nb->frei($nb->tagNachId($tag)));
    wirft(function () use ($nb, $tag): void {
        $nb->plaetzeAendern($tag, 9);
    }, 'nicht weniger Plätze als belegt');
});

test('Gleichstand: zuerst wer am längsten keinen Platz hatte', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $fuechse = $ids['fuechse'];
    // Tag 1: 10 Kinder bekommen einen Platz, Tag 2: die anderen 10. Danach haben alle Zähler 1.
    $tag1 = $nb->ausloesen('2026-12-01', 'UE3', 10, zeit('2026-12-01 07:30'));
    $erste = mitPlatz($nb, $tag1);
    $nb->sperren($tag1, zeit('2026-12-01 09:00'));
    $tag2 = $nb->ausloesen('2026-12-02', 'UE3', 10, zeit('2026-12-02 07:30'));
    $zweite = mitPlatz($nb, $tag2);
    $nb->sperren($tag2, zeit('2026-12-02 09:00'));
    gleich([], array_values(array_intersect($erste, $zweite)), 'an Tag 2 sind andere Kinder dran');
    foreach ($fuechse as $id) {
        gleich(1.0, zaehler($nb, $id));
    }
    // Tag 3: Gleichstand im Zähler. Vorn sind die, deren Platz am längsten her ist (die von Tag 1).
    $tag3 = $nb->ausloesen('2026-12-03', 'UE3', 10, zeit('2026-12-03 07:30'));
    gleich($erste, mitPlatz($nb, $tag3), 'wer am längsten keinen Platz hatte, ist vorn');
});

test('Gleichstand beim Auslösen: das Los entscheidet, der Zähler geht weiter vor', function (): void {
    $plaetze = [];
    foreach ([1, 2] as $start) {
        $nb = neueApp();
        $ids = beispielKinder($nb, 0, 0, 20);
        // F01 bis F05 hatten schon einen Platz mehr: sie bekommen keinen sicheren Platz.
        foreach (array_slice($ids['fuechse'], 0, 5) as $id) {
            setzeZaehler($nb, $id, 1.0);
        }
        $nb->setzeZufall(losQuelle($start));
        $tag = $nb->ausloesen('2026-12-01', 'UE3', 15, zeit('2026-12-01 07:30'));
        $sicher = mitPlatz($nb, $tag, 'sicher');
        gleich(10, count($sicher));
        gleich([], array_values(array_intersect($sicher, array_slice($ids['fuechse'], 0, 5))), 'Quelle ' . $start . ': der höhere Zähler geht vor');
        $plaetze[$start] = $sicher;
    }
    wahr($plaetze[1] !== $plaetze[2], 'zwei Quellen für das Los, zwei verschiedene Ergebnisse');
});

test('Gleichstand: das Los gilt nur beim Auslösen; beim Anzeigen und nach dem Wieder-Öffnen bleiben die Plätze', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 0, 0, 20);
    $nb->setzeZufall(losQuelle(7));
    $tag = $nb->ausloesen('2026-12-01', 'UE3', 15, zeit('2026-12-01 07:30'));
    $vorher = mitPlatz($nb, $tag, 'sicher');
    gleich(10, count($vorher));
    // Eine andere Quelle danach ändert nichts mehr an diesem Tag.
    $nb->setzeZufall(losQuelle(8));
    for ($i = 0; $i < 3; $i++) {
        gleich($vorher, mitPlatz($nb, $tag, 'sicher'), 'Anzeigen ' . ($i + 1) . ': dieselben Plätze');
    }
    $nb->sperren($tag, zeit('2026-12-01 09:00'));
    gleich($vorher, mitPlatz($nb, $tag, 'sicher'), 'nach dem Sperren: dieselben Plätze');
    $nb->wiederOeffnen($tag, zeit('2026-12-01 09:30'));
    gleich($vorher, mitPlatz($nb, $tag, 'sicher'), 'nach dem Wieder-Öffnen: dieselben Plätze');
    $nb->sperren($tag, zeit('2026-12-01 10:00'));
    gleich($vorher, mitPlatz($nb, $tag, 'sicher'), 'wieder gesperrt: dieselben Plätze');
    foreach ($ids['fuechse'] as $id) {
        gleich(in_array($id, $vorher, true) ? 1.0 : 0.0, zaehler($nb, $id), 'gezählt wird genau einmal');
    }
});

test('Über mehrere Tage sind nicht dieselben Kinder vorn', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $u3 = array_merge($ids['eulen'], $ids['igel']);
    $wieOft = array_fill_keys($u3, 0);
    $vorher = [];
    for ($t = 1; $t <= 6; $t++) {
        $datum = sprintf('2026-12-%02d', $t);
        $tag = $nb->ausloesen($datum, 'U3', 12, zeit($datum . ' 07:30'));
        $heute = mitPlatz($nb, $tag, 'sicher');
        gleich(10, count($heute));
        if ($t > 1) {
            gleich([], array_values(array_intersect($heute, $vorher)), 'Tag ' . $t . ': niemand ist zweimal hintereinander sicher dran');
        }
        foreach ($heute as $id) {
            $wieOft[$id]++;
        }
        $vorher = $heute;
        // Der Tag schließt am Abend von selbst.
        gleich(1, $nb->schliessen(zeit($datum . ' 18:00')));
    }
    foreach ($u3 as $id) {
        gleich(3, $wieOft[$id], 'nach 6 Tagen hatte jedes der 20 Kinder genau 3 sichere Plätze');
        gleich(3.0, zaehler($nb, $id));
    }
});

test('Jedes Kind zählt für sich: Zähler nur für Kinder mit Platz', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    $mit = mitPlatz($nb, $tag);
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    foreach ($ids['fuechse'] as $id) {
        gleich(in_array($id, $mit, true) ? 1.0 : 0.0, zaehler($nb, $id));
    }
    foreach ($ids['eulen'] as $id) {
        gleich(0.0, zaehler($nb, $id), 'U3 ist von Ü3 nicht betroffen');
    }
});
