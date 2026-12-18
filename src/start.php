<?php
// Lädt den Code der App. Wird von public/index.php, den Skripten in bin/ und den Tests eingebunden.

declare(strict_types=1);

require_once __DIR__ . '/kern.php';
require_once __DIR__ . '/Vergabe.php';
require_once __DIR__ . '/Ntfy.php';
require_once __DIR__ . '/Qr.php';
require_once __DIR__ . '/Mail.php';
require_once __DIR__ . '/NotbetreuungAbholzeit.php';
require_once __DIR__ . '/NotbetreuungAusloesen.php';
require_once __DIR__ . '/NotbetreuungTauschen.php';
require_once __DIR__ . '/NotbetreuungElternLink.php';
require_once __DIR__ . '/NotbetreuungBenachrichtigung.php';
require_once __DIR__ . '/Notbetreuung.php';
require_once __DIR__ . '/AnsichtEltern.php';
require_once __DIR__ . '/AnsichtAdmin.php';
require_once __DIR__ . '/AnsichtTechnik.php';
require_once __DIR__ . '/Ansicht.php';
require_once __DIR__ . '/Web.php';
