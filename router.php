<?php
// router.php - used with php -S to serve static files from project root,
// and forward everything else to src/index.php (the app front controller).

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Try to serve a real file from the project root (so /assets, /highres-assets, etc. work)
$requestedFile = __DIR__ . $uri;
if ($requestedFile !== false && is_file($requestedFile)) {
    // Let the built-in server serve the requested static file
    return false;
}

// Otherwise forward the request to the app front controller
require __DIR__ . '/src/index.php'; 
