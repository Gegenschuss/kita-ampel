<?php
// Die Suche nach verbotenen Wörtern und echten Vornamen (tests/test_trennung.php)
// findet den Ordner der Kita auch ohne APP_KITA_DIR: privat/kita im Haupt-Projektordner,
// auch aus einer Arbeitskopie heraus. Geprüft in einem Wegwerf-Repository mit
// ausgedachten Namen; dort startet ein zweiter Lauf, nur mit tests/test_trennung.php.

declare(strict_types=1);

/**
 * Einen Befehl ohne APP_KITA_DIR und ohne die Angaben eines umgebenden Git-Laufs starten.
 *
 * @param array<int,string> $befehl
 * @return array{0:int,1:string} Rückgabewert und Ausgabe
 */
function ordnerLauf(array $befehl): array
{
    $rohre = [];
    $lauf = proc_open(
        $befehl,
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]],
        $rohre,
        null,
        ['PATH' => (string) getenv('PATH'), 'GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1']
    );
    if (!is_resource($lauf)) {
        throw new Fehlschlag('Der Befehl ließ sich nicht starten: ' . $befehl[0]);
    }
    $aus = (string) stream_get_contents($rohre[1]);
    fclose($rohre[1]);
    return [proc_close($lauf), $aus];
}

/** Ein Wegwerf-Ordner samt Inhalt weg. */
function ordnerWeg(string $ordner): void
{
    $alle = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($ordner, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($alle as $eintrag) {
        $eintrag->isDir() && !$eintrag->isLink() ? rmdir($eintrag->getPathname()) : unlink($eintrag->getPathname());
    }
    rmdir($ordner);
}

test('Ohne APP_KITA_DIR: Vorname und verbotenes Wort aus privat/kita werden gefunden, im Haupt-Ordner und in einer Arbeitskopie', function (): void {
    if (ordnerLauf(['git', '--version'])[0] !== 0) {
        uebersprungen('Git fehlt');
    }
    $basis = sys_get_temp_dir() . '/nb-ordner-' . bin2hex(random_bytes(6));
    $haupt = $basis . '/haupt';
    $kopie = $basis . '/kopie';
    mkdir($haupt . '/src', 0700, true);
    mkdir($haupt . '/tests', 0700);
    try {
        foreach (glob(nb_wurzel() . '/src/*') ?: [] as $datei) {
            if (is_file($datei)) {
                copy($datei, $haupt . '/src/' . basename($datei));
            }
        }
        foreach (['run.php', 'test_trennung.php'] as $datei) {
            copy(__DIR__ . '/' . $datei, $haupt . '/tests/' . $datei);
        }
        file_put_contents($haupt . '/.gitignore', "privat/\n");
        file_put_contents($haupt . '/liste.txt', "Anna\nQuirinella\n");
        file_put_contents($haupt . '/ort.txt', "Kita Zebulonshof\n");
        $git = ['git', '-C', $haupt, '-c', 'user.name=Test', '-c', 'user.email=test@example.org'];
        foreach ([['init', '-q'], ['add', '-A'], ['commit', '-q', '-m', 'Test'], ['worktree', 'add', '-q', $kopie]] as $teil) {
            [$code, $aus] = ordnerLauf(array_merge($git, $teil));
            gleich(0, $code, 'git ' . $teil[0] . ': ' . $aus);
        }

        $vornamen = 'im Repository keiner der echten Vornamen aus kinder.txt im Ordner der Kita';
        $woerter = 'im Repository kein Verweis auf Chat oder Karte, kein public/logo.png, keiner der verbotenen Wörter';

        // Kein Ordner privat/kita (fremder Rechner): nur der Hinweis, kein Fehlschlag.
        [, $aus] = ordnerLauf([PHP_BINARY, $kopie . '/tests/run.php', 'trennung']);
        wahr(strpos($aus, '  ok    ' . $vornamen) !== false && strpos($aus, '  ok    ' . $woerter) !== false, 'ohne den Ordner nicht rot');
        gleich(2, substr_count($aus, 'Hinweis: kein'), 'ohne den Ordner zwei Hinweise');

        mkdir($haupt . '/privat/kita', 0700, true);
        file_put_contents($haupt . '/privat/kita/kinder.txt', "Quirinella\n");
        file_put_contents($haupt . '/privat/kita/woerter.txt', "Zebulonshof\n");
        foreach (['Haupt-Ordner' => $haupt, 'Arbeitskopie' => $kopie] as $wo => $ordner) {
            [$code, $aus] = ordnerLauf([PHP_BINARY, $ordner . '/tests/run.php', 'trennung']);
            // Die Ausgabe selbst nicht in die Meldung nehmen: nur sagen, was fehlt.
            gleich(1, $code, $wo . ': der Lauf ist rot');
            wahr(strpos($aus, '  FEHLT ' . $vornamen) !== false && strpos($aus, "\n          liste.txt\n") !== false, $wo . ': der Vorname ist gefunden, mit der Datei');
            wahr(strpos($aus, '  FEHLT ' . $woerter) !== false && strpos($aus, 'ort.txt: verbotenes Wort Nr. 1') !== false, $wo . ': das Wort ist gefunden, mit der Datei');
            wahr(strpos($aus, 'Hinweis: kein') === false, $wo . ': kein Hinweis auf Übersprungenes');
            wahr(stripos($aus, 'Quirinella') === false && stripos($aus, 'Zebulonshof') === false, $wo . ': die Ausgabe nennt weder Namen noch Wort');
        }
    } finally {
        ordnerWeg($basis);
    }
});
