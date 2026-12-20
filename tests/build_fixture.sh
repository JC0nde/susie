#!/usr/bin/env bash
# Builds the fixture site (tests/fixtures) in a temporary copy of the engine,
# then asserts on the result. Called by ./test.sh engine. Never touches your
# real dist/ or content.
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

if [ -t 1 ] && [ -z "${NO_COLOR:-}" ]; then R=$'\033[31m'; G=$'\033[32m'; Z=$'\033[0m'; else R=""; G=""; Z=""; fi
fails=0; oks=0
ok()   { oks=$((oks+1)); }
fail() { fails=$((fails+1)); echo "${R}[FAIL]${Z} $1"; }
expect() { if eval "$2"; then ok; else fail "$1"; fi; }

# Engine copy (no content, no build output) + fixture content
cd "$ROOT"
mkdir -p "$WORK/images"
cp -R build.sh check.sh colors.sh functions.php minify.php images.php router.php dev.sh search.js style.css \
      Parsedown.php generators components layouts templates lang "$WORK/" 2>/dev/null
cp -R tests/fixtures/posts tests/fixtures/pages "$WORK/"
# Test the project's real home page when it is the config-driven one (Susie's own);
# a customised home page (hard-coded title) is replaced by the fixture's fallback.
HOME_FROM_CONFIG=0
if grep -q home_title pages/index.php; then cp pages/index.php "$WORK/pages/index.php"; HOME_FROM_CONFIG=1; fi
cp tests/fixtures/config.ini "$WORK/config.ini"
cp tests/fixtures/pic.jpg "$WORK/images/pic.jpg"
cd "$WORK"

if ! bash build.sh > build.log 2>&1; then
    fail "fixture build failed"; sed 's/^/        /' build.log | tail -15
    echo "${R}[FAIL]${Z}   Fixture build: aborted"; exit 1
fi

D=dist
expect "pages are generated"                 '[ -f $D/index.html ] && [ -f $D/a-propos.html ] && [ -f $D/404.html ] && [ -f $D/blog/premier.html ]'
expect "draft post is not published"         '[ ! -e $D/blog/brouillon.html ]'
expect "ignored post is not published"       '[ ! -e $D/blog/ignored.html ]'
expect "draft page is not published"         '[ ! -e $D/secret-page.html ]'
expect "no draft text anywhere in dist"      '! grep -rIl "Should-not-leak-anywhere\|Secret draft\|Page-draft-must-not-leak\|Ignored-by-config" $D >/dev/null'
expect "sitemap lists the post"              'grep -q "blog/premier.html" $D/sitemap.xml'
expect "sitemap has no draft"                '! grep -q "brouillon\|secret-page\|ignored" $D/sitemap.xml'
expect "RSS has the post, not the draft"     'grep -q "Un été" $D/feed.xml && ! grep -q "Secret draft" $D/feed.xml'
expect "llms.txt has no draft"               '! grep -qi "secret" $D/llms.txt'
expect "search finds accents (idx files)"    'ls $D/search/idx-*.json >/dev/null 2>&1 && grep -rq "oeuvre" $D/search'
expect "search has no draft"                 '! grep -rqi "secret\|should-not-leak" $D/search'
expect "French date with 1er rule and time"  'grep -q "mardi 1er décembre 2026 à 14:30" $D/blog/premier.html'
[ "$HOME_FROM_CONFIG" = 1 ] && expect "home title and description come from config.ini"  'grep -q "<title>Fixture home title</title>" $D/index.html && grep -q "Fixture home description" $D/index.html'
expect "home lists the post, not the draft" 'grep -q "Un été" $D/index.html && ! grep -q "Secret draft" $D/index.html'
expect "category page generated"             'ls $D/categorie/*.html >/dev/null 2>&1'
expect "image converted (webp or fallback)"  'ls $D/images/pic*.* >/dev/null 2>&1'
expect "post references the converted image" 'grep -q "/images/pic" $D/blog/premier.html'
expect "code block with // stays intact"     'grep -q "// code // with slashes" $D/blog/premier.html'
expect "comments block present"              'grep -q "comments-section" $D/blog/premier.html'
expect "CSS inlined and minified"            'grep -q "<style>" $D/index.html && ! grep -q "/\*" <(sed -n "/<style>/,/<\/style>/p" $D/index.html)'
expect "footer markers replaced"             '! grep -rq "%%SUSIE_" $D'
expect "dist has no PHP source or config"    '! find $D -name "*.php" -o -name "*.ini" -o -name "*.sh" | grep -q .'

# Second build must leave dist/ intact when a page is broken (production safety)
cp -R $D dist_before
cat >> pages/index.php <<'PHP'
<?php echo $undefined_variable_on_purpose->boom(); ?>
PHP
if bash build.sh > build2.log 2>&1; then
    fail "a broken page should make build.sh fail"
else
    ok
fi
expect "failed build leaves dist/ untouched" 'diff -rq dist_before dist >/dev/null'

# DEV_MODE shows drafts, in dist_dev/ only
cp "$ROOT/tests/fixtures/pages/index.php" pages/index.php; [ "$HOME_FROM_CONFIG" = 1 ] && cp "$ROOT/pages/index.php" pages/index.php
DEV_MODE=1 bash build.sh > build3.log 2>&1
expect "DEV_MODE publishes drafts in dist_dev" '[ -f dist_dev/blog/brouillon.html ]'
expect "DEV_MODE leaves dist/ without drafts" '[ ! -e dist/blog/brouillon.html ]'

# Deep site checks on the fixture
if php "$ROOT/tests/site.php" "$WORK/dist" "$WORK" > site.log 2>&1; then ok; else fail "site checks on the fixture"; sed 's/^/        /' site.log; fi

if [ "$fails" -eq 0 ]; then echo "${G}[OK]${Z}   Fixture build: $oks checks passed"; else echo "${R}[FAIL]${Z}   Fixture build: $fails failed, $oks passed"; fi
[ "$fails" -eq 0 ]
