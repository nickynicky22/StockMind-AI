<?php
declare(strict_types=1);

/**
 * StockMind AI — Tests de performance et de robustesse sous charge légère.
 * 
 * Vérifie : temps de réponse des endpoints critiques, bornes de pagination,
 * et absence d'erreur sous requêtes itératives légères.
 * 
 * Usage :
 *   1. Démarrer serveur : php -S 127.0.0.1:8080 -t public cli/dev-server.php
 *   2. Lancer : php cli/test-perf.php [http://127.0.0.1:8080]
 */

const BASE_DEFAUT = 'http://127.0.0.1:8080';
const MDP_DEMO = 'Stockmind2026!';

$baseUrl = rtrim($argv[1] ?? BASE_DEFAUT, '/');

final class Perf
{
    private int $passes = 0;
    /** @var list<array{string,string}> */
    private array $echecs = [];
    private string $section = '';
    private string $jar;

    public function __construct(private readonly string $baseUrl)
    {
        $this->jar = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'stockmind-perf-' . getmypid() . '.txt';
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    public function section(string $titre): void
    {
        $this->section = $titre;
        echo "\n\033[1m── {$titre} " . str_repeat('─', max(2, 60 - mb_strlen($titre))) . "\033[0m\n";
    }

    public function ok(string $libelle, bool $conforme, string $note = '', string $raison = ''): void
    {
        if ($conforme) {
            $this->passes++;
            printf("  \033[32m[OK]\033[0m %-56s %s\n", $libelle, $note);
        } else {
            $this->echecs[] = [$this->section, $libelle . ($raison !== '' ? ' : ' . $raison : '')];
            printf("  \033[31m[ÉCHEC]\033[0m %s\n         ↳ %s\n", $libelle, $raison !== '' ? $raison : $note);
        }
    }

    /**
     * @return array{status:int,body:array<string,mixed>,raw:string,timeMs:float}
     */
    public function http(string $method, string $chemin, mixed $payload = null, bool $avecSession = false, array $enTetes = []): array
    {
        $ch = curl_init($this->baseUrl . $chemin);
        // X-Requested-With : en-tête exigé par le routeur pour toute mutation
        // d'API (défense CSRF), comme le fait le client JavaScript du frontend.
        $headers = array_merge(['Accept: application/json', 'X-Requested-With: XMLHttpRequest'], $enTetes);

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => false,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => 30,
        ];

        if ($avecSession) {
            $options[CURLOPT_COOKIEJAR]  = $this->jar;
            $options[CURLOPT_COOKIEFILE] = $this->jar;
        }

        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        $options[CURLOPT_CONNECTTIMEOUT_MS] = 5000;
        $options[CURLOPT_TIMEOUT_MS] = 30000;

        $start = microtime(true);
        curl_setopt_array($ch, $options);
        $raw = (string) curl_exec($ch);
        $timeMs = (microtime(true) - $start) * 1000;
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decode = json_decode((string) $raw, true);

        return [
            'status'  => $status,
            'body'    => is_array($decode) ? $decode : [],
            'raw'     => (string) $raw,
            'timeMs'  => $timeMs,
        ];
    }

    public function loginAdmin(): bool
    {
        $rep = $this->http('POST', '/api/auth/login', ['username' => 'admin', 'password' => MDP_DEMO], true);
        return $rep['status'] === 200;
    }

    public function synthese(): int
    {
        echo "\n" . str_repeat('═', 78) . "\n";
        if ($this->echecs === []) {
            printf("  \033[32m✔ TESTS DE PERFORMANCE CONFORMES (%d vérifications)\033[0m\n\n", $this->passes);
            return 0;
        }
        printf("  \033[31m✘ %d NON-CONFORMITÉ(S) SUR %d VÉRIFICATION(S)\033[0m\n\n", count($this->echecs), $this->passes + count($this->echecs));
        foreach ($this->echecs as [$section, $message]) {
            echo "  • [{$section}] {$message}\n";
        }
        echo "\n";
        return 1;
    }
}

$perf = new Perf($baseUrl);

echo "\n" . str_repeat('═', 78) . "\n";
echo "  STOCKMIND AI — TESTS DE PERFORMANCE\n";
echo "  Cible : {$baseUrl}\n";
echo str_repeat('═', 78) . "\n";

try {
    $sante = $perf->http('GET', '/api/health');
    $perf->ok('API accessible', $sante['status'] === 200, 'HTTP ' . $sante['status']);
} catch (Throwable $e) {
    echo "\n  \033[31mLe serveur ne répond pas : {$e->getMessage()}\033[0m\n";
    exit(1);
}

if (!$perf->loginAdmin()) {
    echo "\n  \033[31mÉchec de connexion admin\033[0m\n";
    exit(1);
}

$perf->section('Temps de réponse (endpoints critiques)');

$checks = [
    ['GET', '/api/dashboard', null, 1000],
    ['GET', '/api/catalog/products?per_page=25', null, 1000],
    ['GET', '/api/stock/items?per_page=25', null, 1000],
    ['GET', '/api/stock/movements?per_page=25', null, 1000],
    ['GET', '/api/sales/orders?per_page=25', null, 1000],
    ['GET', '/api/purchasing/orders?per_page=25', null, 1000],
    ['GET', '/api/alerts?per_page=25', null, 1000],
    ['GET', '/api/admin/users?per_page=25', null, 1000],
    ['GET', '/api/analytics/kpis', null, 1500],
];

foreach ($checks as [$m, $p, $payload, $maxMs]) {
    $rep = $perf->http($m, $p, $payload, true);
    $ok = $rep['status'] >= 200 && $rep['status'] < 400 && $rep['timeMs'] <= $maxMs;
    $perf->ok(sprintf('%s %s', $m, $p), $ok, sprintf('HTTP %d - %.0fms (max %dms)', $rep['status'], $rep['timeMs'], $maxMs),
        $ok ? '' : sprintf('temps trop élevé ou statut %d', $rep['status']));
}

$perf->section('Stabilité (requêtes consécutives)');

$stable = true;
for ($i = 0; $i < 10; $i++) {
    $r = $perf->http('GET', '/api/catalog/products?per_page=10', null, true);
    if ($r['status'] !== 200) {
        $stable = false;
        break;
    }
    usleep(10000);
}
$perf->ok('10 requêtes consécutives /api/catalog/products', $stable, $stable ? 'toutes HTTP 200' : 'échec détecté');

$perf->section('Pagination bornée');

$r = $perf->http('GET', '/api/catalog/products?per_page=5000', null, true);
$pp = (int) ($r['body']['meta']['per_page'] ?? 0);
$perf->ok('per_page borné (≤ 200)', $pp > 0 && $pp <= 200, 'per_page=' . $pp);

exit($perf->synthese());
