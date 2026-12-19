<?php
/**
 * Susie - Lien e-mail obfusqué (entités HTML décimales)
 *
 * Variables optionnelles définies avant l'include :
 * @var string $email_text    Libellé du lien (par défaut : l'adresse obfusquée)
 * @var string $email_subject Sujet pré-rempli (encodé automatiquement)
 * @var string $email_class   Classes CSS du lien
 */

$email_brut = $config['site']['email'] ?? '';

if (!empty($email_brut)) {
    $mailto = 'mailto:' . $email_brut;
    if (!empty($email_subject)) {
        $mailto .= '?subject=' . rawurlencode($email_subject);
    }

    $link_text  = !empty($email_text) ? htmlspecialchars($email_text) : susie_obfuscate($email_brut);
    $link_class = !empty($email_class) ? ' class="' . htmlspecialchars($email_class) . '"' : '';

    echo '<a href="' . susie_obfuscate($mailto) . '"' . $link_class . '>' . $link_text . '</a>';
}

unset($email_text, $email_subject, $email_class);
