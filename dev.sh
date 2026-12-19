#!/usr/bin/env bash
# ==============================================================================
# Susie - Dev Server with Live Rebuild (zero dependencies, cross-platform)
# ==============================================================================

PORT=8000
export DEV_MODE=1
cd "$(dirname "$0")" || exit 1
source ./colors.sh

./build.sh

php -S "localhost:$PORT" router.php &
SERVER_PID=$!

# En quittant, on construit dist/ (sans brouillons ni rechargement), prêt
# à être envoyé par FTP.
stop() {
    kill $SERVER_PID 2>/dev/null
    echo ""
    echo "${YELLOW}[CLEAN]${RESET}  Rebuild de production..."
    DEV_MODE=0 ./build.sh
    exit
}
trap stop INT TERM HUP

echo ""
echo "${GREEN}[SERVER]${RESET} Serveur : http://localhost:$PORT"
echo "${GREEN}[WATCH]${RESET}  Surveillance des fichiers (Ctrl+C pour arreter)..."
echo ""

# Détection de la commande de hash disponible (Linux/Git Bash vs macOS)
if command -v md5sum &> /dev/null; then
    HASH_CMD="md5sum"
else
    HASH_CMD="md5 -q"
fi

# Détection du support de find -printf (GNU find vs BSD find)
if find . -maxdepth 0 -printf '' &> /dev/null; then
    get_hash() {
        find . \
            -path ./dist -prune -o \
            -path ./dist_dev -prune -o \
            -path ./.git -prune -o \
            -path ./.php-cache -prune -o \
            -path ./dist_tmp -prune -o \
            -path ./dist_old -prune -o \
            \( -name "*.php" -o -name "*.md" -o -name "*.css" -o -name "*.js" -o -name "*.ini" -o -path "./images/*" -o -name ".htaccess" \) -printf '%T@ %p\n' \
            2>/dev/null | sort | $HASH_CMD
    }
else
    get_hash() {
        find . \
            -path ./dist -prune -o \
            -path ./dist_dev -prune -o \
            -path ./.git -prune -o \
            -path ./.php-cache -prune -o \
            -path ./dist_tmp -prune -o \
            -path ./dist_old -prune -o \
            \( -name "*.php" -o -name "*.md" -o -name "*.css" -o -name "*.js" -o -name "*.ini" -o -path "./images/*" -o -name ".htaccess" \) -print \
            2>/dev/null | sort | while read -r f; do
                stat -f '%m %N' "$f" 2>/dev/null
            done | $HASH_CMD
    }
fi

LAST_HASH=$(get_hash)

while true; do
    sleep 1
    CURRENT_HASH=$(get_hash)
    if [ "$CURRENT_HASH" != "$LAST_HASH" ]; then
        echo "${YELLOW}[REBUILD]${RESET} Changement detecte, rebuild..."
        ./build.sh
        LAST_HASH=$(get_hash)
    fi
done
