#!/usr/bin/env php
<?php

declare(strict_types=1);

// Liveness of the container, as `/ping` of the web server reports it. The readiness of the
// database is `/api/health`, which must not restart a container.

$configuredUrl = getenv('HEALTHCHECK_URL');
$url = is_string($configuredUrl) && $configuredUrl !== ''
    ? $configuredUrl
    : 'http://127.0.0.1:8080/ping';
$context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);

// A refused connection is an answer here, not a warning for the log.
set_error_handler(static fn (): bool => true);
$body = file_get_contents($url, false, $context);
$statusLine = $http_response_header[0] ?? '';

exit($body !== false && preg_match('{^HTTP/\S+ 2\d\d}', $statusLine) === 1 ? 0 : 1);
