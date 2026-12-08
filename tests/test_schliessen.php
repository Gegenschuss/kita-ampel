<?php
// Sperren durch die Leitung, Schließen am Abend, Zählen genau einmal.

declare(strict_types=1);

/** @return array<int,float> Zähler aller Kinder */
function alleZaehler(Notbetreuung $nb): array
{
    $zaehler = [];
    foreach ($nb->kinder(null, false) as $kind) {
        $zaehler[(int) $kind['id']] = (float) $kind['zaehler'];
    }
    return $zaehler;
}

test('Der Tag schließt zur Schließzeit von selbst (Vorgabe 18:00) und zählt', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    gleich('18:00', $nb->schliesszeit());
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    gleich(0, $nb->schliessen(zeit('2026-12-02 17:59')), 'vor 18:00 bleibt der Tag offen');
    gleich('offen', (string) $nb->tagNachId($tag)['status']);
    gleich(0.0, array_sum(alleZaehler($nb)));

    gleich(1, $nb->schliessen(zeit('2026-12-02 18:00')), 'um 18:00 schließt er');
    gleich('geschlossen', (string) $nb->tagNachId($tag)['status']);
    gleich(1, (int) $nb->tagNachId($tag)['gezaehlt']);
    gleich(10.0, array_sum(alleZaehler($nb)), 'die 10 Kinder mit Platz sind gezählt');
});

test('Schließen zählt genau einmal, auch bei vielen Aufrufen', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    $nb->schliessen(zeit('2026-12-02 18:00'));
    $danach = alleZaehler($nb);
    gleich(0, $nb->schliessen(zeit('2026-12-02 18:00')));
    gleich(0, $nb->schliessen(zeit('2026-12-02 23:59')));
    gleich(0, $nb->schliessen(zeit('2026-12-03 08:00')));
    gleich($danach, alleZaehler($nb), 'die Zähler ändern sich nicht noch einmal');
});

test('Sperren und Schließen zählen nicht doppelt', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich('gesperrt', (string) $nb->tagNachId($tag)['status']);
    $nachSperren = alleZaehler($nb);
    gleich(10.0, array_sum($nachSperren));

    gleich(0, $nb->schliessen(zeit('2026-12-02 18:00')), 'ein gesperrter Tag wird am Abend nicht noch einmal gezählt');
    gleich($nachSperren, alleZaehler($nb));
    wirft(function () use ($nb, $tag): void {
        $nb->sperren($tag, zeit('2026-12-02 18:30'));
    }, 'zweimal sperren');
    gleich($nachSperren, alleZaehler($nb));
});

test('Ein verpasster Abend wird beim nächsten Aufruf nachgeholt', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $u3 = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $ue3 = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:35'));
    // Niemand ruft die App am Abend auf. Erster Aufruf zwei Tage später:
    gleich(2, $nb->schliessen(zeit('2026-12-04 07:00')), 'beide Bereiche werden nachträglich geschlossen');
    gleich('geschlossen', (string) $nb->tagNachId($u3)['status']);
    gleich('geschlossen', (string) $nb->tagNachId($ue3)['status']);
    gleich(20.0, array_sum(alleZaehler($nb)));
    foreach ($nb->kinder() as $kind) {
        if ((float) $kind['zaehler'] > 0) {
            gleich('2026-12-02', $kind['letzter_platz'], 'als letzter Platz gilt der Tag der Notbetreuung, nicht der Tag des Nachholens');
        }
    }
});

test('Die Leitung kann die Schließzeit ändern', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $nb->setzeSchliesszeit('16:30');
    gleich('16:30', $nb->schliesszeit());
    $tag = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    gleich(0, $nb->schliessen(zeit('2026-12-02 16:29')));
    gleich(1, $nb->schliessen(zeit('2026-12-02 16:30')));
    gleich('geschlossen', (string) $nb->tagNachId($tag)['status']);
    wirft(function () use ($nb): void {
        $nb->setzeSchliesszeit('25:00');
    }, 'ungültige Uhrzeit');
    wirft(function () use ($nb): void {
        $nb->setzeSchliesszeit('abends');
    }, 'keine Uhrzeit');
    gleich('16:30', $nb->schliesszeit());
});

test('Nach dem Sperren oder Schließen ändern Eltern nichts mehr', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $ohne = array_values(array_diff(array_merge($ids['eulen'], $ids['igel']), $sichere));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    wirft(function () use ($nb, $tag, $sichere): void {
        $nb->schritt($tag, $sichere[0], 'abgabe', 'eltern', zeit('2026-12-02 09:05'));
    }, 'Abgabe nach dem Sperren');
    wirft(function () use ($nb, $tag, $ohne): void {
        $nb->schritt($tag, $ohne[0], 'notplatz', 'eltern', zeit('2026-12-02 09:06'));
    }, 'Notplatz nach dem Sperren');
});

test('Tag wieder öffnen nimmt die Zählung zurück; danach zählt der Tag wieder genau einmal', function (): void {
    $nb = neueApp();
    $ids = beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich(10.0, array_sum(alleZaehler($nb)));

    $nb->wiederOeffnen($tag, zeit('2026-12-02 09:30'));
    gleich('offen', (string) $nb->tagNachId($tag)['status']);
    gleich('2026-12-02 18:00', $nb->schliesstAm($nb->tagNachId($tag)), 'vor der Schließzeit geöffnet: er schließt am selben Abend');
    gleich(0.0, array_sum(alleZaehler($nb)), 'die Zählung ist zurückgenommen');
    gleich(null, $nb->kind($sichere[0])['letzter_platz'], 'auch der letzte Tag mit Platz');

    // Jetzt gibt noch jemand ab; am Abend schließt der Tag von selbst.
    $nb->schritt($tag, $sichere[0], 'abgabe', 'eltern', zeit('2026-12-02 10:00'));
    gleich(1, $nb->schliessen(zeit('2026-12-02 18:00')));
    gleich(9.0, array_sum(alleZaehler($nb)));
    gleich(0.0, zaehler($nb, $sichere[0]));
    gleich(null, $nb->tagNachId($tag)['wieder_offen_am'], 'nach dem Schließen ist nichts mehr gemerkt');
});

// ---------------------------------------------------------------- Wieder öffnen, jederzeit

test('Wieder öffnen: ein gesperrter Tag geht auch nach der Schließzeit wieder auf und bleibt bis zur nächsten Schließzeit offen', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $sichere = mitPlatz($nb, $tag, 'sicher');
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    gleich(0, $nb->schliessen(zeit('2026-12-02 18:00')));
    gleich(10.0, array_sum(alleZaehler($nb)));

    $nb->wiederOeffnen($tag, zeit('2026-12-02 18:30'));
    gleich('offen', (string) $nb->tagNachId($tag)['status']);
    gleich(0, (int) $nb->tagNachId($tag)['gezaehlt']);
    gleich(0.0, array_sum(alleZaehler($nb)), 'die Zählung ist zurückgenommen');
    gleich('2026-12-03 18:00', $nb->schliesstAm($nb->tagNachId($tag)), 'nach der Schließzeit geöffnet: er schließt am nächsten Abend');

    // Der nächste Aufruf der App macht ihn nicht sofort wieder zu.
    gleich(0, $nb->schliessen(zeit('2026-12-02 18:31')));
    gleich(0, $nb->schliessen(zeit('2026-12-03 08:00')));
    gleich(0, $nb->schliessen(zeit('2026-12-03 17:59')));
    gleich('offen', (string) $nb->tagNachId($tag)['status']);
    gleich(0.0, array_sum(alleZaehler($nb)));

    // Offen, aber vorbei: Eltern ändern nur Tage ab heute, die Leitung ändert ihn weiter.
    wirft(static function () use ($nb, $tag, $sichere): void {
        $nb->schritt($tag, $sichere[0], 'abgabe', 'eltern', zeit('2026-12-03 09:00'));
    }, 'Eltern am Tag danach');
    $nb->schritt($tag, $sichere[0], 'abgabe', 'leitung', zeit('2026-12-03 09:00'));

    gleich(1, $nb->schliessen(zeit('2026-12-03 18:00')), 'zur nächsten Schließzeit schließt er von selbst');
    gleich('geschlossen', (string) $nb->tagNachId($tag)['status']);
    gleich(9.0, array_sum(alleZaehler($nb)), 'neu gezählt, genau einmal');
    gleich(0, $nb->schliessen(zeit('2026-12-03 18:01')));
    gleich(9.0, array_sum(alleZaehler($nb)));
    gleich('2026-12-02', $nb->kind($sichere[1])['letzter_platz'], 'als letzter Platz gilt der Tag der Notbetreuung');
});

test('Wieder öffnen: ein am Abend geschlossener Tag geht am selben Abend und Tage später wieder auf', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $erster = $nb->ausloesen('2026-12-02', 'UE3', 15, zeit('2026-12-02 07:30'));
    gleich(1, $nb->schliessen(zeit('2026-12-02 18:00')));

    // Am selben Abend
    $nb->wiederOeffnen($erster, zeit('2026-12-02 19:00'));
    gleich('offen', (string) $nb->tagNachId($erster)['status']);
    gleich(0.0, array_sum(alleZaehler($nb)));
    gleich(0, $nb->schliessen(zeit('2026-12-02 19:01')), 'bleibt beim nächsten Aufruf offen');
    gleich(1, $nb->schliessen(zeit('2026-12-03 18:00')));
    gleich(10.0, array_sum(alleZaehler($nb)));

    // Ein zweiter Notbetreuungstag kommt dazu und schließt.
    $zweiter = $nb->ausloesen('2026-12-04', 'UE3', 15, zeit('2026-12-04 07:30'));
    gleich(1, $nb->schliessen(zeit('2026-12-04 18:00')));
    $vorher = alleZaehler($nb);
    gleich(20.0, array_sum($vorher));
    $nurErster = array_values(array_diff(mitPlatz($nb, $erster), mitPlatz($nb, $zweiter)));
    $beide = array_values(array_intersect(mitPlatz($nb, $erster), mitPlatz($nb, $zweiter)));

    // Tage später öffnet die Leitung den ersten Tag noch einmal.
    $nb->wiederOeffnen($erster, zeit('2026-12-07 10:00'));
    gleich(10.0, array_sum(alleZaehler($nb)), 'nur die Zählung dieses Tages ist zurückgenommen');
    gleich('geschlossen', (string) $nb->tagNachId($zweiter)['status'], 'andere Tage bleiben, wie sie sind');
    foreach ($nurErster as $kindId) {
        gleich(null, $nb->kind($kindId)['letzter_platz'], 'ohne diesen Tag hatte das Kind noch keinen Platz');
    }
    foreach ($beide as $kindId) {
        gleich('2026-12-04', $nb->kind($kindId)['letzter_platz']);
    }
    gleich('2026-12-07 18:00', $nb->schliesstAm($nb->tagNachId($erster)));
    gleich(0, $nb->schliessen(zeit('2026-12-07 10:01')));

    // Die Leitung sperrt ihn selbst: gezählt genau einmal, Stand wie vorher.
    $nb->sperren($erster, zeit('2026-12-07 11:00'));
    gleich('gesperrt', (string) $nb->tagNachId($erster)['status']);
    gleich($vorher, alleZaehler($nb), 'nichts geändert: die Zähler stehen wieder wie vor dem Öffnen');
    foreach ($nurErster as $kindId) {
        gleich('2026-12-02', $nb->kind($kindId)['letzter_platz']);
    }
    gleich(0, $nb->schliessen(zeit('2026-12-07 18:00')));
    gleich($vorher, alleZaehler($nb));

    // Und noch einmal öffnen geht auch.
    $nb->wiederOeffnen($erster, zeit('2026-12-08 08:00'));
    gleich(10.0, array_sum(alleZaehler($nb)));
    gleich(1, $nb->schliessen(zeit('2026-12-08 18:00')));
    gleich($vorher, alleZaehler($nb));
});

test('Wieder öffnen: ein Tag in der Zukunft schließt frühestens an seinem eigenen Abend', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-04', 'U3', 12, zeit('2026-12-02 07:30'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    $nb->wiederOeffnen($tag, zeit('2026-12-02 19:00'));
    gleich('2026-12-04 18:00', $nb->schliesstAm($nb->tagNachId($tag)));
    gleich(0, $nb->schliessen(zeit('2026-12-03 18:00')));
    gleich(0, $nb->schliessen(zeit('2026-12-04 17:59')));
    gleich(1, $nb->schliessen(zeit('2026-12-04 18:00')));
    gleich(10.0, array_sum(alleZaehler($nb)));
});

test('Wieder öffnen: die nächste Schließzeit folgt der Einstellung; ein offener Tag lässt sich nicht öffnen', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    wirft(function () use ($nb, $tag): void {
        $nb->wiederOeffnen($tag, zeit('2026-12-02 08:00'));
    }, 'der Tag ist schon offen');
    wirft(function () use ($nb): void {
        $nb->wiederOeffnen(999, zeit('2026-12-02 08:00'));
    }, 'den Tag gibt es nicht');

    $nb->setzeSchliesszeit('16:30');
    gleich(1, $nb->schliessen(zeit('2026-12-02 16:30')));
    gleich('2026-12-02 16:30', $nb->offenBisNachOeffnen($nb->tagNachId($tag), zeit('2026-12-02 16:00')), 'Vorschau vor der Schließzeit');
    gleich('2026-12-03 16:30', $nb->offenBisNachOeffnen($nb->tagNachId($tag), zeit('2026-12-02 16:30')), 'Vorschau ab der Schließzeit');
    $nb->wiederOeffnen($tag, zeit('2026-12-02 17:00'));
    gleich('2026-12-03 16:30', $nb->schliesstAm($nb->tagNachId($tag)));
    $nb->setzeSchliesszeit('12:00');
    gleich('2026-12-03 12:00', $nb->schliesstAm($nb->tagNachId($tag)), 'geänderte Schließzeit gilt auch für den wieder geöffneten Tag');
    gleich(1, $nb->schliessen(zeit('2026-12-03 12:00')));
});

test('Wieder öffnen: ein wieder geöffneter Tag lässt sich wie jeder offene Tag zurücknehmen', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    gleich(1, $nb->schliessen(zeit('2026-12-02 18:00')));
    wirft(function () use ($nb, $tag): void {
        $nb->tagLoeschen($tag);
    }, 'geschlossener Tag');
    $nb->wiederOeffnen($tag, zeit('2026-12-03 08:00'));
    $nb->tagLoeschen($tag);
    gleich(null, $nb->tagNachId($tag));
    gleich(0.0, array_sum(alleZaehler($nb)), 'nichts bleibt gezählt');
});

test('Zeitangaben in Worten: heute, morgen, Datum', function (): void {
    gleich('heute um 18:00 Uhr', nb_wann('2026-12-02 18:00', '2026-12-02'));
    gleich('morgen um 18:00 Uhr', nb_wann('2026-12-03 18:00', '2026-12-02'));
    gleich('morgen um 18:00 Uhr', nb_wann('2027-01-01 18:00', '2026-12-31'));
    gleich('am 07.12.2026 um 16:30 Uhr', nb_wann('2026-12-07 16:30', '2026-12-02'));
    gleich('07.12.2026 um 16:30 Uhr', nb_wann('2026-12-07 16:30', '2026-12-02', false));
});

test('Ältere Datenbank ohne wieder_offen_am: die Spalte kommt von selbst dazu, die Daten bleiben', function (): void {
    $db = nb_db_oeffnen(':memory:');
    $nb = new Notbetreuung($db);
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    // Den alten Stand nachstellen: Spalte weg, Datenbank-Stand 1.
    $db->exec('ALTER TABLE tage DROP COLUMN wieder_offen_am');
    $db->exec('PRAGMA user_version = 1');
    $alt = $nb->tagNachId($tag);
    wahr(!array_key_exists('wieder_offen_am', $alt), 'alter Stand ohne die Spalte');
    $zaehlerAlt = alleZaehler($nb);

    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn());
    $neu = $nb->tagNachId($tag);
    gleich(null, $neu['wieder_offen_am'], 'die Spalte ist da und leer');
    unset($neu['wieder_offen_am']);
    gleich($alt, $neu, 'der Tag ist sonst unverändert');
    gleich($zaehlerAlt, alleZaehler($nb));
    nb_schema($db);
    gleich(7, (int) $db->query('PRAGMA user_version')->fetchColumn(), 'ein zweiter Aufruf ändert nichts');

    $nb->wiederOeffnen($tag, zeit('2026-12-02 19:00'));
    gleich('offen', (string) $nb->tagNachId($tag)['status']);
});

test('Ein ausgelöster Tag lässt sich nur zurücknehmen, solange er offen ist', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    $nb->tagLoeschen($tag);
    gleich(null, $nb->tagNachId($tag));
    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:40'));
    $nb->sperren($tag, zeit('2026-12-02 09:00'));
    wirft(function () use ($nb, $tag): void {
        $nb->tagLoeschen($tag);
    }, 'gesperrter Tag');
    gleich(10.0, array_sum(alleZaehler($nb)));
});

// ---------------------------------------------------------------- Ampel

test('Ampel: Grün ohne alles, Gelb je Tag mit Hinweis, Rot schlägt Gelb', function (): void {
    $nb = neueApp();
    beispielKinder($nb);
    gleich('gruen', $nb->ampel('2026-12-02'));
    gleich(null, $nb->gelbAm('2026-12-02'));

    $nb->setzeGelb('2026-12-02', true, "  Zwei Kolleginnen\nsind krank  ", '2026-12-02');
    gleich('gelb', $nb->ampel('2026-12-02'));
    gleich('Zwei Kolleginnen sind krank', $nb->gelbAm('2026-12-02'), 'Hinweis in einer Zeile, ohne Rand');
    gleich('gruen', $nb->ampel('2026-12-03'), 'Gelb gilt nur für den einen Tag');
    gleich(['2026-12-02'], $nb->gelbDatenAb('2026-12-02'));
    gleich([], $nb->gelbDatenAb('2026-12-03'));

    $tag = $nb->ausloesen('2026-12-02', 'U3', 12, zeit('2026-12-02 07:30'));
    gleich('rot', $nb->ampel('2026-12-02'), 'ausgelöst ist Rot, auch wenn Gelb an ist');
    $nb->tagLoeschen($tag);
    gleich('gelb', $nb->ampel('2026-12-02'), 'Auslösen zurückgenommen: wieder Gelb');

    $nb->setzeGelb('2026-12-02', false, '', '2026-12-02');
    gleich('gruen', $nb->ampel('2026-12-02'));
});

test('Ampel: Gelb ohne Hinweis geht, zu langer Hinweis und vergangene Tage nicht; alte Tage fallen heraus', function (): void {
    $nb = neueApp();
    $nb->setzeGelb('2026-12-02', true, '', '2026-12-02');
    gleich('', $nb->gelbAm('2026-12-02'));
    wirft(function () use ($nb): void {
        $nb->setzeGelb('2026-12-03', true, str_repeat('ä', 201), '2026-12-02');
    }, 'Hinweis über 200 Zeichen');
    gleich('gruen', $nb->ampel('2026-12-03'));
    wirft(function () use ($nb): void {
        $nb->setzeGelb('2026-12-01', true, '', '2026-12-02');
    }, 'vergangener Tag');
    wirft(function () use ($nb): void {
        $nb->setzeGelb('kein-datum', true, '', '2026-12-02');
    }, 'kein Datum');

    // Am nächsten Tag schaltet die Leitung etwas: der alte Eintrag ist danach weg.
    $nb->setzeGelb('2026-12-04', true, 'x', '2026-12-03');
    gleich(null, $nb->gelbAm('2026-12-02'));
    gleich('{"2026-12-04":"x"}', $nb->einstellung('ampel_gelb'));

    // Kaputter Inhalt in der Einstellung macht die Ampel grün, nicht die Seite kaputt.
    $nb->setze('ampel_gelb', 'kein json');
    gleich('gruen', $nb->ampel('2026-12-04'));
});
