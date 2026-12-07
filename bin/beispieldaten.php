<?php
// Beispieldaten einspielen:   php bin/beispieldaten.php
//
// Legt die Gruppen Eulen und Igel (U3) und Füchse (Ü3) an. Läuft nur, solange
// noch keine Kinder in der Datenbank stehen, damit nichts überschrieben wird.
//
// Alle Namen sind erfunden und mit Absicht keine Vornamen (Pflanzen), damit
// keiner zufällig der Name eines echten Kindes ist.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/start.php';

$nb = new Notbetreuung(nb_db_oeffnen(nb_db_pfad()));

if (count($nb->kinder(null, false)) > 0) {
    fwrite(STDERR, "In der Datenbank stehen schon Kinder. Die Beispieldaten werden nicht eingespielt.\n");
    fwrite(STDERR, 'Datenbank: ' . nb_db_pfad() . "\n");
    exit(1);
}

$liste = <<<'LISTE'
## Eulen (U3)
- Ahorn
- Birke
- Mohn; K.
- Mohn; T.
- Distel
- Efeu
- Farn
- Ginster
- Hasel
- Kiefer

## Igel (U3)
- Lärche
- Moos
- Nelke
- Pappel
- Quitte
- Raps
- Salbei
- Tanne
- Ulme

## Füchse (Ü3)
- Buche
- Clematis
- Dill
- Eibe
- Fichte
- Holunder
- Kastanie
- Kerbel
- Kresse
- Lavendel
- Minze
- Orchidee
- Primel
- Schilf
- Thymian
- Veilchen
- Wacholder
- Weide
- Zeder
- Zimt
LISTE;

$ergebnis = $nb->importieren($liste);

echo $ergebnis['neu'] . ' Kinder in ' . $ergebnis['gruppen'] . " Gruppen angelegt (erfundene Namen).\n";
foreach ($ergebnis['fehler'] as $fehler) {
    echo 'Nicht verstanden: ' . $fehler . "\n";
}
echo 'Datenbank: ' . nb_db_pfad() . "\n";
// Die Eltern-Seite öffnet sich nur mit dem Link des Tages. Davor gehört die Adresse der App,
// lokal zum Beispiel http://localhost:8080. Die Leitung findet ihn auch oben auf ihrer Seite „Tag“.
$jetzt = nb_jetzt();
echo 'Eltern (Link von heute, gilt bis 24 Uhr): /l/' . Notbetreuung::linkAnzeige($nb->elternLink($jetzt->format('Y-m-d'), $jetzt)) . "\n";
echo "Leitung: /admin\n";
exit(count($ergebnis['fehler']) === 0 ? 0 : 1);
