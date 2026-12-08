<?php
// Die Seite für ein Bild von README und Handbuch (docs/bilder/): eine Seite der
// Demo ohne die Teile, die es nur in der Demo gibt. So zeigen die Bilder die
// App, wie Eltern, Leitung und Technik sie wirklich sehen.
// Nur Funktionen: docs/demo-erzeugen.php und tests/test_demo.php laden die Datei.

declare(strict_types=1);

/** Der Hinweis auf den Rundgang oben auf der Eltern-Seite (in der App einmal je Gerät, in der Demo immer). */
const DEMO_RUNDGANG_HINWEIS = '#<aside class="rundgang-hinweis"[^>]*>.*?</aside>#s';

/**
 * Was nicht ins Bild gehört: die Teile, die es nur in der Demo gibt (die Leiste oben, die Kästen der zwei
 * Startseiten und der Rundgänge, die Abdunkelung und die Hervorhebung des Ziels), und der Hinweis auf den Rundgang.
 */
const DEMO_NUR_DEMO = [
    '#<nav class="demo-hinweis"[^>]*>.*?</nav>#s',
    '#<section class="demo-start"[^>]*>.*?</section>#s',
    '#<section class="demo-rundgang"[^>]*>.*?</section>#s',
    '#<div class="demo-dunkel"[^>]*></div>#',
    '# data-demo-ziel style="[^"]*"#',
    DEMO_RUNDGANG_HINWEIS,
];

/** Das HTML einer Seite der Demo ohne Leiste, ohne Demo-Kästen, ohne Abdunkelung und ohne Hinweis auf den Rundgang. */
function demoBildQuelle(string $html): string
{
    return (string) preg_replace(DEMO_NUR_DEMO, '', $html);
}
