<?php
declare(strict_types=1);
/**
 * Suíte de testes estruturais do Core do Painel Master (sem framework).
 *
 * Uso:
 *   php tests/run.php                    roda tudo e compara com o snapshot
 *   php tests/run.php --update-snapshot  regrava tests/snapshot-lib.json
 *   PAINEL_TEST_URL=http://127.0.0.1:8082/ php tests/run.php
 *                                        + smoke HTTP (GET na URL, espera 200)
 *
 * O que verifica:
 *   1. Lint (php -l) de todos os .php do Core (raiz, api/, lib/, sql/,
 *      storage/, tests/), sem .git.
 *   2. Declarações top-level de lib.php + lib/*.php por análise estática
 *      (tokenizer, sem executar): nenhuma função/classe/constante duplicada.
 *   3. lib.php carrega num processo isolado (tests/snapshot.php) e a
 *      superfície pública (funções+assinaturas, classes+métodos, constantes)
 *      é idêntica ao snapshot gravado — prova de refatoração sem mudança
 *      de comportamento (ex.: quebra por domínio da geração 1.0.1).
 *   4. Versão única (FALHA se divergir): version.txt ==
 *      PAINEL_MASTER_VERSION == cabeçalhos de lib.php/index.php;
 *      api/v1.php (apiVersion/X-API-Version) e site.php usam a constante,
 *      sem número hardcoded; .htaccess/sw.js sem versão hardcoded;
 *      exemplo de ZIP no index.php sem versão velha; nenhum fallback
 *      `modulo_versao` com número inventado em lib/*.php; piso de PHP
 *      (PAINEL_MIN_PHP_VERSION) é o documentado. Se os repositórios dos
 *      módulos estiverem ao lado (ambiente de desenvolvimento), confere
 *      também: minPhpVersion dos 14 módulos + privado == piso do Core,
 *      TV (versaoLayoutTv) e Relógio (MODULE_VERSION) == manifesto, e
 *      todo literal `modulo_versao` dos módulos == versão do manifesto.
 *   5. Todo lib/*.php é carregado pelo lib.php exatamente uma vez
 *      (require_once) e nenhum require aponta para arquivo inexistente.
 *   6. Contagem de linhas/funções por arquivo (relatório, sem assert).
 *   8. Backend do Site funcional (tests/site-backend.php, SQLite temp).
 *   9. Essenciais do Core (tests/core-essenciais.php, SQLite temp).
 *  10. Âncoras dos tours + permissões dos manifestos (módulos ao lado).
 *  11. Rastreamento do entregador (tests/entregas-rastreio.php).
 *
 * Sai com código 1 se qualquer verificação (exceto avisos) falhar.
 * Só CLI.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden');
}

$root = dirname(__DIR__);
$updateSnapshot = in_array('--update-snapshot', $argv, true);
$failures = [];

function check(bool $ok, string $label, array &$failures): void
{
    echo ($ok ? '  OK   ' : '  FALHA') . ' ' . $label . "\n";
    if (!$ok) {
        $failures[] = $label;
    }
}

function phpFiles(string $root): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static fn(SplFileInfo $f): bool => $f->getFilename() !== '.git'
        )
    );
    foreach ($it as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
            $files[] = $file->getPathname();
        }
    }
    sort($files);
    return $files;
}

/**
 * Declarações top-level (função/classe/interface/trait/enum/const) de um
 * arquivo, via tokenizer — sem executar o arquivo. Funções condicionais
 * (dentro de if no topo, ex.: polyfills) entram marcadas como depth 1.
 * Strings/heredocs com código gerado não contam (são tokens de string).
 *
 * @return array<int, array{kind:string,name:string,line:int,depth:int}>
 */
function topLevelDecls(string $file): array
{
    $tokens = token_get_all((string)file_get_contents($file));
    $n = count($tokens);
    $text = static fn($t): string => is_array($t) ? $t[1] : $t;
    $nextMeaningful = static function (int $i) use ($tokens, $n): ?int {
        for ($j = $i + 1; $j < $n; $j++) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $j;
        }
        return null;
    };
    $prevMeaningful = static function (int $i) use ($tokens): ?int {
        for ($j = $i - 1; $j >= 0; $j--) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $j;
        }
        return null;
    };
    // Índice do token que fecha a declaração iniciada em $start.
    $declEnd = static function (int $start, string $kind) use ($tokens, $n, $text): int {
        $paren = 0;
        $brace = 0;
        $started = false;
        for ($i = $start; $i < $n; $i++) {
            $t = $tokens[$i];
            if (is_array($t)) {
                if ($t[0] === T_CURLY_OPEN || $t[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                    $brace++;
                }
                continue;
            }
            $txt = $text($t);
            if ($txt === '(') {
                $paren++;
            } elseif ($txt === ')') {
                $paren--;
            } elseif ($txt === '{') {
                if ($paren === 0) {
                    $started = true;
                }
                $brace++;
            } elseif ($txt === '}') {
                $brace--;
                if ($started && $brace === 0) {
                    return $i;
                }
            } elseif ($txt === ';' && $paren === 0 && $brace === 0 && ($kind === 'const' || !$started)) {
                return $i;
            }
        }
        return $n - 1;
    };

    $decls = [];
    $depth = 0;
    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        if (is_array($t)) {
            if ($t[0] === T_CURLY_OPEN || $t[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
                continue;
            }
            if ($depth > 1 || !in_array($t[0], [T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_CONST], true)) {
                continue;
            }
            $kind = null;
            $name = null;
            if ($t[0] === T_FUNCTION) {
                $j = $nextMeaningful($i);
                if ($j !== null && $text($tokens[$j]) === '&') {
                    $j = $nextMeaningful($j);
                }
                if ($j === null || !is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING) {
                    continue; // closure
                }
                $kind = 'function';
                $name = $tokens[$j][1];
            } elseif ($t[0] === T_CONST) {
                $j = $nextMeaningful($i);
                if ($j === null || !is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING) {
                    continue;
                }
                $kind = 'const';
                $name = $tokens[$j][1];
            } else {
                $p = $prevMeaningful($i);
                if ($p !== null && is_array($tokens[$p]) && in_array($tokens[$p][0], [T_DOUBLE_COLON, T_NEW], true)) {
                    continue; // ::class ou classe anônima
                }
                $j = $nextMeaningful($i);
                if ($j === null || !is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING) {
                    continue;
                }
                $kind = str_replace('t_', '', strtolower(token_name($t[0])));
                $name = $tokens[$j][1];
            }
            $decls[] = ['kind' => $kind, 'name' => $name, 'line' => $t[2], 'depth' => $depth];
            $i = $declEnd($i, $kind);
        } elseif ($t === '{') {
            $depth++;
        } elseif ($t === '}') {
            $depth--;
        }
    }
    return $decls;
}

echo "== Painel Master — testes estruturais do Core ==\n";
echo 'PHP ' . PHP_VERSION . ' (' . PHP_BINARY . ")\n\n";

// 1) Lint -------------------------------------------------------------------
echo "[1] Lint de todos os PHP do Core\n";
$allPhp = phpFiles($root);
$lintBad = [];
foreach ($allPhp as $file) {
    $out = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        $lintBad[] = str_replace($root . '/', '', $file) . ': ' . implode(' ', $out);
    }
}
check($lintBad === [], count($allPhp) . ' arquivos PHP sem erro de sintaxe', $failures);
foreach ($lintBad as $bad) {
    echo "       $bad\n";
}

// 2) Declarações top-level / duplicidades ------------------------------------
echo "\n[2] Declarações top-level de lib.php + lib/*.php (análise estática)\n";
$libFiles = array_merge(
    [$root . '/lib.php'],
    glob($root . '/lib/*.php') ?: []
);
sort($libFiles);
$seen = []; // "kind:nome-minusculo" => "arquivo:linha"
$duplicates = [];
$declaredConsts = [];
$perFile = [];
foreach ($libFiles as $file) {
    $rel = str_replace($root . '/', '', $file);
    $decls = topLevelDecls($file);
    $counts = ['function' => 0, 'class' => 0, 'const' => 0];
    foreach ($decls as $d) {
        if (isset($counts[$d['kind']])) {
            $counts[$d['kind']]++;
        }
        // Polyfills condicionais (depth 1) podem coexistir com a função
        // nativa, mas não com outra declaração nossa do mesmo nome.
        $key = $d['kind'] . ':' . strtolower($d['name']);
        if (isset($seen[$key])) {
            $duplicates[] = $d['kind'] . ' ' . $d['name'] . ' em ' . $rel . ':' . $d['line']
                . ' (já em ' . $seen[$key] . ')';
        } else {
            $seen[$key] = $rel . ':' . $d['line'];
        }
        if ($d['kind'] === 'const') {
            $declaredConsts[] = $d['name'];
        }
    }
    $perFile[$rel] = [
        'lines' => substr_count((string)file_get_contents($file), "\n"),
        'functions' => $counts['function'],
        'classes' => $counts['class'],
        'consts' => $counts['const'],
    ];
}
check($duplicates === [], 'nenhuma função/classe/constante duplicada', $failures);
foreach ($duplicates as $dup) {
    echo "       $dup\n";
}

// 3) Snapshot da superfície pública ------------------------------------------
echo "\n[3] Snapshot (lib.php carrega isolado; funções/classes/constantes)\n";
$snapshotFile = __DIR__ . '/snapshot-lib.json';
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/snapshot.php')
    . ' ' . escapeshellarg((string)json_encode($declaredConsts)) . ' 2>&1';
$snapshotOut = shell_exec($cmd);
$snapshot = is_string($snapshotOut) ? json_decode($snapshotOut, true) : null;
check(is_array($snapshot), 'lib.php carregou sem erro fatal/duplicação', $failures);
if (!is_array($snapshot)) {
    echo '       saída: ' . substr((string)$snapshotOut, 0, 500) . "\n";
} else {
    echo '       ' . count($snapshot['functions']) . ' funções, '
        . count($snapshot['classes']) . ' classes, '
        . count($snapshot['constants']) . " constantes\n";
    if ($updateSnapshot) {
        file_put_contents($snapshotFile, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        echo "       snapshot regravado em tests/snapshot-lib.json\n";
    } elseif (is_file($snapshotFile)) {
        $expected = json_decode((string)file_get_contents($snapshotFile), true);
        $same = $expected === $snapshot;
        check($same, 'snapshot idêntico ao gravado (superfície pública inalterada)', $failures);
        if (!$same && is_array($expected)) {
            foreach (['functions', 'classes', 'constants'] as $section) {
                $exp = $expected[$section] ?? [];
                $got = $snapshot[$section] ?? [];
                foreach (array_diff_key($exp, $got) as $name => $_) {
                    echo "       removido em $section: $name\n";
                }
                foreach (array_diff_key($got, $exp) as $name => $_) {
                    echo "       adicionado em $section: $name\n";
                }
                foreach (array_intersect_key($exp, $got) as $name => $value) {
                    if ($value !== $got[$name]) {
                        echo "       alterado em $section: $name\n";
                    }
                }
            }
        }
    } else {
        check(false, 'tests/snapshot-lib.json existe (rode --update-snapshot)', $failures);
    }
}

// 4) Versão única -------------------------------------------------------------
echo "\n[4] Versão única (divergência = falha)\n";
$versionTxt = trim((string)@file_get_contents($root . '/version.txt'));
$constVersion = is_array($snapshot) ? (string)($snapshot['constants']['PAINEL_MASTER_VERSION'] ?? '') : '';
check($versionTxt !== '' && $versionTxt === $constVersion,
    "version.txt ($versionTxt) == PAINEL_MASTER_VERSION ($constVersion)", $failures);
$headerVersion = static function (string $file): ?string {
    $head = substr((string)@file_get_contents($file), 0, 2000);
    return preg_match('/PAINEL Master v(\d+\.\d+\.\d+)/', $head, $m) ? $m[1] : null;
};
foreach (['lib.php', 'index.php'] as $main) {
    $hv = $headerVersion($root . '/' . $main);
    check($hv === $versionTxt, "cabeçalho de $main (v$hv) == version.txt ($versionTxt)", $failures);
}
// api/v1.php: apiVersion e X-API-Version são a versão do produto,
// sempre via constante — número hardcoded aqui é divergência.
$apiV1 = (string)@file_get_contents($root . '/api/v1.php');
check(str_contains($apiV1, "'apiVersion' => PAINEL_MASTER_VERSION")
    && str_contains($apiV1, "header('X-API-Version: ' . PAINEL_MASTER_VERSION)")
    && !preg_match("/(?:apiVersion' =>|X-API-Version:)\s*'?[0-9]+\.[0-9]+\.[0-9]+/", $apiV1),
    'api/v1.php: apiVersion/X-API-Version = PAINEL_MASTER_VERSION (sem hardcoded)', $failures);
// site.php exibe a constante; nenhum arquivo de entrada exibe versão velha.
$site = (string)@file_get_contents($root . '/site.php');
check(str_contains($site, 'PAINEL_MASTER_VERSION')
    && !preg_match('/PAINEL Master v[0-9]+\.[0-9]+\.[0-9]+/', $site),
    'site.php exibe PAINEL_MASTER_VERSION (sem hardcoded)', $failures);
foreach (array_merge(glob($root . '/api/*.php') ?: [], [$root . '/site.php']) as $file) {
    $rel = str_replace($root . '/', '', $file);
    $head = substr((string)@file_get_contents($file), 0, 2000);
    if (preg_match_all('/PAINEL Master v(\d+\.\d+\.\d+)/', $head, $mm)) {
        foreach (array_unique($mm[1]) as $found) {
            check($found === $versionTxt, "cabeçalho de $rel (v$found) == version.txt ($versionTxt)", $failures);
        }
    }
}
// .htaccess e sw.js estático: sem versão hardcoded (fonte única é
// version.txt; o SW servido pelo PHP carimba o cache com a versão).
$htaccess = (string)@file_get_contents($root . '/.htaccess');
check(!preg_match('/PAINEL Master v[0-9]+\.[0-9]+\.[0-9]+/', $htaccess),
    '.htaccess sem versão hardcoded', $failures);
$sw = (string)@file_get_contents($root . '/sw.js');
check(!preg_match("/pm-pwa-v[0-9]/", $sw) && !str_contains($sw, $versionTxt),
    'sw.js estático sem versão hardcoded no nome do cache', $failures);
// Exemplo de nome de ZIP no index.php não pode envelhecer.
$indexSrc = (string)@file_get_contents($root . '/index.php');
check(!preg_match('/painel-master-v[0-9]+\.[0-9]+\.[0-9]+-ftp\.zip/', $indexSrc),
    'index.php: exemplo de ZIP sem versão hardcoded', $failures);
// Fallback de modulo_versao sem número inventado (vazio quando não sabe).
$invented = [];
foreach (glob($root . '/lib/*.php') ?: [] as $file) {
    if (preg_match_all("/'modulo_versao'[^]]*?\?\?\s*'[0-9]+\.[0-9]+\.[0-9]+'/", (string)file_get_contents($file), $mm)) {
        $invented[] = basename($file);
    }
}
check($invented === [], 'nenhum fallback modulo_versao com número inventado em lib/*.php'
    . ($invented !== [] ? ' (' . implode(', ', $invented) . ')' : ''), $failures);
// Piso de PHP documentado (1.0.1: 8.2, provado rodando). Baixar/subir
// exige atualizar esta checagem + README/docs na mesma geração.
$minPhp = is_array($snapshot) ? (string)($snapshot['constants']['PAINEL_MIN_PHP_VERSION'] ?? '') : '';
check($minPhp === '8.2.0', "PAINEL_MIN_PHP_VERSION é o piso documentado 8.2.0 (atual: $minPhp)", $failures);
check(version_compare(PHP_VERSION, $minPhp, '>='),
    'PHP em uso (' . PHP_VERSION . ") atende o piso $minPhp", $failures);

// Módulos ao lado (só no ambiente de desenvolvimento; no ZIP instalado
// os repositórios não existem e esta parte é pulada, sem falhar).
$modulesBase = dirname($root) . '/painel-master-todos-modulos-v2.0.1/repositorios-github';
$ourModules = ['mapos-bancada', 'mapos-compras', 'mapos-entregas', 'mapos-equipamentos',
    'mapos-etiquetas', 'mapos-faturamento', 'mapos-importar-exportar',
    'mapos-inventario-auditoria', 'mapos-pagar-depois', 'mapos-pdv',
    'mapos-pedidos-trocas', 'mapos-relatorios', 'mapos-topbar-relogio',
    'mapos-tv-corporativa', 'mapos-tutorial', 'painel-ddns', 'mapos-site'];
$moduleRoots = [];
foreach ($ourModules as $slug) {
    if (is_dir($modulesBase . '/' . $slug)) {
        $moduleRoots[$slug] = $modulesBase . '/' . $slug;
    }
}
$privateRoot = dirname($root) . '/modulo-privado/mapos-uso-painel-privado';
if (is_dir($privateRoot)) {
    $moduleRoots['mapos-uso-painel-privado'] = $privateRoot;
}
if ($moduleRoots === []) {
    echo "       (repositórios dos módulos não estão ao lado — checagem de módulos pulada)\n";
} else {
    foreach ($moduleRoots as $slug => $moduleRoot) {
        $manifest = json_decode((string)@file_get_contents($moduleRoot . '/mapos-module.json'), true);
        $manifestVersion = is_array($manifest) ? (string)($manifest['version'] ?? '') : '';
        $manifestMinPhp = is_array($manifest) ? (string)($manifest['minPhpVersion'] ?? '') : '';
        check($manifestVersion !== '' && $manifestMinPhp === $minPhp,
            "$slug v$manifestVersion: minPhpVersion ($manifestMinPhp) == piso do Core ($minPhp)", $failures);
        // Literais modulo_versao dentro do módulo == versão do manifesto.
        $stale = [];
        $it = is_dir($moduleRoot . '/files')
            ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $moduleRoot . '/files', FilesystemIterator::SKIP_DOTS))
            : [];
        foreach ($it as $file) {
            if (!$file->isFile() || !in_array(strtolower($file->getExtension()), ['php', 'js'], true)) {
                continue;
            }
            $src = (string)file_get_contents($file->getPathname());
            if (preg_match_all("/'modulo_versao'\s*=>\s*'([0-9]+\.[0-9]+\.[0-9]+)'/", $src, $mm)) {
                foreach ($mm[1] as $found) {
                    if ($found !== $manifestVersion) {
                        $stale[] = $file->getFilename() . " ($found)";
                    }
                }
            }
        }
        check($stale === [], "$slug: literais modulo_versao == manifesto v$manifestVersion"
            . ($stale !== [] ? ' (velhos: ' . implode(', ', array_unique($stale)) . ')' : ''), $failures);
    }
    // Numeração única dos módulos (1.0.1): todos os distribuídos na
    // MESMA versão; módulo que mudar sobe junto com os demais. O
    // privado fica fora. Diverge = falha.
    $versoesModulos = [];
    foreach ($ourModules as $slug) {
        if (!isset($moduleRoots[$slug])) continue;
        $man = json_decode((string)@file_get_contents($moduleRoots[$slug] . '/mapos-module.json'), true);
        $versoesModulos[$slug] = is_array($man) ? (string)($man['version'] ?? '') : '';
    }
    $unicas = array_values(array_unique(array_filter($versoesModulos)));
    check(count($unicas) === 1 && count($versoesModulos) === count($ourModules),
        'todos os módulos distribuídos na mesma versão (' . implode(', ',
            array_map(static fn($k, $v) => "$k v$v", array_keys($versoesModulos), $versoesModulos)) . ')',
        $failures);

    // Menu da base sempre por cima (1.0.1): barra de ação sticky/fixed
    // e lista de sugestões de módulo abaixo do menu (z-50) e do topo
    // (z-30) — z-index até 20. Modal próprio pode ficar acima.
    $barrasAcima = [];
    foreach ($ourModules as $slug) {
        if (!isset($moduleRoots[$slug])) continue;
        foreach (glob($moduleRoots[$slug] . '/files/assets/css/*.css') ?: [] as $cssFile) {
            $css = (string)file_get_contents($cssFile);
            if (preg_match_all('/([^{}]+)\{([^{}]*z-index\s*:\s*(\d+)[^{}]*)\}/', $css, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $rule) {
                    $sel = trim($rule[1]);
                    if ((int)$rule[3] >= 30
                        && preg_match('/barra|salvar-fixo|admin-nav|-abas|combo-lista|resultados/', $sel)
                        && !preg_match('/modal|overlay|fundo|data-pagina=.caixa./', $sel)) {
                        $barrasAcima[] = "$slug $sel (z={$rule[3]})";
                    }
                }
            }
        }
    }
    check($barrasAcima === [], 'barra de ação/lista de módulo abaixo do menu da base (z<30)'
        . ($barrasAcima !== [] ? ' (acima: ' . implode('; ', $barrasAcima) . ')' : ''), $failures);
    // TV: constante única do JS == manifesto; instruções sem versão velha.
    if (isset($moduleRoots['mapos-tv-corporativa'])) {
        $tvManifest = json_decode((string)file_get_contents(
            $moduleRoots['mapos-tv-corporativa'] . '/mapos-module.json'), true);
        $tvJs = (string)file_get_contents(
            $moduleRoots['mapos-tv-corporativa'] . '/files/assets/js/pm_tv_corporativa.js');
        $tvOk = preg_match("/var versaoLayoutTv = 'tv-([0-9]+\.[0-9]+\.[0-9]+)'/", $tvJs, $mm)
            && $mm[1] === (string)($tvManifest['version'] ?? '')
            && !preg_match('/importe a TV[^;]*?v[0-9]+\.[0-9]+\.[0-9]+/', $tvJs);
        check($tvOk, 'TV: versaoLayoutTv == manifesto v' . ($tvManifest['version'] ?? '?')
            . ' e instruções derivam da constante', $failures);
    }
    // Relógio: MODULE_VERSION do connector == manifesto.
    if (isset($moduleRoots['mapos-topbar-relogio'])) {
        $clockManifest = json_decode((string)file_get_contents(
            $moduleRoots['mapos-topbar-relogio'] . '/mapos-module.json'), true);
        $connector = (string)@file_get_contents(
            $moduleRoots['mapos-topbar-relogio'] . '/src/connector.ts');
        $clockOk = preg_match("/MODULE_VERSION = '([0-9]+\.[0-9]+\.[0-9]+)'/", $connector, $mm)
            && $mm[1] === (string)($clockManifest['version'] ?? '');
        check($clockOk, 'Relógio: MODULE_VERSION (connector.ts) == manifesto v'
            . ($clockManifest['version'] ?? '?'), $failures);
    }
}

// 5) lib/*.php carregados pelo lib.php ---------------------------------------
echo "\n[5] Arquivos de domínio lib/*.php\n";
// lib/index.php é só a guarda de acesso direto (403), não um domínio.
$domainFiles = array_values(array_filter(
    glob($root . '/lib/*.php') ?: [],
    static fn(string $f): bool => basename($f) !== 'index.php'
));
if ($domainFiles === []) {
    echo "       (nenhum lib/*.php ainda — lib.php monolítico)\n";
} else {
    $libSource = (string)file_get_contents($root . '/lib.php');
    preg_match_all("#require_once\\s+__DIR__\\s*\\.\\s*'/lib/([a-z0-9-]+\\.php)'#", $libSource, $mm);
    $required = $mm[1];
    $onDisk = array_map('basename', $domainFiles);
    sort($onDisk);
    $requiredSorted = $required;
    sort($requiredSorted);
    check($requiredSorted === $onDisk,
        'cada lib/*.php é requerido exatamente uma vez pelo lib.php ('
        . count($onDisk) . ' arquivos)', $failures);
    foreach (array_diff($onDisk, $required) as $missing) {
        echo "       lib/$missing existe mas não é requerido\n";
    }
    foreach (array_diff($required, $onDisk) as $missing) {
        echo "       lib.php requer lib/$missing, que não existe\n";
    }
    if (count($required) !== count(array_unique($required))) {
        check(false, 'nenhum require duplicado no lib.php', $failures);
    }
}

// 6) Contagem por arquivo ------------------------------------------------------
echo "\n[6] Linhas/funções por arquivo\n";
$totalLines = 0;
$totalFuncs = 0;
foreach ($perFile as $rel => $info) {
    printf("       %-34s %6d linhas  %4d funções  %d classes  %d consts\n",
        $rel, $info['lines'], $info['functions'], $info['classes'], $info['consts']);
    $totalLines += $info['lines'];
    $totalFuncs += $info['functions'];
}
printf("       %-34s %6d linhas  %4d funções\n", 'TOTAL lib.php + lib/', $totalLines, $totalFuncs);
$indexLines = substr_count((string)file_get_contents($root . '/index.php'), "\n");
echo "       index.php: $indexLines linhas\n";

// 7) Smoke HTTP opcional -------------------------------------------------------
$url = getenv('PAINEL_TEST_URL') ?: '';
if ($url !== '') {
    echo "\n[7] Smoke HTTP ($url)\n";
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $header, $m)) {
            $status = (int)$m[1];
        }
    }
    check($status === 200 && $body !== false, "GET $url respondeu HTTP $status", $failures);
}

// 8) Backend do Site (funcional, SQLite temporário) -------------------------
echo "\n[8] Backend do Site (tests/site-backend.php)\n";
$siteOut = [];
$siteCode = 1;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/site-backend.php')
    . ' 2>&1', $siteOut, $siteCode);
foreach ($siteOut as $line) echo $line . "\n";
check($siteCode === 0, 'backend do Site (estado/configurar/itens/área do cliente/'
    . 'campanhas/orçamento/relatórios/render)', $failures);

// 9) Essenciais do Core (funcional, SQLite temporário) ----------------------
echo "\n[9] Essenciais do Core (tests/core-essenciais.php)\n";
$coreOut = [];
$coreCode = 1;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/core-essenciais.php')
    . ' 2>&1', $coreOut, $coreCode);
foreach ($coreOut as $line) echo $line . "\n";
check($coreCode === 0, 'essenciais do Core (backup/restaurar/retenção, recuperar senha, '
    . '2FA, sessões, alertas, documentação, auditoria)', $failures);

// 11) Rastreamento em tempo real do entregador (helpers + config) ---------
echo "\n[11] Rastreamento do entregador (tests/entregas-rastreio.php)\n";
$rastreioOut = [];
$rastreioCode = 1;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/entregas-rastreio.php')
    . ' 2>&1', $rastreioOut, $rastreioCode);
foreach ($rastreioOut as $line) echo $line . "\n";
check($rastreioCode === 0, 'rastreio entregador (config/sinal/throttle/downsample/'
    . 'andamento/rotas)', $failures);

// 10) Âncoras dos tours + permissões dos manifestos -------------------------
// Só com os repositórios ao lado (desenvolvimento). Tour novo sem
// âncora na tela, ou permissão nova fora do manifesto (matriz central
// lista o que o manifesto declara), é falha — não passo pulado calado.
echo "\n[10] Âncoras do Tutorial + permissões dos manifestos\n";
if ($moduleRoots === []) {
    echo "       (repositórios dos módulos não estão ao lado — pulado)\n";
} else {
    $tutorialSrc = (string)file_get_contents($root . '/lib/tutorial.php');
    preg_match_all("/'id' => '([a-z0-9-]+)'.*?passos' => \[(.*?)\],\s+\]/s",
        $tutorialSrc, $tourMatches, PREG_SET_ORDER);
    $ancoras = [];
    $raizes = [];
    $scanFiles = array_merge(
        [$root . '/index.php', $root . '/lib/configuracoes.php'],
        ...array_map(static function (string $moduleRoot): array {
            $out = [];
            if (!is_dir($moduleRoot . '/files')) return $out;
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $moduleRoot . '/files', FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && in_array(strtolower($file->getExtension()), ['php', 'js'], true)) {
                    $out[] = $file->getPathname();
                }
            }
            return $out;
        }, array_values($moduleRoots))
    );
    foreach ($scanFiles as $scanFile) {
        $src = (string)@file_get_contents($scanFile);
        if (preg_match_all('/data-pm-tour\s*=\s*["\']([a-z0-9-]+)["\']/', $src, $mm)) {
            foreach ($mm[1] as $ancora) $ancoras[$ancora] = true;
        }
        if (preg_match_all("/setAttribute\('data-pm-tour',\s*'([a-z0-9-]+)'\)/", $src, $mm)) {
            foreach ($mm[1] as $ancora) $ancoras[$ancora] = true;
        }
        if (preg_match_all('/data-pm-tutorial-tela="([^"<]+)"/', $src, $mm)) {
            foreach ($mm[1] as $raiz) $raizes[$raiz] = true;
        }
        // Importar/Exportar: raiz muda com a página (exportar/importar).
        if (str_contains($src, "'importar-pacote' : 'importar-exportar'")) {
            $raizes['importar-pacote'] = true;
            $raizes['importar-exportar'] = true;
        }
    }
    // painel-menu/relogio não têm raiz de propósito: disputariam a
    // oferta da tela (Módulos/configurações); abrem por ?pm_tutorial=.
    $semRaizOk = ['painel-menu' => true, 'relogio' => true];
    foreach ($tourMatches as $tourMatch) {
        preg_match_all("/\\\$p\('([a-z0-9-]+)'/", $tourMatch[2], $passoMatches);
        $faltam = array_values(array_filter($passoMatches[1],
            static fn(string $a): bool => !isset($ancoras[$a])));
        check($faltam === [], 'tour ' . $tourMatch[1] . ': âncoras existem nas telas'
            . ($faltam !== [] ? ' (faltam: ' . implode(', ', $faltam) . ')' : ''), $failures);
        check(isset($raizes[$tourMatch[1]]) || isset($semRaizOk[$tourMatch[1]]),
            'tour ' . $tourMatch[1] . ': raiz data-pm-tutorial-tela na tela', $failures);
    }
    // Permissões: código válido, seedFrom dentro do próprio manifesto
    // e minPanelVersion da geração (Relógio sem backend novo fica).
    foreach ($ourModules as $slug) {
        if (!isset($moduleRoots[$slug])) continue;
        $manifest = json_decode((string)@file_get_contents(
            $moduleRoots[$slug] . '/mapos-module.json'), true);
        $perms = is_array($manifest['permissions'] ?? null) ? $manifest['permissions'] : [];
        if ($perms === [] || !isset($perms[0]['code'])) continue; // DDNS: panelRole
        $codes = array_column($perms, 'code');
        $problemas = [];
        foreach ($perms as $perm) {
            if (!preg_match('/^pm[A-Z][A-Za-z0-9]{1,60}$/', (string)($perm['code'] ?? ''))) {
                $problemas[] = 'código inválido ' . ($perm['code'] ?? '?');
            }
            $seed = (string)($perm['seedFrom'] ?? '');
            if ($seed !== '' && !in_array($seed, $codes, true)) {
                $problemas[] = $perm['code'] . ' seedFrom fora do manifesto (' . $seed . ')';
            }
        }
        // Piso REAL do backend do módulo: nunca acima do Core atual
        // (módulo sem mudança não sobe o piso só porque o Core subiu).
        $minPanel = (string)($manifest['minPanelVersion'] ?? '');
        if ($minPanel === '' || version_compare($minPanel, $versionTxt, '>')) {
            $problemas[] = "minPanelVersion $minPanel acima do Core $versionTxt";
        }
        if ($slug === 'mapos-topbar-relogio' && $minPanel !== '1.0.1') {
            $problemas[] = "minPanelVersion $minPanel != 1.0.1";
        }
        check($problemas === [], "$slug: permissões do manifesto (" . count($codes)
            . ' códigos, matriz central lista todos) + minPanelVersion ' . $minPanel
            . ($problemas !== [] ? ' (' . implode('; ', $problemas) . ')' : ''), $failures);
    }
    // Rota ajax_* de controller sem entrada no snippet do
    // permissions_map = base nega e a tela volta p/ início
    // (falha de integração dos essenciais). Públicos fora do mapa:
    // app do entregador, exibição da TV e caixa do PDV.
    $publicos = ['Entregador_app.php' => true, 'Tv_exibir.php' => true,
        'Pdv_caixa.php' => true, 'Entregador.php' => true, 'Tv.php' => true];
    foreach ($ourModules as $slug) {
        if (!isset($moduleRoots[$slug])) continue;
        $manifestRaw = (string)@file_get_contents($moduleRoots[$slug] . '/mapos-module.json');
        $semSnippet = [];
        foreach (glob($moduleRoots[$slug] . '/files/application/controllers/*.php') ?: [] as $ctrl) {
            if (isset($publicos[basename($ctrl)])) continue;
            preg_match_all('/public function (ajax_\w+)\(/',
                (string)file_get_contents($ctrl), $mm);
            foreach ($mm[1] as $metodo) {
                if (!str_contains($manifestRaw, "'" . $metodo . "' =>")) {
                    $semSnippet[] = basename($ctrl) . '::' . $metodo;
                }
            }
        }
        check($semSnippet === [], "$slug: rotas ajax_* no snippet de permissões"
            . ($semSnippet !== [] ? ' (faltam: ' . implode(', ', $semSnippet) . ')' : ''), $failures);
    }
}

echo "\n";
if ($failures !== []) {
    echo 'RESULTADO: ' . count($failures) . " falha(s)\n";
    exit(1);
}
echo "RESULTADO: tudo OK\n";
