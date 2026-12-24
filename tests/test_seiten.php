<?php
// Die Seiten selbst: Anfragen gehen wie im Betrieb durch public/index.php.
//
// Ohne Netz und ohne laufenden Server: jede Anfrage startet "php-cgi" einmal,
// mit eigener Datenbank und eigener Env-Datei in einem Wegwerf-Ordner
// (APP_DATA_DIR, APP_ENV_FILE - derselbe Weg wie auf dem Live-Server).
// Fehlt php-cgi, werden diese Tests übersprungen und das wird gesagt.

declare(strict_types=1);

final class SeitenApp
{
    public string $ordner;
    public string $passwort;
    /** IP des anfragenden Geräts (REMOTE_ADDR), nur aus den Bereichen für Dokumentation. */
    public string $ip = '203.0.113.7';
    /** @var array<string,string> weitere Angaben der Anfrage, z. B. Kopfzeilen als HTTP_… */
    public array $extra = [];
    /**
     * Die Eltern-Seite öffnet sich nur mit dem Link des Tages. Wie Eltern,
     * die den Link aus der Gruppe öffnen, holt sich jedes Gerät vor seinem ersten
     * Aufruf der Eltern-Seite einmal den Zugang über /l/<Link von heute>
     * (zugangHolen). Die Tests der Sperre selbst schalten das aus.
     */
    public bool $mitZugang = true;
    /** Der Ordner der Kita (APP_KITA_DIR) dieser App; null = keiner. Nie der echte. */
    public ?string $kita = null;
    /** @var array<string,array<string,string>> Cookies je Gerät */
    private array $kekse = [];
    private string $cgi;

    public function __construct(string $cgi)
    {
        $this->cgi = $cgi;
        $this->ordner = sys_get_temp_dir() . '/nb-seiten-' . bin2hex(random_bytes(6));
        mkdir($this->ordner, 0700, true);
        $this->passwort = 'erfunden-' . bin2hex(random_bytes(6)); // nie nur Ziffern (zu leicht)
        file_put_contents($this->ordner . '/env', "# Test\nADMIN_PASSWORT=" . $this->passwort . "\n");
        // Eine neue Datenbank versteckt die Namen (Vorgabe); die Seitentests laufen mit sichtbaren Namen.
        $this->nb()->setzeNamenVerstecken(false);
        // Die Seitentests laufen mit der echten Uhr (php-cgi kennt kein NB_TEST_ZEIT). Damit „heute rot“
        // auch abends geht und heute nicht mitten im Test schließt, schließt der Tag hier erst um 23:59.
        // In den letzten zwei Minuten des Tages wartet der Test auf morgen, sonst liefe er über 23:59 hinweg.
        while (nb_jetzt()->format('H:i') >= '23:58') {
            sleep(1);
        }
        $this->nb()->setzeSchliesszeit('23:59');
    }

    public function __destruct()
    {
        foreach (glob($this->ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        if (is_dir($this->ordner)) {
            rmdir($this->ordner);
        }
    }

    public function nb(): Notbetreuung
    {
        return new Notbetreuung(nb_db_oeffnen($this->ordner . '/app.sqlite'));
    }

    /**
     * Eine Anfrage. $geraet steht für einen Browser mit eigenen Cookies.
     *
     * @param array<string,mixed> $felder Formularfelder (nur bei POST)
     * @param array{feld:string,name:string,typ:string,inhalt:string}|null $datei eine Datei dazu (POST als multipart/form-data)
     * @return array{status:int,kopf:array<int,string>,text:string,ziel:string}
     */
    public function anfrage(string $geraet, string $methode, string $adresse, array $felder = [], ?array $datei = null): array
    {
        $teile = explode('?', $adresse, 2);
        if ($this->mitZugang && in_array($teile[0], ['/', '/index.php'], true) && !isset($this->kekse[$geraet]['nb_l'])) {
            $this->zugangHolen($geraet);
        }
        $inhalt = $methode === 'POST' ? http_build_query($felder) : '';
        $art = 'application/x-www-form-urlencoded';
        if ($methode === 'POST' && $datei !== null) {
            $grenze = '----nb' . bin2hex(random_bytes(8));
            $art = 'multipart/form-data; boundary=' . $grenze;
            $inhalt = '';
            foreach ($felder as $name => $wert) {
                $inhalt .= '--' . $grenze . "\r\n" . 'Content-Disposition: form-data; name="' . $name . '"' . "\r\n\r\n" . $wert . "\r\n";
            }
            $inhalt .= '--' . $grenze . "\r\n"
                . 'Content-Disposition: form-data; name="' . $datei['feld'] . '"; filename="' . $datei['name'] . '"' . "\r\n"
                . 'Content-Type: ' . $datei['typ'] . "\r\n\r\n" . $datei['inhalt'] . "\r\n"
                . '--' . $grenze . "--\r\n";
        }
        $keks = [];
        foreach ($this->kekse[$geraet] ?? [] as $name => $wert) {
            $keks[] = $name . '=' . $wert;
        }
        $umgebung = [
            'PATH' => (string) getenv('PATH'),
            'REDIRECT_STATUS' => '1',
            'GATEWAY_INTERFACE' => 'CGI/1.1',
            'SERVER_PROTOCOL' => 'HTTP/1.1',
            'SCRIPT_FILENAME' => dirname(__DIR__) . '/public/index.php',
            'SCRIPT_NAME' => '/index.php',
            'REQUEST_METHOD' => $methode,
            'REQUEST_URI' => $adresse,
            'QUERY_STRING' => $teile[1] ?? '',
            'HTTP_HOST' => 'notbetreuung.test',
            'REMOTE_ADDR' => $this->ip,
            'HTTP_COOKIE' => implode('; ', $keks),
            'APP_DATA_DIR' => $this->ordner,
            'APP_ENV_FILE' => $this->ordner . '/env',
        ];
        if ($this->kita !== null) {
            $umgebung['APP_KITA_DIR'] = $this->kita;
        }
        $umgebung = $this->extra + $umgebung;
        if ($methode === 'POST') {
            $umgebung['CONTENT_TYPE'] = $art;
            $umgebung['CONTENT_LENGTH'] = (string) strlen($inhalt);
        }
        $rohre = [];
        $lauf = proc_open(
            [$this->cgi, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-d', 'log_errors=0'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $rohre,
            null,
            $umgebung
        );
        if (!is_resource($lauf)) {
            throw new Fehlschlag('php-cgi ließ sich nicht starten');
        }
        fwrite($rohre[0], $inhalt);
        fclose($rohre[0]);
        $aus = (string) stream_get_contents($rohre[1]);
        $fehler = (string) stream_get_contents($rohre[2]);
        fclose($rohre[1]);
        fclose($rohre[2]);
        proc_close($lauf);
        if (trim($fehler) !== '') {
            throw new Fehlschlag('Fehlerausgabe bei ' . $methode . ' ' . $adresse . ': ' . trim($fehler));
        }

        $stuecke = preg_split("/\r?\n\r?\n/", $aus, 2);
        $kopf = preg_split("/\r?\n/", (string) ($stuecke[0] ?? '')) ?: [];
        $text = (string) ($stuecke[1] ?? '');
        $status = 200;
        $ziel = '';
        foreach ($kopf as $zeile) {
            if (preg_match('/^Status:\s*(\d{3})/i', $zeile, $m) === 1) {
                $status = (int) $m[1];
            } elseif (preg_match('/^Location:\s*(.+)$/i', $zeile, $m) === 1) {
                $ziel = trim($m[1]);
            } elseif (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $zeile, $m) === 1) {
                if ($m[2] === '' || $m[2] === 'deleted') {
                    unset($this->kekse[$geraet][$m[1]]);
                } else {
                    $this->kekse[$geraet][$m[1]] = $m[2];
                }
            }
        }
        // PHP-Warnungen und -Hinweise dürfen auf keiner Seite stehen.
        if (preg_match('/<b>(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>/', $text, $m) === 1) {
            throw new Fehlschlag('PHP-Meldung auf der Seite ' . $adresse . ': ' . substr(strip_tags($text), 0, 300));
        }
        return ['status' => $status, 'kopf' => $kopf, 'text' => $text, 'ziel' => $ziel];
    }

    /** Seite holen und den Formular-Schutz dieses Geräts auslesen. */
    public function schutz(string $geraet, string $adresse): string
    {
        $seite = $this->anfrage($geraet, 'GET', $adresse);
        if (preg_match('/name="schutz" value="([a-f0-9]{64})"/', $seite['text'], $m) !== 1) {
            throw new Fehlschlag('Kein Formular-Schutz auf ' . $adresse);
        }
        return $m[1];
    }

    /**
     * Formular abschicken (mit Schutz), der Weiterleitung folgen, Seite zurückgeben.
     *
     * @param array<string,mixed> $felder
     * @return array{status:int,kopf:array<int,string>,text:string,ziel:string}
     */
    public function schicken(string $geraet, string $adresse, array $felder): array
    {
        $felder['schutz'] = $this->schutz($geraet, $adresse);
        $antwort = $this->anfrage($geraet, 'POST', explode('?', $adresse)[0], $felder);
        gleich(303, $antwort['status'], 'Nach dem Abschicken wird weitergeleitet');
        return $this->anfrage($geraet, 'GET', explode('#', $antwort['ziel'])[0]); // den Sprung zur Stelle schickt ein Browser nicht mit
    }

    /** Der Link des Tages, wie ihn die Leitung in ihrer Karte sieht (heute oder morgen). */
    public function link(string $wann = 'heute'): string
    {
        $jetzt = nb_jetzt();
        $datum = $wann === 'morgen' ? nb_tag_weiter($jetzt->format('Y-m-d'), 1) : $jetzt->format('Y-m-d');
        return '/l/' . Notbetreuung::linkAnzeige($this->nb()->elternLink($datum, $jetzt));
    }

    /** Der gemeinsame Helfer: das Gerät öffnet den Link von heute und hat dann den Zugang für den Tag. */
    public function zugangHolen(string $geraet): void
    {
        $antwort = $this->anfrage($geraet, 'GET', $this->link());
        gleich(303, $antwort['status'], 'Der Link von heute leitet weiter');
        gleich('/', $antwort['ziel'], 'Der Link von heute leitet auf die Eltern-Seite');
        wahr(isset($this->kekse[$geraet]['nb_l']), 'Das Gerät merkt sich den Zugang');
    }

    /** Ein Cookie eines Geräts lesen. */
    public function keks(string $geraet, string $name): string
    {
        return $this->kekse[$geraet][$name] ?? '';
    }

    /** Ein Cookie von Hand setzen oder ('' ) entfernen, z. B. unter einem anderen Namen. */
    public function keksSetzen(string $geraet, string $name, string $wert): void
    {
        if ($wert === '') {
            unset($this->kekse[$geraet][$name]);
        } else {
            $this->kekse[$geraet][$name] = $wert;
        }
    }

    public function anmelden(string $geraet): void
    {
        $seite = $this->schicken($geraet, '/admin', ['aktion' => 'login', 'passwort' => $this->passwort]);
        enthaelt('class="reiter"', $seite['text'], 'Nach der Anmeldung');
    }
}

function enthaelt(string $nadel, string $text, string $was = ''): void
{
    if (strpos($text, $nadel) === false) {
        throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'erwartet den Text ' . zeige($nadel) . ', Seite: ' . substr(trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? ''), 0, 400));
    }
}

function enthaeltNicht(string $nadel, string $text, string $was = ''): void
{
    if (strpos($text, $nadel) !== false) {
        throw new Fehlschlag(($was !== '' ? $was . ': ' : '') . 'der Text ' . zeige($nadel) . ' darf nicht vorkommen');
    }
}

function seitenCgi(): ?string
{
    // Zum Prüfen des Zählens (tests/test_uebersprungen.php): so tun, als fehle php-cgi.
    if (getenv('NB_TEST_OHNE_CGI') === '1') {
        return null;
    }
    $orte = [PHP_BINDIR . '/php-cgi', dirname(PHP_BINARY) . '/php-cgi'];
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $ordner) {
        $orte[] = $ordner . '/php-cgi';
    }
    foreach ($orte as $ort) {
        if (is_file($ort) && is_executable($ort)) {
            return $ort;
        }
    }
    return null;
}

/** Ein Tag in der Zukunft: bleibt offen, egal wann der Test läuft. */
function seitenDatum(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->modify('+2 days')->format('Y-m-d');
}

const SEITEN_LISTE = "## Eulen (U3)\n- Ahorn\n- Birke\n\n## Füchse (Ü3)\n"
    . "- Buche\n- Dill\n- Eibe\n- Fichte\n- Holunder\n- Kerbel\n- Kresse\n- Minze\n- Primel\n- Schilf\n- Weide\n- Zeder\n";

$cgi = seitenCgi();
if ($cgi === null) {
    test('Die Seitentests (test_seiten)', static function (): void {
        uebersprungen('php-cgi fehlt');
    });
    return;
}

test('Startseite ist die Eltern-Seite, alte Link-Adressen gibt es nicht, Kopfzeilen', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $seite = $app->anfrage('a', 'GET', '/');
    gleich(200, $seite['status']);
    enthaelt('<h1>Notbetreuung</h1>', $seite['text'], 'Eltern-Seite auf der Startseite');
    enthaeltNicht('nur über den Link', $seite['text']);
    enthaeltNicht('name="passwort"', $seite['text'], 'Ohne Eltern-Passwort keine Frage danach');
    enthaelt('X-Robots-Tag: noindex, nofollow, noarchive', implode("\n", $seite['kopf']), 'Suchmaschinen');
    enthaelt('<meta name="robots"', $seite['text'], 'Suchmaschinen');

    gleich(404, $app->anfrage('a', 'GET', '/e/' . str_repeat('0', 32))['status'], 'Den Weg /e/ gibt es nicht mehr');
    gleich(404, $app->anfrage('a', 'GET', '/irgendwas')['status']);
    gleich(200, $app->anfrage('a', 'GET', '/index.php')['status']);
});

test('Admin: Passwort kommt aus der Env-Datei, falsches wird abgelehnt, alle Seiten öffnen sich', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $seite = $app->anfrage('l', 'GET', '/admin');
    enthaelt('name="passwort"', $seite['text'], 'Anmeldeseite');
    enthaeltNicht('class="reiter"', $seite['text']);

    $seite = $app->schicken('l', '/admin', ['aktion' => 'login', 'passwort' => 'falsch-falsch-falsch']);
    enthaelt('Das Passwort stimmt nicht', $seite['text']);

    $app->anmelden('l');
    foreach (['tag', 'kinder', 'kalender', 'einstellungen'] as $name) {
        $seite = $app->anfrage('l', 'GET', '/admin?seite=' . $name);
        gleich(200, $seite['status'], 'Seite ' . $name);
        enthaelt('class="reiter"', $seite['text'], 'Seite ' . $name);
    }
    $seite = $app->anfrage('l', 'GET', '/admin?seite=einstellungen');
    // Die Karte „Adresse für die Eltern“ steht bei der Technik; der Leitung bleibt der Link.
    // Er führt über /admin/eltern: die Leitung braucht keinen Link des Tages.
    enthaelt('<a href="/admin/eltern">Eltern-Seite öffnen</a>', $seite['text'], 'Link zur Eltern-Seite in den Einstellungen');
    enthaeltNicht('class="link" readonly', $seite['text'], 'Die Karte mit der Adresse ist umgezogen');
    enthaeltNicht('Link erneuern', $seite['text']);

    // Das Passwort steht nirgends im Klartext in der Datenbank.
    wahr(strpos((string) file_get_contents($app->ordner . '/app.sqlite'), $app->passwort) === false, 'Passwort nicht in der Datenbank');
});

test('Admin: ohne Anmeldung und ohne Formular-Schutz geht nichts', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();

    // nicht angemeldet, aber mit gültigem Schutz
    $seite = $app->schicken('fremd', '/admin', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    enthaelt('Melde dich bitte neu an', $seite['text']);
    gleich(0, count($app->nb()->kinder(null, false)), 'Nichts importiert');

    // angemeldet, aber ohne Schutz (fremd ausgelöstes Formular)
    $app->anmelden('l');
    $antwort = $app->anfrage('l', 'POST', '/admin', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE, 'schutz' => str_repeat('a', 64)]);
    gleich(303, $antwort['status']);
    enthaelt('Das Formular war abgelaufen', $app->anfrage('l', 'GET', $antwort['ziel'])['text']);
    gleich(0, count($app->nb()->kinder(null, false)), 'Nichts importiert');
    gleich(0, count($app->nb()->tageAm($datum)));
});

test('Hauptweg: importieren, auslösen, abgeben, Notplatz, Rückgängig, Kommentar, sperren', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');

    $seite = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    enthaelt('14 Kinder neu', $seite['text']);
    enthaelt('Zeder', $seite['text']);

    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    enthaelt('ist ausgelöst', $seite['text']);
    $nb = $app->nb();
    $tag = $nb->tag($datum, 'UE3');
    wahr($tag !== null, 'Der Tag ist angelegt');
    $tagId = (int) $tag['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $ohne = mitPlatz($nb, $tagId, 'ohne');
    gleich(10, count($sicher), '10 sichere Plätze');
    gleich(2, count($ohne), '2 Kinder ohne Platz');

    // Eltern 1: Liste sehen, Kind wählen, Platz abgeben
    $link = '/?tag=' . $datum;
    $seite = $app->anfrage('e1', 'GET', $link);
    gleich(200, $seite['status']);
    enthaelt('Buche', $seite['text'], 'Liste für die Eltern');
    $seite = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('zuerst dein Kind', $seite['text'], 'Ohne Auswahl keine Änderung');
    $seite = $app->schicken('e1', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    enthaelt('Deine Auswahl ist gespeichert', $seite['text']);
    $seite = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1]]);
    enthaelt('zuerst dein Kind', $seite['text'], 'Ein fremdes Kind ändern Eltern nicht');
    $seite = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist abgegeben', $seite['text']);
    gleich(2, $app->nb()->frei($app->nb()->tagNachId($tagId)), 'Ein Notplatz und der abgegebene Platz sind frei');

    // Eltern 1 nehmen die Abgabe zurück, solange der Platz frei ist
    $verlauf = $app->nb()->verlauf($tagId);
    $seite = $app->schicken('e1', $link, ['aktion' => 'zurueck', 'datum' => $datum, 'verlauf_id' => (string) $verlauf[0]['id']]);
    enthaelt('zurückgenommen', $seite['text']);
    gleich($sicher, mitPlatz($app->nb(), $tagId, 'sicher'), 'Der sichere Platz ist wieder da');

    // Eltern 2 (anderes Gerät): „Freien Platz nehmen“, Kommentar schreiben
    $seite = $app->schicken('e2', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[0]]]);
    $seite = $app->schicken('e2', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]]);
    enthaelt('Der Platz ist belegt', $seite['text']);
    gleich([$ohne[0]], mitPlatz($app->nb(), $tagId, 'not'));
    $seite = $app->schicken('e2', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]]);
    enthaelt('hat schon einen Platz', $seite['text']);
    $seite = $app->schicken('e2', $link, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Wer tauscht? <b>fett</b>']);
    enthaelt('Eltern von ', $seite['text'], 'Der Name kommt aus der Auswahl');
    enthaelt('Wer tauscht? &lt;b&gt;fett&lt;/b&gt;', $seite['text'], 'Kommentar ist maskiert');
    enthaeltNicht('<b>fett</b>', $seite['text']);

    // Eltern 2 nehmen keinen Schritt von Eltern 1 zurück (hier: es gibt nur noch den eigenen)
    // Leitung: streichen, sperren
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'schritt', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[1], 'was' => 'streichen']);
    enthaelt('Geändert', $seite['text']);
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'sperren', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId]);
    enthaelt('gesperrt und gezählt', $seite['text']);
    $nb = $app->nb();
    gleich(1.0, zaehler($nb, $sicher[0]), 'Kind mit sicherem Platz zählt');
    gleich(1.0, zaehler($nb, $ohne[0]), 'Notplatz zählt wie ein sicherer Platz');
    gleich(0.0, zaehler($nb, $sicher[1]), 'Gestrichen zählt nicht');
    gleich(0.0, zaehler($nb, $ohne[1]), 'Ohne Platz zählt nicht');

    // Nach dem Sperren ändern Eltern nichts mehr
    $seite = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Tag ist gesperrt', $seite['text']);

    // Die Leitung öffnet den Tag wieder: Zählung zurück, Eltern können wieder ändern; danach sperrt sie neu
    $seite = $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum);
    enthaelt('Tag wieder öffnen', $seite['text']);
    enthaeltNicht('>Tag sperren und zählen</button>', $seite['text']); // der Knopf; „So geht’s“ nennt ihn immer
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'oeffnen', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId]);
    enthaelt('Der Tag ist wieder offen', $seite['text']);
    enthaelt('>Tag sperren und zählen</button>', $seite['text']);
    enthaelt('wieder geöffnet, offen bis', $seite['text']);
    gleich(0.0, zaehler($app->nb(), $sicher[0]), 'Die Zählung ist zurückgenommen');
    $seite = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist abgegeben', $seite['text']);
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'sperren', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId]);
    enthaelt('gesperrt und gezählt', $seite['text']);
    gleich(0.0, zaehler($app->nb(), $sicher[0]), 'Abgegeben zählt nicht');
    gleich(1.0, zaehler($app->nb(), $ohne[0]), 'Neu gezählt, genau einmal');

    // Leitung löscht den Kommentar
    $kommentare = $app->nb()->kommentare($datum);
    gleich(1, count($kommentare));
    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'kommentar_loeschen', 'seite' => 'tag', 'datum' => $datum, 'id' => (string) $kommentare[0]['id'], 'sicher' => '1']);
    enthaelt('Der Kommentar ist gelöscht', $seite['text']);
    gleich(0, count($app->nb()->kommentare($datum)));
});

test('Ein vergangener, von selbst geschlossener Tag: die Leitung öffnet ihn wieder, der nächste Aufruf lässt ihn offen', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $gestern = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->modify('-1 day')->format('Y-m-d');
    $adresse = '/admin?seite=tag&datum=' . $gestern;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);

    // Gestern früh ausgelöst (rot setzen geht nur ab heute, darum direkt mit der Uhr von gestern):
    // schon der nächste Aufruf schließt und zählt den Tag (verpasster Abend).
    $app->nb()->ausloesen($gestern, 'UE3', 11, new DateTimeImmutable($gestern . ' 07:00', new DateTimeZone('Europe/Berlin')));
    $seite = $app->anfrage('l', 'GET', $adresse);
    $tag = $app->nb()->tag($gestern, 'UE3');
    $tagId = (int) $tag['id'];
    gleich('geschlossen', (string) $tag['status']);
    gleich(1, (int) $tag['gezaehlt']);
    enthaelt('geschlossen · gezählt', $seite['text']);
    enthaelt('Tag wieder öffnen', $seite['text'], 'Der Knopf steht auch bei einem geschlossenen Tag');
    $sicher = mitPlatz($app->nb(), $tagId, 'sicher');
    gleich(1.0, zaehler($app->nb(), $sicher[0]));

    // Wieder öffnen: Meldung, Zählung zurück
    $seite = $app->schicken('l', $adresse, ['aktion' => 'oeffnen', 'seite' => 'tag', 'datum' => $gestern, 'tag_id' => (string) $tagId]);
    enthaelt('Dieser Tag ist schon vorbei', $seite['text'], 'Vergangener Tag: erst das Häkchen');
    wahr((string) $app->nb()->tag($gestern, 'UE3')['status'] !== 'offen', 'Ohne Häkchen bleibt er zu');
    $seite = $app->schicken('l', $adresse, ['aktion' => 'oeffnen', 'seite' => 'tag', 'datum' => $gestern, 'tag_id' => (string) $tagId, 'sicher' => '1']);
    enthaelt('Der Tag ist wieder offen, die Zählung ist zurückgenommen. Er schließt von selbst ', $seite['text']);
    enthaelt('Tag sperren und zählen', $seite['text']);
    gleich(0.0, zaehler($app->nb(), $sicher[0]));

    // Weitere Aufrufe (Leitung und Eltern) machen ihn nicht wieder zu.
    $app->anfrage('e1', 'GET', '/');
    $seite = $app->anfrage('l', 'GET', $adresse);
    enthaelt('wieder geöffnet, offen bis', $seite['text']);
    $tag = $app->nb()->tag($gestern, 'UE3');
    gleich('offen', (string) $tag['status'], 'Der Tag bleibt offen');
    gleich(0, (int) $tag['gezaehlt']);

    // Die Leitung ändert etwas und sperrt wieder: neu gezählt.
    $app->schicken('l', $adresse, ['aktion' => 'schritt', 'seite' => 'tag', 'datum' => $gestern, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0], 'was' => 'streichen']);
    $seite = $app->schicken('l', $adresse, ['aktion' => 'sperren', 'seite' => 'tag', 'datum' => $gestern, 'tag_id' => (string) $tagId]);
    enthaelt('gesperrt und gezählt', $seite['text']);
    enthaelt('Tag wieder öffnen', $seite['text']);
    gleich(0.0, zaehler($app->nb(), $sicher[0]), 'Gestrichen zählt nicht');
    gleich(1.0, zaehler($app->nb(), $sicher[1]));

    // Öffnen kann nur die angemeldete Leitung.
    $app->anfrage('fremd', 'POST', '/admin', ['aktion' => 'oeffnen', 'seite' => 'tag', 'datum' => $gestern, 'tag_id' => (string) $tagId, 'schutz' => $app->schutz('fremd', '/admin')]);
    enthaelt('Melde dich bitte neu an', $app->anfrage('fremd', 'GET', '/admin')['text']);
    gleich('gesperrt', (string) $app->nb()->tag($gestern, 'UE3')['status'], 'Ohne Anmeldung ändert sich nichts');
});

test('Eltern-Passwort einschalten: die Startseite fragt zuerst danach', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    // Namen stehen nur bei Rot auf der Seite: für heute auslösen.
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    enthaeltNicht('Buche', $app->anfrage('e', 'GET', '/')['text'], 'Bei Grün stehen keine Namen auf der Startseite');
    $app->schicken('l', '/admin?seite=tag&datum=' . $heute, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $heute, 'bereich' => 'UE3', 'plaetze' => '11']);
    enthaelt('Buche', $app->anfrage('e', 'GET', '/')['text'], 'Ohne Passwort stehen bei Rot die Namen auf der Startseite');

    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'eltern_passwort', 'seite' => 'einstellungen', 'an' => '1', 'passwort' => 'sonnenblume']);
    enthaelt('eingeschaltet', $seite['text']);
    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('name="passwort"', $seite['text'], 'Eltern werden nach dem Passwort gefragt');
    enthaeltNicht('Buche', $seite['text'], 'Vor dem Passwort keine Namen');
    $seite = $app->schicken('e', '/', ['passwort' => 'falsch']);
    enthaelt('Das Passwort stimmt nicht', $seite['text']);
    $seite = $app->schicken('e', '/', ['passwort' => 'sonnenblume']);
    enthaeltNicht('name="passwort"', $seite['text'], 'Mit dem richtigen Passwort öffnet sich die Liste');
    enthaelt('Buche', $seite['text']);

    // Ein anderes Gerät ohne Passwort bleibt draußen; nach dem Ausschalten ist die Seite wieder offen.
    enthaelt('name="passwort"', $app->anfrage('f', 'GET', '/')['text'], 'Anderes Gerät wird gefragt');
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'eltern_passwort', 'seite' => 'einstellungen', 'an' => '0', 'passwort' => '']);
    enthaeltNicht('name="passwort"', $app->anfrage('f', 'GET', '/')['text'], 'Ausgeschaltet: offen');
});

test('Kalender und Kinder pflegen über die Seiten', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $nb = $app->nb();
    $kinder = $nb->kinder('UE3');
    $erstes = (int) $kinder[0]['id'];

    // Der Import steht zugeklappt auf der Seite (ohne "open"), das Formular ist weiter da.
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kinder');
    enthaelt('<details><summary>Kinderliste importieren</summary>', $seite['text'], 'Import ist zugeklappt');
    enthaeltNicht('<h2>Kinderliste importieren</h2>', $seite['text']);
    enthaelt('name="liste"', $seite['text'], 'Import-Formular ist da');

    $seite = $app->schicken('l', '/admin?seite=kalender', ['aktion' => 'abwesend_neu', 'seite' => 'kalender', 'kind_id' => (string) $erstes, 'von' => $datum, 'bis' => '', 'grund' => 'krank']);
    enthaelt('Die Abwesenheit ist eingetragen', $seite['text']);
    wahr(isset($app->nb()->abwesendAm($datum)[$erstes]), 'Abwesend am Tag');

    $gruppe = (int) $kinder[0]['gruppe_id'];
    $seite = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'kind_neu', 'seite' => 'kinder', 'vorname' => 'Buche', 'zusatz' => '', 'gruppe_id' => (string) $gruppe]);
    enthaeltNicht('Das Kind ist aufgenommen', $seite['text'], 'Gleicher Vorname ohne Zusatz wird abgelehnt');
    $seite = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'kind_neu', 'seite' => 'kinder', 'vorname' => 'Buche', 'zusatz' => 'M.', 'gruppe_id' => (string) $gruppe]);
    enthaelt('Das Kind ist aufgenommen', $seite['text']);
    gleich(13, count($app->nb()->kinder('UE3')));

    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'einstellungen', 'seite' => 'einstellungen', 'schliesszeit' => '17:30', 'plaetze_U3' => '12', 'plaetze_UE3' => '15']);
    enthaelt('Die Einstellungen sind gespeichert', $seite['text']);
    gleich('17:30', $app->nb()->schliesszeit());
});

// ---------------------------------------------- Kalender der Leitung

/** Der Schritt, den public/kalender.js schickt. Gibt Status und die gelesene JSON-Antwort zurück. */
function kalenderSchritt(SeitenApp $app, string $geraet, array $felder, ?string $schutz = null): array
{
    $felder += ['aktion' => 'abwesend_setzen', 'antwort' => 'json'];
    $felder['schutz'] = $schutz ?? $app->schutz($geraet, '/admin?seite=kalender');
    $antwort = $app->anfrage($geraet, 'POST', '/admin', $felder);
    $json = json_decode($antwort['text'], true);
    wahr(is_array($json), 'Antwort ist JSON: ' . substr($antwort['text'], 0, 120));
    enthaelt('Content-Type: application/json', implode("\n", $antwort['kopf']));
    return ['status' => $antwort['status'], 'json' => $json];
}

test('Kalender-Seite: alle Kinder, genau die Werktage der nächsten drei Monate, eigenes Skript erlaubt', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender');
    gleich(200, $seite['status']);
    $kopf = implode("\n", $seite['kopf']);
    enthaelt("script-src 'self'", $kopf, 'nur eigene Skripte');
    enthaelt("connect-src 'self'", $kopf);
    enthaelt("default-src 'none'", $kopf);
    enthaelt('<script src="/kalender.js" defer></script>', $seite['text']);
    wahr(is_file(dirname(__DIR__) . '/public/kalender.js'), 'Skript-Datei liegt im Webroot');
    enthaeltNicht('<script>', $seite['text'], 'kein Skript im Seitentext');

    $kinder = $app->nb()->kinder();
    gleich(count($kinder), preg_match_all('/<tr data-kind="\d+">/', $seite['text']), 'eine Zeile je Kind');
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $tage = nb_werktage($heute, 3);
    preg_match_all('/<tr data-kind="' . (int) $kinder[0]['id'] . '">.*?<\/tr>/s', $seite['text'], $m);
    preg_match_all('/data-d="(\d{4}-\d{2}-\d{2})"/', $m[0][0], $d);
    gleich($tage, $d[1], 'die Spalten sind genau die Werktage');
    enthaelt('Eulen', $seite['text']);
    enthaelt('Füchse', $seite['text']);
    // Andere Seiten laden das Skript nicht.
    enthaeltNicht('kalender.js', $app->anfrage('l', 'GET', '/admin?seite=kinder')['text']);
});

test('Kalender-Seite: Punkte speichern wie das Skript, die Tabelle zeigt sie', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = (int) $app->nb()->kinder('UE3')[0]['id'];
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $tage = nb_werktage($heute, 3);
    $von = $tage[3];
    $bis = $tage[8];

    $a = kalenderSchritt($app, 'l', ['kind_id' => (string) $kind, 'von' => $von, 'bis' => $bis, 'art' => 'abwesend']);
    gleich(200, $a['status']);
    gleich(['ok' => true], $a['json']);
    foreach (array_slice($tage, 3, 6) as $tag) {
        wahr(isset($app->nb()->abwesendAm($tag)[$kind]), 'abwesend am ' . $tag);
    }
    wahr(!isset($app->nb()->abwesendAm($tage[9])[$kind]));
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender')['text'];
    preg_match('/<tr data-kind="' . $kind . '">.*?<\/tr>/s', $seite, $m);
    gleich(6, preg_match_all('/<td data-d="[^"]+" class="[^"]*\babwesend\b/', $m[0]), 'sechs Punkte in der Zeile');
    enthaeltNicht('krank', $seite, 'kein Wort krank auf der Seite');
    enthaeltNicht('Stift', $seite, 'keine Stift-Auswahl');
    enthaeltNicht('name="grund"', str_replace('type="hidden" name="grund"', '', $seite), 'keine Auswahl für den Grund');

    $a = kalenderSchritt($app, 'l', ['kind_id' => (string) $kind, 'von' => $tage[5], 'bis' => $bis, 'art' => 'frei']);
    gleich(true, $a['json']['ok']);
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender')['text'];
    preg_match('/<tr data-kind="' . $kind . '">.*?<\/tr>/s', $seite, $m);
    gleich(2, preg_match_all('/class="[^"]*\babwesend\b/', $m[0]), 'zwei Tage bleiben, der Rest ist entfernt');

    // „krank" nimmt der Server nicht mehr an.
    $a = kalenderSchritt($app, 'l', ['kind_id' => (string) $kind, 'von' => $von, 'bis' => $von, 'art' => 'krank']);
    gleich(422, $a['status']);
    gleich(false, $a['json']['ok']);

    // Falsche Angaben: Ablehnung mit Text, nichts gespeichert.
    $a = kalenderSchritt($app, 'l', ['kind_id' => (string) $kind, 'von' => $von, 'bis' => $von, 'art' => 'egal']);
    gleich(422, $a['status']);
    gleich(false, $a['json']['ok']);
    wahr($a['json']['text'] !== '');
});

test('Kalender-Seite: speichern nur für die angemeldete Leitung und nur mit Formular-Schutz', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = (int) $app->nb()->kinder('UE3')[0]['id'];
    $datum = seitenDatum();
    $felder = ['kind_id' => (string) $kind, 'von' => $datum, 'bis' => $datum, 'art' => 'abwesend'];

    // Ein fremdes Gerät ohne Anmeldung, mit seinem eigenen gültigen Schutz.
    $fremd = $app->schutz('x', '/admin');
    $a = kalenderSchritt($app, 'x', $felder, $fremd);
    gleich(403, $a['status']);
    gleich(false, $a['json']['ok']);
    // Die Leitung, aber ohne passenden Schutz.
    $a = kalenderSchritt($app, 'l', $felder, str_repeat('0', 64));
    gleich(403, $a['status']);
    // Eltern-Seite: der Link führt nicht zum Speichern.
    $a = kalenderSchritt($app, 'l', ['aktion' => 'link_neu', 'sicher' => '1'] + $felder);
    gleich(400, $a['status'], 'nur der Kalender-Schritt geht über diesen Weg');
    wahr(!isset($app->nb()->abwesendAm($datum)[$kind]), 'nichts gespeichert');

    $a = kalenderSchritt($app, 'l', $felder);
    gleich(200, $a['status']);
    wahr(isset($app->nb()->abwesendAm($datum)[$kind]));
});

test('Kalender-Seite: ohne JavaScript bleibt das Formular', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = (int) $app->nb()->kinder('U3')[0]['id'];
    $datum = seitenDatum();
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender')['text'];
    enthaelt('name="aktion" value="abwesend_neu"', $seite);
    $seite = $app->schicken('l', '/admin?seite=kalender', ['aktion' => 'abwesend_neu', 'seite' => 'kalender', 'kind_id' => (string) $kind, 'von' => $datum, 'bis' => $datum, 'grund' => 'abwesend']);
    enthaelt('Die Abwesenheit ist eingetragen', $seite['text']);
    wahr(isset($app->nb()->abwesendAm($datum)[$kind]));
});

// ---------------------------------------------- Kalender: wie viele Monate voraus

/** Die Tage in der Zeile des Kindes auf der Kalender-Seite. @return array<int,string> */
function kalenderSpalten(string $seite, int $kind): array
{
    preg_match('/<tr data-kind="' . $kind . '">.*?<\/tr>/s', $seite, $m);
    preg_match_all('/data-d="(\d{4}-\d{2}-\d{2})"/', $m[0] ?? '', $d);
    return $d[1];
}

/** Die Monate abschicken, wie das Formular am Kalender. Gibt die Antwort ohne Weiterleitung zurück. */
function kalenderMonateSchicken(SeitenApp $app, string $geraet, string $monate, ?string $schutz = null): array
{
    $felder = ['aktion' => 'kalender_monate', 'seite' => 'kalender', 'monate' => $monate];
    $felder['schutz'] = $schutz ?? $app->schutz($geraet, '/admin?seite=kalender');
    return $app->anfrage($geraet, 'POST', '/admin', $felder);
}

test('Kalender-Seite: ohne Wahl 3 Monate, die Auswahl 1, 2, 3, 6 steht als Formular am Kalender', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = (int) $app->nb()->kinder()[0]['id'];
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender')['text'];
    gleich(nb_werktage($heute, 3), kalenderSpalten($seite, $kind), 'ohne Wahl die Werktage von 3 Monaten');
    enthaelt('name="aktion" value="kalender_monate"', $seite, 'Formular für die Monate');
    preg_match('/<select name="monate">(.*?)<\/select>/s', $seite, $m);
    wahr(isset($m[1]), 'Auswahl der Monate');
    preg_match_all('/<option value="(\d+)"/', $m[1], $werte);
    gleich(['1', '2', '3', '6'], $werte[1], 'nur 1, 2, 3 und 6');
    enthaelt('<option value="3" selected>', $m[1], 'die Vorgabe ist vorausgewählt');
    enthaelt('>Anzeigen</button>', $seite, 'Knopf zum Abschicken, geht ohne JavaScript');
    gleich(3, $app->nb()->kalenderMonate());
});

test('Kalender-Seite: 6 Monate gespeichert gilt nach dem Neuladen und auf einem zweiten Gerät, kein neues Cookie', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = (int) $app->nb()->kinder()[0]['id'];
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');

    // Zum Vergleich: die Cookies, die ein vorhandener Schritt auf derselben Seite schickt.
    $vorher = $app->anfrage('l', 'POST', '/admin', ['aktion' => 'abwesend_neu', 'seite' => 'kalender', 'kind_id' => (string) $kind,
        'von' => seitenDatum(), 'bis' => seitenDatum(), 'grund' => 'abwesend', 'schutz' => $app->schutz('l', '/admin?seite=kalender')]);
    $namen = static function (array $antwort): array {
        $liste = [];
        foreach ($antwort['kopf'] as $zeile) {
            if (preg_match('/^Set-Cookie:\s*([^=]+)=/i', $zeile, $m) === 1) {
                $liste[] = $m[1];
            }
        }
        sort($liste);
        return $liste;
    };

    $antwort = kalenderMonateSchicken($app, 'l', '6');
    gleich(303, $antwort['status']);
    gleich('/admin?seite=kalender', $antwort['ziel'], 'zurück zum Kalender');
    gleich($namen($vorher), $namen($antwort), 'dieselben Cookies wie bei einem vorhandenen Schritt, kein neues');
    gleich('6', $app->nb()->einstellung('kalender_monate'), 'in den Einstellungen gespeichert');
    $seite = $app->anfrage('l', 'GET', $antwort['ziel'])['text'];
    enthaelt('Der Kalender zeigt jetzt die Werktage der nächsten 6 Monate', $seite);
    gleich(nb_werktage($heute, 6), kalenderSpalten($seite, $kind), 'die Werktage von 6 Monaten');
    enthaelt('<option value="6" selected>', $seite, 'die Wahl ist vorausgewählt');
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender')['text'];
    gleich(nb_werktage($heute, 6), kalenderSpalten($seite, $kind), 'auch nach dem Neuladen');

    // Ein zweites Gerät der Leitung mit eigener Anmeldung.
    $app->anmelden('zweites');
    $seite = $app->anfrage('zweites', 'GET', '/admin?seite=kalender')['text'];
    gleich(nb_werktage($heute, 6), kalenderSpalten($seite, $kind), 'auf dem zweiten Gerät');

    kalenderMonateSchicken($app, 'zweites', '1');
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender')['text'];
    gleich(nb_werktage($heute, 1), kalenderSpalten($seite, $kind), 'die Wahl vom zweiten Gerät gilt auch auf dem ersten');
});

test('Kalender-Seite: andere Zahlen als 1, 2, 3, 6 ändern die Wahl nicht', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = (int) $app->nb()->kinder()[0]['id'];
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    kalenderMonateSchicken($app, 'l', '2');
    foreach (['0', '12', 'abc', '', '-3', '6abc', '2.5'] as $wert) {
        $antwort = kalenderMonateSchicken($app, 'l', $wert);
        gleich(303, $antwort['status'], 'Wert ' . zeige($wert));
        $seite = $app->anfrage('l', 'GET', $antwort['ziel'])['text'];
        enthaelt('Wähl bitte 1, 2, 3 oder 6 Monate', $seite, 'Wert ' . zeige($wert));
        gleich('2', $app->nb()->einstellung('kalender_monate'), 'Wert ' . zeige($wert) . ' ändert nichts');
        gleich(nb_werktage($heute, 2), kalenderSpalten($seite, $kind), 'Wert ' . zeige($wert) . ': die Tabelle bleibt bei 2 Monaten');
    }
});

test('Kalender-Seite: eine Abwesenheit in etwa 5 Monaten ist bei 3 Monaten nicht zu sehen und bei 6 wieder da', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $kind = (int) $app->nb()->kinder('UE3')[0]['id'];
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $spaeter = (new DateTimeImmutable($heute))->modify('+5 months')->format('Y-m-d');
    $tag = array_values(array_filter(nb_werktage($heute, 6), static fn (string $t): bool => $t >= $spaeter))[0];
    $app->nb()->abwesenheitAnlegen($kind, $tag, $tag, 'abwesend');
    $punkt = '<td data-d="' . $tag . '" class="';

    kalenderMonateSchicken($app, 'l', '3');
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender')['text'];
    enthaeltNicht('data-d="' . $tag . '"', $seite, 'bei 3 Monaten nicht in der Tabelle');
    wahr(isset($app->nb()->abwesendAm($tag)[$kind]), 'bleibt gespeichert');

    kalenderMonateSchicken($app, 'l', '6');
    $seite = $app->anfrage('l', 'GET', '/admin?seite=kalender')['text'];
    preg_match('/<tr data-kind="' . $kind . '">.*?<\/tr>/s', $seite, $m);
    wahr(preg_match('/' . preg_quote($punkt, '/') . '[^"]*\babwesend\b/', $m[0]) === 1, 'bei 6 Monaten wieder als Punkt zu sehen');
});

test('Kalender-Seite: die Monate speichert nur die angemeldete Leitung und nur mit Formular-Schutz', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');

    // Ein fremdes Gerät ohne Anmeldung, mit seinem eigenen gültigen Schutz.
    $antwort = kalenderMonateSchicken($app, 'x', '6', $app->schutz('x', '/admin'));
    gleich(303, $antwort['status']);
    enthaelt('Melde dich bitte neu an', $app->anfrage('x', 'GET', $antwort['ziel'])['text']);
    gleich('', $app->nb()->einstellung('kalender_monate'), 'ohne Anmeldung nichts gespeichert');

    // Die Leitung, aber ohne passenden Schutz.
    kalenderMonateSchicken($app, 'l', '6', str_repeat('0', 64));
    gleich('', $app->nb()->einstellung('kalender_monate'), 'ohne Formular-Schutz nichts gespeichert');
    $antwort = $app->anfrage('l', 'POST', '/admin', ['aktion' => 'kalender_monate', 'seite' => 'kalender', 'monate' => '6']);
    gleich(303, $antwort['status']);
    gleich('', $app->nb()->einstellung('kalender_monate'), 'ganz ohne Formular-Schutz nichts gespeichert');
    gleich(3, $app->nb()->kalenderMonate());

    kalenderMonateSchicken($app, 'l', '6');
    gleich(6, $app->nb()->kalenderMonate(), 'mit Anmeldung und Schutz gespeichert');
});

// ---------------------------------------------------------------- Ampel

test('Ampel: Grün zeigt nur die Ampel, nichts zu tun', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);

    $seite = $app->anfrage('e', 'GET', '/');
    gleich(200, $seite['status']);
    enthaelt('Ampel auf Grün', $seite['text']);
    enthaelt('class="licht gruen an"', $seite['text']);
    enthaeltNicht('class="licht rot an"', $seite['text']);
    enthaelt('Du musst nichts tun', $seite['text']);
    enthaeltNicht('<h2>Mein Kind</h2>', $seite['text'], 'Bei Grün keine Auswahl');
    enthaeltNicht('<form', $seite['text'], 'Bei Grün kein Formular, kein Knopf');
    enthaeltNicht('Zeder', $seite['text'], 'Bei Grün keine Namen');
});

test('Ampel: die Leitung schaltet Gelb auf der Seite Tag, die Eltern sehen Gelb mit Hinweis und nichts zu tun', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);

    $seite = $app->anfrage('l', 'GET', '/admin');
    enthaelt('Ampel auf Grün', $seite['text'], 'Seite Tag der Leitung');
    enthaelt('Ampel auf Gelb schalten', $seite['text']);

    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $heute, ['aktion' => 'gelb', 'seite' => 'tag', 'datum' => $heute, 'an' => '1', 'hinweis' => 'Zwei krank <b>heute</b>']);
    enthaelt('Die Ampel steht für die Eltern auf Gelb', $seite['text']);
    enthaelt('Gelb ausschalten', $seite['text']);

    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('Ampel auf Gelb', $seite['text']);
    enthaelt('class="licht gelb an"', $seite['text']);
    enthaelt('Hinweis der Leitung:</strong> Zwei krank &lt;b&gt;heute&lt;/b&gt;', $seite['text'], 'Hinweis steht da, HTML darin ist entschärft');
    enthaelt('Im Moment musst du nichts tun', $seite['text']);
    enthaeltNicht('<h2>Mein Kind</h2>', $seite['text']);
    enthaeltNicht('<form', $seite['text']);

    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $heute, ['aktion' => 'gelb', 'seite' => 'tag', 'datum' => $heute, 'an' => '0']);
    enthaelt('Gelb ist ausgeschaltet', $seite['text']);
    enthaelt('Ampel auf Grün', $app->anfrage('e', 'GET', '/')['text']);
});

test('Ampel: ausgelöst ist Rot (auch mit Gelb), nur dann gibt es Liste und Auswahl; andere Tage zeigen ihre Farbe', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'gelb', 'seite' => 'tag', 'datum' => $datum, 'an' => '1', 'hinweis' => '']);

    // Heute Grün, übermorgen Gelb: der Tag steht zum Blättern da.
    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('Ampel auf Grün', $seite['text']);
    enthaelt('href="/?tag=' . $datum . '"><span class="licht klein gelb an"', $seite['text'], 'Der gelbe Tag ist verlinkt');
    $seite = $app->anfrage('e', 'GET', '/?tag=' . $datum);
    enthaelt('Ampel auf Gelb', $seite['text']);
    enthaeltNicht('Hinweis der Leitung', $seite['text'], 'Ohne Hinweis keine Hinweis-Zeile');

    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    enthaelt('Ampel auf Rot', $seite['text'], 'Seite Tag der Leitung');
    enthaelt('Die Eltern sehen Rot', $seite['text']);

    $seite = $app->anfrage('e', 'GET', '/?tag=' . $datum);
    enthaelt('Ampel auf Rot', $seite['text']);
    enthaelt('class="licht rot an"', $seite['text']);
    enthaelt('für Ü3', $seite['text']);
    enthaelt('U3 läuft normal', $seite['text'], 'Nur Ü3 ist ausgelöst');
    enthaelt('<h2>Mein Kind</h2>', $seite['text'], 'Bei Rot gibt es etwas zu tun');
    enthaelt('Zeder', $seite['text']);
    enthaelt('href="/"><span class="licht klein gruen an"', $seite['text'], 'Heute ist grün');
});

// ---------------------------------------------------------------- Liste direkt unter der Ampel

test('Rot: die Liste mit den Plätzen steht direkt unter der Ampel, die Auswahl des Kindes ist zugeklappt', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');

    // Ohne Auswahl: kurze Karte, Ankreuz-Liste zugeklappt, danach gleich die Liste
    $text = $app->anfrage('e', 'GET', $link)['text'];
    enthaelt('<details class="wechsel"><summary>Dein Kind auswählen</summary>', $text, 'Die Auswahl ist zugeklappt');
    enthaeltNicht('<details class="wechsel" open', $text);
    $ampel = strpos($text, 'Ampel auf Rot');
    $liste = strpos($text, '<section class="karte bereich">');
    wahr($ampel !== false && $liste !== false && $ampel < $liste, 'Erst die Ampel, dann die Liste');
    $dazwischen = substr($text, $ampel, $liste - $ampel);
    gleich(1, substr_count($dazwischen, '<section'), 'Zwischen Ampel und Liste steht nur die kurze Karte „Mein Kind“');
    wahr(strpos($dazwischen, '<details class="wechsel">') < strpos($dazwischen, 'name="kinder[]"'), 'Die Namen zum Ankreuzen stehen nur in der zugeklappten Auswahl');
    enthaelt('hat einen Platz', substr($text, $liste), 'Die Liste zeigt, wer einen Platz hat');

    // Auswählen geht wie vorher
    $seite = $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    enthaelt('Deine Auswahl ist gespeichert', $seite['text']);
    $text = $seite['text'];

    // Mit Auswahl: das eigene Kind mit Stand oben, die Liste direkt danach, das eigene Kind darin hervorgehoben
    $kind = strpos($text, '<div class="kind">');
    $liste = strpos($text, '<section class="karte bereich">');
    wahr($kind !== false && $liste !== false && $kind < $liste, 'Erst das eigene Kind, dann die Liste');
    enthaelt('<span class="marke sicher">hat einen Platz</span>', substr($text, $kind, $liste - $kind), 'Der Stand des eigenen Kindes steht oben');
    enthaelt('Platz abgeben', substr($text, $kind, $liste - $kind));
    enthaelt('<li class="eigen">', substr($text, $liste), 'Das eigene Kind ist in der Liste hervorgehoben');
    enthaelt('<summary>Kind neu auswählen</summary>', $text);
    enthaeltNicht('Auswahl ändern', $text);
    enthaeltNicht('Dein Kind auswählen', $text);

    // Abgeben und wieder nehmen gehen wie vorher
    $seite = $app->schicken('e', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist abgegeben', $seite['text']);
    $seite = $app->schicken('e', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist belegt', $seite['text']);
    gleich($sicher, mitPlatz($app->nb(), $tagId, 'sicher'), 'Der wieder genommene Platz ist wieder ein sicherer Platz');
});

test('Liste je Bereich: „Platz abgegeben (N)“ ist zugeklappt wie „Ohne Platz“, nur wenn es solche Kinder gibt', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    $nb = $app->nb();
    $nb->setzeNamenVerstecken(false);
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');

    $text = $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'];
    enthaeltNicht('Platz abgegeben (', $text, 'Ohne abgegebene Plätze keine Zeile');

    $nb->schritt($tagId, $sicher[0], 'abgabe', 'eltern', nb_jetzt());
    $nb->schritt($tagId, $sicher[1], 'abgabe', 'eltern', nb_jetzt());
    $text = $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'];
    $anfang = strpos($text, '<details><summary>Platz abgegeben (2)</summary>');
    wahr($anfang !== false, 'Eine Zeile mit der Zahl, zugeklappt');
    enthaeltNicht('<h3>Platz abgegeben</h3>', $text, 'Keine offene Liste mehr');
    $liste = substr($text, (int) $anfang, (int) strpos($text, '</details>', (int) $anfang) - (int) $anfang);
    foreach ([$sicher[0], $sicher[1]] as $id) {
        enthaelt('<li><span>' . e(nb_kindname((array) $nb->kind($id))) . ' ', $liste, 'Das Kind steht in der zugeklappten Liste');
    }
    enthaelt('<details><summary>Ohne Platz (', $text, '„Ohne Platz“ bleibt, wie es ist');

    // Namen versteckt: dort gibt es keine Liste und keine Zeile.
    $nb->setzeNamenVerstecken(true);
    enthaeltNicht('Platz abgegeben (', $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'], 'Versteckte Namen: keine Liste');
});

// ---------------------------------------------------------------- Neuester Kommentar unter der Ampel

/** Die kurze Zeile zum neuesten Kommentar aus der Seite; '' ohne sie. */
function kommentarKurz(string $html): string
{
    return preg_match('~<p class="kommentar-kurz">.*?</p>~s', $html, $m) === 1 ? $m[0] : '';
}

test('Rot: der neueste Kommentar steht als kurze Zeile unter der Ampel, mit Sprung zur Karte „Kommentare“', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $admin = '/admin?seite=tag&datum=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', $admin, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    $nb = $app->nb();
    $sicher = mitPlatz($nb, (int) $nb->tag($datum, 'UE3')['id'], 'sicher');
    $kind = $nb->kind($sicher[0]);
    wahr($kind !== null, 'Das Kind gibt es');
    $von = 'Eltern von ' . nb_kindname($kind);

    // Ohne Kommentare: von der Zeile nichts in der Seite, die Karte hat ihr Sprungziel
    $text = $app->anfrage('e', 'GET', $link)['text'];
    enthaeltNicht('kommentar-kurz', $text, 'Ohne Kommentare');
    enthaeltNicht('href="#kommentare"', $text, 'Ohne Kommentare kein Sprung');
    gleich(1, substr_count($text, 'id="kommentare"'), 'Das Sprungziel steht genau einmal auf der Seite');
    enthaelt('Noch keine Kommentare.', $text);

    // Genau ein Kommentar: „Zu den Kommentaren“
    $app->schicken('l', $admin, ['aktion' => 'kommentar', 'seite' => 'tag', 'datum' => $datum, 'text' => 'Bitte Hausschuhe mitbringen.']);
    $zeile = kommentarKurz($app->anfrage('e', 'GET', $link)['text']);
    enthaelt('<span class="von">Leitung</span>', $zeile, 'Ein Kommentar der Leitung');
    enthaelt('Bitte Hausschuhe mitbringen.', $zeile);
    enthaelt('<a href="#kommentare">Zu den Kommentaren</a>', $zeile);

    // Ein langer Kommentar der Eltern: in der Zeile gekürzt (Zeichen, nicht Bytes), unten ganz
    $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    $lang = "Zeile eins\n\nZeile   zwei: " . str_repeat('Bärenhöhle ', 10);
    $seite = $app->schicken('e', $link, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => $lang]);
    $zeile = kommentarKurz($seite['text']);
    enthaelt('<span class="von">' . e($von) . '</span>', $zeile, 'Der neueste ist jetzt der lange der Eltern');
    enthaelt('Zeile eins Zeile zwei: ' . rtrim(str_repeat('Bärenhöhle ', 7)) . '…', $zeile, 'Umbrüche und Leerzeichen zu einem, nach 100 Zeichen gekürzt');
    enthaeltNicht(str_repeat('Bärenhöhle ', 8), $zeile);
    enthaeltNicht('<br', $zeile);
    enthaelt('<a href="#kommentare">Alle 2 Kommentare</a>', $zeile);
    enthaelt(trim(str_repeat('Bärenhöhle ', 10)), substr($seite['text'], (int) strpos($seite['text'], 'id="kommentare"')), 'Unten steht der lange Kommentar ganz');

    // Noch einer, mit Sonderzeichen: er ist der neueste, als Text, nicht als HTML
    $text = $app->schicken('e', $link, ['aktion' => 'kommentar', 'datum' => $datum, 'text' => 'Danke & bis morgen <b>fett</b>'])['text'];
    $zeile = kommentarKurz($text);
    enthaelt('Danke &amp; bis morgen &lt;b&gt;fett&lt;/b&gt;', $zeile);
    enthaeltNicht('Bärenhöhle', $zeile, 'Nur der neueste steht in der Zeile');
    enthaeltNicht('<b>fett</b>', $text);
    enthaelt('<a href="#kommentare">Alle 3 Kommentare</a>', $zeile);
    wahr(preg_match('~<span class="zeit">\d{1,2}:\d{2}</span>~', $zeile) === 1, 'Die Uhrzeit steht in der Zeile');
    gleich(1, substr_count($text, 'class="kommentar-kurz"'), 'Genau eine Zeile');

    // Ort: zwischen Ampel (samt Links zu anderen Tagen) und „Mein Kind“, keine eigene Karte
    $ampel = strpos($text, '<section class="karte ampel rot">');
    $kurz = strpos($text, '<p class="kommentar-kurz">');
    $mein = strpos($text, '<section class="karte mein">');
    $liste = strpos($text, '<section class="karte bereich">');
    wahr($ampel !== false && $kurz !== false && $mein !== false && $liste !== false, 'Ampel, Zeile, Mein Kind und Liste stehen auf der Seite');
    wahr($ampel < $kurz && $kurz < $mein && $mein < $liste, 'Ampel, Zeile, Mein Kind, Liste');
    gleich(1, substr_count(substr($text, $ampel + 1, $liste - $ampel - 1), '<section'), 'Zwischen Ampel und Liste nur die Karte „Mein Kind“');

    // Die Karte unten: alle drei, der älteste zuerst, mit dem Sprungziel
    $karte = substr($text, (int) strpos($text, '<section class="karte" id="kommentare"><h2>Kommentare</h2>'));
    wahr(strpos($text, '<section class="karte" id="kommentare"><h2>Kommentare</h2>') > $liste, 'Die Karte bleibt unter den Listen');
    gleich(1, substr_count($text, 'id="kommentare"'), 'Das Sprungziel steht genau einmal auf der Seite');
    gleich(3, substr_count($karte, '<li><p class="von">'), 'Unten stehen alle Kommentare');
    $a = strpos($karte, 'Bitte Hausschuhe');
    $b = strpos($karte, 'Bärenhöhle');
    $c = strpos($karte, 'Danke &amp; bis morgen');
    wahr($a !== false && $b !== false && $c !== false && $a < $b && $b < $c, 'Unten der älteste zuerst');
});

// ---------------------------------------------------------------- Verlauf nur für die Leitung

test('Verlauf: nur die Leitung sieht ihn; Eltern nehmen den eigenen Schritt bei „Mein Kind“ zurück', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $link = '/?tag=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');

    $app->schicken('e1', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    $seite = $app->schicken('e1', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist abgegeben', $seite['text']);
    gleich(1, count($app->nb()->verlauf($tagId)), 'Der Schritt steht im Verlauf');

    // Eltern (die eigenen und fremde): kein Verlauf, keine Uhrzeiten von Schritten, kein Rückgängig-Knopf
    foreach (['e1' => $seite['text'], 'e2' => $app->anfrage('e2', 'GET', $link)['text']] as $geraet => $text) {
        enthaelt('Ampel auf Rot', $text, $geraet);
        enthaeltNicht('<h2>Verlauf</h2>', $text, $geraet);
        enthaeltNicht('class="verlauf"', $text, $geraet);
        enthaeltNicht('verlauf_id', $text, $geraet);
        enthaeltNicht('Rückgängig', $text, $geraet);
        enthaeltNicht('class="zeit"', $text, $geraet . ': keine Uhrzeiten, solange es keinen Kommentar gibt');
    }
    enthaelt('Platz doch wieder nehmen', $seite['text'], 'Der eigene Schritt lässt sich bei „Mein Kind“ zurücknehmen');
    enthaelt('Die Leitung sieht alle Änderungen', $seite['text']);

    // Leitung: Verlauf wie vorher, mit Rückgängig
    $text = $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum)['text'];
    enthaelt('<h2>Verlauf</h2>', $text, 'Seite Tag der Leitung');
    enthaelt('<ul class="verlauf">', $text);
    enthaelt('Platz abgegeben <span class="leise">· Eltern</span>', $text);
    enthaelt('name="verlauf_id"', $text, 'Die Leitung kann jeden Schritt zurücknehmen');
    enthaelt('Rückgängig', $text);

    // Eltern: ein Klick, der sichere Platz ist wieder da; auch das steht nur bei der Leitung im Verlauf
    $seite = $app->schicken('e1', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    enthaelt('Der Platz ist belegt', $seite['text']);
    gleich($sicher, mitPlatz($app->nb(), $tagId, 'sicher'), 'Der sichere Platz ist wieder da');
    enthaeltNicht('Platz wieder genommen', $seite['text']);
    enthaelt('Platz wieder genommen', $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum)['text']);
});

// ---------------------------------------------------------------- Fragen und Antworten

test('Fragen und Antworten: stehen bei Grün, Gelb und Rot auf der Eltern-Seite, ohne Formular und ohne Namen', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);

    // Grün
    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('Ampel auf Grün', $seite['text']);
    // Die ganze Karte ist zu: nur eine Zeile mit der Zahl der Fragen, darin jede Frage für sich.
    enthaelt('<section class="karte faq"><details class="klappe"><summary><h2>Fragen und Antworten (16)</h2></summary>'
        . '<p class="leise">So werden die Plätze bei einer Notbetreuung vergeben.</p><div class="fragen">', $seite['text'], 'Bei Grün: eine Zeile, zugeklappt');
    enthaeltNicht('<details class="klappe" open', $seite['text'], 'Die Karte ist zu');
    $anfang = strpos($seite['text'], '<section class="karte faq">');
    $ende = strpos($seite['text'], '</div></details></section>', (int) $anfang);
    wahr($anfang !== false && $ende !== false, 'Die Karte ist geschlossen');
    $karte = substr($seite['text'], (int) $anfang, $ende - $anfang);
    enthaelt('<summary>Wer bekommt zuerst einen Platz?</summary>', $karte, 'Die Fragen stehen in der Karte');
    enthaelt('am seltensten einen Platz hatten', $karte);
    gleich(16, substr_count($karte, '<details class="zeile">'), 'Sechzehn Fragen (Weitergeben, Tauschen, Plätze streichen), jede zugeklappt');
    gleich(16, substr_count($seite['text'], '<details class="zeile">'), 'Keine Frage außerhalb der Karte');
    enthaeltNicht('<details class="zeile" open', $seite['text']);
    enthaeltNicht('<form', $seite['text'], 'Die Fragen bringen kein Formular mit');
    enthaeltNicht('Zeder', $seite['text'], 'Die Fragen bringen keine Namen mit');

    // Gelb
    $app->schicken('l', '/admin?seite=tag&datum=' . $heute, ['aktion' => 'gelb', 'seite' => 'tag', 'datum' => $heute, 'an' => '1', 'hinweis' => '']);
    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('Ampel auf Gelb', $seite['text']);
    enthaelt('<h2>Fragen und Antworten (16)</h2>', $seite['text'], 'Bei Gelb');
    enthaeltNicht('<form', $seite['text']);

    // Rot: unter Liste und Kommentaren, vor dem Fuß
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    $seite = $app->anfrage('e', 'GET', '/?tag=' . $datum);
    enthaelt('Ampel auf Rot', $seite['text']);
    enthaelt('<h2>Fragen und Antworten (16)</h2>', $seite['text'], 'Bei Rot');
    wahr(strpos($seite['text'], '<h2>Kommentare</h2>') < strpos($seite['text'], '<h2>Fragen und Antworten (16)</h2>'), 'Die Fragen stehen unter den Kommentaren');
    wahr(strpos($seite['text'], '<h2>Fragen und Antworten (16)</h2>') < strpos($seite['text'], '<footer class="fuss">'), 'Die Fragen stehen vor dem Fuß');
    enthaeltNicht('<details class="klappe" open', $seite['text'], 'Bei Rot ist die Karte auch zu');

    // Die Seite der Leitung und die Passwort-Seite haben sie nicht
    enthaeltNicht('Fragen und Antworten', $app->anfrage('l', 'GET', '/admin')['text']);
});

test('Fragen und Antworten: Platzzahlen und Schließzeit folgen den Einstellungen der Leitung', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->nb()->setzeSchliesszeit('18:00'); // die Vorgabe, die die Seite nennen soll
    $app->anmelden('l');

    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('12 Plätze für U3 und 15 Plätze für Ü3', $seite['text'], 'Vorgabe');
    enthaelt('Bis zu 10 davon werden gleich beim Auslösen vergeben', $seite['text']);
    enthaelt('Am Abend des Tages um 18:00 Uhr', $seite['text'], 'Vorgabe');

    $seite = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'einstellungen', 'seite' => 'einstellungen', 'schliesszeit' => '17:30', 'plaetze_U3' => '11', 'plaetze_UE3' => '14']);
    enthaelt('Die Einstellungen sind gespeichert', $seite['text']);
    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('11 Plätze für U3 und 14 Plätze für Ü3', $seite['text'], 'Geänderte Platzzahl');
    enthaelt('Am Abend des Tages um 17:30 Uhr', $seite['text'], 'Geänderte Schließzeit');
});

test('Ampel: Gelb schalten kann nur die angemeldete Leitung', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $felder = ['aktion' => 'gelb', 'seite' => 'tag', 'datum' => $heute, 'an' => '1', 'hinweis' => 'x'];

    $seite = $app->schicken('fremd', '/admin', $felder);
    enthaelt('Melde dich bitte neu an', $seite['text']);
    gleich('gruen', $app->nb()->ampel($heute));

    // Über die Eltern-Seite geht es auch nicht.
    $antwort = $app->anfrage('fremd', 'POST', '/', $felder + ['schutz' => $app->schutz('fremd', '/admin')]);
    gleich('gruen', $app->nb()->ampel($heute));

    $app->anmelden('l');
    $antwort = $app->anfrage('l', 'POST', '/admin', $felder + ['schutz' => str_repeat('a', 64)]);
    gleich(303, $antwort['status']);
    gleich('gruen', $app->nb()->ampel($heute), 'Ohne Formular-Schutz nichts');

    $app->schicken('l', '/admin?seite=tag&datum=' . $heute, $felder);
    gleich('gelb', $app->nb()->ampel($heute));
});

test('Aussehen: jede Seite zeigt das Logo aus dem Ordner der Kita, die Farben stehen im Stylesheet', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->kita = testKitaOrdner();
    // Eltern-Seite, Anmeldung der Leitung, eine Fehlerseite und die Seiten der Leitung.
    $seiten = [
        $app->anfrage('e', 'GET', '/'),
        $app->anfrage('e', 'GET', '/admin'),
        $app->anfrage('e', 'GET', '/gibt-es-nicht'),
        $app->anfrage('e', 'GET', '/datenschutz'),
    ];
    $app->anmelden('l');
    foreach (['tag', 'kinder', 'kalender', 'einstellungen'] as $seite) {
        $seiten[] = $app->anfrage('l', 'GET', '/admin?seite=' . $seite);
    }
    foreach ($seiten as $seite) {
        gleich(1, preg_match_all('/<img class="logo" src="\/logo\.png" width="352" height="83" alt="Kita Beispiel">/', $seite['text']), 'genau ein Logo mit Alternativtext');
        // Bilder dürfen nur von der eigenen Adresse kommen; das Logo kommt von dort.
        $csp = implode("\n", preg_grep('/^Content-Security-Policy:/i', $seite['kopf']) ?: []);
        enthaelt("img-src 'self'", $csp);
    }
    // Das Logo liegt nicht mehr unter public/.
    wahr(!is_file(dirname(__DIR__) . '/public/logo.png'), 'kein public/logo.png');
    $logo = $app->anfrage('x', 'GET', '/logo.png');
    gleich(200, $logo['status']);
    gleich(file_get_contents($app->kita . '/logo.png'), $logo['text'], 'genau die Datei logo.png aus dem Ordner der Kita');
    $css = (string) file_get_contents(dirname(__DIR__) . '/public/app.css');
    enthaelt('--orange: #f49717;', $css, 'Orange der Website');
    enthaelt('--hausgruen: #84bc00;', $css, 'Grün der Website');
    enthaeltNicht('url(', $css, 'nichts wird von außen geladen');
});

test('/logo.png liefert nur das Logo aus dem Ordner der Kita, ohne Cookie; keine andere Datei über diesen Weg', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $app->mitZugang = false;
    $app->kita = testKitaOrdner();
    // Neben dem Logo liegt im Ordner noch eine Datei, die nie herauskommen darf.
    file_put_contents($app->kita . '/geheim.txt', 'NICHT-AUSLIEFERN-GEHEIM');
    $png = (string) file_get_contents($app->kita . '/logo.png');

    $logo = $app->anfrage('x', 'GET', '/logo.png');
    gleich(200, $logo['status']);
    gleich($png, $logo['text'], 'das Logo');
    enthaelt('Content-Type: image/png', implode("\n", $logo['kopf']));
    gleich([], preg_grep('/^Set-Cookie:/i', $logo['kopf']), 'kein Cookie');
    gleich('', $app->keks('x', 'nb_g'), 'keine Kennung des Browsers');

    // Kein anderer Name, kein „..“, keine Angabe in der Anfrage führt zu einer anderen Datei.
    $versuche = [
        '/logo.png?datei=../src/kern.php', '/logo.png?../../kita.txt', '/logo.png/', '/logo.png/../kita.txt',
        '/../kita.txt', '/kita.txt', '/geheim.txt', '/%2e%2e/kita.txt', '/logo.png%00.txt', '/LOGO.PNG',
        '/public/logo.png', '/kita-beispiel/kita.txt', '/../src/kern.php', '/logo.php', '/logo.png.bak',
    ];
    foreach ($versuche as $adresse) {
        $seite = $app->anfrage('x', 'GET', $adresse);
        if ($seite['text'] === $png) {
            continue; // das Logo selbst (z. B. mit angehängter Abfrage) ist erlaubt
        }
        gleich(404, $seite['status'], $adresse);
        foreach (['NICHT-AUSLIEFERN-GEHEIM', 'NAME=', 'GEBAUT=', '<?php', 'declare(strict_types'] as $nadel) {
            enthaeltNicht($nadel, $seite['text'], $adresse);
        }
    }
    $post = $app->anfrage('x', 'POST', '/logo.png', ['a' => 'b']);
    wahr($post['text'] !== $png, 'POST liefert das Logo nicht');

    // Ohne Ordner der Kita gibt es unter /logo.png nichts (Seite nicht gefunden), ohne Fehler.
    $app->kita = null;
    $ohne = $app->anfrage('y', 'GET', '/logo.png');
    gleich(404, $ohne['status']);
    enthaelt('Seite nicht gefunden', $ohne['text']);
});

test('ohne Ordner der Kita (oder mit kaputtem): kein Logo, kein eigener Satz, kein Fehler', function () use ($cgi) {
    $kaputt = testKitaOrdner(false);
    file_put_contents($kaputt . '/logo.png', 'kein Bild');
    file_put_contents($kaputt . '/kita.txt', "\xff\xfe kaputt\nNAME\n=\n");
    $leer = testKitaOrdner(false);
    file_put_contents($leer . '/kita.txt', '');
    foreach ([null, sys_get_temp_dir() . '/nb-kita-gibt-es-nicht', $kaputt, $leer] as $ordner) {
        $app = new SeitenApp($cgi);
        $app->mitZugang = false;
        $app->kita = $ordner;
        $was = $ordner === null ? 'ohne Angabe' : basename($ordner);
        $seiten = [
            '/' => $app->anfrage('e', 'GET', '/'),
            '/l' => $app->anfrage('e', 'GET', '/l'),
            '/admin' => $app->anfrage('l', 'GET', '/admin'),
            '/datenschutz' => $app->anfrage('d', 'GET', '/datenschutz'),
        ];
        foreach ($seiten as $adresse => $seite) {
            gleich(200, $seite['status'], $was . ' ' . $adresse);
            enthaeltNicht('<img', $seite['text'], $was . ' ' . $adresse . ': kein Logo');
            enthaelt('<div class="haus"><div class="haus-innen"></div></div>', $seite['text'], $was . ' ' . $adresse . ': der Kopf bleibt');
            if ($adresse !== '/datenschutz') {
                enthaeltNicht('gebaut', $seite['text'], $was . ' ' . $adresse . ': kein Satz, wer die App gebaut hat');
            }
        }
        $datenschutz = $seiten['/datenschutz']['text'];
        gleich(0, substr_count($datenschutz, 'gebaut'), $was . ': auf „Datenschutz“ kein Satz, wer die App gebaut hat');
        enthaelt('</section><p class="leise">' . mitNtfyLink(e(Ansicht::KI_SATZ)) . '</p>', $datenschutz,
            $was . ': nach der letzten Karte direkt der Satz zur KI');
        enthaelt(Ansicht::GESPERRT_SATZ, $seiten['/l']['text'], $was . ': die gesperrte Seite wie immer');
        enthaelt('<body class="offene-ampel">', $seiten['/']['text'], $was . ': / ohne Zugang zeigt die offene Ampel');
        gleich(404, $app->anfrage('e', 'GET', '/logo.png')['status'], $was . ': kein Logo unter /logo.png');
    }
});

// ---------------------------------------------------------------- Anleitung „Mitteilung aufs Handy bei Rot“

/** Die Anleitung aus der Seite; prüft dabei die Lage: direkt nach den Fragen und Antworten, danach höchstens noch der Fuß. */
function ntfyKarteAusSeite(string $text, string $was): string
{
    $karte = strpos($text, '<section class="karte ntfy-anleitung">');
    $faq = strpos($text, '<section class="karte faq">');
    wahr($karte !== false, $was . ': die Anleitung steht da');
    wahr($faq !== false && $faq < $karte, $was . ': die Anleitung steht nach „Fragen und Antworten“');
    gleich(1, substr_count(substr($text, (int) $faq, $karte - $faq), '<section'), $was . ': direkt danach, nichts dazwischen');
    $ende = strpos($text, '</section>', (int) $karte);
    wahr($ende !== false, $was . ': die Anleitung ist geschlossen');
    $ende += strlen('</section>');
    $main = strpos($text, '</main>', $ende);
    wahr($main !== false, $was . ': die Anleitung steht im Inhalt der Seite');
    $danach = substr($text, $ende, $main - $ende);
    wahr($danach === '' || str_starts_with($danach, '<footer class="fuss">'), $was . ': danach kommt nur noch der Fuß');
    enthaeltNicht('<section', $danach, $was . ': keine Karte mehr nach der Anleitung');
    $fuss = strpos($text, '<footer class="fuss">');
    wahr($fuss === false || $fuss > $karte, $was . ': der Fuß bleibt das Letzte');
    return substr($text, (int) $karte, $ende - $karte);
}

/** In der Anleitung genau drei Links: die Seite von ntfy und die App in beiden Läden, sonst nichts nach außen. */
function ntfyLinksInAnleitung(string $karte, string $was): void
{
    enthaelt('Mit der App ' . linkNachAussen('https://ntfy.sh', 'Ntfy') . ' bekommst du', $karte, $was . ': Link zur Seite von ntfy');
    enthaelt('Lade die App „ntfy“ (' . linkNachAussen('https://apps.apple.com/app/ntfy/id1625396347', 'App Store') . ' oder '
        . linkNachAussen('https://play.google.com/store/apps/details?id=io.heckel.ntfy', 'Google Play') . ').', $karte, $was . ': Links zur App in den Läden');
    gleich(3, substr_count($karte, '<a '), $was . ': genau drei Links');
    gleich(3, substr_count($karte, ' rel="noopener noreferrer">'), $was . ': jeder ohne Referrer');
    gleich([], fremdeVerweise($karte), $was . ': sonst nichts nach außen');
}

test('Eltern-Seite: die Anleitung „Mitteilung aufs Handy bei Rot“ steht bei Grün, Gelb und Rot ganz unten nach den Fragen und Antworten (vor dem Fuß), nur wenn Ntfy an ist', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $jetzt = nb_jetzt();
    $schluessel = 'tk_erfunden_nur_fuer_den_test_4711';
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    // Erst auslösen, dann Ntfy eintragen: so wird beim Auslösen nichts gesendet.
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    $nb = $app->nb();
    $nb->kommentarAnlegen($datum, 'Eltern von Ahorn', 'Danke!', $jetzt);

    // Nicht eingerichtet: keine Anleitung.
    enthaeltNicht('ntfy-anleitung', $app->anfrage('e', 'GET', '/')['text'], 'Ohne Server und Thema');
    enthaeltNicht('ntfy-anleitung', $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'], 'Ohne Server und Thema, bei Rot');

    // Eingerichtet, aber noch nicht eingeschaltet: keine Anleitung.
    $nb->setzeNtfyServer('https://ntfy.example.org', 'beispiel-ampel', $schluessel, false, $jetzt);
    enthaeltNicht('ntfy-anleitung', $app->anfrage('e', 'GET', '/')['text'], 'Eingerichtet, von der Leitung nicht eingeschaltet');

    // Eingeschaltet: bei Grün, Gelb und Rot.
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, $jetzt);
    $gruen = $app->anfrage('e', 'GET', '/')['text'];
    enthaelt('Ampel auf Grün', $gruen);
    $nb->setzeGelb($heute, true, '', $heute);
    $gelb = $app->anfrage('e', 'GET', '/')['text'];
    enthaelt('Ampel auf Gelb', $gelb);
    $rot = $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'];
    enthaelt('Ampel auf Rot', $rot);
    $nb->setzeNamenVerstecken(true);
    $versteckt = $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'];
    $nb->setzeNamenVerstecken(false);

    foreach (['Grün' => $gruen, 'Gelb' => $gelb, 'Rot' => $rot, 'Rot, Namen versteckt' => $versteckt] as $was => $text) {
        $karte = ntfyKarteAusSeite($text, $was);
        // Die ganze Karte ist zu: eine Zeile, darin gleich der Satz und die Schritte, ohne zweites Aufklappen.
        enthaelt('<section class="karte ntfy-anleitung"><details class="klappe" id="ntfy"><summary><h2>Mitteilung aufs Handy bei Rot</h2></summary>'
            . '<p class="leise">Freiwillig:', $karte, $was . ': eine Zeile, darin der Satz');
        enthaeltNicht('<details class="klappe" open', $karte, $was . ': die Karte ist zu');
        gleich(1, substr_count($karte, '<details'), $was . ': nur einmal aufklappen');
        enthaeltNicht('So richtest du es ein', $karte, $was);
        enthaelt('</ol>', $karte, $was . ': die Schritte stehen darin');
        wahr(str_ends_with($karte, '</details></section>'), $was . ': alles steht in der Zeile');
        enthaelt('<code>beispiel-ampel</code>', $karte, $was . ': das Thema zum Abtippen');
        enthaelt('Anderen Server verwenden', $karte, $was . ': ein anderer Server als ntfy.sh braucht den Schritt');
        enthaelt('<code>https://ntfy.example.org</code>', $karte, $was . ': die Adresse zum Abtippen');
        enthaelt(Ansicht::NTFY_AKKU_SATZ, $karte, $was . ': eigener Server: der Hinweis zum Akku bei Android');
        ntfyLinksInAnleitung($karte, $was);
        enthaeltNicht('src=', $karte, $was . ': nichts geladen');
        enthaeltNicht($schluessel, $text, $was . ': der Zugangs-Schlüssel steht nirgends auf der Seite');
        gleich(1, substr_count($text, 'ntfy-anleitung'), $was . ': genau einmal');
    }
    // Bei Rot nach den Listen und Kommentaren, außerhalb der Hülle für zwei Spalten.
    $kommentare = strpos($rot, '<h2>Kommentare</h2>');
    $karte = strpos($rot, '<section class="karte ntfy-anleitung">');
    wahr($kommentare !== false && $kommentare < $karte, 'Rot: die Anleitung steht nach den Kommentaren');
    $vorher = substr($rot, 0, (int) $karte);
    gleich(substr_count($vorher, '<div'), substr_count($vorher, '</div>'), 'Rot: die Hülle ist vor der Anleitung geschlossen');
    foreach (['Rot' => $rot, 'Rot, Namen versteckt' => $versteckt] as $was => $text) {
        $fuss = strpos($text, '<footer class="fuss">');
        wahr($fuss !== false && $fuss > strpos($text, '<section class="karte ntfy-anleitung">'), $was . ': der Fuß steht da, nach der Anleitung');
    }
    foreach (['Grün' => $gruen, 'Gelb' => $gelb] as $was => $text) {
        enthaeltNicht('<footer class="fuss">', $text, $was . ': ohne Fuß ist die Anleitung das Letzte');
    }

    // Der Server ntfy.sh (auch mit Schrägstrich, groß geschrieben): kein Schritt mit der Adresse.
    $nb->setzeNtfyServer('https://NTFY.sh/', 'beispiel-ampel', '', false, $jetzt);
    $karte = ntfyKarteAusSeite($app->anfrage('e', 'GET', '/')['text'], 'ntfy.sh');
    enthaelt('<code>beispiel-ampel</code>', $karte);
    enthaeltNicht('Anderen Server verwenden', $karte, 'Bei ntfy.sh kein Schritt mit der Adresse');
    enthaeltNicht('<code>https://', $karte, 'Bei ntfy.sh keine Adresse');
    enthaeltNicht('Akku', $karte, 'Bei ntfy.sh kein Hinweis zum Akku');
    // Das Server-Feld leer (die Vorgabe ntfy.sh): dieselbe Anleitung.
    $nb->setzeNtfyServer('', 'beispiel-ampel', '', false, $jetzt);
    $karte = ntfyKarteAusSeite($app->anfrage('e', 'GET', '/')['text'], 'Server-Feld leer');
    enthaelt('<code>beispiel-ampel</code>', $karte);
    enthaeltNicht('Anderen Server verwenden', $karte, 'Server-Feld leer: kein Schritt mit der Adresse');
    enthaeltNicht('<code>https://', $karte, 'Server-Feld leer: keine Adresse');
    enthaeltNicht('Akku', $karte, 'Server-Feld leer: kein Hinweis zum Akku');

    // Die Leitung schaltet aus: keine Anleitung, auch bei Rot.
    $nb->setzeNtfyLeitung(false, Ntfy::TEXT_VORGABE, $jetzt);
    enthaeltNicht('ntfy-anleitung', $app->anfrage('e', 'GET', '/')['text'], 'Ausgeschaltet');
    enthaeltNicht('ntfy-anleitung', $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'], 'Ausgeschaltet, bei Rot');

    // Die Technik trägt den Server aus: keine Anleitung.
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, $jetzt);
    enthaelt('ntfy-anleitung', $app->anfrage('e', 'GET', '/')['text'], 'Wieder eingeschaltet');
    $nb->setzeNtfyServer('', '', '', false, $jetzt);
    enthaeltNicht('ntfy-anleitung', $app->anfrage('e', 'GET', '/')['text'], 'Server ausgetragen');
    gleich(null, $nb->ntfyStandAm($datum), 'Im ganzen Test ging keine Mitteilung raus');
});

test('Anleitung „Mitteilung aufs Handy bei Rot“: ohne Thema oder eingeschaltet leer; ohne Server wie ntfy.sh; eigener Server mit Akku; Sonderzeichen als Text', function (): void {
    gleich('', Ansicht::ntfyKarte(false, 'https://ntfy.example.org', 'beispiel-ampel'), 'Ausgeschaltet');
    gleich('', Ansicht::ntfyKarte(true, 'https://ntfy.example.org', ''), 'Kein Thema');
    gleich('', Ansicht::ntfyKarte(true, '', ''), 'Weder Server noch Thema');
    gleich(Ansicht::ntfyKarte(true, 'https://ntfy.sh', 'beispiel-ampel'), Ansicht::ntfyKarte(true, '', 'beispiel-ampel'), 'Kein Server = ntfy.sh');
    $eigen = Ansicht::ntfyKarte(true, 'https://ntfy.example.org', 'beispiel-ampel');
    enthaelt('Anderen Server verwenden', $eigen);
    enthaelt('<li>' . Ansicht::NTFY_AKKU_SATZ . '</li></ol>', $eigen, 'Der Akku-Satz als letzter Schritt');
    enthaelt('Nur bei Android', Ansicht::NTFY_AKKU_SATZ);
    enthaelt('Akku-Sparen für ntfy aus', Ansicht::NTFY_AKKU_SATZ);
    enthaelt('zu spät oder gar nicht', Ansicht::NTFY_AKKU_SATZ);
    enthaeltNicht('Akku', Ansicht::ntfyKarte(true, 'https://NTFY.sh/', 'beispiel-ampel'), 'ntfy.sh ohne Akku-Satz');
    // Die Prüfung der Technik lässt <, > und & in Thema und Adresse gar nicht zu; die Karte hält trotzdem stand.
    $karte = Ansicht::ntfyKarte(true, 'https://ntfy.example.org/<b>a&b', '<b>thema&x');
    enthaelt('<code>&lt;b&gt;thema&amp;x</code>', $karte, 'Das Thema steht als Text da');
    enthaelt('<code>https://ntfy.example.org/&lt;b&gt;a&amp;b</code>', $karte, 'Die Adresse steht als Text da');
    enthaeltNicht('<b>', $karte);
    ntfyLinksInAnleitung($karte, 'Sonderzeichen');
    ntfyLinksInAnleitung(Ansicht::ntfyKarte(true, '', 'beispiel-ampel'), 'ntfy.sh');
    enthaeltNicht('Anderen Server', Ansicht::ntfyKarte(true, 'https://ntfy.sh', 'beispiel-ampel'), 'ntfy.sh ohne Schritt mit der Adresse');
});

/** Das Formular zum Auslösen eines Bereichs auf der Seite „Tag“ (noch nicht ausgelöst). */
function ausloesenFormular(string $html, string $bereich): array
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8">' . $html);
    libxml_clear_errors();
    $x = new DOMXPath($doc);
    $form = $x->query('//form[input[@name="aktion"][@value="ausloesen"]][input[@name="bereich"][@value="' . $bereich . '"]]');
    gleich(1, $form->length, 'Ein Formular zum Auslösen für ' . $bereich);
    return [$x, $form->item(0)];
}

test('Auslösen ohne „rot“: nichts ausgelöst, eine Meldung, Plätze und Uhrzeit bleiben im Formular', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $tagSeite = '/admin?seite=tag&datum=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'vergabe', 'seite' => 'einstellungen', 'art' => 'losen', 'minuten' => '60']);
    // Vorher steht das Datum des Tages nicht als Ende des Anmeldens im Formular (vorbelegt ist heute oder morgen).
    enthaeltNicht('name="bis_datum" value="' . $datum . '"', $app->anfrage('l', 'GET', $tagSeite)['text']);
    $felder = ['aktion' => 'ausloesen', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '9', 'bis_datum' => $datum, 'bis_zeit' => '08:17'];
    foreach (['ohne Feld' => null, 'leer' => '', 'rote' => 'rote', 'grün' => 'grün', 'nur Leerzeichen' => '   '] as $was => $wort) {
        $seite = $app->schicken('l', $tagSeite, $wort === null ? $felder : $felder + ['bestaetigung' => $wort])['text'];
        enthaelt('Zum Auslösen tippe rot in das Feld.', $seite, $was);
        enthaeltNicht('ist ausgelöst', $seite, $was);
        gleich(null, $app->nb()->tag($datum, 'UE3'), $was . ': der Tag ist nicht angelegt, kein Platz vergeben');
        gleich(0, count($app->nb()->tageAm($datum)), $was);
        [$x, $form] = ausloesenFormular($seite, 'UE3');
        gleich('9', $x->query('.//input[@name="plaetze"]', $form)->item(0)->getAttribute('value'), $was . ': die Plätze bleiben stehen');
        gleich($datum, $x->query('.//input[@name="bis_datum"]', $form)->item(0)->getAttribute('value'), $was . ': das Datum bleibt stehen');
        gleich('08:17', $x->query('.//input[@name="bis_zeit"]', $form)->item(0)->getAttribute('value'), $was . ': die Uhrzeit bleibt stehen');
        // Der andere Bereich behält seine Vorgabe.
        [$x, $form] = ausloesenFormular($seite, 'U3');
        gleich('12', $x->query('.//input[@name="plaetze"]', $form)->item(0)->getAttribute('value'), $was . ': U3 behält seine Vorgabe');
    }
    // Danach mit „rot“: ausgelöst mit genau diesen Eingaben.
    $seite = $app->schicken('l', $tagSeite, $felder + ['bestaetigung' => 'rot'])['text'];
    enthaelt('ist ausgelöst', $seite);
    enthaelt('Anmelden bis ' . nb_datum_kurz($datum) . ' um 08:17 Uhr', $seite);
});

test('Auslösen mit „rot“, „Rot“ oder „ ROT “: ausgelöst wie bisher', function () use ($cgi) {
    foreach (['rot', 'Rot', ' ROT '] as $wort) {
        $app = new SeitenApp($cgi);
        $datum = seitenDatum();
        $app->anmelden('l');
        $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
        $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => $wort, 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11'])['text'];
        enthaelt('Ü3 ist ausgelöst. Die sicheren Plätze sind vergeben.', $seite, zeige($wort));
        enthaeltNicht('Zum Auslösen tippe rot', $seite, zeige($wort));
        $nb = $app->nb();
        $tagId = (int) $nb->tag($datum, 'UE3')['id'];
        gleich(10, count(mitPlatz($nb, $tagId, 'sicher')), zeige($wort) . ': 10 sichere Plätze');
        gleich(null, $nb->tag($datum, 'U3'), zeige($wort) . ': U3 bleibt, wie es war');
    }
});

test('Seite „Tag“: „U3 auslösen“ öffnet je Bereich ein Fenster mit Warnhinweis, Feld für „rot“, „Auslösen“ und „Abbrechen“', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $html = $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum)['text'];
    $ids = [];
    foreach (NB_BEREICHE as $bereich => $name) {
        [$x, $form] = ausloesenFormular($html, $bereich);
        // Der Knopf „… auslösen“ schickt nicht selbst ab, er öffnet das Fenster.
        $knopf = $x->query('.//button[normalize-space(.)="' . $name . ' auslösen"]', $form);
        gleich(1, $knopf->length, $name . ': ein Knopf „' . $name . ' auslösen“');
        $knopf = $knopf->item(0);
        gleich('button', $knopf->getAttribute('type'), $name . ': der Knopf schickt das Formular nicht ab');
        $id = $knopf->getAttribute('popovertarget');
        wahr($id !== '' && !isset($ids[$id]), $name . ': ein eigenes Fenster (' . $id . ')');
        $ids[$id] = true;
        gleich(1, $x->query('//*[@id="' . $id . '"]')->length, $name . ': die id gibt es einmal');
        // Das Fenster: im Formular, ein Fenster der Seite mit Namen.
        $f = $x->query('.//div[@id="' . $id . '"]', $form);
        gleich(1, $f->length, $name . ': das Fenster steht im Formular (ohne Popover steht der Inhalt dort)');
        $f = $f->item(0);
        wahr($f->hasAttribute('popover') && in_array($f->getAttribute('popover'), ['', 'auto'], true), $name . ': ein Popover, Esc schließt es');
        gleich('dialog', $f->getAttribute('role'));
        $titel = $x->query('//*[@id="' . $f->getAttribute('aria-labelledby') . '"]', $f);
        gleich(1, $titel->length, $name . ': das Fenster hat einen Namen');
        enthaelt($name . ' wirklich auslösen?', $titel->item(0)->textContent);
        // Warnhinweis: alle Eltern sehen Rot, die Plätze werden vergeben, wie man es zurücknimmt.
        $text = (string) preg_replace('/\s+/u', ' ', $f->textContent);
        enthaelt('Alle Eltern sehen danach Rot', $text, $name);
        enthaelt('Die sicheren Plätze werden sofort vergeben.', $text, $name);
        enthaelt('„Rot aufheben“ ganz zurück', $text, $name);
        // Das Feld für „rot“, beschriftet.
        $feld = $x->query('.//label[contains(normalize-space(.), "Tippe rot, um auszulösen")]/input[@name="bestaetigung"]', $f);
        gleich(1, $feld->length, $name . ': das Feld „Tippe rot, um auszulösen“');
        $feld = $feld->item(0);
        gleich('text', $feld->getAttribute('type'));
        wahr($feld->hasAttribute('required'), $name . ': ohne Eingabe geht „Auslösen“ nicht');
        // Das Muster gilt im Browser für die ganze Eingabe.
        $muster = '/^(?:' . $feld->getAttribute('pattern') . ')$/u';
        foreach (['rot', 'Rot', 'ROT', ' rot ', ' ROT '] as $gut) {
            gleich(1, preg_match($muster, $gut), $name . ': das Feld nimmt ' . zeige($gut));
        }
        foreach (['', 'rote', 'grün', 'ro t', 'r'] as $schlecht) {
            gleich(0, preg_match($muster, $schlecht), $name . ': das Feld nimmt nicht ' . zeige($schlecht));
        }
        // „Auslösen“ schickt ab, „Abbrechen“ schließt das Fenster.
        $los = $x->query('.//button[normalize-space(.)="Auslösen"]', $f);
        gleich(1, $los->length, $name . ': ein Knopf „Auslösen“');
        gleich('submit', $los->item(0)->getAttribute('type'));
        $zu = $x->query('.//button[normalize-space(.)="Abbrechen"]', $f);
        gleich(1, $zu->length, $name . ': ein Knopf „Abbrechen“');
        gleich('button', $zu->item(0)->getAttribute('type'), $name . ': „Abbrechen“ schickt nichts ab');
        gleich($id, $zu->item(0)->getAttribute('popovertarget'));
        gleich('hide', $zu->item(0)->getAttribute('popovertargetaction'));
        // Außer „Auslösen“ schickt kein Knopf dieses Formular ab.
        // Der erste, unsichtbare Knopf ist nur für die Eingabetaste da: er schickt ohne „rot“ ab, und das lehnt die App ab.
        gleich(1, $x->query('.//button[not(@type="button") and not(@hidden)]', $form)->length, $name . ': nur „Auslösen“ schickt ab');
        gleich(1, $x->query('.//button[@hidden and @formnovalidate and not(@name)]', $form)->length, $name . ': ein Knopf für die Eingabetaste');
    }
});

test('Keine Seite zeigt die frühere Hälfte: Eltern bei Grün und Rot, alle Seiten der Leitung mit Hilfe, ein Kind ändern', function () use ($cgi) {
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $seiten = ['Eltern bei Grün' => $app->anfrage('e', 'GET', '/')['text']];
    enthaelt('entscheidet das Los', $seiten['Eltern bei Grün'], 'Fragen und Antworten: bei vollem Gleichstand das Los');
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    gleich(10, count(mitPlatz($app->nb(), (int) $app->nb()->tag($datum, 'UE3')['id'], 'sicher')), 'ausgelöst');
    $seiten['Eltern bei Rot'] = $app->anfrage('e', 'GET', '/?tag=' . $datum)['text'];
    foreach (['tag&datum=' . $datum, 'kinder', 'kalender', 'einstellungen'] as $name) {
        $seiten['Leitung ' . $name] = $app->anfrage('l', 'GET', '/admin?seite=' . $name)['text'];
    }
    enthaelt('Bei Gleichstand ist vorn, wer am längsten keinen Platz hatte; ist auch das gleich, entscheidet beim Auslösen das Los.', $seiten['Leitung kinder'], 'Hilfe „Kinder“');
    foreach ($seiten as $name => $text) {
        wahr(mb_stripos($text, 'hälfte') === false && stripos($text, 'haelfte') === false, $name . ': keine Hälfte');
        enthaeltNicht('>A</option>', $text, $name . ': keine Auswahl A/B');
    }
    // Ein Kind ändern geht ohne Hälfte; ein mitgeschicktes Feld aus einem alten Formular ändert nichts.
    $kind = $app->nb()->kinder('U3')[0];
    $antwort = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'kind_aendern', 'seite' => 'kinder', 'id' => (string) $kind['id'],
        'vorname' => 'Ahornchen', 'zusatz' => '', 'gruppe_id' => (string) $kind['gruppe_id'], 'haelfte' => 'B', 'aktiv' => '1']);
    enthaelt('Das Kind ist geändert.', $antwort['text']);
    gleich('A', (string) $app->nb()->kind((int) $kind['id'])['haelfte']);
});
