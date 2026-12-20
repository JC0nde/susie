<?php
/**
 * Susie - Config Export Bridge
 *
 * Single source of truth for config.ini: this reuses the same
 * parse_ini_file(..., true) call functions.php already relies on, then
 * flattens it into shell-safe `SECTION_KEY='value'` assignments that
 * build.sh sources directly. This replaces the old approach of build.sh
 * independently grep/cut-ing config.ini, which could silently drift out
 * of sync with how PHP interprets the same file (sections, quoting, etc.).
 *
 * Usage: php generators/export_config.php > dist_tmp/config.env
 *
 * @package Susie
 */

require __DIR__ . '/../functions.php';

if (!is_array($config ?? null)) {
    exit(0);
}

foreach ($config as $section => $values) {
    if (!is_array($values)) {
        continue;
    }

    foreach ($values as $key => $value) {
        if (is_array($value) || is_object($value)) {
            continue;
        }

        $var_name = strtoupper((string) $section . '_' . (string) $key);
        $var_name = preg_replace('/[^A-Z0-9_]/', '_', $var_name);
        $var_name = preg_replace('/^([0-9])/', '_$1', $var_name);
        if ($var_name === '' || $var_name === '_') {
            continue;
        }

        $clean_val = str_replace("\0", '', (string) $value);
        $escaped   = "'" . str_replace("'", "'\\''", $clean_val) . "'";
        echo "{$var_name}={$escaped}\n";
    }
}

// Terminal messages in the language of config.ini: lang key "cli.build_done"
// becomes the shell variable CLI_BUILD_DONE (see cli() in colors.sh).
foreach (t_all('cli.') as $key => $text) {
    $var_name = 'CLI_' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '_', substr($key, 4)));
    echo $var_name . "='" . str_replace("'", "'\\''", $text) . "'\n";
}
