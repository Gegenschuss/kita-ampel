<?php
// Tauschen: ein Teil der Klasse Notbetreuung, als Trait eingebunden (use NotbetreuungTauschen).
// Die Konstanten dazu stehen in der Klasse (src/Notbetreuung.php).

declare(strict_types=1);

trait NotbetreuungTauschen
{
    /** Eine Meldung für „gibt es nicht“, „gehört nicht zu deinen Kindern“ und „schon weg“: Nummern lassen sich so nicht erraten. */
    public const ANGEBOT_WEG = 'Dieses Angebot gibt es nicht (mehr) oder es gehört nicht zu deinen Kindern.';

    /** Bei versteckten Namen die eine Meldung, wenn mit dem anderen Kind nicht getauscht werden kann. */
    public const TAUSCH_KIND_GEHT_NICHT = 'Mit diesem Kind lässt sich an diesem Tag nicht tauschen.';

    // ------------------------------------------------------------ Tauschen
    //
    // Zwei Kinder desselben Bereichs tauschen ihre Plätze an zwei offenen Tagen:
    // Kind A hat am Tag X einen Platz, Kind B am Tag Y; danach hat A den Platz am
    // Tag Y und B den am Tag X. Die Eltern von A bieten an (tauschAnbieten), die
    // von B nehmen an oder lehnen ab; erst das Annehmen tauscht, beide Plätze in
    // einer Transaktion. Jeder Platz behält seine Art; an keinem der beiden Tage
    // ändert sich die Zahl der belegten oder der sicheren Plätze. Die Leitung
    // tauscht nicht selbst, sie nimmt einen Tausch nur als Ganzes zurück.
    //
    // Im Verlauf stehen vier Zeilen direkt hintereinander: 'tausch:1' (A gibt am
    // Tag X ab), 'tausch:2' (B bekommt am Tag X), 'tausch:3' (B gibt am Tag Y ab),
    // 'tausch:4' (A bekommt am Tag Y). Je Tag wird daraus ein Eintrag „getauscht“.
    //
    // Ein Angebot verfällt, sobald einer der beiden Tage nicht mehr offen ist oder
    // sich bei einem der beiden Kinder an einem der beiden Tage etwas ändert
    // (ein Schritt im Verlauf, ein zurückgenommener Schritt, eine Abwesenheit).
    // Geprüft wird beim Lesen und beim Annehmen gegen den aktuellen Stand;
    // was nicht mehr gilt, löscht schliessen() beim nächsten Aufruf, das Sperren
    // und Schließen eines Tages sofort.

    /** 'tausch:1' … 'tausch:4' => 1 … 4; sonst null. */
    public static function tauschTeil(string $aktion): ?int
    {
        if (preg_match('/^' . self::TAUSCH . ':([1-4])$/', $aktion, $m) !== 1) {
            return null;
        }
        return (int) $m[1];
    }

    /**
     * Der Stand der beiden Kinder an beiden Tagen: je Paar der neueste gültige
     * Schritt im Verlauf, der Platz und ob das Kind abwesend ist. Ändert sich
     * davon etwas, gilt ein Angebot nicht mehr.
     */
    private function tauschStand(array $tagX, int $kindA, array $tagY, int $kindB): string
    {
        $teile = [];
        foreach ([[$tagX, $kindA], [$tagX, $kindB], [$tagY, $kindA], [$tagY, $kindB]] as [$tag, $kindId]) {
            $tagId = (int) $tag['id'];
            $schritt = (int) $this->wert(
                'SELECT MAX(id) FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0',
                [$tagId, $kindId]
            );
            $teile[] = $schritt . '/' . self::zustand($this->platz($tagId, $kindId))
                . '/' . (isset($this->abwesendAm((string) $tag['datum'])[$kindId]) ? 'abwesend' : '');
        }
        return implode(',', $teile);
    }

    /**
     * Geht der Tausch „A gibt den Platz am Tag X, B den am Tag Y“ jetzt? Wirft
     * einen Hinweis mit dem Grund, sonst [Tag X, Tag Y, Kind A, Kind B].
     *
     * @return array{0:array<string,mixed>,1:array<string,mixed>,2:array<string,mixed>,3:array<string,mixed>}
     */
    private function tauschPruefen(int $tagIdX, int $kindA, int $tagIdY, int $kindB): array
    {
        $tagX = $this->tagNachId($tagIdX);
        $tagY = $this->tagNachId($tagIdY);
        if ($tagX === null || $tagY === null) {
            throw new Hinweis('Den Tag gibt es nicht mehr.');
        }
        if ($tagIdX === $tagIdY) {
            throw new Hinweis('Wähl bitte einen anderen Tag. Getauscht wird zwischen zwei Tagen.');
        }
        $bereich = (string) $tagX['bereich'];
        if ((string) $tagY['bereich'] !== $bereich) {
            throw new Hinweis('Tauschen geht nur im selben Bereich (' . implode(' oder ', NB_BEREICHE) . ').');
        }
        foreach ([$tagX, $tagY] as $tag) {
            if ((string) $tag['status'] !== 'offen') {
                throw new Hinweis('Der ' . nb_datum_kurz((string) $tag['datum']) . ' ist nicht mehr offen. Tauschen geht nur, solange beide Tage offen sind.');
            }
        }
        $a = $this->kind($kindA);
        if ($a === null || (string) $a['bereich'] !== $bereich) {
            throw new Hinweis('Dieses Kind gehört nicht zu diesem Bereich.');
        }
        if ($kindB === $kindA) {
            throw new Hinweis('Wähl bitte ein anderes Kind aus.');
        }
        $b = $this->kind($kindB);
        if ($b === null) {
            throw $this->tauschKindHinweis('Das andere Kind gibt es nicht.');
        }
        if ((int) $b['aktiv'] !== 1) {
            throw $this->tauschKindHinweis('Das andere Kind steht nicht mehr auf der Liste.'); // ohne Namen
        }
        if ((string) $b['bereich'] !== $bereich) {
            throw $this->tauschKindHinweis(nb_kindname($b) . ' ist nicht in ' . nb_bereich_name($bereich) . '. Tauschen geht nur im selben Bereich.');
        }
        if ((int) $a['aktiv'] !== 1) {
            throw new Hinweis(nb_kindname($a) . ' steht nicht mehr auf der Liste.');
        }
        // Wer gibt: hat an seinem Tag einen Platz. Wer bekommt: hat am anderen Tag keinen,
        // ist dort nicht gestrichen und nicht abwesend (wie beim Weitergeben).
        foreach ([[$tagX, $a, $tagY], [$tagY, $b, $tagX]] as [$tag, $kind, $anderer]) {
            $name = nb_kindname($kind);
            $fremd = $kind === $b;
            $platz = $this->platz((int) $tag['id'], (int) $kind['id']);
            if ($platz === null || (string) $platz['status'] !== 'belegt') {
                throw $this->tauschKindHinweis($name . ' hat am ' . nb_datum_kurz((string) $tag['datum']) . ' keinen Platz, der getauscht werden kann.', $fremd);
            }
            $dort = $this->platz((int) $anderer['id'], (int) $kind['id']);
            $am = ' am ' . nb_datum_kurz((string) $anderer['datum']);
            if ($dort !== null && (string) $dort['status'] === 'belegt') {
                throw $this->tauschKindHinweis($name . ' hat' . $am . ' schon einen Platz.', $fremd);
            }
            if ($dort !== null && (string) $dort['status'] === 'gestrichen') {
                throw $this->tauschKindHinweis($name . ' ist' . $am . ' gestrichen. Tauschen geht nicht.', $fremd);
            }
            if (isset($this->abwesendAm((string) $anderer['datum'])[(int) $kind['id']])) {
                throw $this->tauschKindHinweis($name . ' ist' . $am . ' im Kalender der Leitung als abwesend eingetragen. Tauschen geht nicht.', $fremd);
            }
        }
        return [$tagX, $tagY, $a, $b];
    }

    /**
     * Der Hinweis, wenn mit dem anderen Kind (B) nicht getauscht werden kann. Bei
     * versteckten Namen immer derselbe Satz: sonst ließe sich über die Meldungen
     * erfragen, ob ein Kind (das man nur dem Namen nach kennt) an anderen Tagen
     * einen Platz hat, gestrichen oder abwesend ist.
     */
    private function tauschKindHinweis(string $genau, bool $fremd = true): Hinweis
    {
        if ($fremd && $this->namenVersteckt()) {
            return new Hinweis(self::TAUSCH_KIND_GEHT_NICHT);
        }
        return new Hinweis($genau);
    }

    /** Warum ein Angebot nicht mehr gilt; null, wenn es gilt. */
    private function angebotGrund(array $angebot): ?string
    {
        try {
            [$tagX, $tagY] = $this->tauschPruefen(
                (int) $angebot['von_tag_id'],
                (int) $angebot['von_kind_id'],
                (int) $angebot['an_tag_id'],
                (int) $angebot['an_kind_id']
            );
        } catch (Hinweis $e) {
            return $e->getMessage();
        }
        if ($this->tauschStand($tagX, (int) $angebot['von_kind_id'], $tagY, (int) $angebot['an_kind_id']) !== (string) $angebot['stand']) {
            return 'Bei einem der beiden Kinder hat sich inzwischen etwas geändert.';
        }
        return null;
    }

    /** Angebote löschen, die nicht mehr gelten (in einer laufenden Transaktion). */
    private function angeboteAufraeumen(): int
    {
        $weg = 0;
        foreach ($this->alle('SELECT * FROM tausch_angebote') as $angebot) {
            if ($this->angebotGrund($angebot) !== null) {
                $weg += $this->tun('DELETE FROM tausch_angebote WHERE id = ?', [(int) $angebot['id']]);
            }
        }
        return $weg;
    }

    /** Teil von schliessen(): verfallene Angebote löschen; ohne Angebote kein Schreiben. */
    private function angeboteVerfallen(): void
    {
        if ((int) $this->wert('SELECT COUNT(*) FROM tausch_angebote') === 0) {
            return;
        }
        $this->schreiben(function (): void {
            $this->angeboteAufraeumen();
        });
    }

    /**
     * Andere offene Tage desselben Bereichs, an denen das Kind einen Platz
     * bekommen könnte (keinen Platz, nicht gestrichen, nicht abwesend), nach Datum;
     * nur ab $heute (ein vergangener Tag, den die Leitung wieder geöffnet hat, lässt sich nicht tauschen).
     *
     * @return array<int,array<string,mixed>>
     */
    public function tauschTage(array $tag, int $kindId, string $heute = ''): array
    {
        $tage = [];
        foreach ($this->alle(
            "SELECT * FROM tage WHERE bereich = ? AND status = 'offen' AND id <> ? AND datum >= ? ORDER BY datum",
            [(string) $tag['bereich'], (int) $tag['id'], $heute]
        ) as $anderer) {
            $platz = $this->platz((int) $anderer['id'], $kindId);
            if ($platz !== null && in_array((string) $platz['status'], ['belegt', 'gestrichen'], true)) {
                continue;
            }
            if (isset($this->abwesendAm((string) $anderer['datum'])[$kindId])) {
                continue;
            }
            $tage[] = $anderer;
        }
        return $tage;
    }

    /**
     * Mit wem das Kind seinen Platz an diesem Tag tauschen könnte: je anderem
     * offenem Tag (tauschTage) die Kinder, die dort einen Platz haben und an
     * diesem Tag keinen (nicht gestrichen, nicht abwesend, auf der Liste).
     *
     * @return array<int,array{tag:array<string,mixed>,kind:array<string,mixed>}>
     */
    public function tauschZiele(array $tag, int $kindId, string $heute = ''): array
    {
        $hier = [];
        foreach ($this->weitergabeZiele($tag, $kindId) as $kind) {
            $hier[(int) $kind['id']] = true;
        }
        $ziele = [];
        foreach ($this->tauschTage($tag, $kindId, $heute) as $anderer) {
            foreach ($this->uebersicht($anderer)['kinder'] as $kind) {
                if (isset($hier[(int) $kind['id']]) && in_array((string) $kind['stand'], ['sicher', 'not'], true)) {
                    $ziele[] = ['tag' => $anderer, 'kind' => $kind];
                }
            }
        }
        return $ziele;
    }

    /**
     * Ein Angebot: Kind A gibt seinen Platz am Tag X und bekommt dafür den Platz
     * von Kind B am Tag Y. Ändert noch nichts an den Plätzen. Je Kind und Tag
     * höchstens ein offenes Angebot.
     */
    public function tauschAnbieten(int $tagIdX, int $kindA, int $tagIdY, int $kindB, DateTimeImmutable $jetzt): int
    {
        return (int) $this->schreiben(function () use ($tagIdX, $kindA, $tagIdY, $kindB, $jetzt): int {
            $this->angeboteAufraeumen();
            [$tagX, $tagY, $a] = $this->tauschPruefen($tagIdX, $kindA, $tagIdY, $kindB);
            self::elternTagPruefen($tagX, $jetzt);
            self::elternTagPruefen($tagY, $jetzt);
            $this->schrittGrenze($tagIdX, $kindA);
            if ($this->wert('SELECT id FROM tausch_angebote WHERE von_tag_id = ? AND von_kind_id = ?', [$tagIdX, $kindA]) !== null) {
                throw new Hinweis('Für ' . nb_kindname($a) . ' gibt es am ' . nb_datum_kurz((string) $tagX['datum'])
                    . ' schon ein offenes Angebot. Zieh es bitte zuerst zurück.');
            }
            $this->tun(
                'INSERT INTO tausch_angebote (von_tag_id, von_kind_id, an_tag_id, an_kind_id, stand, zeit) VALUES (?, ?, ?, ?, ?, ?)',
                [$tagIdX, $kindA, $tagIdY, $kindB, $this->tauschStand($tagX, $kindA, $tagY, $kindB), $jetzt->format('Y-m-d H:i:s')]
            );
            return (int) $this->db->lastInsertId();
        });
    }

    /**
     * Die Angebote, die jetzt gelten, mit einem der Kinder als Anbieter oder als
     * Empfänger, mit Tagen und Kindern, ältestes zuerst.
     *
     * @param array<int,int> $kindIds
     * @return array<int,array<string,mixed>> Angebot mit von_tag, an_tag, von_kind, an_kind
     */
    public function tauschAngebote(array $kindIds): array
    {
        $kindIds = array_values(array_unique(array_map('intval', $kindIds)));
        if (count($kindIds) === 0) {
            return [];
        }
        $platz = implode(',', array_fill(0, count($kindIds), '?'));
        $ergebnis = [];
        foreach ($this->alle(
            'SELECT * FROM tausch_angebote WHERE von_kind_id IN (' . $platz . ') OR an_kind_id IN (' . $platz . ') ORDER BY id',
            array_merge($kindIds, $kindIds)
        ) as $angebot) {
            if ($this->angebotGrund($angebot) !== null) {
                continue;
            }
            $angebot['von_tag'] = $this->tagNachId((int) $angebot['von_tag_id']);
            $angebot['an_tag'] = $this->tagNachId((int) $angebot['an_tag_id']);
            $angebot['von_kind'] = $this->kind((int) $angebot['von_kind_id']);
            $angebot['an_kind'] = $this->kind((int) $angebot['an_kind_id']);
            $ergebnis[] = $angebot;
        }
        return $ergebnis;
    }

    /** Ein Angebot, das jetzt gilt (siehe tauschAngebote), oder null. */
    public function tauschAngebot(int $id): ?array
    {
        $angebot = $this->eine('SELECT * FROM tausch_angebote WHERE id = ?', [$id]);
        if ($angebot === null) {
            return null;
        }
        foreach ($this->tauschAngebote([(int) $angebot['an_kind_id']]) as $gilt) {
            if ((int) $gilt['id'] === $id) {
                return $gilt;
            }
        }
        return null;
    }

    /**
     * Ein Angebot annehmen: nur für ein Kind der Auswahl, das das Angebot
     * bekommen hat. Gilt es nicht mehr, wird es gelöscht und nichts getauscht
     * (Hinweis mit dem Grund). Sonst tauschen beide Plätze in einer Transaktion,
     * jeder mit seiner Art; danach prüft der Server noch einmal, dass jedes Kind
     * genau einen der beiden Plätze hat und an keinem Tag die Zahl der belegten
     * oder sicheren Plätze anders ist.
     *
     * @param array<int,int> $auswahl die von den Eltern gewählten Kinder
     */
    public function tauschAnnehmen(int $angebotId, array $auswahl, DateTimeImmutable $jetzt, ?string $ip = null): void
    {
        $ip = nb_ip($ip);
        $auswahl = array_map('intval', $auswahl);
        $grund = $this->schreiben(function () use ($angebotId, $auswahl, $jetzt, $ip): ?string {
            $angebot = $this->eine('SELECT * FROM tausch_angebote WHERE id = ?', [$angebotId]);
            if ($angebot === null) {
                return self::ANGEBOT_WEG;
            }
            if (!in_array((int) $angebot['an_kind_id'], $auswahl, true)) {
                return self::ANGEBOT_WEG;
            }
            $grund = $this->angebotGrund($angebot);
            if ($grund === null) {
                // Ein Tag des Tauschs ist vorbei: das Angebot gilt nicht mehr (Eltern ändern nur Tage ab heute).
                foreach ([(int) $angebot['von_tag_id'], (int) $angebot['an_tag_id']] as $tagId) {
                    try {
                        self::elternTagPruefen((array) $this->tagNachId($tagId), $jetzt);
                    } catch (Hinweis $e) {
                        $grund = $grund ?? $e->getMessage();
                    }
                }
            }
            if ($grund !== null) {
                $this->tun('DELETE FROM tausch_angebote WHERE id = ?', [$angebotId]);
                return 'Das Angebot gilt nicht mehr und ist gelöscht. ' . $grund;
            }
            $this->schrittGrenze((int) $angebot['an_tag_id'], (int) $angebot['an_kind_id']);
            $this->tauschen($angebot, $jetzt, $ip);
            $this->tun('DELETE FROM tausch_angebote WHERE id = ?', [$angebotId]);
            // Andere Angebote dieser Kinder und Tage gelten danach nicht mehr.
            $this->angeboteAufraeumen();
            return null;
        });
        if ($grund !== null) {
            throw new Hinweis($grund);
        }
    }

    /** Die beiden Plätze tauschen (in der Transaktion von tauschAnnehmen, das Angebot ist geprüft). */
    private function tauschen(array $angebot, DateTimeImmutable $jetzt, ?string $ip): void
    {
        $x = (int) $angebot['von_tag_id'];
        $y = (int) $angebot['an_tag_id'];
        $a = (int) $angebot['von_kind_id'];
        $b = (int) $angebot['an_kind_id'];
        $zahlen = [];
        $gezaehlt = [];
        foreach ([$x, $y] as $tagId) {
            $tag = (array) $this->tagNachId($tagId);
            if ((int) $tag['gezaehlt'] === 1) {
                $this->zaehlungZurueck($tagId);
                $gezaehlt[] = $tagId;
            }
            $zahlen[$tagId] = $this->tauschZahlen($tagId);
        }
        // Die vier Paare in der Reihenfolge der Zeilen im Verlauf: wer gibt, wer bekommt.
        $paare = [[$x, $a, null], [$x, $b, $this->platz($x, $a)], [$y, $b, null], [$y, $a, $this->platz($y, $b)]];
        $zustand = [];
        foreach ($paare as $i => [$tagId, $kindId]) {
            $zustand[$i] = self::zustand($this->platz($tagId, $kindId));
        }
        foreach ($paare as [$tagId, $kindId, $von]) {
            $platz = $this->platz($tagId, $kindId);
            if ($von === null) {
                $this->tun("UPDATE plaetze SET status = 'abgegeben' WHERE id = ?", [(int) $platz['id']]);
            } elseif ($platz !== null) {
                $this->tun("UPDATE plaetze SET art = ?, status = 'belegt' WHERE id = ?", [(string) $von['art'], (int) $platz['id']]);
            } else {
                $this->tun("INSERT INTO plaetze (tag_id, kind_id, art, status) VALUES (?, ?, ?, 'belegt')", [$tagId, $kindId, (string) $von['art']]);
            }
        }
        $zeit = $jetzt->format('Y-m-d H:i:s');
        foreach ($paare as $i => [$tagId, $kindId]) {
            $this->tun(
                "INSERT INTO verlauf (tag_id, kind_id, aktion, wer, vorher, nachher, zeit, ip) VALUES (?, ?, ?, 'eltern', ?, ?, ?, ?)",
                [$tagId, $kindId, self::TAUSCH . ':' . ($i + 1), $zustand[$i], self::zustand($this->platz($tagId, $kindId)), $zeit, $ip]
            );
        }
        // Noch einmal prüfen: jedes Kind hat genau einen der beiden Plätze, an keinem Tag ändert sich die Zahl.
        foreach ([[$x, $a, false], [$x, $b, true], [$y, $b, false], [$y, $a, true]] as [$tagId, $kindId, $mit]) {
            $platz = $this->platz($tagId, $kindId);
            if (($platz !== null && (string) $platz['status'] === 'belegt') !== $mit) {
                throw new RuntimeException('Tausch: ein Platz steht nach dem Tausch falsch.');
            }
        }
        foreach ([$x, $y] as $tagId) {
            if ($this->tauschZahlen($tagId) !== $zahlen[$tagId]) {
                throw new RuntimeException('Tausch: die Zahl der Plätze hat sich geändert.');
            }
        }
        foreach ([$x, $y] as $tagId) {
            $this->anmeldungenAufraeumen($tagId, $jetzt);
            if (in_array($tagId, $gezaehlt, true)) {
                $this->zaehlen($tagId);
            }
        }
    }

    /** Belegte und sichere Plätze eines Tages: "belegt/sicher". */
    private function tauschZahlen(int $tagId): string
    {
        return $this->belegt($tagId) . '/' . (int) $this->wert(
            "SELECT COUNT(*) FROM plaetze WHERE tag_id = ? AND status = 'belegt' AND art = 'sicher'",
            [$tagId]
        );
    }

    /** Ein Angebot ablehnen: nur für ein Kind der Auswahl, das das Angebot bekommen hat. */
    public function tauschAblehnen(int $angebotId, array $auswahl): void
    {
        $this->angebotLoeschen($angebotId, $auswahl, 'an_kind_id');
    }

    /** Ein Angebot zurückziehen: nur für ein Kind der Auswahl, das es angeboten hat. */
    public function tauschZurueckziehen(int $angebotId, array $auswahl): void
    {
        $this->angebotLoeschen($angebotId, $auswahl, 'von_kind_id');
    }

    private function angebotLoeschen(int $angebotId, array $auswahl, string $spalte): void
    {
        $auswahl = array_map('intval', $auswahl);
        $this->schreiben(function () use ($angebotId, $auswahl, $spalte): void {
            $angebot = $this->eine('SELECT * FROM tausch_angebote WHERE id = ?', [$angebotId]);
            if ($angebot === null || !in_array((int) $angebot[$spalte], $auswahl, true)) {
                throw new Hinweis(self::ANGEBOT_WEG);
            }
            $this->tun('DELETE FROM tausch_angebote WHERE id = ?', [$angebotId]);
        });
    }

    /**
     * Die vier Zeilen eines Tauschs im Verlauf zu einer seiner Zeilen, in ihrer
     * Reihenfolge; null, wenn eine fehlt oder nicht passt.
     *
     * @return array<int,array<string,mixed>>|null
     */
    private function tauschZeilen(array $eintrag): ?array
    {
        $teil = self::tauschTeil((string) $eintrag['aktion']);
        if ($teil === null) {
            return null;
        }
        $erste = (int) $eintrag['id'] - $teil + 1;
        $zeilen = $this->alle('SELECT * FROM verlauf WHERE id BETWEEN ? AND ? ORDER BY id', [$erste, $erste + 3]);
        if (count($zeilen) !== 4) {
            return null;
        }
        foreach ($zeilen as $i => $zeile) {
            if ((int) $zeile['id'] !== $erste + $i || self::tauschTeil((string) $zeile['aktion']) !== $i + 1) {
                return null;
            }
        }
        if ((int) $zeilen[0]['tag_id'] !== (int) $zeilen[1]['tag_id'] || (int) $zeilen[2]['tag_id'] !== (int) $zeilen[3]['tag_id']
            || (int) $zeilen[0]['kind_id'] !== (int) $zeilen[3]['kind_id'] || (int) $zeilen[1]['kind_id'] !== (int) $zeilen[2]['kind_id']) {
            return null;
        }
        return $zeilen;
    }

    /** Ist jede der vier Zeilen der neueste gültige Schritt ihres Kindes an ihrem Tag? */
    private function tauschNeuester(array $zeilen): bool
    {
        foreach ($zeilen as $zeile) {
            if ((int) $zeile['zurueck'] === 1) {
                return false;
            }
            $neuester = (int) $this->wert(
                'SELECT MAX(id) FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0',
                [(int) $zeile['tag_id'], (int) $zeile['kind_id']]
            );
            if ($neuester !== (int) $zeile['id']) {
                return false;
            }
        }
        return true;
    }

    /**
     * Einen Tausch zurücknehmen (nur Leitung, nur als Ganzes): beide Kinder
     * stehen an beiden Tagen wieder wie vorher. Läuft in der Transaktion von zurueck().
     */
    private function tauschZurueck(array $eintrag, DateTimeImmutable $jetzt): void
    {
        $zeilen = $this->tauschZeilen($eintrag);
        if ($zeilen === null) {
            throw new Hinweis('Zu diesem Tausch fehlt ein Teil. Ändere die beiden Kinder bitte einzeln.');
        }
        foreach ($zeilen as $zeile) {
            if ((int) $zeile['zurueck'] === 1) {
                throw new Hinweis('Dieser Schritt ist schon zurückgenommen.');
            }
        }
        foreach ($zeilen as $zeile) {
            if (!$this->tauschNeuester([$zeile])) {
                $kind = $this->kind((int) $zeile['kind_id']);
                $tag = $this->tagNachId((int) $zeile['tag_id']);
                throw new Hinweis('Für ' . ($kind !== null ? nb_kindname($kind) : 'dieses Kind')
                    . ($tag !== null ? ' am ' . nb_datum_kurz((string) $tag['datum']) : '')
                    . ' gibt es einen neueren Schritt. Nimm bitte zuerst den zurück.');
            }
        }
        $tagIds = array_values(array_unique([(int) $zeilen[0]['tag_id'], (int) $zeilen[2]['tag_id']]));
        $gezaehlt = [];
        foreach ($tagIds as $tagId) {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            if ((int) $tag['gezaehlt'] === 1) {
                $this->zaehlungZurueck($tagId);
                $gezaehlt[] = $tagId;
            }
        }
        foreach ($zeilen as $zeile) {
            if (self::zustand($this->platz((int) $zeile['tag_id'], (int) $zeile['kind_id'])) !== (string) $zeile['nachher']) {
                throw new Hinweis('Der Stand hat sich inzwischen geändert. Lade bitte die Seite neu.');
            }
        }
        foreach ($zeilen as $zeile) {
            $platz = $this->platz((int) $zeile['tag_id'], (int) $zeile['kind_id']);
            $vorher = (string) $zeile['vorher'];
            if ($vorher === '') {
                $this->tun('DELETE FROM plaetze WHERE id = ?', [(int) $platz['id']]);
            } else {
                $stueck = explode(':', $vorher, 2);
                $this->tun('UPDATE plaetze SET art = ?, status = ? WHERE id = ?', [$stueck[0], $stueck[1] ?? '', (int) $platz['id']]);
            }
        }
        $this->tun(
            "UPDATE verlauf SET zurueck = 1, zurueck_wer = 'leitung', zurueck_zeit = ? WHERE id BETWEEN ? AND ?",
            [$jetzt->format('Y-m-d H:i:s'), (int) $zeilen[0]['id'], (int) $zeilen[3]['id']]
        );
        foreach ($tagIds as $tagId) {
            $this->anmeldungenAufraeumen($tagId, $jetzt);
            $this->anmeldungenWieder($tagId, (string) $zeilen[0]['zeit'], $jetzt);
            if (in_array($tagId, $gezaehlt, true)) {
                $this->zaehlen($tagId);
            }
        }
    }

    /**
     * Die Tausche, die den Tag $tagId mit einem anderen Tag verbinden und noch
     * gelten, je mit dem anderen Tag und dessen zwei Zeilen im Verlauf. 'geht':
     * die beiden Zeilen sind dort noch der neueste Stand (oder sind es, sobald die
     * neueren dieser Tausche aufgelöst sind), der Tausch lässt sich dort auflösen. 'vorbei': der andere
     * Tag ist vergangen oder geschlossen und bleibt, wie er war. Für das Aufheben und seine Rückfrage.
     *
     * @return array<int,array{tag:array<string,mixed>,zeilen:array<int,array<string,mixed>>,geht:bool,vorbei:bool}>
     */
    public function tauscheAmTag(int $tagId, string $heute): array
    {
        return $this->tauscheAnTagen([$tagId], $heute);
    }

    /**
     * Wie tauscheAmTag() für mehrere Tage, die zusammen aufgehoben werden: die Tausche mit den Tagen, die bleiben.
     *
     * @param array<int,int> $tagIds
     * @return array<int,array{tag:array<string,mixed>,zeilen:array<int,array<string,mixed>>,geht:bool,vorbei:bool}>
     */
    public function tauscheAnTagen(array $tagIds, string $heute): array
    {
        $ergebnis = [];
        $gesehen = [];
        foreach ($this->alle(
            'SELECT * FROM verlauf WHERE tag_id IN (' . implode(',', array_map('intval', $tagIds)) . ') AND zurueck = 0 AND aktion LIKE ? ORDER BY id',
            [self::TAUSCH . ':%']
        ) as $eintrag) {
            $zeilen = $this->tauschZeilen($eintrag);
            if ($zeilen === null || isset($gesehen[(int) $zeilen[0]['id']])) {
                continue;
            }
            $gesehen[(int) $zeilen[0]['id']] = true;
            $andere = array_values(array_filter($zeilen, static function (array $z) use ($tagIds): bool {
                return !in_array((int) $z['tag_id'], $tagIds, true);
            }));
            $tag = count($andere) === 2 ? $this->tagNachId((int) $andere[0]['tag_id']) : null;
            if ($tag === null) {
                continue;
            }
            // An einem vergangenen Tag war das Kind mit dem getauschten Platz schon da: daran ändert das Aufheben nichts mehr.
            $vorbei = (string) $tag['datum'] < $heute || (string) $tag['status'] === 'geschlossen';
            $ergebnis[] = ['tag' => $tag, 'zeilen' => $andere, 'geht' => !$vorbei, 'vorbei' => $vorbei];
        }
        // Vom neuesten zum ältesten: Ist ein neuerer Tausch aufgelöst, steht dort wieder der Stand davor,
        // und der ältere ist der neueste. $stand und $weg rechnen das mit, ohne etwas zu ändern.
        $stand = [];
        $weg = [0];
        for ($i = count($ergebnis) - 1; $i >= 0; $i--) {
            foreach ($ergebnis[$i]['zeilen'] as $zeile) {
                $wo = [(int) $zeile['tag_id'], (int) $zeile['kind_id']];
                $neuer = $this->wert(
                    'SELECT id FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0 AND id > ? AND id NOT IN (' . implode(',', $weg) . ') LIMIT 1',
                    array_merge($wo, [(int) $zeile['id']])
                );
                $jetzt = $stand[$wo[0]][$wo[1]] ?? self::zustand($this->platz($wo[0], $wo[1]));
                if ((int) $zeile['zurueck'] === 1 || $neuer !== null || $jetzt !== (string) $zeile['nachher']) {
                    $ergebnis[$i]['geht'] = false;
                }
            }
            foreach ($ergebnis[$i]['geht'] ? $ergebnis[$i]['zeilen'] : [] as $zeile) {
                $stand[(int) $zeile['tag_id']][(int) $zeile['kind_id']] = (string) $zeile['vorher'];
                $weg[] = (int) $zeile['id'];
            }
        }
        return $ergebnis;
    }

    /**
     * Vor dem Aufheben eines Tages (in derselben Schreibsperre): jeder Tausch
     * mit einem anderen Tag wird dort aufgelöst. Der andere Tag geht an das
     * Kind zurück, das ihn vor dem Tausch hatte; das andere Kind hat ihn nicht
     * mehr. Die beiden Zeilen dort gelten als von der Leitung zurückgenommen.
     * Hat sich am anderen Tag seitdem etwas geändert oder ist er vorbei, bleibt er, wie er ist.
     *
     * @param array<int,int> $tagIds die Tage, die zusammen aufgehoben werden
     */
    private function tauscheAufloesen(array $tagIds, DateTimeImmutable $jetzt): void
    {
        foreach (array_reverse($this->tauscheAnTagen($tagIds, $jetzt->format('Y-m-d'))) as $tausch) { // der neueste zuerst
            if (!$tausch['geht']) {
                continue;
            }
            $andererId = (int) $tausch['tag']['id'];
            $gezaehlt = (int) $tausch['tag']['gezaehlt'] === 1;
            if ($gezaehlt) {
                $this->zaehlungZurueck($andererId);
            }
            foreach ($tausch['zeilen'] as $zeile) {
                $platz = $this->platz($andererId, (int) $zeile['kind_id']);
                $vorher = (string) $zeile['vorher'];
                if ($platz === null) {
                    continue;
                }
                if ($vorher === '') {
                    $this->tun('DELETE FROM plaetze WHERE id = ?', [(int) $platz['id']]);
                } else {
                    $stueck = explode(':', $vorher, 2);
                    $this->tun('UPDATE plaetze SET art = ?, status = ? WHERE id = ?', [$stueck[0], $stueck[1] ?? '', (int) $platz['id']]);
                }
            }
            $this->tun(
                "UPDATE verlauf SET zurueck = 1, zurueck_wer = 'leitung', zurueck_zeit = ? WHERE id IN (?, ?)",
                [$jetzt->format('Y-m-d H:i:s'), (int) $tausch['zeilen'][0]['id'], (int) $tausch['zeilen'][1]['id']]
            );
            $this->anmeldungenAufraeumen($andererId, $jetzt);
            $this->anmeldungenWieder($andererId, (string) $tausch['zeilen'][0]['zeit'], $jetzt);
            if ($gezaehlt) {
                $this->zaehlen($andererId);
            }
        }
    }
}
