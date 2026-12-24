<?php
// Übersprungene Tests werden gezählt und genannt, nicht still als bestanden gewertet
// (zum Beispiel ohne php-cgi). Der Lauf startet dafür einen zweiten Lauf, der so tut,
// als fehle php-cgi (NB_TEST_OHNE_CGI=1), mit einer kleinen Datei.

declare(strict_types=1);

test('Alle Testdateien zusammen geladen: kein Name einer Funktion oder Konstante doppelt (sonst bricht der ganze Lauf ab)', function (): void {
    $wo = [];
    foreach (glob(__DIR__ . '/*.php') ?: [] as $datei) {
        preg_match_all('/^(?:(function)\s+&?(\w+)\s*\(|const\s+(\w+)\s*=|(?:final\s+|abstract\s+)?class\s+(\w+))/m', (string) file_get_contents($datei), $m, PREG_SET_ORDER);
        foreach ($m as $fund) {
            $wo[($fund[1] ?? '') . ' ' . end($fund)][] = basename($datei);
        }
    }
    wahr(count($wo) > 100, 'Es werden Namen gefunden: ' . count($wo));
    gleich([], array_filter($wo, static fn (array $dateien): bool => count($dateien) > 1));
});

test('Ohne php-cgi: die Seitentests zählen als übersprungen, mit Grund und Zahl; die anderen laufen', function (): void {
    if (getenv('NB_TEST_OHNE_CGI') === '1') {
        return; // nicht in sich selbst
    }
    $rohre = [];
    $lauf = proc_open(
        [PHP_BINARY, __DIR__ . '/run.php', 'test_haertung'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $rohre,
        null,
        ['NB_TEST_OHNE_CGI' => '1', 'PATH' => (string) getenv('PATH')]
    );
    if (!is_resource($lauf)) {
        throw new Fehlschlag('Der zweite Lauf ließ sich nicht starten');
    }
    fclose($rohre[0]);
    $aus = (string) stream_get_contents($rohre[1]);
    $fehler = (string) stream_get_contents($rohre[2]);
    fclose($rohre[1]);
    fclose($rohre[2]);
    $code = proc_close($lauf);
    gleich('', trim($fehler), 'Keine Fehlerausgabe');
    gleich(0, $code, 'Übersprungen ist kein Fehlschlag');
    wahr(strpos($aus, "1 bestanden, 0 fehlgeschlagen, 4 übersprungen\n") !== false, 'Zusammenfassung: ' . $aus);
    wahr(strpos($aus, 'Übersprungen, php-cgi fehlt: 4 Tests (nicht geprüft)') !== false, 'Grund und Zahl: ' . $aus);
    wahr(strpos($aus, '  ÜBER  Seiten: HSTS nur über HTTPS, ohne includeSubDomains (übersprungen: php-cgi fehlt)') !== false, 'Jeder Test mit Namen');
    wahr(strpos($aus, '  ok    Passwörter: Länge in Zeichen') !== false, 'Der Test ohne Seiten läuft');
});
