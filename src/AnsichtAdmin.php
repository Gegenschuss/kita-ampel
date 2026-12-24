<?php
// Ansicht: Seiten der Leitung (Admin). Ein Teil der Klasse Ansicht, als Trait eingebunden (use AnsichtAdmin).
// Reiner Umbau aus src/Ansicht.php, ohne neues Verhalten.

declare(strict_types=1);

trait AnsichtAdmin
{
    // --------------------------------------------------------------- Admin

    private function adminRahmen(string $aktiv, string $inhalt, ?array $meldung, string $klasse = '', string $skript = ''): string
    {
        $seiten = ['tag' => 'Tag', 'kinder' => 'Kinder', 'kalender' => 'Abwesend', 'einstellungen' => 'Einstellungen'];
        $nav = '<nav class="reiter" aria-label="Bereiche">';
        foreach ($seiten as $schluessel => $name) {
            $nav .= '<a href="/admin?seite=' . $schluessel . '"' . ($schluessel === $aktiv ? ' class="aktiv" aria-current="page"' : '') . '>' . e($name) . '</a>';
        }
        $nav .= $this->form('/admin', ['aktion' => 'logout'], self::knopf('Abmelden', 'klein zweit'), 'inline') . '</nav>';
        $klasse = trim('seite-' . $aktiv . ' ' . $klasse); // Gestaltung je Seite auf breiten Bildschirmen
        $kopf = '<header class="kopf"><h1>' . e(self::$titel) . ' · Leitung</h1></header>';
        $zweck = '<p class="seite-zweck">' . e(self::seitenZweck()[$aktiv] ?? '') . '</p>'; // der Satz oben je Seite
        if ($aktiv === 'tag') {
            $zweck .= $this->soGehts('leitung'); // darunter, zugeklappt: die kurze Anleitung
        }
        return self::rahmen('Leitung · ' . self::$titel, $kopf . $nav . $zweck . self::meldung($meldung) . $inhalt, trim('leitung ' . $klasse), $skript, '', true);
    }

    public function adminErsterStart(bool $lokal, ?array $meldung): string
    {
        $inhalt = '<header class="kopf"><h1>' . e(self::$titel) . ' · Leitung</h1></header>' . self::meldung($meldung);
        if ($lokal) {
            $inhalt .= '<section class="karte"><h2>Erster Start</h2><p>Leg bitte ein Admin-Passwort fest (mindestens 10 Zeichen). Gespeichert wird nur eine Verschlüsselung, nicht das Passwort selbst.</p>'
                . $this->form(
                    '/admin',
                    ['aktion' => 'erstpasswort'],
                    '<label>Admin-Passwort <input type="password" name="passwort" required minlength="10" autocomplete="new-password"></label>'
                    . '<label>Noch einmal <input type="password" name="passwort2" required minlength="10" autocomplete="new-password"></label>'
                    . self::knopf('Passwort festlegen'),
                    'stapel'
                ) . '</section>';
        } else {
            $inhalt .= '<section class="karte"><h2>Noch nicht eingerichtet</h2><p>Es ist noch kein Admin-Passwort gesetzt. '
                . 'Es kommt aus der Env-Datei des Servers (Zeile <code>ADMIN_PASSWORT=…</code>, mindestens 10 Zeichen).</p></section>';
        }
        return self::rahmen('Leitung · ' . self::$titel, $inhalt, 'leitung', '', '', true);
    }

    public function adminAnmeldung(?array $meldung): string
    {
        $inhalt = '<header class="kopf"><h1>' . e(self::$titel) . ' · Leitung</h1></header>' . self::meldung($meldung)
            . '<section class="karte"><h2>Anmelden</h2>'
            . $this->form(
                '/admin',
                ['aktion' => 'login'],
                '<label>Admin-Passwort <input type="password" name="passwort" required autocomplete="current-password"></label>'
                . self::knopf('Anmelden'),
                'stapel'
            ) . '</section>';
        return self::rahmen('Leitung · ' . self::$titel, $inhalt, 'leitung', '', '', true);
    }

    /** @param string $basis Anfang der Adresse für die Links der Eltern, z. B. "https://…" */
    /**
     * @param array<string,string> $eingaben nach einem abgelehnten Auslösen: bereich, plaetze, bis_datum, bis_zeit
     * @param array{tag_id:int,plaetze:int}|null $reduzieren die Warnung „Alle Plätze sind bereits belegt“ für diesen Tag und diese Zahl
     * @param array{tag_id:int,plaetze:int}|null $sicherAendern die Warnung vor dem Ändern der sicheren Plätze für diesen Tag und diese Zahl
     */
    public function adminTag(string $datum, string $heute, ?array $meldung, string $basis = '', bool $aeltere = false, array $eingaben = [], ?array $reduzieren = null, ?array $sicherAendern = null): string
    {
        $nb = $this->nb;
        $felder = ['seite' => 'tag', 'datum' => $datum];
        $tage = $nb->tageAm($datum);

        // Oben auf der ersten Seite der Leitung, weil sie den Link jeden Tag braucht.
        $inhalt = $this->linkKarte($basis, $felder);

        $inhalt .= '<section class="karte">' . $this->hilfe('datum') . '<h2>' . e(nb_datum_lang($datum)) . ($datum === $heute ? ' · heute' : '') . '</h2>'
            . '<form method="get" action="/admin" class="reihe"><input type="hidden" name="seite" value="tag">'
            . '<label>Anderer Tag <input type="date" name="datum" value="' . e($datum) . '" required></label>'
            . self::knopf('Zeigen', 'zweit') . '</form>';
        // Tage bleiben bis zum Stichtag (bis zu einem Kita-Jahr). Zuerst nur die der letzten
        // AUFHEBEN_TAGE Tage, die künftigen in einer eigenen Zeile; die übrigen über „Ältere Tage“ (derselbe Aufruf mit aeltere=1).
        $ab = nb_tag_weiter($heute, -Notbetreuung::AUFHEBEN_TAGE);
        $kommende = [];
        $letzte = [];
        $alte = [];
        foreach ($nb->letzteDaten() as $d) {
            if ($d > $heute) {
                array_unshift($kommende, $d);
            } elseif ($d >= $ab) {
                $letzte[] = $d;
            } else {
                $alte[] = $d;
            }
        }
        $tagLinks = static function (array $daten): string {
            $links = [];
            foreach ($daten as $d) {
                $links[] = '<a href="/admin?seite=tag&amp;datum=' . e($d) . '">' . e(nb_datum_kurz($d)) . '</a>';
            }
            return implode(' · ', $links);
        };
        if (count($kommende) > 0) {
            $inhalt .= '<p class="leise">Kommende rote Tage: ' . $tagLinks($kommende) . '</p>';
        }
        if (count($letzte) > 0) {
            $inhalt .= '<p class="leise">Letzte Tage: ' . $tagLinks($letzte) . '</p>';
        }
        if (count($alte) > 0) {
            $inhalt .= $aeltere
                ? '<p class="leise" id="aeltere">Ältere Tage: ' . $tagLinks($alte) . '</p>'
                : '<p class="leise"><a href="/admin?seite=tag&amp;datum=' . e($datum) . '&amp;aeltere=1#aeltere">Ältere Tage (' . count($alte) . ')</a></p>';
        }
        $inhalt .= '<p class="leise">' . e(self::alteTageSatz()) . '</p>';
        $inhalt .= '</section>';

        // Die Ampel, wie die Eltern sie für diesen Tag sehen, und der Schalter für Gelb
        $farbe = $nb->ampel($datum);
        $gelb = $nb->gelbAm($datum);
        $texte = [
            'rot' => 'Das sehen die Eltern: Notbetreuung ist ausgelöst, sie schauen nach ihrem Kind.',
            'gelb' => 'Das sehen die Eltern: Es kann eine Notbetreuung geben, zu tun ist noch nichts.',
            'gruen' => 'Das sehen die Eltern: Alles läuft normal, es ist nichts zu tun.',
        ];
        if ($datum < $heute) {
            $texte = array_fill_keys(array_keys($texte), 'Der Tag ist vorbei, die Eltern sehen ihn nicht mehr.');
        }
        $schalter = '';
        if ($datum >= $heute) {
            $feld = '<label>Hinweis für die Eltern (freiwillig, höchstens 200 Zeichen) '
                . '<input type="text" name="hinweis" maxlength="200" value="' . e((string) $gelb) . '"></label>';
            if ($gelb === null) {
                $schalter = $this->form('/admin', $felder + ['aktion' => 'gelb', 'an' => '1'], $feld . self::knopf('Ampel auf Gelb schalten', 'zweit'), 'stapel')
                    . '<p class="leise">Gelb warnt die Eltern vor, ohne dass sie etwas tun müssen. Es gilt nur für diesen Tag und geht danach von selbst aus. Rot wird die Ampel erst, wenn du die Notbetreuung auslöst.</p>'
                    . '<p class="leise">' . e($nb->elternPasswortAn() ? self::GELB_OFFEN_PASSWORT : self::GELB_OFFEN_SATZ) . '</p>';
            } else {
                $schalter = ($farbe === 'rot' ? '<p class="leise">Gelb ist für diesen Tag eingeschaltet. Die Eltern sehen Rot, solange die Notbetreuung ausgelöst ist.</p>' : '')
                    . $this->form('/admin', $felder + ['aktion' => 'gelb', 'an' => '1'], $feld . self::knopf('Hinweis speichern', 'zweit'), 'stapel')
                    . '<p class="leise">' . e($nb->elternPasswortAn() ? self::GELB_OFFEN_PASSWORT : self::GELB_OFFEN_SATZ) . '</p>'
                    . $this->form('/admin', $felder + ['aktion' => 'gelb', 'an' => '0'], self::knopf('Gelb ausschalten', 'zweit'));
            }
        }
        // Ist für diesen Tag eine Mitteilung über Ntfy versucht worden: ob sie rausging.
        $ntfy = $farbe === 'rot' ? $nb->ntfyStandAm($datum) : null;
        if ($ntfy !== null) {
            $um = nb_schrittzeit($ntfy['zeit'], $datum) . ' Uhr';
            $schalter = ($ntfy['stand'] === 'fehler'
                ? '<p class="meldung fehler">Mitteilung über Ntfy: nicht gesendet (' . e($um) . '). Den Fehler sieht die Technik.</p>'
                : '<p class="leise">Mitteilung über Ntfy: ' . ($ntfy['stand'] === 'gesendet' ? 'gesendet' : 'wird gesendet') . ' (' . e($um) . ').</p>')
                . $schalter;
        }
        $inhalt .= self::ampel($farbe, $texte[$farbe], $schalter, $this->hilfe('ampel'));

        // Rot setzen geht ab heute, heute nur bis zur Schließzeit.
        $geht = $datum > $this->jetzt->format('Y-m-d') || ($datum === $this->jetzt->format('Y-m-d') && $this->jetzt->format('H:i') < $nb->schliesszeit());
        foreach (NB_BEREICHE as $bereich => $name) {
            $inhalt .= '<section class="karte bereich">' . $this->hilfe(!isset($tage[$bereich]) ? ($geht ? 'bereich_neu' : 'bereich_aus') : ((string) $tage[$bereich]['status'] === 'offen' ? 'bereich' : 'bereich_zu'), ['{bereich}' => $name]) . '<h2>' . e($name) . '</h2>';
            if (!isset($tage[$bereich]) && $datum < $this->jetzt->format('Y-m-d')) {
                // Ein vergangener Tag lässt sich nicht mehr rot setzen (der Server lehnt es ab).
                $inhalt .= '<p>Nicht ausgelöst. Der Tag ist vorbei; rot setzen geht nur ab heute.</p>';
            } elseif (!isset($tage[$bereich]) && !$geht) {
                $inhalt .= '<p>Nicht ausgelöst. Die Schließzeit (' . e($nb->schliesszeit()) . ' Uhr) ist heute schon vorbei; rot setzen geht jetzt erst ab morgen.</p>';
            } elseif (!isset($tage[$bereich])) {
                // Nach einem abgelehnten Auslösen stehen die Eingaben wieder im Formular.
                $vorher = ($eingaben['bereich'] ?? '') === $bereich ? $eingaben : [];
                $anwesend = count($nb->kinder($bereich)) - count(array_intersect_key(
                    $nb->abwesendAm($datum),
                    array_column($nb->kinder($bereich), 'id', 'id')
                ));
                // Bei „Losen“ und „Der Reihe nach“ das Ende des Anmeldens, vorbelegt wie eingestellt (Minuten oder feste Uhrzeit).
                $art = $nb->vergabeArt();
                $bisFelder = '';
                $bisText = '';
                if ($art !== 'sofort') {
                    $vorschlag = $nb->anmeldenBisVorschlag($this->jetzt, $datum);
                    $bisFelder = '<label>Anmelden bis <input type="date" name="bis_datum" value="' . e($vorher['bis_datum'] ?? substr($vorschlag, 0, 10)) . '" required></label>'
                        . '<label>um <input type="time" name="bis_zeit" value="' . e($vorher['bis_zeit'] ?? substr($vorschlag, 11, 5)) . '" required></label>';
                    $bisText = '<p class="leise">Freie Plätze: <strong>' . e(self::artName($art)) . '</strong> (ändern kannst du das unter Einstellungen). '
                        . 'Bis zu dieser Uhrzeit melden die Eltern ihr Kind für einen freien Platz an, dann wird vergeben. '
                        . 'Die Uhrzeit muss vor dem Schließen des Tages um ' . e($nb->schliesszeit()) . ' Uhr liegen. '
                        . 'Mit „Rot bis“ gilt dieses eine Ende des Anmeldens für alle Tage des Zeitraums: auch für die späteren Tage wird dann schon vergeben.</p>';
                }
                // Ist ein anderer Tag des Bereichs noch nicht gezählt, rechnen seine Plätze beim Auslösen vorläufig mit.
                $offeneTage = $nb->nichtGezaehltVor($bereich, $datum, true);
                $vorlaeufig = '';
                $auchSpaeter = count($offeneTage) > 0 && $offeneTage[count($offeneTage) - 1] > $datum;
                if ($auchSpaeter) {
                    $vorlaeufig = '<p>' . (count($offeneTage) === 1 ? 'Der rote Tag ' : 'Die roten Tage ')
                        . e(implode(', ', array_map('nb_datum_kurz', $offeneTage)))
                        . (count($offeneTage) === 1 ? ' ist noch nicht gezählt. Seine' : ' sind noch nicht gezählt. Deren')
                        . ' Plätze sind hier schon mitgerechnet.</p>';
                } elseif (count($offeneTage) === 1) {
                    $vorlaeufig = '<p>Der Tag davor (' . e(nb_datum_kurz($offeneTage[0])) . ') ist noch nicht gezählt. '
                        . 'Seine Plätze sind hier schon mitgerechnet.</p>';
                } elseif (count($offeneTage) > 1) {
                    $vorlaeufig = '<p>Die Tage davor (' . e(implode(', ', array_map('nb_datum_kurz', $offeneTage))) . ') sind noch nicht gezählt. '
                        . 'Deren Plätze sind hier schon mitgerechnet.</p>';
                }
                $inhalt .= '<p>Noch nicht ausgelöst. ' . ($anwesend === 1 ? '1 Kind ist' : $anwesend . ' Kinder sind') . ' laut Kalender anwesend.</p>' . $vorlaeufig
                    . $this->form(
                        '/admin',
                        $felder + ['aktion' => 'ausloesen', 'bereich' => $bereich],
                        // Die Eingabetaste in einem der Felder: ohne diesen ersten Knopf täte sie nichts, weil das Feld für „rot“
                        // noch zu ist. So antwortet die App mit dem Hinweis, dass „rot“ fehlt; ausgelöst wird nichts.
                        '<button type="submit" formnovalidate hidden>Weiter</button>'
                        . '<label>Plätze <input type="number" name="plaetze" min="1" max="99" value="' . e((string) ($vorher['plaetze'] ?? $nb->vorgabePlaetze($bereich))) . '" required></label>'
                        . '<label>Rot bis (freiwillig) <input type="date" name="bis_tag" min="' . e(max($datum, $this->jetzt->format('Y-m-d'))) . '" max="' . e(nb_tag_weiter($datum, Notbetreuung::ZEITRAUM_TAGE - 1)) . '"'
                        . ' value="' . e($vorher['bis_tag'] ?? '') . '"></label>'
                        . '<label>Abholung bis (freiwillig) <input type="time" name="abholen" value="' . e($vorher['abholen'] ?? '') . '"></label>'
                        . $bisFelder
                        . $this->ausloesenFenster($bereich, $name, $datum)
                    )
                    . '<p class="leise">' . e(self::sicherHinweis($nb->sicherePlaetze($bereich))) . '</p>'
                    . '<p class="leise">Für mehrere Tage wählst du bei „Rot bis“ den letzten Tag. Samstag, Sonntag und Tage, die schon rot sind, lässt die App aus. '
                    . 'Jeder Tag bekommt seine eigene Liste: wer an einem Tag einen Platz hat, rückt am nächsten etwas nach hinten.</p>'
                    . '<p class="leise">Mit „Abholung bis“ sehen die Eltern an der Ampel, bis wann sie ihr Kind abholen. '
                    . 'Die Uhrzeit gilt für jeden Tag des Zeitraums; ändern kannst du sie danach an jedem Tag einzeln.</p>'
                    . $bisText;
            } else {
                $inhalt .= $this->adminBereich($tage[$bereich], $felder, $reduzieren, $sicherAendern);
            }
            $inhalt .= '</section>';
        }

        if (count($tage) > 0) {
            $inhalt .= '<section class="karte">' . $this->hilfe('verlauf') . '<h2>Verlauf</h2>'
                . $this->verlaufListe(
                    array_values($tage),
                    '/admin',
                    $felder,
                    static function (array $eintrag, array $tag): bool {
                        // Die sicheren Plätze ändert auch „Rückgängig“ nur am offenen Tag.
                        return $eintrag['neuester'] === true && (!isset($eintrag['sicherzahl']) || (string) $tag['status'] === 'offen');
                    }
                ) . $this->vergabeVerlauf(array_values($tage)) . '</section>';
        }

        // Kommentare auch an einem Tag, der nicht mehr rot ist: dort kann die Leitung sie noch löschen.
        $kommentare = $nb->kommentare($datum);
        if (count($tage) > 0 || count($kommentare) > 0) {
            $strecke = $nb->rotStrecke($datum);
            $inhalt .= '<section class="karte">' . $this->hilfe('kommentare') . '<h2>' . e(self::kommentarUeberschrift($strecke)) . '</h2>';
            if (count($kommentare) === 0) {
                $inhalt .= '<p class="leise">Noch keine Kommentare.</p>';
            } else {
                $inhalt .= '<ul class="kommentare">';
                foreach ($kommentare as $k) {
                    $inhalt .= '<li><p class="von">' . e((string) $k['von']) . ' <span class="zeit">' . e(self::kommentarZeit($k, $strecke)) . '</span>'
                        . $this->ipText($k['ip'] ?? null) . '</p>'
                        . '<p>' . nl2br(e((string) $k['text'])) . '</p>'
                        . $this->form('/admin', $felder + ['aktion' => 'kommentar_loeschen', 'id' => (int) $k['id']], '<label class="haken"><input type="checkbox" name="sicher" value="1" required> <span>Ja, löschen</span></label>' . self::knopf('Löschen', 'klein warn'), 'stapel')
                        . '</li>';
                }
                $inhalt .= '</ul>';
            }
            $inhalt .= (count($tage) === 0 ? '<p class="leise">Der Tag ist nicht mehr rot: die Eltern sehen diese Kommentare nicht.</p>' : $this->form(
                '/admin',
                $felder + ['aktion' => 'kommentar'],
                '<label>Kommentar der Leitung <textarea name="text" rows="2" maxlength="500" required></textarea></label>'
                . self::knopf('Kommentar senden', 'zweit'),
                'stapel'
            )) . '</section>';
        }
        // Das kleine eigene Skript für „Kopieren“ (ohne Skript bleibt das Feld zum Markieren)
        return $this->adminRahmen('tag', $inhalt, $meldung, '', '/kopieren.js');
    }

    /**
     * Karte „Link für die Eltern“: der Link für heute und für morgen,
     * je mit „Kopieren“ und „Link erneuern“. Fehlt ein Link, entsteht er jetzt.
     * Der Link steht als Text; ohne Skript lässt er sich von Hand markieren.
     *
     * @param array<string,string> $felder
     */
    private function linkKarte(string $basis, array $felder): string
    {
        $heute = $this->jetzt->format('Y-m-d');
        $morgen = nb_tag_weiter($heute, 1);
        $tage = ['heute' => $heute, 'morgen' => $morgen];
        // Liegt morgen in derselben roten Strecke wie heute, ist es derselbe Link: dann nur ein Feld.
        $giltBis = $this->nb->elternLinkGiltBis($heute);
        if ($giltBis >= $morgen) {
            unset($tage['morgen']);
        }
        $html = '<section class="karte eltern-link">' . $this->hilfe('eltern_link') . '<h2>Link für die Eltern</h2>'
            . '<p>Die Eltern-Seite öffnet sich nur mit dem Link des Tages. ' . ($this->nb->mailBereit('eltern')
                ? 'Bei Rot schickt ihn die App von selbst per Mail an die Eltern; du kannst ihn auch selbst weitergeben, zum Beispiel im Gruppen-Chat.'
                : 'Schick ihn den Eltern, zum Beispiel per Mail oder im Gruppen-Chat.') . '</p>'
            . '<div class="link-tage">';
        foreach ($tage as $wann => $tag) {
            $link = $basis . '/l/' . Notbetreuung::linkAnzeige($this->nb->elternLink($tag, $this->jetzt));
            $id = 'link-' . $wann;
            $bis = $this->nb->elternLinkGiltBis($tag);
            // Bis wann der jetzige Link gilt, auch auf Tagen, auf die er beim Aufheben gewandert ist.
            $altBis = $this->nb->elternLinkErneuernTrifftBis($tag, $this->jetzt);
            if ($bis === $tag) {
                $gilt = $wann === 'heute'
                    ? 'Gilt heute bis 24 Uhr.'
                    : 'Gilt ab sofort bis morgen 24 Uhr. So kannst du ihn schon am Abend vorher schicken.';
            } else {
                $gilt = 'Gilt ' . ($wann === 'heute' ? '' : 'ab sofort ') . 'bis ' . self::tagKurz($bis) . ', 24 Uhr'
                    . ($wann === 'heute' ? '; morgen ist es derselbe Link.' : '. So kannst du ihn schon am Abend vorher schicken.');
            }
            $html .= '<div class="link-tag">'
                . '<h3>' . ($wann === 'heute' ? 'Heute' : 'Morgen') . ', ' . e(nb_datum_lang($tag)) . '</h3>'
                . '<div class="link-feld"><span class="link-text" id="' . $id . '">' . e($link) . '</span>'
                . '<button type="button" class="knopf zweit kopieren" data-kopieren="' . $id . '" hidden>Kopieren</button></div>'
                . '<p class="leise">' . e($gilt) . '</p>'
                . $this->mailKasten($tag, $felder, $link)
                . ($wann === 'heute' && !isset($tage['morgen']) ? $this->mailMorgen($heute, $morgen, $felder, $link) : '')
                . '<details><summary>Link erneuern</summary>'
                . '<p>Ist der Link in falsche Hände geraten, erzeugst du hier einen neuen. Der alte gilt dann sofort nicht mehr, '
                . ($altBis > $tag ? 'auch nicht für die roten Tage bis ' . e(self::tagKurz($altBis)) . ', und ' : 'auch ')
                . 'nicht auf Geräten, die ihn schon geöffnet haben. '
                . '<strong>Alle Eltern brauchen dann den neuen Link.</strong></p>'
                . $this->form(
                    '/admin',
                    $felder + ['aktion' => 'link_erneuern', 'link_datum' => $tag],
                    '<label class="haken"><input type="checkbox" name="sicher" value="1" required> <span>Ja, den Link für ' . $wann . ' erneuern</span></label>'
                    . self::knopf('Link erneuern', 'warn'),
                    'stapel'
                )
                . '</details></div>';
        }
        $html .= '</div>';
        if ($this->nb->mailVerteilerBereit() !== []) {
            $html .= $this->hilfe('mail_tag', [], 'zeile');
        }
        $verlauf = $this->nb->elternLinkVerlauf(3);
        if (count($verlauf) > 0) {
            $html .= '<p class="leise">Zuletzt erneuert: ';
            $teile = [];
            foreach ($verlauf as $eintrag) {
                $teile[] = e(nb_datum_kurz(substr($eintrag['zeit'], 0, 10)) . ', ' . nb_uhrzeit($eintrag['zeit']) . ' Uhr (Link für den ' . nb_datum_kurz($eintrag['datum']) . ')');
            }
            $html .= implode(' · ', $teile) . '</p>';
        }
        $mails = $this->nb->mailVerlauf(3);
        if (count($mails) > 0) {
            $teile = [];
            foreach ($mails as $eintrag) {
                $an = strpos($eintrag['was'], 'mail_eltern') === 0 ? 'eltern' : 'team';
                $teile[] = e(nb_datum_kurz(substr($eintrag['zeit'], 0, 10)) . ', ' . nb_uhrzeit($eintrag['zeit']) . ' Uhr an ' . Mail::VERTEILER[$an]
                    . (substr($eintrag['was'], -7) === '_fehler' ? ' (nicht gesendet)' : ''));
            }
            $html .= '<p class="leise">Zuletzt per Mail: ' . implode(' · ', $teile) . '</p>';
        }
        $html .= '<p><a href="/admin/eltern">Eltern-Seite öffnen</a> <span class="leise">(du brauchst dafür keinen Link)</span></p>';
        return $html . '</section>';
    }

    /**
     * Gilt der Link von heute auch morgen, steht morgen nicht eigens da. Hat morgen
     * aber eine eigene Mail oder ist heute nicht rot, steht ihr Kasten hier darunter.
     *
     * @param array<string,string> $felder
     */
    private function mailMorgen(string $heute, string $morgen, array $felder, string $link): string
    {
        $stand = $this->nb->mailStandAm($morgen);
        if ($this->nb->ampel($heute) === 'rot' && ($stand['datum'] ?? '') === ($this->nb->mailStandAm($heute)['datum'] ?? '')) {
            return '';
        }
        $kasten = $this->mailKasten($morgen, $felder, $link);
        return $kasten === '' ? '' : '<h3>Mail für morgen, ' . e(nb_datum_lang($morgen)) . '</h3>' . $kasten;
    }

    /**
     * Beim Link eines roten Tages (heute oder morgen) der Stand der Mail an die
     * Verteiler, darunter, nur mit eingetragenem Verteiler, die Mail: den Text
     * ändert die Leitung hier nur für diesen Tag, Link und Abbinder stehen nur
     * zum Ansehen darunter (und was das Team statt des Links bekommt). „Nochmal senden“ schickt die Mail mit dem Text,
     * „Nur speichern“ merkt ihn sich nur. Text und Abbinder für alle Tage
     * stehen unter Einstellungen.
     *
     * @param array<string,string> $felder
     */
    private function mailKasten(string $tag, array $felder, string $link): string
    {
        $nb = $this->nb;
        if ($nb->mailVerteilerBereit() === [] || $nb->ampel($tag) !== 'rot') {
            return '';
        }
        $stand = $nb->mailStandAm($tag);
        $fehler = $stand !== null && in_array('fehler', $stand['an'], true);
        $abbinder = trim($nb->mailAbbinder());
        // Das Team bekommt den Link der Eltern nie (Notbetreuung::mailLinkFuer).
        $team = !$nb->mailBereit('team') ? '' : '<p class="leise">' . ($nb->teamLink() !== null
            ? 'Die Mail an das Team hat denselben Text, statt dieses Links aber den Team-Link, der nur zum Lesen ist.'
            : 'Die Mail an das Team hat denselben Text, aber keinen Link: Diesen bekommen nur die Eltern, und einen Team-Link gibt es noch nicht.') . '</p>';
        return '<div class="mail">'
            . '<p class="' . ($fehler ? 'meldung fehler' : 'leise') . '">' . e($stand === null ? 'Für diesen Tag ist noch keine Mail an die Verteiler gesendet.' : self::mailStandSatz($stand, $this->jetzt)) . '</p>'
            . $this->form(
                '/admin',
                $felder + ['aktion' => 'mail_nochmal', 'link_datum' => $tag],
                '<label>Text der Mail, nur für diesen Tag <textarea name="text" rows="6" maxlength="' . Mail::TEXT_MAX . '" required>' . e(($this->abgelehnt['link_datum'] ?? '') === $tag ? $this->eingabe('mail_nochmal', 'text', $nb->mailTextAm($tag)) : $nb->mailTextAm($tag)) . '</textarea></label>'
                . '<p class="leise">' . ($nb->mailTextAmEigen($tag)
                    ? 'Das ist der eigene Text für diesen Tag. Für die anderen Tage gilt der Text unter Einstellungen bei „Mail“.'
                    : 'Änderst du ihn hier, gilt er nur für diesen Tag. Für alle Tage stellst du ihn unter Einstellungen bei „Mail“ ein.') . '</p>'
                . '<div class="mail-rest"><p class="leise">Darunter in der Mail' . ($team === '' ? '' : ' an die Eltern') . ', nur zum Ansehen:</p>'
                . '<p><strong>' . e($link) . '</strong></p>'
                . ($abbinder !== '' ? '<p>' . nl2br(e($abbinder), false) . '</p>' : '')
                . '</div>'
                . $team
                . '<p class="knoepfe">' . self::knopf($stand === null ? 'Mail jetzt senden' : 'Nochmal senden', 'zweit klein')
                . ' <button type="submit" class="knopf zweit klein" name="nur_speichern" value="1">Nur speichern</button></p>',
                'stapel'
            )
            . '</div>';
    }

    /**
     * Der Stand einer Mail bei Rot in einem Satz: „Mail gesendet um 07:00 an
     * die Eltern und das Team.“, was gescheitert ist (mit der Art des Fehlers)
     * oder dass sie auf den Link wartet.
     *
     * @param array{datum:string,zeit:string,bis:string,an:array<string,string>,fehler:string} $stand Notbetreuung::mailStandAm
     */
    public static function mailStandSatz(array $stand, DateTimeImmutable $jetzt): string
    {
        $wann = substr($stand['zeit'], 0, 10) === $jetzt->format('Y-m-d')
            ? 'um ' . nb_uhrzeit($stand['zeit'])
            : 'am ' . nb_datum_kurz(substr($stand['zeit'], 0, 10)) . ' um ' . nb_uhrzeit($stand['zeit']);
        $je = [];
        foreach ($stand['an'] as $wer => $was) {
            $je[$was][] = Mail::VERTEILER[$wer];
        }
        $wen = static function (array $namen): string {
            return implode(' und ', $namen);
        };
        $saetze = [];
        if (isset($je['gesendet'])) {
            $saetze[] = 'Mail gesendet ' . $wann . ' Uhr an ' . $wen($je['gesendet']) . '.';
        }
        if (isset($je['fehler'])) {
            $saetze[] = 'Mail an ' . $wen($je['fehler']) . ' nicht gesendet' . ($stand['fehler'] !== '' ? ': ' . $stand['fehler'] : '') . '.';
        }
        if (isset($je['sendet'])) {
            $saetze[] = 'Mail an ' . $wen($je['sendet']) . ' wird gerade gesendet.';
        }
        if (isset($je['wartet'])) {
            $saetze[] = 'Die Mail an ' . $wen($je['wartet']) . ' geht am ' . nb_datum_kurz(nb_tag_weiter($stand['datum'], -1))
                . ' raus, sobald es den Link gibt.';
        }
        return $saetze === [] ? 'Für diesen Tag ist noch keine Mail an die Verteiler gesendet.' : implode(' ', $saetze);
    }

    /**
     * Überschrift der Karte „Kommentare“: bei einer roten Strecke aus mehreren
     * Tagen mit ihrem ersten und letzten Tag.
     *
     * @param list<string> $strecke Notbetreuung::rotStrecke() des gezeigten Tages
     */
    private static function kommentarUeberschrift(array $strecke): string
    {
        return count($strecke) > 1
            ? 'Kommentare (' . self::tagKurz($strecke[0]) . ' bis ' . self::tagKurz($strecke[count($strecke) - 1]) . ')'
            : 'Kommentare';
    }

    /**
     * Uhrzeit eines Kommentars; bei einer roten Strecke aus mehreren Tagen davor
     * der Tag, auf dessen Seite er geschrieben wurde (dort ist er gespeichert).
     *
     * @param array<string,mixed> $kommentar
     * @param list<string> $strecke
     */
    private static function kommentarZeit(array $kommentar, array $strecke): string
    {
        return (count($strecke) > 1 ? self::tagKurz((string) $kommentar['datum']) . ' · ' : '')
            . nb_uhrzeit((string) $kommentar['zeit']);
    }

    /** "Fr, 12.12." */
    private static function tagKurz(string $datum): string
    {
        return Notbetreuung::tagKurz($datum);
    }

    /**
     * @param array{tag_id:int,plaetze:int}|null $reduzieren siehe adminTag()
     * @param array{tag_id:int,plaetze:int}|null $sicherAendern siehe adminTag()
     */
    private function adminBereich(array $tag, array $felder, ?array $reduzieren = null, ?array $sicherAendern = null): string
    {
        $nb = $this->nb;
        $u = $nb->uebersicht($tag);
        $tagId = (int) $tag['id'];
        $status = (string) $tag['status'];
        $frei = (int) $u['frei'];
        $ziel = $felder + ['tag_id' => $tagId];

        // Höchstens so viele Plätze sind sicher; mehr, als der Tag Plätze hat, geht nicht.
        $sicher = min(Notbetreuung::sicherAmTag($tag), (int) $tag['plaetze']);
        $html = '<p class="zahlen">' . nb_anzahl((int) $tag['plaetze'], 'Platz', 'Plätze') . ', davon ' . ($sicher === 0 ? 'keiner' : 'höchstens ' . $sicher) . ' sicher · '
            . (int) $u['belegt'] . ' belegt · <strong>' . $frei . ' frei</strong>'
            . ' <span class="leise">· ' . e($this->statusText($tag)) . ((int) $tag['gezaehlt'] === 1 ? ' · gezählt' : '') . '</span></p>';

        $html .= '<div class="werkzeug">'
            . $this->form(
                '/admin',
                $ziel + ['aktion' => 'plaetze'],
                '<label>Plätze <input type="number" name="plaetze" min="1" max="99" value="' . (int) $tag['plaetze'] . '" required></label>'
                . self::knopf('Ändern', 'zweit')
            );
        // Bis wann die Eltern ihr Kind abholen: steht an der Ampel der Eltern; leer = keine Angabe.
        $html .= $this->form(
            '/admin',
            $ziel + ['aktion' => 'abholen'],
            '<label>Abholung bis <input type="time" name="abholen" value="' . e(Notbetreuung::abholzeit($tag)) . '"></label>'
            . self::knopf('Speichern', 'zweit')
        );
        if ($status === 'offen') {
            // Wie viele der Plätze sicher sind, nur solange der Tag offen ist; die Platzzahl bleibt dabei.
            $html .= $this->form(
                '/admin',
                $ziel + ['aktion' => 'sichere'],
                '<label>Sichere Plätze <input type="number" name="sichere" min="0" max="' . (int) $tag['plaetze'] . '" value="' . $sicher . '" required></label>'
                . self::knopf('Ändern', 'zweit')
            );
            $html .= $this->form('/admin', $ziel + ['aktion' => 'sperren'], self::knopf('Tag sperren und zählen'));
        } else {
            $vorbei = (string) ($tag['datum'] ?? '') !== '' && (string) $tag['datum'] < $this->jetzt->format('Y-m-d');
            $html .= $this->form(
                '/admin',
                $ziel + ['aktion' => 'oeffnen'],
                ($vorbei ? '<label class="haken"><input type="checkbox" name="sicher" value="1" required> <span>Ja, diesen vergangenen Tag wieder öffnen (die Zählung wird zurückgenommen)</span></label>' : '')
                . self::knopf('Tag wieder öffnen', 'zweit'),
                $vorbei ? 'stapel' : ''
            );
        }
        $html .= '</div>';
        if ($reduzieren !== null && $reduzieren['tag_id'] === $tagId) {
            $html .= $this->reduzierenWarnung($tag, $ziel, $reduzieren['plaetze']);
        }
        if ($sicherAendern !== null && $sicherAendern['tag_id'] === $tagId && $status === 'offen') {
            $html .= $this->sicherWarnung($tag, $ziel, $sicherAendern['plaetze']);
        }
        if ($status !== 'offen') {
            $html .= '<p class="leise">Eltern können nichts mehr ändern. Was du jetzt noch änderst (zum Beispiel „nicht erschienen“), wird beim Zählen sofort berücksichtigt.</p>'
                . '<p class="leise">„Tag wieder öffnen“ nimmt das Sperren oder Schließen zurück, samt Zählung. Der Tag bleibt dann offen, bis du ihn sperrst, spätestens bis '
                . e(nb_wann($nb->offenBisNachOeffnen($tag, $this->jetzt), $this->jetzt->format('Y-m-d'), false)) . '.</p>';
        } elseif ((string) ($tag['wieder_offen_am'] ?? '') !== '') {
            $html .= '<p class="leise">Dieser Tag ist wieder geöffnet. Er ist im Moment nicht gezählt und zählt neu, sobald du ihn sperrst oder er von selbst schließt.</p>';
        }

        $html .= $this->adminVergabe($tag, $ziel, $frei);

        $html .= $this->hilfe('knoepfe', [], 'zeile');
        $html .= '<table class="kinder"><thead><tr><th>Kind</th><th>Zähler</th><th>Stand</th><th>Ändern</th></tr></thead><tbody>';
        $reihenfolge = ['sicher' => 0, 'not' => 1, 'abgegeben' => 2, 'weggefallen' => 3, 'gestrichen' => 3, 'ohne' => 4, 'abwesend' => 5];
        $kinder = $u['kinder'];
        // Platz direkt weitergeben, wie bei den Eltern; nur solange der Tag offen ist.
        $zielOptionen = '';
        if ($status === 'offen') {
            foreach ($nb->weitergabeZiele($tag) as $anderes) {
                $zielOptionen .= '<option value="' . (int) $anderes['id'] . '">' . e(nb_kindname($anderes)) . ' (' . e((string) $anderes['gruppe']) . ')</option>';
            }
        }
        usort($kinder, static function (array $a, array $b) use ($reihenfolge): int {
            return ($reihenfolge[$a['stand']] ?? 9) <=> ($reihenfolge[$b['stand']] ?? 9);
        });
        foreach ($kinder as $kind) {
            $stand = (string) $kind['stand'];
            $k = $ziel + ['aktion' => 'schritt', 'kind_id' => (int) $kind['id']];
            $knoepfe = '';
            if ($stand === 'sicher' || $stand === 'not') {
                $knoepfe .= $this->form('/admin', $k + ['was' => 'abgabe'], self::knopf('Platz frei machen', 'klein zweit'), 'inline')
                    . $this->form('/admin', $k + ['was' => 'streichen'], self::knopf('Nicht erschienen', 'klein warn'), 'inline');
                if ($zielOptionen !== '') {
                    $knoepfe .= '<details class="weiter"><summary>Weitergeben</summary>'
                        . $this->form(
                            '/admin',
                            $ziel + ['aktion' => 'weitergeben', 'kind_id' => (int) $kind['id']],
                            '<label>an <select name="an_id" required><option value="">Kind wählen</option>' . $zielOptionen . '</select></label>'
                            . self::knopf('Weitergeben', 'klein'),
                            'reihe'
                        ) . '</details>';
                }
            } elseif ($frei > 0) {
                $knoepfe .= $this->form('/admin', $k + ['was' => 'notplatz'], self::knopf('Platz geben', 'klein'), 'inline');
            }
            $html .= '<tr><td>' . e((string) $kind['name']) . ' <span class="leise">' . e((string) $kind['gruppe']) . '</span></td>'
                . '<td class="zahl" data-label="Zähler">' . e(nb_zahl((float) $kind['zaehler'])) . '</td>'
                . '<td>' . self::marke($stand) . '</td><td class="knoepfe">' . $knoepfe . '</td></tr>';
        }
        $html .= '</tbody></table>';

        // „Morgen auch rot“: der nächste Werktag mit Bereich und Plätzen dieses Tages, solange er noch nicht rot ist.
        $morgen = Notbetreuung::naechsterWerktag((string) $tag['datum']);
        $heute = $this->jetzt->format('Y-m-d');
        if (($morgen > $heute || ($morgen === $heute && $this->jetzt->format('H:i') < $nb->schliesszeit())) && $nb->tag($morgen, (string) $tag['bereich']) === null
            && $nb->vergabeArt() !== 'sofort' && $nb->anmeldenBisVorschlag($this->jetzt, $morgen) >= $morgen . ' ' . $nb->schliesszeit()) {
            // Das Anmelden endete erst nach dem Schließen: hier gibt es kein Feld für eine frühere Uhrzeit.
            $html .= '<p class="leise">Soll auch ' . e(nb_datum_lang($morgen)) . ' rot sein, lös es bitte auf der <a href="/admin?seite=tag&amp;datum=' . e($morgen)
                . '">Seite dieses Tages</a> aus. Dort wählst du, bis wann sich die Eltern anmelden.</p>';
        } elseif (($morgen > $heute || ($morgen === $heute && $this->jetzt->format('H:i') < $nb->schliesszeit())) && $nb->tag($morgen, (string) $tag['bereich']) === null) {
            $id = 'morgen-' . (string) $tag['bereich'];
            $name = nb_bereich_name((string) $tag['bereich']);
            $html .= $this->form(
                '/admin',
                $ziel + ['aktion' => 'morgen_rot'],
                '<button type="button" class="knopf zweit" popovertarget="' . e($id) . '">Morgen auch rot</button>'
                . '<div class="bestaetigen" id="' . e($id) . '" popover role="dialog" aria-labelledby="' . e($id) . '-titel">'
                . '<h3 class="bestaetigen-titel" id="' . e($id) . '-titel">' . e($name) . ' auch am ' . e(nb_datum_lang($morgen)) . ' auslösen?</h3>'
                . '<p class="warnung">Alle Eltern sehen für diesen Tag Rot und die Liste für ' . e($name) . ', mit ' . nb_anzahl((int) $tag['plaetze'], 'Platz', 'Plätzen') . '. '
                . ($nb->sicherePlaetze((string) $tag['bereich']) === 0 ? 'Sichere Plätze gibt es dabei keine.' : 'Die sicheren Plätze werden sofort neu vergeben: wer ' . ((string) $tag['datum'] === $this->jetzt->format('Y-m-d') ? 'heute' : 'am ' . e(nb_datum_kurz((string) $tag['datum']))) . ' einen Platz hat, rückt dann etwas nach hinten.') . e($this->ntfyVorher($morgen, false)) . '</p>'
                . '<label>Tippe rot, um auszulösen <input type="text" name="bestaetigung" required pattern="\\s*[Rr][Oo][Tt]\\s*"'
                . ' title="Tippe rot" autocomplete="off" autocapitalize="off" spellcheck="false"></label>'
                . '<p class="knoepfe">' . self::knopf('Auslösen', 'warn')
                . '<button type="button" class="knopf zweit" popovertarget="' . e($id) . '" popovertargetaction="hide">Abbrechen</button></p>'
                . '</div>',
                'inline'
            );
        }

        // „Rot aufheben“: nur offen und nicht gezählt; auf Wunsch auch die späteren offenen Tage dieses Bereichs.
        if (Notbetreuung::aufhebbar($tag)) {
            $spaeter = $nb->spaetereAufhebbare($tag);
            $linkBleibt = static function (bool $abHier) use ($nb, $tag): string {
                return $nb->streckeBleibtNachAufheben($tag, $abHier) ? ' Der Link für die Eltern bleibt gleich.' : '';
            };
            // Ein Tausch mit einem Tag, der bleibt, wird dort aufgelöst (oder lässt sich nicht mehr auflösen).
            $heute = $this->jetzt->format('Y-m-d');
            $tauschSatz = static function (bool $abHier) use ($nb, $tag, $spaeter, $heute): string {
                $weg = [(int) $tag['id'] => true];
                foreach ($abHier ? $spaeter : [] as $t) {
                    $weg[(int) $t['id']] = true;
                }
                $geht = [];
                $nicht = [];
                $vorbei = [];
                foreach ($nb->tauscheAnTagen(array_keys($weg), $heute) as $tausch) {
                    $datum = (string) $tausch['tag']['datum'];
                    if ($tausch['vorbei']) {
                        $vorbei[$datum] = true;
                    } elseif ($tausch['geht']) {
                        $geht[$datum] = true;
                    } else {
                        $nicht[$datum] = true;
                    }
                }
                ksort($geht);
                ksort($nicht);
                ksort($vorbei);
                $satz = '';
                if (count($geht) > 0) {
                    $satz .= ' Ausnahme: ein Tausch mit ' . implode(', ', array_map([self::class, 'tagKurz'], array_keys($geht)))
                        . ' wird aufgelöst, dort bekommt das Kind den Platz zurück, das ihn vor dem Tausch hatte.';
                }
                if (count($nicht) > 0) {
                    $satz .= ' Ein Tausch mit ' . implode(', ', array_map([self::class, 'tagKurz'], array_keys($nicht))) . ' lässt sich nicht mehr auflösen, weil sich dort danach etwas geändert hat. Schau dir die Plätze dort bitte an.';
                }
                if (count($vorbei) > 0) {
                    $satz .= ' Ein Tausch mit ' . implode(', ', array_map([self::class, 'tagKurz'], array_keys($vorbei))) . ' bleibt dort bestehen, weil der Tag schon vorbei ist.';
                }
                return $satz;
            };
            // Kommentare eines Tages stehen bei allen Tagen der roten Strecke; ist der Tag danach nicht mehr rot, nur noch auf seiner Seite.
            $kommentarSatz = static function (bool $abHier) use ($nb, $tag, $spaeter): string {
                $weg = [(int) $tag['id'] => (string) $tag['datum']];
                foreach ($abHier ? $spaeter : [] as $t) {
                    $weg[(int) $t['id']] = (string) $t['datum'];
                }
                foreach (array_unique($weg) as $datum) {
                    if (count($nb->rotStrecke($datum)) < 2) {
                        continue;
                    }
                    $bleibtRot = false;
                    foreach ($nb->tageAm($datum) as $anderer) {
                        $bleibtRot = $bleibtRot || !isset($weg[(int) $anderer['id']]);
                    }
                    $eigene = array_filter($nb->kommentare($datum), static function (array $k) use ($datum): bool {
                        return (string) $k['datum'] === $datum;
                    });
                    if (!$bleibtRot && count($eigene) > 0) {
                        return $abHier
                            ? ' Kommentare dieser Tage stehen danach nur noch auf der Seite ihres Tages, nicht mehr bei den anderen roten Tagen.'
                            : ' Die Kommentare dieses Tages stehen danach nur noch auf seiner eigenen Seite, nicht mehr bei den anderen roten Tagen.';
                    }
                }
                return '';
            };
            $html .= '<details><summary>Rot aufheben</summary>'
                . $this->form(
                    '/admin',
                    $ziel + ['aktion' => 'tag_loeschen'],
                    '<label class="haken"><input type="checkbox" name="sicher" value="1" required> Rot für diesen Tag aufheben: Liste und Verlauf dieses Bereichs für diesen Tag werden entfernt, die anderen Tage bleiben, wie sie sind.' . e($tauschSatz(false)) . e($kommentarSatz(false)) . $linkBleibt(false) . '</label>'
                    . self::knopf('Rot aufheben', 'warn'),
                    'stapel'
                );
            if (count($spaeter) > 0) {
                $html .= $this->form(
                    '/admin',
                    $ziel + ['aktion' => 'rot_aufheben_ab'],
                    '<label class="haken"><input type="checkbox" name="sicher" value="1" required> Rot ab diesem Tag aufheben, auch für '
                    . e(implode(', ', array_map(static function (array $t): string {
                        return nb_datum_kurz((string) $t['datum']);
                    }, $spaeter)))
                    . '. Gesperrte und geschlossene Tage bleiben.' . e($tauschSatz(true)) . e($kommentarSatz(true)) . $linkBleibt(true) . '</label>'
                    . self::knopf('Rot aufheben ab diesem Tag', 'warn'),
                    'stapel'
                );
            }
            $html .= $this->nachAufheben($tag, $spaeter) . '</details>';
        }
        return $html;
    }

    /**
     * Was die Eltern nach „Rot aufheben“ sehen: Grün oder Gelb, außer an Tagen, an denen der andere
     * Bereich noch rot ist. Leer an einem vergangenen Tag (den sehen die Eltern nicht mehr).
     *
     * @param array<int,array<string,mixed>> $spaeter spaetereAufhebbare()
     */
    private function nachAufheben(array $tag, array $spaeter): string
    {
        if ((string) $tag['datum'] < $this->jetzt->format('Y-m-d')) {
            return '';
        }
        $anderer = '';
        $bleibt = [];
        foreach (array_merge([$tag], $spaeter) as $t) {
            foreach ($this->nb->tageAm((string) $t['datum']) as $bereich => $u) {
                if ($bereich !== (string) $tag['bereich']) {
                    $anderer = nb_bereich_name($bereich);
                    $bleibt[] = (string) $t['datum'];
                }
            }
        }
        if (count($bleibt) > count($spaeter)) {
            return '<p class="leise">Die Eltern sehen danach weiter Rot, weil ' . e($anderer) . ' noch rot ist.</p>';
        }
        return '<p class="leise">Danach sehen die Eltern für ' . (count($spaeter) > 0 ? 'diese Tage' : 'diesen Tag') . ' wieder Grün (oder Gelb, wenn es eingeschaltet ist).'
            . ($bleibt !== [] ? ' Weiter Rot, weil ' . e($anderer) . ' noch rot ist: ' . e(implode(', ', array_map('nb_datum_kurz', $bleibt))) . '.' : '') . '</p>';
    }

    /**
     * Die Warnung vor dem Reduzieren unter die belegten Plätze: welche Kinder
     * ihren Platz verlieren (sichere eigens), „Trotzdem reduzieren“ und
     * „Abbrechen“. Die Bestätigung schickt die gezeigte Lage mit; hat sie sich
     * bis zum Klick geändert, reduziert die App nicht und zeigt die Warnung neu.
     *
     * @param array<string,string|int> $ziel versteckte Felder (Seite, Datum, Tag)
     */
    private function reduzierenWarnung(array $tag, array $ziel, int $plaetze): string
    {
        $plan = $this->nb->reduzierPlan((int) $tag['id'], $plaetze);
        if ($plan['weichen'] === []) {
            return '<p class="leise">Bei ' . $plaetze . ($plaetze === 1 ? ' Platz' : ' Plätzen') . ' muss inzwischen kein Kind mehr weichen. '
                . 'Ändere die Zahl bitte noch einmal.</p>';
        }
        $namen = static function (array $plaetze): string {
            return implode(', ', array_map(static function (array $p): string {
                return nb_kindname($p) . ' (' . (string) $p['gruppe'] . ')';
            }, $plaetze));
        };
        $sichere = array_values(array_filter($plan['weichen'], static function (array $p): bool {
            return (string) $p['art'] === 'sicher';
        }));
        $id = 'reduzieren-' . (string) $tag['bereich'];
        $html = '<div class="bestaetigen reduzieren" id="' . e($id) . '" role="alert" aria-labelledby="' . e($id) . '-titel">'
            . '<h3 class="bestaetigen-titel" id="' . e($id) . '-titel">' . ($this->nb->frei($tag) > 0 ? 'Achtung: Es sind mehr Plätze belegt.' : 'Achtung: Alle Plätze sind bereits belegt.') . '</h3>'
            . '<p class="warnung">Bei ' . $plaetze . ($plaetze === 1 ? ' Platz' : ' Plätzen') . ' ' . (count($plan['weichen']) === 1 ? 'verliert dieses Kind seinen Platz: ' : 'verlieren diese Kinder ihren Platz: ')
            . e($namen($plan['weichen'])) . '.</p>';
        if (count($sichere) > 0) {
            $html .= '<p class="warnung">Davon mit sicherem Platz: ' . e($namen($sichere)) . '.</p>';
        }
        $html .= '<p>Zuerst weichen die Notplätze, zur Not auch sichere Plätze, jeweils der zuletzt vergebene zuerst. '
            . 'Die Eltern sehen bei „Mein Kind“, dass du den Platz streichen musstest, weil Personal fehlt. ' . (count($plan['weichen']) === 1 ? 'Für dieses Kind' : 'Für diese Kinder') . ' zählt der Tag nicht. '
            . 'Im Verlauf kannst du das Reduzieren als Ganzes zurücknehmen.</p>'
            . $this->form(
                '/admin',
                $ziel + ['aktion' => 'plaetze', 'plaetze' => $plaetze, 'lage' => $plan['lage']],
                '<p class="knoepfe">' . self::knopf('Trotzdem reduzieren', 'warn')
                . '<a class="knopf zweit" href="/admin?seite=tag&amp;datum=' . e((string) $tag['datum']) . '">Abbrechen</a></p>',
                'stapel'
            );
        return $html . '</div>';
    }

    /**
     * Die Warnung vor dem Ändern der Zahl der sicheren Plätze am Tag: bei
     * welchen Kindern die Art des Platzes wechselt, „Trotzdem ändern“ und
     * „Abbrechen“. Die Bestätigung schickt die gezeigte Lage mit; hat sie sich
     * bis zum Klick geändert, ändert die App nichts und zeigt die Warnung neu.
     *
     * @param array<string,string|int> $ziel versteckte Felder (Seite, Datum, Tag)
     */
    private function sicherWarnung(array $tag, array $ziel, int $sicher): string
    {
        if ($sicher > (int) $tag['plaetze']) {
            return '';
        }
        $plan = $this->nb->sicherPlan((int) $tag['id'], $sicher);
        if ($plan['aendern'] === []) {
            return '<p class="leise">Bei ' . nb_anzahl($sicher, 'sicheren Platz', 'sicheren Plätzen') . ' wechselt inzwischen bei keinem Kind die Art des Platzes. '
                . 'Ändere die Zahl bitte noch einmal.</p>';
        }
        $namen = implode(', ', array_map(static function (array $p): string {
            return nb_kindname($p) . ' (' . (string) $p['gruppe'] . ')';
        }, $plan['aendern']));
        $id = 'sicher-' . (string) $tag['bereich'];
        $weniger = $plan['neu'] === 'not';
        $html = '<div class="bestaetigen sicher-aendern" id="' . e($id) . '" role="alert" aria-labelledby="' . e($id) . '-titel">'
            . '<h3 class="bestaetigen-titel" id="' . e($id) . '-titel">Achtung: ' . (count($plan['aendern']) === 1 ? 'Bei diesem Kind' : 'Bei diesen Kindern') . ' wechselt die Art des Platzes.</h3>'
            . '<p class="warnung">Bei ' . nb_anzahl($sicher, 'sicheren Platz', 'sicheren Plätzen') . ' '
            . (count($plan['aendern']) === 1 ? 'hat dieses Kind ' : 'haben diese Kinder ')
            . ($weniger ? 'statt des sicheren Platzes einen Notplatz: ' : 'statt des Notplatzes einen sicheren Platz: ')
            . e($namen) . '.</p>'
            . '<p>Alle behalten ihren Platz, die Platzzahl bleibt. '
            . ($weniger ? 'Zuerst wird der zuletzt vergebene sichere Platz ein Notplatz. ' : 'Zuerst wird der früheste Notplatz sicher. ')
            . 'Im Verlauf kannst du das als Ganzes zurücknehmen.</p>'
            . $this->form(
                '/admin',
                $ziel + ['aktion' => 'sichere', 'sichere' => $sicher, 'lage' => $plan['lage']],
                '<p class="knoepfe">' . self::knopf('Trotzdem ändern', 'warn')
                . '<a class="knopf zweit" href="/admin?seite=tag&amp;datum=' . e((string) $tag['datum']) . '">Abbrechen</a></p>',
                'stapel'
            );
        return $html . '</div>';
    }

    /**
     * Seite „Tag“ der Leitung: wie die freien Plätze an diesem Tag
     * vergeben werden, bis wann angemeldet wird, wer angemeldet ist, „Jetzt
     * vergeben“; nach der Vergabe, wie vergeben wurde. Die Leitung sieht alle
     * Namen, auch wenn sie auf der Eltern-Seite versteckt sind.
     */
    private function adminVergabe(array $tag, array $ziel, int $frei): string
    {
        $nb = $this->nb;
        $art = $nb->artVon($tag);
        $offen = (string) $tag['status'] === 'offen';
        if ($art === 'sofort') {
            return $offen ? '<p class="leise">Freie Plätze: <strong>Sofort</strong>, wer zuerst kommt, bekommt sie.</p>' : '';
        }
        $heute = $this->jetzt->format('Y-m-d');
        $html = '<p class="leise">Freie Plätze: <strong>' . e(self::artName($art)) . '</strong>.</p>';
        if (!$nb->anmeldenLaeuft($tag)) {
            return $html . '<p class="leise">Die freien Plätze wurden ' . e($this->wannVergeben($tag)) . ' vergeben: '
                . e(self::wieText($nb->vergabeWie($tag))) . ($nb->vergabeWie($tag) === 'keine' ? '' : ' Wer angemeldet war und in welcher Reihenfolge, steht unten im Verlauf.')
                . ($offen ? ' Was jetzt frei wird, bekommt, wer zuerst kommt.' : '') . '</p>';
        }
        $namen = [];
        foreach ($nb->angemeldetDabei($tag) as $a) {
            $namen[] = e(nb_kindname($a)) . ' <span class="leise">(' . e((string) $a['gruppe']) . ')</span>';
        }
        $html .= '<p class="frei"><strong>Anmelden bis ' . e(nb_wann($this->nb->anmeldenEnde($tag), $heute, false)) . '</strong> · '
            . (count($namen) === 1 ? '1 Anmeldung' : count($namen) . ' Anmeldungen') . ' für '
            . ($frei === 1 ? '1 freien Platz' : $frei . ' freie Plätze') . '.</p>'
            . '<p>Angemeldet: ' . (count($namen) === 0 ? '<span class="leise">noch niemand</span>' : implode(', ', $namen)) . '</p>'
            . $this->form('/admin', $ziel + ['aktion' => 'jetzt_vergeben'], self::knopf('Jetzt vergeben', 'zweit'))
            . '<p class="leise">Ohne Klick wird um diese Uhrzeit von selbst vergeben, beim nächsten Aufruf einer Seite. '
            . 'Bis dahin nehmen Eltern keinen freien Platz sofort. „Platz geben“ geht für dich auch jetzt; der Platz fehlt dann bei der Vergabe.</p>';
        return $html;
    }

    private static function wieText(string $wie): string
    {
        if ($wie === 'keine') {
            return 'Bei der Vergabe war kein angemeldetes Kind dabei.';
        }
        if ($wie === 'los') {
            return 'Es gab mehr Anmeldungen als freie Plätze, das Los hat entschieden.';
        }
        if ($wie === 'reihe') {
            return 'Es gab mehr Anmeldungen als freie Plätze. Vorn war, wer bisher am seltensten einen Platz hatte, '
                . 'dann wer am längsten keinen hatte; bei vollem Gleichstand entscheidet das Los.';
        }
        return 'Alle Angemeldeten haben einen Platz bekommen.';
    }

    /**
     * Im Verlauf der Leitung: je Bereich, wer angemeldet war, wie
     * vergeben wurde und in welcher Reihenfolge (mit Zähler und letztem Platz
     * zur Zeit der Vergabe).
     *
     * @param array<int,array<string,mixed>> $tage
     */
    private function vergabeVerlauf(array $tage): string
    {
        $nb = $this->nb;
        $heute = $this->jetzt->format('Y-m-d');
        $html = '';
        foreach ($tage as $tag) {
            $art = $nb->artVon($tag);
            if ($art === 'sofort') {
                continue;
            }
            $anmeldungen = $nb->anmeldungen((int) $tag['id']);
            $html .= '<h3>Vergabe der freien Plätze · ' . e(nb_bereich_name((string) $tag['bereich'])) . '</h3>'
                . '<p class="leise">' . e(self::artName($art)) . ' · Anmelden bis ' . e(nb_wann((string) ($tag['vergeben_am'] ?? '') === '' ? $this->nb->anmeldenEnde($tag) : (string) $tag['anmelden_bis'], $heute, false));
            $vergeben = (string) ($tag['vergeben_am'] ?? '');
            if ($vergeben === '') {
                $html .= ' · noch nicht vergeben</p>';
            } else {
                $html .= ' · vergeben ' . e(nb_wann($vergeben, $heute))
                    . (substr($vergeben, 0, 16) < substr((string) $tag['anmelden_bis'], 0, 16) ? ' (vorzeitig)' : '') . '</p>'
                    . '<p>' . e(self::wieText($nb->vergabeWie($tag))) . '</p>';
            }
            if (count($anmeldungen) === 0) {
                $html .= $vergeben === '' ? '<p class="leise">Niemand hat sich angemeldet.</p>' : '';
                continue;
            }
            $gereiht = [];
            $andere = [];
            foreach ($anmeldungen as $a) {
                if ($a['rang'] !== null) {
                    $gereiht[(int) $a['rang']] = $a;
                } else {
                    $andere[] = $a;
                }
            }
            ksort($gereiht);
            if (count($gereiht) > 0) {
                $html .= '<ol class="reihenfolge">';
                foreach ($gereiht as $a) {
                    $html .= '<li><strong>' . e(nb_kindname($a)) . '</strong> (' . e((string) $a['gruppe']) . ') '
                        . '<span class="leise">· Zähler ' . e(nb_zahl((float) $a['zaehler_damals']))
                        . ' · zuletzt ' . e($a['letzter_damals'] !== null ? nb_datum_kurz((string) $a['letzter_damals']) : 'noch nie')
                        . ' · angemeldet ' . e(nb_schrittzeit((string) $a['zeit'], (string) $tag['datum'])) . '</span>'
                        . $this->ipText($a['ip'] ?? null) . ' · '
                        . ((string) $a['status'] === 'platz' ? 'Platz bekommen' : 'leer ausgegangen') . '</li>';
                }
                $html .= '</ol>';
            }
            if (count($andere) > 0) {
                $texte = [
                    'angemeldet' => 'angemeldet',
                    'zurueck' => 'Anmeldung zurückgenommen',
                    'erledigt' => 'hat vorher anders einen Platz bekommen',
                    'entfallen' => 'bei der Vergabe abwesend oder nicht mehr auf der Liste',
                ];
                $html .= '<ul class="verlauf">';
                foreach ($andere as $a) {
                    $html .= '<li><span class="zeit">' . e(nb_schrittzeit((string) $a['zeit'], (string) $tag['datum'])) . '</span> <span class="was"><strong>'
                        . e(nb_kindname($a)) . '</strong> (' . e((string) $a['gruppe']) . '): '
                        . e($texte[(string) $a['status']] ?? (string) $a['status'])
                        . ($a['geaendert'] !== null && (string) $a['status'] !== 'angemeldet' ? ' <span class="leise">(' . e(nb_schrittzeit((string) $a['geaendert'], (string) $tag['datum'])) . ')</span>' : '')
                        . '</span>' . $this->ipText($a['ip'] ?? null)
                        . ((string) $a['status'] === 'zurueck' && ($a['zurueck_ip'] ?? null) !== null
                            ? ' <span class="leise">· zurückgenommen</span>' . $this->ipText($a['zurueck_ip']) : '')
                        . '</li>';
                }
                $html .= '</ul>';
            }
        }
        return $html;
    }

    private function gruppenWahl(array $gruppen, int $gewaehlt = 0): string
    {
        $html = '<select name="gruppe_id" required>';
        foreach ($gruppen as $g) {
            $html .= '<option value="' . (int) $g['id'] . '"' . ((int) $g['id'] === $gewaehlt ? ' selected' : '') . '>'
                . e((string) $g['name']) . ' (' . e(nb_bereich_name((string) $g['bereich'])) . ')</option>';
        }
        return $html . '</select>';
    }

    /** Die zwei Sätze für die Eltern auf dem Aushang. */
    public const AUSHANG_SAETZE = [
        'Scanne den Code mit deinem Handy, dann siehst du, ob heute oder an den nächsten Tagen Notbetreuung ist.',
        'Den Link zum Anmelden deines Kindes bekommst du von der Kita-Leitung.',
    ];

    /**
     * Der Aushang zum Ausdrucken (nur für die angemeldete Leitung, Web::adminAushang):
     * ein Blatt für A4 mit dem Namen der Kita (kita.txt), dem QR-Code der
     * Hauptadresse (Qr, selbst gerechnet), der Adresse als Text und zwei Sätzen
     * für die Eltern. Darüber, nicht mit gedruckt, der Weg zurück und wie man druckt.
     * $adresse: die Hauptadresse; leer, wenn die Anfrage keine brauchbare hatte.
     */
    public function adminAushang(string $adresse): string
    {
        $kita = nb_kita();
        $steuerung = '<section class="karte nicht-drucken"><p><a href="/admin?seite=einstellungen">Zurück zu den Einstellungen</a></p>'
            . '<p>Druck dieses Blatt auf A4 über die Druckfunktion deines Geräts (am Rechner Strg+P oder ⌘+P). '
            . 'Nur der Teil unten kommt aufs Papier.</p>'
            . ($this->nb->elternPasswortAn()
                ? '<p class="hinweis-fehlt">Das Eltern-Passwort ist eingeschaltet. Dann zeigt die Adresse auf einem neuen Handy nur den Satz, '
                    . 'dass die Seite den Link braucht, und keine Ampel.</p>'
                : '')
            . '</section>';
        if ($adresse === '') {
            return self::rahmen('Aushang · ' . self::$titel, $steuerung . '<section class="karte"><p>Die Adresse der App ließ sich aus dieser Anfrage nicht lesen. '
                . 'Öffne die Seite bitte über die normale Adresse der App.</p></section>', 'leitung aushang');
        }
        $blatt = '<article class="aushang-blatt">'
            . '<p class="aushang-kita">' . e($kita['name']) . '</p>'
            . '<h1>' . e(self::$titel) . '</h1>'
            . Qr::svg($adresse, 'QR-Code: ' . $adresse)
            . '<p class="aushang-adresse">' . e($adresse) . '</p>';
        foreach (self::AUSHANG_SAETZE as $satz) {
            $blatt .= '<p class="aushang-satz">' . e($satz) . '</p>';
        }
        $blatt .= '</article>';
        return self::rahmen('Aushang · ' . self::$titel, $steuerung . $blatt, 'leitung aushang');
    }

    public function adminKinder(?array $meldung): string
    {
        $nb = $this->nb;
        $felder = ['seite' => 'kinder'];
        $gruppen = $nb->gruppen();
        $kinder = $nb->kinder(null, false);

        // Gruppen
        $inhalt = '<section class="karte">' . $this->hilfe('gruppen') . '<h2>Gruppen</h2>';
        if (count($gruppen) === 0) {
            $inhalt .= '<p class="leise">Noch keine Gruppen. Mit dem Import unten entstehen sie von selbst.</p>';
        }
        foreach ($gruppen as $g) {
            $inhalt .= '<details class="zeile"><summary>' . e((string) $g['name']) . ' <span class="leise">'
                . e(nb_bereich_name((string) $g['bereich'])) . ' · ' . nb_anzahl((int) $g['anzahl'], 'Kind', 'Kinder')
                . ((int) $g['ausgetragen'] > 0 ? ' und ' . (int) $g['ausgetragen'] . ' ausgetragen' : '') . ' · Durchschnitt Zähler '
                . e(nb_zahl($nb->durchschnitt((string) $g['bereich']))) . ' (' . e(nb_bereich_name((string) $g['bereich'])) . ')</span></summary>'
                . $this->form(
                    '/admin',
                    $felder + ['aktion' => 'gruppe_aendern', 'id' => (int) $g['id']],
                    '<label>Name <input type="text" name="name" value="' . e((string) $g['name']) . '" maxlength="40" required></label>'
                    . '<label>Platz in der Liste <input type="number" name="position" value="' . (int) $g['position'] . '" min="0" max="99" required></label>'
                    . self::knopf('Speichern', 'zweit')
                )
                . ((int) $g['anzahl'] + (int) $g['ausgetragen'] === 0
                    ? $this->form('/admin', $felder + ['aktion' => 'gruppe_loeschen', 'id' => (int) $g['id']], self::knopf('Leere Gruppe löschen', 'klein warn'))
                    : '')
                . '</details>';
        }
        $inhalt .= '<h3>Neue Gruppe</h3>' . $this->form(
            '/admin',
            $felder + ['aktion' => 'gruppe_neu'],
            '<label>Name <input type="text" name="name" maxlength="40" required></label>'
            . '<label>Bereich <select name="bereich"><option value="U3">U3</option><option value="UE3">Ü3</option></select></label>'
            . self::knopf('Anlegen', 'zweit')
        ) . '</section>';

        // Kinder
        $inhalt .= '<section class="karte">' . $this->hilfe('kinder') . '<h2>Kinder</h2>';
        $aktive = array_values(array_filter($kinder, static function (array $k): bool {
            return (int) $k['aktiv'] === 1;
        }));
        $ausgetragen = array_values(array_filter($kinder, static function (array $k): bool {
            return (int) $k['aktiv'] !== 1;
        }));
        if (count($aktive) === 0) {
            $inhalt .= '<p class="leise">Noch keine Kinder.</p>';
        }
        $gruppe = null;
        foreach ($aktive as $kind) {
            if ($gruppe !== (int) $kind['gruppe_id']) {
                $inhalt .= ($gruppe === null ? '<div class="gruppen-spalten">' : '</div>') . '<div class="gruppe-spalte">'; // Spalten auf breiten Bildschirmen
                $gruppe = (int) $kind['gruppe_id'];
                $inhalt .= '<h3>' . e((string) $kind['gruppe']) . ' <span class="leise">' . e(nb_bereich_name((string) $kind['bereich'])) . '</span></h3>';
            }
            $inhalt .= $this->kindZeile($kind, $gruppen, $felder);
        }
        $inhalt .= $gruppe !== null ? '</div></div>' : '';
        if (count($ausgetragen) > 0) {
            $inhalt .= '<h3>Ausgetragen</h3>';
            foreach ($ausgetragen as $kind) {
                $inhalt .= $this->kindZeile($kind, $gruppen, $felder);
            }
            // Ausgetragene bleiben gespeichert, bis die Leitung sie löscht: ein Knopf für alle.
            $zahl = count($ausgetragen);
            $inhalt .= '<p class="leise">' . ($zahl === 1 ? '1 ausgetragenes Kind ist' : $zahl . ' ausgetragene Kinder sind')
                . ' noch gespeichert, mit Zähler und allen Plätzen und Schritten. ' . ($zahl === 1 ? 'Kommt es nicht wieder, lösch es ganz.' : 'Kommen sie nicht wieder, lösch sie ganz.') . '</p>'
                . $this->form(
                    '/admin',
                    $felder + ['aktion' => 'ausgetragene_loeschen'],
                    '<label class="haken"><input type="checkbox" name="sicher" value="1" required> '
                    . ($zahl === 1 ? 'Das ausgetragene Kind' : 'Alle ' . $zahl . ' ausgetragenen Kinder')
                    . ' ganz löschen. Das lässt sich nicht zurückholen.</label>'
                    . self::knopf($zahl === 1 ? 'Ausgetragenes Kind löschen' : 'Alle ausgetragenen löschen', 'warn'),
                    'stapel'
                );
        }
        if (count($gruppen) > 0) {
            $inhalt .= '<h3>Neues Kind</h3>' . $this->form(
                '/admin',
                $felder + ['aktion' => 'kind_neu'],
                '<label>Vorname <input type="text" name="vorname" maxlength="40" required></label>'
                . '<label>Zusatz <input type="text" name="zusatz" maxlength="20" placeholder="nur bei gleichem Vornamen"></label>'
                . '<label>Gruppe ' . $this->gruppenWahl($gruppen) . '</label>'
                . self::knopf('Aufnehmen'),
                'stapel'
            ) . '<p class="leise">Ein neues Kind startet mit dem Durchschnitt der Zähler seines Bereichs, nicht bei null.</p>';
        }
        $inhalt .= '</section>';

        // Import
        $inhalt .= '<section class="karte">' . $this->hilfe('import') . '<details><summary>Kinderliste importieren</summary>'
            . '<p>Füge die Liste hier ein. Eine Überschrift je Gruppe mit dem Bereich in Klammern, darunter ein Kind je Zeile. '
            . 'Bei gleichem Vornamen kommt hinter ein Semikolon ein Zusatz.</p>'
            . '<pre class="beispiel">## Eulen (U3)' . "\n" . '- Anna' . "\n" . '- Emma; K.' . "\n" . '- Emma; T.' . "\n\n" . '## Füchse (Ü3)' . "\n" . '- Emil</pre>'
            . '<p class="leise">Auch möglich, eine Zeile je Kind: <code>Bereich; Gruppe; Vorname; Zusatz</code> '
            . '(ab „Zusatz“ freiwillig). Kinder, die es schon gibt, bleiben unverändert. '
            . 'Jedes neue Kind startet mit dem Durchschnitt der Zähler seines Bereichs.</p>'
            . $this->form(
                '/admin',
                $felder + ['aktion' => 'import'],
                '<label>Liste <textarea name="liste" rows="10" required spellcheck="false"></textarea></label>' . self::knopf('Importieren'),
                'stapel'
            ) . '</details></section>';

        return $this->adminRahmen('kinder', $inhalt, $meldung);
    }

    private function kindZeile(array $kind, array $gruppen, array $felder): string
    {
        $aktiv = (int) $kind['aktiv'] === 1;
        return '<details class="zeile"><summary>' . e(nb_kindname($kind)) . ' <span class="leise">Zähler ' . e(nb_zahl((float) $kind['zaehler']))
            . ($kind['letzter_platz'] !== null ? ' · zuletzt ' . e(nb_datum_kurz((string) $kind['letzter_platz'])) : '')
            . '</span></summary>'
            . $this->form(
                '/admin',
                $felder + ['aktion' => 'kind_aendern', 'id' => (int) $kind['id']],
                '<label>Vorname <input type="text" name="vorname" value="' . e((string) $kind['vorname']) . '" maxlength="40" required></label>'
                . '<label>Zusatz <input type="text" name="zusatz" value="' . e((string) $kind['zusatz']) . '" maxlength="20"></label>'
                . '<label>Gruppe ' . $this->gruppenWahl($gruppen, (int) $kind['gruppe_id']) . '</label>'
                // Nur zu sehen, nicht zu ändern: den Zähler führt die App allein.
                . '<p>Zähler: ' . e(nb_zahl((float) $kind['zaehler'])) . ' <span class="leise">(führt die App allein)</span></p>'
                . '<label>Auf der Liste <select name="aktiv"><option value="1"' . ($aktiv ? ' selected' : '') . '>ja</option>'
                . '<option value="0"' . ($aktiv ? '' : ' selected') . '>nein (ausgetragen)</option></select></label>'
                . self::knopf('Speichern', 'zweit'),
                'stapel'
            )
            . '<p class="leise">Wechselt ein Kind den Bereich (U3 nach Ü3), startet es dort mit dem Durchschnitt des neuen Bereichs.</p>'
            // Nur bei einem Kind, das schon von der Liste genommen ist.
            . ($aktiv ? '' : $this->form(
                '/admin',
                $felder + ['aktion' => 'kind_loeschen', 'id' => (int) $kind['id']],
                '<label class="haken"><input type="checkbox" name="sicher" value="1" required> ' . e(nb_kindname($kind))
                . ' ganz löschen: der Vorname, der Zähler, die Abwesenheiten und alle Plätze und Schritte bei den Tagen sind dann weg. '
                . 'Das lässt sich nicht zurückholen.</label>'
                . self::knopf('Ganz löschen', 'warn'),
                'stapel'
            ))
            . '</details>';
    }

    /** Die Tabelle: eine Zeile je Kind, eine Spalte je Werktag der gewählten Monate. */
    private function kalenderRaster(string $heute, array $kinder): string
    {
        $nb = $this->nb;
        $tage = nb_werktage($heute, $nb->kalenderMonate());
        if (count($tage) === 0 || count($kinder) === 0) {
            return '';
        }
        $ende = $tage[count($tage) - 1];
        $raster = $nb->abwesenheitenRaster($heute, $ende);
        $ausgeloest = $nb->ausgeloesteTage($heute, $ende);
        $monate = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August',
            'September', 'Oktober', 'November', 'Dezember'];
        $kurz = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr'];

        // Kopf: eine Zeile mit den Monaten, eine mit Wochentag und Tag.
        $jeMonat = [];
        foreach ($tage as $tag) {
            $jeMonat[substr($tag, 0, 7)] = ($jeMonat[substr($tag, 0, 7)] ?? 0) + 1;
        }
        $kopf1 = '<tr><th class="name" rowspan="2" scope="col">Kind</th>';
        foreach ($jeMonat as $monat => $anzahl) {
            $kopf1 .= '<th class="monat" colspan="' . $anzahl . '" scope="colgroup">'
                . e($monate[(int) substr($monat, 5, 2)] . ' ' . substr($monat, 0, 4)) . '</th>';
        }
        $kopf1 .= '</tr>';
        $kopf2 = '<tr>';
        $klassen = [];
        foreach ($tage as $i => $tag) {
            $wochentag = (int) date('N', (int) strtotime($tag . ' 12:00:00 UTC'));
            $klasse = [];
            if ($wochentag === 1 || $i === 0) {
                $klasse[] = 'woche';
            }
            if ($tag === $heute) {
                $klasse[] = 'heute';
            }
            $da = isset($ausgeloest[$tag]);
            if ($da) {
                $klasse[] = 'ausgeloest';
            }
            $klassen[$tag] = implode(' ', $klasse);
            $abholen = $da && $ausgeloest[$tag] !== [] ? ' · ' . implode(' · ', $ausgeloest[$tag]) : '';
            $kopf2 .= '<th scope="col"' . ($klassen[$tag] !== '' ? ' class="' . e($klassen[$tag]) . '"' : '')
                . ' title="' . e(nb_datum_lang($tag) . ($da ? ' · Notbetreuung ist schon ausgelöst' . $abholen : '')) . '">'
                . $kurz[$wochentag] . '<br>' . (int) substr($tag, 8, 2) . ($da ? '<span class="schon" aria-hidden="true">▲</span>' : '')
                . '</th>';
        }
        $kopf2 .= '</tr>';

        $zeilen = '';
        $gruppe = null;
        foreach ($kinder as $kind) {
            if ($gruppe !== (int) $kind['gruppe_id']) {
                $gruppe = (int) $kind['gruppe_id'];
                $zeilen .= '<tr class="gruppe"><th class="name" scope="rowgroup">' . e((string) $kind['gruppe'])
                    . ' <span class="leise">' . e(nb_bereich_name((string) $kind['bereich'])) . '</span></th>'
                    . '<td colspan="' . count($tage) . '"></td></tr>';
            }
            $id = (int) $kind['id'];
            $zeilen .= '<tr data-kind="' . $id . '"><th class="name" scope="row">' . e(nb_kindname($kind)) . '</th>';
            foreach ($tage as $tag) {
                $art = $raster[$id][$tag] ?? '';
                $klasse = trim($klassen[$tag] . ' ' . $art);
                // Heute nur feste Wörter und Daten; e() trotzdem, falls einmal etwas anderes hineinkommt.
                $zeilen .= '<td data-d="' . e($tag) . '"' . ($klasse !== '' ? ' class="' . e($klasse) . '"' : '') . '>'
                    . ($art !== '' ? '<span class="nur-lesen">' . e($art) . '</span>' : '') . '</td>';
            }
            $zeilen .= '</tr>';
        }

        // Unter der Tabelle die Abholzeiten der roten Tage, die eine haben (der Kopf hat dafür keinen Platz).
        $abholen = '';
        foreach ($ausgeloest as $tag => $abholZeilen) {
            if ($abholZeilen !== []) {
                $abholen .= '<li>' . e(nb_datum_kurz($tag) . ': ' . implode(' · ', $abholZeilen)) . '</li>';
            }
        }
        return '<div class="raster-rahmen" tabindex="0" role="region" aria-label="Kalender der Abwesenheiten">'
            . '<table class="raster" data-schutz="' . e($this->schutz) . '">'
            . '<thead>' . $kopf1 . $kopf2 . '</thead><tbody>' . $zeilen . '</tbody></table></div>'
            . ($abholen !== '' ? '<p class="leise abholzeiten">▲ Abholzeiten an roten Tagen:</p><ul class="leise abholzeiten">' . $abholen . '</ul>' : '');
    }

    public function adminKalender(string $heute, ?array $meldung): string
    {
        $nb = $this->nb;
        $felder = ['seite' => 'kalender'];
        $kinder = $nb->kinder();

        $inhalt = '<section class="karte kalender">' . $this->hilfe('abwesend') . '<h2>Abwesend</h2>';
        // Wie viele Monate die Tabelle zeigt: ein normales Formular, geht auch ohne JavaScript.
        $gewaehlt = $nb->kalenderMonate();
        $monate = '<select name="monate">';
        foreach (Notbetreuung::KALENDER_MONATE as $zahl) {
            $monate .= '<option value="' . $zahl . '"' . ($zahl === $gewaehlt ? ' selected' : '') . '>' . $zahl . '</option>';
        }
        $monate .= '</select>';
        $inhalt .= $this->form(
            '/admin',
            $felder + ['aktion' => 'kalender_monate'],
            '<label>Monate voraus ' . $monate . '</label>' . self::knopf('Anzeigen', 'klein')
        );
        if (count($kinder) === 0) {
            $inhalt .= '<p class="leise">Es gibt noch keine Kinder.</p>';
        } else {
            $inhalt .= '<p class="leise nur-js">Ein Klick auf einen leeren Tag setzt den Punkt, ein Klick auf einen Punkt nimmt ihn wieder weg. Du kannst auch mit gedrückter Maustaste über mehrere Tage ziehen: Beginnst du auf einem leeren Tag, werden alle markiert, beginnst du auf einem Punkt, werden alle entfernt. Gespeichert wird sofort.</p>'
                . '<p class="leise ohne-js">Die Tabelle zeigt, was eingetragen ist. Zum Ändern nutze bitte das Formular darunter (damit du die Tabelle anklicken kannst, muss JavaScript erlaubt sein).</p>'
                . '<p class="meldung fehler" id="raster-meldung" role="alert" hidden></p>'
                . $this->kalenderRaster($heute, $kinder)
                . '<p class="leise"><span class="punkt abwesend" aria-hidden="true"></span> abwesend · '
                . '▲ Notbetreuung ist für den Tag schon ausgelöst: ein neuer Punkt ändert die vergebenen Plätze nicht von selbst.</p>'
                . '<p class="leise">Abwesende Kinder werden beim Auslösen übersprungen und behalten ihren Anspruch; der Zähler ändert sich nicht. Die Tabelle sieht nur die Leitung; ist ein Tag rot, steht bei „Mein Kind“ der Eltern „abwesend“.</p>';
        }
        $inhalt .= '</section>';

        if (count($kinder) > 0) {
            $wahl = '<select name="kind_id" required>';
            foreach ($kinder as $kind) {
                $wahl .= '<option value="' . (int) $kind['id'] . '">' . e(nb_kindname($kind)) . ' (' . e((string) $kind['gruppe']) . ')</option>';
            }
            $wahl .= '</select>';
            $inhalt .= '<section class="karte">' . $this->hilfe('abwesend_hand') . '<details><summary>Abwesenheit von Hand eintragen</summary>'
                . $this->form(
                    '/admin',
                    $felder + ['aktion' => 'abwesend_neu', 'grund' => 'abwesend'],
                    '<label>Kind ' . $wahl . '</label>'
                    . '<label>Von <input type="date" name="von" value="' . e($heute) . '" required></label>'
                    . '<label>Bis <input type="date" name="bis" value="' . e($heute) . '" required></label>'
                    . self::knopf('Eintragen'),
                    'stapel'
                ) . '</details>';
            $liste = $nb->abwesenheiten($heute);
            $inhalt .= '<details><summary>Eingetragen ab heute als Liste (' . count($liste) . ')</summary>'
                . '<p class="leise" id="liste-alt" hidden>Du hast oben etwas geändert: <a href="/admin?seite=kalender">Lade die Seite neu</a>, dann zeigt die Liste den neuen Stand.</p>';
            if (count($liste) === 0) {
                $inhalt .= '<p class="leise">Keine Abwesenheiten.</p>';
            } else {
                $inhalt .= '<ul class="liste">';
                foreach ($liste as $a) {
                    $zeit = (string) $a['von'] === (string) $a['bis']
                        ? nb_datum_kurz((string) $a['von'])
                        : nb_datum_kurz((string) $a['von']) . ' bis ' . nb_datum_kurz((string) $a['bis']);
                    $inhalt .= '<li><span><strong>' . e(nb_kindname($a)) . '</strong> <span class="leise">' . e((string) $a['gruppe']) . '</span><br>'
                        . e($zeit) . ((string) $a['grund'] !== '' ? ' · ' . e((string) $a['grund']) : '') . '</span>'
                        . $this->form('/admin', $felder + ['aktion' => 'abwesend_loeschen', 'id' => (int) $a['id']], '<label class="haken"><input type="checkbox" name="sicher" value="1" required> <span>Ja, löschen</span></label>' . self::knopf('Löschen', 'klein warn'), 'stapel')
                        . '</li>';
                }
                $inhalt .= '</ul>';
            }
            $inhalt .= '</details></section>';
        }
        return $this->adminRahmen('kalender', $inhalt, $meldung, 'breit', '/kalender.js');
    }

    public function adminEinstellungen(string $link, ?array $meldung, string $basis = ''): string
    {
        $nb = $this->nb;
        $felder = ['seite' => 'einstellungen'];
        $an = $nb->elternPasswortAn();
        $versteckt = $nb->namenVersteckt();

        // Die Karte „Adresse für die Eltern“ steht bei der Technik; hier bleibt der Link.
        $inhalt = '<section class="karte">' . $this->hilfe('eltern_seite') . '<h2>Eltern-Seite</h2>'
            . '<p><a href="' . e($link) . '">Eltern-Seite öffnen</a></p></section>';

        $inhalt .= '<section class="karte">' . $this->hilfe('aushang') . '<h2>Aushang</h2>'
            . '<p>Ein Blatt zum Aufhängen: Mit dem QR-Code darauf sehen die Eltern die Ampel unter der Adresse der App.</p>'
            . '<p><a href="/admin/aushang">Aushang drucken</a></p></section>';

        $inhalt .= '<section class="karte">' . $this->hilfe('tag') . '<h2>Tag</h2>' . $this->form(
            '/admin',
            $felder + ['aktion' => 'einstellungen'],
            '<label>Schließzeit (der Tag schließt dann von selbst und zählt) <input type="time" name="schliesszeit" value="' . e($nb->schliesszeit()) . '" required></label>'
            . '<label>Übliche Plätze U3 <input type="number" name="plaetze_U3" min="1" max="99" value="' . $nb->vorgabePlaetze('U3') . '" required></label>'
            . '<label>Übliche Plätze Ü3 <input type="number" name="plaetze_UE3" min="1" max="99" value="' . $nb->vorgabePlaetze('UE3') . '" required></label>'
            . '<label>Sichere Plätze U3 <input type="number" name="sichere_U3" min="0" max="99" value="' . $nb->sicherePlaetze('U3') . '" required></label>'
            . '<label>Sichere Plätze Ü3 <input type="number" name="sichere_UE3" min="0" max="99" value="' . $nb->sicherePlaetze('UE3') . '" required></label>'
            . self::knopf('Speichern'),
            'stapel'
        ) . '</section>';

        // Wie die freien Plätze vergeben werden, dazu der Vorschlag für „Anmelden bis“
        $art = $nb->vergabeArt();
        $uhrzeitArt = $nb->anmeldenArt() === 'uhrzeit';
        $wahl = '';
        $erklaert = [
            'sofort' => 'Wer zuerst kommt, bekommt den Platz.',
            'losen' => 'Bis zu einer Uhrzeit melden die Eltern ihr Kind an. Gibt es mehr Anmeldungen als freie Plätze, entscheidet das Los.',
            'reihe' => 'Bis zu einer Uhrzeit melden die Eltern ihr Kind an. Gibt es mehr Anmeldungen als freie Plätze, bekommt den Platz, '
                . 'wer bisher am seltensten einen hatte, dann wer am längsten keinen hatte, erst dann entscheidet das Los.',
        ];
        foreach (Vergabe::ARTEN as $wert) {
            $wahl .= '<label class="haken"><input type="radio" name="art" value="' . e($wert) . '"' . ($wert === $art ? ' checked' : '') . ' required>'
                . ' <span><strong>' . e(self::artName($wert)) . ':</strong> ' . e($erklaert[$wert]) . '</span></label>';
        }
        $inhalt .= '<section class="karte">' . $this->hilfe('vergabe') . '<h2>So werden freie Plätze vergeben</h2>'
            . '<p>Freie Plätze sind die Notplätze und die Plätze, die abgegeben werden. Die sicheren Plätze gehen immer nach dem Zähler. '
            . 'Zurzeit: <strong>' . e(self::artName($art)) . '</strong>.</p>'
            . $this->form(
                '/admin',
                $felder + ['aktion' => 'vergabe'],
                '<fieldset class="wahl"><legend>Wähl aus, wie es läuft</legend>' . $wahl . '</fieldset>'
                . '<fieldset class="wahl"><legend>„Anmelden bis“ beim Auslösen (bei Losen und Der Reihe nach)</legend>'
                . '<label class="haken"><input type="radio" name="anmelden_art" value="minuten"' . ($uhrzeitArt ? '' : ' checked') . ' required>'
                . ' <span><strong>Minuten nach dem Auslösen:</strong> Das Anmelden dauert so lange, wie du unten einträgst.</span></label>'
                . '<label class="haken"><input type="radio" name="anmelden_art" value="uhrzeit"' . ($uhrzeitArt ? ' checked' : '') . ' required>'
                . ' <span><strong>Feste Uhrzeit:</strong> Das Anmelden endet am roten Tag um diese Uhrzeit. '
                . 'Ist sie beim Auslösen schon vorbei, gelten die Minuten.</span></label>'
                . '<label>Anmelden dauert nach dem Auslösen so viele Minuten '
                . '<input type="number" name="minuten" min="1" max="1440" value="' . $nb->anmeldenMinuten() . '" required></label>'
                . '<label>Feste Uhrzeit <input type="time" name="uhrzeit" value="' . e($nb->anmeldenUhrzeit()) . '" required></label>'
                . '</fieldset>'
                . self::knopf('Speichern'),
                'stapel'
            )
            . '<p class="leise">Das gilt ab dem nächsten Auslösen. Ein Tag, der schon ausgelöst ist, bleibt, wie er ist. '
            . 'Beim Auslösen kannst du eine andere Uhrzeit für das Ende des Anmeldens setzen. Nach der Vergabe gilt für Plätze, die noch frei werden, immer: wer zuerst kommt.</p>'
            . '</section>';

        $inhalt .= '<section class="karte">' . $this->hilfe('eltern_passwort') . '<h2>Eltern-Passwort</h2>'
            . '<p>Zurzeit <strong>' . ($an ? 'eingeschaltet' : 'ausgeschaltet') . '</strong>. Eingeschaltet fragt die Eltern-Seite nach dem Öffnen des Links noch nach diesem Passwort.</p>'
            . $this->form(
                '/admin',
                $felder + ['aktion' => 'eltern_passwort'],
                '<label>Eltern-Passwort <select name="an"><option value="1"' . ($an ? ' selected' : '') . '>eingeschaltet</option>'
                . '<option value="0"' . ($an ? '' : ' selected') . '>ausgeschaltet</option></select></label>'
                . '<label>Neues Passwort (leer lassen = das bisherige behalten) <input type="text" name="passwort" maxlength="200" autocomplete="off"></label>'
                . self::knopf('Speichern'),
                'stapel'
            ) . '</section>';

        // Unabhängig vom Eltern-Passwort
        $inhalt .= '<section class="karte">' . $this->hilfe('namen') . '<h2>Namen auf der Eltern-Seite</h2>'
            . '<p>Zurzeit <strong>' . ($versteckt ? 'versteckt' : 'zu sehen') . '</strong>. Versteckt zeigt die Eltern-Seite keine Namen, nur die Zahlen. '
            . 'Eltern tippen dann den Vornamen ihres Kindes ein und wählen die Gruppe; danach sehen sie nur dieses Kind. '
            . 'Du siehst hier weiter alle Namen.</p>'
            . '<p class="leise">Wer Vorname und Gruppe eines Kindes kennt, kann dessen Stand weiter ansehen und ändern. An einem neuen Kommentar steht dann nur die Gruppe, kein Vorname.</p>'
            . $this->form(
                '/admin',
                $felder + ['aktion' => 'namen_verstecken'],
                '<label>Namen auf der Eltern-Seite verstecken <select name="an"><option value="1"' . ($versteckt ? ' selected' : '') . '>eingeschaltet</option>'
                . '<option value="0"' . ($versteckt ? '' : ' selected') . '>ausgeschaltet</option></select></label>'
                . self::knopf('Speichern'),
                'stapel'
            ) . '</section>';

        $inhalt .= '<section class="karte">' . $this->hilfe('titel') . '<h2>Titel</h2>'
            . '<p>Der Titel steht als Überschrift und im Tab des Browsers, bei „Datenschutz“ und „Impressum“ nur im Tab. Leer lassen heißt „' . e(Notbetreuung::TITEL_VORGABE) . '“. '
            . 'Der Betreff der Mail und die Sätze im Text bleiben, wie sie sind.</p>'
            . $this->form(
                '/admin',
                $felder + ['aktion' => 'titel'],
                '<label>Titel (höchstens ' . Notbetreuung::TITEL_MAX . ' Zeichen) <input type="text" name="titel" maxlength="' . Notbetreuung::TITEL_MAX . '"'
                . ' placeholder="' . e(Notbetreuung::TITEL_VORGABE) . '" value="' . e($nb->einstellung('titel')) . '"></label>'
                . self::knopf('Speichern'),
                'stapel'
            ) . '</section>';

        $inhalt .= $this->teamLinkKarte($basis, $felder);

        // Ntfy senden: nur, wenn die Technik ein Thema eingetragen hat.
        if ($nb->ntfyEingerichtet()) {
            $ntfyAn = $nb->ntfyAn();
            $inhalt .= '<section class="karte">' . $this->hilfe('ntfy') . '<h2>Ntfy senden</h2>'
                . '<p>Springt die Ampel eines Tages auf Rot, schickt die App einmal je rotem Tag (mit „Rot bis“ einmal für alle) diesen Text über ' . self::linkNachAussen(self::NTFY_SEITE, 'Ntfy') . '. '
                . 'Wer das Thema in der Ntfy-App abonniert hat, bekommt ihn aufs Handy. '
                . 'Zurzeit <strong>' . ($ntfyAn ? 'eingeschaltet' : 'ausgeschaltet') . '</strong>.</p>'
                . $this->form(
                    '/admin',
                    $felder + ['aktion' => 'ntfy'],
                    '<label>Ntfy senden <select name="an"><option value="1"' . ($ntfyAn ? ' selected' : '') . '>eingeschaltet</option>'
                    . '<option value="0"' . ($ntfyAn ? '' : ' selected') . '>ausgeschaltet</option></select></label>'
                    . '<label>Text der Mitteilung (höchstens ' . Ntfy::TEXT_MAX . ' Zeichen) '
                    . '<input type="text" name="text" maxlength="' . Ntfy::TEXT_MAX . '" required value="' . e($nb->ntfyText()) . '"></label>'
                    . '<p class="leise">Schreib bitte keine Namen hinein: Wer das Thema kennt, liest mit. '
                    . 'Gesendet wird nur dieser Text, dazu die Abholzeit, wenn du beim Auslösen eine einträgst, ohne Link und ohne Datum.</p>'
                    . self::knopf('Speichern'),
                    'stapel'
                ) . '</section>';
        }

        // Mail an die Verteiler: nur, wenn die Technik den Server eingetragen hat.
        if ($nb->mailEingerichtet()) {
            $inhalt .= '<section class="karte">' . $this->hilfe('mail') . '<h2>Mail</h2>'
                . '<p>Springt ein Tag auf Rot, schickt die App von selbst eine Mail an den Verteiler der Eltern und eine an den des Teams, '
                . 'also an Adressen, die die Mail an alle weitergeben. Einzelne Adressen von Eltern kennt die App nicht.</p>'
                . '<p class="leise">Den Link des Tages bekommen nur die Eltern. In der Mail an das Team steht der Team-Link, der nur zum Lesen ist; '
                . 'solange es keinen Team-Link gibt, steht dort kein Link.</p>'
                . $this->form(
                    '/admin',
                    $felder + ['aktion' => 'mail'],
                    '<label>Name als Absender (freiwillig, zum Beispiel der Name der Kita) <input type="text" name="name" maxlength="' . Mail::NAME_MAX . '" value="' . e($this->eingabe('mail', 'name', $nb->mailName())) . '"></label>'
                    . '<label>Adresse als Absender <input type="email" name="absender" maxlength="' . Mail::ADRESSE_MAX . '" required autocomplete="off" value="' . e($this->eingabe('mail', 'absender', $nb->mailAbsender())) . '"></label>'
                    . '<label>Verteiler der Eltern (leer = keine Mail an die Eltern) <input type="email" name="eltern" maxlength="' . Mail::ADRESSE_MAX . '" autocomplete="off" value="' . e($this->eingabe('mail', 'eltern', $nb->mailVerteiler('eltern'))) . '"></label>'
                    . '<label>Verteiler des Teams (leer = keine Mail an das Team) <input type="email" name="team" maxlength="' . Mail::ADRESSE_MAX . '" autocomplete="off" value="' . e($this->eingabe('mail', 'team', $nb->mailVerteiler('team'))) . '"></label>'
                    . '<p>Betreff (setzt die App, fest): „Notbetreuung“ und das Datum des roten Tages, zum Beispiel <strong>'
                    . e(Mail::betreff(nb_tag_weiter($this->jetzt->format('Y-m-d'), 1))) . '</strong>; '
                    . 'sind mehrere Tage auf einmal rot, der erste bis letzte Tag, zum Beispiel <strong>'
                    . e(Mail::betreff(nb_tag_weiter($this->jetzt->format('Y-m-d'), 1), nb_tag_weiter($this->jetzt->format('Y-m-d'), 3))) . '</strong>. '
                    . 'Damit kannst du im Mailprogramm eine Filterregel anlegen; Eltern und Team können das auch.</p>'
                    . '<label>Text <textarea name="text" rows="6" maxlength="' . Mail::TEXT_MAX . '" required>' . e($this->eingabe('mail', 'text', $nb->mailText())) . '</textarea></label>'
                    . '<p class="leise">Unter dem Text setzt die App den Link des Tages, fett und auf eigener Zeile; den kannst du nicht ändern. '
                    . 'Im Text und im Abbinder setzt sie ein: {datum} den Tag (bei mehreren Tagen auf einmal den ersten bis letzten), {bereich} die Bereiche, die rot sind, '
                    . '{abholung} die Abholzeiten (zum Beispiel „U3: ' . Notbetreuung::ABHOLEN_SATZ . '14:00“). Fehlt {abholung}, stehen die Abholzeiten unter dem Text.</p>'
                    . '<label>Abbinder (der Gruß unter dem Link) <textarea name="abbinder" rows="3" maxlength="' . Mail::ABBINDER_MAX . '">' . e($this->eingabe('mail', 'abbinder', $nb->mailAbbinder())) . '</textarea></label>'
                    . self::knopf('Speichern'),
                    'stapel'
                )
                . '<p class="leise">Die Mail geht einmal je rotem Tag raus, bei mehreren Tagen auf einmal einmal für alle, je Verteiler eine eigene. '
                . 'Ob sie raus ist, steht auf der Seite „Tag“ beim Link. Im Verlauf unter „Schritte der Technik“ steht, wann und an welchen Verteiler, aber nicht der Text.</p>'
                . '</section>';
        }

        // Die Seite „Datenschutz“: die Leitung sieht sie; ihre zwei Texte trägt die Technik ein.
        $inhalt .= '<section class="karte">' . $this->hilfe('datenschutz') . '<h2>Datenschutz</h2>'
            . '<p>Die Seite „Datenschutz“ erklärt den Eltern, was die App speichert. Unten auf jeder Seite steht ein Link dorthin. '
            . '<a href="/datenschutz">Seite ansehen</a></p>'
            . ($nb->datenschutzKontakt() === ''
                ? '<p class="leise hinweis-fehlt">Noch fehlt, wer verantwortlich ist. Das trägt die Person ein, die die Technik betreut. Bis dahin steht dort: „' . e(self::VERANTWORTLICH_LEER) . '“</p>'
                : '')
            . '<p class="leise">Wer verantwortlich ist und weitere Hinweise der Kita trägt die Person ein, die die Technik betreut.</p>'
            . '</section>';

        $inhalt .= '<section class="karte">' . $this->hilfe('admin_passwort') . '<h2>Admin-Passwort ändern</h2>' . $this->form(
            '/admin',
            $felder + ['aktion' => 'admin_passwort'],
            '<label>Bisheriges Passwort <input type="password" name="alt" required autocomplete="current-password"></label>'
            . '<label>Neues Passwort (mindestens ' . Notbetreuung::ADMIN_PASSWORT_MIN . ' Zeichen, nicht zu leicht zu erraten) <input type="password" name="neu" required minlength="' . Notbetreuung::ADMIN_PASSWORT_MIN . '" autocomplete="new-password"></label>'
            . '<label>Noch einmal <input type="password" name="neu2" required minlength="' . Notbetreuung::ADMIN_PASSWORT_MIN . '" autocomplete="new-password"></label>'
            . self::knopf('Ändern', 'zweit'),
            'stapel'
        ) . '</section>';

        // Was die Technik getan hat (Datensicherung, Passwort der Leitung, Logo, Favicon, Farben, Texte „Datenschutz“, Ntfy, Mail) und die Schritte der Leitung bei Ntfy und Mail
        $inhalt .= '<section class="karte">' . $this->hilfe('technik_verlauf') . '<h2>Schritte der Technik</h2>'
            . $this->technikVerlaufListe('Bisher nichts.') . '</section>';

        $inhalt .= '<section class="karte">' . $this->hilfe('abmelden') . $this->form('/admin', $felder + ['aktion' => 'logout'], self::knopf('Abmelden', 'zweit')) . '</section>';
        return $this->adminRahmen('einstellungen', $inhalt, $meldung, '', $nb->teamLink() !== null ? '/kopieren.js' : '');
    }

    /**
     * Die Karte „Team-Link“: ohne Link nur „Team-Link anlegen“; mit Link das Feld
     * zum Kopieren und „Neuen Team-Link erzeugen“ (mit Häkchen).
     *
     * @param array<string,string> $felder
     */
    private function teamLinkKarte(string $basis, array $felder): string
    {
        $code = $this->nb->teamLink();
        $html = '<section class="karte team-link">' . $this->hilfe('team_link') . '<h2>Team-Link</h2>'
            . '<p>Mit diesem Link sieht dein Team am Handy, welche Kinder heute und am nächsten Werktag in welchem Bereich kommen, mit Vornamen und Abholzeit. '
            . 'Ändern kann es dort nichts, und es braucht kein Passwort.</p>';
        if ($code === null) {
            return $html . '<p class="leise">Noch gibt es keinen Team-Link.</p>'
                . $this->form('/admin', $felder + ['aktion' => 'team_link'], self::knopf('Team-Link anlegen'))
                . '</section>';
        }
        $link = $basis . '/team/' . $code;
        return $html
            . '<div class="link-feld"><input type="text" class="link" id="team-link" readonly value="' . e($link) . '" aria-label="Team-Link">'
            . '<button type="button" class="knopf zweit kopieren" data-kopieren="team-link" hidden>Kopieren</button></div>'
            . '<p class="leise">Gib ihn nur dem Team, nicht den Eltern: Wer ihn hat, sieht die Vornamen, auch wenn sie auf der Eltern-Seite versteckt sind.</p>'
            . '<details><summary>Neuen Team-Link erzeugen</summary>'
            . '<p>Ist der Link in falsche Hände geraten, erzeugst du hier einen neuen. Der alte geht dann sofort nicht mehr. '
            . '<strong>Dein Team braucht dann den neuen Link.</strong></p>'
            . $this->form(
                '/admin',
                $felder + ['aktion' => 'team_link'],
                '<label class="haken"><input type="checkbox" name="sicher" value="1" required> <span>Ja, der alte Team-Link soll nicht mehr gehen.</span></label>'
                . self::knopf('Neuen Team-Link erzeugen', 'warn'),
                'stapel'
            )
            . '</details></section>';
    }
}
