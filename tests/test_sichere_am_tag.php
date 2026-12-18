<?php
// Die Zahl der sicheren Plätze je Bereich: der Tag merkt sich seine Zahl, die Leitung ändert sie am offenen Tag.
//
// - Einstellung U3 = 6: der nächste U3-Tag mit 12 Plätzen hat 6 sichere und 6 Notplätze; eine
//   neue Einstellung danach lässt den Tag, wie er ist.
// - Am offenen Tag weniger: die zuletzt vergebenen sicheren Plätze werden Notplätze, die Kinder
//   behalten ihren Platz. Mehr: die frühesten Notplätze werden sicher. Die Platzzahl bleibt.
// - Erst eine Warnung mit den Kindern; geändert wird erst mit „Trotzdem ändern“, und nur, wenn
//   sich seitdem nichts geändert hat.
// - Ein Eintrag im Verlauf, den nur die Leitung als Ganzes zurücknimmt (Zahl und Art der Plätze).
// - Ein älterer Tag ohne Zahl rechnet mit 10; eine Datenbank ohne die Spalte bekommt sie beim Start.
// - 0 bis Platzzahl, nur am offenen Tag, nur mit Formular-Schutz und Anmeldung.
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher oder in einem Wegwerf-Ordner.

declare(strict_types=1);

function satCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

function satStand(Notbetreuung $nb, int $tagId, int $kindId): string
{
    foreach ($nb->uebersicht($nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((int) $kind['id'] === $kindId) {
            return (string) $kind['stand'];
        }
    }
    return '';
}

/** Die sicheren Plätze in der Reihenfolge, in der sie beim Auslösen vergeben wurden (der letzte zuletzt). */
function satSichereReihe(Notbetreuung $nb, int $tagId): array
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $abfrage = $db->prepare("SELECT kind_id FROM plaetze WHERE tag_id = ? AND art = 'sicher' ORDER BY id");
    $abfrage->execute([$tagId]);
    return array_map('intval', $abfrage->fetchAll(PDO::FETCH_COLUMN));
}

/** @return array<int,int> die Kinder der Plätze, deren Art wechselt, in ihrer Reihenfolge */
function satAendern(array $plan): array
{
    return array_map(static function (array $p): int {
        return (int) $p['kind_id'];
    }, $plan['aendern']);
}

/**
 * U3 = 6 eingestellt, U3 mit 12 Plätzen ausgelöst: 6 sichere Plätze; dann nehmen
 * vier Kinder nacheinander einen Notplatz (07:40 bis 07:43).
 *
 * @return array{0:Notbetreuung,1:int,2:array<int,int>,3:array<int,int>} App, Tag, sichere (Reihenfolge), Notplätze (Reihenfolge)
 */
function satTag(): array
{
    $nb = neueApp();
    beispielKinder($nb);
    $nb->setzeSicherePlaetze('U3', 6);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $ohne = mitPlatz($nb, $tag, 'ohne');
    $not = array_slice($ohne, 0, 4);
    foreach ($not as $i => $kind) {
        $nb->schritt($tag, $kind, 'notplatz', 'eltern', zeit('2026-12-02 07:4' . $i), '198.51.100.' . (10 + $i));
    }
    return [$nb, $tag, satSichereReihe($nb, $tag), $not];
}

test('Einstellung U3 = 6: der nächste U3-Tag mit 12 Plätzen hat 6 sichere und 6 Notplätze; eine neue Einstellung danach lässt ihn, wie er ist', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $nb->setzeSicherePlaetze('U3', 6);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    gleich(6, count(mitPlatz($nb, $tag, 'sicher')), '6 sichere Plätze');
    gleich(6, $nb->frei($nb->tagNachId($tag)), '6 Notplätze');
    gleich(6, Notbetreuung::sicherAmTag($nb->tagNachId($tag)), 'der Tag merkt sich 6');
    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 12, zeit('2026-12-02 07:31'));
    gleich(10, count(mitPlatz($nb, $ue3, 'sicher')), 'Ü3 mit seiner eigenen Zahl (Vorgabe 10)');

    $vorher = mitPlatz($nb, $tag, 'sicher');
    $nb->setzeSicherePlaetze('U3', 2);
    gleich($vorher, mitPlatz($nb, $tag, 'sicher'), 'dieselben sicheren Plätze');
    gleich(6, $nb->frei($nb->tagNachId($tag)), 'dieselben Notplätze');
    gleich(6, Notbetreuung::sicherAmTag($nb->tagNachId($tag)), 'die Zahl des Tages bleibt 6');

    $morgen = $nb->ausloesen('2026-12-03', 'U3', 12, zeit('2026-12-03 07:30'));
    gleich(2, count(mitPlatz($nb, $morgen, 'sicher')), 'erst der nächste Tag rechnet mit 2');
    gleich(2, Notbetreuung::sicherAmTag($nb->tagNachId($morgen)));

    // Ein Zeitraum: jeder Tag bekommt die Zahl der Einstellung.
    $nb->setzeSicherePlaetze('U3', 0);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-08', 'U3', 12, zeit('2026-12-04 07:30'));
    foreach (['2026-12-07', '2026-12-08'] as $datum) {
        $t = $nb->tag($datum, 'U3');
        gleich(0, Notbetreuung::sicherAmTag($t), 'Zeitraum ' . $datum);
        gleich(0, count(mitPlatz($nb, (int) $t['id'], 'sicher')), 'bei 0 nur Notplätze: ' . $datum);
        gleich(12, $nb->frei($t), 'alle 12 Plätze frei: ' . $datum);
    }
});

test('Am offenen Tag von 6 auf 4: die zwei zuletzt vergebenen sicheren Plätze werden Notplätze, die Kinder behalten ihren Platz', function (): void {
    [$nb, $tag, $sicher] = satTag();
    $plaetzeVorher = mitPlatz($nb, $tag);
    gleich(10, count($plaetzeVorher), '6 sichere und 4 Notplätze belegt');

    $plan = $nb->sicherPlan($tag, 4);
    gleich([$sicher[5], $sicher[4]], satAendern($plan), 'der zuletzt vergebene sichere zuerst');
    gleich('not', $plan['neu']);
    gleich(6, $plan['von']);

    // Ohne Bestätigung ändert sich nichts.
    $meldung = wirft(static function () use ($nb, $tag): void {
        $nb->sicherAendern($tag, 4, null, zeit('2026-12-02 08:00'));
    });
    wahr(strpos($meldung, 'Noch ist nichts geändert') !== false, $meldung);
    gleich($sicher, satSichereReihe($nb, $tag), 'ohne Bestätigung dieselben sicheren Plätze');
    gleich(6, Notbetreuung::sicherAmTag($nb->tagNachId($tag)));

    $ergebnis = $nb->sicherAendern($tag, 4, $plan['lage'], zeit('2026-12-02 08:00'));
    gleich([$sicher[5], $sicher[4]], satAendern($ergebnis));
    gleich(array_slice($sicher, 0, 4), satSichereReihe($nb, $tag), 'die ersten 4 bleiben sicher');
    gleich('not', satStand($nb, $tag, $sicher[5]));
    gleich('not', satStand($nb, $tag, $sicher[4]));
    gleich($plaetzeVorher, mitPlatz($nb, $tag), 'alle behalten ihren Platz');
    gleich(12, (int) $nb->tagNachId($tag)['plaetze'], 'die Platzzahl bleibt');
    gleich(2, $nb->frei($nb->tagNachId($tag)), 'gleich viele freie Plätze');
    gleich(4, Notbetreuung::sicherAmTag($nb->tagNachId($tag)), 'der Tag hat jetzt 4');
});

test('Am offenen Tag von 4 auf 7: die drei frühesten Notplätze werden sicher', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $nb->setzeSicherePlaetze('U3', 4);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sicher = satSichereReihe($nb, $tag);
    gleich(4, count($sicher));
    $ohne = mitPlatz($nb, $tag, 'ohne');
    // Vier Notplätze, nicht in der Reihenfolge der Nummern: der früheste ist der zuerst genommene.
    $reihe = [$ohne[3], $ohne[0], $ohne[2], $ohne[1]];
    foreach ($reihe as $i => $kind) {
        $nb->schritt($tag, $kind, 'notplatz', 'eltern', zeit('2026-12-02 07:4' . $i), '198.51.100.' . (20 + $i));
    }
    $plan = $nb->sicherPlan($tag, 7);
    gleich(array_slice($reihe, 0, 3), satAendern($plan), 'die frühesten zuerst');
    gleich('sicher', $plan['neu']);
    $nb->sicherAendern($tag, 7, $plan['lage'], zeit('2026-12-02 08:00'));
    foreach (array_slice($reihe, 0, 3) as $kind) {
        gleich('sicher', satStand($nb, $tag, $kind), 'jetzt sicher');
    }
    gleich('not', satStand($nb, $tag, $reihe[3]), 'der späteste bleibt Notplatz');
    gleich(7, count(mitPlatz($nb, $tag, 'sicher')));
    gleich(4, $nb->frei($nb->tagNachId($tag)), 'die Platzzahl und die freien Plätze bleiben');
    gleich(7, Notbetreuung::sicherAmTag($nb->tagNachId($tag)));

    // Mehr, als es Notplätze gibt: alle Notplätze werden sicher, die Zahl gilt trotzdem.
    $plan = $nb->sicherPlan($tag, 12);
    gleich([$reihe[3]], satAendern($plan));
    $nb->sicherAendern($tag, 12, $plan['lage'], zeit('2026-12-02 08:05'));
    gleich(12, Notbetreuung::sicherAmTag($nb->tagNachId($tag)));
    gleich(8, count(mitPlatz($nb, $tag, 'sicher')));
});

test('Ohne betroffene Kinder ändert sich nur die Zahl, ohne Warnung und ohne Eintrag im Verlauf', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $nb->setzeSicherePlaetze('U3', 6);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    gleich([], $nb->sicherPlan($tag, 9)['aendern'], 'kein Notplatz belegt');
    $ergebnis = $nb->sicherAendern($tag, 9, null, zeit('2026-12-02 08:00'));
    gleich([], $ergebnis['aendern']);
    gleich(9, Notbetreuung::sicherAmTag($nb->tagNachId($tag)));
    gleich(6, count(mitPlatz($nb, $tag, 'sicher')));
    gleich([], $nb->verlauf($tag));
});

test('Verlauf: ein Eintrag; Zurücknehmen stellt die Art der Plätze und die Zahl wieder her, nur durch die Leitung', function (): void {
    [$nb, $tag, $sicher] = satTag();
    $plan = $nb->sicherPlan($tag, 4);
    $nb->sicherAendern($tag, 4, $plan['lage'], zeit('2026-12-02 08:00'));

    $eintraege = array_values(array_filter($nb->verlauf($tag), static function (array $e): bool {
        return isset($e['sicherzahl']);
    }));
    gleich(1, count($eintraege), 'ein Eintrag für den Schritt');
    gleich(6, $eintraege[0]['sicherzahl']['von']);
    gleich(4, $eintraege[0]['sicherzahl']['auf']);
    gleich(2, count($eintraege[0]['sicherzahl']['kinder']));
    gleich('sicher', $eintraege[0]['sicherzahl']['kinder'][0]['art'], 'vorher sicher');
    wahr($eintraege[0]['neuester'], 'lässt sich zurücknehmen');

    // Eltern können das nicht zurücknehmen.
    $meldung = wirft(static function () use ($nb, $eintraege, $sicher): void {
        $nb->zurueck((int) $eintraege[0]['id'], 'eltern', [$sicher[5]], zeit('2026-12-02 08:05'));
    });
    wahr(strpos($meldung, 'nur die Leitung') !== false, $meldung);

    // Über eine beliebige Zeile des Schritts: alles zurück.
    $zweite = (int) $eintraege[0]['id'] + 1;
    $nb->zurueck($zweite, 'leitung', [], zeit('2026-12-02 08:10'));
    gleich($sicher, satSichereReihe($nb, $tag), 'die sicheren Plätze wie vorher');
    gleich(6, Notbetreuung::sicherAmTag($nb->tagNachId($tag)), 'die Zahl wie vorher');
    gleich(10, count(mitPlatz($nb, $tag)));
    foreach ($nb->verlauf($tag) as $e) {
        if (Notbetreuung::sicherTeile((string) $e['aktion']) !== null) {
            gleich(1, (int) $e['zurueck'], 'jede Zeile ist zurückgenommen');
        }
    }
    wirft(static function () use ($nb, $eintraege): void {
        $nb->zurueck((int) $eintraege[0]['id'], 'leitung', [], zeit('2026-12-02 08:15'));
    }, 'nicht zweimal');
});

test('Zurücknehmen: ein neuerer Schritt eines Kindes oder eine neuere Zahl geht vor; am gesperrten Tag nicht', function (): void {
    [$nb, $tag, $sicher] = satTag();
    $plan = $nb->sicherPlan($tag, 4);
    $nb->sicherAendern($tag, 4, $plan['lage'], zeit('2026-12-02 08:00'));
    $erste = 0;
    foreach ($nb->verlauf($tag) as $e) {
        if (isset($e['sicherzahl'])) {
            $erste = (int) $e['id'];
        }
    }
    // Ein Kind gibt seinen (jetzt) Notplatz ab: erst das zurücknehmen.
    $nb->schritt($tag, $sicher[5], 'abgabe', 'leitung', zeit('2026-12-02 08:05'));
    $meldung = wirft(static function () use ($nb, $erste): void {
        $nb->zurueck($erste, 'leitung', [], zeit('2026-12-02 08:06'));
    });
    wahr(strpos($meldung, 'neueren Schritt') !== false, $meldung);
    $nb->zurueck((int) $nb->verlauf($tag)[0]['id'], 'leitung', [], zeit('2026-12-02 08:07'));

    // Eine andere Zahl am Tag (hier direkt gesetzt, wie nach einem Ändern ohne betroffene Kinder):
    // Zurücknehmen nur, solange es 4 sind.
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $db->exec('UPDATE tage SET sichere_plaetze = 3 WHERE id = ' . (int) $tag);
    $meldung = wirft(static function () use ($nb, $erste): void {
        $nb->zurueck($erste, 'leitung', [], zeit('2026-12-02 08:09'));
    });
    wahr(strpos($meldung, 'solange es 4 sind') !== false, $meldung);
    $db->exec('UPDATE tage SET sichere_plaetze = 4 WHERE id = ' . (int) $tag);

    // Gesperrt: weder ändern noch zurücknehmen.
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    $meldung = wirft(static function () use ($nb, $erste): void {
        $nb->zurueck($erste, 'leitung', [], zeit('2026-12-02 09:05'));
    });
    wahr(strpos($meldung, 'solange der Tag offen ist') !== false, $meldung);
    $meldung = wirft(static function () use ($nb, $tag): void {
        $nb->sicherAendern($tag, 6, null, zeit('2026-12-02 09:05'));
    });
    wahr(strpos($meldung, 'solange der Tag offen ist') !== false, $meldung);
    gleich(4, Notbetreuung::sicherAmTag($nb->tagNachId($tag)), 'am gesperrten Tag nichts gespeichert');
    gleich(4, count(mitPlatz($nb, $tag, 'sicher')));

    // Wieder geöffnet: zurücknehmen geht.
    $nb->wiederOeffnen($tag, zeit('2026-12-02 09:10'));
    $nb->zurueck($erste, 'leitung', [], zeit('2026-12-02 09:15'));
    gleich($sicher, satSichereReihe($nb, $tag));
    gleich(6, Notbetreuung::sicherAmTag($nb->tagNachId($tag)));
});

test('Hat sich zwischen Warnung und Bestätigung etwas geändert, wird nichts geändert', function (): void {
    [$nb, $tag, $sicher, $not] = satTag();
    $lage = $nb->sicherPlan($tag, 4)['lage'];
    $nb->schritt($tag, $sicher[5], 'abgabe', 'leitung', zeit('2026-12-02 08:00'));
    $meldung = wirft(static function () use ($nb, $tag, $lage): void {
        $nb->sicherAendern($tag, 4, $lage, zeit('2026-12-02 08:01'));
    });
    wahr(strpos($meldung, 'Seit der Warnung hat sich etwas geändert') !== false, $meldung);
    gleich(6, Notbetreuung::sicherAmTag($nb->tagNachId($tag)), 'die Zahl bleibt');
    gleich('sicher', satStand($nb, $tag, $sicher[4]), 'die Art bleibt');
    gleich('not', satStand($nb, $tag, $not[0]));
});

test('Werte außerhalb 0 bis Platzzahl werden abgelehnt; 0 macht alle belegten Plätze zu Notplätzen', function (): void {
    [$nb, $tag, $sicher] = satTag();
    foreach ([-1, 13, 99] as $falsch) {
        $meldung = wirft(static function () use ($nb, $tag, $falsch): void {
            $nb->sicherAendern($tag, $falsch, 'egal', zeit('2026-12-02 08:00'));
        }, (string) $falsch);
        wahr(strpos($meldung, 'zwischen 0 und 12') !== false, $meldung);
    }
    gleich(6, Notbetreuung::sicherAmTag($nb->tagNachId($tag)));
    $plan = $nb->sicherPlan($tag, 12);
    $nb->sicherAendern($tag, 12, $plan['lage'], zeit('2026-12-02 08:01'));
    gleich(12, Notbetreuung::sicherAmTag($nb->tagNachId($tag)), 'bis zur Platzzahl');
    $plan = $nb->sicherPlan($tag, 0);
    $nb->sicherAendern($tag, 0, $plan['lage'], zeit('2026-12-02 08:02'));
    gleich(0, Notbetreuung::sicherAmTag($nb->tagNachId($tag)));
    gleich([], mitPlatz($nb, $tag, 'sicher'), 'keiner mehr sicher');
    gleich(10, count(mitPlatz($nb, $tag)), 'alle behalten ihren Platz');
});

test('Reduzieren nach dem Ändern: die Reihenfolge „zuletzt vergeben zuerst“ gilt weiter, auch für die Art', function (): void {
    [$nb, $tag, $sicher, $not] = satTag();
    $plan = $nb->sicherPlan($tag, 4);
    $nb->sicherAendern($tag, 4, $plan['lage'], zeit('2026-12-02 08:00'));
    // Bei 8 Plätzen weichen zwei: die zuletzt zu Notplätzen gewordenen zuerst.
    $reduzieren = $nb->reduzierPlan($tag, 8);
    gleich([$sicher[4], $sicher[5]], array_map(static function (array $p): int {
        return (int) $p['kind_id'];
    }, $reduzieren['weichen']));
});

test('Ein älterer Tag ohne Zahl rechnet mit 10; eine Datenbank ohne die Spalte bekommt sie beim Start, die Daten bleiben', function (): void {
    satCgi(); // lädt enthaelt()
    $db = nb_db_oeffnen(':memory:');
    $nb = new Notbetreuung($db);
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 14, zeit('2026-12-02 07:30'));
    $sicherVorher = mitPlatz($nb, $tag, 'sicher');
    // Den Stand 4 nachstellen: ohne die Spalte.
    $db->exec('ALTER TABLE tage DROP COLUMN sichere_plaetze');
    $db->exec('PRAGMA user_version = 4');
    $alt = $nb->tagNachId($tag);
    wahr(!array_key_exists('sichere_plaetze', $alt), 'alter Stand ohne die Spalte');
    gleich(10, Notbetreuung::sicherAmTag($alt), 'ohne Spalte: 10');

    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    $neu = $nb->tagNachId($tag);
    gleich(null, $neu['sichere_plaetze'], 'die Spalte ist da und leer');
    unset($neu['sichere_plaetze']);
    gleich($alt, $neu, 'der Tag ist sonst unverändert');
    gleich($sicherVorher, mitPlatz($nb, $tag, 'sicher'), 'die Plätze bleiben');
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn(), 'ein zweiter Aufruf ändert nichts');

    // Der ältere Tag: leer = 10, auch beim Ändern am Tag.
    $tagZeile = $nb->tagNachId($tag);
    gleich(10, Notbetreuung::sicherAmTag($tagZeile));
    $plan = $nb->sicherPlan($tag, 8);
    gleich(10, $plan['von']);
    gleich(2, count($plan['aendern']));

    // Ein älterer Stand der App legt Tage ohne die Spalte an: sie rechnen mit 10.
    $db->exec("INSERT INTO tage (datum, bereich, plaetze, haelfte_vorn, status, gezaehlt, ausgeloest_am) VALUES ('2026-12-03', 'U3', 12, 'A', 'offen', 0, '2026-12-03 07:00:00')");
    gleich(10, Notbetreuung::sicherAmTag($nb->tag('2026-12-03', 'U3')));
    $seite = (new Ansicht($nb, zeit('2026-12-03 07:00'), str_repeat('a', 64)))->adminTag('2026-12-03', '2026-12-03', null);
    enthaelt('12 Plätze, davon höchstens 10 sicher', $seite, 'Seite „Tag“ des älteren Tages');
});

test('Texte: Seite „Tag“ und Fragen und Antworten nennen die Zahl des Tages, keine feste 10', function (): void {
    satCgi(); // lädt enthaelt() und enthaeltNicht()
    [$nb, $tag] = satTag();
    $nb->setzeSicherePlaetze('U3', 3);
    $nb->setzeSicherePlaetze('UE3', 7);
    $ansicht = new Ansicht($nb, zeit('2026-12-02 07:50'), str_repeat('a', 64));
    $seite = $ansicht->adminTag('2026-12-02', '2026-12-02', null);
    enthaelt('12 Plätze, davon höchstens 6 sicher', $seite, 'die Zahl des Tages, nicht der Einstellung');
    enthaelt('<label>Sichere Plätze <input type="number" name="sichere" min="0" max="12" value="6" required></label>', $seite, 'das Feld am Tag');
    enthaelt('Bis 7 Plätze sind alle Plätze sichere Plätze', $seite, 'Ü3 noch nicht ausgelöst: die Einstellung');
    $eltern = (new Ansicht($nb, zeit('2026-12-02 07:50'), str_repeat('a', 64)))->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    enthaelt('Gleich beim Auslösen vergeben werden davon bis zu 6 für U3 und bis zu 7 für Ü3', $eltern, 'Fragen und Antworten: U3 vom Tag, Ü3 aus der Einstellung');
    foreach ([$seite, $eltern] as $html) {
        enthaeltNicht('bis zu 10', $html);
        enthaeltNicht('Bis 10 Plätze', $html);
        enthaeltNicht('höchstens 10', $html);
    }
    // Im Code steht die 10 nur noch als Vorgabe.
    foreach (['Ansicht.php', 'AnsichtEltern.php', 'AnsichtAdmin.php', 'AnsichtTechnik.php', 'Web.php', 'Notbetreuung.php', 'NotbetreuungAbholzeit.php', 'NotbetreuungAusloesen.php', 'NotbetreuungTauschen.php', 'NotbetreuungElternLink.php', 'NotbetreuungBenachrichtigung.php'] as $datei) {
        $code = (string) file_get_contents(dirname(__DIR__) . '/src/' . $datei);
        wahr(preg_match('/NB_SICHERE_PLAETZE\b(?!_VORGABE)/', $code) !== 1, $datei . ': keine feste Konstante');
        wahr(preg_match('/(Bis|bis zu|höchstens|davon) 10\b/u', $code) !== 1, $datei . ': kein Text mit einer festen 10');
    }

    // Am gesperrten Tag kein Feld für die sicheren Plätze.
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    $seite = (new Ansicht($nb, zeit('2026-12-02 09:05'), str_repeat('a', 64)))->adminTag('2026-12-02', '2026-12-02', null);
    enthaeltNicht('name="sichere"', $seite, 'gesperrt: kein Feld');
});

// ---------------------------------------------------------------- Seiten

/**
 * Leitung angemeldet, Ü3 auf 6 sichere Plätze eingestellt, Ü3 mit 12 Plätzen
 * ausgelöst, die Eltern dreier Kinder nehmen Notplätze.
 */
function satSeiten(string $cgi): array
{
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'einstellungen', 'seite' => 'einstellungen', 'schliesszeit' => '18:00',
        'plaetze_U3' => '12', 'plaetze_UE3' => '15', 'sichere_U3' => '10', 'sichere_UE3' => '6']);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '12']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    gleich(6, count(mitPlatz($nb, $tagId, 'sicher')), '6 sichere Plätze');
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    foreach ([0, 1, 2] as $i) {
        $app->schicken('e' . $i, $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[$i]]]);
        $app->schicken('e' . $i, $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[$i]]);
    }
    gleich(3, count(mitPlatz($app->nb(), $tagId, 'not')), 'drei Notplätze');
    return [$app, $datum, $link, $tagId, array_slice($ohne, 0, 3)];
}

/** Der Wert eines versteckten Feldes im Warnkasten. */
function satLage(string $text): string
{
    $start = strpos($text, 'class="bestaetigen sicher-aendern"');
    if ($start === false || preg_match('/name="lage" value="([^"]*)"/', substr($text, $start), $m) !== 1) {
        throw new Fehlschlag('Kein Warnkasten mit Lage auf der Seite');
    }
    return html_entity_decode($m[1], ENT_QUOTES);
}

test('Seiten: weniger sichere Plätze zeigt erst die Warnung mit den Kindern; „Trotzdem ändern“ ändert, der Verlauf nimmt es zurück', function (): void {
    $cgi = satCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum, , $tagId] = satSeiten($cgi);
    $adresse = '/admin?seite=tag&datum=' . $datum;
    $nb = $app->nb();
    $sicher = satSichereReihe($nb, $tagId);
    $namen = array_map(static function (int $id) use ($nb): string {
        return nb_kindname($nb->kind($id));
    }, $sicher);

    $felder = ['aktion' => 'sichere', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId];
    $seite = $app->schicken('l', $adresse, $felder + ['sichere' => '4']);
    $text = $seite['text'];
    enthaelt('Achtung: Bei diesen Kindern wechselt die Art des Platzes.', $text);
    enthaelt('Bei 4 sicheren Plätzen haben diese Kinder statt des sicheren Platzes einen Notplatz: '
        . e($namen[5]) . ' (Füchse), ' . e($namen[4]) . ' (Füchse).', $text);
    enthaelt('Trotzdem ändern', $text);
    enthaelt('href="/admin?seite=tag&amp;datum=' . $datum . '"', $text, 'Abbrechen');
    enthaeltNicht('class="meldung fehler"', $text, 'die Warnung steht im Kasten, nicht als Fehler');
    gleich(6, Notbetreuung::sicherAmTag($app->nb()->tagNachId($tagId)), 'noch nichts geändert');
    gleich($sicher, satSichereReihe($app->nb(), $tagId));

    $seite = $app->schicken('l', $adresse, $felder + ['sichere' => '4', 'lage' => satLage($text)]);
    enthaelt('Jetzt sind höchstens 4 Plätze sicher. Die Platzzahl bleibt. Einen Notplatz statt des sicheren Platzes haben jetzt: '
        . e($namen[5]) . ', ' . e($namen[4]) . '. Alle behalten ihren Platz.', $seite['text']);
    gleich(array_slice($sicher, 0, 4), satSichereReihe($app->nb(), $tagId));
    gleich(9, count(mitPlatz($app->nb(), $tagId)), 'alle behalten ihren Platz');
    gleich(12, (int) $app->nb()->tagNachId($tagId)['plaetze']);
    enthaelt('12 Plätze, davon höchstens 4 sicher', $seite['text']);
    enthaelt('Sichere Plätze von 6 auf 4 geändert, statt des sicheren Platzes jetzt ein Notplatz: <strong>' . e($namen[5]) . '</strong> (Füchse)', $seite['text']);
    gleich(1, substr_count($seite['text'], 'Sichere Plätze von 6 auf 4 geändert'), 'ein Eintrag im Verlauf');

    // Die Eltern-Seite nennt die Zahl des Tages.
    $eltern = $app->anfrage('e9', 'GET', '/?tag=' . $datum)['text'];
    enthaelt('Gleich beim Auslösen vergeben werden davon bis zu 10 für U3 und bis zu 4 für Ü3', $eltern, 'Fragen und Antworten mit der Zahl des Tages');

    $zeile = 0;
    foreach ($app->nb()->verlauf($tagId) as $e) {
        if (isset($e['sicherzahl'])) {
            $zeile = (int) $e['id'];
        }
    }
    enthaelt('name="verlauf_id" value="' . $zeile . '"', $seite['text'], 'der Knopf „Rückgängig“ am Eintrag');
    $seite = $app->schicken('l', $adresse, ['aktion' => 'zurueck', 'seite' => 'tag', 'datum' => $datum, 'verlauf_id' => (string) $zeile]);
    enthaelt('class="meldung ok"', $seite['text']);
    gleich($sicher, satSichereReihe($app->nb(), $tagId), 'zurückgenommen: die Art wie vorher');
    gleich(6, Notbetreuung::sicherAmTag($app->nb()->tagNachId($tagId)));

    // Mehr: die frühesten Notplätze werden sicher.
    $seite = $app->schicken('l', $adresse, $felder + ['sichere' => '8']);
    enthaelt('haben diese Kinder statt des Notplatzes einen sicheren Platz', $seite['text']);
    $seite = $app->schicken('l', $adresse, $felder + ['sichere' => '8', 'lage' => satLage($seite['text'])]);
    enthaelt('Einen sicheren Platz statt des Notplatzes haben jetzt', $seite['text']);
    gleich(8, count(mitPlatz($app->nb(), $tagId, 'sicher')));
    gleich(1, count(mitPlatz($app->nb(), $tagId, 'not')));
});

test('Seiten: hat sich zwischen Warnung und Klick etwas geändert, kommt die Warnung neu und nichts ist geändert', function (): void {
    $cgi = satCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum, $link, $tagId, $not] = satSeiten($cgi);
    $adresse = '/admin?seite=tag&datum=' . $datum;
    $felder = ['aktion' => 'sichere', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'sichere' => '8'];
    $lage = satLage($app->schicken('l', $adresse, $felder)['text']);
    // Inzwischen gibt ein Kind seinen Notplatz ab.
    $app->schicken('e0', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $not[0]]);
    $seite = $app->schicken('l', $adresse, $felder + ['lage' => $lage]);
    enthaelt('Seit der Warnung hat sich etwas geändert. Es ist nichts geändert.', $seite['text']);
    enthaelt('Achtung: Bei diesen Kindern wechselt die Art des Platzes.', $seite['text'], 'die Warnung kommt neu');
    gleich($app->nb()->sicherPlan($tagId, 8)['lage'], satLage($seite['text']), 'mit der neuen Lage');
    gleich(6, Notbetreuung::sicherAmTag($app->nb()->tagNachId($tagId)), 'nichts geändert');
    gleich(6, count(mitPlatz($app->nb(), $tagId, 'sicher')));
});

test('Seiten: falsche Zahl, gesperrter Tag, ohne Formular-Schutz oder ohne Anmeldung wird nichts gespeichert', function (): void {
    $cgi = satCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum, , $tagId] = satSeiten($cgi);
    $adresse = '/admin?seite=tag&datum=' . $datum;
    $felder = ['aktion' => 'sichere', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId];

    foreach (['13', '-1', 'vier', '', '2.5'] as $falsch) {
        $seite = $app->schicken('l', $adresse, $felder + ['sichere' => $falsch]);
        enthaelt('Gib bei den sicheren Plätzen bitte eine Zahl zwischen 0 und 12 an', $seite['text'], 'abgelehnt: „' . $falsch . '“');
        enthaeltNicht('class="bestaetigen sicher-aendern"', $seite['text']);
    }
    // Eine Zahl ohne betroffene Kinder: gespeichert, ohne Warnung. 0 geht.
    $seite = $app->schicken('l', $adresse, $felder + ['sichere' => '6']);
    enthaelt('Jetzt sind höchstens 6 Plätze sicher.', $seite['text']);
    gleich(6, Notbetreuung::sicherAmTag($app->nb()->tagNachId($tagId)));

    $plan = $app->nb()->sicherPlan($tagId, 4);
    $mit = $felder + ['sichere' => '4', 'lage' => $plan['lage']];
    $app->anfrage('l', 'POST', '/admin', $mit);
    gleich(6, Notbetreuung::sicherAmTag($app->nb()->tagNachId($tagId)), 'ohne Formular-Schutz');
    $app->anfrage('l', 'POST', '/admin', $mit + ['schutz' => str_repeat('0', 64)]);
    gleich(6, Notbetreuung::sicherAmTag($app->nb()->tagNachId($tagId)), 'mit falschem Formular-Schutz');
    $seite = $app->schicken('fremd', '/admin', $mit);
    gleich(6, Notbetreuung::sicherAmTag($app->nb()->tagNachId($tagId)), 'ohne Anmeldung');
    gleich(6, count(mitPlatz($app->nb(), $tagId, 'sicher')));
    $text = $app->anfrage('fremd', 'GET', $adresse . '&sicher_tag=' . $tagId . '&sicher_auf=4')['text'];
    enthaeltNicht('Achtung: Bei diesen Kindern wechselt', $text, 'die Warnung nur für die Leitung');

    // Gesperrt: nichts gespeichert, keine Warnung.
    $app->schicken('l', $adresse, ['aktion' => 'sperren', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId]);
    $seite = $app->schicken('l', $adresse, $mit);
    enthaelt('Die sicheren Plätze änderst du nur, solange der Tag offen ist.', $seite['text']);
    gleich(6, Notbetreuung::sicherAmTag($app->nb()->tagNachId($tagId)), 'gesperrt');
    gleich(6, count(mitPlatz($app->nb(), $tagId, 'sicher')));
    $text = $app->anfrage('l', 'GET', $adresse . '&sicher_tag=' . $tagId . '&sicher_auf=4')['text'];
    enthaeltNicht('Achtung: Bei diesen Kindern wechselt', $text, 'gesperrt: keine Warnung');
});
