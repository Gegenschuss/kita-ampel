<?php
// Platz direkt an ein bestimmtes Kind weitergeben.
//
// - Der Platz wechselt in einem Schritt: das andere Kind hat ihn, das eigene „Platz abgegeben“, frei bleibt gleich.
// - Nicht an Kinder mit Platz, abwesende, gestrichene, ausgetragene, aus dem anderen Bereich; nicht nach dem Sperren.
// - Zählen: das andere Kind +1, das abgebende 0.
// - Die Leitung sieht den Schritt im Verlauf („von … an …“), nimmt ihn zurück und gibt selbst weiter.
// - Sind die Namen versteckt: Vorname + Gruppe eintippen, Bremse wie dort.
//
// Nur erfundene Namen.

declare(strict_types=1);

function weiterCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

function weiterStand(Notbetreuung $nb, int $tagId, int $kindId): string
{
    foreach ($nb->uebersicht($nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((int) $kind['id'] === $kindId) {
            return (string) $kind['stand'];
        }
    }
    return '';
}

/** U3 mit 12 Plätzen (10 sicher, 2 Notplätze frei), Ü3 mit 4 Plätzen. */
function weiterTag(): array
{
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $jetzt = zeit('2026-12-02 09:00');
    $tagU3 = $nb->ausloesen('2026-12-02', 'U3', 12, $jetzt);
    $tagUe3 = $nb->ausloesen('2026-12-02', 'UE3', 4, $jetzt);
    return [$nb, $ids, $tagU3, $tagUe3, $jetzt];
}

test('Weitergeben: das andere Kind hat den Platz, das eigene „Platz abgegeben“, die freien Plätze bleiben gleich', function (): void {
    [$nb, , $tagU3, , $jetzt] = weiterTag();
    $sicher = mitPlatz($nb, $tagU3, 'sicher');
    $ohne = mitPlatz($nb, $tagU3, 'ohne');
    $frei = $nb->frei($nb->tagNachId($tagU3));
    gleich(2, $frei);

    $nb->weitergeben($tagU3, $sicher[0], $ohne[0], 'eltern', $jetzt);
    gleich('abgegeben', weiterStand($nb, $tagU3, $sicher[0]), 'Das eigene Kind');
    gleich('not', weiterStand($nb, $tagU3, $ohne[0]), 'Das andere Kind hat den Platz (als Notplatz)');
    gleich($frei, $nb->frei($nb->tagNachId($tagU3)), 'Freie Plätze unverändert');
    gleich(10, count(mitPlatz($nb, $tagU3)), 'Belegt unverändert');

    // Auch wenn kein Platz frei ist: der Platz ist nie frei, niemand kommt dazwischen.
    $nb->schritt($tagU3, $ohne[1], 'notplatz', 'eltern', $jetzt);
    $nb->schritt($tagU3, $ohne[2], 'notplatz', 'eltern', $jetzt);
    gleich(0, $nb->frei($nb->tagNachId($tagU3)));
    $nb->weitergeben($tagU3, $sicher[1], $ohne[3], 'eltern', $jetzt);
    gleich('not', weiterStand($nb, $tagU3, $ohne[3]));
    gleich(0, $nb->frei($nb->tagNachId($tagU3)), 'Weiter 0 frei');

    // Ein Notplatz lässt sich genauso weitergeben.
    $nb->weitergeben($tagU3, $ohne[1], $ohne[4], 'eltern', $jetzt);
    gleich('abgegeben', weiterStand($nb, $tagU3, $ohne[1]));
    gleich('not', weiterStand($nb, $tagU3, $ohne[4]));

    // Wer den Platz bekommen hat, kann ihn wie jeden anderen abgeben: dann wird er ein freier Notplatz.
    $nb->schritt($tagU3, $ohne[0], 'abgabe', 'eltern', $jetzt);
    gleich(1, $nb->frei($nb->tagNachId($tagU3)));
    // Ein Kind, das abgegeben hat, kann auch wieder etwas bekommen.
    $nb->weitergeben($tagU3, $sicher[2], $ohne[0], 'eltern', $jetzt);
    gleich('not', weiterStand($nb, $tagU3, $ohne[0]));
});

test('Weitergeben geht nicht an Kinder mit Platz, abwesende, gestrichene, ausgetragene, aus dem anderen Bereich; nicht nach dem Sperren', function (): void {
    [$nb, $ids, $tagU3, $tagUe3, $jetzt] = weiterTag();
    $sicher = mitPlatz($nb, $tagU3, 'sicher');
    $ohne = mitPlatz($nb, $tagU3, 'ohne');

    wahr(strpos(wirft(function () use ($nb, $tagU3, $sicher, $jetzt) {
        $nb->weitergeben($tagU3, $sicher[0], $sicher[1], 'eltern', $jetzt);
    }), 'hat schon einen Platz') !== false, 'Kind mit Platz');

    wirft(function () use ($nb, $tagU3, $sicher, $ids, $jetzt) {
        $nb->weitergeben($tagU3, $sicher[0], $ids['fuechse'][0], 'eltern', $jetzt);
    }, 'Anderer Bereich');
    wirft(function () use ($nb, $tagU3, $sicher, $jetzt) {
        $nb->weitergeben($tagU3, $sicher[0], $sicher[0], 'eltern', $jetzt);
    }, 'An sich selbst');
    wirft(function () use ($nb, $tagU3, $sicher, $jetzt) {
        $nb->weitergeben($tagU3, $sicher[0], 999999, 'eltern', $jetzt);
    }, 'Kind gibt es nicht');
    wirft(function () use ($nb, $tagU3, $ohne, $jetzt) {
        $nb->weitergeben($tagU3, $ohne[0], $ohne[1], 'eltern', $jetzt);
    }, 'Ohne eigenen Platz nichts weiterzugeben');

    // abwesend (Kalender der Leitung)
    $nb->abwesenheitSetzen($ohne[0], '2026-12-02', '2026-12-02', 'abwesend');
    wahr(strpos(wirft(function () use ($nb, $tagU3, $sicher, $ohne, $jetzt) {
        $nb->weitergeben($tagU3, $sicher[0], $ohne[0], 'eltern', $jetzt);
    }), 'abwesend') !== false, 'Abwesend');

    // gestrichen: erst Notplatz, dann von der Leitung gestrichen
    $nb->schritt($tagU3, $ohne[1], 'notplatz', 'leitung', $jetzt);
    $nb->schritt($tagU3, $ohne[1], 'streichen', 'leitung', $jetzt);
    wahr(strpos(wirft(function () use ($nb, $tagU3, $sicher, $ohne, $jetzt) {
        $nb->weitergeben($tagU3, $sicher[0], $ohne[1], 'leitung', $jetzt);
    }), 'gestrichen') !== false, 'Gestrichen, auch für die Leitung');

    // ausgetragen
    $kind = $nb->kind($ohne[2]);
    $nb->kindAendern($ohne[2], (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    wirft(function () use ($nb, $tagU3, $sicher, $ohne, $jetzt) {
        $nb->weitergeben($tagU3, $sicher[0], $ohne[2], 'eltern', $jetzt);
    }, 'Ausgetragen');

    // Die Auswahl zeigt genau die erlaubten Kinder.
    $ziele = array_map(static function (array $k): int {
        return (int) $k['id'];
    }, $nb->weitergabeZiele($nb->tagNachId($tagU3), $sicher[0]));
    sort($ziele);
    gleich(array_values(array_slice($ohne, 3)), $ziele, 'Nur Kinder ohne Platz, nicht abwesend, nicht gestrichen, nicht ausgetragen');

    // Nichts davon hat etwas geändert.
    gleich($sicher, mitPlatz($nb, $tagU3, 'sicher'));

    // Nach dem Sperren: weder Eltern noch Leitung
    $nb->sperren($tagU3, zeit('2026-12-02 12:00'));
    foreach (['eltern', 'leitung'] as $rolle) {
        wahr(strpos(wirft(function () use ($nb, $tagU3, $sicher, $ohne, $rolle) {
            $nb->weitergeben($tagU3, $sicher[0], $ohne[3], $rolle, zeit('2026-12-02 12:05'));
        }), 'gesperrt oder geschlossen') !== false, 'Gesperrt: ' . $rolle);
    }
    // Nach dem Schließen am Abend genauso
    $nb->schliessen(zeit('2026-12-02 18:05'));
    gleich('geschlossen', (string) $nb->tagNachId($tagUe3)['status']);
    $ue3 = mitPlatz($nb, $tagUe3, 'sicher');
    $ue3Ohne = mitPlatz($nb, $tagUe3, 'ohne');
    wirft(function () use ($nb, $tagUe3, $ue3, $ue3Ohne) {
        $nb->weitergeben($tagUe3, $ue3[0], $ue3Ohne[0], 'leitung', zeit('2026-12-02 18:10'));
    }, 'Geschlossen');
});

test('Zählen: das Kind, das den Platz bekommt, +1; das abgebende 0', function (): void {
    // Klein, damit „beim nächsten Mal vorn“ eindeutig ist: 3 Kinder, 2 Plätze.
    $nb = neueApp();
    beispielKinder($nb, 3, 0, 0);
    $jetzt = zeit('2026-12-02 09:00');
    $tagU3 = $nb->ausloesen('2026-12-02', 'U3', 2, $jetzt);
    $sicher = mitPlatz($nb, $tagU3, 'sicher');
    $ohne = mitPlatz($nb, $tagU3, 'ohne');
    $nb->weitergeben($tagU3, $sicher[0], $ohne[0], 'eltern', $jetzt);
    $nb->schliessen(zeit('2026-12-02 18:00'));
    gleich(0.0, zaehler($nb, $sicher[0]), 'Das abgebende Kind zählt nicht');
    gleich(1.0, zaehler($nb, $ohne[0]), 'Das andere Kind zählt wie bei einem Notplatz');
    gleich(1.0, zaehler($nb, $sicher[1]), 'Die übrigen wie immer');
    gleich('2026-12-02', (string) $nb->kind($ohne[0])['letzter_platz']);
    gleich(null, $nb->kind($sicher[0])['letzter_platz']);

    // Beim nächsten Mal ist das abgebende Kind vorn.
    $tag2 = $nb->ausloesen('2026-12-03', 'U3', 1, zeit('2026-12-03 08:00'));
    gleich([$sicher[0]], mitPlatz($nb, $tag2, 'sicher'), 'Wer abgegeben hat, ist beim nächsten Mal vorn');
});

test('Leitung: ein Eintrag „von … an …“ im Verlauf; Zurücknehmen stellt beide Kinder wie vorher; Eltern können es nicht', function (): void {
    [$nb, , $tagU3, , $jetzt] = weiterTag();
    $sicher = mitPlatz($nb, $tagU3, 'sicher');
    $ohne = mitPlatz($nb, $tagU3, 'ohne');
    $nb->weitergeben($tagU3, $sicher[0], $ohne[0], 'eltern', $jetzt);

    $verlauf = $nb->verlauf($tagU3);
    gleich(2, count($verlauf), 'Zwei Zeilen im Verlauf');
    $geber = $verlauf[1];
    gleich('weitergabe', (string) $geber['aktion']);
    gleich(nb_kindname($nb->kind($ohne[0])), (string) $geber['an_name'], 'Der Eintrag kennt das andere Kind');
    gleich(true, $geber['neuester']);
    gleich(true, $verlauf[0]['teil'] ?? false, 'Der zweite Teil wird nicht eigens gezeigt');

    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-02', '2026-12-02', null);
    enthaeltWeiter('Platz direkt weitergegeben von <strong>' . nb_kindname($nb->kind($sicher[0])) . '</strong> (', $html);
    enthaeltWeiter(') an <strong>' . nb_kindname($nb->kind($ohne[0])) . '</strong> (', $html);
    gleich(1, substr_count($html, 'Platz direkt weitergegeben'), 'Ein Eintrag');
    gleich(1, substr_count($html, 'name="verlauf_id" value="' . (int) $geber['id'] . '"'), 'Mit Rückgängig');

    // Eltern nehmen ihn nicht zurück, auch nicht über die Zeile ihres Kindes
    foreach ($verlauf as $zeile) {
        wahr(strpos(wirft(function () use ($nb, $zeile, $sicher, $ohne, $jetzt) {
            $nb->zurueck((int) $zeile['id'], 'eltern', [$sicher[0], $ohne[0]], $jetzt);
        }), 'nur die Leitung') !== false, 'Eltern');
    }

    // Hat das andere Kind danach einen neueren Schritt, kommt zuerst der dran.
    $nb->schritt($tagU3, $ohne[0], 'abgabe', 'eltern', $jetzt);
    wirft(function () use ($nb, $geber, $jetzt) {
        $nb->zurueck((int) $geber['id'], 'leitung', [], $jetzt);
    }, 'Neuerer Schritt');
    $neu = $nb->verlauf($tagU3);
    gleich(false, $neu[1]['neuester'], 'Der Knopf fehlt, solange es einen neueren Schritt gibt');
    $nb->zurueck((int) $neu[0]['id'], 'leitung', [], $jetzt);

    // Jetzt: beide wie vorher
    $nb->zurueck((int) $geber['id'], 'leitung', [], $jetzt);
    gleich('sicher', weiterStand($nb, $tagU3, $sicher[0]), 'Das abgebende Kind hat seinen sicheren Platz wieder');
    gleich('ohne', weiterStand($nb, $tagU3, $ohne[0]), 'Das andere Kind ist wieder ohne Platz');
    gleich($sicher, mitPlatz($nb, $tagU3, 'sicher'));
    gleich(2, $nb->frei($nb->tagNachId($tagU3)));
    foreach ($nb->verlauf($tagU3) as $zeile) {
        if (in_array((string) $zeile['aktion'], ['weitergabe', 'erhalten'], true)) {
            gleich(1, (int) $zeile['zurueck'], 'Beide Teile zurückgenommen');
        }
    }
    // Über den zweiten Teil geht es auch, und ein zweites Mal nicht.
    $nb->weitergeben($tagU3, $sicher[0], $ohne[0], 'leitung', $jetzt);
    $zeilen = $nb->verlauf($tagU3);
    $nb->zurueck((int) $zeilen[0]['id'], 'leitung', [], $jetzt);
    gleich('sicher', weiterStand($nb, $tagU3, $sicher[0]));
    wirft(function () use ($nb, $zeilen, $jetzt) {
        $nb->zurueck((int) $zeilen[1]['id'], 'leitung', [], $jetzt);
    }, 'Schon zurückgenommen');
});

function enthaeltWeiter(string $nadel, string $text): void
{
    wahr(strpos($text, $nadel) !== false, 'erwartet ' . zeige($nadel));
}

test('Zurücknehmen an einem gesperrten, gezählten Tag: die Zählung wird sofort berichtigt', function (): void {
    [$nb, , $tagU3, , $jetzt] = weiterTag();
    $sicher = mitPlatz($nb, $tagU3, 'sicher');
    $ohne = mitPlatz($nb, $tagU3, 'ohne');
    $nb->weitergeben($tagU3, $sicher[0], $ohne[0], 'eltern', $jetzt);
    $nb->sperren($tagU3, zeit('2026-12-02 12:00'));
    gleich(1.0, zaehler($nb, $ohne[0]));
    // Gesperrt: die Leitung nimmt das Weitergeben zurück, die Zählung wird sofort berichtigt.
    $geber = $nb->verlauf($tagU3)[1];
    $nb->zurueck((int) $geber['id'], 'leitung', [], zeit('2026-12-02 12:05'));
    gleich(1.0, zaehler($nb, $sicher[0]), 'Jetzt zählt das abgebende Kind');
    gleich(0.0, zaehler($nb, $ohne[0]), 'und das andere nicht');
    gleich(1, (int) $nb->tagNachId($tagU3)['gezaehlt'], 'Der Tag ist weiter gezählt');
});

// ---------------------------------------------------------------- Seiten

test('Eltern-Seite: „Platz direkt weitergeben an …“ neben „Platz abgeben“, nur erlaubte Kinder zur Auswahl, der Server prüft selbst', function (): void {
    $cgi = weiterCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '10']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    gleich(2, count($ohne));
    gleich(0, $nb->frei($nb->tagNachId($tagId)), 'Kein Platz frei');
    $ahorn = 0;
    foreach ($nb->kinder('U3') as $kind) {
        $ahorn = (int) $kind['id'];
    }

    $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    $text = $app->anfrage('e', 'GET', $link)['text'];
    $mein = substr($text, (int) strpos($text, '<section class="karte mein">'), (int) strpos($text, '<div class="listen">') - (int) strpos($text, '<section class="karte mein">'));
    enthaelt('Platz abgeben', $mein);
    enthaelt('<summary>Platz direkt weitergeben an …</summary>', $mein);
    wahr(strpos($mein, 'Platz abgeben') < strpos($mein, 'Platz direkt weitergeben'), 'Gleich neben „Platz abgeben“');
    preg_match_all('~<option value="(\d+)">~', $mein, $m);
    $optionen = array_map('intval', $m[1]);
    sort($optionen);
    gleich($ohne, $optionen, 'Zur Auswahl nur die Kinder ohne Platz aus Ü3');

    // Der Server prüft selbst: an ein Kind mit Platz und an eines aus U3 geht es nicht.
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) $sicher[1]]);
    enthaelt('hat schon einen Platz', $seite['text']);
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) $ahorn]);
    enthaelt('Weitergeben geht nur im selben Bereich', $seite['text']);
    // Ein fremdes Kind gibt niemand weiter.
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1], 'an_id' => (string) $ohne[0]]);
    enthaelt('zuerst dein Kind', $seite['text']);
    gleich($sicher, mitPlatz($app->nb(), $tagId, 'sicher'), 'Nichts geändert');

    // Weitergeben
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) $ohne[0]]);
    enthaelt('Der Platz ist an ' . e(nb_kindname($nb->kind($ohne[0]))) . ' weitergegeben', $seite['text']);
    $nb = $app->nb();
    gleich('abgegeben', weiterStand($nb, $tagId, $sicher[0]));
    gleich('not', weiterStand($nb, $tagId, $ohne[0]));
    gleich(0, $nb->frei($nb->tagNachId($tagId)), 'Frei unverändert');
    enthaelt('<span class="marke abgegeben">Platz abgegeben</span>', $seite['text']);
    enthaeltNicht('Platz doch wieder nehmen', $seite['text'], 'Kein Platz frei: nichts zurückzuholen');

    // Die Eltern des anderen Kindes können ihn wieder abgeben.
    $app->schicken('e2', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[0]]]);
    $seite = $app->schicken('e2', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]]);
    enthaelt('Der Platz ist abgegeben', $seite['text']);
    gleich(1, $app->nb()->frei($app->nb()->tagNachId($tagId)));

    // Leitung: der Eintrag steht im Verlauf; sie nimmt zuerst die Abgabe, dann das Weitergeben zurück
    $text = $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum)['text'];
    enthaelt('Platz direkt weitergegeben von <strong>', $text);
    $verlauf = $app->nb()->verlauf($tagId);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'zurueck', 'seite' => 'tag', 'datum' => $datum, 'verlauf_id' => (string) $verlauf[0]['id']]);
    $geber = $app->nb()->verlauf($tagId)[2];
    gleich('weitergabe', (string) $geber['aktion']);
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'zurueck', 'seite' => 'tag', 'datum' => $datum, 'verlauf_id' => (string) $geber['id']]);
    enthaelt('Der Schritt ist zurückgenommen', $seite['text']);
    gleich($sicher, mitPlatz($app->nb(), $tagId, 'sicher'), 'Wie vorher');
    gleich('ohne', weiterStand($app->nb(), $tagId, $ohne[0]));

    // Die Leitung gibt auf der Seite „Tag“ selbst weiter.
    enthaelt('<summary>Weitergeben</summary>', $seite['text']);
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'weitergeben', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[2], 'an_id' => (string) $ohne[1]]);
    enthaelt('Der Platz ist weitergegeben', $seite['text']);
    gleich('not', weiterStand($app->nb(), $tagId, $ohne[1]));
    enthaelt('<span class="leise">· Leitung</span>', $seite['text']);

    // Nach dem Sperren: kein Weitergeben mehr, auch kein Knopf
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'sperren', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId]);
    $app->schicken('e3', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[3]]]);
    $seite = $app->anfrage('e3', 'GET', $link);
    enthaeltNicht('<summary>Platz direkt weitergeben an …</summary>', $seite['text']);
    enthaeltNicht('<summary>Weitergeben</summary>', $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum)['text']);
    $seite = $app->schicken('e3', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[3], 'an_id' => (string) $ohne[0]]);
    enthaelt('Der Tag ist gesperrt oder geschlossen', $seite['text']);
});

test('Seiten: nach dem Weitergeben „Freien Platz nehmen“ wie alle anderen, kein „Platz doch wieder nehmen“; nach dem Abgeben der Knopf', function (): void {
    $cgi = weiterCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '10']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    gleich(0, $nb->frei($nb->tagNachId($tagId)), 'Kein Platz frei');
    $mein = function (string $wer) use ($app, $link): string {
        $text = $app->anfrage($wer, 'GET', $link)['text'];
        $start = (int) strpos($text, '<section class="karte mein">');
        return substr($text, $start, (int) strpos($text, '<div class="listen">') - $start);
    };

    // Familie e gibt ihren Platz an ein Kind ohne Platz weiter.
    $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) $ohne[0]]);
    enthaeltNicht('Platz doch wieder nehmen', $mein('e'));
    enthaelt('Gerade ist kein Platz frei', $mein('e'));

    // Familie e2 gibt ihren Platz einfach ab: ein Platz ist frei.
    $app->schicken('e2', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[1]]]);
    $app->schicken('e2', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1]]);
    gleich(1, $app->nb()->frei($app->nb()->tagNachId($tagId)));
    enthaelt('Platz doch wieder nehmen', $mein('e2'));
    $text = $mein('e');
    enthaeltNicht('Platz doch wieder nehmen', $text);
    enthaelt('Freien Platz nehmen', $text);

    // e nimmt den freien Platz: ein Notplatz; der weitergegebene bleibt beim anderen Kind.
    $app->schicken('e', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    $nb = $app->nb();
    gleich('not', weiterStand($nb, $tagId, $sicher[0]));
    gleich('not', weiterStand($nb, $tagId, $ohne[0]));
    gleich('abgegeben', weiterStand($nb, $tagId, $sicher[1]));
    gleich(0, $nb->frei($nb->tagNachId($tagId)));
    $text = $mein('e2');
    enthaeltNicht('Platz doch wieder nehmen', $text);
    enthaelt('Der Platz ist inzwischen vergeben', $text);
});

test('Namen versteckt: keine Auswahlliste, Vorname + Gruppe eintippen, „nicht gefunden“ und Bremse', function (): void {
    $cgi = weiterCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '10']);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    $eigen = $nb->kind($sicher[0]);
    $anderes = $nb->kind($ohne[0]);
    $fuechse = (int) $anderes['gruppe_id'];

    $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => (string) $eigen['vorname'], 'gruppe_id' => (string) $fuechse]);
    $eigen2 = $nb->kind($sicher[1]);
    $app->schicken('e2', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => (string) $eigen2['vorname'], 'gruppe_id' => (string) $fuechse]);
    $text = $app->anfrage('e', 'GET', $link)['text'];
    enthaelt('<summary>Platz direkt weitergeben an …</summary>', $text);
    enthaelt('name="an_vorname"', $text, 'Eintippen');
    enthaeltNicht('name="an_id"', $text, 'Keine Auswahlliste');
    $ohneKommentare = (string) preg_replace('~<ul class="kommentare">.*?</ul>~s', '', $text);
    foreach ($nb->kinder() as $kind) {
        if ((int) $kind['id'] !== (int) $eigen['id']) {
            enthaeltNicht('>' . $kind['vorname'] . '<', $ohneKommentare, 'Kein fremder Name');
            enthaeltNicht(' ' . $kind['vorname'] . ' ', $ohneKommentare, 'Kein fremder Name');
        }
    }
    enthaelt('<option value="' . $fuechse . '">Füchse (Ü3)</option>', $text, 'Gruppen des Bereichs');
    $form = substr($text, (int) strpos($text, '<summary>Platz direkt weitergeben an …</summary>'));
    wahr(preg_match('~<select name="an_gruppe_id"[^>]*>(.*?)</select>~s', $form, $m) === 1, 'Auswahl der Gruppe');
    enthaelt('(Ü3)', $m[1]);
    enthaeltNicht('(U3)', $m[1], 'Nur Gruppen aus Ü3');

    // Eine Nummer nimmt der Server bei versteckten Namen nicht an.
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) $ohne[0]]);
    enthaelt('Nicht gefunden. Prüf bitte Vorname und Gruppe.', $seite['text']);
    enthaeltNicht(e((string) $anderes['vorname']), (string) preg_replace('~<ul class="kommentare">.*?</ul>~s', '', $seite['text']), 'Der Name wird nicht verraten');

    // Falscher Name: nur „nicht gefunden“, nichts geändert
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_vorname' => 'Gibtsnicht', 'an_gruppe_id' => (string) $fuechse]);
    enthaelt('Nicht gefunden. Prüf bitte Vorname und Gruppe.', $seite['text']);
    gleich($sicher, mitPlatz($app->nb(), $tagId, 'sicher'));

    // Richtiger Name in anderer Schreibweise
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_vorname' => ' ' . strtoupper((string) $anderes['vorname']) . ' ', 'an_gruppe_id' => (string) $fuechse]);
    enthaelt('weitergegeben', $seite['text']);
    gleich('not', weiterStand($app->nb(), $tagId, $ohne[0]));
    gleich('abgegeben', weiterStand($app->nb(), $tagId, $sicher[0]));

    // Bremse: zusammen mit den zwei Fehlversuchen oben (die Nummer und „Gibtsnicht“) nach 5 eine Viertelstunde Pause, auch für richtige Eingaben
    $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => 'Falsch1', 'gruppe_id' => (string) $fuechse]);
    $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => 'Falsch2', 'gruppe_id' => (string) $fuechse]);
    $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => 'Falsch3', 'gruppe_id' => (string) $fuechse]);
    $seite = $app->schicken('e2', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1], 'an_vorname' => (string) $app->nb()->kind($ohne[1])['vorname'], 'an_gruppe_id' => (string) $fuechse]);
    enthaelt('Zu viele Versuche', $seite['text']);
    gleich('ohne', weiterStand($app->nb(), $tagId, $ohne[1]));
});

test('Fragen und Antworten: das Weitergeben steht drin und passt zu den Regeln', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 2, 2);
    $jetzt = zeit('2026-12-02 09:00');
    $ansicht = new Ansicht($nb, $jetzt, str_repeat('a', 64));
    $html = $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    enthaeltWeiter('<summary>Kann ich den Platz direkt an ein bestimmtes Kind geben?</summary>', $html);
    foreach (['solange der Tag offen ist', 'mit jedem Platz deines Kindes', 'Platz direkt weitergeben an …', 'im selben Bereich sein (U3 oder Ü3)',
        'keinen Platz haben', 'nicht abwesend und nicht gestrichen', 'dazwischen nie frei', 'Zahl der freien Plätze bleibt gleich',
        'das andere Kind +1 wie bei jedem anderen Platz', 'dein Kind zählt nicht und ist beim nächsten Mal weiter vorn',
        'müssen nicht zustimmen', 'nur die Leitung', 'wählst du das andere Kind aus'] as $teil) {
        enthaeltWeiter($teil, $html);
    }
    $nb->setzeNamenVerstecken(true);
    enthaeltWeiter('tippst du den Vornamen des anderen Kindes ein', $ansicht->eltern('/', '2026-12-02', '2026-12-02', [], [], null));
});
