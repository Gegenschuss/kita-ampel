<?php
// Die Seite für ein Bild von README und Handbuch (docs/bilder/): eine Seite der
// Demo ohne die Teile, die es nur in der Demo gibt. So zeigen die Bilder die
// App, wie Eltern, Leitung und Technik sie wirklich sehen.
// Nur Funktionen: docs/demo-erzeugen.php und tests/test_demo.php laden die Datei.

declare(strict_types=1);

/** Der Hinweis „Neu hier?“ oben auf der Eltern-Seite (in der App einmal je Gerät): er zeigt auf die Demo, in der Demo fällt er weg. */
const DEMO_NEU_HIER = '#<aside class="neu-hier"[^>]*>.*?</aside>#s';

/** Was nicht ins Bild gehört: die Teile, die es nur in der Demo gibt (die Leiste oben, der Kasten der zwei Startseiten). */
const DEMO_NUR_DEMO = [
    '#<nav class="demo-hinweis"[^>]*>.*?</nav>#s',
    '#<section class="demo-start"[^>]*>.*?</section>#s',
];

/** Das HTML einer Seite der Demo ohne Leiste und ohne den Kasten der Startseite. */
function demoBildQuelle(string $html): string
{
    return (string) preg_replace(DEMO_NUR_DEMO, '', $html);
}
