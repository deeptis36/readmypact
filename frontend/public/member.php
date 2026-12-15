<?php

// Apache serves this entry point from frontend/dist alongside the Vue build.
$path = $_SERVER['PATH_INFO'] ?? '';
if (! preg_match('~^/api/v1/documents(?:/[0-9a-f-]{36}/(?:open|review))?$~D', $path) && ! str_starts_with($path, '/api/v1/auth/')) {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2).'/backend/public/index.php';
