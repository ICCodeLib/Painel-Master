<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: financeiro-painel
 * Financeiro do próprio Painel (cobrança SaaS billing*, créditos credit*, frenteC*).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Frente C — Faturamento de módulos, expansões do Painel e API de
 * conexão (geração posterior à 1.5.5m; ver docs/FATURAMENTO-MODULOS.md,
 * docs/EXPANSOES-PAINEL.md e docs/API-CONEXAO.md).
 *
 * Faturamento: preço por módulo (base e extra) com sobrescrita por
 * instalação, fatura discriminada por módulo instalado/ativo, baixa
 * manual, cancelamento com motivo e relatórios reutilizáveis. Valores
 * sempre em CENTAVOS (inteiro). Respeita o controle financeiro
 * desligável (financialControlEnabled): desligado, telas/rotas de
 * faturamento ficam inacessíveis e nada é cobrado nem bloqueado.
 * Inadimplência: aviso no Painel e, se o admin ligar
 * billing_block_on_overdue, bloqueio na API de módulos (1.7.0m;
 * ver inadimplenciaEstado no fim deste arquivo).
 *
 * Expansões do Painel: módulo com "target": "painel" no manifesto.
 * Não grava arquivo na base e NÃO executa PHP do pacote: só arquivos
 * declarativos (HTML/JS/CSS/JSON/imagens) extraídos para
 * storage/modules/<slug>/, servidos pelo Painel em iframe sandboxed,
 * falando com a API de conexão por ponte (postMessage) com escopos
 * declarados no manifesto. Só admin do Painel por padrão.
 *
 * API de conexão: leitura com chave escopada (só hash gravado),
 * revogação, expiração opcional, auditoria de uso e rate-limit
 * simples. Nunca expõe credencial/token/login de base.
 * ===================================================================== */

/* =====================================================================
 * Descrição humana de lançamento financeiro (geração 1.6.25m)
 * ---------------------------------------------------------------------
 * Helper ÚNICO p/ montar a descrição visível de todo lançamento que o
 * Painel gera na base (POST lancamentos e vendas|os/{id}/faturar) e das
 * movimentações financeiras próprias exibidas ao usuário (Crediário).
 * Padrão (captura do Edgar): "Venda PDV • Caixa 1 • Venda Nº 2123 •
 * Crediário do Cliente • Operador: Edgar Meireles" — origem • caixa/
 * contexto • número (venda/OS/pedido/compra/código) • forma • parcela/
 * período/quantidade • operador/responsável • cliente/fornecedor.
 * UUID/chave de idempotência NUNCA entra: fica nas tabelas próprias
 * (uuid UNIQUE) e na auditoria; qualquer UUID que venha num campo é
 * removido aqui (defesa em profundidade). Limite 255 = VARCHAR da
 * coluna descricao de lancamentos na base; ao estourar, corta primeiro
 * contraparte/detalhe, nunca origem/número/forma.
 * Ver docs/PADRAO-FINANCEIRO-MODULOS.md.
 * ===================================================================== */

/** Remove UUIDs e chaves hex longas de um texto visível. */
function pmDescricaoLimparChaves(string $texto): string {
    $texto = preg_replace('/\b[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\b/', '', $texto);
    $texto = preg_replace('/\b[0-9a-fA-F]{32,}\b/', '', (string)$texto);
    $texto = preg_replace('/\s*•\s*•\s*/u', ' • ', (string)$texto);
    $texto = preg_replace('/\s{2,}/u', ' ', (string)$texto);
    return trim((string)$texto, " \t•·-");
}

/**
 * Monta a descrição legível do lançamento a partir do contexto.
 * Chaves aceitas (todas opcionais, exceto origem):
 *  origem, contexto (ex.: "Caixa 1"), numero (ex.: "Venda Nº 2123",
 *  "Compra CMP-000123"), forma, parcela (ex.: "Parcela 2/6",
 *  "Adiantamento", "3 parcelas"), periodo (ex.: "01/12/2026 a
 *  31/12/2026", "Competência 12/2026"), quantidade (ex.: "12 entregas"),
 *  detalhe (texto curto livre, ex.: serviço do terceirizado),
 *  operador (vira "Operador: X"; use responsavel p/ outro rótulo),
 *  responsavel (ex.: "Responsável: X" já rotulado ou só o nome),
 *  contraparte (cliente/fornecedor/funcionário/entregador, nome puro).
 */
function pmDescricaoLancamento(array $ctx): string {
    $limpar = fn($v): string => pmDescricaoLimparChaves(trim((string)($v ?? '')));
    $partes = []; // [texto, prioridade de corte: maior corta primeiro]
    $add = function (string $texto, int $corte = 0) use (&$partes): void {
        if ($texto !== '') $partes[] = [$texto, $corte];
    };
    $add($limpar($ctx['origem'] ?? 'Lançamento'));
    $add($limpar($ctx['contexto'] ?? ''));
    $add($limpar($ctx['numero'] ?? ''));
    $add($limpar($ctx['forma'] ?? ''));
    $add($limpar($ctx['parcela'] ?? ''));
    $add($limpar($ctx['periodo'] ?? ''), 1);
    $add($limpar($ctx['quantidade'] ?? ''), 1);
    $add($limpar($ctx['detalhe'] ?? ''), 2);
    $operador = $limpar($ctx['operador'] ?? '');
    if ($operador !== '') $add('Operador: ' . $operador, 1);
    $responsavel = $limpar($ctx['responsavel'] ?? '');
    if ($responsavel !== '' && $responsavel !== $operador) {
        $add(str_contains($responsavel, ':') ? $responsavel : 'Responsável: ' . $responsavel, 1);
    }
    $contraparte = $limpar($ctx['contraparte'] ?? '');
    if ($contraparte !== '') $add($contraparte, 3);
    if (!$partes) return 'Lançamento';
    $montar = fn(array $ps): string => implode(' • ', array_column($ps, 0));
    // Estourou 255: encurta as partes mais cortáveis (contraparte,
    // detalhe, período...) até caber; origem/número/forma ficam.
    while (mb_strlen($montar($partes)) > 255) {
        $alvo = -1; $maiorCorte = 0;
        foreach ($partes as $i => $parte) {
            if ($parte[1] >= $maiorCorte && mb_strlen($parte[0]) > 12) {
                $maiorCorte = $parte[1]; $alvo = $i;
            }
        }
        if ($alvo < 0) break;
        $excesso = mb_strlen($montar($partes)) - 255;
        $novo = mb_substr($partes[$alvo][0], 0, max(0, mb_strlen($partes[$alvo][0]) - $excesso));
        $partes[$alvo][0] = rtrim($novo, " •·-");
        if ($partes[$alvo][0] === '') array_splice($partes, $alvo, 1);
    }
    return mb_substr($montar($partes), 0, 255);
}

/** Executa DDL idempotente (SQLite e MySQLi) sem derrubar a tela. */
function frenteCExecDdl(LocalDbAdapter $db, array $sqlite, array $mysql): void {
    foreach (($db->driver === 'sqlite' ? $sqlite : $mysql) as $sql) {
        try { $db->query($sql); } catch (Throwable $e) { /* já existe */ }
    }
}

/** SELECT com bind no padrão do Core; retorna todas as linhas. */
function frenteCDbAll(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): array {
    $st = $db->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

function frenteCDbOne(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): ?array {
    $rows = frenteCDbAll($db, $sql, $types, $params);
    return $rows[0] ?? null;
}

function frenteCDbExec(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): void {
    $st = $db->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $st->close();
}

/* ---------------------------------------------------------------------
 * Faturamento de módulos — schema
 * ------------------------------------------------------------------- */

function ensureBillingSchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_module_prices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_slug TEXT NOT NULL,
            installation_id INTEGER NOT NULL DEFAULT 0,
            price_cents INTEGER NOT NULL DEFAULT 0,
            period_type TEXT NOT NULL DEFAULT 'mensal',
            active INTEGER NOT NULL DEFAULT 1,
            notes TEXT NULL,
            created_by TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(module_slug, installation_id)
        )",
        "CREATE TABLE IF NOT EXISTS ext_billing_invoices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            client_name TEXT NOT NULL DEFAULT '',
            reference_period TEXT NOT NULL,
            period_start TEXT NOT NULL,
            period_end TEXT NOT NULL,
            due_date TEXT NOT NULL,
            total_cents INTEGER NOT NULL DEFAULT 0,
            paid_cents INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'aberta',
            dedupe_key TEXT NOT NULL UNIQUE,
            cancel_reason TEXT NULL,
            created_by TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_billing_inv_inst ON ext_billing_invoices(installation_id, reference_period)",
        "CREATE INDEX IF NOT EXISTS idx_billing_inv_status ON ext_billing_invoices(status, due_date)",
        "CREATE TABLE IF NOT EXISTS ext_billing_invoice_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            invoice_id INTEGER NOT NULL,
            module_slug TEXT NOT NULL,
            module_name TEXT NOT NULL DEFAULT '',
            period_type TEXT NOT NULL DEFAULT 'mensal',
            price_cents INTEGER NOT NULL DEFAULT 0,
            quantity INTEGER NOT NULL DEFAULT 1,
            total_cents INTEGER NOT NULL DEFAULT 0,
            price_source TEXT NOT NULL DEFAULT 'padrao',
            installed_version TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_billing_items_invoice ON ext_billing_invoice_items(invoice_id)",
        "CREATE INDEX IF NOT EXISTS idx_billing_items_slug ON ext_billing_invoice_items(module_slug)",
        "CREATE TABLE IF NOT EXISTS ext_billing_payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            invoice_id INTEGER NOT NULL,
            amount_cents INTEGER NOT NULL DEFAULT 0,
            paid_at TEXT NOT NULL,
            method TEXT NOT NULL DEFAULT 'manual',
            notes TEXT NULL,
            recorded_by TEXT NOT NULL DEFAULT '',
            recorded_by_email TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_billing_pay_invoice ON ext_billing_payments(invoice_id)",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_module_prices (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            module_slug VARCHAR(140) NOT NULL,
            installation_id INT NOT NULL DEFAULT 0,
            price_cents BIGINT NOT NULL DEFAULT 0,
            period_type VARCHAR(16) NOT NULL DEFAULT 'mensal',
            active TINYINT(1) NOT NULL DEFAULT 1,
            notes TEXT NULL,
            created_by VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_module_price (module_slug, installation_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_billing_invoices (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            client_name VARCHAR(180) NOT NULL DEFAULT '',
            reference_period VARCHAR(7) NOT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            due_date DATE NOT NULL,
            total_cents BIGINT NOT NULL DEFAULT 0,
            paid_cents BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL DEFAULT 'aberta',
            dedupe_key VARCHAR(80) NOT NULL,
            cancel_reason TEXT NULL,
            created_by VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_billing_dedupe (dedupe_key),
            KEY idx_billing_inv_inst (installation_id, reference_period),
            KEY idx_billing_inv_status (status, due_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_billing_invoice_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_id INT NOT NULL,
            module_slug VARCHAR(140) NOT NULL,
            module_name VARCHAR(180) NOT NULL DEFAULT '',
            period_type VARCHAR(16) NOT NULL DEFAULT 'mensal',
            price_cents BIGINT NOT NULL DEFAULT 0,
            quantity INT NOT NULL DEFAULT 1,
            total_cents BIGINT NOT NULL DEFAULT 0,
            price_source VARCHAR(16) NOT NULL DEFAULT 'padrao',
            installed_version VARCHAR(40) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_billing_items_invoice (invoice_id),
            KEY idx_billing_items_slug (module_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_billing_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            invoice_id INT NOT NULL,
            amount_cents BIGINT NOT NULL DEFAULT 0,
            paid_at DATE NOT NULL,
            method VARCHAR(60) NOT NULL DEFAULT 'manual',
            notes TEXT NULL,
            recorded_by VARCHAR(180) NOT NULL DEFAULT '',
            recorded_by_email VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_billing_pay_invoice (invoice_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

/** Períodos de preço aceitos. */
function billingPeriodTypes(): array {
    return ['diario' => 'Diário (créditos)', 'mensal' => 'Mensal', 'anual' => 'Anual', 'unico' => 'Único'];
}

/** Status de fatura de módulos. */
function billingInvoiceStatuses(): array {
    return ['aberta' => 'Aberta', 'paga' => 'Paga', 'vencida' => 'Vencida', 'cancelada' => 'Cancelada'];
}

/**
 * Converte valor digitado (149, 149.90, 149,90, 1.234,56) em centavos.
 * Retorna null se não for um valor válido >= 0.
 */
function billingParseMoneyToCents(string $raw): ?int {
    $s = trim(str_replace(['R$', ' '], '', $raw));
    if ($s === '' || !preg_match('/^[0-9.,]+$/', $s)) return null;
    if (str_contains($s, ',')) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    if (!is_numeric($s)) return null;
    $cents = (int)round(((float)$s) * 100);
    return $cents >= 0 ? $cents : null;
}

/** Slug reservado do preço do módulo base (vale para qualquer base). */
function billingBasePriceSlug(): string { return 'base'; }

/**
 * Preço efetivo de um módulo numa instalação: sobrescrita da instalação
 * (installation_id > 0) vence o padrão do catálogo (installation_id = 0).
 * Sobrescrita inativa = isenção naquela instalação (retorna null com
 * 'exempt' => true). Sem preço ou preço inativo = não cobra (null).
 */
function billingPriceFor(LocalDbAdapter $db, string $slug, int $installationId): ?array {
    ensureBillingSchema($db);
    $row = null;
    if ($installationId > 0) {
        $row = frenteCDbOne($db,
            'SELECT * FROM ext_module_prices WHERE module_slug = ? AND installation_id = ? LIMIT 1',
            'si', [$slug, $installationId]);
        if ($row) {
            if (empty($row['active'])) return ['exempt' => true, 'source' => 'instalacao'] + $row;
            return ['source' => 'instalacao'] + $row;
        }
    }
    $row = frenteCDbOne($db,
        'SELECT * FROM ext_module_prices WHERE module_slug = ? AND installation_id = 0 LIMIT 1',
        's', [$slug]);
    if (!$row || empty($row['active'])) return null;
    return ['source' => 'padrao'] + $row;
}

/** Salva (cria/atualiza) preço padrão ou sobrescrita. Audita. */
function billingSavePrice(LocalDbAdapter $db, string $slug, int $installationId, int $priceCents, string $periodType, bool $active, string $notes, array $actor): array {
    ensureBillingSchema($db);
    $slug = trim($slug);
    if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9:_-]*$/', $slug)) {
        return ['ok' => false, 'error' => 'Módulo inválido para preço.'];
    }
    if (!isset(billingPeriodTypes()[$periodType])) $periodType = 'mensal';
    if ($priceCents < 0) return ['ok' => false, 'error' => 'Preço não pode ser negativo.'];
    $existing = frenteCDbOne($db,
        'SELECT id FROM ext_module_prices WHERE module_slug = ? AND installation_id = ? LIMIT 1',
        'si', [$slug, $installationId]);
    if ($existing) {
        frenteCDbExec($db,
            'UPDATE ext_module_prices SET price_cents = ?, period_type = ?, active = ?, notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'isisi', [$priceCents, $periodType, $active ? 1 : 0, $notes, (int)$existing['id']]);
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_module_prices (module_slug, installation_id, price_cents, period_type, active, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            'siisiss', [$slug, $installationId, $priceCents, $periodType, $active ? 1 : 0, $notes, (string)($actor['name'] ?? '')]);
    }
    recordAudit($db, 'SUCCESS', 'financeiro', 'billing.price.save',
        'Preço de "' . $slug . '" ' . ($installationId > 0 ? 'na instalação #' . $installationId : '(padrão do catálogo)')
        . ' = ' . formatBRL($priceCents) . ' / ' . $periodType . ($active ? '' : ' (inativo)'), $actor);
    return ['ok' => true];
}

/** Remove preço (padrão ou sobrescrita). Audita. */
function billingDeletePrice(LocalDbAdapter $db, int $priceId, array $actor): array {
    ensureBillingSchema($db);
    $row = frenteCDbOne($db, 'SELECT * FROM ext_module_prices WHERE id = ? LIMIT 1', 'i', [$priceId]);
    if (!$row) return ['ok' => false, 'error' => 'Preço não encontrado.'];
    frenteCDbExec($db, 'DELETE FROM ext_module_prices WHERE id = ?', 'i', [$priceId]);
    recordAudit($db, 'WARN', 'financeiro', 'billing.price.delete',
        'Preço removido: "' . $row['module_slug'] . '" instalação ' . (int)$row['installation_id'], $actor);
    return ['ok' => true];
}

/**
 * O item de período anual/único já foi cobrado desta instalação?
 * Anual: cobrado nos últimos 11 meses (fatura não cancelada) não repete.
 * Único: cobrado alguma vez (não cancelada) não repete.
 */
function billingPeriodAlreadyCharged(LocalDbAdapter $db, int $installationId, string $slug, string $periodType, string $referencePeriod): bool {
    if ($periodType === 'mensal') return false;
    $rows = frenteCDbAll($db,
        "SELECT i.reference_period FROM ext_billing_invoice_items it
         JOIN ext_billing_invoices i ON i.id = it.invoice_id
         WHERE i.installation_id = ? AND it.module_slug = ? AND it.period_type = ?
           AND i.status <> 'cancelada' AND i.reference_period <= ?
         ORDER BY i.reference_period DESC LIMIT 1",
        'isss', [$installationId, $slug, $periodType, $referencePeriod]);
    if (empty($rows)) return false;
    if ($periodType === 'unico') return true;
    // anual: só repete depois de 12 meses da última cobrança
    $last = (string)$rows[0]['reference_period'];
    $months = ((int)substr($referencePeriod, 0, 4) - (int)substr($last, 0, 4)) * 12
        + ((int)substr($referencePeriod, 5, 2) - (int)substr($last, 5, 2));
    return $months < 12;
}

/**
 * Itens que entrariam na fatura de uma instalação no período: módulo
 * base (preço 'base' ou 'base:<tipo>') + módulos extras/integradores
 * instalados e ATIVOS na instalação com preço efetivo > 0. Expansões
 * do Painel não entram (são do Painel, não da instalação).
 */
function billingInvoiceItemsPreview(LocalDbAdapter $db, array $installation, string $referencePeriod): array {
    ensureBillingSchema($db);
    $instId = (int)$installation['id'];
    $items = [];
    $baseType = strtolower(trim((string)($installation['base_type'] ?? 'mapos')));
    $basePrice = billingPriceFor($db, 'base:' . $baseType, $instId)
        ?? billingPriceFor($db, billingBasePriceSlug(), $instId);
    if ($basePrice && empty($basePrice['exempt']) && (int)$basePrice['price_cents'] > 0
        && ($basePrice['period_type'] ?? '') !== 'diario'
        && !billingPeriodAlreadyCharged($db, $instId, (string)$basePrice['module_slug'], (string)$basePrice['period_type'], $referencePeriod)) {
        $items[] = [
            'module_slug' => (string)$basePrice['module_slug'],
            'module_name' => 'Módulo base (' . $baseType . ') — ' . (string)$installation['name'],
            'period_type' => (string)$basePrice['period_type'],
            'price_cents' => (int)$basePrice['price_cents'],
            'quantity' => 1,
            'total_cents' => (int)$basePrice['price_cents'],
            'price_source' => (string)$basePrice['source'],
            'installed_version' => (string)($installation['mapos_version'] ?? ''),
        ];
    }
    $deps = frenteCDbAll($db,
        "SELECT d.installed_version, m.slug, m.name, m.display_name, m.manifest_json
         FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id
         WHERE d.installation_id = ? AND d.status = 'active'
         ORDER BY m.name ASC",
        'i', [$instId]);
    foreach ($deps as $dep) {
        if (moduleTargetIsPainel($dep)) continue;
        $price = billingPriceFor($db, (string)$dep['slug'], $instId);
        if (!$price || !empty($price['exempt']) || (int)$price['price_cents'] <= 0) continue;
        if (($price['period_type'] ?? '') === 'diario') continue; // diario = creditos, nao fatura
        if (billingPeriodAlreadyCharged($db, $instId, (string)$dep['slug'], (string)$price['period_type'], $referencePeriod)) continue;
        $items[] = [
            'module_slug' => (string)$dep['slug'],
            'module_name' => moduleDisplayName($dep),
            'period_type' => (string)$price['period_type'],
            'price_cents' => (int)$price['price_cents'],
            'quantity' => 1,
            'total_cents' => (int)$price['price_cents'],
            'price_source' => (string)$price['source'],
            'installed_version' => (string)$dep['installed_version'],
        ];
    }
    return $items;
}

/** Marca faturas abertas vencidas (due_date < hoje). Idempotente. */
function billingRefreshOverdue(LocalDbAdapter $db): int {
    ensureBillingSchema($db);
    $before = frenteCDbOne($db,
        "SELECT COUNT(*) AS c FROM ext_billing_invoices WHERE status = 'aberta' AND due_date < ?", 's', [date('Y-m-d')]);
    frenteCDbExec($db,
        "UPDATE ext_billing_invoices SET status = 'vencida', updated_at = CURRENT_TIMESTAMP WHERE status = 'aberta' AND due_date < ?",
        's', [date('Y-m-d')]);
    return (int)($before['c'] ?? 0);
}

/**
 * Gera a fatura de módulos de UMA instalação no período (YYYY-MM).
 * Não duplica: fatura não cancelada do mesmo período/instalação é
 * devolvida como 'skipped'. Sem itens com preço, não gera fatura.
 */
function billingGenerateInvoice(LocalDbAdapter $db, int $installationId, string $referencePeriod, string $dueDate, array $actor): array {
    ensureBillingSchema($db);
    if (!financialControlEnabled($db)) {
        return ['ok' => false, 'error' => 'Controle financeiro desativado em Administração; nada é cobrado.'];
    }
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $referencePeriod)) {
        return ['ok' => false, 'error' => 'Período de referência inválido (use AAAA-MM).'];
    }
    $inst = frenteCDbOne($db, 'SELECT * FROM ext_installations WHERE id = ? LIMIT 1', 'i', [$installationId]);
    if (!$inst) return ['ok' => false, 'error' => 'Instalação não encontrada.'];
    $existing = frenteCDbOne($db,
        "SELECT id, status FROM ext_billing_invoices WHERE installation_id = ? AND reference_period = ? AND status <> 'cancelada' LIMIT 1",
        'is', [$installationId, $referencePeriod]);
    if ($existing) {
        return ['ok' => true, 'skipped' => true, 'invoiceId' => (int)$existing['id'],
            'message' => 'Fatura de ' . $referencePeriod . ' já existe para ' . $inst['name'] . ' (#' . (int)$existing['id'] . ', ' . $existing['status'] . '); não duplicada.'];
    }
    $items = billingInvoiceItemsPreview($db, $inst, $referencePeriod);
    if (empty($items)) {
        return ['ok' => true, 'skipped' => true, 'invoiceId' => 0,
            'message' => $inst['name'] . ': nenhum módulo ativo com preço no período; fatura não gerada.'];
    }
    $total = 0;
    foreach ($items as $it) $total += (int)$it['total_cents'];
    $periodStart = $referencePeriod . '-01';
    $periodEnd = date('Y-m-t', strtotime($periodStart));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
        $sub = frenteCDbOne($db, 'SELECT due_day FROM ext_subscriptions WHERE installation_id = ? LIMIT 1', 'i', [$installationId]);
        $dueDay = max(1, min(28, (int)($sub['due_day'] ?? 10)));
        $dueDate = $referencePeriod . '-' . str_pad((string)$dueDay, 2, '0', STR_PAD_LEFT);
    }
    $sub = frenteCDbOne($db, 'SELECT client_name FROM ext_subscriptions WHERE installation_id = ? LIMIT 1', 'i', [$installationId]);
    $clientName = trim((string)($sub['client_name'] ?? '')) ?: (string)$inst['name'];
    $status = $dueDate < date('Y-m-d') ? 'vencida' : 'aberta';
    frenteCDbExec($db,
        'INSERT INTO ext_billing_invoices (installation_id, client_name, reference_period, period_start, period_end, due_date, total_cents, paid_cents, status, dedupe_key, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)',
        'isssssisss',
        [$installationId, $clientName, $referencePeriod, $periodStart, $periodEnd, $dueDate, $total, $status,
         $installationId . ':' . $referencePeriod, (string)($actor['name'] ?? '')]);
    $invoiceId = $db->lastInsertId();
    foreach ($items as $it) {
        frenteCDbExec($db,
            'INSERT INTO ext_billing_invoice_items (invoice_id, module_slug, module_name, period_type, price_cents, quantity, total_cents, price_source, installed_version)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'isssiiiss',
            [$invoiceId, $it['module_slug'], $it['module_name'], $it['period_type'], $it['price_cents'],
             $it['quantity'], $it['total_cents'], $it['price_source'], $it['installed_version']]);
    }
    recordAudit($db, 'INFO', 'financeiro', 'billing.invoice.create',
        'Fatura de módulos #' . $invoiceId . ' (' . $referencePeriod . ') gerada para ' . $clientName
        . ': ' . count($items) . ' item(ns), ' . formatBRL($total) . ', vence ' . $dueDate . '.', $actor);
    return ['ok' => true, 'skipped' => false, 'invoiceId' => $invoiceId, 'totalCents' => $total,
        'items' => count($items), 'message' => 'Fatura #' . $invoiceId . ' de ' . $inst['name'] . ' gerada: ' . formatBRL($total) . '.'];
}

/** Gera faturas do período para todas as instalações (recorrente simples). */
function billingGenerateForPeriod(LocalDbAdapter $db, string $referencePeriod, array $actor): array {
    ensureBillingSchema($db);
    if (!financialControlEnabled($db)) {
        return ['ok' => false, 'error' => 'Controle financeiro desativado em Administração; nada é cobrado.'];
    }
    $summary = ['created' => 0, 'skipped' => 0, 'totalCents' => 0, 'messages' => []];
    foreach (frenteCDbAll($db, 'SELECT id FROM ext_installations ORDER BY id ASC') as $inst) {
        $res = billingGenerateInvoice($db, (int)$inst['id'], $referencePeriod, '', $actor);
        if (!empty($res['ok']) && empty($res['skipped'])) {
            $summary['created']++;
            $summary['totalCents'] += (int)($res['totalCents'] ?? 0);
        } else {
            $summary['skipped']++;
        }
        if (!empty($res['message'])) $summary['messages'][] = (string)$res['message'];
        if (empty($res['ok']) && !empty($res['error'])) $summary['messages'][] = (string)$res['error'];
    }
    return ['ok' => true] + $summary;
}

/**
 * Baixa manual (total ou parcial): registra pagamento com data, forma,
 * observação e quem registrou. Fatura vira 'paga' quando paid >= total.
 */
function billingRegisterPayment(LocalDbAdapter $db, int $invoiceId, int $amountCents, string $paidAt, string $method, string $notes, array $actor): array {
    ensureBillingSchema($db);
    if (!financialControlEnabled($db)) {
        return ['ok' => false, 'error' => 'Controle financeiro desativado em Administração.'];
    }
    $inv = frenteCDbOne($db, 'SELECT * FROM ext_billing_invoices WHERE id = ? LIMIT 1', 'i', [$invoiceId]);
    if (!$inv) return ['ok' => false, 'error' => 'Fatura não encontrada.'];
    if ($inv['status'] === 'cancelada') return ['ok' => false, 'error' => 'Fatura cancelada não recebe pagamento.'];
    if ($inv['status'] === 'paga') return ['ok' => false, 'error' => 'Fatura já está paga.'];
    $remaining = (int)$inv['total_cents'] - (int)$inv['paid_cents'];
    if ($amountCents <= 0) $amountCents = $remaining;
    if ($amountCents > $remaining) {
        return ['ok' => false, 'error' => 'Valor maior que o saldo da fatura (' . formatBRL($remaining) . ').'];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidAt)) $paidAt = date('Y-m-d');
    $method = trim($method) !== '' ? trim($method) : 'manual';
    frenteCDbExec($db,
        'INSERT INTO ext_billing_payments (invoice_id, amount_cents, paid_at, method, notes, recorded_by, recorded_by_email) VALUES (?, ?, ?, ?, ?, ?, ?)',
        'iisssss', [$invoiceId, $amountCents, $paidAt, $method, $notes,
            (string)($actor['name'] ?? ''), (string)($actor['email'] ?? '')]);
    $paid = (int)$inv['paid_cents'] + $amountCents;
    $status = $paid >= (int)$inv['total_cents'] ? 'paga' : ((string)$inv['due_date'] < date('Y-m-d') ? 'vencida' : 'aberta');
    frenteCDbExec($db,
        'UPDATE ext_billing_invoices SET paid_cents = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
        'isi', [$paid, $status, $invoiceId]);
    recordAudit($db, 'SUCCESS', 'financeiro', 'billing.invoice.payment',
        'Pagamento de ' . formatBRL($amountCents) . ' registrado na fatura de módulos #' . $invoiceId
        . ' (' . $method . ', ' . $paidAt . '); status: ' . $status . '.', $actor);
    return ['ok' => true, 'status' => $status, 'paidCents' => $paid,
        'message' => 'Pagamento registrado na fatura #' . $invoiceId . ' (' . $status . ').'];
}

/** Cancela fatura com motivo (obrigatório). Libera o período p/ regerar. */
function billingCancelInvoice(LocalDbAdapter $db, int $invoiceId, string $reason, array $actor): array {
    ensureBillingSchema($db);
    $reason = trim($reason);
    if ($reason === '') return ['ok' => false, 'error' => 'Informe o motivo do cancelamento.'];
    $inv = frenteCDbOne($db, 'SELECT * FROM ext_billing_invoices WHERE id = ? LIMIT 1', 'i', [$invoiceId]);
    if (!$inv) return ['ok' => false, 'error' => 'Fatura não encontrada.'];
    if ($inv['status'] === 'cancelada') return ['ok' => false, 'error' => 'Fatura já cancelada.'];
    if ($inv['status'] === 'paga') return ['ok' => false, 'error' => 'Fatura paga não pode ser cancelada (estorno é manual/auditado à parte).'];
    frenteCDbExec($db,
        "UPDATE ext_billing_invoices SET status = 'cancelada', cancel_reason = ?, dedupe_key = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
        'ssi', [$reason, $inv['dedupe_key'] . ':cancelada:' . $invoiceId, $invoiceId]);
    recordAudit($db, 'WARN', 'financeiro', 'billing.invoice.cancel',
        'Fatura de módulos #' . $invoiceId . ' cancelada. Motivo: ' . $reason, $actor);
    return ['ok' => true, 'message' => 'Fatura #' . $invoiceId . ' cancelada.'];
}

/** Faturas com itens e pagamentos (tela e API). */
function billingListInvoices(LocalDbAdapter $db, array $filters = []): array {
    ensureBillingSchema($db);
    billingRefreshOverdue($db);
    $where = [];
    $types = '';
    $params = [];
    if (!empty($filters['installation_id'])) { $where[] = 'i.installation_id = ?'; $types .= 'i'; $params[] = (int)$filters['installation_id']; }
    if (!empty($filters['status'])) { $where[] = 'i.status = ?'; $types .= 's'; $params[] = (string)$filters['status']; }
    if (!empty($filters['reference_period'])) { $where[] = 'i.reference_period = ?'; $types .= 's'; $params[] = (string)$filters['reference_period']; }
    $limit = max(1, min(500, (int)($filters['limit'] ?? 100)));
    $sql = 'SELECT i.*, inst.name AS installation_name FROM ext_billing_invoices i
            LEFT JOIN ext_installations inst ON inst.id = i.installation_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY i.id DESC LIMIT ' . $limit;
    $invoices = frenteCDbAll($db, $sql, $types, $params);
    foreach ($invoices as &$inv) {
        $inv['items'] = frenteCDbAll($db,
            'SELECT module_slug, module_name, period_type, price_cents, quantity, total_cents, price_source, installed_version
             FROM ext_billing_invoice_items WHERE invoice_id = ? ORDER BY id ASC', 'i', [(int)$inv['id']]);
        $inv['payments'] = frenteCDbAll($db,
            'SELECT amount_cents, paid_at, method, notes, recorded_by, created_at
             FROM ext_billing_payments WHERE invoice_id = ? ORDER BY id DESC', 'i', [(int)$inv['id']]);
        $inv['balance_cents'] = max(0, (int)$inv['total_cents'] - (int)$inv['paid_cents']);
        $inv['days_overdue'] = $inv['status'] === 'vencida'
            ? max(0, (int)floor((strtotime(date('Y-m-d')) - strtotime((string)$inv['due_date'])) / 86400)) : 0;
    }
    unset($inv);
    return $invoices;
}

/**
 * Relatórios de faturamento reutilizáveis (tela própria, API de conexão
 * e registro para a área de relatórios centralizados).
 * Período por reference_period (AAAA-MM), inclusivo; vazio = tudo.
 */
function billingReports(LocalDbAdapter $db, string $fromPeriod = '', string $toPeriod = ''): array {
    ensureBillingSchema($db);
    billingRefreshOverdue($db);
    $where = "i.status <> 'cancelada'";
    $types = '';
    $params = [];
    if (preg_match('/^\d{4}-\d{2}$/', $fromPeriod)) { $where .= ' AND i.reference_period >= ?'; $types .= 's'; $params[] = $fromPeriod; }
    if (preg_match('/^\d{4}-\d{2}$/', $toPeriod)) { $where .= ' AND i.reference_period <= ?'; $types .= 's'; $params[] = $toPeriod; }
    $byModule = frenteCDbAll($db,
        "SELECT it.module_slug, MAX(it.module_name) AS module_name, it.period_type,
                COUNT(DISTINCT i.id) AS invoices, SUM(it.total_cents) AS billed_cents
         FROM ext_billing_invoice_items it JOIN ext_billing_invoices i ON i.id = it.invoice_id
         WHERE {$where}
         GROUP BY it.module_slug, it.period_type ORDER BY billed_cents DESC", $types, $params);
    $byInstallation = frenteCDbAll($db,
        "SELECT i.installation_id, MAX(i.client_name) AS client_name, MAX(inst.name) AS installation_name,
                COUNT(*) AS invoices, SUM(i.total_cents) AS billed_cents, SUM(i.paid_cents) AS paid_cents,
                SUM(CASE WHEN i.status IN ('aberta','vencida') THEN i.total_cents - i.paid_cents ELSE 0 END) AS open_cents
         FROM ext_billing_invoices i LEFT JOIN ext_installations inst ON inst.id = i.installation_id
         WHERE {$where}
         GROUP BY i.installation_id ORDER BY billed_cents DESC", $types, $params);
    $overdue = [];
    $overdueTotal = 0;
    foreach (frenteCDbAll($db,
        "SELECT i.id, i.installation_id, i.client_name, inst.name AS installation_name,
                i.reference_period, i.due_date, i.total_cents, i.paid_cents
         FROM ext_billing_invoices i LEFT JOIN ext_installations inst ON inst.id = i.installation_id
         WHERE i.status = 'vencida' ORDER BY i.due_date ASC") as $row) {
        $balance = max(0, (int)$row['total_cents'] - (int)$row['paid_cents']);
        $row['balance_cents'] = $balance;
        $row['days_overdue'] = max(0, (int)floor((strtotime(date('Y-m-d')) - strtotime((string)$row['due_date'])) / 86400));
        $overdueTotal += $balance;
        $overdue[] = $row;
    }
    $totals = frenteCDbOne($db,
        "SELECT COUNT(*) AS invoices, COALESCE(SUM(total_cents),0) AS billed_cents,
                COALESCE(SUM(paid_cents),0) AS paid_cents,
                COALESCE(SUM(CASE WHEN status IN ('aberta','vencida') THEN total_cents - paid_cents ELSE 0 END),0) AS open_cents
         FROM ext_billing_invoices i WHERE {$where}", $types, $params) ?: [];
    return [
        'fromPeriod' => $fromPeriod, 'toPeriod' => $toPeriod,
        'byModule' => $byModule, 'byInstallation' => $byInstallation,
        'overdue' => $overdue, 'overdueTotalCents' => $overdueTotal,
        'totals' => $totals,
    ];
}

/**
 * Registro dos relatórios de faturamento para a área de relatórios
 * centralizados (outra frente consome id/título/descrição/fonte).
 */
function billingReportRegistry(): array {
    return [
        ['id' => 'faturamento-modulos-por-modulo', 'title' => 'Faturamento por módulo',
         'description' => 'Total faturado por módulo (base e extras) no período, com nº de faturas.',
         'source' => 'billingReports()[byModule]', 'apiRoute' => 'billing/reports'],
        ['id' => 'faturamento-modulos-por-empresa', 'title' => 'Faturamento por empresa/instalação',
         'description' => 'Faturado, recebido e em aberto por empresa/instalação no período.',
         'source' => 'billingReports()[byInstallation]', 'apiRoute' => 'billing/reports'],
        ['id' => 'faturamento-modulos-inadimplencia', 'title' => 'Inadimplência de módulos',
         'description' => 'Faturas vencidas com dias de atraso e saldo, e total vencido.',
         'source' => 'billingReports()[overdue]', 'apiRoute' => 'billing/reports'],
        ['id' => 'creditos-saldo-por-empresa', 'title' => 'Saldo de créditos por empresa',
         'description' => 'Saldo atual de créditos por empresa/instalação, com sinalização de saldo baixo.',
         'source' => 'creditReports()[balances]', 'apiRoute' => 'credits/reports'],
        ['id' => 'creditos-consumo-modulo-dia', 'title' => 'Consumo de créditos por módulo/dia',
         'description' => 'Débitos de uso diário agrupados por dia e módulo.',
         'source' => 'creditReports()[consumptionByModuleDay]', 'apiRoute' => 'credits/reports'],
        ['id' => 'creditos-recargas', 'title' => 'Recargas de créditos',
         'description' => 'Créditos incluídos por empresa e fonte (manual/gateway/API).',
         'source' => 'creditReports()[recharges]', 'apiRoute' => 'credits/reports'],
    ];
}

/** Aviso de inadimplência para o Painel (nunca bloqueio). */
function billingOverdueWarning(LocalDbAdapter $db): ?array {
    if (!financialControlEnabled($db)) return null;
    $report = billingReports($db);
    if (empty($report['overdue'])) return null;
    return [
        'count' => count($report['overdue']),
        'totalCents' => (int)$report['overdueTotalCents'],
        'blockOnOverdue' => getSetting($db, 'billing_block_on_overdue', '0') === '1',
        'message' => count($report['overdue']) . ' fatura(s) de módulos vencida(s), '
            . formatBRL((int)$report['overdueTotalCents']) . ' em aberto. Nenhum módulo é bloqueado por isso.',
    ];
}

/* ---------------------------------------------------------------------
 * Controle de créditos por empresa/instalação (complemento Frente C)
 *
 * Unidade: 1 crédito = 1 centavo de real (saldo em centavos, inteiro).
 * R$ 1,00 comprado = 100 créditos. Preço 'diario' de módulo base/extra
 * é consumido em créditos: débito automático idempotente por
 * dia/instalação/módulo (dedupe_key única; rodar 2x não debita 2x).
 * Gatilho: botão manual "processar dia" e, ao abrir o Financeiro,
 * processamento do dia corrente (configurável). Sem cron garantido.
 * Saldo insuficiente: só aviso; saldo pode ficar negativo (consumo
 * registrado integralmente) e NUNCA bloqueia módulo — a configuração
 * credit_block_on_insufficient nasce desligada e não é aplicada em
 * nenhum caminho (decisão pendente do Edgar).
 * Gateway futuro: módulo de expansão do Painel (tipo gateway) credita
 * via API de conexão com escopo write:credits e idempotência por
 * external_key do pagamento (webhook/baixa). Ver docs.
 * ------------------------------------------------------------------- */

function ensureCreditSchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_credit_balances (
            installation_id INTEGER PRIMARY KEY,
            balance_cents INTEGER NOT NULL DEFAULT 0,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS ext_credit_ledger (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            entry_type TEXT NOT NULL,
            amount_cents INTEGER NOT NULL,
            balance_after_cents INTEGER NOT NULL DEFAULT 0,
            module_slug TEXT NULL,
            reference_date TEXT NULL,
            dedupe_key TEXT NULL UNIQUE,
            external_key TEXT NULL UNIQUE,
            source TEXT NOT NULL DEFAULT 'manual',
            reason TEXT NULL,
            actor_name TEXT NOT NULL DEFAULT '',
            actor_email TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_credit_ledger_inst ON ext_credit_ledger(installation_id, id)",
        "CREATE INDEX IF NOT EXISTS idx_credit_ledger_date ON ext_credit_ledger(reference_date, module_slug)",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_credit_balances (
            installation_id INT NOT NULL, balance_cents BIGINT NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (installation_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_credit_ledger (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL, entry_type VARCHAR(20) NOT NULL,
            amount_cents BIGINT NOT NULL, balance_after_cents BIGINT NOT NULL DEFAULT 0,
            module_slug VARCHAR(140) NULL, reference_date DATE NULL,
            dedupe_key VARCHAR(190) NULL, external_key VARCHAR(190) NULL,
            source VARCHAR(20) NOT NULL DEFAULT 'manual', reason TEXT NULL,
            actor_name VARCHAR(180) NOT NULL DEFAULT '', actor_email VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_credit_dedupe (dedupe_key),
            UNIQUE KEY uq_credit_external (external_key),
            KEY idx_credit_ledger_inst (installation_id, id),
            KEY idx_credit_ledger_date (reference_date, module_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

function creditBalanceCents(LocalDbAdapter $db, int $installationId): int {
    ensureCreditSchema($db);
    $row = frenteCDbOne($db, 'SELECT balance_cents FROM ext_credit_balances WHERE installation_id = ? LIMIT 1', 'i', [$installationId]);
    return (int)($row['balance_cents'] ?? 0);
}

/** Limite de saldo baixo (centavos), configurável em ext_settings. */
function creditLowBalanceLimitCents(LocalDbAdapter $db): int {
    return max(0, (int)getSetting($db, 'credit_low_balance_cents', '1000'));
}

/**
 * Lançamento único no extrato + atualização do saldo.
 * Idempotência: dedupe_key e/ou external_key já existentes devolvem o
 * lançamento anterior sem debitar/creditar de novo.
 */
function creditLedgerPost(LocalDbAdapter $db, array $entry, array $actor): array {
    ensureCreditSchema($db);
    $instId = (int)$entry['installation_id'];
    foreach (['dedupe_key', 'external_key'] as $keyField) {
        if (!empty($entry[$keyField])) {
            $existing = frenteCDbOne($db,
                "SELECT * FROM ext_credit_ledger WHERE {$keyField} = ? LIMIT 1", 's', [(string)$entry[$keyField]]);
            if ($existing) {
                return ['ok' => true, 'duplicate' => true, 'ledgerId' => (int)$existing['id'],
                    'balanceCents' => creditBalanceCents($db, $instId)];
            }
        }
    }
    $amount = (int)$entry['amount_cents'];
    $balance = creditBalanceCents($db, $instId) + $amount;
    frenteCDbExec($db,
        'INSERT INTO ext_credit_ledger (installation_id, entry_type, amount_cents, balance_after_cents,
            module_slug, reference_date, dedupe_key, external_key, source, reason, actor_name, actor_email)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'isiissssssss',
        [$instId, (string)$entry['entry_type'], $amount, $balance,
         $entry['module_slug'] ?? null, $entry['reference_date'] ?? null,
         $entry['dedupe_key'] ?? null, $entry['external_key'] ?? null,
         (string)($entry['source'] ?? 'manual'), $entry['reason'] ?? null,
         (string)($actor['name'] ?? ''), (string)($actor['email'] ?? '')]);
    $ledgerId = $db->lastInsertId();
    $existingBalance = frenteCDbOne($db, 'SELECT installation_id FROM ext_credit_balances WHERE installation_id = ? LIMIT 1', 'i', [$instId]);
    if ($existingBalance) {
        frenteCDbExec($db,
            'UPDATE ext_credit_balances SET balance_cents = ?, updated_at = CURRENT_TIMESTAMP WHERE installation_id = ?',
            'ii', [$balance, $instId]);
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_credit_balances (installation_id, balance_cents) VALUES (?, ?)', 'ii', [$instId, $balance]);
    }
    return ['ok' => true, 'duplicate' => false, 'ledgerId' => $ledgerId, 'balanceCents' => $balance];
}

/**
 * Inclusão de créditos (manual pelo admin ou gateway via API).
 * $externalKey = idempotência do pagamento (gateway/webhook).
 */
function creditAdd(LocalDbAdapter $db, int $installationId, int $amountCents, string $reason, array $actor, string $source = 'manual', ?string $externalKey = null): array {
    if (!financialControlEnabled($db)) {
        return ['ok' => false, 'error' => 'Controle financeiro desativado em Administração.'];
    }
    if ($amountCents <= 0) return ['ok' => false, 'error' => 'Valor de créditos deve ser positivo.'];
    if (trim($reason) === '' && $source === 'manual') return ['ok' => false, 'error' => 'Informe o motivo da inclusão de créditos.'];
    $inst = frenteCDbOne($db, 'SELECT name FROM ext_installations WHERE id = ? LIMIT 1', 'i', [$installationId]);
    if (!$inst) return ['ok' => false, 'error' => 'Instalação não encontrada.'];
    $res = creditLedgerPost($db, [
        'installation_id' => $installationId, 'entry_type' => 'credito',
        'amount_cents' => $amountCents, 'source' => $source,
        'reason' => $reason, 'external_key' => $externalKey,
    ], $actor);
    if (empty($res['duplicate'])) {
        recordAudit($db, 'SUCCESS', 'financeiro', 'credit.add',
            'Créditos incluídos para ' . $inst['name'] . ': +' . $amountCents . ' créditos ('
            . formatBRL($amountCents) . ', fonte ' . $source . '). Motivo: ' . $reason, $actor);
    }
    return $res + ['message' => !empty($res['duplicate'])
        ? 'Crédito já lançado antes (idempotência); saldo inalterado.'
        : 'Créditos incluídos. Saldo: ' . formatBRL((int)$res['balanceCents']) . '.'];
}

/** Ajuste manual assinado (positivo ou negativo), com motivo obrigatório. */
function creditAdjust(LocalDbAdapter $db, int $installationId, int $amountCents, string $reason, array $actor): array {
    if (!financialControlEnabled($db)) return ['ok' => false, 'error' => 'Controle financeiro desativado em Administração.'];
    if ($amountCents === 0) return ['ok' => false, 'error' => 'Ajuste não pode ser zero.'];
    if (trim($reason) === '') return ['ok' => false, 'error' => 'Informe o motivo do ajuste.'];
    $res = creditLedgerPost($db, [
        'installation_id' => $installationId, 'entry_type' => 'ajuste',
        'amount_cents' => $amountCents, 'source' => 'manual', 'reason' => $reason,
    ], $actor);
    recordAudit($db, 'WARN', 'financeiro', 'credit.adjust',
        'Ajuste de créditos na instalação #' . $installationId . ': ' . $amountCents . ' créditos. Motivo: ' . $reason, $actor);
    return $res + ['message' => 'Ajuste registrado. Saldo: ' . formatBRL((int)$res['balanceCents']) . '.'];
}

/** Estorna um lançamento (cria o inverso; estornar 2x não duplica). */
function creditReverse(LocalDbAdapter $db, int $ledgerId, string $reason, array $actor): array {
    if (!financialControlEnabled($db)) return ['ok' => false, 'error' => 'Controle financeiro desativado em Administração.'];
    if (trim($reason) === '') return ['ok' => false, 'error' => 'Informe o motivo do estorno.'];
    ensureCreditSchema($db);
    $orig = frenteCDbOne($db, 'SELECT * FROM ext_credit_ledger WHERE id = ? LIMIT 1', 'i', [$ledgerId]);
    if (!$orig) return ['ok' => false, 'error' => 'Lançamento não encontrado.'];
    if ($orig['entry_type'] === 'estorno') return ['ok' => false, 'error' => 'Lançamento de estorno não pode ser estornado.'];
    $res = creditLedgerPost($db, [
        'installation_id' => (int)$orig['installation_id'], 'entry_type' => 'estorno',
        'amount_cents' => -(int)$orig['amount_cents'], 'source' => 'manual',
        'module_slug' => $orig['module_slug'], 'reference_date' => $orig['reference_date'],
        'dedupe_key' => 'estorno:' . $ledgerId, 'reason' => $reason,
    ], $actor);
    if (empty($res['duplicate'])) {
        recordAudit($db, 'WARN', 'financeiro', 'credit.reverse',
            'Estorno do lançamento de créditos #' . $ledgerId . ' (' . $orig['amount_cents'] . ' créditos). Motivo: ' . $reason, $actor);
    }
    return $res + ['message' => !empty($res['duplicate'])
        ? 'Lançamento já estornado antes; nada duplicado.'
        : 'Estorno registrado. Saldo: ' . formatBRL((int)$res['balanceCents']) . '.'];
}

/**
 * Débito diário de uso: base + módulos ativos com preço 'diario'.
 * Idempotente por dia/instalação/módulo. Saldo pode ficar negativo
 * (só aviso; nunca bloqueia módulo).
 */
function creditProcessDay(LocalDbAdapter $db, string $date, array $actor, ?int $onlyInstallationId = null): array {
    ensureCreditSchema($db);
    ensureBillingSchema($db);
    if (!financialControlEnabled($db)) {
        return ['ok' => false, 'error' => 'Controle financeiro desativado em Administração; nenhum débito feito.'];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
    $installations = $onlyInstallationId
        ? frenteCDbAll($db, 'SELECT * FROM ext_installations WHERE id = ?', 'i', [$onlyInstallationId])
        : frenteCDbAll($db, 'SELECT * FROM ext_installations ORDER BY id ASC');
    $summary = ['date' => $date, 'debited' => 0, 'skipped' => 0, 'totalCents' => 0, 'messages' => []];
    foreach ($installations as $inst) {
        $instId = (int)$inst['id'];
        $charges = [];
        $baseType = strtolower(trim((string)($inst['base_type'] ?? 'mapos')));
        $basePrice = billingPriceFor($db, 'base:' . $baseType, $instId)
            ?? billingPriceFor($db, billingBasePriceSlug(), $instId);
        if ($basePrice && empty($basePrice['exempt']) && ($basePrice['period_type'] ?? '') === 'diario'
            && (int)$basePrice['price_cents'] > 0) {
            $charges[] = ['slug' => (string)$basePrice['module_slug'], 'name' => 'Módulo base (' . $baseType . ')',
                'cents' => (int)$basePrice['price_cents']];
        }
        $deps = frenteCDbAll($db,
            "SELECT m.slug, m.name, m.display_name, m.manifest_json
             FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? AND d.status = 'active' ORDER BY m.name ASC", 'i', [$instId]);
        foreach ($deps as $dep) {
            if (moduleTargetIsPainel($dep)) continue;
            $price = billingPriceFor($db, (string)$dep['slug'], $instId);
            if (!$price || !empty($price['exempt']) || ($price['period_type'] ?? '') !== 'diario'
                || (int)$price['price_cents'] <= 0) continue;
            $charges[] = ['slug' => (string)$dep['slug'], 'name' => moduleDisplayName($dep),
                'cents' => (int)$price['price_cents']];
        }
        foreach ($charges as $charge) {
            $res = creditLedgerPost($db, [
                'installation_id' => $instId, 'entry_type' => 'debito_uso',
                'amount_cents' => -$charge['cents'], 'source' => 'uso_diario',
                'module_slug' => $charge['slug'], 'reference_date' => $date,
                'dedupe_key' => 'uso:' . $instId . ':' . $charge['slug'] . ':' . $date,
                'reason' => 'Uso diário de ' . $charge['name'] . ' em ' . $date,
            ], $actor);
            if (!empty($res['duplicate'])) {
                $summary['skipped']++;
            } else {
                $summary['debited']++;
                $summary['totalCents'] += $charge['cents'];
            }
        }
        if (!empty($charges)) {
            $summary['messages'][] = $inst['name'] . ': saldo ' . formatBRL(creditBalanceCents($db, $instId)) . '.';
        }
    }
    if ($summary['debited'] > 0) {
        recordAudit($db, 'INFO', 'financeiro', 'credit.daily_process',
            'Débito diário de créditos de ' . $date . ': ' . $summary['debited'] . ' lançamento(s), '
            . formatBRL($summary['totalCents']) . ' (' . $summary['skipped'] . ' já lançado(s), idempotência).', $actor);
    }
    return ['ok' => true] + $summary;
}

/** Extrato completo (mais recentes no topo). */
function creditStatement(LocalDbAdapter $db, ?int $installationId = null, int $limit = 100): array {
    ensureCreditSchema($db);
    $limit = max(1, min(500, $limit));
    $sql = 'SELECT l.*, i.name AS installation_name FROM ext_credit_ledger l
            LEFT JOIN ext_installations i ON i.id = l.installation_id';
    if ($installationId) {
        return frenteCDbAll($db, $sql . ' WHERE l.installation_id = ? ORDER BY l.id DESC LIMIT ' . $limit, 'i', [$installationId]);
    }
    return frenteCDbAll($db, $sql . ' ORDER BY l.id DESC LIMIT ' . $limit);
}

/** Relatórios de créditos reutilizáveis (tela, API e registro). */
function creditReports(LocalDbAdapter $db, string $fromDate = '', string $toDate = ''): array {
    ensureCreditSchema($db);
    $limit = creditLowBalanceLimitCents($db);
    $balances = [];
    foreach (frenteCDbAll($db,
        'SELECT i.id AS installation_id, i.name AS installation_name,
                COALESCE(b.balance_cents, 0) AS balance_cents
         FROM ext_installations i LEFT JOIN ext_credit_balances b ON b.installation_id = i.id
         ORDER BY balance_cents ASC') as $row) {
        $row['low_balance'] = (int)$row['balance_cents'] < $limit;
        $balances[] = $row;
    }
    $where = "entry_type = 'debito_uso'";
    $types = ''; $params = [];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) { $where .= ' AND reference_date >= ?'; $types .= 's'; $params[] = $fromDate; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) { $where .= ' AND reference_date <= ?'; $types .= 's'; $params[] = $toDate; }
    $consumption = frenteCDbAll($db,
        "SELECT reference_date, module_slug, COUNT(*) AS charges, SUM(-amount_cents) AS consumed_cents
         FROM ext_credit_ledger WHERE {$where}
         GROUP BY reference_date, module_slug ORDER BY reference_date DESC, consumed_cents DESC LIMIT 200",
        $types, $params);
    $whereRecharge = "entry_type = 'credito'";
    $typesR = ''; $paramsR = [];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) { $whereRecharge .= ' AND DATE(created_at) >= ?'; $typesR .= 's'; $paramsR[] = $fromDate; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) { $whereRecharge .= ' AND DATE(created_at) <= ?'; $typesR .= 's'; $paramsR[] = $toDate; }
    $recharges = frenteCDbAll($db,
        "SELECT installation_id, source, COUNT(*) AS recharges, SUM(amount_cents) AS credited_cents
         FROM ext_credit_ledger WHERE {$whereRecharge}
         GROUP BY installation_id, source ORDER BY credited_cents DESC", $typesR, $paramsR);
    return ['lowBalanceLimitCents' => $limit, 'balances' => $balances,
        'consumptionByModuleDay' => $consumption, 'recharges' => $recharges];
}

/** Aviso de saldo baixo/negativo para o Painel (nunca bloqueio). */
function creditLowBalanceWarning(LocalDbAdapter $db): ?array {
    if (!financialControlEnabled($db)) return null;
    $report = creditReports($db);
    $low = array_values(array_filter($report['balances'], static fn(array $b): bool => !empty($b['low_balance'])));
    if (empty($low)) return null;
    return [
        'count' => count($low),
        'limitCents' => (int)$report['lowBalanceLimitCents'],
        'blockOnInsufficient' => getSetting($db, 'credit_block_on_insufficient', '0') === '1',
        'installations' => array_map(static fn(array $b): array => [
            'installation_id' => (int)$b['installation_id'],
            'installation_name' => (string)$b['installation_name'],
            'balance_cents' => (int)$b['balance_cents'],
        ], $low),
        'message' => count($low) . ' empresa(s) com saldo de créditos abaixo de '
            . formatBRL((int)$report['lowBalanceLimitCents']) . '. Nenhum módulo é bloqueado por saldo.',
    ];
}

/* ---------------------------------------------------------------------
 * Inadimplência SaaS com bloqueio (1.7.0m, decisão do Edgar)
 * Cliente que não paga fica com módulo/base inacessível e vê pedido
 * de contato com o administrador. Vale só com controle financeiro
 * ligado E bloqueio ligado (billing_block_on_overdue). Escopo:
 * empresa/base (instalação inteira) ou módulo (lista de slugs).
 * Admin nunca se tranca fora do Painel: o bloqueio é na API de
 * módulos; a tela do Painel segue aberta p/ regularizar. Pagou/
 * reativou, libera na hora (consulta é feita a cada chamada).
 * ------------------------------------------------------------------- */
function inadimplenciaConfig(LocalDbAdapter $db): array
{
    return [
        'ativo' => financialControlEnabled($db) && getSetting($db, 'billing_block_on_overdue', '0') === '1',
        'escopo' => in_array(getSetting($db, 'billing_block_scope', 'empresa'), ['empresa', 'base', 'modulo'], true)
            ? getSetting($db, 'billing_block_scope', 'empresa') : 'empresa',
        'modulos' => array_values(array_filter(array_map('trim', explode(',', getSetting($db, 'billing_block_modules', ''))))),
        'mensagem' => getSetting($db, 'billing_block_message', 'Acesso pausado por pendência financeira. Fale com o administrador para regularizar e liberar.'),
        'empresa' => getSetting($db, 'billing_contact_company', ''),
        'contato' => getSetting($db, 'billing_contact_name', ''),
        'telefone' => getSetting($db, 'billing_contact_phone', ''),
        'whatsapp' => getSetting($db, 'billing_contact_whatsapp', ''),
        'aviso_dias' => max(0, min(30, (int)getSetting($db, 'billing_warn_days', '5'))),
    ];
}

/**
 * Estado da instalação: ['bloqueado'=>bool,'aviso'=>?string,'motivo'=>string]
 * Bloqueia com assinatura suspensa ou fatura vencida (ext_invoices ou
 * ext_billing_invoices). Aviso quando vence dentro de aviso_dias.
 */
function inadimplenciaEstado(LocalDbAdapter $db, int $installationId, string $slug = ''): array
{
    $cfgB = inadimplenciaConfig($db);
    $livre = ['bloqueado' => false, 'aviso' => null, 'motivo' => '', 'config' => $cfgB];
    if (!$cfgB['ativo'] || $installationId <= 0) {
        return $livre;
    }
    if ($cfgB['escopo'] === 'modulo' && $slug !== '' && !in_array($slug, $cfgB['modulos'], true)) {
        return $livre;
    }
    $hoje = date('Y-m-d');
    $motivo = '';
    try {
        $st = $db->prepare("SELECT status FROM ext_subscriptions WHERE installation_id = ? ORDER BY id DESC LIMIT 1");
        $st->bind_param('i', $installationId);
        $st->execute();
        $sub = $st->get_result()->fetch_assoc();
        $st->close();
        if ($sub && (string)$sub['status'] === 'suspenso') {
            $motivo = 'assinatura suspensa';
        }
    } catch (Throwable $e) {
    }
    $proximoVencimento = null;
    foreach ([
        ["SELECT due_date FROM ext_invoices WHERE installation_id = ? AND status NOT IN ('pago','paga','cancelada','cancelado') ORDER BY due_date ASC LIMIT 1"],
        ["SELECT due_date FROM ext_billing_invoices WHERE installation_id = ? AND status IN ('aberta','vencida') ORDER BY due_date ASC LIMIT 1"],
    ] as [$sql]) {
        try {
            $st = $db->prepare($sql);
            $st->bind_param('i', $installationId);
            $st->execute();
            $inv = $st->get_result()->fetch_assoc();
            $st->close();
            if ($inv && !empty($inv['due_date'])) {
                $venc = substr((string)$inv['due_date'], 0, 10);
                if ($venc < $hoje && $motivo === '') {
                    $motivo = 'fatura vencida em ' . $venc;
                }
                if ($proximoVencimento === null || $venc < $proximoVencimento) {
                    $proximoVencimento = $venc;
                }
            }
        } catch (Throwable $e) {
        }
    }
    if ($motivo !== '') {
        return ['bloqueado' => true, 'aviso' => null, 'motivo' => $motivo, 'config' => $cfgB];
    }
    $aviso = null;
    if ($proximoVencimento !== null && $cfgB['aviso_dias'] > 0) {
        $dias = (int)floor((strtotime($proximoVencimento) - strtotime($hoje)) / 86400);
        if ($dias >= 0 && $dias <= $cfgB['aviso_dias']) {
            $aviso = 'Sua fatura vence em ' . $proximoVencimento . '. Regularize para não pausar o acesso.';
        }
    }
    return ['bloqueado' => false, 'aviso' => $aviso, 'motivo' => '', 'config' => $cfgB];
}

/** Payload da tela de contato mostrada ao cliente bloqueado. */
function inadimplenciaPayload(array $estado): array
{
    $c = $estado['config'];
    $whats = preg_replace('/\D+/', '', (string)$c['whatsapp']);
    return [
        'code' => 'BLOQUEIO_INADIMPLENCIA',
        'message' => (string)$c['mensagem'],
        'empresa' => (string)$c['empresa'],
        'contato' => (string)$c['contato'],
        'telefone' => (string)$c['telefone'],
        'whatsapp' => (string)$c['whatsapp'],
        'whatsapp_url' => $whats !== '' ? 'https://wa.me/' . $whats : '',
        'motivo' => (string)($estado['motivo'] ?? ''),
    ];
}
