#!/usr/bin/env bash
# ==============================================================================
# Susie - Vérification du site généré
# Usage : ./check.sh [dossier]   (par défaut : dist)
# Sort avec le code 1 si un problème est trouvé. build.sh l'appelle avant de
# remplacer dist/ : en cas d'échec, l'ancien site reste en place.
# ==============================================================================
cd "$(dirname "$0")" || exit 1
source ./colors.sh

DIR="${1:-dist}"
FAILED=0
ok()   { echo "${GREEN}[OK]${RESET}    $1"; }
fail() { echo "${RED}[FAIL]${RESET}  $1"; FAILED=1; }

[ -d "$DIR" ] || { fail "Dossier introuvable : $DIR"; exit 1; }

PHP_FLAGS=""
if [ -d ".php-cache" ] && php -m 2>/dev/null | grep -qi '^opcache$'; then
    PHP_FLAGS="-d opcache.enable_cli=1 -d opcache.file_cache=$(pwd)/.php-cache -d opcache.validate_timestamps=1"
fi

CONFIG="$(php $PHP_FLAGS generators/export_config.php)" || { fail "config.ini illisible"; exit 1; }
eval "$CONFIG"
BASE="${SITE_BASE_URL%/}"

# Liste des sources : "hidden <slug>" (brouillon ou ignoré), "post <slug>"
SOURCES="$(php $PHP_FLAGS -r '
    require "functions.php";
    foreach (["posts" => "blog/", "pages" => ""] as $root => $prefix) {
        if (!is_dir($root)) continue;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $f) {
            $ext = strtolower($f->getExtension());
            if ($ext !== "md" && !($ext === "php" && $root === "pages")) continue;
            $slug = $prefix . preg_replace("/\\.(md|php)$/i", "", substr($f->getPathname(), strlen($root) + 1));
            $hidden = susie_is_ignored($f->getBasename())
                || ($ext === "md" && susie_is_draft(parse_front_matter($f->getPathname())["meta"]));
            if ($hidden) echo "hidden $slug\n";
            elseif ($root === "posts" || $slug === susie_about_slug()) echo "post $slug\n";
        }
    }
')" || { fail "Lecture de posts/ et pages/ impossible"; exit 1; }

# 1. Aucun brouillon (draft: true ou ignore_files) publié ni référencé
leaks=0
while read -r kind slug; do
    [ "$kind" = "hidden" ] || continue
    if [ -e "$DIR/$slug.html" ]; then
        fail "Brouillon publié : $DIR/$slug.html"; leaks=1
    fi
    pattern="(\"|${BASE//./\\.})(\\\\?/)${slug//\//\\\\?/}\\.html"
    found=$(grep -rlIE -- "$pattern" "$DIR" | tr '\n' ' ')
    if [ -n "$found" ]; then
        fail "Brouillon '$slug' référencé dans : $found"; leaks=1
    fi
done <<< "$SOURCES"
if [ "${DEV_MODE:-0}" = "1" ]; then
    echo "${YELLOW}[WARN]${RESET}  Mode dev : les brouillons \"draft: true\" sont visibles"
elif [ "$leaks" -eq 0 ]; then
    ok "Aucun brouillon dans le site, le sitemap, le RSS, llms.txt ni la recherche"
fi

# 2. Les fichiers attendus sont là et non vides
expected="index.html 404.html llms.txt"
[ "$SYNDICATION_GENERATE_SITEMAP" = "true" ] && expected="$expected sitemap.xml"
[ "$SYNDICATION_GENERATE_RSS" = "true" ] && expected="$expected feed.xml"
[ "$FEATURES_GENERATE_SEARCH" = "true" ] && expected="$expected search/manifest.json"
[ "$ASSETS_CSS_MODE" = "file" ] && [ -f style.css ] && expected="$expected style.css"
while read -r kind slug; do
    [ "$kind" = "post" ] && expected="$expected $slug.html"
done <<< "$SOURCES"
missing=0
for f in $expected; do
    [ -s "$DIR/$f" ] || { fail "Fichier absent ou vide : $f"; missing=1; }
done
[ "$missing" -eq 0 ] && ok "Pages et fichiers attendus présents"

# 3. Pas d'avertissement PHP imprimé dans les pages
errors=$(grep -rlE '(Warning|Notice|Deprecated|Fatal error|Parse error)(</b>)?: .*\.php(</b>)? on line' "$DIR" | tr '\n' ' ')
if [ -n "$errors" ]; then fail "Erreur PHP visible dans : $errors"; else ok "Aucune erreur PHP dans les pages"; fi

# 4. Aucun fichier source ou de configuration
private=$(find "$DIR" -type f \( -name "*.md" -o -name "*.ini" -o -name "*.sh" -o -name "*.php" -o -name "*.env" \) | tr '\n' ' ')
if [ -n "$private" ]; then fail "Fichiers à ne pas publier : $private"; else ok "Aucun fichier source publié"; fi

# 5. Syntaxe du JavaScript en un seul appel Node (sans exécution)
# Node sert seulement à relire le JavaScript (sans l'exécuter) : ce n'est pas une
# dépendance, l'étape est sautée s'il n'est pas là. Les versions trop anciennes
# sont ignorées, elles rejetteraient du code correct.
node_major=$(node -p 'process.versions.node.split(".")[0]' 2>/dev/null)
if [ "${node_major:-0}" -lt 16 ]; then
    echo "${YELLOW}[SKIP]${RESET}  Pas de node 16 ou plus récent : JavaScript non vérifié"
else
    tmp=$(mktemp -d)
    php $PHP_FLAGS -r '
        [, $dir, $tmp] = $argv;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($files as $f) {
            if ($f->getExtension() !== "html") continue;
            preg_match_all("#<script(?![^>]*(?:ld\+json|src=))[^>]*>(.*?)</script>#is", file_get_contents($f), $m);
            foreach ($m[1] as $js) file_put_contents("$tmp/" . md5($js) . ".js", $js);
        }
    ' -- "$DIR" "$tmp"
    [ -f "$DIR/bundle.js" ] && cp "$DIR/bundle.js" "$tmp/bundle.js"

    if ! node -e '
        const fs = require("fs");
        const path = require("path");
        const vm = require("vm");
        const dir = process.argv[1];
        const files = fs.readdirSync(dir).filter(f => f.endsWith(".js"));
        for (const f of files) {
            const code = fs.readFileSync(path.join(dir, f), "utf8");
            try {
                new vm.Script(code, { filename: f });
            } catch (err) {
                const line = String(err.stack || err).split("\n")[0];
                console.error("JavaScript invalide (" + f + ") : " + line);
                process.exit(1);
            }
        }
    ' "$tmp" 2>/dev/null; then
        fail "JavaScript invalide détecté dans $DIR"
    else
        ok "JavaScript syntaxiquement correct"
    fi
    rm -rf "$tmp"
fi

exit $FAILED
