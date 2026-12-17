<?php
// Eltern-Seite: Übersicht „Mein Kind an den roten Tagen“ ganz oben, bei mehreren roten Tagen.
//
// - Nur mit gewähltem Kind und mindestens zwei roten Tagen; sonst steht sie nicht da.
// - Je Tag und Kind: „hat einen Platz“, „ohne Platz“ oder „Normaler Betrieb“ (Bereich nicht ausgelöst).
// - Nur zum Ansehen: kein Formular. Nur erfundene Namen.

declare(strict_types=1);

function eltTageSeite(Notbetreuung $nb, array $daten, array $auswahl): string
{
    return (new Ansicht($nb, zeit('2026-12-02 07:31'), str_repeat('a', 64)))->eltern('/', '2026-12-02', '2026-12-02', $daten, $auswahl, null);
}

test('Übersicht bei zwei roten Tagen: Platz, ohne Platz und Normaler Betrieb je Tag', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 6, 6, 6);
    $nb->setzeSicherePlaetze('U3', 6);
    $nb->setzeVergabe('sofort', 60);
    $nb->ausloesen('2026-12-02', 'U3', 8, zeit('2026-12-02 07:00'));
    $nb->ausloesen('2026-12-03', 'U3', 8, zeit('2026-12-02 07:00'));
    $tage = ['2026-12-02', '2026-12-03'];
    $u3 = $nb->tageAm('2026-12-03')['U3'];
    $mit = mitPlatz($nb, (int) $u3['id'], 'sicher');
    $ohne = mitPlatz($nb, (int) $u3['id'], 'ohne');
    $ue3 = $nb->kinder('UE3', false);

    $html = eltTageSeite($nb, $tage, [$mit[0], $ohne[0]]);
    wahr(strpos($html, 'Mein Kind an den roten Tagen') !== false, 'Übersicht steht da');
    wahr(strpos($html, 'Mein Kind an den roten Tagen') < strpos($html, '<h2>Mein Kind</h2>'), 'Übersicht steht über „Mein Kind“');
    $uebersicht = substr($html, (int) strpos($html, 'tage-uebersicht'));
    $uebersicht = substr($uebersicht, 0, (int) strpos($uebersicht, '</section>'));
    gleich(2, substr_count($uebersicht, '<span class="marke sicher">hat einen Platz</span>'), 'Das Kind mit Platz, an beiden Tagen');
    gleich(2, substr_count($uebersicht, '<span class="marke ohne">ohne Platz</span>'), 'Das Kind ohne Platz, an beiden Tagen');
    wahr(strpos($uebersicht, '<form') === false, 'Nur zum Ansehen');

    // Kind aus einem Bereich, der nicht ausgelöst ist
    $html = eltTageSeite($nb, $tage, [(int) $ue3[0]['id']]);
    wahr(strpos($html, 'Normaler Betrieb') !== false, 'Bereich nicht ausgelöst');
});

test('Übersicht fehlt ohne gewähltes Kind und bei nur einem roten Tag', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 6, 6, 6);
    $nb->setzeSicherePlaetze('U3', 6);
    $nb->setzeVergabe('sofort', 60);
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 8, zeit('2026-12-02 07:00'));
    $nb->ausloesen('2026-12-03', 'U3', 8, zeit('2026-12-02 07:00'));
    $kind = mitPlatz($nb, $u3, 'sicher')[0];
    wahr(strpos(eltTageSeite($nb, ['2026-12-02', '2026-12-03'], []), 'Mein Kind an den roten Tagen') === false, 'Ohne Kind keine Übersicht');
    wahr(strpos(eltTageSeite($nb, ['2026-12-02'], [$kind]), 'Mein Kind an den roten Tagen') === false, 'Bei einem Tag keine Übersicht');
});

test('Übersicht am Handy: jede Wertzelle trägt den Namen des Kindes als Schild', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 6, 6, 6);
    $nb->setzeSicherePlaetze('U3', 6);
    $nb->setzeVergabe('sofort', 60);
    $nb->ausloesen('2026-12-02', 'U3', 8, zeit('2026-12-02 07:00'));
    $u3 = $nb->ausloesen('2026-12-03', 'U3', 8, zeit('2026-12-02 07:00'));
    $a = mitPlatz($nb, $u3, 'sicher')[0];
    $b = mitPlatz($nb, $u3, 'ohne')[0];
    $html = eltTageSeite($nb, ['2026-12-02', '2026-12-03'], [$a, $b]);
    $u = substr($html, (int) strpos($html, 'tage-uebersicht'));
    $u = substr($u, 0, (int) strpos($u, '</section>'));
    gleich(4, substr_count($u, '<td data-label="'), 'Zwei Tage mal zwei Kinder: jede Zelle mit Namensschild');
    $css = (string) file_get_contents(__DIR__ . '/../public/app.css');
    wahr(strpos($css, 'td[data-label]::before') !== false, 'Die Schmal-Ansicht zeigt das Schild');
});
