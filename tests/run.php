<?php
// Alle Tests starten:            php tests/run.php
// Nur einen Bereich, z. B.:      php tests/run.php vergabe
//
// Kein fremdes Test-Werkzeug: Jede Datei tests/test_*.php ruft test('Name', function () { ... }).
// Jeder Test bekommt eine eigene, leere Datenbank im Arbeitsspeicher.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/start.php';

final class Fehlschlag extends Exception
{
}

/** Ein Test, der hier nicht laufen kann (etwa ohne php-cgi): zählt als übersprungen, nicht als bestanden. */
final class Uebersprungen extends Exception
{
}

/** @return never */
function uebersprungen(string $grund): void
{
    throw new Uebersprungen($grund);
}

/**
 * Der Ordner privat/kita im Haupt-Projektordner, oder null, wenn es ihn nicht gibt
 * (fremder Rechner, GitHub) oder $wurzel kein Git-Ordner ist. Eine Arbeitskopie
 * (git worktree) hat selbst kein privat/, weil Git es ausnimmt; den Haupt-Ordner
 * nennt dort der gemeinsame Git-Ordner.
 */
function kitaEchtSuchen(string $wurzel): ?string
{
    if (!file_exists($wurzel . '/.git')) {
        return null;
    }
    $aus = [];
    $code = 1;
    exec('git -C ' . escapeshellarg($wurzel) . ' rev-parse --git-common-dir 2>/dev/null', $aus, $code);
    $git = $aus[0] ?? '';
    if ($code !== 0 || $git === '') {
        return null;
    }
    $git = realpath($git[0] === '/' ? $git : $wurzel . '/' . $git);
    if ($git === false) {
        return null;
    }
    $ordner = dirname($git) . '/privat/kita';
    return is_dir($ordner) ? $ordner : null;
}

// Die Tests laufen nie gegen den echten Ordner der Kita. Der Lauf merkt sich
// APP_KITA_DIR vom Start, sonst privat/kita im Haupt-Projektordner, nur für
// tests/test_trennung.php (der Test sucht die Wörter und Vornamen aus diesem
// Ordner im Repository); für alle anderen Tests gilt zuerst: kein Ordner. Sie
// setzen ihn selbst (kitaSetzen, SeitenApp::$kita).
$GLOBALS['nb_kita_echt'] = nb_umgebung('APP_KITA_DIR') ?? kitaEchtSuchen(nb_wurzel());
putenv('APP_KITA_DIR');
unset($_SERVER['APP_KITA_DIR'], $_ENV['APP_KITA_DIR']);

/**
 * Wer die App gebaut hat (steht im README beim Copyright; im Code der App nicht).
 * Der
 * Wächter-Test (tests/test_trennung.php) lässt von den verbotenen Wörtern nur diesen vollen Namen durch.
 */
const NB_GEBAUT_VON = 'Moritz Grund';

/** Die Beispiel-Fassung des Ordners der Kita im Repository (ohne Logo). */
function kitaBeispiel(): string
{
    return dirname(__DIR__) . '/kita-beispiel';
}

/** Den Ordner der Kita für diesen Lauf setzen (null = keiner). */
function kitaSetzen(?string $ordner): void
{
    if ($ordner === null) {
        putenv('APP_KITA_DIR');
        unset($_SERVER['APP_KITA_DIR']);
        return;
    }
    putenv('APP_KITA_DIR=' . $ordner);
    $_SERVER['APP_KITA_DIR'] = $ordner;
}

/** Ein kleines, selbst gebautes PNG (eine Fläche in Orange), Breite x Höhe. */
function testPng(int $breite, int $hoehe): string
{
    $stueck = static function (string $typ, string $daten): string {
        return pack('N', strlen($daten)) . $typ . $daten . pack('N', crc32($typ . $daten));
    };
    $zeile = "\0" . str_repeat("\xf4\x97\x17", $breite);
    return "\x89PNG\r\n\x1a\n"
        . $stueck('IHDR', pack('NNCCCCC', $breite, $hoehe, 8, 2, 0, 0, 0))
        . $stueck('IDAT', (string) gzcompress(str_repeat($zeile, $hoehe)))
        . $stueck('IEND', '');
}

/**
 * Ein Wegwerf-Ordner der Kita: kita.txt aus der Beispiel-Fassung und ein
 * Test-Logo in der Größe des bisherigen Logos (352 x 83). Wird am Ende gelöscht.
 */
function testKitaOrdner(bool $mitLogo = true): string
{
    $ordner = sys_get_temp_dir() . '/nb-kita-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700, true);
    copy(kitaBeispiel() . '/kita.txt', $ordner . '/kita.txt');
    if ($mitLogo) {
        file_put_contents($ordner . '/logo.png', testPng(352, 83));
    }
    register_shutdown_function(static function () use ($ordner): void {
        foreach (glob($ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        if (is_dir($ordner)) {
            rmdir($ordner);
        }
    });
    return $ordner;
}

/** @var array<int,array{0:string,1:string,2:callable}> */
$GLOBALS['nb_tests'] = [];
$GLOBALS['nb_datei'] = '';

function test(string $name, callable $pruefung): void
{
    $GLOBALS['nb_tests'][] = [$GLOBALS['nb_datei'], $name, $pruefung];
}

function zeige($wert): string
{
    return var_export($wert, true);
}

function gleich($erwartet, $ist, string $was = ''): void
{
    if ($erwartet !== $ist) {
        throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'erwartet ' . zeige($erwartet) . ', ist ' . zeige($ist));
    }
}

function wahr($ist, string $was = ''): void
{
    if ($ist !== true) {
        throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'erwartet true, ist ' . zeige($ist));
    }
}

/** Die Arbeit muss mit einem Hinweis (einer Meldung für Menschen) abbrechen. */
function wirft(callable $arbeit, string $was = ''): string
{
    try {
        $arbeit();
    } catch (Hinweis $e) {
        return $e->getMessage();
    }
    throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'erwartet eine Ablehnung, es ging aber durch');
}

/**
 * Die einzigen Links nach außen, fest: die Seite von ntfy, die App in den
 * beiden Läden, der Quellcode der App (unten auf jeder Seite) und die Demo
 * für Eltern (Hinweis „Neu hier?“ oben auf der Eltern-Seite). Sonst
 * verweist keine Seite auf einen fremden Server.
 */
const NB_LINKS_NACH_AUSSEN = [
    'https://ntfy.sh',
    'https://play.google.com/store/apps/details?id=io.heckel.ntfy',
    'https://apps.apple.com/app/ntfy/id1625396347',
    'https://github.com/Gegenschuss/kita-ampel',
    'https://gegenschuss.github.io/kita-ampel/demo/',
];

/** Ein erlaubter Link nach außen, genau so im HTML: nur <a href>, ohne Referrer. */
function linkNachAussen(string $adresse, string $text): string
{
    return '<a href="' . htmlspecialchars($adresse, ENT_QUOTES, 'UTF-8') . '" rel="noopener noreferrer">' . $text . '</a>';
}

/** Das erste „Ntfy“ in maskiertem Text als Link zur Seite von ntfy, wie es die Seiten zeigen. */
function mitNtfyLink(string $html): string
{
    $stelle = strpos($html, 'Ntfy');
    return $stelle === false ? $html : substr_replace($html, linkNachAussen('https://ntfy.sh', 'Ntfy'), $stelle, 4);
}

/**
 * Jeder Verweis auf einen fremden Server in einer Seite (src, href, action,
 * formaction, srcset, url( im CSS), außer den Links aus NB_LINKS_NACH_AUSSEN
 * genau als <a href="…" rel="noopener noreferrer">. Leer = nichts nach außen.
 *
 * @return array<int,string>
 */
function fremdeVerweise(string $html): array
{
    foreach (NB_LINKS_NACH_AUSSEN as $adresse) {
        $html = str_replace('<a href="' . htmlspecialchars($adresse, ENT_QUOTES, 'UTF-8') . '" rel="noopener noreferrer">', '<a>', $html);
        $html = str_replace('<a href="' . htmlspecialchars($adresse, ENT_QUOTES, 'UTF-8') . '" rel="noopener noreferrer" target="_blank">', '<a>', $html);
    }
    preg_match_all('~\b(?:src|href|action|formaction|srcset)\s*=\s*["\']?\s*(?:[a-z][a-z0-9+.-]*:)?//[^"\'\s>]*|url\(\s*["\']?\s*(?:[a-z][a-z0-9+.-]*:)?//[^)"\']*~i', $html, $m);
    return $m[0];
}

/**
 * Eine leere App im Speicher. Eine neue Datenbank versteckt die Namen (Vorgabe);
 * die Tests laufen mit sichtbaren Namen, außer sie schalten selbst um (test_namen).
 */
function neueApp(): Notbetreuung
{
    $nb = new Notbetreuung(nb_db_oeffnen(':memory:'));
    $nb->setzeNamenVerstecken(false);
    return $nb;
}

function zeit(string $text): DateTimeImmutable
{
    $zeit = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $text, new DateTimeZone('Europe/Berlin'));
    if ($zeit === false) {
        throw new Fehlschlag('Ungültige Zeit im Test: ' . $text);
    }
    return $zeit;
}

/**
 * Erfundene Kinder anlegen: Gruppen Eulen und Igel (U3) und Füchse (Ü3).
 * Die Namen sind Kürzel wie "E01".
 *
 * @return array{eulen:array<int,int>,igel:array<int,int>,fuechse:array<int,int>}
 */
function beispielKinder(Notbetreuung $nb, int $eulen = 10, int $igel = 10, int $fuechse = 20): array
{
    $ids = ['eulen' => [], 'igel' => [], 'fuechse' => []];
    $plan = [
        'eulen' => ['Eulen', 'U3', 'E', $eulen],
        'igel' => ['Igel', 'U3', 'I', $igel],
        'fuechse' => ['Füchse', 'UE3', 'F', $fuechse],
    ];
    foreach ($plan as $schluessel => $angabe) {
        $gruppe = $nb->gruppeAnlegen($angabe[0], $angabe[1]);
        for ($i = 1; $i <= $angabe[3]; $i++) {
            $ids[$schluessel][] = $nb->kindAnlegen(sprintf('%s%02d', $angabe[2], $i), '', $gruppe);
        }
    }
    return $ids;
}

/** @return array<int,int> Kinder mit belegtem Platz (sicher oder Notplatz), sortiert */
function mitPlatz(Notbetreuung $nb, int $tagId, ?string $nurStand = null): array
{
    $tag = $nb->tagNachId($tagId);
    $ids = [];
    foreach ($nb->uebersicht($tag)['kinder'] as $kind) {
        $stand = (string) $kind['stand'];
        if (($nurStand === null && ($stand === 'sicher' || $stand === 'not')) || $stand === $nurStand) {
            $ids[] = (int) $kind['id'];
        }
    }
    sort($ids);
    return $ids;
}

function zaehler(Notbetreuung $nb, int $kindId): float
{
    return (float) $nb->kind($kindId)['zaehler'];
}

/** Einen Zähler direkt in der Wegwerf-Datenbank vorbereiten; die App selbst nimmt keinen Zähler von Hand an. */
function setzeZaehler(Notbetreuung $nb, int $kindId, float $zaehler): void
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $db->prepare('UPDATE kinder SET zaehler = ? WHERE id = ?')->execute([$zaehler, $kindId]);
}

/**
 * Eine feste Quelle für das Los (Startwert $start): gleicher Startwert, gleiche Folge.
 *
 * @return callable(int,int):int
 */
function losQuelle(int $start): callable
{
    $stand = $start;
    return static function (int $min, int $max) use (&$stand): int {
        $stand = ($stand * 1103515245 + 12345) % 2147483648;
        return $min + intdiv($stand, 65536) % ($max - $min + 1);
    };
}

/** Eine Zeile direkt in der Wegwerf-Datenbank ändern, zum Beispiel um einen älteren Stand nachzustellen. */
function sqlTun(Notbetreuung $nb, string $sql, array $werte = []): void
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    $db->prepare($sql)->execute($werte);
}

// ------------------------------------------------------------------ Lauf

$filter = $argv[1] ?? '';
$dateien = glob(__DIR__ . '/test_*.php');
if ($dateien === false) {
    $dateien = [];
}
sort($dateien);
foreach ($dateien as $datei) {
    if ($filter !== '' && strpos(basename($datei), $filter) === false) {
        continue;
    }
    $GLOBALS['nb_datei'] = basename($datei, '.php');
    require $datei;
}

$gut = 0;
$schlecht = 0;
/** @var array<string,int> Grund => Zahl der übersprungenen Tests */
$uebersprungen = [];
$letzteDatei = '';
foreach ($GLOBALS['nb_tests'] as $eintrag) {
    if ($eintrag[0] !== $letzteDatei) {
        $letzteDatei = $eintrag[0];
        echo "\n" . $letzteDatei . "\n";
    }
    try {
        $eintrag[2]();
        $gut++;
        echo '  ok    ' . $eintrag[1] . "\n";
    } catch (Uebersprungen $e) {
        $uebersprungen[$e->getMessage()] = ($uebersprungen[$e->getMessage()] ?? 0) + 1;
        echo '  ÜBER  ' . $eintrag[1] . ' (übersprungen: ' . $e->getMessage() . ")\n";
    } catch (Throwable $e) {
        $schlecht++;
        echo '  FEHLT ' . $eintrag[1] . "\n";
        echo '        ' . get_class($e) . ': ' . $e->getMessage() . "\n";
        if (!($e instanceof Fehlschlag)) {
            echo '        ' . $e->getFile() . ':' . $e->getLine() . "\n";
        }
    }
}

$zahlUebersprungen = array_sum($uebersprungen);
echo "\n" . $gut . ' bestanden, ' . $schlecht . ' fehlgeschlagen'
    . ($zahlUebersprungen > 0 ? ', ' . $zahlUebersprungen . ' übersprungen' : '') . "\n";
foreach ($uebersprungen as $grund => $zahl) {
    echo 'Übersprungen, ' . $grund . ': ' . $zahl . ($zahl === 1 ? ' Test' : ' Tests') . " (nicht geprüft)\n";
}
if ($gut + $schlecht + $zahlUebersprungen === 0) {
    echo "Keine Tests gefunden.\n";
    exit(1);
}
exit($schlecht === 0 ? 0 : 1);
