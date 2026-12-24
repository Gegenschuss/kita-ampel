<?php
// Texte, die sagen, was die App tut (rote Strecke, Reihenfolge, Mitteilung,
// Kleinigkeiten).
//
// - Wer an einem Tag einen Platz hat, rückt am nächsten Tag etwas nach hinten
//   (nicht „erst nach den anderen“).
// - „Rot bis“ mit „Losen“ oder „Der Reihe nach“: ein Ende des Anmeldens für alle Tage.
// - „Rot aufheben“ an einem Tag mit Kommentaren in einer Strecke sagt, wo sie danach stehen.
// - „Platz direkt weitergeben“ in einer Strecke: ein Satz statt des Knopfs; die Frage dazu.
// - Hilfe „Ntfy senden“: bei mehreren Tagen eine Mitteilung ohne Datum.
// - Kurzer Hinweis am Tag einer Strecke; Kleinigkeiten beim Tauschen, in der
//   Leiste der Tage, beim Kürzen, bei null sicheren Plätzen, bei Ntfy.
//
// Feste Uhr (zeit()). Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede
// Datenbank im Speicher oder in einem Wegwerf-Ordner. 2026-12-07 ist ein Montag.

declare(strict_types=1);

function txHat(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) !== false, ($was !== '' ? $was . ': ' : '') . 'erwartet „' . $nadel . '“');
}

function txNicht(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) === false, ($was !== '' ? $was . ': ' : '') . 'nicht erwartet „' . $nadel . '“');
}

/** Die Eltern-Seite für $datum zur Zeit $zeit mit den gewählten Kindern. */
function txEltern(Notbetreuung $nb, string $zeit, string $datum, array $auswahl = []): string
{
    return (new Ansicht($nb, zeit($zeit), str_repeat('a', 64)))->eltern('/', $datum, substr($zeit, 0, 10), [$datum], $auswahl, null);
}

/** Die Seite „Tag“ der Leitung. */
function txTag(Notbetreuung $nb, string $zeit, string $datum): string
{
    return (new Ansicht($nb, zeit($zeit), str_repeat('a', 64)))->adminTag($datum, substr($zeit, 0, 10), null);
}

test('Reihenfolge: „rückt am nächsten Tag etwas nach hinten“ bei Eltern und Leitung, nirgends mehr „erst nach den anderen“', function (): void {
    foreach (['sofort', 'reihe'] as $art) {
        $nb = neueApp();
        beispielKinder($nb, 4, 4, 4);
        $nb->setzeVergabe($art, 60);
        $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-03 09:00'), $art === 'sofort' ? null : '2026-12-03 10:00');
        $nb->ausloesen('2026-12-08', 'U3', 3, zeit('2026-12-03 09:00'), $art === 'sofort' ? null : '2026-12-03 10:00');
        $eltern = txEltern($nb, '2026-12-03 09:00', '2026-12-08');
        txHat('Wer an einem Tag einen Platz hat, rückt am nächsten Tag etwas nach hinten.', $eltern, $art);
        txNicht('erst nach den', $eltern, $art);
        $leitung = txTag($nb, '2026-12-03 09:00', '2026-12-08');
        txHat('wer am 08.12.2026 einen Platz hat, rückt dann etwas nach hinten.', $leitung, $art . ': „Morgen auch rot“ (der gezeigte Tag, nicht heute)');
        $leitung = txTag($nb, '2026-12-03 09:00', '2026-12-10');
        txHat('wer an einem Tag einen Platz hat, rückt am nächsten etwas nach hinten.', $leitung, $art . ': Formular');
        txNicht('steht am nächsten hinten', $leitung);
    }
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $nb->setzeVergabe('reihe', 60);
    $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-03 09:00'), '2026-12-03 10:00');
    $nb->ausloesen('2026-12-08', 'U3', 3, zeit('2026-12-03 09:00'), '2026-12-03 10:00');
    txHat('<p class="hinweis strecke">Rot ist mehrere Tage hintereinander, von Mo, 07.12. bis Di, 08.12. Wer an einem Tag einen Platz hat, '
        . 'rückt bei der Vergabe am nächsten Tag etwas nach hinten. Mehr dazu', txEltern($nb, '2026-12-03 09:00', '2026-12-08'), 'Hinweis bei „Der Reihe nach“');
});

test('Formular zum Auslösen: bei „Losen“ und „Der Reihe nach“ sagt es, dass ein Ende des Anmeldens für alle Tage gilt', function (): void {
    $satz = 'Mit „Rot bis“ gilt dieses eine Ende des Anmeldens für alle Tage des Zeitraums: auch für die späteren Tage wird dann schon vergeben.';
    foreach (['losen', 'reihe'] as $art) {
        $nb = neueApp();
        beispielKinder($nb, 4, 4, 4);
        $nb->setzeVergabe($art, 60);
        txHat(e($satz), txTag($nb, '2026-12-07 07:00', '2026-12-07'), $art);
    }
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    txNicht('Ende des Anmeldens für alle Tage', txTag($nb, '2026-12-07 07:00', '2026-12-07'), 'Bei „Wer zuerst kommt“ gibt es kein Anmelden');
});

test('Rot aufheben: ein Tag mit Kommentaren in einer Strecke sagt, dass sie danach nur auf seiner Seite stehen', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 3, zeit('2026-12-04 09:00'));
    $einzeln = 'Die Kommentare dieses Tages stehen danach nur noch auf seiner eigenen Seite, nicht mehr bei den anderen roten Tagen.';
    $abHier = 'Kommentare dieser Tage stehen danach nur noch auf der Seite ihres Tages, nicht mehr bei den anderen roten Tagen.';
    txNicht('stehen danach nur noch auf', txTag($nb, '2026-12-04 10:00', '2026-12-08'), 'Ohne Kommentar kein Satz');
    $nb->kommentarAnlegen('2026-12-08', 'Leitung', 'Bitte Hausschuhe mitbringen.', zeit('2026-12-04 10:00'));
    $html = txTag($nb, '2026-12-04 10:00', '2026-12-08');
    txHat($einzeln, $html, 'Di einzeln');
    txHat($abHier, $html, 'Di ab hier');
    $html = txTag($nb, '2026-12-04 10:00', '2026-12-07');
    txNicht($einzeln, $html, 'Mo einzeln: der Kommentar ist am Di');
    txHat($abHier, $html, 'Mo ab hier nimmt Di mit');
    // Ist Ü3 am Di auch rot, bleibt der Di rot: kein Satz beim Aufheben von U3.
    $nb->ausloesen('2026-12-08', 'UE3', 3, zeit('2026-12-04 10:00'));
    txNicht($einzeln, txTag($nb, '2026-12-04 10:00', '2026-12-08'), 'Di bleibt rot');
});

test('Platz direkt weitergeben in einer Strecke: ein Satz statt des Knopfs, wenn kein Kind übrig ist; die Frage nennt die Regel', function (): void {
    $nb = neueApp();
    $nb->setzeZufall(losQuelle(11));
    $ids = beispielKinder($nb, 4, 0, 1);
    $nb->setzeSicherePlaetze('U3', 1);
    $jetzt = zeit('2026-12-03 09:00');
    $mo = $nb->ausloesen('2026-12-07', 'U3', 3, $jetzt);
    $di = $nb->ausloesen('2026-12-08', 'U3', 3, $jetzt);
    $b = mitPlatz($nb, $di, 'sicher')[0];
    $regel = 'In diesen Rot-Tagen geht ein Platz bis zum Vorabend um 18 Uhr nur an ein Kind, das an den anderen Tagen noch keinen Platz hat.';
    // Noch gibt es Kinder ohne Platz am Mo: der Knopf, mit der Regel im Text.
    $html = txEltern($nb, '2026-12-03 09:00', '2026-12-08', [$b]);
    txHat('<summary>Platz direkt weitergeben an …</summary>', $html);
    txHat(e($regel), $html);
    // Alle anderen haben am Mo einen Platz: statt des Knopfs der Satz.
    foreach (array_diff($ids['eulen'], [$b], mitPlatz($nb, $mo)) as $kind) {
        $nb->schritt($mo, $kind, 'notplatz', 'eltern', $jetzt);
    }
    $html = txEltern($nb, '2026-12-03 09:00', '2026-12-08', [$b]);
    txNicht('<summary>Platz direkt weitergeben an …</summary>', $html, 'Kein Knopf');
    txHat('<p class="leise">Platz direkt weitergeben geht gerade nicht. ' . e($regel) . ' Ein solches Kind gibt es im Moment nicht.</p>', $html);
    // Am Vorabend ab 18 Uhr gilt die Regel nicht mehr: wieder der Knopf, ohne den Satz.
    $html = txEltern($nb, '2026-12-07 18:00', '2026-12-08', [$b]);
    txHat('<summary>Platz direkt weitergeben an …</summary>', $html, 'Vorabend');
    txNicht(e($regel), $html, 'Vorabend');
    // Die Frage dazu nennt die Regel bei „Wer zuerst kommt“.
    txHat('Sind mehrere Tage hintereinander Rot, geht der Platz bis zum Vorabend um 18 Uhr nur an ein Kind, das in diesen Tagen noch keinen Platz hat', $html);
    // Mit versteckten Namen steht die Regel im Text des Formulars.
    $nb->setzeNamenVerstecken(true);
    $html = txEltern($nb, '2026-12-03 09:00', '2026-12-08', [$b]);
    txHat(e($regel), $html, 'Versteckte Namen');
});

test('Hilfe „Ntfy senden“: bei mehreren Tagen auf einmal eine Mitteilung, ohne Datum; die Technik-Karte warnt vor fremden Mitteilungen', function (): void {
    $nb = neueApp();
    $jetzt = zeit('2026-12-03 09:00');
    $nb->setzeNtfyServer('https://ntfy.example.org', 'beispiel-thema', '', false, $jetzt);
    $ansicht = new Ansicht($nb, $jetzt, str_repeat('a', 64));
    $html = $ansicht->adminEinstellungen('http://notbetreuung.test/', null);
    txHat('setzt du mehrere Tage auf einmal rot, geht nur eine Mitteilung, und der Text nennt kein Datum.', $html);
    txNicht('einmal am Tag deinen Text', $html);
    $technik = $ansicht->technik(['fehler' => []], 'http://notbetreuung.test/', null);
    txHat('Ohne Schutz kann jeder, der den Namen kennt, selbst etwas an alle Eltern schicken, die das Thema abonniert haben', $technik);
});

test('Kleinigkeiten: Tausch ohne doppelten Punkt und mit „die Eltern“, Leiste der Tage, Kürzen, Ntfy, „Wähl bitte“', function (): void {
    $nb = neueApp();
    $nb->setzeZufall(losQuelle(7));
    $ids = beispielKinder($nb, 12, 12, 4);
    $jetzt = zeit('2026-12-02 09:00');
    $x = $nb->ausloesen('2026-12-07', 'U3', 12, $jetzt);
    $y = $nb->ausloesen('2026-12-08', 'U3', 12, $jetzt);
    $ohne = array_values(array_diff(array_merge($ids['eulen'], $ids['igel']), mitPlatz($nb, $x), mitPlatz($nb, $y)));
    $b = $ohne[0];
    $nb->schritt($y, $b, 'notplatz', 'eltern', $jetzt);
    $a = array_values(array_diff(mitPlatz($nb, $x, 'sicher'), mitPlatz($nb, $y)))[0];
    $nb->tauschAnbieten($x, $a, $y, $b, $jetzt);
    $seiteA = txEltern($nb, '2026-12-02 09:00', '2026-12-07', [$a]);
    $seiteB = txEltern($nb, '2026-12-02 09:00', '2026-12-07', [$b]);
    foreach ([$seiteA, $seiteB] as $html) {
        preg_match_all('/.{0,40}\.\.(?!\.).{0,20}/u', strip_tags($html), $m);
        gleich([], $m[0], 'Kein doppelter Punkt');
        txNicht('seine Eltern annehmen', $html);
        txNicht('seine Eltern das Angebot', $html);
    }
    txHat('gegen den Platz am Di, 08.12. Getauscht wird, wenn die Eltern des anderen Kindes annehmen.', $seiteA);
    txHat('Dein Kind käme dann am Mo, 07.12. statt am Di, 08.12.</p>', $seiteB);
    txHat('<nav class="tage reiter" aria-label="Tage zum Ansehen">', $seiteA);
    txHat('(dazu gehören auch direkt weitergegebene Plätze)', $seiteA, 'Frage zum Kürzen');

    $nb->setzeNtfyServer('https://ntfy.sh', 'beispiel-thema', '', false, $jetzt);
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, $jetzt);
    $html = txEltern($nb, '2026-12-02 09:00', '2026-12-07', [$a]);
    txHat('Mit der App ' . linkNachAussen('https://ntfy.sh', 'Ntfy') . ' bekommst du', $html);
    txHat('Ntfy ist ein eigener Dienst', $html);
    txNicht('Server von ntfy', $html);
    $web = (string) file_get_contents(dirname(__DIR__) . '/src/Web.php');
    txNicht('Wähle bitte', $web, 'Überall „Wähl bitte“');
});

test('Seiten: nach dem Auslösen ohne sichere Plätze steht nicht „Die sicheren Plätze sind vergeben.“', function (): void {
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    $app = new SeitenApp($cgi);
    $tag = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->nb()->setzeSicherePlaetze('UE3', 0);
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $tag, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $tag, 'bereich' => 'UE3', 'plaetze' => '4']);
    enthaelt('Ü3 ist ausgelöst. Sichere Plätze gibt es an diesem Tag keine.', $seite['text']);
    enthaeltNicht('Die sicheren Plätze sind vergeben', $seite['text']);
});

test('Handbuch und Server-Anleitung: Ntfy-Zeitgrenze wie im Code, Bilder zurückholen mit chown -h', function (): void {
    $readme = (string) file_get_contents(dirname(__DIR__) . '/docs/HANDBUCH.md');
    txNicht('gewartet wird höchstens', $readme);
    txHat('nicht für die Mitteilung als Ganzes', $readme);
    txNicht('steht am nächsten hinten', $readme);
    $server = (string) file_get_contents(dirname(__DIR__) . '/server/README.md');
    txHat('&& chown -h app-NAME:app-NAME $(tar -tzf /var/backups/apps/NAME/STEMPEL-bilder.tar.gz)', $server);
});

test('„Rot bis“ mit Losen: die Eltern-Seite eines späteren Tages nennt beim Ende des Anmeldens Wochentag und Datum statt „heute“', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 4);
    $nb->setzeVergabe('losen', 60);
    // Montag, 07.12., 07:00: „Rot bis“ Mittwoch, Anmelden bis Montag 08:00, für alle drei Tage.
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 3, zeit('2026-12-07 07:00'), '2026-12-07 08:00');
    $mi = $nb->tag('2026-12-09', 'U3');
    $ohne = mitPlatz($nb, (int) $mi['id'], 'ohne');
    wahr(count($ohne) >= 2, 'Zwei Kinder ohne Platz am Mittwoch');

    $seite = txEltern($nb, '2026-12-07 07:20', '2026-12-09', [$ohne[0]]);
    txHat('<strong>Vergabe am Mo, 07.12., um 08:00 Uhr</strong>', $seite, 'Zeile zu den freien Plätzen');
    txHat('Die freien Plätze werden am Mo, 07.12., um 08:00 Uhr vergeben. Bis dahin kannst du dein Kind dafür anmelden.', $seite, 'Mein Kind');
    txNicht('heute um 08:00 Uhr', $seite, 'Seite für Mittwoch');
    txHat('endet das Anmelden für alle diese Tage zur selben Zeit', $seite, 'Fragen und Antworten');

    $nb->anmelden((int) $mi['id'], $ohne[0], zeit('2026-12-07 07:25'));
    txHat('Dein Kind ist für einen freien Platz angemeldet. Die freien Plätze werden am Mo, 07.12., um 08:00 Uhr vergeben.',
        txEltern($nb, '2026-12-07 07:30', '2026-12-09', [$ohne[0]]), 'Angemeldet');

    // Der Tag selbst behält „heute“.
    txHat('<strong>Vergabe heute um 08:00 Uhr</strong>', txEltern($nb, '2026-12-07 07:30', '2026-12-07'), 'Seite für Montag');

    // Wer einen freien Platz sofort nehmen will, liest das Datum auch in der Meldung.
    $meldung = wirft(fn () => $nb->schritt((int) $mi['id'], $ohne[1], 'notplatz', 'eltern', zeit('2026-12-07 07:40')));
    txHat('Die freien Plätze werden am Mo, 07.12., um 08:00 Uhr vergeben.', $meldung, 'Meldung beim Nehmen');

    // Nach der Vergabe: „wurden am Mo, 07.12., um 08:00 Uhr vergeben“, auch noch am Dienstag.
    $nb->vergabenNachholen(zeit('2026-12-07 08:00'));
    $nach = txEltern($nb, '2026-12-07 09:00', '2026-12-09', [$ohne[0]]);
    txHat('Bei der Vergabe am Mo, 07.12., um 08:00 Uhr', $nach, 'Ergebnis für das angemeldete Kind');
    txNicht('heute um 08:00 Uhr', $nach, 'nach der Vergabe');
    txHat('Die freien Plätze wurden am Mo, 07.12., um 08:00 Uhr vergeben.', txEltern($nb, '2026-12-08 09:00', '2026-12-09'), 'am Dienstag');
});
