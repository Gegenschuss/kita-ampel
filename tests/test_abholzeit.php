<?php
// Die Abholzeit je Tag und Bereich.
//
// - Die Leitung trägt beim Auslösen oder danach am Tag je Bereich eine Abholzeit ein
//   (HH:MM, darf leer bleiben); nur eine gültige Uhrzeit oder leer, sonst wird nichts gespeichert.
// - Sie gehört zum Tag: Rot aufheben und das Löschen der alten Tage nehmen sie mit.
// - Die Eltern sehen sie an der Ampel („U3: Abholung bis 14:00“), auf der offenen Seite und
//   über den Link des Tages; die Leitung im Feld am Tag und im Kalender.
// - Sie steht in der Mitteilung über Ntfy und in der Mail an die Verteiler.
// - Sie steht in der Datensicherung; eine ältere Datenbank bekommt die Spalte beim Start.
//
// Kein Test ruft einen echten Server auf (Sender ersetzt). Nur erfundene Namen
// (Gruppen Eulen, Igel, Füchse), jede Datenbank im Speicher oder in einem Wegwerf-Ordner.

declare(strict_types=1);

/**
 * enthaelt(), SeitenApp und die anderen Hilfen der Seitentests. Erst beim Laufen laden:
 * diese Datei kommt vor test_seiten an die Reihe; bei „php tests/run.php abholzeit“
 * laufen deren Tests nicht mit.
 */
function abHilfen(): void
{
    if (!function_exists('enthaelt')) {
        $vorher = $GLOBALS['nb_tests'];
        require_once __DIR__ . '/test_seiten.php';
        $GLOBALS['nb_tests'] = $vorher;
    }
}

function abAnsicht(Notbetreuung $nb, string $wann = '2026-12-02 07:30'): Ansicht
{
    return new Ansicht($nb, zeit($wann), str_repeat('a', 64));
}

/** Eine App mit erfundenen Kindern und einem Sender für Ntfy, der nur aufschreibt. */
function abApp(?array &$gesendet = null): Notbetreuung
{
    $nb = neueApp();
    beispielKinder($nb, 4, 4, 6);
    $gesendet = [];
    $nb->setzeNtfySender(static function (string $adresse, string $thema, string $schluessel, string $text) use (&$gesendet): void {
        $gesendet[] = $text;
    });
    return $nb;
}

// ------------------------------------------------------------ ohne Seiten

test('Prüfung: nur eine gültige Uhrzeit oder leer; die Uhrzeit kommt als HH:MM zurück', function (): void {
    gleich(null, Notbetreuung::abholzeitPruefen(''), 'leer');
    gleich(null, Notbetreuung::abholzeitPruefen('   '), 'nur Leerzeichen');
    gleich('14:00', Notbetreuung::abholzeitPruefen('14:00'));
    gleich('14:00', Notbetreuung::abholzeitPruefen(' 14:00 '), 'Ränder egal');
    gleich('09:30', Notbetreuung::abholzeitPruefen('9:30'), 'eine Ziffer bei der Stunde');
    gleich('00:00', Notbetreuung::abholzeitPruefen('00:00'));
    gleich('23:59', Notbetreuung::abholzeitPruefen('23:59'));
    foreach (['24:00', '14:60', '14', '14.00', '1400', '14:0', '14:00:00', '-1:00', 'abc', '14:00 Uhr', '١٤:٠٠', "14:\n00"] as $falsch) {
        gleich(
            'Gib die Abholzeit bitte als Uhrzeit an, zum Beispiel 14:00, oder lass das Feld leer. Es ist nichts geändert.',
            wirft(static function () use ($falsch): void {
                Notbetreuung::abholzeitPruefen($falsch);
            }, $falsch),
            'abgelehnt: ' . $falsch
        );
    }
});

test('Speichern: beim Auslösen, am Tag ändern und leeren; eine falsche Eingabe ändert nichts und löst nichts aus', function (): void {
    $nb = abApp();
    $jetzt = zeit('2026-12-02 07:00');
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 3, $jetzt, null, true, '14:00');
    gleich('14:00', $nb->tagNachId($u3)['abholen_bis'], 'beim Auslösen gespeichert');
    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 3, $jetzt);
    gleich(null, $nb->tagNachId($ue3)['abholen_bis'], 'ohne Angabe: leer');
    gleich('', Notbetreuung::abholzeit($nb->tagNachId($ue3)));

    gleich('15:30', $nb->abholzeitAendern($ue3, '15:30'));
    gleich('15:30', $nb->tagNachId($ue3)['abholen_bis'], 'am Tag eingetragen');
    gleich('14:00', $nb->tagNachId($u3)['abholen_bis'], 'der andere Bereich bleibt');
    gleich('08:15', $nb->abholzeitAendern($u3, '8:15'));
    gleich('08:15', $nb->tagNachId($u3)['abholen_bis'], 'geändert, als HH:MM');

    wirft(static function () use ($nb, $u3): void {
        $nb->abholzeitAendern($u3, '25:00');
    });
    gleich('08:15', $nb->tagNachId($u3)['abholen_bis'], 'falsch: die alte bleibt');
    gleich('Den Tag gibt es nicht.', wirft(static function () use ($nb): void {
        $nb->abholzeitAendern(999, '14:00');
    }));

    // Auch am gesperrten Tag lässt sich die Abholzeit ändern; leer nimmt sie heraus.
    $nb->sperren($u3, zeit('2026-12-02 09:00'));
    gleich(null, $nb->abholzeitAendern($u3, ''));
    gleich(null, $nb->tagNachId($u3)['abholen_bis'], 'geleert');

    // Falsche Abholzeit beim Auslösen: nichts ausgelöst.
    wirft(static function () use ($nb): void {
        $nb->ausloesen('2026-12-03', 'U3', 3, zeit('2026-12-02 07:00'), null, true, '14 Uhr');
    });
    gleich(null, $nb->tag('2026-12-03', 'U3'), 'nicht ausgelöst');
    gleich('gruen', $nb->ampel('2026-12-03'));
});

test('Zeitraum: die Abholzeit gilt für jeden neuen Tag; danach je Tag einzeln', function (): void {
    $nb = abApp();
    $ergebnis = $nb->zeitraumAusloesen('2026-12-07', '2026-12-09', 'UE3', 3, zeit('2026-12-04 07:00'), null, '12:30');
    gleich(['2026-12-07', '2026-12-08', '2026-12-09'], $ergebnis['angelegt']);
    foreach ($ergebnis['angelegt'] as $datum) {
        gleich('12:30', $nb->tag($datum, 'UE3')['abholen_bis'], $datum);
    }
    $nb->abholzeitAendern((int) $nb->tag('2026-12-08', 'UE3')['id'], '13:00');
    gleich(['12:30', '13:00', '12:30'], array_map(static function (string $d) use ($nb): string {
        return (string) $nb->tag($d, 'UE3')['abholen_bis'];
    }, $ergebnis['angelegt']));
    wirft(static function () use ($nb): void {
        $nb->zeitraumAusloesen('2026-12-14', '2026-12-15', 'UE3', 3, zeit('2026-12-04 07:00'), null, '12:3');
    });
    gleich(null, $nb->tag('2026-12-14', 'UE3'), 'falsche Abholzeit: kein Tag des Zeitraums ausgelöst');
});

test('Die Abholzeit gehört zum Tag: Rot aufheben und das Löschen der alten Tage nehmen sie mit', function (): void {
    $nb = abApp();
    $tag = $nb->ausloesen('2026-12-02', 'U3', 3, zeit('2026-12-02 07:00'), null, true, '14:00');
    $nb->tagLoeschen($tag, zeit('2026-12-02 07:05'));
    gleich(null, $nb->tag('2026-12-02', 'U3'));
    $neu = $nb->ausloesen('2026-12-02', 'U3', 3, zeit('2026-12-02 07:10'));
    gleich(null, $nb->tagNachId($neu)['abholen_bis'], 'neu ausgelöst: ohne die alte Abholzeit');
    $nb->abholzeitAendern($neu, '14:00');
    $nb->sperren($neu, zeit('2026-12-02 09:00'));
    gleich(1, $nb->alteTageLoeschen(zeit('2027-08-01 06:00')), 'Der alte Tag ist weg');
    gleich([], sqlAlle($nb, 'SELECT abholen_bis FROM tage'), 'mit ihm die Abholzeit');
});

/** Alle Zeilen einer Abfrage in der Wegwerf-Datenbank. */
function sqlAlle(Notbetreuung $nb, string $sql): array
{
    $db = (new ReflectionProperty(Notbetreuung::class, 'db'))->getValue($nb);
    return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

test('Seiten: die Ampel der Eltern (offen und mit Link) zeigt je Bereich „Abholung bis …“; ohne Abholzeit nichts', function (): void {
    abHilfen();
    $nb = abApp();
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 3, zeit('2026-12-02 07:00'));
    $offen = abAnsicht($nb)->elternOffen('2026-12-02', '2026-12-02', ['2026-12-02']);
    enthaeltNicht('Abholung bis', $offen, 'ohne Abholzeit kein Satz');
    $mitLink = abAnsicht($nb)->eltern('/', '2026-12-02', '2026-12-02', ['2026-12-02'], [], null);
    enthaeltNicht('Abholung bis', $mitLink, 'ohne Abholzeit kein Satz');

    $nb->abholzeitAendern($u3, '14:00');
    $offen = abAnsicht($nb)->elternOffen('2026-12-02', '2026-12-02', ['2026-12-02']);
    enthaelt('<p class="hinweis abholung"><strong>U3: Abholung bis 14:00</strong></p>', $offen, 'offene Seite');
    $mitLink = abAnsicht($nb)->eltern('/', '2026-12-02', '2026-12-02', ['2026-12-02'], [], null);
    enthaelt('<p class="hinweis abholung"><strong>U3: Abholung bis 14:00</strong></p>', $mitLink, 'Seite über den Link');
    // In der Ampel, vor dem Rest der Seite.
    wahr(strpos($mitLink, 'Abholung bis') < strpos($mitLink, '</section>'), 'in der Karte der Ampel');

    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 3, zeit('2026-12-02 07:10'));
    $nb->abholzeitAendern($ue3, '15:30');
    $offen = abAnsicht($nb)->elternOffen('2026-12-02', '2026-12-02', ['2026-12-02']);
    enthaelt('<strong>U3: Abholung bis 14:00<br>Ü3: Abholung bis 15:30</strong>', $offen, 'beide Bereiche, U3 zuerst');

    // Ein anderer Tag zeigt die Abholzeit nicht.
    enthaeltNicht('Abholung bis', abAnsicht($nb)->elternOffen('2026-12-03', '2026-12-02', ['2026-12-02']));
});

test('Seiten der Leitung: Feld „Abholung bis“ am Tag (mit dem Wert) und beim Auslösen; der Kalender nennt die Abholzeiten', function (): void {
    abHilfen();
    $nb = abApp();
    $vorher = abAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null);
    enthaelt('<label>Abholung bis (freiwillig) <input type="time" name="abholen" value=""></label>', $vorher, 'beim Auslösen');
    $nochmal = abAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', ['art' => 'fehler', 'text' => 'x'], '', false, ['bereich' => 'U3', 'abholen' => '13:45']);
    enthaelt('name="abholen" value="13:45"', $nochmal, 'nach einer Ablehnung steht die Eingabe wieder da');

    $tag = $nb->ausloesen('2026-12-02', 'U3', 3, zeit('2026-12-02 07:00'), null, true, '14:00');
    $seite = abAnsicht($nb)->adminTag('2026-12-02', '2026-12-02', null);
    enthaelt('name="aktion" value="abholen"', $seite);
    enthaelt('<label>Abholung bis <input type="time" name="abholen" value="14:00"></label>', $seite, 'der Wert im Feld');
    // Die Eingabe steht neben den Plätzen des Bereichs.
    $werkzeug = substr($seite, (int) strpos($seite, '<div class="werkzeug">'));
    wahr(strpos($werkzeug, 'name="abholen"') < strpos($werkzeug, '</div>'), 'im Werkzeug neben „Plätze“');

    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    enthaelt('name="abholen" value="14:00"', abAnsicht($nb, '2026-12-02 09:05')->adminTag('2026-12-02', '2026-12-02', null), 'auch am gesperrten Tag');

    // Der Kalender der Leitung.
    $kalender = abAnsicht($nb, '2026-12-01 08:00')->adminKalender('2026-12-01', null);
    enthaelt('Notbetreuung ist schon ausgelöst · U3: Abholung bis 14:00', $kalender, 'im Kopf des Tages');
    enthaelt('<li>02.12.2026: U3: Abholung bis 14:00</li>', $kalender, 'unter der Tabelle');
    $nb->abholzeitAendern($tag, '');
    $ohne = abAnsicht($nb, '2026-12-01 08:00')->adminKalender('2026-12-01', null);
    enthaeltNicht('Abholung bis', $ohne, 'ohne Abholzeit keine Liste');
    enthaelt('Notbetreuung ist schon ausgelöst"', $ohne, 'der Tag ist weiter markiert');
});

test('Ntfy: unter dem Text der Leitung je Bereich „Abholung bis …“; ohne Abholzeit genau der Text', function (): void {
    $nb = abApp($gesendet);
    $nb->setzeNtfyServer('https://ntfy.example.org', 'beispiel-kita_rot-7x3q', '', false, zeit('2026-12-01 09:00'));
    $nb->setzeNtfyLeitung(true, Ntfy::TEXT_VORGABE, zeit('2026-12-01 09:01'));
    $nb->ausloesen('2026-12-02', 'U3', 3, zeit('2026-12-02 07:00'), null, true, '14:00');
    gleich([Ntfy::TEXT_VORGABE . "\nU3: Abholung bis 14:00"], $gesendet, 'mit Abholzeit');
    $nb->ausloesen('2026-12-03', 'UE3', 3, zeit('2026-12-02 07:00'));
    gleich(Ntfy::TEXT_VORGABE, $gesendet[1], 'ohne Abholzeit genau der Text');
    // Die Probe der Technik schickt nur den Text.
    $nb->ntfyProbe(zeit('2026-12-02 07:30'));
    gleich(Ntfy::TEXT_VORGABE, $gesendet[2], 'Probe ohne Abholzeit');
});

test('Mail: die Abholzeiten unter dem Text (vor dem Link) oder bei {abholung}; ohne Abholzeit die Mail wie bisher', function (): void {
    $nb = abApp();
    $link = 'https://notbetreuung.test/l/beispiel';
    $ohne = $nb->mailEntwurf('2026-12-02', $link);
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 3, zeit('2026-12-02 07:00'));
    gleich($ohne['text'], str_replace('(U3)', '(U3 und Ü3)', $nb->mailEntwurf('2026-12-02', $link)['text']), 'ohne Abholzeit wie bisher');
    enthaeltNicht('Abholung', $nb->mailEntwurf('2026-12-02', $link)['text']);

    $nb->abholzeitAendern($u3, '14:00');
    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 3, zeit('2026-12-02 07:05'), null, true, '15:30');
    $mail = $nb->mailEntwurf('2026-12-02', $link);
    enthaelt("Gib ihn bitte nicht weiter.\n\nU3: Abholung bis 14:00\nÜ3: Abholung bis 15:30\n\n" . $link . "\n\nViele Grüße", $mail['text'], 'unter dem Text, vor dem Link');
    enthaelt('<p>U3: Abholung bis 14:00<br>' . "\n" . 'Ü3: Abholung bis 15:30</p>', $mail['html'], 'auch im HTML-Teil');
    foreach (Mail::PLATZHALTER as $p) {
        enthaeltNicht($p, implode(' ', $mail), 'Kein Platzhalter bleibt stehen: ' . $p);
    }

    // Eigener Text mit {abholung}: an dieser Stelle, nicht noch einmal; der Betreff bleibt fest.
    $nb->setzeMailServer('smtp.example.org', '587', 'starttls', 'leitung@example.org', 'pw_beispiel_erfunden_4711', false, zeit('2026-12-01 09:00'));
    $nb->setzeMailLeitung('', 'leitung@example.org', 'eltern-verteiler@example.org', '', "Hallo,\n{abholung}", 'Grüße', zeit('2026-12-01 09:01'));
    $mail = $nb->mailEntwurf('2026-12-02', $link);
    gleich('Notbetreuung 02.12.2026', $mail['betreff']);
    gleich("Hallo,\nU3: Abholung bis 14:00\nÜ3: Abholung bis 15:30\n\n" . $link . "\n\nGrüße", $mail['text'], 'an der Stelle im Text, nicht noch einmal');
    // {abholung} im Abbinder geht auch.
    $nb->setzeMailLeitung('', 'leitung@example.org', 'eltern-verteiler@example.org', '', 'Hallo', "{abholung}\n\nGrüße", zeit('2026-12-01 09:02'));
    gleich("Hallo\n\n" . $link . "\n\nU3: Abholung bis 14:00\nÜ3: Abholung bis 15:30\n\nGrüße", $nb->mailEntwurf('2026-12-02', $link)['text'], 'im Abbinder');
    // Ohne Abholzeit fällt {abholung} samt Leerzeile davor weg.
    $nb->abholzeitAendern($u3, '');
    $nb->abholzeitAendern($ue3, '');
    $nb->setzeMailLeitung('', 'leitung@example.org', 'eltern-verteiler@example.org', '', "Hallo,\n\n{abholung}", 'Grüße', zeit('2026-12-01 09:03'));
    gleich("Hallo,\n\n" . $link . "\n\nGrüße", $nb->mailEntwurf('2026-12-02', $link)['text'], 'samt Leerzeile');
});

test('Datensicherung: die Abholzeit steht in der Kopie; eine Datenbank vom Stand 6 bekommt die Spalte, die Daten bleiben', function (): void {
    $ordner = sys_get_temp_dir() . '/nb-ab-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    try {
        $nb = new Notbetreuung(nb_db_oeffnen($ordner . '/app.sqlite'));
        beispielKinder($nb, 4, 4, 6);
        $nb->ausloesen('2026-12-02', 'U3', 3, zeit('2026-12-02 07:00'), null, true, '14:00');
        $nb->sicherungSchreiben($ordner . '/kopie.sqlite');
        $kopie = new Notbetreuung(nb_db_oeffnen($ordner . '/kopie.sqlite'));
        gleich('14:00', $kopie->tag('2026-12-02', 'U3')['abholen_bis'], 'in der Kopie');
        gleich(7, $kopie->datenbankStand());
        $kopie = null;
        $nb = null;
    } finally {
        foreach (glob($ordner . '/*') ?: [] as $datei) {
            unlink($datei);
        }
        rmdir($ordner);
    }

    // Stand 6 nachstellen: ohne die Spalte.
    $db = nb_db_oeffnen(':memory:');
    $nb = new Notbetreuung($db);
    beispielKinder($nb, 4, 4, 6);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 3, zeit('2026-12-02 07:00'));
    $db->exec('ALTER TABLE tage DROP COLUMN abholen_bis');
    $db->exec('PRAGMA user_version = 6');
    $alt = $nb->tagNachId($tag);
    wahr(!array_key_exists('abholen_bis', $alt), 'alter Stand ohne die Spalte');
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    $neu = $nb->tagNachId($tag);
    gleich(null, $neu['abholen_bis'], 'die Spalte ist da und leer');
    unset($neu['abholen_bis']);
    gleich($alt, $neu, 'der Tag ist sonst unverändert');
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn(), 'ein zweiter Aufruf ändert nichts');
    // Ein älterer Stand der App legt Tage ohne die Spalte an: keine Abholzeit.
    $db->exec("INSERT INTO tage (datum, bereich, plaetze, haelfte_vorn, status, gezaehlt, ausgeloest_am) VALUES ('2026-12-03', 'U3', 3, 'A', 'offen', 0, '2026-12-03 07:00:00')");
    gleich([], Notbetreuung::abholZeilen($nb->tageAm('2026-12-03')));
});

// ------------------------------------------------------------ durch die Seiten

test('Durch die Seiten: die Leitung trägt die Abholzeit beim Auslösen und am Tag ein, eine falsche wird abgelehnt; die Eltern sehen sie', function (): void {
    abHilfen();
    $cgi = seitenCgi();
    if ($cgi === null) {
        uebersprungen('php-cgi fehlt');
        return;
    }
    $app = new SeitenApp($cgi);
    $datum = seitenDatum();
    $adresse = '/admin?seite=tag&datum=' . $datum;
    $app->anmelden('l');
    $app->schicken('l', '/admin?seite=kinder', ['aktion' => 'import', 'seite' => 'kinder', 'liste' => SEITEN_LISTE]);

    // Beim Auslösen eine falsche Abholzeit: nichts ausgelöst, die Eingaben stehen wieder da.
    $ausloesen = ['aktion' => 'ausloesen', 'bestaetigung' => 'rot', 'seite' => 'tag', 'datum' => $datum, 'bereich' => 'UE3', 'plaetze' => '5'];
    $seite = $app->schicken('l', $adresse, $ausloesen + ['abholen' => '25:00']);
    enthaelt('Gib die Abholzeit bitte als Uhrzeit an', $seite['text']);
    gleich(null, $app->nb()->tag($datum, 'UE3'), 'nicht ausgelöst');

    $seite = $app->schicken('l', $adresse, $ausloesen + ['abholen' => '14:00']);
    enthaelt('Ü3 ist ausgelöst.', $seite['text']);
    $tagId = (int) $app->nb()->tag($datum, 'UE3')['id'];
    gleich('14:00', $app->nb()->tagNachId($tagId)['abholen_bis']);
    enthaelt('name="abholen" value="14:00"', $seite['text']);

    $felder = ['aktion' => 'abholen', 'seite' => 'tag', 'datum' => $datum, 'tag_id' => (string) $tagId];
    $seite = $app->schicken('l', $adresse, $felder + ['abholen' => '15:15']);
    enthaelt('Die Abholzeit ist gespeichert. Die Eltern sehen jetzt „Abholung bis 15:15“.', $seite['text']);
    gleich('15:15', $app->nb()->tagNachId($tagId)['abholen_bis']);

    $seite = $app->schicken('l', $adresse, $felder + ['abholen' => '15 Uhr']);
    enthaelt('Gib die Abholzeit bitte als Uhrzeit an, zum Beispiel 14:00, oder lass das Feld leer. Es ist nichts geändert.', $seite['text']);
    gleich('15:15', $app->nb()->tagNachId($tagId)['abholen_bis'], 'falsch: nichts geändert');

    // Die Eltern sehen sie.
    enthaelt('Ü3: Abholung bis 15:15', $app->anfrage('e1', 'GET', '/?tag=' . $datum)['text'], 'Eltern-Seite');

    // Ohne Anmeldung oder ohne Formular-Schutz: nichts geändert.
    $app->anfrage('fremd', 'POST', '/admin', $felder + ['abholen' => '09:00', 'schutz' => $app->schutz('fremd', '/admin')]);
    $app->anfrage('l', 'POST', '/admin', $felder + ['abholen' => '09:00', 'schutz' => 'falsch']);
    gleich('15:15', $app->nb()->tagNachId($tagId)['abholen_bis'], 'nichts geändert');

    $seite = $app->schicken('l', $adresse, $felder + ['abholen' => '']);
    enthaelt('Die Abholzeit ist herausgenommen. Die Eltern sehen keine mehr.', $seite['text']);
    gleich(null, $app->nb()->tagNachId($tagId)['abholen_bis']);
    enthaeltNicht('Abholung bis', $app->anfrage('e1', 'GET', '/?tag=' . $datum)['text'], 'Eltern-Seite ohne Abholzeit');
});
