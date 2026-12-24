<?php
// Ansicht: Seiten der Eltern. Ein Teil der Klasse Ansicht, als Trait eingebunden (use AnsichtEltern).
// Reiner Umbau aus src/Ansicht.php, ohne neues Verhalten.

declare(strict_types=1);

trait AnsichtEltern
{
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
    /** Dieselben drei Sätze, wenn das Eltern-Passwort an ist: dann zeigt die Adresse die Ampel nur Geräten, die es schon kennen. */
    private const OFFEN_SICHTBAR_PASSWORT = 'Ohne Link sieht die Ampel nur, wer auf dem Gerät schon einmal das Eltern-Passwort eingegeben hat. Namen und Plätze stehen hier nicht.';
    private const OFFEN_FARBEN_PASSWORT = 'Ohne Link sieht die Farbe nur, wer auf dem Gerät schon einmal das Eltern-Passwort eingegeben hat; bei Rot steht dort, dass du in deine Mails schauen sollst. '
        . 'Namen, Plätze und Kommentare siehst du nur mit dem Link von heute.';
    private const GELB_OFFEN_PASSWORT = 'Der Hinweis steht auch auf der Ampel ohne Link: schreib bitte keine Namen hinein.';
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
                . ' <span class="farbwort">(' . $worte[$f] . ')</span>' // das Wort auch für alle, die Rot und Grün nicht unterscheiden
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
            . '<p class="leise">' . e($nb->elternPasswortAn() ? self::OFFEN_SICHTBAR_PASSWORT : self::OFFEN_SICHTBAR_SATZ) . '</p>'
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
        // Am Freitag zeigt die Seite den Montag, mit Wochentag in der Überschrift: am Wochenende ist die Kita zu.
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
                . '<p>' . ($this->nb->anmeldenLaeuft($frage['tag'])
                    ? 'Der Platz kommt zu den freien Plätzen, die ' . e($this->schlussWann($this->nb->anmeldenEnde($frage['tag']), $frage['tag'])) . ' vergeben werden.'
                    : 'Der Platz wird sofort frei, und ein anderes Kind kann ihn nehmen.') . ' Für dein Kind zählt der Tag dann nicht. '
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
            $inhalt .= '<p>Du hast noch kein Kind ausgewählt. Die Liste mit den Plätzen siehst du auch so. '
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
            . '<button type="button" class="zu" aria-label="Hinweis schließen">✕</button></aside>';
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
            . '<p>In der Mitteilung steht nur ein kurzer Text der Leitung und, wenn sie eine eingetragen hat, die Abholzeit, kein Name und kein Link. Die Plätze siehst du weiter nur hier.</p>'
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
            $vorgaben[] = nb_anzahl($nb->vorgabePlaetze($bereich), 'Platz', 'Plätze') . ' für ' . $name;
        }
        $amTag = [];
        foreach ($plaetzeAmTag as $name => $zahl) {
            $amTag[] = nb_anzahl($zahl, 'Platz', 'Plätze') . ' für ' . $name;
        }
        $satzAmTag = count($amTag) > 0 ? 'An diesem Tag gibt es ' . e(implode(' und ', $amTag)) . '. ' : '';
        // Ohne sichere Plätze wird beim Auslösen nichts vergeben: dann gelten die Antworten zum Zähler und zum Los dort nicht.
        $ohneSichere = array_sum($sicher) === 0;
        $fragen = [
            'Was bedeuten die Farben der Ampel?' =>
                '<strong>Grün:</strong> Alles läuft normal, du musst nichts tun. '
                . '<strong>Gelb:</strong> Die Leitung warnt vor. Es kann eine Notbetreuung geben, du musst noch nichts tun. '
                . '<strong>Rot:</strong> Es gibt eine Notbetreuung. Dann können nicht alle Kinder kommen, und die Plätze werden nach den Regeln hier vergeben. '
                . e($nb->elternPasswortAn() ? self::OFFEN_FARBEN_PASSWORT : self::OFFEN_FARBEN_SATZ),
            'Wie viele Plätze gibt es bei einer Notbetreuung?' =>
                $satzAmTag . 'Die Leitung legt die Zahl für jeden Tag fest, getrennt für ' . e(implode(' und ', NB_BEREICHE)) . '. Üblich sind '
                . e(implode(' und ', $vorgaben)) . '. ' . e(self::sicherSatz($sicher)),
            'Wer bekommt zuerst einen Platz?' => $ohneSichere
                ? 'Zurzeit wird beim Auslösen kein Platz vergeben. Wie dein Kind einen bekommt, steht bei der Frage „Wie bekommt mein Kind einen freien Platz?“.'
                : 'Für jedes Kind wird mitgezählt, wie oft es bei einer Notbetreuung schon einen Platz hatte. '
                . 'Die Plätze, die gleich beim Auslösen vergeben werden, gehen an die Kinder, die bisher am seltensten einen Platz hatten. '
                . 'So kommen mit der Zeit alle gleich oft an die Reihe.',
            'Was passiert bei Gleichstand?' =>
                'Dann ist das Kind vorn, das am längsten keinen Platz hatte. Ist auch das gleich, entscheidet das Los. '
                . 'Gelost wird einmal, wenn die Leitung den Tag auslöst; danach ändert sich die Reihenfolge nicht mehr.',
            'Mein Kind ist krank oder im Urlaub. Verliert es seinen Anspruch?' =>
                'Nein. Ist dein Kind im Kalender der Leitung als abwesend eingetragen, wird es an dem Tag übersprungen und nicht gezählt. '
                . 'Beim nächsten Mal ist es entsprechend weiter vorn.',
            'Wie bekommt mein Kind einen freien Platz?' => $this->faqNotplatz($arten, $versteckt),
            self::STRECKE_FRAGE => $this->faqStrecke($arten, $ohneSichere),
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
                    ? 'Sind mehrere Tage hintereinander Rot, geht der Platz bis zum Vorabend um 18 Uhr nur an ein Kind, das in diesen Tagen noch keinen Platz hat'
                        . ($versteckt ? '. ' : '; gibt es keins, steht dort statt des Knopfs ein kurzer Satz. ')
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
                ($nb->schliesszeit() >= '17:00' ? 'Am Abend des Tages um ' : 'Am selben Tag um ') . e($nb->schliesszeit()) . ' Uhr, oder früher, wenn die Leitung den Tag sperrt. '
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
        if ($ohneSichere) {
            unset($fragen['Was passiert bei Gleichstand?']);
        }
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
                . 'Nach mehreren falschen Versuchen ist eine Viertelstunde Pause. An einem neuen Kommentar steht nur die Gruppe deines Kindes, kein Vorname.';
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
                        : ($this->nb->anmeldenMinuten() === 1 ? 'üblich ist ' : 'üblich sind ') . nb_anzahl($this->nb->anmeldenMinuten(), 'Minute', 'Minuten') . ' danach')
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
    private function faqStrecke(array $arten, bool $ohneSichere = false): string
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
        return ($ohneSichere ? '' : 'Die Plätze, die gleich beim Auslösen vergeben werden, verteilt die App Tag für Tag reihum. '
            . 'Wer an einem Tag einen Platz hat, rückt am nächsten Tag etwas nach hinten. '
            . 'So kommt jedes Kind möglichst oft dran, ohne dass du schnell sein musst. ')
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
            . '<p class="zahlen">' . nb_anzahl((int) $tag['plaetze'], 'Platz', 'Plätze') . ' · ' . (int) $u['belegt'] . ' belegt · <strong>'
            . $frei . ' frei</strong> <span class="leise">· ' . e($this->statusText($tag, true)) . '</span></p>';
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
        $laeuft = $this->nb->anmeldenLaeuft($tag); // „Losen“, „Der Reihe nach“: bis zum Ende des Anmeldens meldet man sich an
        $wieder = $stand === 'abgegeben' && $this->nb->darfWiederNehmen($tag, $id);
        $abwesend = isset($this->nb->abwesendAm((string) $tag['datum'])[$id]);
        if ($stand === 'abgegeben' && $abwesend && (!$wieder || ($laeuft && $frei < 1))) {
            $stand = 'abwesend'; // nimmt keinen freien Platz und kann sich nicht anmelden (wie der Server)
        }
        $ziel = $felder + ['tag_id' => (int) $tag['id'], 'kind_id' => $id];
        $html .= '<p>' . self::markeEltern($stand) . '</p>';
        if (!$offen) {
            if ($stand === 'weggefallen') {
                $html .= '<p>' . e(self::WEGGEFALLEN_SATZ) . '</p>';
            }
            return $html . '<p class="leise">Der Tag ist ' . e($this->statusText($tag, true)) . '. Änderungen macht jetzt nur noch die Leitung.</p></div>';
        }
        // Angebote zum Tauschen mit diesem Tag, angeboten oder bekommen.
        [$angebote, $bietet] = $this->tauschAngebote($basis, $felder, $tag, $id);
        $html .= $angebote;
        $voll = $this->nb->schrittGrenzeErreicht((int) $tag['id'], $id); // dann geht nur noch Abgeben
        $angemeldet = $laeuft && !$abwesend && isset($this->nb->angemeldet((int) $tag['id'])[$id]);
        $ergebnis = $this->nb->artVon($tag) === 'sofort' ? '' : $this->nb->vergabeErgebnis((int) $tag['id'], $id);
        if ($stand === 'sicher' || $stand === 'not') {
            if ($ergebnis === 'platz' && $stand === 'not') {
                $html .= '<p>Dein Kind hat bei der Vergabe ' . e($this->schlussWann((string) $tag['vergeben_am'], $tag)) . ' einen freien Platz bekommen.</p>';
            }
            $html .= $this->form($basis, $ziel + ['aktion' => 'abgabe'], self::knopf('Platz abgeben', 'zweit'))
                . ($voll ? '' : $this->weitergebenForm($basis, $ziel, $tag, $id, $versteckt))
                . ($bietet || $voll ? '' : $this->tauschForm($basis, $ziel, $tag, $id, $versteckt));
        } elseif ($stand === 'abgegeben' && $wieder && !$angemeldet && (!$laeuft || $frei > 0)) {
            // Nur nach einem „Platz abgeben“. Nach einem Weitergeben zählt das Kind wie eins ohne Platz.
            $html .= $frei > 0
                ? $this->streckeOderKnopf($basis, $ziel, $tag, $id, 'Platz doch wieder nehmen')
                : '<p class="leise">Gerade ist kein Platz mehr frei.</p>';
        } elseif ($laeuft && ($stand === 'ohne' || $stand === 'abgegeben')) {
            $bis = $this->schlussWann($this->nb->anmeldenEnde($tag), $tag);
            if ($angemeldet) {
                $html .= '<p>' . self::marke('angemeldet') . '</p>'
                    . '<p>Dein Kind ist für einen freien Platz angemeldet. Die freien Plätze werden ' . e($bis) . ' vergeben. Schau dann bitte wieder hier vorbei.</p>'
                    . $this->form($basis, $ziel + ['aktion' => 'abmelden'], self::knopf('Anmeldung zurücknehmen', 'zweit'))
                    . ($wieder && $frei > 0 ? $this->streckeOderKnopf($basis, $ziel, $tag, $id, 'Platz doch wieder nehmen') : '');
            } else {
                $html .= '<p>Die freien Plätze werden ' . e($bis) . ' vergeben. Bis dahin kannst du dein Kind dafür anmelden.</p>'
                    . $this->form($basis, $ziel + ['aktion' => 'anmelden'], self::knopf('Für einen freien Platz anmelden'));
            }
        } elseif ($stand === 'ohne' || $stand === 'abgegeben') {
            if ($ergebnis === 'leer') {
                $html .= '<p>Bei der Vergabe ' . e($this->schlussWann((string) $tag['vergeben_am'], $tag)) . ' hat es diesmal leider nicht gereicht: '
                    . 'es gab mehr Anmeldungen als freie Plätze. Das tut uns leid. Wird noch ein Platz frei, bekommt ihn, wer zuerst kommt.</p>';
            }
            // Auch ohne freien Platz sagt die Seite, wenn das Kind in der roten Strecke erst am Vorabend einen weiteren nehmen kann.
            $html .= $frei > 0 || $this->nb->freierPlatzSperreBis($tag, $id, $this->jetzt) !== null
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
        if ($this->nb->schrittGrenzeErreicht((int) $tag['id'], $kindId)) {
            return '<p class="leise">' . e(Notbetreuung::SCHRITTE_SATZ) . '</p>';
        }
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
            $n = count($nb->angemeldetDabei($tag));
            return '<p class="frei"><strong>Vergabe ' . e($this->schlussWann($this->nb->anmeldenEnde($tag), $tag)) . '</strong> · '
                . ($n === 1 ? '1 Anmeldung' : $n . ' Anmeldungen') . ' für ' . ($frei === 1 ? '1 freien Platz' : $frei . ' freie Plätze') . '. '
                . 'Bis dahin nimmt niemand einen freien Platz sofort: melde dein Kind bei „Mein Kind“ dafür an.</p>';
        }
        $html = '';
        // Ist der Tag gesperrt oder geschlossen, nimmt niemand mehr einen Platz: dann nur, was war.
        $offen = (string) $tag['status'] === 'offen';
        if ($nb->artVon($tag) !== 'sofort') {
            $html .= '<p class="leise">Die freien Plätze wurden ' . e($this->schlussWann((string) $tag['vergeben_am'], $tag)) . ' vergeben.'
                . ($offen ? ' Was danach frei wird, bekommt, wer zuerst kommt.' : '') . '</p>';
        }
        if ($frei > 0 && $offen) {
            $html .= '<p class="frei">' . ($frei === 1 ? '1 Platz ist frei. Wer zuerst kommt, bekommt ihn.' : $frei . ' Plätze sind frei. Wer zuerst kommt, bekommt einen.')
                . '</p>';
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
                    . ($this->nb->schrittGrenzeErreicht((int) $y['id'], $kindId) ? '<p class="leise">' . e(Notbetreuung::SCHRITTE_SATZ) . '</p>'
                        : $this->form($basis, $werte + ['aktion' => 'tausch_annehmen', 'kind_id' => $kindId], self::knopf('Tausch annehmen'), 'inline'))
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
            $tage = $this->nb->tauschTage($tag, $kindId, $this->jetzt->format('Y-m-d'));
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
            $ziele = $this->nb->tauschZiele($tag, $kindId, $this->jetzt->format('Y-m-d'));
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
            . 'Getauscht wird erst, wenn die Eltern des anderen Kindes das Angebot bei „Mein Kind“ annehmen. Dort sehen sie Vorname und Gruppe deines Kindes.</p>'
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
        $angemeldet = $laeuft ? array_column($this->nb->angemeldetDabei($tag), null, 'kind_id') : [];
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
            . '<p class="zahlen">' . nb_anzahl((int) $tag['plaetze'], 'Platz', 'Plätze') . ' · ' . (int) $u['belegt'] . ' belegt · <strong>'
            . $frei . ' frei</strong> <span class="leise">· ' . e($this->statusText($tag, true)) . '</span></p>';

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
}
