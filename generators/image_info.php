<?php
/**
 * Susie - Affiche "<empreinte> <moteur> <largeur> <largeur mobile> <qualité>"
 * pour build.sh (cache des images et message d'information).
 */
require __DIR__ . '/../functions.php';

$s = susie_image_settings();
echo susie_image_signature(), ' ', susie_image_method(), ' ', $s['max_width'], ' ', $s['mobile_width'], ' ', $s['quality'], PHP_EOL;

