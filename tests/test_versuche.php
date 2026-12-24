<?php
// Fehlversuche einmal am Tag aufräumen: im täglichen Lauf von
// schliessen() (auf dem Server nachts per Zeitplan über bin/schliessen.php)
// und wie bisher bei jedem neuen Fehlversuch. Grenze: VERSUCHE_STUNDEN.
// Nur erfundene Daten und IPs aus den Bereichen für Dokumentation.

declare(strict_types=1);

/** Die Arten, die Web einträgt: Leitung, Technik, Eltern-Passwort, Namens-Suche, Tages-Link, Team-Link, neues Passwort der Leitung. */
const FV_ARTEN = ['admin', 'technik', 'eltern', 'kind', Notbetreuung::LINK_ART, Notbetreuung::TEAM_ART, Notbetreuung::NEU_ART];
/** Eine feste Uhr in Sekunden (wie time()), damit die Grenze auf die Sekunde stimmt. */
const FV_NULL = 1_800_000_000;

function fvDb(Notbetreuung $nb): PDO
{
    return (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
}

/** Ein Eintrag wie von fehlversuch(), aber ohne dessen Aufräumen (um alte und junge zugleich zu haben). */
function fvEintrag(Notbetreuung $nb, string $art, string $ip, int $zeit): void
{
    fvDb($nb)->prepare('INSERT INTO versuche (art, ip, zeit) VALUES (?, ?, ?)')->execute([$art, $ip, $zeit]);
}

/** @return array<int,string> die IPs in `versuche`, sortiert */
function fvIps(Notbetreuung $nb): array
{
    $ips = array_map('strval', fvDb($nb)->query('SELECT ip FROM versuche')->fetchAll(PDO::FETCH_COLUMN));
    sort($ips);
    return $ips;
}

test('Täglicher Lauf: ein Fehlversuch älter als VERSUCHE_STUNDEN ist am nächsten Tag weg, ohne neuen Fehlversuch', function (): void {
    $nb = neueApp();
    $nb->fehlversuch('admin', '203.0.113.9', FV_NULL);
    $nb->schliessen(zeit('2027-01-15 08:00'), FV_NULL + 60);
    gleich(['203.0.113.9'], fvIps($nb), 'Am selben Tag, eine Minute alt: bleibt');
    $nb->schliessen(zeit('2027-01-16 04:10'), FV_NULL + Notbetreuung::VERSUCHE_STUNDEN * 3600 + 1);
    gleich([], fvIps($nb), 'Am nächsten Tag, älter als VERSUCHE_STUNDEN: weg');
});

test('Täglicher Lauf: genau VERSUCHE_STUNDEN alt bleibt, eine Sekunde älter ist weg', function (): void {
    $grenze = Notbetreuung::VERSUCHE_STUNDEN * 3600;
    $nb = neueApp();
    $nb->fehlversuch('admin', '203.0.113.1', FV_NULL);
    $nb->fehlversuch('admin', '203.0.113.2', FV_NULL + 1);
    $nb->schliessen(zeit('2027-01-16 04:10'), FV_NULL + 1 + $grenze);
    gleich(['203.0.113.2'], fvIps($nb), 'Eine Sekunde älter: weg; genau VERSUCHE_STUNDEN alt: bleibt');
});

test('Täglicher Lauf: alle Arten (Leitung, Technik, Eltern-Passwort, Namens-Suche, Tages-Link, Team-Link); jüngere bleiben; Web trägt genau diese Arten ein', function (): void {
    $nb = neueApp();
    $lauf = FV_NULL + 2 * 86400;
    foreach (FV_ARTEN as $i => $art) {
        $nb->fehlversuch($art, '203.0.113.' . (10 + $i), FV_NULL);
        fvEintrag($nb, $art, '2001:db8::' . (10 + $i), $lauf - 3600);
    }
    gleich(2 * count(FV_ARTEN), count(fvIps($nb)));
    $nb->schliessen(zeit('2027-01-17 04:10'), $lauf);
    gleich(['2001:db8::10', '2001:db8::11', '2001:db8::12', '2001:db8::13', '2001:db8::14', '2001:db8::15', '2001:db8::16'], fvIps($nb), 'Die alten aller Arten weg, die jungen aller Arten da');

    // Die Arten, mit denen Web fehlversuch() ruft, sind genau diese (kommt eine dazu, gehört sie hier hinein).
    // Beim Ändern des eigenen Passworts zählt bisherigesPasswortPruefen() unter der Art, die es bekommt.
    $webCode = (string) file_get_contents(nb_wurzel() . '/src/Web.php');
    preg_match_all('/->fehlversuch\(([^,$]+),/', $webCode, $m);
    preg_match_all('/->bisherigesPasswortPruefen\((\'[a-z]+\'),/', $webCode, $m2);
    $inWeb = array_unique(array_map(static function (string $art): string {
        return str_starts_with(trim($art), 'Notbetreuung::') ? constant(trim($art)) : trim($art, " '");
    }, array_merge($m[1], $m2[1])));
    sort($inWeb);
    $erwartet = FV_ARTEN;
    sort($erwartet);
    gleich($erwartet, array_values($inWeb), 'Arten in src/Web.php');
});

test('Täglicher Lauf: wer in den letzten 15 Minuten fünfmal falsch lag, ist danach weiter gebremst', function (): void {
    $nb = neueApp();
    $ip = '198.51.100.20';
    $jetzt = FV_NULL + 3 * 86400;
    fvEintrag($nb, 'eltern', '203.0.113.30', FV_NULL);
    for ($i = 0; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        $nb->fehlversuch('eltern', $ip, $jetzt - 10 * 60 + $i);
    }
    wahr($nb->gebremst('eltern', $ip, $jetzt), 'Vorher gebremst');
    $nb->schliessen(zeit('2027-01-18 04:10'), $jetzt);
    wahr($nb->gebremst('eltern', $ip, $jetzt), 'Nach dem täglichen Lauf weiter gebremst');
    gleich(Notbetreuung::BREMSE_VERSUCHE, count(fvIps($nb)), 'Nur der alte Eintrag ist weg');
    wahr(!$nb->gebremst('eltern', '203.0.113.30', $jetzt), 'Die andere IP ist nicht gebremst');
});

test('Täglicher Lauf: höchstens einmal am Tag; ein neuer Fehlversuch löscht weiter sofort die alten', function (): void {
    $nb = neueApp();
    $grenze = Notbetreuung::VERSUCHE_STUNDEN * 3600;
    $nb->schliessen(zeit('2027-01-15 04:10'), FV_NULL);
    // Danach kommt ein Eintrag dazu, der am selben Tag zu alt wird: der zweite Aufruf am selben Tag löscht ihn nicht.
    fvEintrag($nb, 'admin', '203.0.113.40', FV_NULL - $grenze - 1);
    $nb->schliessen(zeit('2027-01-15 18:30'), FV_NULL + 3600);
    gleich(['203.0.113.40'], fvIps($nb), 'Zweiter Aufruf am selben Tag: löscht nichts');
    gleich('2027-01-15', $nb->einstellung('ip_geleert_am'), 'Derselbe Merker wie das Leeren der IP');
    // Ein neuer Fehlversuch am selben Tag löscht ihn sofort, wie bisher.
    $nb->fehlversuch('technik', '198.51.100.41', FV_NULL + 7200);
    gleich(['198.51.100.41'], fvIps($nb), 'Neuer Fehlversuch: der alte ist sofort weg');
    // Am nächsten Tag läuft es wieder.
    fvEintrag($nb, 'kind', '203.0.113.42', FV_NULL - $grenze);
    $nb->schliessen(zeit('2027-01-16 04:10'), FV_NULL + 86400);
    gleich(['198.51.100.41'], fvIps($nb), 'Am nächsten Tag wieder');
});

test('Täglicher Lauf: nimmt die Uhr der Fehlversuche (time()), nicht die vorgegebene Uhr der App', function (): void {
    // Lokal lässt sich die Uhr der App vorgeben (NB_TEST_ZEIT); Web trägt Fehlversuche aber mit time() ein.
    $grenze = Notbetreuung::VERSUCHE_STUNDEN * 3600;
    foreach (['2099-06-01 04:10' => 'App-Uhr weit vorn', '2001-06-01 04:10' => 'App-Uhr weit zurück'] as $appZeit => $was) {
        $nb = neueApp();
        $jetzt = time();
        fvEintrag($nb, 'admin', '203.0.113.50', $jetzt - $grenze - 3600);
        fvEintrag($nb, 'admin', '198.51.100.50', $jetzt);
        $nb->schliessen(zeit($appZeit));
        gleich(['198.51.100.50'], fvIps($nb), $was . ': der frische bleibt, der alte geht');
    }
});

test('bin/schliessen.php: räumt einen alten Fehlversuch auf (Wegwerf-Datenbank); die Ausgabe hat keine IP und keinen Namen', function (): void {
    $ordner = sys_get_temp_dir() . '/nb-versuche-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    try {
        $nb = new Notbetreuung(nb_db_oeffnen($ordner . '/app.sqlite'));
        beispielKinder($nb, 2, 2, 2);
        $jetzt = time();
        fvEintrag($nb, 'eltern', '203.0.113.60', $jetzt - 2 * 86400);
        fvEintrag($nb, 'kind', '2001:db8::60', $jetzt - 2 * 86400);
        fvEintrag($nb, 'admin', '198.51.100.60', $jetzt - 60);
        $nb = null;

        $rohre = [];
        $umgebung = ['APP_DATA_DIR' => $ordner, 'APP_ENV_FILE' => $ordner . '/env', 'APP_NAME' => 'beispiel-app'];
        $lauf = proc_open([PHP_BINARY, nb_wurzel() . '/bin/schliessen.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre, $ordner, $umgebung);
        wahr(is_resource($lauf), 'Prozess startet');
        $aus = (string) stream_get_contents($rohre[1]);
        $fehler = (string) stream_get_contents($rohre[2]);
        fclose($rohre[1]);
        fclose($rohre[2]);
        gleich(0, proc_close($lauf), 'Läuft ohne Fehler: ' . $fehler);
        gleich('', trim($fehler), 'Keine Fehlerausgabe');

        $db = new PDO('sqlite:' . $ordner . '/app.sqlite');
        gleich(['198.51.100.60'], array_map('strval', $db->query('SELECT ip FROM versuche')->fetchAll(PDO::FETCH_COLUMN)), 'Die alten sind weg, der frische bleibt');
        $db = null;

        wahr(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}: \d+ Tag\(e\) geschlossen und gezählt\.$/', trim($aus)) === 1, 'Ausgabe: nur Zeit und Zahl: ' . $aus);
        foreach (['203.0.113', '198.51.100', '2001:db8', 'E01', 'I01', 'F01'] as $nicht) {
            wahr(strpos($aus, $nicht) === false, 'Keine IP, kein Name: ' . $nicht);
        }
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        rmdir($ordner);
    }
});
