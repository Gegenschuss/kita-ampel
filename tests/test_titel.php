<?php
// Der Titel der App („Notbetreuung“), den die Leitung in den Einstellungen ändert.
//
// - Leer oder nie gesetzt: „Notbetreuung“. Höchstens 40 Zeichen, eine Zeile.
// - Der Titel steht in Überschrift und Tab; die Zusätze (· Leitung, · Team, · Technik) bleiben.
// - HTML darin wird escaped. Der Mail-Betreff bleibt „Notbetreuung“.
//
// Nur erfundene Namen, jede Datenbank im Speicher.

declare(strict_types=1);

function titelAnsicht(Notbetreuung $nb): Ansicht
{
    return new Ansicht($nb, zeit('2026-12-02 07:30'), str_repeat('a', 64));
}

test('Titel: Vorgabe, Speichern, leer = Vorgabe, zu lang und mehrzeilig abgelehnt', function (): void {
    $nb = new Notbetreuung(nb_db_oeffnen(':memory:'));
    gleich('Notbetreuung', $nb->titel(), 'Vorgabe');
    $nb->setzeTitel('  Kita-Ampel  ');
    gleich('Kita-Ampel', $nb->titel(), 'getrimmt');
    $nb->setzeTitel(str_repeat('ä', 40));
    gleich(str_repeat('ä', 40), $nb->titel(), '40 Zeichen gehen');
    $meldung = wirft(fn() => $nb->setzeTitel(str_repeat('a', 41)));
    gleich(true, str_contains($meldung, 'zu lang'), 'zu lang: ' . $meldung);
    wirft(fn() => $nb->setzeTitel("Zwei\nZeilen"));
    gleich(str_repeat('ä', 40), $nb->titel(), 'abgelehnt ändert nichts');
    $nb->setzeTitel('');
    gleich('Notbetreuung', $nb->titel(), 'leer = Vorgabe');
});

test('Titel: Überschrift und Tab auf Eltern-, Team- und Leitung-Seite, bei Datenschutz und Impressum nur im Tab, escaped', function (): void {
    $nb = new Notbetreuung(nb_db_oeffnen(':memory:'));
    $nb->setzeTitel('Kita <b>Sonne</b>');
    $a = titelAnsicht($nb);
    $seiten = [
        'eltern' => [$a->eltern('/', '2026-12-02', '2026-12-02', [], [], null), '<h1>Kita &lt;b&gt;Sonne&lt;/b&gt;</h1>', '<title>Kita &lt;b&gt;Sonne&lt;/b&gt;</title>'],
        'offene Ampel' => [$a->elternOffen('2026-12-02', '2026-12-02', []), '<h1>Kita &lt;b&gt;Sonne&lt;/b&gt;</h1>', '<title>Kita &lt;b&gt;Sonne&lt;/b&gt;</title>'],
        'team' => [$a->team(), '<h1>Kita &lt;b&gt;Sonne&lt;/b&gt; · Team</h1>', '<title>Team · Kita &lt;b&gt;Sonne&lt;/b&gt;</title>'],
        'datenschutz' => [$a->datenschutz(), '', '<title>Datenschutz · Kita &lt;b&gt;Sonne&lt;/b&gt;</title>'],
        'impressum' => [$a->impressum(), '', '<title>Impressum · Kita &lt;b&gt;Sonne&lt;/b&gt;</title>'],
        'einstellungen' => [$a->adminEinstellungen('http://notbetreuung.test/', null), '<h1>Kita &lt;b&gt;Sonne&lt;/b&gt; · Leitung</h1>', '<title>Leitung · Kita &lt;b&gt;Sonne&lt;/b&gt;</title>'],
        'technik' => [$a->technik(['fehler' => []], 'http://notbetreuung.test/', null), '<h1>Kita &lt;b&gt;Sonne&lt;/b&gt; · Technik</h1>', '<title>Technik · Kita &lt;b&gt;Sonne&lt;/b&gt;</title>'],
    ];
    foreach ($seiten as $name => [$html, $h1, $tab]) {
        if ($h1 !== '') {
            gleich(true, str_contains($html, $h1), $name . ': Überschrift');
        }
        gleich(true, str_contains($html, $tab), $name . ': Tab');
        gleich(false, str_contains($html, '<b>Sonne'), $name . ': HTML ist escaped');
    }
    $feld = $seiten['einstellungen'][0];
    gleich(true, str_contains($feld, 'name="titel"'), 'Das Feld steht in den Einstellungen');
    gleich(true, str_contains($feld, 'value="Kita &lt;b&gt;Sonne&lt;/b&gt;"'), 'Das Feld zeigt den Titel');
});

test('Titel: ohne eigenen Titel bleibt „Notbetreuung“, der Mail-Betreff ändert sich nie', function (): void {
    $nb = new Notbetreuung(nb_db_oeffnen(':memory:'));
    $nb->setzeTitel('Kita Sonne');
    $nb->setzeTitel('');
    $team = titelAnsicht($nb)->team();
    gleich(true, str_contains($team, '<h1>Notbetreuung · Team</h1>'));
    gleich(true, str_contains($team, '<title>Team · Notbetreuung</title>'));
    $nb->setzeTitel('Kita Sonne');
    gleich('Notbetreuung 02.12.2026', $nb->mailEntwurf('2026-12-02', '')['betreff'], 'Betreff fest');
});
