<?php
// Die Seite für ein Bild von README und Handbuch (docs/bilder/): eine Seite der
// Demo ohne die Teile, die es nur in der Demo gibt. So zeigen die Bilder die
// App, wie Eltern, Leitung und Technik sie wirklich sehen.
// Nur Funktionen: docs/demo-erzeugen.php und tests/test_demo.php laden die Datei.

declare(strict_types=1);

/** Die Teile, die es nur in der Demo gibt: die Leiste oben, die Kästen der zwei Startseiten und die Kästen der Rundgänge. */
const DEMO_NUR_DEMO = [
    '#<nav class="demo-hinweis"[^>]*>.*?</nav>#s',
    '#<section class="demo-start"[^>]*>.*?</section>#s',
    '#<section class="demo-rundgang"[^>]*>.*?</section>#s',
];

/** Das HTML einer Seite der Demo ohne Leiste und ohne Demo-Kästen. */
function demoBildQuelle(string $html): string
{
    return (string) preg_replace(DEMO_NUR_DEMO, '', $html);
}
