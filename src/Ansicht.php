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
    use AnsichtTechnik;

    private Notbetreuung $nb;
    private DateTimeImmutable $jetzt;
    private string $schutz;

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
            return $n === 0
                ? 'Zurzeit gibt es keine sicheren Plätze: alle Plätze sind freie Notplätze.'
                : 'Bis ' . $n . ' Plätze sind alle Plätze sicher; darüber sind ' . $n . ' sicher und der Rest sind freie Notplätze.';
        }
        return 'Sicher sind höchstens ' . self::sicherJeBereich($zahlen) . ', der Rest sind freie Notplätze.';
    }

    /** Der Hinweis beim Auslösen eines Bereichs mit höchstens $n sicheren Plätzen. */
    private static function sicherHinweis(int $n): string
    {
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

    private function statusText(array $tag): string
    {
        $status = (string) $tag['status'];
        if ($status === 'offen') {
            if ((string) ($tag['wieder_offen_am'] ?? '') === '') {
                return 'offen bis ' . $this->nb->schliesszeit() . ' Uhr';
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
                . '<span class="zeit">' . e(nb_uhrzeit((string) $eintrag['zeit'])) . '</span> ';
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
                    . e(nb_uhrzeit((string) $eintrag['zurueck_zeit'])) . ')</span>'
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

    // -------------------------------------------------------------- Eltern

    /** Der Satz bei „Mein Kind“, wenn der Platz beim Reduzieren weggefallen ist. */
    /** Fester Wert des Bestätigungs-Felds am Knopf „Ja, …“ der Rückfrage der Eltern. */
    public const ELTERN_BESTAETIGUNG = 'ja';

    public const WEGGEFALLEN_SATZ = 'Die Leitung musste den Platz streichen, weil Personal fehlt. Das tut uns leid. Wieder nehmen geht nicht; bei Fragen sprich bitte die Leitung an.';

    /** Der Satz am Kommentar-Feld der Eltern. */
    public const KOMMENTAR_SATZ = 'Am Kommentar steht der Vorname deines Kindes („Eltern von …“), und alle Eltern mit dem Link lesen mit: schreib bitte nichts Privates hinein.';

    /** Derselbe Satz, wenn die Leitung die Namen versteckt hat: am Kommentar steht dann nur die Gruppe. */
    public const KOMMENTAR_SATZ_VERSTECKT = 'Am Kommentar steht die Gruppe deines Kindes („Eltern (Gruppe …)“), und alle Eltern mit dem Link lesen mit: schreib bitte nichts Privates hinein.';

    /** Der Satz der gesperrten Eltern-Seite. */
    public const GESPERRT_SATZ = 'Diese Seite öffnest du mit dem Link von heute. Du bekommst ihn von der Kita-Leitung.';
    /** Bei Rot auf der offenen Ampel, wörtlich wie die Vorgabe für Ntfy. */
    public const OFFEN_ROT_SATZ = Ntfy::TEXT_VORGABE;
    /** Auf der offenen Ampel: wie man an den Rest der Seite kommt. */
    public const OFFEN_SATZ = 'Die Plätze und „Mein Kind“ siehst du nur mit dem Link von heute. Du bekommst ihn von der Kita-Leitung.';
    /** Auf der offenen Ampel: wer sie sieht. */
    /**
     * Meldung bei der Anmeldung von Leitung und Technik, wenn eine der beiden Bremsen greift (dieselbe für beide,
     * damit niemand sie unterscheiden kann). Keine feste Wartezeit: hält jemand die Gesamtbremse mit vielen
     * Versuchen offen, dauert es länger als eine Viertelstunde; ein schon bekanntes Gerät kommt dann meist durch.
     */
    public const ANMELDUNG_GEBREMST_SATZ = 'Zu viele Versuche. Versuch es bitte später noch einmal, frühestens in einer Viertelstunde. '
        . 'Auf einem Gerät, auf dem du dich hier schon einmal angemeldet hast, geht es oft schon früher.';

    /** Auf der offenen Ampel statt der Anleitung für die Mitteilung (wenn Ntfy an ist): das Thema steht nur hinter dem Link. */
    public const OFFEN_NTFY_SATZ = 'Wie du dir bei Rot eine Mitteilung aufs Handy holst, steht auf der Seite mit dem Link von der Kita-Leitung.';

    public const OFFEN_SICHTBAR_SATZ = 'Die Ampel sieht jeder, der diese Adresse kennt. Namen und Plätze stehen hier nicht.';
    /** In den Fragen und Antworten der Eltern, bei „Was bedeuten die Farben der Ampel?“: wer die Farbe sieht. */
    public const OFFEN_FARBEN_SATZ = 'Die Farbe sieht jeder, der die Adresse dieser Seite kennt, auch ohne Link; bei Rot steht dort, dass du in deine Mails schauen sollst. '
        . 'Namen, Plätze und Kommentare siehst du nur mit dem Link von heute.';
    /** Bei der Leitung am Hinweis für Gelb. */
    public const GELB_OFFEN_SATZ = 'Der Hinweis steht auch auf der Ampel ohne Link, die jeder mit der Adresse sieht: schreib bitte keine Namen hinein.';
    /** Gesperrte Seite, wenn das Eltern-Passwort an ist und das Gerät es noch nicht kennt. */
    public const OFFEN_PASSWORT_SATZ = 'Die Ampel steht hier, sobald du die Seite auf diesem Gerät einmal mit dem Link und dem Eltern-Passwort geöffnet hast.';
    /** Für jeden Link, der nicht gilt (abgelaufen, erneuert oder falsch: nach außen dasselbe). */
    public const ABGELAUFEN_SATZ = 'Dieser Link ist abgelaufen. Den Link von heute bekommst du von der Kita-Leitung.';

    /**
     * Die gesperrte Seite: nur das Logo und ein Satz. Keine Namen, Gruppen,
     * Zahlen, keine Ampel, kein Datum; für alle gleich, egal ob heute etwas
     * ausgelöst ist. Für /l ohne Code, abgelaufene Links, die Bremse, Schritte
     * ohne Zugang und für die Hauptadresse, wenn das Eltern-Passwort an ist und
     * das Gerät es nicht kennt; sonst zeigt die Hauptadresse ohne Zugang die
     * offene Ampel (elternOffen).
     *
     * @param array<int,string> $saetze
     */
    public static function elternGesperrt(array $saetze = [self::GESPERRT_SATZ]): string
    {
        $inhalt = '<section class="karte gesperrt">';
        foreach ($saetze as $satz) {
            $inhalt .= '<p>' . e($satz) . '</p>';
        }
        return self::rahmen(self::$titel, $inhalt . '</section>');
    }

    /**
     * Die Leiste der Tage über der Ampel: heute und die Tage mit Rot oder Gelb
     * ($daten), der gezeigte Tag ist markiert. Nur ein Tag: keine Leiste.
     * Gleich auf der vollen Eltern-Seite und auf der offenen Ampel.
     *
     * @param array<int,string> $daten
     */
    private function tageLeiste(string $basis, string $datum, array $daten, string $heute, array $tauschTage = []): string
    {
        $leiste = $daten;
        if (!in_array($heute, $leiste, true)) {
            array_unshift($leiste, $heute);
        }
        if (!in_array($datum, $leiste, true)) {
            $leiste[] = $datum;
        }
        sort($leiste);
        if (count($leiste) < 2) {
            return '';
        }
        $worte = ['rot' => 'Rot', 'gelb' => 'Gelb', 'gruen' => 'Grün'];
        $html = '<nav class="tage reiter" aria-label="Tage zum Ansehen">';
        foreach ($leiste as $d) {
            $f = $this->nb->ampel($d);
            $html .= '<a href="' . e($basis . ($d === $heute ? '' : '?tag=' . $d)) . '"'
                . ($d === $datum ? ' class="aktiv" aria-current="page"' : '') . '>'
                . '<span class="licht klein ' . $f . ' an" aria-hidden="true"></span>'
                . e($d === $heute ? 'Heute, ' . nb_wochentag_kurz($d) : nb_wochentag_kurz($d) . ' ' . nb_datum_kurz($d))
                . '<span class="nur-lesen"> (' . $worte[$f] . ')</span>'
                . (in_array($d, $tauschTage, true) ? '<span class="tausch-hinweis"><span aria-hidden="true"> ⇄</span> Tauschangebot</span>' : '')
                . '</a>';
        }
        return $html . '</nav>';
    }

    /**
     * Ganz oben bei mehreren roten Tagen: je gewähltem Kind, an welchem Tag es einen Platz hat (nur zum Ansehen).
     * Grundlage ist „Mein Kind“: ohne gewähltes Kind oder bei nur einem roten Tag steht nichts da.
     * Noch nicht vergebene Tage stehen mit dabei („wird noch vergeben“).
     *
     * @param array<int,string> $daten Tage mit Notbetreuung oder Vorwarnung ab heute
     * @param array<int,int> $auswahl Ids der gewählten Kinder
     */
    private function meineTage(string $basis, string $heute, array $daten, array $auswahl): string
    {
        $rot = [];
        foreach ($daten as $d) {
            if ($d >= $heute && $this->nb->ampel($d) === 'rot') {
                $rot[] = $d;
            }
        }
        sort($rot);
        $kinder = [];
        foreach ($this->nb->kinder() as $kind) {
            if (in_array((int) $kind['id'], $auswahl, true)) {
                $kinder[] = $kind;
            }
        }
        if (count($rot) < 2 || count($kinder) === 0) {
            return '';
        }
        $html = '<section class="karte tage-uebersicht"><h2>Mein Kind an den roten Tagen</h2>'
            . '<table class="kinder"><thead><tr><th scope="col">Tag</th>';
        foreach ($kinder as $kind) {
            $html .= '<th scope="col">' . e(nb_kindname($kind)) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rot as $d) {
            $tage = $this->nb->tageAm($d);
            $stand = [];
            $laeuft = [];
            foreach ($tage as $bereich => $tag) {
                foreach ($this->nb->uebersicht($tag)['kinder'] as $k) {
                    $stand[(int) $k['id']] = (string) $k['stand'];
                }
                $laeuft[(string) $bereich] = $this->nb->anmeldenLaeuft($tag);
            }
            $html .= '<tr><th scope="row"><a href="' . e($basis . ($d === $heute ? '' : '?tag=' . $d)) . '">'
                . e($d === $heute ? 'Heute' : nb_datum_kurz($d)) . '</a></th>';
            foreach ($kinder as $kind) {
                $bereich = (string) $kind['bereich'];
                if (!isset($tage[$bereich])) {
                    $zelle = '<span class="leise">Normaler Betrieb</span>';
                } else {
                    $s = $stand[(int) $kind['id']] ?? 'ohne';
                    $zelle = $s === 'ohne' && $laeuft[$bereich]
                        ? '<span class="leise">wird noch vergeben</span>'
                        : self::markeEltern($s);
                }
                $html .= '<td data-label="' . e(nb_kindname($kind)) . '">' . $zelle . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></section>';
    }

    /**
     * Die offene Ampel: die Hauptadresse ohne Link des Tages. Für jeden, der
     * die Adresse kennt: die Farbe des Tages, der Text der Leitung (Hinweis bei
     * Gelb), die Leiste der Tage mit Rot oder Gelb, bei Rot der feste Satz
     * OFFEN_ROT_SATZ. Die Anleitung für Ntfy steht hier nicht (sie nennt das
     * Thema, und an ein offenes Thema könnte jeder senden), nur der Satz
     * OFFEN_NTFY_SATZ, dass sie auf der Seite mit dem Link steht.
     * Keine Namen, Gruppen, Kinder, Kommentare, Platz-Zahlen und Formulare; die
     * Antwort setzt kein Cookie (Web::elternOffen). Die Karte „gesperrt“ sagt,
     * wie man an den Rest kommt.
     *
     * @param array<int,string> $daten Tage mit Rot oder Gelb ab heute
     */
    public function elternOffen(string $datum, string $heute, array $daten): string
    {
        $nb = $this->nb;
        $inhalt = '<header class="kopf"><h1>' . e(self::$titel) . '</h1><p class="datum">' . e(nb_datum_lang($datum))
            . ($datum === $heute ? ' · heute' : '') . '</p></header>';
        $inhalt .= $this->tageLeiste('/', $datum, $daten, $heute);
        $farbe = $nb->ampel($datum);
        $tagWort = $datum === $heute ? 'heute' : 'an diesem Tag';
        if ($farbe === 'rot') {
            $tage = $nb->tageAm($datum);
            $ausgeloest = [];
            $normal = [];
            foreach (NB_BEREICHE as $bereich => $name) {
                if (isset($tage[$bereich])) {
                    $ausgeloest[] = $name;
                } else {
                    $normal[] = $name;
                }
            }
            $inhalt .= self::ampel(
                'rot',
                'Notbetreuung ' . $tagWort . ' für ' . implode(' und ', $ausgeloest) . '.'
                . (count($normal) > 0 ? ' ' . implode(' und ', $normal) . ' läuft normal.' : ''),
                self::abholHinweis($tage) . '<p class="hinweis"><strong>' . e(self::OFFEN_ROT_SATZ) . '</strong></p>'
            );
        } elseif ($farbe === 'gelb') {
            $hinweis = (string) $nb->gelbAm($datum);
            $inhalt .= self::ampel(
                'gelb',
                'Es kann sein, dass es ' . $tagWort . ' eine Notbetreuung gibt. Im Moment musst du nichts tun. Schau bitte später noch einmal hier vorbei.',
                $hinweis !== '' ? '<p class="hinweis"><strong>Hinweis der Leitung:</strong> ' . e($hinweis) . '</p>' : ''
            );
        } else {
            $inhalt .= self::ampel(
                'gruen',
                'Alles läuft normal, ' . $tagWort . ' gibt es keine Notbetreuung. Du musst nichts tun.'
            );
        }
        $inhalt .= '<section class="karte gesperrt"><p>' . e(self::OFFEN_SATZ) . '</p>'
            . '<p class="leise">' . e(self::OFFEN_SICHTBAR_SATZ) . '</p>'
            . ($nb->ntfyAn() && $nb->ntfyThema() !== '' ? '<p class="leise">' . e(self::OFFEN_NTFY_SATZ) . '</p>' : '')
            . '</section>';
        return self::rahmen(self::$titel, $inhalt, 'offene-ampel');
    }

    /** Der Satz oben auf der Seite des Teams. */
    public const TEAM_SATZ = 'Hier siehst du, welche Kinder heute und am nächsten Werktag in welchem Bereich kommen (am Freitag: Montag). '
        . 'Bis dahin kann sich noch etwas ändern: Schau an dem Tag früh bitte noch einmal hier vorbei.';

    /**
     * Die Seite des Teams (/team/<Schlüssel>): heute und darunter der nächste
     * Werktag (am Freitag und Samstag der Montag), beide gleich aufgebaut.
     * Nur lesen: keine Formulare, keine Knöpfe, kein Skript.
     * Die Vornamen stehen immer da, auch wenn die Leitung sie für die Eltern versteckt hat.
     */
    public function team(): string
    {
        $heute = $this->jetzt->format('Y-m-d');
        $inhalt = '<header class="kopf"><h1>' . e(self::$titel) . ' · Team</h1>'
            . '<p class="datum">Stand: ' . e(nb_uhrzeit($this->jetzt->format('Y-m-d H:i:s'))) . ' Uhr</p></header>'
            . '<p class="seite-zweck">' . e(self::TEAM_SATZ) . '</p>'
            . $this->teamTag($heute, 'Heute');
        // Rot gibt es nur an Werktagen: am Freitag zeigt die Seite darum den Montag, mit Wochentag in der Überschrift.
        $naechster = Notbetreuung::naechsterWerktag($heute);
        $inhalt .= $naechster === nb_tag_weiter($heute, 1)
            ? $this->teamTag($naechster, 'Morgen')
            : $this->teamTag($naechster, 'Nächster Werktag');
        return self::rahmen('Team · ' . self::$titel, $inhalt, 'team');
    }

    /** Ein Tag auf der Seite des Teams: je Bereich die Kinder mit sicherem und mit freiem Platz und die Abholzeit. */
    private function teamTag(string $datum, string $wann): string
    {
        $nb = $this->nb;
        $html = '<section class="karte team-tag"><h2>' . e($wann) . ', ' . e(nb_datum_lang($datum)) . '</h2>';
        $tage = $nb->tageAm($datum);
        if ($tage === []) {
            $html .= '<p class="team-normal"><strong>Normaler Betrieb</strong></p>';
            $gelb = $nb->gelbAm($datum);
            if ($gelb !== null) {
                $html .= '<p class="leise">Die Ampel steht auf Gelb: Es kann sein, dass es eine Notbetreuung gibt.'
                    . ($gelb !== '' ? ' Hinweis der Leitung: ' . e($gelb) : '') . '</p>';
            }
            return $html . '</section>';
        }
        foreach (NB_BEREICHE as $bereich => $name) {
            $html .= '<h3>' . e($name) . '</h3>';
            if (!isset($tage[$bereich])) {
                $html .= '<p class="team-normal">Normaler Betrieb</p>';
                continue;
            }
            $tag = $tage[$bereich];
            $u = $nb->uebersicht($tag);
            $listen = ['sicher' => [], 'not' => []];
            foreach ($u['kinder'] as $kind) {
                if (isset($listen[(string) $kind['stand']])) {
                    $listen[(string) $kind['stand']][] = '<li>' . e((string) $kind['name']) . ' <span class="leise">' . e((string) $kind['gruppe']) . '</span></li>';
                }
            }
            $abholen = Notbetreuung::abholzeit($tag);
            if ($abholen !== '') {
                $html .= '<p class="hinweis abholung"><strong>' . e(Notbetreuung::ABHOLEN_SATZ . $abholen) . '</strong></p>';
            }
            foreach (['sicher' => 'Sicherer Platz', 'not' => 'Freier Platz'] as $stand => $titel) {
                $html .= '<h4>' . $titel . ' (' . count($listen[$stand]) . ')</h4>'
                    . ($listen[$stand] === [] ? '<p class="leise">Keins.</p>' : '<ul class="team-kinder">' . implode('', $listen[$stand]) . '</ul>');
            }
            if ($nb->anmeldenLaeuft($tag)) {
                $html .= '<p class="leise">Die freien Plätze werden noch vergeben.</p>';
            } elseif ($u['frei'] > 0) {
                $html .= '<p class="leise">' . ($u['frei'] === 1 ? 'Ein Platz ist noch frei.' : $u['frei'] . ' Plätze sind noch frei.') . '</p>';
            }
        }
        return $html . '</section>';
    }

    public function elternPasswort(string $basis, ?array $meldung): string
    {
        $inhalt = '<header class="kopf"><h1>' . e(self::$titel) . '</h1></header>' . self::meldung($meldung)
            . '<section class="karte"><h2>Passwort</h2>'
            . '<p>Diese Seite ist mit einem Passwort geschützt. Du findest es in der Elterngruppe.</p>'
            . $this->form(
                $basis,
                ['aktion' => 'passwort'],
                '<label>Passwort <input type="password" name="passwort" required autocomplete="current-password"></label>'
                . self::knopf('Öffnen'),
                'stapel'
            )
            . '</section>';
        return self::rahmen(self::$titel, $inhalt);
    }

    /**
     * Die Rückfrage vor „Platz abgeben“, „Platz weitergeben“, „Tausch anbieten“
     * und „Tausch annehmen“ der Eltern: welches Kind, welcher Tag, an wen bzw.
     * mit wem, was danach nicht mehr geht. „Ja, …“ schickt dieselben Eingaben mit
     * dem Bestätigungs-Feld (und dem Schutzwert) noch einmal; „Abbrechen“ führt
     * zurück zu „Mein Kind“ und ändert nichts.
     *
     * @param array{aktion:string,tag:array<string,mixed>,kind:array<string,mixed>,felder:array<string,string|int>,an?:string,an_tag?:array<string,mixed>} $frage
     */
    public function elternFrage(string $basis, string $heute, array $frage): string
    {
        $aktion = (string) $frage['aktion'];
        $datum = (string) $frage['tag']['datum'];
        $kind = $frage['kind'];
        $wer = nb_kindname($kind) . ' (' . (string) $kind['gruppe'] . ')';
        $wann = nb_datum_lang($datum) . ($datum === $heute ? ' (heute)' : '');
        $an = (string) ($frage['an'] ?? '');
        $anDatum = (string) ($frage['an_tag']['datum'] ?? '');
        $anWann = $anDatum === '' ? '' : nb_datum_lang($anDatum) . ($anDatum === $heute ? ' (heute)' : '');
        $titel = [
            'abgabe' => 'Platz abgeben?',
            'weitergeben' => 'Platz weitergeben?',
            'tausch_anbieten' => 'Tausch anbieten?',
            'tausch_annehmen' => 'Tausch annehmen?',
            'tausch_ablehnen' => 'Tausch ablehnen?',
        ][$aktion] ?? 'Bitte bestätigen';
        // Zurück auf die Eltern-Seite des Tages, von dem der Klick kam; „Mein Kind“ steht dort gleich unter der Ampel.
        $seite = (string) ($frage['felder']['datum'] ?? '');
        $seite = nb_datum_gueltig($seite) ? $seite : $datum;
        $zurueck = $basis . ($seite !== $heute ? '?tag=' . $seite : '');

        $html = '<header class="kopf"><h1>' . e($titel) . '</h1><p class="datum">' . e(nb_datum_lang($datum))
            . ($datum === $heute ? ' · heute' : '') . '</p></header>'
            . '<section class="karte"><div class="bestaetigen eltern-frage" role="alert" aria-labelledby="eltern-frage-titel">'
            . '<h2 class="bestaetigen-titel" id="eltern-frage-titel">Bitte bestätigen</h2>';
        if ($aktion === 'abgabe') {
            $knopf = 'Ja, Platz abgeben';
            $html .= '<p class="warnung">Du gibst den Platz von ' . e($wer) . ' für ' . e($wann) . ' ab.</p>'
                . '<p>Der Platz wird sofort frei, und ein anderes Kind kann ihn nehmen. Für dein Kind zählt der Tag dann nicht. '
                . 'Wieder nehmen kannst du ihn nur, solange er noch frei ist. Hat ihn ein anderes Kind genommen, ist er weg.</p>';
        } elseif ($aktion === 'tausch_anbieten') {
            $knopf = 'Ja, Tausch anbieten';
            $html .= '<p class="warnung">Du bietest den Platz von ' . e($wer) . ' für ' . e($wann) . ' gegen den Platz von '
                . e($an) . ' für ' . e($anWann) . ' an.</p>'
                . '<p>Noch ändert sich nichts. Erst wenn die Eltern des anderen Kindes bei „Mein Kind“ annehmen, tauschen beide Plätze in einem Schritt. '
                . 'Die Seite sagt ihnen nicht Bescheid: sprich dich bitte selbst mit ihnen ab. Bis dahin kannst du das Angebot zurückziehen. '
                . 'Nach dem Tausch holt nur die Leitung die Plätze zurück.</p>';
        } elseif ($aktion === 'tausch_annehmen') {
            $knopf = 'Ja, Tausch annehmen';
            $html .= '<p class="warnung">Du tauschst den Platz von ' . e($wer) . ' für ' . e($wann) . ' gegen den Platz von '
                . e($an) . ' für ' . e($anWann) . '.</p>'
                . '<p>Beide Plätze wechseln sofort: dein Kind kommt dann am ' . e(nb_datum_lang($anDatum)) . ' statt am ' . e(nb_datum_lang($datum)) . '. '
                . 'Zurückholen kannst du den Platz nicht selbst, das kann nur die Leitung.</p>';
        } elseif ($aktion === 'tausch_ablehnen') {
            $knopf = 'Ja, Tausch ablehnen';
            $html .= '<p class="warnung">Du lehnst den Tausch ab: den Platz von ' . e($wer) . ' für ' . e($wann) . ' gegen den Platz von '
                . e($an) . ' für ' . e($anWann) . '.</p>'
                . '<p>Das Angebot ist danach gelöscht, die Plätze bleiben, wie sie sind. Wenn ihr doch tauschen wollt, '
                . 'muss die andere Familie es noch einmal anbieten.</p>';
        } else {
            $knopf = 'Ja, Platz weitergeben';
            $html .= '<p class="warnung">Du gibst den Platz von ' . e($wer) . ' für ' . e($wann) . ' an ' . e($an) . ' weiter.</p>'
                . '<p>Der Platz geht sofort an dieses Kind. Zurückholen kannst du ihn nicht selbst, das kann nur die Leitung. '
                . 'Direkt wieder nehmen wie nach „Platz abgeben“ geht danach nicht.</p>';
        }
        $html .= $this->form(
            $basis,
            $frage['felder'] + ['aktion' => $aktion, 'bestaetigung' => self::ELTERN_BESTAETIGUNG],
            '<p class="knoepfe">' . self::knopf($knopf, 'warn')
            . '<a class="knopf zweit" href="' . e($zurueck) . '">Abbrechen</a></p>',
            'stapel'
        );
        return self::rahmen($titel, $html . '</div></section>');
    }

    /**
     * @param array<int,string> $daten Tage mit Notbetreuung ab heute
     * @param array<int,int> $auswahl
     */
    public function eltern(string $basis, string $datum, string $heute, array $daten, array $auswahl, ?array $meldung): string
    {
        $nb = $this->nb;
        $tage = $nb->tageAm($datum);
        $alleKinder = $nb->kinder();
        $felder = ['datum' => $datum];
        // Sind die Namen versteckt, steht ohne Eingabe kein Kindername auf der Seite.
        $versteckt = $nb->namenVersteckt();

        $inhalt = self::neuHierHinweis() . '<header class="kopf"><h1>' . e(self::$titel) . '</h1><p class="datum">' . e(nb_datum_lang($datum))
            . ($datum === $heute ? ' · heute' : '') . '</p></header>';
        $inhalt .= self::meldung($meldung);

        $farbe = $nb->ampel($datum);
        $tagWort = $datum === $heute ? 'heute' : 'an diesem Tag';

        // Die Leiste der Tage: heute und die Tage mit Rot oder Gelb, über der Ampel; der gezeigte Tag ist markiert.
        $tauschTage = [];
        foreach ($nb->tauschAngebote($auswahl) as $angebot) {
            $tauschTage[] = (string) $angebot['von_tag']['datum'];
            $tauschTage[] = (string) $angebot['an_tag']['datum'];
        }
        $inhalt .= $this->tageLeiste($basis, $datum, $daten, $heute, array_values(array_unique($tauschTage)));
        $inhalt .= $this->meineTage($basis, $heute, $daten, $auswahl);

        // Bei Rot eine Hülle für zwei Spalten auf breiten Bildschirmen (links Ampel, Mein Kind,
        // Kommentare; rechts die Listen). Am Handy ändert sie nichts.
        $inhalt .= $farbe === 'rot' ? '<div class="rot-raster">' : '';

        // Die Ampel des Tages
        if ($farbe === 'rot') {
            $ausgeloest = [];
            $normal = [];
            foreach (NB_BEREICHE as $bereich => $name) {
                if (isset($tage[$bereich])) {
                    $ausgeloest[] = $name;
                } else {
                    $normal[] = $name;
                }
            }
            $inhalt .= self::ampel(
                'rot',
                'Notbetreuung ' . $tagWort . ' für ' . implode(' und ', $ausgeloest) . '. Schau bitte unten nach deinem Kind.'
                . (count($normal) > 0 ? ' ' . implode(' und ', $normal) . ' läuft normal.' : ''),
                self::abholHinweis($tage) . $this->streckeHinweis($datum, $tage)
            );
        } elseif ($farbe === 'gelb') {
            $hinweis = (string) $nb->gelbAm($datum);
            $inhalt .= self::ampel(
                'gelb',
                'Es kann sein, dass es ' . $tagWort . ' eine Notbetreuung gibt. Im Moment musst du nichts tun. Schau bitte später noch einmal hier vorbei.',
                $hinweis !== '' ? '<p class="hinweis"><strong>Hinweis der Leitung:</strong> ' . e($hinweis) . '</p>' : ''
            );
        } else {
            $inhalt .= self::ampel(
                'gruen',
                'Alles läuft normal, ' . $tagWort . ' gibt es keine Notbetreuung. Du musst nichts tun.'
            );
        }

        // „Fragen und Antworten“ erklärt die Vergabe, die für diesen Tag gilt: bei Rot die des
        // ausgelösten Tages (je Bereich), sonst die eingestellte (sie gilt beim nächsten Auslösen).
        $arten = [];
        foreach ($tage as $bereich => $tag) {
            $arten[nb_bereich_name((string) $bereich)] = $nb->artVon($tag);
        }
        if (count($arten) === 0) {
            $arten[''] = $nb->vergabeArt();
        }
        // Bei Rot nennt die Antwort zu den Plätzen auch die Zahl, die an diesem Tag gilt (je ausgelöstem Bereich).
        $plaetzeAmTag = [];
        $sicherAmTag = [];
        foreach (NB_BEREICHE as $bereich => $name) {
            if (isset($tage[$bereich])) {
                $plaetzeAmTag[$name] = (int) $tage[$bereich]['plaetze'];
                $sicherAmTag[$name] = Notbetreuung::sicherAmTag($tage[$bereich]);
            }
        }

        // Ganz unten: „So geht's“, die Fragen und Antworten und, bei jeder Farbe (vor dem Fuß), wie man die Mitteilung bei Rot einrichtet.
        $ntfy = self::ntfyKarte($nb->ntfyAn(), $nb->ntfyAdresse(), $nb->ntfyThema());

        // Nur bei Rot gibt es etwas zu tun.
        if ($farbe !== 'rot') {
            return self::rahmen(self::$titel, $inhalt . $this->soGehts('eltern', $versteckt, $arten) . $this->faq($versteckt, $arten, $plaetzeAmTag, $sicherAmTag) . $ntfy, 'ampel-' . $farbe, '/hinweis.js');
        }

        // Übersichten je Bereich
        $uebersichten = [];
        $standJeKind = [];
        foreach ($tage as $bereich => $tag) {
            $uebersichten[$bereich] = $nb->uebersicht($tag);
            foreach ($uebersichten[$bereich]['kinder'] as $kind) {
                $standJeKind[(int) $kind['id']] = (string) $kind['stand'];
            }
        }

        // Die Kommentare des Tages, bei mehreren roten Tagen hintereinander die der ganzen
        // Strecke; einmal geholt: für die kurze Zeile hier und die Karte unten.
        $kommentare = $nb->kommentare($datum);
        $strecke = $nb->rotStrecke($datum);

        // Am Handy stehen die Kommentare weit unten: hier der neueste als kurze Zeile,
        // mit Sprung zur Karte. Ohne Kommentare nichts; ab 60rem ausgeblendet (app.css).
        if (count($kommentare) > 0) {
            $neuester = $kommentare[count($kommentare) - 1];
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) $neuester['text']));
            if (nb_laenge($text) > 100 && preg_match('/^.{100}/us', $text, $anfang) === 1) {
                $text = rtrim($anfang[0]) . '…';
            }
            $inhalt .= '<p class="kommentar-kurz"><span class="von">' . e((string) $neuester['von']) . '</span> '
                . '<span class="zeit">' . e(self::kommentarZeit($neuester, $strecke)) . '</span> ' . e($text) . ' '
                . '<a href="#kommentare">' . (count($kommentare) === 1 ? 'Zu den Kommentaren' : 'Alle ' . count($kommentare) . ' Kommentare') . '</a></p>';
        }

        // Mein Kind
        $inhalt .= '<section class="karte mein"><h2>Mein Kind</h2>';
        $gewaehlt = [];
        foreach ($alleKinder as $kind) {
            if (in_array((int) $kind['id'], $auswahl, true)) {
                $gewaehlt[] = $kind;
            }
        }
        if ($versteckt) {
            // Keine Ankreuz-Liste; Vorname und Gruppe eintippen, bei Geschwistern nacheinander.
            if (count($gewaehlt) === 0) {
                $inhalt .= '<p>Gib den Vornamen deines Kindes ein und wähl seine Gruppe. Dann siehst du, ob es einen Platz hat.</p>'
                    . $this->eingabeForm($basis, $felder);
            } else {
                $entfernen = '';
                foreach ($gewaehlt as $kind) {
                    $inhalt .= $this->meinKind($basis, $felder, $kind, $tage, $uebersichten, $standJeKind, true);
                    $entfernen .= $this->form(
                        $basis,
                        $felder + ['aktion' => 'entfernen', 'kind_id' => (int) $kind['id']],
                        self::knopf(nb_kindname($kind) . ' von diesem Gerät entfernen', 'klein zweit'),
                        'inline'
                    );
                }
                $inhalt .= '<details class="wechsel"><summary>Kind neu auswählen</summary>'
                    . '<p>Bei Geschwistern: noch ein Kind eingeben.</p>' . $this->eingabeForm($basis, $felder)
                    . '<div>' . $entfernen . '</div></details>';
            }
        } elseif (count($gewaehlt) === 0) {
            // Die lange Ankreuz-Liste ist zugeklappt, damit die Liste mit den Plätzen direkt unter der Ampel steht.
            $inhalt .= '<p>Du hast noch kein Kind ausgewählt. Die Liste mit den Plätzen steht gleich hier darunter. '
                . 'Um einen Platz abzugeben oder zu belegen, wähle zuerst dein Kind aus (bei Geschwistern mehrere).</p>'
                . '<details class="wechsel"><summary>Dein Kind auswählen</summary>'
                . $this->auswahlForm($basis, $felder, $alleKinder, $auswahl) . '</details>';
        } else {
            foreach ($gewaehlt as $kind) {
                $inhalt .= $this->meinKind($basis, $felder, $kind, $tage, $uebersichten, $standJeKind);
            }
            $inhalt .= '<details class="wechsel"><summary>Kind neu auswählen</summary>'
                . $this->auswahlForm($basis, $felder, $alleKinder, $auswahl) . '</details>';
        }
        $inhalt .= '</section>';

        // Listen je Bereich
        $inhalt .= '<div class="listen">';
        foreach ($uebersichten as $bereich => $u) {
            $inhalt .= $versteckt ? $this->elternZahlen((string) $bereich, $u) : $this->elternListe((string) $bereich, $u, $auswahl);
        }
        $inhalt .= '</div>';

        // Den Verlauf sieht nur die Leitung (Seite „Tag“). Eltern nehmen einen
        // eigenen Schritt bei „Mein Kind“ zurück: Platz wieder nehmen oder abgeben.

        // Kommentare
        $inhalt .= '<section class="karte" id="kommentare"><h2>' . e(self::kommentarUeberschrift($strecke)) . '</h2>';
        if (count($kommentare) === 0) {
            $inhalt .= '<p class="leise">Noch keine Kommentare.</p>';
        } else {
            $inhalt .= '<ul class="kommentare">';
            foreach ($kommentare as $k) {
                $inhalt .= '<li><p class="von">' . e((string) $k['von']) . ' <span class="zeit">'
                    . e(self::kommentarZeit($k, $strecke)) . '</span></p><p>' . nl2br(e((string) $k['text'])) . '</p></li>';
            }
            $inhalt .= '</ul>';
        }
        if (count($gewaehlt) > 0) {
            $inhalt .= $this->form(
                $basis,
                $felder + ['aktion' => 'kommentar'],
                '<label>Kommentar schreiben <textarea name="text" rows="2" maxlength="500" required></textarea></label>'
                // Ein Satz: wer mitliest und was nicht hineingehört.
                . '<p class="leise">' . e($versteckt ? self::KOMMENTAR_SATZ_VERSTECKT : self::KOMMENTAR_SATZ) . '</p>'
                . self::knopf('Kommentar senden', 'zweit'),
                'stapel'
            );
        } else {
            $inhalt .= '<p class="leise">' . ($versteckt ? 'Um zu schreiben, gib oben zuerst dein Kind ein.' : 'Um zu schreiben, wähle oben zuerst dein Kind aus.') . '</p>';
        }
        $inhalt .= '</section>';

        $inhalt .= '</div>';
        $inhalt .= $this->soGehts('eltern', $versteckt, $arten); // „So geht's“ vor den Fragen und Antworten
        $inhalt .= $this->faq($versteckt, $arten, $plaetzeAmTag, $sicherAmTag);
        $inhalt .= $ntfy;
        $inhalt .= '<footer class="fuss"><p>Die Leitung sieht alle Änderungen. Deine Auswahl „Mein Kind“ wird nur auf diesem Gerät gespeichert.</p></footer>';
        return self::rahmen(self::$titel, $inhalt, 'ampel-rot', '/hinweis.js');
    }

    /**
     * Die einzigen Links nach außen: die Seite von ntfy und die App in
     * den beiden Läden, die Demo für Eltern (Hinweis „Neu hier?“ oben auf der
     * Eltern-Seite), dazu der Quellcode unten auf jeder Seite (QUELLCODE).
     * Nur Links (<a href>), nichts wird geladen. Die feste Liste
     * steht auch in tests/run.php (NB_LINKS_NACH_AUSSEN).
     */
    public const NTFY_SEITE = 'https://ntfy.sh';
    public const NTFY_GOOGLE_PLAY = 'https://play.google.com/store/apps/details?id=io.heckel.ntfy';
    public const NTFY_APP_STORE = 'https://apps.apple.com/app/ntfy/id1625396347';
    /** Die öffentliche Demo für Eltern: der Hinweis „Neu hier?“ oben auf der Eltern-Seite verlinkt sie (in neuem Tab). */
    public const DEMO_ELTERN = 'https://gegenschuss.github.io/kita-ampel/demo/';

    /** Ein Link nach außen: nur eine der Adressen oben, ohne Referrer; $neuerTab: öffnet in einem neuen Tab. */
    public static function linkNachAussen(string $adresse, string $text, bool $neuerTab = false): string
    {
        return '<a href="' . e($adresse) . '" rel="noopener noreferrer"' . ($neuerTab ? ' target="_blank"' : '') . '>' . e($text) . '</a>';
    }

    /**
     * Der Hinweis oben auf der Eltern-Seite: „Neu hier?“ mit Link auf die Demo für
     * Eltern, in der man frei herumklicken kann. Er ist versteckt; public/hinweis.js zeigt ihn je Gerät einmal
     * (gemerkt im Browser, nichts auf dem Server), ✕ schließt ihn. Ohne Skript kein Hinweis.
     */
    private static function neuHierHinweis(): string
    {
        return '<aside class="neu-hier" id="neu-hier" hidden>'
            . '<p>Neu hier? ' . self::linkNachAussen(self::DEMO_ELTERN, 'Probier die Demo aus.', true) . '</p>'
            . '<a class="zu" href="#neu-hier" role="button" aria-label="Hinweis schließen">✕</a></aside>';
    }

    /**
     * Das erste Wort „Ntfy“ in schon maskiertem Text als Link zur Seite von ntfy.
     * Ohne das Wort bleibt der Text, wie er ist.
     */
    public static function ntfyVerlinkt(string $html): string
    {
        return (string) preg_replace('~\bNtfy\b~', self::linkNachAussen(self::NTFY_SEITE, 'Ntfy'), $html, 1);
    }

    /** In der Anleitung der Eltern nur bei einem eigenen Server (nicht ntfy.sh). */
    public const NTFY_AKKU_SATZ = 'Nur bei Android: ntfy zeigt dann dauernd einen kleinen Hinweis oben in der Leiste und braucht etwas mehr Akku. '
        . 'Schalte in den Einstellungen des Handys das Akku-Sparen für ntfy aus. Sonst kommt die Mitteilung zu spät oder gar nicht.';

    /**
     * Kleine Anleitung für die Eltern: die Mitteilung bei Rot über Ntfy am Handy
     * einrichten. Leer, wenn Ntfy bei Eltern nicht ankommen kann (kein Thema
     * oder von der Leitung ausgeschaltet). Bekommt nur Server und Thema, nie
     * den Zugangs-Schlüssel. Server '' oder ntfy.sh: die Anleitung für ntfy.sh;
     * ein eigener Server: zusätzlich seine Adresse und der Hinweis zum Akku
     * bei Android. Verlinkt die Seite von ntfy und die App in den Läden, lädt nichts.
     */
    public static function ntfyKarte(bool $an, string $adresse, string $thema): string
    {
        if (!$an || $thema === '') {
            return '';
        }
        $schritte = [
            'Lade die App „ntfy“ (' . self::linkNachAussen(self::NTFY_APP_STORE, 'App Store') . ' oder '
            . self::linkNachAussen(self::NTFY_GOOGLE_PLAY, 'Google Play') . '). Die App kostet nichts und braucht kein Konto.',
            'Öffne die App und tippe auf das Plus.',
            'Trag bei „Thema“ (Topic) genau das ein: <code>' . e($thema) . '</code>',
        ];
        $eigener = trim($adresse) !== '' && !Ntfy::istVorgabe($adresse);
        if ($eigener) {
            $schritte[] = 'Schalte „Anderen Server verwenden“ (Use another server) ein und trag diese Adresse ein: <code>' . e($adresse) . '</code>';
        }
        $schritte[] = 'Tippe auf „Abonnieren“ (Subscribe) und erlaube der App Mitteilungen.';
        if ($eigener) {
            $schritte[] = self::NTFY_AKKU_SATZ;
        }
        // Die ganze Karte ist zu: eine Zeile, darin gleich der Satz und die Schritte.
        return '<section class="karte ntfy-anleitung"><details class="klappe" id="' . self::NTFY_ANKER . '"><summary><h2>Mitteilung aufs Handy bei Rot</h2></summary>'
            . '<p class="leise">' . self::ntfyVerlinkt('Freiwillig: Mit der App Ntfy bekommst du eine kurze Mitteilung aufs Handy, sobald die Ampel auf Rot springt.') . '</p>'
            . '<ol><li>' . implode('</li><li>', $schritte) . '</li></ol>'
            . '<p>In der Mitteilung steht nur ein kurzer Text der Leitung, kein Name und kein Link. Die Plätze siehst du weiter nur hier.</p>'
            . '<p>Ntfy ist ein eigener Dienst und gehört nicht zu dieser Seite. Dein Handy verbindet sich dafür mit dem Server von Ntfy; '
            . 'diese Seite erfährt nicht, wer das Thema abonniert hat. Zum Abbestellen löschst du das Thema in der App.</p>'
            . '</details></section>';
    }

    /**
     * Fragen und Antworten für die Eltern: die Regeln der Vergabe in
     * einfachen Worten. Die Zahlen kommen aus den Einstellungen, damit der
     * Text stimmt, wenn die Leitung sie ändert. Wer hier etwas ändert, ändert
     * nur den Text: gerechnet wird in Vergabe.php und Notbetreuung.php.
     */
    /**
     * @param array<string,string> $arten Bereich (Anzeige) => Art der Vergabe der freien Plätze;
     *        '' als Schlüssel, wenn kein Tag ausgelöst ist (dann gilt die eingestellte Art)
     * @param array<string,int> $plaetzeAmTag Bereich (Anzeige) => Plätze des ausgelösten Tages;
     *        leer bei Grün und Gelb (dann fehlt der Satz mit der Zahl des Tages)
     * @param array<string,int> $sicherAmTag Bereich (Anzeige) => höchstens so viele sichere Plätze am
     *        ausgelösten Tag; für die übrigen Bereiche gilt die Einstellung
     */
    private function faq(bool $versteckt = false, array $arten = ['' => 'sofort'], array $plaetzeAmTag = [], array $sicherAmTag = []): string
    {
        $nb = $this->nb;
        // Je Bereich: die Zahl des ausgelösten Tages, sonst die eingestellte (sie gilt beim nächsten Auslösen).
        $sicher = [];
        foreach (NB_BEREICHE as $bereich => $name) {
            $sicher[$name] = $sicherAmTag[$name] ?? $nb->sicherePlaetze($bereich);
        }
        $vorgaben = [];
        foreach (NB_BEREICHE as $bereich => $name) {
            $vorgaben[] = $nb->vorgabePlaetze($bereich) . ' Plätze für ' . $name;
        }
        $amTag = [];
        foreach ($plaetzeAmTag as $name => $zahl) {
            $amTag[] = $zahl . ($zahl === 1 ? ' Platz' : ' Plätze') . ' für ' . $name;
        }
        $satzAmTag = count($amTag) > 0 ? 'An diesem Tag gibt es ' . e(implode(' und ', $amTag)) . '. ' : '';
        $fragen = [
            'Was bedeuten die Farben der Ampel?' =>
                '<strong>Grün:</strong> Alles läuft normal, du musst nichts tun. '
                . '<strong>Gelb:</strong> Die Leitung warnt vor. Es kann eine Notbetreuung geben, du musst noch nichts tun. '
                . '<strong>Rot:</strong> Es gibt eine Notbetreuung. Dann können nicht alle Kinder kommen, und die Plätze werden nach den Regeln hier vergeben. '
                . e(self::OFFEN_FARBEN_SATZ),
            'Wie viele Plätze gibt es bei einer Notbetreuung?' =>
                $satzAmTag . 'Die Leitung legt die Zahl für jeden Tag fest, getrennt für ' . e(implode(' und ', NB_BEREICHE)) . '. Üblich sind '
                . e(implode(' und ', $vorgaben)) . '. ' . e(self::sicherSatz($sicher)),
            'Wer bekommt zuerst einen Platz?' =>
                'Für jedes Kind wird mitgezählt, wie oft es bei einer Notbetreuung schon einen Platz hatte. '
                . 'Die Plätze, die gleich beim Auslösen vergeben werden, gehen an die Kinder, die bisher am seltensten einen Platz hatten. '
                . 'So kommen mit der Zeit alle gleich oft an die Reihe.',
            'Was passiert bei Gleichstand?' =>
                'Dann ist das Kind vorn, das am längsten keinen Platz hatte. Ist auch das gleich, entscheidet das Los. '
                . 'Gelost wird einmal, wenn die Leitung den Tag auslöst; danach ändert sich die Reihenfolge nicht mehr.',
            'Mein Kind ist krank oder im Urlaub. Verliert es seinen Anspruch?' =>
                'Nein. Ist dein Kind im Kalender der Leitung als abwesend eingetragen, wird es an dem Tag übersprungen und nicht gezählt. '
                . 'Beim nächsten Mal ist es entsprechend weiter vorn.',
            'Wie bekommt mein Kind einen freien Platz?' => $this->faqNotplatz($arten, $versteckt),
            self::STRECKE_FRAGE => $this->faqStrecke($arten),
            'Was passiert, wenn ich den Platz abgebe?' =>
                'Der Platz wird frei, und ein anderes Kind kann ihn nehmen. Für dein Kind zählt der Tag dann nicht, '
                . 'es ist beim nächsten Mal weiter vorn. Solange der Platz noch frei ist, kannst du ihn mit einem Klick wieder nehmen. '
                . 'Vor dem Abgeben und Weitergeben fragt die Seite noch einmal nach; erst „Ja, Platz abgeben“ bzw. „Ja, Platz weitergeben“ führt es aus. '
                . 'Soll der Platz an ein bestimmtes Kind gehen, nimm „Platz direkt weitergeben an …“ (nächste Frage).',
            'Kann ich den Platz direkt an ein bestimmtes Kind geben?' =>
                'Ja, solange der Tag offen ist, und mit jedem Platz deines Kindes. Bei „Mein Kind“ steht neben „Platz abgeben“ '
                . 'der Punkt „Platz direkt weitergeben an …“. Dort '
                . ($versteckt
                    ? 'tippst du den Vornamen des anderen Kindes ein und wählst seine Gruppe. '
                    : 'wählst du das andere Kind aus. ')
                . 'Es muss im selben Bereich sein (' . e(implode(' oder ', NB_BEREICHE)) . ') und darf an dem Tag keinen Platz haben, '
                . 'nicht abwesend und nicht gestrichen sein. '
                . (in_array('sofort', $arten, true)
                    ? 'Sind mehrere Tage hintereinander Rot, geht der Platz bis zum Vorabend um 18 Uhr nur an ein Kind, das in diesen Tagen noch keinen Platz hat; '
                        . 'gibt es keins, steht dort statt des Knopfs ein kurzer Satz. '
                    : '')
                . 'Der Platz geht sofort an dieses Kind und ist dazwischen nie frei; '
                . 'die Zahl der freien Plätze bleibt gleich. Beim Zählen bekommt das andere Kind +1 wie bei jedem anderen Platz, '
                . 'dein Kind zählt nicht und ist beim nächsten Mal weiter vorn. Die Eltern des anderen Kindes müssen nicht zustimmen '
                . 'und können den Platz wie jeden anderen wieder abgeben. Zurückholen kannst du ihn nicht selbst, das kann nur die Leitung. '
                . 'Einen freien Platz nimmt dein Kind danach nur wie alle anderen; direkt wieder nehmen wie nach „Platz abgeben“ geht nicht.',
            'Kann ich tauschen?' =>
                'Ja, wenn an mehreren Tagen Rot ist und beide Tage noch offen sind. Bei „Mein Kind“ steht an einem Tag, an dem dein Kind einen Platz hat, '
                . '„Platz tauschen …“. Dort '
                . ($versteckt
                    ? 'wählst du den anderen Tag und tippst Vornamen und Gruppe des Kindes ein, das an diesem Tag einen Platz hat. '
                    : 'wählst du einen anderen Tag und ein Kind, das an diesem Tag einen Platz hat. ')
                . 'Es muss im selben Bereich sein (' . e(implode(' oder ', NB_BEREICHE)) . ') und darf an deinem Tag keinen Platz haben. '
                . 'Daraus wird ein Angebot, noch ändert sich nichts. Die Eltern des anderen Kindes sehen es bei „Mein Kind“ und nehmen es an oder lehnen es ab. '
                . 'Die Seite sagt ihnen nicht Bescheid: sprecht euch bitte selbst ab. Erst beim Annehmen tauschen beide Plätze in einem Schritt; '
                . 'an beiden Tagen bleibt die Zahl der freien Plätze gleich. Beim Zählen bekommt jedes Kind +1 für den Tag, an dem es kommt. '
                . 'Bis dahin kannst du dein Angebot zurückziehen. Ändert sich vorher etwas an den Plätzen der beiden Kinder an diesen Tagen, '
                . 'oder ist einer der Tage nicht mehr offen, gilt das Angebot nicht mehr. Für jedes Kind gibt es an einem Tag höchstens ein offenes Angebot. '
                . 'Einen Tausch zurückholen kann nur die Leitung, und nur beide Plätze zusammen.',
            'Was passiert, wenn die Kita Plätze streichen muss?' =>
                'Fällt noch mehr Personal aus, kann die Leitung die Zahl der Plätze an einem Tag senken, auch wenn schon alle belegt sind. '
                . 'Dann weichen zuerst die Plätze, die Kinder als freie Plätze bekommen haben (dazu gehören auch direkt weitergegebene Plätze), der zuletzt vergebene zuerst. '
                . 'Reicht das nicht, weichen zur Not auch die Plätze vom Auslösen, ebenfalls der zuletzt vergebene zuerst. Bei „Mein Kind“ steht dann, dass die Leitung den Platz streichen musste, weil Personal fehlt. '
                . 'Wieder nehmen kannst du diesen Platz nicht. Für dein Kind zählt der Tag nicht, es ist beim nächsten Mal weiter vorn.',
            'Wann wird gezählt?' =>
                'Am Abend des Tages um ' . e($nb->schliesszeit()) . ' Uhr, oder früher, wenn die Leitung den Tag sperrt. '
                . 'Jedes Kind, das dann einen Platz hat, wird einmal gezählt. Nicht gezählt wird, wer ohne Platz geblieben ist, '
                . 'wer den Platz abgegeben hat und wer nicht gekommen ist und von der Leitung gestrichen wurde.',
            'Was gilt für neue Kinder?' =>
                'Ein neues Kind startet mit dem Durchschnitt seines Bereichs, ebenso ein Kind, das von U3 nach Ü3 wechselt. '
                . 'So ist es weder lange allein vorn noch im Nachteil.',
            'Und Geschwister?' =>
                'Jedes Kind zählt für sich. Bekommt nur eins deiner Kinder einen Platz, kannst du ihn abgeben, oder du fragst die Leitung, '
                . 'ob sie dem Geschwisterkind einen freien Platz gibt. Du kannst auf einem Gerät mehrere Kinder auswählen.',
            'Wer kann was ändern?' =>
                'Du änderst nur dein eigenes Kind (beim Weitergeben bekommt ein anderes Kind seinen Platz), und nur solange der Tag offen ist. Danach und für alles andere ist die Leitung da. '
                . 'Wer wann was geändert hat, sieht nur die Leitung.',
        ];
        // Die Frage zur Mail nur, wenn die Mail an die Eltern eingerichtet ist.
        if ($nb->mailBereit('eltern')) {
            $fragen['Wie bekomme ich die Mail bei Rot?'] =
                'Springt die Ampel auf Rot, schickt die App von selbst eine Mail mit dem Link an den Verteiler der Eltern, über den du auch sonst Mails der Kita bekommst. '
                . 'Der Betreff ist immer gleich: ' . e(self::MAIL_BETREFF_SATZ) . ' '
                . 'Damit kannst du in deinem Mailprogramm eine Filterregel anlegen, zum Beispiel damit die Mail oben steht oder dein Handy Bescheid gibt.';
        }
        $fragen += [
            'Was merkt sich die Seite?' =>
                'Es gibt keine Konten, und deine E-Mail-Adresse kennt die Seite nicht. Dir persönlich schreibt sie nie. '
                . 'Springt die Ampel auf Rot, kann die App eine Mail mit dem Link des Tages an den Verteiler der Eltern schicken; sie kennt dafür nur die Adresse des Verteilers. '
                . 'Bei Rot kann die Seite außerdem eine kurze Mitteilung über '
                . self::linkNachAussen(self::NTFY_SEITE, 'Ntfy') . ' senden, wenn die Leitung das eingeschaltet hat. '
                . 'Auf deinem Gerät merkt sie sich ein Jahr lang in einem Cookie, welches Kind du ausgewählt hast. '
                . 'So musst du es beim nächsten Besuch nicht neu wählen.',
        ];
        if (count(array_diff(array_values($arten), ['sofort'])) > 0) {
            // Nur bei „Losen“ und „Der Reihe nach“
            $fragen['Was passiert nach der Vergabe?'] =
                'Wird danach noch ein Platz frei, bekommt ihn, wer zuerst kommt, wie sonst auch. Bleiben bei der Vergabe Plätze übrig, '
                . 'kann sie ebenfalls jeder sofort nehmen. Niemand rückt von selbst nach: die Seite meldet sich nicht, wenn ein Platz frei wird, und ein Kind bekäme sonst '
                . 'einen Platz, ohne dass seine Eltern es merken. Hat es für dein Kind nicht gereicht, schau also ruhig später noch einmal vorbei.';
            $fragen['Kann ich abgeben oder weitergeben, solange das Anmelden läuft?'] =
                'Ja. Gibst du in der Zeit einen Platz ab, kommt er zu den freien Plätzen, die am Ende vergeben werden; bis zur Vergabe '
                . 'kannst du ihn mit einem Klick wieder nehmen. Gibst du ihn direkt an ein anderes Kind weiter, hat es den Platz sofort. '
                . 'War es angemeldet, ist seine Anmeldung damit erledigt. Dein Kind kann sich danach wie alle anderen für einen freien Platz anmelden; '
                . 'direkt wieder nehmen geht nur nach einem „Platz abgeben“.';
        }
        if ($versteckt) {
            $fragen['Warum sehe ich keine Namen?'] =
                'Die Leitung hat die Namen auf dieser Seite versteckt, damit niemand die ganze Kinderliste lesen kann. '
                . 'Du siehst nur die Zahlen. Gib den Vornamen deines Kindes ein und wähl seine Gruppe, dann siehst du seinen Stand. '
                . 'Nach mehreren falschen Versuchen ist eine Viertelstunde Pause. Wer einen Kommentar schreibt, zeigt damit den Vornamen seines Kindes.';
        }
        // Die ganze Karte ist zu: eine Zeile mit der Zahl der Fragen, darin jede Frage für sich.
        $html = '<section class="karte faq"><details class="klappe"><summary><h2>Fragen und Antworten (' . count($fragen) . ')</h2></summary>'
            . '<p class="leise">So werden die Plätze bei einer Notbetreuung vergeben.</p><div class="fragen">';
        foreach ($fragen as $frage => $antwort) {
            $html .= '<details class="zeile"><summary>' . e($frage) . '</summary><p>' . $antwort . '</p></details>';
        }
        return $html . '</div></details></section>';
    }

    /**
     * Antwort auf „Wie bekommt mein Kind einen freien Platz?“ je Art der Vergabe. Gelten in
     * U3 und Ü3 verschiedene Arten (umgeschaltet zwischen zwei Auslösungen),
     * steht jede mit ihrem Bereich da.
     *
     * @param array<string,string> $arten Bereich (Anzeige) => Art
     */
    private function faqNotplatz(array $arten, bool $versteckt): string
    {
        $anfang = 'Frei ist ein Platz, der an dem Tag noch niemandem gehört: von Anfang an, oder weil jemand seinen Platz abgegeben hat. ';
        $zaehlt = 'Ein freier Platz, den dein Kind nimmt, zählt genauso wie jeder andere Platz.';
        $texte = [];
        foreach ($arten as $bereich => $art) {
            if ($art === 'sofort') {
                $text = 'Wer zuerst kommt, bekommt ihn: bei „Mein Kind“ mit „Freien Platz nehmen“. ';
            } else {
                $text = 'Nach dem Auslösen nimmt ihn niemand sofort. Bis zu einer Uhrzeit meldest du dein Kind bei „Mein Kind“ dafür an; '
                    . 'die Uhrzeit steht oben auf der Seite (die Leitung legt sie beim Auslösen fest, '
                    . ($this->nb->anmeldenArt() === 'uhrzeit'
                        ? 'üblich ist ' . $this->nb->anmeldenUhrzeit() . ' Uhr'
                        : 'üblich sind ' . $this->nb->anmeldenMinuten() . ' Minuten danach')
                    . '). Dann werden die freien Plätze vergeben. '
                    . 'Löst die Leitung mehrere Tage auf einmal aus, endet das Anmelden für alle diese Tage zur selben Zeit; '
                    . 'auf der Seite eines späteren Tages steht dann das Datum dabei. '
                    . 'Gibt es gleich viele oder weniger Anmeldungen als freie Plätze, bekommen alle Angemeldeten einen Platz. ';
                $text .= $art === 'reihe'
                    ? 'Gibt es mehr, bekommt den Platz, wer bisher am seltensten einen Platz hatte (derselbe Zähler wie beim Auslösen). '
                        . 'Bei Gleichstand ist vorn, wer am längsten keinen Platz hatte. Erst dann entscheidet das Los. '
                    : 'Gibt es mehr, entscheidet das Los. ';
                $text .= $versteckt
                    ? 'Auf der Seite steht nur, wie viele angemeldet sind, keine Namen. '
                    : 'Wer angemeldet ist, sehen alle auf der Liste. ';
            }
            $texte[$bereich] = $text;
        }
        if (count(array_unique($texte)) === 1) {
            return $anfang . reset($texte) . $zaehlt;
        }
        $html = $anfang;
        foreach ($texte as $bereich => $text) {
            $html .= '<strong>' . e((string) $bereich) . ':</strong> ' . $text;
        }
        return $html . $zaehlt;
    }

    /** Die Frage zu mehreren roten Tagen hintereinander (auf sie verweist der Hinweis am Tag). */
    private const STRECKE_FRAGE = 'Was gilt, wenn mehrere Tage hintereinander Rot sind?';

    /** Je Art der Vergabe ein Satz zu den freien Plätzen in einer roten Strecke. */
    private const STRECKE_FREI = [
        'sofort' => 'Freie Plätze bekommen zuerst Kinder, die in diesen Tagen noch keinen Platz haben. '
            . 'Hat dein Kind in dieser Zeit schon einen Platz, kannst du einen weiteren freien Platz am Vorabend ab 18 Uhr nehmen, '
            . 'wenn dann noch einer frei ist. ',
        'reihe' => 'Bei der Vergabe der freien Plätze zählen die Plätze der Tage davor schon mit: '
            . 'Wer an einem Tag einen Platz hat, rückt am nächsten Tag etwas nach hinten. ',
        'losen' => 'Die freien Plätze werden jeden Tag für sich verlost. Jedes angemeldete Kind hat dabei jeden Tag dieselbe Chance. ',
    ];

    /** Je Art der Vergabe ein kurzer Satz für den Hinweis am Tag einer roten Strecke (die Antwort unten sagt mehr). */
    private const STRECKE_KURZ = [
        'sofort' => 'Hat dein Kind in diesen Tagen schon einen Platz, kann es einen weiteren freien Platz erst am Vorabend ab 18 Uhr nehmen. ',
        'reihe' => 'Wer an einem Tag einen Platz hat, rückt bei der Vergabe am nächsten Tag etwas nach hinten. ',
        'losen' => 'Die freien Plätze werden jeden Tag für sich verlost. ',
    ];

    /**
     * Antwort auf „Was gilt, wenn mehrere Tage hintereinander Rot sind?“. Der Satz zu den
     * freien Plätzen passt zur Art der Vergabe, je Bereich wie bei faqNotplatz().
     * Auf der Eltern-Seite heißen die Plätze vom Auslösen nicht „sicher“.
     *
     * @param array<string,string> $arten Bereich (Anzeige) => Art
     */
    private function faqStrecke(array $arten): string
    {
        $texte = [];
        foreach ($arten as $bereich => $art) {
            $texte[$bereich] = self::STRECKE_FREI[$art] ?? self::STRECKE_FREI['sofort'];
        }
        $frei = '';
        if (count(array_unique($texte)) === 1) {
            $frei = reset($texte);
        } else {
            foreach ($texte as $bereich => $text) {
                $frei .= '<strong>' . e((string) $bereich) . ':</strong> ' . $text;
            }
        }
        return 'Die Plätze, die gleich beim Auslösen vergeben werden, verteilt die App Tag für Tag reihum. '
            . 'Wer an einem Tag einen Platz hat, rückt am nächsten Tag etwas nach hinten. '
            . 'So kommt jedes Kind möglichst oft dran, ohne dass du schnell sein musst. '
            . $frei
            . 'Samstag und Sonntag unterbrechen die Reihe nicht. '
            . 'Der Link zur Eltern-Seite bleibt in dieser Zeit derselbe, auch wenn die Leitung einzelne Tage wieder aufhebt. '
            . 'Brauchst du einen Platz nicht, gib ihn bitte ab. Dann bekommt ihn ein anderes Kind.';
    }

    /**
     * Kurzer Hinweis unter der Ampel, wenn der Tag für einen Bereich zu einer roten
     * Strecke aus mehreren Tagen gehört (nur Tage dieses Bereichs, Samstag und
     * Sonntag dazwischen unterbrechen nicht): von wann bis wann und, je Art der
     * Vergabe, was das für die freien Plätze heißt. Leer, wenn kein Bereich in einer
     * solchen Strecke liegt.
     *
     * @param array<string,array<string,mixed>> $tage Bereich => ausgelöster Tag
     */
    private function streckeHinweis(string $datum, array $tage): string
    {
        $texte = [];
        foreach ($tage as $bereich => $tag) {
            $strecke = $this->nb->rotStrecke($datum, (string) $bereich);
            if (count($strecke) < 2) {
                continue;
            }
            $texte[nb_bereich_name((string) $bereich)] = 'Rot ist mehrere Tage hintereinander, von '
                . self::tagKurz($strecke[0]) . ' bis ' . self::tagKurz($strecke[count($strecke) - 1]) . ' '
                . (self::STRECKE_KURZ[$this->nb->artVon($tag)] ?? '');
        }
        if (count($texte) === 0) {
            return '';
        }
        $html = '';
        if (count(array_unique($texte)) === 1 && count($texte) === count($tage)) {
            $html = e((string) reset($texte));
        } else {
            foreach ($texte as $name => $text) {
                $html .= '<strong>' . e($name) . ':</strong> ' . e($text);
            }
        }
        return '<p class="hinweis strecke">' . $html . 'Mehr dazu unten unter „Fragen und Antworten“ bei „' . e(self::STRECKE_FRAGE) . '“</p>';
    }

    /**
     * Die Abholzeiten eines roten Tages für die Ampel der Eltern: je Bereich mit
     * Abholzeit eine Zeile „U3: Abholung bis 14:00“; ohne Abholzeit nichts.
     *
     * @param array<string,array<string,mixed>> $tage Bereich => Tag (wie tageAm)
     */
    private static function abholHinweis(array $tage): string
    {
        $zeilen = Notbetreuung::abholZeilen($tage);
        if ($zeilen === []) {
            return '';
        }
        return '<p class="hinweis abholung"><strong>' . implode('<br>', array_map('e', $zeilen)) . '</strong></p>';
    }

    /** Gruppen zur Auswahl; nur Gruppen mit Kindern, auf Wunsch nur aus einem Bereich. */
    private function gruppenOptionen(?string $bereich = null): string
    {
        $html = '<option value="">Gruppe wählen</option>';
        foreach ($this->nb->gruppen() as $gruppe) {
            if ((int) $gruppe['anzahl'] === 0 || ($bereich !== null && (string) $gruppe['bereich'] !== $bereich)) {
                continue;
            }
            $html .= '<option value="' . (int) $gruppe['id'] . '">' . e((string) $gruppe['name'])
                . ' (' . e(nb_bereich_name((string) $gruppe['bereich'])) . ')</option>';
        }
        return $html;
    }

    /** Eigenes Kind eintippen statt ankreuzen. */
    private function eingabeForm(string $basis, array $felder): string
    {
        return $this->form(
            $basis,
            $felder + ['aktion' => 'finden'],
            '<label>Vorname deines Kindes <input type="text" name="vorname" maxlength="60" autocomplete="off" required></label>'
            . '<label>Gruppe <select name="gruppe_id" required>' . $this->gruppenOptionen() . '</select></label>'
            . self::knopf('Kind anzeigen')
            . '<p class="leise">Heißen in einer Gruppe zwei Kinder gleich, gib den Zusatz mit ein, wie ihn die Leitung eingetragen hat.</p>',
            'stapel'
        );
    }

    /**
     * Ein Bereich nur mit Zahlen: keine Namen, keine Liste.
     *
     * @param array<string,mixed> $u Übersicht eines Tages
     */
    private function elternZahlen(string $bereich, array $u): string
    {
        $tag = $u['tag'];
        $frei = (int) $u['frei'];
        $html = '<section class="karte bereich"><h2>' . e(nb_bereich_name($bereich)) . '</h2>'
            . '<p class="zahlen">' . (int) $tag['plaetze'] . ' Plätze · ' . (int) $u['belegt'] . ' belegt · <strong>'
            . $frei . ' frei</strong> <span class="leise">· ' . e($this->statusText($tag)) . '</span></p>';
        $html .= $this->freiZeile($tag, $frei);
        return $html . '<p class="leise">Die Namen sind versteckt. Ob dein Kind einen Platz hat, siehst du oben bei „Mein Kind“.</p></section>';
    }

    /** @param array<int,array<string,mixed>> $alleKinder */
    private function auswahlForm(string $basis, array $felder, array $alleKinder, array $auswahl): string
    {
        if (count($alleKinder) === 0) {
            return '<p class="leise">Es gibt noch keine Kinderliste.</p>';
        }
        $innen = '';
        $gruppe = null;
        foreach ($alleKinder as $kind) {
            if ($gruppe !== (int) $kind['gruppe_id']) {
                if ($gruppe !== null) {
                    $innen .= '</fieldset>';
                }
                $gruppe = (int) $kind['gruppe_id'];
                $innen .= '<fieldset class="wahl"><legend>' . e((string) $kind['gruppe']) . ' ('
                    . e(nb_bereich_name((string) $kind['bereich'])) . ')</legend>';
            }
            $id = (int) $kind['id'];
            $innen .= '<label class="haken"><input type="checkbox" name="kinder[]" value="' . $id . '"'
                . (in_array($id, $auswahl, true) ? ' checked' : '') . '> ' . e(nb_kindname($kind)) . '</label>';
        }
        $innen .= '</fieldset>' . self::knopf('Auswahl speichern');
        return $this->form($basis, $felder + ['aktion' => 'wahl'], $innen, 'stapel');
    }

    private function meinKind(string $basis, array $felder, array $kind, array $tage, array $uebersichten, array $standJeKind, bool $versteckt = false): string
    {
        $id = (int) $kind['id'];
        $bereich = (string) $kind['bereich'];
        $name = nb_kindname($kind);
        $html = '<div class="kind"><p class="name"><strong>' . e($name) . '</strong> <span class="leise">'
            . e((string) $kind['gruppe']) . '</span></p>';
        if (!isset($tage[$bereich])) {
            return $html . '<p class="leise">Für ' . e(nb_bereich_name($bereich)) . ' ist an diesem Tag nichts ausgelöst.</p></div>';
        }
        $tag = $tage[$bereich];
        $offen = (string) $tag['status'] === 'offen';
        $frei = (int) $uebersichten[$bereich]['frei'];
        $stand = $standJeKind[$id] ?? 'ohne';
        $ziel = $felder + ['tag_id' => (int) $tag['id'], 'kind_id' => $id];
        $html .= '<p>' . self::markeEltern($stand) . '</p>';
        if (!$offen) {
            if ($stand === 'weggefallen') {
                $html .= '<p>' . e(self::WEGGEFALLEN_SATZ) . '</p>';
            }
            return $html . '<p class="leise">Der Tag ist ' . e($this->statusText($tag)) . '. Änderungen macht jetzt nur noch die Leitung.</p></div>';
        }
        // Angebote zum Tauschen mit diesem Tag, angeboten oder bekommen.
        [$angebote, $bietet] = $this->tauschAngebote($basis, $felder, $tag, $id);
        $html .= $angebote;
        // Bei „Losen“ und „Der Reihe nach“ meldet man sich bis zum Ende des Anmeldens an.
        $laeuft = $this->nb->anmeldenLaeuft($tag);
        $ergebnis = $this->nb->artVon($tag) === 'sofort' ? '' : $this->nb->vergabeErgebnis((int) $tag['id'], $id);
        if ($stand === 'sicher' || $stand === 'not') {
            if ($ergebnis === 'platz' && $stand === 'not') {
                $html .= '<p>Dein Kind hat bei der Vergabe ' . e($this->schlussWann((string) $tag['vergeben_am'], $tag)) . ' einen freien Platz bekommen.</p>';
            }
            $html .= $this->form($basis, $ziel + ['aktion' => 'abgabe'], self::knopf('Platz abgeben', 'zweit'))
                . $this->weitergebenForm($basis, $ziel, $tag, $id, $versteckt)
                . ($bietet ? '' : $this->tauschForm($basis, $ziel, $tag, $id, $versteckt));
        } elseif ($stand === 'abgegeben' && $this->nb->darfWiederNehmen($tag, $id) && (!$laeuft || $frei > 0)) {
            // Nur nach einem „Platz abgeben“. Nach einem Weitergeben zählt das Kind wie eins ohne Platz.
            $html .= $frei > 0
                ? $this->streckeOderKnopf($basis, $ziel, $tag, $id, 'Platz doch wieder nehmen')
                : '<p class="leise">Der Platz ist inzwischen vergeben; gerade ist keiner frei.</p>';
        } elseif ($laeuft && ($stand === 'ohne' || $stand === 'abgegeben')) {
            $bis = $this->schlussWann((string) $tag['anmelden_bis'], $tag);
            if (isset($this->nb->angemeldet((int) $tag['id'])[$id])) {
                $html .= '<p>' . self::marke('angemeldet') . '</p>'
                    . '<p>Dein Kind ist für einen freien Platz angemeldet. Die freien Plätze werden ' . e($bis) . ' vergeben. Schau dann bitte wieder hier vorbei.</p>'
                    . $this->form($basis, $ziel + ['aktion' => 'abmelden'], self::knopf('Anmeldung zurücknehmen', 'zweit'));
            } else {
                $html .= '<p>Die freien Plätze werden ' . e($bis) . ' vergeben. Bis dahin kannst du dein Kind dafür anmelden.</p>'
                    . $this->form($basis, $ziel + ['aktion' => 'anmelden'], self::knopf('Für einen freien Platz anmelden'));
            }
        } elseif ($stand === 'ohne' || $stand === 'abgegeben') {
            if ($ergebnis === 'leer') {
                $html .= '<p>Bei der Vergabe ' . e($this->schlussWann((string) $tag['vergeben_am'], $tag)) . ' hat es diesmal leider nicht gereicht: '
                    . 'es gab mehr Anmeldungen als freie Plätze. Das tut uns leid. Wird noch ein Platz frei, bekommt ihn, wer zuerst kommt.</p>';
            }
            $html .= $frei > 0
                ? $this->streckeOderKnopf($basis, $ziel, $tag, $id, 'Freien Platz nehmen')
                : '<p class="leise">Gerade ist kein Platz frei. Wird einer abgegeben, erscheint hier der Knopf.</p>';
        } elseif ($stand === 'abwesend') {
            $html .= '<p class="leise">Im Kalender der Leitung als abwesend eingetragen. Stimmt das nicht, sprich bitte die Leitung an.</p>';
        } elseif ($stand === 'gestrichen') {
            $html .= '<p class="leise">Von der Leitung gestrichen. Sprich bitte die Leitung an.</p>';
        } elseif ($stand === 'weggefallen') {
            $html .= '<p>' . e(self::WEGGEFALLEN_SATZ) . '</p>';
        }
        return $html . '</div>';
    }

    /**
     * Der Knopf für einen freien Platz; in einer roten Strecke bei „Wer zuerst
     * kommt“ vor dem Vorabend statt dessen der Satz, ab wann es geht
     * (Notbetreuung::streckenSperreBis, der Server prüft es selbst noch einmal).
     */
    private function streckeOderKnopf(string $basis, array $ziel, array $tag, int $kindId, string $knopf): string
    {
        $bis = $this->nb->freierPlatzSperreBis($tag, $kindId, $this->jetzt);
        if ($bis !== null) {
            return '<p class="leise strecke-sperre">' . e(Notbetreuung::streckenSatz('Dein Kind', $bis, $this->jetzt->format('Y-m-d'))) . '</p>';
        }
        return $this->form($basis, $ziel + ['aktion' => 'notplatz'], self::knopf($knopf));
    }

    /** „heute um 08:00 Uhr“: wann die freien Plätze eines Tages vergeben wurden. */
    private function wannVergeben(array $tag): string
    {
        return nb_wann((string) $tag['vergeben_am'], $this->jetzt->format('Y-m-d'));
    }

    /**
     * Für die Eltern: wann vergeben wird oder wurde, mit Wochentag und Datum,
     * wenn es nicht am Tag dieser Seite ist (Notbetreuung::schlussWann).
     */
    private function schlussWann(string $zeitpunkt, array $tag): string
    {
        return Notbetreuung::schlussWann($zeitpunkt, (string) $tag['datum'], $this->jetzt->format('Y-m-d'));
    }

    /**
     * Die Zeile zu den freien Plätzen eines Bereichs für die Eltern. Bei „Sofort“
     * und nach der Vergabe wie bisher („Wer zuerst kommt, bekommt ihn.“); solange
     * das Anmelden läuft: wann vergeben wird und wie viele sich für wie
     * viele Plätze angemeldet haben. Nur Zahlen, keine Namen.
     */
    private function freiZeile(array $tag, int $frei): string
    {
        $nb = $this->nb;
        if ($nb->anmeldenLaeuft($tag)) {
            $n = count($nb->angemeldet((int) $tag['id']));
            return '<p class="frei"><strong>Vergabe ' . e($this->schlussWann((string) $tag['anmelden_bis'], $tag)) . '</strong> · '
                . ($n === 1 ? '1 Anmeldung' : $n . ' Anmeldungen') . ' für ' . ($frei === 1 ? '1 freien Platz' : $frei . ' freie Plätze') . '. '
                . 'Bis dahin nimmt niemand einen freien Platz sofort: melde dein Kind bei „Mein Kind“ dafür an.</p>';
        }
        $html = '';
        if ($nb->artVon($tag) !== 'sofort') {
            $html .= '<p class="leise">Die freien Plätze wurden ' . e($this->schlussWann((string) $tag['vergeben_am'], $tag)) . ' vergeben. '
                . 'Was danach frei wird, bekommt, wer zuerst kommt.</p>';
        }
        if ($frei > 0) {
            $html .= '<p class="frei">' . ($frei === 1 ? '1 Platz ist frei.' : $frei . ' Plätze sind frei.')
                . ' Wer zuerst kommt, bekommt ihn.</p>';
        }
        return $html;
    }

    /**
     * „Platz direkt weitergeben an …“ neben „Platz abgeben“. Mit Namen:
     * eine Auswahl der Kinder, die den Platz bekommen können. Sind die Namen
     * versteckt: Vorname und Gruppe eintippen, keine Liste.
     *
     * @param array<string,string|int> $ziel versteckte Felder (Datum, Tag, eigenes Kind)
     */
    private function weitergebenForm(string $basis, array $ziel, array $tag, int $kindId, bool $versteckt): string
    {
        $bereich = (string) $tag['bereich'];
        // In einer roten Strecke bei „Wer zuerst kommt“ geht der Platz bis zum Vorabend nur an Kinder,
        // die an den anderen Tagen noch keinen haben (Notbetreuung::streckenSperreBis); das sagt ein Satz.
        $strecke = $this->nb->artVon($tag) === 'sofort'
            && $this->jetzt->format('Y-m-d H:i') < nb_tag_weiter((string) $tag['datum'], -1) . ' ' . Notbetreuung::STRECKE_FREI_AB
            && count($this->nb->rotStrecke((string) $tag['datum'], $bereich)) > 1;
        $streckeSatz = 'In diesen Rot-Tagen geht ein Platz bis zum Vorabend um 18 Uhr nur an ein Kind, das an den anderen Tagen noch keinen Platz hat.';
        if ($versteckt) {
            $innen = '<label>Vorname des anderen Kindes <input type="text" name="an_vorname" maxlength="60" autocomplete="off" required></label>'
                . '<label>Seine Gruppe <select name="an_gruppe_id" required>' . $this->gruppenOptionen($bereich) . '</select></label>';
        } else {
            $ziele = $this->nb->weitergabeZiele($tag, $kindId, $this->jetzt);
            if (count($ziele) === 0) {
                // Statt des Knopfs ein Satz, wenn es nur an der Regel für die Strecke liegt.
                return $strecke && count($this->nb->weitergabeZiele($tag, $kindId)) > 0
                    ? '<p class="leise">Platz direkt weitergeben geht gerade nicht. ' . e($streckeSatz) . ' Ein solches Kind gibt es im Moment nicht.</p>'
                    : '';
            }
            $optionen = '<option value="">Kind wählen</option>';
            foreach ($ziele as $anderes) {
                $optionen .= '<option value="' . (int) $anderes['id'] . '">' . e(nb_kindname($anderes)) . ' (' . e((string) $anderes['gruppe']) . ')</option>';
            }
            $innen = '<label>An <select name="an_id" required>' . $optionen . '</select></label>';
        }
        return '<details class="weiter"><summary>Platz direkt weitergeben an …</summary>'
            . '<p class="leise">Der Platz geht sofort an das Kind, das du angibst, und ist dazwischen nie frei. '
            . 'Es muss aus ' . e(nb_bereich_name($bereich)) . ' sein und darf an dem Tag noch keinen Platz haben. '
            . 'Zurückholen kann ihn danach nur die Leitung.' . ($strecke ? ' ' . e($streckeSatz) : '') . '</p>'
            . $this->form($basis, $ziel + ['aktion' => 'weitergeben'], $innen . self::knopf('Platz weitergeben', 'zweit'), 'stapel')
            . '</details>';
    }

    /**
     * Die Angebote zum Tauschen, die ein Kind an diesem Tag betreffen (an beiden
     * Tagen eines Angebots sichtbar): ein eigenes mit „Angebot zurückziehen“,
     * ein bekommenes mit „Tausch annehmen“ und „Ablehnen“. Nur Angebote, die
     * gerade gelten. Zweiter Wert: ob das Kind an diesem Tag schon etwas anbietet.
     *
     * @return array{0:string,1:bool}
     */
    private function tauschAngebote(string $basis, array $felder, array $tag, int $kindId): array
    {
        $html = '';
        $bietet = false;
        foreach ($this->nb->tauschAngebote([$kindId]) as $angebot) {
            $x = (array) $angebot['von_tag'];
            $y = (array) $angebot['an_tag'];
            if ((int) $x['id'] !== (int) $tag['id'] && (int) $y['id'] !== (int) $tag['id']) {
                continue;
            }
            $a = (array) $angebot['von_kind'];
            $b = (array) $angebot['an_kind'];
            $amX = 'am ' . self::tagKurz((string) $x['datum']);
            $amY = 'am ' . self::tagKurz((string) $y['datum']);
            $werte = $felder + ['angebot_id' => (int) $angebot['id']];
            if ((int) $angebot['von_kind_id'] === $kindId) {
                $bietet = $bietet || (int) $x['id'] === (int) $tag['id'];
                $html .= '<div class="angebot"><p><strong>Dein Angebot zum Tauschen</strong> an ' . e(nb_kindname($b)) . ' (' . e((string) $b['gruppe']) . '): '
                    . 'der Platz ' . e($amX) . ' gegen den Platz ' . e($amY) . ' Getauscht wird, wenn die Eltern des anderen Kindes annehmen.</p>'
                    . $this->form($basis, $werte + ['aktion' => 'tausch_zurueckziehen'], self::knopf('Angebot zurückziehen', 'klein zweit'), 'inline')
                    . '</div>';
            } else {
                $html .= '<div class="angebot"><p><strong>Tausch angeboten:</strong> ' . e(nb_kindname($a)) . ' (' . e((string) $a['gruppe']) . ') '
                    . 'gibt den Platz ' . e($amX) . ' und möchte dafür den Platz deines Kindes ' . e($amY) . ' '
                    . 'Dein Kind käme dann ' . e($amX) . ' statt ' . e($amY) . '</p>'
                    . '<div class="knoepfe">'
                    . $this->form($basis, $werte + ['aktion' => 'tausch_annehmen', 'kind_id' => $kindId], self::knopf('Tausch annehmen'), 'inline')
                    . $this->form($basis, $werte + ['aktion' => 'tausch_ablehnen', 'kind_id' => $kindId], self::knopf('Ablehnen', 'zweit'), 'inline')
                    . '</div></div>';
            }
        }
        return [$html, $bietet];
    }

    /**
     * „Platz tauschen …“ neben „Platz direkt weitergeben an …“. Mit Namen: eine
     * Auswahl aus Tag und Kind (tauschZiele). Sind die Namen versteckt: der
     * andere Tag aus einer Auswahl, das Kind über Vorname und Gruppe. Gibt es
     * keinen anderen offenen roten Tag im Bereich, steht nichts da.
     *
     * @param array<string,string|int> $ziel versteckte Felder (Datum, Tag, eigenes Kind)
     */
    private function tauschForm(string $basis, array $ziel, array $tag, int $kindId, bool $versteckt): string
    {
        $bereich = (string) $tag['bereich'];
        if ($versteckt) {
            $tage = $this->nb->tauschTage($tag, $kindId);
            if (count($tage) === 0) {
                return '';
            }
            $optionen = '<option value="">Tag wählen</option>';
            foreach ($tage as $anderer) {
                $optionen .= '<option value="' . (int) $anderer['id'] . '">' . e(self::tagKurz((string) $anderer['datum'])) . '</option>';
            }
            $innen = '<label>Gegen den Platz am <select name="an_tag_id" required>' . $optionen . '</select></label>'
                . '<label>Vorname des anderen Kindes <input type="text" name="an_vorname" maxlength="60" autocomplete="off" required></label>'
                . '<label>Seine Gruppe <select name="an_gruppe_id" required>' . $this->gruppenOptionen($bereich) . '</select></label>';
        } else {
            $ziele = $this->nb->tauschZiele($tag, $kindId);
            if (count($ziele) === 0) {
                return '';
            }
            $optionen = '<option value="">Tag und Kind wählen</option>';
            foreach ($ziele as $z) {
                $optionen .= '<option value="' . (int) $z['tag']['id'] . '-' . (int) $z['kind']['id'] . '">'
                    . e(self::tagKurz((string) $z['tag']['datum'])) . ': ' . e(nb_kindname($z['kind'])) . ' (' . e((string) $z['kind']['gruppe']) . ')</option>';
            }
            $innen = '<label>Gegen den Platz von <select name="ziel" required>' . $optionen . '</select></label>';
        }
        return '<details class="weiter"><summary>Platz tauschen …</summary>'
            . '<p class="leise">Dein Kind gibt den Platz an diesem Tag und bekommt dafür den Platz eines anderen Kindes an einem anderen roten Tag. '
            . 'Das andere Kind muss aus ' . e(nb_bereich_name($bereich)) . ' sein und darf an diesem Tag noch keinen Platz haben. '
            . 'Getauscht wird erst, wenn die Eltern des anderen Kindes das Angebot bei „Mein Kind“ annehmen.</p>'
            . $this->form($basis, $ziel + ['aktion' => 'tausch_anbieten'], $innen . self::knopf('Tausch anbieten', 'zweit'), 'stapel')
            . '</details>';
    }

    /** @param array<string,mixed> $u Übersicht eines Tages */
    private function elternListe(string $bereich, array $u, array $auswahl): string
    {
        $tag = $u['tag'];
        $mit = [];
        $abgegeben = [];
        $ohne = [];
        // Wer für einen freien Platz angemeldet ist, steht für alle sichtbar in einer eigenen Liste.
        $laeuft = $this->nb->anmeldenLaeuft($tag);
        $angemeldet = $laeuft ? $this->nb->angemeldet((int) $tag['id']) : [];
        $angemeldeteKinder = [];
        foreach ($u['kinder'] as $kind) {
            $stand = (string) $kind['stand'];
            if (isset($angemeldet[(int) $kind['id']])) {
                $angemeldeteKinder[] = $kind;
            } elseif ($stand === 'sicher' || $stand === 'not') {
                $mit[] = $kind;
            } elseif ($stand === 'abgegeben') {
                $abgegeben[] = $kind;
            } else {
                $ohne[] = $kind;
            }
        }
        $frei = (int) $u['frei'];
        $html = '<section class="karte bereich"><h2>' . e(nb_bereich_name($bereich)) . '</h2>'
            . '<p class="zahlen">' . (int) $tag['plaetze'] . ' Plätze · ' . count($mit) . ' belegt · <strong>'
            . $frei . ' frei</strong> <span class="leise">· ' . e($this->statusText($tag)) . '</span></p>';

        $html .= '<h3>Mit Platz</h3>';
        if (count($mit) === 0) {
            $html .= '<p class="leise">Niemand.</p>';
        } else {
            $html .= '<ul class="liste">';
            foreach ($mit as $kind) {
                $eigen = in_array((int) $kind['id'], $auswahl, true);
                $html .= '<li' . ($eigen ? ' class="eigen"' : '') . '><span>' . e((string) $kind['name'])
                    . ' <span class="leise">' . e((string) $kind['gruppe']) . '</span></span>'
                    . self::markeEltern((string) $kind['stand']) . '</li>';
            }
            $html .= '</ul>';
        }
        $html .= $this->freiZeile($tag, $frei);
        if ($laeuft) {
            $html .= '<h3>Für einen freien Platz angemeldet</h3>';
            if (count($angemeldeteKinder) === 0) {
                $html .= '<p class="leise">Noch niemand.</p>';
            } else {
                $html .= '<ul class="liste">';
                foreach ($angemeldeteKinder as $kind) {
                    $eigen = in_array((int) $kind['id'], $auswahl, true);
                    $html .= '<li' . ($eigen ? ' class="eigen"' : '') . '><span>' . e((string) $kind['name'])
                        . ' <span class="leise">' . e((string) $kind['gruppe']) . '</span></span>' . self::marke('angemeldet') . '</li>';
                }
                $html .= '</ul>';
            }
        }
        if (count($abgegeben) > 0) {
            // Zugeklappt wie „Ohne Platz“: nur eine Zeile mit der Zahl.
            $html .= '<details><summary>Platz abgegeben (' . count($abgegeben) . ')</summary><ul class="liste">';
            foreach ($abgegeben as $kind) {
                $html .= '<li><span>' . e((string) $kind['name']) . ' <span class="leise">' . e((string) $kind['gruppe']) . '</span></span></li>';
            }
            $html .= '</ul></details>';
        }
        if (count($ohne) > 0) {
            $namen = [];
            foreach ($ohne as $kind) {
                $namen[] = e((string) $kind['name']);
            }
            $html .= '<details><summary>Ohne Platz (' . count($ohne) . ')</summary><p>' . implode(', ', $namen) . '</p></details>';
        }
        return $html . '</section>';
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

    public const KI_SATZ = 'Beim Programmieren der App hat eine KI geholfen. Die App selbst nutzt keine KI. Nach außen schickt sie nur zweierlei: bei Rot eine kurze Mitteilung über Ntfy, wenn die Leitung das eingeschaltet hat, und eine Mail mit dem Link des Tages an die Verteiler der Kita, wenn die Leitung sie eingetragen hat. Darin stehen nur der Text der Leitung und der Link, nichts von dem, was du hier eingibst. An einen KI-Anbieter geht nichts.';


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
            . 'Kommentare löscht die App schon nach ' . $aufheben . ' Tagen. '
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
            'Gibt jemand ein falsches Passwort, einen falschen Link oder einen Vornamen ein, den es nicht gibt, merkt sich die App die IP-Adresse und die Uhrzeit. '
            . 'So bremst sie alle, die Passwörter oder Links ausprobieren. '
            . 'Einträge, die älter als ' . $versuche . ' Stunden sind, löscht sie von selbst: einmal am Tag und bei jedem neuen falschen Versuch.',
            self::geraeteSatz(),
        ]);

        $inhalt .= self::abschnitt('Der Link des Tages', [
            'Die Eltern-Seite öffnet sich nur mit dem geheimen Link, den die Leitung verschickt. Ein Link gilt für seinen Tag, der für morgen schon ab dem Vorabend; '
            . 'sind mehrere Tage hintereinander rot, auch über ein Wochenende, gilt er bis zum letzten davon.',
            'Springt die Ampel auf Rot, schickt die App den Link per Mail an den Verteiler der Eltern, wenn die Leitung ihn eingetragen hat; das Team bekommt eine eigene Mail ohne diesen Link. '
            . 'Die App kennt dafür nur die Adressen der Verteiler, nicht deine. In der Mail stehen der Text der Leitung, das Datum und der Link, sonst nichts.',
            'Ohne Link zeigt die Adresse nur die Ampel: die Farbe für heute und für die nächsten Tage, die die Leitung schon gesetzt hat, und ihren Hinweis bei Gelb. '
            . 'Die Farbe sieht jeder, der die Adresse kennt. Namen, Kinder, Plätze und Kommentare stehen dort nicht, und diese Seite setzt kein Cookie.',
            'Hat die Leitung ein Eltern-Passwort eingeschaltet, fragt die Seite nach dem Link zusätzlich danach. Die Ampel ohne Link zeigt sie dann nur einem Gerät, '
            . 'auf dem das Passwort schon einmal eingegeben wurde; sonst ist die Seite ohne Link gesperrt.',
            'Gib den Link bitte nicht weiter: Wer ihn hat, sieht dasselbe wie du.',
        ]);

        $inhalt .= self::abschnitt('Wer was sieht', [[
            'Jeder, der die Adresse kennt: die Farbe der Ampel und den Hinweis der Leitung bei Gelb, ohne Namen und ohne Zahlen.',
            'Eltern mit dem Link: die Vornamen und Gruppen der Kinder, wer an einem Tag einen Platz hat, und die Kommentare. '
            . 'Hat die Leitung die Namen versteckt, sehen Eltern nur die Zahlen und ihr eigenes Kind; an einem neuen Kommentar steht dann nur die Gruppe.',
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
                'Kommentare nach ' . $aufheben . ' Tagen,',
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
        return [
            // Seite „Tag“
            'datum' => ['Tag wählen', [
                'Hier wählst du den Tag, um den es auf dieser Seite geht; alles darunter gilt nur für ihn.',
                'Mit „Zeigen“ springst du zu einem anderen Datum.',
                'Unter „Letzte Tage“ stehen die Tage der letzten ' . Notbetreuung::AUFHEBEN_TAGE . ' Tage mit Notbetreuung; ältere, die noch gespeichert sind, zeigt der Link darunter.',
                self::alteTageSatz(),
            ]],
            'ampel' => ['Ampel', [
                'Die Ampel zeigt, was die Eltern für diesen Tag oben auf ihrer Seite sehen.',
                'Grün heißt: alles läuft normal.',
                'Gelb schaltest du selbst ein, um die Eltern vorzuwarnen, gern mit einem kurzen Hinweis; es gilt nur für diesen Tag und geht danach von selbst aus.',
                'Rot wird die Ampel von selbst, sobald du die Notbetreuung für ' . $bereiche . ' auslöst.',
                'Die Farbe und deinen Hinweis bei Gelb sieht jeder, der die Adresse der App kennt, auch ohne Link; Namen und Plätze gibt es nur mit dem Link.',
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
            'bereich_zu' => ['{bereich} an diesem Tag', [
                'Die Liste zeigt, welches Kind aus {bereich} an diesem Tag einen Platz hatte; die Eltern sehen denselben Stand.',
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
                'Nach ' . Notbetreuung::AUFHEBEN_TAGE . ' Tagen löscht die App Kommentare von selbst.',
            ]],

            'eltern_link' => ['Link für die Eltern', [
                'Die Eltern-Seite öffnet sich nur mit dem Link; ohne ihn zeigt die Adresse nur die Ampel, ohne Namen.',
                'Schick ihn den Eltern, den für morgen gern am Abend vorher; „Kopieren“ hilft beim Einfügen.',
                'Er gilt bis 24 Uhr seines Tages, bei roten Tagen hintereinander (auch übers Wochenende) bis 24 Uhr des letzten, auch wenn du einzelne aufhebst; so lange kommt ein Gerät damit auch über die normale Adresse hinein.',
                'Ist ein Link in falsche Hände geraten, nimm „Link erneuern“: der alte gilt sofort nicht mehr, und alle Eltern brauchen den neuen.',
                'Du selbst kommst über „Eltern-Seite öffnen“ ohne Link hinein.',
            ]],

            // Die Zeile „Mail an die Verteiler“ auf derselben Karte, nur mit eingetragenem Verteiler
            'mail_tag' => ['Mail an die Verteiler', [
                'Springt ein Tag auf Rot, geht die Mail von selbst an die Eltern und das Team, den Link bekommen nur die Eltern; hier steht, wann sie raus ist oder was schiefging.',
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
                'Die Eltern sehen die Punkte nicht.',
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
                'Häng es zum Beispiel an die Eingangstür: wer den Code mit dem Handy scannt, sieht die Ampel, ohne Namen und ohne Plätze.',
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
                'Der Titel steht als Überschrift und im Tab des Browsers auf allen Seiten, für Eltern, Team, Leitung und Technik.',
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
                        'Fehlt Personal, tipp auf ' . implode(' oder ', $knoepfe) . '. Die sicheren Plätze werden sofort vergeben, '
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
                        'Gib der Leitung die Adresse aus „Adresse für die Eltern“. Den Link des Tages schickt sie den Eltern selbst.',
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

    /**
     * Der Knopf „… auslösen“ schickt nicht selbst ab: er öffnet ein Fenster der Seite
     * (Popover, ohne Skript) mit Warnhinweis und dem Feld für „rot“. Erst „Auslösen“
     * darin schickt das Formular ab; der Server prüft das Wort noch einmal.
     * Kennt ein Browser kein Popover, steht der Inhalt direkt im Formular.
     */
    private function ausloesenFenster(string $bereich, string $name): string
    {
        $id = 'ausloesen-' . $bereich;
        $ntfy = $this->nb->ntfyAn() ? ' Die Mitteilung über Ntfy geht gleich mit raus.' : '';
        return '<button type="button" class="knopf" popovertarget="' . e($id) . '">' . e($name . ' auslösen') . '</button>'
            . '<div class="bestaetigen" id="' . e($id) . '" popover role="dialog" aria-labelledby="' . e($id) . '-titel">'
            . '<h3 class="bestaetigen-titel" id="' . e($id) . '-titel">' . e($name) . ' wirklich auslösen?</h3>'
            . '<p class="warnung">Alle Eltern sehen danach Rot und die Liste für ' . e($name) . '. '
            . 'Die sicheren Plätze werden sofort vergeben.' . e($ntfy) . '</p>'
            . '<p>War es ein Versehen, nimmst du es danach auf dieser Karte unter „Rot aufheben“ ganz zurück.</p>'
            . '<label>Tippe rot, um auszulösen <input type="text" name="bestaetigung" required pattern="\\s*[Rr][Oo][Tt]\\s*"'
            . ' title="Tippe rot" autocomplete="off" autocapitalize="off" spellcheck="false"></label>'
            . '<p class="knoepfe">' . self::knopf('Auslösen', 'warn')
            . '<button type="button" class="knopf zweit" popovertarget="' . e($id) . '" popovertargetaction="hide">Abbrechen</button></p>'
            . '</div>';
    }
}
