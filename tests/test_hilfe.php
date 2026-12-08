<?php
// Hilfe auf den Seiten der Leitung: was sich ohne Browser prüfen lässt.
//
// - Jede Karte auf „Tag“, „Kinder“, „Abwesend“ und „Einstellungen“ hat ein „?“
//   mit einem Fenster; der Test nennt jede Karte ohne Hilfe beim Namen.
// - Das Fenster: ein Knopf (Tastatur), ein Popover des Browsers (Esc und ein
//   Tipp daneben schließen es), „Schließen“, beschriftet für Vorlese-Programme.
// - Oben auf jeder Seite der Leitung ein Satz, wofür sie da ist.
// - Die Texte: zwei bis fünf Sätze, duzen, keine Fachwörter; jeder Knopf, den ein
//   Text in „…“ nennt, steht auch auf der Karte; Zahlen kommen aus Einstellungen und Code.
// - Die Eltern-Seite und die Anmeldung bekommen kein „?“ und keinen Hilfe-Text.
// - app.css: das Fenster und das „?“ passen auch am Handy auf den Bildschirm.
//
// Nur erfundene Namen (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher
// oder in einem Wegwerf-Ordner.

declare(strict_types=1);

const HILFE_SEITEN = ['tag', 'kinder', 'kalender', 'einstellungen'];

function hilfeJetzt(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
}

/** Ein Tag in der Zukunft: bleibt offen, egal wann der Test läuft. */
function hilfeDatum(): string
{
    return hilfeJetzt()->modify('+2 days')->format('Y-m-d');
}

function hilfeAnsicht(Notbetreuung $nb): Ansicht
{
    return new Ansicht($nb, hilfeJetzt(), str_repeat('a', 64));
}

/**
 * Die vier Seiten der Leitung für eine App.
 *
 * @return array<string,string> Seite => HTML
 */
function hilfeSeitenVon(Notbetreuung $nb, string $vorsatz): array
{
    $heute = hilfeJetzt()->format('Y-m-d');
    // Je Seite eine eigene Ansicht, wie im Betrieb (eine Anfrage, eine Seite).
    return [
        $vorsatz . ' · tag' => hilfeAnsicht($nb)->adminTag(hilfeDatum(), $heute, null),
        $vorsatz . ' · kinder' => hilfeAnsicht($nb)->adminKinder(null),
        $vorsatz . ' · kalender' => hilfeAnsicht($nb)->adminKalender($heute, null),
        $vorsatz . ' · einstellungen' => hilfeAnsicht($nb)->adminEinstellungen('http://notbetreuung.test/', null),
    ];
}

/**
 * Eine App, auf der jede Karte und jeder Knopf zu sehen ist: U3 offen mit einem
 * freien Platz (Platz geben, Weitergeben), Ü3 gesperrt, ein Schritt im Verlauf,
 * Kommentare von Eltern und Leitung, eine Abwesenheit, ein ausgetragenes Kind.
 */
function hilfeVolleApp(): Notbetreuung
{
    $nb = neueApp();
    $ids = beispielKinder($nb, 6, 6, 14);
    $jetzt = hilfeJetzt();
    $datum = hilfeDatum();
    $nb->abwesenheitAnlegen($ids['igel'][5], $datum, $datum);
    $u3 = $nb->ausloesen($datum, 'U3', 10, $jetzt);
    $ue3 = $nb->ausloesen($datum, 'UE3', 12, $jetzt);
    $sicher = mitPlatz($nb, $u3, 'sicher');
    $nb->schritt($u3, $sicher[0], 'abgabe', 'eltern', $jetzt);
    $nb->sperren($ue3, $jetzt);
    $nb->kommentarAnlegen($datum, 'Eltern von E01', 'Danke!', $jetzt);
    $nb->kommentarAnlegen($datum, 'Leitung', 'Bis morgen.', $jetzt);
    $nb->kindAendern($ids['fuechse'][13], 'F14', '', (int) $nb->kind($ids['fuechse'][13])['gruppe_id'], false);
    // Ntfy eingetragen (nach dem Auslösen, und ohne zu senden): die Karte „Ntfy senden“ steht da.
    $nb->setzeNtfySender(static function (): void {
    });
    $nb->setzeNtfyServer('https://ntfy.example.org', 'beispiel-thema', '', false, $jetzt);
    // Mail an die Verteiler: Karte „Mail“ und die Knöpfe beim Link (gesendet wird nie).
    $nb->setzeMailSender(static function (): void {
    });
    $nb->setzeMailServer('smtp.example.org', '587', 'starttls', '', '', false, $jetzt);
    $nb->setzeMailLeitung('Kita Beispiel', 'leitung@example.org', 'eltern@example.org', 'team@example.org', Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, $jetzt);
    // Ein Team-Link: die Karte „Team-Link“ mit „Neuen Team-Link erzeugen“.
    $nb->teamLinkNeu($jetzt);
    return $nb;
}

/** @return array<string,string> alle Seiten der Leitung in mehreren Zuständen */
function hilfeAlleSeiten(): array
{
    $seiten = hilfeSeitenVon(hilfeVolleApp(), 'voll');
    $seiten += hilfeSeitenVon(neueApp(), 'leer');

    // „Losen“: U3 noch nicht ausgelöst, Ü3 ausgelöst, das Anmelden läuft; Eltern-Passwort an, Namen versteckt.
    $nb = neueApp();
    beispielKinder($nb, 3, 3, 14);
    $nb->setzeVergabe('losen', 60);
    $nb->ausloesen(hilfeDatum(), 'UE3', 12, hilfeJetzt());
    $nb->setzeElternPasswort(true, 'eulenigel');
    $nb->setzeNamenVerstecken(true);
    $seiten += hilfeSeitenVon($nb, 'losen');
    return $seiten;
}

function hilfeXpath(string $html): DOMXPath
{
    $doc = new DOMDocument();
    $alt = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($alt);
    return new DOMXPath($doc);
}

function hilfeKlasse(string $klasse): string
{
    return 'contains(concat(" ", normalize-space(@class), " "), " ' . $klasse . ' ")';
}

/** Name einer Karte für die Meldung: ihre Überschrift, ihr zugeklappter Teil oder ihr erster Knopf. */
function hilfeKartenName(DOMXPath $x, DOMElement $karte): string
{
    foreach (['.//h2', './/summary', './/button[not(' . hilfeKlasse('hilfe-knopf') . ')]'] as $weg) {
        foreach ($x->query($weg, $karte) as $knoten) {
            if ($x->query('ancestor::*[' . hilfeKlasse('hilfe') . ']', $knoten)->length === 0) {
                return trim((string) preg_replace('/\s+/u', ' ', $knoten->textContent));
            }
        }
    }
    return '(Karte ohne Überschrift)';
}

/** Der sichtbare Text einer Karte ohne die Hilfe-Fenster. */
function hilfeKartenText(DOMXPath $x, DOMElement $karte): string
{
    $kopie = $karte->cloneNode(true);
    $doc = new DOMDocument();
    $doc->appendChild($doc->importNode($kopie, true));
    $xk = new DOMXPath($doc);
    foreach (iterator_to_array($xk->query('//*[' . hilfeKlasse('hilfe') . ']')) as $fenster) {
        $fenster->parentNode->removeChild($fenster);
    }
    return (string) preg_replace('/\s+/u', ' ', $doc->textContent);
}

/** Die Sätze eines Textes. @return array<int,string> */
function hilfeSaetze(string $text): array
{
    // Ein Datum wie „1. August“ ist kein Satzende (Punkt nach einer Zahl, dann ein Monat).
    return array_values(array_filter(preg_split('/(?<=[.!?])(?<!\d\.)\s+/u', trim($text)) ?: [], static function (string $s): bool {
        return $s !== '';
    }));
}

test('Jede Karte auf Tag, Kinder, Abwesend und Einstellungen hat ein „?“ mit Erklärung', function (): void {
    $ohne = [];
    $karten = 0;
    foreach (hilfeAlleSeiten() as $seite => $html) {
        $x = hilfeXpath($html);
        foreach ($x->query('//section[' . hilfeKlasse('karte') . ']') as $karte) {
            $karten++;
            $hat = false;
            foreach ($x->query('.//button[' . hilfeKlasse('hilfe-knopf') . ']', $karte) as $knopf) {
                $ziel = $knopf->getAttribute('popovertarget');
                $fenster = $x->query('.//*[@id="' . $ziel . '"][' . hilfeKlasse('hilfe') . ']', $karte);
                if ($ziel !== '' && $fenster->length === 1 && trim($fenster->item(0)->textContent) !== '') {
                    $hat = true;
                }
            }
            if (!$hat) {
                $ohne[] = $seite . ': „' . hilfeKartenName($x, $karte) . '“';
            }
        }
    }
    wahr($karten >= 40, 'Es wurden Karten gefunden (' . $karten . ')');
    gleich([], $ohne, 'Karten ohne Hilfe');
});

test('Auch die Knöpfe bei den Kindern haben eine Erklärung, sobald ein Bereich ausgelöst ist', function (): void {
    $seiten = hilfeAlleSeiten();
    $x = hilfeXpath($seiten['voll · tag']);
    $bereiche = $x->query('//section[' . hilfeKlasse('bereich') . ']');
    gleich(2, $bereiche->length, 'U3 und Ü3');
    foreach ($bereiche as $karte) {
        gleich(1, $x->query('.//p[' . hilfeKlasse('hilfe-zeile') . ']/button[' . hilfeKlasse('hilfe-knopf') . ']', $karte)->length,
            'Eine Zeile „Knöpfe bei den Kindern“ mit „?“ in ' . hilfeKartenName($x, $karte));
    }
    // Noch nicht ausgelöst: keine Kinderliste, also auch keine Zeile dafür.
    gleich(0, substr_count($seiten['leer · tag'], 'hilfe-zeile'));
});

test('Das Fenster: mit der Tastatur zu öffnen, Esc, Tipp daneben und „Schließen“, beschriftet für Vorlese-Programme', function (): void {
    foreach (hilfeAlleSeiten() as $seite => $html) {
        $x = hilfeXpath($html);
        $ids = [];
        $knoepfe = $x->query('//*[' . hilfeKlasse('hilfe-knopf') . ']');
        wahr($knoepfe->length >= 1, $seite . ': es gibt „?“');
        foreach ($knoepfe as $knopf) {
            gleich('button', $knopf->nodeName, $seite . ': das „?“ ist ein Knopf (mit Tab erreichbar, Enter und Leertaste öffnen)');
            gleich('button', $knopf->getAttribute('type'), $seite . ': der Knopf schickt kein Formular ab');
            wahr(!$knopf->hasAttribute('tabindex'), $seite . ': kein tabindex, der Knopf bleibt in der Tab-Reihenfolge');
            gleich('?', trim($knopf->textContent), $seite . ': zu sehen ist ein „?“');
            $name = $knopf->getAttribute('aria-label');
            wahr(preg_match('/^Hilfe: \S/u', $name) === 1, $seite . ': Vorlese-Programme hören „Hilfe: …“, nicht nur „Fragezeichen“ (' . $name . ')');

            $id = $knopf->getAttribute('popovertarget');
            wahr($id !== '' && !isset($ids[$id]), $seite . ': jedes „?“ hat ein eigenes Fenster (' . $id . ')');
            $ids[$id] = true;
            $fenster = $x->query('//*[@id="' . $id . '"]');
            gleich(1, $fenster->length, $seite . ': die id ' . $id . ' gibt es genau einmal');
            $f = $fenster->item(0);
            wahr($f->hasAttribute('popover') && in_array($f->getAttribute('popover'), ['', 'auto'], true),
                $seite . ': ein Popover „auto“: Esc und ein Tipp daneben schließen es');
            gleich('dialog', $f->getAttribute('role'), $seite . ': das Fenster ist für Vorlese-Programme ein Dialog');
            $titelId = $f->getAttribute('aria-labelledby');
            $titel = $x->query('.//*[@id="' . $titelId . '"]', $f);
            wahr($titelId !== '' && $titel->length === 1 && trim($titel->item(0)->textContent) !== '', $seite . ': der Dialog hat einen Namen');
            gleich('Hilfe: ' . trim($titel->item(0)->textContent), $name, $seite . ': „?“ und Fenster heißen gleich');
            $zu = $x->query('.//button[@popovertarget="' . $id . '"][@popovertargetaction="hide"]', $f);
            gleich(1, $zu->length, $seite . ': im Fenster ein Knopf zum Schließen');
            gleich('Schließen', trim($zu->item(0)->textContent));
            gleich('button', $zu->item(0)->getAttribute('type'));
        }
        // Ohne JavaScript: Popover braucht kein Skript, die Seiten laden keines (außer dem Kalender
        // und auf „Tag“ dem kleinen Skript für „Kopieren“ beim Link für die Eltern, auf
        // „Einstellungen“ demselben beim Team-Link).
        $skripte = $x->query('//script');
        $erlaubt = ['kalender' => '/kalender.js', 'tag' => '/kopieren.js', 'einstellungen' => '/kopieren.js'];
        $name = substr($seite, (int) strrpos($seite, ' ') + 1);
        if (isset($erlaubt[$name])) {
            wahr($skripte->length <= 1, $seite . ': höchstens das eine Skript dieser Seite');
            foreach ($skripte as $skript) {
                gleich($erlaubt[$name], $skript->getAttribute('src'));
            }
        } else {
            gleich(0, $skripte->length, $seite . ': kein Skript');
        }
        wahr(stripos($html, ' onclick=') === false && stripos($html, 'javascript:') === false, $seite . ': kein Skript im HTML');
    }
});

test('Oben auf jeder Seite der Leitung steht ein Satz, wofür sie da ist', function (): void {
    $zweck = Ansicht::seitenZweck();
    gleich(HILFE_SEITEN, array_keys($zweck));
    foreach (hilfeAlleSeiten() as $seite => $html) {
        $name = substr($seite, (int) strrpos($seite, ' ') + 1);
        $x = hilfeXpath($html);
        $saetze = $x->query('//main/p[' . hilfeKlasse('seite-zweck') . ']');
        gleich(1, $saetze->length, $seite . ': ein Satz oben');
        gleich($zweck[$name], trim($saetze->item(0)->textContent), $seite);
        gleich(1, count(hilfeSaetze($zweck[$name])), $seite . ': genau ein Satz');
        // Er steht unter den Reitern und vor der ersten Karte.
        $stelle = strpos($html, 'class="seite-zweck"');
        wahr(strpos($html, '<nav class="reiter"') < $stelle && $stelle < strpos($html, '<section class="karte'), $seite . ': unter den Reitern, vor den Karten');
    }
});

test('Die Texte: zwei bis fünf Sätze, sie duzen, keine Fachwörter', function (): void {
    $texte = hilfeAnsicht(hilfeVolleApp())->hilfeTexte();
    wahr(count($texte) >= 19, 'Es gibt die Erklärungen (' . count($texte) . ')');
    $fachwoerter = '/\b(JavaScript|Cookie|Cookies|Server|Datenbank|Browser|Popover|Hash|Sitzung|Session|IP|SQL|Token|Env|URL|Admin-Bereich|Status|Button|Klick-Event)\b/u';
    $alle = '';
    foreach ($texte as $schluessel => [$titel, $saetze]) {
        wahr(trim($titel) !== '', $schluessel . ': hat eine Überschrift');
        $text = implode(' ', $saetze);
        $anzahl = count(hilfeSaetze($text));
        wahr($anzahl >= 2 && $anzahl <= 5, $schluessel . ': zwei bis fünf Sätze, nicht ' . $anzahl);
        wahr(preg_match('/\b(Sie|Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihres|Ihnen)\b/u', $titel . ' ' . $text, $m) !== 1,
            $schluessel . ': keine förmliche Anrede' . (isset($m[0]) ? ' („' . $m[0] . '“)' : ''));
        wahr(preg_match($fachwoerter, $titel . ' ' . $text, $m) !== 1, $schluessel . ': kein Fachwort' . (isset($m[0]) ? ' („' . $m[0] . '“)' : ''));
        wahr(nb_laenge($text) <= 600, $schluessel . ': kurz (höchstens 600 Zeichen)');
        $alle .= ' ' . $text;
    }
    foreach (Ansicht::seitenZweck() as $satz) {
        wahr(preg_match('/\bdu\b/u', $satz) === 1, 'Der Satz oben duzt: ' . $satz);
        $alle .= ' ' . $satz;
    }
    wahr(preg_match_all('/\b(du|dein|deine|deinen|deinem|dir|dich)\b/u', $alle) >= 10, 'Die Hilfe duzt');
});

test('Die Texte passen zur Seite: jeder Knopf, den ein Text in „…“ nennt, steht auf der Karte', function (): void {
    // Ausnahmen, die der Text selbst als Bedingung nennt: „Losen“ und „Der Reihe nach“ stehen im
    // Verlauf nur an Tagen mit dieser Art; „Weitergeben“ und „Platz geben“ nur, solange der Tag offen
    // ist und ein Kind ohne Platz da ist (die Karte Ü3 ist hier gesperrt).
    $kein = ['Verlauf' => ['Losen', 'Der Reihe nach'], 'Knöpfe bei den Kindern' => ['Weitergeben', 'Platz geben']];
    $seiten = hilfeAlleSeiten();
    $fehlt = [];
    $gesehen = 0;
    $wege = [
        'voll · tag' => '//section[' . hilfeKlasse('karte') . ']',
        'voll · kinder' => '//section[' . hilfeKlasse('karte') . ']',
        'voll · kalender' => '//section[' . hilfeKlasse('karte') . ']',
        'voll · einstellungen' => '//section[' . hilfeKlasse('karte') . ']',
        'losen · tag' => '//section[' . hilfeKlasse('bereich') . ']', // noch nicht ausgelöst und Anmelden läuft
    ];
    foreach ($wege as $seite => $weg) {
        $x = hilfeXpath($seiten[$seite]);
        foreach ($x->query($weg) as $karte) {
            $text = hilfeKartenText($x, $karte);
            foreach ($x->query('.//*[' . hilfeKlasse('hilfe') . ']', $karte) as $fenster) {
                $titel = trim($x->query('.//*[' . hilfeKlasse('hilfe-titel') . ']', $fenster)->item(0)->textContent);
                preg_match_all('/„([^“]+)“/u', $fenster->textContent, $m);
                foreach ($m[1] as $genannt) {
                    $genannt = trim((string) preg_replace('/\s*…$/u', '', $genannt));
                    $gesehen++;
                    if (strpos($text, $genannt) === false && !in_array($genannt, $kein[$titel] ?? [], true)) {
                        $fehlt[] = $seite . ', „' . $titel . '“: „' . $genannt . '“';
                    }
                }
            }
        }
    }
    wahr($gesehen >= 30, 'Die Texte nennen Knöpfe (' . $gesehen . ')');
    gleich([], $fehlt, 'Genannt, aber nicht auf der Karte');
});

test('Die Texte nennen nur, was gerade geht: offen „Tag sperren und zählen“, gesperrt „Tag wieder öffnen“', function (): void {
    $x = hilfeXpath(hilfeAlleSeiten()['voll · tag']);
    $bereiche = iterator_to_array($x->query('//section[' . hilfeKlasse('bereich') . ']'));
    $hilfe = static function (DOMElement $karte) use ($x): string {
        return $x->query('./*[' . hilfeKlasse('hilfe') . ']', $karte)->item(0)->textContent;
    };
    $u3 = $hilfe($bereiche[0]);
    $ue3 = $hilfe($bereiche[1]);
    wahr(strpos($u3, '„Tag sperren und zählen“') !== false && strpos($u3, '„Rot aufheben“') !== false, 'U3 ist offen');
    wahr(strpos($ue3, '„Tag wieder öffnen“') !== false, 'Ü3 ist gesperrt');
    wahr(strpos($ue3, 'Tag sperren und zählen') === false && strpos($ue3, 'Rot aufheben') === false, 'Ü3 nennt keine Knöpfe, die es nicht gibt');
    wahr(strpos($u3, 'U3') !== false && strpos($ue3, 'Ü3') !== false, 'Der Bereich steht im Text');
});

test('Zahlen und Regeln kommen aus den Einstellungen und dem Code', function (): void {
    $nb = neueApp();
    $nb->setzeSchliesszeit('17:30');
    $nb->setzeVorgabePlaetze('U3', 7);
    $nb->setzeVorgabePlaetze('UE3', 9);
    $nb->setzeVergabe('reihe', 45);
    $t = array_map(static function (array $eintrag): string {
        return implode(' ', $eintrag[1]);
    }, hilfeAnsicht($nb)->hilfeTexte());
    wahr(strpos($t['tag'], '17:30 Uhr') !== false, 'Schließzeit');
    wahr(strpos($t['bereich'], '17:30 Uhr') !== false && strpos($t['bereich_zu'], '17:30 Uhr') !== false, 'Schließzeit beim Bereich');
    wahr(strpos($t['tag'], '7 für U3 und 9 für Ü3') !== false, 'Übliche Plätze');
    wahr(strpos($t['vergabe'], '45 Minuten') !== false, 'Minuten des Anmeldens');
    wahr(strpos($t['bereich_neu'], 'melden sie ihr Kind') !== false, 'Bei „Der Reihe nach“ erklärt das Auslösen das Anmelden');
    wahr(strpos($t['bereich_neu'], 'Bis ' . NB_SICHERE_PLAETZE_VORGABE . ' Plätze') !== false, 'Zahl der sicheren Plätze');
    wahr(strpos($t['abwesend'], $nb->kalenderMonate() . ' Monate') !== false, 'Monate des Kalenders');
    $bremse = Notbetreuung::BREMSE_VERSUCHE . ' falschen Versuchen muss ein Gerät ' . Notbetreuung::BREMSE_MINUTEN . ' Minuten warten';
    wahr(strpos($t['eltern_passwort'], $bremse) !== false && strpos($t['namen'], $bremse) !== false, 'Bremse');
    wahr(strpos($t['eltern_passwort'], 'mindestens ' . Notbetreuung::ELTERN_PASSWORT_MIN . ' Zeichen') !== false, 'Eltern-Passwort');
    wahr(strpos($t['admin_passwort'], 'mindestens ' . Notbetreuung::ADMIN_PASSWORT_MIN . ' Zeichen') !== false, 'Admin-Passwort');
    // Die Gesamtbremse der Leitung: Zahlen aus den Konstanten (getestet in tests/test_gesamtbremse.php).
    wahr(strpos($t['admin_passwort'], $bremse . '; gibt es in dieser Zeit ' . Notbetreuung::GESAMT_VERSUCHE . ' falsche Versuche von allen Geräten zusammen') !== false, 'Gesamtbremse: Zahl');
    wahr(strpos($t['admin_passwort'], 'in den letzten ' . Notbetreuung::GERAETE_TAGE . ' Tagen niemand als Leitung angemeldet') !== false, 'Gesamtbremse: Frist der Geräte');
    wahr(strpos($t['technik_verlauf'], 'falsche Passwörter die Anmeldung gebremst') !== false, 'Gesamtbremse im Verlauf der Technik');
    wahr(strpos($t['abmelden'], Notbetreuung::SITZUNG_STUNDEN . ' Stunden') !== false, 'Anmeldung der Leitung');

    $nb->setzeVergabe('sofort', 1);
    $t = array_map(static function (array $eintrag): string {
        return implode(' ', $eintrag[1]);
    }, hilfeAnsicht($nb)->hilfeTexte());
    wahr(strpos($t['vergabe'], '1 Minute lang') !== false, 'Eine Minute, nicht „1 Minuten“');
    wahr(strpos($t['bereich_neu'], 'wer zuerst kommt') !== false, 'Bei „Sofort“: wer zuerst kommt');

    // Die Zahlen sind dieselben, mit denen die App rechnet.
    $zeit = 1_800_000_000;
    for ($i = 1; $i < Notbetreuung::BREMSE_VERSUCHE; $i++) {
        $nb->fehlversuch('eltern', '198.51.100.1', $zeit);
    }
    wahr(!$nb->gebremst('eltern', '198.51.100.1', $zeit), 'Einen Versuch vor der Grenze noch nicht gebremst');
    $nb->fehlversuch('eltern', '198.51.100.1', $zeit);
    wahr($nb->gebremst('eltern', '198.51.100.1', $zeit), 'An der Grenze gebremst');
    wahr($nb->gebremst('eltern', '198.51.100.1', $zeit + Notbetreuung::BREMSE_MINUTEN * 60 - 1), 'Kurz vor Ablauf noch gebremst');
    wahr(!$nb->gebremst('eltern', '198.51.100.1', $zeit + Notbetreuung::BREMSE_MINUTEN * 60), 'Danach nicht mehr');
    wirft(static function () use ($nb): void {
        $nb->setzeAdminPasswort(str_repeat('x', Notbetreuung::ADMIN_PASSWORT_MIN - 1));
    }, 'Admin-Passwort zu kurz');
    $nb->setzeAdminPasswort(substr('kaktus-lampe-wolke-tisch', 0, Notbetreuung::ADMIN_PASSWORT_MIN)); // genau so lang, nicht zu leicht
    wirft(static function () use ($nb): void {
        $nb->setzeElternPasswort(true, str_repeat('x', Notbetreuung::ELTERN_PASSWORT_MIN - 1));
    }, 'Eltern-Passwort zu kurz');
    $token = $nb->sitzungAnlegen($zeit);
    wahr($nb->sitzungGueltig($token, $zeit + Notbetreuung::SITZUNG_STUNDEN * 3600 - 1), 'Kurz vor Ablauf noch angemeldet');
    wahr(!$nb->sitzungGueltig($token, $zeit + Notbetreuung::SITZUNG_STUNDEN * 3600 + 1), 'Danach abgemeldet');

    // Der Kalender zeigt so viele Monate, wie der Text sagt.
    $voll = hilfeVolleApp();
    $heute = hilfeJetzt()->format('Y-m-d');
    $html = hilfeAnsicht($voll)->adminKalender($heute, null);
    $erste = substr($html, (int) strpos($html, '<tr data-kind='));
    $erste = substr($erste, 0, (int) strpos($erste, '</tr>'));
    gleich(count(nb_werktage($heute, $voll->kalenderMonate())), substr_count($erste, '<td data-d='), 'Spalten im Kalender');
});

test('Kalender „Abwesend“: die Hilfe nennt die gewählte Zahl der Monate, ein ungültiger Wert gilt als 3', function () {
    $nb = neueApp();
    $satz = static function (Notbetreuung $nb): string {
        return hilfeAnsicht($nb)->hilfeTexte()['abwesend'][1][0];
    };
    gleich(3, $nb->kalenderMonate(), 'ohne Wahl 3');
    enthaeltText('die Werktage der nächsten 3 Monate', $satz($nb));
    enthaeltText('„Monate voraus“', $satz($nb), 'wo man die Zahl ändert');
    $nb->setzeKalenderMonate('6');
    enthaeltText('die Werktage der nächsten 6 Monate', $satz($nb));
    $nb->setzeKalenderMonate('1');
    enthaeltText('die Werktage des nächsten Monats', $satz($nb), 'bei 1 kein „1 Monate“');
    wahr(strpos($satz($nb), '1 Monat') === false, 'bei 1 kein „1 Monat“');
    foreach (['0', '12', 'abc', '', '4'] as $wert) {
        wirft(static function () use ($nb, $wert): void {
            $nb->setzeKalenderMonate($wert);
        }, 'Wert ' . zeige($wert));
        gleich(1, $nb->kalenderMonate(), 'Wert ' . zeige($wert) . ' ändert nichts');
    }
    // Ein Wert, der doch in der Datenbank steht (von Hand), gilt als Vorgabe.
    $nb->setze('kalender_monate', '12');
    gleich(Notbetreuung::KALENDER_MONATE_VORGABE, $nb->kalenderMonate());
});

function enthaeltText(string $nadel, string $text, string $was = ''): void
{
    wahr(strpos($text, $nadel) !== false, ($was !== '' ? $was . ': ' : '') . zeige($nadel) . ' in ' . zeige($text));
}

/** Teile der Hilfe, die auf keiner anderen Seite stehen dürfen. @return array<int,string> */
function hilfeSpuren(): array
{
    $spuren = ['hilfe-knopf', 'popover', 'class="hilfe', 'seite-zweck', 'aria-label="Hilfe'];
    // Ganze Erklärungen: einzelne Sätze dürfen auch in „Fragen und Antworten“ der Eltern stehen.
    foreach (hilfeAnsicht(hilfeVolleApp())->hilfeTexte() as [$titel, $saetze]) {
        $spuren[] = htmlspecialchars(implode(' ', $saetze), ENT_QUOTES, 'UTF-8');
    }
    foreach (Ansicht::seitenZweck() as $satz) {
        $spuren[] = htmlspecialchars($satz, ENT_QUOTES, 'UTF-8');
    }
    return $spuren;
}

test('Die Eltern-Seite und die Anmeldung haben kein „?“ und keinen Hilfe-Text', function (): void {
    $spuren = hilfeSpuren();
    $jetzt = hilfeJetzt();
    $heute = $jetzt->format('Y-m-d');
    $datum = hilfeDatum();
    $seiten = [];
    foreach (['sofort' => false, 'losen' => true] as $art => $versteckt) {
        $nb = neueApp();
        $ids = beispielKinder($nb, 6, 6, 14);
        $nb->setzeVergabe($art, 60);
        $nb->setzeNamenVerstecken($versteckt);
        $seiten[$art . ': Grün'] = hilfeAnsicht($nb)->eltern('/', $datum, $heute, [], [], null);
        $nb->setzeGelb($datum, true, 'Vielleicht', $heute);
        $seiten[$art . ': Gelb'] = hilfeAnsicht($nb)->eltern('/', $datum, $heute, [], [], null);
        $nb->ausloesen($datum, 'U3', 11, $jetzt);
        $nb->ausloesen($datum, 'UE3', 12, $jetzt);
        $nb->kommentarAnlegen($datum, 'Leitung', 'Hallo', $jetzt);
        $seiten[$art . ': Rot ohne Auswahl'] = hilfeAnsicht($nb)->eltern('/', $datum, $heute, [$datum], [], null);
        $seiten[$art . ': Rot mit Kind'] = hilfeAnsicht($nb)->eltern('/', $datum, $heute, [$datum], [$ids['eulen'][0]], null);
        $seiten[$art . ': Eltern-Passwort'] = hilfeAnsicht($nb)->elternPasswort('/', null);
        $seiten[$art . ': Anmeldung'] = hilfeAnsicht($nb)->adminAnmeldung(null);
        $seiten[$art . ': Erster Start lokal'] = hilfeAnsicht($nb)->adminErsterStart(true, null);
        $seiten[$art . ': Erster Start live'] = hilfeAnsicht($nb)->adminErsterStart(false, null);
    }
    $seiten['schlicht'] = Ansicht::schlicht('Fehler', 'Das ging nicht.');
    foreach ($seiten as $name => $html) {
        foreach ($spuren as $spur) {
            wahr(strpos($html, $spur) === false, $name . ': ' . zeige($spur) . ' darf nicht vorkommen');
        }
        wahr(preg_match('~<button[^>]*>\s*\?\s*</button>~u', $html) !== 1, $name . ': kein „?“-Knopf');
    }
});

test('Durch die App (php-cgi): die Leitung bekommt die Hilfe, die Eltern nicht', function (): void {
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php'; // nur Klasse und Hilfen, die Tests darin laufen hier nicht mit
    }
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $eltern = $app->anfrage('e', 'GET', '/');
    gleich(200, $eltern['status']);
    wahr(strpos($eltern['text'], 'hilfe') === false && strpos($eltern['text'], 'popover') === false, 'Eltern-Seite ohne Hilfe');
    $anmeldung = $app->anfrage('l', 'GET', '/admin');
    wahr(strpos($anmeldung['text'], 'hilfe') === false && strpos($anmeldung['text'], 'popover') === false, 'Anmeldung ohne Hilfe');
    $app->anmelden('l');
    foreach (HILFE_SEITEN as $seite) {
        $text = $app->anfrage('l', 'GET', '/admin?seite=' . $seite)['text'];
        wahr(substr_count($text, 'class="hilfe-knopf') >= substr_count($text, '<section class="karte'), $seite . ': je Karte ein „?“');
        wahr(strpos($text, 'class="seite-zweck"') !== false, $seite . ': der Satz oben');
    }
});

test('app.css: das Fenster und das „?“ passen am Handy und auf dem großen Bildschirm auf den Bildschirm', function (): void {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(nb_wurzel() . '/public/app.css'));
    $regel = static function (string $waehler) use ($css): string {
        if (preg_match('~(?:^|\})\s*' . preg_quote($waehler, '~') . '\s*\{([^}]*)\}~', $css, $m) !== 1) {
            throw new Fehlschlag('Regel fehlt in app.css: ' . $waehler);
        }
        return (string) preg_replace('/\s+/', ' ', $m[1]);
    };
    $fenster = $regel('.hilfe');
    // Auf dem Bildschirm misst „100 %“ das Fenster des Browsers, in der Karte (Browser ohne Popover) die Karte.
    wahr(strpos($fenster, 'max-width: calc(100% - 2rem)') !== false, 'Nie breiter als der Bildschirm');
    wahr(strpos($fenster, 'max-height: calc(100% - 2rem)') !== false && strpos($fenster, 'overflow: auto') !== false, 'Nie höher als der Bildschirm, sonst blättern');
    wahr(strpos($fenster, 'overflow-wrap: break-word') !== false, 'Lange Wörter brechen um');
    wahr(preg_match('/(?<![-\w])width:\s*(\d+(?:\.\d+)?)rem/', $fenster, $m) === 1 && (float) $m[1] <= 32, 'Eine ruhige Breite auf großen Bildschirmen');
    $knopf = $regel('.hilfe-knopf');
    wahr(strpos($knopf, 'width: 2rem') !== false && strpos($knopf, 'height: 2rem') !== false, 'Das „?“ ist groß genug zum Tippen und klein genug für jede Karte');
    wahr(strpos($regel('.hilfe-knopf.ecke'), 'float: right') !== false, 'Das „?“ steht rechts neben der Überschrift');
    wahr(strpos($regel('body.leitung .karte:not(.ampel)'), 'display: flow-root') !== false, 'Die Karte umschließt das „?“');
    wahr(strpos($regel('.hilfe-knopf:focus-visible'), 'outline') !== false, 'Mit der Tastatur sichtbar');
    wahr(strpos($css, '.hilfe::backdrop') !== false, 'Der Rest der Seite tritt zurück, solange das Fenster offen ist');
    // Die Regeln der Hilfe gelten überall, nicht nur auf breiten Bildschirmen.
    $vorBreit = substr($css, 0, (int) strpos($css, '@media (min-width'));
    wahr(strpos($vorBreit, '.hilfe {') !== false && strpos($vorBreit, '.hilfe-knopf {') !== false, 'Die Hilfe gilt auch am Handy');
});

test('Die Ampel der Leitung bleibt neben dem Text: keine Regel für Karten der Leitung nimmt ihr das Flex', function (): void {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(nb_wurzel() . '/public/app.css'));
    $ampelFlex = false;
    preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $regeln, PREG_SET_ORDER);
    foreach ($regeln as $r) {
        $inhalt = (string) preg_replace('/\s+/', ' ', $r[2]);
        if (preg_match('/(?<![-\w])display:\s*([\w-]+)/', $inhalt, $d) !== 1) {
            continue;
        }
        foreach (explode(',', $r[1]) as $waehler) {
            $waehler = trim((string) preg_replace('/\s+/', ' ', $waehler));
            if ($waehler === '.karte.ampel') {
                $ampelFlex = $d[1] === 'flex';
            }
            if (strpos($waehler, 'body.leitung') === 0 && preg_match('~\.karte(?![-\w])~', $waehler) === 1) {
                wahr($d[1] === 'flex' || strpos($waehler, ':not(.ampel)') !== false,
                    'Regel „' . $waehler . '“ setzt display: ' . $d[1] . ' und trifft auch die Ampel-Karte');
            }
        }
    }
    wahr($ampelFlex, '.karte.ampel setzt display: flex');

    // Durch die App: die Seiten der Leitung tragen „leitung“ am body, die Ampel heißt dort „karte ampel“.
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php'; // nur Klasse und Hilfen
    }
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $tag = $app->anfrage('l', 'GET', '/admin?seite=tag');
    gleich(200, $tag['status']);
    wahr(preg_match('~<body class="leitung[ "]~', $tag['text']) === 1, 'Seite Tag: „leitung“ am body');
    wahr(preg_match('~<section class="karte ampel (rot|gelb|gruen)">~', $tag['text']) === 1, 'Seite Tag: die Ampel-Karte heißt „karte ampel …“');
});
