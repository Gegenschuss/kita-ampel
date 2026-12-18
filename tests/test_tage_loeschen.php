<?php
// Alte Tage von selbst löschen zum Stichtag 1.8.; die Leitung löscht ein Kind ganz.
//
// - Einmal am Tag, mit dem Schließen und nach dem Schließen und Zählen, löscht die
//   App jeden fertigen Tag (nicht offen, gezählt) aus dem alten Kita-Jahr ganz:
//   Plätze, Anmeldungen, Verlauf, dazu die Abwesenheiten, die davor endeten. Grenze:
//   das frühere von „letzter Notbetreuung::KITA_JAHR_BEGINN“ (1.8.) und „heute minus
//   Notbetreuung::AUFHEBEN_TAGE“ (Schonfrist 14 Tage; Notbetreuung::tageGrenze).
// - Kommentare und Gelb gehen nach AUFHEBEN_TAGE Tagen (Notbetreuung::loeschGrenze),
//   die IP-Adresse nach IP_TAGE (14) Tagen; der Schritt selbst bleibt.
// - Bis dahin bleibt ein Tag, wie er ist: Ansehen, „Rückgängig“, Wieder-Öffnen.
// - Die Vergabe bleibt gleich: Zähler und letzter Platz bleiben (am 1.8. wird nichts
//   zurückgesetzt). Alte Werte der früheren Hälfte A/B laufen ohne Änderung weiter.
// - Ein ausgetragenes Kind lässt sich ganz löschen; die Zähler der anderen bleiben.
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher oder
// in einem Wegwerf-Ordner; IPs nur aus den Bereichen für Dokumentation.

declare(strict_types=1);

if (!class_exists('SeitenApp', false)) {
    // Nur Klasse und Hilfen, wenn test_seiten nicht mitläuft (php tests/run.php tage_loeschen); seine Tests nicht.
    $loeschenVorher = $GLOBALS['nb_tests'];
    require_once __DIR__ . '/test_seiten.php';
    $GLOBALS['nb_tests'] = $loeschenVorher;
}

const LOE_IP_A = '203.0.113.21';
const LOE_IP_B = '198.51.100.22';
const LOE_TECHNIK_PASSWORT = 'erfunden-technik-loeschen';

function loeDb(Notbetreuung $nb): PDO
{
    return (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
}

/** @return array<int,array<string,mixed>> */
function loeZeilen(Notbetreuung $nb, string $sql, array $werte = []): array
{
    $abfrage = loeDb($nb)->prepare($sql);
    $abfrage->execute($werte);
    return $abfrage->fetchAll(PDO::FETCH_ASSOC);
}

function loeAnzahl(Notbetreuung $nb, string $sql, array $werte = []): int
{
    return (int) array_values(loeZeilen($nb, $sql, $werte)[0])[0];
}

/** Ein Los mit festem Startwert: zwei Datenbanken losen genau gleich. */
function loeZufall(): callable
{
    $x = 5381;
    return static function (int $min, int $max) use (&$x): int {
        $x = ($x * 1103515245 + 12345) % 2147483648;
        return $min + ($x % ($max - $min + 1));
    };
}

function loePlus(string $datum, int $tage): string
{
    return (new DateTimeImmutable($datum))->modify(($tage >= 0 ? '+' : '') . $tage . ' days')->format('Y-m-d');
}

/** Ein fertiger Tag: ausgelöst, ein paar Schritte (Eltern mit IP), gesperrt und gezählt. @return int Tag */
function loeFertigerTag(Notbetreuung $nb, string $datum, string $bereich, int $plaetze): int
{
    $tag = $nb->ausloesen($datum, $bereich, $plaetze, zeit($datum . ' 07:00'));
    $sicher = mitPlatz($nb, $tag, 'sicher');
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', zeit($datum . ' 07:40'), LOE_IP_A);
    $nb->schritt($tag, mitPlatz($nb, $tag, 'ohne')[0], 'notplatz', 'eltern', zeit($datum . ' 07:41'), LOE_IP_B);
    $nb->sperren($tag, zeit($datum . ' 18:00'));
    return $tag;
}

/** @return array<string,array<int,array<string,mixed>>> alles, was an einem Tag hängt */
function loeTagZeilen(Notbetreuung $nb, int $tagId): array
{
    return [
        'tage' => loeZeilen($nb, 'SELECT * FROM tage WHERE id = ?', [$tagId]),
        'plaetze' => loeZeilen($nb, 'SELECT * FROM plaetze WHERE tag_id = ? ORDER BY id', [$tagId]),
        'anmeldungen' => loeZeilen($nb, 'SELECT * FROM anmeldungen WHERE tag_id = ? ORDER BY id', [$tagId]),
        'verlauf' => loeZeilen($nb, 'SELECT * FROM verlauf WHERE tag_id = ? ORDER BY id', [$tagId]),
    ];
}

/** @return array<int,array<string,mixed>> Zähler und letzter Platz aller Kinder */
function loeKinder(Notbetreuung $nb): array
{
    return loeZeilen($nb, 'SELECT id, zaehler, letzter_platz FROM kinder ORDER BY id');
}

function loeAnsicht(Notbetreuung $nb, DateTimeImmutable $jetzt): Ansicht
{
    return new Ansicht($nb, $jetzt, str_repeat('a', 64));
}

// ------------------------------------------------------------- Die Frist

test('Stichtag und Fristen: 1.8., Schonfrist 14 Tage, IP 14 Tage als eigene Zahl; die Grenzen auf den Tag', function (): void {
    // Der einzige Test, der die Werte selbst festhält; die anderen rechnen mit den Konstanten.
    gleich('08-01', Notbetreuung::KITA_JAHR_BEGINN);
    gleich(14, Notbetreuung::AUFHEBEN_TAGE);
    gleich(14, Notbetreuung::IP_TAGE);
    gleich('2026-11-18', Notbetreuung::loeschGrenze(zeit('2026-12-02 00:00')), 'Kommentare: Grenze am Morgen');
    gleich('2026-11-18', Notbetreuung::loeschGrenze(zeit('2026-12-02 23:59')), 'Kommentare: Grenze am Abend: dieselbe');
    gleich('2026-08-01', Notbetreuung::kitaJahrBeginn(zeit('2027-07-31 23:59')), 'Am 31.7.2027: der 1.8.2026');
    gleich('2027-08-01', Notbetreuung::kitaJahrBeginn(zeit('2027-08-01 00:00')), 'Am 1.8.2027: der 1.8.2027');
    foreach ([
        '2027-07-31 07:00' => '2026-08-01', // alles seit dem 1.8. des Vorjahres bleibt
        '2027-08-01 07:00' => '2027-07-18', // Schonfrist: fertige Tage bis 17.7. gehen
        '2027-08-09 07:00' => '2027-07-26', // der 25.7. geht an diesem Lauf
        '2027-08-14 07:00' => '2027-07-31',
        '2027-08-15 07:00' => '2027-08-01', // kein Tag von vor dem 1.8. mehr
        '2026-12-02 07:00' => '2026-08-01', // Dezember: nichts aus dem laufenden Kita-Jahr
        '2027-03-15 07:00' => '2026-08-01', // März: ebenso
        '2028-02-29 07:00' => '2027-08-01',
    ] as $jetzt => $grenze) {
        gleich($grenze, Notbetreuung::tageGrenze(zeit($jetzt)), 'Tage-Grenze am ' . $jetzt);
    }
    $code = (string) file_get_contents(nb_wurzel() . '/src/Notbetreuung.php');
    gleich(1, preg_match_all('/const AUFHEBEN_TAGE = 14;/', $code), 'Die 14 steht an einer Stelle');
    gleich(1, preg_match_all('/const IP_TAGE = 14;/', $code), 'Die IP-Frist ist eine eigene Zahl');
    gleich(1, preg_match_all("/const KITA_JAHR_BEGINN = '08-01';/", $code), 'Der Stichtag steht an einer Stelle');
    foreach (['src/Ansicht.php', 'src/AnsichtEltern.php', 'src/AnsichtAdmin.php', 'src/AnsichtTechnik.php', 'src/Web.php'] as $datei) {
        wahr(preg_match('/\b14 Tage/', (string) file_get_contents(nb_wurzel() . '/' . $datei)) !== 1, $datei . ': keine 14 im Text, die Zahl kommt aus der Konstante');
    }
});

test('Schonfrist am Stichtag: am 1.8. ist ein Tag von vor 15 Tagen nach dem täglichen Lauf ganz weg (Plätze, Anmeldungen, Verlauf), einer von vor 14 Tagen unverändert; auf den Tag genau', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    // Am Stichtag, damit die Schonfrist die Grenze ist (vorher 02.12. mit 17.11. / 18.11.).
    $stichtag = '2027-' . Notbetreuung::KITA_JAHR_BEGINN;
    $alt = loePlus($stichtag, -Notbetreuung::AUFHEBEN_TAGE - 1);
    $jung = loePlus($stichtag, -Notbetreuung::AUFHEBEN_TAGE);
    $jetzt = zeit($stichtag . ' 07:00');
    $tage = [];
    foreach ([$alt, $jung] as $datum) {
        $tage[$datum]['UE3'] = loeFertigerTag($nb, $datum, 'UE3', 10);
        // U3 mit „Losen“: so hat der Tag auch Anmeldungen
        $nb->setzeVergabe('losen', 30);
        $u3 = $nb->ausloesen($datum, 'U3', 12, zeit($datum . ' 07:00'), $datum . ' 07:30');
        foreach (array_slice(mitPlatz($nb, $u3, 'ohne'), 0, 3) as $i => $kind) {
            $nb->anmelden($u3, $kind, zeit($datum . ' 07:1' . $i), LOE_IP_A);
        }
        $nb->jetztVergeben($u3, zeit($datum . ' 07:31'));
        $nb->sperren($u3, zeit($datum . ' 18:00'));
        $nb->setzeVergabe('sofort', 30);
        $tage[$datum]['U3'] = $u3;
    }
    foreach ($tage as $datum => $bereiche) {
        foreach ($bereiche as $tag) {
            $z = loeTagZeilen($nb, $tag);
            wahr(count($z['plaetze']) > 0 && count($z['verlauf']) > 0, $datum . ': Plätze und Verlauf da');
        }
        wahr(count(loeTagZeilen($nb, $bereiche['U3'])['anmeldungen']) > 0, $datum . ': Anmeldungen da');
    }
    $kinderVorher = loeKinder($nb);
    $jungZeilen = [loeTagZeilen($nb, $tage[$jung]['U3']), loeTagZeilen($nb, $tage[$jung]['UE3'])];

    $nb->schliessen($jetzt);

    foreach ($tage[$alt] as $bereich => $tag) {
        foreach (loeTagZeilen($nb, $tag) as $tabelle => $zeilen) {
            gleich([], $zeilen, $alt . ' (vor 15 Tagen), ' . $bereich . ', ' . $tabelle . ': ganz weg');
        }
    }
    gleich(0, loeAnzahl($nb, 'SELECT COUNT(*) FROM tage WHERE datum = ?', [$alt]));
    gleich($jungZeilen, [loeTagZeilen($nb, $tage[$jung]['U3']), loeTagZeilen($nb, $tage[$jung]['UE3'])], $jung . ' (vor 14 Tagen): unverändert da, auch die IP');
    gleich($kinderVorher, loeKinder($nb), 'Zähler und letzter Platz aller Kinder bleiben');
    gleich($stichtag, $nb->einstellung('alte_tage_geloescht_am'));

    // Auf den Tag genau: am selben Abend bleibt der jüngere Tag, ab Mitternacht ist er dran.
    gleich(0, $nb->alteTageLoeschen(zeit($stichtag . ' 23:59')), 'Am Stichtag um 23:59 bleibt der Tag von vor 14 Tagen');
    gleich(2, $nb->alteTageLoeschen(zeit(loePlus($stichtag, 1) . ' 00:00')), 'Am Tag danach um 0 Uhr gehen beide Bereiche');
    gleich($kinderVorher, loeKinder($nb), 'Zähler und letzter Platz bleiben auch danach');
});

test('Einmal am Tag mit dem Schließen; ein alter Tag, der noch offen ist, wird erst geschlossen und gezählt und dann gelöscht', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    // Ausgelöst am 10.7., danach hat niemand die App aufgerufen: der Tag ist noch offen (Lauf am 1.8.).
    $tag = $nb->ausloesen('2026-07-10', 'UE3', 10, zeit('2026-07-10 07:00'));
    $mitPlatz = mitPlatz($nb, $tag);
    $vorher = [];
    foreach ($mitPlatz as $kind) {
        $vorher[$kind] = zaehler($nb, $kind);
    }
    gleich(1, $nb->schliessen(zeit('2026-08-01 06:00')), 'Der Lauf schließt den alten Tag');
    gleich(null, $nb->tagNachId($tag), 'und löscht ihn danach im selben Lauf');
    foreach ($mitPlatz as $kind) {
        gleich($vorher[$kind] + 1, zaehler($nb, $kind), 'Gezählt, bevor er gelöscht wurde');
        gleich('2026-07-10', (string) $nb->kind($kind)['letzter_platz']);
    }
    // Ein zweiter alter Tag, der am selben Tag dazukommt (hier von Hand in die Tabelle gesetzt), bleibt bis morgen.
    $alt = loeFertigerTag($nb, '2026-07-11', 'UE3', 10);
    $nb->schliessen(zeit('2026-08-01 18:30'));
    wahr($nb->tagNachId($alt) !== null, 'Am selben Tag läuft das Löschen nicht noch einmal');
    $nb->schliessen(zeit('2026-08-02 06:00'));
    gleich(null, $nb->tagNachId($alt), 'Am nächsten Tag wieder');
});

test('Ein alter Tag, den die Leitung wieder geöffnet hat, bleibt; nach dem Schließen und Zählen geht er beim nächsten Lauf, die Zähler stimmen', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    // Ein Tag aus dem alten Kita-Jahr, am 1.8. 20 Tage alt.
    $tag = loeFertigerTag($nb, '2026-07-12', 'UE3', 10);
    $kinder = loeKinder($nb);
    $nb->wiederOeffnen($tag, zeit('2026-08-01 07:00'));
    $offen = loeKinder($nb);
    wahr($offen !== $kinder, 'Wieder geöffnet: die Zählung ist zurückgenommen');
    $nb->schliessen(zeit('2026-08-01 07:30'));
    gleich('offen', (string) $nb->tagNachId($tag)['status'], 'Offen: bleibt, obwohl er 20 Tage her ist und aus dem alten Kita-Jahr');
    gleich(0, $nb->alteTageLoeschen(zeit('2026-08-01 07:30')), 'Auch ein Lauf von Hand lässt ihn stehen');
    // Nicht gezählt, aber zu: bleibt auch (so in der Tabelle gesetzt, um es zu zeigen)
    loeDb($nb)->exec("UPDATE tage SET status = 'geschlossen' WHERE id = " . $tag);
    gleich(0, $nb->alteTageLoeschen(zeit('2026-08-01 07:30')), 'Zu, aber nicht gezählt: bleibt');
    loeDb($nb)->exec("UPDATE tage SET status = 'offen' WHERE id = " . $tag);
    gleich($offen, loeKinder($nb));
    // Um 18 Uhr schließt er und zählt; das Löschen ist heute schon gelaufen.
    gleich(1, $nb->schliessen(zeit('2026-08-01 18:30')));
    gleich(1, (int) $nb->tagNachId($tag)['gezaehlt']);
    gleich($kinder, loeKinder($nb), 'Neu gezählt: wie vor dem Öffnen');
    $nb->schliessen(zeit('2026-08-02 06:00'));
    gleich(null, $nb->tagNachId($tag), 'Beim nächsten Lauf ist er weg');
    gleich($kinder, loeKinder($nb), 'Die Zähler stimmen');
});

test('Kommentare und Gelb (14 Tage): vor der Grenze weg, ab der Grenze und künftige bleiben; Abwesenheiten mitten im Kita-Jahr bleiben alle', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 3, 3, 3);
    $jetzt = zeit('2026-12-02 07:00');
    foreach (['2026-11-17', '2026-11-18', '2026-12-10'] as $datum) {
        $nb->kommentarAnlegen($datum, 'Leitung', 'Kommentar vom ' . $datum, zeit('2026-11-17 07:00'));
    }
    $kind = $ids['eulen'][0];
    $weg = $nb->abwesenheitAnlegen($kind, '2026-11-01', '2026-11-17');
    $bleibt = $nb->abwesenheitAnlegen($kind, '2026-11-10', '2026-11-18');
    $kuenftig = $nb->abwesenheitAnlegen($ids['igel'][0], '2026-12-10', '2026-12-12');
    foreach (['2026-11-17', '2026-11-18', '2026-12-10'] as $datum) {
        $nb->setzeGelb($datum, true, 'Hinweis ' . $datum, '2026-11-17');
    }
    $nb->schliessen($jetzt);
    gleich([], $nb->kommentare('2026-11-17'), 'Kommentar vom 17.11.: weg');
    gleich(0, loeAnzahl($nb, "SELECT COUNT(*) FROM kommentare WHERE datum = '2026-11-17'"), 'auch nicht nur versteckt');
    gleich(1, count($nb->kommentare('2026-11-18')), 'Kommentar vom 18.11.: da');
    gleich(1, count($nb->kommentare('2026-12-10')), 'Künftiger Kommentar: da');
    $abwesend = array_map('intval', array_column(loeZeilen($nb, 'SELECT id FROM abwesenheiten ORDER BY id'), 'id'));
    // Abwesenheiten gehen erst mit dem Stichtag, nicht nach 14 Tagen.
    gleich([$weg, $bleibt, $kuenftig], $abwesend, 'Abwesenheit bis 17.11., bis 18.11. und künftige: alle da');
    gleich(null, $nb->gelbAm('2026-11-17'), 'Gelb vom 17.11.: weg');
    gleich('Hinweis 2026-11-18', $nb->gelbAm('2026-11-18'), 'Gelb vom 18.11.: da');
    gleich('Hinweis 2026-12-10', $nb->gelbAm('2026-12-10'), 'Künftiges Gelb: da');
});

test('IP-Frist (14 Tage): die IP an einem Schritt von vor 14 Tagen steht noch da, die von vor 15 Tagen ist leer; nur die Leitung sieht sie', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    // Ein Tag im Voraus: er bleibt offen und wird nicht gelöscht.
    $tag = $nb->ausloesen('2026-12-20', 'UE3', 10, zeit('2026-11-16 07:00'));
    $sicher = mitPlatz($nb, $tag, 'sicher');
    $nb->schritt($tag, $sicher[0], 'abgabe', 'eltern', zeit('2026-11-17 07:40'), LOE_IP_A);
    $nb->schritt($tag, $sicher[1], 'abgabe', 'eltern', zeit('2026-11-18 07:40'), LOE_IP_B);
    $jetzt = zeit('2026-12-02 07:30');
    $nb->schliessen($jetzt);
    $ips = array_column(loeZeilen($nb, 'SELECT kind_id, ip FROM verlauf ORDER BY id'), 'ip');
    gleich([null, LOE_IP_B], $ips, 'Vor 15 Tagen: leer; vor 14 Tagen: noch da');
    gleich(2, count($nb->verlauf($tag)), 'Beide Schritte stehen noch (der Tag ist nicht gelöscht)');
    $seite = loeAnsicht($nb, $jetzt)->adminTag('2026-12-20', '2026-12-02', null);
    enthaelt('· IP ' . LOE_IP_B, $seite, 'Die Leitung sieht die IP noch');
    enthaeltNicht(LOE_IP_A, $seite, 'Die alte IP ist weg');
});

test('Ein Tag von vor 10 Tagen: die Leitung erreicht ihn über „Letzte Tage“ (mehr als 8 Daten); Wieder-Öffnen und „Rückgängig“ gehen dort', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tage = [];
    for ($i = 13; $i >= 0; $i--) {
        $datum = loePlus('2026-12-02', -$i);
        $tage[$datum] = loeFertigerTag($nb, $datum, 'UE3', 10);
    }
    $jetzt = zeit('2026-12-02 19:00');
    $nb->schliessen($jetzt);
    $alt = '2026-11-22';
    $tag = $tage[$alt];
    wahr($nb->tagNachId($tag) !== null, 'Der Tag von vor 10 Tagen ist da');
    $ansicht = loeAnsicht($nb, $jetzt);
    $seite = $ansicht->adminTag('2026-12-02', '2026-12-02', null);
    wahr(count($nb->letzteDaten()) > 8, 'Mehr als 8 Daten');
    foreach (array_keys($tage) as $datum) {
        enthaelt('href="/admin?seite=tag&amp;datum=' . $datum . '"', $seite, 'Letzte Tage: ' . $datum);
    }
    enthaelt(e(Ansicht::alteTageSatz()), $seite, 'Der Satz zu den alten Tagen');
    enthaelt('am 1. August von selbst', Ansicht::alteTageSatz(), 'der Stichtag im Satz');
    enthaeltNicht('Ältere Tage', $seite, 'Alle Tage sind jünger als 14 Tage: kein Link');

    // „Rückgängig“ und Wieder-Öffnen wie immer
    $kinder = loeKinder($nb);
    $verlauf = $nb->verlauf($tag);
    $nb->zurueck((int) $verlauf[0]['id'], 'leitung', [], $jetzt);
    wahr(loeKinder($nb) !== $kinder, '„Rückgängig“ ändert die Zählung sofort');
    $nb->wiederOeffnen($tag, $jetzt);
    gleich('offen', (string) $nb->tagNachId($tag)['status']);
    $nb->sperren($tag, $jetzt);
    gleich(1, (int) $nb->tagNachId($tag)['gezaehlt']);
    $seite = $ansicht->adminTag($alt, '2026-12-02', null);
    enthaelt('<h2>Verlauf</h2>', $seite);
    enthaelt('zurückgenommen', $seite);
});

// -------------------------------------------------- Die Vergabe bleibt gleich

/** Tage über fünf Wochen bis zum 30.7. in allen drei Arten der Vergabe, mit Schritten der Eltern und der Leitung (vor dem Stichtag). */
function loeSzenario(Notbetreuung $nb): void
{
    $nb->setzeZufall(loeZufall());
    beispielKinder($nb, 5, 5, 9);
    $arten = ['sofort', 'losen', 'reihe'];
    for ($i = 0; $i < 32; $i++) {
        if ($i % 7 >= 5) {
            continue; // Wochenende
        }
        $datum = loePlus('2026-06-29', $i); // ein Montag; der letzte Tag ist der 30.7.
        $art = $arten[$i % 3];
        $nb->setzeVergabe($art, 30);
        foreach (['U3' => 3 + $i % 3, 'UE3' => 4 + $i % 4] as $bereich => $plaetze) {
            if (($i + strlen($bereich)) % 5 === 0) {
                continue; // nicht jeden Tag in jedem Bereich
            }
            $tag = $nb->ausloesen($datum, $bereich, $plaetze, zeit($datum . ' 07:00'), $art === 'sofort' ? null : $datum . ' 07:30');
            try {
                if ($art !== 'sofort') {
                    foreach (array_slice(mitPlatz($nb, $tag, 'ohne'), 0, 3) as $k => $kind) {
                        $nb->anmelden($tag, $kind, zeit($datum . ' 07:1' . $k), LOE_IP_A);
                    }
                    $nb->jetztVergeben($tag, zeit($datum . ' 07:31'));
                }
                $sicher = mitPlatz($nb, $tag, 'sicher');
                $nb->schritt($tag, $sicher[$i % count($sicher)], 'abgabe', 'eltern', zeit($datum . ' 07:40'), LOE_IP_B);
                $nb->schritt($tag, mitPlatz($nb, $tag, 'ohne')[0], 'notplatz', 'eltern', zeit($datum . ' 07:41'), LOE_IP_B);
                if ($i % 4 === 1) {
                    $nb->schritt($tag, mitPlatz($nb, $tag)[0], 'streichen', 'leitung', zeit($datum . ' 10:00'));
                }
            } catch (Hinweis $e) {
                // in beiden Datenbanken genau gleich
            }
            $nb->sperren($tag, zeit($datum . ' 18:00'));
        }
    }
}

/**
 * Ein neuer Tag in beiden Bereichen: Plätze in der Reihenfolge der Vergabe, Anmeldungen mit Rang.
 *
 * @return array<string,array<string,mixed>>
 */
function loeNeuerTag(Notbetreuung $nb, string $datum, string $art): array
{
    $nb->setzeVergabe($art, 30);
    $nb->setzeZufall(loeZufall());
    $ergebnis = [];
    foreach (['U3' => 5, 'UE3' => 6] as $bereich => $plaetze) {
        $tag = $nb->ausloesen($datum, $bereich, $plaetze, zeit($datum . ' 07:00'), $art === 'sofort' ? null : $datum . ' 07:30');
        if ($art !== 'sofort') {
            foreach (array_slice(mitPlatz($nb, $tag, 'ohne'), 0, 4) as $k => $kind) {
                $nb->anmelden($tag, $kind, zeit($datum . ' 07:1' . $k));
            }
            $nb->jetztVergeben($tag, zeit($datum . ' 07:31'));
        }
        $ergebnis[$bereich] = [
            'plaetze' => loeZeilen($nb, 'SELECT kind_id, art, status FROM plaetze WHERE tag_id = ? ORDER BY id', [$tag]),
            'anmeldungen' => loeZeilen($nb, 'SELECT kind_id, status, rang FROM anmeldungen WHERE tag_id = ? ORDER BY id', [$tag]),
        ];
    }
    return $ergebnis;
}

test('Die Vergabe bleibt gleich: zwei gleiche Datenbanken, eine löscht (einen Teil, dann alle Tage); Zähler, letzter Platz und Reihenfolge des nächsten Tages gleich, in allen drei Arten', function (): void {
    foreach (['sofort', 'losen', 'reihe'] as $art) {
        // Der Lauf am Stichtag löscht einen Teil (Schonfrist), einer im nächsten Kita-Jahr alle.
        foreach (['2026-' . Notbetreuung::KITA_JAHR_BEGINN => 'ein Teil', '2027-08-20' => 'alle'] as $neu => $wie) {
            $mit = neueApp();
            $ohne = neueApp();
            loeSzenario($mit);
            loeSzenario($ohne);
            gleich(loeKinder($ohne), loeKinder($mit), 'Vorher gleich');
            $geloescht = $mit->alteTageLoeschen(zeit($neu . ' 06:00'));
            $rest = loeAnzahl($mit, 'SELECT COUNT(*) FROM tage');
            wahr($geloescht > 10, $art . ', ' . $wie . ': viele Tage gelöscht');
            if ($wie === 'alle') {
                gleich(0, $rest, $art . ': kein einziger Tag mehr da');
            } else {
                wahr($rest > 5, $art . ': ein Teil bleibt');
            }
            gleich(loeKinder($ohne), loeKinder($mit), $art . ', ' . $wie . ': Zähler und letzter Platz gleich');
            $a = loeNeuerTag($ohne, $neu, $art);
            $b = loeNeuerTag($mit, $neu, $art);
            gleich($a, $b, $art . ', ' . $wie . ': Reihenfolge und Vergabe des nächsten Tages gleich');
            gleich(loeKinder($ohne), loeKinder($mit), $art . ', ' . $wie . ': auch danach gleich');
            // Ein Kind, das nach dem Löschen neu kommt, startet mit dem Durchschnitt seines Bereichs.
            foreach ([$mit, $ohne] as $nb) {
                $gruppe = (int) $nb->kinder('U3')[0]['gruppe_id'];
                $schnitt = $nb->durchschnitt('U3');
                $neuesKind = $nb->kindAnlegen('Holunder', '', $gruppe);
                gleich($schnitt, zaehler($nb, $neuesKind), $art . ', ' . $wie . ': neues Kind mit dem Durchschnitt');
            }
            gleich(loeKinder($ohne), loeKinder($mit), $art . ', ' . $wie . ': das neue Kind gleich in beiden');
        }
    }
});

test('Alte Werte der früheren Hälfte (Kinder mit B, Tage mit B vorn, die gemerkte Einstellung) laufen ohne Änderung weiter; ein neues Kind lässt sich anlegen', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 4, 4, 4);
    $aufbau = loeZeilen($nb, "SELECT name, sql FROM sqlite_master ORDER BY name");
    // Der ältere Stand: Kinder mit B, ein fertiger Tag mit B vorn, die gemerkte Hälfte je Bereich.
    foreach ([$ids['eulen'][1], $ids['eulen'][3], $ids['igel'][1], $ids['fuechse'][0]] as $id) {
        sqlTun($nb, "UPDATE kinder SET haelfte = 'B' WHERE id = ?", [$id]);
    }
    $alt = $nb->ausloesen('2026-07-10', 'U3', 3, zeit('2026-07-10 07:00'));
    sqlTun($nb, "UPDATE tage SET haelfte_vorn = 'B' WHERE id = ?", [$alt]);
    $nb->sperren($alt, zeit('2026-07-10 18:00'));
    sqlTun($nb, "INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('haelfte_vorn_U3', '2026-06-01 B')");

    // Auslösen, Ändern, Anlegen und Löschen laufen weiter.
    $tag = $nb->ausloesen('2026-07-13', 'U3', 5, zeit('2026-07-13 07:00'));
    gleich(5, count(mitPlatz($nb, $tag, 'sicher')));
    gleich('A', (string) $nb->tagNachId($tag)['haelfte_vorn'], 'ein neuer Tag bekommt in der alten Spalte A');
    gleich('B', (string) $nb->tagNachId($alt)['haelfte_vorn'], 'der alte Tag bleibt, wie er ist');
    $kind = (array) $nb->kind($ids['eulen'][1]);
    $nb->kindAendern($ids['eulen'][1], 'Wacholder', '', (int) $kind['gruppe_id'], true);
    gleich('Wacholder', (string) $nb->kind($ids['eulen'][1])['vorname']);
    gleich('B', (string) $nb->kind($ids['eulen'][1])['haelfte'], 'Ändern lässt den alten Wert stehen');
    $neu = $nb->kindAnlegen('Holunder', '', (int) $kind['gruppe_id']);
    gleich('A', (string) $nb->kind($neu)['haelfte'], 'ein neues Kind: die alte Spalte ist gefüllt');
    $nb->sperren($tag, zeit('2026-07-13 18:00'));
    gleich(2, $nb->alteTageLoeschen(zeit('2026-08-20 06:00')), 'die alten Tage gehen wie bisher');
    gleich('2026-06-01 B', $nb->einstellung('haelfte_vorn_U3'), 'die gemerkte Einstellung bleibt einfach liegen');
    gleich('B', (string) $nb->kind($ids['igel'][1])['haelfte']);
    $tag2 = $nb->ausloesen('2026-08-21', 'U3', 5, zeit('2026-08-21 07:00'));
    gleich(5, count(mitPlatz($nb, $tag2, 'sicher')));
    gleich($aufbau, loeZeilen($nb, "SELECT name, sql FROM sqlite_master ORDER BY name"), 'Der Aufbau der Datenbank ist unverändert');

    // Die Seiten der Leitung zeigen keine Hälfte.
    $ansicht = loeAnsicht($nb, zeit('2026-08-21 09:00'));
    foreach (['Tag' => $ansicht->adminTag('2026-08-21', '2026-08-21', null), 'Kinder' => $ansicht->adminKinder(null)] as $name => $seite) {
        enthaelt('Wacholder', $seite, $name);
        wahr(mb_stripos($seite, 'hälfte') === false && stripos($seite, 'haelfte') === false, $name . ': keine Hälfte auf der Seite');
    }
});

test('Wieder-Öffnen eines jüngeren Tages nach dem Löschen: der letzte Platz wird gleich zurückgerechnet wie ohne Löschen', function (): void {
    $mit = neueApp();
    $ohne = neueApp();
    foreach ([$mit, $ohne] as $nb) {
        beispielKinder($nb, 2, 2, 1);
        // Der alte Tag zählt erst, nachdem der jüngere gezählt ist: geöffnet und später wieder gesperrt.
        // Der alte Tag aus dem alten Kita-Jahr, der jüngere in der Schonfrist am 1.8.
        $alt = $nb->ausloesen('2026-07-02', 'U3', 4, zeit('2026-07-02 07:00'));
        $nb->sperren($alt, zeit('2026-07-02 18:00'));
        $nb->wiederOeffnen($alt, zeit('2026-07-24 09:00'));
        $jung = $nb->ausloesen('2026-07-25', 'U3', 4, zeit('2026-07-25 07:00'));
        $nb->sperren($jung, zeit('2026-07-25 18:00'));
        $nb->sperren($alt, zeit('2026-07-25 19:00'));
    }
    gleich(1, $mit->alteTageLoeschen(zeit('2026-08-01 06:00')), 'Der alte Tag ist gelöscht');
    gleich(loeKinder($ohne), loeKinder($mit));
    foreach ([$mit, $ohne] as $nb) {
        $nb->wiederOeffnen((int) $nb->tag('2026-07-25', 'U3')['id'], zeit('2026-08-01 09:00'));
    }
    gleich(loeKinder($ohne), loeKinder($mit), 'Nach dem Wieder-Öffnen: letzter Platz wie ohne Löschen');
    gleich('2026-07-02', (string) $mit->kind(1)['letzter_platz'], 'Der letzte Platz ist der gelöschte Tag');
    foreach ([$mit, $ohne] as $nb) {
        $nb->sperren((int) $nb->tag('2026-07-25', 'U3')['id'], zeit('2026-08-01 10:00'));
    }
    gleich(loeKinder($ohne), loeKinder($mit), 'Wieder gesperrt: gleich');
});

// ------------------------------------------------- Stichtag 1.8.

/** @return array<int,string> die Daten, die es noch gibt, aufsteigend */
function loeDaten(Notbetreuung $nb): array
{
    return array_column(loeZeilen($nb, 'SELECT DISTINCT datum FROM tage ORDER BY datum'), 'datum');
}

/** Der tägliche Lauf mit gestellter Uhr; die Zähler aller Kinder bleiben dabei, wie sie sind. */
function loeLauf(Notbetreuung $nb, string $wann, string $was): void
{
    $vorher = loeKinder($nb);
    $nb->schliessen(zeit($wann));
    gleich($wann, $nb->einstellung('alte_tage_geloescht_am') . substr($wann, 10), $was . ': der Lauf ist gelaufen');
    gleich($vorher, loeKinder($nb), $was . ': Zähler und letzter Platz jedes Kindes wie vor dem Lauf');
}

test('Stichtag auf den Tag: Lauf im Dezember, im März, am 31.7., am 1.8., am 9.8. und am 15.8.; die Zähler bleiben bei jedem Lauf', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $s = Notbetreuung::AUFHEBEN_TAGE;
    $b26 = '2026-' . Notbetreuung::KITA_JAHR_BEGINN;
    $b27 = '2027-' . Notbetreuung::KITA_JAHR_BEGINN;
    $tag = static function (string $datum) use ($nb): string {
        loeFertigerTag($nb, $datum, 'UE3', 10);
        return $datum;
    };

    // Kita-Jahr 2025/26 (zwei Tage im Juli) und der Anfang von 2026/27
    $altesJahr = [$tag(loePlus($b26, -22)), $tag(loePlus($b26, -1))];
    $jahr = [$tag($b26), $tag(loePlus($b26, 2)), $tag(loePlus($b26, 75)), $tag(loePlus($b26, 121))];
    loeLauf($nb, loePlus($b26, 123) . ' 07:00', 'Dezember');
    gleich($jahr, loeDaten($nb), 'Dezember: das alte Kita-Jahr ist weg, vom laufenden fehlt nichts');

    $jahr[] = $tag(loePlus($b26, 163));
    $jahr[] = $tag(loePlus($b26, 212));
    loeLauf($nb, loePlus($b26, 226) . ' 07:00', 'März');
    gleich($jahr, loeDaten($nb), 'März: nichts aus dem laufenden Kita-Jahr weg');

    // Die letzten Tage im Juli 2027
    $vor16 = $tag(loePlus($b27, -$s - 2));
    $vor15 = $tag(loePlus($b27, -$s - 1)); // 17.7.
    $vor14 = $tag(loePlus($b27, -$s));     // 18.7.
    $vor7 = $tag(loePlus($b27, -7));       // 25.7.
    $vor2 = $tag(loePlus($b27, -2));       // 30.7.
    $alle = array_merge($jahr, [$vor16, $vor15, $vor14, $vor7, $vor2]);
    loeLauf($nb, loePlus($b27, -1) . ' 19:00', '31.7.');
    gleich($alle, loeDaten($nb), '31.7.: noch jeder fertige Tag seit dem 1.8. des Vorjahres ganz da');
    gleich($b26, loeDaten($nb)[0], '31.7.: der 1.8. des Vorjahres ist der älteste');

    loeLauf($nb, $b27 . ' 07:00', '1.8.');
    gleich([$vor14, $vor7, $vor2], loeDaten($nb), '1.8.: weg ist, was vor dem 1.8. liegt und älter als ' . $s . ' Tage ist; der 18.7. bis 31.7. bleibt');
    // Der Tag vom 25.7. lässt sich am 1.8. noch wieder öffnen und schließen; die Zähler wie vorher.
    $id = (int) $nb->tag($vor7, 'UE3')['id'];
    $kinder = loeKinder($nb);
    $nb->wiederOeffnen($id, zeit($b27 . ' 09:00'));
    gleich('offen', (string) $nb->tagNachId($id)['status'], '25.7.: am 1.8. wieder offen');
    $nb->sperren($id, zeit($b27 . ' 10:00'));
    gleich(1, (int) $nb->tagNachId($id)['gezaehlt']);
    gleich($kinder, loeKinder($nb), '25.7.: wieder gezählt, Zähler wie vorher');

    $neu = [$tag($b27), $tag(loePlus($b27, 1))];
    loeLauf($nb, loePlus($b27, $s - 7 + 1) . ' 07:00', '9.8.');
    gleich(array_merge([$vor2], $neu), loeDaten($nb), '9.8.: der 25.7. ist jetzt weg, der 30.7. noch da');

    loeLauf($nb, loePlus($b27, $s) . ' 07:00', '15.8.');
    gleich($neu, loeDaten($nb), '15.8.: kein fertiger Tag von vor dem 1.8. mehr da; der 1.8. selbst ist da');
    gleich([], array_intersect($altesJahr, loeDaten($nb)));
});

test('Abwesenheiten: eine aus dem laufenden Kita-Jahr bleibt, eine von vor dem letzten 1.8. (älter als die Schonfrist) geht, eine vom 25.7. bis 10.8. bleibt', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 3, 3, 3);
    $kind = $ids['eulen'][0];
    $b26 = '2026-' . Notbetreuung::KITA_JAHR_BEGINN;
    $b27 = '2027-' . Notbetreuung::KITA_JAHR_BEGINN;
    $vorJahr = $nb->abwesenheitAnlegen($kind, '2026-05-04', '2026-05-08');                              // Kita-Jahr 2025/26
    $herbst = $nb->abwesenheitAnlegen($kind, loePlus($b26, 40), loePlus($b26, 44));                    // 2026/27, Herbst
    $ueber = $nb->abwesenheitAnlegen($kind, loePlus($b27, -7), loePlus($b27, 9));                      // 25.7. bis 10.8.2027
    $neuesJahr = $nb->abwesenheitAnlegen($kind, loePlus($b27, 2), loePlus($b27, 5));                   // 2027/28
    $schonfrist = $nb->abwesenheitAnlegen($ids['igel'][0], loePlus($b27, -10), loePlus($b27, -3));     // endet am 29.7.2027
    $abwesend = static function () use ($nb): array {
        return array_map('intval', array_column(loeZeilen($nb, 'SELECT id FROM abwesenheiten ORDER BY id'), 'id'));
    };
    loeLauf($nb, loePlus($b26, 123) . ' 07:00', 'Dezember');
    gleich([$herbst, $ueber, $neuesJahr, $schonfrist], $abwesend(), 'Dezember: nur die aus dem Kita-Jahr davor ist weg');
    loeLauf($nb, $b27 . ' 07:00', '1.8.');
    gleich([$ueber, $neuesJahr, $schonfrist], $abwesend(), '1.8.: die aus dem Herbst ist weg; die bis 29.7. ist noch in der Schonfrist');
    loeLauf($nb, loePlus($b27, 20) . ' 07:00', '21.8.');
    gleich([$ueber, $neuesJahr], $abwesend(), '21.8.: die über den 1.8. reicht und die im neuen Kita-Jahr bleiben');
    wahr(!in_array($vorJahr, $abwesend(), true));
});

test('Kommentar und IP: 14 Tage da, 15 weg; ein Tag von vor 20 Tagen steht nach dem Lauf noch ganz da, nur sein Kommentar und die IP an seinen Schritten sind weg', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $heute = '2026-12-02';
    $s = Notbetreuung::AUFHEBEN_TAGE;
    $alt = loePlus($heute, -20);
    $nb->setzeVergabe('losen', 30);
    $u3 = $nb->ausloesen($alt, 'U3', 12, zeit($alt . ' 07:00'), $alt . ' 07:30');
    foreach (array_slice(mitPlatz($nb, $u3, 'ohne'), 0, 3) as $i => $kind) {
        $nb->anmelden($u3, $kind, zeit($alt . ' 07:1' . $i), LOE_IP_A);
    }
    $nb->jetztVergeben($u3, zeit($alt . ' 07:31'));
    $nb->sperren($u3, zeit($alt . ' 18:00'));
    $nb->setzeVergabe('sofort', 30);
    $ue3 = loeFertigerTag($nb, $alt, 'UE3', 10);
    $kommentare = [];
    foreach ([$alt, loePlus($heute, -$s - 1), loePlus($heute, -$s)] as $datum) {
        $kommentare[$datum] = $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Kommentar vom ' . $datum, zeit($datum . ' 07:45'), LOE_IP_A);
    }
    $vorher = [loeTagZeilen($nb, $u3), loeTagZeilen($nb, $ue3)];
    wahr(count($vorher[0]['anmeldungen']) > 0 && count($vorher[0]['verlauf']) > 0 && count($vorher[1]['verlauf']) > 0, 'Vorher: Anmeldungen und Schritte');
    wahr(strpos(json_encode($vorher), LOE_IP_A) !== false && strpos(json_encode($vorher), LOE_IP_B) !== false, 'Vorher: IPs an Schritten und Anmeldungen');
    // So soll es danach aussehen: alles gleich, nur jede IP leer.
    $erwartet = $vorher;
    foreach ($erwartet as $t => $tabellen) {
        foreach ($tabellen as $tabelle => $zeilen) {
            foreach ($zeilen as $z => $zeile) {
                foreach (Notbetreuung::IP_SPALTEN[$tabelle] ?? [] as $spalte) {
                    $erwartet[$t][$tabelle][$z][$spalte] = null;
                }
            }
        }
    }
    $kinder = loeKinder($nb);
    $nb->schliessen(zeit($heute . ' 07:00'));
    gleich($erwartet, [loeTagZeilen($nb, $u3), loeTagZeilen($nb, $ue3)], 'Der Tag von vor 20 Tagen: Plätze, Anmeldungen und Verlauf ganz da, nur ohne IP');
    gleich($kinder, loeKinder($nb));
    gleich([], $nb->kommentare($alt), 'Sein Kommentar (vor 20 Tagen): weg');
    gleich([], $nb->kommentare(loePlus($heute, -$s - 1)), 'Kommentar von vor 15 Tagen: weg');
    gleich(1, count($nb->kommentare(loePlus($heute, -$s))), 'Kommentar von vor 14 Tagen: da');
    gleich(1, loeAnzahl($nb, 'SELECT COUNT(*) FROM kommentare'), 'Auch nicht nur versteckt');
    $seite = loeAnsicht($nb, zeit($heute . ' 07:00'))->adminTag($alt, $heute, null);
    enthaelt('<h2>Verlauf</h2>', $seite, 'Die Leitung sieht den Verlauf des Tages');
    enthaelt('Platz abgegeben', $seite);
    enthaeltNicht('class="ip"', $seite, 'ohne IP');
});

test('Ein Tag von vor 100 Tagen im selben Kita-Jahr: ansehen und wieder öffnen; ein Kind, das damals abwesend war, bleibt abwesend; die Zähler wie ohne das Wieder-Öffnen', function (): void {
    $heute = '2026-12-02';
    $alt = loePlus($heute, -100);
    $mit = neueApp();
    $ohne = neueApp();
    $kind = 0;
    foreach ([$mit, $ohne] as $nb) {
        // Beide Datenbanken ziehen dasselbe Los.
        $nb->setzeZufall(losQuelle(21));
        $ids = beispielKinder($nb, 6, 6, 6);
        $kind = $ids['eulen'][0];
        $nb->abwesenheitAnlegen($kind, $alt, $alt);
        loeFertigerTag($nb, $alt, 'U3', 4);
        foreach ([40, 20, 10] as $vor) {
            loeFertigerTag($nb, loePlus($heute, -$vor), 'U3', 4);
        }
        $nb->schliessen(zeit($heute . ' 07:00'));
    }
    $tag = (int) $mit->tag($alt, 'U3')['id'];
    $stand = static function (Notbetreuung $nb, int $tagId, int $kindId): string {
        foreach ($nb->uebersicht((array) $nb->tagNachId($tagId))['kinder'] as $k) {
            if ((int) $k['id'] === $kindId) {
                return (string) $k['stand'];
            }
        }
        return '';
    };
    gleich('abwesend', $stand($mit, $tag, $kind), 'Nach dem Lauf: der Tag ist da, das Kind abwesend');
    $seite = loeAnsicht($mit, zeit($heute . ' 09:00'))->adminTag($alt, $heute, null);
    enthaelt('<h2>Verlauf</h2>', $seite, 'Ansehen geht');
    enthaelt('Tag wieder öffnen', $seite, 'Wieder-Öffnen wird angeboten');
    $mit->wiederOeffnen($tag, zeit($heute . ' 09:00'));
    gleich('offen', (string) $mit->tagNachId($tag)['status']);
    gleich('abwesend', $stand($mit, $tag, $kind), 'Wieder offen: das Kind gilt weiter als abwesend');
    wirft(function () use ($mit, $tag, $kind, $heute): void {
        $mit->schritt($tag, $kind, 'notplatz', 'eltern', zeit($heute . ' 09:05'), LOE_IP_A);
    }, 'Abwesend: kein Platz für das Kind');
    $mit->sperren($tag, zeit($heute . ' 09:10'));
    gleich(1, (int) $mit->tagNachId($tag)['gezaehlt']);
    gleich(loeKinder($ohne), loeKinder($mit), 'Zähler und letzter Platz wie ohne das Wieder-Öffnen und Schließen');
});

/** Fertige Tage an jedem Werktag ab $ab in beiden Bereichen, schnell (ohne Schritte); @return int Zahl der Tage je Bereich */
function loeJahr(Notbetreuung $nb, string $ab, int $tage): int
{
    $n = 0;
    for ($d = $ab; $n < $tage; $d = loePlus($d, 1)) {
        if ((int) (new DateTimeImmutable($d))->format('N') >= 6) {
            continue;
        }
        foreach (['U3' => 4, 'UE3' => 6] as $bereich => $plaetze) {
            $tag = $nb->ausloesen($d, $bereich, $plaetze, zeit($d . ' 07:00'));
            $nb->sperren($tag, zeit($d . ' 18:00'));
        }
        $n++;
    }
    return $n;
}

test('„Letzte Tage“: mit 30 Tagen zeigt die Liste zuerst nur die der letzten 14 Tage; über „Ältere Tage“ sind alle erreichbar', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $heute = '2026-12-02';
    $alle = [];
    for ($i = 29; $i >= 0; $i--) {
        $alle[] = loePlus($heute, -$i);
        $t = $nb->ausloesen(end($alle), 'UE3', 10, zeit(end($alle) . ' 07:00'));
        $nb->sperren($t, zeit(end($alle) . ' 18:00'));
    }
    $jetzt = zeit($heute . ' 19:00');
    $nb->schliessen($jetzt);
    gleich(30, count($nb->letzteDaten()), 'Alle 30 Tage sind noch gespeichert');
    $ab = loePlus($heute, -Notbetreuung::AUFHEBEN_TAGE);
    $jung = array_values(array_filter($alle, static fn (string $d): bool => $d >= $ab));
    $aelter = array_values(array_filter($alle, static fn (string $d): bool => $d < $ab));
    gleich(15, count($jung), 'Heute und die 14 Tage davor');
    $ansicht = loeAnsicht($nb, $jetzt);
    $seite = $ansicht->adminTag($heute, $heute, null);
    preg_match('/<p class="leise">Letzte Tage: (.*?)<\/p>/', $seite, $m);
    $links = static function (string $html): array {
        preg_match_all('/datum=(\d{4}-\d{2}-\d{2})"/', $html, $t);
        return $t[1];
    };
    gleich(array_reverse($jung), $links($m[1] ?? ''), 'Zuerst nur die jüngeren, neueste zuerst');
    foreach ($aelter as $d) {
        enthaeltNicht('datum=' . $d . '"', $seite, 'Älterer Tag nicht in der ersten Liste: ' . $d);
    }
    enthaelt('<a href="/admin?seite=tag&amp;datum=' . $heute . '&amp;aeltere=1#aeltere">Ältere Tage (' . count($aelter) . ')</a>', $seite, 'Der Link „Ältere Tage“');
    $seite = $ansicht->adminTag($heute, $heute, null, '', true);
    preg_match('/<p class="leise" id="aeltere">Ältere Tage: (.*?)<\/p>/', $seite, $m);
    gleich(array_reverse($aelter), $links($m[1] ?? ''), 'Über „Ältere Tage“: die übrigen, neueste zuerst');
    foreach ($alle as $d) {
        enthaelt('href="/admin?seite=tag&amp;datum=' . $d . '"', $seite, 'Erreichbar: ' . $d);
    }
    enthaelt(e(Ansicht::alteTageSatz()), $seite, 'Der Hinweis mit dem Stichtag steht darunter');
});

test('Ein ganzes Jahr an Tagen: die Seiten der Leitung laden mit 250 Tagen je Bereich ohne Fehler und schnell', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $b26 = '2026-' . Notbetreuung::KITA_JAHR_BEGINN;
    gleich(250, loeJahr($nb, $b26, 250));
    $jetzt = zeit('2027-07-30 19:00');
    $nb->schliessen($jetzt);
    gleich(500, loeAnzahl($nb, 'SELECT COUNT(*) FROM tage'), 'Am 30.7. sind alle Tage des Kita-Jahres noch da');
    $ansicht = loeAnsicht($nb, $jetzt);
    $zeiten = [];
    foreach ([
        'tag' => static fn (): string => $ansicht->adminTag('2027-07-30', '2027-07-30', null),
        'tag, ältere' => static fn (): string => $ansicht->adminTag('2027-07-30', '2027-07-30', null, '', true),
        'tag, alter Tag' => static fn (): string => $ansicht->adminTag('2026-09-01', '2027-07-30', null),
        'kinder' => static fn (): string => $ansicht->adminKinder(null),
        'kalender' => static fn (): string => $ansicht->adminKalender('2027-07-30', null),
    ] as $name => $seite) {
        $start = microtime(true);
        $html = $seite();
        $zeiten[$name] = microtime(true) - $start;
        if ($name === 'tag, ältere') {
            gleich(250, substr_count($html, 'href="/admin?seite=tag&amp;datum='), 'Über „Ältere Tage“: alle 250 Daten verlinkt');
        }
        enthaelt('</html>', $html, $name . ': ganz geladen');
        wahr(strlen($html) > 2000, $name . ': mit Inhalt (' . strlen($html) . ' Zeichen)');
        wahr($zeiten[$name] < 1.0, $name . ': unter einer Sekunde (' . round($zeiten[$name], 3) . ' s)');
    }
    echo '        Zeiten mit 2 x 250 Tagen: ' . implode(', ', array_map(static fn (string $n, float $z): string => $n . ' ' . round($z * 1000, 1) . ' ms', array_keys($zeiten), $zeiten)) . "\n";
});

// ------------------------------------------------------ Ein Kind ganz löschen

/** Alles, was in der Datenbank steht, als ein Text (für die Suche nach einem Namen). */
function loeAlles(Notbetreuung $nb): string
{
    $text = '';
    foreach (loeZeilen($nb, "SELECT name FROM sqlite_master WHERE type = 'table'") as $tabelle) {
        $text .= json_encode(loeZeilen($nb, 'SELECT * FROM "' . $tabelle['name'] . '"'), JSON_UNESCAPED_UNICODE) . "\n";
    }
    return $text;
}

test('Kind ganz löschen: weg in allen Tabellen, der Vorname steht nirgends mehr; Zähler der anderen gleich, auch nach Wieder-Öffnen und Schließen eines Tages, an dem es einen Platz hatte', function (): void {
    $mit = neueApp();
    $ohne = neueApp();
    $kind = 0;
    foreach ([$mit, $ohne] as $nb) {
        // Beide Datenbanken ziehen dasselbe Los.
        $nb->setzeZufall(losQuelle(5)); // Wacholder bekommt am 25.11. einen sicheren Platz
        $ids = beispielKinder($nb, 4, 4, 2);
        $nb->kindAendern($ids['eulen'][2], 'Wacholder', '', (int) $nb->kind($ids['eulen'][2])['gruppe_id'], true);
        $kind = $ids['eulen'][2];
        foreach (['2026-11-25', '2026-11-27'] as $datum) {
            $nb->setzeVergabe('losen', 30);
            $tag = $nb->ausloesen($datum, 'U3', 4, zeit($datum . ' 07:00'), $datum . ' 07:30');
            if (!in_array($kind, mitPlatz($nb, $tag), true)) {
                $nb->anmelden($tag, $kind, zeit($datum . ' 07:10'), LOE_IP_A);
            }
            $nb->jetztVergeben($tag, zeit($datum . ' 07:31'));
            if (in_array($kind, mitPlatz($nb, $tag), true)) {
                // Wacholder gibt den Platz direkt an ein Kind ohne Platz weiter, dann bekommt es wieder einen.
                $an = mitPlatz($nb, $tag, 'ohne')[0];
                $nb->weitergeben($tag, $kind, $an, 'eltern', zeit($datum . ' 07:40'), LOE_IP_A);
                $nb->schritt($tag, $an, 'abgabe', 'eltern', zeit($datum . ' 07:41'), LOE_IP_B);
                $nb->schritt($tag, $kind, 'notplatz', 'eltern', zeit($datum . ' 07:42'), LOE_IP_A);
            }
            $nb->kommentarAnlegen($datum, 'Eltern von Wacholder', 'Danke!', zeit($datum . ' 07:43'));
            $nb->kommentarAnlegen($datum, 'Eltern von E01 und Wacholder', 'Wir kommen später.', zeit($datum . ' 07:44'));
            $nb->sperren($tag, zeit($datum . ' 18:00'));
        }
        $nb->abwesenheitAnlegen($kind, '2026-12-10', '2026-12-11');
        $kindDaten = (array) $nb->kind($kind);
        $nb->kindAendern($kind, 'Wacholder', '', (int) $kindDaten['gruppe_id'], false);
    }
    wahr(strpos(loeAlles($mit), 'Wacholder') !== false, 'Vorher steht der Name in der Datenbank');
    wahr(loeAnzahl($mit, 'SELECT COUNT(*) FROM verlauf WHERE kind_id = ?', [$kind]) > 0, 'Vorher hat das Kind Schritte');
    wahr(loeAnzahl($mit, 'SELECT COUNT(*) FROM plaetze WHERE kind_id = ? AND gezaehlt = 1', [$kind]) > 0, 'und gezählte Plätze');

    $mit->kindLoeschen($kind);

    gleich(null, $mit->kind($kind), 'Das Kind ist weg');
    foreach (['plaetze', 'anmeldungen', 'verlauf', 'abwesenheiten'] as $tabelle) {
        gleich(0, loeAnzahl($mit, 'SELECT COUNT(*) FROM ' . $tabelle . ' WHERE kind_id = ?', [$kind]), $tabelle . ': keine Zeile mehr');
    }
    gleich(false, strpos(loeAlles($mit), 'Wacholder'), 'Der Vorname steht in keiner Tabelle mehr');
    gleich(['Eltern', 'Eltern von E01', 'Eltern', 'Eltern von E01'], array_column(loeZeilen($mit, 'SELECT von FROM kommentare ORDER BY id'), 'von'), 'Am Kommentar steht er nicht mehr');
    gleich(['Danke!', 'Wir kommen später.', 'Danke!', 'Wir kommen später.'], array_column(loeZeilen($mit, 'SELECT text FROM kommentare ORDER BY id'), 'text'), 'Der Text bleibt');
    $andere = static function (Notbetreuung $nb) use ($kind): array {
        return array_values(array_filter(loeKinder($nb), static fn (array $k): bool => (int) $k['id'] !== $kind));
    };
    gleich($andere($ohne), $andere($mit), 'Die Zähler der anderen sind gleich');
    gleich(
        array_column(loeZeilen($ohne, 'SELECT gezaehlt FROM tage ORDER BY id'), 'gezaehlt'),
        array_column(loeZeilen($mit, 'SELECT gezaehlt FROM tage ORDER BY id'), 'gezaehlt'),
        'Die Zählung der Tage bleibt'
    );

    // Der Verlauf der anderen Kinder an diesem Tag bleibt lesbar
    $tag = (int) $mit->tag('2026-11-25', 'U3')['id'];
    $seite = loeAnsicht($mit, zeit('2026-11-28 09:00'))->adminTag('2026-11-25', '2026-11-28', null);
    enthaelt('<h2>Verlauf</h2>', $seite);
    enthaelt('Platz direkt bekommen', $seite, 'Das andere Kind hat den Platz bekommen (ohne Namen des gelöschten)');
    enthaeltNicht('Wacholder', $seite);
    // „Rückgängig“ an dem halben Weitergeben: ein freundlicher Hinweis, kein Fehler
    foreach ($mit->verlauf($tag) as $eintrag) {
        if ((string) $eintrag['aktion'] === 'erhalten') {
            wirft(function () use ($mit, $eintrag): void {
                $mit->zurueck((int) $eintrag['id'], 'leitung', [], zeit('2026-11-28 09:00'));
            }, 'Halbes Weitergeben');
        }
    }

    // Den Tag wieder öffnen und schließen: die Zähler der anderen wie ohne das Löschen
    foreach (['2026-11-25', '2026-11-27'] as $datum) {
        foreach ([$mit, $ohne] as $nb) {
            $id = (int) $nb->tag($datum, 'U3')['id'];
            $nb->wiederOeffnen($id, zeit('2026-11-28 09:00'));
        }
        gleich($andere($ohne), $andere($mit), $datum . ' wieder offen: gleich');
        foreach ([$mit, $ohne] as $nb) {
            $nb->schliessen(zeit('2026-11-28 18:30'));
        }
        gleich($andere($ohne), $andere($mit), $datum . ' wieder geschlossen: gleich');
    }
});

test('Kind ganz löschen: nicht bei einem Kind auf der Liste, nicht bei einem Platz oder einer Anmeldung an einem Tag, der noch nicht gezählt ist', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 3, 3, 3);
    $kind = $ids['eulen'][0];
    $meldung = '';
    try {
        $nb->kindLoeschen($kind);
    } catch (Hinweis $e) {
        $meldung = $e->getMessage();
    }
    wahr(strpos($meldung, 'steht noch auf der Liste') !== false, 'Freundlicher Hinweis: ' . $meldung);
    wahr($nb->kind($kind) !== null);

    // Platz an einem offenen Tag, dann ausgetragen
    $tag = $nb->ausloesen('2026-12-03', 'U3', 8, zeit('2026-12-02 07:00'));
    if (!in_array($kind, mitPlatz($nb, $tag), true)) {
        $nb->schritt($tag, $kind, 'notplatz', 'leitung', zeit('2026-12-02 07:10'));
    }
    gleich(true, in_array($kind, mitPlatz($nb, $tag), true));
    $nb->kindAendern($kind, 'E01', '', (int) $nb->kind($kind)['gruppe_id'], false);
    $meldung = '';
    try {
        $nb->kindLoeschen($kind);
    } catch (Hinweis $e) {
        $meldung = $e->getMessage();
    }
    wahr(strpos($meldung, 'nicht geschlossen') !== false && strpos($meldung, '03.12.') !== false, 'Freundlicher Hinweis mit dem Tag: ' . $meldung);
    wahr($nb->kind($kind) !== null);
    // Anmeldung an einem offenen Tag
    $nb->sperren($tag, zeit('2026-12-03 18:00'));
    $nb->setzeVergabe('losen', 60);
    $tag2 = $nb->ausloesen('2026-12-04', 'U3', 2, zeit('2026-12-03 19:00'), '2026-12-04 07:00');
    $ohneP = mitPlatz($nb, $tag2, 'ohne');
    // Ein anderes Kind, das bleibt (wer ohne Platz ist, entscheidet bei Gleichstand das Los).
    $kind2 = array_values(array_diff(array_slice($ids['eulen'], 1), [$ohneP[0]]))[0];
    $nb->anmelden($tag2, $ohneP[0], zeit('2026-12-03 19:10'));
    $nb->kindAendern($ohneP[0], (string) $nb->kind($ohneP[0])['vorname'], '', (int) $nb->kind($ohneP[0])['gruppe_id'], false);
    wirft(function () use ($nb, $ohneP): void {
        $nb->kindLoeschen($ohneP[0]);
    }, 'Anmeldung an einem offenen Tag');
    // Ist der Tag gesperrt und gezählt, geht es.
    $nb->sperren($tag2, zeit('2026-12-04 08:00'));
    $nb->kindLoeschen($kind);
    $nb->kindLoeschen($ohneP[0]);
    gleich(null, $nb->kind($kind));
    gleich(null, $nb->kind($ohneP[0]));
    wahr($nb->kind($kind2) !== null, 'Andere Kinder bleiben');
});

test('Gelöschtes steht nicht mehr lesbar in der Datei (secure_delete): alte Tage, Kommentare und ein ganz gelöschtes Kind', function (): void {
    $ordner = sys_get_temp_dir() . '/nb-loeschen-datei-' . bin2hex(random_bytes(6)); // Wegwerf-Ordner nur für diesen Test
    mkdir($ordner, 0700);
    $datei = $ordner . '/app.sqlite';
    $nb = new Notbetreuung(nb_db_oeffnen($datei));
    $ids = beispielKinder($nb, 6, 6, 10);
    $gruppe = (int) $nb->kind($ids['eulen'][0])['gruppe_id'];
    $kind = $nb->kindAnlegen('Wacholderbeere', '', $gruppe);
    $marken = ['Wacholderbeere'];
    for ($i = 0; $i < 6; $i++) {
        $datum = loePlus('2026-07-01', $i); // aus dem alten Kita-Jahr
        loeFertigerTag($nb, $datum, 'U3', 12);
        $text = 'Altkommentar-' . $i . '-Holunderblüte';
        $nb->kommentarAnlegen($datum, 'Eltern von Wacholderbeere', $text, zeit($datum . ' 07:45'), LOE_IP_A);
        $marken[] = $text;
    }
    $nb->kindAendern($kind, 'Wacholderbeere', '', $gruppe, false);
    $nb = null;
    $lesbar = static function () use ($datei, $marken): array {
        $roh = (string) file_get_contents($datei);
        return array_values(array_filter($marken, static fn (string $m): bool => strpos($roh, $m) !== false));
    };
    gleich($marken, $lesbar(), 'Vorher stehen Name und Kommentare lesbar in der Datei');
    $nb = new Notbetreuung(nb_db_oeffnen($datei));
    gleich(6, $nb->alteTageLoeschen(zeit('2026-08-01 06:00')), 'Alle alten Tage gelöscht');
    $nb->kindLoeschen($kind);
    $nb = null;
    gleich([], $lesbar(), 'Nichts davon steht noch lesbar in der Datei');
    gleich([$datei], glob($datei . '*'), 'Keine Begleit-Datei bleibt liegen');
    unlink($datei); // nur der eigene Wegwerf-Ordner dieses Tests
    rmdir($ordner);
});

// ------------------------------------------------------------------ Seiten

$cgi = seitenCgi();
if ($cgi === null) {
    test('Die Seitentests von test_tage_loeschen', static function (): void {
        uebersprungen('php-cgi fehlt');
    });
    return;
}

test('Seiten: ohne einen einzigen Tag laden die Seiten der Leitung (auch ein altes Datum), der Eltern und der Technik; alte Tage verschwinden beim ersten Aufruf', function () use ($cgi): void {
    $app = new SeitenApp($cgi);
    file_put_contents($app->ordner . '/env', 'TECHNIK_PASSWORT=' . LOE_TECHNIK_PASSWORT . "\n", FILE_APPEND);
    $nb = $app->nb();
    beispielKinder($nb, 3, 3, 3);
    // Ein Tag vor der Grenze (altes Kita-Jahr, älter als die Schonfrist), gleich an welchem Tag der Test läuft.
    $alt = loePlus(Notbetreuung::tageGrenze(nb_jetzt()), -1);
    foreach (['U3', 'UE3'] as $bereich) {
        $tag = $nb->ausloesen($alt, $bereich, 3, zeit($alt . ' 07:00'));
        $nb->sperren($tag, zeit($alt . ' 18:00'));
    }
    $nb = null;
    $app->anmelden('l');
    gleich(0, loeAnzahl($app->nb(), 'SELECT COUNT(*) FROM tage'), 'Beim ersten Aufruf sind die alten Tage gelöscht');
    foreach (['/admin', '/admin?seite=tag&datum=' . $alt, '/admin?seite=kinder', '/admin?seite=kalender', '/admin?seite=einstellungen'] as $adresse) {
        $seite = $app->anfrage('l', 'GET', $adresse);
        gleich(200, $seite['status'], $adresse);
    }
    $seite = $app->anfrage('l', 'GET', '/admin');
    enthaelt(e(Ansicht::alteTageSatz()), $seite['text'], 'Der Satz steht auch ohne Tage da');
    enthaeltNicht('Letzte Tage:', $seite['text'], 'Keine Liste ohne Tage');
    $eltern = $app->anfrage('e', 'GET', '/');
    gleich(200, $eltern['status']);
    enthaelt('<h1>Notbetreuung</h1>', $eltern['text']);
    $technik = $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => LOE_TECHNIK_PASSWORT]);
    gleich(200, $technik['status'], 'Technik ohne einen einzigen Tag');
});

test('Seiten: die Leitung löscht ein ausgetragenes Kind mit Häkchen; nicht ohne Formular-Schutz, nicht ein Kind auf der Liste; Eltern und Technik können es nicht; danach läuft die App weiter', function () use ($cgi): void {
    $app = new SeitenApp($cgi);
    file_put_contents($app->ordner . '/env', 'TECHNIK_PASSWORT=' . LOE_TECHNIK_PASSWORT . "\n", FILE_APPEND);
    $nb = $app->nb();
    $ids = beispielKinder($nb, 3, 3, 3);
    $weg = $ids['eulen'][1];
    $bleibt = $ids['eulen'][2];
    $gruppe = (int) $nb->kind($weg)['gruppe_id'];
    $nb->kindAendern($weg, 'Wacholder', '', $gruppe, false);
    $heute = nb_jetzt()->format('Y-m-d');
    $nb->ausloesen($heute, 'UE3', 2, zeit($heute . ' 07:00')); // damit die Eltern-Seite Formulare hat
    $nb = null;
    $app->anmelden('l');
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kinder')['text'];
    gleich(1, substr_count($seite, '>Ganz löschen</button>'), 'Der Knopf nur beim ausgetragenen Kind');
    enthaelt('Wacholder ganz löschen: der Vorname, der Zähler, die Abwesenheiten und alle Plätze und Schritte bei den Tagen sind dann weg. Das lässt sich nicht zurückholen.', $seite, 'Rückfrage in einfachen Worten');

    // Ohne gültigen Formular-Schutz: nichts passiert
    $app->anfrage('l', 'POST', '/admin', ['aktion' => 'kind_loeschen', 'id' => $weg, 'sicher' => '1', 'seite' => 'kinder', 'schutz' => str_repeat('0', 64)]);
    wahr($app->nb()->kind($weg) !== null, 'Ohne Formular-Schutz bleibt das Kind');
    // Ohne Häkchen: Hinweis
    $seite = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'kind_loeschen', 'id' => $weg, 'seite' => 'kinder'])['text'];
    enthaelt('Setze bitte das Häkchen', $seite);
    wahr($app->nb()->kind($weg) !== null);
    // Ein Kind auf der Liste: freundlicher Hinweis
    $seite = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'kind_loeschen', 'id' => $bleibt, 'sicher' => '1', 'seite' => 'kinder'])['text'];
    enthaelt('steht noch auf der Liste', $seite);
    wahr($app->nb()->kind($bleibt) !== null);
    // Eltern und Technik: der Schritt löst nichts aus
    $app->anfrage('e', 'POST', '/', ['aktion' => 'kind_loeschen', 'id' => $weg, 'sicher' => '1', 'schutz' => $app->schutz('e', '/')]);
    wahr($app->nb()->kind($weg) !== null, 'Eltern können kein Kind löschen');
    $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => LOE_TECHNIK_PASSWORT]);
    $app->anfrage('t', 'POST', '/technik', ['aktion' => 'kind_loeschen', 'id' => $weg, 'sicher' => '1', 'schutz' => $app->schutz('t', '/technik')]);
    wahr($app->nb()->kind($weg) !== null, 'Die Technik kann kein Kind löschen');

    // Die Leitung: mit Häkchen
    $seite = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'kind_loeschen', 'id' => $weg, 'sicher' => '1', 'seite' => 'kinder'])['text'];
    enthaelt('Das Kind ist ganz gelöscht.', $seite);
    enthaeltNicht('Wacholder', $seite);
    gleich(null, $app->nb()->kind($weg));

    // Die App läuft weiter: ein neuer Tag lässt sich auslösen, Seiten laden
    $datum = seitenDatum();
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'U3', 'plaetze' => '2'])['text'];
    enthaelt('ist ausgelöst', $seite);
    wahr($app->nb()->tag($datum, 'U3') !== null);
    gleich(200, $app->anfrage('l', 'GET', '/admin?seite=kinder')['status']);
    gleich(200, $app->anfrage('e', 'GET', '/')['status']);
});

test('Seiten: ein ganzes Jahr an Tagen (250 je Bereich); die Seiten der Leitung, der Eltern und der Technik laden ohne Fehler; „Ältere Tage“ über die Adresse; Zeit gemessen', function () use ($cgi): void {
    $app = new SeitenApp($cgi);
    file_put_contents($app->ordner . '/env', 'TECHNIK_PASSWORT=' . LOE_TECHNIK_PASSWORT . "\n", FILE_APPEND);
    $nb = $app->nb();
    beispielKinder($nb);
    // Fest 30 Tage vor heute (ein Teil liegt in der Zukunft): so gibt es immer „Ältere Tage“, gleich an welchem
    // Tag der Test läuft. Das Löschen der alten Tage ist für heute schon gelaufen; sonst nähme es am 1. bis 14. August
    // (Grenze = vor 14 Tagen) die ältesten Tage weg.
    $heute = nb_jetzt()->format('Y-m-d');
    $ab = loePlus($heute, -30);
    $nb->setze('alte_tage_geloescht_am', $heute);
    gleich(250, loeJahr($nb, $ab, 250));
    $nb = null;
    $app->anmelden('l');
    gleich(500, loeAnzahl($app->nb(), 'SELECT COUNT(*) FROM tage'), 'Nach dem ersten Aufruf sind alle Tage noch da');
    $zeiten = [];
    foreach (['/admin', '/admin?seite=tag&datum=' . $heute . '&aeltere=1', '/admin?seite=tag&datum=' . $ab, '/admin?seite=kinder', '/admin?seite=kalender', '/admin?seite=einstellungen'] as $adresse) {
        $start = microtime(true);
        $seite = $app->anfrage('l', 'GET', $adresse);
        $zeiten[$adresse] = microtime(true) - $start;
        gleich(200, $seite['status'], $adresse);
        enthaelt('</html>', $seite['text'], $adresse . ': ganz geladen');
        wahr($zeiten[$adresse] < 2.0, $adresse . ': ohne spürbare Wartezeit (' . round($zeiten[$adresse], 2) . ' s)');
    }
    $erste = $app->anfrage('l', 'GET', '/admin')['text'];
    $aeltere = $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $heute . '&aeltere=1')['text'];
    $daten = $app->nb()->letzteDaten();
    $ohneAeltere = substr_count($erste, 'href="/admin?seite=tag&amp;datum=');
    wahr($ohneAeltere < count($daten), 'Zuerst nicht alle ' . count($daten) . ' Daten (' . $ohneAeltere . ')');
    enthaelt('aeltere=1#aeltere">Ältere Tage (', $erste, 'Der Link „Ältere Tage“');
    foreach ($daten as $d) {
        enthaelt('href="/admin?seite=tag&amp;datum=' . $d . '"', $aeltere, 'Über „Ältere Tage“ erreichbar: ' . $d);
    }
    gleich(200, $app->anfrage('e', 'GET', '/')['status'], 'Eltern');
    $start = microtime(true);
    $technik = $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => LOE_TECHNIK_PASSWORT]);
    $zeiten['/technik'] = microtime(true) - $start;
    gleich(200, $technik['status'], 'Technik');
    echo '        Zeiten (php-cgi, 2 x 250 Tage): ' . implode(', ', array_map(static fn (string $a, float $z): string => $a . ' ' . round($z * 1000) . ' ms', array_keys($zeiten), $zeiten)) . "\n";
});
