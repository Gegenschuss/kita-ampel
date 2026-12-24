<?php
// Freie Plätze in einer roten Strecke fair vergeben.
//
// - Strecke für die Plätze: rote Tage hintereinander desselben Bereichs; ein freier
//   Samstag und Sonntag dazwischen unterbrechen sie nicht (rotStrecke() mit Bereich).
//   Ohne Bereich zählt jeder rote Tag, wie für Link und Kommentare.
// - „Der Reihe nach“: bei der Vergabe zählen die Plätze früherer, noch nicht gezählter
//   Tage des Bereichs vorläufig mit (beim Auslösen auch spätere); fällige Tage werden nach Datum
//   vergeben, der früheste zuerst.
// - „Wer zuerst kommt“: ein Kind mit Platz an einem anderen Tag der Strecke nimmt einen
//   freien Platz erst am Vorabend ab 18 Uhr. Kein Umweg über Weitergeben, Abgeben und
//   Wiedernehmen oder Zurücknehmen; Tauschen bleibt; die Leitung ist nicht betroffen.
// - „Losen“ bleibt; ein einzelner roter Tag wie bisher.
// - Erklärung für die Eltern: Frage in „Fragen und Antworten“ je Art, Hinweis am Tag
//   einer Strecke, Satz statt Knopf; ohne „sicher“ und „Notplatz“.
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher oder in
// einem Wegwerf-Ordner. IPs nur aus den Bereichen für Dokumentation.

declare(strict_types=1);

// Dezember 2026: Fr 4., Sa 5., So 6., Mo 7., Di 8., Mi 9.

function sfApp(): Notbetreuung
{
    $nb = neueApp();
    $nb->setzeZufall(losQuelle(11));
    return $nb;
}

/** Den Platz eines Kindes an einem Tag: 'sicher', 'not', 'abgegeben', … oder 'ohne'. */
function sfStand(Notbetreuung $nb, int $tagId, int $kindId): string
{
    foreach ($nb->uebersicht((array) $nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((int) $kind['id'] === $kindId) {
            return (string) $kind['stand'];
        }
    }
    return '';
}

function sfHat(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) !== false, ($was !== '' ? $was . ': ' : '') . 'erwartet ' . zeige($nadel));
}

function sfNicht(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) === false, ($was !== '' ? $was . ': ' : '') . zeige($nadel) . ' darf nicht vorkommen');
}

/** Der sichtbare Text der Eltern-Seite enthält weder „sicher…“ noch „Notpl…“. */
function sfOhneWoerter(string $html, string $was): void
{
    $html = (string) preg_replace('~<(script|style)\b.*?</\1>~is', ' ', $html);
    $text = html_entity_decode(strip_tags((string) preg_replace('~<~', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    wahr(preg_match('/notpl\w*|\bsicher\w*/iu', $text, $m) !== 1, $was . ': „' . ($m[0] ?? '') . '“ steht auf der Eltern-Seite');
}

function sfEltern(Notbetreuung $nb, string $zeit, string $datum, array $auswahl): string
{
    return (new Ansicht($nb, zeit($zeit), str_repeat('a', 64)))->eltern('/', $datum, substr($zeit, 0, 10), [$datum], $auswahl, null);
}

/** Die Antwort auf die Frage zur Strecke. */
function sfAntwort(string $html): string
{
    $start = strpos($html, '<summary>Was gilt, wenn mehrere Tage hintereinander Rot sind?</summary>');
    wahr($start !== false, 'Die Frage zur Strecke steht in „Fragen und Antworten“');
    $rest = substr($html, (int) $start);
    return substr($rest, 0, (int) strpos($rest, '</details>'));
}

/**
 * „Wer zuerst kommt“, Mo und Di rot für U3, je 1 Platz vom Auslösen und $frei freie.
 * A hat den Platz vom Auslösen am Mo, B den am Di; die übrigen U3-Kinder haben keinen.
 *
 * @return array{nb:Notbetreuung,mo:int,di:int,a:int,b:int,ohne:array<int,int>,fuchs:int}
 */
function sfZweiTage(int $frei = 2): array
{
    $nb = sfApp();
    $ids = beispielKinder($nb, 4, 0, 1);
    $nb->setzeSicherePlaetze('U3', 1);
    $jetzt = zeit('2026-12-03 09:00');
    $mo = $nb->ausloesen('2026-12-07', 'U3', 1 + $frei, $jetzt);
    $di = $nb->ausloesen('2026-12-08', 'U3', 1 + $frei, $jetzt);
    $a = mitPlatz($nb, $mo, 'sicher')[0];
    $b = mitPlatz($nb, $di, 'sicher')[0];
    wahr($a !== $b, 'Am Di hat ein anderes Kind den Platz vom Auslösen');
    return ['nb' => $nb, 'mo' => $mo, 'di' => $di, 'a' => $a, 'b' => $b,
        'ohne' => array_values(array_diff($ids['eulen'], [$a, $b])), 'fuchs' => $ids['fuechse'][0]];
}

// ------------------------------------------------------------ Strecke je Bereich

test('Strecke je Bereich: nur rote Tage desselben Bereichs, Sa und So überbrücken; ohne Bereich wie bisher', function (): void {
    $nb = sfApp();
    beispielKinder($nb, 3, 0, 3);
    $jetzt = zeit('2026-12-03 09:00');
    $nb->ausloesen('2026-12-04', 'U3', 2, $jetzt);
    $nb->ausloesen('2026-12-07', 'U3', 2, $jetzt);
    $nb->ausloesen('2026-12-08', 'UE3', 2, $jetzt);
    $nb->ausloesen('2026-12-09', 'U3', 2, $jetzt);
    gleich(['2026-12-04', '2026-12-07', '2026-12-08', '2026-12-09'], $nb->rotStrecke('2026-12-09'), 'Ohne Bereich: jeder rote Tag');
    gleich(['2026-12-04', '2026-12-07'], $nb->rotStrecke('2026-12-07', 'U3'), 'U3: Fr und Mo über das Wochenende');
    gleich(['2026-12-09'], $nb->rotStrecke('2026-12-09', 'U3'), 'U3: der Di ist nur für Ü3 rot, der Mi steht allein');
    gleich(['2026-12-08'], $nb->rotStrecke('2026-12-08', 'UE3'));
    gleich([], $nb->rotStrecke('2026-12-08', 'U3'), 'Für U3 ist der Di nicht rot');
    gleich([], $nb->rotStrecke('2026-12-05', 'U3'), 'Ein freier Samstag ist kein roter Tag');
});

// ------------------------------------------------------------ Der Reihe nach

test('Reihe: Mo und Di rot, ein freier Platz je Tag: am Di gewinnt nicht dasselbe Kind wie am Mo; der früheste Tag wird zuerst vergeben', function (): void {
    $nb = sfApp();
    $ids = beispielKinder($nb, 4, 0, 1);
    [, , $p, $q] = $ids['eulen'];
    // P und Q bekommen keinen Platz vom Auslösen (höhere Zähler); P liegt vor Q.
    setzeZaehler($nb, $p, 5.0);
    setzeZaehler($nb, $q, 5.5);
    $nb->setzeSicherePlaetze('U3', 1);
    $nb->setzeVergabe('reihe', 60);
    $jetzt = zeit('2026-12-04 09:00');
    // Erst Di, dann Mo: der Di hat die kleinere Nummer, vergeben wird trotzdem zuerst der Mo.
    $di = $nb->ausloesen('2026-12-08', 'U3', 2, $jetzt, '2026-12-04 10:00');
    $mo = $nb->ausloesen('2026-12-07', 'U3', 2, $jetzt, '2026-12-04 10:00');
    foreach ([$mo, $di] as $tag) {
        gleich([], array_intersect([$p, $q], mitPlatz($nb, $tag)), 'P und Q haben vom Auslösen keinen Platz');
        $nb->anmelden($tag, $p, $jetzt);
        $nb->anmelden($tag, $q, $jetzt);
    }
    gleich(2, $nb->vergabenNachholen(zeit('2026-12-04 10:00')), 'Beide Tage vergeben');
    gleich(['platz', 'leer'], [$nb->vergabeErgebnis($mo, $p), $nb->vergabeErgebnis($mo, $q)], 'Mo: P (niedrigerer Zähler)');
    gleich(['leer', 'platz'], [$nb->vergabeErgebnis($di, $p), $nb->vergabeErgebnis($di, $q)], 'Di: Q, weil der Platz von P am Mo vorläufig mitzählt');
    // Gespeichert ist, was bei der Vergabe galt; der Zähler selbst bleibt bis zum Schließen.
    foreach ($nb->anmeldungen($di) as $anmeldung) {
        if ((int) $anmeldung['kind_id'] === $p) {
            gleich(6.0, (float) $anmeldung['zaehler_damals'], 'Zähler von P bei der Vergabe am Di');
            gleich('2026-12-07', (string) $anmeldung['letzter_damals'], 'Letzter Platz von P bei der Vergabe am Di');
        }
    }
    gleich(5.0, zaehler($nb, $p), 'Der gespeicherte Zähler ändert sich bei der Vergabe nicht');
});

test('Reihe: ein Kind mit Platz vom Auslösen am Mo verliert am Di gegen ein gleichgestelltes Kind ohne Platz', function (): void {
    $nb = sfApp();
    $ids = beispielKinder($nb, 3, 0, 1);
    [$s, $r, $t] = $ids['eulen'];
    // S und R: gleicher Zähler; S hatte länger keinen Platz und läge ohne die neue Regel vorn.
    sqlTun($nb, 'UPDATE kinder SET letzter_platz = ? WHERE id = ?', ['2026-11-02', $s]);
    sqlTun($nb, 'UPDATE kinder SET letzter_platz = ? WHERE id = ?', ['2026-11-20', $r]);
    $nb->abwesenheitAnlegen($t, '2026-12-07', '2026-12-07');
    $nb->setzeSicherePlaetze('U3', 1);
    $nb->setzeVergabe('reihe', 60);
    $jetzt = zeit('2026-12-04 09:00');
    $mo = $nb->ausloesen('2026-12-07', 'U3', 2, $jetzt, '2026-12-04 10:00');
    $di = $nb->ausloesen('2026-12-08', 'U3', 2, $jetzt, '2026-12-04 10:00');
    gleich([$s], mitPlatz($nb, $mo, 'sicher'), 'Mo: S');
    gleich([$t], mitPlatz($nb, $di, 'sicher'), 'Di: T (am Mo abwesend)');
    $nb->anmelden($di, $s, $jetzt);
    $nb->anmelden($di, $r, $jetzt);
    $nb->vergabenNachholen(zeit('2026-12-04 10:00'));
    gleich('platz', $nb->vergabeErgebnis($di, $r), 'R ohne Platz in der Strecke bekommt den freien Platz am Di');
    gleich('leer', $nb->vergabeErgebnis($di, $s), 'S mit Platz am Mo geht leer aus');
});

test('Ein einzelner roter Tag: Reihe und Losen wie bisher, ohne vorläufige Plätze; Wer zuerst kommt jederzeit', function (): void {
    foreach (['reihe', 'losen'] as $art) {
        $nb = sfApp();
        $ids = beispielKinder($nb, 4, 0, 1);
        [, , $p, $q] = $ids['eulen'];
        setzeZaehler($nb, $p, 5.0);
        setzeZaehler($nb, $q, 5.5);
        $nb->setzeSicherePlaetze('U3', 1);
        $nb->setzeVergabe($art, 60);
        $jetzt = zeit('2026-12-04 09:00');
        $tag = $nb->ausloesen('2026-12-08', 'U3', 2, $jetzt, '2026-12-04 10:00');
        $nb->anmelden($tag, $p, $jetzt);
        $nb->anmelden($tag, $q, $jetzt);
        $nb->vergabenNachholen(zeit('2026-12-04 10:00'));
        if ($art === 'reihe') {
            gleich('platz', $nb->vergabeErgebnis($tag, $p), 'Reihe: der niedrigere Zähler');
        }
        foreach ($nb->anmeldungen($tag) as $anmeldung) {
            gleich(zaehler($nb, (int) $anmeldung['kind_id']), (float) $anmeldung['zaehler_damals'], $art . ': Zähler bei der Vergabe wie gespeichert');
        }
    }
    // Wer zuerst kommt: ein Tag allein, und ein Kind mit Platz an einem roten Tag, der nicht anschließt (Di ohne Rot).
    $nb = sfApp();
    beispielKinder($nb, 4, 0, 1);
    $nb->setzeSicherePlaetze('U3', 1);
    $mo = $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-03 09:00'));
    $mi = $nb->ausloesen('2026-12-09', 'U3', 3, zeit('2026-12-03 09:00'));
    $a = mitPlatz($nb, $mo, 'sicher')[0];
    gleich([], array_values(array_diff($nb->rotStrecke('2026-12-09', 'U3'), ['2026-12-09'])), 'Der Mi steht allein');
    $nb->schritt($mi, $a, 'notplatz', 'eltern', zeit('2026-12-03 09:05'));
    gleich('not', sfStand($nb, $mi, $a), 'Freier Platz am Mi sofort, obwohl am Mo ein Platz');
});

// ------------------------------------------------------------ Wer zuerst kommt

test('Wer zuerst kommt: mit Platz am Mo einen freien Platz am Di erst am Mo ab 18 Uhr; ohne Platz in der Strecke jederzeit', function (): void {
    $l = sfZweiTage(3);
    $nb = $l['nb'];
    [$mo, $di, $a] = [$l['mo'], $l['di'], $l['a']];
    [$n, $m] = $l['ohne'];
    $meldung = wirft(fn () => $nb->schritt($di, $a, 'notplatz', 'eltern', zeit('2026-12-04 09:00')), 'A am Fr');
    sfHat('hat in diesen Rot-Tagen schon einen Platz', $meldung);
    sfHat('am Vorabend nehmen, ab 07.12.2026 um 18:00 Uhr, wenn dann noch einer frei ist', $meldung);
    $meldung = wirft(fn () => $nb->schritt($di, $a, 'notplatz', 'eltern', zeit('2026-12-07 17:59')), 'A am Mo um 17:59');
    sfHat('ab heute um 18:00 Uhr', $meldung);
    gleich('ohne', sfStand($nb, $di, $a), 'Nichts geändert');
    // Ohne Platz in der Strecke: jederzeit.
    $nb->schritt($di, $n, 'notplatz', 'eltern', zeit('2026-12-04 09:00'));
    gleich('not', sfStand($nb, $di, $n));
    // Auch ein freier Platz am Mo zählt als Platz in der Strecke.
    $nb->schritt($mo, $m, 'notplatz', 'eltern', zeit('2026-12-04 09:00'));
    sfHat('schon einen Platz', wirft(fn () => $nb->schritt($di, $m, 'notplatz', 'eltern', zeit('2026-12-05 12:00')), 'M mit freiem Platz am Mo'));
    // Die Leitung ist nicht betroffen.
    $nb->schritt($di, $m, 'notplatz', 'leitung', zeit('2026-12-04 09:10'));
    gleich('not', sfStand($nb, $di, $m), 'Die Leitung gibt einen Platz');
    // Ab 18 Uhr am Vorabend darf jeder.
    $nb->schritt($di, $a, 'notplatz', 'eltern', zeit('2026-12-07 18:00'));
    gleich('not', sfStand($nb, $di, $a), 'A am Mo um 18:00');
    // Ein Platz an einem späteren Tag der Strecke zählt genauso (B hat den Platz vom Auslösen am Di).
    sfHat('schon einen Platz', wirft(fn () => $nb->schritt($mo, $l['b'], 'notplatz', 'eltern', zeit('2026-12-04 09:20')), 'B mit Platz am Di'));
});

test('Wer zuerst kommt über das Wochenende: Fr und Mo rot, mit Platz am Fr einen freien Platz am Mo erst am So ab 18 Uhr', function (): void {
    $nb = sfApp();
    beispielKinder($nb, 4, 0, 1);
    $nb->setzeSicherePlaetze('U3', 1);
    $fr = $nb->ausloesen('2026-12-04', 'U3', 3, zeit('2026-12-03 09:00'));
    $mo = $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-03 09:00'));
    $a = mitPlatz($nb, $fr, 'sicher')[0];
    foreach (['2026-12-04 09:00', '2026-12-05 12:00', '2026-12-06 17:59'] as $wann) {
        sfHat('schon einen Platz', wirft(fn () => $nb->schritt($mo, $a, 'notplatz', 'eltern', zeit($wann)), $wann));
    }
    $nb->schritt($mo, $a, 'notplatz', 'eltern', zeit('2026-12-06 18:00'));
    gleich('not', sfStand($nb, $mo, $a), 'Am So ab 18 Uhr');
});

test('Umweg Weitergeben: Eltern geben nicht an ein Kind mit Platz in der Strecke weiter (bis zum Vorabend); die Leitung schon', function (): void {
    $l = sfZweiTage();
    $nb = $l['nb'];
    [$di, $a, $b] = [$l['di'], $l['a'], $l['b']];
    $jetzt = zeit('2026-12-04 09:00');
    $meldung = wirft(fn () => $nb->weitergeben($di, $b, $a, 'eltern', $jetzt), 'B gibt den Di an A');
    sfHat('hat in diesen Rot-Tagen schon einen Platz', $meldung);
    sfHat('weitergeben kannst du ihn erst am Vorabend, ab 07.12.2026 um 18:00 Uhr', $meldung);
    gleich('sicher', sfStand($nb, $di, $b), 'Nichts geändert');
    $ziele = static fn (?DateTimeImmutable $wann): array => array_map(static fn (array $k): int => (int) $k['id'], $nb->weitergabeZiele((array) $nb->tagNachId($di), $b, $wann));
    wahr(!in_array($a, $ziele($jetzt), true), 'Die Auswahl der Eltern zeigt A nicht');
    wahr(in_array($l['ohne'][0], $ziele($jetzt), true), 'Ein Kind ohne Platz steht in der Auswahl');
    wahr(in_array($a, $ziele(null), true), 'Ohne Uhrzeit (Leitung, Tauschen) wie bisher');
    wahr(in_array($a, $ziele(zeit('2026-12-07 18:00')), true), 'Am Vorabend ab 18 Uhr steht A in der Auswahl');
    // An ein Kind ohne Platz geht es; am Vorabend auch an A.
    $nb->weitergeben($di, $b, $l['ohne'][0], 'eltern', $jetzt);
    gleich('not', sfStand($nb, $di, $l['ohne'][0]));
    $nb->weitergeben($di, $l['ohne'][0], $a, 'eltern', zeit('2026-12-07 18:00'));
    gleich('not', sfStand($nb, $di, $a), 'Am Vorabend ab 18 Uhr');
    // Die Leitung jederzeit.
    $l = sfZweiTage();
    $l['nb']->weitergeben($l['di'], $l['b'], $l['a'], 'leitung', $jetzt);
    gleich('not', sfStand($l['nb'], $l['di'], $l['a']), 'Die Leitung gibt weiter');
});

test('Umweg Abgeben, anderen Tag nehmen, wieder nehmen: weder „Platz doch wieder nehmen“ noch Zurücknehmen vor dem Vorabend', function (): void {
    $l = sfZweiTage();
    $nb = $l['nb'];
    [$mo, $di, $a] = [$l['mo'], $l['di'], $l['a']];
    $jetzt = zeit('2026-12-04 09:00');
    $nb->schritt($mo, $a, 'abgabe', 'eltern', $jetzt);
    $abgabe = (int) $nb->verlauf($mo)[0]['id'];
    $nb->schritt($di, $a, 'notplatz', 'eltern', $jetzt);
    gleich('not', sfStand($nb, $di, $a), 'Ohne Platz in der Strecke: freier Platz am Di');
    wahr($nb->darfWiederNehmen((array) $nb->tagNachId($mo), $a), 'Der letzte Schritt am Mo ist „Platz abgeben“');
    sfHat('schon einen Platz', wirft(fn () => $nb->schritt($mo, $a, 'notplatz', 'eltern', $jetzt), 'Wieder nehmen'));
    sfHat('schon einen Platz', wirft(fn () => $nb->zurueck($abgabe, 'eltern', [$a], $jetzt), 'Abgeben zurücknehmen'));
    gleich('abgegeben', sfStand($nb, $mo, $a));
    $nb->zurueck($abgabe, 'eltern', [$a], zeit('2026-12-06 18:00'));
    gleich('sicher', sfStand($nb, $mo, $a), 'Am Vorabend ab 18 Uhr geht es');
});

test('Den eigenen Platz wieder nehmen geht weiter, wenn das Kind seitdem keinen anderen Platz bekommen hat; Tauschen bleibt', function (): void {
    $l = sfZweiTage();
    $nb = $l['nb'];
    [$mo, $di, $a, $b] = [$l['mo'], $l['di'], $l['a'], $l['b']];
    $jetzt = zeit('2026-12-04 09:00');
    // A gibt den Mo ab und nimmt ihn gleich wieder.
    $nb->schritt($mo, $a, 'abgabe', 'eltern', $jetzt);
    $nb->schritt($mo, $a, 'notplatz', 'eltern', $jetzt);
    gleich('sicher', sfStand($nb, $mo, $a), 'Platz doch wieder nehmen');
    // A hat Mo und (von der Leitung) Di; gibt den Di ab und nimmt ihn wieder, auch über Zurücknehmen.
    $nb->schritt($di, $a, 'notplatz', 'leitung', $jetzt);
    $nb->schritt($di, $a, 'abgabe', 'eltern', $jetzt);
    $nb->schritt($di, $a, 'notplatz', 'eltern', $jetzt);
    gleich('not', sfStand($nb, $di, $a), 'Den Platz am Di hatte A schon');
    $nb->schritt($di, $a, 'abgabe', 'eltern', $jetzt);
    $nb->zurueck((int) $nb->verlauf($di)[0]['id'], 'eltern', [$a], $jetzt);
    gleich('not', sfStand($nb, $di, $a), 'Zurücknehmen ebenso');
    // Tauschen ändert die Zahl der Plätze je Kind nicht und bleibt erlaubt.
    $l = sfZweiTage();
    $nb = $l['nb'];
    $angebot = $nb->tauschAnbieten($l['mo'], $l['a'], $l['di'], $l['b'], $jetzt);
    $nb->tauschAnnehmen($angebot, [$l['b']], $jetzt);
    gleich(['abgegeben', 'sicher', 'sicher', 'abgegeben'], [
        sfStand($nb, $l['mo'], $l['a']), sfStand($nb, $l['di'], $l['a']), sfStand($nb, $l['mo'], $l['b']), sfStand($nb, $l['di'], $l['b']),
    ], 'Getauscht');
});

test('Losen und Der Reihe nach: nach der Vergabe nimmt ein Kind mit Platz in der Strecke einen frei gebliebenen Platz wie bisher', function (): void {
    foreach (['losen', 'reihe'] as $art) {
        $nb = sfApp();
        beispielKinder($nb, 4, 0, 1);
        $nb->setzeSicherePlaetze('U3', 1);
        $nb->setzeVergabe($art, 60);
        $jetzt = zeit('2026-12-04 09:00');
        $mo = $nb->ausloesen('2026-12-07', 'U3', 3, $jetzt, '2026-12-04 10:00');
        $di = $nb->ausloesen('2026-12-08', 'U3', 3, $jetzt, '2026-12-04 10:00');
        $a = mitPlatz($nb, $mo, 'sicher')[0];
        $nb->vergabenNachholen(zeit('2026-12-04 10:00'));
        $nb->schritt($di, $a, 'notplatz', 'eltern', zeit('2026-12-04 11:00'));
        gleich('not', sfStand($nb, $di, $a), $art);
    }
});

// ------------------------------------------------------------ Erklärung für die Eltern

test('Eltern-Seite: Hinweis am Tag einer Strecke, Frage je Art, Satz statt Knopf; ohne „sicher“ und „Notplatz“', function (): void {
    foreach ([false, true] as $versteckt) {
        $l = sfZweiTage();
        $nb = $l['nb'];
        $nb->setzeNamenVerstecken($versteckt);
        $wie = $versteckt ? 'versteckte Namen' : 'mit Namen';
        $html = sfEltern($nb, '2026-12-04 09:00', '2026-12-08', [$l['a']]);
        sfHat('<p class="hinweis strecke">Rot ist mehrere Tage hintereinander, von Mo, 07.12. bis Di, 08.12. Hat dein Kind in diesen Tagen schon einen Platz, '
            . 'kann es einen weiteren freien Platz erst am Vorabend ab 18 Uhr nehmen.', $html, $wie . ': Hinweis am Tag');
        sfHat('Mehr dazu unten unter „Fragen und Antworten“ bei „Was gilt, wenn mehrere Tage hintereinander Rot sind?“</p>', $html, $wie);
        $antwort = sfAntwort($html);
        sfHat('verteilt die App Tag für Tag reihum', $antwort);
        sfHat('Hat dein Kind in dieser Zeit schon einen Platz, kannst du einen weiteren freien Platz am Vorabend ab 18 Uhr nehmen, wenn dann noch einer frei ist.', $antwort);
        sfHat('Samstag und Sonntag unterbrechen die Reihe nicht.', $antwort);
        sfHat('Brauchst du einen Platz nicht, gib ihn bitte ab.', $antwort);
        // A hat am Mo einen Platz: am Di der Satz statt des Knopfs.
        sfHat('<p class="leise strecke-sperre">Dein Kind hat in diesen Rot-Tagen schon einen Platz. Einen weiteren freien Platz kannst du am Vorabend nehmen, ab 07.12.2026 um 18:00 Uhr', $html, $wie);
        sfNicht('>Freien Platz nehmen</button>', $html, $wie . ': kein Knopf für A');
        sfOhneWoerter($html, $wie . ', Di');
        $abends = sfEltern($nb, '2026-12-07 18:00', '2026-12-08', [$l['a']]);
        sfHat('>Freien Platz nehmen</button>', $abends, $wie . ': ab 18 Uhr am Vorabend der Knopf');
        sfNicht('strecke-sperre', $abends);
        $ohne = sfEltern($nb, '2026-12-04 09:00', '2026-12-08', [$l['ohne'][0]]);
        sfHat('>Freien Platz nehmen</button>', $ohne, $wie . ': Kind ohne Platz in der Strecke');
    }
    // Ein einzelner roter Tag: kein Hinweis, die Frage steht trotzdem in „Fragen und Antworten“.
    $nb = sfApp();
    beispielKinder($nb, 4, 0, 1);
    $nb->ausloesen('2026-12-09', 'U3', 3, zeit('2026-12-03 09:00'));
    $html = sfEltern($nb, '2026-12-03 09:00', '2026-12-09', []);
    sfNicht('hinweis strecke', $html, 'Ein Tag allein');
    sfAntwort($html);
    sfOhneWoerter($html, 'Ein Tag allein');
});

test('Fragen und Antworten: der Satz zu den freien Plätzen passt zur Art, je Bereich verschieden', function (): void {
    $saetze = [
        'sofort' => 'am Vorabend ab 18 Uhr nehmen',
        'reihe' => 'Bei der Vergabe der freien Plätze zählen die Plätze der Tage davor schon mit',
        'losen' => 'Die freien Plätze werden jeden Tag für sich verlost.',
    ];
    $anfang = [
        'sofort' => 'Hat dein Kind in diesen Tagen schon einen Platz',
        'reihe' => 'Wer an einem Tag einen Platz hat, rückt bei der Vergabe',
        'losen' => 'Die freien Plätze werden jeden Tag',
    ];
    foreach ($saetze as $art => $satz) {
        $nb = sfApp();
        beispielKinder($nb, 4, 0, 4);
        $nb->setzeVergabe($art, 60);
        $gruen = sfEltern($nb, '2026-12-03 09:00', '2026-12-10', []);
        $antwort = sfAntwort($gruen);
        sfHat($satz, $antwort, $art . ' bei Grün (eingestellte Art)');
        foreach (array_diff_key($saetze, [$art => true]) as $anderer) {
            sfNicht($anderer, $antwort, $art);
        }
        sfOhneWoerter($gruen, $art);
        $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-03 09:00'), $art === 'sofort' ? null : '2026-12-03 10:00');
        $nb->ausloesen('2026-12-08', 'U3', 3, zeit('2026-12-03 09:00'), $art === 'sofort' ? null : '2026-12-03 10:00');
        $rot = sfEltern($nb, '2026-12-03 09:00', '2026-12-08', []);
        sfHat('Rot ist mehrere Tage hintereinander, von Mo, 07.12. bis Di, 08.12. ' . $anfang[$art], $rot, $art . ': Hinweis');
        sfHat($satz, sfAntwort($rot), $art . ': Frage bei Rot');
        sfOhneWoerter($rot, $art . ', rot');
    }
    // U3 „Wer zuerst kommt“, Ü3 „Der Reihe nach“: jeder Bereich mit seinem Satz.
    $nb = sfApp();
    beispielKinder($nb, 4, 0, 4);
    $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-03 09:00'));
    $nb->ausloesen('2026-12-08', 'U3', 3, zeit('2026-12-03 09:00'));
    $nb->setzeVergabe('reihe', 60);
    $nb->ausloesen('2026-12-08', 'UE3', 3, zeit('2026-12-03 09:00'), '2026-12-03 10:00');
    $html = sfEltern($nb, '2026-12-03 09:00', '2026-12-08', []);
    $antwort = sfAntwort($html);
    sfHat('<strong>U3:</strong> Freie Plätze bekommen zuerst Kinder', $antwort);
    sfHat('<strong>Ü3:</strong> Bei der Vergabe der freien Plätze', $antwort);
    sfHat('<p class="hinweis strecke"><strong>U3:</strong> Rot ist mehrere Tage hintereinander', $html, 'Nur U3 liegt in einer Strecke');
    sfNicht('<strong>Ü3:</strong> Rot ist', $html);
});

// ------------------------------------------------------------ Seiten

test('Seiten: Eltern sehen Hinweis und Frage; mit Platz am ersten Tag lehnt der Server einen freien Platz am zweiten ab, ohne Platz geht es', function (): void {
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    // Der nächste Montag frühestens in zwei Tagen: der Vorabend liegt sicher noch vor uns.
    $jetzt = nb_jetzt();
    $montag = nb_tag_weiter($jetzt->format('Y-m-d'), 2);
    while ((int) (new DateTimeImmutable($montag))->format('N') !== 1) {
        $montag = nb_tag_weiter($montag, 1);
    }
    $dienstag = nb_tag_weiter($montag, 1);
    $nb = $app->nb();
    $nb->setzeSicherePlaetze('UE3', 2);
    $mo = $nb->ausloesen($montag, 'UE3', 4, $jetzt);
    $di = $nb->ausloesen($dienstag, 'UE3', 4, $jetzt);
    $k = array_values(array_diff(mitPlatz($nb, $mo, 'sicher'), mitPlatz($nb, $di)))[0];
    $n = array_values(array_diff(mitPlatz($nb, $mo, 'ohne'), mitPlatz($nb, $di)))[0];
    $link = '/?tag=' . $dienstag;
    $app->schicken('e1', $link, ['aktion' => 'wahl', 'datum' => $dienstag, 'kinder' => [(string) $k]]);
    $seite = $app->anfrage('e1', 'GET', $link)['text'];
    enthaelt('Rot ist mehrere Tage hintereinander', $seite);
    enthaelt('<summary>Was gilt, wenn mehrere Tage hintereinander Rot sind?</summary>', $seite);
    enthaelt('strecke-sperre', $seite, 'Satz statt Knopf');
    // Ein nachgebautes Formular lehnt der Server ab.
    $seite = $app->schicken('e1', $link, ['aktion' => 'notplatz', 'datum' => $dienstag, 'tag_id' => (string) $di, 'kind_id' => (string) $k])['text'];
    enthaelt('hat in diesen Rot-Tagen schon einen Platz', $seite);
    gleich('ohne', sfStand($app->nb(), $di, $k));
    $app->schicken('e2', $link, ['aktion' => 'wahl', 'datum' => $dienstag, 'kinder' => [(string) $n]]);
    $seite = $app->schicken('e2', $link, ['aktion' => 'notplatz', 'datum' => $dienstag, 'tag_id' => (string) $di, 'kind_id' => (string) $n])['text'];
    enthaelt('Der Platz ist belegt', $seite);
    gleich('not', sfStand($app->nb(), $di, $n));
});

test('Handbuch beschreibt die Vergabe in einer roten Strecke', function (): void {
    $readme = (string) file_get_contents(dirname(__DIR__) . '/docs/HANDBUCH.md');
    sfHat('Mehrere rote Tage hintereinander', $readme);
    sfHat('am Vorabend ab 18 Uhr', $readme);
    sfHat('`test_strecke_frei.php`', $readme);
});
