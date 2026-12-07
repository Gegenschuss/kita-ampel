<?php
// Die Zahl der sicheren Plätze ist je Bereich (U3, Ü3) eine Einstellung der Leitung (Vorgabe 10).
//
// - Rechnung: mit einer anderen Zahl als 10, nie mehr sichere Plätze als Plätze oder anwesende Kinder.
// - Ohne gespeicherte Einstellung gilt 10, eine frühere gemeinsame Zahl gilt für beide Bereiche;
//   Speichern über die Seite der Leitung, 0 bis 99, sonst abgelehnt.
// - Die Zahl gilt ab dem nächsten Auslösen: Ein ausgelöster Tag behält seine sicheren Plätze,
//   auch beim Ändern der Platzzahl und beim Zählen.
// - Fragen und Antworten, Hilfe und Hinweis beim Auslösen nennen die eingestellte Zahl; das Feld
//   stehen auf der Karte „Tag“ der Einstellungen (je Bereich eins).
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher oder in einem Wegwerf-Ordner.

declare(strict_types=1);

function spCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

/** Der Teil der Seite, der zur Karte mit dieser Überschrift gehört. */
function spKarte(string $html, string $ueberschrift): string
{
    foreach (explode('<section', $html) as $teil) {
        if (strpos($teil, '<h2>' . $ueberschrift . '</h2>') !== false) {
            return (string) strstr($teil . '</section>', '</section>', true);
        }
    }
    throw new Fehlschlag('Keine Karte „' . $ueberschrift . '“ auf der Seite');
}

test('Rechnung: mit 8 sicheren Plätzen gibt es bei 12 Plätzen 8 sichere und 4 Notplätze', function (): void {
    gleich(8, Vergabe::sichereAnzahl(12, 20, 8));
    gleich(4, Vergabe::notplaetze(12, 8));
    gleich(8, Vergabe::sichereAnzahl(8, 20, 8), 'bei 8 Plätzen alle sicher');
    gleich(0, Vergabe::notplaetze(8, 8));
    gleich(5, Vergabe::sichereAnzahl(5, 20, 8), 'bei weniger Plätzen alle sicher');
    gleich(0, Vergabe::notplaetze(5, 8));
    gleich(6, Vergabe::sichereAnzahl(12, 6, 8), 'nie mehr sichere Plätze als anwesende Kinder');
    gleich(15, Vergabe::sichereAnzahl(20, 30, 15), 'auch mehr als 10');
    gleich(5, Vergabe::notplaetze(20, 15));
});

test('Einstellung je Bereich: ohne gespeicherten Wert 10, sonst die gespeicherte Zahl; 0 geht, 100 und -1 werden abgelehnt', function (): void {
    $nb = neueApp();
    gleich(10, $nb->sicherePlaetze('U3'), 'Vorgabe U3');
    gleich(10, $nb->sicherePlaetze('UE3'), 'Vorgabe Ü3');
    $nb->setzeSicherePlaetze('U3', 6);
    gleich(6, $nb->sicherePlaetze('U3'));
    gleich(10, $nb->sicherePlaetze('UE3'), 'Ü3 bleibt');
    foreach ([100, -1, -3] as $falsch) {
        $meldung = wirft(static function () use ($nb, $falsch): void {
            $nb->setzeSicherePlaetze('U3', $falsch);
        }, (string) $falsch);
        wahr(strpos($meldung, 'für U3 bitte eine Zahl zwischen 0 und 99') !== false, 'ein klarer Satz: ' . $meldung);
        gleich(6, $nb->sicherePlaetze('U3'), 'die alte Zahl bleibt nach ' . $falsch);
    }
    wirft(static function () use ($nb): void {
        $nb->setzeSicherePlaetze('XX', 5);
    }, 'unbekannter Bereich');
    $nb->setzeSicherePlaetze('UE3', 0);
    gleich(0, $nb->sicherePlaetze('UE3'), 'untere Grenze 0');
    $nb->setzeSicherePlaetze('UE3', 99);
    gleich(99, $nb->sicherePlaetze('UE3'), 'obere Grenze');
    // Ein unbrauchbarer Wert in der Datenbank gilt als Vorgabe.
    $nb->setze('sichere_U3', 'viele');
    gleich(10, $nb->sicherePlaetze('U3'), 'unbrauchbarer Wert');
    $nb->setze('sichere_U3', '0');
    gleich(0, $nb->sicherePlaetze('U3'), 'gespeicherte 0');
});

test('Eine schon gespeicherte gemeinsame Zahl gilt für beide Bereiche, bis ein Bereich eine eigene hat', function (): void {
    $nb = neueApp();
    $nb->setze('sichere_plaetze', '7');
    gleich(7, $nb->sicherePlaetze('U3'));
    gleich(7, $nb->sicherePlaetze('UE3'));
    $nb->setzeSicherePlaetze('U3', 4);
    gleich(4, $nb->sicherePlaetze('U3'), 'eigene Zahl geht vor');
    gleich(7, $nb->sicherePlaetze('UE3'), 'Ü3 weiter mit der gemeinsamen');
});

test('Auslösen: ein mit 10 ausgelöster Tag bleibt nach dem Umstellen auf 8, ein danach ausgelöster hat 8', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $alt = $nb->ausloesen('2026-12-02', 'UE3', 12, zeit('2026-12-02 07:30'));
    $sicherVorher = mitPlatz($nb, $alt, 'sicher');
    gleich(10, count($sicherVorher), 'mit der Vorgabe 10 sichere Plätze');
    gleich(2, $nb->frei($nb->tagNachId($alt)), '2 Notplätze');

    $nb->setzeSicherePlaetze('UE3', 8);
    gleich($sicherVorher, mitPlatz($nb, $alt, 'sicher'), 'nach dem Umstellen dieselben sicheren Plätze');
    gleich(2, $nb->frei($nb->tagNachId($alt)), 'dieselben Notplätze');

    // Die Platzzahl am Tag ändert weiter nur die Notplätze.
    $nb->plaetzeAendern($alt, 14);
    gleich($sicherVorher, mitPlatz($nb, $alt, 'sicher'), 'nach dem Ändern der Platzzahl dieselben sicheren Plätze');
    gleich(4, $nb->frei($nb->tagNachId($alt)), '4 Notplätze nach dem Ändern auf 14');
    $nb->plaetzeAendern($alt, 10);
    gleich($sicherVorher, mitPlatz($nb, $alt, 'sicher'), 'auch bei 10 Plätzen');
    gleich(0, $nb->frei($nb->tagNachId($alt)));

    // Zählen: genau die 10 Kinder mit Platz bekommen +1.
    $nb->sperren($alt, zeit('2026-12-02 17:00'));
    gleich($sicherVorher, mitPlatz($nb, $alt, 'sicher'), 'nach dem Zählen dieselben sicheren Plätze');
    $gezaehlt = array_values(array_filter($ids['fuechse'], static function (int $id) use ($nb): bool {
        return zaehler($nb, $id) === 1.0;
    }));
    gleich($sicherVorher, $gezaehlt, 'gezählt werden die 10 Kinder des Tages');

    $neu = $nb->ausloesen('2026-12-03', 'UE3', 12, zeit('2026-12-03 07:30'));
    gleich(8, count(mitPlatz($nb, $neu, 'sicher')), 'der neue Tag hat 8 sichere Plätze');
    gleich(4, $nb->frei($nb->tagNachId($neu)), 'und 4 Notplätze');
    gleich([], array_values(array_intersect($sicherVorher, mitPlatz($nb, $neu, 'sicher'))), 'nach dem Zähler: die anderen Kinder');

    $wenig = $nb->ausloesen('2026-12-04', 'UE3', 8, zeit('2026-12-04 07:30'));
    gleich(8, count(mitPlatz($nb, $wenig, 'sicher')), 'bei 8 Plätzen alle sicher');
    gleich(0, $nb->frei($nb->tagNachId($wenig)), 'kein Notplatz');
});

test('Auslösen am Vorabend: beide Tage rechnen mit der Zahl, die beim Auslösen eingestellt war', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $nb->setzeSicherePlaetze('UE3', 6);
    $erster = $nb->ausloesen('2026-12-02', 'UE3', 12, zeit('2026-12-01 19:00'));
    $nb->setzeSicherePlaetze('UE3', 9);
    $zweiter = $nb->ausloesen('2026-12-03', 'UE3', 12, zeit('2026-12-01 19:05'));
    gleich(6, count(mitPlatz($nb, $erster, 'sicher')), 'erster Tag: 6');
    gleich(9, count(mitPlatz($nb, $zweiter, 'sicher')), 'zweiter Tag: 9');
    gleich([], array_values(array_intersect(mitPlatz($nb, $erster, 'sicher'), mitPlatz($nb, $zweiter, 'sicher'))),
        'die Plätze des ersten Tages zählen vorläufig mit');
});

test('Texte: Fragen und Antworten, Hilfe und Hinweis beim Auslösen nennen die eingestellte Zahl', function (): void {
    spCgi(); // lädt enthaelt() und enthaeltNicht(); php-cgi selbst wird hier nicht gebraucht
    $nb = neueApp();
    beispielKinder($nb);
    $jetzt = zeit('2026-12-02 07:00');
    $ansicht = static function () use ($nb, $jetzt): Ansicht {
        return new Ansicht($nb, $jetzt, str_repeat('a', 64));
    };

    $eltern = $ansicht()->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    enthaelt('Bis zu 10 davon werden gleich beim Auslösen vergeben', $eltern, 'Vorgabe in den Fragen und Antworten');

    $nb->setzeSicherePlaetze('U3', 8);
    $nb->setzeSicherePlaetze('UE3', 8);
    $eltern = $ansicht()->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    enthaelt('Bis zu 8 davon werden gleich beim Auslösen vergeben, die übrigen sind freie Plätze.', $eltern, 'Fragen und Antworten');
    enthaelt('Gibt es an einem Tag 8 Plätze oder weniger, werden alle Plätze gleich beim Auslösen vergeben.', $eltern, 'Fragen und Antworten');
    enthaeltNicht('Bis zu 10 davon', $eltern, 'Fragen und Antworten');
    enthaeltNicht('an einem Tag 10 Plätze', $eltern, 'Fragen und Antworten');

    $hilfe = array_map(static function (array $eintrag): string {
        return implode(' ', $eintrag[1]);
    }, $ansicht()->hilfeTexte());
    enthaelt('Bis 8 Plätze sind alle Plätze sicher; darüber sind 8 sicher', $hilfe['bereich_neu'], 'Hilfe beim Auslösen');
    enthaeltNicht('10', $hilfe['bereich_neu'], 'Hilfe beim Auslösen');
    enthaelt('„Sichere Plätze“, zurzeit 8 für U3 und 8 für Ü3,', $hilfe['tag'], 'Hilfe der Karte „Tag“');
    enthaelt('ab dem nächsten Auslösen', $hilfe['tag'], 'Hilfe der Karte „Tag“: ab wann');

    // Verschiedene Zahlen je Bereich: die Texte nennen beide.
    $nb->setzeSicherePlaetze('U3', 6);
    $eltern = $ansicht()->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    enthaelt('Gleich beim Auslösen vergeben werden davon bis zu 6 für U3 und bis zu 8 für Ü3, die übrigen sind freie Plätze.', $eltern, 'Fragen und Antworten je Bereich');
    $hilfe = array_map(static function (array $eintrag): string {
        return implode(' ', $eintrag[1]);
    }, $ansicht()->hilfeTexte());
    enthaelt('Sicher sind höchstens 6 für U3 und 8 für Ü3, der Rest sind freie Notplätze.', $hilfe['bereich_neu'], 'Hilfe beim Auslösen je Bereich');
    enthaelt('„Sichere Plätze“, zurzeit 6 für U3 und 8 für Ü3,', $hilfe['tag'], 'Hilfe der Karte „Tag“ je Bereich');
    $seite = $ansicht()->adminTag('2026-12-02', '2026-12-02', null);
    enthaelt('Bis 6 Plätze sind alle Plätze sichere Plätze; darüber sind 6 sicher und der Rest Notplätze.', $seite, 'Hinweis beim Auslösen U3');
    enthaelt('Bis 8 Plätze sind alle Plätze sichere Plätze; darüber sind 8 sicher und der Rest Notplätze.', $seite, 'Hinweis beim Auslösen Ü3');

    // 0: keine sicheren Plätze.
    $nb->setzeSicherePlaetze('U3', 0);
    $seite = $ansicht()->adminTag('2026-12-02', '2026-12-02', null);
    enthaelt('Zurzeit gibt es keine sicheren Plätze: alle Plätze sind Notplätze.', $seite, 'Hinweis beim Auslösen bei 0');
    $eltern = $ansicht()->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    enthaelt('Gleich beim Auslösen vergeben werden davon keine für U3 und bis zu 8 für Ü3', $eltern, 'Fragen und Antworten bei 0');
    $nb->setzeSicherePlaetze('U3', 8);

    // Rot für Ü3: die Fragen und Antworten nennen die Zahl weiter, dazu die Plätze des Tages.
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 12, $jetzt);
    gleich(8, count(mitPlatz($nb, $tag, 'sicher')));
    $eltern = $ansicht()->eltern('/', '2026-12-02', '2026-12-02', [], [], null);
    enthaelt('Bis zu 8 davon werden gleich beim Auslösen vergeben', $eltern, 'Fragen und Antworten bei Rot');

    // Hinweis beim Auslösen: U3 ist noch nicht ausgelöst.
    $seite = $ansicht()->adminTag('2026-12-02', '2026-12-02', null);
    enthaelt('Bis 8 Plätze sind alle Plätze sichere Plätze; darüber sind 8 sicher und der Rest Notplätze.', $seite, 'Hinweis beim Auslösen');
    enthaeltNicht('Bis 10 Plätze', $seite, 'Hinweis beim Auslösen');
    enthaeltNicht('darüber sind 10 sicher', $seite, 'Hinweis beim Auslösen');
});

test('Einstellungen: das Feld steht auf der Karte „Tag“ und ist mit der eingestellten Zahl vorbelegt', function (): void {
    spCgi(); // lädt enthaelt() und enthaeltNicht(); php-cgi selbst wird hier nicht gebraucht
    $nb = neueApp();
    $ansicht = static function () use ($nb): Ansicht {
        return new Ansicht($nb, zeit('2026-12-02 07:00'), str_repeat('a', 64));
    };
    $karte = spKarte($ansicht()->adminEinstellungen('http://notbetreuung.test/', null), 'Tag');
    enthaelt('Sichere Plätze U3 <input type="number" name="sichere_U3" min="0" max="99" value="10" required>', $karte, 'Vorgabe U3');
    enthaelt('Sichere Plätze Ü3 <input type="number" name="sichere_UE3" min="0" max="99" value="10" required>', $karte, 'Vorgabe Ü3');
    enthaeltNicht('name="sichere_plaetze"', $karte, 'kein gemeinsames Feld mehr');
    enthaelt('name="aktion" value="einstellungen"', $karte, 'im Formular der üblichen Plätze');
    enthaelt('name="plaetze_U3"', $karte, 'neben den üblichen Plätzen');
    $nb->setzeSicherePlaetze('U3', 6);
    $nb->setzeSicherePlaetze('UE3', 0);
    $karte = spKarte($ansicht()->adminEinstellungen('http://notbetreuung.test/', null), 'Tag');
    enthaelt('name="sichere_U3" min="0" max="99" value="6"', $karte, 'eingestellter Wert U3');
    enthaelt('name="sichere_UE3" min="0" max="99" value="0"', $karte, 'eingestellter Wert Ü3');
});

test('Seiten: die Leitung speichert die Zahl je Bereich, 0 geht, 100 und Buchstaben werden abgelehnt, ein neuer Tag rechnet damit', function (): void {
    $cgi = spCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    gleich(10, $app->nb()->sicherePlaetze('UE3'), 'ohne Einstellung 10');
    $felder = ['aktion' => 'einstellungen', 'seite' => 'einstellungen', 'schliesszeit' => '18:00', 'plaetze_U3' => '12', 'plaetze_UE3' => '15'];

    $seite = $app->schicken('l', '/admin?seite=einstellungen', $felder + ['sichere_U3' => '0', 'sichere_UE3' => '8']);
    enthaelt('Die neue Zahl der sicheren Plätze gilt ab dem nächsten Auslösen', $seite['text'], 'Satz nach dem Speichern');
    gleich(0, $app->nb()->sicherePlaetze('U3'), 'gespeichert U3');
    gleich(8, $app->nb()->sicherePlaetze('UE3'), 'gespeichert Ü3');
    enthaelt('name="sichere_UE3" min="0" max="99" value="8"', spKarte($seite['text'], 'Tag'), 'Feld zeigt die neue Zahl');

    foreach (['100', '-1', 'acht', '1.5'] as $falsch) {
        $seite = $app->schicken('l', '/admin?seite=einstellungen', $felder + ['sichere_U3' => '5', 'sichere_UE3' => $falsch]);
        enthaelt('Gib bei den sicheren Plätzen für Ü3 bitte eine Zahl zwischen 0 und 99 an.', $seite['text'], 'abgelehnt: ' . $falsch);
        gleich(8, $app->nb()->sicherePlaetze('UE3'), 'die alte Zahl bleibt nach ' . $falsch);
        gleich(0, $app->nb()->sicherePlaetze('U3'), 'auch U3 bleibt, wenn Ü3 abgelehnt ist: ' . $falsch);
    }

    // Unverändert gespeichert: kein Satz über die sicheren Plätze.
    $seite = $app->schicken('l', '/admin?seite=einstellungen', $felder + ['sichere_U3' => '0', 'sichere_UE3' => '8']);
    enthaelt('Die Einstellungen sind gespeichert.', $seite['text']);
    enthaeltNicht('Die neue Zahl der sicheren Plätze', $seite['text'], 'Zahl nicht geändert');

    // Ohne Formular-Schutz oder ohne Anmeldung wird nichts gespeichert.
    $app->anfrage('l', 'POST', '/admin', $felder + ['sichere_U3' => '3', 'sichere_UE3' => '3']);
    $app->schicken('fremd', '/admin', $felder + ['sichere_U3' => '3', 'sichere_UE3' => '3']);
    gleich(0, $app->nb()->sicherePlaetze('U3'), 'ohne Schutz oder Anmeldung: U3 bleibt');
    gleich(8, $app->nb()->sicherePlaetze('UE3'), 'ohne Schutz oder Anmeldung: Ü3 bleibt');

    $seite = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    enthaelt('ist ausgelöst', $seite['text']);
    enthaelt('Zurzeit gibt es keine sicheren Plätze: alle Plätze sind Notplätze.', $seite['text'], 'Hinweis bei U3 (0), noch nicht ausgelöst');
    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    gleich(8, count(mitPlatz($nb, $tagId, 'sicher')), '8 sichere Plätze');
    gleich(3, $nb->frei($nb->tagNachId($tagId)), '3 Notplätze');

    $eltern = $app->anfrage('e', 'GET', '/');
    enthaelt('Gleich beim Auslösen vergeben werden davon keine für U3 und bis zu 8 für Ü3', $eltern['text'], 'Eltern-Seite');
});
