<?php
// Ansicht: Technik-Seiten (Anmeldung und Technik-Bereich). Ein Teil der Klasse Ansicht, als Trait eingebunden (use AnsichtTechnik).
// Reiner Umbau aus src/Ansicht.php, ohne neues Verhalten.

declare(strict_types=1);

trait AnsichtTechnik
{
    // ------------------------------------------------------------- Technik
    //
    // Der eigene Bereich für die Person, die den Server betreut. Keine
    // Reiter, keine Tages-Seiten, keine Kinder, keine Plätze; jede Karte sagt
    // in ein, zwei Sätzen, was sie tut.

    /** Der Verlauf der Technik als Liste, neueste zuerst (Leitung und Technik). */
    private function technikVerlaufListe(string $leer): string
    {
        // Die neuesten 20; Datensicherung und neues Passwort der Leitung stehen immer da, auch wenn seither viele Mails rausgingen.
        $eintraege = [];
        foreach ($this->nb->technikVerlauf(2 * Notbetreuung::TECHNIK_VERLAUF_MAX) as $nr => $eintrag) {
            if ($nr < 20 || in_array($eintrag['was'], Notbetreuung::TECHNIK_BLEIBT, true)) {
                $eintraege[] = $eintrag;
            }
        }
        if (count($eintraege) === 0) {
            return '<p class="leise">' . e($leer) . '</p>';
        }
        $viele = Notbetreuung::GESAMT_VERSUCHE . ' falsche Passwörter in ' . Notbetreuung::BREMSE_MINUTEN . ' Minuten';
        $texte = [
            'sicherung' => 'Datensicherung durch die Technik',
            'leitung_passwort' => 'Passwort der Leitung neu gesetzt durch die Technik',
            'logo_hochgeladen' => 'Logo hochgeladen durch die Technik',
            'logo_entfernt' => 'Hochgeladenes Logo entfernt durch die Technik',
            'favicon_hochgeladen' => 'Favicon hochgeladen durch die Technik',
            'favicon_entfernt' => 'Favicon entfernt durch die Technik',
            'farben' => 'Farben geändert durch die Technik',
            'farben_zurueck' => 'Farben zurückgestellt durch die Technik',
            'datenschutz' => 'Texte der Seite „Datenschutz“ geändert durch die Technik',
            'ntfy_server' => 'Ntfy: Server oder Thema eingetragen durch die Technik',
            'ntfy_entfernt' => 'Ntfy: Server ausgetragen durch die Technik',
            'ntfy_schluessel_gesetzt' => 'Ntfy: Zugangs-Schlüssel gesetzt durch die Technik',
            'ntfy_schluessel_entfernt' => 'Ntfy: Zugangs-Schlüssel entfernt durch die Technik',
            'ntfy_probe' => 'Ntfy: Probe gesendet durch die Technik',
            'ntfy_an' => 'Ntfy eingeschaltet durch die Leitung',
            'ntfy_aus' => 'Ntfy ausgeschaltet durch die Leitung',
            'ntfy_text' => 'Ntfy: Text geändert durch die Leitung',
            'gesamtbremse_admin' => 'Anmeldung der Leitung gebremst: ' . $viele . ', neue Geräte warten',
            'gesamtbremse_technik' => 'Anmeldung der Technik gebremst: ' . $viele . ', neue Geräte warten',
            'mail_server' => 'Mail: Server eingetragen oder geändert durch die Technik',
            'mail_entfernt' => 'Mail: Server ausgetragen durch die Technik',
            'mail_passwort_gesetzt' => 'Mail: Passwort gesetzt durch die Technik',
            'mail_passwort_entfernt' => 'Mail: Passwort entfernt durch die Technik',
            'mail_probe' => 'Mail: Probe gesendet durch die Technik',
            'mail_leitung' => 'Mail: Absender, Verteiler, Text oder Abbinder geändert durch die Leitung',
            'mail_nochmal' => 'Mail: „Nochmal senden“ gedrückt durch die Leitung',
            'mail_text_tag' => 'Mail: Text für einen Tag geändert durch die Leitung',
            'mail_eltern' => 'Mail an die Eltern gesendet',
            'mail_team' => 'Mail an das Team gesendet',
            'mail_eltern_fehler' => 'Mail an die Eltern nicht gesendet, Fehler beim Senden',
            'mail_team_fehler' => 'Mail an das Team nicht gesendet, Fehler beim Senden',
            'team_link' => 'Team-Link neu erzeugt durch die Leitung',
        ];
        $html = '<ul class="verlauf">';
        foreach ($eintraege as $eintrag) {
            $zeit = $eintrag['zeit'];
            $html .= '<li><span class="zeit">' . e(nb_datum_kurz(substr($zeit, 0, 10)) . ', ' . nb_uhrzeit($zeit) . ' Uhr') . '</span> '
                . '<span class="was">' . e($texte[$eintrag['was']] ?? $eintrag['was']) . '</span>'
                . (isset($eintrag['n'], $eintrag['bis'])
                    ? ' <span class="leise">(hält an: ' . (int) $eintrag['n'] . ' falsche Passwörter, zuletzt '
                        . e(nb_uhrzeit((new DateTimeImmutable('@' . (int) $eintrag['bis']))->setTimezone(nb_zeitzone())->format('Y-m-d H:i:s'))) . ' Uhr)</span>'
                    : '')
                . '</li>';
        }
        return $html . '</ul>';
    }

    private static function technikRahmen(string $inhalt, ?array $meldung, string $klasse = ''): string
    {
        $kopf = '<header class="kopf"><h1>' . e(self::$titel) . ' · Technik</h1></header>';
        return self::rahmen('Technik · ' . self::$titel, $kopf . self::meldung($meldung) . $inhalt, trim('leitung ' . $klasse));
    }

    public function technikErsterStart(bool $lokal, ?array $meldung): string
    {
        $min = Notbetreuung::TECHNIK_PASSWORT_MIN;
        if ($lokal) {
            $inhalt = '<section class="karte"><h2>Erster Start</h2><p>Leg bitte ein Passwort für die Technik fest (mindestens ' . $min
                . ' Zeichen, nicht dasselbe wie das der Leitung). Gespeichert wird nur eine Verschlüsselung, nicht das Passwort selbst.</p>'
                . $this->form(
                    '/technik',
                    ['aktion' => 'erstpasswort'],
                    '<label>Passwort der Technik <input type="password" name="passwort" required minlength="' . $min . '" maxlength="200" autocomplete="new-password"></label>'
                    . '<label>Noch einmal <input type="password" name="passwort2" required minlength="' . $min . '" maxlength="200" autocomplete="new-password"></label>'
                    . self::knopf('Passwort festlegen'),
                    'stapel'
                ) . '</section>';
        } else {
            $inhalt = '<section class="karte"><h2>Noch nicht eingerichtet</h2><p>Dieser Zugang wird am Server eingerichtet.</p></section>';
        }
        return self::technikRahmen($inhalt, $meldung);
    }

    public function technikAnmeldung(?array $meldung): string
    {
        $inhalt = '<section class="karte"><h2>Anmelden</h2>'
            . $this->form(
                '/technik',
                ['aktion' => 'login'],
                '<label>Passwort der Technik <input type="password" name="passwort" required maxlength="200" autocomplete="current-password"></label>'
                . self::knopf('Anmelden'),
                'stapel'
            ) . '</section>';
        return self::technikRahmen($inhalt, $meldung);
    }

    /**
     * Der Bereich der Technik.
     *
     * @param array<string,mixed> $stand Version, Stand der Datenbank, Größe, zuletzt geschlossen, Fehler (Web::technikStand)
     */
    public function technik(array $stand, string $link, ?array $meldung): string
    {
        $nb = $this->nb;
        $min = Notbetreuung::ADMIN_PASSWORT_MIN;

        // Oben, zugeklappt: Einrichten in 5 Schritten
        $inhalt = $this->soGehts('technik');

        // 1. Passwort der Leitung neu setzen
        $inhalt .= '<section class="karte"><h2>Passwort der Leitung neu setzen</h2>'
            . '<p>Hat die Leitung ihr Passwort vergessen, setzt du hier ein neues; das alte brauchst du dafür nicht. '
            . 'Danach gilt das alte nicht mehr, alle Geräte der Leitung sind abgemeldet, und der Schritt steht im Verlauf, den auch die Leitung sieht.</p>'
            . $this->form(
                '/technik',
                ['aktion' => 'leitung_passwort'],
                '<label>Neues Passwort der Leitung (mindestens ' . $min . ' Zeichen, nicht zu leicht zu erraten) <input type="password" name="neu" required minlength="' . $min . '" maxlength="200" autocomplete="new-password"></label>'
                . '<label>Noch einmal <input type="password" name="neu2" required minlength="' . $min . '" maxlength="200" autocomplete="new-password"></label>'
                . self::knopf('Neu setzen'),
                'stapel'
            ) . '</section>';

        // 2. Adresse für die Eltern (zog aus den Einstellungen der Leitung hierher)
        $an = $nb->elternPasswortAn();
        $versteckt = $nb->namenVersteckt();
        // Die Technik sieht nur die Adresse der App, nie den Link des Tages.
        $inhalt .= '<section class="karte"><h2>Adresse für die Eltern</h2>'
            . '<p>Eltern öffnen die Seite mit dem Link des Tages. Den Link gibt die Leitung weiter. '
            . 'Ohne diesen Link zeigt die Adresse der App nur die Ampel, ohne Namen und Plätze' . ($an ? ' (nur auf einem Gerät, auf dem schon einmal das Eltern-Passwort eingegeben wurde)' : '') . '.</p>'
            . '<p><input type="text" class="link" readonly value="' . e($link) . '" aria-label="Adresse der App"></p>'
            . '<p class="leise">'
            . ($an
                ? ($versteckt ? 'Die Zahlen (keine Namen)' : 'Die Liste') . ' sehen die Eltern erst nach dem Link und dem Eltern-Passwort.'
                : ($versteckt
                    ? 'Wer den Link des Tages hat, sieht die Zahlen, aber keine Namen. Das Eltern-Passwort ist aus.'
                    : 'Wer den Link des Tages hat, sieht die Liste. Das Eltern-Passwort ist aus.'))
            . ' Beides stellt die Leitung in ihren Einstellungen ein.</p></section>';

        // 3. Stand der App
        $geschlossen = $stand['geschlossen'] ?? null;
        $zuletzt = 'noch nie';
        if (is_array($geschlossen)) {
            $am = (string) $geschlossen['geschlossen_am'];
            $zuletzt = nb_datum_kurz((string) $geschlossen['datum']) . ' (' . nb_bereich_name((string) $geschlossen['bereich']) . '), '
                . ((string) $geschlossen['status'] === 'gesperrt' ? 'gesperrt' : 'von selbst geschlossen') . ' am '
                . nb_datum_kurz(substr($am, 0, 10)) . ' um ' . nb_uhrzeit($am) . ' Uhr';
        }
        $zeilen = [
            'Version' => (string) ($stand['version'] ?? NB_VERSION)
                . ((string) ($stand['eingespielt'] ?? '') !== '' ? ', eingespielt als Stand ' . $stand['eingespielt'] : ''),
            'Stand der Datenbank' => (string) (int) ($stand['datenbank_stand'] ?? 0),
            'PHP' => (string) ($stand['php'] ?? ''),
            'Größe der Datenbank' => nb_groesse((int) ($stand['groesse'] ?? 0)),
            'Zuletzt ein Tag geschlossen' => $zuletzt,
        ];
        $liste = '<ul class="verlauf">';
        foreach ($zeilen as $name => $wert) {
            $liste .= '<li><span class="leise">' . e($name) . ':</span> <span class="umbruch">' . e($wert) . '</span></li>';
        }
        $liste .= '</ul>';
        $fehler = $stand['fehler'] ?? [];
        if (!is_array($fehler) || count($fehler) === 0) {
            $fehlerListe = '<p class="leise">Keine Fehler gemerkt.</p>';
        } else {
            $fehlerListe = '<ul class="verlauf fehler">';
            foreach ($fehler as $f) {
                $fehlerListe .= '<li class="umbruch"><span class="zeit">' . e((string) ($f['zeit'] ?? '')) . '</span> '
                    . '<strong>' . e((string) ($f['art'] ?? '')) . '</strong>: ' . e((string) ($f['meldung'] ?? ''))
                    . ' <span class="leise">· ' . e((string) ($f['stelle'] ?? '')) . '</span></li>';
            }
            $fehlerListe .= '</ul>';
        }
        $inhalt .= '<section class="karte"><h2>Stand der App</h2>'
            . '<p>Hier siehst du, welcher Stand läuft und ob es zuletzt Fehler gab.</p>' . $liste
            . '<h3>Letzte Fehler</h3>'
            . '<p class="leise">Die letzten 20 aus der Datei <code>fehler.log</code> im Daten-Ordner, neueste oben. '
            . 'Eingaben (und damit Namen) werden vorher aus den Meldungen entfernt. Im Protokoll von PHP steht dieselbe gekürzte Meldung.</p>'
            . $fehlerListe . '</section>';

        // 4. Datensicherung herunterladen
        $inhalt .= '<section class="karte"><h2>Datensicherung herunterladen</h2>'
            . '<p>Lädt die Datenbank als eine Datei herunter: eine saubere Kopie, auch wenn gerade jemand etwas ändert. '
            . 'Anmeldungen, Fehlversuche, die gemerkten Geräte und die Passwörter von Leitung und Technik, der Team-Link, der Schlüssel für Ntfy, das Passwort für Mail, die Links für die Eltern und die IP-Adressen der Eltern sind nicht dabei; das Eltern-Passwort schon. '
            . 'Nach dem Zurückholen trägst du Schlüssel und Mail-Passwort neu ein, und die Leitung legt einen neuen Team-Link an.</p>'
            . '<p class="meldung fehler"><strong>Die Datei enthält die Namen der Kinder.</strong> Bewahr sie sicher auf und gib sie nicht weiter.</p>'
            . '<p>Jeder Abruf steht im Verlauf; die Leitung sieht ihn auch.</p>'
            . $this->form('/technik', ['aktion' => 'sicherung'], self::knopf('Datensicherung herunterladen'))
            . '<h3>Verlauf</h3>' . $this->technikVerlaufListe('Bisher nichts.')
            . '</section>';

        // 5. Logo
        $kita = nb_kita();
        $logo = $kita['logo'];
        $inhalt .= '<section class="karte"><h2>Logo</h2>'
            . '<p>Das Logo steht oben auf jeder Seite, auch bei den Eltern. Lade ein Bild als PNG oder JPEG hoch, höchstens '
            . e(nb_groesse(NB_LOGO_MAX_BYTES)) . '; es gilt vor dem Logo aus dem Ordner der Kita.</p>'
            . '<p class="leise">Jetzt: ' . ($logo === null ? 'kein Logo' : ($logo['hochgeladen'] ? 'das hochgeladene Logo' : 'das Logo aus dem Ordner der Kita'))
            . '. Als Bildtext steht der Name der Kita: „' . e($kita['name']) . '“.</p>'
            . $this->form(
                '/technik',
                ['aktion' => 'logo_hochladen'],
                '<label>Bild-Datei (PNG oder JPEG) <input type="file" name="logo" accept="image/png,image/jpeg" required></label>'
                . self::knopf('Hochladen'),
                'stapel',
                true
            )
            . ($logo !== null && $logo['hochgeladen']
                ? $this->form('/technik', ['aktion' => 'logo_entfernen'], self::knopf('Hochgeladenes Logo entfernen', 'zweit'))
                    . '<p class="leise">Danach gilt wieder das Logo aus dem Ordner der Kita, falls es dort eins gibt.</p>'
                : '');

        // Auf derselben Karte: das Favicon (Tab des Browsers, Home-Bildschirm, App der Leitung)
        $favicon = nb_favicon();
        $jetzt = 'kein Favicon';
        if ($favicon !== null) {
            $jetzt = $favicon['typ'] === 'image/png'
                ? 'ein PNG mit ' . $favicon['kante'] . ' Bildpunkten'
                : 'eine ICO-Datei';
        }
        $inhalt .= '<h3>Favicon</h3>'
            . '<p>Das Favicon ist das kleine Symbol im Tab des Browsers und bei den Lesezeichen. Lade ein PNG (quadratisch, '
            . NB_FAVICON_PNG_MIN . ' bis ' . NB_FAVICON_PNG_MAX . ' Bildpunkte) oder eine ICO-Datei hoch, höchstens '
            . e(nb_groesse(NB_FAVICON_MAX_BYTES)) . '.</p>'
            . '<p class="leise">Ein PNG ab ' . NB_FAVICON_HOME_MIN . ' Bildpunkten ist auch das Symbol, wenn jemand die Seite am Handy auf den Home-Bildschirm legt. '
            . 'Für die App der Leitung nimm am besten ein PNG mit ' . NB_FAVICON_PNG_MAX . ' Bildpunkten. '
            . 'Am iPhone wird ein durchsichtiger Hintergrund schwarz; nimm am besten ein Bild mit vollem Hintergrund.</p>'
            . '<p class="leise">Jetzt: ' . e($jetzt) . '.</p>'
            . ($favicon !== null && !$favicon['home']
                ? '<p class="leise">Für den Home-Bildschirm am Handy braucht es ein PNG mit mindestens ' . NB_FAVICON_HOME_MIN . ' Bildpunkten.</p>'
                : '')
            . $this->form(
                '/technik',
                ['aktion' => 'favicon_hochladen'],
                '<label>Bild-Datei (PNG oder ICO) <input type="file" name="favicon" accept="image/png,image/x-icon,.png,.ico" required></label>'
                . self::knopf('Hochladen'),
                'stapel',
                true
            )
            . ($favicon !== null
                ? $this->form('/technik', ['aktion' => 'favicon_entfernen'], self::knopf('Favicon entfernen', 'zweit'))
                : '')
            . '</section>';

        // 6. Farben (die Ampel-Farben bleiben fest)
        $farben = $nb->farben();
        $namen = [
            'orange' => 'Erste Hausfarbe (Linie unter dem Logo)',
            'hausgruen' => 'Zweite Hausfarbe (Band ganz unten)',
            'knopf' => 'Farbe der Knöpfe und Links',
        ];
        $felder = '';
        foreach ($namen as $name => $text) {
            $felder .= '<label>' . e($text) . ' <input type="color" name="' . e($name) . '" value="' . e($farben[$name]) . '"></label>';
        }
        $eigene = $nb->eigeneFarben() !== null;
        $inhalt .= '<section class="karte"><h2>Farben</h2>'
            . '<p>Hier stellst du zwei Hausfarben und die Farbe der Knöpfe ein; sie gelten auf allen Seiten. '
            . 'Rot, Gelb und Grün der Ampel bleiben immer gleich.</p>'
            . '<p class="leise">Auf den Knöpfen steht weiße Schrift. Ist die Farbe der Knöpfe dafür zu hell, lehnt die App sie ab. '
            . ($eigene ? 'Jetzt gelten eigene Farben.' : 'Jetzt gelten die üblichen Farben.') . '</p>'
            . $this->form('/technik', ['aktion' => 'farben'], $felder . self::knopf('Farben speichern'), 'stapel')
            . ($eigene
                ? $this->form('/technik', ['aktion' => 'farben_zurueck'], self::knopf('Zurückstellen', 'zweit'))
                    . '<p class="leise">„Zurückstellen“ nimmt alle drei eigenen Farben heraus.</p>'
                : '')
            . '</section>';

        // 7. Datenschutz: die zwei Texte (zogen aus den Einstellungen der Leitung hierher)
        $kontakt = $nb->datenschutzKontakt();
        $gebaut = '';
        foreach (self::gebautSaetze() as $satz) {
            $gebaut .= '<p class="leise">' . e($satz) . '</p>';
        }
        $inhalt .= '<section class="karte"><h2>Datenschutz</h2>'
            . '<p>Diese zwei Texte stehen auf der Seite „Datenschutz“, für alle lesbar, auch ohne Link, als reiner Text. '
            . 'Verantwortlich für den Inhalt bleibt die Kita. <a href="/datenschutz">Seite ansehen</a></p>'
            . '<p>Den Text „Verantwortlich und Kontakt“ zeigt auch das Impressum: derselbe Text steht dort und auf der Seite „Datenschutz“. '
            . '<a href="/impressum">Impressum ansehen</a></p>'
            . ($kontakt === '' ? '<p class="leise hinweis-fehlt">Noch fehlt, wer verantwortlich ist. Bis dahin steht dort: „' . e(self::VERANTWORTLICH_LEER) . '“</p>' : '')
            . $this->form(
                '/technik',
                ['aktion' => 'datenschutz'],
                '<label>Verantwortlich und Kontakt (für das Impressum: Name des Vereins oder Trägers, Anschrift, wer ihn vertritt, E-Mail) '
                . '<textarea name="kontakt" rows="4" maxlength="' . Notbetreuung::DATENSCHUTZ_KONTAKT_MAX . '">' . e($kontakt) . '</textarea></label>'
                . '<label>Weitere Hinweise der Kita (freiwillig) '
                . '<textarea name="hinweise" rows="4" maxlength="' . Notbetreuung::DATENSCHUTZ_HINWEISE_MAX . '">' . e($nb->datenschutzHinweise()) . '</textarea></label>'
                . self::knopf('Speichern'),
                'stapel'
            )
            . '<h3>Wer die App gebaut hat</h3>'
            . '<p class="leise">Unten auf der Seite „Datenschutz“ steht der eigene Satz der Kita (Zeile GEBAUT in kita.txt, im Ordner der Kita), '
            . 'zum Beispiel wer die App gebaut hat oder sich um die Technik kümmert. Ohne diese Zeile steht dort kein Name.</p>'
            . ($gebaut !== '' ? $gebaut : '<p class="leise">Zurzeit: keiner.</p>')
            . '</section>';

        // 8. Ntfy: Thema, wahlweise eigener Server (leer = ntfy.sh), Zugangs-Schlüssel (nie angezeigt), Probe, letzter Fehler
        $eingerichtet = $nb->ntfyEingerichtet();
        $schluessel = $nb->ntfySchluesselGesetzt();
        $eigener = $nb->ntfyEigenerServer();
        $ntfyFehler = $nb->ntfyLetzterFehler();
        $inhalt .= '<section class="karte"><h2>Ntfy</h2>'
            . '<p>Springt die Ampel eines Tages auf Rot, schickt die App einmal je rotem Tag (mit „Rot bis“ einmal für alle) eine kurze Mitteilung an dieses Thema, '
            . 'wenn die Leitung das in ihren Einstellungen eingeschaltet hat. Gesendet wird nur der Text der Leitung, ohne Link und ohne Namen; hat der Tag schon eine Abholzeit, steht sie darunter. '
            . 'Ohne eigenen Server geht sie über ' . self::linkNachAussen(self::NTFY_SEITE, 'ntfy.sh') . '; dann brauchen die Eltern nur die App und das Thema.</p>'
            . '<p><strong>Nimm ein geschütztes Thema</strong>: eines, an das nur mit dem Zugangs-Schlüssel gesendet werden kann '
            . '(bei ntfy.sh mit einem Konto dort, das das Thema für sich reserviert; bei einem eigenen Server mit seinen Rechten). Lesen bleibt für alle offen, die das Thema kennen. '
            . 'Ohne Schutz kann jeder, der den Namen kennt, selbst etwas an alle Eltern schicken, die das Thema abonniert haben; ein langer Name allein hilft da wenig.</p>'
            . '<p class="leise">Das Thema steht auf der Eltern-Seite mit dem Link des Tages, nicht auf der Ampel ohne Link. '
            . 'Eltern, die den Link einmal hatten, kennen es aber weiter, und sie können es weitergeben.</p>'
            . '<p class="leise">Ein eigener Server ist freiwillig. Dann zeigt ntfy auf Android-Handys dauernd einen Hinweis in der Leiste und braucht etwas mehr Akku '
            . '(das sagt die Anleitung den Eltern), und für das iPhone muss der Server <code>upstream-base-url</code> eingestellt haben.</p>'
            . '<p class="leise">Jetzt: ' . ($eingerichtet
                ? 'eingetragen, ' . ($eigener === '' ? 'über ntfy.sh' : 'über den eigenen Server') . ', die Leitung hat es ' . ($nb->ntfyAn() ? 'eingeschaltet' : 'ausgeschaltet') . '. Zugangs-Schlüssel: ' . ($schluessel ? 'ist eingetragen' : 'keiner') . '.'
                : 'nicht eingetragen, es geht nichts raus.') . '</p>'
            . $this->form(
                '/technik',
                ['aktion' => 'ntfy_server'],
                '<label>Name des Themas (Buchstaben, Ziffern, - und _) <input type="text" name="thema" maxlength="' . Ntfy::THEMA_MAX . '" '
                . 'pattern="[A-Za-z0-9_\-]+" autocomplete="off" value="' . e($nb->ntfyThema()) . '"></label>'
                . '<label>Eigener Server (freiwillig, nur https://; leer = ntfy.sh) <input type="text" name="adresse" maxlength="' . Ntfy::ADRESSE_MAX . '" inputmode="url" autocomplete="off" '
                . 'placeholder="https://ntfy.example.org" value="' . e($eigener) . '"></label>'
                . '<label>' . ($schluessel ? 'Zugangs-Schlüssel neu setzen (leer lassen = er bleibt)' : 'Zugangs-Schlüssel (frei lassen = keiner)')
                . ' <input type="password" name="schluessel" maxlength="' . Ntfy::SCHLUESSEL_MAX . '" autocomplete="off"></label>'
                . ($schluessel ? '<label class="haken"><input type="checkbox" name="schluessel_entfernen" value="1"> <span>Zugangs-Schlüssel entfernen</span></label>' : '')
            . self::knopf('Speichern'),
                'stapel'
            )
            . '<p class="leise">Der Schlüssel wird nach dem Speichern nicht mehr angezeigt und steht nicht in der Datensicherung. '
            . 'Lässt du Thema und Server leer und speicherst, ist Ntfy ausgetragen.</p>'
            . ($eingerichtet
                ? $this->form('/technik', ['aktion' => 'ntfy_probe'], self::knopf('Probe senden', 'zweit'))
                    . '<p class="leise">„Probe senden“ schickt den Text der Leitung einmal an das Thema, auch wenn sie Ntfy ausgeschaltet hat.</p>'
                : '')
            . '<p class="leise">Letzter Fehler beim Senden: '
            . ($ntfyFehler === null ? 'keiner.' : e(nb_datum_kurz(substr($ntfyFehler['zeit'], 0, 10)) . ', ' . nb_uhrzeit($ntfyFehler['zeit']) . ' Uhr: ' . $ntfyFehler['art'] . '.'))
            . '</p></section>';

        // 9. Mail über SMTP: Server, Port, Verschlüsselung, Benutzer, Passwort (nie angezeigt), Probe, letzter Fehler
        $mailDa = $nb->mailEingerichtet();
        $mailPasswort = $nb->mailPasswortGesetzt();
        $mailFehler = $nb->mailLetzterFehler();
        $artWahl = '';
        foreach (Mail::ARTEN as $wert => $name) {
            $artWahl .= '<option value="' . e($wert) . '"' . ($this->eingabe('mail_server', 'art', $nb->mailArt()) === $wert ? ' selected' : '') . '>' . e($name) . '</option>';
        }
        $inhalt .= '<section class="karte"><h2>Mail (SMTP)</h2>'
            . '<p>Über diesen Server schickt die App bei Rot eine Mail an den Verteiler der Eltern (mit dem Link des Tages) und eine an den des Teams (mit dem Team-Link oder ohne Link). '
            . 'Absender, Verteiler und den Text trägt die Leitung in ihren Einstellungen ein. '
            . 'Gesendet wird immer verschlüsselt, mit STARTTLS oder TLS; das Zertifikat des Servers wird geprüft.</p>'
            . '<p class="leise">Viele Anbieter nehmen nur Mails an, deren Absender zum Benutzer passt. Trag dann als Benutzer die Absender-Adresse der Leitung ein.</p>'
            . '<p class="leise">Jetzt: ' . ($mailDa
                ? 'eingetragen, ' . e($nb->mailServer() . ':' . $nb->mailPort()) . ' mit ' . e($nb->mailArt() === 'tls' ? 'TLS' : 'STARTTLS')
                    . '. Benutzer: ' . ($nb->mailBenutzer() === '' ? 'keiner' : e($nb->mailBenutzer())) . '. Passwort: ' . ($mailPasswort ? 'ist eingetragen' : 'keins') . '. '
                    . 'Absender der Leitung: ' . ($nb->mailAbsender() === '' ? 'noch keiner' : e($nb->mailAbsender())) . '.'
                : 'nicht eingetragen, es geht keine Mail raus.') . '</p>'
            . $this->form(
                '/technik',
                ['aktion' => 'mail_server'],
                '<label>Server (nur der Name, zum Beispiel smtp.example.org) <input type="text" name="server" maxlength="' . Mail::SERVER_MAX . '" autocomplete="off" '
                . 'placeholder="smtp.example.org" value="' . e($this->eingabe('mail_server', 'server', $nb->mailServer())) . '"></label>'
                . '<label>Port <input type="number" name="port" min="1" max="65535" value="' . e($this->eingabe('mail_server', 'port', (string) $nb->mailPort())) . '"></label>'
                . '<label>Verschlüsselung <select name="art">' . $artWahl . '</select></label>'
                . '<label>Benutzer (frei lassen = ohne Anmeldung) <input type="text" name="benutzer" maxlength="' . Mail::BENUTZER_MAX . '" autocomplete="off" value="' . e($this->eingabe('mail_server', 'benutzer', $nb->mailBenutzer())) . '"></label>'
                . '<label>' . ($mailPasswort ? 'Passwort neu setzen (leer lassen = es bleibt)' : 'Passwort (frei lassen = keins)')
                . ' <input type="password" name="passwort" maxlength="' . Mail::PASSWORT_MAX . '" autocomplete="new-password"></label>'
                . ($mailPasswort ? '<label class="haken"><input type="checkbox" name="passwort_entfernen" value="1"' . ($this->eingabe('mail_server', 'passwort_entfernen', '') === '1' ? ' checked' : '') . '> <span>Passwort entfernen</span></label>' : '')
                . self::knopf('Speichern'),
                'stapel'
            )
            . '<p class="leise">Das Passwort wird nach dem Speichern nicht mehr angezeigt und steht nicht in der Datensicherung. '
            . 'Lässt du den Server leer und speicherst, ist Mail ausgetragen.</p>'
            . ($mailDa && $nb->mailAbsender() !== ''
                ? $this->form('/technik', ['aktion' => 'mail_probe'], self::knopf('Probe senden', 'zweit'))
                    . '<p class="leise">„Probe senden“ schickt eine kurze Mail an die Absender-Adresse der Leitung, nicht an die Verteiler.</p>'
                : ($mailDa ? '<p class="leise">Für „Probe senden“ braucht es zuerst die Absender-Adresse der Leitung.</p>' : ''))
            . '<p class="leise">Letzter Fehler beim Senden: '
            . ($mailFehler === null ? 'keiner.' : e(nb_datum_kurz(substr($mailFehler['zeit'], 0, 10)) . ', ' . nb_uhrzeit($mailFehler['zeit']) . ' Uhr: ' . $mailFehler['art'] . '.'))
            . '</p></section>';

        // Eigenes Passwort und Abmelden
        $tmin = Notbetreuung::TECHNIK_PASSWORT_MIN;
        $inhalt .= '<section class="karte"><h2>Passwort der Technik ändern</h2>'
            . '<p>Dieses Passwort gilt nur hier. Nach dem Ändern sind alle anderen Geräte der Technik abgemeldet.</p>'
            . $this->form(
                '/technik',
                ['aktion' => 'technik_passwort'],
                '<label>Bisheriges Passwort <input type="password" name="alt" required maxlength="200" autocomplete="current-password"></label>'
                . '<label>Neues Passwort (mindestens ' . $tmin . ' Zeichen, nicht zu leicht zu erraten) <input type="password" name="neu" required minlength="' . $tmin . '" maxlength="200" autocomplete="new-password"></label>'
                . '<label>Noch einmal <input type="password" name="neu2" required minlength="' . $tmin . '" maxlength="200" autocomplete="new-password"></label>'
                . self::knopf('Ändern', 'zweit'),
                'stapel'
            ) . '</section>';

        $inhalt .= '<section class="karte"><h2>Abmelden</h2>'
            . '<p>Beendet die Anmeldung auf diesem Gerät. Ohne Abmelden endet sie nach höchstens ' . Notbetreuung::TECHNIK_SITZUNG_STUNDEN . ' Stunden.</p>'
            . $this->form('/technik', ['aktion' => 'logout'], self::knopf('Abmelden', 'zweit')) . '</section>';

        return self::technikRahmen($inhalt, $meldung, 'seite-technik'); // nur die Technik-Seite breit, die Anmeldung bleibt schmal
    }
}
