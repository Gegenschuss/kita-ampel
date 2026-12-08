<?php
// Umgebung, Datenbank-Datei, Einstellungen, Anmeldung und Bremse.

declare(strict_types=1);

/** Ein leerer Ordner nur für diesen Test; wird am Ende wieder entfernt. */
function testOrdner(): string
{
    $ordner = sys_get_temp_dir() . '/nb-test-' . bin2hex(random_bytes(6));
    if (!mkdir($ordner, 0700, true)) {
        throw new Fehlschlag('Der Test-Ordner lässt sich nicht anlegen.');
    }
    return $ordner;
}

function testOrdnerWeg(string $ordner): void
{
    foreach (scandir($ordner) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $pfad = $ordner . '/' . $name;
        if (is_dir($pfad)) {
            testOrdnerWeg($pfad);
        } else {
            unlink($pfad);
        }
    }
    rmdir($ordner);
}

test('Env-Datei: Zeilen NAME=wert, Kommentare und Anführungszeichen', function (): void {
    $ordner = testOrdner();
    try {
        $datei = $ordner . '/app.env';
        file_put_contents($datei, "# Zugangsdaten\n\nADMIN_PASSWORT=ein-test-passwort\nMIT_LEER = \"a b\"\nEINFACH='x=y'\nohne-gleich\n=leer\nexport NOCH=eins\n");
        $werte = nb_env_lesen($datei);
        gleich('ein-test-passwort', $werte['ADMIN_PASSWORT']);
        gleich('a b', $werte['MIT_LEER']);
        gleich('x=y', $werte['EINFACH']);
        gleich('eins', $werte['NOCH']);
        gleich(4, count($werte));
        gleich([], nb_env_lesen($ordner . '/gibt-es-nicht.env'));
        gleich([], nb_env_lesen(null));
    } finally {
        testOrdnerWeg($ordner);
    }
});

test('APP_DATA_DIR bestimmt den Ordner, die Datei heißt app.sqlite', function (): void {
    $ordner = testOrdner();
    $vorher = getenv('APP_DATA_DIR');
    $vorherServer = $_SERVER['APP_DATA_DIR'] ?? null;
    try {
        unset($_SERVER['APP_DATA_DIR']);
        putenv('APP_DATA_DIR');
        gleich(nb_wurzel() . '/data/app.sqlite', nb_db_pfad(), 'ohne Angabe: data/ im Repository');

        putenv('APP_DATA_DIR=' . $ordner . '/daten/');
        gleich($ordner . '/daten/app.sqlite', nb_db_pfad());

        $db = nb_db_oeffnen(nb_db_pfad());
        wahr(is_file($ordner . '/daten/app.sqlite'), 'der Ordner und die Datei werden angelegt');
        $nb = new Notbetreuung($db);
        $nb->gruppeAnlegen('Eulen', 'U3');
        unset($nb, $db);

        // Wieder öffnen: die Daten sind noch da, die Einstellungen werden nicht neu gewürfelt.
        $nb = new Notbetreuung(nb_db_oeffnen(nb_db_pfad()));
        gleich(1, count($nb->gruppen()));
        $geheim = $nb->einstellung('geheim');
        unset($nb);
        $nb = new Notbetreuung(nb_db_oeffnen(nb_db_pfad()));
        gleich($geheim, $nb->einstellung('geheim'));
        unset($nb);
    } finally {
        if ($vorher === false) {
            putenv('APP_DATA_DIR');
        } else {
            putenv('APP_DATA_DIR=' . $vorher);
        }
        if ($vorherServer !== null) {
            $_SERVER['APP_DATA_DIR'] = $vorherServer;
        }
        testOrdnerWeg($ordner);
    }
});

test('APP_ENV_FILE bestimmt die Env-Datei', function (): void {
    $vorher = getenv('APP_ENV_FILE');
    $vorherServer = $_SERVER['APP_ENV_FILE'] ?? null;
    try {
        unset($_SERVER['APP_ENV_FILE']);
        putenv('APP_ENV_FILE=/irgendwo/anders/app.env');
        gleich('/irgendwo/anders/app.env', nb_env_datei());
    } finally {
        if ($vorher === false) {
            putenv('APP_ENV_FILE');
        } else {
            putenv('APP_ENV_FILE=' . $vorher);
        }
        if ($vorherServer !== null) {
            $_SERVER['APP_ENV_FILE'] = $vorherServer;
        }
    }
});

test('Vorgaben: Schließzeit 18:00, 12 Plätze U3, 15 Plätze Ü3, Eltern-Passwort aus', function (): void {
    $nb = neueApp();
    gleich('18:00', $nb->schliesszeit());
    gleich(12, $nb->vorgabePlaetze('U3'));
    gleich(15, $nb->vorgabePlaetze('UE3'));
    wahr(!$nb->elternPasswortAn());
    wahr(!$nb->adminPasswortGesetzt());
    $nb->setzeVorgabePlaetze('U3', 11);
    gleich(11, $nb->vorgabePlaetze('U3'));
    wirft(function () use ($nb): void {
        $nb->setzeVorgabePlaetze('U3', 0);
    });
});

test('Namen verstecken: eine neue Datenbank startet mit „an“; eine bestehende behält ihren Wert, auch ohne Zeile („aus“)', function (): void {
    // Neue Datenbank (ohne neueApp(), das für die übrigen Tests umschaltet)
    $neu = new Notbetreuung(nb_db_oeffnen(':memory:'));
    wahr($neu->namenVersteckt(), 'Neue Datenbank: an');
    gleich('1', $neu->einstellung('namen_verstecken'), 'als Zeile gespeichert');

    // Bestehende Datenbank, nie umgeschaltet: keine Zeile. Das Öffnen mit dem neuen Stand legt keine an.
    $db = nb_db_oeffnen(':memory:');
    $db->exec("DELETE FROM einstellungen WHERE name = 'namen_verstecken'");
    nb_schema($db);
    $alt = new Notbetreuung($db);
    wahr(!$alt->namenVersteckt(), 'Ohne Zeile: aus wie bisher');
    gleich(0, (int) $db->query("SELECT COUNT(*) FROM einstellungen WHERE name = 'namen_verstecken'")->fetchColumn(), 'keine Zeile dazu');
    // Ein älterer Stand (user_version 6) wird umgebaut, der Wert bleibt.
    $db->exec('PRAGMA user_version = 6');
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    wahr(!(new Notbetreuung($db))->namenVersteckt(), 'Nach dem Umbau weiter aus');

    // Bestehende Datenbank mit „aus“ oder „an“: bleibt.
    foreach (['0' => false, '1' => true] as $wert => $an) {
        $db = nb_db_oeffnen(':memory:');
        (new Notbetreuung($db))->setzeNamenVerstecken($an);
        $db->exec('PRAGMA user_version = 6');
        nb_schema($db);
        gleich((string) $wert, (new Notbetreuung($db))->einstellung('namen_verstecken'), 'Wert ' . $wert . ' bleibt');
    }
});

test('Admin-Passwort: nur als Hash gespeichert, Mindestlänge', function (): void {
    $nb = neueApp();
    wirft(function () use ($nb): void {
        $nb->setzeAdminPasswort('zu-kurz');
    }, 'zu kurzes Passwort');
    $nb->setzeAdminPasswort('ein-test-passwort');
    wahr($nb->adminPasswortGesetzt());
    wahr($nb->adminPasswortStimmt('ein-test-passwort'));
    wahr(!$nb->adminPasswortStimmt('ein-test-passwor'));
    wahr(!$nb->adminPasswortStimmt(''));
    $hash = $nb->einstellung('admin_hash');
    wahr(strpos($hash, 'ein-test-passwort') === false, 'das Passwort steht nicht im Klartext in der Datenbank');
    wahr(password_get_info($hash)['algo'] !== null && password_get_info($hash)['algo'] !== 0, 'es ist ein Passwort-Hash');
});

test('Eltern-Passwort: ein- und ausschalten', function (): void {
    $nb = neueApp();
    wirft(function () use ($nb): void {
        $nb->setzeElternPasswort(true, '');
    }, 'einschalten ohne Passwort');
    $nb->setzeElternPasswort(true, 'sonnenblume');
    wahr($nb->elternPasswortAn());
    wahr($nb->elternPasswortStimmt('sonnenblume'));
    wahr(!$nb->elternPasswortStimmt('Sonnenblume'));
    $nb->setzeElternPasswort(false);
    wahr(!$nb->elternPasswortAn());
    $nb->setzeElternPasswort(true);
    wahr($nb->elternPasswortAn(), 'wieder einschalten mit dem bisherigen Passwort');
    wahr($nb->elternPasswortStimmt('sonnenblume'));
});

test('Eltern-Passwort: mindestens 6 Zeichen beim Setzen; ein früher gesetztes kürzeres gilt weiter', function (): void {
    gleich(6, Notbetreuung::ELTERN_PASSWORT_MIN);
    $nb = neueApp();
    $meldung = wirft(function () use ($nb): void {
        $nb->setzeElternPasswort(true, 'mohn5');
    }, '5 Zeichen');
    gleich('Das Eltern-Passwort braucht mindestens 6 Zeichen.', $meldung);
    wahr(!$nb->elternPasswortAn(), 'nichts eingeschaltet');
    $nb->setzeElternPasswort(true, 'mohn66');
    wahr($nb->elternPasswortStimmt('mohn66'), '6 Zeichen gehen');

    // Ein Passwort mit 4 Zeichen aus der Zeit vor der neuen Grenze (nur der Hash steht in der Datenbank).
    $nb->setze('eltern_passwort_hash', password_hash('mohn', PASSWORD_DEFAULT));
    wahr($nb->elternPasswortAn(), 'bleibt eingeschaltet');
    wahr($nb->elternPasswortStimmt('mohn'), 'das alte, kürzere Passwort gilt weiter');
    $nb->setzeElternPasswort(false);
    $nb->setzeElternPasswort(true);
    wahr($nb->elternPasswortStimmt('mohn'), 'Aus- und wieder Einschalten ohne neues Passwort prüft die Länge nicht');
});

test('Bremse: IPv6 zählt je /64, IPv4 je Adresse; eine IPv4 in IPv6-Form zählt als IPv4', function (): void {
    gleich('2001:db8:1:2::/64', Notbetreuung::bremseIp('2001:db8:1:2:a:b:c:d'));
    gleich('2001:db8:1:2::/64', Notbetreuung::bremseIp('2001:DB8:1:2::1'));
    gleich('2001:db8:1:3::/64', Notbetreuung::bremseIp('2001:db8:1:3::1'));
    gleich('192.0.2.7', Notbetreuung::bremseIp('192.0.2.7'));
    gleich('192.0.2.7', Notbetreuung::bremseIp('::ffff:192.0.2.7'));
    gleich('', Notbetreuung::bremseIp(''));
    gleich('kein-ip', Notbetreuung::bremseIp('kein-ip'));

    $nb = neueApp();
    $jetzt = time();
    // Fünf falsche Passwörter von fünf Adressen aus demselben /64: dieses /64 ist gebremst, auch für eine sechste Adresse.
    for ($i = 1; $i <= Notbetreuung::BREMSE_VERSUCHE; $i++) {
        wahr(!$nb->gebremst('eltern', '2001:db8:1:2::' . dechex($i), $jetzt), 'vor Versuch ' . $i);
        $nb->fehlversuch('eltern', '2001:db8:1:2::' . dechex($i), $jetzt);
    }
    wahr($nb->gebremst('eltern', '2001:db8:1:2:ffff:ffff:ffff:ffff', $jetzt), 'dasselbe /64');
    wahr(!$nb->gebremst('eltern', '2001:db8:1:3::1', $jetzt), 'ein anderes /64 nicht');
    // IPv4: jede Adresse für sich.
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        $nb->fehlversuch('eltern', '192.0.2.10', $jetzt);
    }
    wahr($nb->gebremst('eltern', '192.0.2.10', $jetzt));
    wahr($nb->gebremst('eltern', '::ffff:192.0.2.10', $jetzt), 'dieselbe IPv4 in IPv6-Form');
    wahr(!$nb->gebremst('eltern', '192.0.2.11', $jetzt), 'die Nachbar-Adresse nicht');
    // Löschen der Fehlversuche (richtiges Passwort) gilt für das ganze /64.
    $nb->versucheLoeschen('eltern', '2001:db8:1:2::99');
    wahr(!$nb->gebremst('eltern', '2001:db8:1:2::1', $jetzt), 'nach dem Löschen frei');
});

test('Anmeldung wird nach 5 Fehlversuchen gebremst', function (): void {
    $nb = neueApp();
    $jetzt = 1796200000;
    for ($i = 0; $i < 4; $i++) {
        $nb->fehlversuch('admin', '198.51.100.7', $jetzt + $i);
    }
    wahr(!$nb->gebremst('admin', '198.51.100.7', $jetzt + 10), 'vier Versuche gehen noch');
    $nb->fehlversuch('admin', '198.51.100.7', $jetzt + 11);
    wahr($nb->gebremst('admin', '198.51.100.7', $jetzt + 12), 'nach dem fünften ist Pause');
    wahr(!$nb->gebremst('admin', '198.51.100.8', $jetzt + 12), 'eine andere Adresse ist nicht betroffen');
    wahr(!$nb->gebremst('eltern', '198.51.100.7', $jetzt + 12), 'das Eltern-Passwort zählt für sich');
    wahr(!$nb->gebremst('admin', '198.51.100.7', $jetzt + 11 + 901), 'nach einer Viertelstunde geht es wieder');
    $nb->fehlversuch('admin', '198.51.100.7', $jetzt + 20);
    $nb->versucheLoeschen('admin', '198.51.100.7');
    wahr(!$nb->gebremst('admin', '198.51.100.7', $jetzt + 21), 'nach einer richtigen Anmeldung ist der Zähler leer');

    // Viele Adressen probieren gleichzeitig: Pause nur für diese, keine Grenze für alle zusammen.
    for ($i = 0; $i < 40; $i++) {
        $nb->fehlversuch('admin', '203.0.113.' . $i, $jetzt + 30);
    }
    wahr(!$nb->gebremst('admin', '198.51.100.99', $jetzt + 31), 'eine andere Adresse ist nicht gebremst');
});

test('Admin-Sitzung: gültig bis zum Ablauf oder zum Abmelden', function (): void {
    $nb = neueApp();
    $jetzt = 1796200000;
    $token = $nb->sitzungAnlegen($jetzt, 3600);
    wahr($nb->sitzungGueltig($token, $jetzt + 3599));
    wahr(!$nb->sitzungGueltig($token, $jetzt + 3601), 'abgelaufen');
    wahr(!$nb->sitzungGueltig('', $jetzt));
    wahr(!$nb->sitzungGueltig(str_repeat('a', 64), $jetzt), 'geratenes Geheimnis');
    $nb->sitzungBeenden($token);
    wahr(!$nb->sitzungGueltig($token, $jetzt + 1), 'abgemeldet');

    // Ein neues Admin-Passwort beendet alle Sitzungen.
    $token = $nb->sitzungAnlegen($jetzt, 3600);
    $nb->setzeAdminPasswort('ein-neues-test-passwort');
    wahr(!$nb->sitzungGueltig($token, $jetzt + 1));
});

test('Helfer: Datum, Bereich, Zahl', function (): void {
    wahr(nb_datum_gueltig('2026-12-02'));
    wahr(!nb_datum_gueltig('2026-13-02'));
    wahr(!nb_datum_gueltig('02.12.2026'));
    gleich('Mittwoch, 2. Dezember 2026', nb_datum_lang('2026-12-02'));
    gleich('02.12.2026', nb_datum_kurz('2026-12-02'));
    gleich('U3', nb_bereich_lesen('u3'));
    gleich('UE3', nb_bereich_lesen('Ü3'));
    gleich('UE3', nb_bereich_lesen(' ue3 '));
    gleich(null, nb_bereich_lesen('Ü4'));
    gleich('3', nb_zahl(3.0));
    gleich('2,5', nb_zahl(2.5));
    gleich('2,25', nb_zahl(2.25));
    gleich('09:14', nb_uhrzeit('2026-12-02 09:14:33'));
    gleich(3, nb_laenge('äöü'));
});

test('Ausgaben werden maskiert', function (): void {
    gleich('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
    gleich('O&#039;Neil &amp; Co', e("O'Neil & Co"));
    $seite = Ansicht::schlicht('<b>Titel</b>', 'Text & mehr');
    wahr(strpos($seite, '<b>Titel</b>') === false);
    wahr(strpos($seite, 'noindex') !== false, 'Suchmaschinen sind ausgesperrt');
});

test('Suchmaschinen: robots.txt sperrt alles', function (): void {
    $robots = (string) file_get_contents(nb_wurzel() . '/public/robots.txt');
    wahr(strpos($robots, 'User-agent: *') !== false);
    wahr(strpos($robots, 'Disallow: /') !== false);
});

test('Im Netz sichtbar ist nur public/, darin nur Einstieg, Aussehen, das Kalender-Skript und robots.txt', function (): void {
    $dateien = array_map('basename', glob(nb_wurzel() . '/public/*') ?: []);
    sort($dateien);
    // kalender.js ist das einzige Skript der App; es kommt vom selben Server.
    // Das Logo liegt nicht mehr hier, sondern im Ordner der Kita (APP_KITA_DIR);
    // die App gibt es unter /logo.png aus (Web::logoAusliefern).
    // Dazu kopieren.js, das kleine eigene Skript für „Kopieren“ in der Karte „Link für die Eltern“,
    // und hinweis.js für den Hinweis auf den Rundgang oben auf der Eltern-Seite.
    gleich(['app.css', 'hinweis.js', 'index.php', 'kalender.js', 'kopieren.js', 'robots.txt'], $dateien);
});
