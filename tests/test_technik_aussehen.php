<?php
// Was die Technik am Aussehen einstellt: Logo, drei Farben, die zwei Texte der
// Seite „Datenschutz“.
//
// - Logo: nur PNG oder JPEG (am Inhalt erkannt), höchstens NB_LOGO_MAX_BYTES,
//   gespeichert im Datenordner unter festem Namen, ausgeliefert unter /logo.png
//   mit dem richtigen Typ; geht vor logo.png aus dem Ordner der Kita; „Entfernen“
//   bringt das aus dem Ordner zurück. Abgelehnt: nichts bleibt liegen.
// - Farben: nur #rrggbb, die Knopf-Farbe mit genug Kontrast zu Weiß; als
//   /farben.css nach app.css eingebunden, nur mit eigenen Farben; „Zurückstellen“
//   nimmt sie heraus. Die Ampel-Farben bleiben.
// - Datenschutz: die Texte ändert die Technik, nicht die Leitung.
// - Jede Änderung steht im Verlauf der Technik, den die Leitung sieht.
// - Sicherheits-Kopfzeilen wie vorher; ohne Sitzung oder Formular-Schutz nichts.
//
// Nur erfundene Namen, jede Datenbank im Speicher oder in einem Wegwerf-Ordner.

declare(strict_types=1);

if (!function_exists('technikApp')) {
    // Klasse und Hilfen von test_seiten und test_technik, deren Tests nicht (php tests/run.php aussehen).
    $aussehenVorher = $GLOBALS['nb_tests'];
    require_once __DIR__ . '/test_technik.php';
    $GLOBALS['nb_tests'] = $aussehenVorher;
}

/** Ein kleines JPEG von Hand (nur der Kopf mit Breite und Höhe; getimagesize erkennt es). */
function aussehenJpeg(int $breite, int $hoehe): string
{
    return "\xFF\xD8" . "\xFF\xC0" . pack('n', 17) . "\x08" . pack('n', $hoehe) . pack('n', $breite)
        . "\x03\x01\x22\x00\x02\x11\x01\x03\x11\x01" . "\xFF\xD9";
}

/** Das kleinste GIF. */
function aussehenGif(): string
{
    return "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";
}

/** Die Dateien des hochgeladenen Logos (und Reste davon) im Datenordner. @return array<int,string> */
function aussehenLogoDateien(SeitenApp $app): array
{
    $dateien = array_map('basename', glob($app->ordner . '/' . NB_LOGO_NAME . '*') ?: []);
    sort($dateien);
    return $dateien;
}

/** Eine Datei als Logo hochladen (mit gültigem Formular-Schutz, wenn nicht anders gesagt); die Antwort ohne Weiterleitung. */
function aussehenHochladen(SeitenApp $app, string $geraet, string $name, string $typ, string $inhalt, ?string $schutz = null): array
{
    $schutz ??= $app->schutz($geraet, '/technik');
    return $app->anfrage($geraet, 'POST', '/technik', ['aktion' => 'logo_hochladen', 'schutz' => $schutz],
        ['feld' => 'logo', 'name' => $name, 'typ' => $typ, 'inhalt' => $inhalt]);
}

/** Die Meldung nach einem Schritt (die Seite nach der Weiterleitung). */
function aussehenMeldung(SeitenApp $app, string $geraet, array $antwort): string
{
    gleich(303, $antwort['status'], 'Nach dem Abschicken wird weitergeleitet');
    $seite = $app->anfrage($geraet, 'GET', $antwort['ziel']);
    if (preg_match('~<p class="meldung (ok|fehler)" role="status">(.*?)</p>~s', $seite['text'], $m) !== 1) {
        throw new Fehlschlag('Keine Meldung nach dem Schritt');
    }
    return $m[1] . ': ' . html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
}

/** Die Sicherheits-Kopfzeilen der Seiten, Wort für Wort wie vor den Einstellungen der Technik (dazu manifest-src für das Manifest der Leitung). */
const AUSSEHEN_KOPFZEILEN = [
    'Content-Type: text/html; charset=utf-8',
    'X-Robots-Tag: noindex, nofollow, noarchive',
    "Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; script-src 'self'; connect-src 'self'; manifest-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
    'Referrer-Policy: no-referrer',
    'X-Content-Type-Options: nosniff',
    'X-Frame-Options: DENY',
    'Cache-Control: no-store',
];

/** @return array<int,string> die Sicherheits-Kopfzeilen einer Antwort, in ihrer Reihenfolge */
function aussehenKopfzeilen(array $antwort): array
{
    $namen = ['Content-Type', 'X-Robots-Tag', 'Content-Security-Policy', 'Referrer-Policy', 'X-Content-Type-Options', 'X-Frame-Options', 'Cache-Control'];
    return array_values(array_filter($antwort['kopf'], static function (string $zeile) use ($namen): bool {
        return in_array(strstr($zeile, ':', true), $namen, true);
    }));
}

// ------------------------------------------------------------ ohne Seiten

test('Farben: Vorgaben wie in app.css, nur #rrggbb, Knopf-Farbe mit genug Kontrast, Zurückstellen, Verlauf', function (): void {
    $nb = neueApp();
    gleich(null, $nb->farbenStand(), 'Ohne eigene Farben kein Stand');
    gleich(null, $nb->eigeneFarben());
    gleich(Notbetreuung::FARBEN, $nb->farben(), 'Es gelten die Vorgaben');
    $css = (string) file_get_contents(dirname(__DIR__) . '/public/app.css');
    foreach (Notbetreuung::FARBEN as $name => $wert) {
        enthaelt('  --' . $name . ': ' . $wert . ';', $css, 'Die Vorgabe steht so in app.css');
    }
    wahr(Notbetreuung::kontrastZuWeiss(Notbetreuung::FARBEN['knopf']) >= Notbetreuung::KNOPF_KONTRAST_MIN, 'Die heutige Knopf-Farbe reicht');
    gleich(21.0, round(Notbetreuung::kontrastZuWeiss('#000000'), 2), 'Schwarz auf Weiß: 21');
    gleich(1.0, round(Notbetreuung::kontrastZuWeiss('#ffffff'), 2), 'Weiß auf Weiß: 1');

    $jetzt = zeit('2026-12-02 10:00');
    $gut = ['orange' => '#AA3300', 'hausgruen' => '#336699', 'knopf' => '#1f4e79'];
    $nb->setzeFarben($gut, $jetzt);
    gleich(['orange' => '#aa3300', 'hausgruen' => '#336699', 'knopf' => '#1f4e79'], $nb->eigeneFarben(), 'Gespeichert, klein geschrieben');
    gleich(1, $nb->farbenStand());

    foreach (['rot', '#fff', '#12345g', '', '#1234567', 'url(x)', '#12345;'] as $falsch) {
        foreach (array_keys(Notbetreuung::FARBEN) as $feld) {
            $meldung = wirft(function () use ($nb, $gut, $feld, $falsch, $jetzt): void {
                $nb->setzeFarben([$feld => $falsch] + $gut, $jetzt);
            }, $feld . ' = ' . $falsch);
            enthaelt('ist kein Farbwert', $meldung);
        }
    }
    foreach (['#ffff00', '#ffffff', '#84bc00', '#f49717'] as $hell) {
        enthaelt('weiße Schrift schlecht zu lesen', wirft(function () use ($nb, $gut, $hell, $jetzt): void {
            $nb->setzeFarben(['knopf' => $hell] + $gut, $jetzt);
        }, 'zu hell: ' . $hell));
    }
    gleich('#1f4e79', $nb->eigeneFarben()['knopf'], 'Abgelehnt: das Alte bleibt');
    gleich(1, $nb->farbenStand(), 'Abgelehnt: der Stand bleibt');

    $nb->farbenZurueckstellen(zeit('2026-12-02 10:05'));
    gleich(null, $nb->farbenStand(), 'Zurückgestellt: keine eigenen Farben');
    gleich(Notbetreuung::FARBEN, $nb->farben());
    $nb->setzeFarben($gut, zeit('2026-12-02 10:10'));
    gleich(3, $nb->farbenStand(), 'Der Stand wächst weiter, auch über das Zurückstellen hinweg');
    gleich(['farben', 'farben_zurueck', 'farben'], array_column(array_reverse($nb->technikVerlauf()), 'was'), 'Jede Änderung im Verlauf, ohne die Werte');
    enthaeltNicht('#336699', $nb->einstellung('technik_verlauf'), 'Kein Wert im Verlauf');

    // Ein kaputter Eintrag zählt wie keiner.
    $nb->setze('farben', '{"farben":{"orange":"red","hausgruen":"#336699","knopf":"#1f4e79"},"stand":4}');
    gleich(null, $nb->farbenStand());
    gleich(Notbetreuung::FARBEN, $nb->farben());
});

test('Die Leitung sieht die neuen Schritte der Technik; ihre Karte „Datenschutz“ hat kein Formular', function (): void {
    $nb = neueApp();
    $jetzt = zeit('2026-12-02 10:00');
    $nb->technikVermerken('logo_hochgeladen', $jetzt);
    $nb->technikVermerken('logo_entfernt', $jetzt->modify('+1 minute'));
    $nb->setzeFarben(Notbetreuung::FARBEN, $jetzt->modify('+2 minutes'));
    $nb->farbenZurueckstellen($jetzt->modify('+3 minutes'));
    $nb->setzeDatenschutz('Kita Beispiel', 'Ein erfundener Hinweis.', $jetzt->modify('+4 minutes'));
    $einst = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminEinstellungen('http://notbetreuung.test/', null);
    foreach ([
        '10:00 Uhr</span> <span class="was">Logo hochgeladen durch die Technik',
        '10:01 Uhr</span> <span class="was">Hochgeladenes Logo entfernt durch die Technik',
        '10:02 Uhr</span> <span class="was">Farben geändert durch die Technik',
        '10:03 Uhr</span> <span class="was">Farben zurückgestellt durch die Technik',
        '10:04 Uhr</span> <span class="was">Texte der Seite „Datenschutz“ geändert durch die Technik',
    ] as $zeile) {
        enthaelt($zeile, $einst, 'Im Verlauf der Leitung');
    }
    enthaeltNicht('Ein erfundener Hinweis', $einst, 'Der Inhalt steht nicht im Verlauf');
    enthaeltNicht('name="kontakt"', $einst, 'Die Leitung hat das Feld nicht mehr');
    // Ein Schritt mit dem Datenschutz ohne Zeitpunkt (wie vorher) steht nicht im Verlauf.
    $vorher = count($nb->technikVerlauf());
    $nb->setzeDatenschutz('Kita Beispiel', '');
    gleich($vorher, count($nb->technikVerlauf()));
});

test('Die Datenbank bekommt keinen neuen Aufbau: Farben, Datenschutz und Verlauf sind Zeilen bei den Einstellungen', function (): void {
    $nb = neueApp();
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $schema = static function () use ($db): array {
        return $db->query('SELECT type, name, sql FROM sqlite_master ORDER BY type, name')->fetchAll(PDO::FETCH_ASSOC);
    };
    $vorher = $schema();
    $stand = $nb->datenbankStand();
    $nb->setzeFarben(['orange' => '#aa3300', 'hausgruen' => '#336699', 'knopf' => '#1f4e79'], zeit('2026-12-02 10:00'));
    $nb->farbenZurueckstellen(zeit('2026-12-02 10:01'));
    $nb->setzeDatenschutz('Kita Beispiel', '', zeit('2026-12-02 10:02'));
    $nb->technikVermerken('logo_hochgeladen', zeit('2026-12-02 10:03'));
    gleich($vorher, $schema(), 'Aufbau unverändert');
    gleich($stand, $nb->datenbankStand(), 'Stand der Datenbank unverändert');
});

$cgi = seitenCgi();
if ($cgi === null) {
    test('Die Seitentests zum Aussehen', static function (): void {
        uebersprungen('php-cgi fehlt');
    });
    return;
}

// ------------------------------------------------------------ mit Seiten

test('Logo: PNG und JPEG hochladen, unter /logo.png mit dem richtigen Typ; geht vor dem Ordner der Kita; Entfernen bringt dessen Logo zurück', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->kita = testKitaOrdner(); // mit logo.png 352 x 83
    technikAnmelden($app, 't');
    $ordnerLogo = (string) file_get_contents($app->kita . '/logo.png');

    // PNG: die Seiten zeigen es, /logo.png liefert genau diese Datei.
    $png = testPng(200, 50);
    $meldung = aussehenMeldung($app, 't', aussehenHochladen($app, 't', 'irgendwas.dat', 'application/octet-stream', $png));
    gleich('ok: Das Logo ist hochgeladen. Es steht jetzt oben auf jeder Seite.', $meldung);
    gleich([NB_LOGO_NAME . '.png'], aussehenLogoDateien($app), 'Fester Name im Datenordner, kein Rest');
    wahr(!is_file($app->kita . '/' . NB_LOGO_NAME . '.png'), 'Nichts im Ordner der Kita');
    $logo = $app->anfrage('x', 'GET', '/logo.png');
    gleich(200, $logo['status']);
    gleich($png, $logo['text'], 'Das hochgeladene geht vor dem aus dem Ordner der Kita');
    enthaelt('Content-Type: image/png', implode("\n", $logo['kopf']));
    gleich([], preg_grep('/^Set-Cookie:/i', $logo['kopf']), 'Kein Cookie');
    $seite = $app->anfrage('e', 'GET', '/datenschutz');
    gleich(1, preg_match('~<img class="logo" src="/logo\.png\?v=[0-9a-f]+" width="200" height="50" alt="Kita Beispiel">~', $seite['text']), 'Breite und Höhe aus der Datei, Bildtext = Name der Kita');
    enthaelt('Jetzt: das hochgeladene Logo.', $app->anfrage('t', 'GET', '/technik')['text']);

    // JPEG ersetzt das PNG.
    $jpeg = aussehenJpeg(120, 40);
    gleich('ok: Das Logo ist hochgeladen. Es steht jetzt oben auf jeder Seite.', aussehenMeldung($app, 't', aussehenHochladen($app, 't', 'logo.png', 'image/png', $jpeg)));
    gleich([NB_LOGO_NAME . '.jpg'], aussehenLogoDateien($app), 'Das PNG ist weg, das JPEG da');
    $logo = $app->anfrage('x', 'GET', '/logo.png');
    gleich($jpeg, $logo['text']);
    enthaelt('Content-Type: image/jpeg', implode("\n", $logo['kopf']), 'Der richtige Typ, auch unter /logo.png');
    gleich(1, preg_match('~<img class="logo" src="/logo\.png\?v=[0-9a-f]+" width="120" height="40" alt="Kita Beispiel">~', $app->anfrage('e', 'GET', '/datenschutz')['text']));

    // Entfernen: wieder das Logo aus dem Ordner der Kita, unter derselben Adresse wie bisher.
    gleich('ok: Das hochgeladene Logo ist entfernt.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'logo_entfernen'])));
    gleich([], aussehenLogoDateien($app));
    $logo = $app->anfrage('x', 'GET', '/logo.png');
    gleich($ordnerLogo, $logo['text'], 'Wieder logo.png aus dem Ordner der Kita');
    enthaelt('Content-Type: image/png', implode("\n", $logo['kopf']));
    enthaelt('<img class="logo" src="/logo.png" width="352" height="83" alt="Kita Beispiel">', $app->anfrage('e', 'GET', '/datenschutz')['text']);
    gleich('fehler: Es gibt kein hochgeladenes Logo.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'logo_entfernen'])));

    // Ohne Ordner der Kita: ein hochgeladenes Logo gilt trotzdem; entfernt gibt es keins.
    $app->kita = null;
    aussehenMeldung($app, 't', aussehenHochladen($app, 't', 'a.png', 'image/png', $png));
    gleich($png, $app->anfrage('x', 'GET', '/logo.png')['text']);
    gleich(1, preg_match('~<img class="logo" src="/logo\.png\?v=[0-9a-f]+" width="200" height="50" alt="Kita">~', $app->anfrage('e', 'GET', '/datenschutz')['text']), 'Bildtext: der neutrale Name');
    aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'logo_entfernen']));
    gleich(404, $app->anfrage('x', 'GET', '/logo.png')['status']);

    // Jeder Schritt steht im Verlauf, den die Leitung sieht.
    gleich(['logo_hochgeladen', 'logo_hochgeladen', 'logo_entfernt', 'logo_hochgeladen', 'logo_entfernt'], array_column(array_reverse($app->nb()->technikVerlauf()), 'was'));
});

test('Logo: Text mit Namen x.png, GIF und zu große Datei werden abgelehnt, nichts bleibt im Datenordner', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->kita = testKitaOrdner();
    technikAnmelden($app, 't');
    $ordnerLogo = (string) file_get_contents($app->kita . '/logo.png');
    $zuGross = testPng(10, 10) . str_repeat("\0", NB_LOGO_MAX_BYTES);
    $faelle = [
        'Text als x.png' => ['x.png', 'image/png', "Das ist kein Bild.\n", 'kein PNG- oder JPEG-Bild'],
        'PHP als logo.png' => ['logo.png', 'image/png', "<?php echo 'x';", 'kein PNG- oder JPEG-Bild'],
        'GIF' => ['logo.gif', 'image/gif', aussehenGif(), 'kein PNG- oder JPEG-Bild'],
        'GIF als .png' => ['logo.png', 'image/png', aussehenGif(), 'kein PNG- oder JPEG-Bild'],
        'nur der Anfang eines PNG' => ['logo.png', 'image/png', "\x89PNG\r\n\x1a\nkaputt", 'kein PNG- oder JPEG-Bild'],
        'zu groß' => ['logo.png', 'image/png', $zuGross, 'zu groß'],
        'leer' => ['logo.png', 'image/png', '', 'Wähl bitte eine Bild-Datei aus'],
    ];
    foreach ($faelle as $was => [$name, $typ, $inhalt, $erwartet]) {
        $meldung = aussehenMeldung($app, 't', aussehenHochladen($app, 't', $name, $typ, $inhalt));
        enthaelt('fehler: ', $meldung, $was);
        enthaelt($erwartet, $meldung, $was);
        gleich([], aussehenLogoDateien($app), $was . ': nichts im Datenordner');
        gleich($ordnerLogo, $app->anfrage('x', 'GET', '/logo.png')['text'], $was . ': das Logo bleibt das aus dem Ordner der Kita');
    }
    enthaelt('höchstens 500 KB', aussehenMeldung($app, 't', aussehenHochladen($app, 't', 'logo.png', 'image/png', $zuGross)), 'Die Grenze steht im Satz');
    // Ganz ohne Datei.
    $ohne = $app->anfrage('t', 'POST', '/technik', ['aktion' => 'logo_hochladen', 'schutz' => $app->schutz('t', '/technik')]);
    enthaelt('Wähl bitte eine Bild-Datei aus', aussehenMeldung($app, 't', $ohne));
    gleich([], $app->nb()->technikVerlauf(), 'Nichts im Verlauf');
    // Genau an der Grenze geht es noch.
    $grenze = testPng(10, 10);
    $grenze .= str_repeat("\0", NB_LOGO_MAX_BYTES - strlen($grenze));
    enthaelt('ok: ', aussehenMeldung($app, 't', aussehenHochladen($app, 't', 'logo.png', 'image/png', $grenze)), 'Genau ' . NB_LOGO_MAX_BYTES . ' Bytes');
});

test('Farben: wirken über /farben.css auf allen Seiten nach app.css; falsche und zu helle werden abgelehnt; Zurückstellen nimmt sie heraus', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->kita = testKitaOrdner();
    $app->anfrage('e', 'GET', '/'); // erster Aufruf: die Passwörter kommen aus der Env-Datei
    $seiten = static function () use ($app): array {
        $app->anmelden('l');
        technikAnmelden($app, 't');
        return [
            'eltern' => $app->anfrage('e', 'GET', '/')['text'],
            'gesperrt' => $app->anfrage('ohne', 'GET', '/l')['text'],
            'datenschutz' => $app->anfrage('e', 'GET', '/datenschutz')['text'],
            'anmeldung' => $app->anfrage('neu', 'GET', '/admin')['text'],
            'tag' => $app->anfrage('l', 'GET', '/admin?seite=tag')['text'],
            'einstellungen' => $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'],
            'technik' => $app->anfrage('t', 'GET', '/technik')['text'],
            'fehlt' => $app->anfrage('e', 'GET', '/gibt-es-nicht')['text'],
        ];
    };
    // Ohne eigene Farben: der Kopf wie heute, nur app.css; /farben.css gibt es nicht.
    foreach ($seiten() as $name => $html) {
        enthaeltNicht('farben.css', $html, $name);
        enthaelt('<link rel="stylesheet" href="/app.css">', $html, $name);
    }
    enthaelt('<link rel="stylesheet" href="/app.css"></head>', $seiten()['datenschutz'], 'Nach app.css nichts weiter');
    gleich(404, $app->anfrage('x', 'GET', '/farben.css')['status'], 'Ohne eigene Farben kein Stylesheet');

    // Die Seite der Technik zeigt die Vorgaben in den Feldern.
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    foreach (Notbetreuung::FARBEN as $name => $wert) {
        enthaelt('<input type="color" name="' . $name . '" value="' . $wert . '">', $technik);
    }
    enthaeltNicht('value="farben_zurueck"', $technik, 'Ohne eigene Farben kein „Zurückstellen“');

    $gut = ['orange' => '#aa3300', 'hausgruen' => '#336699', 'knopf' => '#1f4e79'];
    gleich('ok: Die Farben sind gespeichert und gelten jetzt auf allen Seiten.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'farben'] + $gut)));
    foreach ($seiten() as $name => $html) {
        enthaelt('<link rel="stylesheet" href="/app.css"><link rel="stylesheet" href="/farben.css?v=1">', $html, $name . ': nach app.css eingebunden');
    }
    $css = $app->anfrage('x', 'GET', '/farben.css?v=1');
    gleich(200, $css['status']);
    gleich(":root {\n  --orange: #aa3300;\n  --hausgruen: #336699;\n  --knopf: #1f4e79;\n  --orange-schrift: #ffffff;\n}\n", $css['text'], 'Nur die drei Variablen und die Schrift auf der ersten');
    $kopf = implode("\n", $css['kopf']);
    enthaelt('Content-Type: text/css; charset=utf-8', $kopf);
    enthaelt('X-Content-Type-Options: nosniff', $kopf);
    gleich([], preg_grep('/^Set-Cookie:/i', $css['kopf']), 'Kein Cookie');
    foreach (['--rot', '--gelb', '--gruen:', 'url(', '@import', 'http'] as $nicht) {
        enthaeltNicht($nicht, $css['text'], 'Die Ampel-Farben bleiben, nichts von außen');
    }
    wahr($app->anfrage('x', 'POST', '/farben.css', ['a' => 'b'])['text'] !== $css['text'], 'POST liefert das Stylesheet nicht');
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('<input type="color" name="knopf" value="#1f4e79">', $technik, 'Die Felder zeigen die eigenen Farben');

    // Abgelehnt: kein Farbwert, zu hell; nichts ändert sich.
    foreach (['rot', '#fff', '#12345g'] as $falsch) {
        foreach (array_keys($gut) as $feld) {
            $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'farben', $feld => $falsch] + $gut));
            enthaelt('fehler: ', $meldung, $feld . ' = ' . $falsch);
            enthaelt('ist kein Farbwert', $meldung, $feld . ' = ' . $falsch);
        }
    }
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'farben', 'knopf' => '#ffff00'] + $gut));
    gleich('fehler: Auf dieser Farbe der Knöpfe ist weiße Schrift schlecht zu lesen. Nimm bitte eine dunklere Farbe.', $meldung);
    gleich($gut, $app->nb()->eigeneFarben(), 'Abgelehnt: die Farben bleiben');
    gleich(1, $app->nb()->farbenStand());

    // Eine zweite Änderung bekommt eine neue Adresse (der Browser lädt sie neu).
    $neu = ['knopf' => '#000000'] + $gut;
    aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'farben'] + $neu));
    enthaelt('<link rel="stylesheet" href="/farben.css?v=2">', $app->anfrage('e', 'GET', '/datenschutz')['text']);
    enthaelt('--knopf: #000000;', $app->anfrage('x', 'GET', '/farben.css?v=2')['text']);

    // Zurückstellen: die Einbindung ist weg, die Seiten wie vorher.
    enthaelt('value="farben_zurueck"', $app->anfrage('t', 'GET', '/technik')['text'], 'Mit eigenen Farben gibt es „Zurückstellen“');
    gleich('ok: Die Farben sind zurückgestellt.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'farben_zurueck'])));
    foreach ($seiten() as $name => $html) {
        enthaeltNicht('farben.css', $html, $name . ' nach dem Zurückstellen');
    }
    gleich(404, $app->anfrage('x', 'GET', '/farben.css?v=2')['status']);
    gleich(null, $app->nb()->farbenStand());
    gleich(['farben', 'farben', 'farben_zurueck'], array_column(array_reverse($app->nb()->technikVerlauf()), 'was'), 'Jede Änderung im Verlauf');
});

test('Die Sicherheits-Kopfzeilen sind dieselben wie vorher, mit und ohne Logo und eigene Farben', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->kita = testKitaOrdner();
    $wege = static function () use ($app): array {
        $app->anmelden('l');
        technikAnmelden($app, 't');
        return [
            '/' => $app->anfrage('e', 'GET', '/'),
            '/datenschutz' => $app->anfrage('e', 'GET', '/datenschutz'),
            '/admin' => $app->anfrage('l', 'GET', '/admin?seite=einstellungen'),
            '/technik' => $app->anfrage('t', 'GET', '/technik'),
            '404' => $app->anfrage('e', 'GET', '/gibt-es-nicht'),
        ];
    };
    foreach ($wege() as $weg => $antwort) {
        gleich(AUSSEHEN_KOPFZEILEN, aussehenKopfzeilen($antwort), 'Ohne Einstellungen: ' . $weg);
    }
    aussehenMeldung($app, 't', aussehenHochladen($app, 't', 'logo.jpg', 'image/jpeg', aussehenJpeg(80, 20)));
    aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'farben', 'orange' => '#aa3300', 'hausgruen' => '#336699', 'knopf' => '#1f4e79']));
    foreach ($wege() as $weg => $antwort) {
        gleich(AUSSEHEN_KOPFZEILEN, aussehenKopfzeilen($antwort), 'Mit Logo und Farben: ' . $weg);
        gleich([], fremdeVerweise($antwort['text']), $weg . ': nichts von einem fremden Server außer den festen Links');
        wahr(preg_match('~\sstyle=|<style~i', $antwort['text']) !== 1, $weg . ': kein CSS in der Seite selbst');
    }
});

test('Datenschutz: die Technik ändert die Texte, die Seite zeigt sie als reinen Text; die Leitung nicht, auch nicht von Hand', function () use ($cgi) {
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('Noch fehlt, wer verantwortlich ist', $technik, 'Fehlt „Verantwortlich“, zeigt es die Seite der Technik');
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'datenschutz', 'kontakt' => "Kita Beispiel\nMusterweg 1", 'hinweise' => '<script>x</script>']));
    gleich('ok: Gespeichert. Die Seite „Datenschutz“ zeigt die Angaben jetzt.', $meldung);
    $seite = $app->anfrage('e', 'GET', '/datenschutz')['text'];
    enthaelt('<p class="leitung-text">Kita Beispiel<br>Musterweg 1</p>', $seite);
    enthaelt('&lt;script&gt;x&lt;/script&gt;', $seite);
    enthaeltNicht('<script>x', $seite);
    enthaeltNicht('Noch fehlt', $app->anfrage('t', 'GET', '/technik')['text']);
    gleich(['datenschutz'], array_column($app->nb()->technikVerlauf(), 'was'), 'Im Verlauf, ohne Inhalt');
    enthaeltNicht('Musterweg', $app->nb()->einstellung('technik_verlauf'));
    // Zu lang: abgelehnt, das Alte bleibt.
    $meldung = aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'datenschutz', 'kontakt' => str_repeat('a', Notbetreuung::DATENSCHUTZ_KONTAKT_MAX + 1), 'hinweise' => '']));
    enthaelt('zu lang', $meldung);
    gleich("Kita Beispiel\nMusterweg 1", $app->nb()->datenschutzKontakt());

    // Die Leitung: kein Formular, eine von Hand gebaute Anfrage ändert nichts.
    $app->anmelden('l');
    $einst = $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'];
    enthaeltNicht('name="kontakt"', $einst);
    enthaeltNicht('value="datenschutz"', $einst);
    $antwort = $app->anfrage('l', 'POST', '/admin', ['aktion' => 'datenschutz', 'seite' => 'einstellungen', 'kontakt' => 'Fremd', 'hinweise' => 'Fremd', 'schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
    gleich('fehler: Unbekannter Schritt.', aussehenMeldung($app, 'l', $antwort));
    gleich("Kita Beispiel\nMusterweg 1", $app->nb()->datenschutzKontakt(), 'Die Leitung ändert nichts');
    gleich('<script>x</script>', $app->nb()->datenschutzHinweise());
    // Auch die anderen neuen Schritte gibt es bei der Leitung nicht.
    foreach (['farben' => ['orange' => '#aa3300', 'hausgruen' => '#336699', 'knopf' => '#1f4e79'], 'farben_zurueck' => [], 'logo_entfernen' => []] as $aktion => $felder) {
        $antwort = $app->anfrage('l', 'POST', '/admin', ['aktion' => $aktion, 'seite' => 'einstellungen', 'schutz' => $app->schutz('l', '/admin?seite=einstellungen')] + $felder);
        gleich('fehler: Unbekannter Schritt.', aussehenMeldung($app, 'l', $antwort), $aktion);
    }
    gleich(null, $app->nb()->farbenStand());
});

test('Ohne Anmeldung der Technik oder ohne Formular-Schutz wird nichts gespeichert', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->kita = testKitaOrdner();
    $app->anfrage('fremd', 'GET', '/technik');
    $nb = $app->nb();
    $nb->setzeFarben(['orange' => '#aa3300', 'hausgruen' => '#336699', 'knopf' => '#1f4e79'], zeit('2026-12-02 10:00'));
    $nb->setzeDatenschutz('Kita Beispiel', 'Hinweis');
    // Ein hochgeladenes Logo liegt schon da (für „Entfernen“).
    file_put_contents($app->ordner . '/' . NB_LOGO_NAME . '.png', testPng(30, 10));
    $stand = static function () use ($app): array {
        $nb = $app->nb();
        return [$nb->einstellung('farben'), $nb->einstellung('datenschutz_kontakt'), $nb->einstellung('datenschutz_hinweise'), $nb->einstellung('technik_verlauf'), aussehenLogoDateien($app)];
    };
    $vorher = $stand();
    $schritte = [
        ['aktion' => 'farben', 'orange' => '#000000', 'hausgruen' => '#000000', 'knopf' => '#000000'],
        ['aktion' => 'farben_zurueck'],
        ['aktion' => 'datenschutz', 'kontakt' => 'Fremd', 'hinweise' => 'Fremd'],
        ['aktion' => 'logo_entfernen'],
    ];
    $jpeg = aussehenJpeg(50, 50);
    // Ohne Sitzung, mit gültigem Schutz.
    foreach ($schritte as $felder) {
        enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', technikRoh($app, 'fremd', '/technik', $felder)), $felder['aktion'] . ' ohne Sitzung');
    }
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', aussehenHochladen($app, 'fremd', 'logo.jpg', 'image/jpeg', $jpeg)), 'Logo ohne Sitzung');
    // Mit der Sitzung der Leitung (nicht der Technik).
    $app->anmelden('l');
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'l', aussehenHochladen($app, 'l', 'logo.jpg', 'image/jpeg', $jpeg, $app->schutz('l', '/admin'))), 'Logo mit Sitzung der Leitung');
    // Mit Sitzung der Technik, ohne gültigen Schutz.
    technikAnmelden($app, 't');
    foreach ($schritte as $felder) {
        $antwort = $app->anfrage('t', 'POST', '/technik', $felder + ['schutz' => str_repeat('a', 64)]);
        enthaelt('Das Formular war abgelaufen', aussehenMeldung($app, 't', $antwort), $felder['aktion'] . ' ohne Schutz');
        $app->anfrage('t', 'POST', '/technik', $felder);
    }
    enthaelt('Das Formular war abgelaufen', aussehenMeldung($app, 't', aussehenHochladen($app, 't', 'logo.jpg', 'image/jpeg', $jpeg, str_repeat('a', 64))), 'Logo ohne Schutz');
    aussehenHochladen($app, 't', 'logo.jpg', 'image/jpeg', $jpeg, '');
    gleich($vorher, $stand(), 'Nichts geändert, nichts im Verlauf, das Logo unverändert');
    gleich((string) file_get_contents($app->ordner . '/' . NB_LOGO_NAME . '.png'), $app->anfrage('x', 'GET', '/logo.png')['text']);
});
