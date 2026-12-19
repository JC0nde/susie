<?php
/**
 * Susie - Images : réglages ([images] dans config.ini) et conversion.
 *
 * Moteurs, du meilleur au plus simple :
 *   cwebp    binaire cwebp (meilleure compression)
 *   gd-webp  extension GD de PHP, sortie WebP
 *   gd       extension GD de PHP, format d'origine (jpg/png) : redimensionne
 *            seulement, quand ce PHP ne sait pas écrire du WebP
 *   copy     ni cwebp ni GD : les images sont copiées telles quelles
 * Dans tous les cas une image n'est jamais agrandie.
 */

/** Réglages de [images], bornés. Valeurs par défaut = comportement historique. */
function susie_image_settings() {
    global $config;
    $c   = $config['images'] ?? [];
    $int = function ($key, $default, $min, $max) use ($c) {
        $v = trim((string) ($c[$key] ?? ''));
        return max($min, min($max, $v === '' ? $default : (int) $v));
    };
    $encoder = strtolower(trim((string) ($c['encoder'] ?? 'auto')));
    return [
        'max_width'    => $int('max_width', 1200, 100, 6000),
        'mobile_width' => $int('mobile_width', 600, 100, 6000),
        'quality'      => $int('quality', 80, 1, 100),
        'encoder'      => in_array($encoder, ['auto', 'cwebp', 'gd'], true) ? $encoder : 'auto',
    ];
}

/** Moteur utilisé. build.sh indique si cwebp est installé (SUSIE_HAS_CWEBP). */
function susie_image_method() {
    static $method = null;
    if ($method !== null) return $method;

    $encoder = susie_image_settings()['encoder'];
    if ($encoder !== 'gd' && getenv('SUSIE_HAS_CWEBP') === '1') return $method = 'cwebp';
    if (extension_loaded('gd') && function_exists('imagewebp')) return $method = 'gd-webp';
    if (extension_loaded('gd')) return $method = 'gd';
    return $method = 'copy';
}

/** Empreinte des réglages : si elle change, les images en cache sont refaites. */
function susie_image_signature() {
    return md5(json_encode([susie_image_settings(), susie_image_method()]));
}

/**
 * Convertit une image source vers $outdir (versions normale et -mobile).
 * Retourne 'skipped' (déjà à jour) ou 'converted'. Lève une exception en cas d'échec.
 */
function susie_image_convert($src, $outdir, $force = false) {
    $s      = susie_image_settings();
    $method = susie_image_method();
    $base   = pathinfo($src, PATHINFO_FILENAME);
    $ext    = strtolower(pathinfo($src, PATHINFO_EXTENSION));
    $outext = in_array($method, ['cwebp', 'gd-webp'], true) ? 'webp' : ($ext === 'jpeg' ? 'jpg' : $ext);

    $targets = ["$base.$outext" => $s['max_width']];
    if ($method !== 'copy') $targets["$base-mobile.$outext"] = $s['mobile_width'];

    // Déjà à jour ?
    $fresh = !$force;
    foreach (array_keys($targets) as $name) {
        $path = "$outdir/$name";
        if (!is_file($path) || filemtime($path) < filemtime($src)) $fresh = false;
    }
    if ($fresh) return 'skipped';

    $size_info = @getimagesize($src);
    $width     = (int) ($size_info[0] ?? 0);
    if ($method !== 'copy' && $width <= 0) {
        throw new RuntimeException("dimensions d'image invalides ou illisibles : $src");
    }

    // Anciennes versions dans un autre format (changement de moteur) : à retirer,
    // sinon une vieille image existante pourrait encore être préférée aux nouvelles.
    $candidates = array_merge(
        glob($outdir . '/' . $base . '.*') ?: [],
        glob($outdir . '/' . $base . '-mobile.*') ?: []
    );
    foreach (array_unique($candidates) as $old) {
        if (is_file($old) && preg_match('/\.(webp|jpe?g|png)$/i', $old)) {
            @unlink($old);
        }
    }

    foreach ($targets as $name => $max) {
        $target = ($width > 0 && $width > $max) ? $max : 0; // 0 = taille d'origine
        $to     = "$outdir/$name";

        if ($method === 'copy') {
            if (!copy($src, $to)) throw new RuntimeException("copie impossible : $src");
        } elseif ($method === 'cwebp') {
            $cmd = 'cwebp -quiet -q ' . $s['quality'] . ($target ? ' -resize ' . $target . ' 0' : '')
                 . ' ' . escapeshellarg($src) . ' -o ' . escapeshellarg($to) . ' 2>&1';
            exec($cmd, $output, $code);
            if ($code !== 0) throw new RuntimeException("cwebp a échoué sur $src : " . implode(' ', $output));
        } else {
            susie_image_gd($src, $ext, $to, $outext, $target, $s['quality']);
        }
    }
    return 'converted';
}

/** Redimensionne et enregistre avec GD, en gardant la transparence. */
function susie_image_gd($src, $ext, $to, $outext, $target_width, $quality) {
    $im = $ext === 'png' ? @imagecreatefrompng($src) : @imagecreatefromjpeg($src);
    if (!$im) throw new RuntimeException("image illisible : $src");

    imagepalettetotruecolor($im);
    if ($target_width) {
        $scaled = imagescale($im, $target_width, -1, IMG_BICUBIC);
        if (!$scaled) {
            imagedestroy($im);
            throw new RuntimeException("redimensionnement impossible : $src");
        }
        imagedestroy($im);
        $im = $scaled;
    }
    imagealphablending($im, false);
    imagesavealpha($im, true);

    $ok = $outext === 'webp' ? imagewebp($im, $to, $quality)
        : ($outext === 'png' ? imagepng($im, $to, 9) : imagejpeg($im, $to, $quality));
    imagedestroy($im);
    if (!$ok) throw new RuntimeException("écriture impossible : $to");
}
