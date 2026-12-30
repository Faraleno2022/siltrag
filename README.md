# SILTRAG2027 — Site officiel

Site vitrine du **Salon International de la Logistique et du Transport de Guinée (SILTRAG2027)** et des **Guinea Logistic Awards (GLA2027)**, du 21 au 24 avril 2027 à Conakry.

Site HTML, CSS et JavaScript, sans étape de compilation. Les inscriptions en ligne (badge, code QR, e-mails) utilisent en plus quelques scripts PHP.

## Structure

```
index.html            Page unique (accueil, salon, thème, programme, GLA, exposer, partenaires, contact)
assets/css/style.css  Styles et responsive
badge.html            Badge du participant, à télécharger ou imprimer
verification.html     Page ouverte par le code QR du badge
admin.php             Espace organisateur : liste, export Excel, annulation des badges (PHP)
api/                  Inscriptions : enregistrement, e-mails, données du badge (PHP)
assets/js/main.js     Menu mobile, compte à rebours, onglets du programme, formulaire
assets/js/badge.js    Dessin du badge
assets/js/verification.js  Vérification du badge
assets/js/vendor/     Générateur de code QR (qrcode-generator 2.0.4, licence MIT)
assets/img/           Logo, favicon et visuels (objet-*.webp et mode-*.webp : petits objets animés)
assets/video/         Logo animé du bandeau (sans son)
```

## Voir le site en local

```bash
php -S localhost:8080
```

Puis ouvrir http://localhost:8080.

## Mise en ligne

Il faut un **hébergement avec PHP 8.0 ou plus**, l'extension `pdo_sqlite` (et de préférence `gd`), et l'envoi d'e-mails activé. GitHub Pages, Netlify et Vercel n'exécutent pas PHP : le site s'y affiche, mais le formulaire ouvre alors la messagerie du visiteur, sans photo, badge ni confirmation automatique.

1. Créer la boîte `contact@siltrag.gn` chez l'hébergeur (SPF et DKIM activés, pour éviter les indésirables).
2. Faire pointer `https://www.siltrag.gn` vers l'hébergement : cette adresse (`site_url` dans `api/config.php`) est inscrite dans les codes QR et les e-mails.
3. Envoyer tous les fichiers dans le dossier public. Le site doit être en HTTPS.
4. Choisir le mot de passe de l'espace organisateur : ouvrir `/admin.php` une première fois, puis créer le fichier `siltrag-data/mot-de-passe.txt` contenant seulement le mot de passe (10 caractères au moins). Il est remplacé par son empreinte à l'ouverture suivante de la page. Pour le changer ou en cas d'oubli, remplacer le contenu du fichier. Ne jamais mettre ce mot de passe dans le dépôt.
5. Faire une inscription d'essai, scanner le badge et vérifier la réception des deux e-mails.

Les inscriptions et les photos sont dans `siltrag-data/inscriptions.sqlite`, créé à côté du dossier public du site. Ce dossier contient des données personnelles : il ne doit pas être accessible depuis le web, et il faut le sauvegarder régulièrement. S'il est perdu, les badges déjà émis ne sont plus vérifiables.

## À compléter avant la mise en ligne

- **Domaine et e-mail** : le site utilise `siltrag.gn` / `contact@siltrag.gn`. L'affiche indique `siltrag.com` : choisir un seul domaine et remplacer partout (`index.html`, `CONTACT_EMAIL` dans `assets/js/main.js`, et `api/config.php`).
- **Inscriptions** : suivre les étapes de « Mise en ligne » (hébergement PHP, domaine, boîte e-mail).
- **Réseaux sociaux** : vérifier les liens X et LinkedIn, et ajouter les URL des pages Facebook et YouTube.
- **Lieu du salon** : à ajouter dès qu'il est confirmé.
- **Visuels** : les photos d'illustration ont été générées par IA. Les remplacer par de vraies photos dès qu'elles sont disponibles.
