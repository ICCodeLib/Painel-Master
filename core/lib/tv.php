<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: tv
 * TV Corporativa (playlists, layouts, dispositivos, associação, clima, API pública e autenticada).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */



/* =====================================================================
 * TV Corporativa via Painel (backend das rotas tv/*)
 * ---------------------------------------------------------------------
 * Módulo mapos-tv-corporativa v1.4.0 (independente, menu Extras
 * "TV Corporativa", controller Tv_corporativa) + consumo pelo PDV
 * (protetor de tela/fundo quando tv_corporativa_ativa). Playlists de
 * imagem/vídeo/texto/relógio/promoção por destino (todos|caixa|
 * terminal) com agenda opcional (dias da semana + horário), fundo da
 * playlist e registro de exibições para relatórios. Dados próprios
 * em app_tv_playlists / app_tv_itens / app_tv_exibicoes (prefixo
 * configurável), lidos/gravados SÓ pelo Painel no banco da base.
 * Mídia enviada pelo admin é gravada pelo Painel em
 * <raiz da base>/uploads/pm-tv/ (nome aleatório seguro) e servida
 * pela própria base (URL relativa). Contrato:
 * docs/TV-CORPORATIVA-BACKEND.md.
 *
 * Acesso: rotas de administração (estado, playlist/*, item/*,
 * campanha/*, grupo/*, dispositivo/*, relatorios, midia/upload,
 * config) só com a chave do módulo mapos-tv-corporativa e exigem
 * usuario_admin quando declarado (padrão dos outros backends; a
 * rota na base já exige pmTvAdmin). tv/terminal e tv/exibicao
 * também aceitam a chave do PDV (mapos-pdv), que é o consumidor do
 * contrato no protetor de tela. Rotas públicas só-TV
 * (tv/vincular|exibir|heartbeat|exibir/registrar) NÃO usam chave de
 * módulo: PIN/código/QR + token de sessão do dispositivo, validados
 * em moduleApiTvPublica() (despacho em api/modulos.php, padrão
 * health). Campanha vigente+agendada vinculada ao dispositivo
 * vence a playlist; sem campanha, comportamento v1.0.0 intacto.
 * ===================================================================== */

function tvConfigPadrao(): array {
    return [
        'nome_empresa' => '',
        'duracao_padrao_segundos' => 10,
        'mostrar_relogio' => true,
        'mostrar_rodape' => true,
        // v1.6.4 (TV): imagem padrão exibida quando não há mídia
        // (sem itens, widget sem imagem ou mídia que falhou).
        'imagem_padrao_url' => '',
        'relatorios_ativos' => true,
        // v1.4.0: clima dos layouts (barra inferior/bloco clima) via
        // servidor do Painel (CSP da base bloqueia fetch externo).
        'clima_cidade' => '',
        'clima_lat' => '',
        'clima_lon' => '',
        // Comunicação PDV->TV: destino/som da chamada do caixa
        // (comunicacao/chamar; ver moduleApiComunicacao).
        'chamada_destino_tipo' => 'todos_tv',
        'chamada_destino_id' => 0,
        // Escolha única da central (PDV -> Comunicação e TV ->
        // TV de chamada de cliente): todos_tv|grupo:<id>|dispositivo:<id>.
        'chamada_cliente_destino' => 'todos_tv',
        'chamada_som' => 'sino',
        'chamada_volume' => 80,
        'chamada_repetir' => true,
        'chamada_duracao_segundos' => 30,
        'chamada_expira_segundos' => 300,
        // Voz sintetizada na tela de exibição (speechSynthesis no
        // aparelho; o Painel só entrega as preferências no payload
        // comunicacao[].voz). Padrão LIGADA (Edgar nunca ouviu a
        // chamada: som+voz nascem ligados; desligar é na central).
        'chamada_voz_ativa' => true,
        'chamada_voz_velocidade' => 1.0,
        'chamada_voz_repetir' => 0,
        'chamada_voz_nome' => '',
        'mensagem_voz_ativa' => true,
        // Solicitações do caixa (ajuda/troco/sangria/gerente/outro):
        // destino PRÓPRIO por dispositivo/grupo (tela dos caixas/
        // supervisão), som/duração/expiração próprios. 'padrao'
        // segue o destino da chamada.
        'solicitacao_destino_tipo' => 'padrao',
        'solicitacao_destino_id' => 0,
        'solicitacao_som' => 'campainha',
        'solicitacao_volume' => 80,
        'solicitacao_duracao_segundos' => 60,
        'solicitacao_expira_segundos' => 900,
        // Voz/repetição PRÓPRIAS da chamada de supervisor: nasce
        // LIGADA; se alcançar a TV do cliente o texto falado é o
        // neutro (exibicao_neutra), sem motivo interno.
        'solicitacao_repetir' => true,
        'solicitacao_voz_ativa' => true,
        'solicitacao_voz_velocidade' => 1.0,
        'solicitacao_voz_repetir' => 0,
        'solicitacao_voz_nome' => '',
        // Notificações do sistema da base na TV (avisos derivados:
        // manutenção/estoque/OS/lançamentos — a base não tem caixa
        // de notificações). Nasce DESLIGADA: destino deve ser tela
        // de supervisão; na TV do cliente o texto sai genérico.
        'notificacoes_sistema_ativas' => false,
        'notificacoes_sistema_destino_tipo' => 'todos_tv',
        'notificacoes_sistema_destino_id' => 0,
        'notificacoes_sistema_tipo_manutencao' => true,
        'notificacoes_sistema_tipo_estoque' => true,
        'notificacoes_sistema_tipo_os' => true,
        'notificacoes_sistema_tipo_lancamentos' => true,
        'notificacoes_sistema_som' => 'suave',
        'notificacoes_sistema_volume' => 60,
        'notificacoes_sistema_duracao_segundos' => 30,
        // Integração com o PDV (1.8.6m): onde cada ação do caixa
        // mostra o alerta (TV|MapOS|dispositivo, combinável).
        'pdv_alerta_chamar_cliente' => 'tv',
        'pdv_alerta_troco' => 'tv',
        'pdv_alerta_sangria' => 'tv',
        'pdv_alerta_ajuda' => 'tv',
        'pdv_alerta_gerente' => 'tv',
        'pdv_alerta_cliente_situacao' => 'tv',
        'pdv_alerta_emergencia' => 'tv_dispositivo',
        'pdv_alerta_outro' => 'tv',
        // Mensagem padrão da emergência (mostra qual PDV chamou).
        'emergencia_mensagem_padrao' => 'Comparecer imediatamente.',
        // Banner nas telas da base: expiração (minutos).
        'pdv_alerta_mapos_expira_minutos' => 15,
    ];
}

/**
 * Integração TV ↔ PDV (1.8.6m): cada ação do caixa mostra o alerta
 * onde a configuração mandar — TV, telas da base (MapOS) e/ou
 * dispositivo (caixas/Retaguarda). Valores: tv|mapos|dispositivo|
 * tv_mapos|tv_dispositivo|mapos_dispositivo|todos|nenhum.
 * Padrões preservam o comportamento anterior (TV; emergência
 * também nos caixas/Retaguarda).
 */
function tvPdvAlertaAcoes(): array {
    return [
        'chamar_cliente' => 'Chamar cliente (próximo)',
        'troco' => 'Supervisor: troco',
        'sangria' => 'Supervisor: sangria',
        'ajuda' => 'Supervisor: ajuda',
        'gerente' => 'Supervisor: gerente',
        'cliente_situacao' => 'Supervisor: situação com cliente',
        'emergencia' => 'Emergência',
        'outro' => 'Supervisor: outro motivo',
    ];
}
function tvPdvAlertaDestinosValidos(): array {
    return ['tv', 'mapos', 'dispositivo', 'tv_mapos', 'tv_dispositivo',
        'mapos_dispositivo', 'todos', 'nenhum'];
}
/** Destino configurado da ação -> ['tv'=>bool,'mapos'=>bool,'dispositivo'=>bool]. */
function tvPdvAlertaDestino(array $config, string $acao): array {
    $valor = (string)($config['pdv_alerta_' . $acao] ?? '');
    if (!in_array($valor, tvPdvAlertaDestinosValidos(), true)) {
        $valor = $acao === 'emergencia' ? 'tv_dispositivo' : 'tv';
    }
    return ['valor' => $valor,
        'tv' => in_array($valor, ['tv', 'tv_mapos', 'tv_dispositivo', 'todos'], true),
        'mapos' => in_array($valor, ['mapos', 'tv_mapos', 'mapos_dispositivo', 'todos'], true),
        'dispositivo' => in_array($valor, ['dispositivo', 'tv_dispositivo', 'mapos_dispositivo', 'todos'], true)];
}

/** Valor combinado do destino da chamada de cliente -> [tipo,id] ou null. */
function chamadaClienteDestinoParse($valor): ?array {
    $valor = trim((string)$valor);
    if ($valor === 'todos_tv') return ['todos_tv', 0];
    if (preg_match('/^(grupo|dispositivo):([1-9][0-9]*)$/', $valor, $m)) {
        return [$m[1], (int)$m[2]];
    }
    return null;
}

/** Config efetiva: padrão + central (Extras → Configurações do Painel). */
function tvConfig(LocalDbAdapter $db, array $inst): array {
    $config = tvConfigPadrao();
    try {
        $row = moduleConfigModuleRow($db, 'mapos-tv-corporativa');
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($config as $k => $v) {
                if (array_key_exists($k, $values)) $config[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) {
        // Config ilegível não derruba a TV: vale o padrão.
    }
    $config['nome_empresa'] = mb_substr(trim((string)$config['nome_empresa']), 0, 120);
    $config['duracao_padrao_segundos'] = max(3, min(3600, (int)$config['duracao_padrao_segundos']));
    $config['mostrar_relogio'] = !empty($config['mostrar_relogio']);
    $config['mostrar_rodape'] = !empty($config['mostrar_rodape']);
    // Catálogo ainda sem a chave no configSchema (módulo não
    // reimportado): lê o valor gravado direto, p/ a imagem padrão
    // definida na biblioteca valer mesmo antes da atualização.
    if (trim((string)($config['imagem_padrao_url'] ?? '')) === '') {
        try {
            $gravados = moduleConfigStoredValues($db,
                (int)($inst['id'] ?? $inst['installation_id'] ?? 0),
                'mapos-tv-corporativa');
            if (!empty($gravados['imagem_padrao_url'])) {
                $config['imagem_padrao_url'] = $gravados['imagem_padrao_url'];
            }
        } catch (Throwable $e) { /* sem imagem padrão */ }
    }
    $config['imagem_padrao_url'] = tvUrlValida($config['imagem_padrao_url'] ?? '') ?? '';
    $config['relatorios_ativos'] = !isset($config['relatorios_ativos']) || !empty($config['relatorios_ativos']);
    $config['clima_cidade'] = mb_substr(trim((string)($config['clima_cidade'] ?? '')), 0, 120);
    // Nome na tela e cidade do clima vazios vêm da empresa da base
    // (emitente); preenchido manual fica.
    if ($config['nome_empresa'] === '' || $config['clima_cidade'] === '') {
        $empresa = pmEmpresaBase($db, (int)($inst['id'] ?? $inst['installation_id'] ?? 0));
        if ($config['nome_empresa'] === '') {
            $config['nome_empresa'] = mb_substr((string)$empresa['nome'], 0, 120);
        }
        if ($config['clima_cidade'] === '' && (string)$empresa['cidade'] !== '') {
            $config['clima_cidade'] = mb_substr(trim((string)$empresa['cidade']
                . ((string)$empresa['uf'] !== '' ? '/' . $empresa['uf'] : '')), 0, 120);
        }
    }
    $lat = trim((string)($config['clima_lat'] ?? ''));
    $lon = trim((string)($config['clima_lon'] ?? ''));
    $config['clima_lat'] = ($lat !== '' && is_numeric($lat) && (float)$lat >= -90 && (float)$lat <= 90)
        ? (float)$lat : null;
    $config['clima_lon'] = ($lon !== '' && is_numeric($lon) && (float)$lon >= -180 && (float)$lon <= 180)
        ? (float)$lon : null;
    if ($config['clima_lat'] === null || $config['clima_lon'] === null) {
        $config['clima_lat'] = null; $config['clima_lon'] = null;
    }
    $config['chamada_destino_tipo'] = in_array(($config['chamada_destino_tipo'] ?? ''),
        ['todos_tv', 'grupo', 'dispositivo'], true)
        ? (string)$config['chamada_destino_tipo'] : 'todos_tv';
    $config['chamada_destino_id'] = max(0, (int)($config['chamada_destino_id'] ?? 0));
    if ($config['chamada_destino_tipo'] === 'todos_tv') $config['chamada_destino_id'] = 0;
    // Destino da chamada de cliente: a escolha única da central vale
    // nos dois lugares (PDV -> Comunicação, onde o Edgar procura, e
    // TV -> TV de chamada de cliente), sincronizada ao salvar. Sem
    // escolha salva, preserva o legado tipo+id da TV (campos antigos
    // saíram do manifesto, mas o valor gravado continua valendo).
    try {
        $instIdCfg = (int)($inst['id'] ?? $inst['installation_id'] ?? 0);
        $tvSalvo = moduleConfigStoredValues($db, $instIdCfg, 'mapos-tv-corporativa');
        $pdvSalvo = moduleConfigStoredValues($db, $instIdCfg, 'mapos-pdv');
        $legadoTipo = (string)($tvSalvo['chamada_destino_tipo'] ?? '');
        if (in_array($legadoTipo, ['todos_tv', 'grupo', 'dispositivo'], true)) {
            $config['chamada_destino_tipo'] = $legadoTipo;
            $config['chamada_destino_id'] = $legadoTipo === 'todos_tv' ? 0
                : max(0, (int)($tvSalvo['chamada_destino_id'] ?? 0));
        }
        $combinado = chamadaClienteDestinoParse($tvSalvo['chamada_cliente_destino'] ?? '')
            ?? chamadaClienteDestinoParse($config['chamada_cliente_destino'] ?? '');
        // PDV é a última palavra quando há valor salvo lá (a central
        // sincroniza os dois ao salvar; isto cobre bases antigas).
        $combinado = chamadaClienteDestinoParse($pdvSalvo['chamada_cliente_destino'] ?? '')
            ?? $combinado;
        if ($combinado) {
            [$config['chamada_destino_tipo'], $config['chamada_destino_id']] = $combinado;
        }
    } catch (Throwable $e) {
        // Sem leitura da central, vale o destino já resolvido acima.
    }
    $config['chamada_cliente_destino'] = $config['chamada_destino_tipo'] === 'todos_tv'
        ? 'todos_tv'
        : $config['chamada_destino_tipo'] . ':' . (int)$config['chamada_destino_id'];
    $config['chamada_som'] = in_array(($config['chamada_som'] ?? ''),
        ['sino', 'campainha', 'alerta', 'suave', 'nenhum'], true)
        ? (string)$config['chamada_som'] : 'sino';
    $config['chamada_volume'] = max(0, min(100, (int)($config['chamada_volume'] ?? 80)));
    $repetir = $config['chamada_repetir'] ?? true;
    $config['chamada_repetir'] = is_bool($repetir) ? $repetir
        : !in_array(strtolower((string)$repetir), ['0', 'false', 'nao', 'não', ''], true);
    $config['chamada_duracao_segundos'] = max(3, min(3600,
        (int)($config['chamada_duracao_segundos'] ?? 30)));
    $config['chamada_expira_segundos'] = max(30, min(86400,
        (int)($config['chamada_expira_segundos'] ?? 300)));
    $boolCfg = fn($v) => is_bool($v) ? $v
        : !in_array(strtolower((string)$v), ['0', 'false', 'nao', 'não', ''], true);
    $config['chamada_voz_ativa'] = $boolCfg($config['chamada_voz_ativa'] ?? true);
    $config['mensagem_voz_ativa'] = $boolCfg($config['mensagem_voz_ativa'] ?? true);
    $velocidade = $config['chamada_voz_velocidade'] ?? 1.0;
    $config['chamada_voz_velocidade'] = round(max(0.5, min(2.0,
        is_numeric($velocidade) ? (float)$velocidade : 1.0)), 2);
    $vozRepetir = $config['chamada_voz_repetir'] ?? 0;
    $config['chamada_voz_repetir'] = is_bool($vozRepetir) ? ($vozRepetir ? 1 : 0)
        : max(0, min(5, (int)$vozRepetir));
    $config['chamada_voz_nome'] = mb_substr(trim((string)($config['chamada_voz_nome'] ?? '')), 0, 80);
    $config['solicitacao_destino_tipo'] = in_array(($config['solicitacao_destino_tipo'] ?? ''),
        ['padrao', 'todos_tv', 'todos', 'grupo', 'dispositivo'], true)
        ? (string)$config['solicitacao_destino_tipo'] : 'padrao';
    $config['solicitacao_destino_id'] = max(0, (int)($config['solicitacao_destino_id'] ?? 0));
    if (in_array($config['solicitacao_destino_tipo'], ['padrao', 'todos_tv', 'todos'], true)) {
        $config['solicitacao_destino_id'] = 0;
    }
    $config['solicitacao_som'] = in_array(($config['solicitacao_som'] ?? ''),
        ['sino', 'campainha', 'alerta', 'suave', 'nenhum'], true)
        ? (string)$config['solicitacao_som'] : 'campainha';
    $config['solicitacao_volume'] = max(0, min(100, (int)($config['solicitacao_volume'] ?? 80)));
    $config['solicitacao_duracao_segundos'] = max(3, min(3600,
        (int)($config['solicitacao_duracao_segundos'] ?? 60)));
    $config['solicitacao_expira_segundos'] = max(30, min(86400,
        (int)($config['solicitacao_expira_segundos'] ?? 900)));
    $repSol = $config['solicitacao_repetir'] ?? true;
    $config['solicitacao_repetir'] = is_bool($repSol) ? $repSol
        : !in_array(strtolower((string)$repSol), ['0', 'false', 'nao', 'não', ''], true);
    $config['solicitacao_voz_ativa'] = $boolCfg($config['solicitacao_voz_ativa'] ?? true);
    $velSol = $config['solicitacao_voz_velocidade'] ?? 1.0;
    $config['solicitacao_voz_velocidade'] = round(max(0.5, min(2.0,
        is_numeric($velSol) ? (float)$velSol : 1.0)), 2);
    $vozRepSol = $config['solicitacao_voz_repetir'] ?? 0;
    $config['solicitacao_voz_repetir'] = is_bool($vozRepSol) ? ($vozRepSol ? 1 : 0)
        : max(0, min(5, (int)$vozRepSol));
    $config['solicitacao_voz_nome'] = mb_substr(trim((string)($config['solicitacao_voz_nome'] ?? '')), 0, 80);
    $config['notificacoes_sistema_ativas'] = $boolCfg($config['notificacoes_sistema_ativas'] ?? false);
    $config['notificacoes_sistema_destino_tipo'] = in_array(($config['notificacoes_sistema_destino_tipo'] ?? ''),
        ['todos_tv', 'todos', 'grupo', 'dispositivo'], true)
        ? (string)$config['notificacoes_sistema_destino_tipo'] : 'todos_tv';
    $config['notificacoes_sistema_destino_id'] = max(0, (int)($config['notificacoes_sistema_destino_id'] ?? 0));
    if (in_array($config['notificacoes_sistema_destino_tipo'], ['todos_tv', 'todos'], true)) {
        $config['notificacoes_sistema_destino_id'] = 0;
    }
    foreach (['manutencao', 'estoque', 'os', 'lancamentos'] as $tipoNotif) {
        $k = 'notificacoes_sistema_tipo_' . $tipoNotif;
        $config[$k] = $boolCfg($config[$k] ?? true);
    }
    $config['notificacoes_sistema_som'] = in_array(($config['notificacoes_sistema_som'] ?? ''),
        ['sino', 'campainha', 'alerta', 'suave', 'nenhum'], true)
        ? (string)$config['notificacoes_sistema_som'] : 'suave';
    $config['notificacoes_sistema_volume'] = max(0, min(100, (int)($config['notificacoes_sistema_volume'] ?? 60)));
    $config['notificacoes_sistema_duracao_segundos'] = max(5, min(3600,
        (int)($config['notificacoes_sistema_duracao_segundos'] ?? 30)));
    foreach (array_keys(tvPdvAlertaAcoes()) as $acaoAlerta) {
        $kAlerta = 'pdv_alerta_' . $acaoAlerta;
        if (!in_array(($config[$kAlerta] ?? ''), tvPdvAlertaDestinosValidos(), true)) {
            $config[$kAlerta] = $acaoAlerta === 'emergencia' ? 'tv_dispositivo' : 'tv';
        }
    }
    $config['emergencia_mensagem_padrao'] = mb_substr(
        trim((string)($config['emergencia_mensagem_padrao'] ?? '')), 0, 255)
        ?: 'Comparecer imediatamente.';
    $config['pdv_alerta_mapos_expira_minutos'] = max(1, min(1440,
        (int)($config['pdv_alerta_mapos_expira_minutos'] ?? 15)));
    return $config;
}

function ensureTvSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_playlists` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `nome` VARCHAR(180) NOT NULL,
      `ativa` TINYINT(1) NOT NULL DEFAULT 1,
      `fundo_tipo` VARCHAR(16) NOT NULL DEFAULT 'gradiente',
      `fundo_cor` VARCHAR(32) NULL, `fundo_cor2` VARCHAR(32) NULL,
      `fundo_imagem_url` VARCHAR(500) NULL,
      `destino` VARCHAR(16) NOT NULL DEFAULT 'todos',
      `caixa_id` INT NULL, `terminal_id` INT NULL,
      `dias` VARCHAR(32) NULL,
      `hora_inicio` TIME NULL, `hora_fim` TIME NULL,
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_tv_playlists_destino` (`ativa`,`destino`,`caixa_id`,`terminal_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `playlist_id` INT UNSIGNED NOT NULL,
      `tipo` VARCHAR(16) NOT NULL DEFAULT 'texto',
      `titulo` VARCHAR(180) NULL, `texto` TEXT NULL,
      `midia_url` VARCHAR(500) NULL,
      `duracao_segundos` INT NOT NULL DEFAULT 10,
      `ordem` INT NOT NULL DEFAULT 0,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_tv_itens_playlist` (`playlist_id`,`ativo`,`ordem`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_exibicoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `playlist_id` INT UNSIGNED NULL, `item_id` INT UNSIGNED NULL,
      `caixa_id` INT NULL, `terminal_id` INT NULL,
      `origem` VARCHAR(16) NOT NULL DEFAULT 'tv',
      `exibido_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_tv_exibicoes_data` (`exibido_em`),
      KEY `idx_tv_exibicoes_item` (`item_id`,`exibido_em`),
      KEY `idx_tv_exibicoes_playlist` (`playlist_id`,`exibido_em`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // --- v1.1.0: campanhas, grupos e dispositivos de exibição ---
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_grupos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `nome` VARCHAR(180) NOT NULL, `descricao` VARCHAR(500) NULL,
      `tipo` VARCHAR(8) NOT NULL DEFAULT 'tv',
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_campanhas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `nome` VARCHAR(180) NOT NULL, `descricao` VARCHAR(500) NULL,
      `ativa` TINYINT(1) NOT NULL DEFAULT 1,
      `prioridade` INT NOT NULL DEFAULT 0,
      `inicio` DATE NULL, `fim` DATE NULL,
      `dias` VARCHAR(32) NULL, `hora_inicio` TIME NULL, `hora_fim` TIME NULL,
      `fundo_tipo` VARCHAR(16) NOT NULL DEFAULT 'gradiente',
      `fundo_cor` VARCHAR(32) NULL, `fundo_cor2` VARCHAR(32) NULL,
      `fundo_imagem_url` VARCHAR(500) NULL,
      `destino_tipo` VARCHAR(16) NULL, `destino_id` INT UNSIGNED NULL,
      `destino_site` TINYINT(1) NOT NULL DEFAULT 0,
      `promo_produto_id` INT NULL, `promo_produto_nome` VARCHAR(180) NULL,
      `promo_preco_de` DECIMAL(14,2) NULL, `promo_preco_por` DECIMAL(14,2) NULL,
      `promo_desconto_pct` DECIMAL(5,2) NULL, `promo_cupom` VARCHAR(60) NULL,
      `promo_banner_url` VARCHAR(500) NULL, `promo_link` VARCHAR(500) NULL,
      `promo_cta` VARCHAR(60) NULL,
      `padrao` TINYINT(1) NOT NULL DEFAULT 0,
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_tv_campanhas_vigencia` (`ativa`,`prioridade`,`inicio`,`fim`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_campanha_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `campanha_id` INT UNSIGNED NOT NULL,
      `tipo` VARCHAR(16) NOT NULL DEFAULT 'texto',
      `titulo` VARCHAR(180) NULL, `texto` TEXT NULL,
      `midia_url` VARCHAR(500) NULL,
      `duracao_segundos` INT NOT NULL DEFAULT 10,
      `ordem` INT NOT NULL DEFAULT 0,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_tv_campanha_itens` (`campanha_id`,`ativo`,`ordem`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_dispositivos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `codigo` VARCHAR(32) NOT NULL,
      `nome` VARCHAR(180) NOT NULL, `local` VARCHAR(180) NULL,
      `tipo` VARCHAR(8) NOT NULL DEFAULT 'tv',
      `grupo_id` INT UNSIGNED NULL,
      `playlist_id` INT UNSIGNED NULL, `campanha_id` INT UNSIGNED NULL,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `pin_hash` VARCHAR(255) NULL,
      `pin_tentativas` INT NOT NULL DEFAULT 0,
      `pin_bloqueado_ate` DATETIME NULL,
      `token_hash` VARCHAR(64) NULL, `token_criado_em` DATETIME NULL,
      `vinculo_token_hash` VARCHAR(64) NULL,
      `vinculo_codigo_hash` VARCHAR(64) NULL,
      `vinculo_expira_em` DATETIME NULL,
      `fingerprint` VARCHAR(128) NULL,
      `ultimo_ip` VARCHAR(45) NULL, `user_agent` VARCHAR(255) NULL,
      `ultimo_acesso_em` DATETIME NULL, `ultimo_heartbeat_em` DATETIME NULL,
      `geo_lat` DECIMAL(10,7) NULL, `geo_lon` DECIMAL(10,7) NULL,
      `geo_status` VARCHAR(16) NULL, `geo_em` DATETIME NULL,
      `ip_cidade` VARCHAR(120) NULL, `ip_regiao` VARCHAR(120) NULL,
      `ip_pais` VARCHAR(120) NULL,
      `ip_lat` DECIMAL(10,7) NULL, `ip_lon` DECIMAL(10,7) NULL,
      `ip_geo_em` DATETIME NULL,
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_tv_dispositivos_codigo` (`codigo`),
      KEY `idx_tv_dispositivos_token` (`token_hash`),
      KEY `idx_tv_dispositivos_grupo` (`grupo_id`,`ativo`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_campanha_dispositivos` (
      `campanha_id` INT UNSIGNED NOT NULL, `dispositivo_id` INT UNSIGNED NOT NULL,
      PRIMARY KEY (`campanha_id`,`dispositivo_id`),
      KEY `idx_tv_camp_disp` (`dispositivo_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_campanha_grupos` (
      `campanha_id` INT UNSIGNED NOT NULL, `grupo_id` INT UNSIGNED NOT NULL,
      PRIMARY KEY (`campanha_id`,`grupo_id`),
      KEY `idx_tv_camp_grupo` (`grupo_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_acessos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `dispositivo_id` INT UNSIGNED NULL,
      `tipo` VARCHAR(24) NOT NULL,
      `ip` VARCHAR(45) NULL, `user_agent` VARCHAR(255) NULL,
      `geo_lat` DECIMAL(10,7) NULL, `geo_lon` DECIMAL(10,7) NULL,
      `geo_status` VARCHAR(16) NULL, `detalhe` VARCHAR(255) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_tv_acessos_disp` (`dispositivo_id`,`created_at`),
      KEY `idx_tv_acessos_ip` (`ip`,`tipo`,`created_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // --- Associação simples (refação TV): a TV abre a URL básica e
    // mostra QR (auto-associação) + código de 6 dígitos; o admin
    // consome um dos dois em Inserir (nome/grupo/tipo/código) ou
    // escaneando o QR. Código/tokens só como SHA-256, uso único,
    // expiração curta; status entrega o token de sessão à TV.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_associacoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `codigo_hash` VARCHAR(64) NOT NULL,
      `token_hash` VARCHAR(64) NOT NULL,
      `qr_token_hash` VARCHAR(64) NOT NULL,
      `status` VARCHAR(16) NOT NULL DEFAULT 'pendente',
      `dispositivo_id` INT UNSIGNED NULL,
      `via` VARCHAR(8) NULL,
      `claim_token` VARCHAR(64) NULL,
      `fingerprint` VARCHAR(128) NULL,
      `ip` VARCHAR(45) NULL, `user_agent` VARCHAR(255) NULL,
      `geo_lat` DECIMAL(10,7) NULL, `geo_lon` DECIMAL(10,7) NULL,
      `geo_status` VARCHAR(16) NULL,
      `expira_em` DATETIME NOT NULL,
      `associada_em` DATETIME NULL,
      `associada_por` INT NULL, `associada_por_nome` VARCHAR(120) NULL,
      `entregue_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_tv_assoc_codigo` (`codigo_hash`,`status`),
      KEY `idx_tv_assoc_token` (`token_hash`),
      KEY `idx_tv_assoc_qr` (`qr_token_hash`),
      KEY `idx_tv_assoc_status` (`status`,`expira_em`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // --- v1.3.0: biblioteca de mídia (upload + editor de imagem) ---
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_midia` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `nome` VARCHAR(180) NULL, `arquivo` VARCHAR(180) NOT NULL,
      `url` VARCHAR(500) NOT NULL, `tipo` VARCHAR(16) NOT NULL DEFAULT 'imagem',
      `tamanho_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
      `origem` VARCHAR(24) NOT NULL DEFAULT 'upload',
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_tv_midia_arquivo` (`arquivo`),
      KEY `idx_tv_midia_tipo` (`tipo`,`created_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // --- v1.4.0: layouts de exibição (blocos arrastáveis) + cache ---
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_layouts` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `nome` VARCHAR(180) NOT NULL, `descricao` VARCHAR(500) NULL,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `padrao` TINYINT(1) NOT NULL DEFAULT 0,
      `blocos_json` MEDIUMTEXT NULL,
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_tv_layouts_padrao` (`ativo`,`padrao`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}tv_cache` (
      `chave` VARCHAR(120) NOT NULL, `valor_json` MEDIUMTEXT NULL,
      `expira_em` DATETIME NULL,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`chave`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Colunas novas em instalações que já tinham exibições (v1.0.0).
    $adds = ["{$p}tv_campanhas" => [
        // v1.4.0: layout aplicado na campanha (grupo/dispositivo vencem).
        'layout_id' => 'INT UNSIGNED NULL',
        // v1.2.0: destino todos|grupo|dispositivo (NULL = legado,
        // nível decidido pelos vínculos antigos).
        'destino_tipo' => 'VARCHAR(16) NULL',
        'destino_id' => 'INT UNSIGNED NULL',
        // v1.6.4: campanha padrão (base de todos os dispositivos;
        // vínculo direto a ela vale como nível geral, não vence grupo).
        'padrao' => 'TINYINT(1) NOT NULL DEFAULT 0',
        // Site (1.7.2m): campanha também aparece no site público.
        'destino_site' => 'TINYINT(1) NOT NULL DEFAULT 0',
        // Promoção p/ o site público (produto/de-por/cupom/CTA);
        // campanha sem promoção deixa tudo NULL e segue como antes.
        'promo_produto_id' => 'INT NULL',
        'promo_produto_nome' => 'VARCHAR(180) NULL',
        'promo_preco_de' => 'DECIMAL(14,2) NULL',
        'promo_preco_por' => 'DECIMAL(14,2) NULL',
        'promo_desconto_pct' => 'DECIMAL(5,2) NULL',
        'promo_cupom' => 'VARCHAR(60) NULL',
        'promo_banner_url' => 'VARCHAR(500) NULL',
        'promo_link' => 'VARCHAR(500) NULL',
        'promo_cta' => 'VARCHAR(60) NULL',
    ], "{$p}tv_grupos" => [
        'layout_id' => 'INT UNSIGNED NULL',
        // Comunicação: grupo de TVs ou grupo lógico/telas PDV.
        'tipo' => "VARCHAR(8) NOT NULL DEFAULT 'tv'",
    ], "{$p}tv_dispositivos" => [
        // Identidade do aparelho: fingerprint principal + alternativo
        // (ex.: tv-... do navegador e srv-... IP+UA do servidor são o
        // MESMO aparelho; guardar os dois evita cadastrar de novo).
        'fingerprint_alt' => 'VARCHAR(128) NULL',
        'layout_id' => 'INT UNSIGNED NULL',
        // Comunicação: tela de TV ou tela vinculada ao PDV.
        'tipo' => "VARCHAR(8) NOT NULL DEFAULT 'tv'",
    ], "{$p}tv_exibicoes" => [
        'campanha_id' => 'INT UNSIGNED NULL',
        'campanha_item_id' => 'INT UNSIGNED NULL',
        'dispositivo_id' => 'INT UNSIGNED NULL',
        'ip' => 'VARCHAR(45) NULL',
    ]];
    foreach ($adds as $table => $cols) {
        $existing = [];
        if ($res = @$conn->query("SHOW COLUMNS FROM `{$table}`")) {
            while ($r = $res->fetch_assoc()) $existing[strtolower((string)$r['Field'])] = true;
            $res->free();
        }
        foreach ($cols as $col => $def) {
            if (!isset($existing[$col])) {
                @$conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
            }
        }
    }
    // Mesmo aparelho cadastrado várias vezes (mesmo identificador):
    // mescla os duplicados num só e trava com índice único. Roda
    // aqui p/ valer em qualquer rota tv/*, sem migração manual.
    try { tvDispositivosDeduplicar($conn, $p); } catch (Throwable $e) { }
    $indices = [];
    if ($res = @$conn->query("SHOW INDEX FROM `{$p}tv_dispositivos`")) {
        while ($r = $res->fetch_assoc()) $indices[(string)$r['Key_name']] = true;
        $res->free();
    }
    foreach (['uq_tv_dispositivos_fingerprint' => 'fingerprint',
              'uq_tv_dispositivos_fingerprint_alt' => 'fingerprint_alt'] as $idx => $col) {
        if (!isset($indices[$idx])) {
            @$conn->query("ALTER TABLE `{$p}tv_dispositivos` ADD UNIQUE KEY `{$idx}` (`{$col}`)");
        }
    }
}

/** Limite e extensões do upload de mídia (documentado no backend). */
function tvMidiaLimites(): array {
    return [
        'max_bytes' => 15 * 1024 * 1024,
        'extensoes_imagem' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
        'extensoes_video' => ['mp4', 'webm', 'mov'],
    ];
}

function tvTiposItem(): array {
    return ['imagem', 'video', 'texto', 'relogio', 'promocao'];
}

function tvCorValida($valor): ?string {
    $cor = trim((string)($valor ?? ''));
    if ($cor === '') return null;
    return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $cor) ? strtolower($cor) : null;
}

/** URL de mídia/fundo: http(s) externa ou relativa servida pela base. */
function tvUrlValida($valor): ?string {
    $url = trim((string)($valor ?? ''));
    if ($url === '') return null;
    if (mb_strlen($url) > 500 || preg_match('/[\s<>"\']/', $url)) return null;
    // Sem esquema (//cdn/...): assume https (http externo é bloqueado
    // pela CSP/mixed-content em base https).
    if (str_starts_with($url, '//')) $url = 'https:' . $url;
    if (preg_match('#^https?://#i', $url)) return $url;
    // Relativa à raiz da base (upload do Painel: uploads/pm-tv/...),
    // com ou sem barra inicial e com query opcional. Guardada sempre
    // sem barra: quem exibe resolve contra a base_url da base (a
    // página da TV/PDV pode estar em subpasta ou com index.php).
    $rel = ltrim($url, '/');
    if (preg_match('#^(?:uploads|assets)/[A-Za-z0-9._\-/%]+(?:\?[A-Za-z0-9._\-=&%]+)?$#', $rel)
        && !str_contains($rel, '..')) return $rel;
    return null;
}

/** Tipo da mídia pela extensão da URL (query ignorada); null se não der. */
function tvMidiaTipoPorUrl(?string $url): ?string {
    $caminho = (string)parse_url((string)$url, PHP_URL_PATH);
    $ext = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
    $limites = tvMidiaLimites();
    if (in_array($ext, $limites['extensoes_imagem'], true)) return 'imagem';
    if (in_array($ext, $limites['extensoes_video'], true)) return 'video';
    return null;
}

/**
 * Registra uma mídia na biblioteca reutilizável (app_tv_midia),
 * sem duplicar: upload já entra no upload; URL externa colada em
 * item/widget/fundo entra aqui para reaproveitar depois (v1.6.4).
 * Falha de registro nunca derruba o salvamento principal.
 */
function tvMidiaRegistrar($conn, string $p, ?string $url, string $titulo = '',
        string $origem = 'url', int $usuarioId = 0, string $usuarioNome = ''): void {
    $url = tvUrlValida($url);
    if ($url === null) return;
    try {
        $existente = pdvDbOne($conn, "SELECT id FROM `{$p}tv_midia` WHERE url = ? LIMIT 1", [$url]);
        if ($existente) return;
        $arquivo = str_starts_with($url, 'uploads/pm-tv/')
            ? basename((string)parse_url($url, PHP_URL_PATH))
            : 'url-' . substr(sha1($url), 0, 32);
        $nome = mb_substr(trim($titulo), 0, 180);
        if ($nome === '') {
            $nome = mb_substr(basename((string)parse_url($url, PHP_URL_PATH)) ?: $url, 0, 180);
        }
        pdvDbExec($conn, "INSERT INTO `{$p}tv_midia`
            (nome, arquivo, url, tipo, tamanho_bytes, origem, criado_por, criado_por_nome)
            VALUES (?, ?, ?, ?, 0, ?, ?, ?)
            ON DUPLICATE KEY UPDATE url = VALUES(url)",
            [$nome, $arquivo, $url, tvMidiaTipoPorUrl($url) ?? 'imagem',
             in_array($origem, ['upload', 'editor', 'url'], true) ? $origem : 'url',
             $usuarioId ?: null,
             $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 120) : null]);
    } catch (Throwable $e) { /* biblioteca é registro acessório */ }
}

/**
 * Imagem padrão (v1.6.4): sem itens para exibir, a tela mostra a
 * imagem padrão configurada em vez de tela vazia. Item sintético
 * (id 0, não registra exibição de item real).
 */
function tvAplicarImagemPadrao(array $payload, array $config): array {
    $padrao = tvUrlValida($config['imagem_padrao_url'] ?? '');
    $payload['imagem_padrao_url'] = $padrao;
    if ($padrao !== null && empty($payload['itens'])) {
        $payload['itens'] = [[
            'id' => 0, 'tipo' => 'imagem', 'titulo' => null, 'texto' => null,
            'midia_url' => $padrao,
            'duracao_segundos' => max(3, (int)($config['duracao_padrao_segundos'] ?? 10)),
            'ordem' => 0, 'ativo' => true, 'imagem_padrao' => true,
        ]];
        $payload['imagem_padrao_aplicada'] = true;
    }
    return $payload;
}

/** Dias da semana (0=domingo..6=sábado): array ou CSV -> CSV ou null. */
function tvDiasNormalizar($valor): ?string {
    if ($valor === null || $valor === '') return null;
    $lista = is_array($valor) ? $valor : explode(',', (string)$valor);
    $dias = [];
    foreach ($lista as $d) {
        if ($d === '' || $d === null) continue;
        $d = (int)$d;
        if ($d < 0 || $d > 6) return null;
        $dias[$d] = $d;
    }
    if (!$dias) return null;
    sort($dias);
    return implode(',', $dias);
}

/** "HH:MM" ou "HH:MM:SS" -> "HH:MM:SS"; vazio -> null; inválido -> false. */
function tvHoraNormalizar($valor) {
    $hora = trim((string)($valor ?? ''));
    if ($hora === '') return null;
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $hora, $m)) return false;
    return $m[1] . ':' . $m[2] . ':' . ($m[3] ?? '00');
}

/** Agenda da playlist vale agora? (dias/horário opcionais; fuso do Painel) */
function tvAgendaOk(array $playlist, ?DateTimeImmutable $agora = null): bool {
    $agora = $agora ?? new DateTimeImmutable('now');
    $dias = trim((string)($playlist['dias'] ?? ''));
    if ($dias !== '') {
        $lista = array_map('intval', explode(',', $dias));
        if (!in_array((int)$agora->format('w'), $lista, true)) return false;
    }
    $inicio = trim((string)($playlist['hora_inicio'] ?? ''));
    $fim = trim((string)($playlist['hora_fim'] ?? ''));
    if ($inicio === '' && $fim === '') return true;
    $t = $agora->format('H:i:s');
    if ($inicio !== '' && $fim !== '') {
        // Janela que vira a meia-noite (ex.: 22:00-06:00).
        return $inicio <= $fim ? ($t >= $inicio && $t <= $fim) : ($t >= $inicio || $t <= $fim);
    }
    return $inicio !== '' ? $t >= $inicio : $t <= $fim;
}

function tvItemNormalizar(array $row): array {
    return [
        'id' => (int)$row['id'],
        'playlist_id' => (int)$row['playlist_id'],
        'tipo' => (string)$row['tipo'],
        'titulo' => isset($row['titulo']) && $row['titulo'] !== null ? (string)$row['titulo'] : null,
        'texto' => isset($row['texto']) && $row['texto'] !== null ? (string)$row['texto'] : null,
        'midia_url' => isset($row['midia_url']) && $row['midia_url'] !== null ? (string)$row['midia_url'] : null,
        'duracao_segundos' => max(3, min(3600, (int)($row['duracao_segundos'] ?? 10))),
        'ordem' => (int)($row['ordem'] ?? 0),
        'ativo' => !empty($row['ativo']),
    ];
}

function tvFundoNormalizar(array $row): array {
    return [
        'tipo' => in_array((string)($row['fundo_tipo'] ?? ''), ['padrao', 'cor', 'gradiente', 'imagem'], true)
            ? (string)$row['fundo_tipo'] : 'gradiente',
        'cor' => isset($row['fundo_cor']) && $row['fundo_cor'] !== null ? (string)$row['fundo_cor'] : null,
        'cor2' => isset($row['fundo_cor2']) && $row['fundo_cor2'] !== null ? (string)$row['fundo_cor2'] : null,
        'imagem_url' => isset($row['fundo_imagem_url']) && $row['fundo_imagem_url'] !== null
            ? (string)$row['fundo_imagem_url'] : null,
    ];
}

function tvPlaylistNormalizar(array $row, ?array $itens = null): array {
    $out = [
        'id' => (int)$row['id'],
        'nome' => (string)$row['nome'],
        'ativa' => !empty($row['ativa']),
        'fundo' => tvFundoNormalizar($row),
        'destino' => (string)($row['destino'] ?? 'todos'),
        'caixa_id' => isset($row['caixa_id']) && $row['caixa_id'] !== null ? (int)$row['caixa_id'] : null,
        'terminal_id' => isset($row['terminal_id']) && $row['terminal_id'] !== null ? (int)$row['terminal_id'] : null,
        'dias' => isset($row['dias']) && $row['dias'] !== null && $row['dias'] !== ''
            ? array_map('intval', explode(',', (string)$row['dias'])) : null,
        'hora_inicio' => isset($row['hora_inicio']) && $row['hora_inicio'] !== null
            ? substr((string)$row['hora_inicio'], 0, 5) : null,
        'hora_fim' => isset($row['hora_fim']) && $row['hora_fim'] !== null
            ? substr((string)$row['hora_fim'], 0, 5) : null,
        'criado_por' => isset($row['criado_por']) && $row['criado_por'] !== null ? (int)$row['criado_por'] : null,
        'criado_por_nome' => isset($row['criado_por_nome']) && $row['criado_por_nome'] !== null
            ? (string)$row['criado_por_nome'] : null,
        'created_at' => $row['created_at'] ?? null,
        'updated_at' => $row['updated_at'] ?? null,
    ];
    if ($itens !== null) $out['itens'] = $itens;
    return $out;
}

/* ---------------------------------------------------------------------
 * TV v1.1.0: campanhas, dispositivos de exibição e acesso só-TV
 * (PIN/QR). Campanha vigente + agendada vinculada ao dispositivo
 * (direto, pelo grupo ou campanha_id do dispositivo) vence a
 * playlist; sem campanha, vale a playlist vinculada e depois a
 * playlist de destino existente (todos) — PDV/protetor intactos.
 * Acesso público (tv/vincular|exibir|heartbeat|exibir/registrar)
 * NÃO usa chave de módulo: autenticação própria por PIN (hash
 * password_hash, bloqueio após tentativas) ou código/token de
 * vínculo de uso único e expirável; a sessão de exibição é um
 * token aleatório guardado só como SHA-256 e revogável no admin.
 * O código público do dispositivo e o código de vínculo carregam
 * o id da instalação como prefixo ("12-K7QX2M") só para o Painel
 * saber em qual base procurar — não é segredo; o segredo é o
 * PIN/código/token. Contrato e modelo de segurança:
 * docs/TV-CORPORATIVA-BACKEND.md.
 * ------------------------------------------------------------------- */

/** Item de campanha no mesmo formato do item de playlist. */
function tvCampanhaItemNormalizar(array $row): array {
    $item = tvItemNormalizar($row + ['playlist_id' => 0]);
    unset($item['playlist_id']);
    $item['campanha_id'] = (int)$row['campanha_id'];
    return $item;
}

/**
 * Promoção da campanha (p/ site público): normaliza produto, de/por,
 * desconto %, cupom, banner, link/CTA. De/por/desconto se completam
 * (por = de - %; % = 1 - por/de); por >= de não é desconto (de some).
 * Link só http(s)/relativo/tel/mailto — javascript: e afins fora.
 */
function tvCampanhaPromocaoNormalizar(array $row): array {
    $num = static fn($v): ?float => isset($v) && $v !== null && $v !== ''
        && is_numeric($v) && (float)$v > 0 ? round((float)$v, 2) : null;
    $de = $num($row['promo_preco_de'] ?? null);
    $por = $num($row['promo_preco_por'] ?? null);
    $pct = isset($row['promo_desconto_pct']) && is_numeric($row['promo_desconto_pct'])
        ? max(0.0, min(100.0, round((float)$row['promo_desconto_pct'], 2))) : null;
    if ($pct !== null && $pct <= 0) $pct = null;
    if ($por === null && $de !== null && $pct !== null) {
        $por = round($de * (1 - $pct / 100), 2);
    }
    if ($de !== null && $por !== null && $por >= $de) { $de = null; $pct = null; }
    if ($pct === null && $de !== null && $por !== null) {
        $pct = round((1 - $por / $de) * 100, 2);
    }
    $cupom = strtoupper(trim((string)($row['promo_cupom'] ?? '')));
    $cupom = preg_match('/^[A-Z0-9][A-Z0-9_-]{0,59}$/', $cupom) ? $cupom : '';
    $link = trim((string)($row['promo_link'] ?? ''));
    if ($link !== '' && (mb_strlen($link) > 500 || preg_match('/[\s<>"\']/', $link)
        || !preg_match('#^(https?://|tel:\+?[0-9]+|mailto:[^@\s]+@[^@\s]+|[a-z0-9._~/-]+(\?[a-z0-9._~=&%+-]*)?)$#i', $link)
        || str_contains($link, '..'))) {
        $link = '';
    }
    $banner = trim((string)($row['promo_banner_url'] ?? ''));
    if ($banner !== '' && (mb_strlen($banner) > 500
        || preg_match('/[\s<>"\']/', $banner)
        || !preg_match('#^(https?://|[a-z0-9._~/-]+(\?[a-z0-9._~=&%+-]*)?)$#i', $banner)
        || str_contains($banner, '..'))) {
        $banner = '';
    }
    $produtoId = isset($row['promo_produto_id']) && (int)$row['promo_produto_id'] > 0
        ? (int)$row['promo_produto_id'] : null;
    $produtoNome = mb_substr(trim((string)($row['promo_produto_nome'] ?? '')), 0, 180);
    return [
        'produto_id' => $produtoId,
        'produto_nome' => $produtoNome,
        'preco_de' => $de, 'preco_por' => $por, 'desconto_pct' => $pct,
        'cupom' => $cupom, 'banner_url' => $banner, 'link' => $link,
        'cta' => mb_substr(trim((string)($row['promo_cta'] ?? '')), 0, 60),
        'tem_promocao' => $produtoId !== null || $produtoNome !== ''
            || $por !== null || $cupom !== '',
    ];
}

function tvCampanhaNormalizar(array $row, ?array $itens = null, array $dispositivoIds = [], array $grupoIds = []): array {
    $hoje = date('Y-m-d');
    $inicio = isset($row['inicio']) && $row['inicio'] !== null ? substr((string)$row['inicio'], 0, 10) : null;
    $fim = isset($row['fim']) && $row['fim'] !== null ? substr((string)$row['fim'], 0, 10) : null;
    $out = [
        'id' => (int)$row['id'],
        'nome' => (string)$row['nome'],
        'descricao' => isset($row['descricao']) && $row['descricao'] !== null ? (string)$row['descricao'] : null,
        'ativa' => !empty($row['ativa']),
        'prioridade' => (int)($row['prioridade'] ?? 0),
        'inicio' => $inicio, 'fim' => $fim,
        'vigente' => !empty($row['ativa'])
            && ($inicio === null || $inicio <= $hoje)
            && ($fim === null || $fim >= $hoje),
        'fundo' => tvFundoNormalizar($row),
        'dias' => isset($row['dias']) && $row['dias'] !== null && $row['dias'] !== ''
            ? array_map('intval', explode(',', (string)$row['dias'])) : null,
        'hora_inicio' => isset($row['hora_inicio']) && $row['hora_inicio'] !== null
            ? substr((string)$row['hora_inicio'], 0, 5) : null,
        'hora_fim' => isset($row['hora_fim']) && $row['hora_fim'] !== null
            ? substr((string)$row['hora_fim'], 0, 5) : null,
        'dispositivo_ids' => array_map('intval', $dispositivoIds),
        'grupo_ids' => array_map('intval', $grupoIds),
        // Destino (v1.2.0): todos (geral) | grupo | dispositivo.
        // Legado sem destino_tipo: infere dos vínculos antigos.
        'destino_tipo' => in_array(($row['destino_tipo'] ?? ''), ['todos', 'grupo', 'dispositivo'], true)
            ? (string)$row['destino_tipo']
            : ($dispositivoIds ? 'dispositivo' : ($grupoIds ? 'grupo' : 'todos')),
        'destino_id' => isset($row['destino_id']) && $row['destino_id'] !== null
            ? (int)$row['destino_id']
            : ($dispositivoIds ? (int)$dispositivoIds[0]
                : ($grupoIds ? (int)$grupoIds[0] : null)),
        'layout_id' => isset($row['layout_id']) && $row['layout_id'] !== null
            ? (int)$row['layout_id'] : null,
        'padrao' => !empty($row['padrao']),
        'destino_site' => !empty($row['destino_site']),
        'promocao' => tvCampanhaPromocaoNormalizar($row),
        'criado_por_nome' => isset($row['criado_por_nome']) && $row['criado_por_nome'] !== null
            ? (string)$row['criado_por_nome'] : null,
        'created_at' => $row['created_at'] ?? null,
        'updated_at' => $row['updated_at'] ?? null,
    ];
    if ($itens !== null) $out['itens'] = $itens;
    return $out;
}

function tvGrupoNormalizar(array $row): array {
    return [
        'id' => (int)$row['id'], 'nome' => (string)$row['nome'],
        'descricao' => isset($row['descricao']) && $row['descricao'] !== null ? (string)$row['descricao'] : null,
        'tipo' => in_array(($row['tipo'] ?? 'tv'), ['tv', 'pdv'], true) ? (string)$row['tipo'] : 'tv',
        'ativo' => !empty($row['ativo']),
        'layout_id' => isset($row['layout_id']) && $row['layout_id'] !== null
            ? (int)$row['layout_id'] : null,
        'dispositivos' => isset($row['dispositivos']) ? (int)$row['dispositivos'] : null,
        'created_at' => $row['created_at'] ?? null,
        'updated_at' => $row['updated_at'] ?? null,
    ];
}

/** Dispositivo p/ admin: nunca expõe PIN/token/código de vínculo (hash). */
function tvDispositivoNormalizar(array $row): array {
    $ultimo = $row['ultimo_heartbeat_em'] ?? $row['ultimo_acesso_em'] ?? null;
    $online = $ultimo !== null && strtotime((string)$ultimo) >= time() - 180;
    $num = fn($v) => isset($v) && $v !== null ? (float)$v : null;
    return [
        'id' => (int)$row['id'],
        'codigo' => (string)$row['codigo'],
        'nome' => (string)$row['nome'],
        'local' => isset($row['local']) && $row['local'] !== null ? (string)$row['local'] : null,
        'tipo' => in_array(($row['tipo'] ?? 'tv'), ['tv', 'pdv'], true) ? (string)$row['tipo'] : 'tv',
        'grupo_id' => isset($row['grupo_id']) && $row['grupo_id'] !== null ? (int)$row['grupo_id'] : null,
        'grupo_nome' => $row['grupo_nome'] ?? null,
        'playlist_id' => isset($row['playlist_id']) && $row['playlist_id'] !== null ? (int)$row['playlist_id'] : null,
        'playlist_nome' => $row['playlist_nome'] ?? null,
        'campanha_id' => isset($row['campanha_id']) && $row['campanha_id'] !== null ? (int)$row['campanha_id'] : null,
        'campanha_nome' => $row['campanha_nome'] ?? null,
        'layout_id' => isset($row['layout_id']) && $row['layout_id'] !== null
            ? (int)$row['layout_id'] : null,
        'layout_nome' => $row['layout_nome'] ?? null,
        'ativo' => !empty($row['ativo']),
        'tem_pin' => !empty($row['pin_hash']),
        'pin_bloqueado_ate' => $row['pin_bloqueado_ate'] ?? null,
        'vinculado' => !empty($row['token_hash']),
        'token_criado_em' => $row['token_criado_em'] ?? null,
        'online' => $online,
        'ultimo_ip' => $row['ultimo_ip'] ?? null,
        'ultimo_acesso_em' => $row['ultimo_acesso_em'] ?? null,
        'ultimo_heartbeat_em' => $row['ultimo_heartbeat_em'] ?? null,
        'fingerprint_resumo' => !empty($row['fingerprint'])
            ? substr((string)$row['fingerprint'], 0, 12) . '…' : null,
        // Identificador do aparelho (somente leitura no card): é ele
        // que diz que é o mesmo equipamento; nunca editável.
        'identificador' => !empty($row['fingerprint'])
            ? (string)$row['fingerprint'] : null,
        'identificador_alt' => !empty($row['fingerprint_alt'])
            ? (string)$row['fingerprint_alt'] : null,
        'user_agent' => $row['user_agent'] ?? null,
        'localizacao' => [
            'cidade' => $row['ip_cidade'] ?? null,
            'regiao' => $row['ip_regiao'] ?? null,
            'pais' => $row['ip_pais'] ?? null,
            'lat_ip' => $num($row['ip_lat'] ?? null),
            'lon_ip' => $num($row['ip_lon'] ?? null),
            'lat' => $num($row['geo_lat'] ?? null),
            'lon' => $num($row['geo_lon'] ?? null),
            'geo_status' => $row['geo_status'] ?? null,
            'geo_em' => $row['geo_em'] ?? null,
        ],
        'created_at' => $row['created_at'] ?? null,
        'updated_at' => $row['updated_at'] ?? null,
    ];
}

/* ---------------------------------------------------------------------
 * TV v1.4.0: layouts de exibição (blocos arrastáveis/posicionáveis),
 * grupo/campanha padrão automáticos e clima via servidor.
 * Bloco: {id, tipo principal|barra|texto|logo|relogio|clima|preco,
 * x/y/w/h em % da tela (0-100), z, titulo, texto, preco, midia_url,
 * cor_fundo, cor_texto, tamanho_fonte (50-220, % do padrão),
 * alinhamento esquerda|centro|direita, mostrar_data/hora/clima
 * (barra)}. Resolução do layout aplicado, nesta ordem (regra do
 * Edgar: dispositivo > grupo > geral; a campanha entra entre o
 * grupo e o geral): layout do dispositivo, layout do grupo do
 * dispositivo, layout da campanha em exibição, layout marcado como
 * padrão (geral). Só layout ativo vale. Sem layout: exibição como
 * antes (área principal em tela cheia).
 * ------------------------------------------------------------------- */

function tvTiposBloco(): array {
    return ['principal', 'barra', 'texto', 'logo', 'relogio', 'clima', 'preco',
        'empresa', 'saudacao', 'chamadas', 'mensagens', 'campanhas', 'midia'];
}

/** Valida/normaliza os blocos de um layout. Retorna [erro|null, blocos]. */
function tvBlocosValidar($valor): array {
    if (is_string($valor)) {
        $decodificado = json_decode($valor, true);
        $valor = is_array($decodificado) ? $decodificado : null;
    }
    if (!is_array($valor) || !$valor) {
        return ['O layout precisa de pelo menos um bloco (ex.: área principal da campanha).', null];
    }
    if (count($valor) > 30) return ['Layout com blocos demais (máximo 30).', null];
    $blocos = [];
    $principais = 0;
    foreach (array_values($valor) as $i => $b) {
        if (!is_array($b)) return ['Bloco ' . ($i + 1) . ' inválido.', null];
        $tipo = (string)($b['tipo'] ?? '');
        if (!in_array($tipo, tvTiposBloco(), true)) {
            return ['Tipo de bloco inválido (' . implode('|', tvTiposBloco()) . ').', null];
        }
        if ($tipo === 'principal') $principais++;
        $num = fn($v, float $padrao) => is_numeric($v ?? null) ? (float)$v : $padrao;
        $w = max(4.0, min(100.0, $num($b['w'] ?? null, 30.0)));
        $h = max(4.0, min(100.0, $num($b['h'] ?? null, 20.0)));
        $x = max(0.0, min(100.0 - $w, $num($b['x'] ?? null, 0.0)));
        $y = max(0.0, min(100.0 - $h, $num($b['y'] ?? null, 0.0)));
        $corFundoBruta = $b['cor_fundo'] ?? null;
        $corTextoBruta = $b['cor_texto'] ?? null;
        $corFundo = tvCorValida($corFundoBruta);
        $corTexto = tvCorValida($corTextoBruta);
        if (trim((string)($corFundoBruta ?? '')) !== '' && $corFundo === null) {
            return ['Cor de fundo do bloco inválida (use #rrggbb).', null];
        }
        if (trim((string)($corTextoBruta ?? '')) !== '' && $corTexto === null) {
            return ['Cor do texto do bloco inválida (use #rrggbb).', null];
        }
        $midiaBruta = $b['midia_url'] ?? null;
        $midia = tvUrlValida($midiaBruta);
        if (trim((string)($midiaBruta ?? '')) !== '' && $midia === null) {
            return ['URL da imagem/logo do bloco inválida (http(s) ou uploads/pm-tv/...).', null];
        }
        if ($tipo === 'logo' && $midia === null
            && trim((string)($b['titulo'] ?? '')) === '') {
            return ['Bloco de logo exige imagem (URL/upload) ou título (nome da empresa).', null];
        }
        if ($tipo === 'midia' && $midia === null) {
            return ['Widget de imagem/vídeo exige mídia (URL ou upload).', null];
        }
        $boolBloco = fn($v, bool $padrao) => $v === null ? $padrao
            : (is_bool($v) ? $v
                : !in_array(strtolower((string)$v), ['0', 'false', 'nao', 'não', ''], true));
        $blocos[] = [
            'id' => mb_substr(preg_replace('/[^A-Za-z0-9\-_]/', '',
                (string)($b['id'] ?? '')) ?: ('bloco-' . ($i + 1)), 0, 40),
            'tipo' => $tipo,
            'x' => round($x, 2), 'y' => round($y, 2),
            'w' => round($w, 2), 'h' => round($h, 2),
            'z' => max(0, min(99, (int)($b['z'] ?? $i))),
            'titulo' => mb_substr(trim((string)($b['titulo'] ?? '')), 0, 180),
            'texto' => mb_substr(trim((string)($b['texto'] ?? '')), 0, 1000),
            'preco' => mb_substr(trim((string)($b['preco'] ?? '')), 0, 60),
            'midia_url' => $midia,
            'cor_fundo' => $corFundo, 'cor_texto' => $corTexto,
            'tamanho_fonte' => max(50, min(220, (int)($b['tamanho_fonte'] ?? 100))),
            'alinhamento' => in_array(($b['alinhamento'] ?? ''),
                ['esquerda', 'centro', 'direita'], true)
                ? (string)$b['alinhamento'] : 'centro',
            'mostrar_data' => $boolBloco($b['mostrar_data'] ?? null, true),
            'mostrar_hora' => $boolBloco($b['mostrar_hora'] ?? null, true),
            'mostrar_clima' => $boolBloco($b['mostrar_clima'] ?? null, true),
            // v1.6.4: quantos itens os widgets de lista exibem.
            'quantidade' => max(1, min(10, (int)($b['quantidade'] ?? 5))),
        ];
    }
    if ($principais > 1) {
        return ['O layout só pode ter uma área principal da campanha.', null];
    }
    return [null, $blocos];
}

function tvLayoutNormalizar(array $row): array {
    $blocos = json_decode((string)($row['blocos_json'] ?? ''), true);
    return [
        'id' => (int)$row['id'], 'nome' => (string)$row['nome'],
        'descricao' => isset($row['descricao']) && $row['descricao'] !== null
            ? (string)$row['descricao'] : null,
        'ativo' => !empty($row['ativo']), 'padrao' => !empty($row['padrao']),
        'blocos' => is_array($blocos) ? $blocos : [],
        'aplicado_em' => [
            'dispositivos' => isset($row['aplicado_dispositivos'])
                ? (int)$row['aplicado_dispositivos'] : null,
            'grupos' => isset($row['aplicado_grupos'])
                ? (int)$row['aplicado_grupos'] : null,
            'campanhas' => isset($row['aplicado_campanhas'])
                ? (int)$row['aplicado_campanhas'] : null,
        ],
        'created_at' => $row['created_at'] ?? null,
        'updated_at' => $row['updated_at'] ?? null,
    ];
}

/** Blocos do layout-modelo criado junto dos padrões (não aplicado). */
function tvLayoutModeloBlocos(): array {
    return [
        ['id' => 'principal', 'tipo' => 'principal', 'x' => 0, 'y' => 0,
         'w' => 100, 'h' => 88, 'z' => 0, 'titulo' => '', 'texto' => '',
         'preco' => '', 'midia_url' => null, 'cor_fundo' => null,
         'cor_texto' => null, 'tamanho_fonte' => 100,
         'alinhamento' => 'centro', 'mostrar_data' => true,
         'mostrar_hora' => true, 'mostrar_clima' => true],
        ['id' => 'barra-inferior', 'tipo' => 'barra', 'x' => 0, 'y' => 88,
         'w' => 100, 'h' => 12, 'z' => 1, 'titulo' => '', 'texto' => '',
         'preco' => '', 'midia_url' => null, 'cor_fundo' => '#150f23',
         'cor_texto' => '#ffffff', 'tamanho_fonte' => 100,
         'alinhamento' => 'centro', 'mostrar_data' => true,
         'mostrar_hora' => true, 'mostrar_clima' => true],
    ];
}


/** Saudação conforme o horário do servidor (v1.6.4). */
function tvSaudacao(?DateTimeImmutable $agora = null): array {
    $hora = (int)($agora ?? new DateTimeImmutable())->format('G');
    if ($hora < 12) return ['periodo' => 'manha', 'texto' => 'Bom dia'];
    if ($hora < 18) return ['periodo' => 'tarde', 'texto' => 'Boa tarde'];
    return ['periodo' => 'noite', 'texto' => 'Boa noite'];
}

/** Blocos do layout de widgets da campanha padrão (v1.6.4). */
function tvLayoutCampanhaPadraoBlocos(array $config): array {
    $empresa = trim((string)($config['nome_empresa'] ?? ''));
    $base = ['titulo' => '', 'texto' => '', 'preco' => '', 'midia_url' => null,
        'cor_fundo' => null, 'cor_texto' => null, 'tamanho_fonte' => 100,
        'alinhamento' => 'centro', 'mostrar_data' => true,
        'mostrar_hora' => true, 'mostrar_clima' => true, 'quantidade' => 5];
    return [
        array_merge($base, ['id' => 'empresa', 'tipo' => 'empresa',
            'x' => 4, 'y' => 4, 'w' => 60, 'h' => 14, 'z' => 1,
            'titulo' => $empresa, 'alinhamento' => 'esquerda']),
        array_merge($base, ['id' => 'relogio', 'tipo' => 'relogio',
            'x' => 68, 'y' => 4, 'w' => 28, 'h' => 16, 'z' => 1]),
        array_merge($base, ['id' => 'saudacao', 'tipo' => 'saudacao',
            'x' => 4, 'y' => 20, 'w' => 92, 'h' => 18, 'z' => 1]),
        array_merge($base, ['id' => 'principal', 'tipo' => 'principal',
            'x' => 4, 'y' => 40, 'w' => 60, 'h' => 42, 'z' => 0]),
        array_merge($base, ['id' => 'clima', 'tipo' => 'clima',
            'x' => 68, 'y' => 40, 'w' => 28, 'h' => 42, 'z' => 1,
            'titulo' => 'Previsão do tempo']),
        array_merge($base, ['id' => 'barra-inferior', 'tipo' => 'barra',
            'x' => 0, 'y' => 88, 'w' => 100, 'h' => 12, 'z' => 2,
            'cor_fundo' => '#150f23', 'cor_texto' => '#ffffff']),
    ];
}

/**
 * Dados dos widgets do layout (v1.6.4), sempre pelo Painel: empresa,
 * saudação do horário, últimas chamadas de cliente (texto educado,
 * contexto 'tela' — motivo interno nunca vaza), últimas mensagens do
 * administrador/avisos do sistema e campanhas vigentes. Solicitação
 * de supervisor/emergência NÃO entra em widget (discrição). Só busca
 * o que algum bloco pede; falha vira lista vazia, nunca derruba a tela.
 */
function tvWidgetsDados(mysqli|PmBaseDb $conn, string $p, array $config,
        ?array $layout): array {
    $tipos = [];
    $quantidade = 1;
    foreach (($layout['blocos'] ?? []) as $b) {
        $tipos[(string)($b['tipo'] ?? '')] = true;
        if (in_array(($b['tipo'] ?? ''), ['chamadas', 'mensagens', 'campanhas'], true)) {
            $quantidade = max($quantidade, (int)($b['quantidade'] ?? 5));
        }
    }
    $widgets = [
        'empresa' => trim((string)($config['nome_empresa'] ?? '')),
        'saudacao' => tvSaudacao(),
        'chamadas' => [], 'mensagens' => [], 'campanhas' => [],
    ];
    try {
        if (isset($tipos['chamadas']) || isset($tipos['mensagens'])) {
            ensureComunicacaoSchema($conn, $p);
            $resumir = fn(array $row) => (function () use ($row) {
                $m = comunicacaoMensagemNormalizar($row, 'tela');
                return ['id' => $m['id'], 'tipo' => $m['tipo'],
                    'titulo' => $m['titulo'], 'texto' => $m['texto'],
                    'criado_em' => $m['criado_em'],
                    'caixa_nome' => $m['origem']['caixa_nome'] ?? null];
            })();
            if (isset($tipos['chamadas'])) {
                $widgets['chamadas'] = array_map($resumir, pdvDbAll($conn,
                    "SELECT * FROM `{$p}comunicacao_mensagens`
                     WHERE tipo = 'chamada_caixa' ORDER BY id DESC LIMIT {$quantidade}"));
            }
            if (isset($tipos['mensagens'])) {
                $widgets['mensagens'] = array_map($resumir, pdvDbAll($conn,
                    "SELECT * FROM `{$p}comunicacao_mensagens`
                     WHERE tipo IN ('mensagem_admin', 'notificacao_sistema')
                     ORDER BY id DESC LIMIT {$quantidade}"));
            }
        }
        if (isset($tipos['campanhas'])) {
            $hoje = date('Y-m-d');
            $widgets['campanhas'] = array_map(fn($r) => [
                'id' => (int)$r['id'], 'nome' => (string)$r['nome'],
                'padrao' => !empty($r['padrao'])],
                pdvDbAll($conn, "SELECT id, nome, padrao FROM `{$p}tv_campanhas`
                    WHERE ativa = 1 AND (inicio IS NULL OR inicio <= ?)
                      AND (fim IS NULL OR fim >= ?)
                    ORDER BY prioridade DESC, nome, id LIMIT {$quantidade}",
                    [$hoje, $hoje]));
        }
    } catch (Throwable $e) { /* widget sem dado: bloco mostra estado vazio */ }
    return $widgets;
}

/**
 * Grupo/campanha/layout padrão quando não há nada cadastrado
 * (v1.4.0): idempotente — só cria o que falta, nunca duplica a
 * cada abertura. A campanha padrão é geral (destino todos) com a
 * menor prioridade, para qualquer campanha do usuário vencer; os
 * itens são editáveis. O layout-modelo nasce NÃO aplicado
 * (padrao=0): aplicar é decisão do admin na aba Layouts. Se o
 * usuário excluir tudo de propósito, os padrões voltam na próxima
 * abertura/exibição (é o comportamento pedido: nunca tela vazia).
 */
function tvGarantirPadroes(mysqli|PmBaseDb $conn, string $p, array $config): array {
    $criados = [];
    try {
        $grupos = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}tv_grupos`");
        if ((int)($grupos['n'] ?? 0) === 0) {
            pdvDbExec($conn, "INSERT INTO `{$p}tv_grupos` (nome, descricao, ativo)
                VALUES (?, ?, 1)",
                ['Grupo padrão', 'Criado automaticamente: TVs novas entram aqui até você organizar os grupos.']);
            $criados[] = 'grupo';
        }
        // Campanha padrão (v1.6.4): sempre existe (base de todos os
        // dispositivos), mesmo já havendo campanhas do usuário — ela é
        // o nível geral de menor prioridade. Legado (nome/prioridade)
        // é adotado com padrao=1, sem duplicar.
        $padrao = pdvDbOne($conn, "SELECT * FROM `{$p}tv_campanhas`
            WHERE padrao = 1 ORDER BY id LIMIT 1");
        if (!$padrao) {
            $legado = pdvDbOne($conn, "SELECT * FROM `{$p}tv_campanhas`
                WHERE nome = 'Campanha padrão' AND prioridade = -100
                ORDER BY id LIMIT 1");
            if ($legado) {
                pdvDbExec($conn, "UPDATE `{$p}tv_campanhas` SET padrao = 1,
                    destino_tipo = 'todos', destino_id = NULL WHERE id = ?",
                    [(int)$legado['id']]);
                $padrao = pdvDbOne($conn, "SELECT * FROM `{$p}tv_campanhas` WHERE id = ?",
                    [(int)$legado['id']]);
            }
        }
        if (!$padrao) {
            $campanhaId = pdvDbExec($conn, "INSERT INTO `{$p}tv_campanhas`
                (nome, descricao, ativa, prioridade, fundo_tipo, fundo_cor, fundo_cor2,
                 destino_tipo, destino_id, padrao)
                VALUES (?, ?, 1, -100, 'gradiente', '#1e1b4b', '#db2777', 'todos', NULL, 1)",
                ['Campanha padrão',
                 'Campanha de todos os dispositivos: informações da empresa, mensagem conforme o horário e previsão do tempo. Edite os widgets no editor visual; qualquer campanha sua vence esta.']);
            $padrao = pdvDbOne($conn, "SELECT * FROM `{$p}tv_campanhas` WHERE id = ?",
                [$campanhaId]);
            $criados[] = 'campanha';
        }
        $campanhaId = (int)$padrao['id'];
        // Item de boas-vindas só se a padrão estiver sem item (idempotente).
        $itens = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}tv_campanha_itens`
            WHERE campanha_id = ?", [$campanhaId]);
        if ((int)($itens['n'] ?? 0) === 0) {
            $empresa = trim((string)($config['nome_empresa'] ?? ''));
            $duracao = max(3, (int)($config['duracao_padrao_segundos'] ?? 10));
            pdvDbExec($conn, "INSERT INTO `{$p}tv_campanha_itens`
                (campanha_id, tipo, titulo, texto, duracao_segundos, ordem, ativo)
                VALUES (?, 'texto', ?, ?, ?, 0, 1)",
                [$campanhaId, $empresa !== '' ? 'Bem-vindo à ' . $empresa . '!' : 'Bem-vindo!',
                 'Edite esta campanha na aba Campanhas (editor visual de widgets) para mostrar suas ofertas e avisos.',
                 $duracao]);
            $criados[] = 'campanha_itens';
        }
        // Layout de widgets da padrão (empresa + saudação + clima):
        // só liga se a campanha ainda não tiver layout escolhido.
        if (empty($padrao['layout_id'])) {
            $layout = pdvDbOne($conn, "SELECT id FROM `{$p}tv_layouts`
                WHERE nome = 'Campanha padrão — widgets' ORDER BY id LIMIT 1");
            if (!$layout) {
                $layoutId = pdvDbExec($conn, "INSERT INTO `{$p}tv_layouts`
                    (nome, descricao, ativo, padrao, blocos_json)
                    VALUES (?, ?, 1, 0, ?)",
                    ['Campanha padrão — widgets',
                     'Widgets da campanha padrão: empresa, saudação conforme o horário, relógio/data, área principal, previsão do tempo e barra inferior. Arraste no editor visual da campanha.',
                     json_encode(tvLayoutCampanhaPadraoBlocos($config), JSON_UNESCAPED_UNICODE)]);
                $criados[] = 'layout_padrao';
            } else {
                $layoutId = (int)$layout['id'];
            }
            pdvDbExec($conn, "UPDATE `{$p}tv_campanhas` SET layout_id = ? WHERE id = ?",
                [$layoutId, $campanhaId]);
        }
        // Todos os dispositivos vinculados à campanha padrão por padrão:
        // quem está sem campanha direta entra nela (o vínculo direto à
        // padrão vale como nível geral — campanha de grupo/dispositivo
        // continua vencendo; ver tvResolverConteudoDispositivo).
        $semCampanha = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}tv_dispositivos`
            WHERE campanha_id IS NULL");
        if ((int)($semCampanha['n'] ?? 0) > 0) {
            pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET campanha_id = ?
                WHERE campanha_id IS NULL", [$campanhaId]);
            $criados[] = 'dispositivos_vinculados:' . (int)$semCampanha['n'];
        }
        $layouts = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}tv_layouts`");
        if ((int)($layouts['n'] ?? 0) === 0) {
            pdvDbExec($conn, "INSERT INTO `{$p}tv_layouts`
                (nome, descricao, ativo, padrao, blocos_json)
                VALUES (?, ?, 1, 0, ?)",
                ['Padrão com barra inferior',
                 'Modelo pronto: área principal da campanha + barra inferior com data, hora e previsão do tempo. Aplique na aba Layouts.',
                 json_encode(tvLayoutModeloBlocos(), JSON_UNESCAPED_UNICODE)]);
            $criados[] = 'layout';
        }
    } catch (Throwable $e) {
        // Padrão nunca derruba a exibição/admin: sem ele, vale o vazio.
    }
    return $criados;
}

/** Id da campanha padrão (garante a criação idempotente antes). */
function tvCampanhaPadraoId(mysqli|PmBaseDb $conn, string $p, array $config): ?int {
    tvGarantirPadroes($conn, $p, $config);
    try {
        $row = pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanhas`
            WHERE padrao = 1 ORDER BY id LIMIT 1");
        return $row ? (int)$row['id'] : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Layout que vale agora: dispositivo > grupo > campanha > padrão
 * (geral). Só layout ativo; devolve o layout normalizado com
 * 'origem', ou null (exibição sem layout, como antes).
 */
function tvResolverLayout(mysqli|PmBaseDb $conn, string $p,
        ?array $disp, ?array $campanha): ?array {
    $candidatos = [];
    if ($disp && !empty($disp['layout_id'])) {
        $candidatos[] = [(int)$disp['layout_id'], 'dispositivo'];
    }
    if ($disp && !empty($disp['grupo_id'])) {
        $grupo = pdvDbOne($conn, "SELECT layout_id FROM `{$p}tv_grupos` WHERE id = ?",
            [(int)$disp['grupo_id']]);
        if ($grupo && !empty($grupo['layout_id'])) {
            $candidatos[] = [(int)$grupo['layout_id'], 'grupo'];
        }
    }
    if ($campanha && !empty($campanha['layout_id'])) {
        $candidatos[] = [(int)$campanha['layout_id'], 'campanha'];
    }
    foreach ($candidatos as [$layoutId, $origem]) {
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}tv_layouts`
            WHERE id = ? AND ativo = 1", [$layoutId]);
        if ($row) {
            $layout = tvLayoutNormalizar($row);
            $layout['origem'] = $origem;
            return $layout;
        }
    }
    $row = pdvDbOne($conn, "SELECT * FROM `{$p}tv_layouts`
        WHERE ativo = 1 AND padrao = 1 ORDER BY updated_at DESC, id DESC LIMIT 1");
    if ($row) {
        $layout = tvLayoutNormalizar($row);
        $layout['origem'] = 'geral';
        return $layout;
    }
    return null;
}

/** O layout tem bloco que precisa de clima (barra com clima / clima)? */
function tvLayoutPrecisaClima(?array $layout): bool {
    foreach (($layout['blocos'] ?? []) as $b) {
        if (($b['tipo'] ?? '') === 'clima') return true;
        if (($b['tipo'] ?? '') === 'barra' && !empty($b['mostrar_clima'])) return true;
    }
    return false;
}

/**
 * Clima via servidor do Painel (mesmo padrão do Relógio: CSP da
 * base bloqueia fetch externo no navegador). Coordenadas: central
 * de configurações (clima_lat/lon) > localização do dispositivo
 * (GPS/IP já registrados) > IP da requisição > São Paulo.
 * Open-Meteo com cache de 15 min em app_tv_cache; falha devolve
 * null e o bloco mostra "--°C" sem travar a exibição.
 */
function tvClima(mysqli|PmBaseDb $conn, string $p, array $config,
        ?array $disp = null, ?string $ip = null): ?array {
    $lat = $config['clima_lat'] ?? null;
    $lon = $config['clima_lon'] ?? null;
    $cidade = trim((string)($config['clima_cidade'] ?? ''));
    $fonte = 'configurada';
    if ($lat === null || $lon === null) {
        $latDisp = $disp['geo_lat'] ?? $disp['ip_lat'] ?? null;
        $lonDisp = $disp['geo_lon'] ?? $disp['ip_lon'] ?? null;
        if (is_numeric($latDisp) && is_numeric($lonDisp)
            && ((float)$latDisp !== 0.0 || (float)$lonDisp !== 0.0)) {
            $lat = (float)$latDisp; $lon = (float)$lonDisp;
            $cidade = $cidade !== '' ? $cidade : (string)($disp['ip_cidade'] ?? '');
            $fonte = 'dispositivo';
        }
    }
    if ($lat === null || $lon === null) {
        $loc = $ip ? tvLocalizacaoPorIp($ip) : null;
        if ($loc && $loc['lat'] !== null && $loc['lon'] !== null) {
            $lat = (float)$loc['lat']; $lon = (float)$loc['lon'];
            $cidade = $cidade !== '' ? $cidade : (string)($loc['cidade'] ?? '');
            $fonte = 'ip';
        } else {
            $lat = -23.5505; $lon = -46.6333;
            $cidade = $cidade !== '' ? $cidade : 'São Paulo';
            $fonte = 'padrao';
        }
    }
    $chave = 'clima:' . round((float)$lat, 2) . ',' . round((float)$lon, 2);
    try {
        $cache = pdvDbOne($conn, "SELECT valor_json FROM `{$p}tv_cache`
            WHERE chave = ? AND expira_em > NOW()", [$chave]);
        if ($cache) {
            $valor = json_decode((string)$cache['valor_json'], true);
            if (is_array($valor) && isset($valor['temp'])) {
                if ($cidade !== '') $valor['cidade'] = $cidade;
                $valor['fonte'] = $fonte;
                return $valor;
            }
        }
    } catch (Throwable $e) { /* cache ilegível: busca de novo */ }
    $url = 'https://api.open-meteo.com/v1/forecast?latitude=' . $lat
        . '&longitude=' . $lon
        . '&current=temperature_2m,weather_code'
        . '&daily=temperature_2m_max,temperature_2m_min,precipitation_probability_max'
        . '&timezone=auto&forecast_days=1';
    $raw = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json']] + pmCurlTlsOpts(false));
        $raw = curl_exec($ch);
        // sem curl_close(): depreciado no PHP 8.5 e o warning quebra o JSON
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 3,
            'header' => "Accept: application/json\r\n"]] + pmStreamTlsOpts(false));
        $raw = @file_get_contents($url, false, $ctx);
    }
    $res = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($res) || !isset($res['current']['temperature_2m'])) {
        // API fora/limite estourado: serve o cache vencido, se houver,
        // em vez de deixar o bloco sem clima.
        try {
            $velho = pdvDbOne($conn, "SELECT valor_json FROM `{$p}tv_cache`
                WHERE chave = ?", [$chave]);
            $valorVelho = $velho ? json_decode((string)$velho['valor_json'], true) : null;
            if (is_array($valorVelho) && isset($valorVelho['temp'])) {
                if ($cidade !== '') $valorVelho['cidade'] = $cidade;
                $valorVelho['fonte'] = $fonte;
                return $valorVelho;
            }
        } catch (Throwable $e) { /* sem cache: bloco mostra --°C */ }
        return null;
    }
    $valor = [
        'cidade' => $cidade !== '' ? $cidade : 'Sua região',
        'fonte' => $fonte,
        'temp' => round((float)$res['current']['temperature_2m']),
        'codigo' => (int)($res['current']['weather_code'] ?? 0),
        'min' => isset($res['daily']['temperature_2m_min'][0])
            ? round((float)$res['daily']['temperature_2m_min'][0]) : null,
        'max' => isset($res['daily']['temperature_2m_max'][0])
            ? round((float)$res['daily']['temperature_2m_max'][0]) : null,
        'chuva_chance' => isset($res['daily']['precipitation_probability_max'][0])
            ? (int)$res['daily']['precipitation_probability_max'][0] : null,
        'atualizado_em' => date('c'),
    ];
    try {
        pdvDbExec($conn, "INSERT INTO `{$p}tv_cache` (chave, valor_json, expira_em)
            VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))
            ON DUPLICATE KEY UPDATE valor_json = VALUES(valor_json),
                expira_em = VALUES(expira_em)",
            [$chave, json_encode($valor, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) { /* sem cache: próxima chamada busca de novo */ }
    return $valor;
}

/** Anexa layout (+ clima, se algum bloco pedir) ao payload de exibição. */
function tvAnexarLayoutClima(array $payload, mysqli|PmBaseDb $conn, string $p,
        array $config, ?array $layout, ?array $disp = null, ?string $ip = null): array {
    $payload['layout'] = $layout;
    $payload['clima'] = tvLayoutPrecisaClima($layout)
        ? tvClima($conn, $p, $config, $disp, $ip) : null;
    // v1.6.4: dados dos widgets (empresa/saudação/chamadas/mensagens/
    // campanhas) no mesmo payload — a tela não faz outra chamada.
    $payload['widgets'] = tvWidgetsDados($conn, $p, $config, $layout);
    return $payload;
}

/** Valida item (playlist ou campanha). Retorna [erro|null, valores]. */
function tvItemValidar(array $body, array $config): array {
    $tipo = (string)($body['tipo'] ?? 'texto');
    if (!in_array($tipo, tvTiposItem(), true)) {
        return ['Tipo de item inválido (imagem|video|texto|relogio|promocao).', null];
    }
    $titulo = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 180);
    $texto = mb_substr(trim((string)($body['texto'] ?? '')), 0, 2000);
    $midiaBruta = $body['midia_url'] ?? null;
    $midia = tvUrlValida($midiaBruta);
    if (trim((string)($midiaBruta ?? '')) !== '' && $midia === null) {
        return ['URL da mídia inválida (http(s) ou uploads/pm-tv/...).', null];
    }
    if (in_array($tipo, ['imagem', 'video'], true) && $midia === null) {
        return ['Item de ' . $tipo . ' exige midia_url (URL ou upload).', null];
    }
    if ($tipo === 'texto' && $titulo === '' && $texto === '') {
        return ['Item de texto exige título ou texto.', null];
    }
    if ($tipo === 'promocao' && $titulo === '' && $texto === '' && $midia === null) {
        return ['Promoção exige título, texto ou mídia.', null];
    }
    $duracao = isset($body['duracao_segundos']) && (int)$body['duracao_segundos'] > 0
        ? max(3, min(3600, (int)$body['duracao_segundos']))
        : (int)$config['duracao_padrao_segundos'];
    $ativoBruto = $body['ativo'] ?? null;
    $ativo = $ativoBruto === null ? 1
        : ((is_bool($ativoBruto) ? $ativoBruto
            : !in_array(strtolower((string)$ativoBruto), ['0', 'false', 'nao', 'não', ''], true)) ? 1 : 0);
    return [null, [$tipo, $titulo !== '' ? $titulo : null,
        $texto !== '' ? $texto : null, $midia, $duracao,
        max(0, (int)($body['ordem'] ?? 0)), $ativo]];
}

/** Fundo validado (aninhado fundo{} ou plano fundo_*). [erro|null, [tipo,cor,cor2,imagem]] */
function tvFundoValidar(array $body): array {
    $fundo = is_array($body['fundo'] ?? null) ? $body['fundo'] : [];
    $fundoTipo = in_array(($fundo['tipo'] ?? $body['fundo_tipo'] ?? ''), ['padrao', 'cor', 'gradiente', 'imagem'], true)
        ? (string)($fundo['tipo'] ?? $body['fundo_tipo']) : 'gradiente';
    $corBruta = $fundo['cor'] ?? $body['fundo_cor'] ?? null;
    $cor2Bruta = $fundo['cor2'] ?? $body['fundo_cor2'] ?? null;
    $imagemBruta = $fundo['imagem_url'] ?? $body['fundo_imagem_url'] ?? null;
    $cor = tvCorValida($corBruta);
    $cor2 = tvCorValida($cor2Bruta);
    $imagem = tvUrlValida($imagemBruta);
    if (trim((string)($corBruta ?? '')) !== '' && $cor === null) return ['Cor do fundo inválida (use #rrggbb).', null];
    if (trim((string)($cor2Bruta ?? '')) !== '' && $cor2 === null) return ['Segunda cor do fundo inválida (use #rrggbb).', null];
    if (trim((string)($imagemBruta ?? '')) !== '' && $imagem === null) return ['URL da imagem de fundo inválida (http(s) ou uploads/pm-tv/...).', null];
    if ($fundoTipo === 'imagem' && $imagem === null) return ['Fundo tipo imagem exige imagem_url (URL ou upload).', null];
    // Enviar/colar a imagem e esquecer de trocar o tipo p/ "imagem"
    // fazia a imagem sumir em silêncio: imagem informada vence.
    if ($imagem !== null && $fundoTipo !== 'imagem') $fundoTipo = 'imagem';
    return [null, [$fundoTipo, $cor, $cor2, $imagem]];
}

/** Agenda dias/horário validada. [erro|null, [diasCsv, horaInicio, horaFim]] */
function tvAgendaValidar(array $body): array {
    $dias = tvDiasNormalizar($body['dias'] ?? null);
    if (($body['dias'] ?? null) !== null && $body['dias'] !== '' && $body['dias'] !== [] && $dias === null) {
        return ['Dias inválidos (0=domingo a 6=sábado).', null];
    }
    $horaInicio = tvHoraNormalizar($body['hora_inicio'] ?? null);
    $horaFim = tvHoraNormalizar($body['hora_fim'] ?? null);
    if ($horaInicio === false || $horaFim === false) return ['Horário inválido (use HH:MM).', null];
    if ($horaInicio !== null && $horaInicio === $horaFim) {
        return ['Hora inicial e final iguais; deixe vazio para o dia todo.', null];
    }
    return [null, [$dias, $horaInicio, $horaFim]];
}

/** Data AAAA-MM-DD ou null; false se inválida. */
function tvDataNormalizar($valor) {
    $data = trim((string)($valor ?? ''));
    if ($data === '') return null;
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $data);
    return ($dt && $dt->format('Y-m-d') === $data) ? $data : false;
}

/** Código público com prefixo da instalação: "12-K7QX2M" (não é segredo). */
function tvCodigoPublico(int $installationId, int $tamanho = 6): string {
    $alfabeto = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // sem 0/O/1/I/L
    $sufixo = '';
    for ($i = 0; $i < $tamanho; $i++) {
        $sufixo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
    }
    return $installationId . '-' . $sufixo;
}

/** Extrai o id da instalação de código/token público; 0 se inválido. */
function tvInstalacaoDoCodigoPublico(string $codigo): int {
    $codigo = strtoupper(trim($codigo));
    if (preg_match('/^TV1\.(\d+)\.[A-F0-9]{32,}$/', $codigo, $m)) return (int)$m[1];
    if (preg_match('/^TVAQ?1\.(\d+)\.[A-F0-9]{32,}$/', $codigo, $m)) return (int)$m[1];
    if (preg_match('/^(\d+)-[A-Z2-9]{4,12}$/', $codigo, $m)) return (int)$m[1];
    return 0;
}

/** Geolocalização do navegador declarada pelo dispositivo (opcional). */
function tvGeoNormalizar(array $body): array {
    $status = (string)($body['geo_status'] ?? '');
    if (!in_array($status, ['ok', 'recusada', 'indisponivel', 'sem_resposta'], true)) {
        $status = isset($body['geo_lat'], $body['geo_lon']) ? 'ok' : 'sem_resposta';
    }
    $lat = isset($body['geo_lat']) && is_numeric($body['geo_lat']) ? (float)$body['geo_lat'] : null;
    $lon = isset($body['geo_lon']) && is_numeric($body['geo_lon']) ? (float)$body['geo_lon'] : null;
    if ($lat !== null && ($lat < -90 || $lat > 90)) $lat = null;
    if ($lon !== null && ($lon < -180 || $lon > 180)) $lon = null;
    if ($status === 'ok' && ($lat === null || $lon === null)) $status = 'indisponivel';
    return ['lat' => $status === 'ok' ? $lat : null,
            'lon' => $status === 'ok' ? $lon : null, 'status' => $status];
}

/**
 * Localização aproximada por IP via ipwho.is (mesmo serviço do
 * Relógio), pelo servidor do Painel, timeout curto e falha
 * silenciosa. IP privado/reservado nem consulta.
 */
function tvLocalizacaoPorIp(string $ip): ?array {
    if (!filter_var($ip, FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return null;
    }
    $url = 'https://ipwho.is/' . rawurlencode($ip);
    $raw = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json']] + pmCurlTlsOpts(false));
        $raw = curl_exec($ch);
        // sem curl_close(): depreciado no PHP 8.5 e o warning quebra o JSON
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 3,
            'header' => "Accept: application/json\r\n"]] + pmStreamTlsOpts(false));
        $raw = @file_get_contents($url, false, $ctx);
    }
    $geo = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($geo) || empty($geo['success'])) return null;
    return [
        'cidade' => isset($geo['city']) ? mb_substr((string)$geo['city'], 0, 120) : null,
        'regiao' => isset($geo['region']) ? mb_substr((string)$geo['region'], 0, 120) : null,
        'pais' => isset($geo['country']) ? mb_substr((string)$geo['country'], 0, 120) : null,
        'lat' => isset($geo['latitude']) && is_numeric($geo['latitude']) ? (float)$geo['latitude'] : null,
        'lon' => isset($geo['longitude']) && is_numeric($geo['longitude']) ? (float)$geo['longitude'] : null,
    ];
}

/** Registra acesso/vínculo/falha do dispositivo (IP + geo declarada). */
function tvRegistrarAcesso(mysqli|PmBaseDb $conn, string $p, ?int $dispositivoId,
        string $tipo, ?string $ip, ?string $ua, ?array $geo = null, string $detalhe = ''): void {
    try {
        pdvDbExec($conn, "INSERT INTO `{$p}tv_acessos`
            (dispositivo_id, tipo, ip, user_agent, geo_lat, geo_lon, geo_status, detalhe)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$dispositivoId, $tipo, $ip, $ua !== null ? mb_substr($ua, 0, 255) : null,
             $geo['lat'] ?? null, $geo['lon'] ?? null, $geo['status'] ?? null,
             $detalhe !== '' ? mb_substr($detalhe, 0, 255) : null]);
    } catch (Throwable $e) {
        // Registro de acesso nunca derruba a exibição.
    }
}

/**
 * Presença do dispositivo: IP/UA/geo do navegador + localização por
 * IP (só reconsulta quando o IP muda ou a consulta tem +24h).
 */
function tvAtualizarPresenca(mysqli|PmBaseDb $conn, string $p, array $disp,
        ?string $ip, ?string $ua, array $geo, bool $heartbeat): void {
    $sets = ['ultimo_acesso_em = NOW()'];
    $params = [];
    if ($heartbeat) $sets[] = 'ultimo_heartbeat_em = NOW()';
    if ($ip !== null && $ip !== '') { $sets[] = 'ultimo_ip = ?'; $params[] = $ip; }
    if ($ua !== null && $ua !== '') { $sets[] = 'user_agent = ?'; $params[] = mb_substr($ua, 0, 255); }
    if (($geo['status'] ?? 'sem_resposta') !== 'sem_resposta') {
        $sets[] = 'geo_status = ?'; $params[] = $geo['status'];
        $sets[] = 'geo_em = NOW()';
        if ($geo['status'] === 'ok') {
            $sets[] = 'geo_lat = ?'; $params[] = $geo['lat'];
            $sets[] = 'geo_lon = ?'; $params[] = $geo['lon'];
        }
    }
    $ipMudou = $ip !== null && $ip !== '' && $ip !== (string)($disp['ultimo_ip'] ?? '');
    $geoVelha = empty($disp['ip_geo_em'])
        || strtotime((string)$disp['ip_geo_em']) < time() - 86400;
    if ($ip !== null && $ip !== '' && ($ipMudou || $geoVelha)) {
        $loc = tvLocalizacaoPorIp($ip);
        $sets[] = 'ip_geo_em = NOW()';
        if ($loc !== null) {
            foreach (['ip_cidade' => 'cidade', 'ip_regiao' => 'regiao',
                      'ip_pais' => 'pais', 'ip_lat' => 'lat', 'ip_lon' => 'lon'] as $col => $k) {
                $sets[] = "`{$col}` = ?"; $params[] = $loc[$k];
            }
        }
    }
    $params[] = (int)$disp['id'];
    pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET " . implode(', ', $sets)
        . ' WHERE id = ?', $params);
}

/** Playlist de destino (contrato tv/terminal): terminal > caixa > todos. */
function tvResolverPlaylistDestino(mysqli|PmBaseDb $conn, string $p, int $caixaId, int $terminalId): ?array {
    $candidatas = pdvDbAll($conn, "SELECT * FROM `{$p}tv_playlists` WHERE ativa = 1
        AND ((destino = 'terminal' AND terminal_id = ? AND ? > 0)
          OR (destino = 'caixa' AND caixa_id = ? AND ? > 0)
          OR destino = 'todos')
        ORDER BY CASE destino WHEN 'terminal' THEN 0 WHEN 'caixa' THEN 1 ELSE 2 END,
                 updated_at DESC, id DESC",
        [$terminalId, $terminalId, $caixaId, $caixaId]);
    foreach ($candidatas as $row) {
        if (tvAgendaOk($row)) return $row;
    }
    return null;
}

function tvPayloadPlaylist(?array $playlist, mysqli|PmBaseDb $conn, string $p, array $config): array {
    if (!$playlist) {
        return tvAplicarImagemPadrao(['fonte' => 'nenhuma', 'playlist' => null, 'campanha' => null,
            'fundo' => null, 'itens' => [], 'config' => $config, 'gerado_em' => date('c')], $config);
    }
    $itens = array_map('tvItemNormalizar', pdvDbAll($conn,
        "SELECT * FROM `{$p}tv_itens` WHERE playlist_id = ? AND ativo = 1 ORDER BY ordem, id",
        [(int)$playlist['id']]));
    return tvAplicarImagemPadrao(['fonte' => 'playlist',
        'playlist' => ['id' => (int)$playlist['id'], 'nome' => (string)$playlist['nome']],
        'campanha' => null, 'fundo' => tvFundoNormalizar($playlist),
        'itens' => $itens, 'config' => $config, 'gerado_em' => date('c')], $config);
}

/**
 * Conteúdo do dispositivo: campanha vigente+agendada vinculada
 * (maior prioridade; empate: atualizada por último) vence; depois a
 * playlist vinculada ao dispositivo; depois a playlist de destino
 * "todos" existente. Campanha/playlist sem item ativo não segura a
 * tela: cai para a próxima fonte.
 */
function tvResolverConteudoDispositivo(mysqli|PmBaseDb $conn, string $p, array $config, array $disp): array {
    $hoje = date('Y-m-d');
    // Prioridade de destino (regra do Edgar, v1.2.0):
    //   dispositivo único (0) > grupo do dispositivo (1) > geral/todos (2).
    // Dentro do mesmo nível: vigência/agenda filtram e vence a maior
    // prioridade da campanha (empate: atualizada por último).
    // Vínculos legados (tabelas de ligação e campanha direta do
    // dispositivo) contam como nível dispositivo/grupo.
    $dispId = (int)$disp['id'];
    $grupoId = (int)($disp['grupo_id'] ?? 0);
    $diretaId = (int)($disp['campanha_id'] ?? 0);
    $campanhas = pdvDbAll($conn, "SELECT c.*,
        CASE
          WHEN c.padrao = 1 THEN 2
          WHEN (c.destino_tipo = 'dispositivo' AND c.destino_id = ?)
            OR (c.id = ? AND ? > 0)
            OR EXISTS (SELECT 1 FROM `{$p}tv_campanha_dispositivos` cd
                       WHERE cd.campanha_id = c.id AND cd.dispositivo_id = ?)
            THEN 0
          WHEN ? > 0 AND ((c.destino_tipo = 'grupo' AND c.destino_id = ?)
            OR EXISTS (SELECT 1 FROM `{$p}tv_campanha_grupos` cg
                       WHERE cg.campanha_id = c.id AND cg.grupo_id = ?))
            THEN 1
          WHEN c.destino_tipo = 'todos' THEN 2
          ELSE 9
        END AS nivel_destino
        FROM `{$p}tv_campanhas` c
        WHERE c.ativa = 1
          AND (c.inicio IS NULL OR c.inicio <= ?)
          AND (c.fim IS NULL OR c.fim >= ?)
        HAVING nivel_destino < 9
        ORDER BY nivel_destino ASC, c.prioridade DESC, c.updated_at DESC, c.id DESC",
        [$dispId, $diretaId, $diretaId, $dispId, $grupoId, $grupoId, $grupoId, $hoje, $hoje]);
    $niveis = [0 => ['dispositivo', 'campanha do dispositivo único (vence grupo e geral)'],
               1 => ['grupo', 'campanha do grupo do dispositivo (vence a geral)'],
               2 => ['todos', 'campanha geral, para todos os dispositivos']];
    foreach ($campanhas as $campanha) {
        if (!tvAgendaOk($campanha)) continue;
        $itens = array_map('tvCampanhaItemNormalizar', pdvDbAll($conn,
            "SELECT * FROM `{$p}tv_campanha_itens`
             WHERE campanha_id = ? AND ativo = 1 ORDER BY ordem, id",
            [(int)$campanha['id']]));
        $layoutCampanha = tvResolverLayout($conn, $p, $disp, $campanha);
        // Campanha só de widgets (editor visual, sem itens) ou só com
        // imagem de fundo É conteúdo: pular fazia a campanha padrão
        // vencer e nenhuma imagem do usuário aparecer (v1.6.4).
        $layoutProprio = !empty($campanha['layout_id'])
            && $layoutCampanha && ($layoutCampanha['origem'] ?? '') === 'campanha'
            && !empty($layoutCampanha['blocos']);
        $fundoCampanha = tvFundoNormalizar($campanha);
        if (!$itens && !$layoutProprio
            && !(($fundoCampanha['tipo'] ?? '') === 'imagem' && !empty($fundoCampanha['imagem_url']))) {
            continue;
        }
        [$nivelNome, $motivo] = $niveis[(int)$campanha['nivel_destino']];
        return tvAnexarLayoutClima(tvAplicarImagemPadrao(['fonte' => 'campanha', 'playlist' => null,
            'campanha' => ['id' => (int)$campanha['id'], 'nome' => (string)$campanha['nome'],
                'prioridade' => (int)$campanha['prioridade'],
                'padrao' => !empty($campanha['padrao']),
                'destino_tipo' => $nivelNome,
                'destino_id' => isset($campanha['destino_id']) && $campanha['destino_id'] !== null
                    ? (int)$campanha['destino_id'] : null],
            'resolucao' => ['nivel' => $nivelNome, 'motivo' => $motivo],
            'fundo' => $fundoCampanha, 'itens' => $itens,
            'config' => $config, 'gerado_em' => date('c')], $config),
            $conn, $p, $config, $layoutCampanha, $disp);
    }
    if (!empty($disp['playlist_id'])) {
        $playlist = pdvDbOne($conn, "SELECT * FROM `{$p}tv_playlists`
            WHERE id = ? AND ativa = 1", [(int)$disp['playlist_id']]);
        if ($playlist && tvAgendaOk($playlist)) {
            $payload = tvPayloadPlaylist($playlist, $conn, $p, $config);
            if ($payload['itens']) {
                $payload['resolucao'] = ['nivel' => 'playlist',
                    'motivo' => 'sem campanha aplicável; playlist vinculada ao dispositivo'];
                return tvAnexarLayoutClima($payload, $conn, $p, $config,
                    tvResolverLayout($conn, $p, $disp, null), $disp);
            }
        }
    }
    $payload = tvPayloadPlaylist(tvResolverPlaylistDestino($conn, $p, 0, 0), $conn, $p, $config);
    $payload['resolucao'] = ['nivel' => $payload['playlist'] ? 'playlist' : 'nenhuma',
        'motivo' => $payload['playlist']
            ? 'sem campanha aplicável; playlist de destino (todos)'
            : 'nenhuma campanha ou playlist aplicável'];
    return tvAnexarLayoutClima($payload, $conn, $p, $config,
        tvResolverLayout($conn, $p, $disp, null), $disp);
}

/** Resumo do que vale agora para o dispositivo (admin/relatórios). */
function tvResumoAtualDispositivo(mysqli|PmBaseDb $conn, string $p, array $config, array $disp): array {
    $r = tvResolverConteudoDispositivo($conn, $p, $config, $disp);
    return [
        'fonte' => $r['fonte'],
        'campanha_id' => $r['campanha']['id'] ?? null,
        'campanha_nome' => $r['campanha']['nome'] ?? null,
        'playlist_nome' => $r['playlist']['nome'] ?? null,
        'nivel' => $r['resolucao']['nivel'] ?? $r['fonte'],
        'motivo' => $r['resolucao']['motivo'] ?? '',
    ];
}

/** Dispositivo com nomes de grupo/playlist/campanha (admin). */
function tvDispositivoCompleto(mysqli|PmBaseDb $conn, string $p, int $id): ?array {
    return pdvDbOne($conn, "SELECT d.*, g.nome AS grupo_nome,
            pl.nome AS playlist_nome, c.nome AS campanha_nome,
            lay.nome AS layout_nome
        FROM `{$p}tv_dispositivos` d
        LEFT JOIN `{$p}tv_grupos` g ON g.id = d.grupo_id
        LEFT JOIN `{$p}tv_playlists` pl ON pl.id = d.playlist_id
        LEFT JOIN `{$p}tv_campanhas` c ON c.id = d.campanha_id
        LEFT JOIN `{$p}tv_layouts` lay ON lay.id = d.layout_id
        WHERE d.id = ?", [$id]);
}

/* ---------------------------------------------------------------------
 * Associação simples da TV (refação): a TV abre a URL básica (/tv)
 * sem cadastro prévio e o Painel emite uma associação PENDENTE com
 * código de 6 dígitos (manual: admin clica Inserir e preenche
 * nome/grupo/tipo/código) + token de QR (auto-associação: o QR
 * abre o admin já com ?associar=<qr_token> e o admin confirma com
 * padrões editáveis). Uso único, expiração de 10 min, segredos só
 * como SHA-256. A TV consulta tv/associacao/status com o próprio
 * token (tva1.<instalação>.<segredo>); associada, recebe o token
 * de sessão tv1.<instalação>.<mesmo segredo> — o Painel grava só o
 * hash dele no dispositivo na primeira entrega, dentro da janela
 * de entrega (10 min após associar), sem guardar token em texto.
 * PIN/código/QR antigos por dispositivo (tv/vincular) seguem
 * valendo para dispositivos já cadastrados.
 * ------------------------------------------------------------------- */


/** Identificador do aparelho normalizado (fingerprint tv-/srv-/dev-). */
function tvFingerprintNormalizar($valor): string {
    return mb_substr(preg_replace('/[^A-Za-z0-9\-_]/', '',
        (string)($valor ?? '')) ?? '', 0, 128);
}

/** Identificador derivado no servidor (IP+UA), forma srv- legada. */
function tvFingerprintServidor(?string $ip, ?string $ua): string {
    $ip = trim((string)$ip);
    if ($ip === '') return '';
    return 'srv-' . substr(hash('sha256', $ip . '|' . (string)$ua), 0, 40);
}

/**
 * Dispositivo já cadastrado p/ qualquer um destes identificadores
 * (principal ou alternativo). É a trava de unicidade do aparelho:
 * reassociar reaproveita este cadastro, nunca cria outro.
 */
function tvDispositivoPorIdentificadores(mysqli|PmBaseDb $conn, string $p,
        array $identificadores, ?int $excetoId = null): ?array {
    $ids = array_values(array_unique(array_filter(array_map(
        'tvFingerprintNormalizar', $identificadores))));
    if (!$ids) return null;
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT * FROM `{$p}tv_dispositivos`
        WHERE (fingerprint IN ({$ph}) OR fingerprint_alt IN ({$ph}))";
    $params = array_merge($ids, $ids);
    if ($excetoId) { $sql .= ' AND id <> ?'; $params[] = $excetoId; }
    $sql .= " ORDER BY ativo DESC, (token_hash IS NOT NULL) DESC,
        COALESCE(ultimo_heartbeat_em, ultimo_acesso_em, created_at) DESC, id ASC
        LIMIT 1";
    try { return pdvDbOne($conn, $sql, $params); }
    catch (Throwable $e) { return null; } // base sem fingerprint_alt ainda
}

/**
 * Mescla cadastros duplicados do mesmo aparelho no $keeperId:
 * move vínculos/histórico, completa campos vazios do principal e
 * apaga os duplicados. Nunca apaga histórico (exibições/acessos).
 */
function tvDispositivoMesclar(mysqli|PmBaseDb $conn, string $p,
        int $keeperId, array $dupIds): void {
    $keeper = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?",
        [$keeperId]);
    if (!$keeper) return;
    foreach (array_unique(array_map('intval', $dupIds)) as $dupId) {
        if ($dupId <= 0 || $dupId === $keeperId) continue;
        $dup = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?",
            [$dupId]);
        if (!$dup) continue;
        // Completa o principal com o que ele não tem (não sobrescreve).
        $sets = []; $params = [];
        foreach (['local', 'grupo_id', 'playlist_id', 'campanha_id', 'layout_id',
                  'pin_hash', 'token_hash', 'token_criado_em', 'fingerprint',
                  'fingerprint_alt', 'ultimo_ip', 'user_agent'] as $col) {
            if (empty($keeper[$col]) && !empty($dup[$col])) {
                $sets[] = "`{$col}` = ?"; $params[] = $dup[$col];
                $keeper[$col] = $dup[$col];
            }
        }
        if ($sets) {
            $params[] = $keeperId;
            // Identificador do duplicado pode colidir no índice único
            // enquanto ele existe: limpa o duplicado antes de gravar.
            pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos`
                SET fingerprint = NULL, fingerprint_alt = NULL WHERE id = ?",
                [$dupId]);
            pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET "
                . implode(', ', $sets) . ' WHERE id = ?', $params);
        }
        pdvDbExec($conn, "INSERT IGNORE INTO `{$p}tv_campanha_dispositivos`
            (campanha_id, dispositivo_id)
            SELECT campanha_id, ? FROM `{$p}tv_campanha_dispositivos`
            WHERE dispositivo_id = ?", [$keeperId, $dupId]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_dispositivos`
            WHERE dispositivo_id = ?", [$dupId]);
        foreach (['tv_associacoes', 'tv_exibicoes', 'tv_acessos'] as $tab) {
            try {
                pdvDbExec($conn, "UPDATE `{$p}{$tab}` SET dispositivo_id = ?
                    WHERE dispositivo_id = ?", [$keeperId, $dupId]);
            } catch (Throwable $e) { }
        }
        // Comunicação (se a tabela já existe nesta base).
        try {
            pdvDbExec($conn, "DELETE e FROM `{$p}comunicacao_entregas` e
                JOIN `{$p}comunicacao_entregas` k
                  ON k.mensagem_id = e.mensagem_id AND k.dispositivo_id = ?
                WHERE e.dispositivo_id = ?", [$keeperId, $dupId]);
            pdvDbExec($conn, "UPDATE `{$p}comunicacao_entregas`
                SET dispositivo_id = ?, destino_chave = ?
                WHERE dispositivo_id = ?",
                [$keeperId, 'tv:dispositivo:' . $keeperId, $dupId]);
            pdvDbExec($conn, "UPDATE `{$p}comunicacao_mensagens`
                SET destino_id = ? WHERE destino_tipo = 'dispositivo'
                AND destino_id = ?", [$keeperId, $dupId]);
        } catch (Throwable $e) { }
        pdvDbExec($conn, "DELETE FROM `{$p}tv_dispositivos` WHERE id = ?", [$dupId]);
    }
}

/**
 * Dedupe de duplicados já existentes (mesmo identificador principal
 * ou alternativo em mais de um cadastro). Principal: ativo, vinculado
 * e com presença mais recente; empate = menor ID.
 */
function tvDispositivosDeduplicar(mysqli|PmBaseDb $conn, string $p): int {
    $rows = pdvDbAll($conn, "SELECT * FROM `{$p}tv_dispositivos`
        WHERE (fingerprint IS NOT NULL AND fingerprint <> '')
           OR (fingerprint_alt IS NOT NULL AND fingerprint_alt <> '')");
    if (count($rows) < 2) return 0;
    $pai = [];
    $achar = function (int $x) use (&$pai, &$achar): int {
        return ($pai[$x] ?? $x) === $x ? $x : ($pai[$x] = $achar($pai[$x]));
    };
    $porIdent = [];
    foreach ($rows as $r) {
        $id = (int)$r['id']; $pai[$id] = $id;
        foreach (['fingerprint', 'fingerprint_alt'] as $col) {
            $v = tvFingerprintNormalizar($r[$col] ?? '');
            if ($v === '') continue;
            if (isset($porIdent[$v])) {
                $pai[$achar($id)] = $achar($porIdent[$v]);
            } else $porIdent[$v] = $id;
        }
    }
    $grupos = [];
    foreach ($rows as $r) $grupos[$achar((int)$r['id'])][] = $r;
    $mesclados = 0;
    foreach ($grupos as $grupo) {
        if (count($grupo) < 2) continue;
        usort($grupo, function ($a, $b) {
            $ka = [!empty($a['ativo']), !empty($a['token_hash']),
                (string)($a['ultimo_heartbeat_em'] ?? $a['ultimo_acesso_em'] ?? '')];
            $kb = [!empty($b['ativo']), !empty($b['token_hash']),
                (string)($b['ultimo_heartbeat_em'] ?? $b['ultimo_acesso_em'] ?? '')];
            return $kb <=> $ka ?: (int)$a['id'] <=> (int)$b['id'];
        });
        $keeperId = (int)$grupo[0]['id'];
        $dups = array_map(fn($r) => (int)$r['id'], array_slice($grupo, 1));
        tvDispositivoMesclar($conn, $p, $keeperId, $dups);
        $mesclados += count($dups);
    }
    return $mesclados;
}

/**
 * Grava o(s) identificador(es) no dispositivo sem duplicar: se outro
 * cadastro já tem o mesmo identificador, ele é o mesmo aparelho e é
 * mesclado neste. $principal vence; $alternativo (srv-) só entra se
 * livre ou já deste dispositivo (IP+UA pode repetir em TVs iguais).
 */
function tvDispositivoIdentificadorGravar(mysqli|PmBaseDb $conn, string $p,
        int $dispId, string $principal, string $alternativo = ''): void {
    $principal = tvFingerprintNormalizar($principal);
    $alternativo = tvFingerprintNormalizar($alternativo);
    if ($alternativo === $principal) $alternativo = '';
    if ($principal !== '') {
        $outro = tvDispositivoPorIdentificadores($conn, $p, [$principal], $dispId);
        if ($outro) tvDispositivoMesclar($conn, $p, $dispId, [(int)$outro['id']]);
    }
    $disp = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?",
        [$dispId]);
    if (!$disp) return;
    $atual = tvFingerprintNormalizar($disp['fingerprint'] ?? '');
    $altAtual = tvFingerprintNormalizar($disp['fingerprint_alt'] ?? '');
    // srv- (IP+UA) nunca rebaixa o identificador do aparelho:
    // ele vira o alternativo e o principal continua o mesmo.
    if (str_starts_with($principal, 'srv-') && $atual !== ''
            && !str_starts_with($atual, 'srv-')) {
        $alternativo = $principal;
        $principal = $atual;
    }
    $novo = $principal !== '' ? $principal : $atual;
    $novoAlt = '';
    foreach (array_filter([$atual, $alternativo, $altAtual]) as $candidato) {
        if ($candidato === $novo || $candidato === $novoAlt) continue;
        if ($novoAlt === ''
                && !tvDispositivoPorIdentificadores($conn, $p, [$candidato], $dispId)) {
            $novoAlt = $candidato;
        }
    }
    if ($novo !== $atual || $novoAlt !== $altAtual) {
        pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos`
            SET fingerprint = ?, fingerprint_alt = ? WHERE id = ?",
            [$novo !== '' ? $novo : null, $novoAlt !== '' ? $novoAlt : null, $dispId]);
    }
}

function tvAssociacaoExpiraSegundos(): int { return 600; }

/** Marca pendentes vencidas como expiradas (limpeza oportunista). */
function tvAssociacaoLimparExpiradas(mysqli|PmBaseDb $conn, string $p): void {
    try {
        pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET status = 'expirada'
            WHERE status = 'pendente' AND expira_em < NOW()");
    } catch (Throwable $e) { /* limpeza nunca derruba a rota */ }
}

/** Erro amigável de associação: [status, {code, message}]. */
function tvAssociacaoErro(string $code, string $msg, int $status): array {
    return [$status, ['code' => $code, 'message' => $msg]];
}

/**
 * Valida nome/grupo/tipo do Inserir (manual exige os três; QR aceita
 * padrões: tipo tv, grupo padrão do tipo, nome gerado do código do
 * dispositivo). Devolve [erro|null, nome, grupoId, tipo].
 */
function tvAssociacaoValidarDestino(mysqli|PmBaseDb $conn, string $p,
        array $config, array $body, bool $manual): array {
    tvGarantirPadroes($conn, $p, $config);
    $tipo = strtolower(trim((string)($body['tipo'] ?? 'tv')));
    if (!in_array($tipo, ['tv', 'pdv'], true)) {
        return [tvAssociacaoErro('VALIDATION',
            'Tipo inválido: escolha TV ou PDV.', 422), '', null, 'tv'];
    }
    $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 180);
    if ($manual && $nome === '') {
        return [tvAssociacaoErro('VALIDATION',
            'Informe o nome do dispositivo (ex.: TV da vitrine).', 422), '', null, $tipo];
    }
    $grupoId = isset($body['grupo_id']) && (int)$body['grupo_id'] > 0
        ? (int)$body['grupo_id'] : null;
    // Grupo vazio = grupo padrão do tipo (o select do Inserir nasce
    // em "Sem grupo (grupo padrão)"); escolher grupo é opcional.
    if ($grupoId) {
        $grupo = pdvDbOne($conn, "SELECT * FROM `{$p}tv_grupos` WHERE id = ?", [$grupoId]);
        if (!$grupo) {
            return [tvAssociacaoErro('VALIDATION',
                'Grupo escolhido não encontrado. Atualize a tela e escolha outro grupo.', 422),
                $nome, null, $tipo];
        }
        if (empty($grupo['ativo'])) {
            return [tvAssociacaoErro('VALIDATION',
                'O grupo escolhido está inativo. Ative o grupo ou escolha outro.', 422),
                $nome, null, $tipo];
        }
        $grupoTipo = in_array(($grupo['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
            ? (string)$grupo['tipo'] : 'tv';
        if ($grupoTipo !== $tipo) {
            return [tvAssociacaoErro('VALIDATION',
                'O grupo escolhido é do tipo ' . strtoupper($grupoTipo)
                . ' e o dispositivo é ' . strtoupper($tipo)
                . '. Escolha um grupo do mesmo tipo.', 422), $nome, null, $tipo];
        }
    } else {
        // QR/auto: grupo padrão do tipo (o "Grupo padrão" automático
        // vence; sem grupo do tipo, dispositivo nasce sem grupo).
        $grupo = pdvDbOne($conn, "SELECT id FROM `{$p}tv_grupos`
            WHERE ativo = 1 AND tipo = ?
            ORDER BY (nome = 'Grupo padrão') DESC, id LIMIT 1", [$tipo]);
        $grupoId = $grupo ? (int)$grupo['id'] : null;
    }
    return [null, $nome, $grupoId, $tipo];
}

/**
 * Consome uma associação pendente (uso único atômico via claim):
 * cria o dispositivo já na campanha padrão, com presença/fingerprint
 * da TV que pediu, e devolve [status, payload] no padrão tv/*.
 * $assoc é a linha encontrada pelo código/QR (status conferido aqui
 * de novo, com mensagens distintas p/ expirada/já usada/cancelada).
 */
function tvAssociacaoConsumir(mysqli|PmBaseDb $conn, string $p, array $config,
        int $instId, array $assoc, string $via, string $nome, ?int $grupoId,
        string $tipo, string $local, int $usuarioId, string $usuarioNome): array {
    $statusAssoc = (string)($assoc['status'] ?? '');
    if ($statusAssoc === 'associada') {
        return tvAssociacaoErro('TV_ASSOCIACAO_JA_UTILIZADA',
            'Este código já foi usado para associar um dispositivo. '
            . 'Se a TV não entrou, atualize a página dela para gerar um código novo.', 409);
    }
    if ($statusAssoc === 'cancelada') {
        return tvAssociacaoErro('TV_ASSOCIACAO_CANCELADA',
            'Esta associação foi cancelada. Atualize a página da TV para gerar um código novo.', 409);
    }
    if ($statusAssoc !== 'pendente'
            || strtotime((string)$assoc['expira_em']) < time()) {
        if ($statusAssoc === 'pendente') {
            pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET status = 'expirada'
                WHERE id = ? AND status = 'pendente'", [(int)$assoc['id']]);
        }
        return tvAssociacaoErro('TV_ASSOCIACAO_EXPIRADA',
            'Código expirado. Atualize a página da TV para gerar um código novo e tente de novo.', 410);
    }
    // Claim atômico: só quem grava o claim consome (uso único mesmo
    // com dois admins clicando ao mesmo tempo).
    $claim = bin2hex(random_bytes(16));
    pdvDbExec($conn, "UPDATE `{$p}tv_associacoes`
        SET status = 'associada', claim_token = ?, via = ?,
            associada_em = NOW(), associada_por = ?, associada_por_nome = ?,
            expira_em = DATE_ADD(NOW(), INTERVAL ? SECOND)
        WHERE id = ? AND status = 'pendente' AND expira_em >= NOW()",
        [$claim, $via, $usuarioId ?: null,
         $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 120) : null,
         tvAssociacaoExpiraSegundos(), (int)$assoc['id']]);
    $dono = pdvDbOne($conn, "SELECT id FROM `{$p}tv_associacoes`
        WHERE id = ? AND claim_token = ?", [(int)$assoc['id'], $claim]);
    if (!$dono) {
        return tvAssociacaoErro('TV_ASSOCIACAO_JA_UTILIZADA',
            'Este código acabou de ser usado. Se a TV não entrou, '
            . 'atualize a página dela para gerar um código novo.', 409);
    }
    $reaproveitado = false;
    try {
        // Mesmo aparelho reassociando: reaproveita o cadastro que já
        // tem o identificador (principal ou srv- IP+UA), sem duplicar.
        $identAssoc = tvFingerprintNormalizar($assoc['fingerprint'] ?? '');
        $identSrv = tvFingerprintServidor($assoc['ip'] ?? null,
            $assoc['user_agent'] ?? null);
        // srv- (IP+UA) só identifica sozinho: com identificador do
        // aparelho presente, ele é só alternativo (TVs iguais na
        // mesma rede têm o mesmo srv- e são aparelhos distintos).
        $existente = tvDispositivoPorIdentificadores($conn, $p,
            ($identAssoc === '' || str_starts_with($identAssoc, 'srv-'))
                ? [$identAssoc, $identSrv] : [$identAssoc]);
        if ($existente) {
            $reaproveitado = true;
            $dispId = (int)$existente['id'];
            $codigoDisp = (string)$existente['codigo'];
            if ($nome === '') $nome = (string)$existente['nome'];
            $campanhaId = !empty($existente['campanha_id'])
                ? (int)$existente['campanha_id']
                : tvCampanhaPadraoId($conn, $p, $config);
            pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos`
                SET nome = ?, local = COALESCE(NULLIF(?, ''), local),
                    grupo_id = ?, campanha_id = ?, ativo = 1, tipo = ?,
                    ultimo_ip = ?, user_agent = ?,
                    ultimo_acesso_em = NOW(), ultimo_heartbeat_em = NOW()
                WHERE id = ?",
                [$nome, $local, $grupoId, $campanhaId, $tipo,
                 !empty($assoc['ip']) ? (string)$assoc['ip'] : ($existente['ultimo_ip'] ?? null),
                 !empty($assoc['user_agent']) ? (string)$assoc['user_agent'] : ($existente['user_agent'] ?? null),
                 $dispId]);
            tvDispositivoIdentificadorGravar($conn, $p, $dispId,
                $identAssoc, $identSrv);
            pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET dispositivo_id = ?
                WHERE id = ?", [$dispId, (int)$assoc['id']]);
        } else {
        $codigoDisp = '';
        for ($tentativa = 0; $tentativa < 10; $tentativa++) {
            $candidato = tvCodigoPublico($instId);
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_dispositivos` WHERE codigo = ?",
                    [$candidato])) { $codigoDisp = $candidato; break; }
        }
        if ($codigoDisp === '') {
            throw new RuntimeException('Não foi possível gerar o código do dispositivo.');
        }
        if ($nome === '') {
            $nome = ($tipo === 'pdv' ? 'PDV ' : 'TV ')
                . substr($codigoDisp, strrpos($codigoDisp, '-') + 1);
        }
        $campanhaId = tvCampanhaPadraoId($conn, $p, $config);
        $dispId = pdvDbExec($conn, "INSERT INTO `{$p}tv_dispositivos`
            (codigo, nome, local, grupo_id, playlist_id, campanha_id, ativo,
             layout_id, tipo, fingerprint, ultimo_ip, user_agent,
             ultimo_acesso_em, ultimo_heartbeat_em,
             geo_lat, geo_lon, geo_status, geo_em,
             criado_por, criado_por_nome)
            VALUES (?, ?, ?, ?, NULL, ?, 1, NULL, ?, ?, ?, ?, NOW(), NOW(),
                    ?, ?, ?, NOW(), ?, ?)",
            [$codigoDisp, $nome, $local !== '' ? $local : null, $grupoId,
             $campanhaId, $tipo,
             !empty($assoc['fingerprint']) ? (string)$assoc['fingerprint'] : null,
             !empty($assoc['ip']) ? (string)$assoc['ip'] : null,
             !empty($assoc['user_agent']) ? (string)$assoc['user_agent'] : null,
             $assoc['geo_lat'] ?? null, $assoc['geo_lon'] ?? null,
             $assoc['geo_status'] ?? null,
             $usuarioId ?: null,
             $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 120) : null]);
        if ($identSrv !== '' && $identSrv !== $identAssoc) {
            tvDispositivoIdentificadorGravar($conn, $p, $dispId,
                $identAssoc, $identSrv);
        }
        pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET dispositivo_id = ?
            WHERE id = ?", [$dispId, (int)$assoc['id']]);
        }
    } catch (Throwable $e) {
        // Falha ao criar: devolve a associação p/ pendente (o código
        // da tela continua valendo até expirar) e erro amigável.
        pdvDbExec($conn, "UPDATE `{$p}tv_associacoes`
            SET status = 'pendente', claim_token = NULL, via = NULL,
                associada_em = NULL, expira_em = ?
            WHERE id = ? AND claim_token = ?",
            [(string)$assoc['expira_em'], (int)$assoc['id'], $claim]);
        return tvAssociacaoErro('TV_ASSOCIACAO_FALHA',
            'Não foi possível associar agora: ' . $e->getMessage()
            . ' Tente de novo com o mesmo código.', 500);
    }
    tvRegistrarAcesso($conn, $p, $dispId, 'associacao_' . $via,
        !empty($assoc['ip']) ? (string)$assoc['ip'] : null,
        !empty($assoc['user_agent']) ? (string)$assoc['user_agent'] : null, null,
        'Dispositivo associado via ' . ($via === 'qr' ? 'QR (auto-associação)' : 'código de 6 dígitos')
        . ' por ' . ($usuarioNome ?: 'admin'));
    $disp = tvDispositivoCompleto($conn, $p, $dispId);
    $norm = tvDispositivoNormalizar($disp);
    $norm['campanha_atual'] = tvResumoAtualDispositivo($conn, $p, $config, $disp);
    return [$reaproveitado ? 200 : 201, [
        'dispositivo' => $norm,
        'reaproveitado' => $reaproveitado,
        'associacao' => ['id' => (int)$assoc['id'], 'via' => $via,
            'status' => 'associada'],
        'mensagem' => $reaproveitado
            ? 'Este aparelho já estava cadastrado como "' . $nome
                . '" (ID ' . $dispId . '); cadastro reaproveitado, sem duplicar.'
            : 'Dispositivo "' . $nome . '" associado. '
                . 'A TV entra sozinha na campanha padrão em alguns segundos.',
    ]];
}


/**
 * Onde cada mídia da biblioteca é usada (url => lista de usos):
 * itens de playlist/campanha, fundos, blocos de layout e imagem
 * padrão. Mídia sem uso = órfã (pode limpar sem quebrar a tela).
 */
function tvMidiaUsos($conn, string $p, array $config): array {
    $usos = [];
    $add = function (?string $url, string $onde) use (&$usos) {
        $url = trim((string)$url);
        if ($url !== '') $usos[$url][] = $onde;
    };
    foreach (pdvDbAll($conn, "SELECT i.titulo, i.midia_url, pl.nome AS playlist
            FROM `{$p}tv_itens` i LEFT JOIN `{$p}tv_playlists` pl ON pl.id = i.playlist_id
            WHERE i.midia_url IS NOT NULL AND i.midia_url <> ''") as $r) {
        $add($r['midia_url'], 'Playlist "' . ($r['playlist'] ?? '?') . '" · item "' . ($r['titulo'] ?? '') . '"');
    }
    foreach (pdvDbAll($conn, "SELECT ci.titulo, ci.midia_url, c.nome AS campanha
            FROM `{$p}tv_campanha_itens` ci LEFT JOIN `{$p}tv_campanhas` c ON c.id = ci.campanha_id
            WHERE ci.midia_url IS NOT NULL AND ci.midia_url <> ''") as $r) {
        $add($r['midia_url'], 'Campanha "' . ($r['campanha'] ?? '?') . '" · item "' . ($r['titulo'] ?? '') . '"');
    }
    foreach (pdvDbAll($conn, "SELECT nome, fundo_imagem_url FROM `{$p}tv_campanhas`
            WHERE fundo_imagem_url IS NOT NULL AND fundo_imagem_url <> ''") as $r) {
        $add($r['fundo_imagem_url'], 'Fundo da campanha "' . ($r['nome'] ?? '') . '"');
    }
    foreach (pdvDbAll($conn, "SELECT nome, fundo_imagem_url FROM `{$p}tv_playlists`
            WHERE fundo_imagem_url IS NOT NULL AND fundo_imagem_url <> ''") as $r) {
        $add($r['fundo_imagem_url'], 'Fundo da playlist "' . ($r['nome'] ?? '') . '"');
    }
    foreach (pdvDbAll($conn, "SELECT nome, blocos_json FROM `{$p}tv_layouts`") as $r) {
        $blocos = json_decode((string)($r['blocos_json'] ?? ''), true);
        foreach (is_array($blocos) ? $blocos : [] as $b) {
            if (is_array($b) && !empty($b['midia_url'])) {
                $add((string)$b['midia_url'], 'Layout "' . ($r['nome'] ?? '') . '"');
            }
        }
    }
    $add((string)($config['imagem_padrao_url'] ?? ''), 'Imagem padrão');
    return $usos;
}

/**
 * Confere se a mídia responde: arquivo local existe na base; URL
 * externa recebe HEAD (GET leve se HEAD recusado), timeout curto e
 * sem seguir para rede interna (anti-SSRF). Retorna ok + detalhe.
 */
function tvMidiaConferir(string $url, string $rootReal): array {
    if (str_starts_with($url, 'uploads/pm-tv/')) {
        $arquivo = basename($url);
        $caminho = $rootReal !== '' ? $rootReal . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'pm-tv' . DIRECTORY_SEPARATOR . $arquivo : '';
        $ok = $caminho !== '' && is_file($caminho);
        return ['ok' => $ok, 'detalhe' => $ok ? 'Arquivo na base.' : 'Arquivo não encontrado na base.'];
    }
    if (!preg_match('#^https?://#i', $url)) {
        return ['ok' => false, 'detalhe' => 'URL não reconhecida.'];
    }
    $host = (string)parse_url($url, PHP_URL_HOST);
    $ips = $host !== '' ? (gethostbynamel($host) ?: []) : [];
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['ok' => false, 'detalhe' => 'Host resolve para rede interna; conferência recusada.'];
        }
    }
    if ($ips === [] && !filter_var($host, FILTER_VALIDATE_IP)) {
        return ['ok' => false, 'detalhe' => 'Domínio não resolve (DNS).'];
    }
    foreach (['HEAD', 'GET'] as $metodo) {
        $ctx = stream_context_create(['http' => ['method' => $metodo, 'timeout' => 5,
            'ignore_errors' => true, 'follow_location' => 1, 'max_redirects' => 3,
            'header' => "User-Agent: PainelMaster-TV/1.0\r\nRange: bytes=0-0\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $resposta = @file_get_contents($url, false, $ctx, 0, 1);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $status = (int)$m[1];
        }
        if ($status >= 200 && $status < 400) {
            return ['ok' => true, 'detalhe' => 'Respondeu HTTP ' . $status . '.'];
        }
        if ($status > 0 && $metodo === 'GET') {
            return ['ok' => false, 'detalhe' => 'Respondeu HTTP ' . $status . '.'];
        }
    }
    return ['ok' => false, 'detalhe' => 'Sem resposta (timeout ou conexão recusada).'];
}

/**
 * Despacho tv/* autenticado por chave de módulo (admin + consumo
 * PDV). Rotas públicas só-TV ficam em moduleApiTvPublica().
 */
function moduleApiTv(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    // Biblioteca de mídia única (1.7.0m): midia/listar é a mesma
    // biblioteca da TV, p/ PDV/etiquetas/entregas só escolherem.
    if ($route === 'midia/listar') $route = 'tv/midia/biblioteca';
    if (!str_starts_with($route, 'tv/')) return null;
    $metodos = [
        'tv/estado' => ['GET'], 'tv/playlist/salvar' => ['POST'],
        'tv/playlist/excluir' => ['POST'], 'tv/item/salvar' => ['POST'],
        'tv/item/excluir' => ['POST'], 'tv/terminal' => ['GET'],
        'tv/exibicao' => ['POST'], 'tv/relatorios' => ['GET'],
        'tv/midia/upload' => ['POST'], 'tv/config' => ['GET'],
        'tv/campanha/salvar' => ['POST'], 'tv/campanha/excluir' => ['POST'],
        'tv/campanha/item/salvar' => ['POST'], 'tv/campanha/item/excluir' => ['POST'],
        'tv/grupo/salvar' => ['POST'], 'tv/grupo/excluir' => ['POST'],
        'tv/dispositivo/salvar' => ['POST'], 'tv/dispositivo/excluir' => ['POST'],
        'tv/dispositivo/pin' => ['POST'], 'tv/dispositivo/vinculo' => ['POST'],
        'tv/dispositivo/revogar' => ['POST'],
        'tv/previa' => ['GET'], 'tv/midia/biblioteca' => ['GET'],
        'tv/midia/url' => ['POST'], 'tv/midia/padrao' => ['POST'],
        'tv/midia/excluir' => ['POST'], 'tv/midia/renomear' => ['POST'],
        'tv/midia/conferir' => ['POST'], 'tv/midia/limpar_orfas' => ['POST'],
        'tv/layout/salvar' => ['POST'], 'tv/layout/excluir' => ['POST'],
        'tv/layout/aplicar' => ['POST'], 'tv/clima' => ['GET'],
        // Associação simples: iniciar/status são da TV sem cadastro
        // (controller público repassa com a chave do módulo server-
        // side; sem usuario_admin); inserir/associar_qr são do admin.
        'tv/associacao/iniciar' => ['POST'],
        'tv/associacao/status' => ['POST'],
        'tv/dispositivo/associar' => ['POST'],
        'tv/dispositivo/associar_codigo' => ['POST'],
        'tv/dispositivo/associar_qr' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de TV Corporativa não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $slug = (string)($ctx['module_slug'] ?? '');
    $rotaConsumo = in_array($route, ['tv/terminal', 'tv/exibicao', 'tv/clima'], true);
    $rotaMidia = $route === 'tv/midia/biblioteca'
        && in_array($slug, ['mapos-pdv', 'mapos-etiquetas', 'mapos-entregas'], true);
    if ($slug !== 'mapos-tv-corporativa' && !($rotaConsumo && $slug === 'mapos-pdv') && !$rotaMidia) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'TV Corporativa só responde à chave do módulo mapos-tv-corporativa (tv/terminal e tv/exibicao também à do PDV).']];
    }
    // Administração: exige admin quando declarado (a tela na base já
    // exige pmTvAdmin; o controller sempre declara da sessão).
    $usuarioAdmin = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
    $rotaAssociacaoTv = in_array($route,
        ['tv/associacao/iniciar', 'tv/associacao/status'], true);
    if (!$rotaConsumo && !$rotaAssociacaoTv && (isset($body['usuario_admin']) || isset($query['usuario_admin'])) && !$usuarioAdmin) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Administrar a TV Corporativa exige administrador da base (usuario_admin).']];
    }

    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)$ctx['installation_id'];
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $config = tvConfig($db, $inst);
    if ($route === 'tv/config') {
        return [200, ['config' => $config,
            'modulo_versao' => (string)($ctx['installed_version'] ?? $ctx['module_version'] ?? '')]];
    }

    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    ensureTvSchema($conn, $p);
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioNome = trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? ''));
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $bool = fn($v, bool $padrao) => $v === null ? $padrao
        : (is_bool($v) ? $v : !in_array(strtolower((string)$v), ['0', 'false', 'nao', 'não', ''], true));
    // layout_id (v1.4.0): presente no corpo = define (null limpa);
    // ausente = mantém o atual (cliente antigo não apaga o layout).
    $layoutIdBody = function (string $tabela, int $id) use ($conn, $p, $body) {
        if (!array_key_exists('layout_id', $body)) {
            if ($id > 0) {
                $atual = pdvDbOne($conn, "SELECT layout_id FROM `{$p}{$tabela}` WHERE id = ?", [$id]);
                return [null, $atual && $atual['layout_id'] !== null ? (int)$atual['layout_id'] : null];
            }
            return [null, null];
        }
        $layoutId = isset($body['layout_id']) && (int)$body['layout_id'] > 0
            ? (int)$body['layout_id'] : null;
        if ($layoutId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_layouts` WHERE id = ?", [$layoutId])) {
            return ['Layout não encontrado.', null];
        }
        return [null, $layoutId];
    };
    // tipo (tv|pdv, comunicação): presente no corpo = define;
    // ausente = mantém o atual (cliente antigo não muda o tipo).
    $tipoBody = function (string $tabela, int $id) use ($conn, $p, $body, $err) {
        if (!array_key_exists('tipo', $body)) {
            if ($id > 0) {
                $atual = pdvDbOne($conn, "SELECT tipo FROM `{$p}{$tabela}` WHERE id = ?", [$id]);
                $tipo = (string)($atual['tipo'] ?? 'tv');
                return [null, in_array($tipo, ['tv', 'pdv'], true) ? $tipo : 'tv'];
            }
            return [null, 'tv'];
        }
        $tipo = (string)$body['tipo'];
        if (!in_array($tipo, ['tv', 'pdv'], true)) {
            return [$err('Tipo inválido (use tv ou pdv).'), null];
        }
        return [null, $tipo];
    };

    try {
    switch ($route) {
    case 'tv/estado': {
        // v1.4.0: grupo/campanha/layout padrão se não houver nada.
        $padroesCriados = tvGarantirPadroes($conn, $p, $config);
        $playlists = [];
        foreach (pdvDbAll($conn, "SELECT * FROM `{$p}tv_playlists` ORDER BY ativa DESC, nome, id") as $row) {
            $itens = array_map('tvItemNormalizar', pdvDbAll($conn,
                "SELECT * FROM `{$p}tv_itens` WHERE playlist_id = ? ORDER BY ordem, id", [(int)$row['id']]));
            $playlists[] = tvPlaylistNormalizar($row, $itens);
        }
        $campanhas = [];
        foreach (pdvDbAll($conn, "SELECT * FROM `{$p}tv_campanhas`
                ORDER BY ativa DESC, prioridade DESC, nome, id") as $row) {
            $itens = array_map('tvCampanhaItemNormalizar', pdvDbAll($conn,
                "SELECT * FROM `{$p}tv_campanha_itens` WHERE campanha_id = ? ORDER BY ordem, id",
                [(int)$row['id']]));
            $dispIds = array_map(fn($r) => (int)$r['dispositivo_id'], pdvDbAll($conn,
                "SELECT dispositivo_id FROM `{$p}tv_campanha_dispositivos` WHERE campanha_id = ?",
                [(int)$row['id']]));
            $grupoIds = array_map(fn($r) => (int)$r['grupo_id'], pdvDbAll($conn,
                "SELECT grupo_id FROM `{$p}tv_campanha_grupos` WHERE campanha_id = ?",
                [(int)$row['id']]));
            $campanhas[] = tvCampanhaNormalizar($row, $itens, $dispIds, $grupoIds);
        }
        $grupos = array_map('tvGrupoNormalizar', pdvDbAll($conn,
            "SELECT g.*, (SELECT COUNT(*) FROM `{$p}tv_dispositivos` d
                           WHERE d.grupo_id = g.id) AS dispositivos
             FROM `{$p}tv_grupos` g ORDER BY g.ativo DESC, g.nome, g.id"));
        $dispositivos = [];
        foreach (pdvDbAll($conn,
            "SELECT d.*, g.nome AS grupo_nome, pl.nome AS playlist_nome,
                    c.nome AS campanha_nome, lay.nome AS layout_nome
             FROM `{$p}tv_dispositivos` d
             LEFT JOIN `{$p}tv_grupos` g ON g.id = d.grupo_id
             LEFT JOIN `{$p}tv_playlists` pl ON pl.id = d.playlist_id
             LEFT JOIN `{$p}tv_campanhas` c ON c.id = d.campanha_id
             LEFT JOIN `{$p}tv_layouts` lay ON lay.id = d.layout_id
             ORDER BY d.ativo DESC, d.nome, d.id") as $dispRow) {
            $norm = tvDispositivoNormalizar($dispRow);
            $norm['campanha_atual'] = tvResumoAtualDispositivo($conn, $p, $config, $dispRow);
            $dispositivos[] = $norm;
        }
        $layouts = array_map('tvLayoutNormalizar', pdvDbAll($conn,
            "SELECT l.*,
                (SELECT COUNT(*) FROM `{$p}tv_dispositivos` d WHERE d.layout_id = l.id) AS aplicado_dispositivos,
                (SELECT COUNT(*) FROM `{$p}tv_grupos` g WHERE g.layout_id = l.id) AS aplicado_grupos,
                (SELECT COUNT(*) FROM `{$p}tv_campanhas` c WHERE c.layout_id = l.id) AS aplicado_campanhas
             FROM `{$p}tv_layouts` l ORDER BY l.padrao DESC, l.ativo DESC, l.nome, l.id"));
        tvAssociacaoLimparExpiradas($conn, $p);
        $assocPendentes = array_map(fn($r) => [
            'id' => (int)$r['id'], 'status' => 'pendente',
            'expira_em' => $r['expira_em'], 'criada_em' => $r['created_at'],
            'ip' => $r['ip'] ?? null,
        ], pdvDbAll($conn, "SELECT id, expira_em, created_at, ip
            FROM `{$p}tv_associacoes`
            WHERE status = 'pendente' AND expira_em >= NOW()
            ORDER BY created_at DESC, id DESC LIMIT 20"));
        $online = count(array_filter($dispositivos, fn($d) => $d['online']));
        $tot = pdvDbOne($conn, "SELECT COUNT(*) AS exibicoes FROM `{$p}tv_exibicoes`");
        try {
            $comunicacaoEstado = comunicacaoResumoRelatorio($conn, $p);
            $comunicacaoEstado['ultimas'] = array_slice($comunicacaoEstado['ultimas'], 0, 5);
        } catch (Throwable $e) {
            $comunicacaoEstado = ['total' => 0, 'ativas' => 0, 'expiradas' => 0,
                'por_tipo' => [], 'por_acao' => [], 'ultimas' => []];
        }
        return [200, ['config' => $config, 'playlists' => $playlists,
            'comunicacao' => $comunicacaoEstado,
            'campanhas' => $campanhas, 'grupos' => $grupos,
            'dispositivos' => $dispositivos, 'layouts' => $layouts,
            'associacoes_pendentes' => $assocPendentes,
            'tipos_item' => tvTiposItem(), 'tipos_bloco' => tvTiposBloco(),
            'midia' => tvMidiaLimites(),
            'padroes_criados' => $padroesCriados,
            'resumo' => ['playlists' => count($playlists),
                'campanhas' => count($campanhas), 'grupos' => count($grupos),
                'dispositivos' => count($dispositivos),
                'dispositivos_online' => $online, 'layouts' => count($layouts),
                'associacoes_pendentes' => count($assocPendentes),
                'exibicoes' => (int)($tot['exibicoes'] ?? 0)]]];
    }
    case 'tv/playlist/salvar': {
        $id = (int)($body['id'] ?? 0);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 180);
        if ($nome === '') return $err('Informe o nome da playlist.');
        $destino = in_array(($body['destino'] ?? ''), ['todos', 'caixa', 'terminal'], true)
            ? (string)$body['destino'] : 'todos';
        $caixaId = isset($body['caixa_id']) && (int)$body['caixa_id'] > 0 ? (int)$body['caixa_id'] : null;
        $terminalId = isset($body['terminal_id']) && (int)$body['terminal_id'] > 0 ? (int)$body['terminal_id'] : null;
        if ($destino === 'caixa' && !$caixaId) return $err('Destino caixa exige caixa_id.');
        if ($destino === 'terminal' && !$terminalId) return $err('Destino terminal exige terminal_id.');
        if ($destino !== 'caixa') $caixaId = $destino === 'terminal' ? $caixaId : null;
        if ($destino !== 'terminal') $terminalId = null;
        $fundo = is_array($body['fundo'] ?? null) ? $body['fundo'] : [];
        $fundoTipo = in_array(($fundo['tipo'] ?? $body['fundo_tipo'] ?? ''), ['padrao', 'cor', 'gradiente', 'imagem'], true)
            ? (string)($fundo['tipo'] ?? $body['fundo_tipo']) : 'gradiente';
        $corBruta = $fundo['cor'] ?? $body['fundo_cor'] ?? null;
        $cor2Bruta = $fundo['cor2'] ?? $body['fundo_cor2'] ?? null;
        $imagemBruta = $fundo['imagem_url'] ?? $body['fundo_imagem_url'] ?? null;
        $cor = tvCorValida($corBruta);
        $cor2 = tvCorValida($cor2Bruta);
        $imagem = tvUrlValida($imagemBruta);
        if (trim((string)($corBruta ?? '')) !== '' && $cor === null) return $err('Cor do fundo inválida (use #rrggbb).');
        if (trim((string)($cor2Bruta ?? '')) !== '' && $cor2 === null) return $err('Segunda cor do fundo inválida (use #rrggbb).');
        if (trim((string)($imagemBruta ?? '')) !== '' && $imagem === null) return $err('URL da imagem de fundo inválida (http(s) ou uploads/pm-tv/...).');
        if ($fundoTipo === 'imagem' && $imagem === null) return $err('Fundo tipo imagem exige imagem_url (URL ou upload).');
        if ($imagem !== null && $fundoTipo !== 'imagem') $fundoTipo = 'imagem';
        $dias = tvDiasNormalizar($body['dias'] ?? null);
        if (($body['dias'] ?? null) !== null && $body['dias'] !== '' && $body['dias'] !== [] && $dias === null) {
            return $err('Dias inválidos (0=domingo a 6=sábado).');
        }
        $horaInicio = tvHoraNormalizar($body['hora_inicio'] ?? null);
        $horaFim = tvHoraNormalizar($body['hora_fim'] ?? null);
        if ($horaInicio === false || $horaFim === false) return $err('Horário inválido (use HH:MM).');
        if ($horaInicio !== null && $horaInicio === $horaFim) return $err('Hora inicial e final iguais; deixe vazio para o dia todo.');
        $ativa = $bool($body['ativa'] ?? null, true) ? 1 : 0;
        if ($id > 0) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_playlists` WHERE id = ?", [$id])) {
                return $err('Playlist não encontrada.', 404);
            }
            pdvDbExec($conn, "UPDATE `{$p}tv_playlists` SET nome = ?, ativa = ?, fundo_tipo = ?,
                fundo_cor = ?, fundo_cor2 = ?, fundo_imagem_url = ?, destino = ?, caixa_id = ?,
                terminal_id = ?, dias = ?, hora_inicio = ?, hora_fim = ? WHERE id = ?",
                [$nome, $ativa, $fundoTipo, $cor, $cor2, $imagem, $destino, $caixaId,
                 $terminalId, $dias, $horaInicio, $horaFim, $id]);
        } else {
            $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_playlists`
                (nome, ativa, fundo_tipo, fundo_cor, fundo_cor2, fundo_imagem_url, destino,
                 caixa_id, terminal_id, dias, hora_inicio, hora_fim, criado_por, criado_por_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$nome, $ativa, $fundoTipo, $cor, $cor2, $imagem, $destino, $caixaId,
                 $terminalId, $dias, $horaInicio, $horaFim,
                 $usuarioId ?: null, $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 120) : null]);
        }
        tvMidiaRegistrar($conn, $p, $imagem, 'Fundo — ' . $nome, 'url', $usuarioId, $usuarioNome);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}tv_playlists` WHERE id = ?", [$id]);
        $itens = array_map('tvItemNormalizar', pdvDbAll($conn,
            "SELECT * FROM `{$p}tv_itens` WHERE playlist_id = ? ORDER BY ordem, id", [$id]));
        return [$id && empty($body['id']) ? 201 : 200,
            ['playlist' => tvPlaylistNormalizar($row, $itens), 'config' => $config]];
    }
    case 'tv/playlist/excluir': {
        $id = (int)($body['id'] ?? 0);
        if (!$id || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_playlists` WHERE id = ?", [$id])) {
            return $err('Playlist não encontrada.', 404);
        }
        // Itens saem junto; exibições ficam como histórico (relatórios
        // mostram a playlist como excluída pelo LEFT JOIN).
        pdvDbExec($conn, "DELETE FROM `{$p}tv_itens` WHERE playlist_id = ?", [$id]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_playlists` WHERE id = ?", [$id]);
        return [200, ['excluida' => true, 'id' => $id]];
    }
    case 'tv/item/salvar': {
        $id = (int)($body['id'] ?? 0);
        $playlistId = (int)($body['playlist_id'] ?? 0);
        if (!$playlistId || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_playlists` WHERE id = ?", [$playlistId])) {
            return $err('Playlist do item não encontrada.', 404);
        }
        $tipo = (string)($body['tipo'] ?? 'texto');
        if (!in_array($tipo, tvTiposItem(), true)) return $err('Tipo de item inválido (imagem|video|texto|relogio|promocao).');
        $titulo = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 180);
        $texto = mb_substr(trim((string)($body['texto'] ?? '')), 0, 2000);
        $midiaBruta = $body['midia_url'] ?? null;
        $midia = tvUrlValida($midiaBruta);
        if (trim((string)($midiaBruta ?? '')) !== '' && $midia === null) {
            return $err('URL da mídia inválida (http(s) ou uploads/pm-tv/...).');
        }
        if (in_array($tipo, ['imagem', 'video'], true) && $midia === null) {
            return $err('Item de ' . $tipo . ' exige midia_url (URL ou upload).');
        }
        if ($tipo === 'texto' && $titulo === '' && $texto === '') return $err('Item de texto exige título ou texto.');
        if ($tipo === 'promocao' && $titulo === '' && $texto === '' && $midia === null) {
            return $err('Promoção exige título, texto ou mídia.');
        }
        $duracao = isset($body['duracao_segundos']) && (int)$body['duracao_segundos'] > 0
            ? max(3, min(3600, (int)$body['duracao_segundos'])) : $config['duracao_padrao_segundos'];
        $ordem = max(0, (int)($body['ordem'] ?? 0));
        $ativo = $bool($body['ativo'] ?? null, true) ? 1 : 0;
        $valores = [$playlistId, $tipo, $titulo !== '' ? $titulo : null,
            $texto !== '' ? $texto : null, $midia, $duracao, $ordem, $ativo];
        if ($id > 0) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_itens` WHERE id = ?", [$id])) {
                return $err('Item não encontrado.', 404);
            }
            pdvDbExec($conn, "UPDATE `{$p}tv_itens` SET playlist_id = ?, tipo = ?, titulo = ?,
                texto = ?, midia_url = ?, duracao_segundos = ?, ordem = ?, ativo = ? WHERE id = ?",
                [...$valores, $id]);
        } else {
            $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_itens`
                (playlist_id, tipo, titulo, texto, midia_url, duracao_segundos, ordem, ativo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)", $valores);
        }
        tvMidiaRegistrar($conn, $p, $midia, $titulo, 'url', $usuarioId, $usuarioNome);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}tv_itens` WHERE id = ?", [$id]);
        return [empty($body['id']) ? 201 : 200, ['item' => tvItemNormalizar($row)]];
    }
    case 'tv/item/excluir': {
        $id = (int)($body['id'] ?? 0);
        if (!$id || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_itens` WHERE id = ?", [$id])) {
            return $err('Item não encontrado.', 404);
        }
        pdvDbExec($conn, "DELETE FROM `{$p}tv_itens` WHERE id = ?", [$id]);
        return [200, ['excluido' => true, 'id' => $id]];
    }
    case 'tv/campanha/salvar': {
        // Caminho único do layout: aba Layout (editor) + layout_id na
        // campanha/grupo/dispositivo. O editor dentro da campanha
        // (layout_blocos) foi fechado; cliente antigo recebe o rumo.
        if (!empty($body['layout_blocos'])) {
            return $err('Layout se edita na aba Layout e se escolhe no campo Layout da campanha (layout_id).', 409);
        }
        $id = (int)($body['id'] ?? 0);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 180);
        if ($nome === '') return $err('Informe o nome da campanha.');
        $descricao = mb_substr(trim((string)($body['descricao'] ?? '')), 0, 500);
        $prioridade = max(-100, min(1000, (int)($body['prioridade'] ?? 0)));
        $inicio = tvDataNormalizar($body['inicio'] ?? null);
        $fim = tvDataNormalizar($body['fim'] ?? null);
        if ($inicio === false || $fim === false) return $err('Período inválido (use AAAA-MM-DD).');
        if ($inicio !== null && $fim !== null && $inicio > $fim) {
            return $err('Início da vigência depois do fim.');
        }
        [$erroFundo, $fundoVals] = tvFundoValidar($body);
        if ($erroFundo) return $err($erroFundo);
        [$erroAgenda, $agendaVals] = tvAgendaValidar($body);
        if ($erroAgenda) return $err($erroAgenda);
        $ativa = $bool($body['ativa'] ?? null, true) ? 1 : 0;
        // Site (1.7.2m): destino_site marca a campanha p/ o site
        // público. Campo ausente (tela antiga da TV) PRESERVA o que
        // está gravado — salvar pela TV não desmarca o site.
        if (array_key_exists('destino_site', $body)) {
            $destinoSite = $bool($body['destino_site'], false) ? 1 : 0;
        } elseif ($id > 0) {
            $atualCamp = pdvDbOne($conn,
                "SELECT destino_site FROM `{$p}tv_campanhas` WHERE id = ?", [$id]);
            $destinoSite = !empty($atualCamp['destino_site']) ? 1 : 0;
        } else {
            $destinoSite = 0;
        }
        $dispIds = array_values(array_unique(array_filter(array_map('intval',
            is_array($body['dispositivo_ids'] ?? null) ? $body['dispositivo_ids'] : []))));
        $grupoIds = array_values(array_unique(array_filter(array_map('intval',
            is_array($body['grupo_ids'] ?? null) ? $body['grupo_ids'] : []))));
        // Destino (v1.2.0): todos (geral) | grupo | dispositivo único.
        // Sem destino explícito (cliente antigo): infere dos vínculos.
        $destinoTipo = in_array(($body['destino_tipo'] ?? ''), ['todos', 'grupo', 'dispositivo'], true)
            ? (string)$body['destino_tipo']
            : ($dispIds ? 'dispositivo' : ($grupoIds ? 'grupo' : 'todos'));
        $destinoId = isset($body['destino_id']) && (int)$body['destino_id'] > 0
            ? (int)$body['destino_id'] : null;
        if ($destinoTipo === 'dispositivo') {
            $destinoId = $destinoId ?: ($dispIds[0] ?? null);
            if (!$destinoId) return $err('Selecione o dispositivo da campanha.');
            $dispIds = [$destinoId]; $grupoIds = [];
        } elseif ($destinoTipo === 'grupo') {
            $destinoId = $destinoId ?: ($grupoIds[0] ?? null);
            if (!$destinoId) return $err('Selecione o grupo da campanha.');
            $grupoIds = [$destinoId]; $dispIds = [];
        } else {
            $destinoId = null; $dispIds = []; $grupoIds = [];
        }
        foreach ($dispIds as $dispId) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_dispositivos` WHERE id = ?", [$dispId])) {
                return $err('Dispositivo vinculado não encontrado (#' . $dispId . ').', 404);
            }
        }
        foreach ($grupoIds as $grupoId) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_grupos` WHERE id = ?", [$grupoId])) {
                return $err('Grupo vinculado não encontrado (#' . $grupoId . ').', 404);
            }
        }
        [$erroLayout, $layoutId] = $layoutIdBody('tv_campanhas', $id);
        if ($erroLayout) return $err($erroLayout, 404);
        // Editor visual dentro da campanha (v1.6.4): blocos/widgets
        // arrastados salvam junto, num layout ligado a ESTA campanha.
        // Layout compartilhado com outro alvo nunca é alterado por
        // baixo: nesse caso nasce uma cópia própria da campanha.
        $layoutBlocos = $body['layout_blocos'] ?? null;
        if (is_array($layoutBlocos) && $layoutBlocos) {
            [$erroBlocos, $blocosValidados] = tvBlocosValidar($layoutBlocos);
            if ($erroBlocos) return $err($erroBlocos);
            $blocosJson = json_encode($blocosValidados, JSON_UNESCAPED_UNICODE);
            $compartilhado = false;
            if ($layoutId) {
                foreach (['tv_campanhas' => $id, 'tv_grupos' => 0,
                          'tv_dispositivos' => 0] as $tab => $excetoId) {
                    $uso = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}{$tab}`
                        WHERE layout_id = ? AND id <> ?", [$layoutId, $excetoId]);
                    if ((int)($uso['n'] ?? 0) > 0) $compartilhado = true;
                }
            }
            if ($layoutId && !$compartilhado) {
                pdvDbExec($conn, "UPDATE `{$p}tv_layouts` SET blocos_json = ?,
                    ativo = 1 WHERE id = ?", [$blocosJson, $layoutId]);
            } else {
                $layoutId = pdvDbExec($conn, "INSERT INTO `{$p}tv_layouts`
                    (nome, descricao, ativo, padrao, blocos_json,
                     criado_por, criado_por_nome)
                    VALUES (?, ?, 1, 0, ?, ?, ?)",
                    [mb_substr('Widgets — ' . $nome, 0, 180),
                     'Layout de widgets montado no editor visual da campanha.',
                     $blocosJson, $usuarioId ?: null,
                     $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 120) : null]);
            }
        }
        // Promoção (site): aceita aninhado promocao{...} ou promo_*;
        // campo ausente (tela antiga) PRESERVA o gravado, igual ao
        // destino_site. Limpar = mandar vazio/null explicitamente.
        $promoIn = is_array($body['promocao'] ?? null) ? $body['promocao'] : [];
        $promoMapa = ['produto_id' => 'promo_produto_id',
            'produto_nome' => 'promo_produto_nome', 'preco_de' => 'promo_preco_de',
            'preco_por' => 'promo_preco_por', 'desconto_pct' => 'promo_desconto_pct',
            'cupom' => 'promo_cupom', 'banner_url' => 'promo_banner_url',
            'link' => 'promo_link', 'cta' => 'promo_cta'];
        $promoRow = [];
        $promoTocou = false;
        foreach ($promoMapa as $curto => $coluna) {
            if (array_key_exists($curto, $promoIn)) {
                $promoRow[$coluna] = $promoIn[$curto]; $promoTocou = true;
            } elseif (array_key_exists($coluna, $body)) {
                $promoRow[$coluna] = $body[$coluna]; $promoTocou = true;
            }
        }
        if (!$promoTocou && $id > 0) {
            $promoRow = pdvDbOne($conn, "SELECT promo_produto_id, promo_produto_nome,
                promo_preco_de, promo_preco_por, promo_desconto_pct, promo_cupom,
                promo_banner_url, promo_link, promo_cta
                FROM `{$p}tv_campanhas` WHERE id = ?", [$id]) ?: [];
        }
        $promo = tvCampanhaPromocaoNormalizar($promoRow);
        if (($promoRow['promo_preco_de'] ?? null) !== null
            && ($promoRow['promo_preco_de'] ?? '') !== ''
            && !is_numeric($promoRow['promo_preco_de'])) {
            return $err('Preço "de" da promoção inválido.');
        }
        if (($promoRow['promo_preco_por'] ?? null) !== null
            && ($promoRow['promo_preco_por'] ?? '') !== ''
            && !is_numeric($promoRow['promo_preco_por'])) {
            return $err('Preço "por" da promoção inválido.');
        }
        $promoVals = [$promo['produto_id'],
            $promo['produto_nome'] !== '' ? $promo['produto_nome'] : null,
            $promo['preco_de'], $promo['preco_por'], $promo['desconto_pct'],
            $promo['cupom'] !== '' ? $promo['cupom'] : null,
            $promo['banner_url'] !== '' ? $promo['banner_url'] : null,
            $promo['link'] !== '' ? $promo['link'] : null,
            $promo['cta'] !== '' ? $promo['cta'] : null];
        $valores = [$nome, $descricao !== '' ? $descricao : null, $ativa, $prioridade,
            $inicio, $fim, $agendaVals[0], $agendaVals[1], $agendaVals[2],
            $fundoVals[0], $fundoVals[1], $fundoVals[2], $fundoVals[3],
            $destinoTipo, $destinoId, $layoutId, $destinoSite, ...$promoVals];
        if ($id > 0) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanhas` WHERE id = ?", [$id])) {
                return $err('Campanha não encontrada.', 404);
            }
            pdvDbExec($conn, "UPDATE `{$p}tv_campanhas` SET nome = ?, descricao = ?, ativa = ?,
                prioridade = ?, inicio = ?, fim = ?, dias = ?, hora_inicio = ?, hora_fim = ?,
                fundo_tipo = ?, fundo_cor = ?, fundo_cor2 = ?, fundo_imagem_url = ?,
                destino_tipo = ?, destino_id = ?, layout_id = ?, destino_site = ?,
                promo_produto_id = ?, promo_produto_nome = ?, promo_preco_de = ?,
                promo_preco_por = ?, promo_desconto_pct = ?, promo_cupom = ?,
                promo_banner_url = ?, promo_link = ?, promo_cta = ?
                WHERE id = ?", [...$valores, $id]);
        } else {
            $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_campanhas`
                (nome, descricao, ativa, prioridade, inicio, fim, dias, hora_inicio, hora_fim,
                 fundo_tipo, fundo_cor, fundo_cor2, fundo_imagem_url, destino_tipo, destino_id,
                 layout_id, destino_site, promo_produto_id, promo_produto_nome,
                 promo_preco_de, promo_preco_por, promo_desconto_pct, promo_cupom,
                 promo_banner_url, promo_link, promo_cta, criado_por, criado_por_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [...$valores, $usuarioId ?: null,
                 $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 120) : null]);
        }
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_dispositivos` WHERE campanha_id = ?", [$id]);
        foreach ($dispIds as $dispId) {
            pdvDbExec($conn, "INSERT INTO `{$p}tv_campanha_dispositivos`
                (campanha_id, dispositivo_id) VALUES (?, ?)", [$id, $dispId]);
        }
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_grupos` WHERE campanha_id = ?", [$id]);
        foreach ($grupoIds as $grupoId) {
            pdvDbExec($conn, "INSERT INTO `{$p}tv_campanha_grupos`
                (campanha_id, grupo_id) VALUES (?, ?)", [$id, $grupoId]);
        }
        tvMidiaRegistrar($conn, $p, $fundoVals[3] ?? null, 'Fundo — ' . $nome, 'url', $usuarioId, $usuarioNome);
        foreach (($blocosValidados ?? []) as $blocoMidia) {
            tvMidiaRegistrar($conn, $p, $blocoMidia['midia_url'] ?? null,
                (string)($blocoMidia['titulo'] ?? ''), 'url', $usuarioId, $usuarioNome);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}tv_campanhas` WHERE id = ?", [$id]);
        $itens = array_map('tvCampanhaItemNormalizar', pdvDbAll($conn,
            "SELECT * FROM `{$p}tv_campanha_itens` WHERE campanha_id = ? ORDER BY ordem, id", [$id]));
        $layoutRow = $layoutId ? pdvDbOne($conn, "SELECT * FROM `{$p}tv_layouts`
            WHERE id = ?", [$layoutId]) : null;
        return [empty($body['id']) ? 201 : 200,
            ['campanha' => tvCampanhaNormalizar($row, $itens, $dispIds, $grupoIds),
             'layout' => $layoutRow ? tvLayoutNormalizar($layoutRow) : null,
             'config' => $config]];
    }
    case 'tv/campanha/excluir': {
        $id = (int)($body['id'] ?? 0);
        if (!$id || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanhas` WHERE id = ?", [$id])) {
            return $err('Campanha não encontrada.', 404);
        }
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_itens` WHERE campanha_id = ?", [$id]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_dispositivos` WHERE campanha_id = ?", [$id]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_grupos` WHERE campanha_id = ?", [$id]);
        pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET campanha_id = NULL WHERE campanha_id = ?", [$id]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanhas` WHERE id = ?", [$id]);
        return [200, ['excluida' => true, 'id' => $id]];
    }
    case 'tv/campanha/item/salvar': {
        $id = (int)($body['id'] ?? 0);
        $campanhaId = (int)($body['campanha_id'] ?? 0);
        if (!$campanhaId || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanhas` WHERE id = ?", [$campanhaId])) {
            return $err('Campanha do item não encontrada.', 404);
        }
        [$erroItem, $itemVals] = tvItemValidar($body, $config);
        if ($erroItem) return $err($erroItem);
        if ($id > 0) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanha_itens` WHERE id = ?", [$id])) {
                return $err('Item de campanha não encontrado.', 404);
            }
            pdvDbExec($conn, "UPDATE `{$p}tv_campanha_itens` SET campanha_id = ?, tipo = ?,
                titulo = ?, texto = ?, midia_url = ?, duracao_segundos = ?, ordem = ?, ativo = ?
                WHERE id = ?", [$campanhaId, ...$itemVals, $id]);
        } else {
            $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_campanha_itens`
                (campanha_id, tipo, titulo, texto, midia_url, duracao_segundos, ordem, ativo)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)", [$campanhaId, ...$itemVals]);
        }
        tvMidiaRegistrar($conn, $p, $itemVals[3] ?? null, (string)($itemVals[1] ?? ''), 'url', $usuarioId, $usuarioNome);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}tv_campanha_itens` WHERE id = ?", [$id]);
        return [empty($body['id']) ? 201 : 200, ['item' => tvCampanhaItemNormalizar($row)]];
    }
    case 'tv/campanha/item/excluir': {
        $id = (int)($body['id'] ?? 0);
        if (!$id || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanha_itens` WHERE id = ?", [$id])) {
            return $err('Item de campanha não encontrado.', 404);
        }
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_itens` WHERE id = ?", [$id]);
        return [200, ['excluido' => true, 'id' => $id]];
    }
    case 'tv/grupo/salvar': {
        $id = (int)($body['id'] ?? 0);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 180);
        if ($nome === '') return $err('Informe o nome do grupo de dispositivos.');
        $descricao = mb_substr(trim((string)($body['descricao'] ?? '')), 0, 500);
        $ativo = $bool($body['ativo'] ?? null, true) ? 1 : 0;
        [$erroLayout, $layoutId] = $layoutIdBody('tv_grupos', $id);
        if ($erroLayout) return $err($erroLayout, 404);
        [$erroTipo, $tipoGrupo] = $tipoBody('tv_grupos', $id);
        if ($erroTipo) return $erroTipo;
        if ($id > 0) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_grupos` WHERE id = ?", [$id])) {
                return $err('Grupo não encontrado.', 404);
            }
            pdvDbExec($conn, "UPDATE `{$p}tv_grupos` SET nome = ?, descricao = ?, ativo = ?,
                layout_id = ?, tipo = ? WHERE id = ?",
                [$nome, $descricao !== '' ? $descricao : null, $ativo, $layoutId, $tipoGrupo, $id]);
        } else {
            $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_grupos` (nome, descricao, ativo, layout_id, tipo)
                VALUES (?, ?, ?, ?, ?)",
                [$nome, $descricao !== '' ? $descricao : null, $ativo, $layoutId, $tipoGrupo]);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}tv_grupos` WHERE id = ?", [$id]);
        return [empty($body['id']) ? 201 : 200, ['grupo' => tvGrupoNormalizar($row)]];
    }
    case 'tv/grupo/excluir': {
        $id = (int)($body['id'] ?? 0);
        if (!$id || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_grupos` WHERE id = ?", [$id])) {
            return $err('Grupo não encontrado.', 404);
        }
        pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET grupo_id = NULL WHERE grupo_id = ?", [$id]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_grupos` WHERE grupo_id = ?", [$id]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_grupos` WHERE id = ?", [$id]);
        return [200, ['excluido' => true, 'id' => $id]];
    }
    case 'tv/dispositivo/salvar': {
        $id = (int)($body['id'] ?? 0);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 180);
        if ($nome === '') return $err('Informe o nome do dispositivo (ex.: TV da vitrine).');
        $local = mb_substr(trim((string)($body['local'] ?? '')), 0, 180);
        $grupoId = isset($body['grupo_id']) && (int)$body['grupo_id'] > 0 ? (int)$body['grupo_id'] : null;
        $playlistId = isset($body['playlist_id']) && (int)$body['playlist_id'] > 0 ? (int)$body['playlist_id'] : null;
        $campanhaId = isset($body['campanha_id']) && (int)$body['campanha_id'] > 0 ? (int)$body['campanha_id'] : null;
        // v1.6.4: dispositivo novo/existente sem campanha entra na
        // campanha padrão (nível geral; grupo/dispositivo vencem).
        if (!$campanhaId) $campanhaId = tvCampanhaPadraoId($conn, $p, $config);
        if ($grupoId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_grupos` WHERE id = ?", [$grupoId])) {
            return $err('Grupo do dispositivo não encontrado.', 404);
        }
        if ($playlistId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_playlists` WHERE id = ?", [$playlistId])) {
            return $err('Playlist vinculada não encontrada.', 404);
        }
        if ($campanhaId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanhas` WHERE id = ?", [$campanhaId])) {
            return $err('Campanha vinculada não encontrada.', 404);
        }
        $ativo = $bool($body['ativo'] ?? null, true) ? 1 : 0;
        [$erroLayout, $layoutId] = $layoutIdBody('tv_dispositivos', $id);
        if ($erroLayout) return $err($erroLayout, 404);
        [$erroTipo, $tipoDisp] = $tipoBody('tv_dispositivos', $id);
        if ($erroTipo) return $erroTipo;
        // Cadastro com identificador de aparelho já cadastrado
        // reaproveita o existente (nunca um segundo do mesmo aparelho).
        $identBody = tvFingerprintNormalizar(
            $body['identificador'] ?? $body['fingerprint'] ?? '');
        $reaproveitado = false;
        if ($id <= 0 && $identBody !== '') {
            $existente = tvDispositivoPorIdentificadores($conn, $p, [$identBody]);
            if ($existente) { $id = (int)$existente['id']; $reaproveitado = true; }
        }
        if ($id > 0) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_dispositivos` WHERE id = ?", [$id])) {
                return $err('Dispositivo não encontrado.', 404);
            }
            pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET nome = ?, local = ?, grupo_id = ?,
                playlist_id = ?, campanha_id = ?, ativo = ?, layout_id = ?, tipo = ? WHERE id = ?",
                [$nome, $local !== '' ? $local : null, $grupoId, $playlistId, $campanhaId, $ativo, $layoutId, $tipoDisp, $id]);
        } else {
            // Código público único nesta base (prefixo = instalação).
            $codigo = '';
            for ($tentativa = 0; $tentativa < 10; $tentativa++) {
                $candidato = tvCodigoPublico($instId);
                if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_dispositivos` WHERE codigo = ?", [$candidato])) {
                    $codigo = $candidato;
                    break;
                }
            }
            if ($codigo === '') return $err('Não foi possível gerar o código do dispositivo; tente de novo.', 500);
            $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_dispositivos`
                (codigo, nome, local, grupo_id, playlist_id, campanha_id, ativo,
                 layout_id, tipo, criado_por, criado_por_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$codigo, $nome, $local !== '' ? $local : null, $grupoId, $playlistId,
                 $campanhaId, $ativo, $layoutId, $tipoDisp, $usuarioId ?: null,
                 $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 120) : null]);
        }
        if ($identBody !== '') {
            tvDispositivoIdentificadorGravar($conn, $p, $id, $identBody);
        }
        return [(!empty($body['id']) || $reaproveitado) ? 200 : 201,
            ['dispositivo' => tvDispositivoNormalizar(tvDispositivoCompleto($conn, $p, $id)),
             'reaproveitado' => $reaproveitado]];
    }
    case 'tv/dispositivo/excluir': {
        $id = (int)($body['id'] ?? 0);
        if (!$id || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_dispositivos` WHERE id = ?", [$id])) {
            return $err('Dispositivo não encontrado.', 404);
        }
        // Sessão morre com o cadastro; exibições/acessos ficam como
        // histórico (LEFT JOIN mostra dispositivo excluído).
        pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET status = 'cancelada'
            WHERE dispositivo_id = ? AND status IN ('pendente', 'associada')", [$id]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_campanha_dispositivos` WHERE dispositivo_id = ?", [$id]);
        pdvDbExec($conn, "DELETE FROM `{$p}tv_dispositivos` WHERE id = ?", [$id]);
        return [200, ['excluido' => true, 'id' => $id]];
    }
    case 'tv/dispositivo/pin': {
        $id = (int)($body['id'] ?? 0);
        $disp = $id ? pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?", [$id]) : null;
        if (!$disp) return $err('Dispositivo não encontrado.', 404);
        if (!empty($body['remover'])) {
            pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET pin_hash = NULL,
                pin_tentativas = 0, pin_bloqueado_ate = NULL WHERE id = ?", [$id]);
            tvRegistrarAcesso($conn, $p, $id, 'pin_removido', null, null, null,
                'PIN removido no admin por ' . ($usuarioNome ?: 'admin'));
            return [200, ['tem_pin' => false, 'pin' => null,
                'dispositivo' => tvDispositivoNormalizar(tvDispositivoCompleto($conn, $p, $id))]];
        }
        $pin = trim((string)($body['pin'] ?? ''));
        $gerado = false;
        if ($pin === '') {
            $pin = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $gerado = true;
        }
        if (!preg_match('/^\d{4,8}$/', $pin)) {
            return $err('PIN deve ter de 4 a 8 dígitos numéricos.');
        }
        pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET pin_hash = ?,
            pin_tentativas = 0, pin_bloqueado_ate = NULL WHERE id = ?",
            [password_hash($pin, PASSWORD_DEFAULT), $id]);
        tvRegistrarAcesso($conn, $p, $id, 'pin_gerado', null, null, null,
            'PIN ' . ($gerado ? 'gerado' : 'definido') . ' no admin por ' . ($usuarioNome ?: 'admin'));
        // PIN em texto só nesta resposta (admin anota/entrega à TV).
        return [200, ['tem_pin' => true, 'pin' => $pin,
            'dispositivo' => tvDispositivoNormalizar(tvDispositivoCompleto($conn, $p, $id))]];
    }
    case 'tv/dispositivo/vinculo': {
        $id = (int)($body['id'] ?? 0);
        $disp = $id ? pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?", [$id]) : null;
        if (!$disp) return $err('Dispositivo não encontrado.', 404);
        if (empty($disp['ativo'])) return $err('Dispositivo inativo: ative antes de gerar o vínculo.');
        // Token do QR (uso único) + código manual curto, ambos só
        // como hash no banco e expirando em 30 minutos.
        $token = 'tv1.' . $instId . '.' . bin2hex(random_bytes(24));
        $codigoVinculo = tvCodigoPublico($instId, 8);
        $expira = date('Y-m-d H:i:s', time() + 1800);
        pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET vinculo_token_hash = ?,
            vinculo_codigo_hash = ?, vinculo_expira_em = ? WHERE id = ?",
            [hash('sha256', $token), hash('sha256', $codigoVinculo), $expira, $id]);
        tvRegistrarAcesso($conn, $p, $id, 'vinculo_gerado', null, null, null,
            'Código/QR de vínculo gerado no admin por ' . ($usuarioNome ?: 'admin'));
        return [200, ['codigo_vinculo' => $codigoVinculo, 'token_vinculo' => $token,
            'expira_em' => $expira, 'expira_minutos' => 30,
            'codigo_dispositivo' => (string)$disp['codigo']]];
    }
    case 'tv/dispositivo/revogar': {
        $id = (int)($body['id'] ?? 0);
        $disp = $id ? pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos` WHERE id = ?", [$id]) : null;
        if (!$disp) return $err('Dispositivo não encontrado.', 404);
        $removerPin = !empty($body['remover_pin']);
        pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET token_hash = NULL,
            token_criado_em = NULL, vinculo_token_hash = NULL,
            vinculo_codigo_hash = NULL, vinculo_expira_em = NULL"
            . ($removerPin ? ', pin_hash = NULL, pin_tentativas = 0, pin_bloqueado_ate = NULL' : '')
            . ' WHERE id = ?', [$id]);
        pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET status = 'cancelada'
            WHERE dispositivo_id = ? AND status IN ('pendente', 'associada')", [$id]);
        tvRegistrarAcesso($conn, $p, $id, 'revogado', null, null, null,
            'Sessão revogada no admin por ' . ($usuarioNome ?: 'admin')
            . ($removerPin ? ' (PIN também removido)' : ''));
        return [200, ['revogado' => true,
            'dispositivo' => tvDispositivoNormalizar(tvDispositivoCompleto($conn, $p, $id))]];
    }
    case 'tv/associacao/iniciar': {
        // TV sem cadastro (URL básica): emite código de 6 dígitos +
        // QR de auto-associação. Quem chama é o controller público
        // da base com a chave do módulo (server-side); IP/UA reais
        // do aparelho vêm declarados, como nas rotas públicas.
        $ipAssoc = trim((string)($body['dispositivo_ip'] ?? ''));
        $ipAssoc = filter_var($ipAssoc, FILTER_VALIDATE_IP) ? $ipAssoc : null;
        $uaAssoc = mb_substr(trim((string)($body['dispositivo_ua'] ?? '')), 0, 255);
        $fpAssoc = mb_substr(preg_replace('/[^A-Za-z0-9\-_]/', '',
            (string)($body['fingerprint'] ?? '')) ?? '', 0, 128);
        $geoAssoc = tvGeoNormalizar($body);
        tvAssociacaoLimparExpiradas($conn, $p);
        if ($ipAssoc !== null) {
            $inicios = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}tv_acessos`
                WHERE ip = ? AND tipo = 'associacao_iniciada'
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [$ipAssoc]);
            if ((int)($inicios['n'] ?? 0) >= 20) {
                return tvAssociacaoErro('RATE_LIMITED',
                    'Muitas tentativas de associação deste aparelho. '
                    . 'Aguarde alguns minutos e atualize a página da TV.', 429);
            }
        }
        // Mesmo aparelho pedindo de novo (atualizou a página): a
        // pendente anterior dele é cancelada e vale só o código novo.
        $fpSrvAssoc = tvFingerprintServidor($ipAssoc, $uaAssoc);
        $fpCancelaLista = ($fpAssoc === '' || str_starts_with($fpAssoc, 'srv-'))
            ? [$fpAssoc, $fpSrvAssoc] : [$fpAssoc];
        foreach (array_unique(array_filter($fpCancelaLista)) as $fpCancela) {
            pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET status = 'cancelada'
                WHERE fingerprint = ? AND status = 'pendente'", [$fpCancela]);
        }
        $codigo6 = '';
        for ($tentativa = 0; $tentativa < 20; $tentativa++) {
            $candidato = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $existe = pdvDbOne($conn, "SELECT id FROM `{$p}tv_associacoes`
                WHERE codigo_hash = ? AND status = 'pendente' AND expira_em >= NOW()",
                [hash('sha256', $candidato)]);
            if (!$existe) { $codigo6 = $candidato; break; }
        }
        if ($codigo6 === '') {
            return tvAssociacaoErro('TV_ASSOCIACAO_FALHA',
                'Não foi possível gerar o código agora. Atualize a página da TV.', 500);
        }
        $segredo = bin2hex(random_bytes(32));
        $tokenAssoc = 'tva1.' . $instId . '.' . $segredo;
        $qrToken = 'tvaq1.' . $instId . '.' . bin2hex(random_bytes(32));
        $expiraSeg = tvAssociacaoExpiraSegundos();
        $expiraEm = date('Y-m-d H:i:s', time() + $expiraSeg);
        $assocId = pdvDbExec($conn, "INSERT INTO `{$p}tv_associacoes`
            (codigo_hash, token_hash, qr_token_hash, status, fingerprint,
             ip, user_agent, geo_lat, geo_lon, geo_status, expira_em)
            VALUES (?, ?, ?, 'pendente', ?, ?, ?, ?, ?, ?, ?)",
            [hash('sha256', $codigo6), hash('sha256', $tokenAssoc),
             hash('sha256', $qrToken),
             $fpAssoc !== '' ? $fpAssoc : null, $ipAssoc,
             $uaAssoc !== '' ? $uaAssoc : null,
             $geoAssoc['lat'], $geoAssoc['lon'], $geoAssoc['status'], $expiraEm]);
        tvRegistrarAcesso($conn, $p, null, 'associacao_iniciada', $ipAssoc,
            $uaAssoc !== '' ? $uaAssoc : null, $geoAssoc,
            'TV aguardando associação (código de 6 dígitos/QR)');
        return [201, [
            'associacao_id' => $assocId, 'status' => 'pendente',
            'codigo' => $codigo6,
            'codigo_formatado' => substr($codigo6, 0, 3) . ' ' . substr($codigo6, 3),
            'token_associacao' => $tokenAssoc,
            'qr_token' => $qrToken,
            // Caminho relativo na base; o controller público monta a
            // URL absoluta do QR (qr_url) com o endereço da base.
            'qr_payload' => 'index.php/tv_corporativa?associar=' . $qrToken,
            'expira_em' => $expiraEm, 'expira_segundos' => $expiraSeg,
            'servidor_em' => date('c'), 'poll_segundos' => 3,
        ]];
    }
    case 'tv/associacao/status': {
        // Polling da TV com o token dela: pendente/expirada/cancelada
        // em 200 (a tela decide), associada entrega a sessão.
        $tokenAssoc = trim((string)($body['token_associacao'] ?? $body['token'] ?? ''));
        $codigoStatus = preg_replace('/\D/', '', (string)($body['codigo'] ?? '')) ?? '';
        $fpStatus = mb_substr(preg_replace('/[^A-Za-z0-9\-_]/', '',
            (string)($body['fingerprint'] ?? '')) ?? '', 0, 128);
        if (preg_match('/^tva1\.\d+\.[a-f0-9]{64}$/', $tokenAssoc)) {
            $assoc = pdvDbOne($conn, "SELECT * FROM `{$p}tv_associacoes`
                WHERE token_hash = ? LIMIT 1", [hash('sha256', $tokenAssoc)]);
        } elseif (preg_match('/^\d{6}$/', $codigoStatus)) {
            // Contrato da tela: código + fingerprint do aparelho que
            // pediu a associação (o código sozinho não entrega sessão
            // de outro aparelho).
            $assoc = pdvDbOne($conn, "SELECT * FROM `{$p}tv_associacoes`
                WHERE codigo_hash = ? ORDER BY id DESC LIMIT 1",
                [hash('sha256', $codigoStatus)]);
            if ($assoc && !empty($assoc['fingerprint'])
                    && !hash_equals((string)$assoc['fingerprint'], $fpStatus)) {
                $assoc = null;
            }
            $tokenAssoc = '';
        } else {
            return tvAssociacaoErro('TV_ASSOCIACAO_INVALIDA',
                'Associação inválida. Atualize a página da TV para gerar um código novo.', 401);
        }
        if (!$assoc) {
            return tvAssociacaoErro('TV_ASSOCIACAO_INVALIDA',
                'Associação não encontrada. Atualize a página da TV para gerar um código novo.', 401);
        }
        $statusAssoc = (string)$assoc['status'];
        if ($statusAssoc === 'pendente'
                && strtotime((string)$assoc['expira_em']) < time()) {
            pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET status = 'expirada'
                WHERE id = ? AND status = 'pendente'", [(int)$assoc['id']]);
            $statusAssoc = 'expirada';
        }
        if ($statusAssoc !== 'associada') {
            return [200, ['status' => $statusAssoc, 'associado' => false,
                'associacao_id' => (int)$assoc['id'],
                'expira_em' => $assoc['expira_em'],
                'segundos_restantes' => $statusAssoc === 'pendente'
                    ? max(0, strtotime((string)$assoc['expira_em']) - time()) : 0,
                'servidor_em' => date('c')]];
        }
        $disp = !empty($assoc['dispositivo_id'])
            ? pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos`
                WHERE id = ? AND ativo = 1", [(int)$assoc['dispositivo_id']]) : null;
        if (!$disp) {
            return [200, ['status' => 'cancelada',
                'associacao_id' => (int)$assoc['id'],
                'mensagem' => 'O dispositivo foi removido ou desativado no admin. '
                    . 'Atualize a página da TV para associar de novo.']];
        }
        if (strtotime((string)$assoc['expira_em']) < time()) {
            // Janela de entrega passou sem a TV pegar a sessão:
            // associar de novo (Inserir com código novo da tela).
            return [200, ['status' => 'expirada',
                'associacao_id' => (int)$assoc['id'],
                'mensagem' => 'A associação venceu antes de a TV entrar. '
                    . 'Atualize a página da TV e associe de novo no admin.']];
        }
        // Sessão derivada: com token_associacao, do segredo que só a
        // TV tem; com código+fingerprint, de hash interno da linha
        // (só o Painel calcula). Idempotente dentro da janela e só
        // o hash fica no dispositivo.
        $segredo = $tokenAssoc !== ''
            ? substr($tokenAssoc, strrpos($tokenAssoc, '.') + 1)
            : hash('sha256', (string)$assoc['token_hash'] . '|' . $codigoStatus);
        $tokenSessao = 'tv1.' . $instId . '.' . $segredo;
        if ((string)($disp['token_hash'] ?? '') !== hash('sha256', $tokenSessao)) {
            pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos`
                SET token_hash = ?, token_criado_em = NOW() WHERE id = ?",
                [hash('sha256', $tokenSessao), (int)$disp['id']]);
        }
        if (empty($assoc['entregue_em'])) {
            pdvDbExec($conn, "UPDATE `{$p}tv_associacoes` SET entregue_em = NOW()
                WHERE id = ?", [(int)$assoc['id']]);
        }
        $ipAssoc = trim((string)($body['dispositivo_ip'] ?? ''));
        tvAtualizarPresenca($conn, $p, $disp,
            filter_var($ipAssoc, FILTER_VALIDATE_IP) ? $ipAssoc : null,
            mb_substr(trim((string)($body['dispositivo_ua'] ?? '')), 0, 255) ?: null,
            tvGeoNormalizar($body), true);
        return [200, ['status' => 'associada', 'associado' => true,
            'associacao_id' => (int)$assoc['id'],
            'token' => $tokenSessao,
            'dispositivo' => ['id' => (int)$disp['id'],
                'codigo' => (string)$disp['codigo'],
                'nome' => (string)$disp['nome'],
                'local' => $disp['local'] ?? null,
                'tipo' => in_array(($disp['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
                    ? (string)$disp['tipo'] : 'tv',
                'grupo_id' => isset($disp['grupo_id']) && $disp['grupo_id'] !== null
                    ? (int)$disp['grupo_id'] : null],
            'config' => $config]];
    }
    case 'tv/dispositivo/associar':
    case 'tv/dispositivo/associar_codigo':
    case 'tv/dispositivo/associar_qr': {
        // Admin: Inserir manual (nome/grupo/tipo + código de 6
        // dígitos da tela) ou auto-associação pelo QR escaneado
        // (nome/grupo/tipo opcionais, com padrões).
        $viaQr = $route === 'tv/dispositivo/associar_qr';
        $falhas = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}tv_acessos`
            WHERE tipo = 'associacao_falha'
              AND detalhe LIKE ?
              AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)",
            ['usuario_id=' . $usuarioId . ' %']);
        if ((int)($falhas['n'] ?? 0) >= 10) {
            return tvAssociacaoErro('RATE_LIMITED',
                'Muitas tentativas de associação seguidas. '
                . 'Aguarde alguns minutos e confira o código na tela da TV.', 429);
        }
        [$erroDestino, $nomeAssoc, $grupoAssoc, $tipoAssoc] =
            tvAssociacaoValidarDestino($conn, $p, $config, $body, !$viaQr);
        if ($erroDestino) return $erroDestino;
        $localAssoc = mb_substr(trim((string)($body['local'] ?? '')), 0, 180);
        if ($viaQr) {
            $qrToken = trim((string)($body['qr_token'] ?? $body['associar']
                ?? $body['token_qr'] ?? ''));
            if (!preg_match('/^tvaq1\.\d+\.[a-f0-9]{64}$/', $qrToken)) {
                return tvAssociacaoErro('TV_ASSOCIACAO_INVALIDA',
                    'QR de associação inválido. Escaneie o QR da tela da TV de novo.', 422);
            }
            $assoc = pdvDbOne($conn, "SELECT * FROM `{$p}tv_associacoes`
                WHERE qr_token_hash = ? ORDER BY id DESC LIMIT 1",
                [hash('sha256', $qrToken)]);
        } else {
            $codigo6 = preg_replace('/\D/', '',
                (string)($body['codigo'] ?? $body['chave']
                    ?? $body['codigo_associacao'] ?? '')) ?? '';
            if (!preg_match('/^\d{6}$/', $codigo6)) {
                return tvAssociacaoErro('VALIDATION',
                    'Informe a chave de 6 dígitos mostrada na tela da TV.', 422);
            }
            $assoc = pdvDbOne($conn, "SELECT * FROM `{$p}tv_associacoes`
                WHERE codigo_hash = ? ORDER BY id DESC LIMIT 1",
                [hash('sha256', $codigo6)]);
        }
        if (!$assoc) {
            tvRegistrarAcesso($conn, $p, null, 'associacao_falha', null, null, null,
                'usuario_id=' . $usuarioId . ' código/QR de associação não encontrado ('
                . ($usuarioNome ?: 'admin') . ')');
            return tvAssociacaoErro('TV_ASSOCIACAO_NAO_ENCONTRADA',
                $viaQr
                    ? 'QR não encontrado ou já substituído. Atualize a página da TV e escaneie o QR novo.'
                    : 'Código não encontrado. Confira os 6 dígitos na tela da TV '
                        . '(o código muda quando a página da TV é atualizada).', 404);
        }
        $resultado = tvAssociacaoConsumir($conn, $p, $config, $instId, $assoc,
            $viaQr ? 'qr' : 'manual', $nomeAssoc, $grupoAssoc, $tipoAssoc,
            $localAssoc, $usuarioId, $usuarioNome);
        if ($resultado[0] >= 400 && $resultado[0] !== 500) {
            tvRegistrarAcesso($conn, $p, null, 'associacao_falha', null, null, null,
                'usuario_id=' . $usuarioId . ' associação recusada: '
                . (string)($resultado[1]['code'] ?? '') . ' ('
                . ($usuarioNome ?: 'admin') . ')');
        }
        return $resultado;
    }
    case 'tv/terminal': {
        tvGarantirPadroes($conn, $p, $config);
        $caixaId = (int)($query['caixa_id'] ?? $body['caixa_id'] ?? 0);
        $terminalId = (int)($query['terminal_id'] ?? $body['terminal_id'] ?? 0);
        $dispositivoId = (int)($query['dispositivo_id'] ?? $body['dispositivo_id'] ?? 0);
        if ($dispositivoId > 0) {
            $disp = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos`
                WHERE id = ? AND ativo = 1", [$dispositivoId]);
            if ($disp) {
                $conteudo = tvResolverConteudoDispositivo($conn, $p, $config, $disp);
                $conteudo['dispositivo'] = ['id' => (int)$disp['id'],
                    'codigo' => (string)$disp['codigo'], 'nome' => (string)$disp['nome'],
                    'tipo' => in_array(($disp['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
                        ? (string)$disp['tipo'] : 'tv'];
                // Tela logada identificada (tv_corporativa/tela?
                // dispositivo_id=N): presença + fila de comunicação
                // DESTE dispositivo. Sem isto a chamada do caixa
                // nunca chegava à tela logada (só à pública tv_exibir).
                try {
                    pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos`
                        SET ultimo_acesso_em = NOW(), ultimo_heartbeat_em = NOW()
                        WHERE id = ?", [(int)$disp['id']]);
                    $conteudo['comunicacao'] = comunicacaoParaDispositivo(
                        $conn, $p, $disp, $db, $inst);
                } catch (Throwable $e) {
                    $conteudo['comunicacao'] = [];
                }
                return [200, $conteudo];
            }
        }
        // Prioridade: terminal específico > caixa > todos; agenda filtra.
        $candidatas = pdvDbAll($conn, "SELECT * FROM `{$p}tv_playlists` WHERE ativa = 1
            AND ((destino = 'terminal' AND terminal_id = ? AND ? > 0)
              OR (destino = 'caixa' AND caixa_id = ? AND ? > 0)
              OR destino = 'todos')
            ORDER BY CASE destino WHEN 'terminal' THEN 0 WHEN 'caixa' THEN 1 ELSE 2 END,
                     updated_at DESC, id DESC",
            [$terminalId, $terminalId, $caixaId, $caixaId]);
        $escolhida = null;
        foreach ($candidatas as $row) {
            if (tvAgendaOk($row)) { $escolhida = $row; break; }
        }
        // Sem dispositivo: layout geral (padrao) — o protetor do PDV
        // recebe layout/clima no payload (campos aditivos).
        $payloadTerminal = tvAnexarLayoutClima(
            tvPayloadPlaylist($escolhida, $conn, $p, $config),
            $conn, $p, $config, tvResolverLayout($conn, $p, null, null));
        // Playlist vazia/ausente não segura o protetor/fundo do PDV:
        // vale a campanha geral vigente (a mesma da TV), inclusive
        // campanha só de widgets/imagem (v1.6.4).
        $itensReais = array_filter($payloadTerminal['itens'] ?? [],
            fn($i) => empty($i['imagem_padrao']));
        if (!$itensReais) {
            $geral = tvResolverConteudoDispositivo($conn, $p, $config,
                ['id' => 0, 'grupo_id' => 0, 'campanha_id' => 0, 'playlist_id' => 0]);
            if (($geral['fonte'] ?? '') === 'campanha') {
                $payloadTerminal = $geral;
            }
        }
        // Tela de TV logada sem dispositivo identificado pede
        // comunicacao=1 explicitamente: recebe o que é p/ todas as
        // TVs (todos/todos_tv). Destino grupo/dispositivo exige a
        // tela identificada (?dispositivo_id=) ou a pública vinculada
        // — o diagnóstico de comunicação diz isso com todas as letras.
        // O protetor do PDV não pede e não marca entrega falsa.
        if (!empty($query['comunicacao']) || !empty($body['comunicacao'])) {
            try {
                $payloadTerminal['comunicacao'] = comunicacaoParaTelaGenerica(
                    $conn, $p, $db, $inst);
                $payloadTerminal['comunicacao_tela'] = 'generica';
            } catch (Throwable $e) {
                $payloadTerminal['comunicacao'] = [];
            }
        }
        return [200, $payloadTerminal];
    }
    case 'tv/clima': {
        return [200, ['clima' => tvClima($conn, $p, $config)]];
    }
    case 'tv/layout/salvar': {
        $id = (int)($body['id'] ?? 0);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 180);
        if ($nome === '') return $err('Informe o nome do layout.');
        $descricao = mb_substr(trim((string)($body['descricao'] ?? '')), 0, 500);
        $ativo = $bool($body['ativo'] ?? null, true) ? 1 : 0;
        $padrao = $bool($body['padrao'] ?? null, false) ? 1 : 0;
        [$erroBlocos, $blocos] = tvBlocosValidar($body['blocos'] ?? null);
        if ($erroBlocos) return $err($erroBlocos);
        $blocosJson = json_encode($blocos, JSON_UNESCAPED_UNICODE);
        if ($id > 0) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_layouts` WHERE id = ?", [$id])) {
                return $err('Layout não encontrado.', 404);
            }
            pdvDbExec($conn, "UPDATE `{$p}tv_layouts` SET nome = ?, descricao = ?,
                ativo = ?, padrao = ?, blocos_json = ? WHERE id = ?",
                [$nome, $descricao !== '' ? $descricao : null, $ativo, $padrao, $blocosJson, $id]);
        } else {
            $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_layouts`
                (nome, descricao, ativo, padrao, blocos_json, criado_por, criado_por_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$nome, $descricao !== '' ? $descricao : null, $ativo, $padrao, $blocosJson,
                 $usuarioId ?: null,
                 $usuarioNome !== '' ? mb_substr($usuarioNome, 0, 120) : null]);
        }
        // Um único layout geral: marcar este desmarca os outros.
        if ($padrao) {
            pdvDbExec($conn, "UPDATE `{$p}tv_layouts` SET padrao = 0 WHERE id <> ?", [$id]);
        }
        foreach ($blocos as $blocoMidia) {
            tvMidiaRegistrar($conn, $p, $blocoMidia['midia_url'] ?? null,
                (string)($blocoMidia['titulo'] ?? ''), 'url', $usuarioId, $usuarioNome);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}tv_layouts` WHERE id = ?", [$id]);
        return [empty($body['id']) ? 201 : 200, ['layout' => tvLayoutNormalizar($row)]];
    }
    case 'tv/layout/excluir': {
        $id = (int)($body['id'] ?? 0);
        if (!$id || !pdvDbOne($conn, "SELECT id FROM `{$p}tv_layouts` WHERE id = ?", [$id])) {
            return $err('Layout não encontrado.', 404);
        }
        foreach (['tv_dispositivos', 'tv_grupos', 'tv_campanhas'] as $tabela) {
            pdvDbExec($conn, "UPDATE `{$p}{$tabela}` SET layout_id = NULL WHERE layout_id = ?", [$id]);
        }
        pdvDbExec($conn, "DELETE FROM `{$p}tv_layouts` WHERE id = ?", [$id]);
        return [200, ['excluido' => true, 'id' => $id]];
    }
    case 'tv/layout/aplicar': {
        // Aplica (ou remove, layout_id null) em campanha/grupo/dispositivo.
        $alvoTipo = (string)($body['alvo_tipo'] ?? '');
        $alvoId = (int)($body['alvo_id'] ?? 0);
        $tabelas = ['campanha' => 'tv_campanhas', 'grupo' => 'tv_grupos',
            'dispositivo' => 'tv_dispositivos'];
        if (!isset($tabelas[$alvoTipo]) || $alvoId <= 0) {
            return $err('Informe alvo_tipo (campanha|grupo|dispositivo) e alvo_id.');
        }
        $tabela = $tabelas[$alvoTipo];
        if (!pdvDbOne($conn, "SELECT id FROM `{$p}{$tabela}` WHERE id = ?", [$alvoId])) {
            return $err('Alvo do layout não encontrado.', 404);
        }
        $layoutId = isset($body['layout_id']) && (int)$body['layout_id'] > 0
            ? (int)$body['layout_id'] : null;
        if ($layoutId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_layouts` WHERE id = ?", [$layoutId])) {
            return $err('Layout não encontrado.', 404);
        }
        pdvDbExec($conn, "UPDATE `{$p}{$tabela}` SET layout_id = ? WHERE id = ?",
            [$layoutId, $alvoId]);
        return [200, ['aplicado' => $layoutId !== null, 'layout_id' => $layoutId,
            'alvo_tipo' => $alvoTipo, 'alvo_id' => $alvoId]];
    }
    case 'tv/exibicao': {
        $origem = (string)($body['origem'] ?? 'tv');
        if (!in_array($origem, ['pdv', 'tv'], true)) return $err("Origem inválida (use 'pdv' ou 'tv').");
        $playlistId = isset($body['playlist_id']) && (int)$body['playlist_id'] > 0 ? (int)$body['playlist_id'] : null;
        $itemId = isset($body['item_id']) && (int)$body['item_id'] > 0 ? (int)$body['item_id'] : null;
        if ($playlistId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_playlists` WHERE id = ?", [$playlistId])) {
            return $err('Playlist da exibição não encontrada.', 404);
        }
        if ($itemId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_itens` WHERE id = ?", [$itemId])) {
            return $err('Item da exibição não encontrado.', 404);
        }
        $caixaId = isset($body['caixa_id']) && (int)$body['caixa_id'] > 0 ? (int)$body['caixa_id'] : null;
        $terminalId = isset($body['terminal_id']) && (int)$body['terminal_id'] > 0 ? (int)$body['terminal_id'] : null;
        $campanhaId = isset($body['campanha_id']) && (int)$body['campanha_id'] > 0 ? (int)$body['campanha_id'] : null;
        $campanhaItemId = isset($body['campanha_item_id']) && (int)$body['campanha_item_id'] > 0 ? (int)$body['campanha_item_id'] : null;
        $dispositivoId = isset($body['dispositivo_id']) && (int)$body['dispositivo_id'] > 0 ? (int)$body['dispositivo_id'] : null;
        if ($campanhaId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanhas` WHERE id = ?", [$campanhaId])) $campanhaId = null;
        if ($campanhaItemId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanha_itens` WHERE id = ?", [$campanhaItemId])) $campanhaItemId = null;
        if ($dispositivoId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_dispositivos` WHERE id = ?", [$dispositivoId])) $dispositivoId = null;
        $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_exibicoes`
            (playlist_id, item_id, caixa_id, terminal_id, origem,
             campanha_id, campanha_item_id, dispositivo_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$playlistId, $itemId, $caixaId, $terminalId, $origem,
             $campanhaId, $campanhaItemId, $dispositivoId]);
        $row = pdvDbOne($conn, "SELECT exibido_em FROM `{$p}tv_exibicoes` WHERE id = ?", [$id]);
        return [201, ['id' => $id, 'exibido_em' => $row['exibido_em'] ?? null, 'origem' => $origem]];
    }
    case 'tv/relatorios': {
        $inicio = trim((string)($query['inicio'] ?? '')) ?: date('Y-m-d', strtotime('-29 days'));
        $fim = trim((string)($query['fim'] ?? '')) ?: date('Y-m-d');
        foreach ([$inicio, $fim] as $d) {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
            if (!$dt || $dt->format('Y-m-d') !== $d) return $err('Período inválido (use inicio/fim AAAA-MM-DD).');
        }
        if ($inicio > $fim) return $err('Início do período depois do fim.');
        $de = $inicio . ' 00:00:00';
        $ate = date('Y-m-d', strtotime($fim . ' +1 day')) . ' 00:00:00';
        $onde = "e.exibido_em >= ? AND e.exibido_em < ?";
        $total = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}tv_exibicoes` e WHERE {$onde}", [$de, $ate]);
        $porItem = array_map(fn($r) => [
            'item_id' => isset($r['item_id']) && $r['item_id'] !== null ? (int)$r['item_id'] : null,
            'titulo' => $r['titulo'] ?? null, 'tipo' => $r['tipo'] ?? null,
            'playlist_id' => isset($r['playlist_id']) && $r['playlist_id'] !== null ? (int)$r['playlist_id'] : null,
            'playlist_nome' => $r['playlist_nome'] ?? null,
            'exibicoes' => (int)$r['exibicoes'], 'ultima_exibicao' => $r['ultima'] ?? null,
        ], pdvDbAll($conn, "SELECT e.item_id, i.titulo, i.tipo, e.playlist_id,
                pl.nome AS playlist_nome, COUNT(*) AS exibicoes, MAX(e.exibido_em) AS ultima
            FROM `{$p}tv_exibicoes` e
            LEFT JOIN `{$p}tv_itens` i ON i.id = e.item_id
            LEFT JOIN `{$p}tv_playlists` pl ON pl.id = e.playlist_id
            WHERE {$onde} GROUP BY e.item_id, i.titulo, i.tipo, e.playlist_id, pl.nome
            ORDER BY exibicoes DESC, ultima DESC LIMIT 100", [$de, $ate]));
        $porPlaylist = array_map(fn($r) => [
            'playlist_id' => isset($r['playlist_id']) && $r['playlist_id'] !== null ? (int)$r['playlist_id'] : null,
            'playlist_nome' => $r['playlist_nome'] ?? null,
            'exibicoes' => (int)$r['exibicoes'], 'ultima_exibicao' => $r['ultima'] ?? null,
        ], pdvDbAll($conn, "SELECT e.playlist_id, pl.nome AS playlist_nome,
                COUNT(*) AS exibicoes, MAX(e.exibido_em) AS ultima
            FROM `{$p}tv_exibicoes` e LEFT JOIN `{$p}tv_playlists` pl ON pl.id = e.playlist_id
            WHERE {$onde} GROUP BY e.playlist_id, pl.nome ORDER BY exibicoes DESC", [$de, $ate]));
        $porOrigem = array_map(fn($r) => [
            'origem' => (string)$r['origem'], 'exibicoes' => (int)$r['exibicoes'],
        ], pdvDbAll($conn, "SELECT e.origem, COUNT(*) AS exibicoes FROM `{$p}tv_exibicoes` e
            WHERE {$onde} GROUP BY e.origem ORDER BY exibicoes DESC", [$de, $ate]));
        $porDia = array_map(fn($r) => [
            'dia' => (string)$r['dia'], 'exibicoes' => (int)$r['exibicoes'],
        ], pdvDbAll($conn, "SELECT DATE(e.exibido_em) AS dia, COUNT(*) AS exibicoes
            FROM `{$p}tv_exibicoes` e WHERE {$onde} GROUP BY DATE(e.exibido_em) ORDER BY dia", [$de, $ate]));
        $ultimas = array_map(fn($r) => [
            'id' => (int)$r['id'],
            'playlist_id' => isset($r['playlist_id']) && $r['playlist_id'] !== null ? (int)$r['playlist_id'] : null,
            'playlist_nome' => $r['playlist_nome'] ?? null,
            'item_id' => isset($r['item_id']) && $r['item_id'] !== null ? (int)$r['item_id'] : null,
            'item_titulo' => $r['item_titulo'] ?? null, 'item_tipo' => $r['item_tipo'] ?? null,
            'caixa_id' => isset($r['caixa_id']) && $r['caixa_id'] !== null ? (int)$r['caixa_id'] : null,
            'terminal_id' => isset($r['terminal_id']) && $r['terminal_id'] !== null ? (int)$r['terminal_id'] : null,
            'campanha_id' => isset($r['campanha_id']) && $r['campanha_id'] !== null ? (int)$r['campanha_id'] : null,
            'campanha_nome' => $r['campanha_nome'] ?? null,
            'dispositivo_id' => isset($r['dispositivo_id']) && $r['dispositivo_id'] !== null ? (int)$r['dispositivo_id'] : null,
            'dispositivo_nome' => $r['dispositivo_nome'] ?? null,
            'ip' => $r['ip'] ?? null,
            'origem' => (string)$r['origem'], 'exibido_em' => $r['exibido_em'] ?? null,
        ], pdvDbAll($conn, "SELECT e.*, pl.nome AS playlist_nome, i.titulo AS item_titulo, i.tipo AS item_tipo,
                c.nome AS campanha_nome, d.nome AS dispositivo_nome
            FROM `{$p}tv_exibicoes` e
            LEFT JOIN `{$p}tv_playlists` pl ON pl.id = e.playlist_id
            LEFT JOIN `{$p}tv_itens` i ON i.id = e.item_id
            LEFT JOIN `{$p}tv_campanhas` c ON c.id = e.campanha_id
            LEFT JOIN `{$p}tv_dispositivos` d ON d.id = e.dispositivo_id
            WHERE {$onde} ORDER BY e.id DESC LIMIT 50", [$de, $ate]));
        $porCampanha = array_map(fn($r) => [
            'campanha_id' => isset($r['campanha_id']) && $r['campanha_id'] !== null ? (int)$r['campanha_id'] : null,
            'campanha_nome' => $r['campanha_nome'] ?? null,
            'destino_tipo' => $r['destino_tipo'] ?? null,
            'exibicoes' => (int)$r['exibicoes'], 'ultima_exibicao' => $r['ultima'] ?? null,
        ], pdvDbAll($conn, "SELECT e.campanha_id, c.nome AS campanha_nome, c.destino_tipo,
                COUNT(*) AS exibicoes, MAX(e.exibido_em) AS ultima
            FROM `{$p}tv_exibicoes` e LEFT JOIN `{$p}tv_campanhas` c ON c.id = e.campanha_id
            WHERE {$onde} AND e.campanha_id IS NOT NULL
            GROUP BY e.campanha_id, c.nome, c.destino_tipo ORDER BY exibicoes DESC", [$de, $ate]));
        $porDispositivo = array_map(fn($r) => [
            'dispositivo_id' => isset($r['dispositivo_id']) && $r['dispositivo_id'] !== null ? (int)$r['dispositivo_id'] : null,
            'dispositivo_nome' => $r['dispositivo_nome'] ?? null,
            'dispositivo_codigo' => $r['dispositivo_codigo'] ?? null,
            'ultimo_ip' => $r['ultimo_ip'] ?? null,
            'cidade' => $r['ip_cidade'] ?? null, 'pais' => $r['ip_pais'] ?? null,
            'exibicoes' => (int)$r['exibicoes'], 'ultima_exibicao' => $r['ultima'] ?? null,
        ], pdvDbAll($conn, "SELECT e.dispositivo_id, d.nome AS dispositivo_nome,
                d.codigo AS dispositivo_codigo, d.ultimo_ip, d.ip_cidade, d.ip_pais,
                COUNT(*) AS exibicoes, MAX(e.exibido_em) AS ultima
            FROM `{$p}tv_exibicoes` e LEFT JOIN `{$p}tv_dispositivos` d ON d.id = e.dispositivo_id
            WHERE {$onde} AND e.dispositivo_id IS NOT NULL
            GROUP BY e.dispositivo_id, d.nome, d.codigo, d.ultimo_ip, d.ip_cidade, d.ip_pais
            ORDER BY exibicoes DESC", [$de, $ate]));
        $acessos = array_map(fn($r) => [
            'id' => (int)$r['id'],
            'dispositivo_id' => isset($r['dispositivo_id']) && $r['dispositivo_id'] !== null ? (int)$r['dispositivo_id'] : null,
            'dispositivo_nome' => $r['dispositivo_nome'] ?? null,
            'tipo' => (string)$r['tipo'], 'ip' => $r['ip'] ?? null,
            'geo_lat' => isset($r['geo_lat']) && $r['geo_lat'] !== null ? (float)$r['geo_lat'] : null,
            'geo_lon' => isset($r['geo_lon']) && $r['geo_lon'] !== null ? (float)$r['geo_lon'] : null,
            'geo_status' => $r['geo_status'] ?? null,
            'detalhe' => $r['detalhe'] ?? null, 'created_at' => $r['created_at'] ?? null,
        ], pdvDbAll($conn, "SELECT a.*, d.nome AS dispositivo_nome
            FROM `{$p}tv_acessos` a LEFT JOIN `{$p}tv_dispositivos` d ON d.id = a.dispositivo_id
            WHERE a.created_at >= ? AND a.created_at < ?
            ORDER BY a.id DESC LIMIT 50", [$de, $ate]));
        $dispositivosRel = [];
        foreach (pdvDbAll($conn,
            "SELECT d.*, g.nome AS grupo_nome, pl.nome AS playlist_nome, c.nome AS campanha_nome,
                    lay.nome AS layout_nome
             FROM `{$p}tv_dispositivos` d
             LEFT JOIN `{$p}tv_grupos` g ON g.id = d.grupo_id
             LEFT JOIN `{$p}tv_playlists` pl ON pl.id = d.playlist_id
             LEFT JOIN `{$p}tv_campanhas` c ON c.id = d.campanha_id
             LEFT JOIN `{$p}tv_layouts` lay ON lay.id = d.layout_id
             ORDER BY d.ativo DESC, d.nome, d.id") as $dispRow) {
            $norm = tvDispositivoNormalizar($dispRow);
            $norm['campanha_atual'] = tvResumoAtualDispositivo($conn, $p, $config, $dispRow);
            $dispositivosRel[] = $norm;
        }
        $formatoRel = strtolower(trim((string)($query['formato'] ?? '')));
        if (in_array($formatoRel, ['csv', 'xls'], true)) {
            $linhasRel = [['secao', 'nome', 'detalhe', 'exibicoes', 'ultima_exibicao']];
            foreach ($porItem as $r) $linhasRel[] = ['item', $r['titulo'] ?? '', $r['playlist_nome'] ?? '', $r['exibicoes'], $r['ultima_exibicao'] ?? ''];
            foreach ($porCampanha as $r) $linhasRel[] = ['campanha', $r['campanha_nome'] ?? '', $r['destino_tipo'] ?? '', $r['exibicoes'], $r['ultima_exibicao'] ?? ''];
            foreach ($porDispositivo as $r) $linhasRel[] = ['dispositivo', $r['dispositivo_nome'] ?? '', $r['cidade'] ?? '', $r['exibicoes'], $r['ultima_exibicao'] ?? ''];
            foreach ($porDia as $r) $linhasRel[] = ['dia', $r['dia'], '', $r['exibicoes'], ''];
            $arqRel = pmExportarArquivo('tv-relatorios-' . $inicio . '-a-' . $fim,
                array_shift($linhasRel), $linhasRel, $formatoRel);
            return [200, ['arquivo' => ['nome' => $arqRel['nome_arquivo'],
                'mime' => $arqRel['mime'], 'formato' => $formatoRel,
                'conteudo_base64' => base64_encode($arqRel['conteudo'])]]];
        }
        return [200, ['periodo' => ['inicio' => $inicio, 'fim' => $fim],
            'total_exibicoes' => (int)($total['n'] ?? 0),
            'por_item' => $porItem, 'por_playlist' => $porPlaylist,
            'por_origem' => $porOrigem, 'por_dia' => $porDia,
            'por_campanha' => $porCampanha, 'por_dispositivo' => $porDispositivo,
            'dispositivos' => $dispositivosRel,
            'dispositivos_online' => count(array_filter($dispositivosRel, fn($d) => $d['online'])),
            'layouts' => array_map('tvLayoutNormalizar', pdvDbAll($conn,
                "SELECT l.*,
                    (SELECT COUNT(*) FROM `{$p}tv_dispositivos` d WHERE d.layout_id = l.id) AS aplicado_dispositivos,
                    (SELECT COUNT(*) FROM `{$p}tv_grupos` g WHERE g.layout_id = l.id) AS aplicado_grupos,
                    (SELECT COUNT(*) FROM `{$p}tv_campanhas` c WHERE c.layout_id = l.id) AS aplicado_campanhas
                 FROM `{$p}tv_layouts` l ORDER BY l.padrao DESC, l.nome, l.id")),
            'acessos_recentes' => $acessos,
            'comunicacao' => (function () use ($conn, $p, $de, $ate) {
                try {
                    return comunicacaoResumoRelatorio($conn, $p, $de, $ate);
                } catch (Throwable $e) {
                    return ['total' => 0, 'ativas' => 0, 'expiradas' => 0,
                        'por_tipo' => [], 'por_acao' => [], 'ultimas' => []];
                }
            })(),
            'relatorios_ativos' => !empty($config['relatorios_ativos']),
            'ultimas_exibicoes' => $ultimas, 'config' => $config]];
    }
    case 'tv/previa': {
        // Prévia ao vivo (v1.3.0): mesma resolução da exibição real,
        // sem registrar exibição nem tocar presença do dispositivo.
        $tipoPrevia = (string)($query['tipo'] ?? '');
        $idPrevia = (int)($query['id'] ?? 0);
        if (!in_array($tipoPrevia, ['campanha', 'dispositivo', 'grupo', 'layout'], true) || $idPrevia <= 0) {
            return $err('Informe tipo (campanha|dispositivo|grupo|layout) e id da prévia.');
        }
        if ($tipoPrevia === 'layout') {
            $layoutRow = pdvDbOne($conn, "SELECT * FROM `{$p}tv_layouts` WHERE id = ?", [$idPrevia]);
            if (!$layoutRow) return $err('Layout não encontrado.', 404);
            $layoutPrevia = tvLayoutNormalizar($layoutRow);
            $layoutPrevia['origem'] = 'previa';
            // Conteúdo de exemplo: campanha padrão/geral vigente, se houver.
            $exemplo = tvResolverConteudoDispositivo($conn, $p, $config,
                ['id' => 0, 'grupo_id' => 0, 'campanha_id' => 0, 'playlist_id' => 0]);
            $exemplo['layout'] = $layoutPrevia;
            $exemplo['clima'] = tvLayoutPrecisaClima($layoutPrevia)
                ? tvClima($conn, $p, $config) : null;
            $exemplo['widgets'] = tvWidgetsDados($conn, $p, $config, $layoutPrevia);
            $exemplo['previa_info'] = ['previa' => true, 'origem' => 'previa',
                'tipo' => 'layout', 'id' => $idPrevia,
                'servidor_agora' => date('c'),
                'nome' => (string)$layoutRow['nome'],
                'passando_agora' => !empty($exemplo['itens']),
                'motivo' => 'layout ' . $layoutRow['nome']
                    . ' sobre o conteúdo geral atual (prévia fiel dos blocos)'];
            return [200, $exemplo];
        }
        $basePrevia = ['previa' => true, 'origem' => 'previa',
            'tipo' => $tipoPrevia, 'id' => $idPrevia,
            'servidor_agora' => date('c')];
        if ($tipoPrevia === 'dispositivo') {
            $dispRow = tvDispositivoCompleto($conn, $p, $idPrevia);
            if (!$dispRow) return $err('Dispositivo não encontrado.', 404);
            $payload = tvResolverConteudoDispositivo($conn, $p, $config, $dispRow);
            $payload['previa_info'] = $basePrevia + [
                'nome' => (string)$dispRow['nome'],
                'codigo' => (string)($dispRow['codigo'] ?? ''),
                'online' => tvDispositivoNormalizar($dispRow)['online'] ?? false,
                'passando_agora' => !empty($payload['itens']),
                'motivo' => $payload['resolucao']['motivo'] ?? ''];
            return [200, $payload];
        }
        if ($tipoPrevia === 'grupo') {
            $grupoRow = pdvDbOne($conn, "SELECT * FROM `{$p}tv_grupos` WHERE id = ?", [$idPrevia]);
            if (!$grupoRow) return $err('Grupo não encontrado.', 404);
            // Dispositivo sintético do grupo: nível grupo > geral.
            $payload = tvResolverConteudoDispositivo($conn, $p, $config,
                ['id' => 0, 'grupo_id' => $idPrevia, 'campanha_id' => 0, 'playlist_id' => 0]);
            $chaveGrupo = ($payload['fonte'] ?? '') . ':'
                . (int)($payload['campanha']['id'] ?? $payload['playlist']['id'] ?? 0);
            $membros = [];
            foreach (pdvDbAll($conn, "SELECT d.*, g.nome AS grupo_nome,
                    pl.nome AS playlist_nome, c.nome AS campanha_nome
                 FROM `{$p}tv_dispositivos` d
                 LEFT JOIN `{$p}tv_grupos` g ON g.id = d.grupo_id
                 LEFT JOIN `{$p}tv_playlists` pl ON pl.id = d.playlist_id
                 LEFT JOIN `{$p}tv_campanhas` c ON c.id = d.campanha_id
                 WHERE d.grupo_id = ? ORDER BY d.nome, d.id", [$idPrevia]) as $m) {
                $resumo = tvResumoAtualDispositivo($conn, $p, $config, $m);
                $chaveM = $resumo['fonte'] . ':'
                    . (int)($resumo['campanha_id'] ?? 0);
                if ($resumo['fonte'] === 'playlist') {
                    $pl = tvResolverConteudoDispositivo($conn, $p, $config, $m);
                    $chaveM = 'playlist:' . (int)($pl['playlist']['id'] ?? 0);
                }
                $membros[] = ['id' => (int)$m['id'], 'nome' => (string)$m['nome'],
                    'online' => tvDispositivoNormalizar($m)['online'] ?? false,
                    'exibindo' => $resumo,
                    'divergente' => $chaveM !== $chaveGrupo];
            }
            $payload['previa_info'] = $basePrevia + [
                'nome' => (string)$grupoRow['nome'],
                'passando_agora' => !empty($payload['itens']),
                'motivo' => $payload['resolucao']['motivo'] ?? '',
                'dispositivos' => $membros,
                'divergentes' => count(array_filter($membros, fn($x) => $x['divergente']))];
            return [200, $payload];
        }
        // campanha: conteúdo dela + se está passando agora.
        $camp = pdvDbOne($conn, "SELECT * FROM `{$p}tv_campanhas` WHERE id = ?", [$idPrevia]);
        if (!$camp) return $err('Campanha não encontrada.', 404);
        $itens = array_map('tvCampanhaItemNormalizar', pdvDbAll($conn,
            "SELECT * FROM `{$p}tv_campanha_itens` WHERE campanha_id = ? AND ativo = 1
             ORDER BY ordem, id", [$idPrevia]));
        $hoje = date('Y-m-d');
        $motivosFora = [];
        if (empty($camp['ativa'])) $motivosFora[] = 'campanha inativa';
        if (!empty($camp['inicio']) && $camp['inicio'] > $hoje) $motivosFora[] = 'vigência ainda não começou';
        if (!empty($camp['fim']) && $camp['fim'] < $hoje) $motivosFora[] = 'vigência encerrada';
        if (!tvAgendaOk($camp)) $motivosFora[] = 'fora da agenda (dias/horário)';
        if (!$itens) $motivosFora[] = 'sem item ativo';
        $destinoTipo = (string)($camp['destino_tipo'] ?? '') ?: 'todos';
        return [200, tvAnexarLayoutClima(['fonte' => 'campanha', 'playlist' => null,
            'campanha' => ['id' => (int)$camp['id'], 'nome' => (string)$camp['nome'],
                'prioridade' => (int)$camp['prioridade'],
                'destino_tipo' => $destinoTipo,
                'destino_id' => isset($camp['destino_id']) && $camp['destino_id'] !== null
                    ? (int)$camp['destino_id'] : null],
            'resolucao' => ['nivel' => $destinoTipo,
                'motivo' => $motivosFora
                    ? 'não está passando agora: ' . implode('; ', $motivosFora)
                    : 'passando agora no destino dela (dispositivo > grupo > geral)'],
            'fundo' => tvFundoNormalizar($camp), 'itens' => $itens,
            'config' => $config, 'gerado_em' => date('c'),
            'previa_info' => $basePrevia + ['nome' => (string)$camp['nome'],
                'passando_agora' => !$motivosFora,
                'motivo' => $motivosFora
                    ? 'não está passando agora: ' . implode('; ', $motivosFora)
                    : 'passando agora no destino dela']],
            $conn, $p, $config, tvResolverLayout($conn, $p, null, $camp))];
    }
    case 'tv/midia/biblioteca': {
        $buscaMidia = mb_strtolower(trim((string)($query['busca'] ?? $body['busca'] ?? '')));
        $linhas = pdvDbAll($conn, "SELECT * FROM `{$p}tv_midia`
            ORDER BY created_at DESC, id DESC LIMIT 300");
        $midias = []; $vistos = [];
        foreach ($linhas as $r) {
            $vistos[(string)$r['arquivo']] = true;
            $midias[] = ['id' => (int)$r['id'], 'nome' => (string)($r['nome'] ?? $r['arquivo']),
                'arquivo' => (string)$r['arquivo'], 'url' => (string)$r['url'],
                'tipo' => (string)$r['tipo'],
                'tamanho_bytes' => (int)$r['tamanho_bytes'],
                'origem' => (string)$r['origem'],
                'padrao' => (string)$r['url'] === (string)($config['imagem_padrao_url'] ?? ''),
                'criado_em' => (string)$r['created_at']];
        }
        // Arquivos enviados antes da biblioteca existir também aparecem.
        $rootReal = resolveEffectiveMaposRoot(trim((string)($inst['mapos_root_path'] ?? '')));
        $dirMidia = $rootReal ? $rootReal . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'pm-tv' : '';
        if ($dirMidia !== '' && is_dir($dirMidia)) {
            $limites = tvMidiaLimites();
            foreach (scandir($dirMidia) ?: [] as $arq) {
                if (isset($vistos[$arq]) || $arq === '.' || $arq === '..') continue;
                $ext = strtolower(pathinfo($arq, PATHINFO_EXTENSION));
                $tipoArq = in_array($ext, $limites['extensoes_imagem'], true) ? 'imagem'
                    : (in_array($ext, $limites['extensoes_video'], true) ? 'video' : null);
                if ($tipoArq === null) continue;
                $caminho = $dirMidia . DIRECTORY_SEPARATOR . $arq;
                $midias[] = ['id' => 0, 'nome' => $arq, 'arquivo' => $arq,
                    'url' => 'uploads/pm-tv/' . $arq, 'tipo' => $tipoArq,
                    'tamanho_bytes' => (int)@filesize($caminho),
                    'origem' => 'upload',
                    'padrao' => ('uploads/pm-tv/' . $arq) === (string)($config['imagem_padrao_url'] ?? ''),
                    'criado_em' => date('Y-m-d H:i:s', (int)@filemtime($caminho))];
            }
        }
        if ($buscaMidia !== '') {
            $midias = array_values(array_filter($midias, fn($m) =>
                str_contains(mb_strtolower($m['nome'] . ' ' . $m['url'] . ' ' . $m['tipo'] . ' ' . $m['origem']), $buscaMidia)));
        }
        $usosMidia = tvMidiaUsos($conn, $p, $config);
        $orfas = 0;
        foreach ($midias as &$mRef) {
            $mRef['usos'] = $usosMidia[$mRef['url']] ?? [];
            $mRef['orfa'] = $mRef['usos'] === [];
            if ($mRef['orfa']) $orfas++;
        }
        unset($mRef);
        return [200, ['midias' => $midias, 'orfas' => $orfas, 'limites' => tvMidiaLimites(),
            'imagem_padrao_url' => $config['imagem_padrao_url'] ?? '']];
    }
    case 'tv/midia/url': {
        // Adiciona URL externa à biblioteca reutilizável (sem baixar
        // o arquivo: a TV exibe direto da URL; https recomendado).
        $urlMidia = tvUrlValida($body['url'] ?? null);
        if ($urlMidia === null) return $err('URL de mídia inválida (use http(s)://... ou uploads/pm-tv/...).');
        $tituloMidiaUrl = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 180);
        tvMidiaRegistrar($conn, $p, $urlMidia, $tituloMidiaUrl, 'url', $usuarioId, $usuarioNome);
        $rowMidia = pdvDbOne($conn, "SELECT * FROM `{$p}tv_midia` WHERE url = ? LIMIT 1", [$urlMidia]);
        return [201, ['url' => $urlMidia,
            'tipo' => tvMidiaTipoPorUrl($urlMidia) ?? 'imagem',
            'nome' => $rowMidia['nome'] ?? $tituloMidiaUrl,
            'aviso' => str_starts_with($urlMidia, 'http://')
                ? 'URL http: em base https o navegador pode bloquear (mixed content). Prefira https ou importe o arquivo.'
                : null]];
    }
    case 'tv/midia/padrao': {
        // Imagem padrão: mesma chave da central de configurações
        // (imagem_padrao_url), gravada com auditoria. Vazio limpa.
        $urlPadraoBruta = trim((string)($body['url'] ?? ''));
        $urlPadrao = $urlPadraoBruta === '' ? '' : tvUrlValida($urlPadraoBruta);
        if ($urlPadrao === null) return $err('URL da imagem padrão inválida (http(s) ou uploads/pm-tv/...).');
        if ($urlPadrao !== '' && tvMidiaTipoPorUrl($urlPadrao) === 'video') {
            return $err('A imagem padrão precisa ser imagem, não vídeo.');
        }
        if ($urlPadrao !== '') {
            tvMidiaRegistrar($conn, $p, $urlPadrao, 'Imagem padrão', 'url', $usuarioId, $usuarioNome);
        }
        ensureModuleConfigSchema($db);
        $valorJsonPadrao = json_encode($urlPadrao, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $atualizadoPor = $usuarioNome !== '' ? $usuarioNome : 'admin da base';
        if ($db->driver === 'sqlite') {
            $stPadrao = $db->prepare('INSERT INTO ext_module_config_values
                (installation_id, module_slug, config_key, value_json, updated_by, updated_at)
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                ON CONFLICT(installation_id, module_slug, config_key)
                DO UPDATE SET value_json = excluded.value_json,
                    updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP');
        } else {
            $stPadrao = $db->prepare('INSERT INTO ext_module_config_values
                (installation_id, module_slug, config_key, value_json, updated_by)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE value_json = VALUES(value_json),
                    updated_by = VALUES(updated_by)');
        }
        $slugPadrao = 'mapos-tv-corporativa';
        $chavePadrao = 'imagem_padrao_url';
        $stPadrao->bind_param('issss', $instId, $slugPadrao, $chavePadrao, $valorJsonPadrao, $atualizadoPor);
        $stPadrao->execute();
        $stPadrao->close();
        try {
            $stAudit = $db->prepare('INSERT INTO ext_module_config_audit
                (installation_id, module_slug, config_key, old_value_json, new_value_json, usuario_id, usuario_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            $antigoJson = json_encode((string)($config['imagem_padrao_url'] ?? ''),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $uidAudit = $usuarioId ?: null;
            $stAudit->bind_param('issssis', $instId, $slugPadrao, $chavePadrao,
                $antigoJson, $valorJsonPadrao, $uidAudit, $usuarioNome);
            $stAudit->execute();
            $stAudit->close();
        } catch (Throwable $e) { /* auditoria acessória */ }
        return [200, ['imagem_padrao_url' => $urlPadrao]];
    }
    case 'tv/midia/renomear': {
        $idMidia = (int)($body['id'] ?? 0);
        $nomeMidia = mb_substr(trim((string)($body['nome'] ?? '')), 0, 180);
        if (!$idMidia || $nomeMidia === '') return $err('Informe id e o novo nome da mídia.');
        if (!pdvDbOne($conn, "SELECT id FROM `{$p}tv_midia` WHERE id = ?", [$idMidia])) {
            return $err('Mídia não encontrada na biblioteca.', 404);
        }
        pdvDbExec($conn, "UPDATE `{$p}tv_midia` SET nome = ? WHERE id = ?", [$nomeMidia, $idMidia]);
        return [200, ['renomeada' => true, 'id' => $idMidia, 'nome' => $nomeMidia]];
    }
    case 'tv/midia/excluir': {
        // Excluir trava se a mídia está em uso (quebraria a tela);
        // confirmar=1 exclui mesmo assim. Arquivo local sai do disco.
        $idMidia = (int)($body['id'] ?? 0);
        $urlMidiaEx = trim((string)($body['url'] ?? ''));
        $rowMidiaEx = $idMidia > 0
            ? pdvDbOne($conn, "SELECT * FROM `{$p}tv_midia` WHERE id = ?", [$idMidia])
            : ($urlMidiaEx !== '' ? pdvDbOne($conn, "SELECT * FROM `{$p}tv_midia` WHERE url = ?", [$urlMidiaEx]) : null);
        $urlAlvo = $rowMidiaEx ? (string)$rowMidiaEx['url'] : $urlMidiaEx;
        if ($urlAlvo === '') return $err('Informe a mídia (id ou url).');
        $usosEx = tvMidiaUsos($conn, $p, $config)[$urlAlvo] ?? [];
        if ($usosEx !== [] && empty($body['confirmar'])) {
            return [409, ['code' => 'MIDIA_EM_USO',
                'message' => 'Mídia em uso em: ' . implode('; ', $usosEx)
                    . '. Tire dos itens ou confirme a exclusão mesmo assim.',
                'usos' => $usosEx]];
        }
        if ($rowMidiaEx) {
            pdvDbExec($conn, "DELETE FROM `{$p}tv_midia` WHERE id = ?", [(int)$rowMidiaEx['id']]);
        }
        $arquivoRemovido = false;
        if (str_starts_with($urlAlvo, 'uploads/pm-tv/')) {
            $rootEx = resolveEffectiveMaposRoot(trim((string)($inst['mapos_root_path'] ?? '')));
            $caminhoEx = $rootEx ? $rootEx . DIRECTORY_SEPARATOR . 'uploads'
                . DIRECTORY_SEPARATOR . 'pm-tv' . DIRECTORY_SEPARATOR . basename($urlAlvo) : '';
            if ($caminhoEx !== '' && is_file($caminhoEx)) {
                $arquivoRemovido = @unlink($caminhoEx);
            }
        }
        return [200, ['excluida' => true, 'url' => $urlAlvo,
            'arquivo_removido' => $arquivoRemovido, 'usos' => $usosEx]];
    }
    case 'tv/midia/conferir': {
        // Conferência no admin: uma mídia (url) ou a biblioteca toda
        // (até 100; URL externa pode demorar — timeout de 5s cada).
        $rootConf = resolveEffectiveMaposRoot(trim((string)($inst['mapos_root_path'] ?? ''))) ?: '';
        $urlConf = trim((string)($body['url'] ?? ''));
        if ($urlConf !== '') {
            $r = tvMidiaConferir($urlConf, $rootConf);
            return [200, ['url' => $urlConf, 'ok' => $r['ok'], 'detalhe' => $r['detalhe']]];
        }
        $resultados = []; $quebradas = 0;
        foreach (pdvDbAll($conn, "SELECT id, nome, url FROM `{$p}tv_midia` ORDER BY id LIMIT 100") as $r) {
            $c = tvMidiaConferir((string)$r['url'], $rootConf);
            if (!$c['ok']) $quebradas++;
            $resultados[] = ['id' => (int)$r['id'], 'nome' => (string)$r['nome'],
                'url' => (string)$r['url'], 'ok' => $c['ok'], 'detalhe' => $c['detalhe']];
        }
        return [200, ['conferidas' => count($resultados), 'quebradas' => $quebradas,
            'resultados' => $resultados]];
    }
    case 'tv/midia/limpar_orfas': {
        $usosLimpar = tvMidiaUsos($conn, $p, $config);
        $rootLimpar = resolveEffectiveMaposRoot(trim((string)($inst['mapos_root_path'] ?? '')));
        $removidas = [];
        foreach (pdvDbAll($conn, "SELECT * FROM `{$p}tv_midia` ORDER BY id") as $r) {
            if (!empty($usosLimpar[(string)$r['url']])) continue;
            pdvDbExec($conn, "DELETE FROM `{$p}tv_midia` WHERE id = ?", [(int)$r['id']]);
            if (str_starts_with((string)$r['url'], 'uploads/pm-tv/') && $rootLimpar) {
                $caminhoLimpar = $rootLimpar . DIRECTORY_SEPARATOR . 'uploads'
                    . DIRECTORY_SEPARATOR . 'pm-tv' . DIRECTORY_SEPARATOR . basename((string)$r['url']);
                if (is_file($caminhoLimpar)) @unlink($caminhoLimpar);
            }
            $removidas[] = ['id' => (int)$r['id'], 'nome' => (string)$r['nome'], 'url' => (string)$r['url']];
        }
        return [200, ['removidas' => $removidas, 'total' => count($removidas)]];
    }
    case 'tv/midia/upload': {
        $nome = trim((string)($body['nome'] ?? ''));
        $b64 = trim((string)($body['conteudo_base64'] ?? $body['base64'] ?? ''));
        if ($nome === '' || $b64 === '') return $err('Envie nome e conteudo_base64 da mídia.');
        if (preg_match('#^data:[^;]+;base64,#', $b64)) $b64 = (string)preg_replace('#^data:[^;]+;base64,#', '', $b64);
        $limites = tvMidiaLimites();
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        $tipoMidia = in_array($ext, $limites['extensoes_imagem'], true) ? 'imagem'
            : (in_array($ext, $limites['extensoes_video'], true) ? 'video' : null);
        if ($tipoMidia === null) {
            return $err('Extensão não permitida. Imagem: ' . implode(', ', $limites['extensoes_imagem'])
                . '; vídeo: ' . implode(', ', $limites['extensoes_video']) . '.');
        }
        // Teto antes de decodificar: base64 tem ~4/3 do tamanho real.
        if (strlen($b64) > (int)(($limites['max_bytes'] * 4 / 3) + 1024)) {
            return $err('Mídia acima do limite de ' . (int)($limites['max_bytes'] / 1048576) . ' MB.', 413);
        }
        $binario = base64_decode($b64, true);
        if ($binario === false || $binario === '') return $err('Conteúdo base64 inválido.');
        if (strlen($binario) > $limites['max_bytes']) {
            return $err('Mídia acima do limite de ' . (int)($limites['max_bytes'] / 1048576) . ' MB.', 413);
        }
        // Confere o conteúdo real contra a extensão (anti disfarce).
        if (class_exists('finfo')) {
            $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($binario);
            $mimesOk = $tipoMidia === 'imagem'
                ? ['image/jpeg', 'image/png', 'image/gif', 'image/webp']
                : ['video/mp4', 'video/webm', 'video/quicktime', 'application/octet-stream'];
            if (!in_array($mime, $mimesOk, true)) {
                return $err('Conteúdo do arquivo não corresponde a ' . $tipoMidia . ' (' . $mime . ').');
            }
        }
        $rootReal = resolveEffectiveMaposRoot(trim((string)($inst['mapos_root_path'] ?? '')));
        if (!$rootReal || !is_dir($rootReal)) {
            return [502, ['code' => 'BASE_PATH_UNREACHABLE', 'message' => 'Pasta da base inacessível ao Painel para gravar a mídia (verifique caminho da base em Ambientes).']];
        }
        $dir = $rootReal . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'pm-tv';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return [502, ['code' => 'UPLOAD_WRITE_FAILED', 'message' => 'Sem permissão para criar uploads/pm-tv na base.']];
        }
        // Nunca executar código a partir da pasta pública de mídia.
        if (!is_file($dir . DIRECTORY_SEPARATOR . '.htaccess')) {
            @file_put_contents($dir . DIRECTORY_SEPARATOR . '.htaccess',
                "Options -ExecCGI\nphp_admin_flag engine off\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|asp|aspx|jsp|shtml)$\">\n  Require all denied\n</FilesMatch>\n");
        }
        if (!is_file($dir . DIRECTORY_SEPARATOR . 'index.html')) {
            @file_put_contents($dir . DIRECTORY_SEPARATOR . 'index.html', '');
        }
        // Nome pelo conteúdo: importar a mesma imagem de novo
        // reaproveita o arquivo/biblioteca em vez de duplicar.
        $arquivo = 'tv-' . substr(sha1($binario), 0, 20) . '.' . $ext;
        $reutilizada = is_file($dir . DIRECTORY_SEPARATOR . $arquivo);
        if (!$reutilizada && !safeWriteFile($dir . DIRECTORY_SEPARATOR . $arquivo, $binario)) {
            return [502, ['code' => 'UPLOAD_WRITE_FAILED', 'message' => 'Falha ao gravar a mídia em uploads/pm-tv na base (permissão de escrita).']];
        }
        $origemMidia = in_array(($body['origem'] ?? ''), ['upload', 'editor'], true)
            ? (string)$body['origem'] : 'upload';
        $tituloMidia = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 180);
        try {
            pdvDbExec($conn, "INSERT INTO `{$p}tv_midia`
                (nome, arquivo, url, tipo, tamanho_bytes, origem, criado_por, criado_por_nome)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE nome = VALUES(nome), origem = VALUES(origem)",
                [$tituloMidia !== '' ? $tituloMidia : $nome, $arquivo,
                 'uploads/pm-tv/' . $arquivo, $tipoMidia, strlen($binario),
                 $origemMidia, $usuarioId ?: null, $usuarioNome ?: null]);
        } catch (Throwable $e) { /* biblioteca é registro; arquivo já gravado */ }
        return [201, ['url' => 'uploads/pm-tv/' . $arquivo, 'nome_arquivo' => $arquivo,
            'tipo' => $tipoMidia, 'tamanho_bytes' => strlen($binario),
            'origem' => $origemMidia, 'reutilizada' => $reutilizada,
            'limite_bytes' => $limites['max_bytes']]];
    }
    }
    return $err('Rota de TV Corporativa não encontrada.', 404);
    } catch (Throwable $e) {
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel: ' . $e->getMessage()]];
    } finally {
        $conn->close();
    }
}


/**
 * Rotas PÚBLICAS da TV (sem chave de módulo): tv/vincular, tv/exibir,
 * tv/heartbeat, tv/exibir/registrar. Despachadas em api/modulos.php
 * antes da autenticação por chave (padrão health), com autenticação
 * própria validada aqui:
 * - vínculo por PIN: código público do dispositivo + PIN numérico
 *   (password_hash; 5 erros bloqueiam o PIN por 15 min);
 * - vínculo por QR/código: token tv1.<instalação>.<segredo> ou
 *   código manual <instalação>-XXXXXXXX, uso único, expira em 30 min;
 * - exibição/heartbeat/registro: token de sessão do dispositivo
 *   (só o SHA-256 fica no banco), revogável no admin.
 * Rate-limit por IP nas falhas (20/15 min em tv_acessos) e resposta
 * genérica em credencial inválida (não revela se o dispositivo
 * existe). Só devolve o conteúdo da TV daquele dispositivo.
 * IP/UA do aparelho vêm declarados pela página pública da base
 * (dispositivo_ip/dispositivo_ua), pois quem chama o Painel é o
 * servidor da base; o IP real da conexão entra no rate-limit junto.
 */
function moduleApiTvPublica(LocalDbAdapter $db, array $cfg, string $route, string $method,
        array $body, array $query, string $ipReal, string $uaReal): ?array {
    $rotas = ['tv/vincular', 'tv/exibir', 'tv/heartbeat', 'tv/exibir/registrar'];
    if (!in_array($route, $rotas, true)) return null;
    if ($method !== 'POST') {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use POST nesta rota.']];
    }
    $err = fn(string $msg, int $status = 401) => [$status,
        ['code' => $status === 429 ? 'RATE_LIMITED' : 'UNAUTHORIZED', 'message' => $msg]];
    $ipDeclarado = trim((string)($body['dispositivo_ip'] ?? ''));
    $ip = filter_var($ipDeclarado, FILTER_VALIDATE_IP) ? $ipDeclarado : $ipReal;
    $ua = mb_substr(trim((string)($body['dispositivo_ua'] ?? '')) ?: $uaReal, 0, 255);
    $geo = tvGeoNormalizar($body);
    $fingerprint = mb_substr(preg_replace('/[^A-Za-z0-9\-_]/', '',
        (string)($body['fingerprint'] ?? '')) ?? '', 0, 128);

    // Instalação vem do prefixo do código/token (não é segredo).
    // Primeiro identificador NÃO vazio: o controller da base sempre
    // manda os campos (vazios quando nao usados) e ?? pegaria o vazio,
    // recusando PIN/codigo validos ("Codigo invalido" ao associar).
    $identificador = '';
    foreach (['token', 'token_vinculo', 'codigo_vinculo', 'codigo_dispositivo'] as $campoId) {
        $valorId = strtoupper(trim((string)($body[$campoId] ?? '')));
        if ($valorId !== '') { $identificador = $valorId; break; }
    }
    $instId = tvInstalacaoDoCodigoPublico($identificador);
    if ($instId <= 0) return $err('Código inválido. Confira o código da TV e tente de novo.');
    $st = $db->prepare('SELECT i.* FROM ext_installations i
        JOIN ext_modules m ON m.slug = ?
        JOIN ext_module_deployments d ON d.module_id = m.id AND d.installation_id = i.id
        WHERE i.id = ? AND d.status = ? AND d.connection_status = ? LIMIT 1');
    $slugTv = 'mapos-tv-corporativa';
    $statusAtivo = 'active';
    $conectado = 'connected';
    $st->bind_param('siss', $slugTv, $instId, $statusAtivo, $conectado);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: null;
    $st->close();
    if (!$inst) return $err('TV Corporativa não está ativa nesta instalação.', 403);
    $config = tvConfig($db, $inst);
    $conn = baseDbConnection($inst);
    if (!$conn) {
        return [502, ['code' => 'BASE_DB_UNREACHABLE',
            'message' => 'Banco da base inacessível ao Painel no momento.']];
    }
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    try {
        ensureTvSchema($conn, $p);
        // Rate-limit de falhas por IP (declarado e real).
        foreach (array_unique([$ip, $ipReal]) as $ipLimite) {
            if ($ipLimite === '') continue;
            $falhas = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}tv_acessos`
                WHERE ip = ? AND tipo IN ('vinculo_falha', 'exibir_falha')
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [$ipLimite]);
            if ((int)($falhas['n'] ?? 0) >= 20) {
                return $err('Muitas tentativas. Aguarde alguns minutos e tente de novo.', 429);
            }
        }

        if ($route === 'tv/vincular') {
            $disp = null;
            $via = '';
            $tokenVinculo = trim((string)($body['token_vinculo'] ?? ''));
            $codigoVinculo = strtoupper(trim((string)($body['codigo_vinculo'] ?? '')));
            $codigoDisp = strtoupper(trim((string)($body['codigo_dispositivo'] ?? '')));
            $pin = trim((string)($body['pin'] ?? ''));
            if ($tokenVinculo !== '' || $codigoVinculo !== '') {
                $via = $tokenVinculo !== '' ? 'qr' : 'codigo';
                $hash = hash('sha256', $tokenVinculo !== '' ? $tokenVinculo : $codigoVinculo);
                $coluna = $tokenVinculo !== '' ? 'vinculo_token_hash' : 'vinculo_codigo_hash';
                $disp = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos`
                    WHERE `{$coluna}` = ? AND ativo = 1 LIMIT 1", [$hash]);
                if ($disp && (!empty($disp['vinculo_expira_em'])
                        && strtotime((string)$disp['vinculo_expira_em']) < time())) {
                    $disp = null; // expirado: resposta genérica abaixo
                }
            } elseif ($codigoDisp !== '' && $pin !== '') {
                $via = 'pin';
                $candidato = pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos`
                    WHERE codigo = ? AND ativo = 1 LIMIT 1", [$codigoDisp]);
                if ($candidato && !empty($candidato['pin_bloqueado_ate'])
                        && strtotime((string)$candidato['pin_bloqueado_ate']) > time()) {
                    tvRegistrarAcesso($conn, $p, (int)$candidato['id'], 'vinculo_falha',
                        $ip, $ua, $geo, 'PIN bloqueado temporariamente');
                    return $err('PIN bloqueado por tentativas. Aguarde alguns minutos ou peça um novo código no admin.', 429);
                }
                if ($candidato && !empty($candidato['pin_hash'])
                        && preg_match('/^\d{4,8}$/', $pin)
                        && password_verify($pin, (string)$candidato['pin_hash'])) {
                    $disp = $candidato;
                } elseif ($candidato) {
                    $tentativas = (int)$candidato['pin_tentativas'] + 1;
                    $bloqueio = $tentativas >= 5
                        ? date('Y-m-d H:i:s', time() + 900) : null;
                    pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos`
                        SET pin_tentativas = ?, pin_bloqueado_ate = ? WHERE id = ?",
                        [$bloqueio ? 0 : $tentativas, $bloqueio, (int)$candidato['id']]);
                    tvRegistrarAcesso($conn, $p, (int)$candidato['id'], 'vinculo_falha',
                        $ip, $ua, $geo, 'PIN incorreto' . ($bloqueio ? ' (bloqueado 15 min)' : ''));
                    return $err($bloqueio
                        ? 'PIN incorreto. Bloqueado por 15 minutos após várias tentativas.'
                        : 'Código ou PIN incorreto. Confira e tente de novo.',
                        $bloqueio ? 429 : 401);
                }
            }
            if (!$disp) {
                tvRegistrarAcesso($conn, $p, null, 'vinculo_falha', $ip, $ua, $geo,
                    'Vínculo recusado (' . ($via ?: 'sem credencial') . ')');
                return $err('Código inválido ou expirado. Peça um novo código/QR no admin da TV.');
            }
            // Sessão de exibição: token novo invalida a sessão anterior
            // do mesmo dispositivo; vínculo é de uso único.
            $token = 'tv1.' . $instId . '.' . bin2hex(random_bytes(24));
            pdvDbExec($conn, "UPDATE `{$p}tv_dispositivos` SET token_hash = ?,
                token_criado_em = NOW(), vinculo_token_hash = NULL,
                vinculo_codigo_hash = NULL, vinculo_expira_em = NULL,
                pin_tentativas = 0, pin_bloqueado_ate = NULL
                WHERE id = ?",
                [hash('sha256', $token), (int)$disp['id']]);
            // Mesmo aparelho já cadastrado em outro registro: mescla
            // nele (este cadastro, escolhido pelo admin, é o principal).
            tvDispositivoIdentificadorGravar($conn, $p, (int)$disp['id'],
                $fingerprint, tvFingerprintServidor($ip, $ua));
            if ($fingerprint !== '') $disp['fingerprint'] = $fingerprint;
            tvAtualizarPresenca($conn, $p, $disp, $ip, $ua, $geo, true);
            tvRegistrarAcesso($conn, $p, (int)$disp['id'], 'vinculo_' . $via, $ip, $ua, $geo,
                'Dispositivo vinculado via ' . $via);
            return [200, ['token' => $token,
                'dispositivo' => ['id' => (int)$disp['id'], 'codigo' => (string)$disp['codigo'],
                    'nome' => (string)$disp['nome'], 'local' => $disp['local'] ?? null],
                'config' => $config]];
        }

        // exibir / heartbeat / registrar: token de sessão do dispositivo.
        $token = trim((string)($body['token'] ?? ''));
        $disp = $token !== '' ? pdvDbOne($conn, "SELECT * FROM `{$p}tv_dispositivos`
            WHERE token_hash = ? AND ativo = 1 LIMIT 1", [hash('sha256', $token)]) : null;
        if (!$disp) {
            tvRegistrarAcesso($conn, $p, null, 'exibir_falha', $ip, $ua, $geo,
                'Token de exibição inválido/revogado');
            return $err('Sessão da TV inválida ou revogada. Vincule o dispositivo de novo.');
        }
        if ($fingerprint !== '') {
            tvDispositivoIdentificadorGravar($conn, $p, (int)$disp['id'],
                $fingerprint, tvFingerprintServidor($ip, $ua));
        }
        tvAtualizarPresenca($conn, $p, $disp, $ip, $ua, $geo, true);
        if ($route === 'tv/heartbeat') {
            try {
                $comunicacaoHb = comunicacaoParaDispositivo($conn, $p, $disp, $db, $inst);
            } catch (Throwable $e) {
                $comunicacaoHb = [];
            }
            return [200, ['online' => true, 'servidor_em' => date('c'),
                'comunicacao' => $comunicacaoHb,
                'dispositivo' => ['id' => (int)$disp['id'], 'nome' => (string)$disp['nome']]]];
        }
        if ($route === 'tv/exibir/registrar') {
            $playlistId = isset($body['playlist_id']) && (int)$body['playlist_id'] > 0
                ? (int)$body['playlist_id'] : null;
            $itemId = isset($body['item_id']) && (int)$body['item_id'] > 0
                ? (int)$body['item_id'] : null;
            $campanhaId = isset($body['campanha_id']) && (int)$body['campanha_id'] > 0
                ? (int)$body['campanha_id'] : null;
            $campanhaItemId = isset($body['campanha_item_id']) && (int)$body['campanha_item_id'] > 0
                ? (int)$body['campanha_item_id'] : null;
            if ($playlistId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_playlists` WHERE id = ?", [$playlistId])) $playlistId = null;
            if ($itemId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_itens` WHERE id = ?", [$itemId])) $itemId = null;
            if ($campanhaId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanhas` WHERE id = ?", [$campanhaId])) $campanhaId = null;
            if ($campanhaItemId && !pdvDbOne($conn, "SELECT id FROM `{$p}tv_campanha_itens` WHERE id = ?", [$campanhaItemId])) $campanhaItemId = null;
            $id = pdvDbExec($conn, "INSERT INTO `{$p}tv_exibicoes`
                (playlist_id, item_id, campanha_id, campanha_item_id, dispositivo_id, origem, ip)
                VALUES (?, ?, ?, ?, ?, 'tv', ?)",
                [$playlistId, $itemId, $campanhaId, $campanhaItemId, (int)$disp['id'], $ip]);
            return [201, ['id' => $id, 'exibido_em' => date('Y-m-d H:i:s')]];
        }
        // tv/exibir: conteúdo resolvido (campanha > playlist) + presença.
        // Log de acesso sem inundar: só IP novo ou 10 min do último.
        $ultimoLog = pdvDbOne($conn, "SELECT ip, created_at FROM `{$p}tv_acessos`
            WHERE dispositivo_id = ? AND tipo = 'exibir' ORDER BY id DESC LIMIT 1",
            [(int)$disp['id']]);
        if (!$ultimoLog || (string)($ultimoLog['ip'] ?? '') !== (string)$ip
                || strtotime((string)$ultimoLog['created_at']) < time() - 600) {
            tvRegistrarAcesso($conn, $p, (int)$disp['id'], 'exibir', $ip, $ua, $geo,
                'Exibição aberta/atualizada');
        }
        tvGarantirPadroes($conn, $p, $config);
        $conteudo = tvResolverConteudoDispositivo($conn, $p, $config, $disp);
        if (tvLayoutPrecisaClima($conteudo['layout'] ?? null)
            && empty($conteudo['clima'])) {
            $conteudo['clima'] = tvClima($conn, $p, $config, $disp, $ip);
        }
        $conteudo['dispositivo'] = ['id' => (int)$disp['id'],
            'codigo' => (string)$disp['codigo'], 'nome' => (string)$disp['nome'],
            'local' => $disp['local'] ?? null,
            'tipo' => in_array(($disp['tipo'] ?? 'tv'), ['tv', 'pdv'], true)
                ? (string)$disp['tipo'] : 'tv'];
        try {
            $conteudo['comunicacao'] = comunicacaoParaDispositivo($conn, $p, $disp, $db, $inst);
        } catch (Throwable $e) {
            $conteudo['comunicacao'] = [];
        }
        return [200, $conteudo];
    } catch (Throwable $e) {
        return [500, ['code' => 'INTERNAL',
            'message' => 'Erro tratado no Painel: ' . $e->getMessage()]];
    } finally {
        $conn->close();
    }
}
