<?php
// Kleine Nachbesserungen nach dem Audit:
//
// - Eltern ändern nur Tage ab heute, auch an einem wieder geöffneten vergangenen Tag
//   (Schritt, Weitergeben, Zurücknehmen, Tausch anbieten und annehmen); die Leitung schon.
// - Ntfy bei einem Zeitraum: die Mitteilung geht am ersten Datum, das noch nicht gemeldet ist.
// - Eine Datenbank aus einem neueren Stand öffnet sich nicht (klare Meldung).
// - Die Tabelle der Fehlversuche hat zwei Indizes, auch in einer älteren Datenbank.
// - Doppelte Namen: dieselbe Vergleichsform wie die Suche der Eltern.
// - Ausgetragene Kinder auf einen Schlag ganz löschen.
// - Durch die Seiten: Einstellungen erst prüfen, dann speichern; ein freier Grund bei
//   der Abwesenheit wird nicht gespeichert; nur ganze Zahlen und gültige Daten beim Auslösen;
//   Hinweis und Sammelknopf für ausgetragene Kinder.
//
// Feste Uhr (zeit()) außer bei den Seiten. Nur erfundene Namen, 2026-12-07 ist ein Montag.

declare(strict_types=1);

function nbsCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_seiten.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
    if (!function_exists('ntfyHilfen')) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_ntfy.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
    if (!function_exists('tauschLage')) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_tauschen.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
    return seitenCgi();
}

function nbsZahl(Notbetreuung $nb, string $sql, array $werte = []): int
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $abfrage = $db->prepare($sql);
    $abfrage->execute($werte);
    return (int) $abfrage->fetchColumn();
}

test('Eltern: an einem vergangenen Tag, der noch offen oder wieder geöffnet ist, keine Schritte; die Leitung schon', function (): void {
    nbsCgi();
    $nb = neueApp();
    $ids = beispielKinder($nb, 4, 4, 4);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-07 07:00'));
    [$k1, $k2] = mitPlatz($nb, $tagId);
    $ohne = array_values(array_diff(array_merge($ids['eulen'], $ids['igel']), mitPlatz($nb, $tagId)));
    // Am Tag selbst: ein Schritt der Eltern, den sie später zurücknehmen wollen.
    $nb->schritt($tagId, $k1, 'abgabe', 'eltern', zeit('2026-12-07 08:00'), '203.0.113.5');
    $verlaufId = (int) $nb->verlauf($tagId)[0]['id'];

    // Am nächsten Morgen, der Tag ist noch offen (nicht geschlossen).
    $morgen = zeit('2026-12-08 07:30');
    foreach ([
        'Platz abgeben' => static function () use ($nb, $tagId, $k2, $morgen): void {
            $nb->schritt($tagId, $k2, 'abgabe', 'eltern', $morgen, '203.0.113.5');
        },
        'Platz nehmen' => static function () use ($nb, $tagId, $ohne, $morgen): void {
            $nb->schritt($tagId, $ohne[0], 'notplatz', 'eltern', $morgen, '203.0.113.5');
        },
        'Weitergeben' => static function () use ($nb, $tagId, $k2, $ohne, $morgen): void {
            $nb->weitergeben($tagId, $k2, $ohne[0], 'eltern', $morgen, '203.0.113.5');
        },
        'Zurücknehmen' => static function () use ($nb, $verlaufId, $k1, $morgen): void {
            $nb->zurueck($verlaufId, 'eltern', [$k1], $morgen, '203.0.113.5');
        },
    ] as $was => $schritt) {
        $text = wirft($schritt, $was);
        gleich('Der 07.12.2026 ist vorbei. Änderungen macht jetzt nur noch die Leitung.', $text, $was);
    }

    // Geschlossen und wieder geöffnet: ebenso.
    $nb->schliessen(zeit('2026-12-08 07:40'));
    gleich('geschlossen', (string) $nb->tagNachId($tagId)['status']);
    $nb->wiederOeffnen($tagId, zeit('2026-12-08 07:45'));
    gleich('offen', (string) $nb->tagNachId($tagId)['status']);
    wirft(static function () use ($nb, $tagId, $k2): void {
        $nb->schritt($tagId, $k2, 'abgabe', 'eltern', zeit('2026-12-08 07:50'), '203.0.113.5');
    }, 'Wieder geöffnet: Eltern nicht');

    // Die Leitung ändert den Tag weiter.
    $nb->schritt($tagId, $k2, 'abgabe', 'leitung', zeit('2026-12-08 07:55'));
    $nb->zurueck($verlaufId, 'leitung', [], zeit('2026-12-08 07:56'));
    wahr(in_array($k1, mitPlatz($nb, $tagId), true), 'Die Leitung nimmt den Schritt der Eltern zurück');
});

test('Eltern: Tausch nur zwischen Tagen ab heute; ein Angebot, dessen Tag vorbei ist, lässt sich nicht annehmen', function (): void {
    nbsCgi();
    $l = tauschLage();
    $nb = $l['nb'];
    [$x, $y, $a, $b] = [$l['x'], $l['y'], $l['a'], $l['b']];
    $id = $nb->tauschAnbieten($x, $a, $y, $b, $l['jetzt']);
    // Am Dienstag ist der Montag vorbei, auch wenn er noch offen ist.
    $text = wirft(static function () use ($nb, $id, $b): void {
        $nb->tauschAnnehmen($id, [$b], zeit('2026-12-08 07:00'), '203.0.113.5');
    }, 'Annehmen');
    tauschHat('Der 07.12.2026 ist vorbei', $text);
    gleich(0, tauschAnzahl($nb, 'SELECT COUNT(*) FROM tausch_angebote'), 'Das Angebot ist gelöscht');
    gleich('sicher', tauschStandVon($nb, $x, $a), 'Nichts getauscht');
    $text = wirft(static function () use ($nb, $x, $a, $y, $b): void {
        $nb->tauschAnbieten($x, $a, $y, $b, zeit('2026-12-08 07:00'));
    }, 'Anbieten');
    tauschHat('Der 07.12.2026 ist vorbei', $text);
});

test('Ntfy beim Zeitraum: war der erste neue Tag schon gemeldet, geht die Mitteilung am ersten noch nicht gemeldeten', function (): void {
    nbsCgi();
    ntfyHilfen();
    $nb = ntfyApp(true, true, $mit);
    $jetzt = zeit('2026-12-02 07:00');
    $nb->ausloesen('2026-12-07', 'U3', 3, $jetzt);
    gleich(1, count($mit->gesendet), 'U3 am Montag gemeldet');
    $ergebnis = $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'UE3', 3, $jetzt->modify('+5 minutes'));
    gleich(['2026-12-07', '2026-12-08', '2026-12-09'], $ergebnis['angelegt']);
    gleich(2, count($mit->gesendet), 'Genau eine weitere Mitteilung');
    gleich('2026-12-08', $ergebnis['ntfy'], 'Für den Dienstag');
    gleich('gesendet', $nb->ntfyStandAm('2026-12-08')['stand'] ?? null);
    gleich(null, $nb->ntfyStandAm('2026-12-09'), 'Der Mittwoch nicht');
    // Alles schon gemeldet: keine weitere.
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-08', 'U3', 3, $jetzt->modify('+10 minutes'));
    gleich(2, count($mit->gesendet), 'Dienstag schon gemeldet');
    // Ein Zeitraum ganz ohne Meldung vorher: am ersten Tag, wie bisher.
    $ergebnis = $nb->zeitraumAusloesen('2026-12-14', '2026-12-16', 'U3', 3, $jetzt->modify('+15 minutes'));
    gleich('2026-12-14', $ergebnis['ntfy']);
    gleich(3, count($mit->gesendet));
    // Ntfy aus: keine, und 'ntfy' bleibt leer.
    $nb->setzeNtfyLeitung(false, Ntfy::TEXT_VORGABE, $jetzt);
    gleich(null, $nb->zeitraumAusloesen('2026-12-21', '2026-12-22', 'U3', 3, $jetzt->modify('+20 minutes'))['ntfy']);
    gleich(3, count($mit->gesendet));
});

test('Datenbank aus einem neueren Stand: öffnet sich nicht, mit klarer Meldung; nichts wird geändert', function (): void {
    $datei = sys_get_temp_dir() . '/nb-neuer-' . bin2hex(random_bytes(6)) . '.sqlite';
    try {
        nb_db_oeffnen($datei);
        $db = new PDO('sqlite:' . $datei);
        $db->exec('PRAGMA user_version = ' . (NB_DB_STAND + 1));
        $db->exec('DROP TABLE geraete');
        $db = null;
        try {
            nb_db_oeffnen($datei);
            throw new Fehlschlag('Die neuere Datenbank hat sich geöffnet');
        } catch (RuntimeException $e) {
            gleich('Die Datenbank hat den Stand ' . (NB_DB_STAND + 1) . ', dieser Code kennt nur bis Stand ' . NB_DB_STAND
                . '. Spiel bitte den neueren Code ein oder hol eine Sicherung zurück, die zu diesem Stand passt.', $e->getMessage());
            gleich($e->getMessage(), nb_fehler_text($e), 'So steht es auch in fehler.log');
        }
        $db = new PDO('sqlite:' . $datei);
        gleich(0, (int) $db->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'geraete'")->fetchColumn(), 'Nichts angelegt');
        gleich(NB_DB_STAND + 1, (int) $db->query('PRAGMA user_version')->fetchColumn());
        $db = null;
    } finally {
        foreach ([$datei, $datei . '-wal', $datei . '-shm'] as $weg) {
            if (is_file($weg)) {
                unlink($weg);
            }
        }
    }
    gleich(7, NB_DB_STAND, 'Der Stand, den dieser Code anlegt');
    gleich(NB_DB_STAND, (int) nb_db_oeffnen(':memory:')->query('PRAGMA user_version')->fetchColumn());
});

test('Fehlversuche: zwei Indizes, auch in einer älteren Datenbank; die Abfragen der Bremse nutzen sie', function (): void {
    $db = nb_db_oeffnen(':memory:');
    $namen = static function (PDO $db): array {
        return $db->query("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = 'versuche' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    };
    gleich(['idx_versuche_art_ip_zeit', 'idx_versuche_art_zeit'], $namen($db));
    // Eine ältere Datenbank ohne die Indizes bekommt sie beim Öffnen, ohne neuen Stand.
    $db->exec('DROP INDEX idx_versuche_art_ip_zeit');
    $db->exec('DROP INDEX idx_versuche_art_zeit');
    nb_schema($db);
    gleich(['idx_versuche_art_ip_zeit', 'idx_versuche_art_zeit'], $namen($db));
    gleich(NB_DB_STAND, (int) $db->query('PRAGMA user_version')->fetchColumn(), 'Kein neuer Stand');
    $plan = static function (PDO $db, string $sql): string {
        return implode(' ', array_column($db->query('EXPLAIN QUERY PLAN ' . $sql)->fetchAll(), 'detail'));
    };
    wahr(strpos($plan($db, "SELECT COUNT(*) FROM versuche WHERE art = 'admin' AND ip = '192.0.2.1' AND zeit > 0"), 'idx_versuche_art_ip_zeit') !== false, 'Je IP');
    wahr(strpos($plan($db, "SELECT COUNT(*) FROM versuche WHERE art = 'admin' AND zeit > 0"), 'idx_versuche_art_zeit') !== false, 'Alle zusammen');
});

test('Doppelte Namen: dieselbe Vergleichsform wie die Suche (Umlaute groß und klein, Leerzeichen, Punkte, NFC)', function (): void {
    $nb = neueApp();
    $eulen = $nb->gruppeAnlegen('Eulen', 'U3');
    $igel = $nb->gruppeAnlegen('Igel', 'U3');
    $nb->kindAnlegen('Ömer', '', $eulen);
    $nb->kindAnlegen('Anna Lena', 'K.', $eulen);
    $nb->kindAnlegen("Jose\u{0301}", '', $eulen); // „José“ mit getrenntem Akzent (NFD)
    foreach ([['ömer', ''], ['ÖMER', ''], ['Anna  Lena', 'k'], ['anna lena', 'K'], ['José', '']] as [$vorname, $zusatz]) {
        $text = wirft(static function () use ($nb, $vorname, $zusatz, $igel): void {
            $nb->kindAnlegen($vorname, $zusatz, $igel);
        }, $vorname . ' ' . $zusatz);
        wahr(strpos($text, 'gibt es in U3 schon') !== false, $text);
    }
    // Was die Suche unterscheidet, darf es zweimal geben.
    $nb->kindAnlegen('Anna Lena', 'T.', $igel);
    $nb->kindAnlegen('Annalena', '', $igel);
    // Die Suche findet jedes eindeutig.
    gleich('Ömer', (string) ($nb->kindFinden('ömer', $eulen)['vorname'] ?? ''));
    gleich('Annalena', (string) ($nb->kindFinden('annalena', $igel)['vorname'] ?? ''));
    // Ändern prüft genauso.
    $id = $nb->kindAnlegen('Ute', '', $igel);
    wirft(static function () use ($nb, $id, $igel): void {
        $nb->kindAendern($id, 'ömer', '', $igel, true);
    }, 'Umbenennen auf einen vorhandenen Namen');
});

test('Ausgetragene Kinder: alle auf einmal ganz löschen; wer noch bei einem offenen Tag steht, bleibt', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 4, 0, 0);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    $mit = mitPlatz($nb, $tagId)[0];
    $ohne = array_values(array_diff($ids['eulen'], mitPlatz($nb, $tagId)));
    gleich([], $nb->ausgetrageneLoeschen()['geloescht'], 'Keine ausgetragenen');
    foreach ([$mit, $ohne[0], $ohne[1]] as $id) {
        $kind = (array) $nb->kind($id);
        $nb->kindAendern($id, (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    }
    $nb->abwesenheitAnlegen($ohne[0], '2026-12-10', '2026-12-11');
    $ergebnis = $nb->ausgetrageneLoeschen();
    gleich(2, count($ergebnis['geloescht']));
    gleich([nb_kindname((array) $nb->kind($mit))], $ergebnis['geblieben'], 'Steht noch bei einem offenen Tag');
    gleich(null, $nb->kind($ohne[0]));
    gleich(null, $nb->kind($ohne[1]));
    gleich(0, nbsZahl($nb, 'SELECT COUNT(*) FROM abwesenheiten WHERE kind_id = ?', [$ohne[0]]), 'Mit allem, was zu ihm gehört');
    wahr($nb->kind($ids['eulen'][3]) !== null || in_array($ids['eulen'][3], [$mit, $ohne[0], $ohne[1]], true), 'Aktive bleiben');
    gleich(count($ids['eulen']) - 2, count($nb->kinder(null, false)));
});

test('Seiten: Hinweis und Sammelknopf für ausgetragene Kinder (nur Leitung, mit Häkchen und Formular-Schutz)', function (): void {
    $cgi = nbsCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kinder')['text'];
    enthaeltNicht('value="ausgetragene_loeschen"', $seite, 'Ohne ausgetragene kein Knopf');
    $nb = $app->nb();
    foreach (array_slice($nb->kinder(), 0, 2) as $kind) {
        $nb->kindAendern((int) $kind['id'], (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    }
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kinder')['text'];
    enthaelt('2 ausgetragene Kinder sind noch gespeichert', $seite);
    enthaelt('value="ausgetragene_loeschen"', $seite);
    $felder = ['aktion' => 'ausgetragene_loeschen', 'seite' => 'kinder'];
    enthaelt('Setze bitte das Häkchen', $app->schicken('l', '/admin?seite=kinder', $felder)['text']);
    gleich(2, count($app->nb()->kinder(null, false)) - count($app->nb()->kinder()), 'Ohne Häkchen nichts gelöscht');
    // Ohne gültigen Formular-Schutz nichts.
    $antwort = $app->anfrage('l', 'POST', '/admin', $felder + ['sicher' => '1', 'schutz' => str_repeat('0', 64)]);
    gleich(303, $antwort['status']);
    gleich(2, count($app->nb()->kinder(null, false)) - count($app->nb()->kinder()), 'Ohne Schutz nichts gelöscht');
    // Ohne Anmeldung nichts.
    $antwort = $app->anfrage('fremd', 'POST', '/admin', $felder + ['sicher' => '1', 'schutz' => $app->schutz('fremd', '/admin')]);
    gleich(303, $antwort['status']);
    gleich(2, count($app->nb()->kinder(null, false)) - count($app->nb()->kinder()), 'Ohne Anmeldung nichts gelöscht');
    $seite = $app->schicken('l', '/admin?seite=kinder', $felder + ['sicher' => '1'])['text'];
    enthaelt('2 ausgetragene Kinder sind ganz gelöscht.', $seite);
    gleich(count($app->nb()->kinder()), count($app->nb()->kinder(null, false)), 'Keine ausgetragenen mehr');
    enthaeltNicht('value="ausgetragene_loeschen"', $seite);
});

test('Seiten: Einstellungen erst prüfen, dann speichern; ein Fehler lässt alles, wie es war', function (): void {
    $cgi = nbsCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $vorher = [$app->nb()->schliesszeit(), $app->nb()->vorgabePlaetze('U3'), $app->nb()->vorgabePlaetze('UE3'), $app->nb()->sicherePlaetze('U3'), $app->nb()->sicherePlaetze('UE3')];
    $gut = ['aktion' => 'einstellungen', 'seite' => 'einstellungen', 'schliesszeit' => '17:00', 'plaetze_U3' => '8', 'plaetze_UE3' => '9', 'sichere_U3' => '3', 'sichere_UE3' => '4'];
    foreach ([
        'plaetze_UE3' => ['0', 'Die Platzzahl muss zwischen 1 und 99 liegen.'],
        'plaetze_U3' => ['1e1', 'Gib die Plätze bitte als ganze Zahl an'],
        'schliesszeit' => ['abends', 'Gib die Schließzeit bitte als Uhrzeit an'],
        'sichere_UE3' => ['100', 'Gib bei den sicheren Plätzen für Ü3 bitte eine Zahl zwischen 0 und 99 an.'],
    ] as $feld => [$wert, $meldung]) {
        enthaelt($meldung, $app->schicken('l', '/admin?seite=einstellungen', [$feld => $wert] + $gut)['text'], $feld);
        $nb = $app->nb();
        gleich($vorher, [$nb->schliesszeit(), $nb->vorgabePlaetze('U3'), $nb->vorgabePlaetze('UE3'), $nb->sicherePlaetze('U3'), $nb->sicherePlaetze('UE3')], $feld . ': nichts gespeichert');
    }
    enthaelt('Die Einstellungen sind gespeichert', $app->schicken('l', '/admin?seite=einstellungen', $gut)['text']);
    $nb = $app->nb();
    gleich(['17:00', 8, 9, 3, 4], [$nb->schliesszeit(), $nb->vorgabePlaetze('U3'), $nb->vorgabePlaetze('UE3'), $nb->sicherePlaetze('U3'), $nb->sicherePlaetze('UE3')]);
});

test('Seiten: Auslösen nimmt nur ganze Zahlen; ein ungültiges „Rot bis“ wird mit Meldung abgelehnt', function (): void {
    $cgi = nbsCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $datum = seitenDatum();
    $seite = '/admin?seite=tag&datum=' . $datum;
    $felder = ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '4'];
    foreach (['1e1', '4.0', ' 4', '+4', '0x4', '4a', ''] as $plaetze) {
        enthaelt('Gib die Plätze bitte als ganze Zahl an', $app->schicken('l', $seite, ['plaetze' => $plaetze] + $felder)['text'], 'Plätze ' . var_export($plaetze, true));
        gleich(null, $app->nb()->tag($datum, 'UE3'), 'Nichts ausgelöst bei ' . var_export($plaetze, true));
    }
    foreach (['morgen', '2026-02-30', '2026-12-1'] as $bis) {
        enthaelt('„Rot bis“ ist kein gültiges Datum', $app->schicken('l', $seite, ['bis_tag' => $bis] + $felder)['text'], 'Rot bis ' . $bis);
        gleich(null, $app->nb()->tag($datum, 'UE3'), 'Nichts ausgelöst bei ' . $bis);
    }
    // Leer heißt wie bisher: nur dieser Tag.
    enthaelt('Ü3 ist ausgelöst', $app->schicken('l', $seite, ['bis_tag' => ''] + $felder)['text']);
    gleich(4, (int) $app->nb()->tag($datum, 'UE3')['plaetze']);
    // Platzzahl ändern: ebenso nur ganze Zahlen.
    $tagId = (string) $app->nb()->tag($datum, 'UE3')['id'];
    enthaelt('Gib die Plätze bitte als ganze Zahl an', $app->schicken('l', $seite, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => $tagId, 'plaetze' => '1e1'])['text']);
    gleich(4, (int) $app->nb()->tag($datum, 'UE3')['plaetze']);
});

test('Seiten: Abwesenheit von Hand speichert keinen freien Grund', function (): void {
    $cgi = nbsCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = (int) $app->nb()->kinder()[0]['id'];
    $datum = seitenDatum();
    $seite = $app->schicken('l', '/admin?seite=kalender', ['aktion' => 'abwesend_neu', 'seite' => 'kalender', 'kind_id' => (string) $kind, 'von' => $datum, 'bis' => $datum, 'grund' => 'Mittelohrentzündung']);
    enthaelt('Die Abwesenheit ist eingetragen', $seite['text']);
    enthaeltNicht('Mittelohrentzündung', $seite['text']);
    gleich(0, nbsZahl($app->nb(), "SELECT COUNT(*) FROM abwesenheiten WHERE grund <> 'abwesend'"), 'Nur „abwesend“ gespeichert');
    gleich(1, nbsZahl($app->nb(), 'SELECT COUNT(*) FROM abwesenheiten WHERE kind_id = ?', [$kind]));
});
