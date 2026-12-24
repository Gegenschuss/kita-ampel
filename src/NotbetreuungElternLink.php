<?php
// Link für die Eltern und Team-Link: ein Teil der Klasse Notbetreuung, als Trait eingebunden (use NotbetreuungElternLink).
// Die Konstanten dazu stehen in der Klasse (src/Notbetreuung.php).

declare(strict_types=1);

trait NotbetreuungElternLink
{
    // ------------------------------------------- Link für die Eltern
    //
    // Die Eltern-Seite öffnet sich nur mit dem Link des Tages: /l/ + acht
    // Zeichen. Jeder Link gehört zu einem Kalendertag (Zeitzone der App) und
    // gilt bis 24 Uhr dieses Tages, in einer roten Strecke länger (siehe unten).
    // Es gelten der von heute und, sobald erzeugt, der von morgen, dazu Links,
    // die beim Aufheben auf spätere Tage gewandert sind. Die Links stehen als eine Zeile
    // bei den Einstellungen ('eltern_links', {"2026-12-02": "…", "2026-12-03": "…"}),
    // im Klartext, weil die Leitung sie wieder sehen und kopieren muss. Ältere
    // Links werden beim nächsten Schreiben überschrieben. Kein Umbau der
    // Datenbank: ältere Stände der App lassen die Zeile links liegen.
    //
    // Ein Gerät merkt sich den Zugang mit einem gesiegelten Wert (Datum + HMAC
    // über Datum und Link mit dem Geheimnis der App), nicht mit dem Link selbst.
    // Wird der Link erneuert, passt das Siegel nicht mehr.
    //
    // Unter einem Datum können zwei Links stehen, mit Leerzeichen getrennt (linksNachziehen):
    // es gelten beide, gezeigt und verschickt wird der erste.

    /** @return array<string,string> Datum => Link oder Links (nur gut geformte Einträge) */
    private function elternLinksRoh(): array
    {
        $daten = json_decode($this->einstellung('eltern_links', '{}'), true);
        $links = [];
        foreach (is_array($daten) ? $daten : [] as $datum => $code) {
            if (is_string($datum) && nb_datum_gueltig($datum) && is_string($code)
                && array_filter(self::linkCodes($code), static fn (string $c): bool => self::linkNormal($c) !== $c) === []) {
                $links[$datum] = $code;
            }
        }
        return $links;
    }

    /** @return array<int,string> die Links eines Eintrags, der gezeigte zuerst */
    private static function linkCodes(string $eintrag): array
    {
        return explode(' ', $eintrag);
    }

    /** @return array{0:string,1:string} heute und morgen in der Zeitzone von $jetzt (der App) */
    private static function heuteMorgen(DateTimeImmutable $jetzt): array
    {
        $heute = $jetzt->format('Y-m-d');
        return [$heute, nb_tag_weiter($heute, 1)];
    }

    /** Ein neuer Link aus der sicheren Zufallsquelle: jedes Zeichen gleich wahrscheinlich, unabhängig von allem anderen. */
    public static function linkErzeugen(): string
    {
        $hoechstes = strlen(self::LINK_ZEICHEN) - 1;
        $code = '';
        for ($i = 0; $i < self::LINK_LAENGE; $i++) {
            $code .= self::LINK_ZEICHEN[random_int(0, $hoechstes)];
        }
        return $code;
    }

    /**
     * Eine Eingabe in die gespeicherte Form bringen: Groß- und Kleinschreibung,
     * Bindestriche und Leerzeichen sind egal. null, wenn es kein Link sein kann.
     */
    public static function linkNormal(string $roh): ?string
    {
        if (strlen($roh) > 40) {
            return null;
        }
        $code = strtoupper(str_replace(['-', ' '], '', $roh));
        return preg_match('/^[' . self::LINK_ZEICHEN . ']{' . self::LINK_LAENGE . '}$/', $code) === 1 ? $code : null;
    }

    /** Zum Anzeigen: zwei Vierer-Gruppen mit Bindestrich. */
    public static function linkAnzeige(string $code): string
    {
        return substr($code, 0, 4) . '-' . substr($code, 4);
    }

    /** 24 Uhr am Ende von $datum in der Zeitzone $zone, als Zeitstempel (auch an Tagen mit Zeitumstellung). */
    public static function tagesEnde(string $datum, DateTimeZone $zone): int
    {
        $ende = DateTimeImmutable::createFromFormat('!Y-m-d', nb_tag_weiter($datum, 1), $zone);
        if ($ende === false) {
            throw new InvalidArgumentException('Ungültiges Datum');
        }
        return $ende->getTimestamp();
    }

    // Rote Strecke: Tage hintereinander, an denen mindestens ein Bereich rot
    // ist; Samstag und Sonntag dazwischen unterbrechen sie nicht. Ein Link
    // gilt bis 24 Uhr des letzten Tages der Strecke, zu der sein Tag gehört,
    // sonst wie bisher bis 24 Uhr seines Tages. Das wird bei jedem Aufruf aus
    // den roten Tagen berechnet: Aufheben verkürzt sofort, ein neuer roter Tag
    // verlängert. Gespeichert bleibt nur Datum => Link oder zwei Links (eltern_links).
    //
    // Hebt die Leitung einen roten Tag am Anfang oder in der Mitte einer
    // Strecke auf, wandert der Link mit: derselbe Link steht dann zusätzlich
    // unter dem ersten roten Tag, den er vorher abgedeckt hat und jetzt nicht
    // mehr abdecken würde (linksNachziehen). So entsteht kein neuer Link, und
    // er gilt nie länger als vorher. Geräte kommen mit ihrem Siegel weiter
    // hinein (elternZugangGilt); „Link erneuern“ ersetzt ihn unter allen Daten.

    /** @return array<string,bool> die roten Daten ab $ab; mit $bereich nur die dieses Bereichs */
    private function roteDatenAb(string $ab, ?string $bereich = null): array
    {
        $rot = [];
        $zeilen = $bereich === null
            ? $this->alle('SELECT DISTINCT datum FROM tage WHERE datum >= ?', [$ab])
            : $this->alle('SELECT DISTINCT datum FROM tage WHERE datum >= ? AND bereich = ?', [$ab, $bereich]);
        foreach ($zeilen as $zeile) {
            $rot[(string) $zeile['datum']] = true;
        }
        return $rot;
    }

    /**
     * Der nächste rote Tag von $tag aus in Richtung $schritt (+1 vorwärts, -1
     * rückwärts); ein freier Samstag oder Sonntag dazwischen wird übersprungen.
     * null, wenn der nächste Werktag nicht rot ist: dort endet die Strecke.
     *
     * @param array<string,bool> $rot die roten Daten
     */
    private static function naechsterRoterTag(string $tag, array $rot, int $schritt): ?string
    {
        $naechster = nb_tag_weiter($tag, $schritt);
        while (self::istWochenende($naechster) && !isset($rot[$naechster])) {
            $naechster = nb_tag_weiter($naechster, $schritt);
        }
        return isset($rot[$naechster]) ? $naechster : null;
    }

    /**
     * Der letzte Tag der roten Strecke, zu der $datum gehört; $datum selbst,
     * wenn es zu keiner Strecke gehört.
     *
     * @param array<string,bool> $rot die roten Daten (mindestens ab dem Tag vor $datum)
     */
    private static function streckenEnde(string $datum, array $rot): string
    {
        $tag = $datum;
        if (!isset($rot[$tag])) {
            // Ein freier Samstag oder Sonntag gehört dazu, wenn davor und danach Rot ist.
            if (!self::istWochenende($tag)) {
                return $datum;
            }
            $nach = self::naechsterRoterTag($tag, $rot, 1);
            if (self::naechsterRoterTag($tag, $rot, -1) === null || $nach === null) {
                return $datum;
            }
            $tag = $nach;
        }
        for ($i = 0; $i < 800; $i++) {
            $naechster = self::naechsterRoterTag($tag, $rot, 1);
            if ($naechster === null) {
                break;
            }
            $tag = $naechster;
        }
        return $tag;
    }

    /**
     * Die roten Daten der Strecke, zu der der rote Tag $datum gehört, aufsteigend
     * (dieselbe Regel wie für den Link: Samstag und Sonntag dazwischen
     * unterbrechen nicht). Nur $datum, wenn davor und danach kein roter Tag
     * anschließt; leer, wenn $datum selbst nicht rot ist (auch ein freier
     * Samstag oder Sonntag mitten in einer Strecke).
     *
     * Ohne $bereich zählt jeder rote Tag (Link der Eltern, Kommentare); mit
     * $bereich nur die roten Tage dieses Bereichs (Vergabe der freien Plätze).
     *
     * @return list<string>
     */
    public function rotStrecke(string $datum, ?string $bereich = null): array
    {
        $rot = $this->roteDatenAb('', $bereich);
        if (!isset($rot[$datum])) {
            return [];
        }
        $strecke = [$datum];
        foreach ([-1, 1] as $schritt) {
            $tag = $datum;
            for ($i = 0; $i < 800; $i++) {
                $naechster = self::naechsterRoterTag($tag, $rot, $schritt);
                if ($naechster === null) {
                    break;
                }
                $strecke[] = $naechster;
                $tag = $naechster;
            }
        }
        sort($strecke);
        return $strecke;
    }

    /**
     * Bis zu welchem Tag (24 Uhr) gilt der Link, der zu $datum gehört? Das
     * Ende der roten Strecke, sonst $datum selbst. Stehen dort zwei Links, sagt $roh, welcher gemeint ist (sonst der gezeigte).
     */
    public function elternLinkGiltBis(string $datum, ?string $roh = null): string
    {
        $rot = $this->roteDatenAb(nb_tag_weiter($datum, -3));
        $ende = self::streckenEnde($datum, $rot);
        // Ist der Link beim Aufheben auf spätere Tage gewandert, gilt er bis zu deren Ende.
        $links = $this->elternLinksRoh();
        $code = isset($links[$datum]) ? self::linkGemeint($links[$datum], $roh) : '';
        foreach ($links as $von => $codes) {
            if ($von > $datum && in_array($code, self::linkCodes($codes), true)) {
                $ende = max($ende, self::streckenEnde($von, $rot));
            }
        }
        return $ende;
    }

    /** Der Link $roh, wenn er in dem Eintrag steht, sonst der gezeigte. */
    private static function linkGemeint(string $eintrag, ?string $roh): string
    {
        $codes = self::linkCodes($eintrag);
        $code = $roh === null ? null : self::linkNormal($roh);
        return in_array($code, $codes, true) ? (string) $code : $codes[0];
    }

    /**
     * Diese Links und alle, die irgendwo neben einem von ihnen stehen: „Link erneuern“ ersetzt sie zusammen.
     *
     * @param array<string,string> $links
     * @param array<int,string> $codes
     * @return array<int,string>
     */
    private static function linkPartner(array $links, array $codes): array
    {
        do {
            $vorher = count($codes);
            foreach ($links as $eintrag) {
                if (array_intersect(self::linkCodes($eintrag), $codes) !== []) {
                    $codes = array_values(array_unique(array_merge($codes, self::linkCodes($eintrag))));
                }
            }
        } while (count($codes) > $vorher);
        return $codes;
    }

    /** Bis zu welchem Tag gälten die Links noch, die „Link erneuern“ für $datum (heute oder morgen) ersetzt? */
    public function elternLinkErneuernTrifftBis(string $datum, DateTimeImmutable $jetzt): string
    {
        $links = $this->elternLinksRoh();
        $codes = $this->linkWirdErsetzt($links, $datum, $jetzt, true)[2];
        $ende = $datum;
        foreach ($this->linksGueltig($links, $jetzt) as $tag => $bis) {
            if (array_intersect(self::linkCodes($links[$tag]), $codes) !== []) {
                $ende = max($ende, $bis);
            }
        }
        return $ende;
    }

    /**
     * Welche roten Tage deckt jeder gespeicherte Link ab (von seinem Tag bis
     * zum Ende seiner Strecke)?
     *
     * @param array<string,string> $links
     * @param array<string,bool> $rot
     * @return array<string,array<string,bool>> Link => rote Daten
     */
    private static function linkAbdeckung(array $links, array $rot): array
    {
        $abdeckung = [];
        foreach ($links as $von => $codes) {
            $ende = self::streckenEnde($von, $rot);
            foreach (array_keys($rot) as $tag) {
                foreach ($von <= $tag && $tag <= $ende ? self::linkCodes($codes) : [] as $code) {
                    $abdeckung[$code][$tag] = true;
                }
            }
        }
        return $abdeckung;
    }

    /** @return array<string,array<string,bool>> die Abdeckung der gespeicherten Links nach dem jetzigen Stand der roten Tage */
    private function linkAbdeckungJetzt(): array
    {
        $links = $this->elternLinksRoh();
        if ($links === []) {
            return [];
        }
        return self::linkAbdeckung($links, $this->roteDatenAb(nb_tag_weiter((string) min(array_keys($links)), -3)));
    }

    /**
     * Nach dem Aufheben (in derselben Schreibsperre): Ein roter Tag, den ein
     * Link vorher abgedeckt hat und jetzt nicht mehr, bekommt denselben Link
     * (der früheste solche Tag; der deckt den Rest seiner Strecke mit ab). Steht
     * dort schon ein anderer Link, gelten beide: jeder kann in einer Mail stehen.
     * Vorn (gezeigt) steht der mit dem früheren Tag. Kein neuer Link; der
     * Link gilt dadurch nie länger als vorher.
     *
     * @param array<string,array<string,bool>> $vorher linkAbdeckungJetzt() vor dem Aufheben
     */
    private function linksNachziehen(array $vorher): void
    {
        $links = $this->elternLinksRoh();
        if ($links === [] || $vorher === []) {
            return;
        }
        $rot = $this->roteDatenAb(nb_tag_weiter((string) min(array_keys($links)), -3));
        $neu = $links;
        $abdeckung = self::linkAbdeckung($neu, $rot);
        $ersterTag = [];
        foreach ($links as $von => $codes) {
            foreach (self::linkCodes($codes) as $code) {
                $ersterTag[$code] = $ersterTag[$code] ?? $von;
            }
        }
        foreach ($vorher as $code => $tage) {
            $tage = array_keys($tage);
            sort($tage);
            foreach ($tage as $tag) {
                if (!isset($rot[$tag]) || isset($abdeckung[$code][$tag])) {
                    continue;
                }
                $codes = isset($neu[$tag]) ? self::linkCodes($neu[$tag]) : [];
                $codes[] = (string) $code;
                usort($codes, static fn (string $a, string $b): int => $ersterTag[$a] <=> $ersterTag[$b]);
                $neu[$tag] = implode(' ', $codes);
                $abdeckung = self::linkAbdeckung($neu, $rot);
            }
        }
        if ($neu !== $links) {
            ksort($neu);
            $this->setze('eltern_links', (string) json_encode($neu));
        }
    }

    /**
     * Die gespeicherten Links, die jetzt gelten (Datum des Links => letzter Tag).
     *
     * @param array<string,string> $links
     * @return array<string,string>
     */
    private function linksGueltig(array $links, DateTimeImmutable $jetzt): array
    {
        [$heute] = self::heuteMorgen($jetzt);
        if ($links === []) {
            return [];
        }
        $rot = $this->roteDatenAb(nb_tag_weiter((string) min(array_keys($links)), -3));
        $gueltig = [];
        foreach (array_keys($links) as $datum) {
            $ende = self::streckenEnde($datum, $rot);
            // Unter einem späteren Tag als morgen steht nur ein Link, der beim Aufheben dorthin gewandert ist:
            // er gilt auch an den Tagen davor weiter, und „Link erneuern“ ersetzt ihn mit.
            if ($ende >= $heute) {
                $gueltig[$datum] = $ende;
            }
        }
        return $gueltig;
    }

    /**
     * Das Datum des gespeicherten Links, der $datum mit abdeckt (derselbe Tag
     * oder dieselbe rote Strecke), der früheste; null = keiner.
     *
     * @param array<string,string> $links
     */
    private function linkFuer(array $links, string $datum, DateTimeImmutable $jetzt): ?string
    {
        foreach ($this->linksGueltig($links, $jetzt) as $von => $ende) {
            if ($von <= $datum && $datum <= $ende) {
                return $von;
            }
        }
        return null;
    }

    /**
     * Der Link für heute oder morgen; fehlt er, entsteht er jetzt (die Leitung
     * öffnet ihre Karte). Für andere Tage gibt es keinen Link. Liegt morgen in
     * derselben roten Strecke wie heute, ist es derselbe Link.
     */
    public function elternLink(string $datum, DateTimeImmutable $jetzt): string
    {
        [$heute, $morgen] = self::heuteMorgen($jetzt);
        if ($datum !== $heute && $datum !== $morgen) {
            throw new InvalidArgumentException('Einen Link gibt es nur für heute und morgen.');
        }
        $links = $this->elternLinksRoh();
        $von = $this->linkFuer($links, $datum, $jetzt);
        if ($von !== null) {
            return self::linkCodes($links[$von])[0];
        }
        return (string) $this->schreiben(function () use ($datum, $jetzt): string {
            $links = $this->elternLinksRoh(); // in der Schreibsperre noch einmal: zwei Aufrufe zugleich erzeugen nur einen Link
            $von = $this->linkFuer($links, $datum, $jetzt);
            if ($von !== null) {
                return self::linkCodes($links[$von])[0];
            }
            return $this->linkNeuSetzen($links, $datum, $jetzt);
        });
    }

    /**
     * Was linkNeuSetzen() ersetzt.
     *
     * @param array<string,string> $links
     * @return array{0:string,1:array<string,bool>,2:array<int,string>} Datum für den neuen Link, ersetzte Einträge, ersetzte Links
     */
    private function linkWirdErsetzt(array $links, string $datum, DateTimeImmutable $jetzt, bool $ganzeStrecke): array
    {
        $alt = [];
        $ersetzt = [];
        $ziel = $datum;
        foreach ($this->linksGueltig($links, $jetzt) as $von => $ende) {
            $strecke = $ganzeStrecke ? $this->rotStrecke($von) : [];
            if ($ganzeStrecke && $strecke === []) {
                $strecke = $this->rotStrecke($ende); // ein freier Samstag oder Sonntag in der Strecke
            }
            $beruehrt = $strecke !== [] && $strecke[0] <= $datum && $datum <= $ende;
            if (($von <= $datum && $datum <= $ende) || $beruehrt) {
                $ziel = min($ziel, $von);
                $alt = array_values(array_unique(array_merge($alt, self::linkCodes($links[$von]))));
                $ersetzt[$von] = true;
            }
        }
        // Steht ein ersetzter Link anderswo neben einem zweiten, geht auch der mit: die Karte zeigt ihn nicht mehr.
        $alt = self::linkPartner($links, $alt);
        return [$ziel, $ersetzt, $alt];
    }

    /**
     * Einen neuen Link für $datum speichern und zurückgeben. Er ersetzt die
     * Links, die $datum abdecken (dieselbe rote Strecke), und steht unter dem
     * frühesten ihrer Daten; ist ein ersetzter Link beim Aufheben auf spätere
     * Tage gewandert, steht dort jetzt der neue. Behalten werden nur andere
     * Links, die noch gelten oder auf einen späteren Tag gewandert sind;
     * alles Ältere wird überschrieben.
     *
     * Mit $ganzeStrecke („Link erneuern“) ersetzt er jeden gültigen Link, dessen
     * rote Strecke $datum berührt, auch einen, der unter einem späteren Tag
     * der Strecke steht (die Strecke ist nach vorne gewachsen).
     *
     * @param array<string,string> $links
     */
    private function linkNeuSetzen(array $links, string $datum, DateTimeImmutable $jetzt, bool $ganzeStrecke = false): string
    {
        [$ziel, $ersetzt, $alt] = $this->linkWirdErsetzt($links, $datum, $jetzt, $ganzeStrecke);
        do {
            $neu = self::linkErzeugen();
        } while (in_array($neu, self::linkCodes(implode(' ', $links)), true)); // nie gleich einem anderen oder dem bisherigen Link
        $heute = $jetzt->format('Y-m-d');
        $behalten = [];
        if ($links !== []) {
            $rot = $this->roteDatenAb(nb_tag_weiter((string) min(array_keys($links)), -3));
            foreach ($links as $von => $codes) {
                if (isset($ersetzt[$von]) || self::streckenEnde($von, $rot) < $heute) {
                    continue; // ersetzt (der neue steht unter $ziel) oder abgelaufen
                }
                $behalten[$von] = array_intersect(self::linkCodes($codes), $alt) !== [] ? $neu : $codes;
            }
        }
        $behalten[$ziel] = $neu;
        ksort($behalten);
        $this->mailLinkErsetzt($alt, $neu);
        $this->setze('eltern_links', (string) json_encode($behalten));
        return $neu;
    }

    /**
     * Neuer Link für heute oder morgen (bei einer roten Strecke für ihren
     * Rest). Der alte gilt sofort nicht mehr, auch nicht auf Geräten, die ihn
     * schon geöffnet hatten. Steht im Verlauf (ohne Link).
     */
    public function elternLinkErneuern(string $datum, DateTimeImmutable $jetzt): string
    {
        [$heute, $morgen] = self::heuteMorgen($jetzt);
        if ($datum !== $heute && $datum !== $morgen) {
            throw new Hinweis('Einen Link gibt es nur für heute und morgen.');
        }
        return (string) $this->schreiben(function () use ($datum, $jetzt): string {
            $neu = $this->linkNeuSetzen($this->elternLinksRoh(), $datum, $jetzt, true);
            $verlauf = $this->linkVerlaufRoh();
            $verlauf[] = ['zeit' => $jetzt->format('Y-m-d H:i:s'), 'datum' => $datum];
            $this->setze('eltern_link_verlauf', (string) json_encode(array_slice($verlauf, -self::LINK_VERLAUF_MAX)));
            return $neu;
        });
    }

    /**
     * Gespeicherte Links entfernen, deren Strecke vor heute endet (in einer
     * Schreibsperre). Beim Schließen eines Tages und bevor ein neuer roter Tag
     * entsteht: ein abgelaufener Link wird so nie wieder gültig, auch nicht auf
     * Geräten mit Siegel, wenn später ein roter Tag an seine Strecke anschließt.
     */
    private function linksAbgelaufenEntfernen(DateTimeImmutable $jetzt): void
    {
        $links = $this->elternLinksRoh();
        if ($links === []) {
            return;
        }
        $heute = $jetzt->format('Y-m-d');
        $rot = $this->roteDatenAb(nb_tag_weiter((string) min(array_keys($links)), -3));
        $bleibt = [];
        foreach ($links as $von => $code) {
            if (self::streckenEnde($von, $rot) >= $heute) {
                $bleibt[$von] = $code;
            }
        }
        if (count($bleibt) !== count($links)) {
            $this->setze('eltern_links', (string) json_encode($bleibt === [] ? new stdClass() : $bleibt));
        }
    }

    /**
     * Zu welchem Tag gehört dieser Link, wenn er jetzt gilt? null = er gilt
     * nicht (falsch, abgelaufen oder erneuert; nach außen ist das dasselbe).
     * Verglichen wird mit hash_equals, für jeden Link, der gerade gilt.
     */
    public function elternLinkPruefen(string $roh, DateTimeImmutable $jetzt): ?string
    {
        $code = self::linkNormal($roh) ?? '';
        $links = $this->elternLinksRoh();
        $treffer = null;
        foreach (array_keys($this->linksGueltig($links, $jetzt)) as $datum) {
            foreach (self::linkCodes($links[$datum]) as $gilt) {
                if ($code !== '' && hash_equals($gilt, $code) && $treffer === null) {
                    $treffer = $datum; // derselbe Link unter zwei Daten (gewandert): der früheste
                }
            }
        }
        return $treffer;
    }

    private function zugangSiegel(string $datum, string $code): string
    {
        return hash_hmac('sha256', 'elternlink|' . $datum . '|' . $code, $this->einstellung('geheim'));
    }

    /** Passt das Siegel von $datum zu einem der Links eines Eintrags? */
    private function siegelPasst(string $datum, string $eintrag, string $siegel): bool
    {
        $passt = false;
        foreach (self::linkCodes($eintrag) as $code) {
            $passt = hash_equals($this->zugangSiegel($datum, $code), $siegel) || $passt;
        }
        return $passt;
    }

    /** Der Wert, den sich ein Gerät nach dem Öffnen des Links $roh von $datum merkt. Enthält den Link nicht. */
    public function elternZugang(string $datum, ?string $roh = null): string
    {
        $links = $this->elternLinksRoh();
        if (!isset($links[$datum])) {
            throw new InvalidArgumentException('Für diesen Tag gibt es keinen Link.');
        }
        return $datum . '.' . $this->zugangSiegel($datum, self::linkGemeint($links[$datum], $roh));
    }

    /**
     * Das Datum des Links, der jetzt für $datum (heute oder morgen) gilt;
     * null = keiner. Für das Gerät der Leitung („Eltern-Seite öffnen“).
     */
    public function elternLinkDatum(string $datum, DateTimeImmutable $jetzt): ?string
    {
        return $this->linkFuer($this->elternLinksRoh(), $datum, $jetzt);
    }

    /**
     * Gilt der gemerkte Zugang eines Geräts jetzt? Gibt den Tag des Links
     * zurück oder null: nach 24 Uhr des letzten Tages seiner roten Strecke
     * (sonst seines Tages), nach dem Erneuern des Links, bei einem
     * veränderten oder von Hand gesetzten Wert.
     */
    public function elternZugangGilt(string $wert, DateTimeImmutable $jetzt): ?string
    {
        $teile = explode('.', $wert, 2);
        if (count($teile) !== 2 || !nb_datum_gueltig($teile[0]) || preg_match('/^[a-f0-9]{64}$/', $teile[1]) !== 1) {
            return null;
        }
        $datum = $teile[0];
        $links = $this->elternLinksRoh();
        if (isset($links[$datum]) && isset($this->linksGueltig([$datum => $links[$datum]], $jetzt)[$datum])
            && $this->siegelPasst($datum, $links[$datum], $teile[1])) {
            return $datum;
        }
        // Ist der Link beim Aufheben auf einen späteren Tag gewandert, gilt das
        // Siegel weiter: es passt nur zu demselben Link (nicht zu einem fremden
        // oder erneuerten), und nur vorwärts.
        $treffer = null;
        foreach ($this->linksGueltig($links, $jetzt) as $von => $ende) {
            if ($von > $datum && $this->siegelPasst($datum, $links[$von], $teile[1]) && $treffer === null) {
                $treffer = $von;
            }
        }
        return $treffer;
    }

    /** Bis zu welchem Tag (24 Uhr) gilt der gemerkte Zugang eines Geräts, also sein Link? null = er gilt nicht. */
    public function elternZugangBis(string $wert, DateTimeImmutable $jetzt): ?string
    {
        if ($this->elternZugangGilt($wert, $jetzt) === null) {
            return null;
        }
        [$datum, $siegel] = explode('.', $wert, 2);
        $links = $this->elternLinksRoh();
        $ende = null;
        foreach ($this->linksGueltig($links, $jetzt) as $von => $bis) {
            if ($von >= $datum && $this->siegelPasst($datum, $links[$von], $siegel)) {
                $ende = max((string) $ende, $bis);
            }
        }
        return $ende;
    }

    /** @return array<int,array{zeit:string,datum:string}> */
    private function linkVerlaufRoh(): array
    {
        $daten = json_decode($this->einstellung('eltern_link_verlauf', '[]'), true);
        $liste = [];
        foreach (is_array($daten) ? $daten : [] as $eintrag) {
            if (is_array($eintrag) && is_string($eintrag['zeit'] ?? null) && is_string($eintrag['datum'] ?? null) && nb_datum_gueltig($eintrag['datum'])) {
                $liste[] = ['zeit' => $eintrag['zeit'], 'datum' => $eintrag['datum']];
            }
        }
        return $liste;
    }

    /** @return array<int,array{zeit:string,datum:string}> wann welcher Link erneuert wurde, neueste zuerst (ohne Link) */
    public function elternLinkVerlauf(int $hoechstens = 5): array
    {
        return array_slice(array_reverse($this->linkVerlaufRoh()), 0, $hoechstens);
    }

    // ------------------------------------------------------ Team-Link
    //
    // Ein eigener Link für das Team: /team/<Schlüssel> zeigt nur zum Lesen,
    // welche Kinder heute und am nächsten Werktag je Bereich einen Platz haben. Der
    // Schlüssel steht wie der Link der Eltern im Klartext bei den
    // Einstellungen ('team_link', '' = keiner) und wird mit hash_equals
    // verglichen. Es gibt höchstens einen; ein neuer ersetzt den alten sofort.
    // In der Datensicherung ist er leer (sicherungSchreiben): nach dem
    // Zurückholen legt die Leitung einen neuen an.

    /** Der Schlüssel des Team-Links; null = die Leitung hat noch keinen angelegt. */
    public function teamLink(): ?string
    {
        $code = $this->einstellung('team_link');
        return preg_match('/^[0-9a-f]{' . (2 * self::TEAM_LINK_BYTES) . '}$/', $code) === 1 ? $code : null;
    }

    /**
     * Einen neuen Team-Link anlegen; ein bisheriger gilt sofort nicht mehr.
     * Steht unter „Schritte der Technik“ (ohne Schlüssel).
     */
    public function teamLinkNeu(DateTimeImmutable $jetzt): string
    {
        $neu = (string) $this->schreiben(function (): string {
            $alt = $this->teamLink();
            do {
                $code = bin2hex(random_bytes(self::TEAM_LINK_BYTES));
            } while ($code === $alt);
            $this->setze('team_link', $code);
            return $code;
        });
        $this->technikVermerken('team_link', $jetzt);
        return $neu;
    }

    /** Gilt dieser Schlüssel als Team-Link? Verglichen wird mit hash_equals. */
    public function teamLinkPruefen(string $roh): bool
    {
        $code = $this->teamLink();
        return $code !== null && hash_equals($code, strtolower(trim($roh)));
    }
}
