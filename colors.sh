#!/usr/bin/env bash
# Couleurs du terminal. Désactivées si la sortie n'est pas un terminal
# (fichier, pipe) ou si la variable NO_COLOR est définie.
if [ -t 1 ] && [ -z "${NO_COLOR:-}" ]; then
    RED=$'\033[31m'; GREEN=$'\033[32m'; YELLOW=$'\033[33m'; RESET=$'\033[0m'
else
    RED=""; GREEN=""; YELLOW=""; RESET=""
fi

# Colore l'étiquette [XXX] en début de ligne, et les erreurs PHP en entier
colorize() {
    local line tag color
    while IFS= read -r line || [ -n "$line" ]; do
        # Les fichiers sont écrits dans dist_tmp/ puis renommés : afficher la destination
        line="${line//dist_tmp\//${OUT:-dist}/}"
        case "$line" in
            *"Parse error"*|*"Fatal error"*)
                printf '%s\n' "${RED}${line}${RESET}"; continue ;;
            "["*"]"*) tag="${line%%]*}]" ;;
            *) printf '%s\n' "$line"; continue ;;
        esac
        case "$tag" in
            "[ERROR]"|"[FAIL]")             color="$RED" ;;
            "[WARN]"|"[SKIP]"|"[IGNORE]")   color="$YELLOW" ;;
            *)                              color="$GREEN" ;;
        esac
        printf '%s\n' "${color}${tag}${RESET}${line#"$tag"}"
    done
}

# Message du terminal dans la langue de config.ini (textes : lang/*.php, clés cli.*).
#   cli BUILD_DONE ms=120 dir=dist
# Les variables CLI_* sont lues une seule fois ; build.sh et check.sh les ont
# déjà chargées avec le reste de la configuration.
cli() {
    if [ -z "${SUSIE_CLI_LOADED:-}" ]; then
        eval "$(php generators/export_config.php 2>/dev/null | grep '^CLI_')"
        SUSIE_CLI_LOADED=1
    fi
    local var="CLI_$1" text pair
    text="${!var:-$1}"
    shift
    for pair in "$@"; do
        text="${text//%${pair%%=*}%/${pair#*=}}"
    done
    printf '%s' "$text"
}
