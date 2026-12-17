<?php
// Plätze zwischen zwei roten Tagen tauschen.
//
// - Kind A bietet seinen Platz am Tag X gegen den Platz von Kind B am Tag Y an; das ändert nichts.
// - Erst das Annehmen tauscht beide Plätze in einem Schritt; jeder Platz behält seine Art,
//   an keinem der beiden Tagen ändert sich die Zahl der freien oder der sicheren Plätze.
// - Ablehnen und Zurückziehen löschen das Angebot; annehmen, ablehnen und zurückziehen nur mit dem richtigen Kind.
// - Ein Angebot verfällt, sobald einer der Tage nicht mehr offen ist oder sich bei einem der Kinder etwas ändert.
// - Je Kind und Tag höchstens ein offenes Angebot; nur im selben Bereich.
// - Der Zähler stimmt nach einem Tausch und nach dem Zurücknehmen durch die Leitung.
// - Die Leitung sieht an beiden Tagen „Platz getauscht“ und nimmt den Tausch nur als Ganzes zurück.
// - Datenbank-Stand 5 bekommt die neue Tabelle, sonst ändert sich nichts.
// - Seiten: Rückfrage beim Anbieten und Annehmen, nur ausgewählte Kinder, Formular-Schutz, versteckte Namen.
//
// Nur erfundene Namen.

declare(strict_types=1);

function tauschCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

/** Wie enthaelt() aus test_seiten.php, hier eigen: die Datei läuft auch allein (php tests/run.php tauschen). */
function tauschHat(string $nadel, string $text, string $was = ''): void
{
    if (strpos($text, $nadel) === false) {
        throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'erwartet den Text ' . zeige($nadel) . ', Text: ' . substr(trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? ''), 0, 400));
    }
}

function tauschHatNicht(string $nadel, string $text, string $was = ''): void
{
    if (strpos($text, $nadel) !== false) {
        throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'der Text ' . zeige($nadel) . ' darf nicht vorkommen');
    }
}

function tauschStandVon(Notbetreuung $nb, int $tagId, int $kindId): string
{
    foreach ($nb->uebersicht((array) $nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((int) $kind['id'] === $kindId) {
            return (string) $kind['stand'];
        }
    }
    return '';
}

function tauschAnzahl(Notbetreuung $nb, string $sql, array $werte = []): int
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $abfrage = $db->prepare($sql);
    $abfrage->execute($werte);
    return (int) $abfrage->fetchColumn();
}

/**
 * U3 an zwei Tagen rot (Mo 7.12. und Di 8.12.), je 12 Plätze, davon 10 sicher.
 * A hat am Mo einen sicheren Platz und am Di keinen; B hat am Di einen Notplatz
 * (genommen) und am Mo keinen. 'rest': Kinder ohne Platz an beiden Tagen.
 *
 * @return array<string,mixed>
 */
function tauschLage(int $los = 7): array
{
    $nb = neueApp();
    $nb->setzeZufall(losQuelle($los));
    $ids = beispielKinder($nb, 12, 12, 4);
    $jetzt = zeit('2026-12-02 09:00');
    $x = $nb->ausloesen('2026-12-07', 'U3', 12, $jetzt);
    $y = $nb->ausloesen('2026-12-08', 'U3', 12, $jetzt);
    $sx = mitPlatz($nb, $x, 'sicher');
    $sy = mitPlatz($nb, $y, 'sicher');
    gleich(10, count($sx), 'Mo: 10 sichere Plätze');
    gleich(10, count($sy), 'Di: 10 sichere Plätze');
    $u3 = array_merge($ids['eulen'], $ids['igel']);
    $rest = array_values(array_diff($u3, $sx, $sy));
    gleich(4, count($rest), 'Vier Kinder ohne Platz an beiden Tagen');
    $b = $rest[0];
    $nb->schritt($y, $b, 'notplatz', 'eltern', $jetzt);
    $a = array_values(array_diff($sx, mitPlatz($nb, $y)))[0];
    return ['nb' => $nb, 'x' => $x, 'y' => $y, 'a' => $a, 'b' => $b, 'rest' => array_slice($rest, 1), 'sx' => $sx, 'sy' => $sy,
        'jetzt' => $jetzt, 'ids' => $ids];
}

/** Frei, belegt und sichere Plätze eines Tages. */
function tauschZahlen(Notbetreuung $nb, int $tagId): array
{
    $u = $nb->uebersicht((array) $nb->tagNachId($tagId));
    return ['frei' => (int) $u['frei'], 'belegt' => (int) $u['belegt'], 'sicher' => count(mitPlatz($nb, $tagId, 'sicher'))];
}

test('Tauschen: das Angebot ändert nichts; Annehmen tauscht beide Plätze in einem Schritt, jeder behält seine Art, freie und sichere Plätze bleiben gleich', function (): void {
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    $zahlen = [tauschZahlen($nb, $x), tauschZahlen($nb, $y)];
    gleich(['sicher', 'ohne', 'ohne', 'not'], [tauschStandVon($nb, $x, $a), tauschStandVon($nb, $y, $a), tauschStandVon($nb, $x, $b), tauschStandVon($nb, $y, $b)], 'Vorher');

    $id = $nb->tauschAnbieten($x, $a, $y, $b, $l['jetzt']);
    gleich(['sicher', 'ohne', 'ohne', 'not'], [tauschStandVon($nb, $x, $a), tauschStandVon($nb, $y, $a), tauschStandVon($nb, $x, $b), tauschStandVon($nb, $y, $b)], 'Das Angebot ändert nichts');
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM verlauf WHERE aktion LIKE ?', ['tausch%']), 'Noch kein Schritt im Verlauf');
    gleich([$id], array_map(static fn (array $g): int => (int) $g['id'], $nb->tauschAngebote([$a])), 'A sieht sein Angebot');
    gleich([$id], array_map(static fn (array $g): int => (int) $g['id'], $nb->tauschAngebote([$b])), 'B sieht das Angebot');
    gleich([], $nb->tauschAngebote([$l['rest'][0]]), 'Ein anderes Kind sieht nichts');
    $angebot = $nb->tauschAngebot($id);
    gleich('2026-12-07', (string) $angebot['von_tag']['datum']);
    gleich('2026-12-08', (string) $angebot['an_tag']['datum']);

    $nb->tauschAnnehmen($id, [$b], zeit('2026-12-02 10:00'), '203.0.113.5');
    gleich('abgegeben', tauschStandVon($nb, $x, $a), 'A am Mo');
    gleich('not', tauschStandVon($nb, $y, $a), 'A am Di: der Notplatz von B');
    gleich('sicher', tauschStandVon($nb, $x, $b), 'B am Mo: der sichere Platz von A');
    gleich('abgegeben', tauschStandVon($nb, $y, $b), 'B am Di');
    gleich($zahlen, [tauschZahlen($nb, $x), tauschZahlen($nb, $y)], 'Frei, belegt und sicher an beiden Tagen wie vorher');
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Das Angebot ist weg');
    // Im Verlauf: vier Zeilen hintereinander, alle mit der IP des Annehmens, von Eltern.
    $zeilen = (function (): array {
        return $this->db->query("SELECT tag_id, kind_id, aktion, wer, ip FROM verlauf WHERE aktion LIKE 'tausch%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    })->call($nb);
    gleich([
        ['tag_id' => $x, 'kind_id' => $a, 'aktion' => 'tausch:1', 'wer' => 'eltern', 'ip' => '203.0.113.5'],
        ['tag_id' => $x, 'kind_id' => $b, 'aktion' => 'tausch:2', 'wer' => 'eltern', 'ip' => '203.0.113.5'],
        ['tag_id' => $y, 'kind_id' => $b, 'aktion' => 'tausch:3', 'wer' => 'eltern', 'ip' => '203.0.113.5'],
        ['tag_id' => $y, 'kind_id' => $a, 'aktion' => 'tausch:4', 'wer' => 'eltern', 'ip' => '203.0.113.5'],
    ], array_map(static function (array $z): array {
        return ['tag_id' => (int) $z['tag_id'], 'kind_id' => (int) $z['kind_id'], 'aktion' => (string) $z['aktion'], 'wer' => (string) $z['wer'], 'ip' => (string) $z['ip']];
    }, $zeilen));
});

test('Ablehnen und Zurückziehen löschen das Angebot; annehmen, ablehnen und zurückziehen nur mit dem richtigen Kind der Auswahl', function (): void {
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    $c = $l['rest'][0];
    $id = $nb->tauschAnbieten($x, $a, $y, $b, $l['jetzt']);
    tauschHat(Notbetreuung::ANGEBOT_WEG, wirft(fn () => $nb->tauschAnnehmen($id, [$a], $l['jetzt']), 'A nimmt sein eigenes Angebot an'));
    tauschHat(Notbetreuung::ANGEBOT_WEG, wirft(fn () => $nb->tauschAnnehmen($id, [$c], $l['jetzt']), 'Ein anderes Kind nimmt an'));
    tauschHat(Notbetreuung::ANGEBOT_WEG, wirft(fn () => $nb->tauschAnnehmen($id, [], $l['jetzt']), 'Ohne Auswahl'));
    tauschHat(Notbetreuung::ANGEBOT_WEG, wirft(fn () => $nb->tauschAblehnen($id, [$a, $c]), 'A lehnt ab'));
    tauschHat(Notbetreuung::ANGEBOT_WEG, wirft(fn () => $nb->tauschZurueckziehen($id, [$b]), 'B zieht zurück'));
    gleich('sicher', tauschStandVon($nb, $x, $a), 'Nichts getauscht');
    gleich('ohne', tauschStandVon($nb, $x, $b));
    wahr($nb->tauschAngebot($id) !== null, 'Das Angebot steht noch');

    $nb->tauschAblehnen($id, [$c, $b]);
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Abgelehnt: weg');
    tauschHat(Notbetreuung::ANGEBOT_WEG, wirft(fn () => $nb->tauschAnnehmen($id, [$b], $l['jetzt'])), 'Ein abgelehntes Angebot lässt sich nicht annehmen');

    $id = $nb->tauschAnbieten($x, $a, $y, $b, $l['jetzt']);
    $nb->tauschZurueckziehen($id, [$a]);
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Zurückgezogen: weg');
    tauschHat(Notbetreuung::ANGEBOT_WEG, wirft(fn () => $nb->tauschAnnehmen($id, [$b], $l['jetzt'])));
    gleich('sicher', tauschStandVon($nb, $x, $a), 'Nichts getauscht');
    gleich('not', tauschStandVon($nb, $y, $b));
});

test('Verfallen: abgeben (auch wieder genommen), weitergeben, streichen, abwesend, sperren; Annehmen löscht es mit klarem Satz, schliessen() räumt auf', function (): void {
    // A gibt am Mo ab und nimmt den Platz wieder: das Angebot gilt trotzdem nicht mehr.
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    $id = $nb->tauschAnbieten($x, $a, $y, $b, $l['jetzt']);
    $nb->schritt($x, $a, 'abgabe', 'eltern', $l['jetzt']);
    gleich([], $nb->tauschAngebote([$a, $b]), 'Nach dem Abgeben nicht mehr zu sehen');
    $nb->schritt($x, $a, 'notplatz', 'eltern', $l['jetzt']);
    gleich('sicher', tauschStandVon($nb, $x, $a), 'Wieder genommen');
    gleich([], $nb->tauschAngebote([$a, $b]), 'Auch nach dem Wieder-Nehmen nicht');
    gleich(null, $nb->tauschAngebot($id));
    $satz = wirft(fn () => $nb->tauschAnnehmen($id, [$b], $l['jetzt']), 'Annehmen geht nicht');
    tauschHat('Das Angebot gilt nicht mehr und ist gelöscht.', $satz);
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Beim Annehmen gelöscht');
    gleich(['sicher', 'not'], [tauschStandVon($nb, $x, $a), tauschStandVon($nb, $y, $b)], 'Nichts getauscht');

    // schliessen() löscht ein verfallenes Angebot beim nächsten Aufruf, ein gültiges bleibt.
    $id = $nb->tauschAnbieten($x, $a, $y, $b, $l['jetzt']);
    $c = $l['rest'][0];
    $andere = array_values(array_diff($l['sy'], mitPlatz($nb, $x)));
    $d = array_values(array_diff($l['sx'], [$a], mitPlatz($nb, $y)))[0];
    $gilt = $nb->tauschAnbieten($x, $d, $y, $andere[0], $l['jetzt']);
    $nb->schritt($y, $b, 'abgabe', 'eltern', $l['jetzt']);
    gleich(2, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Vor dem Aufräumen noch da (aber ungültig)');
    $nb->schliessen(zeit('2026-12-02 11:00'), 0);
    gleich([$gilt], array_map('intval', array_column((function (): array {
        return $this->db->query('SELECT id FROM tausch_angebote')->fetchAll(PDO::FETCH_ASSOC);
    })->call($nb), 'id')), 'Nur das gültige bleibt');
    gleich(null, $nb->tauschAngebot($id));

    // B gibt am Di weiter.
    $l = tauschLage();
    $nb = $l['nb'];
    $id = $nb->tauschAnbieten($l['x'], $l['a'], $l['y'], $l['b'], $l['jetzt']);
    $nb->weitergeben($l['y'], $l['b'], $l['rest'][0], 'eltern', $l['jetzt']);
    gleich(null, $nb->tauschAngebot($id), 'Weitergeben');

    // Die Leitung streicht B am Di.
    $l = tauschLage();
    $nb = $l['nb'];
    $id = $nb->tauschAnbieten($l['x'], $l['a'], $l['y'], $l['b'], $l['jetzt']);
    $nb->schritt($l['y'], $l['b'], 'streichen', 'leitung', $l['jetzt']);
    gleich(null, $nb->tauschAngebot($id), 'Gestrichen');

    // A wird am Di als abwesend eingetragen (und B am Mo, wieder ausgetragen: verfällt trotzdem).
    $l = tauschLage();
    $nb = $l['nb'];
    $id = $nb->tauschAnbieten($l['x'], $l['a'], $l['y'], $l['b'], $l['jetzt']);
    $nb->abwesenheitAnlegen($l['a'], '2026-12-08', '2026-12-08');
    gleich(null, $nb->tauschAngebot($id), 'Abwesend am anderen Tag');
    $l = tauschLage();
    $nb = $l['nb'];
    $id = $nb->tauschAnbieten($l['x'], $l['a'], $l['y'], $l['b'], $l['jetzt']);
    $nb->abwesenheitSetzen($l['a'], '2026-12-07', '2026-12-07', 'abwesend');
    gleich(null, $nb->tauschAngebot($id), 'Abwesend am eigenen Tag');

    // Die Leitung sperrt den Di: das Angebot ist sofort weg und kommt mit dem Wieder-Öffnen nicht zurück.
    $l = tauschLage();
    $nb = $l['nb'];
    $id = $nb->tauschAnbieten($l['x'], $l['a'], $l['y'], $l['b'], $l['jetzt']);
    $nb->sperren($l['y'], $l['jetzt']);
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Gesperrt: weg');
    $nb->wiederOeffnen($l['y'], $l['jetzt']);
    gleich(null, $nb->tauschAngebot($id), 'Nach dem Wieder-Öffnen nicht zurück');
    tauschHat(Notbetreuung::ANGEBOT_WEG, wirft(fn () => $nb->tauschAnnehmen($id, [$l['b']], $l['jetzt'])));

    // Am Abend schließt der Mo: das Angebot ist weg.
    $l = tauschLage();
    $nb = $l['nb'];
    $nb->tauschAnbieten($l['x'], $l['a'], $l['y'], $l['b'], $l['jetzt']);
    $nb->schliessen(zeit('2026-12-07 18:30'), 0);
    gleich('geschlossen', (string) $nb->tagNachId($l['x'])['status']);
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Geschlossen: weg');
});

test('Anbieten: je Kind und Tag ein offenes Angebot; nur im selben Bereich, an zwei offenen Tagen, mit passenden Plätzen', function (): void {
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b, $j] = [$l['x'], $l['y'], $l['a'], $l['b'], $l['jetzt']];
    $andere = array_values(array_diff($l['sy'], mitPlatz($nb, $x)));
    $nb->tauschAnbieten($x, $a, $y, $b, $j);
    tauschHat('schon ein offenes Angebot', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $andere[0], $j), 'Zweites Angebot für A am Mo'));
    // Ein anderes Kind darf B dasselbe anbieten; nimmt B eins an, gilt das andere nicht mehr.
    $d = array_values(array_diff($l['sx'], [$a], mitPlatz($nb, $y)))[0];
    $zweites = $nb->tauschAnbieten($x, $d, $y, $b, $j);
    gleich(2, count($nb->tauschAngebote([$b])), 'B hat zwei Angebote');
    $nb->tauschAnnehmen((int) $nb->tauschAngebote([$b])[0]['id'], [$b], $j);
    gleich(null, $nb->tauschAngebot($zweites), 'Das zweite gilt nach dem Tausch nicht mehr');
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'und ist gelöscht');

    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b, $j] = [$l['x'], $l['y'], $l['a'], $l['b'], $l['jetzt']];
    $c = $l['rest'][0];
    $ue3 = $nb->ausloesen('2026-12-08', 'UE3', 2, $j);
    $fuchs = mitPlatz($nb, $ue3, 'sicher')[0];
    tauschHat('zwei Tagen', wirft(fn () => $nb->tauschAnbieten($x, $a, $x, $b, $j), 'Derselbe Tag'));
    tauschHat('selben Bereich', wirft(fn () => $nb->tauschAnbieten($x, $a, $ue3, $fuchs, $j), 'Ü3-Tag'));
    tauschHat('selben Bereich', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $fuchs, $j), 'Kind aus Ü3'));
    tauschHat('keinen Platz, der getauscht werden kann', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $c, $j), 'B ohne Platz am Di'));
    tauschHat('keinen Platz, der getauscht werden kann', wirft(fn () => $nb->tauschAnbieten($x, $c, $y, $b, $j), 'A ohne Platz am Mo'));
    tauschHat('anderes Kind', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $a, $j), 'Mit sich selbst'));
    // Ein Kind mit Plätzen an beiden Tagen (einen zweiten freien Platz in der roten Strecke erst am Vorabend ab 18 Uhr)
    $nb->schritt($y, $a, 'notplatz', 'eltern', zeit('2026-12-07 18:00'));
    tauschHat('schon einen Platz', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $b, $j), 'A hat am Di schon einen Platz'));
    $nb->schritt($y, $a, 'abgabe', 'eltern', $j);
    // B am Mo gestrichen, abwesend
    $nb->schritt($x, $b, 'notplatz', 'leitung', $j);
    $nb->schritt($x, $b, 'streichen', 'leitung', $j);
    tauschHat('gestrichen', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $b, $j), 'B am Mo gestrichen'));
    $e = array_values(array_diff($l['sy'], mitPlatz($nb, $x)))[0];
    $nb->abwesenheitAnlegen($e, '2026-12-07', '2026-12-07');
    tauschHat('abwesend', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $e, $j), 'B am Mo abwesend'));
    // Ausgetragen
    $f = array_values(array_diff($l['sy'], mitPlatz($nb, $x), [$e]))[0];
    $kind = (array) $nb->kind($f);
    $nb->kindAendern($f, (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    tauschHat('nicht mehr auf der Liste', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $f, $j), 'B ausgetragen'));
    // Gesperrt
    $g = array_values(array_diff($l['sy'], mitPlatz($nb, $x), [$e, $f]))[0];
    $nb->sperren($y, $j);
    tauschHat('nicht mehr offen', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $g, $j), 'Di gesperrt'));
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Kein Angebot entstanden');
});

test('Zähler: nach einem Tausch +1 für den Tag, an dem das Kind kommt; nach dem Zurücknehmen durch die Leitung wie ohne Tausch', function (): void {
    $mit = tauschLage(11);
    $ohne = tauschLage(11);
    gleich([$mit['a'], $mit['b']], [$ohne['a'], $ohne['b']], 'Beide Datenbanken gleich verteilt');
    $nb = $mit['nb'];
    [$x, $y, $a, $b] = [$mit['x'], $mit['y'], $mit['a'], $mit['b']];
    $vorher = [zaehler($nb, $a), zaehler($nb, $b)];
    $id = $nb->tauschAnbieten($x, $a, $y, $b, $mit['jetzt']);
    $nb->tauschAnnehmen($id, [$b], $mit['jetzt']);
    foreach ([$mit['nb'], $ohne['nb']] as $app) {
        $app->schliessen(zeit('2026-12-08 18:30'), 0);
    }
    gleich('geschlossen', (string) $nb->tagNachId($y)['status']);
    gleich([$vorher[0] + 1, $vorher[1] + 1], [zaehler($nb, $a), zaehler($nb, $b)], 'Jedes Kind +1');
    gleich('2026-12-08', (string) $nb->kind($a)['letzter_platz'], 'A kam am Di');
    gleich('2026-12-07', (string) $nb->kind($b)['letzter_platz'], 'B kam am Mo');
    $alle = static function (Notbetreuung $app): array {
        $stand = [];
        foreach ($app->kinder(null, false) as $kind) {
            $stand[(int) $kind['id']] = [(float) $kind['zaehler'], (string) $kind['letzter_platz']];
        }
        return $stand;
    };
    $nachTausch = $alle($nb);
    $ohneTausch = $alle($ohne['nb']);
    foreach ($ohneTausch as $kindId => $wert) {
        if ($kindId !== $a && $kindId !== $b) {
            gleich($wert, $nachTausch[$kindId], 'Andere Kinder unverändert');
        }
    }
    gleich($ohneTausch[$a][0], $nachTausch[$a][0], 'Zähler von A wie ohne Tausch');
    gleich($ohneTausch[$b][0], $nachTausch[$b][0], 'Zähler von B wie ohne Tausch');

    // Die Leitung nimmt den Tausch an den geschlossenen Tagen zurück: alles wie ohne Tausch, auch der letzte Platz.
    $zeile = array_values(array_filter($nb->verlauf($y), static fn (array $e): bool => isset($e['tausch'])))[0];
    $nb->zurueck((int) $zeile['id'], 'leitung', [], zeit('2026-12-09 08:00'));
    gleich($ohneTausch, $alle($nb), 'Zähler und letzter Platz aller Kinder wie ohne Tausch');
    gleich(['sicher', 'ohne', 'ohne', 'not'], [tauschStandVon($nb, $x, $a), tauschStandVon($nb, $y, $a), tauschStandVon($nb, $x, $b), tauschStandVon($nb, $y, $b)], 'Plätze wie vorher');
    gleich([tauschZahlen($ohne['nb'], $x), tauschZahlen($ohne['nb'], $y)], [tauschZahlen($nb, $x), tauschZahlen($nb, $y)], 'Freie Plätze wie ohne Tausch');
});

test('Verlauf: an beiden Tagen „Platz getauscht“; Eltern nehmen nicht zurück, die Leitung nur als Ganzes und nur, wenn nichts Neueres kam', function (): void {
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b, $j] = [$l['x'], $l['y'], $l['a'], $l['b'], $l['jetzt']];
    $id = $nb->tauschAnbieten($x, $a, $y, $b, $j);
    $nb->tauschAnnehmen($id, [$b], $j, '203.0.113.5');
    $eintrag = static function (Notbetreuung $nb, int $tagId): array {
        $tausch = array_values(array_filter($nb->verlauf($tagId), static fn (array $e): bool => isset($e['tausch'])));
        gleich(1, count($tausch), 'Ein Eintrag „getauscht“ je Tag');
        return $tausch[0];
    };
    $amX = $eintrag($nb, $x);
    $amY = $eintrag($nb, $y);
    gleich([$a, $b, '2026-12-08'], [(int) $amX['kind_id'], (int) $nb->kindFinden((string) $amX['tausch']['an_name'], (int) $nb->kind($b)['gruppe_id'])['id'], (string) $amX['tausch']['datum']], 'Mo: A gibt an B, bekommt den Di');
    gleich([$b, '2026-12-07'], [(int) $amY['kind_id'], (string) $amY['tausch']['datum']], 'Di: B gibt an A, bekommt den Mo');
    wahr($amX['neuester'] && $amY['neuester'], 'Beide lassen sich zurücknehmen');
    gleich(2, count(array_filter(array_merge($nb->verlauf($x), $nb->verlauf($y)), static fn (array $e): bool => ($e['teil'] ?? false) === true)), 'Die zweiten Zeilen sind Teile');

    $ansicht = new Ansicht($nb, $j, str_repeat('a', 64));
    foreach (['2026-12-07' => [$a, $b, 'Di, 08.12.'], '2026-12-08' => [$b, $a, 'Mo, 07.12.']] as $datum => [$gibt, $nimmt, $anderer]) {
        $seite = $ansicht->adminTag($datum, '2026-12-02', null);
        tauschHat('Platz getauscht: <strong>' . e(nb_kindname((array) $nb->kind($gibt))) . '</strong>', $seite, $datum);
        tauschHat('gibt den Platz an <strong>' . e(nb_kindname((array) $nb->kind($nimmt))) . '</strong>', $seite, $datum);
        tauschHat('und bekommt dafür dessen Platz am ' . $anderer, $seite, $datum);
        tauschHat('IP 203.0.113.5', $seite, $datum);
        tauschHat('name="verlauf_id" value="' . (int) ($datum === '2026-12-07' ? $amX : $amY)['id'] . '"', $seite, 'Rückgängig');
    }

    // Eltern nehmen einen Tausch nicht zurück, auch nicht mit beiden Kindern in der Auswahl.
    foreach ([$amX, $amY] as $e) {
        tauschHat('nur die Leitung', wirft(fn () => $nb->zurueck((int) $e['id'], 'eltern', [$a, $b], $j)));
    }

    // B gibt den Mo ab: ein neuerer Schritt; die Leitung nimmt den Tausch erst danach zurück.
    $nb->schritt($x, $b, 'abgabe', 'eltern', $j);
    wahr(!$eintrag($nb, $y)['neuester'], 'Am Di nicht mehr zurückzunehmen');
    tauschHat('neueren Schritt', wirft(fn () => $nb->zurueck((int) $amY['id'], 'leitung', [], $j)));
    $abgabe = $nb->verlauf($x)[0];
    gleich('abgabe', (string) $abgabe['aktion']);
    $nb->zurueck((int) $abgabe['id'], 'leitung', [], $j);
    $nb->zurueck((int) $amY['id'], 'leitung', [], $j);
    gleich(['sicher', 'ohne', 'ohne', 'not'], [tauschStandVon($nb, $x, $a), tauschStandVon($nb, $y, $a), tauschStandVon($nb, $x, $b), tauschStandVon($nb, $y, $b)], 'An beiden Tagen wie vorher');
    gleich(4, tauschAnzahl($nb, "SELECT COUNT(*) FROM verlauf WHERE aktion LIKE 'tausch%' AND zurueck = 1 AND zurueck_wer = 'leitung'"), 'Alle vier Zeilen zurückgenommen');
    tauschHat('schon zurückgenommen', wirft(fn () => $nb->zurueck((int) $amX['id'], 'leitung', [], $j)));
});

test('Keine Lücke: nach dem Tausch kein „Platz doch wieder nehmen“; ein freier Platz danach ist ein Notplatz, die sicheren bleiben gleich', function (): void {
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b, $j] = [$l['x'], $l['y'], $l['a'], $l['b'], $l['jetzt']];
    $id = $nb->tauschAnbieten($x, $a, $y, $b, $j);
    $nb->tauschAnnehmen($id, [$b], $j);
    wahr(!$nb->darfWiederNehmen((array) $nb->tagNachId($x), $a), 'A darf den getauschten Platz nicht direkt wieder nehmen');
    $sicher = count(mitPlatz($nb, $x, 'sicher'));
    // Am Mo ist noch ein Notplatz frei: A nimmt ihn wie alle anderen, als Notplatz
    // (A hat am Di einen Platz: einen weiteren freien in der roten Strecke erst am Vorabend ab 18 Uhr).
    $nb->schritt($x, $a, 'notplatz', 'eltern', zeit('2026-12-06 18:00'));
    gleich('not', tauschStandVon($nb, $x, $a), 'Ein Notplatz, kein sicherer');
    gleich($sicher, count(mitPlatz($nb, $x, 'sicher')), 'Sichere Plätze am Mo unverändert');
    // Die Eltern nehmen den eigenen Schritt (Notplatz) zurück, nicht den Tausch darunter.
    $nb->zurueck((int) $nb->verlauf($x)[0]['id'], 'eltern', [$a], $j);
    gleich('abgegeben', tauschStandVon($nb, $x, $a));
    $tausch = array_values(array_filter($nb->verlauf($x), static fn (array $e): bool => (string) $e['aktion'] === 'tausch:1'))[0];
    wahr($tausch['neuester'], 'Der Tausch ist wieder der neueste Schritt');
    tauschHat('nur die Leitung', wirft(fn () => $nb->zurueck((int) $tausch['id'], 'eltern', [$a], $j)));
});

test('Löschen: ein Tag und ein Kind nehmen ihre Angebote mit, in derselben Transaktion', function (): void {
    $l = tauschLage();
    $nb = $l['nb'];
    $nb->tauschAnbieten($l['x'], $l['a'], $l['y'], $l['b'], $l['jetzt']);
    $nb->tagLoeschen($l['y']);
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Rot aufgehoben: das Angebot ist weg');

    // Ein Kind, das die Leitung ganz löscht: auch ein (altes) Angebot mit ihm ist weg.
    $l = tauschLage();
    $nb = $l['nb'];
    $c = $l['rest'][0];
    $kind = (array) $nb->kind($c);
    $nb->kindAendern($c, (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    sqlTun($nb, "INSERT INTO tausch_angebote (von_tag_id, von_kind_id, an_tag_id, an_kind_id, stand, zeit) VALUES (?, ?, ?, ?, 'alt', '2026-12-02 09:00:00')", [$l['y'], $l['b'], $l['x'], $c]);
    $nb->kindLoeschen($c);
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Kind gelöscht: das Angebot ist weg');
    gleich(null, $nb->kind($c));
});

test('Datenbank: ein Stand 5 bekommt die Tabelle für die Angebote dazu, sonst ändert sich nichts; ein zweiter Aufruf ändert nichts', function (): void {
    $db = nb_db_oeffnen(':memory:');
    $aufbau = static function () use ($db): array {
        return $db->query("SELECT type, name, sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY type, name")->fetchAll(PDO::FETCH_ASSOC);
    };
    $neu = $aufbau();
    // So sieht eine Datei im Stand 5 aus: ohne die neue Tabelle.
    $db->exec('DROP TABLE tausch_angebote');
    $db->exec('PRAGMA user_version = 5');
    $stand5 = $aufbau();
    gleich(1, count($neu) - count($stand5), 'Stand 5 hat genau eine Tabelle weniger');
    $nb = new Notbetreuung($db);
    beispielKinder($nb, 2, 2, 2);
    $tag = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-02 09:00'));
    $plaetze = $db->query('SELECT * FROM plaetze ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);

    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    gleich($neu, $aufbau(), 'Danach wie eine neue Datei');
    $alt = array_filter($aufbau(), static fn (array $z): bool => $z['name'] !== 'tausch_angebote');
    gleich($stand5, array_values($alt), 'Alle bisherigen Tabellen unverändert');
    gleich($plaetze, $db->query('SELECT * FROM plaetze ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), 'Die Daten bleiben');
    wahr($nb->tagNachId($tag) !== null);
    nb_schema($db);
    gleich($neu, $aufbau(), 'Ein zweiter Aufruf ändert nichts');
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
});

test('Fragen und Antworten: „Kann ich tauschen?“ passt zu den Regeln, ohne „sicherer Platz“ und „Notplatz“', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 2, 2);
    $ansicht = new Ansicht($nb, zeit('2026-12-02 09:00'), str_repeat('a', 64));
    $html = $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    tauschHat('<summary>Kann ich tauschen?</summary>', $html);
    $start = (int) strpos($html, '<summary>Kann ich tauschen?</summary>');
    $antwort = substr($html, $start, (int) strpos($html, '</details>', $start) - $start);
    foreach (['mehreren Tagen Rot', 'beide Tage noch offen', '„Platz tauschen …“', 'im selben Bereich sein (U3 oder Ü3)', 'an deinem Tag keinen Platz',
        'noch ändert sich nichts', 'nehmen es an oder lehnen es ab', 'sagt ihnen nicht Bescheid', 'in einem Schritt', 'Zahl der freien Plätze gleich',
        '+1 für den Tag, an dem es kommt', 'zurückziehen', 'gilt das Angebot nicht mehr', 'höchstens ein offenes Angebot', 'nur die Leitung',
        'wählst du einen anderen Tag und ein Kind'] as $teil) {
        tauschHat($teil, $antwort);
    }
    tauschHatNicht('sicher', $antwort);
    tauschHatNicht('Notplatz', $antwort);
    $nb->setzeNamenVerstecken(true);
    tauschHat('tippst Vornamen und Gruppe des Kindes ein', $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], [], null));
});

// ------------------------------------------------------------- Seiten

/**
 * Ü3 an zwei Tagen ab übermorgen rot, je 4 Plätze (alle sicher, keiner frei).
 * A hat am ersten Tag einen Platz und am zweiten keinen, B umgekehrt.
 *
 * @return array<string,mixed>
 */
function tauschSeiten(string $cgi, bool $versteckt = false): array
{
    $app = new SeitenApp($cgi);
    $x = seitenDatum();
    $y = nb_tag_weiter($x, 1);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    foreach ([$x, $y] as $datum) {
        $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '4']);
    }
    if ($versteckt) {
        $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
    }
    $nb = $app->nb();
    $tx = (int) $nb->tag($x, 'UE3')['id'];
    $ty = (int) $nb->tag($y, 'UE3')['id'];
    $a = array_values(array_diff(mitPlatz($nb, $tx), mitPlatz($nb, $ty)))[0];
    $b = array_values(array_diff(mitPlatz($nb, $ty), mitPlatz($nb, $tx)))[0];
    $c = array_values(array_diff(mitPlatz($nb, $tx, 'ohne'), mitPlatz($nb, $ty)))[0];
    return ['app' => $app, 'x' => $x, 'y' => $y, 'tx' => $tx, 'ty' => $ty, 'a' => $a, 'b' => $b, 'c' => $c];
}

/** Die versteckten Felder des Formulars „Ja, …“ der Rückfrage. */
function tauschJaFelder(string $text): array
{
    $start = strpos($text, 'class="bestaetigen eltern-frage"');
    wahr($start !== false, 'Rückfrage auf der Seite');
    $form = substr($text, (int) $start, (int) strpos($text, '</form>', (int) $start) - (int) $start);
    preg_match_all('~<input type="hidden" name="([^"]+)" value="([^"]*)">~', $form, $m, PREG_SET_ORDER);
    $felder = [];
    foreach ($m as $treffer) {
        $felder[$treffer[1]] = html_entity_decode($treffer[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return $felder;
}

/** „Mein Kind“ aus der Eltern-Seite. */
function tauschMein(string $text): string
{
    $start = (int) strpos($text, '<section class="karte mein">');
    return substr($text, $start, (int) strpos($text, '<div class="listen">') - $start);
}

test('Seiten: Anbieten mit Rückfrage, das andere Gerät sieht es an beiden Tagen und nimmt mit Rückfrage an; fremde Geräte und Anfragen ohne Schutz ändern nichts', function (): void {
    $cgi = tauschCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $s = tauschSeiten($cgi);
    $app = $s['app'];
    [$x, $y, $tx, $ty, $a, $b, $c] = [$s['x'], $s['y'], $s['tx'], $s['ty'], $s['a'], $s['b'], $s['c']];
    $nb = $app->nb();
    $nameA = nb_kindname((array) $nb->kind($a));
    $nameB = nb_kindname((array) $nb->kind($b));
    $app->schicken('a', '/?tag=' . $x, ['aktion' => 'wahl', 'datum' => $x, 'kinder' => [(string) $a]]);
    $app->schicken('b', '/?tag=' . $y, ['aktion' => 'wahl', 'datum' => $y, 'kinder' => [(string) $b]]);
    $app->schicken('c', '/?tag=' . $x, ['aktion' => 'wahl', 'datum' => $x, 'kinder' => [(string) $c]]);

    $mein = tauschMein($app->anfrage('a', 'GET', '/?tag=' . $x)['text']);
    tauschHat('<summary>Platz tauschen …</summary>', $mein);
    tauschHat('<option value="' . $ty . '-' . $b . '">', $mein, 'B am zweiten Tag steht zur Wahl');
    tauschHatNicht('value="' . $ty . '-' . $c . '"', $mein, 'C hat am zweiten Tag keinen Platz');
    tauschHatNicht('Platz tauschen', tauschMein($app->anfrage('c', 'GET', '/?tag=' . $x)['text']), 'Ohne Platz kein Tauschen');

    // Erster Klick: die Rückfrage, nichts gespeichert.
    $felder = ['aktion' => 'tausch_anbieten', 'datum' => $x, 'tag_id' => (string) $tx, 'kind_id' => (string) $a, 'ziel' => $ty . '-' . $b];
    $antwort = $app->anfrage('a', 'POST', '/', $felder + ['schutz' => $app->schutz('a', '/?tag=' . $x)]);
    gleich(200, $antwort['status'], 'Erst die Rückfrage');
    tauschHat('<h1>Tausch anbieten?</h1>', $antwort['text']);
    tauschHat('Du bietest den Platz von ' . e($nameA), $antwort['text']);
    tauschHat('gegen den Platz von ' . e($nameB), $antwort['text']);
    tauschHat('Noch ändert sich nichts', $antwort['text']);
    tauschHat('>Ja, Tausch anbieten</button>', $antwort['text']);
    gleich(0, tauschAnzahl($app->nb(), 'SELECT COUNT(*) FROM tausch_angebote'), 'Erster Klick: kein Angebot');
    $ja = tauschJaFelder($antwort['text']);
    gleich('ja', $ja['bestaetigung'] ?? '');
    gleich($ty . '-' . $b, $ja['ziel'] ?? '', 'Die Wahl geht unverändert mit');

    // Ohne Formular-Schutz: nichts.
    $antwort = $app->anfrage('a', 'POST', '/', array_merge($ja, ['schutz' => str_repeat('0', 64)]));
    tauschHat('Das Formular war abgelaufen', $app->anfrage('a', 'GET', $antwort['ziel'])['text']);
    gleich(0, tauschAnzahl($app->nb(), 'SELECT COUNT(*) FROM tausch_angebote'), 'Ohne Schutz kein Angebot');
    // Ein Gerät, das A nicht ausgewählt hat: nichts.
    $seite = $app->schicken('c', '/?tag=' . $x, $ja);
    tauschHat('Du kannst nur die Kinder ändern, die du ausgewählt hast', $seite['text']);
    gleich(0, tauschAnzahl($app->nb(), 'SELECT COUNT(*) FROM tausch_angebote'));

    $seite = $app->schicken('a', '/?tag=' . $x, $ja);
    tauschHat('Dein Angebot an ' . e($nameB) . ' steht', $seite['text']);
    tauschHat('Dein Angebot zum Tauschen', tauschMein($seite['text']));
    tauschHatNicht('<summary>Platz tauschen …</summary>', tauschMein($seite['text']), 'Ein Angebot je Kind und Tag: kein zweites Formular');
    $id = (int) $app->nb()->tauschAngebote([$a])[0]['id'];

    // B sieht das Angebot an beiden Tagen.
    foreach ([$x, $y] as $datum) {
        $mein = tauschMein($app->anfrage('b', 'GET', '/?tag=' . $datum)['text']);
        tauschHat('Tausch angeboten:</strong> ' . e($nameA), $mein, $datum);
        tauschHat('>Tausch annehmen</button>', $mein, $datum);
        tauschHat('>Ablehnen</button>', $mein, $datum);
    }
    tauschHatNicht('Tausch angeboten', $app->anfrage('c', 'GET', '/?tag=' . $x)['text'], 'C sieht nichts');

    // C versucht anzunehmen: mit dem Kind B (nicht ausgewählt), mit dem eigenen Kind, auch mit dem Ja-Feld.
    $seite = $app->schicken('c', '/?tag=' . $x, ['aktion' => 'tausch_annehmen', 'datum' => $x, 'angebot_id' => (string) $id, 'kind_id' => (string) $b, 'bestaetigung' => 'ja']);
    tauschHat('Du kannst nur die Kinder ändern, die du ausgewählt hast', $seite['text']);
    $seite = $app->schicken('c', '/?tag=' . $x, ['aktion' => 'tausch_annehmen', 'datum' => $x, 'angebot_id' => (string) $id, 'kind_id' => (string) $c]);
    tauschHat(Notbetreuung::ANGEBOT_WEG, $seite['text']);
    $seite = $app->schicken('c', '/?tag=' . $x, ['aktion' => 'tausch_annehmen', 'datum' => $x, 'angebot_id' => (string) $id, 'kind_id' => (string) $c, 'bestaetigung' => 'ja']);
    tauschHat(Notbetreuung::ANGEBOT_WEG, $seite['text']);
    $seite = $app->schicken('c', '/?tag=' . $x, ['aktion' => 'tausch_ablehnen', 'datum' => $x, 'angebot_id' => (string) $id]);
    tauschHat(Notbetreuung::ANGEBOT_WEG, $seite['text']);
    $seite = $app->schicken('b', '/?tag=' . $x, ['aktion' => 'tausch_zurueckziehen', 'datum' => $x, 'angebot_id' => (string) $id]);
    tauschHat(Notbetreuung::ANGEBOT_WEG, $seite['text']);
    gleich(1, tauschAnzahl($app->nb(), 'SELECT COUNT(*) FROM tausch_angebote'), 'Das Angebot steht noch');
    gleich('ohne', tauschStandVon($app->nb(), $tx, $b), 'Nichts getauscht');

    // B nimmt an: erst die Rückfrage, dann tauschen.
    $antwort = $app->anfrage('b', 'POST', '/', ['aktion' => 'tausch_annehmen', 'datum' => $x, 'angebot_id' => (string) $id, 'kind_id' => (string) $b,
        'schutz' => $app->schutz('b', '/?tag=' . $x)]);
    gleich(200, $antwort['status']);
    tauschHat('<h1>Tausch annehmen?</h1>', $antwort['text']);
    tauschHat('Du tauschst den Platz von ' . e($nameB), $antwort['text']);
    tauschHat('gegen den Platz von ' . e($nameA), $antwort['text']);
    tauschHat('href="/?tag=' . $x . '">Abbrechen</a>', $antwort['text'], 'Abbrechen führt zum Tag, von dem der Klick kam');
    gleich('ohne', tauschStandVon($app->nb(), $tx, $b), 'Erster Klick: nichts getauscht');
    $ja = tauschJaFelder($antwort['text']);
    $seite = $app->schicken('b', '/?tag=' . $x, $ja);
    tauschHat('Die Plätze sind getauscht', $seite['text']);
    $nb = $app->nb();
    gleich(['abgegeben', 'sicher', 'sicher', 'abgegeben'], [tauschStandVon($nb, $tx, $a), tauschStandVon($nb, $ty, $a), tauschStandVon($nb, $tx, $b), tauschStandVon($nb, $ty, $b)]);
    gleich([0, 0], [$nb->frei((array) $nb->tagNachId($tx)), $nb->frei((array) $nb->tagNachId($ty))], 'Kein Platz frei geworden');
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'));
    tauschHat('IP 203.0.113.7', $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $x)['text'], 'Die Leitung sieht den Tausch mit IP');

    // Auf der Eltern-Seite nie „sicherer Platz“ oder „Notplatz“.
    foreach (['a', 'b'] as $geraet) {
        foreach ([$x, $y] as $datum) {
            $text = $app->anfrage($geraet, 'GET', '/?tag=' . $datum)['text'];
            tauschHatNicht('sicherer Platz', $text);
            tauschHatNicht('Notplatz', $text);
        }
    }
});

test('Seiten: Namen versteckt: Tag aus der Auswahl, Vorname und Gruppe eintippen, keine Nummer, keine Liste anderer Kinder', function (): void {
    $cgi = tauschCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $s = tauschSeiten($cgi, true);
    $app = $s['app'];
    [$x, $tx, $ty, $a, $b] = [$s['x'], $s['tx'], $s['ty'], $s['a'], $s['b']];
    $nb = $app->nb();
    $kindA = (array) $nb->kind($a);
    $kindB = (array) $nb->kind($b);
    $app->schicken('a', '/?tag=' . $x, ['aktion' => 'finden', 'datum' => $x, 'vorname' => (string) $kindA['vorname'], 'gruppe_id' => (string) $kindA['gruppe_id']]);
    $mein = tauschMein($app->anfrage('a', 'GET', '/?tag=' . $x)['text']);
    tauschHat('<summary>Platz tauschen …</summary>', $mein);
    tauschHat('name="an_tag_id"', $mein);
    tauschHat('<option value="' . $ty . '">', $mein, 'Der andere Tag');
    tauschHatNicht('name="ziel"', $mein, 'Keine Liste aus Tag und Kind');
    tauschHatNicht((string) $kindB['vorname'], $mein, 'Kein fremder Name');

    // Eine Nummer nimmt der Server nicht an.
    $seite = $app->schicken('a', '/?tag=' . $x, ['aktion' => 'tausch_anbieten', 'bestaetigung' => 'ja', 'datum' => $x, 'tag_id' => (string) $tx, 'kind_id' => (string) $a, 'ziel' => $ty . '-' . $b]);
    tauschHat('Wähl bitte den Tag aus', $seite['text']);
    gleich(0, tauschAnzahl($app->nb(), 'SELECT COUNT(*) FROM tausch_angebote'));

    $felder = ['aktion' => 'tausch_anbieten', 'datum' => $x, 'tag_id' => (string) $tx, 'kind_id' => (string) $a, 'an_tag_id' => (string) $ty,
        'an_vorname' => ' ' . strtoupper((string) $kindB['vorname']) . ' ', 'an_gruppe_id' => (string) $kindB['gruppe_id']];
    $antwort = $app->anfrage('a', 'POST', '/', $felder + ['schutz' => $app->schutz('a', '/?tag=' . $x)]);
    tauschHat('<h1>Tausch anbieten?</h1>', $antwort['text']);
    tauschHat('„' . e(strtoupper((string) $kindB['vorname'])) . '“ aus der Gruppe', $antwort['text'], 'Wie eingegeben');
    $seite = $app->schicken('a', '/?tag=' . $x, tauschJaFelder($antwort['text']));
    tauschHat('Dein Angebot an', $seite['text']);
    gleich(1, count($app->nb()->tauschAngebote([$b])), 'Das Angebot steht');
});

// ------------------------------------------- Rot aufheben nach einem Tausch

/** Die Lage nach einem angenommenen Tausch: A hat jetzt Di (Notplatz), B hat Mo (sicher). @return array<string,mixed> */
function tauschGetauscht(): array
{
    $l = tauschLage();
    $id = $l['nb']->tauschAnbieten($l['x'], $l['a'], $l['y'], $l['b'], $l['jetzt']);
    $l['nb']->tauschAnnehmen($id, [$l['b']], zeit('2026-12-02 10:00'));
    gleich(['abgegeben', 'not', 'sicher', 'abgegeben'], [tauschStandVon($l['nb'], $l['x'], $l['a']), tauschStandVon($l['nb'], $l['y'], $l['a']),
        tauschStandVon($l['nb'], $l['x'], $l['b']), tauschStandVon($l['nb'], $l['y'], $l['b'])], 'Getauscht');
    return $l;
}

/** Die Zeilen 'tausch:…' eines Tages im Verlauf: Aktion => zurückgenommen. @return array<string,bool> */
function tauschZeilenAm(Notbetreuung $nb, int $tagId): array
{
    $zeilen = [];
    foreach ($nb->verlauf($tagId) as $e) {
        if (Notbetreuung::tauschTeil((string) $e['aktion']) !== null) {
            $zeilen[(string) $e['aktion']] = (int) $e['zurueck'] === 1;
        }
    }
    ksort($zeilen);
    return $zeilen;
}

test('Rot aufheben nach einem Tausch: der andere Tag geht an das Kind zurück, das ihn vor dem Tausch hatte', function (): void {
    $l = tauschGetauscht();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    $vorher = tauschZahlen($nb, $y);
    // Die Leitung hebt Mo auf: B bekommt seinen Notplatz am Di zurück, A hat am Di keinen Platz mehr.
    $nb->tagLoeschen($x, zeit('2026-12-03 08:00'));
    gleich(null, $nb->tagNachId($x));
    gleich('not', tauschStandVon($nb, $y, $b), 'B hat Di wieder');
    gleich('ohne', tauschStandVon($nb, $y, $a), 'A hat Di nicht mehr');
    gleich($vorher, tauschZahlen($nb, $y), 'Freie und sichere Plätze am Di gleich');
    gleich(['tausch:3' => true, 'tausch:4' => true], tauschZeilenAm($nb, $y), 'Die Hälfte am Di gilt als zurückgenommen');
    foreach ($nb->verlauf($y) as $e) {
        if (Notbetreuung::tauschTeil((string) $e['aktion']) !== null) {
            gleich('leitung', (string) $e['zurueck_wer']);
            gleich('2026-12-03 08:00:00', (string) $e['zurueck_zeit']);
        }
    }

    // Umgekehrt: Di aufheben (einzeln), Mo geht an A zurück.
    $l = tauschGetauscht();
    $l['nb']->tagLoeschen($l['y'], zeit('2026-12-03 08:00'));
    gleich('sicher', tauschStandVon($l['nb'], $l['x'], $l['a']), 'A hat Mo wieder, als sicheren Platz');
    gleich('ohne', tauschStandVon($l['nb'], $l['x'], $l['b']), 'B hat Mo nicht mehr');
});

test('Rot aufheben ab diesem Tag nach einem Tausch: ein Tag, der bleibt, wird aufgelöst; zwei, die gehen, ohne Fehler', function (): void {
    $l = tauschGetauscht();
    $ergebnis = $l['nb']->rotAufhebenAb($l['y'], zeit('2026-12-03 08:00'));
    gleich(['2026-12-08'], $ergebnis['aufgehoben']);
    gleich('sicher', tauschStandVon($l['nb'], $l['x'], $l['a']), 'A hat Mo wieder');
    gleich('ohne', tauschStandVon($l['nb'], $l['x'], $l['b']));

    $l = tauschGetauscht();
    $ergebnis = $l['nb']->rotAufhebenAb($l['x'], zeit('2026-12-03 08:00'));
    gleich(['2026-12-07', '2026-12-08'], $ergebnis['aufgehoben'], 'Beide Tage weg');
    gleich(0, tauschAnzahl($l['nb'], 'SELECT COUNT(*) FROM verlauf'), 'Kein Verlauf bleibt übrig');
});

test('Rot aufheben nach einem Tausch: ist der andere Tag gesperrt und gezählt, stimmt die Zählung danach', function (): void {
    $l = tauschGetauscht();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    [$zA, $zB] = [zaehler($nb, $a), zaehler($nb, $b)];
    $nb->sperren($y, zeit('2026-12-02 11:00'));
    gleich([$zA + 1.0, $zB], [zaehler($nb, $a), zaehler($nb, $b)], 'Gesperrt: A zählt für Di');
    $nb->tagLoeschen($x, zeit('2026-12-03 08:00'));
    gleich('not', tauschStandVon($nb, $y, $b));
    gleich('gesperrt', (string) $nb->tagNachId($y)['status'], 'Di bleibt gesperrt');
    gleich([$zA, $zB + 1.0], [zaehler($nb, $a), zaehler($nb, $b)], 'Jetzt zählt B für Di, A nicht mehr');
});

test('Rot aufheben nach einem Tausch: hat sich am anderen Tag danach etwas geändert, bleibt er; die Rückfrage sagt es', function (): void {
    $l = tauschGetauscht();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    $jetzt = zeit('2026-12-02 12:00');
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-07', '2026-12-02', null);
    tauschHat('die anderen Tage bleiben, wie sie sind. Ausnahme: ein Tausch mit Di, 08.12. wird aufgelöst, dort bekommt das Kind den Platz zurück, das ihn vor dem Tausch hatte.', $html, 'Rückfrage am Mo');
    tauschHat('Gesperrte und geschlossene Tage bleiben.</label>', $html, '„ab diesem Tag“ am Mo nimmt auch Di: kein Satz zum Tausch');
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-08', '2026-12-02', null);
    tauschHat('Ausnahme: ein Tausch mit Mo, 07.12. wird aufgelöst', $html, 'Rückfrage am Di');

    // A gibt den Platz am Di ab: danach lässt sich der Tausch dort nicht mehr auflösen.
    $nb->schritt($y, $a, 'abgabe', 'eltern', $jetzt);
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-07', '2026-12-02', null);
    tauschHat('Ein Tausch mit Di, 08.12. lässt sich nicht mehr auflösen, weil sich dort danach etwas geändert hat. Schau dir die Plätze dort bitte an.', $html);
    tauschHatNicht('Ausnahme: ein Tausch', $html);
    $nb->tagLoeschen($x, zeit('2026-12-03 08:00'));
    gleich('abgegeben', tauschStandVon($nb, $y, $a), 'Di bleibt, wie er ist');
    gleich('abgegeben', tauschStandVon($nb, $y, $b));

    // Ohne Tausch: die Rückfrage wie bisher.
    $l = tauschLage();
    $html = (new Ansicht($l['nb'], $jetzt, str_repeat('a', 64)))->adminTag('2026-12-07', '2026-12-02', null);
    tauschHat('die anderen Tage bleiben, wie sie sind. Der Link', $html);
    tauschHatNicht('Tausch mit', $html);
});

// ------------------------------------------- Meldungen (S3, S7), Hinweis in der Tagesleiste (U4), Rückfrage und Knöpfe (U6)

test('S3: bei versteckten Namen ist die Meldung für das andere Kind immer dieselbe (Platz, Streichung, Abwesenheit bleiben unsichtbar)', function (): void {
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    $c = $l['rest'][0];                                                     // ohne Platz an beiden Tagen
    $d = array_values(array_diff($l['sx'], [$a], mitPlatz($nb, $y)))[0];    // Platz nur am Mo
    $nb->abwesenheitAnlegen($b, '2026-12-07', '2026-12-07');                // B ist am Mo abwesend
    $nb->setzeNamenVerstecken(true);
    $fragen = ['kein Platz am Di (Platz am Mo)' => $d, 'kein Platz an beiden Tagen' => $c, 'abwesend am Mo' => $b];
    $saetze = [];
    foreach ($fragen as $was => $kb) {
        $saetze[$was] = wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $kb, $l['jetzt']), $was);
    }
    foreach ($saetze as $was => $satz) {
        gleich(Notbetreuung::TAUSCH_KIND_GEHT_NICHT, $satz, $was . ': eine Meldung für alle Fälle');
    }
    // Mit Namen sagt die Meldung weiter genau, was nicht geht.
    $nb->setzeNamenVerstecken(false);
    tauschHat('keinen Platz', wirft(fn () => $nb->tauschAnbieten($x, $a, $y, $c, $l['jetzt'])), 'Mit Namen genau');
    // Die Meldung zum eigenen Kind bleibt genau.
    $nb->setzeNamenVerstecken(true);
    $eigen = wirft(fn () => $nb->tauschAnbieten($y, $a, $x, $b, $l['jetzt']), 'A hat am Di keinen Platz');
    tauschHat('keinen Platz', $eigen, 'Eigenes Kind: genau');
});

test('S7: „gibt es nicht“, „nicht deins“ und „schon weg“ sagen dasselbe', function (): void {
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    $id = $nb->tauschAnbieten($x, $a, $y, $b, $l['jetzt']);
    $c = $l['rest'][0];
    $saetze = [
        wirft(fn () => $nb->tauschAnnehmen($id + 100, [$b], $l['jetzt']), 'Annehmen: gibt es nicht'),
        wirft(fn () => $nb->tauschAnnehmen($id, [$c], $l['jetzt']), 'Annehmen: nicht deins'),
        wirft(fn () => $nb->tauschAblehnen($id + 100, [$b]), 'Ablehnen: gibt es nicht'),
        wirft(fn () => $nb->tauschAblehnen($id, [$c]), 'Ablehnen: nicht deins'),
        wirft(fn () => $nb->tauschZurueckziehen($id + 100, [$a]), 'Zurückziehen: gibt es nicht'),
        wirft(fn () => $nb->tauschZurueckziehen($id, [$c]), 'Zurückziehen: nicht deins'),
    ];
    $nb->tauschAblehnen($id, [$b]);
    $saetze[] = wirft(fn () => $nb->tauschAnnehmen($id, [$b], $l['jetzt']), 'Annehmen: schon weg');
    $saetze[] = wirft(fn () => $nb->tauschAblehnen($id, [$b]), 'Ablehnen: schon weg');
    foreach ($saetze as $i => $satz) {
        gleich(Notbetreuung::ANGEBOT_WEG, $satz, 'Satz ' . $i);
    }
});

test('Seiten: Rückfrage beim Ablehnen, Tagesleiste mit Wochentag und Hinweis am Tag mit Tauschangebot, größere Knöpfe', function (): void {
    $cgi = tauschCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $s = tauschSeiten($cgi);
    $app = $s['app'];
    [$x, $y, $tx, $ty, $a, $b] = [$s['x'], $s['y'], $s['tx'], $s['ty'], $s['a'], $s['b']];
    $app->schicken('a', '/?tag=' . $x, ['aktion' => 'wahl', 'datum' => $x, 'kinder' => [(string) $a]]);
    $app->schicken('b', '/?tag=' . $y, ['aktion' => 'wahl', 'datum' => $y, 'kinder' => [(string) $b]]);
    // Ohne Angebot kein Hinweis; die Leiste nennt den Wochentag.
    $text = $app->anfrage('b', 'GET', '/?tag=' . $x)['text'];
    tauschHatNicht('Tauschangebot</span>', $text, 'Noch kein Angebot');
    tauschHat(nb_wochentag_kurz($y) . ' ' . nb_datum_kurz($y), $text, 'Wochentag in der Leiste');
    $app->schicken('a', '/?tag=' . $x, ['aktion' => 'tausch_anbieten', 'bestaetigung' => 'ja', 'datum' => $x, 'tag_id' => (string) $tx, 'kind_id' => (string) $a, 'ziel' => $ty . '-' . $b]);
    $id = (int) $app->nb()->tauschAngebote([$b])[0]['id'];
    foreach (['a', 'b'] as $geraet) {
        $text = $app->anfrage($geraet, 'GET', '/?tag=' . $x)['text'];
        tauschHat('Tauschangebot</span>', $text, 'Hinweis in der Leiste ' . $geraet);
    }

    // Ablehnen: erst die Rückfrage, nichts gelöscht; „Abbrechen“ ändert nichts; erst „Ja“ löscht.
    $antwort = $app->anfrage('b', 'POST', '/', ['aktion' => 'tausch_ablehnen', 'datum' => $x, 'angebot_id' => (string) $id, 'kind_id' => (string) $b,
        'schutz' => $app->schutz('b', '/?tag=' . $x)]);
    tauschHat('<h1>Tausch ablehnen?</h1>', $antwort['text']);
    tauschHat('>Ja, Tausch ablehnen</button>', $antwort['text']);
    tauschHat('href="/?tag=' . $x . '">Abbrechen</a>', $antwort['text']);
    gleich(1, tauschAnzahl($app->nb(), 'SELECT COUNT(*) FROM tausch_angebote'), 'Erster Klick: noch da');
    $seite = $app->schicken('c', '/?tag=' . $x, ['aktion' => 'tausch_ablehnen', 'datum' => $x, 'angebot_id' => (string) $id, 'kind_id' => (string) $b, 'bestaetigung' => 'ja']);
    tauschHat(Notbetreuung::ANGEBOT_WEG, $seite['text'], 'Fremdes Gerät');
    gleich(1, tauschAnzahl($app->nb(), 'SELECT COUNT(*) FROM tausch_angebote'), 'Fremdes Gerät: noch da');
    $seite = $app->schicken('b', '/?tag=' . $x, tauschJaFelder($antwort['text']));
    tauschHat('Das Angebot ist abgelehnt', $seite['text']);
    gleich(0, tauschAnzahl($app->nb(), 'SELECT COUNT(*) FROM tausch_angebote'), 'Nach „Ja“ gelöscht');
    tauschHatNicht('Tauschangebot</span>', $app->anfrage('b', 'GET', '/?tag=' . $x)['text'], 'Hinweis weg');

    // Größere Knöpfe: Mindesthöhe 3 rem, kleine Knöpfe 2,75 rem (Fingerbreite).
    $css = (string) file_get_contents(__DIR__ . '/../public/app.css');
    tauschHat("  min-height: 3rem;\n  padding: 0.6rem 1.1rem;", $css, '.knopf');
    tauschHat('.knopf.klein { min-height: 2.75rem;', $css, '.knopf.klein');
});
