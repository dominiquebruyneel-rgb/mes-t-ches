<?php
// Mes tâches (type Mail) — API JSON de l'interface et résumé pour Nori.
declare(strict_types=1);
require __DIR__ . '/lib.php';

send_headers('application/json; charset=utf-8');

function repondre(array $d, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function exiger_ecriture(): array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        repondre(['erreur' => 'POST attendu'], 405);
    }
    // Protection CSRF simple : en-tête personnalisé (impose une vérification CORS) + même origine.
    if (($_SERVER['HTTP_X_TACHES_APP'] ?? '') !== '1') {
        repondre(['erreur' => 'Requête refusée'], 403);
    }
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
        repondre(['erreur' => 'Origine refusée'], 403);
    }
    $body = json_decode((string) file_get_contents('php://input'), true);
    return is_array($body) ? $body : [];
}

function trouver(array &$taches, string $id): ?int
{
    foreach ($taches as $i => $t) {
        if (($t['id'] ?? '') === $id) {
            return $i;
        }
    }
    return null;
}

function bots_valides($liste): array
{
    $ok = array_keys(cfg()['bots']);
    $out = [];
    foreach ((array) $liste as $b) {
        if (is_string($b) && in_array($b, $ok, true) && !in_array($b, $out, true)) {
            $out[] = $b;
        }
    }
    return $out;
}

function enrichir(array $t): array
{
    $t['suggeres'] = suggerer_bots(($t['titre'] ?? '') . ' ' . ($t['objet'] ?? '') . ' ' . ($t['message'] ?? ''));
    return $t;
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'liste':
            ensure_data_dir();
            $c = cfg();
            $mots = [];
            foreach ($c['bots'] as $b => $m) {
                $mots[$b] = array_map('normaliser', $m);
            }
            repondre([
                'taches' => array_map('enrichir', lire_taches()),
                'sections' => SECTIONS,
                'bots' => $mots,
                'nori_par_defaut' => (bool) ($c['nori_par_defaut'] ?? true),
                'graine_disponible' => is_file(__DIR__ . '/seed/rappels-20261120.json'),
                'ecriture_ok' => is_writable(data_dir()),
            ]);

        case 'ajouter':
            $b = exiger_ecriture();
            $titre = texte_court($b['titre'] ?? '', 200);
            if ($titre === '') {
                repondre(['erreur' => 'Le titre est obligatoire.'], 422);
            }
            $section = array_key_exists($b['section'] ?? '', SECTIONS) ? $b['section'] : 'sansdate';
            $now = maintenant();
            $t = [
                'id' => nouvel_id(),
                'section' => $section,
                'titre' => $titre,
                'liste' => texte_court($b['liste'] ?? '', 80),
                'echeance' => texte_court($b['echeance'] ?? '', 40),
                'rappel' => '',
                'objet' => texte_court($b['objet'] ?? '', 500),
                'message' => texte_court($b['message'] ?? '', 8000),
                'concerne' => bots_valides($b['concerne'] ?? []),
                'note' => '',
                'note_modifiee' => '',
                'terminee' => false,
                'terminee_le' => '',
                'prevenir_nori' => (bool) ($b['prevenir_nori'] ?? cfg()['nori_par_defaut']),
                'cree' => date('d/m/Y'),
                'modifie' => $now,
                'origine' => 'app',
            ];
            modifier_taches(function (array &$ts) use ($t) { $ts[] = $t; });
            journaliser(['type' => 'ajout', 'tache_id' => $t['id'], 'titre' => $t['titre'], 'concerne' => $t['concerne'], 'prevenir_nori' => $t['prevenir_nori']]);
            repondre(['ok' => true, 'tache' => enrichir($t)]);

        case 'modifier':
            $b = exiger_ecriture();
            $id = (string) ($b['id'] ?? '');
            $res = modifier_taches(function (array &$ts) use ($id, $b) {
                $i = trouver($ts, $id);
                if ($i === null) {
                    return null;
                }
                $t = &$ts[$i];
                $events = [];
                $now = maintenant();
                if (array_key_exists('prevenir_nori', $b)) {
                    $v = (bool) $b['prevenir_nori'];
                    if ($v !== (bool) ($t['prevenir_nori'] ?? true)) {
                        $t['prevenir_nori'] = $v;
                        $events[] = ['type' => 'prevenir_nori', 'apres' => $v];
                    }
                }
                if (array_key_exists('terminee', $b)) {
                    $v = (bool) $b['terminee'];
                    if ($v !== (bool) ($t['terminee'] ?? false)) {
                        $t['terminee'] = $v;
                        $t['terminee_le'] = $v ? $now : '';
                        $events[] = ['type' => $v ? 'terminee' : 'rouverte'];
                    }
                }
                if (array_key_exists('note', $b)) {
                    $v = texte_court($b['note'], 8000);
                    if ($v !== ($t['note'] ?? '')) {
                        $events[] = ['type' => 'note', 'avant' => $t['note'] ?? '', 'apres' => $v];
                        $t['note'] = $v;
                        $t['note_modifiee'] = $now;
                    }
                }
                if (array_key_exists('concerne', $b)) {
                    $v = bots_valides($b['concerne']);
                    if ($v !== ($t['concerne'] ?? [])) {
                        $events[] = ['type' => 'concerne', 'avant' => $t['concerne'] ?? [], 'apres' => $v];
                        $t['concerne'] = $v;
                    }
                }
                if (array_key_exists('section', $b) && array_key_exists($b['section'], SECTIONS) && $b['section'] !== ($t['section'] ?? '')) {
                    $events[] = ['type' => 'section', 'avant' => $t['section'] ?? '', 'apres' => $b['section']];
                    $t['section'] = $b['section'];
                }
                if ($events) {
                    $t['modifie'] = $now;
                }
                return ['tache' => $t, 'events' => $events];
            });
            if ($res === null) {
                repondre(['erreur' => 'Tâche introuvable.'], 404);
            }
            foreach ($res['events'] as $e) {
                journaliser($e + ['tache_id' => $id, 'titre' => $res['tache']['titre'], 'concerne' => $res['tache']['concerne'] ?? [], 'prevenir_nori' => (bool) ($res['tache']['prevenir_nori'] ?? true)]);
            }
            repondre(['ok' => true, 'tache' => enrichir($res['tache']), 'changements' => count($res['events'])]);

        case 'importer':
            exiger_ecriture();
            $seed = json_decode((string) @file_get_contents(__DIR__ . '/seed/rappels-20261120.json'), true);
            if (!is_array($seed) || !isset($seed['taches'])) {
                repondre(['erreur' => 'Données de départ introuvables.'], 404);
            }
            $ajoutees = modifier_taches(function (array &$ts) use ($seed) {
                $n = 0;
                foreach ($seed['taches'] as $s) {
                    if (trouver($ts, $s['id']) !== null) {
                        continue; // déjà importée : on ne remplace rien
                    }
                    $s['concerne'] = bots_valides($s['concerne'] ?? []);
                    $s += ['note' => '', 'note_modifiee' => '', 'terminee' => false, 'terminee_le' => '', 'prevenir_nori' => (bool) cfg()['nori_par_defaut'], 'origine' => 'Rappels 20/11/2026'];
                    $ts[] = $s;
                    $n++;
                }
                return $n;
            });
            if ($ajoutees > 0) {
                journaliser(['type' => 'import', 'nombre' => $ajoutees, 'source' => 'Rappels 20/11/2026', 'prevenir_nori' => false]);
            }
            repondre(['ok' => true, 'ajoutees' => $ajoutees]);

        case 'journal':
            // Lecture pour Nori : résumé des changements depuis une date.
            $hash = (string) (cfg()['nori_jeton_sha256'] ?? '');
            if ($hash !== '') {
                $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
                $tok = preg_match('/^Bearer\s+(.+)$/i', $auth, $m) ? trim($m[1]) : (string) ($_GET['jeton'] ?? '');
                if ($tok === '' || !hash_equals($hash, hash('sha256', $tok))) {
                    repondre(['erreur' => 'Jeton requis'], 401);
                }
            }
            $depuisTxt = (string) ($_GET['depuis'] ?? '');
            try {
                $depuis = $depuisTxt !== '' ? new DateTimeImmutable($depuisTxt) : new DateTimeImmutable('-1 day');
            } catch (Exception $e) {
                repondre(['erreur' => 'Date « depuis » illisible (exemple : 2026-11-22T08:00).'], 422);
            }
            $tout = ($_GET['tout'] ?? '') === '1';
            $libelles = ['terminee' => 'cochée terminée', 'rouverte' => 'rouverte', 'note' => 'note modifiée', 'concerne' => 'bots modifiés', 'ajout' => 'nouvelle tâche', 'section' => 'rangée ailleurs', 'prevenir_nori' => 'prévenir Nori changé', 'import' => 'import'];
            $entrees = [];
            $resume = [];
            foreach (lire_journal() as $e) {
                if (new DateTimeImmutable($e['quand']) <= $depuis) {
                    continue;
                }
                if (!$tout && empty($e['prevenir_nori'])) {
                    continue;
                }
                $entrees[] = $e;
                $q = (new DateTimeImmutable($e['quand']))->format('d/m H:i');
                $l = $q . ' — ' . ($libelles[$e['type']] ?? $e['type']);
                if (isset($e['titre'])) {
                    $l .= ' : « ' . $e['titre'] . ' »';
                }
                if ($e['type'] === 'note') {
                    $l .= ' — note : ' . ($e['apres'] !== '' ? $e['apres'] : '(effacée)');
                } elseif ($e['type'] === 'concerne') {
                    $l .= ' — concerne : ' . (implode(', ', $e['apres']) ?: 'aucun bot');
                } elseif ($e['type'] === 'import') {
                    $l .= ' de ' . $e['nombre'] . ' tâches';
                }
                if (!empty($e['concerne']) && $e['type'] !== 'concerne') {
                    $l .= ' [concerne : ' . implode(', ', $e['concerne']) . ']';
                }
                $resume[] = $l;
            }
            $out = [
                'depuis' => $depuis->format('c'),
                'jusqu_a' => maintenant(),
                'nombre' => count($entrees),
                'resume' => $resume,
                'entrees' => $entrees,
            ];
            if (($_GET['format'] ?? '') === 'texte') {
                header('Content-Type: text/plain; charset=utf-8');
                echo "Changements depuis " . $depuis->format('d/m/Y H:i') . " (" . count($resume) . ")\n" . implode("\n", $resume) . "\n";
                exit;
            }
            repondre($out);

        default:
            repondre(['erreur' => 'Action inconnue'], 400);
    }
} catch (Throwable $e) {
    repondre(['erreur' => $e->getMessage()], 500);
}
