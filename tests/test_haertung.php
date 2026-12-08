<?php
// Härtung nach dem Audit: Passwort-Regeln beim Setzen, Bremse beim Ändern des
// eigenen Passworts, HSTS über HTTPS, Formular-Schutz an der Anmeldung, die
// Kennung des Browsers (nb_g) läuft bei Nutzung wieder ein Jahr.
//
// Nur erfundene Namen und Passwörter, IPs nur aus den Bereichen für Dokumentation.

declare(strict_types=1);

/** Die Hilfen der Seitentests erst beim Lauf laden: test_seiten.php kommt im Alphabet später. */
function haertungCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_seiten.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
    return seitenCgi();
}

const HAERTUNG_TECHNIK_PASSWORT = 'erfunden-technik-haertung';

/** Die Zeile Set-Cookie für $name aus einer Antwort, sonst ''. */
function haertungKeks(array $antwort, string $name): string
{
    foreach ($antwort['kopf'] as $zeile) {
        if (stripos($zeile, 'Set-Cookie: ' . $name . '=') === 0) {
            return $zeile;
        }
    }
    return '';
}

test('Passwörter: Länge in Zeichen, Technik ab 14, zu leichte nur beim Setzen abgelehnt', function (): void {
    gleich(10, Notbetreuung::ADMIN_PASSWORT_MIN);
    gleich(14, Notbetreuung::TECHNIK_PASSWORT_MIN);
    $nb = neueApp();

    // Zu leicht: nur Ziffern, Wiederholungen, wenige verschiedene Zeichen, Reihen, bekannte Wörter.
    $zuLeicht = [
        '12345678901', '0000000000', '2026202620', 'aaaaaaaaaaaa', 'abababababab', 'abcabcabcabc',
        'abcdefghijkl', 'qwertzuiopü', 'QWERTYUIOP', '0987654321', 'asdfghjklö', 'Passwort2026!',
        'PASSWORT123', 'passwortpasswort', 'Notbetreuung1', 'Kindergarten!', 'Willkommen2026', 'Frühling2026',
    ];
    foreach ($zuLeicht as $passwort) {
        wahr(Notbetreuung::passwortZuLeicht($passwort), 'zu leicht: ' . $passwort);
        $text = wirft(static function () use ($nb, $passwort): void {
            $nb->setzeAdminPasswort($passwort);
        }, 'Leitung: ' . $passwort);
        wahr(strpos($text, 'zu leicht zu erraten') !== false, $passwort . ': ' . $text);
    }
    // Gut genug: mehrere Wörter, Mischungen.
    foreach (['kaktus-lampe-wolke', 'Igel fährt Rad', 'h7#Kq9!vRt2', 'erfunden-leitung-4711', 'Passwortkaktus'] as $passwort) {
        wahr(!Notbetreuung::passwortZuLeicht($passwort), 'nicht zu leicht: ' . $passwort);
    }

    // Länge in Zeichen: neun Umlaute sind 18 Bytes, aber nur 9 Zeichen.
    wirft(static function () use ($nb): void {
        $nb->setzeAdminPasswort('äöüßäöüßä');
    }, 'Neun Zeichen sind zu kurz, auch wenn es 18 Bytes sind');
    $nb->setzeAdminPasswort('Bär-Öl-Süß'); // 10 Zeichen
    wahr($nb->adminPasswortStimmt('Bär-Öl-Süß'), 'Zehn Zeichen mit Umlauten gehen');
    wirft(static function () use ($nb): void {
        $nb->setzeAdminPasswort('kaktus-' . str_repeat('ü', 100)); // 107 Zeichen, 207 Bytes
    }, 'Mehr als 200 Bytes: zu lang (so viel prüft die Anmeldung)');
    wirft(static function () use ($nb): void {
        $nb->setzeAdminPasswort("kaktus-lampe-\xff");
    }, 'Kaputtes UTF-8');

    // Technik: 13 Zeichen zu kurz, 14 gehen.
    $text = wirft(static function () use ($nb): void {
        $nb->setzeTechnikPasswort('kaktus-lampe1');
    }, 'Technik mit 13 Zeichen');
    wahr(strpos($text, 'mindestens 14 Zeichen') !== false, $text);
    $nb->setzeTechnikPasswort('kaktus-lampe-1');
    wahr($nb->technikPasswortStimmt('kaktus-lampe-1'), 'Technik mit 14 Zeichen');
    wirft(static function () use ($nb): void {
        $nb->setzeTechnikPasswort('technik20262026');
    }, 'Technik: auch hier nicht zu leicht');

    // Eltern: nur die Länge in Zeichen, ein leichtes Wort geht (alle Eltern kennen es ohnehin).
    $nb->setzeElternPasswort(true, '123456');
    wahr($nb->elternPasswortStimmt('123456'), 'Eltern: Ziffern gehen');
    wirft(static function () use ($nb): void {
        $nb->setzeElternPasswort(true, 'äöüßä');
    }, 'Eltern: fünf Zeichen sind zu kurz, auch mit 10 Bytes');

    // Ein schon gespeichertes leichtes Passwort gilt weiter (nur beim Setzen geprüft).
    sqlTun($nb, "UPDATE einstellungen SET wert = ? WHERE name = 'admin_hash'", [password_hash('passwort12', PASSWORD_DEFAULT)]);
    wahr($nb->adminPasswortStimmt('passwort12'), 'Das alte, leichte Passwort öffnet weiter');
});

test('Seiten: altes Passwort beim Ändern gebremst wie die Anmeldung (Leitung und Technik)', function (): void {
    $cgi = haertungCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    file_put_contents($app->ordner . '/env', 'TECHNIK_PASSWORT=' . HAERTUNG_TECHNIK_PASSWORT . "\n", FILE_APPEND);
    $app->anmelden('l');
    $falsch = ['aktion' => 'admin_passwort', 'seite' => 'einstellungen', 'alt' => 'falsch-falsch-falsch', 'neu' => 'kaktus-lampe-wolke', 'neu2' => 'kaktus-lampe-wolke'];
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        enthaelt('Das bisherige Passwort stimmt nicht', $app->schicken('l', '/admin?seite=einstellungen', $falsch)['text'], 'Versuch ' . ($i + 1));
    }
    // Jetzt gebremst, auch mit dem richtigen alten Passwort.
    $richtig = ['alt' => $app->passwort] + $falsch;
    enthaelt(Web::PASSWORT_GEBREMST_SATZ, $app->schicken('l', '/admin?seite=einstellungen', $richtig)['text'], 'Leitung gebremst');
    wahr($app->nb()->adminPasswortStimmt($app->passwort), 'Das Passwort ist nicht geändert');
    // Eine andere IP ändert es.
    $app->ip = '192.0.2.44';
    enthaelt('Das Admin-Passwort ist geändert', $app->schicken('l', '/admin?seite=einstellungen', $richtig)['text']);
    // Zu leicht: abgelehnt, mit Meldung.
    $leicht = ['alt' => 'kaktus-lampe-wolke', 'neu' => 'Passwort2026', 'neu2' => 'Passwort2026'] + $falsch;
    enthaelt('zu leicht zu erraten', $app->schicken('l', '/admin?seite=einstellungen', $leicht)['text']);
    wahr($app->nb()->adminPasswortStimmt('kaktus-lampe-wolke'), 'Das leichte Passwort ist nicht gesetzt');

    // Technik: dieselbe Bremse unter ihrer eigenen Art.
    $app->ip = '198.51.100.23';
    enthaelt('Passwort der Leitung neu setzen', $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => HAERTUNG_TECHNIK_PASSWORT])['text']);
    $falsch = ['aktion' => 'technik_passwort', 'alt' => 'falsch-falsch-falsch', 'neu' => 'kaktus-lampe-wolke-1', 'neu2' => 'kaktus-lampe-wolke-1'];
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        enthaelt('Das bisherige Passwort stimmt nicht', $app->schicken('t', '/technik', $falsch)['text']);
    }
    enthaelt(Web::PASSWORT_GEBREMST_SATZ, $app->schicken('t', '/technik', ['alt' => HAERTUNG_TECHNIK_PASSWORT] + $falsch)['text'], 'Technik gebremst');
    wahr($app->nb()->technikPasswortStimmt(HAERTUNG_TECHNIK_PASSWORT), 'Das Passwort der Technik ist nicht geändert');
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($app->nb());
    $abfrage = $db->prepare('SELECT COUNT(*) FROM versuche WHERE art = ?');
    $abfrage->execute(['technik']);
    gleich(Notbetreuung::BREMSE_VERSUCHE, (int) $abfrage->fetchColumn(), 'Gezählt unter „technik“');
});

test('Seiten: HSTS nur über HTTPS, ohne includeSubDomains', function (): void {
    $cgi = haertungCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    foreach (['/', '/admin', '/datenschutz', '/gibt-es-nicht'] as $adresse) {
        $kopf = implode("\n", $app->anfrage('h', 'GET', $adresse)['kopf']);
        enthaeltNicht('Strict-Transport-Security', $kopf, 'Ohne HTTPS: ' . $adresse);
    }
    $app->extra = ['HTTPS' => 'on'];
    foreach (['/', '/admin', '/datenschutz', '/gibt-es-nicht'] as $adresse) {
        $kopf = implode("\n", $app->anfrage('h', 'GET', $adresse)['kopf']);
        enthaelt('Strict-Transport-Security: max-age=31536000', $kopf, 'Mit HTTPS: ' . $adresse);
        enthaeltNicht('includeSubDomains', $kopf, $adresse);
    }
    $app->extra = ['HTTPS' => 'off'];
    enthaeltNicht('Strict-Transport-Security', implode("\n", $app->anfrage('h', 'GET', '/')['kopf']), 'HTTPS=off');
});

test('Seiten: Formular-Schutz hängt an der Anmeldung; ein untergeschobenes nb_g reicht nicht; bestehende Geräte bleiben', function (): void {
    $cgi = haertungCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $geheim = $app->nb()->einstellung('geheim');

    // Ein Gerät, das schon vor diesem Stand ein nb_g hatte, meldet sich mit seinem Wert ganz normal an.
    $alt = str_repeat('ab', 16);
    $app->keksSetzen('l', 'nb_g', $alt);
    $anmeldung = $app->anfrage('l', 'GET', '/admin')['text'];
    enthaelt('name="schutz" value="' . hash_hmac('sha256', 'formular|' . $alt, $geheim) . '"', $anmeldung, 'Ohne Anmeldung derselbe Wert wie bisher');
    $app->anmelden('l');
    gleich($alt, $app->keks('l', 'nb_g'), 'Die Kennung bleibt');

    // Angemeldet: der Wert hängt zusätzlich an der Anmeldung.
    $seite = $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'];
    preg_match('/name="schutz" value="([a-f0-9]{64})"/', $seite, $m);
    wahr($m[1] !== hash_hmac('sha256', 'formular|' . $alt, $geheim), 'Angemeldet ein anderer Wert');

    // Ein Angreifer kennt sein eigenes nb_g und den Schutz dazu (von der Anmelde-Seite), aber nicht die Anmeldung der Leitung.
    $boese = str_repeat('cd', 16);
    $app->keksSetzen('x', 'nb_g', $boese);
    preg_match('/name="schutz" value="([a-f0-9]{64})"/', $app->anfrage('x', 'GET', '/admin')['text'], $mx);
    gleich(hash_hmac('sha256', 'formular|' . $boese, $geheim), $mx[1]);
    // Er schiebt der Leitung sein nb_g unter und schickt ein Formular mit seinem Schutz.
    $app->keksSetzen('l', 'nb_g', $boese);
    $antwort = $app->anfrage('l', 'POST', '/admin', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '0', 'schutz' => $mx[1]]);
    gleich(303, $antwort['status']);
    enthaelt('Das Formular war abgelaufen', $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'], 'Leitung: abgelehnt');
    $app->keksSetzen('l', 'nb_g', $alt);

    // Mit dem richtigen Schutz geht der Schritt; nach dem Abmelden gilt der alte Wert nicht mehr.
    enthaelt('Die Namen auf der Eltern-Seite sind wieder zu sehen', $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '0'])['text']);
    $vorher = $app->schutz('l', '/admin?seite=einstellungen');
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'logout', 'seite' => 'einstellungen']);
    gleich('', $app->keks('l', 'nb_a'), 'Abgemeldet');
    $antwort = $app->anfrage('l', 'POST', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort, 'schutz' => $vorher]);
    gleich('', haertungKeks($antwort, 'nb_a'), 'Der Schutz aus der Anmeldung gilt danach nicht');

    // Technik: ebenso.
    file_put_contents($app->ordner . '/env', 'TECHNIK_PASSWORT=' . HAERTUNG_TECHNIK_PASSWORT . "\n", FILE_APPEND);
    $app->keksSetzen('t', 'nb_g', $boese);
    enthaelt('Passwort der Leitung neu setzen', $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => HAERTUNG_TECHNIK_PASSWORT])['text']);
    $antwort = $app->anfrage('t', 'POST', '/technik', ['aktion' => 'farben_zurueck', 'schutz' => $mx[1]]);
    gleich(303, $antwort['status']);
    enthaelt('Das Formular war abgelaufen', $app->anfrage('t', 'GET', '/technik')['text'], 'Technik: abgelehnt');
});

test('Seiten: nb_g läuft bei jeder Nutzung wieder ein Jahr, mit derselben Kennung; die offene Ampel setzt keins', function (): void {
    $cgi = haertungCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $erste = haertungKeks($app->anfrage('l', 'GET', '/admin'), 'nb_g');
    wahr(preg_match('/^Set-Cookie: nb_g=([a-f0-9]{32});/', $erste, $m) === 1, $erste);
    foreach (['/admin', '/admin', '/technik'] as $adresse) {
        $wieder = haertungKeks($app->anfrage('l', 'GET', $adresse), 'nb_g');
        enthaelt('Set-Cookie: nb_g=' . $m[1] . ';', $wieder, $adresse);
        enthaelt('Max-Age=' . (Web::KEKS_TAGE * 86400), $wieder, $adresse);
    }
    $app->mitZugang = false;
    gleich('', haertungKeks($app->anfrage('l', 'GET', '/'), 'nb_g'), 'Offene Ampel ohne Link: kein Cookie');
    gleich('', haertungKeks($app->anfrage('l', 'GET', '/datenschutz'), 'nb_g'), 'Datenschutz: kein Cookie');
});
