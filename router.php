<?php
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// /blog, /blog/ et /blog/index.html -> accueil
// (302 en test, passe en 301 une fois validé, comme dans le .htaccess)
if (preg_match('#^/blog/?(index\.html)?$#', $uri)) {
    header("Location: /", true, 302);
    exit;
}

// /index.html -> /
if ($uri === '/index.html') {
    header("Location: /", true, 301);
    exit;
}

$dist = __DIR__ . (getenv('DEV_MODE') === '1' ? '/dist_dev' : '/dist');
$file = $dist . $uri;

// Dossier existant : on cherche un index.html à l'intérieur
if (is_dir($file)) {
    $file = rtrim($file, '/') . '/index.html';
}

// Ne sert que des fichiers situés dans le dossier du site (bloque les "/../")
$root = realpath($dist);
$real = realpath($file);

if ($real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real)) {
    $ext = pathinfo($file, PATHINFO_EXTENSION);
    if ($ext === 'css') {
        header('Content-Type: text/css');
    } elseif ($ext === 'js') {
        header('Content-Type: application/javascript');
    } else {
        header('Content-Type: ' . mime_content_type($file));
    }

    readfile($file);
    exit;
}

http_response_code(404);
include $dist . '/404.html';
