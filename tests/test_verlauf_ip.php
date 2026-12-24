<?php
// IP-Adresse im Verlauf.
//
// - Jeder Schritt der Eltern merkt sich die IP: Platz abgeben, nehmen, weitergeben
//   (beide Kinder), Zurücknehmen, Anmelden und Abmelden für freie Plätze, Kommentar.
// - Schritte der Leitung (und Einträge der App selbst) bekommen keine IP.
// - Nur die Leitung sieht sie, im Verlauf (und bei Anmeldungen und Kommentaren).
// - Kein Hinweis, wenn von einer IP Schritte für mehrere Kinder kamen;
//   hinter dem Eintrag steht nur die IP.
// - Nach Notbetreuung::IP_TAGE (14, eine eigene Zahl) Tagen wird die IP geleert, der Eintrag bleibt;
//   sie steht danach auch nicht mehr lesbar in der Datei.
// - Datenbank: Stand 4 ergänzt nur Spalten; ältere Stände arbeiten mit der Datei weiter.
// - Eltern und Technik sehen nie eine IP, auf der Eltern-Seite steht auch kein Satz darüber; in der
//   Datensicherung der Technik steht keine IP.
//
// Nur erfundene Namen (Eulen, Igel, Füchse) und nur IPs aus den Bereichen für
// Dokumentation (192.0.2.x, 198.51.100.x, 203.0.113.x, 2001:db8::/32).

declare(strict_types=1);

const IP_A = '203.0.113.7';
const IP_B = '198.51.100.4';
const IP_C = '192.0.2.9';
const IP_V6 = '2001:db8:85a3::8a2e:370:7334';
const IP_TECHNIK_PASSWORT = 'erfunden-technik-verlauf';

/** Der neueste, nicht zurückgenommene Schritt eines Kindes. */
function ipLetzter(Notbetreuung $nb, int $tagId, int $kindId): int
{
    foreach ($nb->verlauf($tagId) as $eintrag) {
        if ((int) $eintrag['kind_id'] === $kindId && (int) $eintrag['zurueck'] === 0) {
            return (int) $eintrag['id'];
        }
    }
    throw new Fehlschlag('Kein Schritt im Verlauf für Kind ' . $kindId);
}

function ipDb(Notbetreuung $nb): PDO
{
    return (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
}

function ipCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        // Nur einzeln gestartet (php tests/run.php verlauf_ip): die Klasse holen, ohne die Tests der Seiten mitzunehmen.
        $anzahl = count($GLOBALS['nb_tests']);
        require_once __DIR__ . '/test_seiten.php';
        array_splice($GLOBALS['nb_tests'], $anzahl);
    }
    return seitenCgi();
}

/** Seite „Tag“ der Leitung. */
function ipTagSeite(Notbetreuung $nb, string $datum, DateTimeImmutable $jetzt): string
{
    return (new Ansicht($nb, $jetzt, str_repeat('a', 64)))->adminTag($datum, $jetzt->format('Y-m-d'), null);
}

/** @return array<int,string> die Einträge (<li>) des Verlaufs der Leitung */
function ipVerlaufZeilen(string $html): array
{
    $start = strpos($html, '<h2>Verlauf</h2>');
    if ($start === false) {
        throw new Fehlschlag('Kein Verlauf auf der Seite');
    }
    $ende = strpos($html, '<h2>Kommentare</h2>', $start);
    $teil = substr($html, $start, ($ende === false ? strlen($html) : $ende) - $start);
    preg_match_all('/<li[ >].*?<\/li>/s', $teil, $m);
    return $m[0];
}

/** Ein Ü3-Tag am $datum mit 20 Füchsen und 10 Plätzen. @return array{0:int,1:array<int,int>,2:array<int,int>} Tag, sichere, ohne */
function ipTag(Notbetreuung $nb, string $datum, string $uhr = '07:30'): array
{
    $tag = $nb->ausloesen($datum, 'UE3', 10, zeit($datum . ' ' . $uhr));
    return [$tag, mitPlatz($nb, $tag, 'sicher'), mitPlatz($nb, $tag, 'ohne')];
}

// ------------------------------------------------------------- Speichern

test('Jeder Schritt der Eltern speichert die IP; derselbe Schritt der Leitung hat keine', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    [$tag, $sicher, $ohne] = ipTag($nb, '2026-12-02');
    $t = static fn (string $uhr): DateTimeImmutable => zeit('2026-12-02 ' . $uhr);

    // Eltern
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', $t('07:40'), IP_A);
    $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', $t('07:41'), IP_A);
    $nb->weitergeben($tag, $sicher[1], $ohne[1], 'eltern', $t('07:42'), IP_B);
    $nb->schritt($tag, $sicher[2], 'abgabe', 'eltern', $t('07:43'), IP_C);
    $nb->zurueck(ipLetzter($nb, $tag, $sicher[2]), 'eltern', [$sicher[2]], $t('07:44'), IP_B);
    $kommentar = $nb->kommentarAnlegen('2026-12-02', 'Eltern von F01', 'Wir kommen später.', $t('07:45'), IP_A);

    // Leitung: auch wenn eine IP mitkäme, bleibt sie leer
    $nb->schritt($tag, $sicher[3], 'abgabe', 'leitung', $t('08:00'), IP_C);
    $nb->schritt($tag, $ohne[2], 'notplatz', 'leitung', $t('08:01'), IP_C);
    $nb->weitergeben($tag, $sicher[4], $ohne[3], 'leitung', $t('08:02'), IP_C);
    $nb->schritt($tag, $sicher[5], 'streichen', 'leitung', $t('08:03'), IP_C);
    $nb->zurueck(ipLetzter($nb, $tag, $sicher[0]), 'leitung', [], $t('08:04'), IP_C);

    $erwartet = [];
    foreach ($nb->verlauf($tag) as $e) {
        $erwartet[(int) $e['kind_id'] . ':' . $e['aktion']] = [$e['wer'], $e['ip'], $e['zurueck_ip']];
    }
    gleich(['eltern', IP_A, null], $erwartet[$sicher[0] . ':abgabe'], 'Platz abgegeben (Eltern); von der Leitung zurückgenommen: keine IP dafür');
    gleich(['eltern', IP_A, null], $erwartet[$ohne[0] . ':notplatz'], 'Platz genommen (Eltern)');
    gleich(['eltern', IP_B, null], $erwartet[$sicher[1] . ':weitergabe'], 'Weitergeben: das abgebende Kind');
    gleich(['eltern', IP_B, null], $erwartet[$ohne[1] . ':erhalten'], 'Weitergeben: das andere Kind');
    gleich(['eltern', IP_C, IP_B], $erwartet[$sicher[2] . ':abgabe'], 'Zurücknehmen durch Eltern hat eine eigene IP');
    gleich(['leitung', null, null], $erwartet[$sicher[3] . ':abgabe']);
    gleich(['leitung', null, null], $erwartet[$ohne[2] . ':notplatz']);
    gleich(['leitung', null, null], $erwartet[$sicher[4] . ':weitergabe']);
    gleich(['leitung', null, null], $erwartet[$ohne[3] . ':erhalten']);
    gleich(['leitung', null, null], $erwartet[$sicher[5] . ':streichen']);
    gleich(IP_A, $nb->kommentare('2026-12-02')[0]['ip'], 'Kommentar der Eltern');
    gleich($kommentar, (int) $nb->kommentare('2026-12-02')[0]['id']);
    $nb->kommentarAnlegen('2026-12-02', 'Leitung', 'Bis morgen.', $t('08:05'));
    gleich(null, $nb->kommentare('2026-12-02')[1]['ip'], 'Kommentar der Leitung ohne IP');

    // Die Seite der Leitung: hinter jedem Schritt der Eltern die IP, bei der Leitung keine
    $zeilen = ipVerlaufZeilen(ipTagSeite($nb, '2026-12-02', $t('09:00')));
    gleich(8, count($zeilen), 'Acht Einträge (Weitergeben je als einer)');
    $mitIp = 0;
    foreach ($zeilen as $zeile) {
        if (strpos($zeile, '· Eltern</span>') !== false) {
            $mitIp++;
            wahr(preg_match('/· Eltern<\/span><\/span> <span class="ip">· IP (203\.0\.113\.7|198\.51\.100\.4|192\.0\.2\.9)<\/span>/', $zeile) === 1, 'IP hinter dem Eintrag: ' . strip_tags($zeile));
        } else {
            enthaeltNichtIp('class="ip"', $zeile, 'Leitung ohne IP: ' . strip_tags($zeile));
        }
    }
    gleich(4, $mitIp, 'Vier Einträge der Eltern');
    $html = ipTagSeite($nb, '2026-12-02', $t('09:00'));
    enthaeltIp('zurückgenommen (Eltern, 07:44)</span> <span class="ip">· IP 198.51.100.4</span>', $html, 'Zurücknehmen der Eltern mit IP');
    enthaeltIp('zurückgenommen (Leitung, 08:04)</span></li>', $html, 'Zurücknehmen der Leitung ohne IP');
    enthaeltIp('Eltern von F01 <span class="zeit">07:45</span> <span class="ip">· IP 203.0.113.7</span></p>', $html, 'Kommentar der Eltern mit IP');
    enthaeltIp('Leitung <span class="zeit">08:05</span></p>', $html, 'Kommentar der Leitung ohne IP');
});

test('Anmelden und Abmelden für freie Plätze speichern die IP; die Leitung sieht sie bei der Vergabe im Verlauf', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 8, 8, 4);
    $nb->setzeVergabe('losen', 60);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:00'));
    $ohne = mitPlatz($nb, $tag, 'ohne');
    $nb->anmelden($tag, $ohne[0], zeit('2026-12-02 07:10'), IP_A);
    $nb->anmelden($tag, $ohne[1], zeit('2026-12-02 07:11'), IP_B);
    $nb->abmelden($tag, $ohne[1], zeit('2026-12-02 07:20'), IP_C);
    $nb->anmelden($tag, $ohne[2], zeit('2026-12-02 07:12'));
    $je = [];
    foreach ($nb->anmeldungen($tag) as $a) {
        $je[(int) $a['kind_id']] = [$a['status'], $a['ip'], $a['zurueck_ip']];
    }
    gleich(['angemeldet', IP_A, null], $je[$ohne[0]]);
    gleich(['zurueck', IP_B, IP_C], $je[$ohne[1]], 'Abmelden mit eigener IP');
    gleich(['angemeldet', null, null], $je[$ohne[2]], 'Ohne Angabe: keine IP');

    $html = ipTagSeite($nb, '2026-12-02', zeit('2026-12-02 07:30'));
    enthaeltIp('angemeldet</span> <span class="ip">· IP 203.0.113.7</span>', $html, 'Anmelden mit IP');
    enthaeltIp('Anmeldung zurückgenommen <span class="leise">(07:20)</span></span> <span class="ip">· IP 198.51.100.4</span> <span class="leise">· zurückgenommen</span> <span class="ip">· IP 192.0.2.9</span>', $html, 'Abmelden mit IP');

    // Wieder angemeldet: die neue IP gilt, die des Abmeldens fällt weg (der Stand ist ein neuer)
    $nb->anmelden($tag, $ohne[1], zeit('2026-12-02 07:25'), IP_A);
    $a = array_values(array_filter($nb->anmeldungen($tag), static fn (array $a): bool => (int) $a['kind_id'] === $ohne[1]))[0];
    gleich(['angemeldet', IP_A, null], [$a['status'], $a['ip'], $a['zurueck_ip']]);

    // Die Vergabe (die App selbst) schreibt keine IP
    $nb->jetztVergeben($tag, zeit('2026-12-02 07:40'));
    foreach ($nb->verlauf($tag) as $e) {
        gleich('vergabe', $e['aktion']);
        gleich(null, $e['ip'], 'Einträge der Vergabe ohne IP');
    }
    $html = ipTagSeite($nb, '2026-12-02', zeit('2026-12-02 07:45'));
    enthaeltIp('angemeldet 07:10</span> <span class="ip">· IP 203.0.113.7</span> · ', $html, 'In der Reihenfolge der Vergabe mit IP');
});

function enthaeltIp(string $nadel, string $text, string $was = ''): void
{
    if (strpos($text, $nadel) === false) {
        throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'erwartet ' . zeige($nadel));
    }
}

function enthaeltNichtIp(string $nadel, string $text, string $was = ''): void
{
    if (strpos($text, $nadel) !== false) {
        throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'unerwartet ' . zeige($nadel));
    }
}

test('Nur eine gültige IP wird gespeichert: ungültige und überlange nicht; IPv6 wird gespeichert und gezeigt', function (): void {
    gleich(null, nb_ip(null));
    gleich(null, nb_ip(''));
    gleich(null, nb_ip('kein-ip'));
    gleich(null, nb_ip('203.0.113.256'));
    gleich(null, nb_ip(' 203.0.113.7'));
    gleich(null, nb_ip('203.0.113.7, 198.51.100.4'));
    gleich(null, nb_ip('<b>203.0.113.7</b>'));
    gleich(null, nb_ip(str_repeat('1', 46)));
    gleich(null, nb_ip('2001:db8::1' . str_repeat(' ', 40)));
    gleich('203.0.113.7', nb_ip('203.0.113.7'));
    gleich('2001:db8::1', nb_ip('2001:0db8:0000:0000:0000:0000:0000:0001'), 'IPv6 in der kurzen Schreibweise');
    gleich(IP_V6, nb_ip(IP_V6));
    gleich('::ffff:192.0.2.1', nb_ip('::ffff:192.0.2.1'));

    $nb = neueApp();
    beispielKinder($nb);
    [$tag, $sicher] = ipTag($nb, '2026-12-02');
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', zeit('2026-12-02 07:40'), str_repeat('9', 300));
    $nb->schritt($tag, $sicher[1], 'abgabe', 'eltern', zeit('2026-12-02 07:41'), '<script>');
    $nb->schritt($tag, $sicher[2], 'abgabe', 'eltern', zeit('2026-12-02 07:42'), IP_V6);
    $ips = [];
    foreach ($nb->verlauf($tag) as $e) {
        $ips[(int) $e['kind_id']] = $e['ip'];
    }
    gleich([$sicher[0] => null, $sicher[1] => null, $sicher[2] => IP_V6], [$sicher[0] => $ips[$sicher[0]], $sicher[1] => $ips[$sicher[1]], $sicher[2] => $ips[$sicher[2]]]);
    $html = ipTagSeite($nb, '2026-12-02', zeit('2026-12-02 08:00'));
    enthaeltIp('<span class="ip">· IP ' . IP_V6 . '</span>', $html, 'IPv6 steht da');
    gleich(1, substr_count($html, 'class="ip"'), 'Nur die gültige IP steht da');
    enthaeltNichtIp('<script>', $html);
});

test('app.css: die IP ist klein und grau, lange IPv6 brechen um; keine Gestaltung mehr für einen Hinweis', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__) . '/public/app.css');
    wahr(preg_match('/\.ip \{([^}]*)\}/', $css, $ip) === 1, 'Regel für .ip');
    wahr(strpos($ip[1], 'var(--leise)') !== false && strpos($ip[1], 'font-size: 0.85em') !== false, 'klein und grau');
    wahr(strpos($ip[1], 'overflow-wrap: anywhere') !== false, 'bricht um');
    enthaeltNichtIp('ip-hinweis', $css, 'Keine Regel mehr für den Hinweis');
    enthaeltNichtIp('Hinweis', (string) preg_replace('/^(?!.*IP hinter Schritten).*$/m', '', $css), 'Der Kommentar zur IP nennt keinen Hinweis');
});

// ------------------------------------------------------ Kein Hinweis

/**
 * Viele Schritte von einer IP an einem Tag: vier Kinder in Ü3 (abgeben,
 * zurücknehmen, nehmen, weitergeben), zwei in U3 (anmelden, abmelden), ein
 * Kommentar. Früher stand dann ein Hinweis dabei.
 *
 * @return array{0:int,1:int} Ü3-Tag, U3-Tag
 */
function ipVieleKinder(Notbetreuung $nb, string $datum, string $ip): array
{
    $nb->setzeVergabe('sofort', 60); // Ü3: einen frei gewordenen Platz gleich nehmen
    [$tag, $sicher, $ohne] = ipTag($nb, $datum);
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', zeit($datum . ' 07:40'), $ip);
    $nb->schritt($tag, $sicher[1], 'abgabe', 'eltern', zeit($datum . ' 07:41'), $ip);
    $nb->zurueck(ipLetzter($nb, $tag, $sicher[1]), 'eltern', [$sicher[1]], zeit($datum . ' 07:42'), $ip);
    $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit($datum . ' 07:43'), $ip);
    $nb->weitergeben($tag, $sicher[2], $ohne[1], 'eltern', zeit($datum . ' 07:44'), $ip);
    $nb->setzeVergabe('losen', 60); // U3: für freie Plätze anmelden
    $u3 = $nb->ausloesen($datum, 'U3', 12, zeit($datum . ' 07:00'));
    $frei = mitPlatz($nb, $u3, 'ohne');
    $nb->anmelden($u3, $frei[0], zeit($datum . ' 07:45'), $ip);
    $nb->anmelden($u3, $frei[1], zeit($datum . ' 07:46'), $ip);
    $nb->abmelden($u3, $frei[1], zeit($datum . ' 07:47'), $ip);
    $nb->kommentarAnlegen($datum, 'Eltern von F01', 'Wir kommen später.', zeit($datum . ' 07:48'), $ip);
    return [$tag, $u3];
}

/** Kein Wort, keine Klasse, keine Zahl eines Hinweises auf mehrere Kinder je IP. */
function keinIpHinweis(string $text, string $was): void
{
    foreach (['ip-hinweis', 'Von dieser IP', 'von dieser IP', 'Schritte für', 'Anhaltspunkt', 'Kinder.</span>'] as $nadel) {
        enthaeltNichtIp($nadel, $text, $was);
    }
}

test('Kein Hinweis: auch bei sieben Kindern von einer IP an einem Tag steht im Verlauf der Leitung nur die IP', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 8, 8, 20);
    [$tag, $u3] = ipVieleKinder($nb, '2026-12-02', IP_A);
    $kinder = [];
    foreach ([$tag, $u3] as $t) {
        foreach ($nb->verlauf($t) as $e) {
            $kinder[(int) $e['kind_id']] = true;
        }
        foreach ($nb->anmeldungen($t) as $a) {
            $kinder[(int) $a['kind_id']] = true;
        }
    }
    wahr(count($kinder) >= 7, 'Schritte für mindestens sieben Kinder von einer IP (' . count($kinder) . ')');
    wahr(!method_exists($nb, 'ipHaeufung'), 'Kein Zählen je IP mehr');
    wahr(!defined(Notbetreuung::class . '::IP_HINWEIS_KINDER'), 'Keine Grenze für einen Hinweis mehr');

    foreach (['heute' => zeit('2026-12-02 09:00'), 'am nächsten Tag' => zeit('2026-12-03 09:00')] as $wann => $jetzt) {
        $html = ipTagSeite($nb, '2026-12-02', $jetzt);
        keinIpHinweis($html, 'Seite „Tag“ ' . $wann);
        // Die IP steht weiter an jedem Schritt der Eltern, und hinter ihr nichts mehr.
        enthaeltIp('Platz abgegeben <span class="leise">· Eltern</span></span> <span class="ip">· IP 203.0.113.7</span> <span class="leise">zurückgenommen (Eltern, 07:42)</span> <span class="ip">· IP 203.0.113.7</span></li>', $html, 'Abgeben und Zurücknehmen ' . $wann);
        $zeilen = ipVerlaufZeilen($html);
        $mitIp = 0;
        foreach ($zeilen as $zeile) {
            if (strpos($zeile, '· Eltern</span>') !== false) {
                $mitIp++;
                wahr(preg_match('/· Eltern<\/span><\/span> <span class="ip">· IP 203\.0\.113\.7<\/span>(<\/li>| <span class="leise">zurückgenommen|\s*<form)/', $zeile) === 1, 'Nur die IP hinter dem Eintrag: ' . strip_tags($zeile));
            }
        }
        gleich(4, $mitIp, 'Die vier Schritte der Eltern in Ü3 stehen mit IP da (das Weitergeben ist ein Eintrag)');
        enthaeltIp('Eltern von F01 <span class="zeit">07:48</span> <span class="ip">· IP 203.0.113.7</span></p>', $html, 'Kommentar mit IP');
        enthaeltIp('Anmeldung zurückgenommen <span class="leise">(07:47)</span></span> <span class="ip">· IP 203.0.113.7</span> <span class="leise">· zurückgenommen</span> <span class="ip">· IP 203.0.113.7</span></li>', $html, 'Abmelden mit IP, sonst nichts');
    }
});

test('Hilfe der Karte „Verlauf“: kein Satz über einen Hinweis, die Adresse verschwindet nach IP_TAGE Tagen (14)', function (): void {
    $texte = (new Ansicht(neueApp(), zeit('2026-12-02 09:00'), str_repeat('a', 64)))->hilfeTexte();
    $text = implode(' ', $texte['verlauf'][1]);
    foreach (['Hinweis', 'Anhaltspunkt', 'oder mehr Kinder', '30 Tage'] as $nadel) {
        enthaeltNichtIp($nadel, $text, 'Hilfe „Verlauf“');
    }
    enthaeltIp('Adresse ihres Internet-Anschlusses: in einem WLAN für alle Geräte gleich, im Mobilfunk wechselnd.', $text, 'Was die Adresse ist');
    enthaeltIp('Nach ' . Notbetreuung::IP_TAGE . ' Tagen verschwindet die Adresse von selbst', $text, 'Die Frist aus IP_TAGE');
    enthaeltNichtIp('7 Tage', $text, 'Hilfe „Verlauf“: keine 7 Tage mehr');
    enthaeltNichtIp('2 Tage', $text, 'Hilfe „Verlauf“: keine 2 Tage mehr');
    // Der Schritt bleibt, bis der Tag zum Stichtag gelöscht wird; nur die Adresse geht nach IP_TAGE Tagen.
    enthaeltIp('der Schritt bleibt stehen, bis der Tag gelöscht wird', $text, 'Der Schritt bleibt bis zum Löschen des Tages');
    enthaeltNichtIp('mit dem ganzen Tag auch der Schritt', $text, 'Nicht mehr wahr');
    enthaeltIp('die Eltern sehen ihn nicht', $text);
});

// ------------------------------------------------------------------ Leeren

/** @return array<string,array<int,array<string,mixed>>> die Tabellen mit IP, Zeile für Zeile, so wie sie in der Datenbank stehen */
function ipTabellen(PDO $db): array
{
    $alles = [];
    foreach (['verlauf', 'anmeldungen', 'kommentare'] as $tabelle) {
        $alles[$tabelle] = $db->query('SELECT * FROM ' . $tabelle . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $alles;
}

/** Alle Spalten, in denen eine IP steht. */
const IP_SPALTEN = ['verlauf' => ['ip', 'zurueck_ip'], 'anmeldungen' => ['ip', 'zurueck_ip'], 'kommentare' => ['ip']];

/** Das Datum $tage Tage vor dem 02.12.2026 (die Tests rechnen mit IP_TAGE statt mit einer festen Zahl). */
function ipVor(int $tage): string
{
    return zeit('2026-12-02 08:00')->modify('-' . $tage . ' days')->format('Y-m-d');
}

test('Leeren: ein Schritt von vor IP_TAGE + 1 Tagen hat keine IP mehr (in der Datenbank selbst), der Eintrag sonst unverändert; einer von vor 1 Tag behält sie', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 8, 8, 20);
    $db = ipDb($nb);
    // IP_TAGE + 1 Tage vor dem 02.12.2026 08:00 (bei 14: 17.11.); 1 Tag: 01.12. Jede Tabelle, jede Spalte mit IP.
    $altDatum = ipVor(Notbetreuung::IP_TAGE + 1);
    ipVieleKinder($nb, $altDatum, IP_A);
    ipVieleKinder($nb, '2026-12-01', IP_B);
    $vorher = ipTabellen($db);
    $geleert = $nb->ipLeeren(zeit('2026-12-02 08:00'));
    $nachher = ipTabellen($db);
    $alt = [];
    $neu = [];
    foreach (IP_SPALTEN as $tabelle => $spalten) {
        gleich(count($vorher[$tabelle]), count($nachher[$tabelle]), $tabelle . ': gleich viele Einträge vorher und nachher');
        foreach ($vorher[$tabelle] as $i => $zeile) {
            $danach = $nachher[$tabelle][$i];
            $tag = substr((string) $zeile['zeit'], 0, 10);
            if ($tag === $altDatum) {
                foreach ($spalten as $spalte) {
                    if ($zeile[$spalte] !== null) {
                        gleich(IP_A, $zeile[$spalte]);
                        $alt[$tabelle . '.' . $spalte] = true;
                    }
                    gleich(null, $danach[$spalte], $tabelle . '.' . $spalte . ' von vor IP_TAGE + 1 Tagen ist leer');
                    $zeile[$spalte] = null;
                }
                gleich($zeile, $danach, $tabelle . ': der alte Eintrag ist sonst unverändert');
            } else {
                gleich('2026-12-01', $tag);
                foreach ($spalten as $spalte) {
                    if ($zeile[$spalte] !== null) {
                        $neu[$tabelle . '.' . $spalte] = true;
                    }
                }
                gleich($zeile, $danach, $tabelle . ': der Eintrag vom 01.12. (vor 1 Tag) behält seine IP');
            }
        }
    }
    $alle = ['verlauf.ip', 'verlauf.zurueck_ip', 'anmeldungen.ip', 'anmeldungen.zurueck_ip', 'kommentare.ip'];
    gleich($alle, array_keys($alt), 'Jede Spalte mit IP geprüft (vor IP_TAGE + 1 Tagen)');
    gleich($alle, array_keys($neu), 'Jede Spalte mit IP geprüft (vor 1 Tag)');
    gleich(10, $geleert, 'Zehn alte Angaben: fünf Schritte, ein Zurücknehmen, zwei Anmeldungen, ein Abmelden, ein Kommentar');
    gleich(0, $nb->ipLeeren(zeit('2026-12-02 08:00')), 'Ein zweiter Lauf ändert nichts');

    // Die Anzeige der Leitung: am alten Tag keine IP mehr, am 01.12. schon
    enthaeltNichtIp('class="ip"', ipTagSeite($nb, $altDatum, zeit('2026-12-02 08:00')), 'Anzeige des alten Tages');
    enthaeltIp('<span class="ip">· IP ' . IP_B . '</span>', ipTagSeite($nb, '2026-12-01', zeit('2026-12-02 08:00')), 'Anzeige vom 01.12.');
    gleich(14, Notbetreuung::IP_TAGE, 'Die IP-Frist: 14 Tage, eine eigene Zahl');
});

test('Leeren: die Grenze sind genau IP_TAGE Tage (14), gerechnet ab der Zeit des Schritts', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $datum = ipVor(Notbetreuung::IP_TAGE);
    [$tag, $sicher] = ipTag($nb, $datum, '07:00');
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', zeit($datum . ' 07:40'), IP_A);
    $nb->ipLeeren(zeit('2026-12-02 07:40'));
    gleich(IP_A, $nb->verlauf($tag)[0]['ip'], 'Genau IP_TAGE Tage alt: bleibt noch');
    $nb->ipLeeren(zeit('2026-12-02 07:41'));
    gleich(null, $nb->verlauf($tag)[0]['ip'], 'Eine Minute älter als IP_TAGE Tage: weg');
});

test('Leeren: die IP steht danach auch nicht mehr lesbar in der Datei der Datenbank', function (): void {
    $ordner = sys_get_temp_dir() . '/nb-ip-datei-' . bin2hex(random_bytes(6)); // Wegwerf-Ordner nur für diesen Test
    mkdir($ordner, 0700);
    $datei = $ordner . '/app.sqlite';
    $nb = new Notbetreuung(nb_db_oeffnen($datei));
    beispielKinder($nb, 20, 20, 40);
    // Viele Schritte mit je eigener IP an zwei alten Tagen und einem jungen, dazu Anmeldungen und Kommentare.
    $alt = [];
    $jung = [];
    // Je Tag eigene, gleich lange IPs: keine ist der Anfang einer anderen.
    $bereiche = [ipVor(Notbetreuung::IP_TAGE + 2) => ['198.51.100.1', '2001:db8:a::1', '192.0.2.11'], ipVor(Notbetreuung::IP_TAGE + 1) => ['203.0.113.1', '2001:db8:b::1', '192.0.2.12'],
        '2026-12-01' => ['198.51.100.2', '2001:db8:c::1', '192.0.2.13']];
    foreach ($bereiche as $datum => [$v4, $v6, $kommentar]) {
        $nb->setzeVergabe('losen', 60);
        $tag = $nb->ausloesen($datum, 'UE3', 20, zeit($datum . ' 07:30'));
        foreach (mitPlatz($nb, $tag, 'sicher') as $i => $kind) {
            $ip = $v4 . sprintf('%02d', $i);
            $nb->schritt($tag, $kind, 'abgabe', 'eltern', zeit($datum . ' 07:40'), $ip);
            $datum === '2026-12-01' ? $jung[] = $ip : $alt[] = $ip;
        }
        $u3 = $nb->ausloesen($datum, 'U3', 12, zeit($datum . ' 07:00'));
        foreach (array_slice(mitPlatz($nb, $u3, 'ohne'), 0, 3) as $i => $kind) {
            $ip = $v6 . sprintf('%03d', $i);
            $nb->anmelden($u3, $kind, zeit($datum . ' 07:41'), $ip);
            $datum === '2026-12-01' ? $jung[] = $ip : $alt[] = $ip;
        }
        $nb->kommentarAnlegen($datum, 'Eltern von F01', 'Danke.', zeit($datum . ' 07:42'), $kommentar);
        $datum === '2026-12-01' ? $jung[] = $kommentar : $alt[] = $kommentar;
    }
    wahr(count($alt) >= 20 && count(array_unique(array_merge($alt, $jung))) === count($alt) + count($jung), 'Viele verschiedene IPs');
    $nb = null;
    $lesbar = static function (array $ips) use ($datei): array {
        $roh = (string) file_get_contents($datei);
        return array_values(array_filter($ips, static fn (string $ip): bool => strpos($roh, $ip) !== false));
    };
    gleich($alt, $lesbar($alt), 'Vorher stehen die IPs lesbar in der Datei (die Prüfung findet sie)');
    $nb = new Notbetreuung(nb_db_oeffnen($datei));
    wahr($nb->ipLeeren(zeit('2026-12-02 08:00')) === count($alt), 'Die alten IPs sind geleert');
    $nb = null;
    gleich([], $lesbar($alt), 'Keine geleerte IP steht noch lesbar in der Datei');
    gleich($jung, $lesbar($jung), 'Die jungen IPs bleiben');
    gleich([$datei], glob($datei . '*'), 'Keine Begleit-Datei (-journal, -wal) bleibt liegen');
    unlink($datei); // nur der eigene Wegwerf-Ordner dieses Tests
    rmdir($ordner);
});

test('Leeren läuft mit dem Schließen, einmal am Tag', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $db = ipDb($nb);
    // Ein Tag im Voraus (er wird nicht geschlossen und nicht gelöscht); der Schritt ist vom 29.11.
    [$tag, $sicher] = ipTag($nb, '2027-01-15');
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', zeit('2026-11-29 07:40'), IP_A);
    $tage = Notbetreuung::IP_TAGE;
    $nb->schliessen(zeit('2026-11-29 08:00'));
    gleich(IP_A, $nb->verlauf($tag)[0]['ip'], 'Jung: bleibt');
    $bisher = zeit('2026-11-29 06:00')->modify('+' . $tage . ' days');
    $nb->schliessen($bisher);
    gleich(IP_A, $nb->verlauf($tag)[0]['ip'], 'Am Tag IP_TAGE (noch nicht ganz IP_TAGE Tage): bleibt');
    $danach = zeit('2026-11-29 06:00')->modify('+' . ($tage + 1) . ' days');
    $nb->schliessen($danach);
    gleich(null, $nb->verlauf($tag)[0]['ip'], 'Das Schließen am Tag danach (über IP_TAGE Tage) leert sie');
    gleich($danach->format('Y-m-d'), $nb->einstellung('ip_geleert_am'));
    // Noch einmal am selben Tag: kein zweiter Lauf (nur eine kleine Abfrage)
    $db->exec("UPDATE verlauf SET ip = '" . IP_B . "'");
    $nb->schliessen($danach->setTime(18, 30));
    gleich(IP_B, $nb->verlauf($tag)[0]['ip'], 'Am selben Tag läuft es nicht noch einmal');
    $nb->schliessen($danach->modify('+1 day'));
    gleich(null, $nb->verlauf($tag)[0]['ip'], 'Am nächsten Tag wieder');
});

// --------------------------------------------------- Datensicherung

test('Datensicherung: keine IP in der Kopie, auch keine frische; die Einträge sonst gleich; die App behält ihre IPs', function (): void {
    $ordner = sys_get_temp_dir() . '/nb-ip-sicherung-' . bin2hex(random_bytes(6)); // Wegwerf-Ordner nur für diesen Test
    mkdir($ordner, 0700);
    $datei = $ordner . '/app.sqlite';
    $nb = new Notbetreuung(nb_db_oeffnen($datei));
    beispielKinder($nb, 8, 8, 20);
    ipVieleKinder($nb, '2026-12-02', IP_V6);
    $nb->kommentarAnlegen('2026-12-02', 'Leitung', 'Bis morgen.', zeit('2026-12-02 08:00'));
    $db = ipDb($nb);
    $vorher = ipTabellen($db);
    $ziel = $ordner . '/sicherung.sqlite';
    $nb->sicherungSchreiben($ziel);

    gleich($vorher, ipTabellen($db), 'Die Datenbank der App ist unverändert, mit allen frischen IPs');
    wahr(substr_count(json_encode($vorher), IP_V6) >= 10, 'Die App hat die frischen IPs');

    $kopie = new PDO('sqlite:' . $ziel);
    $kopie->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    gleich('ok', $kopie->query('PRAGMA integrity_check')->fetchColumn());
    $inKopie = ipTabellen($kopie);
    $geprueft = [];
    foreach (IP_SPALTEN as $tabelle => $spalten) {
        gleich(count($vorher[$tabelle]), count($inKopie[$tabelle]), $tabelle . ': gleich viele Einträge in der Kopie');
        gleich(0, (int) $kopie->query('SELECT COUNT(*) FROM ' . $tabelle . ' WHERE ' . implode(' IS NOT NULL OR ', $spalten) . ' IS NOT NULL')->fetchColumn(), $tabelle . ': keine IP in der Kopie');
        foreach ($vorher[$tabelle] as $i => $zeile) {
            foreach ($spalten as $spalte) {
                if ($zeile[$spalte] !== null) {
                    $geprueft[$tabelle . '.' . $spalte] = true;
                }
                $zeile[$spalte] = null;
            }
            gleich($zeile, $inKopie[$tabelle][$i], $tabelle . ': der Eintrag ist sonst gleich');
        }
    }
    gleich(['verlauf.ip', 'verlauf.zurueck_ip', 'anmeldungen.ip', 'anmeldungen.zurueck_ip', 'kommentare.ip'], array_keys($geprueft), 'Jede Spalte mit IP hatte eine');
    $kopie = null;
    $roh = (string) file_get_contents($ziel);
    foreach ([IP_V6, '2001:db8', IP_A] as $nadel) {
        enthaeltNichtIp($nadel, $roh, 'Die Datei der Kopie');
    }

    // Die App läuft mit der Kopie: der Verlauf steht da, ohne IP.
    $zurueck = new Notbetreuung(nb_db_oeffnen($ziel));
    $html = ipTagSeite($zurueck, '2026-12-02', zeit('2026-12-02 09:00'));
    enthaeltIp('Platz abgegeben <span class="leise">· Eltern</span>', $html, 'Der Verlauf aus der Kopie');
    enthaeltIp('Eltern von F01 <span class="zeit">07:48</span></p>', $html, 'Der Kommentar aus der Kopie');
    enthaeltNichtIp('class="ip"', $html, 'Keine IP aus der Kopie');
    wahr($zurueck->kommentarAnlegen('2026-12-02', 'Leitung', 'Aus der Sicherung.', zeit('2026-12-02 09:01')) > 0, 'Die App schreibt in die Kopie');
    $zurueck = null;
    foreach (glob($ordner . '/*') ?: [] as $rest) {
        unlink($rest); // nur der eigene Wegwerf-Ordner dieses Tests
    }
    rmdir($ordner);
});

// --------------------------------------------------------------- Datenbank

test('Datenbank: ein Stand 3 mit Einträgen wird auf Stand 4 ergänzt, nichts geht verloren, alte Einträge zeigen keine IP', function (): void {
    $db = nb_db_oeffnen(':memory:');
    $nb = new Notbetreuung($db);
    beispielKinder($nb, 8, 8, 20);
    [$tag, $sicher, $ohne] = ipTag($nb, '2026-12-02');
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', zeit('2026-12-02 07:40'));
    $nb->weitergeben($tag, $sicher[1], $ohne[0], 'eltern', zeit('2026-12-02 07:41'));
    $nb->zurueck(ipLetzter($nb, $tag, $sicher[0]), 'eltern', [$sicher[0]], zeit('2026-12-02 07:42'));
    $nb->kommentarAnlegen('2026-12-02', 'Eltern von F01', 'Hallo', zeit('2026-12-02 07:43'));
    $nb->setzeVergabe('losen', 60);
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:00'));
    $nb->anmelden($u3, mitPlatz($nb, $u3, 'ohne')[0], zeit('2026-12-02 07:10'));
    // Den Stand ohne die Spalten für die IP nachstellen (so sieht eine Datei von main f27ed5d aus).
    foreach (['verlauf' => ['ip', 'zurueck_ip'], 'kommentare' => ['ip'], 'anmeldungen' => ['ip', 'zurueck_ip']] as $tabelle => $spalten) {
        foreach ($spalten as $spalte) {
            $db->exec('ALTER TABLE ' . $tabelle . ' DROP COLUMN ' . $spalte);
        }
    }
    $db->exec('PRAGMA user_version = 3');
    $lesen = static function () use ($db): array {
        $alles = [];
        foreach (['tage', 'plaetze', 'verlauf', 'kommentare', 'anmeldungen', 'kinder', 'einstellungen'] as $tabelle) {
            $alles[$tabelle] = $db->query('SELECT * FROM ' . $tabelle . ' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
        }
        return $alles;
    };
    $vorher = $lesen();
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    $nachher = $lesen();
    foreach ($vorher as $tabelle => $zeilen) {
        gleich(count($zeilen), count($nachher[$tabelle]), $tabelle . ': gleich viele Einträge');
        foreach ($zeilen as $i => $zeile) {
            $neu = $nachher[$tabelle][$i];
            foreach (['ip', 'zurueck_ip'] as $spalte) {
                if (in_array($tabelle, ['verlauf', 'kommentare', 'anmeldungen'], true) && array_key_exists($spalte, $neu)) {
                    gleich(null, $neu[$spalte], $tabelle . ': neue Spalte leer');
                    unset($neu[$spalte]);
                }
            }
            gleich($zeile, $neu, $tabelle . ': Eintrag unverändert');
        }
    }
    $html = ipTagSeite($nb, '2026-12-02', zeit('2026-12-02 09:00'));
    enthaeltIp('Platz abgegeben <span class="leise">· Eltern</span>', $html, 'Alte Einträge stehen da');
    enthaeltNichtIp('class="ip"', $html, 'Alte Einträge zeigen keine IP');
    keinIpHinweis($html, 'Alte Einträge');
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn(), 'Ein zweiter Aufruf ändert nichts');

    // Eine Datei, die schon einen Teil der Spalten hat (abgebrochener Lauf), wird ergänzt
    $db->exec('ALTER TABLE kommentare DROP COLUMN ip');
    $db->exec('PRAGMA user_version = 3');
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    $spalten = array_column($db->query('PRAGMA table_info(kommentare)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    wahr(in_array('ip', $spalten, true), 'Die fehlende Spalte ist wieder da');
});

test('Datenbank: der Code von main (Stand 3) schreibt und liest die ergänzte Datei weiter', function (): void {
    // Die Anweisungen, mit denen main (f27ed5d) schreibt, wörtlich auf einer Datei im Stand 4.
    $nb = neueApp();
    beispielKinder($nb);
    $db = ipDb($nb);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    [$tag, $sicher] = ipTag($nb, '2026-12-02');
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', zeit('2026-12-02 07:40'), IP_A);
    $db->prepare('INSERT INTO verlauf (tag_id, kind_id, aktion, wer, vorher, nachher, zeit) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$tag, $sicher[1], 'abgabe', 'eltern', 'sicher:belegt', 'sicher:abgegeben', '2026-12-02 07:41:00']);
    $db->prepare("UPDATE plaetze SET status = 'abgegeben' WHERE tag_id = ? AND kind_id = ?")->execute([$tag, $sicher[1]]);
    $db->prepare('UPDATE verlauf SET zurueck = 1, zurueck_wer = ?, zurueck_zeit = ? WHERE id = ?')
        ->execute(['eltern', '2026-12-02 07:42:00', ipLetzter($nb, $tag, $sicher[0])]);
    $db->prepare('INSERT INTO kommentare (datum, von, text, zeit) VALUES (?, ?, ?, ?)')->execute(['2026-12-02', 'Leitung', 'Alt', '2026-12-02 07:43:00']);
    $db->prepare("INSERT INTO anmeldungen (tag_id, kind_id, status, zeit) VALUES (?, ?, 'angemeldet', ?)")->execute([$tag, $sicher[2], '2026-12-02 07:44:00']);
    $db->prepare("UPDATE anmeldungen SET status = 'angemeldet', zeit = ?, geaendert = NULL, rang = NULL WHERE tag_id = ?")->execute(['2026-12-02 07:45:00', $tag]);
    $db->query('SELECT v.*, k.vorname FROM verlauf v JOIN kinder k ON k.id = v.kind_id')->fetchAll();
    gleich('ok', (string) $db->query('PRAGMA integrity_check')->fetchColumn());
    $verlauf = $nb->verlauf($tag);
    gleich(2, count($verlauf), 'Beide Einträge');
    gleich(null, $verlauf[0]['ip'], 'Vom alten Stand geschrieben: keine IP');
    gleich(IP_A, $verlauf[1]['ip'], 'Die IP vom neuen Stand bleibt; das Zurücknehmen des alten Stands hat keine');
    gleich(null, $verlauf[1]['zurueck_ip']);
});

// ----------------------------------------------------------------- Seiten

$ipCgi = ipCgi();
if ($ipCgi === null) {
    test('Die Seitentests zur IP', static function (): void {
        uebersprungen('php-cgi fehlt');
    });
    return;
}

/** Kein Wort über IP-Adressen oder ihr Speichern auf Seiten für Eltern. */
function keineIpFuerEltern(string $text, string $was): void
{
    foreach ([IP_A, IP_B, IP_C, '2001:db8', 'class="ip', 'IP-Adresse', 'Internet-Anschluss'] as $nadel) {
        enthaeltNichtIp($nadel, $text, $was);
    }
    wahr(preg_match('/\bIP\b/u', strip_tags($text)) !== 1, $was . ': kein „IP“');
    wahr(preg_match('/\bIP\b/u', $text) !== 1, $was . ': kein „IP“ im Quelltext');
}

test('Seiten: die Eltern sehen nie eine IP, auch nicht die eigene; die Leitung sieht sie; eine Kopfzeile ändert die IP nicht', function () use ($ipCgi) {
    $app = new SeitenApp($ipCgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $admin = '/admin?seite=tag&datum=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', $admin, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '6']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $ohne = mitPlatz($nb, $tagId, 'ohne');

    $app->ip = IP_A;
    $app->extra = ['HTTP_X_FORWARDED_FOR' => IP_C, 'HTTP_X_REAL_IP' => IP_C, 'HTTP_CLIENT_IP' => IP_C];
    $seiten = [];
    $seiten['wahl'] = $app->schicken('e1', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0], (string) $sicher[1], (string) $ohne[0]]])['text'];
    $seiten['abgabe'] = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]])['text'];
    enthaeltIp('Der Platz ist abgegeben', $seiten['abgabe']);
    $seiten['zurueck'] = $app->schicken('e1', $link, ['aktion' => 'zurueck', 'datum' => $datum, 'verlauf_id' => (string) ipLetzter($app->nb(), $tagId, $sicher[0])])['text'];
    enthaeltIp('Der Schritt ist zurückgenommen', $seiten['zurueck']);
    $app->ip = IP_V6;
    $seiten['weitergeben'] = $app->schicken('e1', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1], 'an_id' => (string) $ohne[1]])['text'];
    enthaeltIp('weitergegeben', $seiten['weitergeben']);
    $seiten['abgabe2'] = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]])['text'];
    $seiten['notplatz'] = $app->schicken('e1', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]])['text'];
    enthaeltIp('Der Platz ist belegt', $seiten['notplatz']);
    $seiten['kommentar'] = $app->schicken('e1', $link, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Wir sind um acht da.'])['text'];
    enthaeltIp('Wir sind um acht da.', $seiten['kommentar']);
    $seiten['fremd'] = $app->anfrage('e2', 'GET', $link)['text'];
    $seiten['start'] = $app->anfrage('e1', 'GET', '/')['text'];
    foreach ($seiten as $was => $text) {
        keineIpFuerEltern($text, 'Eltern-Seite nach ' . $was);
    }

    // Gespeichert ist die IP, die der Server meldet, nicht die aus der Kopfzeile
    $ips = [];
    foreach ($app->nb()->verlauf($tagId) as $e) {
        $ips[] = [(string) $e['aktion'], $e['wer'], $e['ip'], $e['zurueck_ip']];
    }
    gleich([
        ['notplatz', 'eltern', '2001:db8:85a3::8a2e:370:7334', null],
        ['abgabe', 'eltern', '2001:db8:85a3::8a2e:370:7334', null],
        ['erhalten', 'eltern', '2001:db8:85a3::8a2e:370:7334', null],
        ['weitergabe', 'eltern', '2001:db8:85a3::8a2e:370:7334', null],
        ['abgabe', 'eltern', IP_A, IP_A],
    ], $ips);
    gleich(IP_V6, $app->nb()->kommentare($datum)[0]['ip']);

    // Leitung: dieselben Schritte ohne IP
    $app->ip = IP_B;
    $app->extra = [];
    $app->schicken('l', $admin, ['aktion' => 'schritt', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[2], 'was' => 'abgabe']);
    $app->schicken('l', $admin, ['aktion' => 'kommentar', 'seite' => 'tag', 'datum' => $datum, 'text' => 'Gut.']);
    $leitung = $app->anfrage('l', 'GET', $admin)['text'];
    $neu = $app->nb()->verlauf($tagId)[0];
    gleich([(int) $sicher[2], 'leitung', null], [(int) $neu['kind_id'], $neu['wer'], $neu['ip']], 'Schritt der Leitung ohne IP');
    gleich(null, $app->nb()->kommentare($datum)[1]['ip'], 'Kommentar der Leitung ohne IP');
    enthaeltIp('<span class="ip">· IP ' . IP_A . '</span>', $leitung, 'Die Leitung sieht die IP');
    enthaeltIp('<span class="ip">· IP ' . IP_V6 . '</span>', $leitung, 'auch IPv6');
    enthaeltNichtIp(IP_B, $leitung, 'Die eigene IP der Leitung steht nirgends');
    enthaeltNichtIp(IP_C, $leitung, 'Die IP aus der Kopfzeile steht nirgends');
    enthaeltIp('Adresse ihres Internet-Anschlusses', $leitung, 'Hilfe der Karte „Verlauf“');

    // Die Eltern-Seite danach, und die Seite für das Eltern-Passwort
    keineIpFuerEltern($app->anfrage('e1', 'GET', $link)['text'], 'Eltern-Seite am Ende');
    $app->nb()->setzeElternPasswort(true, 'eulen-igel');
    $passwort = $app->anfrage('e3', 'GET', '/');
    enthaeltIp('Passwort', $passwort['text']);
    keineIpFuerEltern($passwort['text'], 'Seite für das Eltern-Passwort');
});

test('Seiten: Anmelden und Abmelden der Eltern bringen die IP mit', function () use ($ipCgi) {
    $app = new SeitenApp($ipCgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $admin = '/admin?seite=tag&datum=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->nb()->setzeVergabe('losen', 60);
    $app->schicken('l', $admin, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '8']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    wahr($nb->anmeldenLaeuft($nb->tagNachId($tagId)), 'Anmelden läuft');
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    $app->ip = IP_A;
    $app->schicken('e1', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[0], (string) $ohne[1]]]);
    $seiten = [];
    $seiten[] = $app->schicken('e1', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]])['text'];
    $seiten[] = $app->schicken('e1', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[1]])['text'];
    $app->ip = IP_B;
    $seiten[] = $app->schicken('e1', $link, ['aktion' => 'abmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[1]])['text'];
    enthaeltIp('Die Anmeldung ist zurückgenommen', $seiten[2]);
    foreach ($seiten as $i => $text) {
        keineIpFuerEltern($text, 'Eltern-Seite ' . $i);
    }
    $je = [];
    foreach ($app->nb()->anmeldungen($tagId) as $a) {
        $je[(int) $a['kind_id']] = [$a['status'], $a['ip'], $a['zurueck_ip']];
    }
    gleich(['angemeldet', IP_A, null], $je[$ohne[0]]);
    gleich(['zurueck', IP_A, IP_B], $je[$ohne[1]]);
    $leitung = $app->anfrage('l', 'GET', $admin)['text'];
    enthaeltIp('<span class="ip">· IP ' . IP_B . '</span>', $leitung, 'Die Leitung sieht das Abmelden mit IP');
});

test('Technik: sieht keine IP der Eltern', function () use ($ipCgi) {
    $app = new SeitenApp($ipCgi);
    file_put_contents($app->ordner . '/env', "# Test\nADMIN_PASSWORT=" . $app->passwort . "\nTECHNIK_PASSWORT=" . IP_TECHNIK_PASSWORT . "\n");
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '6']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $kind = mitPlatz($nb, $tagId, 'sicher')[0];
    $app->ip = IP_A;
    $app->schicken('e1', '/?tag=' . $datum, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $kind]]);
    $app->schicken('e1', '/?tag=' . $datum, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $kind]);
    gleich(IP_A, $app->nb()->verlauf($tagId)[0]['ip']);
    $app->ip = IP_B;
    $seite = $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => IP_TECHNIK_PASSWORT]);
    enthaeltIp('Stand der Datenbank:</span> <span class="umbruch">7<', $seite['text'], 'Technik angemeldet');
    enthaeltNichtIp(IP_A, $seite['text'], 'Keine IP der Eltern bei der Technik');
});

test('Seiten: viele Kinder von einer IP: die Leitung sieht nur die IP, keinen Hinweis (Seite und JSON); Eltern, gesperrte Seite und Tages-Link ohne IP', function () use ($ipCgi) {
    $app = new SeitenApp($ipCgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $admin = '/admin?seite=tag&datum=' . $datum;
    $app->ip = IP_C;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', $admin, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '6']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $ohne = mitPlatz($nb, $tagId, 'ohne');

    // Ein Gerät, eine IP, fünf Kinder
    $app->ip = IP_A;
    $seiten = [];
    $seiten['wahl'] = $app->schicken('e1', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0], (string) $sicher[1], (string) $sicher[2], (string) $ohne[0]]])['text'];
    $seiten['abgabe'] = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]])['text'];
    $seiten['abgabe2'] = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1]])['text'];
    $seiten['zurueck'] = $app->schicken('e1', $link, ['aktion' => 'zurueck', 'datum' => $datum, 'verlauf_id' => (string) ipLetzter($app->nb(), $tagId, $sicher[1])])['text'];
    $seiten['notplatz'] = $app->schicken('e1', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]])['text'];
    $seiten['weitergeben'] = $app->schicken('e1', $link, ['aktion' => 'weitergeben', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[2], 'an_id' => (string) $ohne[1]])['text'];
    enthaeltIp('weitergegeben', $seiten['weitergeben']);
    $seiten['kommentar'] = $app->schicken('e1', $link, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Wir sind um acht da.'])['text'];
    $kinder = [];
    foreach ($app->nb()->verlauf($tagId) as $e) {
        gleich(IP_A, $e['ip'], 'Jeder Schritt mit IP');
        $kinder[(int) $e['kind_id']] = true;
    }
    gleich(5, count($kinder), 'Fünf Kinder von einer IP');

    // Eltern: die eigene Seite, die gesperrte Seite, ein falscher Link, der Link des Tages
    $seiten['eltern'] = $app->anfrage('e1', 'GET', $link)['text'];
    $app->mitZugang = false;
    $seiten['offene Ampel'] = $app->anfrage('fremd', 'GET', '/')['text'];
    $seiten['gesperrt'] = $app->anfrage('fremd', 'GET', '/l')['text'];
    enthaeltIp('class="karte gesperrt"', $seiten['gesperrt'], 'Die gesperrte Seite');
    $falsch = $app->anfrage('fremd', 'GET', '/l/ABCDEFGH');
    $seiten['falscher Link'] = $falsch['text'] . implode("\n", $falsch['kopf']);
    $richtig = $app->anfrage('neu', 'GET', $app->link());
    gleich(303, $richtig['status']);
    $seiten['Link des Tages'] = $richtig['text'] . implode("\n", $richtig['kopf']) . $app->anfrage('neu', 'GET', '/')['text'];
    $app->mitZugang = true;
    foreach ($seiten as $was => $text) {
        keineIpFuerEltern($text, 'Eltern: ' . $was);
        keinIpHinweis($text, 'Eltern: ' . $was);
    }

    // Leitung: die Seite
    $app->ip = IP_C;
    $leitung = $app->anfrage('l', 'GET', $admin)['text'];
    keinIpHinweis($leitung, 'Seite der Leitung');
    gleich(6, substr_count($leitung, '<span class="ip">· IP ' . IP_A . '</span>'), 'Die IP an den fünf Schritten, dem Zurücknehmen und dem Kommentar (das Weitergeben ist ein Eintrag)');
    // Leitung: die JSON-Antworten (ok und mit Meldung)
    foreach ([[(string) $sicher[3], 200], ['999999', 422]] as [$kind, $status]) {
        $antwort = $app->anfrage('l', 'POST', '/admin', ['antwort' => 'json', 'aktion' => 'abwesend_setzen', 'schutz' => $app->schutz('l', '/admin'), 'kind_id' => $kind, 'von' => $datum, 'bis' => $datum, 'art' => 'abwesend']);
        gleich($status, $antwort['status'], 'JSON der Leitung');
        wahr(is_array(json_decode($antwort['text'], true)), 'Antwort ist JSON');
        keinIpHinweis($antwort['text'], 'JSON der Leitung');
        enthaeltNichtIp(IP_A, $antwort['text'], 'JSON der Leitung');
    }
});

test('Seiten: die Technik sieht keine IP, auch nicht in der Datensicherung; die App behält ihre IPs; mit der Kopie läuft die App', function () use ($ipCgi) {
    $app = new SeitenApp($ipCgi);
    file_put_contents($app->ordner . '/env', "TECHNIK_PASSWORT=" . IP_TECHNIK_PASSWORT . "\n", FILE_APPEND);
    $datum = seitenDatum();
    $app->ip = IP_C;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->nb()->setzeVergabe('losen', 60);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '8']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    // Frische Schritte der Eltern über die Seite: Anmelden, Abmelden, Kommentar (IPv6), dazu Abgeben und Zurücknehmen
    $app->ip = IP_V6;
    $link = '/?tag=' . $datum;
    $app->schicken('e1', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[0], (string) $ohne[1]]]);
    $app->schicken('e1', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]]);
    $app->schicken('e1', $link, ['aktion' => 'anmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[1]]);
    $app->schicken('e1', $link, ['aktion' => 'abmelden', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[1]]);
    $app->schicken('e1', $link, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Danke euch.']);
    $nb = $app->nb();
    $nb->schritt($tagId, $sicher[0], 'abgabe', 'eltern', nb_jetzt(), IP_A);
    $nb->zurueck(ipLetzter($nb, $tagId, $sicher[0]), 'eltern', [$sicher[0]], nb_jetzt(), IP_B);
    $vorher = ipTabellen(ipDb($app->nb()));
    $spalten = [];
    foreach (IP_SPALTEN as $tabelle => $namen) {
        foreach ($vorher[$tabelle] as $zeile) {
            foreach ($namen as $spalte) {
                if ($zeile[$spalte] !== null) {
                    $spalten[$tabelle . '.' . $spalte] = true;
                }
            }
        }
    }
    gleich(['verlauf.ip', 'verlauf.zurueck_ip', 'anmeldungen.ip', 'anmeldungen.zurueck_ip', 'kommentare.ip'], array_keys($spalten), 'Frische IPs in jeder Spalte');

    // Die Seite der Technik
    $app->ip = IP_C;
    $technik = $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => IP_TECHNIK_PASSWORT])['text'];
    enthaeltIp('<h2>Datensicherung herunterladen</h2>', $technik, 'Technik angemeldet');
    enthaeltIp('die Links für die Eltern und die IP-Adressen der Eltern sind nicht dabei', $technik, 'Die Technik weiß, dass die Sicherung keine IP enthält');
    foreach ([IP_A, IP_B, IP_V6, '2001:db8', 'class="ip"'] as $nadel) {
        enthaeltNichtIp($nadel, $technik, 'Seite der Technik');
    }

    // Die Datensicherung
    $antwort = $app->anfrage('t', 'POST', '/technik', ['aktion' => 'sicherung', 'schutz' => $app->schutz('t', '/technik')]);
    gleich(200, $antwort['status']);
    wahr(strncmp($antwort['text'], "SQLite format 3\0", 16) === 0, 'Eine SQLite-Datei');
    foreach ([IP_A, IP_B, IP_V6, '2001:db8'] as $nadel) {
        enthaeltNichtIp($nadel, $antwort['text'], 'Die heruntergeladene Datei');
    }
    gleich($vorher, ipTabellen(ipDb($app->nb())), 'Die Datenbank der App ist unverändert, die frischen IPs sind noch da');
    $datei = $app->ordner . '/heruntergeladen.sqlite'; // nur im Wegwerf-Ordner dieses Tests
    file_put_contents($datei, $antwort['text']);
    $kopie = new PDO('sqlite:' . $datei);
    $kopie->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    gleich('ok', $kopie->query('PRAGMA integrity_check')->fetchColumn());
    $inKopie = ipTabellen($kopie);
    $kopie = null;
    foreach (IP_SPALTEN as $tabelle => $namen) {
        gleich(count($vorher[$tabelle]), count($inKopie[$tabelle]), $tabelle . ': gleich viele Einträge');
        foreach ($vorher[$tabelle] as $i => $zeile) {
            foreach ($namen as $spalte) {
                $zeile[$spalte] = null;
            }
            gleich($zeile, $inKopie[$tabelle][$i], $tabelle . ': Eintrag gleich, nur ohne IP');
        }
    }
    $zurueck = new Notbetreuung(nb_db_oeffnen($datei));
    gleich(14, count($zurueck->kinder(null, false)), 'Die App läuft mit der Kopie');
    $html = ipTagSeite($zurueck, $datum, nb_jetzt());
    enthaeltIp('Danke euch.', $html, 'Kommentar aus der Kopie');
    enthaeltNichtIp('class="ip"', $html, 'Keine IP aus der Kopie');
});
