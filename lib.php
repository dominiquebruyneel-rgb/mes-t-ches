<?php
// Mes tâches (type Mail) — fonctions communes.
declare(strict_types=1);

function cfg(): array
{
    static $c = null;
    if ($c === null) {
        $f = is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : __DIR__ . '/config.sample.php';
        $c = require $f;
        date_default_timezone_set($c['fuseau'] ?? 'Europe/Brussels');
    }
    return $c;
}

function data_dir(): string
{
    return rtrim(cfg()['data_dir'], '/');
}

/** Crée data/ et ses protections seulement s'ils sont absents. N'écrase jamais rien. */
function ensure_data_dir(): void
{
    $d = data_dir();
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
    }
    $protect = [
        '.htaccess' => "# Aucun accès HTTP direct aux données\nRequire all denied\n",
        'index.php' => "<?php\nhttp_response_code(403);\nheader('X-Robots-Tag: noindex');\necho 'Accès refusé.';\n",
    ];
    foreach ($protect as $name => $content) {
        $p = $d . '/' . $name;
        if (!file_exists($p)) {
            @file_put_contents($p, $content, LOCK_EX);
        }
    }
}

function send_headers(string $type = 'text/html; charset=utf-8'): void
{
    header('Content-Type: ' . $type);
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; connect-src 'self'; manifest-src 'self'; worker-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('Cache-Control: no-store');
}

function maintenant(): string
{
    return (new DateTimeImmutable('now'))->format('c');
}

function taches_path(): string { return data_dir() . '/taches.json'; }
function journal_path(): string { return data_dir() . '/journal-nori.jsonl'; }

function lire_taches(): array
{
    $p = taches_path();
    if (!is_file($p)) {
        return [];
    }
    $raw = file_get_contents($p);
    $d = json_decode((string) $raw, true);
    return is_array($d) ? $d : [];
}

/** Modifie les tâches sous verrou exclusif ; écriture atomique (tmp + rename), copie .bak avant. */
function modifier_taches(callable $fn)
{
    ensure_data_dir();
    $lock = fopen(data_dir() . '/.verrou', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Verrou impossible');
    }
    try {
        $taches = lire_taches();
        $res = $fn($taches);
        $json = json_encode(array_values($taches), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Encodage JSON impossible');
        }
        if (is_file(taches_path())) {
            @copy(taches_path(), taches_path() . '.bak');
        }
        $tmp = taches_path() . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $json . "\n") === false || !rename($tmp, taches_path())) {
            @unlink($tmp);
            throw new RuntimeException('Écriture impossible : data/ est-il inscriptible ?');
        }
        return $res;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Journal en ajout seul (une ligne JSON par changement). Jamais réécrit. */
function journaliser(array $e): void
{
    ensure_data_dir();
    $e = ['quand' => maintenant()] + $e;
    $line = json_encode($e, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    file_put_contents(journal_path(), $line, FILE_APPEND | LOCK_EX);
}

function lire_journal(): array
{
    if (!is_file(journal_path())) {
        return [];
    }
    $out = [];
    foreach (file(journal_path(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
        $d = json_decode($l, true);
        if (is_array($d)) {
            $out[] = $d;
        }
    }
    return $out;
}

function normaliser(string $s): string
{
    // Sans dépendre de mbstring ni d'iconv : table des accents français courants.
    $s = strtr($s, [
        'À'=>'a','Â'=>'a','Ä'=>'a','Á'=>'a','à'=>'a','â'=>'a','ä'=>'a','á'=>'a','Ç'=>'c','ç'=>'c',
        'É'=>'e','È'=>'e','Ê'=>'e','Ë'=>'e','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'Î'=>'i','Ï'=>'i','Í'=>'i','î'=>'i','ï'=>'i','í'=>'i','Ô'=>'o','Ö'=>'o','Ó'=>'o','ô'=>'o','ö'=>'o','ó'=>'o',
        'Ù'=>'u','Û'=>'u','Ü'=>'u','Ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ú'=>'u','Ÿ'=>'y','ÿ'=>'y',
        'Œ'=>'oe','œ'=>'oe','Æ'=>'ae','æ'=>'ae','’'=>' ',"'"=>' ',
    ]);
    $s = strtolower($s);
    return preg_replace('/[^a-z0-9]+/', ' ', $s) ?? $s;
}

/** Bots suggérés d'après les mots-clés (titre + objet + message). */
function suggerer_bots(string $texte): array
{
    $n = ' ' . normaliser($texte) . ' ';
    $res = [];
    foreach (cfg()['bots'] as $bot => $mots) {
        foreach ($mots as $m) {
            if (str_contains($n, ' ' . normaliser($m) . ' ')) {
                $res[] = $bot;
                break;
            }
        }
    }
    return $res;
}

function nouvel_id(): string
{
    return 't-' . date('Ymd') . '-' . bin2hex(random_bytes(4));
}

function texte_court(?string $s, int $max = 500): string
{
    $s = trim((string) $s);
    // Coupe sans casser un caractère UTF-8 (sans dépendre de mbstring).
    if (preg_match('/^.{0,' . $max . '}/us', $s, $m)) {
        return $m[0];
    }
    return '';
}

const SECTIONS = ['urgent' => 'Urgentes', 'attente' => 'En attente', 'sansdate' => 'À faire sans date', 'plus' => 'Plus tard', 'classer' => 'À classer'];
