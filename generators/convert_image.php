<?php
/**
 * Susie - Convertit une image (appelé par build.sh, une fois par image).
 * Usage : php generators/convert_image.php <source> <dossier_sortie> [force]
 * Affiche "converted" ou "skipped" ; code de sortie 1 en cas d'échec.
 */
require __DIR__ . '/../functions.php';

try {
    $src    = $argv[1] ?? '';
    $outdir = $argv[2] ?? '';
    if ($src === '' || $outdir === '') {
        throw new InvalidArgumentException('Usage : convert_image.php <source> <dossier_sortie> [force]');
    }
    if (!is_dir($outdir)) {
        @mkdir($outdir, 0755, true);
    }

    echo susie_image_convert($src, rtrim($outdir, '/'), ($argv[3] ?? '') === 'force'), PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}

