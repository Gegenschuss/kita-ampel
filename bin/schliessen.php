<?php
// Offene Tage nach der Schließzeit schließen und zählen:   php bin/schliessen.php
//
// Dabei läuft einmal am Tag auch das Aufräumen: IP-Adressen leeren, alte Tage
// löschen, alte Fehlversuche löschen. Die App holt das alles bei jedem
// Aufruf selbst nach; ein Zeitplan sorgt dafür, dass es auch ohne Aufruf
// passiert. Auf dem Server startet es jede Nacht app-NAME-taeglich.timer
// (server/remote/app-anlegen.sh). Mehrfaches Starten zählt nichts doppelt.
//
// Der Zeitplan muss dieselben Angaben APP_DATA_DIR (und APP_TIMEZONE, falls
// gesetzt) bekommen wie die App. Die Ausgabe landet im Protokoll des Servers:
// nur Uhrzeit und Zahl, keine IP und kein Name.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/start.php';

$nb = new Notbetreuung(nb_db_oeffnen(nb_db_pfad()));
$jetzt = nb_jetzt();
$anzahl = $nb->schliessen($jetzt);

echo $jetzt->format('Y-m-d H:i') . ': ' . $anzahl . " Tag(e) geschlossen und gezählt.\n";
