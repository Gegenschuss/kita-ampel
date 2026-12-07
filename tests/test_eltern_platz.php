<?php
// Eltern-Seite ohne „sicherer Platz“ und „Notplatz“.
//
// - Eltern sehen bei jedem Kind mit Platz nur „hat einen Platz“, unter „Mein Kind“ und in der Liste.
// - Knopf „Freien Platz nehmen“, „1 Platz ist frei.“ / „2 Plätze sind frei.“, „Gerade ist kein Platz frei.“
// - Fragen und Antworten ohne beide Wörter, bei jeder Art der Vergabe, mit und ohne versteckte Namen,
//   auch bei Grün und je Bereich verschieden.
// - Rückfrage und Meldungen nach „Platz abgeben“ und „Freien Platz nehmen“ ebenso.
// - Die Leitung sieht weiter „sicherer Platz“ und „Notplatz“.
//
// Nur erfundene Namen.

declare(strict_types=1);

/** Der sichtbare Text einer Seite: ohne Tags, Entities aufgelöst. */
function elpText(string $html): string
{
    $html = (string) preg_replace('~<(script|style)\b.*?</\1>~is', ' ', $html);
    $text = html_entity_decode(strip_tags((string) preg_replace('~<~', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/** Auf der Eltern-Seite: weder „Notplatz“ / „Notplätze“ noch „sicher“ als Wort für einen Platz. */
function elpOhneWoerter(string $html, string $was): void
{
    $text = elpText($html);
    if (preg_match('/notpl\w*/iu', $text, $m) === 1) {
        throw new Fehlschlag($was . ': „' . $m[0] . '“ steht auf der Eltern-Seite');
    }
    if (preg_match('/\bsicher\w*/iu', $text, $m) === 1) {
        throw new Fehlschlag($was . ': „' . $m[0] . '“ steht auf der Eltern-Seite');
    }
}

function elpHat(string $nadel, string $text, string $was): void
{
    wahr(strpos($text, $nadel) !== false, $was . ': erwartet ' . zeige($nadel));
}

function elpNicht(string $nadel, string $text, string $was): void
{
    wahr(strpos($text, $nadel) === false, $was . ': ' . zeige($nadel) . ' darf nicht vorkommen');
}

/** Wie oft „hat einen Platz“ unter „Mein Kind“ steht. */
function elpMeinKind(string $html): int
{
    $mein = substr($html, (int) strpos($html, '<h2>Mein Kind</h2>'));
    return substr_count(substr($mein, 0, (int) strpos($mein, '</section>')), '<span class="marke sicher">hat einen Platz</span>');
}

/**
 * U3 (Eulen, Igel: 12 Kinder) mit 8 Plätzen, davon höchstens 6 sicher, also 2 frei;
 * Ü3 (Füchse: 6 Kinder) mit 4 Plätzen, alle sicher, keiner frei. Ausgelöst am 02.12.2026 um 07:00.
 * $artUe3 anders als $art: die Fragen und Antworten nennen jeden Bereich für sich.
 *
 * @return array{0:Notbetreuung,1:int,2:int}
 */
function elpTag(string $art, bool $versteckt, ?string $artUe3 = null): array
{
    $nb = neueApp();
    beispielKinder($nb, 6, 6, 6);
    $nb->setzeSicherePlaetze('U3', 6);
    $nb->setzeSicherePlaetze('UE3', 4);
    $nb->setzeZufall(losQuelle(5));
    $nb->setzeNamenVerstecken($versteckt);
    $nb->setzeVergabe($art, 60);
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 8, zeit('2026-12-02 07:00'));
    $nb->setzeVergabe($artUe3 ?? $art, 60);
    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 4, zeit('2026-12-02 07:00'));
    return [$nb, $u3, $ue3];
}

function elpEltern(Notbetreuung $nb, string $zeit, array $auswahl, string $datum = '2026-12-02'): string
{
    return (new Ansicht($nb, zeit($zeit), str_repeat('a', 64)))->eltern('/', $datum, substr($zeit, 0, 10), [$datum], $auswahl, null);
}

foreach ([false, true] as $elpVersteckt) {
    $elpWie = $elpVersteckt ? 'versteckte Namen' : 'mit Namen';

    test('Sofort, ' . $elpWie . ': „hat einen Platz“, „Freien Platz nehmen“, „Plätze sind frei“, kein Notplatz und kein sicherer Platz', function () use ($elpVersteckt): void {
        [$nb, $u3, $ue3] = elpTag('sofort', $elpVersteckt);
        $sicher = mitPlatz($nb, $u3, 'sicher');
        $ohne = mitPlatz($nb, $u3, 'ohne');
        $ohneUe3 = mitPlatz($nb, $ue3, 'ohne');
        $jetzt = zeit('2026-12-02 07:30');
        $nb->schritt($u3, $ohne[0], 'notplatz', 'eltern', $jetzt);
        gleich([$ohne[0]], mitPlatz($nb, $u3, 'not'), 'Ein Kind hat einen Notplatz');
        $auswahl = [$sicher[0], $ohne[0], $ohne[1], $ohneUe3[0]];

        $html = elpEltern($nb, '2026-12-02 07:31', $auswahl);
        elpOhneWoerter($html, 'Sofort');
        $text = elpText($html);
        gleich(2, elpMeinKind($html), 'Sicherer Platz und Notplatz heißen gleich und sehen gleich aus');
        elpNicht('class="marke not"', $html, 'Keine gelbe Marke für den Notplatz');
        elpHat('>Freien Platz nehmen</button>', $html, 'Knopf');
        elpHat('1 Platz ist frei. Wer zuerst kommt, bekommt ihn.', $text, 'Freie Plätze U3');
        elpHat('Gerade ist kein Platz frei. Wird einer abgegeben, erscheint hier der Knopf.', $text, 'Ü3 ist voll');
        elpHat('Wer bekommt zuerst einen Platz?', $text, 'Frage');
        elpHat('Wie bekommt mein Kind einen freien Platz?', $text, 'Frage');
        elpHat('bis zu 6 für U3 und bis zu 4 für Ü3', $text, 'Zahl je Bereich');
        if (!$elpVersteckt) {
            $liste = substr($html, (int) strpos($html, '<div class="listen">'));
            gleich(count(mitPlatz($nb, $u3)) + count(mitPlatz($nb, $ue3)), substr_count($liste, '<span class="marke sicher">hat einen Platz</span>'), 'Liste: alle Kinder mit Platz, sicher und Notplatz gleich');
        }

        // Zwei Plätze frei: Mehrzahl
        $nb->schritt($u3, $sicher[1], 'abgabe', 'eltern', zeit('2026-12-02 07:32'));
        $html = elpEltern($nb, '2026-12-02 07:33', $auswahl);
        elpOhneWoerter($html, 'Zwei frei');
        elpHat('2 Plätze sind frei.', elpText($html), 'Mehrzahl');
    });

    foreach (['losen', 'reihe'] as $elpArt) {
        test(ucfirst($elpArt) . ', ' . $elpWie . ': beim Anmelden und nach der Vergabe kein Notplatz und kein sicherer Platz', function () use ($elpVersteckt, $elpArt): void {
            [$nb, $u3, $ue3] = elpTag($elpArt, $elpVersteckt);
            $sicher = mitPlatz($nb, $u3, 'sicher');
            $ohne = mitPlatz($nb, $u3, 'ohne');
            $nb->anmelden($u3, $ohne[0], zeit('2026-12-02 07:10'));
            $auswahl = [$sicher[0], $ohne[0], $ohne[1]];

            $html = elpEltern($nb, '2026-12-02 07:15', $auswahl);
            elpOhneWoerter($html, 'Anmelden läuft');
            elpHat('hat einen Platz', elpText($html), 'Anmelden läuft');
            elpHat('Was passiert nach der Vergabe?', elpText($html), 'Frage nur bei Losen und Der Reihe nach');

            $nb->jetztVergeben($u3, zeit('2026-12-02 08:01'));
            $nb->jetztVergeben($ue3, zeit('2026-12-02 08:01'));
            gleich([$ohne[0]], mitPlatz($nb, $u3, 'not'), 'Das angemeldete Kind hat den freien Platz');
            $html = elpEltern($nb, '2026-12-02 08:05', $auswahl);
            elpOhneWoerter($html, 'Nach der Vergabe');
            $text = elpText($html);
            elpHat('einen freien Platz bekommen', $text, 'Nach der Vergabe');
            elpHat('1 Platz ist frei.', $text, 'Übriger Platz');
            gleich(2, elpMeinKind($html), 'Beide Kinder mit Platz: „hat einen Platz“');
            elpNicht('class="marke not"', $html, 'Keine gelbe Marke für den Notplatz');
        });
    }
}

test('Fragen und Antworten: je Bereich andere Art, bei Grün, nirgends Notplatz oder sicherer Platz', function (): void {
    foreach ([false, true] as $versteckt) {
        [$nb, $u3] = elpTag('reihe', $versteckt, 'sofort');
        $html = elpEltern($nb, '2026-12-02 07:05', mitPlatz($nb, $u3, 'sicher'));
        elpOhneWoerter($html, 'Je Bereich');
        $text = elpText($html);
        elpHat('U3: Nach dem Auslösen nimmt ihn niemand sofort.', $text, 'U3 für sich');
        elpHat('Ü3: Wer zuerst kommt, bekommt ihn', $text, 'Ü3 für sich');
        elpHat('derselbe Zähler wie beim Auslösen', $text, 'Der Reihe nach');

        // Grün: ein anderer Tag ohne Notbetreuung, die eingestellte Art
        foreach (['sofort', 'losen', 'reihe'] as $art) {
            $nb->setzeVergabe($art, 60);
            $gruen = elpEltern($nb, '2026-12-05 07:05', [], '2026-12-05');
            elpOhneWoerter($gruen, 'Grün, ' . $art);
            elpHat('bis zu 6 für U3 und bis zu 4 für Ü3', elpText($gruen), 'Zahlen aus der Einstellung');
        }
    }
    // Gleiche Zahl in beiden Bereichen, und keine: eigene Sätze
    $nb = neueApp();
    $nb->setzeSicherePlaetze('U3', 5);
    $nb->setzeSicherePlaetze('UE3', 5);
    $text = elpText(elpEltern($nb, '2026-12-05 07:05', [], '2026-12-05'));
    elpHat('Bis zu 5 davon werden gleich beim Auslösen vergeben, die übrigen sind freie Plätze.', $text, 'Eine Zahl');
    elpOhneWoerter($text, 'Eine Zahl');
    $nb->setzeSicherePlaetze('U3', 0);
    $nb->setzeSicherePlaetze('UE3', 0);
    $text = elpText(elpEltern($nb, '2026-12-05 07:05', [], '2026-12-05'));
    elpHat('Zurzeit wird beim Auslösen kein Platz gleich vergeben: alle Plätze sind freie Plätze.', $text, 'Keine');
    elpOhneWoerter($text, 'Keine');
});

test('Die Leitung sieht weiter „sicherer Platz“ und „Notplatz“', function (): void {
    [$nb, $u3] = elpTag('sofort', false);
    $ohne = mitPlatz($nb, $u3, 'ohne');
    $nb->schritt($u3, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 07:30'));
    $html = (new Ansicht($nb, zeit('2026-12-02 07:31'), str_repeat('a', 64)))->adminTag('2026-12-02', '2026-12-02', null);
    elpHat('<span class="marke sicher">sicherer Platz</span>', $html, 'Marke sicherer Platz');
    elpHat('<span class="marke not">Notplatz</span>', $html, 'Marke Notplatz');
    elpNicht('hat einen Platz', $html, 'Die Eltern-Marke steht nicht bei der Leitung');
});

test('Seiten: Rückfrage, „Ja, Platz abgeben“ und „Freien Platz nehmen“ ohne Notplatz und sicheren Platz; die Leitung behält beides', function (): void {
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    $cgi = seitenCgi();
    if ($cgi === null) {
        echo "        (übersprungen: php-cgi fehlt)\n";
        return;
    }
    foreach ([false, true] as $versteckt) {
        $was = $versteckt ? 'versteckte Namen' : 'mit Namen';
        $app = new SeitenApp($cgi);
        $datum = seitenDatum();
        $app->anmelden('l');
        $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
        $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '10']);
        if ($versteckt) {
            $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'namen_verstecken', 'seite' => 'einstellungen', 'an' => '1']);
        }
        $nb = $app->nb();
        $tagId = (int) $nb->tag($datum, 'UE3')['id'];
        $sicher = mitPlatz($nb, $tagId, 'sicher');
        $ohne = mitPlatz($nb, $tagId, 'ohne');
        $link = '/?tag=' . $datum;
        if ($versteckt) {
            foreach (['e' => $sicher[0], 'f' => $ohne[0]] as $geraet => $id) {
                $kind = $nb->kind($id);
                $app->schicken($geraet, $link, ['aktion' => 'finden', 'datum' => $datum, 'vorname' => (string) $kind['vorname'], 'gruppe_id' => (string) $kind['gruppe_id']]);
            }
        } else {
            $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
            $app->schicken('f', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $ohne[0]]]);
        }
        $seite = $app->anfrage('e', 'GET', $link)['text'];
        elpOhneWoerter($seite, $was . ', vorher');
        elpHat('hat einen Platz', elpText($seite), $was . ', vorher');

        // Erster Klick: die Rückfrage
        $felder = ['aktion' => 'abgabe', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]];
        $frage = $app->anfrage('e', 'POST', '/', $felder + ['schutz' => $app->schutz('e', $link)]);
        gleich(200, $frage['status'], $was . ': Rückfrage');
        elpOhneWoerter($frage['text'], $was . ', Rückfrage');
        // „Ja, Platz abgeben“
        $seite = $app->schicken('e', $link, $felder + ['bestaetigung' => Ansicht::ELTERN_BESTAETIGUNG])['text'];
        gleich('abgegeben', in_array($sicher[0], mitPlatz($app->nb(), $tagId, 'abgegeben'), true) ? 'abgegeben' : '', $was . ': abgegeben');
        elpHat('Der Platz ist abgegeben.', elpText($seite), $was);
        elpOhneWoerter($seite, $was . ', nach „Ja, Platz abgeben“');

        // Ein anderes Gerät nimmt den freien Platz
        $seite = $app->anfrage('f', 'GET', $link)['text'];
        elpHat('>Freien Platz nehmen</button>', $seite, $was);
        $seite = $app->schicken('f', $link, ['aktion' => 'notplatz', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $ohne[0]])['text'];
        gleich([$ohne[0]], mitPlatz($app->nb(), $tagId, 'not'), $was . ': Platz genommen');
        elpHat('Der Platz ist belegt.', elpText($seite), $was);
        elpOhneWoerter($seite, $was . ', nach „Freien Platz nehmen“');

        // Die Leitung: unverändert mit beiden Wörtern
        $leitung = $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum)['text'];
        elpHat('<span class="marke sicher">sicherer Platz</span>', $leitung, $was . ': Leitung');
        elpHat('<span class="marke not">Notplatz</span>', $leitung, $was . ': Leitung');
    }
});
