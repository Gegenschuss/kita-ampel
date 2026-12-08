<?php
// Eltern-Seite nur mit Tages-Link.
//
// - Ohne gültigen Zugang zeigt die Hauptadresse nur die offene Ampel (Farbe,
//   Hinweis bei Gelb, bei Rot „Checkt eure Mails!“, Ntfy): keine Namen, Gruppen,
//   Kinder, Kommentare, Platz-Zahlen, Formulare, kein Cookie; mit Eltern-Passwort
//   nur für ein Gerät, das es kennt. /l ohne Code und abgelaufene Links zeigen
//   nur das Logo und einen Satz. Kein Schritt der Eltern wirkt ohne Zugang
//   (jeder Zweig, auch JSON).
// - Der Link: /l/ + acht Zeichen aus 31 (ohne 0/O, 1/I/L), zufällig, je Tag
//   einer; gilt bis 24 Uhr dieses Tages (Zeitzone der App, auch an Tagen mit
//   Zeitumstellung); der für morgen ab dem Erzeugen bis morgen 24 Uhr.
// - Das Gerät merkt sich den Zugang in einem gesiegelten Cookie, das mit dem
//   Link endet: um 24 Uhr und beim Erneuern.
// - Bremse nur je IP; eine andere IP kommt mit dem richtigen Link immer hinein.
// - Die Leitung braucht keinen Link, die Technik sieht ihn nirgends.
// - Die Datenbank wird nur ergänzt (eine Zeile bei den Einstellungen).
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher
// oder in einem Wegwerf-Ordner. IPs nur aus den Bereichen für Dokumentation.
// Die Links hier entstehen im Test; einen echten Link gibt es darin nicht.

declare(strict_types=1);

if (!class_exists('SeitenApp', false)) {
    // Nur Klasse und Hilfen von test_seiten.php, seine Tests laufen hier nicht mit.
    $linkVorher = $GLOBALS['nb_tests'];
    require_once __DIR__ . '/test_seiten.php';
    $GLOBALS['nb_tests'] = $linkVorher;
}

const LINK_TEST_PASSWORT_TECHNIK = 'erfunden-technik-4711';

/** Alle Schreibweisen eines Links, wie sie in einer Seite oder Datei stehen könnten. @return array<int,string> */
function linkSchreibweisen(string $code): array
{
    $anzeige = Notbetreuung::linkAnzeige($code);
    return [$code, strtolower($code), $anzeige, strtolower($anzeige)];
}

/** Der ganze Inhalt der Datenbank, um zu zeigen, dass sich nichts geändert hat. */
function linkStand(SeitenApp $app): string
{
    $db = new PDO('sqlite:' . $app->ordner . '/app.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stand = [];
    foreach ($db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $tabelle) {
        $stand[$tabelle] = $db->query('SELECT * FROM "' . $tabelle . '" ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return (string) json_encode($stand);
}

/** Eine Zeile Set-Cookie für $name aus einer Antwort ('' = keine). */
function linkKeksZeile(array $antwort, string $name): string
{
    foreach ($antwort['kopf'] as $zeile) {
        if (stripos($zeile, 'Set-Cookie: ' . $name . '=') === 0) {
            return $zeile;
        }
    }
    return '';
}

function linkKopf(array $antwort, string $name): string
{
    foreach ($antwort['kopf'] as $zeile) {
        if (stripos($zeile, $name . ':') === 0) {
            return trim(substr($zeile, strlen($name) + 1));
        }
    }
    return '';
}

/** Ist das die gesperrte Seite? */
function linkGesperrt(string $html): bool
{
    return strpos($html, 'class="karte gesperrt"') !== false;
}

/** Ist das die offene Eltern-Seite (eine Ampel)? */
function linkOffen(string $html): bool
{
    return strpos($html, '<h2>Ampel auf ') !== false && !linkGesperrt($html);
}

/** Nur die Karte „Link für die Eltern“ aus einer Seite der Leitung ('' = keine Karte). */
function linkKarteAus(string $html): string
{
    $anfang = strpos($html, '<section class="karte eltern-link">');
    $ende = $anfang === false ? false : strpos($html, '</section>', $anfang);
    return $ende === false ? '' : substr($html, $anfang, $ende - $anfang);
}

/** Eine App über php-cgi mit Kindern, einem ausgelösten Tag (Rot) und Gelb für morgen. @return array{0:SeitenApp,1:int} */
function linkApp(string $cgi): array
{
    $app = new SeitenApp($cgi);
    $app->mitZugang = false; // hier geht es um die Sperre selbst
    $nb = $app->nb();
    beispielKinder($nb, 4, 4, 6);
    $jetzt = nb_jetzt();
    $heute = $jetzt->format('Y-m-d');
    $tagId = $nb->ausloesen($heute, 'UE3', 5, $jetzt);
    $nb->setzeGelb(nb_tag_weiter($heute, 1), true, 'Vielleicht morgen', $heute);
    $nb->kommentarAnlegen($heute, 'Eltern von E01', 'Danke!', $jetzt);
    return [$app, $tagId];
}

// ------------------------------------------------------- ohne Seiten

test('Erzeugung: acht Zeichen aus dem Vorrat ohne 0/O/1/I/L, alle verschieden, gleichmäßig; heute und morgen verschieden', function (): void {
    $vorrat = Notbetreuung::LINK_ZEICHEN;
    gleich(31, strlen($vorrat), 'Vorrat');
    gleich(31, count(array_unique(str_split($vorrat))), 'Jedes Zeichen einmal');
    foreach (['0', 'O', '1', 'I', 'L'] as $verwechselbar) {
        wahr(strpos($vorrat, $verwechselbar) === false, 'Kein ' . $verwechselbar);
    }
    gleich(8, Notbetreuung::LINK_LAENGE);
    gleich(852891037441, 31 ** 8, 'Rund eine Billion Möglichkeiten');

    $links = [];
    $zaehler = array_fill_keys(str_split($vorrat), 0);
    for ($i = 0; $i < 3000; $i++) {
        $code = Notbetreuung::linkErzeugen();
        wahr(preg_match('/^[' . $vorrat . ']{8}$/', $code) === 1, 'Form: ' . $code);
        $links[$code] = true;
        foreach (str_split($code) as $z) {
            $zaehler[$z]++;
        }
    }
    gleich(3000, count($links), 'Alle verschieden');
    // 24.000 Zeichen, je Zeichen etwa 774 erwartet; die Grenzen liegen weit außerhalb jeder Zufallsschwankung.
    wahr(min($zaehler) > 550 && max($zaehler) < 1000, 'Jedes Zeichen etwa gleich oft: ' . min($zaehler) . ' bis ' . max($zaehler));

    // Kein Link folgt aus dem Datum: zwei Apps am selben Tag haben verschiedene Links, heute und morgen sind verschieden.
    $jetzt = zeit('2026-12-02 08:00');
    $a = neueApp();
    $b = neueApp();
    $heuteA = $a->elternLink('2026-12-02', $jetzt);
    $morgenA = $a->elternLink('2026-12-03', $jetzt);
    wahr($heuteA !== $b->elternLink('2026-12-02', $jetzt), 'Zwei Apps, derselbe Tag, verschiedene Links');
    wahr($heuteA !== $morgenA, 'Heute und morgen verschieden');
    gleich($heuteA, $a->elternLink('2026-12-02', zeit('2026-12-02 17:00')), 'Einmal erzeugt, bleibt er den Tag über');
    wirft(static function () use ($a, $jetzt): void {
        try {
            $a->elternLink('2026-12-04', $jetzt);
        } catch (InvalidArgumentException $e) {
            throw new Hinweis('nur heute und morgen');
        }
    }, 'Für übermorgen gibt es keinen Link');
    gleich('K7M2-QX9P', Notbetreuung::linkAnzeige('K7M2QX9P'), 'Angezeigt in zwei Vierer-Gruppen');
});

test('Schreibweisen: klein, groß, mit und ohne Bindestrich öffnen; ein Zeichen falsch öffnet nicht', function (): void {
    $nb = neueApp();
    $jetzt = zeit('2026-12-02 08:00');
    $code = $nb->elternLink('2026-12-02', $jetzt);
    $anzeige = Notbetreuung::linkAnzeige($code);
    foreach ([$code, strtolower($code), $anzeige, strtolower($anzeige), substr($code, 0, 2) . '-' . substr($code, 2), ucfirst(strtolower($anzeige))] as $schreibweise) {
        gleich('2026-12-02', $nb->elternLinkPruefen($schreibweise, $jetzt), 'öffnet: ' . $schreibweise);
    }
    for ($stelle = 0; $stelle < 8; $stelle++) {
        $falsch = $code;
        $falsch[$stelle] = $code[$stelle] === 'A' ? 'B' : 'A';
        gleich(null, $nb->elternLinkPruefen($falsch, $jetzt), 'ein Zeichen falsch an Stelle ' . ($stelle + 1));
    }
    foreach (['', substr($code, 0, 7), $code . 'A', str_replace($code[0], '0', $code), str_repeat('-', 9), $code . str_repeat(' ', 50)] as $kaputt) {
        gleich(null, $nb->elternLinkPruefen($kaputt, $jetzt), 'kaputt: ' . zeige($kaputt));
    }
});

test('Tageswechsel mit gestellter Uhr: 23:59 gültig, 00:00 abgelaufen, auch an den Tagen der Zeitumstellung', function (): void {
    // 2026-03-29: die Uhr springt um 2 Uhr auf 3 Uhr (23 Stunden), 2026-10-25: um 3 Uhr zurück auf 2 Uhr (25 Stunden).
    foreach (['2026-12-02', '2026-03-29', '2026-10-25', '2026-12-31'] as $tag) {
        $nb = neueApp();
        $code = $nb->elternLink($tag, zeit($tag . ' 06:00'));
        $zugang = $nb->elternZugang($tag);
        $morgen = nb_tag_weiter($tag, 1);
        foreach (['00:00', '02:30', '03:30', '12:00', '23:59'] as $uhr) {
            gleich($tag, $nb->elternLinkPruefen($code, zeit($tag . ' ' . $uhr)), $tag . ' ' . $uhr . ': Link gilt');
            gleich($tag, $nb->elternZugangGilt($zugang, zeit($tag . ' ' . $uhr)), $tag . ' ' . $uhr . ': Gerät kommt hinein');
        }
        gleich(null, $nb->elternLinkPruefen($code, zeit($morgen . ' 00:00')), $morgen . ' 00:00: Link abgelaufen');
        gleich(null, $nb->elternZugangGilt($zugang, zeit($morgen . ' 00:00')), $morgen . ' 00:00: Gerät gesperrt');
        gleich(null, $nb->elternLinkPruefen($code, zeit(nb_tag_weiter($tag, 3) . ' 12:00')), 'Tage später: abgelaufen');
    }
    // Das Cookie endet genau um 24 Uhr in der Zeitzone der App.
    $zone = new DateTimeZone('Europe/Berlin');
    gleich(zeit('2026-12-03 00:00')->getTimestamp(), Notbetreuung::tagesEnde('2026-12-02', $zone));
    gleich(25 * 3600, Notbetreuung::tagesEnde('2026-10-25', $zone) - Notbetreuung::tagesEnde('2026-10-24', $zone), 'Der lange Tag hat 25 Stunden');
    gleich(23 * 3600, Notbetreuung::tagesEnde('2026-03-29', $zone) - Notbetreuung::tagesEnde('2026-03-28', $zone), 'Der kurze Tag hat 23 Stunden');
    gleich('2026-10-25 23:00:00', gmdate('Y-m-d H:i:s', Notbetreuung::tagesEnde('2026-10-25', $zone)), '24 Uhr MEZ = 23 Uhr UTC');
    gleich('2026-03-29 22:00:00', gmdate('Y-m-d H:i:s', Notbetreuung::tagesEnde('2026-03-29', $zone)), '24 Uhr MESZ = 22 Uhr UTC');
});

test('Link für morgen: gilt ab dem Erzeugen heute und morgen, übermorgen nicht; ein Gerät damit kommt heute und morgen hinein', function (): void {
    $nb = neueApp();
    $abend = zeit('2026-12-02 19:30');
    $heute = $nb->elternLink('2026-12-02', $abend);
    $morgen = $nb->elternLink('2026-12-03', $abend);
    $zugang = $nb->elternZugang('2026-12-03');
    gleich('2026-12-03', $nb->elternLinkPruefen($morgen, zeit('2026-12-02 19:31')), 'heute Abend');
    gleich('2026-12-03', $nb->elternZugangGilt($zugang, zeit('2026-12-02 23:59')), 'Gerät heute');
    gleich('2026-12-03', $nb->elternLinkPruefen($morgen, zeit('2026-12-03 07:00')), 'morgen früh');
    gleich('2026-12-03', $nb->elternZugangGilt($zugang, zeit('2026-12-03 23:59')), 'Gerät morgen');
    gleich(null, $nb->elternLinkPruefen($morgen, zeit('2026-12-04 00:00')), 'übermorgen nicht');
    gleich(null, $nb->elternZugangGilt($zugang, zeit('2026-12-04 00:00')), 'Gerät übermorgen nicht');
    gleich('2026-12-02', $nb->elternLinkPruefen($heute, $abend), 'Der Link von heute gilt daneben weiter');
    // Am nächsten Morgen ist der Link für morgen der von heute; der neue für morgen ist ein anderer.
    $naechster = zeit('2026-12-03 07:00');
    gleich($morgen, $nb->elternLink('2026-12-03', $naechster));
    $uebermorgen = $nb->elternLink('2026-12-04', $naechster);
    wahr($uebermorgen !== $morgen && $uebermorgen !== $heute);
    gleich(null, $nb->elternLinkPruefen($heute, $naechster), 'Der Link von gestern gilt nicht mehr');
    wahr(strpos($nb->einstellung('eltern_links'), $heute) === false, 'Der Link von gestern ist überschrieben');
});

test('Gerät: Wert ohne gültigen Link dahinter (von Hand, verändert, von gestern, anderer Tag) öffnet nicht', function (): void {
    $nb = neueApp();
    $jetzt = zeit('2026-12-02 10:00');
    $code = $nb->elternLink('2026-12-02', $jetzt);
    $zugang = $nb->elternZugang('2026-12-02');
    gleich('2026-12-02', $nb->elternZugangGilt($zugang, $jetzt));
    foreach (linkSchreibweisen($code) as $schreibweise) {
        wahr(stripos($zugang, $schreibweise) === false, 'Der Link selbst steht nicht im Cookie');
    }
    [$datum, $siegel] = explode('.', $zugang);
    $veraendert = $siegel;
    $veraendert[10] = $siegel[10] === 'a' ? 'b' : 'a';
    $faelle = [
        'leer' => '',
        'von Hand' => '2026-12-02.' . str_repeat('ab', 32),
        'Siegel verändert' => $datum . '.' . $veraendert,
        'anderer Tag mit demselben Siegel' => '2026-12-03.' . $siegel,
        'nur der Link' => $code,
        'Link statt Siegel' => $datum . '.' . $code,
        'Unsinn' => 'a.b.c',
    ];
    foreach ($faelle as $was => $wert) {
        gleich(null, $nb->elternZugangGilt($wert, $jetzt), $was);
    }
    // Von gestern: echtes Siegel, aber der Tag ist vorbei.
    gleich(null, $nb->elternZugangGilt($zugang, zeit('2026-12-03 08:00')), 'von gestern');
    // Eine andere App (anderes Geheimnis) erkennt das Siegel nicht, auch nicht mit demselben Link.
    $andere = neueApp();
    $andere->setze('eltern_links', (string) json_encode(['2026-12-02' => $code]));
    gleich(null, $andere->elternZugangGilt($zugang, $jetzt), 'Siegel einer anderen App');
});

test('Erneuern: alter Link und altes Gerät sofort ungültig, neuer Link gilt; im Verlauf ohne Link', function (): void {
    $nb = neueApp();
    $jetzt = zeit('2026-12-02 10:00');
    $alt = $nb->elternLink('2026-12-02', $jetzt);
    $altMorgen = $nb->elternLink('2026-12-03', $jetzt);
    $altesGeraet = $nb->elternZugang('2026-12-02');
    $neu = $nb->elternLinkErneuern('2026-12-02', zeit('2026-12-02 10:05'));
    wahr($neu !== $alt && $neu !== $altMorgen, 'Ein neuer Link');
    gleich(null, $nb->elternLinkPruefen($alt, $jetzt), 'Der alte Link gilt nicht mehr');
    gleich(null, $nb->elternZugangGilt($altesGeraet, $jetzt), 'Das Gerät mit dem alten Link ist gesperrt');
    gleich('2026-12-02', $nb->elternLinkPruefen($neu, $jetzt), 'Der neue gilt');
    gleich('2026-12-02', $nb->elternZugangGilt($nb->elternZugang('2026-12-02'), $jetzt), 'Ein Gerät mit dem neuen kommt hinein');
    gleich('2026-12-03', $nb->elternLinkPruefen($altMorgen, $jetzt), 'Der Link für morgen bleibt');
    $verlauf = $nb->elternLinkVerlauf();
    gleich([['zeit' => '2026-12-02 10:05:00', 'datum' => '2026-12-02']], $verlauf);
    foreach (array_merge(linkSchreibweisen($alt), linkSchreibweisen($neu)) as $schreibweise) {
        wahr(stripos($nb->einstellung('eltern_link_verlauf'), $schreibweise) === false, 'Kein Link im Verlauf');
    }
    $nb->elternLinkErneuern('2026-12-03', zeit('2026-12-02 10:06'));
    gleich(null, $nb->elternLinkPruefen($altMorgen, $jetzt), 'Auch der für morgen lässt sich erneuern');
    gleich('2026-12-03', $nb->elternLinkVerlauf()[0]['datum'], 'Neueste zuerst');
    wirft(static function () use ($nb, $jetzt): void {
        $nb->elternLinkErneuern('2026-12-01', $jetzt);
    }, 'Gestern lässt sich nicht erneuern');
});

test('Bremse: nur je IP; 30 falsche sperren diese IP, andere kommen auch nach sehr vielen Fehlversuchen hinein', function (): void {
    $nb = neueApp();
    $zeit = 1_800_000_000;
    for ($i = 0; $i < Notbetreuung::LINK_VERSUCHE - 1; $i++) {
        $nb->fehlversuch(Notbetreuung::LINK_ART, '203.0.113.5', $zeit + $i % 10);
    }
    wahr(!$nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.5', $zeit + 10), '29 Fehlversuche: noch nicht');
    $nb->fehlversuch(Notbetreuung::LINK_ART, '203.0.113.5', $zeit + 10);
    wahr($nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.5', $zeit + 11), '30 Fehlversuche: gebremst');
    wahr($nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.5', $zeit + Notbetreuung::BREMSE_MINUTEN * 60 - 1), 'kurz vor Ablauf noch gebremst');
    wahr(!$nb->gebremst(Notbetreuung::LINK_ART, '203.0.113.5', $zeit + 10 + Notbetreuung::BREMSE_MINUTEN * 60 + 1), 'nach 15 Minuten wieder frei');

    // Sehr viele Fehlversuche von vielen anderen IPs: keine Sperre für alle.
    for ($a = 1; $a <= 250; $a++) {
        for ($i = 0; $i < 4; $i++) {
            $nb->fehlversuch(Notbetreuung::LINK_ART, '198.51.100.' . $a, $zeit + 20);
        }
    }
    wahr(!$nb->gebremst(Notbetreuung::LINK_ART, '192.0.2.10', $zeit + 21), '1000 Fehlversuche anderer: diese IP nicht gebremst');
    // Auch bei den Passwörtern gibt es keine Grenze für alle zusammen mehr.
    for ($a = 1; $a <= 45; $a++) {
        $nb->fehlversuch('admin', '198.51.100.' . $a, $zeit + 20);
    }
    wahr(!$nb->gebremst('admin', '192.0.2.10', $zeit + 21), 'Passwort der Leitung: keine Grenze für alle');
});

test('Datenbank: nur ergänzt (eine Zeile bei den Einstellungen), kein neuer Stand, nichts verloren', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 3, 3, 4);
    $jetzt = zeit('2026-12-02 08:00');
    $tagId = $nb->ausloesen('2026-12-02', 'UE3', 3, $jetzt);
    $nb->schritt($tagId, mitPlatz($nb, $tagId, 'sicher')[0], 'abgabe', 'eltern', $jetzt, '203.0.113.9');
    $nb->kommentarAnlegen('2026-12-02', 'Leitung', 'Hallo', $jetzt);
    $db = (function () {
        return $this->db;
    })->call($nb);
    $schema = static function () use ($db): array {
        $stand = ['version' => (int) $db->query('PRAGMA user_version')->fetchColumn()];
        foreach ($db->query("SELECT name, sql FROM sqlite_master ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR) as $name => $sql) {
            $stand[$name] = $sql;
        }
        return $stand;
    };
    $inhalt = static function () use ($db): array {
        $stand = [];
        foreach ($db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $tabelle) {
            $stand[$tabelle] = $db->query('SELECT * FROM "' . $tabelle . '" ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
        }
        return $stand;
    };
    $schemaVorher = $schema();
    $vorher = $inhalt();
    $nb->elternLink('2026-12-02', $jetzt);
    $nb->elternLink('2026-12-03', $jetzt);
    $nb->elternLinkErneuern('2026-12-02', $jetzt);
    gleich($schemaVorher, $schema(), 'Kein neuer Stand, keine Tabelle, keine Spalte');
    gleich(7, $schema()['version']);
    $nachher = $inhalt();
    $neueZeilen = array_values(array_udiff($nachher['einstellungen'], $vorher['einstellungen'], static function (array $a, array $b): int {
        return strcmp($a['name'], $b['name']);
    }));
    gleich(['eltern_link_verlauf', 'eltern_links'], array_column($neueZeilen, 'name'), 'Nur zwei neue Zeilen bei den Einstellungen');
    foreach ($vorher as $tabelle => $zeilen) {
        if ($tabelle !== 'einstellungen') {
            gleich($zeilen, $nachher[$tabelle], 'Tabelle ' . $tabelle . ' unverändert');
        }
    }
    foreach ($vorher['einstellungen'] as $zeile) {
        wahr(in_array($zeile, $nachher['einstellungen'], true), 'Einstellung ' . $zeile['name'] . ' unverändert');
    }
    // Auch eine kaputte Zeile (z. B. von Hand bearbeitet) bringt nichts durcheinander: ohne gültigen Eintrag kein Zugang.
    $nb->setze('eltern_links', 'kein json');
    gleich(null, $nb->elternLinkPruefen('K7M2QX9P', $jetzt));
    wahr(Notbetreuung::linkNormal($nb->elternLink('2026-12-02', $jetzt)) !== null, 'Ein neuer Link entsteht');
    gleich(count($ids['eulen']) + count($ids['igel']) + count($ids['fuechse']), count($nb->kinder(null, false)));
});

// ------------------------------------------------------- mit Seiten

$cgi = seitenCgi();
if ($cgi === null) {
    test('Die Seitentests von test_tageslink', static function (): void {
        uebersprungen('php-cgi fehlt');
    });
    return;
}

test('Seiten: /l ohne Code zeigt nur Logo und Satz, für alle gleich; kein Name, keine Gruppe, Zahl, Ampel, Datum', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $app->kita = testKitaOrdner(); // das Logo kommt aus dem Ordner der Kita
    $nb = $app->nb();
    // Die Hauptadresse ohne Zugang zeigt die offene Ampel (Tests „Offene Ampel“); /l ohne Code bleibt gesperrt.
    $seite = $app->anfrage('fremd', 'GET', '/l');
    gleich(200, $seite['status']);
    wahr(linkGesperrt($seite['text']), 'Die gesperrte Seite');
    gleich([], preg_grep('/^Set-Cookie:/i', $seite['kopf']), 'Kein Cookie auf der gesperrten Seite');
    enthaelt(Ansicht::GESPERRT_SATZ, $seite['text']);
    enthaelt('<img class="logo" src="/logo.png"', $seite['text'], 'Das Logo');
    enthaelt('<title>Notbetreuung</title>', $seite['text'], 'Der Titel verrät nichts');
    // Fest unten auf jeder Seite, für alle gleich: wer die App entwickelt hat und der Link zum Quellcode
    // (seine Adresse nennt den Namen des Projekts). Er verrät nichts über einen Tag; die Suche unten lässt ihn weg.
    $quellcode = Ansicht::linkNachAussen(Ansicht::QUELLCODE, 'Quellcode auf GitHub');
    gleich(1, substr_count($seite['text'], $quellcode), 'Unten der Link zum Quellcode');
    $html = $seite['text'];
    $suche = str_replace($quellcode, '', $html);
    foreach ($nb->kinder(null, false) as $kind) {
        wahr(stripos($suche, (string) $kind['vorname']) === false, 'Kein Kindername: ' . $kind['vorname']);
    }
    foreach (['Eulen', 'Igel', 'Füchse', 'U3', 'Ü3', 'Ampel', 'ampel', 'licht', 'Rot', 'Gelb', 'Grün', 'Vielleicht', 'Danke', 'Platz', 'Plätze', 'name="schutz"', '<form', '<script'] as $verboten) {
        wahr(strpos($suche, $verboten) === false, 'Nicht im Quelltext: ' . $verboten);
    }
    // Kein Datum, keine Zahl im Text (die Zahlen im Quelltext sind nur Breite und Höhe des Logos).
    $ohneLogo = (string) preg_replace('~<img class="logo"[^>]*>~', '', $suche);
    wahr(preg_match('/\d/', (string) preg_replace('~<meta[^>]*>~', '', $ohneLogo)) !== 1, 'Keine Ziffer außer beim Logo und im Kopf');
    foreach (['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag', 'Januar', 'Dezember', 'heute ·'] as $wort) {
        wahr(strpos($suche, $wort) === false, 'Kein Datum: ' . $wort);
    }
    enthaelt('no-store', linkKopf($seite, 'Cache-Control'), 'Nicht zwischenspeicherbar');
    enthaelt('noindex', linkKopf($seite, 'X-Robots-Tag'), 'Nicht für Suchmaschinen');
    gleich('no-referrer', linkKopf($seite, 'Referrer-Policy'));

    // Für alle gleich: ohne ausgelösten Tag, mit anderen Angaben in der Adresse, anderes Gerät, POST.
    $leer = new SeitenApp($cgi);
    $leer->mitZugang = false;
    $leer->kita = $app->kita;
    gleich($html, $leer->anfrage('x', 'GET', '/l')['text'], 'Leere App: dieselbe Seite');
    gleich($html, $app->anfrage('fremd2', 'GET', '/l?tag=' . nb_jetzt()->format('Y-m-d'))['text'], 'Mit ?tag=');
    gleich($html, $app->anfrage('fremd', 'GET', '/l/')['text'], '/l/ ohne Link');
    gleich($html, $app->anfrage('fremd3', 'POST', '/', ['aktion' => 'wahl'])['text'], 'Ein Schritt an / ohne Zugang');
    gleich($html, $app->anfrage('fremd3', 'POST', '/index.php', ['aktion' => 'wahl'])['text'], 'Ein Schritt an /index.php ohne Zugang');
    // Feste Dateien und die Bereiche mit eigener Anmeldung bleiben erreichbar.
    enthaelt('name="passwort"', $app->anfrage('fremd', 'GET', '/admin')['text'], '/admin bleibt erreichbar');
    gleich(200, $app->anfrage('fremd', 'GET', '/technik')['status'], '/technik bleibt erreichbar');
    wahr(is_file(nb_wurzel() . '/public/robots.txt'), 'Feste Dateien liegen unter public/ (der Webserver gibt sie ohne PHP aus)');
    // Das Logo gibt die App aus dem Ordner der Kita aus, auch ohne Zugang, ohne Cookie.
    $logo = $app->anfrage('fremd4', 'GET', '/logo.png');
    gleich(200, $logo['status'], '/logo.png bleibt erreichbar');
    gleich([], preg_grep('/^Set-Cookie:/i', $logo['kopf']), 'Kein Cookie beim Logo');
});

/** Ist das die offene Ampel (Hauptadresse ohne Zugang)? */
function offeneAmpel(string $html): bool
{
    return strpos($html, '<body class="offene-ampel">') !== false && linkGesperrt($html) && !linkOffen($html);
}

/**
 * Was auf der offenen Ampel nie stehen darf: Namen der Kinder, Gruppen,
 * Kommentare, Formulare, Platz-Zahlen, Teile der vollen Eltern-Seite; dazu
 * kein Cookie in der Antwort.
 */
function offeneAmpelSauber(SeitenApp $app, array $antwort, string $was): void
{
    gleich(200, $antwort['status'], $was . ': Status');
    gleich([], array_values(preg_grep('/^Set-Cookie:/i', $antwort['kopf'])), $was . ': kein Cookie');
    $html = $antwort['text'];
    wahr(offeneAmpel($html), $was . ': die offene Ampel');
    foreach ($app->nb()->kinder(null, false) as $kind) {
        wahr(stripos($html, (string) $kind['vorname']) === false, $was . ': kein Kindername ' . $kind['vorname']);
    }
    foreach ($app->nb()->gruppen() as $gruppe) {
        wahr(strpos($html, (string) $gruppe['name']) === false, $was . ': keine Gruppe ' . $gruppe['name']);
    }
    foreach (['Danke!', 'Eltern von', 'Kommentar', 'kommentar', '<form', 'name="schutz"', '<input', '<textarea', '<select', '<button', '<script',
        'Mein Kind</h2>', 'class="karte mein"', 'class="listen"', 'Platz ist frei', 'Plätze sind frei', 'hat einen Platz', 'sicher', 'Notplatz', 'class="karte faq"'] as $verboten) {
        wahr(strpos($html, $verboten) === false, $was . ': nicht im Quelltext ' . $verboten);
    }
    wahr(preg_match('/\d+\s*(Platz|Plätze|Kinder)/u', $html) !== 1, $was . ': keine Zahl von Plätzen oder Kindern');
    enthaelt(Ansicht::OFFEN_SATZ, $html, $was . ': wie man an den Rest kommt');
    enthaelt('noindex', linkKopf($antwort, 'X-Robots-Tag'), $was . ': nicht für Suchmaschinen');
    enthaelt('<meta name="robots" content="noindex', $html, $was . ': noindex im Kopf');
    enthaelt('no-store', linkKopf($antwort, 'Cache-Control'), $was . ': nicht zwischenspeicherbar');
}

test('Offene Ampel: / ohne Zugang bei Rot zeigt Farbe, „Checkt eure Mails!“ und die Tage, ohne Namen, Kommentare, Plätze, Formulare und Cookie', function () use ($cgi) {
    [$app] = linkApp($cgi); // heute Rot für Ü3, morgen Gelb, ein Kommentar
    $heute = nb_jetzt()->format('Y-m-d');
    $morgen = nb_tag_weiter($heute, 1);
    $seite = $app->anfrage('fremd', 'GET', '/');
    offeneAmpelSauber($app, $seite, 'Rot');
    $html = $seite['text'];
    enthaelt('<section class="karte ampel rot">', $html, 'Die Ampel steht auf Rot');
    enthaelt('<h2>Ampel auf Rot</h2>', $html);
    gleich('Achtung! Ampel auf Rot. Checkt eure Mails!', Ansicht::OFFEN_ROT_SATZ, 'Der Satz bei Rot wörtlich');
    gleich(Ntfy::TEXT_VORGABE, Ansicht::OFFEN_ROT_SATZ, 'Gleich wie die Vorgabe für Ntfy');
    enthaelt('<p class="hinweis"><strong>Achtung! Ampel auf Rot. Checkt eure Mails!</strong></p>', $html, 'Der Hinweis bei Rot');
    enthaelt('Notbetreuung heute für ' . NB_BEREICHE['UE3'] . '. ' . NB_BEREICHE['U3'] . ' läuft normal.', $html, 'Welcher Bereich');
    enthaelt(e(nb_datum_lang($heute)) . ' · heute', $html, 'Das Datum von heute');
    // Die Leiste der Tage wie auf der Eltern-Seite, mit Links auf die offene Ampel.
    enthaelt('<nav class="tage reiter"', $html, 'Die Leiste der Tage');
    enthaelt('<a href="/" class="aktiv" aria-current="page">', $html, 'Heute ist markiert');
    enthaelt('<a href="/?tag=' . $morgen . '">', $html, 'Morgen (Gelb) in der Leiste');
    enthaeltNicht('Vielleicht morgen', $html, 'Der Hinweis von morgen steht erst bei morgen');
    enthaeltNicht('ntfy-anleitung', $html, 'Ntfy aus: keine Anleitung');
    // Auch mit einer Auswahl im Cookie und mit dem Formular-Schutz eines Geräts: dieselbe Seite, kein Name.
    $sicher = array_map('intval', array_column($app->nb()->kinder('UE3'), 'id'));
    $app->keksSetzen('auswahl', 'nb_k', $sicher[0] . '.' . hash_hmac('sha256', 'wahl|' . $sicher[0], $app->nb()->einstellung('geheim')));
    $app->schutz('auswahl', '/admin');
    $mitAuswahl = $app->anfrage('auswahl', 'GET', '/');
    offeneAmpelSauber($app, $mitAuswahl, 'Mit Auswahl im Cookie');
    gleich($html, $mitAuswahl['text'], 'Mit Auswahl im Cookie: dieselbe Seite');
    gleich($html, $app->anfrage('fremd2', 'GET', '/index.php')['text'], '/index.php');
    gleich($html, $app->anfrage('fremd2', 'GET', '/?tag=2001-01-01')['text'], 'Ein Tag ohne Farbe in ?tag= zeigt heute');
    gleich($html, $app->anfrage('fremd2', 'GET', '/?tag=kaputt')['text'], 'Unsinn in ?tag= zeigt heute');
    // Ohne Zugang setzt die Hauptadresse nie ein Cookie, und die Datenbank bleibt, wie sie war (auch keine Fehlversuche).
    $vorher = linkStand($app);
    $app->anfrage('fremd5', 'GET', '/');
    gleich($vorher, linkStand($app), 'Die offene Ampel ändert nichts in der Datenbank');
    // Mit Zugang bleibt / die volle Eltern-Seite.
    $app->zugangHolen('e');
    wahr(linkOffen($app->anfrage('e', 'GET', '/')['text']), 'Mit Zugang: die volle Eltern-Seite');
});

test('Offene Ampel: bei Gelb mit Hinweis der Leitung, bei Grün ohne Leiste; ein Tag aus der Leiste über ?tag=', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $heute = nb_jetzt()->format('Y-m-d');
    $morgen = nb_tag_weiter($heute, 1);
    $gelb = $app->anfrage('g', 'GET', '/?tag=' . $morgen);
    offeneAmpelSauber($app, $gelb, 'Gelb morgen');
    enthaelt('<section class="karte ampel gelb">', $gelb['text']);
    enthaelt('Es kann sein, dass es an diesem Tag eine Notbetreuung gibt.', $gelb['text']);
    enthaelt('<strong>Hinweis der Leitung:</strong> Vielleicht morgen', $gelb['text'], 'Der Text der Leitung');
    enthaelt('<a href="/?tag=' . $morgen . '" class="aktiv" aria-current="page">', $gelb['text'], 'Morgen ist markiert');
    enthaelt('<a href="/">', $gelb['text'], 'Zurück zu heute');
    enthaeltNicht(Ansicht::OFFEN_ROT_SATZ, $gelb['text'], 'Bei Gelb kein Satz für Rot');

    // Heute Gelb, sonst nichts.
    $app2 = new SeitenApp($cgi);
    $app2->mitZugang = false;
    $nb2 = $app2->nb();
    beispielKinder($nb2, 2, 2, 2);
    $nb2->setzeGelb($heute, true, 'Personal knapp, bitte morgen schauen', $heute);
    $seite = $app2->anfrage('g', 'GET', '/');
    offeneAmpelSauber($app2, $seite, 'Gelb heute');
    enthaelt('<h2>Ampel auf Gelb</h2>', $seite['text']);
    enthaelt('Es kann sein, dass es heute eine Notbetreuung gibt.', $seite['text']);
    enthaelt('Personal knapp, bitte morgen schauen', $seite['text']);
    enthaeltNicht('<nav class="tage', $seite['text'], 'Nur ein Tag: keine Leiste');

    // Grün: nichts gesetzt.
    $app3 = new SeitenApp($cgi);
    $app3->mitZugang = false;
    beispielKinder($app3->nb(), 2, 2, 2);
    $gruen = $app3->anfrage('g', 'GET', '/');
    offeneAmpelSauber($app3, $gruen, 'Grün');
    enthaelt('<section class="karte ampel gruen">', $gruen['text']);
    enthaelt('Alles läuft normal, heute gibt es keine Notbetreuung. Du musst nichts tun.', $gruen['text']);
    enthaeltNicht('<nav class="tage', $gruen['text'], 'Grün ohne weitere Tage: keine Leiste');
    enthaeltNicht(Ansicht::OFFEN_ROT_SATZ, $gruen['text']);
    // Grün heute, Rot übermorgen: die Leiste zeigt den roten Tag, der Hinweis steht erst dort.
    $uebermorgen = nb_tag_weiter($heute, 2);
    $app3->nb()->ausloesen($uebermorgen, 'U3', 2, nb_jetzt());
    $gruen2 = $app3->anfrage('g', 'GET', '/')['text'];
    enthaelt('<a href="/?tag=' . $uebermorgen . '">', $gruen2, 'Der rote Tag in der Leiste');
    enthaeltNicht(Ansicht::OFFEN_ROT_SATZ, $gruen2, 'Heute Grün: kein Satz für Rot');
    $rot = $app3->anfrage('g', 'GET', '/?tag=' . $uebermorgen);
    offeneAmpelSauber($app3, $rot, 'Rot übermorgen');
    enthaelt('Notbetreuung an diesem Tag für ' . NB_BEREICHE['U3'] . '. ' . NB_BEREICHE['UE3'] . ' läuft normal.', $rot['text']);
    enthaelt(Ansicht::OFFEN_ROT_SATZ, $rot['text']);
});

test('Offene Ampel: auch mit Ntfy an keine Anleitung und kein Thema, nur der Satz zur Seite mit Link; aus = auch kein Satz', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $nb = $app->nb();
    $jetzt = nb_jetzt();
    $nb->setzeNtfySender(static function (): void {
        throw new Fehlschlag('Ein Test schickt nichts an Ntfy');
    });
    $nb->setzeNtfyServer('https://ntfy.example.org', 'beispiel-ampel', 'tk_erfunden_schluessel_4711', false, $jetzt);
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, $jetzt);
    foreach (['/' => 'Rot', '/?tag=' . nb_tag_weiter($jetzt->format('Y-m-d'), 1) => 'Gelb'] as $adresse => $was) {
        $seite = $app->anfrage('n', 'GET', $adresse);
        offeneAmpelSauber($app, $seite, 'Ntfy an, ' . $was);
        $html = $seite['text'];
        enthaeltNicht('ntfy-anleitung', $html, $was . ': keine Anleitung');
        enthaeltNicht('beispiel-ampel', $html, $was . ': das Thema steht nicht da');
        enthaeltNicht('ntfy.example.org', $html, $was . ': der Server steht nicht da');
        enthaeltNicht('tk_erfunden_schluessel_4711', $html, $was . ': nie der Schlüssel');
        enthaelt('<p class="leise">' . e(Ansicht::OFFEN_NTFY_SATZ) . '</p></section>', $html, $was . ': der Satz zur Seite mit Link, in der Karte zum Link');
    }
    // Mit dem Link des Tages steht die Anleitung mit Thema da.
    $app->anfrage('n', 'GET', '/l/' . $nb->elternLink($jetzt->format('Y-m-d'), $jetzt));
    $mitLink = $app->anfrage('n', 'GET', '/');
    enthaelt('<section class="karte ntfy-anleitung">', $mitLink['text'], 'Mit Link: die Anleitung');
    enthaelt('<code>beispiel-ampel</code>', $mitLink['text'], 'Mit Link: das Thema');
    // Von der Leitung ausgeschaltet: auch kein Satz.
    $nb->setzeNtfyLeitung(false, Ntfy::TEXT_VORGABE, $jetzt);
    enthaeltNicht(Ansicht::OFFEN_NTFY_SATZ, $app->anfrage('n2', 'GET', '/')['text'], 'Ntfy aus: kein Satz');
});

test('Offene Ampel: mit Eltern-Passwort nur auf einem Gerät, das das Passwort kennt; sonst gesperrt, ohne Frage und ohne Cookie', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $nb = $app->nb();
    $nb->setzeElternPasswort(true, 'erfunden-eltern');
    $ohne = $app->anfrage('p', 'GET', '/');
    gleich(200, $ohne['status']);
    wahr(linkGesperrt($ohne['text']) && !offeneAmpel($ohne['text']), 'Ohne Passwort: die gesperrte Seite');
    enthaelt(Ansicht::GESPERRT_SATZ, $ohne['text']);
    enthaelt(Ansicht::OFFEN_PASSWORT_SATZ, $ohne['text'], 'Der Satz zum Passwort');
    foreach (['Ampel auf', 'licht', 'Rot', 'Gelb', 'Grün', 'name="passwort"', '<form', 'ntfy'] as $verboten) {
        enthaeltNicht($verboten, $ohne['text'], 'Ohne Passwort');
    }
    gleich([], array_values(preg_grep('/^Set-Cookie:/i', $ohne['kopf'])), 'Kein Cookie');
    gleich($ohne['text'], $app->anfrage('p2', 'GET', '/?tag=' . nb_tag_weiter(nb_jetzt()->format('Y-m-d'), 1))['text'], 'Auch kein anderer Tag');
    // Ein falsches Cookie hilft nicht.
    $app->keksSetzen('falsch', 'nb_p', str_repeat('ab', 32));
    wahr(!offeneAmpel($app->anfrage('falsch', 'GET', '/')['text']), 'Falsches Cookie: gesperrt');
    // Mit Link und Passwort; danach ohne Zugang (z. B. am nächsten Tag) die offene Ampel.
    $app->zugangHolen('p');
    $app->schicken('p', '/', ['aktion' => 'passwort', 'passwort' => 'erfunden-eltern']);
    wahr($app->keks('p', 'nb_p') !== '', 'Das Gerät kennt das Passwort');
    $app->keksSetzen('p', 'nb_l', '');
    $offen = $app->anfrage('p', 'GET', '/');
    offeneAmpelSauber($app, $offen, 'Passwort bekannt');
    enthaelt(Ansicht::OFFEN_ROT_SATZ, $offen['text']);
    // Ändert die Leitung das Passwort, gilt das alte Cookie nicht mehr.
    $nb->setzeElternPasswort(true, 'erfunden-eltern-neu');
    wahr(!offeneAmpel($app->anfrage('p', 'GET', '/')['text']), 'Neues Passwort: wieder gesperrt');
    // Passwort aus: für alle offen.
    $nb->setzeElternPasswort(false, '');
    offeneAmpelSauber($app, $app->anfrage('p3', 'GET', '/'), 'Passwort aus');
});

test('Seiten: jeder Schritt der Eltern ohne Zugang tut nichts (alle Zweige, auch JSON und Passwort)', function () use ($cgi) {
    [$app, $tagId] = linkApp($cgi);
    $nb = $app->nb();
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    $heute = nb_jetzt()->format('Y-m-d');
    $verlauf = $nb->verlauf($tagId);
    $schritte = [
        ['aktion' => 'wahl', 'kinder' => [(string) $sicher[0]]],
        ['aktion' => 'finden', 'vorname' => 'F01', 'gruppe_id' => '3'],
        ['aktion' => 'entfernen', 'kind_id' => (string) $sicher[0]],
        ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]],
        ['aktion' => 'notplatz', 'tag_id' => (string) $tagId, 'kind_id' => (string) ($ohne[0] ?? $sicher[1])],
        ['aktion' => 'anmelden', 'tag_id' => (string) $tagId, 'kind_id' => (string) ($ohne[0] ?? $sicher[1])],
        ['aktion' => 'abmelden', 'tag_id' => (string) $tagId, 'kind_id' => (string) ($ohne[0] ?? $sicher[1])],
        ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'an_id' => (string) ($ohne[0] ?? $sicher[1])],
        ['aktion' => 'zurueck', 'verlauf_id' => (string) ($verlauf[0]['id'] ?? 1)],
        ['aktion' => 'kommentar', 'text' => 'Hallo ohne Link'],
        ['aktion' => 'passwort', 'passwort' => 'egal'],
        ['aktion' => 'abwesend_setzen', 'antwort' => 'json', 'kind_id' => (string) $sicher[0], 'von' => $heute, 'bis' => $heute, 'art' => 'abwesend'],
        ['antwort' => 'json'],
        [],
    ];
    // Ein gültiger Formular-Schutz dieses Geräts (aus der Anmeldung der Leitung): gesperrt wird trotzdem.
    $schutz = $app->schutz('fremd', '/admin');
    $vorher = linkStand($app);
    // Das Gerät hat sogar eine Auswahl im Cookie (gesiegelt wie in der App).
    $siegel = hash_hmac('sha256', 'wahl|' . $sicher[0], $nb->einstellung('geheim'));
    $app->keksSetzen('fremd', 'nb_k', $sicher[0] . '.' . $siegel);
    foreach ($schritte as $felder) {
        foreach ([$heute, nb_tag_weiter($heute, 1)] as $datum) {
            $antwort = $app->anfrage('fremd', 'POST', '/', $felder + ['datum' => $datum, 'schutz' => $schutz]);
            $was = 'Schritt ' . zeige($felder['aktion'] ?? ($felder['antwort'] ?? 'leer'));
            gleich(200, $antwort['status'], $was . ': keine Weiterleitung');
            wahr(linkGesperrt($antwort['text']), $was . ': die gesperrte Seite');
            wahr(stripos(linkKopf($antwort, 'Content-Type'), 'json') === false, $was . ': keine JSON-Antwort');
            wahr(strpos($antwort['text'], '{"ok"') === false, $was . ': kein JSON im Text');
            foreach (['nb_k', 'nb_p', 'nb_m', 'nb_l', 'nb_a'] as $keks) {
                gleich('', linkKeksZeile($antwort, $keks), $was . ': kein Cookie ' . $keks);
            }
        }
    }
    gleich($vorher, linkStand($app), 'In der Datenbank hat sich nichts geändert (auch keine Fehlversuche)');
    $gesperrt = $app->anfrage('fremd', 'GET', '/')['text'];
    wahr(linkGesperrt($gesperrt), 'Mit Auswahl im Cookie, aber ohne Zugang: gesperrt');
    wahr(strpos($gesperrt, 'F01') === false && strpos($gesperrt, 'E01') === false, 'Die Auswahl wird ohne Zugang nicht gezeigt');
});

test('Seiten: Link von heute öffnet und leitet weiter; danach geht / mit dem Cookie; der Link steht nicht im Cookie', function () use ($cgi) {
    [$app, $tagId] = linkApp($cgi);
    $link = $app->link();
    $code = (string) Notbetreuung::linkNormal(substr($link, 3));
    $antwort = $app->anfrage('e', 'GET', $link);
    gleich(303, $antwort['status'], 'Weiterleitung');
    gleich('/', $antwort['ziel'], 'auf die Eltern-Seite, damit der Link nicht in der Adresszeile bleibt');
    gleich('no-referrer', linkKopf($antwort, 'Referrer-Policy'), 'Der Link geht nicht als Herkunft weiter');
    enthaelt('no-store', linkKopf($antwort, 'Cache-Control'));
    $keks = linkKeksZeile($antwort, 'nb_l');
    wahr($keks !== '', 'Das Gerät bekommt ein eigenes Cookie');
    foreach (['HttpOnly', 'SameSite=Lax', 'path=/'] as $teil) {
        wahr(stripos($keks, $teil) !== false, 'Cookie: ' . $teil);
    }
    wahr(stripos($keks, 'secure') === false, 'Ohne HTTPS kein Secure (mit HTTPS wie die anderen Cookies)');
    $ende = Notbetreuung::tagesEnde(nb_jetzt()->format('Y-m-d'), nb_zeitzone());
    enthaelt('expires=' . gmdate('D, d M Y H:i:s', $ende) . ' GMT', $keks, 'Das Cookie endet um 24 Uhr dieses Tages');
    foreach (linkSchreibweisen($code) as $schreibweise) {
        wahr(stripos($app->keks('e', 'nb_l'), $schreibweise) === false, 'Der Link steht nicht im Cookie');
    }
    $seite = $app->anfrage('e', 'GET', '/');
    wahr(linkOffen($seite['text']), 'Danach geht / ohne Link');
    enthaelt('Ampel auf Rot', $seite['text']);
    wahr(linkOffen($app->anfrage('e', 'GET', '/?tag=' . nb_jetzt()->format('Y-m-d'))['text']), 'auch mit ?tag=');
    // Ein Schritt der Eltern geht jetzt.
    $sicher = mitPlatz($app->nb(), $tagId, 'sicher');
    $seite = $app->schicken('e', '/', ['aktion' => 'wahl', 'datum' => nb_jetzt()->format('Y-m-d'), 'kinder' => [(string) $sicher[0]]]);
    enthaelt('Deine Auswahl ist gespeichert', $seite['text']);
    // Auf der Eltern-Seite steht der Link nirgends (er bleibt nicht im Verlauf des Browsers sichtbar).
    foreach (linkSchreibweisen($code) as $schreibweise) {
        wahr(stripos($seite['text'], $schreibweise) === false, 'Kein Link auf der Eltern-Seite');
    }
    // HTTPS: das Cookie ist Secure.
    $app->extra = ['HTTPS' => 'on'];
    wahr(stripos(linkKeksZeile($app->anfrage('s', 'GET', $link), 'nb_l'), 'secure') !== false, 'Mit HTTPS: Secure');
});

test('Seiten: Cookie von Hand, verändert, von gestern öffnet nicht; Link von gestern und erfundener Link sehen gleich aus', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $nb = $app->nb();
    $app->zugangHolen('e');
    wahr(linkOffen($app->anfrage('e', 'GET', '/')['text']));
    $echt = $app->keks('e', 'nb_l');
    $veraendert = substr($echt, 0, -1) . (substr($echt, -1) === 'a' ? 'b' : 'a');
    foreach (['von Hand' => nb_jetzt()->format('Y-m-d') . '.' . str_repeat('ab', 32), 'verändert' => $veraendert, 'Unsinn' => 'x'] as $was => $wert) {
        $app->keksSetzen('h', 'nb_l', $wert);
        wahr(linkGesperrt($app->anfrage('h', 'GET', '/')['text']), $was);
    }
    // Von gestern: ein echter Link und ein echtes Siegel, aber für gestern.
    $gestern = nb_tag_weiter(nb_jetzt()->format('Y-m-d'), -1);
    $alterLink = Notbetreuung::linkErzeugen();
    $links = json_decode($nb->einstellung('eltern_links'), true);
    $nb->setze('eltern_links', (string) json_encode([$gestern => $alterLink] + $links));
    $app->keksSetzen('g', 'nb_l', $nb->elternZugang($gestern));
    wahr(linkGesperrt($app->anfrage('g', 'GET', '/')['text']), 'Das Gerät von gestern ist gesperrt');
    $abgelaufen = $app->anfrage('g', 'GET', '/l/' . Notbetreuung::linkAnzeige($alterLink));
    gleich(200, $abgelaufen['status']);
    enthaelt(Ansicht::ABGELAUFEN_SATZ, $abgelaufen['text'], 'Der Link von gestern zeigt „abgelaufen“');
    wahr(linkGesperrt($abgelaufen['text']));
    gleich('', linkKeksZeile($abgelaufen, 'nb_l'), 'Kein Zugang');
    // Ein Link, den es nie gab: genau dieselbe Antwort. Durch Probieren erfährt man nichts über echte alte Links.
    do {
        $erfunden = Notbetreuung::linkErzeugen();
    } while (in_array($erfunden, [$alterLink] + array_values($links), true));
    $nie = $app->anfrage('g2', 'GET', '/l/' . Notbetreuung::linkAnzeige($erfunden));
    gleich($abgelaufen['status'], $nie['status'], 'Gleicher Status');
    gleich($abgelaufen['text'], $nie['text'], 'Gleicher Text');
    $kaputt = $app->anfrage('g3', 'GET', '/l/kein-link');
    gleich($abgelaufen['text'], $kaputt['text'], 'Auch eine kaputte Form sieht gleich aus');
    gleich(404, $app->anfrage('g3', 'GET', '/l/a/b')['status'], 'Tiefer gibt es nichts');
});

test('Seiten: Schreibweisen öffnen (klein, groß, mit und ohne Bindestrich), ein Zeichen falsch öffnet nicht', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $code = (string) Notbetreuung::linkNormal(substr($app->link(), 3));
    $i = 0;
    foreach ([$code, strtolower($code), Notbetreuung::linkAnzeige($code), strtolower(Notbetreuung::linkAnzeige($code)), Notbetreuung::linkAnzeige($code) . '/'] as $schreibweise) {
        $i++;
        $antwort = $app->anfrage('s' . $i, 'GET', '/l/' . $schreibweise);
        gleich(303, $antwort['status'], 'öffnet: ' . $schreibweise);
        wahr(linkOffen($app->anfrage('s' . $i, 'GET', '/')['text']), 'danach offen: ' . $schreibweise);
    }
    $falsch = $code;
    $falsch[3] = $code[3] === 'Z' ? 'Y' : 'Z';
    $antwort = $app->anfrage('f', 'GET', '/l/' . Notbetreuung::linkAnzeige($falsch));
    gleich(200, $antwort['status']);
    enthaelt(Ansicht::ABGELAUFEN_SATZ, $antwort['text']);
    wahr(linkGesperrt($app->anfrage('f', 'GET', '/')['text']), 'ein Zeichen falsch: gesperrt');
});

test('Seiten: Link für morgen öffnet heute; ein Gerät mit dem Link für morgen behält ihn', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $antwort = $app->anfrage('m', 'GET', $app->link('morgen'));
    gleich(303, $antwort['status']);
    $morgen = nb_tag_weiter(nb_jetzt()->format('Y-m-d'), 1);
    enthaelt('expires=' . gmdate('D, d M Y H:i:s', Notbetreuung::tagesEnde($morgen, nb_zeitzone())) . ' GMT', linkKeksZeile($antwort, 'nb_l'), 'Das Cookie endet morgen um 24 Uhr');
    wahr(linkOffen($app->anfrage('m', 'GET', '/')['text']), 'Heute offen mit dem Link für morgen');
    $vorher = $app->keks('m', 'nb_l');
    $app->anfrage('m', 'GET', $app->link());
    gleich($vorher, $app->keks('m', 'nb_l'), 'Der Link von heute ersetzt den für morgen nicht');
    gleich($morgen, $app->nb()->elternZugangGilt($vorher, nb_jetzt()));
});

test('Seiten: Erneuern nur durch die Leitung mit Formular-Schutz und Häkchen; danach gelten alter Link und altes Gerät nicht mehr', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $heute = nb_jetzt()->format('Y-m-d');
    $alt = $app->link();
    $app->zugangHolen('e');
    wahr(linkOffen($app->anfrage('e', 'GET', '/')['text']));
    $felder = ['aktion' => 'link_erneuern', 'seite' => 'tag', 'link_datum' => $heute, 'sicher' => '1'];

    // Ohne Anmeldung (mit gültigem Schutz), angemeldet ohne Schutz, ohne Häkchen, für gestern: nichts ändert sich.
    $app->schicken('fremd', '/admin', $felder);
    $app->anmelden('l');
    $antwort = $app->anfrage('l', 'POST', '/admin', $felder + ['schutz' => str_repeat('a', 64)]);
    enthaelt('Das Formular war abgelaufen', $app->anfrage('l', 'GET', $antwort['ziel'])['text']);
    enthaelt('Setze bitte das Häkchen', $app->schicken('l', '/admin?seite=tag', ['sicher' => ''] + $felder)['text']);
    enthaelt('Diesen Link gibt es nicht mehr', $app->schicken('l', '/admin?seite=tag', ['link_datum' => nb_tag_weiter($heute, -1)] + $felder)['text']);
    // Die Technik kann es nicht.
    file_put_contents($app->ordner . '/env', "TECHNIK_PASSWORT=" . LINK_TEST_PASSWORT_TECHNIK . "\n", FILE_APPEND);
    $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => LINK_TEST_PASSWORT_TECHNIK]);
    enthaelt('Unbekannter Schritt', $app->schicken('t', '/technik', $felder)['text']);
    gleich($alt, $app->link(), 'Bisher unverändert');
    gleich([], $app->nb()->elternLinkVerlauf());

    // Die Leitung erneuert.
    $seite = $app->schicken('l', '/admin?seite=tag', $felder);
    enthaelt('Der Link für heute ist erneuert', $seite['text']);
    $neu = $app->link();
    wahr($neu !== $alt, 'Ein neuer Link');
    enthaelt('http://notbetreuung.test' . $neu, $seite['text'], 'Die Karte zeigt den neuen Link');
    enthaelt('Zuletzt erneuert:', $seite['text'], 'Im Verlauf der Karte');
    wahr(linkGesperrt($app->anfrage('e', 'GET', '/')['text']), 'Das Gerät mit dem alten Link ist sofort gesperrt');
    enthaelt(Ansicht::ABGELAUFEN_SATZ, $app->anfrage('e2', 'GET', $alt)['text'], 'Der alte Link gilt nicht mehr');
    gleich(303, $app->anfrage('e3', 'GET', $neu)['status'], 'Der neue gilt');
    wahr(linkOffen($app->anfrage('e3', 'GET', '/')['text']));
    // Im Verlauf: wann, „Link erneuert“, aber kein Link.
    $verlauf = $app->nb()->elternLinkVerlauf();
    gleich(1, count($verlauf));
    gleich($heute, $verlauf[0]['datum']);
    foreach (array_merge(linkSchreibweisen((string) Notbetreuung::linkNormal(substr($alt, 3))), linkSchreibweisen((string) Notbetreuung::linkNormal(substr($neu, 3)))) as $schreibweise) {
        wahr(stripos($app->nb()->einstellung('eltern_link_verlauf'), $schreibweise) === false, 'Kein Link im Verlauf');
    }
});

test('Seiten: Bremse je IP; gebremst geht nur der richtige Link, von einer anderen IP immer; / ohne Link zählt nicht', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $link = $app->link();
    $nb = $app->nb();
    // / ohne Link zählt nicht als Versuch.
    $app->ip = '192.0.2.44';
    for ($i = 0; $i < 7; $i++) {
        $app->anfrage('a', 'GET', '/');
    }
    wahr(!$nb->gebremst(Notbetreuung::LINK_ART, '192.0.2.44', time()), '/ ohne Link bremst nicht');
    gleich(303, $app->anfrage('a', 'GET', $link)['status']);

    // 30 falsche Links von einer IP: diese IP ist für falsche Links gebremst; der richtige kommt weiter durch.
    $app->ip = '203.0.113.66';
    for ($i = 0; $i < Notbetreuung::LINK_VERSUCHE; $i++) {
        enthaelt(Ansicht::ABGELAUFEN_SATZ, $app->anfrage('b', 'GET', '/l/' . Notbetreuung::linkAnzeige(Notbetreuung::linkErzeugen()))['text']);
    }
    $gebremst = $app->anfrage('b', 'GET', '/l/' . Notbetreuung::linkAnzeige(Notbetreuung::linkErzeugen()));
    gleich(429, $gebremst['status'], 'Gebremst: ein falscher Link');
    enthaelt('Zu viele Versuche. Bitte warte ein paar Minuten.', $gebremst['text']);
    wahr(linkGesperrt($gebremst['text']));
    gleich('', linkKeksZeile($gebremst, 'nb_l'), 'Kein Zugang mit falschem Link');
    wahr(strpos($gebremst['text'], 'IP') === false, 'Auf der Seite steht nichts über IP-Adressen');
    $richtig = $app->anfrage('b2', 'GET', $link);
    gleich(303, $richtig['status'], 'Der richtige Link kommt trotz Bremse durch');
    wahr(linkKeksZeile($richtig, 'nb_l') !== '', 'mit Zugang');

    // Viele Fehlversuche von vielen anderen IPs (ein Teil über die Seite, der Rest direkt): die nächste IP kommt hinein.
    for ($a = 1; $a <= 6; $a++) {
        $app->ip = '198.51.100.' . $a;
        $app->anfrage('x' . $a, 'GET', '/l/ABCD-EFGH');
    }
    for ($a = 10; $a < 250; $a++) {
        for ($i = 0; $i < Notbetreuung::LINK_VERSUCHE; $i++) {
            $nb->fehlversuch(Notbetreuung::LINK_ART, '198.51.100.' . $a, time());
        }
    }
    $app->ip = '192.0.2.200';
    gleich(303, $app->anfrage('neu', 'GET', $link)['status'], 'Eine andere IP kommt mit dem richtigen Link hinein');
    wahr(linkOffen($app->anfrage('neu', 'GET', '/')['text']));
    // Die gebremste IP kommt mit einem schon gemerkten Zugang weiter hinein (gebremst wird nur das Öffnen von Links).
    $app->ip = '203.0.113.66';
    wahr(linkOffen($app->anfrage('neu', 'GET', '/')['text']));
});

test('Seiten: die Leitung öffnet die Eltern-Seite ohne Link; die Karte zeigt heute und morgen mit Kopieren und Erneuern', function () use ($cgi) {
    [$app] = linkApp($cgi);
    // Ohne Anmeldung führt /admin/eltern nur zur Anmeldung.
    $antwort = $app->anfrage('l', 'GET', '/admin/eltern');
    gleich(303, $antwort['status']);
    gleich('/admin', $antwort['ziel']);
    gleich('', linkKeksZeile($antwort, 'nb_l'));
    $app->anmelden('l');
    $tag = $app->anfrage('l', 'GET', '/admin?seite=tag')['text'];
    $heute = nb_jetzt()->format('Y-m-d');
    $morgen = nb_tag_weiter($heute, 1);
    enthaelt('<h2>Link für die Eltern</h2>', $tag);
    enthaelt('<span class="link-text" id="link-heute">http://notbetreuung.test' . $app->link() . '</span>', $tag, 'Der ganze Link für heute, als Text');
    enthaelt('<span class="link-text" id="link-morgen">http://notbetreuung.test' . $app->link('morgen') . '</span>', $tag, 'Der ganze Link für morgen, als Text');
    enthaelt('Heute, ' . nb_datum_lang($heute), $tag, 'Datum in Worten');
    enthaelt('Morgen, ' . nb_datum_lang($morgen), $tag);
    enthaelt('Gilt ab sofort bis morgen 24 Uhr.', $tag);
    enthaelt('Alle Eltern brauchen dann den neuen Link.', $tag, 'Die Karte sagt es vorher');
    gleich(2, substr_count($tag, '>Kopieren</button>'), 'Je ein Knopf „Kopieren“');
    gleich(2, substr_count($tag, 'value="link_erneuern"'), 'Je ein „Link erneuern“');
    // Nur auf der Karte zählen; bei offenem Tag hat die Seite ein drittes Häkchen („Rot aufheben“).
    gleich(2, substr_count(linkKarteAus($tag), 'name="sicher" value="1" required'), 'Mit Rückfrage');
    gleich(0, substr_count(linkKarteAus($tag), '<input type="text" class="link"'), 'Kein Feld mehr: der Link steht als Text');
    gleich(2, substr_count($tag, 'data-kopieren="link-'), 'Kopieren nimmt den Text');
    enthaelt('<script src="/kopieren.js" defer></script>', $tag, 'Das eigene Skript für „Kopieren“');
    wahr(strpos($tag, 'hidden>Kopieren') !== false, 'Ohne Skript ist „Kopieren“ versteckt');
    wahr(strpos($tag, '<section class="karte eltern-link">') < strpos($tag, '<input type="date" name="datum"'), 'Die Karte steht ganz oben, vor der Wahl des Tages');
    // „Eltern-Seite öffnen“
    enthaelt('<a href="/admin/eltern">Eltern-Seite öffnen</a>', $tag);
    enthaelt('<a href="/admin/eltern">Eltern-Seite öffnen</a>', $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text']);
    $antwort = $app->anfrage('l', 'GET', '/admin/eltern');
    gleich(303, $antwort['status']);
    gleich('/', $antwort['ziel']);
    wahr(linkOffen($app->anfrage('l', 'GET', '/')['text']), 'Die Leitung sieht die Eltern-Seite ohne Link');
    // Das Skript: nichts von außen.
    $js = (string) file_get_contents(nb_wurzel() . '/public/kopieren.js');
    wahr(preg_match('~https?://|import\s|fetch\(|XMLHttpRequest|eval\(~', $js) !== 1, 'kopieren.js lädt und schickt nichts');
    // Beide Seiten der Schließzeit, zu jeder Uhrzeit. Mit Schließzeit 00:00 schließt der erste
    // Aufruf den Tag (wie abends); gesperrt und wieder geöffnet bleibt er bis Mitternacht offen.
    foreach (['geschlossen' => false, 'offen' => true] as $stand => $offen) {
        [$app, $tagId] = linkApp($cgi);
        $nb = $app->nb();
        $nb->setzeSchliesszeit('00:00');
        if ($offen) {
            $nb->sperren($tagId, nb_jetzt());
            $nb->wiederOeffnen($tagId, nb_jetzt());
        }
        $app->anmelden('l');
        $tag = $app->anfrage('l', 'GET', '/admin?seite=tag')['text'];
        gleich($stand, (string) $app->nb()->tagNachId($tagId)['status'], 'Der Tag ist ' . $stand);
        ($offen ? 'enthaelt' : 'enthaeltNicht')('<summary>Rot aufheben</summary>', $tag, 'Tag ' . $stand);
        gleich(2, substr_count(linkKarteAus($tag), 'name="sicher" value="1" required'), 'Mit Rückfrage, Tag ' . $stand);
    }
});

test('Seiten: die Technik sieht den Link nirgends und öffnet die Eltern-Seite nicht', function () use ($cgi) {
    [$app] = linkApp($cgi);
    file_put_contents($app->ordner . '/env', "TECHNIK_PASSWORT=" . LINK_TEST_PASSWORT_TECHNIK . "\n", FILE_APPEND);
    $codes = [
        (string) Notbetreuung::linkNormal(substr($app->link(), 3)),
        (string) Notbetreuung::linkNormal(substr($app->link('morgen'), 3)),
    ];
    $app->nb()->elternLinkErneuern(nb_jetzt()->format('Y-m-d'), nb_jetzt()); // auch mit Verlauf
    $codes[] = (string) Notbetreuung::linkNormal(substr($app->link(), 3));
    $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => LINK_TEST_PASSWORT_TECHNIK]);
    $seite = $app->anfrage('t', 'GET', '/technik')['text'];
    wahr(strpos($seite, '<h2>Datensicherung herunterladen</h2>') !== false, 'Die Technik ist angemeldet');
    enthaelt('Eltern öffnen die Seite mit dem Link des Tages. Den Link gibt die Leitung weiter.', $seite);
    enthaelt('value="http://notbetreuung.test/"', $seite, 'Nur die Adresse der App');
    // Die Datensicherung ohne Link.
    $sicherung = $app->anfrage('t', 'POST', '/technik', ['aktion' => 'sicherung', 'schutz' => $app->schutz('t', '/technik')]);
    wahr(strncmp($sicherung['text'], "SQLite format 3\0", 16) === 0, 'Die Sicherung kam');
    $datei = $app->ordner . '/sicherung-test.sqlite'; // im Wegwerf-Ordner dieses Tests
    file_put_contents($datei, $sicherung['text']);
    $kopie = new PDO('sqlite:' . $datei);
    gleich(0, (int) $kopie->query("SELECT COUNT(*) FROM einstellungen WHERE name = 'eltern_links'")->fetchColumn(), 'Keine Links in der Sicherung');
    $kopie = null;
    foreach ($codes as $code) {
        foreach (linkSchreibweisen($code) as $schreibweise) {
            wahr(stripos($seite, $schreibweise) === false, 'Kein Link auf der Seite der Technik');
            wahr(strpos($sicherung['text'], $schreibweise) === false, 'Kein Link in der Datensicherung');
        }
    }
    // Eine Technik-Sitzung öffnet die Eltern-Seite nicht, auch nicht über den Weg der Leitung.
    wahr(linkGesperrt($app->anfrage('t', 'GET', '/')['text']), 'Technik: / gesperrt');
    $antwort = $app->anfrage('t', 'GET', '/admin/eltern');
    gleich('/admin', $antwort['ziel'], 'Technik: /admin/eltern führt zur Anmeldung der Leitung');
    gleich('', linkKeksZeile($antwort, 'nb_l'));
    wahr(linkGesperrt($app->anfrage('t', 'GET', '/')['text']));
    // Auch mit dem Cookie der Technik unter dem Namen der Leitung nicht.
    $app->keksSetzen('t2', 'nb_a', $app->keks('t', 'nb_t'));
    gleich('/admin', $app->anfrage('t2', 'GET', '/admin/eltern')['ziel']);
});

test('Seiten: Eltern-Passwort an: erst der Link, dann das Passwort; ohne Link keine Frage danach', function () use ($cgi) {
    [$app] = linkApp($cgi);
    $app->nb()->setzeElternPasswort(true, 'erfunden-eltern');
    $ohne = $app->anfrage('p', 'GET', '/')['text'];
    wahr(linkGesperrt($ohne), 'Ohne Link: gesperrt');
    wahr(strpos($ohne, 'name="passwort"') === false, 'Ohne Link keine Frage nach dem Passwort');
    $schutz = $app->schutz('p', '/admin');
    $vorher = linkStand($app);
    $antwort = $app->anfrage('p', 'POST', '/', ['aktion' => 'passwort', 'passwort' => 'erfunden-eltern', 'schutz' => $schutz]);
    gleich('', linkKeksZeile($antwort, 'nb_p'), 'Ohne Link nimmt die Seite auch das richtige Passwort nicht an');
    gleich($vorher, linkStand($app), 'Kein Fehlversuch, nichts gespeichert');
    $app->zugangHolen('p');
    $mitLink = $app->anfrage('p', 'GET', '/')['text'];
    enthaelt('name="passwort"', $mitLink, 'Mit Link: die Frage nach dem Passwort');
    wahr(!linkOffen($mitLink), 'Noch keine Ampel');
    $seite = $app->schicken('p', '/', ['aktion' => 'passwort', 'passwort' => 'erfunden-eltern']);
    wahr(linkOffen($seite['text']), 'Link und Passwort: offen');
});

test('Seiten: „Mein Kind“ bleibt auf dem Gerät über den Zugang hinaus, ohne Zugang nicht zu sehen', function () use ($cgi) {
    [$app, $tagId] = linkApp($cgi);
    $sicher = mitPlatz($app->nb(), $tagId, 'sicher');
    $name = (string) $app->nb()->kind($sicher[0])['vorname'];
    $app->zugangHolen('e');
    $app->schicken('e', '/', ['aktion' => 'wahl', 'datum' => nb_jetzt()->format('Y-m-d'), 'kinder' => [(string) $sicher[0]]]);
    $auswahl = $app->keks('e', 'nb_k');
    wahr($auswahl !== '');
    // Zugang weg (z. B. ein neuer Tag): die Auswahl bleibt im Cookie, wird aber nicht gezeigt.
    $zugang = $app->keks('e', 'nb_l');
    $app->keksSetzen('e', 'nb_l', '');
    $gesperrt = $app->anfrage('e', 'GET', '/');
    wahr(linkGesperrt($gesperrt['text']));
    wahr(strpos($gesperrt['text'], $name) === false, 'Ohne Zugang kein Name');
    gleich($auswahl, $app->keks('e', 'nb_k'), 'Die Auswahl bleibt auf dem Gerät');
    $app->keksSetzen('e', 'nb_l', $zugang);
    enthaelt($name . '</strong>', $app->anfrage('e', 'GET', '/')['text'], 'Mit Zugang ist „Mein Kind“ wieder da');
});
