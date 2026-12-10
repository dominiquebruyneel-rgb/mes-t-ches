# Mes tâches (type Mail) — version 3 du 24/11/2026 (vue claire, polices Alegreya)

App web PHP 8 sans base de données. Les données sont dans `data/` (fichiers JSON).

## Installer (plus tard, seulement avec l'accord écrit de Dominique)

1. Créer un sous-domaine de test chez Infomaniak, par exemple `taches-mail.bdom.info`, avec son propre dossier et le certificat HTTPS gratuit (Let's Encrypt). Le HTTPS est obligatoire pour l'app sur l'iPad (PWA).
2. Déposer le contenu de ce dossier dans ce nouveau dossier. Pas de `router.php` (test local seulement, gardé hors du paquet).
3. Ne jamais déposer de `config.php` ni de `data/`. L'app crée `data/` au premier passage s'il est absent, et n'écrase jamais un fichier existant. `config.sample.php` sert de réglages par défaut ; pour personnaliser, le copier en `config.php` sur le serveur.
4. PHP 8.1 ou plus. Le dossier doit être inscriptible par PHP (pour créer `data/`). Aucune extension spéciale.
5. Ouvrir l'adresse, puis « Importer les tâches de Rappels (20/11) » en bas de page (une seule fois ; un second clic n'ajoute rien).

Le `.htaccess` fourni ne concerne que ce dossier : pas d'index de dossier, en-tête `X-Robots-Tag: noindex`, fichiers internes refusés. `data/` et `seed/` reçoivent chacun un `.htaccess` « Require all denied ».

## Fichiers

| Fichier | Rôle |
|---|---|
| `index.php` | Page (meta robots noindex, manifest, icônes) |
| `app.js`, `style.css` | Interface |
| `api.php` | Lecture et enregistrement, résumé pour Nori |
| `lib.php` | Fonctions communes |
| `config.sample.php` | Réglages par défaut (bots et mots-clés, jeton Nori) |
| `seed/rappels-20261120.json` | Les 38 tâches extraites de Rappels le 20/11/2026 |
| `manifest.webmanifest`, `sw.js`, `app-icons/` | App sur l'écran d'accueil (PWA) |
| `app-fonts/` | Alegreya et Alegreya Sans en woff2 (SIL OFL 1.1, licences `OFL-*.txt` jointes). Aucun fichier Antique Olive. |
| `data/taches.json` | Les tâches (créé automatiquement ; copie `taches.json.bak` avant chaque écriture) |
| `data/journal-nori.jsonl` | Journal en ajout seul (une ligne par changement) |

## Pour Nori

`api.php?action=journal&depuis=2026-11-22T08:00&format=texte` donne le résumé des changements (tâches cochées, rouvertes, annotées, bots modifiés, nouvelles tâches) depuis cette date, pour les tâches où « Prévenir Nori » est coché (par défaut). Sans `format=texte` : JSON avec les détails. `&tout=1` inclut aussi les tâches où Nori n'est pas prévenu.

Facultatif : mettre le hash SHA-256 d'un jeton dans `nori_jeton_sha256` (config.php). Le résumé demande alors `Authorization: Bearer <jeton>` (ou `&jeton=<jeton>` si l'hébergeur retire cet en-tête).

## Test local

Avec une copie du paquet et le routeur de test (hors paquet) : voir `../tests/v3/`.
