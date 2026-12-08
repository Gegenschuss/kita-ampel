<?php
// Beispieldaten einspielen:   php bin/beispieldaten.php
//
// Legt die Gruppen Eulen und Igel (U3) und Füchse (Ü3) an. Läuft nur, solange
// noch keine Kinder in der Datenbank stehen, damit nichts überschrieben wird.
//
// Die Namen sind gewöhnliche Vornamen, wie sie in vielen Kitas vorkommen.
// Erfunden ist die Zuordnung: die Kinder, ihre Gruppen und alles, was die Demo
// mit ihnen spielt, gibt es so nicht.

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
- Anna
- Ben
- Emma; K.
- Emma; T.
- Fine
- Hanna
- Jonas
- Lea
- Leon
- Mia

## Igel (U3)
- Noah
- Clara
- Paul
- Lina
- Felix
- Ida
- Jannik
- Marie
- Elias

## Füchse (Ü3)
- Emil
- Frieda
- Henri
- Greta
- Jakob
- Lotta
- Karl
- Mila
- Luis
- Nils
- Matteo
- Oskar
- Romy
- Samuel
- Sophie
- Tom
- Wilma
- Anton
- Zoe
- Juna
LISTE;

$ergebnis = $nb->importieren($liste);

echo $ergebnis['neu'] . ' Kinder in ' . $ergebnis['gruppen'] . " Gruppen angelegt (Beispiel-Namen).\n";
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
