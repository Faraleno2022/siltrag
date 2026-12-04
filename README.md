# SILTRAG2027 — Site officiel

Site vitrine du **Salon International de la Logistique et du Transport de Guinée (SILTRAG2027)** et des **Guinea Logistic Awards (GLA2027)**, du 24 au 27 mars 2027 à Conakry.

Site statique (HTML, CSS, JavaScript), sans dépendance ni étape de compilation.

## Structure

```
index.html            Page unique (accueil, salon, thème, programme, GLA, exposer, partenaires, contact)
assets/css/style.css  Styles et responsive
assets/js/main.js     Menu mobile, compte à rebours, onglets du programme, formulaire
assets/img/           Logo, favicon et visuels
```

## Voir le site en local

```bash
python -m http.server 8080
```

Puis ouvrir http://localhost:8080.

## Mise en ligne

N'importe quel hébergement statique convient : GitHub Pages (Settings → Pages → branche `main`, dossier `/`), Netlify, Vercel, ou un hébergeur classique (envoyer les fichiers par FTP).

## À compléter avant la mise en ligne

- **Domaine et e-mail** : le site utilise `siltrag.gn` / `contact@siltrag.gn`. L'affiche indique `siltrag.com` : choisir un seul domaine et remplacer partout (`index.html`, et `CONTACT_EMAIL` dans `assets/js/main.js`).
- **Formulaire** : il ouvre la messagerie du visiteur (`mailto:`). Pour recevoir les demandes directement, le brancher sur un service de formulaires (Formspree, Netlify Forms…) ou sur un script serveur.
- **Réseaux sociaux** : vérifier les liens X et LinkedIn, et ajouter les URL des pages Facebook et YouTube.
- **Lieu du salon** : à ajouter dès qu'il est confirmé.
- **Visuels** : les photos d'illustration ont été générées par IA. Les remplacer par de vraies photos dès qu'elles sont disponibles.
