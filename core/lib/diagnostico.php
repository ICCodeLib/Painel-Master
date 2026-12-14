<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: diagnostico
 * Diagnóstico: teste de velocidade (speedTest*).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


// ---- Teste de velocidade (Core 1.6.22m) ----
// Latência/download/upload entre navegador e servidor do Painel +
// tempo de resposta de cada base. Payload descartável gerado em
// memória/stream, com teto de tamanho — nada gravado no servidor.
const SPEED_TEST_MAX_BYTES = 8388608; // 8 MB por requisição

function speedTestClassify(float $downloadMbps, float $latencyMs): string
{
    if ($downloadMbps >= 25 && $latencyMs <= 80) return 'boa';
    if ($downloadMbps >= 5 && $latencyMs <= 200) return 'regular';
    return 'fraca';
}

function speedTestHistory(LocalDbAdapter $db): array
{
    $raw = getSetting($db, 'speed_test_history', '[]');
    $rows = json_decode($raw, true);
    return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
}

function speedTestSave(LocalDbAdapter $db, array $actor, array $result): array
{
    $entry = [
        'at' => date('Y-m-d H:i:s'),
        'latency_ms' => round(max(0, (float)($result['latency_ms'] ?? 0)), 1),
        'latency_min_ms' => round(max(0, (float)($result['latency_min_ms'] ?? 0)), 1),
        'download_mbps' => round(max(0, (float)($result['download_mbps'] ?? 0)), 2),
        'upload_mbps' => round(max(0, (float)($result['upload_mbps'] ?? 0)), 2),
        'bases' => array_slice(array_map(static fn($b) => [
            'name' => substr((string)($b['name'] ?? ''), 0, 80),
            'ms' => isset($b['ms']) && $b['ms'] !== null ? (int)$b['ms'] : null,
            'status' => (int)($b['status'] ?? 0),
        ], array_filter((array)($result['bases'] ?? []), 'is_array')), 0, 10),
    ];
    $entry['class'] = speedTestClassify($entry['download_mbps'], $entry['latency_ms']);
    $history = speedTestHistory($db);
    array_unshift($history, $entry);
    $history = array_slice($history, 0, 20);
    setSetting($db, 'speed_test_history', (string)json_encode($history, JSON_UNESCAPED_UNICODE));
    recordAudit($db, 'info', 'sistema', 'teste_velocidade',
        sprintf('Teste de velocidade: download %s Mbps, upload %s Mbps, latência %s ms (%s).',
            $entry['download_mbps'], $entry['upload_mbps'], $entry['latency_ms'], $entry['class']),
        $actor, $entry);
    return $entry;
}

/** Tempo de resposta HTTP de uma base (sem credencial; corpo descartado). */
function speedTestBaseLatency(string $url, int $timeout = 5): array
{
    $check = validateSafeUrl($url);
    if (!$check['ok']) return ['ms' => null, 'status' => 0, 'error' => 'URL inválida'];
    $t0 = microtime(true);
    $status = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($check['url']);
        $seen = 0;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION],
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$seen) {
                $seen += strlen($chunk);
                return $seen > 65536 ? 0 : strlen($chunk); // basta o começo da resposta
            },
        ] + pmCurlTlsOpts(false));
        curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true,
            'header' => 'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION . "\r\n"]] + pmStreamTlsOpts(false));
        $fp = @fopen($check['url'], 'rb', false, $ctx);
        if ($fp) { fread($fp, 65536); fclose($fp); $status = 200; }
    }
    $ms = (int)round((microtime(true) - $t0) * 1000);
    return $status > 0
        ? ['ms' => $ms, 'status' => $status, 'error' => null]
        : ['ms' => null, 'status' => 0, 'error' => 'sem resposta'];
}
