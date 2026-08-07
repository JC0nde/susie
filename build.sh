#!/usr/bin/env bash
shopt -s extglob
# ==============================================================================
# Susie - Suckless Static Site Generator Orchestrator Pipeline
# ==============================================================================

# Initialize microtime benchmark via PHP
START_TIME=$(php -r 'echo microtime(true);')

# ------------------------------------------------------------------------------
# 1. Environment Purge & Workspace Initialization
# ------------------------------------------------------------------------------
# Prepare a clean temporary staging directory
rm -rf dist_tmp
mkdir -p dist_tmp/images

# SUCKLESS CACHE MANAGEMENT: Recover image cache from current production build if available
if [ -d "dist/images" ]; then
    cp -r dist/images/. dist_tmp/images/
fi
 
# Generate Unix Timestamp signature for non-blocking Cache Busting assets
export BUILD_VERSION=$(date +%Y%m%d%H%M)
date +%s > dist_tmp/build-version.txt

# Parse runtime execution parameters from config.ini
# Single source of truth: PHP (functions.php's parse_ini_file) parses
# config.ini once and exports it as shell variables, instead of build.sh
# independently grep/cut-ing the file (which could silently drift out of
# sync with how PHP reads the same config, e.g. sections not respected).
php $PHP_FLAGS generators/export_config.php > dist_tmp/config.env
source dist_tmp/config.env

IGNORE_FILES="$IGNORE_IGNORE_FILES"
CSS_MODE="$ASSETS_CSS_MODE"
JS_MODE="$ASSETS_JS_MODE"
GEN_SITEMAP="$SYNDICATION_GENERATE_SITEMAP"
GEN_RSS="$SYNDICATION_GENERATE_RSS"
GEN_SEARCH="$FEATURES_GENERATE_SEARCH"
BASE_URL="$SITE_BASE_URL"

# ------------------------------------------------------------------------------
# 1c. PHP OPcache Warm-Up
# ------------------------------------------------------------------------------
# Speeds up repeated builds by caching compiled PHP bytecode across build.sh
# runs (the cache dir lives outside dist_tmp, which gets wiped every build).
# Safe no-op if the opcache extension isn't available on this PHP install.
OPCACHE_DIR="$(pwd)/.php-cache"
mkdir -p "$OPCACHE_DIR"

PHP_FLAGS=""
if php -m 2>/dev/null | grep -qi '^opcache$'; then
    PHP_FLAGS="-d opcache.enable_cli=1 -d opcache.file_cache=$OPCACHE_DIR -d opcache.validate_timestamps=1"
fi

# Global compilation of external stylesheets
if [ -f "style.css" ]; then
    php $PHP_FLAGS -r "
        require 'functions.php';
        echo minify_css(file_get_contents('style.css'));
    " > style.min.css
    echo "[BUILD] Asset Pipeline: minified style.min.css generated."
fi

# ------------------------------------------------------------------------------
# 2. Asset Ingestion & Image Matrix Optimization
# ------------------------------------------------------------------------------
[ -f "favicon.png" ] && cp favicon.png dist_tmp/

if [ -d "images" ]; then
    if ! command -v cwebp &> /dev/null; then
        echo "[WARN]  Dependency Alert: cwebp binary missing. Performing raw ingestion."
        cp -R images/* dist_tmp/images/ 2>/dev/null || true
    else
        echo "[BUILD] Optimization Matrix: Compressing image assets to WebP format..."
        shopt -s nullglob

        CONVERTED=0
        SKIPPED=0

        # Convert supported raster formats using mtime caching
        for img in images/*.{jpg,jpeg,png,JPG,JPEG,PNG}; do
            [ -e "$img" ] || continue
            filename=$(basename "$img")
            filename="${filename%.*}"

            out_main="dist_tmp/images/${filename}.webp"
            out_mobile="dist_tmp/images/${filename}-mobile.webp"

            if [ -e "$out_main" ] && [ -e "$out_mobile" ] && [ "$out_main" -nt "$img" ] && [ "$out_mobile" -nt "$img" ]; then
                SKIPPED=$((SKIPPED + 1))
                continue
            fi

            cwebp -q 80 -resize 1200 0 "$img" -o "$out_main" &> /dev/null
            cwebp -q 80 -resize 600 0 "$img" -o "$out_mobile" &> /dev/null
            CONVERTED=$((CONVERTED + 1))
        done

        # Raw copy for unconvertible formats (svg, webp, gif, etc.) using mtime caching
        for img in images/*.!(jpg|jpeg|png|JPG|JPEG|PNG); do
            [ -e "$img" ] || continue
            filename=$(basename "$img")
            out="dist_tmp/images/${filename}"

            if [ -e "$out" ] && [ "$out" -nt "$img" ]; then
                SKIPPED=$((SKIPPED + 1))
                continue
            fi

            cp "$img" "$out"
            CONVERTED=$((CONVERTED + 1))
        done

        shopt -u nullglob
        echo "   -> ${CONVERTED} image(s) processed, ${SKIPPED} skipped (cached)."

        # Remove orphan files from staging area (where sources were deleted)
        ORPHANS=0
        shopt -s nullglob
        for f in dist_tmp/images/*; do
            [ -e "$f" ] || continue
            filename=$(basename "$f")

            base="$filename"
            base="${base%.webp}"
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
fi

# ------------------------------------------------------------------------------
# 2b. JavaScript Ingestion, Bundling & Compression Stage
# ------------------------------------------------------------------------------
rm -f dist_tmp/temp_bundle.js dist_tmp/bundle.js

for f in *.js; do [ -e "$f" ] && cat "$f" >> dist_tmp/temp_bundle.js; done
if [ -d "js" ]; then cat js/*.js 2>/dev/null >> dist_tmp/temp_bundle.js; fi

if [ -s "dist_tmp/temp_bundle.js" ]; then
    echo "[BUILD] Script Pipeline: Compiling JavaScript ($JS_MODE strategy)..."
    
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
    echo "[SKIP]  Script Pipeline: No active source JavaScript discovered."
    rm -f dist_tmp/temp_bundle.js
fi

# =========================================================
# 3. Core Compilation (PHP executed / MD parsed)
# =========================================================
if [ -d "pages" ]; then
    php $PHP_FLAGS generators/generate_page.php
fi

# ------------------------------------------------------------------------------
# 4. Markdown Posts Assembly
# ------------------------------------------------------------------------------
if [ -d "posts" ]; then
    php $PHP_FLAGS generators/generate_post.php
fi

# ------------------------------------------------------------------------------
# 4b. Category Listing Pages Generation
# ------------------------------------------------------------------------------
php $PHP_FLAGS generators/generate_categories.php

# ------------------------------------------------------------------------------
# 5 & 6. Condition-Based Search Index & Feed Manifest Synthesizers
# ------------------------------------------------------------------------------
echo "[FEED]  Analyzing optional core syndication modules..."

# Module A: Sitemap Manifest Construction Engine
if [ "$GEN_SITEMAP" = "true" ]; then
    php $PHP_FLAGS generators/generate_sitemap.php
else
    echo "[SKIP]  Syndication Module: Sitemap indexing framework deactivated."
fi

# Module B: Universal RSS Feed Manifest Synthesizer
if [ "$GEN_RSS" = "true" ]; then
    php $PHP_FLAGS generators/generate_feed.php
else
    echo "[SKIP]  Syndication Module: RSS transmission feed engine deactivated."
fi

# Module C: Search Index Compilation Engine
if [ "$GEN_SEARCH" = "true" ]; then
    php $PHP_FLAGS generators/generate_search.php
else
    echo "[SKIP]  Search Module: Indexing framework deactivated."
fi

# ------------------------------------------------------------------------------
# 6. Global Housekeeping Post-Build Routine
# ------------------------------------------------------------------------------
rm -f dist_tmp/temp_bundle.js
rm -f dist_tmp/config.env
rm -f style.min.css
[ -f ".htaccess" ] && cp .htaccess dist_tmp/.htaccess

# Module D: Universal LLMS Context Discovery Matrix Manifest
if [ -f "generators/generate_llms.php" ]; then
    php $PHP_FLAGS generators/generate_llms.php
else
    echo "[SKIP]  LLM Module: Context discovery matrix framework missing."
fi

# ATOMIC SWAP: Zero-downtime hot-swap replacing production directory
if [ -d "dist" ]; then
    mv dist dist_old
    mv dist_tmp dist
    rm -rf dist_old
else
    mv dist_tmp dist
fi

END_TIME=$(php -r 'echo microtime(true);')
ELAPSED_MS=$(php -r "echo round(($END_TIME - $START_TIME) * 1000);")

echo "Susie compiled your site successfully in ${ELAPSED_MS}ms!"
