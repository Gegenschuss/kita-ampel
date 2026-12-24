<?php
// Der Team-Link: das Team sieht heute und am nächsten Werktag, wer in welchem Bereich kommt, nur zum Lesen.
//
// - Die Leitung legt in den Einstellungen einen Team-Link an, kopiert ihn und kann ihn
//   (mit Häkchen) durch einen neuen ersetzen; der alte geht dann nicht mehr.
// - Der Schlüssel: 32 Hex-Zeichen aus der sicheren Zufallsquelle, verglichen mit hash_equals.
// - /team/<Schlüssel>: heute und darunter der nächste Werktag (Freitag: Montag), je Bereich die Kinder mit sicherem und mit
//   freiem Platz und die Abholzeit; ohne roten Tag „Normaler Betrieb“. Keine Formulare,
//   keine Knöpfe, kein Skript, kein Cookie, noindex, nicht zwischenspeichern.
// - Ein falscher oder alter Schlüssel ergibt 404 und zählt bei der eigenen Bremse des Team-Links (je IP);
//   gebremst kommt der richtige weiter durch, erst nach LINK_SPERRE nicht mehr.
// - „Namen verstecken“ gilt hier nicht; die Seite „Datenschutz“ sagt das.
// - Der Schlüssel steht nicht in der Datensicherung.
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher oder in
// einem Wegwerf-Ordner. IPs nur aus den Bereichen für Dokumentation.

declare(strict_types=1);

/** enthaelt(), SeitenApp und die anderen Hilfen der Seitentests, erst beim Laufen geladen. */
function teamHilfen(): void
{
    if (!function_exists('enthaelt')) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_seiten.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
}

/** Eine App mit erfundenen Kindern: U3 hat zwei sichere Plätze, Vergabe „wer zuerst kommt“. */
function teamApp(): Notbetreuung
{
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 6);
    $nb->setzeVergabe('sofort', 30);
    $nb->setzeSicherePlaetze('U3', 2);
    $nb->setzeSicherePlaetze('UE3', 2);
    return $nb;
}

function teamSeite(Notbetreuung $nb, string $wann): string
{
    return (new Ansicht($nb, zeit($wann), ''))->team();
}

/** Der Abschnitt eines Tages: 0 = heute, 1 = morgen. */
function teamTagTeil(string $html, int $nr): string
{
    $teile = explode('<section class="karte team-tag">', $html);
    wahr(count($teile) === 3, 'genau zwei Tage auf der Seite');
    return substr($teile[$nr + 1], 0, (int) strpos($teile[$nr + 1], '</section>'));
}

/** Der Teil eines Bereichs in einem Tag. */
function teamBereichTeil(string $tag, string $name): string
{
    $start = strpos($tag, '<h3>' . $name . '</h3>');
    wahr($start !== false, 'Bereich ' . $name . ' steht da');
    $rest = substr($tag, (int) $start + 4);
    $ende = strpos($rest, '<h3>');
    return $ende === false ? $rest : substr($rest, 0, $ende);
}

/** Die Kinder eines Stands (sicher, not, ohne) an einem Tag. @return array<int,string> Id => Name */
function teamNamen(Notbetreuung $nb, int $tagId, string $stand): array
{
    $namen = [];
    foreach ($nb->uebersicht($nb->tagNachId($tagId))['kinder'] as $kind) {
        if ((string) $kind['stand'] === $stand) {
            $namen[(int) $kind['id']] = (string) $kind['name'];
        }
    }
    return $namen;
}

/** Ein Tag mit zwei sicheren Plätzen und einem vergebenen freien Platz; gibt die Id zurück. */
function teamTagMitNotplatz(Notbetreuung $nb, string $datum, string $bereich, string $abholen): int
{
    $tag = $nb->ausloesen($datum, $bereich, 4, zeit('2026-12-02 06:30'), null, false, $abholen);
    $nb->schritt($tag, (int) array_key_first(teamNamen($nb, $tag, 'ohne')), 'notplatz', 'leitung', zeit('2026-12-02 06:40'));
    gleich(2, count(teamNamen($nb, $tag, 'sicher')), 'zwei sichere Plätze');
    gleich(1, count(teamNamen($nb, $tag, 'not')), 'ein freier Platz vergeben');
    return $tag;
}

/** Prüft einen roten Bereich: beide Listen mit genau den richtigen Namen, Abholzeit, kein Kind ohne Platz. */
function teamBereichPruefen(Notbetreuung $nb, string $teil, int $tag, string $abholen, string $was): void
{
    enthaelt('<p class="hinweis abholung"><strong>Abholung bis ' . $abholen . '</strong></p>', $teil, $was . ': Abholzeit');
    $sicher = substr($teil, (int) strpos($teil, '<h4>Sicherer Platz'), (int) strpos($teil, '<h4>Freier Platz') - (int) strpos($teil, '<h4>Sicherer Platz'));
    $frei = substr($teil, (int) strpos($teil, '<h4>Freier Platz'));
    enthaelt('<h4>Sicherer Platz (2)</h4>', $teil, $was);
    enthaelt('<h4>Freier Platz (1)</h4>', $teil, $was);
    foreach (teamNamen($nb, $tag, 'sicher') as $name) {
        enthaelt('<li>' . $name . ' <span class="leise">', $sicher, $was . ': sicher ' . $name);
        enthaeltNicht($name, $frei, $was . ': nicht unter frei ' . $name);
    }
    foreach (teamNamen($nb, $tag, 'not') as $name) {
        enthaelt('<li>' . $name . ' <span class="leise">', $frei, $was . ': frei ' . $name);
        enthaeltNicht($name, $sicher, $was . ': nicht unter sicher ' . $name);
    }
    foreach (teamNamen($nb, $tag, 'ohne') as $name) {
        enthaeltNicht('<li>' . $name . ' ', $teil, $was . ': ohne Platz nicht genannt ' . $name);
    }
    enthaelt('Ein Platz ist noch frei.', $teil, $was . ': vier Plätze, drei belegt');
}

// ------------------------------------------------------------ ohne Seiten

test('Team-Link: erst keiner; neu = 32 Hex-Zeichen; nur der jetzige gilt; ein neuer ersetzt den alten; Verlauf ohne Schlüssel', function (): void {
    $nb = teamApp();
    gleich(null, $nb->teamLink(), 'am Anfang keiner');
    wahr(!$nb->teamLinkPruefen(''), 'leer gilt nicht, auch ohne Link');
    $eins = $nb->teamLinkNeu(zeit('2026-12-02 07:00'));
    wahr(preg_match('/^[0-9a-f]{32}$/', $eins) === 1, '32 Hex-Zeichen');
    gleich($eins, $nb->teamLink());
    wahr($nb->teamLinkPruefen($eins), 'der jetzige gilt');
    wahr($nb->teamLinkPruefen(strtoupper($eins)), 'Großbuchstaben egal');
    foreach (['', substr($eins, 0, 31), $eins . '0', str_repeat('0', 32), 'team'] as $falsch) {
        wahr(!$nb->teamLinkPruefen($falsch), 'falsch: ' . $falsch);
    }
    $zwei = $nb->teamLinkNeu(zeit('2026-12-02 07:05'));
    wahr($zwei !== $eins, 'ein anderer');
    wahr(!$nb->teamLinkPruefen($eins), 'der alte geht nicht mehr');
    wahr($nb->teamLinkPruefen($zwei));
    gleich(['team_link', 'team_link'], array_column($nb->technikVerlauf(), 'was'), 'zweimal im Verlauf');
    enthaeltNichtRoh($eins, (string) json_encode($nb->technikVerlauf()), 'kein Schlüssel im Verlauf');
    // Ein von Hand verdorbener Wert gilt nicht.
    $nb->setze('team_link', 'ABC');
    gleich(null, $nb->teamLink());
    wahr(!$nb->teamLinkPruefen('ABC') && !$nb->teamLinkPruefen('abc'));
});

function enthaeltNichtRoh(string $nadel, string $text, string $was): void
{
    if (strpos($text, $nadel) !== false) {
        throw new Fehlschlag($was);
    }
}

test('Datensicherung: der Team-Link steht nicht in der Kopie; in der App gilt er weiter', function (): void {
    $ordner = sys_get_temp_dir() . '/nb-team-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    try {
        $nb = new Notbetreuung(nb_db_oeffnen($ordner . '/app.sqlite'));
        $code = $nb->teamLinkNeu(zeit('2026-12-02 07:00'));
        $nb->sicherungSchreiben($ordner . '/kopie.sqlite');
        $kopie = new Notbetreuung(nb_db_oeffnen($ordner . '/kopie.sqlite'));
        gleich(null, $kopie->teamLink(), 'Kopie: kein Team-Link');
        wahr(!$kopie->teamLinkPruefen($code), 'Kopie: der alte Schlüssel gilt dort nicht');
        wahr(strpos((string) file_get_contents($ordner . '/kopie.sqlite'), $code) === false, 'Kopie: der Schlüssel steht nirgends in der Datei');
        gleich($code, $nb->teamLink(), 'App: der Team-Link bleibt');
        wahr($nb->teamLinkPruefen($code));
        $kopie = null;
        $nb = null;
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        rmdir($ordner);
    }
});

// ------------------------------------------------------------ die Seite

test('Seite: heute rot (nur U3), morgen nicht: U3 mit beiden Listen und Abholzeit, Ü3 und morgen „Normaler Betrieb“', function (): void {
    teamHilfen();
    $nb = teamApp();
    $tag = teamTagMitNotplatz($nb, '2026-12-02', 'U3', '14:00');
    $seite = teamSeite($nb, '2026-12-02 07:30');
    $heute = teamTagTeil($seite, 0);
    $morgen = teamTagTeil($seite, 1);
    enthaelt('<h2>Heute, Mittwoch, 2. Dezember 2026</h2>', $heute);
    enthaelt('<h2>Morgen, Donnerstag, 3. Dezember 2026</h2>', $morgen, 'morgen = der nächste Werktag');
    teamBereichPruefen($nb, teamBereichTeil($heute, 'U3'), $tag, '14:00', 'heute U3');
    enthaelt('<p class="team-normal">Normaler Betrieb</p>', teamBereichTeil($heute, 'Ü3'), 'Ü3 ist heute nicht rot');
    enthaelt('<p class="team-normal"><strong>Normaler Betrieb</strong></p>', $morgen, 'morgen ohne Rot');
    enthaeltNicht('<h3>', $morgen, 'morgen ohne Bereiche');
    enthaeltNicht('<li>', $morgen, 'morgen ohne Namen');
    enthaelt(Ansicht::TEAM_SATZ, $seite, 'Satz: bis morgen kann sich etwas ändern');
    enthaelt('Stand: 07:30 Uhr', $seite);
});

test('Seite: nur morgen rot (nur Ü3): heute „Normaler Betrieb“, morgen Ü3 mit beiden Listen; gleich aufgebaut', function (): void {
    teamHilfen();
    $nb = teamApp();
    $tag = teamTagMitNotplatz($nb, '2026-12-03', 'UE3', '15:30');
    $seite = teamSeite($nb, '2026-12-02 18:00');
    $heute = teamTagTeil($seite, 0);
    $morgen = teamTagTeil($seite, 1);
    enthaelt('<p class="team-normal"><strong>Normaler Betrieb</strong></p>', $heute);
    enthaeltNicht('<li>', $heute, 'heute ohne Namen');
    teamBereichPruefen($nb, teamBereichTeil($morgen, 'Ü3'), $tag, '15:30', 'morgen Ü3');
    enthaelt('<p class="team-normal">Normaler Betrieb</p>', teamBereichTeil($morgen, 'U3'), 'U3 ist morgen nicht rot');

    // Beide Tage rot: derselbe Aufbau; ein Tag ohne Abholzeit zeigt keine.
    teamTagMitNotplatz($nb, '2026-12-02', 'U3', '');
    $beide = teamSeite($nb, '2026-12-02 18:00');
    $heute = teamTagTeil($beide, 0);
    enthaeltNicht('Abholung bis', $heute, 'ohne Abholzeit keine');
    enthaelt('<h4>Sicherer Platz (2)</h4>', teamBereichTeil($heute, 'U3'));
    gleich(1, substr_count(teamTagTeil($beide, 1), 'Abholung bis 15:30'), 'morgen weiter mit Abholzeit');
    // Am nächsten Tag ist der 3. heute; der 2. steht nicht mehr da.
    $weiter = teamSeite($nb, '2026-12-03 07:00');
    enthaelt('<h2>Heute, Donnerstag, 3. Dezember 2026</h2>', $weiter);
    enthaelt('<h2>Morgen, Freitag, 4. Dezember 2026</h2>', $weiter);
    enthaeltNicht('2. Dezember', $weiter);
});

test('Seite: am Freitag und Samstag steht unter heute der Montag als „Nächster Werktag“, am Sonntag als „Morgen“', function (): void {
    teamHilfen();
    $nb = teamApp();
    $tag = teamTagMitNotplatz($nb, '2026-12-07', 'UE3', '15:00');
    enthaeltNicht('Samstag, 5. Dezember', teamSeite($nb, '2026-12-04 07:30'), 'Freitag: kein Samstag');
    foreach (['2026-12-04 07:30' => 'Freitag', '2026-12-05 10:00' => 'Samstag'] as $wann => $tagName) {
        $seite = teamSeite($nb, $wann);
        $naechster = teamTagTeil($seite, 1);
        enthaelt('<h2>Nächster Werktag, Montag, 7. Dezember 2026</h2>', $naechster, $tagName . ': der Montag');
        teamBereichPruefen($nb, teamBereichTeil($naechster, 'Ü3'), $tag, '15:00', $tagName . ': Montag Ü3');
        enthaeltNicht('Morgen,', $seite, $tagName . ': kein „Morgen“');
        enthaeltNicht('Sonntag, 6. Dezember', $seite, $tagName . ': kein Sonntag');
    }
    enthaelt('<h2>Morgen, Montag, 7. Dezember 2026</h2>', teamTagTeil(teamSeite($nb, '2026-12-06 09:00'), 1), 'Sonntag: morgen ist Montag');
});

test('Seite: nur lesen (keine Formulare, Knöpfe, Felder, Skripte), noindex; Namen auch, wenn sie für die Eltern versteckt sind', function (): void {
    teamHilfen();
    $nb = teamApp();
    $tag = teamTagMitNotplatz($nb, '2026-12-02', 'U3', '14:00');
    $nb->setzeNamenVerstecken(true);
    $seite = teamSeite($nb, '2026-12-02 07:30');
    foreach (['<form', '<button', '<input', '<select', '<textarea', '<script', 'popover', 'method="post"'] as $nicht) {
        enthaeltNicht($nicht, $seite, 'nur lesen');
    }
    enthaelt('<meta name="robots" content="noindex, nofollow, noarchive">', $seite);
    foreach (teamNamen($nb, $tag, 'sicher') + teamNamen($nb, $tag, 'not') as $name) {
        enthaelt('<li>' . $name . ' <span class="leise">', $seite, 'versteckt gilt hier nicht: ' . $name);
    }
    // Gelb ohne Rot: normaler Betrieb mit dem Hinweis der Leitung.
    $nb->setzeGelb('2026-12-03', true, 'Viele krank', '2026-12-02');
    enthaelt('Die Ampel steht auf Gelb: Es kann sein, dass es eine Notbetreuung gibt. Hinweis der Leitung: Viele krank', teamTagTeil(teamSeite($nb, '2026-12-02 07:30'), 1));
});

test('Einstellungen: ohne Link nur „Team-Link anlegen“; mit Link das Feld zum Kopieren und „Neuen Team-Link erzeugen“ mit Häkchen', function (): void {
    teamHilfen();
    $nb = teamApp();
    $ansicht = static function () use ($nb): string {
        return (new Ansicht($nb, zeit('2026-12-02 07:30'), str_repeat('a', 64)))->adminEinstellungen('/admin/eltern', null, 'https://notbetreuung.test');
    };
    $ohne = $ansicht();
    enthaelt('<h2>Team-Link</h2>', $ohne);
    enthaelt('>Team-Link anlegen</button>', $ohne);
    enthaeltNicht('/team/', $ohne);
    enthaeltNicht('/kopieren.js', $ohne, 'ohne Link kein Skript');
    $code = $nb->teamLinkNeu(zeit('2026-12-02 07:00'));
    $mit = $ansicht();
    enthaelt('id="team-link" readonly value="https://notbetreuung.test/team/' . $code . '"', $mit);
    enthaelt('data-kopieren="team-link"', $mit);
    enthaelt('<script src="/kopieren.js" defer></script>', $mit);
    enthaelt('<input type="checkbox" name="sicher" value="1" required>', $mit);
    enthaelt('>Neuen Team-Link erzeugen</button>', $mit);
    enthaeltNicht('>Team-Link anlegen</button>', $mit);
    enthaelt('Team-Link neu erzeugt durch die Leitung', $mit, 'unter „Schritte der Technik“');
});

test('Datenschutz: ein Satz zum Team-Link, auch zu den versteckten Namen', function (): void {
    teamHilfen();
    $seite = (new Ansicht(teamApp(), zeit('2026-12-02 07:30'), ''))->datenschutz();
    enthaelt('Das Team der Kita mit dem Team-Link der Leitung', $seite);
    enthaelt('auch wenn die Leitung die Namen für die Eltern versteckt hat', $seite);
});

// ------------------------------------------------------------ durch die Seiten

test('Durch die Seiten: Leitung legt an und ersetzt; falscher und alter Schlüssel 404 ohne Namen; richtiger ohne Cookie, nicht zwischengespeichert; Bremse je IP', function (): void {
    teamHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->nb()->ausloesen($datum, 'UE3', 3, nb_jetzt(), null, false, '14:00');
    $namen = array_values(teamNamen($app->nb(), (int) $app->nb()->tag($datum, 'UE3')['id'], 'sicher'));
    wahr(count($namen) > 0, 'es gibt Kinder mit Platz');

    // Vor dem Anlegen gibt es keinen Team-Link.
    gleich(404, $app->anfrage('t', 'GET', '/team/' . str_repeat('a', 32))['status'], 'ohne Link 404');

    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'team_link', 'seite' => 'einstellungen']);
    enthaelt('Der Team-Link ist angelegt.', $seite['text']);
    $eins = (string) $app->nb()->teamLink();
    enthaelt('value="http://notbetreuung.test/team/' . $eins . '"', $seite['text']);

    $team = $app->anfrage('t', 'GET', '/team/' . $eins);
    gleich(200, $team['status']);
    enthaelt('Abholung bis 14:00', $team['text']);
    foreach ($namen as $name) {
        enthaelt('<li>' . $name . ' ', $team['text'], 'Name mit gültigem Schlüssel');
    }
    enthaeltNicht('<form', $team['text']);
    gleich('', linkKopfTeam($team, 'Set-Cookie'), 'kein Cookie');
    gleich('no-store', linkKopfTeam($team, 'Cache-Control'), 'nicht zwischenspeichern');
    gleich('noindex, nofollow, noarchive', linkKopfTeam($team, 'X-Robots-Tag'));
    gleich(200, $app->anfrage('t', 'GET', '/team/' . strtoupper($eins) . '/')['status'], 'Großbuchstaben und Schrägstrich am Ende');

    // Ersetzen ohne Häkchen: nichts geändert.
    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'team_link', 'seite' => 'einstellungen']);
    enthaelt('Setze bitte das Häkchen, wenn du den Team-Link ersetzen willst.', $seite['text']);
    gleich($eins, $app->nb()->teamLink());
    // Ohne Anmeldung oder Formular-Schutz: nichts geändert.
    $app->anfrage('fremd', 'POST', '/admin', ['aktion' => 'team_link', 'seite' => 'einstellungen', 'sicher' => '1', 'schutz' => $app->schutz('fremd', '/admin')]);
    $app->anfrage('l', 'POST', '/admin', ['aktion' => 'team_link', 'seite' => 'einstellungen', 'sicher' => '1', 'schutz' => 'falsch']);
    gleich($eins, $app->nb()->teamLink(), 'ohne Anmeldung und Schutz unverändert');

    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'team_link', 'seite' => 'einstellungen', 'sicher' => '1']);
    enthaelt('Der Team-Link ist ersetzt. Der alte geht nicht mehr.', $seite['text']);
    $zwei = (string) $app->nb()->teamLink();
    wahr($zwei !== $eins);

    foreach (['/team/' . $eins => 'alter Schlüssel', '/team/' . str_repeat('0', 32) => 'falscher Schlüssel', '/team/x' => 'kurz', '/team' => 'ohne Schlüssel', '/team/' => 'leer'] as $adresse => $was) {
        $falsch = $app->anfrage('t', 'GET', $adresse);
        gleich(404, $falsch['status'], $was);
        enthaelt('Seite nicht gefunden', $falsch['text'], $was);
        foreach ($namen as $name) {
            enthaeltNicht('<li>' . $name . ' ', $falsch['text'], $was . ': keine Namen');
        }
        gleich('', linkKopfTeam($falsch, 'Set-Cookie'), $was . ': kein Cookie');
    }
    gleich(200, $app->anfrage('t', 'GET', '/team/' . $zwei)['status'], 'der neue geht');

    // Falsche Schlüssel zählen bei der eigenen Bremse des Team-Links (je IP), nicht bei der des Tages-Links.
    $nb = $app->nb();
    $schon = (int) sqlTeam($nb, "SELECT COUNT(*) FROM versuche WHERE art = 'team' AND ip = '203.0.113.7'");
    gleich(4, $schon, 'die falschen Schlüssel mit Inhalt zählen (alt, falsch, kurz, ohne Link)');
    gleich(0, (int) sqlTeam($nb, "SELECT COUNT(*) FROM versuche WHERE art = 'link'"), 'nicht beim Tages-Link');
    for ($i = $schon; $i < Notbetreuung::LINK_VERSUCHE; $i++) {
        $nb->fehlversuch(Notbetreuung::TEAM_ART, '203.0.113.7', time());
    }
    wahr(!$nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.7', time()), 'Der Link der Eltern ist nicht gebremst');
    $gebremst = $app->anfrage('t', 'GET', '/team/' . str_repeat('ab', 16));
    gleich(429, $gebremst['status'], 'gebremst: ein falscher Schlüssel');
    enthaeltNicht('<li>', $gebremst['text']);
    gleich(200, $app->anfrage('t', 'GET', '/team/' . $zwei)['status'], 'der richtige kommt trotz Bremse durch');
    for ($i = Notbetreuung::LINK_VERSUCHE + 1; $i < Notbetreuung::LINK_SPERRE; $i++) {
        $nb->fehlversuch(Notbetreuung::TEAM_ART, '203.0.113.7', time());
    }
    $gesperrt = $app->anfrage('t', 'GET', '/team/' . $zwei);
    gleich(429, $gesperrt['status'], 'nach LINK_SPERRE falschen wartet auch der richtige');
    enthaeltNicht('<li>', $gesperrt['text']);
    $app->ip = '198.51.100.9';
    gleich(200, $app->anfrage('t2', 'GET', '/team/' . $zwei)['status'], 'eine andere IP kommt hinein');
});

function linkKopfTeam(array $antwort, string $name): string
{
    foreach ($antwort['kopf'] as $zeile) {
        if (stripos($zeile, $name . ':') === 0) {
            return trim(substr($zeile, strlen($name) + 1));
        }
    }
    return '';
}

/** Ein Wert aus der Datenbank einer App. */
function sqlTeam(Notbetreuung $nb, string $sql): string
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    return (string) $db->query($sql)->fetchColumn();
}
