<?php
// Mes tâches (type Mail) — page principale. Les données sont chargées par app.js via api.php.
declare(strict_types=1);
require __DIR__ . '/lib.php';
send_headers();
ensure_data_dir();
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow, noarchive">
<meta name="color-scheme" content="light">
<meta name="theme-color" content="#F7F1E3">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Mes tâches">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<title>Mes tâches</title>
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="app-icons/icon-192.png" type="image/png">
<link rel="apple-touch-icon" href="app-icons/apple-touch-icon.png">
<link rel="preload" href="app-fonts/alegreyasans-regular-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="style.css?v=3">
<script src="app.js?v=3" defer></script>
</head>
<body>
<a class="saut" href="#liste">Aller aux tâches</a>
<header class="entete">
  <h1>Mes tâches</h1>
  <p class="sous-titre">Chaque tâche se lit comme un mail. Cochez «&nbsp;Terminée&nbsp;»&nbsp;: elle part dans les archives, jamais effacée.</p>
  <p id="hors-ligne" class="bandeau" hidden>Hors ligne : vous voyez la dernière liste chargée. Les changements seront possibles au retour du réseau.</p>
  <p id="alerte" class="bandeau bandeau-erreur" role="alert" hidden></p>
</header>

<main>
  <details class="nouvelle" id="nouvelle">
    <summary><span aria-hidden="true">+</span> Nouvelle tâche</summary>
    <form id="form-ajout" novalidate>
      <p class="champ">
        <label for="n-titre">Titre <span class="obligatoire">(obligatoire)</span></label>
        <input id="n-titre" name="titre" type="text" required maxlength="200" autocomplete="off">
      </p>
      <p class="champ">
        <label for="n-objet">Objet</label>
        <input id="n-objet" name="objet" type="text" maxlength="500" autocomplete="off">
      </p>
      <p class="champ">
        <label for="n-message">Message</label>
        <textarea id="n-message" name="message" rows="4"></textarea>
      </p>
      <div class="rangee">
        <p class="champ">
          <label for="n-section">Rangement</label>
          <select id="n-section" name="section"></select>
        </p>
        <p class="champ">
          <label for="n-liste">Liste (comme dans Rappels)</label>
          <input id="n-liste" name="liste" type="text" maxlength="80" autocomplete="off">
        </p>
        <p class="champ">
          <label for="n-echeance">Échéance (facultatif)</label>
          <input id="n-echeance" name="echeance" type="date" min="2020-01-01" max="2100-12-31">
        </p>
      </div>
      <fieldset class="bots" id="n-bots">
        <legend>Bots en copie (proposés, à modifier si besoin)</legend>
      </fieldset>
      <p class="case">
        <input id="n-nori" type="checkbox" checked>
        <label for="n-nori">Prévenir Nori · Coordination quand cette tâche est cochée ou annotée</label>
      </p>
      <p><button type="submit" class="bouton bouton-principal">Ajouter la tâche</button></p>
    </form>
  </details>

  <nav class="filtres" aria-label="Trier la boîte">
    <div class="groupe-boutons" id="filtre-sections" role="group" aria-label="Rangement"></div>
    <div class="rangee">
      <p class="champ">
        <label for="filtre-bot">Concerne</label>
        <select id="filtre-bot"><option value="">Tous les bots</option></select>
      </p>
      <p class="champ">
        <label for="filtre-texte">Chercher</label>
        <input id="filtre-texte" type="search" autocomplete="off">
      </p>
    </div>
  </nav>

  <h2 id="titre-liste">Tâches</h2>
  <p id="etat" class="etat" role="status" aria-live="polite"></p>
  <div id="liste" tabindex="-1"></div>
</main>

<footer class="pied">
  <div id="bloc-import" hidden>
    <h2>Données de départ</h2>
    <p>Importer les 38 tâches extraites de Rappels le 20/11/2026. Celles déjà présentes ne sont ni remplacées ni dupliquées.</p>
    <p><button type="button" id="importer" class="bouton">Importer les tâches de Rappels (20/11)</button></p>
  </div>
  <p class="petit">Version du 24/11/2026. Page non indexée par les moteurs de recherche.</p>
</footer>
</body>
</html>
