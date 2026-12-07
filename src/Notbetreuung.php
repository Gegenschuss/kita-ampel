<?php
// Alles, was die App mit den Daten tut: Gruppen, Kinder, Abwesenheiten, Tage,
// Schritte mit Verlauf und Rückgängig, Zählen, Kommentare, Import.
// Kein HTML, keine Cookies: damit lässt sich jede Regel testen.

declare(strict_types=1);

final class Notbetreuung
{
    /**
     * Bremse bei der Anmeldung: so viele Fehlversuche je Gerät (IP) ... (je IP;
     * für Leitung und Technik gibt es dazu die Gesamtbremse, siehe GESAMT_VERSUCHE)
     */
    public const BREMSE_VERSUCHE = 5;
    /** ... in so vielen Minuten; danach wartet das Gerät (auch die Hilfe nennt diese Zahlen). */
    public const BREMSE_MINUTEN = 15;
    /**
     * Gesamtbremse für Leitung und Technik: so viele Fehlversuche je Art über alle IPs
     * zusammen in BREMSE_MINUTEN; danach wartet jedes unbekannte Gerät, ohne dass das
     * Passwort geprüft wird. Bekannte Geräte (GERAETE_MAX, GERAETE_TAGE) kommen weiter durch.
     */
    public const GESAMT_VERSUCHE = 50;
    /** Die Arten mit Gesamtbremse und bekannten Geräten. */
    public const GESAMT_ARTEN = ['admin', 'technik'];
    /** So viele bekannte Geräte merkt sich die App je Art höchstens (die zuletzt angemeldeten). */
    public const GERAETE_MAX = 20;
    /** So viele Tage nach seiner letzten Anmeldung ist ein Gerät nicht mehr bekannt (Hilfe und „Datenschutz“ nennen die Zahl). */
    public const GERAETE_TAGE = 180;
    /**
     * Beim Tages-Link und beim Team-Link so viele falsche Links je IP in BREMSE_MINUTEN (im Kita-WLAN teilen
     * sich alle eine IP). Danach bekommt ein falscher Link „Zu viele Versuche“; ein gültiger kommt weiter durch,
     * damit alte Links aus einer Gruppe nicht alle Geräte hinter derselben IP aussperren.
     */
    public const LINK_VERSUCHE = 30;
    /** Ab so vielen falschen Links je IP in BREMSE_MINUTEN wartet auch ein gültiger: so bleibt das Raten begrenzt. */
    public const LINK_SPERRE = 300;
    /** So viele sichtbare Kommentare je Tag dürfen die Eltern schreiben; die Leitung ist ausgenommen. */
    public const KOMMENTARE_JE_TAG = 300;
    /** So viele Kommentare je IP in BREMSE_MINUTEN dürfen die Eltern schreiben (gelöschte zählen mit). */
    public const KOMMENTARE_JE_IP = 20;
    /** So lange bleibt die Leitung höchstens angemeldet. */
    public const SITZUNG_STUNDEN = 12;
    /** Mindestlänge der Passwörter. */
    public const ADMIN_PASSWORT_MIN = 10;
    public const ELTERN_PASSWORT_MIN = 6;
    /** Technik: dieselbe Mindestlänge wie bei der Leitung. */
    public const TECHNIK_PASSWORT_MIN = self::ADMIN_PASSWORT_MIN;
    /** So lange bleibt die Technik höchstens angemeldet (kürzer als die Leitung). */
    public const TECHNIK_SITZUNG_STUNDEN = 2;
    /** So viele Einträge behält der Verlauf der Technik. */
    public const TECHNIK_VERLAUF_MAX = 200;
    /**
     * So viele Tage bleiben Kommentare und die Einträge der Vorwarnung (Gelb);
     * danach löscht die App sie (alteTageLoeschen). Zugleich die Schonfrist der Tage: ein
     * fertiger Tag geht frühestens, wenn er so alt ist (tageGrenze). Texte nehmen die Zahl von hier.
     */
    public const AUFHEBEN_TAGE = 14;
    /**
     * Beginn des Kita-Jahres (Monat-Tag), der Stichtag fürs Löschen. Ab dann löscht die
     * App die Tage (Plätze, Anmeldungen, Verlauf) und die Abwesenheiten des alten Kita-Jahres
     * (tageGrenze). Die Zähler der Kinder bleiben. Fest im Code, keine Einstellung.
     */
    public const KITA_JAHR_BEGINN = '08-01';
    /** So viele Tage bleibt die IP-Adresse eines Schritts der Eltern gespeichert; eine eigene Zahl. */
    public const IP_TAGE = 14;
    /**
     * Die Zeichen der Links für die Eltern: Ziffern und Großbuchstaben ohne
     * verwechselbare Zeichen (kein 0 / O, kein 1 / I / L). 31 Zeichen.
     */
    public const LINK_ZEICHEN = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    /** So viele Zeichen hat ein Link: 31^8 = 852.891.037.441 Möglichkeiten. */
    public const LINK_LAENGE = 8;
    /** Art der Fehlversuche beim Öffnen eines Links; gebremst wird nur je IP. */
    public const LINK_ART = 'link';
    /** Art der Fehlversuche beim Team-Link (eigener Zähler, sonst wie LINK_ART). */
    public const TEAM_ART = 'team';
    /** Die Arten mit der Grenze LINK_VERSUCHE und LINK_SPERRE. */
    public const LINK_ARTEN = [self::LINK_ART, self::TEAM_ART];
    /** So viele Einträge behält der Verlauf „Link erneuert“. */
    public const LINK_VERLAUF_MAX = 50;
    /**
     * Fehlversuche (falsches Passwort, falscher Link, Name nicht gefunden) mit
     * IP und Zeit, die älter sind, löscht die App einmal am Tag (im
     * täglichen Lauf von schliessen()) und bei jedem neuen Fehlversuch.
     * Die Seite „Datenschutz“ nennt diese Zahl.
     */
    public const VERSUCHE_STUNDEN = 24;
    /** Längste Texte der Leitung für die Seite „Datenschutz“ (Zeichen). */
    public const DATENSCHUTZ_KONTAKT_MAX = 1000;
    public const DATENSCHUTZ_HINWEISE_MAX = 2000;

    private PDO $db;
    private int $tiefe = 0;
    /** @var callable(int,int):int Quelle für das Los: in der App random_int, im Test einsetzbar. */
    private $zufall;
    /** @var callable(string,string,string,string):void sendet über Ntfy: in der App Ntfy::senden, im Test ersetzt. */
    private $ntfySender;
    /** @var callable(array,string,string,string,string,string):void sendet eine Mail: in der App Mail::senden, im Test ersetzt. */
    private $mailSender;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->zufall = static function (int $min, int $max): int {
            return random_int($min, $max);
        };
        $this->ntfySender = [Ntfy::class, 'senden'];
        $this->mailSender = [Mail::class, 'senden'];
    }

    /** Nur für Tests: eine andere Quelle für das Los, zum Beispiel mit festem Startwert. */
    public function setzeZufall(callable $zufall): void
    {
        $this->zufall = $zufall;
    }

    /**
     * Nur für Tests: statt an Ntfy zu senden, diese Funktion aufrufen
     * (Adresse, Thema, Schlüssel, Text). Sie wirft, wenn Senden scheitern soll.
     */
    public function setzeNtfySender(callable $sender): void
    {
        $this->ntfySender = $sender;
    }

    /**
     * Nur für Tests: statt eine Mail zu senden, diese Funktion aufrufen
     * (Server-Angaben, Name, Absender, Verteiler, Betreff, Text). Sie wirft,
     * wenn Senden scheitern soll.
     */
    public function setzeMailSender(callable $sender): void
    {
        $this->mailSender = $sender;
    }

    // ------------------------------------------------------------ Datenbank

    /** @return array<int,array<string,mixed>> */
    private function alle(string $sql, array $werte = []): array
    {
        $abfrage = $this->db->prepare($sql);
        $abfrage->execute($werte);
        return $abfrage->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string,mixed>|null */
    private function eine(string $sql, array $werte = []): ?array
    {
        $abfrage = $this->db->prepare($sql);
        $abfrage->execute($werte);
        $zeile = $abfrage->fetch(PDO::FETCH_ASSOC);
        return $zeile === false ? null : $zeile;
    }

    /** @return mixed der erste Wert der ersten Zeile oder null */
    private function wert(string $sql, array $werte = [])
    {
        $abfrage = $this->db->prepare($sql);
        $abfrage->execute($werte);
        $wert = $abfrage->fetchColumn();
        return $wert === false ? null : $wert;
    }

    /** Ändernde Anweisung; gibt die Zahl der betroffenen Zeilen zurück. */
    private function tun(string $sql, array $werte = []): int
    {
        $abfrage = $this->db->prepare($sql);
        $abfrage->execute($werte);
        return $abfrage->rowCount();
    }

    /**
     * Mehrere Änderungen als ein Ganzes: entweder alle oder keine.
     * Die Schreibsperre wird sofort geholt, damit zwei gleichzeitige
     * Anmeldungen nicht denselben Platz bekommen.
     *
     * @return mixed
     */
    public function schreiben(callable $arbeit)
    {
        if ($this->tiefe > 0) {
            return $arbeit();
        }
        $this->db->exec('BEGIN IMMEDIATE');
        $this->tiefe = 1;
        try {
            $ergebnis = $arbeit();
            $this->db->exec('COMMIT');
            return $ergebnis;
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        } finally {
            $this->tiefe = 0;
        }
    }

    // -------------------------------------------------------- Einstellungen

    public function einstellung(string $name, string $vorgabe = ''): string
    {
        $wert = $this->wert('SELECT wert FROM einstellungen WHERE name = ?', [$name]);
        return $wert === null ? $vorgabe : (string) $wert;
    }

    public function setze(string $name, string $wert): void
    {
        $this->tun(
            'INSERT INTO einstellungen (name, wert) VALUES (?, ?)
             ON CONFLICT(name) DO UPDATE SET wert = excluded.wert',
            [$name, $wert]
        );
    }

    /** So viele Monate voraus kann der Kalender „Abwesend“ zeigen; ohne Wahl die Vorgabe. */
    public const KALENDER_MONATE = [1, 2, 3, 6];
    public const KALENDER_MONATE_VORGABE = 3;

    /** Die gewählte Zahl der Monate im Kalender „Abwesend“; ein ungültiger Wert gilt als Vorgabe. */
    public function kalenderMonate(): int
    {
        $zahl = (int) $this->einstellung('kalender_monate', (string) self::KALENDER_MONATE_VORGABE);
        return in_array($zahl, self::KALENDER_MONATE, true) ? $zahl : self::KALENDER_MONATE_VORGABE;
    }

    /** Nur 1, 2, 3 oder 6 werden gespeichert; alles andere ändert nichts. */
    public function setzeKalenderMonate(string $wert): void
    {
        $wert = trim($wert);
        if (!in_array($wert, array_map('strval', self::KALENDER_MONATE), true)) {
            throw new Hinweis('Wähl bitte 1, 2, 3 oder 6 Monate.');
        }
        $this->setze('kalender_monate', $wert);
    }

    public function schliesszeit(): string
    {
        $zeit = $this->einstellung('schliesszeit', '18:00');
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $zeit) === 1 ? $zeit : '18:00';
    }

    public function setzeSchliesszeit(string $zeit): void
    {
        $zeit = trim($zeit);
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $zeit) !== 1) {
            throw new Hinweis('Gib die Schließzeit bitte als Uhrzeit an, zum Beispiel 18:00.');
        }
        $this->setze('schliesszeit', $zeit);
    }

    public function vorgabePlaetze(string $bereich): int
    {
        $vorgabe = $bereich === 'U3' ? '12' : '15';
        $zahl = (int) $this->einstellung('plaetze_' . $bereich, $vorgabe);
        return $zahl >= 1 ? $zahl : (int) $vorgabe;
    }

    public function setzeVorgabePlaetze(string $bereich, int $plaetze): void
    {
        $this->bereichPruefen($bereich);
        $this->plaetzePruefen($plaetze);
        $this->setze('plaetze_' . $bereich, (string) $plaetze);
    }

    /**
     * Höchstens so viele Plätze dieses Bereichs sind sichere Plätze, 0 bis 99
     * (0 = alle Plätze sind Notplätze). Gilt ab dem nächsten Auslösen: Ein
     * ausgelöster Tag merkt sich seine Zahl (sicherAmTag) und ändert sie nur
     * über sicherAendern(). Ohne eigene Zahl für den Bereich gilt die frühere
     * gemeinsame Zahl beider Bereiche, ohne sie oder bei einem unbrauchbaren
     * Wert die Vorgabe.
     */
    public function sicherePlaetze(string $bereich): int
    {
        $this->bereichPruefen($bereich);
        foreach (['sichere_' . $bereich, 'sichere_plaetze'] as $name) {
            $wert = $this->einstellung($name);
            if (preg_match('/^\d{1,2}$/', $wert) === 1) {
                return (int) $wert;
            }
        }
        return NB_SICHERE_PLAETZE_VORGABE;
    }

    public function setzeSicherePlaetze(string $bereich, int $sicher): void
    {
        $this->bereichPruefen($bereich);
        if ($sicher < 0 || $sicher > 99) {
            throw new Hinweis('Gib bei den sicheren Plätzen für ' . nb_bereich_name($bereich) . ' bitte eine Zahl zwischen 0 und 99 an.');
        }
        $this->setze('sichere_' . $bereich, (string) $sicher);
    }

    /**
     * Höchstens so viele Plätze dieses Tages sind sichere Plätze: die Zahl, mit
     * der er ausgelöst (oder zuletzt geändert) wurde. Ein älterer Tag ohne Zahl
     * rechnet mit der Vorgabe.
     */
    public static function sicherAmTag(array $tag): int
    {
        $wert = $tag['sichere_plaetze'] ?? null;
        if ($wert === null || $wert === '' || (int) $wert < 0 || (int) $wert > 99) {
            return NB_SICHERE_PLAETZE_VORGABE;
        }
        return (int) $wert;
    }

    /**
     * So werden die freien Plätze vergeben: 'sofort' (Vorgabe, wer zuerst kommt),
     * 'losen' oder 'reihe'. Gilt ab dem nächsten Auslösen; ein ausgelöster Tag merkt sich seine Art.
     */
    public function vergabeArt(): string
    {
        return Vergabe::art($this->einstellung('vergabe_art', 'sofort'));
    }

    /** Wie lange das Anmelden nach dem Auslösen dauert (Minuten), Vorgabe 60. */
    public function anmeldenMinuten(): int
    {
        $zahl = (int) $this->einstellung('anmelden_minuten', '60');
        return $zahl >= 1 && $zahl <= 1440 ? $zahl : 60;
    }

    public function setzeVergabe(string $art, int $minuten): void
    {
        if (!in_array($art, Vergabe::ARTEN, true)) {
            throw new Hinweis('Wähl bitte aus, wie die freien Plätze vergeben werden.');
        }
        if ($minuten < 1 || $minuten > 1440) {
            throw new Hinweis('Das Anmelden dauert zwischen 1 und 1440 Minuten (24 Stunden).');
        }
        $this->setze('vergabe_art', $art);
        $this->setze('anmelden_minuten', (string) $minuten);
    }

    private function bereichPruefen(string $bereich): void
    {
        if (!isset(NB_BEREICHE[$bereich])) {
            throw new Hinweis('Unbekannter Bereich.');
        }
    }

    private function plaetzePruefen(int $plaetze): void
    {
        if ($plaetze < 1 || $plaetze > 99) {
            throw new Hinweis('Die Platzzahl muss zwischen 1 und 99 liegen.');
        }
    }

    private function datumPruefen(string $datum): void
    {
        if (!nb_datum_gueltig($datum)) {
            throw new Hinweis('Das Datum ist nicht gültig.');
        }
    }

    /**
     * Rot setzen geht nur ab heute: ein vergangener Tag würde beim nächsten Aufruf sofort geschlossen und gezählt.
     * Dasselbe gilt für heute, wenn die Schließzeit schon vorbei ist: dann geht es erst ab morgen.
     */
    private function nichtVergangenPruefen(string $datum, DateTimeImmutable $jetzt): void
    {
        $heute = $jetzt->format('Y-m-d');
        if ($datum < $heute) {
            throw new Hinweis('Der ' . nb_datum_kurz($datum) . ' ist schon vorbei. Rot setzen geht nur ab heute.');
        }
        if ($datum === $heute && $jetzt->format('H:i') >= $this->schliesszeit()) {
            throw new Hinweis('Heute ist die Schließzeit (' . $this->schliesszeit() . ' Uhr) schon vorbei, der Tag wäre sofort geschlossen und gezählt. '
                . 'Rot setzen geht jetzt erst ab morgen.');
        }
    }

    // -------------------------------------------------------------- Gruppen

    /** @return array<int,array<string,mixed>> */
    public function gruppen(): array
    {
        return $this->alle(
            "SELECT g.*, (SELECT COUNT(*) FROM kinder k WHERE k.gruppe_id = g.id AND k.aktiv = 1) AS anzahl
             FROM gruppen g
             ORDER BY CASE g.bereich WHEN 'U3' THEN 0 ELSE 1 END, g.position, g.id"
        );
    }

    public function gruppe(int $id): ?array
    {
        return $this->eine('SELECT * FROM gruppen WHERE id = ?', [$id]);
    }

    private function nameSaeubern(string $text, string $was, int $max, bool $pflicht): string
    {
        $sauber = nb_text($text);
        if ($sauber === null) {
            throw new Hinweis($was . ': der Text enthält ungültige Zeichen.');
        }
        $sauber = (string) preg_replace('/\s+/u', ' ', $sauber);
        if ($pflicht && $sauber === '') {
            throw new Hinweis($was . ' fehlt.');
        }
        if (nb_laenge($sauber) > $max) {
            throw new Hinweis($was . ' ist zu lang (höchstens ' . $max . ' Zeichen).');
        }
        return $sauber;
    }

    public function gruppeAnlegen(string $name, string $bereich): int
    {
        $name = $this->nameSaeubern($name, 'Der Name der Gruppe', 40, true);
        $this->bereichPruefen($bereich);
        return (int) $this->schreiben(function () use ($name, $bereich) {
            if ($this->eine('SELECT id FROM gruppen WHERE name = ? AND bereich = ?', [$name, $bereich]) !== null) {
                throw new Hinweis('Diese Gruppe gibt es schon.');
            }
            $position = (int) $this->wert('SELECT COALESCE(MAX(position), 0) + 1 FROM gruppen WHERE bereich = ?', [$bereich]);
            $this->tun('INSERT INTO gruppen (name, bereich, position) VALUES (?, ?, ?)', [$name, $bereich, $position]);
            return (int) $this->db->lastInsertId();
        });
    }

    public function gruppeAendern(int $id, string $name, int $position): void
    {
        $name = $this->nameSaeubern($name, 'Der Name der Gruppe', 40, true);
        $this->schreiben(function () use ($id, $name, $position) {
            $gruppe = $this->gruppe($id);
            if ($gruppe === null) {
                throw new Hinweis('Die Gruppe gibt es nicht mehr.');
            }
            $doppelt = $this->eine(
                'SELECT id FROM gruppen WHERE name = ? AND bereich = ? AND id <> ?',
                [$name, $gruppe['bereich'], $id]
            );
            if ($doppelt !== null) {
                throw new Hinweis('Eine Gruppe mit diesem Namen gibt es schon.');
            }
            $this->tun('UPDATE gruppen SET name = ?, position = ? WHERE id = ?', [$name, $position, $id]);
        });
    }

    public function gruppeLoeschen(int $id): void
    {
        $this->schreiben(function () use ($id) {
            if ((int) $this->wert('SELECT COUNT(*) FROM kinder WHERE gruppe_id = ?', [$id]) > 0) {
                throw new Hinweis('In der Gruppe stehen noch Kinder (auch ausgetragene). Setze sie bitte erst in eine andere Gruppe.');
            }
            $this->tun('DELETE FROM gruppen WHERE id = ?', [$id]);
        });
    }

    // --------------------------------------------------------------- Kinder

    private const KIND_SQL =
        'SELECT k.*, g.name AS gruppe, g.bereich AS bereich, g.position AS gruppe_pos
         FROM kinder k JOIN gruppen g ON g.id = k.gruppe_id';

    private const KIND_ORDNUNG =
        " ORDER BY CASE g.bereich WHEN 'U3' THEN 0 ELSE 1 END, g.position, g.id, k.vorname COLLATE NOCASE, k.zusatz COLLATE NOCASE, k.id";

    /**
     * @return array<int,array<string,mixed>>
     */
    public function kinder(?string $bereich = null, bool $nurAktive = true): array
    {
        $wo = [];
        $werte = [];
        if ($bereich !== null) {
            $wo[] = 'g.bereich = ?';
            $werte[] = $bereich;
        }
        if ($nurAktive) {
            $wo[] = 'k.aktiv = 1';
        }
        $sql = self::KIND_SQL . (count($wo) > 0 ? ' WHERE ' . implode(' AND ', $wo) : '') . self::KIND_ORDNUNG;
        return $this->alle($sql, $werte);
    }

    public function kind(int $id): ?array
    {
        return $this->eine(self::KIND_SQL . ' WHERE k.id = ?', [$id]);
    }

    /**
     * Ein Kind nach dem eingetippten Namen und der Gruppe finden.
     * Verglichen wird ohne Rücksicht auf Groß- und Kleinschreibung und auf
     * Leerzeichen am Rand. Zuerst der ganze Name (Vorname und Zusatz), dann
     * der Vorname allein. Nur ein eindeutiger Treffer zählt: heißen in der
     * Gruppe zwei Kinder gleich, braucht es den Zusatz. Ausgetragene Kinder
     * werden nicht gefunden.
     */
    public function kindFinden(string $name, int $gruppeId): ?array
    {
        $gesucht = nb_vergleichsform($name);
        if ($gesucht === '' || strlen($gesucht) > 200) {
            return null;
        }
        $ganz = [];
        $vorname = [];
        foreach ($this->alle(self::KIND_SQL . ' WHERE k.gruppe_id = ? AND k.aktiv = 1 ORDER BY k.id', [$gruppeId]) as $kind) {
            if (nb_vergleichsform(nb_kindname($kind)) === $gesucht) {
                $ganz[] = $kind;
            }
            if (nb_vergleichsform((string) $kind['vorname']) === $gesucht) {
                $vorname[] = $kind;
            }
        }
        if (count($ganz) === 1) {
            return $ganz[0];
        }
        return count($ganz) === 0 && count($vorname) === 1 ? $vorname[0] : null;
    }

    /** Durchschnitt der Zähler der aktiven Kinder eines Bereichs. */
    public function durchschnitt(string $bereich, ?int $ohneKind = null): float
    {
        $zaehler = [];
        foreach ($this->kinder($bereich) as $kind) {
            if ($ohneKind !== null && (int) $kind['id'] === $ohneKind) {
                continue;
            }
            $zaehler[] = (float) $kind['zaehler'];
        }
        return Vergabe::durchschnitt($zaehler);
    }

    private function doppeltPruefen(string $vorname, string $zusatz, string $bereich, ?int $ohneKind): void
    {
        foreach ($this->kinder($bereich) as $anderes) {
            if ($ohneKind !== null && (int) $anderes['id'] === $ohneKind) {
                continue;
            }
            if (strcasecmp((string) $anderes['vorname'], $vorname) === 0
                && strcasecmp((string) $anderes['zusatz'], $zusatz) === 0) {
                throw new Hinweis(
                    'Ein Kind mit diesem Namen gibt es in ' . nb_bereich_name($bereich)
                    . ' schon. Gib bitte einen Zusatz an, zum Beispiel den ersten Buchstaben des Nachnamens.'
                );
            }
        }
    }

    /**
     * Ein Kind aufnehmen. Es startet mit dem Durchschnitt der Zähler seines
     * Bereichs; den Zähler führt danach die App allein.
     */
    public function kindAnlegen(
        string $vorname,
        string $zusatz,
        int $gruppeId,
        ?string $letzterPlatz = null
    ): int {
        $vorname = $this->nameSaeubern($vorname, 'Der Vorname', 40, true);
        $zusatz = $this->nameSaeubern($zusatz, 'Der Zusatz', 20, false);
        if ($letzterPlatz !== null) {
            $this->datumPruefen($letzterPlatz);
        }
        return (int) $this->schreiben(function () use ($vorname, $zusatz, $gruppeId, $letzterPlatz) {
            $gruppe = $this->gruppe($gruppeId);
            if ($gruppe === null) {
                throw new Hinweis('Die Gruppe gibt es nicht.');
            }
            $bereich = (string) $gruppe['bereich'];
            $this->doppeltPruefen($vorname, $zusatz, $bereich, null);
            $start = $this->durchschnitt($bereich);
            // Die alte Spalte haelfte (NOT NULL) bleibt in der Tabelle; sie bekommt einen festen Wert.
            $this->tun(
                "INSERT INTO kinder (vorname, zusatz, gruppe_id, haelfte, zaehler, letzter_platz, aktiv, erstellt)
                 VALUES (?, ?, ?, 'A', ?, ?, 1, ?)",
                [$vorname, $zusatz, $gruppeId, $start, $letzterPlatz, gmdate('Y-m-d H:i:s')]
            );
            return (int) $this->db->lastInsertId();
        });
    }

    /**
     * Ein Kind ändern. Den Zähler ändert die Leitung nicht, ihn führt die App
     * allein (Zählen beim Schließen des Tages). Wechselt das Kind den Bereich
     * (U3 nach Ü3), startet es dort mit dem Durchschnitt des neuen Bereichs.
     */
    public function kindAendern(
        int $id,
        string $vorname,
        string $zusatz,
        int $gruppeId,
        bool $aktiv
    ): void {
        $vorname = $this->nameSaeubern($vorname, 'Der Vorname', 40, true);
        $zusatz = $this->nameSaeubern($zusatz, 'Der Zusatz', 20, false);
        $this->schreiben(function () use ($id, $vorname, $zusatz, $gruppeId, $aktiv) {
            $kind = $this->kind($id);
            if ($kind === null) {
                throw new Hinweis('Das Kind gibt es nicht mehr.');
            }
            $gruppe = $this->gruppe($gruppeId);
            if ($gruppe === null) {
                throw new Hinweis('Die Gruppe gibt es nicht.');
            }
            $bereich = (string) $gruppe['bereich'];
            if ($aktiv) {
                $this->doppeltPruefen($vorname, $zusatz, $bereich, $id);
            }
            if ($bereich !== (string) $kind['bereich']) {
                // Ein Platz oder eine Anmeldung an einem Tag, der noch nicht gezählt ist, gehört zum alten Bereich:
                // nach dem Wechsel ließe er sich weder abgeben noch streichen und fehlte bei den freien Plätzen.
                $laufend = $this->wert(
                    "SELECT MIN(t.datum) FROM tage t
                     WHERE (t.status = 'offen' OR t.gezaehlt = 0)
                       AND (EXISTS (SELECT 1 FROM plaetze p WHERE p.tag_id = t.id AND p.kind_id = ?)
                            OR EXISTS (SELECT 1 FROM anmeldungen a WHERE a.tag_id = t.id AND a.kind_id = ?))",
                    [$id, $id]
                );
                if ($laufend !== null) {
                    throw new Hinweis(nb_kindname($kind) . ' steht noch bei einem Tag, der nicht geschlossen ist (' . nb_datum_kurz((string) $laufend)
                        . '). In eine Gruppe des anderen Bereichs geht es, sobald der Tag geschlossen und gezählt ist.');
                }
                // Nur beim Wechsel des Bereichs; sonst bleibt der Zähler in der Datenbank, wie er ist.
                $this->tun('UPDATE kinder SET zaehler = ? WHERE id = ?', [$this->durchschnitt($bereich, $id), $id]);
            }
            $this->tun(
                'UPDATE kinder SET vorname = ?, zusatz = ?, gruppe_id = ?, aktiv = ? WHERE id = ?',
                [$vorname, $zusatz, $gruppeId, $aktiv ? 1 : 0, $id]
            );
        });
    }

    /**
     * Ein Kind ganz löschen (nur die Leitung). Geht nur bei einem Kind,
     * das schon von der Liste genommen ist, und nur, wenn es an keinem Tag, der
     * noch nicht geschlossen und gezählt ist, einen Platz oder eine Anmeldung
     * hat. Gelöscht werden in einem Schritt seine Plätze, Anmeldungen,
     * Schritte im Verlauf, Abwesenheiten und das Kind selbst. Die Zähler der
     * anderen Kinder und die Zählung der Tage bleiben, wie sie sind.
     */
    public function kindLoeschen(int $id): void
    {
        $this->schreiben(function () use ($id): void {
            $kind = $this->kind($id);
            if ($kind === null) {
                throw new Hinweis('Das Kind gibt es nicht mehr.');
            }
            if ((int) $kind['aktiv'] === 1) {
                throw new Hinweis(nb_kindname($kind) . ' steht noch auf der Liste. Nimm es bitte zuerst von der Liste (bei „Auf der Liste“ „nein“ wählen), dann kannst du es ganz löschen.');
            }
            $laufend = $this->wert(
                "SELECT MIN(t.datum) FROM tage t
                 WHERE (t.status = 'offen' OR t.gezaehlt = 0)
                   AND (EXISTS (SELECT 1 FROM plaetze p WHERE p.tag_id = t.id AND p.kind_id = ?)
                        OR EXISTS (SELECT 1 FROM anmeldungen a WHERE a.tag_id = t.id AND a.kind_id = ?))",
                [$id, $id]
            );
            if ($laufend !== null) {
                throw new Hinweis(nb_kindname($kind) . ' steht noch bei einem Tag, der nicht geschlossen ist (' . nb_datum_kurz((string) $laufend)
                    . '). Ganz löschen geht, sobald der Tag geschlossen und gezählt ist.');
            }
            $this->tun('DELETE FROM tausch_angebote WHERE von_kind_id = ? OR an_kind_id = ?', [$id, $id]);
            $this->tun('DELETE FROM verlauf WHERE kind_id = ?', [$id]);
            $this->tun('DELETE FROM anmeldungen WHERE kind_id = ?', [$id]);
            $this->tun('DELETE FROM plaetze WHERE kind_id = ?', [$id]);
            $this->tun('DELETE FROM abwesenheiten WHERE kind_id = ?', [$id]);
            $this->tun('DELETE FROM kinder WHERE id = ?', [$id]);
            // Am Kommentar steht der Vorname als Absender („Eltern von …“, Web::elternPost). Dort fällt er heraus;
            // stand nur dieses Kind da, steht danach „Eltern“. Den freien Text der Kommentare ändert das nicht.
            $name = nb_kindname($kind);
            foreach ($this->alle("SELECT id, von FROM kommentare WHERE von LIKE 'Eltern von %'") as $kommentar) {
                $namen = explode(' und ', substr((string) $kommentar['von'], strlen('Eltern von ')));
                $rest = array_values(array_filter($namen, static function (string $n) use ($name): bool {
                    return $n !== $name;
                }));
                if (count($rest) !== count($namen)) {
                    $von = count($rest) === 0 ? 'Eltern' : 'Eltern von ' . implode(' und ', $rest);
                    $this->tun('UPDATE kommentare SET von = ? WHERE id = ?', [$von, (int) $kommentar['id']]);
                }
            }
        });
    }

    // -------------------------------------------------------- Abwesenheiten

    /** @return array<int,array<string,mixed>> */
    public function abwesenheiten(string $abDatum): array
    {
        return $this->alle(
            'SELECT a.*, k.vorname, k.zusatz, g.name AS gruppe, g.bereich
             FROM abwesenheiten a JOIN kinder k ON k.id = a.kind_id JOIN gruppen g ON g.id = k.gruppe_id
             WHERE a.bis >= ?
             ORDER BY a.von, a.bis, k.vorname COLLATE NOCASE, a.id',
            [$abDatum]
        );
    }

    public function abwesenheitAnlegen(int $kindId, string $von, string $bis, string $grund = ''): int
    {
        $this->datumPruefen($von);
        $this->datumPruefen($bis);
        if ($bis < $von) {
            throw new Hinweis('Das Ende liegt vor dem Anfang.');
        }
        $grund = $this->nameSaeubern($grund, 'Der Grund', 40, false);
        if ($this->kind($kindId) === null) {
            throw new Hinweis('Das Kind gibt es nicht.');
        }
        $this->tun(
            'INSERT INTO abwesenheiten (kind_id, von, bis, grund) VALUES (?, ?, ?, ?)',
            [$kindId, $von, $bis, $grund]
        );
        return (int) $this->db->lastInsertId();
    }

    public function abwesenheitLoeschen(int $id): void
    {
        $this->tun('DELETE FROM abwesenheiten WHERE id = ?', [$id]);
    }

    /**
     * Kalender der Leitung: für ein Kind die Tage von..bis setzen.
     * 'abwesend' trägt ein, 'frei' nimmt den Eintrag weg. Was
     * vorher in dem Bereich stand, wird ersetzt; Einträge, die über den Bereich
     * hinausragen, bleiben davor und dahinter stehen. Gleiche Einträge, die
     * aneinanderstoßen, werden zu einem.
     */
    public function abwesenheitSetzen(int $kindId, string $von, string $bis, string $art): void
    {
        $this->datumPruefen($von);
        $this->datumPruefen($bis);
        if ($bis < $von) {
            [$von, $bis] = [$bis, $von];
        }
        if (!in_array($art, ['abwesend', 'frei'], true)) {
            throw new Hinweis('Unbekannte Markierung.');
        }
        if (nb_tag_weiter($von, 400) < $bis) {
            throw new Hinweis('Der Zeitraum ist zu lang.');
        }
        if ($this->kind($kindId) === null) {
            throw new Hinweis('Das Kind gibt es nicht.');
        }
        $this->schreiben(function () use ($kindId, $von, $bis, $art): void {
            $treffer = $this->alle(
                'SELECT * FROM abwesenheiten WHERE kind_id = ? AND von <= ? AND bis >= ? ORDER BY id',
                [$kindId, $bis, $von]
            );
            foreach ($treffer as $alt) {
                $altVon = (string) $alt['von'];
                $altBis = (string) $alt['bis'];
                $this->tun('DELETE FROM abwesenheiten WHERE id = ?', [(int) $alt['id']]);
                if ($altVon < $von) {
                    $this->tun(
                        'INSERT INTO abwesenheiten (kind_id, von, bis, grund) VALUES (?, ?, ?, ?)',
                        [$kindId, $altVon, nb_tag_weiter($von, -1), (string) $alt['grund']]
                    );
                }
                if ($altBis > $bis) {
                    $this->tun(
                        'INSERT INTO abwesenheiten (kind_id, von, bis, grund) VALUES (?, ?, ?, ?)',
                        [$kindId, nb_tag_weiter($bis, 1), $altBis, (string) $alt['grund']]
                    );
                }
            }
            if ($art === 'frei') {
                return;
            }
            // Mit gleichen Einträgen direkt davor und dahinter zusammenlegen.
            $nachbarn = $this->alle(
                'SELECT * FROM abwesenheiten WHERE kind_id = ? AND grund = ? AND (bis = ? OR von = ?)',
                [$kindId, $art, nb_tag_weiter($von, -1), nb_tag_weiter($bis, 1)]
            );
            foreach ($nachbarn as $n) {
                $von = min($von, (string) $n['von']);
                $bis = max($bis, (string) $n['bis']);
                $this->tun('DELETE FROM abwesenheiten WHERE id = ?', [(int) $n['id']]);
            }
            $this->tun(
                'INSERT INTO abwesenheiten (kind_id, von, bis, grund) VALUES (?, ?, ?, ?)',
                [$kindId, $von, $bis, $art]
            );
        });
    }

    /**
     * Für die Kalender-Tabelle: je Kind die markierten Tage von..bis.
     * Jeder Eintrag gilt als 'abwesend', gleich welcher Grund daran steht
     * (auch alte Einträge mit "krank").
     *
     * @return array<int,array<string,string>> Kind-Nummer => [Datum => 'abwesend']
     */
    public function abwesenheitenRaster(string $von, string $bis): array
    {
        $raster = [];
        $zeilen = $this->alle(
            'SELECT kind_id, von, bis, grund FROM abwesenheiten WHERE von <= ? AND bis >= ? ORDER BY id',
            [$bis, $von]
        );
        foreach ($zeilen as $zeile) {
            $tag = max($von, (string) $zeile['von']);
            $ende = min($bis, (string) $zeile['bis']);
            while ($tag <= $ende) {
                $raster[(int) $zeile['kind_id']][$tag] = 'abwesend';
                $tag = nb_tag_weiter($tag, 1);
            }
        }
        return $raster;
    }

    /**
     * Die Tage von..bis, an denen schon ausgelöst ist, je mit den Abholzeiten
     * ihrer Bereiche (abholZeilen; leer = keine Abholzeit eingetragen).
     *
     * @return array<string,array<int,string>> Datum => Zeilen wie „U3: Abholung bis 14:00“
     */
    public function ausgeloesteTage(string $von, string $bis): array
    {
        $jeDatum = [];
        foreach ($this->alle('SELECT * FROM tage WHERE datum >= ? AND datum <= ? ORDER BY datum', [$von, $bis]) as $zeile) {
            $jeDatum[(string) $zeile['datum']][(string) $zeile['bereich']] = $zeile;
        }
        return array_map([self::class, 'abholZeilen'], $jeDatum);
    }

    /** @return array<int,bool> Kind-Nummer => true */
    public function abwesendAm(string $datum): array
    {
        $ids = [];
        foreach ($this->alle('SELECT DISTINCT kind_id FROM abwesenheiten WHERE von <= ? AND bis >= ?', [$datum, $datum]) as $zeile) {
            $ids[(int) $zeile['kind_id']] = true;
        }
        return $ids;
    }

    // ---------------------------------------------------------------- Ampel
    //
    // Grün: nichts ausgelöst, nicht vorgewarnt. Gelb: die Leitung hat für den
    // Tag vorgewarnt. Rot: für den Tag ist Notbetreuung ausgelöst (schlägt Gelb).
    // Gelb gilt je Tag und steht als JSON (Datum => Hinweis) in den Einstellungen.

    /** @return array<string,string> Datum => Hinweis der Leitung (auch leer) */
    private function gelbTage(): array
    {
        $roh = json_decode($this->einstellung('ampel_gelb', '{}'), true);
        $tage = [];
        if (is_array($roh)) {
            foreach ($roh as $datum => $hinweis) {
                if (nb_datum_gueltig((string) $datum) && is_string($hinweis)) {
                    $tage[(string) $datum] = $hinweis;
                }
            }
        }
        ksort($tage);
        return $tage;
    }

    /** Hinweis der Leitung, wenn der Tag auf Gelb steht (auch ''), sonst null. */
    public function gelbAm(string $datum): ?string
    {
        return $this->gelbTage()[$datum] ?? null;
    }

    /** @return array<int,string> Tage ab einem Datum, die auf Gelb stehen */
    public function gelbDatenAb(string $datum, int $hoechstens = 14): array
    {
        $daten = [];
        foreach (array_keys($this->gelbTage()) as $tag) {
            if ($tag >= $datum && count($daten) < $hoechstens) {
                $daten[] = $tag;
            }
        }
        return $daten;
    }

    /** Gelb für einen Tag ein- oder ausschalten; vergangene Tage fallen dabei heraus. */
    public function setzeGelb(string $datum, bool $an, string $hinweis, string $heute): void
    {
        $this->datumPruefen($datum);
        if ($datum < $heute) {
            throw new Hinweis('Der Tag ist vorbei, für ihn kannst du die Ampel nicht mehr schalten.');
        }
        $sauber = trim((string) preg_replace('/\s+/u', ' ', (string) nb_text($hinweis)));
        if (nb_laenge($sauber) > 200) {
            throw new Hinweis('Der Hinweis ist zu lang (höchstens 200 Zeichen).');
        }
        $tage = [];
        foreach ($this->gelbTage() as $tag => $text) {
            if ($tag >= $heute) {
                $tage[$tag] = $text;
            }
        }
        if ($an) {
            $tage[$datum] = $sauber;
        } else {
            unset($tage[$datum]);
        }
        $this->setze('ampel_gelb', (string) json_encode((object) $tage, JSON_UNESCAPED_UNICODE));
    }

    /** Farbe der Ampel für einen Tag: 'rot', 'gelb' oder 'gruen'. */
    public function ampel(string $datum): string
    {
        if (count($this->tageAm($datum)) > 0) {
            return 'rot';
        }
        return $this->gelbAm($datum) !== null ? 'gelb' : 'gruen';
    }

    // ----------------------------------------------------------------- Tage

    public function tag(string $datum, string $bereich): ?array
    {
        return $this->eine('SELECT * FROM tage WHERE datum = ? AND bereich = ?', [$datum, $bereich]);
    }

    public function tagNachId(int $id): ?array
    {
        return $this->eine('SELECT * FROM tage WHERE id = ?', [$id]);
    }

    /** @return array<string,array<string,mixed>> Bereich => Tag */
    public function tageAm(string $datum): array
    {
        $tage = [];
        foreach ($this->alle("SELECT * FROM tage WHERE datum = ? ORDER BY CASE bereich WHEN 'U3' THEN 0 ELSE 1 END", [$datum]) as $tag) {
            $tage[(string) $tag['bereich']] = $tag;
        }
        return $tage;
    }

    /** @return array<int,string> Daten mit ausgelöster Notbetreuung ab einem Tag */
    public function datenAb(string $datum, int $hoechstens = 14): array
    {
        $daten = [];
        foreach ($this->alle('SELECT DISTINCT datum FROM tage WHERE datum >= ? ORDER BY datum LIMIT ' . (int) $hoechstens, [$datum]) as $zeile) {
            $daten[] = (string) $zeile['datum'];
        }
        return $daten;
    }

    /**
     * @param int|null $hoechstens null = alle Daten, die es noch gibt (bis zu einem Kita-Jahr, etwa 250 Daten)
     * @return array<int,string> die letzten Daten mit Notbetreuung, neueste zuerst
     */
    public function letzteDaten(?int $hoechstens = null): array
    {
        $daten = [];
        $grenze = $hoechstens === null ? '' : ' LIMIT ' . (int) $hoechstens;
        foreach ($this->alle('SELECT DISTINCT datum FROM tage ORDER BY datum DESC' . $grenze) as $zeile) {
            $daten[] = (string) $zeile['datum'];
        }
        return $daten;
    }

    private function belegt(int $tagId): int
    {
        return (int) $this->wert("SELECT COUNT(*) FROM plaetze WHERE tag_id = ? AND status = 'belegt'", [$tagId]);
    }

    /** Freie Plätze eines Tages (das sind die freien Notplätze). */
    public function frei(array $tag): int
    {
        return max(0, (int) $tag['plaetze'] - $this->belegt((int) $tag['id']));
    }

    // ---------------------------------------------------------- Abholzeit
    //
    // Je Tag und Bereich darf die Leitung eintragen, bis wann die Eltern ihr Kind
    // abholen (Spalte tage.abholen_bis, "14:00"; leer = keine Angabe). Sie gehört
    // zum Tag und geht mit ihm (Rot aufheben, Löschen der alten Tage). Kein Eintrag
    // im Verlauf: der Verlauf hat je Zeile ein Kind, die Abholzeit gilt für alle.

    /** Der Satz für Eltern und Leitung: „Abholung bis 14:00“. */
    public const ABHOLEN_SATZ = 'Abholung bis ';

    /**
     * Die Abholzeit aus einer Eingabe: leer = null (keine Angabe), sonst eine
     * gültige Uhrzeit "H:MM" oder "HH:MM" (00:00 bis 23:59), zurück als "HH:MM".
     * Alles andere: Hinweis, nichts gespeichert.
     */
    public static function abholzeitPruefen(string $roh): ?string
    {
        $roh = trim($roh);
        if ($roh === '') {
            return null;
        }
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $roh, $m) !== 1) {
            throw new Hinweis('Gib die Abholzeit bitte als Uhrzeit an, zum Beispiel 14:00, oder lass das Feld leer. Es ist nichts geändert.');
        }
        return str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2];
    }

    /** Die gespeicherte Abholzeit eines Tages, '' = keine. */
    public static function abholzeit(array $tag): string
    {
        return (string) ($tag['abholen_bis'] ?? '');
    }

    /**
     * Die Abholzeit eines Tages eintragen, ändern oder leeren (nur Leitung, in
     * jedem Stand des Tages). Gibt die neue Abholzeit zurück, null = keine.
     */
    public function abholzeitAendern(int $tagId, string $roh): ?string
    {
        $zeit = self::abholzeitPruefen($roh);
        $this->schreiben(function () use ($tagId, $zeit): void {
            if ($this->tagNachId($tagId) === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            $this->tun('UPDATE tage SET abholen_bis = ? WHERE id = ?', [$zeit, $tagId]);
        });
        return $zeit;
    }

    /**
     * Die Abholzeiten der roten Bereiche, je eine Zeile wie „U3: Abholung bis 14:00“
     * (nur Bereiche mit Abholzeit, U3 zuerst).
     *
     * @param array<string,array<string,mixed>> $tage Bereich => Tag (wie tageAm)
     * @return array<int,string>
     */
    public static function abholZeilen(array $tage): array
    {
        $zeilen = [];
        foreach (NB_BEREICHE as $bereich => $name) {
            $zeit = isset($tage[$bereich]) ? self::abholzeit($tage[$bereich]) : '';
            if ($zeit !== '') {
                $zeilen[] = $name . ': ' . self::ABHOLEN_SATZ . $zeit;
            }
        }
        return $zeilen;
    }

    /** Vorschlag für das Ende des Anmeldens beim Auslösen: jetzt + die eingestellten Minuten ("2026-12-02 08:00"). */
    public function anmeldenBisVorschlag(DateTimeImmutable $jetzt): string
    {
        return $jetzt->modify('+' . $this->anmeldenMinuten() . ' minutes')->format('Y-m-d H:i');
    }

    /**
     * Das Ende des Anmeldens prüfen: eine gültige Zeit, nicht vorbei und
     * vor dem Schließen des Tages. Ohne Angabe: jetzt + die eingestellten Minuten.
     *
     * @return string "2026-12-02 08:00:00"
     */
    private function anmeldenBisPruefen(string $datum, ?string $bis, DateTimeImmutable $jetzt): string
    {
        $bis = $bis === null ? $this->anmeldenBisVorschlag($jetzt) : trim(str_replace('T', ' ', $bis));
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
     * Anmeldens ($anmeldenBis "2026-12-02 08:00"; ohne Angabe jetzt + die
     * eingestellten Minuten). Bei 'sofort' ist alles wie bisher.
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
        // Der Tag steht jetzt auf Rot: einmal je Tag die Mitteilung über Ntfy (erst nach dem Speichern).
        // Bei einem Zeitraum nur für seinen ersten neuen Tag (siehe zeitraumAusloesen).
        if ($mitteilung) {
            $this->ntfyBeiRot($datum, $jetzt);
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

    /** So viele Kalendertage darf ein Zeitraum beim Auslösen höchstens umfassen. */
    public const ZEITRAUM_TAGE = 31;

    /**
     * Einen Zeitraum für einen Bereich rot setzen: Tag für Tag mit ausloesen(),
     * ältester zuerst, damit die Plätze früherer Tage vorläufig mitzählen (wer
     * heute einen Platz hat, steht morgen hinten). Samstag und Sonntag und Tage,
     * die für den Bereich schon rot sind, werden übersprungen. Bricht ein Tag
     * ab, bleiben die schon angelegten Tage; die Meldung nennt, bis wohin es ging.
     * Die Mitteilung über Ntfy geht einmal, für den ersten neuen Tag. Eine
     * Abholzeit ($abholenBis) gilt für jeden neuen Tag des Zeitraums.
     *
     * @return array{angelegt:array<int,string>,schon:array<int,string>} die neuen und die schon roten Daten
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
        $ergebnis = ['angelegt' => [], 'schon' => []];
        for ($tag = $von; $tag <= $bis; $tag = nb_tag_weiter($tag, 1)) {
            if (self::istWochenende($tag)) {
                continue;
            }
            if ($this->tag($tag, $bereich) !== null) {
                $ergebnis['schon'][] = $tag;
                continue;
            }
            try {
                $this->ausloesen($tag, $bereich, $plaetze, $jetzt, $anmeldenBis, count($ergebnis['angelegt']) === 0, $abholenBis);
            } catch (Hinweis $e) {
                if (count($ergebnis['angelegt']) === 0) {
                    throw $e;
                }
                $letzter = $ergebnis['angelegt'][count($ergebnis['angelegt']) - 1];
                throw new Hinweis('Rot ist bis ' . nb_datum_kurz($letzter) . ' gesetzt. Am ' . nb_datum_kurz($tag)
                    . ' ging es nicht weiter: ' . $e->getMessage());
            }
            $ergebnis['angelegt'][] = $tag;
        }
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

    /** Die Aktion im Verlauf für einen Platz, der beim Reduzieren weggefallen ist: 'reduziert:VON:AUF:I/N'. */
    public const REDUZIERT = 'reduziert';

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
                throw new Hinweis('Achtung: Alle Plätze sind bereits belegt. Bei ' . $plaetze . ($plaetze === 1 ? ' Platz' : ' Plätzen')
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

    /** Die Aktion im Verlauf für einen Platz, dessen Art sich mit der Zahl der sicheren Plätze geändert hat: 'sicherzahl:VON:AUF:I/N'. */
    public const SICHERZAHL = 'sicherzahl';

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
                . 'Zurücknehmen geht nur, solange es ' . $teile['auf'] . ' sind. Nimm bitte zuerst die neuere Änderung zurück.');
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
                return;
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
        $this->tauscheAufloesen($tagId, $jetzt);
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

    // ------------------------------------------- Vergabe der freien Plätze
    //
    // Bei 'losen' und 'reihe' nimmt bis zum Ende des Anmeldens niemand
    // einen freien Platz sofort. Eltern melden ihr Kind an; am Ende läuft die
    // Vergabe genau einmal (beim nächsten Aufruf, wie das Schließen am Abend,
    // oder wenn die Leitung „Jetzt vergeben“ drückt). Danach gilt für frei
    // werdende Plätze wieder „wer zuerst kommt“.

    /** Die Art eines Tages: 'sofort', 'losen' oder 'reihe' (ohne Angabe 'sofort'). */
    public function artVon(array $tag): string
    {
        return Vergabe::art(isset($tag['vergabe']) ? (string) $tag['vergabe'] : null);
    }

    /** Läuft an diesem Tag gerade das Anmelden (die Vergabe steht noch aus)? */
    public function anmeldenLaeuft(array $tag): bool
    {
        return $this->artVon($tag) !== 'sofort' && (string) ($tag['vergeben_am'] ?? '') === ''
            && (string) ($tag['anmelden_bis'] ?? '') !== '';
    }

    /**
     * Die Anmeldungen eines Tages mit dem Kind, in der Reihenfolge des Anmeldens.
     * 'status': angemeldet, zurueck (zurückgenommen), erledigt (hat anders einen
     * Platz bekommen), entfallen (bei der Vergabe abwesend oder ausgetragen),
     * platz (bei der Vergabe einen Platz bekommen), leer (leer ausgegangen).
     *
     * @return array<int,array<string,mixed>>
     */
    public function anmeldungen(int $tagId): array
    {
        return $this->alle(
            'SELECT a.*, k.vorname, k.zusatz, k.zaehler, k.letzter_platz, g.name AS gruppe
             FROM anmeldungen a JOIN kinder k ON k.id = a.kind_id JOIN gruppen g ON g.id = k.gruppe_id
             WHERE a.tag_id = ? ORDER BY a.zeit, a.id',
            [$tagId]
        );
    }

    /** @return array<int,bool> Kind-Nummer => true für die Kinder, die gerade angemeldet sind */
    public function angemeldet(int $tagId): array
    {
        $ids = [];
        foreach ($this->alle("SELECT kind_id FROM anmeldungen WHERE tag_id = ? AND status = 'angemeldet'", [$tagId]) as $zeile) {
            $ids[(int) $zeile['kind_id']] = true;
        }
        return $ids;
    }

    /** Wie es bei der Vergabe für ein Kind ausging: 'platz', 'leer' oder '' (nicht dabei, noch nicht vergeben). */
    public function vergabeErgebnis(int $tagId, int $kindId): string
    {
        $status = (string) $this->wert('SELECT status FROM anmeldungen WHERE tag_id = ? AND kind_id = ?', [$tagId, $kindId]);
        return in_array($status, ['platz', 'leer'], true) ? $status : '';
    }

    /**
     * Wie vergeben wurde: 'alle' (gleich viele oder weniger Anmeldungen als
     * Plätze), 'los' oder 'reihe'; '' solange nicht vergeben ist.
     */
    public function vergabeWie(array $tag): string
    {
        if ((string) ($tag['vergeben_am'] ?? '') === '' || $this->artVon($tag) === 'sofort') {
            return '';
        }
        $zahlen = $this->eine(
            "SELECT COUNT(rang) AS dabei, SUM(CASE WHEN status = 'leer' THEN 1 ELSE 0 END) AS leer FROM anmeldungen WHERE tag_id = ?",
            [(int) $tag['id']]
        );
        if ($zahlen === null || (int) $zahlen['leer'] === 0) {
            return 'alle';
        }
        return $this->artVon($tag) === 'reihe' ? 'reihe' : 'los';
    }

    /** Anmeldungen von Kindern, die inzwischen einen Platz haben, sind erledigt (Weitergeben, Leitung, Rückgängig). */
    private function anmeldungenAufraeumen(int $tagId, DateTimeImmutable $jetzt): void
    {
        $this->tun(
            "UPDATE anmeldungen SET status = 'erledigt', geaendert = ?
             WHERE tag_id = ? AND status = 'angemeldet'
               AND kind_id IN (SELECT kind_id FROM plaetze WHERE tag_id = ? AND status = 'belegt')",
            [$jetzt->format('Y-m-d H:i:s'), $tagId, $tagId]
        );
    }

    /**
     * Ein Kind für einen freien Platz anmelden. Der Server prüft selbst:
     * das Anmelden läuft, das Kind ist aus dem Bereich, auf der Liste, hat an
     * dem Tag keinen Platz, ist nicht abwesend und nicht gestrichen.
     */
    public function anmelden(int $tagId, int $kindId, DateTimeImmutable $jetzt, ?string $ip = null): void
    {
        $ip = nb_ip($ip);
        $this->schreiben(function () use ($tagId, $kindId, $jetzt, $ip): void {
            $tag = $this->anmeldeTag($tagId, $jetzt);
            $kind = $this->kind($kindId);
            if ($kind === null || (string) $kind['bereich'] !== (string) $tag['bereich']) {
                throw new Hinweis('Dieses Kind gehört nicht zu diesem Bereich.');
            }
            $name = nb_kindname($kind);
            if ((int) $kind['aktiv'] !== 1) {
                throw new Hinweis('Dieses Kind steht nicht mehr auf der Liste.');
            }
            $platz = $this->platz($tagId, $kindId);
            if ($platz !== null && (string) $platz['status'] === 'belegt') {
                throw new Hinweis($name . ' hat schon einen Platz.');
            }
            if ($platz !== null && (string) $platz['status'] === 'gestrichen') {
                throw new Hinweis($this->gestrichenSatz($tagId, $kindId, $name));
            }
            if (isset($this->abwesendAm((string) $tag['datum'])[$kindId])) {
                throw new Hinweis($name . ' ist im Kalender der Leitung als abwesend eingetragen. Sprich bitte die Leitung an.');
            }
            $zeit = $jetzt->format('Y-m-d H:i:s');
            $alt = $this->eine('SELECT * FROM anmeldungen WHERE tag_id = ? AND kind_id = ?', [$tagId, $kindId]);
            if ($alt === null) {
                $this->tun("INSERT INTO anmeldungen (tag_id, kind_id, status, zeit, ip) VALUES (?, ?, 'angemeldet', ?, ?)", [$tagId, $kindId, $zeit, $ip]);
            } elseif ((string) $alt['status'] === 'angemeldet') {
                throw new Hinweis($name . ' ist schon angemeldet.');
            } else {
                // Wieder angemeldet: zählt ab jetzt (die Reihenfolge des Anmeldens spielt bei der Vergabe keine Rolle).
                // Die IP des neuen Anmeldens; die des früheren Abmeldens gehört zu einem Stand, den es nicht mehr gibt.
                $this->tun(
                    "UPDATE anmeldungen SET status = 'angemeldet', zeit = ?, geaendert = NULL, rang = NULL, ip = ?, zurueck_ip = NULL WHERE id = ?",
                    [$zeit, $ip, (int) $alt['id']]
                );
            }
        });
    }

    /** Eine Anmeldung zurücknehmen, solange das Anmelden läuft. */
    public function abmelden(int $tagId, int $kindId, DateTimeImmutable $jetzt, ?string $ip = null): void
    {
        $ip = nb_ip($ip);
        $this->schreiben(function () use ($tagId, $kindId, $jetzt, $ip): void {
            $this->anmeldeTag($tagId, $jetzt);
            $geaendert = $this->tun(
                "UPDATE anmeldungen SET status = 'zurueck', geaendert = ?, zurueck_ip = ? WHERE tag_id = ? AND kind_id = ? AND status = 'angemeldet'",
                [$jetzt->format('Y-m-d H:i:s'), $ip, $tagId, $kindId]
            );
            if ($geaendert !== 1) {
                throw new Hinweis('Dieses Kind ist nicht angemeldet.');
            }
        });
    }

    /** Der Tag, solange man sich anmelden kann; sonst eine Meldung. */
    private function anmeldeTag(int $tagId, DateTimeImmutable $jetzt): array
    {
        $tag = $this->tagNachId($tagId);
        if ($tag === null) {
            throw new Hinweis('Den Tag gibt es nicht.');
        }
        if ((string) $tag['status'] !== 'offen') {
            throw new Hinweis('Der Tag ist gesperrt. Änderungen macht jetzt nur noch die Leitung.');
        }
        if ($this->artVon($tag) === 'sofort') {
            throw new Hinweis('An diesem Tag gibt es kein Anmelden: wer zuerst kommt, bekommt einen freien Platz.');
        }
        if (!$this->anmeldenLaeuft($tag) || $jetzt->format('Y-m-d H:i:s') >= (string) $tag['anmelden_bis']) {
            throw new Hinweis('Das Anmelden ist vorbei, die freien Plätze sind schon vergeben. Ist noch einer frei, kannst du ihn jetzt direkt nehmen.');
        }
        return $tag;
    }

    /**
     * Die Vergabe eines Tages, wenn sie aussteht. Läuft in der Transaktion des
     * Aufrufers und genau einmal: die erste Zeile setzt „vergeben am“ nur, wenn
     * es noch leer ist; ein zweiter Aufruf (auch ein gleichzeitiger, er wartet
     * auf die Schreibsperre) findet es gesetzt und tut nichts.
     *
     * @return bool ob die Vergabe jetzt gelaufen ist
     */
    private function vergabeLaufen(int $tagId, DateTimeImmutable $jetzt): bool
    {
        $tag = $this->tagNachId($tagId);
        if ($tag === null || !$this->anmeldenLaeuft($tag)) {
            return false;
        }
        $zeit = $jetzt->format('Y-m-d H:i:s');
        if ($this->tun('UPDATE tage SET vergeben_am = ? WHERE id = ? AND vergeben_am IS NULL', [$zeit, $tagId]) !== 1) {
            return false;
        }
        $gezaehlt = (int) $tag['gezaehlt'] === 1;
        if ($gezaehlt) {
            $this->zaehlungZurueck($tagId);
        }
        $abwesend = $this->abwesendAm((string) $tag['datum']);
        // Bei „Der Reihe nach“ zählen die Plätze früherer, noch nicht gezählter Tage
        // des Bereichs vorläufig mit, wie beim Auslösen (gespeichert wird nur, was
        // bei der Vergabe galt: zaehler_damals, letzter_damals). „Losen“ bleibt, wie es ist.
        $vorlaeufig = $this->artVon($tag) === 'reihe' ? $this->vorlaeufigePlaetze((string) $tag['bereich'], (string) $tag['datum']) : [];
        $dabei = [];
        foreach ($this->anmeldungen($tagId) as $anmeldung) {
            if ((string) $anmeldung['status'] !== 'angemeldet') {
                continue;
            }
            $vorher = $vorlaeufig[(int) $anmeldung['kind_id']] ?? null;
            if ($vorher !== null) {
                $anmeldung['zaehler'] = (float) $anmeldung['zaehler'] + (int) $vorher['anzahl'];
                if ($anmeldung['letzter_platz'] === null || (string) $anmeldung['letzter_platz'] < (string) $vorher['letzter']) {
                    $anmeldung['letzter_platz'] = (string) $vorher['letzter'];
                }
            }
            $kindId = (int) $anmeldung['kind_id'];
            $kind = $this->kind($kindId);
            $platz = $this->platz($tagId, $kindId);
            if ($platz !== null && (string) $platz['status'] === 'belegt') {
                $neu = 'erledigt';
            } elseif ($kind === null || (int) $kind['aktiv'] !== 1 || (string) $kind['bereich'] !== (string) $tag['bereich']
                || isset($abwesend[$kindId]) || ($platz !== null && (string) $platz['status'] === 'gestrichen')) {
                $neu = 'entfallen';
            } else {
                $dabei[] = $anmeldung;
                continue;
            }
            $this->tun('UPDATE anmeldungen SET status = ?, geaendert = ? WHERE id = ?', [$neu, $zeit, (int) $anmeldung['id']]);
        }
        $frei = $this->frei($tag);
        $ergebnis = Vergabe::verteilen($dabei, $frei, $this->artVon($tag), $this->zufall);
        foreach ($ergebnis['reihe'] as $i => $anmeldung) {
            $kindId = (int) $anmeldung['kind_id'];
            $bekommt = $i < $frei;
            if ($bekommt) {
                $platz = $this->platz($tagId, $kindId);
                $vorher = self::zustand($platz);
                if ($platz !== null) {
                    $this->tun("UPDATE plaetze SET art = 'not', status = 'belegt' WHERE id = ?", [(int) $platz['id']]);
                } else {
                    $this->tun("INSERT INTO plaetze (tag_id, kind_id, art, status) VALUES (?, ?, 'not', 'belegt')", [$tagId, $kindId]);
                }
                // Im Verlauf der Leitung wie jeder Schritt; zurücknehmen kann ihn nur die Leitung.
                $this->tun(
                    "INSERT INTO verlauf (tag_id, kind_id, aktion, wer, vorher, nachher, zeit) VALUES (?, ?, 'vergabe', 'leitung', ?, ?, ?)",
                    [$tagId, $kindId, $vorher, self::zustand($this->platz($tagId, $kindId)), $zeit]
                );
            }
            $this->tun(
                'UPDATE anmeldungen SET status = ?, rang = ?, zaehler_damals = ?, letzter_damals = ?, geaendert = ? WHERE id = ?',
                [$bekommt ? 'platz' : 'leer', $i + 1, (float) $anmeldung['zaehler'], $anmeldung['letzter_platz'], $zeit, (int) $anmeldung['id']]
            );
        }
        if ($gezaehlt) {
            $this->zaehlen($tagId);
        }
        return true;
    }

    /** Die Leitung vergibt die freien Plätze vor dem Ende des Anmeldens („Jetzt vergeben“). */
    public function jetztVergeben(int $tagId, DateTimeImmutable $jetzt): void
    {
        $this->schreiben(function () use ($tagId, $jetzt): void {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            if ($this->artVon($tag) === 'sofort') {
                throw new Hinweis('An diesem Tag bekommt die freien Plätze, wer zuerst kommt. Es gibt nichts zu vergeben.');
            }
            if (!$this->vergabeLaufen($tagId, $jetzt)) {
                throw new Hinweis('Die freien Plätze sind schon vergeben.');
            }
        });
    }

    /**
     * Alle Vergaben, deren Ende des Anmeldens erreicht ist. Wird bei jedem
     * Aufruf der App gerufen (über schliessen), auch wenn die Seite erst viel
     * später aufgerufen wird.
     *
     * @return int Zahl der Tage, die dabei vergeben wurden
     */
    public function vergabenNachholen(DateTimeImmutable $jetzt): int
    {
        $faellig = $this->alle(
            // Der früheste Tag zuerst: bei „Der Reihe nach“ zählen seine Plätze an den späteren Tagen vorläufig mit.
            "SELECT id FROM tage WHERE vergabe IN ('losen', 'reihe') AND vergeben_am IS NULL AND anmelden_bis IS NOT NULL AND anmelden_bis <= ?
             ORDER BY datum, id",
            [$jetzt->format('Y-m-d H:i:s')]
        );
        if (count($faellig) === 0) {
            return 0;
        }
        return (int) $this->schreiben(function () use ($faellig, $jetzt): int {
            $anzahl = 0;
            foreach ($faellig as $zeile) {
                if ($this->vergabeLaufen((int) $zeile['id'], $jetzt)) {
                    $anzahl++;
                }
            }
            return $anzahl;
        });
    }

    /**
     * Wann schließt dieser Tag von selbst ("2026-12-02 18:00")?
     *
     * Normal an seinem eigenen Datum zur Schließzeit. Hat die Leitung ihn
     * wieder geöffnet, dann zur nächsten Schließzeit nach dem Öffnen:
     * vor der Schließzeit geöffnet = am selben Tag, danach = am Tag darauf.
     * Nie früher als an seinem eigenen Abend.
     */
    public function schliesstAm(array $tag): string
    {
        $zeit = $this->schliesszeit();
        $eigen = (string) $tag['datum'] . ' ' . $zeit;
        $geoeffnet = (string) ($tag['wieder_offen_am'] ?? '');
        if (strlen($geoeffnet) < 16) {
            return $eigen;
        }
        $tagDesOeffnens = substr($geoeffnet, 0, 10);
        $naechste = (substr($geoeffnet, 11, 5) < $zeit ? $tagDesOeffnens : nb_tag_weiter($tagDesOeffnens, 1)) . ' ' . $zeit;
        return $naechste > $eigen ? $naechste : $eigen;
    }

    /** Bis wann bliebe der Tag offen, wenn die Leitung ihn jetzt wieder öffnet? */
    public function offenBisNachOeffnen(array $tag, DateTimeImmutable $jetzt): string
    {
        return $this->schliesstAm(['datum' => $tag['datum'], 'wieder_offen_am' => $jetzt->format('Y-m-d H:i:s')]);
    }

    /** Ist die Schließzeit dieses Tages erreicht? */
    public function istFaellig(array $tag, DateTimeImmutable $jetzt): bool
    {
        return $jetzt->format('Y-m-d H:i') >= $this->schliesstAm($tag);
    }

    /**
     * Alle offenen Tage schließen, deren Schließzeit erreicht ist, und sie
     * zählen. Wird bei jedem Aufruf der App gerufen (und vom Zeitplan-Skript):
     * ein verpasster Abend wird so beim nächsten Aufruf nachgeholt. Ein Tag,
     * den die Leitung wieder geöffnet hat, ist erst zur nächsten Schließzeit
     * nach dem Öffnen fällig (schliesstAm).
     *
     * @return int Zahl der Tage, die dabei geschlossen wurden
     */
    public function schliessen(DateTimeImmutable $jetzt, ?int $uhr = null): int
    {
        // Einmal am Tag die IP-Adressen leeren, die älter als IP_TAGE Tage sind;
        // Im selben Lauf die alten Fehlversuche (Uhr wie bei fehlversuch(), siehe dort).
        $this->ipLeerenEinmalAmTag($jetzt, $uhr ?? time());
        // Zuerst die Vergaben, deren Anmelden vorbei ist (auch an Tagen, die gleich schließen).
        $this->vergabenNachholen($jetzt);
        $anzahl = $this->faelligeSchliessen($jetzt);
        // Angebote zum Tauschen, die nicht mehr gelten (ein Platz hat sich geändert), sind damit weg.
        $this->angeboteVerfallen();
        // Erst nach dem Schließen und Zählen, einmal am Tag die alten Tage löschen.
        $this->alteTageLoeschenEinmalAmTag($jetzt);
        return $anzahl;
    }

    /** Die fälligen Tage schließen und zählen (Teil von schliessen). */
    private function faelligeSchliessen(DateTimeImmutable $jetzt): int
    {
        $faellig = [];
        foreach ($this->alle("SELECT * FROM tage WHERE status = 'offen' AND datum <= ?", [$jetzt->format('Y-m-d')]) as $tag) {
            if ($this->istFaellig($tag, $jetzt)) {
                $faellig[] = $tag;
            }
        }
        if (count($faellig) === 0) {
            return 0;
        }
        return (int) $this->schreiben(function () use ($faellig, $jetzt) {
            $anzahl = 0;
            foreach ($faellig as $zeile) {
                $id = (int) $zeile['id'];
                // Noch einmal lesen: zwischen dem Nachsehen und dem Schreiben kann die Leitung etwas geändert haben.
                $tag = $this->tagNachId($id);
                if ($tag === null || !$this->istFaellig($tag, $jetzt)) {
                    continue;
                }
                // Schließt der Tag, bevor das Anmelden endet (die Schließzeit wurde vorgezogen), wird vorher vergeben.
                $this->vergabeLaufen($id, $jetzt);
                $geaendert = $this->tun(
                    "UPDATE tage SET status = 'geschlossen', geschlossen_am = ?, wieder_offen_am = NULL WHERE id = ? AND status = 'offen'",
                    [$jetzt->format('Y-m-d H:i:s'), $id]
                );
                if ($geaendert === 1) {
                    $this->tun('DELETE FROM tausch_angebote WHERE von_tag_id = ? OR an_tag_id = ?', [$id, $id]);
                    $this->zaehlen($id);
                    $anzahl++;
                }
            }
            if ($anzahl > 0) {
                $this->linksAbgelaufenEntfernen($jetzt);
            }
            return $anzahl;
        });
    }

    /** Die Leitung sperrt den Tag: Eltern ändern nichts mehr, der Tag zählt. */
    public function sperren(int $tagId, DateTimeImmutable $jetzt): void
    {
        $this->schreiben(function () use ($tagId, $jetzt) {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            if ((string) $tag['status'] === 'offen') {
                // Sperrt die Leitung, solange das Anmelden läuft, wird vorher vergeben; sonst gingen die Angemeldeten leer aus.
                $this->vergabeLaufen($tagId, $jetzt);
            }
            $geaendert = $this->tun(
                "UPDATE tage SET status = 'gesperrt', geschlossen_am = ?, wieder_offen_am = NULL WHERE id = ? AND status = 'offen'",
                [$jetzt->format('Y-m-d H:i:s'), $tagId]
            );
            if ($geaendert !== 1) {
                throw new Hinweis('Der Tag ist schon gesperrt oder geschlossen.');
            }
            // Angebote zum Tauschen mit diesem Tag verfallen (auch wenn er später wieder geöffnet wird).
            $this->tun('DELETE FROM tausch_angebote WHERE von_tag_id = ? OR an_tag_id = ?', [$tagId, $tagId]);
            $this->zaehlen($tagId);
        });
    }

    /**
     * Einen gesperrten oder am Abend geschlossenen Tag wieder öffnen:
     * jederzeit, auch nach der Schließzeit und an späteren Tagen. Die Zählung
     * wird zurückgenommen; beim nächsten Sperren oder Schließen zählt der Tag
     * neu. Gemerkt wird, wann geöffnet wurde: sonst würde das Schließen am
     * Abend (schliessen) den Tag beim nächsten Aufruf sofort wieder zumachen.
     */
    public function wiederOeffnen(int $tagId, DateTimeImmutable $jetzt): void
    {
        $this->schreiben(function () use ($tagId, $jetzt) {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            if ((string) $tag['status'] === 'offen') {
                throw new Hinweis('Der Tag ist schon offen.');
            }
            $this->zaehlungZurueck($tagId);
            $this->tun(
                "UPDATE tage SET status = 'offen', geschlossen_am = NULL, wieder_offen_am = ? WHERE id = ?",
                [$jetzt->format('Y-m-d H:i:s'), $tagId]
            );
        });
    }

    /**
     * Zählen: jedes Kind, das jetzt einen Platz hat (sicher oder Notplatz),
     * bekommt +1. Je Tag genau einmal: die erste Zeile greift nur, wenn der
     * Tag noch nicht gezählt ist.
     */
    private function zaehlen(int $tagId): bool
    {
        if ($this->tun('UPDATE tage SET gezaehlt = 1 WHERE id = ? AND gezaehlt = 0', [$tagId]) !== 1) {
            return false;
        }
        $datum = (string) $this->wert('SELECT datum FROM tage WHERE id = ?', [$tagId]);
        $belegte = $this->alle(
            "SELECT p.id, p.kind_id, k.letzter_platz
             FROM plaetze p JOIN kinder k ON k.id = p.kind_id
             WHERE p.tag_id = ? AND p.status = 'belegt' AND p.gezaehlt = 0",
            [$tagId]
        );
        foreach ($belegte as $platz) {
            $this->tun('UPDATE plaetze SET gezaehlt = 1, letzter_vorher = ? WHERE id = ?', [$platz['letzter_platz'], (int) $platz['id']]);
            $this->tun(
                'UPDATE kinder SET zaehler = zaehler + 1,
                    letzter_platz = CASE WHEN letzter_platz IS NULL OR letzter_platz < ? THEN ? ELSE letzter_platz END
                 WHERE id = ?',
                [$datum, $datum, (int) $platz['kind_id']]
            );
        }
        return true;
    }

    /** Die Zählung eines Tages zurücknehmen (vor einer Änderung durch die Leitung oder beim Wieder-Öffnen). */
    private function zaehlungZurueck(int $tagId): bool
    {
        if ($this->tun('UPDATE tage SET gezaehlt = 0 WHERE id = ? AND gezaehlt = 1', [$tagId]) !== 1) {
            return false;
        }
        $gezaehlte = $this->alle('SELECT id, kind_id, letzter_vorher FROM plaetze WHERE tag_id = ? AND gezaehlt = 1', [$tagId]);
        foreach ($gezaehlte as $platz) {
            $kindId = (int) $platz['kind_id'];
            $this->tun('UPDATE plaetze SET gezaehlt = 0, letzter_vorher = NULL WHERE id = ?', [(int) $platz['id']]);
            $anderer = $this->wert(
                'SELECT MAX(t.datum) FROM plaetze p JOIN tage t ON t.id = p.tag_id WHERE p.kind_id = ? AND p.gezaehlt = 1',
                [$kindId]
            );
            $letzter = $platz['letzter_vorher'] === null ? null : (string) $platz['letzter_vorher'];
            if ($anderer !== null && ($letzter === null || (string) $anderer > $letzter)) {
                $letzter = (string) $anderer;
            }
            $this->tun(
                'UPDATE kinder SET zaehler = MAX(0, zaehler - 1), letzter_platz = ? WHERE id = ?',
                [$letzter, $kindId]
            );
        }
        return true;
    }

    // ------------------------------------------------- Schritte und Verlauf

    private static function zustand(?array $platz): string
    {
        return $platz === null ? '' : $platz['art'] . ':' . $platz['status'];
    }

    private function platz(int $tagId, int $kindId): ?array
    {
        return $this->eine('SELECT * FROM plaetze WHERE tag_id = ? AND kind_id = ?', [$tagId, $kindId]);
    }

    /**
     * Ein Schritt für ein Kind an einem Tag.
     *
     * - 'abgabe':    Platz abgeben; er wird ein freier Notplatz, der Anspruch bleibt.
     * - 'notplatz':  einen freien Platz belegen (wer zuerst kommt).
     * - 'streichen': nicht erschienen (nur Leitung); der Tag zählt für das Kind nicht.
     *
     * $rolle ist 'eltern' oder 'leitung'. Eltern nur, solange der Tag offen ist.
     */
    public function schritt(int $tagId, int $kindId, string $aktion, string $rolle, DateTimeImmutable $jetzt, ?string $ip = null): void
    {
        if (!in_array($aktion, ['abgabe', 'notplatz', 'streichen'], true)) {
            throw new Hinweis('Unbekannter Schritt.');
        }
        $leitung = $rolle === 'leitung';
        $ip = $leitung ? null : nb_ip($ip); // nur Schritte der Eltern bekommen eine IP
        $this->schreiben(function () use ($tagId, $kindId, $aktion, $leitung, $jetzt, $ip) {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            if (!$leitung && (string) $tag['status'] !== 'offen') {
                throw new Hinweis('Der Tag ist gesperrt. Änderungen macht jetzt nur noch die Leitung.');
            }
            $kind = $this->kind($kindId);
            if ($kind === null || (string) $kind['bereich'] !== (string) $tag['bereich']) {
                throw new Hinweis('Dieses Kind gehört nicht zu diesem Bereich.');
            }
            $gezaehlt = (int) $tag['gezaehlt'] === 1;
            if ($gezaehlt) {
                $this->zaehlungZurueck($tagId);
            }
            $platz = $this->platz($tagId, $kindId);
            $vorher = self::zustand($platz);
            $hatPlatz = $platz !== null && (string) $platz['status'] === 'belegt';
            $name = nb_kindname($kind);

            if ($aktion === 'abgabe') {
                if (!$hatPlatz) {
                    throw new Hinweis($name . ' hat gerade keinen Platz, der abgegeben werden kann.');
                }
                $this->tun("UPDATE plaetze SET status = 'abgegeben' WHERE id = ?", [(int) $platz['id']]);
            } elseif ($aktion === 'streichen') {
                if (!$leitung) {
                    throw new Hinweis('Das kann nur die Leitung.');
                }
                if (!$hatPlatz) {
                    throw new Hinweis($name . ' hat gerade keinen Platz.');
                }
                $this->tun("UPDATE plaetze SET status = 'gestrichen' WHERE id = ?", [(int) $platz['id']]);
            } else {
                if ($hatPlatz) {
                    throw new Hinweis($name . ' hat schon einen Platz.');
                }
                if (!$leitung) {
                    if ((int) $kind['aktiv'] !== 1) {
                        throw new Hinweis('Dieses Kind steht nicht mehr auf der Liste.');
                    }
                    if ($platz !== null && (string) $platz['status'] === 'gestrichen') {
                        throw new Hinweis($this->gestrichenSatz($tagId, $kindId, $name));
                    }
                    if ($platz === null && isset($this->abwesendAm((string) $tag['datum'])[$kindId])) {
                        throw new Hinweis($name . ' ist im Kalender der Leitung als abwesend eingetragen. Sprich bitte die Leitung an.');
                    }
                    // Solange das Anmelden läuft, nimmt niemand einen freien Platz sofort.
                    // Nur den eigenen, gerade abgegebenen Platz kann man wieder nehmen (nicht nach einem Weitergeben).
                    if ($this->anmeldenLaeuft($tag) && !$this->darfWiederNehmen($tag, $kindId)) {
                        throw new Hinweis('Die freien Plätze werden ' . self::schlussWann((string) $tag['anmelden_bis'], (string) $tag['datum'], $jetzt->format('Y-m-d'))
                            . ' vergeben. Melde dein Kind bitte bis dahin dafür an.');
                    }
                }
                if ($this->frei($tag) < 1) {
                    throw new Hinweis('Leider ist kein Platz mehr frei.');
                }
                if (!$leitung) {
                    // Rote Strecke: ein weiterer freier Platz erst am Vorabend ab 18 Uhr (auch beim Wiedernehmen,
                    // wenn das Kind seit dem Abgeben an einem anderen Tag der Strecke einen Platz bekommen hat).
                    $bis = $this->freierPlatzSperreBis($tag, $kindId, $jetzt);
                    if ($bis !== null) {
                        throw new Hinweis(self::streckenSatz($name, $bis, $jetzt->format('Y-m-d')));
                    }
                }
                if (!$leitung && $platz !== null && (string) $platz['status'] === 'abgegeben' && !$this->darfWiederNehmen($tag, $kindId)) {
                    // Nach einem Weitergeben bleibt der Platz beim anderen Kind; die Eltern
                    // nehmen einen freien Platz wie alle anderen: einen Notplatz.
                    $this->tun("UPDATE plaetze SET art = 'not', status = 'belegt' WHERE id = ?", [(int) $platz['id']]);
                } elseif ($platz !== null) {
                    $this->tun("UPDATE plaetze SET status = 'belegt' WHERE id = ?", [(int) $platz['id']]);
                } else {
                    $this->tun(
                        "INSERT INTO plaetze (tag_id, kind_id, art, status) VALUES (?, ?, 'not', 'belegt')",
                        [$tagId, $kindId]
                    );
                }
            }

            $nachher = self::zustand($this->platz($tagId, $kindId));
            $this->tun(
                'INSERT INTO verlauf (tag_id, kind_id, aktion, wer, vorher, nachher, zeit, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$tagId, $kindId, $aktion, $leitung ? 'leitung' : 'eltern', $vorher, $nachher, $jetzt->format('Y-m-d H:i:s'), $ip]
            );
            $this->anmeldungenAufraeumen($tagId, $jetzt);
            if ($gezaehlt) {
                $this->zaehlen($tagId);
            }
        });
    }

    /** Ab dieser Uhrzeit am Vorabend bekommt auch ein Kind mit Platz in der roten Strecke einen weiteren freien Platz. */
    public const STRECKE_FREI_AB = '18:00';

    /**
     * „Wer zuerst kommt“ in einer roten Strecke (nur Tage desselben Bereichs,
     * Samstag und Sonntag unterbrechen nicht): Hat ein Kind an einem anderen Tag
     * der Strecke einen Platz (sicher oder Notplatz, belegt), bekommt es einen
     * freien Platz an diesem Tag erst am Vorabend ab 18 Uhr. Bis dahin gehen die
     * freien Plätze an Kinder ohne Platz in der Strecke; was dann noch frei ist,
     * darf jeder nehmen. Nur an Tagen mit „Wer zuerst kommt“; die Leitung prüft
     * es nicht (das tun die Aufrufer).
     *
     * $nachSchritt (der Schritt „Platz abgeben“, wenn das Kind seinen eigenen
     * Platz wieder nimmt): dann zählt nur ein Platz an einem anderen Tag, den
     * das Kind nach diesem Schritt bekommen hat. Einen Platz, den es vorher
     * schon hatte, darf es zurücknehmen; so geht kein Umweg über Abgeben,
     * anderen Tag nehmen, wieder nehmen.
     *
     * @return string|null ab wann es geht ("2026-12-06 18:00"); null = es geht jetzt
     */
    public function streckenSperreBis(array $tag, int $kindId, DateTimeImmutable $jetzt, ?int $nachSchritt = null): ?string
    {
        if ($this->artVon($tag) !== 'sofort') {
            return null;
        }
        $datum = (string) $tag['datum'];
        $ab = nb_tag_weiter($datum, -1) . ' ' . self::STRECKE_FREI_AB;
        if ($jetzt->format('Y-m-d H:i') >= $ab) {
            return null;
        }
        $bereich = (string) $tag['bereich'];
        $andere = array_values(array_diff($this->rotStrecke($datum, $bereich), [$datum]));
        if ($andere === []) {
            return null;
        }
        $platzhalter = implode(',', array_fill(0, count($andere), '?'));
        foreach ($this->alle(
            "SELECT p.tag_id FROM plaetze p JOIN tage t ON t.id = p.tag_id
             WHERE t.bereich = ? AND t.datum IN ($platzhalter) AND p.kind_id = ? AND p.status = 'belegt'",
            array_merge([$bereich], $andere, [$kindId])
        ) as $zeile) {
            if ($nachSchritt === null) {
                return $ab;
            }
            // Der Stand dort beim Abgeben: „vorher“ des ersten gültigen Schritts danach (ohne Schritt: wie jetzt).
            $vorher = $this->wert(
                'SELECT vorher FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0 AND id > ? ORDER BY id LIMIT 1',
                [(int) $zeile['tag_id'], $kindId, $nachSchritt]
            );
            if ($vorher !== null && substr((string) $vorher, -7) !== ':belegt') {
                return $ab;
            }
        }
        return null;
    }

    /** Die Meldung, wenn streckenSperreBis() greift ($wer: der Name des Kindes oder „Dein Kind“). */
    public static function streckenSatz(string $wer, string $bis, string $heute): string
    {
        return $wer . ' hat in diesen Rot-Tagen schon einen Platz. Einen weiteren freien Platz kannst du am Vorabend nehmen, ab '
            . nb_wann($bis, $heute, false) . ', wenn dann noch einer frei ist. Bis dahin gehen die freien Plätze an Kinder, '
            . 'die in diesen Tagen noch keinen Platz haben.';
    }

    /** Ein Datum kurz mit Wochentag: „Mo, 07.12.“. */
    public static function tagKurz(string $datum): string
    {
        $namen = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $datum, new DateTimeZone('UTC'));
        return $d === false ? $datum : $namen[(int) $d->format('w')] . ', ' . $d->format('d.m.');
    }

    /**
     * Wann die freien Plätze eines Tages vergeben werden (oder wurden), für die
     * Eltern. Bei „Rot bis“ gilt ein Ende des Anmeldens für alle Tage; liegt es
     * nicht am Datum des Tages selbst, mit Wochentag und Datum („am Mo, 07.12.,
     * um 08:00 Uhr“), damit auf der Seite eines späteren Tages kein „heute“
     * steht, das man für diesen Tag hält. Sonst wie nb_wann().
     */
    public static function schlussWann(string $zeitpunkt, string $tagDatum, string $heute): string
    {
        $datum = substr($zeitpunkt, 0, 10);
        if ($datum === $tagDatum || !nb_datum_gueltig($datum)) {
            return nb_wann($zeitpunkt, $heute);
        }
        return 'am ' . self::tagKurz($datum) . ', um ' . substr($zeitpunkt, 11, 5) . ' Uhr';
    }

    /**
     * streckenSperreBis() für „Freien Platz nehmen“ und „Platz doch wieder
     * nehmen“ (Eltern): beim Wiedernehmen ab dem Schritt „Platz abgeben“.
     */
    public function freierPlatzSperreBis(array $tag, int $kindId, DateTimeImmutable $jetzt): ?string
    {
        $tagId = (int) $tag['id'];
        $wieder = $this->darfWiederNehmen($tag, $kindId);
        return $this->streckenSperreBis($tag, $kindId, $jetzt, $wieder ? $this->neuesterSchritt($tagId, $kindId) : null);
    }

    /** Der neueste gültige Schritt eines Kindes an einem Tag (0 = keiner). */
    private function neuesterSchritt(int $tagId, int $kindId): int
    {
        return (int) $this->wert(
            'SELECT id FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0 ORDER BY id DESC LIMIT 1',
            [$tagId, $kindId]
        );
    }

    /**
     * Darf ein Kind seinen Platz an diesem Tag direkt wieder nehmen
     * („Platz doch wieder nehmen“)? Nur wenn es auf „abgegeben“ steht und sein
     * letzter gültiger Schritt ein „Platz abgeben“ war. Wer weitergegeben hat,
     * meldet sich im Anmelden an wie alle anderen und nimmt danach einen
     * freien Platz wie alle anderen über „Notplatz belegen“.
     */
    public function darfWiederNehmen(array $tag, int $kindId): bool
    {
        $platz = $this->platz((int) $tag['id'], $kindId);
        if ($platz === null || (string) $platz['status'] !== 'abgegeben') {
            return false;
        }
        $letzter = $this->wert(
            'SELECT aktion FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0 ORDER BY id DESC LIMIT 1',
            [(int) $tag['id'], $kindId]
        );
        return $letzter === 'abgabe';
    }

    /**
     * Kinder, an die ein Platz an diesem Tag direkt weitergegeben werden kann:
     * aus dem Bereich des Tages, ohne Platz (auch nach einer Abgabe),
     * nicht abwesend, nicht gestrichen, nicht ausgetragen. Mit $jetzt (Eltern):
     * ohne die Kinder, die streckenSperreBis() gerade ausschließt.
     *
     * @return array<int,array<string,mixed>>
     */
    public function weitergabeZiele(array $tag, int $ohneKind = 0, ?DateTimeImmutable $jetzt = null): array
    {
        $abwesend = $this->abwesendAm((string) $tag['datum']);
        $ziele = [];
        foreach ($this->uebersicht($tag)['kinder'] as $kind) {
            $id = (int) $kind['id'];
            if ($id !== $ohneKind && (int) $kind['aktiv'] === 1 && !isset($abwesend[$id])
                && in_array((string) $kind['stand'], ['ohne', 'abgegeben'], true)
                && ($jetzt === null || $this->streckenSperreBis($tag, $id, $jetzt) === null)) {
                $ziele[] = $kind;
            }
        }
        return $ziele;
    }

    /**
     * Einen Platz direkt an ein bestimmtes anderes Kind weitergeben.
     *
     * Ein Schritt in einer Transaktion: der Platz ist nie frei, die Zahl der
     * freien Plätze ändert sich nicht. Das abgebende Kind steht danach auf
     * „Platz abgegeben“ (zählt nicht), das andere hat einen Notplatz (zählt).
     * Nur solange der Tag offen ist, für Eltern und Leitung gleich. Der Server
     * prüft das andere Kind selbst: derselbe Bereich, ohne Platz, nicht
     * abwesend, nicht gestrichen, nicht ausgetragen.
     *
     * Im Verlauf stehen zwei Zeilen direkt hintereinander: 'weitergabe' beim
     * abgebenden Kind, gleich danach 'erhalten' beim anderen. Zurücknehmen
     * kann sie nur die Leitung, und nur beide zusammen.
     */
    public function weitergeben(int $tagId, int $vonKindId, int $anKindId, string $rolle, DateTimeImmutable $jetzt, ?string $ip = null): void
    {
        $leitung = $rolle === 'leitung';
        $ip = $leitung ? null : nb_ip($ip); // beide Zeilen bekommen die IP, das Weitergeben zählt beide Kinder
        $this->schreiben(function () use ($tagId, $vonKindId, $anKindId, $leitung, $jetzt, $ip) {
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            if ((string) $tag['status'] !== 'offen') {
                throw new Hinweis('Der Tag ist gesperrt oder geschlossen. Weitergeben geht nur, solange er offen ist.');
            }
            $bereich = (string) $tag['bereich'];
            $von = $this->kind($vonKindId);
            if ($von === null || (string) $von['bereich'] !== $bereich) {
                throw new Hinweis('Dieses Kind gehört nicht zu diesem Bereich.');
            }
            $vonPlatz = $this->platz($tagId, $vonKindId);
            if ($vonPlatz === null || (string) $vonPlatz['status'] !== 'belegt') {
                throw new Hinweis(nb_kindname($von) . ' hat gerade keinen Platz, der weitergegeben werden kann.');
            }
            if ($anKindId === $vonKindId) {
                throw new Hinweis('Wähl bitte ein anderes Kind aus.');
            }
            $an = $this->kind($anKindId);
            if ($an === null) {
                throw new Hinweis('Das Kind, das den Platz bekommen soll, gibt es nicht.');
            }
            $anName = nb_kindname($an);
            if ((string) $an['bereich'] !== $bereich) {
                throw new Hinweis($anName . ' ist nicht in ' . nb_bereich_name($bereich) . '. Weitergeben geht nur im selben Bereich.');
            }
            if ((int) $an['aktiv'] !== 1) {
                throw new Hinweis($anName . ' steht nicht mehr auf der Liste.');
            }
            $anPlatz = $this->platz($tagId, $anKindId);
            if ($anPlatz !== null && (string) $anPlatz['status'] === 'belegt') {
                throw new Hinweis($anName . ' hat schon einen Platz.');
            }
            if ($anPlatz !== null && (string) $anPlatz['status'] === 'gestrichen') {
                throw new Hinweis($anName . ' ist für diesen Tag gestrichen. Weitergeben geht nicht.');
            }
            if (isset($this->abwesendAm((string) $tag['datum'])[$anKindId])) {
                throw new Hinweis($anName . ' ist im Kalender der Leitung als abwesend eingetragen. Weitergeben geht nicht.');
            }
            // Rote Strecke bei „Wer zuerst kommt“: kein Umweg über das Weitergeben (die Leitung darf).
            $bis = $leitung ? null : $this->streckenSperreBis($tag, $anKindId, $jetzt);
            if ($bis !== null) {
                throw new Hinweis($anName . ' hat in diesen Rot-Tagen schon einen Platz. An ' . $anName
                    . ' weitergeben kannst du ihn erst am Vorabend, ab ' . nb_wann($bis, $jetzt->format('Y-m-d'), false)
                    . '. Bis dahin geht er nur an ein Kind, das in diesen Tagen noch keinen Platz hat, oder du gibst ihn ab.');
            }
            $gezaehlt = (int) $tag['gezaehlt'] === 1;
            if ($gezaehlt) {
                $this->zaehlungZurueck($tagId);
            }
            $vonVorher = self::zustand($vonPlatz);
            $anVorher = self::zustand($anPlatz);
            $this->tun("UPDATE plaetze SET status = 'abgegeben' WHERE id = ?", [(int) $vonPlatz['id']]);
            if ($anPlatz !== null) {
                $this->tun("UPDATE plaetze SET art = 'not', status = 'belegt' WHERE id = ?", [(int) $anPlatz['id']]);
            } else {
                $this->tun("INSERT INTO plaetze (tag_id, kind_id, art, status) VALUES (?, ?, 'not', 'belegt')", [$tagId, $anKindId]);
            }
            $wer = $leitung ? 'leitung' : 'eltern';
            $zeit = $jetzt->format('Y-m-d H:i:s');
            $eintragen = 'INSERT INTO verlauf (tag_id, kind_id, aktion, wer, vorher, nachher, zeit, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
            $this->tun($eintragen, [$tagId, $vonKindId, 'weitergabe', $wer, $vonVorher, self::zustand($this->platz($tagId, $vonKindId)), $zeit, $ip]);
            $this->tun($eintragen, [$tagId, $anKindId, 'erhalten', $wer, $anVorher, self::zustand($this->platz($tagId, $anKindId)), $zeit, $ip]);
            // War das andere Kind für einen freien Platz angemeldet, ist die Anmeldung damit erledigt.
            $this->anmeldungenAufraeumen($tagId, $jetzt);
            if ($gezaehlt) {
                $this->zaehlen($tagId);
            }
        });
    }

    /**
     * Ein Weitergeben zurücknehmen (nur Leitung): beide Kinder stehen
     * danach wie vorher. Läuft in der Transaktion von zurueck().
     */
    private function weitergabeZurueck(array $eintrag, DateTimeImmutable $jetzt): void
    {
        $id = (int) $eintrag['id'];
        $geber = (string) $eintrag['aktion'] === 'weitergabe' ? $eintrag : $this->eine('SELECT * FROM verlauf WHERE id = ?', [$id - 1]);
        $nehmer = (string) $eintrag['aktion'] === 'erhalten' ? $eintrag : $this->eine('SELECT * FROM verlauf WHERE id = ?', [$id + 1]);
        if ($geber === null || $nehmer === null || (string) $geber['aktion'] !== 'weitergabe' || (string) $nehmer['aktion'] !== 'erhalten'
            || (int) $geber['tag_id'] !== (int) $nehmer['tag_id'] || (int) $geber['id'] + 1 !== (int) $nehmer['id']) {
            throw new Hinweis('Zu diesem Schritt fehlt der zweite Teil. Ändere die beiden Kinder bitte einzeln.');
        }
        if ((int) $geber['zurueck'] === 1 || (int) $nehmer['zurueck'] === 1) {
            throw new Hinweis('Dieser Schritt ist schon zurückgenommen.');
        }
        $tagId = (int) $geber['tag_id'];
        $tag = $this->tagNachId($tagId);
        if ($tag === null) {
            throw new Hinweis('Den Tag gibt es nicht.');
        }
        foreach ([$geber, $nehmer] as $teil) {
            $neuester = (int) $this->wert(
                'SELECT id FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0 ORDER BY id DESC LIMIT 1',
                [$tagId, (int) $teil['kind_id']]
            );
            if ($neuester !== (int) $teil['id']) {
                $kind = $this->kind((int) $teil['kind_id']);
                throw new Hinweis('Für ' . ($kind !== null ? nb_kindname($kind) : 'dieses Kind') . ' gibt es einen neueren Schritt. Nimm bitte zuerst den zurück.');
            }
        }
        $gezaehlt = (int) $tag['gezaehlt'] === 1;
        if ($gezaehlt) {
            $this->zaehlungZurueck($tagId);
        }
        foreach ([$geber, $nehmer] as $teil) {
            if (self::zustand($this->platz($tagId, (int) $teil['kind_id'])) !== (string) $teil['nachher']) {
                throw new Hinweis('Der Stand hat sich inzwischen geändert. Lade bitte die Seite neu.');
            }
        }
        foreach ([$geber, $nehmer] as $teil) {
            $platz = $this->platz($tagId, (int) $teil['kind_id']);
            $vorher = (string) $teil['vorher'];
            if ($vorher === '') {
                $this->tun('DELETE FROM plaetze WHERE id = ?', [(int) $platz['id']]);
            } else {
                $stueck = explode(':', $vorher, 2);
                $this->tun('UPDATE plaetze SET art = ?, status = ? WHERE id = ?', [$stueck[0], $stueck[1] ?? '', (int) $platz['id']]);
            }
        }
        $this->tun(
            "UPDATE verlauf SET zurueck = 1, zurueck_wer = 'leitung', zurueck_zeit = ? WHERE id IN (?, ?)",
            [$jetzt->format('Y-m-d H:i:s'), (int) $geber['id'], (int) $nehmer['id']]
        );
        if ($gezaehlt) {
            $this->zaehlen($tagId);
        }
    }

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

    public const TAUSCH = 'tausch';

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
            throw new Hinweis('Das andere Kind gibt es nicht.');
        }
        if ((string) $b['bereich'] !== $bereich) {
            throw new Hinweis(nb_kindname($b) . ' ist nicht in ' . nb_bereich_name($bereich) . '. Tauschen geht nur im selben Bereich.');
        }
        foreach ([$a, $b] as $kind) {
            if ((int) $kind['aktiv'] !== 1) {
                throw new Hinweis(nb_kindname($kind) . ' steht nicht mehr auf der Liste.');
            }
        }
        // Wer gibt: hat an seinem Tag einen Platz. Wer bekommt: hat am anderen Tag keinen,
        // ist dort nicht gestrichen und nicht abwesend (wie beim Weitergeben).
        foreach ([[$tagX, $a, $tagY], [$tagY, $b, $tagX]] as [$tag, $kind, $anderer]) {
            $name = nb_kindname($kind);
            $platz = $this->platz((int) $tag['id'], (int) $kind['id']);
            if ($platz === null || (string) $platz['status'] !== 'belegt') {
                throw new Hinweis($name . ' hat am ' . nb_datum_kurz((string) $tag['datum']) . ' keinen Platz, der getauscht werden kann.');
            }
            $dort = $this->platz((int) $anderer['id'], (int) $kind['id']);
            $am = ' am ' . nb_datum_kurz((string) $anderer['datum']);
            if ($dort !== null && (string) $dort['status'] === 'belegt') {
                throw new Hinweis($name . ' hat' . $am . ' schon einen Platz.');
            }
            if ($dort !== null && (string) $dort['status'] === 'gestrichen') {
                throw new Hinweis($name . ' ist' . $am . ' gestrichen. Tauschen geht nicht.');
            }
            if (isset($this->abwesendAm((string) $anderer['datum'])[(int) $kind['id']])) {
                throw new Hinweis($name . ' ist' . $am . ' im Kalender der Leitung als abwesend eingetragen. Tauschen geht nicht.');
            }
        }
        return [$tagX, $tagY, $a, $b];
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
     * bekommen könnte (keinen Platz, nicht gestrichen, nicht abwesend), nach Datum.
     *
     * @return array<int,array<string,mixed>>
     */
    public function tauschTage(array $tag, int $kindId): array
    {
        $tage = [];
        foreach ($this->alle(
            "SELECT * FROM tage WHERE bereich = ? AND status = 'offen' AND id <> ? ORDER BY datum",
            [(string) $tag['bereich'], (int) $tag['id']]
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
    public function tauschZiele(array $tag, int $kindId): array
    {
        $hier = [];
        foreach ($this->weitergabeZiele($tag, $kindId) as $kind) {
            $hier[(int) $kind['id']] = true;
        }
        $ziele = [];
        foreach ($this->tauschTage($tag, $kindId) as $anderer) {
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
                return 'Dieses Angebot gibt es nicht mehr.';
            }
            if (!in_array((int) $angebot['an_kind_id'], $auswahl, true)) {
                throw new Hinweis('Annehmen kann nur, wer das Kind ausgewählt hat, dem der Tausch angeboten wird.');
            }
            $grund = $this->angebotGrund($angebot);
            if ($grund !== null) {
                $this->tun('DELETE FROM tausch_angebote WHERE id = ?', [$angebotId]);
                return 'Das Angebot gilt nicht mehr und ist gelöscht. ' . $grund;
            }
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
        $this->angebotLoeschen($angebotId, $auswahl, 'an_kind_id', 'Ablehnen kann nur, wer das Kind ausgewählt hat, dem der Tausch angeboten wird.');
    }

    /** Ein Angebot zurückziehen: nur für ein Kind der Auswahl, das es angeboten hat. */
    public function tauschZurueckziehen(int $angebotId, array $auswahl): void
    {
        $this->angebotLoeschen($angebotId, $auswahl, 'von_kind_id', 'Zurückziehen kann nur, wer das Kind ausgewählt hat, das den Tausch angeboten hat.');
    }

    private function angebotLoeschen(int $angebotId, array $auswahl, string $spalte, string $fremd): void
    {
        $auswahl = array_map('intval', $auswahl);
        $this->schreiben(function () use ($angebotId, $auswahl, $spalte, $fremd): void {
            $angebot = $this->eine('SELECT * FROM tausch_angebote WHERE id = ?', [$angebotId]);
            if ($angebot === null) {
                throw new Hinweis('Dieses Angebot gibt es nicht mehr.');
            }
            if (!in_array((int) $angebot[$spalte], $auswahl, true)) {
                throw new Hinweis($fremd);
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
            if (in_array($tagId, $gezaehlt, true)) {
                $this->zaehlen($tagId);
            }
        }
    }

    /**
     * Die Tausche, die den Tag $tagId mit einem anderen Tag verbinden und noch
     * gelten, je mit dem anderen Tag und dessen zwei Zeilen im Verlauf. 'geht':
     * die beiden Zeilen sind dort noch der neueste Stand, der Tausch lässt sich
     * dort auflösen. Für das Aufheben und seine Rückfrage.
     *
     * @return array<int,array{tag:array<string,mixed>,zeilen:array<int,array<string,mixed>>,geht:bool}>
     */
    public function tauscheAmTag(int $tagId): array
    {
        $ergebnis = [];
        $gesehen = [];
        foreach ($this->alle(
            'SELECT * FROM verlauf WHERE tag_id = ? AND zurueck = 0 AND aktion LIKE ? ORDER BY id',
            [$tagId, self::TAUSCH . ':%']
        ) as $eintrag) {
            $zeilen = $this->tauschZeilen($eintrag);
            if ($zeilen === null || isset($gesehen[(int) $zeilen[0]['id']])) {
                continue;
            }
            $gesehen[(int) $zeilen[0]['id']] = true;
            $andere = array_values(array_filter($zeilen, static function (array $z) use ($tagId): bool {
                return (int) $z['tag_id'] !== $tagId;
            }));
            $tag = count($andere) === 2 ? $this->tagNachId((int) $andere[0]['tag_id']) : null;
            if ($tag === null) {
                continue;
            }
            $geht = $this->tauschNeuester($andere);
            foreach ($andere as $zeile) {
                if (self::zustand($this->platz((int) $zeile['tag_id'], (int) $zeile['kind_id'])) !== (string) $zeile['nachher']) {
                    $geht = false;
                }
            }
            $ergebnis[] = ['tag' => $tag, 'zeilen' => $andere, 'geht' => $geht];
        }
        return $ergebnis;
    }

    /**
     * Vor dem Aufheben eines Tages (in derselben Schreibsperre): jeder Tausch
     * mit einem anderen Tag wird dort aufgelöst. Der andere Tag geht an das
     * Kind zurück, das ihn vor dem Tausch hatte; das andere Kind hat ihn nicht
     * mehr. Die beiden Zeilen dort gelten als von der Leitung zurückgenommen.
     * Hat sich am anderen Tag seitdem etwas geändert, bleibt er, wie er ist.
     */
    private function tauscheAufloesen(int $tagId, DateTimeImmutable $jetzt): void
    {
        foreach ($this->tauscheAmTag($tagId) as $tausch) {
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
            if ($gezaehlt) {
                $this->zaehlen($andererId);
            }
        }
    }

    /**
     * Einen Schritt zurücknehmen.
     *
     * Eltern: nur eigene Schritte (von Eltern gemacht, für ein Kind ihrer
     * Auswahl), nur solange der Tag offen ist; ein abgegebener Platz kommt nur
     * zurück, solange noch ein Platz frei ist. Die Leitung: jeden Schritt.
     * Zurückgenommen wird immer der neueste Schritt eines Kindes zuerst.
     *
     * @param array<int,int> $auswahl die von den Eltern gewählten Kinder
     */
    public function zurueck(int $verlaufId, string $rolle, array $auswahl, DateTimeImmutable $jetzt, ?string $ip = null): void
    {
        $leitung = $rolle === 'leitung';
        $ip = $leitung ? null : nb_ip($ip); // nur Schritte der Eltern bekommen eine IP
        $this->schreiben(function () use ($verlaufId, $leitung, $auswahl, $jetzt, $ip) {
            $eintrag = $this->eine('SELECT * FROM verlauf WHERE id = ?', [$verlaufId]);
            if ($eintrag === null) {
                throw new Hinweis('Diesen Schritt gibt es nicht mehr.');
            }
            if ((int) $eintrag['zurueck'] === 1) {
                throw new Hinweis('Dieser Schritt ist schon zurückgenommen.');
            }
            if (in_array((string) $eintrag['aktion'], ['weitergabe', 'erhalten'], true)) {
                // Ein weitergegebener Platz kommt nur über die Leitung zurück.
                if (!$leitung) {
                    throw new Hinweis('Einen weitergegebenen Platz holt nur die Leitung zurück. Sprich sie bitte an.');
                }
                $this->weitergabeZurueck($eintrag, $jetzt);
                $this->anmeldungenAufraeumen((int) $eintrag['tag_id'], $jetzt);
                return;
            }
            if (self::tauschTeil((string) $eintrag['aktion']) !== null) {
                // Ein Tausch kommt nur über die Leitung zurück, beide Plätze an beiden Tagen zusammen.
                if (!$leitung) {
                    throw new Hinweis('Einen getauschten Platz holt nur die Leitung zurück. Sprich sie bitte an.');
                }
                $this->tauschZurueck($eintrag, $jetzt);
                return;
            }
            if (self::reduziertTeile((string) $eintrag['aktion']) !== null) {
                // Plätze, die beim Reduzieren weggefallen sind, gibt nur die Leitung zurück, alle zusammen.
                if (!$leitung) {
                    throw new Hinweis('Diesen Platz musste die Leitung streichen. Zurückgeben kann ihn nur die Leitung.');
                }
                $this->reduziertZurueck($eintrag, $jetzt);
                return;
            }
            if (self::sicherTeile((string) $eintrag['aktion']) !== null) {
                // Die Art der Plätze hat die Leitung geändert; zurück nur durch sie, alle zusammen.
                if (!$leitung) {
                    throw new Hinweis('Das hat die Leitung geändert. Zurücknehmen kann es nur die Leitung.');
                }
                $this->sicherZurueck($eintrag, $jetzt);
                return;
            }
            $tagId = (int) $eintrag['tag_id'];
            $kindId = (int) $eintrag['kind_id'];
            $tag = $this->tagNachId($tagId);
            if ($tag === null) {
                throw new Hinweis('Den Tag gibt es nicht.');
            }
            if (!$leitung) {
                if ((string) $eintrag['wer'] !== 'eltern' || !in_array($kindId, array_map('intval', $auswahl), true)) {
                    throw new Hinweis('Du kannst nur deine eigenen Schritte zurücknehmen.');
                }
                if ((string) $tag['status'] !== 'offen') {
                    throw new Hinweis('Der Tag ist gesperrt. Änderungen macht jetzt nur noch die Leitung.');
                }
            }
            $neuester = (int) $this->wert(
                'SELECT id FROM verlauf WHERE tag_id = ? AND kind_id = ? AND zurueck = 0 ORDER BY id DESC LIMIT 1',
                [$tagId, $kindId]
            );
            if ($neuester !== $verlaufId) {
                throw new Hinweis('Für dieses Kind gibt es einen neueren Schritt. Nimm bitte zuerst den zurück.');
            }
            $gezaehlt = (int) $tag['gezaehlt'] === 1;
            if ($gezaehlt) {
                $this->zaehlungZurueck($tagId);
            }
            $platz = $this->platz($tagId, $kindId);
            if (self::zustand($platz) !== (string) $eintrag['nachher']) {
                throw new Hinweis('Der Stand hat sich inzwischen geändert. Lade bitte die Seite neu.');
            }
            $vorher = (string) $eintrag['vorher'];
            if ($vorher === '') {
                if ($platz !== null) {
                    $this->tun('DELETE FROM plaetze WHERE id = ?', [(int) $platz['id']]);
                }
            } else {
                $teile = explode(':', $vorher, 2);
                $art = $teile[0];
                $status = $teile[1] ?? '';
                $hatPlatz = $platz !== null && (string) $platz['status'] === 'belegt';
                if ($status === 'belegt' && !$hatPlatz && !$leitung) {
                    // Wie „Platz doch wieder nehmen“: in einer roten Strecke nicht, wenn das Kind seit
                    // diesem Schritt an einem anderen Tag der Strecke einen Platz bekommen hat (bis zum Vorabend).
                    $bis = $this->streckenSperreBis($tag, $kindId, $jetzt, $verlaufId);
                    if ($bis !== null) {
                        $kind = $this->kind($kindId);
                        throw new Hinweis(self::streckenSatz($kind !== null ? nb_kindname($kind) : 'Dein Kind', $bis, $jetzt->format('Y-m-d')));
                    }
                }
                if ($status === 'belegt' && !$hatPlatz && $this->frei($tag) < 1) {
                    throw new Hinweis(
                        $leitung
                            ? 'Es ist kein Platz mehr frei. Erhöhe bitte erst die Platzzahl oder mach einen Platz frei.'
                            : 'Der Platz ist inzwischen von einem anderen Kind belegt und kommt deshalb nicht zurück.'
                    );
                }
                if ($platz !== null) {
                    $this->tun('UPDATE plaetze SET art = ?, status = ? WHERE id = ?', [$art, $status, (int) $platz['id']]);
                } else {
                    $this->tun(
                        'INSERT INTO plaetze (tag_id, kind_id, art, status) VALUES (?, ?, ?, ?)',
                        [$tagId, $kindId, $art, $status]
                    );
                }
            }
            $this->tun(
                'UPDATE verlauf SET zurueck = 1, zurueck_wer = ?, zurueck_zeit = ?, zurueck_ip = ? WHERE id = ?',
                [$leitung ? 'leitung' : 'eltern', $jetzt->format('Y-m-d H:i:s'), $ip, $verlaufId]
            );
            $this->anmeldungenAufraeumen($tagId, $jetzt);
            if ($gezaehlt) {
                $this->zaehlen($tagId);
            }
        });
    }

    /**
     * Verlauf eines Tages, neueste zuerst. 'neuester' sagt, ob der Eintrag der
     * neueste noch gültige Schritt seines Kindes ist (nur der lässt sich zurücknehmen).
     *
     * @return array<int,array<string,mixed>>
     */
    public function verlauf(int $tagId): array
    {
        $eintraege = $this->alle(
            'SELECT v.*, k.vorname, k.zusatz, g.name AS gruppe
             FROM verlauf v JOIN kinder k ON k.id = v.kind_id JOIN gruppen g ON g.id = k.gruppe_id
             WHERE v.tag_id = ? ORDER BY v.id DESC',
            [$tagId]
        );
        $gesehen = [];
        foreach ($eintraege as $i => $eintrag) {
            $kindId = (int) $eintrag['kind_id'];
            $neuester = false;
            if ((int) $eintrag['zurueck'] === 0 && !isset($gesehen[$kindId])) {
                $gesehen[$kindId] = true;
                $neuester = true;
            }
            $eintraege[$i]['neuester'] = $neuester;
        }
        // Weitergeben steht als zwei Zeilen direkt hintereinander ('weitergabe', dann 'erhalten').
        // Angezeigt wird es als ein Eintrag „von … an …“; zurücknehmen geht nur, wenn beide Teile die neuesten sind.
        $stelle = [];
        foreach ($eintraege as $i => $eintrag) {
            $stelle[(int) $eintrag['id']] = $i;
        }
        foreach ($eintraege as $i => $eintrag) {
            if ((string) $eintrag['aktion'] !== 'weitergabe') {
                continue;
            }
            $j = $stelle[(int) $eintrag['id'] + 1] ?? null;
            if ($j === null || (string) $eintraege[$j]['aktion'] !== 'erhalten') {
                continue;
            }
            $eintraege[$i]['an_name'] = nb_kindname($eintraege[$j]);
            $eintraege[$i]['an_gruppe'] = (string) $eintraege[$j]['gruppe'];
            $eintraege[$i]['neuester'] = $eintraege[$i]['neuester'] && $eintraege[$j]['neuester'];
            $eintraege[$j]['teil'] = true;
        }
        // Ein Tausch steht als vier Zeilen an zwei Tagen ('tausch:1' bis 'tausch:4'). Je Tag wird daraus ein
        // Eintrag „getauscht“ bei der Zeile des Kindes, das an diesem Tag gibt ('tausch:1' bzw. 'tausch:3');
        // zurücknehmen geht nur, wenn alle vier Zeilen die neuesten ihres Kindes an ihrem Tag sind.
        foreach ($eintraege as $i => $eintrag) {
            $teil = self::tauschTeil((string) $eintrag['aktion']);
            if ($teil === null) {
                continue;
            }
            if ($teil === 2 || $teil === 4) {
                $eintraege[$i]['teil'] = true;
                continue;
            }
            $zeilen = $this->tauschZeilen($eintrag);
            if ($zeilen === null) {
                continue;
            }
            $nimmt = $teil === 1 ? $zeilen[1] : $zeilen[3];
            $andererTag = $this->tagNachId((int) ($teil === 1 ? $zeilen[2] : $zeilen[0])['tag_id']);
            $kind = $this->kind((int) $nimmt['kind_id']);
            $eintraege[$i]['tausch'] = [
                'an_name' => $kind !== null ? nb_kindname($kind) : '',
                'an_gruppe' => $kind !== null ? (string) $kind['gruppe'] : '',
                'datum' => $andererTag !== null ? (string) $andererTag['datum'] : '',
            ];
            $eintraege[$i]['neuester'] = $this->tauschNeuester($zeilen);
        }
        // Reduzieren und das Ändern der sicheren Plätze stehen als eine Zeile je Kind direkt hintereinander
        // ('reduziert:VON:AUF:I/N', 'sicherzahl:VON:AUF:I/N'). Angezeigt wird jeder Schritt als ein Eintrag
        // bei seiner ersten Zeile ('reduziert' bzw. 'sicherzahl'); zurücknehmen geht nur, wenn alle Teile die neuesten sind.
        foreach ([self::REDUZIERT => 'reduziert', self::SICHERZAHL => 'sicherzahl'] as $praefix => $feld) {
            foreach ($eintraege as $i => $eintrag) {
                $teile = self::gruppenTeile($praefix, (string) $eintrag['aktion']);
                if ($teile === null || $teile['i'] !== 1) {
                    continue;
                }
                $kinder = [['name' => nb_kindname($eintrag), 'gruppe' => (string) $eintrag['gruppe'], 'art' => explode(':', (string) $eintrag['vorher'])[0]]];
                $neuester = $eintrag['neuester'];
                for ($k = 1; $k < $teile['n']; $k++) {
                    $j = $stelle[(int) $eintrag['id'] + $k] ?? null;
                    $t = $j === null ? null : self::gruppenTeile($praefix, (string) $eintraege[$j]['aktion']);
                    if ($t === null || $t['i'] !== $k + 1 || $t['n'] !== $teile['n']) {
                        break;
                    }
                    $kinder[] = ['name' => nb_kindname($eintraege[$j]), 'gruppe' => (string) $eintraege[$j]['gruppe'], 'art' => explode(':', (string) $eintraege[$j]['vorher'])[0]];
                    $neuester = $neuester && $eintraege[$j]['neuester'];
                    $eintraege[$j]['teil'] = true;
                }
                $eintraege[$i][$feld] = $teile + ['kinder' => $kinder];
                $eintraege[$i]['neuester'] = $neuester;
            }
        }
        return $eintraege;
    }

    /**
     * Die Liste eines Tages: jedes Kind des Bereichs mit seinem Stand.
     * 'stand' ist: sicher, not, abgegeben, gestrichen (nicht erschienen),
     * weggefallen (beim Reduzieren gestrichen, siehe plaetzeAendern), abwesend oder ohne.
     *
     * @return array{tag:array<string,mixed>,kinder:array<int,array<string,mixed>>,frei:int,belegt:int}
     */
    public function uebersicht(array $tag): array
    {
        $tagId = (int) $tag['id'];
        $plaetze = [];
        foreach ($this->alle('SELECT * FROM plaetze WHERE tag_id = ?', [$tagId]) as $platz) {
            $plaetze[(int) $platz['kind_id']] = $platz;
        }
        $abwesend = $this->abwesendAm((string) $tag['datum']);
        $kinder = [];
        $belegt = 0;
        foreach ($this->kinder((string) $tag['bereich'], false) as $kind) {
            $id = (int) $kind['id'];
            $platz = $plaetze[$id] ?? null;
            if ($platz === null && (int) $kind['aktiv'] !== 1) {
                continue;
            }
            if ($platz !== null) {
                if ((string) $platz['status'] === 'belegt') {
                    $stand = (string) $platz['art'];
                    $belegt++;
                } elseif ((string) $platz['status'] === 'gestrichen' && $this->platzWeggefallen($tagId, $id)) {
                    $stand = 'weggefallen'; // beim Reduzieren weggefallen, weil Personal fehlt
                } else {
                    $stand = (string) $platz['status'];
                }
            } elseif (isset($abwesend[$id])) {
                $stand = 'abwesend';
            } else {
                $stand = 'ohne';
            }
            $kind['stand'] = $stand;
            $kind['name'] = nb_kindname($kind);
            $kinder[] = $kind;
        }
        return [
            'tag' => $tag,
            'kinder' => $kinder,
            'frei' => max(0, (int) $tag['plaetze'] - $belegt),
            'belegt' => $belegt,
        ];
    }

    // ---------------------------------------------------------- IP

    /** Alle Spalten, in denen eine IP-Adresse eines Schritts der Eltern steht. */
    public const IP_SPALTEN = [
        'verlauf' => ['ip', 'zurueck_ip'],
        'anmeldungen' => ['ip', 'zurueck_ip'],
        'kommentare' => ['ip'],
    ];

    /**
     * IP-Adressen leeren, die älter als IP_TAGE Tage sind: im Verlauf, bei den
     * Anmeldungen und bei den Kommentaren. Nur die IP wird leer, der Eintrag
     * selbst bleibt unverändert. Dass die alte IP danach nicht mehr lesbar in
     * der Datei steht, sorgt secure_delete in nb_db_oeffnen().
     *
     * @return int Zahl der geleerten Angaben
     */
    public function ipLeeren(DateTimeImmutable $jetzt): int
    {
        $grenze = $jetzt->modify('-' . self::IP_TAGE . ' days')->format('Y-m-d H:i:s');
        return (int) $this->schreiben(function () use ($grenze): int {
            $anzahl = 0;
            $anzahl += $this->tun('UPDATE verlauf SET ip = NULL WHERE ip IS NOT NULL AND zeit < ?', [$grenze]);
            $anzahl += $this->tun('UPDATE verlauf SET zurueck_ip = NULL WHERE zurueck_ip IS NOT NULL AND COALESCE(zurueck_zeit, zeit) < ?', [$grenze]);
            $anzahl += $this->tun('UPDATE anmeldungen SET ip = NULL WHERE ip IS NOT NULL AND zeit < ?', [$grenze]);
            $anzahl += $this->tun('UPDATE anmeldungen SET zurueck_ip = NULL WHERE zurueck_ip IS NOT NULL AND COALESCE(geaendert, zeit) < ?', [$grenze]);
            $anzahl += $this->tun('UPDATE kommentare SET ip = NULL WHERE ip IS NOT NULL AND zeit < ?', [$grenze]);
            return $anzahl;
        });
    }

    /**
     * ipLeeren() und versucheAufraeumen() höchstens einmal am Tag
     * (läuft mit dem Schließen bei jedem Aufruf einer Seite und bei
     * bin/schliessen.php, auf dem Server nachts per Zeitplan). Sonst nur eine
     * kleine Abfrage. Eine IP ist darum höchstens einen Tag länger da als
     * IP_TAGE, ein Fehlversuch höchstens einen Tag länger als VERSUCHE_STUNDEN.
     * Der Merker heißt aus alter Zeit nur ip_geleert_am.
     *
     * $uhr: Sekunden wie bei fehlversuch() (Web nimmt time()); $jetzt ist die
     * Uhr der App und kann lokal vorgegeben sein (NB_TEST_ZEIT).
     */
    private function ipLeerenEinmalAmTag(DateTimeImmutable $jetzt, int $uhr): void
    {
        $heute = $jetzt->format('Y-m-d');
        if ($this->einstellung('ip_geleert_am') === $heute) {
            return;
        }
        $this->schreiben(function () use ($jetzt, $heute, $uhr): void {
            $this->ipLeeren($jetzt);
            $this->versucheAufraeumen($uhr);
            $this->geraeteAufraeumen($uhr);
            $this->setze('ip_geleert_am', $heute);
        });
    }

    // ------------------------------------------------- Alte Tage
    //
    // Ein fertiger Tag (geschlossen oder gesperrt und gezählt) bleibt bis zum
    // Ende seines Kita-Jahres ganz stehen, mit Plätzen, Anmeldungen und
    // Verlauf; bis dahin gehen Ansehen, „Rückgängig“ und Wieder-Öffnen wie
    // immer. Ab dem Stichtag (KITA_JAHR_BEGINN) löscht die App ihn ganz,
    // frühestens wenn er AUFHEBEN_TAGE Tage alt ist (tageGrenze), dazu die
    // Abwesenheiten, die davor endeten. Kommentare und die Vorwarnung (Gelb)
    // gehen schon nach AUFHEBEN_TAGE Tagen (loeschGrenze). Die Zähler der
    // Kinder (zaehler, letzter_platz) bleiben: es werden nur Zeilen gelöscht,
    // nie über zaehlungZurueck(); am Stichtag wird nichts zurückgesetzt.

    /** Das Datum, vor dem Kommentare und Gelb gelöscht werden: einer von vor AUFHEBEN_TAGE Tagen bleibt noch. */
    public static function loeschGrenze(DateTimeImmutable $jetzt): string
    {
        return $jetzt->modify('-' . self::AUFHEBEN_TAGE . ' days')->format('Y-m-d');
    }

    /** Der letzte Beginn des Kita-Jahres, der heute oder früher liegt ("2026-08-01"). */
    public static function kitaJahrBeginn(DateTimeImmutable $jetzt): string
    {
        $jahr = (int) $jetzt->format('Y');
        $beginn = $jahr . '-' . self::KITA_JAHR_BEGINN;
        return $jetzt->format('Y-m-d') >= $beginn ? $beginn : ($jahr - 1) . '-' . self::KITA_JAHR_BEGINN;
    }

    /**
     * Das Datum, vor dem Tage und Abwesenheiten gelöscht werden: das frühere von
     * kitaJahrBeginn() und loeschGrenze() (Schonfrist: ein Tag von vor AUFHEBEN_TAGE Tagen bleibt noch).
     */
    public static function tageGrenze(DateTimeImmutable $jetzt): string
    {
        return min(self::kitaJahrBeginn($jetzt), self::loeschGrenze($jetzt));
    }

    /**
     * Alles löschen, was vor den Grenzen liegt: Tage und Abwesenheiten vor tageGrenze(),
     * Kommentare und Gelb vor loeschGrenze(). Ein Tag geht nur,
     * wenn er nicht offen und gezählt ist; ein wieder geöffneter oder nicht
     * gezählter alter Tag bleibt bis zum nächsten Lauf nach dem Zählen.
     *
     * @return int Zahl der gelöschten Tage
     */
    public function alteTageLoeschen(DateTimeImmutable $jetzt): int
    {
        $grenze = self::tageGrenze($jetzt);
        $kurz = self::loeschGrenze($jetzt);
        return (int) $this->schreiben(function () use ($grenze, $kurz): int {
            $tage = $this->alle(
                "SELECT id, datum FROM tage
                 WHERE datum < ? AND status <> 'offen' AND gezaehlt = 1 ORDER BY datum, id",
                [$grenze]
            );
            foreach ($tage as $tag) {
                $tagId = (int) $tag['id'];
                $datum = (string) $tag['datum'];
                // Wird ein späterer Tag wieder geöffnet, sucht zaehlungZurueck() den letzten Platz auch an
                // anderen gezählten Tagen. Damit das ohne diesen Tag dasselbe ergibt, steht sein Datum danach
                // bei den gezählten Plätzen derselben Kinder an den Tagen, die bleiben (letzter_vorher).
                $this->tun(
                    'UPDATE plaetze SET letzter_vorher = ?
                     WHERE gezaehlt = 1 AND tag_id <> ? AND (letzter_vorher IS NULL OR letzter_vorher < ?)
                       AND kind_id IN (SELECT kind_id FROM plaetze WHERE tag_id = ? AND gezaehlt = 1)',
                    [$datum, $tagId, $datum, $tagId]
                );
                $this->tun('DELETE FROM verlauf WHERE tag_id = ?', [$tagId]);
                $this->tun('DELETE FROM anmeldungen WHERE tag_id = ?', [$tagId]);
                $this->tun('DELETE FROM plaetze WHERE tag_id = ?', [$tagId]);
                $this->tun('DELETE FROM tage WHERE id = ?', [$tagId]);
            }
            $this->tun('DELETE FROM kommentare WHERE datum < ?', [$kurz]);
            $this->tun('DELETE FROM abwesenheiten WHERE bis < ?', [$grenze]);
            // Die Vorwarnung (Gelb) je Datum: vergangene Einträge fielen bisher nur beim nächsten Schalten heraus.
            $gelb = $this->gelbTage();
            $bleibt = array_filter($gelb, static function (string $datum) use ($kurz): bool {
                return $datum >= $kurz;
            }, ARRAY_FILTER_USE_KEY);
            if (count($bleibt) !== count($gelb)) {
                $this->setze('ampel_gelb', (string) json_encode((object) $bleibt, JSON_UNESCAPED_UNICODE));
            }
            return count($tage);
        });
    }

    /** alteTageLoeschen() höchstens einmal am Tag (wie ipLeerenEinmalAmTag). */
    private function alteTageLoeschenEinmalAmTag(DateTimeImmutable $jetzt): void
    {
        $heute = $jetzt->format('Y-m-d');
        if ($this->einstellung('alte_tage_geloescht_am') === $heute) {
            return;
        }
        $this->schreiben(function () use ($jetzt, $heute): void {
            $this->alteTageLoeschen($jetzt);
            $this->setze('alte_tage_geloescht_am', $heute);
        });
    }

    /**
     * Vorgabe (lässt sich ändern): In der Datensicherung
     * der Technik steht keine IP, auch keine der letzten IP_TAGE Tage. Leert in
     * der Kopie jede Spalte aus IP_SPALTEN; die Einträge selbst bleiben. Nur für
     * die Kopie in sicherungSchreiben(), nie für die Datenbank der App. Wer die
     * IPs in der Sicherung behalten will, nimmt dort den einen Aufruf heraus.
     */
    private static function ipInKopieLeeren(PDO $kopie): void
    {
        foreach (self::IP_SPALTEN as $tabelle => $spalten) {
            $kopie->exec('UPDATE ' . $tabelle . ' SET ' . implode(' = NULL, ', $spalten) . ' = NULL');
        }
    }

    // ----------------------------------------------------------- Kommentare

    /**
     * Die Kommentare, die an $datum zu sehen sind. Gehört $datum zu einer roten
     * Strecke aus mehreren Tagen (rotStrecke()), sind es alle Kommentare der
     * Strecke, nach Zeit; jeder bleibt an seinem eigenen Tag gespeichert (`datum`).
     * Sonst nur die Kommentare von $datum.
     *
     * @return array<int,array<string,mixed>>
     */
    public function kommentare(string $datum): array
    {
        $strecke = $this->rotStrecke($datum);
        if (count($strecke) < 2) {
            return $this->alle('SELECT * FROM kommentare WHERE datum = ? AND geloescht = 0 ORDER BY id', [$datum]);
        }
        $fragen = implode(', ', array_fill(0, count($strecke), '?'));
        return $this->alle('SELECT * FROM kommentare WHERE datum IN (' . $fragen . ') AND geloescht = 0 ORDER BY zeit, id', $strecke);
    }

    /**
     * $ip nur bei einem Kommentar der Eltern; die Leitung schreibt ohne.
     *
     * Für die Eltern gelten zwei Grenzen, für die Leitung keine:
     * KOMMENTARE_JE_TAG sichtbare Kommentare am Tag und KOMMENTARE_JE_IP Kommentare
     * je IP in BREMSE_MINUTEN (gezählt über `ip` und `zeit` der Kommentare, auch
     * gelöschte). Ist die IP der Eltern leer oder ungültig, zählen alle Kommentare
     * ohne IP aus diesen Minuten zusammen.
     */
    public function kommentarAnlegen(string $datum, string $von, string $text, DateTimeImmutable $jetzt, ?string $ip = null): int
    {
        $this->datumPruefen($datum);
        $sauber = nb_text($text);
        if ($sauber === null || $sauber === '') {
            throw new Hinweis('Der Kommentar ist leer.');
        }
        if (nb_laenge($sauber) > 500) {
            throw new Hinweis('Der Kommentar ist zu lang (höchstens 500 Zeichen).');
        }
        $von = $this->nameSaeubern($von, 'Der Absender', 200, true);
        if ($ip !== null) {
            if ((int) $this->wert('SELECT COUNT(*) FROM kommentare WHERE datum = ? AND geloescht = 0', [$datum]) >= self::KOMMENTARE_JE_TAG) {
                throw new Hinweis('Für diesen Tag gibt es schon sehr viele Kommentare. Sprich bitte die Leitung an.');
            }
            $seit = $jetzt->modify('-' . self::BREMSE_MINUTEN . ' minutes')->format('Y-m-d H:i:s');
            if ((int) $this->wert('SELECT COUNT(*) FROM kommentare WHERE ip IS ? AND zeit > ?', [nb_ip($ip), $seit]) >= self::KOMMENTARE_JE_IP) {
                throw new Hinweis('Du hast gerade sehr viele Kommentare geschrieben. Warte bitte eine Viertelstunde, dann geht es wieder.');
            }
        }
        $this->tun(
            'INSERT INTO kommentare (datum, von, text, zeit, ip) VALUES (?, ?, ?, ?, ?)',
            [$datum, $von, $sauber, $jetzt->format('Y-m-d H:i:s'), nb_ip($ip)]
        );
        return (int) $this->db->lastInsertId();
    }

    /**
     * Mit $datum (die Seite eines Tages) nur ein Kommentar, der dort steht:
     * einer dieses Tages oder seiner roten Strecke.
     */
    public function kommentarLoeschen(int $id, ?string $datum = null): void
    {
        if ($datum !== null) {
            $tage = $this->rotStrecke($datum);
            if (count($tage) === 0) {
                $tage = [$datum];
            }
            $kommentarTag = $this->wert('SELECT datum FROM kommentare WHERE id = ?', [$id]);
            if (!is_string($kommentarTag) || !in_array($kommentarTag, $tage, true)) {
                throw new Hinweis('Diesen Kommentar gibt es an diesem Tag nicht (mehr).');
            }
        }
        $this->tun("UPDATE kommentare SET geloescht = 1, text = '' WHERE id = ?", [$id]);
    }

    // --------------------------------------------------------------- Import

    /**
     * Kinderliste aus Text einlesen. Zwei Schreibweisen, auch gemischt:
     *
     *   ## Eulen (U3)
     *   - Ahorn
     *   - Mohn; K.
     *
     * oder je Zeile: Bereich; Gruppe; Vorname; Zusatz
     * (ab "Zusatz" freiwillig). Kinder, die es schon gibt, bleiben unverändert.
     *
     * Danach dürfen noch "Zähler; letzter Platz" stehen. Die Spalte Zähler
     * wird überlesen (den Zähler führt die App allein; ein neues Kind
     * startet mit dem Durchschnitt seines Bereichs), "zaehler_ueberlesen" sagt,
     * ob eine Zeile dort etwas stehen hatte. Der letzte Platz gilt.
     *
     * Ältere Listen haben nach dem Zusatz noch die Hälfte. Steht dort genau
     * A oder B (groß oder klein), ist es eine ältere Zeile: das Feld wird übergangen.
     *
     * @return array{neu:int,vorhanden:int,gruppen:int,fehler:array<int,string>,zaehler_ueberlesen:bool}
     */
    public function importieren(string $text): array
    {
        if (preg_match('//u', $text) !== 1) {
            throw new Hinweis('Die Liste enthält ungültige Zeichen. Füge sie bitte als UTF-8-Text ein.');
        }
        if (strlen($text) > 200000) {
            throw new Hinweis('Die Liste ist zu lang.');
        }
        $zeilen = preg_split('/\r\n|\r|\n/', $text);
        if ($zeilen === false) {
            $zeilen = [];
        }
        return $this->schreiben(function () use ($zeilen) {
            $ergebnis = ['neu' => 0, 'vorhanden' => 0, 'gruppen' => 0, 'fehler' => [], 'zaehler_ueberlesen' => false];
            $gruppeId = null;
            foreach ($zeilen as $nr => $roh) {
                $zeile = nb_text((string) $roh);
                if ($zeile === null || $zeile === '') {
                    continue;
                }
                $wo = 'Zeile ' . ($nr + 1);
                try {
                    if ($zeile[0] === '#') {
                        if (preg_match('/^#+\s*(.+?)\s*\(\s*([^()]+?)\s*\)\s*$/u', $zeile, $m) !== 1) {
                            $gruppeId = null;
                            throw new Hinweis('Überschrift ohne Bereich. So geht es: "## Eulen (U3)".');
                        }
                        $bereich = nb_bereich_lesen($m[2]);
                        if ($bereich === null) {
                            $gruppeId = null;
                            throw new Hinweis('Der Bereich muss U3 oder Ü3 sein.');
                        }
                        $gruppeId = $this->gruppeFinden($m[1], $bereich, $ergebnis);
                        continue;
                    }
                    $zeile = (string) preg_replace('/^(?:[-*•]\s+|\d+[.)]\s+)/u', '', $zeile);
                    $felder = array_map('trim', preg_split('/[;\t]/', $zeile) ?: []);
                    if (count($felder) === 0 || $felder[0] === '') {
                        continue;
                    }
                    $ersterBereich = nb_bereich_lesen($felder[0]);
                    if ($ersterBereich !== null && count($felder) >= 3) {
                        $ziel = $this->gruppeFinden($felder[1], $ersterBereich, $ergebnis);
                        $rest = array_slice($felder, 2);
                    } elseif (strcasecmp($felder[0], 'Bereich') === 0) {
                        continue;
                    } else {
                        if ($gruppeId === null) {
                            throw new Hinweis('Davor fehlt eine Überschrift mit der Gruppe, zum Beispiel "## Eulen (U3)".');
                        }
                        $ziel = $gruppeId;
                        $rest = $felder;
                    }
                    $vorname = $rest[0] ?? '';
                    $zusatz = $rest[1] ?? '';
                    if (isset($rest[2]) && preg_match('/^[AB]$/i', $rest[2]) === 1) {
                        array_splice($rest, 2, 1);
                    }
                    if (isset($rest[2]) && $rest[2] !== '') {
                        $ergebnis['zaehler_ueberlesen'] = true;
                    }
                    $letzter = isset($rest[3]) && $rest[3] !== '' ? $rest[3] : null;
                    if ($this->kindVorhanden($vorname, $zusatz, $ziel)) {
                        $ergebnis['vorhanden']++;
                        continue;
                    }
                    $this->kindAnlegen($vorname, $zusatz, $ziel, $letzter);
                    $ergebnis['neu']++;
                } catch (Hinweis $e) {
                    $ergebnis['fehler'][] = $wo . ': ' . $e->getMessage();
                }
            }
            return $ergebnis;
        });
    }

    private function gruppeFinden(string $name, string $bereich, array &$ergebnis): int
    {
        $name = $this->nameSaeubern($name, 'Der Name der Gruppe', 40, true);
        $gruppe = $this->eine('SELECT id FROM gruppen WHERE name = ? COLLATE NOCASE AND bereich = ?', [$name, $bereich]);
        if ($gruppe !== null) {
            return (int) $gruppe['id'];
        }
        $ergebnis['gruppen']++;
        return $this->gruppeAnlegen($name, $bereich);
    }

    private function kindVorhanden(string $vorname, string $zusatz, int $gruppeId): bool
    {
        $gruppe = $this->gruppe($gruppeId);
        if ($gruppe === null) {
            return false;
        }
        $vorname = (string) preg_replace('/\s+/u', ' ', (string) nb_text($vorname));
        $zusatz = (string) preg_replace('/\s+/u', ' ', (string) nb_text($zusatz));
        foreach ($this->kinder((string) $gruppe['bereich']) as $kind) {
            if (strcasecmp((string) $kind['vorname'], $vorname) === 0 && strcasecmp((string) $kind['zusatz'], $zusatz) === 0) {
                return true;
            }
        }
        return false;
    }

    // ------------------------------------------- Anmeldung: Bremse, Sitzung

    /**
     * Zu viele Fehlversuche dieser IP in den letzten BREMSE_MINUTEN?
     *
     * Diese Bremse gilt je IP, bei jeder Art. Beim Tages-Link gilt
     * LINK_VERSUCHE, sonst BREMSE_VERSUCHE. Eine Grenze für alle zusammen
     * gibt es nur bei Leitung und Technik (gesamtGebremst): sie hält nur
     * unbekannte Geräte auf, damit ein Fremder durch Probieren niemanden
     * aussperrt, der sich schon einmal angemeldet hat. Eltern-Passwort,
     * Namens-Suche, Tages-Link und Team-Link bremsen nur je IP; bei IPv6 je /64 (bremseIp).
     */
    public function gebremst(string $art, string $ip, int $jetzt): bool
    {
        return $this->versucheJeIp($art, $ip, $jetzt) >= (in_array($art, self::LINK_ARTEN, true) ? self::LINK_VERSUCHE : self::BREMSE_VERSUCHE);
    }

    /** Bei den Links (LINK_ARTEN): so viele falsche, dass auch ein gültiger Link wartet (LINK_SPERRE)? */
    public function linkGesperrt(string $art, string $ip, int $jetzt): bool
    {
        return in_array($art, self::LINK_ARTEN, true) && $this->versucheJeIp($art, $ip, $jetzt) >= self::LINK_SPERRE;
    }

    private function versucheJeIp(string $art, string $ip, int $jetzt): int
    {
        return (int) $this->wert(
            'SELECT COUNT(*) FROM versuche WHERE art = ? AND ip = ? AND zeit > ?',
            [$art, self::bremseIp($ip), $jetzt - self::BREMSE_MINUTEN * 60]
        );
    }

    /**
     * Die Adresse, unter der die Bremse zählt. IPv4 bleibt, wie sie ist. Bei IPv6 zählt das ganze /64:
     * ein Anschluss hat ein /64 und kann darin die Adresse je Anfrage wechseln
     * ("2001:db8:1:2:a:b:c:d" -> "2001:db8:1:2::/64"). Eine IPv4 in IPv6-Form (::ffff:192.0.2.1) zählt als IPv4.
     * Alles andere bleibt, wie es ist.
     */
    public static function bremseIp(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }
        $bytes = inet_pton($ip);
        if ($bytes === false || strlen($bytes) !== 16) {
            return $ip;
        }
        if (substr($bytes, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            return (string) inet_ntop(substr($bytes, 12));
        }
        return inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /**
     * Gesamtbremse (nur GESAMT_ARTEN): gab es in den letzten BREMSE_MINUTEN
     * über alle IPs zusammen GESAMT_VERSUCHE Fehlversuche, wartet jedes Gerät,
     * das nicht bekannt ist ($kennung = die Kennung des Browsers, nb_g). Web
     * fragt das vor dem Passwort: während der Bremse wird keins geprüft.
     */
    public function gesamtGebremst(string $art, string $kennung, int $jetzt): bool
    {
        if (!in_array($art, self::GESAMT_ARTEN, true)) {
            return false;
        }
        return $this->versucheGesamt($art, $jetzt) >= self::GESAMT_VERSUCHE && !$this->geraetBekannt($art, $kennung, $jetzt);
    }

    private function versucheGesamt(string $art, int $jetzt): int
    {
        return (int) $this->wert('SELECT COUNT(*) FROM versuche WHERE art = ? AND zeit > ?', [$art, $jetzt - self::BREMSE_MINUTEN * 60]);
    }

    public function fehlversuch(string $art, string $ip, int $jetzt): void
    {
        $this->versucheAufraeumen($jetzt);
        $this->tun('INSERT INTO versuche (art, ip, zeit) VALUES (?, ?, ?)', [$art, self::bremseIp($ip), $jetzt]);
        if (in_array($art, self::GESAMT_ARTEN, true) && $this->versucheGesamt($art, $jetzt) >= self::GESAMT_VERSUCHE) {
            $this->gesamtbremseVermerken($art, $jetzt);
        }
    }

    /**
     * Die Gesamtbremse ist angesprungen: ein Eintrag im Verlauf der Technik,
     * ohne IP, höchstens einer je Art in BREMSE_MINUTEN.
     */
    private function gesamtbremseVermerken(string $art, int $jetzt): void
    {
        $zone = nb_zeitzone();
        $was = 'gesamtbremse_' . $art;
        $grenze = (new DateTimeImmutable('@' . ($jetzt - self::BREMSE_MINUTEN * 60)))->setTimezone($zone)->format('Y-m-d H:i:s');
        foreach ($this->technikVerlaufRoh() as $eintrag) {
            if ($eintrag['was'] === $was && $eintrag['zeit'] > $grenze) {
                return;
            }
        }
        $this->technikVermerken($was, (new DateTimeImmutable('@' . $jetzt))->setTimezone($zone));
    }

    /**
     * Bekannte Geräte von Leitung und Technik: nach einer erfolgreichen
     * Anmeldung merkt sich die App die Kennung des Browsers (nb_g), nur als
     * HMAC mit dem Geheimnis der App, getrennt je Art. Höchstens GERAETE_MAX je
     * Art (die zuletzt angemeldeten); GERAETE_TAGE nach der letzten Anmeldung
     * ist ein Gerät vergessen. Die Tabelle steht nicht in der Sicherung.
     */
    private function geraetHash(string $art, string $kennung): string
    {
        return hash_hmac('sha256', 'geraet|' . $art . '|' . $kennung, $this->einstellung('geheim'));
    }

    public function geraetBekannt(string $art, string $kennung, int $jetzt): bool
    {
        if ($kennung === '') {
            return false;
        }
        return $this->eine(
            'SELECT hash FROM geraete WHERE art = ? AND hash = ? AND zuletzt > ?',
            [$art, $this->geraetHash($art, $kennung), $jetzt - self::GERAETE_TAGE * 86400]
        ) !== null;
    }

    public function geraetMerken(string $art, string $kennung, int $jetzt): void
    {
        if ($kennung === '' || !in_array($art, self::GESAMT_ARTEN, true)) {
            return;
        }
        $this->schreiben(function () use ($art, $kennung, $jetzt): void {
            $this->tun(
                'INSERT INTO geraete (art, hash, zuletzt) VALUES (?, ?, ?)
                 ON CONFLICT(art, hash) DO UPDATE SET zuletzt = excluded.zuletzt',
                [$art, $this->geraetHash($art, $kennung), $jetzt]
            );
            $this->geraeteAufraeumen($jetzt);
            $this->tun(
                'DELETE FROM geraete WHERE art = ? AND hash NOT IN
                 (SELECT hash FROM geraete WHERE art = ? ORDER BY zuletzt DESC, rowid DESC LIMIT ?)',
                [$art, $art, self::GERAETE_MAX]
            );
        });
    }

    /** Geräte, deren letzte Anmeldung GERAETE_TAGE oder länger her ist, löschen (auch im täglichen Lauf). */
    private function geraeteAufraeumen(int $jetzt): int
    {
        return $this->tun('DELETE FROM geraete WHERE zuletzt <= ?', [$jetzt - self::GERAETE_TAGE * 86400]);
    }

    /**
     * Fehlversuche aller Arten, die älter als VERSUCHE_STUNDEN sind,
     * löschen. Gerufen bei jedem Fehlversuch und im täglichen Lauf.
     * $jetzt in Sekunden, dieselbe Uhr wie die Einträge (time()).
     */
    private function versucheAufraeumen(int $jetzt): int
    {
        return $this->tun('DELETE FROM versuche WHERE zeit < ?', [$jetzt - self::VERSUCHE_STUNDEN * 3600]);
    }

    public function versucheLoeschen(string $art, string $ip): void
    {
        $this->tun('DELETE FROM versuche WHERE art = ? AND ip = ?', [$art, self::bremseIp($ip)]);
    }

    public function adminPasswortGesetzt(): bool
    {
        return $this->einstellung('admin_hash') !== '';
    }

    public function setzeAdminPasswort(string $passwort): void
    {
        if (strlen($passwort) < self::ADMIN_PASSWORT_MIN) {
            throw new Hinweis('Das Admin-Passwort braucht mindestens ' . self::ADMIN_PASSWORT_MIN . ' Zeichen.');
        }
        if (strlen($passwort) > 200) {
            throw new Hinweis('Das Passwort ist zu lang.');
        }
        $this->setze('admin_hash', password_hash($passwort, PASSWORD_DEFAULT));
        // Alle Geräte der Leitung abmelden; die Sitzungen der Technik bleiben.
        $this->tun("DELETE FROM sitzungen WHERE substr(hash, 1, 2) <> 't:'");
    }

    public function adminPasswortStimmt(string $passwort): bool
    {
        $hash = $this->einstellung('admin_hash');
        return $hash !== '' && strlen($passwort) <= 200 && password_verify($passwort, $hash);
    }

    public function elternPasswortAn(): bool
    {
        return $this->einstellung('eltern_passwort_an', '0') === '1' && $this->einstellung('eltern_passwort_hash') !== '';
    }

    /** Eltern-Passwort einschalten (mit neuem oder dem schon gespeicherten Passwort) oder ausschalten. */
    public function setzeElternPasswort(bool $an, string $passwort = ''): void
    {
        if ($passwort !== '') {
            if (strlen($passwort) < self::ELTERN_PASSWORT_MIN || strlen($passwort) > 200) {
                throw new Hinweis('Das Eltern-Passwort braucht mindestens ' . self::ELTERN_PASSWORT_MIN . ' Zeichen.');
            }
            $this->setze('eltern_passwort_hash', password_hash($passwort, PASSWORD_DEFAULT));
        }
        if ($an && $this->einstellung('eltern_passwort_hash') === '') {
            throw new Hinweis('Gib zum Einschalten bitte ein Eltern-Passwort an.');
        }
        $this->setze('eltern_passwort_an', $an ? '1' : '0');
    }

    /**
     * Namen auf der Eltern-Seite verstecken: eine Zeile bei den
     * Einstellungen, Vorgabe aus. Unabhängig vom Eltern-Passwort.
     */
    /**
     * Sind die Namen auf der Eltern-Seite versteckt? Eine neue Datenbank startet mit „an“ (nb_schema);
     * fehlt die Zeile (ältere Datenbank, nie umgeschaltet), gilt wie bisher „aus“.
     */
    public function namenVersteckt(): bool
    {
        return $this->einstellung('namen_verstecken', '0') === '1';
    }

    public function setzeNamenVerstecken(bool $an): void
    {
        $this->setze('namen_verstecken', $an ? '1' : '0');
    }

    // -------------------------------------------------- Datenschutz
    //
    // Zwei Texte für die Seite „Datenschutz“: wer verantwortlich ist (mit
    // Kontakt) und weitere Hinweise der Kita. Eingetragen werden sie auf der
    // Seite der Technik; die Leitung sieht sie nur. Zwei Zeilen bei den
    // Einstellungen, kein neuer Aufbau der Datenbank. Die Seite zeigt sie als
    // reinen Text; sie sind öffentlich und bleiben in der Datensicherung.

    public function datenschutzKontakt(): string
    {
        return $this->einstellung('datenschutz_kontakt');
    }

    public function datenschutzHinweise(): string
    {
        return $this->einstellung('datenschutz_hinweise');
    }

    /** Mit $jetzt steht die Änderung als Schritt der Technik im Verlauf (ohne den Inhalt). */
    public function setzeDatenschutz(string $kontakt, string $hinweise, ?DateTimeImmutable $jetzt = null): void
    {
        $kontakt = self::datenschutzText($kontakt, 'Verantwortlich und Kontakt', self::DATENSCHUTZ_KONTAKT_MAX);
        $hinweise = self::datenschutzText($hinweise, 'Weitere Hinweise der Kita', self::DATENSCHUTZ_HINWEISE_MAX);
        $this->schreiben(function () use ($kontakt, $hinweise, $jetzt): void {
            $this->setze('datenschutz_kontakt', $kontakt);
            $this->setze('datenschutz_hinweise', $hinweise);
            if ($jetzt !== null) {
                $this->technikVermerken('datenschutz', $jetzt);
            }
        });
    }

    // -------------------------------------------------- Farben
    //
    // Drei Farben stellt die Technik ein: zwei Hausfarben und die Farbe der
    // Knöpfe. Die Vorgaben sind die Werte aus public/app.css; die Ampel-Farben
    // gehören nicht dazu. Gespeichert als eine Zeile bei den Einstellungen
    // ('farben': die drei Werte und ein Stand, der bei jeder Änderung wächst,
    // damit ein Browser nach einer Änderung die neuen Farben lädt).

    /** Name der Variable in app.css => Vorgabe (dieselben Werte wie dort). */
    public const FARBEN = ['orange' => '#f49717', 'hausgruen' => '#84bc00', 'knopf' => '#4a7600'];
    /** So viel Kontrast braucht weiße Schrift auf der Knopf-Farbe (WCAG, normale Schrift). */
    public const KNOPF_KONTRAST_MIN = 4.5;

    /** @return array{farben:array<string,string>|null,stand:int} */
    private function farbenRoh(): array
    {
        $daten = json_decode($this->einstellung('farben', '{}'), true);
        $daten = is_array($daten) ? $daten : [];
        $stand = is_int($daten['stand'] ?? null) ? max(0, $daten['stand']) : 0;
        $farben = null;
        if (is_array($daten['farben'] ?? null)) {
            $farben = [];
            foreach (array_keys(self::FARBEN) as $name) {
                $wert = $daten['farben'][$name] ?? null;
                if (!is_string($wert) || preg_match('/^#[0-9a-f]{6}$/', $wert) !== 1) {
                    $farben = null; // ein kaputter Wert: wie ohne eigene Farben
                    break;
                }
                $farben[$name] = $wert;
            }
        }
        return ['farben' => $farben, 'stand' => $stand];
    }

    /** @return array<string,string>|null die eigenen Farben, oder null (dann gelten die Vorgaben) */
    public function eigeneFarben(): ?array
    {
        return $this->farbenRoh()['farben'];
    }

    /** @return array<string,string> die Farben, die gerade gelten */
    public function farben(): array
    {
        return $this->eigeneFarben() ?? self::FARBEN;
    }

    /** Stand der eigenen Farben für die Adresse /farben.css; null = keine eigenen Farben. */
    public function farbenStand(): ?int
    {
        $roh = $this->farbenRoh();
        return $roh['farben'] === null ? null : $roh['stand'];
    }

    /** Kontrast zwischen Weiß und der Farbe #rrggbb (WCAG 2), 1 bis 21. */
    public static function kontrastZuWeiss(string $farbe): float
    {
        $hell = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $gewicht) {
            $wert = hexdec(substr($farbe, 1 + 2 * $i, 2)) / 255;
            $wert = $wert <= 0.03928 ? $wert / 12.92 : (($wert + 0.055) / 1.055) ** 2.4;
            $hell += $gewicht * $wert;
        }
        return 1.05 / ($hell + 0.05);
    }

    /**
     * Die drei Farben setzen. Angenommen wird nur #rrggbb; auf der Knopf-Farbe
     * muss weiße Schrift gut lesbar sein.
     *
     * @param array<string,string> $farben Name => Wert, die Namen aus FARBEN
     */
    public function setzeFarben(array $farben, DateTimeImmutable $jetzt): void
    {
        $namen = ['orange' => 'Erste Hausfarbe', 'hausgruen' => 'Zweite Hausfarbe', 'knopf' => 'Farbe der Knöpfe'];
        $neu = [];
        foreach (array_keys(self::FARBEN) as $name) {
            $wert = strtolower(trim((string) ($farben[$name] ?? '')));
            if (preg_match('/^#[0-9a-f]{6}$/', $wert) !== 1) {
                throw new Hinweis('„' . $namen[$name] . '“ ist kein Farbwert. Nimm bitte einen Wert wie ' . self::FARBEN[$name] . '.');
            }
            $neu[$name] = $wert;
        }
        if (self::kontrastZuWeiss($neu['knopf']) < self::KNOPF_KONTRAST_MIN) {
            throw new Hinweis('Auf dieser Farbe der Knöpfe ist weiße Schrift schlecht zu lesen. Nimm bitte eine dunklere Farbe.');
        }
        $this->schreiben(function () use ($neu, $jetzt): void {
            $stand = $this->farbenRoh()['stand'] + 1;
            $this->setze('farben', (string) json_encode(['farben' => $neu, 'stand' => $stand]));
            $this->technikVermerken('farben', $jetzt);
        });
    }

    /** Die eigenen Farben herausnehmen; danach gelten die Vorgaben aus app.css. */
    public function farbenZurueckstellen(DateTimeImmutable $jetzt): void
    {
        $this->schreiben(function () use ($jetzt): void {
            $stand = $this->farbenRoh()['stand'] + 1;
            $this->setze('farben', (string) json_encode(['stand' => $stand]));
            $this->technikVermerken('farben_zurueck', $jetzt);
        });
    }

    /** Mehrere Zeilen erlaubt; Zeilenenden vereinheitlicht, Steuerzeichen und Rand entfernt. */
    private static function datenschutzText(string $text, string $was, int $max): string
    {
        $sauber = nb_text(str_replace(["\r\n", "\r"], "\n", $text));
        if ($sauber === null) {
            throw new Hinweis('Im Feld „' . $was . '“ steht ein Zeichen, das die App nicht lesen kann.');
        }
        $sauber = (string) preg_replace("/\n{3,}/", "\n\n", $sauber);
        if (nb_laenge($sauber) > $max) {
            throw new Hinweis('Das Feld „' . $was . '“ ist zu lang (höchstens ' . $max . ' Zeichen).');
        }
        return $sauber;
    }

    public function elternPasswortStimmt(string $passwort): bool
    {
        $hash = $this->einstellung('eltern_passwort_hash');
        return $hash !== '' && strlen($passwort) <= 200 && password_verify($passwort, $hash);
    }

    // ------------------------------------------- Link für die Eltern
    //
    // Die Eltern-Seite öffnet sich nur mit dem Link des Tages: /l/ + acht
    // Zeichen. Jeder Link gehört zu einem Kalendertag (Zeitzone der App) und
    // gilt bis 24 Uhr dieses Tages. Es gelten höchstens zwei zugleich: der von
    // heute und, sobald erzeugt, der von morgen. Die Links stehen als eine Zeile
    // bei den Einstellungen ('eltern_links', {"2026-12-02": "…", "2026-12-03": "…"}),
    // im Klartext, weil die Leitung sie wieder sehen und kopieren muss. Ältere
    // Links werden beim nächsten Schreiben überschrieben. Kein Umbau der
    // Datenbank: ältere Stände der App lassen die Zeile links liegen.
    //
    // Ein Gerät merkt sich den Zugang mit einem gesiegelten Wert (Datum + HMAC
    // über Datum und Link mit dem Geheimnis der App), nicht mit dem Link selbst.
    // Wird der Link erneuert, passt das Siegel nicht mehr.

    /** @return array<string,string> Datum => Link (nur gut geformte Einträge) */
    private function elternLinksRoh(): array
    {
        $daten = json_decode($this->einstellung('eltern_links', '{}'), true);
        $links = [];
        foreach (is_array($daten) ? $daten : [] as $datum => $code) {
            if (is_string($datum) && nb_datum_gueltig($datum) && is_string($code) && self::linkNormal($code) === $code) {
                $links[$datum] = $code;
            }
        }
        return $links;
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
    // verlängert. Gespeichert bleibt nur Datum => Link (eltern_links).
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
     * Ende der roten Strecke, sonst $datum selbst.
     */
    public function elternLinkGiltBis(string $datum): string
    {
        $rot = $this->roteDatenAb(nb_tag_weiter($datum, -3));
        $ende = self::streckenEnde($datum, $rot);
        // Ist der Link beim Aufheben auf spätere Tage gewandert, gilt er bis zu deren Ende.
        $links = $this->elternLinksRoh();
        foreach ($links as $von => $code) {
            if (isset($links[$datum]) && $von > $datum && $code === $links[$datum]) {
                $ende = max($ende, self::streckenEnde($von, $rot));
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
        foreach ($links as $von => $code) {
            $ende = self::streckenEnde($von, $rot);
            foreach (array_keys($rot) as $tag) {
                if ($von <= $tag && $tag <= $ende) {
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
     * (der früheste solche Tag; der deckt den Rest seiner Strecke mit ab). Ein
     * Tag, unter dem schon ein anderer Link steht, bleibt bei diesem. Kein
     * neuer Link; der Link gilt dadurch nie länger als vorher.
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
        foreach ($vorher as $code => $tage) {
            $tage = array_keys($tage);
            sort($tage);
            foreach ($tage as $tag) {
                if (!isset($rot[$tag]) || isset($abdeckung[$code][$tag]) || isset($neu[$tag])) {
                    continue;
                }
                $neu[$tag] = (string) $code;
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
        [$heute, $morgen] = self::heuteMorgen($jetzt);
        if ($links === []) {
            return [];
        }
        $rot = $this->roteDatenAb(nb_tag_weiter((string) min(array_keys($links)), -3));
        $gueltig = [];
        foreach (array_keys($links) as $datum) {
            $ende = self::streckenEnde($datum, $rot);
            if ($datum <= $morgen && $ende >= $heute) {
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
            return $links[$von];
        }
        return (string) $this->schreiben(function () use ($datum, $jetzt): string {
            $links = $this->elternLinksRoh(); // in der Schreibsperre noch einmal: zwei Aufrufe zugleich erzeugen nur einen Link
            $von = $this->linkFuer($links, $datum, $jetzt);
            if ($von !== null) {
                return $links[$von];
            }
            return $this->linkNeuSetzen($links, $datum, $jetzt);
        });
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
        $alt = [];
        $ersetzt = [];
        $ziel = $datum;
        foreach ($this->linksGueltig($links, $jetzt) as $von => $ende) {
            $strecke = $ganzeStrecke ? $this->rotStrecke($von) : [];
            $beruehrt = $strecke !== [] && $strecke[0] <= $datum && $datum <= $ende;
            if (($von <= $datum && $datum <= $ende) || $beruehrt) {
                $ziel = min($ziel, $von);
                $alt[$links[$von]] = true;
                $ersetzt[$von] = true;
            }
        }
        do {
            $neu = self::linkErzeugen();
        } while (in_array($neu, $links, true)); // nie gleich einem anderen oder dem bisherigen Link
        $heute = $jetzt->format('Y-m-d');
        $behalten = [];
        if ($links !== []) {
            $rot = $this->roteDatenAb(nb_tag_weiter((string) min(array_keys($links)), -3));
            foreach ($links as $von => $code) {
                if (isset($ersetzt[$von]) || self::streckenEnde($von, $rot) < $heute) {
                    continue; // ersetzt (der neue steht unter $ziel) oder abgelaufen
                }
                $behalten[$von] = isset($alt[$code]) ? $neu : $code;
            }
        }
        $behalten[$ziel] = $neu;
        ksort($behalten);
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
            if ($code !== '' && hash_equals($links[$datum], $code) && $treffer === null) {
                $treffer = $datum; // derselbe Link unter zwei Daten (gewandert): der früheste
            }
        }
        return $treffer;
    }

    private function zugangSiegel(string $datum, string $code): string
    {
        return hash_hmac('sha256', 'elternlink|' . $datum . '|' . $code, $this->einstellung('geheim'));
    }

    /** Der Wert, den sich ein Gerät nach dem Öffnen des Links von $datum merkt. Enthält den Link nicht. */
    public function elternZugang(string $datum): string
    {
        $links = $this->elternLinksRoh();
        if (!isset($links[$datum])) {
            throw new InvalidArgumentException('Für diesen Tag gibt es keinen Link.');
        }
        return $datum . '.' . $this->zugangSiegel($datum, $links[$datum]);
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
            && hash_equals($this->zugangSiegel($datum, $links[$datum]), $teile[1])) {
            return $datum;
        }
        // Ist der Link beim Aufheben auf einen späteren Tag gewandert, gilt das
        // Siegel weiter: es passt nur zu demselben Link (nicht zu einem fremden
        // oder erneuerten), und nur vorwärts.
        $treffer = null;
        foreach ($this->linksGueltig($links, $jetzt) as $von => $ende) {
            if ($von > $datum && hash_equals($this->zugangSiegel($datum, $links[$von]), $teile[1]) && $treffer === null) {
                $treffer = $von;
            }
        }
        return $treffer;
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
    // welche Kinder heute und morgen je Bereich einen Platz haben. Der
    // Schlüssel steht wie der Link der Eltern im Klartext bei den
    // Einstellungen ('team_link', '' = keiner) und wird mit hash_equals
    // verglichen. Es gibt höchstens einen; ein neuer ersetzt den alten sofort.
    // Er bleibt in der Datensicherung: darin stehen die Namen ohnehin, und
    // nach dem Zurückholen geht der Link des Teams weiter.

    /** So viele Bytes aus der Zufallsquelle hat der Schlüssel (als 32 Hex-Zeichen, 128 Bit). */
    public const TEAM_LINK_BYTES = 16;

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

    /** So viele Daten merkt sich ntfy_gesendet (die neuesten). */
    public const NTFY_DATEN_MAX = 60;
    /** So lange gilt ein Senden als „läuft gerade“; danach darf ein neues Auslösen es noch einmal versuchen. */
    private const NTFY_LAEUFT_SEKUNDEN = 60;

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
    // Auf der Seite „Tag“ schickt die Leitung auf Knopfdruck eine Mail mit dem
    // Link des Tages an den Verteiler der Eltern oder des Teams (Mail::senden).
    // Nie von selbst. Den Server trägt die Technik ein, Absender, Verteiler und
    // Vorlage die Leitung. Alles als Zeilen bei den Einstellungen, kein Umbau:
    // mail_server ('' = nicht eingerichtet), mail_port, mail_art, mail_benutzer,
    // mail_passwort (nie angezeigt, nicht in der Sicherung), mail_name,
    // mail_absender, mail_eltern, mail_team, mail_betreff, mail_text ('' = Vorgabe),
    // mail_fehler (Zeit und Art des letzten Fehlers, ohne Passwort und Text).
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

    public function mailBetreff(): string
    {
        $betreff = $this->einstellung('mail_betreff');
        return $betreff === '' ? Mail::BETREFF_VORGABE : $betreff;
    }

    public function mailText(): string
    {
        $text = $this->einstellung('mail_text');
        return $text === '' ? Mail::TEXT_VORGABE : $text;
    }

    /** Die Leitung trägt Absender, die zwei Verteiler (je darf leer sein) und die Vorlage ein. */
    public function setzeMailLeitung(string $name, string $absender, string $eltern, string $team, string $betreff, string $text, DateTimeImmutable $jetzt): void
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
        $betreff = Mail::betreffPruefen($betreff);
        $text = Mail::textPruefen($text);
        $neu = ['mail_name' => $name, 'mail_absender' => $absender, 'mail_eltern' => $eltern, 'mail_team' => $team,
            'mail_betreff' => $betreff === Mail::BETREFF_VORGABE ? '' : $betreff, 'mail_text' => $text === Mail::TEXT_VORGABE ? '' : $text];
        $this->schreiben(function () use ($neu, $jetzt): void {
            $geaendert = false;
            foreach ($neu as $schluessel => $wert) {
                if ($this->einstellung($schluessel) !== $wert) {
                    $this->setze($schluessel, $wert);
                    $geaendert = true;
                }
            }
            if ($geaendert) {
                $this->technikVermerken('mail_leitung', $jetzt);
            }
        });
    }

    /** Kann die Leitung an diesen Verteiler senden? Server, Absender und Adresse des Verteilers sind eingetragen. */
    public function mailBereit(string $an): bool
    {
        return $this->mailEingerichtet() && $this->mailAbsender() !== '' && $this->mailVerteiler($an) !== '';
    }

    /**
     * Die fertige Mail für den Link eines Tages: die Vorlage der Leitung mit
     * Datum, Bereich (die an dem Tag roten Bereiche, sonst alle), Link und den
     * Abholzeiten des Tages (abholZeilen).
     *
     * @return array{betreff:string,text:string}
     */
    public function mailEntwurf(string $datum, string $link): array
    {
        $tage = $this->tageAm($datum);
        $rot = array_keys($tage);
        $namen = array_map('nb_bereich_name', count($rot) > 0 ? $rot : array_keys(NB_BEREICHE));
        $bereich = count($namen) > 1 ? implode(', ', array_slice($namen, 0, -1)) . ' und ' . $namen[count($namen) - 1] : (string) ($namen[0] ?? '');
        return Mail::ausfuellen($this->mailBetreff(), $this->mailText(), [
            'datum' => nb_datum_lang($datum),
            'bereich' => $bereich,
            'link' => $link,
            'abholung' => self::abholZeilen($tage),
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
    private function mailSendenRoh(string $an, string $betreff, string $text, DateTimeImmutable $jetzt): ?string
    {
        $art = null;
        try {
            ($this->mailSender)($this->mailSmtp(), $this->mailName(), $this->mailAbsender(), $an, $betreff, $text);
        } catch (MailFehler $e) {
            $art = $e->getMessage();
        } catch (Hinweis $e) {
            $art = 'Angaben ungültig: ' . $e->getMessage();
        } catch (Throwable $e) {
            $art = 'Fehler beim Senden';
        }
        if ($art !== null) {
            $this->setze('mail_fehler', (string) json_encode(['zeit' => $jetzt->format('Y-m-d H:i:s'), 'art' => $art], JSON_UNESCAPED_UNICODE));
        }
        return $art;
    }

    /**
     * Die Leitung schickt Betreff und Text (schon ausgefüllt, von ihr
     * vielleicht geändert) an einen Verteiler. Ins Verlauf kommt nur, wann und
     * an welchen; scheitert es, wirft es einen Hinweis.
     */
    public function mailSenden(string $an, string $betreff, string $text, DateTimeImmutable $jetzt): void
    {
        if (!$this->mailBereit($an)) {
            throw new Hinweis('Für ' . Mail::VERTEILER[$an] . ' ist kein Verteiler eingetragen. Das machst du unter Einstellungen, Karte „Mail“.');
        }
        $betreff = Mail::betreffPruefen($betreff);
        $text = Mail::textPruefen($text);
        $art = $this->mailSendenRoh($this->mailVerteiler($an), $betreff, $text, $jetzt);
        $this->technikVermerken($art === null ? 'mail_' . $an : 'mail_' . $an . '_fehler', $jetzt);
        if ($art !== null) {
            throw new Hinweis('Die Mail an ' . Mail::VERTEILER[$an] . ' ist nicht gesendet. Den Fehler sieht die Technik. Versuch es später noch einmal oder schick den Link selbst.');
        }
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

    /** @return array<int,array{zeit:string,was:string}> die letzten Mails der Leitung an die Verteiler, neueste zuerst */
    public function mailVerlauf(int $hoechstens = 3): array
    {
        $liste = array_values(array_filter($this->technikVerlauf(self::TECHNIK_VERLAUF_MAX), static function (array $eintrag): bool {
            return in_array($eintrag['was'], ['mail_eltern', 'mail_team', 'mail_eltern_fehler', 'mail_team_fehler'], true);
        }));
        return array_slice($liste, 0, $hoechstens);
    }

    // ------------------------------------------------------ Technik
    //
    // Ein eigener Zugang neben der Leitung, mit eigenem Passwort (eine Zeile
    // bei den Einstellungen) und eigenen Sitzungen. Die Sitzungen liegen in
    // derselben Tabelle wie die der Leitung, aber unter einem anderen
    // Schlüssel: 't:' + sha256('technik|' + Geheimnis). Die Leitung sucht
    // sha256(Geheimnis): kein Geheimnis passt an beiden Türen. Kein Umbau der
    // Datenbank, ältere Stände der App lassen diese Zeilen links liegen.

    public function technikPasswortGesetzt(): bool
    {
        return $this->einstellung('technik_hash') !== '';
    }

    /** Setzt das Passwort der Technik; alle Sitzungen der Technik enden. */
    public function setzeTechnikPasswort(string $passwort): void
    {
        if (strlen($passwort) < self::TECHNIK_PASSWORT_MIN) {
            throw new Hinweis('Das Passwort der Technik braucht mindestens ' . self::TECHNIK_PASSWORT_MIN . ' Zeichen.');
        }
        if (strlen($passwort) > 200) {
            throw new Hinweis('Das Passwort ist zu lang.');
        }
        if ($this->adminPasswortStimmt($passwort)) {
            throw new Hinweis('Nimm bitte ein anderes Passwort als das der Leitung.');
        }
        $this->setze('technik_hash', password_hash($passwort, PASSWORD_DEFAULT));
        $this->tun("DELETE FROM sitzungen WHERE substr(hash, 1, 2) = 't:'");
    }

    public function technikPasswortStimmt(string $passwort): bool
    {
        $hash = $this->einstellung('technik_hash');
        return $hash !== '' && strlen($passwort) <= 200 && password_verify($passwort, $hash);
    }

    /**
     * Die Technik setzt das Passwort der Leitung neu, ohne das alte zu kennen.
     * Alle Geräte der Leitung sind danach abgemeldet; der Schritt steht im Verlauf.
     */
    public function leitungPasswortNeu(string $passwort, DateTimeImmutable $jetzt): void
    {
        if ($this->technikPasswortStimmt($passwort)) {
            throw new Hinweis('Nimm bitte ein anderes Passwort als das der Technik.');
        }
        $this->schreiben(function () use ($passwort, $jetzt): void {
            $this->setzeAdminPasswort($passwort);
            $this->technikVermerken('leitung_passwort', $jetzt);
        });
    }

    private static function technikSitzungHash(string $token): string
    {
        return 't:' . hash('sha256', 'technik|' . $token);
    }

    public function technikSitzungAnlegen(int $jetzt): string
    {
        $token = bin2hex(random_bytes(32));
        $this->tun('DELETE FROM sitzungen WHERE bis < ?', [$jetzt]);
        $this->tun('INSERT INTO sitzungen (hash, bis) VALUES (?, ?)', [self::technikSitzungHash($token), $jetzt + self::TECHNIK_SITZUNG_STUNDEN * 3600]);
        return $token;
    }

    public function technikSitzungGueltig(string $token, int $jetzt): bool
    {
        if ($token === '' || strlen($token) > 128 || !$this->technikPasswortGesetzt()) {
            return false;
        }
        return $this->eine('SELECT hash FROM sitzungen WHERE hash = ? AND bis >= ?', [self::technikSitzungHash($token), $jetzt]) !== null;
    }

    public function technikSitzungBeenden(string $token): void
    {
        $this->tun('DELETE FROM sitzungen WHERE hash = ?', [self::technikSitzungHash($token)]);
    }

    /** Was im Verlauf der Technik stehen kann (nur was geändert wurde, nie der Inhalt). */
    public const TECHNIK_SCHRITTE = [
        'sicherung', 'leitung_passwort', 'logo_hochgeladen', 'logo_entfernt', 'favicon_hochgeladen', 'favicon_entfernt', 'farben', 'farben_zurueck', 'datenschutz',
        // Ntfy: Schritte der Technik, dann die der Leitung (nie mit Schlüssel oder Text)
        'ntfy_server', 'ntfy_entfernt', 'ntfy_schluessel_gesetzt', 'ntfy_schluessel_entfernt', 'ntfy_probe',
        'ntfy_an', 'ntfy_aus', 'ntfy_text',
        // Gesamtbremse der Anmeldung angesprungen (ohne IP)
        'gesamtbremse_admin', 'gesamtbremse_technik',
        // Mail: Schritte der Technik, dann die der Leitung (nie mit Passwort, Adresse oder Text)
        'mail_server', 'mail_entfernt', 'mail_passwort_gesetzt', 'mail_passwort_entfernt', 'mail_probe',
        'mail_leitung', 'mail_eltern', 'mail_team', 'mail_eltern_fehler', 'mail_team_fehler',
        // Team-Link neu durch die Leitung (ohne Schlüssel)
        'team_link',
    ];

    /**
     * Verlauf der Technik: wann eine Datensicherung abgerufen, das Passwort
     * der Leitung neu gesetzt, das Logo, die Farben oder die Texte der Seite
     * „Datenschutz“ geändert wurden, dazu wann die Gesamtbremse der Anmeldung
     * angesprungen ist (ohne IP). Der Verlauf der Tage braucht einen Tag und
     * ein Kind; darum steht dieser als eine Zeile bei den Einstellungen
     * ('technik_verlauf', die neuesten TECHNIK_VERLAUF_MAX Einträge). Kein Umbau.
     *
     * @param string $was einer der TECHNIK_SCHRITTE
     */
    public function technikVermerken(string $was, DateTimeImmutable $jetzt): void
    {
        if (!in_array($was, self::TECHNIK_SCHRITTE, true)) {
            throw new InvalidArgumentException('Unbekannter Eintrag');
        }
        $this->schreiben(function () use ($was, $jetzt): void {
            $liste = $this->technikVerlaufRoh();
            $liste[] = ['zeit' => $jetzt->format('Y-m-d H:i:s'), 'was' => $was];
            $liste = array_slice($liste, -self::TECHNIK_VERLAUF_MAX);
            $this->setze('technik_verlauf', (string) json_encode($liste));
        });
    }

    /** @return array<int,array{zeit:string,was:string}> */
    private function technikVerlaufRoh(): array
    {
        $daten = json_decode($this->einstellung('technik_verlauf', '[]'), true);
        $liste = [];
        foreach (is_array($daten) ? $daten : [] as $eintrag) {
            if (is_array($eintrag) && is_string($eintrag['zeit'] ?? null) && in_array($eintrag['was'] ?? null, self::TECHNIK_SCHRITTE, true)) {
                $liste[] = ['zeit' => $eintrag['zeit'], 'was' => $eintrag['was']];
            }
        }
        return $liste;
    }

    /** @return array<int,array{zeit:string,was:string}> neueste zuerst */
    public function technikVerlauf(int $hoechstens = 20): array
    {
        return array_slice(array_reverse($this->technikVerlaufRoh()), 0, $hoechstens);
    }

    /** Stand der Datenbank (PRAGMA user_version). */
    public function datenbankStand(): int
    {
        return (int) $this->wert('PRAGMA user_version');
    }

    /** @return array<string,mixed>|null der Tag, der zuletzt gesperrt oder von selbst geschlossen wurde */
    public function zuletztGeschlossen(): ?array
    {
        return $this->eine(
            "SELECT datum, bereich, status, geschlossen_am FROM tage
             WHERE status IN ('gesperrt','geschlossen') AND geschlossen_am IS NOT NULL
             ORDER BY geschlossen_am DESC, id DESC LIMIT 1"
        );
    }

    /**
     * Datensicherung: eine in sich stimmige Kopie der Datenbank nach
     * $ziel. VACUUM INTO liest in einem Zug, auch wenn gerade jemand schreibt.
     * In der Kopie werden danach die Anmeldungen (Sitzungen), die Fehlversuche,
     * die bekannten Geräte und die Passwörter von Leitung und Technik geleert (auch die Links der
     * Eltern, die Technik sieht sie nirgends; auch die IP-Adressen der
     * Eltern, der Zugangs-Schlüssel für Ntfy und das Passwort für den
     * Mail-Server) und ein neues Geheimnis
     * gesetzt; das Eltern-Passwort bleibt, sonst stünde die Eltern-Seite nach
     * dem Zurückholen offen. Die Kopie wird neu geschrieben, damit nichts
     * Geleertes darin stehen bleibt.
     */
    public function sicherungSchreiben(string $ziel): void
    {
        if (file_exists($ziel)) {
            throw new RuntimeException('Das Ziel der Sicherung gibt es schon.');
        }
        $this->db->prepare('VACUUM INTO ?')->execute([$ziel]);
        $kopie = new PDO('sqlite:' . $ziel);
        $kopie->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $kopie->exec('BEGIN IMMEDIATE');
        $kopie->exec('DELETE FROM sitzungen');
        $kopie->exec('DELETE FROM versuche');
        // Die bekannten Geräte von Leitung und Technik stehen nicht in der Sicherung.
        $kopie->exec('DELETE FROM geraete');
        $kopie->exec("UPDATE einstellungen SET wert = '' WHERE name = 'admin_hash'");
        $kopie->exec("DELETE FROM einstellungen WHERE name = 'technik_hash'");
        // Die Technik sieht den Link der Eltern nirgends, auch nicht in der Sicherung.
        $kopie->exec("DELETE FROM einstellungen WHERE name = 'eltern_links'");
        // Der Team-Link auch nicht: wer die Sicherung hat, sähe sonst unter /team/… laufend die Namen von heute und morgen.
        // Nach dem Zurückholen legt die Leitung einen neuen an.
        $kopie->exec("UPDATE einstellungen SET wert = '' WHERE name = 'team_link'");
        // Der Zugangs-Schlüssel für Ntfy und das Passwort für den Mail-Server stehen nicht in der Sicherung.
        $kopie->exec("DELETE FROM einstellungen WHERE name IN ('ntfy_schluessel', 'mail_passwort')");
        // Keine IP der Eltern in der Kopie (Vorgabe, lässt sich ändern).
        self::ipInKopieLeeren($kopie);
        $kopie->prepare("UPDATE einstellungen SET wert = ? WHERE name = 'geheim'")->execute([bin2hex(random_bytes(32))]);
        $kopie->exec('COMMIT');
        $kopie->exec('VACUUM');
        $pruefung = (string) $kopie->query('PRAGMA integrity_check')->fetchColumn();
        $kopie = null;
        if ($pruefung !== 'ok') {
            throw new RuntimeException('Die Kopie der Datenbank ist nicht in Ordnung.');
        }
    }

    /** Neue Admin-Sitzung; gibt das Geheimnis für das Cookie zurück. */
    public function sitzungAnlegen(int $jetzt, int $dauer = self::SITZUNG_STUNDEN * 3600): string
    {
        $token = bin2hex(random_bytes(32));
        $this->tun('DELETE FROM sitzungen WHERE bis < ?', [$jetzt]);
        $this->tun('INSERT INTO sitzungen (hash, bis) VALUES (?, ?)', [hash('sha256', $token), $jetzt + $dauer]);
        return $token;
    }

    public function sitzungGueltig(string $token, int $jetzt): bool
    {
        if ($token === '' || strlen($token) > 128) {
            return false;
        }
        return $this->eine('SELECT hash FROM sitzungen WHERE hash = ? AND bis >= ?', [hash('sha256', $token), $jetzt]) !== null;
    }

    public function sitzungBeenden(string $token): void
    {
        $this->tun('DELETE FROM sitzungen WHERE hash = ?', [hash('sha256', $token)]);
    }
}
