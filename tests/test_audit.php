<?php
// Fehler, die Audits der ganzen App gefunden haben (Dezember 2026), je einer pro Test:
// was bei welchen Umständen falsch lief, steht im Namen des Tests.
//
// Feste Uhr (zeit()), erfundene Namen, jede Datenbank im Speicher. 2026-12-07 ist ein Montag.

declare(strict_types=1);

/** Hilfen von test_seiten.php und test_mail.php erst beim Lauf laden (sie kommen im Alphabet später). */
function auHilfen(): void
{
    if (!class_exists('SeitenApp', false)) {
        require_once __DIR__ . '/test_seiten.php';
    }
    if (!function_exists('mailHilfen')) {
        require_once __DIR__ . '/test_mail.php';
    }
    mailHilfen();
}

function auAnsicht(Notbetreuung $nb, string $wann): Ansicht
{
    return new Ansicht($nb, zeit($wann), str_repeat('a', 64));
}

// ------------------------------------------------------- Zählen

test('Zählen: Mo und Di zurückgenommen, erst der frühere Tag: „zuletzt einen Platz“ zeigt auf keinen Tag, der nicht mehr zählt', function (): void {
    $nb = neueApp();
    $kinder = beispielKinder($nb, 1, 0, 0);
    $kind = $kinder['eulen'][0];
    $mo = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-04 09:00'));
    $di = $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-04 09:01'));
    $nb->sperren($mo, zeit('2026-12-07 09:00'));
    $nb->sperren($di, zeit('2026-12-08 09:00'));
    gleich('2026-12-08', $nb->kind($kind)['letzter_platz']);
    $nb->schritt($mo, $kind, 'streichen', 'leitung', zeit('2026-12-08 10:00'));
    gleich('2026-12-08', $nb->kind($kind)['letzter_platz']);
    $nb->schritt($di, $kind, 'streichen', 'leitung', zeit('2026-12-08 10:01'));
    gleich(0.0, zaehler($nb, $kind));
    gleich(null, $nb->kind($kind)['letzter_platz'], 'Kein gezählter Platz mehr');
});

test('Zählen: nach einem Wechsel des Bereichs ändert eine Berichtigung am alten Tag den Zähler nicht; die Liste zählt den Platz mit', function (): void {
    $nb = neueApp();
    $kinder = beispielKinder($nb, 2, 0, 1);
    [$wechselt, $anderes] = $kinder['eulen'];
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    $nb->sperren($tagId, zeit('2026-12-07 09:00'));
    $kind = $nb->kind($wechselt);
    $ue3 = (int) $nb->kind($kinder['fuechse'][0])['gruppe_id'];
    $nb->kindAendern($wechselt, (string) $kind['vorname'], '', $ue3, true);
    gleich(0.0, zaehler($nb, $wechselt), 'Durchschnitt des neuen Bereichs');
    $tag = (array) $nb->tagNachId($tagId);
    gleich([2, 0], [$nb->uebersicht($tag)['belegt'], $nb->uebersicht($tag)['frei']], 'Beide Plätze sind belegt');
    $nb->schritt($tagId, $anderes, 'streichen', 'leitung', zeit('2026-12-07 10:00'));
    gleich(0.0, zaehler($nb, $wechselt), 'Unverändert');
    gleich(0.0, zaehler($nb, $anderes), 'Das andere Kind zählt nicht mehr');
});

// ------------------------------------------------------- Rote Strecke

test('Strecke: „Platz doch wieder nehmen“ geht erst am Vorabend, wenn das Kind seit dem Abgeben beim Auslösen eines anderen Tages einen Platz bekam', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 1, 0, 0)['eulen'][0];
    $mo = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-04 09:00'));
    $nb->schritt($mo, $kind, 'abgabe', 'eltern', zeit('2026-12-05 08:00'));
    $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-05 08:30'));
    auEnthaelt('schon einen Platz', wirft(static function () use ($nb, $mo, $kind): void {
        $nb->schritt($mo, $kind, 'notplatz', 'eltern', zeit('2026-12-05 09:00'));
    }));
    $nb->schritt($mo, $kind, 'notplatz', 'eltern', zeit('2026-12-06 18:00'));
    gleich([$kind], mitPlatz($nb, $mo));
});

function auEnthaelt(string $nadel, string $text): void
{
    wahr(strpos($text, $nadel) !== false, 'erwartet ' . zeige($nadel) . ' in ' . zeige($text));
}

test('Lange Strecke: Eltern erreichen auch rote Tage nach dem 14.', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $nb->zeitraumAusloesen('2026-12-07', '2027-01-06', 'U3', 1, zeit('2026-12-07 07:00'));
    $daten = $nb->datenAb('2026-12-07');
    gleich('2027-01-06', $daten[count($daten) - 1]);
    gleich(23, count($daten));
});

test('Link: „Link erneuern“ am Freitag ersetzt auch den Link vom freien Samstag, wenn Fr und Mo rot sind', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $nb->ausloesen('2026-12-11', 'U3', 1, zeit('2026-12-10 09:00'));
    $freitag = $nb->elternLink('2026-12-11', zeit('2026-12-11 08:00'));
    $samstag = $nb->elternLink('2026-12-12', zeit('2026-12-11 08:00'));
    $nb->ausloesen('2026-12-14', 'U3', 1, zeit('2026-12-11 09:00'));
    $neu = $nb->elternLinkErneuern('2026-12-11', zeit('2026-12-11 10:00'));
    foreach (['2026-12-11 11:00', '2026-12-12 11:00', '2026-12-14 08:00'] as $wann) {
        gleich(null, $nb->elternLinkPruefen($freitag, zeit($wann)), 'Freitag, ' . $wann);
        gleich(null, $nb->elternLinkPruefen($samstag, zeit($wann)), 'Samstag, ' . $wann);
        wahr($nb->elternLinkPruefen($neu, zeit($wann)) !== null, 'Der neue gilt, ' . $wann);
    }
});

test('Link: löscht die App im August den Anfang einer langen Strecke, gelten Link und Gerät bis zu ihrem Ende', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $nb->zeitraumAusloesen('2026-07-20', '2026-08-14', 'U3', 1, zeit('2026-07-20 07:00'));
    $code = $nb->elternLink('2026-07-20', zeit('2026-07-20 07:01'));
    $geraet = $nb->elternZugang('2026-07-20');
    for ($tag = '2026-07-20'; $tag <= '2026-08-14'; $tag = nb_tag_weiter($tag, 1)) {
        $nb->schliessen(zeit($tag . ' 08:00'));
        $nb->schliessen(zeit($tag . ' 23:00'));
        wahr($nb->elternLinkPruefen($code, zeit($tag . ' 23:01')) !== null, 'Link am ' . $tag);
        wahr($nb->elternZugangGilt($geraet, zeit($tag . ' 23:01')) !== null, 'Gerät am ' . $tag);
    }
    gleich(null, $nb->tag('2026-07-20', 'U3'), 'Der erste Tag ist gelöscht');
    gleich(null, $nb->elternLinkPruefen($code, zeit('2026-08-15 08:00')));
});

// ------------------------------------------------------- Mail

test('Mail: der erste Tag eines vorab gesetzten Zeitraums ist aufgehoben: die Mail geht am Vortag des nächsten roten Tages raus', function (): void {
    auHilfen();
    foreach (['nur Montag aufgehoben', 'alles aufgehoben, Mittwoch neu'] as $fall) {
        $nb = mailApp(true, true, $mit);
        $nb->zeitraumAusloesen('2026-12-14', '2026-12-18', 'U3', 2, zeit('2026-12-02 07:00'));
        if ($fall === 'nur Montag aufgehoben') {
            $nb->tagLoeschen((int) $nb->tag('2026-12-14', 'U3')['id'], zeit('2026-12-03 08:00'));
            [$vortag, $betreff] = ['2026-12-14', 'Notbetreuung 15.12. bis 18.12.2026'];
        } else {
            $nb->rotAufhebenAb((int) $nb->tag('2026-12-14', 'U3')['id'], zeit('2026-12-03 08:00'));
            $nb->schliessen(zeit('2026-12-03 08:01'));
            $nb->ausloesen('2026-12-16', 'U3', 2, zeit('2026-12-03 09:00'));
            [$vortag, $betreff] = ['2026-12-15', 'Notbetreuung 16.12.2026'];
        }
        for ($tag = '2026-12-03'; $tag < $vortag; $tag = nb_tag_weiter($tag, 1)) {
            $nb->schliessen(zeit($tag . ' 12:00'));
        }
        gleich([], $mit->gesendet, $fall . ': vorher keine Mail');
        gleich('wartet', $nb->mailStandAm(nb_tag_weiter($vortag, 1))['an']['eltern'] ?? null, $fall);
        gleich(nb_tag_weiter($vortag, 1), $nb->mailStandAm(nb_tag_weiter($vortag, 1))['datum'] ?? null, $fall . ': wartet auf den richtigen Tag');
        $nb->schliessen(zeit($vortag . ' 00:05'));
        gleich([MAIL_ELTERN, MAIL_TEAM], $mit->an(), $fall);
        gleich($betreff, $mit->gesendet[0]['betreff'], $fall);
        $nb->schliessen(zeit(nb_tag_weiter($vortag, 1) . ' 00:05'));
        gleich(2, count($mit->gesendet), $fall . ': nur einmal');
    }
});

// ------------------------------------------------------- Passwörter, Eingaben, Kommentare

test('Passwort der Leitung: nicht dasselbe wie das der Technik, auf jedem Weg; ein Nullzeichen gibt einen Hinweis', function (): void {
    $nb = neueApp();
    $nb->setzeTechnikPasswort('fluss-turm-gabel-99');
    foreach (['setzeAdminPasswort', 'leitungPasswortNeu'] as $weg) {
        gleich('Nimm bitte ein anderes Passwort als das der Technik.', wirft(static function () use ($nb, $weg): void {
            $weg === 'setzeAdminPasswort' ? $nb->setzeAdminPasswort('fluss-turm-gabel-99') : $nb->leitungPasswortNeu('fluss-turm-gabel-99', zeit('2026-12-07 08:00'));
        }));
    }
    wahr(!$nb->adminPasswortGesetzt());
    wirft(static function () use ($nb): void {
        $nb->setzeAdminPasswort("birne-lampe\0kreide");
    }, 'Nullzeichen');
    $nb->setzeAdminPasswort('birne-lampe-kreide');
    wahr($nb->adminPasswortStimmt('birne-lampe-kreide'));
});

test('Seite der Leitung: das Ändern des eigenen Passworts ist je Adresse gebremst', function (): void {
    auHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    $app = new SeitenApp($cgi);
    $app->nb()->setzeTechnikPasswort('fluss-turm-gabel-99');
    $app->anmelden('l');
    $alt = $app->passwort;
    for ($i = 0; $i < 8; $i++) {
        $neu = 'birne-lampe-kreide-' . $i;
        $text = $app->schicken('l', '/admin?seite=einstellungen', ['aktion' => 'admin_passwort', 'seite' => 'einstellungen', 'alt' => $alt, 'neu' => $neu, 'neu2' => $neu])['text'];
        if (strpos($text, 'Das Admin-Passwort ist geändert.') === false) {
            break;
        }
        $alt = $neu;
    }
    enthaelt(Web::PASSWORT_GEBREMST_SATZ, $text);
    wahr($i > 0 && $i <= 5, 'Höchstens fünf Änderungen in einer Viertelstunde, waren ' . $i);
    wahr($app->nb()->adminPasswortStimmt($alt), 'Das letzte angenommene gilt');
});

test('Eingaben: ein Datum mit Zeilenumbruch ist keins; ein Titel mit kaputten Zeichen wird abgelehnt', function (): void {
    wahr(nb_datum_gueltig('2026-12-08'));
    wahr(!nb_datum_gueltig("2026-12-08\n"));
    $nb = neueApp();
    wirft(static function () use ($nb): void {
        $nb->setzeTitel("Kita\xff");
    }, 'kaputtes UTF-8');
    $nb->setzeTitel('Größe ' . str_repeat('ü', 34));
    wirft(static function () use ($nb): void {
        $nb->setzeTitel(str_repeat('ü', 41));
    }, 'zu lang');
    foreach (glob(nb_wurzel() . '/src/*.php') ?: [] as $datei) {
        wahr(preg_match('/\bmb_\w+\(/', (string) file_get_contents($datei)) !== 1, basename($datei) . ': ohne die Erweiterung mbstring');
    }
});

test('Kommentare: wird ein Kind umbenannt, zieht der Absender mit, und „Ganz löschen“ nimmt den Namen heraus', function (): void {
    $nb = neueApp();
    $u3 = $nb->gruppeAnlegen('Eulen', 'U3');
    $ue3 = $nb->gruppeAnlegen('Füchse', 'UE3');
    $emma = $nb->kindAnlegen('Emma', '', $u3);
    $ben = $nb->kindAnlegen('Ben', '', $u3);
    $nb->kindAnlegen('Ben', '', $ue3);
    $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->kommentarAnlegen('2026-12-07', 'Eltern von Emma und Ben', 'Hallo', zeit('2026-12-07 07:30'));
    $von = static function () use ($nb): string {
        return (string) $nb->kommentare('2026-12-07')[0]['von'];
    };
    $nb->kindAendern($emma, 'Emma', 'K.', $u3, true);
    gleich('Eltern von Emma K. und Ben', $von());
    $nb->kindAendern($ben, 'Benno', '', $u3, true);
    gleich('Eltern von Emma K. und Ben', $von(), 'Zwei Kinder hießen Ben: der Absender bleibt');
    $nb->sperren((int) $nb->tag('2026-12-07', 'U3')['id'], zeit('2026-12-07 09:00'));
    $nb->kindAendern($emma, 'Emma', 'K.', $u3, false);
    $nb->kindLoeschen($emma);
    gleich('Eltern von Ben', $von());
});

test('Vorlage env.beispiel nennt die Längen, die die App verlangt', function (): void {
    $text = (string) preg_replace('/\n# /', ' ', (string) file_get_contents(nb_wurzel() . '/env.beispiel'));
    wahr(preg_match('/Admin-Passwort \(mindestens ' . Notbetreuung::ADMIN_PASSWORT_MIN . ' Zeichen/', $text) === 1, 'Leitung');
    wahr(preg_match('/Passwort der Technik \(\/technik, mindestens ' . Notbetreuung::TECHNIK_PASSWORT_MIN . ' Zeichen/', $text) === 1, 'Technik');
});

// ------------------------------------------------------- Seiten und Texte

test('Gesperrter Tag mit freien Plätzen: niemand liest mehr „Wer zuerst kommt“, weder Eltern noch Leitung', function (): void {
    auHilfen();
    foreach (['sofort', 'losen'] as $art) {
        $nb = neueApp();
        $kinder = beispielKinder($nb, 3, 0, 0);
        $nb->setzeVergabe($art, 60);
        $nb->setzeSicherePlaetze('U3', 1);
        $tagId = $nb->ausloesen('2026-12-07', 'U3', 5, zeit('2026-12-07 07:00'), $art === 'sofort' ? null : '2026-12-07 08:00');
        $nb->schliessen(zeit('2026-12-07 08:01'));
        foreach ([[zeit('2026-12-07 09:00'), true], [zeit('2026-12-07 10:00'), false]] as [$jetzt, $offen]) {
            if (!$offen) {
                $nb->sperren($tagId, $jetzt);
            }
            $ansicht = new Ansicht($nb, $jetzt, str_repeat('a', 64));
            $eltern = $ansicht->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [$kinder['eulen'][0]], null);
            $liste = substr($eltern, (int) strpos($eltern, '<section class="karte bereich">'), 1200);
            gleich($offen, stripos($liste, 'wer zuerst kommt') !== false, $art . ', Eltern, ' . ($offen ? 'offen' : 'gesperrt'));
            $leitung = $ansicht->adminTag('2026-12-07', '2026-12-07', null, 'http://notbetreuung.test');
            $leitung = (string) preg_replace('~<div class="hilfe".*?</div>~s', '', $leitung);
            gleich($offen, preg_match('~<p class="leise">(Freie Plätze: <strong>Sofort|Die freien Plätze wurden)[^§]*?wer zuerst kommt~u', $leitung) === 1, $art . ', Leitung, ' . ($offen ? 'offen' : 'gesperrt'));
        }
    }
});

test('Seite „Tag“ nach der Schließzeit: für heute steht kein Formular zum Auslösen mehr da, für morgen schon', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 1, 0, 0);
    $vorher = auAnsicht($nb, '2026-12-07 17:59')->adminTag('2026-12-07', '2026-12-07', null, '');
    $danach = auAnsicht($nb, '2026-12-07 18:00')->adminTag('2026-12-07', '2026-12-07', null, '');
    $morgen = auAnsicht($nb, '2026-12-07 18:00')->adminTag('2026-12-08', '2026-12-07', null, '');
    gleich([2, 0, 2], array_map(static fn (string $h): int => substr_count($h, 'name="aktion" value="ausloesen"'), [$vorher, $danach, $morgen]));
    auEnthaelt('Die Schließzeit (18:00 Uhr) ist heute schon vorbei; rot setzen geht jetzt erst ab morgen.', $danach);
    auEnthaelt('1 Kind ist laut Kalender anwesend', $vorher);
});

test('Kinder: eine Gruppe, in der nur ausgetragene Kinder stehen, bekommt keinen Knopf „Leere Gruppe löschen“', function (): void {
    $nb = neueApp();
    $gruppe = $nb->gruppeAnlegen('Eulen', 'U3');
    $kind = $nb->kindAnlegen('Emma', '', $gruppe);
    $nb->kindAendern($kind, 'Emma', '', $gruppe, false);
    $html = auAnsicht($nb, '2026-12-07 08:00')->adminKinder(null);
    gleich(false, strpos($html, 'Leere Gruppe löschen'));
    auEnthaelt('0 Kinder und 1 ausgetragen', $html);
    $nb->kindLoeschen($kind);
    auEnthaelt('Leere Gruppe löschen', auAnsicht($nb, '2026-12-07 08:00')->adminKinder(null));
});

test('Verlauf: ein Schritt von einem anderen Tag steht mit Wochentag und Datum da', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 1, 0, 0)['eulen'][0];
    $tagId = $nb->ausloesen('2026-12-09', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->schritt($tagId, $kind, 'abgabe', 'eltern', zeit('2026-12-07 19:12'));
    $nb->schritt($tagId, $kind, 'notplatz', 'eltern', zeit('2026-12-09 07:05'));
    $html = auAnsicht($nb, '2026-12-09 08:00')->adminTag('2026-12-09', '2026-12-09', null, '');
    auEnthaelt('<span class="zeit">Mo, 07.12., 19:12</span>', $html);
    auEnthaelt('<span class="zeit">07:05</span>', $html);
});

test('Texte bei versteckten Namen, Eltern-Passwort und Anmelden stimmen mit dem überein, was die App tut', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 1, 0, 0)['eulen'][0];
    $nb->setzeNamenVerstecken(true);
    $seite = static fn (): string => auAnsicht($nb, '2026-12-07 07:30')->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [], null);
    auEnthaelt('An einem neuen Kommentar steht nur die Gruppe deines Kindes, kein Vorname.', $seite());
    gleich(false, strpos($seite(), 'zeigt damit den Vornamen'));
    $offen = static fn (): string => auAnsicht($nb, '2026-12-07 07:30')->elternOffen('2026-12-07', '2026-12-07', []);
    auEnthaelt('sieht jeder, der', $seite() . $offen());
    $nb->setzeElternPasswort(true, 'igel-eule-fuchs');
    gleich(false, strpos($seite() . $offen() . auAnsicht($nb, '2026-12-07 07:30')->adminTag('2026-12-07', '2026-12-07', null, ''), 'sieht jeder, der'));
    // Solange das Anmelden läuft, nimmt niemand den abgegebenen Platz: er kommt in die Vergabe.
    $nb->setzeVergabe('losen', 60);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'), '2026-12-07 08:00');
    $frage = ['aktion' => 'abgabe', 'tag' => (array) $nb->tagNachId($tagId), 'kind' => (array) $nb->kind($kind), 'felder' => ['datum' => '2026-12-07']];
    $html = auAnsicht($nb, '2026-12-07 07:30')->elternFrage('/', '2026-12-07', $frage);
    auEnthaelt('Der Platz kommt zu den freien Plätzen, die ', $html);
    gleich(false, strpos($html, 'ein anderes Kind kann ihn nehmen'));
});

test('Einzahl: mit 1 Platz, 1 Minute und 1 sicheren Platz stimmen die Sätze', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 1, 0, 1);
    $nb->setzeVergabe('losen', 1);
    foreach (['U3', 'UE3'] as $bereich) {
        $nb->setzeVorgabePlaetze($bereich, 1);
        $nb->setzeSicherePlaetze($bereich, 1);
    }
    $ansicht = auAnsicht($nb, '2026-12-07 07:00');
    $html = $ansicht->eltern('/', '2026-12-07', '2026-12-07', [], [], null) . $ansicht->adminTag('2026-12-07', '2026-12-07', null, '') . $ansicht->adminKinder(null) . $ansicht->adminEinstellungen('/admin/eltern', null, '');
    $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'), '2026-12-07 08:00');
    $html .= $ansicht->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [], null) . $ansicht->adminTag('2026-12-07', '2026-12-07', null, '');
    preg_match_all('/(?<![\d.,:])1 (?:freie |sichere |sicheren )?(?:Plätze|Plätzen|Minuten|Kinder|Kindern|Gruppen|Tage|Tagen|Anmeldungen|Notplätze)\b/u', strip_tags($html), $m);
    gleich([], $m[0]);
    auEnthaelt('üblich ist 1 Minute danach', $html);
});

test('Farben: der aktive Reiter bleibt auf jeder ersten Hausfarbe lesbar', function (): void {
    foreach (['#f49717' => '#33230a', '#1f3a6e' => '#ffffff', '#ffffff' => '#33230a', '#000000' => '#ffffff', '#808080' => null] as $farbe => $schrift) {
        $ist = Notbetreuung::schriftAuf($farbe);
        if ($schrift !== null) {
            gleich($schrift, $ist, $farbe);
        }
        $kontrast = Notbetreuung::kontrastZuWeiss($ist) / Notbetreuung::kontrastZuWeiss($farbe);
        wahr(max($kontrast, 1 / $kontrast) >= 4.5, $farbe . ' mit ' . $ist);
    }
});

test('Mail: „Mail jetzt senden“ kennt die Adresse aus der Anfrage der Leitung, auch wenn Mail erst nach dem Auslösen eingerichtet wurde', function (): void {
    auHilfen();
    $nb = mailApp(false, false, $mit);
    $nb->setzeAdresse('');
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    $nb->setzeMailServer('smtp.example.org', '587', 'starttls', '', '', false, zeit('2026-12-07 07:10'));
    $nb->setzeMailLeitung('Kita', 'leitung@example.org', MAIL_ELTERN, MAIL_TEAM, 'Hallo', '', zeit('2026-12-07 07:11'));
    foreach (['https://alt.example.org', 'https://neu.example.org'] as $nr => $adresse) {
        $nb->setzeAdresse($adresse);
        $nb->mailNochmal('2026-12-07', zeit('2026-12-07 07:1' . (2 + $nr)));
        enthaelt($adresse . '/l/', $mit->gesendet[2 * $nr]['text']);
    }
});

test('Aufgehobener Tag mit Kommentar: die Leitung sieht ihn auf der Seite des Tages und kann ihn löschen', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 1, 0, 0);
    $tagId = $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->kommentarAnlegen('2026-12-08', 'Eltern von E01', 'Wir kommen später', zeit('2026-12-07 08:00'));
    $nb->tagLoeschen($tagId, zeit('2026-12-07 09:00'));
    $html = auAnsicht($nb, '2026-12-07 10:00')->adminTag('2026-12-08', '2026-12-07', null, '');
    auEnthaelt('Wir kommen später', $html);
    auEnthaelt('value="kommentar_loeschen"', $html);
    gleich(false, strpos($html, 'Kommentar der Leitung'), 'Neue Kommentare nur bei Rot');
    gleich(false, strpos(auAnsicht($nb, '2026-12-07 10:00')->adminTag('2026-12-09', '2026-12-07', null, ''), '<h2>Kommentare'), 'Ohne Kommentare keine Karte');
});

test('Weitergeben und Tauschen: ein ausgetragenes Kind wird abgelehnt, ohne seinen Namen zu nennen', function (): void {
    $nb = neueApp();
    $kinder = beispielKinder($nb, 2, 0, 0)['eulen'];
    $mo = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    $di = $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-07 07:01'));
    $eins = mitPlatz($nb, $mo)[0];
    $anderes = array_values(array_diff($kinder, [$eins]))[0];
    $kind = (array) $nb->kind($anderes);
    $nb->kindAendern($anderes, (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    foreach ([
        static fn () => $nb->weitergeben($mo, $eins, $anderes, 'eltern', zeit('2026-12-07 08:00')),
        static fn () => $nb->tauschAnbieten($mo, $eins, $di, $anderes, zeit('2026-12-07 08:00')),
    ] as $schritt) {
        $satz = wirft($schritt);
        auEnthaelt('steht nicht mehr auf der Liste', $satz);
        gleich(false, strpos($satz, (string) $kind['vorname']), $satz);
    }
    preg_match_all('/if \(([^\n]*)\) \{\n\s*throw new Hinweis\(\'Wähl bitte (?:den Tag und )?das Kind aus/', (string) file_get_contents(nb_wurzel() . '/src/Web.php'), $m);
    gleich(2, count(array_filter($m[1], static fn (string $b): bool => strpos($b, "\$an['aktiv'] !== 1") !== false)), 'Auch die Rückfrage davor nennt es nicht');
});

// ------------------------------------------------------- Zweite Runde

test('Rot aufheben nach Hin- und Rücktausch: der andere Tag bleibt bei dem Kind, das ihn vor dem ersten Tausch hatte', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $mo = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-04 09:00'));
    $di = $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-04 09:01'));
    [$eins] = mitPlatz($nb, $mo);
    [$zwei] = mitPlatz($nb, $di);
    wahr($eins !== $zwei);
    foreach ([[$eins, $zwei, 10], [$zwei, $eins, 11]] as [$von, $an, $stunde]) {
        $angebot = $nb->tauschAnbieten($mo, $von, $di, $an, zeit('2026-12-04 ' . $stunde . ':00'));
        $nb->tauschAnnehmen($angebot, [$an], zeit('2026-12-04 ' . $stunde . ':05'));
    }
    gleich([[$eins], [$zwei]], [mitPlatz($nb, $mo), mitPlatz($nb, $di)], 'Wieder wie am Anfang');
    gleich([true, true], array_column($nb->tauscheAmTag($mo, '2026-12-01'), 'geht'));
    $nb->tagLoeschen($mo, zeit('2026-12-04 12:00'));
    gleich([$zwei], mitPlatz($nb, $di));
});

test('Mail: eine entfallene Mail wirkt nicht nach; eine wartende entfällt, wenn eine andere ihre Tage abdeckt oder der Verteiler ausgetragen ist', function (): void {
    auHilfen();
    // Entfallen: Mo bis Fr aufgehoben, danach wird nur der Mittwoch rot.
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 2, zeit('2026-12-01 07:00'));
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-07', 'U3')['id'], zeit('2026-12-02 07:00'));
    $nb->schliessen(zeit('2026-12-06 07:00'));
    $nb->ausloesen('2026-12-09', 'U3', 2, zeit('2026-12-08 07:00'));
    gleich(['Notbetreuung 09.12.2026', 'Notbetreuung 09.12.2026'], array_column($mit->gesendet, 'betreff'));
    // Abgedeckt: Mi bis Fr wartet, dann geht Di bis Fr gleich raus.
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-09', '2026-12-11', 'U3', 2, zeit('2026-12-07 07:00'));
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-11', 'UE3', 2, zeit('2026-12-07 08:00'));
    $nb->schliessen(zeit('2026-12-08 04:10'));
    gleich([MAIL_ELTERN, MAIL_TEAM], $mit->an(), 'Nur einmal');
    // Ausgetragen: kein Versuch an eine leere Adresse, kein Fehler.
    $nb = mailApp(true, true, $mit);
    $nb->ausloesen('2026-12-10', 'U3', 2, zeit('2026-12-07 07:00'));
    $nb->setzeMailLeitung('Kita', 'leitung@example.org', MAIL_ELTERN, '', 'Hallo', '', zeit('2026-12-07 08:00'));
    $nb->schliessen(zeit('2026-12-09 04:10'));
    gleich([MAIL_ELTERN], $mit->an());
    gleich(null, $nb->mailLetzterFehler());
});

test('Mail: nur an das Team gescheitert, dann „Rot bis“: beide erfahren die neuen Tage', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $mit->fehler = new MailFehler('Server antwortet 550 bei Empfänger');
    $mit->fehlerAn = MAIL_TEAM;
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    $mit->fehler = null;
    $mit->gesendet = [];
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'UE3', 2, zeit('2026-12-07 08:00'));
    $nb->schliessen(zeit('2026-12-08 04:10'));
    gleich([
        [MAIL_TEAM, 'Notbetreuung 07.12.2026'],
        [MAIL_ELTERN, 'Notbetreuung 08.12. bis 09.12.2026'],
        [MAIL_TEAM, 'Notbetreuung 08.12. bis 09.12.2026'],
    ], array_map(static fn (string $an, array $m): array => [$an, $m['betreff']], $mit->an(), $mit->gesendet));
});

test('Anmelden: nimmt die Leitung ein Weitergeben zurück, gilt die Anmeldung des anderen Kindes wieder', function (): void {
    $nb = neueApp();
    $kinder = beispielKinder($nb, 3, 0, 0)['eulen'];
    $nb->setzeVergabe('losen', 60);
    $nb->setzeSicherePlaetze('U3', 1);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'), '2026-12-07 08:00');
    [$geber] = mitPlatz($nb, $tagId);
    $anderes = array_values(array_diff($kinder, [$geber]))[0];
    $nb->anmelden($tagId, $anderes, zeit('2026-12-07 07:10'));
    $nb->weitergeben($tagId, $geber, $anderes, 'leitung', zeit('2026-12-07 07:20'));
    gleich('erledigt', $nb->anmeldungen($tagId)[0]['status']);
    $nb->zurueck((int) $nb->verlauf($tagId)[0]['id'], 'leitung', [], zeit('2026-12-07 07:25'));
    gleich('angemeldet', $nb->anmeldungen($tagId)[0]['status']);
    $nb->schliessen(zeit('2026-12-07 08:01'));
    wahr(in_array($anderes, mitPlatz($nb, $tagId), true), 'Bei der Vergabe dabei');
});

test('Vergabe ohne Anmeldung: niemand liest „Alle Angemeldeten haben einen Platz bekommen“', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $nb->setzeVergabe('losen', 60);
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'), '2026-12-07 08:00');
    $nb->schliessen(zeit('2026-12-07 08:01'));
    $html = auAnsicht($nb, '2026-12-07 08:05')->adminTag('2026-12-07', '2026-12-07', null, '');
    gleich(false, strpos($html, 'Alle Angemeldeten'));
    auEnthaelt('Bei der Vergabe war kein angemeldetes Kind dabei.', $html);
});

test('Tauschen: ein vergangener, wieder geöffneter Tag steht nicht zur Auswahl', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $mo = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-04 09:00'));
    $di = $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-04 09:01'));
    $nb->schliessen(zeit('2026-12-07 18:01'));
    $nb->wiederOeffnen($mo, zeit('2026-12-08 07:00'));
    $kind = mitPlatz($nb, $di)[0];
    gleich([], $nb->tauschTage((array) $nb->tagNachId($di), $kind, '2026-12-08'));
    $html = auAnsicht($nb, '2026-12-08 07:10')->eltern('/', '2026-12-08', '2026-12-08', ['2026-12-08'], [$kind], null);
    gleich(false, strpos($html, 'tausch_anbieten'));
});

test('Seite „Tag“: „Morgen auch rot“, Ntfy und Reduzieren sagen, was wirklich geschieht', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 1);
    $nb->setzeNtfySender(static function (): void {
    });
    $nb->setzeNtfyServer('', 'kita-thema', '', false, zeit('2026-12-04 07:00'));
    $nb->setzeNtfyLeitung(true, 'Rot', zeit('2026-12-04 07:01'));
    $nb->ausloesen('2026-12-08', 'U3', 3, zeit('2026-12-07 19:30'));
    $html = auAnsicht($nb, '2026-12-08 07:00')->adminTag('2026-12-08', '2026-12-08', null, '');
    auEnthaelt('gesendet (Mo, 07.12., 19:30 Uhr)', $html);
    auEnthaelt('Die Mitteilung über Ntfy ist für diesen Tag schon raus', $html);
    auEnthaelt('wer heute einen Platz hat, rückt dann etwas nach hinten. Die Mitteilung über Ntfy geht gleich mit raus.', $html);
    auEnthaelt('wer am 08.12.2026 einen Platz hat', auAnsicht($nb, '2026-12-07 20:00')->adminTag('2026-12-08', '2026-12-07', null, ''));
    // Der nächste Werktag ist heute, und die Schließzeit ist vorbei: kein Knopf, den der Server ablehnt.
    $nb->ausloesen('2026-12-11', 'U3', 1, zeit('2026-12-10 09:00'));
    gleich([1, 0], array_map(static fn (string $uhr): int => substr_count(auAnsicht($nb, '2026-12-14 ' . $uhr)->adminTag('2026-12-11', '2026-12-14', null, ''), 'value="morgen_rot"'), ['08:00', '18:30']));
    $html = auAnsicht($nb, '2026-12-08 07:00')->adminTag('2026-12-08', '2026-12-08', null, '', false, [], ['tag_id' => (int) $nb->tag('2026-12-08', 'U3')['id'], 'plaetze' => 1]);
    auEnthaelt('verliert dieses Kind seinen Platz', $html);
});

test('Farbe der Knöpfe: abgelehnt, wenn Links darin auf dem hellen Kasten schlecht zu lesen wären', function (): void {
    $nb = neueApp();
    $farben = Notbetreuung::FARBEN;
    $nb->setzeFarben($farben, zeit('2026-12-07 08:00'));
    auEnthaelt('Links', wirft(static function () use ($nb, $farben): void {
        $nb->setzeFarben(['knopf' => '#767676'] + $farben, zeit('2026-12-07 08:01'));
    }));
    wahr(strpos((string) file_get_contents(nb_wurzel() . '/public/app.css'), '--orange-hell: #fdeed8;') !== false, 'Der helle Kasten hat die geprüfte Farbe');
});

test('Import: ein Kind, das sich nur in Groß und Klein oder im Punkt unterscheidet, ist schon vorhanden', function (): void {
    $nb = neueApp();
    $nb->importieren("## Eulen (U3)\n- Änne\n");
    $ergebnis = $nb->importieren("## Eulen (U3)\n- änne\n");
    gleich([0, 1, []], [$ergebnis['neu'], $ergebnis['vorhanden'], $ergebnis['fehler']]);
});

test('Zeitraum, dessen Tage alle schon rot sind: keine PHP-Warnung, keine neue Mail', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-08', 'U3', 1, zeit('2026-12-07 07:00'));
    $mit->gesendet = [];
    set_error_handler(static function (int $art, string $text): bool {
        throw new Fehlschlag('PHP-Warnung: ' . $text);
    });
    try {
        wirft(static function () use ($nb): void {
            $nb->zeitraumAusloesen('2026-12-07', '2026-12-08', 'U3', 1, zeit('2026-12-07 08:00'));
        });
    } finally {
        restore_error_handler();
    }
    gleich([], $mit->gesendet);
});

// ------------------------------------------------------- Dritte Runde

test('Kommentare: ein Name mit „ und “ (Zwillinge als ein Eintrag) fällt beim ganzen Löschen und Umbenennen als Ganzes heraus', function (): void {
    $nb = neueApp();
    $gruppe = $nb->gruppeAnlegen('Eulen', 'U3');
    $zwei = $nb->kindAnlegen('Mia und Tom', '', $gruppe);
    $nb->kindAnlegen('Ben', '', $gruppe);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    foreach (['Eltern von Mia und Tom', 'Eltern von Ben und Mia und Tom', 'Eltern von Miami und Tom'] as $von) {
        $nb->kommentarAnlegen('2026-12-07', $von, 'Hallo', zeit('2026-12-07 07:30'));
    }
    $nb->sperren($tagId, zeit('2026-12-07 09:00'));
    $nb->kindAendern($zwei, 'Mia und Emil', '', $gruppe, true);
    gleich(['Eltern von Mia und Emil', 'Eltern von Ben und Mia und Emil', 'Eltern von Miami und Tom'], array_column($nb->kommentare('2026-12-07'), 'von'));
    $nb->kindAendern($zwei, 'Mia und Emil', '', $gruppe, false);
    $nb->kindLoeschen($zwei);
    gleich(['Eltern', 'Eltern von Ben', 'Eltern von Miami und Tom'], array_column($nb->kommentare('2026-12-07'), 'von'));
});

test('Schritte der Technik: die Leitung sieht eine Datensicherung auch nach vielen Mails', function (): void {
    $nb = neueApp();
    $nb->technikVermerken('sicherung', zeit('2026-12-01 08:00'));
    for ($i = 0; $i < 40; $i++) {
        $nb->technikVermerken('mail_eltern', zeit('2026-12-02 08:00'));
    }
    $html = auAnsicht($nb, '2026-12-07 08:00')->adminEinstellungen('/admin/eltern', null, '');
    auEnthaelt('Datensicherung durch die Technik', $html);
    gleich(20, substr_count($html, 'Mail an die Eltern gesendet'));
});

test('Kommentar: 500 Zeichen mit Zeilenumbrüchen gehen durch, auch wenn der Browser jeden Umbruch als zwei Zeichen schickt', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 1, 0, 0);
    $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    $text = rtrim(str_repeat("123456789\r\n", 50));
    $nb->kommentarAnlegen('2026-12-07', 'Leitung', $text, zeit('2026-12-07 07:30'));
    gleich(str_replace("\r", '', $text), $nb->kommentare('2026-12-07')[0]['text']);
});

test('Anmelden: wer inzwischen abwesend oder ausgetragen ist, zählt bei „Anmeldungen“ nicht mit', function (): void {
    $nb = neueApp();
    $kinder = beispielKinder($nb, 4, 0, 0)['eulen'];
    $nb->setzeVergabe('losen', 60);
    $nb->setzeSicherePlaetze('U3', 1);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'), '2026-12-07 08:00');
    [$a, $b, $c] = array_values(array_diff($kinder, mitPlatz($nb, $tagId)));
    foreach ([$a, $b, $c] as $kind) {
        $nb->anmelden($tagId, $kind, zeit('2026-12-07 07:10'));
    }
    $nb->abwesenheitAnlegen($a, '2026-12-07', '2026-12-07');
    $kind = (array) $nb->kind($b);
    $nb->kindAendern($b, (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    auEnthaelt('1 Anmeldung für 1 freien Platz', auAnsicht($nb, '2026-12-07 07:20')->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [], null));
    auEnthaelt('1 Anmeldung für 1 freien Platz', auAnsicht($nb, '2026-12-07 07:20')->adminTag('2026-12-07', '2026-12-07', null, ''));
});

test('Seite „Tag“: „Rückgängig“ für die sicheren Plätze nur am offenen Tag; die Hilfe erklärt kein Formular, das fehlt', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 3, 0, 0);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-07 07:00'));
    $nb->sicherAendern($tagId, 1, $nb->sicherPlan($tagId, 1)['lage'], zeit('2026-12-07 07:30'));
    $seite = static fn (string $wann, string $datum = '2026-12-07'): string => auAnsicht($nb, $wann)->adminTag($datum, substr($wann, 0, 10), null, '');
    gleich(1, substr_count($seite('2026-12-07 08:00'), 'Rückgängig</button>'));
    auEnthaelt('Ü3 auslösen</h', $seite('2026-12-07 08:00'));
    $nb->sperren($tagId, zeit('2026-12-07 09:00'));
    gleich(0, substr_count($seite('2026-12-07 09:01'), 'Rückgängig</button>'));
    gleich(false, strpos($seite('2026-12-07 18:30'), 'Gib ein, wie viele Plätze es gibt'), 'Nach der Schließzeit');
    gleich(false, strpos($seite('2026-12-07 08:00', '2026-12-01'), 'Gib ein, wie viele Plätze es gibt'), 'Vergangener Tag');
});

test('Mail: der erste Tag ist aufgehoben, und unter dem nächsten wartet schon eine kürzere Mail: auch die Tage danach bekommen ihre Mail', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->ausloesen('2026-12-09', 'U3', 1, zeit('2026-12-01 07:00'));
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-11', 'U3', 1, zeit('2026-12-01 07:01'));
    $nb->tagLoeschen((int) $nb->tag('2026-12-08', 'U3')['id'], zeit('2026-12-01 08:00'));
    for ($tag = '2026-12-02'; $tag <= '2026-12-11'; $tag = nb_tag_weiter($tag, 1)) {
        $nb->schliessen(zeit($tag . ' 04:10'));
    }
    gleich(['Notbetreuung 09.12.2026', 'Notbetreuung 10.12. bis 11.12.2026'], array_values(array_unique(array_column($mit->gesendet, 'betreff'))));
});

test('Mail: ein abgebrochenes Senden wird nachgeholt; läuft es noch, sendet „Nochmal senden“ nicht doppelt', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->ausloesen('2026-12-09', 'U3', 1, zeit('2026-12-01 07:00'));
    $sendet = static fn (string $zeit): string => (string) json_encode(['2026-12-09' => ['zeit' => $zeit, 'bis' => '2026-12-09', 'an' => ['eltern' => 'sendet', 'team' => 'gesendet'], 'fehler' => '']]);
    $nb->setze('mail_gesendet', $sendet('2026-12-08 04:10:00'));
    $nb->schliessen(zeit('2026-12-08 04:11'));
    gleich([], $mit->gesendet, 'Läuft noch');
    gleich('Die Mail wird gerade gesendet. Lade die Seite gleich noch einmal.', wirft(static function () use ($nb): void {
        $nb->mailNochmal('2026-12-09', zeit('2026-12-08 04:11'));
    }));
    $nb->schliessen(zeit('2026-12-08 04:13'));
    gleich([MAIL_ELTERN], $mit->an(), 'Nachgeholt, nur an den Verteiler, dem sie fehlt');
    gleich(['eltern' => 'gesendet', 'team' => 'gesendet'], $nb->mailStandAm('2026-12-09')['an']);
});

test('Mail: kam sie noch bei niemandem an, nennt der neue Versuch nur die Tage, die noch rot sind', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $mit->fehler = new MailFehler('kaputt');
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-07', 'U3')['id'], zeit('2026-12-07 07:10'));
    $mit->fehler = null;
    $mit->gesendet = [];
    $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-07 08:00'));
    gleich(['Notbetreuung 08.12.2026', 'Notbetreuung 08.12.2026'], array_column($mit->gesendet, 'betreff'));
});

test('Rot aufheben löst einen Tausch auf: eine Anmeldung, die er erledigt hatte, gilt wieder', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 3, 0, 0);
    $nb->setzeVergabe('losen', 60);
    $nb->setzeSicherePlaetze('U3', 1);
    $di = $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-07 07:00'), '2026-12-07 12:00');
    $mi = $nb->ausloesen('2026-12-09', 'U3', 2, zeit('2026-12-07 07:01'), '2026-12-07 12:00');
    [$a, $b] = [mitPlatz($nb, $di)[0], mitPlatz($nb, $mi)[0]];
    $nb->anmelden($mi, $a, zeit('2026-12-07 07:10'));
    $nb->tauschAnnehmen($nb->tauschAnbieten($di, $a, $mi, $b, zeit('2026-12-07 07:20')), [$b], zeit('2026-12-07 07:30'));
    gleich('erledigt', $nb->anmeldungen($mi)[0]['status']);
    $nb->tagLoeschen($di, zeit('2026-12-07 07:40'));
    gleich('angemeldet', $nb->anmeldungen($mi)[0]['status']);
});

test('Zählen: Bereich gewechselt und zurück: eine Berichtigung am alten Tag ändert den Zähler nicht, auch nicht beim Kind selbst', function (): void {
    $nb = neueApp();
    $kinder = beispielKinder($nb, 3, 0, 1);
    [$wechselt, $anderes] = $kinder['eulen'];
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-07 07:00'));
    $nb->sperren($tagId, zeit('2026-12-07 09:00'));
    $kind = (array) $nb->kind($wechselt);
    foreach ([(int) $nb->kind($kinder['fuechse'][0])['gruppe_id'], (int) $kind['gruppe_id']] as $gruppe) {
        $nb->kindAendern($wechselt, (string) $kind['vorname'], '', $gruppe, true);
    }
    setzeZaehler($nb, $wechselt, 0.5);
    $nb->schritt($tagId, $anderes, 'streichen', 'leitung', zeit('2026-12-07 10:00'));
    gleich(0.5, zaehler($nb, $wechselt), 'Ein anderes Kind gestrichen');
    $nb->wiederOeffnen($tagId, zeit('2026-12-07 10:10'));
    $nb->sperren($tagId, zeit('2026-12-07 10:20'));
    gleich(0.5, zaehler($nb, $wechselt), 'Geöffnet und wieder gesperrt');
    $nb->schritt($tagId, $wechselt, 'streichen', 'leitung', zeit('2026-12-07 10:30'));
    gleich([0.5, null], [zaehler($nb, $wechselt), $nb->kind($wechselt)['letzter_platz']], 'Selbst gestrichen');
});

// ------------------------------------------------------- Vierte Runde

test('Link: gewandert über eine Lücke von zwei Tagen gilt er durchgehend; „Link erneuern“ ersetzt auch ihn', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 2);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->ausloesen('2026-12-07', 'UE3', 1, zeit('2026-12-07 07:01'));
    $nb->zeitraumAusloesen('2026-12-10', '2026-12-11', 'UE3', 1, zeit('2026-12-07 07:02'));
    $alt = $nb->elternLink('2026-12-07', zeit('2026-12-07 07:05'));
    $geraet = $nb->elternZugang('2026-12-07');
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-08', 'U3')['id'], zeit('2026-12-07 08:00'));
    gleich('2026-12-11', $nb->elternLinkGiltBis('2026-12-07'));
    foreach (['07', '08', '09', '10', '11'] as $tag) {
        wahr($nb->elternLinkPruefen($alt, zeit("2026-12-$tag 12:00")) !== null, 'Link am ' . $tag);
        wahr($nb->elternZugangGilt($geraet, zeit("2026-12-$tag 12:00")) !== null, 'Gerät am ' . $tag);
    }
    gleich(null, $nb->elternLinkPruefen($alt, zeit('2026-12-12 00:01')));
    // Dienstag und Mittwoch werden wieder rot, dann „Link erneuern“: der alte ist überall draußen.
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-09', 'U3', 1, zeit('2026-12-08 06:00'));
    $nb->elternLink('2026-12-08', zeit('2026-12-08 06:01'));
    $neu = $nb->elternLinkErneuern('2026-12-08', zeit('2026-12-08 06:02'));
    foreach (['08', '09', '10', '11'] as $tag) {
        gleich(null, $nb->elternLinkPruefen($alt, zeit("2026-12-$tag 12:00")), 'Alter Link am ' . $tag);
        gleich(null, $nb->elternZugangGilt($geraet, zeit("2026-12-$tag 12:00")), 'Altes Gerät am ' . $tag);
        wahr($nb->elternLinkPruefen($neu, zeit("2026-12-$tag 12:00")) !== null, 'Neuer Link am ' . $tag);
    }
});

test('Rot aufheben ab einem Tag: aufeinander folgende Tausche mit zwei aufgehobenen Tagen werden am bleibenden Tag beide aufgelöst', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 3, 0, 0);
    [$mo, $di, $mi] = array_map(static fn (string $d): int => $nb->ausloesen($d, 'U3', 1, zeit('2026-12-04 09:00')), ['2026-12-07', '2026-12-08', '2026-12-09']);
    [$k1, $k0, $k2] = [mitPlatz($nb, $mo)[0], mitPlatz($nb, $di)[0], mitPlatz($nb, $mi)[0]];
    gleich(3, count(array_unique([$k0, $k1, $k2])));
    $nb->tauschAnnehmen($nb->tauschAnbieten($di, $k0, $mo, $k1, zeit('2026-12-04 10:00')), [$k1], zeit('2026-12-04 10:01'));
    $nb->tauschAnnehmen($nb->tauschAnbieten($mo, $k0, $mi, $k2, zeit('2026-12-04 11:00')), [$k2], zeit('2026-12-04 11:01'));
    gleich([true, true], array_column($nb->tauscheAnTagen([$di, $mi], '2026-12-01'), 'geht'));
    $nb->rotAufhebenAb($di, zeit('2026-12-04 12:00'));
    gleich([$k1], mitPlatz($nb, $mo));
});

test('Weitergegeben und danach abwesend eingetragen: das Kind nimmt keinen freien Platz, und die Seite bietet keinen an', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $nb->setzeSicherePlaetze('U3', 1);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    $geber = mitPlatz($nb, $tagId)[0];
    $anderes = array_values(array_filter(array_column($nb->kinder('U3'), 'id'), static fn ($id): bool => (int) $id !== $geber))[0];
    $nb->weitergeben($tagId, $geber, (int) $anderes, 'eltern', zeit('2026-12-07 07:10'));
    $nb->abwesenheitAnlegen($geber, '2026-12-07', '2026-12-07');
    auEnthaelt('abwesend', wirft(static function () use ($nb, $tagId, $geber): void {
        $nb->schritt($tagId, $geber, 'notplatz', 'eltern', zeit('2026-12-07 07:20'));
    }));
    $html = auAnsicht($nb, '2026-12-07 07:20')->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [$geber], null);
    gleich(false, strpos($html, '>Freien Platz nehmen<'));
});

test('Passwort: eine Tastatur-Reihe rückwärts ist auch mit Umlaut zu leicht', function (): void {
    foreach (['üpoiuztrewq', 'äölkjhgfdsa', 'ÄÖLKJHGFDSA', 'asdfghjklöä', 'poiuztrewq'] as $passwort) {
        wahr(Notbetreuung::passwortZuLeicht($passwort), $passwort);
    }
    wahr(!Notbetreuung::passwortZuLeicht('birne-lampe-kreide'));
});

test('Kommentare: die Grenze je Anschluss zählt bei IPv6 das ganze /64', function (): void {
    $nb = neueApp();
    $schreiben = static fn (string $ip): int => $nb->kommentarAnlegen('2026-12-07', 'Eltern', 'x', zeit('2026-12-07 08:00'), $ip);
    for ($i = 1; $i <= Notbetreuung::KOMMENTARE_JE_IP; $i++) {
        $schreiben('2001:db8:1:2::' . dechex($i));
    }
    wirft(static fn () => $schreiben('2001:db8:1:2::ffff'), 'Gleiches /64');
    $schreiben('2001:db8:1:3::1');
    $schreiben('198.51.100.1');
});

test('Abwesend: ein Eintrag, den es so nicht mehr gibt, meldet kein „gelöscht“; an vergangenen Tagen steht nicht „Das sehen die Eltern“', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 12, 0, 0)['eulen'][0];
    $id = $nb->abwesenheitAnlegen($kind, '2026-12-20', '2026-12-21');
    $nb->abwesenheitLoeschen($id);
    auEnthaelt('gibt es so nicht mehr', wirft(static fn () => $nb->abwesenheitLoeschen($id)));
    $nb->ausloesen('2026-12-07', 'U3', 12, zeit('2026-12-07 07:00'));
    $html = auAnsicht($nb, '2026-12-09 08:00')->adminTag('2026-12-07', '2026-12-09', null, '');
    auEnthaelt('Der Tag ist vorbei, die Eltern sehen ihn nicht mehr.', $html);
    gleich(false, strpos($html, 'Das sehen die Eltern'));
});

// ------------------------------------------------------- Fünfte Runde

test('Link-Karte: hat morgen eine eigene Mail, steht ihr Stand da, auch wenn der Link derselbe ist, und lässt sich nochmal senden', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $mo = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    $seite = static fn (): string => auAnsicht($nb, '2026-12-07 15:05')->adminTag('2026-12-07', '2026-12-07', null, MAIL_ADRESSE_APP);
    $mit->fehler = new MailFehler('Keine Verbindung zum Server');
    $nb->morgenAuchRot($mo, zeit('2026-12-07 15:00'));
    auEnthaelt('Mail für morgen, Dienstag, 8. Dezember 2026', $seite());
    auEnthaelt('Keine Verbindung zum Server', $seite());
    auEnthaelt('name="link_datum" value="2026-12-08"', $seite());
    // Eine Mail für beide Tage: nur ein Kasten.
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-08', 'U3', 1, zeit('2026-12-07 07:00'));
    gleich(false, strpos(auAnsicht($nb, '2026-12-07 07:05')->adminTag('2026-12-07', '2026-12-07', null, MAIL_ADRESSE_APP), 'Mail für morgen'));
});

test('Fragen und Antworten ohne sichere Plätze: nichts vom Zähler und vom Los beim Auslösen', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 1, 0, 0);
    $seite = static fn (): string => auAnsicht($nb, '2026-12-07 07:00')->eltern('/', '2026-12-07', '2026-12-07', [], [], null);
    auEnthaelt('Was passiert bei Gleichstand?', $seite());
    auEnthaelt('ohne dass du schnell sein musst', $seite());
    foreach (['U3', 'UE3'] as $bereich) {
        $nb->setzeSicherePlaetze($bereich, 0);
    }
    foreach (['Was passiert bei Gleichstand?', 'ohne dass du schnell sein musst', 'gehen an die Kinder, die bisher am seltensten'] as $satz) {
        gleich(false, strpos($seite(), $satz), $satz);
    }
    auEnthaelt('Zurzeit wird beim Auslösen kein Platz vergeben.', $seite());
});

test('Mail: vor dem Verschlüsseln darf nichts mehr ungelesen sein', function (): void {
    [$a, $b] = (array) stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    fwrite($b, "220 los\r\n");
    fgets($a);
    Mail::nichtsUngelesen($a);
    fwrite($b, "220 los\r\n250 untergeschoben\r\n");
    fgets($a);
    try {
        Mail::nichtsUngelesen($a);
    } catch (MailFehler $e) {
        return;
    }
    throw new Fehlschlag('Untergeschobene Zeilen fallen nicht auf');
});

test('Link: Mo und Di rot, Mo aufgehoben: der Link aus der Mail gilt am Di weiter, auch wenn es für Di schon einen eigenen gab', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $mo = $nb->elternLink('2026-12-07', zeit('2026-12-07 06:55'));
    $di = $nb->elternLink('2026-12-08', zeit('2026-12-07 06:55'));
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-08', 'U3', 1, zeit('2026-12-07 07:00'));
    gleich($mo, $nb->elternLink('2026-12-08', zeit('2026-12-07 07:01')), 'Gezeigt und gemailt wird der vom Montag');
    $geraet = $nb->elternZugang('2026-12-07');
    $nb->tagLoeschen((int) $nb->tag('2026-12-07', 'U3')['id'], zeit('2026-12-07 08:00'));
    wahr($nb->elternLinkPruefen($mo, zeit('2026-12-08 07:00')) !== null, 'Link');
    wahr($nb->elternZugangGilt($geraet, zeit('2026-12-08 07:00')) !== null, 'Gerät');
    gleich($mo, $nb->elternLink('2026-12-08', zeit('2026-12-08 07:00')), 'Die Leitung sieht denselben');
    wahr($nb->elternLinkPruefen($di, zeit('2026-12-08 07:00')) !== null, 'Der eigene von Di gilt auch weiter: auch er kann verschickt sein');
    gleich(null, $nb->elternLinkPruefen($di, zeit('2026-12-09 07:00')));
    gleich(null, $nb->elternLinkPruefen($mo, zeit('2026-12-09 07:00')), 'nie länger als vorher');
});

test('Verlauf: ist das andere Kind eines Tauschs gelöscht, bleibt die Zeile des Tauschs sichtbar', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $mo = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-04 09:00'));
    $di = $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-04 09:01'));
    [$a, $b] = [mitPlatz($nb, $mo)[0], mitPlatz($nb, $di)[0]];
    $nb->tauschAnnehmen($nb->tauschAnbieten($mo, $a, $di, $b, zeit('2026-12-04 10:00')), [$b], zeit('2026-12-04 10:01'));
    $nb->sperren($mo, zeit('2026-12-08 09:00'));
    $nb->sperren($di, zeit('2026-12-08 09:00'));
    $kind = (array) $nb->kind($a);
    $nb->kindAendern($a, (string) $kind['vorname'], '', (int) $kind['gruppe_id'], false);
    $nb->kindLoeschen($a);
    auEnthaelt('Platz getauscht', auAnsicht($nb, '2026-12-08 10:00')->adminTag('2026-12-07', '2026-12-08', null, ''));
});

test('„Platz geben“ nach einem Tausch gibt einen Notplatz: der sichere Platz ist beim anderen Kind', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $nb->setzeSicherePlaetze('U3', 1);
    $mo = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-04 09:00'));
    $di = $nb->ausloesen('2026-12-08', 'U3', 2, zeit('2026-12-04 09:01'));
    [$a, $b] = [mitPlatz($nb, $mo)[0], mitPlatz($nb, $di)[0]];
    $nb->tauschAnnehmen($nb->tauschAnbieten($mo, $a, $di, $b, zeit('2026-12-04 10:00')), [$b], zeit('2026-12-04 10:01'));
    $nb->schritt($mo, $a, 'notplatz', 'leitung', zeit('2026-12-04 11:00'));
    gleich([[$b], [$a]], [mitPlatz($nb, $mo, 'sicher'), mitPlatz($nb, $mo, 'not')]);
});

test('Mail: bricht das Senden ab und ist der erste Tag dann vorbei, geht sie für die übrigen roten Tage raus', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->setze('mail_gesendet', (string) json_encode(['2026-12-07' => ['zeit' => '2026-12-07 07:00:00', 'bis' => '2026-12-09', 'an' => ['eltern' => 'sendet', 'team' => 'sendet'], 'fehler' => '']]));
    $mit->gesendet = [];
    $nb->schliessen(zeit('2026-12-08 04:10'));
    gleich(['Notbetreuung 08.12. bis 09.12.2026', 'Notbetreuung 08.12. bis 09.12.2026'], array_column($mit->gesendet, 'betreff'));
});

test('Im August wieder geöffneter alter Tag: die Abwesenheit bleibt, bis auch er gelöscht ist', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 2, 0, 0)['eulen'][0];
    $nb->abwesenheitAnlegen($kind, '2027-07-23', '2027-07-23');
    $tagId = $nb->ausloesen('2027-07-23', 'U3', 1, zeit('2027-07-23 07:00'));
    $nb->schliessen(zeit('2027-07-23 19:00'));
    $nb->wiederOeffnen($tagId, zeit('2027-08-06 19:00'));
    $nb->schliessen(zeit('2027-08-07 04:10'));
    gleich('offen', $nb->tagNachId($tagId)['status']);
    wahr(isset($nb->abwesendAm('2027-07-23')[$kind]), 'Noch abwesend');
    $nb->schliessen(zeit('2027-08-07 18:01'));
    $nb->schliessen(zeit('2027-08-08 04:10'));
    gleich([null, []], [$nb->tagNachId($tagId), $nb->abwesendAm('2027-07-23')]);
});

// ------------------------------------------------------- Zweiter Durchgang, Runde 1

test('Rot aufheben nach einem Tausch: ein Tag, der schon vorbei ist, bleibt, wie er war, mit seiner Zählung', function (): void {
    foreach (['2026-12-08 08:00', '2026-12-07 19:00'] as $wann) {
        $nb = neueApp();
        beispielKinder($nb, 2, 0, 0);
        $mo = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-04 09:00'));
        $mi = $nb->ausloesen('2026-12-09', 'U3', 1, zeit('2026-12-04 09:01'));
        [$a, $b] = [mitPlatz($nb, $mo)[0], mitPlatz($nb, $mi)[0]];
        $nb->tauschAnnehmen($nb->tauschAnbieten($mo, $a, $mi, $b, zeit('2026-12-04 10:00')), [$b], zeit('2026-12-04 10:01'));
        $nb->schliessen(zeit('2026-12-07 18:30'));
        $vorher = [mitPlatz($nb, $mo), zaehler($nb, $a), zaehler($nb, $b)];
        gleich([$b], $vorher[0], 'Am Montag war das andere Kind da');
        $seite = auAnsicht($nb, $wann)->adminTag('2026-12-09', substr($wann, 0, 10), null, '');
        auEnthaelt('Ein Tausch mit Mo, 07.12. bleibt dort bestehen, weil der Tag schon vorbei ist.', $seite);
        $nb->tagLoeschen($mi, zeit($wann));
        gleich($vorher, [mitPlatz($nb, $mo), zaehler($nb, $a), zaehler($nb, $b)], $wann);
    }
});

test('Import: ein unsichtbares Zeichen (BOM) vor der ersten Überschrift stört nicht', function (): void {
    $nb = neueApp();
    $ergebnis = $nb->importieren("\u{FEFF}## Eulen (U3)\nAnna\n");
    gleich([1, []], [$ergebnis['neu'], $ergebnis['fehler']]);
});

test('Link: heute versehentlich rot und wieder aufgehoben: der schon verschickte Link von morgen gilt weiter, der von heute auch', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $mi = $nb->elternLink('2026-12-09', zeit('2026-12-08 07:00'));
    $di = $nb->elternLink('2026-12-08', zeit('2026-12-08 07:00'));
    $nb->ausloesen('2026-12-09', 'U3', 1, zeit('2026-12-08 07:01'));
    $geraet = $nb->elternZugang('2026-12-09');
    $tagId = $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-08 07:05'));
    $nb->tagLoeschen($tagId, zeit('2026-12-08 07:10'));
    foreach (['2026-12-08 07:11', '2026-12-09 07:00'] as $wann) {
        gleich(true, $nb->elternLinkPruefen($mi, zeit($wann)) !== null, 'Link von Mi, ' . $wann);
        gleich(true, $nb->elternLinkPruefen($di, zeit($wann)) !== null, 'Link von Di, ' . $wann);
        gleich('2026-12-09', $nb->elternZugangGilt($geraet, zeit($wann)), 'Gerät, ' . $wann);
    }
    foreach ([$mi, $di] as $code) {
        gleich(null, $nb->elternLinkPruefen($code, zeit('2026-12-10 00:00')), 'nie länger als vorher');
    }
    // „Link erneuern“ ersetzt beide, am Di (die Karte zeigt nur noch einen Link) und am Mi.
    $links = $nb->einstellung('eltern_links');
    foreach (['2026-12-08', '2026-12-09'] as $tag) {
        $nb->setze('eltern_links', $links);
        $neu = $nb->elternLinkErneuern($tag, zeit($tag . ' 08:00'));
        foreach ([$tag . ' 08:01', '2026-12-09 09:00'] as $wann) {
            gleich([null, null], [$nb->elternLinkPruefen($mi, zeit($wann)), $nb->elternLinkPruefen($di, zeit($wann))], $wann);
            gleich(null, $nb->elternZugangGilt($geraet, zeit($wann)));
            wahr($nb->elternLinkPruefen($neu, zeit($wann)) !== null);
        }
        gleich($neu, $nb->elternLink('2026-12-09', zeit('2026-12-09 09:00')));
    }
});

test('Mail: ist in einer wartenden Woche ein Tag in der Mitte aufgehoben, bekommt jeder Teil seine eigene Mail mit einem Link, der dort gilt', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-11', 'U3', 1, zeit('2026-12-02 09:00'));
    $nb->tagLoeschen((int) $nb->tag('2026-12-09', 'U3')['id'], zeit('2026-12-03 09:00'));
    $nb->schliessen(zeit('2026-12-06 04:10'));
    $betreffs = array_values(array_unique(array_column($mit->gesendet, 'betreff')));
    gleich(['Notbetreuung 07.12. bis 08.12.2026'], $betreffs);
    $mit->gesendet = [];
    $nb->schliessen(zeit('2026-12-08 04:10'));
    gleich([], $mit->gesendet, 'Noch nicht: der Link für Do entsteht am Mi');
    $nb->schliessen(zeit('2026-12-09 04:10'));
    gleich(['Notbetreuung 10.12. bis 11.12.2026', 'Notbetreuung 10.12. bis 11.12.2026'], array_column($mit->gesendet, 'betreff'));
    preg_match('~/l/([0-9A-Z-]+)~', implode("\n", array_column($mit->gesendet, 'text')), $m);
    wahr($nb->elternLinkPruefen($m[1], zeit('2026-12-11 09:00')) !== null, 'Der Link gilt bis Fr');
    $mit->gesendet = [];
    $nb->schliessen(zeit('2026-12-10 04:10'));
    gleich([], $mit->gesendet, 'Keine doppelt');
});

test('Mail: brach das Senden nach dem ersten Verteiler ab, geht sie nur noch an den zweiten; der erste bleibt „gesendet“', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->setze('mail_gesendet', (string) json_encode([
        '2026-12-07' => ['zeit' => '2026-12-07 07:00:00', 'bis' => '2026-12-07', 'an' => ['eltern' => 'gesendet', 'team' => 'sendet'], 'fehler' => ''],
    ]));
    $mit->gesendet = [];
    $nb->schliessen(zeit('2026-12-07 09:00'));
    gleich([MAIL_TEAM], array_column($mit->gesendet, 'an'));
    gleich(['eltern' => 'gesendet', 'team' => 'gesendet'], $nb->mailStandAm('2026-12-07')['an']);
});

test('Mail: hat eine andere Mail die Tage vor der Lücke schon abgedeckt, geht nur noch die für den Rest raus', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-09', '2026-12-14', 'U3', 1, zeit('2026-12-04 09:00'));
    $nb->tagLoeschen((int) $nb->tag('2026-12-11', 'U3')['id'], zeit('2026-12-04 09:01'));
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-10', 'UE3', 1, zeit('2026-12-04 09:02'));
    for ($d = '2026-12-04'; $d <= '2026-12-14'; $d = nb_tag_weiter($d, 1)) {
        $nb->schliessen(zeit($d . ' 10:00'));
    }
    gleich(['Notbetreuung 08.12. bis 10.12.2026', 'Notbetreuung 08.12. bis 10.12.2026', 'Notbetreuung 14.12.2026', 'Notbetreuung 14.12.2026'],
        array_column($mit->gesendet, 'betreff'));
});

test('Mail: „Nochmal senden“ nach einem Fehler nennt keinen aufgehobenen Tag, auch wenn der nächste schon eine eigene Mail hat', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    $eintrag = ['zeit' => '2026-12-07 07:00:00', 'fehler' => ''];
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-09', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->setze('mail_gesendet', (string) json_encode([
        '2026-12-07' => ['bis' => '2026-12-09', 'an' => ['eltern' => 'fehler', 'team' => 'fehler'], 'fehler' => 'weg'] + $eintrag,
        '2026-12-08' => ['bis' => '2026-12-08', 'an' => ['eltern' => 'gesendet', 'team' => 'gesendet']] + $eintrag,
    ]));
    $mit->gesendet = [];
    $nb->mailNochmal('2026-12-09', zeit('2026-12-08 08:00'));
    gleich(['Notbetreuung 09.12.2026', 'Notbetreuung 09.12.2026'], array_column($mit->gesendet, 'betreff'));
});

test('Mail: nach einem Fehler und einer Lücke nennt „Nochmal senden“ nur die Tage bis zur Lücke, der Rest wartet auf seinen Vortag', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    foreach (['2026-12-07', '2026-12-08', '2026-12-10', '2026-12-11'] as $d) {
        $nb->ausloesen($d, 'U3', 1, zeit('2026-12-07 07:00'));
    }
    $nb->setze('mail_gesendet', (string) json_encode([
        '2026-12-07' => ['zeit' => '2026-12-07 07:00:00', 'bis' => '2026-12-11', 'an' => ['eltern' => 'fehler', 'team' => 'fehler'], 'fehler' => 'weg'],
    ]));
    $mit->gesendet = [];
    $nb->mailNochmal('2026-12-07', zeit('2026-12-07 08:00'));
    gleich(['Notbetreuung 07.12. bis 08.12.2026'], array_values(array_unique(array_column($mit->gesendet, 'betreff'))));
    $mit->gesendet = [];
    $nb->schliessen(zeit('2026-12-09 04:10'));
    gleich(['Notbetreuung 10.12. bis 11.12.2026'], array_values(array_unique(array_column($mit->gesendet, 'betreff'))));
});

test('Zählung: ein abgegebener Platz von vor dem Wechsel des Bereichs ändert den Zähler auch danach nicht', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 2, 0, 2);
    $kind = $ids['eulen'][0];
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    $nb->schritt($tagId, $kind, 'abgabe', 'eltern', zeit('2026-12-07 08:00'));
    $nb->schliessen(zeit('2026-12-07 18:30'));
    $k = (array) $nb->kind($kind);
    $gruppeUe3 = (int) $nb->kind($ids['fuechse'][0])['gruppe_id'];
    $nb->kindAendern($kind, (string) $k['vorname'], '', $gruppeUe3, true);
    $nb->kindAendern($kind, (string) $k['vorname'], '', (int) $k['gruppe_id'], true);
    $vorher = zaehler($nb, $kind);
    $nb->schritt($tagId, $kind, 'notplatz', 'leitung', zeit('2026-12-08 08:00'));
    gleich($vorher, zaehler($nb, $kind));
});

test('Seite „Tag“: „Rot aufheben“ verspricht kein Grün, solange der andere Bereich rot ist', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 2);
    $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->ausloesen('2026-12-07', 'UE3', 1, zeit('2026-12-07 07:00'));
    $seite = auAnsicht($nb, '2026-12-07 08:00')->adminTag('2026-12-07', '2026-12-07', null, '');
    auEnthaelt('Die Eltern sehen danach weiter Rot, weil Ü3 noch rot ist.', $seite);
    auEnthaelt('Die Eltern sehen danach weiter Rot, weil U3 noch rot ist.', $seite);
    gleich(false, strpos($seite, 'wieder Grün'));
    // Nur ein späterer Tag bleibt wegen des anderen Bereichs rot.
    $nb->ausloesen('2026-12-09', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->ausloesen('2026-12-10', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->ausloesen('2026-12-10', 'UE3', 1, zeit('2026-12-07 07:00'));
    $seite = auAnsicht($nb, '2026-12-07 08:00')->adminTag('2026-12-09', '2026-12-07', null, '');
    auEnthaelt('wieder Grün (oder Gelb, wenn es eingeschaltet ist). Weiter Rot, weil Ü3 noch rot ist: 10.12.', $seite);
});

test('Seite „Tag“ ohne sichere Plätze: kein Fenster verspricht sichere Plätze', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 2);
    $nb->setzeSicherePlaetze('U3', 0);
    $nb->setzeSicherePlaetze('UE3', 0);
    $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    $seite = auAnsicht($nb, '2026-12-07 08:00')->adminTag('2026-12-07', '2026-12-07', null, '');
    auEnthaelt('id="morgen-', $seite);
    gleich(false, strpos($seite, 'Die sicheren Plätze werden sofort'));
});

test('Seite „Tag“: kommende rote Tage stehen nicht unter „Letzte Tage“; die Karte zum Link nennt keine Bedingung, die nicht gilt', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 2);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 1, zeit('2026-12-07 07:00'));
    $seite = auAnsicht($nb, '2026-12-07 08:00')->adminTag('2026-12-07', '2026-12-07', null, 'https://kita.example');
    preg_match('/Kommende rote Tage: (.*?)<\/p>/', $seite, $m);
    gleich('08.12.2026 · 09.12.2026', strip_tags($m[1] ?? ''));
    preg_match('/Letzte Tage: (.*?)<\/p>/', $seite, $m);
    gleich('07.12.2026', strip_tags($m[1] ?? ''));
    auEnthaelt('Gilt bis Mi, 09.12., 24 Uhr; morgen ist es derselbe Link.', $seite);
});

test('Eltern-Seite: „belegt“ zählt auch den Platz eines Kindes, das danach den Bereich gewechselt hat', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb, 3, 0, 2);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-07 07:00'));
    $nb->sperren($tagId, zeit('2026-12-07 08:00'));
    $k = (array) $nb->kind($ids['eulen'][0]);
    $nb->kindAendern((int) $k['id'], (string) $k['vorname'], '', (int) $nb->kind($ids['fuechse'][0])['gruppe_id'], true);
    $liste = new ReflectionMethod(Ansicht::class, 'elternListe');
    auEnthaelt('3 Plätze · 3 belegt · <strong>0 frei', $liste->invoke(auAnsicht($nb, '2026-12-07 09:00'), 'U3', $nb->uebersicht((array) $nb->tagNachId($tagId)), []));
});

test('Seiten: eine lange Meldung verliert weder ihren Schluss noch halbe Zeichen; Enter im Formular zum Auslösen sagt, dass „rot“ fehlt', function (): void {
    auHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    $app = new SeitenApp($cgi);
    $app->anmelden('l');
    $heute = nb_jetzt()->format('Y-m-d');
    $felder = ['seite' => 'tag', 'datum' => $heute];
    // Die Eingabetaste nimmt den ersten Knopf des Formulars: er schickt ohne die Prüfung des Browsers ab, ausgelöst wird nichts.
    $seite = $app->anfrage('l', 'GET', '/admin?seite=tag')['text'];
    gleich(2, preg_match_all('~<form[^>]*>(?:<input type="hidden"[^>]*>)*<button type="submit" formnovalidate hidden>~', $seite));
    $text = $app->schicken('l', '/admin?seite=tag', $felder + ['aktion' => 'ausloesen', 'bereich' => 'U3', 'plaetze' => '3', 'bestaetigung' => ''])['text'];
    auEnthaelt('Zum Auslösen tippe rot in das Feld. Ausgelöst ist noch nichts.', $text);

    $nb = $app->nb();
    $gruppe = $nb->gruppeAnlegen('Käfer', 'U3');
    for ($i = 0; $i < 45; $i++) {
        $nb->kindAnlegen(str_repeat('ü', 14 + $i % 2) . $i, '', $gruppe);
    }
    $nb->setzeSicherePlaetze('U3', 45);
    $tagId = $nb->ausloesen($heute, 'U3', 45, new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')));
    $text = $app->schicken('l', '/admin?seite=tag', $felder + ['aktion' => 'plaetze', 'tag_id' => (string) $tagId, 'plaetze' => '1',
        'lage' => $nb->reduzierPlan($tagId, 1)['lage']])['text'];
    wahr(preg_match('//u', $text) === 1, 'Gültiges UTF-8');
    wahr(preg_match('~Den Platz verloren haben: ([^<]*) und (\d+) weitere\. Im Verlauf kannst du das als Ganzes zurücknehmen\.</p>~u', $text, $m) === 1, 'Meldung');
    gleich(44, substr_count($m[1], ', ') + 1 + (int) $m[2]);
});

test('Verlauf der Technik: Datensicherung und neues Passwort der Leitung bleiben sichtbar, auch nach vielen anderen Schritten', function (): void {
    $nb = neueApp();
    $nb->technikVermerken('sicherung', zeit('2026-12-07 07:00'));
    $nb->technikVermerken('leitung_passwort', zeit('2026-12-07 07:01'));
    for ($i = 0; $i < 2 * Notbetreuung::TECHNIK_VERLAUF_MAX + 5; $i++) {
        $nb->technikVermerken('farben_zurueck', zeit('2026-12-07 08:00'));
    }
    $zahl = array_count_values(array_column($nb->technikVerlauf(1000), 'was'));
    gleich([1, 1, Notbetreuung::TECHNIK_VERLAUF_MAX], [$zahl['sicherung'] ?? 0, $zahl['leitung_passwort'] ?? 0, $zahl['farben_zurueck']]);
    auEnthaelt('Datensicherung durch die Technik', auAnsicht($nb, '2026-12-07 09:00')->adminEinstellungen('', null));
});

test('Seite der Technik: auch dort ist das Ändern des eigenen Passworts je Adresse gebremst', function (): void {
    auHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    $app = new SeitenApp($cgi);
    $alt = 'fluss-turm-gabel-99';
    $app->nb()->setzeTechnikPasswort($alt);
    $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => $alt]);
    for ($i = 0; $i < 8; $i++) {
        $neu = 'birne-lampe-kreide-' . $i;
        $text = $app->schicken('t', '/technik', ['aktion' => 'technik_passwort', 'alt' => $alt, 'neu' => $neu, 'neu2' => $neu])['text'];
        if (strpos($text, 'Das Passwort der Technik ist geändert.') === false) {
            break;
        }
        $alt = $neu;
    }
    auEnthaelt(Web::PASSWORT_GEBREMST_SATZ, $text);
    wahr($i > 0 && $i <= 5, 'Höchstens fünf Änderungen in einer Viertelstunde, waren ' . $i);
});

// ------------------------------------------------------- Zweiter Durchgang, Runde 2

test('Link: stehen zwei Links unter einem Tag, gehören Siegel und Ablauf des Geräts zu dem, der geöffnet wurde; die Warnung nennt den spätesten Tag', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $a = $nb->elternLink('2026-12-07', zeit('2026-12-07 07:00'));
    $b = $nb->elternLink('2026-12-08', zeit('2026-12-07 07:00'));
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-10', 'U3', 1, zeit('2026-12-07 07:01'));
    $nb->tagLoeschen((int) $nb->tag('2026-12-09', 'U3')['id'], zeit('2026-12-07 07:02'));
    $nb->tagLoeschen($nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:03')), zeit('2026-12-07 07:04'));
    foreach ([$b => '2026-12-10', $a => '2026-12-08'] as $code => $bis) {
        $tag = (string) $nb->elternLinkPruefen((string) $code, zeit('2026-12-08 07:00'));
        gleich($bis, $nb->elternLinkGiltBis($tag, (string) $code));
        $geraet = $nb->elternZugang($tag, (string) $code);
        gleich($bis, $nb->elternZugangBis($geraet, zeit('2026-12-08 07:00')));
        gleich($bis === '2026-12-10', $nb->elternZugangGilt($geraet, zeit('2026-12-10 08:00')) !== null, 'Am Do');
    }
    // „Link erneuern“ am Mo ersetzt beide: die Warnung nennt Do.
    gleich('2026-12-10', $nb->elternLinkErneuernTrifftBis('2026-12-07', zeit('2026-12-07 08:00')));
    auEnthaelt('auch nicht für die roten Tage bis Do, 10.12.', auAnsicht($nb, '2026-12-07 08:00')->adminTag('2026-12-07', '2026-12-07', null, 'https://kita.example'));
    $nb->elternLinkErneuern('2026-12-07', zeit('2026-12-07 08:00'));
    gleich(null, $nb->elternLinkPruefen($b, zeit('2026-12-10 08:00')));

    // Die Strecke ist nach vorne gewachsen, und ihr zweiter Link ist weitergewandert: auch dessen letzter Tag zählt.
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $nb->elternLink('2026-12-07', zeit('2026-12-07 07:00'));
    $zwei = $nb->elternLink('2026-12-08', zeit('2026-12-07 07:00'));
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-17', 'U3', 1, zeit('2026-12-07 07:01'));
    $nb->tagLoeschen((int) $nb->tag('2026-12-11', 'U3')['id'], zeit('2026-12-07 07:02'));
    $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:03'));
    gleich('2026-12-17', $nb->elternLinkErneuernTrifftBis('2026-12-07', zeit('2026-12-07 08:00')));
    $nb->elternLinkErneuern('2026-12-07', zeit('2026-12-07 08:00'));
    gleich(null, $nb->elternLinkPruefen($zwei, zeit('2026-12-16 08:00')));
});

test('Mail: wird ein aufgehobener Tag wieder rot, nachdem der Link aus der Mail abgelaufen ist, geht eine neue Mail raus; sonst nicht', function (): void {
    auHilfen();
    // Weit auseinander: neu ausgelöst am Vorabend.
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-18', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-08', 'U3')['id'], zeit('2026-12-07 15:00'));
    $nb->schliessen(zeit('2026-12-07 18:30'));
    $mit->gesendet = [];
    $nb->ausloesen('2026-12-15', 'U3', 1, zeit('2026-12-14 17:00'));
    gleich([MAIL_ELTERN, MAIL_TEAM], array_column($mit->gesendet, 'an'));
    gleich(['Notbetreuung 15.12.2026'], array_values(array_unique(array_column($mit->gesendet, 'betreff'))));
    preg_match('~/l/([0-9A-Z-]+)~', implode("\n", array_column($mit->gesendet, 'text')), $m);
    wahr($nb->elternLinkPruefen($m[1], zeit('2026-12-15 08:00')) !== null);
    // Der andere Bereich am selben Tag: keine zweite Mail, auch nach „Link erneuern“ nicht.
    $mit->gesendet = [];
    $nb->elternLinkErneuern('2026-12-15', zeit('2026-12-14 17:10'));
    $nb->ausloesen('2026-12-15', 'UE3', 1, zeit('2026-12-14 17:11'));
    gleich([], $mit->gesendet);

    // Liegt der Tag weiter weg, wartet die neue Mail auf den Vortag.
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-18', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->rotAufhebenAb((int) $nb->tag('2026-12-08', 'U3')['id'], zeit('2026-12-07 15:00'));
    $nb->ausloesen('2026-12-15', 'U3', 1, zeit('2026-12-08 09:00'));
    $mit->gesendet = [];
    $nb->schliessen(zeit('2026-12-13 04:10'));
    gleich([], $mit->gesendet);
    $nb->schliessen(zeit('2026-12-14 04:10'));
    gleich([MAIL_ELTERN, MAIL_TEAM], array_column($mit->gesendet, 'an'));

    // Der Link ist beim Aufheben auf den nächsten roten Tag gewandert und gilt weiter: keine zweite, auch am Tag danach.
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-08', '2026-12-11', 'U3', 1, zeit('2026-12-07 09:00'));
    $nb->tagLoeschen((int) $nb->tag('2026-12-08', 'U3')['id'], zeit('2026-12-07 10:00'));
    $mit->gesendet = [];
    $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-08 06:31'));
    $nb->ausloesen('2026-12-10', 'UE3', 1, zeit('2026-12-09 08:00'));
    gleich([], $mit->gesendet);

    // Gleich wieder rot: der Link aus der Mail gilt noch, keine zweite.
    $nb = mailApp(true, true, $mit);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 1, zeit('2026-12-07 07:00'));
    $nb->tagLoeschen((int) $nb->tag('2026-12-08', 'U3')['id'], zeit('2026-12-07 08:00'));
    $mit->gesendet = [];
    $nb->ausloesen('2026-12-08', 'U3', 1, zeit('2026-12-07 08:05'));
    gleich([], $mit->gesendet);
});

test('Mail: nach einem Fehler und einer Lücke bekommt auch ein inzwischen eingetragener Verteiler jeden Teil', function (): void {
    auHilfen();
    $nb = mailApp(true, true, $mit);
    foreach (['2026-12-07', '2026-12-08', '2026-12-10', '2026-12-11'] as $d) {
        $nb->ausloesen($d, 'U3', 1, zeit('2026-12-07 07:00'));
    }
    $nb->setze('mail_gesendet', (string) json_encode([
        '2026-12-07' => ['zeit' => '2026-12-07 07:00:00', 'bis' => '2026-12-11', 'an' => ['eltern' => 'fehler'], 'fehler' => 'weg'],
    ]));
    $mit->gesendet = [];
    $nb->ausloesen('2026-12-07', 'UE3', 1, zeit('2026-12-07 08:00'));
    $nb->schliessen(zeit('2026-12-09 04:10'));
    gleich([MAIL_ELTERN . ' Notbetreuung 07.12. bis 08.12.2026', MAIL_TEAM . ' Notbetreuung 07.12. bis 08.12.2026',
        MAIL_ELTERN . ' Notbetreuung 10.12. bis 11.12.2026', MAIL_TEAM . ' Notbetreuung 10.12. bis 11.12.2026'],
        array_map(static fn (array $g): string => $g['an'] . ' ' . $g['betreff'], $mit->gesendet));
});

test('Sichere Plätze gesenkt, während ein Platz abgegeben ist: „wieder nehmen“ gibt einen Notplatz; „Rückgängig“ geht weiter Schritt für Schritt zurück', function (): void {
    $lage = static function (): array {
        $nb = neueApp();
        beispielKinder($nb, 8, 0, 0);
        $nb->setzeSicherePlaetze('U3', 4);
        $tagId = $nb->ausloesen('2026-12-07', 'U3', 6, zeit('2026-12-07 07:00'));
        $a = mitPlatz($nb, $tagId, 'sicher')[0];
        foreach (['abgabe', 'notplatz', 'abgabe'] as $i => $was) {
            $nb->schritt($tagId, $a, $was, 'eltern', zeit('2026-12-07 07:1' . $i));
        }
        $nb->sicherAendern($tagId, 2, $nb->sicherPlan($tagId, 2)['lage'], zeit('2026-12-07 07:20'));
        return [$nb, $tagId, $a];
    };
    [$nb, $tagId, $a] = $lage();
    $nb->schritt($tagId, $a, 'notplatz', 'eltern', zeit('2026-12-07 07:30'));
    gleich(2, count(mitPlatz($nb, $tagId, 'sicher')));
    wahr(in_array($a, mitPlatz($nb, $tagId, 'not'), true));

    [$nb, $tagId, $a] = $lage();
    $schritte = array_values(array_filter($nb->verlauf($tagId), static fn (array $e): bool => (int) $e['kind_id'] === $a));
    gleich(3, count($schritte));
    foreach ($schritte as $schritt) { // der neueste zuerst
        $nb->zurueck((int) $schritt['id'], 'leitung', [], zeit('2026-12-07 07:30'));
    }
    wahr(in_array($a, mitPlatz($nb, $tagId, 'sicher'), true), 'Genau wie nach dem Auslösen');
});

test('Rot aufheben von einer veralteten Seite: der neu ausgelöste Tag bleibt rot, und die App sagt es', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $alt = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-04 09:00'));
    $nb->tagLoeschen($alt, zeit('2026-12-04 09:01'));
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-04 09:02'));
    auEnthaelt('Den Tag gibt es nicht mehr. Lade die Seite bitte neu.', wirft(static function () use ($nb, $alt): void {
        $nb->tagLoeschen($alt, zeit('2026-12-04 09:03'));
    }));
});

test('Texte: Hilfe zur Mail nennt nur eingetragene Verteiler; Eltern-Passwort kommt nach dem Link; ohne Liste verspricht die Technik keine', function (): void {
    auHilfen();
    foreach ([[MAIL_ELTERN, '', 'geht die Mail von selbst an die Eltern, den Link'], ['', MAIL_TEAM, 'geht die Mail von selbst an das Team, ohne den Link: den schickst du den Eltern selbst']] as [$eltern, $team, $satz]) {
        $nb = mailApp();
        $nb->setzeMailLeitung('Kita', MAIL_ABSENDER, $eltern, $team, Mail::TEXT_VORGABE, Mail::ABBINDER_VORGABE, zeit('2026-12-01 09:02'));
        auEnthaelt($satz, auAnsicht($nb, '2026-12-07 08:00')->hilfeTexte()['mail_tag'][1][0]);
    }
    auEnthaelt('fragt die Eltern-Seite nach dem Öffnen des Links noch nach diesem Passwort', auAnsicht($nb, '2026-12-07 08:00')->adminEinstellungen('', null));
    $nb->setzeElternPasswort(true, 'birne-lampe-kreide');
    $nb->setzeNamenVerstecken(true);
    $stand = ['version' => '1', 'eingespielt' => '', 'datenbank_stand' => 7, 'php' => '8', 'groesse' => 1, 'geschlossen' => null, 'fehler' => []];
    auEnthaelt('Die Zahlen (keine Namen) sehen die Eltern erst nach dem Link und dem Eltern-Passwort.', auAnsicht($nb, '2026-12-07 08:00')->technik($stand, '', null));
});

test('Seiten: was abgelehnt wird, muss niemand noch einmal tippen (Mail der Leitung und der Technik, Kommentar der Eltern)', function (): void {
    auHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    $app = new SeitenApp($cgi);
    // Abgelehnt: die Seite kommt gleich als Antwort, ohne Weiterleitung.
    $ablehnen = static function (string $geraet, string $adresse, array $felder) use ($app): array {
        $antwort = $app->anfrage($geraet, 'POST', $adresse, $felder + ['schutz' => $app->schutz($geraet, $adresse)]);
        gleich(200, $antwort['status']);
        return $antwort;
    };
    $app->anmelden('l');
    $nb = $app->nb();
    $jetzt = nb_jetzt();
    $heute = $jetzt->format('Y-m-d');
    beispielKinder($nb, 2, 0, 0);
    $nb->ausloesen($heute, 'U3', 1, $jetzt);
    $nb->setzeMailServer(MAIL_SERVER, '587', 'starttls', '', '', false, $jetzt);

    $text = $ablehnen('l', '/admin?seite=einstellungen', ['aktion' => 'mail', 'seite' => 'einstellungen', 'name' => 'Kita <X>', 'absender' => 'kita@example.org',
        'eltern' => 'eltern@example.org', 'team' => 'team@example', 'text' => 'Mein langer Text', 'abbinder' => 'Mein Gruß'])['text'];
    foreach (['value="Kita &lt;X&gt;"', 'value="kita@example.org"', 'value="eltern@example.org"', 'value="team@example"', '>Mein langer Text</textarea>', '>Mein Gruß</textarea>', 'class="meldung fehler"'] as $steht) {
        auEnthaelt($steht, $text);
    }
    gleich('', $nb->mailAbsender(), 'Gespeichert ist nichts');

    $nb->setzeMailLeitung('', MAIL_ABSENDER, MAIL_ELTERN, '', Mail::TEXT_VORGABE, '', $jetzt);
    $text = $ablehnen('l', '/admin?seite=tag', ['aktion' => 'mail_nochmal', 'seite' => 'tag', 'datum' => $heute, 'link_datum' => $heute, 'text' => 'Nur heute {link}', 'nur_speichern' => '1'])['text'];
    gleich(1, substr_count($text, '>Nur heute {link}</textarea>'));

    $nb->setzeTechnikPasswort('fluss-turm-gabel-99');
    $app->schicken('t', '/technik', ['aktion' => 'login', 'passwort' => 'fluss-turm-gabel-99']);
    $text = $ablehnen('t', '/technik', ['aktion' => 'mail_server', 'server' => 'smtp.neu.example', 'port' => '465', 'art' => 'tls', 'benutzer' => "ü\u{0001}ser", 'passwort' => 'geheim-geheim'])['text'];
    auEnthaelt('value="smtp.neu.example"', $text);
    auEnthaelt('value="465"', $text);
    auEnthaelt('<option value="tls" selected>', $text);
    gleich(false, strpos($text, 'geheim-geheim'), 'Das Passwort steht nie auf der Seite');
    auEnthaelt('Gib auch das Passwort bitte noch einmal ein.', $text);

    $app->nb()->setze('eltern_passwort_an', '');
    $link = $app->link();
    $app->anfrage('e', 'GET', $link);
    $app->schicken('e', '/', ['aktion' => 'wahl', 'kinder' => [(string) $nb->kinder()[0]['id']]]);
    for ($i = 0; $i < 25; $i++) {
        $text = $app->schicken('e', '/', ['aktion' => 'kommentar', 'datum' => $heute, 'text' => 'Mein Kommentar Nummer ' . $i])['text'];
        if (strpos($text, 'sehr viele Kommentare') !== false) {
            break;
        }
    }
    auEnthaelt('Das war dein Text: „Mein Kommentar Nummer ' . $i . '“', $text);
});

// ------------------------------------------------------- Zweiter Durchgang, Runde 3

test('Import: unter einer abgelehnten Überschrift landet kein Kind in der Gruppe davor; ein ausgetragenes Kind wird nicht doppelt angelegt', function (): void {
    foreach (['# (Ü3)', '## ' . str_repeat('x', 48) . ' (Ü3)'] as $kopf) {
        $nb = neueApp();
        $ergebnis = $nb->importieren("## Eulen (U3)\n- Anna\n$kopf\n- Emil");
        gleich([1, 2], [$ergebnis['neu'], count($ergebnis['fehler'])], $kopf);
        gleich(['Anna'], array_column($nb->kinder(), 'vorname'));
    }
    $k = $nb->kinder()[0];
    $nb->kindAendern((int) $k['id'], 'Anna', '', (int) $k['gruppe_id'], false);
    $ergebnis = $nb->importieren("## Eulen (U3)\n- Anna\n- Ben");
    gleich([1, 1, ['Anna']], [$ergebnis['neu'], $ergebnis['vorhanden'], $ergebnis['ausgetragen']]);
    gleich(['Ben'], array_column($nb->kinder(), 'vorname'));
    gleich(2, count($nb->kinder(null, false)));
});

test('„Mein Kind“ im Anmelden: kein Knopf, der immer abgelehnt wird; eine bestehende Anmeldung bleibt sichtbar', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 0, 0);
    $nb->setzeSicherePlaetze('U3', 2);
    $nb->setzeVergabe('losen', 60);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    [$a, $b] = mitPlatz($nb, $tagId);
    $ohne = array_values(array_diff(array_column($nb->kinder(), 'id'), [$a, $b]));
    $nb->schritt($tagId, $a, 'abgabe', 'eltern', zeit('2026-12-07 07:05'));
    $nb->schritt($tagId, (int) $ohne[0], 'notplatz', 'leitung', zeit('2026-12-07 07:06'));
    $seite = static fn (): string => auAnsicht($nb, '2026-12-07 07:10')->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [$a], null);
    $nb->anmelden($tagId, $a, zeit('2026-12-07 07:07'));
    $nb->schritt($tagId, $b, 'abgabe', 'eltern', zeit('2026-12-07 07:08'));
    auEnthaelt('Anmeldung zurücknehmen', $seite());
    auEnthaelt('Platz doch wieder nehmen', $seite());
    $nb->abmelden($tagId, $a, zeit('2026-12-07 07:09'));
    $nb->schritt($tagId, (int) $ohne[1], 'notplatz', 'leitung', zeit('2026-12-07 07:09'));
    auEnthaelt('Für einen freien Platz anmelden', $seite());
    $nb->abwesenheitAnlegen($a, '2026-12-07', '2026-12-07');
    gleich(false, strpos($seite(), 'Für einen freien Platz anmelden</button>'));
    auEnthaelt('Im Kalender der Leitung als abwesend eingetragen.', $seite());

    // Angemeldet und danach abwesend: bei der Vergabe nicht dabei, die Seite verspricht nichts; der eigene Platz lässt sich weiter nehmen.
    $nb->abwesenheitLoeschen((int) $nb->abwesenheiten('2026-12-07')[0]['id']);
    $nb->anmelden($tagId, $a, zeit('2026-12-07 07:11'));
    $nb->plaetzeAendern($tagId, 3);
    $nb->abwesenheitAnlegen($a, '2026-12-07', '2026-12-07');
    gleich(false, strpos($seite(), 'Dein Kind ist für einen freien Platz angemeldet'));
    auEnthaelt('Platz doch wieder nehmen', $seite());
});

test('Eltern-Seite: ohne freien Platz nennt sie in der roten Strecke den Vorabend; ein abends wieder geöffneter Tag gilt für Eltern bis 24 Uhr', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 3, 0, 0);
    $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'U3', 1, zeit('2026-12-07 07:00'));
    $mo = (int) $nb->tag('2026-12-07', 'U3')['id'];
    $kind = mitPlatz($nb, $mo)[0];
    $seite = auAnsicht($nb, '2026-12-07 08:00')->eltern('/', '2026-12-09', '2026-12-07', ['2026-12-07', '2026-12-08', '2026-12-09'], [$kind], null);
    auEnthaelt('strecke-sperre', $seite);
    gleich(false, strpos($seite, 'Wird einer abgegeben, erscheint hier der Knopf.'));

    $nb->schliessen(zeit('2026-12-07 18:10'));
    $nb->wiederOeffnen($mo, zeit('2026-12-07 18:30'));
    auEnthaelt('wieder geöffnet, offen bis 24 Uhr', auAnsicht($nb, '2026-12-07 18:31')->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [$kind], null));
    auEnthaelt('wieder geöffnet, offen bis morgen um 18:00 Uhr', auAnsicht($nb, '2026-12-07 18:31')->adminTag('2026-12-07', '2026-12-07', null));
});

test('Seite „Tag“: „Morgen auch rot“ steht nicht da, wenn das Anmelden erst nach dem Schließen endete; Sätze passen zur Lage', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 5, 0, 0);
    $nb->setzeSicherePlaetze('U3', 4);
    $nb->setzeVergabe('losen', 1440);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 5, zeit('2026-12-06 09:00'), '2026-12-07 08:00');
    $seite = auAnsicht($nb, '2026-12-07 17:00')->adminTag('2026-12-07', '2026-12-07', null);
    auEnthaelt('popovertarget="morgen-U3"', $seite);
    auEnthaelt('Danach sehen die Eltern für diesen Tag wieder Grün', $seite);
    $seite = auAnsicht($nb, '2026-12-07 18:30')->adminTag('2026-12-07', '2026-12-07', null);
    gleich(false, strpos($seite, 'popovertarget="morgen-U3"'));
    auEnthaelt('<a href="/admin?seite=tag&amp;datum=2026-12-08">Seite dieses Tages</a>', $seite);

    // 4 von 5 Plätzen belegt, auf 3 senken: es sind nicht alle belegt.
    $seite = auAnsicht($nb, '2026-12-07 09:00')->adminTag('2026-12-07', '2026-12-07', null, '', false, [], ['tag_id' => $tagId, 'plaetze' => 3]);
    auEnthaelt('Achtung: Es sind mehr Plätze belegt.', $seite);
    auEnthaelt('Achtung: Es sind mehr Plätze belegt.', wirft(static fn () => $nb->plaetzeAendern($tagId, 3)));
});

test('Doppelt getippt: derselbe Kommentar steht nur einmal da, und beim Abgeben sagt die App, dass der Platz schon abgegeben ist', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 1, 0, 0);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    foreach ([['07:10', 'Hallo'], ['07:10', 'Hallo'], ['07:10', 'Hallo zwei'], ['07:30', 'Hallo']] as [$wann, $text]) {
        $nb->kommentarAnlegen('2026-12-07', 'Eltern von E01', $text, zeit('2026-12-07 ' . $wann), '203.0.113.7');
    }
    gleich(3, count($nb->kommentare('2026-12-07')));
    foreach ([1, 2] as $_) { // die Leitung (ohne IP) ebenso
        $nb->kommentarAnlegen('2026-12-07', 'Leitung', 'Hallo', zeit('2026-12-07 08:00'));
    }
    gleich(4, count($nb->kommentare('2026-12-07')));
    $kind = mitPlatz($nb, $tagId)[0];
    $nb->schritt($tagId, $kind, 'abgabe', 'eltern', zeit('2026-12-07 07:10'));
    auEnthaelt('ist schon abgegeben', wirft(static function () use ($nb, $tagId, $kind): void {
        $nb->schritt($tagId, $kind, 'abgabe', 'eltern', zeit('2026-12-07 07:10'));
    }));
});

test('Seiten: Eltern-Passwort eingeschaltet, während eine Seite offen ist: der Schritt zählt nicht als falsches Passwort, der Kommentar geht nicht verloren', function (): void {
    auHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    $app = new SeitenApp($cgi);
    $nb = $app->nb();
    beispielKinder($nb, 1, 0, 0);
    $nb->ausloesen(nb_jetzt()->format('Y-m-d'), 'U3', 1, nb_jetzt());
    $app->anfrage('e', 'GET', $app->link());
    $schutz = $app->schutz('e', '/');
    $nb->setzeElternPasswort(true, 'birne-lampe-kreide');
    for ($i = 0; $i < 6; $i++) {
        $app->anfrage('e', 'POST', '/', ['aktion' => 'kommentar', 'datum' => nb_jetzt()->format('Y-m-d'), 'text' => 'Wer tauscht?', 'schutz' => $schutz]);
    }
    $text = $app->anfrage('e', 'GET', '/')['text'];
    auEnthaelt('Die Seite fragt jetzt nach dem Eltern-Passwort.', $text);
    auEnthaelt('Das war dein Text: „Wer tauscht?“', $text);
    gleich(false, $nb->gebremst('eltern', $app->ip, time()));
    $app->schicken('e', '/', ['aktion' => 'passwort', 'passwort' => 'birne-lampe-kreide']);
    auEnthaelt('Ampel auf Rot', $app->anfrage('e', 'GET', '/')['text']);
});

test('Datenschutz: nennt auch, wer abgegeben hat und angemeldet ist, und die IP beim Ändern des Passworts', function (): void {
    $text = auAnsicht(neueApp(), '2026-12-07 08:00')->datenschutz();
    auEnthaelt('wer seinen abgegeben hat und wer für einen freien Platz angemeldet ist', $text);
    auEnthaelt('wenn Leitung oder Technik ihr Passwort ändern', $text);
});

// ------------------------------------------------------- Zweiter Durchgang, Runde 4

test('Abgelaufene Anmeldungen löscht der tägliche Lauf, auch wenn sich niemand mehr anmeldet', function (): void {
    $nb = neueApp();
    $uhr = zeit('2026-12-07 08:00')->getTimestamp();
    $nb->sitzungAnlegen($uhr);
    $nb->technikSitzungAnlegen($uhr);
    $zahl = static fn (): int => (int) (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb)->query('SELECT COUNT(*) FROM sitzungen')->fetchColumn();
    gleich(2, $zahl());
    $nb->schliessen(zeit('2026-12-08 04:10'), $uhr + 20 * 3600);
    gleich(0, $zahl());
});

test('Schritte der Eltern: nach der Grenze je Kind und Tag geht nur noch Abgeben; die Leitung kann weiter ändern', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $tagId = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    $morgen = $nb->ausloesen('2026-12-08', 'U3', 2, zeit('2026-12-07 07:00'));
    [$a, $b] = mitPlatz($nb, $tagId);
    for ($i = 0; $i < Notbetreuung::SCHRITTE_JE_KIND; $i++) {
        $nb->schritt($tagId, $a, $i % 2 === 0 ? 'abgabe' : 'notplatz', 'eltern', zeit('2026-12-07 08:00'));
    }
    $nb->schritt($tagId, $b, 'abgabe', 'leitung', zeit('2026-12-07 08:00'));
    $nb->schritt($morgen, $a, 'abgabe', 'leitung', zeit('2026-12-07 08:00'));
    foreach ([static fn () => $nb->tauschAnbieten($tagId, $a, $morgen, $b, zeit('2026-12-07 08:01')),
        static fn () => $nb->weitergeben($tagId, $a, $b, 'eltern', zeit('2026-12-07 08:01'))] as $schritt) {
        auEnthaelt('sehr viele Änderungen', wirft($schritt));
    }
    $nb->schritt($tagId, $a, 'abgabe', 'eltern', zeit('2026-12-07 08:02'));
    auEnthaelt('sehr viele Änderungen', wirft(static fn () => $nb->schritt($tagId, $a, 'notplatz', 'eltern', zeit('2026-12-07 08:03'))));
    $nb->schritt($tagId, $a, 'notplatz', 'leitung', zeit('2026-12-07 08:04'));
    gleich([$a], mitPlatz($nb, $tagId));
});

test('Kommentar: sechs Kinder mit den längsten erlaubten Namen passen in den Absender', function (): void {
    $nb = neueApp();
    $nb->ausloesen('2026-12-07', 'U3', 1, zeit('2026-12-07 07:00'));
    $von = 'Eltern von ' . implode(' und ', array_fill(0, 6, str_repeat('ü', 40) . ' ' . str_repeat('z', 20)));
    $nb->kommentarAnlegen('2026-12-07', $von, 'Hallo', zeit('2026-12-07 08:00'), '203.0.113.7');
    gleich($von, (string) $nb->kommentare('2026-12-07')[0]['von']);
});

test('Verlauf: „Rückgängig“ steht nur da, wo es geht (andere Zahl seither, Kind des Schritts gelöscht)', function (): void {
    $lage = static function (): array {
        $nb = neueApp();
        beispielKinder($nb, 8, 0, 0);
        $nb->setzeSicherePlaetze('U3', 6);
        return [$nb, $nb->ausloesen('2026-12-07', 'U3', 6, zeit('2026-12-07 07:00'))];
    };
    $knopf = static fn (Notbetreuung $nb, int $tagId): array => array_values(array_map(static fn (array $e): string => explode(':', (string) $e['aktion'])[0],
        array_filter($nb->verlauf($tagId), static fn (array $e): bool => $e['neuester'] && !isset($e['teil']))));

    [$nb, $tagId] = $lage();
    $nb->plaetzeAendern($tagId, 4, $nb->reduzierPlan($tagId, 4)['lage'], zeit('2026-12-07 08:00'));
    gleich(['reduziert'], $knopf($nb, $tagId));
    $nb->plaetzeAendern($tagId, 5);
    gleich([], $knopf($nb, $tagId), 'Die Zahl ist nicht mehr 4');

    [$nb, $tagId] = $lage();
    $nb->sicherAendern($tagId, 3, $nb->sicherPlan($tagId, 3)['lage'], zeit('2026-12-07 08:00'));
    gleich(['sicherzahl'], $knopf($nb, $tagId));
    foreach (array_slice(mitPlatz($nb, $tagId, 'sicher'), 0, 2) as $kind) {
        $nb->schritt($tagId, $kind, 'abgabe', 'leitung', zeit('2026-12-07 08:01'));
    }
    $nb->sicherAendern($tagId, 1, $nb->sicherPlan($tagId, 1)['lage'], zeit('2026-12-07 08:02'));
    gleich(false, in_array('sicherzahl', $knopf($nb, $tagId), true));

    // Ein beteiligtes Kind ganz gelöscht: weder bei „weitergegeben“ noch bei „reduziert“ ein Knopf, der nie geht.
    foreach ([0, 1] as $welches) {
        [$nb, $tagId] = $lage();
        $nb->plaetzeAendern($tagId, 4, $nb->reduzierPlan($tagId, 4)['lage'], zeit('2026-12-07 08:00'));
        $mit = mitPlatz($nb, $tagId);
        $weg = array_values(array_map('intval', array_column(array_filter($nb->verlauf($tagId), static fn (array $e): bool => strpos((string) $e['aktion'], 'reduziert') === 0), 'kind_id')));
        $frei = array_values(array_diff(array_map('intval', array_column($nb->kinder(), 'id')), $mit, $weg));
        $paar = [$mit[0], $frei[0]];
        $nb->weitergeben($tagId, $paar[0], $paar[1], 'leitung', zeit('2026-12-07 08:05'));
        gleich(['weitergabe', 'reduziert'], $knopf($nb, $tagId));
        $nb->sperren($tagId, zeit('2026-12-07 09:00'));
        foreach ([$paar[$welches], $weg[$welches]] as $id) {
            $k = (array) $nb->kind($id);
            $nb->kindAendern($id, (string) $k['vorname'], '', (int) $k['gruppe_id'], false);
            $nb->kindLoeschen($id);
        }
        gleich([], $knopf($nb, $tagId));
    }
});

test('Abwesend: bleibt beim Wegklicken nur Samstag und Sonntag übrig, fällt der Eintrag ganz weg', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 1, 0, 0)['eulen'][0];
    $nb->abwesenheitSetzen($kind, '2026-12-10', '2026-12-15', 'abwesend'); // Do bis Di
    $nb->abwesenheitSetzen($kind, '2026-12-11', '2026-12-11', 'frei');
    gleich([['2026-12-10', '2026-12-10'], ['2026-12-12', '2026-12-15']], array_map(static fn (array $a): array => [$a['von'], $a['bis']], $nb->abwesenheiten('2026-12-01')));
    foreach (['2026-12-10', '2026-12-14', '2026-12-15'] as $tag) {
        $nb->abwesenheitSetzen($kind, $tag, $tag, 'frei');
    }
    gleich([], $nb->abwesenheiten('2026-12-01'));
});

test('Schließzeit vor das Ende des Anmeldens gelegt: die Seiten nennen das Schließen als Ende', function (): void {
    $nb = neueApp();
    $kind = beispielKinder($nb, 3, 0, 0)['eulen'][0];
    $nb->setzeVergabe('losen', 60);
    $nb->setzeSicherePlaetze('U3', 0);
    $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 08:00'), '2026-12-07 16:00');
    $nb->setzeSchliesszeit('15:00');
    foreach ([auAnsicht($nb, '2026-12-07 09:00')->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07'], [$kind], null), auAnsicht($nb, '2026-12-07 09:00')->adminTag('2026-12-07', '2026-12-07', null)] as $seite) {
        auEnthaelt('15:00', $seite);
        gleich('', substr($seite, max(0, (int) strpos($seite, '16:00') - 60), strpos($seite, '16:00') === false ? 0 : 90));
    }
});

test('Seiten: Kind mit Platz an einem kommenden roten Tag ausgetragen: die Meldung nennt den Tag; ein langer Kommentar kommt mit 300 Zeichen zurück', function (): void {
    auHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    $app = new SeitenApp($cgi);
    $nb = $app->nb();
    beispielKinder($nb, 1, 0, 0);
    $heute = nb_jetzt()->format('Y-m-d');
    $nb->ausloesen($heute, 'U3', 1, nb_jetzt());
    $k = $nb->kinder()[0];
    $app->anfrage('e', 'GET', $app->link());
    $lang = str_repeat('Wort ', 59) . 'Ende';
    $text = $app->schicken('e', '/', ['aktion' => 'kommentar', 'datum' => $heute, 'text' => $lang])['text'];
    auEnthaelt('Wähl bitte zuerst dein Kind aus. Das war dein Text: „' . $lang . '“', $text);
    $app->anmelden('l');
    $text = $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'kind_aendern', 'seite' => 'kinder', 'id' => (string) $k['id'], 'vorname' => (string) $k['vorname'],
        'zusatz' => '', 'gruppe_id' => (string) $k['gruppe_id'], 'aktiv' => '0'])['text'];
    auEnthaelt('Das Kind ist geändert. Es hat noch einen Platz am ' . nb_datum_kurz($heute) . '.', $text);
});

// ------------------------------------------------------- Zweiter Durchgang, Runde 5

test('Seiten: Namen gerade wieder sichtbar gemacht: „Kind anzeigen“ von einer offenen Seite sagt, wie es weitergeht', function (): void {
    auHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
    }
    $app = new SeitenApp($cgi);
    $nb = $app->nb();
    $kind = beispielKinder($nb, 1, 0, 0)['eulen'][0];
    $nb->ausloesen(nb_jetzt()->format('Y-m-d'), 'U3', 1, nb_jetzt());
    $app->anfrage('e', 'GET', $app->link());
    $text = $app->schicken('e', '/', ['aktion' => 'finden', 'vorname' => 'E01', 'gruppe_id' => (string) $nb->kind($kind)['gruppe_id']])['text'];
    auEnthaelt('Die Namen sind inzwischen wieder zu sehen. Wähl dein Kind bitte in der Liste aus.', $text);
});

test('Zwei rote Tage abgegeben und doch gebraucht: beide eigenen Plätze kommen in jeder Reihenfolge zurück; der Umweg über einen fremden Platz bleibt gesperrt', function (): void {
    foreach ([[0, 1], [1, 0]] as $folge) {
        $nb = neueApp();
        beispielKinder($nb, 3, 0, 0);
        $tage = [$nb->ausloesen('2026-12-07', 'U3', 3, zeit('2026-12-04 09:00')), $nb->ausloesen('2026-12-08', 'U3', 3, zeit('2026-12-04 09:00'))];
        $a = mitPlatz($nb, $tage[0])[0];
        $nb->schritt($tage[0], $a, 'abgabe', 'eltern', zeit('2026-12-04 10:00'));
        $nb->schritt($tage[1], $a, 'abgabe', 'eltern', zeit('2026-12-04 10:01'));
        foreach ($folge as $i) {
            $nb->schritt($tage[$i], $a, 'notplatz', 'eltern', zeit('2026-12-04 10:05'));
        }
        gleich(3, count(mitPlatz($nb, $tage[0], 'sicher')) );
        gleich(3, count(mitPlatz($nb, $tage[1], 'sicher')));
    }

    // Umweg: Mo abgeben, am Di einen fremden Platz nehmen und wieder abgeben, Mo zurück, dann Di zurück.
    $nb = neueApp();
    beispielKinder($nb, 2, 0, 0);
    $nb->setzeSicherePlaetze('U3', 1);
    $mo = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-04 09:00'));
    $di = $nb->ausloesen('2026-12-08', 'U3', 2, zeit('2026-12-04 09:00'));
    $a = mitPlatz($nb, $mo)[0];
    foreach ([[$mo, 'abgabe'], [$di, 'notplatz'], [$di, 'abgabe'], [$mo, 'notplatz']] as [$tag, $was]) {
        $nb->schritt($tag, $a, $was, 'eltern', zeit('2026-12-04 10:00'));
    }
    auEnthaelt('hat in diesen Rot-Tagen schon einen Platz', wirft(static fn () => $nb->schritt($di, $a, 'notplatz', 'eltern', zeit('2026-12-04 10:05'))));
});

test('Nach der Grenze für Schritte: auch Zurücknehmen und „Tausch annehmen“ gehen nicht mehr, und „Mein Kind“ bietet nur noch Abgeben an', function (): void {
    $nb = neueApp();
    beispielKinder($nb, 4, 0, 0);
    $nb->setzeSicherePlaetze('U3', 1);
    $mo = $nb->ausloesen('2026-12-07', 'U3', 2, zeit('2026-12-07 07:00'));
    $di = $nb->ausloesen('2026-12-08', 'U3', 2, zeit('2026-12-07 07:00'));
    $a = mitPlatz($nb, $mo)[0];
    $b = mitPlatz($nb, $di)[0];
    wahr($a !== $b);
    for ($i = 0; $i < Notbetreuung::SCHRITTE_JE_KIND; $i++) {
        $nb->schritt($mo, $a, $i % 2 === 0 ? 'abgabe' : 'notplatz', 'eltern', zeit('2026-12-07 08:00'));
    }
    $seite = static fn (): string => auAnsicht($nb, '2026-12-07 08:01')->eltern('/', '2026-12-07', '2026-12-07', ['2026-12-07', '2026-12-08'], [$a], null);
    auEnthaelt('Platz abgeben</button>', $seite());
    gleich([false, false], [strpos($seite(), 'value="weitergeben"'), strpos($seite(), 'value="tausch_anbieten"')]);
    // B bietet den Di gegen den Mo von A: A kann nicht mehr annehmen.
    $angebot = $nb->tauschAnbieten($di, $b, $mo, $a, zeit('2026-12-07 08:01'));
    auEnthaelt('sehr viele Änderungen', wirft(static fn () => $nb->tauschAnnehmen($angebot, [$a], zeit('2026-12-07 08:02'))));
    gleich(false, strpos($seite(), 'Tausch annehmen</button>'));
    auEnthaelt('Ablehnen</button>', $seite());
    // Abgeben geht, zurücknehmen nicht (auch nicht von Hand geschickt).
    $nb->schritt($mo, $a, 'abgabe', 'eltern', zeit('2026-12-07 08:03'));
    $letzter = (int) $nb->verlauf($mo)[0]['id'];
    auEnthaelt('sehr viele Änderungen', wirft(static fn () => $nb->zurueck($letzter, 'eltern', [$a], zeit('2026-12-07 08:04'))));
    auEnthaelt(Notbetreuung::SCHRITTE_SATZ, $seite());
    gleich(false, strpos($seite(), 'Platz doch wieder nehmen</button>'));
});

test('Strecke: zurücknehmen darf ein Kind genau die Tage, die es schon einmal zugleich hatte', function (): void {
    // Vier Tage-Folgen als [Tag, Schritt, wer]; der letzte Schritt ist „Platz doch wieder nehmen“ der Eltern.
    $spiel = static function (array $eigene, array $folge): ?string {
        $nb = neueApp();
        $kind = beispielKinder($nb, 4, 0, 0)['eulen'][0];
        $nb->setzeSicherePlaetze('U3', 0);
        $tage = [];
        foreach (['mo' => '2026-12-07', 'di' => '2026-12-08', 'mi' => '2026-12-09'] as $name => $datum) {
            $tage[$name] = $nb->ausloesen($datum, 'U3', 4, zeit('2026-12-04 09:00'));
        }
        // Die eigenen Plätze wie vom Auslösen: belegt, ohne Schritt im Verlauf.
        foreach ($eigene as $name) {
            sqlTun($nb, "INSERT INTO plaetze (tag_id, kind_id, art, status) VALUES (?, ?, 'sicher', 'belegt')", [$tage[$name], $kind]);
        }
        foreach ($folge as $nr => [$name, $was, $wer]) {
            $jetzt = zeit('2026-12-04 10:' . str_pad((string) $nr, 2, '0', STR_PAD_LEFT));
            if ($was === 'zurueck') {
                $nb->zurueck((int) $nb->verlauf($tage[$name])[0]['id'], $wer, [$kind], $jetzt);
            } elseif ($nr < count($folge) - 1) {
                $nb->schritt($tage[$name], $kind, $was, $wer, $jetzt);
            } else {
                try {
                    $nb->schritt($tage[$name], $kind, $was, $wer, $jetzt);
                } catch (Hinweis $e) {
                    return $e->getMessage();
                }
            }
        }
        return null;
    };
    $e = 'eltern';
    $l = 'leitung';
    // Nur Eigenes, mehrmals hin und her.
    gleich(null, $spiel(['mo', 'di'], [['mo', 'abgabe', $e], ['di', 'abgabe', $e], ['mo', 'notplatz', $e], ['mo', 'abgabe', $e], ['di', 'notplatz', $e], ['mo', 'notplatz', $e]]));
    // Ein dritter Tag kam dazu: Mo, Di und Mi hatte es nie zugleich.
    auEnthaelt('schon einen Platz', (string) $spiel(['mo', 'mi'], [['mo', 'abgabe', $e], ['di', 'notplatz', $l], ['mi', 'abgabe', $e], ['mo', 'notplatz', $l], ['mi', 'notplatz', $e]]));
    // Der Umweg, bei dem das Abgeben am Mo zurückgenommen wird.
    auEnthaelt('schon einen Platz', (string) $spiel(['mo'], [['mo', 'abgabe', $e], ['di', 'notplatz', $e], ['di', 'abgabe', $e], ['mo', 'zurueck', $l], ['di', 'notplatz', $e]]));
});

test('Strecke: nach einem Tausch hatte kein Kind beide Tage zugleich, der Umweg bleibt gesperrt (auch wenn die Leitung den Tausch zurücknimmt)', function (): void {
    foreach ([false, true] as $zurueck) {
        $nb = neueApp();
        [$a, $b] = beispielKinder($nb, 4, 0, 0)['eulen'];
        $nb->setzeSicherePlaetze('U3', 0);
        $mo = $nb->ausloesen('2026-12-07', 'U3', 4, zeit('2026-12-04 09:00'));
        $di = $nb->ausloesen('2026-12-08', 'U3', 4, zeit('2026-12-04 09:00'));
        // B hat zuerst Di (ohne Zurücknehmen) bzw. Mo (mit) und steht danach mit Mo da.
        [$hatA, $hatB] = $zurueck ? [$di, $mo] : [$mo, $di];
        $nb->schritt($hatA, $a, 'notplatz', 'eltern', zeit('2026-12-04 10:00'));
        $nb->schritt($hatB, $b, 'notplatz', 'eltern', zeit('2026-12-04 10:01'));
        $nb->tauschAnnehmen($nb->tauschAnbieten($hatA, $a, $hatB, $b, zeit('2026-12-04 10:02')), [$b], zeit('2026-12-04 10:03'));
        if ($zurueck) {
            $tausch = array_values(array_filter($nb->verlauf($mo), static fn (array $e): bool => isset($e['tausch'])))[0];
            $nb->zurueck((int) $tausch['id'], 'leitung', [], zeit('2026-12-04 10:04'));
        }
        wahr(in_array($b, mitPlatz($nb, $mo), true), 'B hat Mo');
        $nb->schritt($mo, $b, 'abgabe', 'eltern', zeit('2026-12-04 10:05'));
        $nb->schritt($di, $b, 'notplatz', 'eltern', zeit('2026-12-04 10:06'));
        auEnthaelt('schon einen Platz', wirft(static fn () => $nb->schritt($mo, $b, 'notplatz', 'eltern', zeit('2026-12-04 10:07'))));
        gleich(false, in_array($b, mitPlatz($nb, $mo), true));
    }
});
