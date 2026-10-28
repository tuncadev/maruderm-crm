<?php

// Stable public launcher: resolve the live pointer per request, outside PHP's realpath cache.
$target = @readlink(__DIR__.'/current');
if (! is_string($target) || ! preg_match('~^\.\./releases/([a-f0-9]{40})/backend/public$~D', $target, $match)) {
    http_response_code(503);
    exit('Service temporarily unavailable.');
}

require dirname(__DIR__).'/releases/'.$match[1].'/backend/public/index.php';
