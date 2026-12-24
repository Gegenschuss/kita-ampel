<?php
// Der Weg einer Anfrage: Adresse lesen, Rechte prüfen, Schritt ausführen,
// weiterleiten oder Seite zeigen. Das HTML selbst steht in Ansicht.php.

declare(strict_types=1);

final class Web
{
    private const SEITEN = ['tag', 'kinder', 'kalender', 'einstellungen'];
    /**
     * So viele Tage bleiben die langen Cookies (Kennung des Browsers nb_g,
     * gemerktes Kind nb_k, Eltern-Passwort nb_p). Die Seite
     * „Datenschutz“ nennt diese Zahl.
     */
    public const KEKS_TAGE = 365;

    private Notbetreuung $nb;
    private DateTimeImmutable $jetzt;
    private string $geheim;
    private string $geraet = '';
    /** Wie die Kinder im Cookie gewählt wurden: 'wahl' oder 'eingabe'. */
    private string $auswahlArt = 'wahl';
    /**
     * Die Rückfrage vor „Platz abgeben“ und „Platz weitergeben“ der Eltern:
     * gesetzt, wenn der erste Klick ohne Bestätigung kam; dann zeigt die Seite
     * die Warnung, statt etwas zu ändern.
     *
     * @var array<string,mixed>|null
     */
    private ?array $elternFrage = null;

    public function __construct(Notbetreuung $nb, DateTimeImmutable $jetzt)
    {
        $this->nb = $nb;
        $this->jetzt = $jetzt;
        $this->geheim = $nb->einstellung('geheim');
    }

    /** Einstieg für public/index.php. */
    public static function start(): void
    {
        if (self::logoAusliefern() || self::faviconAusliefern() || self::manifestAusliefern() || self::farbenAusliefern()) {
            return;
        }
        self::kopfzeilen();
        try {
            $nb = new Notbetreuung(nb_db_oeffnen(nb_db_pfad()));
            Ansicht::farbenSetzen($nb->farbenStand());
            Ansicht::titelSetzen($nb->titel());
            $jetzt = nb_jetzt();
            if (!$nb->adminPasswortGesetzt() || !$nb->technikPasswortGesetzt()) {
                $env = nb_env_lesen(nb_env_datei());
                // Die Regeln für neue Passwörter gelten auch hier; ein abgelehntes steht nur in error_log.
                $erstes = $env['ADMIN_PASSWORT'] ?? '';
                if (!$nb->adminPasswortGesetzt() && $erstes !== '') {
                    try {
                        $nb->setzeAdminPasswort($erstes);
                    } catch (Hinweis $e) {
                        error_log('Notbetreuung: ADMIN_PASSWORT nicht übernommen: ' . $e->getMessage());
                    }
                }
                // Das erste Passwort der Technik, auf demselben Weg.
                $technik = $env['TECHNIK_PASSWORT'] ?? '';
                if (!$nb->technikPasswortGesetzt() && $technik !== '') {
                    try {
                        $nb->setzeTechnikPasswort($technik);
                    } catch (Hinweis $e) {
                        error_log('Notbetreuung: TECHNIK_PASSWORT nicht übernommen: ' . $e->getMessage());
                    }
                }
            }
            // Verpasste Abende nachholen: offene Tage nach der Schließzeit schließen und zählen.
            // Davor die Vergaben der freien Plätze, deren Anmelden vorbei ist.
            $nb->schliessen($jetzt);
            (new self($nb, $jetzt))->verteilen();
        } catch (Throwable $e) {
            // Bereinigt wie in fehler.log (nb_fehler_text): ohne eingegebene Werte, Namen, Link-Schlüssel oder Adressen.
            error_log('Notbetreuung: ' . get_class($e) . ': ' . nb_fehler_text($e) . ' in ' . nb_fehler_stelle($e));
            nb_fehler_merken($e); // zusätzlich in die kleine Datei für die Technik, ohne Namen
            if (!headers_sent()) {
                http_response_code(500);
            }
            echo Ansicht::schlicht(
                'Das hat nicht geklappt',
                'Es ist ein Fehler aufgetreten. Versuch es bitte später noch einmal oder sprich die Leitung an.'
            );
        }
    }

    /**
     * Das Logo liegt nicht unter public/. Es gibt genau eine Adresse dafür,
     * /logo.png, und zwei mögliche Dateien unter festem Namen: zuerst das
     * Logo, das die Technik hochgeladen hat (im Datenordner, PNG oder JPEG),
     * sonst logo.png aus dem Ordner der Kita (APP_KITA_DIR). Aus der Anfrage wird
     * kein Dateiname genommen. Ohne Datenbank, ohne Cookie. Ohne Logo geht die
     * Anfrage den normalen Weg (Seite nicht gefunden).
     */
    private static function logoAusliefern(): bool
    {
        $pfad = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if ($pfad !== '/logo.png') {
            return false;
        }
        $logo = nb_kita()['logo'];
        if ($logo === null) {
            return false;
        }
        $methode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($methode !== 'GET' && $methode !== 'HEAD') {
            return false;
        }
        header('Content-Type: ' . $logo['typ']);
        header('Content-Length: ' . (string) filesize($logo['pfad']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: max-age=86400');
        if ($methode === 'GET') {
            readfile($logo['pfad']);
        }
        return true;
    }

    /**
     * Das Favicon liegt wie das hochgeladene Logo im Datenordner, unter festem
     * Namen (favicon.png oder favicon.ico). Die festen Adressen /favicon.ico und
     * /favicon.png geben diese eine Datei mit ihrem echten Typ aus;
     * /apple-touch-icon.png nur ein PNG ab NB_FAVICON_HOME_MIN Bildpunkten. Aus
     * der Anfrage wird kein Dateiname genommen. Ohne Datenbank, ohne Cookie.
     * Ohne passendes Favicon geht die Anfrage den normalen Weg (Seite nicht gefunden).
     */
    private static function faviconAusliefern(): bool
    {
        $pfad = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if ($pfad !== '/favicon.ico' && $pfad !== '/favicon.png' && $pfad !== '/apple-touch-icon.png') {
            return false;
        }
        $methode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($methode !== 'GET' && $methode !== 'HEAD') {
            return false;
        }
        $favicon = nb_favicon();
        if ($favicon === null || ($pfad === '/apple-touch-icon.png' && !$favicon['home'])) {
            return false;
        }
        header('Content-Type: ' . $favicon['typ']);
        header('Content-Length: ' . (string) filesize($favicon['pfad']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: max-age=86400');
        if ($methode === 'GET') {
            readfile($favicon['pfad']);
        }
        return true;
    }

    /**
     * Das Manifest der Leitung unter der festen Adresse /admin/app.webmanifest:
     * damit lässt sich die Seite der Leitung als App aufs Handy legen. Ohne
     * Anmeldung, ohne Cookie, nichts aus der Datenbank. Ein PNG-Favicon ist das
     * Symbol; mit einem ICO oder ohne Favicon steht keins darin.
     */
    private static function manifestAusliefern(): bool
    {
        $pfad = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $methode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($pfad !== '/admin/app.webmanifest' || ($methode !== 'GET' && $methode !== 'HEAD')) {
            return false;
        }
        $manifest = [
            'name' => 'Kita-Ampel – Leitung',
            'short_name' => 'Kita-Ampel',
            'lang' => 'de',
            'start_url' => '/admin',
            'scope' => '/admin',
            'display' => 'standalone',
        ];
        $favicon = nb_favicon();
        if ($favicon !== null && $favicon['typ'] === 'image/png') {
            $manifest['icons'] = [[
                'src' => '/favicon.png',
                'sizes' => $favicon['kante'] . 'x' . $favicon['kante'],
                'type' => 'image/png',
            ]];
        }
        $json = (string) json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Content-Length: ' . strlen($json));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-cache');
        if ($methode === 'GET') {
            echo $json;
        }
        return true;
    }

    /**
     * Die eigenen Farben der Technik als kleines Stylesheet unter der festen
     * Adresse /farben.css (die drei Variablen aus app.css und die Schrift auf der ersten). Die
     * Sicherheitsregel erlaubt kein CSS in der Seite selbst; dieses kommt von
     * hier. Ohne Cookie, ohne Anmeldung. Die Seiten binden es nur ein, wenn
     * eigene Farben gesetzt sind, mit deren Stand in der Adresse; ohne eigene
     * Farben geht die Anfrage den normalen Weg (Seite nicht gefunden).
     */
    private static function farbenAusliefern(): bool
    {
        $pfad = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $methode = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($pfad !== '/farben.css' || ($methode !== 'GET' && $methode !== 'HEAD')) {
            return false;
        }
        try {
            $farben = (new Notbetreuung(nb_db_oeffnen(nb_db_pfad())))->eigeneFarben();
        } catch (Throwable $e) {
            return false; // der normale Weg zeigt den Fehler
        }
        if ($farben === null) {
            return false;
        }
        $css = ":root {\n";
        foreach ($farben as $name => $wert) {
            $css .= '  --' . $name . ': ' . $wert . ";\n";
        }
        $css .= '  --orange-schrift: ' . Notbetreuung::schriftAuf($farben['orange']) . ";\n}\n";
        header('Content-Type: text/css; charset=utf-8');
        header('Content-Length: ' . strlen($css));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: max-age=86400');
        if ($methode === 'GET') {
            echo $css;
        }
        return true;
    }

    private static function kopfzeilen(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; script-src 'self'; connect-src 'self'; manifest-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Cache-Control: no-store');
        // Nur über HTTPS: der Browser nimmt ein Jahr lang nur noch HTTPS für diese Adresse.
        // Ohne includeSubDomains, die App weiß nichts über andere Adressen derselben Domain.
        if (self::httpsAnfrage()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    private function verteilen(): void
    {
        $pfad = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if (!is_string($pfad) || $pfad === '') {
            $pfad = '/';
        }
        // Nur lesen. Ein neues Cookie nb_g gibt es erst dort, wo ein
        // Formular es braucht (geraetSichern): ohne Zugang setzt keine Antwort ein Cookie.
        $this->geraetLesen();

        // Die Seiten „Datenschutz“ und „Impressum“, ohne Link, ohne Anmeldung, ohne Cookie,
        // auch wenn das Eltern-Passwort an ist.
        if ($pfad === '/datenschutz' || $pfad === '/datenschutz/') {
            echo (new Ansicht($this->nb, $this->jetzt, ''))->datenschutz();
            return;
        }
        if ($pfad === '/impressum' || $pfad === '/impressum/') {
            echo (new Ansicht($this->nb, $this->jetzt, ''))->impressum();
            return;
        }

        // Die Eltern-Seite liegt direkt unter der Adresse.
        // Sie öffnet sich nur mit gültigem Zugang (Link des Tages). Die
        // Prüfung steht hier, vor jedem Schritt der Eltern: ohne Zugang gibt es
        // nur die offene Ampel (Farbe, ohne Namen und Formulare), und kein
        // Formular wirkt.
        if ($pfad === '/' || $pfad === '/index.php') {
            $zugang = $this->elternZugangDatum();
            if ($zugang === null) {
                $this->elternOffen();
                return;
            }
            $this->zugangVerlaengern($zugang);
            $this->eltern();
            return;
        }
        if ($pfad === '/l' || $pfad === '/l/') {
            echo Ansicht::elternGesperrt();
            return;
        }
        if (preg_match('~^/l/([^/]{1,100})/?$~', $pfad, $treffer) === 1) {
            $this->linkOeffnen(rawurldecode($treffer[1]));
            return;
        }
        // Die Seite des Teams: nur lesen, ohne Cookie, mit dem Schlüssel in der Adresse.
        if (preg_match('~^/team/([^/]{1,100})/?$~', $pfad, $treffer) === 1) {
            $this->team(rawurldecode($treffer[1]));
            return;
        }
        if ($pfad === '/admin/eltern') {
            $this->adminElternOeffnen();
            return;
        }
        if ($pfad === '/admin/aushang') {
            $this->adminAushang();
            return;
        }
        if ($pfad === '/admin' || $pfad === '/admin/') {
            $this->admin();
            return;
        }
        if ($pfad === '/technik' || $pfad === '/technik/') {
            $this->technik();
            return;
        }
        $this->nichtGefunden();
    }

    private function nichtGefunden(): void
    {
        http_response_code(404);
        echo Ansicht::schlicht(
            'Seite nicht gefunden',
            'Diese Seite gibt es nicht. Die Notbetreuung findest du auf der Startseite dieser Adresse.'
        );
    }

    // -------------------------------------------------------------- Helfer

    private function istPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    /** Ein Feld aus dem Formular, immer als Text. */
    private function p(string $name): string
    {
        $wert = $_POST[$name] ?? '';
        return is_string($wert) ? $wert : '';
    }

    private function g(string $name): string
    {
        $wert = $_GET[$name] ?? '';
        return is_string($wert) ? $wert : '';
    }

    private function keks(string $name): string
    {
        $wert = $_COOKIE[$name] ?? '';
        return is_string($wert) ? $wert : '';
    }

    private function https(): bool
    {
        return self::httpsAnfrage();
    }

    private static function httpsAnfrage(): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';
        return is_string($https) && $https !== '' && strtolower($https) !== 'off';
    }

    /**
     * Cookie setzen; $tage 0 = bis der Browser schließt, negativ = löschen.
     * $bis: fester Ablauf als Zeitstempel (24 Uhr am Tag des Links).
     */
    private function keksSetzen(string $name, string $wert, int $tage, string $pfad = '/', ?int $bis = null): void
    {
        $ablauf = 0;
        if ($bis !== null) {
            $ablauf = $bis;
        } elseif ($tage > 0) {
            $ablauf = time() + 86400 * $tage;
        } elseif ($tage < 0) {
            $ablauf = 1;
        }
        setcookie($name, $wert, [
            'expires' => $ablauf,
            'path' => $pfad,
            'secure' => $this->https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if ($tage < 0) {
            unset($_COOKIE[$name]);
        } else {
            $_COOKIE[$name] = $wert;
        }
    }

    /**
     * Die zufällige Kennung des Browsers lesen; an ihr hängt der Formular-Schutz.
     * Hier entsteht kein Cookie. Fehlt die Kennung, bleibt sie leer, und
     * kein Formular-Schutz stimmt, bis geraetSichern() eine neue setzt.
     */
    private function geraetLesen(): void
    {
        $kennung = $this->keks('nb_g');
        $this->geraet = preg_match('/^[a-f0-9]{32}$/', $kennung) === 1 ? $kennung : '';
    }

    /**
     * Die Kennung erst dort anlegen, wo ein Formular sie braucht: auf der
     * Eltern-Seite mit Zugang, beim Öffnen eines gültigen Links, auf den Seiten
     * und Anmelde-Seiten von Leitung und Technik. Ein Browser, der sie schon
     * hat, behält sie; ihr Cookie läuft dann wieder KEKS_TAGE ab heute. So bleibt ein
     * Gerät, das regelmäßig kommt, bekannt (Gesamtbremse) und behält den Formular-Schutz.
     */
    private function geraetSichern(): void
    {
        if ($this->geraet === '') {
            $this->geraet = bin2hex(random_bytes(16));
        }
        $this->keksSetzen('nb_g', $this->geraet, self::KEKS_TAGE);
    }

    private function siegel(string $was): string
    {
        return hash_hmac('sha256', $was, $this->geheim);
    }

    /**
     * Formular-Schutz: Wert, der in jedem Formular mitgeschickt wird. Er hängt an der
     * Kennung des Browsers (nb_g) und, wo der Browser eine Anmeldung mitschickt (nb_a
     * unter /admin, nb_t unter /technik), auch an ihr. Eine fremde Seite, die dem Browser
     * ein eigenes nb_g unterschiebt (etwa von einer Nachbar-Adresse derselben Domain),
     * kennt die Anmeldung nicht und kann für Leitung und Technik nichts abschicken.
     * Ohne Anmeldung bleibt der Wert wie bisher; die Kennung des Browsers bleibt dieselbe.
     */
    public function formularSchutz(): string
    {
        $sitzung = $this->keks('nb_a') . '|' . $this->keks(self::TECHNIK_KEKS);
        return $this->siegel('formular|' . $this->geraet . ($sitzung !== '|' ? '|' . hash('sha256', $sitzung) : ''));
    }

    private function schutzStimmt(): bool
    {
        // Ohne Kennung des Browsers stimmt kein Formular-Schutz.
        if ($this->geraet === '') {
            return false;
        }
        return hash_equals($this->formularSchutz(), $this->p('schutz'));
    }

    /**
     * Die IP-Adresse, wie der Server sie meldet (REMOTE_ADDR). Bewusst keine
     * Kopfzeile wie X-Forwarded-For: die kann jeder fälschen.
     */
    private function ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) ? substr($ip, 0, 64) : '';
    }

    /** Nur beim lokalen Ausprobieren mit dem eingebauten PHP-Server. */
    private function lokal(): bool
    {
        return PHP_SAPI === 'cli-server' && in_array($this->ip(), ['127.0.0.1', '::1'], true);
    }

    /** Ein abgelehnter Kommentar steht in der Meldung, damit er nicht noch einmal getippt werden muss. */
    private function deinText(): string
    {
        $text = trim($this->p('text'));
        if ($text === '' || preg_match('/^.{0,300}/us', $text, $m) !== 1) {
            return '';
        }
        while (strlen($m[0]) > 600) { // Emojis zählen in der Meldung viel (siehe melden)
            $m[0] = (string) preg_replace('/.$/us', '', $m[0]);
        }
        return ' Das war dein Text: „' . $m[0] . ($m[0] !== $text ? ' …“ (nur der Anfang)' : '“');
    }

    /**
     * Namen für eine Meldung: so viele, wie sicher hineinpassen (siehe melden), dann „und 12 weitere“.
     *
     * @param array<int,string> $namen
     */
    private static function namenKurz(array $namen, int $hoechstens = 600): string
    {
        $text = '';
        foreach (array_values($namen) as $nr => $name) {
            if ($nr > 0 && strlen($text . $name) > $hoechstens) {
                return $text . ' und ' . nb_anzahl(count($namen) - $nr, 'weiteres', 'weitere');
            }
            $text .= ($nr > 0 ? ', ' : '') . $name;
        }
        return $text;
    }

    private function melden(string $art, string $text): void
    {
        // Ein Cookie fasst nur etwa 4000 Zeichen, Umlaute zählen darin sechs: lange Texte enden mit „…“, nie mitten in einem Zeichen.
        if (strlen($text) > 900) {
            $text = substr($text, 0, 897);
            while (preg_match('//u', $text) !== 1) {
                $text = substr($text, 0, -1);
            }
            $text .= '…';
        }
        $this->keksSetzen('nb_m', $art . '|' . $text, 0);
    }

    /** @return array{art:string,text:string}|null */
    private function meldungHolen(): ?array
    {
        $roh = $this->keks('nb_m');
        if ($roh === '') {
            return null;
        }
        $this->keksSetzen('nb_m', '', -1);
        $teile = explode('|', $roh, 2);
        if (count($teile) !== 2 || !in_array($teile[0], ['ok', 'fehler'], true)) {
            return null;
        }
        return ['art' => $teile[0], 'text' => $teile[1]];
    }

    /** @return never */
    private function weiter(string $ziel): void
    {
        header('Location: ' . $ziel, true, 303);
        exit;
    }

    private function basisAdresse(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (!is_string($host) || preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$|^\[[0-9a-fA-F:]+\](:\d+)?$/', $host) !== 1) {
            return '';
        }
        return ($this->https() ? 'https://' : 'http://') . $host;
    }

    // ------------------------------------------- Link für die Eltern

    /** Cookie, mit dem sich ein Gerät den Zugang für den Tag des Links merkt. */
    private const ZUGANG_KEKS = 'nb_l';

    /** Der Tag des Links, mit dem dieses Gerät hereinkam, wenn der Zugang noch gilt; sonst null. */
    private function elternZugangDatum(): ?string
    {
        return $this->nb->elternZugangGilt($this->keks(self::ZUGANG_KEKS), $this->jetzt);
    }

    /**
     * Den Zugang für den Tag eines Links auf dem Gerät merken, bis 24 Uhr am
     * letzten Tag seiner roten Strecke (sonst an diesem Tag). Hat das Gerät
     * schon einen Link, der länger gilt (etwa den für morgen), bleibt der.
     */
    private function zugangMerken(string $datum, ?string $link = null): void
    {
        $ende = $this->nb->elternLinkGiltBis($datum, $link);
        if ((string) $this->nb->elternZugangBis($this->keks(self::ZUGANG_KEKS), $this->jetzt) > $ende) {
            return;
        }
        $this->keksSetzen(self::ZUGANG_KEKS, $this->nb->elternZugang($datum, $link), 0, '/', Notbetreuung::tagesEnde($ende, $this->jetzt->getTimezone()));
    }

    /**
     * Gehört der Link des Geräts zu einer roten Strecke über mehrere Tage, läuft
     * das Cookie mit ihrem Ende (kommt ein roter Tag dazu, später). Bei einem
     * einzelnen Tag bleibt alles wie beim Öffnen des Links.
     */
    private function zugangVerlaengern(string $datum): void
    {
        if ($this->istPost()) {
            return;
        }
        $ende = $this->nb->elternZugangBis($this->keks(self::ZUGANG_KEKS), $this->jetzt);
        if ($ende !== null && $ende > $datum) {
            $this->keksSetzen(self::ZUGANG_KEKS, $this->keks(self::ZUGANG_KEKS), 0, '/', Notbetreuung::tagesEnde($ende, $this->jetzt->getTimezone()));
        }
    }

    /**
     * /l/<Link>: gilt er, merkt sich das Gerät den Zugang und kommt ohne den
     * Link in der Adresszeile auf die Eltern-Seite. Falsche, abgelaufene und
     * erneuerte Links sehen gleich aus und zählen als Fehlversuch dieser IP.
     * Gebremst wird nur je IP: nach Notbetreuung::LINK_VERSUCHE bekommt ein
     * falscher Link „Zu viele Versuche“, ein gültiger kommt weiter durch (alte
     * Links im Kita-WLAN sperren so niemanden aus); erst nach LINK_SPERRE
     * wartet auch er.
     */
    private function linkOeffnen(string $roh): void
    {
        $zeit = time();
        if ($this->nb->linkGesperrt(Notbetreuung::LINK_ART, $this->ip(), $zeit)) {
            http_response_code(429);
            echo Ansicht::elternGesperrt(['Zu viele Versuche. Bitte warte ein paar Minuten.', Ansicht::GESPERRT_SATZ]);
            return;
        }
        $datum = $this->nb->elternLinkPruefen($roh, $this->jetzt);
        if ($datum === null) {
            $gebremst = $this->nb->gebremst(Notbetreuung::LINK_ART, $this->ip(), $zeit);
            $this->nb->fehlversuch(Notbetreuung::LINK_ART, $this->ip(), $zeit);
            if ($gebremst) {
                http_response_code(429);
                echo Ansicht::elternGesperrt(['Zu viele Versuche. Bitte warte ein paar Minuten.', Ansicht::GESPERRT_SATZ]);
                return;
            }
            echo Ansicht::elternGesperrt([Ansicht::ABGELAUFEN_SATZ]);
            return;
        }
        // Kein Löschen der Fehlversuche: sonst ließe sich mit dem bekannten Link die Bremse lösen.
        $this->zugangMerken($datum, $roh);
        $this->geraetSichern(); // erst mit gültigem Link
        $this->weiter('/');
    }

    /**
     * Die Seite des Teams: heute und der nächste Werktag, nur lesen. Ein falscher oder
     * ersetzter Schlüssel ergibt „Seite nicht gefunden“ und zählt als
     * Fehlversuch der eigenen Art TEAM_ART (je IP, Grenzen wie beim Link des
     * Tages): gebremst bekommt ein falscher Schlüssel „Zu viele Versuche“, der
     * richtige kommt weiter durch, erst nach LINK_SPERRE wartet auch er.
     */
    private function team(string $roh): void
    {
        $zeit = time();
        if ($this->nb->linkGesperrt(Notbetreuung::TEAM_ART, $this->ip(), $zeit)) {
            http_response_code(429);
            echo Ansicht::schlicht('Zu viele Versuche', 'Zu viele Versuche. Bitte warte ein paar Minuten.');
            return;
        }
        if (!$this->nb->teamLinkPruefen($roh)) {
            $gebremst = $this->nb->gebremst(Notbetreuung::TEAM_ART, $this->ip(), $zeit);
            $this->nb->fehlversuch(Notbetreuung::TEAM_ART, $this->ip(), $zeit);
            if ($gebremst) {
                http_response_code(429);
                echo Ansicht::schlicht('Zu viele Versuche', 'Zu viele Versuche. Bitte warte ein paar Minuten.');
                return;
            }
            $this->nichtGefunden();
            return;
        }
        echo (new Ansicht($this->nb, $this->jetzt, ''))->team();
    }

    /** Die angemeldete Leitung öffnet die Eltern-Seite ohne Link: ihr Gerät bekommt den Zugang für heute. */
    private function adminElternOeffnen(): void
    {
        if (!$this->nb->adminPasswortGesetzt() || !$this->istLeitung()) {
            $this->weiter('/admin');
        }
        $heute = $this->jetzt->format('Y-m-d');
        $this->nb->elternLink($heute, $this->jetzt);
        // In einer roten Strecke steht der Link unter ihrem ersten Tag.
        $this->zugangMerken($this->nb->elternLinkDatum($heute, $this->jetzt) ?? $heute);
        $this->weiter('/');
    }

    /**
     * Der Aushang mit dem QR-Code der Hauptadresse, nur für die angemeldete
     * Leitung; sonst geht es zur Anmeldung. Nur lesen, ein Schritt (POST) wirkt nicht.
     */
    private function adminAushang(): void
    {
        if (!$this->nb->adminPasswortGesetzt() || !$this->istLeitung() || $this->istPost()) {
            $this->weiter('/admin');
        }
        $basis = $this->basisAdresse();
        echo (new Ansicht($this->nb, $this->jetzt, ''))->adminAushang($basis === '' ? '' : $basis . '/');
    }

    // -------------------------------------------------------------- Eltern

    /**
     * Die gewählten Kinder (nur solche, die es noch gibt).
     *
     * Das Cookie trägt ein Siegel, das sagt, wie gewählt wurde: 'wahl' aus der
     * Ankreuz-Liste, 'eingabe' über Vorname und Gruppe. Sind die Namen
     * versteckt, gilt nur 'eingabe': ein Gerät sieht dann kein Kind, das nicht
     * über die Eingabe gewählt wurde, auch nicht mit einem alten Cookie.
     *
     * @return array<int,int>
     */
    private function auswahl(): array
    {
        $this->auswahlArt = 'wahl';
        $roh = $this->keks('nb_k');
        $teile = explode('.', $roh, 2);
        if (count($teile) !== 2 || preg_match('/^\d+(-\d+)*$/', $teile[0]) !== 1) {
            return [];
        }
        if (hash_equals($this->siegel('eingabe|' . $teile[0]), $teile[1])) {
            $this->auswahlArt = 'eingabe';
        } elseif ($this->nb->namenVersteckt() || !hash_equals($this->siegel('wahl|' . $teile[0]), $teile[1])) {
            return [];
        }
        $gueltig = [];
        foreach ($this->nb->kinder() as $kind) {
            $gueltig[(int) $kind['id']] = true;
        }
        $ids = [];
        foreach (explode('-', $teile[0]) as $id) {
            $id = (int) $id;
            if (isset($gueltig[$id]) && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * @param array<int,int> $ids
     * @param string $art 'wahl' (Ankreuz-Liste) oder 'eingabe' (Vorname und Gruppe)
     */
    private function auswahlSetzen(array $ids, string $art = 'wahl'): void
    {
        if (count($ids) === 0) {
            $this->keksSetzen('nb_k', '', -1);
            return;
        }
        $liste = implode('-', $ids);
        $this->keksSetzen('nb_k', $liste . '.' . $this->siegel(($art === 'eingabe' ? 'eingabe|' : 'wahl|') . $liste), self::KEKS_TAGE);
    }

    /**
     * Ein Kind über Vorname und Gruppe finden. Die Bremse ist dieselbe
     * wie beim Passwort: 5 Fehlversuche je Gerät (Adresse) in 15 Minuten, dann
     * eine Viertelstunde Pause (nur je Adresse). Anders als beim Passwort löscht
     * ein Treffer die Fehlversuche nicht: sonst ließe sich mit einem bekannten
     * Namen zwischendurch die Bremse lösen und weiter raten.
     */
    private function kindPerEingabe(string $name, int $gruppeId): array
    {
        $zeit = time();
        if ($this->nb->gebremst('kind', $this->ip(), $zeit)) {
            throw new Hinweis('Zu viele Versuche. Versuch es bitte in einer Viertelstunde noch einmal.');
        }
        $kind = $this->nb->kindFinden($name, $gruppeId);
        if ($kind === null) {
            $this->nb->fehlversuch('kind', $this->ip(), $zeit);
            throw new Hinweis('Nicht gefunden. Prüf bitte Vorname und Gruppe.');
        }
        return $kind;
    }

    private function elternSiegel(): string
    {
        return $this->siegel('eltern|' . $this->nb->einstellung('eltern_passwort_hash'));
    }

    private function eltern(): void
    {
        $basis = '/';
        $this->geraetSichern(); // hier erst, mit Zugang
        $ansicht = new Ansicht($this->nb, $this->jetzt, $this->formularSchutz());

        if ($this->nb->elternPasswortAn() && !hash_equals($this->elternSiegel(), $this->keks('nb_p'))) {
            if ($this->istPost()) {
                if (array_key_exists('passwort', $_POST)) {
                    $this->elternPasswortPruefen();
                } else {
                    // Ein Schritt von einer Seite, die noch offen war: kein falsches Passwort.
                    $this->melden('fehler', 'Die Seite fragt jetzt nach dem Eltern-Passwort. Dein Schritt ist noch nicht gemacht: Gib es bitte ein und versuch es dann noch einmal.'
                        . ($this->p('aktion') === 'kommentar' ? $this->deinText() : ''));
                }
                $this->weiter($basis);
            }
            echo $ansicht->elternPasswort($basis, $this->meldungHolen());
            return;
        }

        $heute = $this->jetzt->format('Y-m-d');
        $auswahl = $this->auswahl();

        if ($this->istPost()) {
            $datum = $this->elternPost($auswahl, $heute);
            if ($this->elternFrage !== null) {
                // Erster Klick auf „Platz abgeben“ / „Platz weitergeben“: erst die Rückfrage, nichts geändert.
                echo $ansicht->elternFrage($basis, $heute, $this->elternFrage);
                return;
            }
            $this->weiter($basis . ($datum !== '' && $datum !== $heute ? '?tag=' . $datum : ''));
        }

        // Tage zum Blättern: ausgelöste (Rot) und vorgewarnte (Gelb).
        $daten = $this->elternDaten($heute);
        $datum = $heute;
        $gewuenscht = $this->g('tag');
        if ($gewuenscht !== '' && in_array($gewuenscht, $daten, true)) {
            $datum = $gewuenscht;
        }
        echo $ansicht->eltern($basis, $datum, $heute, $daten, $auswahl, $this->meldungHolen());
    }

    /**
     * Die Hauptadresse ohne Zugang: die offene Ampel (Ansicht::elternOffen),
     * nur lesen, kein Cookie (auch nicht der Formular-Schutz). Ist das
     * Eltern-Passwort an, nur für ein Gerät, das es schon kennt (Cookie nb_p
     * aus einem früheren Öffnen mit Link); sonst die gesperrte Seite, ohne
     * Frage nach dem Passwort. Ein Schritt (POST) ohne Zugang wirkt nie und
     * bekommt die gesperrte Seite wie bisher.
     */
    private function elternOffen(): void
    {
        if ($this->istPost()) {
            echo Ansicht::elternGesperrt();
            return;
        }
        if ($this->nb->elternPasswortAn() && !hash_equals($this->elternSiegel(), $this->keks('nb_p'))) {
            echo Ansicht::elternGesperrt([Ansicht::GESPERRT_SATZ, Ansicht::OFFEN_PASSWORT_SATZ]);
            return;
        }
        $heute = $this->jetzt->format('Y-m-d');
        $daten = $this->elternDaten($heute);
        $datum = $heute;
        $gewuenscht = $this->g('tag');
        if ($gewuenscht !== '' && in_array($gewuenscht, $daten, true)) {
            $datum = $gewuenscht;
        }
        echo (new Ansicht($this->nb, $this->jetzt, ''))->elternOffen($datum, $heute, $daten);
    }

    /**
     * Tage zum Blättern ab heute: ausgelöste (Rot) und vorgewarnte (Gelb).
     *
     * @return array<int,string>
     */
    private function elternDaten(string $heute): array
    {
        $daten = array_values(array_unique(array_merge($this->nb->datenAb($heute), $this->nb->gelbDatenAb($heute))));
        sort($daten);
        return $daten;
    }

    private function elternPasswortPruefen(): void
    {
        if (!$this->schutzStimmt()) {
            $this->melden('fehler', 'Das Formular war abgelaufen. Versuch es bitte noch einmal (Cookies müssen erlaubt sein).');
            return;
        }
        $zeit = time();
        if ($this->nb->gebremst('eltern', $this->ip(), $zeit)) {
            $this->melden('fehler', 'Zu viele Versuche. Versuch es bitte in einer Viertelstunde noch einmal.');
            return;
        }
        if (!$this->nb->elternPasswortStimmt($this->p('passwort'))) {
            $this->nb->fehlversuch('eltern', $this->ip(), $zeit);
            $this->melden('fehler', 'Das Passwort stimmt nicht.');
            return;
        }
        $this->nb->versucheLoeschen('eltern', $this->ip());
        $this->keksSetzen('nb_p', $this->elternSiegel(), self::KEKS_TAGE);
    }

    /**
     * Schritt der Eltern ausführen.
     *
     * @param array<int,int> $auswahl
     * @return string das Datum, zu dem danach zurückgeleitet wird
     */
    private function elternPost(array $auswahl, string $heute): string
    {
        $datum = nb_datum_gueltig($this->p('datum')) ? $this->p('datum') : '';
        if (!$this->schutzStimmt()) {
            $this->melden('fehler', 'Das Formular war abgelaufen. Versuch es bitte noch einmal (Cookies müssen erlaubt sein).'
                . ($this->p('aktion') === 'kommentar' ? $this->deinText() : ''));
            return $datum;
        }
        $aktion = $this->p('aktion');
        try {
            if ($aktion === 'wahl') {
                if ($this->nb->namenVersteckt()) {
                    throw new Hinweis('Gib bitte den Vornamen deines Kindes ein und wähl seine Gruppe.');
                }
                $roh = $_POST['kinder'] ?? [];
                $gueltig = [];
                foreach ($this->nb->kinder() as $kind) {
                    $gueltig[(int) $kind['id']] = true;
                }
                $ids = [];
                if (is_array($roh)) {
                    foreach ($roh as $id) {
                        if (is_string($id) && preg_match('/^\d{1,9}$/', $id) === 1 && isset($gueltig[(int) $id]) && !in_array((int) $id, $ids, true)) {
                            $ids[] = (int) $id;
                        }
                    }
                }
                if (count($ids) > 6) {
                    throw new Hinweis('Wähl bitte höchstens 6 Kinder.');
                }
                $this->auswahlSetzen($ids);
                $this->melden('ok', count($ids) === 0 ? 'Deine Auswahl ist geleert.' : 'Deine Auswahl ist gespeichert.');
            } elseif ($aktion === 'finden' && !$this->nb->namenVersteckt()) {
                throw new Hinweis('Die Namen sind inzwischen wieder zu sehen. Wähl dein Kind bitte in der Liste aus.');
            } elseif ($aktion === 'finden') {
                $kind = $this->kindPerEingabe($this->p('vorname'), (int) $this->p('gruppe_id'));
                $id = (int) $kind['id'];
                if (in_array($id, $auswahl, true)) {
                    $this->melden('ok', nb_kindname($kind) . ' ist auf diesem Gerät schon gespeichert.');
                } else {
                    if (count($auswahl) >= 6) {
                        throw new Hinweis('Auf einem Gerät gehen höchstens 6 Kinder.');
                    }
                    $auswahl[] = $id;
                    $this->auswahlSetzen($auswahl, 'eingabe');
                    $this->melden('ok', 'Gefunden: ' . nb_kindname($kind) . '. Dein Kind ist auf diesem Gerät gespeichert.');
                }
            } elseif ($aktion === 'entfernen') {
                $kindId = (int) $this->p('kind_id');
                if (!in_array($kindId, $auswahl, true)) {
                    throw new Hinweis('Dieses Kind ist auf diesem Gerät nicht gespeichert.');
                }
                $this->auswahlSetzen(array_values(array_diff($auswahl, [$kindId])), $this->auswahlArt);
                $this->melden('ok', 'Das Kind ist von diesem Gerät entfernt.');
            } elseif ($aktion === 'abgabe' || $aktion === 'notplatz') {
                $kindId = (int) $this->p('kind_id');
                if (!in_array($kindId, $auswahl, true)) {
                    throw new Hinweis('Wähl bitte zuerst dein Kind aus. Du kannst nur die Kinder ändern, die du ausgewählt hast.');
                }
                if ($aktion === 'abgabe' && !$this->elternBestaetigt()) {
                    $this->elternFrage = $this->elternFrage('abgabe', $kindId);
                    return $datum;
                }
                $this->nb->schritt((int) $this->p('tag_id'), $kindId, $aktion, 'eltern', $this->jetzt, $this->ip());
                $this->melden('ok', $aktion === 'abgabe' ? 'Der Platz ist abgegeben. Danke!' : 'Der Platz ist belegt.');
            } elseif ($aktion === 'anmelden' || $aktion === 'abmelden') {
                // Für einen freien Platz anmelden, solange das Anmelden läuft.
                $kindId = (int) $this->p('kind_id');
                if (!in_array($kindId, $auswahl, true)) {
                    throw new Hinweis('Wähl bitte zuerst dein Kind aus. Du kannst nur die Kinder ändern, die du ausgewählt hast.');
                }
                $tagId = (int) $this->p('tag_id');
                if ($aktion === 'anmelden') {
                    $this->nb->anmelden($tagId, $kindId, $this->jetzt, $this->ip());
                    $tag = $this->nb->tagNachId($tagId);
                    $this->melden('ok', 'Dein Kind ist angemeldet. Die freien Plätze werden '
                        . Notbetreuung::schlussWann($this->nb->anmeldenEnde($tag), (string) $tag['datum'], $heute) . ' vergeben. Schau dann bitte wieder hier vorbei.');
                } else {
                    $this->nb->abmelden($tagId, $kindId, $this->jetzt, $this->ip());
                    $this->melden('ok', 'Die Anmeldung ist zurückgenommen.');
                }
            } elseif ($aktion === 'weitergeben') {
                // Den Platz des eigenen Kindes direkt an ein anderes Kind geben.
                $kindId = (int) $this->p('kind_id');
                if (!in_array($kindId, $auswahl, true)) {
                    throw new Hinweis('Wähl bitte zuerst dein Kind aus. Du kannst nur die Kinder ändern, die du ausgewählt hast.');
                }
                if (!$this->elternBestaetigt()) {
                    $this->elternFrage = $this->elternFrage('weitergeben', $kindId);
                    return $datum;
                }
                if ($this->nb->namenVersteckt()) {
                    // Keine Nummern von Kindern annehmen: sonst ließen sich über die Meldungen Namen erfragen.
                    $anId = (int) $this->kindPerEingabe($this->p('an_vorname'), (int) $this->p('an_gruppe_id'))['id'];
                } else {
                    $anId = (int) $this->p('an_id');
                    if ($anId < 1) {
                        throw new Hinweis('Wähl bitte das Kind aus, das den Platz bekommen soll.');
                    }
                }
                $this->nb->weitergeben((int) $this->p('tag_id'), $kindId, $anId, 'eltern', $this->jetzt, $this->ip());
                $an = $this->nb->kind($anId);
                $this->melden('ok', 'Der Platz ist an ' . ($an !== null ? nb_kindname($an) : 'das andere Kind') . ' weitergegeben. Danke!');
            } elseif ($aktion === 'tausch_anbieten') {
                // Den Platz des eigenen Kindes an diesem Tag gegen den Platz eines anderen Kindes an einem anderen Tag anbieten.
                $kindId = (int) $this->p('kind_id');
                if (!in_array($kindId, $auswahl, true)) {
                    throw new Hinweis('Wähl bitte zuerst dein Kind aus. Du kannst nur die Kinder ändern, die du ausgewählt hast.');
                }
                if (!$this->elternBestaetigt()) {
                    $this->elternFrage = $this->elternFrage('tausch_anbieten', $kindId);
                    return $datum;
                }
                [$anTagId, $anId] = $this->tauschZiel();
                $this->nb->tauschAnbieten((int) $this->p('tag_id'), $kindId, $anTagId, $anId, $this->jetzt);
                $an = $this->nb->kind($anId);
                $this->melden('ok', 'Dein Angebot an ' . ($an !== null ? nb_kindname($an) : 'das andere Kind')
                    . ' steht. Getauscht wird erst, wenn die Eltern des anderen Kindes es bei „Mein Kind“ annehmen. Sag ihnen am besten selbst Bescheid.');
            } elseif ($aktion === 'tausch_annehmen') {
                $kindId = (int) $this->p('kind_id');
                if (!in_array($kindId, $auswahl, true)) {
                    throw new Hinweis('Wähl bitte zuerst dein Kind aus. Du kannst nur die Kinder ändern, die du ausgewählt hast.');
                }
                if (!$this->elternBestaetigt()) {
                    $this->elternFrage = $this->elternFrage('tausch_annehmen', $kindId);
                    return $datum;
                }
                $this->nb->tauschAnnehmen((int) $this->p('angebot_id'), $auswahl, $this->jetzt, $this->ip());
                $this->melden('ok', 'Die Plätze sind getauscht. Danke!');
            } elseif ($aktion === 'tausch_ablehnen') {
                // Rückfrage wie beim Annehmen: das Angebot ist danach weg (auch wer „Ablehnen“ versehentlich trifft).
                $kindId = (int) $this->p('kind_id');
                if (!in_array($kindId, $auswahl, true)) {
                    throw new Hinweis(Notbetreuung::ANGEBOT_WEG);
                }
                if (!$this->elternBestaetigt()) {
                    $this->elternFrage = $this->elternFrage('tausch_ablehnen', $kindId);
                    return $datum;
                }
                $this->nb->tauschAblehnen((int) $this->p('angebot_id'), $auswahl);
                $this->melden('ok', 'Das Angebot ist abgelehnt.');
            } elseif ($aktion === 'tausch_zurueckziehen') {
                $this->nb->tauschZurueckziehen((int) $this->p('angebot_id'), $auswahl);
                $this->melden('ok', 'Dein Angebot ist zurückgezogen.');
            } elseif ($aktion === 'zurueck') {
                $this->nb->zurueck((int) $this->p('verlauf_id'), 'eltern', $auswahl, $this->jetzt, $this->ip());
                $this->melden('ok', 'Der Schritt ist zurückgenommen.');
            } elseif ($aktion === 'kommentar') {
                if (count($auswahl) === 0) {
                    throw new Hinweis('Wähl bitte zuerst dein Kind aus.' . $this->deinText());
                }
                if ($datum === '' || $datum < $heute || count($this->nb->tageAm($datum)) === 0) {
                    throw new Hinweis('Für diesen Tag gibt es keine Notbetreuung mehr (er ist vorbei, oder es war keiner offen). Dein Kommentar wurde nicht gespeichert.' . $this->deinText());
                }
                // Sind die Namen versteckt, steht am Kommentar nur die Gruppe („Eltern (Gruppe Eulen)“), kein Vorname.
                $versteckt = $this->nb->namenVersteckt();
                $namen = [];
                foreach ($auswahl as $id) {
                    $kind = $this->nb->kind($id);
                    if ($kind !== null) {
                        $name = $versteckt ? (string) $kind['gruppe'] : nb_kindname($kind);
                        if (!in_array($name, $namen, true)) {
                            $namen[] = $name;
                        }
                    }
                }
                $von = $versteckt ? 'Eltern (Gruppe ' . implode(' und ', $namen) . ')' : 'Eltern von ' . implode(' und ', $namen);
                try {
                    $this->nb->kommentarAnlegen($datum, $von, $this->p('text'), $this->jetzt, $this->ip());
                } catch (Hinweis $e) {
                    throw new Hinweis($e->getMessage() . $this->deinText());
                }
                $this->melden('ok', 'Dein Kommentar steht jetzt bei den Kommentaren.');
            } else {
                throw new Hinweis('Unbekannter Schritt.');
            }
        } catch (Hinweis $e) {
            $this->melden('fehler', $e->getMessage());
        }
        return $datum;
    }

    /**
     * Tag und Kind, mit denen getauscht werden soll. Mit Namen: ein Feld „ziel“
     * aus der Auswahl („Tag-Kind“). Sind die Namen versteckt, nur der Tag aus der
     * Auswahl und das Kind über Vorname und Gruppe (mit der Bremse wie dort):
     * keine Nummern von Kindern, sonst ließen sich über die Meldungen Namen erfragen.
     *
     * @return array{0:int,1:int}
     */
    private function tauschZiel(): array
    {
        if ($this->nb->namenVersteckt()) {
            $tagId = (int) $this->p('an_tag_id');
            if ($tagId < 1) {
                throw new Hinweis('Wähl bitte den Tag aus, an dem das andere Kind einen Platz hat.');
            }
            return [$tagId, (int) $this->kindPerEingabe($this->p('an_vorname'), (int) $this->p('an_gruppe_id'))['id']];
        }
        if (preg_match('/^(\d{1,9})-(\d{1,9})$/', $this->p('ziel'), $m) !== 1) {
            throw new Hinweis('Wähl bitte den Tag und das Kind aus, mit dem du tauschen möchtest.');
        }
        return [(int) $m[1], (int) $m[2]];
    }

    /** Kam der Klick vom Knopf „Ja, …“ der Rückfrage? */
    private function elternBestaetigt(): bool
    {
        return $this->p('bestaetigung') === Ansicht::ELTERN_BESTAETIGUNG;
    }

    /**
     * Die Rückfrage vor „Platz abgeben“, „Platz weitergeben“, dem Angebot zum
     * Tauschen und dem Annehmen eines Tauschs: prüft nur lesend, ob das Kind an
     * diesem offenen Tag gerade einen Platz hat, und sammelt, was die Warnung
     * nennt. Beim Weitergeben und Anbieten gehen die Eingaben unverändert mit;
     * bei versteckten Namen nennt die Warnung Vorname und Gruppe so, wie sie
     * eingegeben wurden (ohne Suche, ohne Fehlversuch). Beim Annehmen ist der
     * Tag der des eigenen Platzes aus dem Angebot. Alles Weitere prüft der
     * Schritt selbst nach dem „Ja“.
     *
     * @param string $aktion 'abgabe', 'weitergeben', 'tausch_anbieten', 'tausch_annehmen' oder 'tausch_ablehnen'
     * @return array<string,mixed>
     */
    private function elternFrage(string $aktion, int $kindId): array
    {
        $angebot = null;
        if ($aktion === 'tausch_annehmen' || $aktion === 'tausch_ablehnen') {
            $angebot = $this->nb->tauschAngebot((int) $this->p('angebot_id'));
            if ($angebot === null) {
                throw new Hinweis(Notbetreuung::ANGEBOT_WEG);
            }
            if ((int) $angebot['an_kind_id'] !== $kindId) {
                throw new Hinweis(Notbetreuung::ANGEBOT_WEG);
            }
        }
        $tagId = $angebot !== null ? (int) $angebot['an_tag_id'] : (int) $this->p('tag_id');
        $tag = $this->nb->tagNachId($tagId);
        if ($tag === null) {
            throw new Hinweis('Den Tag gibt es nicht.');
        }
        if ((string) $tag['status'] !== 'offen') {
            throw new Hinweis('Der Tag ist gesperrt. Änderungen macht jetzt nur noch die Leitung.');
        }
        $kind = null;
        foreach ($this->nb->uebersicht($tag)['kinder'] as $k) {
            if ((int) $k['id'] === $kindId) {
                $kind = $k;
            }
        }
        if ($kind === null) {
            throw new Hinweis('Dieses Kind gehört nicht zu diesem Bereich.');
        }
        if (!in_array((string) $kind['stand'], ['sicher', 'not'], true)) {
            throw new Hinweis(nb_kindname($kind) . ' hat gerade keinen Platz, der '
                . (['abgabe' => 'abgegeben', 'weitergeben' => 'weitergegeben'][$aktion] ?? 'getauscht') . ' werden kann.');
        }
        $frage = [
            'aktion' => $aktion,
            'tag' => $tag,
            'kind' => $kind,
            'felder' => ['datum' => $this->p('datum'), 'tag_id' => $tagId, 'kind_id' => $kindId],
        ];
        if ($angebot !== null) {
            // Annehmen: das eigene Kind gibt den Platz an seinem Tag und bekommt den des anderen an dessen Tag.
            $frage['an'] = nb_kindname((array) $angebot['von_kind']) . ' (' . (string) $angebot['von_kind']['gruppe'] . ')';
            $frage['an_tag'] = (array) $angebot['von_tag'];
            $frage['felder'] += ['angebot_id' => (int) $angebot['id']];
            return $frage;
        }
        if ($aktion === 'tausch_anbieten') {
            if ($this->nb->namenVersteckt()) {
                $anTag = $this->nb->tagNachId((int) $this->p('an_tag_id'));
                $vorname = $this->p('an_vorname');
                $gruppe = $this->nb->gruppe((int) $this->p('an_gruppe_id'));
                if ($anTag === null || trim($vorname) === '' || $gruppe === null) {
                    throw new Hinweis('Wähl bitte den anderen Tag, gib den Vornamen des anderen Kindes ein und wähl seine Gruppe.');
                }
                $frage['an'] = '„' . trim($vorname) . '“ aus der Gruppe ' . (string) $gruppe['name'];
                $frage['felder'] += ['an_tag_id' => $this->p('an_tag_id'), 'an_vorname' => $vorname, 'an_gruppe_id' => $this->p('an_gruppe_id')];
            } else {
                [$anTagId, $anId] = $this->tauschZiel();
                $anTag = $this->nb->tagNachId($anTagId);
                $an = $this->nb->kind($anId);
                if ($anTag === null || $an === null || (int) $an['aktiv'] !== 1) {
                    throw new Hinweis('Wähl bitte den Tag und das Kind aus, mit dem du tauschen möchtest.');
                }
                $frage['an'] = nb_kindname($an) . ' (' . (string) $an['gruppe'] . ')';
                $frage['felder'] += ['ziel' => $this->p('ziel')];
            }
            $frage['an_tag'] = $anTag;
            return $frage;
        }
        if ($aktion === 'weitergeben') {
            if ($this->nb->namenVersteckt()) {
                $vorname = $this->p('an_vorname');
                $gruppe = $this->nb->gruppe((int) $this->p('an_gruppe_id'));
                if (trim($vorname) === '' || $gruppe === null) {
                    throw new Hinweis('Gib bitte den Vornamen des anderen Kindes ein und wähl seine Gruppe.');
                }
                $frage['an'] = '„' . trim($vorname) . '“ aus der Gruppe ' . (string) $gruppe['name'];
                $frage['felder'] += ['an_vorname' => $vorname, 'an_gruppe_id' => $this->p('an_gruppe_id')];
            } else {
                $anId = (int) $this->p('an_id');
                $an = $anId > 0 ? $this->nb->kind($anId) : null;
                if ($an === null || (int) $an['aktiv'] !== 1) {
                    throw new Hinweis('Wähl bitte das Kind aus, das den Platz bekommen soll.');
                }
                $frage['an'] = nb_kindname($an) . ' (' . (string) $an['gruppe'] . ')';
                $frage['felder'] += ['an_id' => $this->p('an_id')];
            }
        }
        return $frage;
    }

    // --------------------------------------------------------------- Admin

    private function istLeitung(): bool
    {
        return $this->nb->sitzungGueltig($this->keks('nb_a'), time());
    }

    private function anmelden(): void
    {
        $this->keksSetzen('nb_a', $this->nb->sitzungAnlegen(time()), 0, '/admin');
    }

    private function admin(): void
    {
        $this->geraetSichern(); // Anmelde-Seite und Seiten der Leitung brauchen den Formular-Schutz
        if ($this->istPost()) {
            if ($this->p('antwort') === 'json') {
                $this->adminJson();
                return;
            }
            $this->adminPost();
            return;
        }
        $ansicht = new Ansicht($this->nb, $this->jetzt, $this->formularSchutz());
        $meldung = $this->meldungHolen();

        if (!$this->nb->adminPasswortGesetzt()) {
            echo $ansicht->adminErsterStart($this->lokal(), $meldung);
            return;
        }
        if (!$this->istLeitung()) {
            echo $ansicht->adminAnmeldung($meldung);
            return;
        }
        $this->adminSeite($ansicht, $this->g('seite'), $this->g('datum'), $meldung);
    }

    /**
     * Eine Seite der Leitung ausgeben (unbekannt = „Tag“).
     *
     * @param array{art:string,text:string}|null $meldung
     */
    private function adminSeite(Ansicht $ansicht, string $seite, string $datum, ?array $meldung): void
    {
        $heute = $this->jetzt->format('Y-m-d');
        if ($seite === 'kinder') {
            echo $ansicht->adminKinder($meldung);
        } elseif ($seite === 'kalender') {
            echo $ansicht->adminKalender($heute, $meldung);
        } elseif ($seite === 'einstellungen') {
            // Die Leitung braucht keinen Link; dieser Weg gibt ihrem Gerät den Zugang für heute.
            echo $ansicht->adminEinstellungen('/admin/eltern', $meldung, $this->basisAdresse());
        } else {
            $datum = nb_datum_gueltig($datum) ? $datum : $heute;
            // „Ältere Tage“ zeigt die übrigen gespeicherten Tage auf derselben Seite.
            echo $ansicht->adminTag(
                $datum,
                $heute,
                $meldung,
                $this->basisAdresse(),
                $this->g('aeltere') === '1',
                self::ausloesenEingaben($_GET),
                self::reduzierenEingabe($_GET, 'reduzieren', 'auf'),
                self::reduzierenEingabe($_GET, 'sicher_tag', 'sicher_auf', true)
            );
        }
    }

    /**
     * Schritte, die das Skript der Kalender-Seite ohne Neuladen schickt.
     * Antwort ist JSON: {"ok":true} oder {"ok":false,"text":"..."}.
     */
    private function adminJson(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $antwort = ['ok' => true];
        try {
            if (!$this->schutzStimmt()) {
                http_response_code(403);
                throw new Hinweis('Die Seite ist abgelaufen. Lade sie bitte neu.');
            }
            if (!$this->nb->adminPasswortGesetzt() || !$this->istLeitung()) {
                http_response_code(403);
                throw new Hinweis('Melde dich bitte neu an und lade die Seite neu.');
            }
            if ($this->p('aktion') !== 'abwesend_setzen') {
                http_response_code(400);
                throw new Hinweis('Unbekannter Schritt.');
            }
            try {
                $this->nb->abwesenheitSetzen((int) $this->p('kind_id'), $this->p('von'), $this->p('bis'), $this->p('art'));
            } catch (Hinweis $e) {
                http_response_code(422);
                throw $e;
            }
        } catch (Hinweis $e) {
            $antwort = ['ok' => false, 'text' => $e->getMessage()];
        }
        echo json_encode($antwort, JSON_UNESCAPED_UNICODE);
    }

    private function adminPost(): void
    {
        $aktion = $this->p('aktion');
        $seite = in_array($this->p('seite'), self::SEITEN, true) ? $this->p('seite') : 'tag';
        $datum = nb_datum_gueltig($this->p('datum')) ? $this->p('datum') : '';
        $ziel = '/admin?seite=' . $seite . ($datum !== '' ? '&datum=' . $datum : '');

        if (!$this->schutzStimmt()) {
            $this->melden('fehler', 'Das Formular war abgelaufen. Versuch es bitte noch einmal (Cookies müssen erlaubt sein).');
            $this->weiter('/admin');
        }

        if (!$this->nb->adminPasswortGesetzt()) {
            if ($aktion === 'erstpasswort' && $this->lokal()) {
                try {
                    if ($this->p('passwort') !== $this->p('passwort2')) {
                        throw new Hinweis('Die beiden Eingaben sind nicht gleich.');
                    }
                    $this->nb->setzeAdminPasswort($this->p('passwort'));
                    $this->anmelden();
                    $this->melden('ok', 'Das Admin-Passwort ist gesetzt.');
                } catch (Hinweis $e) {
                    $this->melden('fehler', $e->getMessage());
                }
            }
            $this->weiter('/admin');
        }

        if ($aktion === 'login') {
            $zeit = time();
            // Erst beide Bremsen, dann das Passwort: gebremst wird keins geprüft. Dieselbe Meldung für beide.
            if ($this->nb->gebremst('admin', $this->ip(), $zeit) || $this->nb->gesamtGebremst('admin', $this->geraet, $zeit)) {
                $this->melden('fehler', Ansicht::ANMELDUNG_GEBREMST_SATZ);
            } elseif ($this->nb->adminPasswortStimmt($this->p('passwort'))) {
                $this->nb->versucheLoeschen('admin', $this->ip());
                $this->nb->geraetMerken('admin', $this->geraet, $zeit);
                $this->anmelden();
            } else {
                $this->nb->fehlversuch('admin', $this->ip(), $zeit);
                $this->melden('fehler', 'Das Passwort stimmt nicht.');
            }
            $this->weiter('/admin');
        }

        if (!$this->istLeitung()) {
            $this->melden('fehler', 'Melde dich bitte neu an.');
            $this->weiter('/admin');
        }

        if ($aktion === 'logout') {
            $this->nb->sitzungBeenden($this->keks('nb_a'));
            $this->keksSetzen('nb_a', '', -1, '/admin');
            $this->weiter('/admin');
        }

        try {
            $this->melden('ok', $this->adminSchritt($aktion, $datum));
        } catch (Hinweis $e) {
            // Weniger Plätze als belegt: die Seite „Tag“ zeigt die Warnung mit „Trotzdem reduzieren“.
            // Wechselt mit der Zahl der sicheren Plätze die Art belegter Plätze: die Warnung mit „Trotzdem ändern“.
            $warnung = '';
            if ($seite === 'tag' && $datum !== '') {
                if ($aktion === 'plaetze') {
                    $warnung = $this->reduzierWarnung();
                } elseif ($aktion === 'sichere') {
                    $warnung = $this->sicherWarnung();
                }
            }
            // Lange Texte passen nicht in die Adresse: die Seite kommt gleich als Antwort, mit den Eingaben im Formular.
            if ($aktion === 'mail' || $aktion === 'mail_nochmal') {
                $ansicht = new Ansicht($this->nb, $this->jetzt, $this->formularSchutz());
                $ansicht->abgelehnt = $_POST;
                $this->adminSeite($ansicht, $seite, $datum, ['art' => 'fehler', 'text' => $e->getMessage()]);
                return;
            }
            if ($warnung === '' || $this->p('lage') !== '') {
                $this->melden('fehler', $e->getMessage());
            }
            $ziel .= $warnung;
            // Abgelehntes Auslösen: Plätze und Uhrzeit stehen danach wieder im Formular.
            if ($aktion === 'ausloesen' && $seite === 'tag') {
                $eingaben = self::ausloesenEingaben($_POST);
                if ($eingaben !== []) {
                    $ziel .= '&' . http_build_query($eingaben);
                }
            }
        }
        $this->weiter($ziel);
    }

    /**
     * Nach einem abgelehnten „Plätze ändern“: Würden dabei Plätze wegfallen,
     * der Zusatz für die Adresse der Seite „Tag“, die dann die Warnung zeigt; sonst ''.
     */
    private function reduzierWarnung(): string
    {
        $eingabe = self::reduzierenEingabe($_POST, 'tag_id', 'plaetze');
        if ($eingabe === null) {
            return '';
        }
        try {
            $plan = $this->nb->reduzierPlan($eingabe['tag_id'], $eingabe['plaetze']);
        } catch (Hinweis $e) {
            return '';
        }
        // Der Anker führt gleich zur Warnung: sie steht weit unten auf der Seite.
        return $plan['weichen'] === [] ? '' : '&' . http_build_query(['reduzieren' => $eingabe['tag_id'], 'auf' => $eingabe['plaetze']])
            . '#reduzieren-' . (string) (($this->nb->tagNachId($eingabe['tag_id']) ?? [])['bereich'] ?? '');
    }

    /**
     * Nach einem abgelehnten Ändern der sicheren Plätze: Wechselt dabei die
     * Art belegter Plätze, der Zusatz für die Adresse der Seite „Tag“, die dann
     * die Warnung zeigt; sonst ''.
     */
    private function sicherWarnung(): string
    {
        $eingabe = self::reduzierenEingabe($_POST, 'tag_id', 'sichere', true);
        if ($eingabe === null) {
            return '';
        }
        try {
            $tag = $this->nb->tagNachId($eingabe['tag_id']);
            if ($tag === null || (string) $tag['status'] !== 'offen' || $eingabe['plaetze'] > (int) $tag['plaetze']) {
                return '';
            }
            $plan = $this->nb->sicherPlan($eingabe['tag_id'], $eingabe['plaetze']);
        } catch (Hinweis $e) {
            return '';
        }
        return $plan['aendern'] === [] ? '' : '&' . http_build_query(['sicher_tag' => $eingabe['tag_id'], 'sicher_auf' => $eingabe['plaetze']])
            . '#sicher-' . (string) $tag['bereich'];
    }

    /**
     * Tag und neue Zahl für die Warnung beim Reduzieren (Plätze 1 bis 99) oder
     * beim Ändern der sicheren Plätze ($nullErlaubt: 0 bis 99), geprüft: nur Zahlen.
     *
     * @param array<mixed> $quelle $_POST oder $_GET
     * @return array{tag_id:int,plaetze:int}|null
     */
    private static function reduzierenEingabe(array $quelle, string $tagFeld, string $plaetzeFeld, bool $nullErlaubt = false): ?array
    {
        $tag = $quelle[$tagFeld] ?? '';
        $plaetze = $quelle[$plaetzeFeld] ?? '';
        $muster = $nullErlaubt ? '/^(0|[1-9]\d?)$/' : '/^[1-9]\d?$/';
        if (!is_string($tag) || !is_string($plaetze) || preg_match('/^[1-9]\d{0,9}$/', $tag) !== 1 || preg_match($muster, $plaetze) !== 1) {
            return null;
        }
        return ['tag_id' => (int) $tag, 'plaetze' => (int) $plaetze];
    }

    /**
     * Eine Zahl der sicheren Plätze aus dem Formular: nur Ziffern, höchstens zwei.
     * Alles andere (auch leer) ist ein Hinweis mit dem erlaubten Bereich.
     */
    private function sicherZahl(string $feld, string $fehler): int
    {
        $wert = trim($this->p($feld));
        if (preg_match('/^\d{1,2}$/', $wert) !== 1) {
            throw new Hinweis($fehler);
        }
        return (int) $wert;
    }

    /**
     * Die Eingaben eines Auslösens, geprüft: nur ein bekannter Bereich, eine Zahl
     * der Plätze, ein Datum und eine Uhrzeit. Alles andere fällt weg.
     *
     * @param array<mixed> $quelle $_POST oder $_GET
     * @return array<string,string>
     */
    /** Der Satz nach dem Auslösen: „Die sicheren Plätze sind vergeben.“, ohne sichere Plätze ein anderer. */
    private static function sicherSatz(Notbetreuung $nb, array $tag): string
    {
        foreach ($nb->uebersicht($tag)['kinder'] as $kind) {
            if ((string) $kind['stand'] === 'sicher') {
                return ' Die sicheren Plätze sind vergeben.';
            }
        }
        return Notbetreuung::sicherAmTag($tag) === 0
            ? ' Sichere Plätze gibt es an diesem Tag keine.'
            : ' Es war kein Kind anwesend, das einen sicheren Platz bekommen konnte.';
    }

    private static function ausloesenEingaben(array $quelle): array
    {
        $wert = static function (string $name) use ($quelle): string {
            return is_string($quelle[$name] ?? null) ? $quelle[$name] : '';
        };
        if (!isset(NB_BEREICHE[$wert('bereich')])) {
            return [];
        }
        $eingaben = ['bereich' => $wert('bereich')];
        if (preg_match('/^[1-9]\d?$/', $wert('plaetze')) === 1) {
            $eingaben['plaetze'] = $wert('plaetze');
        }
        if (nb_datum_gueltig($wert('bis_tag'))) {
            $eingaben['bis_tag'] = $wert('bis_tag');
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $wert('abholen')) === 1) {
            $eingaben['abholen'] = $wert('abholen');
        }
        if (nb_datum_gueltig($wert('bis_datum'))) {
            $eingaben['bis_datum'] = $wert('bis_datum');
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $wert('bis_zeit')) === 1) {
            $eingaben['bis_zeit'] = $wert('bis_zeit');
        }
        return $eingaben;
    }

    /**
     * Eine Platzzahl aus dem Formular: nur Ziffern (höchstens drei), sonst eine Meldung.
     * So wird „1e1“ nicht still zu 10 und „4a“ nicht zu 4; den Bereich prüft dann die App.
     */
    private function platzZahl(string $feld): int
    {
        $wert = $this->p($feld);
        if (preg_match('/^\d{1,3}$/', $wert) !== 1) {
            throw new Hinweis('Gib die Plätze bitte als ganze Zahl an, zum Beispiel 12.');
        }
        return (int) $wert;
    }

    /** Führt einen Schritt der Leitung aus und gibt die Erfolgsmeldung zurück. */
    private function adminSchritt(string $aktion, string $datum): string
    {
        $nb = $this->nb;
        // Für den Link in der Mail bei Rot: die Adresse, unter der die angemeldete Leitung die App aufruft.
        $nb->setzeAdresse($this->basisAdresse());
        switch ($aktion) {
            case 'ausloesen':
                if ($datum === '') {
                    throw new Hinweis('Das Datum fehlt.');
                }
                // Erst mit dem Wort „rot“ (Groß- und Kleinschreibung und Leerzeichen am Rand egal).
                if (strtolower(trim($this->p('bestaetigung'))) !== 'rot') {
                    throw new Hinweis('Zum Auslösen tippe rot in das Feld. Ausgelöst ist noch nichts.');
                }
                $bereich = $this->p('bereich');
                // Bei „Losen“ und „Der Reihe nach“ das Ende des Anmeldens (Datum und Uhrzeit aus dem Formular).
                $bis = null;
                if ($this->p('bis_zeit') !== '') {
                    $bis = ($this->p('bis_datum') !== '' ? $this->p('bis_datum') : $this->jetzt->format('Y-m-d')) . ' ' . $this->p('bis_zeit');
                }
                $plaetze = $this->platzZahl('plaetze');
                // Mit „Rot bis“ ein Zeitraum: Tag für Tag, ohne Samstag und Sonntag und ohne schon rote Tage.
                // Leer = nur dieser Tag; ein Wert, der kein Datum ist, wird nicht still übergangen.
                $bisTag = $this->p('bis_tag');
                if ($bisTag !== '' && !nb_datum_gueltig($bisTag)) {
                    throw new Hinweis('„Rot bis“ ist kein gültiges Datum. Wähl es bitte im Kalender aus oder lass das Feld leer.');
                }
                $zeitraum = '';
                $ntfyDatum = $datum;
                if ($bisTag !== '' && $bisTag !== $datum) {
                    $ergebnis = $nb->zeitraumAusloesen($datum, $bisTag, $bereich, $plaetze, $this->jetzt, $bis, $this->p('abholen'));
                    $angelegt = $ergebnis['angelegt'];
                    $tagId = (int) ((array) $nb->tag($angelegt[0], $bereich))['id'];
                    $zeitraum = ' Rot an ' . count($angelegt) . (count($angelegt) === 1 ? ' Tag' : ' Tagen') . ': '
                        . implode(', ', array_map('nb_datum_kurz', $angelegt)) . '.'
                        . (count($ergebnis['schon']) > 0 ? ' Schon rot und übersprungen: ' . implode(', ', array_map('nb_datum_kurz', $ergebnis['schon'])) . '.' : '')
                        . ' Samstag und Sonntag sind ausgelassen. Jeder Tag hat seine eigene Liste.';
                    $datum = $angelegt[0];
                    // Die Mitteilung ging für den ersten noch nicht gemeldeten Tag (oder für keinen).
                    $ntfyDatum = $ergebnis['ntfy'] ?? $datum;
                } else {
                    $tagId = $nb->ausloesen($datum, $bereich, $plaetze, $this->jetzt, $bis, true, $this->p('abholen'));
                }
                $tag = (array) $nb->tagNachId($tagId);
                $ntfy = $this->gesendetSatz($datum, $ntfyDatum);
                if ($nb->anmeldenLaeuft($tag)) {
                    return nb_bereich_name($bereich) . ' ist ausgelöst.' . self::sicherSatz($nb, $tag) . ' Für die freien Plätze können sich die Eltern bis '
                        . nb_wann((string) $tag['anmelden_bis'], $this->jetzt->format('Y-m-d'), false) . ' anmelden.' . $zeitraum . $ntfy;
                }
                return nb_bereich_name($bereich) . ' ist ausgelöst.' . self::sicherSatz($nb, $tag) . $zeitraum . $ntfy;
            case 'morgen_rot':
                // „Morgen auch rot“: der nächste Werktag mit Bereich und Plätzen dieses Tages, nach demselben „rot“ wie beim Auslösen.
                if (strtolower(trim($this->p('bestaetigung'))) !== 'rot') {
                    throw new Hinweis('Zum Auslösen tippe rot in das Feld. Ausgelöst ist noch nichts.');
                }
                $neu = (array) $nb->tagNachId($nb->morgenAuchRot((int) $this->p('tag_id'), $this->jetzt));
                return nb_bereich_name((string) $neu['bereich']) . ' ist auch am ' . nb_datum_lang((string) $neu['datum'])
                    . ' ausgelöst, mit ' . nb_anzahl((int) $neu['plaetze'], 'Platz', 'Plätzen') . '.' . self::sicherSatz($nb, $neu)
                    . $this->gesendetSatz((string) $neu['datum'], (string) $neu['datum']);
            case 'jetzt_vergeben':
                $nb->jetztVergeben((int) $this->p('tag_id'), $this->jetzt);
                return 'Die freien Plätze sind vergeben. Das Ergebnis steht unten im Verlauf.';
            case 'gelb':
                if ($datum === '') {
                    throw new Hinweis('Das Datum fehlt.');
                }
                $an = $this->p('an') === '1';
                $nb->setzeGelb($datum, $an, $this->p('hinweis'), $this->jetzt->format('Y-m-d'));
                if (!$an) {
                    return 'Gelb ist ausgeschaltet.';
                }
                return $nb->ampel($datum) === 'rot'
                    ? 'Gelb ist vorgemerkt. Die Eltern sehen weiter Rot, solange die Notbetreuung ausgelöst ist.'
                    : 'Die Ampel steht für die Eltern auf Gelb.';
            case 'plaetze':
                $plaetze = $this->platzZahl('plaetze');
                $weg = $nb->plaetzeAendern((int) $this->p('tag_id'), $plaetze, $this->p('lage'), $this->jetzt);
                if ($weg === []) {
                    return 'Die Platzzahl ist geändert.';
                }
                return 'Die Plätze sind auf ' . $plaetze . ' reduziert. Den Platz verloren haben: '
                    . self::namenKurz(array_map(static function (array $p): string {
                        return nb_kindname($p) . ((string) $p['art'] === 'sicher' ? ' (sicherer Platz)' : '');
                    }, $weg))
                    . '. Im Verlauf kannst du das als Ganzes zurücknehmen.';
            case 'sichere':
                // Die Zahl der sicheren Plätze am Tag: die Platzzahl bleibt, es ändert sich nur die Art belegter Plätze.
                $tag = $nb->tagNachId((int) $this->p('tag_id'));
                $bis = $tag === null ? 99 : (int) $tag['plaetze'];
                $sicher = $this->sicherZahl('sichere', 'Gib bei den sicheren Plätzen bitte eine Zahl zwischen 0 und ' . $bis . ' an (so viele Plätze hat der Tag).');
                $ergebnis = $nb->sicherAendern((int) $this->p('tag_id'), $sicher, $this->p('lage'), $this->jetzt);
                $satz = 'Jetzt ' . ($sicher === 1 ? 'ist höchstens 1 Platz' : 'sind höchstens ' . $sicher . ' Plätze') . ' sicher. Die Platzzahl bleibt.';
                if ($ergebnis['aendern'] === []) {
                    return $satz;
                }
                return $satz . ($ergebnis['neu'] === 'not'
                        ? ' Einen Notplatz statt des sicheren Platzes haben jetzt: '
                        : ' Einen sicheren Platz statt des Notplatzes haben jetzt: ')
                    . self::namenKurz(array_map('nb_kindname', $ergebnis['aendern']))
                    . '. Alle behalten ihren Platz. Im Verlauf kannst du das als Ganzes zurücknehmen.';
            case 'abholen':
                // Bis wann die Eltern ihr Kind an diesem Tag abholen; leer nimmt die Angabe heraus.
                $zeit = $nb->abholzeitAendern((int) $this->p('tag_id'), $this->p('abholen'));
                return $zeit === null
                    ? 'Die Abholzeit ist herausgenommen. Die Eltern sehen keine mehr.'
                    : 'Die Abholzeit ist gespeichert. Die Eltern sehen jetzt „' . Notbetreuung::ABHOLEN_SATZ . $zeit . '“.';
            case 'sperren':
                $nb->sperren((int) $this->p('tag_id'), $this->jetzt);
                return 'Der Tag ist gesperrt und gezählt.';
            case 'oeffnen':
            case 'entsperren': // alter Name des Knopfs, falls eine Seite noch offen ist
                $tagId = (int) $this->p('tag_id');
                $alt = $nb->tagNachId($tagId);
                if ($alt !== null && (string) $alt['datum'] < $this->jetzt->format('Y-m-d') && $this->p('sicher') !== '1') {
                    throw new Hinweis('Dieser Tag ist schon vorbei. Setz bitte das Häkchen, wenn du ihn wirklich wieder öffnen willst; die Zählung wird dann zurückgenommen.');
                }
                $nb->wiederOeffnen($tagId, $this->jetzt);
                $tag = $nb->tagNachId($tagId);
                return 'Der Tag ist wieder offen, die Zählung ist zurückgenommen. Er schließt von selbst '
                    . nb_wann($nb->schliesstAm((array) $tag), $this->jetzt->format('Y-m-d')) . ' und zählt dann neu.';
            case 'tag_loeschen':
                if ($this->p('sicher') !== '1') {
                    throw new Hinweis('Setze bitte das Häkchen, wenn du Rot aufheben willst.');
                }
                $weg = (array) $nb->tagNachId((int) $this->p('tag_id'));
                $nb->tagLoeschen((int) $this->p('tag_id'), $this->jetzt);
                $rot = array_keys($nb->tageAm((string) ($weg['datum'] ?? '')));
                return 'Rot ist für diesen Tag aufgehoben.' . ($rot !== [] ? ' ' . nb_bereich_name($rot[0]) . ' ist an dem Tag weiter rot.' : '');
            case 'rot_aufheben_ab':
                if ($this->p('sicher') !== '1') {
                    throw new Hinweis('Setze bitte das Häkchen, wenn du Rot ab diesem Tag aufheben willst.');
                }
                $ergebnis = $nb->rotAufhebenAb((int) $this->p('tag_id'), $this->jetzt);
                $rot = array_filter($ergebnis['aufgehoben'], static fn (string $d): bool => $nb->tageAm($d) !== []);
                return 'Rot ist aufgehoben für ' . implode(', ', array_map('nb_datum_kurz', $ergebnis['aufgehoben'])) . '.'
                    . ($rot !== [] ? ' Weiter rot für den anderen Bereich: ' . implode(', ', array_map('nb_datum_kurz', $rot)) . '.' : '')
                    . (count($ergebnis['geblieben']) > 0
                        ? ' Gesperrt oder geschlossen und deshalb geblieben: ' . implode(', ', array_map('nb_datum_kurz', $ergebnis['geblieben'])) . '.'
                        : '');
            case 'schritt':
                $nb->schritt((int) $this->p('tag_id'), (int) $this->p('kind_id'), $this->p('was'), 'leitung', $this->jetzt);
                return 'Geändert.';
            case 'weitergeben':
                $nb->weitergeben((int) $this->p('tag_id'), (int) $this->p('kind_id'), (int) $this->p('an_id'), 'leitung', $this->jetzt);
                return 'Der Platz ist weitergegeben.';
            case 'zurueck':
                $nb->zurueck((int) $this->p('verlauf_id'), 'leitung', [], $this->jetzt);
                return 'Der Schritt ist zurückgenommen.';
            case 'kommentar':
                if ($datum === '') {
                    throw new Hinweis('Das Datum fehlt.');
                }
                $nb->kommentarAnlegen($datum, 'Leitung', $this->p('text'), $this->jetzt);
                return 'Dein Kommentar steht jetzt bei den Kommentaren.';
            case 'kommentar_loeschen':
                // Nur ein Kommentar, der auf der Seite dieses Tages steht (der Tag oder seine rote Strecke).
                if ($datum === '') {
                    throw new Hinweis('Das Datum fehlt.');
                }
                if ($this->p('sicher') !== '1') {
                    throw new Hinweis('Setz bitte das Häkchen, wenn du den Kommentar wirklich löschen willst.');
                }
                $nb->kommentarLoeschen((int) $this->p('id'), $datum);
                return 'Der Kommentar ist gelöscht.';
            case 'gruppe_neu':
                $nb->gruppeAnlegen($this->p('name'), $this->p('bereich'));
                return 'Die Gruppe ist angelegt.';
            case 'gruppe_aendern':
                $nb->gruppeAendern((int) $this->p('id'), $this->p('name'), (int) $this->p('position'));
                return 'Die Gruppe ist geändert.';
            case 'gruppe_loeschen':
                $nb->gruppeLoeschen((int) $this->p('id'));
                return 'Die Gruppe ist gelöscht.';
            case 'kind_neu':
                $nb->kindAnlegen(
                    $this->p('vorname'),
                    $this->p('zusatz'),
                    (int) $this->p('gruppe_id')
                );
                return 'Das Kind ist aufgenommen. Es startet mit dem Durchschnitt seines Bereichs.';
            case 'kind_aendern':
                // Mitgeschickte Felder "zaehler" und "haelfte" werden überlesen: den Zähler führt die App allein.
                $nb->kindAendern(
                    (int) $this->p('id'),
                    $this->p('vorname'),
                    $this->p('zusatz'),
                    (int) $this->p('gruppe_id'),
                    $this->p('aktiv') === '1'
                );
                $plaetze = $this->p('aktiv') === '1' ? [] : $nb->kommendePlaetze((int) $this->p('id'), $this->jetzt->format('Y-m-d'));
                return 'Das Kind ist geändert.' . ($plaetze === [] ? ''
                    : ' Es hat noch einen Platz am ' . implode(', ', array_map('nb_datum_kurz', $plaetze)) . '. Kommt es nicht mehr, mach ihn auf der Seite „Tag“ frei.');
            case 'kind_loeschen':
                if ($this->p('sicher') !== '1') {
                    throw new Hinweis('Setze bitte das Häkchen, wenn du das Kind ganz löschen willst.');
                }
                $nb->kindLoeschen((int) $this->p('id'));
                return 'Das Kind ist ganz gelöscht.';
            case 'ausgetragene_loeschen':
                if ($this->p('sicher') !== '1') {
                    throw new Hinweis('Setze bitte das Häkchen, wenn du alle ausgetragenen Kinder ganz löschen willst.');
                }
                $ergebnis = $nb->ausgetrageneLoeschen();
                $zahl = count($ergebnis['geloescht']);
                return ($zahl === 1 ? '1 ausgetragenes Kind ist' : $zahl . ' ausgetragene Kinder sind') . ' ganz gelöscht.'
                    . (count($ergebnis['geblieben']) > 0
                        ? (count($ergebnis['geblieben']) === 1 ? ' Geblieben, weil es noch bei einem Tag steht' : ' Geblieben, weil sie noch bei einem Tag stehen') . ', der nicht geschlossen ist: ' . implode(', ', $ergebnis['geblieben']) . '.'
                        : '');
            case 'import':
                $ergebnis = $nb->importieren($this->p('liste'));
                $text = nb_anzahl((int) $ergebnis['neu'], 'Kind', 'Kinder') . ' neu, ' . $ergebnis['vorhanden'] . ' schon vorhanden, '
                    . nb_anzahl((int) $ergebnis['gruppen'], 'Gruppe', 'Gruppen') . ' neu.';
                if ($ergebnis['zaehler_ueberlesen']) {
                    $text .= ' Die Spalte Zähler wurde nicht übernommen: Den Zähler führt die App selbst.';
                }
                if (count($ergebnis['fehler']) > 0) {
                    $text .= ' Nicht verstanden: ' . implode(' / ', array_slice($ergebnis['fehler'], 0, 5));
                    if (count($ergebnis['fehler']) > 5) {
                        $text .= ' / und ' . nb_anzahl(count($ergebnis['fehler']) - 5, 'weitere Zeile', 'weitere Zeilen');
                    }
                }
                if ($ergebnis['ausgetragen'] !== []) {
                    $text .= ' Ausgetragen und darum nicht neu angelegt: ' . self::namenKurz(array_unique($ergebnis['ausgetragen']), 150)
                        . '. Soll ein Kind wieder auf die Liste, änder es unter „Ausgetragen“.';
                }
                return $text;
            case 'abwesend_neu':
                // Ohne Grund: ein mitgeschicktes Feld „grund“ wird überlesen (die Seite „Datenschutz“ sagt „ohne Grund“).
                $nb->abwesenheitAnlegen((int) $this->p('kind_id'), $this->p('von'), $this->p('bis') !== '' ? $this->p('bis') : $this->p('von'), 'abwesend');
                return 'Die Abwesenheit ist eingetragen.';
            case 'abwesend_setzen':
                $nb->abwesenheitSetzen((int) $this->p('kind_id'), $this->p('von'), $this->p('bis'), $this->p('art'));
                return 'Der Kalender ist geändert.';
            case 'abwesend_loeschen':
                $nb->abwesenheitLoeschen((int) $this->p('id'));
                return 'Die Abwesenheit ist gelöscht.';
            case 'kalender_monate':
                $nb->setzeKalenderMonate($this->p('monate'));
                return 'Der Kalender zeigt jetzt die Werktage ' . Ansicht::monateText($nb->kalenderMonate()) . '.';
            case 'einstellungen':
                // Die sicheren Plätze je Bereich, 0 bis 99. Erst alle Zahlen prüfen, dann speichern;
                // ein älteres Formular ohne ein Feld lässt diese Zahl, wie sie ist.
                $sicherNeu = [];
                $sicherVorher = [];
                foreach (NB_BEREICHE as $bereich => $name) {
                    $sicherVorher[$bereich] = $nb->sicherePlaetze($bereich);
                    if ($this->p('sichere_' . $bereich) !== '') {
                        $sicherNeu[$bereich] = $this->sicherZahl('sichere_' . $bereich, 'Gib bei den sicheren Plätzen für ' . $name . ' bitte eine Zahl zwischen 0 und 99 an.');
                    }
                }
                $vorgabe = ['U3' => $this->platzZahl('plaetze_U3'), 'UE3' => $this->platzZahl('plaetze_UE3')];
                // Alles in einem Zug: lehnt eine Prüfung ab, bleibt alles, wie es war.
                $nb->schreiben(function () use ($nb, $sicherNeu, $vorgabe): void {
                    foreach ($sicherNeu as $bereich => $zahl) {
                        $nb->setzeSicherePlaetze($bereich, $zahl);
                    }
                    $nb->setzeSchliesszeit($this->p('schliesszeit'));
                    foreach ($vorgabe as $bereich => $zahl) {
                        $nb->setzeVorgabePlaetze($bereich, $zahl);
                    }
                });
                $sicherJetzt = [];
                foreach (NB_BEREICHE as $bereich => $name) {
                    $sicherJetzt[$bereich] = $nb->sicherePlaetze($bereich);
                }
                if ($sicherJetzt === $sicherVorher) {
                    return 'Die Einstellungen sind gespeichert.';
                }
                return 'Die Einstellungen sind gespeichert. Die neue Zahl der sicheren Plätze gilt ab dem nächsten Auslösen; '
                    . 'Tage, die schon ausgelöst sind, behalten ihre sicheren Plätze.';
            case 'vergabe':
                // Ohne Auswahl bei „Anmelden bis“ (ältere Seite) bleibt sie, wie sie ist.
                $nb->setzeVergabe($this->p('art'), (int) $this->p('minuten'), $this->p('anmelden_art') === '' ? null : $this->p('anmelden_art'), $this->p('uhrzeit'));
                return 'Gespeichert. Das gilt ab dem nächsten Auslösen; Tage, die schon ausgelöst sind, bleiben, wie sie sind.';
            case 'link_erneuern':
                // Neuer Link für heute oder morgen; der alte gilt sofort nicht mehr.
                if ($this->p('sicher') !== '1') {
                    throw new Hinweis('Setze bitte das Häkchen, wenn du den Link erneuern willst.');
                }
                $heute = $this->jetzt->format('Y-m-d');
                $fuer = $this->p('link_datum');
                if ($fuer !== $heute && $fuer !== nb_tag_weiter($heute, 1)) {
                    throw new Hinweis('Diesen Link gibt es nicht mehr. Lade die Seite bitte neu.');
                }
                $nb->elternLinkErneuern($fuer, $this->jetzt);
                return 'Der Link für ' . ($fuer === $heute ? 'heute' : 'morgen') . ' ist erneuert. Der alte gilt nicht mehr. Schick den Eltern bitte den neuen Link.';
            case 'team_link':
                // Neuer Team-Link; ersetzt er einen bisherigen, nur mit Häkchen.
                if ($nb->teamLink() !== null && $this->p('sicher') !== '1') {
                    throw new Hinweis('Setze bitte das Häkchen, wenn du den Team-Link ersetzen willst.');
                }
                $ersetzt = $nb->teamLink() !== null;
                $nb->teamLinkNeu($this->jetzt);
                return $ersetzt
                    ? 'Der Team-Link ist ersetzt. Der alte geht nicht mehr. Schick dem Team bitte den neuen.'
                    : 'Der Team-Link ist angelegt. Kopier ihn und schick ihn dem Team.';
            case 'eltern_passwort':
                $an = $this->p('an') === '1';
                $nb->setzeElternPasswort($an, $this->p('passwort'));
                return $an ? 'Das Eltern-Passwort ist eingeschaltet.' : 'Das Eltern-Passwort ist ausgeschaltet.';
            case 'ntfy':
                $an = $this->p('an') === '1';
                $nb->setzeNtfyLeitung($an, $this->p('text'), $this->jetzt);
                return $an
                    ? 'Gespeichert. Springt die Ampel auf Rot, geht einmal je rotem Tag dein Text über Ntfy raus.'
                    : 'Gespeichert. Ntfy ist ausgeschaltet, es geht nichts raus.';
            case 'mail':
                $nb->setzeMailLeitung($this->p('name'), $this->p('absender'), $this->p('eltern'), $this->p('team'), $this->p('text'), $this->p('abbinder'), $this->jetzt);
                return 'Gespeichert. Springt ein Tag auf Rot, geht die Mail von selbst an jeden Verteiler, den du eingetragen hast.';
            case 'mail_nochmal':
                // Mit Text: zuerst den Text nur für diesen Tag merken. Dann dieselbe Mail
                // noch einmal (mit dem Link für heute oder morgen), außer bei „Nur speichern“.
                if (array_key_exists('text', $_POST)) {
                    $nb->setzeMailTextAm($this->p('link_datum'), $this->p('text'), $this->jetzt);
                    if ($this->p('nur_speichern') === '1') {
                        return 'Gespeichert. Der Text gilt nur für diesen Tag. Ist die Mail schon raus, schickt „Nochmal senden“ ihn an die Verteiler.';
                    }
                }
                $erste = $nb->mailStandAm($this->p('link_datum')) === null; // der Knopf heißt dann „Mail jetzt senden“
                $nb->mailNochmal($this->p('link_datum'), $this->jetzt);
                return $erste ? 'Die Mail ist gesendet.' : 'Die Mail ist noch einmal gesendet.';
            case 'namen_verstecken':
                $an = $this->p('an') === '1';
                $nb->setzeNamenVerstecken($an);
                return $an
                    ? 'Die Namen auf der Eltern-Seite sind jetzt versteckt. Eltern sehen nur die Zahlen und tippen den Vornamen ihres Kindes ein.'
                    : 'Die Namen auf der Eltern-Seite sind wieder zu sehen.';
            case 'titel':
                $nb->setzeTitel($this->p('titel'));
                Ansicht::titelSetzen($nb->titel());
                return 'Der Titel ist gespeichert: ' . $nb->titel() . '.';
            case 'admin_passwort':
                $this->bisherigesPasswortPruefen('admin', [$nb, 'adminPasswortStimmt']);
                if ($this->p('neu') !== $this->p('neu2')) {
                    throw new Hinweis('Die beiden neuen Eingaben sind nicht gleich.');
                }
                $this->neuesPasswortBremsen();
                $nb->setzeAdminPasswort($this->p('neu'));
                $this->anmelden();
                return 'Das Admin-Passwort ist geändert.';
            default:
                throw new Hinweis('Unbekannter Schritt.');
        }
    }

    /** Nach dem Auslösen: ob die Mitteilung über Ntfy und die Mail für diesen Tag raus sind oder auf den Link warten. */
    private function gesendetSatz(string $datum, string $ntfyDatum): string
    {
        $satz = '';
        $stand = $this->nb->ntfyAn() ? $this->nb->ntfyStandAm($ntfyDatum) : null;
        if ($stand !== null) {
            $satz = $stand['stand'] === 'gesendet'
                ? ' Die Mitteilung über Ntfy ist gesendet.'
                : ' Die Mitteilung über Ntfy ist nicht gesendet; den Fehler sieht die Technik.';
        }
        $mail = $this->nb->mailVerteilerBereit() !== [] ? $this->nb->mailStandAm($datum) : null;
        return $satz . ($mail !== null ? ' ' . Ansicht::mailStandSatz($mail, $this->jetzt) : '');
    }

    /**
     * Beim Ändern des eigenen Passworts das bisherige prüfen, mit derselben Bremse je IP wie
     * die Anmeldung ($art 'admin' oder 'technik'): gebremst wird keins geprüft, ein falsches zählt mit.
     */
    private function bisherigesPasswortPruefen(string $art, callable $stimmt): void
    {
        $zeit = time();
        if ($this->nb->gebremst($art, $this->ip(), $zeit)) {
            throw new Hinweis(self::PASSWORT_GEBREMST_SATZ);
        }
        if (!$stimmt($this->p('alt'))) {
            $this->nb->fehlversuch($art, $this->ip(), $zeit);
            throw new Hinweis('Das bisherige Passwort stimmt nicht.');
        }
    }

    /** Auch das Ändern des eigenen Passworts ist gebremst, für Leitung und Technik (NEU_ART). */
    private function neuesPasswortBremsen(): void
    {
        if ($this->nb->gebremst(Notbetreuung::NEU_ART, $this->ip(), time())) {
            throw new Hinweis(self::PASSWORT_GEBREMST_SATZ);
        }
        $this->nb->fehlversuch(Notbetreuung::NEU_ART, $this->ip(), time());
    }

    public const PASSWORT_GEBREMST_SATZ = 'Zu viele falsche Versuche. Versuch es bitte später noch einmal, frühestens in einer Viertelstunde.';

    // ------------------------------------------------------------- Technik
    //
    // Ein eigener Zugang für die Person, die den Server betreut. Eigenes
    // Passwort, eigenes Cookie (nb_t, nur unter /technik), eigene Sitzung,
    // eigene Bremse. Er kann: das Passwort der Leitung neu setzen, die Adresse
    // für die Eltern zeigen, den Stand der App zeigen, eine Datensicherung
    // herunterladen, das Logo hochladen oder entfernen, die drei Farben
    // einstellen, die zwei Texte der Seite „Datenschutz“ eintragen und den
    // Thema und wahlweise eigenen Server für Ntfy eintragen (mit Probe), dazu den
    // Server für die Mail an die Verteiler (mit Probe). Kein
    // Schritt der Leitung geht hier, und keiner von hier geht bei der Leitung.

    private const TECHNIK_KEKS = 'nb_t';

    private function istTechnik(): bool
    {
        return $this->nb->technikSitzungGueltig($this->keks(self::TECHNIK_KEKS), time());
    }

    private function technikAnmelden(): void
    {
        $this->keksSetzen(self::TECHNIK_KEKS, $this->nb->technikSitzungAnlegen(time()), 0, '/technik');
    }

    private function technik(): void
    {
        $this->geraetSichern(); // wie bei der Leitung
        if ($this->istPost()) {
            $this->technikPost();
            return;
        }
        $ansicht = new Ansicht($this->nb, $this->jetzt, $this->formularSchutz());
        $meldung = $this->meldungHolen();
        if (!$this->nb->technikPasswortGesetzt()) {
            echo $ansicht->technikErsterStart($this->lokal(), $meldung);
            return;
        }
        if (!$this->istTechnik()) {
            echo $ansicht->technikAnmeldung($meldung);
            return;
        }
        echo $ansicht->technik($this->technikStand(), $this->basisAdresse() . '/', $meldung);
    }

    /** @return array<string,mixed> was die Karte „Stand der App“ zeigt */
    private function technikStand(): array
    {
        $groesse = 0;
        foreach (['', '-wal'] as $endung) {
            $datei = nb_db_pfad() . $endung;
            if (is_file($datei)) {
                $groesse += (int) filesize($datei);
            }
        }
        // Beim Einspielen schreibt server/einspielen.sh den Stand des Codes in die Datei VERSION.
        $eingespielt = '';
        $versionDatei = nb_wurzel() . '/VERSION';
        if (is_file($versionDatei)) {
            $inhalt = trim((string) file_get_contents($versionDatei, false, null, 0, 64));
            if (preg_match('/^[0-9a-f]{4,40}$/', $inhalt) === 1) {
                $eingespielt = $inhalt;
            }
        }
        return [
            'version' => NB_VERSION,
            'eingespielt' => $eingespielt,
            'datenbank_stand' => $this->nb->datenbankStand(),
            'php' => PHP_VERSION,
            'groesse' => $groesse,
            'geschlossen' => $this->nb->zuletztGeschlossen(),
            'fehler' => nb_fehler_lesen(20),
        ];
    }

    private function technikPost(): void
    {
        $aktion = $this->p('aktion');
        if (!$this->schutzStimmt()) {
            $this->melden('fehler', 'Das Formular war abgelaufen. Versuch es bitte noch einmal (Cookies müssen erlaubt sein).');
            $this->weiter('/technik');
        }

        if (!$this->nb->technikPasswortGesetzt()) {
            if ($aktion === 'erstpasswort' && $this->lokal()) {
                try {
                    if ($this->p('passwort') !== $this->p('passwort2')) {
                        throw new Hinweis('Die beiden Eingaben sind nicht gleich.');
                    }
                    $this->nb->setzeTechnikPasswort($this->p('passwort'));
                    $this->technikAnmelden();
                    $this->melden('ok', 'Das Passwort der Technik ist gesetzt.');
                } catch (Hinweis $e) {
                    $this->melden('fehler', $e->getMessage());
                }
            }
            $this->weiter('/technik');
        }

        if ($aktion === 'login') {
            $zeit = time();
            // Erst beide Bremsen, dann das Passwort: gebremst wird keins geprüft. Dieselbe Meldung für beide.
            if ($this->nb->gebremst('technik', $this->ip(), $zeit) || $this->nb->gesamtGebremst('technik', $this->geraet, $zeit)) {
                $this->melden('fehler', Ansicht::ANMELDUNG_GEBREMST_SATZ);
            } elseif ($this->nb->technikPasswortStimmt($this->p('passwort'))) {
                $this->nb->versucheLoeschen('technik', $this->ip());
                $this->nb->geraetMerken('technik', $this->geraet, $zeit);
                $this->technikAnmelden();
            } else {
                $this->nb->fehlversuch('technik', $this->ip(), $zeit);
                $this->melden('fehler', 'Das Passwort stimmt nicht.');
            }
            $this->weiter('/technik');
        }

        if (!$this->istTechnik()) {
            $this->melden('fehler', 'Melde dich bitte neu an.');
            $this->weiter('/technik');
        }

        if ($aktion === 'logout') {
            $this->nb->technikSitzungBeenden($this->keks(self::TECHNIK_KEKS));
            $this->keksSetzen(self::TECHNIK_KEKS, '', -1, '/technik');
            $this->weiter('/technik');
        }

        if ($aktion === 'sicherung') {
            $this->sicherungSenden();
            return;
        }

        try {
            $this->melden('ok', $this->technikSchritt($aktion));
        } catch (Hinweis $e) {
            if ($aktion === 'mail_server') {
                $ansicht = new Ansicht($this->nb, $this->jetzt, $this->formularSchutz());
                $ansicht->abgelehnt = $_POST;
                // Das Passwort steht nie wieder im Formular: das muss die Meldung sagen.
                echo $ansicht->technik($this->technikStand(), $this->basisAdresse() . '/', ['art' => 'fehler', 'text' => $e->getMessage()
                    . ($this->p('passwort') !== '' ? ' Gib auch das Passwort bitte noch einmal ein.' : '')]);
                return;
            }
            $this->melden('fehler', $e->getMessage());
        }
        $this->weiter('/technik');
    }

    /** Führt einen Schritt der Technik aus und gibt die Erfolgsmeldung zurück. */
    private function technikSchritt(string $aktion): string
    {
        switch ($aktion) {
            case 'leitung_passwort':
                if ($this->p('neu') !== $this->p('neu2')) {
                    throw new Hinweis('Die beiden neuen Eingaben sind nicht gleich.');
                }
                $this->nb->leitungPasswortNeu($this->p('neu'), $this->jetzt);
                return 'Das Passwort der Leitung ist neu gesetzt. Das alte gilt nicht mehr, alle Geräte der Leitung sind abgemeldet. Du bleibst angemeldet.';
            case 'technik_passwort':
                $this->bisherigesPasswortPruefen('technik', [$this->nb, 'technikPasswortStimmt']);
                if ($this->p('neu') !== $this->p('neu2')) {
                    throw new Hinweis('Die beiden neuen Eingaben sind nicht gleich.');
                }
                $this->neuesPasswortBremsen();
                $this->nb->setzeTechnikPasswort($this->p('neu'));
                $this->technikAnmelden();
                return 'Das Passwort der Technik ist geändert. Alle anderen Geräte der Technik sind abgemeldet.';
            case 'logo_hochladen':
                nb_logo_speichern($this->hochgeladeneDatei('logo', 'Das Logo', NB_LOGO_MAX_BYTES));
                $this->nb->technikVermerken('logo_hochgeladen', $this->jetzt);
                return 'Das Logo ist hochgeladen. Es steht jetzt oben auf jeder Seite.';
            case 'logo_entfernen':
                if (!nb_logo_entfernen()) {
                    throw new Hinweis('Es gibt kein hochgeladenes Logo.');
                }
                $this->nb->technikVermerken('logo_entfernt', $this->jetzt);
                return 'Das hochgeladene Logo ist entfernt.';
            case 'favicon_hochladen':
                $bild = nb_favicon_speichern($this->hochgeladeneDatei('favicon', 'Das Favicon', NB_FAVICON_MAX_BYTES));
                $this->nb->technikVermerken('favicon_hochgeladen', $this->jetzt);
                return 'Das Favicon ist hochgeladen. Es steht jetzt im Tab des Browsers. '
                    . ($bild['typ'] === 'image/png' && $bild['kante'] >= NB_FAVICON_HOME_MIN
                        ? 'Es ist auch das Symbol für den Home-Bildschirm am Handy.'
                        : 'Für den Home-Bildschirm am Handy braucht es ein PNG mit mindestens ' . NB_FAVICON_HOME_MIN . ' Bildpunkten.');
            case 'favicon_entfernen':
                if (!nb_favicon_entfernen()) {
                    throw new Hinweis('Es gibt kein Favicon.');
                }
                $this->nb->technikVermerken('favicon_entfernt', $this->jetzt);
                return 'Das Favicon ist entfernt.';
            case 'farben':
                $farben = [];
                foreach (array_keys(Notbetreuung::FARBEN) as $name) {
                    $farben[$name] = $this->p($name);
                }
                $this->nb->setzeFarben($farben, $this->jetzt);
                return 'Die Farben sind gespeichert und gelten jetzt auf allen Seiten.';
            case 'farben_zurueck':
                $this->nb->farbenZurueckstellen($this->jetzt);
                return 'Die Farben sind zurückgestellt.';
            case 'datenschutz':
                $this->nb->setzeDatenschutz($this->p('kontakt'), $this->p('hinweise'), $this->jetzt);
                return 'Gespeichert. Die Seite „Datenschutz“ zeigt die Angaben jetzt.';
            case 'ntfy_server':
                $this->nb->setzeNtfyServer($this->p('adresse'), $this->p('thema'), $this->p('schluessel'), $this->p('schluessel_entfernen') === '1', $this->jetzt);
                return $this->nb->ntfyEingerichtet()
                    ? 'Ntfy ist gespeichert. Ein- und ausschalten und den Text setzt die Leitung in ihren Einstellungen.'
                    : 'Ntfy ist ausgetragen. Es geht nichts mehr raus.';
            case 'ntfy_probe':
                $this->nb->ntfyProbe($this->jetzt);
                return 'Die Probe ist gesendet. Wer das Thema abonniert hat, sollte sie jetzt sehen.';
            case 'mail_server':
                $this->nb->setzeMailServer($this->p('server'), $this->p('port'), $this->p('art'), $this->p('benutzer'), $this->p('passwort'), $this->p('passwort_entfernen') === '1', $this->jetzt);
                return $this->nb->mailEingerichtet()
                    ? 'Mail ist gespeichert. Absender und Verteiler trägt die Leitung in ihren Einstellungen ein.'
                    : 'Mail ist ausgetragen. Es geht keine Mail mehr raus.';
            case 'mail_probe':
                $this->nb->mailProbe($this->jetzt);
                return 'Die Probe ist gesendet, an ' . $this->nb->mailAbsender() . '. Schau bitte nach, ob sie ankommt.';
            default:
                throw new Hinweis('Unbekannter Schritt.');
        }
    }

    /**
     * Der Pfad einer hochgeladenen Datei aus dem Formular. Name und Typ, die der
     * Browser mitschickt, zählen nicht; geprüft wird später der Inhalt.
     */
    private function hochgeladeneDatei(string $feld, string $was, int $max): string
    {
        $datei = $_FILES[$feld] ?? null;
        if (!is_array($datei) || !is_int($datei['error'] ?? null) || $datei['error'] === UPLOAD_ERR_NO_FILE) {
            throw new Hinweis('Wähl bitte eine Bild-Datei aus.');
        }
        if ($datei['error'] === UPLOAD_ERR_INI_SIZE || $datei['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw new Hinweis('Die Datei ist zu groß. ' . $was . ' darf höchstens ' . nb_groesse($max) . ' haben.');
        }
        $pfad = $datei['tmp_name'] ?? '';
        if ($datei['error'] !== UPLOAD_ERR_OK || !is_string($pfad) || !is_uploaded_file($pfad)) {
            throw new Hinweis('Das Hochladen hat nicht geklappt. Versuch es bitte noch einmal.');
        }
        return $pfad;
    }

    /** Vorsilbe der Ordner für die Datensicherung im Daten-Ordner. */
    public const SICHERUNG_ORDNER = 'nb-sicherung-';
    /** Ein Ordner der Datensicherung, der so viele Sekunden alt ist, ist ein Rest und wird beim nächsten Abruf entfernt. */
    public const SICHERUNG_REST_SEKUNDEN = 3600;

    /**
     * Die Datensicherung als Download. Die Kopie entsteht in einem eigenen,
     * frischen Ordner im Daten-Ordner der App (nicht im Temp-Ordner des
     * Systems, den andere Dienste mitlesen könnten) und wird nach dem Senden
     * wieder entfernt (die einzige Stelle, an der die App selbst etwas
     * wegräumt): im finally und zusätzlich beim Beenden des Skripts, auch wenn
     * der Browser den Download abbricht (ignore_user_abort). Reste eines
     * hart abgebrochenen Laufs, älter als SICHERUNG_REST_SEKUNDEN, räumt der
     * nächste Abruf weg. Jeder Abruf steht im Verlauf der Technik, den auch die
     * Leitung sieht.
     */
    private function sicherungSenden(): void
    {
        ignore_user_abort(true);
        $daten = nb_daten_ordner();
        $ordnerEntfernen = static function (string $ordner): void {
            foreach (glob($ordner . '/*') ?: [] as $rest) {
                @unlink($rest);
            }
            @rmdir($ordner);
        };
        foreach (glob($daten . '/' . self::SICHERUNG_ORDNER . '*', GLOB_ONLYDIR) ?: [] as $alt) {
            $zeit = @filemtime($alt);
            if ($zeit !== false && $zeit < time() - self::SICHERUNG_REST_SEKUNDEN) {
                $ordnerEntfernen($alt);
            }
        }
        $ordner = $daten . '/' . self::SICHERUNG_ORDNER . bin2hex(random_bytes(8));
        if (!mkdir($ordner, 0700)) {
            throw new RuntimeException('Der Ordner für die Datensicherung lässt sich nicht anlegen.');
        }
        $datei = $ordner . '/sicherung.sqlite';
        $aufraeumen = static function () use ($ordner, $ordnerEntfernen): void {
            if (is_dir($ordner)) {
                $ordnerEntfernen($ordner);
            }
        };
        register_shutdown_function($aufraeumen);
        try {
            $this->nb->sicherungSchreiben($datei);
            $this->nb->technikVermerken('sicherung', $this->jetzt);
            $groesse = filesize($datei);
            header('Content-Type: application/vnd.sqlite3');
            header('Content-Disposition: attachment; filename="notbetreuung-sicherung-' . $this->jetzt->format('Y-m-d-Hi') . '.sqlite"');
            header('Cache-Control: no-store, private, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
            if ($groesse !== false) {
                header('Content-Length: ' . $groesse);
            }
            readfile($datei);
        } finally {
            $aufraeumen();
        }
    }
}
