<?php
// Gemeinsame Kommentare einer roten Strecke.
//
// - Rote Tage hintereinander sind eine Strecke; ein freier Samstag und Sonntag
//   dazwischen unterbrechen sie nicht, ein Werktag ohne Rot beendet sie
//   (dieselbe Regel wie beim Link der Eltern).
// - An jedem Tag der Strecke stehen alle Kommentare der Strecke, nach Zeit, jeder
//   mit dem Tag, auf dem er geschrieben wurde. Gespeichert bleibt jeder an seinem Tag.
// - Ein Tag ohne Rot zeigt nur seine eigenen Kommentare.
// - Die Leitung löscht über die Seite eines Tages jeden Kommentar seiner Strecke,
//   aber keinen eines anderen Tages.
// - Keine Änderung an der Datenbank.
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher
// oder in einem Wegwerf-Ordner. IPs nur aus den Bereichen für Dokumentation.

declare(strict_types=1);

/** Die Hilfen der Seitentests erst beim Lauf laden (wie test_bremse.php): test_seiten.php kommt im Alphabet später. */
function ksCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

/** enthaelt() und enthaeltNicht() stehen in test_seiten.php. */
function ksHilfen(): void
{
    ksCgi();
}

function ksApp(): Notbetreuung
{
    $nb = neueApp();
    $nb->setzeZufall(losQuelle(4711));
    beispielKinder($nb, 6, 6, 8);
    return $nb;
}

/** Die Texte der Kommentare, die an $datum zu sehen sind. @return list<string> */
function ksTexte(Notbetreuung $nb, string $datum): array
{
    return array_map(static function (array $k): string {
        return (string) $k['text'];
    }, $nb->kommentare($datum));
}

// Dezember 2026: Fr 4., Mo 7., Di 8., Mi 9., Do 10., Fr 11., Mo 14., Di 15., Mi 16.

test('Kommentare: Mo, Di und Mi rot, jeder der drei Tage zeigt alle Kommentare nach Zeit, jeder an seinem Tag gespeichert', function (): void {
    $nb = ksApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 3, $jetzt);
    $nb->kommentarAnlegen('2026-12-09', 'Leitung', 'Mittwoch, vorab geschrieben', zeit('2026-12-06 18:00'));
    $nb->kommentarAnlegen('2026-12-07', 'Eltern von E01', 'Montag', zeit('2026-12-07 07:30'), '198.51.100.10');
    $nb->kommentarAnlegen('2026-12-08', 'Eltern von E02', 'Dienstag', zeit('2026-12-08 07:30'), '198.51.100.11');
    foreach (['2026-12-07', '2026-12-08', '2026-12-09'] as $datum) {
        gleich(['2026-12-07', '2026-12-08', '2026-12-09'], $nb->rotStrecke($datum), 'Strecke von ' . $datum);
        gleich(['Mittwoch, vorab geschrieben', 'Montag', 'Dienstag'], ksTexte($nb, $datum), 'Kommentare am ' . $datum);
    }
    $amMittwoch = $nb->kommentare('2026-12-09');
    gleich('2026-12-07', $amMittwoch[1]['datum'], 'Der vom Montag bleibt am Montag gespeichert');
    gleich('2026-12-08', $amMittwoch[2]['datum']);
});

test('Kommentare: Fr rot, Sa und So frei, Mo rot ist eine Strecke; Mo rot, Di grün, Mi rot sind zwei', function (): void {
    $nb = ksApp();
    $jetzt = zeit('2026-12-04 09:00');
    // Freitag und Montag in verschiedenen Bereichen: rot zählt, egal welcher Bereich.
    $nb->ausloesen('2026-12-11', 'UE3', 3, $jetzt);
    $nb->ausloesen('2026-12-14', 'U3', 3, $jetzt);
    $nb->kommentarAnlegen('2026-12-11', 'Leitung', 'Freitag', zeit('2026-12-11 08:00'));
    $nb->kommentarAnlegen('2026-12-14', 'Leitung', 'Montag', zeit('2026-12-14 08:00'));
    gleich(['2026-12-11', '2026-12-14'], $nb->rotStrecke('2026-12-11'));
    gleich(['2026-12-11', '2026-12-14'], $nb->rotStrecke('2026-12-14'));
    gleich(['Freitag', 'Montag'], ksTexte($nb, '2026-12-11'));
    gleich(['Freitag', 'Montag'], ksTexte($nb, '2026-12-14'));
    gleich([], $nb->rotStrecke('2026-12-12'), 'Der freie Samstag selbst ist kein roter Tag');
    gleich([], ksTexte($nb, '2026-12-12'));
    // Der Link der Eltern rechnet mit derselben Strecke.
    gleich('2026-12-14', $nb->elternLinkGiltBis('2026-12-11'));

    // Mo rot, Di ohne Rot, Mi rot: zwei Strecken.
    $nb->ausloesen('2026-12-16', 'U3', 3, $jetzt);
    $nb->kommentarAnlegen('2026-12-16', 'Leitung', 'Mittwoch', zeit('2026-12-16 08:00'));
    gleich(['2026-12-16'], $nb->rotStrecke('2026-12-16'));
    gleich(['Mittwoch'], ksTexte($nb, '2026-12-16'), 'Der Montag gehört nicht dazu');
    gleich(['Freitag', 'Montag'], ksTexte($nb, '2026-12-14'), 'Der Mittwoch gehört nicht dazu');
});

test('Kommentare: ein Tag ohne Rot zeigt nur seine eigenen, auch neben einer Strecke', function (): void {
    $nb = ksApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-08', 'U3', 3, $jetzt);
    $nb->kommentarAnlegen('2026-12-07', 'Leitung', 'Montag', zeit('2026-12-07 08:00'));
    $nb->kommentarAnlegen('2026-12-09', 'Leitung', 'Mittwoch ohne Rot', zeit('2026-12-09 08:00'));
    $nb->setzeGelb('2026-12-10', true, 'Vielleicht', '2026-12-04');
    $nb->kommentarAnlegen('2026-12-10', 'Leitung', 'Donnerstag gelb', zeit('2026-12-10 08:00'));
    gleich([], $nb->rotStrecke('2026-12-09'));
    gleich(['Mittwoch ohne Rot'], ksTexte($nb, '2026-12-09'));
    gleich(['Donnerstag gelb'], ksTexte($nb, '2026-12-10'), 'Gelb ist kein Rot');
    gleich(['Montag'], ksTexte($nb, '2026-12-08'), 'Die Strecke holt keine Kommentare eines Tages ohne Rot');
});

test('Kommentare: ein neuer roter Tag gehört von selbst zur Strecke, Aufheben trennt sie wieder', function (): void {
    $nb = ksApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-08', 'U3', 3, $jetzt);
    $nb->kommentarAnlegen('2026-12-07', 'Leitung', 'Montag', zeit('2026-12-07 08:00'));
    $nb->ausloesen('2026-12-09', 'UE3', 3, $jetzt);
    gleich(['Montag'], ksTexte($nb, '2026-12-09'), 'Am neuen Mittwoch steht der Kommentar vom Montag');
    $nb->tagLoeschen((int) $nb->tag('2026-12-08', 'U3')['id']);
    gleich([], ksTexte($nb, '2026-12-09'), 'Ohne den Dienstag ist der Mittwoch eine eigene Strecke');
    gleich(['Montag'], ksTexte($nb, '2026-12-07'));
});

test('Kommentare: die Leitung löscht über einen Tag der Strecke jeden ihrer Kommentare, keinen eines anderen Tages', function (): void {
    ksHilfen();
    $nb = ksApp();
    $jetzt = zeit('2026-12-04 09:00');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 3, $jetzt);
    $nb->ausloesen('2026-12-11', 'U3', 3, $jetzt);
    $montag = $nb->kommentarAnlegen('2026-12-07', 'Eltern von E01', 'Montag', zeit('2026-12-07 08:00'), '198.51.100.10');
    $nb->kommentarAnlegen('2026-12-08', 'Leitung', 'Dienstag', zeit('2026-12-08 08:00'));
    $freitag = $nb->kommentarAnlegen('2026-12-11', 'Leitung', 'Freitag', zeit('2026-12-11 08:00'));
    $ohneRot = $nb->kommentarAnlegen('2026-12-10', 'Leitung', 'Donnerstag ohne Rot', zeit('2026-12-10 08:00'));

    $nb->kommentarLoeschen($montag, '2026-12-09');
    gleich(['Dienstag'], ksTexte($nb, '2026-12-07'), 'Über den Mittwoch ist der vom Montag gelöscht');
    $nb->kommentarLoeschen($montag, '2026-12-09'); // ein zweites Mal (zweimal geklickt): kein Fehler

    foreach ([$freitag, $ohneRot] as $fremd) {
        $text = wirft(function () use ($nb, $fremd): void {
            $nb->kommentarLoeschen($fremd, '2026-12-09');
        }, 'ein Kommentar außerhalb der Strecke');
        enthaelt('an diesem Tag nicht', $text);
    }
    wirft(function () use ($nb): void {
        $nb->kommentarLoeschen(999999, '2026-12-09');
    }, 'einen Kommentar, den es nicht gibt');
    gleich(['Freitag'], ksTexte($nb, '2026-12-11'), 'Der vom Freitag bleibt');
    gleich(['Donnerstag ohne Rot'], ksTexte($nb, '2026-12-10'));
    $nb->kommentarLoeschen($ohneRot, '2026-12-10');
    gleich([], ksTexte($nb, '2026-12-10'), 'Über seinen eigenen Tag geht es');
});

test('Kommentare: die Grenze je Tag bleibt je Tag, auch in einer Strecke', function (): void {
    $nb = ksApp();
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-08', 'U3', 3, zeit('2026-12-04 09:00'));
    for ($i = 0; $i < Notbetreuung::KOMMENTARE_JE_TAG; $i++) {
        $nb->kommentarAnlegen('2026-12-07', 'Leitung', 'Nr. ' . $i, zeit('2026-12-07 08:00'));
    }
    wirft(function () use ($nb): void {
        $nb->kommentarAnlegen('2026-12-07', 'Eltern von E01', 'Einer zu viel', zeit('2026-12-07 09:00'), '198.51.100.20');
    }, 'Am vollen Montag nicht mehr');
    $nb->kommentarAnlegen('2026-12-08', 'Eltern von E01', 'Dienstag geht', zeit('2026-12-07 09:00'), '198.51.100.20');
    gleich(Notbetreuung::KOMMENTARE_JE_TAG + 1, count($nb->kommentare('2026-12-08')));
});

test('Seiten: Eltern und Leitung sehen die Kommentare der Strecke Fr bis Mo mit ihrem Tag; ein einzelner roter Tag wie bisher', function (): void {
    $cgi = ksCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);

    // Der nächste Freitag frühestens in zwei Tagen, damit alle Tage offen sind, egal wann der Test läuft.
    $jetzt = nb_jetzt();
    $freitag = nb_tag_weiter($jetzt->format('Y-m-d'), 2);
    while ((int) (new DateTimeImmutable($freitag))->format('N') !== 5) {
        $freitag = nb_tag_weiter($freitag, 1);
    }
    $montag = nb_tag_weiter($freitag, 3);
    $mittwoch = nb_tag_weiter($freitag, 5); // Dienstag ohne Rot: der Mittwoch steht allein
    $nb = $app->nb();
    $nb->ausloesen($freitag, 'UE3', 3, $jetzt);
    $nb->ausloesen($montag, 'UE3', 3, $jetzt);
    $nb->ausloesen($mittwoch, 'UE3', 3, $jetzt);
    $nb->kommentarAnlegen($freitag, 'Leitung', 'Kommentar am Freitag', $jetzt);
    $nb->kommentarAnlegen($montag, 'Eltern von Buche', 'Kommentar am Montag', $jetzt->modify('+1 minute'), '198.51.100.30');
    $nb->kommentarAnlegen($mittwoch, 'Leitung', 'Kommentar am Mittwoch', $jetzt);
    $kurz = static function (string $datum): string {
        $namen = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
        $d = new DateTimeImmutable($datum);
        return $namen[(int) $d->format('w')] . ', ' . $d->format('d.m.');
    };
    $ueberschrift = 'Kommentare (' . $kurz($freitag) . ' bis ' . $kurz($montag) . ')';

    // Eltern: am Freitag und am Montag beide Kommentare, mit ihrem Tag; die kurze Zeile zeigt den neuesten.
    foreach ([$freitag, $montag] as $datum) {
        $seite = $app->anfrage('e1', 'GET', '/?tag=' . $datum)['text'];
        enthaelt('<h2>' . $ueberschrift . '</h2>', $seite, 'Überschrift am ' . $datum);
        enthaelt('Kommentar am Freitag', $seite);
        enthaelt('Kommentar am Montag', $seite);
        enthaelt('<span class="zeit">' . $kurz($freitag) . ' · ' . $jetzt->format('H:i') . '</span>', $seite, 'Der Tag am Kommentar');
        enthaelt('<p class="kommentar-kurz"><span class="von">Eltern von Buche</span> <span class="zeit">' . $kurz($montag) . ' · ', $seite, 'Kurze Zeile am ' . $datum);
        enthaelt('Alle 2 Kommentare', $seite);
        enthaeltNicht('Kommentar am Mittwoch', $seite);
    }
    // Der Mittwoch allein: Überschrift und Kommentar wie bisher, ohne Tag.
    $seite = $app->anfrage('e1', 'GET', '/?tag=' . $mittwoch)['text'];
    enthaelt('<h2>Kommentare</h2>', $seite);
    enthaelt('<span class="zeit">' . $jetzt->format('H:i') . '</span>', $seite, 'Ohne Tag');
    enthaeltNicht('Kommentar am Montag', $seite);

    // Leitung: dieselbe Liste am Montag; sie löscht dort den vom Freitag, aber nicht den vom Mittwoch.
    $adresse = '/admin?seite=tag&datum=' . $montag;
    $seite = $app->anfrage('l', 'GET', $adresse)['text'];
    enthaelt('<h2>' . $ueberschrift . '</h2>', $seite);
    enthaelt('Kommentar am Freitag', $seite);
    gleich(2, substr_count($seite, 'value="kommentar_loeschen"'), 'Löschen an beiden Kommentaren');
    $ids = [];
    foreach ($app->nb()->kommentare($freitag) as $k) {
        $ids[(string) $k['datum']] = (string) $k['id'];
    }
    $mittwochId = (string) $app->nb()->kommentare($mittwoch)[0]['id'];
    $seite = $app->schicken('l', $adresse, ['aktion' => 'kommentar_loeschen', 'seite' => 'tag', 'datum' => $montag, 'id' => $mittwochId, 'sicher' => '1'])['text'];
    enthaelt('gibt es an diesem Tag nicht', $seite, 'Ein Kommentar eines anderen Tages');
    gleich(['Kommentar am Mittwoch'], ksTexte($app->nb(), $mittwoch));
    $seite = $app->schicken('l', $adresse, ['aktion' => 'kommentar_loeschen', 'seite' => 'tag', 'datum' => $montag, 'id' => $ids[$freitag], 'sicher' => '1'])['text'];
    enthaelt('Der Kommentar ist gelöscht', $seite);
    gleich(['Kommentar am Montag'], ksTexte($app->nb(), $freitag), 'Auch am Freitag ist er weg');
    $seite = $app->schicken('l', $adresse, ['aktion' => 'kommentar_loeschen', 'seite' => 'tag', 'id' => $ids[$montag]])['text'];
    enthaelt('Das Datum fehlt', $seite, 'Ohne Tag löscht die Seite nichts');
    gleich(['Kommentar am Montag'], ksTexte($app->nb(), $montag));
});

test('Hilfe und Handbuch: Kommentare einer roten Strecke stehen zusammen', function (): void {
    ksHilfen();
    $hilfe = implode("\n", array_map('file_get_contents', glob(nb_wurzel() . '/src/Ansicht*.php') ?: []));
    enthaelt('stehen an jedem dieser Tage alle Kommentare zusammen, jeder mit seinem Tag', $hilfe);
    enthaeltNicht('Kommentare gehören zu diesem Tag und', $hilfe);
    $readme = (string) file_get_contents(nb_wurzel() . '/docs/HANDBUCH.md');
    enthaelt('Kommentare einer roten Strecke', $readme);
});
