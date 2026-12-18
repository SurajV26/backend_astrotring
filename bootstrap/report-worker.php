<?php

use App\Services\Reports\ReportRenderer;

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../vendor/autoload.php';

try {
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $bytes = (new ReportRenderer)->render($input);
    for ($offset = 0; $offset < strlen($bytes); $offset += $written) {
        $written = fwrite(STDOUT, substr($bytes, $offset, 65536));
        if (!$written) exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).' at '.basename($e->getFile()).':'.$e->getLine().PHP_EOL);
    exit(1);
}
