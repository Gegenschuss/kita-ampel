<?php
// Anrede: In der App wird nur geduzt.
//
// 1. Kein Text der App spricht förmlich an: weder auf den Seiten (Eltern bei
//    Grün, Gelb, Rot; Leitung; Anmeldung; Fehlerseite) noch in einer Meldung
//    im Code. Geprüft wird jedes großgeschriebene „Sie“, „Ihr“, „Ihnen“ …
//    als ganzes Wort. Ein Satz, der mit „Sie“ die Kinder meint, gilt auch als
//    Fehler: er wird so umformuliert, dass die Prüfung einfach bleibt.
// 2. Die Eltern-Seite duzt: die Ampel bei Grün, Gelb und Rot und die Antworten
//    in „Fragen und Antworten“.
//
// Die Seiten laufen wie in test_seiten.php durch php-cgi (SeitenApp von dort).

declare(strict_types=1);

const ANREDE_FOERMLICH = '/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u';
const ANREDE_DU = '/\b(du|dein|deine|deinem|deinen|deiner|deines|dir|dich)\b/iu';

/** Die Hilfen der Seitentests; bei „php tests/run.php anrede“ ist test_seiten.php noch nicht geladen. */
function anredeCgi(): ?string
{
    if (!class_exists('SeitenApp', false)) {
        // Lädt nur Klasse und Hilfen; die Tests darin laufen in diesem Lauf nicht mit.
        require_once __DIR__ . '/test_seiten.php';
    }
    return seitenCgi();
}

/** Der sichtbare Text einer Seite samt Attributen (title, placeholder, aria-label). */
function anredeText(string $html): string
{
    return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function anredeNichtFoermlich(string $html, string $was): void
{
    if (preg_match(ANREDE_FOERMLICH, anredeText($html), $m, PREG_OFFSET_CAPTURE) === 1) {
        $text = anredeText($html);
        $stelle = (int) $m[0][1];
        $umfeld = strip_tags(substr($text, max(0, $stelle - 80), 160));
        throw new Fehlschlag($was . ': förmliche Anrede „' . $m[0][0] . '“ in: …' . trim((string) preg_replace('/\s+/', ' ', $umfeld)) . '…');
    }
}

function anredeDuzt(string $html, string $was): void
{
    $text = strip_tags(anredeText($html));
    if (preg_match(ANREDE_DU, $text) !== 1) {
        throw new Fehlschlag($was . ': kein „du“, „dein“, „dir“ gefunden in: ' . substr(trim((string) preg_replace('/\s+/', ' ', $text)), 0, 300));
    }
}

/** Ein Stück der Seite von $anfang bis $ende (ohne $ende). */
function anredeStueck(string $html, string $anfang, string $ende, string $was): string
{
    $a = strpos($html, $anfang);
    if ($a === false) {
        throw new Fehlschlag($was . ': ' . zeige($anfang) . ' fehlt auf der Seite');
    }
    $b = strpos($html, $ende, $a + strlen($anfang));
    return substr($html, $a, $b === false ? null : $b - $a);
}

/** Eltern-Seite: die Ampel und die Antworten in „Fragen und Antworten“ duzen, nirgends eine förmliche Anrede. */
function anredeElternSeite(string $html, string $farbe): void
{
    anredeNichtFoermlich($html, 'Eltern-Seite bei ' . $farbe);
    anredeDuzt(anredeStueck($html, 'class="ampeltext"', '</section>', 'Ampel bei ' . $farbe), 'Ampel bei ' . $farbe);
    $faq = anredeStueck($html, '<section class="karte faq">', '</section>', 'Fragen und Antworten');
    preg_match_all('/<p>(.*?)<\/p>/s', $faq, $antworten);
    anredeDuzt(implode(' ', $antworten[1]), 'Antworten in „Fragen und Antworten“ bei ' . $farbe);
}

test('Kein Text im Code spricht förmlich an (Ansicht, Web, Notbetreuung, kalender.js)', function (): void {
    $wurzel = dirname(__DIR__);
    $funde = [];
    foreach (['src/Ansicht.php', 'src/AnsichtEltern.php', 'src/AnsichtAdmin.php', 'src/AnsichtTechnik.php', 'src/Web.php', 'src/Notbetreuung.php', 'src/NotbetreuungAbholzeit.php', 'src/NotbetreuungAusloesen.php', 'src/NotbetreuungTauschen.php', 'src/NotbetreuungElternLink.php', 'src/NotbetreuungBenachrichtigung.php'] as $datei) {
        // Nur Zeichenketten, keine Kommentare.
        foreach (token_get_all((string) file_get_contents($wurzel . '/' . $datei)) as $stueck) {
            if (is_array($stueck) && in_array($stueck[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)
                && preg_match(ANREDE_FOERMLICH, $stueck[1], $m) === 1) {
                $funde[] = $datei . ':' . $stueck[2] . ' „' . $m[0] . '“';
            }
        }
    }
    $js = (string) file_get_contents($wurzel . '/public/kalender.js');
    preg_match_all('/\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"/', $js, $texte, PREG_OFFSET_CAPTURE);
    foreach ($texte[0] as $text) {
        if (preg_match(ANREDE_FOERMLICH, $text[0], $m) === 1) {
            $funde[] = 'public/kalender.js:' . (substr_count(substr($js, 0, (int) $text[1]), "\n") + 1) . ' „' . $m[0] . '“';
        }
    }
    gleich([], $funde, 'Förmliche Anrede in Texten');
});

test('Eltern-Seite bei Grün, Gelb und Rot duzt, auch mit Passwort, Auswahl und Meldungen', function (): void {
    $cgi = anredeCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $heute = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
    $datum = seitenDatum();
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);

    // Grün
    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('Ampel auf Grün', $seite['text']);
    anredeElternSeite($seite['text'], 'Grün');

    // Gelb (heute, mit Hinweis)
    $app->schicken('l', '/admin?seite=tag&datum=' . $heute, ['aktion' => 'gelb', 'seite' => 'tag', 'datum' => $heute, 'an' => '1', 'hinweis' => 'Zwei krank']);
    $seite = $app->anfrage('e', 'GET', '/');
    enthaelt('Ampel auf Gelb', $seite['text']);
    anredeElternSeite($seite['text'], 'Gelb');

    // Rot, erst ohne Auswahl, dann eine Änderung ohne Auswahl (Meldung), dann mit Auswahl
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11']);
    $link = '/?tag=' . $datum;
    $seite = $app->anfrage('e', 'GET', $link);
    enthaelt('Ampel auf Rot', $seite['text']);
    anredeElternSeite($seite['text'], 'Rot ohne Auswahl');
    anredeDuzt(anredeStueck($seite['text'], '<h2>Mein Kind</h2>', '</section>', 'Mein Kind'), 'Mein Kind ohne Auswahl');

    $nb = $app->nb();
    $tagId = (int) $nb->tag($datum, 'UE3')['id'];
    $sicher = mitPlatz($nb, $tagId, 'sicher');
    $seite = $app->schicken('e', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    $meldung = anredeStueck($seite['text'], '<p class="meldung', '</p>', 'Meldung ohne Auswahl');
    anredeNichtFoermlich($meldung, 'Meldung ohne Auswahl');
    anredeDuzt($meldung, 'Meldung ohne Auswahl');

    $seite = $app->schicken('e', $link, ['aktion' => 'wahl', 'datum' => $datum, 'kinder' => [(string) $sicher[0]]]);
    enthaelt('<div class="kind">', $seite['text']);
    anredeElternSeite($seite['text'], 'Rot mit Auswahl');
    $seite = $app->schicken('e', $link, ['aktion' => 'abgabe', 'bestaetigung' => 'ja', 'datum' => $datum, 'tag_id' => (string) $tagId, 'kind_id' => (string) $sicher[0]]);
    anredeElternSeite($seite['text'], 'Rot nach der Abgabe');

    // Eltern-Passwort eingeschaltet: die Frage danach, dann ein falsches Passwort
    $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'eltern_passwort', 'seite' => 'einstellungen', 'an' => '1', 'passwort' => 'Igel-Eule-4']);
    $seite = $app->anfrage('p', 'GET', '/');
    enthaelt('name="passwort"', $seite['text'], 'Frage nach dem Eltern-Passwort');
    anredeNichtFoermlich($seite['text'], 'Seite mit dem Eltern-Passwort');
    anredeDuzt($seite['text'], 'Seite mit dem Eltern-Passwort');
    $seite = $app->schicken('p', '/', ['aktion' => 'passwort', 'passwort' => 'falsch']);
    anredeNichtFoermlich($seite['text'], 'Falsches Eltern-Passwort');

    // Eine Seite, die es nicht gibt
    $seite = $app->anfrage('e', 'GET', '/irgendwas');
    gleich(404, $seite['status']);
    anredeNichtFoermlich($seite['text'], 'Seite nicht gefunden');
});

test('Seiten der Leitung und die Anmeldung sprechen nie förmlich an', function (): void {
    $cgi = anredeCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();

    $seite = $app->anfrage('l', 'GET', '/admin');
    enthaelt('Anmelden', $seite['text']);
    anredeNichtFoermlich($seite['text'], 'Anmeldung');
    $seite = $app->schicken('l', '/admin', ['aktion' => 'login', 'passwort' => 'falsch-falsch-falsch']);
    anredeNichtFoermlich($seite['text'], 'Anmeldung mit falschem Passwort');

    $app->anmelden('l');
    $leer = [];
    foreach (['tag', 'kinder', 'kalender', 'einstellungen'] as $name) {
        $leer[$name] = $app->anfrage('l', 'GET', '/admin?seite=' . $name)['text'];
    }
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);
    $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'gelb', 'seite' => 'tag', 'datum' => $datum, 'an' => '1', 'hinweis' => '']);
    $seiten = $leer;
    foreach (['kinder', 'kalender', 'einstellungen'] as $name) {
        $seiten[$name . ' mit Kindern'] = $app->anfrage('l', 'GET', '/admin?seite=' . $name)['text'];
    }
    $seiten['Tag gelb'] = $app->anfrage('l', 'GET', '/admin?seite=tag&datum=' . $datum)['text'];
    $seiten['Tag ausgelöst'] = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '11'])['text'];
    $tagId = (int) $app->nb()->tag($datum, 'UE3')['id'];
    $seiten['Tag gesperrt'] = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'sperren', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId])['text'];
    $seiten['Tag wieder offen'] = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'oeffnen', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId])['text'];
    $seiten['Auslösen ohne Häkchen'] = $app->schicken('l', '/admin?seite=tag&datum=' . $datum, ['aktion' => 'tag_loeschen', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId])['text'];
    $seiten['Import ohne Bereich'] = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => "## Eulen\n- Ahorn\n"])['text'];

    enthaelt('Tag wieder öffnen', $seiten['Tag gesperrt']);
    foreach ($seiten as $name => $text) {
        enthaelt('class="reiter"', $text, 'Seite ' . $name);
        anredeNichtFoermlich($text, 'Seite ' . $name);
    }
    // Wo die Seite der Leitung jemanden anspricht, duzt sie.
    anredeDuzt($seiten['Tag gesperrt'], 'Tag gesperrt');
    anredeDuzt($seiten['Auslösen ohne Häkchen'], 'Meldung ohne Häkchen');
    anredeDuzt($seiten['kalender mit Kindern'], 'Kalender');
});
