<?php
// Rückfrage der Eltern vor „Platz abgeben“ und „Platz weitergeben“.
//
// - Der erste Klick ändert nichts: eine Seite vom Server mit Kind, Tag, beim
//   Weitergeben dem anderen Kind und was danach nicht mehr geht, dazu „Ja, …“ und „Abbrechen“.
// - Erst „Ja, …“ (das Bestätigungs-Feld mit festem Wert) führt den Schritt aus, wie bisher.
// - „Abbrechen“ führt zurück zu „Mein Kind“ und ändert nichts.
// - Der Formular-Schutz gilt auch für den zweiten Klick.
// - Die Eingaben vom Weitergeben gehen unverändert durch, auch bei versteckten Namen.
// - Die Leitung bleibt ohne Rückfrage.
//
// Nur erfundene Namen.

declare(strict_types=1);

function rueckCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

function rueckStand(Notbetreuung $nb, int $tagId, int $kindId): string
{
    foreach ($nb->uebersicht($nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((int) $kind['id'] === $kindId) {
            return (string) $kind['stand'];
        }
    }
    return '';
}

/**
 * Eine App mit Ü3 ausgelöst (10 Plätze, 2 Kinder ohne Platz) in zwei Tagen.
 *
 * @return array{0:SeitenApp,1:string,2:int,3:array<int,int>,4:array<int,int>}
 */
function rueckApp(string $cgi, bool $versteckt = false): array
{
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '10']);
    if ($versteckt) {
        $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
    }
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    return [$app, $datum, $tagId, mitPlatz($nb, $tagId, 'sicher'), mitPlatz($nb, $tagId, 'ohne')];
}

/** Erster Klick: ohne Weiterleitung, die Seite mit der Rückfrage. */
function rueckErsterKlick(SeitenApp $app, string $geraet, string $adresse, array $felder): string
{
    $felder['schutz'] = $app->schutz($geraet, $adresse);
    $antwort = $app->anfrage($geraet, 'POST', '/', $felder);
    gleich(200, $antwort['status'], 'Der erste Klick leitet nicht weiter, er zeigt die Rückfrage');
    enthaelt('class="bestaetigen eltern-frage"', $antwort['text'], 'Die Rückfrage');
    return $antwort['text'];
}

/**
 * Die versteckten Felder des Formulars „Ja, …“ der Rückfrage.
 *
 * @return array<string,string>
 */
function rueckFelder(string $text): array
{
    $start = strpos($text, 'class="bestaetigen eltern-frage"');
    wahr($start !== false, 'Rückfrage auf der Seite');
    $form = substr($text, (int) $start, (int) strpos($text, '</form>', (int) $start) - (int) $start);
    enthaelt('<form method="post" action="/"', $form);
    preg_match_all('~<input type="hidden" name="([^"]+)" value="([^"]*)">~', $form, $m, PREG_SET_ORDER);
    $felder = [];
    foreach ($m as $treffer) {
        $felder[$treffer[1]] = html_entity_decode($treffer[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return $felder;
}

function rueckVersuche(SeitenApp $app): int
{
    return (int) nb_db_oeffnen($app->ordner . '/app.sqlite')->query("SELECT COUNT(*) FROM versuche WHERE art = 'kind'")->fetchColumn();
}

test('Rückfrage „Platz abgeben“: der erste Klick ändert nichts und nennt Kind, Tag und was danach nicht mehr geht; „Ja“ gibt ab', function (): void {
    $cgi = rueckCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, $tagId, $sicher] = rueckApp($cgi);
    $link = '/?tag=' . $datum;
    $nb = $app->nb();
    $kind = $nb->kind($sicher[0]);
    $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    $verlauf = count($nb->verlauf($tagId));

    $text = rueckErsterKlick($app, 'e', $link, ['aktion' => 'abgabe', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('<h1>Platz abgeben?</h1>', $text);
    enthaelt('Du gibst den Platz von ' . e(nb_kindname($kind)) . ' (' . e((string) $kind['gruppe']) . ') für ' . e(nb_datum_lang($datum)) . ' ab.', $text, 'Kind und Tag');
    enthaelt('Wieder nehmen kannst du ihn nur, solange er noch frei ist.', $text, 'Was danach nicht mehr geht');
    enthaelt('>Ja, Platz abgeben</button>', $text);
    enthaelt('<a class="knopf zweit" href="/?tag=' . $datum . '">Abbrechen</a>', $text);
    enthaeltNicht('confirm(', $text, 'Kein Browser-Dialog');
    gleich($verlauf, count($app->nb()->verlauf($tagId)), 'Erster Klick: kein Schritt');
    gleich('sicher', rueckStand($app->nb(), $tagId, $sicher[0]), 'Erster Klick: Platz bleibt');

    $felder = rueckFelder($text);
    gleich('ja', $felder['bestaetigung'] ?? '', 'Bestätigungs-Feld mit festem Wert');
    gleich('abgabe', $felder['aktion'] ?? '');
    gleich((string) $tagId, $felder['tag_id'] ?? '');
    gleich((string) $sicher[0], $felder['kind_id'] ?? '');
    gleich($datum, $felder['datum'] ?? '');
    wahr(preg_match('/^[a-f0-9]{64}$/', $felder['schutz'] ?? '') === 1, 'Der Formular-Schutz steht auch im zweiten Formular');

    // „Abbrechen“: zurück zu „Mein Kind“, nichts geändert
    $seite = $app->anfrage('e', 'GET', '/?tag=' . $datum);
    enthaelt('<section class="karte mein"><h2>Mein Kind</h2>', $seite['text']);
    enthaelt('>Platz abgeben</button>', $seite['text'], 'Der Knopf steht wieder da');
    enthaeltNicht('Der Platz ist abgegeben', $seite['text']);
    gleich('sicher', rueckStand($app->nb(), $tagId, $sicher[0]), 'Abbrechen: Platz bleibt');
    gleich($verlauf, count($app->nb()->verlauf($tagId)), 'Abbrechen: kein Schritt');

    // Ein anderer Wert im Bestätigungs-Feld ist keine Bestätigung: wieder nur die Rückfrage.
    foreach (['', 'nein', 'JA', 'ja '] as $wert) {
        rueckErsterKlick($app, 'e', $link, ['aktion' => 'abgabe', 'bestaetigung' => $wert, 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    }
    gleich($verlauf, count($app->nb()->verlauf($tagId)), 'Ohne Bestätigung: kein Schritt');

    // Der Formular-Schutz gilt auch für den zweiten Klick: falscher Wert, Schutz eines anderen Geräts.
    $fremd = $app->schutz('x', '/admin');
    foreach (['falsch' => str_repeat('0', 64), 'anderes Gerät' => $fremd, 'ohne' => ''] as $was => $schutz) {
        $antwort = $app->anfrage('e', 'POST', '/', ['schutz' => $schutz] + $felder);
        gleich(303, $antwort['status'], $was);
        enthaelt('Das Formular war abgelaufen', $app->anfrage('e', 'GET', $link)['text'], $was);
        gleich('sicher', rueckStand($app->nb(), $tagId, $sicher[0]), $was . ': Platz bleibt');
    }

    // „Ja, Platz abgeben“: genau die Felder des Formulars, wie bisher
    $antwort = $app->anfrage('e', 'POST', '/', $felder);
    gleich(303, $antwort['status']);
    enthaelt('Der Platz ist abgegeben. Danke!', $app->anfrage('e', 'GET', $antwort['ziel'])['text']);
    gleich('abgegeben', rueckStand($app->nb(), $tagId, $sicher[0]));
    gleich($verlauf + 1, count($app->nb()->verlauf($tagId)), 'Ein Schritt');

    // Ein zweites „Ja“ (etwa neu geladen) gibt nichts mehr ab.
    $app->anfrage('e', 'POST', '/', $felder);
    enthaelt('hat gerade keinen Platz, der abgegeben werden kann', $app->anfrage('e', 'GET', $link)['text']);
    gleich($verlauf + 1, count($app->nb()->verlauf($tagId)));
});

test('Rückfrage: ohne eigenen Platz, fremdes Kind oder ohne Schutz kommt keine Rückfrage, nur die Meldung', function (): void {
    $cgi = rueckCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, $tagId, $sicher, $ohne] = rueckApp($cgi);
    $link = '/?tag=' . $datum;
    $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0], (string) $ohne[0]]]);
    $verlauf = count($app->nb()->verlauf($tagId));

    $seite = $app->schicken('e', $link, ['aktion' => 'abgabe', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]]);
    enthaelt('hat gerade keinen Platz, der abgegeben werden kann', $seite['text']);
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0], 'an_id' => (string) $ohne[1]]);
    enthaelt('hat gerade keinen Platz, der weitergegeben werden kann', $seite['text']);
    $seite = $app->schicken('e', $link, ['aktion' => 'abgabe', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1]]);
    enthaelt('zuerst dein Kind', $seite['text']);
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => '']);
    enthaelt('Wähl bitte das Kind aus, das den Platz bekommen soll.', $seite['text']);
    $antwort = $app->anfrage('e', 'POST', '/', ['aktion' => 'abgabe', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'schutz' => 'x']);
    gleich(303, $antwort['status'], 'Ohne Schutz keine Rückfrage');
    enthaelt('Das Formular war abgelaufen', $app->anfrage('e', 'GET', $link)['text']);

    // Nach dem Sperren: keine Rückfrage mehr
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'sperren', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId]);
    $seite = $app->schicken('e', $link, ['aktion' => 'abgabe', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Tag ist gesperrt', $seite['text']);
    gleich($verlauf, count($app->nb()->verlauf($tagId)), 'Nichts geändert');
    gleich('sicher', rueckStand($app->nb(), $tagId, $sicher[0]));
});

test('Rückfrage „Platz weitergeben“: nennt das andere Kind, die Auswahl geht unverändert durch, erst „Ja“ gibt weiter', function (): void {
    $cgi = rueckCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, $tagId, $sicher, $ohne] = rueckApp($cgi);
    $link = '/?tag=' . $datum;
    $nb = $app->nb();
    $kind = $nb->kind($sicher[0]);
    $anderes = $nb->kind($ohne[0]);
    $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    $verlauf = count($nb->verlauf($tagId));

    $text = rueckErsterKlick($app, 'e', $link, ['aktion' => 'weitergeben', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) $ohne[0]]);
    enthaelt('<h1>Platz weitergeben?</h1>', $text);
    enthaelt('Du gibst den Platz von ' . e(nb_kindname($kind)) . ' (' . e((string) $kind['gruppe']) . ') für ' . e(nb_datum_lang($datum))
        . ' an ' . e(nb_kindname($anderes)) . ' (' . e((string) $anderes['gruppe']) . ') weiter.', $text, 'Kind, Tag und das andere Kind');
    enthaelt('Zurückholen kannst du ihn nicht selbst, das kann nur die Leitung.', $text, 'Was danach nicht mehr geht');
    enthaelt('Direkt wieder nehmen wie nach „Platz abgeben“ geht danach nicht.', $text);
    enthaelt('>Ja, Platz weitergeben</button>', $text);
    enthaelt('>Abbrechen</a>', $text);
    gleich($verlauf, count($app->nb()->verlauf($tagId)), 'Erster Klick: kein Schritt');
    gleich('ohne', rueckStand($app->nb(), $tagId, $ohne[0]));

    $felder = rueckFelder($text);
    gleich('ja', $felder['bestaetigung'] ?? '');
    gleich('weitergeben', $felder['aktion'] ?? '');
    gleich((string) $ohne[0], $felder['an_id'] ?? '', 'Die Auswahl geht unverändert durch');
    gleich((string) $sicher[0], $felder['kind_id'] ?? '');

    // Schutz eines anderen Geräts: nichts
    $app->anfrage('e', 'POST', '/', ['schutz' => $app->schutz('x', '/admin')] + $felder);
    enthaelt('Das Formular war abgelaufen', $app->anfrage('e', 'GET', $link)['text']);
    gleich('ohne', rueckStand($app->nb(), $tagId, $ohne[0]));

    $antwort = $app->anfrage('e', 'POST', '/', $felder);
    gleich(303, $antwort['status']);
    enthaelt('Der Platz ist an ' . e(nb_kindname($anderes)) . ' weitergegeben', $app->anfrage('e', 'GET', $antwort['ziel'])['text']);
    gleich('abgegeben', rueckStand($app->nb(), $tagId, $sicher[0]));
    gleich('not', rueckStand($app->nb(), $tagId, $ohne[0]));
});

test('Rückfrage „Platz weitergeben“ bei versteckten Namen: Vorname und Gruppe wie eingegeben, keine Suche beim ersten Klick', function (): void {
    $cgi = rueckCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, $tagId, $sicher, $ohne] = rueckApp($cgi, true);
    $link = '/?tag=' . $datum;
    $nb = $app->nb();
    $eigen = $nb->kind($sicher[0]);
    $anderes = $nb->kind($ohne[0]);
    $fuechse = (int) $anderes['gruppe_id'];
    $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => (string) $eigen['vorname'], 'gruppe_id' => (string) $fuechse]);
    $versuche = rueckVersuche($app);

    // Ein falscher Name: die Rückfrage nennt ihn, gesucht wird erst nach dem „Ja“.
    $text = rueckErsterKlick($app, 'e', $link, ['aktion' => 'weitergeben', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_vorname' => 'Gibts<nicht>', 'an_gruppe_id' => (string) $fuechse]);
    enthaelt('an „Gibts&lt;nicht&gt;“ aus der Gruppe Füchse weiter.', $text, 'Wie eingegeben, maskiert');
    gleich($versuche, rueckVersuche($app), 'Erster Klick: kein Fehlversuch');
    foreach ($nb->kinder() as $kind) {
        if ((int) $kind['id'] !== (int) $eigen['id']) {
            enthaeltNicht('>' . $kind['vorname'] . '<', $text, 'Kein fremder Name');
            enthaeltNicht(' ' . $kind['vorname'] . ' ', $text, 'Kein fremder Name');
        }
    }
    $felder = rueckFelder($text);
    gleich('Gibts<nicht>', $felder['an_vorname'] ?? '');
    $app->anfrage('e', 'POST', '/', $felder);
    enthaelt('Nicht gefunden. Prüf bitte Vorname und Gruppe.', $app->anfrage('e', 'GET', $link)['text']);
    gleich($versuche + 1, rueckVersuche($app), 'Ein Fehlversuch erst beim „Ja“');

    // Eine Nummer statt des Namens zählt nicht: ohne Vornamen keine Rückfrage.
    $seite = $app->schicken('e', $link, ['aktion' => 'weitergeben', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) $ohne[0]]);
    enthaelt('Gib bitte den Vornamen des anderen Kindes ein und wähl seine Gruppe.', $seite['text']);
    enthaeltNicht(e(nb_kindname($anderes)), (string) preg_replace('~<ul class="kommentare">.*?</ul>~s', '', $seite['text']), 'Der Name wird nicht verraten');

    // Richtiger Name in anderer Schreibweise: geht unverändert durch und wird nach dem „Ja“ gefunden.
    $eingabe = ' ' . strtoupper((string) $anderes['vorname']) . ' ';
    $text = rueckErsterKlick($app, 'e', $link, ['aktion' => 'weitergeben', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_vorname' => $eingabe, 'an_gruppe_id' => (string) $fuechse]);
    enthaelt('an „' . e(trim($eingabe)) . '“ aus der Gruppe Füchse weiter.', $text);
    $felder = rueckFelder($text);
    gleich($eingabe, $felder['an_vorname'] ?? '', 'Vorname unverändert');
    gleich((string) $fuechse, $felder['an_gruppe_id'] ?? '', 'Gruppe unverändert');
    wahr(!isset($felder['an_id']), 'Keine Nummer');
    gleich('ohne', rueckStand($app->nb(), $tagId, $ohne[0]));
    $app->anfrage('e', 'POST', '/', $felder);
    enthaelt('weitergegeben', $app->anfrage('e', 'GET', $link)['text']);
    gleich('not', rueckStand($app->nb(), $tagId, $ohne[0]));
    gleich('abgegeben', rueckStand($app->nb(), $tagId, $sicher[0]));
});

test('Rückfrage: die Leitung gibt ohne Rückfrage ab und weiter; Fragen und Antworten nennen die Rückfrage', function (): void {
    $cgi = rueckCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    [$app, $datum, $tagId, $sicher, $ohne] = rueckApp($cgi);
    $admin = '/admin?seite=tag&datum=' . $datum;
    $seite = $app->schicken('l', $admin, ['aktion' => 'schritt', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'was' => 'abgabe']);
    enthaeltNicht('eltern-frage', $seite['text']);
    gleich('abgegeben', rueckStand($app->nb(), $tagId, $sicher[0]), 'Leitung: ein Klick gibt ab');
    $seite = $app->schicken('l', $admin, ['aktion' => 'weitergeben', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1], 'an_id' => (string) $ohne[0]]);
    enthaelt('Der Platz ist weitergegeben', $seite['text']);
    gleich('not', rueckStand($app->nb(), $tagId, $ohne[0]), 'Leitung: ein Klick gibt weiter');

    $text = $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'];
    enthaelt('Vor dem Abgeben und Weitergeben fragt die Seite noch einmal nach; erst „Ja, Platz abgeben“ bzw. „Ja, Platz weitergeben“ führt es aus.', $text);
});
