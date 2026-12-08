<?php
// Das Favicon der Technik, das Symbol für den Home-Bildschirm und die App der Leitung.
//
// - Favicon: PNG (quadratisch, NB_FAVICON_PNG_MIN bis NB_FAVICON_PNG_MAX) oder
//   ICO (1 bis NB_FAVICON_ICO_BILDER quadratische Bilder, je PNG oder BMP, ganz in
//   der Datei, keine Cursor-Datei), höchstens NB_FAVICON_MAX_BYTES; am Inhalt
//   erkannt, nicht am Namen. Im Datenordner unter festem Namen, immer nur eine
//   Datei. Ausgabe unter /favicon.ico und /favicon.png mit dem echten Typ.
// - Ein PNG ab NB_FAVICON_HOME_MIN ist auch apple-touch-icon.
// - /admin/app.webmanifest ohne Anmeldung; rel="manifest" nur unter /admin.
// - Die Sicherheitsregel bekommt nur manifest-src 'self'.
// - Nur die Technik lädt hoch und entfernt; die Leitung sieht es im Verlauf.
//
// Nur erfundene Namen, jede Datenbank im Speicher oder in einem Wegwerf-Ordner.

declare(strict_types=1);

if (!function_exists('aussehenMeldung')) {
    // Hilfen aus test_technik_aussehen (und test_technik, test_seiten), deren Tests nicht (php tests/run.php favicon).
    $faviconVorher = $GLOBALS['nb_tests'];
    require_once __DIR__ . '/test_technik_aussehen.php';
    $GLOBALS['nb_tests'] = $faviconVorher;
}

/** Der Kopf eines BMP in einer ICO-Datei (BITMAPINFOHEADER, 40 Bytes) und ein paar Bildpunkte. */
function faviconBmp(int $kante): string
{
    return pack('VVVvvVVVVVV', 40, $kante, $kante * 2, 1, 32, 0, 0, 0, 0, 0, 0) . str_repeat("\x00\x80\xff\xff", 4);
}

/**
 * Eine ICO-Datei von Hand. Je Bild: [breite, hoehe, daten] und, wenn angegeben,
 * eine eigene Länge oder ein eigener Anfang im Verzeichnis (für kaputte Dateien).
 *
 * @param array<int,array{0:int,1:int,2:string,laenge?:int,anfang?:int}> $bilder
 */
function faviconIco(array $bilder, int $typ = 1, ?int $zahl = null): string
{
    $kopf = pack('vvv', 0, $typ, $zahl ?? count($bilder));
    $anfang = 6 + 16 * count($bilder);
    $verzeichnis = '';
    $daten = '';
    foreach ($bilder as $bild) {
        [$breite, $hoehe, $inhalt] = $bild;
        $verzeichnis .= pack('CCCCvvVV', $breite >= 256 ? 0 : $breite, $hoehe >= 256 ? 0 : $hoehe, 0, 0, 1, 32,
            $bild['laenge'] ?? strlen($inhalt), $bild['anfang'] ?? $anfang + strlen($daten));
        $daten .= $inhalt;
    }
    return $kopf . $verzeichnis . $daten;
}

/** Eine gute ICO-Datei: 16, 32 (BMP) und 48 (PNG). */
function faviconGutesIco(): string
{
    return faviconIco([[16, 16, faviconBmp(16)], [32, 32, faviconBmp(32)], [48, 48, testPng(48, 48)]]);
}

/** Eine Datei als Favicon hochladen; die Antwort ohne Weiterleitung. */
function faviconHochladen(SeitenApp $app, string $geraet, string $name, string $typ, string $inhalt, ?string $schutz = null): array
{
    $schutz ??= $app->schutz($geraet, '/technik');
    return $app->anfrage($geraet, 'POST', '/technik', ['aktion' => 'favicon_hochladen', 'schutz' => $schutz],
        ['feld' => 'favicon', 'name' => $name, 'typ' => $typ, 'inhalt' => $inhalt]);
}

/** Die Favicon-Dateien (und Reste davon) im Datenordner. @return array<int,string> */
function faviconDateien(SeitenApp $app): array
{
    $dateien = array_map('basename', glob($app->ordner . '/' . NB_FAVICON_NAME . '*') ?: []);
    sort($dateien);
    return $dateien;
}

/** Der Kopf einer Seite (zwischen <head> und </head>). */
function faviconKopf(string $html): string
{
    return preg_match('~<head>(.*?)</head>~s', $html, $m) === 1 ? $m[1] : '';
}

/**
 * Die Seiten, die ein Kopf hat: Eltern (mit Link und gesperrt), Datenschutz,
 * Anmeldung und Seiten der Leitung, Anmeldung und Seite der Technik, „nicht gefunden“.
 *
 * @return array<string,string> Name => HTML
 */
function faviconSeiten(SeitenApp $app): array
{
    $app->anmelden('l');
    technikAnmelden($app, 't');
    $seiten = [
        'eltern' => $app->anfrage('e', 'GET', '/')['text'],
        'gesperrt' => $app->anfrage('ohne', 'GET', '/l')['text'],
        'datenschutz' => $app->anfrage('e', 'GET', '/datenschutz')['text'],
        'technik-anmeldung' => $app->anfrage('neu', 'GET', '/technik')['text'],
        'technik' => $app->anfrage('t', 'GET', '/technik')['text'],
        'fehlt' => $app->anfrage('e', 'GET', '/gibt-es-nicht')['text'],
        'admin-anmeldung' => $app->anfrage('neu', 'GET', '/admin')['text'],
    ];
    foreach (['tag', 'kinder', 'kalender', 'einstellungen'] as $seite) {
        $seiten['admin-' . $seite] = $app->anfrage('l', 'GET', '/admin?seite=' . $seite)['text'];
    }
    return $seiten;
}

/** @return array<string,mixed> das Manifest der Leitung als Daten, nach den Prüfungen der Antwort */
function faviconManifest(SeitenApp $app): array
{
    $antwort = $app->anfrage('fremd-' . bin2hex(random_bytes(3)), 'GET', '/admin/app.webmanifest');
    gleich(200, $antwort['status'], 'Manifest ohne Anmeldung');
    enthaelt('Content-Type: application/manifest+json', implode("\n", $antwort['kopf']));
    gleich([], preg_grep('/^Set-Cookie:/i', $antwort['kopf']), 'Manifest ohne Cookie');
    $daten = json_decode($antwort['text'], true);
    wahr(is_array($daten), 'Gültiges JSON');
    gleich('/admin', $daten['start_url'] ?? null, 'Start /admin');
    gleich('/admin', $daten['scope'] ?? null, 'Bereich /admin');
    gleich('standalone', $daten['display'] ?? null);
    gleich('Kita-Ampel – Leitung', $daten['name'] ?? null);
    gleich('Kita-Ampel', $daten['short_name'] ?? null);
    return $daten;
}

// ------------------------------------------------------------ ohne Seiten

test('Favicon: die Prüfung nimmt PNG und ICO am Inhalt, quadratisch und in den Grenzen; alles andere mit einem Satz nicht', function (): void {
    $ordner = sys_get_temp_dir() . '/nb-favicon-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    $datei = $ordner . '/hochgeladen';
    $pruefen = static function (string $inhalt) use ($datei): array {
        file_put_contents($datei, $inhalt);
        return nb_favicon_pruefen($datei);
    };
    try {
        gleich(['typ' => 'image/png', 'kante' => 32], $pruefen(testPng(32, 32)));
        gleich(['typ' => 'image/png', 'kante' => 512], $pruefen(testPng(512, 512)));
        gleich(['typ' => 'image/x-icon', 'kante' => 48], $pruefen(faviconGutesIco()), 'ICO mit BMP und PNG');
        gleich(['typ' => 'image/x-icon', 'kante' => 256], $pruefen(faviconIco([[256, 256, testPng(256, 256)]])), '0 im Kopf heißt 256');
        gleich(['typ' => 'image/x-icon', 'kante' => 16], $pruefen(faviconIco([[16, 16, faviconBmp(16)]])), 'ein Bild mit 16');
        $zehn = [];
        for ($i = 0; $i < 10; $i++) {
            $zehn[] = [16, 16, faviconBmp(16)];
        }
        gleich('image/x-icon', $pruefen(faviconIco($zehn))['typ'], '10 Bilder gehen');
        $grenze = testPng(64, 64);
        gleich('image/png', $pruefen($grenze . str_repeat("\0", NB_FAVICON_MAX_BYTES - strlen($grenze)))['typ'], 'Genau an der Grenze');

        $elf = array_merge($zehn, [[16, 16, faviconBmp(16)]]);
        $faelle = [
            'PNG nicht quadratisch' => [testPng(64, 32), 'nicht quadratisch'],
            'PNG zu klein' => [testPng(31, 31), '32 bis 512'],
            'PNG zu groß' => [testPng(513, 513), '32 bis 512'],
            'PNG zu schwer' => [testPng(64, 64) . str_repeat("\0", NB_FAVICON_MAX_BYTES), 'höchstens 200 KB'],
            'PNG ohne IHDR' => ["\x89PNG\r\n\x1a\n" . str_repeat('x', 20), 'kein PNG- oder ICO-Bild'],
            'ICO nicht quadratisch' => [faviconIco([[32, 16, faviconBmp(32)]]), 'nicht quadratisch'],
            'ICO zu viele Bilder' => [faviconIco($elf), 'enthält 11 Bilder'],
            'ICO ohne Bild' => [faviconIco([]), 'enthält 0 Bilder'],
            'ICO Bild zu klein' => [faviconIco([[8, 8, faviconBmp(8)]]), '16 bis 256'],
            'ICO über das Ende' => [faviconIco([[16, 16, faviconBmp(16), 'laenge' => 5000]]), 'über das Ende'],
            'ICO Anfang hinter dem Ende' => [faviconIco([[16, 16, faviconBmp(16), 'anfang' => 99999]]), 'über das Ende'],
            'ICO Anfang im Verzeichnis' => [faviconIco([[16, 16, faviconBmp(16), 'anfang' => 2]]), 'über das Ende'],
            'ICO mehr Einträge als Platz' => [faviconIco([[16, 16, '']], 1, 3), 'unvollständig'],
            'ICO Daten weder PNG noch BMP' => [faviconIco([[16, 16, str_repeat('x', 40)]]), 'weder PNG noch BMP'],
            'Cursor-Datei' => [faviconIco([[32, 32, faviconBmp(32)]], 2), 'Cursor-Datei'],
            'Text' => ["Das ist kein Bild.\n", 'kein PNG- oder ICO-Bild'],
            'SVG' => ['<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32"></svg>', 'kein PNG- oder ICO-Bild'],
            'JPEG' => [aussehenJpeg(32, 32), 'kein PNG- oder ICO-Bild'],
            'GIF' => [aussehenGif(), 'kein PNG- oder ICO-Bild'],
            'leer' => ['', 'Wähl bitte eine Bild-Datei aus'],
        ];
        foreach ($faelle as $was => [$inhalt, $erwartet]) {
            $meldung = wirft(function () use ($pruefen, $inhalt): void {
                $pruefen($inhalt);
            }, $was);
            enthaelt($erwartet, $meldung, $was);
            wahr(preg_match('/\b(Sie|Ihr|Ihre)\b/u', $meldung) !== 1, $was . ': duzt');
        }
    } finally {
        @unlink($datei);
        @rmdir($ordner);
    }
});

test('Favicon: Hochladen und Entfernen stehen im Verlauf der Technik, den die Leitung sieht', function (): void {
    $nb = neueApp();
    $jetzt = zeit('2026-12-03 10:00');
    $nb->technikVermerken('favicon_hochgeladen', $jetzt);
    $nb->technikVermerken('favicon_entfernt', $jetzt->modify('+1 minute'));
    $einst = (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminEinstellungen('http://notbetreuung.test/', null);
    enthaelt('10:00 Uhr</span> <span class="was">Favicon hochgeladen durch die Technik', $einst);
    enthaelt('10:01 Uhr</span> <span class="was">Favicon entfernt durch die Technik', $einst);
});

$cgi = seitenCgi();
if ($cgi === null) {
    test('Die Seitentests zum Favicon', static function (): void {
        uebersprungen('php-cgi fehlt');
    });
    return;
}

// ------------------------------------------------------------ mit Seiten

test('Favicon: PNG hochladen, jede Seite nennt es (mit apple-touch-icon ab 180), /favicon.ico, /favicon.png und /apple-touch-icon.png geben genau diese Datei', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->kita = testKitaOrdner();
    technikAnmelden($app, 't');
    $png = testPng(200, 200);
    $meldung = aussehenMeldung($app, 't', faviconHochladen($app, 't', 'irgendwas.dat', 'application/octet-stream', $png));
    gleich('ok: Das Favicon ist hochgeladen. Es steht jetzt im Tab des Browsers. Es ist auch das Symbol für den Home-Bildschirm am Handy.', $meldung);
    gleich([NB_FAVICON_NAME . '.png'], faviconDateien($app), 'Fester Name im Datenordner, kein Rest');
    gleich(['kita.txt', 'logo.png'], array_map('basename', glob($app->kita . '/*') ?: []), 'Nichts im Ordner der Kita');

    foreach (faviconSeiten($app) as $name => $html) {
        $kopf = faviconKopf($html);
        gleich(1, preg_match('~<link rel="icon" type="image/png" sizes="200x200" href="/favicon\.png\?v=[0-9a-f]+">~', $kopf), $name . ': rel="icon" mit sizes');
        gleich(1, preg_match('~<link rel="apple-touch-icon" href="/apple-touch-icon\.png\?v=[0-9a-f]+">~', $kopf), $name . ': apple-touch-icon');
        gleich(1, substr_count($kopf, 'rel="icon"'), $name . ': genau eine Zeile rel="icon"');
    }
    foreach (['/favicon.ico', '/favicon.png', '/apple-touch-icon.png', '/favicon.png?v=1', '/apple-touch-icon.png?v=abc'] as $adresse) {
        $antwort = $app->anfrage('x', 'GET', $adresse);
        gleich(200, $antwort['status'], $adresse);
        gleich($png, $antwort['text'], $adresse . ': genau diese Datei');
        $kopf = implode("\n", $antwort['kopf']);
        enthaelt('Content-Type: image/png', $kopf, $adresse);
        enthaelt('X-Content-Type-Options: nosniff', $kopf, $adresse);
        enthaelt('Cache-Control: max-age=86400', $kopf, $adresse . ': zwischenspeichern wie beim Logo');
        gleich([], preg_grep('/^Set-Cookie:/i', $antwort['kopf']), $adresse . ': kein Cookie');
    }
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('Jetzt: ein PNG mit 200 Bildpunkten.', $technik);
    enthaeltNicht('Für den Home-Bildschirm am Handy braucht es', $technik, 'Ein PNG ab 180 reicht');
    enthaelt('value="favicon_entfernen"', $technik);
});

test('Favicon: ICO ersetzt das PNG (und umgekehrt); bei ICO oder kleinem PNG kein apple-touch-icon, die Technik sagt es; Entfernen nimmt alles heraus', function () use ($cgi) {
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    aussehenMeldung($app, 't', faviconHochladen($app, 't', 'a.png', 'image/png', testPng(256, 256)));

    $ico = faviconGutesIco();
    $meldung = aussehenMeldung($app, 't', faviconHochladen($app, 't', 'favicon.png', 'image/png', $ico));
    gleich('ok: Das Favicon ist hochgeladen. Es steht jetzt im Tab des Browsers. Für den Home-Bildschirm am Handy braucht es ein PNG mit mindestens 180 Bildpunkten.', $meldung);
    gleich([NB_FAVICON_NAME . '.ico'], faviconDateien($app), 'Nur noch eine Favicon-Datei');
    foreach (faviconSeiten($app) as $name => $html) {
        $kopf = faviconKopf($html);
        gleich(1, preg_match('~<link rel="icon" type="image/x-icon" href="/favicon\.ico\?v=[0-9a-f]+">~', $kopf), $name . ': rel="icon" zum ICO');
        enthaeltNicht('apple-touch-icon', $kopf, $name . ': kein Symbol für den Home-Bildschirm');
    }
    foreach (['/favicon.ico', '/favicon.png'] as $adresse) {
        $antwort = $app->anfrage('x', 'GET', $adresse);
        gleich($ico, $antwort['text'], $adresse);
        enthaelt('Content-Type: image/x-icon', implode("\n", $antwort['kopf']), $adresse . ': der echte Typ');
    }
    $fehlt = $app->anfrage('x', 'GET', '/gibt-es-nicht');
    $touch = $app->anfrage('x', 'GET', '/apple-touch-icon.png');
    gleich($fehlt['status'], $touch['status'], '/apple-touch-icon.png antwortet wie heute');
    gleich(404, $touch['status']);
    $technik = $app->anfrage('t', 'GET', '/technik')['text'];
    enthaelt('Jetzt: eine ICO-Datei.', $technik);
    enthaelt('Für den Home-Bildschirm am Handy braucht es ein PNG mit mindestens 180 Bildpunkten.', $technik);

    // Ein kleines PNG ersetzt das ICO: Favicon ja, Home-Bildschirm nein.
    $klein = testPng(64, 64);
    enthaelt('braucht es ein PNG mit mindestens 180 Bildpunkten', aussehenMeldung($app, 't', faviconHochladen($app, 't', 'x.ico', 'image/x-icon', $klein)));
    gleich([NB_FAVICON_NAME . '.png'], faviconDateien($app), 'Das ICO ist weg');
    $kopf = faviconKopf($app->anfrage('e', 'GET', '/datenschutz')['text']);
    gleich(1, preg_match('~<link rel="icon" type="image/png" sizes="64x64" href="/favicon\.png\?v=[0-9a-f]+">~', $kopf));
    enthaeltNicht('apple-touch-icon', $kopf);
    gleich(404, $app->anfrage('x', 'GET', '/apple-touch-icon.png')['status']);
    gleich($klein, $app->anfrage('x', 'GET', '/favicon.ico')['text']);
    enthaelt('Content-Type: image/png', implode("\n", $app->anfrage('x', 'GET', '/favicon.ico')['kopf']), 'Auch unter /favicon.ico der echte Typ');

    // Entfernen: keine Zeile mehr, die Adressen antworten wie ohne Favicon.
    gleich('ok: Das Favicon ist entfernt.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'favicon_entfernen'])));
    gleich([], faviconDateien($app));
    foreach (faviconSeiten($app) as $name => $html) {
        enthaeltNicht('rel="icon"', $html, $name);
        enthaeltNicht('apple-touch-icon', $html, $name);
    }
    foreach (['/favicon.ico', '/favicon.png', '/apple-touch-icon.png'] as $adresse) {
        gleich(404, $app->anfrage('x', 'GET', $adresse)['status'], $adresse . ' nach dem Entfernen');
    }
    enthaelt('Jetzt: kein Favicon.', $app->anfrage('t', 'GET', '/technik')['text']);
    enthaeltNicht('value="favicon_entfernen"', $app->anfrage('t', 'GET', '/technik')['text']);
    gleich('fehler: Es gibt kein Favicon.', aussehenMeldung($app, 't', technikRoh($app, 't', '/technik', ['aktion' => 'favicon_entfernen'])));

    // Jeder Schritt im Verlauf; die Leitung sieht ihn.
    gleich(['favicon_hochgeladen', 'favicon_hochgeladen', 'favicon_hochgeladen', 'favicon_entfernt'], array_column(array_reverse($app->nb()->technikVerlauf()), 'was'));
    enthaelt('Favicon entfernt durch die Technik', $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text']);
});

test('Favicon: falsche Dateien werden abgelehnt, nichts wird gespeichert, ein vorhandenes Favicon bleibt', function () use ($cgi) {
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    $zehn = [];
    for ($i = 0; $i < 11; $i++) {
        $zehn[] = [16, 16, faviconBmp(16)];
    }
    $faelle = [
        'PNG nicht quadratisch' => ['a.png', 'image/png', testPng(100, 50), 'nicht quadratisch'],
        'PNG zu klein' => ['a.png', 'image/png', testPng(16, 16), '32 bis 512'],
        'PNG zu groß' => ['a.png', 'image/png', testPng(600, 600), '32 bis 512'],
        'PNG zu schwer' => ['a.png', 'image/png', testPng(64, 64) . str_repeat("\0", NB_FAVICON_MAX_BYTES), 'höchstens 200 KB'],
        'ICO nicht quadratisch' => ['a.ico', 'image/x-icon', faviconIco([[48, 32, faviconBmp(48)]]), 'nicht quadratisch'],
        'ICO zu viele Bilder' => ['a.ico', 'image/x-icon', faviconIco($zehn), 'enthält 11 Bilder'],
        'ICO über das Ende' => ['a.ico', 'image/x-icon', faviconIco([[32, 32, testPng(32, 32), 'laenge' => 9000]]), 'über das Ende'],
        'Cursor-Datei' => ['a.cur', 'image/x-icon', faviconIco([[32, 32, faviconBmp(32)]], 2), 'Cursor-Datei'],
        'Text als .ico' => ['favicon.ico', 'image/x-icon', "Kein Bild\n", 'kein PNG- oder ICO-Bild'],
        'SVG als .png' => ['favicon.png', 'image/png', '<svg xmlns="http://www.w3.org/2000/svg"/>', 'kein PNG- oder ICO-Bild'],
        'PHP als .png' => ['favicon.png', 'image/png', "<?php echo 'x';", 'kein PNG- oder ICO-Bild'],
        'leer' => ['favicon.png', 'image/png', '', 'Wähl bitte eine Bild-Datei aus'],
    ];
    $pruefen = static function (string $vorher) use ($app, $faelle): void {
        $alt = faviconDateien($app);
        $inhalt = $alt === [] ? null : (string) file_get_contents($app->ordner . '/' . $alt[0]);
        foreach ($faelle as $was => [$name, $typ, $daten, $erwartet]) {
            $meldung = aussehenMeldung($app, 't', faviconHochladen($app, 't', $name, $typ, $daten));
            enthaelt('fehler: ', $meldung, $vorher . $was);
            enthaelt($erwartet, $meldung, $vorher . $was);
            gleich($alt, faviconDateien($app), $vorher . $was . ': nichts gespeichert, kein Rest');
            if ($inhalt !== null) {
                gleich($inhalt, $app->anfrage('x', 'GET', '/favicon.ico')['text'], $vorher . $was . ': das alte Favicon bleibt');
            }
        }
    };
    $pruefen('ohne Favicon: ');
    gleich([], $app->nb()->technikVerlauf(), 'Nichts im Verlauf');
    $ohne = $app->anfrage('t', 'POST', '/technik', ['aktion' => 'favicon_hochladen', 'schutz' => $app->schutz('t', '/technik')]);
    enthaelt('Wähl bitte eine Bild-Datei aus', aussehenMeldung($app, 't', $ohne), 'Ganz ohne Datei');

    aussehenMeldung($app, 't', faviconHochladen($app, 't', 'x.ico', 'image/x-icon', faviconGutesIco()));
    $pruefen('mit ICO: ');
    gleich(['favicon_hochgeladen'], array_column($app->nb()->technikVerlauf(), 'was'), 'Abgelehnt steht nicht im Verlauf');
});

test('Favicon: über die festen Adressen kommt nie eine andere Datei heraus; eine kaputte Datei im Datenordner gilt nicht', function () use ($cgi) {
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    file_put_contents($app->ordner . '/' . NB_LOGO_NAME . '.png', testPng(30, 10));
    $db = (string) file_get_contents($app->ordner . '/app.sqlite');
    $env = (string) file_get_contents($app->ordner . '/env');
    foreach (['/favicon.ico/../app.sqlite', '/favicon.ico?datei=app.sqlite', '/FAVICON.ICO', '/favicon.php', '/favicon.ico.bak',
        '/favicon.ico%00', '/admin/favicon.ico', '/apple-touch-icon-precomposed.png', '/favicon.png/env', '/admin/app.webmanifest/../env'] as $adresse) {
        $antwort = $app->anfrage('x', 'GET', $adresse);
        wahr($antwort['text'] !== $db && strpos($antwort['text'], 'SQLite format') === false, $adresse . ': nicht die Datenbank');
        enthaeltNicht('ADMIN_PASSWORT', $antwort['text'], $adresse . ': nicht die Env-Datei');
        enthaeltNicht($env, $antwort['text'], $adresse);
        gleich([], preg_grep('~^Content-Type: image/~i', $antwort['kopf']), $adresse . ': kein Bild');
    }
    // Eine Datei mit festem Namen, aber ohne gültigen Inhalt, wird nicht ausgegeben und nicht genannt.
    file_put_contents($app->ordner . '/' . NB_FAVICON_NAME . '.png', 'kein Bild');
    file_put_contents($app->ordner . '/' . NB_FAVICON_NAME . '.ico', testPng(64, 64)); // ein PNG unter .ico
    gleich(404, $app->anfrage('x', 'GET', '/favicon.ico')['status']);
    gleich(404, $app->anfrage('x', 'GET', '/favicon.png')['status']);
    enthaeltNicht('rel="icon"', $app->anfrage('e', 'GET', '/datenschutz')['text']);
    // POST gibt das Favicon nicht aus.
    unlink($app->ordner . '/' . NB_FAVICON_NAME . '.ico');
    file_put_contents($app->ordner . '/' . NB_FAVICON_NAME . '.png', testPng(64, 64));
    gleich(testPng(64, 64), $app->anfrage('x', 'GET', '/favicon.ico')['text']);
    wahr($app->anfrage('x', 'POST', '/favicon.ico', ['a' => 'b'])['text'] !== testPng(64, 64), 'POST liefert das Favicon nicht');
});

test('Manifest der Leitung: ohne Anmeldung, gültiges JSON, Start und Bereich /admin, ohne Cookie; Symbol nur mit PNG-Favicon', function () use ($cgi) {
    $app = technikApp($cgi);
    technikAnmelden($app, 't');
    $ohne = faviconManifest($app);
    wahr(!array_key_exists('icons', $ohne), 'Ohne Favicon kein Symbol');
    $erstes = $app->anfrage('x', 'GET', '/admin/app.webmanifest')['text'];

    // Nichts aus der Datenbank: eine andere Datenbank, dasselbe Manifest.
    $app->nb()->setzeFarben(['orange' => '#aa3300', 'hausgruen' => '#336699', 'knopf' => '#1f4e79'], zeit('2026-12-03 10:00'));
    gleich($erstes, $app->anfrage('y', 'GET', '/admin/app.webmanifest')['text'], 'Gleiches Manifest');
    gleich(['name', 'short_name', 'lang', 'start_url', 'scope', 'display'], array_keys($ohne), 'Nur diese Angaben');

    aussehenMeldung($app, 't', faviconHochladen($app, 't', 'a.png', 'image/png', testPng(512, 512)));
    gleich([['src' => '/favicon.png', 'sizes' => '512x512', 'type' => 'image/png']], faviconManifest($app)['icons'] ?? null, 'PNG-Favicon als Symbol');

    aussehenMeldung($app, 't', faviconHochladen($app, 't', 'a.ico', 'image/x-icon', faviconGutesIco()));
    wahr(!array_key_exists('icons', faviconManifest($app)), 'Mit ICO kein Symbol');

    // HEAD ohne Inhalt, POST bekommt kein Manifest.
    $post = $app->anfrage('x', 'POST', '/admin/app.webmanifest', ['a' => 'b']);
    enthaeltNicht('application/manifest+json', implode("\n", $post['kopf']), 'POST bekommt kein Manifest');
});

test('rel="manifest" steht nur auf den Seiten unter /admin; ohne Favicon ist der Kopf sonst wie vorher', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->anfrage('e', 'GET', '/');
    foreach (faviconSeiten($app) as $name => $html) {
        $kopf = faviconKopf($html);
        if (strpos($name, 'admin-') === 0) {
            gleich(1, substr_count($kopf, '<link rel="manifest" href="/admin/app.webmanifest">'), $name . ': das Manifest der Leitung');
        } else {
            enthaeltNicht('manifest', $kopf, $name . ': kein Manifest');
        }
        enthaeltNicht('rel="icon"', $kopf, $name . ': ohne Favicon kein rel="icon"');
        enthaeltNicht('apple-touch-icon', $kopf, $name);
        // Ohne Favicon wie vor dem Favicon: nach dem Titel kommt gleich app.css (unter /admin erst das Manifest).
        gleich(1, preg_match('~</title>(<link rel="manifest" href="/admin/app\.webmanifest">)?<link rel="stylesheet" href="/app\.css">~', $kopf), $name . ': Kopf wie vorher');
    }
    enthaelt('<link rel="stylesheet" href="/app.css"></head>', $app->anfrage('e', 'GET', '/datenschutz')['text'], 'Datenschutz: nichts weiter im Kopf');
});

test('Sicherheitsregel: genau der Zusatz manifest-src \'self\', die anderen Kopfzeilen gleich, mit und ohne Favicon', function () use ($cgi) {
    $vorher = "Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'";
    $jetzt = AUSSEHEN_KOPFZEILEN[2];
    gleich($vorher, str_replace("manifest-src 'self'; ", '', $jetzt), 'Bis auf den Zusatz wie vorher');
    gleich(1, substr_count($jetzt, "manifest-src 'self'"), 'Der Zusatz steht genau einmal');
    $app = technikApp($cgi);
    $wege = static function () use ($app): array {
        $app->anmelden('l');
        technikAnmelden($app, 't');
        return [
            '/' => $app->anfrage('e', 'GET', '/'),
            '/datenschutz' => $app->anfrage('e', 'GET', '/datenschutz'),
            '/admin (Anmeldung)' => $app->anfrage('neu', 'GET', '/admin'),
            '/admin' => $app->anfrage('l', 'GET', '/admin?seite=tag'),
            '/technik' => $app->anfrage('t', 'GET', '/technik'),
            '404' => $app->anfrage('e', 'GET', '/favicon.ico'),
        ];
    };
    foreach ($wege() as $weg => $antwort) {
        gleich(AUSSEHEN_KOPFZEILEN, aussehenKopfzeilen($antwort), 'Ohne Favicon: ' . $weg);
    }
    aussehenMeldung($app, 't', faviconHochladen($app, 't', 'a.png', 'image/png', testPng(192, 192)));
    unset($wege);
    $app->anmelden('l');
    technikAnmelden($app, 't');
    foreach ([
        '/' => $app->anfrage('e', 'GET', '/'),
        '/datenschutz' => $app->anfrage('e', 'GET', '/datenschutz'),
        '/admin' => $app->anfrage('l', 'GET', '/admin?seite=einstellungen'),
        '/technik' => $app->anfrage('t', 'GET', '/technik'),
    ] as $weg => $antwort) {
        gleich(AUSSEHEN_KOPFZEILEN, aussehenKopfzeilen($antwort), 'Mit Favicon: ' . $weg);
        gleich([], fremdeVerweise($antwort['text']), $weg . ': nichts von einem fremden Server außer den festen Links');
    }
});

test('Favicon: nur die Technik lädt hoch und entfernt; ohne Sitzung, als Leitung oder ohne Formular-Schutz bleibt alles, wie es ist', function () use ($cgi) {
    $app = technikApp($cgi);
    $app->anfrage('fremd', 'GET', '/technik');
    $png = testPng(64, 64);
    file_put_contents($app->ordner . '/' . NB_FAVICON_NAME . '.png', $png);
    $stand = static function () use ($app): array {
        return [$app->nb()->einstellung('technik_verlauf'), faviconDateien($app), (string) file_get_contents($app->ordner . '/' . NB_FAVICON_NAME . '.png')];
    };
    $vorher = $stand();
    $ico = faviconGutesIco();
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', faviconHochladen($app, 'fremd', 'a.ico', 'image/x-icon', $ico)), 'Hochladen ohne Sitzung');
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'fremd', technikRoh($app, 'fremd', '/technik', ['aktion' => 'favicon_entfernen'])), 'Entfernen ohne Sitzung');
    $app->anmelden('l');
    enthaelt('Melde dich bitte neu an', aussehenMeldung($app, 'l', faviconHochladen($app, 'l', 'a.ico', 'image/x-icon', $ico, $app->schutz('l', '/admin'))), 'Mit Sitzung der Leitung');
    foreach (['favicon_entfernen', 'favicon_hochladen'] as $aktion) {
        $antwort = $app->anfrage('l', 'POST', '/admin', ['aktion' => $aktion, 'seite' => 'einstellungen', 'schutz' => $app->schutz('l', '/admin?seite=einstellungen')]);
        gleich('fehler: Unbekannter Schritt.', aussehenMeldung($app, 'l', $antwort), 'Die Leitung: ' . $aktion);
    }
    technikAnmelden($app, 't');
    enthaelt('Das Formular war abgelaufen', aussehenMeldung($app, 't', faviconHochladen($app, 't', 'a.ico', 'image/x-icon', $ico, str_repeat('a', 64))), 'Ohne Schutz');
    $antwort = $app->anfrage('t', 'POST', '/technik', ['aktion' => 'favicon_entfernen', 'schutz' => str_repeat('a', 64)]);
    enthaelt('Das Formular war abgelaufen', aussehenMeldung($app, 't', $antwort), 'Entfernen ohne Schutz');
    gleich($vorher, $stand(), 'Nichts geändert, nichts im Verlauf');
    // Die Leitung hat kein Feld dafür.
    enthaeltNicht('name="favicon"', $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text']);
});
