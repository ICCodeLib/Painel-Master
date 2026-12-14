<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: contratos
 * Contratos de Prestação de Serviços (modelos, partes, vigência,
 * assinatura eletrônica simples por link público, cobranças
 * recorrentes, anexos, alertas e relatórios; API contratos/*).
 *
 * Módulo Contratos v3.2.26 (slug mapos-contratos, minPanelVersion
 * 1.8.30). Carregado pelo lib.php via require_once — não acessar
 * diretamente nem incluir por fora. Licença: MIT
 *
 * REGISTRO P/ O COORDENADOR (arquivos compartilhados, fora deste
 * arquivo): 1) lib.php: require_once __DIR__ . '/lib/contratos.php';
 * (depois de rh.php); 2) lib/modulos-deploy.php:
 * moduleApiContratos(...) na cadeia moduleApiDispatchInterno() e
 * 'contratos/' => ['mapos-contratos'] em moduleRouteSlugGate();
 * 3) api/modulos.php: rotas públicas contratos/publico (GET) e
 * contratos/publico_assinar (POST) ANTES da chave de módulo,
 * chamando contratosPublico($db, $cfg, $route,
 * $_SERVER['REQUEST_METHOD'], $jsonBodyGlobal, $_GET,
 * $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '')
 * no mesmo padrão de entregas/rastreio. Contrato completo:
 * docs/FLUXOS.md do módulo mapos-contratos.
 */

/* =====================================================================
 * Contratos via Painel (backend das rotas contratos/*) — v3.2.26.
 *
 * Dados próprios app_contratos_* na base, só pelo Painel. A parte
 * CONTRATADA nasce preenchida com a empresa da base (emitente do
 * MapOS, via relatoriosEmpresa/pmEmpresaBase) e a CONTRATANTE pode
 * vir do cliente cadastrado na base (busca em clientes, colunas
 * conferidas) — o contrato guarda cópia (snapshot) das partes, p/
 * o texto assinado não mudar se o cadastro mudar depois.
 *
 * Fluxo: rascunho -> aguardando_assinatura (enviar congela o texto
 * final + hash SHA-256 e gera link público com token; só o hash do
 * token fica na base) -> assinado (aceitação eletrônica simples do
 * contratante pelo link: nome, documento, IP, data/hora e hash do
 * texto — NÃO é certificado digital ICP-Brasil, e a tela diz isso)
 * -> vigente (a partir do início) -> vencido (fim passou, sem
 * renovação automática) ou encerrado (rescisão registrada, com
 * multa calculada). Renovação automática estende o fim ao abrir a
 * tela; renovar manual também existe. Editar só em rascunho: depois
 * de enviado, o texto está congelado (duplique p/ fazer outro).
 *
 * Cobrança recorrente: gera as parcelas do período (idempotente por
 * contrato+vencimento) e, quando o módulo Financeiro
 * (mapos-faturamento) está ativo na base, lança cada uma como
 * receita no financeiro da base (POST lancamentos via APIv2 pelo
 * Painel, mesmo caminho do Faturamento) e sincroniza a situação
 * (pago/vencido) de volta. Sem o Financeiro, fica o controle
 * interno das cobranças, com aviso claro — nada quebra.
 *
 * Permissões (reconferidas no banco da base; admin nunca barrado):
 * pmContratos = ver lista/detalhe/alertas; pmContratosGestao =
 * criar/editar/enviar/revogar/encerrar/renovar, modelos e anexos;
 * pmContratosFinanceiro = gerar cobranças e marcar pagamento;
 * pmContratosRelatorios / pmContratosExportar = relatórios e
 * XLS/CSV. A assinatura pelo link público não usa permissão: usa o
 * token do link (uso único p/ assinar, expira, revogável).
 * ===================================================================== */

/** Garante tabelas próprias do módulo Contratos na base. */
function ensureContratosSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    // Modelos de contrato (os 4 de fábrica entram na primeira
    // abertura; modelo do usuário é editável, o de fábrica pode ser
    // desativado/duplicado, nunca apagado p/ não perder a referência).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}contratos_modelos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `chave` VARCHAR(60) NULL, `nome` VARCHAR(160) NOT NULL,
      `tipo` VARCHAR(40) NOT NULL DEFAULT 'prestacao_servicos',
      `descricao` VARCHAR(500) NOT NULL DEFAULT '',
      `objeto_padrao` TEXT NULL, `clausulas_json` MEDIUMTEXT NULL,
      `valor_padrao` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `periodicidade_padrao` VARCHAR(20) NOT NULL DEFAULT 'mensal',
      `vigencia_meses_padrao` INT NOT NULL DEFAULT 12,
      `sistema` TINYINT(1) NOT NULL DEFAULT 0,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_contr_modelo_chave` (`chave`),
      KEY `idx_contr_modelo_ativo` (`ativo`,`tipo`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}contratos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `numero` VARCHAR(40) NOT NULL, `modelo_id` INT UNSIGNED NULL,
      `tipo` VARCHAR(40) NOT NULL DEFAULT 'prestacao_servicos',
      `titulo` VARCHAR(200) NOT NULL DEFAULT '',
      `status` VARCHAR(30) NOT NULL DEFAULT 'rascunho',
      `cliente_id` INT NULL,
      `contratante_nome` VARCHAR(200) NOT NULL DEFAULT '',
      `contratante_documento` VARCHAR(30) NOT NULL DEFAULT '',
      `contratante_email` VARCHAR(160) NOT NULL DEFAULT '',
      `contratante_telefone` VARCHAR(30) NOT NULL DEFAULT '',
      `contratante_endereco` VARCHAR(400) NOT NULL DEFAULT '',
      `contratante_representante` VARCHAR(160) NOT NULL DEFAULT '',
      `contratado_nome` VARCHAR(200) NOT NULL DEFAULT '',
      `contratado_documento` VARCHAR(30) NOT NULL DEFAULT '',
      `contratado_email` VARCHAR(160) NOT NULL DEFAULT '',
      `contratado_telefone` VARCHAR(30) NOT NULL DEFAULT '',
      `contratado_endereco` VARCHAR(400) NOT NULL DEFAULT '',
      `contratado_representante` VARCHAR(160) NOT NULL DEFAULT '',
      `objeto` TEXT NULL,
      `valor` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `periodicidade` VARCHAR(20) NOT NULL DEFAULT 'mensal',
      `dia_vencimento` INT NOT NULL DEFAULT 10,
      `forma_pagamento` VARCHAR(60) NOT NULL DEFAULT 'Pix',
      `inicio` DATE NULL, `fim` DATE NULL,
      `renovacao_automatica` TINYINT(1) NOT NULL DEFAULT 0,
      `renovacao_meses` INT NOT NULL DEFAULT 12,
      `aviso_previo_dias` INT NOT NULL DEFAULT 30,
      `multa_rescisao_pct` DECIMAL(6,2) NOT NULL DEFAULT 10,
      `multa_atraso_pct` DECIMAL(6,2) NOT NULL DEFAULT 2,
      `juros_mes_pct` DECIMAL(6,2) NOT NULL DEFAULT 1,
      `reajuste_indice` VARCHAR(60) NOT NULL DEFAULT 'IPCA',
      `modulo_slug` VARCHAR(80) NOT NULL DEFAULT '',
      `modulo_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `licenca_ref` VARCHAR(160) NOT NULL DEFAULT '',
      `clausulas_json` MEDIUMTEXT NULL,
      `texto_final` MEDIUMTEXT NULL, `texto_hash` VARCHAR(64) NOT NULL DEFAULT '',
      `token_hash` VARCHAR(64) NOT NULL DEFAULT '',
      `token_expira_em` DATETIME NULL, `token_usado_em` DATETIME NULL,
      `enviado_em` DATETIME NULL, `assinado_em` DATETIME NULL,
      `encerrado_em` DATETIME NULL, `encerrado_motivo` VARCHAR(500) NOT NULL DEFAULT '',
      `multa_rescisao_valor` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `financeiro_ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `observacoes` VARCHAR(1000) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_contr_numero` (`numero`),
      KEY `idx_contr_status` (`status`,`fim`),
      KEY `idx_contr_cliente` (`cliente_id`,`status`),
      KEY `idx_contr_token` (`token_hash`),
      KEY `idx_contr_modulo` (`modulo_slug`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Aceitação/assinatura eletrônica simples (contratante pelo link
    // público; contratado/testemunha pela tela interna).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}contratos_assinaturas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `contrato_id` INT UNSIGNED NOT NULL,
      `papel` VARCHAR(20) NOT NULL DEFAULT 'contratante',
      `nome` VARCHAR(200) NOT NULL DEFAULT '',
      `documento` VARCHAR(30) NOT NULL DEFAULT '',
      `email` VARCHAR(160) NOT NULL DEFAULT '',
      `ip` VARCHAR(64) NOT NULL DEFAULT '',
      `user_agent` VARCHAR(400) NOT NULL DEFAULT '',
      `hash_texto` VARCHAR(64) NOT NULL DEFAULT '',
      `aceitou` TINYINT(1) NOT NULL DEFAULT 0,
      `origem` VARCHAR(20) NOT NULL DEFAULT 'publico',
      `assinado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_contr_assin_contrato` (`contrato_id`,`papel`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Anexos protegidos (blob na base, download só pela rota do Painel).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}contratos_anexos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `contrato_id` INT UNSIGNED NOT NULL,
      `nome` VARCHAR(190) NOT NULL DEFAULT '', `mime` VARCHAR(80) NOT NULL DEFAULT '',
      `tamanho` INT NOT NULL DEFAULT 0, `hash` VARCHAR(64) NOT NULL DEFAULT '',
      `conteudo` MEDIUMBLOB NULL,
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_contr_anexo_hash` (`contrato_id`,`hash`),
      KEY `idx_contr_anexo_contrato` (`contrato_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Cobranças recorrentes geradas do contrato (uma por vencimento).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}contratos_cobrancas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `contrato_id` INT UNSIGNED NOT NULL,
      `competencia` VARCHAR(7) NOT NULL DEFAULT '',
      `valor` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `vencimento` DATE NOT NULL,
      `status` VARCHAR(20) NOT NULL DEFAULT 'pendente',
      `lancamento_id` INT NULL,
      `financeiro_status` VARCHAR(30) NOT NULL DEFAULT 'interno',
      `pago_em` DATE NULL, `erro` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_contr_cobr_venc` (`contrato_id`,`vencimento`),
      KEY `idx_contr_cobr_status` (`status`,`vencimento`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Linha do tempo / auditoria do contrato.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}contratos_eventos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `contrato_id` INT UNSIGNED NOT NULL, `tipo` VARCHAR(30) NOT NULL DEFAULT 'outro',
      `titulo` VARCHAR(200) NOT NULL DEFAULT '', `descricao` VARCHAR(600) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_contr_eventos` (`contrato_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    contratosSemearModelos($conn, $p);
}

/** Cláusulas padrão reutilizáveis (placeholders {{...}} trocados no texto final). */
function contratosClausulasComuns(): array {
    return [
        ['titulo' => 'Do valor e do pagamento',
         'texto' => 'Pelos serviços contratados, a CONTRATANTE pagará à CONTRATADA o valor de {{valor}} ({{valor_extenso}}), com periodicidade {{periodicidade}}, vencendo no dia {{dia_vencimento}} de cada período, por {{forma_pagamento}}.'],
        ['titulo' => 'Do atraso',
         'texto' => 'O atraso no pagamento sujeita a CONTRATANTE a multa de {{multa_atraso_pct}}% sobre o valor em aberto, acrescida de juros de {{juros_mes_pct}}% ao mês, calculados proporcionalmente aos dias de atraso, sem prejuízo da suspensão dos serviços após aviso.'],
        ['titulo' => 'Da vigência e da renovação',
         'texto' => 'Este contrato vigora de {{inicio}} a {{fim}}. {{renovacao_texto}}'],
        ['titulo' => 'Do reajuste',
         'texto' => 'Os valores serão reajustados a cada 12 (doze) meses pela variação do {{reajuste_indice}} acumulado no período, ou por índice oficial que o substitua.'],
        ['titulo' => 'Da rescisão',
         'texto' => 'Qualquer das partes pode rescindir este contrato mediante aviso por escrito com antecedência mínima de {{aviso_previo_dias}} dias. A rescisão imotivada antes do término da vigência, sem o aviso prévio, sujeita a parte que rescindir a multa de {{multa_rescisao_pct}}% sobre o valor restante do contrato.'],
        ['titulo' => 'Das obrigações das partes',
         'texto' => 'A CONTRATADA obriga-se a prestar os serviços com zelo e dentro dos prazos combinados. A CONTRATANTE obriga-se a fornecer as informações e acessos necessários, manter seus dados atualizados e efetuar os pagamentos nas datas combinadas.'],
        ['titulo' => 'Da confidencialidade e dos dados',
         'texto' => 'As partes manterão sigilo sobre informações e dados a que tiverem acesso em razão deste contrato, usando-os somente para a execução do objeto, observada a Lei Geral de Proteção de Dados (Lei nº 13.709/2018).'],
        ['titulo' => 'Da aceitação eletrônica',
         'texto' => 'As partes reconhecem a validade da aceitação eletrônica deste contrato pelo link de assinatura, com registro de nome, documento, data, hora, endereço IP e código de verificação (hash) do texto aceito. Esta aceitação é uma assinatura eletrônica simples e não equivale a certificado digital ICP-Brasil.'],
        ['titulo' => 'Do foro',
         'texto' => 'Fica eleito o foro da comarca de {{cidade_assinatura}} para dirimir dúvidas oriundas deste contrato, com renúncia a qualquer outro, por mais privilegiado que seja.'],
    ];
}

/** Os 4 modelos de fábrica (prestação MapOS, Painel/módulos, manutenção/suporte, licença). */
function contratosModelosPadrao(): array {
    $comuns = contratosClausulasComuns();
    $montar = fn(array $especificas): array => array_merge($especificas, $comuns);
    return [
        ['chave' => 'prestacao_mapos', 'tipo' => 'prestacao_servicos',
         'nome' => 'Prestação de serviços — MapOS',
         'descricao' => 'Implantação, configuração, treinamento e suporte do sistema MapOS para o cliente.',
         'objeto' => 'Prestação de serviços de implantação, configuração, parametrização, treinamento de usuários e suporte ao uso do sistema MapOS na empresa da CONTRATANTE, incluindo orientações de operação, ajustes de cadastros e acompanhamento do uso no dia a dia.',
         'valor' => 0, 'periodicidade' => 'mensal', 'vigencia_meses' => 12,
         'clausulas' => $montar([
            ['titulo' => 'Do objeto',
             'texto' => 'O presente contrato tem por objeto: {{objeto}}'],
            ['titulo' => 'Do escopo e dos limites',
             'texto' => 'Estão incluídos os serviços descritos no objeto. Serviços fora do escopo — como desenvolvimento sob medida, migração de dados de outros sistemas, visitas presenciais e treinamentos adicionais — serão orçados e aprovados à parte, antes da execução. O MapOS é um sistema de terceiros: a CONTRATADA presta serviços sobre ele e não se responsabiliza por falhas, descontinuação ou mudanças do sistema em si.'],
            ['titulo' => 'Do suporte',
             'texto' => 'O suporte será prestado em horário comercial, pelos canais combinados entre as partes (telefone, WhatsApp e/ou e-mail). Demandas urgentes que impeçam a operação terão prioridade de atendimento.'],
         ])],
        ['chave' => 'painel_modulos', 'tipo' => 'painel_modulos',
         'nome' => 'Painel Master e módulos',
         'descricao' => 'Uso do Painel Master e dos módulos contratados, com instalação, atualizações e suporte.',
         'objeto' => 'Fornecimento de acesso ao Painel Master e aos módulos contratados ({{modulo_nome}}), incluindo instalação na base da CONTRATANTE, configuração inicial, atualizações de versão durante a vigência e suporte ao uso.',
         'valor' => 0, 'periodicidade' => 'mensal', 'vigencia_meses' => 12,
         'clausulas' => $montar([
            ['titulo' => 'Do objeto',
             'texto' => 'O presente contrato tem por objeto: {{objeto}} Módulo/licença vinculado: {{modulo_nome}} {{licenca_ref}}.'],
            ['titulo' => 'Do uso e das atualizações',
             'texto' => 'A CONTRATANTE poderá usar o Painel e os módulos contratados em sua própria operação, sem direito de revenda, cessão ou cópia para terceiros. As atualizações disponibilizadas durante a vigência estão incluídas; módulos novos ou serviços adicionais podem ser contratados à parte.'],
            ['titulo' => 'Da suspensão por inadimplência',
             'texto' => 'O atraso superior a 15 (quinze) dias autoriza a CONTRATADA, após aviso, a suspender o acesso aos módulos contratados até a regularização, sem que isso apague dados ou configurações da CONTRATANTE.'],
         ])],
        ['chave' => 'manutencao_suporte', 'tipo' => 'manutencao_suporte',
         'nome' => 'Manutenção e suporte',
         'descricao' => 'Manutenção preventiva/corretiva e suporte recorrente (equipamentos e/ou sistemas).',
         'objeto' => 'Prestação de serviços recorrentes de manutenção e suporte técnico, compreendendo atendimento a chamados, manutenção preventiva programada, diagnóstico e correção de falhas dentro do escopo combinado entre as partes.',
         'valor' => 0, 'periodicidade' => 'mensal', 'vigencia_meses' => 12,
         'clausulas' => $montar([
            ['titulo' => 'Do objeto',
             'texto' => 'O presente contrato tem por objeto: {{objeto}}'],
            ['titulo' => 'Dos chamados e prazos',
             'texto' => 'Os chamados serão abertos pelos canais combinados e atendidos em horário comercial, por ordem de prioridade: primeiro o que impede a operação, depois o que reduz a operação e, por fim, ajustes e melhorias. Peças, insumos e serviços de terceiros não estão incluídos e serão orçados à parte.'],
            ['titulo' => 'Da manutenção preventiva',
             'texto' => 'A CONTRATADA poderá agendar manutenções preventivas com a CONTRATANTE, que se compromete a disponibilizar acesso aos equipamentos/sistemas nas datas combinadas.'],
         ])],
        ['chave' => 'licenca_uso', 'tipo' => 'licenca_uso',
         'nome' => 'Licença de uso de software',
         'descricao' => 'Licença de uso não exclusiva de software/módulo, com vigência e condições de uso.',
         'objeto' => 'Concessão de licença de uso, não exclusiva e intransferível, do software/módulo {{modulo_nome}} {{licenca_ref}}, para uso na operação da CONTRATANTE durante a vigência deste contrato.',
         'valor' => 0, 'periodicidade' => 'anual', 'vigencia_meses' => 12,
         'clausulas' => $montar([
            ['titulo' => 'Do objeto e da licença',
             'texto' => 'O presente contrato tem por objeto: {{objeto}} A licença não transfere propriedade intelectual: o software, seu código e sua marca continuam pertencendo aos respectivos titulares.'],
            ['titulo' => 'Das vedações',
             'texto' => 'É vedado à CONTRATANTE copiar, revender, sublicenciar, alugar, emprestar ou disponibilizar o software a terceiros, bem como tentar acessar seu código-fonte ou remover avisos de autoria, salvo autorização expressa e por escrito.'],
            ['titulo' => 'Do término da licença',
             'texto' => 'Encerrada a vigência sem renovação, ou rescindido o contrato, cessa o direito de uso do software licenciado. Os dados inseridos pela CONTRATANTE continuam sendo dela e poderão ser exportados pelos meios disponíveis no sistema.'],
         ])],
    ];
}

/** Semeia os modelos de fábrica (idempotente pela chave). */
function contratosSemearModelos(mysqli|PmBaseDb $conn, string $p): void {
    try {
        foreach (contratosModelosPadrao() as $m) {
            $existe = pdvDbOne($conn, "SELECT id FROM `{$p}contratos_modelos` WHERE chave = ? LIMIT 1",
                [$m['chave']]);
            if ($existe) continue;
            pdvDbExec($conn, "INSERT INTO `{$p}contratos_modelos`
                (chave, nome, tipo, descricao, objeto_padrao, clausulas_json,
                 valor_padrao, periodicidade_padrao, vigencia_meses_padrao, sistema, ativo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1)",
                [$m['chave'], $m['nome'], $m['tipo'], $m['descricao'], $m['objeto'],
                 json_encode($m['clausulas'], JSON_UNESCAPED_UNICODE),
                 (float)$m['valor'], $m['periodicidade'], (int)$m['vigencia_meses']]);
        }
    } catch (Throwable $e) { /* semear é acessório: a tela lista o que houver */ }
}

/** Valor por extenso em reais (pt-BR), p/ o texto do contrato. */
function contratosValorExtenso(float $valor): string {
    $valor = round(abs($valor), 2);
    $inteiro = (int)floor($valor);
    $centavos = (int)round(($valor - $inteiro) * 100);
    $unidades = ['', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove',
        'dez', 'onze', 'doze', 'treze', 'quatorze', 'quinze', 'dezesseis', 'dezessete', 'dezoito', 'dezenove'];
    $dezenas = ['', '', 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'];
    $centenas = ['', 'cento', 'duzentos', 'trezentos', 'quatrocentos', 'quinhentos',
        'seiscentos', 'setecentos', 'oitocentos', 'novecentos'];
    $grupo = function (int $n) use ($unidades, $dezenas, $centenas): string {
        if ($n === 0) return '';
        if ($n === 100) return 'cem';
        $partes = [];
        $c = intdiv($n, 100); $resto = $n % 100;
        if ($c) $partes[] = $centenas[$c];
        if ($resto >= 20) {
            $partes[] = $dezenas[intdiv($resto, 10)];
            if ($resto % 10) $partes[] = $unidades[$resto % 10];
        } elseif ($resto > 0) {
            $partes[] = $unidades[$resto];
        }
        return implode(' e ', $partes);
    };
    $escalas = [[1000000000, 'bilhão', 'bilhões'], [1000000, 'milhão', 'milhões'],
        [1000, 'mil', 'mil'], [1, '', '']];
    $partes = []; $ultimoGrupo = 0;
    $restante = $inteiro;
    foreach ($escalas as [$divisor, $singular, $plural]) {
        $q = intdiv($restante, $divisor);
        if ($q === 0) continue;
        $restante -= $q * $divisor;
        $texto = $grupo($q);
        if ($divisor === 1000 && $q === 1) $texto = 'mil';
        elseif ($divisor > 1) $texto .= ' ' . ($q === 1 ? $singular : $plural);
        $partes[] = trim($texto);
        $ultimoGrupo = $q;
    }
    if (count($partes) > 1) {
        $ultima = array_pop($partes);
        $juncao = ($ultimoGrupo < 100 || $ultimoGrupo % 100 === 0) ? ' e ' : ' ';
        $reais = implode(' ', $partes) . $juncao . $ultima;
    } else {
        $reais = $partes ? $partes[0] : 'zero';
    }
    $reais .= $inteiro === 1 ? ' real'
        : (($inteiro >= 1000000 && $inteiro % 1000000 === 0) ? ' de reais' : ' reais');
    if ($centavos > 0) {
        $reais .= ' e ' . $grupo($centavos) . ($centavos === 1 ? ' centavo' : ' centavos');
    }
    return $reais;
}

/** Configurações efetivas de Contratos (central; padrões do manifesto). */
function contratosConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = ['prefixo_numero' => 'CTR', 'alerta_vencimento_dias' => 30,
        'link_assinatura_dias' => 15, 'multa_rescisao_pct' => 10,
        'multa_atraso_pct' => 2, 'juros_mes_pct' => 1,
        'aviso_previo_dias' => 30, 'renovacao_meses_padrao' => 12,
        'gerar_cobrancas_ativo' => true, 'cobrancas_meses_frente' => 1,
        'forma_pagamento_padrao' => 'Pix', 'cidade_assinatura' => '',
        'exigir_documento_assinatura' => true, 'relatorios_ativos' => true];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-contratos';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    $padrao['prefixo_numero'] = mb_substr(preg_replace('/[^A-Za-z0-9-]/', '',
        (string)$padrao['prefixo_numero']) ?: 'CTR', 0, 12);
    $padrao['alerta_vencimento_dias'] = max(1, min(365, (int)$padrao['alerta_vencimento_dias']));
    $padrao['link_assinatura_dias'] = max(1, min(180, (int)$padrao['link_assinatura_dias']));
    $padrao['aviso_previo_dias'] = max(0, min(365, (int)$padrao['aviso_previo_dias']));
    $padrao['renovacao_meses_padrao'] = max(1, min(120, (int)$padrao['renovacao_meses_padrao']));
    $padrao['cobrancas_meses_frente'] = max(0, min(24, (int)$padrao['cobrancas_meses_frente']));
    foreach (['multa_rescisao_pct', 'multa_atraso_pct', 'juros_mes_pct'] as $k) {
        $padrao[$k] = max(0, min(100, (float)str_replace(',', '.', (string)$padrao[$k])));
    }
    foreach (['gerar_cobrancas_ativo', 'exigir_documento_assinatura', 'relatorios_ativos'] as $k) {
        $padrao[$k] = !empty($padrao[$k]);
    }
    $padrao['forma_pagamento_padrao'] = mb_substr(trim((string)$padrao['forma_pagamento_padrao']), 0, 60) ?: 'Pix';
    $padrao['cidade_assinatura'] = mb_substr(trim((string)$padrao['cidade_assinatura']), 0, 120);
    return $padrao;
}

/** Rótulos humanos usados na tela, no texto e nos relatórios. */
function contratosRotulos(): array {
    return [
        'status' => ['rascunho' => 'Rascunho',
            'aguardando_assinatura' => 'Aguardando assinatura',
            'assinado' => 'Assinado', 'vigente' => 'Vigente',
            'vencido' => 'Vencido', 'encerrado' => 'Encerrado'],
        'periodicidade' => ['unico' => 'pagamento único', 'mensal' => 'mensal',
            'trimestral' => 'trimestral', 'semestral' => 'semestral', 'anual' => 'anual'],
        'tipo' => ['prestacao_servicos' => 'Prestação de serviços',
            'painel_modulos' => 'Painel Master e módulos',
            'manutencao_suporte' => 'Manutenção e suporte',
            'licenca_uso' => 'Licença de uso', 'outro' => 'Outro'],
    ];
}

/** Monta o texto final do contrato (o que é congelado e assinado). */
function contratosTextoFinal(array $c, array $config = []): string {
    $rotulos = contratosRotulos();
    $dataBr = fn($v): string => $v ? date('d/m/Y', strtotime((string)$v)) : '____/____/________';
    $pct = fn($v): string => rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ',');
    $parte = function (string $prefixo) use ($c): string {
        $nome = trim((string)($c[$prefixo . '_nome'] ?? '')) ?: '______________________________';
        $doc = trim((string)($c[$prefixo . '_documento'] ?? ''));
        $end = trim((string)($c[$prefixo . '_endereco'] ?? ''));
        $rep = trim((string)($c[$prefixo . '_representante'] ?? ''));
        $contato = array_filter([trim((string)($c[$prefixo . '_email'] ?? '')),
            trim((string)($c[$prefixo . '_telefone'] ?? ''))]);
        $s = $nome;
        if ($doc !== '') $s .= ', CPF/CNPJ ' . $doc;
        if ($end !== '') $s .= ', com endereço em ' . $end;
        if ($contato) $s .= ' (' . implode(' · ', $contato) . ')';
        if ($rep !== '') $s .= ', neste ato representado(a) por ' . $rep;
        return $s;
    };
    $renovacao = !empty($c['renovacao_automatica'])
        ? 'Findo o prazo, o contrato renova-se automaticamente por períodos de '
            . (int)($c['renovacao_meses'] ?? 12) . ' meses, salvo manifestação contrária de qualquer das partes com antecedência mínima de '
            . (int)($c['aviso_previo_dias'] ?? 30) . ' dias.'
        : 'Findo o prazo, o contrato se encerra, salvo renovação expressa e por escrito entre as partes.';
    $cidade = trim((string)($config['cidade_assinatura'] ?? ''))
        ?: trim(explode('/', trim((string)($c['contratado_endereco'] ?? '')))[0] ?? '');
    $substituicoes = [
        '{{numero}}' => (string)($c['numero'] ?? ''),
        '{{titulo}}' => (string)($c['titulo'] ?? ''),
        '{{contratante}}' => $parte('contratante'),
        '{{contratada}}' => $parte('contratado'),
        '{{contratante_nome}}' => (string)($c['contratante_nome'] ?? ''),
        '{{contratada_nome}}' => (string)($c['contratado_nome'] ?? ''),
        '{{objeto}}' => trim((string)($c['objeto'] ?? '')),
        '{{valor}}' => 'R$ ' . number_format((float)($c['valor'] ?? 0), 2, ',', '.'),
        '{{valor_extenso}}' => contratosValorExtenso((float)($c['valor'] ?? 0)),
        '{{periodicidade}}' => $rotulos['periodicidade'][(string)($c['periodicidade'] ?? 'mensal')] ?? 'mensal',
        '{{dia_vencimento}}' => (string)max(1, min(31, (int)($c['dia_vencimento'] ?? 10))),
        '{{forma_pagamento}}' => (string)($c['forma_pagamento'] ?? 'Pix'),
        '{{inicio}}' => $dataBr($c['inicio'] ?? null),
        '{{fim}}' => $dataBr($c['fim'] ?? null),
        '{{renovacao_texto}}' => $renovacao,
        '{{renovacao_meses}}' => (string)(int)($c['renovacao_meses'] ?? 12),
        '{{aviso_previo_dias}}' => (string)(int)($c['aviso_previo_dias'] ?? 30),
        '{{multa_rescisao_pct}}' => $pct($c['multa_rescisao_pct'] ?? 0),
        '{{multa_atraso_pct}}' => $pct($c['multa_atraso_pct'] ?? 0),
        '{{juros_mes_pct}}' => $pct($c['juros_mes_pct'] ?? 0),
        '{{reajuste_indice}}' => trim((string)($c['reajuste_indice'] ?? '')) ?: 'IPCA',
        '{{modulo_nome}}' => trim((string)($c['modulo_nome'] ?? '')) ?: '—',
        '{{licenca_ref}}' => trim((string)($c['licenca_ref'] ?? '')) !== ''
            ? '(ref. ' . trim((string)$c['licenca_ref']) . ')' : '',
        '{{cidade_assinatura}}' => $cidade !== '' ? $cidade : '____________________',
        '{{data_hoje}}' => date('d/m/Y'),
    ];
    // Duas passadas: o objeto pode conter marcadores (ex.: modelo de
    // licença usa {{modulo_nome}} dentro do objeto).
    $trocar = fn(string $s): string => strtr(strtr($s, $substituicoes), $substituicoes);
    $clausulas = json_decode((string)($c['clausulas_json'] ?? ''), true);
    if (!is_array($clausulas) || !$clausulas) $clausulas = contratosClausulasComuns();
    $linhas = [];
    $tituloTexto = trim((string)($c['titulo'] ?? '')) ?: 'Contrato de prestação de serviços';
    if (!preg_match('/^contrato\b/iu', $tituloTexto)) $tituloTexto = 'Contrato — ' . $tituloTexto;
    $linhas[] = mb_strtoupper($tituloTexto, 'UTF-8');
    $linhas[] = 'Nº ' . (string)($c['numero'] ?? '');
    $linhas[] = '';
    $linhas[] = 'CONTRATANTE: ' . $parte('contratante') . '.';
    $linhas[] = '';
    $linhas[] = 'CONTRATADA: ' . $parte('contratado') . '.';
    $linhas[] = '';
    $linhas[] = 'As partes acima identificadas celebram o presente contrato, '
        . 'que se regerá pelas cláusulas seguintes:';
    $n = 0;
    foreach ($clausulas as $cl) {
        $titulo = trim((string)($cl['titulo'] ?? ''));
        $texto = trim((string)($cl['texto'] ?? ''));
        if ($titulo === '' && $texto === '') continue;
        $n++;
        $linhas[] = '';
        $linhas[] = 'CLÁUSULA ' . $n . 'ª' . ($titulo !== '' ? ' — ' . mb_strtoupper($titulo, 'UTF-8') : '');
        if ($texto !== '') $linhas[] = $trocar($texto);
    }
    $linhas[] = '';
    $linhas[] = 'E, por estarem de acordo, as partes aceitam este contrato, '
        . 'inclusive por meio eletrônico, na forma da cláusula de aceitação.';
    $linhas[] = '';
    $linhas[] = ($cidade !== '' ? $cidade . ', ' : '') . date('d/m/Y') . '.';
    $linhas[] = '';
    $linhas[] = 'CONTRATANTE: ' . trim((string)($c['contratante_nome'] ?? '')) . ' ______________________________';
    $linhas[] = 'CONTRATADA: ' . trim((string)($c['contratado_nome'] ?? '')) . ' ______________________________';
    return implode("\n", $linhas);
}

/**
 * Link público de assinatura (sem chave de módulo, token próprio):
 * token = "{instalacao}.{aleatorio}"; só o hash fica na base.
 * GET devolve o contrato p/ leitura/aceite; POST registra a
 * aceitação eletrônica simples (nome, documento, IP, data/hora,
 * hash do texto). IP/UA vêm do servidor que chamou (a página
 * pública na base repassa o IP real de quem abriu o link).
 * Retorna [status, payload] no padrão das rotas públicas.
 */
function contratosPublico(LocalDbAdapter $db, array $cfg, string $route, string $method,
        array $body, array $query, string $ip = '', string $userAgent = ''): ?array {
    if (!in_array($route, ['contratos/publico', 'contratos/publico_assinar'], true)) return null;
    $token = trim((string)($body['t'] ?? $query['t'] ?? $body['token'] ?? $query['token'] ?? ''));
    if (!preg_match('/^(\d+)\.([a-f0-9]{32,64})$/', $token, $m)) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Link de assinatura inválido. Peça um novo para a empresa.']];
    }
    $instId = (int)$m[1];
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    if (!$inst) return [404, ['code' => 'NOT_FOUND', 'message' => 'Link de assinatura inválido.']];
    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Assinatura indisponível agora. Tente de novo em instantes.']];
    try {
        $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
        ensureContratosSchema($conn, $p);
        $c = pdvDbOne($conn, "SELECT * FROM `{$p}contratos` WHERE token_hash = ? LIMIT 1",
            [hash('sha256', $token)]);
        if (!$c) return [404, ['code' => 'NOT_FOUND', 'message' => 'Link de assinatura inválido ou revogado. Peça um novo para a empresa.']];
        $config = contratosConfig($db, $inst, ['module_slug' => 'mapos-contratos']);
        $assinaturas = pdvDbAll($conn, "SELECT papel, nome, documento, assinado_em, hash_texto
            FROM `{$p}contratos_assinaturas` WHERE contrato_id = ? ORDER BY id", [(int)$c['id']]);
        $jaAssinou = false;
        foreach ($assinaturas as $a) if ($a['papel'] === 'contratante') $jaAssinou = true;
        $expirado = !empty($c['token_expira_em']) && (string)$c['token_expira_em'] < date('Y-m-d H:i:s');
        $publico = [
            'numero' => (string)$c['numero'], 'titulo' => (string)$c['titulo'],
            'status' => (string)$c['status'],
            'empresa' => (string)$c['contratado_nome'],
            'contratante_nome' => (string)$c['contratante_nome'],
            'valor' => round((float)$c['valor'], 2),
            'periodicidade' => (string)$c['periodicidade'],
            'inicio' => $c['inicio'], 'fim' => $c['fim'],
            'texto' => (string)($c['texto_final'] ?? ''),
            'hash_texto' => (string)$c['texto_hash'],
            'expirado' => $expirado && !$jaAssinou,
            'ja_assinou' => $jaAssinou,
            'exigir_documento' => !empty($config['exigir_documento_assinatura']),
            'assinaturas' => array_map(fn($a) => ['papel' => (string)$a['papel'],
                'nome' => (string)$a['nome'], 'assinado_em' => $a['assinado_em']], $assinaturas),
            'aviso' => 'Aceitação eletrônica simples: ficam registrados nome, documento, '
                . 'data, hora, IP e o código de verificação (hash) do texto. '
                . 'Não é certificado digital ICP-Brasil.',
        ];
        if ($route === 'contratos/publico') {
            if ($method !== 'GET') return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use GET nesta rota.']];
            return [200, ['contrato' => $publico]];
        }
        // POST contratos/publico_assinar
        if ($method !== 'POST') return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use POST nesta rota.']];
        if ($jaAssinou) {
            return [200, ['contrato' => $publico, 'ja_assinou' => true,
                'avisos' => ['Este contrato já foi aceito por este link.']]];
        }
        if ((string)$c['status'] !== 'aguardando_assinatura') {
            return [422, ['code' => 'VALIDATION',
                'message' => 'Este contrato não está aguardando assinatura. Fale com a empresa.']];
        }
        if ($expirado) {
            return [422, ['code' => 'VALIDATION',
                'message' => 'Este link de assinatura expirou. Peça um novo para a empresa.']];
        }
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 200);
        $documento = mb_substr(trim((string)($body['documento'] ?? '')), 0, 30);
        $email = mb_substr(trim((string)($body['email'] ?? '')), 0, 160);
        if (mb_strlen($nome) < 3) {
            return [422, ['code' => 'VALIDATION', 'message' => 'Informe seu nome completo para aceitar o contrato.']];
        }
        if (!empty($config['exigir_documento_assinatura'])
                && strlen(preg_replace('/\D+/', '', $documento) ?? '') < 11) {
            return [422, ['code' => 'VALIDATION', 'message' => 'Informe seu CPF ou CNPJ para aceitar o contrato.']];
        }
        if (empty($body['aceitou'])) {
            return [422, ['code' => 'VALIDATION',
                'message' => 'Marque que você leu e aceita o contrato para assinar.']];
        }
        $ipFinal = mb_substr(trim((string)($body['ip'] ?? '')) ?: $ip, 0, 64);
        if (!filter_var($ipFinal, FILTER_VALIDATE_IP)) $ipFinal = mb_substr($ip, 0, 64);
        $uaFinal = mb_substr(trim((string)($body['user_agent'] ?? '')) ?: $userAgent, 0, 400);
        $hashTexto = hash('sha256', (string)($c['texto_final'] ?? ''));
        pdvDbExec($conn, "INSERT INTO `{$p}contratos_assinaturas`
            (contrato_id, papel, nome, documento, email, ip, user_agent, hash_texto, aceitou, origem)
            VALUES (?, 'contratante', ?, ?, ?, ?, ?, ?, 1, 'publico')",
            [(int)$c['id'], $nome, $documento, $email, $ipFinal, $uaFinal, $hashTexto]);
        $novoStatus = (!empty($c['inicio']) && (string)$c['inicio'] <= date('Y-m-d'))
            ? 'vigente' : 'assinado';
        pdvDbExec($conn, "UPDATE `{$p}contratos` SET status = ?, assinado_em = NOW(),
            token_usado_em = NOW() WHERE id = ?", [$novoStatus, (int)$c['id']]);
        pdvDbExec($conn, "INSERT INTO `{$p}contratos_eventos`
            (contrato_id, tipo, titulo, descricao, usuario_nome)
            VALUES (?, 'assinatura', 'Contrato aceito pelo link público', ?, ?)",
            [(int)$c['id'],
             'Aceitação eletrônica simples de ' . $nome . ' (IP ' . $ipFinal . ', hash '
                . substr($hashTexto, 0, 12) . '…). Não é certificado ICP-Brasil.',
             $nome]);
        $publico['status'] = $novoStatus;
        $publico['ja_assinou'] = true;
        $publico['assinaturas'][] = ['papel' => 'contratante', 'nome' => $nome,
            'assinado_em' => date('Y-m-d H:i:s')];
        return [200, ['contrato' => $publico, 'assinado' => true, 'avisos' => []]];
    } catch (Throwable $e) {
        return [500, ['code' => 'CONTRATOS_ERROR',
            'message' => 'Falha ao processar a assinatura. Tente de novo; se repetir, fale com a empresa.']];
    } finally {
        $conn->close();
    }
}

function moduleApiContratos(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'contratos/')) return null;
    // Rotas públicas são tratadas antes da chave (contratosPublico);
    // aqui elas nunca chegam com chave de módulo.
    if (in_array($route, ['contratos/publico', 'contratos/publico_assinar'], true)) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== 'mapos-contratos') {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas contratos/* são do módulo Contratos.']];
    }
    $metodos = [
        'contratos/config' => ['GET'], 'contratos/painel' => ['GET'],
        'contratos/lista' => ['GET'], 'contratos/detalhe' => ['GET'],
        'contratos/salvar' => ['POST'], 'contratos/duplicar' => ['POST'],
        'contratos/excluir' => ['POST'],
        'contratos/enviar_assinatura' => ['POST'],
        'contratos/revogar_link' => ['POST'],
        'contratos/assinar_interno' => ['POST'],
        'contratos/status' => ['POST'],
        'contratos/modelos' => ['GET'], 'contratos/modelo_salvar' => ['POST'],
        'contratos/modelo_excluir' => ['POST'],
        'contratos/clientes' => ['GET'], 'contratos/empresa' => ['GET'],
        'contratos/modulos_vinculo' => ['GET'],
        'contratos/anexo_salvar' => ['POST'], 'contratos/anexo' => ['GET'],
        'contratos/anexo_excluir' => ['POST'],
        'contratos/cobrancas' => ['GET'], 'contratos/cobranca_gerar' => ['POST'],
        'contratos/cobranca_status' => ['POST'],
        'contratos/relatorios' => ['GET'], 'contratos/exportar' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Contratos não encontrada.']];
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
    $ctxFull = array_merge($ctx, $inst);
    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioNome = mb_substr(trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? '')), 0, 120);
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $config = contratosConfig($db, $inst, $ctx);
    $ehAdminBase = $usuarioId === 1
        || !empty($body['usuario_admin']) || !empty($query['usuario_admin'])
        || inventarioUsuarioTemPermissao($conn, $usuarioId, 'cSistema');
    $tem = fn(string $codigo): bool => $ehAdminBase
        || inventarioUsuarioTemPermissao($conn, $usuarioId, $codigo);
    $podeVer = $tem('pmContratos') || $tem('pmContratosGestao')
        || $tem('pmContratosFinanceiro') || $tem('pmContratosRelatorios');
    $podeGestao = $tem('pmContratosGestao');
    $podeFinanceiro = $tem('pmContratosFinanceiro') || $podeGestao;
    $podeRelatorios = $tem('pmContratosRelatorios');
    $podeExportar = $tem('pmContratosExportar');
    $financeiroInstalado = function_exists('pmModuloInstaladoNaBase')
        && pmModuloInstaladoNaBase($db, $instId, 'mapos-faturamento');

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
    $evento = function (int $cid, string $tipo, string $titulo, string $descricao = '')
            use ($conn, $p, $usuarioId, $usuarioNome): void {
        pdvDbExec($conn, "INSERT INTO `{$p}contratos_eventos`
            (contrato_id, tipo, titulo, descricao, usuarios_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?)",
            [$cid, $tipo, mb_substr($titulo, 0, 200), mb_substr($descricao, 0, 600),
             $usuarioId ?: null, $usuarioNome]);
    };
    // Status automático: assinado que já começou vira vigente;
    // vigente/assinado vencido renova (se automático) ou vence.
    $sincronizarStatus = function () use ($conn, $p, $evento): void {
        $hoje = date('Y-m-d');
        pdvDbExec($conn, "UPDATE `{$p}contratos` SET status = 'vigente'
            WHERE status = 'assinado' AND inicio IS NOT NULL AND inicio <= ?", [$hoje]);
        $vencidos = pdvDbAll($conn, "SELECT id, numero, fim, renovacao_automatica, renovacao_meses
            FROM `{$p}contratos` WHERE status IN ('assinado','vigente')
              AND fim IS NOT NULL AND fim < ?", [$hoje]);
        foreach ($vencidos as $v) {
            if (!empty($v['renovacao_automatica'])) {
                $fim = (string)$v['fim'];
                $meses = max(1, (int)$v['renovacao_meses']);
                $voltas = 0;
                while ($fim < $hoje && $voltas < 40) {
                    $fim = date('Y-m-d', strtotime($fim . ' +' . $meses . ' months'));
                    $voltas++;
                }
                pdvDbExec($conn, "UPDATE `{$p}contratos` SET fim = ?, status = 'vigente'
                    WHERE id = ?", [$fim, (int)$v['id']]);
                $evento((int)$v['id'], 'renovacao', 'Contrato renovado automaticamente',
                    'Nova vigência até ' . date('d/m/Y', strtotime($fim)) . '.');
            } else {
                pdvDbExec($conn, "UPDATE `{$p}contratos` SET status = 'vencido' WHERE id = ?",
                    [(int)$v['id']]);
                $evento((int)$v['id'], 'vencimento', 'Contrato vencido',
                    'Vigência terminou em ' . date('d/m/Y', strtotime((string)$v['fim'])) . '.');
            }
        }
        // Cobrança pendente vencida aparece como vencida.
        pdvDbExec($conn, "UPDATE `{$p}contratos_cobrancas` SET status = 'vencido'
            WHERE status = 'pendente' AND vencimento < ?", [$hoje]);
    };
    $contratoOut = function (array $r, bool $completo = false) use ($config): array {
        $rotulos = contratosRotulos();
        $clausulas = json_decode((string)($r['clausulas_json'] ?? ''), true);
        $diasParaVencer = null;
        if (!empty($r['fim'])) {
            $diasParaVencer = (int)floor((strtotime((string)$r['fim']) - strtotime(date('Y-m-d'))) / 86400);
        }
        $out = ['id' => (int)$r['id'], 'numero' => (string)$r['numero'],
            'modelo_id' => empty($r['modelo_id']) ? null : (int)$r['modelo_id'],
            'tipo' => (string)$r['tipo'],
            'tipo_rotulo' => $rotulos['tipo'][(string)$r['tipo']] ?? (string)$r['tipo'],
            'titulo' => (string)$r['titulo'], 'status' => (string)$r['status'],
            'status_rotulo' => $rotulos['status'][(string)$r['status']] ?? (string)$r['status'],
            'cliente_id' => empty($r['cliente_id']) ? null : (int)$r['cliente_id'],
            'contratante_nome' => (string)$r['contratante_nome'],
            'contratante_documento' => (string)$r['contratante_documento'],
            'contratado_nome' => (string)$r['contratado_nome'],
            'valor' => round((float)$r['valor'], 2),
            'periodicidade' => (string)$r['periodicidade'],
            'periodicidade_rotulo' => $rotulos['periodicidade'][(string)$r['periodicidade']] ?? (string)$r['periodicidade'],
            'dia_vencimento' => (int)$r['dia_vencimento'],
            'forma_pagamento' => (string)$r['forma_pagamento'],
            'inicio' => $r['inicio'], 'fim' => $r['fim'],
            'dias_para_vencer' => $diasParaVencer,
            'vencendo' => in_array((string)$r['status'], ['vigente', 'assinado'], true)
                && $diasParaVencer !== null && $diasParaVencer >= 0
                && $diasParaVencer <= (int)$config['alerta_vencimento_dias'],
            'renovacao_automatica' => !empty($r['renovacao_automatica']),
            'renovacao_meses' => (int)$r['renovacao_meses'],
            'modulo_slug' => (string)$r['modulo_slug'],
            'modulo_nome' => (string)$r['modulo_nome'],
            'licenca_ref' => (string)$r['licenca_ref'],
            'assinado_em' => $r['assinado_em'], 'enviado_em' => $r['enviado_em'],
            'token_expira_em' => $r['token_expira_em'],
            'link_ativo' => (string)$r['token_hash'] !== '' && empty($r['token_usado_em']),
            'link_expirado' => (string)$r['token_hash'] !== '' && empty($r['token_usado_em'])
                && !empty($r['token_expira_em']) && (string)$r['token_expira_em'] < date('Y-m-d H:i:s'),
            'financeiro_ativo' => !empty($r['financeiro_ativo']),
            'created_at' => $r['created_at'], 'updated_at' => $r['updated_at']];
        if ($completo) {
            $out += [
                'contratante_email' => (string)$r['contratante_email'],
                'contratante_telefone' => (string)$r['contratante_telefone'],
                'contratante_endereco' => (string)$r['contratante_endereco'],
                'contratante_representante' => (string)$r['contratante_representante'],
                'contratado_documento' => (string)$r['contratado_documento'],
                'contratado_email' => (string)$r['contratado_email'],
                'contratado_telefone' => (string)$r['contratado_telefone'],
                'contratado_endereco' => (string)$r['contratado_endereco'],
                'contratado_representante' => (string)$r['contratado_representante'],
                'objeto' => (string)($r['objeto'] ?? ''),
                'aviso_previo_dias' => (int)$r['aviso_previo_dias'],
                'multa_rescisao_pct' => round((float)$r['multa_rescisao_pct'], 2),
                'multa_atraso_pct' => round((float)$r['multa_atraso_pct'], 2),
                'juros_mes_pct' => round((float)$r['juros_mes_pct'], 2),
                'reajuste_indice' => (string)$r['reajuste_indice'],
                'clausulas' => is_array($clausulas) ? $clausulas : [],
                'texto' => (string)($r['texto_final'] ?? '') !== ''
                    ? (string)$r['texto_final'] : contratosTextoFinal($r, $config),
                'texto_congelado' => (string)($r['texto_final'] ?? '') !== '',
                'texto_hash' => (string)$r['texto_hash'],
                'encerrado_em' => $r['encerrado_em'],
                'encerrado_motivo' => (string)$r['encerrado_motivo'],
                'multa_rescisao_valor' => round((float)$r['multa_rescisao_valor'], 2),
                'observacoes' => (string)$r['observacoes'],
                'usuario_nome' => (string)$r['usuario_nome']];
        }
        return $out;
    };
    $buscarContrato = function (int $id) use ($conn, $p): ?array {
        return $id ? pdvDbOne($conn, "SELECT * FROM `{$p}contratos` WHERE id = ? LIMIT 1", [$id]) : null;
    };
    $empresaBase = function () use ($conn, $inst, $db, $instId): array {
        $empresa = ['nome' => trim((string)($inst['name'] ?? '')), 'documento' => '',
            'telefone' => '', 'email' => '', 'endereco' => '', 'cidade' => '', 'uf' => ''];
        try {
            if (function_exists('pmEmpresaBase')) {
                $e = pmEmpresaBase($db, $instId);
            } elseif (function_exists('relatoriosEmpresa')) {
                $e = relatoriosEmpresa($conn, $inst);
            } else {
                $e = [];
            }
            foreach (array_keys($empresa) as $k) {
                if (trim((string)($e[$k] ?? '')) !== '') $empresa[$k] = trim((string)$e[$k]);
            }
        } catch (Throwable $e) { /* empresa é pré-preenchimento */ }
        return $empresa;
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

    try {
    ensureContratosSchema($conn, $p);
    $sincronizarStatus();
    switch ($route) {
    case 'contratos/config': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos). Peça a um administrador para liberar no grupo do usuário.', 403);
        return [200, ['config' => $config, 'rotulos' => contratosRotulos(),
            'empresa' => $empresaBase(),
            'financeiro_instalado' => $financeiroInstalado,
            'usuario' => ['id' => $usuarioId, 'nome' => $usuarioNome,
                'pode_ver' => $podeVer, 'pode_gestao' => $podeGestao,
                'pode_financeiro' => $podeFinanceiro,
                'pode_relatorios' => $podeRelatorios,
                'pode_exportar' => $podeExportar, 'admin' => $ehAdminBase]]];
    }
    case 'contratos/empresa': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        return [200, ['empresa' => $empresaBase()]];
    }
    case 'contratos/painel': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        $porStatus = [];
        foreach (pdvDbAll($conn, "SELECT status, COUNT(*) qtd FROM `{$p}contratos` GROUP BY status") as $r) {
            $porStatus[(string)$r['status']] = (int)$r['qtd'];
        }
        $porTipo = pdvDbAll($conn, "SELECT tipo, COUNT(*) qtd,
                COALESCE(SUM(CASE WHEN status IN ('vigente','assinado') THEN valor ELSE 0 END),0) valor
            FROM `{$p}contratos` GROUP BY tipo ORDER BY qtd DESC");
        // Receita recorrente equivalente por mês (vigentes/assinados).
        $fator = ['mensal' => 1.0, 'trimestral' => 1 / 3, 'semestral' => 1 / 6,
            'anual' => 1 / 12, 'unico' => 0.0];
        $recorrenteMes = 0.0;
        foreach (pdvDbAll($conn, "SELECT periodicidade, COALESCE(SUM(valor),0) total
                FROM `{$p}contratos` WHERE status IN ('vigente','assinado')
                GROUP BY periodicidade") as $r) {
            $recorrenteMes += (float)$r['total'] * ($fator[(string)$r['periodicidade']] ?? 0);
        }
        $alertaDias = (int)$config['alerta_vencimento_dias'];
        $vencendo = pdvDbAll($conn, "SELECT * FROM `{$p}contratos`
            WHERE status IN ('vigente','assinado') AND fim IS NOT NULL
              AND fim BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
            ORDER BY fim LIMIT 50", [$alertaDias]);
        $aguardando = pdvDbAll($conn, "SELECT * FROM `{$p}contratos`
            WHERE status = 'aguardando_assinatura' ORDER BY enviado_em LIMIT 50");
        $cobrancas = pdvDbOne($conn, "SELECT
                COALESCE(SUM(CASE WHEN status IN ('pendente','vencido') THEN valor ELSE 0 END),0) aberto,
                COALESCE(SUM(CASE WHEN status = 'vencido' THEN valor ELSE 0 END),0) vencido,
                COALESCE(SUM(CASE WHEN status = 'pago'
                    AND DATE_FORMAT(COALESCE(pago_em, vencimento), '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
                    THEN valor ELSE 0 END),0) recebido_mes,
                SUM(status = 'vencido') qtd_vencidas
            FROM `{$p}contratos_cobrancas`") ?: [];
        $alertas = [];
        foreach ($vencendo as $v) {
            $alertas[] = ['tipo' => 'vencimento', 'contrato_id' => (int)$v['id'],
                'texto' => 'Contrato ' . $v['numero'] . ' (' . $v['contratante_nome']
                    . ') vence em ' . date('d/m/Y', strtotime((string)$v['fim'])) . '.'];
        }
        foreach ($aguardando as $a) {
            $expirado = !empty($a['token_expira_em'])
                && (string)$a['token_expira_em'] < date('Y-m-d H:i:s');
            $alertas[] = ['tipo' => 'assinatura', 'contrato_id' => (int)$a['id'],
                'texto' => 'Contrato ' . $a['numero'] . ' (' . $a['contratante_nome']
                    . ') aguardando assinatura' . ($expirado ? ' — link expirado, reenvie.' : '.')];
        }
        if ((int)($cobrancas['qtd_vencidas'] ?? 0) > 0) {
            $alertas[] = ['tipo' => 'cobranca', 'contrato_id' => null,
                'texto' => (int)$cobrancas['qtd_vencidas'] . ' cobrança(s) de contrato vencida(s), somando R$ '
                    . number_format((float)($cobrancas['vencido'] ?? 0), 2, ',', '.') . '.'];
        }
        return [200, ['por_status' => $porStatus,
            'por_tipo' => array_map(fn($r) => ['tipo' => (string)$r['tipo'],
                'qtd' => (int)$r['qtd'], 'valor' => round((float)$r['valor'], 2)], $porTipo),
            'recorrente_mes' => round($recorrenteMes, 2),
            'cobrancas' => ['aberto' => round((float)($cobrancas['aberto'] ?? 0), 2),
                'vencido' => round((float)($cobrancas['vencido'] ?? 0), 2),
                'recebido_mes' => round((float)($cobrancas['recebido_mes'] ?? 0), 2),
                'qtd_vencidas' => (int)($cobrancas['qtd_vencidas'] ?? 0)],
            'vencendo' => array_map(fn($r) => $contratoOut($r), $vencendo),
            'aguardando' => array_map(fn($r) => $contratoOut($r), $aguardando),
            'alertas' => $alertas, 'alerta_dias' => $alertaDias,
            'financeiro_instalado' => $financeiroInstalado]];
    }
    case 'contratos/lista': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        $busca = $texto($query['busca'] ?? '', 120);
        $status = $texto($query['status'] ?? '', 30);
        $tipo = $texto($query['tipo'] ?? '', 40);
        $clienteId = (int)($query['cliente_id'] ?? 0);
        $where = []; $params = [];
        if ($busca !== '') {
            $where[] = '(numero LIKE ? OR titulo LIKE ? OR contratante_nome LIKE ?
                OR contratante_documento LIKE ? OR modulo_nome LIKE ? OR licenca_ref LIKE ?)';
            for ($i = 0; $i < 6; $i++) $params[] = '%' . $busca . '%';
        }
        if ($status !== '') { $where[] = 'status = ?'; $params[] = $status; }
        if ($tipo !== '') { $where[] = 'tipo = ?'; $params[] = $tipo; }
        if ($clienteId) { $where[] = 'cliente_id = ?'; $params[] = $clienteId; }
        $sql = "SELECT * FROM `{$p}contratos`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY FIELD(status, \'aguardando_assinatura\',\'vigente\',\'assinado\',\'rascunho\',\'vencido\',\'encerrado\'), fim IS NULL, fim, id DESC LIMIT 500';
        $rows = pdvDbAll($conn, $sql, $params);
        return [200, ['contratos' => array_map(fn($r) => $contratoOut($r), $rows)]];
    }
    case 'contratos/detalhe': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        $c = $buscarContrato((int)($query['id'] ?? 0));
        if (!$c) return $err('Contrato não encontrado.', 404);
        $assinaturas = pdvDbAll($conn, "SELECT id, papel, nome, documento, email, ip,
                hash_texto, origem, assinado_em FROM `{$p}contratos_assinaturas`
            WHERE contrato_id = ? ORDER BY id", [(int)$c['id']]);
        $anexos = pdvDbAll($conn, "SELECT id, nome, mime, tamanho, usuario_nome, created_at
            FROM `{$p}contratos_anexos` WHERE contrato_id = ? ORDER BY created_at DESC",
            [(int)$c['id']]);
        $cobrancas = pdvDbAll($conn, "SELECT * FROM `{$p}contratos_cobrancas`
            WHERE contrato_id = ? ORDER BY vencimento", [(int)$c['id']]);
        $eventos = pdvDbAll($conn, "SELECT tipo, titulo, descricao, usuario_nome, created_at
            FROM `{$p}contratos_eventos` WHERE contrato_id = ? ORDER BY id DESC LIMIT 100",
            [(int)$c['id']]);
        return [200, ['contrato' => $contratoOut($c, true),
            'assinaturas' => array_map(fn($a) => ['id' => (int)$a['id'],
                'papel' => (string)$a['papel'], 'nome' => (string)$a['nome'],
                'documento' => (string)$a['documento'], 'email' => (string)$a['email'],
                'ip' => (string)$a['ip'], 'hash_texto' => (string)$a['hash_texto'],
                'origem' => (string)$a['origem'], 'assinado_em' => $a['assinado_em']], $assinaturas),
            'anexos' => array_map(fn($a) => ['id' => (int)$a['id'],
                'nome' => (string)$a['nome'], 'mime' => (string)$a['mime'],
                'tamanho' => (int)$a['tamanho'], 'usuario_nome' => (string)$a['usuario_nome'],
                'created_at' => $a['created_at']], $anexos),
            'cobrancas' => array_map(fn($cb) => ['id' => (int)$cb['id'],
                'competencia' => (string)$cb['competencia'],
                'valor' => round((float)$cb['valor'], 2),
                'vencimento' => $cb['vencimento'], 'status' => (string)$cb['status'],
                'lancamento_id' => empty($cb['lancamento_id']) ? null : (int)$cb['lancamento_id'],
                'financeiro_status' => (string)$cb['financeiro_status'],
                'pago_em' => $cb['pago_em'], 'erro' => (string)$cb['erro']], $cobrancas),
            'eventos' => $eventos,
            'financeiro_instalado' => $financeiroInstalado]];
    }
    case 'contratos/salvar': {
        if (!$podeGestao) return $err('Criar/editar contrato exige Contratos — gestão (pmContratosGestao).', 403);
        $id = (int)($body['id'] ?? 0);
        $atual = $id ? $buscarContrato($id) : null;
        if ($id && !$atual) return $err('Contrato não encontrado.', 404);
        if ($atual && (string)$atual['status'] !== 'rascunho') {
            return $err('Contrato já enviado/assinado não pode ser editado (o texto está congelado). Duplique para fazer um novo.');
        }
        $modeloId = (int)($body['modelo_id'] ?? ($atual['modelo_id'] ?? 0));
        $modelo = $modeloId ? pdvDbOne($conn,
            "SELECT * FROM `{$p}contratos_modelos` WHERE id = ? LIMIT 1", [$modeloId]) : null;
        $empresa = $empresaBase();
        $tipo = $texto($body['tipo'] ?? ($atual['tipo'] ?? ($modelo['tipo'] ?? 'prestacao_servicos')), 40);
        if (!isset(contratosRotulos()['tipo'][$tipo])) $tipo = 'outro';
        $titulo = $texto($body['titulo'] ?? ($atual['titulo'] ?? ''), 200);
        if ($titulo === '') {
            $titulo = $modelo ? (string)$modelo['nome'] : 'Contrato de prestação de serviços';
        }
        $parte = function (string $prefixo, array $padraoEmpresa = []) use ($body, $atual, $texto): array {
            $out = [];
            foreach (['nome' => 200, 'documento' => 30, 'email' => 160, 'telefone' => 30,
                    'endereco' => 400, 'representante' => 160] as $campo => $max) {
                $chave = $prefixo . '_' . $campo;
                $valor = $texto($body[$chave] ?? ($atual[$chave] ?? ''), $max);
                if ($valor === '' && isset($padraoEmpresa[$campo])) {
                    $valor = $texto($padraoEmpresa[$campo], $max);
                }
                $out[$chave] = $valor;
            }
            return $out;
        };
        $contratante = $parte('contratante');
        // Contratada nasce da empresa/base; o que foi digitado fica.
        $contratado = $parte('contratado', ['nome' => $empresa['nome'],
            'documento' => $empresa['documento'], 'email' => $empresa['email'],
            'telefone' => $empresa['telefone'], 'endereco' => $empresa['endereco']]);
        if ($contratante['contratante_nome'] === '') {
            return $err('Informe quem é o contratante (cliente). Busque o cliente cadastrado ou digite o nome.');
        }
        if ($contratado['contratado_nome'] === '') {
            return $err('Informe a empresa contratada. Ela vem do emitente da base; confira o cadastro da empresa no MapOS.');
        }
        $objeto = mb_substr(trim((string)($body['objeto']
            ?? ($atual['objeto'] ?? ($modelo['objeto_padrao'] ?? '')))), 0, 5000);
        if ($objeto === '') return $err('Descreva o objeto do contrato (o que será prestado/licenciado).');
        $valor = $dinheiro($body['valor'] ?? ($atual['valor'] ?? ($modelo['valor_padrao'] ?? 0)));
        if ($valor < 0) return $err('Valor do contrato não pode ser negativo.');
        $periodicidade = $texto($body['periodicidade']
            ?? ($atual['periodicidade'] ?? ($modelo['periodicidade_padrao'] ?? 'mensal')), 20);
        if (!isset(contratosRotulos()['periodicidade'][$periodicidade])) $periodicidade = 'mensal';
        $inicio = $dataValida($body['inicio'] ?? ($atual['inicio'] ?? date('Y-m-d')));
        $fim = $dataValida($body['fim'] ?? ($atual['fim'] ?? null));
        if (!$fim && $inicio) {
            $meses = (int)($modelo['vigencia_meses_padrao'] ?? $config['renovacao_meses_padrao']);
            $fim = date('Y-m-d', strtotime($inicio . ' +' . max(1, $meses) . ' months -1 day'));
        }
        if ($inicio && $fim && $fim < $inicio) {
            return $err('A data final da vigência está antes do início. Confira as datas.');
        }
        $clausulas = $body['clausulas'] ?? null;
        if (!is_array($clausulas) || !$clausulas) {
            $clausulas = $atual ? json_decode((string)$atual['clausulas_json'], true) : null;
        }
        if (!is_array($clausulas) || !$clausulas) {
            $clausulas = $modelo ? json_decode((string)$modelo['clausulas_json'], true) : null;
        }
        if (!is_array($clausulas) || !$clausulas) $clausulas = contratosClausulasComuns();
        $clausulasLimpa = [];
        foreach (array_slice($clausulas, 0, 60) as $cl) {
            if (!is_array($cl)) continue;
            $t = $texto($cl['titulo'] ?? '', 200);
            $x = mb_substr(trim((string)($cl['texto'] ?? '')), 0, 8000);
            if ($t === '' && $x === '') continue;
            $clausulasLimpa[] = ['titulo' => $t, 'texto' => $x];
        }
        if (!$clausulasLimpa) return $err('O contrato precisa de pelo menos uma cláusula.');
        $dados = array_merge($contratante, $contratado, [
            'modelo_id' => $modeloId ?: null, 'tipo' => $tipo, 'titulo' => $titulo,
            'cliente_id' => !empty($body['cliente_id']) ? (int)$body['cliente_id']
                : (empty($atual['cliente_id']) ? null : (int)$atual['cliente_id']),
            'objeto' => $objeto, 'valor' => $valor, 'periodicidade' => $periodicidade,
            'dia_vencimento' => max(1, min(31, (int)($body['dia_vencimento'] ?? ($atual['dia_vencimento'] ?? 10)))),
            'forma_pagamento' => $texto($body['forma_pagamento']
                ?? ($atual['forma_pagamento'] ?? $config['forma_pagamento_padrao']), 60) ?: 'Pix',
            'inicio' => $inicio, 'fim' => $fim,
            'renovacao_automatica' => !empty($body['renovacao_automatica']) ? 1 : 0,
            'renovacao_meses' => max(1, min(120, (int)($body['renovacao_meses']
                ?? ($atual['renovacao_meses'] ?? $config['renovacao_meses_padrao'])))),
            'aviso_previo_dias' => max(0, min(365, (int)($body['aviso_previo_dias']
                ?? ($atual['aviso_previo_dias'] ?? $config['aviso_previo_dias'])))),
            'multa_rescisao_pct' => max(0, min(100, $dinheiro($body['multa_rescisao_pct']
                ?? ($atual['multa_rescisao_pct'] ?? $config['multa_rescisao_pct'])))),
            'multa_atraso_pct' => max(0, min(100, $dinheiro($body['multa_atraso_pct']
                ?? ($atual['multa_atraso_pct'] ?? $config['multa_atraso_pct'])))),
            'juros_mes_pct' => max(0, min(100, $dinheiro($body['juros_mes_pct']
                ?? ($atual['juros_mes_pct'] ?? $config['juros_mes_pct'])))),
            'reajuste_indice' => $texto($body['reajuste_indice'] ?? ($atual['reajuste_indice'] ?? 'IPCA'), 60) ?: 'IPCA',
            'modulo_slug' => $texto($body['modulo_slug'] ?? ($atual['modulo_slug'] ?? ''), 80),
            'modulo_nome' => $texto($body['modulo_nome'] ?? ($atual['modulo_nome'] ?? ''), 160),
            'licenca_ref' => $texto($body['licenca_ref'] ?? ($atual['licenca_ref'] ?? ''), 160),
            'clausulas_json' => json_encode($clausulasLimpa, JSON_UNESCAPED_UNICODE),
            'financeiro_ativo' => !isset($body['financeiro_ativo']) || !empty($body['financeiro_ativo']) ? 1 : 0,
            'observacoes' => $texto($body['observacoes'] ?? ($atual['observacoes'] ?? ''), 1000),
        ]);
        $colunas = array_keys($dados);
        if ($atual) {
            $set = implode(', ', array_map(fn($c) => "`{$c}` = ?", $colunas));
            pdvDbExec($conn, "UPDATE `{$p}contratos` SET {$set},
                usuarios_id = ?, usuario_nome = ? WHERE id = ?",
                array_merge(array_values($dados), [$usuarioId ?: null, $usuarioNome, $id]));
            $evento($id, 'edicao', 'Contrato editado (rascunho)');
            $row = $buscarContrato($id);
            return [200, ['contrato' => $contratoOut($row, true), 'avisos' => []]];
        }
        // Número sequencial por ano: CTR-2026-0001 (prefixo configurável).
        $ano = date('Y');
        $prefixo = (string)$config['prefixo_numero'];
        $ultimo = pdvDbOne($conn, "SELECT numero FROM `{$p}contratos`
            WHERE numero LIKE ? ORDER BY numero DESC LIMIT 1",
            [$prefixo . '-' . $ano . '-%']);
        $seq = 1;
        if ($ultimo && preg_match('/-(\d+)$/', (string)$ultimo['numero'], $mm)) {
            $seq = (int)$mm[1] + 1;
        }
        $novoId = 0; $numero = '';
        for ($tentativa = 0; $tentativa < 5 && !$novoId; $tentativa++) {
            $numero = $prefixo . '-' . $ano . '-' . str_pad((string)($seq + $tentativa), 4, '0', STR_PAD_LEFT);
            try {
                $novoId = pdvDbExec($conn, "INSERT INTO `{$p}contratos`
                    (numero, status, " . implode(', ', array_map(fn($c) => "`{$c}`", $colunas)) . ",
                     usuarios_id, usuario_nome)
                    VALUES (?, 'rascunho', " . implode(', ', array_fill(0, count($colunas), '?')) . ", ?, ?)",
                    array_merge([$numero], array_values($dados), [$usuarioId ?: null, $usuarioNome]));
            } catch (Throwable $e) {
                if ($tentativa === 4) throw $e;
            }
        }
        $evento($novoId, 'criacao', 'Contrato criado', 'Número ' . $numero . ' (rascunho).');
        $row = $buscarContrato($novoId);
        return [201, ['contrato' => $contratoOut($row, true), 'avisos' => []]];
    }
    case 'contratos/duplicar': {
        if (!$podeGestao) return $err('Duplicar contrato exige Contratos — gestão (pmContratosGestao).', 403);
        $c = $buscarContrato((int)($body['id'] ?? 0));
        if (!$c) return $err('Contrato não encontrado.', 404);
        $ano = date('Y');
        $prefixo = (string)$config['prefixo_numero'];
        $ultimo = pdvDbOne($conn, "SELECT numero FROM `{$p}contratos`
            WHERE numero LIKE ? ORDER BY numero DESC LIMIT 1", [$prefixo . '-' . $ano . '-%']);
        $seq = ($ultimo && preg_match('/-(\d+)$/', (string)$ultimo['numero'], $mm))
            ? (int)$mm[1] + 1 : 1;
        $numero = $prefixo . '-' . $ano . '-' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
        $copiar = ['modelo_id','tipo','titulo','cliente_id','contratante_nome',
            'contratante_documento','contratante_email','contratante_telefone',
            'contratante_endereco','contratante_representante','contratado_nome',
            'contratado_documento','contratado_email','contratado_telefone',
            'contratado_endereco','contratado_representante','objeto','valor',
            'periodicidade','dia_vencimento','forma_pagamento','inicio','fim',
            'renovacao_automatica','renovacao_meses','aviso_previo_dias',
            'multa_rescisao_pct','multa_atraso_pct','juros_mes_pct','reajuste_indice',
            'modulo_slug','modulo_nome','licenca_ref','clausulas_json',
            'financeiro_ativo','observacoes'];
        $valores = array_map(fn($col) => $c[$col] ?? null, $copiar);
        $novoId = pdvDbExec($conn, "INSERT INTO `{$p}contratos`
            (numero, status, " . implode(', ', array_map(fn($col) => "`{$col}`", $copiar)) . ",
             usuarios_id, usuario_nome)
            VALUES (?, 'rascunho', " . implode(', ', array_fill(0, count($copiar), '?')) . ", ?, ?)",
            array_merge([$numero], $valores, [$usuarioId ?: null, $usuarioNome]));
        $evento($novoId, 'criacao', 'Contrato duplicado',
            'Cópia do contrato ' . $c['numero'] . ' como rascunho ' . $numero . '.');
        return [201, ['contrato' => $contratoOut($buscarContrato($novoId), true), 'avisos' => []]];
    }
    case 'contratos/excluir': {
        if (!$podeGestao) return $err('Excluir contrato exige Contratos — gestão (pmContratosGestao).', 403);
        $c = $buscarContrato((int)($body['id'] ?? 0));
        if (!$c) return $err('Contrato não encontrado.', 404);
        if ((string)$c['status'] !== 'rascunho') {
            return $err('Só rascunho pode ser excluído. Contrato enviado/assinado deve ser encerrado, p/ manter o histórico.');
        }
        pdvDbExec($conn, "DELETE FROM `{$p}contratos_anexos` WHERE contrato_id = ?", [(int)$c['id']]);
        pdvDbExec($conn, "DELETE FROM `{$p}contratos_eventos` WHERE contrato_id = ?", [(int)$c['id']]);
        pdvDbExec($conn, "DELETE FROM `{$p}contratos` WHERE id = ?", [(int)$c['id']]);
        return [200, ['excluido' => true, 'avisos' => []]];
    }
    case 'contratos/enviar_assinatura': {
        if (!$podeGestao) return $err('Enviar para assinatura exige Contratos — gestão (pmContratosGestao).', 403);
        $c = $buscarContrato((int)($body['id'] ?? 0));
        if (!$c) return $err('Contrato não encontrado.', 404);
        if (!in_array((string)$c['status'], ['rascunho', 'aguardando_assinatura'], true)) {
            return $err('Este contrato não está em rascunho nem aguardando assinatura.');
        }
        if (trim((string)$c['contratante_nome']) === '' || trim((string)($c['objeto'] ?? '')) === '') {
            return $err('Complete contratante e objeto antes de enviar para assinatura.');
        }
        // Congela o texto final + hash: é esse texto que será aceito.
        $textoFinal = contratosTextoFinal($c, $config);
        $hash = hash('sha256', $textoFinal);
        $token = $instId . '.' . bin2hex(random_bytes(24));
        $expira = date('Y-m-d H:i:s', strtotime('+' . (int)$config['link_assinatura_dias'] . ' days'));
        pdvDbExec($conn, "UPDATE `{$p}contratos` SET status = 'aguardando_assinatura',
            texto_final = ?, texto_hash = ?, token_hash = ?, token_expira_em = ?,
            token_usado_em = NULL, enviado_em = NOW() WHERE id = ?",
            [$textoFinal, $hash, hash('sha256', $token), $expira, (int)$c['id']]);
        $evento((int)$c['id'], 'envio', 'Enviado para assinatura',
            'Link público gerado (expira em ' . date('d/m/Y', strtotime($expira))
            . '); texto congelado com hash ' . substr($hash, 0, 12) . '….');
        $baseUrl = rtrim(trim((string)($inst['url'] ?? '')), '/');
        $baseUrl = preg_replace('#/(index\.php|api(/.*)?)$#', '', $baseUrl) ?? $baseUrl;
        $link = ($baseUrl !== '' ? $baseUrl . '/' : '') . 'assinar-contrato/?t=' . $token;
        return [200, ['contrato' => $contratoOut($buscarContrato((int)$c['id']), true),
            'link_assinatura' => $link, 'token' => $token,
            'expira_em' => $expira,
            'avisos' => ['Envie o link ao cliente. Quem tiver o link pode ler e aceitar o contrato — não repasse para estranhos.']]];
    }
    case 'contratos/revogar_link': {
        if (!$podeGestao) return $err('Revogar link exige Contratos — gestão (pmContratosGestao).', 403);
        $c = $buscarContrato((int)($body['id'] ?? 0));
        if (!$c) return $err('Contrato não encontrado.', 404);
        if ((string)$c['status'] !== 'aguardando_assinatura') {
            return $err('Só contrato aguardando assinatura tem link para revogar.');
        }
        $voltarRascunho = !empty($body['voltar_rascunho']);
        pdvDbExec($conn, "UPDATE `{$p}contratos` SET token_hash = '', token_expira_em = NULL"
            . ($voltarRascunho ? ", status = 'rascunho', texto_final = NULL, texto_hash = ''" : '')
            . " WHERE id = ?", [(int)$c['id']]);
        $evento((int)$c['id'], 'revogacao', 'Link de assinatura revogado',
            $voltarRascunho ? 'Contrato voltou para rascunho e pode ser editado.' : '');
        return [200, ['contrato' => $contratoOut($buscarContrato((int)$c['id']), true), 'avisos' => []]];
    }
    case 'contratos/assinar_interno': {
        if (!$podeGestao) return $err('Assinar pela empresa exige Contratos — gestão (pmContratosGestao).', 403);
        $c = $buscarContrato((int)($body['id'] ?? 0));
        if (!$c) return $err('Contrato não encontrado.', 404);
        if (in_array((string)$c['status'], ['rascunho', 'encerrado'], true)) {
            return $err('Envie o contrato para assinatura antes de assinar pela empresa (o texto precisa estar congelado).');
        }
        $papel = $texto($body['papel'] ?? 'contratado', 20);
        if (!in_array($papel, ['contratado', 'testemunha'], true)) $papel = 'contratado';
        $nome = $texto($body['nome'] ?? ($papel === 'contratado'
            ? ($c['contratado_representante'] ?: $c['contratado_nome']) : ''), 200);
        $documento = $texto($body['documento'] ?? ($papel === 'contratado'
            ? $c['contratado_documento'] : ''), 30);
        if (mb_strlen($nome) < 3) return $err('Informe o nome de quem assina pela empresa.');
        $ja = pdvDbOne($conn, "SELECT id FROM `{$p}contratos_assinaturas`
            WHERE contrato_id = ? AND papel = ? LIMIT 1", [(int)$c['id'], $papel]);
        if ($ja && $papel === 'contratado') {
            return [200, ['ja_assinou' => true,
                'avisos' => ['A empresa já assinou este contrato.']]];
        }
        $hashTexto = hash('sha256', (string)($c['texto_final'] ?? ''));
        pdvDbExec($conn, "INSERT INTO `{$p}contratos_assinaturas`
            (contrato_id, papel, nome, documento, email, ip, user_agent, hash_texto, aceitou, origem)
            VALUES (?, ?, ?, ?, ?, '', '', ?, 1, 'interno')",
            [(int)$c['id'], $papel, $nome, $documento, $texto($body['email'] ?? '', 160), $hashTexto]);
        $evento((int)$c['id'], 'assinatura',
            $papel === 'contratado' ? 'Assinado pela empresa' : 'Testemunha registrada',
            $nome . ' (aceitação eletrônica simples, hash ' . substr($hashTexto, 0, 12) . '…).');
        return [200, ['assinado' => true, 'avisos' => []]];
    }
    case 'contratos/status': {
        if (!$podeGestao) return $err('Mudar status do contrato exige Contratos — gestão (pmContratosGestao).', 403);
        $c = $buscarContrato((int)($body['id'] ?? 0));
        if (!$c) return $err('Contrato não encontrado.', 404);
        $acao = $texto($body['acao'] ?? '', 30);
        if ($acao === 'encerrar') {
            if ((string)$c['status'] === 'encerrado') return $err('Contrato já está encerrado.');
            if ((string)$c['status'] === 'rascunho') return $err('Rascunho não se encerra: exclua ou envie para assinatura.');
            $motivo = $texto($body['motivo'] ?? '', 500);
            // Multa de rescisão: % sobre o valor restante estimado
            // (períodos que faltam até o fim), só informativa.
            $multa = 0.0;
            if (!empty($c['fim']) && (string)$c['fim'] > date('Y-m-d')
                    && (float)$c['multa_rescisao_pct'] > 0) {
                $mesesRestantes = max(0, (strtotime((string)$c['fim']) - time()) / (30.44 * 86400));
                $fator = ['mensal' => 1.0, 'trimestral' => 1 / 3, 'semestral' => 1 / 6,
                    'anual' => 1 / 12, 'unico' => 0.0][(string)$c['periodicidade']] ?? 1.0;
                $multa = round((float)$c['valor'] * $fator * $mesesRestantes
                    * (float)$c['multa_rescisao_pct'] / 100, 2);
            }
            pdvDbExec($conn, "UPDATE `{$p}contratos` SET status = 'encerrado',
                encerrado_em = NOW(), encerrado_motivo = ?, multa_rescisao_valor = ?,
                token_hash = '' WHERE id = ?", [$motivo, $multa, (int)$c['id']]);
            pdvDbExec($conn, "UPDATE `{$p}contratos_cobrancas` SET status = 'cancelado'
                WHERE contrato_id = ? AND status IN ('pendente','vencido')
                  AND vencimento > CURDATE()", [(int)$c['id']]);
            $evento((int)$c['id'], 'encerramento', 'Contrato encerrado',
                ($motivo !== '' ? $motivo . ' ' : '')
                . ($multa > 0 ? 'Multa de rescisão estimada: R$ '
                    . number_format($multa, 2, ',', '.') . '.' : ''));
            return [200, ['contrato' => $contratoOut($buscarContrato((int)$c['id']), true),
                'multa_rescisao_valor' => $multa, 'avisos' => []]];
        }
        if ($acao === 'renovar') {
            if (!in_array((string)$c['status'], ['vigente', 'assinado', 'vencido'], true)) {
                return $err('Só contrato assinado/vigente/vencido pode ser renovado.');
            }
            $meses = max(1, min(120, (int)($body['meses'] ?? $c['renovacao_meses'])));
            $base = (!empty($c['fim']) && (string)$c['fim'] >= date('Y-m-d'))
                ? (string)$c['fim'] : date('Y-m-d');
            $novoFim = date('Y-m-d', strtotime($base . ' +' . $meses . ' months'));
            pdvDbExec($conn, "UPDATE `{$p}contratos` SET fim = ?, status = 'vigente'
                WHERE id = ?", [$novoFim, (int)$c['id']]);
            $evento((int)$c['id'], 'renovacao', 'Contrato renovado',
                'Nova vigência até ' . date('d/m/Y', strtotime($novoFim))
                . ' (+' . $meses . ' meses).');
            return [200, ['contrato' => $contratoOut($buscarContrato((int)$c['id']), true),
                'avisos' => []]];
        }
        if ($acao === 'reativar') {
            if ((string)$c['status'] !== 'encerrado') return $err('Só contrato encerrado pode ser reativado.');
            $novoStatus = (!empty($c['fim']) && (string)$c['fim'] < date('Y-m-d'))
                ? 'vencido' : 'vigente';
            pdvDbExec($conn, "UPDATE `{$p}contratos` SET status = ?,
                encerrado_em = NULL, encerrado_motivo = '' WHERE id = ?",
                [$novoStatus, (int)$c['id']]);
            $evento((int)$c['id'], 'reativacao', 'Contrato reativado');
            return [200, ['contrato' => $contratoOut($buscarContrato((int)$c['id']), true),
                'avisos' => []]];
        }
        return $err('Ação inválida: use encerrar, renovar ou reativar.');
    }
    case 'contratos/modelos': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        $rows = pdvDbAll($conn, "SELECT * FROM `{$p}contratos_modelos`
            ORDER BY sistema DESC, ativo DESC, nome");
        return [200, ['modelos' => array_map(fn($m) => ['id' => (int)$m['id'],
            'chave' => (string)($m['chave'] ?? ''), 'nome' => (string)$m['nome'],
            'tipo' => (string)$m['tipo'], 'descricao' => (string)$m['descricao'],
            'objeto_padrao' => (string)($m['objeto_padrao'] ?? ''),
            'clausulas' => json_decode((string)$m['clausulas_json'], true) ?: [],
            'valor_padrao' => round((float)$m['valor_padrao'], 2),
            'periodicidade_padrao' => (string)$m['periodicidade_padrao'],
            'vigencia_meses_padrao' => (int)$m['vigencia_meses_padrao'],
            'sistema' => !empty($m['sistema']), 'ativo' => !empty($m['ativo'])], $rows)]];
    }
    case 'contratos/modelo_salvar': {
        if (!$podeGestao) return $err('Editar modelo exige Contratos — gestão (pmContratosGestao).', 403);
        $id = (int)($body['id'] ?? 0);
        $atual = $id ? pdvDbOne($conn, "SELECT * FROM `{$p}contratos_modelos` WHERE id = ? LIMIT 1", [$id]) : null;
        if ($id && !$atual) return $err('Modelo não encontrado.', 404);
        $nome = $texto($body['nome'] ?? ($atual['nome'] ?? ''), 160);
        if ($nome === '') return $err('Informe o nome do modelo.');
        $tipo = $texto($body['tipo'] ?? ($atual['tipo'] ?? 'prestacao_servicos'), 40);
        if (!isset(contratosRotulos()['tipo'][$tipo])) $tipo = 'outro';
        $clausulas = $body['clausulas'] ?? null;
        if (!is_array($clausulas) || !$clausulas) {
            $clausulas = $atual ? json_decode((string)$atual['clausulas_json'], true) : contratosClausulasComuns();
        }
        $limpa = [];
        foreach (array_slice((array)$clausulas, 0, 60) as $cl) {
            if (!is_array($cl)) continue;
            $t = $texto($cl['titulo'] ?? '', 200);
            $x = mb_substr(trim((string)($cl['texto'] ?? '')), 0, 8000);
            if ($t === '' && $x === '') continue;
            $limpa[] = ['titulo' => $t, 'texto' => $x];
        }
        if (!$limpa) return $err('O modelo precisa de pelo menos uma cláusula.');
        $periodicidade = $texto($body['periodicidade_padrao']
            ?? ($atual['periodicidade_padrao'] ?? 'mensal'), 20);
        if (!isset(contratosRotulos()['periodicidade'][$periodicidade])) $periodicidade = 'mensal';
        $dados = [$nome, $tipo, $texto($body['descricao'] ?? ($atual['descricao'] ?? ''), 500),
            mb_substr(trim((string)($body['objeto_padrao'] ?? ($atual['objeto_padrao'] ?? ''))), 0, 5000),
            json_encode($limpa, JSON_UNESCAPED_UNICODE),
            $dinheiro($body['valor_padrao'] ?? ($atual['valor_padrao'] ?? 0)),
            $periodicidade,
            max(1, min(120, (int)($body['vigencia_meses_padrao'] ?? ($atual['vigencia_meses_padrao'] ?? 12)))),
            !isset($body['ativo']) || !empty($body['ativo']) ? 1 : 0];
        if ($atual) {
            pdvDbExec($conn, "UPDATE `{$p}contratos_modelos` SET nome = ?, tipo = ?,
                descricao = ?, objeto_padrao = ?, clausulas_json = ?, valor_padrao = ?,
                periodicidade_padrao = ?, vigencia_meses_padrao = ?, ativo = ? WHERE id = ?",
                array_merge($dados, [$id]));
            return [200, ['modelo_id' => $id, 'avisos' => []]];
        }
        $novoId = pdvDbExec($conn, "INSERT INTO `{$p}contratos_modelos`
            (nome, tipo, descricao, objeto_padrao, clausulas_json, valor_padrao,
             periodicidade_padrao, vigencia_meses_padrao, ativo, sistema)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)", $dados);
        return [201, ['modelo_id' => $novoId, 'avisos' => []]];
    }
    case 'contratos/modelo_excluir': {
        if (!$podeGestao) return $err('Excluir modelo exige Contratos — gestão (pmContratosGestao).', 403);
        $id = (int)($body['id'] ?? 0);
        $m = $id ? pdvDbOne($conn, "SELECT * FROM `{$p}contratos_modelos` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$m) return $err('Modelo não encontrado.', 404);
        if (!empty($m['sistema'])) {
            pdvDbExec($conn, "UPDATE `{$p}contratos_modelos` SET ativo = 0 WHERE id = ?", [$id]);
            return [200, ['desativado' => true,
                'avisos' => ['Modelo de fábrica não é apagado: foi desativado e some das opções de novo contrato.']]];
        }
        pdvDbExec($conn, "DELETE FROM `{$p}contratos_modelos` WHERE id = ?", [$id]);
        return [200, ['excluido' => true, 'avisos' => []]];
    }
    case 'contratos/clientes': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        $busca = $texto($query['busca'] ?? '', 120);
        if (mb_strlen($busca) < 2) return [200, ['clientes' => [], 'busca' => $busca]];
        $clientes = [];
        try {
            $cols = function_exists('equipColunas') ? equipColunas($conn, 'clientes') : [];
            $col = fn(string $nome, string $alias): string => isset($cols[strtolower($nome)])
                ? "`{$cols[strtolower($nome)]}` AS `{$alias}`" : "NULL AS `{$alias}`";
            $nomeCol = isset($cols['nomecliente']) ? 'nomeCliente' : 'nome';
            $nomeColReal = $cols[strtolower($nomeCol)] ?? 'nomeCliente';
            $rows = pdvDbAll($conn, "SELECT " . implode(', ', [
                    $col('idClientes', 'id'), $col($nomeCol, 'nome'),
                    $col('documento', 'documento'), $col('email', 'email'),
                    $col('telefone', 'telefone'), $col('celular', 'celular'),
                    $col('rua', 'rua'), $col('numero', 'numero'),
                    $col('bairro', 'bairro'), $col('cidade', 'cidade'),
                    $col('estado', 'uf'), $col('cep', 'cep'),
                    $col('contato', 'contato')])
                . " FROM clientes WHERE `{$nomeColReal}` LIKE ?
                    OR documento LIKE ? ORDER BY 2 LIMIT 20",
                ['%' . $busca . '%', '%' . $busca . '%']);
            foreach ($rows as $r) {
                $endereco = implode(', ', array_filter([
                    trim((string)($r['rua'] ?? '')) . (trim((string)($r['numero'] ?? '')) !== ''
                        ? ', ' . trim((string)$r['numero']) : ''),
                    trim((string)($r['bairro'] ?? '')),
                    trim((string)($r['cidade'] ?? '')) . (trim((string)($r['uf'] ?? '')) !== ''
                        ? '/' . trim((string)$r['uf']) : ''),
                    trim((string)($r['cep'] ?? '')) !== '' ? 'CEP ' . trim((string)$r['cep']) : '']));
                $clientes[] = ['id' => (int)($r['id'] ?? 0), 'nome' => (string)($r['nome'] ?? ''),
                    'documento' => (string)($r['documento'] ?? ''),
                    'email' => (string)($r['email'] ?? ''),
                    'telefone' => trim((string)($r['celular'] ?? '')) ?: (string)($r['telefone'] ?? ''),
                    'endereco' => $endereco,
                    'representante' => (string)($r['contato'] ?? '')];
            }
        } catch (Throwable $e) { $clientes = []; }
        return [200, ['clientes' => $clientes, 'busca' => $busca]];
    }
    case 'contratos/modulos_vinculo': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        $modulos = [];
        try {
            $stM = $db->prepare("SELECT m.slug, m.name, d.installed_version, d.status
                FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id
                WHERE d.installation_id = ? ORDER BY m.name");
            $stM->bind_param('i', $instId);
            $stM->execute();
            $resM = $stM->get_result();
            while ($r = $resM->fetch_assoc()) {
                $modulos[] = ['slug' => (string)$r['slug'], 'nome' => (string)$r['name'],
                    'versao' => (string)($r['installed_version'] ?? ''),
                    'ativo' => (string)$r['status'] === 'active'];
            }
            $stM->close();
        } catch (Throwable $e) { $modulos = []; }
        return [200, ['modulos' => $modulos,
            'base' => ['nome' => trim((string)($inst['name'] ?? '')),
                'url' => trim((string)($inst['url'] ?? ''))]]];
    }
    case 'contratos/anexo_salvar': {
        if (!$podeGestao) return $err('Anexar arquivo exige Contratos — gestão (pmContratosGestao).', 403);
        $c = $buscarContrato((int)($body['contrato_id'] ?? 0));
        if (!$c) return $err('Contrato não encontrado.', 404);
        $conteudo = base64_decode((string)($body['conteudo_base64'] ?? ''), true);
        if ($conteudo === false || $conteudo === '') return $err('Envie o arquivo do anexo (PDF ou imagem).');
        if (strlen($conteudo) > 5 * 1024 * 1024) return $err('Anexo acima de 5 MB. Envie um arquivo menor.');
        $mime = $texto($body['mime'] ?? '', 80);
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
            return $err('Anexo deve ser PDF ou imagem (JPG/PNG/WebP).');
        }
        $assinaturaOk = ($mime === 'application/pdf' && str_starts_with($conteudo, '%PDF'))
            || ($mime === 'image/jpeg' && str_starts_with($conteudo, "\xFF\xD8\xFF"))
            || ($mime === 'image/png' && str_starts_with($conteudo, "\x89PNG"))
            || ($mime === 'image/webp' && str_starts_with($conteudo, 'RIFF')
                && substr($conteudo, 8, 4) === 'WEBP');
        if (!$assinaturaOk) return $err('Arquivo não parece ser o anexo informado. Envie de novo.');
        $nome = $texto($body['nome'] ?? 'anexo', 190) ?: 'anexo';
        $hash = hash('sha256', $conteudo);
        $ja = pdvDbOne($conn, "SELECT id, nome FROM `{$p}contratos_anexos`
            WHERE contrato_id = ? AND hash = ? LIMIT 1", [(int)$c['id'], $hash]);
        if ($ja) {
            return [200, ['anexo' => ['id' => (int)$ja['id'], 'nome' => (string)$ja['nome']],
                'ja_existia' => true, 'avisos' => ['Este arquivo já estava anexado ao contrato.']]];
        }
        $aid = pdvDbExec($conn, "INSERT INTO `{$p}contratos_anexos`
            (contrato_id, nome, mime, tamanho, hash, conteudo, usuarios_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [(int)$c['id'], $nome, $mime, strlen($conteudo), $hash, $conteudo,
             $usuarioId ?: null, $usuarioNome]);
        $evento((int)$c['id'], 'anexo', 'Anexo adicionado', $nome);
        return [201, ['anexo' => ['id' => $aid, 'nome' => $nome, 'mime' => $mime,
            'tamanho' => strlen($conteudo)], 'avisos' => []]];
    }
    case 'contratos/anexo': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        $aid = (int)($query['id'] ?? 0);
        $row = $aid ? pdvDbOne($conn, "SELECT id, contrato_id, nome, mime, tamanho, conteudo
            FROM `{$p}contratos_anexos` WHERE id = ? LIMIT 1", [$aid]) : null;
        if (!$row) return $err('Anexo não encontrado.', 404);
        return [200, ['anexo' => ['id' => (int)$row['id'],
            'contrato_id' => (int)$row['contrato_id'], 'nome' => (string)$row['nome'],
            'mime' => (string)$row['mime'], 'tamanho' => (int)$row['tamanho'],
            'conteudo_base64' => base64_encode((string)$row['conteudo'])]]];
    }
    case 'contratos/anexo_excluir': {
        if (!$podeGestao) return $err('Excluir anexo exige Contratos — gestão (pmContratosGestao).', 403);
        $aid = (int)($body['id'] ?? 0);
        $row = $aid ? pdvDbOne($conn, "SELECT id, contrato_id, nome
            FROM `{$p}contratos_anexos` WHERE id = ? LIMIT 1", [$aid]) : null;
        if (!$row) return $err('Anexo não encontrado.', 404);
        pdvDbExec($conn, "DELETE FROM `{$p}contratos_anexos` WHERE id = ?", [$aid]);
        $evento((int)$row['contrato_id'], 'anexo', 'Anexo excluído', (string)$row['nome']);
        return [200, ['excluido' => true, 'avisos' => []]];
    }
    case 'contratos/cobrancas': {
        if (!$podeVer) return $err('Sem permissão para Contratos (pmContratos).', 403);
        $contratoId = (int)($query['contrato_id'] ?? 0);
        $status = $texto($query['status'] ?? '', 20);
        $where = []; $params = [];
        if ($contratoId) { $where[] = 'cb.contrato_id = ?'; $params[] = $contratoId; }
        if ($status !== '') { $where[] = 'cb.status = ?'; $params[] = $status; }
        $rows = pdvDbAll($conn, "SELECT cb.*, c.numero, c.contratante_nome
            FROM `{$p}contratos_cobrancas` cb
            JOIN `{$p}contratos` c ON c.id = cb.contrato_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY cb.vencimento DESC, cb.id DESC LIMIT 500', $params);
        // Sincroniza situação com o lançamento da base (baixa lá reflete aqui).
        if ($financeiroInstalado && function_exists('maposApiRequest')) {
            $conferidas = 0;
            foreach ($rows as &$cb) {
                if ($conferidas >= 30) break;
                if (empty($cb['lancamento_id'])
                        || !in_array((string)$cb['status'], ['pendente', 'vencido'], true)) continue;
                $conferidas++;
                try {
                    $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                        'lancamentos/' . (int)$cb['lancamento_id']);
                    $sit = (string)($r['data']['data']['situacao'] ?? '');
                    if ($r['ok'] && in_array($sit, ['pendente', 'pago', 'vencido'], true)
                            && $sit !== (string)$cb['status']) {
                        pdvDbExec($conn, "UPDATE `{$p}contratos_cobrancas`
                            SET status = ?, pago_em = ? WHERE id = ?",
                            [$sit, $sit === 'pago' ? date('Y-m-d') : $cb['pago_em'], (int)$cb['id']]);
                        $cb['status'] = $sit;
                    }
                } catch (Throwable $e) { /* sincronizar é acessório */ }
            }
            unset($cb);
        }
        return [200, ['cobrancas' => array_map(fn($cb) => ['id' => (int)$cb['id'],
            'contrato_id' => (int)$cb['contrato_id'], 'numero' => (string)$cb['numero'],
            'contratante_nome' => (string)$cb['contratante_nome'],
            'competencia' => (string)$cb['competencia'],
            'valor' => round((float)$cb['valor'], 2), 'vencimento' => $cb['vencimento'],
            'status' => (string)$cb['status'],
            'lancamento_id' => empty($cb['lancamento_id']) ? null : (int)$cb['lancamento_id'],
            'financeiro_status' => (string)$cb['financeiro_status'],
            'pago_em' => $cb['pago_em'], 'erro' => (string)$cb['erro']], $rows),
            'financeiro_instalado' => $financeiroInstalado]];
    }
    case 'contratos/cobranca_gerar': {
        if (!$podeFinanceiro) return $err('Gerar cobranças exige Contratos — financeiro (pmContratosFinanceiro).', 403);
        if (empty($config['gerar_cobrancas_ativo'])) {
            return $err('Geração de cobranças desligada nas Configurações do Painel (Contratos).');
        }
        $contratoId = (int)($body['contrato_id'] ?? 0);
        $contratos = $contratoId
            ? array_filter([$buscarContrato($contratoId)])
            : pdvDbAll($conn, "SELECT * FROM `{$p}contratos`
                WHERE status IN ('vigente','assinado') AND financeiro_ativo = 1 AND valor > 0");
        if ($contratoId && !$contratos) return $err('Contrato não encontrado.', 404);
        $mesesFrente = max(0, min(24, (int)($body['meses_frente'] ?? $config['cobrancas_meses_frente'])));
        $limite = date('Y-m-d', strtotime('+' . $mesesFrente . ' months'));
        $passoMeses = ['mensal' => 1, 'trimestral' => 3, 'semestral' => 6, 'anual' => 12];
        $geradas = 0; $lancadas = 0; $avisos = [];
        foreach ($contratos as $c) {
            if (!in_array((string)$c['status'], ['vigente', 'assinado'], true)) {
                $avisos[] = 'Contrato ' . $c['numero'] . ' não está vigente/assinado: cobrança não gerada.';
                continue;
            }
            if ((float)$c['valor'] <= 0) {
                $avisos[] = 'Contrato ' . $c['numero'] . ' está sem valor: cobrança não gerada.';
                continue;
            }
            $inicio = $dataValida($c['inicio']) ?: date('Y-m-d');
            $fimContrato = $dataValida($c['fim']);
            $dia = max(1, min(28, (int)$c['dia_vencimento']));
            $vencimentos = [];
            if ((string)$c['periodicidade'] === 'unico') {
                $vencimentos[] = $inicio;
            } else {
                $passo = $passoMeses[(string)$c['periodicidade']] ?? 1;
                $cursor = new DateTimeImmutable(substr($inicio, 0, 7) . '-' . str_pad((string)$dia, 2, '0', STR_PAD_LEFT));
                if ($cursor->format('Y-m-d') < $inicio) $cursor = $cursor->modify('+' . $passo . ' months');
                for ($i = 0; $i < 120; $i++) {
                    $venc = $cursor->format('Y-m-d');
                    if ($venc > $limite) break;
                    if ($fimContrato && $venc > $fimContrato) break;
                    $vencimentos[] = $venc;
                    $cursor = $cursor->modify('+' . $passo . ' months');
                }
            }
            foreach ($vencimentos as $venc) {
                $ja = pdvDbOne($conn, "SELECT * FROM `{$p}contratos_cobrancas`
                    WHERE contrato_id = ? AND vencimento = ? LIMIT 1", [(int)$c['id'], $venc]);
                if ($ja && (string)$ja['status'] === 'cancelado') continue;
                $cbId = $ja ? (int)$ja['id'] : pdvDbExec($conn,
                    "INSERT INTO `{$p}contratos_cobrancas`
                     (contrato_id, competencia, valor, vencimento, status, financeiro_status,
                      usuarios_id, usuario_nome)
                     VALUES (?, ?, ?, ?, ?, 'interno', ?, ?)",
                    [(int)$c['id'], substr($venc, 0, 7), round((float)$c['valor'], 2), $venc,
                     $venc < date('Y-m-d') ? 'vencido' : 'pendente',
                     $usuarioId ?: null, $usuarioNome]);
                if (!$ja) $geradas++;
                // Integração com o Financeiro quando ele existe na base:
                // lança a receita na base (uma vez; repetir não duplica).
                $lancamentoId = $ja['lancamento_id'] ?? null;
                if ($financeiroInstalado && empty($lancamentoId)
                        && function_exists('maposApiRequest')) {
                    $descricao = function_exists('pmDescricaoLancamento')
                        ? pmDescricaoLancamento(['origem' => 'Contrato',
                            'numero' => (string)$c['numero'],
                            'detalhe' => 'competência ' . substr($venc, 0, 7),
                            'contraparte' => (string)$c['contratante_nome'],
                            'operador' => $usuarioNome])
                        : 'Contrato ' . $c['numero'] . ' · ' . $c['contratante_nome'];
                    $payload = ['tipo' => 'receita', 'descricao' => $descricao,
                        'cliente_fornecedor' => mb_substr((string)$c['contratante_nome'] ?: 'Cliente', 0, 255),
                        'valor' => number_format((float)$c['valor'], 2, '.', ''),
                        'data_vencimento' => $venc,
                        'forma_pagamento' => (string)$c['forma_pagamento'] ?: 'Pix',
                        'observacoes' => '[Painel Master · Contratos] ' . $c['numero']
                            . ' · cobrança ' . substr($venc, 0, 7) . '.'];
                    if (!empty($c['cliente_id'])) $payload['cliente_id'] = (int)$c['cliente_id'];
                    try {
                        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'lancamentos', $payload);
                        $criado = $r['data']['data'][0] ?? null;
                        if ($r['ok'] && is_array($criado) && !empty($criado['id'])) {
                            pdvDbExec($conn, "UPDATE `{$p}contratos_cobrancas`
                                SET lancamento_id = ?, financeiro_status = 'lancado', erro = ''
                                WHERE id = ?", [(int)$criado['id'], $cbId]);
                            $lancadas++;
                        } else {
                            $msg = 'Lançamento no financeiro ainda não gerado (HTTP '
                                . (int)($r['status'] ?? 0) . '). Repita para retomar sem duplicar.';
                            pdvDbExec($conn, "UPDATE `{$p}contratos_cobrancas`
                                SET financeiro_status = 'erro', erro = ? WHERE id = ?",
                                [mb_substr($msg, 0, 500), $cbId]);
                            $avisos[] = 'Contrato ' . $c['numero'] . ' (' . substr($venc, 0, 7) . '): ' . $msg;
                        }
                    } catch (Throwable $e) {
                        $avisos[] = 'Contrato ' . $c['numero'] . ': falha ao lançar no financeiro. Repita para retomar.';
                    }
                }
            }
            if ($geradas > 0 || $lancadas > 0) {
                $evento((int)$c['id'], 'cobranca', 'Cobranças geradas',
                    'Até ' . date('d/m/Y', strtotime($limite))
                    . ($financeiroInstalado ? ', com lançamento no financeiro.' : ' (controle interno).'));
            }
        }
        if (!$financeiroInstalado) {
            $avisos[] = 'Módulo Financeiro não está ativo nesta base: as cobranças ficaram '
                . 'só no controle de Contratos. Ativando o Financeiro, gere de novo para lançar lá.';
        }
        return [200, ['geradas' => $geradas, 'lancadas_financeiro' => $lancadas,
            'financeiro_instalado' => $financeiroInstalado, 'avisos' => $avisos]];
    }
    case 'contratos/cobranca_status': {
        if (!$podeFinanceiro) return $err('Marcar pagamento exige Contratos — financeiro (pmContratosFinanceiro).', 403);
        $cbId = (int)($body['id'] ?? 0);
        $cb = $cbId ? pdvDbOne($conn, "SELECT * FROM `{$p}contratos_cobrancas` WHERE id = ? LIMIT 1", [$cbId]) : null;
        if (!$cb) return $err('Cobrança não encontrada.', 404);
        $acao = $texto($body['acao'] ?? '', 20);
        if ($acao === 'pago') {
            $pagoEm = $dataValida($body['pago_em'] ?? null) ?: date('Y-m-d');
            pdvDbExec($conn, "UPDATE `{$p}contratos_cobrancas` SET status = 'pago',
                pago_em = ? WHERE id = ?", [$pagoEm, $cbId]);
            $avisos = !empty($cb['lancamento_id'])
                ? ['Baixa registrada aqui. Confira também a baixa do lançamento no financeiro da base.'] : [];
            return [200, ['status' => 'pago', 'avisos' => $avisos]];
        }
        if ($acao === 'cancelar') {
            pdvDbExec($conn, "UPDATE `{$p}contratos_cobrancas` SET status = 'cancelado'
                WHERE id = ?", [$cbId]);
            return [200, ['status' => 'cancelado', 'avisos' => []]];
        }
        if ($acao === 'reabrir') {
            $novo = (string)$cb['vencimento'] < date('Y-m-d') ? 'vencido' : 'pendente';
            pdvDbExec($conn, "UPDATE `{$p}contratos_cobrancas` SET status = ?, pago_em = NULL
                WHERE id = ?", [$novo, $cbId]);
            return [200, ['status' => $novo, 'avisos' => []]];
        }
        return $err('Ação inválida: use pago, cancelar ou reabrir.');
    }
    case 'contratos/relatorios': {
        if (!$podeRelatorios) return $err('Relatórios de Contratos exigem pmContratosRelatorios. Peça a um administrador.', 403);
        $inicio = $dataValida($query['inicio'] ?? null) ?: date('Y-m-01', strtotime('-5 months'));
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        $num = function (array $rows): array {
            foreach ($rows as &$r) {
                foreach ($r as $k => $v) {
                    if (is_numeric($v) && !in_array($k, ['mes', 'status', 'tipo',
                            'periodicidade', 'numero', 'contratante_nome'], true)) $r[$k] = $v + 0;
                }
            }
            unset($r); return $rows;
        };
        $porStatus = $num(pdvDbAll($conn, "SELECT status, COUNT(*) quantidade,
                COALESCE(SUM(valor),0) valor FROM `{$p}contratos`
            GROUP BY status ORDER BY quantidade DESC"));
        $porTipo = $num(pdvDbAll($conn, "SELECT tipo, COUNT(*) quantidade,
                COALESCE(SUM(CASE WHEN status IN ('vigente','assinado') THEN valor ELSE 0 END),0) valor_vigente
            FROM `{$p}contratos` GROUP BY tipo ORDER BY quantidade DESC"));
        $cobrancasMes = $num(pdvDbAll($conn, "SELECT DATE_FORMAT(vencimento,'%Y-%m') mes,
                COALESCE(SUM(valor),0) cobrado,
                COALESCE(SUM(CASE WHEN status = 'pago' THEN valor ELSE 0 END),0) recebido,
                COALESCE(SUM(CASE WHEN status = 'vencido' THEN valor ELSE 0 END),0) vencido
            FROM `{$p}contratos_cobrancas`
            WHERE vencimento BETWEEN ? AND ? AND status <> 'cancelado'
            GROUP BY mes ORDER BY mes", [$inicio, $fim]));
        $vencimentos = pdvDbAll($conn, "SELECT numero, contratante_nome, tipo, status,
                valor, periodicidade, inicio, fim FROM `{$p}contratos`
            WHERE status IN ('vigente','assinado') AND fim IS NOT NULL
            ORDER BY fim LIMIT 200");
        $linhas = pdvDbAll($conn, "SELECT numero, contratante_nome, tipo, status,
                valor, periodicidade, inicio, fim, modulo_nome, licenca_ref, assinado_em
            FROM `{$p}contratos` ORDER BY created_at DESC LIMIT 500");
        foreach ($linhas as &$ln) $ln['valor'] = round((float)$ln['valor'], 2);
        unset($ln);
        foreach ($vencimentos as &$vn) $vn['valor'] = round((float)$vn['valor'], 2);
        unset($vn);
        $totais = pdvDbOne($conn, "SELECT COUNT(*) total,
                SUM(status IN ('vigente','assinado')) vigentes,
                SUM(status = 'aguardando_assinatura') aguardando,
                SUM(status = 'vencido') vencidos
            FROM `{$p}contratos`") ?: [];
        return [200, ['inicio' => $inicio, 'fim' => $fim,
            'totais' => ['total' => (int)($totais['total'] ?? 0),
                'vigentes' => (int)($totais['vigentes'] ?? 0),
                'aguardando' => (int)($totais['aguardando'] ?? 0),
                'vencidos' => (int)($totais['vencidos'] ?? 0)],
            'por_status' => $porStatus, 'por_tipo' => $porTipo,
            'cobrancas_mes' => $cobrancasMes, 'vencimentos' => $vencimentos,
            'linhas' => $linhas]];
    }
    case 'contratos/exportar': {
        if (!$podeExportar) return $err('Exportar exige a permissão pmContratosExportar. Peça a um administrador.', 403);
        $formato = strtolower(trim((string)($query['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'xls'], true)) return $err('Formato inválido: use csv ou xls.');
        $tipoExp = trim((string)($query['tipo'] ?? 'contratos'));
        $inicio = $dataValida($query['inicio'] ?? null) ?: date('Y-m-01');
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        $rotulos = contratosRotulos();
        if ($tipoExp === 'cobrancas') {
            $rows = pdvDbAll($conn, "SELECT c.numero, c.contratante_nome, cb.competencia,
                    cb.valor, cb.vencimento, cb.status, cb.lancamento_id, cb.pago_em
                FROM `{$p}contratos_cobrancas` cb
                JOIN `{$p}contratos` c ON c.id = cb.contrato_id
                WHERE cb.vencimento BETWEEN ? AND ?
                ORDER BY cb.vencimento LIMIT 5000", [$inicio, $fim]);
            $arquivo = $exportarArquivo('contratos-cobrancas-' . $inicio . '-a-' . $fim,
                ['Contrato', 'Contratante', 'Competência', 'Valor', 'Vencimento',
                 'Status', 'Lançamento financeiro', 'Pago em'],
                array_map(fn($r) => [$r['numero'], $r['contratante_nome'], $r['competencia'],
                    (float)$r['valor'], $r['vencimento'], $r['status'],
                    $r['lancamento_id'] ?? '', $r['pago_em'] ?? ''], $rows), $formato);
        } elseif ($tipoExp === 'vencimentos') {
            $rows = pdvDbAll($conn, "SELECT numero, contratante_nome, tipo, status,
                    valor, periodicidade, inicio, fim, renovacao_automatica
                FROM `{$p}contratos` WHERE fim IS NOT NULL
                  AND status IN ('vigente','assinado','vencido')
                ORDER BY fim LIMIT 5000");
            $arquivo = $exportarArquivo('contratos-vencimentos',
                ['Contrato', 'Contratante', 'Tipo', 'Status', 'Valor', 'Periodicidade',
                 'Início', 'Fim', 'Renovação automática'],
                array_map(fn($r) => [$r['numero'], $r['contratante_nome'],
                    $rotulos['tipo'][(string)$r['tipo']] ?? $r['tipo'],
                    $rotulos['status'][(string)$r['status']] ?? $r['status'],
                    (float)$r['valor'],
                    $rotulos['periodicidade'][(string)$r['periodicidade']] ?? $r['periodicidade'],
                    $r['inicio'], $r['fim'], !empty($r['renovacao_automatica']) ? 'Sim' : 'Não'],
                    $rows), $formato);
        } else {
            $rows = pdvDbAll($conn, "SELECT * FROM `{$p}contratos`
                ORDER BY created_at DESC LIMIT 5000");
            $arquivo = $exportarArquivo('contratos',
                ['Número', 'Título', 'Tipo', 'Status', 'Contratante', 'Documento',
                 'Valor', 'Periodicidade', 'Dia vencimento', 'Início', 'Fim',
                 'Módulo', 'Licença', 'Assinado em'],
                array_map(fn($r) => [$r['numero'], $r['titulo'],
                    $rotulos['tipo'][(string)$r['tipo']] ?? $r['tipo'],
                    $rotulos['status'][(string)$r['status']] ?? $r['status'],
                    $r['contratante_nome'], $r['contratante_documento'],
                    (float)$r['valor'],
                    $rotulos['periodicidade'][(string)$r['periodicidade']] ?? $r['periodicidade'],
                    (int)$r['dia_vencimento'], $r['inicio'] ?? '', $r['fim'] ?? '',
                    $r['modulo_nome'], $r['licenca_ref'], $r['assinado_em'] ?? ''], $rows), $formato);
        }
        return [200, ['arquivo' => $arquivo, 'inicio' => $inicio, 'fim' => $fim]];
    }
    default:
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Contratos não encontrada.']];
    }
    } catch (Throwable $e) {
        return [500, ['code' => 'CONTRATOS_ERROR',
            'message' => 'Falha em Contratos: ' . mb_substr($e->getMessage(), 0, 300)
                . ' Tente de novo; se repetir, avise o administrador.']];
    }
}
