#!/usr/bin/env bash
set -eo pipefail
# Le CSS temporaire est supprimé même si le build échoue
trap 'rm -f style.min.css' EXIT
source ./colors.sh

# dev.sh construit dans dist_dev/ (brouillons visibles) : dist/ ne contient
# ainsi que ce qui peut être mis en ligne.
OUT="dist"
if [ "${DEV_MODE:-0}" = "1" ]; then OUT="dist_dev"; fi
BACKUP="${OUT}_old"
# ==============================================================================
# Susie - Suckless Static Site Generator Orchestrator Pipeline
# ==============================================================================

# Initialize microtime benchmark via PHP
START_TIME=$(php -r 'echo microtime(true);')

# ------------------------------------------------------------------------------
# 1. Environment Purge & Workspace Initialization
# ------------------------------------------------------------------------------
rm -rf dist_tmp
mkdir -p dist_tmp/images

if [ -d "$OUT/images" ]; then
    cp -Rp "$OUT/images/." dist_tmp/images/
fi

export BUILD_VERSION=$(date +%Y%m%d%H%M)
date +%s > dist_tmp/build-version.txt

# ------------------------------------------------------------------------------
# 1b. PHP OPcache Warm-Up
# ------------------------------------------------------------------------------
OPCACHE_DIR="$(pwd)/.php-cache"
mkdir -p "$OPCACHE_DIR"

PHP_FLAGS=""
if php -m 2>/dev/null | grep -qi '^opcache$'; then
    PHP_FLAGS="-d opcache.enable_cli=1 -d opcache.file_cache=$OPCACHE_DIR -d opcache.validate_timestamps=1"
fi

php $PHP_FLAGS generators/export_config.php > dist_tmp/config.env
source dist_tmp/config.env

CSS_MODE="$ASSETS_CSS_MODE"
JS_MODE="$ASSETS_JS_MODE"
GEN_SITEMAP="$SYNDICATION_GENERATE_SITEMAP"
GEN_RSS="$SYNDICATION_GENERATE_RSS"
GEN_SEARCH="$FEATURES_GENERATE_SEARCH"

if [ -f "style.css" ]; then
    php $PHP_FLAGS -r "
        require 'functions.php';
        echo minify_css(file_get_contents('style.css'));
    " > style.min.css
    echo "[BUILD] Asset Pipeline: minified style.min.css generated." | colorize
    if [ "$CSS_MODE" = "file" ]; then
        cp style.min.css dist_tmp/style.css
    fi
fi

# ------------------------------------------------------------------------------
# 2. Asset Ingestion & Image Matrix Optimization
# ------------------------------------------------------------------------------
shopt -s nullglob
for icon in favicon*.* apple-touch-icon*.*; do cp "$icon" dist_tmp/; done
shopt -u nullglob

if [ -d "images" ]; then
    if command -v cwebp &> /dev/null; then export SUSIE_HAS_CWEBP=1; else export SUSIE_HAS_CWEBP=0; fi
    read -r IMG_SIG IMG_METHOD IMG_MAX IMG_MOBILE IMG_QUALITY < <(php $PHP_FLAGS generators/image_info.php)

    FORCE=""
    if [ "$(cat "$OPCACHE_DIR/images.sig" 2>/dev/null)" != "$IMG_SIG" ]; then FORCE="force"; fi

    if [ "$IMG_METHOD" = "copy" ]; then
        echo "[WARN]  Ni cwebp ni l'extension GD de PHP : images copiées sans redimensionnement." | colorize
    else
        echo "[BUILD] Images : moteur ${IMG_METHOD}, largeur max ${IMG_MAX}px (mobile ${IMG_MOBILE}px), qualité ${IMG_QUALITY}" | colorize
    fi

    shopt -s nullglob
    CONVERTED=0
    SKIPPED=0

    for img in images/*; do
        [ -f "$img" ] || continue
        filename=$(basename "$img")

        case "$filename" in
            og-*) convert=0 ;;
            *.[jJ][pP][gG]|*.[jJ][pP][eE][gG]|*.[pP][nN][gG]) convert=1 ;;
            *) convert=0 ;;
        esac

        if [ "$convert" -eq 0 ]; then
            out="dist_tmp/images/${filename}"
            if [ -e "$out" ] && [ "$out" -nt "$img" ]; then
                SKIPPED=$((SKIPPED + 1))
                continue
            fi
            cp "$img" "$out"
            CONVERTED=$((CONVERTED + 1))
            continue
        fi

        if ! result=$(php $PHP_FLAGS generators/convert_image.php "$img" dist_tmp/images $FORCE); then
            echo "[ERROR] Conversion impossible : $img" | colorize
            echo "$result"
            exit 1
        fi
        if [ "$result" = "skipped" ]; then SKIPPED=$((SKIPPED + 1)); else CONVERTED=$((CONVERTED + 1)); fi
    done

    shopt -u nullglob
    echo "$IMG_SIG" > "$OPCACHE_DIR/images.sig"
    echo "   -> ${CONVERTED} image(s) processed, ${SKIPPED} skipped (cached)."

    ORPHANS=0
    shopt -s nullglob
    for f in dist_tmp/images/*; do
        [ -e "$f" ] || continue
        filename=$(basename "$f")

        base="${filename%.*}"
        base="${base%-mobile}"

        found=0
        for ext in jpg jpeg png JPG JPEG PNG; do
            [ -e "images/${base}.${ext}" ] && found=1 && break
        done
        [ -e "images/${filename}" ] && found=1

        if [ "$found" -eq 0 ]; then
            rm "$f"
            ORPHANS=$((ORPHANS + 1))
        fi
    done
    shopt -u nullglob

    [ "$ORPHANS" -gt 0 ] && echo "   -> ${ORPHANS} orphan file(s) removed from image directory."
fi

# ------------------------------------------------------------------------------
# 2b. JavaScript Ingestion, Bundling & Compression Stage
# ------------------------------------------------------------------------------
rm -f dist_tmp/temp_bundle.js dist_tmp/bundle.js

for f in *.js js/*.js; do
    if [ -f "$f" ]; then { cat "$f"; echo; } >> dist_tmp/temp_bundle.js; fi
done

if [ -s "dist_tmp/temp_bundle.js" ]; then
    echo "[BUILD] Script Pipeline: Compiling JavaScript ($JS_MODE strategy)..." | colorize

    php $PHP_FLAGS -r "
        require 'functions.php';
        \$js = file_get_contents('dist_tmp/temp_bundle.js');
        \$minified = function_exists('minify_js') ? minify_js(\$js) : \$js;

        if ('$JS_MODE' === 'inline') {
            file_put_contents('dist_tmp/temp_bundle.js', \$minified);
        } else {
            file_put_contents('dist_tmp/bundle.js', \$minified);
        }
    "
    [ "$JS_MODE" != "inline" ] && rm -f dist_tmp/temp_bundle.js
else
    echo "[SKIP]  Script Pipeline: No active source JavaScript discovered." | colorize
    rm -f dist_tmp/temp_bundle.js
fi

# =========================================================
# 3. Core Compilation (PHP executed / MD parsed)
# =========================================================
if [ -d "pages" ]; then
    php $PHP_FLAGS generators/generate_page.php 2>&1 | colorize
fi

# ------------------------------------------------------------------------------
# 4. Markdown Posts Assembly
# ------------------------------------------------------------------------------
if [ -d "posts" ]; then
    php $PHP_FLAGS generators/generate_post.php 2>&1 | colorize
fi

# ------------------------------------------------------------------------------
# 4b. Category Listing Pages Generation
# ------------------------------------------------------------------------------
php $PHP_FLAGS generators/generate_categories.php 2>&1 | colorize

# ------------------------------------------------------------------------------
# 5 & 6. Condition-Based Search Index & Feed Manifest Synthesizers
# ------------------------------------------------------------------------------
echo "[FEED]  Analyzing optional core syndication modules..." | colorize

if [ "$GEN_SITEMAP" = "true" ]; then
    php $PHP_FLAGS generators/generate_sitemap.php 2>&1 | colorize
else
    echo "[SKIP]  Syndication Module: Sitemap indexing framework deactivated." | colorize
fi

if [ "$GEN_RSS" = "true" ]; then
    php $PHP_FLAGS generators/generate_feed.php 2>&1 | colorize
else
    echo "[SKIP]  Syndication Module: RSS transmission feed engine deactivated." | colorize
fi

if [ "$GEN_SEARCH" = "true" ]; then
    php $PHP_FLAGS generators/generate_search.php 2>&1 | colorize
else
    echo "[SKIP]  Search Module: Indexing framework deactivated." | colorize
fi

# ------------------------------------------------------------------------------
# 6. Global Housekeeping Post-Build Routine
# ------------------------------------------------------------------------------
rm -f dist_tmp/temp_bundle.js
rm -f dist_tmp/config.env
rm -f style.min.css
[ -f ".htaccess" ] && cp .htaccess dist_tmp/.htaccess

if [ -f "generators/generate_llms.php" ]; then
    php $PHP_FLAGS generators/generate_llms.php 2>&1 | colorize
else
    echo "[SKIP]  LLM Module: Context discovery matrix framework missing." | colorize
fi

# Vérification avant mise en place : un échec laisse l'ancien dist/ intact
if ! bash check.sh dist_tmp; then
    echo "${RED}[ERROR] Vérification échouée : dist/ n'a pas été modifié.${RESET}"
    exit 1
fi

# Footer : temps de build et poids de chaque page (HTML compressé + images)
php -r '
    require "functions.php";
    $build_ms = (string) round((microtime(true) - (float) $argv[1]) * 1000);
    $img_sizes = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("dist_tmp"));
    foreach ($files as $f) {
        if ($f->getExtension() !== "html") continue;
        $html = str_replace("%%SUSIE_TIME%%", $build_ms, file_get_contents($f));
        $bytes = strlen(gzencode($html));
        preg_match_all("#<img\b[^>]*?\bsrc=\"(/images/[^\"?]+)#i", $html, $images);
        foreach (array_unique($images[1]) as $src) {
            $path = "dist_tmp" . rawurldecode($src);
            if (!array_key_exists($path, $img_sizes)) {
                $img_sizes[$path] = is_file($path) ? filesize($path) : false;
            }
            if ($img_sizes[$path] !== false) {
                $bytes += $img_sizes[$path];
            }
        }
        $size = number_format($bytes / 1000, 1, t("decimal_separator"), "");
        file_put_contents($f, str_replace("%%SUSIE_SIZE%%", $size, $html));
    }
' -- "$START_TIME"

# ATOMIC SWAP: Zero-downtime hot-swap replacing target directory ($OUT)
rm -rf "$BACKUP"
if [ -d "$OUT" ]; then
    mv "$OUT" "$BACKUP"
fi

if ! mv dist_tmp "$OUT"; then
    if [ -d "$BACKUP" ] && [ ! -d "$OUT" ]; then
        mv "$BACKUP" "$OUT"
    fi
    rm -rf dist_tmp
    exit 1
fi

rm -rf "$BACKUP"

END_TIME=$(php -r 'echo microtime(true);')
ELAPSED_MS=$(php -r "echo round(($END_TIME - $START_TIME) * 1000);")

echo "${GREEN}Susie compiled your site successfully in ${ELAPSED_MS}ms dans ${OUT}/${RESET}"
