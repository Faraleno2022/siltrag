# Inscriptions sur Render et contrôle des entrées — conception et plan

Validé le 31/12/2026.

**But :** chaque inscrit reçoit par e-mail son badge avec code QR ; à l'entrée du salon (21–24 avril 2027), l'équipe repère les badges faux, annulés ou déjà utilisés.

## Approches étudiées

1. **Render, service Docker payant avec disque (retenue).** Le site y est déjà et se déploie depuis GitHub.
2. Hébergement PHP chez LWS : moins d'adaptations, mais il faut quitter Render.
3. Google Sheets ou billetterie externe : ne réutilisent pas le code existant.

## Décisions

- Image `php:8.4-apache`, base SQLite sur un disque monté dans `/var/data`. Sans disque, le démarrage échoue au lieu de perdre des inscriptions.
- Domaine `https://www.siltrag.com`, adresse `contact@siltrag.com`, envoi SMTP authentifié par `mail.siltrag.com:465` (extension curl de PHP, sans bibliothèque).
- Secrets dans les variables d'environnement Render : `SMTP_MDP`, `SILTRAG_MDP_ADMIN`, `SILTRAG_CODE_EQUIPE` (10 caractères au moins pour les deux derniers).
- L'agent se connecte sur `admin.php` avec le code d'équipe, puis scanne avec l'appareil photo du téléphone : le QR ouvre `verification.html`, qui affiche en plus l'état d'entrée et le bouton « Valider l'entrée ». Le code d'équipe ne donne pas accès à la liste des inscrits.
- Une entrée par badge et par jour (heure de Conakry = GMT), garantie par la clé primaire `(inscription_id, jour)`.
- L'adresse IP réelle du visiteur vient de l'en-tête du proxy, lu seulement sur Render.

## Hors périmètre

Scan hors connexion, annulation d'une entrée validée par erreur, statistiques de fréquentation.

## Plan

1. `Dockerfile`, `.dockerignore`, `render.yaml`.
2. `api/config.php`, `api/lib.php` : domaine, SMTP, adresse IP, sessions et rôles.
3. `admin.php` : deux mots de passe (organisation, équipe) lus dans l'environnement.
4. `api/badge.php`, `api/entree.php`, `verification.html`, `verification.js` : contrôle des entrées.
5. `tests/parcours.mjs` : inscription, deux e-mails, badge, entrée, second scan, faux badge, badge annulé, droits de l'équipe.
