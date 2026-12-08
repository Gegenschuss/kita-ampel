<?php
// Abholzeit: ein Teil der Klasse Notbetreuung, als Trait eingebunden (use NotbetreuungAbholzeit).
// Die Konstanten dazu stehen in der Klasse (src/Notbetreuung.php).

declare(strict_types=1);

trait NotbetreuungAbholzeit
{
    // ---------------------------------------------------------- Abholzeit
    //
    // Je Tag und Bereich darf die Leitung eintragen, bis wann die Eltern ihr Kind
    // abholen (Spalte tage.abholen_bis, "14:00"; leer = keine Angabe). Sie gehört
    // zum Tag und geht mit ihm (Rot aufheben, Löschen der alten Tage). Kein Eintrag
    // im Verlauf: der Verlauf hat je Zeile ein Kind, die Abholzeit gilt für alle.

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
}
