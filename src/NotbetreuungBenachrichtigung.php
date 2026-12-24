<?php
// Benachrichtigung bei Rot (Ntfy und Mail): ein Teil der Klasse Notbetreuung, als Trait eingebunden (use NotbetreuungBenachrichtigung).
// Die Konstanten dazu stehen in der Klasse (src/Notbetreuung.php).

declare(strict_types=1);

trait NotbetreuungBenachrichtigung
{
    // ------------------------------------------------------ Ntfy
    //
    // Springt ein Tag auf Rot (ausloesen), schickt die App einmal je Datum den
    // Text der Leitung über Ntfy (Ntfy::senden). Das Thema, wahlweise einen
    // eigenen Server und den Zugangs-Schlüssel trägt die Technik ein, Ein / Aus
    // und den Text die Leitung. Ohne eigenen Server gilt Ntfy::SERVER_VORGABE
    // (ntfy.sh). Alles als Zeilen bei den Einstellungen, kein Umbau:
    // ntfy_adresse ('' = ntfy.sh), ntfy_thema, ntfy_schluessel (nie angezeigt, nicht in der
    // Sicherung), ntfy_an, ntfy_text, ntfy_gesendet (Datum => Zeit und Ergebnis),
    // ntfy_fehler (Zeit und Art des letzten Fehlers, ohne Schlüssel).

    /** Der Server, an den gesendet wird: der eigene der Technik, sonst ntfy.sh. */
    public function ntfyAdresse(): string
    {
        $eigene = $this->ntfyEigenerServer();
        return $eigene === '' ? Ntfy::SERVER_VORGABE : $eigene;
    }

    /** Der eigene Server der Technik, '' = keiner (dann gilt ntfy.sh). */
    public function ntfyEigenerServer(): string
    {
        $adresse = $this->einstellung('ntfy_adresse');
        return Ntfy::istVorgabe($adresse) ? '' : $adresse;
    }

    public function ntfyThema(): string
    {
        return $this->einstellung('ntfy_thema');
    }

    public function ntfySchluesselGesetzt(): bool
    {
        return $this->einstellung('ntfy_schluessel') !== '';
    }

    /** Hat die Technik ein Thema eingetragen? Der Server ist ohne Eintrag ntfy.sh. */
    public function ntfyEingerichtet(): bool
    {
        return $this->ntfyThema() !== '';
    }

    /** Sendet die App bei Rot? Nur mit Thema und wenn die Leitung es eingeschaltet hat. */
    public function ntfyAn(): bool
    {
        return $this->ntfyEingerichtet() && $this->einstellung('ntfy_an') === '1';
    }

    /** Der Text der Leitung, ohne eigenen Text die Vorgabe. */
    public function ntfyText(): string
    {
        $text = $this->einstellung('ntfy_text');
        return $text === '' ? Ntfy::TEXT_VORGABE : $text;
    }

    /**
     * Die Technik trägt das Thema ein, wahlweise einen eigenen Server
     * ('' oder ntfy.sh = die Vorgabe ntfy.sh, gespeichert als '') und einen
     * neuen Zugangs-Schlüssel ('' = der bisherige bleibt) oder nimmt ihn heraus.
     * Adresse und Thema leer: Ntfy ausgetragen (mit Schlüssel und Ein / Aus).
     */
    public function setzeNtfyServer(string $adresse, string $thema, string $schluessel, bool $schluesselEntfernen, DateTimeImmutable $jetzt): void
    {
        if (trim($adresse) === '' && trim($thema) === '') {
            $this->schreiben(function () use ($jetzt): void {
                if (!$this->ntfyEingerichtet() && !$this->ntfySchluesselGesetzt()) {
                    return;
                }
                foreach (['ntfy_adresse', 'ntfy_thema', 'ntfy_schluessel', 'ntfy_an'] as $name) {
                    $this->setze($name, '');
                }
                $this->technikVermerken('ntfy_entfernt', $jetzt);
            });
            return;
        }
        $adresse = trim($adresse) === '' ? '' : Ntfy::adressePruefen($adresse);
        if (Ntfy::istVorgabe($adresse)) {
            $adresse = '';
        }
        $thema = Ntfy::themaPruefen($thema);
        $schluessel = trim($schluessel) === '' ? '' : Ntfy::schluesselPruefen($schluessel);
        if ($schluessel !== '' && $schluesselEntfernen) {
            throw new Hinweis('Trag bitte entweder einen neuen Schlüssel ein oder nimm ihn heraus, nicht beides.');
        }
        $this->schreiben(function () use ($adresse, $thema, $schluessel, $schluesselEntfernen, $jetzt): void {
            if ($adresse !== $this->einstellung('ntfy_adresse') || $thema !== $this->ntfyThema()) {
                $this->setze('ntfy_adresse', $adresse);
                $this->setze('ntfy_thema', $thema);
                $this->technikVermerken('ntfy_server', $jetzt);
            }
            if ($schluessel !== '') {
                $this->setze('ntfy_schluessel', $schluessel);
                $this->technikVermerken('ntfy_schluessel_gesetzt', $jetzt);
            } elseif ($schluesselEntfernen && $this->ntfySchluesselGesetzt()) {
                $this->setze('ntfy_schluessel', '');
                $this->technikVermerken('ntfy_schluessel_entfernt', $jetzt);
            }
        });
    }

    /** Die Leitung schaltet die Mitteilung ein oder aus und setzt den Text. */
    public function setzeNtfyLeitung(bool $an, string $text, DateTimeImmutable $jetzt): void
    {
        if (!$this->ntfyEingerichtet()) {
            throw new Hinweis('Ntfy ist noch nicht eingerichtet. Das macht die Person, die die Technik betreut.');
        }
        $text = Ntfy::textPruefen($text);
        $this->schreiben(function () use ($an, $text, $jetzt): void {
            $warAn = $this->einstellung('ntfy_an') === '1';
            if ($an !== $warAn) {
                $this->setze('ntfy_an', $an ? '1' : '');
                $this->technikVermerken($an ? 'ntfy_an' : 'ntfy_aus', $jetzt);
            }
            if ($text !== $this->ntfyText()) {
                $this->setze('ntfy_text', $text);
                $this->technikVermerken('ntfy_text', $jetzt);
            }
        });
    }

    /**
     * Schickt den Text einmal über den Sender. Gibt null zurück, wenn es
     * geklappt hat, sonst die kurze Art des Fehlers (die auch als letzter
     * Fehler bei der Technik steht). Nie mit Schlüssel.
     */
    private function ntfySenden(DateTimeImmutable $jetzt, ?string $datum = null): ?string
    {
        // Bei Rot stehen unter dem Text der Leitung die Abholzeiten des Tages (je Bereich eine Zeile).
        $text = $this->ntfyText();
        $abholen = $datum === null ? [] : self::abholZeilen($this->tageAm($datum));
        if ($abholen !== []) {
            $text .= "\n" . implode("\n", $abholen);
        }
        $art = null;
        try {
            ($this->ntfySender)($this->ntfyAdresse(), $this->ntfyThema(), $this->einstellung('ntfy_schluessel'), $text);
        } catch (NtfyFehler $e) {
            $art = $e->getMessage();
        } catch (Throwable $e) {
            $art = 'Fehler beim Senden';
        }
        if ($art !== null) {
            $this->setze('ntfy_fehler', (string) json_encode(['zeit' => $jetzt->format('Y-m-d H:i:s'), 'art' => $art], JSON_UNESCAPED_UNICODE));
        }
        return $art;
    }

    /** Probe der Technik: schickt den Text der Leitung (oder die Vorgabe) einmal. */
    public function ntfyProbe(DateTimeImmutable $jetzt): void
    {
        if (!$this->ntfyEingerichtet()) {
            throw new Hinweis('Trag bitte zuerst den Namen des Themas ein.');
        }
        $this->technikVermerken('ntfy_probe', $jetzt);
        $art = $this->ntfySenden($jetzt);
        if ($art !== null) {
            throw new Hinweis('Die Probe ist nicht gesendet: ' . $art . '.');
        }
    }

    /** @return array<string,array{zeit:string,stand:string}> Datum => wann und Ergebnis ('sendet', 'gesendet', 'fehler') */
    private function ntfyGesendetRoh(): array
    {
        $daten = json_decode($this->einstellung('ntfy_gesendet', '{}'), true);
        $liste = [];
        foreach (is_array($daten) ? $daten : [] as $datum => $eintrag) {
            if (nb_datum_gueltig((string) $datum) && is_array($eintrag) && is_string($eintrag['zeit'] ?? null)
                && in_array($eintrag['stand'] ?? null, ['sendet', 'gesendet', 'fehler'], true)) {
                $liste[(string) $datum] = ['zeit' => $eintrag['zeit'], 'stand' => $eintrag['stand']];
            }
        }
        ksort($liste);
        return $liste;
    }

    private function ntfyGesendetMerken(string $datum, string $stand, DateTimeImmutable $jetzt): void
    {
        $liste = $this->ntfyGesendetRoh();
        $liste[$datum] = ['zeit' => $jetzt->format('Y-m-d H:i:s'), 'stand' => $stand];
        ksort($liste);
        $this->setze('ntfy_gesendet', (string) json_encode((object) array_slice($liste, -self::NTFY_DATEN_MAX, null, true)));
    }

    /** @return array{zeit:string,stand:string}|null ob und wann für dieses Datum gesendet wurde */
    public function ntfyStandAm(string $datum): ?array
    {
        return $this->ntfyGesendetRoh()[$datum] ?? null;
    }

    /** @return array{zeit:string,art:string}|null der letzte Fehler beim Senden */
    public function ntfyLetzterFehler(): ?array
    {
        $daten = json_decode($this->einstellung('ntfy_fehler', ''), true);
        if (!is_array($daten) || !is_string($daten['zeit'] ?? null) || !is_string($daten['art'] ?? null)) {
            return null;
        }
        return ['zeit' => $daten['zeit'], 'art' => $daten['art']];
    }

    /**
     * Ein Tag ist auf Rot gesprungen: einmal je Datum die Mitteilung (nicht je
     * Bereich). Ist sie für das Datum schon gesendet oder läuft sie gerade,
     * passiert nichts; ist sie gescheitert, versucht es das nächste Auslösen
     * an diesem Datum noch einmal. Gesendet wird außerhalb der Schreibsperre.
     *
     * @return bool|null null = nichts zu senden, true = gesendet, false = nicht gesendet
     */
    public function ntfyBeiRot(string $datum, DateTimeImmutable $jetzt): ?bool
    {
        if (!$this->ntfyAn() || $this->ampel($datum) !== 'rot') {
            return null;
        }
        $los = (bool) $this->schreiben(function () use ($datum, $jetzt): bool {
            $stand = $this->ntfyStandAm($datum);
            if ($stand !== null && ($stand['stand'] === 'gesendet'
                || ($stand['stand'] === 'sendet' && $stand['zeit'] > $jetzt->modify('-' . self::NTFY_LAEUFT_SEKUNDEN . ' seconds')->format('Y-m-d H:i:s')))) {
                return false;
            }
            $this->ntfyGesendetMerken($datum, 'sendet', $jetzt);
            return true;
        });
        if (!$los) {
            return null;
        }
        $art = $this->ntfySenden($jetzt, $datum);
        $this->schreiben(function () use ($datum, $art, $jetzt): void {
            $this->ntfyGesendetMerken($datum, $art === null ? 'gesendet' : 'fehler', $jetzt);
        });
        return $art === null;
    }

    // ------------------------------------------------------ Mail
    //
    // Springt ein Tag auf Rot, schickt die App von selbst eine Mail an den
    // Verteiler der Eltern und an den des Teams (mailBeiRot, gebaut wie
    // ntfyBeiRot): je Verteiler eine eigene, einmal je Datum, bei einem
    // Zeitraum einmal für die Strecke. Betreff, Text und Abbinder sind gleich;
    // den Link der Eltern bekommen nur die Eltern (mit ihm ändert man Plätze),
    // das Team den Team-Link (nur zum Lesen) oder, ohne Team-Link, keinen
    // (mailLinkFuer). Den
    // Link gibt es erst ab dem Vortag (heute und morgen); liegt der rote Tag
    // weiter weg, wartet die Mail und geht am Vortag raus (mailNachholen, beim
    // nächsten Aufruf oder spätestens mit dem täglichen Lauf). Der Betreff ist
    // fest (Mail::BETREFF, bei einer Strecke erster bis letzter Tag), Text und Abbinder stellt die Leitung ein, den Link
    // setzt die App. Auf der Seite „Tag“ steht, ob die Mail raus ist, und
    // „Nochmal senden“ (mailNochmal).
    //
    // Den Server trägt die Technik ein, Absender, Verteiler, Text und Abbinder
    // die Leitung. Alles als Zeilen bei den Einstellungen, kein Umbau:
    // mail_server ('' = nicht eingerichtet), mail_port, mail_art, mail_benutzer,
    // mail_passwort (nie angezeigt, nicht in der Sicherung), mail_name,
    // mail_absender, mail_eltern, mail_team, mail_text ('' = Vorgabe),
    // mail_abbinder (fehlt = Vorgabe), mail_text_tag (Datum => eigener Text
    // nur für diesen roten Tag, geändert auf der Seite „Tag“), mail_gesendet (Datum => Stand je
    // Verteiler), mail_adresse (Anfang der Adresse der App für den Link),
    // mail_fehler (Zeit und Art des letzten Fehlers, ohne Passwort und Text).
    // Aus älteren Ständen: mail_betreff (wird nicht mehr benutzt, bleibt
    // stehen), mail_text_alt (die alte Vorlage mit {link}, siehe nb_mail_vorlage_umziehen).
    // Gesendete Mails stehen im Verlauf der Technik: wann und an welchen
    // Verteiler, nie der Text.

    /** Hat die Technik einen Server eingetragen? */
    public function mailEingerichtet(): bool
    {
        return $this->mailServer() !== '';
    }

    public function mailServer(): string
    {
        return $this->einstellung('mail_server');
    }

    public function mailPort(): int
    {
        $port = (int) $this->einstellung('mail_port');
        return $port >= 1 && $port <= 65535 ? $port : Mail::PORT_VORGABE;
    }

    public function mailArt(): string
    {
        $art = $this->einstellung('mail_art');
        return isset(Mail::ARTEN[$art]) ? $art : 'starttls';
    }

    public function mailBenutzer(): string
    {
        return $this->einstellung('mail_benutzer');
    }

    public function mailPasswortGesetzt(): bool
    {
        return $this->einstellung('mail_passwort') !== '';
    }

    /**
     * Die Technik trägt den Server ein (Port leer = 587) und wahlweise ein
     * neues Passwort ('' = das bisherige bleibt) oder nimmt es heraus. Server
     * leer: Mail ausgetragen, mit Benutzer und Passwort.
     */
    public function setzeMailServer(string $server, string $port, string $art, string $benutzer, string $passwort, bool $passwortEntfernen, DateTimeImmutable $jetzt): void
    {
        if (trim($server) === '') {
            $this->schreiben(function () use ($jetzt): void {
                if (!$this->mailEingerichtet() && !$this->mailPasswortGesetzt() && $this->mailBenutzer() === '') {
                    return;
                }
                foreach (['mail_server', 'mail_port', 'mail_art', 'mail_benutzer', 'mail_passwort'] as $name) {
                    $this->setze($name, '');
                }
                $this->technikVermerken('mail_entfernt', $jetzt);
            });
            return;
        }
        $server = Mail::serverPruefen($server);
        $port = Mail::portPruefen($port);
        $art = Mail::artPruefen($art);
        $benutzer = Mail::benutzerPruefen($benutzer);
        $passwort = $passwort === '' ? '' : Mail::passwortPruefen($passwort);
        if ($passwort !== '' && $passwortEntfernen) {
            throw new Hinweis('Trag bitte entweder ein neues Passwort ein oder nimm es heraus, nicht beides.');
        }
        $this->schreiben(function () use ($server, $port, $art, $benutzer, $passwort, $passwortEntfernen, $jetzt): void {
            if ($server !== $this->mailServer() || $port !== $this->mailPort() || $art !== $this->mailArt() || $benutzer !== $this->mailBenutzer()
                || $this->einstellung('mail_port') === '' || $this->einstellung('mail_art') === '') {
                $this->setze('mail_server', $server);
                $this->setze('mail_port', (string) $port);
                $this->setze('mail_art', $art);
                $this->setze('mail_benutzer', $benutzer);
                $this->technikVermerken('mail_server', $jetzt);
            }
            if ($passwort !== '') {
                $this->setze('mail_passwort', $passwort);
                $this->technikVermerken('mail_passwort_gesetzt', $jetzt);
            } elseif ($passwortEntfernen && $this->mailPasswortGesetzt()) {
                $this->setze('mail_passwort', '');
                $this->technikVermerken('mail_passwort_entfernt', $jetzt);
            }
        });
    }

    public function mailName(): string
    {
        return $this->einstellung('mail_name');
    }

    public function mailAbsender(): string
    {
        return $this->einstellung('mail_absender');
    }

    /** Die Adresse eines Verteilers ('eltern' oder 'team'), '' = keine. */
    public function mailVerteiler(string $an): string
    {
        if (!isset(Mail::VERTEILER[$an])) {
            throw new Hinweis('Diesen Verteiler gibt es nicht.');
        }
        return $this->einstellung('mail_' . $an);
    }

    /** Der Text der Leitung (vor dem Link), ohne eigenen Text die Vorgabe. */
    public function mailText(): string
    {
        $text = $this->einstellung('mail_text');
        return $text === '' ? Mail::TEXT_VORGABE : $text;
    }

    /** Der Text für den roten Tag $datum: den eigenen dieses Tages (die Leitung hat ihn auf der Seite „Tag“ geändert), sonst mailText(). */
    public function mailTextAm(string $datum): string
    {
        return $this->mailTexteTage()[$datum] ?? $this->mailText();
    }

    /** Hat die Leitung für $datum einen eigenen Text? */
    public function mailTextAmEigen(string $datum): bool
    {
        return isset($this->mailTexteTage()[$datum]);
    }

    /** @return array<string,string> Datum => eigener Text dieses Tages (Zeile mail_text_tag) */
    private function mailTexteTage(): array
    {
        $daten = json_decode($this->einstellung('mail_text_tag', '{}'), true);
        $texte = [];
        foreach (is_array($daten) ? $daten : [] as $datum => $text) {
            if (is_string($datum) && nb_datum_gueltig($datum) && is_string($text) && $text !== '') {
                $texte[$datum] = $text;
            }
        }
        return $texte;
    }

    /**
     * Die Leitung ändert auf der Seite „Tag“ den Text der Mail nur für den
     * roten Tag $datum (heute oder morgen). Der Text unter Einstellungen bleibt;
     * ist der neue gleich dem, fällt der eigene weg. Vergangene Tage fallen
     * dabei mit heraus.
     */
    public function setzeMailTextAm(string $datum, string $text, DateTimeImmutable $jetzt): void
    {
        [$heute, $morgen] = self::heuteMorgen($jetzt);
        if ($datum !== $heute && $datum !== $morgen) {
            throw new Hinweis('Dieser Link gilt nicht mehr. Lade die Seite bitte neu.');
        }
        if ($this->mailVerteilerBereit() === []) {
            throw new Hinweis('Es ist kein Verteiler eingetragen. Das machst du unter Einstellungen, Karte „Mail“.');
        }
        if ($this->ampel($datum) !== 'rot') {
            throw new Hinweis('An diesem Tag ist keine Notbetreuung ausgelöst. Die Mail geht nur bei Rot raus.');
        }
        $text = Mail::vorlageTextPruefen($text);
        $this->schreiben(function () use ($datum, $text, $heute, $jetzt): void {
            $texte = array_filter($this->mailTexteTage(), static function (string $tag) use ($heute): bool {
                return $tag >= $heute;
            }, ARRAY_FILTER_USE_KEY);
            $vorher = $texte[$datum] ?? null;
            if ($text === $this->mailText()) {
                unset($texte[$datum]);
            } else {
                $texte[$datum] = $text;
            }
            ksort($texte);
            $this->setze('mail_text_tag', (string) json_encode((object) $texte, JSON_UNESCAPED_UNICODE));
            if (($texte[$datum] ?? null) !== $vorher) {
                $this->technikVermerken('mail_text_tag', $jetzt);
            }
        });
    }

    /** Der Abbinder (unter dem Link); fehlt die Zeile, die Vorgabe. Leer = kein Abbinder. */
    public function mailAbbinder(): string
    {
        $abbinder = $this->wert('SELECT wert FROM einstellungen WHERE name = ?', ['mail_abbinder']);
        return $abbinder === null ? Mail::ABBINDER_VORGABE : (string) $abbinder;
    }

    /** Die Leitung trägt Absender, die zwei Verteiler (je darf leer sein), Text und Abbinder ein. Den Betreff setzt die App. */
    public function setzeMailLeitung(string $name, string $absender, string $eltern, string $team, string $text, string $abbinder, DateTimeImmutable $jetzt): void
    {
        if (!$this->mailEingerichtet()) {
            throw new Hinweis('Mail ist noch nicht eingerichtet. Das macht die Person, die die Technik betreut.');
        }
        $name = Mail::namePruefen($name);
        $absender = Mail::adressePruefen($absender, 'Die Absender-Adresse');
        if ($absender === '') {
            throw new Hinweis('Trag bitte die Adresse ein, von der die Mail kommt.');
        }
        $eltern = Mail::adressePruefen($eltern, 'Der Verteiler der Eltern');
        $team = Mail::adressePruefen($team, 'Der Verteiler des Teams');
        $text = Mail::vorlageTextPruefen($text);
        $abbinder = Mail::abbinderPruefen($abbinder);
        $neu = ['mail_name' => $name, 'mail_absender' => $absender, 'mail_eltern' => $eltern, 'mail_team' => $team,
            'mail_text' => $text === Mail::TEXT_VORGABE ? '' : $text];
        $this->schreiben(function () use ($neu, $abbinder, $jetzt): void {
            $geaendert = false;
            foreach ($neu as $schluessel => $wert) {
                if ($this->einstellung($schluessel) !== $wert) {
                    $this->setze($schluessel, $wert);
                    $geaendert = true;
                }
            }
            // Die Zeile immer schreiben, auch mit der Vorgabe: ohne sie hielte nb_mail_vorlage_umziehen den Text für eine alte Vorlage.
            if ($this->mailAbbinder() !== $abbinder || $this->wert('SELECT wert FROM einstellungen WHERE name = ?', ['mail_abbinder']) === null) {
                $this->setze('mail_abbinder', $abbinder);
                $geaendert = true;
            }
            if ($geaendert) {
                $this->technikVermerken('mail_leitung', $jetzt);
            }
        });
    }

    /** Geht an diesen Verteiler eine Mail? Server, Absender und Adresse des Verteilers sind eingetragen. */
    public function mailBereit(string $an): bool
    {
        return $this->mailEingerichtet() && $this->mailAbsender() !== '' && $this->mailVerteiler($an) !== '';
    }

    /** @return array<int,string> die Verteiler, an die eine Mail geht ('eltern', 'team') */
    public function mailVerteilerBereit(): array
    {
        return array_values(array_filter(array_keys(Mail::VERTEILER), [$this, 'mailBereit']));
    }

    /**
     * Die fertige Mail für die roten Tage $von bis $bis (null = nur $von) mit
     * dem Link $link: fester Betreff mit $von (und $bis), der Text der Leitung mit Datum,
     * Bereich (die in der Zeit roten Bereiche, sonst alle) und den
     * Abholzeiten von $von (abholZeilen), dann der Link, dann der Abbinder.
     * Der Text ist der des Tages $textTag (ohne Angabe $von), siehe mailTextAm.
     * $linkSatz steht vor dem Link (die Mail an das Team), ein leerer $link fällt weg.
     *
     * @return array{betreff:string,text:string,html:string}
     */
    public function mailEntwurf(string $von, string $link, ?string $bis = null, ?string $textTag = null, string $linkSatz = ''): array
    {
        $bis = $bis === null || $bis < $von ? $von : $bis;
        $rot = [];
        foreach ($this->alle('SELECT DISTINCT bereich FROM tage WHERE datum >= ? AND datum <= ?', [$von, $bis]) as $zeile) {
            $rot[(string) $zeile['bereich']] = true;
        }
        $namen = [];
        foreach (array_keys(NB_BEREICHE) as $bereich) {
            if ($rot === [] || isset($rot[$bereich])) {
                $namen[] = nb_bereich_name($bereich);
            }
        }
        $bereich = count($namen) > 1 ? implode(', ', array_slice($namen, 0, -1)) . ' und ' . $namen[count($namen) - 1] : (string) ($namen[0] ?? '');
        return Mail::ausfuellen($this->mailTextAm($textTag ?? $von), $this->mailAbbinder(), [
            'datum' => $bis === $von ? nb_datum_lang($von) : nb_datum_lang($von) . ' bis ' . nb_datum_lang($bis),
            'bereich' => $bereich,
            'link' => $link,
            'link_satz' => $linkSatz,
            'abholung' => self::abholZeilen($this->tageAm($von)),
            'betreff_datum' => $von,
            'betreff_bis' => $bis,
        ]);
    }

    /** @return array{server:string,port:int,art:string,benutzer:string,passwort:string} */
    private function mailSmtp(): array
    {
        return ['server' => $this->mailServer(), 'port' => $this->mailPort(), 'art' => $this->mailArt(),
            'benutzer' => $this->mailBenutzer(), 'passwort' => $this->einstellung('mail_passwort')];
    }

    /**
     * Schickt eine Mail über den Sender. Gibt null zurück, wenn es geklappt
     * hat, sonst die kurze Art des Fehlers (die auch als letzter Fehler bei
     * der Technik steht). Nie mit Passwort oder Text.
     */
    private function mailSendenRoh(string $an, string $betreff, string $text, DateTimeImmutable $jetzt, ?string $html = null): ?string
    {
        $art = null;
        try {
            ($this->mailSender)($this->mailSmtp(), $this->mailName(), $this->mailAbsender(), $an, $betreff, $text, $html);
        } catch (MailFehler $e) {
            $art = $e->getMessage();
        } catch (Hinweis $e) {
            $art = 'Angaben ungültig: ' . $e->getMessage();
        } catch (Throwable $e) {
            $art = 'Fehler beim Senden';
        }
        if ($art !== null) {
            $this->mailFehlerMerken($art, $jetzt);
        }
        return $art;
    }

    private function mailFehlerMerken(string $art, DateTimeImmutable $jetzt): void
    {
        $this->setze('mail_fehler', (string) json_encode(['zeit' => $jetzt->format('Y-m-d H:i:s'), 'art' => $art], JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return array<string,array{zeit:string,bis:string,an:array<string,string>,fehler:string}> Datum des ersten
     *         roten Tages => wann, bis wann die Strecke ging, Stand je Verteiler ('wartet', 'sendet', 'gesendet',
     *         'fehler') und die Art des letzten Fehlers ('' = keiner)
     */
    private function mailGesendetRoh(): array
    {
        $daten = json_decode($this->einstellung('mail_gesendet', '{}'), true);
        $liste = [];
        foreach (is_array($daten) ? $daten : [] as $datum => $eintrag) {
            if (!nb_datum_gueltig((string) $datum) || !is_array($eintrag) || !is_string($eintrag['zeit'] ?? null)
                || !nb_datum_gueltig((string) ($eintrag['bis'] ?? '')) || !is_array($eintrag['an'] ?? null)) {
                continue;
            }
            $an = [];
            foreach ($eintrag['an'] as $wer => $stand) {
                if (isset(Mail::VERTEILER[$wer]) && in_array($stand, ['wartet', 'sendet', 'gesendet', 'fehler'], true)) {
                    $an[(string) $wer] = (string) $stand;
                }
            }
            if ($an === []) {
                continue; // entfallen: der Tag war am Vortag nicht mehr rot
            }
            $liste[(string) $datum] = ['zeit' => $eintrag['zeit'], 'bis' => (string) $eintrag['bis'], 'an' => $an,
                'fehler' => is_string($eintrag['fehler'] ?? null) ? $eintrag['fehler'] : '']
                + (is_string($eintrag['link'] ?? null) ? ['link' => $eintrag['link']] : []);
        }
        ksort($liste);
        return $liste;
    }

    /** @param array{zeit:string,bis:string,an:array<string,string>,fehler:string} $eintrag */
    private function mailGesendetMerken(string $datum, array $eintrag): void
    {
        $liste = $this->mailGesendetRoh();
        $liste[$datum] = $eintrag;
        ksort($liste);
        $this->setze('mail_gesendet', (string) json_encode((object) array_slice($liste, -self::MAIL_DATEN_MAX, null, true), JSON_UNESCAPED_UNICODE));
    }

    /**
     * Der Stand der Mail, zu der $datum gehört (ihr erster Tag bis zu ihrem
     * letzten): wann, an wen mit welchem Ergebnis, der letzte Fehler.
     *
     * @return array{datum:string,zeit:string,bis:string,an:array<string,string>,fehler:string}|null
     */
    public function mailStandAm(string $datum): ?array
    {
        $gefunden = null;
        foreach ($this->mailGesendetRoh() as $von => $eintrag) {
            if ($von <= $datum && $datum <= $eintrag['bis']) {
                $gefunden = ['datum' => $von] + $eintrag; // der neueste Anfang gewinnt
            }
        }
        return $gefunden;
    }

    /** Woran die App den Link einer gesendeten Mail wiedererkennt, ohne ihn zu speichern. */
    private function mailLinkSiegel(string $code): string
    {
        return substr(hash_hmac('sha256', 'mail|' . $code, $this->einstellung('geheim')), 0, 16);
    }

    /**
     * Öffnet der Link, der in dieser gesendeten Mail stand, die Eltern-Seite an $tag? Nicht mehr, wenn der
     * Tag aufgehoben war und der Link inzwischen abgelaufen ist; wird der Tag wieder rot, braucht es eine neue Mail.
     * Ohne gemerkten Link (Mail nur an das Team, ältere Einträge): ja.
     *
     * @param array<string,mixed> $eintrag
     */
    private function mailLinkGilt(array $eintrag, string $tag, DateTimeImmutable $jetzt): bool
    {
        if (!isset($eintrag['link'])) {
            return true;
        }
        $links = $this->elternLinksRoh();
        foreach ($this->linksGueltig($links, $jetzt) as $von => $ende) {
            // Ein beim Aufheben auf später gewanderter Link gilt auch an den Tagen davor (linksGueltig).
            if ($tag <= $ende
                && in_array($eintrag['link'], array_map(fn (string $code): string => $this->mailLinkSiegel($code), self::linkCodes($links[$von])), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * „Link erneuern“ hat Links ersetzt: Den neuen gibt die Leitung selbst weiter, von selbst geht dafür keine Mail raus.
     *
     * @param array<int,string> $alt
     */
    private function mailLinkErsetzt(array $alt, string $neu): void
    {
        $siegel = array_map(fn (string $code): string => $this->mailLinkSiegel($code), $alt);
        $liste = $this->mailGesendetRoh();
        $vorher = $liste;
        foreach ($liste as $von => $eintrag) {
            if (in_array($eintrag['link'] ?? '', $siegel, true)) {
                $liste[$von]['link'] = $this->mailLinkSiegel($neu);
            }
        }
        if ($liste !== $vorher) {
            $this->setze('mail_gesendet', (string) json_encode((object) $liste, JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Wie mailStandAm(), aber null, wenn die Mail gesendet ist und ihr Link an $datum nicht mehr gilt.
     *
     * @return array<string,mixed>|null
     */
    private function mailStandMitLink(string $datum, DateTimeImmutable $jetzt): ?array
    {
        $stand = $this->mailStandAm($datum);
        return $stand !== null && in_array('gesendet', $stand['an'], true) && !$this->mailLinkGilt($stand, $datum, $jetzt) ? null : $stand;
    }

    /**
     * Ist für dieses Datum (oder die Strecke, zu der es gehört) schon eine Mail
     * gesendet, wartet sie oder läuft sie gerade (mailBeiRot schickt dann keine)?
     */
    public function mailSchonAm(string $datum, DateTimeImmutable $jetzt): bool
    {
        $eintrag = $this->mailStandMitLink($datum, $jetzt);
        if ($eintrag === null || in_array('fehler', $eintrag['an'], true)) {
            return false;
        }
        return !in_array('sendet', $eintrag['an'], true) || self::mailLaeuft($eintrag, $jetzt);
    }

    /**
     * Läuft das Senden dieser Mail gerade? Steht sie länger als MAIL_LAEUFT_SEKUNDEN auf „sendet“, ist es abgebrochen.
     *
     * @param array{zeit:string,an:array<string,string>} $eintrag
     */
    private static function mailLaeuft(array $eintrag, DateTimeImmutable $jetzt): bool
    {
        return in_array('sendet', $eintrag['an'], true)
            && $eintrag['zeit'] > $jetzt->modify('-' . self::MAIL_LAEUFT_SEKUNDEN . ' seconds')->format('Y-m-d H:i:s');
    }

    /**
     * Rote Tage, nach roten Strecken getrennt: Ist ein Tag dazwischen aufgehoben, gilt der Link
     * nur bis zur Lücke. Jeder Teil bekommt deshalb seine eigene Mail.
     *
     * @param array<int,string> $rot rote Daten, frühestes zuerst
     * @return array<int,array<int,string>>
     */
    private function mailTeile(array $rot): array
    {
        $teile = [];
        while ($rot !== []) {
            $teil = array_values(array_intersect($rot, $this->rotStrecke($rot[0])));
            $teile[] = $teil;
            $rot = array_values(array_diff($rot, $teil));
        }
        return $teile;
    }

    /**
     * Der erste Tag eines Teils, unter dem noch keine Mail steht; null = alle haben schon eine eigene.
     *
     * @param array<int,string> $teil
     * @param array<string,mixed> $liste mailGesendetRoh()
     */
    private static function mailFreierTag(array $teil, array $liste): ?string
    {
        return array_values(array_diff($teil, array_map('strval', array_keys($liste))))[0] ?? null;
    }

    /**
     * Vor einem neuen Versuch für den roten Tag $datum: Kam die Mail noch bei keinem Verteiler an, nennt sie nur
     * die Tage, die mit $datum noch in einer Strecke rot sind. Spätere Teile hinter einer Lücke warten auf ihren Vortag.
     *
     * @param array{zeit:string,bis:string,an:array<string,string>,fehler:string} $eintrag
     * @return array{0:string,1:array{zeit:string,bis:string,an:array<string,string>,fehler:string}} Datum und Eintrag
     */
    private function mailNurRote(string $von, array $eintrag, string $datum, DateTimeImmutable $jetzt): array
    {
        $rot = $this->roteTageZwischen($von, $eintrag['bis']);
        if (!in_array($datum, $rot, true) || in_array('gesendet', $eintrag['an'], true) || self::mailLaeuft($eintrag, $jetzt)) {
            return [$von, $eintrag];
        }
        $liste = $this->mailGesendetRoh();
        $stand = $liste[$von] ?? null;
        unset($liste[$von]);
        $ergebnis = [$von, $eintrag];
        foreach ($this->mailTeile($rot) as $teil) {
            $frei = self::mailFreierTag($teil, $liste);
            if (in_array($datum, $teil, true)) {
                $ergebnis = [$frei ?? $datum, ['bis' => max($teil)] + $eintrag];
            } elseif ($frei !== null && $stand !== null) {
                $liste[$frei] = ['bis' => max($teil)] + $stand;
                if ($frei > $datum) {
                    $liste[$frei] = ['an' => array_fill_keys($this->mailVerteilerBereit(), 'wartet'), 'fehler' => ''] + $liste[$frei];
                }
            }
        }
        ksort($liste);
        $this->setze('mail_gesendet', (string) json_encode((object) $liste, JSON_UNESCAPED_UNICODE));
        return $ergebnis;
    }

    /**
     * Ein Tag ist auf Rot gesprungen: einmal je Datum die Mail an beide
     * Verteiler, jedem seine eigene (mailRaus; nicht je Bereich), bei einem Zeitraum für $von bis $bis.
     * Ist sie für das Datum (oder die Strecke einer früheren Mail, zu der es
     * gehört) schon gesendet, wartet sie oder läuft sie gerade, passiert
     * nichts; ist sie an einen Verteiler gescheitert, versucht es das nächste
     * Auslösen an diesem Datum für ihn noch einmal (dieselbe Mail; kam sie noch bei niemandem an, nur für die noch roten Tage, mailNurRote). Liegt $von weiter
     * weg als morgen, gibt es noch keinen Link: die Mail wartet (mailNachholen).
     * Gesendet wird außerhalb der Schreibsperre; ein Fehler wirft nicht.
     *
     * @return bool|null null = nichts zu senden (oder wartet), true = an alle gesendet, false = nicht an alle
     */
    public function mailBeiRot(string $von, DateTimeImmutable $jetzt, ?string $bis = null): ?bool
    {
        $verteiler = $this->mailVerteilerBereit();
        if ($verteiler === [] || $this->ampel($von) !== 'rot') {
            return null;
        }
        $bis = $bis === null || $bis < $von ? $von : $bis;
        [, $morgen] = self::heuteMorgen($jetzt);
        $warten = $von > $morgen;
        $schluessel = $von;
        $an = (array) $this->schreiben(function () use ($von, $bis, $verteiler, $warten, $jetzt, &$schluessel): array {
            $this->mailAdresseMerken();
            // Gehört das Datum zur Strecke einer früheren Mail, gilt deren Stand.
            $stand = $this->mailStandMitLink($von, $jetzt);
            $schluessel = $stand['datum'] ?? $von;
            $eintrag = ($stand === null ? null : $this->mailGesendetRoh()[$schluessel] ?? null) ?? ['zeit' => '', 'bis' => $bis, 'an' => [], 'fehler' => ''];
            if (in_array('fehler', $eintrag['an'], true)) {
                [$schluessel, $eintrag] = $this->mailNurRote($schluessel, $eintrag, $von, $jetzt);
            }
            $los = [];
            foreach ($verteiler as $wer) {
                $stand = $eintrag['an'][$wer] ?? null;
                if ($stand === 'gesendet' || $stand === 'wartet' || ($stand === 'sendet' && self::mailLaeuft($eintrag, $jetzt))) {
                    continue;
                }
                $los[] = $wer;
                $eintrag['an'][$wer] = $warten ? 'wartet' : 'sendet';
            }
            if ($los === []) {
                return [];
            }
            $eintrag['zeit'] = $jetzt->format('Y-m-d H:i:s');
            $this->mailGesendetMerken($schluessel, $eintrag);
            return $los;
        });
        if ($an === [] || $warten) {
            return null;
        }
        return $this->mailRaus($schluessel, $von, array_map('strval', $an), $jetzt);
    }

    /** Die Adresse der App aus der Anfrage der Leitung merken (setzeAdresse), für den Link in der Mail. */
    private function mailAdresseMerken(): void
    {
        if ($this->adresse !== '' && $this->einstellung('mail_adresse') !== $this->adresse) {
            $this->setze('mail_adresse', $this->adresse);
        }
    }

    /**
     * mailBeiRot nach dem Auslösen: auch ein unerwarteter Fehler (etwa der
     * Datenbank) hält das Auslösen nicht auf, der Tag ist schon gespeichert.
     */
    private function mailBeiRotSicher(string $von, DateTimeImmutable $jetzt, ?string $bis = null): void
    {
        try {
            $this->mailBeiRot($von, $jetzt, $bis);
        } catch (Throwable $e) {
            error_log('Notbetreuung: Mail bei Rot: ' . get_class($e));
        }
    }

    /**
     * Mails, die auf den Link gewartet haben: ist ihr erster Tag jetzt heute
     * oder morgen, gehen sie raus (Teil von schliessen, also bei jedem Aufruf
     * und mit dem täglichen Lauf). Ist der Tag nicht mehr rot, wartet sie auf
     * den nächsten roten Tag ihrer Strecke; gibt es keinen, entfällt sie.
     */
    public function mailNachholen(DateTimeImmutable $jetzt): void
    {
        [$heute, $morgen] = self::heuteMorgen($jetzt);
        $this->mailUmhaengen($heute, $jetzt);
        $faellig = [];
        foreach ($this->mailGesendetRoh() as $von => $eintrag) {
            // Auch eine, deren Senden abgebrochen ist (Neustart mitten im Senden).
            if ($von <= $morgen && (in_array('wartet', $eintrag['an'], true) || (in_array('sendet', $eintrag['an'], true) && !self::mailLaeuft($eintrag, $jetzt)))) {
                $faellig[] = $von;
            }
        }
        if ($faellig === []) {
            return;
        }
        foreach ($faellig as $von) {
            $an = (array) $this->schreiben(function () use ($von, $heute, $jetzt): array {
                $eintrag = $this->mailGesendetRoh()[$von] ?? null;
                if ($eintrag === null) {
                    return [];
                }
                $rot = $this->roteTageZwischen($von, $eintrag['bis']);
                if (!self::mailLaeuft($eintrag, $jetzt)) {
                    $eintrag['an'] = array_map(static fn (string $stand): string => $stand === 'sendet' ? 'wartet' : $stand, $eintrag['an']); // abgebrochen
                }
                // Ist dazwischen ein Tag aufgehoben, geht diese Mail nur für die Tage bis zur Lücke; der Rest wartet auf seinen Vortag.
                $teile = $von < $heute || ($rot[0] ?? '') !== $von ? [] : $this->mailTeile($rot);
                foreach (array_slice($teile, 1) as $teil) {
                    $rest = $this->mailNochOffen($eintrag['an'], $von, $teil, $jetzt);
                    $frei = self::mailFreierTag($teil, $this->mailGesendetRoh());
                    if ($frei !== null && in_array('wartet', $rest, true)) {
                        $this->mailGesendetMerken($frei, ['bis' => max($teil), 'an' => $rest] + $eintrag);
                    }
                }
                // Zu spät oder nicht mehr rot: diese Mail entfällt.
                $eintrag['an'] = $teile === []
                    ? array_filter($eintrag['an'], static fn (string $stand): bool => $stand !== 'wartet')
                    : $this->mailNochOffen($eintrag['an'], $von, $teile[0], $jetzt);
                $los = array_keys($eintrag['an'], 'wartet', true);
                if ($los !== []) {
                    $eintrag['an'] = array_replace($eintrag['an'], array_fill_keys($los, 'sendet'));
                    $eintrag['bis'] = max($teile[0]);
                    $eintrag['zeit'] = $jetzt->format('Y-m-d H:i:s');
                }
                $this->mailGesendetMerken($von, $eintrag);
                return $los;
            });
            if ($an !== []) {
                $this->mailRaus($von, $von, array_map('strval', $an), $jetzt);
            }
        }
    }

    /**
     * Der Stand je Verteiler für die Tage $tage der Mail $von, ohne die, an die keine mehr rausmuss:
     * der Verteiler ist ausgetragen, oder er hat für alle diese Tage schon eine andere Mail.
     *
     * @param array<string,string> $an
     * @param array<int,string> $tage
     * @return array<string,string>
     */
    private function mailNochOffen(array $an, string $von, array $tage, DateTimeImmutable $jetzt): array
    {
        return array_filter($an, function (string $stand, string $wer) use ($von, $tage, $jetzt): bool {
            return $stand !== 'wartet' || ($this->mailBereit($wer) && !$this->mailDecktAb($wer, $von, $tage, $jetzt));
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Hat der Verteiler $wer für alle Tage in $tage schon eine andere Mail als die von $ohne?
     *
     * @param array<int,string> $tage
     */
    private function mailDecktAb(string $wer, string $ohne, array $tage, DateTimeImmutable $jetzt): bool
    {
        foreach ($this->mailGesendetRoh() as $von => $eintrag) {
            if ((string) $von !== $ohne && ($eintrag['an'][$wer] ?? '') === 'gesendet' && $tage !== [] && $von <= min($tage) && max($tage) <= $eintrag['bis']
                && $this->mailLinkGilt($eintrag, min($tage), $jetzt)) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int,string> die roten Daten von $von bis $bis, frühestes zuerst */
    private function roteTageZwischen(string $von, string $bis): array
    {
        return array_map('strval', array_column(
            $this->alle('SELECT DISTINCT datum FROM tage WHERE datum BETWEEN ? AND ? ORDER BY datum', [$von, $bis]),
            'datum'
        ));
    }

    /**
     * Wartende Mails, deren erster Tag aufgehoben oder schon vorbei ist,
     * stehen danach unter dem nächsten roten Tag ihrer Strecke ab heute und
     * gehen an dessen Vortag raus. Ohne einen solchen Tag bleibt der Eintrag
     * (mailNachholen lässt die Mail dann entfallen).
     */
    private function mailUmhaengen(string $heute, DateTimeImmutable $jetzt): void
    {
        $ziel = function (string $von, array $eintrag) use ($heute, $jetzt): ?string {
            // Auch eine, deren Senden abgebrochen ist (mailNachholen sendet sie dann).
            if (!in_array('wartet', $eintrag['an'], true) && (!in_array('sendet', $eintrag['an'], true) || self::mailLaeuft($eintrag, $jetzt))) {
                return null;
            }
            $rot = $this->roteTageZwischen(max($von, $heute), $eintrag['bis']);
            if ($rot === [] || $rot[0] === $von) {
                return null;
            }
            // Steht unter dem nächsten roten Tag schon eine eigene Mail, gilt diese für den ersten danach ohne eigene.
            $frei = array_values(array_diff($rot, array_map('strval', array_keys($this->mailGesendetRoh()))));
            return $frei[0] ?? $rot[0];
        };
        foreach ($this->mailGesendetRoh() as $von => $eintrag) {
            if ($ziel((string) $von, $eintrag) === null) {
                continue;
            }
            $this->schreiben(function () use ($von, $ziel): void {
                $liste = $this->mailGesendetRoh();
                $neu = isset($liste[$von]) ? $ziel((string) $von, $liste[$von]) : null;
                if ($neu === null) {
                    return;
                }
                // Haben alle übrigen Tage schon eine eigene Mail, bleibt es bei denen.
                $liste += [$neu => $liste[$von]];
                unset($liste[$von]);
                ksort($liste);
                $this->setze('mail_gesendet', (string) json_encode((object) $liste, JSON_UNESCAPED_UNICODE));
            });
        }
    }

    /**
     * Die Leitung drückt auf der Seite „Tag“ beim Link für $datum (heute oder
     * morgen) „Nochmal senden“: dieselbe feste Mail noch einmal (siehe mailNurRote), jedem
     * Verteiler seine eigene (mailRaus). Ist sie an
     * einen Verteiler gescheitert, nur an den (die anderen haben sie schon),
     * sonst an alle. Scheitert es, wirft es einen Hinweis.
     */
    public function mailNochmal(string $datum, DateTimeImmutable $jetzt): void
    {
        [$heute, $morgen] = self::heuteMorgen($jetzt);
        if ($datum !== $heute && $datum !== $morgen) {
            throw new Hinweis('Dieser Link gilt nicht mehr. Lade die Seite bitte neu.');
        }
        $verteiler = $this->mailVerteilerBereit();
        if ($verteiler === []) {
            throw new Hinweis('Es ist kein Verteiler eingetragen. Das machst du unter Einstellungen, Karte „Mail“.');
        }
        if ($this->ampel($datum) !== 'rot') {
            throw new Hinweis('An diesem Tag ist keine Notbetreuung ausgelöst. Die Mail geht nur bei Rot raus.');
        }
        $stand = $this->mailStandAm($datum);
        $von = $stand['datum'] ?? $datum;
        $an = (array) $this->schreiben(function () use (&$von, $datum, $verteiler, $jetzt): array {
            $this->mailAdresseMerken();
            $strecke = $this->rotStrecke($datum);
            $eintrag = $this->mailGesendetRoh()[$von]
                ?? ['zeit' => '', 'bis' => (string) ($strecke[count($strecke) - 1] ?? $datum), 'an' => [], 'fehler' => ''];
            if (self::mailLaeuft($eintrag, $jetzt)) {
                throw new Hinweis('Die Mail wird gerade gesendet. Lade die Seite gleich noch einmal.');
            }
            [$von, $eintrag] = $this->mailNurRote($von, $eintrag, $datum, $jetzt);
            $offen = array_values(array_filter($verteiler, static function (string $wer) use ($eintrag): bool {
                return in_array($eintrag['an'][$wer] ?? '', ['fehler', 'wartet', 'sendet'], true); // „sendet“: abgebrochen
            }));
            $los = $offen !== [] ? $offen : $verteiler;
            foreach ($los as $wer) {
                $eintrag['an'][$wer] = 'sendet';
            }
            $eintrag['zeit'] = $jetzt->format('Y-m-d H:i:s');
            $this->mailGesendetMerken($von, $eintrag);
            $this->technikVermerken('mail_nochmal', $jetzt);
            return $los;
        });
        if ($this->mailRaus($von, $datum, array_map('strval', $an), $jetzt) !== true) {
            throw new Hinweis('Die Mail ist nicht an alle gesendet. Den Fehler siehst du oben bei der Mail. Versuch es später noch einmal oder schick den Link selbst.');
        }
    }

    /**
     * Link und Satz davor in der Mail an den Verteiler $wer: die Eltern
     * bekommen ihren Link für $linkDatum, das Team nie diesen (mit ihm ändert
     * man Plätze), sondern den Team-Link (nur zum Lesen) mit einem festen
     * Satz davor; ohne Team-Link keinen Link, nur einen Satz.
     *
     * @return array{0:string,1:string} [Link, Satz davor]
     */
    private function mailLinkFuer(string $wer, string $adresse, string $linkDatum, DateTimeImmutable $jetzt): array
    {
        if ($wer !== 'team') {
            return [$adresse . '/l/' . self::linkAnzeige($this->elternLink($linkDatum, $jetzt)), ''];
        }
        $code = $this->teamLink();
        return $code === null ? ['', Mail::TEAM_OHNE_LINK_SATZ] : [$adresse . '/team/' . $code, Mail::TEAM_LINK_SATZ];
    }

    /**
     * Schickt die Mail für den Eintrag $von an die Verteiler $an, jedem seine
     * eigene (mailLinkFuer: die Eltern mit ihrem Link für $linkDatum, heute
     * oder morgen, das Team ohne ihn), und merkt sich je Verteiler das
     * Ergebnis. Den Anfang der Adresse nimmt sie aus mail_adresse.
     *
     * @param array<int,string> $an
     * @return bool true = an alle gesendet
     */
    private function mailRaus(string $von, string $linkDatum, array $an, DateTimeImmutable $jetzt): bool
    {
        $eintrag = $this->mailGesendetRoh()[$von] ?? ['zeit' => '', 'bis' => $von, 'an' => [], 'fehler' => ''];
        $adresse = $this->einstellung('mail_adresse');
        $mails = [];
        $fehler = null;
        if (preg_match('#^https?://[^/\s]+$#', $adresse) !== 1) {
            $fehler = 'Adresse der App unbekannt';
            $this->mailFehlerMerken($fehler, $jetzt);
        } else {
            try {
                foreach ($an as $wer) {
                    [$link, $satz] = $this->mailLinkFuer($wer, $adresse, $linkDatum, $jetzt);
                    $mails[$wer] = $this->mailEntwurf($von, $link, $eintrag['bis'], $linkDatum, $satz);
                }
            } catch (Throwable $e) {
                $mails = [];
                $fehler = 'Mail ließ sich nicht bauen';
                $this->mailFehlerMerken($fehler, $jetzt);
            }
        }
        $ergebnis = [];
        foreach ($an as $wer) {
            $mail = $mails[$wer] ?? null;
            $art = $mail === null ? $fehler : $this->mailSendenRoh($this->mailVerteiler($wer), $mail['betreff'], $mail['text'], $jetzt, $mail['html']);
            $ergebnis[$wer] = $art;
            $this->technikVermerken($art === null ? 'mail_' . $wer : 'mail_' . $wer . '_fehler', $jetzt);
        }
        $this->schreiben(function () use ($von, $linkDatum, $ergebnis, $jetzt): void {
            $eintrag = $this->mailGesendetRoh()[$von] ?? ['zeit' => '', 'bis' => $von, 'an' => [], 'fehler' => ''];
            $eintrag['zeit'] = $jetzt->format('Y-m-d H:i:s');
            $eintrag['fehler'] = '';
            foreach ($ergebnis as $wer => $art) {
                $eintrag['an'][$wer] = $art === null ? 'gesendet' : 'fehler';
                if ($art !== null) {
                    $eintrag['fehler'] = $art;
                } elseif ($wer === 'eltern') {
                    $eintrag['link'] = $this->mailLinkSiegel($this->elternLink($linkDatum, $jetzt));
                }
            }
            if (in_array('fehler', $eintrag['an'], true) && $eintrag['fehler'] === '') {
                $eintrag['fehler'] = (string) ($this->mailLetzterFehler()['art'] ?? 'Fehler beim Senden');
            }
            $this->mailGesendetMerken($von, $eintrag);
        });
        return !in_array(false, array_map('is_null', $ergebnis), true);
    }

    /** Probe der Technik: eine kurze Mail an die Absender-Adresse der Leitung. */
    public function mailProbe(DateTimeImmutable $jetzt): void
    {
        if (!$this->mailEingerichtet()) {
            throw new Hinweis('Trag bitte zuerst den Server ein.');
        }
        if ($this->mailAbsender() === '') {
            throw new Hinweis('Die Probe geht an die Absender-Adresse der Leitung. Die hat sie noch nicht eingetragen.');
        }
        $art = $this->mailSendenRoh($this->mailAbsender(), 'Probe der Notbetreuung',
            "Diese Mail ist eine Probe aus dem Bereich der Technik.\n\nKommt sie an, klappt das Senden an die Verteiler.", $jetzt);
        if ($art !== null) {
            throw new Hinweis('Die Probe ist nicht gesendet: ' . $art . '.');
        }
        $this->technikVermerken('mail_probe', $jetzt);
    }

    /** @return array{zeit:string,art:string}|null der letzte Fehler beim Senden */
    public function mailLetzterFehler(): ?array
    {
        $daten = json_decode($this->einstellung('mail_fehler', ''), true);
        if (!is_array($daten) || !is_string($daten['zeit'] ?? null) || !is_string($daten['art'] ?? null)) {
            return null;
        }
        return ['zeit' => $daten['zeit'], 'art' => $daten['art']];
    }

    /** @return array<int,array{zeit:string,was:string}> die letzten Mails an die Verteiler, neueste zuerst */
    public function mailVerlauf(int $hoechstens = 3): array
    {
        $liste = array_values(array_filter($this->technikVerlauf(self::TECHNIK_VERLAUF_MAX), static function (array $eintrag): bool {
            return in_array($eintrag['was'], ['mail_eltern', 'mail_team', 'mail_eltern_fehler', 'mail_team_fehler'], true);
        }));
        return array_slice($liste, 0, $hoechstens);
    }
}
