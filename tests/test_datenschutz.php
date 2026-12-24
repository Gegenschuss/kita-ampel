<?php
// Datenschutz-Information und gesperrte Seite ohne Cookie.
//
// - Ohne Zugang setzt keine Antwort ein Cookie: die gesperrte Seite auf jedem
//   Weg (/, /l, falscher und abgelaufener Link, Bremse, jeder Schritt ohne
//   Zugang), die Seite „Datenschutz“, eine Seite, die es nicht gibt; mit und
//   ohne Cookies, die der Browser schon hat.
// - Die Kennung des Browsers (nb_g) entsteht erst mit gültigem Link, auf der
//   Eltern-Seite mit Zugang und bei Leitung und Technik; der Formular-Schutz
//   bleibt so stark wie vorher (ohne Kennung stimmt kein Schutz).
// - /datenschutz: ohne Link und ohne Anmeldung, kein Formular, nichts aus der
//   Datenbank außer den zwei Texten, die die Technik einträgt (reiner Text, maskiert).
//   Die Leitung sieht die Karte „Datenschutz“ nur noch, ohne Formular.
// - Jede Frist im Text kommt aus dem Code; die Kopie vor einem Update aus server/,
//   die 7 Tage des Anbieters stehen fest im Text.
// - Die Links „Datenschutz“ und „Impressum“ stehen unten auf jeder Seite
//   (auf /datenschutz und /impressum nur der jeweils andere).
// - /impressum: ohne Link und ohne Anmeldung, auch mit Eltern-Passwort, kein
//   Cookie, kein Formular, aus der Datenbank nur das Feld „Verantwortlich und
//   Kontakt“ (reiner Text, maskiert), leer VERANTWORTLICH_LEER.
// - Name-Zeile und KI-Satz genau einmal ganz unten, nur auf /datenschutz;
//   im Code der App (src/, bin/, public/) steht kein Aufruf nach außen außer
//   den zwei Stellen, die an Ntfy und die Mail an die Verteiler senden, jede
//   genau einmal (DS_AUSSEN_AUSNAHMEN).
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse; „Kita Beispiel,
// Musterweg 1“), jede Datenbank im Speicher oder in einem Wegwerf-Ordner.
// IPs nur aus den Bereichen für Dokumentation.

declare(strict_types=1);

/**
 * Klasse und Hilfen von test_seiten.php (SeitenApp, enthaelt …). Erst beim
 * Laufen laden: diese Datei kommt vor test_seiten.php an die Reihe. Bei
 * „php tests/run.php datenschutz“ laufen dessen Tests nicht mit.
 */
function dsHilfen(): void
{
    if (!class_exists('SeitenApp', false)) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_seiten.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
}

/** php-cgi für die Seitentests, oder null (dann übersprungen, und das wird gesagt). */
function dsCgi(): ?string
{
    dsHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    return $cgi;
}

const DS_TECHNIK_PASSWORT = 'erfunden-technik-0815';
const DS_KONTAKT = "Kita Beispiel\nMusterweg 1\nkita@example.org";
const DS_FOERMLICH = '/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u';

/** Alle Zeilen Set-Cookie einer Antwort. @return array<int,string> */
function dsKekse(array $antwort): array
{
    return array_values(array_filter($antwort['kopf'], static function (string $zeile): bool {
        return stripos($zeile, 'Set-Cookie:') === 0;
    }));
}

function dsKeinKeks(array $antwort, string $was): void
{
    gleich([], dsKekse($antwort), $was . ': keine Zeile Set-Cookie');
}

function dsKeksZeile(array $antwort, string $name): string
{
    foreach (dsKekse($antwort) as $zeile) {
        if (stripos($zeile, 'Set-Cookie: ' . $name . '=') === 0) {
            return $zeile;
        }
    }
    return '';
}

function dsKopf(array $antwort, string $name): string
{
    foreach ($antwort['kopf'] as $zeile) {
        if (stripos($zeile, $name . ':') === 0) {
            return trim(substr($zeile, strlen($name) + 1));
        }
    }
    return '';
}

/** Nur der Inhalt von <main> als lesbarer Text (ohne Logo und Kopf). */
function dsText(string $html): string
{
    $a = strpos($html, '<main>');
    $b = strpos($html, '</main>');
    $main = ($a !== false && $b !== false) ? substr($html, $a, $b - $a) : $html;
    $text = html_entity_decode(strip_tags(str_replace(['</p>', '</li>', '</h2>', '<br>'], ["\n", "\n", "\n", "\n"], $main)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/[ \t]+/u', ' ', $text));
}

/** Eine Zahl, wie sie der Server-Aufbau einstellt (server/remote/server-einrichten.sh): SICHERUNG_TAGE, KOPIE_TAGE. */
function dsServerZahl(string $name): int
{
    $skript = (string) file_get_contents(nb_wurzel() . '/server/remote/server-einrichten.sh');
    if (preg_match('/^' . $name . '=(\d+)\s*$/m', $skript, $m) !== 1) {
        throw new Fehlschlag($name . ' fehlt in server/remote/server-einrichten.sh');
    }
    return (int) $m[1];
}

/** Die Tage des Backups beim Anbieter (täglich, 7 Sicherungen); steht fest im Text. */
const DS_ANBIETER_TAGE = 7;

/** Fest am Ende des Fußes jeder Seite: der Link zum Quellcode, ohne Namen davor. */
const DS_QUELLCODE_FUSS = ' · <a href="https://github.com/Gegenschuss/kita-ampel" rel="noopener noreferrer">Quellcode auf GitHub</a>';

/** Der Fuß jeder Seite: die Links „Datenschutz“ und „Impressum“ nebeneinander, dahinter der Quellcode. */
const DS_FUSS = '<footer class="seiten-fuss"><a href="/datenschutz">Datenschutz</a> · <a href="/impressum">Impressum</a>' . DS_QUELLCODE_FUSS . '</footer>';

/** Unten auf der Seite die Links „Datenschutz“ und „Impressum“, dann der Quellcode, alles genau einmal. */
function dsFussLinks(string $html, string $was): void
{
    gleich(1, substr_count($html, DS_FUSS), $was . ': unten die Links „Datenschutz“ und „Impressum“ und der Quellcode');
    dsQuellcode($html, $was);
}

/** Der Link zum Quellcode genau einmal, am Ende des Fußes; kein „Entwickelt von …“ und kein Name. */
function dsQuellcode(string $html, string $was): void
{
    gleich(0, substr_count($html, 'Entwickelt von'), $was . ': kein „Entwickelt von …“');
    $fuss = preg_match('~<footer class="seiten-fuss">.*?</footer>~s', $html, $f) === 1 ? $f[0] : '';
    gleich(0, substr_count(strtolower($fuss), strtolower(NB_GEBAUT_VON)), $was . ': kein Name im Fuß');
    gleich(1, substr_count($html, 'href="https://github.com/Gegenschuss/kita-ampel"'), $was . ': Link zum Quellcode genau einmal');
    // Die Adresse sonst nur als Text im Lizenz-Satz (Seite „Datenschutz“), nirgends sonst.
    gleich(0, substr_count(str_replace(e(Ansicht::LIZENZ_SATZ), '', dsOhneFuss($html)), 'https://github.com/Gegenschuss/kita-ampel'), $was . ': die Adresse sonst nur im Lizenz-Satz');
    gleich(1, substr_count($html, DS_QUELLCODE_FUSS . '</footer>'), $was . ': der Link am Ende des Fußes');
}

/** Die Seite ohne den Fuß (dort steht fest der Link zum Quellcode). */
function dsOhneFuss(string $html): string
{
    return (string) preg_replace('~<footer class="seiten-fuss">.*?</footer>~s', '', $html);
}

/** Die Seite „Impressum“ ohne Seitenaufruf. */
function dsImpressum(Notbetreuung $nb): string
{
    return (new Ansicht($nb, nb_jetzt(), ''))->impressum();
}

/** Die Seite „Datenschutz“ ohne Seitenaufruf. */
function dsSeite(Notbetreuung $nb): string
{
    return (new Ansicht($nb, nb_jetzt(), ''))->datenschutz();
}

/**
 * Eine App über php-cgi mit Kindern, einem ausgelösten Tag in der Zukunft (bleibt
 * offen, egal wann der Test läuft), Kommentar und Technik-Passwort.
 *
 * @return array{0:SeitenApp,1:int}
 */
function dsApp(string $cgi): array
{
    $app = new SeitenApp($cgi);
    $app->mitZugang = false; // hier geht es um die Sperre selbst
    $nb = $app->nb();
    beispielKinder($nb, 4, 4, 6);
    $jetzt = nb_jetzt();
    $tagId = $nb->ausloesen(seitenDatum(), 'UE3', 5, $jetzt);
    $nb->kommentarAnlegen(seitenDatum(), 'Eltern von E01', 'Danke!', $jetzt);
    $nb->setzeTechnikPasswort(DS_TECHNIK_PASSWORT);
    return [$app, $tagId];
}

// ------------------------------------------------------- ohne Seiten

test('Datenschutz-Text: jede Frist kommt aus dem Code, die Sicherungen aus server/; keine andere Zahl im Text', function (): void {
    dsHilfen();
    $text = dsText(dsSeite(neueApp()));
    $ipTage = Notbetreuung::IP_TAGE;
    $versuche = Notbetreuung::VERSUCHE_STUNDEN;
    $keks = Web::KEKS_TAGE;
    $leitung = Notbetreuung::SITZUNG_STUNDEN;
    $technik = Notbetreuung::TECHNIK_SITZUNG_STUNDEN;
    $sicherung = dsServerZahl('SICHERUNG_TAGE');
    // Der erste nächtliche Lauf, an dem die Kopie älter als KOPIE_TAGE ist, löscht sie: spätestens nach KOPIE_TAGE + 1 Tagen.
    $kopie = dsServerZahl('KOPIE_TAGE') + 1;

    // Jede Frist an ihrer Stelle, mit der Zahl aus dem Code.
    enthaelt('Nach ' . $ipTage . ' Tagen löscht die App die IP-Adresse von selbst', $text, 'IP (Notbetreuung::IP_TAGE)');
    enthaelt('die IP-Adresse eines Schritts nach ' . $ipTage . ' Tagen', $text, 'IP in der Liste');
    enthaelt('älter als ' . $versuche . ' Stunden', $text, 'Fehlversuche (Notbetreuung::VERSUCHE_STUNDEN)');
    // Einmal am Tag (auf dem Server per Zeitplan) und bei jedem neuen falschen Versuch.
    enthaelt('Einträge, die älter als ' . $versuche . ' Stunden sind, löscht sie von selbst: einmal am Tag und bei jedem neuen falschen Versuch.', $text, 'Fehlversuche: Satz unter „Was über dich gespeichert ist“');
    enthaelt('falsche Versuche, die älter als ' . $versuche . ' Stunden sind, einmal am Tag,', $text, 'Fehlversuche: Liste „Von selbst“');
    foreach (['sobald jemand die App öffnet', 'beim nächsten falschen Versuch', 'sobald der nächste falsche Versuch'] as $falsch) {
        enthaeltNicht($falsch, $text, 'Fehlversuche: nicht mehr allein beim nächsten Versuch');
    }
    gleich(3, substr_count($text, ' ' . $keks . ' Tage.'), 'Drei Cookies mit Web::KEKS_TAGE');
    // Die gemerkten Geräte von Leitung und Technik (Gesamtbremse): Zahl und Frist aus Notbetreuung.
    enthaelt(Ansicht::geraeteSatz(), $text, 'Geräte: Satz unter „Was über dich gespeichert ist“');
    enthaelt('höchstens ' . Notbetreuung::GERAETE_MAX . ' Geräte für die Leitung und ' . Notbetreuung::GERAETE_MAX . ' für die Technik', $text, 'Geräte (Notbetreuung::GERAETE_MAX)');
    enthaelt('Hat sich auf einem Gerät ' . Notbetreuung::GERAETE_TAGE . ' Tage niemand angemeldet, löscht die App es.', $text, 'Geräte (Notbetreuung::GERAETE_TAGE)');
    enthaelt('ein gemerktes Gerät von Leitung oder Technik ' . Notbetreuung::GERAETE_TAGE . ' Tage nach seiner letzten Anmeldung,', $text, 'Geräte: Liste „Von selbst“');
    enthaelt('die sich nicht zurückrechnen lässt', $text, 'Geräte: nur berechnet, nicht die Nummer selbst');
    enthaelt('spätestens nach ' . $leitung . ' Stunden (Leitung) und ' . $technik . ' Stunden (Technik)', $text, 'Anmeldungen');
    enthaelt('die Anmeldung der Leitung nach ' . $leitung . ' Stunden, die der Technik nach ' . $technik . ' Stunden', $text);
    // Keine eigene nächtliche Sicherung, Kopie vor einem Update (KOPIE_TAGE + 1), Backup des Anbieters (7 Tage).
    enthaelt('Die App legt keine eigene regelmäßige Sicherung an.', $text, 'Keine eigene nächtliche Sicherung');
    enthaelt('Nur vor einem Update der App entsteht eine Kopie der Daten; sie wird spätestens nach ' . $kopie . ' Tagen gelöscht.', $text, 'Kopie wie KOPIE_TAGE + 1 in server/remote/server-einrichten.sh');
    enthaelt('jeden Tag als Ganzes vom Anbieter des Servers gesichert; jede dieser Sicherungen wird nach ' . DS_ANBIETER_TAGE . ' Tagen überschrieben', $text, 'Backup des Anbieters');
    enthaelt('Was in der App gelöscht ist, kann dort also noch so lange liegen.', $text, 'Ehrlich: Gelöschtes liegt noch beim Anbieter');
    enthaelt('auch die IP-Adressen', $text, 'Ehrlich: auch die IP-Adressen');
    enthaelt('spätestens nach ' . $kopie . ' Tagen gelöscht', Ansicht::SICHERUNG_SATZ, 'Der Satz zu den Sicherungen steht an einer Stelle');
    gleich(1, substr_count($text, DS_ANBIETER_TAGE . ' Tage'), '„7 Tage“ nur beim Backup des Anbieters, nicht bei der IP');
    foreach ([$sicherung . ' Tage', 'jede Nacht', 'keine Sicherung', 'sofort', 'endgültig'] as $falsch) {
        enthaeltNicht($falsch, $text, 'Nicht (mehr) wahr');
    }
    $readme = (string) file_get_contents(nb_wurzel() . '/server/README.md');
    enthaelt('Jede Nacht um', $readme, 'server/README.md: jede Nacht');
    enthaelt('älter als ' . $sicherung . ' Tage sind, werden entfernt', $readme, 'server/README.md: andere Apps wie bisher');
    enthaelt('`keine-nachtsicherung`', $readme, 'server/README.md: der Schalter');
    enthaelt('spätestens nach ' . $kopie . ' Tagen', $readme, 'server/README.md: die Kopie vor dem Einspielen');
    enthaelt('Backup des Anbieters', $readme, 'server/README.md: das Netz für den Notfall');
    enthaelt('täglich, ' . DS_ANBIETER_TAGE . ' Sicherungen', $readme, 'server/README.md: täglich, 7 Sicherungen');
    wahr(is_file(nb_wurzel() . '/keine-nachtsicherung'), 'Die Notbetreuung bringt den Schalter in ihrem Code mit');

    // Keine andere Zahl: jede Ziffernfolge im Text ist eine dieser Fristen oder „24 Uhr“ (das Ende des Tages).
    preg_match_all('/\d+/', $text, $m);
    // Dazu der Tag des Stichtags („1. August“ aus Notbetreuung::KITA_JAHR_BEGINN).
    // Und die Zahl und Frist der gemerkten Geräte von Leitung und Technik.
    $erlaubt = [$ipTage, Notbetreuung::AUFHEBEN_TAGE, $versuche, $keks, $leitung, $technik, $kopie, DS_ANBIETER_TAGE, 24, (int) substr(Notbetreuung::KITA_JAHR_BEGINN, 3),
        Notbetreuung::GERAETE_MAX, Notbetreuung::GERAETE_TAGE];
    foreach ($m[0] as $zahl) {
        wahr(in_array((int) $zahl, $erlaubt, true), 'Zahl ' . $zahl . ' im Text kommt nicht aus dem Code');
    }
    gleich(2, substr_count($text, '24 Uhr'), '„24 Uhr“ für den Zugang über den Link');

    // Die Fehlversuche verschwinden wirklich nach VERSUCHE_STUNDEN beim nächsten Fehlversuch (im täglichen Lauf: tests/test_versuche.php).
    $ordner = sys_get_temp_dir() . '/nb-ds-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    try {
        $nb = new Notbetreuung(nb_db_oeffnen($ordner . '/app.sqlite'));
        $null = 1_800_000_000;
        $nb->fehlversuch('admin', '203.0.113.9', $null);
        $nb->fehlversuch('admin', '198.51.100.4', $null + $versuche * 3600);
        $db = new PDO('sqlite:' . $ordner . '/app.sqlite');
        gleich(2, (int) $db->query('SELECT COUNT(*) FROM versuche')->fetchColumn(), 'Genau ' . $versuche . ' Stunden alt: bleibt');
        $nb->fehlversuch('admin', '198.51.100.4', $null + $versuche * 3600 + 1);
        gleich(0, (int) $db->query("SELECT COUNT(*) FROM versuche WHERE ip = '203.0.113.9'")->fetchColumn(), 'Älter: gelöscht');
        $db = null;
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        rmdir($ordner);
    }
});

test('Datenschutz-Text: duzt, einfache Worte, Fachwörter erklärt, keine Daten aus der Datenbank', function (): void {
    dsHilfen();
    $nb = neueApp();
    beispielKinder($nb, 3, 3, 3);
    $jetzt = nb_jetzt()->setTime(10, 0); // vor der Schließzeit, auch wenn der Test abends läuft
    $nb->ausloesen($jetzt->format('Y-m-d'), 'U3', 4, $jetzt);
    $nb->kommentarAnlegen($jetzt->format('Y-m-d'), 'Eltern von E01', 'Bis gleich', $jetzt, '203.0.113.7');
    $html = dsSeite($nb);
    $text = dsText($html);
    wahr(preg_match(DS_FOERMLICH, $text, $m) !== 1, 'Keine förmliche Anrede' . (isset($m[0]) ? ': ' . $m[0] : ''));
    wahr(preg_match_all('/\b(du|dein|deine|deinem|deinen|deiner|deines|dir|dich)\b/u', $text) >= 10, 'Der Text duzt');
    foreach (['Verarbeitung', 'verarbeite', 'Rechtsgrundlage', 'personenbezogen', 'Auftragsverarbeit', 'DSGVO', 'Art.', '§'] as $wort) {
        wahr(stripos($text, $wort) === false, 'Kein Fachwort: ' . $wort);
    }
    // Fachwörter, die vorkommen, sind erklärt.
    enthaelt('IP-Adresse. Das ist die Adresse deines Internet-Anschlusses', $text);
    enthaelt('Cookies sind kleine Notizen', $text);
    enthaelt('Browser (das Programm, mit dem du Seiten im Internet öffnest)', $text);
    enthaelt('Der Server, also der Rechner, auf dem die App läuft', $text);
    // Was gespeichert ist und was nicht (geprüft an den Tabellen in src/kern.php).
    enthaelt('Nachname, Geburtstag, Adresse, Telefonnummer, E-Mail-Adresse und Angaben zur Gesundheit', $text);
    enthaelt('nur von wann bis wann, ohne Grund', $text);
    // Der Absatz zu den Löschungen, wörtlich; Stichtag und Fristen aus den Konstanten.
    $aufheben = Notbetreuung::AUFHEBEN_TAGE;
    gleich('1. August', Ansicht::stichtag(), 'Der Stichtag in Worten aus KITA_JAHR_BEGINN');
    $stichtag = Ansicht::stichtag();
    enthaelt('Plätze, Anmeldungen, Abwesenheiten und die Liste der Schritte eines Tages '
        . '(wer wann einen Platz bekommen, abgegeben, genommen oder weitergegeben hat) bleiben bis zum Ende des Kita-Jahres gespeichert. '
        . 'So lässt sich nachrechnen, ob die Plätze fair verteilt wurden. '
        . 'Das neue Kita-Jahr beginnt am ' . $stichtag . ': Dann löscht die App von selbst alles aus dem alten Kita-Jahr. '
        . 'Tage aus den letzten ' . $aufheben . ' Tagen löscht sie erst, wenn sie älter als ' . $aufheben . ' Tage sind. '
        . 'Danach bleiben je Kind nur der Zähler und das Datum des letzten Platzes. '
        . 'Kommentare löscht die App schon ' . $aufheben . ' Tage nach dem Tag, zu dem sie gehören. '
        . 'Verlässt ein Kind die Kita, löscht die Leitung es ganz. '
        . 'In den Sicherungen (siehe unten) kann Gelöschtes noch einige Tage liegen.', $text, 'Absatz zu den Löschungen');
    enthaelt('ein Tag mit allen Plätzen, Anmeldungen und Schritten, dazu die Abwesenheiten aus dieser Zeit, am ' . $stichtag
        . ', wenn das neue Kita-Jahr beginnt, frühestens nach ' . $aufheben . ' Tagen,', $text, 'Liste „Von selbst“: der Tag');
    enthaelt('ein Kommentar ' . $aufheben . ' Tage nach dem Tag, zu dem er gehört,', $text, 'Liste „Von selbst“: Kommentare');
    enthaelt('Nach ' . Notbetreuung::IP_TAGE . ' Tagen löscht die App die IP-Adresse von selbst. Der Schritt selbst bleibt stehen, bis der Tag gelöscht wird.', $text, 'IP und Schritt');
    foreach (['sein Vorname bleibt gespeichert', 'Die App löscht sie zurzeit nicht', 'mit dem Tag auch den Schritt', 'ein Tag nach ' . $aufheben . ' Tagen'] as $alt) {
        enthaeltNicht($alt, $text, 'Nicht mehr wahr');
    }
    // … und so ist es im Code: ein gesperrter Tag lässt sich von der Leitung nicht löschen (nur nach der Frist von selbst).
    $tagId = (int) $nb->tag($jetzt->format('Y-m-d'), 'U3')['id'];
    $nb->sperren($tagId, $jetzt);
    wirft(function () use ($nb, $tagId): void {
        $nb->tagLoeschen($tagId);
    }, 'Gesperrter Tag');
    enthaelt(Ansicht::VERANTWORTLICH_LEER, $text, 'Leer: Verweis auf die Leitung');
    enthaeltNicht('Weitere Hinweise der Kita', $text, 'Leer: kein Abschnitt für Hinweise');
    // Nichts aus der Datenbank: kein Vorname, keine Gruppe, kein Kommentar, keine IP, kein Datum.
    foreach ($nb->kinder(null, false) as $kind) {
        enthaeltNicht((string) $kind['vorname'], $html, 'Kein Vorname');
    }
    foreach (['Eulen', 'Igel', 'Füchse', 'Bis gleich', '203.0.113.7', $jetzt->format('Y-m-d'), $jetzt->format('d.m.')] as $daten) {
        enthaeltNicht($daten, $html, 'Nichts aus der Datenbank');
    }
    enthaeltNicht('<form', $html, 'Kein Formular');
    enthaeltNicht('name="schutz"', $html, 'Kein Formular-Schutz');
    // Ob heute ein Tag läuft, ändert nichts: dieselbe Seite wie in einer leeren App.
    gleich(dsSeite(neueApp()), $html, 'Für alle gleich');
    // Keine Struktur verraten den Inhalt: kein Name eines Kindes, aber auch kein Logo-Text in <main>.
    enthaelt('<a href="/">Zur Startseite</a>', $html, 'Zurück zur Startseite');
    enthaeltNicht('href="/datenschutz"', $html, 'Kein Link auf sich selbst');
    enthaelt('</main><footer class="seiten-fuss"><a href="/impressum">Impressum</a>' . DS_QUELLCODE_FUSS . '</footer>', $html, 'Unten nur der Link „Impressum“');
});

test('Abschnitt Cookies: der Satz sagt nur etwas über Cookies anderer Firmen, nicht über alle Dienste', function (): void {
    dsHilfen();
    $text = dsText(dsSeite(neueApp()));
    enthaelt('Es gibt keine Werbung, keine Statistik und keine Cookies anderer Firmen.', $text, 'Der neue Satz');
    enthaeltNicht('Dienste anderer Firmen', $text, 'Der alte Satzteil ist weg');
});

test('Zwei Felder für die Seite: gespeichert, als reiner Text gezeigt, Grenzen, in der Datensicherung', function (): void {
    dsHilfen();
    $nb = neueApp();
    $nb->setzeDatenschutz(DS_KONTAKT . "\r\n", "Fragen gern an die Leitung.\r\n\r\n\r\n\r\nZweiter Absatz <b>fett</b>");
    gleich(DS_KONTAKT, $nb->datenschutzKontakt(), 'Ränder weg');
    gleich("Fragen gern an die Leitung.\n\nZweiter Absatz <b>fett</b>", $nb->datenschutzHinweise(), 'Zeilenenden einheitlich, höchstens eine Leerzeile');
    $html = dsSeite($nb);
    enthaelt('<p class="leitung-text">Kita Beispiel<br>Musterweg 1<br>kita@example.org</p>', $html, 'Zeilenumbrüche, kein Link aus der E-Mail');
    enthaelt('Zweiter Absatz &lt;b&gt;fett&lt;/b&gt;', $html, 'HTML maskiert');
    enthaeltNicht('<b>fett', $html);
    enthaeltNicht(Ansicht::VERANTWORTLICH_LEER, $html, 'Gefüllt: kein Verweis');
    enthaelt('<h2>Weitere Hinweise der Kita</h2>', $html);

    // HTML, Skript und Links bleiben Text.
    $nb->setzeDatenschutz('<script>alert(1)</script><a href="https://example.org/x">Hier</a>', '');
    $html = dsSeite($nb);
    enthaeltNicht('<script>', $html);
    enthaeltNicht('<a href="https://example.org', $html);
    enthaelt('&lt;script&gt;alert(1)&lt;/script&gt;&lt;a href=&quot;https://example.org/x&quot;&gt;Hier&lt;/a&gt;', $html);
    enthaeltNicht('Weitere Hinweise der Kita', dsText($html), 'Leere Hinweise: kein Abschnitt');

    // Grenzen: höchstens DATENSCHUTZ_KONTAKT_MAX und DATENSCHUTZ_HINWEISE_MAX Zeichen (Umlaute zählen einfach).
    $nb->setzeDatenschutz(str_repeat('ä', Notbetreuung::DATENSCHUTZ_KONTAKT_MAX), str_repeat('ö', Notbetreuung::DATENSCHUTZ_HINWEISE_MAX));
    enthaelt('zu lang', wirft(function () use ($nb): void {
        $nb->setzeDatenschutz(str_repeat('a', Notbetreuung::DATENSCHUTZ_KONTAKT_MAX + 1), '');
    }));
    enthaelt('zu lang', wirft(function () use ($nb): void {
        $nb->setzeDatenschutz('', str_repeat('a', Notbetreuung::DATENSCHUTZ_HINWEISE_MAX + 1));
    }));
    gleich(str_repeat('ä', Notbetreuung::DATENSCHUTZ_KONTAKT_MAX), $nb->datenschutzKontakt(), 'Abgelehnt: das Alte bleibt');
    wirft(function () use ($nb): void {
        $nb->setzeDatenschutz("\xC3\x28", '');
    }, 'Kaputte Zeichen');

    // Leeren geht; leer verweist wieder auf die Leitung.
    $nb->setzeDatenschutz('  ', '');
    gleich('', $nb->datenschutzKontakt());
    enthaelt(Ansicht::VERANTWORTLICH_LEER, dsSeite($nb));

    // In der Datensicherung der Technik bleiben beide Felder (sie sind öffentlich).
    $nb->setzeDatenschutz(DS_KONTAKT, 'Hinweis der Kita');
    $ordner = sys_get_temp_dir() . '/nb-ds-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    try {
        $nb->sicherungSchreiben($ordner . '/kopie.sqlite');
        $kopie = new Notbetreuung(nb_db_oeffnen($ordner . '/kopie.sqlite'));
        gleich(DS_KONTAKT, $kopie->datenschutzKontakt(), 'Kontakt in der Sicherung');
        gleich('Hinweis der Kita', $kopie->datenschutzHinweise(), 'Hinweise in der Sicherung');
        $kopie = null;
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        rmdir($ordner);
    }
});

test('Karte „Datenschutz“: bei der Leitung nur zum Ansehen, die Felder bei der Technik; Hinweis wenn leer; Satz am Kommentar-Feld', function (): void {
    dsHilfen();
    $nb = neueApp();
    $karte = static function (string $html): string {
        $a = strpos($html, '<h2>Datenschutz</h2>');
        wahr($a !== false, 'Die Karte steht auf der Seite');
        return substr($html, $a, (int) strpos($html, '</section>', $a) - $a);
    };
    $leitung = static function (Notbetreuung $nb) use ($karte): string {
        return $karte((new Ansicht($nb, nb_jetzt(), str_repeat('a', 64)))->adminEinstellungen('/admin/eltern', null));
    };
    $technik = static function (Notbetreuung $nb) use ($karte): string {
        $stand = ['version' => NB_VERSION, 'datenbank_stand' => 4, 'php' => PHP_VERSION, 'groesse' => 0, 'geschlossen' => null, 'fehler' => []];
        return $karte((new Ansicht($nb, nb_jetzt(), str_repeat('a', 64)))->technik($stand, 'http://notbetreuung.test/', null));
    };

    // Leitung: der Link zur Seite und, solange es fehlt, wer es eintragen kann; kein Formular.
    $leer = $leitung($nb);
    enthaelt('<a href="/datenschutz">Seite ansehen</a>', $leer);
    enthaelt('Noch fehlt, wer verantwortlich ist. Das trägt die Person ein, die die Technik betreut.', $leer, 'Leer: ruhiger Hinweis');
    foreach (['<form', '<textarea', 'name="kontakt"', 'name="hinweise"', 'value="datenschutz"'] as $nicht) {
        enthaeltNicht($nicht, $leer, 'Die Leitung hat kein Formular mehr');
    }

    // Technik: die Felder mit ihren Grenzen und dem Formular-Schutz.
    $leer = $technik($nb);
    enthaelt('<a href="/datenschutz">Seite ansehen</a>', $leer);
    enthaelt('Noch fehlt, wer verantwortlich ist', $leer, 'Leer: ruhiger Hinweis bei der Technik');
    enthaelt('name="kontakt"', $leer);
    enthaelt('maxlength="' . Notbetreuung::DATENSCHUTZ_KONTAKT_MAX . '"', $leer);
    enthaelt('name="hinweise"', $leer);
    enthaelt('maxlength="' . Notbetreuung::DATENSCHUTZ_HINWEISE_MAX . '"', $leer);
    enthaelt('name="aktion" value="datenschutz"', $leer);
    enthaelt('<form method="post" action="/technik"', $leer);
    enthaelt('name="schutz"', $leer, 'Mit Formular-Schutz');
    enthaelt('<h3>Wer die App gebaut hat</h3>', $leer, 'Wer die App gebaut hat, zum Ansehen');
    enthaelt('Ohne diese Zeile steht dort kein Name.', $leer);

    $nb->setzeDatenschutz('<i>Kita Beispiel</i>', 'x');
    $voll = $technik($nb);
    enthaeltNicht('Noch fehlt', $voll, 'Gefüllt: kein Hinweis');
    enthaelt('&lt;i&gt;Kita Beispiel&lt;/i&gt;</textarea>', $voll, 'Im Feld maskiert');
    enthaeltNicht('Noch fehlt', $leitung($nb), 'Gefüllt: auch bei der Leitung kein Hinweis');

    // Der Satz am Kommentar-Feld: einer, mit und ohne versteckte Namen.
    $satz = Ansicht::KOMMENTAR_SATZ;
    enthaelt('nichts Privates', $satz);
    enthaelt('alle Eltern mit dem Link lesen mit', $satz);
    gleich(1, preg_match_all('/[.!?](\s|$)/u', $satz), 'Ein Satz');
});

// ------------------------------------------------------- mit Seiten


test('Gesperrte Seite: kein Cookie auf keinem Weg, mit und ohne Cookies im Browser (auch nicht nb_g)', function (): void {
    $cgi = dsCgi();
    if ($cgi === null) {
        return;
    }
    [$app, $tagId] = dsApp($cgi);
    $nb = $app->nb();
    $heute = nb_jetzt()->format('Y-m-d');
    $gestern = '/l/' . Notbetreuung::linkAnzeige($nb->elternLink(nb_tag_weiter($heute, -1), nb_jetzt()->modify('-1 day')));
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $wege = [
        ['GET', '/', []],
        ['GET', '/index.php', []],
        ['GET', '/?tag=' . $heute, []],
        ['GET', '/l', []],
        ['GET', '/l/', []],
        ['GET', '/l/ABCD-EFGH', []],
        ['GET', $gestern, []],
        ['GET', '/gibt-es-nicht', []],
        ['POST', '/', ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'datum' => $heute, 'schutz' => 'x']],
        ['POST', '/', ['aktion' => 'kommentar', 'text' => 'Ohne Link', 'datum' => $heute]],
        ['POST', '/', ['aktion' => 'passwort', 'passwort' => 'egal']],
        ['POST', '/', ['antwort' => 'json', 'aktion' => 'abwesend_setzen']],
    ];
    // Ein Browser mit allen Cookies, die es gibt (nb_g gültig, eine Meldung, eine Auswahl, ein ungültiger Zugang).
    $alte = [
        'nb_g' => str_repeat('ab', 16),
        'nb_m' => 'ok|Alte Meldung',
        'nb_k' => $sicher[0] . '.' . hash_hmac('sha256', 'wahl|' . $sicher[0], $nb->einstellung('geheim')),
        'nb_l' => 'ungueltig',
        'nb_p' => 'alt',
    ];
    $n = 0;
    foreach ([false, true] as $mitKeksen) {
        foreach ($wege as [$methode, $adresse, $felder]) {
            $geraet = 'g' . (++$n);
            if ($mitKeksen) {
                foreach ($alte as $name => $wert) {
                    $app->keksSetzen($geraet, $name, $wert);
                }
            }
            $antwort = $app->anfrage($geraet, $methode, $adresse, $felder);
            $was = $methode . ' ' . $adresse . ($mitKeksen ? ' (mit Cookies)' : ' (ohne Cookies)');
            dsKeinKeks($antwort, $was);
            if ($adresse !== '/gibt-es-nicht') {
                wahr(strpos($antwort['text'], 'class="karte gesperrt"') !== false, $was . ': die gesperrte Seite');
            }
            dsFussLinks($antwort['text'], $was . ': Link „Datenschutz“');
            if ($mitKeksen) {
                gleich(str_repeat('ab', 16), $app->keks($geraet, 'nb_g'), $was . ': der Browser behält seine Kennung');
            }
        }
    }
    // Die Bremse gegen falsche Links bleibt, auch sie ohne Cookie.
    $app->ip = '198.51.100.23';
    for ($i = 0; $i < Notbetreuung::LINK_VERSUCHE; $i++) {
        dsKeinKeks($app->anfrage('bremse', 'GET', '/l/ABCD-EF' . sprintf('%02d', $i + 22)), 'Falscher Link ' . ($i + 1));
    }
    $gebremst = $app->anfrage('bremse', 'GET', '/l/ABCD-EF99');
    gleich(429, $gebremst['status'], 'Gebremst: ein falscher Link wartet');
    dsKeinKeks($gebremst, 'Gebremst');
});

test('/datenschutz: ohne Link und ohne Anmeldung, kein Cookie, kein Formular, nichts aus der Datenbank; Kopfzeilen wie überall', function (): void {
    $cgi = dsCgi();
    if ($cgi === null) {
        return;
    }
    [$app] = dsApp($cgi);
    $nb = $app->nb();
    foreach (['/datenschutz', '/datenschutz/'] as $adresse) {
        $seite = $app->anfrage('neu', 'GET', $adresse);
        gleich(200, $seite['status'], $adresse);
        dsKeinKeks($seite, $adresse);
        enthaelt('<h1>Datenschutz</h1>', $seite['text']);
        enthaelt('Verantwortlich ist deine Kita', $seite['text']);
        enthaelt('keine Statistik und keine Cookies anderer Firmen.', $seite['text'], 'Satz zu den Cookies');
        enthaeltNicht('Dienste anderer Firmen', $seite['text'], 'Alter Satz zu den Cookies');
        enthaeltNicht('<form', $seite['text']);
        foreach ($nb->kinder(null, false) as $kind) {
            enthaeltNicht((string) $kind['vorname'], $seite['text'], 'Kein Vorname');
        }
        foreach (['Eulen', 'Igel', 'Füchse', 'Danke!', nb_jetzt()->format('Y-m-d')] as $daten) {
            enthaeltNicht($daten, $seite['text'], 'Nichts aus der Datenbank');
        }
    }
    enthaelt('noindex', dsKopf($seite, 'X-Robots-Tag'), 'Nicht für Suchmaschinen');
    enthaelt('no-store', dsKopf($seite, 'Cache-Control'), 'Nicht zwischenspeichern');
    enthaelt('<meta name="robots" content="noindex', $seite['text']);
    // Nichts von fremden Servern: so steht es auf der Seite, und so sagt es die Content-Security-Policy.
    $csp = dsKopf($seite, 'Content-Security-Policy');
    enthaelt("default-src 'none'", $csp);
    foreach (['style-src', 'img-src', 'script-src', 'connect-src', 'form-action'] as $art) {
        wahr(preg_match('/' . $art . " 'self'(;|$)/", $csp) === 1, $art . ' nur von hier');
    }
    wahr(preg_match('~https?://~', $csp) !== 1, 'Keine fremde Adresse in der Policy');
    gleich([], fremdeVerweise($seite['text']), 'Kein Verweis auf einen fremden Server außer den festen Links');
    // Ein Browser mit Cookies bekommt auch nichts dazu, nichts gelöscht.
    $app->keksSetzen('alt', 'nb_g', str_repeat('cd', 16));
    $app->keksSetzen('alt', 'nb_m', 'ok|Alte Meldung');
    dsKeinKeks($app->anfrage('alt', 'GET', '/datenschutz'), 'Mit Cookies');
    // POST auf die Seite tut nichts und setzt nichts.
    $vorher = $nb->datenschutzKontakt();
    $antwort = $app->anfrage('neu', 'POST', '/datenschutz', ['aktion' => 'datenschutz', 'kontakt' => 'Fremd']);
    dsKeinKeks($antwort, 'POST');
    gleich($vorher, $app->nb()->datenschutzKontakt(), 'POST ändert nichts');
});

test('Mit gültigem Link: nb_g entsteht, jeder Schritt geht wie bisher; ohne gültigen Formular-Schutz keiner', function (): void {
    $cgi = dsCgi();
    if ($cgi === null) {
        return;
    }
    [$app, $tagId] = dsApp($cgi);
    $nb = $app->nb();
    $datum = seitenDatum(); // der ausgelöste Tag (in der Zukunft, bleibt offen)
    $link = $app->anfrage('e', 'GET', $app->link());
    gleich(303, $link['status']);
    wahr(dsKeksZeile($link, 'nb_l') !== '', 'Zugang über den Link');
    $g = dsKeksZeile($link, 'nb_g');
    wahr(preg_match('/^Set-Cookie: nb_g=[a-f0-9]{32};/', $g) === 1, 'Kennung beim Öffnen des Links: ' . $g);
    enthaelt('Max-Age=' . (Web::KEKS_TAGE * 86400), $g, 'nb_g bleibt Web::KEKS_TAGE Tage');
    foreach (['HttpOnly', 'SameSite=Lax', 'path=/'] as $teil) {
        wahr(stripos($g, $teil) !== false, 'nb_g: ' . $teil);
    }
    $kennung = $app->keks('e', 'nb_g');
    $seite = $app->anfrage('e', 'GET', '/');
    // Bei jeder Nutzung läuft das Cookie wieder Web::KEKS_TAGE Tage, mit derselben Kennung.
    $wieder = dsKeksZeile($seite, 'nb_g');
    enthaelt('Set-Cookie: nb_g=' . $kennung . ';', $wieder, 'Dieselbe Kennung, verlängert');
    enthaelt('Max-Age=' . (Web::KEKS_TAGE * 86400), $wieder, 'Wieder Web::KEKS_TAGE Tage');
    gleich($kennung, $app->keks('e', 'nb_g'));
    dsFussLinks($seite['text'], 'Eltern-Seite: Link „Datenschutz“');

    // Schritte wie bisher: Kind wählen, Platz abgeben, wieder nehmen, Kommentar.
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $seite = $app->schicken('e', '/?tag=' . $datum, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    enthaelt('Deine Auswahl ist gespeichert', $seite['text']);
    $k = dsKeksZeile($app->anfrage('e', 'POST', '/', ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]], 'schutz' => $app->schutz('e', '/?tag=' . $datum)]), 'nb_k');
    enthaelt('Max-Age=' . (Web::KEKS_TAGE * 86400), $k, 'nb_k bleibt Web::KEKS_TAGE Tage');
    enthaelt(Ansicht::KOMMENTAR_SATZ, $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'], 'Satz am Kommentar-Feld');
    $seite = $app->schicken('e', '/?tag=' . $datum, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist abgegeben', $seite['text']);
    $seite = $app->schicken('e', '/?tag=' . $datum, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist belegt', $seite['text']);
    $seite = $app->schicken('e', '/?tag=' . $datum, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Wir kommen um acht.']);
    enthaelt('Dein Kommentar steht jetzt bei den Kommentaren', $seite['text']);

    // Ohne gültigen Schutz geht keiner: falscher Wert, Schutz eines anderen Geräts, keine Kennung.
    $verlauf = count($nb->verlauf($tagId));
    $fremd = $app->anfrage('x', 'GET', '/admin'); // ein anderes Gerät mit eigener Kennung
    preg_match('/name="schutz" value="([a-f0-9]{64})"/', $fremd['text'], $m);
    $ohneKennung = hash_hmac('sha256', 'formular|', $nb->einstellung('geheim'));
    foreach (['falsch' => 'x', 'anderes Gerät' => $m[1], 'Schutz ohne Kennung' => $ohneKennung] as $was => $schutz) {
        $antwort = $app->anfrage('e', 'POST', '/', ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'schutz' => $schutz]);
        gleich(303, $antwort['status'], $was);
        enthaelt('Das Formular war abgelaufen', $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'], $was);
    }
    // Ein Gerät mit Zugang, aber ohne Kennung (Cookie gelöscht): auch der „Schutz ohne Kennung“ wirkt nicht.
    $app->keksSetzen('e', 'nb_g', '');
    $antwort = $app->anfrage('e', 'POST', '/', ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'schutz' => $ohneKennung]);
    wahr(dsKeksZeile($antwort, 'nb_g') !== '', 'Mit Zugang bekommt das Gerät eine neue Kennung');
    enthaelt('Das Formular war abgelaufen', $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'], 'Ohne Kennung');
    gleich($verlauf, count($app->nb()->verlauf($tagId)), 'Kein Schritt ohne gültigen Schutz');
});

test('Leitung und Technik: frischer Browser ohne Cookies, Anmelden und schreibende Schritte wie bisher; Link „Datenschutz“ überall', function (): void {
    $cgi = dsCgi();
    if ($cgi === null) {
        return;
    }
    [$app] = dsApp($cgi);
    $datum = seitenDatum();

    // Leitung: die Anmelde-Seite setzt nb_g, Anmelden und die Felder speichern gehen.
    $anmeldung = $app->anfrage('l', 'GET', '/admin');
    wahr(dsKeksZeile($anmeldung, 'nb_g') !== '', 'Anmelde-Seite der Leitung setzt nb_g');
    dsFussLinks($anmeldung['text'], 'Anmelde-Seite der Leitung');
    $app->anmelden('l');
    foreach (['tag', 'kinder', 'kalender', 'einstellungen'] as $seite) {
        dsFussLinks($app->anfrage('l', 'GET', '/admin?seite=' . $seite)['text'], 'Leitung, Seite ' . $seite);
    }
    // Die Felder ändert die Leitung nicht mehr, auch nicht mit einer von Hand gebauten Anfrage.
    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'datenschutz', 'seite' => 'einstellungen', 'kontakt' => DS_KONTAKT, 'hinweise' => '<b>Hallo</b>']);
    enthaelt('Unbekannter Schritt', $seite['text']);
    gleich('', $app->nb()->datenschutzKontakt(), 'Die Leitung ändert die Felder nicht');
    enthaeltNicht('name="kontakt"', $seite['text'], 'Kein Feld bei der Leitung');
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'kommentar', 'seite' => 'tag', 'datum' => $datum, 'text' => 'Leitung schreibt']);
    enthaelt('Dein Kommentar steht jetzt bei den Kommentaren', $seite['text'], 'Ein anderer Schritt der Leitung');

    $nb = $app->nb();
    $ohneKennung = hash_hmac('sha256', 'formular|', $nb->einstellung('geheim'));
    // Anmelden ohne Kennung (frischer Browser, Formular von woanders): geht nicht.
    $antwort = $app->anfrage('neu', 'POST', '/admin', ['aktion' => 'login', 'passwort' => $app->passwort, 'schutz' => $ohneKennung]);
    gleich('', dsKeksZeile($antwort, 'nb_a'), 'Kein Anmelden ohne gültigen Schutz');

    // Technik: frischer Browser, Anmelden; die Felder trägt jetzt sie ein.
    $anmeldung = $app->anfrage('t', 'GET', '/technik');
    wahr(dsKeksZeile($anmeldung, 'nb_g') !== '', 'Anmelde-Seite der Technik setzt nb_g');
    dsFussLinks($anmeldung['text'], 'Anmelde-Seite der Technik');
    $seite = $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => DS_TECHNIK_PASSWORT]);
    enthaelt('Passwort der Leitung neu setzen', $seite['text'], 'Technik angemeldet');
    dsFussLinks($seite['text'], 'Seite der Technik');
    enthaelt('name="kontakt"', $seite['text'], 'Die Technik hat die Felder');
    $seite = $app->schicken('t', '/technik', ['aktion' => 'datenschutz', 'kontakt' => DS_KONTAKT, 'hinweise' => '<b>Hallo</b>']);
    enthaelt('Gespeichert. Die Seite „Datenschutz“ zeigt die Angaben jetzt.', $seite['text']);
    gleich(DS_KONTAKT, $app->nb()->datenschutzKontakt());
    enthaelt('Kita Beispiel' . "\n" . 'Musterweg 1', $seite['text'], 'Im Feld der Technik');
    $oeffentlich = $app->anfrage('fremd', 'GET', '/datenschutz');
    enthaelt('Kita Beispiel<br>Musterweg 1<br>kita@example.org', $oeffentlich['text'], 'Auf der Seite, für alle');
    enthaelt('&lt;b&gt;Hallo&lt;/b&gt;', $oeffentlich['text']);
    dsKeinKeks($oeffentlich, 'Mit Feldern');
    // Ohne Formular-Schutz kein Speichern; auch nicht mit dem Schutz „ohne Kennung“ und ohne nb_g.
    foreach (['x', $ohneKennung] as $schutz) {
        $app->anfrage('t', 'POST', '/technik', ['aktion' => 'datenschutz', 'kontakt' => 'Fremd', 'hinweise' => '', 'schutz' => $schutz]);
    }
    $ohneG = $app->keks('t', 'nb_g');
    $app->keksSetzen('t', 'nb_g', '');
    $app->anfrage('t', 'POST', '/technik', ['aktion' => 'datenschutz', 'kontakt' => 'Fremd', 'hinweise' => '', 'schutz' => $ohneKennung]);
    $app->keksSetzen('t', 'nb_g', $ohneG);
    gleich(DS_KONTAKT, $app->nb()->datenschutzKontakt(), 'Ohne gültigen Schutz nichts gespeichert');
    $neu = 'erfunden-leitung-' . bin2hex(random_bytes(4));
    $seite = $app->schicken('t', '/technik', ['aktion' => 'leitung_passwort', 'neu' => $neu, 'neu2' => $neu]);
    enthaelt('Das Passwort der Leitung ist neu gesetzt', $seite['text'], 'Ein schreibender Schritt der Technik');
    wahr($app->nb()->adminPasswortStimmt($neu));

    // Eltern-Passwort-Seite (mit Zugang) hat den Link auch.
    $app->nb()->setzeElternPasswort(true, 'Igel-Eule-4');
    $app->mitZugang = true;
    $seite = $app->anfrage('p', 'GET', '/');
    enthaelt('name="passwort"', $seite['text'], 'Frage nach dem Eltern-Passwort');
    dsFussLinks($seite['text'], 'Passwort-Seite der Eltern');
    $c = dsKeksZeile($app->anfrage('p', 'POST', '/', ['aktion' => 'passwort', 'passwort' => 'Igel-Eule-4', 'schutz' => $app->schutz('p', '/')]), 'nb_p');
    enthaelt('Max-Age=' . (Web::KEKS_TAGE * 86400), $c, 'nb_p bleibt Web::KEKS_TAGE Tage');
});

// ------------------------------------------------------- Wer die App gebaut hat, keine KI, nichts nach außen

/**
 * Wer die App gebaut hat, steht im Code der App nirgends (kein „Entwickelt von …“
 * mehr im Fuß, geprüft mit dsFussLinks); die Prüfungen hier lassen den Fuß weg. Unten auf „Datenschutz“
 * steht sonst nur ein eigener Satz der Kita (GEBAUT in kita.txt), ohne ihn kein Name. Die Tests
 * nehmen den Satz der Beispiel-Fassung; der Satz mit dem vollen Namen (NB_GEBAUT_VON,
 * nur in den Tests und im README) dient als Beispiel eines Satzes, der den Namen nennt.
 */
define('DS_FEST', 'Diese App hat ' . NB_GEBAUT_VON . ' gebaut, mit Hilfe von KI.');
define('DS_VORNAME', explode(' ', NB_GEBAUT_VON)[0]);
define('DS_KITA_SATZ', nb_env_lesen(kitaBeispiel() . '/kita.txt')['GEBAUT'] ?? '');
const DS_KITA_NAME = 'Alex Beispiel';
const DS_KI = 'Beim Programmieren der App hat eine KI geholfen. Die App selbst nutzt keine KI. Nach außen schickt sie nur zweierlei: bei Rot eine kurze Mitteilung über Ntfy, wenn die Leitung das eingeschaltet hat, und eine Mail an die Verteiler der Kita, wenn die Leitung sie eingetragen hat. Darin stehen nur der Text der Leitung, Datum, Bereich und Abholzeit und in der Mail ein Link, nichts von dem, was du hier eingibst. An einen KI-Anbieter geht nichts.';

/** Keine der Zeilen unten und kein Teil davon auf dieser Seite, auch nicht der Name. */
function dsOhneZeilen(string $html, string $was): void
{
    $html = dsOhneFuss($html);
    foreach ([DS_FEST, DS_KITA_SATZ, DS_KI, NB_GEBAUT_VON, DS_VORNAME, DS_KITA_NAME, 'KI-Anbieter', 'mit Hilfe von KI'] as $nr => $teil) {
        wahr(stripos($html, $teil) === false, $was . ': Teil ' . ($nr + 1) . ' nur auf /datenschutz');
    }
}

/**
 * Die Zeilen unten genau so: nach der letzten Karte, jede genau einmal, in
 * dieser Reihenfolge, dann der KI-Satz, dann „Zur Startseite“. Der volle Name
 * steht nur, wenn ihn eine dieser Zeilen nennt, und dann genau einmal.
 *
 * @param array<int,string> $zeilen
 */
function dsZeilenUnten(string $html, string $was, array $zeilen): void
{
    // Der KI-Satz mit dem Wort „Ntfy“ als Link zur Seite von ntfy.
    $alle = array_merge(array_map('e', $zeilen), [mitNtfyLink(e(DS_KI))]);
    $erwartet = '</section>';
    foreach ($alle as $nr => $zeile) {
        gleich(1, substr_count($html, $zeile), $was . ': Zeile ' . ($nr + 1) . ' genau einmal');
        $erwartet .= '<p class="leise">' . $zeile . '</p>';
    }
    // Ganz zuletzt Lizenz und Quelltext.
    $erwartet .= '<p class="leise">' . e(Ansicht::LIZENZ_SATZ) . '</p>';
    $erwartet .= '<p class="seiten-fuss"><a href="/">Zur Startseite</a></p></main>';
    enthaelt($erwartet, $html, $was . ': nach der letzten Karte, in dieser Reihenfolge, dann „Zur Startseite“');
    wahr(strrpos($html, '</section>') < strpos($html, $alle[0]), $was . ': keine Karte danach');
    $name = stripos(implode(' ', $zeilen), NB_GEBAUT_VON) !== false ? 1 : 0;
    $html = dsOhneFuss($html);
    gleich($name, substr_count(strtolower($html), strtolower(NB_GEBAUT_VON)), $was . ': der volle Name ' . ($name === 1 ? 'genau einmal' : 'nicht'));
    gleich($name, substr_count(strtolower($html), strtolower(DS_VORNAME)), $was . ': der Vorname nur im vollen Namen');
}

/** Der Abschnitt „Wer verantwortlich ist“, wie er ohne die Änderung war. */
function dsVerantwortlich(string $html): string
{
    $a = strpos($html, '<section class="karte datenschutz"><h2>Wer verantwortlich ist</h2>');
    wahr($a !== false, 'Abschnitt „Wer verantwortlich ist“');
    return substr($html, (int) $a, (int) strpos($html, '</section>', (int) $a) + 10 - (int) $a);
}

test('Wortlaut der Zeilen unten: kein fester Satz mit Namen im Code (der Name gar nicht), KI-Satz, Satz der Beispiel-Fassung ohne den Namen', function (): void {
    wahr(!defined('Ansicht::GEBAUT_SATZ'), 'Kein fester Satz, wer die App gebaut hat');
    foreach (array_merge(glob(nb_wurzel() . '/src/*.php') ?: [], glob(nb_wurzel() . '/bin/*.php') ?: [], glob(nb_wurzel() . '/public/*.{php,js,css}', GLOB_BRACE) ?: []) as $datei) {
        gleich(0, substr_count(strtolower((string) file_get_contents($datei)), strtolower(NB_GEBAUT_VON)), basename($datei) . ': der Name nicht im Code der App');
    }
    gleich(DS_KI, Ansicht::KI_SATZ, 'Wortlaut KI-Satz');
    wahr(DS_KITA_SATZ !== '' && strpos(DS_KITA_SATZ, DS_KITA_NAME) !== false, 'Die Beispiel-Fassung hat einen eigenen Satz mit erfundenem Namen');
    wahr(stripos(DS_KITA_SATZ, NB_GEBAUT_VON) === false && stripos(DS_KITA_SATZ, DS_VORNAME) === false, 'Der Satz der Beispiel-Fassung nennt den Namen nicht');
});

test('ohne Ordner der Kita (oder ohne GEBAUT): unten nur der KI-Satz, kein Name', function (): void {
    dsHilfen();
    kitaSetzen(null);
    dsZeilenUnten(dsSeite(neueApp()), 'ohne Ordner', []);
    // Mit Logo, aber ohne Namen und mit leerem Satz: der neutrale Name als Bildtext, kein eigener Satz.
    $ordner = testKitaOrdner();
    file_put_contents($ordner . '/kita.txt', "GEBAUT=\n");
    kitaSetzen($ordner);
    try {
        $html = dsSeite(neueApp());
        enthaelt('alt="' . NB_KITA_NAME_NEUTRAL . '">', $html, 'neutraler Name');
        dsZeilenUnten($html, 'leerer Satz der Kita', []);
    } finally {
        kitaSetzen(null);
    }
});

test('mit einem Satz der Kita ohne den Namen: der Satz der Kita, dann der KI-Satz; kein Name; „Wer verantwortlich ist“ ohne Namen', function (): void {
    dsHilfen();
    kitaSetzen(kitaBeispiel());
    try {
        gleich(DS_KITA_SATZ, nb_kita()['gebaut'], 'Der Satz der Kita kommt aus dem Ordner der Kita');

        // Feld „Weitere Hinweise“ leer: nach „Deine Rechte“.
        $nb = neueApp();
        $html = dsSeite($nb);
        dsZeilenUnten($html, 'Hinweise leer', [DS_KITA_SATZ]);
        enthaelt('<h2>Deine Rechte</h2>', substr($html, (int) strrpos($html, '<section')), 'Hinweise leer: letzte Karte ist „Deine Rechte“');
        gleich('<section class="karte datenschutz"><h2>Wer verantwortlich ist</h2><p>' . e(Ansicht::VERANTWORTLICH_LEER) . '</p></section>',
            dsVerantwortlich($html), 'Verantwortlich, Feld leer: unverändert, ohne Namen');

        // Beide Felder gefüllt: auch nach „Weitere Hinweise der Kita“.
        $nb->setzeDatenschutz(DS_KONTAKT, 'Bitte nur erfundene Hinweise.');
        $html = dsSeite($nb);
        dsZeilenUnten($html, 'Hinweise gefüllt', [DS_KITA_SATZ]);
        enthaelt('<h2>Weitere Hinweise der Kita</h2>', substr($html, (int) strrpos($html, '<section')), 'Hinweise gefüllt: letzte Karte sind die Hinweise');
        gleich('<section class="karte datenschutz"><h2>Wer verantwortlich ist</h2><p class="leitung-text">Kita Beispiel<br>Musterweg 1<br>kita@example.org</p></section>',
            dsVerantwortlich($html), 'Verantwortlich, Feld gefüllt: nur der Text der Leitung, ohne Namen');
    } finally {
        kitaSetzen(null);
    }
});

test('mit einem Satz der Kita, der den vollen Namen nennt: der Satz der Kita (Name genau einmal), dann der KI-Satz', function (): void {
    dsHilfen();
    $ordner = testKitaOrdner();
    $saetze = [
        'genau so' => DS_FEST . ' Um die Technik kümmert sich bei uns ' . DS_KITA_NAME . '.',
        'anders gesagt' => 'Gebaut hat sie ' . NB_GEBAUT_VON . ' aus unserer Kita.',
        'klein geschrieben' => 'Gebaut hat sie ' . strtolower(NB_GEBAUT_VON) . '.',
        'groß geschrieben' => 'Gebaut hat sie ' . strtoupper(NB_GEBAUT_VON) . '.',
    ];
    try {
        foreach ($saetze as $was => $satz) {
            file_put_contents($ordner . '/kita.txt', "NAME=Kita Beispiel\nGEBAUT=" . $satz . "\n");
            kitaSetzen($ordner);
            $html = dsSeite(neueApp());
            dsZeilenUnten($html, $was, [$satz]);
        }
    } finally {
        kitaSetzen(null);
    }
});

test('die Zeilen unten und der Name nur auf /datenschutz (kein Cookie), auf keiner anderen Seite', function (): void {
    $cgi = dsCgi();
    if ($cgi === null) {
        return;
    }
    [$app] = dsApp($cgi);
    $app->kita = kitaBeispiel(); // der eigene Satz kommt aus dem Ordner der Kita
    $datum = seitenDatum();

    // /datenschutz: leer und gefüllt, ohne Cookie.
    $seite = $app->anfrage('d', 'GET', '/datenschutz');
    gleich(200, $seite['status']);
    dsKeinKeks($seite, '/datenschutz');
    dsZeilenUnten($seite['text'], '/datenschutz, Hinweise leer', [DS_KITA_SATZ]);
    $app->nb()->setzeDatenschutz(DS_KONTAKT, 'Erfundener Hinweis.');
    $seite = $app->anfrage('d', 'GET', '/datenschutz');
    dsKeinKeks($seite, '/datenschutz mit Feldern');
    dsZeilenUnten($seite['text'], '/datenschutz, Hinweise gefüllt', [DS_KITA_SATZ]);

    // Gesperrte Seite (ohne Link) und eine Seite, die es nicht gibt.
    $gesperrt = $app->anfrage('g', 'GET', '/');
    wahr(strpos($gesperrt['text'], 'class="karte gesperrt"') !== false, 'Die gesperrte Seite');
    dsOhneZeilen($gesperrt['text'], 'Gesperrte Seite');
    dsOhneZeilen($app->anfrage('g', 'GET', '/gibt-es-nicht')['text'], 'Seite, die es nicht gibt');

    // Eltern-Seite mit Zugang (samt „Fragen und Antworten“).
    $app->anfrage('e', 'GET', $app->link());
    $eltern = $app->anfrage('e', 'GET', '/?tag=' . $datum);
    enthaelt('Fragen und Antworten', $eltern['text'], 'Eltern-Seite mit Zugang und „Fragen und Antworten“');
    dsOhneZeilen($eltern['text'], 'Eltern-Seite');

    // Eltern-Passwort.
    $app->nb()->setzeElternPasswort(true, 'Igel-Eule-4');
    $app->mitZugang = true;
    $passwort = $app->anfrage('p', 'GET', '/');
    enthaelt('name="passwort"', $passwort['text'], 'Frage nach dem Eltern-Passwort');
    dsOhneZeilen($passwort['text'], 'Eltern-Passwort');
    $app->nb()->setzeElternPasswort(false, '');
    $app->mitZugang = false;

    // Leitung: Anmelde-Seite und jede Seite, auch die Hilfe-Texte.
    $anmeldung = $app->anfrage('l', 'GET', '/admin');
    enthaelt('name="passwort"', $anmeldung['text'], 'Anmelde-Seite der Leitung');
    dsOhneZeilen($anmeldung['text'], 'Anmelde-Seite der Leitung');
    $app->anmelden('l');
    foreach (['tag', 'kinder', 'kalender', 'einstellungen'] as $reiter) {
        dsOhneZeilen($app->anfrage('l', 'GET', '/admin?seite=' . $reiter)['text'], 'Leitung, Seite ' . $reiter);
    }

    // Technik: Anmelde-Seite ohne die Zeilen. Nach der Anmeldung stehen die zwei Zeilen, wer die
    // App gebaut hat, zum Ansehen in der Karte „Datenschutz“ (sonst nirgends auf der Seite); der KI-Satz nicht.
    $anmeldung = $app->anfrage('t', 'GET', '/technik');
    enthaelt('name="passwort"', $anmeldung['text'], 'Anmelde-Seite der Technik');
    dsOhneZeilen($anmeldung['text'], 'Anmelde-Seite der Technik');
    $technik = $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => DS_TECHNIK_PASSWORT]);
    enthaelt('Passwort der Leitung neu setzen', $technik['text'], 'Technik angemeldet');
    $a = strpos($technik['text'], '<h3>Wer die App gebaut hat</h3>');
    wahr($a !== false, 'Seite der Technik: die Zeilen in der Karte „Datenschutz“');
    $b = (int) strpos($technik['text'], '</section>', $a);
    $teil = substr($technik['text'], $a, $b - $a);
    enthaelt('<p class="leise">' . e(DS_KITA_SATZ) . '</p>', $teil, 'Seite der Technik: der Satz der Kita');
    enthaeltNicht(NB_GEBAUT_VON, $teil, 'Seite der Technik: kein fester Name');
    enthaeltNicht(DS_KI, $teil, 'Seite der Technik: kein KI-Satz');
    dsOhneZeilen(substr($technik['text'], 0, $a) . substr($technik['text'], $b), 'Seite der Technik außerhalb der Karte');
});

/**
 * Aufrufe nach außen, die der KI-Satz ausschließt. Je Muster: was es findet.
 * Eigene Adressen (fetch('/admin'), die Links der Eltern aus Web::basis()) und
 * lokale Dateien (VERSION, Fehler-Datei, Sicherung) sind kein Aufruf nach außen.
 *
 * @return array<string,string>
 */
function dsAussenMuster(): array
{
    $adresse = '\s*[\'"`](?:https?:|ftps?:)?//';
    return [
        '~\bcurl_[a-z_]+\s*\(~i' => 'curl',
        '~\b(?:p?fsockopen|stream_socket_client|socket_create|socket_connect|ftp_(?:ssl_)?connect|get_headers|dns_get_record|gethostbyname|SoapClient)\b~i' => 'Netz-Funktion',
        '~\bstream_context_create\s*\(~i' => 'Anfrage über einen Stream',
        // Nach „ steht nie ein Aufruf: so darf ein Text die Karte „Mail (SMTP)“ der Technik nennen.
        '~(?<![\w>:$„])(?:mb_send_)?mail\s*\(~iu' => 'mail(',
        '~(?<![\w>:$])(?:exec|shell_exec|system|passthru|proc_open|popen)\s*\(~i' => 'Programm starten',
        '~\b(?:file_get_contents|fopen|readfile|file|copy|include|include_once|require|require_once|simplexml_load_file|getimagesize|parse_ini_file)\s*\(?' . $adresse . '~i' => 'Laden einer Adresse',
        '~(?<![\w>:$])fetch\s*\((?!\s*[\'"`]/(?!/))~' => 'fetch( auf eine fremde Adresse',
        '~\b(?:XMLHttpRequest|WebSocket|EventSource|sendBeacon|importScripts)\b~' => 'Netz im Browser',
        '~\b(?:src|href|action|srcset)\s*=\s*\\\\?[\'"]?(?:https?:)?//~i' => 'fremdes Skript, Bild, Formular oder Link in den Seiten',
        '~(?:url\(|@import)\s*[\'"]?(?:https?:)?//~i' => 'fremde Schrift oder fremdes Bild im CSS',
    ];
}

/**
 * Die zwei Ausnahmen: die Stelle, die die Mitteilung über Ntfy sendet, und die
 * Stelle, die die Verbindung für die Mail an die Verteiler öffnet. Je Datei und
 * Art des Treffers; jede muss genau einmal vorkommen, jeder weitere Treffer zählt.
 */
const DS_AUSSEN_AUSNAHMEN = [
    ['src/Ntfy.php', 'Anfrage über einen Stream'],
    ['src/Mail.php', 'Netz-Funktion'],
];

/**
 * Die Treffer ohne die Ausnahmen. Steht eine Ausnahme nicht genau einmal da
 * (fehlt sie oder gibt es eine zweite), bleibt jeder ihrer Treffer stehen.
 *
 * @param array<int,string> $treffer
 * @return array<int,string>
 */
function dsAussenOhneAusnahme(array $treffer): array
{
    foreach (DS_AUSSEN_AUSNAHMEN as [$datei, $art]) {
        $ausnahme = array_filter($treffer, static function (string $t) use ($datei, $art): bool {
            return strpos($t, $datei . ':') === 0 && strpos($t, ': ' . $art . ': ') !== false;
        });
        if (count($ausnahme) === 1) {
            $treffer = array_diff_key($treffer, $ausnahme);
        }
    }
    return array_values($treffer);
}

/** @return array<int,string> Treffer „Datei:Zeile: Art“ in einem Text */
function dsAussenTreffer(string $name, string $inhalt): array
{
    $treffer = [];
    foreach (explode("\n", $inhalt) as $nr => $zeile) {
        foreach (dsAussenMuster() as $muster => $art) {
            if (preg_match($muster, $zeile) === 1) {
                $treffer[] = $name . ':' . ($nr + 1) . ': ' . $art . ': ' . trim($zeile);
            }
        }
    }
    return $treffer;
}

test('Kein Aufruf nach außen im Code der App (src/, bin/, public/) außer je einer Stelle für Ntfy und für die Mail, damit der KI-Satz wahr bleibt; Links nur die feste Liste', function (): void {
    // Die Muster selbst: jede dieser Zeilen muss auffallen, keine der eigenen Zeilen.
    $schlecht = [
        '$c = curl_init("https://example.org/");',
        '$s = fsockopen("example.org", 80);',
        '$s = stream_socket_client("tcp://192.0.2.1:80");',
        'mail("x@example.org", "Betreff", $text);',
        'mb_send_mail($an, $betreff, $text);',
        '$t = file_get_contents(\'https://example.org/ki\');',
        '$t = file_get_contents("http://192.0.2.1/");',
        '$k = stream_context_create([\'http\' => [\'method\' => \'POST\']]);',
        '$f = fopen("https://example.org/", "r");',
        'copy("https://example.org/a", $ziel);',
        'shell_exec("curl https://example.org");',
        "fetch('https://example.org/ki', { method: 'POST' })",
        'fetch(adresse)',
        'window.fetch("https://example.org/")',
        'const x = new XMLHttpRequest();',
        'navigator.sendBeacon("/x", daten);',
        '<script src="https://example.org/a.js"></script>',
        '<img src="//example.org/b.png">',
        '. \'<link rel="stylesheet" href="https://fonts.example.org/x.css">\'',
        '@font-face { src: url("https://example.org/schrift.woff2"); }',
        '@import url(https://example.org/x.css);',
    ];
    foreach ($schlecht as $zeile) {
        wahr(dsAussenTreffer('probe', $zeile) !== [], 'Muster findet: ' . $zeile);
    }
    $gut = [
        "fetch('/admin', { method: 'POST', body: daten, credentials: 'same-origin' })",
        "return (\$this->https() ? 'https://' : 'http://') . \$host;",
        '$inhalt = trim((string) file_get_contents($versionDatei, false, null, 0, 64));',
        '$db->exec(\'PRAGMA foreign_keys = ON\');',
        '$zeile = $abfrage->fetch(PDO::FETCH_ASSOC);',
        '<link rel="stylesheet" href="/app.css">',
        '<img class="logo" src="/logo.png" width="352" height="83">',
        '$zeilen = file($datei, FILE_IGNORE_NEW_LINES);',
        "'<p class=\"leise\">' . e(self::KI_SATZ) . '</p>'",
        "'Trag bei „Mail (SMTP)“ den Mail-Server ein.',",
    ];
    foreach ($gut as $zeile) {
        gleich([], dsAussenTreffer('probe', $zeile), 'Kein Aufruf nach außen: ' . $zeile);
    }

    // Der Code der App: jede Textdatei in src/, bin/ und public/ (Bilder ausgenommen).
    $wurzel = nb_wurzel();
    $treffer = [];
    $n = 0;
    foreach (['src', 'bin', 'public'] as $ordner) {
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel . '/' . $ordner, FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            if (!$datei->isFile() || in_array(strtolower($datei->getExtension()), ['png', 'jpg', 'jpeg', 'gif', 'ico', 'webp', 'woff', 'woff2'], true)) {
                continue;
            }
            $n++;
            $name = substr($datei->getPathname(), strlen($wurzel) + 1);
            $treffer = array_merge($treffer, dsAussenTreffer($name, (string) file_get_contents($datei->getPathname())));
        }
    }
    wahr($n >= 10, 'Dateien durchsucht: ' . $n);
    // Jede der zwei Ausnahmen gibt es genau einmal, und sonst nichts.
    gleich(2, count($treffer) - count(dsAussenOhneAusnahme($treffer)), 'Die zwei Stellen, die an Ntfy und die Mail senden, je genau einmal');
    foreach (DS_AUSSEN_AUSNAHMEN as [$datei, $art]) {
        gleich(1, count(array_filter($treffer, static function (string $t) use ($datei): bool {
            return strpos($t, $datei . ':') === 0;
        })), 'In ' . $datei . ' genau ein Treffer');
    }
    gleich([], dsAussenOhneAusnahme($treffer), 'Aufruf nach außen im Code der App (dann stimmt Ansicht::KI_SATZ nicht mehr)');

    // Jede Ausnahme deckt nichts anderes: ein zweiter Aufruf, in derselben Datei oder anderswo, bleibt stehen.
    $zweiter = '$k = stream_context_create([\'http\' => [\'method\' => \'GET\']]);';
    $netz = '$s = stream_socket_client("tcp://192.0.2.1:25");';
    foreach (DS_AUSSEN_AUSNAHMEN as [$datei, $art]) {
        $code = (string) file_get_contents($wurzel . '/' . $datei);
        $gleicheArt = $art === 'Netz-Funktion' ? $netz : $zweiter;
        $andereArt = '$c = curl_init($adresse);';
        // Zwei Stellen derselben Art in derselben Datei: keine ist mehr die eine Ausnahme, beide fallen auf.
        gleich(2, count(dsAussenOhneAusnahme(dsAussenTreffer($datei, $code . "\n" . $gleicheArt))), $datei . ': zweiter Aufruf in derselben Datei fällt auf');
        gleich(1, count(dsAussenOhneAusnahme(array_merge(dsAussenTreffer($datei, $code), dsAussenTreffer('src/Web.php', $gleicheArt)))), $datei . ': zweiter Aufruf in einer anderen Datei fällt auf');
        gleich(1, count(dsAussenOhneAusnahme(dsAussenTreffer($datei, $code . "\n" . $andereArt))), $datei . ': andere Art in derselben Datei fällt auf');
    }
    // Die Ausnahme einer Datei gilt nicht für die andere.
    gleich(1, count(dsAussenOhneAusnahme(dsAussenTreffer('src/Ntfy.php', $netz))), 'Netz-Funktion in src/Ntfy.php fällt auf');
    gleich(1, count(dsAussenOhneAusnahme(dsAussenTreffer('src/Mail.php', $zweiter))), 'Anfrage über einen Stream in src/Mail.php fällt auf');

    // Links nach außen: genau die feste Liste, im Code an einer Stelle (Ansicht), sonst keine Adresse.
    gleich(NB_LINKS_NACH_AUSSEN, [Ansicht::NTFY_SEITE, Ansicht::NTFY_GOOGLE_PLAY, Ansicht::NTFY_APP_STORE, Ansicht::QUELLCODE, Ansicht::DEMO_ELTERN], 'Die Links im Code sind genau die feste Liste');
    // Dazu nur das Beispiel im Feld der Technik (die Adresse des Quelltexts ist Ansicht::QUELLCODE, auch im Text von Ansicht::LIZENZ_SATZ).
    $erlaubt = array_merge(NB_LINKS_NACH_AUSSEN, ['https://ntfy.example.org']);
    $adressen = [];
    foreach (['src', 'bin', 'public'] as $ordner) {
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel . '/' . $ordner, FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            if (!$datei->isFile() || in_array(strtolower($datei->getExtension()), ['png', 'jpg', 'jpeg', 'gif', 'ico', 'webp', 'woff', 'woff2'], true)) {
                continue;
            }
            preg_match_all('~(?:[a-z][a-z0-9+.-]*:)?//[a-z0-9-]+(?:\.[a-z0-9-]+)+[^\s\'"<>)]*~i', (string) file_get_contents($datei->getPathname()), $m);
            foreach ($m[0] as $adresse) {
                $adressen[] = rtrim($adresse, '.,;');
            }
        }
    }
    gleich([], array_values(array_diff(array_unique($adressen), $erlaubt)), 'Keine andere Adresse nach außen im Code der App');
    foreach (NB_LINKS_NACH_AUSSEN as $adresse) {
        gleich(1, count(array_keys($adressen, $adresse, true)) - ($adresse === 'https://ntfy.sh' ? 1 : 0), 'Einmal im Code (ntfy.sh dazu einmal als Vorgabe für den Server): ' . $adresse);
    }
    // Die Prüfung der Seiten: nur <a href> auf die Liste, mit rel="noopener noreferrer"; alles andere fällt auf.
    gleich([], fremdeVerweise(Ansicht::linkNachAussen(Ansicht::NTFY_GOOGLE_PLAY, 'Google Play') . Ansicht::linkNachAussen(Ansicht::NTFY_APP_STORE, 'App Store')
        . Ansicht::linkNachAussen(Ansicht::NTFY_SEITE, 'ntfy.sh') . Ansicht::linkNachAussen(Ansicht::QUELLCODE, 'Quellcode auf GitHub')
        . '<a href="/datenschutz">Datenschutz</a><img src="/logo.png">'), 'Die vier Links und eigene Adressen');
    foreach ([
        '<a href="https://example.org/" rel="noopener noreferrer">x</a>',
        '<a href="https://ntfy.sh">ohne rel</a>',
        '<a href="https://ntfy.sh/thema" rel="noopener noreferrer">anderer Pfad</a>',
        '<a href="https://github.com/Gegenschuss/kita-ampel/issues" rel="noopener noreferrer">anderer Pfad</a>',
        '<a href="https://github.com/" rel="noopener noreferrer">anderer Pfad</a>',
        '<a href="https://github.com/Gegenschuss/kita-ampel">ohne rel</a>',
        '<a href="//ntfy.sh" rel="noopener noreferrer">ohne https</a>',
        '<img src="https://ntfy.sh">',
        '<link rel="stylesheet" href="https://ntfy.sh">',
        '<form action="https://ntfy.sh">',
        '<button formaction="https://ntfy.sh">',
        '<a href=\'https://example.org/\'>x</a>',
        '<a href=https://example.org/>x</a>',
        '<div style="background:url(https://example.org/b.png)">',
        '<a href="http://play.google.com/store/apps/details?id=io.heckel.ntfy" rel="noopener noreferrer">http</a>',
    ] as $schlecht) {
        wahr(fremdeVerweise($schlecht) !== [], 'Fällt auf: ' . $schlecht);
    }
});

// ------------------------------------------------------- Impressum

test('/impressum ohne Seitenaufruf: leer der Satz VERANTWORTLICH_LEER, sonst das Feld als reiner Text; nichts anderes aus der Datenbank, kein Formular', function (): void {
    dsHilfen();
    $nb = neueApp();
    $leer = dsImpressum($nb);
    enthaelt('<title>Impressum · Notbetreuung</title>', $leer);
    enthaelt('<header class="kopf"><h1>Impressum</h1></header>', $leer);
    enthaelt('<section class="karte datenschutz"><h2>Verantwortlich und Kontakt</h2><p>' . e(Ansicht::VERANTWORTLICH_LEER) . '</p></section>', $leer, 'Leer: Verweis auf die Leitung');
    enthaelt('<p class="seiten-fuss"><a href="/">Zur Startseite</a></p></main>', $leer, 'Zurück zur Startseite');
    enthaelt('</main><footer class="seiten-fuss"><a href="/datenschutz">Datenschutz</a>' . DS_QUELLCODE_FUSS . '</footer>', $leer, 'Unten nur der Link „Datenschutz“');
    enthaeltNicht('href="/impressum"', $leer, 'Kein Link auf sich selbst');
    enthaeltNicht('<form', $leer, 'Kein Formular');
    gleich([], fremdeVerweise($leer), 'Nichts nach außen');
    dsOhneZeilen($leer, 'Impressum');

    // Mit Kindern, einem Tag, einem Kommentar und weiteren Hinweisen: dieselbe Seite wie leer.
    $voll = neueApp();
    beispielKinder($voll, 4, 4, 6);
    $jetzt = nb_jetzt()->setTime(10, 0); // vor der Schließzeit, auch wenn der Test abends läuft
    $voll->ausloesen($jetzt->format('Y-m-d'), 'U3', 3, $jetzt);
    $voll->kommentarAnlegen($jetzt->format('Y-m-d'), 'Eltern von E01', 'Bis gleich', $jetzt);
    $voll->setzeDatenschutz('', 'Nur auf der Seite Datenschutz');
    gleich($leer, dsImpressum($voll), 'Nichts aus der Datenbank außer dem Feld');

    // Das Feld: Zeilen bleiben Zeilen, HTML bleibt Text, kein Link aus der E-Mail; derselbe Text wie auf „Datenschutz“.
    $voll->setzeDatenschutz(DS_KONTAKT, 'Nur auf der Seite Datenschutz');
    $html = dsImpressum($voll);
    enthaelt('<h2>Verantwortlich und Kontakt</h2><p class="leitung-text">Kita Beispiel<br>Musterweg 1<br>kita@example.org</p></section>', $html, 'Das Feld als Text');
    enthaelt('<p class="leitung-text">Kita Beispiel<br>Musterweg 1<br>kita@example.org</p>', dsSeite($voll), 'Derselbe Text auf „Datenschutz“');
    enthaeltNicht(Ansicht::VERANTWORTLICH_LEER, $html, 'Gefüllt: kein Verweis');
    enthaeltNicht('Nur auf der Seite Datenschutz', $html, 'Die weiteren Hinweise stehen nicht im Impressum');
    $voll->setzeDatenschutz('<script>alert(1)</script><a href="https://example.org/x">Hier</a>', '');
    $html = dsImpressum($voll);
    enthaelt('&lt;script&gt;alert(1)&lt;/script&gt;&lt;a href=&quot;https://example.org/x&quot;&gt;Hier&lt;/a&gt;', $html, 'Maskiert');
    enthaeltNicht('<script', $html);
    gleich([], fremdeVerweise($html), 'Ein Link im Feld bleibt Text');
    foreach ($voll->kinder(null, false) as $kind) {
        enthaeltNicht('>' . $kind['vorname'] . '<', $html, 'Kein Vorname');
    }
});

test('/impressum durch die Seiten: ohne Link und ohne Anmeldung, kein Cookie, auch mit Eltern-Passwort und mit Cookies im Browser; Kopfzeilen wie überall', function (): void {
    $cgi = dsCgi();
    if ($cgi === null) {
        return;
    }
    [$app] = dsApp($cgi);
    $nb = $app->nb();
    $pruefen = static function (string $geraet, string $was, string $erwartet) use ($app, $nb): void {
        foreach (['/impressum', '/impressum/'] as $adresse) {
            $seite = $app->anfrage($geraet, 'GET', $adresse);
            gleich(200, $seite['status'], $was . ' ' . $adresse);
            dsKeinKeks($seite, $was . ' ' . $adresse);
            enthaelt('<h1>Impressum</h1>', $seite['text'], $was);
            enthaelt($erwartet, $seite['text'], $was . ': der Text');
            enthaeltNicht('<form', $seite['text'], $was . ': kein Formular');
            enthaeltNicht('name="passwort"', $seite['text'], $was . ': keine Frage nach einem Passwort');
            foreach ($nb->kinder(null, false) as $kind) {
                enthaeltNicht('>' . $kind['vorname'] . '<', $seite['text'], $was . ': kein Vorname');
            }
            foreach (['Eulen', 'Igel', 'Füchse', 'Danke!'] as $daten) {
                enthaeltNicht($daten, $seite['text'], $was . ': nichts aus der Datenbank');
            }
            enthaelt('noindex', dsKopf($seite, 'X-Robots-Tag'), $was . ': nicht für Suchmaschinen');
            enthaelt('no-store', dsKopf($seite, 'Cache-Control'), $was . ': nicht zwischenspeichern');
            gleich(dsKopf($app->anfrage('vergleich', 'GET', '/datenschutz'), 'Content-Security-Policy'), dsKopf($seite, 'Content-Security-Policy'), $was . ': dieselbe Sicherheitsregel wie „Datenschutz“');
            gleich([], fremdeVerweise($seite['text']), $was . ': nichts nach außen');
        }
    };
    $pruefen('neu', 'Ohne Feld, ohne Cookie', e(Ansicht::VERANTWORTLICH_LEER));
    $nb->setzeDatenschutz(DS_KONTAKT, '');
    $text = '<p class="leitung-text">Kita Beispiel<br>Musterweg 1<br>kita@example.org</p>';
    $pruefen('neu2', 'Mit Feld, ohne Cookie', $text);

    // Ein Browser mit allen Cookies, die es gibt: nichts kommt dazu, nichts wird gelöscht.
    foreach (['nb_g' => str_repeat('cd', 16), 'nb_m' => 'ok|Alte Meldung', 'nb_l' => 'ungueltig', 'nb_p' => 'alt'] as $name => $wert) {
        $app->keksSetzen('alt', $name, $wert);
    }
    $pruefen('alt', 'Mit Cookies im Browser', $text);
    gleich(str_repeat('cd', 16), $app->keks('alt', 'nb_g'), 'Der Browser behält seine Kennung');

    // Eltern-Passwort an: die Eltern-Seite fragt danach, das Impressum nicht.
    $nb->setzeElternPasswort(true, 'Igel-Eule-4');
    $app->mitZugang = true;
    enthaelt('name="passwort"', $app->anfrage('p', 'GET', '/')['text'], 'Die Eltern-Seite fragt nach dem Passwort');
    $app->mitZugang = false;
    $pruefen('p2', 'Mit Eltern-Passwort', $text);
    $pruefen('p', 'Mit Eltern-Passwort, Gerät mit Link', $text);
});

test('Impressum: der Link steht unten auf jeder Seite neben „Datenschutz“; die Technik-Karte sagt, was ins Feld gehört', function (): void {
    $cgi = dsCgi();
    if ($cgi === null) {
        return;
    }
    [$app] = dsApp($cgi);
    $nb = $app->nb();
    // Ohne Zugang: offene Ampel, gesperrte Seite, Seite, die es nicht gibt, Datenschutz und Impressum.
    dsFussLinks($app->anfrage('g', 'GET', '/')['text'], 'Offene Ampel');
    dsFussLinks($app->anfrage('g', 'GET', '/l/ABCD-EFGH')['text'], 'Gesperrte Seite');
    dsFussLinks($app->anfrage('g', 'GET', '/gibt-es-nicht')['text'], 'Seite, die es nicht gibt');
    enthaelt('<footer class="seiten-fuss"><a href="/impressum">Impressum</a>' . DS_QUELLCODE_FUSS . '</footer>', $app->anfrage('g', 'GET', '/datenschutz')['text'], 'Datenschutz: nur der Link „Impressum“');
    enthaelt('<footer class="seiten-fuss"><a href="/datenschutz">Datenschutz</a>' . DS_QUELLCODE_FUSS . '</footer>', $app->anfrage('g', 'GET', '/impressum')['text'], 'Impressum: nur der Link „Datenschutz“');
    // Eltern mit Zugang.
    $app->mitZugang = true;
    dsFussLinks($app->anfrage('e', 'GET', '/?tag=' . seitenDatum())['text'], 'Eltern-Seite mit Zugang');
    $app->mitZugang = false;

    // Technik: Beschriftung des Feldes, der Satz und der Link zum Impressum.
    $app->anfrage('t', 'GET', '/technik');
    $seite = $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => DS_TECHNIK_PASSWORT]);
    dsFussLinks($seite['text'], 'Seite der Technik');
    enthaelt('Verantwortlich und Kontakt (für das Impressum: Name des Vereins oder Trägers, Anschrift, wer ihn vertritt, E-Mail)', $seite['text'], 'Was ins Feld gehört');
    enthaelt('derselbe Text steht dort und auf der Seite „Datenschutz“', $seite['text'], 'Der Satz: derselbe Text an beiden Stellen');
    enthaelt('<a href="/impressum">Impressum ansehen</a>', $seite['text'], 'Link zum Impressum');
    // Die Leitung hat weiter kein Feld.
    $app->anmelden('l');
    $einst = $app->anfrage('l', 'GET', '/admin?seite=einstellungen')['text'];
    dsFussLinks($einst, 'Leitung, Einstellungen');
    enthaeltNicht('name="kontakt"', $einst, 'Kein Feld bei der Leitung');
    gleich('', $nb->datenschutzKontakt(), 'Nichts gespeichert');
});

test('Lizenz und Quelltext ganz unten (nur Text, kein Link); Link und Cookie gelten für die rote Strecke; nb_g auch auf den Anmelde-Seiten', function (): void {
    dsHilfen();
    $html = dsSeite(neueApp());
    $text = dsText($html);
    enthaelt('<p class="leise">Die App ist freie Software unter der Lizenz EUPL-1.2. Den Quelltext findest du unter https://github.com/Gegenschuss/kita-ampel.</p>', $html);
    enthaeltNicht('href="https://github.com', dsOhneFuss($html), 'Im Text kein Link nach außen (der einzige steht im Fuß)');
    enthaelt('Ein Link gilt für seinen Tag, der für morgen schon am Tag davor; sind mehrere Tage hintereinander rot, auch über ein Wochenende, gilt er bis zum letzten davon.', $text);
    enthaeltNicht('Jeder Link gilt nur für seinen Tag', $text, 'Der alte Satz');
    enthaelt('Bis 24 Uhr am letzten Tag, für den der Link gilt.', $text);
    enthaelt('der Zugang über den Link um 24 Uhr am letzten Tag, für den der Link gilt,', $text);
    enthaeltNicht('Bis 24 Uhr an diesem Tag', $text, 'Der alte Satz');
    enthaelt('Den Schutz der Formulare setzen auch die Anmelde-Seiten von Leitung und Technik, bei jedem, der sie öffnet.', $text);
    enthaelt('Bei jedem Besuch wieder ' . Web::KEKS_TAGE . ' Tage.', $text);
});

test('Quellcode: fest unten auf jeder Seite (Eltern, Leitung, Aushang, Team, Technik, Fehler, Datenschutz, Impressum), je genau einmal, nur als Link', function (): void {
    dsHilfen();
    wahr(!defined('Ansicht::ERSTELLER'), 'Kein „Entwickelt von …“ im Code');
    gleich('https://github.com/Gegenschuss/kita-ampel', Ansicht::QUELLCODE, 'Die Adresse des Quellcodes');
    // Jede Seite kommt aus Ansicht::rahmen: nur dort beginnt ein HTML-Dokument.
    $rahmen = [];
    foreach (glob(nb_wurzel() . '/src/*.php') ?: [] as $datei) {
        $zahl = substr_count(strtolower((string) file_get_contents($datei)), '<!doctype');
        if ($zahl > 0) {
            $rahmen[basename($datei)] = $zahl;
        }
    }
    gleich(['Ansicht.php' => 1, 'Mail.php' => 1], $rahmen, 'Ein Rahmen für alle Seiten (und der HTML-Teil der Mail)');
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 6);
    $jetzt = nb_jetzt();
    $heute = $jetzt->format('Y-m-d');
    $ansicht = new Ansicht($nb, $jetzt, str_repeat('a', 64));
    $seiten = [
        'Eltern' => $ansicht->eltern('/', $heute, $heute, [], [], null),
        'Eltern-Passwort' => $ansicht->elternPasswort('/', null),
        'Leitung, Tag' => $ansicht->adminTag($heute, $heute, null, 'http://notbetreuung.test'),
        'Aushang' => $ansicht->adminAushang('http://notbetreuung.test/'),
        'Aushang ohne Adresse' => $ansicht->adminAushang(''),
        'Team' => $ansicht->team(),
        'Fehlerseite' => Ansicht::schlicht('Das hat nicht geklappt', 'Es ist ein Fehler aufgetreten.'),
        'Datenschutz' => $ansicht->datenschutz(),
        'Impressum' => $ansicht->impressum(),
    ];
    foreach ($seiten as $was => $html) {
        dsQuellcode($html, $was);
        gleich([], fremdeVerweise($html), $was . ': nach außen nur die feste Liste, als Link');
    }
    // Beim Drucken (Aushang) fällt der Fuß weg, das Blatt bleibt, wie es war.
    $css = (string) file_get_contents(nb_wurzel() . '/public/app.css');
    $druck = strpos($css, '@media print {');
    wahr($druck !== false && strpos($css, '.nicht-drucken, .seiten-fuss, .haus-fuss { display: none !important; }', (int) $druck) !== false, 'Der Fuß kommt nicht aufs Papier');
});
