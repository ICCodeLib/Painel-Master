<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: rh
 * RH (pessoas, ponto, férias, benefícios; API das rotas rh/*).
 *
 * Módulo RH Pro v1.1.1 (slug mapos-rh, minPanelVersion 1.10.2).
 * Submódulo Pro: Ponto Eletrônico (facial consentida/PIN,
 * marcações imutáveis c/ hash, comprovante e espelho imprimíveis).
 * Carregado pelo lib.php via require_once — não acessar diretamente
 * nem incluir por fora. Licença: MIT
 *
 * REGISTRO P/ O PRINCIPAL (arquivos compartilhados, fora deste
 * arquivo): 1) lib.php: require_once __DIR__ . '/lib/rh.php';
 * (depois de faturamento.php — o RH delega holerite/vale/ficha do
 * funcionário ao Financeiro); 2) lib/modulos-deploy.php:
 * moduleApiRh(...) na cadeia moduleApiDispatchInterno().
 * Contrato completo: docs/FLUXOS.md do módulo mapos-rh.
 */

/* =====================================================================
 * RH via Painel (backend das rotas rh/*) — módulo RH v3.2.26.
 *
 * NÃO duplica funcionário: a pessoa é a ficha existente do
 * Financeiro (app_faturamento_funcionarios, vinculada 1:1 ao
 * usuário da base em usuarios_id) e o RH guarda só o complemento
 * (app_rh_ficha 1:1 por funcionario_id: departamento/cargo/gestor,
 * nascimento/contato, jornada, foto protegida). Criar/editar a
 * ficha base, gerar holerite e registrar vale DELEGAM ao backend
 * do Faturamento (moduleApiFaturamento, slug trocado) — a
 * permissão pmFaturamentoFinanceiro é reconferida lá e nada é
 * duplicado (holerite/vale idempotentes por uuid/competência).
 * Ponto/faltas/benefícios do RH alimentam o holerite como itens
 * sugeridos (rh/holerite_resumo) e, ao gerar pelo RH
 * (rh/holerite_gerar), entram nos itens enviados ao Financeiro;
 * vale aberto da competência já entra como desconto lá.
 *
 * Permissões (reconferidas no banco da base; admin nunca barrado):
 * pmRh = quadro/aniversariantes/organograma e bater o próprio
 * ponto; pmRhGestao = ficha completa, admissão, cargos/departa-
 * mentos, férias, advertências, documentos e benefícios (dado
 * sensível: salário/documento/foto só aqui); pmRhPonto = espelho,
 * ajuste de ponto, ausências e banco de horas de todos;
 * pmRhRelatorios / pmRhExportar = relatórios e XLS/CSV.
 * Dados próprios: app_rh_* só pelo Painel. Upload protegido:
 * documento/foto em MEDIUMBLOB na base, download só pela rota
 * autenticada do Painel (nunca arquivo público), hash p/ não
 * duplicar, limite de tamanho e mime conferidos no servidor.
 * ===================================================================== */

/** Garante tabelas próprias do módulo RH na base. */
function ensureRhSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    // Funcionário/holerite/vale são do Financeiro: garante o schema
    // dele antes (idempotente) p/ o RH funcionar mesmo se o RH for
    // a primeira tela aberta depois da instalação.
    if (function_exists('ensureFaturamentoSchema')) {
        ensureFaturamentoSchema($conn, $p);
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_departamentos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(120) NOT NULL,
      `responsavel_funcionario_id` INT UNSIGNED NULL,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_rh_depto_nome` (`nome`),
      KEY `idx_rh_depto_ativo` (`ativo`,`nome`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_cargos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(120) NOT NULL,
      `departamento_id` INT UNSIGNED NULL, `nivel` VARCHAR(40) NOT NULL DEFAULT '',
      `salario_referencia` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `descricao` VARCHAR(500) NOT NULL DEFAULT '',
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_rh_cargo_nome` (`nome`),
      KEY `idx_rh_cargo_depto` (`departamento_id`,`ativo`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Complemento RH 1:1 da ficha do Financeiro (funcionario_id =
    // app_faturamento_funcionarios.id). Foto protegida em blob.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_ficha` (
      `funcionario_id` INT UNSIGNED NOT NULL,
      `departamento_id` INT UNSIGNED NULL, `cargo_id` INT UNSIGNED NULL,
      `gestor_funcionario_id` INT UNSIGNED NULL,
      `nascimento` DATE NULL, `telefone` VARCHAR(30) NOT NULL DEFAULT '',
      `email_pessoal` VARCHAR(160) NOT NULL DEFAULT '',
      `endereco` VARCHAR(255) NOT NULL DEFAULT '', `cidade` VARCHAR(100) NOT NULL DEFAULT '',
      `uf` VARCHAR(2) NOT NULL DEFAULT '', `cep` VARCHAR(12) NOT NULL DEFAULT '',
      `estado_civil` VARCHAR(30) NOT NULL DEFAULT '',
      `escolaridade` VARCHAR(60) NOT NULL DEFAULT '',
      `pis` VARCHAR(20) NOT NULL DEFAULT '', `ctps` VARCHAR(30) NOT NULL DEFAULT '',
      `rg` VARCHAR(30) NOT NULL DEFAULT '',
      `tipo_contrato` VARCHAR(20) NOT NULL DEFAULT 'clt',
      `jornada_diaria_min` INT NOT NULL DEFAULT 480,
      `entrada_padrao` VARCHAR(5) NOT NULL DEFAULT '08:00',
      `saida_padrao` VARCHAR(5) NOT NULL DEFAULT '17:00',
      `intervalo_min` INT NOT NULL DEFAULT 60,
      `dias_semana` VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5',
      `emergencia_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `emergencia_telefone` VARCHAR(30) NOT NULL DEFAULT '',
      `banco` VARCHAR(60) NOT NULL DEFAULT '', `agencia` VARCHAR(20) NOT NULL DEFAULT '',
      `conta` VARCHAR(30) NOT NULL DEFAULT '', `tipo_conta` VARCHAR(20) NOT NULL DEFAULT '',
      `foto_mime` VARCHAR(40) NOT NULL DEFAULT '', `foto_hash` VARCHAR(64) NOT NULL DEFAULT '',
      `foto` MEDIUMBLOB NULL,
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`funcionario_id`),
      KEY `idx_rh_ficha_depto` (`departamento_id`), KEY `idx_rh_ficha_cargo` (`cargo_id`),
      KEY `idx_rh_ficha_gestor` (`gestor_funcionario_id`),
      KEY `idx_rh_ficha_nascimento` (`nascimento`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Linha do tempo da pessoa (admissão, promoção, férias etc.).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_eventos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL, `tipo` VARCHAR(30) NOT NULL DEFAULT 'outro',
      `titulo` VARCHAR(180) NOT NULL DEFAULT '', `descricao` VARCHAR(500) NOT NULL DEFAULT '',
      `data_evento` DATE NOT NULL, `ref_tipo` VARCHAR(30) NOT NULL DEFAULT '',
      `ref_id` INT UNSIGNED NULL, `usuarios_id` INT NULL,
      `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_rh_eventos_func` (`funcionario_id`,`data_evento`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Admissão: processo + checklist (documentos/tarefas/exame).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_admissoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL,
      `status` VARCHAR(20) NOT NULL DEFAULT 'em_andamento',
      `data_prevista` DATE NULL, `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_rh_adm_func` (`funcionario_id`,`status`),
      KEY `idx_rh_adm_status` (`status`,`data_prevista`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_admissao_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `admissao_id` INT UNSIGNED NOT NULL, `descricao` VARCHAR(180) NOT NULL,
      `tipo` VARCHAR(20) NOT NULL DEFAULT 'documento',
      `obrigatorio` TINYINT(1) NOT NULL DEFAULT 1,
      `status` VARCHAR(20) NOT NULL DEFAULT 'pendente',
      `documento_id` INT UNSIGNED NULL, `concluido_em` DATETIME NULL,
      `observacoes` VARCHAR(300) NOT NULL DEFAULT '',
      PRIMARY KEY (`id`), UNIQUE KEY `uq_rh_adm_item` (`admissao_id`,`descricao`),
      KEY `idx_rh_adm_itens_status` (`admissao_id`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Documentos do funcionário (upload protegido, blob na base).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_documentos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL,
      `categoria` VARCHAR(30) NOT NULL DEFAULT 'outro',
      `nome` VARCHAR(190) NOT NULL DEFAULT '', `mime` VARCHAR(80) NOT NULL DEFAULT '',
      `tamanho` INT NOT NULL DEFAULT 0, `hash` VARCHAR(64) NOT NULL DEFAULT '',
      `conteudo` MEDIUMBLOB NULL, `validade` DATE NULL,
      `sensivel` TINYINT(1) NOT NULL DEFAULT 1,
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_rh_doc_hash` (`funcionario_id`,`hash`),
      KEY `idx_rh_doc_func` (`funcionario_id`,`categoria`),
      KEY `idx_rh_doc_validade` (`validade`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Ponto: um registro por pessoa/dia (espelho), saldo calculado
    // no servidor; falta/atestado/folga/férias são o tipo do dia.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_ponto` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL, `data` DATE NOT NULL,
      `tipo` VARCHAR(24) NOT NULL DEFAULT 'normal',
      `entrada` DATETIME NULL, `saida_almoco` DATETIME NULL,
      `volta_almoco` DATETIME NULL, `saida` DATETIME NULL,
      `minutos_trabalhados` INT NOT NULL DEFAULT 0,
      `minutos_esperados` INT NOT NULL DEFAULT 0,
      `saldo_minutos` INT NOT NULL DEFAULT 0,
      `origem` VARCHAR(20) NOT NULL DEFAULT 'manual',
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_rh_ponto_dia` (`funcionario_id`,`data`),
      KEY `idx_rh_ponto_data` (`data`,`tipo`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Ausências (atestado/falta justificada/licença/afastamento).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_ausencias` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL,
      `tipo` VARCHAR(24) NOT NULL DEFAULT 'atestado',
      `inicio` DATE NOT NULL, `fim` DATE NOT NULL,
      `motivo` VARCHAR(300) NOT NULL DEFAULT '',
      `documento_id` INT UNSIGNED NULL,
      `status` VARCHAR(20) NOT NULL DEFAULT 'aprovada',
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_rh_aus_func` (`funcionario_id`,`inicio`),
      KEY `idx_rh_aus_periodo` (`inicio`,`fim`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Banco de horas: livro de lançamentos (saldo = soma); o ponto
    // gera/atualiza o lançamento tipo 'ponto' do dia (ref_id).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_banco_horas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL, `data` DATE NOT NULL,
      `minutos` INT NOT NULL DEFAULT 0,
      `tipo` VARCHAR(20) NOT NULL DEFAULT 'ajuste',
      `descricao` VARCHAR(300) NOT NULL DEFAULT '',
      `ref_tipo` VARCHAR(20) NOT NULL DEFAULT '', `ref_id` INT UNSIGNED NULL,
      `competencia` VARCHAR(7) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_rh_banco_func` (`funcionario_id`,`data`),
      KEY `idx_rh_banco_ref` (`ref_tipo`,`ref_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Férias: programação por período aquisitivo; saldo calculado
    // (direito − programadas/aprovadas/gozadas do período).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_ferias` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL,
      `aquisitivo_inicio` DATE NOT NULL, `aquisitivo_fim` DATE NOT NULL,
      `dias_direito` INT NOT NULL DEFAULT 30,
      `inicio` DATE NOT NULL, `fim` DATE NOT NULL,
      `dias` INT NOT NULL DEFAULT 0, `abono_dias` INT NOT NULL DEFAULT 0,
      `status` VARCHAR(20) NOT NULL DEFAULT 'programada',
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_rh_ferias_func` (`funcionario_id`,`aquisitivo_inicio`),
      KEY `idx_rh_ferias_periodo` (`inicio`,`fim`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Advertências/suspensões (e reconhecimento), com ciência.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_ocorrencias` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL,
      `tipo` VARCHAR(24) NOT NULL DEFAULT 'advertencia_escrita',
      `data` DATE NOT NULL, `dias_suspensao` INT NOT NULL DEFAULT 0,
      `motivo` VARCHAR(300) NOT NULL DEFAULT '',
      `descricao` TEXT NULL, `documento_id` INT UNSIGNED NULL,
      `ciencia_em` DATETIME NULL,
      `status` VARCHAR(20) NOT NULL DEFAULT 'ativa',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_rh_ocorr_func` (`funcionario_id`,`data`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Benefícios: catálogo + vínculo por pessoa (valor/desconto
    // alimentam o holerite como desconto/provento sugerido).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_beneficios` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(120) NOT NULL,
      `tipo` VARCHAR(30) NOT NULL DEFAULT 'outro',
      `valor_padrao` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `desconto_percentual` DECIMAL(5,2) NOT NULL DEFAULT 0,
      `desconto_valor_padrao` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `descricao` VARCHAR(300) NOT NULL DEFAULT '',
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_rh_beneficio_nome` (`nome`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_beneficio_funcionario` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL, `beneficio_id` INT UNSIGNED NOT NULL,
      `valor` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `desconto` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `inicio` DATE NOT NULL, `fim` DATE NULL,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `observacoes` VARCHAR(300) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_rh_benef_func` (`funcionario_id`,`beneficio_id`,`inicio`),
      KEY `idx_rh_benef_func_ativo` (`funcionario_id`,`ativo`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Operações idempotentes (gerar holerite pelo RH etc.).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_operacoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `tipo` VARCHAR(32) NOT NULL, `referencia_id` INT NULL,
      `detalhe` VARCHAR(500) NOT NULL DEFAULT '', `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_rh_oper_uuid` (`uuid`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Submódulo Pro Ponto Eletrônico: identidade p/ bater ponto.
    // Foto de referência SÓ com consentimento específico registrado
    // (LGPD: dado sensível); revogar apaga a foto. PIN só como hash.
    // NÃO guardamos template/modelo facial: a comparação é entre a
    // foto consentida e a foto da marcação (ver rhPontoFotoSimilaridade).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_ponto_identidade` (
      `funcionario_id` INT UNSIGNED NOT NULL,
      `foto_ref` MEDIUMBLOB NULL, `foto_ref_mime` VARCHAR(40) NOT NULL DEFAULT '',
      `foto_ref_hash` VARCHAR(64) NOT NULL DEFAULT '',
      `consentimento_em` DATETIME NULL,
      `consentimento_versao` VARCHAR(20) NOT NULL DEFAULT '',
      `revogado_em` DATETIME NULL,
      `pin_hash` VARCHAR(255) NOT NULL DEFAULT '',
      `pin_tentativas` INT NOT NULL DEFAULT 0,
      `pin_bloqueado_ate` DATETIME NULL,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`funcionario_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Marcações originais IMUTÁVEIS (nunca editadas/apagadas pelo
    // sistema; ajuste é tratamento no espelho app_rh_ponto).
    // NSR sequencial + hash encadeado p/ conferir adulteração.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}rh_ponto_marcacoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL,
      `data_hora` DATETIME NOT NULL,
      `marcacao` VARCHAR(20) NOT NULL DEFAULT 'entrada',
      `metodo` VARCHAR(24) NOT NULL DEFAULT 'login',
      `similaridade` DECIMAL(5,4) NULL,
      `revisar` TINYINT(1) NOT NULL DEFAULT 0,
      `foto` MEDIUMBLOB NULL, `foto_mime` VARCHAR(40) NOT NULL DEFAULT '',
      `foto_hash` VARCHAR(64) NOT NULL DEFAULT '',
      `hash` VARCHAR(64) NOT NULL DEFAULT '',
      `hash_anterior` VARCHAR(64) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `dispositivo` VARCHAR(180) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_rh_marc_func` (`funcionario_id`,`data_hora`),
      KEY `idx_rh_marc_revisar` (`revisar`,`data_hora`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Configurações efetivas do RH (central; padrões do manifesto). */
function rhConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = ['jornada_diaria_horas' => 8, 'intervalo_padrao_min' => 60,
        'dias_semana_padrao' => '1,2,3,4,5', 'tolerancia_min' => 10,
        'banco_horas_ativo' => true, 'ferias_dias_direito' => 30,
        'ferias_alerta_dias' => 60, 'aniversario_alerta_dias' => 30,
        'checklist_admissao' => 'Documento com foto;CPF;Comprovante de residência;'
            . 'Carteira de trabalho;PIS;Dados bancários;Foto 3x4;Exame admissional;Contrato assinado',
        'desconto_falta_holerite' => true, 'hora_extra_percentual' => 50,
        'relatorios_ativos' => true,
        // Submódulo Pro Ponto Eletrônico
        'ponto_facial_ativo' => true, 'ponto_pin_ativo' => true,
        'ponto_facial_limiar' => 0.82, 'ponto_foto_retencao_dias' => 90,
        'ponto_empresa_nome' => '', 'ponto_empresa_documento' => '',
        'ponto_local' => '', 'ponto_rep_p_inpi' => ''];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-rh';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    $padrao['jornada_diaria_horas'] = max(1, min(16, (float)str_replace(',', '.', (string)$padrao['jornada_diaria_horas'])));
    $padrao['intervalo_padrao_min'] = max(0, min(240, (int)$padrao['intervalo_padrao_min']));
    $padrao['tolerancia_min'] = max(0, min(60, (int)$padrao['tolerancia_min']));
    $padrao['ferias_dias_direito'] = max(1, min(60, (int)$padrao['ferias_dias_direito']));
    $padrao['ferias_alerta_dias'] = max(1, min(365, (int)$padrao['ferias_alerta_dias']));
    $padrao['aniversario_alerta_dias'] = max(1, min(365, (int)$padrao['aniversario_alerta_dias']));
    $padrao['hora_extra_percentual'] = max(0, min(300, (float)str_replace(',', '.', (string)$padrao['hora_extra_percentual'])));
    foreach (['banco_horas_ativo', 'desconto_falta_holerite', 'relatorios_ativos',
              'ponto_facial_ativo', 'ponto_pin_ativo'] as $k) {
        $padrao[$k] = !empty($padrao[$k]);
    }
    $dias = array_values(array_unique(array_filter(
        array_map('intval', explode(',', (string)$padrao['dias_semana_padrao'])),
        fn($d) => $d >= 1 && $d <= 7)));
    $padrao['dias_semana_padrao'] = $dias ? implode(',', $dias) : '1,2,3,4,5';
    $padrao['checklist_admissao'] = mb_substr(trim((string)$padrao['checklist_admissao']), 0, 2000);
    $padrao['ponto_facial_limiar'] = max(0.5, min(0.99,
        (float)str_replace(',', '.', (string)$padrao['ponto_facial_limiar'])));
    $padrao['ponto_foto_retencao_dias'] = max(0, min(3650,
        (int)$padrao['ponto_foto_retencao_dias']));
    foreach (['ponto_empresa_nome', 'ponto_empresa_documento',
              'ponto_local', 'ponto_rep_p_inpi'] as $k) {
        $padrao[$k] = mb_substr(trim((string)$padrao[$k]), 0, 180);
    }
    return $padrao;
}

/* =====================================================================
 * Submódulo Pro Ponto Eletrônico — funções puras (testáveis).
 *
 * Limites honestos (declarados na tela e na Wiki):
 * - Facial aqui é COMPARAÇÃO DE FOTOS consentidas (referência ×
 *   marcação) por similaridade de imagem no servidor. NÃO extraímos
 *   nem guardamos template/modelo facial e NÃO é identificação
 *   biométrica certificada: luz/ângulo/qualidade afetam o resultado.
 *   Por isso o PIN é alternativa sempre disponível, divergência
 *   NÃO bloqueia a marcação (Portaria 671: sistema não pode impedir
 *   o registro) e a marcação divergente fica p/ revisão do RH.
 * - LGPD: foto p/ reconhecimento é dado sensível. Só com
 *   consentimento específico e destacado, finalidade só ponto,
 *   revogável (revogar apaga a foto de referência), retenção
 *   configurável das fotos de marcação e acesso só gestão/ponto.
 * - REP-P (Portaria MTP 671/2021): este submódulo gera marcação
 *   imutável c/ NSR e hash, comprovante e espelho imprimíveis, mas
 *   NÃO é REP-P homologado por si só: p/ valer como REP-P faltam
 *   registro do programa no INPI, Atestado Técnico, AFD/AEJ nos
 *   leiautes oficiais assinados c/ certificado ICP-Brasil e
 *   relógio sincronizado c/ a Hora Legal. Sem isso, trate como
 *   controle interno de jornada e confirme c/ seu contador/jurídico.
 * ===================================================================== */

/** Estado Pro do Ponto: licença do RH ou recurso rh-ponto/painel-pro. */
function rhPontoProEstado(LocalDbAdapter $db, array $opcoes = []): array {
    foreach (['rh-ponto', LICENCA_PRO_SLUG] as $recurso) {
        try {
            $e = licencaRecursoEstado($db, $recurso, $opcoes);
            if (!empty($e['ok'])) {
                return ['ok' => true, 'codigo' => 'ativo',
                    'recurso' => $recurso, 'mensagem' => ''];
            }
        } catch (Throwable $ex) {
        }
    }
    try {
        $modulo = licencaModuloCatalogo($db, 'mapos-rh');
        if (licencaModuloEhLicenciado($modulo)) {
            $e = licencaModuloEstado($db, 'mapos-rh', $opcoes);
            return ['ok' => !empty($e['ok']),
                'codigo' => (string)($e['codigo'] ?? 'sem_licenca'),
                'recurso' => 'mapos-rh',
                'mensagem' => !empty($e['ok']) ? ''
                    : ((string)($e['mensagem'] ?? '')
                        ?: 'Ponto Eletrônico é do RH Pro: ative a licença.')];
        }
    } catch (Throwable $ex) {
    }
    return ['ok' => false, 'codigo' => 'sem_licenca_pro',
        'recurso' => 'rh-ponto',
        'mensagem' => 'Ponto Eletrônico (facial/PIN/comprovante) é '
            . 'submódulo do RH Pro. Ative a licença Pro p/ usar.'];
}

/** Foto válida (JPG/PNG/WebP, assinatura e tamanho)? [ok, mime, erro] */
function rhPontoFotoValidar(string $conteudo, int $maxBytes = 2097152): array {
    if ($conteudo === '') return [false, '', 'Envie a foto.'];
    if (strlen($conteudo) > $maxBytes) {
        return [false, '', 'Foto acima de 2 MB. Envie uma menor.'];
    }
    $mime = '';
    if (str_starts_with($conteudo, "\xFF\xD8\xFF")) $mime = 'image/jpeg';
    elseif (str_starts_with($conteudo, "\x89PNG")) $mime = 'image/png';
    elseif (str_starts_with($conteudo, 'RIFF')
            && substr($conteudo, 8, 4) === 'WEBP') $mime = 'image/webp';
    if ($mime === '') return [false, '', 'Foto deve ser JPG, PNG ou WebP.'];
    if (function_exists('imagecreatefromstring')
            && @imagecreatefromstring($conteudo) === false) {
        return [false, '', 'Arquivo não parece ser a imagem informada.'];
    }
    return [true, $mime, ''];
}

/**
 * Similaridade 0..1 entre duas fotos (recorte central, cinza
 * 32×32 normalizado, cosseno). Sem GD ou foto ilegível: null.
 * É indício p/ revisão, não prova de identidade.
 */
function rhPontoFotoSimilaridade(string $a, string $b): ?float {
    if (!function_exists('imagecreatefromstring')) return null;
    $vetor = static function (string $bytes): ?array {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) return null;
        $w = imagesx($img); $h = imagesy($img);
        $lado = min($w, $h);
        $x0 = intdiv($w - $lado, 2); $y0 = intdiv($h - $lado, 2);
        $mini = imagecreatetruecolor(32, 32);
        imagecopyresampled($mini, $img, 0, 0, $x0, $y0, 32, 32,
            $lado, $lado);
        $vals = [];
        for ($y = 0; $y < 32; $y++) {
            for ($x = 0; $x < 32; $x++) {
                $c = imagecolorat($mini, $x, $y);
                $vals[] = (0.299 * (($c >> 16) & 255)
                    + 0.587 * (($c >> 8) & 255)
                    + 0.114 * ($c & 255)) / 255;
            }
        }
        imagedestroy($mini); imagedestroy($img);
        $media = array_sum($vals) / count($vals);
        $norma = 0.0;
        foreach ($vals as $i => $v) {
            $vals[$i] = $v - $media;
            $norma += $vals[$i] * $vals[$i];
        }
        $norma = sqrt($norma);
        if ($norma <= 0) return null;
        foreach ($vals as $i => $v) $vals[$i] = $v / $norma;
        return $vals;
    };
    $va = $vetor($a); $vb = $vetor($b);
    if ($va === null || $vb === null) return null;
    $dot = 0.0;
    foreach ($va as $i => $v) $dot += $v * $vb[$i];
    return max(0.0, min(1.0, ($dot + 1) / 2));
}

/** Hash encadeado da marcação (conferência de adulteração). */
function rhPontoHashMarcacao(string $anterior, int $funcionarioId,
                             string $dataHora, string $marcacao,
                             string $metodo, string $fotoHash = ''): string {
    return hash('sha256', implode('|', [$anterior, $funcionarioId,
        $dataHora, $marcacao, $metodo, $fotoHash]));
}

function rhPontoPinValido(string $pin): bool {
    return (bool)preg_match('/^\d{4,8}$/', $pin)
        && !preg_match('/^(\d)\1+$/', $pin)
        && !in_array($pin, ['1234', '123456', '0000'], true);
}

function rhPontoRotuloMarcacao(string $m): string {
    return ['entrada' => 'Entrada', 'saida_almoco' => 'Saída p/ almoço',
        'volta_almoco' => 'Volta do almoço', 'saida' => 'Saída'][$m] ?? $m;
}

function rhPontoRotuloMetodo(string $m): string {
    return ['facial' => 'Foto (comparação consentida)',
        'facial_divergente' => 'Foto divergente — revisar',
        'pin' => 'PIN', 'login' => 'Login do sistema',
        'ajuste' => 'Ajuste do RH'][$m] ?? $m;
}

/** Comprovante imprimível da marcação (HTML autossuficiente). */
function rhPontoComprovanteHtml(array $d): string {
    $h = static fn($v): string => htmlspecialchars((string)$v,
        ENT_QUOTES, 'UTF-8');
    $inpi = trim((string)($d['rep_p_inpi'] ?? ''));
    $aviso = $inpi !== ''
        ? 'Registro do programa no INPI: ' . $h($inpi)
        : 'Controle interno de jornada (sem registro REP-P/INPI '
            . 'informado — não é comprovante REP-P da Portaria 671).';
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<title>Comprovante de ponto</title><style>'
        . 'body{font-family:system-ui,sans-serif;margin:24px;color:#111}'
        . '.c{max-width:420px;border:1px solid #999;border-radius:10px;padding:18px}'
        . 'h1{font-size:17px;margin:0 0 10px}table{width:100%;border-collapse:collapse}'
        . 'td{padding:5px 0;border-top:1px solid #ddd;font-size:14px}'
        . 'td:first-child{color:#555;width:42%}.a{font-size:12px;color:#555;margin-top:12px}'
        . '@media print{button{display:none}}</style></head><body>'
        . '<div class="c"><h1>Comprovante de registro de ponto</h1><table>'
        . '<tr><td>Empresa</td><td>' . $h($d['empresa'] ?? '') . '</td></tr>'
        . '<tr><td>Documento</td><td>' . $h($d['empresa_documento'] ?? '') . '</td></tr>'
        . '<tr><td>Local</td><td>' . $h($d['local'] ?? '') . '</td></tr>'
        . '<tr><td>Funcionário</td><td>' . $h($d['funcionario'] ?? '') . '</td></tr>'
        . '<tr><td>CPF/documento</td><td>' . $h($d['documento'] ?? '') . '</td></tr>'
        . '<tr><td>Marcação</td><td>' . $h(rhPontoRotuloMarcacao(
            (string)($d['marcacao'] ?? ''))) . '</td></tr>'
        . '<tr><td>Data e hora</td><td>' . $h($d['data_hora_br'] ?? '') . '</td></tr>'
        . '<tr><td>Método</td><td>' . $h(rhPontoRotuloMetodo(
            (string)($d['metodo'] ?? ''))) . '</td></tr>'
        . '<tr><td>NSR</td><td>' . $h($d['nsr'] ?? '') . '</td></tr>'
        . '<tr><td>Hash</td><td style="word-break:break-all;font-size:11px">'
        . $h($d['hash'] ?? '') . '</td></tr></table>'
        . '<p class="a">' . $aviso . '</p>'
        . '<button onclick="window.print()">Imprimir</button>'
        . '</div></body></html>';
}

/** Espelho do mês imprimível (HTML autossuficiente). */
function rhPontoEspelhoHtml(array $d): string {
    $h = static fn($v): string => htmlspecialchars((string)$v,
        ENT_QUOTES, 'UTF-8');
    $linhas = '';
    foreach ((array)($d['dias'] ?? []) as $dia) {
        $linhas .= '<tr><td>' . $h($dia['data_br'] ?? '') . '</td><td>'
            . $h($dia['tipo'] ?? '') . '</td><td>' . $h($dia['entrada'] ?? '—')
            . '</td><td>' . $h($dia['saida_almoco'] ?? '—') . '</td><td>'
            . $h($dia['volta_almoco'] ?? '—') . '</td><td>'
            . $h($dia['saida'] ?? '—') . '</td><td>'
            . $h($dia['trabalhado'] ?? '') . '</td><td>'
            . $h($dia['saldo'] ?? '') . '</td></tr>';
    }
    $inpi = trim((string)($d['rep_p_inpi'] ?? ''));
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<title>Espelho de ponto</title><style>'
        . 'body{font-family:system-ui,sans-serif;margin:24px;color:#111}'
        . 'h1{font-size:18px;margin:0 0 4px}.s{color:#555;font-size:13px;margin-bottom:12px}'
        . 'table{width:100%;border-collapse:collapse;font-size:13px}'
        . 'th,td{border:1px solid #ccc;padding:5px;text-align:left}'
        . '.a{font-size:12px;color:#555;margin-top:12px}'
        . '@media print{button{display:none}}</style></head><body>'
        . '<h1>Espelho de ponto — ' . $h($d['competencia'] ?? '') . '</h1>'
        . '<div class="s">' . $h($d['empresa'] ?? '') . ' · '
        . $h($d['funcionario'] ?? '') . ' · ' . $h($d['cargo'] ?? '')
        . ' · admissão ' . $h($d['admissao'] ?? '—')
        . ' · jornada contratual ' . $h($d['jornada'] ?? '') . '</div>'
        . '<table><thead><tr><th>Data</th><th>Tipo</th><th>Entrada</th>'
        . '<th>Saída almoço</th><th>Volta almoço</th><th>Saída</th>'
        . '<th>Trabalhado</th><th>Saldo</th></tr></thead><tbody>'
        . $linhas . '</tbody></table>'
        . '<p class="a">Resumo: trabalhado ' . $h($d['total_trabalhado'] ?? '')
        . ' · saldo do mês ' . $h($d['total_saldo'] ?? '')
        . ' · faltas ' . $h($d['faltas'] ?? 0)
        . ' · banco de horas ' . $h($d['banco_horas'] ?? '') . '. '
        . ($inpi !== '' ? 'Programa registrado no INPI: ' . $h($inpi) . '.'
            : 'Controle interno (sem REP-P/INPI informado).')
        . '</p><p class="a">Assinatura do funcionário: '
        . '___________________________________</p>'
        . '<button onclick="window.print()">Imprimir</button>'
        . '</body></html>';
}

function rhPontoMinutosTexto(int $min): string {
    $sinal = $min < 0 ? '-' : '';
    $min = abs($min);
    return $sinal . intdiv($min, 60) . 'h'
        . str_pad((string)($min % 60), 2, '0', STR_PAD_LEFT);
}


function moduleApiRh(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'rh/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== 'mapos-rh') {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas rh/* são do módulo RH.']];
    }
    $metodos = [
        'rh/config' => ['GET'], 'rh/painel' => ['GET'],
        'rh/funcionarios' => ['GET'], 'rh/funcionario' => ['GET'],
        'rh/funcionario_salvar' => ['POST'],
        'rh/funcionario_foto' => ['GET'], 'rh/funcionario_foto_salvar' => ['POST'],
        'rh/usuarios_vinculo' => ['GET'],
        'rh/departamentos' => ['GET'], 'rh/departamento_salvar' => ['POST'],
        'rh/cargos' => ['GET'], 'rh/cargo_salvar' => ['POST'],
        'rh/admissoes' => ['GET'], 'rh/admissao_salvar' => ['POST'],
        'rh/admissao_item_salvar' => ['POST'],
        'rh/documentos' => ['GET'], 'rh/documento_salvar' => ['POST'],
        'rh/documento' => ['GET'], 'rh/documento_excluir' => ['POST'],
        'rh/ponto' => ['GET'], 'rh/ponto_salvar' => ['POST'],
        'rh/ponto_bater' => ['POST'],
        'rh/ponto_identidade' => ['GET'],
        'rh/ponto_consentimento' => ['POST'],
        'rh/ponto_foto_referencia' => ['POST'],
        'rh/ponto_pin_definir' => ['POST'],
        'rh/ponto_marcacoes' => ['GET'],
        'rh/ponto_comprovante' => ['GET'],
        'rh/ponto_espelho_imprimir' => ['GET'],
        'rh/ponto_exportar_marcacoes' => ['GET'],
        'rh/banco_horas' => ['GET'], 'rh/banco_horas_lancar' => ['POST'],
        'rh/ausencias' => ['GET'], 'rh/ausencia_salvar' => ['POST'],
        'rh/ferias' => ['GET'], 'rh/ferias_salvar' => ['POST'],
        'rh/ferias_status' => ['POST'],
        'rh/ocorrencias' => ['GET'], 'rh/ocorrencia_salvar' => ['POST'],
        'rh/beneficios' => ['GET'], 'rh/beneficio_salvar' => ['POST'],
        'rh/beneficio_vincular' => ['POST'],
        'rh/aniversariantes' => ['GET'], 'rh/organograma' => ['GET'],
        'rh/holerite_resumo' => ['GET'], 'rh/holerite_gerar' => ['POST'],
        'rh/vale_registrar' => ['POST'],
        'rh/relatorios' => ['GET'], 'rh/exportar' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de RH não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)($ctx['installation_id'] ?? 0);
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioNome = mb_substr(trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? '')), 0, 120);
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $config = rhConfig($db, $inst, $ctx);
    // Admin da base passa sempre (id/grupo/cSistema reconferidos no
    // banco, ou usuario_admin já reconferido pelo gate da API).
    $ehAdminBase = $usuarioId === 1
        || !empty($body['usuario_admin']) || !empty($query['usuario_admin'])
        || inventarioUsuarioTemPermissao($conn, $usuarioId, 'cSistema');
    $tem = fn(string $codigo): bool => $ehAdminBase
        || inventarioUsuarioTemPermissao($conn, $usuarioId, $codigo);
    $podeVer = $tem('pmRh') || $tem('pmRhGestao') || $tem('pmRhPonto') || $tem('pmRhRelatorios');
    $podeGestao = $tem('pmRhGestao');
    $podePonto = $tem('pmRhPonto') || $podeGestao;
    $podeRelatorios = $tem('pmRhRelatorios');
    $podeExportar = $tem('pmRhExportar');
    // Financeiro (holerite/vale/ficha base) continua sendo do
    // Faturamento: aqui só p/ mostrar/esconder a ação na tela; a
    // delegação reconfere lá dentro.
    $podeFinanceiro = $tem('pmFaturamentoFinanceiro');

    // ---- helpers locais ----
    $texto = fn($v, int $max): string => mb_substr(trim((string)($v ?? '')), 0, $max);
    $dinheiro = function ($v): float {
        if (is_int($v) || is_float($v)) return round((float)$v, 2);
        $s = trim(str_replace(['R$', ' '], '', (string)$v));
        if (str_contains($s, ',') && str_contains($s, '.')) $s = str_replace(['.', ','], ['', '.'], $s);
        elseif (str_contains($s, ',')) $s = str_replace(',', '.', $s);
        return is_numeric($s) ? round((float)$s, 2) : 0.0;
    };
    $dataValida = function ($v): ?string {
        $v = trim((string)($v ?? ''));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return null;
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : null;
    };
    $horaValida = function ($v): ?string {
        $v = trim((string)($v ?? ''));
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
    };
    $competenciaValida = function ($v): ?string {
        $v = trim((string)($v ?? ''));
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? $v : null;
    };
    // Pessoa = ficha do Financeiro (+ usuário vinculado). Nunca
    // devolve salário/documento p/ quem não é gestão/financeiro.
    $funcionarioRow = function (int $fid) use ($conn, $p): ?array {
        if (!$fid) return null;
        return pdvDbOne($conn, "SELECT f.*, u.nome AS usuario_nome, u.email AS usuario_email,
                u.cpf AS usuario_cpf, u.celular AS usuario_celular, u.telefone AS usuario_telefone,
                u.situacao AS usuario_ativo, g.nome AS grupo_nome
            FROM `{$p}faturamento_funcionarios` f
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            LEFT JOIN permissoes g ON g.idPermissao = u.permissoes_id
            WHERE f.id = ? LIMIT 1", [$fid]);
    };
    $funcionarioOut = function (array $r, bool $sensivel) use ($conn, $p): array {
        $ficha = pdvDbOne($conn, "SELECT departamento_id, cargo_id, gestor_funcionario_id,
                nascimento, telefone, email_pessoal, tipo_contrato, jornada_diaria_min,
                entrada_padrao, saida_padrao, intervalo_min, dias_semana,
                (foto IS NOT NULL AND foto <> '') AS tem_foto
            FROM `{$p}rh_ficha` WHERE funcionario_id = ? LIMIT 1", [(int)$r['id']]) ?: [];
        $depto = !empty($ficha['departamento_id'])
            ? pdvDbOne($conn, "SELECT nome FROM `{$p}rh_departamentos` WHERE id = ? LIMIT 1",
                [(int)$ficha['departamento_id']]) : null;
        $cargoRh = !empty($ficha['cargo_id'])
            ? pdvDbOne($conn, "SELECT nome FROM `{$p}rh_cargos` WHERE id = ? LIMIT 1",
                [(int)$ficha['cargo_id']]) : null;
        $out = ['id' => (int)$r['id'],
            'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['nome'],
            'cargo' => (string)($cargoRh['nome'] ?? '') !== '' ? (string)$cargoRh['nome'] : (string)$r['cargo'],
            'cargo_texto' => (string)$r['cargo'],
            'departamento_id' => empty($ficha['departamento_id']) ? null : (int)$ficha['departamento_id'],
            'departamento' => (string)($depto['nome'] ?? ''),
            'cargo_id' => empty($ficha['cargo_id']) ? null : (int)$ficha['cargo_id'],
            'gestor_funcionario_id' => empty($ficha['gestor_funcionario_id']) ? null : (int)$ficha['gestor_funcionario_id'],
            'admissao' => $r['admissao'], 'demissao' => $r['demissao'] ?? null,
            'ativo' => !empty($r['ativo']),
            'usuarios_id' => ($r['usuarios_id'] ?? null) === null ? null : (int)$r['usuarios_id'],
            'usuario' => ($r['usuarios_id'] ?? null) === null ? null : [
                'id' => (int)$r['usuarios_id'], 'nome' => (string)($r['usuario_nome'] ?? ''),
                'email' => (string)($r['usuario_email'] ?? ''),
                'telefone' => trim((string)($r['usuario_celular'] ?? '')) ?: (string)($r['usuario_telefone'] ?? ''),
                'ativo' => !empty($r['usuario_ativo']),
                'grupo_nome' => (string)($r['grupo_nome'] ?? '')],
            'nascimento' => $ficha['nascimento'] ?? null,
            'telefone' => (string)($ficha['telefone'] ?? ''),
            'email_pessoal' => (string)($ficha['email_pessoal'] ?? ''),
            'tipo_contrato' => (string)($ficha['tipo_contrato'] ?? 'clt'),
            'tem_foto' => !empty($ficha['tem_foto'])];
        if ($sensivel) {
            $out += ['documento' => (string)$r['documento'] !== '' ? (string)$r['documento']
                    : (string)($r['usuario_cpf'] ?? ''),
                'salario_base' => round((float)$r['salario_base'], 2),
                'comissao_percentual' => round((float)($r['comissao_percentual'] ?? 0), 2),
                'chave_pagamento' => (string)$r['chave_pagamento'],
                'observacoes' => (string)$r['observacoes']];
        }
        return $out;
    };
    $evento = function (int $fid, string $tipo, string $titulo, string $descricao = '',
            ?string $data = null, string $refTipo = '', ?int $refId = null)
            use ($conn, $p, $usuarioId, $usuarioNome): void {
        pdvDbExec($conn, "INSERT INTO `{$p}rh_eventos`
            (funcionario_id, tipo, titulo, descricao, data_evento, ref_tipo, ref_id,
             usuarios_id, usuario_nome) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$fid, $tipo, mb_substr($titulo, 0, 180), mb_substr($descricao, 0, 500),
             $data ?: date('Y-m-d'), $refTipo, $refId, $usuarioId ?: null, $usuarioNome]);
    };
    // Delega ao Financeiro (ficha base/holerite/vale): mesmo
    // usuário da sessão, slug trocado; permissão reconferida lá.
    $delegarFaturamento = function (string $rotaFat, string $method, array $bodyFat, array $queryFat = [])
            use ($db, $cfg, $ctx, $usuarioId, $usuarioNome, $body): array {
        if (!function_exists('moduleApiFaturamento')) {
            return [502, ['code' => 'BASE_DB_UNREACHABLE',
                'message' => 'Financeiro (Faturamento) não disponível neste Painel: atualize o Painel e tente de novo.']];
        }
        $ctxFat = array_merge($ctx, ['module_slug' => 'mapos-faturamento']);
        $bodyFat = array_merge($bodyFat, ['usuario_id' => $usuarioId,
            'usuario_nome' => $usuarioNome,
            'usuario_admin' => !empty($body['usuario_admin'])]);
        return moduleApiFaturamento($db, $cfg, $ctxFat, $rotaFat, $method, $bodyFat, $queryFat)
            ?? [404, ['code' => 'NOT_FOUND', 'message' => 'Rota do Financeiro não encontrada.']];
    };
    $exportarArquivo = function (string $nomeBase, array $cabecalho, array $linhas, string $formato): array {
        $fmtCel = function ($v): string {
            if (is_float($v) || is_int($v)) return number_format((float)$v, 2, ',', '.');
            return (string)($v ?? '');
        };
        if ($formato === 'xls') {
            $x = fn($v): string => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<?mso-application progid="Excel.Sheet"?>' . "\n"
                . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
                . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Dados"><Table>';
            $out .= '<Row>' . implode('', array_map(
                fn($c) => '<Cell><Data ss:Type="String">' . $x($c) . '</Data></Cell>', $cabecalho)) . '</Row>';
            foreach ($linhas as $linha) {
                $out .= '<Row>';
                foreach ($linha as $v) {
                    $out .= is_int($v) || is_float($v)
                        ? '<Cell><Data ss:Type="Number">' . $x(number_format((float)$v, 2, '.', '')) . '</Data></Cell>'
                        : '<Cell><Data ss:Type="String">' . $x($v ?? '') . '</Data></Cell>';
                }
                $out .= '</Row>';
            }
            $out .= '</Table></Worksheet></Workbook>';
            return ['nome' => $nomeBase . '.xls',
                'mime' => 'application/vnd.ms-excel; charset=utf-8',
                'conteudo_base64' => base64_encode($out)];
        }
        $out = "\xEF\xBB\xBF" . implode(';', array_map(
            fn($c) => str_replace([';', "\r", "\n"], [',', ' ', ' '], (string)$c), $cabecalho)) . "\r\n";
        foreach ($linhas as $linha) {
            $out .= implode(';', array_map(
                fn($v) => str_replace([';', "\r", "\n"], [',', ' ', ' '], $fmtCel($v)), $linha)) . "\r\n";
        }
        return ['nome' => $nomeBase . '.csv', 'mime' => 'text/csv; charset=utf-8',
            'conteudo_base64' => base64_encode($out)];
    };
    // Jornada esperada do dia (ficha ou padrão das configurações);
    // dia fora dos dias da semana = folga esperada (0).
    $jornadaDoDia = function (int $fid, string $data) use ($conn, $p, $config): array {
        $ficha = pdvDbOne($conn, "SELECT jornada_diaria_min, intervalo_min, dias_semana
            FROM `{$p}rh_ficha` WHERE funcionario_id = ? LIMIT 1", [$fid]);
        $jornada = $ficha ? max(0, (int)$ficha['jornada_diaria_min'])
            : (int)round((float)$config['jornada_diaria_horas'] * 60);
        $intervalo = $ficha ? max(0, (int)$ficha['intervalo_min'])
            : (int)$config['intervalo_padrao_min'];
        $diasSemana = array_map('intval', explode(',',
            (string)($ficha['dias_semana'] ?? $config['dias_semana_padrao'])));
        $diaSemana = (int)date('N', strtotime($data)); // 1=seg .. 7=dom
        return ['esperado' => in_array($diaSemana, $diasSemana, true) ? $jornada : 0,
            'intervalo' => $intervalo, 'dia_util' => in_array($diaSemana, $diasSemana, true)];
    };
    // Calcula o dia de ponto e grava (upsert por pessoa/dia) +
    // lançamento do banco de horas do dia (idempotente por ref).
    $gravarPonto = function (int $fid, string $data, string $tipo, array $marcas,
            string $origem, string $obs)
            use ($conn, $p, $config, $jornadaDoDia, $usuarioId, $usuarioNome): array {
        $j = $jornadaDoDia($fid, $data);
        $esperado = $j['esperado'];
        $ts = fn(?string $v): ?int => $v ? strtotime($v) : null;
        $entrada = $ts($marcas['entrada'] ?? null);
        $saidaAlmoco = $ts($marcas['saida_almoco'] ?? null);
        $voltaAlmoco = $ts($marcas['volta_almoco'] ?? null);
        $saida = $ts($marcas['saida'] ?? null);
        $trabalhado = 0;
        if ($tipo === 'normal' && $entrada && $saida && $saida > $entrada) {
            $trabalhado = (int)round(($saida - $entrada) / 60);
            if ($saidaAlmoco && $voltaAlmoco && $voltaAlmoco > $saidaAlmoco) {
                $trabalhado -= (int)round(($voltaAlmoco - $saidaAlmoco) / 60);
            } elseif ($esperado > 0) {
                $trabalhado -= $j['intervalo'];
            }
            $trabalhado = max(0, $trabalhado);
        }
        // Falta desconta o dia; atestado/justificada/folga/férias/
        // feriado não geram saldo negativo.
        $saldo = match ($tipo) {
            'normal' => $trabalhado - $esperado,
            'falta' => -$esperado,
            default => 0,
        };
        if ($tipo === 'normal' && abs($saldo) <= (int)$config['tolerancia_min']) $saldo = 0;
        $fmt = fn(?int $t): ?string => $t ? date('Y-m-d H:i:s', $t) : null;
        pdvDbExec($conn, "INSERT INTO `{$p}rh_ponto`
            (funcionario_id, data, tipo, entrada, saida_almoco, volta_almoco, saida,
             minutos_trabalhados, minutos_esperados, saldo_minutos, origem,
             observacoes, usuarios_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE tipo = VALUES(tipo), entrada = VALUES(entrada),
             saida_almoco = VALUES(saida_almoco), volta_almoco = VALUES(volta_almoco),
             saida = VALUES(saida), minutos_trabalhados = VALUES(minutos_trabalhados),
             minutos_esperados = VALUES(minutos_esperados),
             saldo_minutos = VALUES(saldo_minutos), origem = VALUES(origem),
             observacoes = VALUES(observacoes), usuarios_id = VALUES(usuarios_id),
             usuario_nome = VALUES(usuario_nome)",
            [$fid, $data, $tipo, $fmt($entrada), $fmt($saidaAlmoco), $fmt($voltaAlmoco),
             $fmt($saida), $trabalhado, $esperado, $saldo, $origem,
             mb_substr($obs, 0, 500), $usuarioId ?: null, $usuarioNome]);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}rh_ponto`
            WHERE funcionario_id = ? AND data = ? LIMIT 1", [$fid, $data]);
        // Banco de horas: um lançamento por dia de ponto, refeito a
        // cada ajuste (nunca duplica); saldo 0 apaga o do dia.
        pdvDbExec($conn, "DELETE FROM `{$p}rh_banco_horas`
            WHERE ref_tipo = 'ponto' AND ref_id = ?", [(int)$row['id']]);
        if (!empty($config['banco_horas_ativo']) && $saldo !== 0) {
            pdvDbExec($conn, "INSERT INTO `{$p}rh_banco_horas`
                (funcionario_id, data, minutos, tipo, descricao, ref_tipo, ref_id,
                 competencia, usuarios_id, usuario_nome)
                VALUES (?, ?, ?, 'ponto', ?, 'ponto', ?, ?, ?, ?)",
                [$fid, $data, $saldo,
                 ($saldo > 0 ? 'Hora extra' : 'Atraso/falta') . ' de '
                    . date('d/m/Y', strtotime($data)),
                 (int)$row['id'], substr($data, 0, 7), $usuarioId ?: null, $usuarioNome]);
        }
        return $row;
    };
    $pontoOut = fn(array $r): array => [
        'id' => (int)$r['id'], 'funcionario_id' => (int)$r['funcionario_id'],
        'data' => $r['data'], 'tipo' => (string)$r['tipo'],
        'entrada' => $r['entrada'], 'saida_almoco' => $r['saida_almoco'],
        'volta_almoco' => $r['volta_almoco'], 'saida' => $r['saida'],
        'minutos_trabalhados' => (int)$r['minutos_trabalhados'],
        'minutos_esperados' => (int)$r['minutos_esperados'],
        'saldo_minutos' => (int)$r['saldo_minutos'],
        'origem' => (string)$r['origem'], 'observacoes' => (string)$r['observacoes'],
        'usuario_nome' => (string)$r['usuario_nome']];
    // ---- Submódulo Pro Ponto Eletrônico (helpers) ----
    $meuFuncionario = function () use ($conn, $p, $usuarioId): ?array {
        return $usuarioId ? pdvDbOne($conn,
            "SELECT id FROM `{$p}faturamento_funcionarios`
             WHERE usuarios_id = ? AND ativo = 1 LIMIT 1",
            [$usuarioId]) : null;
    };
    $pontoPro = rhPontoProEstado($db);
    $exigirPontoPro = function () use ($pontoPro, $err) {
        return !empty($pontoPro['ok']) ? null
            : $err((string)$pontoPro['mensagem'], 403);
    };
    // Grava marcação original imutável (NSR = id, hash encadeado).
    $registrarMarcacao = function (int $fid, string $marcacao,
            string $metodo, ?float $similaridade, bool $revisar,
            string $foto, string $fotoMime)
            use ($conn, $p, $usuarioId, $usuarioNome, $body): array {
        $agora = date('Y-m-d H:i:s');
        $ultima = pdvDbOne($conn,
            "SELECT hash FROM `{$p}rh_ponto_marcacoes`
             ORDER BY id DESC LIMIT 1");
        $anterior = (string)($ultima['hash'] ?? '');
        $fotoHash = $foto !== '' ? hash('sha256', $foto) : '';
        $hash = rhPontoHashMarcacao($anterior, $fid, $agora,
            $marcacao, $metodo, $fotoHash);
        $id = pdvDbExec($conn,
            "INSERT INTO `{$p}rh_ponto_marcacoes`
             (funcionario_id, data_hora, marcacao, metodo,
              similaridade, revisar, foto, foto_mime, foto_hash,
              hash, hash_anterior, usuarios_id, usuario_nome,
              dispositivo)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$fid, $agora, $marcacao, $metodo, $similaridade,
             $revisar ? 1 : 0, $foto !== '' ? $foto : null, $fotoMime,
             $fotoHash, $hash, $anterior, $usuarioId ?: null,
             $usuarioNome,
             mb_substr(trim((string)($body['dispositivo'] ?? '')), 0, 180)]);
        return ['id' => $id, 'nsr' => $id, 'data_hora' => $agora,
            'marcacao' => $marcacao, 'metodo' => $metodo,
            'similaridade' => $similaridade, 'revisar' => $revisar,
            'hash' => $hash];
    };
    $marcacaoOut = fn(array $r): array => [
        'id' => (int)$r['id'], 'nsr' => (int)$r['id'],
        'funcionario_id' => (int)$r['funcionario_id'],
        'data_hora' => (string)$r['data_hora'],
        'marcacao' => (string)$r['marcacao'],
        'marcacao_rotulo' => rhPontoRotuloMarcacao((string)$r['marcacao']),
        'metodo' => (string)$r['metodo'],
        'metodo_rotulo' => rhPontoRotuloMetodo((string)$r['metodo']),
        'similaridade' => $r['similaridade'] === null
            ? null : (float)$r['similaridade'],
        'revisar' => !empty($r['revisar']),
        'tem_foto' => !empty($r['foto_hash']),
        'hash' => (string)$r['hash'],
        'usuario_nome' => (string)$r['usuario_nome']];
    // Períodos aquisitivos de férias a partir da admissão (anos
    // completos) + o em curso; saldo por período.
    $feriasSaldos = function (array $func) use ($conn, $p, $config): array {
        $admissao = $func['admissao'] ?? null;
        if (!$admissao) return [];
        $direito = (int)$config['ferias_dias_direito'];
        $programadas = pdvDbAll($conn, "SELECT * FROM `{$p}rh_ferias`
            WHERE funcionario_id = ? AND status IN ('programada','aprovada','gozada')
            ORDER BY inicio", [(int)$func['id']]);
        $periodos = [];
        $inicio = $admissao;
        for ($i = 0; $i < 60; $i++) {
            $fim = date('Y-m-d', strtotime($inicio . ' +1 year -1 day'));
            $concessivoFim = date('Y-m-d', strtotime($fim . ' +1 year'));
            $usados = 0;
            foreach ($programadas as $f) {
                if ((string)$f['aquisitivo_inicio'] === $inicio) {
                    $usados += (int)$f['dias'] + (int)$f['abono_dias'];
                }
            }
            $completo = $fim < date('Y-m-d');
            $periodos[] = ['aquisitivo_inicio' => $inicio, 'aquisitivo_fim' => $fim,
                'concessivo_fim' => $concessivoFim, 'dias_direito' => $direito,
                'dias_usados' => $usados, 'saldo' => max(0, $direito - $usados),
                'completo' => $completo,
                'vencendo' => $completo && ($direito - $usados) > 0
                    && $concessivoFim <= date('Y-m-d', strtotime('+' . (int)$config['ferias_alerta_dias'] . ' days')),
                'vencido' => $completo && ($direito - $usados) > 0 && $concessivoFim < date('Y-m-d')];
            if (!$completo) break;
            $inicio = date('Y-m-d', strtotime($fim . ' +1 day'));
            if ($inicio > date('Y-m-d')) break;
        }
        return $periodos;
    };
    $aniversariantes = function (int $dias) use ($conn, $p): array {
        $rows = pdvDbAll($conn, "SELECT f.id, f.nome, f.cargo, f.usuarios_id,
                u.nome AS usuario_nome, rh.nascimento
            FROM `{$p}faturamento_funcionarios` f
            JOIN `{$p}rh_ficha` rh ON rh.funcionario_id = f.id
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            WHERE f.ativo = 1 AND rh.nascimento IS NOT NULL ORDER BY rh.nascimento");
        $hoje = new DateTimeImmutable('today');
        $lista = [];
        foreach ($rows as $r) {
            $nasc = new DateTimeImmutable((string)$r['nascimento']);
            $prox = $nasc->setDate((int)$hoje->format('Y'), (int)$nasc->format('m'), (int)$nasc->format('d'));
            if ($prox < $hoje) $prox = $prox->modify('+1 year');
            $faltam = (int)$hoje->diff($prox)->days;
            if ($faltam > $dias) continue;
            $lista[] = ['funcionario_id' => (int)$r['id'],
                'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['nome'],
                'cargo' => (string)$r['cargo'], 'nascimento' => (string)$r['nascimento'],
                'proximo' => $prox->format('Y-m-d'), 'faltam_dias' => $faltam,
                'idade' => (int)$prox->format('Y') - (int)$nasc->format('Y')];
        }
        usort($lista, fn($a, $b) => $a['faltam_dias'] <=> $b['faltam_dias']);
        return $lista;
    };

    try {
    ensureRhSchema($conn, $p);
    switch ($route) {
    case 'rh/config': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh). Peça a um administrador para liberar no grupo do usuário.', 403);
        $meu = $usuarioId ? pdvDbOne($conn, "SELECT id, nome FROM `{$p}faturamento_funcionarios`
            WHERE usuarios_id = ? AND ativo = 1 LIMIT 1", [$usuarioId]) : null;
        return [200, ['config' => $config, 'ponto_pro' => $pontoPro,
            'usuario' => ['id' => $usuarioId, 'nome' => $usuarioNome,
                'pode_ver' => $podeVer, 'pode_gestao' => $podeGestao,
                'pode_ponto' => $podePonto, 'pode_relatorios' => $podeRelatorios,
                'pode_exportar' => $podeExportar, 'pode_financeiro' => $podeFinanceiro,
                'admin' => $ehAdminBase,
                'meu_funcionario_id' => $meu ? (int)$meu['id'] : null]]];
    }
    case 'rh/painel': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $meses = max(3, min(24, (int)($query['meses'] ?? 12)));
        $ativos = pdvDbAll($conn, "SELECT f.id, f.nome, f.cargo, f.admissao, f.demissao,
                f.ativo, f.usuarios_id, u.nome AS usuario_nome,
                rh.departamento_id, d.nome AS departamento
            FROM `{$p}faturamento_funcionarios` f
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            LEFT JOIN `{$p}rh_ficha` rh ON rh.funcionario_id = f.id
            LEFT JOIN `{$p}rh_departamentos` d ON d.id = rh.departamento_id
            ORDER BY f.nome");
        $headcount = 0; $porDepartamento = []; $porCargo = [];
        foreach ($ativos as $f) {
            if (empty($f['ativo'])) continue;
            $headcount++;
            $dep = (string)($f['departamento'] ?? '') !== '' ? (string)$f['departamento'] : 'Sem departamento';
            $porDepartamento[$dep] = ($porDepartamento[$dep] ?? 0) + 1;
            $cargo = (string)$f['cargo'] !== '' ? (string)$f['cargo'] : 'Sem cargo';
            $porCargo[$cargo] = ($porCargo[$cargo] ?? 0) + 1;
        }
        // Série mensal: admissões, demissões, headcount no fim do
        // mês, rotatividade e absenteísmo (faltas ÷ dias úteis ×
        // pessoas) — alimenta os gráficos interativos da tela.
        $serie = [];
        for ($i = $meses - 1; $i >= 0; $i--) {
            $ref = strtotime(date('Y-m-01') . " -{$i} months");
            $ini = date('Y-m-01', $ref); $fim = date('Y-m-t', $ref);
            $admissoes = 0; $demissoes = 0; $quadroFim = 0;
            foreach ($ativos as $f) {
                if (!empty($f['admissao']) && $f['admissao'] >= $ini && $f['admissao'] <= $fim) $admissoes++;
                if (!empty($f['demissao']) && $f['demissao'] >= $ini && $f['demissao'] <= $fim) $demissoes++;
                $entrou = empty($f['admissao']) || $f['admissao'] <= $fim;
                $saiu = !empty($f['demissao']) && $f['demissao'] <= $fim;
                if ($entrou && !$saiu && (!empty($f['ativo']) || $saiu === false)) {
                    if (!empty($f['ativo']) || (!empty($f['demissao']) && $f['demissao'] > $fim)) $quadroFim++;
                }
            }
            $faltas = (int)(pdvDbOne($conn, "SELECT COUNT(*) c FROM `{$p}rh_ponto`
                WHERE tipo = 'falta' AND data BETWEEN ? AND ?", [$ini, $fim])['c'] ?? 0);
            $diasUteis = 0;
            for ($d = strtotime($ini); $d <= strtotime($fim); $d += 86400) {
                if ((int)date('N', $d) <= 5) $diasUteis++;
            }
            $baseAbs = max(1, $quadroFim) * max(1, $diasUteis);
            $serie[] = ['mes' => date('Y-m', $ref), 'admissoes' => $admissoes,
                'demissoes' => $demissoes, 'headcount' => $quadroFim,
                'rotatividade_pct' => $quadroFim > 0
                    ? round($demissoes / $quadroFim * 100, 1) : 0.0,
                'faltas' => $faltas,
                'absenteismo_pct' => round($faltas / $baseAbs * 100, 1)];
        }
        // Férias vencendo/vencidas e admissões em andamento.
        $feriasAlerta = [];
        foreach ($ativos as $f) {
            if (empty($f['ativo']) || empty($f['admissao'])) continue;
            foreach ($feriasSaldos($f) as $per) {
                if (!empty($per['vencendo']) || !empty($per['vencido'])) {
                    $feriasAlerta[] = ['funcionario_id' => (int)$f['id'],
                        'nome' => (string)($f['usuario_nome'] ?? '') !== '' ? (string)$f['usuario_nome'] : (string)$f['nome'],
                        'saldo' => $per['saldo'], 'concessivo_fim' => $per['concessivo_fim'],
                        'vencido' => !empty($per['vencido'])];
                }
            }
        }
        usort($feriasAlerta, fn($a, $b) => strcmp($a['concessivo_fim'], $b['concessivo_fim']));
        $admissoesPendentes = (int)(pdvDbOne($conn, "SELECT COUNT(*) c FROM `{$p}rh_admissoes`
            WHERE status = 'em_andamento'")['c'] ?? 0);
        $documentosVencendo = pdvDbAll($conn, "SELECT doc.id, doc.funcionario_id, doc.nome,
                doc.categoria, doc.validade, f.nome AS funcionario_nome, u.nome AS usuario_nome
            FROM `{$p}rh_documentos` doc
            JOIN `{$p}faturamento_funcionarios` f ON f.id = doc.funcionario_id
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            WHERE doc.validade IS NOT NULL
              AND doc.validade <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
            ORDER BY doc.validade LIMIT 20");
        $feriasProximas = pdvDbAll($conn, "SELECT fe.id, fe.funcionario_id, fe.inicio, fe.fim,
                fe.dias, fe.status, f.nome AS funcionario_nome, u.nome AS usuario_nome
            FROM `{$p}rh_ferias` fe
            JOIN `{$p}faturamento_funcionarios` f ON f.id = fe.funcionario_id
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            WHERE fe.status IN ('programada','aprovada') AND fe.fim >= CURDATE()
            ORDER BY fe.inicio LIMIT 20");
        $nomeDe = fn(array $r): string => (string)($r['usuario_nome'] ?? '') !== ''
            ? (string)$r['usuario_nome'] : (string)($r['funcionario_nome'] ?? '');
        return [200, [
            'kpis' => ['headcount' => $headcount,
                'departamentos' => count($porDepartamento),
                'admissoes_em_andamento' => $admissoesPendentes,
                'ferias_vencendo' => count($feriasAlerta),
                'aniversariantes_30d' => count($aniversariantes(30))],
            'serie' => $serie,
            'por_departamento' => array_map(fn($k, $v) => ['nome' => $k, 'total' => $v],
                array_keys($porDepartamento), array_values($porDepartamento)),
            'por_cargo' => array_map(fn($k, $v) => ['nome' => $k, 'total' => $v],
                array_keys($porCargo), array_values($porCargo)),
            'ferias_alerta' => array_slice($feriasAlerta, 0, 20),
            'ferias_proximas' => array_map(fn($r) => ['id' => (int)$r['id'],
                'funcionario_id' => (int)$r['funcionario_id'], 'nome' => $nomeDe($r),
                'inicio' => $r['inicio'], 'fim' => $r['fim'], 'dias' => (int)$r['dias'],
                'status' => (string)$r['status']], $feriasProximas),
            'documentos_vencendo' => $podeGestao ? array_map(fn($r) => [
                'id' => (int)$r['id'], 'funcionario_id' => (int)$r['funcionario_id'],
                'nome' => $nomeDe($r), 'documento' => (string)$r['nome'],
                'categoria' => (string)$r['categoria'], 'validade' => $r['validade']],
                $documentosVencendo) : [],
            'aniversariantes' => $aniversariantes((int)$config['aniversario_alerta_dias'])]];
    }
    case 'rh/funcionarios': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $busca = $texto($query['busca'] ?? '', 100);
        $deptoId = (int)($query['departamento_id'] ?? 0);
        $soAtivos = !isset($query['ativos']) || !empty($query['ativos']);
        $where = []; $params = [];
        if ($soAtivos) $where[] = 'f.ativo = 1';
        if ($deptoId) { $where[] = 'rh.departamento_id = ?'; $params[] = $deptoId; }
        if ($busca !== '') {
            $where[] = '(f.nome LIKE ? OR u.nome LIKE ? OR f.cargo LIKE ?)';
            array_push($params, "%{$busca}%", "%{$busca}%", "%{$busca}%");
        }
        $rows = pdvDbAll($conn, "SELECT f.*, u.nome AS usuario_nome, u.email AS usuario_email,
                u.cpf AS usuario_cpf, u.celular AS usuario_celular,
                u.telefone AS usuario_telefone, u.situacao AS usuario_ativo,
                g.nome AS grupo_nome
            FROM `{$p}faturamento_funcionarios` f
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            LEFT JOIN permissoes g ON g.idPermissao = u.permissoes_id
            LEFT JOIN `{$p}rh_ficha` rh ON rh.funcionario_id = f.id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY f.ativo DESC, COALESCE(u.nome, f.nome) LIMIT 300', $params);
        return [200, ['funcionarios' => array_map(
            fn($r) => $funcionarioOut($r, $podeGestao || $podeFinanceiro), $rows)]];
    }
    case 'rh/funcionario': {
        if (!$podeGestao) return $err('Ficha completa exige RH — gestão (pmRhGestao) ou administrador.', 403);
        $fid = (int)($query['id'] ?? $query['funcionario_id'] ?? 0);
        $func = $funcionarioRow($fid);
        if (!$func) return $err('Funcionário não encontrado.', 404);
        $ficha = pdvDbOne($conn, "SELECT funcionario_id, departamento_id, cargo_id,
                gestor_funcionario_id, nascimento, telefone, email_pessoal, endereco,
                cidade, uf, cep, estado_civil, escolaridade, pis, ctps, rg,
                tipo_contrato, jornada_diaria_min, entrada_padrao, saida_padrao,
                intervalo_min, dias_semana, emergencia_nome, emergencia_telefone,
                banco, agencia, conta, tipo_conta, observacoes,
                (foto IS NOT NULL AND foto <> '') AS tem_foto, foto_mime
            FROM `{$p}rh_ficha` WHERE funcionario_id = ? LIMIT 1", [$fid]);
        $eventos = pdvDbAll($conn, "SELECT id, tipo, titulo, descricao, data_evento,
                ref_tipo, ref_id, usuario_nome, created_at FROM `{$p}rh_eventos`
            WHERE funcionario_id = ? ORDER BY data_evento DESC, id DESC LIMIT 100", [$fid]);
        $banco = (int)(pdvDbOne($conn, "SELECT COALESCE(SUM(minutos),0) s
            FROM `{$p}rh_banco_horas` WHERE funcionario_id = ?", [$fid])['s'] ?? 0);
        $docs = (int)(pdvDbOne($conn, "SELECT COUNT(*) c FROM `{$p}rh_documentos`
            WHERE funcionario_id = ?", [$fid])['c'] ?? 0);
        $beneficios = pdvDbAll($conn, "SELECT bf.id, bf.beneficio_id, b.nome, b.tipo,
                bf.valor, bf.desconto, bf.inicio, bf.fim, bf.ativo
            FROM `{$p}rh_beneficio_funcionario` bf
            JOIN `{$p}rh_beneficios` b ON b.id = bf.beneficio_id
            WHERE bf.funcionario_id = ? ORDER BY bf.ativo DESC, b.nome", [$fid]);
        foreach ($beneficios as &$b) {
            $b['id'] = (int)$b['id']; $b['beneficio_id'] = (int)$b['beneficio_id'];
            $b['valor'] = round((float)$b['valor'], 2);
            $b['desconto'] = round((float)$b['desconto'], 2);
            $b['ativo'] = !empty($b['ativo']);
        }
        unset($b);
        $admissao = pdvDbOne($conn, "SELECT * FROM `{$p}rh_admissoes`
            WHERE funcionario_id = ? ORDER BY id DESC LIMIT 1", [$fid]);
        $admissaoItens = $admissao ? pdvDbAll($conn, "SELECT * FROM `{$p}rh_admissao_itens`
            WHERE admissao_id = ? ORDER BY obrigatorio DESC, id", [(int)$admissao['id']]) : [];
        return [200, ['funcionario' => $funcionarioOut($func, true),
            'ficha' => $ficha, 'eventos' => $eventos,
            'banco_horas_minutos' => $banco, 'documentos_qtd' => $docs,
            'ferias_saldos' => $feriasSaldos($func),
            'beneficios' => $beneficios,
            'admissao' => $admissao, 'admissao_itens' => $admissaoItens]];
    }
    case 'rh/funcionario_salvar': {
        if (!$podeGestao) return $err('Salvar ficha exige RH — gestão (pmRhGestao) ou administrador.', 403);
        $fid = (int)($body['id'] ?? $body['funcionario_id'] ?? 0);
        $avisos = [];
        // Autopreenchimento (regra Edgar): dado que o sistema já tem
        // não se redigita. Vincular usuário preenche nome/CPF/e-mail/
        // telefone vazios; escolher cargo preenche salário de
        // referência e departamento vazios. Valor digitado vence.
        $preenchidos = [];
        $vazio = fn(string $k): bool => !array_key_exists($k, $body)
            || trim((string)$body[$k]) === '' || (string)$body[$k] === '0';
        $uidVinculo = (int)($body['usuarios_id'] ?? 0);
        if ($uidVinculo) {
            $uVinc = pdvDbOne($conn, "SELECT nome, email, cpf, telefone,
                    celular FROM usuarios WHERE idUsuarios = ? LIMIT 1",
                [$uidVinculo]);
            if ($uVinc) {
                $mapa = ['nome' => $uVinc['nome'], 'documento' => $uVinc['cpf'],
                    'email_pessoal' => $uVinc['email'],
                    'telefone' => trim((string)($uVinc['celular'] ?? ''))
                        ?: (string)($uVinc['telefone'] ?? '')];
                foreach ($mapa as $k => $v) {
                    if ($vazio($k) && trim((string)$v) !== '') {
                        $body[$k] = $v; $preenchidos[] = $k;
                    }
                }
            }
        }
        $cargoAutoId = (int)($body['cargo_id'] ?? 0);
        if ($cargoAutoId) {
            $cargoAuto = pdvDbOne($conn, "SELECT nome, departamento_id,
                    salario_referencia FROM `{$p}rh_cargos`
                WHERE id = ? LIMIT 1", [$cargoAutoId]);
            if ($cargoAuto) {
                if ($vazio('cargo') && trim((string)$cargoAuto['nome']) !== '') {
                    $body['cargo'] = $cargoAuto['nome']; $preenchidos[] = 'cargo';
                }
                if ($vazio('salario_base')
                        && (float)($cargoAuto['salario_referencia'] ?? 0) > 0) {
                    $body['salario_base'] = $cargoAuto['salario_referencia'];
                    $preenchidos[] = 'salario_base';
                }
                if ($vazio('departamento_id')
                        && !empty($cargoAuto['departamento_id'])) {
                    $body['departamento_id'] = (int)$cargoAuto['departamento_id'];
                    $preenchidos[] = 'departamento_id';
                }
            }
        }
        if ($preenchidos) {
            $rotulos = ['nome' => 'nome', 'documento' => 'documento',
                'email_pessoal' => 'e-mail', 'telefone' => 'telefone',
                'cargo' => 'cargo', 'salario_base' => 'salário de referência',
                'departamento_id' => 'departamento'];
            $avisos[] = 'Preenchido automaticamente do sistema: '
                . implode(', ', array_map(
                    fn(string $k): string => $rotulos[$k] ?? $k, $preenchidos)) . '.';
        }
        // Ficha base (nome/cargo/admissão/salário/vínculo) é do
        // Financeiro: delega quando o corpo traz esses campos ou é
        // cadastro novo — sem duplicar funcionário.
        $camposBase = ['nome', 'cargo', 'documento', 'admissao', 'demissao',
            'salario_base', 'comissao_percentual', 'chave_pagamento',
            'usuarios_id', 'ativo', 'permissoes_id', 'alterar_login'];
        $temBase = !$fid;
        foreach ($camposBase as $k) if (array_key_exists($k, $body)) $temBase = true;
        if ($temBase) {
            $bodyFat = ['id' => $fid];
            foreach ($camposBase as $k) {
                if (array_key_exists($k, $body)) $bodyFat[$k] = $body[$k];
            }
            if (array_key_exists('observacoes_base', $body)) {
                $bodyFat['observacoes'] = $body['observacoes_base'];
            }
            [$statusFat, $resFat] = $delegarFaturamento(
                'faturamento/funcionario_salvar', 'POST', $bodyFat);
            if ($statusFat >= 400 || empty($resFat['funcionario']['id'])) {
                return [$statusFat >= 400 ? $statusFat : 502, [
                    'code' => (string)($resFat['code'] ?? 'VALIDATION'),
                    'message' => (string)($resFat['message']
                        ?? 'Ficha do funcionário não salva no Financeiro. '
                        . 'Quem cadastra funcionário precisa também do financeiro (pmFaturamentoFinanceiro) ou ser administrador.')]];
            }
            $fid = (int)$resFat['funcionario']['id'];
            $avisos = array_merge($avisos, (array)($resFat['avisos'] ?? []));
        }
        $func = $funcionarioRow($fid);
        if (!$func) return $err('Funcionário não encontrado.', 404);
        $atual = pdvDbOne($conn, "SELECT * FROM `{$p}rh_ficha` WHERE funcionario_id = ? LIMIT 1", [$fid]) ?: [];
        $campo = fn(string $k, int $max) => array_key_exists($k, $body)
            ? $texto($body[$k], $max) : (string)($atual[$k] ?? '');
        $idOuNull = function (string $k) use ($body, $atual): ?int {
            if (!array_key_exists($k, $body)) {
                return empty($atual[$k]) ? null : (int)$atual[$k];
            }
            return (int)$body[$k] ?: null;
        };
        $deptoId = $idOuNull('departamento_id');
        $cargoId = $idOuNull('cargo_id');
        $gestorId = $idOuNull('gestor_funcionario_id');
        if ($deptoId && !pdvDbOne($conn, "SELECT id FROM `{$p}rh_departamentos` WHERE id = ? LIMIT 1", [$deptoId])) {
            return $err('Departamento não encontrado.');
        }
        $cargoRow = $cargoId ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_cargos` WHERE id = ? LIMIT 1", [$cargoId]) : null;
        if ($cargoId && !$cargoRow) return $err('Cargo não encontrado.');
        if ($gestorId === $fid) return $err('A pessoa não pode ser gestora dela mesma.');
        if ($gestorId && !$funcionarioRow($gestorId)) return $err('Gestor não encontrado.');
        // Ciclo de gestão (A→B→A) quebraria o organograma.
        $cursor = $gestorId; $voltas = 0;
        while ($cursor && $voltas++ < 50) {
            if ($cursor === $fid) return $err('Gestor criaria um ciclo no organograma. Escolha outro gestor.');
            $prox = pdvDbOne($conn, "SELECT gestor_funcionario_id FROM `{$p}rh_ficha`
                WHERE funcionario_id = ? LIMIT 1", [$cursor]);
            $cursor = empty($prox['gestor_funcionario_id']) ? null : (int)$prox['gestor_funcionario_id'];
        }
        $nascimento = array_key_exists('nascimento', $body)
            ? $dataValida($body['nascimento'] ?? null) : ($atual['nascimento'] ?? null);
        if (array_key_exists('nascimento', $body) && ($body['nascimento'] ?? '') !== '' && !$nascimento) {
            return $err('Data de nascimento inválida.');
        }
        $tipoContrato = $campo('tipo_contrato', 20) ?: 'clt';
        if (!in_array($tipoContrato, ['clt', 'pj', 'estagio', 'temporario', 'autonomo'], true)) {
            return $err('Tipo de contrato inválido (CLT, PJ, estágio, temporário ou autônomo).');
        }
        $jornadaMin = array_key_exists('jornada_diaria_min', $body)
            ? max(0, min(960, (int)$body['jornada_diaria_min']))
            : (int)($atual['jornada_diaria_min'] ?? (int)round((float)$config['jornada_diaria_horas'] * 60));
        $intervalo = array_key_exists('intervalo_min', $body)
            ? max(0, min(240, (int)$body['intervalo_min']))
            : (int)($atual['intervalo_min'] ?? $config['intervalo_padrao_min']);
        $entradaPadrao = $horaValida($body['entrada_padrao'] ?? null)
            ?: (string)($atual['entrada_padrao'] ?? '08:00');
        $saidaPadrao = $horaValida($body['saida_padrao'] ?? null)
            ?: (string)($atual['saida_padrao'] ?? '17:00');
        $diasSemana = array_key_exists('dias_semana', $body)
            ? implode(',', array_values(array_unique(array_filter(
                array_map('intval', explode(',', (string)$body['dias_semana'])),
                fn($d) => $d >= 1 && $d <= 7))))
            : (string)($atual['dias_semana'] ?? $config['dias_semana_padrao']);
        if ($diasSemana === '') $diasSemana = (string)$config['dias_semana_padrao'];
        pdvDbExec($conn, "INSERT INTO `{$p}rh_ficha`
            (funcionario_id, departamento_id, cargo_id, gestor_funcionario_id, nascimento,
             telefone, email_pessoal, endereco, cidade, uf, cep, estado_civil, escolaridade,
             pis, ctps, rg, tipo_contrato, jornada_diaria_min, entrada_padrao, saida_padrao,
             intervalo_min, dias_semana, emergencia_nome, emergencia_telefone,
             banco, agencia, conta, tipo_conta, observacoes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE departamento_id = VALUES(departamento_id),
             cargo_id = VALUES(cargo_id), gestor_funcionario_id = VALUES(gestor_funcionario_id),
             nascimento = VALUES(nascimento), telefone = VALUES(telefone),
             email_pessoal = VALUES(email_pessoal), endereco = VALUES(endereco),
             cidade = VALUES(cidade), uf = VALUES(uf), cep = VALUES(cep),
             estado_civil = VALUES(estado_civil), escolaridade = VALUES(escolaridade),
             pis = VALUES(pis), ctps = VALUES(ctps), rg = VALUES(rg),
             tipo_contrato = VALUES(tipo_contrato),
             jornada_diaria_min = VALUES(jornada_diaria_min),
             entrada_padrao = VALUES(entrada_padrao), saida_padrao = VALUES(saida_padrao),
             intervalo_min = VALUES(intervalo_min), dias_semana = VALUES(dias_semana),
             emergencia_nome = VALUES(emergencia_nome),
             emergencia_telefone = VALUES(emergencia_telefone), banco = VALUES(banco),
             agencia = VALUES(agencia), conta = VALUES(conta),
             tipo_conta = VALUES(tipo_conta), observacoes = VALUES(observacoes)",
            [$fid, $deptoId, $cargoId, $gestorId, $nascimento,
             $campo('telefone', 30), $campo('email_pessoal', 160), $campo('endereco', 255),
             $campo('cidade', 100), strtoupper($campo('uf', 2)), $campo('cep', 12),
             $campo('estado_civil', 30), $campo('escolaridade', 60), $campo('pis', 20),
             $campo('ctps', 30), $campo('rg', 30), $tipoContrato, $jornadaMin,
             $entradaPadrao, $saidaPadrao, $intervalo, $diasSemana,
             $campo('emergencia_nome', 120), $campo('emergencia_telefone', 30),
             $campo('banco', 60), $campo('agencia', 20), $campo('conta', 30),
             $campo('tipo_conta', 20), $campo('observacoes', 500)]);
        // Linha do tempo: admissão/mudanças relevantes.
        if (!$atual) {
            $evento($fid, 'admissao', 'Admissão registrada',
                $cargoRow ? 'Cargo: ' . $cargoRow['nome'] : '',
                $func['admissao'] ?: date('Y-m-d'));
        } else {
            if ((int)($atual['cargo_id'] ?? 0) !== (int)$cargoId && $cargoRow) {
                $evento($fid, 'mudanca_cargo', 'Mudança de cargo', 'Novo cargo: ' . $cargoRow['nome']);
            }
            if ((int)($atual['departamento_id'] ?? 0) !== (int)$deptoId && $deptoId) {
                $dep = pdvDbOne($conn, "SELECT nome FROM `{$p}rh_departamentos` WHERE id = ? LIMIT 1", [$deptoId]);
                $evento($fid, 'mudanca_departamento', 'Mudança de departamento',
                    'Novo departamento: ' . (string)($dep['nome'] ?? ''));
            }
            if ((int)($atual['gestor_funcionario_id'] ?? 0) !== (int)$gestorId && $gestorId) {
                $gestor = $funcionarioRow($gestorId);
                $evento($fid, 'mudanca_gestor', 'Mudança de gestor',
                    'Novo gestor: ' . (string)($gestor['usuario_nome'] ?? $gestor['nome'] ?? ''));
            }
        }
        $func = $funcionarioRow($fid);
        return [200, ['funcionario' => $funcionarioOut($func, true), 'avisos' => $avisos]];
    }
    case 'rh/funcionario_foto': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $fid = (int)($query['id'] ?? $query['funcionario_id'] ?? 0);
        $row = $fid ? pdvDbOne($conn, "SELECT foto, foto_mime FROM `{$p}rh_ficha`
            WHERE funcionario_id = ? LIMIT 1", [$fid]) : null;
        if (!$row || empty($row['foto'])) return $err('Foto não encontrada.', 404);
        return [200, ['foto' => ['mime' => (string)$row['foto_mime'],
            'conteudo_base64' => base64_encode((string)$row['foto'])]]];
    }
    case 'rh/funcionario_foto_salvar': {
        if (!$podeGestao) return $err('Foto da ficha exige RH — gestão (pmRhGestao).', 403);
        $fid = (int)($body['funcionario_id'] ?? $body['id'] ?? 0);
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        if (!empty($body['remover'])) {
            pdvDbExec($conn, "UPDATE `{$p}rh_ficha` SET foto = NULL, foto_mime = '', foto_hash = ''
                WHERE funcionario_id = ?", [$fid]);
            return [200, ['removida' => true, 'avisos' => []]];
        }
        $conteudo = base64_decode((string)($body['conteudo_base64'] ?? ''), true);
        if ($conteudo === false || $conteudo === '') return $err('Envie a foto (JPG, PNG ou WebP).');
        if (strlen($conteudo) > 2 * 1024 * 1024) return $err('Foto acima de 2 MB. Envie uma menor.');
        $mime = $texto($body['mime'] ?? '', 40);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return $err('Foto deve ser JPG, PNG ou WebP.');
        }
        // Confere a assinatura do arquivo (mime declarado não basta).
        $assinaturaOk = ($mime === 'image/jpeg' && str_starts_with($conteudo, "\xFF\xD8\xFF"))
            || ($mime === 'image/png' && str_starts_with($conteudo, "\x89PNG"))
            || ($mime === 'image/webp' && str_starts_with($conteudo, 'RIFF')
                && substr($conteudo, 8, 4) === 'WEBP');
        if (!$assinaturaOk) return $err('Arquivo não parece ser a imagem informada. Envie a foto de novo.');
        pdvDbExec($conn, "INSERT INTO `{$p}rh_ficha` (funcionario_id, foto, foto_mime, foto_hash)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE foto = VALUES(foto), foto_mime = VALUES(foto_mime),
             foto_hash = VALUES(foto_hash)",
            [$fid, $conteudo, $mime, hash('sha256', $conteudo)]);
        return [200, ['salva' => true, 'avisos' => []]];
    }
    case 'rh/usuarios_vinculo': {
        if (!$podeGestao) return $err('Usuários p/ vínculo exigem RH — gestão (pmRhGestao).', 403);
        // Lista do Financeiro (usuários + quem já é funcionário).
        [$statusFat, $resFat] = $delegarFaturamento('faturamento/usuarios_vinculo', 'GET', [],
            ['busca' => $texto($query['busca'] ?? '', 100),
             'usuario_id' => $usuarioId, 'usuario_nome' => $usuarioNome,
             'usuario_admin' => !empty($query['usuario_admin']) ? 1 : null]);
        return [$statusFat, $resFat];
    }
    case 'rh/departamentos': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $rows = pdvDbAll($conn, "SELECT d.*, f.nome AS responsavel_nome, u.nome AS responsavel_usuario,
                (SELECT COUNT(*) FROM `{$p}rh_ficha` rh
                   JOIN `{$p}faturamento_funcionarios` ff ON ff.id = rh.funcionario_id
                  WHERE rh.departamento_id = d.id AND ff.ativo = 1) AS pessoas
            FROM `{$p}rh_departamentos` d
            LEFT JOIN `{$p}faturamento_funcionarios` f ON f.id = d.responsavel_funcionario_id
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            ORDER BY d.ativo DESC, d.nome");
        return [200, ['departamentos' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'nome' => (string)$r['nome'],
            'responsavel_funcionario_id' => $r['responsavel_funcionario_id'] === null
                ? null : (int)$r['responsavel_funcionario_id'],
            'responsavel_nome' => (string)($r['responsavel_usuario'] ?? '') !== ''
                ? (string)$r['responsavel_usuario'] : (string)($r['responsavel_nome'] ?? ''),
            'pessoas' => (int)$r['pessoas'], 'ativo' => !empty($r['ativo'])], $rows)]];
    }
    case 'rh/departamento_salvar': {
        if (!$podeGestao) return $err('Departamentos exigem RH — gestão (pmRhGestao).', 403);
        $did = (int)($body['id'] ?? 0);
        $atual = $did ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_departamentos` WHERE id = ? LIMIT 1", [$did]) : null;
        if ($did && !$atual) return $err('Departamento não encontrado.', 404);
        $nome = array_key_exists('nome', $body) ? $texto($body['nome'], 120) : (string)($atual['nome'] ?? '');
        if ($nome === '') return $err('Informe o nome do departamento.');
        $outro = pdvDbOne($conn, "SELECT id FROM `{$p}rh_departamentos`
            WHERE nome = ? AND id <> ? LIMIT 1", [$nome, $did]);
        if ($outro) return $err('Já existe departamento com esse nome.', 409);
        $responsavel = array_key_exists('responsavel_funcionario_id', $body)
            ? ((int)$body['responsavel_funcionario_id'] ?: null)
            : ($atual['responsavel_funcionario_id'] ?? null);
        if ($responsavel && !$funcionarioRow((int)$responsavel)) return $err('Responsável não encontrado.');
        $ativo = array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0)
            : (int)($atual['ativo'] ?? 1);
        if ($did) {
            pdvDbExec($conn, "UPDATE `{$p}rh_departamentos`
                SET nome = ?, responsavel_funcionario_id = ?, ativo = ? WHERE id = ?",
                [$nome, $responsavel, $ativo, $did]);
        } else {
            $did = pdvDbExec($conn, "INSERT INTO `{$p}rh_departamentos`
                (nome, responsavel_funcionario_id, ativo) VALUES (?, ?, ?)",
                [$nome, $responsavel, $ativo]);
        }
        return [200, ['departamento' => ['id' => $did, 'nome' => $nome,
            'responsavel_funcionario_id' => $responsavel ? (int)$responsavel : null,
            'ativo' => (bool)$ativo]]];
    }
    case 'rh/cargos': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $rows = pdvDbAll($conn, "SELECT c.*, d.nome AS departamento,
                (SELECT COUNT(*) FROM `{$p}rh_ficha` rh
                   JOIN `{$p}faturamento_funcionarios` ff ON ff.id = rh.funcionario_id
                  WHERE rh.cargo_id = c.id AND ff.ativo = 1) AS pessoas
            FROM `{$p}rh_cargos` c
            LEFT JOIN `{$p}rh_departamentos` d ON d.id = c.departamento_id
            ORDER BY c.ativo DESC, c.nome");
        return [200, ['cargos' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'nome' => (string)$r['nome'],
            'departamento_id' => $r['departamento_id'] === null ? null : (int)$r['departamento_id'],
            'departamento' => (string)($r['departamento'] ?? ''),
            'nivel' => (string)$r['nivel'],
            'salario_referencia' => ($podeGestao || $podeFinanceiro)
                ? round((float)$r['salario_referencia'], 2) : null,
            'descricao' => (string)$r['descricao'], 'pessoas' => (int)$r['pessoas'],
            'ativo' => !empty($r['ativo'])], $rows)]];
    }
    case 'rh/cargo_salvar': {
        if (!$podeGestao) return $err('Cargos exigem RH — gestão (pmRhGestao).', 403);
        $cid = (int)($body['id'] ?? 0);
        $atual = $cid ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_cargos` WHERE id = ? LIMIT 1", [$cid]) : null;
        if ($cid && !$atual) return $err('Cargo não encontrado.', 404);
        $nome = array_key_exists('nome', $body) ? $texto($body['nome'], 120) : (string)($atual['nome'] ?? '');
        if ($nome === '') return $err('Informe o nome do cargo.');
        $outro = pdvDbOne($conn, "SELECT id FROM `{$p}rh_cargos` WHERE nome = ? AND id <> ? LIMIT 1", [$nome, $cid]);
        if ($outro) return $err('Já existe cargo com esse nome.', 409);
        $deptoId = array_key_exists('departamento_id', $body)
            ? ((int)$body['departamento_id'] ?: null) : ($atual['departamento_id'] ?? null);
        if ($deptoId && !pdvDbOne($conn, "SELECT id FROM `{$p}rh_departamentos` WHERE id = ? LIMIT 1", [$deptoId])) {
            return $err('Departamento não encontrado.');
        }
        $salarioRef = array_key_exists('salario_referencia', $body)
            ? max(0, $dinheiro($body['salario_referencia']))
            : (float)($atual['salario_referencia'] ?? 0);
        $nivel = array_key_exists('nivel', $body) ? $texto($body['nivel'], 40) : (string)($atual['nivel'] ?? '');
        $descricao = array_key_exists('descricao', $body)
            ? $texto($body['descricao'], 500) : (string)($atual['descricao'] ?? '');
        $ativo = array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0)
            : (int)($atual['ativo'] ?? 1);
        if ($cid) {
            pdvDbExec($conn, "UPDATE `{$p}rh_cargos` SET nome = ?, departamento_id = ?,
                nivel = ?, salario_referencia = ?, descricao = ?, ativo = ? WHERE id = ?",
                [$nome, $deptoId, $nivel, $salarioRef, $descricao, $ativo, $cid]);
        } else {
            $cid = pdvDbExec($conn, "INSERT INTO `{$p}rh_cargos`
                (nome, departamento_id, nivel, salario_referencia, descricao, ativo)
                VALUES (?, ?, ?, ?, ?, ?)",
                [$nome, $deptoId, $nivel, $salarioRef, $descricao, $ativo]);
        }
        return [200, ['cargo' => ['id' => $cid, 'nome' => $nome,
            'departamento_id' => $deptoId ? (int)$deptoId : null, 'nivel' => $nivel,
            'salario_referencia' => $salarioRef, 'descricao' => $descricao,
            'ativo' => (bool)$ativo]]];
    }

    case 'rh/admissoes': {
        if (!$podeGestao) return $err('Admissões exigem RH — gestão (pmRhGestao).', 403);
        $status = $texto($query['status'] ?? '', 20);
        $where = $status !== '' ? 'WHERE a.status = ?' : '';
        $rows = pdvDbAll($conn, "SELECT a.*, f.nome AS funcionario_nome, f.cargo,
                f.admissao, u.nome AS usuario_nome,
                (SELECT COUNT(*) FROM `{$p}rh_admissao_itens` i WHERE i.admissao_id = a.id) AS itens_total,
                (SELECT COUNT(*) FROM `{$p}rh_admissao_itens` i
                  WHERE i.admissao_id = a.id AND i.status IN ('recebido','dispensado')) AS itens_ok,
                (SELECT COUNT(*) FROM `{$p}rh_admissao_itens` i
                  WHERE i.admissao_id = a.id AND i.obrigatorio = 1 AND i.status = 'pendente') AS obrigatorios_pendentes
            FROM `{$p}rh_admissoes` a
            JOIN `{$p}faturamento_funcionarios` f ON f.id = a.funcionario_id
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            {$where} ORDER BY a.status = 'em_andamento' DESC, a.id DESC LIMIT 100",
            $status !== '' ? [$status] : []);
        $admissoes = [];
        foreach ($rows as $r) {
            $itens = pdvDbAll($conn, "SELECT * FROM `{$p}rh_admissao_itens`
                WHERE admissao_id = ? ORDER BY obrigatorio DESC, id", [(int)$r['id']]);
            $admissoes[] = ['id' => (int)$r['id'],
                'funcionario_id' => (int)$r['funcionario_id'],
                'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['funcionario_nome'],
                'cargo' => (string)$r['cargo'], 'admissao' => $r['admissao'],
                'status' => (string)$r['status'], 'data_prevista' => $r['data_prevista'],
                'observacoes' => (string)$r['observacoes'],
                'itens_total' => (int)$r['itens_total'], 'itens_ok' => (int)$r['itens_ok'],
                'obrigatorios_pendentes' => (int)$r['obrigatorios_pendentes'],
                'itens' => array_map(fn($i) => ['id' => (int)$i['id'],
                    'descricao' => (string)$i['descricao'], 'tipo' => (string)$i['tipo'],
                    'obrigatorio' => !empty($i['obrigatorio']),
                    'status' => (string)$i['status'],
                    'documento_id' => $i['documento_id'] === null ? null : (int)$i['documento_id'],
                    'concluido_em' => $i['concluido_em'],
                    'observacoes' => (string)$i['observacoes']], $itens)];
        }
        return [200, ['admissoes' => $admissoes]];
    }
    case 'rh/admissao_salvar': {
        if (!$podeGestao) return $err('Admissão exige RH — gestão (pmRhGestao).', 403);
        $aid = (int)($body['id'] ?? 0);
        $atual = $aid ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_admissoes` WHERE id = ? LIMIT 1", [$aid]) : null;
        if ($aid && !$atual) return $err('Admissão não encontrada.', 404);
        $fid = (int)($body['funcionario_id'] ?? $atual['funcionario_id'] ?? 0);
        $func = $funcionarioRow($fid);
        if (!$func) return $err('Selecione o funcionário da admissão (cadastre a ficha antes).', 404);
        $status = $texto($body['status'] ?? $atual['status'] ?? 'em_andamento', 20);
        if (!in_array($status, ['em_andamento', 'concluida', 'cancelada'], true)) {
            return $err('Status da admissão inválido.');
        }
        $dataPrevista = array_key_exists('data_prevista', $body)
            ? $dataValida($body['data_prevista'] ?? null) : ($atual['data_prevista'] ?? null);
        $obs = array_key_exists('observacoes', $body)
            ? $texto($body['observacoes'], 500) : (string)($atual['observacoes'] ?? '');
        if (!$aid) {
            $aberta = pdvDbOne($conn, "SELECT id FROM `{$p}rh_admissoes`
                WHERE funcionario_id = ? AND status = 'em_andamento' LIMIT 1", [$fid]);
            if ($aberta) {
                return $err('Já há admissão em andamento para esta pessoa (#'
                    . (int)$aberta['id'] . '): continue nela, sem duplicar.', 409);
            }
            $aid = pdvDbExec($conn, "INSERT INTO `{$p}rh_admissoes`
                (funcionario_id, status, data_prevista, observacoes, usuarios_id, usuario_nome)
                VALUES (?, ?, ?, ?, ?, ?)",
                [$fid, $status, $dataPrevista, $obs, $usuarioId ?: null, $usuarioNome]);
            // Checklist padrão das configurações (+ itens enviados).
            $itens = [];
            foreach (explode(';', (string)$config['checklist_admissao']) as $desc) {
                $desc = trim($desc);
                if ($desc !== '') $itens[] = ['descricao' => $desc, 'tipo' => 'documento', 'obrigatorio' => 1];
            }
            foreach ((array)($body['itens'] ?? []) as $it) {
                if (!is_array($it) || trim((string)($it['descricao'] ?? '')) === '') continue;
                $itens[] = ['descricao' => $texto($it['descricao'], 180),
                    'tipo' => in_array(($it['tipo'] ?? ''), ['documento', 'tarefa', 'exame'], true)
                        ? (string)$it['tipo'] : 'documento',
                    'obrigatorio' => !empty($it['obrigatorio']) ? 1 : 0];
            }
            foreach ($itens as $it) {
                pdvDbExec($conn, "INSERT IGNORE INTO `{$p}rh_admissao_itens`
                    (admissao_id, descricao, tipo, obrigatorio) VALUES (?, ?, ?, ?)",
                    [$aid, $it['descricao'], $it['tipo'], $it['obrigatorio']]);
            }
            $evento($fid, 'admissao', 'Admissão iniciada',
                $dataPrevista ? 'Início previsto: ' . date('d/m/Y', strtotime($dataPrevista)) : '',
                $func['admissao'] ?: date('Y-m-d'), 'admissao', $aid);
        } else {
            if ($status === 'concluida' && ($atual['status'] ?? '') !== 'concluida') {
                $pendentes = (int)(pdvDbOne($conn, "SELECT COUNT(*) c FROM `{$p}rh_admissao_itens`
                    WHERE admissao_id = ? AND obrigatorio = 1 AND status = 'pendente'", [$aid])['c'] ?? 0);
                if ($pendentes > 0 && empty($body['forcar'])) {
                    return $err('Ainda há ' . $pendentes . ' item(ns) obrigatório(s) pendente(s) '
                        . 'na admissão. Receba/dispense ou confirme concluir mesmo assim.', 409);
                }
            }
            pdvDbExec($conn, "UPDATE `{$p}rh_admissoes`
                SET status = ?, data_prevista = ?, observacoes = ? WHERE id = ?",
                [$status, $dataPrevista, $obs, $aid]);
            if ($status === 'concluida' && ($atual['status'] ?? '') !== 'concluida') {
                $evento($fid, 'admissao', 'Admissão concluída', '', null, 'admissao', $aid);
            }
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}rh_admissoes` WHERE id = ? LIMIT 1", [$aid]);
        $itens = pdvDbAll($conn, "SELECT * FROM `{$p}rh_admissao_itens`
            WHERE admissao_id = ? ORDER BY obrigatorio DESC, id", [$aid]);
        return [200, ['admissao' => $row, 'itens' => $itens]];
    }
    case 'rh/admissao_item_salvar': {
        if (!$podeGestao) return $err('Checklist de admissão exige RH — gestão (pmRhGestao).', 403);
        $itemId = (int)($body['id'] ?? $body['item_id'] ?? 0);
        $admissaoId = (int)($body['admissao_id'] ?? 0);
        if ($itemId) {
            $item = pdvDbOne($conn, "SELECT * FROM `{$p}rh_admissao_itens` WHERE id = ? LIMIT 1", [$itemId]);
            if (!$item) return $err('Item do checklist não encontrado.', 404);
            $admissaoId = (int)$item['admissao_id'];
            $status = $texto($body['status'] ?? $item['status'], 20);
            if (!in_array($status, ['pendente', 'recebido', 'dispensado'], true)) {
                return $err('Status do item inválido (pendente, recebido ou dispensado).');
            }
            $documentoId = array_key_exists('documento_id', $body)
                ? ((int)$body['documento_id'] ?: null) : $item['documento_id'];
            $obs = array_key_exists('observacoes', $body)
                ? $texto($body['observacoes'], 300) : (string)$item['observacoes'];
            pdvDbExec($conn, "UPDATE `{$p}rh_admissao_itens`
                SET status = ?, documento_id = ?, observacoes = ?,
                    concluido_em = ? WHERE id = ?",
                [$status, $documentoId, $obs,
                 $status === 'pendente' ? null : date('Y-m-d H:i:s'), $itemId]);
        } else {
            // Item novo no checklist de uma admissão existente.
            $admissao = $admissaoId ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_admissoes`
                WHERE id = ? LIMIT 1", [$admissaoId]) : null;
            if (!$admissao) return $err('Admissão não encontrada.', 404);
            $descricao = $texto($body['descricao'] ?? '', 180);
            if ($descricao === '') return $err('Informe a descrição do item.');
            $tipo = in_array(($body['tipo'] ?? ''), ['documento', 'tarefa', 'exame'], true)
                ? (string)$body['tipo'] : 'documento';
            $ja = pdvDbOne($conn, "SELECT id FROM `{$p}rh_admissao_itens`
                WHERE admissao_id = ? AND descricao = ? LIMIT 1", [$admissaoId, $descricao]);
            if ($ja) return $err('Este item já está no checklist.', 409);
            $itemId = pdvDbExec($conn, "INSERT INTO `{$p}rh_admissao_itens`
                (admissao_id, descricao, tipo, obrigatorio) VALUES (?, ?, ?, ?)",
                [$admissaoId, $descricao, $tipo, !empty($body['obrigatorio']) ? 1 : 0]);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}rh_admissao_itens` WHERE id = ? LIMIT 1", [$itemId]);
        $pendentes = (int)(pdvDbOne($conn, "SELECT COUNT(*) c FROM `{$p}rh_admissao_itens`
            WHERE admissao_id = ? AND obrigatorio = 1 AND status = 'pendente'", [$admissaoId])['c'] ?? 0);
        return [200, ['item' => $row, 'obrigatorios_pendentes' => $pendentes]];
    }
    case 'rh/documentos': {
        if (!$podeGestao) return $err('Documentos do funcionário exigem RH — gestão (pmRhGestao).', 403);
        $fid = (int)($query['funcionario_id'] ?? 0);
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $rows = pdvDbAll($conn, "SELECT id, funcionario_id, categoria, nome, mime, tamanho,
                validade, sensivel, usuario_nome, created_at
            FROM `{$p}rh_documentos` WHERE funcionario_id = ?
            ORDER BY categoria, created_at DESC LIMIT 200", [$fid]);
        return [200, ['documentos' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'funcionario_id' => (int)$r['funcionario_id'],
            'categoria' => (string)$r['categoria'], 'nome' => (string)$r['nome'],
            'mime' => (string)$r['mime'], 'tamanho' => (int)$r['tamanho'],
            'validade' => $r['validade'], 'sensivel' => !empty($r['sensivel']),
            'usuario_nome' => (string)$r['usuario_nome'],
            'created_at' => $r['created_at']], $rows)]];
    }
    case 'rh/documento_salvar': {
        if (!$podeGestao) return $err('Enviar documento exige RH — gestão (pmRhGestao).', 403);
        $fid = (int)($body['funcionario_id'] ?? 0);
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $conteudo = base64_decode((string)($body['conteudo_base64'] ?? ''), true);
        if ($conteudo === false || $conteudo === '') return $err('Envie o arquivo do documento (PDF ou imagem).');
        if (strlen($conteudo) > 5 * 1024 * 1024) return $err('Documento acima de 5 MB. Envie um arquivo menor.');
        $mime = $texto($body['mime'] ?? '', 80);
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
            return $err('Documento deve ser PDF ou imagem (JPG/PNG/WebP).');
        }
        $assinaturaOk = ($mime === 'application/pdf' && str_starts_with($conteudo, '%PDF'))
            || ($mime === 'image/jpeg' && str_starts_with($conteudo, "\xFF\xD8\xFF"))
            || ($mime === 'image/png' && str_starts_with($conteudo, "\x89PNG"))
            || ($mime === 'image/webp' && str_starts_with($conteudo, 'RIFF')
                && substr($conteudo, 8, 4) === 'WEBP');
        if (!$assinaturaOk) return $err('Arquivo não parece ser o documento informado. Envie de novo.');
        $categoria = $texto($body['categoria'] ?? 'outro', 30);
        if (!in_array($categoria, ['contrato', 'documento_pessoal', 'atestado',
                'advertencia', 'ferias', 'exame', 'outro'], true)) {
            $categoria = 'outro';
        }
        $nome = $texto($body['nome'] ?? 'documento', 190) ?: 'documento';
        $validade = $dataValida($body['validade'] ?? null);
        $hash = hash('sha256', $conteudo);
        $ja = pdvDbOne($conn, "SELECT id, nome FROM `{$p}rh_documentos`
            WHERE funcionario_id = ? AND hash = ? LIMIT 1", [$fid, $hash]);
        if ($ja) {
            return [200, ['documento' => ['id' => (int)$ja['id'], 'nome' => (string)$ja['nome']],
                'ja_existia' => true,
                'avisos' => ['Este arquivo já estava nos documentos da pessoa.']]];
        }
        $did = pdvDbExec($conn, "INSERT INTO `{$p}rh_documentos`
            (funcionario_id, categoria, nome, mime, tamanho, hash, conteudo, validade,
             sensivel, usuarios_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$fid, $categoria, $nome, $mime, strlen($conteudo), $hash, $conteudo,
             $validade, !isset($body['sensivel']) || !empty($body['sensivel']) ? 1 : 0,
             $usuarioId ?: null, $usuarioNome]);
        $evento($fid, 'documento', 'Documento anexado', $nome, null, 'documento', $did);
        return [201, ['documento' => ['id' => $did, 'nome' => $nome, 'mime' => $mime,
            'tamanho' => strlen($conteudo), 'categoria' => $categoria,
            'validade' => $validade], 'avisos' => []]];
    }
    case 'rh/documento': {
        if (!$podeGestao) return $err('Baixar documento exige RH — gestão (pmRhGestao).', 403);
        $did = (int)($query['id'] ?? 0);
        $row = $did ? pdvDbOne($conn, "SELECT id, funcionario_id, nome, mime, tamanho, conteudo
            FROM `{$p}rh_documentos` WHERE id = ? LIMIT 1", [$did]) : null;
        if (!$row) return $err('Documento não encontrado.', 404);
        return [200, ['documento' => ['id' => (int)$row['id'],
            'funcionario_id' => (int)$row['funcionario_id'], 'nome' => (string)$row['nome'],
            'mime' => (string)$row['mime'], 'tamanho' => (int)$row['tamanho'],
            'conteudo_base64' => base64_encode((string)$row['conteudo'])]]];
    }
    case 'rh/documento_excluir': {
        if (!$podeGestao) return $err('Excluir documento exige RH — gestão (pmRhGestao).', 403);
        $did = (int)($body['id'] ?? $body['documento_id'] ?? 0);
        $row = $did ? pdvDbOne($conn, "SELECT id, funcionario_id, nome
            FROM `{$p}rh_documentos` WHERE id = ? LIMIT 1", [$did]) : null;
        if (!$row) return $err('Documento não encontrado.', 404);
        pdvDbExec($conn, "DELETE FROM `{$p}rh_documentos` WHERE id = ?", [$did]);
        $evento((int)$row['funcionario_id'], 'documento', 'Documento excluído',
            (string)$row['nome']);
        return [200, ['excluido' => true, 'avisos' => []]];
    }
    case 'rh/ponto': {
        // Espelho do mês (uma pessoa) ou dia de todos. Quem só tem
        // pmRh vê apenas o próprio espelho.
        $fid = (int)($query['funcionario_id'] ?? 0);
        $meu = $usuarioId ? pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_funcionarios`
            WHERE usuarios_id = ? LIMIT 1", [$usuarioId]) : null;
        if (!$podePonto) {
            if (!$podeVer || !$meu || ($fid && $fid !== (int)$meu['id'])) {
                return $err('Ponto de todos exige RH — ponto (pmRhPonto); o seu espelho aparece com pmRh.', 403);
            }
            $fid = (int)$meu['id'];
        }
        if ($fid) {
            $func = $funcionarioRow($fid);
            if (!$func) return $err('Funcionário não encontrado.', 404);
            $competencia = $competenciaValida($query['competencia'] ?? null) ?: date('Y-m');
            $ini = $competencia . '-01'; $fim = date('Y-m-t', strtotime($ini));
            $registros = [];
            foreach (pdvDbAll($conn, "SELECT * FROM `{$p}rh_ponto`
                WHERE funcionario_id = ? AND data BETWEEN ? AND ? ORDER BY data",
                [$fid, $ini, $fim]) as $r) {
                $registros[(string)$r['data']] = $pontoOut($r);
            }
            $dias = []; $totTrab = 0; $totEsp = 0; $totSaldo = 0; $faltas = 0; $atestados = 0;
            for ($d = strtotime($ini); $d <= strtotime($fim); $d += 86400) {
                $data = date('Y-m-d', $d);
                $j = $jornadaDoDia($fid, $data);
                $reg = $registros[$data] ?? null;
                $status = $reg['tipo'] ?? ($j['dia_util']
                    ? ($data < date('Y-m-d') ? 'sem_registro' : 'previsto') : 'folga');
                if ($reg) {
                    $totTrab += $reg['minutos_trabalhados'];
                    $totEsp += $reg['minutos_esperados'];
                    $totSaldo += $reg['saldo_minutos'];
                    if ($reg['tipo'] === 'falta') $faltas++;
                    if ($reg['tipo'] === 'atestado') $atestados++;
                }
                $dias[] = ['data' => $data, 'dia_semana' => (int)date('N', $d),
                    'status' => $status, 'registro' => $reg,
                    'minutos_esperados' => $reg['minutos_esperados'] ?? $j['esperado']];
            }
            $banco = (int)(pdvDbOne($conn, "SELECT COALESCE(SUM(minutos),0) s
                FROM `{$p}rh_banco_horas` WHERE funcionario_id = ?", [$fid])['s'] ?? 0);
            return [200, ['funcionario' => $funcionarioOut($func, false),
                'competencia' => $competencia, 'dias' => $dias,
                'resumo' => ['minutos_trabalhados' => $totTrab,
                    'minutos_esperados' => $totEsp, 'saldo_minutos' => $totSaldo,
                    'faltas' => $faltas, 'atestados' => $atestados,
                    'banco_horas_minutos' => $banco]]];
        }
        $data = $dataValida($query['data'] ?? null) ?: date('Y-m-d');
        $pessoas = pdvDbAll($conn, "SELECT f.id, f.nome, f.cargo, u.nome AS usuario_nome,
                pt.id AS ponto_id, pt.tipo, pt.entrada, pt.saida_almoco, pt.volta_almoco,
                pt.saida, pt.minutos_trabalhados, pt.saldo_minutos
            FROM `{$p}faturamento_funcionarios` f
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            LEFT JOIN `{$p}rh_ponto` pt ON pt.funcionario_id = f.id AND pt.data = ?
            WHERE f.ativo = 1 ORDER BY COALESCE(u.nome, f.nome) LIMIT 300", [$data]);
        return [200, ['data' => $data, 'pessoas' => array_map(fn($r) => [
            'funcionario_id' => (int)$r['id'],
            'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['nome'],
            'cargo' => (string)$r['cargo'],
            'ponto' => $r['ponto_id'] === null ? null : [
                'id' => (int)$r['ponto_id'], 'tipo' => (string)$r['tipo'],
                'entrada' => $r['entrada'], 'saida_almoco' => $r['saida_almoco'],
                'volta_almoco' => $r['volta_almoco'], 'saida' => $r['saida'],
                'minutos_trabalhados' => (int)$r['minutos_trabalhados'],
                'saldo_minutos' => (int)$r['saldo_minutos']]], $pessoas)]];
    }
    case 'rh/ponto_salvar': {
        if (!$podePonto) return $err('Ajustar ponto exige RH — ponto (pmRhPonto) ou gestão.', 403);
        $fid = (int)($body['funcionario_id'] ?? 0);
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $data = $dataValida($body['data'] ?? null);
        if (!$data) return $err('Informe a data do ponto.');
        $tipo = $texto($body['tipo'] ?? 'normal', 24);
        if (!in_array($tipo, ['normal', 'falta', 'falta_justificada', 'atestado',
                'folga', 'ferias', 'feriado'], true)) {
            return $err('Tipo do dia inválido (normal, falta, falta justificada, atestado, folga, férias ou feriado).');
        }
        $marcas = [];
        foreach (['entrada', 'saida_almoco', 'volta_almoco', 'saida'] as $k) {
            $v = trim((string)($body[$k] ?? ''));
            if ($v === '') { $marcas[$k] = null; continue; }
            // Aceita "HH:MM" (do dia) ou datetime completo.
            if ($horaValida($v)) $v = $data . ' ' . $v . ':00';
            elseif (!preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $v)) {
                return $err('Horário inválido em ' . str_replace('_', ' ', $k) . ' (use HH:MM).');
            }
            $marcas[$k] = str_replace('T', ' ', $v);
        }
        if ($tipo === 'normal' && $marcas['entrada'] && $marcas['saida']
            && $marcas['saida'] <= $marcas['entrada']) {
            return $err('Saída não pode ser antes da entrada (turno da noite: informe data e hora completas).');
        }
        $row = $gravarPonto($fid, $data, $tipo, $marcas, 'ajuste',
            $texto($body['observacoes'] ?? '', 500));
        return [200, ['ponto' => $pontoOut($row), 'avisos' => []]];
    }
    case 'rh/ponto_bater': {
        // Bater o próprio ponto: a pessoa é o funcionário vinculado
        // ao usuário logado (pmRh basta; gestão/ponto podem bater
        // por outra pessoa informando funcionario_id).
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $fid = (int)($body['funcionario_id'] ?? 0);
        if (!$fid || !$podePonto) {
            $meu = $usuarioId ? pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_funcionarios`
                WHERE usuarios_id = ? AND ativo = 1 LIMIT 1", [$usuarioId]) : null;
            if (!$meu) {
                return $err('Seu usuário não está vinculado a um funcionário. Peça ao RH para vincular sua ficha.', 403);
            }
            $fid = (int)$meu['id'];
        }
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $agora = date('Y-m-d H:i:s');
        $data = date('Y-m-d');
        $atual = pdvDbOne($conn, "SELECT * FROM `{$p}rh_ponto`
            WHERE funcionario_id = ? AND data = ? LIMIT 1", [$fid, $data]);
        $marcas = ['entrada' => $atual['entrada'] ?? null,
            'saida_almoco' => $atual['saida_almoco'] ?? null,
            'volta_almoco' => $atual['volta_almoco'] ?? null,
            'saida' => $atual['saida'] ?? null];
        $proxima = null;
        foreach (['entrada', 'saida_almoco', 'volta_almoco', 'saida'] as $k) {
            if (empty($marcas[$k])) { $proxima = $k; break; }
        }
        $marcacao = $texto($body['marcacao'] ?? '', 20);
        if ($marcacao !== '' && in_array($marcacao,
                ['entrada', 'saida_almoco', 'volta_almoco', 'saida'], true)) {
            $proxima = $marcacao;
        }
        if (!$proxima) {
            return $err('Ponto de hoje já está completo (entrada, almoço e saída). Ajuste com o RH se precisar.', 409);
        }
        // Submódulo Pro: facial (foto consentida) ou PIN. Sem
        // método informado, vale o login (comportamento anterior).
        $metodo = $texto($body['metodo'] ?? 'login', 24);
        if (!in_array($metodo, ['login', 'facial', 'pin'], true)) {
            return $err('Método inválido (facial, PIN ou login).');
        }
        $similaridade = null; $revisar = false;
        $foto = ''; $fotoMime = ''; $avisos = [];
        if ($metodo !== 'login') {
            if ($falha = $exigirPontoPro()) return $falha;
            $ident = pdvDbOne($conn,
                "SELECT * FROM `{$p}rh_ponto_identidade`
                 WHERE funcionario_id = ? LIMIT 1", [$fid]);
            if ($metodo === 'pin') {
                if (empty($config['ponto_pin_ativo'])) {
                    return $err('PIN desligado nas configurações do RH.', 403);
                }
                if (!$ident || (string)$ident['pin_hash'] === '') {
                    return $err('PIN ainda não definido. Defina seu PIN no Ponto ou use o login.', 403);
                }
                if (!empty($ident['pin_bloqueado_ate'])
                        && (string)$ident['pin_bloqueado_ate'] > $agora) {
                    return $err('PIN bloqueado por tentativas. Tente mais tarde ou fale com o RH.', 429);
                }
                if (!password_verify((string)($body['pin'] ?? ''),
                        (string)$ident['pin_hash'])) {
                    $tent = (int)$ident['pin_tentativas'] + 1;
                    pdvDbExec($conn,
                        "UPDATE `{$p}rh_ponto_identidade`
                         SET pin_tentativas = ?,
                             pin_bloqueado_ate = ? WHERE funcionario_id = ?",
                        [$tent, $tent >= 5
                            ? date('Y-m-d H:i:s', time() + 900) : null, $fid]);
                    return $err('PIN não confere.', 403);
                }
                pdvDbExec($conn,
                    "UPDATE `{$p}rh_ponto_identidade`
                     SET pin_tentativas = 0, pin_bloqueado_ate = NULL
                     WHERE funcionario_id = ?", [$fid]);
            } else { // facial: comparação de fotos consentidas
                if (empty($config['ponto_facial_ativo'])) {
                    return $err('Facial desligado nas configurações. Use o PIN.', 403);
                }
                if (!$ident || empty($ident['consentimento_em'])
                        || !empty($ident['revogado_em'])
                        || empty($ident['foto_ref'])) {
                    return $err('Sem foto de referência consentida. '
                        . 'Cadastre no Ponto (consentimento) ou use o PIN.', 403);
                }
                $foto = base64_decode((string)($body['foto_base64'] ?? ''), true) ?: '';
                [$fotoOk, $fotoMime, $fotoErro] = rhPontoFotoValidar($foto);
                if (!$fotoOk) return $err($fotoErro . ' Ou use o PIN.');
                $similaridade = rhPontoFotoSimilaridade(
                    (string)$ident['foto_ref'], $foto);
                if ($similaridade === null
                        || $similaridade < (float)$config['ponto_facial_limiar']) {
                    // Não bloqueia a marcação (Portaria 671): registra
                    // divergente p/ revisão do RH.
                    $metodo = 'facial_divergente'; $revisar = true;
                    $avisos[] = 'Foto não conferiu com a referência: '
                        . 'marcação registrada e enviada p/ revisão do RH.';
                }
            }
        }
        $marcas[$proxima] = $agora;
        $row = $gravarPonto($fid, $data, 'normal', $marcas, 'batida',
            (string)($atual['observacoes'] ?? ''));
        $marc = $registrarMarcacao($fid, $proxima, $metodo,
            $similaridade, $revisar, $foto, $fotoMime);
        $rotulos = ['entrada' => 'Entrada', 'saida_almoco' => 'Saída p/ almoço',
            'volta_almoco' => 'Volta do almoço', 'saida' => 'Saída'];
        $avisos[] = $rotulos[$proxima] . ' registrada às ' . date('H:i')
            . ' (NSR ' . $marc['nsr'] . ').';
        return [200, ['ponto' => $pontoOut($row), 'marcacao' => $proxima,
            'marcacao_registro' => $marc, 'avisos' => $avisos]];
    }

    case 'rh/ponto_identidade': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $fid = (int)($query['funcionario_id'] ?? 0);
        $meu = $meuFuncionario();
        if (!$podePonto) {
            if (!$meu) return $err('Seu usuário não está vinculado a um funcionário.', 403);
            $fid = (int)$meu['id'];
        } elseif (!$fid && $meu) $fid = (int)$meu['id'];
        if (!$fid || !$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $ident = pdvDbOne($conn,
            "SELECT funcionario_id, foto_ref_mime, foto_ref_hash,
                    consentimento_em, consentimento_versao, revogado_em,
                    (pin_hash <> '') AS tem_pin,
                    (foto_ref IS NOT NULL AND foto_ref <> '') AS tem_foto_ref
             FROM `{$p}rh_ponto_identidade` WHERE funcionario_id = ? LIMIT 1",
            [$fid]);
        return [200, ['funcionario_id' => $fid, 'ponto_pro' => $pontoPro,
            'facial_ativo' => !empty($config['ponto_facial_ativo']),
            'pin_ativo' => !empty($config['ponto_pin_ativo']),
            'tem_foto_ref' => !empty($ident['tem_foto_ref']),
            'consentimento_em' => $ident['consentimento_em'] ?? null,
            'revogado_em' => $ident['revogado_em'] ?? null,
            'tem_pin' => !empty($ident['tem_pin']),
            'consentimento_texto' => 'Autorizo o uso da minha foto '
                . 'somente p/ comparar na hora de bater o ponto '
                . '(sem guardar modelo/template facial). Posso revogar '
                . 'quando quiser: a foto de referência é apagada e '
                . 'passo a usar PIN/login. Fotos de marcação ficam '
                . (int)$config['ponto_foto_retencao_dias']
                . ' dias (configurável) e só RH/gestão vê.',
            'limite' => 'Comparação de fotos, não identificação '
                . 'biométrica certificada; sem REP-P/INPI é controle '
                . 'interno de jornada.']];
    }
    case 'rh/ponto_consentimento': {
        if ($falha = $exigirPontoPro()) return $falha;
        $meu = $meuFuncionario();
        $fid = (int)($body['funcionario_id'] ?? 0);
        if (!$fid || !$podePonto) {
            if (!$meu) return $err('Seu usuário não está vinculado a um funcionário.', 403);
            $fid = (int)$meu['id'];
        }
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $aceitar = !empty($body['aceitar']);
        if ($aceitar) {
            pdvDbExec($conn,
                "INSERT INTO `{$p}rh_ponto_identidade`
                 (funcionario_id, consentimento_em, consentimento_versao, revogado_em)
                 VALUES (?, NOW(), '1', NULL)
                 ON DUPLICATE KEY UPDATE consentimento_em = NOW(),
                    consentimento_versao = '1', revogado_em = NULL",
                [$fid]);
            $evento($fid, 'ponto', 'Consentimento facial aceito',
                'Foto só p/ bater ponto; revogável, sem template.');
            return [200, ['ok' => true, 'avisos' => [
                'Consentimento registrado. Agora cadastre a foto de referência.']]];
        }
        // Revogar apaga a foto de referência na hora (LGPD).
        pdvDbExec($conn,
            "INSERT INTO `{$p}rh_ponto_identidade`
             (funcionario_id, revogado_em) VALUES (?, NOW())
             ON DUPLICATE KEY UPDATE revogado_em = NOW(),
                foto_ref = NULL, foto_ref_mime = '', foto_ref_hash = ''",
            [$fid]);
        $evento($fid, 'ponto', 'Consentimento facial revogado',
            'Foto de referência apagada; usar PIN/login.');
        return [200, ['ok' => true, 'avisos' => [
            'Consentimento revogado e foto de referência apagada. Use PIN ou login.']]];
    }
    case 'rh/ponto_foto_referencia': {
        if ($falha = $exigirPontoPro()) return $falha;
        $meu = $meuFuncionario();
        $fid = (int)($body['funcionario_id'] ?? 0);
        if (!$fid || !$podePonto) {
            if (!$meu) return $err('Seu usuário não está vinculado a um funcionário.', 403);
            $fid = (int)$meu['id'];
        }
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $ident = pdvDbOne($conn,
            "SELECT consentimento_em, revogado_em
             FROM `{$p}rh_ponto_identidade` WHERE funcionario_id = ? LIMIT 1",
            [$fid]);
        if (empty($body['consentimento'])
                && (empty($ident['consentimento_em'])
                    || !empty($ident['revogado_em']))) {
            return $err('Foto de referência exige consentimento específico. '
                . 'Leia e marque o consentimento antes.', 403);
        }
        $foto = base64_decode((string)($body['foto_base64'] ?? ''), true) ?: '';
        [$fotoOk, $fotoMime, $fotoErro] = rhPontoFotoValidar($foto);
        if (!$fotoOk) return $err($fotoErro);
        pdvDbExec($conn,
            "INSERT INTO `{$p}rh_ponto_identidade`
             (funcionario_id, foto_ref, foto_ref_mime, foto_ref_hash,
              consentimento_em, consentimento_versao, revogado_em)
             VALUES (?, ?, ?, ?, NOW(), '1', NULL)
             ON DUPLICATE KEY UPDATE foto_ref = VALUES(foto_ref),
                foto_ref_mime = VALUES(foto_ref_mime),
                foto_ref_hash = VALUES(foto_ref_hash),
                consentimento_em = NOW(), consentimento_versao = '1',
                revogado_em = NULL",
            [$fid, $foto, $fotoMime, hash('sha256', $foto)]);
        return [200, ['ok' => true, 'avisos' => [
            'Foto de referência salva (só p/ bater ponto; sem template facial).']]];
    }
    case 'rh/ponto_pin_definir': {
        if ($falha = $exigirPontoPro()) return $falha;
        $meu = $meuFuncionario();
        $fid = (int)($body['funcionario_id'] ?? 0);
        if (!$fid || !$podePonto) {
            if (!$meu) return $err('Seu usuário não está vinculado a um funcionário.', 403);
            $fid = (int)$meu['id'];
        }
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $pin = (string)($body['pin'] ?? '');
        if (!rhPontoPinValido($pin)) {
            return $err('PIN de 4 a 8 números, sem sequência óbvia (ex.: 1234).');
        }
        pdvDbExec($conn,
            "INSERT INTO `{$p}rh_ponto_identidade`
             (funcionario_id, pin_hash, pin_tentativas, pin_bloqueado_ate)
             VALUES (?, ?, 0, NULL)
             ON DUPLICATE KEY UPDATE pin_hash = VALUES(pin_hash),
                pin_tentativas = 0, pin_bloqueado_ate = NULL",
            [$fid, password_hash($pin, PASSWORD_DEFAULT)]);
        return [200, ['ok' => true, 'avisos' => ['PIN definido.']]];
    }
    case 'rh/ponto_marcacoes': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        // Retenção LGPD: foto da marcação expira; hash/método ficam.
        if ((int)$config['ponto_foto_retencao_dias'] > 0) {
            try {
                pdvDbExec($conn,
                    "UPDATE `{$p}rh_ponto_marcacoes`
                     SET foto = NULL, foto_mime = ''
                     WHERE foto IS NOT NULL AND data_hora < DATE_SUB(NOW(), INTERVAL ? DAY)",
                    [(int)$config['ponto_foto_retencao_dias']]);
            } catch (Throwable $e) {
            }
        }
        $fid = (int)($query['funcionario_id'] ?? 0);
        $meu = $meuFuncionario();
        if (!$podePonto) {
            if (!$meu) return $err('Seu usuário não está vinculado a um funcionário.', 403);
            $fid = (int)$meu['id'];
        }
        $ini = $dataValida($query['inicio'] ?? null)
            ?: date('Y-m-d', strtotime('-2 days'));
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        $sql = "SELECT id, funcionario_id, data_hora, marcacao, metodo,
                    similaridade, revisar, foto_hash, hash, usuario_nome
                FROM `{$p}rh_ponto_marcacoes`
                WHERE data_hora BETWEEN ? AND ?";
        $params = [$ini . ' 00:00:00', $fim . ' 23:59:59'];
        if ($fid) { $sql .= ' AND funcionario_id = ?'; $params[] = $fid; }
        if (!empty($query['revisar'])) $sql .= ' AND revisar = 1';
        $sql .= ' ORDER BY id DESC LIMIT 300';
        $rows = pdvDbAll($conn, $sql, $params);
        return [200, ['marcacoes' => array_map($marcacaoOut, $rows),
            'ponto_pro' => $pontoPro]];
    }
    case 'rh/ponto_comprovante': {
        if ($falha = $exigirPontoPro()) return $falha;
        $id = (int)($query['id'] ?? $query['nsr'] ?? 0);
        $m = $id ? pdvDbOne($conn,
            "SELECT * FROM `{$p}rh_ponto_marcacoes` WHERE id = ? LIMIT 1",
            [$id]) : null;
        if (!$m) return $err('Marcação não encontrada.', 404);
        $meu = $meuFuncionario();
        if (!$podePonto && (!$meu
                || (int)$m['funcionario_id'] !== (int)$meu['id'])) {
            return $err('Comprovante de outra pessoa exige RH — ponto.', 403);
        }
        $func = $funcionarioRow((int)$m['funcionario_id']);
        $dados = [
            'empresa' => (string)$config['ponto_empresa_nome'],
            'empresa_documento' => (string)$config['ponto_empresa_documento'],
            'local' => (string)$config['ponto_local'],
            'funcionario' => (string)($func['usuario_nome'] ?? $func['nome'] ?? ''),
            'documento' => (string)($func['documento'] ?? $func['usuario_cpf'] ?? ''),
            'marcacao' => (string)$m['marcacao'],
            'data_hora_br' => date('d/m/Y H:i:s',
                strtotime((string)$m['data_hora'])),
            'metodo' => (string)$m['metodo'], 'nsr' => (int)$m['id'],
            'hash' => (string)$m['hash'],
            'rep_p_inpi' => (string)$config['ponto_rep_p_inpi']];
        return [200, ['comprovante' => $dados,
            'arquivo' => ['nome' => 'comprovante-ponto-' . (int)$m['id'] . '.html',
                'mime' => 'text/html; charset=utf-8',
                'conteudo_base64' => base64_encode(
                    rhPontoComprovanteHtml($dados))],
            'avisos' => []]];
    }
    case 'rh/ponto_espelho_imprimir': {
        if ($falha = $exigirPontoPro()) return $falha;
        $fid = (int)($query['funcionario_id'] ?? 0);
        $meu = $meuFuncionario();
        if (!$podePonto) {
            if (!$meu) return $err('Seu usuário não está vinculado a um funcionário.', 403);
            $fid = (int)$meu['id'];
        } elseif (!$fid && $meu) $fid = (int)$meu['id'];
        $func = $fid ? $funcionarioRow($fid) : null;
        if (!$func) return $err('Funcionário não encontrado.', 404);
        $competencia = $competenciaValida($query['competencia'] ?? null)
            ?: date('Y-m');
        $ini = $competencia . '-01';
        $fim = date('Y-m-t', strtotime($ini));
        $registros = [];
        foreach (pdvDbAll($conn,
                "SELECT * FROM `{$p}rh_ponto`
                 WHERE funcionario_id = ? AND data BETWEEN ? AND ?
                 ORDER BY data", [$fid, $ini, $fim]) as $r) {
            $registros[(string)$r['data']] = $r;
        }
        $dias = []; $totTrab = 0; $totSaldo = 0; $faltas = 0;
        $hora = static fn($v): string => $v
            ? date('H:i', strtotime((string)$v)) : '—';
        for ($d = strtotime($ini); $d <= strtotime($fim); $d += 86400) {
            $data = date('Y-m-d', $d);
            $reg = $registros[$data] ?? null;
            $j = $jornadaDoDia($fid, $data);
            $tipo = (string)($reg['tipo'] ?? ($j['dia_util']
                ? ($data < date('Y-m-d') ? 'sem_registro' : 'previsto')
                : 'folga'));
            if ($reg) {
                $totTrab += (int)$reg['minutos_trabalhados'];
                $totSaldo += (int)$reg['saldo_minutos'];
                if ($tipo === 'falta') $faltas++;
            }
            $dias[] = ['data_br' => date('d/m/Y', $d), 'tipo' => $tipo,
                'entrada' => $hora($reg['entrada'] ?? null),
                'saida_almoco' => $hora($reg['saida_almoco'] ?? null),
                'volta_almoco' => $hora($reg['volta_almoco'] ?? null),
                'saida' => $hora($reg['saida'] ?? null),
                'trabalhado' => $reg ? rhPontoMinutosTexto(
                    (int)$reg['minutos_trabalhados']) : '',
                'saldo' => $reg ? rhPontoMinutosTexto(
                    (int)$reg['saldo_minutos']) : ''];
        }
        $banco = (int)(pdvDbOne($conn,
            "SELECT COALESCE(SUM(minutos),0) s FROM `{$p}rh_banco_horas`
             WHERE funcionario_id = ?", [$fid])['s'] ?? 0);
        $ficha = pdvDbOne($conn,
            "SELECT jornada_diaria_min, entrada_padrao, saida_padrao
             FROM `{$p}rh_ficha` WHERE funcionario_id = ? LIMIT 1",
            [$fid]) ?: [];
        $dados = [
            'empresa' => (string)$config['ponto_empresa_nome'],
            'funcionario' => (string)($func['usuario_nome'] ?? $func['nome'] ?? ''),
            'cargo' => (string)$func['cargo'],
            'admissao' => $func['admissao']
                ? date('d/m/Y', strtotime((string)$func['admissao'])) : '—',
            'competencia' => date('m/Y', strtotime($ini)),
            'jornada' => rhPontoMinutosTexto((int)($ficha['jornada_diaria_min']
                    ?? round((float)$config['jornada_diaria_horas'] * 60)))
                . ' (' . (string)($ficha['entrada_padrao'] ?? '08:00')
                . '–' . (string)($ficha['saida_padrao'] ?? '17:00') . ')',
            'dias' => $dias,
            'total_trabalhado' => rhPontoMinutosTexto($totTrab),
            'total_saldo' => rhPontoMinutosTexto($totSaldo),
            'faltas' => $faltas,
            'banco_horas' => rhPontoMinutosTexto($banco),
            'rep_p_inpi' => (string)$config['ponto_rep_p_inpi']];
        return [200, ['espelho' => $dados,
            'arquivo' => ['nome' => 'espelho-ponto-' . $competencia . '.html',
                'mime' => 'text/html; charset=utf-8',
                'conteudo_base64' => base64_encode(
                    rhPontoEspelhoHtml($dados))],
            'avisos' => []]];
    }
    case 'rh/ponto_exportar_marcacoes': {
        if (!$podePonto) return $err('Exportar marcações exige RH — ponto.', 403);
        $ini = $dataValida($query['inicio'] ?? null) ?: date('Y-m-01');
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        $rows = pdvDbAll($conn,
            "SELECT m.id, m.data_hora, m.marcacao, m.metodo,
                    m.similaridade, m.revisar, m.hash, m.hash_anterior,
                    f.nome, f.documento
             FROM `{$p}rh_ponto_marcacoes` m
             JOIN `{$p}faturamento_funcionarios` f
               ON f.id = m.funcionario_id
             WHERE m.data_hora BETWEEN ? AND ? ORDER BY m.id ASC
             LIMIT 10000",
            [$ini . ' 00:00:00', $fim . ' 23:59:59']);
        $linhas = array_map(static fn(array $r): array => [
            (int)$r['id'], (string)$r['data_hora'], (string)$r['nome'],
            (string)$r['documento'], (string)$r['marcacao'],
            (string)$r['metodo'],
            $r['similaridade'] === null ? '' : (string)$r['similaridade'],
            !empty($r['revisar']) ? 'sim' : 'nao',
            (string)$r['hash'], (string)$r['hash_anterior']], $rows);
        return [200, ['arquivo' => $exportarArquivo(
            'rh-marcacoes-' . $ini . '-a-' . $fim,
            ['NSR', 'DataHora', 'Funcionario', 'Documento', 'Marcacao',
             'Metodo', 'Similaridade', 'Revisar', 'Hash', 'HashAnterior'],
            $linhas, 'csv'),
            'avisos' => ['Arquivo interno de marcações. Não é o AFD '
                . 'oficial da Portaria 671 (exige REP-P/INPI e '
                . 'assinatura ICP-Brasil).']]];
    }

    case 'rh/banco_horas': {
        $fid = (int)($query['funcionario_id'] ?? 0);
        $meu = $usuarioId ? pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_funcionarios`
            WHERE usuarios_id = ? LIMIT 1", [$usuarioId]) : null;
        if (!$podePonto && (!$meu || ($fid && $fid !== (int)$meu['id']))) {
            return $err('Banco de horas de todos exige RH — ponto (pmRhPonto); o seu aparece com pmRh.', 403);
        }
        if (!$fid && $meu) $fid = (int)$meu['id'];
        if ($fid) {
            if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
            $lancamentos = pdvDbAll($conn, "SELECT * FROM `{$p}rh_banco_horas`
                WHERE funcionario_id = ? ORDER BY data DESC, id DESC LIMIT 200", [$fid]);
            $saldo = (int)(pdvDbOne($conn, "SELECT COALESCE(SUM(minutos),0) s
                FROM `{$p}rh_banco_horas` WHERE funcionario_id = ?", [$fid])['s'] ?? 0);
            return [200, ['funcionario_id' => $fid, 'saldo_minutos' => $saldo,
                'lancamentos' => array_map(fn($r) => ['id' => (int)$r['id'],
                    'data' => $r['data'], 'minutos' => (int)$r['minutos'],
                    'tipo' => (string)$r['tipo'], 'descricao' => (string)$r['descricao'],
                    'competencia' => (string)$r['competencia'],
                    'usuario_nome' => (string)$r['usuario_nome']], $lancamentos)]];
        }
        $rows = pdvDbAll($conn, "SELECT f.id, f.nome, f.cargo, u.nome AS usuario_nome,
                COALESCE(SUM(b.minutos),0) AS saldo
            FROM `{$p}faturamento_funcionarios` f
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            LEFT JOIN `{$p}rh_banco_horas` b ON b.funcionario_id = f.id
            WHERE f.ativo = 1 GROUP BY f.id, f.nome, f.cargo, u.nome
            ORDER BY saldo DESC LIMIT 300");
        return [200, ['saldos' => array_map(fn($r) => [
            'funcionario_id' => (int)$r['id'],
            'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['nome'],
            'cargo' => (string)$r['cargo'], 'saldo_minutos' => (int)$r['saldo']], $rows)]];
    }
    case 'rh/banco_horas_lancar': {
        if (!$podePonto) return $err('Lançar banco de horas exige RH — ponto (pmRhPonto) ou gestão.', 403);
        $fid = (int)($body['funcionario_id'] ?? 0);
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $minutos = (int)($body['minutos'] ?? 0);
        if (isset($body['horas'])) {
            $minutos = (int)round((float)str_replace(',', '.', (string)$body['horas']) * 60);
        }
        if ($minutos === 0 || abs($minutos) > 60 * 24 * 31) {
            return $err('Informe os minutos (positivo = crédito, negativo = débito/compensação).');
        }
        $tipo = $texto($body['tipo'] ?? 'ajuste', 20);
        if (!in_array($tipo, ['credito', 'debito', 'compensacao', 'pagamento', 'ajuste'], true)) {
            return $err('Tipo de lançamento inválido.');
        }
        if (in_array($tipo, ['debito', 'compensacao', 'pagamento'], true) && $minutos > 0) {
            $minutos = -$minutos;
        }
        $data = $dataValida($body['data'] ?? null) ?: date('Y-m-d');
        $descricao = $texto($body['descricao'] ?? '', 300);
        if ($descricao === '') return $err('Descreva o lançamento (ex.: compensação de sábado).');
        $lid = pdvDbExec($conn, "INSERT INTO `{$p}rh_banco_horas`
            (funcionario_id, data, minutos, tipo, descricao, competencia, usuarios_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$fid, $data, $minutos, $tipo, $descricao, substr($data, 0, 7),
             $usuarioId ?: null, $usuarioNome]);
        $saldo = (int)(pdvDbOne($conn, "SELECT COALESCE(SUM(minutos),0) s
            FROM `{$p}rh_banco_horas` WHERE funcionario_id = ?", [$fid])['s'] ?? 0);
        return [201, ['lancamento_id' => $lid, 'saldo_minutos' => $saldo, 'avisos' => []]];
    }
    case 'rh/ausencias': {
        if (!$podePonto) return $err('Ausências exigem RH — ponto (pmRhPonto) ou gestão.', 403);
        $fid = (int)($query['funcionario_id'] ?? 0);
        $where = $fid ? 'WHERE a.funcionario_id = ?' : '';
        $rows = pdvDbAll($conn, "SELECT a.*, f.nome AS funcionario_nome, u.nome AS usuario_nome
            FROM `{$p}rh_ausencias` a
            JOIN `{$p}faturamento_funcionarios` f ON f.id = a.funcionario_id
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            {$where} ORDER BY a.inicio DESC, a.id DESC LIMIT 200",
            $fid ? [$fid] : []);
        return [200, ['ausencias' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'funcionario_id' => (int)$r['funcionario_id'],
            'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['funcionario_nome'],
            'tipo' => (string)$r['tipo'], 'inicio' => $r['inicio'], 'fim' => $r['fim'],
            'motivo' => (string)$r['motivo'],
            'documento_id' => $r['documento_id'] === null ? null : (int)$r['documento_id'],
            'status' => (string)$r['status'], 'observacoes' => (string)$r['observacoes']],
            $rows)]];
    }
    case 'rh/ausencia_salvar': {
        if (!$podePonto) return $err('Registrar ausência exige RH — ponto (pmRhPonto) ou gestão.', 403);
        $aid = (int)($body['id'] ?? 0);
        $atual = $aid ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_ausencias` WHERE id = ? LIMIT 1", [$aid]) : null;
        if ($aid && !$atual) return $err('Ausência não encontrada.', 404);
        $fid = (int)($body['funcionario_id'] ?? $atual['funcionario_id'] ?? 0);
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $tipo = $texto($body['tipo'] ?? $atual['tipo'] ?? 'atestado', 24);
        if (!in_array($tipo, ['atestado', 'falta_justificada', 'licenca', 'afastamento'], true)) {
            return $err('Tipo de ausência inválido (atestado, falta justificada, licença ou afastamento).');
        }
        $inicio = $dataValida($body['inicio'] ?? null) ?: ($atual['inicio'] ?? null);
        $fim = $dataValida($body['fim'] ?? null) ?: ($atual['fim'] ?? $inicio);
        if (!$inicio || !$fim || $fim < $inicio) return $err('Informe início e fim da ausência (fim depois do início).');
        if ((strtotime($fim) - strtotime($inicio)) / 86400 > 366) {
            return $err('Ausência acima de 1 ano: confira as datas.');
        }
        $status = $texto($body['status'] ?? $atual['status'] ?? 'aprovada', 20);
        if (!in_array($status, ['pendente', 'aprovada', 'recusada'], true)) {
            return $err('Status da ausência inválido.');
        }
        $motivo = array_key_exists('motivo', $body) ? $texto($body['motivo'], 300) : (string)($atual['motivo'] ?? '');
        $obs = array_key_exists('observacoes', $body) ? $texto($body['observacoes'], 500) : (string)($atual['observacoes'] ?? '');
        $documentoId = array_key_exists('documento_id', $body)
            ? ((int)$body['documento_id'] ?: null) : ($atual['documento_id'] ?? null);
        if ($aid) {
            pdvDbExec($conn, "UPDATE `{$p}rh_ausencias` SET funcionario_id = ?, tipo = ?,
                inicio = ?, fim = ?, motivo = ?, documento_id = ?, status = ?,
                observacoes = ? WHERE id = ?",
                [$fid, $tipo, $inicio, $fim, $motivo, $documentoId, $status, $obs, $aid]);
        } else {
            $aid = pdvDbExec($conn, "INSERT INTO `{$p}rh_ausencias`
                (funcionario_id, tipo, inicio, fim, motivo, documento_id, status,
                 observacoes, usuarios_id, usuario_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$fid, $tipo, $inicio, $fim, $motivo, $documentoId, $status, $obs,
                 $usuarioId ?: null, $usuarioNome]);
        }
        // Aprovada: marca os dias no espelho de ponto (sem apagar
        // batida existente de dia normal já fechado).
        $diasMarcados = 0;
        if ($status === 'aprovada') {
            $tipoPonto = $tipo === 'atestado' ? 'atestado' : 'falta_justificada';
            for ($d = strtotime($inicio); $d <= strtotime($fim); $d += 86400) {
                $data = date('Y-m-d', $d);
                $existente = pdvDbOne($conn, "SELECT tipo, entrada, saida FROM `{$p}rh_ponto`
                    WHERE funcionario_id = ? AND data = ? LIMIT 1", [$fid, $data]);
                if ($existente && $existente['tipo'] === 'normal'
                    && !empty($existente['entrada']) && !empty($existente['saida'])) {
                    continue;
                }
                $gravarPonto($fid, $data, $tipoPonto,
                    ['entrada' => null, 'saida_almoco' => null,
                     'volta_almoco' => null, 'saida' => null],
                    'ausencia', $motivo);
                $diasMarcados++;
            }
            $evento($fid, 'ausencia', ucfirst(str_replace('_', ' ', $tipo)),
                date('d/m/Y', strtotime($inicio)) . ' a ' . date('d/m/Y', strtotime($fim))
                . ($motivo !== '' ? ' · ' . $motivo : ''), $inicio, 'ausencia', $aid);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}rh_ausencias` WHERE id = ? LIMIT 1", [$aid]);
        return [200, ['ausencia' => $row, 'dias_marcados_ponto' => $diasMarcados, 'avisos' => []]];
    }

    case 'rh/ferias': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $fid = (int)($query['funcionario_id'] ?? 0);
        $meu = $usuarioId ? pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_funcionarios`
            WHERE usuarios_id = ? LIMIT 1", [$usuarioId]) : null;
        if (!$podeGestao && !$podePonto) {
            // pmRh: só as próprias férias + quem está de férias.
            if ($fid && (!$meu || $fid !== (int)$meu['id'])) {
                return $err('Férias de todos exigem RH — gestão (pmRhGestao); as suas aparecem com pmRh.', 403);
            }
            $fid = $meu ? (int)$meu['id'] : 0;
        }
        $where = $fid ? 'WHERE fe.funcionario_id = ?' : '';
        $rows = pdvDbAll($conn, "SELECT fe.*, f.nome AS funcionario_nome, f.cargo,
                u.nome AS usuario_nome
            FROM `{$p}rh_ferias` fe
            JOIN `{$p}faturamento_funcionarios` f ON f.id = fe.funcionario_id
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            {$where} ORDER BY fe.inicio DESC, fe.id DESC LIMIT 200",
            $fid ? [$fid] : []);
        $saldos = [];
        if ($fid) {
            $func = $funcionarioRow($fid);
            if (!$func) return $err('Funcionário não encontrado.', 404);
            $saldos = $feriasSaldos($func);
        } elseif ($podeGestao) {
            // Quadro geral: saldo vencendo de cada pessoa ativa.
            foreach (pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_funcionarios`
                    WHERE ativo = 1 AND admissao IS NOT NULL ORDER BY nome LIMIT 300") as $f) {
                foreach ($feriasSaldos($f) as $per) {
                    if (!empty($per['completo']) && $per['saldo'] > 0) {
                        $saldos[] = ['funcionario_id' => (int)$f['id'], 'nome' => (string)$f['nome']]
                            + $per;
                    }
                }
            }
            usort($saldos, fn($a, $b) => strcmp($a['concessivo_fim'], $b['concessivo_fim']));
        }
        return [200, ['ferias' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'funcionario_id' => (int)$r['funcionario_id'],
            'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['funcionario_nome'],
            'cargo' => (string)$r['cargo'],
            'aquisitivo_inicio' => $r['aquisitivo_inicio'],
            'aquisitivo_fim' => $r['aquisitivo_fim'],
            'dias_direito' => (int)$r['dias_direito'],
            'inicio' => $r['inicio'], 'fim' => $r['fim'], 'dias' => (int)$r['dias'],
            'abono_dias' => (int)$r['abono_dias'], 'status' => (string)$r['status'],
            'observacoes' => (string)$r['observacoes']], $rows),
            'saldos' => $saldos]];
    }
    case 'rh/ferias_salvar': {
        if (!$podeGestao) return $err('Programar férias exige RH — gestão (pmRhGestao).', 403);
        $feriasId = (int)($body['id'] ?? 0);
        $atual = $feriasId ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_ferias` WHERE id = ? LIMIT 1", [$feriasId]) : null;
        if ($feriasId && !$atual) return $err('Férias não encontradas.', 404);
        if ($atual && in_array((string)$atual['status'], ['gozada', 'cancelada'], true)) {
            return $err('Férias já ' . $atual['status'] . ' não se alteram; programe outra.', 409);
        }
        $fid = (int)($body['funcionario_id'] ?? $atual['funcionario_id'] ?? 0);
        $func = $funcionarioRow($fid);
        if (!$func) return $err('Funcionário não encontrado.', 404);
        if (empty($func['admissao'])) {
            return $err('Informe a data de admissão na ficha antes de programar férias (o período aquisitivo sai dela).');
        }
        $inicio = $dataValida($body['inicio'] ?? null) ?: ($atual['inicio'] ?? null);
        $dias = array_key_exists('dias', $body) ? (int)$body['dias'] : (int)($atual['dias'] ?? 0);
        $abono = array_key_exists('abono_dias', $body)
            ? max(0, (int)$body['abono_dias']) : (int)($atual['abono_dias'] ?? 0);
        if (!$inicio) return $err('Informe o início das férias.');
        if ($dias < 1 || $dias > 60) return $err('Informe quantos dias de férias (1 a 60).');
        if ($abono > 10) return $err('Abono (venda de dias) vai até 10 dias.');
        $fim = date('Y-m-d', strtotime($inicio . ' +' . ($dias - 1) . ' days'));
        // Período aquisitivo: o informado ou o completo mais antigo
        // com saldo que cubra dias+abono.
        $aquisitivoInicio = $dataValida($body['aquisitivo_inicio'] ?? null)
            ?: ($atual['aquisitivo_inicio'] ?? null);
        $saldos = $feriasSaldos($func);
        $periodo = null;
        foreach ($saldos as $per) {
            $saldo = $per['saldo'];
            if ($atual && (string)$atual['aquisitivo_inicio'] === $per['aquisitivo_inicio']) {
                $saldo += (int)$atual['dias'] + (int)$atual['abono_dias'];
            }
            if ($aquisitivoInicio) {
                if ($per['aquisitivo_inicio'] === $aquisitivoInicio) {
                    $periodo = $per + ['saldo_disponivel' => $saldo];
                    break;
                }
            } elseif (!empty($per['completo']) && $saldo >= $dias + $abono) {
                $periodo = $per + ['saldo_disponivel' => $saldo];
                break;
            }
        }
        if (!$periodo) {
            return $err($aquisitivoInicio
                ? 'Período aquisitivo não encontrado para esta pessoa (confira a admissão).'
                : 'Sem saldo de férias em período completo para ' . ($dias + $abono)
                    . ' dia(s). Confira admissão e férias já programadas.', 409);
        }
        if ($dias + $abono > $periodo['saldo_disponivel']) {
            return $err('Saldo do período é ' . $periodo['saldo_disponivel']
                . ' dia(s); férias + abono somam ' . ($dias + $abono) . '.', 409);
        }
        $sobrepoe = pdvDbOne($conn, "SELECT id, inicio, fim FROM `{$p}rh_ferias`
            WHERE funcionario_id = ? AND id <> ?
              AND status IN ('programada','aprovada','gozada')
              AND inicio <= ? AND fim >= ? LIMIT 1",
            [$fid, $feriasId, $fim, $inicio]);
        if ($sobrepoe) {
            return $err('Já há férias de ' . date('d/m/Y', strtotime((string)$sobrepoe['inicio']))
                . ' a ' . date('d/m/Y', strtotime((string)$sobrepoe['fim']))
                . ' neste período.', 409);
        }
        $status = $texto($body['status'] ?? $atual['status'] ?? 'programada', 20);
        if (!in_array($status, ['programada', 'aprovada'], true)) $status = 'programada';
        $obs = array_key_exists('observacoes', $body)
            ? $texto($body['observacoes'], 500) : (string)($atual['observacoes'] ?? '');
        if ($feriasId) {
            pdvDbExec($conn, "UPDATE `{$p}rh_ferias` SET funcionario_id = ?,
                aquisitivo_inicio = ?, aquisitivo_fim = ?, dias_direito = ?,
                inicio = ?, fim = ?, dias = ?, abono_dias = ?, status = ?,
                observacoes = ? WHERE id = ?",
                [$fid, $periodo['aquisitivo_inicio'], $periodo['aquisitivo_fim'],
                 $periodo['dias_direito'], $inicio, $fim, $dias, $abono, $status, $obs,
                 $feriasId]);
        } else {
            $feriasId = pdvDbExec($conn, "INSERT INTO `{$p}rh_ferias`
                (funcionario_id, aquisitivo_inicio, aquisitivo_fim, dias_direito,
                 inicio, fim, dias, abono_dias, status, observacoes, usuarios_id, usuario_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$fid, $periodo['aquisitivo_inicio'], $periodo['aquisitivo_fim'],
                 $periodo['dias_direito'], $inicio, $fim, $dias, $abono, $status, $obs,
                 $usuarioId ?: null, $usuarioNome]);
            $evento($fid, 'ferias', 'Férias programadas',
                $dias . ' dia(s) de ' . date('d/m/Y', strtotime($inicio))
                . ' a ' . date('d/m/Y', strtotime($fim))
                . ($abono ? ' + ' . $abono . ' de abono' : ''),
                $inicio, 'ferias', $feriasId);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}rh_ferias` WHERE id = ? LIMIT 1", [$feriasId]);
        return [200, ['ferias' => $row, 'saldos' => $feriasSaldos($func), 'avisos' => []]];
    }
    case 'rh/ferias_status': {
        if (!$podeGestao) return $err('Mudar status das férias exige RH — gestão (pmRhGestao).', 403);
        $feriasId = (int)($body['id'] ?? $body['ferias_id'] ?? 0);
        $row = $feriasId ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_ferias` WHERE id = ? LIMIT 1", [$feriasId]) : null;
        if (!$row) return $err('Férias não encontradas.', 404);
        $status = $texto($body['status'] ?? '', 20);
        if (!in_array($status, ['programada', 'aprovada', 'gozada', 'cancelada'], true)) {
            return $err('Status inválido (programada, aprovada, gozada ou cancelada).');
        }
        if ((string)$row['status'] === 'gozada' && $status !== 'gozada') {
            return $err('Férias gozadas não voltam de status.', 409);
        }
        pdvDbExec($conn, "UPDATE `{$p}rh_ferias` SET status = ? WHERE id = ?", [$status, $feriasId]);
        if ($status === 'aprovada' || $status === 'gozada') {
            // Marca os dias no espelho de ponto como férias.
            for ($d = strtotime((string)$row['inicio']); $d <= strtotime((string)$row['fim']); $d += 86400) {
                $data = date('Y-m-d', $d);
                $existente = pdvDbOne($conn, "SELECT tipo, entrada, saida FROM `{$p}rh_ponto`
                    WHERE funcionario_id = ? AND data = ? LIMIT 1",
                    [(int)$row['funcionario_id'], $data]);
                if ($existente && $existente['tipo'] === 'normal'
                    && !empty($existente['entrada']) && !empty($existente['saida'])) continue;
                $gravarPonto((int)$row['funcionario_id'], $data, 'ferias',
                    ['entrada' => null, 'saida_almoco' => null,
                     'volta_almoco' => null, 'saida' => null], 'ferias', '');
            }
        }
        $evento((int)$row['funcionario_id'], 'ferias', 'Férias ' . $status,
            date('d/m/Y', strtotime((string)$row['inicio'])) . ' a '
            . date('d/m/Y', strtotime((string)$row['fim'])),
            (string)$row['inicio'], 'ferias', $feriasId);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}rh_ferias` WHERE id = ? LIMIT 1", [$feriasId]);
        return [200, ['ferias' => $row, 'avisos' => []]];
    }
    case 'rh/ocorrencias': {
        if (!$podeGestao) return $err('Advertências/suspensões exigem RH — gestão (pmRhGestao).', 403);
        $fid = (int)($query['funcionario_id'] ?? 0);
        $where = $fid ? 'WHERE o.funcionario_id = ?' : '';
        $rows = pdvDbAll($conn, "SELECT o.*, f.nome AS funcionario_nome, u.nome AS usuario_nome
            FROM `{$p}rh_ocorrencias` o
            JOIN `{$p}faturamento_funcionarios` f ON f.id = o.funcionario_id
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            {$where} ORDER BY o.data DESC, o.id DESC LIMIT 200", $fid ? [$fid] : []);
        return [200, ['ocorrencias' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'funcionario_id' => (int)$r['funcionario_id'],
            'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['funcionario_nome'],
            'tipo' => (string)$r['tipo'], 'data' => $r['data'],
            'dias_suspensao' => (int)$r['dias_suspensao'],
            'motivo' => (string)$r['motivo'], 'descricao' => (string)($r['descricao'] ?? ''),
            'documento_id' => $r['documento_id'] === null ? null : (int)$r['documento_id'],
            'ciencia_em' => $r['ciencia_em'], 'status' => (string)$r['status'],
            'usuario_nome' => (string)$r['usuario_nome']], $rows)]];
    }
    case 'rh/ocorrencia_salvar': {
        if (!$podeGestao) return $err('Registrar advertência/suspensão exige RH — gestão (pmRhGestao).', 403);
        $oid = (int)($body['id'] ?? 0);
        $atual = $oid ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_ocorrencias` WHERE id = ? LIMIT 1", [$oid]) : null;
        if ($oid && !$atual) return $err('Ocorrência não encontrada.', 404);
        $fid = (int)($body['funcionario_id'] ?? $atual['funcionario_id'] ?? 0);
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        $tipo = $texto($body['tipo'] ?? $atual['tipo'] ?? 'advertencia_escrita', 24);
        if (!in_array($tipo, ['advertencia_verbal', 'advertencia_escrita',
                'suspensao', 'reconhecimento'], true)) {
            return $err('Tipo inválido (advertência verbal/escrita, suspensão ou reconhecimento).');
        }
        $data = $dataValida($body['data'] ?? null) ?: ($atual['data'] ?? date('Y-m-d'));
        $diasSuspensao = $tipo === 'suspensao'
            ? max(1, min(30, (int)($body['dias_suspensao'] ?? $atual['dias_suspensao'] ?? 1))) : 0;
        $motivo = array_key_exists('motivo', $body) ? $texto($body['motivo'], 300) : (string)($atual['motivo'] ?? '');
        if ($motivo === '') return $err('Informe o motivo.');
        $descricao = array_key_exists('descricao', $body)
            ? $texto($body['descricao'], 4000) : (string)($atual['descricao'] ?? '');
        $status = $texto($body['status'] ?? $atual['status'] ?? 'ativa', 20);
        if (!in_array($status, ['ativa', 'cancelada'], true)) $status = 'ativa';
        $ciencia = !empty($body['ciencia']) ? date('Y-m-d H:i:s') : ($atual['ciencia_em'] ?? null);
        $documentoId = array_key_exists('documento_id', $body)
            ? ((int)$body['documento_id'] ?: null) : ($atual['documento_id'] ?? null);
        if ($oid) {
            pdvDbExec($conn, "UPDATE `{$p}rh_ocorrencias` SET funcionario_id = ?, tipo = ?,
                data = ?, dias_suspensao = ?, motivo = ?, descricao = ?, documento_id = ?,
                ciencia_em = ?, status = ? WHERE id = ?",
                [$fid, $tipo, $data, $diasSuspensao, $motivo, $descricao, $documentoId,
                 $ciencia, $status, $oid]);
        } else {
            $oid = pdvDbExec($conn, "INSERT INTO `{$p}rh_ocorrencias`
                (funcionario_id, tipo, data, dias_suspensao, motivo, descricao,
                 documento_id, ciencia_em, status, usuarios_id, usuario_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$fid, $tipo, $data, $diasSuspensao, $motivo, $descricao, $documentoId,
                 $ciencia, $status, $usuarioId ?: null, $usuarioNome]);
            $rotulo = ['advertencia_verbal' => 'Advertência verbal',
                'advertencia_escrita' => 'Advertência escrita',
                'suspensao' => 'Suspensão de ' . $diasSuspensao . ' dia(s)',
                'reconhecimento' => 'Reconhecimento'][$tipo];
            $evento($fid, $tipo === 'reconhecimento' ? 'reconhecimento' : 'ocorrencia',
                $rotulo, $motivo, $data, 'ocorrencia', $oid);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}rh_ocorrencias` WHERE id = ? LIMIT 1", [$oid]);
        return [200, ['ocorrencia' => $row, 'avisos' => []]];
    }
    case 'rh/beneficios': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $catalogo = pdvDbAll($conn, "SELECT b.*,
                (SELECT COUNT(*) FROM `{$p}rh_beneficio_funcionario` bf
                  WHERE bf.beneficio_id = b.id AND bf.ativo = 1) AS pessoas
            FROM `{$p}rh_beneficios` b ORDER BY b.ativo DESC, b.nome");
        $fid = (int)($query['funcionario_id'] ?? 0);
        $vinculos = [];
        if ($fid) {
            if (!$podeGestao && !$podePonto) {
                $meu = $usuarioId ? pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_funcionarios`
                    WHERE usuarios_id = ? LIMIT 1", [$usuarioId]) : null;
                if (!$meu || $fid !== (int)$meu['id']) {
                    return $err('Benefícios de outra pessoa exigem RH — gestão (pmRhGestao).', 403);
                }
            }
            $vinculos = pdvDbAll($conn, "SELECT bf.*, b.nome, b.tipo
                FROM `{$p}rh_beneficio_funcionario` bf
                JOIN `{$p}rh_beneficios` b ON b.id = bf.beneficio_id
                WHERE bf.funcionario_id = ? ORDER BY bf.ativo DESC, b.nome", [$fid]);
        }
        $outVinculo = fn($r) => ['id' => (int)$r['id'],
            'funcionario_id' => (int)$r['funcionario_id'],
            'beneficio_id' => (int)$r['beneficio_id'], 'nome' => (string)$r['nome'],
            'tipo' => (string)$r['tipo'], 'valor' => round((float)$r['valor'], 2),
            'desconto' => round((float)$r['desconto'], 2),
            'inicio' => $r['inicio'], 'fim' => $r['fim'],
            'ativo' => !empty($r['ativo']), 'observacoes' => (string)$r['observacoes']];
        return [200, ['beneficios' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'nome' => (string)$r['nome'], 'tipo' => (string)$r['tipo'],
            'valor_padrao' => round((float)$r['valor_padrao'], 2),
            'desconto_percentual' => round((float)$r['desconto_percentual'], 2),
            'desconto_valor_padrao' => round((float)$r['desconto_valor_padrao'], 2),
            'descricao' => (string)$r['descricao'], 'pessoas' => (int)$r['pessoas'],
            'ativo' => !empty($r['ativo'])], $catalogo),
            'vinculos' => array_map($outVinculo, $vinculos)]];
    }
    case 'rh/beneficio_salvar': {
        if (!$podeGestao) return $err('Benefícios exigem RH — gestão (pmRhGestao).', 403);
        $bid = (int)($body['id'] ?? 0);
        $atual = $bid ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_beneficios` WHERE id = ? LIMIT 1", [$bid]) : null;
        if ($bid && !$atual) return $err('Benefício não encontrado.', 404);
        $nome = array_key_exists('nome', $body) ? $texto($body['nome'], 120) : (string)($atual['nome'] ?? '');
        if ($nome === '') return $err('Informe o nome do benefício (ex.: Vale-transporte).');
        $outro = pdvDbOne($conn, "SELECT id FROM `{$p}rh_beneficios` WHERE nome = ? AND id <> ? LIMIT 1", [$nome, $bid]);
        if ($outro) return $err('Já existe benefício com esse nome.', 409);
        $tipo = $texto($body['tipo'] ?? $atual['tipo'] ?? 'outro', 30);
        if (!in_array($tipo, ['vale_transporte', 'vale_refeicao', 'vale_alimentacao',
                'plano_saude', 'vale', 'adiantamento', 'outro'], true)) {
            $tipo = 'outro';
        }
        $valorPadrao = array_key_exists('valor_padrao', $body)
            ? max(0, $dinheiro($body['valor_padrao'])) : (float)($atual['valor_padrao'] ?? 0);
        $descPct = array_key_exists('desconto_percentual', $body)
            ? max(0, min(100, (float)str_replace(',', '.', (string)$body['desconto_percentual'])))
            : (float)($atual['desconto_percentual'] ?? 0);
        $descValor = array_key_exists('desconto_valor_padrao', $body)
            ? max(0, $dinheiro($body['desconto_valor_padrao']))
            : (float)($atual['desconto_valor_padrao'] ?? 0);
        $descricao = array_key_exists('descricao', $body)
            ? $texto($body['descricao'], 300) : (string)($atual['descricao'] ?? '');
        $ativo = array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0)
            : (int)($atual['ativo'] ?? 1);
        if ($bid) {
            pdvDbExec($conn, "UPDATE `{$p}rh_beneficios` SET nome = ?, tipo = ?,
                valor_padrao = ?, desconto_percentual = ?, desconto_valor_padrao = ?,
                descricao = ?, ativo = ? WHERE id = ?",
                [$nome, $tipo, $valorPadrao, $descPct, $descValor, $descricao, $ativo, $bid]);
        } else {
            $bid = pdvDbExec($conn, "INSERT INTO `{$p}rh_beneficios`
                (nome, tipo, valor_padrao, desconto_percentual, desconto_valor_padrao,
                 descricao, ativo) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$nome, $tipo, $valorPadrao, $descPct, $descValor, $descricao, $ativo]);
        }
        return [200, ['beneficio' => ['id' => $bid, 'nome' => $nome, 'tipo' => $tipo,
            'valor_padrao' => $valorPadrao, 'desconto_percentual' => $descPct,
            'desconto_valor_padrao' => $descValor, 'descricao' => $descricao,
            'ativo' => (bool)$ativo]]];
    }
    case 'rh/beneficio_vincular': {
        if (!$podeGestao) return $err('Vincular benefício exige RH — gestão (pmRhGestao).', 403);
        $vid = (int)($body['id'] ?? 0);
        $atual = $vid ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_beneficio_funcionario` WHERE id = ? LIMIT 1", [$vid]) : null;
        if ($vid && !$atual) return $err('Vínculo de benefício não encontrado.', 404);
        $fid = (int)($body['funcionario_id'] ?? $atual['funcionario_id'] ?? 0);
        $func = $funcionarioRow($fid);
        if (!$func) return $err('Funcionário não encontrado.', 404);
        $bid = (int)($body['beneficio_id'] ?? $atual['beneficio_id'] ?? 0);
        $beneficio = $bid ? pdvDbOne($conn, "SELECT * FROM `{$p}rh_beneficios` WHERE id = ? LIMIT 1", [$bid]) : null;
        if (!$beneficio) return $err('Benefício não encontrado.', 404);
        $valor = array_key_exists('valor', $body)
            ? max(0, $dinheiro($body['valor']))
            : (float)($atual['valor'] ?? $beneficio['valor_padrao']);
        // Desconto: informado, ou % do salário, ou valor padrão.
        if (array_key_exists('desconto', $body)) {
            $desconto = max(0, $dinheiro($body['desconto']));
        } elseif ($atual) {
            $desconto = (float)$atual['desconto'];
        } elseif ((float)$beneficio['desconto_percentual'] > 0) {
            $desconto = round((float)$func['salario_base']
                * (float)$beneficio['desconto_percentual'] / 100, 2);
        } else {
            $desconto = (float)$beneficio['desconto_valor_padrao'];
        }
        $inicio = $dataValida($body['inicio'] ?? null) ?: ($atual['inicio'] ?? date('Y-m-d'));
        $fim = array_key_exists('fim', $body)
            ? $dataValida($body['fim'] ?? null) : ($atual['fim'] ?? null);
        if ($fim && $fim < $inicio) return $err('Fim do benefício antes do início.');
        $ativo = array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0)
            : (int)($atual['ativo'] ?? 1);
        $obs = array_key_exists('observacoes', $body)
            ? $texto($body['observacoes'], 300) : (string)($atual['observacoes'] ?? '');
        if ($vid) {
            pdvDbExec($conn, "UPDATE `{$p}rh_beneficio_funcionario`
                SET funcionario_id = ?, beneficio_id = ?, valor = ?, desconto = ?,
                    inicio = ?, fim = ?, ativo = ?, observacoes = ? WHERE id = ?",
                [$fid, $bid, $valor, $desconto, $inicio, $fim, $ativo, $obs, $vid]);
        } else {
            $ja = pdvDbOne($conn, "SELECT id FROM `{$p}rh_beneficio_funcionario`
                WHERE funcionario_id = ? AND beneficio_id = ? AND inicio = ? LIMIT 1",
                [$fid, $bid, $inicio]);
            if ($ja) return $err('Este benefício já está vinculado desde essa data.', 409);
            $vid = pdvDbExec($conn, "INSERT INTO `{$p}rh_beneficio_funcionario`
                (funcionario_id, beneficio_id, valor, desconto, inicio, fim, ativo, observacoes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$fid, $bid, $valor, $desconto, $inicio, $fim, $ativo, $obs]);
            $evento($fid, 'beneficio', 'Benefício vinculado',
                (string)$beneficio['nome'] . ' · R$ ' . number_format($valor, 2, ',', '.')
                . ($desconto > 0 ? ' · desconto R$ ' . number_format($desconto, 2, ',', '.') : ''),
                $inicio, 'beneficio', $vid);
        }
        $row = pdvDbOne($conn, "SELECT bf.*, b.nome, b.tipo
            FROM `{$p}rh_beneficio_funcionario` bf
            JOIN `{$p}rh_beneficios` b ON b.id = bf.beneficio_id WHERE bf.id = ? LIMIT 1", [$vid]);
        return [200, ['vinculo' => $row, 'avisos' => []]];
    }
    case 'rh/aniversariantes': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $dias = max(1, min(366, (int)($query['dias'] ?? $config['aniversario_alerta_dias'])));
        return [200, ['dias' => $dias, 'aniversariantes' => $aniversariantes($dias)]];
    }
    case 'rh/organograma': {
        if (!$podeVer) return $err('Sem permissão para RH (pmRh).', 403);
        $rows = pdvDbAll($conn, "SELECT f.id, f.nome, f.cargo, u.nome AS usuario_nome,
                rh.departamento_id, d.nome AS departamento, rh.cargo_id,
                c.nome AS cargo_rh, rh.gestor_funcionario_id,
                (rh.foto IS NOT NULL AND rh.foto <> '') AS tem_foto
            FROM `{$p}faturamento_funcionarios` f
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            LEFT JOIN `{$p}rh_ficha` rh ON rh.funcionario_id = f.id
            LEFT JOIN `{$p}rh_departamentos` d ON d.id = rh.departamento_id
            LEFT JOIN `{$p}rh_cargos` c ON c.id = rh.cargo_id
            WHERE f.ativo = 1 ORDER BY COALESCE(u.nome, f.nome) LIMIT 500");
        $porId = [];
        foreach ($rows as $r) {
            $porId[(int)$r['id']] = ['id' => (int)$r['id'],
                'nome' => (string)($r['usuario_nome'] ?? '') !== '' ? (string)$r['usuario_nome'] : (string)$r['nome'],
                'cargo' => (string)($r['cargo_rh'] ?? '') !== '' ? (string)$r['cargo_rh'] : (string)$r['cargo'],
                'departamento' => (string)($r['departamento'] ?? ''),
                'gestor_funcionario_id' => empty($r['gestor_funcionario_id'])
                    ? null : (int)$r['gestor_funcionario_id'],
                'tem_foto' => !empty($r['tem_foto']), 'subordinados' => []];
        }
        $raizes = [];
        foreach ($porId as $id => &$no) {
            $gestor = $no['gestor_funcionario_id'];
            if ($gestor && isset($porId[$gestor]) && $gestor !== $id) {
                $porId[$gestor]['subordinados'][] = &$no;
            } else {
                $raizes[] = &$no;
            }
        }
        unset($no);
        return [200, ['organograma' => $raizes, 'total' => count($porId)]];
    }

    case 'rh/holerite_resumo': {
        // O que o RH apurou p/ a competência e que alimenta o
        // holerite do Financeiro: faltas, atraso, hora extra,
        // benefícios (desconto) e vales abertos (já descontam lá).
        if (!$podeGestao && !$podeFinanceiro) {
            return $err('Resumo p/ holerite exige RH — gestão (pmRhGestao) ou financeiro.', 403);
        }
        $fid = (int)($query['funcionario_id'] ?? 0);
        $func = $funcionarioRow($fid);
        if (!$func) return $err('Funcionário não encontrado.', 404);
        $competencia = $competenciaValida($query['competencia'] ?? null) ?: date('Y-m');
        $ini = $competencia . '-01'; $fim = date('Y-m-t', strtotime($ini));
        $ponto = pdvDbOne($conn, "SELECT
                SUM(tipo = 'falta') AS faltas,
                SUM(tipo = 'atestado') AS atestados,
                SUM(tipo = 'falta_justificada') AS justificadas,
                COALESCE(SUM(CASE WHEN tipo = 'normal' AND saldo_minutos > 0
                    THEN saldo_minutos ELSE 0 END),0) AS extra_min,
                COALESCE(SUM(CASE WHEN tipo = 'normal' AND saldo_minutos < 0
                    THEN -saldo_minutos ELSE 0 END),0) AS atraso_min,
                COALESCE(SUM(minutos_trabalhados),0) AS trabalhado_min
            FROM `{$p}rh_ponto` WHERE funcionario_id = ? AND data BETWEEN ? AND ?",
            [$fid, $ini, $fim]) ?: [];
        $salario = round((float)$func['salario_base'], 2);
        $ficha = pdvDbOne($conn, "SELECT jornada_diaria_min, dias_semana
            FROM `{$p}rh_ficha` WHERE funcionario_id = ? LIMIT 1", [$fid]);
        $jornadaMin = $ficha ? max(60, (int)$ficha['jornada_diaria_min'])
            : (int)round((float)$config['jornada_diaria_horas'] * 60);
        $diasSemanaQtd = max(1, count(array_filter(explode(',',
            (string)($ficha['dias_semana'] ?? $config['dias_semana_padrao'])))));
        $horasMes = max(1.0, $jornadaMin / 60 * $diasSemanaQtd * 4.345);
        $valorHora = $salario > 0 ? $salario / $horasMes : 0.0;
        $faltas = (int)($ponto['faltas'] ?? 0);
        $extraMin = (int)($ponto['extra_min'] ?? 0);
        $atrasoMin = (int)($ponto['atraso_min'] ?? 0);
        $beneficios = pdvDbAll($conn, "SELECT bf.valor, bf.desconto, b.nome, b.tipo
            FROM `{$p}rh_beneficio_funcionario` bf
            JOIN `{$p}rh_beneficios` b ON b.id = bf.beneficio_id
            WHERE bf.funcionario_id = ? AND bf.ativo = 1
              AND bf.inicio <= ? AND (bf.fim IS NULL OR bf.fim >= ?)
            ORDER BY b.nome", [$fid, $fim, $ini]);
        $vales = pdvDbAll($conn, "SELECT id, codigo, valor, vencimento, status
            FROM `{$p}faturamento_vales`
            WHERE funcionario_id = ? AND competencia = ? AND status = 'aberto'
            ORDER BY id", [$fid, $competencia]);
        $holerites = pdvDbAll($conn, "SELECT id, codigo, competencia, tipo, liquido,
                financeiro_status, status, vencimento
            FROM `{$p}faturamento_holerites`
            WHERE funcionario_id = ? ORDER BY competencia DESC, id DESC LIMIT 12", [$fid]);
        $sugeridos = ['proventos' => [], 'descontos' => []];
        if ($extraMin > 0 && $valorHora > 0) {
            $sugeridos['proventos'][] = ['descricao' => 'Horas extras ('
                . intdiv($extraMin, 60) . 'h' . str_pad((string)($extraMin % 60), 2, '0', STR_PAD_LEFT) . ')',
                'valor' => round($extraMin / 60 * $valorHora
                    * (1 + (float)$config['hora_extra_percentual'] / 100), 2),
                'origem' => 'ponto'];
        }
        if ($faltas > 0 && !empty($config['desconto_falta_holerite']) && $salario > 0) {
            $sugeridos['descontos'][] = ['descricao' => 'Faltas (' . $faltas . ' dia(s))',
                'valor' => round($salario / 30 * $faltas, 2), 'origem' => 'ponto'];
        }
        if ($atrasoMin > 0 && !empty($config['desconto_falta_holerite']) && $valorHora > 0) {
            $sugeridos['descontos'][] = ['descricao' => 'Atrasos ('
                . intdiv($atrasoMin, 60) . 'h' . str_pad((string)($atrasoMin % 60), 2, '0', STR_PAD_LEFT) . ')',
                'valor' => round($atrasoMin / 60 * $valorHora, 2), 'origem' => 'ponto'];
        }
        foreach ($beneficios as $b) {
            if ((float)$b['desconto'] > 0) {
                $sugeridos['descontos'][] = ['descricao' => (string)$b['nome'],
                    'valor' => round((float)$b['desconto'], 2), 'origem' => 'beneficio'];
            }
        }
        $banco = (int)(pdvDbOne($conn, "SELECT COALESCE(SUM(minutos),0) s
            FROM `{$p}rh_banco_horas` WHERE funcionario_id = ?", [$fid])['s'] ?? 0);
        return [200, ['funcionario' => $funcionarioOut($func, true),
            'competencia' => $competencia,
            'ponto' => ['faltas' => $faltas,
                'atestados' => (int)($ponto['atestados'] ?? 0),
                'justificadas' => (int)($ponto['justificadas'] ?? 0),
                'extra_minutos' => $extraMin, 'atraso_minutos' => $atrasoMin,
                'trabalhado_minutos' => (int)($ponto['trabalhado_min'] ?? 0),
                'banco_horas_minutos' => $banco],
            'beneficios' => array_map(fn($b) => ['nome' => (string)$b['nome'],
                'tipo' => (string)$b['tipo'], 'valor' => round((float)$b['valor'], 2),
                'desconto' => round((float)$b['desconto'], 2)], $beneficios),
            'vales_abertos' => array_map(fn($v) => ['id' => (int)$v['id'],
                'codigo' => (string)$v['codigo'], 'valor' => round((float)$v['valor'], 2),
                'vencimento' => $v['vencimento'], 'status' => (string)$v['status']], $vales),
            'vales_total' => round(array_sum(array_map(
                fn($v) => (float)$v['valor'], $vales)), 2),
            'itens_sugeridos' => $sugeridos,
            'holerites' => array_map(fn($h) => ['id' => (int)$h['id'],
                'codigo' => (string)$h['codigo'], 'competencia' => (string)$h['competencia'],
                'tipo' => (string)($h['tipo'] ?? 'mensal'),
                'liquido' => round((float)$h['liquido'], 2),
                'financeiro_status' => (string)$h['financeiro_status'],
                'status' => (string)$h['status'], 'vencimento' => $h['vencimento']],
                $holerites)]];
    }
    case 'rh/holerite_gerar': {
        // Gera pelo Financeiro (delegado) já com salário base +
        // recorrentes + itens do RH (ponto/benefícios) marcados.
        // Vale aberto entra como desconto lá (incluir_vales).
        if (!$podeGestao && !$podeFinanceiro) {
            return $err('Gerar holerite pelo RH exige gestão (pmRhGestao) ou financeiro.', 403);
        }
        $fid = (int)($body['funcionario_id'] ?? 0);
        $func = $funcionarioRow($fid);
        if (!$func) return $err('Funcionário não encontrado.', 404);
        $competencia = $competenciaValida($body['competencia'] ?? null);
        if (!$competencia) return $err('Informe a competência do holerite (mês/ano).');
        $uuid = $texto($body['uuid'] ?? '', 64);
        if ($uuid !== '') {
            $ja = pdvDbOne($conn, "SELECT id FROM `{$p}rh_operacoes` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) {
                return [200, ['ja_existia' => true,
                    'avisos' => ['Este holerite já foi pedido pelo RH: nada foi duplicado.']]];
            }
        }
        // Reaproveita o resumo p/ os itens sugeridos marcados.
        [$stResumo, $resumo] = [200, []];
        $queryResumo = ['funcionario_id' => $fid, 'competencia' => $competencia,
            'usuario_id' => $usuarioId, 'usuario_nome' => $usuarioNome,
            'usuario_admin' => !empty($body['usuario_admin']) ? 1 : null];
        $resumoResp = moduleApiRh($db, $cfg, $ctx, 'rh/holerite_resumo', 'GET', [], $queryResumo);
        if ($resumoResp && $resumoResp[0] < 400) $resumo = $resumoResp[1];
        $proventos = []; $descontos = []; $vistos = [];
        $addItem = function (string $tipo, string $descricao, float $valor)
                use (&$proventos, &$descontos, &$vistos): void {
            $chave = $tipo . '|' . mb_strtolower(trim($descricao));
            if ($descricao === '' || $valor <= 0 || isset($vistos[$chave])) return;
            $vistos[$chave] = true;
            if ($tipo === 'provento') $proventos[] = ['descricao' => $descricao, 'valor' => $valor];
            else $descontos[] = ['descricao' => $descricao, 'valor' => $valor];
        };
        if ((float)$func['salario_base'] > 0) {
            $addItem('provento', 'Salário base', round((float)$func['salario_base'], 2));
        }
        foreach (pdvDbAll($conn, "SELECT tipo, descricao, valor
                FROM `{$p}faturamento_recorrentes`
                WHERE funcionario_id = ? AND ativo = 1 ORDER BY tipo DESC, id", [$fid]) as $rec) {
            $addItem((string)$rec['tipo'], (string)$rec['descricao'],
                round((float)$rec['valor'], 2));
        }
        $incluir = fn(string $k): bool => !array_key_exists($k, $body) || !empty($body[$k]);
        foreach ((array)($resumo['itens_sugeridos']['proventos'] ?? []) as $it) {
            if (($it['origem'] ?? '') === 'ponto' && !$incluir('incluir_hora_extra')) continue;
            $addItem('provento', (string)$it['descricao'], (float)$it['valor']);
        }
        foreach ((array)($resumo['itens_sugeridos']['descontos'] ?? []) as $it) {
            if (($it['origem'] ?? '') === 'ponto' && !$incluir('incluir_desconto_ponto')) continue;
            if (($it['origem'] ?? '') === 'beneficio' && !$incluir('incluir_beneficios')) continue;
            $addItem('desconto', (string)$it['descricao'], (float)$it['valor']);
        }
        foreach ((array)($body['proventos'] ?? []) as $it) {
            if (is_array($it)) $addItem('provento', $texto($it['descricao'] ?? '', 140),
                max(0, $dinheiro($it['valor'] ?? 0)));
        }
        foreach ((array)($body['descontos'] ?? []) as $it) {
            if (is_array($it)) $addItem('desconto', $texto($it['descricao'] ?? '', 140),
                max(0, $dinheiro($it['valor'] ?? 0)));
        }
        if (!$proventos) {
            return $err('Sem proventos: informe o salário base na ficha ou um provento.');
        }
        [$statusFat, $resFat] = $delegarFaturamento('faturamento/holerite_gerar', 'POST', [
            'funcionario_id' => $fid, 'competencia' => $competencia, 'tipo' => 'mensal',
            'proventos' => $proventos, 'descontos' => $descontos,
            'forma_pagamento' => $texto($body['forma_pagamento'] ?? 'Pix', 40),
            'vencimento' => $dataValida($body['vencimento'] ?? null),
            'pago' => !empty($body['pago']),
            'incluir_comissao' => !empty($body['incluir_comissao']),
            'incluir_vales' => $incluir('incluir_vales'),
            'observacoes' => $texto($body['observacoes'] ?? '', 500),
            'uuid' => $uuid !== '' ? 'rh-' . $uuid : '',
        ]);
        if ($statusFat < 400 && $uuid !== '') {
            pdvDbExec($conn, "INSERT IGNORE INTO `{$p}rh_operacoes`
                (uuid, tipo, referencia_id, detalhe, usuarios_id) VALUES (?, 'holerite', ?, ?, ?)",
                [$uuid, (int)($resFat['holerite']['id'] ?? 0) ?: null,
                 'Holerite ' . $competencia . ' via RH', $usuarioId ?: null]);
        }
        if ($statusFat < 400 && !empty($resFat['holerite']['id'])) {
            $evento($fid, 'holerite', 'Holerite gerado',
                (string)($resFat['holerite']['codigo'] ?? '') . ' · ' . $competencia
                . ' · líquido R$ ' . number_format((float)($resFat['holerite']['liquido'] ?? 0), 2, ',', '.'),
                null, 'holerite', (int)$resFat['holerite']['id']);
        }
        return [$statusFat, $resFat];
    }
    case 'rh/vale_registrar': {
        // Vale/adiantamento é do Financeiro (desconta no holerite
        // da competência): delega sem duplicar.
        if (!$podeGestao && !$podeFinanceiro) {
            return $err('Registrar vale exige RH — gestão (pmRhGestao) ou financeiro.', 403);
        }
        $fid = (int)($body['funcionario_id'] ?? 0);
        if (!$funcionarioRow($fid)) return $err('Funcionário não encontrado.', 404);
        [$statusFat, $resFat] = $delegarFaturamento('faturamento/vale_registrar', 'POST', [
            'funcionario_id' => $fid,
            'competencia' => $competenciaValida($body['competencia'] ?? null) ?: date('Y-m'),
            'valor' => $body['valor'] ?? 0,
            'forma_pagamento' => $texto($body['forma_pagamento'] ?? 'Pix', 40),
            'vencimento' => $dataValida($body['vencimento'] ?? null),
            'observacoes' => $texto($body['observacoes'] ?? '', 500),
            'pago' => !array_key_exists('pago', $body) || !empty($body['pago']),
            'uuid' => $texto($body['uuid'] ?? '', 64),
        ]);
        if ($statusFat < 400 && !empty($resFat['vale']['id'])) {
            $evento($fid, 'vale', 'Vale/adiantamento registrado',
                (string)($resFat['vale']['codigo'] ?? '') . ' · R$ '
                . number_format((float)($resFat['vale']['valor'] ?? 0), 2, ',', '.'),
                null, 'vale', (int)$resFat['vale']['id']);
        }
        return [$statusFat, $resFat];
    }
    case 'rh/relatorios': {
        if (!$podeRelatorios) return $err('Relatórios de RH exigem pmRhRelatorios. Peça a um administrador.', 403);
        $inicio = $dataValida($query['inicio'] ?? null) ?: date('Y-m-01', strtotime('-5 months'));
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        $num = function (array $rows): array {
            foreach ($rows as &$r) {
                foreach ($r as $k => $v) {
                    if (is_numeric($v) && !in_array($k, ['mes', 'nome', 'cargo',
                            'departamento', 'tipo', 'status'], true)) $r[$k] = $v + 0;
                }
            }
            unset($r); return $rows;
        };
        $quadro = pdvDbOne($conn, "SELECT SUM(ativo = 1) ativos, SUM(ativo = 0) inativos,
                SUM(admissao BETWEEN ? AND ?) admissoes,
                SUM(demissao BETWEEN ? AND ?) demissoes
            FROM `{$p}faturamento_funcionarios`", [$inicio, $fim, $inicio, $fim]) ?: [];
        $porDepartamento = $num(pdvDbAll($conn, "SELECT COALESCE(d.nome,'Sem departamento') departamento,
                COUNT(*) pessoas
            FROM `{$p}faturamento_funcionarios` f
            LEFT JOIN `{$p}rh_ficha` rh ON rh.funcionario_id = f.id
            LEFT JOIN `{$p}rh_departamentos` d ON d.id = rh.departamento_id
            WHERE f.ativo = 1 GROUP BY departamento ORDER BY pessoas DESC"));
        $porCargo = $num(pdvDbAll($conn, "SELECT COALESCE(NULLIF(f.cargo,''),'Sem cargo') cargo,
                COUNT(*) pessoas, COALESCE(SUM(f.salario_base),0) folha
            FROM `{$p}faturamento_funcionarios` f WHERE f.ativo = 1
            GROUP BY cargo ORDER BY pessoas DESC LIMIT 50"));
        $pontoMes = $num(pdvDbAll($conn, "SELECT DATE_FORMAT(data,'%Y-%m') mes,
                SUM(tipo = 'falta') faltas, SUM(tipo = 'atestado') atestados,
                SUM(tipo = 'falta_justificada') justificadas,
                COALESCE(SUM(CASE WHEN saldo_minutos > 0 THEN saldo_minutos ELSE 0 END),0) extra_min,
                COALESCE(SUM(CASE WHEN saldo_minutos < 0 THEN -saldo_minutos ELSE 0 END),0) atraso_min
            FROM `{$p}rh_ponto` WHERE data BETWEEN ? AND ?
            GROUP BY mes ORDER BY mes", [$inicio, $fim]));
        $feriasPeriodo = $num(pdvDbAll($conn, "SELECT status, COUNT(*) quantidade,
                COALESCE(SUM(dias),0) dias, COALESCE(SUM(abono_dias),0) abono_dias
            FROM `{$p}rh_ferias` WHERE inicio BETWEEN ? AND ?
            GROUP BY status ORDER BY status", [$inicio, $fim]));
        $ocorrencias = $num(pdvDbAll($conn, "SELECT tipo, COUNT(*) quantidade
            FROM `{$p}rh_ocorrencias` WHERE status = 'ativa' AND data BETWEEN ? AND ?
            GROUP BY tipo ORDER BY quantidade DESC", [$inicio, $fim]));
        $beneficios = $num(pdvDbAll($conn, "SELECT b.nome, COUNT(*) pessoas,
                COALESCE(SUM(bf.valor),0) valor, COALESCE(SUM(bf.desconto),0) desconto
            FROM `{$p}rh_beneficio_funcionario` bf
            JOIN `{$p}rh_beneficios` b ON b.id = bf.beneficio_id
            WHERE bf.ativo = 1 GROUP BY b.nome ORDER BY pessoas DESC"));
        $linhas = pdvDbAll($conn, "SELECT f.nome, u.nome AS usuario_nome, f.cargo,
                d.nome AS departamento, f.admissao, f.demissao, f.ativo,
                rh.nascimento, rh.tipo_contrato
            FROM `{$p}faturamento_funcionarios` f
            LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
            LEFT JOIN `{$p}rh_ficha` rh ON rh.funcionario_id = f.id
            LEFT JOIN `{$p}rh_departamentos` d ON d.id = rh.departamento_id
            ORDER BY f.ativo DESC, COALESCE(u.nome, f.nome) LIMIT 500");
        foreach ($linhas as &$ln) {
            $ln['nome'] = (string)($ln['usuario_nome'] ?? '') !== ''
                ? (string)$ln['usuario_nome'] : (string)$ln['nome'];
            unset($ln['usuario_nome']);
            $ln['ativo'] = !empty($ln['ativo']);
        }
        unset($ln);
        return [200, ['inicio' => $inicio, 'fim' => $fim,
            'totais' => ['ativos' => (int)($quadro['ativos'] ?? 0),
                'inativos' => (int)($quadro['inativos'] ?? 0),
                'admissoes' => (int)($quadro['admissoes'] ?? 0),
                'demissoes' => (int)($quadro['demissoes'] ?? 0)],
            'por_departamento' => $porDepartamento, 'por_cargo' => $porCargo,
            'ponto_mes' => $pontoMes, 'ferias' => $feriasPeriodo,
            'ocorrencias' => $ocorrencias, 'beneficios' => $beneficios,
            'linhas' => $linhas]];
    }
    case 'rh/exportar': {
        if (!$podeExportar) return $err('Exportar exige a permissão pmRhExportar. Peça a um administrador.', 403);
        $formato = strtolower(trim((string)($query['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'xls'], true)) return $err('Formato inválido: use csv ou xls.');
        $tipoExp = trim((string)($query['tipo'] ?? 'funcionarios'));
        $inicio = $dataValida($query['inicio'] ?? null) ?: date('Y-m-01');
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        if ($tipoExp === 'ponto') {
            $fid = (int)($query['funcionario_id'] ?? 0);
            $where = $fid ? 'AND pt.funcionario_id = ?' : '';
            $params = [$inicio, $fim];
            if ($fid) $params[] = $fid;
            $rows = pdvDbAll($conn, "SELECT pt.data, COALESCE(u.nome, f.nome) nome,
                    pt.tipo, pt.entrada, pt.saida_almoco, pt.volta_almoco, pt.saida,
                    pt.minutos_trabalhados, pt.minutos_esperados, pt.saldo_minutos,
                    pt.observacoes
                FROM `{$p}rh_ponto` pt
                JOIN `{$p}faturamento_funcionarios` f ON f.id = pt.funcionario_id
                LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
                WHERE pt.data BETWEEN ? AND ? {$where}
                ORDER BY pt.data, nome LIMIT 5000", $params);
            $arquivo = $exportarArquivo('rh-ponto-' . $inicio . '-a-' . $fim,
                ['Data', 'Funcionário', 'Tipo', 'Entrada', 'Saída almoço', 'Volta almoço',
                 'Saída', 'Trabalhado (min)', 'Esperado (min)', 'Saldo (min)', 'Observações'],
                array_map(fn($r) => [$r['data'], $r['nome'], $r['tipo'], $r['entrada'],
                    $r['saida_almoco'], $r['volta_almoco'], $r['saida'],
                    (int)$r['minutos_trabalhados'], (int)$r['minutos_esperados'],
                    (int)$r['saldo_minutos'], $r['observacoes']], $rows), $formato);
        } elseif ($tipoExp === 'ferias') {
            $rows = pdvDbAll($conn, "SELECT COALESCE(u.nome, f.nome) nome, fe.inicio, fe.fim,
                    fe.dias, fe.abono_dias, fe.aquisitivo_inicio, fe.aquisitivo_fim, fe.status
                FROM `{$p}rh_ferias` fe
                JOIN `{$p}faturamento_funcionarios` f ON f.id = fe.funcionario_id
                LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
                WHERE fe.inicio BETWEEN ? AND ? ORDER BY fe.inicio LIMIT 5000",
                [$inicio, $fim]);
            $arquivo = $exportarArquivo('rh-ferias-' . $inicio . '-a-' . $fim,
                ['Funcionário', 'Início', 'Fim', 'Dias', 'Abono', 'Aquisitivo início',
                 'Aquisitivo fim', 'Status'],
                array_map(fn($r) => [$r['nome'], $r['inicio'], $r['fim'], (int)$r['dias'],
                    (int)$r['abono_dias'], $r['aquisitivo_inicio'], $r['aquisitivo_fim'],
                    $r['status']], $rows), $formato);
        } elseif ($tipoExp === 'banco_horas') {
            $rows = pdvDbAll($conn, "SELECT COALESCE(u.nome, f.nome) nome,
                    COALESCE(SUM(b.minutos),0) saldo
                FROM `{$p}faturamento_funcionarios` f
                LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
                LEFT JOIN `{$p}rh_banco_horas` b ON b.funcionario_id = f.id
                WHERE f.ativo = 1 GROUP BY f.id, nome ORDER BY saldo DESC LIMIT 5000");
            $arquivo = $exportarArquivo('rh-banco-horas',
                ['Funcionário', 'Saldo (min)', 'Saldo (h)'],
                array_map(fn($r) => [$r['nome'], (int)$r['saldo'],
                    round((int)$r['saldo'] / 60, 2)], $rows), $formato);
        } elseif ($tipoExp === 'aniversariantes') {
            $arquivo = $exportarArquivo('rh-aniversariantes',
                ['Funcionário', 'Cargo', 'Nascimento', 'Próximo', 'Idade'],
                array_map(fn($r) => [$r['nome'], $r['cargo'], $r['nascimento'],
                    $r['proximo'], $r['idade']], $aniversariantes(366)), $formato);
        } else {
            if (!$podeGestao) return $err('Exportar quadro completo exige RH — gestão (pmRhGestao).', 403);
            $rows = pdvDbAll($conn, "SELECT f.*, u.nome AS usuario_nome, u.email AS usuario_email,
                    d.nome AS departamento, c.nome AS cargo_rh, rh.nascimento,
                    rh.telefone, rh.tipo_contrato
                FROM `{$p}faturamento_funcionarios` f
                LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
                LEFT JOIN `{$p}rh_ficha` rh ON rh.funcionario_id = f.id
                LEFT JOIN `{$p}rh_departamentos` d ON d.id = rh.departamento_id
                LEFT JOIN `{$p}rh_cargos` c ON c.id = rh.cargo_id
                ORDER BY f.ativo DESC, COALESCE(u.nome, f.nome) LIMIT 5000");
            $arquivo = $exportarArquivo('rh-funcionarios',
                ['Funcionário', 'Usuário (login)', 'E-mail', 'Cargo', 'Departamento',
                 'Contrato', 'Admissão', 'Demissão', 'Nascimento', 'Telefone',
                 'Documento', 'Salário base', 'Ativo'],
                array_map(fn($r) => [
                    (string)($r['usuario_nome'] ?? '') !== '' ? $r['usuario_nome'] : $r['nome'],
                    $r['usuario_nome'] ?? '', $r['usuario_email'] ?? '',
                    (string)($r['cargo_rh'] ?? '') !== '' ? $r['cargo_rh'] : $r['cargo'],
                    $r['departamento'] ?? '', $r['tipo_contrato'] ?? '', $r['admissao'],
                    $r['demissao'] ?? '', $r['nascimento'] ?? '', $r['telefone'] ?? '',
                    $r['documento'], (float)$r['salario_base'],
                    !empty($r['ativo']) ? 'Sim' : 'Não'], $rows), $formato);
        }
        return [200, ['arquivo' => $arquivo, 'inicio' => $inicio, 'fim' => $fim]];
    }
    default:
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de RH não encontrada.']];
    }
    } catch (Throwable $e) {
        return [500, ['code' => 'RH_ERROR',
            'message' => 'Falha no RH: ' . mb_substr($e->getMessage(), 0, 300)
                . ' Tente de novo; se repetir, avise o administrador.']];
    }
}
