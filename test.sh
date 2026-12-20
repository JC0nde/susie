#!/usr/bin/env bash
# Susie tests, separate from the build on purpose.
# Run them after changing the engine (build.sh, check.sh, functions.php,
# minify.php, images.php, generators/, templates/, search.js, lang/):
#
#   ./test.sh           engine tests + fixture build (never touches your content)
#   ./test.sh engine    same as above
#   ./test.sh site      deep checks of your real dist/ (run ./build.sh first)
#   ./test.sh all       both
cd "$(dirname "$0")" || exit 1
mode="${1:-engine}"
status=0

run_engine() {
    php tests/run.php || status=1
    bash tests/build_fixture.sh || status=1
}
run_site() {
    php tests/site.php "${2:-dist}" || status=1
}

case "$mode" in
    engine) run_engine ;;
    site)   run_site "$@" ;;
    all)    run_engine; run_site "$@" ;;
    *)      echo "Usage: ./test.sh [engine|site|all] [dist-folder]"; exit 2 ;;
esac
exit $status
