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
//   src/kern.php), wird vor der Suche aus dem Text genommen.
//
// Die verbotenen Wörter stehen absichtlich nicht hier, sonst stünden sie wieder
// im Repository. Den echten Ordner nennt man beim Start der Tests:
//   APP_KITA_DIR=/pfad/zum/ordner/der/kita php tests/run.php trennung
// Ohne ihn prüft der Test nur die allgemeinen Muster und sagt, dass der Teil
// mit den Wörtern übersprungen ist.
//
// Im Repository liegt nur der Quellcode. Ein zweiter Test prüft, dass
// keine Arbeitsdatei der Werkzeuge (Regeln, Notizen, Einstellungen) mitkommt
// und kein Text den Namen eines solchen Werkzeugs trägt. Die Namen setzt der
// Test aus Teilen zusammen, damit er sich nicht selbst findet.
//
// Ein dritter Test prüft, dass kein Text eine Aufgaben-Nummer trägt (ein „#“
// und vier Ziffern). Die Nummer gehört in den Titel des Commits, nicht in den
// Code, die Tests oder die Texte.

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
 * Die verbotenen Wörter aus dem echten Ordner der Kita, oder null, wenn keiner
 * angegeben ist (oder er im Repository liegt, wie die Beispiel-Fassung).
 *
 * @return array<int,string>|null
 */
function trennungWoerter(): ?array
{
    $ordner = $GLOBALS['nb_kita_echt'] ?? null;
    if (!is_string($ordner) || $ordner === '' || !is_dir($ordner)) {
        return null;
    }
    $echt = realpath($ordner);
    $wurzel = realpath(nb_wurzel());
    if ($echt === false || $wurzel === false || strpos($echt . '/', $wurzel . '/') === 0) {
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
    foreach (['#' . '9264', 'Karte „Link für die Eltern“', 'die Karte 3', 'Chat 2026', 'chat_id 12345678', 'Kartei 12345'] as $text) {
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
        echo "        Hinweis: kein Git-Repository, die Suche nach Namen und Verweisen ist übersprungen.\n";
        return;
    }
    wahr(count($dateien) > 20, 'Git nennt die Dateien des Repositorys');
    wahr(!in_array('public/logo.png', $dateien, true) && !is_file(nb_wurzel() . '/public/logo.png'), 'kein public/logo.png');

    $woerter = trennungWoerter();
    if ($woerter === null) {
        echo "        Hinweis: kein echter Ordner der Kita angegeben (APP_KITA_DIR beim Start der Tests);\n"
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

test('im Repository nur Quellcode, keine Arbeitsdatei der Werkzeuge, kein Name eines Werkzeugs', function (): void {
    $dateien = trennungDateien();
    if ($dateien === null) {
        echo "        Hinweis: kein Git-Repository, die Suche nach Arbeitsdateien ist übersprungen.\n";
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
        echo "        Hinweis: kein Git-Repository, die Suche nach Aufgaben-Nummern ist übersprungen.\n";
        return;
    }
    wahr(count($dateien) > 20, 'Git nennt die Dateien des Repositorys');
    $fehler = [];
    foreach ($dateien as $datei) {
        $pfad = nb_wurzel() . '/' . $datei;
        foreach (trennungNummern(is_file($pfad) ? (string) file_get_contents($pfad) : '') as $zeile) {
            $fehler[] = $datei . ':' . $zeile;
        }
    }
    if ($fehler !== []) {
        throw new Fehlschlag("Aufgaben-Nummer in:\n          " . implode("\n          ", $fehler)
            . "\n        Nummer aus dem Text nehmen; sie gehört in den Titel des Commits.");
    }
});
