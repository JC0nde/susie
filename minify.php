<?php
/**
 * Susie - Minifieurs maison (JS, CSS, HTML), sans dépendance.
 */

/**
 * Minifie du JavaScript en le lisant élément par élément : les chaînes,
 * gabarits et expressions régulières sont recopiés tels quels, seuls les
 * commentaires et les espaces inutiles disparaissent.
 *
 * Un saut de ligne est conservé dès qu'il peut remplacer un point-virgule.
 * Limite connue : une regex placée juste après ")" (ex. `if (x) /a'/.test(y)`)
 * est lue comme une division. L'entourer de parenthèses règle le cas.
 */
function minify_js($js) {
    $len      = strlen($js);
    $out      = '';
    $i        = 0;
    $space    = false; // espace ou commentaire en attente
    $newline  = false; // ... contenant un saut de ligne
    $prev     = '';    // dernier élément écrit
    $prevType = '';    // word | punct | literal | regex

    $isWord = function ($c) {
        return $c !== '' && (ctype_alnum($c) || $c === '_' || $c === '$' || $c === '\\' || $c === '#' || ord($c) >= 128);
    };

    while ($i < $len) {
        $c    = $js[$i];
        $next = $js[$i + 1] ?? '';

        if (ctype_space($c)) {
            $space = true;
            if ($c === "\n" || $c === "\r") $newline = true;
            $i++;
            continue;
        }
        if ($c === '/' && $next === '/') {
            $i += strcspn($js, "\r\n", $i);
            $space = true;
            continue;
        }
        if ($c === '/' && $next === '*') {
            $end = strpos($js, '*/', $i + 2);
            $end = $end === false ? $len : $end + 2;
            if (strpos(substr($js, $i, $end - $i), "\n") !== false) $newline = true;
            $space = true;
            $i = $end;
            continue;
        }

        $start = $i;
        if ($c === '"' || $c === "'") {
            $i    = susie_js_skip_string($js, $i);
            $type = 'literal';
        } elseif ($c === '`') {
            $i    = susie_js_skip_template($js, $i);
            $type = 'literal';
        } elseif ($c === '/' && susie_js_regex_allowed($prev, $prevType)) {
            $inClass = false;
            for ($i++; $i < $len; $i++) {
                $r = $js[$i];
                if ($r === '\\') { $i++; continue; }
                if ($r === '[') $inClass = true;
                elseif ($r === ']') $inClass = false;
                elseif ($r === '/' && !$inClass) { $i++; break; }
                elseif ($r === "\n") break;
            }
            while ($i < $len && ctype_alpha($js[$i])) $i++; // drapeaux
            $type = 'regex';
        } elseif ($isWord($c)) {
            while ($i < $len && $isWord($js[$i])) $i++;
            $type = 'word';
        } else {
            $i++;
            $type = 'punct';
        }
        $token = substr($js, $start, $i - $start);

        if ($out !== '' && $space) {
            $last  = substr($out, -1);
            $first = $token[0];
            if ($newline
                && !($prevType === 'punct' && strpos('{([,;:=&|?*%^~', $last) !== false)
                && !($type === 'punct' && strpos(')]}.,;:=&|?', $first) !== false)) {
                $out .= "\n";
            } elseif (($isWord($last) && $isWord($first))
                || ($prevType === 'regex' && $isWord($first))
                || (($last === '+' || $last === '-') && $first === $last)
                || (($last === '/' || $last === '<') && ($first === '/' || $first === '*' || $first === '!'))
                || ($prevType === 'word' && ctype_digit($prev) && $first === '.')) {
                $out .= ' ';
            }
        }

        $out     .= $token;
        $prev     = $token;
        $prevType = $type;
        $space    = false;
        $newline  = false;
    }

    return $out;
}

/** Un "/" ouvre-t-il une regex (et non une division) ? */
function susie_js_regex_allowed($prev, $prevType) {
    if ($prev === '') return true;
    if ($prevType === 'punct') return $prev !== ')' && $prev !== ']';
    if ($prevType === 'word') {
        return in_array($prev, ['return', 'typeof', 'instanceof', 'in', 'of', 'new', 'delete', 'void', 'throw', 'case', 'do', 'else', 'yield', 'await'], true);
    }
    return false;
}

/** Retourne la position qui suit la chaîne ouverte en $i. */
function susie_js_skip_string($js, $i) {
    $quote = $js[$i];
    $len   = strlen($js);
    for ($i++; $i < $len; $i++) {
        if ($js[$i] === '\\') { $i++; continue; }
        if ($js[$i] === $quote) return $i + 1;
    }
    return $len;
}

/** Idem pour un gabarit `...`, y compris les ${...} imbriqués. */
function susie_js_skip_template($js, $i) {
    $len = strlen($js);
    for ($i++; $i < $len; $i++) {
        $c = $js[$i];
        if ($c === '\\') { $i++; continue; }
        if ($c === '`') return $i + 1;
        if ($c === '$' && ($js[$i + 1] ?? '') === '{') {
            $depth = 1;
            for ($i += 2; $i < $len && $depth > 0; $i++) {
                $d = $js[$i];
                if ($d === '"' || $d === "'") $i = susie_js_skip_string($js, $i) - 1;
                elseif ($d === '`') $i = susie_js_skip_template($js, $i) - 1;
                elseif ($d === '{') $depth++;
                elseif ($d === '}') $depth--;
            }
            $i--;
        }
    }
    return $len;
}

/**
 * Minifie du CSS. Les sauts de ligne deviennent des espaces (et non rien),
 * pour ne pas coller deux sélecteurs écrits sur deux lignes.
 */
function minify_css($css) {
    $css = preg_replace('!/\*.*?\*/!s', '', $css);
    $css = preg_replace('/\s+/', ' ', $css);
    $css = preg_replace('/ ?([{};,]) ?/', '$1', $css);
    // Only the space AFTER a colon goes: "a :hover" (descendant) must keep its space.
    $css = preg_replace('/: /', ':', $css);
    return trim(str_replace(';}', '}', $css));
}

/**
 * Minifie du HTML. <pre>, <code> et <textarea> restent intacts, les scripts
 * en ligne passent par minify_js(). Les espaces sont réduits à un seul mais
 * jamais supprimés : entre deux balises, ils sont visibles à l'écran.
 */
function minify_html($html) {
    $kept = [];

    // Une seule passe, de gauche à droite : un "<!--" à l'intérieur d'un
    // script (ou un <pre> à l'intérieur d'un commentaire) n'est pas mal lu.
    $html = preg_replace_callback(
        '#<!--.*?-->|(<(pre|code|textarea|script|style)\b[^>]*>)(.*?)(</\2\s*>)#is',
        function ($m) use (&$kept) {
            if (!isset($m[1])) return ''; // commentaire HTML

            $tag  = strtolower($m[2]);
            $body = $m[3];
            if ($tag === 'script' && stripos($m[1], 'ld+json') === false) {
                $body = minify_js($body);
            } elseif ($tag === 'style') {
                $body = minify_css($body);
            }
            $key        = "\x00" . count($kept) . "\x00";
            $kept[$key] = $m[1] . $body . $m[4];
            return $key;
        },
        $html
    );

    // Pas de \s avec /u : il avalerait les espaces insécables du français.
    $html = preg_replace('/[ \t\r\n\f]+/', ' ', $html);

    return trim(strtr($html, $kept));
}
