<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: comunicacao
 * Comunicação/chamadas (mensagens p/ PDV, TV e telas, notificações do sistema, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */



/* =====================================================================
 * Comunicação PDV <-> TV + mensagens do administrador (rotas
 * comunicacao/*, moduleApiComunicacao)
 *
 * O caixa do PDV chama a TV ("chamada_caixa": sino/alerta na tela
 * configurada) e o administrador da TV manda mensagens para TVs e/ou
 * caixas PDV ("mensagem_admin"). Dados só pelo Painel, tabelas
 * próprias app_comunicacao_* no banco da base (prefixo sanitizado),
 * nenhum SQL em tabela nativa; caixas/terminais do PDV e
 * grupos/dispositivos da TV são lidos das tabelas app_* dos módulos
 * (com guarda de existência p/ PDV). Contrato completo:
 * docs/TV-CORPORATIVA-BACKEND.md (seção Comunicação) e
 * docs/PDV-BACKEND.md.
 *
 * Semântica de destinos (destino_tipo/destino_id da mensagem):
 * - todos: TVs (dispositivos tipo tv) + caixas PDV (pendentes).
 *   Dispositivo tipo pdv também recebe (é tela do caixa).
 * - todos_tv: só dispositivos tipo tv (destino padrão da chamada).
 * - grupo / grupo_tv: dispositivos daquele grupo; grupo_tv exige
 *   grupo tipo tv, grupo (legado) vale p/ o grupo indicado.
 * - grupo_pdv: grupo LÓGICO dos caixas — entrega em
 *   comunicacao/pendentes p/ qualquer caixa/terminal PDV e, se
 *   destino_id indicar um grupo tipo pdv, também aos dispositivos
 *   tipo pdv daquele grupo (tv/exibir|heartbeat). Sem destino_id,
 *   só os caixas PDV.
 * - dispositivo: aquele dispositivo (tv ou pdv).
 * - caixa / terminal: aquele caixa/terminal do PDV (pendentes).
 *
 * Entrega única por (mensagem_id, destino_chave):
 * tv:dispositivo:{id} | pdv:terminal:{id} | pdv:caixa:{id} |
 * pdv:sem-caixa. exibida_em grava na primeira entrega; acao
 * (confirmada|recusada|fechada) é final e idempotente — repetir
 * (mesma ou outra) não duplica nem muda a primeira hora/usuário.
 * Mensagem expirada sai de pendentes/exibir e fica no histórico
 * com status expirada. Ação tardia (após expirar) ainda registra.
 * ===================================================================== */

function comunicacaoSons(): array {
    return ['sino', 'campainha', 'alerta', 'suave', 'nenhum'];
}

function ensureComunicacaoSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}comunicacao_mensagens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `tipo` VARCHAR(24) NOT NULL DEFAULT 'mensagem_admin',
      `titulo` VARCHAR(180) NULL, `texto` VARCHAR(1000) NULL,
      `motivo` VARCHAR(255) NULL,
      `origem_caixa_id` INT NULL, `origem_caixa_nome` VARCHAR(180) NULL,
      `origem_terminal_id` INT NULL, `origem_terminal_nome` VARCHAR(180) NULL,
      `origem_usuario_id` INT NULL, `origem_usuario_nome` VARCHAR(120) NULL,
      `destino_tipo` VARCHAR(16) NOT NULL DEFAULT 'todos',
      `destino_id` INT UNSIGNED NULL, `destino_nome` VARCHAR(180) NULL,
      `som` VARCHAR(16) NOT NULL DEFAULT 'suave',
      `volume` INT NOT NULL DEFAULT 80,
      `repetir` TINYINT(1) NOT NULL DEFAULT 0,
      `voz_ativa` TINYINT(1) NOT NULL DEFAULT 0,
      `voz_velocidade` DECIMAL(3,2) NOT NULL DEFAULT 1.00,
      `voz_repetir` INT NOT NULL DEFAULT 0,
      `voz_nome` VARCHAR(80) NULL,
      `duracao_segundos` INT NOT NULL DEFAULT 30,
      `chamado_cliente_id` INT NULL, `chamado_cliente_nome` VARCHAR(180) NULL,
      `chamado_os_id` INT NULL, `texto_voz` VARCHAR(1000) NULL,
      `exibicao_neutra` TINYINT(1) NOT NULL DEFAULT 0,
      `remetente_id` INT NULL, `remetente_nome` VARCHAR(120) NULL,
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `expira_em` DATETIME NOT NULL,
      PRIMARY KEY (`id`),
      KEY `idx_comunicacao_destino` (`destino_tipo`,`destino_id`,`expira_em`),
      KEY `idx_comunicacao_criado` (`criado_em`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}comunicacao_entregas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `mensagem_id` INT UNSIGNED NOT NULL,
      `destino_chave` VARCHAR(64) NOT NULL,
      `dispositivo_id` INT UNSIGNED NULL, `dispositivo_nome` VARCHAR(180) NULL,
      `caixa_id` INT NULL, `caixa_nome` VARCHAR(180) NULL,
      `terminal_id` INT NULL, `terminal_nome` VARCHAR(180) NULL,
      `exibida_em` DATETIME NULL,
      `acao` VARCHAR(16) NULL, `acao_em` DATETIME NULL,
      `usuario_id` INT NULL, `usuario_nome` VARCHAR(120) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_comunicacao_entrega` (`mensagem_id`,`destino_chave`),
      KEY `idx_comunicacao_entrega_destino` (`destino_chave`,`acao`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Voz sintetizada: snapshot das preferências na criação.
    $existing = [];
    if ($res = @$conn->query("SHOW COLUMNS FROM `{$p}comunicacao_mensagens`")) {
        while ($r = $res->fetch_assoc()) $existing[strtolower((string)$r['Field'])] = true;
        $res->free();
    }
    foreach (['voz_ativa' => 'TINYINT(1) NOT NULL DEFAULT 0',
              'voz_velocidade' => 'DECIMAL(3,2) NOT NULL DEFAULT 1.00',
              'voz_repetir' => 'INT NOT NULL DEFAULT 0',
              'voz_nome' => 'VARCHAR(80) NULL',
              // Categoria da solicitação do caixa (ajuda/troco/...).
              'categoria' => 'VARCHAR(24) NULL',
              // Chamada de cliente x supervisor: quem é chamado
              // (cliente/OS), texto falado e exibição neutra quando
              // o destino do supervisor cai na TV do cliente.
              'chamado_cliente_id' => 'INT NULL',
              'chamado_cliente_nome' => 'VARCHAR(180) NULL',
              'chamado_os_id' => 'INT NULL',
              'texto_voz' => 'VARCHAR(1000) NULL',
              'exibicao_neutra' => 'TINYINT(1) NOT NULL DEFAULT 0',
              // Origem completa da chamada do PDV (1.8.6m).
              'origem_caixa_numero' => 'VARCHAR(20) NULL',
              'origem_turno_id' => 'INT NULL',
              'origem_malote_numero' => 'VARCHAR(60) NULL'] as $col => $def) {
        if (!isset($existing[$col])) {
            @$conn->query("ALTER TABLE `{$p}comunicacao_mensagens` ADD COLUMN `{$col}` {$def}");
        }
    }
}


/**
 * Termos internos que NUNCA aparecem na tela/voz de chamada do
 * cliente (regra do Edgar): motivo interno é assunto de supervisor.
 */
function comunicacaoTermosInternos(): array {
    return ['sangria', 'troco', 'gerente', 'supervisor', 'supervisão',
        'supervisao', 'problemático', 'problematico', 'problema',
        'ajuda', 'furto', 'roubo', 'suspeito', 'segurança', 'seguranca',
        'polícia', 'policia', 'cancelamento', 'estorno', 'inadimplente',
        'calote', 'fiado', 'dívida', 'divida'];
}

/** Texto seguro p/ a tela do cliente: null se contiver termo interno. */
function comunicacaoTextoSeguroCliente(?string $texto, int $max = 180): ?string {
    $texto = mb_substr(trim((string)$texto), 0, $max);
    if ($texto === '') return null;
    $minusculo = mb_strtolower($texto);
    foreach (comunicacaoTermosInternos() as $termo) {
        if (mb_strpos($minusculo, $termo) !== false) return null;
    }
    return $texto;
}

/** Título/texto/voz educados da chamada do cliente (fonte única). */
function comunicacaoChamadaClienteTextos(string $caixaNome, ?string $clienteNome, ?int $osId): array {
    $caixa = comunicacaoTextoSeguroCliente($caixaNome) ?: 'Caixa';
    $nome = comunicacaoTextoSeguroCliente($clienteNome);
    if ($nome !== null && $osId) {
        $titulo = $nome;
        $texto = 'Por favor, dirija-se ao ' . $caixa . ' (OS nº ' . $osId . '). Obrigado!';
        $voz = $nome . ', por favor, dirija-se ao ' . $caixa . '.';
    } elseif ($nome !== null) {
        $titulo = $nome;
        $texto = 'Por favor, dirija-se ao ' . $caixa . '. Obrigado!';
        $voz = $nome . ', por favor, dirija-se ao ' . $caixa . '.';
    } elseif ($osId) {
        $titulo = 'Cliente da OS nº ' . $osId;
        $texto = 'Por favor, dirija-se ao ' . $caixa . '. Obrigado!';
        $voz = 'Cliente da OS número ' . $osId . ', por favor, dirija-se ao ' . $caixa . '.';
    } else {
        $titulo = 'Chamada para atendimento';
        $texto = 'Cliente, por favor, dirija-se ao ' . $caixa . '. Obrigado!';
        $voz = 'Cliente, por favor, dirija-se ao ' . $caixa . '.';
    }
    return ['titulo' => $titulo, 'texto' => $texto, 'texto_voz' => $voz];
}

/** Tela neutra do supervisor quando o destino cai na TV do cliente. */
function comunicacaoSupervisorNeutroTextos(string $caixaNome): array {
    $caixa = comunicacaoTextoSeguroCliente($caixaNome) ?: 'Caixa';
    return ['titulo' => 'Solicitação da equipe',
        'texto' => 'Equipe, por favor, comparecer ao ' . $caixa . '.',
        'texto_voz' => 'Equipe, por favor, comparecer ao ' . $caixa . '.'];
}

/** Formato único da mensagem (chamar/mensagem/pendentes/exibir/historico). */
function comunicacaoMensagemNormalizar(array $row, string $contexto = 'interno'): array {
    $expira = $row['expira_em'] ?? null;
    // Chamada do caixa na TV NÃO pede confirmação (regra do Edgar):
    // só a tela da chamada, com som, até expirar e voltar à
    // programação. Mensagem do administrador mantém as ações.
    $tipoMsg = (string)($row['tipo'] ?? '');
    $chamadaCaixa = in_array($tipoMsg, ['chamada_caixa', 'solicitacao_caixa'], true);
    // Duas situações distintas: cliente (tela educada na TV de
    // chamada) x supervisor (discreta, destino próprio).
    $situacao = $tipoMsg === 'chamada_caixa' ? 'cliente'
        : ($tipoMsg === 'solicitacao_caixa' || $tipoMsg === 'emergencia_caixa' ? 'supervisor'
        : ($tipoMsg === 'notificacao_sistema' ? 'sistema' : 'admin'));
    $titulo = isset($row['titulo']) && $row['titulo'] !== null ? (string)$row['titulo'] : null;
    $texto = isset($row['texto']) && $row['texto'] !== null ? (string)$row['texto'] : null;
    $motivo = isset($row['motivo']) && $row['motivo'] !== null ? (string)$row['motivo'] : null;
    $categoria = isset($row['categoria']) && $row['categoria'] !== null ? (string)$row['categoria'] : null;
    $textoVoz = isset($row['texto_voz']) && $row['texto_voz'] !== null ? (string)$row['texto_voz'] : null;
    $neutra = !empty($row['exibicao_neutra']);
    $chamadoNome = comunicacaoTextoSeguroCliente($row['chamado_cliente_nome'] ?? null);
    $chamadoOs = isset($row['chamado_os_id']) && (int)$row['chamado_os_id'] > 0
        ? (int)$row['chamado_os_id'] : null;
    if ($contexto === 'tela' && $situacao === 'cliente') {
        // Defesa em profundidade (inclusive linhas legadas): a tela
        // do cliente é REGENERADA educada; motivo/categoria internos
        // nunca chegam ao aparelho.
        $educado = comunicacaoChamadaClienteTextos(
            (string)($row['origem_caixa_nome'] ?? 'Caixa'), $chamadoNome, $chamadoOs);
        $titulo = $educado['titulo']; $texto = $educado['texto'];
        $textoVoz = $educado['texto_voz']; $motivo = null; $categoria = 'cliente';
    } elseif ($contexto === 'tela' && $situacao === 'supervisor' && $neutra) {
        // Destino do supervisor caiu na TV do cliente: tela neutra,
        // sem motivo/categoria internos (histórico interno mantém).
        $neutro = ($row['categoria'] ?? '') === 'emergencia'
            ? ['titulo' => 'Solicitação da equipe',
               'texto' => 'Equipe, por favor, comparecer imediatamente ao '
                   . (comunicacaoTextoSeguroCliente($row['origem_caixa_nome'] ?? null) ?: 'Caixa') . '.',
               'texto_voz' => 'Equipe, por favor, comparecer imediatamente ao '
                   . (comunicacaoTextoSeguroCliente($row['origem_caixa_nome'] ?? null) ?: 'Caixa') . '.']
            : comunicacaoSupervisorNeutroTextos((string)($row['origem_caixa_nome'] ?? 'Caixa'));
        $titulo = $neutro['titulo']; $texto = $neutro['texto'];
        $textoVoz = $neutro['texto_voz']; $motivo = null; $categoria = null;
    }
    if ($contexto === 'tela' && $situacao === 'sistema') {
        // Hash de deduplicação não é conteúdo p/ a tela.
        $motivo = null; $categoria = null;
        if ($neutra) {
            // Destino alcança a TV do cliente: só aviso genérico.
            $titulo = 'Aviso do sistema';
            $texto = 'Há um aviso do sistema para a equipe.';
            $textoVoz = $texto;
        }
    }
    return [
        'id' => (int)$row['id'],
        'tipo' => $tipoMsg,
        'situacao' => $situacao,
        'titulo' => $titulo,
        'texto' => $texto,
        'texto_voz' => $textoVoz,
        'motivo' => $motivo,
        'exibicao_neutra' => $neutra,
        'chamado' => [
            'cliente_id' => isset($row['chamado_cliente_id']) && $row['chamado_cliente_id'] !== null
                ? (int)$row['chamado_cliente_id'] : null,
            'cliente_nome' => $situacao === 'cliente' ? $chamadoNome : null,
            'os_id' => $situacao === 'cliente' ? $chamadoOs : null,
        ],
        'exige_confirmacao' => !$chamadaCaixa
            || (string)($row['destino_tipo'] ?? '') === 'mapos',
        'acoes' => ((string)($row['destino_tipo'] ?? '') === 'mapos')
            ? ['confirmada', 'fechada']
            : ($chamadaCaixa ? [] : ['confirmada', 'recusada', 'fechada']),
        // Banner nas telas da base (destino mapos): vermelho, 80%
        // da tela, fechar/confirmar e expiração (expira_em).
        'alerta_base' => (string)($row['destino_tipo'] ?? '') === 'mapos',
        'banner' => (string)($row['destino_tipo'] ?? '') === 'mapos' ? [
            'cobertura_pct' => 80, 'cor' => 'vermelho',
            'emergencia' => $categoria === 'emergencia',
            'acoes' => ['confirmada', 'fechada'],
        ] : null,
        'categoria' => $categoria,
        'origem' => [
            'caixa_id' => isset($row['origem_caixa_id']) && $row['origem_caixa_id'] !== null
                ? (int)$row['origem_caixa_id'] : null,
            'caixa_nome' => $row['origem_caixa_nome'] ?? null,
            'terminal_id' => isset($row['origem_terminal_id']) && $row['origem_terminal_id'] !== null
                ? (int)$row['origem_terminal_id'] : null,
            'terminal_nome' => ($contexto === 'tela' && $situacao === 'cliente')
                ? comunicacaoTextoSeguroCliente($row['origem_terminal_nome'] ?? null)
                : ($row['origem_terminal_nome'] ?? null),
            'usuario_id' => isset($row['origem_usuario_id']) && $row['origem_usuario_id'] !== null
                ? (int)$row['origem_usuario_id'] : null,
            'usuario_nome' => ($contexto === 'tela' && $situacao === 'cliente')
                ? comunicacaoTextoSeguroCliente($row['origem_usuario_nome'] ?? null, 120)
                : ($row['origem_usuario_nome'] ?? null),
            'caixa_numero' => $row['origem_caixa_numero'] ?? null,
            'turno_id' => isset($row['origem_turno_id']) && $row['origem_turno_id'] !== null
                ? (int)$row['origem_turno_id'] : null,
            'malote_numero' => ($contexto === 'tela' && $situacao === 'cliente')
                ? null : ($row['origem_malote_numero'] ?? null),
        ],
        'destino_tipo' => (string)$row['destino_tipo'],
        'destino_id' => isset($row['destino_id']) && $row['destino_id'] !== null
            ? (int)$row['destino_id'] : null,
        'destino_nome' => $row['destino_nome'] ?? null,
        'som' => (string)($row['som'] ?? 'suave'),
        'volume' => max(0, min(100, (int)($row['volume'] ?? 80))),
        'repetir' => !empty($row['repetir']),
        // Voz sintetizada (speechSynthesis na tela): snapshot da
        // config na criação, sem outra chamada p/ exibir.
        'voz' => [
            'ativa' => !empty($row['voz_ativa']),
            'velocidade' => round(max(0.5, min(2.0,
                is_numeric($row['voz_velocidade'] ?? null) ? (float)$row['voz_velocidade'] : 1.0)), 2),
            'repetir' => max(0, min(5, (int)($row['voz_repetir'] ?? 0))),
            'nome' => isset($row['voz_nome']) && trim((string)$row['voz_nome']) !== ''
                ? (string)$row['voz_nome'] : null,
        ],
        'duracao_segundos' => (int)($row['duracao_segundos'] ?? 30),
        'expira_em' => $expira,
        'criado_em' => $row['criado_em'] ?? null,
        'remetente_id' => isset($row['remetente_id']) && $row['remetente_id'] !== null
            ? (int)$row['remetente_id'] : null,
        'remetente_nome' => $row['remetente_nome'] ?? null,
        'status' => ($expira !== null && strtotime((string)$expira) > time())
            ? 'ativa' : 'expirada',
    ];
}

function comunicacaoEntregaNormalizar(array $row): array {
    $int = fn($k) => isset($row[$k]) && $row[$k] !== null ? (int)$row[$k] : null;
    return [
        'id' => (int)$row['id'],
        'mensagem_id' => (int)$row['mensagem_id'],
        'destino_chave' => (string)$row['destino_chave'],
        'dispositivo_id' => $int('dispositivo_id'),
        'dispositivo_nome' => $row['dispositivo_nome'] ?? null,
        'caixa_id' => $int('caixa_id'),
        'caixa_nome' => $row['caixa_nome'] ?? null,
        'terminal_id' => $int('terminal_id'),
        'terminal_nome' => $row['terminal_nome'] ?? null,
        'exibida_em' => $row['exibida_em'] ?? null,
        'acao' => $row['acao'] ?? null,
        'acao_em' => $row['acao_em'] ?? null,
        'usuario_id' => $int('usuario_id'),
        'usuario_nome' => $row['usuario_nome'] ?? null,
    ];
}

/** Nome/número reais do caixa/terminal (app_pdv_*), com guarda de tabela. */
function comunicacaoCaixaTerminalInfo(mysqli|PmBaseDb $conn, string $p,
        int $caixaId, int $terminalId): array {
    $info = ['caixa_id' => $caixaId ?: null, 'caixa_nome' => null,
        'caixa_numero' => null, 'terminal_id' => $terminalId ?: null,
        'terminal_nome' => null];
    try {
        if ($terminalId > 0 && pdvTabelaExiste($conn, "{$p}pdv_terminais")) {
            $row = pdvDbOne($conn, "SELECT t.nome AS terminal_nome, t.caixa_id,
                    c.nome AS caixa_nome, c.numero AS caixa_numero
                FROM `{$p}pdv_terminais` t
                LEFT JOIN `{$p}pdv_caixas` c ON c.id = t.caixa_id
                WHERE t.id = ?", [$terminalId]);
            if ($row) {
                $info['terminal_nome'] = (string)$row['terminal_nome'];
                if (!$info['caixa_id']) $info['caixa_id'] = (int)$row['caixa_id'] ?: null;
                $info['caixa_nome'] = $row['caixa_nome'] ?? null;
                $info['caixa_numero'] = $row['caixa_numero'] ?? null;
            }
        }
        if ($info['caixa_id'] && $info['caixa_nome'] === null
                && pdvTabelaExiste($conn, "{$p}pdv_caixas")) {
            $row = pdvDbOne($conn, "SELECT nome, numero FROM `{$p}pdv_caixas` WHERE id = ?",
                [(int)$info['caixa_id']]);
            if ($row) {
                $info['caixa_nome'] = (string)$row['nome'];
                $info['caixa_numero'] = $row['numero'] ?? null;
            }
        }
    } catch (Throwable $e) {
        // Identificação é acessória: sem ela vale o nome declarado.
    }
    if (($info['caixa_nome'] === null || trim((string)$info['caixa_nome']) === '')
            && !empty($info['caixa_numero'])) {
        $info['caixa_nome'] = 'Caixa ' . trim((string)$info['caixa_numero']);
    }
    return $info;
}

function comunicacaoDestinoChavePdv(int $caixaId, int $terminalId): string {
    if ($terminalId > 0) return 'pdv:terminal:' . $terminalId;
    if ($caixaId > 0) return 'pdv:caixa:' . $caixaId;
    return 'pdv:sem-caixa';
}

/** Grava/atualiza a entrega (exibição) sem tocar em ação já registrada. */
function comunicacaoRegistrarExibicao(mysqli|PmBaseDb $conn, string $p, int $mensagemId,
        string $destinoChave, array $dest): array {
    $agora = date('Y-m-d H:i:s');
    pdvDbExec($conn, "INSERT INTO `{$p}comunicacao_entregas`
        (mensagem_id, destino_chave, dispositivo_id, dispositivo_nome,
         caixa_id, caixa_nome, terminal_id, terminal_nome, exibida_em)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          exibida_em = COALESCE(exibida_em, VALUES(exibida_em)),
          dispositivo_nome = COALESCE(dispositivo_nome, VALUES(dispositivo_nome)),
          caixa_nome = COALESCE(caixa_nome, VALUES(caixa_nome)),
          terminal_nome = COALESCE(terminal_nome, VALUES(terminal_nome))",
        [$mensagemId, $destinoChave,
         $dest['dispositivo_id'] ?? null, $dest['dispositivo_nome'] ?? null,
         $dest['caixa_id'] ?? null, $dest['caixa_nome'] ?? null,
         $dest['terminal_id'] ?? null, $dest['terminal_nome'] ?? null, $agora]);
    return comunicacaoEntregaNormalizar(pdvDbOne($conn,
        "SELECT * FROM `{$p}comunicacao_entregas`
         WHERE mensagem_id = ? AND destino_chave = ?", [$mensagemId, $destinoChave]));
}

/** Mensagem vale para este caixa/terminal PDV? (sem olhar expiração/ação) */
function comunicacaoAplicaPdv(array $msg, int $caixaId, int $terminalId): bool {
    $tipo = (string)$msg['destino_tipo'];
    $id = isset($msg['destino_id']) && $msg['destino_id'] !== null ? (int)$msg['destino_id'] : 0;
    return $tipo === 'todos' || $tipo === 'grupo_pdv'
        || ($tipo === 'caixa' && $id > 0 && $id === $caixaId)
        || ($tipo === 'terminal' && $id > 0 && $id === $terminalId);
}

/** Mensagem vale para este dispositivo (tv|pdv)? */
function comunicacaoAplicaDispositivo(array $msg, array $disp): bool {
    $tipo = (string)$msg['destino_tipo'];
    $id = isset($msg['destino_id']) && $msg['destino_id'] !== null ? (int)$msg['destino_id'] : 0;
    $dispTipo = in_array(($disp['tipo'] ?? 'tv'), ['tv', 'pdv'], true) ? (string)$disp['tipo'] : 'tv';
    $grupoId = (int)($disp['grupo_id'] ?? 0);
    if ($tipo === 'todos') return true;
    if ($tipo === 'todos_tv') return $dispTipo === 'tv';
    if ($tipo === 'dispositivo') return $id > 0 && $id === (int)$disp['id'];
    if ($tipo === 'grupo') return $id > 0 && $id === $grupoId;
    if ($tipo === 'grupo_tv') return $dispTipo === 'tv' && $id > 0 && $id === $grupoId;
    if ($tipo === 'grupo_pdv') return $dispTipo === 'pdv' && $id > 0 && $id === $grupoId;
    return false;
}

/**
 * Pendentes do caixa PDV: ativas, destinadas a ele e sem ação final
 * daquele caixa/terminal (ação de um terminal fecha p/ o caixa).
 * Registra a exibição na primeira entrega. Fila: mais antiga primeiro.
 */
function comunicacaoPendentesPdv(mysqli|PmBaseDb $conn, string $p,
        int $caixaId, int $terminalId): array {
    ensureComunicacaoSchema($conn, $p);
    $agora = date('Y-m-d H:i:s');
    $rows = pdvDbAll($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
        WHERE expira_em > ?
          AND (destino_tipo IN ('todos','grupo_pdv')
            OR (destino_tipo = 'caixa' AND destino_id = ? AND ? > 0)
            OR (destino_tipo = 'terminal' AND destino_id = ? AND ? > 0))
          AND NOT EXISTS (SELECT 1 FROM `{$p}comunicacao_entregas` e
            WHERE e.mensagem_id = `{$p}comunicacao_mensagens`.id
              AND e.acao IN ('confirmada','recusada','fechada')
              AND ((e.caixa_id = ? AND ? > 0)
                OR (e.terminal_id = ? AND ? > 0)
                OR (? = 0 AND ? = 0 AND e.destino_chave = 'pdv:sem-caixa')))
        ORDER BY id ASC LIMIT 50",
        [$agora, $caixaId, $caixaId, $terminalId, $terminalId,
         $caixaId, $caixaId, $terminalId, $terminalId, $caixaId, $terminalId]);
    $info = comunicacaoCaixaTerminalInfo($conn, $p, $caixaId, $terminalId);
    $chave = comunicacaoDestinoChavePdv($caixaId, $terminalId);
    $out = [];
    foreach ($rows as $row) {
        comunicacaoRegistrarExibicao($conn, $p, (int)$row['id'], $chave, [
            'caixa_id' => $info['caixa_id'], 'caixa_nome' => $info['caixa_nome'],
            'terminal_id' => $terminalId ?: null,
            'terminal_nome' => $info['terminal_nome']]);
        $out[] = comunicacaoMensagemNormalizar($row);
    }
    return $out;
}

/**
 * Alertas nas telas da base (MapOS): banner vermelho cobrindo 80%
 * da tela, com fechar/confirmar por usuário e expiração. Entrega
 * única por usuário (mapos:usuario:{id}): confirmar/fechar tira só
 * p/ ele; os demais continuam vendo até confirmar ou expirar.
 */
function comunicacaoAlertasBasePendentes(mysqli|PmBaseDb $conn, string $p,
        int $usuarioId, ?string $usuarioNome = null): array {
    ensureComunicacaoSchema($conn, $p);
    $chave = 'mapos:usuario:' . max(0, $usuarioId);
    $rows = pdvDbAll($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
        WHERE destino_tipo = 'mapos' AND expira_em > ?
          AND NOT EXISTS (SELECT 1 FROM `{$p}comunicacao_entregas` e
            WHERE e.mensagem_id = `{$p}comunicacao_mensagens`.id
              AND e.destino_chave = ?
              AND e.acao IN ('confirmada','recusada','fechada'))
        ORDER BY (categoria = 'emergencia') DESC, id ASC LIMIT 20",
        [date('Y-m-d H:i:s'), $chave]);
    $out = [];
    foreach ($rows as $row) {
        comunicacaoRegistrarExibicao($conn, $p, (int)$row['id'], $chave,
            ['caixa_nome' => $usuarioNome]);
        $out[] = comunicacaoMensagemNormalizar($row);
    }
    return $out;
}

/**
 * Mensagens ativas para o dispositivo (tv/exibir e tv/heartbeat):
 * chamadas + mensagens do admin destinadas a ele/grupo/todos,
 * sem ação final dele; registra a exibição. Fila FIFO.
 */

/**
 * Notificações do sistema da base (fonte real descoberta: a base
 * NÃO tem caixa/tabela de notificações; os avisos são derivados —
 * manutenção do painel (avisos_sistema), estoque baixo, OS
 * atrasadas e lançamentos vencidos). Leitura controlada pelo
 * Painel, só CONTAGENS (sem nome/valor/documento de cliente).
 * Tabela ausente = tipo indisponível (degrada, sem erro).
 */
function comunicacaoNotificacoesSistema(mysqli|PmBaseDb $conn, string $p, array $inst, array $config): array {
    $lista = [];
    $fonte = [];
    $contar = function (string $sql, array $params = []) use ($conn): ?int {
        try {
            $row = pdvDbOne($conn, $sql, $params);
            return $row === null ? null : (int)($row['n'] ?? 0);
        } catch (Throwable $e) {
            return null;
        }
    };
    if (!empty($config['notificacoes_sistema_tipo_manutencao'])) {
        $avisos = [];
        $fonte['manutencao'] = false;
        try {
            $root = resolveEffectiveMaposRoot(trim((string)($inst['mapos_root_path'] ?? '')));
            if ($root && is_dir($root)) {
                $fonte['manutencao'] = true;
                if (is_dir($root . DIRECTORY_SEPARATOR . 'install')) {
                    $avisos[] = 'A pasta install ainda está no servidor; apague-a.';
                }
                $pastaMig = $root . DIRECTORY_SEPARATOR . 'application'
                    . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
                $arquivos = [];
                foreach (glob($pastaMig . DIRECTORY_SEPARATOR . '*_*.php') ?: [] as $caminho) {
                    $nome = basename($caminho, '.php');
                    if (preg_match('/^\d{14}_/', $nome)) $arquivos[] = substr($nome, 0, 14);
                }
                $aplicada = '0';
                if (pdvTabelaExiste($conn, 'migrations')) {
                    $row = pdvDbOne($conn, "SELECT version FROM migrations LIMIT 1");
                    $aplicada = str_pad((string)($row['version'] ?? '0'), 14, '0', STR_PAD_LEFT);
                }
                $pendentes = count(array_filter($arquivos, fn($v) => strcmp($v, $aplicada) > 0));
                if ($pendentes > 0) {
                    $avisos[] = $pendentes === 1
                        ? 'Há 1 atualização do banco de dados pendente.'
                        : "Há {$pendentes} atualizações do banco de dados pendentes.";
                }
            }
        } catch (Throwable $e) { /* degrada */ }
        if ($avisos) {
            $lista[] = ['tipo' => 'manutencao', 'titulo' => 'Aviso de manutenção do sistema',
                'texto' => implode(' ', $avisos)];
        }
    }
    if (!empty($config['notificacoes_sistema_tipo_estoque'])) {
        $fonte['estoque'] = pdvTabelaExiste($conn, 'produtos');
        $n = $fonte['estoque'] ? $contar(
            "SELECT COUNT(*) AS n FROM produtos WHERE estoqueMinimo > 0 AND estoque <= estoqueMinimo") : null;
        if ($n) {
            $lista[] = ['tipo' => 'estoque', 'titulo' => 'Estoque baixo',
                'texto' => $n === 1 ? '1 produto está no estoque mínimo ou abaixo dele.'
                    : "{$n} produtos estão no estoque mínimo ou abaixo dele."];
        }
    }
    if (!empty($config['notificacoes_sistema_tipo_os'])) {
        $fonte['os'] = pdvTabelaExiste($conn, 'os');
        $n = null;
        if ($fonte['os'] && pdvTabelaExiste($conn, 'os_status')) {
            $n = $contar("SELECT COUNT(*) AS n FROM os
                LEFT JOIN os_status st ON st.id = os.status_id
                WHERE os.dataFinal IS NOT NULL AND os.dataFinal < CURDATE()
                  AND COALESCE(st.nome,'') NOT IN ('Finalizado','Cancelado','Faturado')");
        } elseif ($fonte['os']) {
            $n = $contar("SELECT COUNT(*) AS n FROM os
                WHERE dataFinal IS NOT NULL AND dataFinal < CURDATE()");
        }
        if ($n) {
            $lista[] = ['tipo' => 'os', 'titulo' => 'OS atrasadas',
                'texto' => $n === 1 ? '1 ordem de serviço está com o prazo vencido.'
                    : "{$n} ordens de serviço estão com o prazo vencido."];
        }
    }
    if (!empty($config['notificacoes_sistema_tipo_lancamentos'])) {
        $fonte['lancamentos'] = pdvTabelaExiste($conn, 'lancamentos');
        $n = $fonte['lancamentos'] ? $contar(
            "SELECT COUNT(*) AS n FROM lancamentos
             WHERE (baixado = 0 OR baixado IS NULL) AND data_vencimento < CURDATE()") : null;
        if ($n) {
            $lista[] = ['tipo' => 'lancamentos', 'titulo' => 'Lançamentos vencidos',
                'texto' => $n === 1 ? '1 lançamento está vencido e em aberto.'
                    : "{$n} lançamentos estão vencidos e em aberto."];
        }
    }
    return ['notificacoes' => $lista, 'fonte_disponivel' => $fonte];
}

/**
 * Materializa as notificações do sistema como mensagens de
 * comunicação (deduplicadas por hash, expiram em 1h ou quando a
 * condição some), no destino configurado. Na TV do cliente o
 * texto sai genérico (exibicao_neutra).
 */
function comunicacaoSincronizarNotificacoesSistema(LocalDbAdapter $db, array $inst,
        mysqli|PmBaseDb $conn, string $p): void {
    try {
        $config = tvConfig($db, $inst);
        if (empty($config['notificacoes_sistema_ativas'])) return;
        $atuais = comunicacaoNotificacoesSistema($conn, $p, $inst, $config)['notificacoes'];
        $destino = comunicacaoResolverDestino($conn, $p,
            (string)$config['notificacoes_sistema_destino_tipo'],
            (int)$config['notificacoes_sistema_destino_id'], true);
        $clienteDestino = comunicacaoResolverDestino($conn, $p,
            (string)($config['chamada_destino_tipo'] ?? 'todos_tv'),
            (int)($config['chamada_destino_id'] ?? 0), false);
        $neutra = comunicacaoDestinosSobrepoem($clienteDestino, $destino);
        $hashes = [];
        foreach ($atuais as $notif) {
            $hash = 'sis:' . substr(hash('sha256',
                $notif['tipo'] . '|' . $notif['texto'] . '|'
                . $destino['destino_tipo'] . '|' . ($destino['destino_id'] ?? '')), 0, 16);
            $hashes[] = $hash;
            $existente = pdvDbOne($conn, "SELECT id FROM `{$p}comunicacao_mensagens`
                WHERE tipo = 'notificacao_sistema' AND categoria = ? AND expira_em > NOW()
                ORDER BY id DESC LIMIT 1", [$hash]);
            if ($existente) continue;
            comunicacaoCriarMensagem($conn, $p, [
                'tipo' => 'notificacao_sistema',
                'titulo' => $notif['titulo'], 'texto' => $notif['texto'],
                'texto_voz' => $neutra ? 'Há um aviso do sistema para a equipe.' : $notif['texto'],
                'motivo' => null, 'categoria' => $hash,
                'exibicao_neutra' => $neutra,
                'destino_tipo' => $destino['destino_tipo'],
                'destino_id' => $destino['destino_id'],
                'destino_nome' => $destino['destino_nome'],
                'som' => (string)$config['notificacoes_sistema_som'],
                'volume' => (int)$config['notificacoes_sistema_volume'],
                'repetir' => false,
                'voz' => ['ativa' => false, 'velocidade' => 1.0, 'repetir' => 0, 'nome' => ''],
                'duracao_segundos' => (int)$config['notificacoes_sistema_duracao_segundos'],
                'expira_segundos' => 3600,
                'remetente_nome' => 'Sistema',
            ]);
        }
        // Condição sumiu: expira a notificação materializada.
        $ativas = pdvDbAll($conn, "SELECT id, categoria FROM `{$p}comunicacao_mensagens`
            WHERE tipo = 'notificacao_sistema' AND expira_em > NOW()");
        foreach ($ativas as $row) {
            if (!in_array((string)$row['categoria'], $hashes, true)) {
                pdvDbExec($conn, "UPDATE `{$p}comunicacao_mensagens`
                    SET expira_em = NOW() WHERE id = ?", [(int)$row['id']]);
            }
        }
    } catch (Throwable $e) {
        // Notificação do sistema nunca trava a exibição da TV.
        error_log('[Painel Master][notificacoes_sistema] ' . $e->getMessage());
    }
}

function comunicacaoParaDispositivo(mysqli|PmBaseDb $conn, string $p, array $disp,
        ?LocalDbAdapter $db = null, array $inst = []): array {
    ensureComunicacaoSchema($conn, $p);
    if ($db !== null && $inst) {
        comunicacaoSincronizarNotificacoesSistema($db, $inst, $conn, $p);
    }
    $dispId = (int)$disp['id'];
    $grupoId = (int)($disp['grupo_id'] ?? 0);
    $dispTipo = in_array(($disp['tipo'] ?? 'tv'), ['tv', 'pdv'], true) ? (string)$disp['tipo'] : 'tv';
    $agora = date('Y-m-d H:i:s');
    $rows = pdvDbAll($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
        WHERE expira_em > ?
          AND (destino_tipo = 'todos'
            OR (destino_tipo = 'todos_tv' AND ? = 'tv')
            OR (destino_tipo = 'dispositivo' AND destino_id = ?)
            OR (destino_tipo = 'grupo' AND destino_id = ? AND ? > 0)
            OR (destino_tipo = 'grupo_tv' AND ? = 'tv' AND destino_id = ? AND ? > 0)
            OR (destino_tipo = 'grupo_pdv' AND ? = 'pdv' AND destino_id = ? AND ? > 0))
          AND NOT EXISTS (SELECT 1 FROM `{$p}comunicacao_entregas` e
            WHERE e.mensagem_id = `{$p}comunicacao_mensagens`.id
              AND e.acao IN ('confirmada','recusada','fechada')
              AND e.destino_chave = ?)
        ORDER BY id ASC LIMIT 50",
        [$agora, $dispTipo, $dispId, $grupoId, $grupoId,
         $dispTipo, $grupoId, $grupoId, $dispTipo, $grupoId, $grupoId,
         'tv:dispositivo:' . $dispId]);
    $out = [];
    foreach ($rows as $row) {
        comunicacaoRegistrarExibicao($conn, $p, (int)$row['id'],
            'tv:dispositivo:' . $dispId,
            ['dispositivo_id' => $dispId, 'dispositivo_nome' => (string)($disp['nome'] ?? '') ?: null]);
        $out[] = comunicacaoMensagemNormalizar($row, 'tela');
    }
    return $out;
}

/**
 * Tela de TV logada SEM dispositivo identificado (tv/terminal?
 * comunicacao=1): só o que é para todas as TVs (todos/todos_tv).
 * Entrega registrada na chave tv:tela-logada; a confirmação de
 * exibição da tela (acao=exibida) entra na mesma chave.
 */
function comunicacaoParaTelaGenerica(mysqli|PmBaseDb $conn, string $p,
        ?LocalDbAdapter $db = null, array $inst = []): array {
    ensureComunicacaoSchema($conn, $p);
    if ($db !== null && $inst) {
        comunicacaoSincronizarNotificacoesSistema($db, $inst, $conn, $p);
    }
    $agora = date('Y-m-d H:i:s');
    $rows = pdvDbAll($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
        WHERE expira_em > ? AND destino_tipo IN ('todos','todos_tv')
          AND NOT EXISTS (SELECT 1 FROM `{$p}comunicacao_entregas` e
            WHERE e.mensagem_id = `{$p}comunicacao_mensagens`.id
              AND e.acao IN ('confirmada','recusada','fechada')
              AND e.destino_chave = 'tv:tela-logada')
        ORDER BY id ASC LIMIT 50", [$agora]);
    $out = [];
    foreach ($rows as $row) {
        comunicacaoRegistrarExibicao($conn, $p, (int)$row['id'],
            'tv:tela-logada', ['dispositivo_nome' => 'Tela de TV logada (sem dispositivo)']);
        $out[] = comunicacaoMensagemNormalizar($row, 'tela');
    }
    return $out;
}

/**
 * Quem deveria receber uma mensagem (destino_tipo/id) e quem está
 * online agora — base do diagnóstico visível e do aviso ao caixa
 * quando ninguém pode exibir (sem dispositivo, offline, não vinculado).
 */
function comunicacaoAlvoResumo(mysqli|PmBaseDb $conn, string $p,
        string $destinoTipo, ?int $destinoId): array {
    $dispositivos = [];
    try {
        foreach (pdvDbAll($conn, "SELECT * FROM `{$p}tv_dispositivos`
                WHERE ativo = 1 ORDER BY tipo, nome, id") as $d) {
            $msgFake = ['destino_tipo' => $destinoTipo, 'destino_id' => $destinoId];
            if (!comunicacaoAplicaDispositivo($msgFake, $d)) continue;
            $n = tvDispositivoNormalizar($d);
            $dispositivos[] = ['id' => $n['id'], 'nome' => $n['nome'],
                'tipo' => $n['tipo'], 'grupo_id' => $n['grupo_id'],
                'online' => $n['online'], 'vinculado' => $n['vinculado'],
                'ultimo_heartbeat_em' => $n['ultimo_heartbeat_em'],
                'ultimo_acesso_em' => $n['ultimo_acesso_em']];
        }
    } catch (Throwable $e) { /* diagnóstico acessório */ }
    $online = count(array_filter($dispositivos, fn($d) => $d['online']));
    $vinculados = count(array_filter($dispositivos, fn($d) => $d['vinculado']));
    $pdvRecebe = in_array($destinoTipo, ['todos', 'grupo_pdv', 'caixa', 'terminal'], true);
    $motivo = null;
    if (!$dispositivos && !$pdvRecebe) {
        $motivo = 'Nenhum dispositivo de TV ativo alcança este destino. '
            . 'Cadastre/vincule uma TV (TV Corporativa → Dispositivos) ou '
            . 'ajuste o destino nas Configurações.';
    } elseif ($dispositivos && $online === 0 && !$pdvRecebe) {
        $motivo = 'Dispositivo(s) de destino offline (sem heartbeat nos '
            . 'últimos 3 min): a TV precisa estar ligada na tela de '
            . 'exibição vinculada (pública /tv) ou na tela logada '
            . 'identificada (?dispositivo_id=).';
    }
    return ['dispositivos' => $dispositivos,
        'total_dispositivos' => count($dispositivos),
        'online' => $online, 'vinculados' => $vinculados,
        'pdv_recebe' => $pdvRecebe, 'motivo_sem_entrega' => $motivo];
}

/** Estado legível de uma mensagem a partir das entregas registradas. */
function comunicacaoEstadoEntrega(array $msg, array $entregas): array {
    $expirada = ($msg['status'] ?? '') === 'expirada';
    $exibidaTela = null; $entregue = null; $acaoFinal = null;
    foreach ($entregas as $e) {
        if (!empty($e['exibida_em'])) $entregue = $entregue ?: $e;
        if (($e['acao'] ?? '') === 'exibida') $exibidaTela = $exibidaTela ?: $e;
        if (in_array(($e['acao'] ?? ''), ['confirmada', 'recusada', 'fechada'], true)) {
            $acaoFinal = $acaoFinal ?: $e;
        }
    }
    if ($acaoFinal) {
        return ['estado' => 'acao_' . $acaoFinal['acao'],
            'rotulo' => 'Respondida (' . $acaoFinal['acao'] . ') em '
                . ($acaoFinal['acao_em'] ?? '—')];
    }
    if ($exibidaTela) {
        return ['estado' => 'exibida_na_tela',
            'rotulo' => 'Exibida na tela (confirmado pela TV) em '
                . ($exibidaTela['acao_em'] ?? $exibidaTela['exibida_em'] ?? '—')];
    }
    if ($entregue) {
        return ['estado' => $expirada ? 'entregue_e_expirada' : 'entregue',
            'rotulo' => 'Entregue ao dispositivo em '
                . ($entregue['exibida_em'] ?? '—')
                . ' (sem confirmação visual da tela ainda)'];
    }
    return ['estado' => $expirada ? 'expirada_sem_entrega' : 'aguardando_entrega',
        'rotulo' => $expirada
            ? 'Expirou sem nenhuma TV/caixa buscar a mensagem'
            : 'Aguardando uma TV/caixa do destino buscar (polling/heartbeat)'];
}

/**
 * Diagnóstico visível da comunicação (admin da TV e Retaguarda):
 * destino resolvido, dispositivos online/offline, som/voz efetivos
 * e a última chamada de cliente / solicitação / mensagem do admin
 * com estado de entrega e motivo quando não entregou.
 */
function comunicacaoDiagnostico(LocalDbAdapter $db, array $inst,
        mysqli|PmBaseDb $conn, string $p): array {
    ensureComunicacaoSchema($conn, $p);
    $config = tvConfig($db, $inst);
    $destinos = comunicacaoDestinosConfigurados($conn, $p, $config);
    $ultimas = [];
    foreach (['cliente' => 'chamada_caixa', 'supervisor' => 'solicitacao_caixa',
              'admin' => 'mensagem_admin', 'emergencia' => 'emergencia_caixa'] as $chave => $tipo) {
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
            WHERE tipo = ? ORDER BY id DESC LIMIT 1", [$tipo]);
        if (!$row) { $ultimas[$chave] = null; continue; }
        $msg = comunicacaoMensagemNormalizar($row);
        $entregas = array_map('comunicacaoEntregaNormalizar', pdvDbAll($conn,
            "SELECT * FROM `{$p}comunicacao_entregas`
             WHERE mensagem_id = ? ORDER BY id", [(int)$row['id']]));
        $alvo = comunicacaoAlvoResumo($conn, $p, (string)$row['destino_tipo'],
            isset($row['destino_id']) && $row['destino_id'] !== null
                ? (int)$row['destino_id'] : null);
        $estado = comunicacaoEstadoEntrega($msg, $entregas);
        $motivo = null;
        if (in_array($estado['estado'],
                ['aguardando_entrega', 'expirada_sem_entrega'], true)) {
            $motivo = $alvo['motivo_sem_entrega']
                ?: 'Destino tem dispositivo online, mas ele ainda não '
                    . 'buscou a mensagem: confira se a tela aberta é a '
                    . 'do dispositivo/grupo do destino (tela logada sem '
                    . '?dispositivo_id= só recebe "todas as TVs").';
        }
        $ultimas[$chave] = ['mensagem' => $msg, 'entregas' => $entregas,
            'estado' => $estado['estado'], 'estado_rotulo' => $estado['rotulo'],
            'motivo' => $motivo, 'alvo' => $alvo];
    }
    $dispositivos = [];
    foreach (pdvDbAll($conn, "SELECT d.*, g.nome AS grupo_nome
            FROM `{$p}tv_dispositivos` d
            LEFT JOIN `{$p}tv_grupos` g ON g.id = d.grupo_id
            ORDER BY d.tipo, d.ativo DESC, d.nome, d.id") as $d) {
        $n = tvDispositivoNormalizar($d);
        $dispositivos[] = ['id' => $n['id'], 'nome' => $n['nome'],
            'tipo' => $n['tipo'], 'grupo_id' => $n['grupo_id'],
            'grupo_nome' => $d['grupo_nome'] ?? null, 'ativo' => $n['ativo'],
            'online' => $n['online'], 'vinculado' => $n['vinculado'],
            'ultimo_heartbeat_em' => $n['ultimo_heartbeat_em'],
            'ultimo_acesso_em' => $n['ultimo_acesso_em']];
    }
    return [
        'destino_cliente' => $destinos['cliente'] + [
            'configurado' => (string)$config['chamada_cliente_destino'],
            'alvo' => comunicacaoAlvoResumo($conn, $p,
                $destinos['cliente']['destino_tipo'],
                $destinos['cliente']['destino_id'])],
        'destino_supervisor' => $destinos['supervisor'] + [
            'configurado_tipo' => (string)$config['solicitacao_destino_tipo'],
            'alvo' => comunicacaoAlvoResumo($conn, $p,
                $destinos['supervisor']['destino_tipo'],
                $destinos['supervisor']['destino_id'])],
        'supervisor_sobrepoe_tv_cliente' => $destinos['supervisor_sobrepoe_tv_cliente'],
        'aviso' => $destinos['aviso'],
        'som_voz' => [
            'chamada_som' => $config['chamada_som'],
            'chamada_volume' => $config['chamada_volume'],
            'chamada_voz_ativa' => !empty($config['chamada_voz_ativa']),
            'solicitacao_som' => $config['solicitacao_som'],
            'solicitacao_voz_ativa' => !empty($config['solicitacao_voz_ativa']),
            'mensagem_voz_ativa' => !empty($config['mensagem_voz_ativa']),
            'orientacao' => 'Som/voz nascem ligados. Se o navegador da TV '
                . 'bloquear o áudio automático, a tela mostra o botão '
                . '"Ativar som e voz": toque nele uma vez na TV.',
        ],
        'dispositivos' => $dispositivos,
        'ultimas' => $ultimas,
        'servidor_em' => date('c'),
    ];
}

/** Histórico (mais recentes no topo, com entregas; inclui expiradas). */
function comunicacaoHistorico(mysqli|PmBaseDb $conn, string $p, int $limite = 50,
        ?string $de = null, ?string $ate = null): array {
    ensureComunicacaoSchema($conn, $p);
    $limite = max(1, min(200, $limite));
    $onde = '';
    $params = [];
    if ($de !== null && $ate !== null) {
        $onde = 'WHERE criado_em >= ? AND criado_em < ?';
        $params = [$de, $ate];
    }
    $rows = pdvDbAll($conn, "SELECT * FROM `{$p}comunicacao_mensagens` {$onde}
        ORDER BY id DESC LIMIT {$limite}", $params);
    if (!$rows) return [];
    $ids = array_map(fn($r) => (int)$r['id'], $rows);
    $entregas = [];
    foreach (pdvDbAll($conn, "SELECT * FROM `{$p}comunicacao_entregas`
            WHERE mensagem_id IN (" . implode(',', $ids) . ") ORDER BY id") as $e) {
        $entregas[(int)$e['mensagem_id']][] = comunicacaoEntregaNormalizar($e);
    }
    $out = [];
    foreach ($rows as $row) {
        $msg = comunicacaoMensagemNormalizar($row);
        $msg['entregas'] = $entregas[(int)$row['id']] ?? [];
        $out[] = $msg;
    }
    return $out;
}

/** Seção comunicacao do tv/relatorios: totais por tipo/ação + últimas. */
function comunicacaoResumoRelatorio(mysqli|PmBaseDb $conn, string $p,
        ?string $de = null, ?string $ate = null): array {
    ensureComunicacaoSchema($conn, $p);
    $ondeMsg = '';
    $params = [];
    if ($de !== null && $ate !== null) {
        $ondeMsg = 'WHERE criado_em >= ? AND criado_em < ?';
        $params = [$de, $ate];
    }
    $porTipo = [];
    foreach (pdvDbAll($conn, "SELECT tipo, COUNT(*) AS n,
            SUM(expira_em > ?) AS ativas
        FROM `{$p}comunicacao_mensagens` {$ondeMsg} GROUP BY tipo ORDER BY tipo",
        array_merge([date('Y-m-d H:i:s')], $params)) as $r) {
        $porTipo[] = ['tipo' => (string)$r['tipo'], 'total' => (int)$r['n'],
            'ativas' => (int)($r['ativas'] ?? 0)];
    }
    $porAcao = [];
    foreach (pdvDbAll($conn, "SELECT COALESCE(e.acao, 'exibida') AS acao, COUNT(*) AS n
        FROM `{$p}comunicacao_entregas` e
        JOIN `{$p}comunicacao_mensagens` m ON m.id = e.mensagem_id
        " . ($ondeMsg ? str_replace('criado_em', 'm.criado_em', $ondeMsg) : '') . "
        GROUP BY COALESCE(e.acao, 'exibida') ORDER BY acao", $params) as $r) {
        $porAcao[] = ['acao' => (string)$r['acao'], 'total' => (int)$r['n']];
    }
    $total = array_sum(array_column($porTipo, 'total'));
    $ativas = array_sum(array_column($porTipo, 'ativas'));
    $porSituacao = ['cliente' => 0, 'supervisor' => 0, 'sistema' => 0, 'admin' => 0];
    foreach ($porTipo as $t) {
        $chave = $t['tipo'] === 'chamada_caixa' ? 'cliente'
            : (in_array($t['tipo'], ['solicitacao_caixa', 'emergencia_caixa'], true) ? 'supervisor'
            : ($t['tipo'] === 'notificacao_sistema' ? 'sistema' : 'admin'));
        $porSituacao[$chave] += $t['total'];
    }
    return [
        'total' => $total, 'ativas' => $ativas, 'expiradas' => $total - $ativas,
        'por_tipo' => $porTipo, 'por_situacao' => $porSituacao, 'por_acao' => $porAcao,
        'ultimas' => comunicacaoHistorico($conn, $p, 20, $de, $ate),
    ];
}

/** Insere a mensagem e devolve a linha normalizada. */
function comunicacaoCriarMensagem(mysqli|PmBaseDb $conn, string $p, array $f): array {
    $agora = time();
    $expiraSeg = max(30, min(86400, (int)($f['expira_segundos'] ?? 3600)));
    $id = pdvDbExec($conn, "INSERT INTO `{$p}comunicacao_mensagens`
        (tipo, titulo, texto, motivo, categoria, chamado_cliente_id,
         chamado_cliente_nome, chamado_os_id, texto_voz, exibicao_neutra,
         origem_caixa_id, origem_caixa_nome, origem_caixa_numero,
         origem_turno_id, origem_malote_numero,
         origem_terminal_id, origem_terminal_nome, origem_usuario_id,
         origem_usuario_nome, destino_tipo, destino_id, destino_nome, som,
         volume, repetir, voz_ativa, voz_velocidade, voz_repetir, voz_nome,
         duracao_segundos, remetente_id, remetente_nome, criado_em, expira_em)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$f['tipo'], $f['titulo'] ?? null, $f['texto'] ?? null, $f['motivo'] ?? null,
         $f['categoria'] ?? null,
         $f['chamado_cliente_id'] ?? null, $f['chamado_cliente_nome'] ?? null,
         $f['chamado_os_id'] ?? null, $f['texto_voz'] ?? null,
         !empty($f['exibicao_neutra']) ? 1 : 0,
         $f['origem_caixa_id'] ?? null, $f['origem_caixa_nome'] ?? null,
         $f['origem_caixa_numero'] ?? null, $f['origem_turno_id'] ?? null,
         $f['origem_malote_numero'] ?? null,
         $f['origem_terminal_id'] ?? null, $f['origem_terminal_nome'] ?? null,
         $f['origem_usuario_id'] ?? null, $f['origem_usuario_nome'] ?? null,
         $f['destino_tipo'], $f['destino_id'] ?? null, $f['destino_nome'] ?? null,
         $f['som'] ?? 'suave', max(0, min(100, (int)($f['volume'] ?? 80))),
         !empty($f['repetir']) ? 1 : 0,
         !empty($f['voz']['ativa']) ? 1 : 0,
         round(max(0.5, min(2.0, is_numeric($f['voz']['velocidade'] ?? null)
             ? (float)$f['voz']['velocidade'] : 1.0)), 2),
         is_bool($f['voz']['repetir'] ?? null) ? ($f['voz']['repetir'] ? 1 : 0)
             : max(0, min(5, (int)($f['voz']['repetir'] ?? 0))),
         isset($f['voz']['nome']) && trim((string)$f['voz']['nome']) !== ''
             ? mb_substr(trim((string)$f['voz']['nome']), 0, 80) : null,
         max(3, min(3600, (int)($f['duracao_segundos'] ?? 30))),
         $f['remetente_id'] ?? null, $f['remetente_nome'] ?? null,
         date('Y-m-d H:i:s', $agora), date('Y-m-d H:i:s', $agora + $expiraSeg)]);
    return comunicacaoMensagemNormalizar(pdvDbOne($conn,
        "SELECT * FROM `{$p}comunicacao_mensagens` WHERE id = ?", [$id]));
}


/**
 * Resolve o destino configurado (cliente ou supervisor) p/ o
 * destino_tipo/id gravados na mensagem. Inválido/inativo cai p/
 * todas as TVs COM aviso (nunca silêncio). 'alvo_tipo' tv|pdv|null
 * e 'grupo_id' do dispositivo servem p/ detectar sobreposição com
 * a TV de chamada de cliente.
 */
function comunicacaoResolverDestino(mysqli|PmBaseDb $conn, string $p,
        string $cfgTipo, int $cfgId, bool $supervisor): array {
    $rotulo = $supervisor ? 'supervisor' : 'chamada de cliente';
    $base = ['destino_tipo' => 'todos_tv', 'destino_id' => null,
        'destino_nome' => 'Todas as TVs', 'aviso' => null,
        'alvo_tipo' => 'tv', 'grupo_id' => null];
    if ($cfgTipo === 'todos') {
        return array_merge($base, ['destino_tipo' => 'todos',
            'destino_nome' => 'TVs e caixas PDV']);
    }
    if ($cfgTipo === 'todos_tv') return $base;
    if ($cfgTipo === 'grupo' && $cfgId > 0) {
        $grupo = pdvDbOne($conn, "SELECT * FROM `{$p}tv_grupos` WHERE id = ?", [$cfgId]);
        $grupoTipo = in_array(($grupo['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
            ? (string)$grupo['tipo'] : 'tv';
        if ($grupo && !empty($grupo['ativo']) && ($supervisor || $grupoTipo === 'tv')) {
            return array_merge($base, [
                'destino_tipo' => $grupoTipo === 'pdv' ? 'grupo_pdv' : 'grupo_tv',
                'destino_id' => $cfgId, 'destino_nome' => (string)$grupo['nome'],
                'alvo_tipo' => $grupoTipo, 'grupo_id' => $cfgId]);
        }
        $base['aviso'] = 'Grupo de destino do ' . $rotulo
            . ' inválido/inativo nas configurações da TV Corporativa; enviada para todas as TVs.';
        return $base;
    }
    if ($cfgTipo === 'dispositivo' && $cfgId > 0) {
        $disp = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?", [$cfgId]);
        $dispTipo = in_array(($disp['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
            ? (string)$disp['tipo'] : 'tv';
        if ($disp && !empty($disp['ativo']) && ($supervisor || $dispTipo === 'tv')) {
            return array_merge($base, ['destino_tipo' => 'dispositivo',
                'destino_id' => $cfgId, 'destino_nome' => (string)$disp['nome'],
                'alvo_tipo' => $dispTipo,
                'grupo_id' => isset($disp['grupo_id']) && $disp['grupo_id'] !== null
                    ? (int)$disp['grupo_id'] : null]);
        }
        $base['aviso'] = 'Dispositivo de destino do ' . $rotulo
            . ' inválido/inativo nas configurações da TV Corporativa; enviada para todas as TVs.';
        return $base;
    }
    $base['aviso'] = 'Destino do ' . $rotulo
        . ' incompleto nas configurações da TV Corporativa; enviada para todas as TVs.';
    return $base;
}

/**
 * O destino do supervisor alcança a TV de chamada de cliente?
 * Se sim, a exibição na tela vira NEUTRA (sem motivo interno).
 */
function comunicacaoDestinosSobrepoem(array $cliente, array $supervisor): bool {
    if (in_array($supervisor['destino_tipo'], ['todos', 'todos_tv'], true)) return true;
    if (($supervisor['alvo_tipo'] ?? null) !== 'tv') return false;
    if ($cliente['destino_tipo'] === 'todos_tv' || $cliente['destino_tipo'] === 'todos') return true;
    if ($cliente['destino_tipo'] === 'grupo_tv') {
        if ($supervisor['destino_tipo'] === 'grupo_tv'
                && $supervisor['destino_id'] === $cliente['destino_id']) return true;
        return $supervisor['destino_tipo'] === 'dispositivo'
            && ($supervisor['grupo_id'] ?? null) === $cliente['destino_id'];
    }
    if ($cliente['destino_tipo'] === 'dispositivo') {
        if ($supervisor['destino_tipo'] === 'dispositivo'
                && $supervisor['destino_id'] === $cliente['destino_id']) return true;
        return $supervisor['destino_tipo'] === 'grupo_tv'
            && ($cliente['grupo_id'] ?? null) !== null
            && $supervisor['destino_id'] === $cliente['grupo_id'];
    }
    return false;
}

/** Destinos configurados das duas situações + aviso de sobreposição. */
function comunicacaoDestinosConfigurados(mysqli|PmBaseDb $conn, string $p, array $config): array {
    $cliente = comunicacaoResolverDestino($conn, $p,
        (string)($config['chamada_destino_tipo'] ?? 'todos_tv'),
        (int)($config['chamada_destino_id'] ?? 0), false);
    $supTipo = (string)($config['solicitacao_destino_tipo'] ?? 'padrao');
    $supervisor = $supTipo === 'padrao' ? $cliente
        : comunicacaoResolverDestino($conn, $p, $supTipo,
            (int)($config['solicitacao_destino_id'] ?? 0), true);
    $sobrepoe = comunicacaoDestinosSobrepoem($cliente, $supervisor);
    $limpar = fn(array $d) => ['destino_tipo' => $d['destino_tipo'],
        'destino_id' => $d['destino_id'], 'destino_nome' => $d['destino_nome'],
        'aviso' => $d['aviso']];
    return ['cliente' => $limpar($cliente), 'supervisor' => $limpar($supervisor),
        'supervisor_sobrepoe_tv_cliente' => $sobrepoe,
        'aviso' => $sobrepoe
            ? 'Atenção: o destino do supervisor alcança a TV de chamada de cliente. '
                . 'Para não expor motivo interno ao cliente, a tela mostrará só um aviso '
                . 'neutro ("Equipe, por favor, comparecer ao caixa"), sem o motivo. '
                . 'Configure um dispositivo/grupo de supervisão separado para ver o motivo.'
            : null];
}

/**
 * Despacho comunicacao/* (chave do PDV chama/lê/age; chave da TV
 * manda mensagem do admin — exige usuario_admin —, lista destinos,
 * histórico e age pelo dispositivo).
 */
function moduleApiComunicacao(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'comunicacao/')) return null;
    $metodos = [
        'comunicacao/chamar' => ['POST'], 'comunicacao/mensagem' => ['POST'],
        'comunicacao/pendentes' => ['GET'], 'comunicacao/acao' => ['POST'],
        'comunicacao/destinos' => ['GET'], 'comunicacao/historico' => ['GET'],
        'comunicacao/destinos_chamada_cliente' => ['GET'],
        'comunicacao/diagnostico' => ['GET'],
        'comunicacao/alertas_base' => ['GET'],
        'comunicacao/alertas_base/acao' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de comunicação não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $slug = (string)($ctx['module_slug'] ?? '');
    $chaves = [
        'comunicacao/chamar' => ['mapos-pdv'],
        // Retaguarda do PDV (pmPdvAdmin conferido abaixo) também
        // lista histórico/destinos e envia mensagem aos caixas —
        // antes só a chave da TV alcançava essas rotas e a
        // Retaguarda nunca via as mensagens/chamadas do caixa.
        'comunicacao/mensagem' => ['mapos-tv-corporativa', 'mapos-pdv'],
        'comunicacao/pendentes' => ['mapos-pdv'],
        'comunicacao/acao' => ['mapos-pdv', 'mapos-tv-corporativa'],
        'comunicacao/destinos' => ['mapos-tv-corporativa', 'mapos-pdv'],
        'comunicacao/destinos_chamada_cliente' => ['mapos-pdv', 'mapos-tv-corporativa'],
        'comunicacao/historico' => ['mapos-tv-corporativa', 'mapos-pdv'],
        'comunicacao/diagnostico' => ['mapos-pdv', 'mapos-tv-corporativa'],
        'comunicacao/alertas_base' => ['mapos-tv-corporativa'],
        'comunicacao/alertas_base/acao' => ['mapos-tv-corporativa'],
    ][$route];
    if (!in_array($slug, $chaves, true)) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Rota de comunicação exclusiva de: ' . implode(', ', $chaves) . '.']];
    }
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $bool = fn($v, bool $padrao) => $v === null ? $padrao
        : (is_bool($v) ? $v : !in_array(strtolower((string)$v), ['0', 'false', 'nao', 'não', ''], true));

    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)$ctx['installation_id'];
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    try {
        ensureTvSchema($conn, $p);
        ensureComunicacaoSchema($conn, $p);
        $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
        $usuarioNome = mb_substr(trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? '')), 0, 120);
        // Retaguarda do PDV: histórico/destinos/envio/confirmação
        // pela chave do PDV exigem pmPdvAdmin conferido contra a
        // base (flag do navegador não basta; mesmo padrão da
        // conferência de fechamentos).
        $retaguardaPedida = !empty($body['retaguarda_admin']) || !empty($query['retaguarda_admin']);
        $retaguardaVerificada = false;
        if ($slug === 'mapos-pdv'
                && (in_array($route, ['comunicacao/mensagem', 'comunicacao/destinos',
                        'comunicacao/historico'], true)
                    || ($route === 'comunicacao/acao' && $retaguardaPedida))) {
            if (!$usuarioId || !pdvUsuarioEhAdminRetaguarda($conn, $usuarioId)) {
                return [403, ['code' => 'FORBIDDEN',
                    'message' => 'Mensagens e chamadas na Retaguarda exigem administrador da Frente de Caixa (pmPdvAdmin).']];
            }
            $retaguardaVerificada = true;
        }

        switch ($route) {
        case 'comunicacao/chamar': {
            $config = tvConfig($db, $inst);
            $caixaId = max(0, (int)($body['caixa_id'] ?? 0));
            $terminalId = max(0, (int)($body['terminal_id'] ?? 0));
            $info = comunicacaoCaixaTerminalInfo($conn, $p, $caixaId, $terminalId);
            if ($info['caixa_id']) $caixaId = (int)$info['caixa_id'];
            $caixaNome = trim((string)($info['caixa_nome'] ?? ''))
                ?: mb_substr(trim((string)($body['caixa_nome'] ?? '')), 0, 180) ?: 'Caixa';
            $terminalNome = trim((string)($info['terminal_nome'] ?? ''))
                ?: mb_substr(trim((string)($body['terminal_nome'] ?? '')), 0, 180) ?: null;
            $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255) ?: null;
            // Contrato da tela (1.8.6m): caixa_numero/turno_id/
            // malote_numero identificam qual PDV chamou. O servidor
            // confere no turno aberto (dado do servidor vence).
            $caixaNumero = trim((string)($info['caixa_numero'] ?? ''))
                ?: mb_substr(trim((string)($body['caixa_numero'] ?? '')), 0, 20) ?: null;
            $turnoIdChamada = max(0, (int)($body['turno_id'] ?? 0)) ?: null;
            $maloteNumero = mb_substr(trim((string)($body['malote_numero'] ?? '')), 0, 60) ?: null;
            if ($turnoIdChamada && pdvTabelaExiste($conn, "{$p}pdv_turnos")) {
                try {
                    $turnoChamada = pdvDbOne($conn,
                        "SELECT caixa_id, caixa_nome, caixa_numero, malote_numero, terminal_id
                         FROM `{$p}pdv_turnos` WHERE id = ?", [$turnoIdChamada]);
                    if ($turnoChamada) {
                        if (!$caixaId && !empty($turnoChamada['caixa_id'])) {
                            $caixaId = (int)$turnoChamada['caixa_id'];
                        }
                        if (trim((string)($turnoChamada['caixa_nome'] ?? '')) !== '') {
                            $caixaNome = trim((string)$turnoChamada['caixa_nome']);
                        }
                        $caixaNumero = trim((string)($turnoChamada['caixa_numero'] ?? ''))
                            ?: $caixaNumero;
                        $maloteNumero = trim((string)($turnoChamada['malote_numero'] ?? ''))
                            ?: $maloteNumero;
                        if (!$terminalId && !empty($turnoChamada['terminal_id'])) {
                            $terminalId = (int)$turnoChamada['terminal_id'];
                        }
                    }
                } catch (Throwable $e) { /* identificação acessória */ }
            }
            if ($caixaNumero && $caixaNome === 'Caixa') {
                $caixaNome = 'Caixa ' . $caixaNumero;
            }
            // DUAS situações distintas (Edgar): 1) operador chamando
            // o CLIENTE — tela educada na TV de chamada configurada,
            // motivo interno NUNCA entra (ignorado por código);
            // 2) chamada de SUPERVISOR — motivos rápidos internos,
            // destino próprio discreto. Legado: categoria de
            // supervisor => supervisor; sem categoria => cliente.
            $categorias = ['troco' => 'Troco', 'sangria' => 'Sangria',
                'ajuda' => 'Preciso de ajuda',
                'gerente' => 'Falar com o gerente/supervisor',
                'cliente_situacao' => 'Situação com cliente',
                'emergencia' => 'EMERGÊNCIA',
                'outro' => 'Outro'];
            $categoria = strtolower(trim((string)($body['categoria_solicitacao']
                ?? $body['categoria'] ?? '')));
            $situacao = strtolower(trim((string)($body['situacao'] ?? '')));
            // emergencia=true da tela vence situação/categoria.
            $emergenciaPedida = !empty($body['emergencia'])
                && !in_array(strtolower((string)$body['emergencia']),
                    ['0', 'false', 'nao', 'não'], true);
            if ($emergenciaPedida) {
                $categoria = 'emergencia';
                $situacao = 'supervisor';
            }
            if ($situacao === 'cliente' || $categoria === 'cliente') {
                $solicitacao = false;
            } elseif ($situacao === 'supervisor' || isset($categorias[$categoria])) {
                $solicitacao = true;
            } else {
                $solicitacao = false;
            }
            if ($solicitacao && !isset($categorias[$categoria])) $categoria = 'outro';
            if (!$solicitacao) { $categoria = 'cliente'; $motivo = null; }
            $tipoMsg = $solicitacao ? 'solicitacao_caixa' : 'chamada_caixa';
            // Quem é chamado (só na situação cliente): cliente
            // selecionado no caixa e/ou OS importada. Nome com termo
            // interno é descartado (cai no texto genérico educado).
            $chamadoClienteId = $solicitacao ? null
                : (max(0, (int)($body['cliente_id'] ?? $body['chamado_cliente_id'] ?? 0)) ?: null);
            $chamadoClienteNome = $solicitacao ? null
                : comunicacaoTextoSeguroCliente($body['cliente_nome'] ?? $body['chamado_cliente_nome'] ?? null);
            $chamadoOsId = $solicitacao ? null
                : (max(0, (int)($body['os_id'] ?? $body['chamado_os_id'] ?? 0)) ?: null);
            if (!$solicitacao) {
                // Caixa/terminal/operador também passam pelo filtro:
                // nada interno na tela do cliente.
                $caixaNome = comunicacaoTextoSeguroCliente($caixaNome) ?: 'Caixa';
                $terminalNome = comunicacaoTextoSeguroCliente($terminalNome);
                $usuarioNome = comunicacaoTextoSeguroCliente($usuarioNome, 120) ?? '';
            }
            // Anti-spam: mesma origem chamando de novo em <10s recebe
            // a chamada ativa existente, sem duplicar o alerta.
            $desde = date('Y-m-d H:i:s', time() - 10);
            // Emergência tem anti-spam próprio (não é bloqueada por
            // uma chamada comum de segundos atrás, nem vice-versa).
            $antiCategoria = $categoria === 'emergencia' ? "AND categoria = 'emergencia'" : "AND COALESCE(categoria,'') <> 'emergencia'";
            $agora = date('Y-m-d H:i:s');
            if ($terminalId > 0) {
                $existente = pdvDbOne($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
                    WHERE tipo = ? {$antiCategoria} AND origem_terminal_id = ?
                      AND criado_em >= ? AND expira_em > ? ORDER BY id DESC LIMIT 1",
                    [$tipoMsg, $terminalId, $desde, $agora]);
            } elseif ($caixaId > 0) {
                $existente = pdvDbOne($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
                    WHERE tipo = ? {$antiCategoria} AND origem_caixa_id = ?
                      AND criado_em >= ? AND expira_em > ? ORDER BY id DESC LIMIT 1",
                    [$tipoMsg, $caixaId, $desde, $agora]);
            } elseif ($usuarioId > 0) {
                $existente = pdvDbOne($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
                    WHERE tipo = ? {$antiCategoria} AND origem_usuario_id = ?
                      AND criado_em >= ? AND expira_em > ? ORDER BY id DESC LIMIT 1",
                    [$tipoMsg, $usuarioId, $desde, $agora]);
            } else {
                $existente = pdvDbOne($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
                    WHERE tipo = ? {$antiCategoria} AND origem_caixa_nome = ?
                      AND criado_em >= ? AND expira_em > ? ORDER BY id DESC LIMIT 1",
                    [$tipoMsg, $caixaNome, $desde, $agora]);
            }
            if ($existente) {
                return [200, ['mensagem' => comunicacaoMensagemNormalizar($existente),
                    'duplicada' => true,
                    'aviso' => ($solicitacao ? 'Chamada de supervisor' : 'Chamada de cliente') . ' já enviada há poucos segundos; mantida a ativa, sem duplicar.']];
            }

            // Onde mostrar (config TV ↔ PDV, por ação): TV, telas
            // da base (MapOS) e/ou dispositivo (caixas/Retaguarda).
            $acaoAlerta = $solicitacao ? $categoria : 'chamar_cliente';
            $destinoAlerta = tvPdvAlertaDestino($config, $acaoAlerta);
            // Destino da TV (config existente): cliente só TVs;
            // supervisor destino próprio ou 'padrao' seguindo o do
            // cliente. Inválido cai p/ todas as TVs + aviso.
            $destinosCfg = comunicacaoDestinosConfigurados($conn, $p, $config);
            $destinoResolvido = comunicacaoResolverDestino($conn, $p,
                $solicitacao && ($config['solicitacao_destino_tipo'] ?? 'padrao') !== 'padrao'
                    ? (string)$config['solicitacao_destino_tipo']
                    : (string)($config['chamada_destino_tipo'] ?? 'todos_tv'),
                $solicitacao && ($config['solicitacao_destino_tipo'] ?? 'padrao') !== 'padrao'
                    ? (int)($config['solicitacao_destino_id'] ?? 0)
                    : (int)($config['chamada_destino_id'] ?? 0),
                $solicitacao);
            $aviso = $destinoAlerta['tv'] ? $destinoResolvido['aviso'] : null;
            // Supervisor alcançando a TV do cliente: exibição NEUTRA
            // só na cópia da TV (MapOS/dispositivo são internos e
            // mostram o motivo).
            $exibicaoNeutra = $solicitacao && $destinoAlerta['tv']
                && !empty($destinosCfg['supervisor_sobrepoe_tv_cliente']);
            if ($exibicaoNeutra) {
                $aviso = trim(($aviso ? $aviso . ' ' : '')
                    . 'Destino do supervisor alcança a TV de chamada de cliente: '
                    . 'a tela mostrará só um aviso neutro, sem o motivo. '
                    . 'Configure um dispositivo/grupo de supervisão na TV Corporativa.');
            }
            if (!$destinoAlerta['tv'] && !$destinoAlerta['mapos']
                    && !$destinoAlerta['dispositivo']) {
                $aviso = trim(($aviso ? $aviso . ' ' : '')
                    . 'Esta ação está configurada para não mostrar alerta (TV Corporativa → Integração com o PDV).');
            }
            // TV desativada nesta base: avisa em vez de fingir entrega.
            if ($destinoAlerta['tv']) {
                try {
                    $stTv = $db->prepare('SELECT d.status, d.connection_status
                        FROM ext_module_deployments d
                        JOIN ext_modules m ON m.id = d.module_id
                        WHERE m.slug = ? AND d.installation_id = ? LIMIT 1');
                    $slugTv = 'mapos-tv-corporativa';
                    $stTv->bind_param('si', $slugTv, $instId);
                    $stTv->execute();
                    $depTv = $stTv->get_result()->fetch_assoc() ?: null;
                    $stTv->close();
                    if (!$depTv || $depTv['status'] !== 'active'
                            || $depTv['connection_status'] !== 'connected') {
                        $aviso = trim(($aviso ? $aviso . ' ' : '')
                            . 'TV Corporativa não está ativa nesta instalação; a chamada pode não aparecer em nenhuma TV.');
                    }
                } catch (Throwable $e) { /* aviso acessório */ }
            }

            if ($solicitacao) {
                $rotuloCategoria = $categorias[$categoria];
                $motivoFinal = $motivo && stripos($motivo, $rotuloCategoria) !== 0
                    ? $rotuloCategoria . ' — ' . $motivo : ($motivo ?: $rotuloCategoria);
                $emergencia = $categoria === 'emergencia';
                $titulo = $emergencia
                    ? 'EMERGÊNCIA — ' . $caixaNome
                    : 'Supervisor — ' . $caixaNome . ': ' . $rotuloCategoria;
                // Emergência mostra qual PDV chamou + mensagem
                // padrão configurável na TV Corporativa.
                $texto = ($emergencia
                    ? 'EMERGÊNCIA no ' . $caixaNome . ': '
                        . trim((string)($config['emergencia_mensagem_padrao']
                            ?? 'Comparecer imediatamente.'))
                        . ($motivo ? ' Motivo: ' . $motivo . '.' : '')
                    : $caixaNome . ' solicita supervisor: ' . $motivoFinal)
                    . ($terminalNome ? ' (' . $terminalNome . ')' : '')
                    . ($usuarioNome !== '' ? ' — ' . $usuarioNome : '')
                    . ($emergencia && $maloteNumero ? ' · Malote ' . $maloteNumero : '')
                    . '.';
                $textoVozInterno = $emergencia
                    ? 'Emergência no ' . $caixaNome . '. '
                        . trim((string)($config['emergencia_mensagem_padrao']
                            ?? 'Comparecer imediatamente.'))
                    : $caixaNome . ' solicita supervisor. Motivo: ' . $motivoFinal . '.';
                $textoVoz = $exibicaoNeutra
                    ? 'Equipe, por favor, comparecer imediatamente ao '
                        . (comunicacaoTextoSeguroCliente($caixaNome) ?: 'Caixa') . '.'
                    : $textoVozInterno;
            } else {
                $motivoFinal = null;
                $educado = comunicacaoChamadaClienteTextos(
                    $caixaNome, $chamadoClienteNome, $chamadoOsId);
                $titulo = $educado['titulo'];
                $texto = $educado['texto'];
                $textoVoz = $educado['texto_voz'];
                $textoVozInterno = $textoVoz;
            }
            $baseMsg = [
                'tipo' => $tipoMsg,
                'titulo' => mb_substr($titulo, 0, 180),
                'texto' => mb_substr($texto, 0, 1000),
                'motivo' => $motivoFinal,
                'categoria' => $categoria,
                'chamado_cliente_id' => $chamadoClienteId,
                'chamado_cliente_nome' => $chamadoClienteNome,
                'chamado_os_id' => $chamadoOsId,
                'origem_caixa_id' => $caixaId ?: null,
                'origem_caixa_nome' => $caixaNome,
                'origem_caixa_numero' => $caixaNumero,
                'origem_turno_id' => $turnoIdChamada,
                'origem_malote_numero' => $maloteNumero,
                'origem_terminal_id' => $terminalId ?: null,
                'origem_terminal_nome' => $terminalNome,
                'origem_usuario_id' => $usuarioId ?: null,
                'origem_usuario_nome' => $usuarioNome !== '' ? $usuarioNome : null,
                'som' => (string)($solicitacao ? $config['solicitacao_som'] : $config['chamada_som']),
                'volume' => (int)($solicitacao ? $config['solicitacao_volume'] : $config['chamada_volume']),
                'repetir' => !empty($solicitacao ? $config['solicitacao_repetir'] : $config['chamada_repetir']),
                'voz' => $solicitacao
                    ? ['ativa' => !empty($config['solicitacao_voz_ativa']),
                        'velocidade' => (float)$config['solicitacao_voz_velocidade'],
                        'repetir' => (int)$config['solicitacao_voz_repetir'],
                        'nome' => (string)$config['solicitacao_voz_nome']]
                    : ['ativa' => !empty($config['chamada_voz_ativa']),
                        'velocidade' => (float)$config['chamada_voz_velocidade'],
                        'repetir' => (int)$config['chamada_voz_repetir'],
                        'nome' => (string)$config['chamada_voz_nome']],
                'duracao_segundos' => (int)($solicitacao ? $config['solicitacao_duracao_segundos'] : $config['chamada_duracao_segundos']),
                'expira_segundos' => (int)($solicitacao ? $config['solicitacao_expira_segundos'] : $config['chamada_expira_segundos']),
                'remetente_id' => $usuarioId ?: null,
                'remetente_nome' => $usuarioNome !== '' ? $usuarioNome : $caixaNome,
            ];
            $alertas = [];
            if ($destinoAlerta['tv']) {
                $alertas['tv'] = comunicacaoCriarMensagem($conn, $p, array_merge($baseMsg, [
                    'texto_voz' => mb_substr($textoVoz, 0, 1000),
                    'exibicao_neutra' => $exibicaoNeutra,
                    'destino_tipo' => $destinoResolvido['destino_tipo'],
                    'destino_id' => $destinoResolvido['destino_id'],
                    'destino_nome' => $destinoResolvido['destino_nome'],
                ]));
            }
            if ($destinoAlerta['mapos']) {
                // Banner vermelho 80% nas telas da base, com
                // fechar/confirmar por usuário e expiração.
                $alertas['mapos'] = comunicacaoCriarMensagem($conn, $p, array_merge($baseMsg, [
                    'texto_voz' => mb_substr($textoVozInterno, 0, 1000),
                    'exibicao_neutra' => false,
                    'destino_tipo' => 'mapos', 'destino_id' => null,
                    'destino_nome' => 'Telas da base (MapOS)',
                    'som' => $categoria === 'emergencia' ? 'alerta' : $baseMsg['som'],
                    'expira_segundos' => max(60,
                        (int)($config['pdv_alerta_mapos_expira_minutos'] ?? 15) * 60),
                ]));
            }
            if ($destinoAlerta['dispositivo']) {
                $alertas['dispositivo'] = comunicacaoCriarMensagem($conn, $p, array_merge($baseMsg, [
                    'tipo' => $categoria === 'emergencia' ? 'emergencia_caixa' : $tipoMsg,
                    'texto_voz' => mb_substr($textoVozInterno, 0, 1000),
                    'exibicao_neutra' => false,
                    'destino_tipo' => 'grupo_pdv', 'destino_id' => null,
                    'destino_nome' => 'Caixas PDV e Retaguarda',
                    'som' => $categoria === 'emergencia' ? 'alerta' : $baseMsg['som'],
                    'volume' => $categoria === 'emergencia' ? 100 : $baseMsg['volume'],
                    'expira_segundos' => $categoria === 'emergencia'
                        ? max(900, (int)$baseMsg['expira_segundos'])
                        : (int)$baseMsg['expira_segundos'],
                ]));
            }
            if (!$alertas) {
                // Nenhum destino: registra no histórico, sem exibir.
                $alertas['nenhum'] = comunicacaoCriarMensagem($conn, $p, array_merge($baseMsg, [
                    'texto_voz' => mb_substr($textoVozInterno, 0, 1000),
                    'exibicao_neutra' => false,
                    'destino_tipo' => 'nenhum', 'destino_id' => null,
                    'destino_nome' => 'Sem exibição (configuração)',
                    'expira_segundos' => 60,
                ]));
            }
            $mensagem = $alertas['tv'] ?? $alertas['mapos']
                ?? $alertas['dispositivo'] ?? $alertas['nenhum'];
            $payload = ['mensagem' => $mensagem, 'alertas' => $alertas,
                'acao' => $acaoAlerta, 'destino_alerta' => $destinoAlerta,
                'situacao' => $solicitacao ? 'supervisor' : 'cliente'];
            if (isset($alertas['dispositivo']) && $categoria === 'emergencia') {
                $payload['emergencia_notificacao'] = $alertas['dispositivo'];
            }
            // Diagnóstico imediato p/ o operador: quem pode exibir
            // agora na TV. Sem dispositivo online, avisa na hora.
            if ($destinoAlerta['tv']) {
                $alvoChamada = comunicacaoAlvoResumo($conn, $p,
                    $destinoResolvido['destino_tipo'], $destinoResolvido['destino_id']);
                $payload['entrega'] = $alvoChamada;
                if ($alvoChamada['motivo_sem_entrega']) {
                    $aviso = trim(($aviso ? $aviso . ' ' : '')
                        . $alvoChamada['motivo_sem_entrega']);
                }
            }
            if ($aviso) $payload['aviso'] = $aviso;
            return [201, $payload];
        }
        case 'comunicacao/mensagem': {
            if (empty($body['usuario_admin']) && !$retaguardaVerificada) {
                return [403, ['code' => 'FORBIDDEN',
                    'message' => 'Enviar mensagem do administrador exige administrador da base ou da Retaguarda do PDV (pmPdvAdmin).']];
            }
            $texto = mb_substr(trim((string)($body['texto'] ?? '')), 0, 1000);
            if ($texto === '') return $err('Informe o texto da mensagem.');
            $titulo = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 180) ?: null;
            $destinoTipo = (string)($body['destino_tipo'] ?? 'todos');
            if (!in_array($destinoTipo,
                    ['todos', 'todos_tv', 'grupo_tv', 'grupo_pdv', 'grupo',
                     'dispositivo', 'caixa', 'terminal'], true)) {
                return $err('destino_tipo inválido (todos|todos_tv|grupo_tv|grupo_pdv|grupo|dispositivo|caixa|terminal).');
            }
            $destinoId = isset($body['destino_id']) && (int)$body['destino_id'] > 0
                ? (int)$body['destino_id'] : null;
            $destinoNome = ['todos' => 'TVs e caixas PDV',
                'todos_tv' => 'Todas as TVs'][$destinoTipo] ?? null;
            if (in_array($destinoTipo, ['grupo', 'grupo_tv', 'grupo_pdv'], true)) {
                if ($destinoTipo !== 'grupo_pdv' && !$destinoId) {
                    return $err('Destino grupo exige destino_id.');
                }
                if ($destinoId) {
                    $grupo = pdvDbOne($conn, "SELECT * FROM `{$p}tv_grupos` WHERE id = ?", [$destinoId]);
                    if (!$grupo) return $err('Grupo de destino não encontrado.', 404);
                    $grupoTipo = in_array(($grupo['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
                        ? (string)$grupo['tipo'] : 'tv';
                    if ($destinoTipo === 'grupo_tv' && $grupoTipo !== 'tv') {
                        return $err('O grupo selecionado não é um grupo de TVs.');
                    }
                    if ($destinoTipo === 'grupo_pdv' && $grupoTipo !== 'pdv') {
                        return $err('O grupo selecionado não é um grupo PDV.');
                    }
                    $destinoNome = (string)$grupo['nome'];
                } else {
                    $destinoNome = 'Todos os caixas PDV';
                }
            } elseif ($destinoTipo === 'dispositivo') {
                if (!$destinoId) return $err('Destino dispositivo exige destino_id.');
                $disp = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?", [$destinoId]);
                if (!$disp) return $err('Dispositivo de destino não encontrado.', 404);
                $destinoNome = (string)$disp['nome'];
            } elseif ($destinoTipo === 'caixa' || $destinoTipo === 'terminal') {
                if (!$destinoId) return $err('Destino ' . $destinoTipo . ' exige destino_id.');
                $tabela = $destinoTipo === 'caixa' ? 'pdv_caixas' : 'pdv_terminais';
                if (!pdvTabelaExiste($conn, "{$p}{$tabela}")) {
                    return $err('PDV sem ' . ($destinoTipo === 'caixa' ? 'caixas' : 'terminais')
                        . ' cadastrados nesta base.', 404);
                }
                $row = pdvDbOne($conn, "SELECT nome FROM `{$p}{$tabela}` WHERE id = ?", [$destinoId]);
                if (!$row) return $err(ucfirst($destinoTipo) . ' de destino não encontrado.', 404);
                $destinoNome = (string)$row['nome'];
            } else {
                $destinoId = null;
            }
            $som = (string)($body['som'] ?? 'suave');
            if (!in_array($som, comunicacaoSons(), true)) {
                return $err('Som inválido (' . implode('|', comunicacaoSons()) . ').');
            }
            $configTv = tvConfig($db, $inst);
            $vozBody = is_array($body['voz'] ?? null) ? $body['voz'] : [];
            $vozMensagem = [
                'ativa' => array_key_exists('ativa', $vozBody)
                    ? $bool($vozBody['ativa'], false)
                    : !empty($configTv['mensagem_voz_ativa']),
                'velocidade' => is_numeric($vozBody['velocidade'] ?? null)
                    ? (float)$vozBody['velocidade']
                    : (float)$configTv['chamada_voz_velocidade'],
                'repetir' => $vozBody['repetir'] ?? 0,
                'nome' => isset($vozBody['nome'])
                    ? (string)$vozBody['nome'] : (string)$configTv['chamada_voz_nome'],
            ];
            $mensagem = comunicacaoCriarMensagem($conn, $p, [
                'tipo' => 'mensagem_admin',
                'titulo' => $titulo, 'texto' => $texto, 'motivo' => null,
                'origem_usuario_id' => $usuarioId ?: null,
                'origem_usuario_nome' => $usuarioNome !== '' ? $usuarioNome : null,
                'destino_tipo' => $destinoTipo, 'destino_id' => $destinoId,
                'destino_nome' => $destinoNome,
                'som' => $som,
                'volume' => isset($body['volume']) ? (int)$body['volume'] : 80,
                'repetir' => $bool($body['repetir'] ?? null, false),
                'voz' => $vozMensagem,
                'duracao_segundos' => isset($body['duracao_segundos'])
                    ? (int)$body['duracao_segundos'] : 30,
                'expira_segundos' => isset($body['expira_segundos'])
                    ? (int)$body['expira_segundos'] : 3600,
                'remetente_id' => $usuarioId ?: null,
                'remetente_nome' => $usuarioNome !== '' ? $usuarioNome : 'Administrador',
            ]);
            $alvoMensagem = comunicacaoAlvoResumo($conn, $p, $destinoTipo, $destinoId);
            $payloadMensagem = ['mensagem' => $mensagem, 'entrega' => $alvoMensagem];
            if ($alvoMensagem['motivo_sem_entrega']) {
                $payloadMensagem['aviso'] = $alvoMensagem['motivo_sem_entrega'];
            }
            return [201, $payloadMensagem];
        }
        case 'comunicacao/pendentes': {
            $contexto = (string)($query['contexto'] ?? 'pdv');
            if ($contexto !== 'pdv') return $err("Contexto inválido (use contexto=pdv).");
            $caixaId = max(0, (int)($query['caixa_id'] ?? 0));
            $terminalId = max(0, (int)($query['terminal_id'] ?? 0));
            $mensagens = comunicacaoPendentesPdv($conn, $p, $caixaId, $terminalId);
            // Fila do supervisor na Retaguarda (fila_supervisor=1):
            // solicitações ativas de qualquer caixa, mesmo com destino
            // só-TV — o supervisor precisa ver sem depender da TV.
            // Ciência confirmada na Retaguarda (chave pdv:sem-caixa)
            // tira da fila sem esconder da TV.
            if (!empty($query['fila_supervisor'])) {
                $ids = array_map(fn($m) => (int)$m['id'], $mensagens);
                foreach (pdvDbAll($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
                        WHERE tipo = 'solicitacao_caixa' AND expira_em > ?
                          AND NOT EXISTS (SELECT 1 FROM `{$p}comunicacao_entregas` e
                            WHERE e.mensagem_id = `{$p}comunicacao_mensagens`.id
                              AND e.acao IN ('confirmada','recusada','fechada')
                              AND e.destino_chave = 'pdv:sem-caixa')
                        ORDER BY id ASC LIMIT 50",
                        [date('Y-m-d H:i:s')]) as $rowSol) {
                    if (in_array((int)$rowSol['id'], $ids, true)) continue;
                    $mensagens[] = comunicacaoMensagemNormalizar($rowSol);
                }
            }
            return [200, ['mensagens' => $mensagens,
                'contexto' => 'pdv', 'caixa_id' => $caixaId ?: null,
                'terminal_id' => $terminalId ?: null,
                'servidor_em' => date('c')]];
        }
        case 'comunicacao/alertas_base': {
            // Banner nas telas da base: pendentes p/ este usuário
            // (confirmar/fechar é por usuário; expira sozinho).
            if (!$usuarioId) return $err('usuario_id obrigatório.');
            return [200, ['mensagens' => comunicacaoAlertasBasePendentes(
                    $conn, $p, $usuarioId, $usuarioNome !== '' ? $usuarioNome : null),
                'servidor_em' => date('c')]];
        }
        case 'comunicacao/alertas_base/acao': {
            if (!$usuarioId) return $err('usuario_id obrigatório.');
            $mensagemId = (int)($body['mensagem_id'] ?? 0);
            $acao = (string)($body['acao'] ?? '');
            if (!$mensagemId) return $err('Informe mensagem_id.');
            if (!in_array($acao, ['confirmada', 'fechada'], true)) {
                return $err('Ação inválida (confirmada|fechada).');
            }
            $msg = pdvDbOne($conn, "SELECT * FROM `{$p}comunicacao_mensagens`
                WHERE id = ? AND destino_tipo = 'mapos'", [$mensagemId]);
            if (!$msg) return $err('Alerta não encontrado.', 404);
            $chave = 'mapos:usuario:' . $usuarioId;
            $agora = date('Y-m-d H:i:s');
            pdvDbExec($conn, "INSERT INTO `{$p}comunicacao_entregas`
                (mensagem_id, destino_chave, caixa_nome, exibida_em, acao, acao_em, usuario_id, usuario_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                  usuario_id = COALESCE(usuario_id, VALUES(usuario_id)),
                  usuario_nome = COALESCE(usuario_nome, VALUES(usuario_nome)),
                  acao_em = IF(acao IS NULL, VALUES(acao_em), acao_em),
                  acao = COALESCE(acao, VALUES(acao))",
                [$mensagemId, $chave, $usuarioNome !== '' ? $usuarioNome : null,
                 $agora, $acao, $agora, $usuarioId,
                 $usuarioNome !== '' ? $usuarioNome : null]);
            $entrega = comunicacaoEntregaNormalizar(pdvDbOne($conn,
                "SELECT * FROM `{$p}comunicacao_entregas`
                 WHERE mensagem_id = ? AND destino_chave = ?", [$mensagemId, $chave]));
            return [200, ['mensagem_id' => $mensagemId, 'entrega' => $entrega,
                'acao' => $entrega['acao'] ?? $acao]];
        }
        case 'comunicacao/diagnostico': {
            return [200, comunicacaoDiagnostico($db, $inst, $conn, $p)];
        }
        case 'comunicacao/acao': {
            $mensagemId = (int)($body['mensagem_id'] ?? 0);
            $acao = (string)($body['acao'] ?? '');
            if (!$mensagemId) return $err('Informe mensagem_id.');
            if (!in_array($acao, ['confirmada', 'recusada', 'fechada', 'exibida'], true)) {
                return $err('Ação inválida (confirmada|recusada|fechada).');
            }
            $contexto = (string)($body['contexto'] ?? ($slug === 'mapos-pdv' ? 'pdv' : 'tv'));
            if (!in_array($contexto, ['pdv', 'tv'], true)) {
                return $err('Contexto inválido (pdv|tv).');
            }
            if (($slug === 'mapos-pdv' && $contexto !== 'pdv')
                    || ($slug === 'mapos-tv-corporativa' && $contexto !== 'tv')) {
                return [403, ['code' => 'FORBIDDEN',
                    'message' => 'A chave deste módulo só registra ação no contexto '
                        . ($slug === 'mapos-pdv' ? 'pdv' : 'tv') . '.']];
            }
            $msg = pdvDbOne($conn, "SELECT * FROM `{$p}comunicacao_mensagens` WHERE id = ?",
                [$mensagemId]);
            if (!$msg) return $err('Mensagem não encontrada.', 404);
            // Chamada de cliente: só a confirmação visual da tela
            // (exibida). Solicitação: exibida na TV ou ciência do
            // supervisor na Retaguarda (contexto pdv, confirmada) —
            // sem esconder da TV (chave de entrega diferente).
            if (($msg['tipo'] ?? '') === 'chamada_caixa' && $acao !== 'exibida') {
                return $err('Chamada de cliente não exige confirmação: ela expira sozinha e a tela volta à programação.');
            }
            if (($msg['tipo'] ?? '') === 'solicitacao_caixa'
                    && $acao !== 'exibida'
                    && !($contexto === 'pdv' && $acao === 'confirmada')) {
                return $err('Solicitação do caixa: a TV confirma a exibição e a Retaguarda confirma a ciência.');
            }
            if ($contexto === 'tv') {
                $dispId = (int)($body['dispositivo_id'] ?? 0);
                if (!$dispId) {
                    // Tela logada genérica (sem dispositivo): só vale
                    // p/ destino todos/todos_tv, chave tv:tela-logada.
                    if (!in_array((string)$msg['destino_tipo'], ['todos', 'todos_tv'], true)) {
                        return $err('Contexto tv exige dispositivo_id para este destino.');
                    }
                    $chave = 'tv:tela-logada';
                    $dest = ['dispositivo_nome' => 'Tela de TV logada (sem dispositivo)'];
                    goto comunicacao_acao_gravar;
                }
                $disp = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?", [$dispId]);
                if (!$disp) return $err('Dispositivo não encontrado.', 404);
                if (!comunicacaoAplicaDispositivo($msg, $disp)) {
                    return $err('Mensagem não é destinada a este dispositivo.');
                }
                $chave = 'tv:dispositivo:' . $dispId;
                $dest = ['dispositivo_id' => $dispId,
                    'dispositivo_nome' => (string)$disp['nome']];
            } else {
                $caixaId = max(0, (int)($body['caixa_id'] ?? 0));
                $terminalId = max(0, (int)($body['terminal_id'] ?? 0));
                $cienciaSupervisor = ($msg['tipo'] ?? '') === 'solicitacao_caixa'
                    && $acao === 'confirmada';
                if (!$cienciaSupervisor
                        && !comunicacaoAplicaPdv($msg, $caixaId, $terminalId)) {
                    return $err('Mensagem não é destinada a este caixa/terminal.');
                }
                $info = comunicacaoCaixaTerminalInfo($conn, $p, $caixaId, $terminalId);
                if ($info['caixa_id']) $caixaId = (int)$info['caixa_id'];
                $chave = comunicacaoDestinoChavePdv($caixaId, $terminalId);
                $dest = ['caixa_id' => $caixaId ?: null,
                    'caixa_nome' => $info['caixa_nome'],
                    'terminal_id' => $terminalId ?: null,
                    'terminal_nome' => $info['terminal_nome']];
            }
            comunicacao_acao_gravar:
            // Idempotente: a primeira ação final vence; repetir não
            // duplica nem muda hora/usuário. A ordem das atribuições
            // importa (MySQL avalia da esquerda p/ a direita): acao
            // é a última a ser tocada.
            $agora = date('Y-m-d H:i:s');
            pdvDbExec($conn, "INSERT INTO `{$p}comunicacao_entregas`
                (mensagem_id, destino_chave, dispositivo_id, dispositivo_nome,
                 caixa_id, caixa_nome, terminal_id, terminal_nome,
                 exibida_em, acao, acao_em, usuario_id, usuario_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                  exibida_em = COALESCE(exibida_em, VALUES(exibida_em)),
                  dispositivo_nome = COALESCE(dispositivo_nome, VALUES(dispositivo_nome)),
                  caixa_nome = COALESCE(caixa_nome, VALUES(caixa_nome)),
                  terminal_nome = COALESCE(terminal_nome, VALUES(terminal_nome)),
                  usuario_id = IF(acao IS NULL OR acao = 'exibida', VALUES(usuario_id), usuario_id),
                  usuario_nome = IF(acao IS NULL OR acao = 'exibida', VALUES(usuario_nome), usuario_nome),
                  acao_em = IF(acao IS NULL OR acao = 'exibida', VALUES(acao_em), acao_em),
                  acao = IF(acao IS NULL OR acao = 'exibida', VALUES(acao), acao)",
                [$mensagemId, $chave,
                 $dest['dispositivo_id'] ?? null, $dest['dispositivo_nome'] ?? null,
                 $dest['caixa_id'] ?? null, $dest['caixa_nome'] ?? null,
                 $dest['terminal_id'] ?? null, $dest['terminal_nome'] ?? null,
                 $agora, $acao, $agora, $usuarioId ?: null,
                 $usuarioNome !== '' ? $usuarioNome : null]);
            $entrega = comunicacaoEntregaNormalizar(pdvDbOne($conn,
                "SELECT * FROM `{$p}comunicacao_entregas`
                 WHERE mensagem_id = ? AND destino_chave = ?", [$mensagemId, $chave]));
            return [200, ['ok' => true, 'entrega' => $entrega,
                'mensagem' => comunicacaoMensagemNormalizar($msg)]];
        }
        case 'comunicacao/destinos_chamada_cliente': {
            // Opções do campo de escolha da central (PDV/TV): só
            // dispositivos/grupos ATIVOS do tipo TV, nomeados — nada
            // de digitar id. Valor combinado todos_tv|grupo:<id>|
            // dispositivo:<id>, o mesmo gravado na configuração.
            $opcoes = [['valor' => 'todos_tv', 'rotulo' => 'Todas as TVs']];
            foreach (pdvDbAll($conn, "SELECT g.id, g.nome,
                    (SELECT COUNT(*) FROM `{$p}tv_dispositivos` d
                      WHERE d.grupo_id = g.id AND d.ativo = 1 AND d.tipo = 'tv') AS tvs
                FROM `{$p}tv_grupos` g
                WHERE g.ativo = 1 AND g.tipo = 'tv'
                ORDER BY g.nome, g.id") as $g) {
                $opcoes[] = ['valor' => 'grupo:' . (int)$g['id'],
                    'rotulo' => 'Grupo: ' . (string)$g['nome']
                        . ' (' . (int)$g['tvs'] . ' TV(s))'];
            }
            foreach (pdvDbAll($conn, "SELECT d.*, g.nome AS grupo_nome
                FROM `{$p}tv_dispositivos` d
                LEFT JOIN `{$p}tv_grupos` g ON g.id = d.grupo_id
                WHERE d.ativo = 1 AND d.tipo = 'tv'
                ORDER BY d.nome, d.id") as $d) {
                $detalhe = trim((string)($d['local'] ?? ''));
                if ($detalhe === '') $detalhe = trim((string)($d['grupo_nome'] ?? ''));
                $opcoes[] = ['valor' => 'dispositivo:' . (int)$d['id'],
                    'rotulo' => 'Dispositivo: ' . (string)$d['nome']
                        . ($detalhe !== '' ? ' — ' . $detalhe : '')
                        . (tvDispositivoNormalizar($d)['online'] ? ' (online)' : ' (offline)')];
            }
            $atual = tvConfig($db, $inst)['chamada_cliente_destino'] ?? 'todos_tv';
            return [200, ['opcoes' => $opcoes, 'atual' => $atual]];
        }
        case 'comunicacao/destinos': {
            $grupos = array_map(fn($r) => [
                'id' => (int)$r['id'], 'nome' => (string)$r['nome'],
                'tipo' => in_array(($r['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
                    ? (string)$r['tipo'] : 'tv',
                'ativo' => !empty($r['ativo']),
                'dispositivos' => (int)$r['dispositivos'],
            ], pdvDbAll($conn, "SELECT g.*, (SELECT COUNT(*) FROM `{$p}tv_dispositivos` d
                    WHERE d.grupo_id = g.id) AS dispositivos
                FROM `{$p}tv_grupos` g ORDER BY g.tipo, g.ativo DESC, g.nome, g.id"));
            $dispositivos = array_map(fn($r) => [
                'id' => (int)$r['id'], 'nome' => (string)$r['nome'],
                'local' => $r['local'] ?? null,
                'tipo' => in_array(($r['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
                    ? (string)$r['tipo'] : 'tv',
                'grupo_id' => isset($r['grupo_id']) && $r['grupo_id'] !== null
                    ? (int)$r['grupo_id'] : null,
                'grupo_nome' => $r['grupo_nome'] ?? null,
                'ativo' => !empty($r['ativo']),
                'online' => tvDispositivoNormalizar($r)['online'],
            ], pdvDbAll($conn, "SELECT d.*, g.nome AS grupo_nome
                FROM `{$p}tv_dispositivos` d
                LEFT JOIN `{$p}tv_grupos` g ON g.id = d.grupo_id
                ORDER BY d.tipo, d.ativo DESC, d.nome, d.id"));
            $caixas = [];
            $terminais = [];
            if (pdvTabelaExiste($conn, "{$p}pdv_caixas")) {
                $caixas = array_map(fn($r) => [
                    'id' => (int)$r['id'], 'nome' => (string)$r['nome'],
                    'numero' => $r['numero'] ?? null, 'ativo' => !empty($r['ativo']),
                ], pdvDbAll($conn, "SELECT id, nome, numero, ativo
                    FROM `{$p}pdv_caixas` ORDER BY ativo DESC, nome, id"));
            }
            if (pdvTabelaExiste($conn, "{$p}pdv_terminais")) {
                $terminais = array_map(fn($r) => [
                    'id' => (int)$r['id'], 'nome' => (string)$r['nome'],
                    'caixa_id' => (int)$r['caixa_id'], 'ativo' => !empty($r['ativo']),
                ], pdvDbAll($conn, "SELECT id, nome, caixa_id, ativo
                    FROM `{$p}pdv_terminais` ORDER BY ativo DESC, nome, id"));
            }
            return [200, ['grupos' => $grupos, 'dispositivos' => $dispositivos,
                'caixas' => $caixas, 'terminais' => $terminais,
                'sons' => comunicacaoSons(),
                'chamadas' => comunicacaoDestinosConfigurados($conn, $p, tvConfig($db, $inst)),
                'diagnostico' => comunicacaoDiagnostico($db, $inst, $conn, $p),
                'notificacoes_sistema' => (function () use ($conn, $p, $db, $inst) {
                    $cfgNotif = tvConfig($db, $inst);
                    $estado = comunicacaoNotificacoesSistema($conn, $p, $inst, $cfgNotif);
                    return ['ativas' => !empty($cfgNotif['notificacoes_sistema_ativas']),
                        'fonte_disponivel' => $estado['fonte_disponivel'],
                        'atuais' => $estado['notificacoes']];
                })()]];
        }
        case 'comunicacao/historico': {
            $limite = isset($query['limite']) ? (int)$query['limite'] : 50;
            return [200, ['mensagens' => comunicacaoHistorico($conn, $p, $limite),
                'servidor_em' => date('Y-m-d H:i:s')]];
        }
        }
        return $err('Rota de comunicação não encontrada.', 404);
    } catch (Throwable $e) {
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel: ' . $e->getMessage()]];
    } finally {
        $conn->close();
    }
}
