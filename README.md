# SILTRAG2027 — Site officiel

Site vitrine du **Salon International de la Logistique et du Transport de Guinée (SILTRAG2027)** et des **Guinea Logistic Awards (GLA2027)**, du 21 au 24 avril 2027 à Conakry.

Site HTML, CSS et JavaScript, sans étape de compilation. Les inscriptions en ligne (badge, code QR, e-mails) utilisent en plus quelques scripts PHP.

## Structure

```
index.html            Page unique (accueil, salon, thème, programme, GLA, exposer, partenaires, contact)
assets/css/style.css  Styles et responsive
badge.html            Badge du participant, à télécharger ou imprimer
verification.html     Page ouverte par le code QR du badge
admin.php             Espace organisateur (liste, export Excel, annulation) et connexion de l'équipe d'accueil (PHP)
api/                  Inscriptions : enregistrement, e-mails, données du badge, entrées (PHP)
assets/js/main.js     Menu mobile, compte à rebours, onglets du programme, formulaire
assets/js/badge.js    Dessin du badge
assets/js/verification.js  Vérification du badge
assets/js/vendor/     Générateur de code QR (qrcode-generator 2.0.4, licence MIT)
assets/img/           Logo, favicon et visuels (objet-*.webp et mode-*.webp : petits objets animés)
Dockerfile, render.yaml  Hébergement sur Render
tests/                Test du parcours complet
assets/video/         Logo animé du bandeau (sans son)
```

## Voir le site en local

```bash
php -S localhost:8080
```

Puis ouvrir http://localhost:8080.

## Tester

```bash
node tests/parcours.mjs
```

Vérifie l'inscription, les e-mails (faux serveur), le badge et le contrôle des entrées. Il faut Node.js et PHP avec `pdo_sqlite`, `gd` et `curl`.

## Mise en ligne sur Render

Le site a besoin de PHP et d'un disque : un « Static Site » ou un service gratuit ne suffit pas. `render.yaml` décrit le service payant à créer.

1. Chez LWS, créer la boîte `contact@siltrag.com` et activer DKIM.
2. Dans Render : **New → Blueprint**, choisir ce dépôt, puis saisir les trois valeurs demandées :
   - `SMTP_MDP` : mot de passe de la boîte `contact@siltrag.com` ;
   - `SILTRAG_MDP_ADMIN` : mot de passe de l'organisation (10 caractères au moins) ;
   - `SILTRAG_CODE_EQUIPE` : code de l'équipe d'accueil, différent (10 caractères au moins).
3. Dans le service, **Settings → Custom Domains**, ajouter `www.siltrag.com`.
4. Chez LWS, dans la zone DNS : `www` en CNAME vers l'adresse `….onrender.com` du service, `siltrag.com` en A vers `216.24.57.1`, et supprimer les entrées AAAA de ces deux noms. **Ne pas toucher aux entrées MX, SPF et `mail`** : elles font fonctionner les e-mails.
5. Faire une inscription d'essai, vérifier les deux e-mails et scanner le badge.
6. Supprimer l'ancien « Static Site » et désactiver GitHub Pages.

Ces mots de passe ne doivent jamais être écrits dans le dépôt. En changer un dans Render déconnecte les personnes qui l'utilisaient.

Les inscriptions et les photos sont dans `/var/data/inscriptions.sqlite`, sur le disque Render (sauvegardé chaque jour, copies gardées 7 jours). S'il est perdu, les badges déjà émis ne sont plus vérifiables : exporter régulièrement la liste depuis l'espace organisateur.

## Contrôle des entrées

1. Chaque agent ouvre `www.siltrag.com/admin.php` sur son téléphone et saisit le code d'équipe, une fois par jour.
2. Il vise le code QR du badge avec l'appareil photo, puis touche le lien.
3. Vert : comparer la photo et toucher « Valider l'entrée ». Orange : badge déjà utilisé aujourd'hui, avec l'heure. Rouge : badge faux ou annulé.

Un badge permet une entrée par jour. Une connexion internet est nécessaire.

## À compléter avant la mise en ligne

- **Réseaux sociaux** : vérifier les liens X et LinkedIn, et ajouter les URL des pages Facebook et YouTube.
- **Lieu du salon** : à ajouter dès qu'il est confirmé.
- **Visuels** : les photos d'illustration ont été générées par IA. Les remplacer par de vraies photos dès qu'elles sont disponibles.
