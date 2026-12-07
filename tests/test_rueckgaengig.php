<?php
// Rückgängig (Eltern nur Eigenes, Leitung alles) und "nicht erschienen".

declare(strict_types=1);

/** @return int die Nummer des neuesten Verlauf-Eintrags eines Kindes */
function letzterSchritt(Notbetreuung $nb, int $tagId, int $kindId): int
{
    foreach ($nb->verlauf($tagId) as $eintrag) {
        if ((int) $eintrag['kind_id'] === $kindId && (int) $eintrag['zurueck'] === 0) {
            return (int) $eintrag['id'];
        }
    }
    throw new Fehlschlag('Kein Schritt im Verlauf für Kind ' . $kindId);
}

test('Eltern nehmen die eigene Abgabe zurück, solange der Platz frei ist', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 10, zeit('2026-12-02 07:30'));
    $kind = mitPlatz($nb, $tag, 'sicher')[0];
    $nb->schritt($tag, $kind, 'abgabe', 'eltern', zeit('2026-12-02 07:40'));
    gleich(1, $nb->frei($nb->tagNachId($tag)));
    $nb->zurueck(letzterSchritt($nb, $tag, $kind), 'eltern', [$kind], zeit('2026-12-02 07:45'));
    wahr(in_array($kind, mitPlatz($nb, $tag, 'sicher'), true), 'der sichere Platz ist zurück');
    gleich(0, $nb->frei($nb->tagNachId($tag)));
    $verlauf = $nb->verlauf($tag);
    gleich(1, count($verlauf), 'der Schritt bleibt im Verlauf sichtbar');
    gleich(1, (int) $verlauf[0]['zurueck']);
    gleich('eltern', $verlauf[0]['zurueck_wer']);
});

test('Ein abgegebener Platz kommt nicht zurück, wenn ihn ein anderes Kind belegt hat', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 10, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $kind = $sichere[0];
    $anderes = array_values(array_diff($ids['fuechse'], $sichere))[0];
    $nb->schritt($tag, $kind, 'abgabe', 'eltern', zeit('2026-12-02 07:40'));
    $nb->schritt($tag, $anderes, 'notplatz', 'eltern', zeit('2026-12-02 07:41'));
    $schritt = letzterSchritt($nb, $tag, $kind);

    wirft(function () use ($nb, $schritt, $kind): void {
        $nb->zurueck($schritt, 'eltern', [$kind], zeit('2026-12-02 07:45'));
    }, 'Eltern bekommen den vergebenen Platz nicht zurück');
    gleich([$kind], mitPlatz($nb, $tag, 'abgegeben'), 'der Stand ist unverändert');
    wahr(in_array($anderes, mitPlatz($nb, $tag, 'not'), true), 'das andere Kind behält den Platz');
    wirft(function () use ($nb, $tag, $kind): void {
        $nb->schritt($tag, $kind, 'notplatz', 'eltern', zeit('2026-12-02 07:46'));
    }, 'auch nicht über "Platz wieder nehmen"');

    // Gibt das andere Kind den Platz wieder frei, geht es.
    $nb->zurueck(letzterSchritt($nb, $tag, $anderes), 'eltern', [$anderes], zeit('2026-12-02 07:50'));
    $nb->zurueck($schritt, 'eltern', [$kind], zeit('2026-12-02 07:51'));
    wahr(in_array($kind, mitPlatz($nb, $tag, 'sicher'), true));
});

test('Eltern nehmen nur eigene Schritte zurück', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $kind = $sichere[0];
    $fremd = $sichere[1];
    $nb->schritt($tag, $kind, 'abgabe', 'eltern', zeit('2026-12-02 07:40'));
    $schritt = letzterSchritt($nb, $tag, $kind);

    wirft(function () use ($nb, $schritt, $fremd): void {
        $nb->zurueck($schritt, 'eltern', [$fremd], zeit('2026-12-02 07:45'));
    }, 'Eltern eines anderen Kindes');
    wirft(function () use ($nb, $schritt): void {
        $nb->zurueck($schritt, 'eltern', [], zeit('2026-12-02 07:45'));
    }, 'ohne Auswahl');

    // Einen Schritt der Leitung nehmen Eltern nicht zurück, auch nicht für ihr Kind.
    $nb->schritt($tag, $fremd, 'streichen', 'leitung', zeit('2026-12-02 08:00'));
    $vonLeitung = letzterSchritt($nb, $tag, $fremd);
    wirft(function () use ($nb, $vonLeitung, $fremd): void {
        $nb->zurueck($vonLeitung, 'eltern', [$fremd], zeit('2026-12-02 08:05'));
    }, 'Schritt der Leitung');

    // Nach dem Sperren nehmen Eltern nichts mehr zurück.
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    wirft(function () use ($nb, $schritt, $kind): void {
        $nb->zurueck($schritt, 'eltern', [$kind], zeit('2026-12-02 09:05'));
    }, 'nach dem Sperren');
});

test('Die Leitung nimmt jeden Schritt zurück', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $ohne = array_values(array_diff(array_merge($ids['eulen'], $ids['igel']), $sichere));

    $nb->schritt($tag, $sichere[0], 'abgabe', 'eltern', zeit('2026-12-02 07:40'));
    $nb->zurueck(letzterSchritt($nb, $tag, $sichere[0]), 'leitung', [], zeit('2026-12-02 07:45'));
    wahr(in_array($sichere[0], mitPlatz($nb, $tag, 'sicher'), true), 'Abgabe der Eltern zurückgenommen');

    $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 07:50'));
    $nb->zurueck(letzterSchritt($nb, $tag, $ohne[0]), 'leitung', [], zeit('2026-12-02 07:55'));
    gleich([], mitPlatz($nb, $tag, 'not'), 'Notplatz der Eltern zurückgenommen');
    gleich(2, $nb->frei($nb->tagNachId($tag)));

    // Auch nach dem Sperren, und die Zählung stimmt danach.
    $nb->schritt($tag, $ohne[1], 'notplatz', 'eltern', zeit('2026-12-02 08:00'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich(1.0, zaehler($nb, $ohne[1]));
    $nb->zurueck(letzterSchritt($nb, $tag, $ohne[1]), 'leitung', [], zeit('2026-12-02 09:10'));
    gleich(0.0, zaehler($nb, $ohne[1]), 'nach dem Zurücknehmen zählt der Tag für das Kind nicht mehr');
    gleich(null, $nb->kind($ohne[1])['letzter_platz']);
    gleich(1.0, zaehler($nb, $sichere[0]), 'die anderen bleiben gezählt, genau einmal');
});

test('Die Leitung bekommt einen vergebenen Platz erst zurück, wenn wieder einer frei ist', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 10, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $anderes = array_values(array_diff($ids['fuechse'], $sichere))[0];
    $nb->schritt($tag, $sichere[0], 'abgabe', 'eltern', zeit('2026-12-02 07:40'));
    $nb->schritt($tag, $anderes, 'notplatz', 'eltern', zeit('2026-12-02 07:41'));
    $schritt = letzterSchritt($nb, $tag, $sichere[0]);
    wirft(function () use ($nb, $schritt): void {
        $nb->zurueck($schritt, 'leitung', [], zeit('2026-12-02 07:45'));
    }, 'nie mehr Kinder als Plätze');
    $nb->plaetzeAendern($tag, 11);
    $nb->zurueck($schritt, 'leitung', [], zeit('2026-12-02 07:50'));
    gleich(11, count(mitPlatz($nb, $tag)));
    gleich(0, $nb->frei($nb->tagNachId($tag)));
});

test('Zurückgenommen wird der neueste Schritt eines Kindes zuerst', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $kind = mitPlatz($nb, $tag, 'sicher')[0];
    $nb->schritt($tag, $kind, 'abgabe', 'eltern', zeit('2026-12-02 07:40'));
    $erster = letzterSchritt($nb, $tag, $kind);
    $nb->schritt($tag, $kind, 'notplatz', 'eltern', zeit('2026-12-02 07:41'));
    wirft(function () use ($nb, $erster, $kind): void {
        $nb->zurueck($erster, 'eltern', [$kind], zeit('2026-12-02 07:45'));
    }, 'älterer Schritt');
    $zweiter = letzterSchritt($nb, $tag, $kind);
    $nb->zurueck($zweiter, 'eltern', [$kind], zeit('2026-12-02 07:46'));
    wirft(function () use ($nb, $zweiter, $kind): void {
        $nb->zurueck($zweiter, 'eltern', [$kind], zeit('2026-12-02 07:47'));
    }, 'zweimal zurücknehmen');
    $nb->zurueck($erster, 'eltern', [$kind], zeit('2026-12-02 07:48'));
    wahr(in_array($kind, mitPlatz($nb, $tag, 'sicher'), true));
});

test('Nicht erschienen: die Leitung streicht, der Tag zählt für das Kind nicht', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $fehlt = $sichere[0];
    wirft(function () use ($nb, $tag, $fehlt): void {
        $nb->schritt($tag, $fehlt, 'streichen', 'eltern', zeit('2026-12-02 08:00'));
    }, 'Eltern streichen nicht');
    $nb->schritt($tag, $fehlt, 'streichen', 'leitung', zeit('2026-12-02 08:30'));
    gleich([$fehlt], mitPlatz($nb, $tag, 'gestrichen'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich(0.0, zaehler($nb, $fehlt), 'der Tag zählt für das gestrichene Kind nicht');
    gleich(null, $nb->kind($fehlt)['letzter_platz']);
    gleich(1.0, zaehler($nb, $sichere[1]));
});

test('Nicht erschienen nach dem Schließen: die Zählung wird berichtigt', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $fehlt = $sichere[0];
    $nb->schliessen(zeit('2026-12-02 18:00'));
    gleich(1.0, zaehler($nb, $fehlt));

    $nb->schritt($tag, $fehlt, 'streichen', 'leitung', zeit('2026-12-03 08:00'));
    gleich(0.0, zaehler($nb, $fehlt), 'nachträglich gestrichen: zählt nicht');
    gleich(null, $nb->kind($fehlt)['letzter_platz']);
    gleich(1.0, zaehler($nb, $sichere[1]), 'die anderen bleiben bei genau 1');
    gleich(1, (int) $nb->tagNachId($tag)['gezaehlt']);

    // Versehen: die Leitung nimmt das Streichen zurück.
    $nb->zurueck(letzterSchritt($nb, $tag, $fehlt), 'leitung', [], zeit('2026-12-03 08:05'));
    gleich(1.0, zaehler($nb, $fehlt));
    gleich('2026-12-02', $nb->kind($fehlt)['letzter_platz']);
    gleich(1.0, zaehler($nb, $sichere[1]));
});

test('Die Leitung ändert jedes Kind: Platz nehmen und Platz geben', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $ohne = array_values(array_diff($ids['fuechse'], $sichere));
    $nb->abwesenheitAnlegen($ohne[0], '2026-12-02', '2026-12-02', 'krank');
    // Die Leitung darf auch einem als abwesend eingetragenen Kind einen Platz geben.
    $nb->schritt($tag, $ohne[0], 'notplatz', 'leitung', zeit('2026-12-02 08:00'));
    $nb->schritt($tag, $sichere[0], 'abgabe', 'leitung', zeit('2026-12-02 08:01'));
    wahr(in_array($ohne[0], mitPlatz($nb, $tag, 'not'), true));
    gleich([$sichere[0]], mitPlatz($nb, $tag, 'abgegeben'));
    gleich('leitung', $nb->verlauf($tag)[0]['wer']);
});
