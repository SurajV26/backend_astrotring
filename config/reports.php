<?php

return [
    'pdf_workers' => max(1, (int) env('PDF_WORKERS', 2)),
    'php_cli' => env('PDF_PHP_CLI'),
    'fonts' => [
        'en' => env('PDF_FONT_ENGLISH', 'dejavusans'),
        'hi' => env('PDF_FONT_HINDI', 'freeserif'),
    ],
];
