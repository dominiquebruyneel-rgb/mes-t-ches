<?php
// Mes tâches (type Mail) — configuration d'exemple.
// Pour personnaliser : copier ce fichier en config.php sur le serveur.
// L'app lit config.php s'il existe, sinon ce fichier. Elle n'écrit jamais dans config.php.
declare(strict_types=1);

return [
    // Dossier des données (créé automatiquement s'il est absent, jamais écrasé).
    'data_dir' => __DIR__ . '/data',

    // Fuseau pour les dates affichées et le journal.
    'fuseau' => 'Europe/Brussels',

    // Jeton de lecture du journal pour Nori (facultatif).
    // Vide = le résumé est lisible comme le reste de l'app (adresse non publiée + noindex).
    // Sinon : mettre ici le hash SHA-256 du jeton, jamais le jeton lui-même.
    // Exemple : php -r 'echo hash("sha256", "mon-jeton");'
    'nori_jeton_sha256' => '',

    // Bots proposés et mots-clés qui les suggèrent (titre, objet, message).
    'bots' => [
        'équinoxe game jeu'                   => ['equinoxe', 'jeu', 'arbalet', 'parrain', 'medaille', 'scenario', 'forteresse', 'heron', 'septimus', 'etoile'],
        'Publications - Super gestionnaire'   => ['publier', 'publication', 'article', 'post', 'instagram', 'flickr', 'yapafoto', 'linkedin', 'facebook', 'newsletter'],
        'FTP Infomaniak'                      => ['ftp', 'infomaniak', 'mise en ligne', 'mettre en ligne', 'serveur', 'site', 'deposer', 'hebergement'],
        'Mails - Super gestionnaire'          => ['mail', 'mails', 'courriel', 'gmail', 'email', 'repondre', 'boite'],
        'Drives - Super gestionnaire'         => ['drive', 'drives', 'dossier', 'fichier', 'fichiers', 'sauvegarde', 'classer', 'archive'],
        'Réseau & Starlink'                   => ['starlink', 'reseau', 'wifi', 'routeur', 'internet', 'connexion'],
        'Images et Photos'                    => ['image', 'images', 'photo', 'photos', 'illustration', 'dessin', 'visuel', 'visuels', 'logo', 'icone', 'icones', 'imagine'],
        'Santé - Super gestionnaire'          => ['sante', 'medecin', 'docteur', 'pharmacie', 'kine', 'dentiste', 'hopital', 'analyse', 'vaccin'],
        'Veille techno - Super gestionnaire'  => ['grok', 'ia', 'veille', 'nouveaute', 'nouveautes', 'techno', 'vision', 'modele'],
        'Relecteur Ogilvy'                    => ['relire', 'relecture', 'texte', 'textes', 'redaction', 'slogan', 'ogilvy', 'traduction'],
        'Cursor & Tech Jeux'                  => ['cursor', 'html', 'code', 'spine', 'three', 'prototype', 'app', 'pwa', 'webgl', 'splat'],
        'Nori · Coordination'                 => ['nori', 'coordination', 'planning'],
    ],

    // Nori est prévenu par défaut (journal) quand une tâche est cochée ou annotée.
    'nori_par_defaut' => true,
];
