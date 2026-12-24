<?php
// Auslösen, Reduzieren, Rot aufheben: ein Teil der Klasse Notbetreuung, als Trait eingebunden
// (use NotbetreuungAusloesen). Die Konstanten dazu stehen in der Klasse (src/Notbetreuung.php).

declare(strict_types=1);

trait NotbetreuungAusloesen
{
    // ------------------------------------------- Auslösen, Reduzieren, Rot aufheben

    /**
     * Vorschlag für das Ende des Anmeldens beim Auslösen ("2026-12-02 08:00"):
     * jetzt + die eingestellten Minuten, oder bei der Art 'uhrzeit' die feste
     * Uhrzeit am roten Tag $datum (ohne $datum: heute). Ist die feste Uhrzeit
     * dann schon vorbei oder nicht vor dem Schließen des Tages, wie bei 'minuten'.
     */
    public function anmeldenBisVorschlag(DateTimeImmutable $jetzt, ?string $datum = null): string
    {
        $minuten = $jetzt->modify('+' . $this->anmeldenMinuten() . ' minutes')->format('Y-m-d H:i');
        if ($this->anmeldenArt() !== 'uhrzeit') {
            return $minuten;
        }
        $datum = $datum ?? $jetzt->format('Y-m-d');
        $fest = $datum . ' ' . $this->anmeldenUhrzeit();
        if ($fest <= $jetzt->format('Y-m-d H:i') || $fest >= $datum . ' ' . $this->schliesszeit()) {
            return $minuten;
        }
        return $fest;
    }

    /**
     * Das Ende des Anmeldens prüfen: eine gültige Zeit, nicht vorbei und
     * vor dem Schließen des Tages. Ohne Angabe: anmeldenBisVorschlag().
     *
     * @return string "2026-12-02 08:00:00"
     */
    private function anmeldenBisPruefen(string $datum, ?string $bis, DateTimeImmutable $jetzt): string
    {
        $bis = $bis === null ? $this->anmeldenBisVorschlag($jetzt, $datum) : trim(str_replace('T', ' ', $bis));
        $zeit = DateTimeImmutable::createFromFormat('!Y-m-d H:i', substr($bis, 0, 16), $jetzt->getTimezone());
        if ($zeit === false || $zeit->format('Y-m-d H:i') !== substr($bis, 0, 16)) {
            throw new Hinweis('Gib das Ende des Anmeldens bitte als Datum und Uhrzeit an, zum Beispiel 08:00.');
        }
        $text = $zeit->format('Y-m-d H:i');
        if ($text <= $jetzt->format('Y-m-d H:i')) {
            throw new Hinweis('Das Ende des Anmeldens ist schon vorbei. Wähl bitte eine spätere Uhrzeit.');
        }
        $schliesst = $datum . ' ' . $this->schliesszeit();
        if ($text >= $schliesst) {
            throw new Hinweis('Das Anmelden muss enden, bevor der Tag schließt ('
                . nb_wann($schliesst, $jetzt->format('Y-m-d')) . '). Wähl bitte eine frühere Uhrzeit.');
        }
        return $text . ':00';
    }

    /**
     * Einen Notbetreuungstag für einen Bereich auslösen: Die anwesenden
     * Kinder mit dem niedrigsten Zähler bekommen die sicheren Plätze.
     * Plätze anderer Tage des Bereichs (früherer und späterer), die noch nicht
     * gezählt sind, rechnen dabei vorläufig mit (+1 je Tag, „zuletzt“ = der
     * späteste dieser Tage).
     *
     * Der Tag merkt sich, wie seine freien Plätze vergeben werden, so
     * wie es gerade eingestellt ist. Bei 'losen' und 'reihe' dazu das Ende des
     * Anmeldens ($anmeldenBis "2026-12-02 08:00"; ohne Angabe
     * anmeldenBisVorschlag()). Bei 'sofort' ist alles wie bisher.
     * $abholenBis ist die Abholzeit des Tages ("14:00"; leer oder null = keine,
     * siehe abholzeitPruefen); sie steht schon in der Mitteilung über Ntfy.
     */
    public function ausloesen(string $datum, string $bereich, int $plaetze, DateTimeImmutable $jetzt, ?string $anmeldenBis = null, bool $mitteilung = true, ?string $abholenBis = null): int
    {
        $this->datumPruefen($datum);
        $this->nichtVergangenPruefen($datum, $jetzt);
        $this->bereichPruefen($bereich);
        $this->plaetzePruefen($plaetze);
        $abholen = self::abholzeitPruefen((string) $abholenBis);
        $art = $this->vergabeArt();
        $bis = $art === 'sofort' ? null : $this->anmeldenBisPruefen($datum, $anmeldenBis, $jetzt);
        $tagId = (int) $this->schreiben(function () use ($datum, $bereich, $plaetze, $jetzt, $art, $bis, $abholen) {
            if ($this->tag($datum, $bereich) !== null) {
                throw new Hinweis('Für ' . nb_bereich_name($bereich) . ' ist dieser Tag schon ausgelöst.');
            }
            // Ein neuer roter Tag verlängert eine Strecke: ein schon abgelaufener Link darf dadurch nicht wieder gelten.
            $this->linksAbgelaufenEntfernen($jetzt);
            $abwesend = $this->abwesendAm($datum);
            // Plätze anderer Tage des Bereichs, die noch nicht gezählt sind, zählen hier vorläufig mit,
            // frühere und spätere: so hängt die Verteilung nicht davon ab, welcher Tag zuerst ausgelöst wurde
            // (nur für die Reihenfolge; gespeichert wird nichts, gezählt wird weiter beim Schließen).
            $vorlaeufig = $this->vorlaeufigePlaetze($bereich, $datum, true);
            $anwesend = [];
            foreach ($this->kinder($bereich) as $kind) {
                $id = (int) $kind['id'];
                if (isset($abwesend[$id])) {
                    continue;
                }
                if (isset($vorlaeufig[$id])) {
                    $kind['zaehler'] = (float) $kind['zaehler'] + (int) $vorlaeufig[$id]['anzahl'];
                    $spaetester = (string) $vorlaeufig[$id]['letzter'];
                    if ($kind['letzter_platz'] === null || (string) $kind['letzter_platz'] < $spaetester) {
                        $kind['letzter_platz'] = $spaetester;
                    }
                }
                $anwesend[] = $kind;
            }
            // Bei vollem Gleichstand entscheidet das Los, einmal hier; gespeichert werden nur die Plätze.
            $reihe = Vergabe::reihenfolge($anwesend, $this->zufall);
            // Die eingestellte Zahl gilt ab hier; der Tag merkt sich sie, eine neue Einstellung ändert ihn nicht mehr.
            $hoechstens = $this->sicherePlaetze($bereich);
            $sichere = Vergabe::sichereAnzahl($plaetze, count($reihe), $hoechstens);

            // Die alte Spalte haelfte_vorn (NOT NULL) bleibt in der Tabelle; sie bekommt einen festen Wert.
            $this->tun(
                "INSERT INTO tage (datum, bereich, plaetze, haelfte_vorn, status, gezaehlt, ausgeloest_am, vergabe, anmelden_bis, sichere_plaetze, abholen_bis)
                 VALUES (?, ?, ?, 'A', 'offen', 0, ?, ?, ?, ?, ?)",
                [$datum, $bereich, $plaetze, $jetzt->format('Y-m-d H:i:s'), $art, $bis, $hoechstens, $abholen]
            );
            $tagId = (int) $this->db->lastInsertId();
            for ($i = 0; $i < $sichere; $i++) {
                $this->tun(
                    "INSERT INTO plaetze (tag_id, kind_id, art, status) VALUES (?, ?, 'sicher', 'belegt')",
                    [$tagId, (int) $reihe[$i]['id']]
                );
            }
            return $tagId;
        });
        // Der Tag steht jetzt auf Rot: einmal je Tag die Mitteilung über Ntfy und die Mail an die Verteiler
        // (erst nach dem Speichern; ein Fehler beim Senden hält das Auslösen nicht auf).
        // Ein Zeitraum meldet selbst, einmal für die ganze Strecke (siehe zeitraumAusloesen).
        if ($mitteilung) {
            $this->ntfyBeiRot($datum, $jetzt);
            $this->mailBeiRotSicher($datum, $jetzt);
        }
        return $tagId;
    }

    /** Samstag oder Sonntag? */
    public static function istWochenende(string $datum): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $datum, new DateTimeZone('UTC'));
        return $d !== false && (int) $d->format('N') >= 6;
    }

    /** Der nächste Werktag (Montag bis Freitag) nach $datum; Feiertage kennt die App nicht. */
    public static function naechsterWerktag(string $datum): string
    {
        $tag = nb_tag_weiter($datum, 1);
        while (self::istWochenende($tag)) {
            $tag = nb_tag_weiter($tag, 1);
        }
        return $tag;
    }

    /**
     * Einen Zeitraum für einen Bereich rot setzen: Tag für Tag mit ausloesen(),
     * ältester zuerst, damit die Plätze früherer Tage vorläufig mitzählen (wer
     * heute einen Platz hat, rückt morgen etwas nach hinten). Samstag und Sonntag und Tage,
     * die für den Bereich schon rot sind, werden übersprungen. Bricht ein Tag
     * ab, bleiben die schon angelegten Tage; die Meldung nennt, bis wohin es ging.
     * Die Mitteilung über Ntfy geht einmal, für den ersten neuen Tag, der noch
     * nicht gemeldet ist (ist der erste schon gemeldet, etwa weil der andere
     * Bereich dort rot ist, für den nächsten). Die Mail an die Verteiler geht
     * ebenso einmal, für die Strecke vom ersten neuen, noch nicht gemailten Tag
     * bis zum letzten neuen Tag; auch dann, wenn ein Tag abbricht (für die Tage
     * bis dahin). Eine Abholzeit ($abholenBis) gilt für jeden neuen Tag des Zeitraums.
     *
     * @return array{angelegt:array<int,string>,schon:array<int,string>,ntfy:?string,mail:?string} die neuen und die schon
     *         roten Daten, dazu das Datum, für das die Mitteilung über Ntfy und die Mail versucht wurde (null = keins)
     */
    public function zeitraumAusloesen(string $von, string $bis, string $bereich, int $plaetze, DateTimeImmutable $jetzt, ?string $anmeldenBis = null, ?string $abholenBis = null): array
    {
        $this->datumPruefen($von);
        $this->datumPruefen($bis);
        $this->nichtVergangenPruefen($von, $jetzt);
        $this->bereichPruefen($bereich);
        $this->plaetzePruefen($plaetze);
        self::abholzeitPruefen((string) $abholenBis);
        if ($bis < $von) {
            throw new Hinweis('Das Ende des Zeitraums liegt vor seinem Anfang. Wähl bitte ein späteres Datum bei „Rot bis“.');
        }
        if ($bis > nb_tag_weiter($von, self::ZEITRAUM_TAGE - 1)) {
            throw new Hinweis('Ein Zeitraum geht höchstens über ' . self::ZEITRAUM_TAGE . ' Tage. Wähl bitte ein früheres Datum bei „Rot bis“.');
        }
        // Ein Ende des Anmeldens für alle Tage des Zeitraums: ohne Angabe der Vorschlag für den ersten Tag.
        if ($anmeldenBis === null && $this->vergabeArt() !== 'sofort') {
            $anmeldenBis = $this->anmeldenBisVorschlag($jetzt, $von);
        }
        $ergebnis = ['angelegt' => [], 'schon' => [], 'ntfy' => null, 'mail' => null];
        // Die Mail für die neuen Tage, einmal für die ganze Strecke: erst nach der Schleife, auch wenn ein Tag abbricht.
        $mailen = function () use (&$ergebnis, $jetzt): void {
            $letzter = (string) (array_slice($ergebnis['angelegt'], -1)[0] ?? ''); // leer, wenn alle Tage schon rot waren
            $bis = '';
            foreach ($ergebnis['angelegt'] as $tag) {
                if ($tag <= $bis || $this->mailSchonAm($tag, $jetzt)) {
                    continue;
                }
                $ergebnis['mail'] = $ergebnis['mail'] ?? $tag;
                $this->mailBeiRotSicher($tag, $jetzt, $letzter);
                // War es der neue Versuch einer gescheiterten Mail, gilt sie nur für ihre Tage; die übrigen bekommen eine eigene.
                $bis = $this->mailStandAm($tag)['bis'] ?? $letzter;
            }
        };
        for ($tag = $von; $tag <= $bis; $tag = nb_tag_weiter($tag, 1)) {
            if (self::istWochenende($tag)) {
                continue;
            }
            if ($this->tag($tag, $bereich) !== null) {
                $ergebnis['schon'][] = $tag;
                continue;
            }
            $melden = $ergebnis['ntfy'] === null && $this->ntfyAn() && ($this->ntfyStandAm($tag)['stand'] ?? '') !== 'gesendet';
            try {
                $this->ausloesen($tag, $bereich, $plaetze, $jetzt, $anmeldenBis, false, $abholenBis);
            } catch (Hinweis $e) {
                if (count($ergebnis['angelegt']) === 0) {
                    throw $e;
                }
                $mailen();
                $letzter = $ergebnis['angelegt'][count($ergebnis['angelegt']) - 1];
                throw new Hinweis('Rot ist bis ' . nb_datum_kurz($letzter) . ' gesetzt. Am ' . nb_datum_kurz($tag)
                    . ' ging es nicht weiter: ' . $e->getMessage());
            }
            $ergebnis['angelegt'][] = $tag;
            if ($melden) {
                $this->ntfyBeiRot($tag, $jetzt);
                $ergebnis['ntfy'] = $tag;
            }
        }
        $mailen();
        if (count($ergebnis['angelegt']) === 0) {
            throw new Hinweis(count($ergebnis['schon']) > 0
                ? 'Alle Werktage in diesem Zeitraum sind für ' . nb_bereich_name($bereich) . ' schon rot.'
                : 'In diesem Zeitraum liegt kein Werktag (Samstag und Sonntag werden übersprungen).');
        }
        return $ergebnis;
    }

    /**
     * „Morgen auch rot“: den nächsten Werktag nach diesem Tag mit demselben
     * Bereich und denselben Plätzen rot setzen.
     *
     * @return int die Nummer des neuen Tages
     */
    public function morgenAuchRot(int $tagId, DateTimeImmutable $jetzt): int
    {
        $tag = $this->tagNachId($tagId);
        if ($tag === null) {
            throw new Hinweis('Den Tag gibt es nicht mehr. Lade die Seite bitte neu.');
        }
        $morgen = self::naechsterWerktag((string) $tag['datum']);
        if ($morgen < $jetzt->format('Y-m-d')) {
            throw new Hinweis('Der nächste Werktag nach diesem Tag ist schon vorbei.');
        }
        return $this->ausloesen($morgen, (string) $tag['bereich'], (int) $tag['plaetze'], $jetzt);
    }

    /**
     * Frühere Tage des Bereichs (Datum vor $datum), die ausgelöst, aber
     * noch nicht gezählt sind, ältester zuerst; mit $auchSpaetere auch die
     * späteren (alle außer $datum selbst), wie beim Auslösen.
     *
     * @return array<int,string> die Daten
     */
    public function nichtGezaehltVor(string $bereich, string $datum, bool $auchSpaetere = false): array
    {
        return array_map('strval', array_column($this->alle(
            'SELECT datum FROM tage WHERE bereich = ? AND datum ' . ($auchSpaetere ? '<>' : '<') . ' ? AND gezaehlt = 0 ORDER BY datum',
            [$bereich, $datum]
        ), 'datum'));
    }

    /**
     * Je Kind die Plätze an den noch nicht gezählten Tagen des Bereichs vor
     * $datum (mit $auchSpaetere an allen außer $datum selbst; sicher oder
     * Notplatz, nicht abgegeben, nicht gestrichen): wie viele und der späteste Tag.
     *
     * @return array<int,array{anzahl:int,letzter:string}>
     */
    private function vorlaeufigePlaetze(string $bereich, string $datum, bool $auchSpaetere = false): array
    {
        $ergebnis = [];
        foreach ($this->alle(
            "SELECT p.kind_id, COUNT(*) AS anzahl, MAX(t.datum) AS letzter
             FROM plaetze p JOIN tage t ON t.id = p.tag_id
             WHERE t.bereich = ? AND t.datum " . ($auchSpaetere ? '<>' : '<') . " ? AND t.gezaehlt = 0 AND p.status = 'belegt'
             GROUP BY p.kind_id",
            [$bereich, $datum]
        ) as $zeile) {
            $ergebnis[(int) $zeile['kind_id']] = ['anzahl' => (int) $zeile['anzahl'], 'letzter' => (string) $zeile['letzter']];
        }
        return $ergebnis;
    }

    /**
     * Die belegten Plätze eines Tages in der Reihenfolge, in der sie beim
     * Reduzieren weichen: zuerst die Notplätze, dann die sicheren; jeweils der
     * zuletzt vergebene zuerst (nach dem neuesten gültigen Schritt im Verlauf,
     * ohne Schritt nach der Reihenfolge beim Auslösen, der letzte zuerst).
     *
     * @return array<int,array<string,mixed>> Platz mit kind_id, art, vorname, zusatz, gruppe
     */
    private function weichReihe(int $tagId): array
    {
        return $this->alle(
            "SELECT p.id, p.kind_id, p.art, k.vorname, k.zusatz, g.name AS gruppe,
                    (SELECT MAX(v.id) FROM verlauf v WHERE v.tag_id = p.tag_id AND v.kind_id = p.kind_id AND v.zurueck = 0) AS schritt
             FROM plaetze p JOIN kinder k ON k.id = p.kind_id JOIN gruppen g ON g.id = k.gruppe_id
             WHERE p.tag_id = ? AND p.status = 'belegt'
             ORDER BY CASE p.art WHEN 'not' THEN 0 ELSE 1 END, COALESCE(schritt, 0) DESC, p.id DESC",
            [$tagId]
        );
    }

    /**
     * Was geschähe, wenn die Leitung die Platzzahl auf $plaetze setzt?
     * 'weichen' sind die Plätze, die dabei wegfielen (leer, wenn die Zahl
     * reicht). 'lage' beschreibt genau diese Lage (Zahl vorher, Zahl nachher,
     * Kinder mit Art); die Bestätigung schickt sie mit, und plaetzeAendern()
     * reduziert nur, wenn sie dann noch stimmt.
     *
     * @return array{von:int,auf:int,belegt:int,weichen:array<int,array<string,mixed>>,lage:string}
     */
    public function reduzierPlan(int $tagId, int $plaetze): array
    {
        $tag = $this->tagNachId($tagId);
        if ($tag === null) {
            throw new Hinweis('Den Tag gibt es nicht.');
        }
        $belegt = $this->belegt($tagId);
        $weichen = $plaetze < $belegt ? array_slice($this->weichReihe($tagId), 0, $belegt - $plaetze) : [];
        $kinder = array_map(static function (array $p): string {
            return (int) $p['kind_id'] . '-' . (string) $p['art'];
        }, $weichen);
        return [
            'von' => (int) $tag['plaetze'],
            'auf' => $plaetze,
            'belegt' => $belegt,
            'weichen' => $weichen,
            'lage' => (int) $tag['plaetze'] . '>' . $plaetze . ':' . implode(',', $kinder),
        ];
    }

    /**
     * Platzzahl am Tag ändern. Reicht die neue Zahl für die belegten Plätze,
     * ändert das nur die freien Notplätze.
     *
     * Ist sie kleiner als die Zahl der belegten Plätze, weichen Plätze (siehe
     * weichReihe): nur mit $lage aus reduzierPlan(), und nur wenn die Lage noch
     * genau so ist; sonst wird nichts geändert (Hinweis). Die weichenden Plätze
     * stehen danach auf „gestrichen“ und zählen nicht. Im Verlauf steht je Kind
     * eine Zeile 'reduziert:VON:AUF:I/N', direkt hintereinander; zusammen sind
     * sie ein Schritt, den nur die Leitung und nur als Ganzes zurücknimmt.
     * Ist der Tag schon gezählt, rechnet die Zählung neu (wie bei schritt()).
     *
     * @return array<int,array<string,mixed>> die Plätze, die weggefallen sind
     */
    public function plaetzeAendern(int $tagId, int $plaetze, ?string $lage = null, ?DateTimeImmutable $jetzt = null): array
    {
        $this->plaetzePruefen($plaetze);
        return $this->schreiben(function () use ($tagId, $plaetze, $lage, $jetzt): array {
            $plan = $this->reduzierPlan($tagId, $plaetze);
            if ($plan['weichen'] === []) {
                $this->tun('UPDATE tage SET plaetze = ? WHERE id = ?', [$plaetze, $tagId]);
                return [];
            }
            if ($lage === null || $lage === '') {
                throw new Hinweis(($this->frei((array) $this->tagNachId($tagId)) > 0 ? 'Achtung: Es sind mehr Plätze belegt. Bei ' : 'Achtung: Alle Plätze sind bereits belegt. Bei ') . $plaetze . ($plaetze === 1 ? ' Platz' : ' Plätzen')
                    . ' verlieren ' . count($plan['weichen']) . ' Kinder ihren Platz. Noch ist nichts geändert.');
            }
            if (!hash_equals($plan['lage'], $lage)) {
                throw new Hinweis('Seit der Warnung hat sich etwas geändert. Es ist nichts reduziert. Sieh dir die Warnung bitte noch einmal an.');
            }
            $tag = (array) $this->tagNachId($tagId);
            $gezaehlt = (int) $tag['gezaehlt'] === 1;
            if ($gezaehlt) {
                $this->zaehlungZurueck($tagId);
            }
            $this->tun('UPDATE tage SET plaetze = ? WHERE id = ?', [$plaetze, $tagId]);
            $zeit = ($jetzt ?? new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
            $n = count($plan['weichen']);
            foreach ($plan['weichen'] as $i => $platz) {
                $this->tun("UPDATE plaetze SET status = 'gestrichen' WHERE id = ?", [(int) $platz['id']]);
                $this->tun(
                    "INSERT INTO verlauf (tag_id, kind_id, aktion, wer, vorher, nachher, zeit) VALUES (?, ?, ?, 'leitung', ?, ?, ?)",
                    [
                        $tagId,
                        (int) $platz['kind_id'],
                        self::REDUZIERT . ':' . $plan['von'] . ':' . $plaetze . ':' . ($i + 1) . '/' . $n,
                        (string) $platz['art'] . ':belegt',
                        (string) $platz['art'] . ':gestrichen',
                        $zeit,
                    ]
                );
            }
            if ($gezaehlt) {
                $this->zaehlen($tagId);
            }
            return $plan['weichen'];
        });
    }

    /**
     * Die Teile einer Aktion 'reduziert:VON:AUF:I/N'.
     *
     * @return array{von:int,auf:int,i:int,n:int}|null null, wenn es kein solcher Schritt ist
     */
    public static function reduziertTeile(string $aktion): ?array
    {
        return self::gruppenTeile(self::REDUZIERT, $aktion);
    }

    /**
     * Die Teile einer Aktion 'PRAEFIX:VON:AUF:I/N' (ein Schritt der Leitung,
     * der mehrere Kinder auf einmal betrifft, eine Zeile je Kind).
     *
     * @return array{von:int,auf:int,i:int,n:int}|null
     */
    private static function gruppenTeile(string $praefix, string $aktion): ?array
    {
        if (preg_match('/^' . $praefix . ':(\d+):(\d+):(\d+)\/(\d+)$/', $aktion, $m) !== 1) {
            return null;
        }
        $teile = ['von' => (int) $m[1], 'auf' => (int) $m[2], 'i' => (int) $m[3], 'n' => (int) $m[4]];
        return $teile['i'] >= 1 && $teile['i'] <= $teile['n'] ? $teile : null;
    }

    /**
     * Ist der Platz dieses Kindes an diesem Tag beim Reduzieren weggefallen
     * (gestrichen, und der neueste gültige Schritt ist das Reduzieren)?
     */
    public function platzWeggefallen(int $tagId, int $kindId): bool
    {
        $platz = $this->platz($tagId, $kindId);
        if ($platz === null || (string) $platz['status'] !== 'gestrichen') {
            return false;
        }
        $letzter = $this->wert(
            'SELECT aktion FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0 ORDER BY id DESC LIMIT 1',
            [$tagId, $kindId]
        );
        return is_string($letzter) && self::reduziertTeile($letzter) !== null;
    }

    /** Der Satz für Eltern, wenn ihr Kind an diesem Tag gestrichen ist (nicht erschienen oder beim Reduzieren weggefallen). */
    private function gestrichenSatz(int $tagId, int $kindId, string $name): string
    {
        return $this->platzWeggefallen($tagId, $kindId)
            ? 'Die Leitung musste den Platz von ' . $name . ' streichen, weil Personal fehlt. Wieder nehmen geht nicht. Sprich bitte die Leitung an.'
            : 'Die Leitung hat ' . $name . ' für heute gestrichen. Sprich bitte die Leitung an.';
    }

    /**
     * Ein Reduzieren als Ganzes zurücknehmen (nur Leitung): die Platzzahl
     * wieder wie vorher, jeder weggefallene Platz wieder belegt, mit seiner
     * Art. Geht nur, solange die Platzzahl noch die reduzierte ist und jede
     * Zeile der neueste Schritt ihres Kindes ist. Läuft in der Transaktion von zurueck().
     */
    private function reduziertZurueck(array $eintrag, DateTimeImmutable $jetzt): void
    {
        $teile = self::reduziertTeile((string) $eintrag['aktion']);
        if ($teile === null) {
            throw new Hinweis('Unbekannter Schritt.');
        }
        $tagId = (int) $eintrag['tag_id'];
        [$erste, $zeilen] = $this->gruppenZeilen($eintrag, self::REDUZIERT, $teile);
        $tag = $this->tagNachId($tagId);
        if ($tag === null) {
            throw new Hinweis('Den Tag gibt es nicht.');
        }
        if ((int) $tag['plaetze'] !== $teile['auf']) {
            throw new Hinweis('Die Platzzahl ist seit dem Reduzieren geändert (jetzt ' . (int) $tag['plaetze'] . '). '
                . 'Zurücknehmen geht nur, solange es ' . $teile['auf'] . ' Plätze sind. Gib den Kindern ihren Platz sonst bitte einzeln wieder.');
        }
        if ($this->belegt($tagId) + count($zeilen) > $teile['von']) {
            throw new Hinweis('Für alle diese Kinder ist nicht genug Platz. Gib den Kindern ihren Platz bitte einzeln wieder.');
        }
        $gezaehlt = (int) $tag['gezaehlt'] === 1;
        if ($gezaehlt) {
            $this->zaehlungZurueck($tagId);
        }
        $this->tun('UPDATE tage SET plaetze = ? WHERE id = ?', [$teile['von'], $tagId]);
        foreach ($zeilen as $zeile) {
            $stueck = explode(':', (string) $zeile['vorher'], 2);
            $this->tun(
                'UPDATE plaetze SET art = ?, status = ? WHERE tag_id = ? AND kind_id = ?',
                [$stueck[0], $stueck[1] ?? 'belegt', $tagId, (int) $zeile['kind_id']]
            );
        }
        $this->tun(
            "UPDATE verlauf SET zurueck = 1, zurueck_wer = 'leitung', zurueck_zeit = ? WHERE id >= ? AND id < ?",
            [$jetzt->format('Y-m-d H:i:s'), $erste, $erste + $teile['n']]
        );
        $this->anmeldungenAufraeumen($tagId, $jetzt);
        if ($gezaehlt) {
            $this->zaehlen($tagId);
        }
    }

    /**
     * Alle Zeilen eines Schritts 'PRAEFIX:VON:AUF:I/N' zu $eintrag, geprüft:
     * vollständig, noch nicht zurückgenommen, jede Zeile der neueste Schritt
     * ihres Kindes und der Platz noch so, wie der Schritt ihn hinterlassen hat.
     *
     * @param array{von:int,auf:int,i:int,n:int} $teile
     * @return array{0:int,1:array<int,array<string,mixed>>} die Nummer der ersten Zeile und die Zeilen
     */
    private function gruppenZeilen(array $eintrag, string $praefix, array $teile): array
    {
        $tagId = (int) $eintrag['tag_id'];
        $erste = (int) $eintrag['id'] - ($teile['i'] - 1);
        $zeilen = $this->alle('SELECT * FROM verlauf WHERE id >= ? AND id < ? ORDER BY id', [$erste, $erste + $teile['n']]);
        $fehlt = count($zeilen) !== $teile['n'];
        foreach ($zeilen as $j => $zeile) {
            $erwartet = $praefix . ':' . $teile['von'] . ':' . $teile['auf'] . ':' . ($j + 1) . '/' . $teile['n'];
            if ((int) $zeile['tag_id'] !== $tagId || (string) $zeile['aktion'] !== $erwartet) {
                $fehlt = true;
            }
        }
        if ($fehlt) {
            throw new Hinweis('Zu diesem Schritt fehlt ein Teil. Ändere die Platzzahl und die Kinder bitte einzeln.');
        }
        foreach ($zeilen as $zeile) {
            if ((int) $zeile['zurueck'] === 1) {
                throw new Hinweis('Dieser Schritt ist schon zurückgenommen.');
            }
        }
        foreach ($zeilen as $zeile) {
            $neuester = (int) $this->wert(
                'SELECT id FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0 ORDER BY id DESC LIMIT 1',
                [$tagId, (int) $zeile['kind_id']]
            );
            if ($neuester !== (int) $zeile['id']) {
                $kind = $this->kind((int) $zeile['kind_id']);
                throw new Hinweis('Für ' . ($kind !== null ? nb_kindname($kind) : 'ein Kind') . ' gibt es einen neueren Schritt. Nimm bitte zuerst den zurück.');
            }
            if (self::zustand($this->platz($tagId, (int) $zeile['kind_id'])) !== (string) $zeile['nachher']) {
                throw new Hinweis('Der Stand hat sich inzwischen geändert. Lade bitte die Seite neu.');
            }
        }
        return [$erste, $zeilen];
    }

    /**
     * Die Teile einer Aktion 'sicherzahl:VON:AUF:I/N'.
     *
     * @return array{von:int,auf:int,i:int,n:int}|null null, wenn es kein solcher Schritt ist
     */
    public static function sicherTeile(string $aktion): ?array
    {
        return self::gruppenTeile(self::SICHERZAHL, $aktion);
    }

    /**
     * Was geschähe, wenn an diesem Tag höchstens $sicher Plätze sicher sind?
     * Die Platzzahl bleibt; es ändert sich nur die Art belegter Plätze, bis so
     * viele sicher sind (oder es keine Notplätze mehr gibt):
     * - weniger: die zuletzt vergebenen sicheren Plätze werden Notplätze
     *   (Reihenfolge wie beim Reduzieren, siehe weichReihe),
     * - mehr: die frühesten Notplätze werden sicher.
     * 'aendern' sind diese Plätze, 'neu' ihre neue Art. 'lage' beschreibt genau
     * diese Lage; die Bestätigung schickt sie mit, und sicherAendern() ändert
     * nur, wenn sie dann noch stimmt.
     *
     * @return array{von:int,auf:int,neu:string,aendern:array<int,array<string,mixed>>,lage:string}
     */
    public function sicherPlan(int $tagId, int $sicher): array
    {
        $tag = $this->tagNachId($tagId);
        if ($tag === null) {
            throw new Hinweis('Den Tag gibt es nicht.');
        }
        $reihe = $this->weichReihe($tagId);
        $sichere = array_values(array_filter($reihe, static function (array $p): bool {
            return (string) $p['art'] === 'sicher';
        }));
        $not = array_reverse(array_values(array_filter($reihe, static function (array $p): bool {
            return (string) $p['art'] === 'not';
        })));
        $aendern = [];
        $neu = '';
        if ($sicher < count($sichere)) {
            $aendern = array_slice($sichere, 0, count($sichere) - $sicher);
            $neu = 'not';
        } elseif ($sicher > count($sichere)) {
            $aendern = array_slice($not, 0, $sicher - count($sichere));
            $neu = 'sicher';
        }
        $kinder = array_map(static function (array $p): string {
            return (int) $p['kind_id'] . '-' . (string) $p['art'];
        }, $aendern);
        $von = self::sicherAmTag($tag);
        return [
            'von' => $von,
            'auf' => $sicher,
            'neu' => $aendern === [] ? '' : $neu,
            'aendern' => $aendern,
            'lage' => $von . '>' . $sicher . ':' . implode(',', $kinder),
        ];
    }

    /**
     * Die Zahl der sicheren Plätze am Tag ändern (nur Leitung, nur solange der
     * Tag offen ist; 0 bis zur Platzzahl). Die Platzzahl bleibt, kein Kind
     * verliert seinen Platz. Wechselt dabei die Art belegter Plätze (siehe
     * sicherPlan), nur mit $lage aus sicherPlan() und nur, wenn die Lage noch
     * genau so ist; sonst wird nichts geändert (Hinweis). Im Verlauf steht je
     * Kind eine Zeile 'sicherzahl:VON:AUF:I/N', direkt hintereinander; zusammen
     * sind sie ein Schritt, den nur die Leitung und nur als Ganzes zurücknimmt.
     *
     * @return array{neu:string,aendern:array<int,array<string,mixed>>} die Plätze, deren Art gewechselt hat
     */
    public function sicherAendern(int $tagId, int $sicher, ?string $lage = null, ?DateTimeImmutable $jetzt = null): array
    {
        return $this->schreiben(function () use ($tagId, $sicher, $lage, $jetzt): array {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            if ((string) $tag['status'] !== 'offen') {
                throw new Hinweis('Die sicheren Plätze änderst du nur, solange der Tag offen ist. Öffne ihn dafür bitte erst wieder.');
            }
            $plaetze = (int) $tag['plaetze'];
            if ($sicher < 0 || $sicher > $plaetze) {
                throw new Hinweis('Gib bei den sicheren Plätzen bitte eine Zahl zwischen 0 und ' . $plaetze . ' an (so viele Plätze hat der Tag).');
            }
            $plan = $this->sicherPlan($tagId, $sicher);
            if ($plan['aendern'] === []) {
                $this->tun('UPDATE tage SET sichere_plaetze = ? WHERE id = ?', [$sicher, $tagId]);
                return ['neu' => '', 'aendern' => []];
            }
            if ($lage === null || $lage === '') {
                throw new Hinweis('Achtung: Bei ' . $sicher . ' sicheren Plätzen wechselt bei ' . count($plan['aendern'])
                    . (count($plan['aendern']) === 1 ? ' Kind' : ' Kindern') . ' die Art des Platzes. Noch ist nichts geändert.');
            }
            if (!hash_equals($plan['lage'], $lage)) {
                throw new Hinweis('Seit der Warnung hat sich etwas geändert. Es ist nichts geändert. Sieh dir die Warnung bitte noch einmal an.');
            }
            $this->tun('UPDATE tage SET sichere_plaetze = ? WHERE id = ?', [$sicher, $tagId]);
            $zeit = ($jetzt ?? new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
            $n = count($plan['aendern']);
            foreach ($plan['aendern'] as $i => $platz) {
                $this->tun('UPDATE plaetze SET art = ? WHERE id = ?', [$plan['neu'], (int) $platz['id']]);
                $this->tun(
                    "INSERT INTO verlauf (tag_id, kind_id, aktion, wer, vorher, nachher, zeit) VALUES (?, ?, ?, 'leitung', ?, ?, ?)",
                    [
                        $tagId,
                        (int) $platz['kind_id'],
                        self::SICHERZAHL . ':' . $plan['von'] . ':' . $sicher . ':' . ($i + 1) . '/' . $n,
                        (string) $platz['art'] . ':belegt',
                        $plan['neu'] . ':belegt',
                        $zeit,
                    ]
                );
            }
            return ['neu' => $plan['neu'], 'aendern' => $plan['aendern']];
        });
    }

    /**
     * Ein Ändern der sicheren Plätze als Ganzes zurücknehmen (nur Leitung,
     * nur solange der Tag offen ist): die Zahl wieder wie vorher, jeder Platz
     * wieder mit seiner Art. Geht nur, solange die Zahl noch die geänderte ist
     * und jede Zeile der neueste Schritt ihres Kindes ist. Läuft in der
     * Transaktion von zurueck().
     */
    private function sicherZurueck(array $eintrag, DateTimeImmutable $jetzt): void
    {
        $teile = self::sicherTeile((string) $eintrag['aktion']);
        if ($teile === null) {
            throw new Hinweis('Unbekannter Schritt.');
        }
        $tagId = (int) $eintrag['tag_id'];
        [$erste, $zeilen] = $this->gruppenZeilen($eintrag, self::SICHERZAHL, $teile);
        $tag = $this->tagNachId($tagId);
        if ($tag === null) {
            throw new Hinweis('Den Tag gibt es nicht.');
        }
        if ((string) $tag['status'] !== 'offen') {
            throw new Hinweis('Die sicheren Plätze änderst du nur, solange der Tag offen ist. Öffne ihn dafür bitte erst wieder.');
        }
        if (self::sicherAmTag($tag) !== $teile['auf']) {
            throw new Hinweis('Die Zahl der sicheren Plätze ist seit diesem Schritt geändert (jetzt ' . self::sicherAmTag($tag) . '). '
                . 'Zurücknehmen geht nur, solange es ' . $teile['auf'] . ' sind. Stell die Zahl sonst bitte bei „Sichere Plätze“ von Hand zurück.');
        }
        $this->tun('UPDATE tage SET sichere_plaetze = ? WHERE id = ?', [$teile['von'], $tagId]);
        foreach ($zeilen as $zeile) {
            $stueck = explode(':', (string) $zeile['vorher'], 2);
            $this->tun(
                'UPDATE plaetze SET art = ?, status = ? WHERE tag_id = ? AND kind_id = ?',
                [$stueck[0], $stueck[1] ?? 'belegt', $tagId, (int) $zeile['kind_id']]
            );
        }
        $this->tun(
            "UPDATE verlauf SET zurueck = 1, zurueck_wer = 'leitung', zurueck_zeit = ? WHERE id >= ? AND id < ?",
            [$jetzt->format('Y-m-d H:i:s'), $erste, $erste + $teile['n']]
        );
    }

    /**
     * „Rot aufheben“ für einen Bereich an einem Tag: nur solange der Tag offen
     * und nicht gezählt ist. Liste, Anmeldungen und Verlauf des Tages gehen mit;
     * andere Tage bleiben, wie sie sind (auch ihre Verteilung). Ausnahme: ein
     * Tausch mit einem anderen Tag wird dort aufgelöst (tauscheAufloesen).
     */
    public function tagLoeschen(int $tagId, ?DateTimeImmutable $jetzt = null): void
    {
        $jetzt = $jetzt ?? new DateTimeImmutable('now');
        $this->schreiben(function () use ($tagId, $jetzt) {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht mehr. Lade die Seite bitte neu.');
            }
            if (!self::aufhebbar($tag)) {
                throw new Hinweis('Der Tag ist schon gesperrt oder geschlossen und bleibt deshalb stehen.');
            }
            $vorher = $this->linkAbdeckungJetzt();
            $this->tagEntfernen($tagId, $jetzt);
            $this->linksNachziehen($vorher);
        });
    }

    /** Lässt sich Rot für diesen Tag aufheben? Nur offen und nicht gezählt. */
    public static function aufhebbar(array $tag): bool
    {
        return (string) $tag['status'] === 'offen' && (int) $tag['gezaehlt'] === 0;
    }

    private function tagEntfernen(int $tagId, DateTimeImmutable $jetzt): void
    {
        $this->tauscheAufloesen([$tagId], $jetzt);
        $this->tun('DELETE FROM tausch_angebote WHERE von_tag_id = ? OR an_tag_id = ?', [$tagId, $tagId]);
        $this->tun('DELETE FROM verlauf WHERE tag_id = ?', [$tagId]);
        $this->tun('DELETE FROM plaetze WHERE tag_id = ?', [$tagId]);
        $this->tun('DELETE FROM anmeldungen WHERE tag_id = ?', [$tagId]);
        $this->tun('DELETE FROM tage WHERE id = ?', [$tagId]);
    }

    /**
     * Spätere rote Tage desselben Bereichs, die sich mit aufheben ließen
     * (offen, nicht gezählt), ältester zuerst.
     *
     * @return array<int,array<string,mixed>>
     */
    public function spaetereAufhebbare(array $tag): array
    {
        return array_values(array_filter(
            $this->alle('SELECT * FROM tage WHERE bereich = ? AND datum > ? ORDER BY datum', [(string) $tag['bereich'], (string) $tag['datum']]),
            static function (array $t): bool {
                return self::aufhebbar($t);
            }
        ));
    }

    /**
     * „Rot aufheben ab diesem Tag“: dieser Tag und alle späteren roten Tage
     * desselben Bereichs, soweit sie offen und nicht gezählt sind. Gesperrte
     * oder geschlossene Tage bleiben stehen.
     *
     * @return array{aufgehoben:array<int,string>,geblieben:array<int,string>} Daten
     */
    public function rotAufhebenAb(int $tagId, ?DateTimeImmutable $jetzt = null): array
    {
        $jetzt = $jetzt ?? new DateTimeImmutable('now');
        return $this->schreiben(function () use ($tagId, $jetzt): array {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht mehr. Lade die Seite bitte neu.');
            }
            if (!self::aufhebbar($tag)) {
                throw new Hinweis('Der Tag ist schon gesperrt oder geschlossen und bleibt deshalb stehen.');
            }
            $ergebnis = ['aufgehoben' => [(string) $tag['datum']], 'geblieben' => []];
            $vorher = $this->linkAbdeckungJetzt();
            // Erst die Tausche aller dieser Tage zusammen auflösen (sie können aufeinander folgen), dann die Tage entfernen.
            $this->tauscheAufloesen(array_merge([$tagId], array_map('intval', array_column($this->spaetereAufhebbare($tag), 'id'))), $jetzt);
            $this->tagEntfernen($tagId, $jetzt);
            foreach ($this->alle('SELECT * FROM tage WHERE bereich = ? AND datum > ? ORDER BY datum', [(string) $tag['bereich'], (string) $tag['datum']]) as $spaeter) {
                if (self::aufhebbar($spaeter)) {
                    $this->tagEntfernen((int) $spaeter['id'], $jetzt);
                    $ergebnis['aufgehoben'][] = (string) $spaeter['datum'];
                } else {
                    $ergebnis['geblieben'][] = (string) $spaeter['datum'];
                }
            }
            $this->linksNachziehen($vorher);
            return $ergebnis;
        });
    }

    /**
     * Bleiben nach „Rot aufheben“ für $tag (mit $abHier auch für die späteren
     * aufhebbaren Tage desselben Bereichs) rote Tage seiner Strecke aus
     * mehreren Tagen übrig? Dann bleibt der Link für die Eltern gleich.
     */
    public function streckeBleibtNachAufheben(array $tag, bool $abHier): bool
    {
        $strecke = $this->rotStrecke((string) $tag['datum']);
        if (count($strecke) < 2) {
            return false;
        }
        $weg = [(int) $tag['id'] => true];
        foreach ($abHier ? $this->spaetereAufhebbare($tag) : [] as $spaeter) {
            $weg[(int) $spaeter['id']] = true;
        }
        foreach ($strecke as $datum) {
            foreach ($this->tageAm($datum) as $anderer) {
                if (!isset($weg[(int) $anderer['id']])) {
                    return true;
                }
            }
        }
        return false;
    }
}
