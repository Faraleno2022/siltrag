<?php
/* Réglages des inscriptions SILTRAG2027. Aucun mot de passe ici : ce fichier est public sur GitHub. */
return [
    // Adresse qui envoie les confirmations et reçoit les nouvelles inscriptions.
    // Elle doit exister sur l'hébergement, sinon les e-mails risquent d'arriver en indésirables.
    'email' => 'contact@siltrag.gn',

    // Adresse définitive du site, inscrite dans le code QR des badges et les e-mails.
    // Ne pas la changer après l'ouverture des inscriptions. Vide = détectée automatiquement.
    'site_url' => 'https://www.siltrag.gn',

    // Dossier des inscriptions et des photos. Il doit rester HORS du dossier public du site.
    'dossier_donnees' => dirname(__DIR__, 2) . '/siltrag-data',

    // Nombre maximal d'inscriptions en 24 h, contre les envois abusifs.
    'max_par_connexion' => 100,
    'max_par_email' => 5,
];
