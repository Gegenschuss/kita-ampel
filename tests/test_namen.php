<?php
// Namen auf der Eltern-Seite verstecken.
//
// - Schalter aus: die Eltern-Seite ist unverändert. (Eine neue Datenbank startet mit „an“, test_kern.)
// - Schalter an: ohne Eingabe steht kein Kindername im Quelltext der Eltern-Seite (außer in Kommentaren
//   von vor dem Umschalten). Ein neuer Kommentar trägt nur die Gruppe: „Eltern (Gruppe …)“.
// - Vorname + Gruppe eintippen: das eigene Kind erscheint mit Stand und Knöpfen; Abgeben und Notplatz gehen.
// - Falsche Eingabe: nur „nicht gefunden“; nach 5 Fehlversuchen eine Viertelstunde Pause (wie beim Passwort).
// - Ein Cookie aus der Ankreuz-Liste zeigt bei versteckten Namen kein Kind.
//
// Nur erfundene Namen. Die Seiten laufen wie in test_seiten.php durch php-cgi.

declare(strict_types=1);

/** Die Hilfen der Seitentests; bei „php tests/run.php namen“ ist test_seiten.php noch nicht geladen. */
function namenCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

/** Erfundene Namen, die sonst auf keiner Seite vorkommen. Pimmo gibt es in zwei Gruppen, Mohn zweimal in einer. */
const NAMEN_LISTE = "## Eulen (U3)\n- Pimmo\n- Quarla\n- Ödilo\n- Mohn; K.\n- Mohn; T.\n\n## Igel (U3)\n- Zirbel\n\n"
    . "## Füchse (Ü3)\n- Pimmo\n- Brasko\n- Tuvalo\n- Wimsel\n";

const NAMEN_ALLE = ['Pimmo', 'Quarla', 'Ödilo', 'Mohn', 'Zirbel', 'Brasko', 'Tuvalo', 'Wimsel'];

/** Leitung angemeldet, Liste eingespielt, U3 (3 Plätze) und Ü3 (2 Plätze) ausgelöst. */
function namenApp(string $cgi, bool $verstecken): array
{
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => NAMEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'U3', 'plaetze' => '3']);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '2']);
    if ($verstecken) {
        $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
        enthaelt('Die Namen auf der Eltern-Seite sind jetzt versteckt', $seite['text']);
    }
    return [$app, $datum];
}

/** Die Gruppe nach Name (erste mit diesem Namen). */
function namenGruppe(Notbetreuung $nb, string $name): int
{
    foreach ($nb->gruppen() as $gruppe) {
        if ((string) $gruppe['name'] === $name) {
            return (int) $gruppe['id'];
        }
    }
    throw new Fehlschlag('Gruppe fehlt: ' . $name);
}

function namenKind(Notbetreuung $nb, string $vorname, string $gruppe, string $zusatz = ''): int
{
    foreach ($nb->kinder() as $kind) {
        if ((string) $kind['vorname'] === $vorname && (string) $kind['gruppe'] === $gruppe && (string) $kind['zusatz'] === $zusatz) {
            return (int) $kind['id'];
        }
    }
    throw new Fehlschlag('Kind fehlt: ' . $vorname);
}

/**
 * Die Seite ohne die Liste der Kommentare und ohne die kurze Zeile zum neuesten
 * Kommentar unter der Ampel (dort steht „Eltern von …“ mit Absicht, dieselben Worte wie unten).
 */
function namenOhneKommentare(string $html): string
{
    return (string) preg_replace(['~<ul class="kommentare">.*?</ul>~s', '~<p class="kommentar-kurz">.*?</p>~s'], '', $html);
}

function namenKeinName(string $html, string $was): void
{
    $html = namenOhneKommentare($html);
    foreach (NAMEN_ALLE as $name) {
        enthaeltNicht($name, $html, $was . ': Name ' . $name);
        enthaeltNicht(htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $html, $was);
    }
}

// ---------------------------------------------------------------- Finden (ohne Seiten)

test('Kind finden: Vorname + Gruppe, ohne Groß- und Kleinschreibung und ohne Leerzeichen am Rand', function (): void {
    $nb = neueApp();
    $eulen = $nb->gruppeAnlegen('Eulen', 'U3');
    $igel = $nb->gruppeAnlegen('Igel', 'U3');
    $pimmoE = $nb->kindAnlegen('Pimmo', '', $eulen);
    $pimmoI = $nb->kindAnlegen('Pimmo', 'B.', $igel);
    $oedilo = $nb->kindAnlegen('Ödilo', '', $eulen);
    $mohnK = $nb->kindAnlegen('Mohn', 'K.', $eulen);
    $mohnT = $nb->kindAnlegen('Mohn', 'T.', $eulen);
    $anna = $nb->kindAnlegen('Anna Lena', '', $eulen);

    gleich($pimmoE, (int) $nb->kindFinden('Pimmo', $eulen)['id']);
    gleich($pimmoE, (int) $nb->kindFinden('  pIMMO ', $eulen)['id'], 'Groß/klein und Ränder egal');
    gleich($pimmoI, (int) $nb->kindFinden('pimmo', $igel)['id'], 'Derselbe Vorname in einer anderen Gruppe');
    gleich($oedilo, (int) $nb->kindFinden('ödilo', $eulen)['id'], 'Umlaut groß und klein');
    gleich($anna, (int) $nb->kindFinden('anna   lena', $eulen)['id'], 'Leerzeichen in der Mitte zählen einfach');
    gleich(null, $nb->kindFinden('Mohn', $eulen), 'Zwei Kinder gleichen Vornamens: ohne Zusatz kein Treffer');
    gleich($mohnK, (int) $nb->kindFinden('mohn k.', $eulen)['id'], 'Mit Zusatz');
    gleich($mohnT, (int) $nb->kindFinden('Mohn T', $eulen)['id'], 'Zusatz ohne Punkt');
    gleich(null, $nb->kindFinden('Pimmo', 999), 'Gruppe gibt es nicht');
    gleich(null, $nb->kindFinden('Zirbel', $eulen), 'Name gibt es nicht');
    gleich(null, $nb->kindFinden('', $eulen));
    gleich(null, $nb->kindFinden('Pimm', $eulen), 'Nur ganze Namen');

    // Ausgetragene Kinder werden nicht gefunden.
    $kind = $nb->kind($pimmoE);
    $nb->kindAendern($pimmoE, 'Pimmo', '', $eulen, false);
    gleich(null, $nb->kindFinden('Pimmo', $eulen), 'Ausgetragen');
});

test('Einstellung: umschalten, als Zeile bei den Einstellungen, ohne Wechsel am Aufbau der Datenbank', function (): void {
    $nb = neueApp();
    gleich(false, $nb->namenVersteckt(), 'Vorgabe');
    $nb->setzeNamenVerstecken(true);
    gleich(true, $nb->namenVersteckt());
    gleich('1', $nb->einstellung('namen_verstecken'));
    $nb->setzeNamenVerstecken(false);
    gleich(false, $nb->namenVersteckt());
    $db = nb_db_oeffnen(':memory:');
    // Das Verstecken der Namen ändert den Aufbau der Datenbank nicht.
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn(), 'user_version: das Verstecken ändert nichts');
});

// ---------------------------------------------------------------- Seiten

test('Schalter aus: die Eltern-Seite ist unverändert (Liste mit Namen, Ankreuz-Liste, keine Eingabe)', function (): void {
    $cgi = namenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum] = namenApp($cgi, false);
    $link = '/?tag=' . $datum;
    $vorher = $app->anfrage('e', 'GET', $link)['text'];
    enthaelt('Brasko', $vorher, 'Namen in der Liste');
    enthaelt('name="kinder[]"', $vorher, 'Ankreuz-Liste');
    enthaeltNicht('name="vorname"', $vorher, 'Keine Eingabe');
    enthaeltNicht('Warum sehe ich keine Namen?', $vorher);

    // Einmal an und wieder aus: dieselbe Seite wie vorher (bis auf den Formular-Schutz nichts Neues).
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '0']);
    enthaelt('wieder zu sehen', $seite['text']);
    gleich($vorher, $app->anfrage('e', 'GET', $link)['text'], 'Seite nach Aus wie vorher');
});

test('Schalter an: ohne Eingabe kein Kindername im Quelltext der Eltern-Seite, nur Zahlen je Bereich', function (): void {
    $cgi = namenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum] = namenApp($cgi, true);
    $nb = $app->nb();
    $nb->kommentarAnlegen($datum, 'Eltern von Quarla', 'Wer tauscht?', nb_jetzt());
    $link = '/?tag=' . $datum;

    $text = $app->anfrage('e', 'GET', $link)['text'];
    enthaelt('Ampel auf Rot', $text);
    namenKeinName($text, 'Rot ohne Eingabe');
    enthaeltNicht('name="kinder[]"', $text, 'Keine Ankreuz-Liste');
    enthaeltNicht('<ul class="liste">', $text, 'Keine Liste mit Namen');
    enthaeltNicht('Ohne Platz (', $text);
    enthaeltNicht('name="kind_id"', $text, 'Keine Nummern von Kindern');
    enthaelt('3 Plätze · 3 belegt · <strong>0 frei</strong>', $text, 'Zahlen U3');
    enthaelt('2 Plätze · 2 belegt · <strong>0 frei</strong>', $text, 'Zahlen Ü3');
    gleich(2, substr_count($text, '<section class="karte bereich">'), 'Je Bereich eine Karte');
    enthaelt('name="vorname"', $text, 'Eingabe des Vornamens');
    enthaelt('<option value="' . namenGruppe($nb, 'Füchse') . '">Füchse (Ü3)</option>', $text, 'Gruppen dürfen in der Auswahl stehen');
    enthaelt('Eltern von Quarla', $text, 'Kommentare zeigen den Vornamen');
    wahr(preg_match('~<p class="kommentar-kurz">.*?</p>~s', $text, $kurz) === 1, 'Die kurze Zeile zum neuesten Kommentar');
    wahr(strpos($kurz[0], '<p class="kommentar-kurz"><span class="von">Eltern von Quarla</span> ') === 0, 'Die Zeile zeigt nur den Absender des Kommentars wie unten');
    enthaelt('Warum sehe ich keine Namen?', $text, 'Eine Frage dazu bei den Fragen und Antworten');

    // Grün (heute ist nichts ausgelöst): auch keine Namen
    namenKeinName($app->anfrage('e', 'GET', '/')['text'], 'Grün');

    // Die Leitung sieht weiter alles.
    $tag = $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum)['text'];
    foreach (['Pimmo', 'Brasko', 'Zirbel'] as $name) {
        enthaelt($name, $tag, 'Leitung, Seite Tag');
    }
    enthaelt('Brasko', $app->anfrage('l', 'GET', '/admin?seite=kinder')['text'], 'Leitung, Seite Kinder');
    enthaelt('Zurzeit <strong>versteckt</strong>', $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text']);
});

test('Schalter an: richtiger Vorname + Gruppe zeigt nur dieses Kind mit Stand und Knöpfen; Abgeben, Notplatz, Geschwister, Kommentar', function (): void {
    $cgi = namenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum] = namenApp($cgi, true);
    $nb = $app->nb();
    $link = '/?tag=' . $datum;
    $fuechse = namenGruppe($nb, 'Füchse');
    $tagU3 = (int) $nb->tag($datum, 'U3')['id'];
    $sicher = mitPlatz($nb, $tagU3, 'sicher');
    $kind = $nb->kind($sicher[0]);
    wahr((string) $kind['gruppe'] === 'Eulen' || (string) $kind['gruppe'] === 'Igel');

    // Eintippen in anderer Schreibweise
    $eingabe = '  ' . strtoupper((string) $kind['vorname']) . ' ' . (string) $kind['zusatz'] . ' ';
    $seite = $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => $eingabe, 'gruppe_id' => (string) $kind['gruppe_id']]);
    enthaelt('Gefunden: ' . e(nb_kindname($kind)), $seite['text']);
    $mein = namenMeinKind($seite['text']);
    enthaelt(e(nb_kindname($kind)), $mein, 'Das eigene Kind steht bei „Mein Kind“');
    enthaelt('<span class="marke sicher">hat einen Platz</span>', $mein, 'mit Stand');
    enthaelt('Platz abgeben', $mein, 'und Knopf');
    // Sonst kein Name: alle anderen Namen fehlen weiter.
    foreach (['Quarla', 'Zirbel', 'Brasko', 'Tuvalo', 'Wimsel'] as $name) {
        if ($name !== (string) $kind['vorname']) {
            enthaeltNicht($name, namenOhneKommentare($seite['text']), 'Fremder Name ' . $name);
        }
    }

    // Abgeben und wieder nehmen
    $seite = $app->schicken('e', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagU3, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist abgegeben', $seite['text']);
    enthaelt('3 Plätze · 2 belegt · <strong>1 frei</strong>', $seite['text'], 'Die Zahlen folgen');
    $seite = $app->schicken('e', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagU3, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist belegt', $seite['text']);

    // Geschwister: ein zweites Kind eingeben, ohne Platz; Notplatz, sobald einer frei ist
    $tagUe3 = (int) $nb->tag($datum, 'UE3')['id'];
    // Nicht zweimal derselbe Vorname (Pimmo gibt es in zwei Gruppen): sonst stünde er nach dem Entfernen noch beim ersten Kind.
    $ohne = array_values(array_filter(
        mitPlatz($nb, $tagUe3, 'ohne'),
        static fn (int $id): bool => (string) $nb->kind($id)['vorname'] !== (string) $kind['vorname']
    ));
    $zweites = $nb->kind($ohne[0]);
    $seite = $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => strtolower((string) $zweites['vorname']), 'gruppe_id' => (string) $fuechse]);
    enthaelt('Gefunden: ' . e((string) $zweites['vorname']), $seite['text']);
    $mein = namenMeinKind($seite['text']);
    enthaelt(e(nb_kindname($kind)), $mein, 'Das erste Kind bleibt');
    enthaelt(e((string) $zweites['vorname']), $mein, 'Das zweite Kind kommt dazu');
    enthaelt('<span class="marke ohne">ohne Platz</span>', $mein);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'plaetze', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagUe3, 'plaetze' => '3']);
    $seite = $app->schicken('e', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagUe3, 'kind_id' => (string) $ohne[0]]);
    enthaelt('Der Platz ist belegt', $seite['text']);
    gleich([$ohne[0]], mitPlatz($app->nb(), $tagUe3, 'not'));

    // Kommentar: Hinweis am Feld, am Kommentar steht nur die Gruppe (Geschwister in zwei Gruppen: beide), kein Vorname
    enthaelt(e(Ansicht::KOMMENTAR_SATZ_VERSTECKT), $seite['text'], 'Hinweis am Feld');
    enthaeltNicht('Am Kommentar steht der Vorname deines Kindes', $seite['text'], 'Hinweis am Feld: nicht der Satz mit Vornamen');
    $seite = $app->schicken('e', $link, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Danke!']);
    $von = 'Eltern (Gruppe ' . (string) $kind['gruppe'] . ' und ' . (string) $zweites['gruppe'] . ')';
    $alle = $app->nb()->kommentare($datum);
    gleich($von, (string) end($alle)['von'], 'Gespeichert: nur die Gruppen');
    enthaelt(e($von), $seite['text']);
    enthaeltNicht('Eltern von ' . e(nb_kindname($kind)), $seite['text'], 'Kein Vorname am Kommentar');

    // Ein Kind vom Gerät entfernen
    $seite = $app->schicken('e', $link, ['aktion' => 'entfernen', 'datum' => $datum, 'kind_id' => (string) $ohne[0]]);
    enthaelt('Das Kind ist von diesem Gerät entfernt', $seite['text']);
    enthaeltNicht(e((string) $zweites['vorname']), namenMeinKind($seite['text']));

    // Ein anderes Gerät sieht weiter keine Namen.
    namenKeinName($app->anfrage('f', 'GET', $link)['text'], 'Anderes Gerät');
});

/** „Mein Kind“ bis zur ersten Karte eines Bereichs. */
function namenMeinKind(string $html): string
{
    $a = strpos($html, '<section class="karte mein">');
    $b = strpos($html, '<section class="karte bereich">');
    if ($a === false || $b === false || $b < $a) {
        throw new Fehlschlag('„Mein Kind“ oder die Bereiche fehlen');
    }
    return substr($html, $a, $b - $a);
}

test('Schalter an: falsche Eingabe sagt nur „nicht gefunden“; nach 5 Fehlversuchen eine Viertelstunde Pause', function (): void {
    $cgi = namenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum] = namenApp($cgi, true);
    $nb = $app->nb();
    $link = '/?tag=' . $datum;
    $igel = namenGruppe($nb, 'Igel');
    $eulen = namenGruppe($nb, 'Eulen');

    $falsch = [
        ['Zirbel', $eulen],   // Name gibt es, aber in einer anderen Gruppe
        ['Gibtsnicht', $eulen], // Name gibt es nicht
        ['Mohn', $eulen],     // nicht eindeutig
        ['Quarla', 0],        // keine Gruppe
    ];
    $meldungen = [];
    foreach ($falsch as [$name, $gruppe]) {
        $seite = $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => $name, 'gruppe_id' => (string) $gruppe]);
        preg_match('~<p class="meldung fehler" role="status">(.*?)</p>~', $seite['text'], $m);
        $meldungen[] = $m[1] ?? '';
        namenKeinName($seite['text'], 'Nach falscher Eingabe ' . $name);
    }
    gleich(['Nicht gefunden. Prüf bitte Vorname und Gruppe.'], array_values(array_unique($meldungen)), 'Immer dieselbe Meldung, ohne Hinweis, was falsch war');

    // Der 5. Fehlversuch, danach ist auch die richtige Eingabe gebremst.
    $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => 'Noch falsch', 'gruppe_id' => (string) $igel]);
    $seite = $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => 'Zirbel', 'gruppe_id' => (string) $igel]);
    enthaelt('Zu viele Versuche. Versuch es bitte in einer Viertelstunde noch einmal.', $seite['text']);
    namenKeinName($seite['text'], 'Gebremst');
    gleich(true, $app->nb()->gebremst('kind', '203.0.113.7', time()), 'Gezählt wie beim Passwort');
    gleich(false, $app->nb()->gebremst('kind', '203.0.113.7', time() + 901), 'Nach einer Viertelstunde geht es wieder');
});

test('Schalter an: ein Cookie aus der Ankreuz-Liste und eine gefälschte Auswahl zeigen kein Kind', function (): void {
    $cgi = namenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum] = namenApp($cgi, false);
    $nb = $app->nb();
    $link = '/?tag=' . $datum;
    $brasko = namenKind($nb, 'Brasko', 'Füchse');

    // Solange die Namen zu sehen sind, wählt ein Gerät aus der Liste.
    $seite = $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $brasko]]);
    enthaelt('Deine Auswahl ist gespeichert', $seite['text']);

    // Danach versteckt die Leitung die Namen: die alte Auswahl gilt nicht mehr.
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
    $text = $app->anfrage('e', 'GET', $link)['text'];
    namenKeinName($text, 'Alte Auswahl');
    enthaelt('name="vorname"', $text, 'Das Gerät wird nach dem Namen gefragt');

    // Die Ankreuz-Liste lässt sich nicht mehr von Hand schicken.
    $seite = $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $brasko]]);
    enthaelt('Gib bitte den Vornamen deines Kindes ein', $seite['text']);
    namenKeinName($seite['text'], 'Ankreuz-Liste von Hand');

    // Ein Schritt für ein fremdes Kind geht nicht, auch nicht mit seiner Nummer.
    $tagUe3 = (int) $nb->tag($datum, 'UE3')['id'];
    $seite = $app->schicken('e', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagUe3, 'kind_id' => (string) $brasko]);
    enthaelt('Wähl bitte zuerst dein Kind aus', $seite['text']);
    namenKeinName($seite['text'], 'Schritt mit fremder Nummer');

    // Über die Eingabe gewählt, bleibt das Kind auch nach dem Ausschalten.
    $app->schicken('e', $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => 'brasko', 'gruppe_id' => (string) namenGruppe($nb, 'Füchse')]);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '0']);
    enthaelt('Brasko</strong>', namenMeinKind($app->anfrage('e', 'GET', $link)['text']), 'Eingegebenes Kind bleibt');
});

test('Schalter und Eltern-Passwort sind unabhängig: erst das Passwort, dann die Eingabe', function (): void {
    $cgi = namenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    [$app, $datum] = namenApp($cgi, true);
    $link = '/?tag=' . $datum;
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'eltern_passwort', 'seite' => 'einstellungen', 'an' => '1', 'passwort' => 'sonnenblume']);
    $seite = $app->anfrage('e', 'GET', $link);
    enthaelt('name="passwort"', $seite['text'], 'Zuerst das Passwort');
    enthaeltNicht('name="vorname"', $seite['text']);
    $app->schicken('e', $link, ['passwort' => 'sonnenblume']);
    $seite = $app->anfrage('e', 'GET', $link);
    enthaelt('name="vorname"', $seite['text'], 'Danach die Eingabe');
    namenKeinName($seite['text'], 'Mit Passwort');

    // Passwort aus: die Namen bleiben versteckt.
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'eltern_passwort', 'seite' => 'einstellungen', 'an' => '0', 'passwort' => '']);
    $seite = $app->anfrage('f', 'GET', $link);
    enthaelt('name="vorname"', $seite['text']);
    namenKeinName($seite['text'], 'Ohne Passwort');
    gleich(true, $app->nb()->namenVersteckt());
});

test('Den Schalter stellt nur die angemeldete Leitung', function (): void {
    $cgi = namenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $seite = $app->schicken('fremd', '/admin', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
    enthaelt('Melde dich bitte neu an', $seite['text']);
    gleich(false, $app->nb()->namenVersteckt());
    $seite = $app->anfrage('e', 'POST', '/', ['aktion' => 'namen_verstecken', 'an' => '1', 'schutz' => $app->schutz('e', '/admin')]);
    gleich(303, $seite['status']);
    gleich(false, $app->nb()->namenVersteckt(), 'Über die Eltern-Seite nicht');
});
