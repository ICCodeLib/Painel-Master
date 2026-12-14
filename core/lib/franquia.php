<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: franquia (módulo Franquia v3.2.26, Core 1.8.30m)
 *
 * A franqueadora acompanha a rede inteira num lugar só: rede →
 * matrizes → filiais, agrupadas pelo vínculo de cada unidade.
 * Dashboard com cards e gráficos comparando lojas/matrizes
 * (faturamento, royalties, fundo de propaganda, inadimplência,
 * ranking, metas e expansão), franqueados e contratos (vigência,
 * taxa inicial, royalties %, fundo, território), cobrança de
 * royalties/fundo com lançamento e baixa (parcial, estorno,
 * renegociação), padrões/auditoria de loja (checklist, nota,
 * visita e plano de ação), treinamento, comunicados, abertura de
 * novas unidades (funil de candidatos) e permissões por papel.
 *
 * ACESSO PRÓPRIO: franquia.php na raiz do Painel, com LOGIN
 * SEPARADO — não é o login do Painel nem o do MapOS. Usuários são
 * próprios da franquia (ext_franquia_usuarios, hash forte Argon2id
 * quando disponível), sessão própria (cookie pm_franquia, token só
 * como hash no banco, revogável), limite de tentativas, recuperação
 * de senha por e-mail (link de 1h, uso único) e auditoria de tudo.
 * Isolamento por rede: toda consulta é escopada pela rede do
 * usuário logado; franqueado só enxerga as próprias unidades.
 *
 * Também é identificada como MÓDULO BASE: franquiaBasePlugin()
 * devolve o registro no padrão baseIntegrationPlugins() (base_type
 * 'franquia') p/ o principal mesclar em lib/base-mapos.php; a rede
 * pode ganhar uma linha em ext_installations com esse base_type
 * (franquiaRegistrarRedeComoBase) só quando o plugin já estiver
 * registrado — sem o plugin, nada quebra e nada é criado.
 *
 * Dados só pelo Painel: tabelas ext_franquia_* no banco do Painel.
 * Faturamento de loja ligada a uma base MapOS é coletado pelo
 * Painel (leitura agregada controlada de vendas/OS faturadas, como
 * nos Relatórios) ou declarado manualmente/importado. A tela do
 * módulo dentro da base (Extras → Franquia) é só apresentação e
 * fala com rotas franquia/* da API de módulos, vendo só a própria
 * unidade. Valores em CENTAVOS (inteiro); percentuais em pontos-base
 * (100 = 1%) p/ não ter erro de ponto flutuante em cobrança.
 * Licença: MIT
 */

const FRANQUIA_MODULO_VERSAO = '3.2.26';
const FRANQUIA_SLUG = 'mapos-franquia';
const FRANQUIA_BASE_TYPE = 'franquia';
const FRANQUIA_SESSAO_COOKIE = 'pm_franquia_sessao';
const FRANQUIA_SESSAO_HORAS = 12;

/** Registro da Franquia como módulo base (padrão baseIntegrationPlugins). */
function franquiaBasePlugin(): array
{
    return [
        'id' => FRANQUIA_BASE_TYPE,
        'label' => 'Franquia',
        'description' => 'Rede de franquias: matrizes e filiais acompanhadas pela franqueadora, com login próprio em franquia.php.',
        'capabilities' => ['screens', 'module_keys'],
        'apiLabel' => 'API de módulos (franquia/*)',
        'apiDocsPath' => '',
        'tablePrefix' => 'ext_franquia_',
        'githubRepo' => '',
        'routePrefix' => '/franquia.php',
        'extrasMenuFile' => '',
        'permissionsFile' => '',
    ];
}

/** Papéis da franquia e o que cada um pode fazer (permissões finas). */
function franquiaPapeis(): array
{
    return [
        'admin' => ['label' => 'Administrador da rede', 'permissoes' => ['*']],
        'gestor' => ['label' => 'Gestor da rede', 'permissoes' => [
            'dashboard.ver', 'unidades.ver', 'unidades.editar', 'franqueados.ver',
            'franqueados.editar', 'contratos.ver', 'contratos.editar',
            'faturamento.ver', 'faturamento.declarar', 'cobrancas.ver',
            'auditoria.ver', 'auditoria.editar', 'treinamento.ver',
            'treinamento.editar', 'comunicados.ver', 'comunicados.editar',
            'expansao.ver', 'expansao.editar', 'metas.editar', 'relatorios.ver',
            'relatorios.exportar',
        ]],
        'financeiro' => ['label' => 'Financeiro', 'permissoes' => [
            'dashboard.ver', 'unidades.ver', 'franqueados.ver', 'contratos.ver',
            'faturamento.ver', 'faturamento.declarar', 'cobrancas.ver',
            'cobrancas.gerar', 'cobrancas.baixar', 'cobrancas.estornar',
            'relatorios.ver', 'relatorios.exportar',
        ]],
        'consultor' => ['label' => 'Consultor de campo', 'permissoes' => [
            'dashboard.ver', 'unidades.ver', 'faturamento.ver',
            'auditoria.ver', 'auditoria.editar', 'treinamento.ver',
            'comunicados.ver', 'relatorios.ver',
        ]],
        'franqueado' => ['label' => 'Franqueado', 'permissoes' => [
            'dashboard.ver', 'unidades.ver', 'contratos.ver',
            'faturamento.ver', 'faturamento.declarar', 'cobrancas.ver',
            'auditoria.ver', 'treinamento.ver', 'comunicados.ver',
            'relatorios.ver',
        ]],
        'visualizador' => ['label' => 'Somente leitura', 'permissoes' => [
            'dashboard.ver', 'unidades.ver', 'franqueados.ver', 'contratos.ver',
            'faturamento.ver', 'cobrancas.ver', 'auditoria.ver',
            'treinamento.ver', 'comunicados.ver', 'expansao.ver',
            'relatorios.ver',
        ]],
    ];
}

/** Catálogo de permissões (p/ tela de usuários e manifesto). */
function franquiaPermissoesCatalogo(): array
{
    return [
        'dashboard.ver' => 'Ver o painel da rede',
        'unidades.ver' => 'Ver matrizes e filiais',
        'unidades.editar' => 'Cadastrar/editar unidades',
        'franqueados.ver' => 'Ver franqueados',
        'franqueados.editar' => 'Cadastrar/editar franqueados',
        'contratos.ver' => 'Ver contratos',
        'contratos.editar' => 'Cadastrar/editar contratos',
        'faturamento.ver' => 'Ver faturamento das lojas',
        'faturamento.declarar' => 'Declarar/coletar faturamento',
        'cobrancas.ver' => 'Ver royalties e fundo',
        'cobrancas.gerar' => 'Gerar cobranças',
        'cobrancas.baixar' => 'Baixar cobranças (receber)',
        'cobrancas.estornar' => 'Estornar baixa/cancelar cobrança',
        'auditoria.ver' => 'Ver visitas e notas das lojas',
        'auditoria.editar' => 'Registrar visita/checklist',
        'treinamento.ver' => 'Ver treinamentos',
        'treinamento.editar' => 'Criar treinamento e registrar conclusão',
        'comunicados.ver' => 'Ver comunicados',
        'comunicados.editar' => 'Publicar comunicados',
        'expansao.ver' => 'Ver candidatos a novas unidades',
        'expansao.editar' => 'Mover candidatos no funil',
        'metas.editar' => 'Definir metas das lojas',
        'usuarios.editar' => 'Gerenciar usuários da franquia',
        'rede.editar' => 'Configurar a rede',
        'relatorios.ver' => 'Ver relatórios',
        'relatorios.exportar' => 'Exportar relatórios (CSV/XLS)',
    ];
}

/** Permissões efetivas do usuário (papel + ajustes individuais). */
function franquiaPermissoesDoUsuario(array $usuario): array
{
    $papeis = franquiaPapeis();
    $papel = (string)($usuario['papel'] ?? 'visualizador');
    $base = $papeis[$papel]['permissoes'] ?? [];
    if (in_array('*', $base, true)) {
        return array_keys(franquiaPermissoesCatalogo());
    }
    $extra = json_decode((string)($usuario['permissoes_json'] ?? ''), true);
    if (is_array($extra)) {
        foreach ((array)($extra['conceder'] ?? []) as $p) $base[] = (string)$p;
        $retirar = array_map('strval', (array)($extra['retirar'] ?? []));
        $base = array_values(array_diff($base, $retirar));
    }
    return array_values(array_unique($base));
}

function franquiaPode(array $usuario, string $permissao): bool
{
    return in_array($permissao, franquiaPermissoesDoUsuario($usuario), true);
}

// ---------------------------------------------------------------------------
// Helpers de banco e valores
// ---------------------------------------------------------------------------

function franquiaDbTypes(string $types, array $params): string
{
    // MySQLi exige 1 tipo por parâmetro; normaliza p/ nunca quebrar.
    if (strlen($types) === count($params)) return $types;
    $saida = '';
    foreach ($params as $v) $saida .= is_int($v) ? 'i' : 's';
    return $saida;
}

function franquiaDbAll(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): array
{
    $types = franquiaDbTypes($types, $params);
    if (function_exists('frenteCDbAll')) return frenteCDbAll($db, $sql, $types, $params);
    $st = $db->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

function franquiaDbOne(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): ?array
{
    $rows = franquiaDbAll($db, $sql, $types, $params);
    return $rows[0] ?? null;
}

function franquiaDbExec(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): void
{
    $types = franquiaDbTypes($types, $params);
    if (function_exists('frenteCDbExec')) { frenteCDbExec($db, $sql, $types, $params); return; }
    $st = $db->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $st->close();
}

/** "1.234,56" / "1234.56" / 1234 -> centavos. Vazio/inválido = null. */
function franquiaCentavos($valor): ?int
{
    if ($valor === null || $valor === '') return null;
    if (is_int($valor)) return $valor;
    $s = trim(str_replace(['R$', ' '], '', (string)$valor));
    if ($s === '') return null;
    if (str_contains($s, ',')) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    if (!is_numeric($s)) return null;
    return (int)round(((float)$s) * 100);
}

/** "5" / "5,5" (%) -> pontos-base (500 / 550). */
function franquiaPontosBase($pct): int
{
    $s = trim(str_replace(['%', ' '], '', (string)$pct));
    if (str_contains($s, ',')) $s = str_replace(',', '.', str_replace('.', '', $s));
    if (!is_numeric($s)) return 0;
    return max(0, min(10000, (int)round(((float)$s) * 100)));
}

function franquiaPctTexto(int $pontosBase): string
{
    $v = $pontosBase / 100;
    return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',') . '%';
}

/** Competência válida "AAAA-MM" (ou null). */
function franquiaCompetencia($valor): ?string
{
    $s = trim((string)$valor);
    if (!preg_match('/^(\d{4})-(\d{2})$/', $s, $m)) return null;
    $mes = (int)$m[2];
    return ($mes >= 1 && $mes <= 12) ? $s : null;
}

function franquiaDataValida($valor): ?string
{
    $s = trim((string)$valor);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) return null;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $s : null;
}

function franquiaSlug(string $nome): string
{
    $s = strtolower(trim($nome));
    $s = strtr($s, ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i',
        'ó'=>'o','õ'=>'o','ô'=>'o','ú'=>'u','ç'=>'c','ñ'=>'n']);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim(mb_substr($s, 0, 60), '-') ?: 'rede';
}

function franquiaOpcao($valor, array $opcoes, string $padrao): string
{
    $v = (string)($valor ?? '');
    return in_array($v, $opcoes, true) ? $v : $padrao;
}

function franquiaTexto($valor, int $max = 190): string
{
    return mb_substr(trim((string)($valor ?? '')), 0, $max);
}

function franquiaAuditar(LocalDbAdapter $db, int $redeId, ?array $usuario, string $acao,
    string $entidade = '', int $entidadeId = 0, string $detalhe = '', string $ip = ''): void
{
    try {
        ensureFranquiaSchema($db);
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_auditoria (rede_id, usuario_id, usuario_nome, acao, entidade, entidade_id, detalhe, ip)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            'iisssiss',
            [$redeId, (int)($usuario['id'] ?? 0), franquiaTexto($usuario['nome'] ?? 'sistema', 120),
             franquiaTexto($acao, 80), franquiaTexto($entidade, 60), $entidadeId,
             franquiaTexto($detalhe, 500), franquiaTexto($ip, 45)]);
        if (function_exists('recordAudit')) {
            recordAudit($db, 'INFO', 'franquia', 'franquia.' . $acao,
                $detalhe !== '' ? $detalhe : $acao,
                ['name' => (string)($usuario['nome'] ?? 'Franquia'),
                 'email' => (string)($usuario['email'] ?? ''), 'role' => 'franquia:' . (string)($usuario['papel'] ?? '')]);
        }
    } catch (Throwable $e) {
        // Auditoria nunca derruba a operação.
    }
}

// ---------------------------------------------------------------------------
// Schema (SQLite e MySQLi, idempotente, criado sob demanda)
// ---------------------------------------------------------------------------

/**
 * Tabelas ext_franquia_*. Coluna: [nome, tipoSQLite, tipoMySQL].
 * Tipos curtos: i=inteiro, c=centavos/pontos-base, t=texto curto,
 * x=texto longo, d=data/datetime texto, b=0/1.
 */
function franquiaTabelas(): array
{
    $id = ['id', 'INTEGER PRIMARY KEY AUTOINCREMENT', 'INT UNSIGNED NOT NULL AUTO_INCREMENT'];
    $criado = ['created_at', "TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP", 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'];
    $atualizado = ['updated_at', "TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP",
        'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'];
    $i = fn(string $n, int $def = 0) => [$n, "INTEGER NOT NULL DEFAULT $def", "INT NOT NULL DEFAULT $def"];
    $in = fn(string $n) => [$n, 'INTEGER NULL', 'INT NULL'];
    $t = fn(string $n, int $len = 190, string $def = '') =>
        [$n, "TEXT NOT NULL DEFAULT '$def'", "VARCHAR($len) NOT NULL DEFAULT '$def'"];
    $x = fn(string $n) => [$n, "TEXT NOT NULL DEFAULT ''", 'TEXT NULL'];
    $d = fn(string $n) => [$n, 'TEXT NULL', 'DATETIME NULL'];
    $data = fn(string $n) => [$n, 'TEXT NULL', 'DATE NULL'];
    return [
        'ext_franquia_redes' => [
            'cols' => [$id, $t('nome', 160), $t('slug', 80), $t('documento', 30),
                $t('email', 180), $t('telefone', 40), $t('cidade', 120), $t('uf', 2),
                $t('cor', 20, '#1b5e3f'), $x('config_json'), $in('installation_id'),
                $i('ativo', 1), $criado, $atualizado],
            'unique' => [['slug']],
        ],
        'ext_franquia_franqueados' => [
            'cols' => [$id, $i('rede_id'), $t('nome', 160), $t('documento', 30),
                $t('email', 180), $t('telefone', 40), $x('endereco'), $x('socios'),
                $t('status', 30, 'ativo'), $x('observacoes'), $criado, $atualizado],
            'index' => [['rede_id', 'status']],
        ],
        'ext_franquia_unidades' => [
            'cols' => [$id, $i('rede_id'), $in('matriz_id'), $in('franqueado_id'),
                $in('installation_id'), $t('tipo', 20, 'filial'), $t('nome', 160),
                $t('codigo', 40), $t('cidade', 120), $t('uf', 2), $x('endereco'),
                $t('telefone', 40), $t('email', 180), $t('responsavel', 120),
                $t('status', 30, 'ativa'), $data('data_abertura'),
                $i('meta_mensal_cents'), $x('observacoes'), $criado, $atualizado],
            'index' => [['rede_id', 'matriz_id'], ['rede_id', 'status'], ['installation_id']],
        ],
        'ext_franquia_contratos' => [
            'cols' => [$id, $i('rede_id'), $i('unidade_id'), $in('franqueado_id'),
                $t('numero', 60), $data('inicio'), $data('fim'), $data('cof_entregue_em'),
                $data('assinado_em'), $i('taxa_inicial_cents'), $i('taxa_parcelas', 1),
                $i('royalties_bp'), $i('royalties_minimo_cents'), $i('fundo_bp'),
                $i('fundo_minimo_cents'), $t('territorio', 190), $i('exclusividade'),
                $i('dia_vencimento', 10), $i('multa_bp', 200), $i('juros_mes_bp', 100),
                $t('status', 30, 'vigente'), $x('observacoes'), $criado, $atualizado],
            'index' => [['rede_id', 'status'], ['unidade_id', 'status']],
        ],
        'ext_franquia_usuarios' => [
            'cols' => [$id, $i('rede_id'), $in('franqueado_id'), $in('unidade_id'),
                $t('nome', 160), $t('email', 180), $t('senha_hash', 255),
                $t('papel', 30, 'visualizador'), $x('permissoes_json'),
                $i('ativo', 1), $i('trocar_senha'), $d('ultimo_login_at'),
                $criado, $atualizado],
            'unique' => [['email']],
            'index' => [['rede_id', 'ativo']],
        ],
        'ext_franquia_sessoes' => [
            'cols' => [$id, $i('usuario_id'), $t('token_hash', 64), $t('ip', 45),
                $t('user_agent', 255), $i('expira_at'), $in('revogada_at'), $i('created_at')],
            'unique' => [['token_hash']],
            'index' => [['usuario_id', 'revogada_at']],
        ],
        'ext_franquia_resets' => [
            'cols' => [$id, $i('usuario_id'), $t('token_hash', 64), $i('expira_at'),
                $in('usado_at'), $t('ip', 45), $i('created_at')],
            'unique' => [['token_hash']],
            'index' => [['usuario_id', 'created_at']],
        ],
        'ext_franquia_tentativas' => [
            'cols' => [$id, $t('email', 180), $t('ip', 45), $i('sucesso'), $i('created_at')],
            'index' => [['email', 'ip', 'created_at']],
        ],
        'ext_franquia_faturamentos' => [
            'cols' => [$id, $i('rede_id'), $i('unidade_id'), $t('competencia', 7),
                $i('receita_bruta_cents'), $i('receita_liquida_cents'),
                $i('vendas_qtd'), $i('os_qtd'), $t('origem', 30, 'manual'),
                $t('status', 30, 'declarada'), $i('declarado_por'),
                $x('observacoes'), $criado, $atualizado],
            'unique' => [['unidade_id', 'competencia']],
            'index' => [['rede_id', 'competencia']],
        ],
        'ext_franquia_cobrancas' => [
            'cols' => [$id, $i('rede_id'), $i('unidade_id'), $in('contrato_id'),
                $t('tipo', 30, 'royalties'), $t('competencia', 7),
                $i('base_calculo_cents'), $i('aliquota_bp'), $i('valor_cents'),
                $i('desconto_cents'), $i('acrescimo_cents'), $i('pago_cents'),
                $data('vencimento'), $t('status', 30, 'aberta'),
                $t('dedupe_key', 190), $x('descricao'), $criado, $atualizado],
            'unique' => [['dedupe_key']],
            'index' => [['rede_id', 'status', 'vencimento'], ['unidade_id', 'competencia']],
        ],
        'ext_franquia_pagamentos' => [
            'cols' => [$id, $i('rede_id'), $i('cobranca_id'), $i('valor_cents'),
                $data('pago_em'), $t('forma', 40, 'Pix'), $t('comprovante', 190),
                $t('status', 20, 'confirmado'), $i('registrado_por'),
                $x('observacoes'), $criado],
            'index' => [['cobranca_id', 'status']],
        ],
        'ext_franquia_metas' => [
            'cols' => [$id, $i('rede_id'), $i('unidade_id'), $t('competencia', 7),
                $i('meta_cents'), $criado, $atualizado],
            'unique' => [['unidade_id', 'competencia']],
        ],
        'ext_franquia_checklist_itens' => [
            'cols' => [$id, $i('rede_id'), $t('categoria', 80), $t('item', 255),
                $i('peso', 1), $i('obrigatorio'), $i('ordem'), $i('ativo', 1), $criado],
            'index' => [['rede_id', 'ativo', 'ordem']],
        ],
        'ext_franquia_visitas' => [
            'cols' => [$id, $i('rede_id'), $i('unidade_id'), $i('auditor_id'),
                $t('tipo', 30, 'auditoria'), $data('data_visita'),
                $t('status', 30, 'agendada'), $i('nota'), $x('resumo'),
                $x('plano_acao'), $data('plano_prazo'), $criado, $atualizado],
            'index' => [['rede_id', 'status'], ['unidade_id', 'data_visita']],
        ],
        'ext_franquia_visita_itens' => [
            'cols' => [$id, $i('visita_id'), $in('checklist_item_id'),
                $t('categoria', 80), $t('item', 255), $i('peso', 1),
                $t('resultado', 20, 'conforme'), $x('observacoes'), $t('foto_ref', 255)],
            'index' => [['visita_id']],
        ],
        'ext_franquia_treinamentos' => [
            'cols' => [$id, $i('rede_id'), $t('titulo', 190), $x('descricao'),
                $t('publico', 40, 'todos'), $i('carga_horas'), $i('obrigatorio'),
                $data('prazo'), $t('material_url', 255), $i('ativo', 1),
                $criado, $atualizado],
            'index' => [['rede_id', 'ativo']],
        ],
        'ext_franquia_treinamento_conclusoes' => [
            'cols' => [$id, $i('rede_id'), $i('treinamento_id'), $in('usuario_id'),
                $in('unidade_id'), $t('nome', 160), $t('status', 30, 'inscrito'),
                $i('nota'), $d('concluido_at'), $criado],
            'index' => [['treinamento_id', 'status'], ['unidade_id']],
        ],
        'ext_franquia_comunicados' => [
            'cols' => [$id, $i('rede_id'), $in('unidade_id'), $t('titulo', 190),
                $x('corpo'), $t('publico', 40, 'todos'), $i('fixado'),
                $i('autor_id'), $d('publicado_at'), $data('expira_em'),
                $criado, $atualizado],
            'index' => [['rede_id', 'fixado', 'publicado_at']],
        ],
        'ext_franquia_comunicado_leituras' => [
            'cols' => [$id, $i('comunicado_id'), $i('usuario_id'), $d('lido_at')],
            'unique' => [['comunicado_id', 'usuario_id']],
        ],
        'ext_franquia_candidatos' => [
            'cols' => [$id, $i('rede_id'), $t('nome', 160), $t('email', 180),
                $t('telefone', 40), $t('cidade_interesse', 120), $t('uf', 2),
                $i('capital_cents'), $t('etapa', 30, 'lead'), $t('origem', 60),
                $i('responsavel_id'), $data('proxima_acao_em'),
                $x('proxima_acao'), $x('observacoes'), $criado, $atualizado],
            'index' => [['rede_id', 'etapa']],
        ],
        'ext_franquia_candidato_historico' => [
            'cols' => [$id, $i('candidato_id'), $t('de', 30), $t('para', 30),
                $i('usuario_id'), $x('observacoes'), $criado],
            'index' => [['candidato_id']],
        ],
        'ext_franquia_documentos' => [
            'cols' => [$id, $i('rede_id'), $t('entidade', 40), $i('entidade_id'),
                $t('titulo', 190), $t('referencia', 255), $i('enviado_por'), $criado],
            'index' => [['rede_id', 'entidade', 'entidade_id']],
        ],
        'ext_franquia_auditoria' => [
            'cols' => [$id, $i('rede_id'), $i('usuario_id'), $t('usuario_nome', 120),
                $t('acao', 80), $t('entidade', 60), $i('entidade_id'),
                $x('detalhe'), $t('ip', 45), $criado],
            'index' => [['rede_id', 'created_at']],
        ],
    ];
}

function ensureFranquiaSchema(LocalDbAdapter $db): void
{
    static $pronto = [];
    $chave = spl_object_id($db);
    if (!empty($pronto[$chave])) return;
    $sqlite = $db->driver === 'sqlite';
    foreach (franquiaTabelas() as $tabela => $def) {
        $cols = [];
        foreach ($def['cols'] as $c) {
            $cols[] = $c[0] . ' ' . ($sqlite ? $c[1] : $c[2]);
        }
        if (!$sqlite) $cols[] = 'PRIMARY KEY (id)';
        foreach ((array)($def['unique'] ?? []) as $u) {
            $cols[] = ($sqlite ? 'UNIQUE (' : 'UNIQUE KEY uq_' . $tabela . '_' . $u[0] . ' (')
                . implode(', ', $u) . ')';
        }
        foreach ((array)($def['index'] ?? []) as $ix) {
            if (!$sqlite) $cols[] = 'KEY idx_' . $tabela . '_' . $ix[0] . ' (' . implode(', ', $ix) . ')';
        }
        $sql = "CREATE TABLE IF NOT EXISTS $tabela (" . implode(', ', $cols) . ')'
            . ($sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        try { $db->query($sql); } catch (Throwable $e) { /* já existe */ }
        if ($sqlite) {
            foreach ((array)($def['index'] ?? []) as $ix) {
                try {
                    $db->query('CREATE INDEX IF NOT EXISTS idx_' . $tabela . '_' . $ix[0]
                        . " ON $tabela (" . implode(', ', $ix) . ')');
                } catch (Throwable $e) { /* já existe */ }
            }
        }
    }
    $pronto[$chave] = true;
}

// ---------------------------------------------------------------------------
// Login próprio da franquia (separado do Painel e do MapOS)
// ---------------------------------------------------------------------------

function franquiaSenhaHash(string $senha): string
{
    if (defined('PASSWORD_ARGON2ID')) {
        $h = password_hash($senha, PASSWORD_ARGON2ID);
        if (is_string($h) && $h !== '') return $h;
    }
    return password_hash($senha, PASSWORD_DEFAULT);
}

/** Senha forte: 10+ caracteres, com letra e número. Retorna erro ou ''. */
function franquiaSenhaValida(string $senha): string
{
    if (mb_strlen($senha) < 10) return 'A senha precisa ter pelo menos 10 caracteres.';
    if (!preg_match('/[A-Za-z]/', $senha) || !preg_match('/[0-9]/', $senha)) {
        return 'A senha precisa ter letras e números.';
    }
    return '';
}

function franquiaUsuarioPorEmail(LocalDbAdapter $db, string $email): ?array
{
    ensureFranquiaSchema($db);
    return franquiaDbOne($db,
        'SELECT u.*, r.nome AS rede_nome, r.slug AS rede_slug, r.cor AS rede_cor, r.ativo AS rede_ativa
         FROM ext_franquia_usuarios u JOIN ext_franquia_redes r ON r.id = u.rede_id
         WHERE LOWER(u.email) = ? LIMIT 1', 's', [strtolower(trim($email))]);
}

function franquiaLoginBloqueado(LocalDbAdapter $db, string $email, string $ip): bool
{
    try {
        ensureFranquiaSchema($db);
        $desde = time() - 900;
        $r1 = franquiaDbOne($db,
            'SELECT COUNT(*) AS c FROM ext_franquia_tentativas
             WHERE email = ? AND ip = ? AND sucesso = 0 AND created_at >= ?',
            'ssi', [strtolower(trim($email)), $ip, $desde]);
        if ((int)($r1['c'] ?? 0) >= 5) return true;
        $r2 = franquiaDbOne($db,
            'SELECT COUNT(*) AS c FROM ext_franquia_tentativas
             WHERE ip = ? AND sucesso = 0 AND created_at >= ?',
            'si', [$ip, $desde]);
        return (int)($r2['c'] ?? 0) >= 20;
    } catch (Throwable $e) {
        return false;
    }
}

function franquiaTentativaRegistrar(LocalDbAdapter $db, string $email, string $ip, bool $sucesso): void
{
    try {
        ensureFranquiaSchema($db);
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_tentativas (email, ip, sucesso, created_at) VALUES (?, ?, ?, ?)',
            'ssii', [strtolower(trim($email)), $ip, $sucesso ? 1 : 0, time()]);
        if ($sucesso) {
            franquiaDbExec($db,
                'DELETE FROM ext_franquia_tentativas WHERE email = ? AND ip = ? AND sucesso = 0',
                'ss', [strtolower(trim($email)), $ip]);
        }
        franquiaDbExec($db, 'DELETE FROM ext_franquia_tentativas WHERE created_at < ?',
            'i', [time() - 86400]);
    } catch (Throwable $e) { /* trava nunca derruba o login */ }
}

/**
 * Login da franquia. Retorna [ok, mensagem, usuario|null, tokenSessao|null].
 * Mensagem genérica em falha (não revela se o e-mail existe).
 */
function franquiaLogin(LocalDbAdapter $db, string $email, string $senha, string $ip = '', string $ua = ''): array
{
    ensureFranquiaSchema($db);
    $email = strtolower(trim($email));
    if (franquiaLoginBloqueado($db, $email, $ip)) {
        return [false, 'Muitas tentativas. Aguarde 15 minutos e tente de novo.', null, null];
    }
    $usuario = franquiaUsuarioPorEmail($db, $email);
    $hash = (string)($usuario['senha_hash'] ?? '');
    if ($hash === '') {
        // Tempo parecido p/ e-mail inexistente (não vaza cadastro).
        password_verify($senha, '$2y$12$as5wptyRExe36.CMu5o7vODVOzM1KVZ.PLep3qTOd6G.AFhrLAu5u');
    }
    $confere = $usuario && $hash !== '' && password_verify($senha, $hash);
    if (!$confere || (int)$usuario['ativo'] !== 1 || (int)($usuario['rede_ativa'] ?? 1) !== 1) {
        franquiaTentativaRegistrar($db, $email, $ip, false);
        if ($usuario) {
            franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'login.falha',
                'usuario', (int)$usuario['id'], 'Tentativa de login recusada p/ ' . $email, $ip);
        }
        return [false, 'E-mail ou senha não conferem.', null, null];
    }
    franquiaTentativaRegistrar($db, $email, $ip, true);
    if (password_needs_rehash($hash, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
        franquiaDbExec($db, 'UPDATE ext_franquia_usuarios SET senha_hash = ? WHERE id = ?',
            'si', [franquiaSenhaHash($senha), (int)$usuario['id']]);
    }
    $token = franquiaSessaoCriar($db, (int)$usuario['id'], $ip, $ua);
    franquiaDbExec($db, 'UPDATE ext_franquia_usuarios SET ultimo_login_at = CURRENT_TIMESTAMP WHERE id = ?',
        'i', [(int)$usuario['id']]);
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'login.ok',
        'usuario', (int)$usuario['id'], 'Login na franquia: ' . $email, $ip);
    unset($usuario['senha_hash']);
    return [true, 'Bem-vindo(a), ' . (string)$usuario['nome'] . '.', $usuario, $token];
}

function franquiaSessaoCriar(LocalDbAdapter $db, int $usuarioId, string $ip = '', string $ua = ''): string
{
    ensureFranquiaSchema($db);
    $token = bin2hex(random_bytes(32));
    franquiaDbExec($db,
        'INSERT INTO ext_franquia_sessoes (usuario_id, token_hash, ip, user_agent, expira_at, created_at)
         VALUES (?, ?, ?, ?, ?, ?)',
        'isssii', [$usuarioId, hash('sha256', 'pm-franquia|' . $token), franquiaTexto($ip, 45),
            franquiaTexto($ua, 255), time() + FRANQUIA_SESSAO_HORAS * 3600, time()]);
    return $token;
}

/** Usuário da sessão (sem senha), ou null se expirada/revogada/inativa. */
function franquiaSessaoUsuario(LocalDbAdapter $db, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    ensureFranquiaSchema($db);
    $row = franquiaDbOne($db,
        'SELECT u.id, u.rede_id, u.franqueado_id, u.unidade_id, u.nome, u.email, u.papel,
                u.permissoes_json, u.ativo, u.trocar_senha, u.ultimo_login_at,
                r.nome AS rede_nome, r.slug AS rede_slug, r.cor AS rede_cor, r.ativo AS rede_ativa,
                s.id AS sessao_id, s.expira_at
         FROM ext_franquia_sessoes s
         JOIN ext_franquia_usuarios u ON u.id = s.usuario_id
         JOIN ext_franquia_redes r ON r.id = u.rede_id
         WHERE s.token_hash = ? AND s.revogada_at IS NULL LIMIT 1',
        's', [hash('sha256', 'pm-franquia|' . $token)]);
    if (!$row || (int)$row['expira_at'] < time()
        || (int)$row['ativo'] !== 1 || (int)$row['rede_ativa'] !== 1) {
        return null;
    }
    $row['permissoes'] = franquiaPermissoesDoUsuario($row);
    return $row;
}

function franquiaSessaoRevogar(LocalDbAdapter $db, string $token): void
{
    ensureFranquiaSchema($db);
    franquiaDbExec($db,
        'UPDATE ext_franquia_sessoes SET revogada_at = ? WHERE token_hash = ? AND revogada_at IS NULL',
        'is', [time(), hash('sha256', 'pm-franquia|' . $token)]);
}

function franquiaSessoesRevogarTodas(LocalDbAdapter $db, int $usuarioId): void
{
    ensureFranquiaSchema($db);
    franquiaDbExec($db,
        'UPDATE ext_franquia_sessoes SET revogada_at = ? WHERE usuario_id = ? AND revogada_at IS NULL',
        'ii', [time(), $usuarioId]);
}

/**
 * Recuperação de senha: resposta sempre genérica na tela; aqui cria o
 * token (1h, uso único, só hash) e tenta enviar por e-mail (mail() da
 * hospedagem, remetente de Administração → E-mail de recuperação).
 * Retorna true se o e-mail saiu (uso interno/teste).
 */
function franquiaResetSolicitar(LocalDbAdapter $db, string $email, string $ip, string $urlPortal): bool
{
    ensureFranquiaSchema($db);
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    $usuario = franquiaUsuarioPorEmail($db, $email);
    if (!$usuario || (int)$usuario['ativo'] !== 1) return false;
    $desde = time() - 3600;
    $porConta = franquiaDbOne($db,
        'SELECT COUNT(*) AS c FROM ext_franquia_resets WHERE usuario_id = ? AND created_at >= ?',
        'ii', [(int)$usuario['id'], $desde]);
    $porIp = franquiaDbOne($db,
        'SELECT COUNT(*) AS c FROM ext_franquia_resets WHERE ip = ? AND created_at >= ?',
        'si', [$ip, $desde]);
    if ((int)($porConta['c'] ?? 0) >= 3 || (int)($porIp['c'] ?? 0) >= 10) return false;
    franquiaDbExec($db,
        'UPDATE ext_franquia_resets SET usado_at = ? WHERE usuario_id = ? AND usado_at IS NULL',
        'ii', [time(), (int)$usuario['id']]);
    $token = bin2hex(random_bytes(32));
    franquiaDbExec($db,
        'INSERT INTO ext_franquia_resets (usuario_id, token_hash, expira_at, ip, created_at)
         VALUES (?, ?, ?, ?, ?)',
        'isisi', [(int)$usuario['id'], hash('sha256', $token), time() + 3600, $ip, time()]);
    $link = rtrim($urlPortal, '/') . (str_contains($urlPortal, '?') ? '&' : '?') . 'redefinir=' . $token;
    $de = function_exists('getSetting') ? trim(getSetting($db, 'mail_from', '')) : '';
    if (!filter_var($de, FILTER_VALIDATE_EMAIL)) {
        $host = preg_replace('/[^a-z0-9.\-]/i', '', (string)(parse_url($urlPortal, PHP_URL_HOST) ?: 'localhost'));
        $de = 'nao-responda@' . ($host !== '' ? $host : 'localhost');
    }
    $redeNome = (string)($usuario['rede_nome'] ?? 'Franquia');
    $assunto = '=?UTF-8?B?' . base64_encode($redeNome . ' — redefinir senha da franquia') . '?=';
    $corpo = 'Olá, ' . $usuario['nome'] . ".\n\n"
        . 'Recebemos um pedido para redefinir sua senha de acesso à franquia '
        . $redeNome . ".\nAbra o link abaixo em até 1 hora e escolha a nova senha:\n\n"
        . $link . "\n\nSe não foi você, ignore este e-mail; sua senha continua a mesma.\n";
    $headers = 'From: ' . $redeNome . ' <' . $de . ">\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    $enviado = function_exists('mail') && @mail((string)$usuario['email'], $assunto, $corpo, $headers);
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'senha.recuperacao_pedida',
        'usuario', (int)$usuario['id'],
        'Link de recuperação pedido p/ ' . $email . ($enviado ? ' e enviado por e-mail.' : '; e-mail não saiu (confira o remetente).'), $ip);
    return (bool)$enviado;
}

/** Troca a senha pelo link de recuperação. Retorna [ok, mensagem]. */
function franquiaResetUsar(LocalDbAdapter $db, string $token, string $novaSenha, string $ip = ''): array
{
    ensureFranquiaSchema($db);
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return [false, 'Link inválido ou expirado. Peça um novo em "Esqueci minha senha".'];
    }
    $erro = franquiaSenhaValida($novaSenha);
    if ($erro !== '') return [false, $erro];
    $row = franquiaDbOne($db,
        'SELECT r.id AS reset_id, r.expira_at, r.usado_at, u.id AS usuario_id, u.rede_id,
                u.nome, u.email, u.papel, u.ativo
         FROM ext_franquia_resets r JOIN ext_franquia_usuarios u ON u.id = r.usuario_id
         WHERE r.token_hash = ? LIMIT 1', 's', [hash('sha256', $token)]);
    if (!$row || !empty($row['usado_at']) || (int)$row['expira_at'] < time() || (int)$row['ativo'] !== 1) {
        return [false, 'Link inválido ou expirado. Peça um novo em "Esqueci minha senha".'];
    }
    franquiaDbExec($db,
        'UPDATE ext_franquia_usuarios SET senha_hash = ?, trocar_senha = 0 WHERE id = ?',
        'si', [franquiaSenhaHash($novaSenha), (int)$row['usuario_id']]);
    franquiaDbExec($db, 'UPDATE ext_franquia_resets SET usado_at = ? WHERE id = ?',
        'ii', [time(), (int)$row['reset_id']]);
    franquiaSessoesRevogarTodas($db, (int)$row['usuario_id']);
    franquiaAuditar($db, (int)$row['rede_id'],
        ['id' => (int)$row['usuario_id'], 'nome' => $row['nome'], 'email' => $row['email'], 'papel' => $row['papel']],
        'senha.redefinida', 'usuario', (int)$row['usuario_id'],
        'Senha redefinida pelo link de recuperação; sessões encerradas.', $ip);
    return [true, 'Senha trocada. Entre com a nova senha.'];
}

// ---------------------------------------------------------------------------
// Rede, usuários e escopo (isolamento por rede e por unidade)
// ---------------------------------------------------------------------------

/** Checklist padrão de padrões da loja (criado junto com a rede). */
function franquiaChecklistPadrao(): array
{
    return [
        ['Fachada e vitrine', 'Fachada limpa, letreiro aceso e vitrine no padrão da rede', 2, 1],
        ['Fachada e vitrine', 'Horário de funcionamento visível na entrada', 1, 0],
        ['Atendimento', 'Equipe uniformizada e com crachá', 2, 1],
        ['Atendimento', 'Cliente abordado em até 1 minuto', 1, 0],
        ['Loja', 'Piso, balcão e prateleiras limpos e organizados', 2, 1],
        ['Loja', 'Preços visíveis em todos os produtos expostos', 2, 1],
        ['Loja', 'Estoque mínimo dos itens principais', 1, 0],
        ['Operação', 'Caixa conferido e sangria registrada', 1, 0],
        ['Operação', 'Sistema atualizado e backup do dia feito', 1, 1],
        ['Marketing', 'Campanha do mês exposta no material oficial', 1, 0],
        ['Marketing', 'Redes sociais da loja ativas na semana', 1, 0],
        ['Equipe', 'Treinamentos obrigatórios em dia', 1, 1],
    ];
}

/**
 * Cria a rede + primeiro administrador (bootstrap do portal; quem chama
 * decide a autorização — no franquia.php, só com nenhuma rede criada ou
 * com a chave de instalação do Painel). Retorna [ok, mensagem, redeId].
 */
function franquiaCriarRedeComAdmin(LocalDbAdapter $db, array $rede, array $admin): array
{
    ensureFranquiaSchema($db);
    $nome = franquiaTexto($rede['nome'] ?? '', 160);
    $email = strtolower(trim((string)($admin['email'] ?? '')));
    $senha = (string)($admin['senha'] ?? '');
    if ($nome === '') return [false, 'Informe o nome da rede (franqueadora).', 0];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, 'Informe um e-mail válido p/ o administrador.', 0];
    $erroSenha = franquiaSenhaValida($senha);
    if ($erroSenha !== '') return [false, $erroSenha, 0];
    if (franquiaUsuarioPorEmail($db, $email)) {
        return [false, 'Esse e-mail já tem acesso à franquia. Use outro ou recupere a senha.', 0];
    }
    $slug = franquiaSlug((string)($rede['slug'] ?? $nome));
    $baseSlug = $slug;
    for ($n = 2; franquiaDbOne($db, 'SELECT id FROM ext_franquia_redes WHERE slug = ?', 's', [$slug]); $n++) {
        $slug = $baseSlug . '-' . $n;
    }
    $config = [
        'dia_vencimento_padrao' => max(1, min(28, (int)($rede['dia_vencimento_padrao'] ?? 10))),
        'multa_bp' => franquiaPontosBase($rede['multa_pct'] ?? 2),
        'juros_mes_bp' => franquiaPontosBase($rede['juros_mes_pct'] ?? 1),
        'royalties_bp_padrao' => franquiaPontosBase($rede['royalties_pct'] ?? 0),
        'fundo_bp_padrao' => franquiaPontosBase($rede['fundo_pct'] ?? 0),
        'pix_chave' => franquiaTexto($rede['pix_chave'] ?? '', 140),
        'email_cobranca' => franquiaTexto($rede['email_cobranca'] ?? '', 180),
    ];
    franquiaDbExec($db,
        'INSERT INTO ext_franquia_redes (nome, slug, documento, email, telefone, cidade, uf, cor, config_json)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', 'sssssssss',
        [$nome, $slug, franquiaTexto($rede['documento'] ?? '', 30),
         franquiaTexto($rede['email'] ?? $email, 180), franquiaTexto($rede['telefone'] ?? '', 40),
         franquiaTexto($rede['cidade'] ?? '', 120), strtoupper(franquiaTexto($rede['uf'] ?? '', 2)),
         preg_match('/^#[0-9a-fA-F]{6}$/', (string)($rede['cor'] ?? '')) ? (string)$rede['cor'] : '#1b5e3f',
         json_encode($config, JSON_UNESCAPED_UNICODE)]);
    $redeId = $db->lastInsertId();
    franquiaDbExec($db,
        'INSERT INTO ext_franquia_usuarios (rede_id, nome, email, senha_hash, papel)
         VALUES (?, ?, ?, ?, ?)', 'issss',
        [$redeId, franquiaTexto($admin['nome'] ?? 'Administrador', 160), $email,
         franquiaSenhaHash($senha), 'admin']);
    $adminId = $db->lastInsertId();
    foreach (franquiaChecklistPadrao() as $ordem => [$categoria, $item, $peso, $obrigatorio]) {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_checklist_itens (rede_id, categoria, item, peso, obrigatorio, ordem)
             VALUES (?, ?, ?, ?, ?, ?)', 'issiii', [$redeId, $categoria, $item, $peso, $obrigatorio, $ordem]);
    }
    franquiaAuditar($db, $redeId,
        ['id' => $adminId, 'nome' => (string)($admin['nome'] ?? ''), 'email' => $email, 'papel' => 'admin'],
        'rede.criada', 'rede', $redeId, 'Rede criada: ' . $nome . ' (' . $slug . ')');
    return [true, 'Rede criada. Entre com o e-mail e a senha do administrador.', $redeId];
}

/**
 * Registra a rede como módulo base (ext_installations.base_type =
 * 'franquia'), só se o plugin já estiver em baseIntegrationPlugins()
 * — sem o registro do principal, não cria nada e não quebra o Painel.
 * Retorna [ok, mensagem, installationId].
 */
function franquiaRegistrarRedeComoBase(LocalDbAdapter $db, int $redeId, string $urlPortal): array
{
    ensureFranquiaSchema($db);
    if (!function_exists('baseIntegrationPlugins')
        || !isset(baseIntegrationPlugins()[FRANQUIA_BASE_TYPE])) {
        return [false, 'Plugin da base Franquia ainda não registrado no Core (baseIntegrationPlugins).', 0];
    }
    $rede = franquiaDbOne($db, 'SELECT * FROM ext_franquia_redes WHERE id = ?', 'i', [$redeId]);
    if (!$rede) return [false, 'Rede não encontrada.', 0];
    $url = rtrim($urlPortal, '/') . (str_contains($urlPortal, '?') ? '&' : '?')
        . 'rede=' . rawurlencode((string)$rede['slug']);
    try {
        if ((int)($rede['installation_id'] ?? 0) > 0) {
            franquiaDbExec($db,
                "UPDATE ext_installations SET name = ?, url = ?, base_type = 'franquia',
                 mapos_version = ?, notes = ? WHERE id = ?", 'ssssi',
                [(string)$rede['nome'] . ' (Franquia)', $url, FRANQUIA_MODULO_VERSAO,
                 'Módulo base Franquia: acesso próprio em franquia.php, login separado.',
                 (int)$rede['installation_id']]);
            return [true, 'Base Franquia atualizada no Painel.', (int)$rede['installation_id']];
        }
        franquiaDbExec($db,
            "INSERT INTO ext_installations (name, url, mapos_version, responsible, environment, status, base_type, notes)
             VALUES (?, ?, ?, ?, 'Producao', 'Ativa', 'franquia', ?)", 'sssss',
            [(string)$rede['nome'] . ' (Franquia)', $url, FRANQUIA_MODULO_VERSAO,
             (string)$rede['email'],
             'Módulo base Franquia: acesso próprio em franquia.php, login separado.']);
        $instId = $db->lastInsertId();
        franquiaDbExec($db, 'UPDATE ext_franquia_redes SET installation_id = ? WHERE id = ?',
            'ii', [$instId, $redeId]);
        return [true, 'Rede registrada como módulo base no Painel.', $instId];
    } catch (Throwable $e) {
        return [false, 'Não registrou a base agora. Tente de novo.', 0];
    }
}

function franquiaRede(LocalDbAdapter $db, int $redeId): ?array
{
    ensureFranquiaSchema($db);
    $rede = franquiaDbOne($db, 'SELECT * FROM ext_franquia_redes WHERE id = ?', 'i', [$redeId]);
    if ($rede) {
        $rede['config'] = json_decode((string)($rede['config_json'] ?? ''), true) ?: [];
    }
    return $rede;
}

function franquiaSalvarRede(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'rede.editar')) return [false, 'Sem permissão p/ configurar a rede.'];
    $redeId = (int)$usuario['rede_id'];
    $rede = franquiaRede($db, $redeId);
    if (!$rede) return [false, 'Rede não encontrada.'];
    $config = array_merge((array)$rede['config'], [
        'dia_vencimento_padrao' => max(1, min(28, (int)($dados['dia_vencimento_padrao'] ?? 10))),
        'multa_bp' => franquiaPontosBase($dados['multa_pct'] ?? 2),
        'juros_mes_bp' => franquiaPontosBase($dados['juros_mes_pct'] ?? 1),
        'royalties_bp_padrao' => franquiaPontosBase($dados['royalties_pct'] ?? 0),
        'fundo_bp_padrao' => franquiaPontosBase($dados['fundo_pct'] ?? 0),
        'pix_chave' => franquiaTexto($dados['pix_chave'] ?? '', 140),
        'email_cobranca' => franquiaTexto($dados['email_cobranca'] ?? '', 180),
    ]);
    franquiaDbExec($db,
        'UPDATE ext_franquia_redes SET nome = ?, documento = ?, email = ?, telefone = ?,
         cidade = ?, uf = ?, cor = ?, config_json = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
        'ssssssssi',
        [franquiaTexto($dados['nome'] ?? $rede['nome'], 160) ?: (string)$rede['nome'],
         franquiaTexto($dados['documento'] ?? '', 30), franquiaTexto($dados['email'] ?? '', 180),
         franquiaTexto($dados['telefone'] ?? '', 40), franquiaTexto($dados['cidade'] ?? '', 120),
         strtoupper(franquiaTexto($dados['uf'] ?? '', 2)),
         preg_match('/^#[0-9a-fA-F]{6}$/', (string)($dados['cor'] ?? '')) ? (string)($dados['cor'] ?? '') : (string)$rede['cor'],
         json_encode($config, JSON_UNESCAPED_UNICODE), $redeId]);
    franquiaAuditar($db, $redeId, $usuario, 'rede.configurada', 'rede', $redeId, 'Configurações da rede salvas.');
    return [true, 'Rede salva.'];
}

/**
 * IDs de unidade que o usuário enxerga; null = todas da rede.
 * Franqueado: as dele (+ filiais da matriz dele). Usuário preso a uma
 * unidade: ela (+ filiais, se for matriz).
 */
function franquiaUnidadesPermitidas(LocalDbAdapter $db, array $usuario): ?array
{
    ensureFranquiaSchema($db);
    $redeId = (int)$usuario['rede_id'];
    $papel = (string)($usuario['papel'] ?? '');
    $franqueadoId = (int)($usuario['franqueado_id'] ?? 0);
    $unidadeId = (int)($usuario['unidade_id'] ?? 0);
    if ($papel !== 'franqueado' && $unidadeId <= 0) return null;
    $rows = franquiaDbAll($db,
        'SELECT id, matriz_id, franqueado_id FROM ext_franquia_unidades WHERE rede_id = ?',
        'i', [$redeId]);
    $ids = [];
    foreach ($rows as $r) {
        if (($franqueadoId > 0 && (int)$r['franqueado_id'] === $franqueadoId)
            || (int)$r['id'] === $unidadeId) {
            $ids[(int)$r['id']] = true;
        }
    }
    // Filiais das matrizes permitidas entram junto.
    foreach ($rows as $r) {
        if ((int)($r['matriz_id'] ?? 0) > 0 && isset($ids[(int)$r['matriz_id']])) {
            $ids[(int)$r['id']] = true;
        }
    }
    return array_keys($ids);
}

/** Fragmento SQL de escopo p/ coluna de unidade. [sql, types, params] */
function franquiaEscopoUnidadeSql(LocalDbAdapter $db, array $usuario, string $coluna): array
{
    $ids = franquiaUnidadesPermitidas($db, $usuario);
    if ($ids === null) return ['', '', []];
    if (!$ids) return [' AND 1 = 0', '', []];
    return [' AND ' . $coluna . ' IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
        str_repeat('i', count($ids)), $ids];
}

function franquiaPodeVerUnidade(LocalDbAdapter $db, array $usuario, int $unidadeId): bool
{
    $ids = franquiaUnidadesPermitidas($db, $usuario);
    return $ids === null || in_array($unidadeId, $ids, true);
}

/** Instalações (bases) do Painel p/ vincular unidade — só id/nome/tipo. */
function franquiaInstalacoesDoPainel(LocalDbAdapter $db): array
{
    try {
        return franquiaDbAll($db,
            "SELECT id, name, url, base_type, status FROM ext_installations
             WHERE COALESCE(base_type, 'mapos') <> 'franquia' ORDER BY name");
    } catch (Throwable $e) {
        return [];
    }
}

// ---------------------------------------------------------------------------
// Cadastros: franqueados, unidades, contratos, usuários
// ---------------------------------------------------------------------------

function franquiaListarFranqueados(LocalDbAdapter $db, array $usuario): array
{
    ensureFranquiaSchema($db);
    [$escopo, $types, $params] = ['', '', []];
    if ((string)($usuario['papel'] ?? '') === 'franqueado') {
        $escopo = ' AND f.id = ?';
        $types = 'i';
        $params = [(int)($usuario['franqueado_id'] ?? 0)];
    }
    return franquiaDbAll($db,
        "SELECT f.*, (SELECT COUNT(*) FROM ext_franquia_unidades u WHERE u.franqueado_id = f.id) AS unidades
         FROM ext_franquia_franqueados f WHERE f.rede_id = ?$escopo ORDER BY f.nome",
        'i' . $types, array_merge([(int)$usuario['rede_id']], $params));
}

function franquiaSalvarFranqueado(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'franqueados.editar')) return [false, 'Sem permissão p/ editar franqueados.', 0];
    $redeId = (int)$usuario['rede_id'];
    $id = (int)($dados['id'] ?? 0);
    $nome = franquiaTexto($dados['nome'] ?? '', 160);
    if ($nome === '') return [false, 'Informe o nome do franqueado.', 0];
    $status = franquiaOpcao($dados['status'] ?? null, ['ativo', 'inativo', 'prospecto'], 'ativo');
    $vals = [$nome, franquiaTexto($dados['documento'] ?? '', 30),
        franquiaTexto($dados['email'] ?? '', 180), franquiaTexto($dados['telefone'] ?? '', 40),
        franquiaTexto($dados['endereco'] ?? '', 500), franquiaTexto($dados['socios'] ?? '', 500),
        $status, franquiaTexto($dados['observacoes'] ?? '', 1000)];
    if ($id > 0) {
        $existe = franquiaDbOne($db, 'SELECT id FROM ext_franquia_franqueados WHERE id = ? AND rede_id = ?',
            'ii', [$id, $redeId]);
        if (!$existe) return [false, 'Franqueado não encontrado nesta rede.', 0];
        franquiaDbExec($db,
            'UPDATE ext_franquia_franqueados SET nome = ?, documento = ?, email = ?, telefone = ?,
             endereco = ?, socios = ?, status = ?, observacoes = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND rede_id = ?', 'ssssssssii', array_merge($vals, [$id, $redeId]));
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_franqueados (rede_id, nome, documento, email, telefone, endereco, socios, status, observacoes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', 'issssssss', array_merge([$redeId], $vals));
        $id = $db->lastInsertId();
    }
    franquiaAuditar($db, $redeId, $usuario, 'franqueado.salvo', 'franqueado', $id, 'Franqueado salvo: ' . $nome);
    return [true, 'Franqueado salvo.', $id];
}

/** Unidades da rede já agrupadas: matrizes com suas filiais dentro. */
function franquiaListarUnidades(LocalDbAdapter $db, array $usuario, bool $agrupar = true): array
{
    ensureFranquiaSchema($db);
    [$escopo, $types, $params] = franquiaEscopoUnidadeSql($db, $usuario, 'u.id');
    $rows = franquiaDbAll($db,
        "SELECT u.*, f.nome AS franqueado_nome, m.nome AS matriz_nome,
                i.name AS instalacao_nome, i.base_type AS instalacao_tipo
         FROM ext_franquia_unidades u
         LEFT JOIN ext_franquia_franqueados f ON f.id = u.franqueado_id
         LEFT JOIN ext_franquia_unidades m ON m.id = u.matriz_id
         LEFT JOIN ext_installations i ON i.id = u.installation_id
         WHERE u.rede_id = ?$escopo
         ORDER BY (u.matriz_id IS NOT NULL), u.nome",
        'i' . $types, array_merge([(int)$usuario['rede_id']], $params));
    if (!$agrupar) return $rows;
    $matrizes = [];
    $filiais = [];
    foreach ($rows as $r) {
        if ((int)($r['matriz_id'] ?? 0) > 0) $filiais[(int)$r['matriz_id']][] = $r;
        else $matrizes[] = $r;
    }
    foreach ($matrizes as &$m) {
        $m['filiais'] = $filiais[(int)$m['id']] ?? [];
        unset($filiais[(int)$m['id']]);
    }
    unset($m);
    // Filial cuja matriz ficou fora do escopo aparece solta (não some).
    foreach ($filiais as $lista) {
        foreach ($lista as $f) { $f['filiais'] = []; $matrizes[] = $f; }
    }
    return $matrizes;
}

function franquiaSalvarUnidade(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'unidades.editar')) return [false, 'Sem permissão p/ editar unidades.', 0];
    $redeId = (int)$usuario['rede_id'];
    $id = (int)($dados['id'] ?? 0);
    $nome = franquiaTexto($dados['nome'] ?? '', 160);
    if ($nome === '') return [false, 'Informe o nome da unidade.', 0];
    $tipo = franquiaOpcao($dados['tipo'] ?? null, ['matriz', 'filial', 'propria'], 'filial');
    $matrizId = (int)($dados['matriz_id'] ?? 0);
    if ($tipo === 'matriz') $matrizId = 0;
    if ($matrizId > 0) {
        $matriz = franquiaDbOne($db,
            'SELECT id, tipo FROM ext_franquia_unidades WHERE id = ? AND rede_id = ?',
            'ii', [$matrizId, $redeId]);
        if (!$matriz) return [false, 'Matriz não encontrada nesta rede.', 0];
        if ($matrizId === $id) return [false, 'A unidade não pode ser matriz dela mesma.', 0];
    }
    $franqueadoId = (int)($dados['franqueado_id'] ?? 0);
    if ($franqueadoId > 0 && !franquiaDbOne($db,
        'SELECT id FROM ext_franquia_franqueados WHERE id = ? AND rede_id = ?', 'ii', [$franqueadoId, $redeId])) {
        return [false, 'Franqueado não encontrado nesta rede.', 0];
    }
    $installationId = (int)($dados['installation_id'] ?? 0);
    if ($installationId > 0) {
        $outra = franquiaDbOne($db,
            'SELECT id, nome FROM ext_franquia_unidades WHERE installation_id = ? AND id <> ? LIMIT 1',
            'ii', [$installationId, $id]);
        if ($outra) {
            return [false, 'Essa base já está ligada à unidade "' . (string)$outra['nome'] . '". Uma base, uma unidade.', 0];
        }
    }
    $status = franquiaOpcao($dados['status'] ?? null, ['ativa', 'implantacao', 'suspensa', 'encerrada'], 'ativa');
    $vals = [$matrizId > 0 ? $matrizId : null, $franqueadoId > 0 ? $franqueadoId : null,
        $installationId > 0 ? $installationId : null, $tipo, $nome,
        franquiaTexto($dados['codigo'] ?? '', 40), franquiaTexto($dados['cidade'] ?? '', 120),
        strtoupper(franquiaTexto($dados['uf'] ?? '', 2)), franquiaTexto($dados['endereco'] ?? '', 500),
        franquiaTexto($dados['telefone'] ?? '', 40), franquiaTexto($dados['email'] ?? '', 180),
        franquiaTexto($dados['responsavel'] ?? '', 120), $status,
        franquiaDataValida($dados['data_abertura'] ?? null),
        franquiaCentavos($dados['meta_mensal'] ?? null) ?? 0,
        franquiaTexto($dados['observacoes'] ?? '', 1000)];
    $types = 'iiisssssssssssis';
    if ($id > 0) {
        if (!franquiaDbOne($db, 'SELECT id FROM ext_franquia_unidades WHERE id = ? AND rede_id = ?',
            'ii', [$id, $redeId])) {
            return [false, 'Unidade não encontrada nesta rede.', 0];
        }
        franquiaDbExec($db,
            'UPDATE ext_franquia_unidades SET matriz_id = ?, franqueado_id = ?, installation_id = ?,
             tipo = ?, nome = ?, codigo = ?, cidade = ?, uf = ?, endereco = ?, telefone = ?,
             email = ?, responsavel = ?, status = ?, data_abertura = ?, meta_mensal_cents = ?,
             observacoes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND rede_id = ?',
            $types . 'ii', array_merge($vals, [$id, $redeId]));
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_unidades (rede_id, matriz_id, franqueado_id, installation_id, tipo,
             nome, codigo, cidade, uf, endereco, telefone, email, responsavel, status, data_abertura,
             meta_mensal_cents, observacoes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'i' . $types, array_merge([$redeId], $vals));
        $id = $db->lastInsertId();
    }
    franquiaAuditar($db, $redeId, $usuario, 'unidade.salva', 'unidade', $id,
        'Unidade salva: ' . $nome . ' (' . $tipo . ')');
    return [true, 'Unidade salva.', $id];
}

function franquiaListarContratos(LocalDbAdapter $db, array $usuario): array
{
    ensureFranquiaSchema($db);
    [$escopo, $types, $params] = franquiaEscopoUnidadeSql($db, $usuario, 'c.unidade_id');
    $rows = franquiaDbAll($db,
        "SELECT c.*, u.nome AS unidade_nome, u.tipo AS unidade_tipo, f.nome AS franqueado_nome
         FROM ext_franquia_contratos c
         JOIN ext_franquia_unidades u ON u.id = c.unidade_id
         LEFT JOIN ext_franquia_franqueados f ON f.id = c.franqueado_id
         WHERE c.rede_id = ?$escopo ORDER BY c.fim IS NULL, c.fim, u.nome",
        'i' . $types, array_merge([(int)$usuario['rede_id']], $params));
    $hoje = date('Y-m-d');
    foreach ($rows as &$r) {
        $r['royalties_pct'] = franquiaPctTexto((int)$r['royalties_bp']);
        $r['fundo_pct'] = franquiaPctTexto((int)$r['fundo_bp']);
        $r['vence_em_dias'] = !empty($r['fim'])
            ? (int)floor((strtotime((string)$r['fim']) - strtotime($hoje)) / 86400) : null;
        $r['alerta'] = $r['vence_em_dias'] !== null && $r['vence_em_dias'] < 0
            ? 'vencido' : ($r['vence_em_dias'] !== null && $r['vence_em_dias'] <= 90 ? 'renovar' : '');
    }
    unset($r);
    return $rows;
}

function franquiaSalvarContrato(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'contratos.editar')) return [false, 'Sem permissão p/ editar contratos.', 0];
    $redeId = (int)$usuario['rede_id'];
    $id = (int)($dados['id'] ?? 0);
    $unidadeId = (int)($dados['unidade_id'] ?? 0);
    $unidade = franquiaDbOne($db, 'SELECT * FROM ext_franquia_unidades WHERE id = ? AND rede_id = ?',
        'ii', [$unidadeId, $redeId]);
    if (!$unidade) return [false, 'Escolha a unidade do contrato.', 0];
    $inicio = franquiaDataValida($dados['inicio'] ?? null);
    $fim = franquiaDataValida($dados['fim'] ?? null);
    if ($inicio && $fim && $fim < $inicio) return [false, 'O fim da vigência é antes do início.', 0];
    $status = franquiaOpcao($dados['status'] ?? null, ['vigente', 'renovacao', 'encerrado', 'rescindido', 'minuta'], 'vigente');
    $franqueadoId = (int)($dados['franqueado_id'] ?? 0) ?: (int)($unidade['franqueado_id'] ?? 0);
    $vals = [$unidadeId, $franqueadoId > 0 ? $franqueadoId : null,
        franquiaTexto($dados['numero'] ?? '', 60), $inicio, $fim,
        franquiaDataValida($dados['cof_entregue_em'] ?? null),
        franquiaDataValida($dados['assinado_em'] ?? null),
        franquiaCentavos($dados['taxa_inicial'] ?? null) ?? 0,
        max(1, min(60, (int)($dados['taxa_parcelas'] ?? 1))),
        franquiaPontosBase($dados['royalties_pct'] ?? 0),
        franquiaCentavos($dados['royalties_minimo'] ?? null) ?? 0,
        franquiaPontosBase($dados['fundo_pct'] ?? 0),
        franquiaCentavos($dados['fundo_minimo'] ?? null) ?? 0,
        franquiaTexto($dados['territorio'] ?? '', 190),
        !empty($dados['exclusividade']) ? 1 : 0,
        max(1, min(28, (int)($dados['dia_vencimento'] ?? 10))),
        franquiaPontosBase($dados['multa_pct'] ?? 2),
        franquiaPontosBase($dados['juros_mes_pct'] ?? 1),
        $status, franquiaTexto($dados['observacoes'] ?? '', 1000)];
    $types = 'iisssssiiiiiisiiiiss';
    if ($id > 0) {
        if (!franquiaDbOne($db, 'SELECT id FROM ext_franquia_contratos WHERE id = ? AND rede_id = ?',
            'ii', [$id, $redeId])) {
            return [false, 'Contrato não encontrado nesta rede.', 0];
        }
        franquiaDbExec($db,
            'UPDATE ext_franquia_contratos SET unidade_id = ?, franqueado_id = ?, numero = ?,
             inicio = ?, fim = ?, cof_entregue_em = ?, assinado_em = ?, taxa_inicial_cents = ?,
             taxa_parcelas = ?, royalties_bp = ?, royalties_minimo_cents = ?, fundo_bp = ?,
             fundo_minimo_cents = ?, territorio = ?, exclusividade = ?, dia_vencimento = ?,
             multa_bp = ?, juros_mes_bp = ?, status = ?, observacoes = ?,
             updated_at = CURRENT_TIMESTAMP WHERE id = ? AND rede_id = ?',
            $types . 'ii', array_merge($vals, [$id, $redeId]));
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_contratos (rede_id, unidade_id, franqueado_id, numero, inicio, fim,
             cof_entregue_em, assinado_em, taxa_inicial_cents, taxa_parcelas, royalties_bp,
             royalties_minimo_cents, fundo_bp, fundo_minimo_cents, territorio, exclusividade,
             dia_vencimento, multa_bp, juros_mes_bp, status, observacoes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'i' . $types, array_merge([$redeId], $vals));
        $id = $db->lastInsertId();
    }
    franquiaAuditar($db, $redeId, $usuario, 'contrato.salvo', 'contrato', $id,
        'Contrato salvo p/ ' . (string)$unidade['nome'] . ' (royalties '
        . franquiaPctTexto(franquiaPontosBase($dados['royalties_pct'] ?? 0)) . ', fundo '
        . franquiaPctTexto(franquiaPontosBase($dados['fundo_pct'] ?? 0)) . ')');
    return [true, 'Contrato salvo.', $id];
}

/** Contrato vigente da unidade na competência (ou o mais recente). */
function franquiaContratoVigente(LocalDbAdapter $db, int $unidadeId, string $competencia): ?array
{
    ensureFranquiaSchema($db);
    $ref = $competencia . '-01';
    return franquiaDbOne($db,
        "SELECT * FROM ext_franquia_contratos
         WHERE unidade_id = ? AND status IN ('vigente', 'renovacao')
           AND (inicio IS NULL OR inicio <= ?) AND (fim IS NULL OR fim >= ?)
         ORDER BY inicio DESC LIMIT 1", 'iss', [$unidadeId, $ref, $ref]);
}

function franquiaListarUsuarios(LocalDbAdapter $db, array $usuario): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'usuarios.editar')) return [];
    $rows = franquiaDbAll($db,
        'SELECT u.id, u.rede_id, u.franqueado_id, u.unidade_id, u.nome, u.email, u.papel,
                u.permissoes_json, u.ativo, u.trocar_senha, u.ultimo_login_at, u.created_at,
                f.nome AS franqueado_nome, un.nome AS unidade_nome
         FROM ext_franquia_usuarios u
         LEFT JOIN ext_franquia_franqueados f ON f.id = u.franqueado_id
         LEFT JOIN ext_franquia_unidades un ON un.id = u.unidade_id
         WHERE u.rede_id = ? ORDER BY u.nome', 'i', [(int)$usuario['rede_id']]);
    $papeis = franquiaPapeis();
    foreach ($rows as &$r) {
        $r['papel_label'] = $papeis[(string)$r['papel']]['label'] ?? (string)$r['papel'];
        $r['permissoes'] = franquiaPermissoesDoUsuario($r);
    }
    unset($r);
    return $rows;
}

/** Cria/edita usuário da franquia. Senha vazia na edição = mantém. */
function franquiaSalvarUsuario(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'usuarios.editar')) return [false, 'Sem permissão p/ gerenciar usuários.', 0];
    $redeId = (int)$usuario['rede_id'];
    $id = (int)($dados['id'] ?? 0);
    $nome = franquiaTexto($dados['nome'] ?? '', 160);
    $email = strtolower(trim((string)($dados['email'] ?? '')));
    $papel = (string)($dados['papel'] ?? 'visualizador');
    if ($nome === '') return [false, 'Informe o nome do usuário.', 0];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [false, 'Informe um e-mail válido.', 0];
    if (!isset(franquiaPapeis()[$papel])) return [false, 'Papel inválido.', 0];
    $donoEmail = franquiaUsuarioPorEmail($db, $email);
    if ($donoEmail && (int)$donoEmail['id'] !== $id) {
        return [false, 'Esse e-mail já tem acesso à franquia (o login é pelo e-mail).', 0];
    }
    $senha = (string)($dados['senha'] ?? '');
    if ($id === 0 || $senha !== '') {
        $erro = franquiaSenhaValida($senha);
        if ($erro !== '') return [false, $erro, 0];
    }
    $franqueadoId = (int)($dados['franqueado_id'] ?? 0);
    $unidadeId = (int)($dados['unidade_id'] ?? 0);
    if ($papel === 'franqueado' && $franqueadoId <= 0 && $unidadeId <= 0) {
        return [false, 'Franqueado precisa estar ligado a um franqueado ou a uma unidade (senão não vê nada).', 0];
    }
    $permissoes = ['conceder' => [], 'retirar' => []];
    foreach ((array)($dados['conceder'] ?? []) as $p) {
        if (isset(franquiaPermissoesCatalogo()[(string)$p])) $permissoes['conceder'][] = (string)$p;
    }
    foreach ((array)($dados['retirar'] ?? []) as $p) {
        if (isset(franquiaPermissoesCatalogo()[(string)$p])) $permissoes['retirar'][] = (string)$p;
    }
    $ativo = !isset($dados['ativo']) || !empty($dados['ativo']) ? 1 : 0;
    if ($id > 0 && $id === (int)$usuario['id'] && ($ativo === 0 || $papel !== 'admin')) {
        return [false, 'Você não pode se desativar nem tirar o próprio acesso de administrador.', 0];
    }
    if ($id > 0) {
        $atual = franquiaDbOne($db, 'SELECT * FROM ext_franquia_usuarios WHERE id = ? AND rede_id = ?',
            'ii', [$id, $redeId]);
        if (!$atual) return [false, 'Usuário não encontrado nesta rede.', 0];
        if ((string)$atual['papel'] === 'admin' && ($papel !== 'admin' || $ativo === 0)) {
            $admins = franquiaDbOne($db,
                "SELECT COUNT(*) AS c FROM ext_franquia_usuarios
                 WHERE rede_id = ? AND papel = 'admin' AND ativo = 1 AND id <> ?",
                'ii', [$redeId, $id]);
            if ((int)($admins['c'] ?? 0) === 0) {
                return [false, 'A rede precisa de pelo menos um administrador ativo.', 0];
            }
        }
        franquiaDbExec($db,
            'UPDATE ext_franquia_usuarios SET franqueado_id = ?, unidade_id = ?, nome = ?, email = ?,
             papel = ?, permissoes_json = ?, ativo = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND rede_id = ?', 'iissssiii',
            [$franqueadoId > 0 ? $franqueadoId : null, $unidadeId > 0 ? $unidadeId : null,
             $nome, $email, $papel, json_encode($permissoes, JSON_UNESCAPED_UNICODE),
             $ativo, $id, $redeId]);
        if ($senha !== '') {
            franquiaDbExec($db,
                'UPDATE ext_franquia_usuarios SET senha_hash = ?, trocar_senha = 1 WHERE id = ?',
                'si', [franquiaSenhaHash($senha), $id]);
            franquiaSessoesRevogarTodas($db, $id);
        }
        if ($ativo === 0) franquiaSessoesRevogarTodas($db, $id);
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_usuarios (rede_id, franqueado_id, unidade_id, nome, email,
             senha_hash, papel, permissoes_json, ativo, trocar_senha)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)', 'iiissssssi',
            [$redeId, $franqueadoId > 0 ? $franqueadoId : null,
             $unidadeId > 0 ? $unidadeId : null, $nome, $email,
             franquiaSenhaHash($senha), $papel,
             json_encode($permissoes, JSON_UNESCAPED_UNICODE), $ativo]);
        $id = $db->lastInsertId();
    }
    franquiaAuditar($db, $redeId, $usuario, 'usuario.salvo', 'usuario', $id,
        'Usuário salvo: ' . $nome . ' (' . $email . ', ' . $papel . ')');
    return [true, 'Usuário salvo. A senha inicial deve ser trocada no primeiro acesso.', $id];
}

/** Troca a própria senha (exige a atual). */
function franquiaTrocarPropriaSenha(LocalDbAdapter $db, array $usuario, string $atual, string $nova): array
{
    ensureFranquiaSchema($db);
    $erro = franquiaSenhaValida($nova);
    if ($erro !== '') return [false, $erro];
    $row = franquiaDbOne($db, 'SELECT senha_hash FROM ext_franquia_usuarios WHERE id = ?',
        'i', [(int)$usuario['id']]);
    if (!$row || !password_verify($atual, (string)$row['senha_hash'])) {
        return [false, 'A senha atual não confere.'];
    }
    franquiaDbExec($db,
        'UPDATE ext_franquia_usuarios SET senha_hash = ?, trocar_senha = 0 WHERE id = ?',
        'si', [franquiaSenhaHash($nova), (int)$usuario['id']]);
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'senha.trocada',
        'usuario', (int)$usuario['id'], 'Senha trocada pelo próprio usuário.');
    return [true, 'Senha trocada.'];
}

// ---------------------------------------------------------------------------
// Faturamento das lojas (declarado, coletado da base ou importado)
// ---------------------------------------------------------------------------

function franquiaDeclararFaturamento(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'faturamento.declarar')) {
        return [false, 'Sem permissão p/ declarar faturamento.', 0];
    }
    $redeId = (int)$usuario['rede_id'];
    $unidadeId = (int)($dados['unidade_id'] ?? 0);
    $competencia = franquiaCompetencia($dados['competencia'] ?? '');
    if (!$competencia) return [false, 'Competência inválida. Use AAAA-MM.', 0];
    if (!franquiaDbOne($db, 'SELECT id FROM ext_franquia_unidades WHERE id = ? AND rede_id = ?',
        'ii', [$unidadeId, $redeId]) || !franquiaPodeVerUnidade($db, $usuario, $unidadeId)) {
        return [false, 'Unidade não encontrada ou fora do seu acesso.', 0];
    }
    $bruta = isset($dados['receita_bruta_cents']) ? (int)$dados['receita_bruta_cents']
        : franquiaCentavos($dados['receita_bruta'] ?? null);
    if ($bruta === null || $bruta < 0) return [false, 'Informe a receita bruta do mês.', 0];
    $liquida = isset($dados['receita_liquida_cents']) ? (int)$dados['receita_liquida_cents']
        : (franquiaCentavos($dados['receita_liquida'] ?? null) ?? $bruta);
    $origem = franquiaOpcao($dados['origem'] ?? null, ['manual', 'base_mapos', 'importado'], 'manual');
    $status = franquiaOpcao($dados['status'] ?? null, ['declarada', 'conferida', 'divergente'], 'declarada');
    $existente = franquiaDbOne($db,
        'SELECT id FROM ext_franquia_faturamentos WHERE unidade_id = ? AND competencia = ?',
        'is', [$unidadeId, $competencia]);
    $vals = [$bruta, $liquida, max(0, (int)($dados['vendas_qtd'] ?? 0)),
        max(0, (int)($dados['os_qtd'] ?? 0)), $origem, $status, (int)$usuario['id'],
        franquiaTexto($dados['observacoes'] ?? '', 1000)];
    if ($existente) {
        $id = (int)$existente['id'];
        franquiaDbExec($db,
            'UPDATE ext_franquia_faturamentos SET receita_bruta_cents = ?, receita_liquida_cents = ?,
             vendas_qtd = ?, os_qtd = ?, origem = ?, status = ?, declarado_por = ?,
             observacoes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'iiiissisi', array_merge($vals, [$id]));
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_faturamentos (rede_id, unidade_id, competencia,
             receita_bruta_cents, receita_liquida_cents, vendas_qtd, os_qtd, origem, status,
             declarado_por, observacoes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'iisiiiissis', array_merge([$redeId, $unidadeId, $competencia], $vals));
        $id = $db->lastInsertId();
    }
    franquiaAuditar($db, $redeId, $usuario, 'faturamento.declarado', 'unidade', $unidadeId,
        'Faturamento ' . $competencia . ' declarado: ' . formatBRL($bruta) . ' (' . $origem . ')');
    return [true, 'Faturamento de ' . $competencia . ' salvo: ' . formatBRL($bruta) . '.', $id];
}

/**
 * Coleta o faturamento da competência direto da base MapOS da unidade,
 * pelo Painel (leitura agregada controlada: vendas faturadas + OS
 * faturadas/finalizadas, mesmo critério dos Relatórios). Grava como
 * origem base_mapos. Retorna [ok, mensagem, dados].
 */
function franquiaColetarFaturamentoBase(LocalDbAdapter $db, array $usuario, int $unidadeId, string $competencia): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'faturamento.declarar')) {
        return [false, 'Sem permissão p/ coletar faturamento.', null];
    }
    $competencia = franquiaCompetencia($competencia);
    if (!$competencia) return [false, 'Competência inválida. Use AAAA-MM.', null];
    $unidade = franquiaDbOne($db, 'SELECT * FROM ext_franquia_unidades WHERE id = ? AND rede_id = ?',
        'ii', [$unidadeId, (int)$usuario['rede_id']]);
    if (!$unidade || !franquiaPodeVerUnidade($db, $usuario, $unidadeId)) {
        return [false, 'Unidade não encontrada ou fora do seu acesso.', null];
    }
    $instId = (int)($unidade['installation_id'] ?? 0);
    if ($instId <= 0) {
        return [false, 'Unidade sem base ligada. Ligue a base (MapOS) no cadastro da unidade ou declare manualmente.', null];
    }
    $inst = franquiaDbOne($db, 'SELECT * FROM ext_installations WHERE id = ?', 'i', [$instId]);
    if (!$inst || !function_exists('baseDbConnection')) {
        return [false, 'Base da unidade não encontrada no Painel.', null];
    }
    $conn = baseDbConnection($inst);
    if (!$conn) {
        return [false, 'Banco da base inacessível ao Painel agora. Confira o caminho da base em Ambientes.', null];
    }
    $inicio = $competencia . '-01';
    $fim = date('Y-m-t', strtotime($inicio));
    $ler = function (string $sql, array $params) use ($conn): ?array {
        try {
            $st = $conn->prepare($sql);
            if (!$st) return null;
            $st->bind_param(str_repeat('s', count($params)), ...$params);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    };
    $vendas = $ler(
        "SELECT COUNT(*) AS qtd, COALESCE(SUM(valorTotal), 0) AS total FROM vendas
         WHERE faturado = 1 AND LOWER(COALESCE(status, '')) NOT LIKE '%cancel%'
           AND DATE(dataVenda) BETWEEN ? AND ?", [$inicio, $fim]);
    $os = $ler(
        "SELECT COUNT(*) AS qtd, COALESCE(SUM(o.valorTotal), 0) AS total
         FROM os o LEFT JOIN os_status s ON s.id = o.status_id
         WHERE DATE(COALESCE(o.dataFinal, o.dataInicial)) BETWEEN ? AND ?
           AND (o.faturado = 1 OR LOWER(COALESCE(s.status, '')) LIKE '%finaliz%'
                OR LOWER(COALESCE(s.status, '')) LIKE '%faturad%')
           AND LOWER(COALESCE(s.status, '')) NOT LIKE '%cancel%'", [$inicio, $fim]);
    if (method_exists($conn, 'close')) $conn->close();
    if ($vendas === null && $os === null) {
        return [false, 'Não consegui ler vendas/OS dessa base (estrutura diferente do esperado). Declare manualmente.', null];
    }
    $totalCents = (int)round((((float)($vendas['total'] ?? 0)) + ((float)($os['total'] ?? 0))) * 100);
    [$ok, $msg, $id] = franquiaDeclararFaturamento($db, $usuario, [
        'unidade_id' => $unidadeId, 'competencia' => $competencia,
        'receita_bruta' => $totalCents, 'receita_liquida' => $totalCents,
        'vendas_qtd' => (int)($vendas['qtd'] ?? 0), 'os_qtd' => (int)($os['qtd'] ?? 0),
        'origem' => 'base_mapos', 'status' => 'conferida',
        'observacoes' => 'Coletado da base ' . (string)($inst['name'] ?? '') . ' pelo Painel.',
    ]);
    // franquiaCentavos() trata inteiro como centavos: totalCents já é centavos.
    return [$ok, $ok ? 'Coletado da base: ' . formatBRL($totalCents) . ' em ' . $competencia
        . ' (' . (int)($vendas['qtd'] ?? 0) . ' vendas, ' . (int)($os['qtd'] ?? 0) . ' OS).' : $msg,
        ['id' => $id, 'receita_bruta_cents' => $totalCents,
         'vendas_qtd' => (int)($vendas['qtd'] ?? 0), 'os_qtd' => (int)($os['qtd'] ?? 0)]];
}

function franquiaListarFaturamentos(LocalDbAdapter $db, array $usuario, string $competencia = ''): array
{
    ensureFranquiaSchema($db);
    [$escopo, $types, $params] = franquiaEscopoUnidadeSql($db, $usuario, 'f.unidade_id');
    $filtro = '';
    if (franquiaCompetencia($competencia)) {
        $filtro = ' AND f.competencia = ?';
        $types .= 's';
        $params[] = $competencia;
    }
    return franquiaDbAll($db,
        "SELECT f.*, u.nome AS unidade_nome, u.tipo AS unidade_tipo, u.matriz_id,
                m.nome AS matriz_nome
         FROM ext_franquia_faturamentos f
         JOIN ext_franquia_unidades u ON u.id = f.unidade_id
         LEFT JOIN ext_franquia_unidades m ON m.id = u.matriz_id
         WHERE f.rede_id = ?$escopo$filtro
         ORDER BY f.competencia DESC, u.nome LIMIT 500",
        'i' . $types, array_merge([(int)$usuario['rede_id']], $params));
}

function franquiaSalvarMeta(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'metas.editar')) return [false, 'Sem permissão p/ definir metas.'];
    $unidadeId = (int)($dados['unidade_id'] ?? 0);
    $competencia = franquiaCompetencia($dados['competencia'] ?? '');
    $meta = isset($dados['meta_cents']) ? (int)$dados['meta_cents'] : franquiaCentavos($dados['meta'] ?? null);
    if (!$competencia || $meta === null || $meta < 0) return [false, 'Informe unidade, competência e meta.'];
    if (!franquiaDbOne($db, 'SELECT id FROM ext_franquia_unidades WHERE id = ? AND rede_id = ?',
        'ii', [$unidadeId, (int)$usuario['rede_id']])) {
        return [false, 'Unidade não encontrada nesta rede.'];
    }
    $existente = franquiaDbOne($db,
        'SELECT id FROM ext_franquia_metas WHERE unidade_id = ? AND competencia = ?',
        'is', [$unidadeId, $competencia]);
    if ($existente) {
        franquiaDbExec($db,
            'UPDATE ext_franquia_metas SET meta_cents = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'ii', [$meta, (int)$existente['id']]);
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_metas (rede_id, unidade_id, competencia, meta_cents) VALUES (?, ?, ?, ?)',
            'iisi', [(int)$usuario['rede_id'], $unidadeId, $competencia, $meta]);
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'meta.definida', 'unidade', $unidadeId,
        'Meta ' . $competencia . ': ' . formatBRL($meta));
    return [true, 'Meta salva.'];
}

// ---------------------------------------------------------------------------
// Cobranças: royalties, fundo de propaganda, taxa inicial e outras
// ---------------------------------------------------------------------------

/** Valor devido com multa/juros de atraso na data de referência. */
function franquiaCobrancaDevido(array $cobranca, ?array $contrato = null, ?string $hoje = null): array
{
    $valor = max(0, (int)$cobranca['valor_cents'] - (int)$cobranca['desconto_cents']
        + (int)$cobranca['acrescimo_cents']);
    $pago = (int)$cobranca['pago_cents'];
    $saldo = max(0, $valor - $pago);
    $hoje = $hoje ?: date('Y-m-d');
    $diasAtraso = 0;
    $multa = 0;
    $juros = 0;
    if ($saldo > 0 && !empty($cobranca['vencimento']) && (string)$cobranca['vencimento'] < $hoje
        && !in_array((string)$cobranca['status'], ['paga', 'cancelada'], true)) {
        $diasAtraso = (int)floor((strtotime($hoje) - strtotime((string)$cobranca['vencimento'])) / 86400);
        $multaBp = (int)($contrato['multa_bp'] ?? 200);
        $jurosBp = (int)($contrato['juros_mes_bp'] ?? 100);
        $multa = (int)round($saldo * $multaBp / 10000);
        $juros = (int)round($saldo * $jurosBp / 10000 * $diasAtraso / 30);
    }
    return ['valor_cents' => $valor, 'pago_cents' => $pago, 'saldo_cents' => $saldo,
        'dias_atraso' => $diasAtraso, 'multa_cents' => $multa, 'juros_cents' => $juros,
        'total_devido_cents' => $saldo + $multa + $juros,
        'vencida' => $diasAtraso > 0];
}

function franquiaStatusCobranca(array $cobranca, ?string $hoje = null): string
{
    $status = (string)$cobranca['status'];
    if (in_array($status, ['paga', 'cancelada', 'renegociada'], true)) return $status;
    $devido = franquiaCobrancaDevido($cobranca, null, $hoje);
    if ($devido['saldo_cents'] <= 0) return 'paga';
    if ($devido['vencida']) return 'vencida';
    return $devido['pago_cents'] > 0 ? 'parcial' : 'aberta';
}

/**
 * Gera as cobranças da competência p/ todas as unidades ativas com
 * contrato vigente e faturamento declarado: royalties e fundo sobre a
 * receita bruta (respeitando mínimo do contrato). Idempotente pela
 * dedupe_key — gerar de novo não duplica; valor já pago não é mexido.
 * Retorna [ok, mensagem, resumo].
 */
function franquiaGerarCobrancas(LocalDbAdapter $db, array $usuario, string $competencia, ?int $soUnidadeId = null): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'cobrancas.gerar')) {
        return [false, 'Sem permissão p/ gerar cobranças.', null];
    }
    $competencia = franquiaCompetencia($competencia);
    if (!$competencia) return [false, 'Competência inválida. Use AAAA-MM.', null];
    $redeId = (int)$usuario['rede_id'];
    $unidades = franquiaDbAll($db,
        "SELECT * FROM ext_franquia_unidades WHERE rede_id = ? AND status = 'ativa'
         ORDER BY nome", 'i', [$redeId]);
    $resumo = ['geradas' => 0, 'atualizadas' => 0, 'sem_faturamento' => [], 'sem_contrato' => [],
        'total_cents' => 0, 'detalhes' => []];
    foreach ($unidades as $u) {
        $unidadeId = (int)$u['id'];
        if ($soUnidadeId && $unidadeId !== $soUnidadeId) continue;
        $contrato = franquiaContratoVigente($db, $unidadeId, $competencia);
        if (!$contrato) { $resumo['sem_contrato'][] = (string)$u['nome']; continue; }
        $fat = franquiaDbOne($db,
            'SELECT * FROM ext_franquia_faturamentos WHERE unidade_id = ? AND competencia = ?',
            'is', [$unidadeId, $competencia]);
        if (!$fat) { $resumo['sem_faturamento'][] = (string)$u['nome']; continue; }
        $base = (int)$fat['receita_bruta_cents'];
        $diaVenc = max(1, min(28, (int)$contrato['dia_vencimento']));
        // Vence no mês seguinte ao da competência, no dia do contrato.
        $vencimento = date('Y-m-', strtotime($competencia . '-01 +1 month'))
            . str_pad((string)$diaVenc, 2, '0', STR_PAD_LEFT);
        foreach (['royalties' => ['royalties_bp', 'royalties_minimo_cents', 'Royalties'],
                  'fundo' => ['fundo_bp', 'fundo_minimo_cents', 'Fundo de propaganda']] as $tipo => [$campoBp, $campoMin, $rotulo]) {
            $bp = (int)$contrato[$campoBp];
            $minimo = (int)$contrato[$campoMin];
            if ($bp <= 0 && $minimo <= 0) continue;
            $valor = max($minimo, (int)round($base * $bp / 10000));
            $dedupe = 'frq:' . $redeId . ':' . $unidadeId . ':' . $tipo . ':' . $competencia;
            $descricao = $rotulo . ' ' . $competencia . ' • ' . (string)$u['nome']
                . ' • ' . franquiaPctTexto($bp) . ' sobre ' . formatBRL($base)
                . ($valor === $minimo && $minimo > (int)round($base * $bp / 10000) ? ' (mínimo do contrato)' : '');
            $existente = franquiaDbOne($db,
                'SELECT * FROM ext_franquia_cobrancas WHERE dedupe_key = ?', 's', [$dedupe]);
            if ($existente) {
                if ((int)$existente['pago_cents'] > 0
                    || in_array((string)$existente['status'], ['paga', 'cancelada', 'renegociada'], true)) {
                    continue; // já movimentada: não mexe
                }
                franquiaDbExec($db,
                    'UPDATE ext_franquia_cobrancas SET base_calculo_cents = ?, aliquota_bp = ?,
                     valor_cents = ?, vencimento = ?, descricao = ?, contrato_id = ?,
                     updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                    'iiissii', [$base, $bp, $valor, $vencimento, $descricao,
                        (int)$contrato['id'], (int)$existente['id']]);
                $resumo['atualizadas']++;
            } else {
                franquiaDbExec($db,
                    'INSERT INTO ext_franquia_cobrancas (rede_id, unidade_id, contrato_id, tipo,
                     competencia, base_calculo_cents, aliquota_bp, valor_cents, vencimento,
                     status, dedupe_key, descricao) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    'iiissiiissss', [$redeId, $unidadeId, (int)$contrato['id'], $tipo, $competencia,
                        $base, $bp, $valor, $vencimento, 'aberta', $dedupe, $descricao]);
                $resumo['geradas']++;
            }
            $resumo['total_cents'] += $valor;
            $resumo['detalhes'][] = ['unidade' => (string)$u['nome'], 'tipo' => $tipo,
                'valor_cents' => $valor, 'vencimento' => $vencimento];
        }
    }
    franquiaAuditar($db, $redeId, $usuario, 'cobrancas.geradas', 'competencia', 0,
        'Cobranças ' . $competencia . ': ' . $resumo['geradas'] . ' geradas, '
        . $resumo['atualizadas'] . ' atualizadas, total ' . formatBRL($resumo['total_cents']));
    $msg = 'Cobranças de ' . $competencia . ': ' . $resumo['geradas'] . ' geradas'
        . ($resumo['atualizadas'] ? ', ' . $resumo['atualizadas'] . ' atualizadas' : '')
        . ' (' . formatBRL($resumo['total_cents']) . ').';
    if ($resumo['sem_faturamento']) {
        $msg .= ' Sem faturamento declarado: ' . implode(', ', $resumo['sem_faturamento']) . '.';
    }
    if ($resumo['sem_contrato']) {
        $msg .= ' Sem contrato vigente: ' . implode(', ', $resumo['sem_contrato']) . '.';
    }
    return [true, $msg, $resumo];
}

/** Gera as parcelas da taxa inicial do contrato (idempotente). */
function franquiaGerarTaxaInicial(LocalDbAdapter $db, array $usuario, int $contratoId): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'cobrancas.gerar')) return [false, 'Sem permissão p/ gerar cobranças.'];
    $contrato = franquiaDbOne($db,
        'SELECT c.*, u.nome AS unidade_nome FROM ext_franquia_contratos c
         JOIN ext_franquia_unidades u ON u.id = c.unidade_id
         WHERE c.id = ? AND c.rede_id = ?', 'ii', [$contratoId, (int)$usuario['rede_id']]);
    if (!$contrato) return [false, 'Contrato não encontrado nesta rede.'];
    $total = (int)$contrato['taxa_inicial_cents'];
    if ($total <= 0) return [false, 'Contrato sem taxa inicial.'];
    $parcelas = max(1, (int)$contrato['taxa_parcelas']);
    $base = $contrato['inicio'] ?: date('Y-m-d');
    $geradas = 0;
    for ($n = 1; $n <= $parcelas; $n++) {
        $valor = $n < $parcelas ? intdiv($total, $parcelas) : $total - intdiv($total, $parcelas) * ($parcelas - 1);
        $vencimento = date('Y-m-d', strtotime($base . ' +' . ($n - 1) . ' month'));
        $dedupe = 'frq:taxa:' . $contratoId . ':' . $n;
        if (franquiaDbOne($db, 'SELECT id FROM ext_franquia_cobrancas WHERE dedupe_key = ?', 's', [$dedupe])) {
            continue;
        }
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_cobrancas (rede_id, unidade_id, contrato_id, tipo, competencia,
             valor_cents, vencimento, status, dedupe_key, descricao)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', 'iiississss',
            [(int)$usuario['rede_id'], (int)$contrato['unidade_id'], $contratoId, 'taxa_inicial',
             substr($vencimento, 0, 7), $valor, $vencimento, 'aberta', $dedupe,
             'Taxa inicial ' . $n . '/' . $parcelas . ' • ' . (string)$contrato['unidade_nome']]);
        $geradas++;
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'cobrancas.taxa_inicial',
        'contrato', $contratoId, 'Taxa inicial gerada em ' . $parcelas . ' parcela(s): ' . formatBRL($total));
    return [true, $geradas > 0
        ? 'Taxa inicial gerada: ' . $geradas . ' parcela(s), total ' . formatBRL($total) . '.'
        : 'Taxa inicial já estava gerada (nada duplicado).'];
}

/** Cobrança avulsa (multa, treinamento, material etc.). */
function franquiaCriarCobrancaAvulsa(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'cobrancas.gerar')) return [false, 'Sem permissão p/ gerar cobranças.', 0];
    $unidadeId = (int)($dados['unidade_id'] ?? 0);
    $valor = isset($dados['valor_cents']) ? (int)$dados['valor_cents'] : franquiaCentavos($dados['valor'] ?? null);
    $vencimento = franquiaDataValida($dados['vencimento'] ?? null);
    $tipo = franquiaOpcao($dados['tipo'] ?? null, ['royalties', 'fundo', 'taxa_inicial', 'multa', 'treinamento', 'material', 'outro'], 'outro');
    if (!$vencimento || $valor === null || $valor <= 0) {
        return [false, 'Informe valor e vencimento da cobrança.', 0];
    }
    $unidade = franquiaDbOne($db, 'SELECT * FROM ext_franquia_unidades WHERE id = ? AND rede_id = ?',
        'ii', [$unidadeId, (int)$usuario['rede_id']]);
    if (!$unidade) return [false, 'Unidade não encontrada nesta rede.', 0];
    $dedupe = 'frq:avulsa:' . bin2hex(random_bytes(8));
    franquiaDbExec($db,
        'INSERT INTO ext_franquia_cobrancas (rede_id, unidade_id, tipo, competencia, valor_cents,
         vencimento, status, dedupe_key, descricao) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'iississss', [(int)$usuario['rede_id'], $unidadeId, $tipo, substr($vencimento, 0, 7),
            $valor, $vencimento, 'aberta', $dedupe,
            franquiaTexto($dados['descricao'] ?? 'Cobrança avulsa', 500)
            . ' • ' . (string)$unidade['nome']]);
    $id = $db->lastInsertId();
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'cobranca.avulsa', 'cobranca', $id,
        'Cobrança avulsa ' . formatBRL($valor) . ' p/ ' . (string)$unidade['nome']);
    return [true, 'Cobrança criada: ' . formatBRL($valor) . '.', $id];
}

function franquiaListarCobrancas(LocalDbAdapter $db, array $usuario, array $filtros = []): array
{
    ensureFranquiaSchema($db);
    [$escopo, $types, $params] = franquiaEscopoUnidadeSql($db, $usuario, 'c.unidade_id');
    $filtro = '';
    if (franquiaCompetencia($filtros['competencia'] ?? '')) {
        $filtro .= ' AND c.competencia = ?';
        $types .= 's';
        $params[] = (string)$filtros['competencia'];
    }
    if (!empty($filtros['unidade_id'])) {
        $filtro .= ' AND c.unidade_id = ?';
        $types .= 'i';
        $params[] = (int)$filtros['unidade_id'];
    }
    $rows = franquiaDbAll($db,
        "SELECT c.*, u.nome AS unidade_nome, u.tipo AS unidade_tipo, u.matriz_id,
                m.nome AS matriz_nome, ct.multa_bp, ct.juros_mes_bp
         FROM ext_franquia_cobrancas c
         JOIN ext_franquia_unidades u ON u.id = c.unidade_id
         LEFT JOIN ext_franquia_unidades m ON m.id = u.matriz_id
         LEFT JOIN ext_franquia_contratos ct ON ct.id = c.contrato_id
         WHERE c.rede_id = ?$escopo$filtro
         ORDER BY c.vencimento DESC, c.id DESC LIMIT 500",
        'i' . $types, array_merge([(int)$usuario['rede_id']], $params));
    $statusFiltro = (string)($filtros['status'] ?? '');
    $saida = [];
    foreach ($rows as $r) {
        $devido = franquiaCobrancaDevido($r, $r);
        $r = array_merge($r, $devido);
        $r['status_efetivo'] = franquiaStatusCobranca($r);
        if ($statusFiltro !== '' && $r['status_efetivo'] !== $statusFiltro) continue;
        $saida[] = $r;
    }
    return $saida;
}

/** Baixa (total ou parcial) de uma cobrança. */
function franquiaBaixarCobranca(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'cobrancas.baixar')) return [false, 'Sem permissão p/ baixar cobranças.'];
    $cobrancaId = (int)($dados['cobranca_id'] ?? 0);
    $cobranca = franquiaDbOne($db,
        'SELECT c.*, ct.multa_bp, ct.juros_mes_bp, u.nome AS unidade_nome
         FROM ext_franquia_cobrancas c
         JOIN ext_franquia_unidades u ON u.id = c.unidade_id
         LEFT JOIN ext_franquia_contratos ct ON ct.id = c.contrato_id
         WHERE c.id = ? AND c.rede_id = ?', 'ii', [$cobrancaId, (int)$usuario['rede_id']]);
    if (!$cobranca) return [false, 'Cobrança não encontrada nesta rede.'];
    if (in_array((string)$cobranca['status'], ['paga', 'cancelada', 'renegociada'], true)) {
        return [false, 'Essa cobrança já está ' . (string)$cobranca['status'] . '.'];
    }
    $devido = franquiaCobrancaDevido($cobranca, $cobranca);
    $valor = isset($dados['valor_cents']) ? (int)$dados['valor_cents'] : franquiaCentavos($dados['valor'] ?? null);
    if ($valor === null || $valor <= 0) $valor = $devido['total_devido_cents'];
    if ($valor > $devido['total_devido_cents']) {
        return [false, 'Valor maior que o devido (' . formatBRL($devido['total_devido_cents']) . ').'];
    }
    $pagoEm = franquiaDataValida($dados['pago_em'] ?? null) ?: date('Y-m-d');
    franquiaDbExec($db,
        'INSERT INTO ext_franquia_pagamentos (rede_id, cobranca_id, valor_cents, pago_em, forma,
         comprovante, registrado_por, observacoes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        'iiisssis', [(int)$usuario['rede_id'], $cobrancaId, $valor, $pagoEm,
            franquiaTexto($dados['forma'] ?? 'Pix', 40), franquiaTexto($dados['comprovante'] ?? '', 190),
            (int)$usuario['id'], franquiaTexto($dados['observacoes'] ?? '', 500)]);
    $pagamentoId = $db->lastInsertId();
    // Multa/juros pagos viram acréscimo p/ o saldo fechar certo.
    $acrescimoNovo = (int)$cobranca['acrescimo_cents']
        + max(0, $valor - $devido['saldo_cents']);
    $pagoNovo = (int)$cobranca['pago_cents'] + $valor;
    $valorTotal = (int)$cobranca['valor_cents'] - (int)$cobranca['desconto_cents'] + $acrescimoNovo;
    $statusNovo = $pagoNovo >= $valorTotal ? 'paga' : 'parcial';
    franquiaDbExec($db,
        'UPDATE ext_franquia_cobrancas SET pago_cents = ?, acrescimo_cents = ?, status = ?,
         updated_at = CURRENT_TIMESTAMP WHERE id = ?',
        'iisi', [$pagoNovo, $acrescimoNovo, $statusNovo, $cobrancaId]);
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'cobranca.baixa', 'cobranca', $cobrancaId,
        'Baixa de ' . formatBRL($valor) . ' (' . franquiaTexto($dados['forma'] ?? 'Pix', 40)
        . ') — ' . (string)$cobranca['descricao'] . ' — ' . $statusNovo);
    return [true, 'Recebido ' . formatBRL($valor) . '. Cobrança ' . $statusNovo . '.', $pagamentoId];
}

/** Estorna um pagamento (volta o saldo da cobrança). */
function franquiaEstornarPagamento(LocalDbAdapter $db, array $usuario, int $pagamentoId): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'cobrancas.estornar')) return [false, 'Sem permissão p/ estornar.'];
    $pag = franquiaDbOne($db,
        'SELECT * FROM ext_franquia_pagamentos WHERE id = ? AND rede_id = ?',
        'ii', [$pagamentoId, (int)$usuario['rede_id']]);
    if (!$pag || (string)$pag['status'] !== 'confirmado') {
        return [false, 'Pagamento não encontrado ou já estornado.'];
    }
    franquiaDbExec($db, "UPDATE ext_franquia_pagamentos SET status = 'estornado' WHERE id = ?",
        'i', [$pagamentoId]);
    $cobranca = franquiaDbOne($db, 'SELECT * FROM ext_franquia_cobrancas WHERE id = ?',
        'i', [(int)$pag['cobranca_id']]);
    if ($cobranca) {
        $pagoNovo = max(0, (int)$cobranca['pago_cents'] - (int)$pag['valor_cents']);
        $valorTotal = (int)$cobranca['valor_cents'] - (int)$cobranca['desconto_cents']
            + (int)$cobranca['acrescimo_cents'];
        $statusNovo = $pagoNovo <= 0 ? 'aberta' : ($pagoNovo >= $valorTotal ? 'paga' : 'parcial');
        franquiaDbExec($db,
            'UPDATE ext_franquia_cobrancas SET pago_cents = ?, status = ?,
             updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'isi', [$pagoNovo, $statusNovo, (int)$pag['cobranca_id']]);
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'cobranca.estorno',
        'pagamento', $pagamentoId, 'Pagamento estornado: ' . formatBRL((int)$pag['valor_cents']));
    return [true, 'Pagamento estornado; saldo da cobrança voltou.'];
}

function franquiaCancelarCobranca(LocalDbAdapter $db, array $usuario, int $cobrancaId, string $motivo = ''): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'cobrancas.estornar')) return [false, 'Sem permissão p/ cancelar cobrança.'];
    $cobranca = franquiaDbOne($db,
        'SELECT * FROM ext_franquia_cobrancas WHERE id = ? AND rede_id = ?',
        'ii', [$cobrancaId, (int)$usuario['rede_id']]);
    if (!$cobranca) return [false, 'Cobrança não encontrada nesta rede.'];
    if ((int)$cobranca['pago_cents'] > 0) {
        return [false, 'Cobrança com pagamento: estorne a baixa antes de cancelar.'];
    }
    franquiaDbExec($db,
        "UPDATE ext_franquia_cobrancas SET status = 'cancelada', updated_at = CURRENT_TIMESTAMP WHERE id = ?",
        'i', [$cobrancaId]);
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'cobranca.cancelada',
        'cobranca', $cobrancaId, 'Cobrança cancelada: ' . (string)$cobranca['descricao']
        . ($motivo !== '' ? ' — ' . franquiaTexto($motivo, 300) : ''));
    return [true, 'Cobrança cancelada.'];
}

/** Renegocia: fecha a cobrança e abre parcelas novas pelo saldo devido. */
function franquiaRenegociarCobranca(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'cobrancas.gerar')) return [false, 'Sem permissão p/ renegociar.'];
    $cobrancaId = (int)($dados['cobranca_id'] ?? 0);
    $parcelas = max(1, min(24, (int)($dados['parcelas'] ?? 1)));
    $primeiro = franquiaDataValida($dados['primeiro_vencimento'] ?? null)
        ?: date('Y-m-d', strtotime('+7 days'));
    $cobranca = franquiaDbOne($db,
        'SELECT c.*, ct.multa_bp, ct.juros_mes_bp FROM ext_franquia_cobrancas c
         LEFT JOIN ext_franquia_contratos ct ON ct.id = c.contrato_id
         WHERE c.id = ? AND c.rede_id = ?', 'ii', [$cobrancaId, (int)$usuario['rede_id']]);
    if (!$cobranca || in_array((string)$cobranca['status'], ['paga', 'cancelada', 'renegociada'], true)) {
        return [false, 'Cobrança não encontrada ou já encerrada.'];
    }
    $devido = franquiaCobrancaDevido($cobranca, $cobranca);
    $total = $devido['total_devido_cents'];
    if ($total <= 0) return [false, 'Sem saldo p/ renegociar.'];
    franquiaDbExec($db,
        "UPDATE ext_franquia_cobrancas SET status = 'renegociada', updated_at = CURRENT_TIMESTAMP WHERE id = ?",
        'i', [$cobrancaId]);
    for ($n = 1; $n <= $parcelas; $n++) {
        $valor = $n < $parcelas ? intdiv($total, $parcelas)
            : $total - intdiv($total, $parcelas) * ($parcelas - 1);
        $vencimento = date('Y-m-d', strtotime($primeiro . ' +' . ($n - 1) . ' month'));
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_cobrancas (rede_id, unidade_id, contrato_id, tipo, competencia,
             valor_cents, vencimento, status, dedupe_key, descricao)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', 'iiississss',
            [(int)$usuario['rede_id'], (int)$cobranca['unidade_id'],
             $cobranca['contrato_id'] !== null ? (int)$cobranca['contrato_id'] : null,
             (string)$cobranca['tipo'], substr($vencimento, 0, 7), $valor, $vencimento,
             'aberta', 'frq:reneg:' . $cobrancaId . ':' . $n . ':' . bin2hex(random_bytes(4)),
             'Renegociação ' . $n . '/' . $parcelas . ' de: ' . (string)$cobranca['descricao']]);
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'cobranca.renegociada',
        'cobranca', $cobrancaId,
        'Renegociada em ' . $parcelas . 'x: ' . formatBRL($total));
    return [true, 'Renegociada em ' . $parcelas . ' parcela(s) de '
        . formatBRL(intdiv($total, $parcelas)) . ' (total ' . formatBRL($total) . ').'];
}

function franquiaListarPagamentos(LocalDbAdapter $db, array $usuario, int $limite = 100): array
{
    ensureFranquiaSchema($db);
    [$escopo, $types, $params] = franquiaEscopoUnidadeSql($db, $usuario, 'c.unidade_id');
    return franquiaDbAll($db,
        "SELECT p.*, c.descricao AS cobranca_descricao, c.tipo AS cobranca_tipo,
                u.nome AS unidade_nome
         FROM ext_franquia_pagamentos p
         JOIN ext_franquia_cobrancas c ON c.id = p.cobranca_id
         JOIN ext_franquia_unidades u ON u.id = c.unidade_id
         WHERE p.rede_id = ?$escopo ORDER BY p.id DESC LIMIT " . max(1, min(500, $limite)),
        'i' . $types, array_merge([(int)$usuario['rede_id']], $params));
}

// ---------------------------------------------------------------------------
// Dashboard da rede, ranking, metas, expansão e relatórios
// ---------------------------------------------------------------------------

/** Últimas N competências (AAAA-MM) até a referência, em ordem crescente. */
function franquiaCompetenciasRecentes(int $meses = 12, ?string $referencia = null): array
{
    $ref = franquiaCompetencia($referencia ?? '') ?: date('Y-m');
    $saida = [];
    for ($i = $meses - 1; $i >= 0; $i--) {
        $saida[] = date('Y-m', strtotime($ref . '-01 -' . $i . ' month'));
    }
    return $saida;
}

/**
 * Painel da rede: cards, séries p/ gráficos interativos (faturamento
 * por mês e por loja/matriz, royalties x fundo, inadimplência,
 * ranking, metas x realizado, funil de expansão, contratos a vencer,
 * notas de auditoria). Tudo escopado pela rede/unidades do usuário.
 */
function franquiaDashboard(LocalDbAdapter $db, array $usuario, string $competencia = ''): array
{
    ensureFranquiaSchema($db);
    $redeId = (int)$usuario['rede_id'];
    $competencia = franquiaCompetencia($competencia) ?: date('Y-m');
    $anterior = date('Y-m', strtotime($competencia . '-01 -1 month'));
    [$escopoU, $typesU, $paramsU] = franquiaEscopoUnidadeSql($db, $usuario, 'u.id');
    [$escopoF, $typesF, $paramsF] = franquiaEscopoUnidadeSql($db, $usuario, 'f.unidade_id');
    [$escopoC, $typesC, $paramsC] = franquiaEscopoUnidadeSql($db, $usuario, 'c.unidade_id');

    $unidades = franquiaDbAll($db,
        "SELECT u.* FROM ext_franquia_unidades u WHERE u.rede_id = ?$escopoU ORDER BY u.nome",
        'i' . $typesU, array_merge([$redeId], $paramsU));
    $porStatus = [];
    $matrizes = 0;
    $filiais = 0;
    foreach ($unidades as $u) {
        $porStatus[(string)$u['status']] = ($porStatus[(string)$u['status']] ?? 0) + 1;
        if ((string)$u['tipo'] === 'matriz') $matrizes++; else $filiais++;
    }

    $fatMes = franquiaDbOne($db,
        "SELECT COALESCE(SUM(f.receita_bruta_cents),0) AS total, COUNT(*) AS lojas,
                COALESCE(SUM(f.vendas_qtd),0) AS vendas, COALESCE(SUM(f.os_qtd),0) AS os
         FROM ext_franquia_faturamentos f WHERE f.rede_id = ? AND f.competencia = ?$escopoF",
        'is' . $typesF, array_merge([$redeId, $competencia], $paramsF)) ?: [];
    $fatAnterior = franquiaDbOne($db,
        "SELECT COALESCE(SUM(f.receita_bruta_cents),0) AS total
         FROM ext_franquia_faturamentos f WHERE f.rede_id = ? AND f.competencia = ?$escopoF",
        'is' . $typesF, array_merge([$redeId, $anterior], $paramsF)) ?: [];
    $totalMes = (int)($fatMes['total'] ?? 0);
    $totalAnterior = (int)($fatAnterior['total'] ?? 0);
    $variacao = $totalAnterior > 0
        ? round(($totalMes - $totalAnterior) / $totalAnterior * 100, 1) : null;

    // Série de 12 meses: faturamento x royalties x fundo (competência).
    $meses = franquiaCompetenciasRecentes(12, $competencia);
    $serieFat = franquiaDbAll($db,
        "SELECT f.competencia, SUM(f.receita_bruta_cents) AS total
         FROM ext_franquia_faturamentos f
         WHERE f.rede_id = ? AND f.competencia >= ?$escopoF GROUP BY f.competencia",
        'is' . $typesF, array_merge([$redeId, $meses[0]], $paramsF));
    $serieCob = franquiaDbAll($db,
        "SELECT c.competencia, c.tipo, SUM(c.valor_cents - c.desconto_cents) AS total,
                SUM(c.pago_cents) AS pago
         FROM ext_franquia_cobrancas c
         WHERE c.rede_id = ? AND c.competencia >= ? AND c.status <> 'cancelada' AND c.dedupe_key NOT LIKE 'frq:reneg:%'$escopoC
         GROUP BY c.competencia, c.tipo",
        'is' . $typesC, array_merge([$redeId, $meses[0]], $paramsC));
    $mapaFat = [];
    foreach ($serieFat as $r) $mapaFat[(string)$r['competencia']] = (int)$r['total'];
    $mapaRoy = $mapaFundo = $mapaRecebido = [];
    foreach ($serieCob as $r) {
        if ((string)$r['tipo'] === 'royalties') $mapaRoy[(string)$r['competencia']] = (int)$r['total'];
        if ((string)$r['tipo'] === 'fundo') $mapaFundo[(string)$r['competencia']] = (int)$r['total'];
        $mapaRecebido[(string)$r['competencia']] = ($mapaRecebido[(string)$r['competencia']] ?? 0) + (int)$r['pago'];
    }
    $serie = [];
    foreach ($meses as $m) {
        $serie[] = ['competencia' => $m, 'faturamento_cents' => $mapaFat[$m] ?? 0,
            'royalties_cents' => $mapaRoy[$m] ?? 0, 'fundo_cents' => $mapaFundo[$m] ?? 0,
            'recebido_cents' => $mapaRecebido[$m] ?? 0];
    }

    // Ranking de lojas no mês + meta x realizado + agrupado por matriz.
    $ranking = franquiaDbAll($db,
        "SELECT u.id, u.nome, u.tipo, u.matriz_id, u.cidade, u.uf, u.status,
                m.nome AS matriz_nome, f.receita_bruta_cents, f.vendas_qtd, f.os_qtd,
                COALESCE(mt.meta_cents, u.meta_mensal_cents, 0) AS meta_cents
         FROM ext_franquia_unidades u
         LEFT JOIN ext_franquia_unidades m ON m.id = u.matriz_id
         LEFT JOIN ext_franquia_faturamentos f
           ON f.unidade_id = u.id AND f.competencia = ?
         LEFT JOIN ext_franquia_metas mt
           ON mt.unidade_id = u.id AND mt.competencia = ?
         WHERE u.rede_id = ?$escopoU
         ORDER BY COALESCE(f.receita_bruta_cents, 0) DESC, u.nome",
        'ssi' . $typesU, array_merge([$competencia, $competencia, $redeId], $paramsU));
    $porMatriz = [];
    foreach ($ranking as &$r) {
        $r['receita_bruta_cents'] = (int)($r['receita_bruta_cents'] ?? 0);
        $r['meta_cents'] = (int)$r['meta_cents'];
        $r['meta_pct'] = $r['meta_cents'] > 0
            ? round($r['receita_bruta_cents'] / $r['meta_cents'] * 100, 1) : null;
        $r['ticket_medio_cents'] = ((int)$r['vendas_qtd'] + (int)$r['os_qtd']) > 0
            ? (int)round($r['receita_bruta_cents'] / ((int)$r['vendas_qtd'] + (int)$r['os_qtd'])) : null;
        $grupo = (int)($r['matriz_id'] ?? 0) > 0 ? (string)$r['matriz_nome'] : (string)$r['nome'];
        $porMatriz[$grupo] = ($porMatriz[$grupo] ?? 0) + $r['receita_bruta_cents'];
    }
    unset($r);
    arsort($porMatriz);
    $graficoMatrizes = [];
    foreach ($porMatriz as $nome => $total) {
        $graficoMatrizes[] = ['label' => $nome, 'valor_cents' => $total];
    }

    // Cobranças: a receber, vencido (inadimplência), recebido no mês.
    $cobrancas = franquiaListarCobrancas($db, $usuario);
    $aReceber = $vencido = $recebidoMes = 0;
    $inadimplentes = [];
    foreach ($cobrancas as $c) {
        if (in_array((string)$c['status_efetivo'], ['aberta', 'parcial', 'vencida'], true)) {
            $aReceber += (int)$c['total_devido_cents'];
        }
        if ((string)$c['status_efetivo'] === 'vencida') {
            $vencido += (int)$c['total_devido_cents'];
            $nome = (string)$c['unidade_nome'];
            $inadimplentes[$nome] = ($inadimplentes[$nome] ?? 0) + (int)$c['total_devido_cents'];
        }
    }
    arsort($inadimplentes);
    $pagamentos = franquiaListarPagamentos($db, $usuario, 500);
    foreach ($pagamentos as $p) {
        if ((string)$p['status'] === 'confirmado'
            && substr((string)$p['pago_em'], 0, 7) === $competencia) {
            $recebidoMes += (int)$p['valor_cents'];
        }
    }
    $royaltiesMes = $mapaRoy[$competencia] ?? 0;
    $fundoMes = $mapaFundo[$competencia] ?? 0;

    // Expansão (funil), contratos a vencer, auditoria e treinamento.
    $funil = [];
    foreach (franquiaEtapasExpansao() as $etapa => $label) $funil[$etapa] = 0;
    foreach (franquiaDbAll($db,
        'SELECT etapa, COUNT(*) AS c FROM ext_franquia_candidatos WHERE rede_id = ? GROUP BY etapa',
        'i', [$redeId]) as $r) {
        $funil[(string)$r['etapa']] = (int)$r['c'];
    }
    $contratos = franquiaListarContratos($db, $usuario);
    $aVencer = array_values(array_filter($contratos,
        fn(array $c): bool => in_array((string)$c['alerta'], ['vencido', 'renovar'], true)
            && in_array((string)$c['status'], ['vigente', 'renovacao'], true)));
    $notas = franquiaDbAll($db,
        "SELECT u.nome AS unidade_nome, v.nota, v.data_visita
         FROM ext_franquia_visitas v JOIN ext_franquia_unidades u ON u.id = v.unidade_id
         WHERE v.rede_id = ? AND v.status = 'realizada'
         ORDER BY v.data_visita DESC LIMIT 30", 'i', [$redeId]);
    $notaMedia = $notas
        ? round(array_sum(array_map(fn(array $n): int => (int)$n['nota'], $notas)) / count($notas), 1)
        : null;
    $treinPendentes = franquiaDbOne($db,
        "SELECT COUNT(*) AS c FROM ext_franquia_treinamento_conclusoes
         WHERE rede_id = ? AND status IN ('inscrito', 'em_andamento')", 'i', [$redeId]);

    return [
        'competencia' => $competencia,
        'cards' => [
            'unidades_total' => count($unidades),
            'matrizes' => $matrizes, 'filiais' => $filiais,
            'unidades_por_status' => $porStatus,
            'faturamento_cents' => $totalMes,
            'faturamento_anterior_cents' => $totalAnterior,
            'faturamento_variacao_pct' => $variacao,
            'lojas_declararam' => (int)($fatMes['lojas'] ?? 0),
            'royalties_cents' => $royaltiesMes,
            'fundo_cents' => $fundoMes,
            'a_receber_cents' => $aReceber,
            'vencido_cents' => $vencido,
            'inadimplencia_pct' => $aReceber > 0 ? round($vencido / $aReceber * 100, 1) : 0,
            'recebido_mes_cents' => $recebidoMes,
            'nota_media_auditoria' => $notaMedia,
            'treinamentos_pendentes' => (int)($treinPendentes['c'] ?? 0),
            'contratos_a_vencer' => count($aVencer),
        ],
        'serie_12_meses' => $serie,
        'ranking' => $ranking,
        'grafico_matrizes' => $graficoMatrizes,
        'inadimplentes' => array_map(
            fn(string $nome, int $valor): array => ['unidade' => $nome, 'valor_cents' => $valor],
            array_keys($inadimplentes), array_values($inadimplentes)),
        'funil_expansao' => $funil,
        'contratos_a_vencer' => $aVencer,
        'ultimas_notas' => $notas,
    ];
}

/** Relatórios da franquia (linhas prontas p/ tela e exportação). */
function franquiaRelatorios(LocalDbAdapter $db, array $usuario, string $competencia = ''): array
{
    ensureFranquiaSchema($db);
    $competencia = franquiaCompetencia($competencia) ?: date('Y-m');
    $dash = franquiaDashboard($db, $usuario, $competencia);
    $cobrancas = franquiaListarCobrancas($db, $usuario, ['competencia' => $competencia]);
    $porTipo = [];
    foreach ($cobrancas as $c) {
        $tipo = (string)$c['tipo'];
        $porTipo[$tipo] ??= ['tipo' => $tipo, 'qtd' => 0, 'valor_cents' => 0,
            'pago_cents' => 0, 'saldo_cents' => 0];
        $porTipo[$tipo]['qtd']++;
        $porTipo[$tipo]['valor_cents'] += (int)$c['valor_cents'];
        $porTipo[$tipo]['pago_cents'] += (int)$c['pago_cents'];
        $porTipo[$tipo]['saldo_cents'] += (int)$c['total_devido_cents'];
    }
    return [
        'competencia' => $competencia,
        'resumo' => $dash['cards'],
        'serie_12_meses' => $dash['serie_12_meses'],
        'ranking' => $dash['ranking'],
        'cobrancas_por_tipo' => array_values($porTipo),
        'inadimplentes' => $dash['inadimplentes'],
        'contratos_a_vencer' => $dash['contratos_a_vencer'],
        'funil_expansao' => $dash['funil_expansao'],
    ];
}

/** Exportação CSV/XLS (HTML de planilha) de um relatório. */
function franquiaExportar(LocalDbAdapter $db, array $usuario, string $tipo, string $competencia = ''): array
{
    if (!franquiaPode($usuario, 'relatorios.exportar')) {
        return [403, 'text/plain; charset=utf-8', 'Sem permissão p/ exportar.'];
    }
    $competencia = franquiaCompetencia($competencia) ?: date('Y-m');
    $linhas = [];
    $cabecalho = [];
    if ($tipo === 'cobrancas') {
        $cabecalho = ['Unidade', 'Matriz', 'Tipo', 'Competência', 'Descrição', 'Valor',
            'Pago', 'Saldo devido', 'Vencimento', 'Status'];
        foreach (franquiaListarCobrancas($db, $usuario, ['competencia' => $competencia]) as $c) {
            $linhas[] = [$c['unidade_nome'], $c['matriz_nome'] ?? '', $c['tipo'], $c['competencia'],
                $c['descricao'], number_format(((int)$c['valor_cents']) / 100, 2, ',', '.'),
                number_format(((int)$c['pago_cents']) / 100, 2, ',', '.'),
                number_format(((int)$c['total_devido_cents']) / 100, 2, ',', '.'),
                $c['vencimento'], $c['status_efetivo']];
        }
    } elseif ($tipo === 'faturamento') {
        $cabecalho = ['Unidade', 'Matriz', 'Competência', 'Receita bruta', 'Receita líquida',
            'Vendas', 'OS', 'Origem', 'Status'];
        foreach (franquiaListarFaturamentos($db, $usuario, $competencia) as $f) {
            $linhas[] = [$f['unidade_nome'], $f['matriz_nome'] ?? '', $f['competencia'],
                number_format(((int)$f['receita_bruta_cents']) / 100, 2, ',', '.'),
                number_format(((int)$f['receita_liquida_cents']) / 100, 2, ',', '.'),
                $f['vendas_qtd'], $f['os_qtd'], $f['origem'], $f['status']];
        }
    } else {
        $cabecalho = ['Posição', 'Unidade', 'Matriz', 'Cidade/UF', 'Faturamento', 'Meta', 'Meta %'];
        $pos = 0;
        foreach (franquiaDashboard($db, $usuario, $competencia)['ranking'] as $r) {
            $linhas[] = [++$pos, $r['nome'], $r['matriz_nome'] ?? '',
                trim((string)$r['cidade'] . '/' . (string)$r['uf'], '/'),
                number_format(((int)$r['receita_bruta_cents']) / 100, 2, ',', '.'),
                number_format(((int)$r['meta_cents']) / 100, 2, ',', '.'),
                $r['meta_pct'] === null ? '' : number_format((float)$r['meta_pct'], 1, ',', '.')];
        }
        $tipo = 'ranking';
    }
    $csv = "\xEF\xBB\xBF" . implode(';', $cabecalho) . "\n";
    foreach ($linhas as $linha) {
        $csv .= implode(';', array_map(
            fn($v): string => '"' . str_replace('"', '""', (string)$v) . '"', $linha)) . "\n";
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'relatorio.exportado',
        'relatorio', 0, 'Exportado ' . $tipo . ' de ' . $competencia . ' (' . count($linhas) . ' linhas)');
    return [200, 'text/csv; charset=utf-8', $csv,
        'franquia-' . $tipo . '-' . $competencia . '.csv'];
}

// ---------------------------------------------------------------------------
// Padrões/auditoria de loja, treinamento, comunicados e expansão
// ---------------------------------------------------------------------------

function franquiaListarChecklist(LocalDbAdapter $db, array $usuario): array
{
    ensureFranquiaSchema($db);
    return franquiaDbAll($db,
        'SELECT * FROM ext_franquia_checklist_itens WHERE rede_id = ? AND ativo = 1
         ORDER BY ordem, categoria, item', 'i', [(int)$usuario['rede_id']]);
}

function franquiaSalvarChecklistItem(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'auditoria.editar')) return [false, 'Sem permissão p/ editar o checklist.', 0];
    $id = (int)($dados['id'] ?? 0);
    $item = franquiaTexto($dados['item'] ?? '', 255);
    if ($item === '') return [false, 'Descreva o item do checklist.', 0];
    $vals = [franquiaTexto($dados['categoria'] ?? 'Geral', 80) ?: 'Geral', $item,
        max(1, min(10, (int)($dados['peso'] ?? 1))), !empty($dados['obrigatorio']) ? 1 : 0,
        (int)($dados['ordem'] ?? 0), !isset($dados['ativo']) || !empty($dados['ativo']) ? 1 : 0];
    if ($id > 0) {
        franquiaDbExec($db,
            'UPDATE ext_franquia_checklist_itens SET categoria = ?, item = ?, peso = ?,
             obrigatorio = ?, ordem = ?, ativo = ? WHERE id = ? AND rede_id = ?',
            'ssiiiiii', array_merge($vals, [$id, (int)$usuario['rede_id']]));
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_checklist_itens (rede_id, categoria, item, peso, obrigatorio, ordem, ativo)
             VALUES (?, ?, ?, ?, ?, ?, ?)', 'issiiii', array_merge([(int)$usuario['rede_id']], $vals));
        $id = $db->lastInsertId();
    }
    return [true, 'Item do checklist salvo.', $id];
}

function franquiaListarVisitas(LocalDbAdapter $db, array $usuario): array
{
    ensureFranquiaSchema($db);
    [$escopo, $types, $params] = franquiaEscopoUnidadeSql($db, $usuario, 'v.unidade_id');
    $rows = franquiaDbAll($db,
        "SELECT v.*, u.nome AS unidade_nome, a.nome AS auditor_nome
         FROM ext_franquia_visitas v
         JOIN ext_franquia_unidades u ON u.id = v.unidade_id
         LEFT JOIN ext_franquia_usuarios a ON a.id = v.auditor_id
         WHERE v.rede_id = ?$escopo ORDER BY v.data_visita DESC, v.id DESC LIMIT 200",
        'i' . $types, array_merge([(int)$usuario['rede_id']], $params));
    foreach ($rows as &$r) {
        $r['itens'] = franquiaDbAll($db,
            'SELECT * FROM ext_franquia_visita_itens WHERE visita_id = ? ORDER BY categoria, item',
            'i', [(int)$r['id']]);
    }
    unset($r);
    return $rows;
}

/**
 * Registra visita/auditoria com checklist: nota 0–100 ponderada pelos
 * pesos (não se aplica sai da conta), plano de ação e prazo.
 * dados.itens: [{checklist_item_id, resultado: conforme|nao_conforme|na, observacoes}]
 */
function franquiaRegistrarVisita(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'auditoria.editar')) return [false, 'Sem permissão p/ registrar visita.', 0];
    $redeId = (int)$usuario['rede_id'];
    $unidadeId = (int)($dados['unidade_id'] ?? 0);
    $unidade = franquiaDbOne($db, 'SELECT * FROM ext_franquia_unidades WHERE id = ? AND rede_id = ?',
        'ii', [$unidadeId, $redeId]);
    if (!$unidade || !franquiaPodeVerUnidade($db, $usuario, $unidadeId)) {
        return [false, 'Unidade não encontrada ou fora do seu acesso.', 0];
    }
    $tipo = franquiaOpcao($dados['tipo'] ?? null, ['auditoria', 'visita', 'cliente_misterioso', 'implantacao'], 'auditoria');
    $status = franquiaOpcao($dados['status'] ?? null, ['agendada', 'realizada', 'cancelada'], 'realizada');
    $dataVisita = franquiaDataValida($dados['data_visita'] ?? null) ?: date('Y-m-d');
    $modelo = [];
    foreach (franquiaListarChecklist($db, $usuario) as $item) $modelo[(int)$item['id']] = $item;
    $itens = [];
    $pontos = 0;
    $pesoTotal = 0;
    foreach ((array)($dados['itens'] ?? []) as $entrada) {
        if (!is_array($entrada)) continue;
        $modeloId = (int)($entrada['checklist_item_id'] ?? 0);
        $base = $modelo[$modeloId] ?? null;
        $resultado = in_array((string)($entrada['resultado'] ?? 'conforme'),
            ['conforme', 'nao_conforme', 'na'], true) ? (string)$entrada['resultado'] : 'conforme';
        $peso = $base ? (int)$base['peso'] : max(1, (int)($entrada['peso'] ?? 1));
        $itens[] = [$modeloId > 0 ? $modeloId : null,
            franquiaTexto($base['categoria'] ?? ($entrada['categoria'] ?? 'Geral'), 80),
            franquiaTexto($base['item'] ?? ($entrada['item'] ?? ''), 255),
            $peso, $resultado, franquiaTexto($entrada['observacoes'] ?? '', 500),
            franquiaTexto($entrada['foto_ref'] ?? '', 255)];
        if ($resultado !== 'na') {
            $pesoTotal += $peso;
            if ($resultado === 'conforme') $pontos += $peso;
        }
    }
    $nota = $pesoTotal > 0 ? (int)round($pontos / $pesoTotal * 100) : 0;
    $id = (int)($dados['id'] ?? 0);
    $vals = [$unidadeId, (int)$usuario['id'], $tipo, $dataVisita, $status, $nota,
        franquiaTexto($dados['resumo'] ?? '', 1000), franquiaTexto($dados['plano_acao'] ?? '', 2000),
        franquiaDataValida($dados['plano_prazo'] ?? null)];
    if ($id > 0) {
        if (!franquiaDbOne($db, 'SELECT id FROM ext_franquia_visitas WHERE id = ? AND rede_id = ?',
            'ii', [$id, $redeId])) {
            return [false, 'Visita não encontrada nesta rede.', 0];
        }
        franquiaDbExec($db,
            'UPDATE ext_franquia_visitas SET unidade_id = ?, auditor_id = ?, tipo = ?,
             data_visita = ?, status = ?, nota = ?, resumo = ?, plano_acao = ?, plano_prazo = ?,
             updated_at = CURRENT_TIMESTAMP WHERE id = ? AND rede_id = ?',
            'iisssisssii', array_merge($vals, [$id, $redeId]));
        franquiaDbExec($db, 'DELETE FROM ext_franquia_visita_itens WHERE visita_id = ?', 'i', [$id]);
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_visitas (rede_id, unidade_id, auditor_id, tipo, data_visita,
             status, nota, resumo, plano_acao, plano_prazo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'iiisssisss', array_merge([$redeId], $vals));
        $id = $db->lastInsertId();
    }
    foreach ($itens as $item) {
        if ($item[2] === '') continue;
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_visita_itens (visita_id, checklist_item_id, categoria, item,
             peso, resultado, observacoes, foto_ref) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            'iississs', array_merge([$id], $item));
    }
    franquiaAuditar($db, $redeId, $usuario, 'visita.registrada', 'unidade', $unidadeId,
        ucfirst($tipo) . ' em ' . (string)$unidade['nome'] . ': nota ' . $nota . ' (' . $status . ')');
    return [true, 'Visita registrada. Nota da loja: ' . $nota . '/100.', $id];
}

function franquiaListarTreinamentos(LocalDbAdapter $db, array $usuario): array
{
    ensureFranquiaSchema($db);
    $rows = franquiaDbAll($db,
        'SELECT t.*,
                (SELECT COUNT(*) FROM ext_franquia_treinamento_conclusoes c
                  WHERE c.treinamento_id = t.id AND c.status = ?) AS concluidos,
                (SELECT COUNT(*) FROM ext_franquia_treinamento_conclusoes c
                  WHERE c.treinamento_id = t.id AND c.status IN (?, ?)) AS pendentes
         FROM ext_franquia_treinamentos t WHERE t.rede_id = ? AND t.ativo = 1
         ORDER BY t.obrigatorio DESC, t.prazo IS NULL, t.prazo, t.titulo',
        'sssi', ['concluido', 'inscrito', 'em_andamento', (int)$usuario['rede_id']]);
    foreach ($rows as &$r) {
        $r['conclusoes'] = franquiaDbAll($db,
            'SELECT c.*, u.nome AS unidade_nome, us.nome AS usuario_nome
             FROM ext_franquia_treinamento_conclusoes c
             LEFT JOIN ext_franquia_unidades u ON u.id = c.unidade_id
             LEFT JOIN ext_franquia_usuarios us ON us.id = c.usuario_id
             WHERE c.treinamento_id = ? ORDER BY c.status, c.nome', 'i', [(int)$r['id']]);
    }
    unset($r);
    return $rows;
}

function franquiaSalvarTreinamento(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'treinamento.editar')) return [false, 'Sem permissão p/ editar treinamentos.', 0];
    $id = (int)($dados['id'] ?? 0);
    $titulo = franquiaTexto($dados['titulo'] ?? '', 190);
    if ($titulo === '') return [false, 'Informe o título do treinamento.', 0];
    $publico = franquiaOpcao($dados['publico'] ?? null, ['todos', 'franqueados', 'gerentes', 'equipe', 'matrizes'], 'todos');
    $vals = [$titulo, franquiaTexto($dados['descricao'] ?? '', 2000), $publico,
        max(0, (int)($dados['carga_horas'] ?? 0)), !empty($dados['obrigatorio']) ? 1 : 0,
        franquiaDataValida($dados['prazo'] ?? null),
        franquiaTexto($dados['material_url'] ?? '', 255),
        !isset($dados['ativo']) || !empty($dados['ativo']) ? 1 : 0];
    if ($id > 0) {
        franquiaDbExec($db,
            'UPDATE ext_franquia_treinamentos SET titulo = ?, descricao = ?, publico = ?,
             carga_horas = ?, obrigatorio = ?, prazo = ?, material_url = ?, ativo = ?,
             updated_at = CURRENT_TIMESTAMP WHERE id = ? AND rede_id = ?',
            'sssiiissii', array_merge($vals, [$id, (int)$usuario['rede_id']]));
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_treinamentos (rede_id, titulo, descricao, publico, carga_horas,
             obrigatorio, prazo, material_url, ativo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'isssiiisi', array_merge([(int)$usuario['rede_id']], $vals));
        $id = $db->lastInsertId();
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'treinamento.salvo',
        'treinamento', $id, 'Treinamento salvo: ' . $titulo);
    return [true, 'Treinamento salvo.', $id];
}

/** Inscreve/conclui treinamento p/ pessoa ou unidade. */
function franquiaRegistrarConclusao(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    $treinamentoId = (int)($dados['treinamento_id'] ?? 0);
    $treinamento = franquiaDbOne($db,
        'SELECT * FROM ext_franquia_treinamentos WHERE id = ? AND rede_id = ?',
        'ii', [$treinamentoId, (int)$usuario['rede_id']]);
    if (!$treinamento) return [false, 'Treinamento não encontrado nesta rede.', 0];
    $status = franquiaOpcao($dados['status'] ?? null, ['inscrito', 'em_andamento', 'concluido', 'reprovado'], 'concluido');
    $proprio = (int)($dados['usuario_id'] ?? 0) === (int)$usuario['id'];
    if (!$proprio && !franquiaPode($usuario, 'treinamento.editar')) {
        return [false, 'Sem permissão p/ registrar conclusão de outra pessoa.', 0];
    }
    $nome = franquiaTexto($dados['nome'] ?? $usuario['nome'] ?? '', 160);
    $unidadeId = (int)($dados['unidade_id'] ?? 0) ?: (int)($usuario['unidade_id'] ?? 0);
    $id = (int)($dados['id'] ?? 0);
    $concluidoAt = $status === 'concluido' ? date('Y-m-d H:i:s') : null;
    if ($id > 0) {
        franquiaDbExec($db,
            'UPDATE ext_franquia_treinamento_conclusoes SET nome = ?, status = ?, nota = ?,
             concluido_at = ? WHERE id = ? AND rede_id = ?',
            'ssisii', [$nome, $status, max(0, min(100, (int)($dados['nota'] ?? 0))),
                $concluidoAt, $id, (int)$usuario['rede_id']]);
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_treinamento_conclusoes (rede_id, treinamento_id, usuario_id,
             unidade_id, nome, status, nota, concluido_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            'iiiissis', [(int)$usuario['rede_id'], $treinamentoId,
                (int)($dados['usuario_id'] ?? 0) > 0 ? (int)$dados['usuario_id'] : (int)$usuario['id'],
                $unidadeId > 0 ? $unidadeId : null, $nome, $status,
                max(0, min(100, (int)($dados['nota'] ?? 0))), $concluidoAt]);
        $id = $db->lastInsertId();
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'treinamento.' . $status,
        'treinamento', $treinamentoId,
        $nome . ' — ' . (string)$treinamento['titulo'] . ': ' . $status);
    return [true, 'Registro salvo (' . $status . ').', $id];
}

function franquiaListarComunicados(LocalDbAdapter $db, array $usuario): array
{
    ensureFranquiaSchema($db);
    $papel = (string)($usuario['papel'] ?? '');
    $publicos = ['todos'];
    if ($papel === 'franqueado') $publicos[] = 'franqueados';
    if (in_array($papel, ['admin', 'gestor', 'financeiro', 'consultor'], true)) {
        $publicos = array_merge($publicos, ['franqueados', 'matrizes', 'equipe']);
    }
    $ids = franquiaUnidadesPermitidas($db, $usuario);
    $rows = franquiaDbAll($db,
        'SELECT c.*, a.nome AS autor_nome, u.nome AS unidade_nome,
                (SELECT COUNT(*) FROM ext_franquia_comunicado_leituras l
                  WHERE l.comunicado_id = c.id AND l.usuario_id = ?) AS lido
         FROM ext_franquia_comunicados c
         LEFT JOIN ext_franquia_usuarios a ON a.id = c.autor_id
         LEFT JOIN ext_franquia_unidades u ON u.id = c.unidade_id
         WHERE c.rede_id = ? AND (c.expira_em IS NULL OR c.expira_em >= ?)
         ORDER BY c.fixado DESC, c.publicado_at DESC, c.id DESC LIMIT 100',
        'iis', [(int)$usuario['id'], (int)$usuario['rede_id'], date('Y-m-d')]);
    return array_values(array_filter($rows, function (array $c) use ($publicos, $ids): bool {
        if (!in_array((string)$c['publico'], $publicos, true)
            && (string)$c['publico'] !== 'unidade') {
            return false;
        }
        if ((int)($c['unidade_id'] ?? 0) > 0 && $ids !== null
            && !in_array((int)$c['unidade_id'], $ids, true)) {
            return false;
        }
        return true;
    }));
}

function franquiaSalvarComunicado(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'comunicados.editar')) return [false, 'Sem permissão p/ publicar comunicados.', 0];
    $id = (int)($dados['id'] ?? 0);
    $titulo = franquiaTexto($dados['titulo'] ?? '', 190);
    if ($titulo === '') return [false, 'Informe o título do comunicado.', 0];
    $publico = franquiaOpcao($dados['publico'] ?? null, ['todos', 'franqueados', 'matrizes', 'equipe', 'unidade'], 'todos');
    $unidadeId = (int)($dados['unidade_id'] ?? 0);
    $vals = [$unidadeId > 0 ? $unidadeId : null, $titulo,
        franquiaTexto($dados['corpo'] ?? '', 5000), $publico,
        !empty($dados['fixado']) ? 1 : 0, (int)$usuario['id'],
        franquiaDataValida($dados['expira_em'] ?? null)];
    if ($id > 0) {
        franquiaDbExec($db,
            'UPDATE ext_franquia_comunicados SET unidade_id = ?, titulo = ?, corpo = ?, publico = ?,
             fixado = ?, autor_id = ?, expira_em = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ? AND rede_id = ?', 'isssiisii',
            array_merge($vals, [$id, (int)$usuario['rede_id']]));
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_comunicados (rede_id, unidade_id, titulo, corpo, publico,
             fixado, autor_id, publicado_at, expira_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, ?)',
            'iisssiis', array_merge([(int)$usuario['rede_id']], $vals));
        $id = $db->lastInsertId();
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'comunicado.publicado',
        'comunicado', $id, 'Comunicado: ' . $titulo . ' (' . $publico . ')');
    return [true, 'Comunicado publicado.', $id];
}

function franquiaMarcarComunicadoLido(LocalDbAdapter $db, array $usuario, int $comunicadoId): array
{
    ensureFranquiaSchema($db);
    $existe = franquiaDbOne($db,
        'SELECT id FROM ext_franquia_comunicados WHERE id = ? AND rede_id = ?',
        'ii', [$comunicadoId, (int)$usuario['rede_id']]);
    if (!$existe) return [false, 'Comunicado não encontrado.'];
    try {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_comunicado_leituras (comunicado_id, usuario_id, lido_at)
             VALUES (?, ?, CURRENT_TIMESTAMP)', 'ii', [$comunicadoId, (int)$usuario['id']]);
    } catch (Throwable $e) { /* já lido */ }
    return [true, 'Marcado como lido.'];
}

function franquiaEtapasExpansao(): array
{
    return [
        'lead' => 'Interessado', 'qualificacao' => 'Qualificação',
        'reuniao' => 'Reunião', 'cof' => 'COF entregue',
        'analise' => 'Análise de crédito/ponto', 'contrato' => 'Contrato',
        'implantacao' => 'Implantação', 'aberta' => 'Unidade aberta',
        'perdida' => 'Não seguiu',
    ];
}

function franquiaListarCandidatos(LocalDbAdapter $db, array $usuario): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'expansao.ver')) return [];
    $rows = franquiaDbAll($db,
        'SELECT c.*, r.nome AS responsavel_nome
         FROM ext_franquia_candidatos c
         LEFT JOIN ext_franquia_usuarios r ON r.id = c.responsavel_id
         WHERE c.rede_id = ? ORDER BY c.proxima_acao_em IS NULL, c.proxima_acao_em, c.nome',
        'i', [(int)$usuario['rede_id']]);
    $etapas = franquiaEtapasExpansao();
    foreach ($rows as &$r) {
        $r['etapa_label'] = $etapas[(string)$r['etapa']] ?? (string)$r['etapa'];
        $r['historico'] = franquiaDbAll($db,
            'SELECT h.*, u.nome AS usuario_nome FROM ext_franquia_candidato_historico h
             LEFT JOIN ext_franquia_usuarios u ON u.id = h.usuario_id
             WHERE h.candidato_id = ? ORDER BY h.id DESC LIMIT 20', 'i', [(int)$r['id']]);
    }
    unset($r);
    return $rows;
}

function franquiaSalvarCandidato(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'expansao.editar')) return [false, 'Sem permissão p/ editar candidatos.', 0];
    $id = (int)($dados['id'] ?? 0);
    $nome = franquiaTexto($dados['nome'] ?? '', 160);
    if ($nome === '') return [false, 'Informe o nome do candidato.', 0];
    $etapa = franquiaOpcao($dados['etapa'] ?? null, array_keys(franquiaEtapasExpansao()), 'lead');
    $atual = $id > 0 ? franquiaDbOne($db,
        'SELECT * FROM ext_franquia_candidatos WHERE id = ? AND rede_id = ?',
        'ii', [$id, (int)$usuario['rede_id']]) : null;
    if ($id > 0 && !$atual) return [false, 'Candidato não encontrado nesta rede.', 0];
    $vals = [$nome, franquiaTexto($dados['email'] ?? '', 180),
        franquiaTexto($dados['telefone'] ?? '', 40),
        franquiaTexto($dados['cidade_interesse'] ?? '', 120),
        strtoupper(franquiaTexto($dados['uf'] ?? '', 2)),
        franquiaCentavos($dados['capital'] ?? null) ?? 0, $etapa,
        franquiaTexto($dados['origem'] ?? '', 60),
        (int)($dados['responsavel_id'] ?? 0) > 0 ? (int)$dados['responsavel_id'] : (int)$usuario['id'],
        franquiaDataValida($dados['proxima_acao_em'] ?? null),
        franquiaTexto($dados['proxima_acao'] ?? '', 500),
        franquiaTexto($dados['observacoes'] ?? '', 2000)];
    if ($id > 0) {
        franquiaDbExec($db,
            'UPDATE ext_franquia_candidatos SET nome = ?, email = ?, telefone = ?,
             cidade_interesse = ?, uf = ?, capital_cents = ?, etapa = ?, origem = ?,
             responsavel_id = ?, proxima_acao_em = ?, proxima_acao = ?, observacoes = ?,
             updated_at = CURRENT_TIMESTAMP WHERE id = ? AND rede_id = ?',
            'sssssississsii', array_merge($vals, [$id, (int)$usuario['rede_id']]));
    } else {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_candidatos (rede_id, nome, email, telefone, cidade_interesse,
             uf, capital_cents, etapa, origem, responsavel_id, proxima_acao_em, proxima_acao, observacoes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'isssssississs', array_merge([(int)$usuario['rede_id']], $vals));
        $id = $db->lastInsertId();
    }
    $etapaAnterior = (string)($atual['etapa'] ?? '');
    if ($etapaAnterior !== $etapa) {
        franquiaDbExec($db,
            'INSERT INTO ext_franquia_candidato_historico (candidato_id, de, para, usuario_id, observacoes)
             VALUES (?, ?, ?, ?, ?)', 'issis',
            [$id, $etapaAnterior, $etapa, (int)$usuario['id'],
             franquiaTexto($dados['observacoes'] ?? '', 500)]);
    }
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'expansao.candidato',
        'candidato', $id, 'Candidato ' . $nome . ' — etapa ' . $etapa);
    return [true, 'Candidato salvo (' . (franquiaEtapasExpansao()[$etapa] ?? $etapa) . ').', $id];
}

function franquiaListarDocumentos(LocalDbAdapter $db, array $usuario, string $entidade = '', int $entidadeId = 0): array
{
    ensureFranquiaSchema($db);
    $filtro = '';
    $types = 'i';
    $params = [(int)$usuario['rede_id']];
    if ($entidade !== '') { $filtro .= ' AND entidade = ?'; $types .= 's'; $params[] = $entidade; }
    if ($entidadeId > 0) { $filtro .= ' AND entidade_id = ?'; $types .= 'i'; $params[] = $entidadeId; }
    return franquiaDbAll($db,
        "SELECT * FROM ext_franquia_documentos WHERE rede_id = ?$filtro ORDER BY id DESC LIMIT 200",
        $types, $params);
}

function franquiaSalvarDocumento(LocalDbAdapter $db, array $usuario, array $dados): array
{
    ensureFranquiaSchema($db);
    if (!franquiaPode($usuario, 'contratos.editar') && !franquiaPode($usuario, 'unidades.editar')) {
        return [false, 'Sem permissão p/ anexar documento.', 0];
    }
    $titulo = franquiaTexto($dados['titulo'] ?? '', 190);
    $referencia = franquiaTexto($dados['referencia'] ?? '', 255);
    if ($titulo === '' || $referencia === '') {
        return [false, 'Informe título e link/referência do documento.', 0];
    }
    franquiaDbExec($db,
        'INSERT INTO ext_franquia_documentos (rede_id, entidade, entidade_id, titulo, referencia, enviado_por)
         VALUES (?, ?, ?, ?, ?, ?)', 'isissi',
        [(int)$usuario['rede_id'], franquiaTexto($dados['entidade'] ?? 'rede', 40),
         (int)($dados['entidade_id'] ?? 0), $titulo, $referencia, (int)$usuario['id']]);
    $id = $db->lastInsertId();
    franquiaAuditar($db, (int)$usuario['rede_id'], $usuario, 'documento.anexado',
        franquiaTexto($dados['entidade'] ?? 'rede', 40), (int)($dados['entidade_id'] ?? 0),
        'Documento anexado: ' . $titulo);
    return [true, 'Documento anexado.', $id];
}

function franquiaListarAuditoria(LocalDbAdapter $db, array $usuario, int $limite = 100): array
{
    ensureFranquiaSchema($db);
    if ((string)($usuario['papel'] ?? '') !== 'admin' && !franquiaPode($usuario, 'usuarios.editar')) {
        return [];
    }
    return franquiaDbAll($db,
        'SELECT * FROM ext_franquia_auditoria WHERE rede_id = ? ORDER BY id DESC LIMIT '
        . max(1, min(500, $limite)), 'i', [(int)$usuario['rede_id']]);
}

// ---------------------------------------------------------------------------
// API do portal (franquia.php) e API de módulos (tela dentro da base)
// ---------------------------------------------------------------------------

/**
 * Despacha uma ação do portal já autenticado. Retorna [http, payload].
 * franquia.php cuida de sessão/CSRF; aqui ficam só as regras.
 */
function franquiaPortalApi(LocalDbAdapter $db, array $usuario, string $acao, array $dados, string $ip = ''): array
{
    ensureFranquiaSchema($db);
    $ok = fn(array $payload): array => [200, array_merge(['ok' => true], $payload)];
    $resposta = function (array $r) use ($ok): array {
        [$sucesso, $mensagem] = [$r[0] ?? false, (string)($r[1] ?? '')];
        return $sucesso
            ? $ok(['mensagem' => $mensagem, 'id' => $r[2] ?? null, 'dados' => $r[3] ?? null])
            : [422, ['ok' => false, 'mensagem' => $mensagem]];
    };
    $competencia = (string)($dados['competencia'] ?? '');
    switch ($acao) {
        case 'estado':
            $rede = franquiaRede($db, (int)$usuario['rede_id']);
            return $ok([
                'usuario' => [
                    'id' => (int)$usuario['id'], 'nome' => (string)$usuario['nome'],
                    'email' => (string)$usuario['email'], 'papel' => (string)$usuario['papel'],
                    'papel_label' => franquiaPapeis()[(string)$usuario['papel']]['label'] ?? (string)$usuario['papel'],
                    'permissoes' => franquiaPermissoesDoUsuario($usuario),
                    'trocar_senha' => !empty($usuario['trocar_senha']),
                    'franqueado_id' => $usuario['franqueado_id'] ?? null,
                    'unidade_id' => $usuario['unidade_id'] ?? null,
                ],
                'rede' => $rede ? [
                    'id' => (int)$rede['id'], 'nome' => (string)$rede['nome'],
                    'slug' => (string)$rede['slug'], 'documento' => (string)$rede['documento'],
                    'email' => (string)$rede['email'], 'telefone' => (string)$rede['telefone'],
                    'cidade' => (string)$rede['cidade'], 'uf' => (string)$rede['uf'],
                    'cor' => (string)$rede['cor'], 'config' => (array)$rede['config'],
                    'installation_id' => $rede['installation_id'] ?? null,
                    'base_registrada' => function_exists('baseIntegrationPlugins')
                        && isset(baseIntegrationPlugins()[FRANQUIA_BASE_TYPE]),
                ] : null,
                'papeis' => array_map(fn(array $p): string => $p['label'], franquiaPapeis()),
                'permissoes_catalogo' => franquiaPermissoesCatalogo(),
                'etapas_expansao' => franquiaEtapasExpansao(),
                'instalacoes' => franquiaPode($usuario, 'unidades.editar')
                    ? franquiaInstalacoesDoPainel($db) : [],
                'versao_modulo' => FRANQUIA_MODULO_VERSAO,
            ]);
        case 'dashboard':
            if (!franquiaPode($usuario, 'dashboard.ver')) break;
            return $ok(['dashboard' => franquiaDashboard($db, $usuario, $competencia)]);
        case 'unidades':
            return $ok(['unidades' => franquiaListarUnidades($db, $usuario),
                'unidades_lista' => franquiaListarUnidades($db, $usuario, false)]);
        case 'franqueados':
            return $ok(['franqueados' => franquiaListarFranqueados($db, $usuario)]);
        case 'contratos':
            return $ok(['contratos' => franquiaListarContratos($db, $usuario)]);
        case 'faturamentos':
            return $ok(['faturamentos' => franquiaListarFaturamentos($db, $usuario, $competencia)]);
        case 'cobrancas':
            return $ok(['cobrancas' => franquiaListarCobrancas($db, $usuario, $dados),
                'pagamentos' => franquiaListarPagamentos($db, $usuario)]);
        case 'visitas':
            return $ok(['visitas' => franquiaListarVisitas($db, $usuario),
                'checklist' => franquiaListarChecklist($db, $usuario)]);
        case 'treinamentos':
            return $ok(['treinamentos' => franquiaListarTreinamentos($db, $usuario)]);
        case 'comunicados':
            return $ok(['comunicados' => franquiaListarComunicados($db, $usuario)]);
        case 'candidatos':
            return $ok(['candidatos' => franquiaListarCandidatos($db, $usuario)]);
        case 'usuarios':
            return $ok(['usuarios' => franquiaListarUsuarios($db, $usuario)]);
        case 'documentos':
            return $ok(['documentos' => franquiaListarDocumentos($db, $usuario,
                (string)($dados['entidade'] ?? ''), (int)($dados['entidade_id'] ?? 0))]);
        case 'auditoria':
            return $ok(['auditoria' => franquiaListarAuditoria($db, $usuario)]);
        case 'relatorios':
            if (!franquiaPode($usuario, 'relatorios.ver')) break;
            return $ok(['relatorios' => franquiaRelatorios($db, $usuario, $competencia)]);
        case 'salvar_rede':
            return $resposta(franquiaSalvarRede($db, $usuario, $dados));
        case 'registrar_base':
            if (!franquiaPode($usuario, 'rede.editar')) break;
            return $resposta(franquiaRegistrarRedeComoBase($db, (int)$usuario['rede_id'],
                (string)($dados['url_portal'] ?? '')));
        case 'salvar_franqueado':
            return $resposta(franquiaSalvarFranqueado($db, $usuario, $dados));
        case 'salvar_unidade':
            return $resposta(franquiaSalvarUnidade($db, $usuario, $dados));
        case 'salvar_contrato':
            return $resposta(franquiaSalvarContrato($db, $usuario, $dados));
        case 'salvar_usuario':
            return $resposta(franquiaSalvarUsuario($db, $usuario, $dados));
        case 'trocar_senha':
            return $resposta(franquiaTrocarPropriaSenha($db, $usuario,
                (string)($dados['senha_atual'] ?? ''), (string)($dados['senha_nova'] ?? '')));
        case 'declarar_faturamento':
            return $resposta(franquiaDeclararFaturamento($db, $usuario, $dados));
        case 'coletar_faturamento':
            [$sucesso, $mensagem, $coleta] = franquiaColetarFaturamentoBase($db, $usuario,
                (int)($dados['unidade_id'] ?? 0), $competencia);
            return $sucesso ? $ok(['mensagem' => $mensagem, 'dados' => $coleta])
                : [422, ['ok' => false, 'mensagem' => $mensagem]];
        case 'salvar_meta':
            return $resposta(franquiaSalvarMeta($db, $usuario, $dados));
        case 'gerar_cobrancas':
            [$sucesso, $mensagem, $resumo] = franquiaGerarCobrancas($db, $usuario, $competencia,
                !empty($dados['unidade_id']) ? (int)$dados['unidade_id'] : null);
            return $sucesso ? $ok(['mensagem' => $mensagem, 'dados' => $resumo])
                : [422, ['ok' => false, 'mensagem' => $mensagem]];
        case 'gerar_taxa_inicial':
            return $resposta(franquiaGerarTaxaInicial($db, $usuario, (int)($dados['contrato_id'] ?? 0)));
        case 'cobranca_avulsa':
            return $resposta(franquiaCriarCobrancaAvulsa($db, $usuario, $dados));
        case 'baixar_cobranca':
            return $resposta(franquiaBaixarCobranca($db, $usuario, $dados));
        case 'estornar_pagamento':
            return $resposta(franquiaEstornarPagamento($db, $usuario, (int)($dados['pagamento_id'] ?? 0)));
        case 'cancelar_cobranca':
            return $resposta(franquiaCancelarCobranca($db, $usuario,
                (int)($dados['cobranca_id'] ?? 0), (string)($dados['motivo'] ?? '')));
        case 'renegociar_cobranca':
            return $resposta(franquiaRenegociarCobranca($db, $usuario, $dados));
        case 'registrar_visita':
            return $resposta(franquiaRegistrarVisita($db, $usuario, $dados));
        case 'salvar_checklist_item':
            return $resposta(franquiaSalvarChecklistItem($db, $usuario, $dados));
        case 'salvar_treinamento':
            return $resposta(franquiaSalvarTreinamento($db, $usuario, $dados));
        case 'registrar_conclusao':
            return $resposta(franquiaRegistrarConclusao($db, $usuario, $dados));
        case 'salvar_comunicado':
            return $resposta(franquiaSalvarComunicado($db, $usuario, $dados));
        case 'comunicado_lido':
            return $resposta(franquiaMarcarComunicadoLido($db, $usuario, (int)($dados['comunicado_id'] ?? 0)));
        case 'salvar_candidato':
            return $resposta(franquiaSalvarCandidato($db, $usuario, $dados));
        case 'salvar_documento':
            return $resposta(franquiaSalvarDocumento($db, $usuario, $dados));
    }
    return [403, ['ok' => false, 'mensagem' => 'Ação não permitida p/ o seu acesso.']];
}

/** Configurações do módulo na central (manifesto) com padrões. */
function franquiaConfigModulo(LocalDbAdapter $db, array $inst, array $ctx): array
{
    $padrao = ['portal_url' => '', 'relatorios_ativos' => true, 'mostrar_cobrancas' => true];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: FRANQUIA_SLUG;
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    $padrao['relatorios_ativos'] = !empty($padrao['relatorios_ativos']);
    $padrao['mostrar_cobrancas'] = !empty($padrao['mostrar_cobrancas']);
    $padrao['portal_url'] = franquiaTexto($padrao['portal_url'], 255);
    return $padrao;
}

/**
 * Rotas franquia/* da API de módulos (tela Extras → Franquia na base).
 * A unidade é a ligada à instalação da chave; a tela vê só ela.
 * Principal registra no dispatch de api/modulos.php + gate de slug.
 */
function moduleApiFranquia(LocalDbAdapter $db, array $cfg, array $ctx, string $route,
    string $method, array $body, array $query): ?array
{
    if (!str_starts_with($route, 'franquia/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== FRANQUIA_SLUG) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas franquia/* são do módulo Franquia.']];
    }
    $metodos = [
        'franquia/config' => ['GET'], 'franquia/estado' => ['GET'],
        'franquia/cobrancas' => ['GET'], 'franquia/relatorios' => ['GET'],
        'franquia/declarar' => ['POST'], 'franquia/coletar' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Franquia não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    ensureFranquiaSchema($db);
    $instId = (int)($ctx['installation_id'] ?? 0);
    $inst = franquiaDbOne($db, 'SELECT * FROM ext_installations WHERE id = ? LIMIT 1', 'i', [$instId]) ?: [];
    $config = franquiaConfigModulo($db, $inst, $ctx);
    $unidade = $instId > 0 ? franquiaDbOne($db,
        'SELECT u.*, r.nome AS rede_nome, r.slug AS rede_slug, r.cor AS rede_cor
         FROM ext_franquia_unidades u JOIN ext_franquia_redes r ON r.id = u.rede_id
         WHERE u.installation_id = ? LIMIT 1', 'i', [$instId]) : null;

    // Permissão na base reconferida no banco dela (admin passa sempre).
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $ehAdminBase = $usuarioId === 1 || !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
    $podeVer = $ehAdminBase;
    $podeDeclarar = $ehAdminBase;
    if (!$ehAdminBase && $inst && function_exists('baseDbConnection')) {
        $conn = baseDbConnection($inst);
        if ($conn && function_exists('inventarioUsuarioTemPermissao')) {
            $podeVer = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFranquia')
                || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFranquiaFinanceiro')
                || inventarioUsuarioTemPermissao($conn, $usuarioId, 'cSistema');
            $podeDeclarar = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFranquiaFinanceiro')
                || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFranquia')
                || inventarioUsuarioTemPermissao($conn, $usuarioId, 'cSistema');
            if (method_exists($conn, 'close')) $conn->close();
        }
    }
    if ($route === 'franquia/config') {
        return [200, ['config' => $config, 'versao_modulo' => FRANQUIA_MODULO_VERSAO,
            'unidade_vinculada' => $unidade !== null]];
    }
    if (!$podeVer) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Sem permissão Franquia (pmFranquia) nesta base.']];
    }
    if (!$unidade) {
        return [200, ['vinculada' => false, 'config' => $config,
            'mensagem' => 'Esta base ainda não está ligada a uma unidade da franquia. '
                . 'No portal da franquia (franquia.php), edite a unidade e ligue esta base.']];
    }
    // Usuário sintético preso à unidade: reusa todas as regras/escopo.
    $usuario = ['id' => 0, 'rede_id' => (int)$unidade['rede_id'],
        'franqueado_id' => $unidade['franqueado_id'], 'unidade_id' => (int)$unidade['id'],
        'nome' => franquiaTexto($body['usuario_nome'] ?? $query['usuario_nome'] ?? 'Base', 120),
        'email' => '', 'papel' => 'franqueado', 'permissoes_json' => ''];
    $competencia = franquiaCompetencia($body['competencia'] ?? $query['competencia'] ?? '')
        ?: date('Y-m');
    if ($route === 'franquia/estado') {
        $dash = franquiaDashboard($db, $usuario, $competencia);
        return [200, [
            'vinculada' => true, 'config' => $config,
            'rede' => ['nome' => (string)$unidade['rede_nome'], 'slug' => (string)$unidade['rede_slug'],
                'cor' => (string)$unidade['rede_cor']],
            'unidade' => ['id' => (int)$unidade['id'], 'nome' => (string)$unidade['nome'],
                'tipo' => (string)$unidade['tipo'], 'cidade' => (string)$unidade['cidade'],
                'uf' => (string)$unidade['uf'], 'status' => (string)$unidade['status']],
            'competencia' => $competencia,
            'cards' => $dash['cards'], 'serie_12_meses' => $dash['serie_12_meses'],
            'ranking' => $dash['ranking'],
            'cobrancas' => $config['mostrar_cobrancas']
                ? franquiaListarCobrancas($db, $usuario) : [],
            'comunicados' => franquiaListarComunicados($db, $usuario),
            'contrato' => franquiaContratoVigente($db, (int)$unidade['id'], $competencia),
        ]];
    }
    if ($route === 'franquia/cobrancas') {
        return [200, ['cobrancas' => franquiaListarCobrancas($db, $usuario,
            ['competencia' => $competencia])]];
    }
    if ($route === 'franquia/relatorios') {
        return [200, ['relatorios' => franquiaRelatorios($db, $usuario, $competencia)]];
    }
    if (!$podeDeclarar) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Sem permissão p/ declarar faturamento nesta base.']];
    }
    if ($route === 'franquia/declarar') {
        $dados = array_merge($body, ['unidade_id' => (int)$unidade['id'],
            'competencia' => $competencia, 'origem' => 'manual']);
        [$sucesso, $mensagem, $id] = franquiaDeclararFaturamento($db, $usuario, $dados);
        return $sucesso ? [200, ['mensagem' => $mensagem, 'id' => $id]]
            : [422, ['code' => 'VALIDATION', 'message' => $mensagem]];
    }
    // franquia/coletar
    [$sucesso, $mensagem, $coleta] = franquiaColetarFaturamentoBase($db, $usuario,
        (int)$unidade['id'], $competencia);
    return $sucesso ? [200, ['mensagem' => $mensagem, 'coleta' => $coleta]]
        : [422, ['code' => 'VALIDATION', 'message' => $mensagem]];
}
