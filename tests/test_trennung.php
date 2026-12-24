<?php
// Im Repository steht nur, was jede Kita brauchen kann.
//
// Dieser Test geht alle Dateien durch, die Git mitführt (auch neue, noch nicht
// eingetragene, die nicht ausgenommen sind), und schlägt fehl bei:
// - einem Verweis auf eine Nachricht im Chat oder eine Karte (das Wort „Chat“,
//   „Karte“ oder „Nachricht“ und dahinter eine Zahl mit fünf Ziffern),
// - einer Datei public/logo.png (das Logo liegt im Ordner der Kita),
// - einem der verbotenen Wörter: dem Namen der Kita und den Wörtern aus der
//   Liste woerter.txt im echten Ordner der Kita (eine Zeile je Wort).
//   Genau eine Ausnahme: der volle Name, wer die App gebaut hat (NB_GEBAUT_VON in
//   tests/run.php), wird vor der Suche aus dem Text genommen.
//
// Die verbotenen Wörter stehen absichtlich nicht hier, sonst stünden sie wieder
// im Repository. Der echte Ordner ist privat/kita im Haupt-Projektordner (von Git
// ausgenommen), auch beim Lauf aus einer Arbeitskopie; einen anderen nennt man beim Start:
//   APP_KITA_DIR=/pfad/zum/ordner/der/kita php tests/run.php trennung
// Gibt es keinen, prüft der Test nur die allgemeinen Muster und sagt, dass der Teil
// mit den Wörtern übersprungen ist.
//
// Dazu die Vornamen der echten Kinder: liegt im echten Ordner der Kita eine
// Datei kinder.txt (ein Vorname je Zeile), darf keiner davon im Repository
// stehen, als ganzes Wort, groß und klein egal, auch nicht im Dateinamen. Der
// Test nennt nur die Dateien, nie den Namen. Ohne die Datei sagt er, dass der
// Teil übersprungen ist. Ein Test mit einer Attrappe (ausgedachte Namen in einem
// Wegwerf-Ordner) prüft, dass die Suche trifft und keinen Namen verrät.
//
// Im Repository liegt nur der Quellcode. Ein zweiter Test prüft, dass
// keine Arbeitsdatei der Werkzeuge (Regeln, Notizen, Einstellungen) mitkommt
// und kein Text den Namen eines solchen Werkzeugs trägt. Die Namen setzt der
// Test aus Teilen zusammen, damit er sich nicht selbst findet.
//
// Ein dritter Test prüft, dass kein Text eine Aufgaben-Nummer trägt (ein „#“
// und vier Ziffern). Die Nummer gehört in den Titel des Commits, nicht in den
// Code, die Tests oder die Texte. Bilder (Dateien mit Null-Byte) prüft er nicht.

declare(strict_types=1);

/** @return array<int,string>|null die Dateien relativ zum Repository, oder null ohne Git */
function trennungDateien(): ?array
{
    $wurzel = nb_wurzel();
    if (!is_dir($wurzel . '/.git') && !is_file($wurzel . '/.git')) {
        return null;
    }
    $aus = [];
    $code = 1;
    exec('git -C ' . escapeshellarg($wurzel) . ' ls-files -z --cached --others --exclude-standard 2>/dev/null', $aus, $code);
    if ($code !== 0) {
        return null;
    }
    $liste = array_filter(explode("\0", implode("\n", $aus)), static fn (string $d): bool => $d !== '');
    return array_values(array_unique($liste));
}

/**
 * Der echte Ordner der Kita mit aufgelöstem Pfad, oder null, wenn es ihn nicht gibt
 * oder er im Repository liegt, wie die Beispiel-Fassung. Nur privat/kita darf dort
 * liegen: Git nimmt den Ordner aus.
 */
function trennungOrdner(?string $ordner): ?string
{
    if ($ordner === null || $ordner === '' || !is_dir($ordner)) {
        return null;
    }
    $echt = realpath($ordner);
    $wurzel = realpath(nb_wurzel());
    if ($echt === false || $wurzel === false) {
        return null;
    }
    $imRepository = strpos($echt . '/', $wurzel . '/') === 0;
    return $imRepository && $echt !== $wurzel . '/privat/kita' ? null : $echt;
}

/**
 * Die verbotenen Wörter aus dem echten Ordner der Kita, oder null ohne einen
 * solchen Ordner (siehe trennungOrdner).
 *
 * @return array<int,string>|null
 */
function trennungWoerter(): ?array
{
    $echt = trennungOrdner($GLOBALS['nb_kita_echt'] ?? null);
    if ($echt === null) {
        return null;
    }
    $woerter = [];
    $name = nb_env_lesen($echt . '/kita.txt')['NAME'] ?? '';
    if (trim($name) !== '') {
        $woerter[] = trim($name);
    }
    $liste = is_file($echt . '/woerter.txt') ? file($echt . '/woerter.txt', FILE_IGNORE_NEW_LINES) : [];
    foreach ($liste ?: [] as $zeile) {
        $zeile = trim($zeile);
        if ($zeile !== '' && $zeile[0] !== '#') {
            $woerter[] = $zeile;
        }
    }
    return array_values(array_unique($woerter));
}

/**
 * Was in einem Text gegen die Trennung verstößt. Nennt nur die Art des Treffers
 * und die Nummer des Worts in der Liste, nie das Wort oder die Zeile selbst.
 * Der volle Name aus NB_GEBAUT_VON (groß und klein egal) zählt nicht; jedes Wort
 * der Liste, das sonst noch im Text steht, schon.
 *
 * @param array<int,string> $woerter
 * @return array<int,string>
 */
function trennungTreffer(string $text, array $woerter): array
{
    $treffer = [];
    if (preg_match('/\b(chat|karte|nachricht)\b\D{0,3}\d{5,}\b/i', $text) === 1) {
        $treffer[] = 'Verweis auf Chat oder Karte';
    }
    $text = str_ireplace(NB_GEBAUT_VON, ' ', $text);
    foreach ($woerter as $nr => $wort) {
        $muster = '/' . preg_quote($wort, '/') . '/iu';
        $gefunden = @preg_match($muster, $text);
        if ($gefunden === false) {
            $gefunden = stripos($text, $wort) !== false ? 1 : 0; // kein gültiges UTF-8 (z. B. ein Bild)
        }
        if ($gefunden === 1) {
            $treffer[] = 'verbotenes Wort Nr. ' . ($nr + 1);
        }
    }
    return $treffer;
}

test('das Muster für Chat und Karte trifft, was es soll, und sonst nichts', function (): void {
    $zahl = '3' . '1520';
    foreach (['Chat ' . $zahl, 'Karte ' . $zahl, '(Name, Karte ' . $zahl . ')', 'chat-' . $zahl, 'Nachricht ' . $zahl] as $text) {
        gleich(['Verweis auf Chat oder Karte'], trennungTreffer($text, []), $text);
    }
    foreach (['#' . '1234', 'Karte „Link für die Eltern“', 'die Karte 3', 'Chat 2026', 'chat_id 12345678', 'Kartei 12345'] as $text) {
        gleich([], trennungTreffer($text, []), $text);
    }
    gleich(['verbotenes Wort Nr. 2'], trennungTreffer('Kita Sonnenblume Musterstadt', ['Igelbau', 'SONNENBLUME']), 'Wort, groß und klein egal');
    gleich([], trennungTreffer('Kita Beispiel', ['Igelbau']), 'kein Treffer');

    // Die eine Ausnahme: der volle Name aus der festen Angabe. Vorname und voller
    // Name stehen hier als Wörter der Liste, aus der Angabe zusammengesetzt.
    $voll = NB_GEBAUT_VON;
    $vor = explode(' ', $voll)[0];
    wahr($vor !== '' && $vor !== $voll, 'Die feste Angabe ist ein voller Name');
    $liste = [$vor, $voll];
    gleich([], trennungTreffer('Diese App hat ' . $voll . ' gebaut.', $liste), 'voller Name allein: kein Treffer');
    gleich([], trennungTreffer(strtoupper($voll) . ' und ' . strtolower($voll), $liste), 'voller Name, groß und klein egal: kein Treffer');
    gleich(['verbotenes Wort Nr. 1'], trennungTreffer('Gebaut von ' . $vor . '.', $liste), 'Vorname allein: Treffer');
    gleich(['verbotenes Wort Nr. 1'], trennungTreffer($voll . ' hat sie gebaut, ' . $vor . ' kümmert sich.', $liste), 'voller Name und in derselben Zeile der Vorname allein: Treffer');
    gleich(['verbotenes Wort Nr. 2'], trennungTreffer($voll . ' in der Kita Igelbau', ['Fuchsbau', 'Igelbau']), 'voller Name und ein anderes Wort der Liste: Treffer');
});

test('im Repository kein Verweis auf Chat oder Karte, kein public/logo.png, keiner der verbotenen Wörter', function (): void {
    $dateien = trennungDateien();
    if ($dateien === null) {
        uebersprungen('kein Git-Repository, ohne die Suche nach Namen und Verweisen');
        return;
    }
    wahr(count($dateien) > 20, 'Git nennt die Dateien des Repositorys');
    wahr(!in_array('public/logo.png', $dateien, true) && !is_file(nb_wurzel() . '/public/logo.png'), 'kein public/logo.png');

    $woerter = trennungWoerter();
    if ($woerter === null) {
        echo "        Hinweis: kein echter Ordner der Kita (privat/kita oder APP_KITA_DIR beim Start der Tests);\n"
            . "        geprüft sind nur Chat, Karte und public/logo.png, die Suche nach den verbotenen Wörtern ist übersprungen.\n";
        $woerter = [];
    } elseif ($woerter === []) {
        throw new Fehlschlag('Der Ordner der Kita nennt keine Wörter (NAME in kita.txt oder woerter.txt)');
    }

    $fehler = [];
    foreach ($dateien as $datei) {
        $pfad = nb_wurzel() . '/' . $datei;
        if (!is_file($pfad)) {
            continue;
        }
        foreach (trennungTreffer((string) file_get_contents($pfad), $woerter) as $art) {
            $fehler[] = $datei . ': ' . $art;
        }
        foreach ($woerter as $nr => $wort) {
            if (stripos($datei, $wort) !== false) {
                $fehler[] = $datei . ': verbotenes Wort Nr. ' . ($nr + 1) . ' im Dateinamen';
            }
        }
    }
    gleich([], $fehler, 'Treffer');
});

/**
 * Die Vornamen der echten Kinder aus kinder.txt im Ordner der Kita (ein Vorname
 * je Zeile; leere Zeilen und Zeilen mit „#“ vorn zählen nicht), oder null, wenn
 * es den Ordner (siehe trennungOrdner) oder die Datei nicht gibt.
 *
 * @return array<int,string>|null
 */
function trennungVornamen(?string $ordner): ?array
{
    $echt = trennungOrdner($ordner);
    if ($echt === null || !is_file($echt . '/kinder.txt')) {
        return null;
    }
    $namen = [];
    foreach (file($echt . '/kinder.txt', FILE_IGNORE_NEW_LINES) ?: [] as $zeile) {
        $zeile = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $zeile));
        if ($zeile !== '' && $zeile[0] !== '#') {
            $namen[] = $zeile;
        }
    }
    return array_values(array_unique($namen));
}

/**
 * Die Dateien (relativ zu $wurzel), in denen einer der Vornamen als ganzes Wort
 * steht, groß und klein egal, im Text oder im Dateinamen. Steht der Name im
 * Dateinamen, ist er dort durch „[Vorname]“ ersetzt: Die Liste nennt nie einen
 * Namen. Bilder (Dateien mit Null-Byte) liest sie nicht; der volle Name aus
 * NB_GEBAUT_VON zählt, wie bei den verbotenen Wörtern, nicht.
 *
 * @param array<int,string> $dateien
 * @param array<int,string> $namen
 * @return array<int,string>
 */
function trennungVornamenDateien(string $wurzel, array $dateien, array $namen): array
{
    $muster = array_map(static fn (string $n): string => '/(?<!\p{L})' . preg_quote($n, '/') . '(?!\p{L})/iu', $namen);
    $treffer = [];
    foreach ($dateien as $datei) {
        $pfad = $wurzel . '/' . $datei;
        $text = is_file($pfad) ? (string) file_get_contents($pfad) : '';
        if (strpos($text, "\0") !== false) {
            $text = '';
        }
        // Kein gültiges UTF-8: die kaputten Bytes werden zu „?“, der Rest bleibt lesbar.
        $text = str_ireplace(NB_GEBAUT_VON, ' ', mb_convert_encoding($text, 'UTF-8', 'UTF-8'));
        $name = mb_convert_encoding($datei, 'UTF-8', 'UTF-8');
        $gefunden = false;
        foreach ($muster as $m) {
            if (preg_match($m, $name) === 1) {
                $name = (string) preg_replace($m, '[Vorname]', $name);
                $gefunden = true;
            } elseif (!$gefunden && preg_match($m, $text) === 1) {
                $gefunden = true;
            }
        }
        if ($gefunden) {
            $treffer[] = $name;
        }
    }
    return $treffer;
}

/** Rot, solange einer der Vornamen in einer der Dateien steht; die Meldung nennt nur die Dateien. */
function trennungVornamenPruefen(string $wurzel, array $dateien, array $namen): void
{
    if ($namen === []) {
        throw new Fehlschlag('kinder.txt im Ordner der Kita nennt keinen Vornamen');
    }
    $treffer = trennungVornamenDateien($wurzel, $dateien, $namen);
    if ($treffer !== []) {
        throw new Fehlschlag("Vorname aus kinder.txt in:\n          " . implode("\n          ", $treffer)
            . "\n        Den Namen gegen einen tauschen, der nicht in kinder.txt steht. Der Test nennt ihn absichtlich nicht.");
    }
}

test('Vornamen aus kinder.txt, mit einer Attrappe: rot, solange ein Name in einer Datei steht; die Meldung nennt keinen Namen', function (): void {
    $basis = sys_get_temp_dir() . '/nb-namen-' . bin2hex(random_bytes(6));
    $kita = $basis . '/kita';
    $repo = $basis . '/repo';
    mkdir($kita, 0700, true);
    mkdir($repo, 0700, true);
    try {
        // Ausgedachte Namen, wie sie in keiner Kita stehen; der vierte steht nur in einem Kommentar.
        file_put_contents($kita . '/kinder.txt', "\xEF\xBB\xBFQuirinella\n\n# Zebulonia\n  Balduinus  \nÜlvara\n");
        $namen = trennungVornamen($kita);
        gleich(['Quirinella', 'Balduinus', 'Ülvara'], $namen, 'Namen aus der Attrappe');
        gleich(null, trennungVornamen($basis), 'ohne kinder.txt');
        gleich(null, trennungVornamen(null), 'ohne Ordner');

        $inhalte = [
            'liste.php' => "- Anna\n- quirinella\n",                    // klein geschrieben: Treffer
            'seite.html' => '<td>Quirinellas Platz, Balduinusse</td>', // kein ganzes Wort
            'kommentar.txt' => 'Zebulonia steht nur im Kommentar',     // kein Name der Liste
            'umlaut.txt' => 'ÜLVARA hat heute frei',                   // groß geschrieben, mit Umlaut
            'bild.png' => "\x89PNG\0Quirinella",                         // Bild: nicht gelesen
            'notiz-quirinella.md' => 'nichts',                         // im Dateinamen
            'kaputt.txt' => "\xff\xfe Balduinus",                        // kein gültiges UTF-8
        ];
        foreach ($inhalte as $datei => $inhalt) {
            file_put_contents($repo . '/' . $datei, $inhalt);
        }
        $dateien = array_keys($inhalte);
        gleich(['liste.php', 'umlaut.txt', 'notiz-[Vorname].md', 'kaputt.txt'], trennungVornamenDateien($repo, $dateien, $namen), 'Treffer');

        $meldung = '';
        try {
            trennungVornamenPruefen($repo, $dateien, $namen);
        } catch (Fehlschlag $e) {
            $meldung = $e->getMessage();
        }
        wahr(strpos($meldung, 'liste.php') !== false && strpos($meldung, 'kaputt.txt') !== false, 'rot, solange ein Name in einer Datei steht, mit den Dateien');
        foreach ($namen as $nr => $name) {
            wahr(mb_stripos($meldung, $name) === false, 'die Meldung nennt den Namen Nr. ' . ($nr + 1) . ' nicht');
        }

        // Die Namen weg: grün.
        file_put_contents($repo . '/liste.php', "- Anna\n- Ben\n");
        file_put_contents($repo . '/umlaut.txt', 'Ein Kind hat heute frei');
        file_put_contents($repo . '/kaputt.txt', "\xff\xfe Ben");
        rename($repo . '/notiz-quirinella.md', $repo . '/notiz.md');
        $dateien = ['liste.php', 'seite.html', 'kommentar.txt', 'umlaut.txt', 'bild.png', 'notiz.md', 'kaputt.txt'];
        gleich([], trennungVornamenDateien($repo, $dateien, $namen), 'ohne die Namen');
        trennungVornamenPruefen($repo, $dateien, $namen);

        file_put_contents($kita . '/kinder.txt', "# leer\n\n");
        gleich([], trennungVornamen($kita), 'kinder.txt ohne Namen');
        wahr(strpos(wirftFehlschlag(static fn () => trennungVornamenPruefen($repo, $dateien, [])), 'keinen Vornamen') !== false, 'leere kinder.txt ist rot');
    } finally {
        foreach ([$kita, $repo] as $ordner) {
            foreach (glob($ordner . '/*') ?: [] as $datei) {
                unlink($datei);
            }
            rmdir($ordner);
        }
        rmdir($basis);
    }
});

/** Die Meldung eines Fehlschlags der Arbeit; geht sie durch, ist das selbst ein Fehlschlag. */
function wirftFehlschlag(callable $arbeit): string
{
    try {
        $arbeit();
    } catch (Fehlschlag $e) {
        return $e->getMessage();
    }
    throw new Fehlschlag('erwartet rot, es ging aber durch');
}

test('im Repository keiner der echten Vornamen aus kinder.txt im Ordner der Kita', function (): void {
    $dateien = trennungDateien();
    if ($dateien === null) {
        uebersprungen('kein Git-Repository, ohne die Suche nach Vornamen');
        return;
    }
    $namen = trennungVornamen($GLOBALS['nb_kita_echt'] ?? null);
    if ($namen === null) {
        echo "        Hinweis: keine Datei kinder.txt im echten Ordner der Kita (privat/kita oder APP_KITA_DIR beim Start der Tests);\n"
            . "        die Suche nach den Vornamen der Kinder ist übersprungen.\n";
        return;
    }
    trennungVornamenPruefen(nb_wurzel(), $dateien, $namen);
});

test('im Repository nur Quellcode, keine Arbeitsdatei der Werkzeuge, kein Name eines Werkzeugs', function (): void {
    $dateien = trennungDateien();
    if ($dateien === null) {
        uebersprungen('kein Git-Repository, ohne die Suche nach Arbeitsdateien');
        return;
    }
    wahr(count($dateien) > 20, 'Git nennt die Dateien des Repositorys');

    // Aus Teilen zusammengesetzt, sonst fände der Test sich selbst.
    $namen = ['cla' . 'ude', 'kal' . 'mido', 'anthro' . 'pic'];
    $verboten = ['CLA' . 'UDE.md', 'BRIEF-' . 'TEMPLATE.md', 'NOTI' . 'ZEN.md', 'WORKFLOW-' . 'KAL' . 'MIDO.md'];
    $ordner = '.cla' . 'ude/';

    $fehler = [];
    foreach ($dateien as $datei) {
        if (in_array(strtolower(basename($datei)), array_map('strtolower', $verboten), true)) {
            $fehler[] = $datei . ': Arbeitsdatei';
        }
        if (stripos($datei, $ordner) === 0) {
            $fehler[] = $datei . ': Ordner mit Einstellungen';
        }
        $pfad = nb_wurzel() . '/' . $datei;
        $text = is_file($pfad) ? (string) file_get_contents($pfad) : '';
        foreach ($namen as $nr => $name) {
            if (stripos($datei, $name) !== false) {
                $fehler[] = $datei . ': Name Nr. ' . ($nr + 1) . ' im Dateinamen';
            }
            if (stripos($text, $name) !== false) {
                $fehler[] = $datei . ': Name Nr. ' . ($nr + 1) . ' im Text';
            }
        }
    }
    gleich([], $fehler, 'Treffer');
});

/**
 * Die Zeilen eines Texts mit einer Aufgaben-Nummer: ein „#“ und genau vier
 * Ziffern, davor kein „&“, dahinter keine weitere Ziffer und kein Buchstabe
 * a bis f. So bleiben Farbwerte (#666665, #46535a) und Zeichen-Codes erlaubt.
 *
 * @return array<int,int> die Nummern der Zeilen, ab 1
 */
function trennungNummern(string $text): array
{
    $zeilen = [];
    foreach (explode("\n", $text) as $i => $zeile) {
        if (preg_match('/(?<!&)#\d{4}(?![\da-f])/i', $zeile) === 1) {
            $zeilen[] = $i + 1;
        }
    }
    return $zeilen;
}

test('keine Aufgaben-Nummer in Kommentaren, Tests und Texten; das Muster trifft nur Nummern', function (): void {
    // Die Beispiele aus Teilen, sonst fände der Test sich selbst.
    $nr = '#' . '4711';
    foreach (['am Ende ' . $nr, 'in Klammern (' . $nr . ').', '// ' . $nr . ': vor dem Doppelpunkt', '(' . $nr . ', ' . $nr . ')'] as $text) {
        gleich([1], trennungNummern($text), $text);
    }
    foreach (['color: #666665;', 'background: #46535a;', 'color: #33230A;', '&#039;', '&#' . '8211;', '#' . '12345', 'Nr. 4711'] as $text) {
        gleich([], trennungNummern($text), $text);
    }
    gleich([2], trennungNummern("erste Zeile\nzweite " . $nr), 'Nummer der Zeile');

    $dateien = trennungDateien();
    if ($dateien === null) {
        uebersprungen('kein Git-Repository, ohne die Suche nach Aufgaben-Nummern');
        return;
    }
    wahr(count($dateien) > 20, 'Git nennt die Dateien des Repositorys');
    $fehler = [];
    foreach ($dateien as $datei) {
        $pfad = nb_wurzel() . '/' . $datei;
        $inhalt = is_file($pfad) ? (string) file_get_contents($pfad) : '';
        // Nur Texte: in einem Bild (ein Null-Byte darin) sind „#“ und vier Ziffern Zufall der Bytes, keine Nummer.
        if (strpos($inhalt, "\0") !== false) {
            continue;
        }
        foreach (trennungNummern($inhalt) as $zeile) {
            $fehler[] = $datei . ':' . $zeile;
        }
    }
    if ($fehler !== []) {
        throw new Fehlschlag("Aufgaben-Nummer in:\n          " . implode("\n          ", $fehler)
            . "\n        Nummer aus dem Text nehmen; sie gehört in den Titel des Commits.");
    }
});
