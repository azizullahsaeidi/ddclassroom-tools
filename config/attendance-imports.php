<?php

return [
    // CLI PHP, not the PHP-FPM executable serving the upload request.
    'php_binary' => env('ATTENDANCE_IMPORT_PHP_BINARY', '/usr/bin/php'),
];
