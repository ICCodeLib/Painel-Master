<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: modulos-seguranca
 * Análise de segurança de pacotes de módulos (riscos, HTML do relatório).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Segurança de módulo: análise estática do pacote na importação.
 *
 * Lê o ZIP sem executar nada do pacote (só texto/tokenização) e detecta
 * capacidade de extrair informações fora da API do Painel: banco direto,
 * arquivos, config/.env/credenciais, rede externa, funções perigosas e
 * superglobais sensíveis. Achados classificados por categoria
 * (clientes/vendas/os/arquivos/rede/banco/credenciais/codigo/sessao) e
 * risco (baixo/medio/alto/critico), com arquivo/linha.
 *
 * A impressão (fingerprint) e os achados de cada versão ficam no
 * catálogo (ext_module_security_analyses). Na atualização, só gera
 * aviso se abrir brecha NOVA (capacidade >= medio que a versão
 * anterior não tinha); mudança só visual não informa nada.
 *
 * Limite honesto: análise estática NÃO é garantia absoluta — código
 * ofuscado (nomes montados em tempo de execução, blobs codificados,
 * chamadas indiretas) pode escapar. É um aviso para decisão humana,
 * não um bloqueio automático. Contrato: docs/SEGURANCA-MODULOS.md.
 * ===================================================================== */

function ensureModuleSecuritySchema(LocalDbAdapter $db): void {
    // Uma vez por requisição (1.8.5m): era DDL a cada módulo da tela.
    static $done = [];
    $doneKey = spl_object_id($db);
    if (!empty($done[$doneKey])) return;
    $done[$doneKey] = true;
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_module_security_analyses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL,
            version TEXT NOT NULL,
            fingerprint TEXT NOT NULL DEFAULT '',
            risk_level TEXT NOT NULL DEFAULT 'limpo',
            findings_json TEXT NOT NULL DEFAULT '[]',
            summary_json TEXT NOT NULL DEFAULT '{}',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(slug, version)
        )",
        "CREATE INDEX IF NOT EXISTS idx_modsec_slug ON ext_module_security_analyses(slug, version)",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_module_security_analyses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(120) NOT NULL,
            version VARCHAR(40) NOT NULL,
            fingerprint VARCHAR(64) NOT NULL DEFAULT '',
            risk_level VARCHAR(20) NOT NULL DEFAULT 'limpo',
            findings_json MEDIUMTEXT NULL,
            summary_json MEDIUMTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_modsec_slug_version (slug, version)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

function moduleSecurityRiskRank(string $risk): int {
    return ['limpo' => 0, 'baixo' => 1, 'medio' => 2, 'alto' => 3, 'critico' => 4][$risk] ?? 0;
}
function moduleSecurityRiskLabel(string $risk): string {
    return ['limpo' => 'Limpo', 'baixo' => 'Baixo', 'medio' => 'Médio', 'alto' => 'Alto', 'critico' => 'Crítico'][$risk] ?? $risk;
}
/**
 * Confirmação de risco na instalação (1.7.1m, regra do Edgar):
 * padrão é NÃO perguntar — instala direto e só registra no
 * console/auditoria. Só pergunta se o admin ligar em
 * Administração → Segurança na instalação de módulos:
 *  - 'nunca'  (padrão) nunca pergunta;
 *  - 'leva'   uma confirmação só cobre todos os itens da leva;
 *  - 'sempre' confirmação por módulo.
 */
function moduleSecurityAckMode(LocalDbAdapter $db): string {
    try {
        $mode = getSetting($db, 'security_ack_mode', 'nunca');
    } catch (Throwable $e) {
        return 'nunca';
    }
    return in_array($mode, ['nunca', 'leva', 'sempre'], true) ? $mode : 'nunca';
}
function moduleSecurityAckModeLabel(string $mode): string {
    return [
        'nunca' => 'Não perguntar (instala direto, só registra)',
        'leva' => 'Confirmar uma vez para todos os itens da leva',
        'sempre' => 'Perguntar em cada módulo',
    ][$mode] ?? $mode;
}
/** Precisa mostrar checkbox? Só com risco alto+ e modo ligado. */
function moduleSecurityAckNeeded(LocalDbAdapter $db, array $sec): bool {
    return !empty($sec['requiresAck']) && moduleSecurityAckMode($db) !== 'nunca';
}
/** Registra na auditoria quem confirmou (ou que não perguntou) e o modo. */
function moduleSecurityRecordAck(LocalDbAdapter $db, array $user, string $mode, array $items, string $context): void {
    if (!$items) return;
    $names = array_map(static fn($i) => (string)($i['name'] ?? $i['slug'] ?? '?')
        . ' v' . (string)($i['version'] ?? '?')
        . ' (' . moduleSecurityRiskLabel((string)($i['risk'] ?? 'alto')) . ')', $items);
    $msg = $mode === 'nunca'
        ? 'Risco alto aceito sem pergunta (configuração: não perguntar) em ' . $context . ': ' . implode(', ', $names) . '.'
        : 'Risco alto confirmado por ' . (string)($user['name'] ?? 'admin')
            . ' (configuração: ' . moduleSecurityAckModeLabel($mode) . ') em ' . $context . ': ' . implode(', ', $names) . '.';
    try {
        recordAudit($db, 'WARN', 'seguranca', 'module.security_ack', $msg, $user,
            ['mode' => $mode, 'context' => $context, 'items' => $items]);
    } catch (Throwable $e) {
        // Auditoria não pode travar a instalação.
    }
}
/**
 * Aviso resumido da leva: quantos módulos, maior nível, detalhe
 * expansível. Sem repetir bloco vermelho por módulo.
 * $items: [['name'=>,'version'=>,'risk'=>,'summary'=>,'findings'=>[]], ...]
 */
function renderModuleSecurityBatchHtml(array $items, string $mode): string {
    if (!$items) return '';
    $maxRisk = 'alto';
    foreach ($items as $i) {
        if (moduleSecurityRiskRank((string)($i['risk'] ?? 'alto')) > moduleSecurityRiskRank($maxRisk)) {
            $maxRisk = (string)$i['risk'];
        }
    }
    $cls = $maxRisk === 'critico' || $maxRisk === 'alto' ? 'text-bg-danger' : 'text-bg-warning';
    $html = '<div class="mt-2 small border rounded p-2 bg-body-tertiary" data-pm-security-batch>'
        . '<span class="badge ' . $cls . '">Segurança: ' . h(moduleSecurityRiskLabel($maxRisk)) . '</span> '
        . count($items) . ' módulo(s) com acesso fora da API do Painel nesta leva.'
        . ($mode === 'nunca' ? ' Pela configuração atual, instala direto e fica registrado na auditoria.' : '')
        . '<details class="mt-1"><summary class="pm-cursor-pointer">Ver detalhe por módulo</summary><ul class="mb-1 mt-1 ps-3">';
    foreach ($items as $i) {
        $html .= '<li><strong>' . h((string)$i['name']) . '</strong> v' . h((string)$i['version'])
            . ' — ' . h(moduleSecurityRiskLabel((string)($i['risk'] ?? 'alto')))
            . (!empty($i['summary']) ? ': ' . h((string)$i['summary']) : '') . '</li>';
    }
    return $html . '</ul></details>'
        . '<div class="text-secondary pm-fs-11">Análise estática; sem garantia absoluta.</div></div>';
}

function moduleSecurityCategoryLabel(string $cat): string {
    return [
        'clientes' => 'Clientes', 'vendas' => 'Vendas', 'os' => 'OS',
        'arquivos' => 'Arquivos', 'rede' => 'Rede externa', 'banco' => 'Banco de dados',
        'credenciais' => 'Credenciais/config', 'codigo' => 'Código perigoso', 'sessao' => 'Sessão/cookies',
    ][$cat] ?? $cat;
}

/** Remove comentários PHP preservando linhas (strings ficam: SQL/URL/.env). */
function moduleSecurityStripPhpComments(string $code): string {
    if (!function_exists('token_get_all')) return $code;
    try {
        $out = '';
        foreach (token_get_all($code) as $tok) {
            if (is_array($tok)) {
                if ($tok[0] === T_COMMENT || $tok[0] === T_DOC_COMMENT) {
                    $out .= preg_replace('/[^\n]/', ' ', $tok[1]);
                } else {
                    $out .= $tok[1];
                }
            } else {
                $out .= $tok;
            }
        }
        return $out;
    } catch (Throwable $e) {
        return $code;
    }
}

/**
 * Analisa um ZIP de módulo sem executar o código.
 * Retorna [risk, riskLabel, clean, usesPainelApi, fingerprint,
 *          findings[], categories{}, summary, filesScanned, truncated]
 */
function analyzeModulePackageSecurity(string $zipPath): array {
    $findings = [];
    $seen = []; // chave regra|categoria|arquivo|detalhe => índice (dedupe + count)
    $usesPainelApi = false;
    $filesScanned = 0;
    $truncated = false;
    $add = function (string $rule, string $cat, string $risk, string $label, string $file, int $line, string $detail = '') use (&$findings, &$seen): void {
        $key = $rule . '|' . $cat . '|' . $file . '|' . $detail;
        if (isset($seen[$key])) {
            $findings[$seen[$key]]['count']++;
            if (moduleSecurityRiskRank($risk) > moduleSecurityRiskRank($findings[$seen[$key]]['risk'])) {
                $findings[$seen[$key]]['risk'] = $risk;
                $findings[$seen[$key]]['label'] = $label;
            }
            return;
        }
        if (count($findings) >= 300) return;
        $seen[$key] = count($findings);
        $findings[] = ['rule' => $rule, 'category' => $cat, 'risk' => $risk, 'label' => $label,
            'file' => $file, 'line' => $line, 'detail' => $detail, 'count' => 1];
    };
    $lineAt = static fn(string $content, int $offset): int => substr_count(substr($content, 0, max(0, $offset)), "\n") + 1;
    // Tabela nativa -> categoria de dado que ela expõe.
    $tableCat = static function (string $table): ?array {
        $t = strtolower(trim($table, "`\"' "));
        if (str_starts_with($t, 'app_')) return ['banco', 'medio', 'tabela própria (' . $t . ') acessada direto, fora do Painel'];
        $map = [
            'clientes' => ['clientes', 'alto'], 'vendas' => ['vendas', 'alto'],
            'os' => ['os', 'alto'], 'usuarios' => ['credenciais', 'alto'],
            'produtos' => ['banco', 'medio'], 'servicos' => ['banco', 'medio'],
            'lancamentos' => ['vendas', 'alto'], 'vendas_itens' => ['vendas', 'alto'],
            'produtos_os' => ['os', 'alto'], 'servicos_os' => ['os', 'alto'],
            'anexos' => ['arquivos', 'alto'], 'configuracoes' => ['credenciais', 'alto'],
        ];
        if (isset($map[$t])) return [$map[$t][0], $map[$t][1], 'tabela nativa ' . $t];
        return null;
    };

    $zip = new ZipArchive();
    if (!is_file($zipPath) || $zip->open($zipPath) !== true) {
        return ['risk' => 'limpo', 'riskLabel' => 'Limpo', 'clean' => true, 'usesPainelApi' => false,
            'fingerprint' => '', 'findings' => [], 'categories' => [], 'filesScanned' => 0, 'truncated' => false,
            'summary' => 'Pacote não pôde ser lido para análise de segurança.'];
    }
    $totalBytes = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        $lower = strtolower($name);
        if (str_ends_with($name, '/') || str_contains($lower, '__macosx/') || str_ends_with($lower, '.ds_store')) continue;
        $stat = $zip->statIndex($i);
        $size = (int)($stat['size'] ?? 0);
        $isManifest = ($lower === 'mapos-module.json' || str_ends_with($lower, '/mapos-module.json'));
        $isCode = (bool)preg_match('/\.(php|phtml|inc|js|sql)$/', $lower);
        if (!$isManifest && !$isCode) continue;
        if ($size > 1572864 || $totalBytes > 8388608) { $truncated = true; continue; }
        $raw = $zip->getFromIndex($i);
        if ($raw === false) continue;
        $totalBytes += strlen($raw);
        $filesScanned++;
        // Nome exibido: sem o prefixo files/ (caminho como vai para a base).
        $display = preg_replace('#^.*?files/#', '', $name);
        if ($display === $name && str_contains($name, '/')) $display = $name;

        if ($isManifest) {
            $man = json_decode(sanitizeJsonBomAndCommas($raw), true);
            if (is_array($man)) {
                foreach ((array)($man['codePatches'] ?? []) as $p) {
                    $tf = (string)($p['targetFile'] ?? '');
                    if ($tf !== '') $add('manifest_patch', 'arquivos', 'baixo',
                        'Patch declarado em arquivo da base (padrão do Painel, com backup)', 'mapos-module.json', 1, $tf);
                }
                foreach ((array)($man['dbMigrations'] ?? []) as $mig) {
                    $tn = (string)($mig['tableName'] ?? '');
                    if ($tn !== '' && !str_starts_with(strtolower($tn), 'app_')) {
                        $tc = $tableCat($tn);
                        $add('manifest_migration_native', $tc[0] ?? 'banco', 'alto',
                            'Migração declarada fora do prefixo app_ (' . ($tc[2] ?? $tn) . ')', 'mapos-module.json', 1, $tn);
                    }
                    $sql = (string)($mig['upSql'] ?? '');
                    if (preg_match_all('/\b(?:FROM|JOIN|INTO|UPDATE|TABLE)\s+`?([a-zA-Z_][a-zA-Z0-9_]*)`?/i', $sql, $mm)) {
                        foreach ($mm[1] as $tbl) {
                            $tc = $tableCat($tbl);
                            if ($tc && !str_starts_with(strtolower($tbl), 'app_')) {
                                $add('manifest_migration_sql', $tc[0], $tc[1],
                                    'SQL de migração toca ' . $tc[2], 'mapos-module.json', 1, strtolower($tbl));
                            }
                        }
                    }
                }
            }
            continue;
        }

        $isJs = str_ends_with($lower, '.js');
        $content = $isJs ? $raw : moduleSecurityStripPhpComments($raw);
        // Calibração (1.7.1m): caminho montado só com constante da base
        // + literal conhecido não é código perigoso — ex. helper único
        // do Painel (APPPATH . 'helpers/pm_painel_helper.php', padrão de
        // todos os módulos) e CSS/JS próprio da tela. Variável que
        // recebe caminho de fora (POST/GET/variável) continua sinalizada.
        $safePathVars = [];
        if (preg_match_all('/\$(\w+)\s*=\s*(?:APPPATH|FCPATH|BASEPATH|__DIR__)\s*\.\s*[\'"]((?:helpers\/pm_[a-z0-9_]+\.php|\.\.\/assets\/(?:css|js)\/[a-z0-9_.-]+\.(?:css|js)|cache\/pm_[a-z0-9_-]+_painel\.json))[\'"]/i', $content, $svm)) {
            foreach ($svm[1] as $varName) $safePathVars[$varName] = true;
        }
        $filePainel = (bool)preg_match('/api=modulos|painel_url|_painel\.json|X-Module-Key/i', $content);
        if ($filePainel) $usesPainelApi = true;

        // --- Rede externa com destino literal (host conhecido) ---
        if (preg_match_all('/\b(?:curl_init|curl_setopt|file_get_contents|fopen|readfile|get_headers|fetch|XMLHttpRequest|WebSocket)\b[^\n;]{0,160}?(https?:\/\/[a-zA-Z0-9.\-]+)/i', $content, $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[1] as [$url, $off]) {
                $host = strtolower((string)parse_url($url, PHP_URL_HOST));
                if ($host === '' || in_array($host, ['localhost', '127.0.0.1'], true)) continue;
                $add('network_literal', 'rede', 'alto', 'Chamada de rede para servidor externo (' . $host . ') — dados podem sair da base',
                    $display, $lineAt($content, $off), $host);
            }
        }
        if (preg_match_all('/CURLOPT_URL\s*,\s*[\'"](https?:\/\/[a-zA-Z0-9.\-]+)/i', $content, $mm, PREG_OFFSET_CAPTURE)) {
            foreach ($mm[1] as [$url, $off]) {
                $host = strtolower((string)parse_url($url, PHP_URL_HOST));
                if ($host !== '' && !in_array($host, ['localhost', '127.0.0.1'], true)) {
                    $add('network_literal', 'rede', 'alto', 'Chamada de rede para servidor externo (' . $host . ') — dados podem sair da base',
                        $display, $lineAt($content, $off), $host);
                }
            }
        }
        $hasLiteralNet = (bool)preg_match('/\b(?:curl_init|file_get_contents|fopen|fetch)\b[^\n;]{0,160}?https?:\/\//i', $content);
        // --- Rede genérica (destino em variável) ---
        $genericNet = [
            ['/\bcurl_(?:init|exec)\s*\(/', 'Chamada HTTP via cURL (destino em variável)'],
            ['/\bfsockopen\s*\(|\bstream_socket_client\s*\(|\bpfsockopen\s*\(/', 'Socket de rede direto'],
        ];
        foreach ($genericNet as [$re, $label]) {
            if (preg_match($re, $content, $m, PREG_OFFSET_CAPTURE)) {
                if ($hasLiteralNet && str_contains($re, 'curl')) {
                    // destino literal já sinalizado com host; não duplicar
                } elseif ($filePainel && str_contains($re, 'curl')) {
                    $add('network_painel', 'rede', 'baixo', 'Chamada HTTP à API do Painel (esperado: dados pelo Painel)',
                        $display, $lineAt($content, $m[0][1]));
                } else {
                    $add('network_generic', 'rede', str_contains($re, 'socket') || str_contains($re, 'fsockopen') ? 'alto' : 'medio',
                        $label . ' — pode enviar dados para fora', $display, $lineAt($content, $m[0][1]));
                }
            }
        }
        if ($isJs && preg_match('/\bfetch\s*\(\s*[\'"]https?:\/\//i', $content, $m, PREG_OFFSET_CAPTURE)) {
            // já coberto por network_literal; nada a mais
        }

        if (!$isJs) {
            // --- Banco direto ---
            $dbPatterns = [
                ['/\bnew\s+mysqli\b|\bmysqli_(?:connect|query|real_query)\s*\(|\bmysqli\b\s*\(/i', 'Conexão mysqli direta ao banco, fora da API do Painel'],
                ['/\bnew\s+PDO\b|\bPDO::/i', 'Conexão PDO direta ao banco, fora da API do Painel'],
                ['/\bmysql_(?:connect|query)\s*\(/i', 'Conexão MySQL legada direta ao banco'],
                ['/\$this->db\b|->load->database\s*\(|->db->(?:query|get|get_where|insert|update|delete|from|join|select)\s*\(/', 'Acesso ao banco da base via CodeIgniter ($this->db), fora da API do Painel'],
            ];
            foreach ($dbPatterns as [$re, $label]) {
                if (preg_match($re, $content, $m, PREG_OFFSET_CAPTURE)) {
                    $add('db_direct', 'banco', 'alto', $label, $display, $lineAt($content, $m[0][1]));
                }
            }
            // --- SQL tocando tabela nativa / própria ---
            if (preg_match_all('/\b(?:SELECT|INSERT|UPDATE|DELETE|REPLACE)\b.{0,300}?\b(?:FROM|JOIN|INTO|UPDATE)\s+`?([a-zA-Z_][a-zA-Z0-9_]*)`?/is', $content, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[1] as [$tbl, $off]) {
                    $tc = $tableCat($tbl);
                    if ($tc) $add('sql_table', $tc[0], $tc[1], 'SQL direto em ' . $tc[2], $display, $lineAt($content, $off), strtolower($tbl));
                }
            }
            if (preg_match_all('/->(?:from|join|insert|update|delete|get_where|get)\s*\(\s*[\'"]([a-zA-Z_][a-zA-Z0-9_]*)[\'"]/', $content, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[1] as [$tbl, $off]) {
                    $tc = $tableCat($tbl);
                    if ($tc) $add('sql_table', $tc[0], $tc[1], 'Query builder direto em ' . $tc[2], $display, $lineAt($content, $off), strtolower($tbl));
                }
            }
            // --- Credenciais / config ---
            $credPatterns = [
                ['/[\'"][^\'"]*\.env[\'"]/', 'alto', 'Leitura do arquivo .env (credenciais do banco/API da base)'],
                ['/database\.php/', 'alto', 'Acesso a application/config/database.php (credencial do banco)'],
                ['/\bDB_(?:PASSWORD|PASS|USERNAME|USER|HOSTNAME|DATABASE)\b/', 'alto', 'Uso de constante de credencial do banco (DB_*)'],
                ['/\$_ENV\b/', 'alto', 'Leitura de $_ENV (variáveis de ambiente/credenciais)'],
                ['/\bgetenv\s*\(\s*[\'"][A-Z0-9_]*(?:PASS|SECRET|TOKEN|KEY|DB_)/i', 'alto', 'Leitura de credencial via getenv()'],
                ['/\$_SERVER\s*\[\s*[\'"](?:HTTP_AUTHORIZATION|PHP_AUTH_\w+|HTTP_COOKIE)[\'"]/', 'alto', 'Leitura de cabeçalho de autenticação/cookie da requisição'],
                ['/[\'"][^\'"]*application\/config\/[^\'"]*[\'"]/', 'medio', 'Leitura de arquivo de configuração da base (application/config/)'],
            ];
            foreach ($credPatterns as [$re, $risk, $label]) {
                if (preg_match($re, $content, $m, PREG_OFFSET_CAPTURE)) {
                    $add('credentials', 'credenciais', $risk, $label, $display, $lineAt($content, $m[0][1]));
                }
            }
            // --- Arquivos ---
            if (preg_match_all('/\bfile_get_contents\s*\(\s*([^)]{0,120})\)/', $content, $mm, PREG_OFFSET_CAPTURE)) {
                foreach ($mm[1] as $idx => [$arg, $off]) {
                    $a = trim($arg);
                    if (str_contains($a, 'php://input')) continue;
                    if (preg_match('/^[\'"]https?:\/\//i', $a)) continue; // rede literal já sinalizada
                    if (preg_match('/\.env|database\.php/i', $a)) continue; // credenciais já sinalizada
                    if (preg_match('/^\$(\w+)$/', $a, $vm) && !empty($safePathVars[$vm[1]])) {
                        $add('file_read_own_asset', 'arquivos', 'baixo', 'Leitura do próprio arquivo da tela/helper do Painel (esperado)',
                            $display, $lineAt($content, $off));
                    } elseif ($filePainel) {
                        $add('file_read_painel_cfg', 'arquivos', 'baixo', 'Leitura da própria configuração do Painel (chave do módulo, esperado)',
                            $display, $lineAt($content, $off));
                    } else {
                        $add('file_read', 'arquivos', 'medio', 'Leitura de arquivo do servidor (file_get_contents) fora da API do Painel',
                            $display, $lineAt($content, $off));
                    }
                }
            }
            $filePatterns = [
                ['/\bfile_put_contents\s*\(|\bfwrite\s*\(|\bfputs\s*\(/', 'medio', 'Escrita de arquivo no servidor'],
                ['/\bunlink\s*\(|\brmdir\s*\(/', 'medio', 'Exclusão de arquivo/pasta do servidor'],
                ['/\brename\s*\(|\bcopy\s*\(|\bmkdir\s*\(/', 'baixo', 'Mover/copiar/criar arquivo ou pasta no servidor'],
                ['/\bmove_uploaded_file\s*\(/', 'medio', 'Recebimento de upload de arquivo'],
                ['/\bchmod\s*\(|\bchown\s*\(/', 'medio', 'Alteração de permissão/dono de arquivo'],
                ['/\bscandir\s*\(|\bglob\s*\(|\bopendir\s*\(/', 'medio', 'Listagem de arquivos do servidor (pode mapear a base)'],
                ['/\breadfile\s*\(\s*\$/', 'medio', 'Envio de arquivo do servidor na resposta (readfile)'],
            ];
            foreach ($filePatterns as [$re, $risk, $label]) {
                if (preg_match($re, $content, $m, PREG_OFFSET_CAPTURE)) {
                    $add('file_access', 'arquivos', $risk, $label, $display, $lineAt($content, $m[0][1]));
                }
            }
            // --- Funções perigosas ---
            $hasEval = (bool)preg_match('/\beval\s*\(/', $content, $mEval, PREG_OFFSET_CAPTURE);
            $hasDecode = (bool)preg_match('/\bbase64_decode\s*\(|\bgzinflate\s*\(|\bgzuncompress\s*\(|\bstr_rot13\s*\(/', $content);
            if ($hasEval) {
                $add('eval', 'codigo', 'critico',
                    $hasDecode ? 'eval() com decodificação no mesmo arquivo (base64/gzip/rot13) — código oculto executável'
                               : 'eval() — executa código montado em tempo de execução',
                    $display, $lineAt($content, $mEval[0][1]));
            }
            $dangerPatterns = [
                ['/\bcreate_function\s*\(/', 'critico', 'create_function() — código montado em tempo de execução'],
                ['/\b(?:shell_exec|passthru|proc_open|popen)\s*\(/', 'alto', 'Execução de comando do sistema operacional'],
                ['/(?<![\w$>:-])(?:exec|system)\s*\(/', 'alto', 'Execução de comando do sistema operacional (exec/system)'],
                ['/\bpreg_replace\s*\([^)]*\/[a-z]*e[a-z]*[\'"]/', 'alto', 'preg_replace com modificador /e (executa código)'],
                ['/\bassert\s*\(\s*[\'"]/', 'alto', 'assert() com string (executa código)'],

                ['/\bunserialize\s*\(/', 'medio', 'unserialize() de dados (risco de objeto malicioso)'],
                ['/\bcall_user_func(?:_array)?\s*\(\s*\$/', 'medio', 'call_user_func() com função definida em tempo de execução'],
                ['/\$\$[a-zA-Z_]/', 'medio', 'Variável variável ($$) — comportamento difícil de auditar'],
            ];
            foreach ($dangerPatterns as [$re, $risk, $label]) {
                if (preg_match($re, $content, $m, PREG_OFFSET_CAPTURE)) {
                    $add('dangerous', 'codigo', $risk, $label, $display, $lineAt($content, $m[0][1]));
                }
            }
            if (preg_match_all('/\b(?:include|require)(?:_once)?\s*\(?\s*\$(\w+)/', $content, $rim, PREG_OFFSET_CAPTURE)) {
                foreach ($rim[1] as [$varName, $off]) {
                    if (!empty($safePathVars[$varName])) {
                        $add('include_known_helper', 'codigo', 'baixo',
                            'Carrega o helper do Painel de caminho fixo conhecido (esperado)',
                            $display, $lineAt($content, $off));
                    } else {
                        $add('dangerous', 'codigo', 'alto',
                            'include/require dinâmico (arquivo definido em tempo de execução)',
                            $display, $lineAt($content, $off));
                    }
                }
            }
            if (preg_match('/[\'"][A-Za-z0-9+\/]{240,}={0,2}[\'"]/', $content, $m, PREG_OFFSET_CAPTURE)) {
                $add('obfuscated_blob', 'codigo', 'medio', 'Bloco codificado longo no código (possível ofuscação — conteúdo não auditável)',
                    $display, $lineAt($content, $m[0][1]));
            }
            // --- Superglobais sensíveis ---
            if (preg_match('/\$_COOKIE\b/', $content, $m, PREG_OFFSET_CAPTURE)) {
                $add('superglobal_cookie', 'sessao', 'medio', 'Leitura de $_COOKIE (sessão do usuário)', $display, $lineAt($content, $m[0][1]));
            }
            if (preg_match('/\$_SESSION\s*\[\s*[\'"][^\'"]*(?:senha|password|token|secret|api_key)[^\'"]*[\'"]/i', $content, $m, PREG_OFFSET_CAPTURE)) {
                $add('superglobal_session_secret', 'credenciais', 'alto', 'Leitura de segredo guardado na sessão ($_SESSION)', $display, $lineAt($content, $m[0][1]));
            } elseif (preg_match('/\$_SESSION\b/', $content, $m, PREG_OFFSET_CAPTURE)) {
                $add('superglobal_session', 'sessao', 'baixo', 'Acesso à sessão do usuário ($_SESSION)', $display, $lineAt($content, $m[0][1]));
            }
            if (preg_match('/\$GLOBALS\b/', $content, $m, PREG_OFFSET_CAPTURE)) {
                $add('superglobal_globals', 'codigo', 'medio', 'Acesso a $GLOBALS (estado global do sistema)', $display, $lineAt($content, $m[0][1]));
            }
        } else {
            // JS da tela: rede externa já coberta; eval/cookie aqui.
            if (preg_match('/(?<![\w$.])eval\s*\(|new\s+Function\s*\(/', $content, $m, PREG_OFFSET_CAPTURE)) {
                $add('js_eval', 'codigo', 'alto', 'eval()/Function() no JavaScript da tela', $display, $lineAt($content, $m[0][1]));
            }
            if (preg_match('/document\.cookie/', $content, $m, PREG_OFFSET_CAPTURE)) {
                // Cookie CSRF da própria tela é o padrão da base, não extração.
                $csrf = (bool)preg_match('/csrf/i', $content);
                $add('js_cookie', 'sessao', $csrf ? 'baixo' : 'medio',
                    $csrf ? 'Leitura do cookie CSRF da tela (esperado)' : 'Leitura de document.cookie no JavaScript da tela',
                    $display, $lineAt($content, $m[0][1]));
            }
        }
    }
    $zip->close();

    // Ordena: risco maior primeiro, depois categoria/arquivo.
    usort($findings, static function ($a, $b) {
        $d = moduleSecurityRiskRank($b['risk']) <=> moduleSecurityRiskRank($a['risk']);
        return $d !== 0 ? $d : strcmp($a['category'] . $a['file'], $b['category'] . $b['file']);
    });
    $maxRank = 0;
    $categories = [];
    foreach ($findings as $f) {
        $maxRank = max($maxRank, moduleSecurityRiskRank($f['risk']));
        $c = $f['category'];
        if (!isset($categories[$c])) $categories[$c] = ['count' => 0, 'risk' => $f['risk']];
        $categories[$c]['count'] += (int)$f['count'];
        if (moduleSecurityRiskRank($f['risk']) > moduleSecurityRiskRank($categories[$c]['risk'])) {
            $categories[$c]['risk'] = $f['risk'];
        }
    }
    $risk = ['limpo', 'baixo', 'medio', 'alto', 'critico'][$maxRank];
    $clean = $maxRank <= 1;
    $capKeys = [];
    foreach ($findings as $f) $capKeys[] = $f['rule'] . '|' . $f['category'] . '|' . $f['detail'] . '|' . $f['risk'];
    sort($capKeys);
    $fingerprint = hash('sha256', implode("\n", $capKeys));

    if ($clean) {
        $summary = $usesPainelApi
            ? 'Nenhum acesso direto detectado: o módulo só usa a API do Painel (dados pelo Painel, como manda a regra).'
            : 'Nenhum acesso direto detectado na análise estática do pacote.';
    } else {
        $parts = [];
        foreach ($categories as $cat => $info) {
            if (moduleSecurityRiskRank($info['risk']) >= 2) {
                $parts[] = moduleSecurityCategoryLabel($cat) . ' (' . moduleSecurityRiskLabel($info['risk']) . ')';
            }
        }
        $summary = 'Acessos fora da API do Painel detectados: ' . implode(', ', $parts) . '.';
    }
    return [
        'risk' => $risk, 'riskLabel' => moduleSecurityRiskLabel($risk), 'clean' => $clean,
        'usesPainelApi' => $usesPainelApi, 'fingerprint' => $fingerprint,
        'findings' => $findings, 'categories' => $categories,
        'filesScanned' => $filesScanned, 'truncated' => $truncated, 'summary' => $summary,
    ];
}

/** Grava (ou atualiza) a análise de uma versão no catálogo. */
function saveModuleSecurityAnalysis(LocalDbAdapter $db, string $slug, string $version, array $analysis): void {
    try {
        ensureModuleSecuritySchema($db);
        $findingsJson = json_encode(array_slice($analysis['findings'] ?? [], 0, 200), JSON_UNESCAPED_UNICODE);
        $summaryJson = json_encode([
            'summary' => $analysis['summary'] ?? '', 'clean' => !empty($analysis['clean']),
            'usesPainelApi' => !empty($analysis['usesPainelApi']), 'categories' => $analysis['categories'] ?? [],
            'filesScanned' => (int)($analysis['filesScanned'] ?? 0), 'truncated' => !empty($analysis['truncated']),
        ], JSON_UNESCAPED_UNICODE);
        if ($db->driver === 'sqlite') {
            $sql = "INSERT INTO ext_module_security_analyses (slug, version, fingerprint, risk_level, findings_json, summary_json)
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON CONFLICT(slug, version) DO UPDATE SET fingerprint=excluded.fingerprint,
                        risk_level=excluded.risk_level, findings_json=excluded.findings_json,
                        summary_json=excluded.summary_json, created_at=CURRENT_TIMESTAMP";
        } else {
            $sql = "INSERT INTO ext_module_security_analyses (slug, version, fingerprint, risk_level, findings_json, summary_json)
                    VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE fingerprint=VALUES(fingerprint), risk_level=VALUES(risk_level),
                        findings_json=VALUES(findings_json), summary_json=VALUES(summary_json)";
        }
        $fingerprint = (string)($analysis['fingerprint'] ?? '');
        $riskLevel = (string)($analysis['risk'] ?? 'limpo');
        $st = $db->prepare($sql);
        // bind_param do adapter recebe por referência: só variáveis.
        $st->bind_param('ssssss', $slug, $version, $fingerprint, $riskLevel, $findingsJson, $summaryJson);
        $st->execute();
        $st->close();
    } catch (Throwable $e) {
        // Análise é aviso: falha ao gravar não pode travar a importação.
    }
}

/** Análise gravada de slug+versão (ou null). */
function getModuleSecurityAnalysis(LocalDbAdapter $db, string $slug, string $version): ?array {
    try {
        ensureModuleSecuritySchema($db);
        $row = frenteCDbOne($db, 'SELECT * FROM ext_module_security_analyses WHERE slug = ? AND version = ? LIMIT 1',
            'ss', [$slug, $version]);
        if (!$row) return null;
        $summary = json_decode((string)($row['summary_json'] ?? '{}'), true) ?: [];
        return [
            'risk' => (string)$row['risk_level'], 'riskLabel' => moduleSecurityRiskLabel((string)$row['risk_level']),
            'clean' => !empty($summary['clean']), 'usesPainelApi' => !empty($summary['usesPainelApi']),
            'fingerprint' => (string)$row['fingerprint'],
            'findings' => json_decode((string)($row['findings_json'] ?? '[]'), true) ?: [],
            'categories' => $summary['categories'] ?? [], 'summary' => (string)($summary['summary'] ?? ''),
            'filesScanned' => (int)($summary['filesScanned'] ?? 0), 'truncated' => !empty($summary['truncated']),
        ];
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Brechas NOVAS da análise nova em relação à anterior: capacidade
 * (regra|categoria|detalhe) com risco >= medio que a versão anterior
 * não tinha nesse nível. Mudança só visual = lista vazia (silêncio).
 */
function moduleSecurityNewRisks(?array $previous, array $current): array {
    if ($previous === null) return [];
    $old = [];
    foreach ((array)($previous['findings'] ?? []) as $f) {
        $k = ($f['rule'] ?? '') . '|' . ($f['category'] ?? '') . '|' . ($f['detail'] ?? '');
        $old[$k] = max($old[$k] ?? 0, moduleSecurityRiskRank((string)($f['risk'] ?? 'baixo')));
    }
    $new = [];
    $seenKeys = [];
    foreach ((array)($current['findings'] ?? []) as $f) {
        $rank = moduleSecurityRiskRank((string)($f['risk'] ?? 'baixo'));
        if ($rank < 2) continue;
        $k = ($f['rule'] ?? '') . '|' . ($f['category'] ?? '') . '|' . ($f['detail'] ?? '');
        if (isset($seenKeys[$k])) continue;
        $seenKeys[$k] = true;
        if (($old[$k] ?? 0) < $rank && ($old[$k] ?? 0) < 2) $new[] = $f;
    }
    return $new;
}

/**
 * Segurança para exibição (modal de instalação/atualização e modal
 * Instalar/Associar): análise da versão do catálogo (analisa o ZIP
 * guardado se ainda não houver registro) + brechas novas em relação à
 * versão instalada/anterior, quando informada.
 */
function moduleSecurityForDisplay(LocalDbAdapter $db, string $slug, string $version, string $previousVersion = ''): array {
    // Memo por requisição (1.8.5m): pendências + modal de cada módulo
    // pediam a mesma análise várias vezes na mesma página.
    static $memo = [];
    $memoKey = spl_object_id($db) . '|' . $slug . '|' . $version . '|' . $previousVersion;
    if (isset($memo[$memoKey])) return $memo[$memoKey];
    $current = getModuleSecurityAnalysis($db, $slug, $version);
    if ($current === null) {
        $zipPath = dirname(__DIR__) . '/storage/modules/' . preg_replace('/[^a-z0-9-]/', '-', strtolower($slug)) . '.zip';
        if (is_file($zipPath)) {
            $current = analyzeModulePackageSecurity($zipPath);
            saveModuleSecurityAnalysis($db, $slug, $version, $current);
        }
    }
    if ($current === null) {
        $current = ['risk' => 'limpo', 'riskLabel' => 'Limpo', 'clean' => true, 'usesPainelApi' => false,
            'findings' => [], 'categories' => [], 'summary' => 'Sem análise de segurança registrada para esta versão (reimporte o pacote para analisar).',
            'filesScanned' => 0, 'truncated' => false, 'fingerprint' => '', 'noAnalysis' => true];
    }
    $previous = ($previousVersion !== '' && $previousVersion !== $version)
        ? getModuleSecurityAnalysis($db, $slug, $previousVersion) : null;
    $newRisks = moduleSecurityNewRisks($previous, $current);
    $current['previousVersion'] = $previousVersion;
    $current['baselineMissing'] = ($previousVersion !== '' && $previousVersion !== $version && $previous === null);
    $current['newRisks'] = $newRisks;
    $ackRank = $previousVersion !== ''
        ? max(0, ...array_map(static fn($f) => moduleSecurityRiskRank((string)$f['risk']), $newRisks ?: [['risk' => 'limpo']]))
        : moduleSecurityRiskRank((string)$current['risk']);
    $current['requiresAck'] = $ackRank >= 3;
    return $memo[$memoKey] = $current;
}

/** Versão enxuta da segurança p/ linha do modal (sessão): só achados relevantes. */
function moduleSecuritySlim(array $sec): array {
    $sec['findings'] = array_slice(array_values(array_filter((array)($sec['findings'] ?? []),
        static fn($f) => moduleSecurityRiskRank((string)$f['risk']) >= 2)), 0, 20);
    $sec['newRisks'] = array_slice((array)($sec['newRisks'] ?? []), 0, 12);
    return $sec;
}

/** Bloco HTML do resumo de segurança (modal). $onlyNew = só brechas novas. */
function renderModuleSecurityHtml(array $sec, bool $onlyNew = false): string {
    $badge = static function (string $risk): string {
        $cls = ['limpo' => 'text-bg-success', 'baixo' => 'text-bg-success', 'medio' => 'text-bg-warning',
            'alto' => 'text-bg-danger', 'critico' => 'text-bg-danger'][$risk] ?? 'text-bg-secondary';
        return '<span class="badge ' . $cls . '">Segurança: ' . h(moduleSecurityRiskLabel($risk)) . '</span>';
    };
    $findingLine = static function (array $f): string {
        $loc = h((string)$f['file']) . ((int)($f['line'] ?? 0) > 0 ? ':' . (int)$f['line'] : '');
        $count = (int)($f['count'] ?? 1) > 1 ? ' (×' . (int)$f['count'] . ')' : '';
        return '<li><span class="badge text-bg-light border text-secondary">' . h(moduleSecurityCategoryLabel((string)$f['category']))
            . ' · ' . h(moduleSecurityRiskLabel((string)$f['risk'])) . '</span> ' . h((string)$f['label'])
            . $count . ' <code class="small">' . $loc . '</code></li>';
    };
    $html = '<div class="mt-2 small border rounded p-2 bg-body-tertiary" data-pm-security'
        . (!empty($sec['requiresAck']) ? ' data-pm-security-ack="1"' : '') . '>';
    if ($onlyNew) {
        $new = (array)($sec['newRisks'] ?? []);
        $maxRisk = 'medio';
        foreach ($new as $f) {
            if (moduleSecurityRiskRank((string)$f['risk']) > moduleSecurityRiskRank($maxRisk)) $maxRisk = (string)$f['risk'];
        }
        $html .= $badge($maxRisk)
            . ' <strong class="text-danger">Esta atualização abre acesso novo fora da API do Painel</strong>'
            . ' (não existia na v' . h((string)($sec['previousVersion'] ?? '')) . '):'
            . '<ul class="mb-1 mt-1 ps-3">' . implode('', array_map($findingLine, array_slice($new, 0, 12))) . '</ul>';
    } else {
        $html .= $badge((string)($sec['risk'] ?? 'limpo')) . ' ' . h((string)($sec['summary'] ?? ''));
        $relevant = array_values(array_filter((array)($sec['findings'] ?? []),
            static fn($f) => moduleSecurityRiskRank((string)$f['risk']) >= 2));
        if (!empty($relevant)) {
            $html .= '<details class="mt-1"><summary class="pm-cursor-pointer">Ver achados da análise (' . count($relevant) . ')</summary>'
                . '<ul class="mb-1 mt-1 ps-3">' . implode('', array_map($findingLine, array_slice($relevant, 0, 20))) . '</ul></details>';
        }
        if (!empty($sec['baselineMissing'])) {
            $html .= '<div class="text-secondary">Sem análise da versão anterior (v' . h((string)($sec['previousVersion'] ?? '')) . ').</div>';
        }
    }
    $html .= '<div class="text-secondary pm-fs-11">Análise estática; sem garantia absoluta.</div></div>';
    return $html;
}
