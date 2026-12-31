<?php
/* Réglages des inscriptions SILTRAG2027. Aucun mot de passe ici : ce fichier est public sur GitHub.
   Les mots de passe sont dans les variables d'environnement SMTP_MDP, SILTRAG_MDP_ADMIN et SILTRAG_CODE_EQUIPE. */
return [
    // Adresse qui envoie les confirmations et reçoit les nouvelles inscriptions.
    // C'est aussi l'identifiant du serveur d'envoi.
    'email' => 'contact@siltrag.com',
    'smtp' => getenv('SMTP_URL') ?: 'smtps://mail.siltrag.com:465',

    // Adresse définitive du site, inscrite dans le code QR des badges et les e-mails.
    // Ne pas la changer après l'ouverture des inscriptions. Vide = détectée automatiquement.
    'site_url' => getenv('SITE_URL') ?: 'https://www.siltrag.com',

    // Dossier des inscriptions et des photos. Il doit rester HORS du dossier public du site.
    'dossier_donnees' => getenv('SILTRAG_DONNEES') ?: dirname(__DIR__, 2) . '/siltrag-data',

    // Nombre maximal d'inscriptions en 24 h, contre les envois abusifs.
    'max_par_connexion' => 100,
    'max_par_email' => 5,
];
