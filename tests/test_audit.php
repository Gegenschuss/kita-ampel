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
    gleich([true, true], array_column($nb->tauscheAmTag($mo), 'geht'));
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
    gleich([true, true], array_column($nb->tauscheAnTagen([$di, $mi]), 'geht'));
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
    gleich(null, $nb->elternLinkPruefen($di, zeit('2026-12-08 07:00')));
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
