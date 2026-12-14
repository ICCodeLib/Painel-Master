<?php
/**
 * PAINEL Master — API de módulos (trânsito de dados via Painel)
 *
 * A tela de um módulo dentro do MapOS chama este endpoint com a chave da
 * instalação (header X-Module-Key ou Authorization: Bearer). O Painel
 * valida a chave, confere o estado do deployment e conversa com o MapOS
 * (APIv2/banco/arquivos). O módulo nunca fala direto com o MapOS e nunca
 * recebe a credencial da API do MapOS.
 *
 * Rotas (?route=):
 *   health                  pública, só estado do serviço
 *   ping                    autenticada; devolve instalação/módulo/estado
 *                           (+ config do módulo, quando declara schema)
 *   config                  GET: configurações do módulo autenticado
 *                           (schema do manifesto + valores efetivos)
 *   config/central          GET/POST só com a chave core da central
 *                           (slug painel-configuracoes, sem deployment):
 *                           lista módulos ativos e salva por seção
 *                           (POST exige usuario_admin=true); ver
 *                           docs/CONFIGURACOES-MODULOS.md
 *   mapos/clientes          leitura via APIv2 (pagina, por_pagina, busca)
 *   mapos/produtos          idem
 *   mapos/usuarios          idem
 *   mapos/grupos            idem
 *   mapos/os                idem
 *   mapos/vendas            idem
 *   pedidos/*, trocas/*     pedidos, aprovação, importação p/ venda/OS,
 *                           trocas cliente/fornecedor (via Painel)
 *   bancada/*               OS do técnico, laudo, anotações, anexo
 *   cadastros/*             cadastro rápido cliente/produto/usuário
 *   pdv/*                   frente de caixa: turno, venda (cria/fatura
 *                           na base via APIv2), sangria/suprimento,
 *                           conferência, cancelamento, resumo e config
 *                           (valores em centavos; ver moduleApiPdv)
 *   equipamentos/*          equipamentos da empresa e de clientes
 *                           (incl. aba na OS: os_detalhe/buscar/
 *                           associar_os/desassociar_os/
 *                           criar_e_associar_os, com transferência
 *                           de proprietário registrada):
 *                           cadastro (tabelas nativas equipamentos/
 *                           marcas/equipamentos_os pelo Painel — APIv2
 *                           não as expõe; ver docs/EQUIPAMENTOS-BACKEND.md),
 *                           OS/venda via APIv2, relatórios e config
 *                           (valores em centavos; ver moduleApiEquipamentos)
 *   transferir/*            Importar/Exportar (.edg): transferir OS ou
 *                           venda entre instalações da base — buscar,
 *                           exportar (pacote .edg em base64), previa
 *                           (de/para sem gravar), importar (número novo
 *                           + histórico, idempotente por UUID do
 *                           pacote, recusa se faltar módulo exigido),
 *                           historico, relatorios e config
 *                           (ver moduleApiTransferir)
 *   crediario/*             Pagar Depois (crediário/fiado): limite por
 *                           cliente, termômetro, uso/pagamento/ajuste/
 *                           estorno, histórico e relatórios; PDV valida
 *                           o fiado contra o limite (ver
 *                           moduleApiCrediario e docs/PAGAR-DEPOIS-BACKEND.md)
 *   cliente/*               Área do cliente (mine): pendências a
 *                           pagar (lançamentos/parcelas/crediário),
 *                           Pix com comprovante imagem/link e
 *                           conferência da equipe — baixa só após
 *                           aprovar (ver moduleApiClientePagamentos
 *                           e docs/CLIENTE-PAGAMENTOS-BACKEND.md)
 *   tv/*                    TV Corporativa: playlists/itens por
 *                           destino (todos|caixa|terminal) com agenda,
 *                           fundo, exibições/relatórios e upload de
 *                           mídia p/ uploads/pm-tv da base; o PDV
 *                           consome tv/terminal + tv/exibicao no
 *                           protetor. Campanhas/dispositivos/layouts
 *                           no admin (tv/campanha/*, tv/grupo/*,
 *                           tv/dispositivo/*, tv/layout/*, tv/clima;
 *                           grupo/campanha padrão automáticos) e
 *                           rotas PÚBLICAS só-TV
 *                           tv/vincular|exibir|heartbeat|
 *                           exibir/registrar SEM chave de módulo
 *                           (PIN/QR + token do dispositivo; ver
 *                           moduleApiTvPublica e
 *                           docs/TV-CORPORATIVA-BACKEND.md)
 *   relatorios/*            Relatórios Avançado: catalogo (registro
 *                           declarativo), gerar (5 relatórios) e
 *                           config; leitura agregada somente-leitura
 *                           pelo Painel (ver moduleApiRelatorios e
 *                           docs/RELATORIOS-BACKEND.md)
 *   compras/*               Compras: importar NF-e/XML (upload ou
 *                           colar texto; NF-e/NFC-e/CT-e/genérico),
 *                           texto de comprovante/OCR, manual, de/para
 *                           fornecedor/item, estoque, conta a pagar,
 *                           devolução ao fornecedor com crédito/conta
 *                           a receber e relatórios (ver
 *                           moduleApiCompras e docs/COMPRAS-BACKEND.md)
 *   inventario/*            Inventário e Auditoria: contagem física
 *                           (lista fotografada ou livre por EAN/ID),
 *                           verificação de divergências (faltando/
 *                           sobrando, custo/venda), ajuste de estoque
 *                           só após aprovação de admin e segunda
 *                           aprovação de outro admin acima do limite,
 *                           auditoria completa (ver
 *                           moduleApiInventario e
 *                           docs/INVENTARIO-BACKEND.md)
 *   etiquetas/* +           Gerenciador de Impressões (tela própria
 *   impressoes/*            em Extras -> Configurações, subitem só
 *                           p/ quem tem acesso às configurações):
 *                           modelos pré-definidos (OS com QR, produto,
 *                           lote do balanço, troca/devolução, pedido,
 *                           equipamento; EAN/código individual/ID),
 *                           impressora padrão por tipo/situação (incl.
 *                           PDV) com ícone configurável, perfis
 *                           Argox 80/genérica 58/Epson T20X 80, log
 *                           sincronizado do servidor Windows e
 *                           relatórios (ver moduleApiEtiquetas e
 *                           docs/IMPRESSOES-BACKEND.md)
 *   entregas/*              Entregas e Delivery: entregadores, fila
 *                           (venda/OS/PDV/avulsa), rota do dia com
 *                           links de navegação (Google/Waze/Apple),
 *                           código de confirmação + assinatura/foto,
 *                           recebimento e acerto com o caixa por
 *                           entregador/dia, taxa por bairro/distância,
 *                           WhatsApp (só link wa.me), Kanban e
 *                           relatórios (ver moduleApiEntregas e
 *                           docs/ENTREGAS-BACKEND.md)
 *   faturamento/*           Faturamento: faturar em lote várias
 *                           vendas/OS/pedidos (total ou parcial),
 *                           fatura parcial adiantamento + restante
 *                           parcelado (receita/despesa), saldo/
 *                           status, baixar restante, configurações
 *                           financeiras fora da central e relatórios
 *                           (ver moduleApiFaturamento e
 *                           docs/FATURAMENTO-BACKEND.md)
 *   telemetria/dashboard    agregados da telemetria anônima; só a
 *                           chave do módulo privado
 *                           mapos-uso-painel-privado (ver
 *                           telemetryDashboard e docs/TELEMETRIA.md)
 *   site/*                  Site: estado (config/tipos/temas/
 *                           empresa/campanhas da TV/orçamentos/
 *                           resumo), configurar (só admin),
 *                           orcamento_status e relatorios; site
 *                           público em site.php + api/site.php
 *                           (ver moduleApiSite e docs/SITE-BACKEND.md)
 *   integracoes/*           Integrações Externas (só configurações,
 *                           só admin): Google Gemini/Calendário,
 *                           Facebook página, WooCommerce + plugin
 *                           WP autoconfigurador; públicas com auth
 *                           própria integracoes/woo/parear e
 *                           integracoes/google/callback (ver
 *                           moduleApiIntegracoesExternas e
 *                           docs/INTEGRACOES-EXTERNAS-BACKEND.md)
 *   comunicacao/*           Comunicação PDV<->TV: chamada de CLIENTE
 *                           (TV de chamada, tela/voz educadas, sem
 *                           motivo interno), chamada de SUPERVISOR
 *                           discreta (+ emergência p/ supervisão e
 *                           caixas/Retaguarda) e notificações do
 *                           sistema da base (só contagens); mensagem do
 *                           administrador p/ TVs/caixas (mensagem,
 *                           chave TV + usuario_admin), pendentes do
 *                           caixa, ação confirmada/recusada/fechada,
 *                           destinos e histórico (chave TV); a TV
 *                           recebe em tv/exibir|heartbeat no campo
 *                           comunicacao (ver moduleApiComunicacao e
 *                           docs/TV-CORPORATIVA-BACKEND.md)
 *
 * Licença: MIT
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
// CORS sem '*': a API é server-side (controller da base -> Painel);
// navegador de outra origem não chama direto. Só reflete a própria
// origem do Painel, se houver.
$pmOrigin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
if ($pmOrigin !== ''
    && strtolower((string)parse_url($pmOrigin, PHP_URL_HOST))
        === strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')))) {
    header('Access-Control-Allow-Origin: ' . $pmOrigin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Module-Key, X-PM-Key-Id, X-PM-Timestamp, X-PM-Nonce, X-PM-Signature');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once dirname(__DIR__) . '/lib.php';

function moduleApiError(string $code, string $message, int $status, array $extra = []): void {
    moduleApiJson(false, array_merge([
        'code' => $code,
        'message' => $message,
        'treatment' => integrationErrorTreatment($code),
    ], $extra), $status);
}

function moduleApiJson(bool $ok, array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode([
        'ok' => $ok,
        'apiVersion' => PAINEL_MASTER_VERSION,
        'timestamp' => gmdate('c'),
        $ok ? 'data' : 'error' => $payload,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$route = trim((string)($_GET['route'] ?? 'health'), '/');
// Transporte de reserva do PDV (v1.6.42): hospedagem/WAF que bloqueia
// POST JSON ou o header X-Module-Key faz o caixa repetir urlencoded
// com _route/_module_key no corpo (server-side, HTTPS). Aceitar aqui
// p/ o login não ficar "indisponível" com a senha certa.
if (($route === '' || $route === 'health') && !empty($_POST['_route'])) {
    $route = trim((string)$_POST['_route'], '/');
}

if ($route === '' || $route === 'health') {
    moduleApiJson(true, ['service' => 'PAINEL Master API de módulos']);
}

$cfg = loadConfig();
if (!$cfg) {
    moduleApiJson(false, ['code' => 'NOT_INSTALLED', 'message' => 'Painel Master ainda não instalado.'], 503);
}
$db = connectDb($cfg);
if (!$db) {
    moduleApiJson(false, ['code' => 'DB_ERROR', 'message' => 'Falha ao conectar no banco do Painel.'], 500);
}
ensurePainelSchema($db);

// Corpo cru lido UMA vez (assinatura HMAC confere o hash dele).
$rawBodyGlobal = (string)file_get_contents('php://input');
$jsonBodyGlobal = $rawBodyGlobal !== '' ? (json_decode($rawBodyGlobal, true) ?: []) : [];
if (!is_array($jsonBodyGlobal)) $jsonBodyGlobal = [];
if (!$jsonBodyGlobal && $_POST) {
    $jsonBodyGlobal = $_POST;
    unset($jsonBodyGlobal['_module_key'], $jsonBodyGlobal['_route']);
}

// Rotas públicas só-TV (TV Corporativa v1.1.0): sem chave de módulo,
// com autenticação própria (PIN/código/QR + token do dispositivo)
// validada em moduleApiTvPublica(). Só devolvem o conteúdo da TV
// daquele dispositivo; todo o resto continua exigindo a chave abaixo.
if (in_array($route, ['tv/vincular', 'tv/exibir', 'tv/heartbeat', 'tv/exibir/registrar'], true)) {
    $jsonPublico = $jsonBodyGlobal;
    $handledPublico = moduleApiTvPublica($db, $cfg, $route, $_SERVER['REQUEST_METHOD'],
        is_array($jsonPublico) ? $jsonPublico : [], $_GET,
        (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($handledPublico !== null) {
        [$statusPublico, $payloadPublico] = $handledPublico;
        if ($statusPublico >= 400) {
            moduleApiError((string)($payloadPublico['code'] ?? 'ERROR'),
                (string)($payloadPublico['message'] ?? 'Erro.'), $statusPublico, $payloadPublico);
        }
        moduleApiJson(true, $payloadPublico, $statusPublico);
    }
}

// Rastreio público da entrega (link do cliente, token próprio):
// só status/previsão, sem chave de módulo nem dados pessoais.
if ($route === 'entregas/rastreio') {
    // Link antigo aberto no navegador (Accept: text/html): manda p/ a
    // página do módulo na base em vez de devolver JSON cru. A página
    // pede formato=json e recebe o JSON de sempre.
    if (($_GET['formato'] ?? '') !== 'json'
        && str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'text/html')) {
        $tokenHtml = trim((string)($_GET['t'] ?? ''));
        $instHtml = preg_match('/^(\d+)\./', $tokenHtml, $mHtml) ? (int)$mHtml[1] : 0;
        $baseHtml = '';
        if ($instHtml > 0) {
            try {
                $stHtml = $db->prepare('SELECT url FROM ext_installations WHERE id = ? LIMIT 1');
                $stHtml->bind_param('i', $instHtml);
                $stHtml->execute();
                $baseHtml = rtrim(trim((string)($stHtml->get_result()->fetch_assoc()['url'] ?? '')), '/');
                $stHtml->close();
                $baseHtml = preg_replace('#/(index\.php|api(/.*)?)$#', '', $baseHtml) ?? $baseHtml;
            } catch (Throwable $e) { $baseHtml = ''; }
        }
        if ($baseHtml !== '' && $tokenHtml !== '') {
            header('Location: ' . $baseHtml . '/rastreio/?t=' . rawurlencode($tokenHtml), true, 302);
            exit;
        }
    }
    $handledRastreio = entregasRastreioPublico($db, $cfg, (string)($_GET['t'] ?? ''));
    if ($handledRastreio !== null) {
        [$statusRastreio, $payloadRastreio] = $handledRastreio;
        if ($statusRastreio >= 400) {
            moduleApiError((string)($payloadRastreio['code'] ?? 'ERROR'),
                (string)($payloadRastreio['message'] ?? 'Erro.'), $statusRastreio, $payloadRastreio);
        }
        moduleApiJson(true, $payloadRastreio, $statusRastreio);
    }
}

// Contratos — assinatura pública por link (token próprio, sem chave).
if (in_array($route, ['contratos/publico', 'contratos/publico_assinar'], true)) {
    $handledContrato = contratosPublico($db, $cfg, $route, $_SERVER['REQUEST_METHOD'],
        is_array($jsonBodyGlobal) ? $jsonBodyGlobal : [], $_GET,
        (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($handledContrato !== null) {
        [$statusContrato, $payloadContrato] = $handledContrato;
        if ($statusContrato >= 400) {
            moduleApiError((string)($payloadContrato['code'] ?? 'ERROR'),
                (string)($payloadContrato['message'] ?? 'Erro.'), $statusContrato, $payloadContrato);
        }
        moduleApiJson(true, $payloadContrato, $statusContrato);
    }
}

// Integrações Externas — rotas públicas com autenticação própria:
// pareamento do plugin WordPress (token uso único/expiração) e
// retorno OAuth do Google (state uso único/expiração). Nenhuma
// devolve segredo; o resto de integracoes/* exige chave do módulo.

// Webhook de pagamento (Mercado Pago/Asaas): autenticação própria
// (assinatura/token do provedor) + confirmação consultando o
// provedor. Pago -> pedido/lançamento/status no site, idempotente.
if ($route === 'integracoes/pagamentos/webhook') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        moduleApiError('METHOD_NOT_ALLOWED', 'Use POST nesta rota.', 405);
    }
    $headersWh = [];
    foreach ($_SERVER as $k => $v) {
        if (str_starts_with((string)$k, 'HTTP_')) {
            $headersWh[strtolower(str_replace('_', '-',
                substr((string)$k, 5)))] = (string)$v;
        }
    }
    $instWh = (int)($_GET['instalacao'] ?? $_GET['inst'] ?? 0);
    $provWh = (string)($_GET['provedor'] ?? '');
    if ($instWh <= 0 || $provWh === '') {
        moduleApiError('VALIDATION', 'Webhook sem provedor/instalação.', 400);
    }
    $rWh = pagamentosProcessarWebhook($db, $cfg, $instWh, $provWh,
        $headersWh, $rawBodyGlobal, $_GET);
    if (!empty($rWh['pagamento']) && ($rWh['pagamento']['status'] ?? '') === 'pago') {
        siteBasePagamentoConfirmado($db, $cfg, $rWh['pagamento']);
    }
    http_response_code((int)($rWh['http_status'] ?? 200));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => !empty($rWh['ok']),
        'ignorado' => !empty($rWh['ignorado']),
        'status' => $rWh['pagamento']['status'] ?? null],
        JSON_UNESCAPED_UNICODE);
    exit;
}

if ($route === 'integracoes/woo/parear') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        moduleApiError('METHOD_NOT_ALLOWED', 'Use POST nesta rota.', 405);
    }
    [$statusParear, $payloadParear] = integracoesWooParear($db, $cfg,
        is_array($jsonBodyGlobal) ? $jsonBodyGlobal : []);
    if ($statusParear >= 400) {
        moduleApiError((string)($payloadParear['code'] ?? 'ERROR'),
            (string)($payloadParear['message'] ?? 'Erro.'), $statusParear, $payloadParear);
    }
    moduleApiJson(true, $payloadParear, $statusParear);
}
if ($route === 'integracoes/google/callback') {
    [$okCallback, $msgCallback] = integracoesGoogleCallback($db, $cfg,
        (string)($_GET['code'] ?? ''), (string)($_GET['state'] ?? ''));
    http_response_code($okCallback ? 200 : 400);
    header('Content-Type: text/html; charset=utf-8', true);
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Integrações Externas — Google</title>'
        . '<body style="font-family:system-ui,sans-serif;padding:32px;max-width:560px;margin:auto">'
        . '<h1 style="font-size:20px">' . ($okCallback ? 'Google conectado' : 'Não conectou') . '</h1>'
        . '<p>' . htmlspecialchars($msgCallback, ENT_QUOTES, 'UTF-8') . '</p>'
        . '</body></html>';
    exit;
}

// Chave do módulo: X-Module-Key ou Bearer.
$plainKey = trim((string)($_SERVER['HTTP_X_MODULE_KEY'] ?? ''));
if ($plainKey === '') {
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (str_starts_with($auth, 'Bearer ')) {
        $plainKey = trim(substr($auth, 7));
    }
}
if ($plainKey === '' && !empty($_POST['_module_key'])) {
    $plainKey = trim((string)$_POST['_module_key']);
}
// Hash do corpo p/ assinatura: JSON/urlencoded = corpo cru;
// multipart = campos + sha256 do arquivo (regra do helper).
$bodyHashAuth = hash('sha256', $rawBodyGlobal);
if (!empty($_FILES['arquivo']['tmp_name']) && is_file((string)$_FILES['arquivo']['tmp_name'])) {
    $bodyHashAuth = moduleHmacMultipartHash($_POST,
        (string)hash_file('sha256', (string)$_FILES['arquivo']['tmp_name']));
}
$usuarioIdAuth = (int)($jsonBodyGlobal['usuario_id'] ?? $_POST['usuario_id'] ?? $_GET['usuario_id'] ?? 0);
$usuarioAdminAuth = $jsonBodyGlobal['usuario_admin'] ?? $_POST['usuario_admin'] ?? $_GET['usuario_admin'] ?? false;
[$ctx, $authErro, $authExtra] = authenticateModuleRequest($db, [
    'plain_key' => $plainKey,
    'key_id' => (int)($_SERVER['HTTP_X_PM_KEY_ID'] ?? 0),
    'timestamp' => (int)($_SERVER['HTTP_X_PM_TIMESTAMP'] ?? 0),
    'nonce' => (string)($_SERVER['HTTP_X_PM_NONCE'] ?? ''),
    'signature' => (string)($_SERVER['HTTP_X_PM_SIGNATURE'] ?? ''),
    'method' => (string)$_SERVER['REQUEST_METHOD'],
    'route' => $route,
    'query' => $_GET,
    'body_hash' => $bodyHashAuth,
    'usuario_id' => $usuarioIdAuth,
    'usuario_admin' => ($usuarioAdminAuth === true || $usuarioAdminAuth === 1 || $usuarioAdminAuth === '1'),
]);
if (!$ctx) {
    moduleApiError((string)$authErro,
        (string)($authExtra['message'] ?? 'Chave de módulo inválida ou revogada.'),
        401, $authExtra);
}
// Gate de slug por família: chave de um módulo não chama rota de outro.
$gateSlug = moduleRouteSlugGate($route, (string)($ctx['module_slug'] ?? ''));
if ($gateSlug !== null) {
    moduleApiError((string)$gateSlug[1]['code'], (string)$gateSlug[1]['message'], (int)$gateSlug[0]);
}

// Telemetria anônima (1.6.24m): agregados só p/ o módulo privado de
// exibição, com a chave dele. Fica antes do gate de deployment ativo
// porque o módulo privado pode viver só no Painel (expansão), sem
// implantação numa base; a chave válida + slug exato são o gate.
if ($route === 'telemetria/dashboard') {
    if ((string)($ctx['module_slug'] ?? '') !== TELEMETRY_PRIVATE_MODULE_SLUG) {
        moduleApiError('FORBIDDEN', 'Rota exclusiva do módulo Uso do Painel (privado).', 403);
    }
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
        moduleApiError('METHOD_NOT_ALLOWED', 'Use GET nesta rota.', 405);
    }
    moduleApiJson(true, telemetryDashboard($db, (int)($_GET['limit'] ?? 20)));
}

$deploymentState = [
    'installation' => [
        'id' => (int)$ctx['installation_id'],
        'name' => (string)$ctx['installation_name'],
        'status' => (string)$ctx['installation_status'],
    ],
    'module' => [
        'slug' => (string)$ctx['module_slug'],
        'name' => (string)($ctx['module_name'] ?? '') ?: ((string)$ctx['module_slug'] === PAINEL_CONFIG_CENTRAL_SLUG ? 'Configurações do Painel' : ''),
        'version' => (string)($ctx['module_version'] ?? ''),
    ],
    'deployment' => $ctx['deployment_id'] ? [
        'installed_version' => (string)$ctx['installed_version'],
        'status' => (string)$ctx['deployment_status'],
        'connection_status' => (string)$ctx['deployment_connection'],
    ] : null,
];

if ($route === 'ping') {
    // Config do próprio módulo junto do ping (só leitura, quando o
    // módulo declara configSchema); falha aqui não derruba o ping.
    try {
        if ((string)$ctx['module_slug'] !== PAINEL_CONFIG_CENTRAL_SLUG) {
            $cfgRes = moduleApiConfig($db, $cfg, $ctx, 'config', 'GET', [], []);
            if ($cfgRes !== null && $cfgRes[0] === 200 && !empty($cfgRes[1]['schema'])) {
                $deploymentState['config'] = $cfgRes[1]['values'];
                $deploymentState['config_schema'] = $cfgRes[1]['schema'];
                // Relatórios centralizados (ocultar_no_modulo) também
                // no ping, p/ a tela decidir sem outra chamada.
                if (isset($cfgRes[1]['relatorios'])) {
                    $deploymentState['relatorios'] = $cfgRes[1]['relatorios'];
                }
            }
        } else {
            $deploymentState['central'] = true;
        }
    } catch (Throwable $e) {
    }
    $deploymentState['auth_mode'] = (string)($ctx['auth_mode'] ?? 'legado');
    $deploymentState['hmac_required'] = !empty($ctx['hmac_required']);
    $deploymentState['server_time'] = time();
    moduleApiJson(true, $deploymentState);
}

// Central de configurações: a chave core (slug painel-configuracoes)
// não tem módulo/deployment no catálogo e só acessa config/central*
// (e ping/health). Módulo comum chamando config/central recebe 403
// do próprio handler; config (leitura do módulo) segue o gate de
// deployment ativo logo abaixo.
$rawBodyEarly = $rawBodyGlobal;
if ($route === 'config' || $route === 'config/central' || $route === 'permissoes/central') {
    $jsonBodyEarly = $jsonBodyGlobal;
    // Admin reconferido no banco da base (flag do corpo não basta).
    [$jsonBodyEarly] = moduleReconferirUsuarioAdmin($db, $ctx, $jsonBodyEarly, $_GET);
    $isCentralKey = (string)$ctx['module_slug'] === PAINEL_CONFIG_CENTRAL_SLUG;
    if ($isCentralKey || $route === 'config/central' || $route === 'permissoes/central') {
        $handledCfg = moduleApiConfig($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'],
            is_array($jsonBodyEarly) ? $jsonBodyEarly : [], $_GET);
        if ($handledCfg !== null) {
            [$status, $payload] = $handledCfg;
            if ($status >= 400) {
                moduleApiError((string)($payload['code'] ?? 'ERROR'), (string)($payload['message'] ?? 'Erro.'), $status, $payload);
            }
            moduleApiJson(true, $payload, $status);
        }
    }
}

// Daqui em diante exige deployment ativo e conectado: é o estado que a
// gestão do Painel controla (versão, instalação, backup, conectado ou
// desconectado).
if (!$ctx['deployment_id'] || $ctx['deployment_status'] !== 'active' || $ctx['deployment_connection'] !== 'connected') {
    moduleApiError(
        ($ctx['deployment_connection'] ?? '') === 'auto_disabled_incompatible' ? 'MODULE_INCOMPATIBLE' : 'MODULE_DISCONNECTED',
        'Módulo não implantado ou desconectado nesta instalação.',
        403,
        ['state' => $deploymentState]
    );
}

// Leitura de dados nativos do MapOS via APIv2, sempre pelo Painel.
$readRoutes = [
    'mapos/clientes' => 'clientes',
    'mapos/produtos' => 'produtos',
    'mapos/usuarios' => 'usuarios',
    'mapos/grupos' => 'grupos',
    'mapos/os' => 'os',
    'mapos/vendas' => 'vendas',
];
if (isset($readRoutes[$route])) {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        moduleApiError('METHOD_NOT_ALLOWED', 'Use GET nesta rota.', 405);
    }
    $query = [];
    foreach (['pagina', 'por_pagina'] as $param) {
        if (isset($_GET[$param]) && is_numeric($_GET[$param])) {
            $query[$param] = max(1, (int)$_GET[$param]);
        }
    }
    if (isset($_GET['busca']) && trim((string)$_GET['busca']) !== '') {
        $query['busca'] = trim((string)$_GET['busca']);
    }
    $path = $readRoutes[$route] . ($query ? '?' . http_build_query($query) : '');
    $res = maposApiRequest($db, $cfg, $ctx, 'GET', $path);
    if (!$res['ok']) {
        $errCode = 'MAPOS_API_ERROR';
        if ($res['status'] === 0) $errCode = 'BASE_UNREACHABLE';
        elseif ($res['status'] === 401) $errCode = str_contains((string)$res['error'], 'sem credenciais') ? 'BASE_CREDENTIALS_MISSING' : 'TOKEN_EXPIRED';
        elseif ($res['status'] === 422) $errCode = 'VALIDATION';
        elseif ($res['status'] === 404) $errCode = 'NOT_FOUND';
        elseif ($res['status'] === 409) $errCode = 'CONFLICT';
        moduleApiError($errCode, 'A API do módulo base não respondeu como esperado.', $res['status'] >= 400 ? $res['status'] : 502, [
            'base_status' => $res['status'],
            'base_error' => $res['data'],
        ]);
    }
    $payloadLeitura = is_array($res['data']) ? $res['data'] : ['result' => $res['data']];
    // Pagar Depois: termômetro+saldo na busca de clientes só para os
    // módulos nossos com seletor (ponto discreto; nunca comprovante).
    if ($route === 'mapos/clientes'
        && in_array((string)($ctx['module_slug'] ?? ''), crediarioSlugsComTermometro(), true)
        && crediarioInstalado($db, (int)$ctx['installation_id'])) {
        try {
            $stInst = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
            $instIdLeitura = (int)$ctx['installation_id'];
            $stInst->bind_param('i', $instIdLeitura);
            $stInst->execute();
            $instLeitura = $stInst->get_result()->fetch_assoc() ?: [];
            $stInst->close();
            $connLeitura = baseDbConnection($instLeitura);
            if ($connLeitura) {
                $pLeitura = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
                ensureCrediarioSchema($connLeitura, $pLeitura);
                $cfgLeitura = crediarioConfig($db, $instLeitura);
                if (isset($payloadLeitura['data']) && is_array($payloadLeitura['data'])) {
                    if (isset($payloadLeitura['data']['id'])) {
                        $payloadLeitura['data'] = crediarioEnriquecerClientes(
                            $connLeitura, $pLeitura, $cfgLeitura, [$payloadLeitura['data']])[0];
                    } else {
                        $payloadLeitura['data'] = crediarioEnriquecerClientes(
                            $connLeitura, $pLeitura, $cfgLeitura, $payloadLeitura['data']);
                    }
                }
                $connLeitura->close();
            }
        } catch (Throwable $e) {
            // Termômetro é acessório: falha aqui não derruba a leitura.
        }
    }
    moduleApiJson(true, $payloadLeitura);
}

// Bancada: binário de anexo da OS (miniatura/visualização/download).
// Só a chave da Bancada; o arquivo vem da APIv2 da base via Painel —
// navegador nunca vê credencial nem caminho interno. Tipo fora da
// lista segura vira download (anti-XSS por anexo), sempre nosniff.
if ($route === 'bancada/anexo_arquivo') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        moduleApiError('METHOD_NOT_ALLOWED', 'Use GET nesta rota.', 405);
    }
    if ((string)($ctx['module_slug'] ?? '') !== 'mapos-bancada') {
        moduleApiError('FORBIDDEN', 'Rota exclusiva do módulo Bancada.', 403);
    }
    $osId = (int)($_GET['os_id'] ?? 0);
    $anexoId = (int)($_GET['anexo_id'] ?? 0);
    if (!$osId || !$anexoId) {
        moduleApiError('VALIDATION', 'Envie os_id e anexo_id.', 422);
    }
    $download = !empty($_GET['download']);
    $res = bancadaBaixarAnexoOs($db, $cfg, $ctx, $osId, $anexoId, !empty($_GET['miniatura']), $download);
    if (!$res['ok']) {
        moduleApiError('NOT_FOUND', 'Anexo não encontrado na base.', $res['status'] === 404 ? 404 : 502);
    }
    $tipo = strtolower((string)$res['content_type']);
    // A base não conhece vídeo (anexo mp4 vem octet-stream): tipo seguro
    // pela extensão p/ o lightbox reproduzir em vez de baixar.
    if ($tipo === '' || $tipo === 'application/octet-stream') {
        $extAnexo = strtolower(pathinfo((string)$res['nome'], PATHINFO_EXTENSION));
        $tipo = ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm',
                 'mov' => 'video/quicktime', 'ogv' => 'video/ogg'][$extAnexo] ?? $tipo;
    }
    $seguroInline = (bool)preg_match('#^(image/(jpeg|png|gif|webp|bmp|avif)|video/(mp4|webm|ogg|quicktime)|application/pdf|text/plain)$#', $tipo);
    $nome = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$res['nome']) ?: ('anexo-' . $anexoId);
    http_response_code(200);
    header('Content-Type: ' . ($seguroInline ? $tipo : 'application/octet-stream'), true);
    header('Content-Disposition: ' . (($download || !$seguroInline) ? 'attachment' : 'inline')
        . '; filename="' . $nome . '"', true);
    header('Content-Length: ' . strlen($res['conteudo']), true);
    header('X-Content-Type-Options: nosniff', true);
    header("Content-Security-Policy: sandbox", true);
    header('Cache-Control: private, max-age=300', true);
    echo $res['conteudo'];
    exit;
}
// Rotas de negócio Pedidos/Bancada (dados próprios via Painel + APIv2).
if ($route === 'bancada/anexo') {
    $osId = (int)($_POST['os_id'] ?? 0);
    $file = $_FILES['arquivo'] ?? null;
    if (!$osId || !$file || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        moduleApiError('VALIDATION', 'Envie os_id e o arquivo do anexo.', 422);
    }
    // Origem registrada: nome do arquivo ganha "bancada-<usuário>-" e
    // uma anotação na OS diz quem incluiu pela Bancada.
    $autorAnexo = trim((string)($_POST['usuario_nome'] ?? ''));
    $nomeAnexo = bancadaNomeAnexo((string)($file['name'] ?? 'anexo'), $autorAnexo);
    $res = maposApiUploadAnexoOs($db, $cfg, $ctx, $osId, (string)$file['tmp_name'], $nomeAnexo);
    if (!$res['ok']) {
        moduleApiError('MAPOS_API_ERROR', 'A base recusou o anexo.', $res['status'] >= 400 ? $res['status'] : 502, ['base_error' => $res['data']]);
    }
    maposApiRequest($db, $cfg, $ctx, 'POST', "os/{$osId}/anotacoes",
        ['texto' => mb_substr(bancadaPrefixoAutor($autorAnexo) . 'Anexo incluído: ' . $nomeAnexo, 0, 240)]);
    $payloadAnexo = is_array($res['data']) ? $res['data'] : ['result' => $res['data']];
    $payloadAnexo['arquivo'] = $nomeAnexo;
    moduleApiJson(true, $payloadAnexo, 201);
}
$rawBody = $rawBodyGlobal;
$jsonBody = $jsonBodyGlobal;
// Inadimplência SaaS (1.7.0m): bloqueia módulo/base do cliente que
// não pagou, com contato do administrador. Ping segue p/ o card
// mostrar o estado; Painel do admin nunca é bloqueado por aqui.
if (!in_array($route, ['ping'], true) && (string)($ctx['module_slug'] ?? '') !== PAINEL_CONFIG_CENTRAL_SLUG) {
    $estadoInad = inadimplenciaEstado($db, (int)($ctx['installation_id'] ?? 0), (string)($ctx['module_slug'] ?? $ctx['slug'] ?? ''));
    if (!empty($estadoInad['bloqueado'])) {
        $payloadBloqueio = inadimplenciaPayload($estadoInad);
        try {
            recordAudit($db, 'WARN', 'financeiro', 'billing.block', 'Acesso de módulo bloqueado por inadimplência (' . $estadoInad['motivo'] . ') na instalação #' . (int)($ctx['installation_id'] ?? 0) . ', rota ' . $route, ['name' => 'API de módulos', 'email' => '', 'role' => 'sistema']);
        } catch (Throwable $e) {
        }
        moduleApiError('BLOQUEIO_INADIMPLENCIA', (string)$payloadBloqueio['message'], 402, $payloadBloqueio);
    }
}
// Admin reconferido no banco da base nas rotas sensíveis (a flag
// usuario_admin do corpo, mesmo assinada, não basta sozinha).
[$jsonBody, $_GET] = moduleReconferirUsuarioAdmin($db, $ctx, $jsonBody, $_GET);
// Leitura das próprias configurações pelo módulo autenticado/ativo.
if ($route === 'config') {
    $handledCfg = moduleApiConfig($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'],
        is_array($jsonBody) ? $jsonBody : [], $_GET);
    if ($handledCfg !== null) {
        [$status, $payload] = $handledCfg;
        if ($status >= 400) {
            moduleApiError((string)($payload['code'] ?? 'ERROR'), (string)($payload['message'] ?? 'Erro.'), $status, $payload);
        }
        moduleApiJson(true, $payload, $status);
    }
}
// PDV (pdv/*), Equipamentos (equipamentos/*), Importar/Exportar
// (transferir/*) e Relatórios (relatorios/*) despacham antes, sem
// alterar Pedidos/Bancada.
$handled = moduleApiEntregas($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiEtiquetas($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiCompras($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiFaturamento($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiInventario($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiPdv($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiEquipamentos($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiTransferir($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiRelatorios($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiCrediario($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiClientePagamentos($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiTv($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiComunicacao($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiTutorial($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiSite($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiFuncoesExtras($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiIntegracoesExternas($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiMultifiliais($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiPrecosEstoque($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiFranquia($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiRh($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET)
    ?? moduleApiPedidosBancada($db, $cfg, $ctx, $route, $_SERVER['REQUEST_METHOD'], is_array($jsonBody) ? $jsonBody : [], $_GET);
if ($handled !== null) {
    [$status, $payload] = $handled;
    if ($status >= 400) {
        moduleApiError((string)($payload['code'] ?? 'ERROR'), (string)($payload['message'] ?? 'Erro.'), $status, $payload);
    }
    moduleApiJson(true, $payload, $status);
}

moduleApiError('NOT_FOUND', 'Rota de módulo não encontrada.', 404);
