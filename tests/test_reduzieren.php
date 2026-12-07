<?php
// Die Leitung senkt die Platzzahl eines Tages unter die Zahl der belegten Plätze.
//
// - Erst eine Warnung mit den Kindern, die ihren Platz verlieren; geändert wird erst mit „Trotzdem reduzieren“.
// - Zuerst weichen Notplätze, zur Not auch sichere Plätze, jeweils der zuletzt vergebene zuerst.
// - Hat sich zwischen Warnung und Klick etwas geändert: nichts geändert, die Warnung kommt neu.
// - Eltern sehen bei „Mein Kind“ den Satz und können den Platz nicht wieder nehmen.
// - Ein Eintrag im Verlauf, den die Leitung als Ganzes zurücknimmt (Zahl und Plätze mit ihrer Art).
// - Gesperrter, gezählter Tag: die Zählung rechnet neu.
//
// Nur erfundene Namen.

declare(strict_types=1);

function redCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

function redStand(Notbetreuung $nb, int $tagId, int $kindId): string
{
    foreach ($nb->uebersicht($nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((int) $kind['id'] === $kindId) {
            return (string) $kind['stand'];
        }
    }
    return '';
}

/** Die sicheren Plätze in der Reihenfolge, in der sie beim Auslösen vergeben wurden (der letzte zuletzt). */
function redSichereReihe(Notbetreuung $nb, int $tagId): array
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $abfrage = $db->prepare("SELECT kind_id FROM plaetze WHERE tag_id = ? AND art = 'sicher' ORDER BY id");
    $abfrage->execute([$tagId]);
    return array_map('intval', $abfrage->fetchAll(PDO::FETCH_COLUMN));
}

/** @return array<int,int> die Kinder der weichenden Plätze, in ihrer Reihenfolge */
function redWeichen(array $plan): array
{
    return array_map(static function (array $p): int {
        return (int) $p['kind_id'];
    }, $plan['weichen']);
}

/**
 * Ü3 mit 12 Plätzen: 10 sichere, die beiden Notplätze nehmen zwei Kinder
 * nacheinander (07:40, dann 07:41). Danach sind alle Plätze belegt.
 *
 * @return array{0:Notbetreuung,1:int,2:array<int,int>,3:array<int,int>}
 */
function redTag(): array
{
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 12, zeit('2026-12-02 07:30'));
    $ohne = mitPlatz($nb, $tag, 'ohne');
    $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 07:40'), '198.51.100.4');
    $nb->schritt($tag, $ohne[1], 'notplatz', 'eltern', zeit('2026-12-02 07:41'), '198.51.100.5');
    gleich(0, $nb->frei($nb->tagNachId($tag)), 'alle Plätze belegt');
    return [$nb, $tag, redSichereReihe($nb, $tag), $ohne];
}

test('Alle belegt, Leitung senkt um 2: ohne Bestätigung ändert sich nichts; mit ihr weichen die beiden Notplätze, der zuletzt vergebene zuerst', function (): void {
    [$nb, $tag, , $ohne] = redTag();
    $vorher = mitPlatz($nb, $tag);

    $text = wirft(function () use ($nb, $tag): void {
        $nb->plaetzeAendern($tag, 10);
    }, 'ohne Bestätigung');
    wahr(strpos($text, 'Achtung: Alle Plätze sind bereits belegt.') === 0, 'die Warnung: ' . $text);
    gleich(12, (int) $nb->tagNachId($tag)['plaetze'], 'die Zahl ist unverändert');
    gleich($vorher, mitPlatz($nb, $tag), 'die Plätze sind unverändert');
    gleich([], $nb->verlauf($tag)[0]['reduziert'] ?? [], 'nichts im Verlauf');

    $plan = $nb->reduzierPlan($tag, 10);
    gleich(12, $plan['von']);
    gleich(10, $plan['auf']);
    gleich([$ohne[1], $ohne[0]], redWeichen($plan), 'zuerst die Notplätze, der zuletzt vergebene zuerst');
    gleich(['not', 'not'], array_column($plan['weichen'], 'art'));

    $weg = $nb->plaetzeAendern($tag, 10, $plan['lage'], zeit('2026-12-02 08:00'));
    gleich([$ohne[1], $ohne[0]], redWeichen(['weichen' => $weg]));
    gleich(10, (int) $nb->tagNachId($tag)['plaetze']);
    gleich('weggefallen', redStand($nb, $tag, $ohne[0]));
    gleich('weggefallen', redStand($nb, $tag, $ohne[1]));
    gleich(10, count(mitPlatz($nb, $tag, 'sicher')), 'die sicheren Plätze bleiben');
    gleich(0, $nb->frei($nb->tagNachId($tag)));

    // Reicht die Zahl, ändert sie wie bisher nur die freien Plätze, ohne Warnung und ohne Verlauf.
    $nb->plaetzeAendern($tag, 11);
    gleich(1, $nb->frei($nb->tagNachId($tag)));
    gleich([], $nb->reduzierPlan($tag, 10)['weichen'], 'bei 10 belegten und 10 Plätzen weicht niemand');
});

test('Reichen die Notplätze nicht, weichen auch sichere Plätze, der zuletzt vergebene zuerst', function (): void {
    [$nb, $tag, $sichere, $ohne] = redTag();
    $plan = $nb->reduzierPlan($tag, 8);
    gleich([$ohne[1], $ohne[0], $sichere[9], $sichere[8]], redWeichen($plan), 'erst die Notplätze, dann die sicheren, die zuletzt vergebenen');
    gleich(['not', 'not', 'sicher', 'sicher'], array_column($plan['weichen'], 'art'));

    // Ein sicherer Platz, der abgegeben und wieder genommen wurde, ist zuletzt vergeben.
    [$nb, $tag, $sichere, $ohne] = redTag();
    $nb->schritt($tag, $sichere[2], 'abgabe', 'eltern', zeit('2026-12-02 07:50'), '198.51.100.6');
    $nb->schritt($tag, $sichere[2], 'notplatz', 'eltern', zeit('2026-12-02 07:51'), '198.51.100.6');
    gleich('sicher', redStand($nb, $tag, $sichere[2]), 'er bleibt ein sicherer Platz');
    $plan = $nb->reduzierPlan($tag, 9);
    gleich([$ohne[1], $ohne[0], $sichere[2]], redWeichen($plan));
    $nb->plaetzeAendern($tag, 9, $plan['lage'], zeit('2026-12-02 08:00'));
    gleich('weggefallen', redStand($nb, $tag, $sichere[2]));
    gleich(9, count(mitPlatz($nb, $tag, 'sicher')));

    // Die kleinste Zahl bleibt 1.
    wirft(function () use ($nb, $tag): void {
        $nb->plaetzeAendern($tag, 0, 'egal');
    }, 'null Plätze');
});

test('Hat sich zwischen Warnung und Bestätigung etwas geändert, wird nichts reduziert', function (): void {
    // Ein Kind gibt seinen Notplatz ab: es weicht nur noch eins.
    [$nb, $tag, , $ohne] = redTag();
    $plan = $nb->reduzierPlan($tag, 10);
    $nb->schritt($tag, $ohne[1], 'abgabe', 'eltern', zeit('2026-12-02 07:55'), '198.51.100.5');
    $text = wirft(function () use ($nb, $tag, $plan): void {
        $nb->plaetzeAendern($tag, 10, $plan['lage'], zeit('2026-12-02 08:00'));
    }, 'alte Lage');
    wahr(strpos($text, 'Seit der Warnung hat sich etwas geändert') === 0, $text);
    gleich(12, (int) $nb->tagNachId($tag)['plaetze']);
    gleich('not', redStand($nb, $tag, $ohne[0]));
    gleich([$ohne[0]], redWeichen($nb->reduzierPlan($tag, 10)), 'die neue Warnung nennt das neue Bild');

    // Gleich viele Plätze, aber ein anderes Kind: auch dann nicht.
    [$nb, $tag, , $ohne] = redTag();
    $plan = $nb->reduzierPlan($tag, 10);
    $nb->weitergeben($tag, $ohne[1], $ohne[2], 'eltern', zeit('2026-12-02 07:55'), '198.51.100.5');
    wirft(function () use ($nb, $tag, $plan): void {
        $nb->plaetzeAendern($tag, 10, $plan['lage'], zeit('2026-12-02 08:00'));
    }, 'anderes Kind');
    gleich(12, (int) $nb->tagNachId($tag)['plaetze']);
    gleich([$ohne[2], $ohne[0]], redWeichen($nb->reduzierPlan($tag, 10)));

    // Eine Lage für eine andere Zahl gilt nicht.
    [$nb, $tag] = redTag();
    $plan = $nb->reduzierPlan($tag, 10);
    wirft(function () use ($nb, $tag, $plan): void {
        $nb->plaetzeAendern($tag, 9, $plan['lage'], zeit('2026-12-02 08:00'));
    }, 'andere Zahl');
    gleich(12, (int) $nb->tagNachId($tag)['plaetze']);
});

test('Eltern: ein weggefallener Platz lässt sich nicht wieder nehmen, auch nicht im Anmelden; nur die Leitung gibt ihn zurück', function (): void {
    [$nb, $tag, , $ohne] = redTag();
    $plan = $nb->reduzierPlan($tag, 10);
    $nb->plaetzeAendern($tag, 10, $plan['lage'], zeit('2026-12-02 08:00'));
    $nb->plaetzeAendern($tag, 12); // es wird wieder Platz frei
    gleich(2, $nb->frei($nb->tagNachId($tag)));
    $text = wirft(function () use ($nb, $tag, $ohne): void {
        $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 08:10'), '198.51.100.4');
    }, 'wieder nehmen');
    wahr(strpos($text, 'weil Personal fehlt') !== false, $text);
    wahr(!$nb->darfWiederNehmen($nb->tagNachId($tag), $ohne[0]), 'kein „Platz doch wieder nehmen“');
    $verlauf = $nb->verlauf($tag);
    wirft(function () use ($nb, $verlauf, $ohne): void {
        $nb->zurueck((int) $verlauf[0]['id'], 'eltern', [$ohne[0], $ohne[1]], zeit('2026-12-02 08:11'), '198.51.100.4');
    }, 'Eltern nehmen das Reduzieren nicht zurück');
    wirft(function () use ($nb, $tag, $ohne): void {
        $nb->weitergeben($tag, mitPlatz($nb, $tag, 'sicher')[0], $ohne[0], 'eltern', zeit('2026-12-02 08:12'), '198.51.100.7');
    }, 'auch kein Weitergeben an das Kind');
    gleich('weggefallen', redStand($nb, $tag, $ohne[0]));
    gleich(0, count(array_filter($nb->weitergabeZiele($nb->tagNachId($tag)), static function (array $k) use ($ohne): bool {
        return (int) $k['id'] === $ohne[0];
    })), 'nicht unter den Zielen fürs Weitergeben');
    // Die Leitung kann einem Kind einzeln wieder einen Platz geben.
    $nb->schritt($tag, $ohne[0], 'notplatz', 'leitung', zeit('2026-12-02 08:15'));
    gleich('not', redStand($nb, $tag, $ohne[0]));

    // Im Anmelden („Losen“): kein Anmelden für einen weggefallenen Platz.
    $nb = neueApp();
    beispielKinder($nb);
    $nb->setzeVergabe('losen', 60);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 10, zeit('2026-12-02 07:30'));
    $sichere = redSichereReihe($nb, $tag);
    $plan = $nb->reduzierPlan($tag, 9);
    gleich([$sichere[9]], redWeichen($plan));
    $nb->plaetzeAendern($tag, 9, $plan['lage'], zeit('2026-12-02 07:35'));
    $nb->plaetzeAendern($tag, 10);
    wahr($nb->anmeldenLaeuft($nb->tagNachId($tag)));
    $text = wirft(function () use ($nb, $tag, $sichere): void {
        $nb->anmelden($tag, $sichere[9], zeit('2026-12-02 07:40'), '198.51.100.8');
    }, 'anmelden');
    wahr(strpos($text, 'weil Personal fehlt') !== false, $text);
    wirft(function () use ($nb, $tag, $sichere): void {
        $nb->schritt($tag, $sichere[9], 'notplatz', 'eltern', zeit('2026-12-02 07:41'), '198.51.100.8');
    }, 'im Anmelden wieder nehmen');
});

test('Verlauf: ein Eintrag für das Reduzieren; Zurücknehmen stellt Zahl und Plätze mit ihrer Art wieder her', function (): void {
    [$nb, $tag, $sichere, $ohne] = redTag();
    $plan = $nb->reduzierPlan($tag, 9);
    $nb->plaetzeAendern($tag, 9, $plan['lage'], zeit('2026-12-02 08:00'));

    $eintraege = array_values(array_filter($nb->verlauf($tag), static function (array $e): bool {
        return ($e['teil'] ?? false) !== true;
    }));
    $eintrag = $eintraege[0];
    wahr(isset($eintrag['reduziert']), 'der neueste Eintrag ist das Reduzieren');
    gleich(12, $eintrag['reduziert']['von']);
    gleich(9, $eintrag['reduziert']['auf']);
    gleich(['not', 'not', 'sicher'], array_column($eintrag['reduziert']['kinder'], 'art'));
    gleich(true, $eintrag['neuester']);
    gleich('leitung', (string) $eintrag['wer']);
    gleich(null, $eintrag['ip'], 'ein Schritt der Leitung hat keine IP');
    gleich(3, count($eintraege), 'zwei Notplätze, ein Eintrag für das Reduzieren, nichts doppelt');

    // Hat sich die Zahl seitdem geändert, sagt die App es klar und ändert nichts.
    $nb->plaetzeAendern($tag, 10);
    $teil = $nb->verlauf($tag)[0]; // irgendeine Zeile des Schritts
    $text = wirft(function () use ($nb, $teil): void {
        $nb->zurueck((int) $teil['id'], 'leitung', [], zeit('2026-12-02 08:05'));
    }, 'Zahl geändert');
    wahr(strpos($text, 'Die Platzzahl ist seit dem Reduzieren geändert (jetzt 10)') === 0, $text);
    gleich('weggefallen', redStand($nb, $tag, $sichere[9]));
    $nb->plaetzeAendern($tag, 9);
    $nb->zurueck((int) $teil['id'], 'leitung', [], zeit('2026-12-02 08:06'));
    gleich(12, (int) $nb->tagNachId($tag)['plaetze'], 'mit der reduzierten Zahl geht es');
    gleich('not', redStand($nb, $tag, $ohne[0]));
});

test('Zurücknehmen als Ganzes, auch über eine beliebige Zeile des Schritts; ein neuerer Schritt eines Kindes geht vor', function (): void {
    [$nb, $tag, $sichere, $ohne] = redTag();
    $vorherSicher = mitPlatz($nb, $tag, 'sicher');
    $vorherNot = mitPlatz($nb, $tag, 'not');
    $plan = $nb->reduzierPlan($tag, 9);
    $nb->plaetzeAendern($tag, 9, $plan['lage'], zeit('2026-12-02 08:00'));

    // Ein neuerer Schritt für eines der Kinder: erst der muss zurück.
    $nb->plaetzeAendern($tag, 10);
    $nb->schritt($tag, $ohne[0], 'notplatz', 'leitung', zeit('2026-12-02 08:06'));
    $neu = (int) $nb->verlauf($tag)[0]['id'];
    $zeile = 0;
    foreach ($nb->verlauf($tag) as $e) {
        if (Notbetreuung::reduziertTeile((string) $e['aktion']) !== null && (int) $e['kind_id'] === $sichere[9]) {
            $zeile = (int) $e['id'];
        }
    }
    wahr($zeile > 0);
    $text = wirft(function () use ($nb, $zeile): void {
        $nb->zurueck($zeile, 'leitung', [], zeit('2026-12-02 08:07'));
    }, 'neuerer Schritt');
    wahr(strpos($text, 'gibt es einen neueren Schritt') !== false, $text);
    $nb->zurueck($neu, 'leitung', [], zeit('2026-12-02 08:08'));
    $nb->plaetzeAendern($tag, 9);

    // Jetzt geht es, über die Zeile des sicheren Platzes (nicht die erste).
    $nb->zurueck($zeile, 'leitung', [], zeit('2026-12-02 08:10'));
    gleich(12, (int) $nb->tagNachId($tag)['plaetze'], 'die Zahl ist wieder die alte');
    gleich($vorherSicher, mitPlatz($nb, $tag, 'sicher'), 'die sicheren Plätze sind wieder sicher');
    gleich($vorherNot, mitPlatz($nb, $tag, 'not'), 'die Notplätze sind wieder Notplätze');
    gleich(0, $nb->frei($nb->tagNachId($tag)));
    foreach ($nb->verlauf($tag) as $e) {
        if (Notbetreuung::reduziertTeile((string) $e['aktion']) !== null) {
            gleich(1, (int) $e['zurueck'], 'jede Zeile des Schritts ist zurückgenommen');
            gleich('leitung', (string) $e['zurueck_wer']);
        }
    }
    wirft(function () use ($nb, $zeile): void {
        $nb->zurueck($zeile, 'leitung', [], zeit('2026-12-02 08:11'));
    }, 'nicht zweimal');
    // Danach geht das Reduzieren wieder, mit neuer Warnung.
    $plan = $nb->reduzierPlan($tag, 11);
    $nb->plaetzeAendern($tag, 11, $plan['lage'], zeit('2026-12-02 08:12'));
    gleich([$ohne[1]], mitPlatz($nb, $tag, 'weggefallen'));
});

test('Gesperrter, gezählter Tag: nach dem Reduzieren und nach dem Zurücknehmen stimmt die Zählung', function (): void {
    [$nb, $tag, $sichere, $ohne] = redTag();
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    $mit = mitPlatz($nb, $tag);
    foreach ($mit as $id) {
        gleich(1.0, zaehler($nb, $id), 'gezählt');
    }
    $plan = $nb->reduzierPlan($tag, 9);
    $nb->plaetzeAendern($tag, 9, $plan['lage'], zeit('2026-12-02 10:00'));
    $tagNeu = $nb->tagNachId($tag);
    gleich('gesperrt', (string) $tagNeu['status'], 'der Tag bleibt gesperrt');
    gleich(1, (int) $tagNeu['gezaehlt'], 'und gezählt');
    foreach ([$ohne[0], $ohne[1], $sichere[9]] as $id) {
        gleich(0.0, zaehler($nb, $id), 'ein weggefallener Platz zählt nicht, auch kein sicherer');
        gleich(null, $nb->kind($id)['letzter_platz']);
    }
    foreach (mitPlatz($nb, $tag) as $id) {
        gleich(1.0, zaehler($nb, $id), 'die anderen zählen weiter');
    }
    gleich(9, count(mitPlatz($nb, $tag)));

    $zeile = (int) $nb->verlauf($tag)[0]['id'];
    $nb->zurueck($zeile, 'leitung', [], zeit('2026-12-02 10:05'));
    foreach ($mit as $id) {
        gleich(1.0, zaehler($nb, $id), 'nach dem Zurücknehmen zählt jeder wieder einmal');
        gleich('2026-12-02', $nb->kind($id)['letzter_platz']);
    }
    gleich(1, (int) $nb->tagNachId($tag)['gezaehlt']);

    // Am Abend geschlossen: dasselbe.
    $nb->wiederOeffnen($tag, zeit('2026-12-02 10:10'));
    $nb->schliessen(zeit('2026-12-03 18:30'), 1765000000);
    gleich('geschlossen', (string) $nb->tagNachId($tag)['status']);
    $plan = $nb->reduzierPlan($tag, 11);
    $nb->plaetzeAendern($tag, 11, $plan['lage'], zeit('2026-12-03 19:00'));
    gleich(0.0, zaehler($nb, $ohne[1]));
    gleich(1.0, zaehler($nb, $ohne[0]));
});

// ---------------------------------------------------------------- Seiten

/** Leitung angemeldet, Ü3 mit 12 Plätzen ausgelöst, die Eltern zweier Kinder nehmen die Notplätze. */
function redSeiten(string $cgi): array
{
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '12']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    gleich(2, count($ohne), 'zwölf Kinder in Ü3');
    foreach ([0, 1] as $i) {
        $app->schicken('e' . $i, $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[$i]]]);
        $app->schicken('e' . $i, $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[$i]]);
    }
    gleich(0, $app->nb()->frei($app->nb()->tagNachId($tagId)), 'alle Plätze belegt');
    return [$app, $datum, $link, $tagId, $ohne];
}

/** Der Wert eines versteckten Feldes im Warnkasten. */
function redLage(string $text): string
{
    $start = strpos($text, 'class="bestaetigen reduzieren"');
    if ($start === false || preg_match('/name="lage" value="([^"]*)"/', substr($text, $start), $m) !== 1) {
        throw new Fehlschlag('Kein Warnkasten mit Lage auf der Seite');
    }
    return html_entity_decode($m[1], ENT_QUOTES);
}

test('Seiten: „Ändern“ unter die belegten zeigt die Warnung mit den Kindern; erst „Trotzdem reduzieren“ ändert, „Abbrechen“ führt zurück', function (): void {
    $cgi = redCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, , $tagId, $ohne] = redSeiten($cgi);
    $adresse = '/admin?seite=tag&datum=' . $datum;
    $nb = $app->nb();
    $namen = array_map(static function (int $id) use ($nb): string {
        return nb_kindname($nb->kind($id));
    }, $ohne);

    $seite = $app->schicken('l', $adresse, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '10']);
    $text = $seite['text'];
    enthaelt('Achtung: Alle Plätze sind bereits belegt.', $text);
    enthaelt('Bei 10 Plätzen verlieren diese Kinder ihren Platz: ' . e($namen[1]) . ' (Füchse), ' . e($namen[0]) . ' (Füchse).', $text);
    enthaeltNicht('Davon mit sicherem Platz', $text, 'nur Notplätze weichen');
    enthaelt('Trotzdem reduzieren', $text);
    enthaelt('>Abbrechen</a>', $text);
    enthaelt('href="/admin?seite=tag&amp;datum=' . $datum . '"', $text);
    enthaeltNicht('class="meldung fehler"', $text, 'die Warnung steht im Kasten, nicht als Fehler');
    gleich(12, (int) $app->nb()->tagNachId($tagId)['plaetze'], 'noch nichts geändert');
    gleich(12, count(mitPlatz($app->nb(), $tagId)));

    // Abbrechen: die Seite ohne Warnung, nichts geändert.
    $text = $app->anfrage('l', 'GET', $adresse)['text'];
    enthaeltNicht('Achtung: Alle Plätze sind bereits belegt.', $text);

    // Bei 9 Plätzen weicht auch ein sicherer Platz: die Warnung nennt ihn eigens.
    $seite = $app->schicken('l', $adresse, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '9']);
    $plan = $app->nb()->reduzierPlan($tagId, 9);
    $sicher = nb_kindname($plan['weichen'][2]);
    enthaelt('Davon mit sicherem Platz: ' . e($sicher) . ' (Füchse).', $seite['text']);
    gleich($plan['lage'], redLage($seite['text']), 'die Bestätigung trägt die gezeigte Lage mit');

    // Trotzdem reduzieren
    $seite = $app->schicken('l', $adresse, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '9', 'lage' => redLage($seite['text'])]);
    enthaelt('Die Plätze sind auf 9 reduziert. Den Platz verloren haben: ' . e($namen[1]) . ', ' . e($namen[0]) . ', ' . e($sicher) . ' (sicherer Platz).', $seite['text']);
    gleich(9, (int) $app->nb()->tagNachId($tagId)['plaetze']);
    gleich(3, count(mitPlatz($app->nb(), $tagId, 'weggefallen')));
    enthaelt('<span class="marke weggefallen">Platz gestrichen</span>', $seite['text']);
    enthaelt('Plätze von 12 auf 9 reduziert, weil Personal fehlt: <strong>' . e($namen[1]) . '</strong> (Füchse, Notplatz)', $seite['text']);
    enthaelt('<strong>' . e($sicher) . '</strong> (Füchse, sicherer Platz)', $seite['text']);
    gleich(1, substr_count($seite['text'], 'reduziert, weil Personal fehlt'), 'ein Eintrag im Verlauf');

    // Rückgängig im Verlauf nimmt alles zurück.
    $zeile = 0;
    foreach ($app->nb()->verlauf($tagId) as $e) {
        if (isset($e['reduziert'])) {
            $zeile = (int) $e['id'];
        }
    }
    enthaelt('name="verlauf_id" value="' . $zeile . '"', $seite['text'], 'der Knopf „Rückgängig“ am Eintrag');
    $seite = $app->schicken('l', $adresse, ['aktion' => 'zurueck', 'seite' => 'tag', 'datum' => $datum, 'verlauf_id' => (string) $zeile]);
    enthaelt('class="meldung ok"', $seite['text']);
    gleich(12, (int) $app->nb()->tagNachId($tagId)['plaetze']);
    gleich(12, count(mitPlatz($app->nb(), $tagId)));
    gleich(10, count(mitPlatz($app->nb(), $tagId, 'sicher')));
});

test('Seiten: hat sich zwischen Warnung und Klick etwas geändert, kommt die Warnung neu und nichts ist geändert', function (): void {
    $cgi = redCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, $link, $tagId, $ohne] = redSeiten($cgi);
    $adresse = '/admin?seite=tag&datum=' . $datum;
    $seite = $app->schicken('l', $adresse, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '10']);
    $lage = redLage($seite['text']);
    // Inzwischen gibt ein Kind seinen Notplatz ab: jetzt weicht nur noch eins.
    $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[1]]);
    gleich(11, count(mitPlatz($app->nb(), $tagId)));

    $seite = $app->schicken('l', $adresse, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '10', 'lage' => $lage]);
    enthaelt('Seit der Warnung hat sich etwas geändert. Es ist nichts reduziert.', $seite['text']);
    enthaelt('Achtung: Alle Plätze sind bereits belegt.', $seite['text'], 'die Warnung kommt neu');
    gleich($app->nb()->reduzierPlan($tagId, 10)['lage'], redLage($seite['text']), 'mit der neuen Lage');
    gleich(12, (int) $app->nb()->tagNachId($tagId)['plaetze'], 'nichts geändert');
    gleich(0, count(mitPlatz($app->nb(), $tagId, 'weggefallen')));
    gleich('not', redStand($app->nb(), $tagId, $ohne[0]));
});

test('Seiten: ohne Formular-Schutz oder ohne Anmeldung wird nichts gespeichert', function (): void {
    $cgi = redCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, , $tagId] = redSeiten($cgi);
    $lage = $app->nb()->reduzierPlan($tagId, 10)['lage'];
    $felder = ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '10', 'lage' => $lage];

    $antwort = $app->anfrage('l', 'POST', '/admin', $felder);
    gleich(303, $antwort['status']);
    gleich(12, (int) $app->nb()->tagNachId($tagId)['plaetze'], 'ohne Formular-Schutz');
    $antwort = $app->anfrage('l', 'POST', '/admin', $felder + ['schutz' => str_repeat('0', 64)]);
    gleich(12, (int) $app->nb()->tagNachId($tagId)['plaetze'], 'mit falschem Formular-Schutz');

    $seite = $app->schicken('fremd', '/admin', $felder);
    gleich(12, (int) $app->nb()->tagNachId($tagId)['plaetze'], 'ohne Anmeldung');
    enthaeltNicht('Achtung: Alle Plätze sind bereits belegt.', $seite['text']);
    gleich(12, count(mitPlatz($app->nb(), $tagId)));

    // Auch die Warnung zeigt die Seite nur der Leitung.
    $text = $app->anfrage('fremd', 'GET', '/admin?seite=tag&datum=' . $datum . '&reduzieren=' . $tagId . '&auf=10')['text'];
    enthaeltNicht('Achtung: Alle Plätze sind bereits belegt.', $text);
});

test('Seiten: Eltern sehen bei „Mein Kind“, dass die Leitung den Platz streichen musste, und können ihn nicht wieder nehmen', function (): void {
    $cgi = redCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, $link, $tagId, $ohne] = redSeiten($cgi);
    $adresse = '/admin?seite=tag&datum=' . $datum;
    $seite = $app->schicken('l', $adresse, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '11']);
    $app->schicken('l', $adresse, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '11', 'lage' => redLage($seite['text'])]);
    gleich([$ohne[1]], mitPlatz($app->nb(), $tagId, 'weggefallen'));
    // Wieder ein Platz frei: trotzdem kein Knopf und kein Wiedernehmen.
    $app->schicken('l', $adresse, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'plaetze' => '12']);
    gleich(1, $app->nb()->frei($app->nb()->tagNachId($tagId)));

    $text = $app->anfrage('e1', 'GET', $link)['text'];
    $mein = substr($text, (int) strpos($text, '<section class="karte mein">'), (int) strpos($text, '<div class="listen">') - (int) strpos($text, '<section class="karte mein">'));
    enthaelt(e(Ansicht::WEGGEFALLEN_SATZ), $mein);
    enthaelt('<span class="marke weggefallen">Platz gestrichen</span>', $mein);
    enthaeltNicht('Platz doch wieder nehmen', $mein);
    enthaeltNicht('Freien Platz nehmen', $mein);
    enthaeltNicht('Platz abgeben', $mein);

    $seite = $app->schicken('e1', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[1]]);
    enthaelt('weil Personal fehlt', $seite['text']);
    gleich('weggefallen', redStand($app->nb(), $tagId, $ohne[1]), 'der Server lehnt ab');

    // Die Leitung sieht „Platz gestrichen“ und kann einzeln einen Platz geben.
    $text = $app->anfrage('l', 'GET', $adresse)['text'];
    enthaelt('<span class="marke weggefallen">Platz gestrichen</span>', $text);
    // Fragen und Antworten nennen die Regel.
    enthaelt('Was passiert, wenn die Kita Plätze streichen muss?', $app->anfrage('e1', 'GET', $link)['text']);
});
