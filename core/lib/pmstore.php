<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: PM Store (loja de módulos, só backend)
 *
 * Catálogo estilo WordPress montado a partir dos módulos já importados
 * (ext_modules + manifesto mapos-module.json), com preço/vitrine,
 * avaliações, compra (grátis ou paga registrada — SEM gateway: o
 * pagamento pago nasce pendente e um admin confirma manualmente),
 * licença vinculada a ESTE Painel reaproveitando lib/licencas.php
 * (1 servidor, token Ed25519 via sodium com fallback HMAC documentado
 * lá, integridade por hash, revogação) e ZIP de download com arquivo
 * de vínculo assinado (painel_id + slug + versão + hash dos arquivos
 * + licença), recusado em outro Painel ou com arquivo editado.
 *
 * A instalação nas bases continua sendo o fluxo existente (modal
 * Instalar/Associar): pmstoreImportarDireto() só ativa a licença,
 * registra a integridade/aceitação, marca a compra como instalada e
 * devolve os dados p/ a UI abrir esse fluxo. Nenhuma tela/rota HTTP
 * mora aqui — pmstoreRotasUi() lista as ações sugeridas p/ a UI.
 *
 * Honestidade (igual licenças): PHP editável não é inquebrável. A
 * força é o conjunto — assinatura, vínculo ao painel_id, hash dos
 * arquivos, revogação e auditoria sem chave/token.
 *
 * Carregado pelo lib.php via require_once — não acessar diretamente.
 * Licença: MIT (o Core; módulo vendido declara a dele no manifesto)
 */

/** Arquivo de vínculo dentro do ZIP baixado da PM Store. */
const PMSTORE_VINCULO_ARQUIVO = 'pmstore-vinculo.json';
/** Formato/versão do vínculo assinado. */
const PMSTORE_VINCULO_FORMATO = 'pmstore-vinculo/1';
/** Status de compra que ainda valem (não cancelada/revogada). */
const PMSTORE_COMPRA_ATIVA = ['pendente_pagamento', 'confirmada', 'instalada'];

/* =====================================================================
 * Schema (idempotente, padrão do Core: frenteCExecDdl SQLite/MySQLi)
 * ===================================================================== */

function ensurePmstoreSchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_pmstore_produtos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            modulo_slug TEXT NOT NULL UNIQUE,
            tipo TEXT NOT NULL DEFAULT 'gratis',
            preco_cents INTEGER NOT NULL DEFAULT 0,
            moeda TEXT NOT NULL DEFAULT 'BRL',
            periodo TEXT NOT NULL DEFAULT 'unico',
            dias_licenca INTEGER NOT NULL DEFAULT 0,
            publicado INTEGER NOT NULL DEFAULT 1,
            destaque INTEGER NOT NULL DEFAULT 0,
            ordem INTEGER NOT NULL DEFAULT 0,
            tags_json TEXT NOT NULL DEFAULT '[]',
            origem TEXT NOT NULL DEFAULT 'manifesto',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_avaliacoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            modulo_slug TEXT NOT NULL,
            painel_id TEXT NOT NULL DEFAULT '',
            autor_nome TEXT NOT NULL DEFAULT '',
            autor_email TEXT NOT NULL DEFAULT '',
            nota INTEGER NOT NULL DEFAULT 5,
            titulo TEXT NOT NULL DEFAULT '',
            texto TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'aprovada',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(modulo_slug, painel_id, autor_email)
        )",
        "CREATE INDEX IF NOT EXISTS idx_pmstore_av_slug ON ext_pmstore_avaliacoes(modulo_slug, status)",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_compras (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            modulo_slug TEXT NOT NULL,
            modulo_nome TEXT NOT NULL DEFAULT '',
            modulo_versao TEXT NOT NULL DEFAULT '',
            painel_id TEXT NOT NULL DEFAULT '',
            cliente_nome TEXT NOT NULL DEFAULT '',
            cliente_contato TEXT NOT NULL DEFAULT '',
            tipo TEXT NOT NULL DEFAULT 'gratis',
            preco_cents INTEGER NOT NULL DEFAULT 0,
            moeda TEXT NOT NULL DEFAULT 'BRL',
            periodo TEXT NOT NULL DEFAULT 'unico',
            dias_licenca INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'pendente_pagamento',
            pagamento_status TEXT NOT NULL DEFAULT 'pendente',
            pagamento_metodo TEXT NOT NULL DEFAULT '',
            pagamento_referencia TEXT NOT NULL DEFAULT '',
            licenca_id INTEGER NULL,
            licenca_prefixo TEXT NOT NULL DEFAULT '',
            pacote_hash TEXT NOT NULL DEFAULT '',
            idempotency_key TEXT NULL UNIQUE,
            comprada_em TEXT NOT NULL,
            confirmada_em TEXT NULL,
            instalada_em TEXT NULL,
            cancelada_em TEXT NULL,
            revogada_em TEXT NULL,
            revogada_motivo TEXT NOT NULL DEFAULT '',
            criada_por TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_pmstore_compra_slug ON ext_pmstore_compras(modulo_slug, painel_id, status)",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_downloads (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            compra_id INTEGER NULL,
            modulo_slug TEXT NOT NULL,
            modulo_versao TEXT NOT NULL DEFAULT '',
            painel_id TEXT NOT NULL DEFAULT '',
            licenca_id INTEGER NULL,
            pacote_hash TEXT NOT NULL DEFAULT '',
            zip_hash TEXT NOT NULL DEFAULT '',
            baixado_por TEXT NOT NULL DEFAULT '',
            baixado_em TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_pmstore_dl_slug ON ext_pmstore_downloads(modulo_slug, painel_id)",
        // Cotas de uso (1.10.11m): 1 cota = módulo em 1 MapOS/base.
        "CREATE TABLE IF NOT EXISTS ext_pmstore_cotas_movimentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            modulo_slug TEXT NOT NULL,
            painel_id TEXT NOT NULL DEFAULT '',
            delta INTEGER NOT NULL DEFAULT 0,
            tipo TEXT NOT NULL DEFAULT 'compra',
            compra_id INTEGER NULL,
            motivo TEXT NOT NULL DEFAULT '',
            validade_em TEXT NULL,
            idempotency_key TEXT NULL UNIQUE,
            criado_por TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_pmstore_cotas_mov ON ext_pmstore_cotas_movimentos(modulo_slug, painel_id)",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_cotas_uso (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            modulo_slug TEXT NOT NULL,
            installation_id INTEGER NOT NULL,
            origem TEXT NOT NULL DEFAULT 'compra',
            status TEXT NOT NULL DEFAULT 'ativa',
            consumida_em TEXT NOT NULL,
            liberada_em TEXT NULL,
            liberada_motivo TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_pmstore_cotas_uso ON ext_pmstore_cotas_uso(modulo_slug, installation_id, status)",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_pmstore_produtos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            modulo_slug VARCHAR(120) NOT NULL,
            tipo VARCHAR(16) NOT NULL DEFAULT 'gratis',
            preco_cents INT NOT NULL DEFAULT 0,
            moeda VARCHAR(3) NOT NULL DEFAULT 'BRL',
            periodo VARCHAR(16) NOT NULL DEFAULT 'unico',
            dias_licenca INT NOT NULL DEFAULT 0,
            publicado TINYINT(1) NOT NULL DEFAULT 1,
            destaque TINYINT(1) NOT NULL DEFAULT 0,
            ordem INT NOT NULL DEFAULT 0,
            tags_json TEXT NOT NULL,
            origem VARCHAR(16) NOT NULL DEFAULT 'manifesto',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pmstore_produto (modulo_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_avaliacoes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            modulo_slug VARCHAR(120) NOT NULL,
            painel_id VARCHAR(36) NOT NULL DEFAULT '',
            autor_nome VARCHAR(180) NOT NULL DEFAULT '',
            autor_email VARCHAR(180) NOT NULL DEFAULT '',
            nota TINYINT NOT NULL DEFAULT 5,
            titulo VARCHAR(180) NOT NULL DEFAULT '',
            texto TEXT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'aprovada',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pmstore_avaliacao (modulo_slug, painel_id, autor_email),
            KEY idx_pmstore_av_slug (modulo_slug, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_compras (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            modulo_slug VARCHAR(120) NOT NULL,
            modulo_nome VARCHAR(180) NOT NULL DEFAULT '',
            modulo_versao VARCHAR(32) NOT NULL DEFAULT '',
            painel_id VARCHAR(36) NOT NULL DEFAULT '',
            cliente_nome VARCHAR(180) NOT NULL DEFAULT '',
            cliente_contato VARCHAR(180) NOT NULL DEFAULT '',
            tipo VARCHAR(16) NOT NULL DEFAULT 'gratis',
            preco_cents INT NOT NULL DEFAULT 0,
            moeda VARCHAR(3) NOT NULL DEFAULT 'BRL',
            periodo VARCHAR(16) NOT NULL DEFAULT 'unico',
            dias_licenca INT NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'pendente_pagamento',
            pagamento_status VARCHAR(16) NOT NULL DEFAULT 'pendente',
            pagamento_metodo VARCHAR(60) NOT NULL DEFAULT '',
            pagamento_referencia VARCHAR(180) NOT NULL DEFAULT '',
            licenca_id INT UNSIGNED NULL,
            licenca_prefixo VARCHAR(16) NOT NULL DEFAULT '',
            pacote_hash CHAR(64) NOT NULL DEFAULT '',
            idempotency_key VARCHAR(120) NULL,
            comprada_em DATETIME NOT NULL,
            confirmada_em DATETIME NULL,
            instalada_em DATETIME NULL,
            cancelada_em DATETIME NULL,
            revogada_em DATETIME NULL,
            revogada_motivo VARCHAR(255) NOT NULL DEFAULT '',
            criada_por VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pmstore_idempotency (idempotency_key),
            KEY idx_pmstore_compra_slug (modulo_slug, painel_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_cotas_movimentos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            modulo_slug VARCHAR(120) NOT NULL,
            painel_id VARCHAR(36) NOT NULL DEFAULT '',
            delta INT NOT NULL DEFAULT 0,
            tipo VARCHAR(20) NOT NULL DEFAULT 'compra',
            compra_id INT UNSIGNED NULL,
            motivo VARCHAR(255) NOT NULL DEFAULT '',
            validade_em VARCHAR(30) NULL,
            idempotency_key VARCHAR(120) NULL,
            criado_por VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pmstore_cotas_idem (idempotency_key),
            KEY idx_pmstore_cotas_mov (modulo_slug, painel_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_cotas_uso (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            modulo_slug VARCHAR(120) NOT NULL,
            installation_id INT NOT NULL,
            origem VARCHAR(20) NOT NULL DEFAULT 'compra',
            status VARCHAR(16) NOT NULL DEFAULT 'ativa',
            consumida_em VARCHAR(30) NOT NULL,
            liberada_em VARCHAR(30) NULL,
            liberada_motivo VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_pmstore_cotas_uso (modulo_slug, installation_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_pmstore_downloads (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compra_id INT UNSIGNED NULL,
            modulo_slug VARCHAR(120) NOT NULL,
            modulo_versao VARCHAR(32) NOT NULL DEFAULT '',
            painel_id VARCHAR(36) NOT NULL DEFAULT '',
            licenca_id INT UNSIGNED NULL,
            pacote_hash CHAR(64) NOT NULL DEFAULT '',
            zip_hash CHAR(64) NOT NULL DEFAULT '',
            baixado_por VARCHAR(180) NOT NULL DEFAULT '',
            baixado_em DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_pmstore_dl_slug (modulo_slug, painel_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
    // 1.10.1m: produto genérico (módulo base, créditos, serviço) +
    // vigência, na mesma tabela (idempotente: erro = coluna já existe).
    foreach ([
        "ext_pmstore_produtos ADD COLUMN produto_tipo VARCHAR(20) NOT NULL DEFAULT 'modulo'",
        "ext_pmstore_produtos ADD COLUMN nome VARCHAR(180) NOT NULL DEFAULT ''",
        "ext_pmstore_produtos ADD COLUMN descricao VARCHAR(500) NOT NULL DEFAULT ''",
        "ext_pmstore_produtos ADD COLUMN categoria VARCHAR(80) NOT NULL DEFAULT ''",
        "ext_pmstore_produtos ADD COLUMN creditos_cents INT NOT NULL DEFAULT 0",
        "ext_pmstore_produtos ADD COLUMN vigencia_inicio VARCHAR(10) NOT NULL DEFAULT ''",
        "ext_pmstore_produtos ADD COLUMN vigencia_fim VARCHAR(10) NOT NULL DEFAULT ''",
        "ext_pmstore_produtos ADD COLUMN base_tipo VARCHAR(40) NOT NULL DEFAULT ''",
        "ext_pmstore_compras ADD COLUMN produto_tipo VARCHAR(20) NOT NULL DEFAULT 'modulo'",
        "ext_pmstore_compras ADD COLUMN creditos_cents INT NOT NULL DEFAULT 0",
        "ext_pmstore_compras ADD COLUMN installation_id INT NULL",
        "ext_pmstore_compras ADD COLUMN entregue_em VARCHAR(30) NULL",
        // Cotas de uso (1.10.11m).
        "ext_pmstore_produtos ADD COLUMN venda_por_cota INT NOT NULL DEFAULT 0",
        "ext_pmstore_produtos ADD COLUMN cota_preco_cents INT NOT NULL DEFAULT 0",
        "ext_pmstore_compras ADD COLUMN cotas INT NOT NULL DEFAULT 0",
        "ext_pmstore_compras ADD COLUMN cota_preco_cents INT NOT NULL DEFAULT 0",
    ] as $coluna) {
        try { $db->query('ALTER TABLE ' . $coluna); } catch (Throwable $e) {}
    }
}

/* =====================================================================
 * Utilidades
 * ===================================================================== */

/** Actor no formato do recordAudit, com padrões seguros. */
function pmstoreActor(array $actor): array {
    return [
        'id' => (int)($actor['id'] ?? 0),
        'name' => trim((string)($actor['name'] ?? '')) ?: 'PM Store',
        'email' => trim((string)($actor['email'] ?? '')),
        'role' => trim((string)($actor['role'] ?? '')) ?: 'admin',
    ];
}

/** Auditoria sem chave/token: só slug, compra, preço e prefixo curto. */
function pmstoreAuditar(LocalDbAdapter $db, string $nivel, string $acao,
                       string $mensagem, array $actor, array $meta = []): void {
    try {
        recordAudit($db, $nivel, 'pmstore', $acao, $mensagem,
            pmstoreActor($actor), $meta);
    } catch (Throwable $e) {
        // Auditoria indisponível não trava a loja.
    }
}

function pmstoreManifesto(array $moduleRow): array {
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true);
    return is_array($manifest) ? $manifest : [];
}

/** Bloco da loja no manifesto: store | pmstore | loja (nessa ordem). */
function pmstoreLojaManifesto(array $manifest): array {
    foreach (['store', 'pmstore', 'loja'] as $chave) {
        if (is_array($manifest[$chave] ?? null)) return $manifest[$chave];
    }
    return [];
}

/** Tags limpas, sem repetir (aceita lista ou texto separado por vírgula). */
function pmstoreTagsNormalizar($tags): array {
    if (is_string($tags)) $tags = preg_split('/[,;]+/', $tags) ?: [];
    $limpas = [];
    foreach ((array)$tags as $tag) {
        $tag = mb_substr(trim((string)$tag), 0, 60);
        if ($tag !== '') $limpas[mb_strtolower($tag)] = $tag;
        if (count($limpas) >= 20) break;
    }
    return array_values($limpas);
}

/**
 * Lista de textos do manifesto (recursos/features/casos em texto):
 * aceita string, lista de strings ou lista de {titulo, texto|descricao}.
 * Retorna sempre [['titulo'=>..., 'texto'=>...], ...].
 */
function pmstoreItensNormalizar($itens, int $limite = 30): array {
    if (is_string($itens) && trim($itens) !== '') {
        $itens = preg_split('/\r?\n+/', trim($itens)) ?: [];
    }
    $saida = [];
    foreach ((array)$itens as $item) {
        if (is_array($item)) {
            $titulo = mb_substr(trim((string)($item['titulo'] ?? $item['title'] ?? '')), 0, 160);
            $texto = mb_substr(trim((string)($item['texto'] ?? $item['descricao']
                ?? $item['description'] ?? '')), 0, 1200);
            if ($titulo === '' && $texto !== '') { $titulo = $texto; $texto = ''; }
        } else {
            $titulo = mb_substr(trim((string)$item), 0, 300);
            $texto = '';
        }
        $titulo = ltrim($titulo, "-•* \t");
        if ($titulo !== '') $saida[] = ['titulo' => $titulo, 'texto' => $texto];
        if (count($saida) >= $limite) break;
    }
    return $saida;
}

/** FAQ do manifesto: [{pergunta, resposta}] (aceita q/a, titulo/texto). */
function pmstoreFaqNormalizar($faq): array {
    $saida = [];
    foreach ((array)$faq as $item) {
        if (!is_array($item)) continue;
        $pergunta = mb_substr(trim((string)($item['pergunta'] ?? $item['q']
            ?? $item['titulo'] ?? '')), 0, 300);
        $resposta = mb_substr(trim((string)($item['resposta'] ?? $item['a']
            ?? $item['texto'] ?? '')), 0, 2000);
        if ($pergunta !== '' && $resposta !== '') {
            $saida[] = ['pergunta' => $pergunta, 'resposta' => $resposta];
        }
        if (count($saida) >= 30) break;
    }
    return $saida;
}

/**
 * Changelog do manifesto/readme: lista de {versao, data, itens|texto},
 * texto livre, ou a seção "## Changelog" do readme_md.
 * Retorna [['versao'=>..., 'data'=>..., 'itens'=>[...]], ...].
 */
function pmstoreChangelogNormalizar($changelog, string $readme = ''): array {
    $saida = [];
    if (is_array($changelog)) {
        foreach ($changelog as $item) {
            if (is_array($item)) {
                $versao = mb_substr(trim((string)($item['versao'] ?? $item['version'] ?? '')), 0, 32);
                $data = mb_substr(trim((string)($item['data'] ?? $item['date'] ?? '')), 0, 32);
                $itens = [];
                foreach ((array)($item['itens'] ?? $item['items'] ?? $item['mudancas'] ?? []) as $linha) {
                    $linha = mb_substr(trim(ltrim((string)$linha, "-•* \t")), 0, 500);
                    if ($linha !== '') $itens[] = $linha;
                }
                $texto = trim((string)($item['texto'] ?? $item['descricao'] ?? ''));
                if ($itens === [] && $texto !== '') {
                    $itens = array_values(array_filter(array_map(
                        static fn(string $l): string => trim(ltrim($l, "-•* \t")),
                        preg_split('/\r?\n+/', $texto) ?: [])));
                }
                if ($versao !== '' || $itens !== []) {
                    $saida[] = ['versao' => $versao, 'data' => $data, 'itens' => $itens];
                }
            } elseif (trim((string)$item) !== '') {
                $saida[] = ['versao' => '', 'data' => '',
                    'itens' => [mb_substr(trim((string)$item), 0, 500)]];
            }
            if (count($saida) >= 50) break;
        }
        if ($saida !== []) return $saida;
    }
    $texto = is_string($changelog) ? trim($changelog) : '';
    if ($texto === '' && $readme !== ''
            && preg_match('/^#{1,3}\s*(changelog|histórico|historico|novidades)\b.*$/mi',
                $readme, $m, PREG_OFFSET_CAPTURE)) {
        $resto = substr($readme, $m[0][1] + strlen($m[0][0]));
        if (preg_match('/^#{1,2}\s+\S/m', $resto, $fim, PREG_OFFSET_CAPTURE)) {
            $resto = substr($resto, 0, $fim[0][1]);
        }
        $texto = trim($resto);
    }
    if ($texto === '') return [];
    $atual = null;
    foreach (preg_split('/\r?\n+/', $texto) ?: [] as $linha) {
        $linha = trim($linha);
        if ($linha === '') continue;
        if (preg_match('/^#{2,4}\s*\[?v?(\d+\.\d+(?:\.\d+)?)\]?\s*[-—:]?\s*(.*)$/i',
                $linha, $mm)) {
            if ($atual !== null) $saida[] = $atual;
            $atual = ['versao' => $mm[1], 'data' => trim($mm[2]), 'itens' => []];
            continue;
        }
        $item = trim(ltrim($linha, "-•* \t"));
        if ($item === '') continue;
        if ($atual === null) $atual = ['versao' => '', 'data' => '', 'itens' => []];
        $atual['itens'][] = mb_substr($item, 0, 500);
    }
    if ($atual !== null) $saida[] = $atual;
    return array_slice($saida, 0, 50);
}

/** Casos de uso: [{titulo, passos:[...]}] do manifesto/wiki. */
function pmstoreCasosNormalizar($casos): array {
    $saida = [];
    foreach ((array)$casos as $caso) {
        if (is_array($caso)) {
            $titulo = mb_substr(trim((string)($caso['titulo'] ?? $caso['title'] ?? '')), 0, 200);
            $passos = [];
            foreach ((array)($caso['passos'] ?? $caso['steps'] ?? []) as $passo) {
                $passo = mb_substr(trim((string)$passo), 0, 500);
                if ($passo !== '') $passos[] = $passo;
            }
            $texto = trim((string)($caso['texto'] ?? $caso['descricao'] ?? ''));
            if ($passos === [] && $texto !== '') $passos = [$texto];
        } else {
            $titulo = mb_substr(trim((string)$caso), 0, 200);
            $passos = [];
        }
        if ($titulo !== '') $saida[] = ['titulo' => $titulo, 'passos' => $passos];
        if (count($saida) >= 20) break;
    }
    return $saida;
}

/** Preço do manifesto em centavos (preco_cents | preco em reais). */
function pmstorePrecoManifestoCents(array $loja, array $manifest): int {
    foreach ([$loja, $manifest] as $fonte) {
        foreach (['preco_cents', 'preco_centavos', 'price_cents'] as $chave) {
            if (isset($fonte[$chave]) && is_numeric($fonte[$chave])) {
                return max(0, (int)$fonte[$chave]);
            }
        }
        foreach (['preco', 'price'] as $chave) {
            if (isset($fonte[$chave]) && is_numeric($fonte[$chave])) {
                return max(0, (int)round(((float)$fonte[$chave]) * 100));
            }
        }
    }
    return 0;
}

/* =====================================================================
 * Catálogo (produtos a partir de ext_modules + manifesto)
 * ===================================================================== */

function pmstoreModuloRow(LocalDbAdapter $db, string $slug): ?array {
    try {
        return frenteCDbOne($db,
            'SELECT * FROM ext_modules WHERE slug = ? LIMIT 1', 's', [$slug]);
    } catch (Throwable $e) {
        return null;
    }
}

function pmstoreProdutoRow(LocalDbAdapter $db, string $slug): ?array {
    ensurePmstoreSchema($db);
    return frenteCDbOne($db,
        'SELECT * FROM ext_pmstore_produtos WHERE modulo_slug = ? LIMIT 1',
        's', [$slug]);
}

/**
 * Dados de vitrine derivados do manifesto (sem tocar no banco):
 * preço, grátis/Pro, período, dias de licença, tags, publicado.
 * Pro = preço > 0 ou licença não-MIT declarada; grátis = resto.
 * Período padrão: grátis vitalício; Pro anual (365 dias), salvo
 * declaração no manifesto (store.periodo/dias_licenca/vitalicia).
 */
function pmstoreVitrineManifesto(array $moduleRow): array {
    $manifest = pmstoreManifesto($moduleRow);
    $loja = pmstoreLojaManifesto($manifest);
    $preco = pmstorePrecoManifestoCents($loja, $manifest);
    $licenciado = licencaModuloEhLicenciado($moduleRow);
    $tipo = strtolower(trim((string)($loja['tipo'] ?? $manifest['tipo'] ?? '')));
    if (!in_array($tipo, ['gratis', 'pro'], true)) {
        $tipo = ($preco > 0 || $licenciado) ? 'pro' : 'gratis';
    }
    if ($tipo === 'gratis') $preco = 0;
    $periodo = strtolower(trim((string)($loja['periodo'] ?? '')));
    if (!in_array($periodo, ['unico', 'mensal', 'anual'], true)) {
        $periodo = $tipo === 'pro' ? 'anual' : 'unico';
    }
    if (!empty($loja['vitalicia']) || $periodo === 'unico') {
        $dias = 0;
    } elseif (isset($loja['dias_licenca']) && is_numeric($loja['dias_licenca'])) {
        $dias = max(0, min(3650, (int)$loja['dias_licenca']));
    } else {
        $dias = $periodo === 'mensal' ? 30 : 365;
    }
    $tags = pmstoreTagsNormalizar($loja['tags'] ?? $manifest['tags']
        ?? $manifest['keywords'] ?? []);
    $vendaPorCota = !empty($loja['venda_por_cota']) || !empty($loja['cotas'])
        || !empty($manifest['venda_por_cota']);
    $cotaPreco = 0;
    foreach (['cota_preco_cents', 'preco_cota_cents'] as $chaveCota) {
        if (isset($loja[$chaveCota]) && is_numeric($loja[$chaveCota])) {
            $cotaPreco = max(0, (int)$loja[$chaveCota]);
            break;
        }
    }
    if ($vendaPorCota && $cotaPreco <= 0) $cotaPreco = $preco;
    return [
        'tipo' => $tipo,
        'preco_cents' => $preco,
        'venda_por_cota' => $vendaPorCota ? 1 : 0,
        'cota_preco_cents' => $cotaPreco,
        'moeda' => strtoupper(substr(trim((string)($loja['moeda'] ?? 'BRL')), 0, 3)) ?: 'BRL',
        'periodo' => $periodo,
        'dias_licenca' => $dias,
        'publicado' => !isset($loja['publicado']) || !empty($loja['publicado']) ? 1 : 0,
        'destaque' => !empty($loja['destaque']) ? 1 : 0,
        'tags' => $tags,
    ];
}

/**
 * Garante/atualiza o produto do módulo. Produto salvo pelo admin
 * (origem='admin') não é sobrescrito pela sincronização do manifesto.
 */
function pmstoreGarantirProduto(LocalDbAdapter $db, array $moduleRow): array {
    ensurePmstoreSchema($db);
    $slug = (string)$moduleRow['slug'];
    $vitrine = pmstoreVitrineManifesto($moduleRow);
    $atual = pmstoreProdutoRow($db, $slug);
    if ($atual === null) {
        frenteCDbExec($db,
            'INSERT INTO ext_pmstore_produtos (modulo_slug, tipo, preco_cents,
                moeda, periodo, dias_licenca, publicado, destaque, tags_json, origem,
                venda_por_cota, cota_preco_cents)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'ssissiiissii',
            [$slug, $vitrine['tipo'], $vitrine['preco_cents'], $vitrine['moeda'],
             $vitrine['periodo'], $vitrine['dias_licenca'], $vitrine['publicado'],
             $vitrine['destaque'],
             (string)json_encode($vitrine['tags'], JSON_UNESCAPED_UNICODE),
             'manifesto', $vitrine['venda_por_cota'], $vitrine['cota_preco_cents']]);
        return pmstoreProdutoRow($db, $slug) ?? [];
    }
    if ((string)($atual['origem'] ?? 'manifesto') !== 'admin') {
        $tagsJson = (string)json_encode($vitrine['tags'], JSON_UNESCAPED_UNICODE);
        $mudou = (string)$atual['tipo'] !== $vitrine['tipo']
            || (int)$atual['preco_cents'] !== $vitrine['preco_cents']
            || (string)$atual['periodo'] !== $vitrine['periodo']
            || (int)$atual['dias_licenca'] !== $vitrine['dias_licenca']
            || (int)$atual['publicado'] !== $vitrine['publicado']
            || (int)$atual['destaque'] !== $vitrine['destaque']
            || (int)($atual['venda_por_cota'] ?? 0) !== $vitrine['venda_por_cota']
            || (int)($atual['cota_preco_cents'] ?? 0) !== $vitrine['cota_preco_cents']
            || (string)$atual['tags_json'] !== $tagsJson;
        if ($mudou) {
            frenteCDbExec($db,
                'UPDATE ext_pmstore_produtos SET tipo = ?, preco_cents = ?,
                    moeda = ?, periodo = ?, dias_licenca = ?, publicado = ?,
                    destaque = ?, tags_json = ?, venda_por_cota = ?,
                    cota_preco_cents = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE modulo_slug = ?',
                'sissiiissiis',
                [$vitrine['tipo'], $vitrine['preco_cents'], $vitrine['moeda'],
                 $vitrine['periodo'], $vitrine['dias_licenca'],
                 $vitrine['publicado'], $vitrine['destaque'], $tagsJson,
                 $vitrine['venda_por_cota'], $vitrine['cota_preco_cents'], $slug]);
            $atual = pmstoreProdutoRow($db, $slug) ?? $atual;
        }
    }
    return $atual;
}

/** Sincroniza a vitrine com todos os módulos do catálogo. */
function pmstoreSincronizarCatalogo(LocalDbAdapter $db): array {
    ensurePmstoreSchema($db);
    $modulos = [];
    try {
        $modulos = frenteCDbAll($db, 'SELECT * FROM ext_modules ORDER BY slug ASC');
    } catch (Throwable $e) {
        return ['ok' => false, 'erro' => 'Catálogo de módulos indisponível.',
            'produtos' => 0];
    }
    foreach ($modulos as $row) pmstoreGarantirProduto($db, $row);
    return ['ok' => true, 'produtos' => count($modulos)];
}

/** Compatibilidade PHP/Painel declarada no manifesto x este servidor. */
function pmstoreCompatibilidade(array $manifest): array {
    $minPhp = trim((string)($manifest['minPhpVersion'] ?? '')) ?: PAINEL_MIN_PHP_VERSION;
    $minPainel = trim((string)($manifest['minPanelVersion'] ?? ''));
    $phpOk = version_compare(PHP_VERSION, $minPhp, '>=');
    $painelAtual = function_exists('painelVersaoInstalada')
        ? painelVersaoInstalada() : PAINEL_MASTER_VERSION;
    $painelOk = $minPainel === '' || version_compare($painelAtual, $minPainel, '>=');
    $motivos = [];
    if (!$phpOk) $motivos[] = 'Requer PHP ' . $minPhp . ' ou superior (este servidor: ' . PHP_VERSION . ').';
    if (!$painelOk) $motivos[] = 'Requer Painel v' . $minPainel . ' ou superior (atual: v' . $painelAtual . ').';
    return [
        'min_php' => $minPhp, 'php_atual' => PHP_VERSION, 'php_ok' => $phpOk,
        'min_painel' => $minPainel, 'painel_atual' => $painelAtual,
        'painel_ok' => $painelOk,
        'compativel' => $phpOk && $painelOk,
        'motivo' => implode(' ', $motivos),
    ];
}

/** Instalações contadas, compras, downloads e avaliação do módulo. */
function pmstoreEstatisticas(LocalDbAdapter $db, string $slug, int $moduleId = 0): array {
    ensurePmstoreSchema($db);
    $instalacoes = 0;
    $instalacoesTotal = 0;
    try {
        $row = frenteCDbOne($db,
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS ativas
             FROM ext_module_deployments WHERE module_id = ?",
            'i', [$moduleId]);
        $instalacoesTotal = (int)($row['total'] ?? 0);
        $instalacoes = (int)($row['ativas'] ?? 0);
    } catch (Throwable $e) {
    }
    $compras = frenteCDbOne($db,
        "SELECT COUNT(*) AS total FROM ext_pmstore_compras
         WHERE modulo_slug = ? AND status IN ('confirmada', 'instalada')",
        's', [$slug]);
    $downloads = frenteCDbOne($db,
        'SELECT COUNT(*) AS total FROM ext_pmstore_downloads WHERE modulo_slug = ?',
        's', [$slug]);
    $av = frenteCDbOne($db,
        "SELECT COUNT(*) AS total, AVG(nota) AS media
         FROM ext_pmstore_avaliacoes
         WHERE modulo_slug = ? AND status = 'aprovada'",
        's', [$slug]);
    $totalAv = (int)($av['total'] ?? 0);
    return [
        'instalacoes' => $instalacoes,
        'instalacoes_total' => $instalacoesTotal,
        'compras' => (int)($compras['total'] ?? 0),
        'downloads' => (int)($downloads['total'] ?? 0),
        'avaliacao_media' => $totalAv > 0 ? round((float)$av['media'], 1) : 0.0,
        'avaliacoes_total' => $totalAv,
    ];
}

/** Compra vigente deste Painel p/ o módulo (ou null). */
function pmstoreCompraDoModulo(LocalDbAdapter $db, string $slug,
                              ?string $painelId = null): ?array {
    ensurePmstoreSchema($db);
    $painelId = $painelId ?? painelIdUnico($db);
    return frenteCDbOne($db,
        "SELECT * FROM ext_pmstore_compras
         WHERE modulo_slug = ? AND painel_id = ?
           AND status IN ('pendente_pagamento', 'confirmada', 'instalada')
         ORDER BY id DESC LIMIT 1",
        'ss', [$slug, $painelId]);
}

function pmstoreCompraPorId(LocalDbAdapter $db, int $id): ?array {
    ensurePmstoreSchema($db);
    return frenteCDbOne($db,
        'SELECT * FROM ext_pmstore_compras WHERE id = ? LIMIT 1', 'i', [$id]);
}

/** Card do catálogo (estilo WordPress) pronto p/ a UI. */
function pmstoreItemCatalogo(LocalDbAdapter $db, array $moduleRow,
                            array $produto, ?array $compra = null): array {
    $manifest = pmstoreManifesto($moduleRow);
    $loja = pmstoreLojaManifesto($manifest);
    $slug = (string)$moduleRow['slug'];
    $stats = pmstoreEstatisticas($db, $slug, (int)($moduleRow['id'] ?? 0));
    $tags = json_decode((string)($produto['tags_json'] ?? '[]'), true);
    $preco = (int)($produto['preco_cents'] ?? 0);
    $tipo = (string)($produto['tipo'] ?? 'gratis');
    return [
        'slug' => $slug,
        'module_id' => (int)($moduleRow['id'] ?? 0),
        'nome' => function_exists('moduleDisplayName')
            ? moduleDisplayName($moduleRow)
            : (string)($moduleRow['display_name'] ?? $moduleRow['name'] ?? $slug),
        'descricao' => trim((string)($loja['descricao_curta']
            ?? $manifest['description'] ?? $moduleRow['description'] ?? '')),
        'versao' => (string)($moduleRow['version'] ?? ''),
        'autor' => trim((string)($manifest['author'] ?? $moduleRow['author'] ?? ''))
            ?: 'Comunidade MapOS',
        'categoria' => trim((string)($loja['categoria'] ?? $manifest['category']
            ?? $moduleRow['category'] ?? '')) ?: 'Customizado',
        'tags' => is_array($tags) ? array_values($tags) : [],
        'licenca' => (string)($moduleRow['license'] ?? 'MIT'),
        'tipo' => $tipo,
        'gratis' => $tipo === 'gratis' || $preco <= 0,
        'preco_cents' => $preco,
        'preco_formatado' => $preco > 0 ? formatBRL($preco) : 'Grátis',
        'moeda' => (string)($produto['moeda'] ?? 'BRL'),
        'periodo' => (string)($produto['periodo'] ?? 'unico'),
        'dias_licenca' => (int)($produto['dias_licenca'] ?? 0),
        'produto_tipo' => (string)($produto['produto_tipo'] ?? 'modulo') ?: 'modulo',
        'creditos_cents' => (int)($produto['creditos_cents'] ?? 0),
        'venda_por_cota' => (int)($produto['venda_por_cota'] ?? 0) === 1,
        'cota_preco_cents' => pmstoreCotaPrecoCents($produto),
        'cota_preco_formatado' => pmstoreCotaPrecoCents($produto) > 0
            ? formatBRL(pmstoreCotaPrecoCents($produto)) : 'Grátis',
        'cotas' => (int)($produto['venda_por_cota'] ?? 0) === 1
            ? pmstoreCotasResumo($db, $slug) : null,
        'vigencia_inicio' => (string)($produto['vigencia_inicio'] ?? ''),
        'vigencia_fim' => (string)($produto['vigencia_fim'] ?? ''),
        'base_tipo' => (string)($produto['base_tipo'] ?? ''),
        'publicado' => (int)($produto['publicado'] ?? 1) === 1,
        'destaque' => (int)($produto['destaque'] ?? 0) === 1,
        'instalacoes' => $stats['instalacoes'],
        'instalacoes_total' => $stats['instalacoes_total'],
        'compras' => $stats['compras'],
        'downloads' => $stats['downloads'],
        'avaliacao_media' => $stats['avaliacao_media'],
        'avaliacoes_total' => $stats['avaliacoes_total'],
        'compatibilidade' => pmstoreCompatibilidade($manifest),
        'atualizado_em' => (string)($moduleRow['updated_at'] ?? ''),
        'compra' => $compra === null ? null : [
            'id' => (int)$compra['id'],
            'status' => (string)$compra['status'],
            'pagamento_status' => (string)$compra['pagamento_status'],
            'licenca_prefixo' => (string)($compra['licenca_prefixo'] ?? ''),
            'instalada_em' => $compra['instalada_em'] ?? null,
        ],
        'comprado' => $compra !== null
            && in_array((string)$compra['status'], ['confirmada', 'instalada'], true),
        'pendente_pagamento' => $compra !== null
            && (string)$compra['status'] === 'pendente_pagamento',
        'instalado' => $compra !== null && (string)$compra['status'] === 'instalada',
    ];
}

/**
 * Catálogo da PM Store. Filtros: busca, categoria, tag, tipo
 * (gratis|pro), ordenacao (destaque|recentes|nome|avaliacao|
 * instalacoes|preco_menor|preco_maior), somente_publicados (padrão
 * true), limite. Retorna itens + categorias/tags p/ os filtros da UI.
 */
function pmstoreCatalogo(LocalDbAdapter $db, array $filtros = []): array {
    pmstoreSincronizarCatalogo($db);
    $painelId = painelIdUnico($db);
    $itens = [];
    $categorias = [];
    $tagsTodas = [];
    $modulos = [];
    try {
        $modulos = frenteCDbAll($db, 'SELECT * FROM ext_modules ORDER BY slug ASC');
    } catch (Throwable $e) {
    }
    $busca = trim((string)($filtros['busca'] ?? ''));
    $buscaNorm = $busca !== '' && function_exists('painelDocsNormalizar')
        ? painelDocsNormalizar($busca) : mb_strtolower($busca);
    foreach ($modulos as $row) {
        $produto = pmstoreProdutoRow($db, (string)$row['slug']) ?? [];
        $compra = pmstoreCompraDoModulo($db, (string)$row['slug'], $painelId);
        $item = pmstoreItemCatalogo($db, $row, $produto, $compra);
        $categorias[$item['categoria']] = true;
        foreach ($item['tags'] as $tag) $tagsTodas[$tag] = true;
        if (($filtros['somente_publicados'] ?? true) && !$item['publicado']) continue;
        if (!empty($filtros['categoria'])
                && $item['categoria'] !== (string)$filtros['categoria']) continue;
        if (!empty($filtros['tipo'])
                && $item['tipo'] !== (string)$filtros['tipo']) continue;
        if (!empty($filtros['tag'])) {
            $tem = false;
            foreach ($item['tags'] as $tag) {
                if (mb_strtolower($tag) === mb_strtolower((string)$filtros['tag'])) {
                    $tem = true;
                    break;
                }
            }
            if (!$tem) continue;
        }
        if ($buscaNorm !== '') {
            $texto = $item['nome'] . ' ' . $item['descricao'] . ' '
                . $item['categoria'] . ' ' . implode(' ', $item['tags'])
                . ' ' . $item['slug'] . ' ' . $item['autor'];
            $textoNorm = function_exists('painelDocsNormalizar')
                ? painelDocsNormalizar($texto) : mb_strtolower($texto);
            if (!str_contains($textoNorm, $buscaNorm)) continue;
        }
        $itens[] = $item;
    }
    // Produtos que não são módulo do catálogo (base/créditos/serviço).
    foreach (pmstoreProdutosGenericos($db) as $produto) {
        $item = pmstoreItemGenerico($db, $produto, $painelId);
        $categorias[$item['categoria']] = true;
        foreach ($item['tags'] as $tag) $tagsTodas[$tag] = true;
        if (($filtros['somente_publicados'] ?? true)
                && (!$item['publicado'] || !$item['vigente'])) continue;
        if (!empty($filtros['categoria'])
                && $item['categoria'] !== (string)$filtros['categoria']) continue;
        if (!empty($filtros['tipo']) && $item['tipo'] !== (string)$filtros['tipo']
                && $item['produto_tipo'] !== (string)$filtros['tipo']) continue;
        if ($buscaNorm !== '') {
            $textoNorm = function_exists('painelDocsNormalizar')
                ? painelDocsNormalizar($item['nome'] . ' ' . $item['descricao']
                    . ' ' . $item['categoria'] . ' ' . $item['slug'])
                : mb_strtolower($item['nome'] . ' ' . $item['slug']);
            if (!str_contains($textoNorm, $buscaNorm)) continue;
        }
        $itens[] = $item;
    }
    $ordenacao = (string)($filtros['ordenacao'] ?? 'destaque');
    usort($itens, static function (array $a, array $b) use ($ordenacao): int {
        return match ($ordenacao) {
            'recentes' => strcmp($b['atualizado_em'], $a['atualizado_em']),
            'nome' => strcasecmp($a['nome'], $b['nome']),
            'avaliacao' => [$b['avaliacao_media'], $b['avaliacoes_total']]
                <=> [$a['avaliacao_media'], $a['avaliacoes_total']],
            'instalacoes' => $b['instalacoes'] <=> $a['instalacoes'],
            'preco_menor' => $a['preco_cents'] <=> $b['preco_cents'],
            'preco_maior' => $b['preco_cents'] <=> $a['preco_cents'],
            default => [$b['destaque'] ? 1 : 0, $b['instalacoes']]
                <=> [$a['destaque'] ? 1 : 0, $a['instalacoes']],
        };
    });
    $limite = max(1, min(500, (int)($filtros['limite'] ?? 200)));
    $categorias = array_keys($categorias);
    sort($categorias);
    $tagsTodas = array_keys($tagsTodas);
    sort($tagsTodas);
    return [
        'total' => count($itens),
        'itens' => array_slice($itens, 0, $limite),
        'categorias' => $categorias,
        'tags' => $tagsTodas,
        'painel_id' => $painelId,
    ];
}

/** Admin: preço/vitrine do produto (a sincronização não sobrescreve). */
function pmstoreSalvarProduto(LocalDbAdapter $db, string $slug,
                              array $dados, array $actor): array {
    $row = pmstoreModuloRow($db, $slug);
    if ($row === null) return ['ok' => false, 'erro' => 'Módulo não encontrado no catálogo.'];
    pmstoreGarantirProduto($db, $row);
    $atual = pmstoreProdutoRow($db, $slug) ?? [];
    $preco = isset($dados['preco_cents'])
        ? max(0, (int)$dados['preco_cents'])
        : (isset($dados['preco']) && is_numeric($dados['preco'])
            ? max(0, (int)round(((float)$dados['preco']) * 100))
            : (int)($atual['preco_cents'] ?? 0));
    $tipo = strtolower(trim((string)($dados['tipo'] ?? $atual['tipo'] ?? 'gratis')));
    if (!in_array($tipo, ['gratis', 'pro'], true)) $tipo = $preco > 0 ? 'pro' : 'gratis';
    if ($tipo === 'gratis') $preco = 0;
    $periodo = strtolower(trim((string)($dados['periodo'] ?? $atual['periodo'] ?? 'unico')));
    if (!in_array($periodo, ['unico', 'mensal', 'anual'], true)) $periodo = 'unico';
    $dias = isset($dados['dias_licenca'])
        ? max(0, min(3650, (int)$dados['dias_licenca']))
        : (int)($atual['dias_licenca'] ?? 0);
    if ($periodo === 'unico') $dias = 0;
    if ($dias === 0 && $periodo !== 'unico' && !isset($dados['dias_licenca'])) {
        $dias = $periodo === 'mensal' ? 30 : 365;
    }
    $publicado = isset($dados['publicado'])
        ? (!empty($dados['publicado']) ? 1 : 0)
        : (int)($atual['publicado'] ?? 1);
    $destaque = isset($dados['destaque'])
        ? (!empty($dados['destaque']) ? 1 : 0)
        : (int)($atual['destaque'] ?? 0);
    $tags = isset($dados['tags'])
        ? pmstoreTagsNormalizar($dados['tags'])
        : (json_decode((string)($atual['tags_json'] ?? '[]'), true) ?: []);
    $vendaPorCota = array_key_exists('venda_por_cota', $dados)
        ? (!empty($dados['venda_por_cota']) ? 1 : 0)
        : (int)($atual['venda_por_cota'] ?? 0);
    $cotaPreco = isset($dados['cota_preco_cents'])
        ? max(0, (int)$dados['cota_preco_cents'])
        : (isset($dados['cota_preco']) && is_numeric(str_replace(',', '.', (string)$dados['cota_preco']))
            ? max(0, (int)round(((float)str_replace(',', '.', (string)$dados['cota_preco'])) * 100))
            : (int)($atual['cota_preco_cents'] ?? 0));
    if ($vendaPorCota === 1 && $cotaPreco <= 0) $cotaPreco = $preco;
    frenteCDbExec($db,
        'UPDATE ext_pmstore_produtos SET tipo = ?, preco_cents = ?, periodo = ?,
            dias_licenca = ?, publicado = ?, destaque = ?, tags_json = ?,
            venda_por_cota = ?, cota_preco_cents = ?,
            origem = ?, updated_at = CURRENT_TIMESTAMP WHERE modulo_slug = ?',
        'sisiiissiiss',
        [$tipo, $preco, $periodo, $dias, $publicado, $destaque,
         (string)json_encode($tags, JSON_UNESCAPED_UNICODE),
         $vendaPorCota, $cotaPreco, 'admin', $slug]);
    if ($vendaPorCota === 1) pmstoreCotasRegistrarLegado($db, $slug, $actor);
    pmstoreAuditar($db, 'INFO', 'pmstore.produto_salvo',
        'PM Store: produto ' . $slug . ' salvo (' . $tipo . ', '
        . ($preco > 0 ? formatBRL($preco) : 'grátis') . ').',
        $actor, ['modulo' => $slug, 'tipo' => $tipo, 'preco_cents' => $preco]);
    $produto = pmstoreProdutoRow($db, $slug) ?? [];
    return ['ok' => true, 'produto' => $produto,
        'item' => pmstoreItemCatalogo($db, $row, $produto,
            pmstoreCompraDoModulo($db, $slug))];
}

/* =====================================================================
 * Detalhe com abas (manifesto + wiki)
 * ===================================================================== */

/**
 * Detalhe do produto com as abas prontas p/ a UI:
 * descricao | recursos | casos | configuracao | faq | changelog |
 * avaliacoes. Fonte: manifesto (ajuda/recursos/faq/changelog/
 * configSchema) + Wiki do módulo quando houver conteúdo.
 */
function pmstoreDetalhe(LocalDbAdapter $db, string $slug): ?array {
    $row = pmstoreModuloRow($db, $slug);
    if ($row === null) return null;
    $produto = pmstoreGarantirProduto($db, $row);
    $manifest = pmstoreManifesto($row);
    $loja = pmstoreLojaManifesto($manifest);
    $compra = pmstoreCompraDoModulo($db, $slug);
    $item = pmstoreItemCatalogo($db, $row, $produto, $compra);

    $wiki = function_exists('wikiArtigoModulo')
        ? wikiArtigoModulo($slug, $row) : null;
    $wikiManifesto = function_exists('wikiManifestoNormalizar')
        ? wikiManifestoNormalizar($row) : [];
    $ajuda = function_exists('moduleAjudaNormalizar')
        ? moduleAjudaNormalizar($row) : ['objetivo' => '', 'secoes' => []];

    $descricaoLonga = trim((string)($loja['descricao_longa']
        ?? $manifest['descricao_longa'] ?? $manifest['long_description'] ?? ''));
    if ($descricaoLonga === '') $descricaoLonga = trim((string)($wikiManifesto['resumo'] ?? ''));
    if ($descricaoLonga === '') $descricaoLonga = trim((string)($ajuda['objetivo'] ?? ''));
    if ($descricaoLonga === '') $descricaoLonga = (string)($wiki['resumo'] ?? $item['descricao']);

    $recursos = pmstoreItensNormalizar($loja['recursos'] ?? $manifest['recursos']
        ?? $manifest['features'] ?? $wikiManifesto['recursos'] ?? []);
    if ($recursos === [] && !empty($wiki['recursos'])) {
        $recursos = pmstoreItensNormalizar($wiki['recursos']);
    }
    if ($recursos === []) {
        foreach ((array)($ajuda['secoes'] ?? []) as $secao) {
            $recursos[] = ['titulo' => (string)$secao['titulo'],
                'texto' => implode(' ', array_map('strval', (array)$secao['itens']))];
        }
    }

    $casos = pmstoreCasosNormalizar($loja['casos'] ?? $manifest['casos']
        ?? $manifest['casos_uso'] ?? $wikiManifesto['casos'] ?? []);
    if ($casos === [] && !empty($wiki['casos'])) {
        $casos = pmstoreCasosNormalizar($wiki['casos']);
    }

    $configuracao = [];
    foreach ((array)($manifest['configSchema'] ?? []) as $campo) {
        if (!is_array($campo)) continue;
        $rotulo = trim((string)($campo['label'] ?? $campo['key'] ?? ''));
        if ($rotulo === '') continue;
        $configuracao[] = [
            'chave' => (string)($campo['key'] ?? ''),
            'titulo' => $rotulo,
            'texto' => trim((string)($campo['help'] ?? '')),
            'secao' => trim((string)($campo['section'] ?? '')),
            'tipo' => trim((string)($campo['type'] ?? 'text')),
        ];
    }
    if ($configuracao === [] && !empty($wiki['configuracoes'])) {
        foreach ((array)$wiki['configuracoes'] as $texto) {
            $configuracao[] = ['chave' => '', 'titulo' => (string)$texto,
                'texto' => '', 'secao' => '', 'tipo' => ''];
        }
    }

    $faq = pmstoreFaqNormalizar($loja['faq'] ?? $manifest['faq']
        ?? (is_array($manifest['wiki']['faq'] ?? null) ? $manifest['wiki']['faq'] : []));
    foreach ((array)($wikiManifesto['atencao'] ?? []) as $aviso) {
        $faq[] = ['pergunta' => 'O que preciso saber antes de usar?',
            'resposta' => (string)$aviso];
        break;
    }
    // FAQ automática honesta (derivada dos dados, sem inventar recurso).
    $compat = $item['compatibilidade'];
    $faq[] = ['pergunta' => 'Funciona neste servidor?',
        'resposta' => $compat['compativel']
            ? 'Sim. Requer PHP ' . $compat['min_php'] . '+'
                . ($compat['min_painel'] !== ''
                    ? ' e Painel v' . $compat['min_painel'] . '+' : '')
                . ' — este servidor está compatível.'
            : 'Ainda não: ' . $compat['motivo']];
    $faq[] = ['pergunta' => 'A licença vale p/ quantos servidores?',
        'resposta' => 'Um servidor: a compra fica vinculada ao ID deste Painel. '
            . 'P/ trocar de servidor, peça a transferência da licença.'];
    if (!empty($item['venda_por_cota'])) {
        $faq[] = ['pergunta' => 'Como funcionam as cotas de uso?',
            'resposta' => '1 cota instala e usa o módulo em 1 MapOS/base; '
                . '2 cotas, em 2 bases, e assim por diante. Desinstalar de '
                . 'uma base libera a cota p/ usar em outra. Saldo atual: '
                . (int)($item['cotas']['disponiveis'] ?? 0) . ' disponível(is), '
                . (int)($item['cotas']['em_uso'] ?? 0) . ' em uso.'];
    }
    if ($item['gratis']) {
        $faq[] = ['pergunta' => 'É grátis mesmo?',
            'resposta' => 'Sim. A compra gratuita gera a licença vinculada a este '
                . 'Painel e libera o download/instalação na hora.'];
    } else {
        $faq[] = ['pergunta' => 'Como pago?',
            'resposta' => 'A compra fica registrada como pagamento pendente e é '
                . 'confirmada manualmente pelo administrador. Confirmado o '
                . 'pagamento, a licença é gerada e o download libera.'];
    }

    $changelog = pmstoreChangelogNormalizar(
        $loja['changelog'] ?? $manifest['changelog'] ?? null,
        (string)($row['readme_md'] ?? ''));

    $dependencias = [];
    foreach ((array)($manifest['requiresModules'] ?? []) as $dep) {
        $depSlug = is_array($dep) ? (string)($dep['slug'] ?? '') : (string)$dep;
        $depSlug = strtolower(trim($depSlug));
        if ($depSlug === '') continue;
        $depRow = pmstoreModuloRow($db, $depSlug);
        $dependencias[] = [
            'slug' => $depSlug,
            'nome' => $depRow !== null && function_exists('moduleDisplayName')
                ? moduleDisplayName($depRow) : $depSlug,
            'no_catalogo' => $depRow !== null,
            'comprado' => pmstoreCompraDoModulo($db, $depSlug) !== null,
        ];
    }

    return [
        'item' => $item,
        'abas' => [
            'descricao' => [
                'curta' => $item['descricao'],
                'longa' => $descricaoLonga,
                'readme_md' => (string)($row['readme_md'] ?? ''),
                'onde' => (string)($wiki['onde'] ?? ''),
            ],
            'recursos' => $recursos,
            'casos' => $casos,
            'configuracao' => $configuracao,
            'faq' => $faq,
            'changelog' => $changelog,
            'avaliacoes' => pmstoreAvaliacoes($db, $slug),
        ],
        'dependencias' => $dependencias,
        'wiki' => $wiki ?? pmstoreWikiArtigo($row),
        'capturas' => pmstoreCapturasWiki($slug, $wiki),
        'compra' => $compra,
    ];
}

/* =====================================================================
 * Compra (grátis na hora; paga pendente até confirmação manual)
 * ===================================================================== */

/** Hash canônico do pacote: SHA-256 do mapa ordenado caminho=>hash. */
function pmstorePacoteHashArquivos(array $hashes): string {
    ksort($hashes);
    return hash('sha256', (string)json_encode($hashes, JSON_UNESCAPED_SLASHES));
}

/** Hash dos arquivos do pacote do catálogo ('' se pacote ausente). */
function pmstoreHashPacote(string $slug, ?string $caminho = null): string {
    $hashes = licencaHashesArquivos($caminho ?? licencaPacotePadrao($slug));
    unset($hashes[PMSTORE_VINCULO_ARQUIVO]);
    return $hashes === [] ? '' : pmstorePacoteHashArquivos($hashes);
}

/**
 * Gera (uma vez) a licença da compra confirmada, vinculada a este
 * Painel (1 servidor) + slug + hash do pacote. Retorna a chave UMA
 * vez quando acabou de gerar; depois só o prefixo (banco guarda hash).
 */
function pmstoreCompraGerarLicenca(LocalDbAdapter $db, array $compra,
                                  array $actor, array $opcoes = []): array {
    ensureLicencasSchema($db);
    if (!empty($compra['licenca_id'])) {
        $licenca = licencaPorId($db, (int)$compra['licenca_id']);
        return ['ok' => $licenca !== null, 'licenca' => $licenca, 'chave' => null,
            'ja_existia' => true];
    }
    $slug = (string)$compra['modulo_slug'];
    $dias = (int)($compra['dias_licenca'] ?? 0);
    $cliente = trim((string)($compra['cliente_nome'] ?? ''))
        ?: pmstoreActor($actor)['name'];
    $emitida = licencaEmitir($db, [
        'modulo_slug' => $slug,
        'modulo_nome' => (string)($compra['modulo_nome'] ?? $slug),
        'cliente_nome' => $cliente,
        'cliente_contato' => (string)($compra['cliente_contato'] ?? ''),
        'tipo' => $dias > 0 ? 'prazo' : 'vitalicia',
        'dias' => $dias > 0 ? $dias : 365,
        'max_servidores' => 1,
        'recursos' => ['pmstore'],
        'observacao' => 'PM Store compra #' . (int)$compra['id']
            . ' · painel ' . substr((string)$compra['painel_id'], 0, 8) . '…',
    ], pmstoreActor($actor));
    if (empty($emitida['ok'])) {
        return ['ok' => false, 'erro' => (string)($emitida['erro']
            ?? 'Não foi possível gerar a licença da compra.')];
    }
    $licenca = $emitida['licenca'];
    $pacoteHash = pmstoreHashPacote($slug, $opcoes['caminho_pacote'] ?? null);
    frenteCDbExec($db,
        'UPDATE ext_pmstore_compras SET licenca_id = ?, licenca_prefixo = ?,
            pacote_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
        'issi',
        [(int)$licenca['id'], (string)$licenca['chave_prefixo'],
         $pacoteHash !== '' ? $pacoteHash : (string)($compra['pacote_hash'] ?? ''),
         (int)$compra['id']]);
    pmstoreAuditar($db, 'SUCCESS', 'pmstore.licenca_gerada',
        'PM Store: licença gerada p/ ' . $slug . ' (compra #'
        . (int)$compra['id'] . ', chave ' . $licenca['chave_prefixo'] . '…).',
        $actor, ['modulo' => $slug, 'compra_id' => (int)$compra['id']]);
    return ['ok' => true, 'licenca' => $licenca,
        'chave' => (string)$emitida['chave'], 'ja_existia' => false];
}

/**
 * Compra o módulo p/ ESTE Painel (idempotente: compra vigente do
 * mesmo slug/painel é devolvida, sem duplicar; idempotency_key
 * também). Grátis confirma e gera a licença na hora. Pago nasce
 * 'pendente_pagamento' até pmstoreConfirmarPagamento() (admin).
 * Opções: cliente_nome, cliente_contato, idempotency_key, cfg,
 * caminho_pacote.
 */
function pmstoreComprar(LocalDbAdapter $db, string $slug,
                        array $actor, array $opcoes = []): array {
    ensurePmstoreSchema($db);
    $row = pmstoreModuloRow($db, $slug);
    if ($row === null) {
        return ['ok' => false, 'codigo' => 'nao_encontrado',
            'erro' => 'Módulo não encontrado no catálogo da PM Store.'];
    }
    $produto = pmstoreGarantirProduto($db, $row);
    if ((int)($produto['publicado'] ?? 1) !== 1 && empty($opcoes['ignorar_vitrine'])) {
        return ['ok' => false, 'codigo' => 'nao_publicado',
            'erro' => 'Este módulo não está à venda na PM Store no momento.'];
    }
    if (!pmstoreVigenciaOk($produto) && empty($opcoes['ignorar_vitrine'])) {
        return ['ok' => false, 'codigo' => 'fora_vigencia',
            'erro' => 'Este produto está fora do período de venda.'];
    }
    $painelId = painelIdUnico($db);
    $idem = trim((string)($opcoes['idempotency_key'] ?? ''));
    if ($idem !== '') {
        $existente = frenteCDbOne($db,
            'SELECT * FROM ext_pmstore_compras WHERE idempotency_key = ? LIMIT 1',
            's', [substr($idem, 0, 120)]);
        if ($existente !== null) {
            if ((string)$existente['modulo_slug'] !== $slug
                    || (string)$existente['painel_id'] !== $painelId) {
                return ['ok' => false, 'codigo' => 'idempotency_conflito',
                    'erro' => 'Chave de idempotência já usada em outra compra.'];
            }
            return ['ok' => true, 'compra' => $existente, 'ja_existia' => true,
                'chave' => null];
        }
    }
    // Cotas de uso: 1 crédito/cota = módulo em 1 MapOS/base. Comprar
    // de novo soma cotas (idempotency_key protege clique repetido).
    $vendaPorCota = (int)($produto['venda_por_cota'] ?? 0) === 1;
    $cotas = $vendaPorCota
        ? max(1, min(1000, (int)($opcoes['cotas'] ?? 1))) : 0;
    $cotaPreco = $vendaPorCota ? pmstoreCotaPrecoCents($produto) : 0;
    $vigente = $vendaPorCota ? null : pmstoreCompraDoModulo($db, $slug, $painelId);
    if ($vigente !== null) {
        // Virou grátis depois de pendente? Confirma sem nova compra.
        if ((string)$vigente['status'] === 'pendente_pagamento'
                && (int)($produto['preco_cents'] ?? 0) <= 0) {
            return pmstoreConfirmarPagamento($db, (int)$vigente['id'], $actor,
                array_merge($opcoes, ['metodo' => 'gratis']));
        }
        return ['ok' => true, 'compra' => $vigente, 'ja_existia' => true,
            'chave' => null];
    }
    $preco = $vendaPorCota ? $cotaPreco * $cotas
        : (int)($produto['preco_cents'] ?? 0);
    $gratis = $preco <= 0
        || (!$vendaPorCota && (string)($produto['tipo'] ?? 'gratis') === 'gratis');
    $nome = function_exists('moduleDisplayName')
        ? moduleDisplayName($row) : (string)($row['name'] ?? $slug);
    frenteCDbExec($db,
        'INSERT INTO ext_pmstore_compras (modulo_slug, modulo_nome,
            modulo_versao, painel_id, cliente_nome, cliente_contato, tipo,
            preco_cents, moeda, periodo, dias_licenca, status,
            pagamento_status, pacote_hash, idempotency_key, comprada_em,
            criada_por, cotas, cota_preco_cents)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'sssssssississssssii',
        [$slug, $nome, (string)($row['version'] ?? ''), $painelId,
         trim((string)($opcoes['cliente_nome'] ?? '')) ?: pmstoreActor($actor)['name'],
         trim((string)($opcoes['cliente_contato'] ?? ''))
            ?: pmstoreActor($actor)['email'],
         $gratis ? 'gratis' : 'pro', $gratis ? 0 : $preco,
         (string)($produto['moeda'] ?? 'BRL'),
         (string)($produto['periodo'] ?? 'unico'),
         (int)($produto['dias_licenca'] ?? 0),
         $gratis ? 'confirmada' : 'pendente_pagamento',
         $gratis ? 'gratis' : 'pendente',
         pmstoreHashPacote($slug, $opcoes['caminho_pacote'] ?? null),
         $idem !== '' ? substr($idem, 0, 120) : null,
         licencaAgoraUtc(), pmstoreActor($actor)['name'], $cotas, $cotaPreco]);
    $compra = pmstoreCompraPorId($db, $db->lastInsertId());
    pmstoreAuditar($db, $gratis ? 'SUCCESS' : 'INFO', 'pmstore.compra',
        'PM Store: compra #' . (int)$compra['id'] . ' de ' . $slug . ' ('
        . ($cotas > 0 ? $cotas . ' cota(s) de uso, ' : '')
        . ($gratis ? 'grátis, confirmada' : formatBRL($preco)
            . ', pagamento pendente') . ').',
        $actor, ['modulo' => $slug, 'compra_id' => (int)$compra['id'],
            'preco_cents' => (int)$compra['preco_cents'], 'cotas' => $cotas]);
    if (!$gratis) {
        return ['ok' => true, 'compra' => $compra, 'ja_existia' => false,
            'chave' => null,
            'mensagem' => 'Compra registrada. '
                . ($cotas > 0 ? 'As cotas entram no saldo quando o pagamento '
                    . 'for confirmado pelo administrador.'
                    : 'O download libera quando o pagamento for confirmado '
                    . 'pelo administrador.')];
    }
    frenteCDbExec($db,
        'UPDATE ext_pmstore_compras SET confirmada_em = ?,
            updated_at = CURRENT_TIMESTAMP WHERE id = ?',
        'si', [licencaAgoraUtc(), (int)$compra['id']]);
    $entrega = pmstoreEntregarCompra($db,
        pmstoreCompraPorId($db, (int)$compra['id']) ?? $compra, $actor, $opcoes);
    if (empty($entrega['ok'])) return ['ok' => false,
        'erro' => (string)($entrega['erro'] ?? 'Falha ao entregar a compra.')];
    return ['ok' => true,
        'compra' => pmstoreCompraPorId($db, (int)$compra['id']),
        'ja_existia' => false, 'chave' => $entrega['chave'] ?? null,
        'licenca' => $entrega['licenca'] ?? null,
        'cotas_resumo' => $cotas > 0 ? pmstoreCotasResumo($db, $slug) : null,
        'mensagem' => $entrega['mensagem'] ?? 'Compra confirmada.'];
}

/**
 * Confirma o pagamento manualmente (admin; sem gateway). Idempotente:
 * confirmar de novo não gera outra licença nem outra compra.
 * Opções: metodo, referencia, cfg, caminho_pacote.
 */
function pmstoreConfirmarPagamento(LocalDbAdapter $db, int $compraId,
                                   array $actor, array $opcoes = []): array {
    $compra = pmstoreCompraPorId($db, $compraId);
    if ($compra === null) {
        return ['ok' => false, 'codigo' => 'nao_encontrada',
            'erro' => 'Compra não encontrada.'];
    }
    if (in_array((string)$compra['status'], ['cancelada', 'revogada'], true)) {
        return ['ok' => false, 'codigo' => (string)$compra['status'],
            'erro' => 'Compra ' . $compra['status'] . ' não pode ser confirmada.'];
    }
    $jaConfirmada = in_array((string)$compra['status'],
        ['confirmada', 'instalada'], true);
    if (!$jaConfirmada) {
        frenteCDbExec($db,
            "UPDATE ext_pmstore_compras SET status = 'confirmada',
                pagamento_status = ?, pagamento_metodo = ?,
                pagamento_referencia = ?, confirmada_em = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?",
            'ssssi',
            [(int)$compra['preco_cents'] > 0 ? 'confirmado' : 'gratis',
             substr(trim((string)($opcoes['metodo'] ?? 'manual')), 0, 60),
             substr(trim((string)($opcoes['referencia'] ?? '')), 0, 180),
             licencaAgoraUtc(), $compraId]);
        $compra = pmstoreCompraPorId($db, $compraId) ?? $compra;
        pmstoreAuditar($db, 'SUCCESS', 'pmstore.pagamento_confirmado',
            'PM Store: pagamento da compra #' . $compraId . ' (' 
            . $compra['modulo_slug'] . ', '
            . formatBRL((int)$compra['preco_cents'])
            . ') confirmado manualmente.',
            $actor, ['modulo' => (string)$compra['modulo_slug'],
                'compra_id' => $compraId]);
    }
    $entrega = pmstoreEntregarCompra($db,
        pmstoreCompraPorId($db, $compraId) ?? $compra, $actor, $opcoes);
    if (empty($entrega['ok'])) {
        return ['ok' => false, 'compra' => pmstoreCompraPorId($db, $compraId),
            'codigo' => $entrega['codigo'] ?? 'entrega',
            'erro' => (string)($entrega['erro']
                ?? 'Pagamento confirmado, mas a entrega falhou. Tente confirmar de novo.')];
    }
    return ['ok' => true, 'compra' => pmstoreCompraPorId($db, $compraId),
        'ja_existia' => $jaConfirmada, 'chave' => $entrega['chave'] ?? null,
        'licenca' => $entrega['licenca'] ?? null,
        'mensagem' => $entrega['mensagem'] ?? 'Compra confirmada.'];
}

/** Cancela compra ainda pendente (confirmada/instalada usa revogar). */
function pmstoreCancelarCompra(LocalDbAdapter $db, int $compraId,
                               array $actor, string $motivo = ''): array {
    $compra = pmstoreCompraPorId($db, $compraId);
    if ($compra === null) return ['ok' => false, 'erro' => 'Compra não encontrada.'];
    if ((string)$compra['status'] === 'cancelada') {
        return ['ok' => true, 'compra' => $compra, 'ja_existia' => true];
    }
    if ((string)$compra['status'] !== 'pendente_pagamento') {
        return ['ok' => false, 'codigo' => 'ja_confirmada',
            'erro' => 'Compra já confirmada: use revogar, não cancelar.'];
    }
    frenteCDbExec($db,
        "UPDATE ext_pmstore_compras SET status = 'cancelada',
            pagamento_status = 'cancelado', cancelada_em = ?,
            revogada_motivo = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
        'ssi', [licencaAgoraUtc(), substr($motivo, 0, 255), $compraId]);
    pmstoreAuditar($db, 'WARN', 'pmstore.compra_cancelada',
        'PM Store: compra #' . $compraId . ' (' . $compra['modulo_slug']
        . ') cancelada' . ($motivo !== '' ? ' — ' . $motivo : '') . '.',
        $actor, ['modulo' => (string)$compra['modulo_slug'],
            'compra_id' => $compraId]);
    return ['ok' => true, 'compra' => pmstoreCompraPorId($db, $compraId)];
}

/**
 * Revoga a compra e a licença dela (download/importação/vínculo
 * passam a ser recusados). Idempotente.
 */
function pmstoreRevogarCompra(LocalDbAdapter $db, int $compraId,
                              array $actor, string $motivo = ''): array {
    $compra = pmstoreCompraPorId($db, $compraId);
    if ($compra === null) return ['ok' => false, 'erro' => 'Compra não encontrada.'];
    if ((string)$compra['status'] === 'revogada') {
        return ['ok' => true, 'compra' => $compra, 'ja_existia' => true];
    }
    if (!empty($compra['licenca_id'])) {
        // Licença compartilhada entre compras de cotas: só revoga
        // quando nenhuma outra compra confirmada a usa.
        $outras = frenteCDbOne($db,
            "SELECT COUNT(*) AS total FROM ext_pmstore_compras
             WHERE licenca_id = ? AND id <> ?
               AND status IN ('confirmada', 'instalada')",
            'ii', [(int)$compra['licenca_id'], $compraId]);
        if ((int)($outras['total'] ?? 0) === 0) {
            licencaRevogar($db, (int)$compra['licenca_id'],
                pmstoreActor($actor), $motivo !== '' ? $motivo : 'PM Store');
        }
    }
    // Cotas entregues saem do saldo (uso já instalado não é arrancado;
    // saldo pode ficar negativo e bloqueia instalação nova).
    if ((int)($compra['cotas'] ?? 0) > 0 && !empty($compra['entregue_em'])) {
        pmstoreCotasMovimento($db, (string)$compra['modulo_slug'],
            -(int)$compra['cotas'], 'revogacao', $actor,
            'Compra #' . $compraId . ' revogada'
            . ($motivo !== '' ? ' — ' . $motivo : ''),
            'pmstore-cotas-revoga-' . $compraId, $compraId);
    }
    frenteCDbExec($db,
        "UPDATE ext_pmstore_compras SET status = 'revogada',
            revogada_em = ?, revogada_motivo = ?,
            updated_at = CURRENT_TIMESTAMP WHERE id = ?",
        'ssi', [licencaAgoraUtc(), substr($motivo, 0, 255), $compraId]);
    pmstoreAuditar($db, 'WARN', 'pmstore.compra_revogada',
        'PM Store: compra #' . $compraId . ' (' . $compra['modulo_slug']
        . ') revogada' . ($motivo !== '' ? ' — ' . $motivo : '') . '.',
        $actor, ['modulo' => (string)$compra['modulo_slug'],
            'compra_id' => $compraId]);
    return ['ok' => true, 'compra' => pmstoreCompraPorId($db, $compraId)];
}

/** Compras (recentes no topo). Filtros: status, slug, limite. */
function pmstoreCompras(LocalDbAdapter $db, array $filtros = []): array {
    ensurePmstoreSchema($db);
    $where = [];
    $params = [];
    $types = '';
    if (!empty($filtros['status'])) {
        $where[] = 'status = ?';
        $params[] = (string)$filtros['status'];
        $types .= 's';
    }
    if (!empty($filtros['slug'])) {
        $where[] = 'modulo_slug = ?';
        $params[] = (string)$filtros['slug'];
        $types .= 's';
    }
    if (empty($filtros['todas'])) {
        $where[] = 'painel_id = ?';
        $params[] = painelIdUnico($db);
        $types .= 's';
    }
    $params[] = max(1, min(500, (int)($filtros['limite'] ?? 100)));
    $types .= 'i';
    return frenteCDbAll($db,
        'SELECT * FROM ext_pmstore_compras'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY id DESC LIMIT ?',
        $types, $params);
}

/* =====================================================================
 * Download vinculado + verificação do vínculo
 * ===================================================================== */

/**
 * Gera o ZIP do pacote do catálogo com pmstore-vinculo.json assinado
 * (Ed25519 reaproveitando as chaves de licenças; HMAC só no fallback
 * sem sodium). Exige compra confirmada/instalada deste Painel e
 * licença válida. Opções: caminho_pacote (origem), destino (arquivo
 * final; padrão storage/pmstore-downloads/, a UI apaga após enviar),
 * cfg. Retorna caminho/nome/hash p/ a UI transmitir o arquivo.
 */
function pmstoreBaixarZipVinculado(LocalDbAdapter $db, string $slug,
                                  array $actor, array $opcoes = []): array {
    ensurePmstoreSchema($db);
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'codigo' => 'sem_zip',
            'erro' => 'Extensão zip do PHP indisponível neste servidor.'];
    }
    $row = pmstoreModuloRow($db, $slug);
    if ($row === null) {
        return ['ok' => false, 'codigo' => 'nao_encontrado',
            'erro' => 'Módulo não encontrado no catálogo da PM Store.'];
    }
    $compra = pmstoreCompraDoModulo($db, $slug);
    if ($compra === null
            || !in_array((string)$compra['status'], ['confirmada', 'instalada'], true)) {
        return ['ok' => false, 'codigo' => 'sem_compra_confirmada',
            'erro' => $compra !== null
                ? 'Pagamento ainda pendente: o download libera após a confirmação.'
                : 'Compre o módulo na PM Store p/ baixar o pacote vinculado.'];
    }
    if (empty($compra['licenca_id'])) {
        $lic = pmstoreCompraGerarLicenca($db, $compra, $actor, $opcoes);
        if (empty($lic['ok'])) {
            return ['ok' => false, 'codigo' => 'licenca',
                'erro' => (string)($lic['erro'] ?? 'Falha ao gerar a licença.')];
        }
        $compra = pmstoreCompraPorId($db, (int)$compra['id']) ?? $compra;
    }
    $licenca = licencaPorId($db, (int)$compra['licenca_id']);
    $estadoLic = $licenca !== null ? licencaEstadoResumo($licenca) : 'revogada';
    if ($estadoLic !== 'ativa') {
        return ['ok' => false, 'codigo' => 'licenca_' . $estadoLic,
            'erro' => $estadoLic === 'revogada'
                ? 'Licença revogada. Fale com quem vendeu o módulo.'
                : 'Licença vencida em ' . licencaDataBr($licenca['vence_em'] ?? null)
                    . '. Renove p/ baixar de novo.'];
    }
    $origem = (string)($opcoes['caminho_pacote'] ?? licencaPacotePadrao($slug));
    if (!is_file($origem)) {
        return ['ok' => false, 'codigo' => 'sem_pacote',
            'erro' => 'Pacote do módulo não encontrado no catálogo. '
                . 'Reimporte o módulo e tente de novo.'];
    }
    $hashes = licencaHashesArquivos($origem);
    unset($hashes[PMSTORE_VINCULO_ARQUIVO]);
    if ($hashes === []) {
        return ['ok' => false, 'codigo' => 'pacote_vazio',
            'erro' => 'Pacote do módulo está vazio ou ilegível.'];
    }
    $pacoteHash = pmstorePacoteHashArquivos($hashes);
    $painelId = painelIdUnico($db);
    $versao = (string)($row['version'] ?? '');
    $claims = [
        'tipo' => 'pmstore-vinculo',
        'formato' => PMSTORE_VINCULO_FORMATO,
        'painel_id' => $painelId,
        'slug' => $slug,
        'versao' => $versao,
        'compra_id' => (int)$compra['id'],
        'lic' => (int)$licenca['id'],
        'pacote_hash' => $pacoteHash,
        'iat' => time(),
    ];
    $assinado = licencaTokenAssinar($db, $claims, $opcoes['cfg'] ?? null);
    if (empty($assinado['ok'])) {
        return ['ok' => false, 'codigo' => 'assinatura',
            'erro' => (string)($assinado['erro'] ?? 'Falha ao assinar o vínculo.')];
    }
    $vinculo = [
        'formato' => PMSTORE_VINCULO_FORMATO,
        'painel_id' => $painelId,
        'slug' => $slug,
        'versao' => $versao,
        'compra_id' => (int)$compra['id'],
        'licenca_id' => (int)$licenca['id'],
        'licenca_prefixo' => (string)$licenca['chave_prefixo'],
        'pacote_hash' => $pacoteHash,
        'arquivos' => $hashes,
        'emitido_em' => licencaAgoraUtc(),
        'token_alg' => (string)$assinado['alg'],
        'token' => (string)$assinado['token'],
    ];

    $destino = trim((string)($opcoes['destino'] ?? ''));
    if ($destino === '') {
        $dir = dirname(__DIR__) . '/storage/pmstore-downloads';
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        $destino = $dir . '/' . $slug . '-' . bin2hex(random_bytes(6)) . '.zip';
    } elseif (!is_dir(dirname($destino))) {
        @mkdir(dirname($destino), 0750, true);
    }
    $src = new ZipArchive();
    if ($src->open($origem) !== true) {
        return ['ok' => false, 'codigo' => 'pacote_ilegivel',
            'erro' => 'Não foi possível abrir o pacote do módulo.'];
    }
    $dst = new ZipArchive();
    if ($dst->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        $src->close();
        return ['ok' => false, 'codigo' => 'destino',
            'erro' => 'Não foi possível gerar o ZIP de download.'];
    }
    for ($i = 0; $i < $src->numFiles; $i++) {
        $nome = str_replace('\\', '/', (string)$src->getNameIndex($i));
        if ($nome === '' || $nome === PMSTORE_VINCULO_ARQUIVO
                || str_starts_with($nome, '__MACOSX/')
                || str_ends_with($nome, '.DS_Store')) {
            continue;
        }
        $conteudo = $src->getFromIndex($i);
        if ($conteudo !== false) $dst->addFromString($nome, $conteudo);
    }
    $src->close();
    $dst->addFromString(PMSTORE_VINCULO_ARQUIVO,
        (string)json_encode($vinculo,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    $dst->close();

    $zipHash = (string)@hash_file('sha256', $destino);
    frenteCDbExec($db,
        'INSERT INTO ext_pmstore_downloads (compra_id, modulo_slug,
            modulo_versao, painel_id, licenca_id, pacote_hash, zip_hash,
            baixado_por, baixado_em)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'isssissss',
        [(int)$compra['id'], $slug, $versao, $painelId, (int)$licenca['id'],
         $pacoteHash, $zipHash, pmstoreActor($actor)['name'], licencaAgoraUtc()]);
    if ((string)($compra['pacote_hash'] ?? '') !== $pacoteHash) {
        frenteCDbExec($db,
            'UPDATE ext_pmstore_compras SET pacote_hash = ?, modulo_versao = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'ssi', [$pacoteHash, $versao, (int)$compra['id']]);
    }
    pmstoreAuditar($db, 'INFO', 'pmstore.download',
        'PM Store: ZIP vinculado de ' . $slug . ' v' . $versao
        . ' gerado (compra #' . (int)$compra['id'] . ').',
        $actor, ['modulo' => $slug, 'compra_id' => (int)$compra['id']]);
    $resumo = $vinculo;
    unset($resumo['token'], $resumo['arquivos']);
    return [
        'ok' => true,
        'arquivo' => $destino,
        'nome_download' => $slug . '-v' . $versao . '-pmstore.zip',
        'bytes' => (int)@filesize($destino),
        'zip_hash' => $zipHash,
        'pacote_hash' => $pacoteHash,
        'vinculo' => $resumo,
        'compra' => pmstoreCompraPorId($db, (int)$compra['id']),
    ];
}

/**
 * Confere o vínculo de um ZIP baixado da PM Store. Recusa: sem
 * vínculo, assinatura inválida/adulterada, outro painel_id, outro
 * slug (quando esperado), arquivo editado/faltando/extra, compra ou
 * licença revogada/vencida. Opções: painel_id (esperado; padrão o
 * deste Painel), slug (esperado), cfg.
 */
function pmstoreVerificarVinculo(LocalDbAdapter $db, string $caminhoZip,
                                 array $opcoes = []): array {
    ensurePmstoreSchema($db);
    $falha = static fn(string $codigo, string $erro, array $extra = []): array =>
        array_merge(['ok' => false, 'codigo' => $codigo, 'erro' => $erro], $extra);
    if (!is_file($caminhoZip) || !class_exists('ZipArchive')) {
        return $falha('sem_pacote', 'Pacote não encontrado p/ conferir o vínculo.');
    }
    $zip = new ZipArchive();
    if ($zip->open($caminhoZip) !== true) {
        return $falha('pacote_ilegivel', 'Não foi possível abrir o pacote.');
    }
    $vinculoRaw = $zip->getFromName(PMSTORE_VINCULO_ARQUIVO);
    $zip->close();
    if ($vinculoRaw === false) {
        return $falha('sem_vinculo',
            'Pacote sem vínculo da PM Store. Baixe o ZIP pela loja deste Painel.');
    }
    $vinculo = json_decode((string)$vinculoRaw, true);
    if (!is_array($vinculo)
            || (string)($vinculo['formato'] ?? '') !== PMSTORE_VINCULO_FORMATO) {
        return $falha('sem_vinculo', 'Arquivo de vínculo inválido.');
    }
    $claims = licencaTokenVerificar($db, (string)($vinculo['token'] ?? ''),
        $opcoes['cfg'] ?? null);
    if ($claims === null || (string)($claims['tipo'] ?? '') !== 'pmstore-vinculo') {
        return $falha('assinatura_invalida',
            'Assinatura do vínculo inválida. Baixe o pacote de novo pela PM Store.');
    }
    // JSON e claims assinadas têm que dizer a mesma coisa.
    foreach (['painel_id', 'slug', 'versao', 'pacote_hash'] as $campo) {
        if (!hash_equals((string)($claims[$campo] ?? ''),
                (string)($vinculo[$campo] ?? ''))) {
            return $falha('assinatura_invalida',
                'Vínculo adulterado (' . $campo . '). Baixe o pacote de novo.');
        }
    }
    if ((int)($claims['lic'] ?? 0) !== (int)($vinculo['licenca_id'] ?? 0)
            || (int)($claims['compra_id'] ?? 0) !== (int)($vinculo['compra_id'] ?? 0)) {
        return $falha('assinatura_invalida',
            'Vínculo adulterado (licença/compra). Baixe o pacote de novo.');
    }
    $painelEsperado = strtolower(trim((string)($opcoes['painel_id']
        ?? painelIdUnico($db))));
    if (!hash_equals($painelEsperado,
            strtolower((string)$vinculo['painel_id']))) {
        return $falha('outro_painel',
            'Este pacote foi comprado p/ outro Painel. '
            . 'Compre/baixe pela PM Store deste servidor.');
    }
    $slugEsperado = strtolower(trim((string)($opcoes['slug'] ?? '')));
    if ($slugEsperado !== '' && $slugEsperado !== (string)$vinculo['slug']) {
        return $falha('outro_modulo',
            'Este pacote é de outro módulo (' . $vinculo['slug'] . ').');
    }
    $hashes = licencaHashesArquivos($caminhoZip);
    unset($hashes[PMSTORE_VINCULO_ARQUIVO]);
    $esperados = is_array($vinculo['arquivos'] ?? null) ? $vinculo['arquivos'] : [];
    ksort($esperados);
    if (!hash_equals((string)$vinculo['pacote_hash'],
            pmstorePacoteHashArquivos($esperados))) {
        return $falha('pacote_alterado',
            'Lista de arquivos do vínculo não confere com o hash assinado.');
    }
    $alterados = [];
    foreach ($esperados as $rel => $hash) {
        if (!isset($hashes[$rel]) || !hash_equals((string)$hash, $hashes[$rel])) {
            $alterados[] = (string)$rel;
        }
    }
    foreach ($hashes as $rel => $hash) {
        if (!isset($esperados[$rel])) $alterados[] = (string)$rel;
    }
    if ($alterados !== []) {
        return $falha('pacote_alterado',
            'Arquivo do pacote foi alterado. Baixe o original pela PM Store.',
            ['alterados' => $alterados]);
    }
    $compra = !empty($vinculo['compra_id'])
        ? pmstoreCompraPorId($db, (int)$vinculo['compra_id']) : null;
    if ($compra !== null
            && in_array((string)$compra['status'], ['cancelada', 'revogada'], true)) {
        return $falha('revogada',
            'Compra ' . $compra['status'] . '. Este pacote não pode ser usado.');
    }
    if (!empty($vinculo['licenca_id'])) {
        $licenca = licencaPorId($db, (int)$vinculo['licenca_id']);
        if ($licenca !== null) {
            $estado = licencaEstadoResumo($licenca);
            if ($estado !== 'ativa') {
                return $falha('licenca_' . $estado,
                    $estado === 'revogada'
                        ? 'Licença revogada. Este pacote não pode ser usado.'
                        : 'Licença vencida em '
                            . licencaDataBr($licenca['vence_em'] ?? null) . '.');
            }
        }
    }
    $resumo = $vinculo;
    unset($resumo['token'], $resumo['arquivos']);
    return ['ok' => true, 'codigo' => 'ok', 'vinculo' => $resumo,
        'compra' => $compra, 'arquivos' => count($esperados)];
}

/* =====================================================================
 * Importar direto (ativa licença + marca instalada; bases = fluxo atual)
 * ===================================================================== */

/**
 * Importação direta da PM Store: exige compra confirmada, ativa a
 * licença NESTE servidor (1 servidor, token assinado), registra
 * aceitação + integridade do pacote, marca a compra como instalada
 * e devolve os dados p/ a UI abrir o fluxo existente de instalar
 * nas bases (modal Instalar/Associar) — nada é implantado aqui.
 * Idempotente. Opções: cfg, caminho_pacote, aceitar_contrato.
 */
function pmstoreImportarDireto(LocalDbAdapter $db, string $slug,
                               array $actor, array $opcoes = []): array {
    ensurePmstoreSchema($db);
    $row = pmstoreModuloRow($db, $slug);
    if ($row === null) {
        return ['ok' => false, 'codigo' => 'nao_encontrado',
            'erro' => 'Módulo não encontrado no catálogo da PM Store.'];
    }
    $compra = pmstoreCompraDoModulo($db, $slug);
    if ($compra === null
            || !in_array((string)$compra['status'], ['confirmada', 'instalada'], true)) {
        return ['ok' => false, 'codigo' => 'sem_compra_confirmada',
            'erro' => $compra !== null
                ? 'Pagamento ainda pendente: a importação libera após a confirmação.'
                : 'Compre o módulo na PM Store antes de importar.'];
    }
    if (empty($compra['licenca_id'])) {
        $lic = pmstoreCompraGerarLicenca($db, $compra, $actor, $opcoes);
        if (empty($lic['ok'])) {
            return ['ok' => false,
                'erro' => (string)($lic['erro'] ?? 'Falha ao gerar a licença.')];
        }
        $compra = pmstoreCompraPorId($db, (int)$compra['id']) ?? $compra;
    }
    $licenca = licencaPorId($db, (int)$compra['licenca_id']);
    if ($licenca === null) {
        return ['ok' => false, 'codigo' => 'sem_licenca',
            'erro' => 'Licença da compra não encontrada.'];
    }
    $ativ = licencaAtivarLocal($db, $licenca, pmstoreActor($actor), [
        'slug' => $slug,
        'cfg' => $opcoes['cfg'] ?? null,
    ]);
    if (empty($ativ['ok'])) {
        return ['ok' => false, 'codigo' => (string)($ativ['codigo'] ?? 'ativacao'),
            'erro' => (string)($ativ['erro'] ?? 'Não foi possível ativar a licença.')];
    }
    // Aceitação do contrato + conferência dos arquivos do pacote.
    licencaAposAtivar($db, $ativ, pmstoreActor($actor), [
        'aceitar_contrato' => $opcoes['aceitar_contrato'] ?? true,
        'modulo_versao' => (string)($row['version'] ?? ''),
    ]);
    $caminhoPacote = (string)($opcoes['caminho_pacote'] ?? licencaPacotePadrao($slug));
    if (is_file($caminhoPacote)) {
        licencaRegistrarIntegridade($db, $slug, pmstoreActor($actor), $caminhoPacote);
        try { cofrePacotesGuardar($db, $slug, (string)($row['name'] ?? $slug), (string)($row['version'] ?? ''), $caminhoPacote, 'pmstore', pmstoreActor($actor)); } catch (Throwable $e) {}
    }
    $jaInstalada = (string)$compra['status'] === 'instalada'
        && (string)($compra['modulo_versao'] ?? '') === (string)($row['version'] ?? '');
    if (!$jaInstalada) {
        frenteCDbExec($db,
            "UPDATE ext_pmstore_compras SET status = 'instalada',
                instalada_em = ?, pacote_hash = ?, modulo_versao = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?",
            'sssi',
            [licencaAgoraUtc(),
             pmstoreHashPacote($slug, $opcoes['caminho_pacote'] ?? null)
                ?: (string)($compra['pacote_hash'] ?? ''),
             (string)($row['version'] ?? $compra['modulo_versao'] ?? ''),
             (int)$compra['id']]);
    }
    $bases = [];
    try {
        $bases = frenteCDbAll($db,
            'SELECT installation_id, installed_version, status
             FROM ext_module_deployments WHERE module_id = ?
             ORDER BY installation_id ASC',
            'i', [(int)$row['id']]);
    } catch (Throwable $e) {
    }
    pmstoreAuditar($db, 'SUCCESS', 'pmstore.importado',
        'PM Store: ' . $slug . ' importado direto (licença ativada neste '
        . 'Painel, compra #' . (int)$compra['id'] . ').',
        $actor, ['modulo' => $slug, 'compra_id' => (int)$compra['id']]);
    return [
        'ok' => true,
        'ja_instalada' => $jaInstalada,
        'compra' => pmstoreCompraPorId($db, (int)$compra['id']),
        'modulo' => [
            'id' => (int)$row['id'], 'slug' => $slug,
            'nome' => function_exists('moduleDisplayName')
                ? moduleDisplayName($row) : (string)($row['name'] ?? $slug),
            'versao' => (string)($row['version'] ?? ''),
        ],
        'licenca_estado' => licencaModuloEstado($db, $slug, [
            'cfg' => $opcoes['cfg'] ?? null,
            'caminho_arquivos' => $caminhoPacote,
        ]),
        'bases' => $bases,
        // Instalação nas bases continua no fluxo existente da UI.
        'proximo_passo' => [
            'acao' => 'instalar_nas_bases',
            'module_id' => (int)$row['id'],
            'slug' => $slug,
            'mensagem' => 'Licença ativa. Agora escolha as bases no modal '
                . 'Instalar / Associar p/ implantar o módulo.',
        ],
    ];
}

/* =====================================================================
 * Avaliações
 * ===================================================================== */

/** Avaliações aprovadas + resumo (média/distribuição) p/ a aba. */
function pmstoreAvaliacoes(LocalDbAdapter $db, string $slug,
                           int $limite = 50): array {
    ensurePmstoreSchema($db);
    $itens = frenteCDbAll($db,
        "SELECT id, modulo_slug, autor_nome, nota, titulo, texto, created_at
         FROM ext_pmstore_avaliacoes
         WHERE modulo_slug = ? AND status = 'aprovada'
         ORDER BY id DESC LIMIT ?",
        'si', [$slug, max(1, min(200, $limite))]);
    $dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    $soma = 0;
    foreach (frenteCDbAll($db,
            "SELECT nota, COUNT(*) AS total FROM ext_pmstore_avaliacoes
             WHERE modulo_slug = ? AND status = 'aprovada' GROUP BY nota",
            's', [$slug]) as $linha) {
        $nota = max(1, min(5, (int)$linha['nota']));
        $dist[$nota] = (int)$linha['total'];
        $soma += $nota * (int)$linha['total'];
    }
    $total = array_sum($dist);
    return [
        'total' => $total,
        'media' => $total > 0 ? round($soma / $total, 1) : 0.0,
        'distribuicao' => $dist,
        'itens' => $itens,
    ];
}

/**
 * Avalia o módulo (1 por autor neste Painel; avaliar de novo edita).
 * Exige compra confirmada/instalada deste Painel (ou admin).
 * $dados: nota (1-5), titulo, texto.
 */
function pmstoreAvaliar(LocalDbAdapter $db, string $slug, array $actor,
                        array $dados): array {
    ensurePmstoreSchema($db);
    if (pmstoreModuloRow($db, $slug) === null) {
        return ['ok' => false, 'erro' => 'Módulo não encontrado no catálogo.'];
    }
    $nota = (int)($dados['nota'] ?? 0);
    if ($nota < 1 || $nota > 5) {
        return ['ok' => false, 'codigo' => 'nota_invalida',
            'erro' => 'Informe uma nota de 1 a 5.'];
    }
    $ator = pmstoreActor($actor);
    $compra = pmstoreCompraDoModulo($db, $slug);
    $podeAvaliar = $compra !== null
        && in_array((string)$compra['status'], ['confirmada', 'instalada'], true);
    if (!$podeAvaliar && !in_array($ator['role'], ['super_admin', 'admin'], true)) {
        return ['ok' => false, 'codigo' => 'sem_compra',
            'erro' => 'Compre/instale o módulo antes de avaliar.'];
    }
    $painelId = painelIdUnico($db);
    $titulo = mb_substr(trim((string)($dados['titulo'] ?? '')), 0, 180);
    $texto = mb_substr(trim((string)($dados['texto'] ?? '')), 0, 2000);
    $existente = frenteCDbOne($db,
        'SELECT id FROM ext_pmstore_avaliacoes
         WHERE modulo_slug = ? AND painel_id = ? AND autor_email = ? LIMIT 1',
        'sss', [$slug, $painelId, $ator['email']]);
    if ($existente !== null) {
        frenteCDbExec($db,
            'UPDATE ext_pmstore_avaliacoes SET autor_nome = ?, nota = ?,
                titulo = ?, texto = ?, status = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?',
            'sisssi', [$ator['name'], $nota, $titulo, $texto, 'aprovada',
                (int)$existente['id']]);
        $id = (int)$existente['id'];
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_pmstore_avaliacoes (modulo_slug, painel_id,
                autor_nome, autor_email, nota, titulo, texto, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            'ssssisss', [$slug, $painelId, $ator['name'], $ator['email'],
                $nota, $titulo, $texto, 'aprovada']);
        $id = $db->lastInsertId();
    }
    pmstoreAuditar($db, 'INFO', 'pmstore.avaliacao',
        'PM Store: avaliação ' . $nota . '/5 p/ ' . $slug . '.',
        $actor, ['modulo' => $slug, 'nota' => $nota]);
    return ['ok' => true, 'avaliacao_id' => $id,
        'resumo' => pmstoreAvaliacoes($db, $slug)];
}

/** Moderação de avaliação (admin): aprovada | oculta | removida. */
function pmstoreModerarAvaliacao(LocalDbAdapter $db, int $avaliacaoId,
                                 string $status, array $actor): array {
    ensurePmstoreSchema($db);
    if (!in_array($status, ['aprovada', 'oculta', 'removida'], true)) {
        return ['ok' => false, 'erro' => 'Status de moderação inválido.'];
    }
    $av = frenteCDbOne($db,
        'SELECT * FROM ext_pmstore_avaliacoes WHERE id = ? LIMIT 1',
        'i', [$avaliacaoId]);
    if ($av === null) return ['ok' => false, 'erro' => 'Avaliação não encontrada.'];
    frenteCDbExec($db,
        'UPDATE ext_pmstore_avaliacoes SET status = ?,
            updated_at = CURRENT_TIMESTAMP WHERE id = ?',
        'si', [$status, $avaliacaoId]);
    pmstoreAuditar($db, 'WARN', 'pmstore.avaliacao_moderada',
        'PM Store: avaliação #' . $avaliacaoId . ' (' . $av['modulo_slug']
        . ') marcada como ' . $status . '.',
        $actor, ['modulo' => (string)$av['modulo_slug']]);
    return ['ok' => true, 'avaliacao_id' => $avaliacaoId, 'status' => $status];
}

/* =====================================================================
 * Wiki automática de módulo novo (só manifesto, sem conteúdo manual)
 * ===================================================================== */

/**
 * Artigo de Wiki gerado do manifesto (ajuda/recursos/configSchema/
 * permissões/relatórios/dependências/compatibilidade), no mesmo
 * formato de wikiArtigoModulo() — módulo novo ganha Wiki sem texto
 * manual; conteúdo curado, quando existir, continua tendo prioridade
 * na Wiki (esta função não sobrescreve nada).
 */

/**
 * Capturas/ilustrações da Wiki p/ a aba Descrição da loja: nome,
 * legenda declarando captura real ou ilustração, tipo, marcações
 * e URL servida pelo Painel (whitelist da Wiki).
 */
function pmstoreCapturasWiki(string $slug, ?array $wiki = null): array {
    if (!function_exists('wikiImagensDoModulo')) return [];
    $saida = [];
    foreach (wikiImagensDoModulo($slug) as $nome) {
        $saida[] = [
            'nome' => $nome,
            'arquivo' => $nome . '.png',
            'url' => function_exists('wikiImagemUrl') ? wikiImagemUrl($nome) : '',
            'legenda' => function_exists('wikiImagemLegenda')
                ? wikiImagemLegenda($nome) : '',
            'tipo' => function_exists('wikiImagemTipo') ? wikiImagemTipo($nome) : '',
            'marcacoes' => $nome === ($wiki['imagem'] ?? '')
                ? array_values((array)($wiki['marcacoes'] ?? [])) : [],
        ];
    }
    return $saida;
}

function pmstoreWikiArtigo(array $moduleRow): array {
    // Wiki declarada no manifesto (ou curadoria do Core) já vem
    // completa; a geração automática abaixo é só p/ módulo sem
    // nenhuma das duas.
    if (function_exists('wikiArtigoModulo')) {
        $slugWiki = (string)($moduleRow['slug'] ?? '');
        $conteudos = function_exists('wikiConteudoModulos')
            ? wikiConteudoModulos() : [];
        $doManifesto = function_exists('wikiManifestoNormalizar')
            ? wikiManifestoNormalizar($moduleRow) : [];
        if ($doManifesto !== [] || isset($conteudos[$slugWiki])) {
            $artigo = wikiArtigoModulo($slugWiki, $moduleRow);
            if ($artigo !== null) return $artigo;
        }
    }
    $manifest = pmstoreManifesto($moduleRow);
    $loja = pmstoreLojaManifesto($manifest);
    $slug = (string)($moduleRow['slug'] ?? '');
    $nome = function_exists('moduleDisplayName')
        ? moduleDisplayName($moduleRow)
        : (string)($moduleRow['display_name'] ?? $moduleRow['name'] ?? $slug);
    $ajuda = function_exists('moduleAjudaNormalizar')
        ? moduleAjudaNormalizar($moduleRow) : ['objetivo' => '', 'secoes' => []];

    $recursos = pmstoreItensNormalizar($loja['recursos'] ?? $manifest['recursos']
        ?? $manifest['features'] ?? $wikiManifesto['recursos'] ?? []);
    if ($recursos === []) {
        foreach ((array)($ajuda['secoes'] ?? []) as $secao) {
            $recursos[] = ['titulo' => (string)$secao['titulo'],
                'texto' => implode(' ', array_map('strval', (array)$secao['itens']))];
        }
    }
    if ($recursos === []) {
        $recursos[] = ['titulo' => 'O que faz',
            'texto' => trim((string)($ajuda['objetivo']
                ?? $moduleRow['description'] ?? ''))];
    }

    $casos = pmstoreCasosNormalizar($loja['casos'] ?? $manifest['casos']
        ?? $manifest['casos_uso'] ?? $wikiManifesto['casos'] ?? []);
    if ($casos === []) {
        $casos[] = ['titulo' => 'Instalar o ' . $nome, 'passos' => [
            'Na PM Store, abra o módulo e compre (grátis libera na hora; '
                . 'pago após a confirmação do pagamento).',
            'Clique em importar/instalar e escolha as bases no modal '
                . 'Instalar / Associar.',
            'Na base, abra Extras e confira o menu do módulo; ajuste as '
                . 'permissões da equipe se precisar.',
        ]];
    }

    $configuracoes = [];
    foreach ((array)($manifest['configSchema'] ?? []) as $campo) {
        if (!is_array($campo)) continue;
        $rotulo = trim((string)($campo['label'] ?? $campo['key'] ?? ''));
        if ($rotulo === '') continue;
        $ajudaCampo = trim((string)($campo['help'] ?? ''));
        $configuracoes[] = $rotulo . ($ajudaCampo !== '' ? ' — ' . $ajudaCampo : '');
    }
    if ($configuracoes === []) {
        $configuracoes[] = 'Sem configurações próprias: o módulo funciona '
            . 'com o padrão assim que é instalado na base.';
    }

    $atencao = [];
    $compat = pmstoreCompatibilidade($manifest);
    $atencao[] = 'Requer PHP ' . $compat['min_php'] . '+'
        . ($compat['min_painel'] !== ''
            ? ' e Painel v' . $compat['min_painel'] . '+' : '') . '.';
    foreach ((array)($manifest['requiresModules'] ?? []) as $dep) {
        $depSlug = is_array($dep) ? (string)($dep['slug'] ?? '') : (string)$dep;
        if (trim($depSlug) !== '') {
            $atencao[] = 'Depende do módulo ' . trim($depSlug)
                . ' ativo na mesma base.';
        }
    }
    if (licencaModuloEhLicenciado($moduleRow)) {
        $atencao[] = 'Módulo licenciado: a licença vale p/ 1 servidor '
            . '(vinculada ao ID deste Painel).';
    }

    $extraMenu = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
    $onde = trim((string)($extraMenu['label'] ?? ''));
    return [
        'slug' => 'wiki-modulo-' . $slug,
        'modulo_slug' => $slug,
        'titulo' => $nome,
        'categoria' => trim((string)($moduleRow['category'] ?? '')) ?: 'Módulos',
        'fonte' => 'PM Store (automática)',
        'automatica' => true,
        'resumo' => trim((string)($ajuda['objetivo']
            ?? $manifest['description'] ?? $moduleRow['description'] ?? '')),
        'onde' => $onde !== '' ? 'Extras → ' . $onde : 'Extras, na base',
        'recursos' => $recursos,
        'casos' => $casos,
        'configuracoes' => $configuracoes,
        'atencao' => $atencao,
        'imagem' => function_exists('wikiImagemDoModulo')
            ? wikiImagemDoModulo($slug) : '',
        'imagens' => function_exists('wikiImagensDoModulo')
            ? wikiImagensDoModulo($slug) : [],
        'versao' => (string)($moduleRow['version'] ?? ''),
    ];
}

/** Wiki automática buscando a linha do módulo no catálogo. */
function pmstoreWikiGerar(LocalDbAdapter $db, string $slug): ?array {
    $row = pmstoreModuloRow($db, $slug);
    return $row === null ? null : pmstoreWikiArtigo($row);
}

/* =====================================================================
 * Resumo p/ painel da loja + rotas sugeridas p/ a UI
 * ===================================================================== */

/** Totais da loja p/ o topo da tela/admin. */
function pmstoreResumo(LocalDbAdapter $db): array {
    pmstoreSincronizarCatalogo($db);
    $produtos = frenteCDbOne($db,
        'SELECT COUNT(*) AS total,
                SUM(CASE WHEN publicado = 1 THEN 1 ELSE 0 END) AS publicados,
                SUM(CASE WHEN tipo = ? THEN 1 ELSE 0 END) AS pro
         FROM ext_pmstore_produtos', 's', ['pro']);
    $compras = frenteCDbOne($db,
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN status = 'pendente_pagamento' THEN 1 ELSE 0 END) AS pendentes,
                SUM(CASE WHEN status IN ('confirmada', 'instalada') THEN 1 ELSE 0 END) AS confirmadas,
                SUM(CASE WHEN status = 'instalada' THEN 1 ELSE 0 END) AS instaladas,
                SUM(CASE WHEN status IN ('confirmada', 'instalada') THEN preco_cents ELSE 0 END) AS receita_cents
         FROM ext_pmstore_compras WHERE painel_id = ?",
        's', [painelIdUnico($db)]);
    $downloads = frenteCDbOne($db,
        'SELECT COUNT(*) AS total FROM ext_pmstore_downloads WHERE painel_id = ?',
        's', [painelIdUnico($db)]);
    return [
        'produtos' => (int)($produtos['total'] ?? 0),
        'publicados' => (int)($produtos['publicados'] ?? 0),
        'pro' => (int)($produtos['pro'] ?? 0),
        'compras' => (int)($compras['total'] ?? 0),
        'pendentes_pagamento' => (int)($compras['pendentes'] ?? 0),
        'confirmadas' => (int)($compras['confirmadas'] ?? 0),
        'instaladas' => (int)($compras['instaladas'] ?? 0),
        'receita_cents' => (int)($compras['receita_cents'] ?? 0),
        'receita_formatada' => formatBRL((int)($compras['receita_cents'] ?? 0)),
        'downloads' => (int)($downloads['total'] ?? 0),
        'modo' => pmstoreModo($db),
        'config_loja' => pmstoreConfigLoja($db),
        'atualizacoes' => count(pmstoreAtualizacoes($db)),
        'vendas_pendentes' => (int)(frenteCDbOne($db,
            "SELECT COUNT(*) AS total FROM ext_pmstore_compras
             WHERE status = 'pendente_pagamento'")['total'] ?? 0),
        'cotas' => pmstoreCotasSaldos($db),
    ];
}

/* =====================================================================
 * PM Store completa (1.10.1m): modo loja/cliente, produtos genéricos
 * (módulo, módulo base, créditos, serviço), vigência, entrega
 * idempotente e atualização no próprio Painel.
 *
 * Modo LOJA (servidor de quem vende, ex.: Edgar): configura o que
 * está à venda e confirma pagamento manualmente (sem gateway).
 * Modo CLIENTE (Painel de quem compra): compra, insere créditos e
 * atualiza os módulos comprados no próprio Painel. O mesmo código
 * roda nos dois; o modo só muda o que a tela mostra/libera.
 * ===================================================================== */

/** Tipos de produto da loja. */
function pmstoreProdutoTipos(): array {
    return ['modulo' => 'Módulo', 'modulo_base' => 'Módulo base',
        'creditos' => 'Créditos', 'servico' => 'Serviço',
        'dominio' => 'Domínio .br'];
}

/** Modo desta instalação: 'loja' (vende) ou 'cliente' (compra). */
function pmstoreModo(LocalDbAdapter $db): string {
    ensurePmstoreSchema($db);
    try {
        return getSetting($db, 'pmstore_modo', 'cliente') === 'loja'
            ? 'loja' : 'cliente';
    } catch (Throwable $e) {
        return 'cliente';
    }
}

/** Liga/desliga o modo loja (só a tela chama p/ Super Admin). */
function pmstoreSalvarModo(LocalDbAdapter $db, string $modo, array $actor): array {
    $modo = $modo === 'loja' ? 'loja' : 'cliente';
    setSetting($db, 'pmstore_modo', $modo);
    pmstoreAuditar($db, 'WARN', 'pmstore.modo',
        'PM Store: modo desta instalação agora é '
        . ($modo === 'loja' ? 'LOJA (vende)' : 'CLIENTE (compra)') . '.',
        $actor, ['modo' => $modo]);
    return ['ok' => true, 'modo' => $modo,
        'mensagem' => $modo === 'loja'
            ? 'Modo loja ligado: você configura os produtos e confirma os pagamentos.'
            : 'Modo cliente: a loja mostra o que dá p/ comprar e atualizar.'];
}

/** Config da loja (nome, como pagar, contato) — texto p/ o cliente. */
function pmstoreConfigLoja(LocalDbAdapter $db): array {
    ensurePmstoreSchema($db);
    return [
        'modo' => pmstoreModo($db),
        'nome' => getSetting($db, 'pmstore_loja_nome', 'PM Store'),
        'instrucoes_pagamento' => getSetting($db, 'pmstore_instrucoes_pagamento',
            'Combine o pagamento com a loja (Pix ou transferência) e avise. '
            . 'Assim que confirmarmos, seu produto libera aqui mesmo.'),
        'contato' => getSetting($db, 'pmstore_loja_contato', ''),
    ];
}

function pmstoreSalvarConfigLoja(LocalDbAdapter $db, array $dados, array $actor): array {
    ensurePmstoreSchema($db);
    setSetting($db, 'pmstore_loja_nome',
        substr(trim((string)($dados['nome'] ?? '')) ?: 'PM Store', 0, 80));
    setSetting($db, 'pmstore_instrucoes_pagamento',
        substr(trim((string)($dados['instrucoes_pagamento'] ?? '')), 0, 500));
    setSetting($db, 'pmstore_loja_contato',
        substr(trim((string)($dados['contato'] ?? '')), 0, 180));
    pmstoreAuditar($db, 'INFO', 'pmstore.config_loja',
        'PM Store: configurações da loja salvas.', $actor);
    return ['ok' => true, 'config' => pmstoreConfigLoja($db),
        'mensagem' => 'Configurações da loja salvas.'];
}

/** Dentro do período de venda? (datas AAAA-MM-DD, vazias = sempre) */
function pmstoreVigenciaOk(array $produto, ?string $hoje = null): bool {
    $hoje = $hoje ?: date('Y-m-d');
    $ini = trim((string)($produto['vigencia_inicio'] ?? ''));
    $fim = trim((string)($produto['vigencia_fim'] ?? ''));
    if ($ini !== '' && $hoje < $ini) return false;
    if ($fim !== '' && $hoje > $fim) return false;
    return true;
}

function pmstoreSlugProduto(string $slug): string {
    $slug = strtolower(trim($slug));
    $slug = (string)preg_replace('/[^a-z0-9\-]+/', '-', $slug);
    return trim(substr($slug, 0, 120), '-');
}

/** Produtos que não nascem de um módulo do catálogo. */
function pmstoreProdutosGenericos(LocalDbAdapter $db): array {
    ensurePmstoreSchema($db);
    try {
        return frenteCDbAll($db,
            "SELECT * FROM ext_pmstore_produtos
             WHERE COALESCE(produto_tipo, 'modulo') <> 'modulo'
             ORDER BY destaque DESC, ordem ASC, nome ASC");
    } catch (Throwable $e) {
        return [];
    }
}

/** Card de produto genérico no mesmo formato do catálogo. */
function pmstoreItemGenerico(LocalDbAdapter $db, array $produto,
                            ?string $painelId = null): array {
    $slug = (string)$produto['modulo_slug'];
    $preco = (int)($produto['preco_cents'] ?? 0);
    $compra = pmstoreCompraDoModulo($db, $slug, $painelId);
    $tags = json_decode((string)($produto['tags_json'] ?? '[]'), true);
    $tipos = pmstoreProdutoTipos();
    return [
        'slug' => $slug, 'module_id' => 0,
        'nome' => trim((string)($produto['nome'] ?? '')) ?: $slug,
        'descricao' => (string)($produto['descricao'] ?? ''),
        'versao' => '', 'autor' => pmstoreConfigLoja($db)['nome'],
        'categoria' => trim((string)($produto['categoria'] ?? ''))
            ?: ($tipos[(string)($produto['produto_tipo'] ?? '')] ?? 'Loja'),
        'tags' => is_array($tags) ? array_values($tags) : [],
        'licenca' => 'Comercial',
        'produto_tipo' => (string)($produto['produto_tipo'] ?? 'servico'),
        'produto_tipo_rotulo' => $tipos[(string)($produto['produto_tipo'] ?? '')] ?? 'Produto',
        'creditos_cents' => (int)($produto['creditos_cents'] ?? 0),
        'venda_por_cota' => (int)($produto['venda_por_cota'] ?? 0) === 1,
        'cota_preco_cents' => pmstoreCotaPrecoCents($produto),
        'cota_preco_formatado' => pmstoreCotaPrecoCents($produto) > 0
            ? formatBRL(pmstoreCotaPrecoCents($produto)) : 'Grátis',
        'cotas' => (int)($produto['venda_por_cota'] ?? 0) === 1
            ? pmstoreCotasResumo($db, $slug) : null,
        'base_tipo' => (string)($produto['base_tipo'] ?? ''),
        'vigencia_inicio' => (string)($produto['vigencia_inicio'] ?? ''),
        'vigencia_fim' => (string)($produto['vigencia_fim'] ?? ''),
        'vigente' => pmstoreVigenciaOk($produto),
        'tipo' => (string)($produto['tipo'] ?? 'pro'),
        'gratis' => $preco <= 0,
        'preco_cents' => $preco,
        'preco_formatado' => $preco > 0 ? formatBRL($preco) : 'Grátis',
        'moeda' => (string)($produto['moeda'] ?? 'BRL'),
        'periodo' => (string)($produto['periodo'] ?? 'unico'),
        'dias_licenca' => (int)($produto['dias_licenca'] ?? 0),
        'publicado' => (int)($produto['publicado'] ?? 1) === 1,
        'destaque' => (int)($produto['destaque'] ?? 0) === 1,
        'instalacoes' => 0, 'instalacoes_total' => 0, 'compras' => 0,
        'downloads' => 0, 'avaliacao_media' => 0.0, 'avaliacoes_total' => 0,
        'compatibilidade' => ['compativel' => true, 'min_php' => '',
            'min_painel' => '', 'motivo' => ''],
        'atualizado_em' => (string)($produto['updated_at'] ?? ''),
        'compra' => $compra === null ? null : [
            'id' => (int)$compra['id'], 'status' => (string)$compra['status'],
            'pagamento_status' => (string)$compra['pagamento_status'],
            'licenca_prefixo' => (string)($compra['licenca_prefixo'] ?? ''),
            'instalada_em' => $compra['instalada_em'] ?? null],
        'comprado' => $compra !== null
            && in_array((string)$compra['status'], ['confirmada', 'instalada'], true),
        'pendente_pagamento' => $compra !== null
            && (string)$compra['status'] === 'pendente_pagamento',
        'instalado' => false,
    ];
}

/**
 * Administração da loja: cria/edita qualquer produto à venda.
 * Módulo precisa existir no catálogo (preço/vitrine/vigência);
 * módulo base, créditos e serviço são cadastrados aqui.
 */
function pmstoreSalvarProdutoLoja(LocalDbAdapter $db, array $dados,
                                  array $actor): array {
    ensurePmstoreSchema($db);
    $tipoProduto = strtolower(trim((string)($dados['produto_tipo'] ?? 'modulo')));
    if (!isset(pmstoreProdutoTipos()[$tipoProduto])) {
        return ['ok' => false, 'erro' => 'Tipo de produto inválido.'];
    }
    $slug = pmstoreSlugProduto((string)($dados['slug'] ?? ''));
    if ($slug === '') return ['ok' => false, 'erro' => 'Informe o código (slug) do produto.'];
    $ini = trim((string)($dados['vigencia_inicio'] ?? ''));
    $fim = trim((string)($dados['vigencia_fim'] ?? ''));
    foreach ([$ini, $fim] as $d) {
        if ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            return ['ok' => false, 'erro' => 'Vigência inválida (use a data do calendário).'];
        }
    }
    if ($ini !== '' && $fim !== '' && $fim < $ini) {
        return ['ok' => false, 'erro' => 'A vigência termina antes de começar.'];
    }
    $preco = isset($dados['preco_cents'])
        ? max(0, (int)$dados['preco_cents'])
        : (isset($dados['preco']) && is_numeric(str_replace(',', '.', (string)$dados['preco']))
            ? max(0, (int)round(((float)str_replace(',', '.', (string)$dados['preco'])) * 100)) : 0);
    $periodo = strtolower(trim((string)($dados['periodo'] ?? 'unico')));
    if (!in_array($periodo, ['unico', 'mensal', 'anual'], true)) $periodo = 'unico';
    $dias = max(0, min(3650, (int)($dados['dias_licenca'] ?? 0)));
    if ($periodo === 'unico') $dias = 0;
    if ($dias === 0 && $periodo === 'mensal') $dias = 30;
    if ($dias === 0 && $periodo === 'anual') $dias = 365;
    $creditos = isset($dados['creditos_cents'])
        ? max(0, (int)$dados['creditos_cents'])
        : (isset($dados['creditos']) && is_numeric(str_replace(',', '.', (string)$dados['creditos']))
            ? max(0, (int)round(((float)str_replace(',', '.', (string)$dados['creditos'])) * 100)) : 0);
    if ($tipoProduto === 'creditos' && $creditos <= 0) {
        return ['ok' => false, 'erro' => 'Produto de créditos precisa do valor de créditos que entrega.'];
    }
    $nome = substr(trim((string)($dados['nome'] ?? '')), 0, 180);
    if ($tipoProduto !== 'modulo' && $nome === '') {
        return ['ok' => false, 'erro' => 'Informe o nome do produto.'];
    }
    if ($tipoProduto === 'modulo') {
        $row = pmstoreModuloRow($db, $slug);
        if ($row === null) {
            return ['ok' => false, 'erro' => 'Módulo não encontrado no catálogo. Importe o módulo antes de pôr à venda.'];
        }
        pmstoreGarantirProduto($db, $row);
        if ($nome === '') {
            $nome = function_exists('moduleDisplayName')
                ? moduleDisplayName($row) : (string)($row['name'] ?? $slug);
        }
    }
    $publicado = !empty($dados['publicado']) ? 1 : 0;
    $destaque = !empty($dados['destaque']) ? 1 : 0;
    $tags = pmstoreTagsNormalizar($dados['tags'] ?? []);
    $existente = pmstoreProdutoRow($db, $slug);
    // Cotas só p/ módulo: 1 cota = uso em 1 MapOS/base.
    $vendaPorCota = $tipoProduto === 'modulo'
        && (array_key_exists('venda_por_cota', $dados)
            ? !empty($dados['venda_por_cota'])
            : (int)($existente['venda_por_cota'] ?? 0) === 1) ? 1 : 0;
    $cotaPreco = isset($dados['cota_preco_cents'])
        ? max(0, (int)$dados['cota_preco_cents'])
        : (isset($dados['cota_preco']) && is_numeric(str_replace(',', '.', (string)$dados['cota_preco']))
            ? max(0, (int)round(((float)str_replace(',', '.', (string)$dados['cota_preco'])) * 100))
            : (int)($existente['cota_preco_cents'] ?? 0));
    if ($vendaPorCota === 1 && $cotaPreco <= 0) $cotaPreco = $preco;
    $valores = [$tipoProduto, $nome,
        substr(trim((string)($dados['descricao'] ?? '')), 0, 500),
        substr(trim((string)($dados['categoria'] ?? '')), 0, 80),
        $preco > 0 || $cotaPreco > 0 ? 'pro' : 'gratis', $preco, $periodo, $dias, $creditos,
        $ini, $fim,
        substr(pmstoreSlugProduto((string)($dados['base_tipo'] ?? '')), 0, 40),
        $publicado, $destaque,
        (string)json_encode($tags, JSON_UNESCAPED_UNICODE),
        $vendaPorCota, $cotaPreco];
    if ($existente === null) {
        frenteCDbExec($db,
            'INSERT INTO ext_pmstore_produtos (modulo_slug, produto_tipo, nome,
                descricao, categoria, tipo, preco_cents, periodo, dias_licenca,
                creditos_cents, vigencia_inicio, vigencia_fim, base_tipo,
                publicado, destaque, tags_json, venda_por_cota, cota_preco_cents,
                origem)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'ssssssisiisssiisiis', array_merge([$slug], $valores, ['admin']));
    } else {
        frenteCDbExec($db,
            "UPDATE ext_pmstore_produtos SET produto_tipo = ?, nome = ?,
                descricao = ?, categoria = ?, tipo = ?, preco_cents = ?,
                periodo = ?, dias_licenca = ?, creditos_cents = ?,
                vigencia_inicio = ?, vigencia_fim = ?, base_tipo = ?,
                publicado = ?, destaque = ?, tags_json = ?,
                venda_por_cota = ?, cota_preco_cents = ?, origem = 'admin',
                updated_at = CURRENT_TIMESTAMP WHERE modulo_slug = ?",
            'sssssisiisssiisiis', array_merge($valores, [$slug]));
    }
    if ($vendaPorCota === 1) pmstoreCotasRegistrarLegado($db, $slug, $actor);
    pmstoreAuditar($db, 'INFO', 'pmstore.produto_loja_salvo',
        'PM Store: produto ' . $slug . ' (' . $tipoProduto . ', '
        . ($preco > 0 ? formatBRL($preco) : 'grátis') . ', '
        . ($publicado ? 'publicado' : 'oculto') . ') salvo na administração da loja.',
        $actor, ['modulo' => $slug, 'produto_tipo' => $tipoProduto,
            'preco_cents' => $preco, 'publicado' => $publicado]);
    return ['ok' => true, 'produto' => pmstoreProdutoRow($db, $slug),
        'mensagem' => 'Produto "' . $nome . '" salvo'
            . ($publicado ? ' e publicado na loja.' : ' (oculto da loja).')];
}

/** Publicar/ocultar rápido (administração da loja). */
function pmstorePublicarProduto(LocalDbAdapter $db, string $slug,
                               bool $publicar, array $actor): array {
    ensurePmstoreSchema($db);
    $produto = pmstoreProdutoRow($db, pmstoreSlugProduto($slug));
    if ($produto === null) return ['ok' => false, 'erro' => 'Produto não encontrado.'];
    frenteCDbExec($db,
        "UPDATE ext_pmstore_produtos SET publicado = ?, origem = 'admin',
            updated_at = CURRENT_TIMESTAMP WHERE modulo_slug = ?",
        'is', [$publicar ? 1 : 0, (string)$produto['modulo_slug']]);
    pmstoreAuditar($db, 'INFO', 'pmstore.produto_publicacao',
        'PM Store: produto ' . $produto['modulo_slug'] . ' '
        . ($publicar ? 'publicado' : 'ocultado') . '.', $actor,
        ['modulo' => (string)$produto['modulo_slug']]);
    return ['ok' => true, 'produto' => pmstoreProdutoRow($db, (string)$produto['modulo_slug']),
        'mensagem' => $publicar ? 'Produto publicado na loja.' : 'Produto oculto da loja.'];
}

/** Todos os produtos p/ a administração (inclusive ocultos/fora de vigência). */
function pmstoreProdutosAdmin(LocalDbAdapter $db): array {
    pmstoreSincronizarCatalogo($db);
    $itens = [];
    try {
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_pmstore_produtos ORDER BY produto_tipo ASC, nome ASC, modulo_slug ASC');
    } catch (Throwable $e) {
        $rows = [];
    }
    foreach ($rows as $produto) {
        $tipoProduto = (string)($produto['produto_tipo'] ?? 'modulo') ?: 'modulo';
        if ($tipoProduto === 'modulo') {
            $row = pmstoreModuloRow($db, (string)$produto['modulo_slug']);
            $item = $row !== null
                ? pmstoreItemCatalogo($db, $row, $produto)
                : pmstoreItemGenerico($db, $produto);
        } else {
            $item = pmstoreItemGenerico($db, $produto);
        }
        $item['produto'] = $produto;
        $item['vigente'] = pmstoreVigenciaOk($produto);
        $itens[] = $item;
    }
    return $itens;
}

/**
 * Entrega da compra confirmada (idempotente, marcada em entregue_em):
 * créditos entram no saldo da base (ledger do Financeiro, chave
 * externa = compra); módulo/base/serviço geram a licença vinculada
 * a este Painel (anti-cracker existente, sem enfraquecer).
 */
function pmstoreEntregarCompra(LocalDbAdapter $db, array $compra,
                               array $actor, array $opcoes = []): array {
    ensurePmstoreSchema($db);
    $tipoProduto = (string)($compra['produto_tipo'] ?? 'modulo') ?: 'modulo';
    if (!empty($compra['entregue_em']) && $tipoProduto === 'creditos') {
        return ['ok' => true, 'ja_entregue' => true,
            'mensagem' => 'Créditos já inseridos antes; nada duplicado.'];
    }
    if ($tipoProduto === 'creditos') {
        $instId = (int)($compra['installation_id'] ?? 0);
        if ($instId <= 0) {
            $bases = frenteCDbAll($db, 'SELECT id FROM ext_installations ORDER BY id ASC');
            if (count($bases) === 1) $instId = (int)$bases[0]['id'];
        }
        if ($instId <= 0) {
            return ['ok' => false, 'codigo' => 'sem_base',
                'erro' => 'Escolha em qual empresa/base os créditos entram.'];
        }
        if (!function_exists('creditAdd')) {
            return ['ok' => false, 'codigo' => 'sem_financeiro',
                'erro' => 'Financeiro de créditos indisponível neste Painel.'];
        }
        $res = creditAdd($db, $instId, (int)$compra['creditos_cents'],
            'PM Store compra #' . (int)$compra['id'] . ' (' . $compra['modulo_nome'] . ')',
            pmstoreActor($actor), 'pmstore', 'pmstore-compra-' . (int)$compra['id']);
        if (empty($res['ok'])) {
            return ['ok' => false, 'codigo' => 'creditos',
                'erro' => (string)($res['error']
                    ?? 'Não foi possível inserir os créditos.')];
        }
        frenteCDbExec($db,
            'UPDATE ext_pmstore_compras SET entregue_em = ?, installation_id = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'sii', [licencaAgoraUtc(), $instId, (int)$compra['id']]);
        pmstoreAuditar($db, 'SUCCESS', 'pmstore.creditos_entregues',
            'PM Store: ' . formatBRL((int)$compra['creditos_cents'])
            . ' em créditos inseridos na base #' . $instId
            . ' (compra #' . (int)$compra['id'] . ').', $actor,
            ['compra_id' => (int)$compra['id'], 'installation_id' => $instId]);
        return ['ok' => true, 'ja_entregue' => !empty($res['duplicate']),
            'saldo_cents' => (int)($res['balanceCents'] ?? 0),
            'mensagem' => 'Créditos inseridos. Saldo da base: '
                . formatBRL((int)($res['balanceCents'] ?? 0)) . '.'];
    }
        if ($tipoProduto === 'dominio'
            && function_exists('ddnsDominioConfirmarPagamento')) {
        // Compra de domínio: confirma o pedido no DDNS, que libera
        // os recursos Pro e habilita o registro. Idempotente.
        try {
            ensureDdnsDominioSchema($db);
            $dom = frenteCDbOne($db,
                'SELECT id FROM ext_ddns_dominios
                 WHERE compra_pmstore_id = ? LIMIT 1', 'i',
                [(int)$compra['id']]);
            if ($dom !== null) {
                $resDom = ddnsDominioConfirmarPagamento($db,
                    (int)$dom['id'], pmstoreActor($actor), $opcoes);
                if (!empty($resDom['ok'])
                        && empty($compra['entregue_em'])) {
                    frenteCDbExec($db,
                        'UPDATE ext_pmstore_compras SET entregue_em = ?,
                            updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                        'si', [licencaAgoraUtc(), (int)$compra['id']]);
                }
                return ['ok' => !empty($resDom['ok']),
                    'ja_entregue' => !empty($compra['entregue_em']),
                    'erro' => (string)($resDom['erro'] ?? ''),
                    'mensagem' => (string)($resDom['mensagem']
                        ?? 'Domínio confirmado; Pro do DDNS liberado.')];
            }
        } catch (Throwable $e) {
        }
        return ['ok' => false, 'codigo' => 'dominio_sem_pedido',
            'erro' => 'Compra de domínio sem pedido no DDNS. '
                . 'Pesquise e compre o domínio pela PM Store/DDNS.'];
    }
    // Cotas de uso entram no saldo do módulo (idempotente por compra).
    $cotas = (int)($compra['cotas'] ?? 0);
    if ($cotas > 0) {
        $validade = null;
        if ((int)($compra['dias_licenca'] ?? 0) > 0) {
            $validade = gmdate('Y-m-d H:i:s',
                time() + (int)$compra['dias_licenca'] * 86400);
        }
        pmstoreCotasMovimento($db, (string)$compra['modulo_slug'], $cotas,
            'compra', $actor,
            'Compra #' . (int)$compra['id'] . ': ' . $cotas . ' cota(s) de uso',
            'pmstore-cotas-compra-' . (int)$compra['id'],
            (int)$compra['id'], $validade);
    }
    // Compra de cotas reaproveita a licença ativa do módulo neste
    // Painel (uma licença, várias cotas) em vez de gerar outra.
    $lic = null;
    if ($cotas > 0 && empty($compra['licenca_id'])) {
        $anterior = frenteCDbOne($db,
            "SELECT licenca_id, licenca_prefixo FROM ext_pmstore_compras
             WHERE modulo_slug = ? AND painel_id = ? AND id <> ?
               AND licenca_id IS NOT NULL
               AND status IN ('confirmada', 'instalada')
             ORDER BY id DESC LIMIT 1",
            'ssi', [(string)$compra['modulo_slug'],
                (string)$compra['painel_id'], (int)$compra['id']]);
        if ($anterior !== null) {
            $licencaAnterior = licencaPorId($db, (int)$anterior['licenca_id']);
            if ($licencaAnterior !== null
                    && (string)($licencaAnterior['status'] ?? '') !== 'revogada') {
                frenteCDbExec($db,
                    'UPDATE ext_pmstore_compras SET licenca_id = ?,
                        licenca_prefixo = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?',
                    'isi', [(int)$anterior['licenca_id'],
                        (string)$anterior['licenca_prefixo'], (int)$compra['id']]);
                $lic = ['ok' => true, 'licenca' => $licencaAnterior,
                    'chave' => null, 'ja_existia' => true];
            }
        }
    }
    $lic = $lic ?? pmstoreCompraGerarLicenca($db, $compra, $actor, $opcoes);
    if (empty($lic['ok'])) return $lic;
    if (empty($compra['entregue_em'])) {
        frenteCDbExec($db,
            'UPDATE ext_pmstore_compras SET entregue_em = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'si', [licencaAgoraUtc(), (int)$compra['id']]);
    }
    $resumoCotas = $cotas > 0
        ? pmstoreCotasResumo($db, (string)$compra['modulo_slug']) : null;
    return ['ok' => true, 'chave' => $lic['chave'] ?? null,
        'licenca' => $lic['licenca'] ?? null,
        'ja_entregue' => !empty($lic['ja_existia']),
        'cotas_resumo' => $resumoCotas,
        'mensagem' => $cotas > 0
            ? 'Compra confirmada: ' . $cotas . ' cota(s) de uso no saldo ('
                . $resumoCotas['disponiveis'] . ' disponível(is), '
                . $resumoCotas['em_uso'] . ' em uso). '
                . 'Cada cota instala o módulo em 1 MapOS/base.'
            : ($tipoProduto === 'modulo'
                ? 'Compra confirmada. Importe o módulo aqui no Painel ou baixe o ZIP vinculado.'
                : 'Compra confirmada e licença gerada p/ este Painel.')] ;
}

/**
 * Comprar qualquer produto da loja (cliente). Módulo usa o fluxo
 * existente; base/créditos/serviço nascem aqui. Idempotente por
 * idempotency_key; módulo base vigente não duplica; créditos e
 * serviço podem ser comprados de novo (cada compra é uma entrega).
 * Pago = pendente até confirmação manual; grátis entrega na hora.
 * Opções: installation_id (créditos), cliente_nome/contato,
 * idempotency_key, cfg, caminho_pacote.
 */
function pmstoreComprarProduto(LocalDbAdapter $db, string $slug,
                              array $actor, array $opcoes = []): array {
    ensurePmstoreSchema($db);
    $slug = pmstoreSlugProduto($slug);
    $produto = pmstoreProdutoRow($db, $slug);
    if ($produto === null) {
        // Módulo ainda sem linha de produto: sincroniza e tenta de novo.
        pmstoreSincronizarCatalogo($db);
        $produto = pmstoreProdutoRow($db, $slug);
    }
    if ($produto === null) {
        return ['ok' => false, 'codigo' => 'nao_encontrado',
            'erro' => 'Produto não encontrado na PM Store.'];
    }
    $tipoProduto = (string)($produto['produto_tipo'] ?? 'modulo') ?: 'modulo';
    if ($tipoProduto === 'modulo') {
        return pmstoreComprar($db, $slug, $actor, $opcoes);
    }
    if ((int)($produto['publicado'] ?? 1) !== 1 && empty($opcoes['ignorar_vitrine'])) {
        return ['ok' => false, 'codigo' => 'nao_publicado',
            'erro' => 'Este produto não está à venda no momento.'];
    }
    if (!pmstoreVigenciaOk($produto) && empty($opcoes['ignorar_vitrine'])) {
        return ['ok' => false, 'codigo' => 'fora_vigencia',
            'erro' => 'Este produto está fora do período de venda.'];
    }
    $painelId = painelIdUnico($db);
    $idem = trim((string)($opcoes['idempotency_key'] ?? ''));
    if ($idem !== '') {
        $existente = frenteCDbOne($db,
            'SELECT * FROM ext_pmstore_compras WHERE idempotency_key = ? LIMIT 1',
            's', [substr($idem, 0, 120)]);
        if ($existente !== null) {
            if ((string)$existente['modulo_slug'] !== $slug
                    || (string)$existente['painel_id'] !== $painelId) {
                return ['ok' => false, 'codigo' => 'idempotency_conflito',
                    'erro' => 'Chave de idempotência já usada em outra compra.'];
            }
            return ['ok' => true, 'compra' => $existente, 'ja_existia' => true,
                'chave' => null, 'mensagem' => 'Compra já registrada; nada duplicado.'];
        }
    }
    if ($tipoProduto === 'modulo_base') {
        $vigente = pmstoreCompraDoModulo($db, $slug, $painelId);
        if ($vigente !== null) {
            return ['ok' => true, 'compra' => $vigente, 'ja_existia' => true,
                'chave' => null,
                'mensagem' => 'Você já tem este módulo base neste Painel.'];
        }
    }
    $instId = (int)($opcoes['installation_id'] ?? 0);
    if ($tipoProduto === 'creditos' && $instId <= 0) {
        $bases = frenteCDbAll($db, 'SELECT id FROM ext_installations ORDER BY id ASC');
        if (count($bases) === 1) $instId = (int)$bases[0]['id'];
        if ($instId <= 0) {
            return ['ok' => false, 'codigo' => 'sem_base',
                'erro' => 'Escolha em qual empresa/base os créditos vão entrar.'];
        }
    }
    // Domínio: preço total (anos) e nome vêm do pedido do DDNS.
    $preco = isset($opcoes['preco_cents'])
        ? max(0, (int)$opcoes['preco_cents'])
        : (int)($produto['preco_cents'] ?? 0);
    $gratis = $preco <= 0;
    frenteCDbExec($db,
        'INSERT INTO ext_pmstore_compras (modulo_slug, modulo_nome, painel_id,
            cliente_nome, cliente_contato, tipo, preco_cents, moeda, periodo,
            dias_licenca, status, pagamento_status, idempotency_key,
            comprada_em, criada_por, produto_tipo, creditos_cents, installation_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'ssssssississssssii',
        [$slug, trim((string)($opcoes['nome'] ?? ''))
            ?: (string)($produto['nome'] ?? $slug), $painelId,
         trim((string)($opcoes['cliente_nome'] ?? '')) ?: pmstoreActor($actor)['name'],
         trim((string)($opcoes['cliente_contato'] ?? '')) ?: pmstoreActor($actor)['email'],
         $gratis ? 'gratis' : 'pro', $gratis ? 0 : $preco,
         (string)($produto['moeda'] ?? 'BRL'),
         (string)($produto['periodo'] ?? 'unico'),
         isset($opcoes['dias_licenca'])
            ? max(0, (int)$opcoes['dias_licenca'])
            : (int)($produto['dias_licenca'] ?? 0),
         $gratis ? 'confirmada' : 'pendente_pagamento',
         $gratis ? 'gratis' : 'pendente',
         $idem !== '' ? substr($idem, 0, 120) : null,
         licencaAgoraUtc(), pmstoreActor($actor)['name'],
         $tipoProduto, (int)($produto['creditos_cents'] ?? 0),
         $instId > 0 ? $instId : null]);
    $compra = pmstoreCompraPorId($db, $db->lastInsertId());
    pmstoreAuditar($db, $gratis ? 'SUCCESS' : 'INFO', 'pmstore.compra',
        'PM Store: compra #' . (int)$compra['id'] . ' de ' . $slug . ' ('
        . $tipoProduto . ', ' . ($gratis ? 'grátis' : formatBRL($preco)
        . ', pagamento pendente') . ').', $actor,
        ['modulo' => $slug, 'compra_id' => (int)$compra['id'],
         'produto_tipo' => $tipoProduto, 'preco_cents' => $preco]);
    if (!$gratis) {
        $cfg = pmstoreConfigLoja($db);
        return ['ok' => true, 'compra' => $compra, 'ja_existia' => false,
            'chave' => null,
            'mensagem' => 'Compra registrada. ' . $cfg['instrucoes_pagamento']];
    }
    frenteCDbExec($db,
        'UPDATE ext_pmstore_compras SET confirmada_em = ?,
            updated_at = CURRENT_TIMESTAMP WHERE id = ?',
        'si', [licencaAgoraUtc(), (int)$compra['id']]);
    $entrega = pmstoreEntregarCompra($db,
        pmstoreCompraPorId($db, (int)$compra['id']) ?? $compra, $actor, $opcoes);
    if (empty($entrega['ok'])) {
        return ['ok' => false, 'compra' => pmstoreCompraPorId($db, (int)$compra['id']),
            'erro' => (string)($entrega['erro'] ?? 'Falha na entrega.')];
    }
    return ['ok' => true, 'compra' => pmstoreCompraPorId($db, (int)$compra['id']),
        'ja_existia' => false, 'chave' => $entrega['chave'] ?? null,
        'licenca' => $entrega['licenca'] ?? null,
        'mensagem' => $entrega['mensagem'] ?? 'Compra concluída.'];
}

/** Inserir créditos manualmente numa base (admin da loja/cliente). */
function pmstoreCreditosInserir(LocalDbAdapter $db, int $installationId,
                               int $valorCents, string $motivo,
                               array $actor, ?string $idempotencyKey = null): array {
    ensurePmstoreSchema($db);
    if (!function_exists('creditAdd')) {
        return ['ok' => false, 'erro' => 'Financeiro de créditos indisponível neste Painel.'];
    }
    $res = creditAdd($db, $installationId, $valorCents,
        trim($motivo) ?: 'Créditos inseridos pela PM Store',
        pmstoreActor($actor), 'pmstore-manual',
        $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? 'pmstore-manual-' . substr(trim($idempotencyKey), 0, 100) : null);
    if (empty($res['ok'])) {
        return ['ok' => false, 'erro' => (string)($res['error']
            ?? 'Não foi possível inserir os créditos.')];
    }
    return ['ok' => true, 'ja_existia' => !empty($res['duplicate']),
        'saldo_cents' => (int)($res['balanceCents'] ?? 0),
        'mensagem' => (string)($res['message'] ?? 'Créditos inseridos.')];
}

/** Saldo de créditos por base (cliente confere na loja). */
function pmstoreCreditosSaldos(LocalDbAdapter $db): array {
    ensurePmstoreSchema($db);
    $saldos = [];
    try {
        foreach (frenteCDbAll($db,
            'SELECT id, name FROM ext_installations ORDER BY name ASC') as $base) {
            $saldo = function_exists('creditBalanceCents')
                ? creditBalanceCents($db, (int)$base['id']) : 0;
            $saldos[] = ['installation_id' => (int)$base['id'],
                'nome' => (string)$base['name'], 'saldo_cents' => $saldo,
                'saldo_formatado' => formatBRL($saldo)];
        }
    } catch (Throwable $e) {
    }
    return $saldos;
}

/**
 * Atualizações disponíveis p/ este Painel: módulo comprado cuja
 * versão no catálogo é mais nova que a comprada/instalada nas bases.
 * Atualizar = pmstoreImportarDireto() (licença + integridade) e o
 * modal Instalar/Associar existente aplica nas bases.
 */
function pmstoreAtualizacoes(LocalDbAdapter $db): array {
    ensurePmstoreSchema($db);
    $atualizacoes = [];
    foreach (pmstoreCompras($db, ['limite' => 500]) as $compra) {
        if ((string)($compra['produto_tipo'] ?? 'modulo') !== 'modulo') continue;
        if (!in_array((string)$compra['status'], ['confirmada', 'instalada'], true)) continue;
        $row = pmstoreModuloRow($db, (string)$compra['modulo_slug']);
        if ($row === null) continue;
        $versaoCatalogo = (string)($row['version'] ?? '');
        $versaoComprada = (string)($compra['modulo_versao'] ?? '');
        $bases = [];
        $menorInstalada = null;
        try {
            foreach (frenteCDbAll($db,
                'SELECT installation_id, installed_version, status
                 FROM ext_module_deployments WHERE module_id = ?',
                'i', [(int)$row['id']]) as $dep) {
                $bases[] = $dep;
                if ((string)$dep['status'] === 'active'
                        && ($menorInstalada === null
                            || version_compare((string)$dep['installed_version'],
                                $menorInstalada, '<'))) {
                    $menorInstalada = (string)$dep['installed_version'];
                }
            }
        } catch (Throwable $e) {
        }
        $referencia = $menorInstalada ?? $versaoComprada;
        if ($versaoCatalogo === '' || $referencia === ''
                || !version_compare($versaoCatalogo, $referencia, '>')) continue;
        $atualizacoes[] = [
            'slug' => (string)$compra['modulo_slug'],
            'nome' => (string)$compra['modulo_nome'],
            'compra_id' => (int)$compra['id'],
            'versao_atual' => $referencia,
            'versao_nova' => $versaoCatalogo,
            'bases' => $bases,
            'mensagem' => 'Atualização disponível: v' . $referencia
                . ' → v' . $versaoCatalogo . '.',
        ];
    }
    return $atualizacoes;
}

/** Fila da loja: vendas aguardando confirmação manual + últimas vendas. */
function pmstoreVendasAdmin(LocalDbAdapter $db, int $limite = 100): array {
    ensurePmstoreSchema($db);
    return [
        'pendentes' => pmstoreCompras($db,
            ['todas' => true, 'status' => 'pendente_pagamento', 'limite' => $limite]),
        'recentes' => pmstoreCompras($db, ['todas' => true, 'limite' => $limite]),
    ];
}

/* =====================================================================
 * Cotas de uso (1.10.11m): 1 cota/crédito = módulo em 1 MapOS/base.
 * 1 cota usa em 1 base, 2 cotas em 2, e assim por diante. Saldo é
 * ledger (movimentos); uso é por base (consumir ao instalar, liberar
 * ao desinstalar/remover). Desativar NÃO libera (continua instalado).
 * Instalação anterior à venda por cota vira uso "legado": não consome
 * saldo comprado e, ao liberar, não volta cota p/ o saldo.
 * ===================================================================== */

/** Preço de 1 cota (cai p/ o preço do produto se não definido). */
function pmstoreCotaPrecoCents(?array $produto): int {
    if ($produto === null) return 0;
    $cota = (int)($produto['cota_preco_cents'] ?? 0);
    return $cota > 0 ? $cota : (int)($produto['preco_cents'] ?? 0);
}

/** Este módulo é vendido por cota de uso? */
function pmstoreVendaPorCota(LocalDbAdapter $db, string $slug): bool {
    $produto = pmstoreProdutoRow($db, $slug);
    return $produto !== null && (int)($produto['venda_por_cota'] ?? 0) === 1;
}

/** Movimento de saldo de cotas (idempotente pela chave). */
function pmstoreCotasMovimento(LocalDbAdapter $db, string $slug, int $delta,
                               string $tipo, array $actor, string $motivo = '',
                               ?string $idempotencyKey = null,
                               ?int $compraId = null,
                               ?string $validadeEm = null): array {
    ensurePmstoreSchema($db);
    if ($delta === 0) return ['ok' => true, 'ja_existia' => true];
    if ($idempotencyKey !== null && $idempotencyKey !== '') {
        $existente = frenteCDbOne($db,
            'SELECT id FROM ext_pmstore_cotas_movimentos
             WHERE idempotency_key = ? LIMIT 1',
            's', [substr($idempotencyKey, 0, 120)]);
        if ($existente !== null) return ['ok' => true, 'ja_existia' => true];
    }
    frenteCDbExec($db,
        'INSERT INTO ext_pmstore_cotas_movimentos (modulo_slug, painel_id,
            delta, tipo, compra_id, motivo, validade_em, idempotency_key,
            criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'ssisissss',
        [$slug, painelIdUnico($db), $delta, substr($tipo, 0, 20), $compraId,
         substr($motivo, 0, 255), $validadeEm,
         $idempotencyKey !== null && $idempotencyKey !== ''
            ? substr($idempotencyKey, 0, 120) : null,
         pmstoreActor($actor)['name']]);
    pmstoreAuditar($db, 'INFO', 'pmstore.cotas_movimento',
        'PM Store cotas: ' . ($delta > 0 ? '+' : '') . $delta . ' cota(s) de '
        . $slug . ' (' . $tipo . ')'
        . ($motivo !== '' ? ' — ' . $motivo : '') . '.',
        $actor, ['modulo' => $slug, 'delta' => $delta, 'tipo' => $tipo,
            'compra_id' => $compraId]);
    return ['ok' => true, 'ja_existia' => false];
}

/**
 * Saldo de cotas do módulo neste Painel:
 * compradas (vigentes) − em uso = disponíveis. Uso legado conta
 * à parte e não abate o saldo comprado.
 */
function pmstoreCotasResumo(LocalDbAdapter $db, string $slug): array {
    ensurePmstoreSchema($db);
    $painelId = painelIdUnico($db);
    $mov = frenteCDbOne($db,
        'SELECT COALESCE(SUM(delta), 0) AS total
         FROM ext_pmstore_cotas_movimentos
         WHERE modulo_slug = ? AND painel_id = ?
           AND (validade_em IS NULL OR validade_em >= ?)',
        'sss', [$slug, $painelId, licencaAgoraUtc()]);
    $compradas = (int)($mov['total'] ?? 0);
    $uso = frenteCDbOne($db,
        "SELECT
            SUM(CASE WHEN origem <> 'legado' THEN 1 ELSE 0 END) AS em_uso,
            SUM(CASE WHEN origem = 'legado' THEN 1 ELSE 0 END) AS legado
         FROM ext_pmstore_cotas_uso
         WHERE modulo_slug = ? AND status = 'ativa'",
        's', [$slug]);
    $emUso = (int)($uso['em_uso'] ?? 0);
    $legado = (int)($uso['legado'] ?? 0);
    $bases = [];
    try {
        $bases = frenteCDbAll($db,
            "SELECT u.installation_id, u.origem, u.consumida_em,
                    i.name AS base_nome
             FROM ext_pmstore_cotas_uso u
             LEFT JOIN ext_installations i ON i.id = u.installation_id
             WHERE u.modulo_slug = ? AND u.status = 'ativa'
             ORDER BY i.name ASC, u.installation_id ASC",
            's', [$slug]);
    } catch (Throwable $e) {
    }
    return [
        'slug' => $slug,
        'venda_por_cota' => pmstoreVendaPorCota($db, $slug),
        'compradas' => $compradas,
        'em_uso' => $emUso,
        'legado' => $legado,
        'disponiveis' => $compradas - $emUso,
        'bases' => array_map(static fn(array $b): array => [
            'installation_id' => (int)$b['installation_id'],
            'nome' => (string)($b['base_nome'] ?? ('Base #' . $b['installation_id'])),
            'origem' => (string)$b['origem'],
            'consumida_em' => (string)$b['consumida_em'],
        ], $bases),
    ];
}

/** Saldos de todos os módulos por cota (ou com saldo/uso) p/ a tela. */
function pmstoreCotasSaldos(LocalDbAdapter $db): array {
    ensurePmstoreSchema($db);
    pmstoreSincronizarCatalogo($db);
    $slugs = [];
    foreach (frenteCDbAll($db,
        'SELECT modulo_slug, nome FROM ext_pmstore_produtos
         WHERE venda_por_cota = 1 ORDER BY nome ASC, modulo_slug ASC') as $p) {
        $slugs[(string)$p['modulo_slug']] = (string)($p['nome'] ?? '');
    }
    foreach (frenteCDbAll($db,
        'SELECT DISTINCT modulo_slug FROM ext_pmstore_cotas_movimentos') as $m) {
        $slugs[(string)$m['modulo_slug']] ??= '';
    }
    $saldos = [];
    foreach ($slugs as $slug => $nome) {
        $row = pmstoreModuloRow($db, $slug);
        $resumo = pmstoreCotasResumo($db, $slug);
        $resumo['nome'] = $nome !== '' ? $nome
            : ($row !== null && function_exists('moduleDisplayName')
                ? moduleDisplayName($row) : $slug);
        $produto = pmstoreProdutoRow($db, $slug);
        $resumo['cota_preco_cents'] = pmstoreCotaPrecoCents($produto);
        $resumo['cota_preco_formatado'] = $resumo['cota_preco_cents'] > 0
            ? formatBRL($resumo['cota_preco_cents']) : 'Grátis';
        $saldos[] = $resumo;
    }
    return $saldos;
}

/** Ajuste manual de cotas (admin da loja/cliente), com motivo. */
function pmstoreCotasAjustar(LocalDbAdapter $db, string $slug, int $delta,
                             string $motivo, array $actor,
                             ?string $idempotencyKey = null): array {
    ensurePmstoreSchema($db);
    $slug = pmstoreSlugProduto($slug);
    if ($slug === '' || pmstoreModuloRow($db, $slug) === null) {
        return ['ok' => false, 'erro' => 'Módulo não encontrado no catálogo.'];
    }
    if ($delta === 0 || abs($delta) > 1000) {
        return ['ok' => false, 'erro' => 'Informe quantas cotas entram ou saem (ex.: 2 ou -1).'];
    }
    if (trim($motivo) === '') {
        return ['ok' => false, 'erro' => 'Informe o motivo do ajuste de cotas.'];
    }
    $res = pmstoreCotasMovimento($db, $slug, $delta, 'ajuste', $actor,
        trim($motivo),
        $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? 'pmstore-cotas-ajuste-' . substr(trim($idempotencyKey), 0, 90) : null);
    $resumo = pmstoreCotasResumo($db, $slug);
    return ['ok' => true, 'ja_existia' => !empty($res['ja_existia']),
        'cotas_resumo' => $resumo,
        'mensagem' => !empty($res['ja_existia'])
            ? 'Ajuste já registrado; nada duplicado.'
            : 'Cotas ajustadas: ' . $resumo['disponiveis']
                . ' disponível(is), ' . $resumo['em_uso'] . ' em uso.'];
}

/** Uso ativo de cota nesta base (ou null). */
function pmstoreCotaUsoAtivo(LocalDbAdapter $db, string $slug,
                             int $installationId): ?array {
    ensurePmstoreSchema($db);
    return frenteCDbOne($db,
        "SELECT * FROM ext_pmstore_cotas_uso
         WHERE modulo_slug = ? AND installation_id = ? AND status = 'ativa'
         ORDER BY id DESC LIMIT 1",
        'si', [$slug, $installationId]);
}

/**
 * Registra como legado quem já estava instalado antes da venda por
 * cota (não trava quem já usa, não consome saldo comprado).
 */
function pmstoreCotasRegistrarLegado(LocalDbAdapter $db, string $slug,
                                     array $actor = []): int {
    ensurePmstoreSchema($db);
    $registrados = 0;
    try {
        $deps = frenteCDbAll($db,
            "SELECT d.installation_id FROM ext_module_deployments d
             JOIN ext_modules m ON m.id = d.module_id
             WHERE m.slug = ? AND d.status = 'active'",
            's', [$slug]);
    } catch (Throwable $e) {
        return 0;
    }
    foreach ($deps as $dep) {
        $instId = (int)$dep['installation_id'];
        if (pmstoreCotaUsoAtivo($db, $slug, $instId) !== null) continue;
        frenteCDbExec($db,
            "INSERT INTO ext_pmstore_cotas_uso (modulo_slug, installation_id,
                origem, status, consumida_em) VALUES (?, ?, 'legado', 'ativa', ?)",
            'sis', [$slug, $instId, licencaAgoraUtc()]);
        $registrados++;
    }
    if ($registrados > 0) {
        pmstoreAuditar($db, 'INFO', 'pmstore.cotas_legado',
            'PM Store cotas: ' . $registrados . ' instalação(ões) anterior(es) de '
            . $slug . ' registrada(s) como legado (sem consumir saldo).',
            $actor, ['modulo' => $slug, 'legado' => $registrados]);
    }
    return $registrados;
}

/**
 * Pode instalar/reativar nesta base? Sem venda por cota, sempre.
 * Já instalado (uso ativo ou deployment ativo anterior) não consome
 * de novo. Base nova precisa de cota disponível.
 */
function pmstoreCotaPodeInstalar(LocalDbAdapter $db, string $slug,
                                 int $installationId): array {
    ensurePmstoreSchema($db);
    if (!pmstoreVendaPorCota($db, $slug)) {
        return ['ok' => true, 'precisa_cota' => false, 'ja_usa' => false];
    }
    if (pmstoreCotaUsoAtivo($db, $slug, $installationId) !== null) {
        return ['ok' => true, 'precisa_cota' => true, 'ja_usa' => true,
            'cotas_resumo' => pmstoreCotasResumo($db, $slug)];
    }
    // Deployment ativo sem uso registrado = anterior à venda por cota.
    try {
        $dep = frenteCDbOne($db,
            "SELECT d.id FROM ext_module_deployments d
             JOIN ext_modules m ON m.id = d.module_id
             WHERE m.slug = ? AND d.installation_id = ? AND d.status = 'active'
             LIMIT 1",
            'si', [$slug, $installationId]);
    } catch (Throwable $e) {
        $dep = null;
    }
    if ($dep !== null) {
        pmstoreCotasRegistrarLegado($db, $slug);
        return ['ok' => true, 'precisa_cota' => true, 'ja_usa' => true,
            'legado' => true, 'cotas_resumo' => pmstoreCotasResumo($db, $slug)];
    }
    $resumo = pmstoreCotasResumo($db, $slug);
    if ($resumo['disponiveis'] > 0) {
        return ['ok' => true, 'precisa_cota' => true, 'ja_usa' => false,
            'cotas_resumo' => $resumo];
    }
    $row = pmstoreModuloRow($db, $slug);
    $nome = $row !== null && function_exists('moduleDisplayName')
        ? moduleDisplayName($row) : $slug;
    return ['ok' => false, 'precisa_cota' => true, 'ja_usa' => false,
        'codigo' => 'sem_cota', 'cotas_resumo' => $resumo,
        'erro' => 'Sem cota de uso p/ "' . $nome . '": '
            . $resumo['compradas'] . ' cota(s), ' . $resumo['em_uso']
            . ' em uso. Compre mais cotas na PM Store (1 cota = 1 MapOS/base) '
            . 'ou desinstale de uma base p/ liberar.'];
}

/** Consome 1 cota p/ esta base (idempotente se já usa). */
function pmstoreCotaConsumir(LocalDbAdapter $db, string $slug,
                             int $installationId, array $actor = []): array {
    $pode = pmstoreCotaPodeInstalar($db, $slug, $installationId);
    if (empty($pode['ok'])) return $pode;
    if (empty($pode['precisa_cota']) || !empty($pode['ja_usa'])) {
        return ['ok' => true, 'ja_usava' => !empty($pode['ja_usa']),
            'cotas_resumo' => $pode['cotas_resumo'] ?? null];
    }
    frenteCDbExec($db,
        "INSERT INTO ext_pmstore_cotas_uso (modulo_slug, installation_id,
            origem, status, consumida_em) VALUES (?, ?, 'compra', 'ativa', ?)",
        'sis', [$slug, $installationId, licencaAgoraUtc()]);
    $resumo = pmstoreCotasResumo($db, $slug);
    pmstoreAuditar($db, 'INFO', 'pmstore.cota_consumida',
        'PM Store cotas: 1 cota de ' . $slug . ' em uso na base #'
        . $installationId . ' (' . $resumo['disponiveis'] . ' disponível(is)).',
        $actor, ['modulo' => $slug, 'installation_id' => $installationId]);
    return ['ok' => true, 'ja_usava' => false, 'cotas_resumo' => $resumo];
}

/** Libera a cota desta base ao desinstalar/remover (idempotente). */
function pmstoreCotaLiberar(LocalDbAdapter $db, string $slug,
                            int $installationId, string $motivo = '',
                            array $actor = []): array {
    ensurePmstoreSchema($db);
    $uso = pmstoreCotaUsoAtivo($db, $slug, $installationId);
    if ($uso === null) {
        return ['ok' => true, 'ja_liberada' => true,
            'cotas_resumo' => pmstoreCotasResumo($db, $slug)];
    }
    frenteCDbExec($db,
        "UPDATE ext_pmstore_cotas_uso SET status = 'liberada',
            liberada_em = ?, liberada_motivo = ?,
            updated_at = CURRENT_TIMESTAMP WHERE id = ?",
        'ssi', [licencaAgoraUtc(),
            substr($motivo !== '' ? $motivo : 'Desinstalado da base', 0, 255),
            (int)$uso['id']]);
    $resumo = pmstoreCotasResumo($db, $slug);
    pmstoreAuditar($db, 'INFO', 'pmstore.cota_liberada',
        'PM Store cotas: cota de ' . $slug . ' liberada da base #'
        . $installationId . ' (' . $resumo['disponiveis'] . ' disponível(is)).',
        $actor, ['modulo' => $slug, 'installation_id' => $installationId,
            'origem' => (string)$uso['origem']]);
    return ['ok' => true, 'ja_liberada' => false,
        'origem' => (string)$uso['origem'], 'cotas_resumo' => $resumo];
}

/**
 * Ações sugeridas p/ a UI ligar no index.php (backend pronto; nenhuma
 * rota HTTP é criada aqui). Formato: ação => [método, função, acesso].
 */
function pmstoreRotasUi(): array {
    return [
        'pmstore_catalogo' => ['GET', 'pmstoreCatalogo', 'logado'],
        'pmstore_detalhe' => ['GET', 'pmstoreDetalhe', 'logado'],
        'pmstore_comprar' => ['POST', 'pmstoreComprar', 'admin'],
        'pmstore_confirmar_pagamento' => ['POST', 'pmstoreConfirmarPagamento', 'super_admin'],
        'pmstore_cancelar_compra' => ['POST', 'pmstoreCancelarCompra', 'admin'],
        'pmstore_revogar_compra' => ['POST', 'pmstoreRevogarCompra', 'super_admin'],
        'pmstore_compras' => ['GET', 'pmstoreCompras', 'admin'],
        'pmstore_baixar' => ['GET', 'pmstoreBaixarZipVinculado', 'admin'],
        'pmstore_importar_direto' => ['POST', 'pmstoreImportarDireto', 'admin'],
        'pmstore_avaliar' => ['POST', 'pmstoreAvaliar', 'logado'],
        'pmstore_moderar_avaliacao' => ['POST', 'pmstoreModerarAvaliacao', 'super_admin'],
        'pmstore_salvar_produto' => ['POST', 'pmstoreSalvarProduto', 'super_admin'],
        'pmstore_resumo' => ['GET', 'pmstoreResumo', 'admin'],
        'pmstore_wiki' => ['GET', 'pmstoreWikiGerar', 'logado'],
        'pmstore_modo' => ['POST', 'pmstoreSalvarModo', 'super_admin'],
        'pmstore_config_loja' => ['POST', 'pmstoreSalvarConfigLoja', 'super_admin'],
        'pmstore_produto_loja' => ['POST', 'pmstoreSalvarProdutoLoja', 'super_admin'],
        'pmstore_publicar_produto' => ['POST', 'pmstorePublicarProduto', 'super_admin'],
        'pmstore_comprar_produto' => ['POST', 'pmstoreComprarProduto', 'admin'],
        'pmstore_creditos_inserir' => ['POST', 'pmstoreCreditosInserir', 'admin'],
        'pmstore_cotas_ajustar' => ['POST', 'pmstoreCotasAjustar', 'super_admin'],
        'pmstore_cotas_saldos' => ['GET', 'pmstoreCotasSaldos', 'admin'],
        'pmstore_atualizacoes' => ['GET', 'pmstoreAtualizacoes', 'admin'],
    ];
}
