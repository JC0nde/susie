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
