<?php
// Drei Lücken der Vergabe, gefunden bei einer Prüfung.
//
// 1. Im Anmelden (Losen, Der Reihe nach) darf nur direkt wieder nehmen, wessen letzter
//    Schritt ein „Platz abgeben“ war. Wer weitergegeben hat, meldet sich an wie alle.
//    Bei „Sofort“ bleibt alles, wie es ist.
// 2. Beim Auslösen zählen die Plätze früherer, noch nicht gezählter Tage vorläufig mit,
//    nur für die Reihenfolge; die gespeicherten Zähler bleiben. Ein Hinweis auf der Karte.
// 3. „Kind ändern“ und Import: den Zähler führt die App allein. Das Formular zeigt ihn nur,
//    der Server und der Import überlesen einen mitgeschickten Zähler.
//
// Nur erfundene Namen.

declare(strict_types=1);

function lkCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

function lkStand(Notbetreuung $nb, int $tagId, int $kindId): string
{
    foreach ($nb->uebersicht($nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((int) $kind['id'] === $kindId) {
            return (string) $kind['stand'];
        }
    }
    return '';
}

function lkHat(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) !== false, ($was !== '' ? $was . ': ' : '') . 'erwartet ' . zeige($nadel));
}

function lkNicht(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) === false, ($was !== '' ? $was . ': ' : '') . zeige($nadel) . ' darf nicht vorkommen');
}

/**
 * U3 mit 16 Kindern und 12 Plätzen: 10 sichere, 2 freie, 6 Kinder ohne Platz.
 * Ausgelöst am 02.12.2026 um 07:00; bei Losen und Der Reihe nach Anmelden bis 08:00.
 *
 * @return array{0:Notbetreuung,1:int,2:array<int,int>,3:array<int,int>}
 */
function lkTag(string $art): array
{
    $nb = neueApp();
    beispielKinder($nb, 8, 8, 4);
    $nb->setzeVergabe($art, 60);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:00'));
    return [$nb, $tag, mitPlatz($nb, $tag, 'sicher'), mitPlatz($nb, $tag, 'ohne')];
}

/** Der Knopf-Bereich „Mein Kind“ der Eltern-Seite für ein Kind. */
function lkMeinKind(Notbetreuung $nb, int $kindId, DateTimeImmutable $jetzt): string
{
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->eltern('/', '2026-12-02', '2026-12-02', [], [$kindId], null);
    $start = (int) strpos($html, '<section class="karte mein">');
    return substr($html, $start, (int) strpos($html, '<div class="listen">') - $start);
}

// ------------------------------------------------- Lücke 1: Weitergeben im Anmelden

test('Probe der Prüfung (2 freie Plätze, eine Familie, vier Schritte) geht bei Losen und Der Reihe nach nicht mehr', function (): void {
    foreach (['losen', 'reihe'] as $art) {
        [$nb, $tag, $sicher, $ohne] = lkTag($art);
        $jetzt = zeit('2026-12-02 07:10');
        $a = $sicher[0];
        gleich(2, $nb->frei($nb->tagNachId($tag)), $art . ': 2 freie Plätze');
        // Schritt 1: A gibt an X weiter.
        $nb->weitergeben($tag, $a, $ohne[0], 'eltern', $jetzt);
        gleich('abgegeben', lkStand($nb, $tag, $a));
        // Schritt 2: A will sofort einen freien Platz nehmen: abgelehnt.
        lkHat('Melde dein Kind bitte bis dahin dafür an', wirft(function () use ($nb, $tag, $a, $jetzt) {
            $nb->schritt($tag, $a, 'notplatz', 'eltern', $jetzt);
        }), $art . ': nach dem Weitergeben kein direktes Nehmen');
        gleich('abgegeben', lkStand($nb, $tag, $a));
        gleich(false, $nb->darfWiederNehmen($nb->tagNachId($tag), $a));
        // Schritte 3 und 4 (noch einmal weitergeben, noch einmal nehmen) gibt es damit nicht.
        wirft(function () use ($nb, $tag, $a, $ohne, $jetzt) {
            $nb->weitergeben($tag, $a, $ohne[1], 'eltern', $jetzt);
        }, 'A hat keinen Platz mehr zum Weitergeben');
        gleich(2, $nb->frei($nb->tagNachId($tag)), $art . ': die 2 freien Plätze bleiben für die Vergabe');
        gleich([$ohne[0]], mitPlatz($nb, $tag, 'not'), $art . ': nur das eine Kind, an das weitergegeben wurde');
        // A meldet sich an wie alle anderen.
        $nb->anmelden($tag, $a, $jetzt);
        wahr(isset($nb->angemeldet($tag)[$a]), $art . ': A ist angemeldet');
    }
});

test('Abgeben ohne Weitergeben: wieder nehmen geht im Anmelden wie bisher; nach Abgeben, Nehmen, Weitergeben nicht mehr', function (): void {
    [$nb, $tag, $sicher, $ohne] = lkTag('losen');
    $jetzt = zeit('2026-12-02 07:10');
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', $jetzt);
    wahr($nb->darfWiederNehmen($nb->tagNachId($tag), $sicher[0]));
    $nb->schritt($tag, $sicher[0], 'notplatz', 'eltern', $jetzt);
    gleich('sicher', lkStand($nb, $tag, $sicher[0]), 'Der eigene Platz ist wieder da');
    // Danach weitergegeben: der letzte Schritt ist kein „Platz abgeben“ mehr.
    $nb->weitergeben($tag, $sicher[0], $ohne[0], 'eltern', $jetzt);
    gleich(false, $nb->darfWiederNehmen($nb->tagNachId($tag), $sicher[0]));
    wirft(function () use ($nb, $tag, $sicher, $jetzt) {
        $nb->schritt($tag, $sicher[0], 'notplatz', 'eltern', $jetzt);
    });
    // Das Kind, das den Platz bekommen hat, gibt ihn ab: es darf ihn wieder nehmen.
    $nb->schritt($tag, $ohne[0], 'abgabe', 'eltern', $jetzt);
    $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', $jetzt);
    gleich('not', lkStand($nb, $tag, $ohne[0]));
    // Eine zurückgenommene Abgabe zählt nicht als letzter Schritt.
    $nb->schritt($tag, $sicher[1], 'abgabe', 'eltern', $jetzt);
    $nb->weitergeben($tag, $sicher[2], $ohne[1], 'eltern', $jetzt);
    gleich(false, $nb->darfWiederNehmen($nb->tagNachId($tag), $sicher[2]));
    // Die Leitung nimmt das Weitergeben zurück: alles wie vorher.
    $eintrag = null;
    foreach ($nb->verlauf($tag) as $zeile) {
        if ((string) $zeile['aktion'] === 'weitergabe' && (int) $zeile['kind_id'] === $sicher[2]) {
            $eintrag = $zeile;
        }
    }
    $nb->zurueck((int) $eintrag['id'], 'leitung', [], $jetzt);
    gleich('sicher', lkStand($nb, $tag, $sicher[2]));
    gleich('ohne', lkStand($nb, $tag, $ohne[1]));
    // Die Leitung selbst ist nicht gebunden.
    $nb->weitergeben($tag, $sicher[3], $ohne[2], 'eltern', $jetzt);
    $nb->schritt($tag, $sicher[3], 'notplatz', 'leitung', $jetzt);
    gleich('sicher', lkStand($nb, $tag, $sicher[3]), 'Die Leitung kann es');
});

test('Sofort und nach der Vergabe: wer weitergegeben hat, nimmt einen freien Platz wie alle anderen als Notplatz', function (): void {
    [$nb, $tag, $sicher, $ohne] = lkTag('sofort');
    $jetzt = zeit('2026-12-02 07:10');
    $nb->weitergeben($tag, $sicher[0], $ohne[0], 'eltern', $jetzt);
    $nb->schritt($tag, $sicher[0], 'notplatz', 'eltern', $jetzt);
    gleich('not', lkStand($nb, $tag, $sicher[0]), 'Sofort: ein freier Platz, kein sicherer zurück');
    gleich('not', lkStand($nb, $tag, $ohne[0]), 'Der weitergegebene Platz bleibt beim anderen Kind');
    $nb->weitergeben($tag, $sicher[1], $ohne[1], 'eltern', $jetzt);
    $mein = lkMeinKind($nb, $sicher[1], $jetzt);
    lkNicht('Platz doch wieder nehmen', $mein, 'Sofort: nach dem Weitergeben kein Wieder-Nehmen');
    lkHat('Freien Platz nehmen', $mein, 'Sofort: wie alle anderen');

    // Losen, nach der Vergabe: wieder „wer zuerst kommt“, auch nach dem Weitergeben.
    [$nb, $tag, $sicher, $ohne] = lkTag('losen');
    $nb->vergabenNachholen(zeit('2026-12-02 08:00'));
    $spaeter = zeit('2026-12-02 09:00');
    $nb->schritt($tag, $sicher[5], 'abgabe', 'eltern', $spaeter);
    $nb->weitergeben($tag, $sicher[0], $ohne[0], 'eltern', $spaeter);
    $nb->schritt($tag, $sicher[0], 'notplatz', 'eltern', $spaeter);
    gleich('not', lkStand($nb, $tag, $sicher[0]));
    gleich('not', lkStand($nb, $tag, $ohne[0]));
});

test('Eltern-Seite im Anmelden: nach dem Weitergeben kein „Platz doch wieder nehmen“, sondern Anmelden; nach dem Abgeben der Knopf', function (): void {
    [$nb, $tag, $sicher, $ohne] = lkTag('losen');
    $jetzt = zeit('2026-12-02 07:10');
    $nb->weitergeben($tag, $sicher[0], $ohne[0], 'eltern', $jetzt);
    gleich(2, $nb->frei($nb->tagNachId($tag)), 'Es sind Plätze frei');
    $mein = lkMeinKind($nb, $sicher[0], $jetzt);
    lkHat('<span class="marke abgegeben">Platz abgegeben</span>', $mein);
    lkNicht('Platz doch wieder nehmen', $mein, 'Nach dem Weitergeben');
    lkHat('Für einen freien Platz anmelden', $mein, 'Anmelden wie alle');

    $nb->schritt($tag, $sicher[1], 'abgabe', 'eltern', $jetzt);
    $mein = lkMeinKind($nb, $sicher[1], $jetzt);
    lkHat('Platz doch wieder nehmen', $mein, 'Nach dem Abgeben');
    lkNicht('Für einen freien Platz anmelden', $mein);
});

test('Außerhalb des Anmeldens: nach dem Weitergeben kein „Platz doch wieder nehmen“, sondern wie alle anderen; nach dem Abgeben der Knopf', function (): void {
    foreach (['sofort', 'losen', 'reihe'] as $art) {
        [$nb, $tag, $sicher, $ohne] = lkTag($art);
        $jetzt = zeit('2026-12-02 07:10');
        if ($art !== 'sofort') {
            $nb->vergabenNachholen(zeit('2026-12-02 08:00'));
            $jetzt = zeit('2026-12-02 09:00');
            $ohne = mitPlatz($nb, $tag, 'ohne');
        }
        gleich(false, $nb->anmeldenLaeuft($nb->tagNachId($tag)), $art . ': das Anmelden läuft nicht');
        // Die beiden freien Plätze nehmen zuerst zwei andere Kinder.
        $nb->schritt($tag, $ohne[1], 'notplatz', 'eltern', $jetzt);
        $nb->schritt($tag, $ohne[2], 'notplatz', 'eltern', $jetzt);
        // Kein Platz frei: nach dem Weitergeben der Hinweis wie bei allen ohne Platz.
        $nb->weitergeben($tag, $sicher[0], $ohne[0], 'eltern', $jetzt);
        gleich(0, $nb->frei($nb->tagNachId($tag)), $art . ': kein Platz frei');
        $mein = lkMeinKind($nb, $sicher[0], $jetzt);
        lkHat('<span class="marke abgegeben">Platz abgegeben</span>', $mein, $art);
        lkNicht('Platz doch wieder nehmen', $mein, $art . ': nach dem Weitergeben, kein Platz frei');
        lkNicht('Der Platz ist inzwischen vergeben', $mein, $art);
        lkHat('Gerade ist kein Platz frei', $mein, $art . ': wie alle ohne Platz');
        // Ein anderes Kind gibt seinen Platz einfach ab: ein Platz ist frei.
        $nb->schritt($tag, $sicher[1], 'abgabe', 'eltern', $jetzt);
        gleich(1, $nb->frei($nb->tagNachId($tag)), $art . ': ein Platz frei');
        $mein = lkMeinKind($nb, $sicher[0], $jetzt);
        lkNicht('Platz doch wieder nehmen', $mein, $art . ': nach dem Weitergeben, ein Platz frei');
        lkHat('Freien Platz nehmen', $mein, $art . ': nach dem Weitergeben wie alle anderen');
        $mein = lkMeinKind($nb, $sicher[1], $jetzt);
        lkHat('Platz doch wieder nehmen', $mein, $art . ': nach dem Abgeben');
        lkNicht('Freien Platz nehmen', $mein, $art . ': nach dem Abgeben');
        // Nimmt das Kind nach dem Weitergeben den freien Platz, ist es ein Notplatz;
        // der weitergegebene Platz bleibt beim anderen Kind.
        $nb->schritt($tag, $sicher[0], 'notplatz', 'eltern', $jetzt);
        gleich('not', lkStand($nb, $tag, $sicher[0]), $art . ': ein Notplatz, kein sicherer');
        gleich('not', lkStand($nb, $tag, $ohne[0]), $art . ': das andere Kind behält den Platz');
        gleich('abgegeben', lkStand($nb, $tag, $sicher[1]), $art);
        gleich(0, $nb->frei($nb->tagNachId($tag)), $art);
        // Kein Platz mehr frei: auch nach dem Abgeben kein Knopf, nur der Hinweis.
        $mein = lkMeinKind($nb, $sicher[1], $jetzt);
        lkNicht('Platz doch wieder nehmen', $mein, $art . ': nach dem Abgeben, kein Platz frei');
        lkHat('Der Platz ist inzwischen vergeben', $mein, $art);
    }
});

test('Nach dem Weitergeben, Nehmen eines freien Platzes und Zurücknehmen durch die Leitung steht alles wie vorher', function (): void {
    [$nb, $tag, $sicher, $ohne] = lkTag('sofort');
    $jetzt = zeit('2026-12-02 07:10');
    $nb->weitergeben($tag, $sicher[0], $ohne[0], 'eltern', $jetzt);
    $nb->schritt($tag, $sicher[0], 'notplatz', 'eltern', $jetzt);
    gleich('not', lkStand($nb, $tag, $sicher[0]));
    $verlauf = $nb->verlauf($tag);
    $nb->zurueck((int) $verlauf[0]['id'], 'leitung', [], $jetzt);
    gleich('abgegeben', lkStand($nb, $tag, $sicher[0]), 'Wieder „Platz abgegeben“');
    gleich('not', lkStand($nb, $tag, $ohne[0]));
    $verlauf = $nb->verlauf($tag);
    foreach ($verlauf as $zeile) {
        if ((string) $zeile['aktion'] === 'weitergabe' && (int) $zeile['zurueck'] === 0) {
            $nb->zurueck((int) $zeile['id'], 'leitung', [], $jetzt);
        }
    }
    gleich('sicher', lkStand($nb, $tag, $sicher[0]), 'Weitergeben zurückgenommen: der sichere Platz ist wieder da');
    gleich('ohne', lkStand($nb, $tag, $ohne[0]));
});

test('Fragen und Antworten: nach dem Weitergeben einen freien Platz nur wie alle anderen, kein direktes Wieder-Nehmen', function (): void {
    [$nb, , , ] = lkTag('sofort');
    $html = (new Ansicht($nb, zeit('2026-12-02 07:10'), str_repeat('a', 64)))->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    lkHat('Zurückholen kannst du ihn nicht selbst, das kann nur die Leitung. '
        . 'Einen freien Platz nimmt dein Kind danach nur wie alle anderen; direkt wieder nehmen wie nach „Platz abgeben“ geht nicht.', $html);
});

test('Fragen und Antworten: Weitergeben im Anmelden, danach anmelden wie alle', function (): void {
    [$nb, , , ] = lkTag('losen');
    $html = (new Ansicht($nb, zeit('2026-12-02 07:10'), str_repeat('a', 64)))->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    lkHat('Dein Kind kann sich danach wie alle anderen für einen freien Platz anmelden; '
        . 'direkt wieder nehmen geht nur nach einem „Platz abgeben“.', $html);
    lkHat('bis zur Vergabe kannst du ihn mit einem Klick wieder nehmen', $html, 'Abgeben wie bisher');
});

test('Seiten: nach dem Weitergeben im Anmelden fehlt der Knopf, ein nachgebautes Formular lehnt der Server ab, Anmelden geht', function (): void {
    $cgi = lkCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'vergabe', 'seite' => 'einstellungen', 'art' => 'losen', 'minuten' => '60']);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3',
        'plaetze' => '12', 'bis_datum' => $datum, 'bis_zeit' => '08:00']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    gleich(2, $nb->frei($nb->tagNachId($tagId)));

    $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) $ohne[0]]);
    lkNicht('Platz doch wieder nehmen', $seite['text'], 'Kein Knopf');
    lkHat('Für einen freien Platz anmelden', $seite['text']);
    // Nachgebautes Formular
    $seite = $app->schicken('e', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    lkHat('Melde dein Kind bitte bis dahin dafür an', $seite['text'], 'Der Server lehnt ab');
    gleich('abgegeben', lkStand($app->nb(), $tagId, $sicher[0]));
    gleich(2, $app->nb()->frei($app->nb()->tagNachId($tagId)), 'Die freien Plätze bleiben');
    $seite = $app->schicken('e', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    lkHat('Anmeldung zurücknehmen', $seite['text'], 'Angemeldet wie alle');

    // Abgeben ohne Weitergeben: der Knopf ist da und geht.
    $app->schicken('e2', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[1]]]);
    $seite = $app->schicken('e2', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1]]);
    lkHat('Platz doch wieder nehmen', $seite['text']);
    $app->schicken('e2', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1]]);
    gleich('sicher', lkStand($app->nb(), $tagId, $sicher[1]));
});

// ------------------------------------------------- Lücke 2: Tage im Voraus

/**
 * Drei Tage U3 mit 10 Plätzen (alle sicher) für 16 Kinder. Der erste wird am Morgen ausgelöst
 * und am Abend gezählt. Danach entweder jeder Tag einzeln am Morgen (gezählt am Abend davor)
 * oder beide am Vorabend nacheinander.
 *
 * @return array{d2:array<int,int>,d3:array<int,int>,zaehler:array<int,array{0:float,1:?string}>,vorher:array,nachAusloesen:array}
 */
function lkDreiTage(bool $vorabend): array
{
    $nb = neueApp();
    // Beide Wege ziehen dasselbe Los: so vergleicht der Test nur das Zählen.
    $nb->setzeZufall(losQuelle(11));
    $ids = beispielKinder($nb, 8, 8, 4);
    $u3 = array_merge($ids['eulen'], $ids['igel']);
    setzeZaehler($nb, $u3[3], 1);
    setzeZaehler($nb, $u3[9], 2);
    setzeZaehler($nb, $u3[12], 1);
    $nb->abwesenheitAnlegen($u3[0], '2026-12-08', '2026-12-08');
    $nb->ausloesen('2026-12-07', 'U3', 10, zeit('2026-12-07 07:00'));
    $nb->schliessen(zeit('2026-12-07 18:30'));
    $stand = static function () use ($nb, $u3): array {
        $werte = [];
        foreach ($u3 as $id) {
            $kind = $nb->kind($id);
            $werte[$id] = [(float) $kind['zaehler'], $kind['letzter_platz']];
        }
        return $werte;
    };
    $vorher = $stand();
    if ($vorabend) {
        $d2 = $nb->ausloesen('2026-12-08', 'U3', 10, zeit('2026-12-07 20:00'));
        $d3 = $nb->ausloesen('2026-12-09', 'U3', 10, zeit('2026-12-07 20:05'));
        $nachAusloesen = $stand();
        $nb->schliessen(zeit('2026-12-08 18:30'));
        $nb->schliessen(zeit('2026-12-09 18:30'));
    } else {
        $d2 = $nb->ausloesen('2026-12-08', 'U3', 10, zeit('2026-12-08 07:00'));
        $nb->schliessen(zeit('2026-12-08 18:30'));
        $d3 = $nb->ausloesen('2026-12-09', 'U3', 10, zeit('2026-12-09 07:00'));
        $nachAusloesen = $vorher;
        $nb->schliessen(zeit('2026-12-09 18:30'));
    }
    return ['d2' => mitPlatz($nb, $d2, 'sicher'), 'd3' => mitPlatz($nb, $d3, 'sicher'),
        'zaehler' => $stand(), 'vorher' => $vorher, 'nachAusloesen' => $nachAusloesen];
}

test('Drei Tage, der erste gezählt, zwei am Vorabend ausgelöst: dieselben sicheren Plätze wie jeden Morgen einzeln', function (): void {
    $einzeln = lkDreiTage(false);
    $vorabend = lkDreiTage(true);
    gleich($einzeln['d2'], $vorabend['d2'], 'Tag 2');
    gleich($einzeln['d3'], $vorabend['d3'], 'Tag 3 rechnet die Plätze von Tag 2 vorläufig mit');
    wahr(count(array_intersect($vorabend['d2'], $vorabend['d3'])) < 10, 'Nicht dieselben Kinder an beiden Tagen');
});

test('Das Auslösen ändert keinen gespeicherten Zähler; nach dem Schließen aller Tage dieselben Zähler wie auf dem anderen Weg', function (): void {
    $einzeln = lkDreiTage(false);
    $vorabend = lkDreiTage(true);
    gleich($vorabend['vorher'], $vorabend['nachAusloesen'], 'Zähler und „zuletzt“ nach dem Auslösen am Vorabend unverändert');
    gleich($einzeln['zaehler'], $vorabend['zaehler'], 'Zähler und „zuletzt“ am Ende');
});

test('Vorläufig zählt nur ein Platz, der gerade belegt ist; ein gezählter Tag zählt nicht, ein späterer noch nicht gezählter schon', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 6, 6, 2);
    $u3 = array_merge($ids['eulen'], $ids['igel']);
    $d1 = $nb->ausloesen('2026-12-08', 'U3', 10, zeit('2026-12-07 20:00'));
    $mit = mitPlatz($nb, $d1, 'sicher');
    $ohne = array_values(array_diff($u3, $mit));
    gleich(2, count($ohne));
    // Zwei Kinder geben ab, eins wird gestrichen: deren Plätze zählen vorläufig nicht.
    $jetzt = zeit('2026-12-07 20:01');
    $nb->schritt($d1, $mit[0], 'abgabe', 'eltern', $jetzt);
    $nb->schritt($d1, $mit[1], 'abgabe', 'eltern', $jetzt);
    $nb->schritt($d1, $mit[2], 'streichen', 'leitung', $jetzt);
    $d2 = $nb->ausloesen('2026-12-09', 'U3', 5, zeit('2026-12-07 20:05'));
    $sicher = mitPlatz($nb, $d2, 'sicher');
    sort($sicher);
    $erwartet = array_merge($ohne, [$mit[0], $mit[1], $mit[2]]);
    sort($erwartet);
    gleich($erwartet, $sicher, 'Die 2 ohne Platz und die 3 ohne belegten Platz sind vorn');
    gleich(0.0, zaehler($nb, $mit[3]), 'Gespeichert ist nichts');
    // Ein späterer, noch nicht gezählter Tag rechnet beim früheren mit, wie ein früherer beim späteren:
    // welcher Tag zuerst ausgelöst wird, ändert nichts.
    $nb2 = neueApp();
    $ids2 = beispielKinder($nb2, 6, 6, 2);
    // Beide Tage ziehen dasselbe Los: anders als der Zähler darf nichts unterscheiden.
    $nb2->setzeZufall(losQuelle(12));
    $spaet = $nb2->ausloesen('2026-12-10', 'U3', 10, zeit('2026-12-07 20:00'));
    $nb2->setzeZufall(losQuelle(12));
    $frueh = $nb2->ausloesen('2026-12-09', 'U3', 10, zeit('2026-12-07 20:01'));
    $ohneSpaet = array_values(array_diff(array_merge($ids2['eulen'], $ids2['igel']), mitPlatz($nb2, $spaet, 'sicher')));
    gleich(2, count($ohneSpaet));
    gleich([], array_values(array_diff($ohneSpaet, mitPlatz($nb2, $frueh, 'sicher'))), 'Der spätere Tag rechnet beim früheren mit: wer dort keinen Platz hat, ist vorn');
});

test('Karte zum Auslösen: der Hinweis steht nur da, wenn ein früherer Tag noch nicht gezählt ist', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 6, 6, 4);
    $jetzt = zeit('2026-12-07 20:00');
    $karte = static function (string $datum) use ($nb, $jetzt): string {
        $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag($datum, '2026-12-07', null);
        $start = (int) strpos($html, '<section class="karte bereich">');
        return substr($html, $start, (int) strpos($html, '<section class="karte bereich">', $start + 1) - $start);
    };
    lkNicht('noch nicht gezählt', $karte('2026-12-08'), 'Kein früherer Tag');
    $nb->ausloesen('2026-12-07', 'U3', 10, zeit('2026-12-07 07:00'));
    lkHat('Der Tag davor (07.12.2026) ist noch nicht gezählt. Seine Plätze sind hier schon mitgerechnet.', $karte('2026-12-08'));
    $nb->schliessen(zeit('2026-12-07 18:30'));
    lkNicht('noch nicht gezählt', $karte('2026-12-08'), 'Der Tag davor ist gezählt');
    $nb->ausloesen('2026-12-08', 'U3', 10, $jetzt);
    $nb->ausloesen('2026-12-09', 'U3', 10, $jetzt);
    lkHat('Die Tage davor (08.12.2026, 09.12.2026) sind noch nicht gezählt. Deren Plätze sind hier schon mitgerechnet.', $karte('2026-12-10'));
    lkNicht('noch nicht gezählt', $karte('2026-12-08'), 'Ausgelöst: keine Karte zum Auslösen mehr');
    // Nur derselbe Bereich: Ü3 hat keinen offenen Tag.
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-10', '2026-12-07', null);
    gleich(1, substr_count($html, 'noch nicht gezählt'), 'Nur auf der Karte von U3');
});

// ------------------------------------------------- Lücke 3: den Zähler führt die App allein

test('Kind ändern, nachdem der Tag gezählt hat: der Name ist geändert, die Zählung bleibt', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 2);
    $kind = $nb->kinder('U3')[0];
    $id = (int) $kind['id'];
    gleich(0.0, (float) $kind['zaehler']);
    // Seite offen; inzwischen zählt der Tag (+1).
    $nb->ausloesen('2026-12-07', 'U3', 10, zeit('2026-12-07 07:00'));
    $nb->schliessen(zeit('2026-12-07 18:30'));
    gleich(1.0, zaehler($nb, $id));
    $nb->kindAendern($id, 'Eule', '', (int) $kind['gruppe_id'], true);
    gleich('Eule', (string) $nb->kind($id)['vorname']);
    gleich(1.0, zaehler($nb, $id), 'Die Zählung bleibt');
});

test('Seiten: im Formular „Kind ändern“ steht der Zähler als Text, ein mitgeschickter Zähler ändert nichts', function (): void {
    $cgi = lkCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = $app->nb()->kinder('U3')[0];
    $id = (int) $kind['id'];
    setzeZaehler($app->nb(), $id, 3.0);
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kinder')['text'];
    lkHat('<input type="hidden" name="aktion" value="kind_aendern"><input type="hidden" name="id" value="' . $id . '">', $seite);
    lkNicht('name="zaehler"', $seite, 'Kein Eingabefeld für den Zähler');
    lkNicht('zaehler_alt', $seite);
    lkHat('<p>Zähler: 3 <span class="leise">(führt die App allein)</span></p>', $seite, 'Die Zahl ist als Text zu sehen');
    // Eine von Hand gebaute Anfrage mit Zähler: der Name ändert sich, der Zähler nicht.
    $felder = ['aktion' => 'kind_aendern', 'seite' => 'kinder', 'id' => (string) $id, 'vorname' => 'Ahornchen', 'zusatz' => '',
        'gruppe_id' => (string) $kind['gruppe_id'], 'haelfte' => (string) $kind['haelfte'], 'aktiv' => '1', 'zaehler' => '99', 'zaehler_alt' => '3'];
    $antwort = $app->schicken('l', '/admin?seite=kinder', $felder);
    lkHat('Das Kind ist geändert.', $antwort['text']);
    gleich('Ahornchen', (string) $app->nb()->kind($id)['vorname']);
    gleich(3.0, zaehler($app->nb(), $id), 'Der Zähler bleibt, wie er war');
    // Auch keine Zahl im Feld ist kein Fehler.
    $antwort = $app->schicken('l', '/admin?seite=kinder', ['zaehler' => 'viel', 'vorname' => 'Ahorn'] + $felder);
    lkHat('Das Kind ist geändert.', $antwort['text']);
    gleich('Ahorn', (string) $app->nb()->kind($id)['vorname']);
    gleich(3.0, zaehler($app->nb(), $id));
});

test('Seiten: Import mit Spalte Zähler sagt, dass sie nicht übernommen wurde; ohne die Spalte kein Satz dazu', function (): void {
    $cgi = lkCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    $satz = 'Die Spalte Zähler wurde nicht übernommen: Den Zähler führt die App selbst.';
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $ohne = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    lkHat('Kinder neu', $ohne['text']);
    lkNicht($satz, $ohne['text'], 'Ohne Spalte Zähler');
    // U3 vorher: Ahorn 2, Birke 4 (Durchschnitt 3).
    foreach ($app->nb()->kinder('U3') as $kind) {
        setzeZaehler($app->nb(), (int) $kind['id'], $kind['vorname'] === 'Ahorn' ? 2.0 : 4.0);
    }
    $mit = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder',
        'liste' => "U3;Eulen;Ulme;;A;0\nU3;Eulen;Ahorn;;A;50\n"]);
    lkHat('1 Kinder neu, 1 schon vorhanden', $mit['text']);
    lkHat($satz, $mit['text'], 'Mit Spalte Zähler');
    $zaehler = [];
    foreach ($app->nb()->kinder('U3') as $kind) {
        $zaehler[(string) $kind['vorname']] = (float) $kind['zaehler'];
    }
    gleich(['Ahorn' => 2.0, 'Birke' => 4.0, 'Ulme' => 3.0], $zaehler, 'Ulme startet mit dem Durchschnitt, Ahorn behält seinen Zähler');
    // Die Seite nennt keine Spalte Zähler mehr als Möglichkeit.
    lkNicht('Hälfte; Zähler', $app->anfrage('l', 'GET', '/admin?seite=kinder')['text']);
});

// ------------------------------------------ Reihenfolge des Auslösens

/** Wie viele Kinder bekommen an Di 08.12. und Mi 09.12. beide einen Platz, je nach Reihenfolge des Auslösens? */
function lkUeberschnitt(array $folge, bool $verschiedeneZaehler): int
{
    $nb = neueApp();
    $ids = beispielKinder($nb, 10, 10, 2);
    if ($verschiedeneZaehler) {
        foreach (array_merge($ids['eulen'], $ids['igel']) as $i => $id) {
            setzeZaehler($nb, $id, (float) ($i % 5));
        }
    }
    $tage = [];
    foreach ($folge as $datum) {
        $tage[$datum] = $nb->ausloesen($datum, 'U3', 10, zeit('2026-12-07 10:00'));
    }
    return count(array_intersect(mitPlatz($nb, $tage['2026-12-08']), mitPlatz($nb, $tage['2026-12-09'])));
}

test('Reihenfolge des Auslösens: erst Mi, dann Di verteilt wie erst Di, dann Mi', function (): void {
    gleich(0, lkUeberschnitt(['2026-12-08', '2026-12-09'], false), 'Gleiche Zähler, Di zuerst: niemand hat beide Tage');
    gleich(0, lkUeberschnitt(['2026-12-09', '2026-12-08'], false), 'Gleiche Zähler, Mi zuerst: niemand hat beide Tage');
    gleich(lkUeberschnitt(['2026-12-08', '2026-12-09'], true), lkUeberschnitt(['2026-12-09', '2026-12-08'], true),
        'Verschiedene Zähler: gleich viele Kinder mit beiden Tagen');
});

test('Karte zum Auslösen: ein späterer, noch nicht gezählter Tag steht im Hinweis', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 6, 6, 4);
    $jetzt = zeit('2026-12-07 10:00');
    $nb->ausloesen('2026-12-09', 'U3', 5, $jetzt);
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-08', '2026-12-07', null);
    wahr(strpos($html, 'Der rote Tag 09.12.2026 ist noch nicht gezählt. Seine Plätze sind hier schon mitgerechnet.') !== false, 'Hinweis bei U3');
    gleich(1, substr_count($html, 'noch nicht gezählt'), 'Nur bei U3');
    $nb->ausloesen('2026-12-07', 'U3', 5, $jetzt);
    $html = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag('2026-12-08', '2026-12-07', null);
    wahr(strpos($html, 'Die roten Tage 07.12.2026, 09.12.2026 sind noch nicht gezählt. Deren Plätze sind hier schon mitgerechnet.') !== false, 'Früher und später');
});
