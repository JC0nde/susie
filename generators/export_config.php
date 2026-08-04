<?php
/**
 * Susie - Config Export Bridge
 *
 * Single source of truth for config.ini: this reuses the same
 * parse_ini_file(..., true) call functions.php already relies on, then
 * flattens it into shell-safe `SECTION_KEY="value"` assignments that
 * build.sh sources directly. This replaces the old approach of build.sh
 * independently grep/cut-ing config.ini, which could silently drift out
 * of sync with how PHP interprets the same file (sections, quoting, etc.).
 *
 * Usage: php generators/export_config.php > dist_tmp/config.env
 *
 * @package Susie
 */

require __DIR__ . '/../functions.php';

foreach ($config as $section => $values) {
    if (!is_array($values)) {
        continue;
    }

    foreach ($values as $key => $value) {
        $var_name = strtoupper($section . '_' . $key);
        // Single-quote for the shell, escaping any embedded single quotes.
        $escaped = "'" . str_replace("'", "'\\''", (string) $value) . "'";
        echo "{$var_name}={$escaped}\n";
    }
}
