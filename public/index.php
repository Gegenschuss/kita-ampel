<?php
// Einziger Einstieg im Netz. Aller übrige Code liegt außerhalb von public/.

declare(strict_types=1);

require dirname(__DIR__) . '/src/start.php';

Web::start();
