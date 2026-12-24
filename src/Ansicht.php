<?php
// Die Seiten als HTML. Jede Ausgabe von Daten läuft durch e().

declare(strict_types=1);

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

final class Ansicht
{
    use AnsichtAdmin;
    use AnsichtEltern;
    use AnsichtTechnik;

    private Notbetreuung $nb;
    private DateTimeImmutable $jetzt;
    private string $schutz;

    /** @var array<string,mixed> ein gerade abgelehntes Formular: seine Felder stehen wieder da (eingabe) */
    public array $abgelehnt = [];

    /** Der Wert eines Felds: aus dem gerade abgelehnten Formular $aktion, sonst der gespeicherte. */
    private function eingabe(string $aktion, string $feld, string $gespeichert): string
    {
        $wert = ($this->abgelehnt['aktion'] ?? '') === $aktion ? ($this->abgelehnt[$feld] ?? null) : null;
        return is_string($wert) ? $wert : $gespeichert;
    }

    public function __construct(Notbetreuung $nb, DateTimeImmutable $jetzt, string $schutz)
    {
        $this->nb = $nb;
        $this->jetzt = $jetzt;
        $this->schutz = $schutz;
        self::titelSetzen($nb->titel());
    }

    // -------------------------------------------------------------- Rahmen

    /**
     * Stand der eigenen Farben der Technik (Web::start setzt ihn je Anfrage);
     * null = keine eigenen Farben, die Seite bindet dann nur app.css ein.
     */
    private static ?int $farbenStand = null;

    public static function farbenSetzen(?int $stand): void
    {
        self::$farbenStand = $stand;
    }

    /** Der Titel der App (Überschrift und Tab); die Leitung ändert ihn in den Einstellungen, Web::start setzt ihn je Anfrage. */
    private static string $titel = Notbetreuung::TITEL_VORGABE;

    public static function titelSetzen(string $titel): void
    {
        self::$titel = $titel === '' ? Notbetreuung::TITEL_VORGABE : $titel;
    }

    /** Die Links unten auf jeder Seite: Adresse => Text. */
    public const FUSS_LINKS = ['/datenschutz' => 'Datenschutz', '/impressum' => 'Impressum'];

    /** Der Quellcode der App: ein Link nach außen, unten auf jeder Seite (nur ein Link, nichts wird geladen). */
    public const QUELLCODE = 'https://github.com/Gegenschuss/kita-ampel';

    /**
     * Unten auf jeder Seite (auch der gesperrten) die Links „Datenschutz“ und
     * „Impressum“, dahinter fest der Link zum Quellcode (ohne Namen davor).
     * $hier: die Adresse der Seite selbst (/datenschutz oder
     * /impressum); auf sich selbst verlinkt sie nicht.
     */
    private static function rahmen(string $titel, string $inhalt, string $klasse = '', string $skript = '', string $hier = '', bool $leitungApp = false): string
    {
        $fuss = [];
        foreach (self::FUSS_LINKS as $adresse => $text) {
            if ($adresse !== $hier) {
                $fuss[] = '<a href="' . $adresse . '">' . $text . '</a>';
            }
        }
        $fuss[] = self::linkNachAussen(self::QUELLCODE, 'Quellcode auf GitHub');
        return '<!doctype html>' . "\n"
            . '<html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow, noarchive">'
            . '<meta name="referrer" content="no-referrer">'
            . '<title>' . e($titel) . '</title>'
            . self::symbole($leitungApp)
            . '<link rel="stylesheet" href="/app.css">'
            . (self::$farbenStand !== null ? '<link rel="stylesheet" href="/farben.css?v=' . self::$farbenStand . '">' : '')
            . ($skript !== '' ? '<script src="' . e($skript) . '" defer></script>' : '')
            . '</head><body' . ($klasse !== '' ? ' class="' . e($klasse) . '"' : '') . '>'
            . '<div class="haus"><div class="haus-innen">' . self::logo() . '</div></div>'
            . '<main>' . $inhalt . '</main>'
            . '<footer class="seiten-fuss">' . implode(' · ', $fuss) . '</footer>'
            . '<div class="haus-fuss" aria-hidden="true"></div>'
            . '</body></html>' . "\n";
    }

    /**
     * Die Zeilen im Kopf für das Favicon (nur, wenn die Technik eins
     * hochgeladen hat): rel="icon" mit der Adresse zum Format, beim PNG mit
     * sizes; ein PNG ab NB_FAVICON_HOME_MIN zusätzlich als apple-touch-icon.
     * $leitungApp: die Seiten unter /admin nennen dazu das Manifest der Leitung.
     */
    private static function symbole(bool $leitungApp): string
    {
        $html = '';
        $favicon = nb_favicon();
        if ($favicon !== null) {
            $html .= $favicon['typ'] === 'image/png'
                ? '<link rel="icon" type="image/png" sizes="' . $favicon['kante'] . 'x' . $favicon['kante'] . '" href="' . e($favicon['adresse']) . '">'
                : '<link rel="icon" type="image/x-icon" href="' . e($favicon['adresse']) . '">';
            if ($favicon['home']) {
                $html .= '<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=' . e($favicon['stand']) . '">';
            }
        }
        if ($leitungApp) {
            $html .= '<link rel="manifest" href="/admin/app.webmanifest">';
        }
        return $html;
    }

    /**
     * Das Logo (hochgeladen oder aus dem Ordner der Kita; Bildtext = Name der
     * Kita), unter der festen Adresse /logo.png (Web::logoAusliefern). Ohne Logo nichts.
     */
    private static function logo(): string
    {
        $kita = nb_kita();
        if ($kita['logo'] === null) {
            return '';
        }
        return '<img class="logo" src="' . e($kita['logo']['adresse']) . '" width="' . $kita['logo']['breite'] . '" height="' . $kita['logo']['hoehe'] . '"'
            . ' alt="' . e($kita['name']) . '">';
    }

    /** Eine Seite nur mit Überschrift und einem Satz (Startseite, Fehler). */
    public static function schlicht(string $titel, string $text): string
    {
        return self::rahmen(
            $titel,
            '<header class="kopf"><h1>' . e($titel) . '</h1></header><section class="karte"><p>' . e($text) . '</p></section>'
        );
    }

    private static function meldung(?array $meldung): string
    {
        if ($meldung === null) {
            return '';
        }
        $art = $meldung['art'] === 'ok' ? 'ok' : 'fehler';
        return '<p class="meldung ' . $art . '" role="status">' . e((string) $meldung['text']) . '</p>';
    }

    /**
     * @param array<string,string|int> $felder versteckte Felder
     * @param bool $datei true: das Formular schickt eine Datei mit
     */
    private function form(string $ziel, array $felder, string $innen, string $klasse = 'reihe', bool $datei = false): string
    {
        $html = '<form method="post" action="' . e($ziel) . '" class="' . e($klasse) . '"' . ($datei ? ' enctype="multipart/form-data"' : '') . '>'
            . '<input type="hidden" name="schutz" value="' . e($this->schutz) . '">';
        foreach ($felder as $name => $wert) {
            $html .= '<input type="hidden" name="' . e((string) $name) . '" value="' . e((string) $wert) . '">';
        }
        return $html . $innen . '</form>';
    }

    private static function knopf(string $text, string $klasse = ''): string
    {
        return '<button type="submit" class="knopf' . ($klasse !== '' ? ' ' . e($klasse) : '') . '">' . e($text) . '</button>';
    }

    /**
     * Der Satz der Fragen und Antworten zu den sicheren Plätzen. Für die
     * Eltern ohne die Wörter „sicherer Platz“ und „Notplatz“: die sicheren
     * Plätze sind die, die gleich beim Auslösen vergeben werden.
     *
     * @param array<string,int> $zahlen Bereich (Anzeige) => höchstens so viele sichere Plätze
     */
    private static function sicherSatz(array $zahlen): string
    {
        $werte = array_values(array_unique(array_values($zahlen)));
        if (count($werte) === 1) {
            $n = (int) $werte[0];
            if ($n === 1) {
                return 'Einer davon wird gleich beim Auslösen vergeben, die übrigen sind freie Plätze.';
            }
            return $n === 0
                ? 'Zurzeit wird beim Auslösen kein Platz gleich vergeben: alle Plätze sind freie Plätze.'
                : 'Bis zu ' . $n . ' davon werden gleich beim Auslösen vergeben, die übrigen sind freie Plätze. '
                    . 'Gibt es an einem Tag ' . $n . ' Plätze oder weniger, werden alle Plätze gleich beim Auslösen vergeben.';
        }
        return 'Gleich beim Auslösen vergeben werden davon ' . self::sicherJeBereich($zahlen, true) . ', die übrigen sind freie Plätze. '
            . 'Gibt es an einem Tag nicht mehr Plätze, werden alle Plätze gleich beim Auslösen vergeben.';
    }

    /**
     * „6 für U3 und 10 für Ü3“, mit $bisZu „bis zu 6 für U3 und keine für Ü3“.
     *
     * @param array<string,int> $zahlen Bereich (Anzeige) => Zahl
     */
    private static function sicherJeBereich(array $zahlen, bool $bisZu = false): string
    {
        $teile = [];
        foreach ($zahlen as $name => $n) {
            $teile[] = ($bisZu ? ((int) $n === 0 ? 'keine' : 'bis zu ' . (int) $n) : (string) (int) $n) . ' für ' . $name;
        }
        return implode(' und ', $teile);
    }

    /**
     * Der Satz der Hilfe beim Auslösen zu den sicheren Plätzen.
     *
     * @param array<string,int> $zahlen Bereich (Anzeige) => höchstens so viele sichere Plätze
     */
    private static function sicherHilfe(array $zahlen): string
    {
        $werte = array_values(array_unique(array_values($zahlen)));
        if (count($werte) === 1) {
            $n = (int) $werte[0];
            if ($n === 1) {
                return 'Sicher ist nur 1 Platz, der Rest sind freie Notplätze.';
            }
            return $n === 0
                ? 'Zurzeit gibt es keine sicheren Plätze: alle Plätze sind freie Notplätze.'
                : 'Bis ' . $n . ' Plätze sind alle Plätze sicher; darüber sind ' . $n . ' sicher und der Rest sind freie Notplätze.';
        }
        return 'Sicher sind höchstens ' . self::sicherJeBereich($zahlen) . ', der Rest sind freie Notplätze.';
    }

    /** Der Hinweis beim Auslösen eines Bereichs mit höchstens $n sicheren Plätzen. */
    private static function sicherHinweis(int $n): string
    {
        if ($n === 1) {
            return 'Nur 1 Platz ist ein sicherer Platz, der Rest sind Notplätze.';
        }
        return $n === 0
            ? 'Zurzeit gibt es keine sicheren Plätze: alle Plätze sind Notplätze.'
            : 'Bis ' . $n . ' Plätze sind alle Plätze sichere Plätze; darüber sind ' . $n . ' sicher und der Rest Notplätze.';
    }

    private static function marke(string $stand): string
    {
        $texte = [
            'sicher' => 'sicherer Platz',
            'not' => 'Notplatz',
            'abgegeben' => 'Platz abgegeben',
            'gestrichen' => 'nicht erschienen',
            'weggefallen' => 'Platz gestrichen',
            'abwesend' => 'abwesend',
            'ohne' => 'ohne Platz',
            'angemeldet' => 'angemeldet', // für einen freien Platz
        ];
        return '<span class="marke ' . e($stand) . '">' . e($texte[$stand] ?? $stand) . '</span>';
    }

    /**
     * Die Marke auf der Eltern-Seite: Eltern sehen keinen Unterschied zwischen
     * sicherem Platz und Notplatz, beide heißen „hat einen Platz“ und sehen
     * gleich aus (grün). Alles andere wie marke(); die Leitung nutzt marke().
     */
    private static function markeEltern(string $stand): string
    {
        if ($stand === 'sicher' || $stand === 'not') {
            return '<span class="marke sicher">hat einen Platz</span>';
        }
        return self::marke($stand);
    }

    /**
     * Die Ampel: drei Lichter, eines leuchtet. Die Farbe steht immer auch als
     * Wort in der Überschrift, die Lichter selbst sind nur Schmuck.
     */
    private static function ampel(string $farbe, string $text, string $zusatz = '', string $hilfe = ''): string
    {
        $namen = ['rot' => 'Rot', 'gelb' => 'Gelb', 'gruen' => 'Grün'];
        $farbe = isset($namen[$farbe]) ? $farbe : 'gruen';
        $lichter = '';
        foreach (array_keys($namen) as $licht) {
            $lichter .= '<span class="licht ' . $licht . ($licht === $farbe ? ' an' : '') . '"></span>';
        }
        return '<section class="karte ampel ' . $farbe . '">'
            . '<div class="lichter" aria-hidden="true">' . $lichter . '</div>'
            . '<div class="ampeltext">' . $hilfe . '<h2>Ampel auf ' . $namen[$farbe] . '</h2><p>' . e($text) . '</p>' . $zusatz . '</div>'
            . '</section>';
    }

    /** $eltern: für sie endet auch ein wieder geöffneter Tag um 24 Uhr, danach ändert nur noch die Leitung. */
    private function statusText(array $tag, bool $eltern = false): string
    {
        $status = (string) $tag['status'];
        if ($status === 'offen') {
            if ((string) ($tag['wieder_offen_am'] ?? '') === '') {
                return 'offen bis ' . $this->nb->schliesszeit() . ' Uhr';
            }
            if ($eltern && $this->nb->schliesstAm($tag) > (string) $tag['datum'] . ' 24') {
                return 'wieder geöffnet, offen bis 24 Uhr';
            }
            return 'wieder geöffnet, offen bis ' . nb_wann($this->nb->schliesstAm($tag), $this->jetzt->format('Y-m-d'), false);
        }
        if ($status === 'gesperrt') {
            return 'von der Leitung gesperrt';
        }
        return 'geschlossen';
    }

    private static function schrittText(array $eintrag): string
    {
        $aktion = (string) $eintrag['aktion'];
        if ($aktion === 'weitergabe') {
            return 'Platz direkt weitergegeben';
        }
        if ($aktion === 'erhalten') {
            return 'Platz direkt bekommen';
        }
        if ($aktion === 'abgabe') {
            return 'Platz abgegeben';
        }
        if (Notbetreuung::tauschTeil($aktion) !== null) {
            return 'Platz getauscht';
        }
        if ($aktion === 'streichen') {
            return 'nicht erschienen, gestrichen';
        }
        $sicherzahl = Notbetreuung::sicherTeile($aktion);
        if ($sicherzahl !== null) {
            return 'Art des Platzes geändert (sichere Plätze von ' . $sicherzahl['von'] . ' auf ' . $sicherzahl['auf'] . ')';
        }
        $reduziert = Notbetreuung::reduziertTeile($aktion);
        if ($reduziert !== null) {
            return 'Platz gestrichen, weil Personal fehlt (Plätze von ' . $reduziert['von'] . ' auf ' . $reduziert['auf'] . ' reduziert)';
        }
        if ($aktion === 'vergabe') {
            return 'freien Platz bei der Vergabe bekommen';
        }
        return (string) $eintrag['vorher'] === '' ? 'Notplatz belegt' : 'Platz wieder genommen';
    }

    private static function werText(string $wer): string
    {
        return $wer === 'leitung' ? 'Leitung' : 'Eltern';
    }

    /** Name einer Art der Vergabe, wie ihn die Leitung in den Einstellungen sieht. */
    private static function artName(string $art): string
    {
        return ['sofort' => 'Sofort', 'losen' => 'Losen', 'reihe' => 'Der Reihe nach'][$art] ?? 'Sofort';
    }

    /**
     * Die IP hinter einem Schritt der Eltern, nur für die Leitung: „· IP …“.
     * Ohne IP (Leitung, ältere Einträge, nach IP_TAGE Tagen): nichts. Kein
     * Hinweis auf mehrere Kinder je IP.
     */
    private function ipText($ip): string
    {
        return is_string($ip) && $ip !== '' ? ' <span class="ip">· IP ' . e($ip) . '</span>' : '';
    }

    /**
     * Verlauf mehrerer Tage (U3 und Ü3) als Liste, neueste zuerst.
     * Nur für die Seite „Tag“ der Leitung, nie für die Eltern-Seite.
     *
     * @param array<int,array<string,mixed>> $tage
     * @param callable $darfZurueck function(array $eintrag, array $tag): bool
     */
    private function verlaufListe(array $tage, string $ziel, array $felder, callable $darfZurueck): string
    {
        $alle = [];
        foreach ($tage as $tag) {
            foreach ($this->nb->verlauf((int) $tag['id']) as $eintrag) {
                $eintrag['_tag'] = $tag;
                $alle[] = $eintrag;
            }
        }
        usort($alle, static function (array $a, array $b): int {
            return (int) $b['id'] <=> (int) $a['id'];
        });
        if (count($alle) === 0) {
            return '<p class="leise">Noch keine Änderungen.</p>';
        }
        $html = '<ul class="verlauf">';
        foreach ($alle as $eintrag) {
            if (($eintrag['teil'] ?? false) === true) {
                continue; // der zweite Teil eines Weitergebens oder Reduzierens steht im Eintrag davor
            }
            $zurueck = (int) $eintrag['zurueck'] === 1;
            $html .= '<li' . ($zurueck ? ' class="zurueck"' : '') . '>'
                . '<span class="zeit">' . e(nb_schrittzeit((string) $eintrag['zeit'], (string) $eintrag['_tag']['datum'])) . '</span> ';
            if (isset($eintrag['sicherzahl'])) {
                $r = $eintrag['sicherzahl'];
                $html .= '<span class="was">Sichere Plätze von ' . (int) $r['von'] . ' auf ' . (int) $r['auf'] . ' geändert, '
                    . ((int) $r['auf'] < (int) $r['von'] ? 'statt des sicheren Platzes jetzt ein Notplatz: ' : 'statt des Notplatzes jetzt ein sicherer Platz: ')
                    . implode(', ', array_map(static function (array $k): string {
                        return '<strong>' . e((string) $k['name']) . '</strong> (' . e((string) $k['gruppe']) . ')';
                    }, $r['kinder']));
            } elseif (isset($eintrag['reduziert'])) {
                $r = $eintrag['reduziert'];
                $html .= '<span class="was">Plätze von ' . (int) $r['von'] . ' auf ' . (int) $r['auf'] . ' reduziert, weil Personal fehlt: '
                    . implode(', ', array_map(static function (array $k): string {
                        return '<strong>' . e((string) $k['name']) . '</strong> (' . e((string) $k['gruppe'])
                            . ($k['art'] === 'sicher' ? ', sicherer Platz' : ', Notplatz') . ')';
                    }, $r['kinder']));
            } elseif (isset($eintrag['tausch'])) {
                $t = $eintrag['tausch'];
                $html .= '<span class="was">Platz getauscht: <strong>' . e(nb_kindname($eintrag)) . '</strong> ('
                    . e((string) $eintrag['gruppe']) . ') gibt den Platz an <strong>' . e((string) $t['an_name']) . '</strong> ('
                    . e((string) $t['an_gruppe']) . ') und bekommt dafür dessen Platz am ' . e(self::tagKurz((string) $t['datum']));
            } elseif (isset($eintrag['an_name'])) {
                $html .= '<span class="was">Platz direkt weitergegeben von <strong>' . e(nb_kindname($eintrag)) . '</strong> ('
                    . e((string) $eintrag['gruppe']) . ') an <strong>' . e((string) $eintrag['an_name']) . '</strong> ('
                    . e((string) $eintrag['an_gruppe']) . ')';
            } else {
                $html .= '<span class="was"><strong>' . e(nb_kindname($eintrag)) . '</strong> (' . e((string) $eintrag['gruppe']) . '): '
                    . e(self::schrittText($eintrag));
            }
            $wer = (string) $eintrag['aktion'] === 'vergabe' ? 'Vergabe' : self::werText((string) $eintrag['wer']);
            $html .= ' <span class="leise">· ' . e($wer) . '</span></span>'
                . $this->ipText($eintrag['ip'] ?? null);
            if ($zurueck) {
                $html .= ' <span class="leise">zurückgenommen ('
                    . e(self::werText((string) $eintrag['zurueck_wer'])) . ', '
                    . e(nb_schrittzeit((string) $eintrag['zurueck_zeit'], (string) $eintrag['_tag']['datum'])) . ')</span>'
                    . $this->ipText($eintrag['zurueck_ip'] ?? null);
            } elseif ($darfZurueck($eintrag, $eintrag['_tag'])) {
                $html .= $this->form(
                    $ziel,
                    $felder + ['aktion' => 'zurueck', 'verlauf_id' => (int) $eintrag['id']],
                    self::knopf('Rückgängig', 'klein zweit'),
                    'inline'
                );
            }
            $html .= '</li>';
        }
        return $html . '</ul>';
    }

    // ------------------------------------------------- Datenschutz
    //
    // Die Seite „Datenschutz“: in einfachen Worten, per Du, was die App
    // speichert, wer es sieht und wann es gelöscht wird. Jede Angabe ist im Code
    // nachgesehen; Fristen und Zahlen kommen aus den Konstanten. Ohne Link, ohne
    // Anmeldung, kein Formular, kein Cookie. Aus der Datenbank kommen nur die
    // zwei Texte, die die Technik einträgt, als reiner Text; keine Namen, Zahlen oder Tage.
    // Wer hier etwas ändert, prüft es zuerst am Code (tests/test_datenschutz.php).

    /**
     * Die Sicherungen. Die App hat keine eigene nächtliche
     * Sicherung (Merker-Datei keine-nachtsicherung im Code der App).
     * - Die 2 Tage der Kopie vor einem Update sind KOPIE_TAGE + 1 aus
     *   server/remote/server-einrichten.sh: der erste nächtliche Lauf, an dem die
     *   Kopie älter als KOPIE_TAGE Tage ist, löscht sie, also spätestens nach
     *   KOPIE_TAGE + 1 Tagen. Ändert sich die eine Zahl, ändert sich die andere mit.
     *   tests/test_datenschutz.php vergleicht beide.
     * - Die 7 Tage sind das Backup beim Anbieter des Servers (täglich, 7 Sicherungen),
     *   das der Auftraggeber für den ganzen Server von Hand einschaltet;
     *   kein Skript stellt die Zahl ein oder prüft sie.
     */
    public const SICHERUNG_SATZ = 'Die App legt keine eigene regelmäßige Sicherung an. '
        . 'Nur vor einem Update der App entsteht eine Kopie der Daten; sie wird spätestens nach 2 Tagen gelöscht. '
        . 'Der Server, also der Rechner, auf dem die App läuft, wird jeden Tag als Ganzes vom Anbieter des Servers gesichert; '
        . 'jede dieser Sicherungen wird nach 7 Tagen überschrieben. '
        . 'In der Kopie und in diesen Sicherungen steht alles, was zu der Zeit gespeichert war, auch die IP-Adressen. '
        . 'Was in der App gelöscht ist, kann dort also noch so lange liegen.';

    /** Ohne Angabe der Leitung im Feld „Verantwortlich und Kontakt“. */
    public const VERANTWORTLICH_LEER = 'Verantwortlich ist deine Kita. Frag die Leitung.';

    /**
     * Die KI hat nur beim Bauen geholfen; nach außen gehen nur die Mitteilung
     * über Ntfy (src/Ntfy.php) und die Mail an die Verteiler (src/Mail.php). Wahr hält
     * es tests/test_datenschutz.php („Kein Aufruf nach außen“): kommt im Code von src/,
     * bin/ oder public/ ein weiterer dazu, wird er rot.
     */
    /** Der feste Betreff der Mail bei Rot in Worten, für FAQ und Einstellungen. */
    public const MAIL_BETREFF_SATZ = '„Notbetreuung“ und das Datum des roten Tages, zum Beispiel „Notbetreuung 08.12.2026“. '
        . 'Sind mehrere Tage auf einmal rot, steht der erste bis letzte Tag darin, zum Beispiel „Notbetreuung 08.12. bis 10.12.2026“.';

    public const KI_SATZ = 'Beim Programmieren der App hat eine KI geholfen. Die App selbst nutzt keine KI. Nach außen schickt sie nur zweierlei: bei Rot eine kurze Mitteilung über Ntfy, wenn die Leitung das eingeschaltet hat, und eine Mail an die Verteiler der Kita, wenn die Leitung sie eingetragen hat. Darin stehen nur der Text der Leitung, Datum, Bereich und Abholzeit und in der Mail ein Link, nichts von dem, was du hier eingibst. An einen KI-Anbieter geht nichts.';


    /**
     * Ein Abschnitt der Seite (alles reiner Text).
     *
     * @param array<int,string|array<int,string>> $teile ein Text = ein Absatz, eine Liste von Texten = eine Liste mit Punkten
     */
    private static function abschnitt(string $titel, array $teile): string
    {
        $html = '<section class="karte datenschutz"><h2>' . e($titel) . '</h2>';
        foreach ($teile as $teil) {
            if (is_array($teil)) {
                $html .= '<ul class="punkte">';
                foreach ($teil as $punkt) {
                    $html .= '<li>' . e($punkt) . '</li>';
                }
                $html .= '</ul>';
            } else {
                $html .= '<p>' . e($teil) . '</p>';
            }
        }
        return $html . '</section>';
    }

    /**
     * Wer die App gebaut hat oder sich um sie kümmert: nur der eigene Satz der Kita
     * (GEBAUT in kita.txt). Ohne ihn steht dort nichts, auch kein Name; im Code steht keiner.
     *
     * @return array<int,string>
     */
    private static function gebautSaetze(): array
    {
        $kitaSatz = nb_kita()['gebaut'];
        return $kitaSatz === '' ? [] : [$kitaSatz];
    }

    /** Ein Text der Leitung als reiner Text mit Zeilenumbrüchen (kein HTML, keine Links). */
    private static function leitungText(string $text): string
    {
        return '<p class="leitung-text">' . str_replace("\n", '<br>', e($text)) . '</p>';
    }

    /** Der Stichtag fürs Löschen in Worten ("1. August"), aus Notbetreuung::KITA_JAHR_BEGINN. */
    public static function stichtag(): string
    {
        $teile = explode(' ', nb_datum_lang('2000-' . Notbetreuung::KITA_JAHR_BEGINN));
        return $teile[1] . ' ' . $teile[2];
    }

    /** Der Absatz der Datenschutz-Seite zu den Löschungen (Stichtag und Zahlen aus den Konstanten). */
    public static function loeschSatz(): string
    {
        $aufheben = Notbetreuung::AUFHEBEN_TAGE;
        return 'Plätze, Anmeldungen, Abwesenheiten und die Liste der Schritte eines Tages '
            . '(wer wann einen Platz bekommen, abgegeben, genommen oder weitergegeben hat) bleiben bis zum Ende des Kita-Jahres gespeichert. '
            . 'So lässt sich nachrechnen, ob die Plätze fair verteilt wurden. '
            . 'Das neue Kita-Jahr beginnt am ' . self::stichtag() . ': Dann löscht die App von selbst alles aus dem alten Kita-Jahr. '
            . 'Tage aus den letzten ' . $aufheben . ' Tagen löscht sie erst, wenn sie älter als ' . $aufheben . ' Tage sind. '
            . 'Danach bleiben je Kind nur der Zähler und das Datum des letzten Platzes. '
            . 'Kommentare löscht die App schon ' . $aufheben . ' Tage nach dem Tag, zu dem sie gehören. '
            . 'Verlässt ein Kind die Kita, löscht die Leitung es ganz. '
            . 'In den Sicherungen (siehe unten) kann Gelöschtes noch einige Tage liegen.';
    }

    /** Der kurze Satz bei „Letzte Tage“ (Stichtag und Zahl aus den Konstanten). */
    public static function alteTageSatz(): string
    {
        return 'Tage aus dem alten Kita-Jahr löscht die App am ' . self::stichtag() . ' von selbst, frühestens wenn sie älter als '
            . Notbetreuung::AUFHEBEN_TAGE . ' Tage sind. Die Zähler der Kinder bleiben.';
    }

    /** Hilfe „Admin-Passwort ändern“: die Gesamtbremse (Zahlen aus den Konstanten). */
    public static function gesamtbremseSatz(): string
    {
        return 'Nach ' . Notbetreuung::BREMSE_VERSUCHE . ' falschen Versuchen muss ein Gerät ' . Notbetreuung::BREMSE_MINUTEN . ' Minuten warten; '
            . 'gibt es in dieser Zeit ' . Notbetreuung::GESAMT_VERSUCHE . ' falsche Versuche von allen Geräten zusammen, warten alle Geräte, '
            . 'auf denen sich in den letzten ' . Notbetreuung::GERAETE_TAGE . ' Tagen niemand als Leitung angemeldet hat.';
    }

    /** Seite „Datenschutz“: die gemerkten Geräte von Leitung und Technik (Zahlen aus den Konstanten). */
    public static function geraeteSatz(): string
    {
        return 'Meldet sich die Leitung oder die Technik an, merkt sich die App das Gerät, damit es auch dann hereinkommt, wenn Fremde gerade viele Passwörter ausprobieren. '
            . 'Gespeichert wird nicht die Nummer aus dem Cookie „Schutz der Formulare“, sondern nur eine daraus berechnete, die sich nicht zurückrechnen lässt, '
            . 'höchstens ' . Notbetreuung::GERAETE_MAX . ' Geräte für die Leitung und ' . Notbetreuung::GERAETE_MAX . ' für die Technik. '
            . 'Hat sich auf einem Gerät ' . Notbetreuung::GERAETE_TAGE . ' Tage niemand angemeldet, löscht die App es.';
    }

    /**
     * Lizenz und Quelltext: die EUPL zählt das Bereitstellen über das Netz als Weitergabe; so
     * findet jede Person, die die App nutzt, den Quelltext. Nur Text, kein Link nach außen.
     */
    public const LIZENZ_SATZ = 'Die App ist freie Software unter der Lizenz EUPL-1.2. Den Quelltext findest du unter ' . self::QUELLCODE . '.';

    public function datenschutz(): string
    {
        $ipTage = Notbetreuung::IP_TAGE;
        $aufheben = Notbetreuung::AUFHEBEN_TAGE;
        $versuche = Notbetreuung::VERSUCHE_STUNDEN;
        $keksTage = Web::KEKS_TAGE;
        $leitungStunden = Notbetreuung::SITZUNG_STUNDEN;
        $technikStunden = Notbetreuung::TECHNIK_SITZUNG_STUNDEN;

        $inhalt = '<header class="kopf"><h1>Datenschutz</h1></header>'
            . '<p class="seite-zweck">Hier steht in einfachen Worten, was diese App speichert, wer es sieht und wann es gelöscht wird.</p>';

        $inhalt .= self::abschnitt('Wofür die App da ist', [
            'Wenn die Kita nicht alle Kinder betreuen kann, verteilt die App die Plätze der Notbetreuung fair. '
            . 'Du siehst hier, ob dein Kind einen Platz hat, und kannst einen Platz abgeben oder nehmen.',
        ]);

        $inhalt .= self::abschnitt('Was über dein Kind gespeichert ist', [[
            'Der Vorname und die Gruppe.',
            'Heißen zwei Kinder gleich, ein kurzer Zusatz, den die Leitung einträgt, zum Beispiel ein Buchstabe.',
            'An welchen Tagen es einen Platz hatte, ihn abgegeben, weitergegeben, getauscht oder genommen hat, für welchen freien Platz es angemeldet war, '
            . 'wie oft es schon einen Platz hatte und wann zuletzt. Das braucht die App, um fair zu verteilen.',
            'Ein offenes Angebot zum Tauschen: welches Kind seinen Platz an welchem Tag gegen den Platz welches Kindes an welchem Tag tauschen möchte, '
            . 'bis es angenommen, abgelehnt oder zurückgezogen ist oder nicht mehr gilt.',
            'An welchen Tagen es nicht da ist: nur von wann bis wann, ohne Grund.',
        ],
            'Nicht gespeichert werden: Nachname, Geburtstag, Adresse, Telefonnummer, E-Mail-Adresse und Angaben zur Gesundheit.',
        ]);

        // Die Fehlversuche löscht die App einmal am Tag (auf dem Server per Zeitplan) und bei jedem neuen Fehlversuch.
        $inhalt .= self::abschnitt('Was über dich gespeichert ist', [
            'Du hast kein Konto, und die App kennt deinen Namen nicht. Welches Kind du ausgewählt hast, merkt sich nur dein Gerät.',
            'Bei jedem Schritt auf der Eltern-Seite (Platz abgeben, nehmen, weitergeben oder tauschen, für einen freien Platz anmelden, etwas zurücknehmen, '
            . 'einen Kommentar schreiben) speichert die App die Uhrzeit und die IP-Adresse. '
            . 'Das ist die Adresse deines Internet-Anschlusses, zum Beispiel deines WLANs zu Hause oder deines Handy-Netzes. '
            . 'Nur die Leitung sieht sie. Nach ' . $ipTage . ' Tagen löscht die App die IP-Adresse von selbst. Der Schritt selbst bleibt stehen, bis der Tag gelöscht wird.',
            'Gibt jemand ein falsches Passwort, einen falschen Link oder einen Vornamen ein, den es nicht gibt, merkt sich die App die IP-Adresse und die Uhrzeit, ebenso, wenn Leitung oder Technik ihr Passwort ändern. '
            . 'So bremst sie alle, die Passwörter oder Links ausprobieren. '
            . 'Einträge, die älter als ' . $versuche . ' Stunden sind, löscht sie von selbst: einmal am Tag und bei jedem neuen falschen Versuch.',
            self::geraeteSatz(),
        ]);

        $inhalt .= self::abschnitt('Der Link des Tages', [
            'Die Eltern-Seite öffnet sich nur mit dem geheimen Link, den die Leitung verschickt. Ein Link gilt für seinen Tag, der für morgen schon am Tag davor; '
            . 'sind mehrere Tage hintereinander rot, auch über ein Wochenende, gilt er bis zum letzten davon.',
            'Springt die Ampel auf Rot, schickt die App den Link per Mail an den Verteiler der Eltern, wenn die Leitung ihn eingetragen hat; das Team bekommt eine eigene Mail ohne diesen Link. '
            . 'Die App kennt dafür nur die Adressen der Verteiler, nicht deine. In der Mail stehen der Text der Leitung, das Datum, der Bereich, die Abholzeit, wenn die Leitung eine eingetragen hat, und der Link, sonst nichts.',
            'Ohne Link zeigt die Adresse nur die Ampel: die Farbe für heute und für die nächsten Tage, die die Leitung schon gesetzt hat, ihren Hinweis bei Gelb und bei Rot den Bereich und die Abholzeit. '
            . 'Das sieht jeder, der die Adresse kennt. Namen, Kinder, Plätze und Kommentare stehen dort nicht, und diese Seite setzt kein Cookie.',
            'Hat die Leitung ein Eltern-Passwort eingeschaltet, fragt die Seite nach dem Link zusätzlich danach. Die Ampel ohne Link zeigt sie dann nur einem Gerät, '
            . 'auf dem das Passwort schon einmal eingegeben wurde; sonst ist die Seite ohne Link gesperrt.',
            'Gib den Link bitte nicht weiter: Wer ihn hat, sieht dasselbe wie du.',
        ]);

        $inhalt .= self::abschnitt('Wer was sieht', [[
            'Jeder, der die Adresse kennt: die Farbe der Ampel, den Hinweis der Leitung bei Gelb und bei Rot den Bereich und die Abholzeit, ohne Namen und ohne Platzzahlen.',
            'Eltern mit dem Link: die Vornamen und Gruppen der Kinder, wer an einem Tag einen Platz hat, wer seinen abgegeben hat und wer für einen freien Platz angemeldet ist, bei einem ausgewählten Kind auch, ob es an einem roten Tag abwesend ist, und die Kommentare. '
            . 'Hat die Leitung die Namen versteckt, sehen Eltern nur die Zahlen und ihr eigenes Kind, bei einem Tauschangebot auch Vorname und Gruppe des anderen Kindes; an einem neuen Kommentar steht dann nur die Gruppe.',
            'Das Team der Kita mit dem Team-Link der Leitung: für heute und den nächsten Werktag die Vornamen und Gruppen der Kinder mit Platz und die Abholzeit, '
            . 'auch wenn die Leitung die Namen für die Eltern versteckt hat. Ändern kann es dort nichts.',
            'Die Leitung: alles, auch jeden Schritt mit Uhrzeit und IP-Adresse.',
            'Die Technik (die Person, die sich um den Betrieb der App kümmert) sieht im Bereich Technik der App keine IP-Adressen und keine Listen der Kinder, '
            . 'kann aber eine Sicherung der Daten herunterladen. Darin stehen die Namen der Kinder, aber keine IP-Adressen und weder die Links der Eltern noch der Team-Link. '
            . 'Jedes Herunterladen sieht die Leitung.',
        ],
            'In der App sieht es sonst niemand. Suchmaschinen sind ausgesperrt.',
        ]);

        $inhalt .= self::abschnitt('Kommentare', [
            'Kommentare sind freier Text. An deinem Kommentar steht der Vorname deines Kindes („Eltern von …“), bei versteckten Namen nur seine Gruppe („Eltern (Gruppe …)“). Alle Eltern mit dem Link lesen ihn.',
            'Schreib darum bitte nichts Privates hinein, zum Beispiel nichts zur Gesundheit. Die Leitung kann einen Kommentar löschen; dann ist sein Text weg.',
        ]);

        $inhalt .= self::abschnitt('Cookies', [
            'Cookies sind kleine Notizen, die dein Browser (das Programm, mit dem du Seiten im Internet öffnest) für diese Seite aufhebt. '
            . 'Die Ampel ohne Link, die gesperrte Seite und diese Seite setzen keine. Erst wenn du den Link öffnest, kommen diese dazu. '
            . 'Den Schutz der Formulare setzen auch die Anmelde-Seiten von Leitung und Technik, bei jedem, der sie öffnet.',
            [
            'Zugang über den Link: damit du auch ohne den Link wieder hereinkommst, solange er gilt. Bis 24 Uhr am letzten Tag, für den der Link gilt.',
            'Schutz der Formulare: eine zufällige Nummer, damit keine fremde Seite etwas in deinem Namen abschickt. Bei jedem Besuch wieder ' . $keksTage . ' Tage.',
            'Dein Kind: welches Kind du ausgewählt hast, damit du es nicht jedes Mal neu suchen musst. ' . $keksTage . ' Tage.',
            'Eltern-Passwort: nur, wenn die Leitung eines eingeschaltet hat; damit du es nicht jedes Mal eingeben musst. ' . $keksTage . ' Tage.',
            'Kurze Meldung: zeigt nach einem Schritt einmal, ob er geklappt hat, und ist danach weg.',
            'Anmeldung von Leitung und Technik: nur auf deren Geräten. Die Anmeldung endet, wenn der Browser schließt, '
            . 'spätestens nach ' . $leitungStunden . ' Stunden (Leitung) und ' . $technikStunden . ' Stunden (Technik).',
            ],
            'Alle diese Cookies braucht die App, damit sie funktioniert. Es gibt keine Werbung, keine Statistik und keine Cookies anderer Firmen. '
            . 'Die Seite lädt nichts von fremden Servern: Schrift, Bilder und Programme kommen nur von hier.',
            'Ohne Cookie merkt sich dein Browser nur noch, dass er dir oben auf der Eltern-Seite den Hinweis „Neu hier?“ schon gezeigt hat. '
            . 'Das bleibt auf deinem Gerät; die App bekommt davon nichts.',
        ]);

        // Tage und Abwesenheiten gehen zum Stichtag (KITA_JAHR_BEGINN), frühestens nach AUFHEBEN_TAGE Tagen;
        // Kommentare nach AUFHEBEN_TAGE Tagen, die IP nach IP_TAGE Tagen; ein Kind löscht die Leitung ganz.
        $inhalt .= self::abschnitt('Wann was gelöscht wird', [
            'Von selbst:',
            [
                'ein Tag mit allen Plätzen, Anmeldungen und Schritten, dazu die Abwesenheiten aus dieser Zeit, am ' . self::stichtag()
                . ', wenn das neue Kita-Jahr beginnt, frühestens nach ' . $aufheben . ' Tagen,',
                'ein Kommentar ' . $aufheben . ' Tage nach dem Tag, zu dem er gehört,',
                'die IP-Adresse eines Schritts nach ' . $ipTage . ' Tagen,',
                'falsche Versuche, die älter als ' . $versuche . ' Stunden sind, einmal am Tag,',
                'ein gemerktes Gerät von Leitung oder Technik ' . Notbetreuung::GERAETE_TAGE . ' Tage nach seiner letzten Anmeldung,',
                'ein Angebot zum Tauschen, sobald es angenommen, abgelehnt oder zurückgezogen ist oder nicht mehr gilt,',
                'der Zugang über den Link um 24 Uhr am letzten Tag, für den der Link gilt,',
                'die Anmeldung der Leitung nach ' . $leitungStunden . ' Stunden, die der Technik nach ' . $technikStunden . ' Stunden.',
            ],
            'Durch die Leitung:',
            [
                'ein Kommentar (sein Text ist dann weg),',
                'ein Tag, der aus Versehen ausgelöst wurde, samt Verlauf, solange er noch offen ist,',
                'eine Abwesenheit,',
                'ein Kind, das die Kita verlassen hat, ganz: mit Vornamen, Zähler und allem, was zu ihm gespeichert ist.',
            ],
            self::loeschSatz(),
        ]);

        $inhalt .= self::abschnitt('Sicherungen', [self::SICHERUNG_SATZ]);

        $kontakt = $this->nb->datenschutzKontakt();
        $inhalt .= '<section class="karte datenschutz"><h2>Wer verantwortlich ist</h2>'
            . ($kontakt !== '' ? self::leitungText($kontakt) : '<p>' . e(self::VERANTWORTLICH_LEER) . '</p>')
            . '</section>';

        $inhalt .= self::abschnitt('Deine Rechte', [
            'Du kannst die Kita fragen, was über dein Kind und dich gespeichert ist. '
            . 'Ist etwas falsch, kannst du es berichtigen lassen, und du kannst verlangen, dass etwas gelöscht wird. '
            . 'Bist du mit der Antwort nicht zufrieden, kannst du dich bei der Datenschutz-Aufsicht deines Bundeslands beschweren.',
        ]);

        $hinweise = $this->nb->datenschutzHinweise();
        if ($hinweise !== '') {
            $inhalt .= '<section class="karte datenschutz"><h2>Weitere Hinweise der Kita</h2>' . self::leitungText($hinweise) . '</section>';
        }

        // Nach allen Karten, über „Zur Startseite“, nur auf dieser Seite: der eigene
        // Satz der Kita (GEBAUT in kita.txt, falls es einen gibt), dann der Satz zur KI.
        foreach (self::gebautSaetze() as $satz) {
            $inhalt .= '<p class="leise">' . e($satz) . '</p>';
        }
        $inhalt .= '<p class="leise">' . self::ntfyVerlinkt(e(self::KI_SATZ)) . '</p>';
        $inhalt .= '<p class="leise">' . e(self::LIZENZ_SATZ) . '</p>';

        $inhalt .= '<p class="seiten-fuss"><a href="/">Zur Startseite</a></p>';
        return self::rahmen('Datenschutz · ' . self::$titel, $inhalt, '', '', '/datenschutz');
    }

    /**
     * Die Seite „Impressum“: nur der Text aus dem Feld „Verantwortlich und
     * Kontakt“ (derselbe wie auf der Seite „Datenschutz“, als reiner Text),
     * leer VERANTWORTLICH_LEER. Sonst nichts aus der Datenbank, kein Formular.
     */
    public function impressum(): string
    {
        $kontakt = $this->nb->datenschutzKontakt();
        $inhalt = '<header class="kopf"><h1>Impressum</h1></header>'
            . '<section class="karte datenschutz"><h2>Verantwortlich und Kontakt</h2>'
            . ($kontakt !== '' ? self::leitungText($kontakt) : '<p>' . e(self::VERANTWORTLICH_LEER) . '</p>')
            . '</section>'
            . '<p class="seiten-fuss"><a href="/">Zur Startseite</a></p>';
        return self::rahmen('Impressum · ' . self::$titel, $inhalt, '', '', '/impressum');
    }

    // ------------------------------------------------------- Hilfe
    //
    // Auf den Seiten der Leitung steht an jeder Karte ein „?“. Ein Tipp darauf
    // öffnet ein kleines Fenster mit einer kurzen Erklärung. Das Fenster ist
    // ein eingebautes Popover des Browsers: es braucht kein JavaScript, schließt
    // mit „Schließen“, mit einem Tipp daneben und mit Esc. Zahlen und Uhrzeiten
    // in den Texten kommen aus den Einstellungen und dem Code.

    /** „des nächsten Monats“ oder „der nächsten 6 Monate“, für die Texte zum Kalender „Abwesend“. */
    public static function monateText(int $monate): string
    {
        return $monate === 1 ? 'des nächsten Monats' : 'der nächsten ' . $monate . ' Monate';
    }

    /** Laufende Nummer der Fenster auf einer Seite, für eindeutige ids. */
    private int $hilfeNr = 0;

    /** @var array<string,array{0:string,1:array<int,string>}>|null die Texte, einmal je Seite gelesen */
    private ?array $hilfeSpeicher = null;

    /**
     * Der Satz oben auf jeder Seite der Leitung: wofür die Seite da ist.
     *
     * @return array<string,string> Seite => Satz
     */
    public static function seitenZweck(): array
    {
        return [
            'tag' => 'Hier findest du den Link für die Eltern, löst die Notbetreuung für einen Tag aus und siehst, welches Kind einen Platz hat.',
            'kinder' => 'Hier pflegst du die Gruppen und die Kinder, die bei der Notbetreuung mitmachen.',
            'kalender' => 'Hier trägst du ein, an welchen Tagen ein Kind nicht da ist.',
            'einstellungen' => 'Hier stellst du ein, wie die Notbetreuung für die Eltern und für dich abläuft.',
        ];
    }

    /**
     * Alle Erklärungen der Leitung: Schlüssel => [Überschrift, Sätze].
     * {bereich} steht für U3 oder Ü3 und wird an der Karte eingesetzt.
     *
     * @return array<string,array{0:string,1:array<int,string>}>
     */
    public function hilfeTexte(): array
    {
        $nb = $this->nb;
        $sicher = [];
        foreach (NB_BEREICHE as $schluessel => $name) {
            $sicher[$name] = $nb->sicherePlaetze($schluessel);
        }
        $schluss = $nb->schliesszeit();
        $bremse = Notbetreuung::BREMSE_VERSUCHE . ' falschen Versuchen muss ein Gerät ' . Notbetreuung::BREMSE_MINUTEN . ' Minuten warten';
        $minuten = $nb->anmeldenMinuten();
        $dauer = $minuten === 1 ? '1 Minute' : $minuten . ' Minuten';
        $bereiche = implode(' oder ', array_values(NB_BEREICHE));
        $plaetze = [];
        foreach (NB_BEREICHE as $schluessel => $name) {
            $plaetze[] = $nb->vorgabePlaetze($schluessel) . ' für ' . $name;
        }
        $vorgaben = implode(' und ', $plaetze);
        $art = $nb->vergabeArt();
        $passwort = $nb->elternPasswortAn();
        $mailAn = $nb->mailVerteilerBereit() === ['team']
            ? 'das Team, ohne den Link: den schickst du den Eltern selbst'
            : implode(' und ', array_map(static fn (string $an): string => Mail::VERTEILER[$an], $nb->mailVerteilerBereit())) . ', den Link bekommen nur die Eltern';
        return [
            // Seite „Tag“
            'datum' => ['Tag wählen', [
                'Hier wählst du den Tag, um den es auf dieser Seite geht; alles darunter gilt nur für ihn.',
                'Mit „Zeigen“ springst du zu einem anderen Datum.',
                'Darunter stehen die kommenden Tage mit Notbetreuung und die der letzten ' . Notbetreuung::AUFHEBEN_TAGE . ' Tage; ältere, die noch gespeichert sind, zeigt der Link darunter.',
                self::alteTageSatz(),
            ]],
            'ampel' => ['Ampel', [
                'Die Ampel zeigt, was die Eltern für diesen Tag oben auf ihrer Seite sehen.',
                'Grün heißt: alles läuft normal.',
                'Gelb schaltest du selbst ein, um die Eltern vorzuwarnen, gern mit einem kurzen Hinweis; es gilt nur für diesen Tag und geht danach von selbst aus.',
                'Rot wird die Ampel von selbst, sobald du die Notbetreuung für ' . $bereiche . ' auslöst.',
                ($passwort
                    ? 'Die Farbe und deinen Hinweis bei Gelb sieht ohne Link nur, wer auf dem Gerät schon einmal das Eltern-Passwort eingegeben hat'
                    : 'Die Farbe und deinen Hinweis bei Gelb sieht jeder, der die Adresse der App kennt, auch ohne Link') . '; Namen und Plätze gibt es nur mit dem Link.',
            ]],
            'bereich_neu' => ['{bereich} auslösen', [
                'Hier löst du die Notbetreuung für {bereich} an diesem Tag aus, mit „Rot bis“ für mehrere Tage (ohne Samstag, Sonntag und schon rote Tage).',
                'Gib ein, wie viele Plätze es gibt: die anwesenden Kinder mit dem niedrigsten Zähler bekommen die sicheren Plätze, abwesende Kinder werden übersprungen.',
                self::sicherHilfe($sicher),
                $art === 'sofort'
                    ? 'Danach sehen die Eltern Rot und die Liste; einen freien Platz bekommt, wer zuerst kommt.'
                    : 'Danach sehen die Eltern Rot und die Liste; für die freien Plätze melden sie ihr Kind bis zu der Uhrzeit an, die du hier setzt.',
                'Der Knopf zeigt erst einen Warnhinweis; ausgelöst wird erst, wenn du dort „rot“ tippst und auf „Auslösen“ drückst.',
            ]],
            // Die Texte nennen nur Knöpfe, die gerade auf der Karte stehen.
            'bereich' => ['{bereich} an diesem Tag', [
                'Die Liste zeigt, wer aus {bereich} an diesem Tag einen Platz hat; die Eltern sehen denselben Stand.',
                '„Plätze“ geht auch unter die belegten, bei „Sichere Plätze“ legst du fest, wie viele davon sicher sind; wen das trifft, nennt erst eine Warnung.',
                '„Tag sperren und zählen“: die Eltern können nichts mehr ändern, jedes Kind mit Platz bekommt eins auf seinen Zähler; sonst von selbst um ' . $schluss . ' Uhr.',
                'Steht „Morgen auch rot“ da, wird der nächste Werktag rot, freitags Montag.',
                'Unter „Rot aufheben“ nimmst du Rot für diesen Tag zurück, auf Wunsch auch für spätere offene Tage; Liste und Verlauf sind dann weg.',
            ]],
            'bereich_aus' => ['{bereich} an diesem Tag', [
                'Für {bereich} ist an diesem Tag keine Notbetreuung ausgelöst; die Eltern sehen hier keine Liste.',
                'Rot setzen geht nur ab heute, und heute nur bis zur Schließzeit um ' . $schluss . ' Uhr. Einen anderen Tag wählst du oben.',
            ]],
            'bereich_zu' => ['{bereich} an diesem Tag', [
                'Die Liste zeigt, welches Kind aus {bereich} an diesem Tag einen Platz hatte.',
                'Der Tag ist gesperrt oder von selbst geschlossen und gezählt: die Eltern können nichts mehr ändern, jedes Kind mit Platz hat eins mehr auf seinem Zähler.',
                'Was du jetzt noch änderst, zum Beispiel „Nicht erschienen“, wird beim Zählen sofort berücksichtigt.',
                'Auch „Plätze“ kannst du noch senken, mit Warnung, wenn Kinder ihren Platz verlieren.',
                '„Tag wieder öffnen“ nimmt das Sperren samt Zählung zurück; der Tag zählt dann neu, sobald du ihn sperrst oder er um ' . $schluss . ' Uhr von selbst schließt.',
            ]],
            'knoepfe' => ['Knöpfe bei den Kindern', [
                '„Platz frei machen“ gibt den Platz eines Kindes frei; er wird ein freier Notplatz.',
                '„Nicht erschienen“ ist für ein Kind, das nicht gekommen ist: sein Platz wird frei, und der Tag zählt für dieses Kind nicht.',
                '„Weitergeben“ gibt den Platz in einem Schritt an ein Kind ohne Platz aus demselben Bereich; das geht nur, solange der Tag offen ist.',
                '„Platz geben“ steht bei Kindern ohne Platz, sobald ein Platz frei ist.',
                'Jeder Schritt steht unten im Verlauf und lässt sich dort zurücknehmen.',
            ]],
            'verlauf' => ['Verlauf', [
                'Hier steht jeder Schritt an diesem Tag, der neueste oben; die Eltern sehen ihn nicht.',
                'Mit „Rückgängig“ nimmst du den neuesten Schritt eines Kindes zurück, einen Tausch zweier Plätze an beiden Tagen zusammen; eine Zählung wird dabei sofort berichtigt.',
                'Bei „Losen“ und „Der Reihe nach“ steht darunter, wer angemeldet war und wie vergeben wurde.',
                // Das Wort „IP“ gilt in den Hilfe-Texten als Fachwort; darum „Adresse des Internet-Anschlusses“.
                'Hinter Schritten der Eltern steht die Adresse ihres Internet-Anschlusses: in einem WLAN für alle Geräte gleich, im Mobilfunk wechselnd.',
                // Ohne Hinweis auf mehrere Kinder je Adresse; nach IP_TAGE Tagen gelöscht.
                // Der Schritt bleibt, bis der Tag zum Stichtag gelöscht wird.
                'Nach ' . Notbetreuung::IP_TAGE . ' Tagen verschwindet die Adresse von selbst; der Schritt bleibt stehen, bis der Tag gelöscht wird.',
            ]],
            'kommentare' => ['Kommentare', [
                'Ein Kommentar gehört zu dem Tag, auf dem er geschrieben wurde, und steht auch auf der Eltern-Seite. '
                . 'Sind mehrere Tage hintereinander rot (Samstag und Sonntag dazwischen unterbrechen das nicht), stehen an jedem dieser Tage alle Kommentare zusammen, jeder mit seinem Tag.',
                'Eltern schreiben als „Eltern von …“ mit dem Vornamen ihres Kindes (bei versteckten Namen nur mit der Gruppe), deine als „Leitung“.',
                'Mit „Löschen“ nimmst du einen Kommentar heraus, auch einen von einem anderen dieser roten Tage; das lässt sich nicht zurücknehmen.',
                Notbetreuung::AUFHEBEN_TAGE . ' Tage nach seinem Tag löscht ihn die App.',
            ]],

            'eltern_link' => ['Link für die Eltern', [
                'Die Eltern-Seite öffnet sich nur mit dem Link; ohne ihn zeigt die Adresse nur die Ampel, ohne Namen' . ($passwort ? ' (nur auf einem Gerät, auf dem schon einmal das Eltern-Passwort eingegeben wurde)' : '') . '.',
                'Schick ihn den Eltern, den für morgen gern am Abend vorher; „Kopieren“ hilft beim Einfügen.',
                'Er gilt bis 24 Uhr seines Tages, bei roten Tagen hintereinander (auch übers Wochenende) bis 24 Uhr des letzten, auch wenn du einzelne aufhebst; so lange kommt ein Gerät damit auch über die normale Adresse hinein.',
                'Ist ein Link in falsche Hände geraten, nimm „Link erneuern“: der alte gilt sofort nicht mehr, und alle Eltern brauchen den neuen.',
                'Du selbst kommst über „Eltern-Seite öffnen“ ohne Link hinein.',
            ]],

            // Die Zeile „Mail an die Verteiler“ auf derselben Karte, nur mit eingetragenem Verteiler
            'mail_tag' => ['Mail an die Verteiler', [
                'Springt ein Tag auf Rot, geht die Mail von selbst an ' . $mailAn . '; hier steht, wann sie raus ist oder was schiefging.',
                'Liegt der rote Tag weiter weg als morgen, wartet sie und geht am Tag davor raus, weil es den Link erst dann gibt.',
                'Den Text darunter änderst du hier nur für diesen Tag; Link und Abbinder stehen nur zum Ansehen da.',
                'Der Knopf schickt die Mail mit diesem Text noch einmal, nach einem Fehler nur an den Verteiler, bei dem es nicht geklappt hat.',
                'Für alle Tage stellst du Text, Abbinder und Verteiler unter Einstellungen bei „Mail“ ein.',
            ]],

            // Seite „Kinder“
            'gruppen' => ['Gruppen', [
                'Jede Gruppe gehört zu einem Bereich, ' . $bereiche . '; ausgelöst wird je Bereich.',
                'Tipp auf eine Gruppe, um ihren Namen oder ihren Platz in der Liste zu ändern; eine Gruppe ohne Kinder kannst du dort auch löschen.',
                'Mit „Anlegen“ entsteht eine neue Gruppe; ihren Bereich kannst du danach nicht mehr ändern.',
                'Die Eltern sehen den Namen der Gruppe neben dem Kind.',
            ]],
            'kinder' => ['Kinder', [
                'Hier stehen alle Kinder je Gruppe mit Zähler; wer den niedrigsten Zähler hat, bekommt beim Auslösen zuerst einen sicheren Platz.',
                'Bei Gleichstand ist vorn, wer am längsten keinen Platz hatte; ist auch das gleich, entscheidet beim Auslösen das Los.',
                // Austragen und ganz löschen
                // Den Zähler ändert niemand von Hand; ein Fehler wird am Tag selbst behoben.
                'Den Zähler führt die App allein; einen Fehler behebst du am Tag selbst (Tag wieder öffnen, Platz frei machen, nicht erschienen).',
                'Tipp auf ein Kind, um es zu ändern oder auszutragen; „Ganz löschen“ bei einem ausgetragenen Kind löscht alles zu ihm für immer.',
                // Stichtag fürs Löschen; die Zähler werden dabei nicht zurückgesetzt.
                'Am ' . self::stichtag() . ' löscht die App die Tage des alten Kita-Jahres; die Zähler bleiben.',
            ]],
            'import' => ['Kinderliste importieren', [
                'Mit dem Import trägst du viele Kinder auf einmal ein, zum Beispiel zu Beginn des Kita-Jahres.',
                'Füge die Liste so ein wie im Beispiel; Gruppen, die es noch nicht gibt, entstehen dabei.',
                'Kinder, die es schon gibt, bleiben unverändert.',
            ]],

            // Seite „Abwesend“
            'abwesend' => ['Abwesend', [
                'Die Tabelle zeigt die Werktage ' . self::monateText($nb->kalenderMonate()) . '; die Zahl änderst du oben bei „Monate voraus“, sie gilt auf allen deinen Geräten.',
                'Ein Punkt heißt: das Kind ist an diesem Tag nicht da; ein Klick setzt oder entfernt ihn, gespeichert wird sofort.',
                'Abwesende Kinder werden beim Auslösen übersprungen; ihr Zähler bleibt, wie er ist.',
                'Ist die Notbetreuung für einen Tag schon ausgelöst (▲), ändert ein neuer Punkt die vergebenen Plätze nicht mehr.',
                'Die Eltern sehen die Tabelle nicht; ist ein Tag rot, steht bei „Mein Kind“ aber „abwesend“.',
            ]],
            'abwesend_hand' => ['Abwesenheit von Hand eintragen', [
                'Hier trägst du eine Abwesenheit ohne die Tabelle ein, zum Beispiel für mehrere Wochen am Stück.',
                'Wähl das Kind und den Zeitraum und tipp auf „Eintragen“.',
                'Unter „Eingetragen ab heute als Liste“ siehst du alle Einträge; mit „Löschen“ nimmst du einen wieder heraus.',
            ]],

            // Seite „Einstellungen“
            'eltern_seite' => ['Eltern-Seite', [
                '„Eltern-Seite öffnen“ zeigt dir die Seite so, wie die Eltern sie sehen; einen Link brauchst du dafür nicht.',
                'Die Eltern öffnen die Seite mit dem Link des Tages; du findest ihn ganz oben auf der ersten Seite.',
                'Alle Eltern nutzen denselben Link, einen eigenen je Familie gibt es nicht.',
            ]],
            'aushang' => ['Aushang', [
                '„Aushang drucken“ öffnet ein Blatt für A4 mit dem Namen der Kita, einem QR-Code und der Adresse der App.',
                'Häng es zum Beispiel an die Eingangstür: wer den Code mit dem Handy scannt, sieht die Ampel, ohne Namen und ohne Plätze' . ($passwort ? ' (nur auf einem Gerät, auf dem schon einmal das Eltern-Passwort eingegeben wurde)' : '') . '.',
                'Zum Anmelden brauchen die Eltern weiter den Link des Tages; der Code führt nie dorthin.',
                'Der Code bleibt gültig, solange die Adresse der App gleich bleibt; du musst ihn also nur einmal drucken.',
            ]],
            'tag' => ['Tag', [
                'Zur Schließzeit, zurzeit ' . $schluss . ' Uhr, schließt ein ausgelöster Tag von selbst und zählt, wenn du ihn nicht vorher gesperrt hast.',
                'Eine neue Schließzeit gilt sofort, auch für Tage, die schon ausgelöst und noch offen sind.',
                'Die üblichen Plätze, zurzeit ' . $vorgaben . ', stehen beim Auslösen schon im Feld; dort kannst du sie für jeden Tag ändern.',
                'Bei „Sichere Plätze“, zurzeit ' . self::sicherJeBereich($sicher) . ', legst du fest, wie viele Plätze höchstens sicher sind; '
                . 'eine neue Zahl gilt ab dem nächsten Auslösen, schon ausgelöste Tage bleiben, wie sie sind.',
            ]],
            'vergabe' => ['So werden freie Plätze vergeben', [
                'Freie Plätze sind die Notplätze und die Plätze, die abgegeben werden; die sicheren Plätze gehen immer nach dem Zähler.',
                'Bei „Sofort“ bekommt einen freien Platz, wer zuerst kommt.',
                $nb->anmeldenArt() === 'uhrzeit'
                    ? 'Bei „Losen“ und „Der Reihe nach“ melden die Eltern ihr Kind nach dem Auslösen an, zurzeit bis ' . $nb->anmeldenUhrzeit()
                        . ' Uhr am roten Tag (ist sie schon vorbei: ' . $dauer . '); danach wird vergeben.'
                    : 'Bei „Losen“ und „Der Reihe nach“ melden die Eltern ihr Kind nach dem Auslösen an, zurzeit ' . $dauer . ' lang; danach wird vergeben.',
                'Bei „Anmelden bis“ wählst du, ob das Formular zum Auslösen Minuten danach oder eine feste Uhrzeit vorschlägt (beim Auslösen kannst du sie noch ändern); '
                . 'beides gilt ab dem nächsten Auslösen, ein schon ausgelöster Tag bleibt, wie er ist.',
            ]],
            'eltern_passwort' => ['Eltern-Passwort', [
                'Eingeschaltet fragt die Eltern-Seite nach dem Link des Tages auch nach diesem Passwort; ohne Passwort sieht dann niemand etwas.',
                'Gib es den Eltern zusammen mit dem Link; es braucht mindestens ' . Notbetreuung::ELTERN_PASSWORT_MIN . ' Zeichen. '
                . 'Ein früher gesetztes kürzeres Passwort gilt weiter, bis du ein neues setzt.',
                'Ein Gerät merkt sich das Passwort; nach einem neuen Passwort müssen alle Eltern es einmal neu eingeben.',
                'Nach ' . $bremse . '.',
            ]],
            'namen' => ['Namen auf der Eltern-Seite', [
                'Versteckt zeigt die Eltern-Seite keine Namen, nur die Zahlen.',
                'Eltern tippen dann den Vornamen ihres Kindes ein und wählen die Gruppe; nach ' . $bremse . '.',
                'An einem neuen Kommentar steht dann statt des Vornamens nur die Gruppe; ältere Kommentare bleiben, wie sie sind.',
                'Du siehst auf deinen Seiten weiter alle Namen.',
                'Der Schalter wirkt sofort und unabhängig vom Eltern-Passwort.',
            ]],
            'titel' => ['Titel', [
                'Der Titel steht als Überschrift und im Tab des Browsers auf den Seiten für Eltern, Team, Leitung und Technik; bei „Datenschutz“ und „Impressum“ nur im Tab.',
                'Leer lassen heißt „' . Notbetreuung::TITEL_VORGABE . '“; höchstens ' . Notbetreuung::TITEL_MAX . ' Zeichen, nur eine Zeile.',
                'Der Betreff der Mail und die Sätze im Text ändern sich nicht.',
            ]],
            'team_link' => ['Team-Link', [
                'Der Team-Link zeigt deinem Team heute und den nächsten Werktag (am Freitag den Montag) je Bereich die Kinder mit sicherem und mit freiem Platz und die Abholzeit, nur zum Lesen.',
                'Die Vornamen stehen dort immer, auch wenn du sie auf der Eltern-Seite versteckst; gib ihn darum nur dem Team.',
                'Er gilt, bis du mit „Neuen Team-Link erzeugen“ einen neuen machst; der alte geht dann sofort nicht mehr.',
                'Wer einen falschen Link ausprobiert, wird wie beim Link der Eltern gebremst.',
            ]],
            'ntfy' => ['Ntfy senden', [
                'Eingeschaltet schickt die App deinen Text über Ntfy, sobald du einen Tag auslöst und die Ampel auf Rot springt; setzt du mehrere Tage auf einmal rot, geht nur eine Mitteilung, und der Text nennt kein Datum.',
                'Hast du beim Auslösen eine Abholzeit eingetragen, steht sie unter dem Text; bei Gelb und bei freien Plätzen geht nichts raus.',
                'Wer das Thema kennt, liest mit; schreib darum keine Namen in den Text.',
                'Klappt das Senden nicht, ist die Ampel trotzdem rot, und beim Tag steht, dass die Mitteilung nicht gesendet ist.',
                'Wohin gesendet wird, trägt die Person ein, die die Technik betreut.',
            ]],
            'mail' => ['Mail', [
                'Hier trägst du ein, von welcher Adresse die Mail kommt und an welche Verteiler sie geht: einen für die Eltern, einen für das Team.',
                'Springt ein Tag auf Rot, schickt die App jedem Verteiler von selbst eine eigene Mail.',
                'Den Link des Tages bekommen nur die Eltern, das Team den Team-Link (nur zum Lesen) oder, ohne Team-Link, keinen.',
                'Den Text und den Abbinder schreibst du selbst; den Betreff und den Link dazwischen setzt die App, die kannst du nicht ändern.',
                'So können Eltern und Team im Mailprogramm eine Filterregel für den Betreff anlegen.',
            ]],
            'datenschutz' => ['Datenschutz', [
                'Die Seite „Datenschutz“ erklärt den Eltern in einfachen Worten, was die App speichert, wer es sieht und wann es gelöscht wird; mit „Seite ansehen“ siehst du sie selbst.',
                'Wer für die Daten verantwortlich ist und wie die Eltern euch erreichen, trägt die Person ein, die die Technik betreut; sag ihr bitte, was dort stehen soll.',
                'Solange das fehlt, steht dort, dass die Eltern die Leitung fragen sollen.',
                'Der Text ist kein geprüfter Rechtstext: lass ihn bitte vor dem Start von der Kita oder ihrem Träger lesen.',
            ]],
            'admin_passwort' => ['Admin-Passwort ändern', [
                'Mit diesem Passwort meldest du dich als Leitung an; das neue braucht mindestens ' . Notbetreuung::ADMIN_PASSWORT_MIN . ' Zeichen.',
                'Nach dem Ändern sind alle anderen Geräte abgemeldet, du bleibst hier angemeldet.',
                'Gib es nur an Menschen weiter, die die Notbetreuung leiten.',
                'Hast du es vergessen, kann die Person, die die Technik betreut, ein neues setzen.',
                self::gesamtbremseSatz(),
            ]],
            'technik_verlauf' => ['Schritte der Technik', [
                'Hier steht, wann die Person, die die Technik betreut, eine Datensicherung heruntergeladen, dein Passwort neu gesetzt oder Logo, Favicon, Farben, die Texte zum Datenschutz, Ntfy oder Mail geändert hat.',
                'Auch wann Ntfy ein- oder ausgeschaltet oder sein Text geändert wurde, wann eine Mail an einen Verteiler rausging oder nicht (ohne den Text) und wann sehr viele falsche Passwörter die Anmeldung gebremst haben, steht hier.',
                'Eine Datensicherung enthält die Namen der Kinder.',
                'Kommt dir ein Eintrag fremd vor, sprich bitte mit ihr.',
            ]],
            'abmelden' => ['Abmelden', [
                '„Abmelden“ beendet deine Anmeldung auf diesem Gerät.',
                'Ohne Abmelden bleibst du höchstens ' . Notbetreuung::SITZUNG_STUNDEN . ' Stunden angemeldet; an einem Gerät, das andere mitbenutzen, meld dich bitte immer ab.',
            ]],
        ];
    }

    // ------------------------------------------------------- So geht's
    //
    // Je Rolle eine zugeklappte Zeile „So geht's“ mit kurzen, nummerierten
    // Schritten: Eltern (unten auf ihrer Seite, vor „Fragen und Antworten“),
    // Leitung (Seite „Tag“, unter dem Satz zum Zweck) und Technik (oben).
    // Wie bei hilfeTexte kommen Zahlen und Uhrzeiten aus den Einstellungen,
    // die Namen der Knöpfe und Reiter stehen genau wie in der App.

    /** Überschrift der Zeile „So geht's“ auf allen drei Seiten. */
    public const SO_GEHTS = 'So geht’s';

    /** id der Anleitung „Mitteilung aufs Handy bei Rot“: dorthin springt der letzte Schritt der Eltern. */
    public const NTFY_ANKER = 'ntfy';

    /**
     * Die Anleitungen je Rolle: Rolle => [Teil => Schritte, …] und ein Satz zum
     * Schluss. Ein Teil ohne Namen ('') hat keine Zwischenüberschrift. Ein
     * Schritt mit dem Schlüssel '#anker' verlinkt seinen ersten Namen in „…“
     * auf diese Stelle der Seite.
     *
     * @param bool $versteckt Namen auf der Eltern-Seite versteckt
     * @param array<string,string> $arten Art der Vergabe je Bereich wie bei faq(); leer = die eingestellte
     * @return array<string,array{teile:array<string,array<int|string,string>>,schluss:string}>
     */
    public function soGehtsTexte(bool $versteckt = false, array $arten = []): array
    {
        $nb = $this->nb;
        $schluss = $nb->schliesszeit();
        $plaetze = [];
        $knoepfe = [];
        foreach (NB_BEREICHE as $schluessel => $name) {
            $plaetze[] = $nb->vorgabePlaetze($schluessel) . ' für ' . $name;
            $knoepfe[] = '„' . $name . ' auslösen“';
        }
        if (count($arten) === 0) {
            $arten = ['' => $nb->vergabeArt()];
        }
        $sofort = in_array('sofort', $arten, true);
        $anmelden = count(array_diff(array_values($arten), ['sofort'])) > 0;
        $bis = $nb->anmeldenArt() === 'uhrzeit'
            ? 'üblich bis ' . $nb->anmeldenUhrzeit() . ' Uhr'
            : 'üblich ' . ($nb->anmeldenMinuten() === 1 ? '1 Minute' : $nb->anmeldenMinuten() . ' Minuten') . ' lang nach dem Auslösen';
        $ohnePlatz = [];
        if ($sofort) {
            $ohnePlatz[] = 'Ist ein Platz frei, tipp auf „Freien Platz nehmen“: wer zuerst kommt, bekommt ihn.';
        }
        if ($anmelden) {
            $ohnePlatz[] = 'Melde es mit „Für einen freien Platz anmelden“ an, ' . $bis . '; die genaue Zeit steht bei „Mein Kind“. Danach werden die freien Plätze vergeben.';
        }
        $eltern = [
            'Grün heißt: alles läuft normal, du musst nichts tun. Gelb heißt: die Leitung warnt vor, es kann eine Notbetreuung geben. Rot heißt: Notbetreuung, schau nach deinem Kind.',
            ($nb->mailBereit('eltern') ? 'Bei Rot kommt der Link des Tages per Mail.' : 'Bei Rot schickt dir die Leitung den Link des Tages.')
            . ' Er öffnet diese Seite mit der Liste der Plätze.',
            $versteckt
                ? 'Gib bei „Mein Kind“ den Vornamen deines Kindes ein und wähl seine Gruppe. Dann siehst du, ob es einen Platz hat.'
                : 'Wähl bei „Mein Kind“ dein Kind aus, bei Geschwistern mehrere. Dann siehst du, ob es einen Platz hat.',
            'Hat dein Kind einen Platz und ihr braucht ihn nicht? Tipp auf „Platz abgeben“. Mit „Platz tauschen …“ tauschst du ihn gegen einen anderen roten Tag, '
            . 'mit „Platz direkt weitergeben an …“ geht er an ein bestimmtes Kind.',
            'Hat dein Kind keinen Platz? ' . implode(' ', $ohnePlatz),
        ];
        if ($nb->ntfyAn() && $nb->ntfyThema() !== '') {
            // Nur, wenn es die Anleitung unten auf der Seite gibt (sonst kann bei Eltern nichts ankommen).
            $eltern['#' . self::NTFY_ANKER] = 'Damit du Rot nicht verpasst: Richte dir unter „Mitteilung aufs Handy bei Rot“ die Mitteilung ein.';
        }
        return [
            'eltern' => [
                'teile' => ['' => $eltern],
                'schluss' => 'Mehr dazu steht in den Fragen und Antworten.',
            ],
            'leitung' => [
                'teile' => [
                    'Einmal einrichten' => [
                        'Unter „Kinder“ legst du die Gruppen an und trägst die Kinder ein, viele auf einmal mit „Kinderliste importieren“.',
                        'Unter „Einstellungen“ legst du fest, wie viele Plätze üblich sind (zurzeit ' . implode(' und ', $plaetze) . '), '
                        . 'wann der Tag schließt (zurzeit ' . $schluss . ' Uhr) und wie freie Plätze vergeben werden.',
                        'Dort setzt du bei „Eltern-Passwort“ auf Wunsch ein Passwort, das du den Eltern mit dem Link gibst.',
                        'Ebenfalls dort legst du mit „Team-Link anlegen“ den Link für dein Team an und gibst ihn weiter. So sieht dein Team, wer kommt.',
                    ],
                    'Im Alltag' => [
                        'Ist ein Kind krank oder im Urlaub, trag es unter „Abwesend“ ein. Beim Auslösen wird es übersprungen.',
                        'Wird es knapp, tipp hier auf „Ampel auf Gelb schalten“, gern mit einem Hinweis. Die Eltern sind dann vorgewarnt.',
                        'Fehlt Personal, tipp auf ' . implode(' oder ', $knoepfe) . '. '
                        . ($nb->sicherePlaetze('U3') + $nb->sicherePlaetze('UE3') === 0 ? 'Die Eltern sehen dann Rot, ' : 'Die sicheren Plätze werden sofort vergeben, ')
                        . ($nb->mailBereit('eltern') ? 'und die Mail mit dem Link geht von selbst raus.' : 'und du schickst den Eltern den Link.'),
                        'Fällt noch mehr Personal aus, senkst du bei „Plätze“ die Zahl. War es ein Versehen, nimmst du mit „Rot aufheben“ alles zurück.',
                        'Am Ende des Tages tipp auf „Tag sperren und zählen“. Sonst schließt und zählt der Tag um ' . $schluss . ' Uhr von selbst.',
                    ],
                ],
                'schluss' => 'Das ? an jeder Karte erklärt sie genauer.',
            ],
            'technik' => [
                'teile' => [
                    'Einrichten in 5 Schritten' => [
                        'Gib der Leitung die Adresse aus „Adresse für die Eltern“. Den Link des Tages schickt ' . ($nb->mailBereit('eltern') ? 'die App den Eltern bei Rot per Mail.' : 'sie den Eltern selbst.'),
                        'Trag bei „Mail (SMTP)“ den Mail-Server ein. Absender und Verteiler trägt die Leitung in ihren Einstellungen ein.',
                        'Trag bei „Ntfy“ ein geschütztes Thema ein, wenn die Eltern bei Rot eine Mitteilung aufs Handy bekommen sollen.',
                        'Lade bei „Logo“ das Logo der Kita hoch und wähl bei „Farben“ eure Farben.',
                        'Lade ab und zu eine Datensicherung herunter und bewahr sie sicher auf: sie enthält die Namen der Kinder.',
                    ],
                ],
                'schluss' => 'Hat die Leitung ihr Passwort vergessen, setzt du es hier neu, gleich darunter bei „Passwort der Leitung neu setzen“.',
            ],
        ];
    }

    /**
     * Die Zeile „So geht's“ einer Rolle: zugeklappt (<details>), ohne Skript.
     * Eltern im Stil von „Fragen und Antworten“ (eine Karte), Leitung und
     * Technik als eigene Zeile (keine Karte: Karten der Leitung haben ein „?“).
     *
     * @param array<string,string> $arten siehe soGehtsTexte
     */
    private function soGehts(string $rolle, bool $versteckt = false, array $arten = []): string
    {
        $text = $this->soGehtsTexte($versteckt, $arten)[$rolle];
        $innen = '';
        foreach ($text['teile'] as $teil => $schritte) {
            if ($teil !== '') {
                $innen .= '<h3>' . e($teil) . '</h3>';
            }
            $innen .= '<ol>';
            foreach ($schritte as $schluessel => $schritt) {
                $html = e($schritt);
                if (is_string($schluessel) && $schluessel[0] === '#') {
                    // Der erste Name in „…“ wird ein Sprung zu dieser Stelle der Seite.
                    $html = (string) preg_replace('/„[^“]+“/u', '<a href="' . e($schluessel) . '">$0</a>', $html, 1);
                }
                $innen .= '<li>' . $html . '</li>';
            }
            $innen .= '</ol>';
        }
        $innen .= '<p class="leise">' . e($text['schluss']) . '</p>';
        $klasse = $rolle === 'eltern' ? 'karte so-gehts' : 'so-gehts';
        return '<section class="' . $klasse . '"><details class="klappe"><summary><h2>' . e(self::SO_GEHTS) . '</h2></summary>'
            . $innen . '</details></section>';
    }

    /**
     * Ein „?“ und sein Fenster. $lage 'ecke': das „?“ steht oben rechts in der
     * Karte (erstes Kind der Karte); 'zeile': eine eigene Zeile mit Text.
     *
     * @param array<string,string> $ersatz zum Beispiel ['{bereich}' => 'U3']
     */
    private function hilfe(string $schluessel, array $ersatz = [], string $lage = 'ecke'): string
    {
        $texte = $this->hilfeSpeicher ??= $this->hilfeTexte(); // einmal je Seite
        $titel = strtr($texte[$schluessel][0], $ersatz);
        $saetze = strtr(implode(' ', $texte[$schluessel][1]), $ersatz);
        $id = 'hilfe-' . (++$this->hilfeNr);
        $knopf = '<button type="button" class="hilfe-knopf' . ($lage === 'ecke' ? ' ecke' : '') . '" popovertarget="' . $id . '"'
            . ' aria-label="Hilfe: ' . e($titel) . '" title="Hilfe: ' . e($titel) . '">?</button>';
        $fenster = '<div class="hilfe" id="' . $id . '" popover role="dialog" aria-labelledby="' . $id . '-titel">'
            . '<h3 class="hilfe-titel" id="' . $id . '-titel">' . e($titel) . '</h3>'
            . '<p>' . e($saetze) . '</p>'
            . '<button type="button" class="knopf zweit klein" popovertarget="' . $id . '" popovertargetaction="hide">Schließen</button>'
            . '</div>';
        if ($lage === 'zeile') {
            return '<p class="hilfe-zeile">' . e($titel) . ' ' . $knopf . '</p>' . $fenster;
        }
        return $knopf . $fenster;
    }

    /** Vor dem Auslösen: geht eine Mitteilung über Ntfy raus? Je Datum nur eine, auch wenn der zweite Bereich dazukommt. $mitZeitraum: das Formular hat ein Feld „Rot bis“. */
    private function ntfyVorher(string $datum, bool $mitZeitraum = true): string
    {
        if (!$this->nb->ntfyAn()) {
            return '';
        }
        return ($this->nb->ntfyStandAm($datum)['stand'] ?? '') === 'gesendet'
            ? ' Die Mitteilung über Ntfy ist für diesen Tag schon raus' . ($mitZeitraum ? '; nur mit „Rot bis“ geht noch eine für den ersten neuen Tag.' : '.')
            : ' Die Mitteilung über Ntfy geht gleich mit raus.';
    }

    /**
     * Der Knopf „… auslösen“ schickt nicht selbst ab: er öffnet ein Fenster der Seite
     * (Popover, ohne Skript) mit Warnhinweis und dem Feld für „rot“. Erst „Auslösen“
     * darin schickt das Formular ab; der Server prüft das Wort noch einmal.
     * Kennt ein Browser kein Popover, steht der Inhalt direkt im Formular.
     */
    private function ausloesenFenster(string $bereich, string $name, string $datum): string
    {
        $id = 'ausloesen-' . $bereich;
        $ntfy = $this->ntfyVorher($datum);
        return '<button type="button" class="knopf" popovertarget="' . e($id) . '">' . e($name . ' auslösen') . '</button>'
            . '<div class="bestaetigen" id="' . e($id) . '" popover role="dialog" aria-labelledby="' . e($id) . '-titel">'
            . '<h3 class="bestaetigen-titel" id="' . e($id) . '-titel">' . e($name) . ' wirklich auslösen?</h3>'
            . '<p class="warnung">Alle Eltern sehen danach Rot und die Liste für ' . e($name) . '. '
            . ($this->nb->sicherePlaetze($bereich) === 0 ? 'Sichere Plätze gibt es zurzeit keine.' : 'Die sicheren Plätze werden sofort vergeben.') . e($ntfy) . '</p>'
            . '<p>War es ein Versehen, nimmst du es danach auf dieser Karte unter „Rot aufheben“ ganz zurück.</p>'
            . '<label>Tippe rot, um auszulösen <input type="text" name="bestaetigung" required pattern="\\s*[Rr][Oo][Tt]\\s*"'
            . ' title="Tippe rot" autocomplete="off" autocapitalize="off" spellcheck="false"></label>'
            . '<p class="knoepfe">' . self::knopf('Auslösen', 'warn')
            . '<button type="button" class="knopf zweit" popovertarget="' . e($id) . '" popovertargetaction="hide">Abbrechen</button></p>'
            . '</div>';
    }
}
