<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: pdv-api
 * PDV/Frente de Caixa: handler da API de módulos (moduleApiPdv).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


function moduleApiPdv(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'pdv/')) return null;
    $gate = moduleRouteSlugGate($route, (string)($ctx['module_slug'] ?? ''));
    if ($gate !== null) return $gate;

    $metodos = [
        'pdv/estado' => ['GET'], 'pdv/caixa/abrir' => ['POST'], 'pdv/caixa/fechar' => ['POST'],
        'pdv/movimentacao' => ['POST'], 'pdv/produtos' => ['GET'], 'pdv/clientes' => ['GET'],
        'pdv/venda/finalizar' => ['POST'], 'pdv/venda/cancelar' => ['POST'],
        'pdv/importar_pedido' => ['GET', 'POST'], 'pdv/importar_os' => ['GET', 'POST'],
        'pdv/vendas' => ['GET'], 'pdv/admin/resumo' => ['GET'], 'pdv/relatorios' => ['GET'],
        'pdv/admin/config' => ['GET', 'POST'], 'pdv/admin/terminais' => ['GET'],
        'pdv/admin/caixas' => ['POST'], 'pdv/admin/terminais/salvar' => ['POST'],
        'pdv/admin/turno/fechar_offline' => ['POST'],
        // Redução Z + verificação dos fechamentos (v1.6.46, só pmPdvAdmin).
        'pdv/admin/fechamentos' => ['GET'],
        'pdv/admin/fechamentos/detalhe' => ['GET'],
        'pdv/admin/fechamentos/conferir' => ['POST'],
        'pdv/admin/reducao_z' => ['GET'],
        'pdv/admin/terminais/token' => ['POST'],
        'pdv/cache' => ['GET'], 'pdv/sync' => ['POST'],
        'pdv/sync/conflitos' => ['GET'], 'pdv/sync/resolver' => ['POST'],
        'pdv/sync/relatorio' => ['GET'],
        'pdv/usuario_email' => ['POST'], 'pdv/usuario_login' => ['POST'], 'pdv/login_teste' => ['POST'],
        // Operadores + senha de acesso do PDV (v1.6.46, só pmPdvAdmin).
        'pdv/admin/operadores' => ['GET'],
        'pdv/admin/operadores/senha' => ['POST'],
        'pdv/admin/operadores/senha/remover' => ['POST'],
        // Gateways futuros (v1.3.0): consulta/conciliação de pagamentos.
        'pdv/pagamentos' => ['GET'], 'pdv/pagamentos/estado' => ['POST'],
        // Essenciais 2026-12-12.
        'pdv/suspender' => ['POST'], 'pdv/suspensas' => ['GET'],
        'pdv/suspensa/recuperar' => ['POST'], 'pdv/suspensa/excluir' => ['POST'],
        'pdv/venda/consultar' => ['GET'], 'pdv/venda/devolver' => ['POST'],
        'pdv/vale/consultar' => ['GET'],
        'pdv/pix/qr' => ['POST'], 'pdv/pix/confirmar' => ['POST'],
        'pdv/pix/status' => ['GET'], 'pdv/pix/cancelar' => ['POST'],
        'pdv/leitura_x' => ['GET'], 'pdv/exportar' => ['GET'],
        'pdv/balanca' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de PDV não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }

    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)$ctx['installation_id'];
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $ctxFull = array_merge($ctx, $inst);

    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE',
        'diagnostico' => 'banco_base_' . (baseDbUltimoErro() ?: 'inacessivel'),
        'message' => 'Não foi possível entrar agora. Tente de novo.']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    // Schema/config sao acessorios p/ o login: falha aqui (sem
    // permissao de CREATE, tabela antiga divergente) nao pode
    // virar HTTP 500 INTERNAL no caixa (v1.6.43). Loga e segue
    // com a config padrao; a rota que precisa da tabela acusa
    // o erro dela, nomeado.
    try { ensurePdvSchema($conn, $p); }
    catch (Throwable $e) { error_log('[Painel Master][pdv] ensurePdvSchema: ' . $e->getMessage()); }
    try { $config = pdvLerConfig($conn, $p); }
    catch (Throwable $e) {
        error_log('[Painel Master][pdv] pdvLerConfig: ' . $e->getMessage());
        $config = pdvConfigPadrao();
    }
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioAdmin = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $turnoAbertoDoOperador = function (int $operadorId) use ($conn, $p): ?array {
        if ($operadorId <= 0) return null;
        try {
            return pdvTurnoNormalizar(pdvDbOne($conn,
                "SELECT * FROM `{$p}pdv_turnos` WHERE operador_id = ? AND status = 'aberto' ORDER BY id DESC LIMIT 1",
                [$operadorId]));
        } catch (Throwable $e) {
            error_log('[Painel Master][pdv_login] turno aberto: ' . $e->getMessage());
            return null;
        }
    };

    try {
    switch ($route) {
    case 'pdv/usuario_email': {
        // Login do caixa por ID/crachá (leitor de código de barras,
        // PDV v1.2.0): resolve id -> e-mail SOMENTE server-side, para
        // o controller público pdv_caixa repassar o login à base sem
        // expor o e-mail ao navegador (sem enumeração ID->e-mail).
        // Autenticado pela chave do módulo, como as demais rotas.
        $id = (int)($body['usuario_id'] ?? 0);
        if ($id <= 0) return $err('usuario_id obrigatório.');
        $row = pdvDbOne($conn,
            "SELECT email FROM usuarios WHERE idUsuarios = ? AND COALESCE(situacao,1) = 1 LIMIT 1", [$id]);
        if (!$row || trim((string)($row['email'] ?? '')) === '') {
            return [404, ['code' => 'USUARIO_NAO_ENCONTRADO',
                'message' => 'Usuário não encontrado para o ID informado.']];
        }
        return [200, ['email' => trim((string)$row['email'])]];
    }
    case 'pdv/login_teste': {
        // Diagnóstico gated do login (v1.6.42): ping responde antes
        // do gate de deployment e escondia módulo desconectado; esta
        // rota só passa com chave válida + deployment ativo/conectado
        // + banco da base acessível, sem credencial de operador.
        $comSenha = 0;
        try {
            $r = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}pdv_operador_senhas`");
            $comSenha = (int)($r['n'] ?? 0);
        } catch (Throwable $e) {
            return [502, ['code' => 'BASE_DB_UNREACHABLE',
                'message' => 'Painel não conseguiu ler as senhas de operador no banco desta base.']];
        }
        $bloqueios = 0;
        try {
            $r = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}pdv_login_tentativas`
                WHERE bloqueado_ate > NOW()");
            $bloqueios = (int)($r['n'] ?? 0);
        } catch (Throwable $e) { /* tabela nasce no ensurePdvSchema */ }
        return [200, ['login_pronto' => true,
            'instalacao_id' => (int)($inst['id'] ?? 0),
            'instalacao' => (string)($inst['name'] ?? ''),
            'operadores_com_senha' => $comSenha,
            'limite_login' => pdvLoginLimiteConfig(),
            'bloqueios_ativos' => $bloqueios]];
    }
    case 'pdv/usuario_login': {
        // Login do caixa (decisao do Edgar): SO a SENHA DE ACESSO
        // DO OPERADOR, definida pelo admin em Retaguarda ->
        // Operadores. O validador so resolve o identificador
        // (ID/cracha/CPF/e-mail -> linhas candidatas, duplicados
        // conferidos, ativos primeiro); a senha da base nao entra.
        // Limite de tentativas PROPRIO do PDV (v1.6.35, tabela
        // app_pdv_login_tentativas): nao usa mais o Limite_login
        // nativo (escopo 'usuario' compartilhado com o login do
        // sistema; IP somava caixa+sistema+loja e bloqueava ate
        // 1h sem nem conferir a senha). Diagnostico curto na tela
        // (codigo do motivo) + log completo sem senha/hash/e-mail.
        $ident = trim((string)($body['identificador'] ?? ''));
        $senhaBruta = (string)($body['senha'] ?? '');
        $senha = trim($senhaBruta);
        if ($ident === '' || $senha === '') return $err('Informe o ID do usuário (ou leia o crachá) e a senha.');
        $clienteApp = in_array((string)($body['cliente_app'] ?? ''), ['app_instalado', 'terminal', 'navegador'], true)
            ? (string)$body['cliente_app'] : 'desconhecido';
        // IP do operador informado pelo controller da base (chave
        // do modulo autenticada); sem ele, o endereco da chamada.
        $ip = trim((string)($body['ip'] ?? ''));
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            if (!filter_var($ip, FILTER_VALIDATE_IP)) $ip = '';
        }
        [, $motivoBase, $formato, $legado, $rowDiag, $detalhe, $rowsCandidatos] =
            pdvValidarCredencialUsuario($conn, $ident, $senhaBruta, true);
        if ($motivoBase === 'identidade_banco_erro') {
            error_log('[Painel Master][pdv_login] motivo=identidade_banco_erro instalacao_id=' . (int)($inst['id'] ?? 0));
            return [502, ['code' => 'BASE_DB_UNREACHABLE', 'diagnostico' => 'identidade_banco_erro',
                'message' => 'Não foi possível entrar agora. Tente de novo. (identidade_banco_erro)']];
        }
        if ($motivoBase === 'cpf_sem_coluna') {
            return [401, ['code' => 'LOGIN_INVALIDO', 'diagnostico' => 'cpf_sem_coluna',
                'message' => 'CPF não está disponível nesta base. Entre com ID ou e-mail. (cpf_sem_coluna)']];
        }
        $ativos = array_values(array_filter($rowsCandidatos,
            fn($r) => (int)($r['situacao'] ?? 1) === 1));
        $operadorIdDiag = $ativos ? (int)$ativos[0]['idUsuarios'] : 0;
        $chavesLimite = pdvLoginLimiteChaves($db, (int)($inst['id'] ?? 0),
            $rowsCandidatos, $ident, $ip);
        [$bloqueioSeg, $bloqueioTipo] = pdvLoginLimiteBloqueio($conn, $p, $chavesLimite);
        if ($bloqueioSeg > 0) {
            // Pausa curta do PDV (teto 5 min), nomeada e com o
            // tempo que falta — a senha nem e conferida agora, e
            // isso NAO afeta o login do sistema.
            error_log('[Painel Master][pdv_login] motivo=pdv_bloqueio_' . $bloqueioTipo
                . ' restantes_seg=' . $bloqueioSeg
                . ' operador_id=' . $operadorIdDiag
                . ' cliente=' . $clienteApp
                . ' instalacao_id=' . (int)($inst['id'] ?? 0));
            return [429, ['code' => 'LOGIN_BLOQUEADO',
                'diagnostico' => 'pdv_bloqueio_' . $bloqueioTipo,
                'retry_after_segundos' => $bloqueioSeg,
                'message' => 'Muitas tentativas no caixa. Aguarde ' . $bloqueioSeg
                    . ' s e tente de novo. (pdv_bloqueio_' . $bloqueioTipo . ')']];
        }
        $row = null;
        $metodoLogin = 'senha_pdv';
        $temSenhaPdv = false; $erroBancoSenha = false;
        if ($rowsCandidatos && !$ativos) {
            // So linha(s) inativa(s): antes caia em
            // senha_pdv_nao_definida e o admin redefinia a toa.
            $motivo = 'usuario_inativo';
        } elseif ($ativos) {
            [$rowPdv, $temSenhaPdv, $erroBancoSenha] =
                pdvSenhaAcessoConferir($conn, $p, $rowsCandidatos, $senhaBruta);
            if ($rowPdv) {
                $row = $rowPdv;
                $motivo = 'ok_senha_pdv';
            } else {
                $motivo = $temSenhaPdv ? 'senha_pdv_nao_confere' : 'senha_pdv_nao_definida';
            }
        } else {
            $motivo = $motivoBase;
        }
        if (!$row && $erroBancoSenha) {
            return [502, ['code' => 'BASE_DB_UNREACHABLE', 'diagnostico' => 'senha_pdv_banco_erro',
                'message' => 'Não foi possível entrar agora. Tente de novo. (senha_pdv_banco_erro)']];
        }
        if (!$row) {
            // So senha errada / identificador desconhecido contam
            // no limite; configuracao (sem senha, inativo, formato)
            // nao trava o teste nem o operador legitimo.
            $contaFalha = in_array($motivo,
                ['senha_pdv_nao_confere', 'email_nao_encontrado', 'usuario_nao_encontrado'], true);
            $restantes = null; $pausa = 0;
            if ($contaFalha) {
                [$restantes, $pausa] = pdvLoginLimiteRegistrarFalha($conn, $p, $chavesLimite);
            }
            error_log('[Painel Master][pdv_login] motivo=' . $motivo
                . ' ident_tipo=' . (string)($detalhe['ident_tipo'] ?? '')
                . ' registros=' . (int)($detalhe['registros'] ?? 0)
                . ' operador_id=' . $operadorIdDiag
                . ' senha_definida=' . ($temSenhaPdv ? 'sim' : 'nao')
                . ' senha_chars=' . (int)($detalhe['senha_chars'] ?? 0)
                . ' espacos_borda=' . (!empty($detalhe['espacos_borda']) ? 'sim' : 'nao')
                . ' nao_ascii=' . (!empty($detalhe['nao_ascii']) ? 'sim' : 'nao')
                . ' restantes=' . ($restantes === null ? '-' : (string)$restantes)
                . ' pausa_seg=' . $pausa
                . ' banco=' . (string)($detalhe['banco'] ?? '')
                . ' cliente=' . $clienteApp
                . ' senha_automatica=' . (!empty($body['senha_automatica']) ? 'sim' : 'nao')
                . ' instalacao_id=' . (int)($inst['id'] ?? 0)
                . ' instalacao=' . preg_replace('/\s+/', '_', (string)($inst['name'] ?? $inst['nome'] ?? '')));
            $orientacao = match ($motivo) {
                'senha_pdv_nao_definida' => 'Operador sem senha do PDV. O administrador define em Retaguarda → Operadores.',
                'usuario_inativo' => 'Usuário inativo. Fale com o administrador.',
                'email_nao_encontrado', 'usuario_nao_encontrado' => 'Operador não encontrado. Confira o ID/e-mail.',
                'identificador_formato_invalido' => 'Identificador inválido. Use ID, CPF ou e-mail do operador.',
                default => 'ID ou senha do operador inválidos.',
            };
            // Codigo curto + operador resolvido na tela: o admin
            // confere na hora se a senha foi definida p/ ESTE
            // operador, sem abrir log. ID e do cracha, nao segredo.
            $orientacao .= ' (' . $motivo
                . ($operadorIdDiag > 0 ? ' · operador #' . $operadorIdDiag : '') . ')';
            if ($pausa > 0) {
                $orientacao .= ' Pausa curta: aguarde ' . $pausa . ' s.';
            } elseif ($restantes !== null && $restantes <= 3) {
                $orientacao .= ' Restam ' . $restantes . ' tentativa(s) antes da pausa curta.';
            }
            return [401, ['code' => 'LOGIN_INVALIDO', 'diagnostico' => $motivo,
                'diagnostico_detalhe' => 'operador_id=' . $operadorIdDiag
                    . ' senha_definida=' . ($temSenhaPdv ? 'sim' : 'nao')
                    . ' registros=' . (int)($detalhe['registros'] ?? 0)
                    . ' restantes=' . ($restantes === null ? '-' : (string)$restantes)
                    . ' instalacao=' . (int)($inst['id'] ?? 0)
                    . ' banco=' . preg_replace('/[^A-Za-z0-9_.-]/', '', (string)($detalhe['banco'] ?? '')),
                'tentativas_restantes' => $restantes,
                'retry_after_segundos' => $pausa,
                'message' => $orientacao]];
        }
        // Sucesso zera o contador do operador (IP decai na janela).
        pdvLoginLimiteZerar($conn, $p, $chavesLimite);
        try {
            pdvDbExec($conn, "UPDATE `{$p}pdv_operador_senhas`
                SET ultimo_uso_em = NOW() WHERE usuario_id = ?",
                [(int)$row['idUsuarios']]);
            pdvAuditar($conn, $p, 'login_senha_pdv', (int)$row['idUsuarios'],
                null, null, null, ['metodo' => 'senha_pdv',
                    'ident_tipo' => (string)($detalhe['ident_tipo'] ?? ''),
                    'cliente' => $clienteApp]);
        } catch (Throwable $e) { /* auditoria não trava o login */ }
        error_log('[Painel Master][pdv_login] metodo=senha_pdv usuario_id=' . (int)$row['idUsuarios']
            . ' ident_tipo=' . (string)($detalhe['ident_tipo'] ?? '')
            . ' cliente=' . $clienteApp
            . ' instalacao_id=' . (int)($inst['id'] ?? 0));
        // Grupo e acessorio do login: base migrada antiga pode nao
        // ter permissoes.situacao — sem o try, a senha CERTA virava
        // HTTP 500 INTERNAL (v1.6.43). Sem a coluna, grupo ativo.
        $grupo = null;
        try {
            $grupo = pdvDbOne($conn, "SELECT situacao FROM permissoes WHERE idPermissao = ? LIMIT 1", [(int)($row['permissoes_id'] ?? 0)]);
        } catch (Throwable $e) {
            error_log('[Painel Master][pdv_login] grupo: ' . $e->getMessage());
        }
        $expirada = !empty($row['dataExpiracao']) && trim((string)$row['dataExpiracao']) !== ''
            && strtotime((string)$row['dataExpiracao']) !== false
            && strtotime((string)$row['dataExpiracao']) < time();
        return [200, ['usuario' => [
            'id' => (int)$row['idUsuarios'], 'nome' => (string)($row['nome'] ?? ''),
            'email' => (string)($row['email'] ?? ''),
            'url_image_user' => $row['url_image_user'] ?? null,
            'permissoes_id' => (int)($row['permissoes_id'] ?? 0),
            'tema_modo' => $row['tema_modo'] ?? null, 'tema_cor' => $row['tema_cor'] ?? null,
            'sessao_versao' => (int)($row['sessao_versao'] ?? 0),
            'totp_ativado' => !empty($row['totp_ativado_em']),
            'grupo_ativo' => !$grupo || (int)($grupo['situacao'] ?? 1) === 1,
            'expirada' => $expirada,
            // PDV sempre autentica ao abrir (v1.6.8): o controller
            // decide o destino pos-login (turno aberto -> caixa;
            // sem turno -> confirmar abrir/configuracoes) sem
            // expor permissoes cruas ao navegador.
            'pdv_caixa' => pdvUsuarioTemPermissao($conn, $row, 'pmPdvCaixa'),
            'pdv_admin' => pdvUsuarioTemPermissao($conn, $row, 'pmPdvAdmin'),
            'turno_aberto' => $turnoAbertoDoOperador((int)$row['idUsuarios']) !== null,
            // Diagnóstico do método (tela/log, sem senha): a tela
            // mostra quando entrou pela senha de acesso do PDV.
            'metodo_login' => $metodoLogin,
        ], 'metodo_login' => $metodoLogin]];
    }
    case 'pdv/admin/operadores':
    case 'pdv/admin/operadores/senha':
    case 'pdv/admin/operadores/senha/remover': {
        // Cadastro de operadores + senha de acesso do PDV (v1.6.46).
        // Só administrador da Frente de Caixa (pmPdvAdmin), com a
        // permissão RECONFERIDA contra a base a partir do usuário
        // da sessão — flag do navegador não basta. A lista também
        // alimenta a central (fonte interna, usuario_admin=1 sem
        // usuario_id: a central já é só-admin da base); definir/
        // remover exige usuario_id admin de verdade, sempre.
        $ehAdmin = $usuarioId > 0 && pdvUsuarioEhAdminRetaguarda($conn, $usuarioId);
        if ($route === 'pdv/admin/operadores') {
            if (!$ehAdmin && !$usuarioAdmin) {
                return $err('Operadores do PDV exigem administrador da Frente de Caixa (pmPdvAdmin).', 403);
            }
            $operadores = pdvOperadoresListar($conn, $p);
            return [200, ['operadores' => $operadores,
                'operadores_com_senha' => array_values(array_filter($operadores,
                    fn($o) => !empty($o['tem_senha_pdv']))),
                'senha_minimo' => pdvSenhaAcessoMinimo()]];
        }
        if (!$ehAdmin) {
            return $err('Definir/remover a senha de acesso do PDV exige administrador da Frente de Caixa (pmPdvAdmin).', 403);
        }
        $operadorId = (int)($body['operador_id'] ?? 0);
        if (!$operadorId) return $err('operador_id obrigatório.');
        $operador = pdvDbOne($conn, "SELECT idUsuarios, nome, permissoes_id, situacao
            FROM usuarios WHERE idUsuarios = ? LIMIT 1", [$operadorId]);
        if (!$operador) return $err('Operador não encontrado nesta base.', 404);
        if ((int)($operador['situacao'] ?? 1) !== 1) {
            return $err('Operador inativo na base: ative o usuário antes de definir a senha do PDV.');
        }
        if (!pdvUsuarioTemPermissao($conn, $operador, 'pmPdvCaixa')
            && !pdvUsuarioTemPermissao($conn, $operador, 'pmPdvAdmin')) {
            return $err('Este usuário não tem permissão de caixa nem de Retaguarda do PDV (pmPdvCaixa/pmPdvAdmin): a senha do PDV não teria uso. Ajuste o grupo de permissão primeiro.');
        }
        if ($route === 'pdv/admin/operadores/senha/remover') {
            $existia = pdvDbOne($conn, "SELECT usuario_id FROM `{$p}pdv_operador_senhas`
                WHERE usuario_id = ?", [$operadorId]) !== null;
            pdvDbExec($conn, "DELETE FROM `{$p}pdv_operador_senhas` WHERE usuario_id = ?",
                [$operadorId]);
            pdvAuditar($conn, $p, 'senha_pdv_removida', $usuarioId, null, null, null,
                ['operador_id' => $operadorId, 'existia' => $existia]);
            pdvLoginLimiteZerar($conn, $p, pdvLoginLimiteChaves($db,
                (int)($inst['id'] ?? 0), [array_merge($operador, ['situacao' => 1])], '', ''));
            return [200, ['operador_id' => $operadorId, 'tem_senha_pdv' => false,
                'aviso' => $existia
                    ? 'Senha de acesso do PDV removida de ' . (string)($operador['nome'] ?? 'operador') . ': sem senha do operador ele NÃO entra no caixa (o login do caixa é só por essa senha) até o administrador definir outra.'
                    : 'Este operador já estava sem senha de acesso do PDV; nada foi alterado.']];
        }
        [$senhaNova, $erroSenha] = pdvSenhaAcessoValidarNova(
            (string)($body['senha_pdv'] ?? ''), (string)($body['senha_pdv_confirmacao'] ?? ''));
        if ($erroSenha !== null) return $err($erroSenha);
        $trocou = pdvDbOne($conn, "SELECT usuario_id FROM `{$p}pdv_operador_senhas`
            WHERE usuario_id = ?", [$operadorId]) !== null;
        pdvDbExec($conn, "INSERT INTO `{$p}pdv_operador_senhas`
            (usuario_id, senha_hash, definida_por, definida_em, ultimo_uso_em)
            VALUES (?, ?, ?, NOW(), NULL)
            ON DUPLICATE KEY UPDATE senha_hash = VALUES(senha_hash),
                definida_por = VALUES(definida_por), definida_em = NOW(),
                ultimo_uso_em = NULL",
            [$operadorId, password_hash($senhaNova, PASSWORD_DEFAULT), $usuarioId]);
        // Auditoria sem a senha (nem hash): quem definiu, p/ quem.
        pdvAuditar($conn, $p, $trocou ? 'senha_pdv_trocada' : 'senha_pdv_definida',
            $usuarioId, null, null, null, ['operador_id' => $operadorId]);
        // Definir a senha tambem desbloqueia o operador (saida
        // manual da pausa curta, sem esperar o teto de 5 min).
        pdvLoginLimiteZerar($conn, $p, pdvLoginLimiteChaves($db,
            (int)($inst['id'] ?? 0), [array_merge($operador, ['situacao' => 1])], '', ''));
        return [200, ['operador_id' => $operadorId, 'tem_senha_pdv' => true,
            'aviso' => 'Senha de acesso do PDV ' . ($trocou ? 'trocada' : 'definida')
                . ' para ' . (string)($operador['nome'] ?? 'operador')
                . ' (#' . $operadorId . '): é a ÚNICA senha do caixa — entre com ID/crachá/CPF/e-mail deste operador + esta senha. Ela não é exibida de novo.']];
    }
    case 'pdv/estado': {
        pdvClientePadraoResolverNome($db, $cfg, $ctxFull, $conn, $p, $config);
        $terminal = pdvTerminalPorToken($conn, $p, (string)($query['terminal_token'] ?? $body['terminal_token'] ?? ''));
        if ($terminal && $terminal['ativo'] && $terminal['caixa_ativo']) {
            pdvDbExec($conn, "UPDATE `{$p}pdv_terminais` SET ultimo_acesso_em = NOW() WHERE id = ?", [$terminal['id']]);
        }
        $caixas = array_map('pdvCaixaNormalizar',
            pdvDbAll($conn, "SELECT * FROM `{$p}pdv_caixas` WHERE ativo = 1 ORDER BY numero, nome"));
        // Estado persistido (1.8.6m): atualizar a página mantém o
        // registro — turno aberto volta daqui, sem abrir caixa
        // sozinho. PDV fechado NÃO abre caixa: abertura é explícita
        // (pdv/caixa/abrir com malote opcional + fundo de troco).
        $turnoAberto = $turnoAbertoDoOperador($usuarioId);
        $ultimoTurno = null;
        if (!$turnoAberto && $usuarioId > 0) {
            try {
                $ultimoTurno = pdvTurnoNormalizar(pdvDbOne($conn,
                    "SELECT * FROM `{$p}pdv_turnos` WHERE operador_id = ?
                     ORDER BY id DESC LIMIT 1", [$usuarioId]));
            } catch (Throwable $e) { $ultimoTurno = null; }
        }
        $caixaConfigurado = pdvCaixaConfigurado($conn, $p, $config,
            ($terminal && $terminal['ativo'] && $terminal['caixa_ativo']) ? $terminal : null);
        return [200, [
            'config' => $config,
            'estado_caixa' => $turnoAberto ? 'aberto' : 'fechado',
            'caixa_aberto' => $turnoAberto !== null,
            'pode_vender' => $turnoAberto !== null,
            'abertura_automatica' => false,
            'deve_perguntar_abrir' => $turnoAberto === null,
            'turno_aberto' => $turnoAberto,
            'ultimo_turno' => $ultimoTurno,
            // Número do caixa automático das configurações: a tela
            // só mostra, não edita (backend recusa troca).
            'caixa_configurado' => $caixaConfigurado,
            'caixa_numero' => $turnoAberto['caixa_numero'] ?? $caixaConfigurado['numero'],
            'malote_obrigatorio' => !empty($config['malote_obrigatorio']),
            'formas_pagamento' => pdvFormasResposta($config),
            'caixas' => $caixas,
            'terminal' => $terminal,
            'terminal_valido' => $terminal !== null && $terminal['ativo'] && $terminal['caixa_ativo'],
        ]];
    }
    case 'pdv/admin/terminais': {
        if ((isset($query['usuario_admin']) || isset($body['usuario_admin'])) && !$usuarioAdmin) {
            return $err('Caixas/terminais do PDV exigem administrador.', 403);
        }
        $caixas = array_map('pdvCaixaNormalizar',
            pdvDbAll($conn, "SELECT * FROM `{$p}pdv_caixas` ORDER BY numero, nome"));
        $terminais = array_map('pdvTerminalNormalizar', pdvDbAll($conn,
            "SELECT t.*, c.nome AS caixa_nome FROM `{$p}pdv_terminais` t
             JOIN `{$p}pdv_caixas` c ON c.id = t.caixa_id ORDER BY c.nome, t.nome"));
        return [200, ['caixas' => $caixas, 'terminais' => $terminais]];
    }
    case 'pdv/admin/caixas': {
        if ((isset($body['usuario_admin']) || isset($query['usuario_admin'])) && !$usuarioAdmin) {
            return $err('Caixas do PDV exigem administrador.', 403);
        }
        $id = (int)($body['id'] ?? 0);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 80);
        if ($nome === '') return $err('nome do caixa obrigatório.');
        $numero = mb_substr(trim((string)($body['numero'] ?? '')), 0, 20) ?: null;
        $loja = mb_substr(trim((string)($body['loja_setor'] ?? '')), 0, 80) ?: null;
        $ativo = !isset($body['ativo']) || !empty($body['ativo']) ? 1 : 0;
        if ($id) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}pdv_caixas` WHERE id = ?", [$id])) return $err('Caixa não encontrado.', 404);
            pdvDbExec($conn, "UPDATE `{$p}pdv_caixas` SET nome = ?, numero = ?, loja_setor = ?, ativo = ? WHERE id = ?",
                [$nome, $numero, $loja, $ativo, $id]);
        } else {
            $id = pdvDbExec($conn, "INSERT INTO `{$p}pdv_caixas` (nome, numero, loja_setor, ativo) VALUES (?, ?, ?, ?)",
                [$nome, $numero, $loja, $ativo]);
        }
        pdvAuditar($conn, $p, 'caixa_salvar', $usuarioId ?: null, null, null, null, ['caixa_id' => $id, 'nome' => $nome]);
        return [200, ['caixa' => pdvCaixaNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}pdv_caixas` WHERE id = ?", [$id]))]];
    }
    case 'pdv/admin/terminais/salvar': {
        if ((isset($body['usuario_admin']) || isset($query['usuario_admin'])) && !$usuarioAdmin) {
            return $err('Terminais do PDV exigem administrador.', 403);
        }
        $id = (int)($body['id'] ?? 0);
        $caixaId = (int)($body['caixa_id'] ?? 0);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 80);
        if (!$caixaId || $nome === '') return $err('caixa_id e nome do terminal obrigatórios.');
        if (!pdvDbOne($conn, "SELECT id FROM `{$p}pdv_caixas` WHERE id = ?", [$caixaId])) return $err('Caixa não encontrado.', 404);
        $ident = mb_substr(trim((string)($body['identificacao'] ?? '')), 0, 160) ?: null;
        $operador = isset($body['operador_id']) && (int)$body['operador_id'] > 0 ? (int)$body['operador_id'] : null;
        $ativo = !isset($body['ativo']) || !empty($body['ativo']) ? 1 : 0;
        $tokenNovo = null;
        if ($id) {
            if (!pdvDbOne($conn, "SELECT id FROM `{$p}pdv_terminais` WHERE id = ?", [$id])) return $err('Terminal não encontrado.', 404);
            pdvDbExec($conn, "UPDATE `{$p}pdv_terminais` SET caixa_id = ?, nome = ?, identificacao = ?, operador_id = ?, ativo = ? WHERE id = ?",
                [$caixaId, $nome, $ident, $operador, $ativo, $id]);
        } else {
            // Token de identificação do terminal (sem senha): só o hash fica
            // gravado; o valor puro volta UMA vez, para o instalador/atalho.
            $tokenNovo = bin2hex(random_bytes(16));
            $id = pdvDbExec($conn, "INSERT INTO `{$p}pdv_terminais`
                (caixa_id, nome, identificacao, token_hash, operador_id, ativo) VALUES (?, ?, ?, ?, ?, ?)",
                [$caixaId, $nome, $ident, hash('sha256', $tokenNovo), $operador, $ativo]);
        }
        pdvAuditar($conn, $p, 'terminal_salvar', $usuarioId ?: null, null, null, null,
            ['terminal_id' => $id, 'caixa_id' => $caixaId, 'nome' => $nome]);
        $row = pdvDbOne($conn, "SELECT t.*, c.nome AS caixa_nome FROM `{$p}pdv_terminais` t
            JOIN `{$p}pdv_caixas` c ON c.id = t.caixa_id WHERE t.id = ?", [$id]);
        return [200, ['terminal' => pdvTerminalNormalizar($row), 'terminal_token' => $tokenNovo,
            'aviso' => $tokenNovo ? 'Guarde o token do terminal agora: ele não é exibido de novo (só o hash fica gravado). Use o instalador para colocá-lo no atalho.' : null]];
    }
    case 'pdv/admin/terminais/token': {
        // Gera token novo (revoga o anterior) para reinstalar o terminal.
        if ((isset($body['usuario_admin']) || isset($query['usuario_admin'])) && !$usuarioAdmin) {
            return $err('Terminais do PDV exigem administrador.', 403);
        }
        $id = (int)($body['id'] ?? $body['terminal_id'] ?? 0);
        if (!$id || !pdvDbOne($conn, "SELECT id FROM `{$p}pdv_terminais` WHERE id = ?", [$id])) {
            return $err('Terminal não encontrado.', 404);
        }
        $tokenNovo = bin2hex(random_bytes(16));
        pdvDbExec($conn, "UPDATE `{$p}pdv_terminais` SET token_hash = ? WHERE id = ?",
            [hash('sha256', $tokenNovo), $id]);
        pdvAuditar($conn, $p, 'terminal_token_novo', $usuarioId ?: null, null, null, null, ['terminal_id' => $id]);
        return [200, ['terminal_id' => $id, 'terminal_token' => $tokenNovo,
            'aviso' => 'Token novo gerado; o atalho/instalador antigo deste terminal parou de identificar.']];
    }
    case 'pdv/caixa/abrir': {
        if (!$usuarioId) return $err('usuario_id obrigatório.');
        $uuid = trim((string)($body['uuid'] ?? ''));
        if ($uuid !== '') {
            if (!pdvUuidValido($uuid)) return $err('uuid inválido.');
            $existente = pdvTurnoNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE uuid = ?", [$uuid]));
            if ($existente) {
                return [200, array_merge($existente, ['turno' => $existente, 'ja_existia' => true,
                    'estado_caixa' => $existente['status'] === 'aberto' ? 'aberto' : 'fechado',
                    'aviso' => 'Turno já registrado com este uuid (reenvio); nenhum turno novo foi aberto.'])];
            }
        }
        $aberto = $turnoAbertoDoOperador($usuarioId);
        if ($aberto) {
            return [200, array_merge($aberto, ['turno' => $aberto, 'ja_aberto' => true,
                'estado_caixa' => 'aberto',
                'aviso' => 'Já existe um turno aberto para este operador (' . $aberto['caixa_nome']
                    . ' desde ' . $aberto['aberto_em'] . '); ele foi retornado sem abrir outro.'])];
        }
        $fundo = (int)($body['fundo_troco_centavos'] ?? 0);
        if ($fundo < 0) return $err('fundo_troco_centavos não pode ser negativo.');
        // Malote (opcional, ou exigido na config) + fundo de troco.
        [$malote, $erroMalote] = pdvMaloteNormalizar(
            $body['malote_numero'] ?? $body['malote'] ?? null,
            !empty($config['malote_obrigatorio']));
        if ($erroMalote !== null) return $err($erroMalote);
        // Caixa/terminal: número vem das CONFIGURAÇÕES (terminal
        // vinculado ou caixa padrão da central), automático. O
        // cliente não troca: caixa_id/caixa_numero/caixa_nome
        // divergentes do configurado são recusados no servidor.
        $terminal = null; $terminalId = null;
        $tokenTerminal = trim((string)($body['terminal_token'] ?? ''));
        if ($tokenTerminal !== '') {
            $terminal = pdvTerminalPorToken($conn, $p, $tokenTerminal);
            if (!$terminal) return $err('Terminal não reconhecido (token inválido ou revogado). Peça um instalador novo nas configurações do PDV.', 403);
            if (!$terminal['ativo'] || !$terminal['caixa_ativo']) return $err('Terminal ou caixa inativo. Ative nas configurações do PDV.', 403);
            if ($terminal['operador_id'] && $terminal['operador_id'] !== $usuarioId && !$usuarioAdmin) {
                return $err('Este terminal está vinculado a outro operador.', 403);
            }
            $terminalId = $terminal['id'];
            pdvDbExec($conn, "UPDATE `{$p}pdv_terminais` SET ultimo_acesso_em = NOW() WHERE id = ?", [$terminalId]);
        } elseif (!empty($body['terminal_id']) && (int)$body['terminal_id'] > 0) {
            // Terminal pelo id (abertura offline sincronizada: a fila
            // guarda caixa/terminal do cache, nunca o token).
            $rowTerm = pdvDbOne($conn, "SELECT t.*, c.nome AS caixa_nome, c.ativo AS caixa_ativo
                FROM `{$p}pdv_terminais` t JOIN `{$p}pdv_caixas` c ON c.id = t.caixa_id
                WHERE t.id = ?", [(int)$body['terminal_id']]);
            if (!$rowTerm) return $err('Terminal não encontrado.', 404);
            $terminal = pdvTerminalNormalizar($rowTerm);
            $terminal['caixa_ativo'] = !empty($rowTerm['caixa_ativo']);
            if (!$terminal['ativo'] || !$terminal['caixa_ativo']) return $err('Terminal ou caixa inativo. Ative nas configurações do PDV.', 403);
            if ($terminal['operador_id'] && $terminal['operador_id'] !== $usuarioId && !$usuarioAdmin) {
                return $err('Este terminal está vinculado a outro operador.', 403);
            }
            $terminalId = $terminal['id'];
        }
        $caixaCfg = pdvCaixaConfigurado($conn, $p, $config, $terminal);
        $caixaIdCliente = isset($body['caixa_id']) && (int)$body['caixa_id'] > 0
            ? (int)$body['caixa_id'] : null;
        if ($caixaIdCliente !== null && $caixaCfg['caixa_id'] !== null
                && $caixaIdCliente !== $caixaCfg['caixa_id']) {
            return [403, ['code' => 'CAIXA_NUMERO_CONFIGURACAO',
                'message' => 'O caixa é automático das configurações ('
                    . $caixaCfg['nome'] . ', nº ' . $caixaCfg['numero']
                    . ') e não pode ser trocado na abertura. Para mudar, ajuste nas configurações do PDV.']];
        }
        if ($caixaIdCliente !== null && $caixaCfg['caixa_id'] === null) {
            // Sem caixa padrão resolvível (vários cadastrados e o
            // número padrão não casa): aceita só caixa cadastrado
            // ativo — número/nome continuam os do cadastro.
            $caixaSel = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_caixas` WHERE id = ?",
                [$caixaIdCliente]);
            if (!$caixaSel) return $err('Caixa não encontrado.', 404);
            if (empty($caixaSel['ativo'])) return $err('Caixa inativo. Ative nas configurações do PDV.', 403);
            $caixaCfg = ['caixa_id' => (int)$caixaSel['id'],
                'nome' => (string)$caixaSel['nome'],
                'numero' => trim((string)($caixaSel['numero'] ?? ''))
                    ?: (string)$config['caixa_numero_padrao'],
                'origem' => 'caixa_cadastrado'];
        }
        $numeroCliente = trim((string)($body['caixa_numero'] ?? $body['numero_caixa'] ?? ''));
        if ($numeroCliente !== '' && $numeroCliente !== (string)$caixaCfg['numero']) {
            return [403, ['code' => 'CAIXA_NUMERO_CONFIGURACAO',
                'message' => 'O número do caixa vem das configurações (nº '
                    . $caixaCfg['numero'] . ') e não pode ser trocado na abertura.']];
        }
        $nomeCliente = trim((string)($body['caixa_nome'] ?? ''));
        if ($nomeCliente !== '' && $nomeCliente !== (string)$caixaCfg['nome']
                && $nomeCliente !== 'Caixa ' . $caixaCfg['numero']) {
            return [403, ['code' => 'CAIXA_NUMERO_CONFIGURACAO',
                'message' => 'O caixa vem das configurações (' . $caixaCfg['nome']
                    . ') e não pode ser trocado na abertura.']];
        }
        $caixaId = $caixaCfg['caixa_id'];
        $caixaNome = (string)$caixaCfg['nome'];
        $caixaNumero = (string)$caixaCfg['numero'];
        $id = pdvDbExec($conn, "INSERT INTO `{$p}pdv_turnos`
            (uuid, operador_id, caixa_nome, caixa_id, terminal_id, fundo_troco_centavos, malote_numero, caixa_numero)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$uuid !== '' ? $uuid : pdvNovoUuid(), $usuarioId, $caixaNome, $caixaId, $terminalId, $fundo, $malote, $caixaNumero]);
        $turno = pdvTurnoNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$id]));
        pdvAuditar($conn, $p, 'caixa_abrir', $usuarioId, $id, null, null,
            ['caixa_nome' => $caixaNome, 'caixa_id' => $caixaId, 'caixa_numero' => $caixaNumero,
             'terminal_id' => $terminalId, 'fundo_troco_centavos' => $fundo,
             'malote_numero' => $malote]);
        return [201, array_merge($turno, ['turno' => $turno, 'estado_caixa' => 'aberto',
            'caixa_configurado' => $caixaCfg])];
    }
    case 'pdv/caixa/fechar': {
        $turnoId = (int)($body['turno_id'] ?? 0);
        if (!$turnoId || !$usuarioId) return $err('turno_id e usuario_id obrigatórios.');
        if (($config['permissoes']['fechar'] ?? 'operador') === 'admin' && !$usuarioAdmin) {
            return $err('Fechar o caixa exige administrador (configuração do PDV).', 403);
        }
        $turnoRow = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$turnoId]);
        if (!$turnoRow) return $err('Turno não encontrado.', 404);
        $turno = pdvTurnoNormalizar($turnoRow);
        if ($turno['status'] !== 'aberto') {
            $pelaRetaguarda = pdvTurnoFechadoRetaguarda($turno);
            [$reducaoZ] = pdvReducaoZGerar($conn, $p, $turnoId, $config, $usuarioId);
            return [200, array_merge($turno, ['turno' => $turno, 'ja_fechado' => true,
                'reducao_z' => $reducaoZ, 'perguntar_imprimir' => false,
                'fechado_pela_retaguarda' => $pelaRetaguarda,
                'conferencia' => $turno['conferencia'],
                'diferenca_centavos' => $turno['diferenca_centavos'],
                'aviso' => $pelaRetaguarda
                    ? 'Turno já estava fechado pela Retaguarda (fechamento administrativo offline'
                        . (!empty($turno['fechamento_motivo']) ? ': ' . $turno['fechamento_motivo'] : '')
                        . '); ele NÃO foi reaberto e a conferência original foi preservada. '
                        . 'Vendas/movimentações da fila entram como ajuste pós-fechamento para conferência na Retaguarda.'
                    : 'Turno já estava fechado; conferência original retornada.'])];
        }
        if ($turno['operador_id'] !== $usuarioId && !$usuarioAdmin) {
            return $err('Só o operador do turno (ou um administrador) pode fechar este caixa.', 403);
        }
        // Fechar o PDV exige senha (1.8.6m): do admin ou do próprio
        // operador logado, conferida no servidor. Offline a senha
        // nunca vai na fila: fechamento sincronizado sem senha vira
        // conflito p/ o admin aceitar na Retaguarda (essa aceitação
        // é a autorização, registrada). Turno já fechado acima é
        // idempotente e não pede senha de novo (não reabre).
        $autorizadorFechamento = null;
        if (!empty($body['_sync_admin_aceitou'])) {
            $autorizadorFechamento = ['id' => (int)($body['_autorizador_resolucao_id'] ?? 0) ?: null,
                'nome' => mb_substr(trim((string)($body['_autorizador_resolucao_nome'] ?? '')), 0, 120)
                    ?: 'Administrador (Retaguarda)', 'tipo' => 'admin_retaguarda'];
        } else {
            try {
                $falhasFechar = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}pdv_auditoria`
                    WHERE acao = 'caixa_fechar_senha_negada' AND usuario_id = ?
                      AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)", [$usuarioId]);
                if ((int)($falhasFechar['n'] ?? 0) >= 5) {
                    return [429, ['code' => 'FECHAMENTO_SENHA',
                        'message' => 'Muitas tentativas de senha negadas. Aguarde 10 minutos e tente de novo.']];
                }
            } catch (Throwable $e) { /* limite acessório */ }
            [$autorizadorFechamento, $motivoSenha] =
                pdvFechamentoSenhaConferir($conn, $p, $turno, $usuarioId, $body);
            if (!$autorizadorFechamento) {
                try {
                    pdvAuditar($conn, $p, 'caixa_fechar_senha_negada', $usuarioId, $turnoId,
                        null, $motivoSenha, ['operador_id' => $turno['operador_id']]);
                } catch (Throwable $e) { /* auditoria acessória */ }
                return [403, ['code' => 'FECHAMENTO_SENHA',
                    'message' => $motivoSenha === 'sem_senha'
                        ? 'Para fechar o caixa, informe a senha do operador ou de um administrador.'
                        : 'Senha não confere. Fechar o caixa exige a senha do operador logado ou de um administrador.']];
            }
        }
        $contado = is_array($body['contado'] ?? null) ? $body['contado'] : [];
        $esperado = pdvEsperadoPorForma($conn, $p, $turno);
        $conferencia = []; $diferencaTotal = 0;
        foreach (array_keys(pdvFormasPagamento()) as $forma) {
            $contadoForma = max(0, (int)($contado[$forma] ?? 0));
            $diferenca = $contadoForma - $esperado[$forma];
            $diferencaTotal += $diferenca;
            $conferencia[$forma] = [
                'esperado_centavos' => $esperado[$forma],
                'contado_centavos' => $contadoForma,
                'diferenca_centavos' => $diferenca,
            ];
        }
        pdvDbExec($conn, "UPDATE `{$p}pdv_turnos` SET status = 'fechado', fechado_em = NOW(),
            fechado_por = ?, conferencia = ?, diferenca_centavos = ?,
            fechamento_tipo = 'operador', fechamento_motivo = NULL WHERE id = ?",
            [$usuarioId, json_encode($conferencia, JSON_UNESCAPED_UNICODE), $diferencaTotal, $turnoId]);
        $turno = pdvTurnoNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$turnoId]));
        pdvAuditar($conn, $p, 'caixa_fechar', $usuarioId, $turnoId, null, null,
            ['conferencia' => $conferencia, 'diferenca_centavos' => $diferencaTotal,
             'malote_numero' => $turno['malote_numero'] ?? null,
             'caixa_numero' => $turno['caixa_numero'] ?? null,
             'autorizador_id' => $autorizadorFechamento['id'] ?? null,
             'autorizador_nome' => $autorizadorFechamento['nome'] ?? null,
             'autorizador_tipo' => $autorizadorFechamento['tipo'] ?? null]);
        // Redução Z numerada + conferência pendente (v1.6.46); a tela
        // pergunta se quer imprimir (modal Imprimir/Não, sem travar).
        [$reducaoZ] = pdvReducaoZGerar($conn, $p, $turnoId, $config, $usuarioId);
        return [200, array_merge($turno, ['turno' => $turno, 'conferencia' => $conferencia,
            'diferenca_centavos' => $diferencaTotal, 'estado_caixa' => 'fechado',
            'autorizador' => $autorizadorFechamento,
            'reducao_z' => $reducaoZ, 'perguntar_imprimir' => $reducaoZ !== null])];
    }
    case 'pdv/admin/turno/fechar_offline': {
        // Fechamento administrativo pela Retaguarda (v1.6.6): turno
        // aberto de caixa/terminal OFFLINE (sem contato com o terminal)
        // é fechado pelo administrador, com motivo obrigatório,
        // conferência esperado x contado (contagem opcional) e
        // auditoria completa. Só admin: pmPdvAdmin na rota da base
        // (controller manda retaguarda_admin) ou admin da base.
        // A fila offline que sincronizar depois reconcilia sem
        // duplicar nem reabrir (ajuste pós-fechamento).
        if (!$usuarioId) return $err('usuario_id obrigatório.');
        if (!$usuarioAdmin && empty($body['retaguarda_admin'])) {
            return $err('Fechar caixa offline pela Retaguarda exige administrador (pmPdvAdmin).', 403);
        }
        $turnoId = (int)($body['turno_id'] ?? 0);
        if (!$turnoId) return $err('turno_id obrigatório.');
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255);
        if ($motivo === '') {
            return $err('Motivo obrigatório para fechar o caixa pela Retaguarda (ex.: terminal offline/sem contato).');
        }
        $turnoRow = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$turnoId]);
        if (!$turnoRow) return $err('Turno não encontrado.', 404);
        $turno = pdvTurnoNormalizar($turnoRow);
        if ($turno['status'] !== 'aberto') {
            [$reducaoZ] = pdvReducaoZGerar($conn, $p, $turnoId, $config, $usuarioId);
            return [200, array_merge($turno, ['turno' => $turno, 'ja_fechado' => true,
                'reducao_z' => $reducaoZ, 'perguntar_imprimir' => false,
                'fechado_pela_retaguarda' => pdvTurnoFechadoRetaguarda($turno),
                'conferencia' => $turno['conferencia'],
                'diferenca_centavos' => $turno['diferenca_centavos'],
                'aviso' => 'Turno já estava fechado'
                    . (pdvTurnoFechadoRetaguarda($turno) ? ' pela Retaguarda' : '')
                    . '; nada foi alterado e a conferência original foi preservada.'])];
        }
        $esperado = pdvEsperadoPorForma($conn, $p, $turno);
        $contadoIn = is_array($body['contado'] ?? null) ? $body['contado'] : null;
        $conferencia = []; $diferencaTotal = 0; $temContagem = false;
        foreach (array_keys(pdvFormasPagamento()) as $forma) {
            $contadoForma = null;
            if ($contadoIn !== null && array_key_exists($forma, $contadoIn)
                && $contadoIn[$forma] !== null && $contadoIn[$forma] !== '') {
                $contadoForma = max(0, (int)$contadoIn[$forma]);
                $temContagem = true;
            }
            $diferenca = $contadoForma !== null ? $contadoForma - $esperado[$forma] : null;
            if ($diferenca !== null) $diferencaTotal += $diferenca;
            $conferencia[$forma] = [
                'esperado_centavos' => $esperado[$forma],
                'contado_centavos' => $contadoForma,
                'diferenca_centavos' => $diferenca,
            ];
        }
        $conferencia['_retaguarda'] = [
            'tipo' => 'retaguarda_offline',
            'motivo' => $motivo,
            'fechado_por' => $usuarioId,
            'fechado_por_nome' => trim((string)($body['usuario_nome'] ?? ''))
                ?: pdvUsuarioNome($conn, $usuarioId),
            'operador_id' => $turno['operador_id'],
            'operador_nome' => pdvUsuarioNome($conn, $turno['operador_id']),
            'caixa_nome' => $turno['caixa_nome'],
            'caixa_id' => $turno['caixa_id'], 'terminal_id' => $turno['terminal_id'],
            'contagem_informada' => $temContagem,
            'fechado_em' => date('Y-m-d H:i:s'),
        ];
        pdvDbExec($conn, "UPDATE `{$p}pdv_turnos` SET status = 'fechado', fechado_em = NOW(),
            fechado_por = ?, conferencia = ?, diferenca_centavos = ?,
            fechamento_tipo = 'retaguarda_offline', fechamento_motivo = ?
            WHERE id = ? AND status = 'aberto'",
            [$usuarioId, json_encode($conferencia, JSON_UNESCAPED_UNICODE),
             $temContagem ? $diferencaTotal : null, $motivo, $turnoId]);
        $turno = pdvTurnoNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$turnoId]));
        pdvAuditar($conn, $p, 'caixa_fechar_retaguarda_offline', $usuarioId, $turnoId, null, $motivo,
            ['conferencia' => $conferencia,
             'diferenca_centavos' => $temContagem ? $diferencaTotal : null,
             'contagem_informada' => $temContagem,
             'operador_id' => $turno['operador_id'],
             'caixa_nome' => $turno['caixa_nome'],
             'caixa_id' => $turno['caixa_id'], 'terminal_id' => $turno['terminal_id'],
             'aberto_em' => $turno['aberto_em']]);
        // Fechamento remoto/offline também gera a Redução Z e entra
        // na fila de conferência (v1.6.46).
        [$reducaoZ] = pdvReducaoZGerar($conn, $p, $turnoId, $config, $usuarioId);
        return [200, array_merge($turno, ['turno' => $turno, 'conferencia' => $conferencia,
            'diferenca_centavos' => $temContagem ? $diferencaTotal : null,
            'reducao_z' => $reducaoZ, 'perguntar_imprimir' => $reducaoZ !== null,
            'fechado_pela_retaguarda' => true,
            'aviso' => 'Caixa fechado pela Retaguarda (fechamento administrativo offline). '
                . 'Se o terminal sincronizar depois, vendas/movimentações da fila entram como '
                . 'ajuste pós-fechamento para conferência, sem duplicar e sem reabrir o turno.'])];
    }
case 'pdv/admin/fechamentos':
    case 'pdv/admin/fechamentos/detalhe':
    case 'pdv/admin/fechamentos/conferir':
    case 'pdv/admin/reducao_z': {
        // Verificação dos fechamentos + Redução Z (v1.6.46): só
        // pmPdvAdmin confere/lista/reimprime. A permissão é conferida
        // aqui contra a base (usuário da sessão), não só pela flag.
        if (!$usuarioId) return $err('usuario_id obrigatório.', 403);
        if (!pdvUsuarioEhAdminRetaguarda($conn, $usuarioId)) {
            return $err('Conferência de fechamentos e Redução Z exigem administrador da Frente de Caixa (pmPdvAdmin).', 403);
        }
        if ($route === 'pdv/admin/fechamentos/conferir') {
            $turnoId = (int)($body['turno_id'] ?? 0);
            $acao = (string)($body['acao'] ?? '');
            $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255);
            if (!$turnoId) return $err('turno_id obrigatório.');
            if (!in_array($acao, ['aprovar', 'divergencia'], true)) {
                return $err('acao deve ser aprovar ou divergencia.');
            }
            if ($acao === 'divergencia' && $motivo === '') {
                return $err('Motivo obrigatório para marcar divergência no fechamento.');
            }
            [$reducao] = pdvReducaoZGerar($conn, $p, $turnoId, $config, $usuarioId);
            if (!$reducao) return $err('Fechamento não encontrado (turno inexistente ou ainda aberto).', 404);
            $alvo = $acao === 'aprovar' ? 'conferido' : 'divergente';
            if ($reducao['conferencia_estado'] === $alvo) {
                return [200, array_merge(pdvFechamentoDetalhe($conn, $p, $reducao),
                    ['ja_estava' => true,
                     'aviso' => $alvo === 'conferido'
                        ? 'Fechamento já estava conferido; nada foi alterado.'
                        : 'Fechamento já estava marcado como divergente; nada foi alterado.'])];
            }
            $autoaprovacao = false;
            $outrosAdminsAprovacao = [];
            if ($acao === 'aprovar' && (int)($reducao['fechado_por'] ?? 0) === $usuarioId) {
                // v1.6.49: quem fechou PODE aprovar o próprio
                // fechamento, sempre como autoaprovação auditada.
                // Antes, qualquer outro usuário com cSistema/grupo 1
                // contava como "outro admin" e bloqueava o dono para
                // sempre (botão desabilitado = "não funciona").
                $outrosAdminsAprovacao = pdvAdminsRetaguarda($conn, $usuarioId);
                $autoaprovacao = true;
            }
            pdvDbExec($conn, "UPDATE `{$p}pdv_reducoes_z`
                SET conferencia_estado = ?, conferido_por = ?, conferido_em = NOW(),
                    divergencia_motivo = ?, autoaprovacao = ?
                WHERE turno_id = ?",
                [$alvo, $usuarioId, $acao === 'divergencia' ? $motivo : null,
                 $autoaprovacao ? 1 : 0, $turnoId]);
            pdvAuditar($conn, $p,
                $acao === 'aprovar' ? 'fechamento_conferido' : 'fechamento_divergente',
                $usuarioId, $turnoId, null, $acao === 'divergencia' ? $motivo : null,
                ['numero' => $reducao['numero'],
                 'estado_anterior' => $reducao['conferencia_estado'],
                 'estado_novo' => $alvo,
                 'fechado_por' => $reducao['fechado_por'] ?? null,
                 'autoaprovacao' => $autoaprovacao,
                 'excecao_admin_unico' => $autoaprovacao]);
            $reducao = pdvReducaoZDoTurno($conn, $p, $turnoId);
            $detalhe = pdvFechamentoDetalhe($conn, $p, $reducao);
            $detalhe['aviso'] = $acao === 'aprovar'
                ? ('Fechamento conferido e aprovado (Redução Z nº ' . $reducao['numero'] . ').'
                    . ($autoaprovacao
                        ? ' Autoaprovação registrada em auditoria (você fechou e conferiu'
                            . ($outrosAdminsAprovacao
                                ? '; havia ' . count($outrosAdminsAprovacao) . ' outro(s) admin(s) ativo(s)'
                                : '; único administrador ativo') . ').'
                        : ''))
                : 'Fechamento marcado como divergente (Redução Z nº ' . $reducao['numero'] . '): ' . $motivo;
            return [200, $detalhe];
        }
        if ($route === 'pdv/admin/fechamentos/detalhe' || $route === 'pdv/admin/reducao_z') {
            $turnoId = (int)($query['turno_id'] ?? $body['turno_id'] ?? 0);
            if (!$turnoId && !empty($query['numero'])) {
                $rowNum = pdvDbOne($conn, "SELECT turno_id FROM `{$p}pdv_reducoes_z` WHERE numero = ?",
                    [(int)$query['numero']]);
                $turnoId = (int)($rowNum['turno_id'] ?? 0);
            }
            if (!$turnoId) return $err('turno_id (ou numero da Redução Z) obrigatório.');
            [$reducao] = pdvReducaoZGerar($conn, $p, $turnoId, $config, $usuarioId);
            if (!$reducao) return $err('Fechamento não encontrado (turno inexistente ou ainda aberto).', 404);
            $detalhe = pdvFechamentoDetalhe($conn, $p, $reducao);
            $detalhe['config'] = $config;
            return [200, $detalhe];
        }
        // Lista de fechamentos (filtros período/caixa/operador/estado)
        // + pendentes em destaque (todos, mais antigos primeiro).
        $inicio = trim((string)($query['inicio'] ?? ''));
        $fim = trim((string)($query['fim'] ?? ''));
        $inicioDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? $inicio . ' 00:00:00'
            : date('Y-m-d 00:00:00', strtotime('-29 days'));
        $fimDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim . ' 23:59:59'
            : date('Y-m-d 23:59:59');
        pdvReducoesZBackfill($conn, $p, $config);
        $where = ["t.fechado_em BETWEEN ? AND ?"];
        $params = [$inicioDt, $fimDt];
        $caixaFiltro = (int)($query['caixa_id'] ?? 0);
        $operadorFiltro = (int)($query['operador_id'] ?? 0);
        $estadoFiltro = trim((string)($query['estado'] ?? ''));
        if ($caixaFiltro > 0) { $where[] = 't.caixa_id = ?'; $params[] = $caixaFiltro; }
        if ($operadorFiltro > 0) { $where[] = 't.operador_id = ?'; $params[] = $operadorFiltro; }
        if (in_array($estadoFiltro, ['pendente', 'conferido', 'divergente'], true)) {
            $where[] = 'z.conferencia_estado = ?'; $params[] = $estadoFiltro;
        }
        // Quem fechou não aprova o próprio fechamento havendo outro
        // admin: a lista já diz pode_aprovar/motivo, p/ a tela não
        // oferecer botão que só devolve 403 (parecia "não funciona").
        $outrosAdmins = pdvAdminsRetaguarda($conn, $usuarioId);
        $nomesUsuarios = [];
        foreach (pdvDbAll($conn, "SELECT idUsuarios, nome FROM usuarios") as $u) {
            $nomesUsuarios[(int)$u['idUsuarios']] = (string)$u['nome'];
        }
        $marcarAprovacao = function (array $z) use ($usuarioId, $outrosAdmins, $nomesUsuarios): array {
            $z['conferido_por_nome'] = !empty($z['conferido_por'])
                ? ($nomesUsuarios[(int)$z['conferido_por']] ?? null) : null;
            $proprio = (int)($z['fechado_por'] ?? 0) === $usuarioId;
            // v1.6.49: aprovar nunca fica bloqueado p/ admin; próprio
            // fechamento vira autoaprovação auditada com aviso.
            $z['pode_aprovar'] = true;
            $z['autoaprovacao_excecao'] = $proprio;
            $z['motivo_nao_aprovar'] = null;
            $z['aviso_autoaprovacao'] = $proprio
                ? 'Você fechou este caixa: aprovar registra autoaprovação em auditoria'
                    . ($outrosAdmins ? ' (há ' . count($outrosAdmins) . ' outro(s) admin(s) ativo(s) que também poderiam conferir).' : '.')
                : null;
            return $z;
        };
        $fechamentos = [];
        foreach (pdvDbAll($conn, "SELECT z.* FROM `{$p}pdv_reducoes_z` z
                JOIN `{$p}pdv_turnos` t ON t.id = z.turno_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY z.numero DESC LIMIT 200", $params) as $row) {
            $fechamentos[] = $marcarAprovacao(pdvReducaoZNormalizar($row));
        }
        $pendentes = [];
        foreach (pdvDbAll($conn, "SELECT z.* FROM `{$p}pdv_reducoes_z` z
                JOIN `{$p}pdv_turnos` t ON t.id = z.turno_id
                WHERE z.conferencia_estado = 'pendente'
                ORDER BY t.fechado_em ASC, z.numero ASC LIMIT 100") as $row) {
            $pendentes[] = $marcarAprovacao(pdvReducaoZNormalizar($row));
        }
        $resumoEstados = ['pendente' => 0, 'conferido' => 0, 'divergente' => 0, 'total' => 0];
        foreach (pdvDbAll($conn, "SELECT conferencia_estado, COUNT(*) AS n
                FROM `{$p}pdv_reducoes_z` GROUP BY conferencia_estado") as $r) {
            $resumoEstados[(string)$r['conferencia_estado']] = (int)$r['n'];
            $resumoEstados['total'] += (int)$r['n'];
        }
        $operadores = [];
        foreach (pdvDbAll($conn, "SELECT DISTINCT t.operador_id, u.nome
                FROM `{$p}pdv_turnos` t LEFT JOIN usuarios u ON u.idUsuarios = t.operador_id
                WHERE t.status = 'fechado' ORDER BY u.nome") as $r) {
            $operadores[] = ['id' => (int)$r['operador_id'],
                'nome' => trim((string)($r['nome'] ?? '')) ?: ('Operador #' . (int)$r['operador_id'])];
        }
        return [200, [
            'inicio' => $inicioDt, 'fim' => $fimDt,
            'fechamentos' => $fechamentos,
            'pendentes' => $pendentes,
            'pendentes_total' => $resumoEstados['pendente'],
            'resumo_estados' => $resumoEstados,
            'caixas' => array_map('pdvCaixaNormalizar',
                pdvDbAll($conn, "SELECT * FROM `{$p}pdv_caixas` ORDER BY numero, nome")),
            'operadores' => $operadores,
            'config' => $config,
            'usuario_id' => $usuarioId,
        ]];
    }
    case 'pdv/movimentacao': {
        $turnoId = (int)($body['turno_id'] ?? 0);
        $tipo = (string)($body['tipo'] ?? '');
        $valor = (int)($body['valor_centavos'] ?? 0);
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255);
        $uuid = trim((string)($body['uuid'] ?? ''));
        if (!$turnoId || !$usuarioId) return $err('turno_id e usuario_id obrigatórios.');
        if (!in_array($tipo, ['sangria', 'suprimento'], true)) return $err('tipo deve ser sangria ou suprimento.');
        if ($valor <= 0) return $err('valor_centavos deve ser maior que zero.');
        if ($motivo === '') return $err('motivo obrigatório para sangria/suprimento.');
        if ($uuid !== '' && !pdvUuidValido($uuid)) return $err('uuid inválido.');
        if ($uuid !== '') {
            $existente = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_movimentacoes` WHERE uuid = ?", [$uuid]);
            if ($existente) {
                return [200, ['movimentacao_id' => (int)$existente['id'], 'uuid' => $uuid, 'ja_existia' => true,
                    'aviso' => 'Movimentação já registrada com este uuid (reenvio); nada foi duplicado.']];
            }
        }
        // Sangria E suprimento exigem AUTENTICAÇÃO de administrador
        // de Frente de Caixa (pmPdvAdmin) no ato — mesmo se o
        // operador for admin. Senha só transita p/ validação no
        // Painel: nunca gravada (fila offline bloqueia; sync sem
        // autorização vira conflito p/ o admin decidir na
        // Retaguarda, e aceitar lá registra o admin como autorizador).
        $autorizador = null;
        $exigeAutenticacao = !isset($config['movimentacao_exige_autenticacao_admin'])
            || !empty($config['movimentacao_exige_autenticacao_admin']);
        if ($exigeAutenticacao && !empty($body['_sync_admin_aceitou'])) {
            $autorizador = ['id' => (int)($body['_autorizador_resolucao_id'] ?? 0) ?: null,
                'nome' => mb_substr(trim((string)($body['_autorizador_resolucao_nome'] ?? '')), 0, 120) ?: 'Administrador (Retaguarda)'];
        } elseif ($exigeAutenticacao) {
            $identAut = trim((string)($body['autorizador_identificador'] ?? ''));
            $senhaAut = (string)($body['autorizador_senha'] ?? '');
            $negar = function (string $motivo, string $mensagem, int $status = 403) use ($conn, $p, $usuarioId, $turnoId, $tipo, $valor) {
                try {
                    pdvAuditar($conn, $p, 'movimentacao_autorizacao_negada', $usuarioId, $turnoId, null, $motivo,
                        ['tipo' => $tipo, 'valor_centavos' => $valor]);
                } catch (Throwable $e) { /* auditoria acessória */ }
                return [$status, ['code' => 'AUTORIZACAO_ADMIN', 'message' => $mensagem]];
            };
            if ($identAut === '' || trim($senhaAut) === '') {
                return $negar('sem_autenticacao',
                    'Sangria/suprimento exige autenticação de administrador de Frente de Caixa (ID/leitor + senha) no ato.');
            }
            try {
                $falhas = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}pdv_auditoria`
                    WHERE acao = 'movimentacao_autorizacao_negada' AND usuario_id = ?
                      AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)", [$usuarioId]);
                if ((int)($falhas['n'] ?? 0) >= 5) {
                    return [429, ['code' => 'AUTORIZACAO_ADMIN',
                        'message' => 'Muitas tentativas de autorização negadas. Aguarde 10 minutos e tente de novo.']];
                }
            } catch (Throwable $e) { /* limite acessório */ }
            [$rowAut, $motivoAut] = pdvValidarCredencialUsuario($conn, $identAut, $senhaAut);
            if (!$rowAut) {
                return $negar($motivoAut, 'Autorização negada: ID ou senha do administrador inválidos.');
            }
            $expiradaAut = !empty($rowAut['dataExpiracao'])
                && strtotime((string)$rowAut['dataExpiracao']) !== false
                && strtotime((string)$rowAut['dataExpiracao']) < time();
            if ($expiradaAut || !pdvUsuarioTemPermissao($conn, $rowAut, 'pmPdvAdmin')) {
                return $negar('sem_pmPdvAdmin',
                    'Autorização negada: o usuário autenticado não é administrador de Frente de Caixa (pmPdvAdmin).');
            }
            $autorizador = ['id' => (int)$rowAut['idUsuarios'],
                'nome' => mb_substr(trim((string)($rowAut['nome'] ?? '')), 0, 120) ?: 'Administrador'];
        }
        $turno = pdvTurnoNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$turnoId]));
        if (!$turno) return $err('Turno não encontrado.', 404);
        // Sincronização após fechamento administrativo: entra como
        // ajuste pós-fechamento, sem reabrir o turno (v1.6.6).
        $posFechamento = $turno['status'] !== 'aberto'
            && !empty($body['_sync_pos_fechamento']) && pdvTurnoFechadoRetaguarda($turno);
        if ($turno['status'] !== 'aberto' && !$posFechamento) {
            return $err('Turno já fechado: movimentação não permitida.', 409);
        }
        $avisos = [];
        if ($posFechamento) {
            $avisos[] = 'Movimentação sincronizada após o fechamento administrativo da Retaguarda: '
                . 'registrada como ajuste pós-fechamento para conferência, sem reabrir o turno.';
        }
        if ($tipo === 'sangria') {
            $esperadoDinheiro = pdvEsperadoPorForma($conn, $p, $turno)['dinheiro'];
            if ($valor > $esperadoDinheiro) {
                $avisos[] = 'Sangria maior que o dinheiro esperado em caixa (R$ '
                    . number_format($esperadoDinheiro / 100, 2, ',', '.') . '); registrada mesmo assim.';
            }
        }
        $uuidFinal = $uuid !== '' ? $uuid : pdvNovoUuid();
        $id = pdvDbExec($conn, "INSERT INTO `{$p}pdv_movimentacoes` (uuid, turno_id, tipo, valor_centavos, motivo, usuario_id, ajuste_pos_fechamento, autorizador_id, autorizador_nome, autorizado_em)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", [$uuidFinal, $turnoId, $tipo, $valor, $motivo, $usuarioId, $posFechamento ? 1 : 0,
             $autorizador['id'] ?? null, $autorizador['nome'] ?? null,
             $autorizador ? date('Y-m-d H:i:s') : null]);
        pdvAuditar($conn, $p, 'movimentacao_' . $tipo, $usuarioId, $turnoId, null, $motivo,
            ['movimentacao_id' => $id, 'valor_centavos' => $valor,
             'operador_id' => $usuarioId,
             'autorizador_id' => $autorizador['id'] ?? null,
             'autorizador_nome' => $autorizador['nome'] ?? null,
             'autorizado_em' => $autorizador ? date('c') : null,
             'ajuste_pos_fechamento' => $posFechamento]);
        if ($posFechamento) {
            pdvAuditar($conn, $p, 'movimentacao_pos_fechamento_retaguarda', $usuarioId, $turnoId, null, $motivo,
                ['movimentacao_id' => $id, 'tipo' => $tipo, 'valor_centavos' => $valor, 'uuid' => $uuidFinal]);
        }
        return [201, ['movimentacao_id' => $id, 'uuid' => $uuidFinal, 'turno_id' => $turnoId, 'tipo' => $tipo,
            'valor_centavos' => $valor, 'motivo' => $motivo,
            'ajuste_pos_fechamento' => $posFechamento,
            'autorizador' => $autorizador,
            'saldo_dinheiro_esperado_centavos' => pdvEsperadoPorForma($conn, $p, $turno)['dinheiro'],
            'avisos' => $avisos]];
    }
    case 'pdv/produtos': {
        $busca = trim((string)($query['busca'] ?? $body['busca'] ?? ''));
        $limite = max(1, min(100, (int)($query['limite'] ?? 50)));
        $path = 'produtos?pagina=1&por_pagina=' . $limite
            . ($busca !== '' ? '&busca=' . urlencode(mb_substr($busca, 0, 100)) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) {
            return [$r['status'] >= 400 ? $r['status'] : 502,
                ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar produtos na base (HTTP ' . $r['status'] . ').',
                 'base_error' => $r['data']]];
        }
        $lista = pdvListaApi($r);
        // Busca numérica sem resultado pode ser o id do produto.
        if (!$lista && ctype_digit($busca)) {
            $r2 = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'produtos/' . (int)$busca);
            if ($r2['ok']) $lista = pdvListaApi($r2);
        }
        $produtos = [];
        foreach ($lista as $prod) {
            $ean = isset($prod['codigo_barras']) && $prod['codigo_barras'] !== null && $prod['codigo_barras'] !== ''
                ? (string)$prod['codigo_barras'] : null;
            $produtos[] = [
                'id' => (int)($prod['id'] ?? 0),
                'descricao' => (string)($prod['descricao'] ?? ''),
                'codigo' => $ean ?? (string)(int)($prod['id'] ?? 0),
                'ean' => $ean,
                'preco_venda_centavos' => pdvDecimalCentavos($prod['preco_venda'] ?? 0),
                'estoque' => (int)($prod['estoque'] ?? 0),
                'sem_estoque' => (int)($prod['estoque'] ?? 0) <= 0,
                'unidade' => (string)($prod['unidade'] ?? ''),
            ];
        }
        return [200, ['produtos' => $produtos]];
    }
    case 'pdv/clientes': {
        $busca = trim((string)($query['busca'] ?? $body['busca'] ?? ''));
        $limite = max(1, min(100, (int)($query['limite'] ?? 50)));
        $path = 'clientes?pagina=1&por_pagina=' . $limite
            . ($busca !== '' ? '&busca=' . urlencode(mb_substr($busca, 0, 100)) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) {
            return [$r['status'] >= 400 ? $r['status'] : 502,
                ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar clientes na base (HTTP ' . $r['status'] . ').',
                 'base_error' => $r['data']]];
        }
        $clientes = [];
        foreach (pdvListaApi($r) as $cli) {
            $clientes[] = [
                'id' => (int)($cli['id'] ?? 0),
                'nome' => (string)($cli['nome'] ?? ''),
                'documento' => isset($cli['documento']) && $cli['documento'] !== null ? (string)$cli['documento'] : null,
            ];
        }
        // Pagar Depois implantado: termômetro+saldo p/ o ponto discreto
        // e o disponível no caixa (nunca vai ao comprovante).
        if (crediarioInstalado($db, $instId)) {
            ensureCrediarioSchema($conn, $p);
            $clientes = crediarioEnriquecerClientes($conn, $p, crediarioConfig($db, $inst), $clientes);
        }
        return [200, ['clientes' => $clientes]];
    }
    case 'pdv/importar_pedido': {
        // GET lista importáveis; POST devolve a prévia para a grade.
        // Sem o módulo Pedidos na base: erro claro (PDV segue sozinho).
        if (!pdvPedidosInstalado($conn, $p)) return pdvErroPedidosNaoInstalado();
        if ($method === 'POST') {
            $pedidoId = (int)($body['pedido_id'] ?? $body['id'] ?? 0);
            // Etiqueta/documento do pedido lido no PDV (1.6.9m):
            // PMPEDIDO1:pedido=<id>;base=<base> vira venda do PDV pela
            // mesma prévia/conversão única da busca. QR de OS lido aqui
            // também resolve (prévia da OS) p/ o caixa não travar na aba.
            $qr = trim((string)($body['qr'] ?? ''));
            if ($qr !== '') {
                $parsed = pmQrParse($qr);
                if (!empty($parsed['erro'])) return [422, ['code' => 'QR_INVALIDO', 'message' => $parsed['erro']]];
                if (!pdvQrOsBaseConfere($parsed['base'] ?? null, $inst)) {
                    return [422, ['code' => 'QR_OUTRA_BASE',
                        'message' => 'Este QR é de outra base (' . ($parsed['base'] ?? '') . '); confira o registro nesta base.']];
                }
                if ($parsed['tipo'] === 'os') {
                    $rOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/' . (int)$parsed['id']);
                    $osQr = is_array($rOs['data']['data'] ?? null) ? $rOs['data']['data'] : [];
                    if (!$rOs['ok'] || !$osQr) {
                        return [$rOs['status'] >= 400 ? $rOs['status'] : 502,
                            ['code' => 'MAPOS_API_ERROR', 'message' => 'OS #' . (int)$parsed['id'] . ' não encontrada na base (HTTP ' . $rOs['status'] . ').']];
                    }
                    $motivoOs = pdvOsImportavelMotivo($osQr, $conn);
                    if ($motivoOs !== null) return [409, ['code' => 'OS_NAO_IMPORTAVEL', 'message' => $motivoOs]];
                    return [200, ['previa' => pdvOsPrevia($osQr), 'qr_tipo' => 'os']];
                }
                if ($parsed['tipo'] !== 'pedido') {
                    return [422, ['code' => 'QR_TIPO_NAO_IMPORTAVEL',
                        'message' => 'Este QR é de ' . ($parsed['tipo'] === 'lote' ? 'lote do balanço' : $parsed['tipo'])
                            . ' e não entra no caixa. Use o botão QR da barra de pesquisa do sistema para abrir o registro.']];
                }
                $pedidoId = (int)$parsed['id'];
            }
            if (!$pedidoId) return $err('pedido_id obrigatório para a prévia do pedido.');
            $row = pdvDbOne($conn, "SELECT * FROM `{$p}pedidos` WHERE id = ?", [$pedidoId]);
            if (!$row) return $err('Pedido não encontrado.', 404);
            $motivo = pdvPedidoImportavelMotivo($row);
            if ($motivo !== null) return [409, ['code' => 'PEDIDO_NAO_IMPORTAVEL', 'message' => $motivo]];
            return [200, ['previa' => pdvPedidoPrevia($db, $cfg, $ctxFull, $conn, $p, $row)]];
        }
        $busca = trim((string)($query['busca'] ?? $body['busca'] ?? ''));
        $limite = max(1, min(50, (int)($query['limite'] ?? 30)));
        // Importáveis recentes; busca por número/código/cliente filtra em
        // PHP depois de resolver o nome do cliente pela APIv2 (teto de
        // varredura documentado em docs/PDV-BACKEND.md).
        $rows = pdvDbAll($conn, "SELECT * FROM `{$p}pedidos`
            WHERE tipo IN ('cliente','troca_cliente')
              AND LOWER(status) IN ('aberto','aprovado')
              AND faturado_em IS NULL AND destino_id IS NULL
            ORDER BY id DESC LIMIT 200");
        $cacheNomes = []; $pedidos = [];
        foreach ($rows as $row) {
            if (count($pedidos) >= $limite) break;
            $nome = pdvClienteNomeApi($db, $cfg, $ctxFull,
                !empty($row['clientes_id']) ? (int)$row['clientes_id'] : null, $cacheNomes);
            if ($busca !== '') {
                $casa = str_contains(mb_strtolower((string)($row['codigo'] ?? '')), mb_strtolower($busca))
                    || (ctype_digit($busca) && (int)$row['id'] === (int)$busca)
                    || ($nome !== null && str_contains(mb_strtolower($nome), mb_strtolower($busca)));
                if (!$casa) continue;
            }
            $pedidos[] = pdvPedidoResumo($row, $nome);
        }
        return [200, ['pedidos' => $pedidos, 'busca' => $busca]];
    }
    case 'pdv/importar_os': {
        // GET lista importáveis via APIv2; POST devolve a prévia p/ grade.
        if ($method === 'POST') {
            $osId = (int)($body['os_id'] ?? $body['id'] ?? 0);
            // QR code da OS (PDV v1.6.4): conteúdo lido por câmera/
            // leitor ou digitado; formato/base validados aqui no
            // Painel (docs/QR-OS.md do módulo), prévia igual à busca.
            $qr = trim((string)($body['qr'] ?? ''));
            if ($qr !== '') {
                // QR genérico (1.6.9m): etiqueta de OS entra com valores
                // e, após o pagamento, a finalização fatura a própria OS
                // pelo processo da base (os/{id}/faturar: financeiro +
                // status de faturamento configurado). Etiqueta de pedido
                // lida aqui resolve como prévia do pedido (vira venda).
                $parsed = pmQrParse($qr);
                if (!empty($parsed['erro'])) return [422, ['code' => 'QR_INVALIDO', 'message' => $parsed['erro']]];
                if (!pdvQrOsBaseConfere($parsed['base'] ?? null, $inst)) {
                    return [422, ['code' => 'QR_OUTRA_BASE',
                        'message' => 'Este QR é de outra base (' . ($parsed['base'] ?? '') . '); confira o registro nesta base.']];
                }
                if ($parsed['tipo'] === 'pedido') {
                    if (!pdvPedidosInstalado($conn, $p)) return pdvErroPedidosNaoInstalado();
                    $rowQr = pdvDbOne($conn, "SELECT * FROM `{$p}pedidos` WHERE id = ?", [(int)$parsed['id']]);
                    if (!$rowQr) return $err('Pedido não encontrado.', 404);
                    $motivoQr = pdvPedidoImportavelMotivo($rowQr);
                    if ($motivoQr !== null) return [409, ['code' => 'PEDIDO_NAO_IMPORTAVEL', 'message' => $motivoQr]];
                    return [200, ['previa' => pdvPedidoPrevia($db, $cfg, $ctxFull, $conn, $p, $rowQr), 'qr_tipo' => 'pedido']];
                }
                if ($parsed['tipo'] !== 'os') {
                    return [422, ['code' => 'QR_TIPO_NAO_IMPORTAVEL',
                        'message' => 'Este QR é de ' . ($parsed['tipo'] === 'lote' ? 'lote do balanço' : $parsed['tipo'])
                            . ' e não entra no caixa. Use o botão QR da barra de pesquisa do sistema para abrir o registro.']];
                }
                $osId = (int)$parsed['id'];
            }
            if (!$osId) return $err('os_id obrigatório para a prévia da OS.');
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', "os/{$osId}");
            if (!$r['ok']) {
                return [$r['status'] >= 400 ? $r['status'] : 502,
                    ['code' => 'MAPOS_API_ERROR', 'message' => 'OS #' . $osId . ' não encontrada na base (HTTP ' . $r['status'] . ').',
                     'base_error' => $r['data']]];
            }
            $os = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
            $motivo = pdvOsImportavelMotivo($os, $conn);
            if ($motivo !== null) return [409, ['code' => 'OS_NAO_IMPORTAVEL', 'message' => $motivo]];
            $recusaGarantia = pdvOsGarantiaEdicaoRecusada($body, pdvOsGarantiaDias($os));
            if ($recusaGarantia !== null) {
                return [403, ['code' => 'GARANTIA_SOMENTE_LEITURA', 'message' => $recusaGarantia]];
            }
            // Registra a importação: OS + descrição do serviço.
            try {
                pdvAuditar($conn, $p, 'os_importar', $usuarioId ?: null, null, null, null,
                    ['os_id' => $osId, 'descricao_servico' => pdvOsDescricaoServico($os),
                     'garantia_dias' => pdvOsGarantiaDias($os)]);
            } catch (Throwable $e) { /* auditoria acessória */ }
            return [200, ['previa' => pdvOsPrevia($os)]];
        }
        $busca = trim((string)($query['busca'] ?? $body['busca'] ?? ''));
        $limite = max(1, min(50, (int)($query['limite'] ?? 30)));
        $path = 'os?pagina=1&por_pagina=100' . ($busca !== '' ? '&busca=' . urlencode(mb_substr($busca, 0, 100)) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) {
            return [$r['status'] >= 400 ? $r['status'] : 502,
                ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao listar OS na base (HTTP ' . $r['status'] . ').',
                 'base_error' => $r['data']]];
        }
        $lista = pdvListaApi($r);
        // Busca numérica sem resultado pode ser o número da OS.
        if (!$lista && ctype_digit($busca)) {
            $r2 = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/' . (int)$busca);
            if ($r2['ok']) $lista = pdvListaApi($r2);
        }
        $ordens = []; $avisos = [];
        foreach ($lista as $os) {
            if (count($ordens) >= $limite) break;
            $motivo = pdvOsImportavelMotivo($os, $conn);
            if ($motivo !== null) {
                if ($busca !== '') $avisos[] = 'OS #' . (int)($os['id'] ?? 0) . ': ' . $motivo;
                continue;
            }
            $ordens[] = pdvOsResumo($os);
        }
        return [200, ['ordens' => $ordens, 'os' => $ordens, 'busca' => $busca, 'avisos' => $avisos]];
    }
    case 'pdv/venda/finalizar': {
        $uuid = trim((string)($body['uuid'] ?? ''));
        if (!pdvUuidValido($uuid)) return $err('uuid da venda obrigatório e válido (idempotência/offline).');
        // Idempotência: mesmo uuid retorna a mesma venda, sem duplicar.
        $existenteRow = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vendas` WHERE uuid = ?", [$uuid]);
        if ($existenteRow) {
            $venda = pdvVendaNormalizar($conn, $p, $existenteRow);
            $turnoExistente = pdvTurnoNormalizar(pdvDbOne($conn,
                "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$venda['turno_id']]));
            $ctxDescricaoExistente = [
                'cliente_nome' => $venda['cliente_nome'] ?? null,
                'caixa_nome' => $turnoExistente['caixa_nome'] ?? null,
                'operador_nome' => trim((string)($body['usuario_nome'] ?? ''))
                    ?: pdvUsuarioNome($conn, $venda['operador_id']),
            ];
            $avisos = ['Venda já registrada com este uuid (reenvio); nenhuma venda nova foi criada.'];
            // Se o faturamento na base ficou pendente, tenta de novo agora.
            if ($venda['status'] === 'finalizada' && $venda['venda_base_id']) {
                $det = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'vendas/' . $venda['venda_base_id']);
                $d = $det['data']['data'] ?? [];
                $faturada = !empty($d['faturado'])
                    || in_array(strtolower((string)($d['status']['nome'] ?? $d['status'] ?? '')), ['faturado', 'faturada'], true);
                $canceladaBase = strtolower((string)($d['status']['nome'] ?? $d['status'] ?? '')) === 'cancelado';
                if ($det['ok'] && $faturada && ($venda['origem_tipo'] ?? null) === 'pedido'
                    && $venda['origem_id'] && pdvPedidosInstalado($conn, $p)) {
                    pdvMarcarPedidoImportado($conn, $p, (int)$venda['origem_id'], $venda['venda_base_id'], true);
                }
                if ($det['ok'] && !$faturada && !$canceladaBase) {
                    $fat = pdvFaturarNaBase($db, $cfg, $ctxFull, $venda['venda_base_id'], $venda['pagamentos'], $config, $uuid,
                        'vendas', null, $ctxDescricaoExistente);
                    if ($fat['ok']) {
                        pdvSyncRegistrar($conn, $p, $uuid, 'venda_faturar', ['venda_base_id' => $venda['venda_base_id']], 'enviado');
                        $avisos[] = 'Faturamento pendente na base concluído neste reenvio.';
                        if (($venda['origem_tipo'] ?? null) === 'pedido' && $venda['origem_id']
                            && pdvPedidosInstalado($conn, $p)) {
                            pdvMarcarPedidoImportado($conn, $p, (int)$venda['origem_id'], $venda['venda_base_id'], true);
                        }
                    } else {
                        $avisos[] = 'Venda registrada, mas o faturamento na base continua pendente (HTTP ' . $fat['status'] . ').';
                    }
                }
            }
            // Origem OS sem venda na base: o faturamento pendente é o da
            // própria OS (reenvio tenta de novo, sem anotar/duplicar).
            if ($venda['status'] === 'finalizada' && !$venda['venda_base_id']
                && ($venda['origem_tipo'] ?? null) === 'os' && $venda['origem_id']) {
                $det = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/' . (int)$venda['origem_id']);
                $d = is_array($det['data']['data'] ?? null) ? $det['data']['data'] : [];
                if ($det['ok'] && empty($d['faturado']) && pdvOsImportavelMotivo($d, $conn) === null) {
                    $avisos = array_merge($avisos, pdvAnotarOsPagamento($db, $cfg, $ctxFull,
                        (int)$venda['origem_id'], $uuid, $venda['turno_id'], $venda['pagamentos'],
                        $venda['total_centavos'], $d));
                    $fat = pdvFaturarNaBase($db, $cfg, $ctxFull, (int)$venda['origem_id'],
                        $venda['pagamentos'], $config, $uuid, 'os', null, $ctxDescricaoExistente);
                    if ($fat['ok']) {
                        pdvSyncRegistrar($conn, $p, $uuid, 'os_faturar', ['os_id' => (int)$venda['origem_id']], 'enviado');
                        $avisos[] = 'Faturamento pendente da OS concluído neste reenvio.';
                    } else {
                        $avisos[] = 'Venda registrada, mas o faturamento da OS continua pendente (HTTP ' . $fat['status'] . ').';
                    }
                }
            }
            // Pagar Depois: reenvio garante o uso/pagamento_no_ato
            // (idempotente pelo uuid; não duplica nem consome de novo).
            $crediarioInfo = null;
            if ($venda['status'] === 'finalizada' && $venda['cliente_id']
                && crediarioInstalado($db, $instId)) {
                ensureCrediarioSchema($conn, $p);
                $crediarioInfo = crediarioRegistrarVendaPdv($conn, $p, crediarioConfig($db, $inst), $venda,
                    ['usuario_id' => $usuarioId,
                     'usuario_nome' => trim((string)($body['usuario_nome'] ?? '')) ?: null,
                     'confirmado' => !empty($body['crediario_confirmado'])]);
            }
            return [200, ['venda_pdv_id' => $venda['id'], 'uuid' => $uuid, 'crediario' => $crediarioInfo,
                'venda_base_id' => $venda['venda_base_id'], 'total_centavos' => $venda['total_centavos'],
                'troco_centavos' => $venda['troco_centavos'], 'status' => $venda['status'],
                'origem' => $venda['origem'] ?? null,
                'ajuste_pos_fechamento' => !empty($venda['ajuste_pos_fechamento']),
                'idempotente' => true, 'venda' => $venda, 'avisos' => $avisos]];
        }
        $turnoId = (int)($body['turno_id'] ?? 0);
        if (!$turnoId || !$usuarioId) return $err('turno_id e usuario_id obrigatórios.');
        $turno = pdvTurnoNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$turnoId]));
        if (!$turno) return $err('Turno não encontrado.', 404);
        // Venda offline sincronizada após fechamento administrativo da
        // Retaguarda: entra como ajuste pós-fechamento (sem duplicar,
        // sem reabrir o turno). Venda online em turno fechado continua
        // recusada — a flag só vem da fila de sincronização.
        $posFechamento = $turno['status'] !== 'aberto'
            && !empty($body['_sync_pos_fechamento']) && pdvTurnoFechadoRetaguarda($turno);
        if ($turno['status'] !== 'aberto' && !$posFechamento) {
            return $err('Turno fechado: abra o caixa antes de vender.', 409);
        }
        if ($turno['operador_id'] !== $usuarioId && !$usuarioAdmin) {
            return $err('Este turno é de outro operador.', 403);
        }
        $operadorNome = trim((string)($body['usuario_nome'] ?? ''))
            ?: pdvUsuarioNome($conn, $turno['operador_id']);
        $terminalNome = null;
        if (!empty($turno['terminal_id'])) {
            $rowTermNome = pdvDbOne($conn, "SELECT nome FROM `{$p}pdv_terminais` WHERE id = ?",
                [(int)$turno['terminal_id']]);
            $terminalNome = trim((string)($rowTermNome['nome'] ?? '')) ?: null;
        }
        $ctxDescricao = ['caixa_nome' => $turno['caixa_nome'] ?? null,
            'terminal_nome' => $terminalNome, 'operador_nome' => $operadorNome,
            'cliente_nome' => trim((string)($body['cliente_nome'] ?? '')) ?: null];
        // Origem opcional (pedido/OS importados): origem_tipo/origem_id ou
        // origem:{tipo,id}. Validada aqui; marcada só após finalizar.
        $origemTipo = strtolower(trim((string)($body['origem_tipo'] ?? ($body['origem']['tipo'] ?? ''))));
        $origemId = (int)($body['origem_id'] ?? ($body['origem']['id'] ?? 0));
        if ($origemTipo === '' && !$origemId) { $origemTipo = null; $origemId = null; }
        elseif (!in_array($origemTipo, ['pedido', 'os'], true) || !$origemId) {
            return $err("Origem inválida: informe origem_tipo 'pedido' ou 'os' com origem_id, ou nenhuma origem.");
        }
        $origemPedido = null; $origemOs = null; $descontoOrigemCentavos = 0; $clienteOrigemId = null;
        if ($origemTipo === 'pedido') {
            if (!pdvPedidosInstalado($conn, $p)) return pdvErroPedidosNaoInstalado();
            $origemPedido = pdvDbOne($conn, "SELECT * FROM `{$p}pedidos` WHERE id = ?", [$origemId]);
            if (!$origemPedido) return $err('Pedido de origem não encontrado.', 404);
            $motivo = pdvPedidoImportavelMotivo($origemPedido);
            if ($motivo !== null) return [409, ['code' => 'PEDIDO_NAO_IMPORTAVEL', 'message' => $motivo]];
            $descontoOrigemCentavos = pdvDecimalCentavos($origemPedido['valor_abatido'] ?? 0);
            $clienteOrigemId = !empty($origemPedido['clientes_id']) ? (int)$origemPedido['clientes_id'] : null;
        } elseif ($origemTipo === 'os') {
            $rOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', "os/{$origemId}");
            if (!$rOs['ok']) {
                return [$rOs['status'] >= 400 ? $rOs['status'] : 502,
                    ['code' => 'MAPOS_API_ERROR', 'message' => 'OS de origem #' . $origemId . ' não encontrada na base (HTTP ' . $rOs['status'] . ').',
                     'base_error' => $rOs['data']]];
            }
            $origemOs = is_array($rOs['data']['data'] ?? null) ? $rOs['data']['data'] : [];
            $motivo = pdvOsImportavelMotivo($origemOs, $conn);
            if ($motivo !== null) return [409, ['code' => 'OS_NAO_IMPORTAVEL', 'message' => $motivo]];
            $descontoOrigemCentavos = pdvDecimalCentavos($origemOs['totais']['desconto'] ?? 0);
            $clienteOrigemId = isset($origemOs['cliente']['id']) ? (int)$origemOs['cliente']['id'] : null;
            // Garantia da OS é somente leitura no PDV (recusa edição
            // vinda do cliente; eco igual passa). A descrição do
            // serviço e a garantia são registradas na venda abaixo,
            // como vieram da base — nunca do corpo do cliente.
            $recusaGarantia = pdvOsGarantiaEdicaoRecusada($body, pdvOsGarantiaDias($origemOs));
            if ($recusaGarantia !== null) {
                return [403, ['code' => 'GARANTIA_SOMENTE_LEITURA', 'message' => $recusaGarantia]];
            }
        }
        $itensIn = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        if (!$itensIn) return $err('Informe ao menos um item da venda.');
        $itens = []; $subtotal = 0; $descontoItens = 0;
        foreach ($itensIn as $i => $it) {
            if (!is_array($it)) return $err('Item ' . ($i + 1) . ' inválido.');
            $produtoId = (int)($it['produto_id'] ?? 0);
            $qtdRaw = $it['quantidade'] ?? 1;
            $qtd = is_numeric($qtdRaw) ? (float)$qtdRaw : 0.0;
            $preco = (int)($it['preco_unitario_centavos'] ?? -1);
            $descItem = max(0, (int)($it['desconto_centavos'] ?? 0));
            $descricaoItem = mb_substr(trim((string)($it['descricao'] ?? '')), 0, 180);
            if (!$produtoId && $descricaoItem === '') {
                return $err('Item ' . ($i + 1) . ' sem produto_id e sem descrição (item avulso precisa de descrição).');
            }
            $fracionado = !empty($config['venda_fracionada_ativa'])
                && (!empty($it['fracionado']) || !empty($it['pesavel']));
            if ($produtoId && $qtd <= 0) {
                return $err('Item ' . ($i + 1) . ': quantidade deve ser maior que zero.');
            }
            if ($produtoId && !$fracionado && floor($qtd) !== $qtd) {
                return $err('Item ' . ($i + 1) . ': quantidade de produto deve ser inteira maior que zero (a base controla produto por unidade). '
                    . 'Para vender por peso/fração, ative a venda fracionada nas configurações do PDV e marque o item como pesável.');
            }
            $serialItem = mb_substr(trim((string)($it['serial'] ?? $it['imei'] ?? '')), 0, 120) ?: null;
            if (!empty($config['serial_obrigatorio']) && $produtoId && $serialItem === null
                && empty($it['ja_na_base'])) {
                return $err('Item ' . ($i + 1) . ' (' . ($descricaoItem !== '' ? $descricaoItem : 'produto #' . $produtoId)
                    . '): informe o serial/IMEI (configuração do PDV exige).');
            }
            $garantiaItem = isset($it['garantia_meses'])
                ? max(0, min(120, (int)$it['garantia_meses']))
                : ((int)($config['garantia_meses_padrao'] ?? 0) > 0 ? (int)$config['garantia_meses_padrao'] : null);
            if (!$produtoId && $qtd <= 0) return $err('Item ' . ($i + 1) . ': quantidade deve ser maior que zero.');
            if ($preco < 0) return $err('Item ' . ($i + 1) . ' sem preco_unitario_centavos válido.');
            $subItem = (int)round($qtd * $preco);
            if ($descItem > $subItem) return $err('Item ' . ($i + 1) . ': desconto maior que o subtotal do item.');
            $itens[] = ['produto_id' => $produtoId ?: null,
                'servico_id' => !empty($it['servico_id']) ? (int)$it['servico_id'] : null,
                'ja_na_base' => !empty($it['ja_na_base']),
                'codigo' => mb_substr(trim((string)($it['codigo'] ?? '')), 0, 60) ?: null,
                'descricao' => $descricaoItem !== '' ? $descricaoItem : 'Produto #' . $produtoId,
                'quantidade' => ($produtoId && !$fracionado) ? (int)$qtd : round($qtd, 3),
                'preco_unitario_centavos' => $preco,
                'serial' => $serialItem, 'garantia_meses' => $garantiaItem,
                'desconto_centavos' => $descItem, 'subtotal_centavos' => $subItem - $descItem];
            $subtotal += $subItem; $descontoItens += $descItem;
        }
        $descontoGeral = max(0, (int)($body['desconto_geral_centavos'] ?? $body['desconto_total_centavos'] ?? 0));
        $descontoTotal = $descontoItens + $descontoGeral;
        if ($descontoTotal > $subtotal) return $err('Desconto maior que o subtotal da venda.');
        $total = $subtotal - $descontoTotal;
        // Desconto que já veio da origem (crédito de troca do pedido /
        // desconto geral da OS) não é desconto novo do operador: fica fora
        // do limite e da exigência de admin; só o excedente conta.
        $descontoNovo = max(0, $descontoTotal - $descontoOrigemCentavos);
        if ($descontoNovo > 0 && ($config['permissoes']['desconto'] ?? 'operador') === 'admin' && !$usuarioAdmin) {
            return $err('Desconto exige administrador (configuração do PDV).', 403);
        }
        if ($descontoNovo > 0 && !$usuarioAdmin
            && function_exists('pmAcaoPermitida')
            && !pmAcaoPermitida($conn, $usuarioId, 'pmPdvDesconto')) {
            return pmAcaoNegada('pmPdvDesconto', 'dar desconto no PDV');
        }
        $maxPct = (float)($config['desconto_max_pct'] ?? 100);
        if ($subtotal > 0 && ($descontoNovo * 100 / $subtotal) > $maxPct + 0.0001) {
            return $err('Desconto de ' . number_format($descontoNovo * 100 / $subtotal, 2, ',', '.')
                . '% acima do máximo permitido (' . number_format($maxPct, 2, ',', '.') . '%).');
        }
        $clienteId = !empty($body['cliente_id']) ? (int)$body['cliente_id'] : $clienteOrigemId;
        if (!empty($config['exigir_cliente']) && !$clienteId) {
            return $err('Cliente obrigatório nesta loja (configuração do PDV): selecione o cliente antes de finalizar.');
        }
        $pagamentosIn = is_array($body['pagamentos'] ?? null) ? $body['pagamentos'] : [];
        if (!$pagamentosIn && $total > 0) return $err('Informe ao menos um pagamento.');
        $registroFormas = pdvFormasPagamento($config);
        $pagamentos = []; $somaPagamentos = 0; $trocoRecebido = 0;
        foreach ($pagamentosIn as $i => $pg) {
            if (!is_array($pg)) return $err('Pagamento ' . ($i + 1) . ' inválido.');
            $forma = (string)($pg['forma'] ?? '');
            if (!isset($registroFormas[$forma])) return $err('Forma de pagamento inválida: ' . $forma . '.');
            if (!in_array($forma, (array)$config['formas_ativas'], true)) {
                return $err('Forma de pagamento desativada na configuração do PDV: '
                    . $registroFormas[$forma]['label'] . '.');
            }
            // Gateway futuro: provedor/estado/referência declarados no
            // pagamento. Manual é sempre 'aprovado' (registro do
            // operador); gateway exige referência externa do provedor
            // e só finaliza pendente/aprovado (recusado/expirado não
            // paga a venda). Sem declaração, manual segue igual.
            $declForma = $registroFormas[$forma];
            $provedorPag = trim((string)($pg['provedor'] ?? $declForma['provedor']));
            $estadoPag = trim((string)($pg['estado'] ?? 'aprovado'));
            $refExterna = trim((string)($pg['referencia_externa'] ?? ''));
            if ($provedorPag !== $declForma['provedor']) {
                return $err('Pagamento ' . ($i + 1) . ': provedor "' . $provedorPag
                    . '" não é o provedor declarado da forma ' . $declForma['label'] . '.');
            }
            if (!in_array($estadoPag, pdvEstadosPagamento(), true)) {
                return $err('Pagamento ' . ($i + 1) . ': estado inválido (use '
                    . implode(', ', pdvEstadosPagamento()) . ').');
            }
            if ($declForma['tipo'] === 'manual' && $estadoPag !== 'aprovado') {
                return $err('Pagamento ' . ($i + 1) . ': forma manual (' . $declForma['label']
                    . ') é registro do operador e só entra como aprovado.');
            }
            if ($declForma['tipo'] === 'gateway') {
                if ($refExterna === '' || mb_strlen($refExterna) > 160) {
                    return $err('Pagamento ' . ($i + 1) . ': forma de gateway (' . $declForma['label']
                        . ') exige referencia_externa do provedor (até 160 caracteres).');
                }
                if (!in_array($estadoPag, ['pendente', 'aprovado'], true)) {
                    return $err('Pagamento ' . ($i + 1) . ': pagamento ' . $estadoPag
                        . ' no gateway não finaliza a venda; tente outra forma.');
                }
                $duplicada = pdvDbOne($conn, "SELECT id FROM `{$p}pdv_pagamentos`
                    WHERE provedor = ? AND referencia_externa = ? LIMIT 1", [$provedorPag, $refExterna]);
                if ($duplicada) {
                    return [409, ['code' => 'REFERENCIA_DUPLICADA',
                        'message' => 'Referência externa já registrada neste provedor (pagamento #'
                            . (int)$duplicada['id'] . '); não duplicar a cobrança.']];
                }
            }
            $valor = (int)($pg['valor_centavos'] ?? 0);
            $recebido = isset($pg['recebido_centavos']) ? (int)$pg['recebido_centavos'] : $valor;
            if ($valor <= 0) return $err('Pagamento ' . ($i + 1) . ': valor_centavos deve ser maior que zero.');
            if ($recebido < $valor) return $err('Pagamento ' . ($i + 1) . ': recebido_centavos menor que o valor do pagamento.');
            if (!$declForma['permite_troco'] && $recebido > $valor) {
                return $err('Troco só pode ser dado em dinheiro: ajuste o pagamento em '
                    . $declForma['label'] . '.');
            }
            if ($declForma['requer_cliente'] && !$clienteId) {
                return $err($declForma['label'] . ' exige cliente identificado: selecione o cliente antes de finalizar.');
            }
            if (in_array($forma, ['tef_credito', 'tef_debito'], true)) {
                if (empty($config['tef_ativo'])) {
                    return $err('TEF/maquininha desativado nas configurações do PDV.');
                }
                if ($refExterna === '') {
                    return $err('Pagamento ' . ($i + 1) . ' em ' . $declForma['label']
                        . ': informe o NSU/autorização do comprovante da maquininha (referencia_externa).');
                }
            }
            if ($forma === 'vale_troca') {
                if ($refExterna === '') {
                    return $err('Pagamento ' . ($i + 1) . ' em vale-troca: informe o código do vale.');
                }
                $vale = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vales` WHERE codigo = ?", [$refExterna]);
                if (!$vale || (string)$vale['status'] !== 'ativo') {
                    return $err('Vale-troca ' . $refExterna . ' não encontrado ou já utilizado/cancelado.');
                }
                if (!empty($vale['validade_ate']) && (string)$vale['validade_ate'] < date('Y-m-d')) {
                    return $err('Vale-troca ' . $refExterna . ' vencido em ' . $vale['validade_ate'] . '.');
                }
                if ($valor > (int)$vale['saldo_centavos']) {
                    return $err('Vale-troca ' . $refExterna . ' com saldo de R$ '
                        . number_format((int)$vale['saldo_centavos'] / 100, 2, ',', '.')
                        . ', menor que o valor lançado.');
                }
            }
            if ($forma === 'pix' && !empty($config['pix_exige_confirmacao'])) {
                $txidPix = trim((string)($pg['pix_txid'] ?? $refExterna));
                $cobranca = $txidPix !== ''
                    ? pdvDbOne($conn, "SELECT * FROM `{$p}pdv_pix_cobrancas` WHERE txid = ?", [$txidPix])
                    : null;
                if (!$cobranca || (string)$cobranca['estado'] !== 'confirmado') {
                    return $err('Pix ainda não confirmado: gere o QR, aguarde o pagamento e confirme '
                        . 'na tela antes de finalizar (configuração do PDV exige confirmação).');
                }
                if ((int)$cobranca['valor_centavos'] < $valor) {
                    return $err('Pix confirmado de R$ '
                        . number_format((int)$cobranca['valor_centavos'] / 100, 2, ',', '.')
                        . ' é menor que o valor lançado no pagamento.');
                }
                $refExterna = $txidPix;
            }
            $pagamentos[] = ['forma' => $forma, 'valor_centavos' => $valor,
                'recebido_centavos' => $recebido, 'troco_centavos' => 0,
                'provedor' => $provedorPag, 'estado' => $estadoPag,
                'referencia_externa' => $refExterna !== '' ? $refExterna : null];
            $somaPagamentos += $valor;
            if ($forma === 'dinheiro') $trocoRecebido += $recebido - $valor;
        }
        if ($somaPagamentos < $total) {
            return $err('Pagamentos (R$ ' . number_format($somaPagamentos / 100, 2, ',', '.')
                . ') menores que o total da venda (R$ ' . number_format($total / 100, 2, ',', '.') . ').');
        }
        $excesso = $somaPagamentos - $total;
        $dinheiroTotal = 0;
        foreach ($pagamentos as $pg) if ($pg['forma'] === 'dinheiro') $dinheiroTotal += $pg['valor_centavos'];
        if ($excesso > $dinheiroTotal) {
            return $err('Troco só pode ser dado em dinheiro: o excesso sobre o total precisa estar no pagamento em dinheiro.');
        }
        // Excesso vira troco e reduz o aplicado em dinheiro (conferência).
        $restanteExcesso = $excesso;
        foreach ($pagamentos as $idx => $pg) {
            if ($pg['forma'] !== 'dinheiro') continue;
            $trocoLinha = $pg['recebido_centavos'] - $pg['valor_centavos'];
            $reducao = min($restanteExcesso, $pg['valor_centavos']);
            $pagamentos[$idx]['valor_centavos'] -= $reducao;
            $pagamentos[$idx]['troco_centavos'] = $trocoLinha + $reducao;
            $restanteExcesso -= $reducao;
        }
        $troco = $excesso + $trocoRecebido;
        // Pagar Depois implantado: fiado valida limite/saldo real antes
        // de criar qualquer coisa na base (acima do limite: bloqueia,
        // exige admin ou pede confirmação, conforme a central).
        $crediarioAtivo = crediarioInstalado($db, $instId);
        $fiadoTotal = 0;
        foreach ($pagamentos as $pg) if ($pg['forma'] === 'fiado') $fiadoTotal += $pg['valor_centavos'];
        if ($crediarioAtivo && $fiadoTotal > 0 && $clienteId) {
            ensureCrediarioSchema($conn, $p);
            $cfgCred = crediarioConfig($db, $inst);
            $resumoCred = crediarioResumoCliente($conn, $p, $cfgCred, $clienteId);
            $bloqueio = crediarioValidarUso($cfgCred, $resumoCred, $fiadoTotal, $usuarioAdmin,
                !empty($body['crediario_confirmado']));
            if ($bloqueio) return $bloqueio;
        }
        $vendedorId = !empty($body['vendedor_id']) ? (int)$body['vendedor_id'] : $usuarioId;
        $avisos = [];
        $vendaBaseId = null; $faturada = false; $rFat = null;
        $origemMarcada = false; $osFaturada = null; $lancamentoId = null; $pedidoStatus = null;
        if ($origemTipo === 'os') {
            // --- Origem OS: fatura a PRÓPRIA OS, sem venda duplicada ---
            // Produto da OS já baixou estoque e serviço não entra em venda
            // da base; criar venda + faturar OS duplicaria estoque/financeiro.
            $brutoOs = pdvDecimalCentavos($origemOs['totais']['bruto'] ?? 0);
            $somaJaNaBase = 0; $itensExtras = [];
            foreach ($itens as $it) {
                if ($it['ja_na_base']) $somaJaNaBase += $it['subtotal_centavos'];
                else $itensExtras[] = $it;
            }
            if (abs($somaJaNaBase - $brutoOs) > 1) {
                return $err('Itens da OS na grade divergem da OS #' . $origemId
                    . ' (remover/alterar item da OS pelo PDV não é suportado; ajuste na OS e importe de novo).', 409);
            }
            foreach ($itensExtras as $it) {
                if (!$it['produto_id'] && !$it['servico_id']) {
                    return $err('Item avulso "' . $it['descricao'] . '" não pode ser lançado na OS #' . $origemId
                        . ' (sem produto/serviço cadastrado). Cadastre, ou venda separado sem origem OS.');
                }
            }
            $clienteBaseId = $clienteId;
            foreach ($itensExtras as $it) {
                $pluralItem = $it['produto_id'] ? 'produtos' : 'servicos';
                $corpoItem = [($it['produto_id'] ? 'produto_id' : 'servico_id') => $it['produto_id'] ?: $it['servico_id'],
                    'quantidade' => $it['quantidade'],
                    'preco' => pdvCentavosDecimal($it['preco_unitario_centavos'])];
                if ($it['desconto_centavos'] > 0) {
                    $corpoItem['desconto'] = ['tipo' => 'real', 'valor' => pdvCentavosDecimal($it['desconto_centavos'])];
                }
                $rItem = maposApiRequest($db, $cfg, $ctxFull, 'POST', "os/{$origemId}/{$pluralItem}", $corpoItem);
                if (!$rItem['ok']) {
                    pdvAuditar($conn, $p, 'venda_finalizar_erro', $usuarioId, $turnoId, null,
                        'Item extra recusado ao lançar na OS #' . $origemId . '; conferir a OS antes de reenviar.',
                        ['uuid' => $uuid, 'origem_tipo' => 'os', 'origem_id' => $origemId]);
                    return [$rItem['status'] >= 400 ? $rItem['status'] : 502,
                        ['code' => 'MAPOS_API_ERROR',
                         'message' => 'A base recusou o item extra "' . $it['descricao'] . '" na OS #' . $origemId
                             . ' (HTTP ' . $rItem['status'] . '). Nada foi gravado no PDV; confira a OS (itens extras anteriores podem ter entrado) antes de reenviar.',
                         'base_error' => $rItem['data']]];
                }
                $avisos[] = 'Item extra lançado na OS #' . $origemId . ': ' . $it['descricao'] . '.';
            }
            // Desconto geral da grade prevalece na OS (extra adicionado à OS
            // zera o desconto geral dela, por isso reaplica quando preciso).
            if ($itensExtras || $descontoGeral !== $descontoOrigemCentavos) {
                $rDesc = maposApiRequest($db, $cfg, $ctxFull, 'PUT', "os/{$origemId}/desconto",
                    ['tipo' => 'real', 'valor' => pdvCentavosDecimal($descontoGeral)]);
                if (!$rDesc['ok']) {
                    return [$rDesc['status'] >= 400 ? $rDesc['status'] : 502,
                        ['code' => 'MAPOS_API_ERROR',
                         'message' => 'Desconto geral não aplicado na OS #' . $origemId . ' (HTTP ' . $rDesc['status']
                             . '). Nada foi gravado no PDV; confira a OS antes de reenviar.',
                         'base_error' => $rDesc['data']]];
                }
            }
            $avisos = array_merge($avisos, pdvAnotarOsPagamento($db, $cfg, $ctxFull, $origemId,
                $uuid, $turnoId, $pagamentos, $total, $origemOs));
            $rFat = pdvFaturarNaBase($db, $cfg, $ctxFull, $origemId, $pagamentos, $config, $uuid, 'os',
                null, $ctxDescricao);
            $faturada = $rFat['ok']; $osFaturada = $faturada; $origemMarcada = $faturada;
            $lancamentoId = isset($rFat['data']['data']['lancamento_id']) && $rFat['data']['data']['lancamento_id'] !== null
                ? (int)$rFat['data']['data']['lancamento_id'] : null;
            if (!$faturada) {
                $avisos[] = 'OS #' . $origemId . ' não faturou na base (HTTP ' . $rFat['status']
                    . '); reenviar o mesmo uuid tenta faturar de novo, sem duplicar.';
            }
        } else {
        // --- Sem origem ou origem pedido: venda na base via APIv2 ---
        $itensProduto = array_filter($itens, fn($it) => !empty($it['produto_id']));
        if (!$itensProduto) {
            return $err('Venda só com itens avulsos/descrição livre não pode ser faturada na base '
                . '(a venda da base só aceita produtos cadastrados). Cadastre o produto/serviço ou importe a OS.');
        }
        foreach ($itens as $it) {
            if (!$it['produto_id']) {
                $avisos[] = 'Item avulso "' . $it['descricao'] . '" registrado só no PDV; '
                    . 'não entra na venda da base (total da base pode diferir do PDV).';
            }
        }
        if ($origemTipo === 'pedido' && $descontoGeral < $descontoOrigemCentavos) {
            $avisos[] = 'Crédito de troca do pedido (R$ ' . number_format($descontoOrigemCentavos / 100, 2, ',', '.')
                . ') não foi aplicado integralmente como desconto geral na grade.';
        }
        // Reserva (claim) do pedido: impede dois caixas importarem o mesmo
        // pedido; revertida se a venda na base não vingar.
        $pedidoStatusOriginal = $origemPedido ? (string)$origemPedido['status'] : null;
        if ($origemTipo === 'pedido') {
            pdvDbExec($conn, "UPDATE `{$p}pedidos` SET status = 'Importado'
                WHERE id = ? AND LOWER(status) IN ('aberto','aprovado')
                  AND faturado_em IS NULL AND destino_id IS NULL", [$origemId]);
            $claim = pdvDbOne($conn, "SELECT status, destino_id FROM `{$p}pedidos` WHERE id = ?", [$origemId]);
            if (!$claim || (string)$claim['status'] !== 'Importado' || !empty($claim['destino_id'])) {
                return [409, ['code' => 'PEDIDO_NAO_IMPORTAVEL',
                    'message' => 'Pedido #' . $origemId . ' acabou de ser importado/faturado em outro caixa.']];
            }
        }
        $clienteBaseId = $clienteId;
        if (!$clienteBaseId) {
            $gen = pdvClienteConsumidorFinal($db, $cfg, $ctxFull, $conn, $p, $config);
            if (isset($gen['erro'])) {
                return [$gen['status'], ['code' => 'MAPOS_API_ERROR', 'message' => $gen['erro'],
                    'base_error' => $gen['base_error'] ?? null]];
            }
            $clienteBaseId = $gen['id'];
            $avisos[] = !empty($gen['explicito'])
                ? 'Venda sem cliente identificado lançada na base para o cliente padrão configurado'
                    . (!empty($gen['nome']) ? ' "' . $gen['nome'] . '"' : '') . ' (#' . $clienteBaseId . ').'
                : 'Venda sem cliente lançada na base para o cliente genérico "Consumidor Final" (#' . $clienteBaseId . ').';
        }
        // --- Venda na base via APIv2 (criar, itens, desconto, faturar) ---
        $obsOrigem = $origemTipo === 'pedido'
            ? ' Origem: pedido ' . (string)($origemPedido['codigo'] ?? ('#' . $origemId)) . ' (#' . $origemId
                . ', tipo ' . (string)($origemPedido['tipo'] ?? 'cliente') . ') importado no PDV'
                . ($descontoOrigemCentavos > 0
                    ? ', crédito de troca R$ ' . number_format($descontoOrigemCentavos / 100, 2, ',', '.')
                        . ' aplicado como desconto geral' : '') . '.'
            : '';
        // Observação visível na venda da base: sem UUID (interno).
        $obsVenda = '[PDV] Venda no ' . ($turno['caixa_nome'] ?: 'caixa')
            . ' — turno #' . $turno['id']
            . ($operadorNome ? ', operador ' . $operadorNome : '') . '.' . $obsOrigem;
        $criarVenda = function (int $cliId) use ($db, $cfg, $ctxFull, $vendedorId, $obsVenda) {
            return maposApiRequest($db, $cfg, $ctxFull, 'POST', 'vendas', [
                'cliente_id' => $cliId, 'vendedor_id' => $vendedorId, 'status' => 'Aberto',
                'observacoes' => $obsVenda,
            ]);
        };
        $rVenda = $criarVenda($clienteBaseId);
        $vendaBaseId = (int)($rVenda['data']['data']['id'] ?? 0);
        if ((!$rVenda['ok'] || !$vendaBaseId) && !$clienteId) {
            // Genérico automático excluído: busca/cria de novo. Cliente
            // padrão explícito excluído: erro claro, sem trocar a config.
            $gen = pdvClienteConsumidorFinal($db, $cfg, $ctxFull, $conn, $p, $config, true);
            if (isset($gen['erro']) && !empty($config['consumidor_final_explicito'])) {
                if ($origemTipo === 'pedido') pdvReverterClaimPedido($conn, $p, $origemId, (string)$pedidoStatusOriginal);
                return [$gen['status'], ['code' => 'CLIENTE_PADRAO_INVALIDO', 'message' => $gen['erro']]];
            }
            if (!isset($gen['erro']) && $gen['id'] !== $clienteBaseId) {
                $clienteBaseId = $gen['id'];
                $rVenda = $criarVenda($clienteBaseId);
                $vendaBaseId = (int)($rVenda['data']['data']['id'] ?? 0);
            }
        }
        if (!$rVenda['ok'] || !$vendaBaseId) {
            if ($origemTipo === 'pedido') pdvReverterClaimPedido($conn, $p, $origemId, (string)$pedidoStatusOriginal);
            pdvSyncRegistrar($conn, $p, $uuid, 'venda_finalizar',
                ['turno_id' => $turnoId, 'total_centavos' => $total], 'erro',
                'Criar venda na base falhou (HTTP ' . $rVenda['status'] . ').');
            return [$rVenda['status'] >= 400 ? $rVenda['status'] : 502,
                ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao criar a venda na base (HTTP ' . $rVenda['status'] . '). Nada foi gravado no PDV; pode reenviar com o mesmo uuid.',
                 'base_error' => $rVenda['data']]];
        }
        foreach ($itens as $it) {
            if (!$it['produto_id']) continue; // avulso: só no registro do PDV
            $corpoItem = ['produto_id' => $it['produto_id'], 'quantidade' => $it['quantidade'],
                'preco' => pdvCentavosDecimal($it['preco_unitario_centavos'])];
            if ($it['desconto_centavos'] > 0) {
                $corpoItem['desconto'] = ['tipo' => 'real', 'valor' => pdvCentavosDecimal($it['desconto_centavos'])];
            }
            $rItem = maposApiRequest($db, $cfg, $ctxFull, 'POST', "vendas/{$vendaBaseId}/produtos", $corpoItem);
            if (!$rItem['ok']) {
                if ($origemTipo === 'pedido') pdvReverterClaimPedido($conn, $p, $origemId, (string)$pedidoStatusOriginal);
                // Rollback pela API: cancelar a venda devolve o estoque já baixado.
                $rCanc = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', "vendas/{$vendaBaseId}", ['status' => 'Cancelado']);
                pdvSyncRegistrar($conn, $p, $uuid, 'venda_finalizar',
                    ['turno_id' => $turnoId, 'venda_base_id' => $vendaBaseId, 'total_centavos' => $total], 'erro',
                    'Item ' . $it['descricao'] . ' recusado pela base (HTTP ' . $rItem['status'] . ').');
                pdvAuditar($conn, $p, 'venda_finalizar_erro', $usuarioId, $turnoId, null,
                    'Item recusado pela base; venda base #' . $vendaBaseId
                    . ($rCanc['ok'] ? ' cancelada (estoque devolvido).' : ' NÃO pôde ser cancelada — verificar na base.'),
                    ['uuid' => $uuid, 'venda_base_id' => $vendaBaseId]);
                return [$rItem['status'] >= 400 ? $rItem['status'] : 502,
                    ['code' => 'MAPOS_API_ERROR',
                     'message' => 'A base recusou o item "' . $it['descricao'] . '" (HTTP ' . $rItem['status'] . '). '
                         . ($rCanc['ok'] ? 'A venda criada na base foi cancelada e o estoque devolvido.'
                                         : 'ATENÇÃO: não foi possível cancelar a venda #' . $vendaBaseId . ' na base; verifique manualmente.'),
                     'venda_base_id' => $vendaBaseId, 'base_error' => $rItem['data']]];
            }
        }
        if ($descontoGeral > 0) {
            $rDesc = maposApiRequest($db, $cfg, $ctxFull, 'PUT', "vendas/{$vendaBaseId}/desconto",
                ['tipo' => 'real', 'valor' => pdvCentavosDecimal($descontoGeral)]);
            if (!$rDesc['ok']) {
                $avisos[] = 'Desconto geral não aplicado na base (HTTP ' . $rDesc['status']
                    . '); a venda foi faturada sem ele na base — conferir o total.';
                pdvAuditar($conn, $p, 'venda_desconto_erro', $usuarioId, $turnoId, null,
                    'Desconto geral recusado pela base.', ['uuid' => $uuid, 'venda_base_id' => $vendaBaseId,
                    'desconto_geral_centavos' => $descontoGeral]);
            }
        }
        $rFat = pdvFaturarNaBase($db, $cfg, $ctxFull, $vendaBaseId, $pagamentos, $config, $uuid,
            'vendas', null, $ctxDescricao);
        $faturada = $rFat['ok'];
        $lancamentoId = isset($rFat['data']['data']['lancamento_id']) && $rFat['data']['data']['lancamento_id'] !== null
            ? (int)$rFat['data']['data']['lancamento_id'] : null;
        if (!$faturada) {
            $avisos[] = 'Venda criada na base (#' . $vendaBaseId . ') mas o faturamento falhou (HTTP '
                . $rFat['status'] . '); reenviar o mesmo uuid tenta faturar de novo.';
        }
        } // fim: sem origem / origem pedido (venda na base)
        // Comissão: a do funcionário vinculado ao vendedor manda;
        // sem ficha/comissão própria vale a geral da configuração.
        $comissaoPctVenda = (function_exists('faturamentoComissaoFuncionario')
            ? faturamentoComissaoFuncionario($conn, $p, (int)$vendedorId) : null)
            ?? (float)($config['comissao_pct'] ?? 0);
        // --- Registro próprio do PDV (idempotência pelo uuid UNIQUE) ---
        try {
            $vendaPdvId = pdvDbExec($conn, "INSERT INTO `{$p}pdv_vendas`
                (uuid, turno_id, venda_base_id, cliente_id, cliente_nome, vendedor_id, operador_id,
                 subtotal_centavos, desconto_centavos, total_centavos, status,
                 origem_tipo, origem_id, origem_descricao, garantia_dias,
                 caixa_id, terminal_id, dispositivo, criado_em_local,
                 ajuste_pos_fechamento, comissao_centavos, comissao_pct)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'finalizada', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$uuid, $turnoId, $vendaBaseId, $clienteId,
                 mb_substr(trim((string)($body['cliente_nome'] ?? '')), 0, 160) ?: null,
                 $vendedorId, $turno['operador_id'],
                 $subtotal, $descontoTotal, $total, $origemTipo, $origemId,
                 $origemTipo === 'os' ? pdvOsDescricaoServico($origemOs ?? []) : null,
                 $origemTipo === 'os' ? pdvOsGarantiaDias($origemOs ?? []) : null,
                 $turno['caixa_id'] ?? null, $turno['terminal_id'] ?? null,
                 isset($body['dispositivo']) ? mb_substr((string)$body['dispositivo'], 0, 120) : null,
                 isset($body['criado_em_local']) ? mb_substr((string)$body['criado_em_local'], 0, 40) : null,
                 $posFechamento ? 1 : 0,
                 pdvComissaoCentavos($total, $comissaoPctVenda),
                 $comissaoPctVenda > 0 ? $comissaoPctVenda : null]);
        } catch (Throwable $e) {
            // Corrida de reenvio: outro processo gravou o mesmo uuid.
            $existenteRow = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vendas` WHERE uuid = ?", [$uuid]);
            if (!$existenteRow) throw $e;
            $venda = pdvVendaNormalizar($conn, $p, $existenteRow);
            return [200, ['venda_pdv_id' => $venda['id'], 'uuid' => $uuid,
                'venda_base_id' => $venda['venda_base_id'], 'total_centavos' => $venda['total_centavos'],
                'troco_centavos' => $venda['troco_centavos'], 'idempotente' => true,
                'avisos' => ['Venda já registrada com este uuid (reenvio simultâneo).']]];
        }
        if ($origemTipo === 'pedido' && $vendaBaseId) {
            // Vínculo + status (Faturado se faturou; senão Importado, e o
            // reenvio do uuid conclui a marcação ao faturar).
            pdvMarcarPedidoImportado($conn, $p, $origemId, $vendaBaseId, $faturada);
            $origemMarcada = true;
            $pedidoStatus = $faturada ? 'Faturado' : 'Importado';
        }
        foreach ($itens as $it) {
            pdvDbExec($conn, "INSERT INTO `{$p}pdv_venda_itens`
                (venda_id, produto_id, codigo, descricao, quantidade, preco_unitario_centavos, desconto_centavos, subtotal_centavos, serial, garantia_meses)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$vendaPdvId, $it['produto_id'], $it['codigo'] ?? null, $it['descricao'], $it['quantidade'],
                 $it['preco_unitario_centavos'], $it['desconto_centavos'], $it['subtotal_centavos'],
                 $it['serial'] ?? null, $it['garantia_meses'] ?? null]);
        }
        foreach ($pagamentos as $pg) {
            pdvDbExec($conn, "INSERT INTO `{$p}pdv_pagamentos`
                (venda_id, forma, valor_centavos, recebido_centavos, troco_centavos,
                 provedor, estado, referencia_externa) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$vendaPdvId, $pg['forma'], $pg['valor_centavos'], $pg['recebido_centavos'],
                 $pg['troco_centavos'], $pg['provedor'] ?? 'manual', $pg['estado'] ?? 'aprovado',
                 $pg['referencia_externa'] ?? null]);
        }
        // Baixa vale-troca usado e vincula cobrança Pix confirmada.
        foreach ($pagamentos as $pg) {
            if ($pg['forma'] === 'vale_troca' && !empty($pg['referencia_externa'])) {
                pdvDbExec($conn, "UPDATE `{$p}pdv_vales`
                    SET saldo_centavos = GREATEST(0, saldo_centavos - ?),
                        status = CASE WHEN saldo_centavos - ? <= 0 THEN 'utilizado' ELSE status END
                    WHERE codigo = ? AND status = 'ativo'",
                    [$pg['valor_centavos'], $pg['valor_centavos'], $pg['referencia_externa']]);
            }
            if ($pg['forma'] === 'pix' && !empty($pg['referencia_externa'])) {
                pdvDbExec($conn, "UPDATE `{$p}pdv_pix_cobrancas` SET venda_uuid = ?
                    WHERE txid = ?", [$uuid, $pg['referencia_externa']]);
            }
        }
        // Suspensa/orçamento recuperado vira convertido nesta venda.
        if (!empty($body['suspensa_uuid'])) {
            pdvDbExec($conn, "UPDATE `{$p}pdv_suspensas` SET status = 'convertida'
                WHERE uuid = ? AND status = 'aberta'", [trim((string)$body['suspensa_uuid'])]);
        }
        pdvSyncRegistrar($conn, $p, $uuid, $origemTipo === 'os' ? 'os_faturar' : 'venda_finalizar',
            ['venda_pdv_id' => $vendaPdvId, 'venda_base_id' => $vendaBaseId, 'turno_id' => $turnoId,
             'origem_tipo' => $origemTipo, 'origem_id' => $origemId, 'total_centavos' => $total],
            $faturada ? 'enviado' : 'erro',
            $faturada ? null : 'Faturamento na base falhou (HTTP ' . $rFat['status'] . '); reenviar o uuid tenta de novo.');
        pdvAuditar($conn, $p, 'venda_finalizar', $usuarioId, $turnoId, $vendaPdvId, null,
            ['uuid' => $uuid, 'venda_base_id' => $vendaBaseId, 'total_centavos' => $total,
             'troco_centavos' => $troco, 'faturada_base' => $faturada,
             'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
             'origem_descricao' => $origemTipo === 'os' ? pdvOsDescricaoServico($origemOs ?? []) : null,
             'garantia_dias' => $origemTipo === 'os' ? pdvOsGarantiaDias($origemOs ?? []) : null,
             'origem_marcada' => $origemMarcada, 'os_faturada' => $osFaturada,
             'pedido_status' => $pedidoStatus, 'lancamento_id' => $lancamentoId,
             'ajuste_pos_fechamento' => $posFechamento]);
        if ($posFechamento) {
            // Divergência visível na Retaguarda: esperado recalculado
            // agora difere da conferência do fechamento administrativo.
            $esperadoAgora = pdvEsperadoPorForma($conn, $p, $turno);
            pdvAuditar($conn, $p, 'venda_pos_fechamento_retaguarda', $usuarioId, $turnoId, $vendaPdvId,
                'Venda offline sincronizada após fechamento administrativo da Retaguarda.',
                ['uuid' => $uuid, 'venda_base_id' => $vendaBaseId, 'total_centavos' => $total,
                 'esperado_agora' => $esperadoAgora,
                 'conferencia_fechamento' => $turno['conferencia'] ?? null,
                 'fechamento_motivo' => $turno['fechamento_motivo'] ?? null]);
            $avisos[] = 'Venda sincronizada após o fechamento administrativo da Retaguarda: '
                . 'registrada como ajuste pós-fechamento para conferência, sem reabrir o turno '
                . 'e sem duplicar (UUID idempotente).';
        }
        $venda = pdvVendaNormalizar($conn, $p,
            pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vendas` WHERE id = ?", [$vendaPdvId]));
        // Pagar Depois: fiado consome limite (uso idempotente pelo uuid);
        // sem fiado e com cliente, só histórico pagamento_no_ato.
        $crediarioInfo = null;
        if ($crediarioAtivo && $clienteId) {
            ensureCrediarioSchema($conn, $p);
            $vendaCred = $venda + ['cliente_nome' => trim((string)($body['cliente_nome'] ?? '')) ?: null];
            $crediarioInfo = crediarioRegistrarVendaPdv($conn, $p, crediarioConfig($db, $inst), $vendaCred,
                ['usuario_id' => $usuarioId, 'usuario_nome' => trim((string)($body['usuario_nome'] ?? '')) ?: null,
                 'confirmado' => !empty($body['crediario_confirmado'])]);
        }
        $payload = ['venda_pdv_id' => $vendaPdvId, 'uuid' => $uuid, 'venda_base_id' => $vendaBaseId,
            'cliente_base_id' => $clienteBaseId,
            'subtotal_centavos' => $subtotal, 'desconto_itens_centavos' => $descontoItens,
            'desconto_geral_centavos' => $descontoGeral, 'desconto_centavos' => $descontoTotal,
            'total_centavos' => $total, 'troco_centavos' => $troco,
            'faturada_base' => $faturada, 'status' => 'finalizada',
            'origem' => $origemTipo ? ['tipo' => $origemTipo, 'id' => $origemId] : null,
            'origem_marcada' => $origemMarcada, 'os_faturada' => $osFaturada,
            'pedido_status' => $pedidoStatus, 'lancamento_id' => $lancamentoId,
            'ajuste_pos_fechamento' => $posFechamento,
            'descricao_lancamento' => pdvDescricaoLancamento(array_merge($ctxDescricao,
                ['plural' => $origemTipo === 'os' ? 'os' : 'vendas',
                 'numero' => $origemTipo === 'os' ? (int)$origemId : (int)$vendaBaseId,
                 'fiado' => $fiadoTotal > 0])),
            'venda' => $venda, 'avisos' => $avisos, 'crediario' => $crediarioInfo];
        if (!$faturada) {
            return [502, array_merge(['code' => 'MAPOS_API_ERROR',
                'message' => $origemTipo === 'os'
                    ? 'Venda registrada no PDV, mas o faturamento da OS #' . $origemId . ' na base falhou. Reenvie o mesmo uuid para tentar faturar de novo (não duplica).'
                    : 'Venda registrada no PDV e criada na base, mas o faturamento na base falhou. Reenvie o mesmo uuid para tentar faturar de novo (não duplica a venda).',
                'base_error' => $rFat['data']], $payload)];
        }
        return [201, $payload];
    }
    case 'pdv/venda/cancelar': {
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255);
        if (!$usuarioId) return $err('usuario_id obrigatório.');
        if ($motivo === '') return $err('motivo do cancelamento obrigatório.');
        if (($config['permissoes']['cancelar'] ?? 'admin') === 'admin' && !$usuarioAdmin) {
            return $err('Só administrador pode cancelar venda faturada do PDV.', 403);
        }
        if (!$usuarioAdmin && function_exists('pmAcaoPermitida')
            && !pmAcaoPermitida($conn, $usuarioId, 'pmPdvCancelarVenda')) {
            return pmAcaoNegada('pmPdvCancelarVenda', 'cancelar venda do PDV');
        }
        $vendaRow = null;
        if (!empty($body['venda_pdv_id'])) {
            $vendaRow = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vendas` WHERE id = ?", [(int)$body['venda_pdv_id']]);
        } elseif (!empty($body['uuid'])) {
            $vendaRow = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vendas` WHERE uuid = ?", [trim((string)$body['uuid'])]);
        } else {
            return $err('Informe venda_pdv_id ou uuid da venda.');
        }
        if (!$vendaRow) return $err('Venda do PDV não encontrada.', 404);
        $venda = pdvVendaNormalizar($conn, $p, $vendaRow);
        if ($venda['status'] === 'cancelada') {
            return [200, ['venda_pdv_id' => $venda['id'], 'uuid' => $venda['uuid'],
                'venda_base_id' => $venda['venda_base_id'], 'status' => 'cancelada', 'ja_cancelada' => true,
                'aviso' => 'Venda já estava cancelada; nada foi alterado.']];
        }
        $baseCancelada = false; $pendenciaBase = false; $avisos = [];
        if ($venda['venda_base_id']) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'vendas/' . $venda['venda_base_id'],
                ['status' => 'Cancelado']);
            $baseCancelada = $r['ok'];
            if ($baseCancelada) {
                $avisos[] = 'Venda cancelada também na base (estoque devolvido pela base). '
                    . 'O lançamento financeiro do faturamento, se existir, precisa ser estornado na base.';
                $pendenciaBase = true; // estorno financeiro continua manual na base
            } else {
                $pendenciaBase = true;
                $avisos[] = 'A base recusou cancelar a venda #' . $venda['venda_base_id'] . ' (HTTP ' . $r['status']
                    . ', venda faturada com edição bloqueada). A venda PDV foi cancelada e a pendência de estorno '
                    . 'na base ficou registrada na auditoria: cancelar/estornar manualmente na base (estoque e financeiro).';
            }
        }
        // Origem importada não é reaberta automaticamente no cancelamento.
        if (($venda['origem_tipo'] ?? null) === 'os' && $venda['origem_id']) {
            $pendenciaBase = true;
            $avisos[] = 'Venda de origem OS #' . (int)$venda['origem_id']
                . ': a OS faturada e o lançamento financeiro precisam ser estornados manualmente na base.';
        } elseif (($venda['origem_tipo'] ?? null) === 'pedido' && $venda['origem_id']) {
            $avisos[] = 'Venda de origem pedido #' . (int)$venda['origem_id']
                . ': o pedido continua marcado como importado/faturado; reabra-o manualmente se for o caso.';
        }
        pdvDbExec($conn, "UPDATE `{$p}pdv_vendas` SET status = 'cancelada', motivo_cancelamento = ? WHERE id = ?",
            [$motivo, $venda['id']]);
        // Pagar Depois: cancelar a venda estorna o uso do limite.
        if (crediarioInstalado($db, $instId)) {
            ensureCrediarioSchema($conn, $p);
            $estornoCred = crediarioEstornarVendaPdv($conn, $p, crediarioConfig($db, $inst), $venda,
                ['usuario_id' => $usuarioId,
                 'usuario_nome' => trim((string)($body['usuario_nome'] ?? '')) ?: null], $motivo);
            if ($estornoCred) $avisos[] = 'Uso do Crediário do Cliente estornado (limite do cliente liberado).';
        }
        pdvSyncRegistrar($conn, $p, $venda['uuid'], 'venda_cancelar',
            ['venda_pdv_id' => $venda['id'], 'venda_base_id' => $venda['venda_base_id'], 'motivo' => $motivo],
            $baseCancelada ? 'enviado' : 'erro',
            $baseCancelada ? null : 'Cancelamento/estorno pendente na base (venda #' . $venda['venda_base_id'] . ').');
        pdvAuditar($conn, $p, 'venda_cancelar', $usuarioId, $venda['turno_id'], $venda['id'], $motivo,
            ['uuid' => $venda['uuid'], 'venda_base_id' => $venda['venda_base_id'],
             'total_centavos' => $venda['total_centavos'], 'base_cancelada' => $baseCancelada,
             'pendencia_base' => $pendenciaBase,
             'origem_tipo' => $venda['origem_tipo'] ?? null, 'origem_id' => $venda['origem_id'] ?? null]);
        if ($pendenciaBase) {
            pdvAuditar($conn, $p, 'pendencia_estorno_base', $usuarioId, $venda['turno_id'], $venda['id'], $motivo,
                ['venda_base_id' => $venda['venda_base_id'], 'base_cancelada' => $baseCancelada,
                 'acao' => 'Estornar na base: venda, estoque (se não devolvido) e lançamento financeiro do faturamento.']);
        }
        return [200, ['venda_pdv_id' => $venda['id'], 'uuid' => $venda['uuid'],
            'venda_base_id' => $venda['venda_base_id'], 'status' => 'cancelada',
            'base_cancelada' => $baseCancelada, 'pendencia_base' => $pendenciaBase, 'avisos' => $avisos]];
    }
    case 'pdv/vendas': {
        $turnoId = (int)($query['turno_id'] ?? $body['turno_id'] ?? 0);
        $limite = max(1, min(200, (int)($query['limite'] ?? 50)));
        if ($turnoId) {
            $rows = pdvDbAll($conn, "SELECT * FROM `{$p}pdv_vendas` WHERE turno_id = ? ORDER BY id DESC LIMIT {$limite}",
                [$turnoId]);
        } else {
            $rows = pdvDbAll($conn, "SELECT * FROM `{$p}pdv_vendas` ORDER BY id DESC LIMIT {$limite}");
        }
        $vendas = array_map(fn($row) => pdvVendaNormalizar($conn, $p, $row), $rows);
        return [200, ['vendas' => $vendas, 'turno_id' => $turnoId ?: null]];
    }
    case 'pdv/admin/resumo':
    case 'pdv/relatorios': {
        if (isset($query['usuario_admin']) || isset($body['usuario_admin'])) {
            if (!$usuarioAdmin) return $err('Relatório do PDV exige administrador.', 403);
        }
        $inicio = trim((string)($query['inicio'] ?? $body['inicio'] ?? ''));
        $fim = trim((string)($query['fim'] ?? $body['fim'] ?? ''));
        $inicioDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? $inicio . ' 00:00:00'
            : (strtotime($inicio) ? date('Y-m-d H:i:s', strtotime($inicio)) : date('Y-m-d 00:00:00', strtotime('-29 days')));
        $fimDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim . ' 23:59:59'
            : (strtotime($fim) ? date('Y-m-d H:i:s', strtotime($fim)) : date('Y-m-d 23:59:59'));
        $vendasRows = pdvDbAll($conn, "SELECT v.*, t.operador_id AS turno_operador_id
            FROM `{$p}pdv_vendas` v JOIN `{$p}pdv_turnos` t ON t.id = v.turno_id
            WHERE v.created_at BETWEEN ? AND ? ORDER BY v.id", [$inicioDt, $fimDt]);
        $finalizadas = array_filter($vendasRows, fn($v) => $v['status'] === 'finalizada');
        $canceladas = array_filter($vendasRows, fn($v) => $v['status'] === 'cancelada');
        $totalCentavos = 0; $descontoCentavos = 0; $porOperador = [];
        foreach ($finalizadas as $v) {
            $totalCentavos += (int)$v['total_centavos'];
            $descontoCentavos += (int)$v['desconto_centavos'];
            $op = (int)($v['operador_id'] ?? $v['turno_operador_id']);
            $porOperador[$op] ??= ['operador_id' => $op, 'quantidade_vendas' => 0, 'total_centavos' => 0];
            $porOperador[$op]['quantidade_vendas']++;
            $porOperador[$op]['total_centavos'] += (int)$v['total_centavos'];
        }
        foreach ($porOperador as $op => $dados) {
            $porOperador[$op]['ticket_medio_centavos'] = $dados['quantidade_vendas']
                ? (int)round($dados['total_centavos'] / $dados['quantidade_vendas']) : 0;
        }
        $porForma = [];
        foreach (pdvDbAll($conn, "SELECT pg.forma, COUNT(*) AS quantidade, COALESCE(SUM(pg.valor_centavos),0) AS total
                FROM `{$p}pdv_pagamentos` pg JOIN `{$p}pdv_vendas` v ON v.id = pg.venda_id
                WHERE v.status = 'finalizada' AND v.created_at BETWEEN ? AND ? GROUP BY pg.forma",
                [$inicioDt, $fimDt]) as $r) {
            $porForma[] = ['forma' => (string)$r['forma'],
                'label' => pdvFormasPagamento($config)[(string)$r['forma']]['label'] ?? (string)$r['forma'],
                'quantidade' => (int)$r['quantidade'], 'total_centavos' => (int)$r['total']];
        }
        $movimentacoes = ['sangria' => ['quantidade' => 0, 'total_centavos' => 0],
                          'suprimento' => ['quantidade' => 0, 'total_centavos' => 0]];
        foreach (pdvDbAll($conn, "SELECT tipo, COUNT(*) AS quantidade, COALESCE(SUM(valor_centavos),0) AS total
                FROM `{$p}pdv_movimentacoes` WHERE created_at BETWEEN ? AND ? GROUP BY tipo",
                [$inicioDt, $fimDt]) as $r) {
            if (isset($movimentacoes[(string)$r['tipo']])) {
                $movimentacoes[(string)$r['tipo']] = ['quantidade' => (int)$r['quantidade'],
                    'total_centavos' => (int)$r['total']];
            }
        }
        // Turnos enriquecidos p/ a Retaguarda: operador/terminal,
        // esperado por forma (abertos, p/ fechar offline), fechamento
        // administrativo e ajustes pós-fechamento já sincronizados.
        $enriquecerTurno = function (array $row) use ($conn, $p): array {
            $turno = pdvTurnoNormalizar($row);
            $turno['operador_nome'] = $turno['operador_nome']
                ?? pdvUsuarioNome($conn, $turno['operador_id']);
            if ($turno['status'] === 'aberto') {
                $turno['esperado_por_forma'] = pdvEsperadoPorForma($conn, $p, $turno);
            }
            $aj = pdvDbOne($conn, "SELECT COUNT(*) AS qtd,
                    COALESCE(SUM(total_centavos),0) AS total FROM `{$p}pdv_vendas`
                WHERE turno_id = ? AND ajuste_pos_fechamento = 1 AND status = 'finalizada'",
                [$turno['id']]);
            $turno['ajustes_pos_fechamento'] = [
                'quantidade_vendas' => (int)($aj['qtd'] ?? 0),
                'total_centavos' => (int)($aj['total'] ?? 0),
            ];
            if ($turno['status'] === 'fechado') {
                $z = pdvDbOne($conn, "SELECT numero, conferencia_estado
                    FROM `{$p}pdv_reducoes_z` WHERE turno_id = ?", [$turno['id']]);
                $turno['reducao_z_numero'] = $z ? (int)$z['numero'] : null;
                $turno['conferencia_estado'] = $z ? (string)$z['conferencia_estado'] : null;
            }
            return $turno;
        };
        $sqlTurnos = "SELECT t.*, u.nome AS operador_nome,
                term.nome AS terminal_nome, term.ultimo_acesso_em AS terminal_ultimo_acesso_em
            FROM `{$p}pdv_turnos` t
            LEFT JOIN usuarios u ON u.idUsuarios = t.operador_id
            LEFT JOIN `{$p}pdv_terminais` term ON term.id = t.terminal_id";
        $turnos = []; $divergencias = [];
        foreach (pdvDbAll($conn, $sqlTurnos . "
                WHERE t.aberto_em BETWEEN ? AND ? ORDER BY t.id DESC LIMIT 200", [$inicioDt, $fimDt]) as $row) {
            $turno = $enriquecerTurno($row);
            $turnos[] = $turno;
            if ($turno['status'] === 'fechado' && (int)($turno['diferenca_centavos'] ?? 0) !== 0) {
                $divergencias[] = $turno;
            }
        }
        // Todos os turnos abertos (mesmo fora do período): a Retaguarda
        // precisa enxergar o caixa offline esquecido aberto.
        $turnosAbertos = [];
        foreach (pdvDbAll($conn, $sqlTurnos . "
                WHERE t.status = 'aberto' ORDER BY t.aberto_em ASC LIMIT 100") as $row) {
            $turnosAbertos[] = $enriquecerTurno($row);
        }
        // Ajustes pós-fechamento (vendas/movimentações sincronizadas
        // depois do fechamento administrativo) p/ conferência.
        $ajustesPos = [];
        foreach (pdvDbAll($conn, "SELECT v.id, v.turno_id, v.venda_base_id, v.total_centavos,
                    v.origem_tipo, v.origem_id, v.criado_em_local, v.created_at,
                    t.caixa_nome, t.fechamento_motivo
                FROM `{$p}pdv_vendas` v JOIN `{$p}pdv_turnos` t ON t.id = v.turno_id
                WHERE v.ajuste_pos_fechamento = 1 ORDER BY v.id DESC LIMIT 100") as $r) {
            $ajustesPos[] = ['tipo' => 'venda', 'venda_pdv_id' => (int)$r['id'],
                'turno_id' => (int)$r['turno_id'],
                'venda_base_id' => isset($r['venda_base_id']) && $r['venda_base_id'] !== null ? (int)$r['venda_base_id'] : null,
                'total_centavos' => (int)$r['total_centavos'],
                'origem_tipo' => $r['origem_tipo'] ?? null,
                'origem_id' => isset($r['origem_id']) && $r['origem_id'] !== null ? (int)$r['origem_id'] : null,
                'caixa_nome' => (string)$r['caixa_nome'],
                'fechamento_motivo' => $r['fechamento_motivo'] ?? null,
                'criado_em_local' => $r['criado_em_local'] ?? null,
                'sincronizado_em' => $r['created_at'] ?? null];
        }
        foreach (pdvDbAll($conn, "SELECT m.id, m.turno_id, m.tipo, m.valor_centavos, m.motivo,
                    m.created_at, t.caixa_nome
                FROM `{$p}pdv_movimentacoes` m JOIN `{$p}pdv_turnos` t ON t.id = m.turno_id
                WHERE m.ajuste_pos_fechamento = 1 ORDER BY m.id DESC LIMIT 100") as $r) {
            $ajustesPos[] = ['tipo' => 'movimentacao', 'movimentacao_id' => (int)$r['id'],
                'turno_id' => (int)$r['turno_id'], 'movimentacao_tipo' => (string)$r['tipo'],
                'total_centavos' => (int)$r['valor_centavos'],
                'motivo' => $r['motivo'] ?? null,
                'caixa_nome' => (string)$r['caixa_nome'],
                'sincronizado_em' => $r['created_at'] ?? null];
        }
        $porCaixa = []; $porTerminal = []; $porDia = [];
        foreach ($finalizadas as $v) {
            $cid = isset($v['caixa_id']) && $v['caixa_id'] !== null ? (int)$v['caixa_id'] : 0;
            $tid = isset($v['terminal_id']) && $v['terminal_id'] !== null ? (int)$v['terminal_id'] : 0;
            $dia = substr((string)$v['created_at'], 0, 10);
            $porCaixa[$cid] ??= ['caixa_id' => $cid ?: null, 'quantidade_vendas' => 0, 'total_centavos' => 0];
            $porCaixa[$cid]['quantidade_vendas']++; $porCaixa[$cid]['total_centavos'] += (int)$v['total_centavos'];
            $porTerminal[$tid] ??= ['terminal_id' => $tid ?: null, 'quantidade_vendas' => 0, 'total_centavos' => 0];
            $porTerminal[$tid]['quantidade_vendas']++; $porTerminal[$tid]['total_centavos'] += (int)$v['total_centavos'];
            $porDia[$dia] ??= ['dia' => $dia, 'quantidade_vendas' => 0, 'total_centavos' => 0];
            $porDia[$dia]['quantidade_vendas']++; $porDia[$dia]['total_centavos'] += (int)$v['total_centavos'];
        }
        $nomesCaixa = []; $nomesTerminal = [];
        foreach (pdvDbAll($conn, "SELECT id, nome FROM `{$p}pdv_caixas`") as $r) $nomesCaixa[(int)$r['id']] = (string)$r['nome'];
        foreach (pdvDbAll($conn, "SELECT id, nome FROM `{$p}pdv_terminais`") as $r) $nomesTerminal[(int)$r['id']] = (string)$r['nome'];
        foreach ($porCaixa as $k => $d) $porCaixa[$k]['caixa_nome'] = $d['caixa_id'] ? ($nomesCaixa[$d['caixa_id']] ?? ('Caixa #' . $d['caixa_id'])) : 'Sem caixa vinculado';
        foreach ($porTerminal as $k => $d) $porTerminal[$k]['terminal_nome'] = $d['terminal_id'] ? ($nomesTerminal[$d['terminal_id']] ?? ('Terminal #' . $d['terminal_id'])) : 'Sem terminal vinculado';
        $porCaixa = array_values($porCaixa); $porTerminal = array_values($porTerminal);
        ksort($porDia); $porDia = array_values($porDia);
        $qtdFinalizadas = count($finalizadas);
        // Sincronização offline no período (detalhe: pdv/sync/relatorio).
        $syncPorEstado = ['aplicado' => 0, 'conflito' => 0, 'erro' => 0, 'descartado' => 0];
        foreach (pdvDbAll($conn, "SELECT estado, COUNT(*) AS n FROM `{$p}pdv_sync_queue`
                WHERE tipo LIKE 'sync:%' AND criado_em BETWEEN ? AND ? GROUP BY estado",
                [$inicioDt, $fimDt]) as $r) {
            $syncPorEstado[(string)$r['estado']] = (int)$r['n'];
        }
        // Verificação dos fechamentos no relatório (v1.6.46): Z do
        // período (backfill dos fechados antigos), estados e
        // pendências — entra na área central via pdv/relatorios.
        pdvReducoesZBackfill($conn, $p, $config, $inicioDt, $fimDt);
        $fechResumo = ['pendentes' => 0, 'conferidos' => 0, 'divergentes' => 0,
            'reducoes_z_periodo' => 0, 'diferenca_total_periodo_centavos' => 0];
        foreach (pdvDbAll($conn, "SELECT conferencia_estado, COUNT(*) AS n
                FROM `{$p}pdv_reducoes_z` GROUP BY conferencia_estado") as $r) {
            $chave = ['pendente' => 'pendentes', 'conferido' => 'conferidos',
                      'divergente' => 'divergentes'][(string)$r['conferencia_estado']] ?? null;
            if ($chave) $fechResumo[$chave] = (int)$r['n'];
        }
        $zPeriodo = pdvDbOne($conn, "SELECT COUNT(*) AS n,
                COALESCE(SUM(t.diferenca_centavos),0) AS dif
            FROM `{$p}pdv_reducoes_z` z JOIN `{$p}pdv_turnos` t ON t.id = z.turno_id
            WHERE t.fechado_em BETWEEN ? AND ?", [$inicioDt, $fimDt]) ?: [];
        $fechResumo['reducoes_z_periodo'] = (int)($zPeriodo['n'] ?? 0);
        $fechResumo['diferenca_total_periodo_centavos'] = (int)($zPeriodo['dif'] ?? 0);
        return [200, [
            'inicio' => $inicioDt, 'fim' => $fimDt,
            'fechamentos' => $fechResumo,
            'quantidade_vendas' => $qtdFinalizadas,
            'total_centavos' => $totalCentavos,
            'desconto_total_centavos' => $descontoCentavos,
            'ticket_medio_centavos' => $qtdFinalizadas ? (int)round($totalCentavos / $qtdFinalizadas) : 0,
            'por_forma' => $porForma,
            'pagamentos_por_provedor_estado' => array_map(fn($r) => [
                'provedor' => (string)$r['provedor'], 'estado' => (string)$r['estado'],
                'quantidade' => (int)$r['quantidade'], 'total_centavos' => (int)$r['total'],
                'conciliados' => (int)$r['conciliados']],
                pdvDbAll($conn, "SELECT pg.provedor, pg.estado, COUNT(*) AS quantidade,
                    COALESCE(SUM(pg.valor_centavos),0) AS total,
                    SUM(CASE WHEN pg.conciliado_em IS NOT NULL THEN 1 ELSE 0 END) AS conciliados
                    FROM `{$p}pdv_pagamentos` pg JOIN `{$p}pdv_vendas` v ON v.id = pg.venda_id
                    WHERE v.status = 'finalizada' AND v.created_at BETWEEN ? AND ?
                    GROUP BY pg.provedor, pg.estado ORDER BY pg.provedor, pg.estado",
                    [$inicioDt, $fimDt])),
            'por_operador' => array_values($porOperador),
            'por_vendedor' => (function () use ($finalizadas, $conn): array {
                $porVendedor = [];
                foreach ($finalizadas as $v) {
                    $vid = (int)($v['vendedor_id'] ?? $v['operador_id'] ?? 0);
                    $porVendedor[$vid] ??= ['vendedor_id' => $vid ?: null,
                        'vendedor_nome' => $vid ? pdvUsuarioNome($conn, $vid) : null,
                        'quantidade_vendas' => 0, 'total_centavos' => 0, 'comissao_centavos' => 0];
                    $porVendedor[$vid]['quantidade_vendas']++;
                    $porVendedor[$vid]['total_centavos'] += (int)$v['total_centavos'];
                    $porVendedor[$vid]['comissao_centavos'] += (int)($v['comissao_centavos'] ?? 0);
                }
                return array_values($porVendedor);
            })(),
            'comissao_total_centavos' => array_sum(array_map(
                fn($v) => (int)($v['comissao_centavos'] ?? 0), $finalizadas)),
            'devolucoes' => (function () use ($conn, $p, $inicioDt, $fimDt): array {
                try {
                    $r = pdvDbOne($conn, "SELECT COUNT(*) AS qtd,
                        COALESCE(SUM(valor_centavos),0) AS total FROM `{$p}pdv_devolucoes`
                        WHERE created_at BETWEEN ? AND ?", [$inicioDt, $fimDt]) ?: [];
                    return ['quantidade' => (int)($r['qtd'] ?? 0),
                        'total_centavos' => (int)($r['total'] ?? 0)];
                } catch (Throwable $e) { return ['quantidade' => 0, 'total_centavos' => 0]; }
            })(),
            'cancelamentos' => ['quantidade' => count($canceladas),
                'total_centavos' => array_sum(array_map(fn($v) => (int)$v['total_centavos'], $canceladas))],
            'sangrias' => $movimentacoes['sangria'],
            'suprimentos' => $movimentacoes['suprimento'],
            // Detalhe com autorizador (auditoria da autenticação no ato).
            'movimentacoes_detalhe' => array_map(fn($r) => [
                'id' => (int)$r['id'], 'tipo' => (string)$r['tipo'],
                'valor_centavos' => (int)$r['valor_centavos'],
                'motivo' => $r['motivo'] ?? null,
                'operador_id' => isset($r['usuario_id']) && $r['usuario_id'] !== null ? (int)$r['usuario_id'] : null,
                'operador_nome' => $r['operador_nome'] ?? null,
                'autorizador_id' => isset($r['autorizador_id']) && $r['autorizador_id'] !== null ? (int)$r['autorizador_id'] : null,
                'autorizador_nome' => $r['autorizador_nome'] ?? null,
                'autorizado_em' => $r['autorizado_em'] ?? null,
                'criado_em' => $r['created_at'] ?? null],
                pdvDbAll($conn, "SELECT m.*, u.nome AS operador_nome
                    FROM `{$p}pdv_movimentacoes` m
                    LEFT JOIN usuarios u ON u.idUsuarios = m.usuario_id
                    WHERE m.created_at BETWEEN ? AND ? ORDER BY m.id DESC LIMIT 100",
                    [$inicioDt, $fimDt])),
            'turnos' => $turnos,
            'turnos_abertos' => $turnosAbertos,
            'ajustes_pos_fechamento' => $ajustesPos,
            'divergencias' => $divergencias,
            'por_caixa' => $porCaixa, 'por_terminal' => $porTerminal, 'por_dia' => $porDia,
            'sincronizacao' => ['por_estado' => $syncPorEstado,
                'enviadas' => $syncPorEstado['aplicado'] ?? 0,
                'pendentes' => ($syncPorEstado['conflito'] ?? 0) + ($syncPorEstado['erro'] ?? 0),
                'conflitos' => $syncPorEstado['conflito'] ?? 0],
        ]];
    }
    case 'pdv/suspender': {
        // Suspender venda / salvar orçamento: grade guardada no Painel
        // (recuperável em qualquer caixa), sem baixar estoque/financeiro.
        $tipo = strtolower(trim((string)($body['tipo'] ?? 'suspensa')));
        if (!in_array($tipo, ['suspensa', 'orcamento'], true)) {
            return $err('Tipo inválido: use suspensa ou orcamento.');
        }
        $itens = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        if (!$itens) return $err('Informe ao menos um item para suspender/orçar.');
        $uuid = trim((string)($body['uuid'] ?? '')) ?: pdvNovoUuid();
        if (!pdvUuidValido($uuid)) return $err('uuid inválido.');
        $existente = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_suspensas` WHERE uuid = ?", [$uuid]);
        if ($existente && (string)$existente['status'] === 'aberta') {
            return [200, ['suspensa_id' => (int)$existente['id'], 'uuid' => $uuid,
                'tipo' => $existente['tipo'], 'ja_existia' => true]];
        }
        $total = 0;
        foreach ($itens as $it) {
            if (!is_array($it)) continue;
            $total += (int)($it['subtotal_centavos']
                ?? round((float)($it['quantidade'] ?? 1) * (int)($it['preco_unitario_centavos'] ?? 0))
                - (int)($it['desconto_centavos'] ?? 0));
        }
        $desconto = max(0, (int)($body['desconto_centavos'] ?? $body['desconto_geral_centavos'] ?? 0));
        $total = max(0, $total - $desconto);
        $validade = $tipo === 'orcamento'
            ? date('Y-m-d', strtotime('+' . (int)($config['orcamento_validade_dias'] ?? 7) . ' days'))
            : null;
        $id = pdvDbExec($conn, "INSERT INTO `{$p}pdv_suspensas`
            (uuid, tipo, operador_id, caixa_id, terminal_id, cliente_id, cliente_nome,
             vendedor_id, itens, desconto_centavos, total_centavos, observacoes, validade_ate)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid, $tipo, $usuarioId ?: null,
             !empty($body['caixa_id']) ? (int)$body['caixa_id'] : null,
             !empty($body['terminal_id']) ? (int)$body['terminal_id'] : null,
             !empty($body['cliente_id']) ? (int)$body['cliente_id'] : null,
             mb_substr(trim((string)($body['cliente_nome'] ?? '')), 0, 160) ?: null,
             !empty($body['vendedor_id']) ? (int)$body['vendedor_id'] : null,
             json_encode($itens, JSON_UNESCAPED_UNICODE), $desconto, $total,
             mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 500) ?: null, $validade]);
        pdvAuditar($conn, $p, $tipo === 'orcamento' ? 'orcamento_salvar' : 'venda_suspender',
            $usuarioId ?: null, null, null, null, ['uuid' => $uuid, 'total_centavos' => $total]);
        return [201, ['suspensa_id' => $id, 'uuid' => $uuid, 'tipo' => $tipo,
            'total_centavos' => $total, 'validade_ate' => $validade]];
    }
    case 'pdv/suspensas': {
        $tipo = trim((string)($query['tipo'] ?? ''));
        $rows = $tipo !== ''
            ? pdvDbAll($conn, "SELECT * FROM `{$p}pdv_suspensas`
                WHERE status = 'aberta' AND tipo = ? ORDER BY id DESC LIMIT 100", [$tipo])
            : pdvDbAll($conn, "SELECT * FROM `{$p}pdv_suspensas`
                WHERE status = 'aberta' ORDER BY id DESC LIMIT 100");
        $lista = array_map(function ($r) {
            $itens = json_decode((string)($r['itens'] ?? '[]'), true);
            return ['id' => (int)$r['id'], 'uuid' => $r['uuid'], 'tipo' => $r['tipo'],
                'operador_id' => $r['operador_id'] !== null ? (int)$r['operador_id'] : null,
                'cliente_id' => $r['cliente_id'] !== null ? (int)$r['cliente_id'] : null,
                'cliente_nome' => $r['cliente_nome'], 'vendedor_id' => $r['vendedor_id'] !== null ? (int)$r['vendedor_id'] : null,
                'itens' => is_array($itens) ? $itens : [],
                'quantidade_itens' => is_array($itens) ? count($itens) : 0,
                'desconto_centavos' => (int)$r['desconto_centavos'],
                'total_centavos' => (int)$r['total_centavos'],
                'observacoes' => $r['observacoes'], 'validade_ate' => $r['validade_ate'],
                'vencido' => !empty($r['validade_ate']) && (string)$r['validade_ate'] < date('Y-m-d'),
                'created_at' => $r['created_at']];
        }, $rows);
        return [200, ['suspensas' => $lista]];
    }
    case 'pdv/suspensa/recuperar': {
        $uuid = trim((string)($body['uuid'] ?? ''));
        $row = $uuid !== ''
            ? pdvDbOne($conn, "SELECT * FROM `{$p}pdv_suspensas` WHERE uuid = ?", [$uuid])
            : pdvDbOne($conn, "SELECT * FROM `{$p}pdv_suspensas` WHERE id = ?", [(int)($body['id'] ?? 0)]);
        if (!$row) return $err('Venda suspensa/orçamento não encontrado.', 404);
        if ((string)$row['status'] !== 'aberta') {
            return [409, ['code' => 'SUSPENSA_FECHADA',
                'message' => 'Esta venda suspensa/orçamento já foi ' . $row['status'] . '.']];
        }
        $itens = json_decode((string)($row['itens'] ?? '[]'), true);
        return [200, ['uuid' => $row['uuid'], 'tipo' => $row['tipo'],
            'cliente_id' => $row['cliente_id'] !== null ? (int)$row['cliente_id'] : null,
            'cliente_nome' => $row['cliente_nome'],
            'vendedor_id' => $row['vendedor_id'] !== null ? (int)$row['vendedor_id'] : null,
            'itens' => is_array($itens) ? $itens : [],
            'desconto_centavos' => (int)$row['desconto_centavos'],
            'total_centavos' => (int)$row['total_centavos'],
            'validade_ate' => $row['validade_ate'],
            'vencido' => !empty($row['validade_ate']) && (string)$row['validade_ate'] < date('Y-m-d')]];
    }
    case 'pdv/suspensa/excluir': {
        $uuid = trim((string)($body['uuid'] ?? ''));
        if ($uuid === '' && empty($body['id'])) return $err('Informe uuid ou id.');
        if ($uuid !== '') {
            pdvDbExec($conn, "UPDATE `{$p}pdv_suspensas` SET status = 'excluida'
                WHERE uuid = ? AND status = 'aberta'", [$uuid]);
        } else {
            pdvDbExec($conn, "UPDATE `{$p}pdv_suspensas` SET status = 'excluida'
                WHERE id = ? AND status = 'aberta'", [(int)$body['id']]);
        }
        return [200, ['excluida' => true]];
    }
    case 'pdv/venda/consultar': {
        // Consultar venda antiga (2ª via): busca por nº PDV, venda da
        // base, uuid, cliente ou serial/IMEI.
        $busca = trim((string)($query['busca'] ?? ''));
        $limite = max(1, min(50, (int)($query['limite'] ?? 20)));
        if ($busca === '') return $err('Informe a busca (nº da venda, cliente ou serial/IMEI).');
        $rows = [];
        if (ctype_digit($busca)) {
            $rows = pdvDbAll($conn, "SELECT * FROM `{$p}pdv_vendas`
                WHERE id = ? OR venda_base_id = ? ORDER BY id DESC LIMIT {$limite}",
                [(int)$busca, (int)$busca]);
        }
        if (!$rows) {
            $like = '%' . $busca . '%';
            $rows = pdvDbAll($conn, "SELECT DISTINCT v.* FROM `{$p}pdv_vendas` v
                LEFT JOIN `{$p}pdv_venda_itens` i ON i.venda_id = v.id
                WHERE v.uuid = ? OR v.cliente_nome LIKE ? OR i.serial = ?
                ORDER BY v.id DESC LIMIT {$limite}", [$busca, $like, $busca]);
        }
        $vendas = array_map(fn($row) => pdvVendaNormalizar($conn, $p, $row), $rows);
        foreach ($vendas as &$vendaConsulta) {
            $dev = pdvDbOne($conn, "SELECT COUNT(*) AS qtd, COALESCE(SUM(valor_centavos),0) AS total
                FROM `{$p}pdv_devolucoes` WHERE venda_id = ?", [$vendaConsulta['id']]) ?: [];
            $vendaConsulta['devolucoes'] = ['quantidade' => (int)($dev['qtd'] ?? 0),
                'total_centavos' => (int)($dev['total'] ?? 0)];
            $tel = '';
            if (!empty($vendaConsulta['cliente_id'])) {
                try {
                    $cliRow = pdvDbOne($conn, "SELECT celular, telefone FROM clientes WHERE idClientes = ? LIMIT 1",
                        [(int)$vendaConsulta['cliente_id']]);
                    $tel = preg_replace('/\D/', '', (string)($cliRow['celular'] ?? $cliRow['telefone'] ?? '')) ?? '';
                } catch (Throwable $e) { $tel = ''; }
            }
            $vendaConsulta['cliente_telefone'] = $tel !== '' ? $tel : null;
        }
        unset($vendaConsulta);
        return [200, ['vendas' => $vendas, 'busca' => $busca]];
    }
    case 'pdv/venda/devolver': {
        // Devolução/troca/estorno parcial: itens voltam ao estoque,
        // estorno em dinheiro entra na conferência do turno (sangria
        // tipo estorno) ou vira vale-troca. Trava qtd > vendida.
        if (!$usuarioAdmin && function_exists('pmAcaoPermitida')
            && !pmAcaoPermitida($conn, $usuarioId, 'pmPdvDevolucao')) {
            return pmAcaoNegada('pmPdvDevolucao', 'devolver/estornar venda do PDV');
        }
        $uuidDev = trim((string)($body['uuid'] ?? '')) ?: pdvNovoUuid();
        $existenteDev = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_devolucoes` WHERE uuid = ?", [$uuidDev]);
        if ($existenteDev) {
            return [200, ['devolucao_id' => (int)$existenteDev['id'], 'uuid' => $uuidDev,
                'valor_centavos' => (int)$existenteDev['valor_centavos'],
                'vale_codigo' => $existenteDev['vale_codigo'], 'ja_existia' => true]];
        }
        $vendaRow = !empty($body['venda_pdv_id'])
            ? pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vendas` WHERE id = ?", [(int)$body['venda_pdv_id']])
            : pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vendas` WHERE uuid = ?", [trim((string)($body['venda_uuid'] ?? ''))]);
        if (!$vendaRow) return $err('Venda do PDV não encontrada.', 404);
        if ((string)$vendaRow['status'] !== 'finalizada') {
            return [409, ['code' => 'VENDA_NAO_FINALIZADA',
                'message' => 'Só devolve item de venda finalizada (esta está ' . $vendaRow['status'] . ').']];
        }
        $motivoDev = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500);
        if ($motivoDev === '') return $err('Informe o motivo da devolução.');
        $formaEstorno = strtolower(trim((string)($body['forma_estorno'] ?? 'dinheiro')));
        if (!in_array($formaEstorno, ['dinheiro', 'vale_troca', 'pix', 'cartao_credito', 'cartao_debito', 'tef_credito', 'tef_debito'], true)) {
            return $err('Forma de estorno inválida.');
        }
        $itensDevIn = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        if (!$itensDevIn) return $err('Informe os itens devolvidos.');
        $itensVenda = [];
        foreach (pdvDbAll($conn, "SELECT * FROM `{$p}pdv_venda_itens` WHERE venda_id = ?",
                 [(int)$vendaRow['id']]) as $it) $itensVenda[(int)$it['id']] = $it;
        $linhas = []; $totalDev = 0;
        foreach ($itensDevIn as $linhaIn) {
            if (!is_array($linhaIn)) continue;
            $itemId = (int)($linhaIn['item_id'] ?? $linhaIn['venda_item_id'] ?? 0);
            $it = $itensVenda[$itemId] ?? null;
            if (!$it) return $err('Item #' . $itemId . ' não pertence a esta venda.');
            $qtd = (float)($linhaIn['quantidade'] ?? 0);
            $restante = (float)$it['quantidade'] - (float)($it['quantidade_devolvida'] ?? 0);
            if ($qtd <= 0 || $qtd > $restante + 0.001) {
                return $err('Item "' . $it['descricao'] . '": devolução de ' . $qtd
                    . ' maior que o restante devolvível (' . $restante . ').');
            }
            $unitarioLiquido = (float)$it['quantidade'] > 0
                ? (int)$it['subtotal_centavos'] / (float)$it['quantidade'] : 0;
            $valor = (int)round($unitarioLiquido * $qtd);
            $linhas[] = ['item' => $it, 'quantidade' => $qtd, 'valor_centavos' => $valor];
            $totalDev += $valor;
        }
        if (!$linhas || $totalDev <= 0) return $err('Nada a devolver nesta venda.');
        $turnoDev = (int)($body['turno_id'] ?? 0) ?: null;
        $avisosDev = []; $estoqueOk = true;
        foreach ($linhas as $linha) {
            $it = $linha['item'];
            if (!empty($it['produto_id'])) {
                $entrada = (int)round($linha['quantidade']);
                if ($entrada > 0) {
                    $r = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                        'produtos/' . (int)$it['produto_id'] . '/estoque', ['quantidade' => $entrada]);
                    if (!$r['ok']) {
                        $estoqueOk = false;
                        $avisosDev[] = 'Estoque do item "' . $it['descricao'] . '" não voltou (HTTP '
                            . $r['status'] . '): ajuste o estoque na base.';
                    }
                }
            }
            pdvDbExec($conn, "UPDATE `{$p}pdv_venda_itens`
                SET quantidade_devolvida = quantidade_devolvida + ? WHERE id = ?",
                [$linha['quantidade'], (int)$it['id']]);
        }
        $valeCodigo = null;
        if ($formaEstorno === 'vale_troca') {
            $valeCodigo = 'VALE-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        }
        $devId = pdvDbExec($conn, "INSERT INTO `{$p}pdv_devolucoes`
            (uuid, venda_id, turno_id, operador_id, cliente_id, valor_centavos,
             forma_estorno, vale_codigo, motivo, estoque_devolvido)
            VALUES (?,?,?,?,?,?,?,?,?,?)",
            [$uuidDev, (int)$vendaRow['id'], $turnoDev, $usuarioId ?: null,
             $vendaRow['cliente_id'] !== null ? (int)$vendaRow['cliente_id'] : null,
             $totalDev, $formaEstorno, $valeCodigo, $motivoDev, $estoqueOk ? 1 : 0]);
        foreach ($linhas as $linha) {
            $it = $linha['item'];
            pdvDbExec($conn, "INSERT INTO `{$p}pdv_devolucao_itens`
                (devolucao_id, venda_item_id, produto_id, descricao, quantidade, valor_centavos, serial)
                VALUES (?,?,?,?,?,?,?)",
                [$devId, (int)$it['id'],
                 $it['produto_id'] !== null ? (int)$it['produto_id'] : null,
                 (string)$it['descricao'], $linha['quantidade'], $linha['valor_centavos'],
                 $it['serial'] ?? null]);
        }
        if ($valeCodigo !== null) {
            pdvDbExec($conn, "INSERT INTO `{$p}pdv_vales`
                (codigo, cliente_id, valor_centavos, saldo_centavos, origem_tipo, origem_id, validade_ate)
                VALUES (?,?,?,?,?,?,?)",
                [$valeCodigo,
                 $vendaRow['cliente_id'] !== null ? (int)$vendaRow['cliente_id'] : null,
                 $totalDev, $totalDev, 'devolucao', $devId,
                 date('Y-m-d', strtotime('+' . (int)($config['vale_validade_dias'] ?? 90) . ' days'))]);
        } elseif ($formaEstorno === 'dinheiro' && $turnoDev) {
            // Estorno em dinheiro sai da gaveta: entra na conferência.
            pdvDbExec($conn, "INSERT INTO `{$p}pdv_movimentacoes`
                (uuid, turno_id, tipo, valor_centavos, motivo, usuario_id)
                VALUES (?,?,?,?,?,?)",
                [pdvNovoUuid(), $turnoDev, 'estorno', $totalDev,
                 'Devolução venda PDV #' . (int)$vendaRow['id'] . ': ' . $motivoDev,
                 $usuarioId ?: null]);
        } elseif ($formaEstorno === 'dinheiro') {
            $avisosDev[] = 'Estorno em dinheiro sem turno aberto informado: não entrou na conferência de caixa.';
        }
        if (in_array($formaEstorno, ['pix', 'cartao_credito', 'cartao_debito', 'tef_credito', 'tef_debito'], true)) {
            $avisosDev[] = 'Estorno em ' . $formaEstorno . ' registrado no PDV: conclua o estorno '
                . 'na maquininha/banco (sem integração automática com o adquirente).';
        }
        pdvAuditar($conn, $p, 'venda_devolver', $usuarioId ?: null, $turnoDev,
            (int)$vendaRow['id'], $motivoDev,
            ['devolucao_id' => $devId, 'valor_centavos' => $totalDev,
             'forma_estorno' => $formaEstorno, 'vale_codigo' => $valeCodigo]);
        return [201, ['devolucao_id' => $devId, 'uuid' => $uuidDev,
            'venda_pdv_id' => (int)$vendaRow['id'], 'valor_centavos' => $totalDev,
            'forma_estorno' => $formaEstorno, 'vale_codigo' => $valeCodigo,
            'estoque_devolvido' => $estoqueOk, 'avisos' => $avisosDev]];
    }
    case 'pdv/vale/consultar': {
        $codigo = trim((string)($query['codigo'] ?? ''));
        if ($codigo === '') return $err('Informe o código do vale-troca.');
        $vale = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_vales` WHERE codigo = ?", [$codigo]);
        if (!$vale) return [404, ['code' => 'VALE_NAO_ENCONTRADO', 'message' => 'Vale-troca não encontrado.']];
        return [200, ['codigo' => $vale['codigo'], 'status' => $vale['status'],
            'valor_centavos' => (int)$vale['valor_centavos'],
            'saldo_centavos' => (int)$vale['saldo_centavos'],
            'cliente_id' => $vale['cliente_id'] !== null ? (int)$vale['cliente_id'] : null,
            'validade_ate' => $vale['validade_ate'],
            'vencido' => !empty($vale['validade_ate']) && (string)$vale['validade_ate'] < date('Y-m-d')]];
    }
    case 'pdv/pix/qr': {
        // Pix QR (copia-e-cola) com valor: confirmação manual do
        // operador — sem credencial de PSP não há consulta automática
        // ao banco (limite declarado; webhook é de provedor futuro).
        $valor = (int)($body['valor_centavos'] ?? 0);
        if ($valor <= 0) return $err('valor_centavos do Pix deve ser maior que zero.');
        $chave = trim((string)($config['pix_chave'] ?? ''));
        if ($chave === '') {
            return [422, ['code' => 'PIX_SEM_CHAVE',
                'message' => 'Configure a chave Pix nas configurações do PDV para gerar o QR.']];
        }
        $txid = 'PDV' . strtoupper(substr(bin2hex(random_bytes(8)), 0, 16));
        $brCode = pdvPixBrCode($chave, (string)($config['pix_nome'] ?? ''),
            (string)($config['pix_cidade'] ?? ''), $valor, $txid);
        if ($brCode === null) return $err('Não foi possível gerar o Pix QR (confira a chave).');
        $expira = date('Y-m-d H:i:s', strtotime('+' . (int)($config['pix_expira_minutos'] ?? 30) . ' minutes'));
        pdvDbExec($conn, "INSERT INTO `{$p}pdv_pix_cobrancas`
            (txid, valor_centavos, operador_id, turno_id, expira_em) VALUES (?,?,?,?,?)",
            [$txid, $valor, $usuarioId ?: null,
             !empty($body['turno_id']) ? (int)$body['turno_id'] : null, $expira]);
        return [201, ['txid' => $txid, 'valor_centavos' => $valor, 'estado' => 'pendente',
            'copia_e_cola' => $brCode, 'expira_em' => $expira,
            'confirmacao' => 'manual',
            'aviso' => 'Confirme o recebimento no banco e toque em Confirmar Pix: sem integração com o banco, a confirmação é manual.']];
    }
    case 'pdv/pix/confirmar': {
        $txid = trim((string)($body['txid'] ?? ''));
        if ($txid === '') return $err('txid obrigatório.');
        $cobranca = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_pix_cobrancas` WHERE txid = ?", [$txid]);
        if (!$cobranca) return $err('Cobrança Pix não encontrada.', 404);
        if ((string)$cobranca['estado'] === 'confirmado') {
            return [200, ['txid' => $txid, 'estado' => 'confirmado', 'ja_confirmado' => true,
                'valor_centavos' => (int)$cobranca['valor_centavos']]];
        }
        if ((string)$cobranca['estado'] === 'cancelado') {
            return [409, ['code' => 'PIX_CANCELADO', 'message' => 'Cobrança Pix cancelada: gere um QR novo.']];
        }
        pdvDbExec($conn, "UPDATE `{$p}pdv_pix_cobrancas`
            SET estado = 'confirmado', confirmado_por = ?, confirmado_em = NOW() WHERE txid = ?",
            [$usuarioId ?: null, $txid]);
        pdvAuditar($conn, $p, 'pix_confirmar_manual', $usuarioId ?: null,
            $cobranca['turno_id'] !== null ? (int)$cobranca['turno_id'] : null, null, null,
            ['txid' => $txid, 'valor_centavos' => (int)$cobranca['valor_centavos']]);
        return [200, ['txid' => $txid, 'estado' => 'confirmado',
            'valor_centavos' => (int)$cobranca['valor_centavos'], 'confirmacao' => 'manual']];
    }
    case 'pdv/pix/status': {
        $txid = trim((string)($query['txid'] ?? ''));
        if ($txid === '') return $err('txid obrigatório.');
        $cobranca = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_pix_cobrancas` WHERE txid = ?", [$txid]);
        if (!$cobranca) return $err('Cobrança Pix não encontrada.', 404);
        $estado = (string)$cobranca['estado'];
        if ($estado === 'pendente' && !empty($cobranca['expira_em'])
            && (string)$cobranca['expira_em'] < date('Y-m-d H:i:s')) $estado = 'expirado';
        return [200, ['txid' => $txid, 'estado' => $estado,
            'valor_centavos' => (int)$cobranca['valor_centavos'],
            'confirmado_em' => $cobranca['confirmado_em'], 'expira_em' => $cobranca['expira_em'],
            'confirmacao' => 'manual']];
    }
    case 'pdv/pix/cancelar': {
        $txid = trim((string)($body['txid'] ?? ''));
        if ($txid === '') return $err('txid obrigatório.');
        pdvDbExec($conn, "UPDATE `{$p}pdv_pix_cobrancas` SET estado = 'cancelado'
            WHERE txid = ? AND estado = 'pendente'", [$txid]);
        return [200, ['txid' => $txid, 'estado' => 'cancelado']];
    }
    case 'pdv/leitura_x': {
        // Leitura X: retrato do turno aberto sem fechar o caixa.
        $turnoId = (int)($query['turno_id'] ?? $body['turno_id'] ?? 0);
        $turnoRow = $turnoId
            ? pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [$turnoId])
            : pdvDbOne($conn, "SELECT * FROM `{$p}pdv_turnos`
                WHERE operador_id = ? AND status = 'aberto' ORDER BY id DESC LIMIT 1", [$usuarioId]);
        if (!$turnoRow) return $err('Nenhum turno aberto para a leitura X.', 404);
        $turno = pdvTurnoNormalizar($turnoRow);
        $vendasX = pdvDbOne($conn, "SELECT COUNT(*) AS qtd,
                COALESCE(SUM(total_centavos),0) AS total,
                COALESCE(SUM(desconto_centavos),0) AS desconto
            FROM `{$p}pdv_vendas` WHERE turno_id = ? AND status = 'finalizada'",
            [(int)$turno['id']]) ?: [];
        $canceladasX = pdvDbOne($conn, "SELECT COUNT(*) AS qtd,
                COALESCE(SUM(total_centavos),0) AS total
            FROM `{$p}pdv_vendas` WHERE turno_id = ? AND status = 'cancelada'",
            [(int)$turno['id']]) ?: [];
        $devX = ['qtd' => 0, 'total' => 0];
        try {
            $devX = pdvDbOne($conn, "SELECT COUNT(*) AS qtd,
                    COALESCE(SUM(valor_centavos),0) AS total
                FROM `{$p}pdv_devolucoes` WHERE turno_id = ?", [(int)$turno['id']]) ?: $devX;
        } catch (Throwable $e) { /* tabela nova */ }
        return [200, ['tipo' => 'leitura_x', 'emitida_em' => date('Y-m-d H:i:s'),
            'turno' => $turno,
            'operador_nome' => pdvUsuarioNome($conn, (int)$turno['operador_id']),
            'esperado_por_forma' => pdvEsperadoPorForma($conn, $p, $turno),
            'vendas' => ['quantidade' => (int)($vendasX['qtd'] ?? 0),
                'total_centavos' => (int)($vendasX['total'] ?? 0),
                'desconto_centavos' => (int)($vendasX['desconto'] ?? 0)],
            'cancelamentos' => ['quantidade' => (int)($canceladasX['qtd'] ?? 0),
                'total_centavos' => (int)($canceladasX['total'] ?? 0)],
            'devolucoes' => ['quantidade' => (int)($devX['qtd'] ?? 0),
                'total_centavos' => (int)($devX['total'] ?? 0)],
            'aviso' => 'Leitura X não fecha o caixa nem gera Redução Z.']];
    }
    case 'pdv/balanca': {
        $codigo = trim((string)($query['codigo'] ?? ''));
        $parse = pdvBalancaParse($codigo, (string)($config['balanca_modo'] ?? 'preco'));
        if ($parse === null) {
            return [200, ['balanca' => false, 'codigo' => $codigo]];
        }
        // Produto pelo código da etiqueta (id ou código de barras).
        $produto = null;
        $codProd = (string)$parse['codigo_produto'];
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
            'produtos?pagina=1&por_pagina=5&busca=' . urlencode($codProd));
        $lista = $r['ok'] ? pdvListaApi($r) : [];
        if (!$lista && ctype_digit($codProd)) {
            $r2 = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'produtos/' . (int)$codProd);
            if ($r2['ok']) $lista = pdvListaApi($r2);
        }
        foreach ($lista as $prod) {
            if ((string)(int)($prod['id'] ?? 0) === $codProd
                || (string)($prod['codigo_barras'] ?? '') === $codProd
                || $produto === null) {
                $produto = [
                    'id' => (int)($prod['id'] ?? 0),
                    'descricao' => (string)($prod['descricao'] ?? ''),
                    'codigo' => (string)($prod['codigo_barras'] ?? $prod['id'] ?? ''),
                    'preco_venda_centavos' => pdvDecimalCentavos($prod['preco_venda'] ?? 0),
                    'estoque' => (int)($prod['estoque'] ?? 0),
                    'sem_estoque' => (int)($prod['estoque'] ?? 0) <= 0,
                    'unidade' => (string)($prod['unidade'] ?? ''),
                    'fracionado' => true, 'pesavel' => true,
                ];
                if ((string)(int)($prod['id'] ?? 0) === $codProd) break;
            }
        }
        return [200, ['balanca' => true, 'modo' => $config['balanca_modo'] ?? 'preco',
            'produto' => $produto,
            'preco_centavos' => $parse['valor_centavos'] ?? null,
            'peso_kg' => $parse['quantidade_kg'] ?? null] + $parse];
    }
    case 'pdv/exportar': {
        if (!$usuarioAdmin && function_exists('pmAcaoPermitida')
            && !pmAcaoPermitida($conn, $usuarioId, 'pmPdvRelatorios')) {
            return pmAcaoNegada('pmPdvRelatorios', 'exportar relatórios do PDV');
        }
        $inicio = trim((string)($query['inicio'] ?? ''));
        $fim = trim((string)($query['fim'] ?? ''));
        $inicioDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? $inicio . ' 00:00:00'
            : date('Y-m-d 00:00:00', strtotime('-29 days'));
        $fimDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim . ' 23:59:59'
            : date('Y-m-d 23:59:59');
        $linhas = [];
        foreach (pdvDbAll($conn, "SELECT v.*, u.nome AS operador_nome, vend.nome AS vendedor_nome
                FROM `{$p}pdv_vendas` v
                LEFT JOIN usuarios u ON u.idUsuarios = v.operador_id
                LEFT JOIN usuarios vend ON vend.idUsuarios = v.vendedor_id
                WHERE v.created_at BETWEEN ? AND ? ORDER BY v.id LIMIT 5000",
                [$inicioDt, $fimDt]) as $v) {
            $linhas[] = [$v['id'], $v['venda_base_id'] ?? '', $v['created_at'], $v['status'],
                $v['cliente_nome'] ?? '', $v['operador_nome'] ?? '', $v['vendedor_nome'] ?? '',
                number_format((int)$v['subtotal_centavos'] / 100, 2, ',', '.'),
                number_format((int)$v['desconto_centavos'] / 100, 2, ',', '.'),
                number_format((int)$v['total_centavos'] / 100, 2, ',', '.'),
                number_format((int)($v['comissao_centavos'] ?? 0) / 100, 2, ',', '.')];
        }
        $arquivo = pmExportarArquivo('pdv-vendas-' . substr($inicioDt, 0, 10) . '-a-' . substr($fimDt, 0, 10),
            ['Venda PDV', 'Venda base', 'Data', 'Status', 'Cliente', 'Operador', 'Vendedor',
             'Subtotal', 'Desconto', 'Total', 'Comissão'],
            $linhas, (string)($query['formato'] ?? 'csv'));
        return [200, $arquivo + ['linhas' => count($linhas)]];
    }
    case 'pdv/cache': {
        pdvClientePadraoResolverNome($db, $cfg, $ctxFull, $conn, $p, $config);
        // Cache offline do caixa (v1.1.0): produtos, clientes, config,
        // formas, caixas/terminal e operador p/ o navegador guardar
        // (IndexedDB) e vender sem conexão. Versão + timestamp + hash
        // p/ a tela saber a idade do cache; teto com flag de truncado.
        $terminal = pdvTerminalPorToken($conn, $p, (string)($query['terminal_token'] ?? $body['terminal_token'] ?? ''));
        $tetoProdutos = max(100, min(5000, (int)($query['limite_produtos'] ?? 2000)));
        $tetoClientes = max(100, min(5000, (int)($query['limite_clientes'] ?? 2000)));
        $produtos = []; $clientes = []; $avisosCache = [];
        $listaProd = pdvListaApiPaginada($db, $cfg, $ctxFull, 'produtos', $tetoProdutos);
        if ($listaProd['erro']) {
            return [$listaProd['erro']['status'] >= 400 ? $listaProd['erro']['status'] : 502,
                ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao baixar produtos p/ o cache offline (HTTP ' . $listaProd['erro']['status'] . ').',
                 'base_error' => $listaProd['erro']['data']]];
        }
        foreach ($listaProd['itens'] as $prod) {
            $ean = isset($prod['codigo_barras']) && $prod['codigo_barras'] !== null && $prod['codigo_barras'] !== ''
                ? (string)$prod['codigo_barras'] : null;
            $produtos[] = [
                'id' => (int)($prod['id'] ?? 0),
                'descricao' => (string)($prod['descricao'] ?? ''),
                'codigo' => $ean ?? (string)(int)($prod['id'] ?? 0),
                'ean' => $ean,
                'preco_venda_centavos' => pdvDecimalCentavos($prod['preco_venda'] ?? 0),
                'estoque' => isset($prod['estoque']) ? (int)$prod['estoque'] : null,
            ];
        }
        $listaCli = pdvListaApiPaginada($db, $cfg, $ctxFull, 'clientes', $tetoClientes);
        if ($listaCli['erro']) {
            $avisosCache[] = 'Clientes não baixados p/ o cache (HTTP ' . $listaCli['erro']['status'] . '); busca de cliente offline pode ficar vazia.';
        } else {
            foreach ($listaCli['itens'] as $cli) {
                $clientes[] = [
                    'id' => (int)($cli['id'] ?? 0),
                    'nome' => (string)($cli['nome'] ?? ''),
                    'documento' => isset($cli['documento']) && $cli['documento'] !== null ? (string)$cli['documento'] : null,
                    'telefone' => isset($cli['telefone']) && $cli['telefone'] !== null ? (string)$cli['telefone']
                        : (isset($cli['celular']) && $cli['celular'] !== null ? (string)$cli['celular'] : null),
                ];
            }
            // Termômetro/limite conhecidos no cache (podem estar
            // desatualizados offline; fiado offline é bloqueado).
            if ($clientes && crediarioInstalado($db, $instId)) {
                ensureCrediarioSchema($conn, $p);
                $clientes = crediarioEnriquecerClientes($conn, $p, crediarioConfig($db, $inst), $clientes);
            }
        }
        if ($listaProd['truncado']) $avisosCache[] = 'Cache de produtos truncado em ' . $tetoProdutos . ' itens (base maior que o teto); produto fora do cache não vende offline.';
        if ($listaCli['truncado']) $avisosCache[] = 'Cache de clientes truncado em ' . $tetoClientes . ' itens.';
        $caixas = array_map('pdvCaixaNormalizar',
            pdvDbAll($conn, "SELECT * FROM `{$p}pdv_caixas` WHERE ativo = 1 ORDER BY numero, nome"));
        $geradoEm = date('c');
        return [200, [
            'versao_cache' => 1,
            'gerado_em' => $geradoEm,
            'hash' => substr(hash('sha256', json_encode([$produtos, $clientes, $config])), 0, 16),
            'config' => $config,
            'formas_pagamento' => pdvFormasResposta($config),
            'turno_aberto' => $turnoAbertoDoOperador($usuarioId),
            'caixas' => $caixas,
            'terminal' => $terminal,
            'terminal_valido' => $terminal !== null && $terminal['ativo'] && $terminal['caixa_ativo'],
            'operador' => ['id' => $usuarioId, 'admin' => $usuarioAdmin],
            'produtos' => $produtos,
            'clientes' => $clientes,
            'totais' => ['produtos' => count($produtos), 'clientes' => count($clientes)],
            'truncado' => ['produtos' => $listaProd['truncado'], 'clientes' => $listaCli['truncado']],
            'avisos' => $avisosCache,
            'regras_offline' => [
                'fiado' => 'bloqueado',
                'fiado_motivo' => 'Fiado/Crediário do Cliente não vende offline: limite e termômetro do cache podem estar desatualizados.',
            ],
        ]];
    }
    case 'pdv/sync': {
        // Fila offline em lote (v1.1.0): aplica na ordem enviada
        // (abertura -> vendas/movimentações -> cancelamentos ->
        // fechamento), resultado POR operação; conflito/erro de uma
        // não trava as demais. Idempotente por UUID da operação.
        $operacoes = is_array($body['operacoes'] ?? null) ? $body['operacoes'] : null;
        if ($operacoes === null) return $err('operacoes (lista da fila offline) obrigatório.');
        if (count($operacoes) > 100) return $err('Lote de sincronização com mais de 100 operações: envie em partes, na ordem da fila.');
        $resultados = []; $contagem = ['aplicado' => 0, 'conflito' => 0, 'erro' => 0, 'descartado' => 0];
        foreach ($operacoes as $opIn) {
            if (!is_array($opIn)) continue;
            $op = [
                'uuid' => trim((string)($opIn['uuid'] ?? '')),
                'tipo' => (string)($opIn['tipo'] ?? ''),
                'payload' => is_array($opIn['payload'] ?? null) ? $opIn['payload'] : [],
                'criado_em_local' => $opIn['criado_em_local'] ?? ($opIn['payload']['criado_em_local'] ?? null),
                'dispositivo' => $opIn['dispositivo'] ?? ($body['dispositivo'] ?? null),
                'terminal_id' => $opIn['terminal_id'] ?? ($body['terminal_id'] ?? null),
                'caixa_id' => $opIn['caixa_id'] ?? ($body['caixa_id'] ?? null),
                'operador_id' => (int)($opIn['payload']['usuario_id'] ?? 0) ?: $usuarioId,
            ];
            [$estadoOp, $resultadoOp, $motivoOp, $codeOp] = pdvSyncAplicarOp(
                $db, $cfg, $ctx, $ctxFull, $conn, $p, $config, $usuarioId, $usuarioAdmin, $op);
            $gravada = pdvSyncGravarOp($conn, $p, $op, $estadoOp, $motivoOp, $resultadoOp);
            $contagem[$estadoOp] = ($contagem[$estadoOp] ?? 0) + 1;
            $resultados[] = [
                'uuid' => $op['uuid'], 'tipo' => $op['tipo'], 'estado' => $estadoOp,
                'code' => $codeOp, 'motivo' => $motivoOp,
                'resultado' => $resultadoOp, 'sync_id' => $gravada['id'],
            ];
            pdvAuditar($conn, $p, 'sync_' . $op['tipo'] . '_' . $estadoOp, $usuarioId, null, null,
                $motivoOp, ['uuid' => $op['uuid'], 'terminal_id' => $op['terminal_id'],
                            'criado_em_local' => $op['criado_em_local']]);
        }
        return [200, ['resultados' => $resultados, 'resumo' => $contagem,
                      'sincronizado_em' => date('c')]];
    }
    case 'pdv/sync/conflitos': {
        if ((isset($query['usuario_admin']) || isset($body['usuario_admin'])) && !$usuarioAdmin) {
            return $err('Conflitos de sincronização exigem administrador.', 403);
        }
        $estadoFiltro = (string)($query['estado'] ?? 'conflito');
        if (!in_array($estadoFiltro, ['conflito', 'erro', 'aplicado', 'descartado', 'todos'], true)) $estadoFiltro = 'conflito';
        $limite = max(1, min(200, (int)($query['limite'] ?? 100)));
        $where = "tipo LIKE 'sync:%'" . ($estadoFiltro !== 'todos' ? ' AND estado = ?' : '');
        $params = $estadoFiltro !== 'todos' ? [$estadoFiltro] : [];
        $rows = pdvDbAll($conn, "SELECT * FROM `{$p}pdv_sync_queue` WHERE {$where}
            ORDER BY id DESC LIMIT {$limite}", $params);
        $resumoSync = [];
        foreach (pdvDbAll($conn, "SELECT estado, COUNT(*) AS n FROM `{$p}pdv_sync_queue`
                WHERE tipo LIKE 'sync:%' GROUP BY estado") as $r) {
            $resumoSync[(string)$r['estado']] = (int)$r['n'];
        }
        return [200, ['conflitos' => array_map('pdvSyncOpNormalizar', $rows),
                      'estado' => $estadoFiltro, 'resumo' => $resumoSync]];
    }
    case 'pdv/sync/resolver': {
        // Admin resolve conflito: aceitar (aplica mesmo assim, se a
        // base permitir), ajustar (mescla ajustes no payload e tenta
        // de novo com as pré-checagens) ou cancelar/descartar (não
        // aplica; fica registrado quem descartou e o motivo).
        if ((isset($body['usuario_admin']) || isset($query['usuario_admin'])) && !$usuarioAdmin) {
            return $err('Resolver conflito de sincronização exige administrador.', 403);
        }
        $acao = (string)($body['acao'] ?? '');
        if (!in_array($acao, ['aceitar', 'ajustar', 'cancelar', 'descartar'], true)) {
            return $err("acao deve ser 'aceitar', 'ajustar' ou 'cancelar'.");
        }
        $row = null;
        if (!empty($body['id'])) {
            $row = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_sync_queue` WHERE id = ? AND tipo LIKE 'sync:%'", [(int)$body['id']]);
        } elseif (!empty($body['uuid'])) {
            $row = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_sync_queue`
                WHERE uuid = ? AND tipo LIKE 'sync:%' ORDER BY id DESC LIMIT 1", [trim((string)$body['uuid'])]);
        } else {
            return $err('Informe id ou uuid da operação em conflito.');
        }
        if (!$row) return $err('Operação de sincronização não encontrada.', 404);
        $opGravada = pdvSyncOpNormalizar($row);
        if (in_array($opGravada['estado'], ['aplicado', 'descartado'], true)) {
            return [200, ['operacao' => $opGravada, 'ja_resolvido' => true,
                'aviso' => 'Operação já estava ' . $opGravada['estado'] . '; nada foi alterado.']];
        }
        $motivoResolucao = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255);
        $op = [
            'uuid' => $opGravada['uuid'], 'tipo' => $opGravada['tipo'],
            'payload' => (array)$opGravada['payload'],
            'criado_em_local' => $opGravada['criado_em_local'],
            'dispositivo' => $opGravada['dispositivo'],
            'terminal_id' => $opGravada['terminal_id'], 'caixa_id' => $opGravada['caixa_id'],
            'operador_id' => $opGravada['operador_id'],
        ];
        if ($acao === 'cancelar' || $acao === 'descartar') {
            $gravada = pdvSyncGravarOp($conn, $p, $op, 'descartado',
                $opGravada['motivo'], $opGravada['resultado'], $usuarioId ?: null,
                'Descartada pelo administrador' . ($motivoResolucao !== '' ? ': ' . $motivoResolucao : '.'));
            pdvAuditar($conn, $p, 'sync_resolver_descartar', $usuarioId, null, null,
                $motivoResolucao ?: null, ['uuid' => $op['uuid'], 'tipo' => $op['tipo']]);
            return [200, ['operacao' => $gravada,
                'aviso' => 'Operação descartada: não será aplicada. O registro fica no relatório de sincronização.']];
        }
        if ($acao === 'ajustar') {
            $ajustes = is_array($body['ajustes'] ?? null) ? $body['ajustes'] : [];
            if (!$ajustes) return $err('ajustes (objeto com os campos corrigidos) obrigatório para ajustar.');
            unset($ajustes['usuario_admin']);
            $op['payload'] = array_merge($op['payload'], $ajustes);
            $op['_ajustado'] = true;
        }
        [$estadoOp, $resultadoOp, $motivoOp, $codeOp] = pdvSyncAplicarOp(
            $db, $cfg, $ctx, $ctxFull, $conn, $p, $config, $usuarioId, $usuarioAdmin, $op,
            $acao === 'aceitar');
        $resolvido = $estadoOp === 'aplicado';
        $gravada = pdvSyncGravarOp($conn, $p, $op, $estadoOp, $motivoOp, $resultadoOp,
            $resolvido ? ($usuarioId ?: null) : null,
            $resolvido ? (($acao === 'aceitar' ? 'Aceita mesmo assim' : 'Ajustada e aplicada')
                . ' pelo administrador' . ($motivoResolucao !== '' ? ': ' . $motivoResolucao : '.')) : null);
        pdvAuditar($conn, $p, 'sync_resolver_' . $acao, $usuarioId, null, null,
            $motivoOp ?: ($motivoResolucao ?: null),
            ['uuid' => $op['uuid'], 'tipo' => $op['tipo'], 'estado' => $estadoOp]);
        return [200, ['operacao' => $gravada, 'estado' => $estadoOp, 'code' => $codeOp,
            'motivo' => $motivoOp, 'resultado' => $resultadoOp,
            'aviso' => $resolvido ? 'Conflito resolvido e operação aplicada.'
                : 'A operação continua em ' . $estadoOp . ': ' . (string)$motivoOp]];
    }
    case 'pdv/sync/relatorio': {
        if ((isset($query['usuario_admin']) || isset($body['usuario_admin'])) && !$usuarioAdmin) {
            return $err('Relatório de sincronização exige administrador.', 403);
        }
        $inicio = trim((string)($query['inicio'] ?? $body['inicio'] ?? ''));
        $fim = trim((string)($query['fim'] ?? $body['fim'] ?? ''));
        $inicioDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? $inicio . ' 00:00:00'
            : (strtotime($inicio) ? date('Y-m-d H:i:s', strtotime($inicio)) : date('Y-m-d 00:00:00', strtotime('-29 days')));
        $fimDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim . ' 23:59:59'
            : (strtotime($fim) ? date('Y-m-d H:i:s', strtotime($fim)) : date('Y-m-d 23:59:59'));
        $terminalFiltro = (int)($query['terminal_id'] ?? $body['terminal_id'] ?? 0);
        $where = "tipo LIKE 'sync:%' AND criado_em BETWEEN ? AND ?";
        $params = [$inicioDt, $fimDt];
        if ($terminalFiltro > 0) { $where .= ' AND terminal_id = ?'; $params[] = $terminalFiltro; }
        $porEstado = ['aplicado' => 0, 'conflito' => 0, 'erro' => 0, 'descartado' => 0, 'pendente' => 0];
        foreach (pdvDbAll($conn, "SELECT estado, COUNT(*) AS n FROM `{$p}pdv_sync_queue`
                WHERE {$where} GROUP BY estado", $params) as $r) {
            $porEstado[(string)$r['estado']] = (int)$r['n'];
        }
        $porTipo = [];
        foreach (pdvDbAll($conn, "SELECT tipo, estado, COUNT(*) AS n FROM `{$p}pdv_sync_queue`
                WHERE {$where} GROUP BY tipo, estado ORDER BY tipo", $params) as $r) {
            $t = str_starts_with((string)$r['tipo'], 'sync:') ? substr((string)$r['tipo'], 5) : (string)$r['tipo'];
            $porTipo[$t] ??= ['tipo' => $t, 'total' => 0];
            $porTipo[$t][(string)$r['estado']] = (int)$r['n'];
            $porTipo[$t]['total'] += (int)$r['n'];
        }
        $porTerminal = [];
        foreach (pdvDbAll($conn, "SELECT terminal_id, estado, COUNT(*) AS n FROM `{$p}pdv_sync_queue`
                WHERE {$where} GROUP BY terminal_id, estado", $params) as $r) {
            $tid = isset($r['terminal_id']) && $r['terminal_id'] !== null ? (int)$r['terminal_id'] : 0;
            $porTerminal[$tid] ??= ['terminal_id' => $tid ?: null, 'total' => 0];
            $porTerminal[$tid][(string)$r['estado']] = (int)$r['n'];
            $porTerminal[$tid]['total'] += (int)$r['n'];
        }
        $nomesTerminal = [];
        foreach (pdvDbAll($conn, "SELECT id, nome FROM `{$p}pdv_terminais`") as $r) $nomesTerminal[(int)$r['id']] = (string)$r['nome'];
        foreach ($porTerminal as $k => $d) {
            $porTerminal[$k]['terminal_nome'] = $d['terminal_id']
                ? ($nomesTerminal[$d['terminal_id']] ?? ('Terminal #' . $d['terminal_id']))
                : 'Sem terminal vinculado';
        }
        $conflitos = array_map('pdvSyncOpNormalizar', pdvDbAll($conn,
            "SELECT * FROM `{$p}pdv_sync_queue` WHERE {$where} AND estado IN ('conflito','erro')
             ORDER BY id DESC LIMIT 100", $params));
        return [200, [
            'inicio' => $inicioDt, 'fim' => $fimDt,
            'total' => array_sum($porEstado),
            'enviadas' => $porEstado['aplicado'] ?? 0,
            'pendentes' => ($porEstado['conflito'] ?? 0) + ($porEstado['erro'] ?? 0) + ($porEstado['pendente'] ?? 0),
            'por_estado' => $porEstado,
            'por_tipo' => array_values($porTipo),
            'por_terminal' => array_values($porTerminal),
            'conflitos' => $conflitos,
        ]];
    }
    case 'pdv/pagamentos': {
        // Consulta p/ conciliação/relatório (gateway futuro; manual
        // também aparece, provedor 'manual'). Filtros opcionais.
        $where = ['1=1']; $params = [];
        foreach (['provedor', 'estado', 'forma'] as $filtro) {
            $v = trim((string)($query[$filtro] ?? $body[$filtro] ?? ''));
            if ($v !== '') { $where[] = "pg.{$filtro} = ?"; $params[] = $v; }
        }
        if (!empty($query['conciliado']) || !empty($body['conciliado'])) {
            $where[] = 'pg.conciliado_em IS NOT NULL';
        } elseif (isset($query['conciliado']) || isset($body['conciliado'])) {
            $where[] = 'pg.conciliado_em IS NULL';
        }
        $limite = max(1, min(500, (int)($query['limite'] ?? 100)));
        $rows = pdvDbAll($conn, "SELECT pg.*, v.uuid AS venda_uuid, v.status AS venda_status
            FROM `{$p}pdv_pagamentos` pg JOIN `{$p}pdv_vendas` v ON v.id = pg.venda_id
            WHERE " . implode(' AND ', $where) . " ORDER BY pg.id DESC LIMIT {$limite}", $params);
        $pagamentos = array_map(fn($r) => [
            'id' => (int)$r['id'], 'venda_id' => (int)$r['venda_id'],
            'venda_uuid' => $r['venda_uuid'], 'venda_status' => $r['venda_status'],
            'forma' => (string)$r['forma'], 'valor_centavos' => (int)$r['valor_centavos'],
            'recebido_centavos' => (int)$r['recebido_centavos'],
            'troco_centavos' => (int)$r['troco_centavos'],
            'provedor' => (string)($r['provedor'] ?? 'manual'),
            'estado' => (string)($r['estado'] ?? 'aprovado'),
            'referencia_externa' => $r['referencia_externa'] ?? null,
            'conciliado_em' => $r['conciliado_em'] ?? null,
            'conciliacao' => isset($r['conciliacao']) && $r['conciliacao'] !== null
                ? json_decode((string)$r['conciliacao'], true) : null,
            'created_at' => $r['created_at'] ?? null, 'updated_at' => $r['updated_at'] ?? null,
        ], $rows);
        $resumo = array_map(fn($r) => ['provedor' => (string)$r['provedor'],
            'estado' => (string)$r['estado'], 'quantidade' => (int)$r['quantidade'],
            'total_centavos' => (int)$r['total'], 'conciliados' => (int)$r['conciliados']],
            pdvDbAll($conn, "SELECT provedor, estado, COUNT(*) AS quantidade,
                COALESCE(SUM(valor_centavos),0) AS total,
                SUM(CASE WHEN conciliado_em IS NOT NULL THEN 1 ELSE 0 END) AS conciliados
                FROM `{$p}pdv_pagamentos` GROUP BY provedor, estado ORDER BY provedor, estado"));
        return [200, ['pagamentos' => $pagamentos, 'resumo_provedor_estado' => $resumo,
            'estados' => pdvEstadosPagamento()]];
    }
    case 'pdv/pagamentos/estado': {
        // Transição de estado/conciliação (webhook/conferência do
        // gateway futuro chama pelo Painel; manual não muda estado).
        // Localiza por pagamento_id ou provedor+referencia_externa.
        $pagId = (int)($body['pagamento_id'] ?? $body['id'] ?? 0);
        $provedorBusca = trim((string)($body['provedor'] ?? ''));
        $refBusca = trim((string)($body['referencia_externa'] ?? ''));
        $row = $pagId > 0
            ? pdvDbOne($conn, "SELECT * FROM `{$p}pdv_pagamentos` WHERE id = ?", [$pagId])
            : (($provedorBusca !== '' && $refBusca !== '')
                ? pdvDbOne($conn, "SELECT * FROM `{$p}pdv_pagamentos`
                    WHERE provedor = ? AND referencia_externa = ?", [$provedorBusca, $refBusca])
                : null);
        if (!$row) return $err('Pagamento não encontrado (informe pagamento_id ou provedor + referencia_externa).', 404);
        $estadoAtual = (string)($row['estado'] ?? 'aprovado');
        $estadoNovo = trim((string)($body['estado'] ?? $estadoAtual));
        if (!in_array($estadoNovo, pdvEstadosPagamento(), true)) {
            return $err('estado inválido (use ' . implode(', ', pdvEstadosPagamento()) . ').');
        }
        $transicoes = ['pendente' => ['pendente', 'aprovado', 'recusado', 'expirado'],
            'aprovado' => ['aprovado'], 'recusado' => ['recusado'], 'expirado' => ['expirado']];
        if (!in_array($estadoNovo, $transicoes[$estadoAtual] ?? [], true)) {
            return [409, ['code' => 'TRANSICAO_INVALIDA',
                'message' => "Pagamento {$estadoAtual} não pode virar {$estadoNovo}."]];
        }
        if (($row['provedor'] ?? 'manual') === 'manual' && $estadoNovo !== 'aprovado') {
            return $err('Pagamento manual não muda de estado (registro do operador).');
        }
        $conciliar = !empty($body['conciliado']);
        if ($conciliar && $estadoNovo !== 'aprovado') {
            return $err('Só pagamento aprovado pode ser conciliado.');
        }
        $conciliacao = is_array($body['conciliacao'] ?? null) ? $body['conciliacao'] : null;
        pdvDbExec($conn, "UPDATE `{$p}pdv_pagamentos` SET estado = ?,
            conciliado_em = " . ($conciliar ? 'NOW()' : 'conciliado_em') . ",
            conciliacao = ? WHERE id = ?",
            [$estadoNovo,
             $conciliacao !== null ? json_encode($conciliacao, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                 : ($row['conciliacao'] ?? null),
             (int)$row['id']]);
        pdvAuditar($conn, $p, 'pagamento_estado', $usuarioId ?: null, null, (int)$row['venda_id'], null,
            ['pagamento_id' => (int)$row['id'], 'provedor' => $row['provedor'] ?? 'manual',
             'referencia_externa' => $row['referencia_externa'] ?? null,
             'de' => $estadoAtual, 'para' => $estadoNovo, 'conciliado' => $conciliar]);
        $atual = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_pagamentos` WHERE id = ?", [(int)$row['id']]);
        return [200, ['pagamento' => ['id' => (int)$atual['id'], 'venda_id' => (int)$atual['venda_id'],
            'forma' => (string)$atual['forma'], 'valor_centavos' => (int)$atual['valor_centavos'],
            'provedor' => (string)($atual['provedor'] ?? 'manual'),
            'estado' => (string)($atual['estado'] ?? 'aprovado'),
            'referencia_externa' => $atual['referencia_externa'] ?? null,
            'conciliado_em' => $atual['conciliado_em'] ?? null]]];
    }
    case 'pdv/admin/config': {
        if ($method === 'GET') {
            pdvClientePadraoResolverNome($db, $cfg, $ctxFull, $conn, $p, $config);
            return [200, ['config' => $config, 'formas_pagamento' => pdvFormasResposta($config)]];
        }
        if ((isset($body['usuario_admin']) || isset($query['usuario_admin'])) && !$usuarioAdmin) {
            return $err('Configuração do PDV exige administrador.', 403);
        }
        $entrada = is_array($body['config'] ?? null) ? $body['config'] : $body;
        unset($entrada['usuario_id'], $entrada['usuario_admin']);
        $ignoradas = [];
        foreach ($entrada as $chave => $valor) {
            switch ($chave) {
                case 'exigir_cliente':
                case 'sangria_exige_admin':
                case 'movimentacao_exige_autenticacao_admin':
                case 'offline_ativo':
                case 'impressao_silenciosa':
                case 'impressao_automatica':
                case 'instalador_iniciar_windows':
                case 'instalador_atalho_area_trabalho':
                case 'instalador_tela_cheia':
                    pdvSalvarConfigChave($conn, $p, $chave, (bool)$valor); break;
                case 'desconto_max_pct':
                    if (!is_numeric($valor) || (float)$valor < 0 || (float)$valor > 100) {
                        return $err('desconto_max_pct deve estar entre 0 e 100.');
                    }
                    pdvSalvarConfigChave($conn, $p, $chave, (float)$valor); break;
                case 'formas_ativas':
                    if (!is_array($valor)) return $err('formas_ativas deve ser uma lista de formas.');
                    // Declarar gateway e ativar na mesma requisição vale:
                    // o registro considera a declaração que veio junto.
                    $configAtivas = $config;
                    if (is_array($entrada['formas_gateway'] ?? null)) {
                        $configAtivas['formas_gateway'] = $entrada['formas_gateway'];
                    }
                    $ativas = array_values(array_intersect(array_map('strval', $valor),
                        array_keys(pdvFormasPagamento($configAtivas))));
                    if (!$ativas) return $err('Ao menos uma forma de pagamento precisa ficar ativa.');
                    pdvSalvarConfigChave($conn, $p, $chave, $ativas); break;
                case 'comprovante_largura_mm':
                    $largura = (int)$valor;
                    if ($largura !== 58 && $largura !== 80) return $err('comprovante_largura_mm deve ser 58 ou 80.');
                    pdvSalvarConfigChave($conn, $p, $chave, $largura); break;
                case 'comprovante_cabecalho':
                case 'comprovante_rodape':
                    pdvSalvarConfigChave($conn, $p, $chave, mb_substr((string)$valor, 0, 500)); break;
                // Layout do comprovante (PDV v1.6.6) — editor da
                // Retaguarda; mesmas chaves do configSchema/central.
                case 'comprovante_empresa_nome':
                case 'comprovante_empresa_documento':
                case 'comprovante_empresa_endereco':
                case 'comprovante_empresa_telefone':
                case 'comprovante_empresa_logo_url':
                case 'comprovante_titulo':
                case 'comprovante_chave_pix':
                    $limitesLayout = ['comprovante_empresa_nome' => 120,
                        'comprovante_empresa_documento' => 40,
                        'comprovante_empresa_endereco' => 200,
                        'comprovante_empresa_telefone' => 40,
                        'comprovante_empresa_logo_url' => 500,
                        'comprovante_titulo' => 60, 'comprovante_chave_pix' => 160];
                    $textoLayout = mb_substr(trim((string)$valor), 0, $limitesLayout[$chave]);
                    if ($chave === 'comprovante_empresa_logo_url' && $textoLayout !== ''
                        && !preg_match('#^(https?://|/[^/])#i', $textoLayout)) {
                        return $err('comprovante_empresa_logo_url deve ser URL http(s) ou caminho da própria base.');
                    }
                    pdvSalvarConfigChave($conn, $p, $chave, $textoLayout); break;
                case 'comprovante_fonte':
                    if (!in_array($valor, ['compacto', 'normal', 'grande'], true)) {
                        return $err('comprovante_fonte deve ser compacto, normal ou grande.');
                    }
                    pdvSalvarConfigChave($conn, $p, $chave, $valor); break;
                case 'comprovante_vias':
                    $vias = (int)$valor;
                    if ($vias !== 1 && $vias !== 2) return $err('comprovante_vias deve ser 1 ou 2.');
                    pdvSalvarConfigChave($conn, $p, $chave, $vias); break;
                case 'comprovante_mostrar_cliente':
                case 'comprovante_mostrar_operador':
                case 'comprovante_mostrar_caixa':
                case 'comprovante_mostrar_data':
                case 'comprovante_mostrar_numero':
                case 'comprovante_mostrar_codigo_item':
                case 'comprovante_mostrar_descontos':
                case 'comprovante_mostrar_pagamentos':
                case 'comprovante_mostrar_troco':
                case 'comprovante_mostrar_qr':
                case 'comprovante_mostrar_chave_pix':
                    pdvSalvarConfigChave($conn, $p, $chave, (bool)$valor); break;
                case 'fiado_prazo_dias':
                    $prazo = (int)$valor;
                    if ($prazo < 0 || $prazo > 365) return $err('fiado_prazo_dias deve estar entre 0 e 365.');
                    pdvSalvarConfigChave($conn, $p, $chave, $prazo); break;
                case 'permissoes':
                    if (!is_array($valor)) return $err('permissoes deve ser um objeto {desconto, cancelar, fechar}.');
                    $permissoes = $config['permissoes'];
                    foreach (['desconto', 'cancelar', 'fechar'] as $acao) {
                        if (isset($valor[$acao])) {
                            if (!in_array($valor[$acao], ['operador', 'admin'], true)) {
                                return $err("permissoes.{$acao} deve ser 'operador' ou 'admin'.");
                            }
                            $permissoes[$acao] = $valor[$acao];
                        }
                    }
                    pdvSalvarConfigChave($conn, $p, $chave, $permissoes); break;
                case 'consumidor_final_cliente_id':
                    // Cliente padrão explícito (v1.2.0): id > 0 liga,
                    // null/0 desliga (volta ao genérico automático).
                    $padraoId = $valor === null ? 0 : (int)$valor;
                    if ($padraoId < 0) return $err('consumidor_final_cliente_id deve ser o id do cliente na base (ou vazio).');
                    pdvSalvarConfigChave($conn, $p, $chave, $padraoId > 0 ? $padraoId : null);
                    pdvSalvarConfigChave($conn, $p, 'consumidor_final_explicito', $padraoId > 0);
                    if ($padraoId <= 0) pdvSalvarConfigChave($conn, $p, 'consumidor_final_cliente_nome', '');
                    break;
                case 'formas_gateway':
                    // Declaração de formas de gateway futuro (v1.3.0):
                    // só o registro; nenhum gateway é chamado aqui.
                    if (!is_array($valor)) return $err('formas_gateway deve ser uma lista de declarações {id,label,base,provedor}.');
                    $decls = [];
                    foreach ($valor as $decl) {
                        if (!is_array($decl)) return $err('formas_gateway: cada declaração deve ser {id,label,base,provedor}.');
                        $decls[] = ['id' => strtolower(trim((string)($decl['id'] ?? ''))),
                            'label' => mb_substr(trim((string)($decl['label'] ?? '')), 0, 60),
                            'base' => (string)($decl['base'] ?? 'Pix'),
                            'provedor' => strtolower(trim((string)($decl['provedor'] ?? ''))),
                            'requer_cliente' => !empty($decl['requer_cliente'])];
                    }
                    $validas = pdvFormasPagamento(['formas_gateway' => $decls]);
                    foreach ($decls as $decl) {
                        if (!isset($validas[$decl['id']]) || $validas[$decl['id']]['tipo'] !== 'gateway') {
                            return $err('formas_gateway: declaração inválida ou colidindo com forma manual: '
                                . ($decl['id'] ?: '(sem id)') . '.');
                        }
                    }
                    pdvSalvarConfigChave($conn, $p, $chave, $decls); break;
                case 'pix_chave':
                case 'pix_nome':
                case 'pix_cidade':
                    $limitesPix = ['pix_chave' => 160, 'pix_nome' => 60, 'pix_cidade' => 40];
                    $textoPix = mb_substr(trim((string)$valor), 0, $limitesPix[$chave]);
                    pdvSalvarConfigChave($conn, $p, $chave, $textoPix);
                    $salvas[$chave] = $textoPix;
                    break;
                case 'caixa_numero_padrao':
                    $numeroCfg = mb_substr(trim((string)$valor), 0, 20);
                    if ($numeroCfg === '') return $err('caixa_numero_padrao não pode ficar vazio.');
                    pdvSalvarConfigChave($conn, $p, $chave, $numeroCfg);
                    $salvas[$chave] = $numeroCfg;
                    break;
                case 'caixa_nome_padrao':
                    $nomeCfg = mb_substr(trim((string)$valor), 0, 80);
                    pdvSalvarConfigChave($conn, $p, $chave, $nomeCfg);
                    $salvas[$chave] = $nomeCfg;
                    break;
                case 'malote_obrigatorio':
                    pdvSalvarConfigChave($conn, $p, $chave, !empty($valor));
                    $salvas[$chave] = !empty($valor);
                    break;
                case 'pix_exige_confirmacao':
                case 'tef_ativo':
                case 'serial_obrigatorio':
                case 'venda_fracionada_ativa':
                case 'balanca_ativa':
                case 'gaveta_ativa':
                    $boolCfg = !empty($valor);
                    pdvSalvarConfigChave($conn, $p, $chave, $boolCfg);
                    $salvas[$chave] = $boolCfg;
                    break;
                case 'comissao_pct':
                    $pctCfg = max(0.0, min(100.0, (float)$valor));
                    pdvSalvarConfigChave($conn, $p, $chave, $pctCfg);
                    $salvas[$chave] = $pctCfg;
                    break;
                case 'garantia_meses_padrao':
                case 'pix_expira_minutos':
                case 'orcamento_validade_dias':
                case 'vale_validade_dias':
                    $intCfg = max(0, min(1440, (int)$valor));
                    pdvSalvarConfigChave($conn, $p, $chave, $intCfg);
                    $salvas[$chave] = $intCfg;
                    break;
                case 'balanca_modo':
                    $modoCfg = in_array((string)$valor, ['preco', 'peso'], true) ? (string)$valor : 'preco';
                    pdvSalvarConfigChave($conn, $p, $chave, $modoCfg);
                    $salvas[$chave] = $modoCfg;
                    break;
                case 'cache_atualizacao_minutos':
                    $min = (int)$valor;
                    if ($min < 1 || $min > 1440) return $err('cache_atualizacao_minutos deve estar entre 1 e 1440.');
                    pdvSalvarConfigChave($conn, $p, $chave, $min); break;
                case 'impressora_padrao':
                case 'etiquetas_impressora':
                    pdvSalvarConfigChave($conn, $p, $chave, mb_substr(trim((string)$valor), 0, 160)); break;
                case 'etiquetas_servidor_ativo':
                    pdvSalvarConfigChave($conn, $p, $chave, !empty($valor)); break;
                case 'etiquetas_situacao_padrao':
                    if (!in_array($valor, ['produto_preco','codigo_barras','os_equipamento','prateleira','envio_retirada','lote_balanco','troca_devolucao','pedido','equipamento','pdv_comprovante','pdv_reducao_z','documento_a4','termo'], true)) {
                        return $err('etiquetas_situacao_padrao fora das situações do Gerenciador de Impressões.');
                    }
                    pdvSalvarConfigChave($conn, $p, $chave, (string)$valor); break;
                case 'etiquetas_perfil_padrao':
                    if (!in_array($valor, ['argox_80','generica_58','generica_80','epson_t20x_80','etiqueta_rolo','a4'], true)) {
                        return $err('etiquetas_perfil_padrao deve ser argox_80, generica_58, generica_80, epson_t20x_80, etiqueta_rolo ou a4.');
                    }
                    pdvSalvarConfigChave($conn, $p, $chave, (string)$valor); break;
                case 'etiquetas_colunas':
                    $col = (int)$valor;
                    if ($col < 1 || $col > 3) return $err('etiquetas_colunas deve ser 1, 2 ou 3.');
                    pdvSalvarConfigChave($conn, $p, $chave, $col); break;
                case 'etiquetas_porta':
                    $portaEtq = (int)$valor;
                    if ($portaEtq < 1024 || $portaEtq > 65535) return $err('etiquetas_porta deve estar entre 1024 e 65535.');
                    pdvSalvarConfigChave($conn, $p, $chave, $portaEtq); break;
                case 'minimizar_atalho':
                    if (!in_array($valor, ['Alt+M', 'Alt+J', 'Ctrl+Alt+M', 'nenhuma'], true)) {
                        return $err('minimizar_atalho deve ser Alt+M, Alt+J, Ctrl+Alt+M ou nenhuma.');
                    }
                    break;
                case 'chamada_tecla':
                    if (!in_array($valor, ['F12', 'F10', 'F11', 'nenhuma'], true)) {
                        return $err('chamada_tecla deve ser F12, F10, F11 ou nenhuma.');
                    }
                    pdvSalvarConfigChave($conn, $p, $chave, $valor); break;
                case 'consumidor_final_cliente_nome':
                    pdvSalvarConfigChave($conn, $p, $chave, mb_substr(trim((string)$valor), 0, 160)); break;
                default:
                    $ignoradas[] = (string)$chave;
            }
        }
        $config = pdvLerConfig($conn, $p);
        pdvAuditar($conn, $p, 'config_salvar', $usuarioId ?: null, null, null, null,
            ['chaves' => array_keys($entrada), 'ignoradas' => $ignoradas]);
        return [200, ['config' => $config, 'formas_pagamento' => pdvFormasResposta($config),
            'ignoradas' => $ignoradas]];
    }
    }
    } catch (Throwable $e) {
        // Nunca 500 cru p/ o caixa: loga a excecao inteira no
        // servidor (classe/arquivo/linha) e devolve curto, com
        // diagnostico nomeado p/ conferir no log (v1.6.43).
        error_log('[Painel Master][pdv] rota=' . $route . ' excecao='
            . get_class($e) . ': ' . $e->getMessage()
            . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
        return [502, ['code' => 'INTERNAL', 'diagnostico' => 'excecao_' . strtolower((new ReflectionClass($e))->getShortName()) . '_l' . $e->getLine(),
            'message' => 'Não foi possível concluir agora. Tente de novo.']];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de PDV não encontrada.']];
}
