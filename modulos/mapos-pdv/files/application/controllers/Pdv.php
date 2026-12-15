<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Pdv — Módulo PDV / Frente de Caixa v1.5.0 (MIT)
 * Menu: Extras -> PDV / Frente de Caixa (rota "pdv", sem prefixo)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo transita
 * pelo Painel Master (index.php?api=modulos&route=pdv/...) com a chave
 * da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-pdv_painel.json; a chave nunca vai ao
 * navegador). Valores monetários sempre em CENTAVOS (inteiros).
 *
 * Contrato do backend (Core): pdv/estado, pdv/caixa/abrir,
 * pdv/caixa/fechar, pdv/movimentacao, pdv/produtos, pdv/clientes,
 * pdv/venda/finalizar, pdv/venda/cancelar, pdv/vendas,
 * pdv/admin/resumo, pdv/admin/config (GET/POST) e cadastros/cliente
 * (cadastro rápido, mesmo padrão do módulo Pedidos).
 *
 * Módulo INDEPENDENTE: sem requiresModules — o PDV vende direto no
 * balcão e não depende de Pedidos (nem de Bancada).
 *
 * v1.0.4 — tela cheia e acesso direto (pedido do Edgar):
 *  - botão "Tela cheia" (Fullscreen API) na tela do caixa, normal e
 *    standalone, alternando entrar/sair (JS em assets/js/pm_pdv.js);
 *  - rota pdv/caixa: MESMA tela/fluxo do caixa (mesma view e mesmo JS,
 *    sem duplicar lógica), mas SEM o layout da base (sem sidebar,
 *    topbar e menus) — para abrir direto por URL/atalho, sem o MapOS
 *    todo junto. Continua exigindo login/sessão da base
 *    (MY_Controller) e os dados seguem só pelo Painel;
 *  - rota pdv/manifest: manifest do caixa (display standalone,
 *    start_url pdv/caixa) para "instalar"/adicionar à tela inicial.
 *    Como exige sessão, o <link rel="manifest"> usa
 *    crossorigin="use-credentials" (sem isso o navegador busca o
 *    manifest sem cookie e recebe a tela de login).
 *
 * v1.0.9 — fundo amigável + protetor de tela / TV corporativa
 * (docs/FUNDO-PROTETOR-TV.md):
 *  - config de aparência/protetor declarada no configSchema do
 *    manifesto (central Extras → Configurações do Painel) e também no
 *    Retaguarda do PDV (pdv/admin/config);
 *  - a tela do caixa lê os valores da central pela rota `config`
 *    (fallback `ping`) e mescla com o `pdv/estado` — assim funciona
 *    mesmo enquanto o backend do PDV (pdvLerConfig/pdvConfigPadrao no
 *    Core) ainda não conhece as chaves novas. Precedência das chaves
 *    novas: valor da central > valor do pdv/estado > padrão do
 *    JS/manifesto. A central já reflete o que o Retaguarda do PDV salvou
 *    (sincronização legada app_pdv_config, com preferência do legado
 *    na leitura) e os padrões do configSchema são os oficiais —
 *    padrões divergentes do backend não sobrescrevem a central.
 *  - rotas ajax_tv_terminal/ajax_tv_exibicao proxam ao Painel
 *    (tv/terminal, tv/exibicao — contrato do módulo TV Corporativa).
 *    Backend tv/* ausente (404) degrada graciosamente: playlist/fundo
 *    vazios com flag `indisponivel`, sem quebrar o caixa.
 *
 * v1.1.0 — PDV OFFLINE (docs/OFFLINE.md):
 *  - ajax_cache proxia pdv/cache (produtos/clientes/config/formas/
 *    caixa/terminal/operador) p/ o navegador guardar em IndexedDB;
 *  - ajax_sync proxia pdv/sync (fila de operações offline em lote,
 *    idempotente por UUID, resultado por operação); conflitos são
 *    listados/resolvidos no admin (ajax_sync_conflitos/resolver) e o
 *    relatório vai em ajax_sync_relatorio — tudo via Painel;
 *  - rota pdv/sw serve o service worker do caixa direto (escopo
 *    pdv/, controla pdv/caixa): shell + assets em cache p/ abrir
 *    offline após o primeiro acesso online. A chave do módulo e o
 *    token do terminal nunca vão ao navegador/fila.
 *
 * v1.5.0 — cobrança em MODAL amplo sem mouse (F4 abre; Enter avança
 * forma→recebido→Finalizar; Alt+1..5 preenche o restante; F7 cliente
 * no modal; Esc volta sem perder a venda; foco preso no modal),
 * caixa SEMPRE isolado (index redireciona p/ pdv/caixa standalone;
 * admin separado), chamada do caixa em F12 (tecla escolhível na
 * central/admin, sincronizado; na TV sem botão de confirmação) e
 * avisos de cache/atualização/sincronização/offline só na barra de
 * status e na área de mensagens (nunca sobre pagamento/itens).
 * v1.4.1 — campo de valor/quantidade NÃO aceita texto (bug do
 * Edgar): máscara monetária em centavos pt-BR + validação no envio
 * no JS (assets/js/pm_pdv.js) e, aqui, os ajax de abertura/
 * fechamento/movimentação/finalização/ajustes/config recusam
 * centavos/quantidade em texto, negativos e fora da faixa com erro
 * claro — sem truncar/clamp silencioso e sem mudar o contrato
 * (valor válido continua indo em centavos inteiros ao Painel).
 *
 * v1.6.16 — Redução Z ao fechar o caixa (numeração sequencial geral
 *    da base, snapshot congelado, modal pós-fechamento Imprimir/Não
 *    no layout da bobina 58/80 mm) + verificação dos fechamentos na
 *    Retaguarda (pendentes em destaque, conferir/aprovar, divergência
 *    com motivo, filtros, reimprimir Z, só pmPdvAdmin, sem
 *    autoaprovação quando há outro admin). Fechamento remoto/offline
 *    e fechamento offline sincronizado também geram a Z (idempotente).
 *    Contrato: docs/REDUCAO-Z.md.
 * v1.6.6 — editor de layout do comprovante na Retaguarda (prévia ao
 *    vivo = mesmo renderizador da impressão; chaves comprovante_* na
 *    central sincronizadas; QR PMOS1/PMVENDA1 via ajax_qr_comprovante;
 *    docs/COMPROVANTE.md).
 * v1.4.0 — comunicação caixa ↔ TV/administrador (docs/COMUNICACAO.md):
 *  - ajax_chamar repassa comunicacao/chamar (botão Chamar/tecla configurável (F12 padrão) no
 *    caixa: identifica caixa/terminal/operador, motivo opcional);
 *  - ajax_mensagens repassa comunicacao/pendentes?contexto=pdv
 *    (polling ~10s do banner; backend ausente/falha degrada em
 *    silêncio, sem quebrar nem travar a venda);
 *  - ajax_mensagem_acao repassa comunicacao/acao
 *    (confirmada|recusada|fechada, usuário sempre da sessão).
 *  Permissão: reusa pmPdvCaixa (quem opera o caixa chama e responde;
 *  sem permissão nova — ver manifesto/README).
 *
 * v1.2.0 — cliente só no pagamento + sem mouse (pedido do Edgar):
 *  - bloco de cliente saiu da tela principal e mora compacto no card
 *    de pagamento (buscar/cadastrar/selecionar ali, F7, termômetro
 *    discreto mantido); venda rápida sem cliente segue direta e
 *    fiado/crediário exige identificação no pagamento;
 *  - cliente padrão configurável (consumidor_final_cliente_id na
 *    central e no admin, seleção por busca ou id) substitui o
 *    genérico automático na finalização online/offline (backend);
 *  - resultado de busca de produto com botão "Inserir" visível,
 *    linha clicável, setas + Enter, foco volta à busca;
 *  - fluxo sem mouse revisado: F2/F4/F6/F7/F8/F9/Esc/Enter, Enter no
 *    pagamento avança, ping de 30s não rouba o foco.
 */
class Pdv extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private $relatoriosOcultosCache = null;
    private $ajudaCache = null; // ajuda embutida (botão "?") da Retaguarda
    private const MODULO_VERSAO = '1.0.2';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'pdv';
        $file = APPPATH . 'cache/pm_mapos-pdv_painel.json';
        if (is_file($file)) {
            $this->painelCfg = json_decode((string)file_get_contents($file), true) ?: null;
        }
    }

    private function usuarioAtual(): array
    {
        $id = (int)$this->session->userdata('id_admin');
        $permissao = (int)$this->session->userdata('permissao');
        return [
            'usuario_id' => $id,
            'usuario_nome' => (string)$this->session->userdata('nome_admin'),
            // Admin da base: super admin (id 1) ou grupo de permissão 1.
            'usuario_admin' => $id === 1 || $permissao === 1,
        ];
    }

    /**
     * Chama a API de módulos do Painel (server-side, chave nunca vai ao
     * navegador). O usuário vai sempre da sessão da base: o corpo vindo
     * do navegador NÃO pode forjar usuario_id/usuario_admin.
     * Erro de comunicação mostra a URL chamada (sem a chave).
     */
    /* Comunicação caixa -> Painel robusta (v1.6.29): mesmo helper do
     * Pdv_caixa — URL normalizada (sem /index.php duplicado),
     * redirect seguido só no mesmo host, User-Agent próprio,
     * JSON tolerante a prefixo, retry em falha de conexão e
     * diagnóstico com HTTP/código/causa (nunca a chave). */
    /** Ponte caixa->Painel: helper único do Core (HMAC + recuperação). */
    private function pmHelper(): bool
    {
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) return false;
        require_once $helper;
        return true;
    }

    private function painelChamar(array $cfg, string $route, string $method = 'GET', ?array $body = null, int $timeout = 15): array
    {
        if (!$this->pmHelper()) {
            return ['http' => 0, 'json' => [], 'url' => '', 'curl_errno' => 0,
                'curl_erro' => 'helper do Painel não implantado nesta base',
                'redirecionamentos' => 0, 'content_type' => '', 'json_valido' => false,
                'location_host' => '', 'transporte' => 'json', 'url_base' => ''];
        }
        $query = [];
        if (str_contains($route, '&')) {
            [$route, $qs] = explode('&', $route, 2);
            parse_str($qs, $query);
        }
        return pm_painel_chamar_com_recuperacao($cfg, $route, $method, $body, $query,
            $timeout, [
                'slug' => 'mapos-pdv', 'recuperacao' => true,
                'retry_conexao' => true, 'seguir_redirect_mesmo_host' => true,
                'user_agent' => 'PainelMaster-PDV/' . self::MODULO_VERSAO,
            ]);
    }

    private function painelCausaProvavel(array $r, string $codigo): string
    {
        return $this->pmHelper() ? pm_painel_causa_provavel($r, $codigo)
            : 'helper do Painel não implantado nesta base; reimplante o PDV pelo Painel Master';
    }

    private function painelMensagemIndisponivel(array $r, string $codigo, string $prefixo = 'Não foi possível entrar agora'): string
    {
        if ($this->pmHelper()) return pm_painel_mensagem_indisponivel($r, $codigo, $prefixo);
        return $prefixo . '. Tente de novo; se repetir, avise o administrador. (SEM_HELPER)';
    }

    private function painel(string $route, string $method = 'GET', ?array $body = null, array $query = [], int $timeout = 30): array
    {
        if (!$this->pmHelper()) {
            $admin = !empty($this->usuarioAtual()['usuario_admin']);
            return ['ok' => false, 'error' => $admin
                ? 'Helper do Painel não implantado nesta base. Reimplante o PDV pelo Painel Master.'
                : 'Serviço indisponível agora. Tente de novo; se repetir, avise o administrador.'];
        }
        $r = pm_painel_chamar($this->painelCfg, $route, $method, $body, $query,
            $this->usuarioAtual(), [
                'slug' => 'mapos-pdv', 'timeout' => $timeout,
                'recuperacao' => true, 'retry_conexao' => true,
                'seguir_redirect_mesmo_host' => true,
                'user_agent' => 'PainelMaster-PDV/' . self::MODULO_VERSAO,
                'mensagem_sem_config' => 'Módulo sem configuração do Painel. Reimplante pelo Painel Master (Ambientes/Módulos) e confira a URL pública do Painel.',
            ]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        if (empty($r['ok'])) {
            $codigo = (string)($r['code'] ?? '');
            $chamada = (array)($r['chamada'] ?? []);
            $comunicacao = ($chamada['curl_errno'] ?? 0) > 0
                || (isset($chamada['json_valido']) && empty($chamada['json_valido']))
                || in_array($codigo, ['UNAUTHORIZED', 'MODULE_DISCONNECTED',
                    'MODULE_INCOMPATIBLE', 'NOT_FOUND', 'BASE_DB_UNREACHABLE',
                    'DB_ERROR', 'NOT_INSTALLED', 'METHOD_NOT_ALLOWED'], true);
            if ($comunicacao && $chamada) {
                $r['error'] = $this->painelMensagemIndisponivel($chamada, $codigo,
                    'Não foi possível concluir agora');
            }
        }
        return $r;
    }

    /**
     * A base envia Permissions-Policy: camera=(), microphone=(), ...
     * (seguranca_cabecalhos_helper.php), sem liberar fullscreen. Nas
     * telas do caixa repetimos a mesma política da base acrescentando
     * fullscreen=(self), para o botão "Tela cheia" (Fullscreen API)
     * não ser bloqueado — mesmo padrão da Bancada (câmera/microfone).
     */
    private function liberarTelaCheia(): void
    {
        if (headers_sent()) return;
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=(), usb=(), accelerometer=(), gyroscope=(), magnetometer=(), fullscreen=(self)', true); // camera=(self): ler QR da OS (v1.6.3)
    }

    /** Chaves de aparência/protetor (v1.0.9) lidas também da central. */
    private const CHAVES_APARENCIA = [
        'fundo_tipo', 'fundo_cor', 'fundo_cor2', 'fundo_imagem_url',
        'tv_corporativa_ativa', 'protetor_ativo', 'protetor_minutos',
        'protetor_tipo', 'protetor_midia_url', 'protetor_relogio',
        'protetor_nome_empresa', 'protetor_nao_com_venda',
        // Tecla de chamada do caixa (v1.5.0): central e admin do
        // PDV gravam a mesma chave (app_pdv_config via Painel).
        'chamada_tecla', 'minimizar_atalho', 'cache_atualizacao_minutos', 'movimentacao_exige_autenticacao_admin',
        'impressora_padrao', 'impressao_silenciosa', 'impressao_automatica', 'offline_ativo',
        'etiquetas_servidor_ativo', 'etiquetas_situacao_padrao', 'etiquetas_perfil_padrao',
        'etiquetas_colunas', 'etiquetas_impressora', 'etiquetas_porta',
        'instalador_iniciar_windows', 'instalador_atalho_area_trabalho', 'instalador_tela_cheia',
        // Layout do comprovante (v1.6.6): central e Retaguarda gravam
        // as mesmas chaves (app_pdv_config via Painel).
        'comprovante_largura_mm', 'comprovante_cabecalho', 'comprovante_rodape',
        'comprovante_empresa_nome', 'comprovante_empresa_documento',
        'comprovante_empresa_endereco', 'comprovante_empresa_telefone',
        'comprovante_empresa_logo_url', 'comprovante_titulo',
        'comprovante_fonte', 'comprovante_vias',
        'comprovante_mostrar_cliente', 'comprovante_mostrar_operador',
        'comprovante_mostrar_caixa', 'comprovante_mostrar_data',
        'comprovante_mostrar_numero', 'comprovante_mostrar_codigo_item',
        'comprovante_mostrar_descontos', 'comprovante_mostrar_pagamentos',
        'comprovante_mostrar_troco', 'comprovante_mostrar_qr',
        'comprovante_mostrar_chave_pix', 'comprovante_chave_pix',
        // Essenciais: Pix QR, TEF manual, comissão, serial/garantia,
        // venda fracionada/balança, orçamento/vale e gaveta.
        'pix_chave', 'pix_nome', 'pix_cidade', 'pix_exige_confirmacao',
        'pix_expira_minutos', 'tef_ativo', 'comissao_pct',
        'garantia_meses_padrao', 'serial_obrigatorio',
        'venda_fracionada_ativa', 'balanca_ativa', 'balanca_modo',
        'orcamento_validade_dias', 'vale_validade_dias', 'gaveta_ativa',
    ];

    /**
     * Valores da central de configurações para este módulo, pela rota
     * `config` da API de módulos (fallback: `ping`, que também traz
     * `config`). Falha/ausência devolve [] — a tela usa os padrões.
     */
    private function configCentral(): array
    {
        $r = $this->painel('config', 'GET');
        if ($r['ok']) {
            $d = (array)$r['data'];
            // Relatórios centralizados: ocultar_no_modulo esconde a
            // seção Relatórios da administração (só área central).
            $this->relatoriosOcultosCache = !empty($d['relatorios']['ocultar_no_modulo']);
            $this->ajudaCache = is_array($d['ajuda'] ?? null) ? $d['ajuda'] : null;
            $values = $d['values'] ?? $d['config'] ?? null;
            if (is_array($values)) return $values;
        }
        $r = $this->painel('ping', 'GET');
        if ($r['ok'] && isset($r['data']['config']) && is_array($r['data']['config'])) {
            $this->relatoriosOcultosCache = !empty($r['data']['relatorios']['ocultar_no_modulo']);
            return $r['data']['config'];
        }
        return [];
    }

    /**
     * Mescla as chaves de aparência/protetor da central numa config
     * vinda do backend do PDV (pdv/estado ou pdv/admin/config): a
     * central tem precedência nessas chaves (ver cabeçalho); sem
     * valor na central, fica o do backend. As demais chaves não são
     * tocadas.
     */
    private function mesclarConfigCentral(array $config): array
    {
        $central = $this->configCentral();
        foreach (self::CHAVES_APARENCIA as $chave) {
            if (array_key_exists($chave, $central)) {
                $config[$chave] = $central[$chave];
            }
        }
        return $config;
    }

    private function infoRodape(): array
    {
        return [
            'painel_versao' => $this->painelVersao,
            'modulo_versao' => self::MODULO_VERSAO,
            'conectado' => $this->painelVersao !== null,
        ];
    }

    private function renderPage($viewName)
    {
        $this->data['view'] = $viewName;
        $this->data['pmInfo'] = $this->infoRodape();
        if (method_exists($this, 'layout')) {
            return $this->layout();
        }
        $this->load->view($viewName, $this->data);
    }

    /** Resposta ajax JSON; CSRF da base regenera a cada POST: devolve o hash novo. */
    private function jsonOut(array $payload, int $status = 200)
    {
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
        if ($this->painelVersao !== null) $payload['painel_versao'] = $this->painelVersao;
        return $this->output->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    /** Corpo JSON enviado pelo JS no campo "payload" (FormData + CSRF). */
    private function payload(): array
    {
        $raw = (string)$this->input->post('payload');
        $json = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($json) ? $json : [];
    }

    /**
     * Inteiro >= 0 do payload (centavos/id/dias): aceita int, float
     * integral e string só de dígitos (contrato antigo); texto
     * ("123abc"), negativo, decimal e bool devolvem null p/ o ajax
     * RECUSAR com erro claro (v1.4.1) em vez de truncar em silêncio.
     */
    private function inteiroNaoNegativo($v): ?int
    {
        if (is_int($v)) return $v >= 0 ? $v : null;
        if (is_float($v) && is_finite($v) && floor($v) === $v && $v >= 0) return (int)$v;
        if (is_string($v) && preg_match('/^\d+$/', trim($v))) return (int)trim($v);
        return null;
    }

    /** Quantidade > 0 do payload (fracionária importada é válida). */
    private function quantidadeValida($v): ?float
    {
        if (is_int($v) || is_float($v)) {
            $n = (float)$v;
        } elseif (is_string($v) && preg_match('/^\d+([.,]\d+)?$/', trim($v))) {
            $n = (float)str_replace(',', '.', trim($v));
        } else {
            return null;
        }
        return is_finite($n) && $n > 0 ? $n : null;
    }

    private function erroValor(string $campo, string $detalhe = 'informe só números, sem texto e sem valor negativo')
    {
        return $this->jsonOut(['ok' => false,
            'error' => $campo . ': ' . $detalhe . '.']);
    }

    /** Repassa ao Painel e devolve {ok, data|error, csrf_hash} ao JS. */
    private function repassar(string $route, string $method = 'POST', ?array $body = null, array $query = [])
    {
        $res = $this->painel($route, $method, $body, $query);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                                   'code' => $res['code'] ?? ''], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    // ------------------------------------------------------------------
    // Telas
    // ------------------------------------------------------------------

    /**
     * Dados da tela do caixa (estado + últimas vendas do turno), via
     * Painel. Compartilhado pela tela normal (index) e pelo caixa
     * direto/standalone (caixa): mesma view, mesmo JS, mesmo fluxo.
     */
    private function carregarCaixa(): void
    {
        $u = $this->usuarioAtual();
        // Terminal identificado pelo atalho/instalador (?terminal=TOKEN):
        // guarda na sessão para a abertura do turno; token não é senha e
        // o login da base continua exigido (MY_Controller).
        $token = trim((string)$this->input->get('terminal'));
        if ($token !== '' && preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token)) {
            $this->session->set_userdata('pm_pdv_terminal_token', $token);
        }
        $query = ['usuario_id' => $u['usuario_id']];
        $tokenSessao = (string)$this->session->userdata('pm_pdv_terminal_token');
        if ($tokenSessao !== '') $query['terminal_token'] = $tokenSessao;
        $r = $this->painel('pdv/estado', 'GET', null, $query);
        $estado = $r['ok'] ? (array)$r['data'] : [];
        // Fundo/protetor: valores da central mesclados ao estado (v1.0.9).
        $estado['config'] = $this->mesclarConfigCentral((array)($estado['config'] ?? []));
        $this->data['estado'] = $estado;
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $u;

        // Últimas vendas do turno (se houver turno aberto).
        $turno = $estado['turno_aberto'] ?? null;
        $this->data['vendasTurno'] = [];
        if (is_array($turno) && !empty($turno['id'])) {
            $v = $this->painel('pdv/vendas', 'GET', null, ['turno_id' => (int)$turno['id']]);
            if ($v['ok']) $this->data['vendasTurno'] = $v['data']['vendas'] ?? $v['data'] ?? [];
        }
    }

    /**
     * Acesso ao caixa (Extras → PDV): SEMPRE tela isolada fora do
     * MapOS (v1.5.0, regra do Edgar) — redireciona para o caixa
     * direto/standalone (pdv/caixa), sem sidebar/topbar/menus da
     * base. Retaguarda continua separada (pdv/admin, com layout).
     * O token de terminal (?terminal=) é preservado no destino.
     */
    public function index()
    {
        // PDV SEMPRE autentica ao abrir (v1.6.8): pelo menu/
        // navegador vai ao login do PDV (origem=navegador); após
        // autenticar, com turno aberto entra no caixa e sem turno
        // só questiona se quer ABRIR O CAIXA (sem configurações).
        $token = trim((string)$this->input->get('terminal'));
        $destino = site_url('pdv_caixa') . '?origem=navegador';
        if ($token !== '' && preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token)) {
            $destino .= '&terminal=' . urlencode($token);
        }
        redirect($destino);
    }

    /**
     * Caixa direto (standalone): mesma tela e fluxo completo do caixa
     * (abrir caixa, itens, pagamento, finalizar, sangria/suprimento,
     * fechamento, últimas vendas), SEM sidebar/topbar/menus da base —
     * para abrir por URL própria/atalho sem o MapOS todo junto.
     * Login/sessão da base continuam exigidos (MY_Controller) e os
     * dados seguem transitando só pelo Painel.
     */
    public function caixa()
    {
        // Guarda de abertura (v1.6.8): caixa só com autenticação
        // do PDV feita nesta abertura e escolha=caixa, amarrada ao
        // usuário da sessão. ?abrir=1 = nova abertura (menu/atalho):
        // limpa a flag e pede autenticação de novo. Recarregar a
        // tela em operação (sem abrir) não pede senha outra vez.
        $token = trim((string)$this->input->get('terminal'));
        $tokenOk = $token !== '' && preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token);
        if ((string)$this->input->get('abrir') === '1') {
            $this->session->unset_userdata('pm_pdv_autenticado');
        }
        $auth = $this->session->userdata('pm_pdv_autenticado');
        if (!is_array($auth) || ($auth['escolha'] ?? null) !== 'caixa'
            || (int)($auth['usuario_id'] ?? 0) !== (int)$this->session->userdata('id_admin')) {
            $origem = (string)$this->input->get('origem') === 'navegador' ? 'navegador'
                : ((string)($this->session->userdata('pm_pdv_origem') ?? '') === 'navegador' ? 'navegador' : 'local');
            redirect(site_url('pdv_caixa') . '?origem=' . $origem
                . ($tokenOk ? '&terminal=' . urlencode($token) : ''));
        }
        $this->carregarCaixa();
        // Caixa fechado (v1.6.15): a view já nasce no estado certo
        // (sem piscar operação) e sabe se é app local (instalador/
        // terminal) p/ oferecer configurações locais; no navegador
        // essa opção não aparece.
        $this->data['origemPdv'] = ($auth['origem'] ?? 'local') === 'navegador' ? 'navegador' : 'local';
        $this->data['appLocal'] = $this->data['origemPdv'] === 'local' || $tokenOk
            || (string)($this->session->userdata('pm_pdv_terminal_token') ?? '') !== '';
        $this->data['standalone'] = true;
        $this->data['pmInfo'] = $this->infoRodape();
        $this->liberarTelaCheia();
        $this->load->view('pdv/pdv', $this->data);
    }

    /**
     * Manifest do caixa direto: permite "Instalar app"/"Adicionar à
     * tela inicial" abrindo direto em pdv/caixa, em janela própria
     * (display standalone), sem as barras do navegador. Ícones são os
     * da base (assets/img/pwa/); em base sem esses arquivos o atalho
     * continua funcionando, só sem ícone próprio. Exige sessão (como
     * toda rota do módulo): o link na tela usa
     * crossorigin="use-credentials".
     */
    public function manifest()
    {
        $manifest = [
            'name' => 'PDV / Frente de Caixa',
            'short_name' => 'PDV Caixa',
            'description' => 'Frente de caixa direta, sem os menus do sistema.',
            'lang' => 'pt-BR',
            // start_url dentro do escopo do service worker (pdv/):
            // o app instalado abre o caixa direto e funciona offline.
            'start_url' => site_url('pdv_caixa'),
            'scope' => site_url('pdv/'),
            'display' => 'standalone',
            'orientation' => 'landscape', // PDV pensado p/ horizontal no móvel (v1.6.3)
            'theme_color' => '#17102b',
            'background_color' => '#f6f5f9',
            'icons' => [
                ['src' => base_url('assets/img/pwa/icone-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => base_url('assets/img/pwa/icone-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => base_url('assets/img/pwa/icone-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];
        return $this->output
            ->set_content_type('application/manifest+json')
            ->set_output(json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Retaguarda (rota pdv/admin mantida): configuração + resumo do período via Painel. */
    /**
     * Retaguarda = uso diário (v1.6.10, pedido do Edgar): turnos/
     * caixas abertos (incl. fechar caixa offline), sincronização/
     * conflitos, relatórios e mensagens/chamadas. Instalação e
     * configuração de uso único (instalador por caixa/terminal,
     * caixas/terminais e todas as configurações) ficam em Extras →
     * Configurações do Painel → PDV (centralActions/configSchema/
     * centralPreview do manifesto) — aqui só o atalho discreto.
     */
    public function admin()
    {
        $u = $this->usuarioAtual();
        $inicio = trim((string)$this->input->get('inicio')) ?: date('Y-m-01');
        $fim = trim((string)$this->input->get('fim')) ?: date('Y-m-d');
        // configCentral só p/ ajuda "?" e relatórios centralizados.
        $this->configCentral();
        $res = $this->painel('pdv/admin/resumo', 'GET', null, ['inicio' => $inicio, 'fim' => $fim]);
        $this->data['relatoriosCentralizadosOcultar'] = $this->relatoriosOcultosCache === true;
        $this->data['resumo'] = $res['ok'] ? (array)$res['data'] : [];
        $this->data['inicio'] = $inicio;
        $this->data['fim'] = $fim;
        $this->data['erroPainel'] = $res['ok'] ? null : $res['error'];
        $this->data['usuario'] = $u;
        // Ajuda embutida só na Retaguarda (caixa NÃO tem botão "?").
        $this->data['pmAjuda'] = $this->ajudaCache;
        return $this->renderPage('pdv/pdv_admin');
    }

    // ------------------------------------------------------------------
    // Ajax (repassam ao Painel; nunca SQL, nunca credencial da base)
    // ------------------------------------------------------------------

    /**
     * Token CSRF atual (v1.6.4): POSTs ajax e formulários comuns
     * (criar caixa/terminal e gerar token na central de
     * configurações, v1.6.10) renovam o token antes de enviar — o
     * token regenera a cada POST e o formulário ficava com o token
     * velho e caía em 403.
     * O JS renova por aqui antes de enviar qualquer formulário e
     * também usa esta rota p/ repetir um POST ajax que tomou 403.
     * Permissão de admin OU caixa (ver permissions_map no manifesto).
     */
    public function ajax_token()
    {
        return $this->jsonOut(['ok' => true, 'data' => []]);
    }

    public function ajax_estado()
    {
        $u = $this->usuarioAtual();
        $res = $this->painel('pdv/estado', 'GET', null, ['usuario_id' => $u['usuario_id']]);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'], 'code' => $res['code'] ?? '']);
        }
        $estado = (array)$res['data'];
        $estado['config'] = $this->mesclarConfigCentral((array)($estado['config'] ?? []));
        return $this->jsonOut(['ok' => true, 'data' => $estado]);
    }

    /**
     * TV corporativa no caixa (v1.0.9): proxy GET ao Painel
     * (tv/terminal?caixa_id=&terminal_id=). Caixa/terminal vêm do
     * estado conhecido pela tela (turno/terminal identificado); sem
     * eles, o Painel devolve a playlist/fundo padrão da instalação.
     * Backend tv/* ainda ausente (404) ou Painel inacessível NÃO quebra
     * o caixa: devolve playlist/fundo vazios com `indisponivel: true`.
     */
    public function ajax_tv_terminal()
    {
        $query = [];
        $caixaId = (int)$this->input->get('caixa_id');
        $terminalId = (int)$this->input->get('terminal_id');
        if ($caixaId > 0) $query['caixa_id'] = $caixaId;
        if ($terminalId > 0) $query['terminal_id'] = $terminalId;
        $res = $this->painel('tv/terminal', 'GET', null, $query);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => true, 'data' => [
                'playlist' => null, 'fundo' => null, 'itens' => [],
                'indisponivel' => true, 'erro' => $res['error'],
            ]]);
        }
        $d = (array)$res['data'];
        return $this->jsonOut(['ok' => true, 'data' => [
            'playlist' => $d['playlist'] ?? null,
            'fundo' => $d['fundo'] ?? null,
            'itens' => is_array($d['itens'] ?? null) ? $d['itens'] : [],
        ]]);
    }

    /**
     * Registra a exibição de um item da TV no protetor do PDV
     * (POST tv/exibicao, origem 'pdv'). Fire-and-forget para a tela:
     * falha do backend devolve `registrado: false`, nunca erro no caixa.
     */
    public function ajax_tv_exibicao()
    {
        $p = $this->payload();
        $res = $this->painel('tv/exibicao', 'POST', [
            'playlist_id' => isset($p['playlist_id']) && (int)$p['playlist_id'] > 0 ? (int)$p['playlist_id'] : null,
            'item_id' => isset($p['item_id']) && (int)$p['item_id'] > 0 ? (int)$p['item_id'] : null,
            'caixa_id' => isset($p['caixa_id']) && (int)$p['caixa_id'] > 0 ? (int)$p['caixa_id'] : null,
            'terminal_id' => isset($p['terminal_id']) && (int)$p['terminal_id'] > 0 ? (int)$p['terminal_id'] : null,
            'origem' => 'pdv',
        ]);
        return $this->jsonOut(['ok' => true, 'data' => [
            'registrado' => (bool)$res['ok'],
            'erro' => $res['ok'] ? null : $res['error'],
        ]]);
    }

    public function ajax_produtos()
    {
        return $this->repassar('pdv/produtos', 'GET', null, ['busca' => trim((string)$this->input->get('busca'))]);
    }

    public function ajax_clientes()
    {
        return $this->repassar('pdv/clientes', 'GET', null, ['busca' => trim((string)$this->input->get('busca'))]);
    }

    public function ajax_vendas()
    {
        return $this->repassar('pdv/vendas', 'GET', null, ['turno_id' => (int)$this->input->get('turno_id')]);
    }

    public function ajax_resumo()
    {
        return $this->repassar('pdv/admin/resumo', 'GET', null, [
            'inicio' => trim((string)$this->input->get('inicio')),
            'fim' => trim((string)$this->input->get('fim')),
        ]);
    }

    public function ajax_abrir_caixa()
    {
        $p = $this->payload();
        $fundo = $this->inteiroNaoNegativo($p['fundo_troco_centavos'] ?? 0);
        if ($fundo === null) return $this->erroValor('Fundo de troco');
        return $this->repassar('pdv/caixa/abrir', 'POST', [
            'caixa_id' => isset($p['caixa_id']) && (int)$p['caixa_id'] > 0 ? (int)$p['caixa_id'] : null,
            'terminal_token' => (string)$this->session->userdata('pm_pdv_terminal_token'),
            // Caixa automático das configurações: nome/número só
            // ecoam o que a tela recebeu; o Painel resolve e recusa troca.
            'caixa_nome' => trim((string)($p['caixa_nome'] ?? '')),
            'caixa_numero' => trim((string)($p['caixa_numero'] ?? '')),
            'malote_numero' => trim((string)($p['malote_numero'] ?? '')) ?: null,
            'fundo_troco_centavos' => $fundo,
            'uuid' => (string)($p['uuid'] ?? ''),
        ]);
    }

    public function ajax_fechar_caixa()
    {
        $p = $this->payload();
        $contado = [];
        foreach ((array)($p['contado'] ?? []) as $forma => $centavos) {
            $valor = $this->inteiroNaoNegativo($centavos);
            if ($valor === null) return $this->erroValor('Valor contado (' . (string)$forma . ')');
            $contado[(string)$forma] = $valor;
        }
        return $this->repassar('pdv/caixa/fechar', 'POST', [
            'turno_id' => (int)($p['turno_id'] ?? 0),
            'contado' => $contado,
            'uuid' => (string)($p['uuid'] ?? ''),
            // Senha de fechamento: só transita p/ conferência no
            // Painel (operador da sessão ou admin pmPdvAdmin).
            'senha_confirmacao' => (string)($p['senha_confirmacao'] ?? ''),
            'identificador_confirmacao' => trim((string)($p['identificador_confirmacao'] ?? '')),
        ]);
    }

    /**
     * Fechar caixa OFFLINE pela Retaguarda (v1.6.5): turno aberto sem
     * contato com o terminal, só pmPdvAdmin (permissions_map barra a
     * rota; retaguarda_admin vai daqui, nunca do navegador), motivo
     * obrigatório e contagem opcional por forma. Backend:
     * pdv/admin/turno/fechar_offline (auditoria + reconciliação da
     * fila que sincronizar depois, sem duplicar nem reabrir).
     */
    public function ajax_fechar_retaguarda()
    {
        $p = $this->payload();
        $motivo = trim((string)($p['motivo'] ?? ''));
        if ($motivo === '') {
            return $this->jsonOut(['ok' => false,
                'error' => 'Informe o motivo do fechamento pela Retaguarda (ex.: terminal offline, sem contato).']);
        }
        $contado = [];
        foreach ((array)($p['contado'] ?? []) as $forma => $centavos) {
            if ($centavos === null || $centavos === '') continue; // contagem opcional
            $valor = $this->inteiroNaoNegativo($centavos);
            if ($valor === null) return $this->erroValor('Valor contado (' . (string)$forma . ')');
            $contado[(string)$forma] = $valor;
        }
        return $this->repassar('pdv/admin/turno/fechar_offline', 'POST', [
            'turno_id' => (int)($p['turno_id'] ?? 0),
            'motivo' => $motivo,
            'contado' => $contado ?: null,
            'retaguarda_admin' => true,
        ]);
    }

    /**
     * Verificação dos fechamentos + Redução Z (v1.6.16): lista com
     * filtros, detalhe (snapshot + trilha), conferir (aprovar ou
     * divergência com motivo) e dados p/ reimprimir a Z. Só
     * pmPdvAdmin (permissions_map barra a rota; o Painel confere a
     * permissão do usuário da sessão de novo, server-server).
     */
    public function ajax_fechamentos()
    {
        return $this->repassar('pdv/admin/fechamentos', 'GET', null, [
            'inicio' => trim((string)$this->input->get('inicio')),
            'fim' => trim((string)$this->input->get('fim')),
            'caixa_id' => (int)$this->input->get('caixa_id'),
            'operador_id' => (int)$this->input->get('operador_id'),
            'estado' => trim((string)$this->input->get('estado')),
            'usuario_id' => $this->usuarioAtual()['usuario_id'],
        ]);
    }

    public function ajax_fechamento_detalhe()
    {
        return $this->repassar('pdv/admin/fechamentos/detalhe', 'GET', null, [
            'turno_id' => (int)$this->input->get('turno_id'),
            'usuario_id' => $this->usuarioAtual()['usuario_id'],
        ]);
    }

    public function ajax_conferir_fechamento()
    {
        $p = $this->payload();
        $acao = in_array(($p['acao'] ?? ''), ['aprovar', 'divergencia'], true) ? $p['acao'] : '';
        if ($acao === '') {
            return $this->jsonOut(['ok' => false, 'error' => 'Ação inválida (aprovar ou divergencia).']);
        }
        $motivo = trim((string)($p['motivo'] ?? ''));
        if ($acao === 'divergencia' && $motivo === '') {
            return $this->jsonOut(['ok' => false,
                'error' => 'Informe o motivo da divergência (obrigatório).']);
        }
        return $this->repassar('pdv/admin/fechamentos/conferir', 'POST', [
            'turno_id' => (int)($p['turno_id'] ?? 0),
            'acao' => $acao,
            'motivo' => $motivo,
            'retaguarda_admin' => true,
        ]);
    }

    public function ajax_movimentacao()
    {
        $p = $this->payload();
        $tipo = in_array(($p['tipo'] ?? ''), ['sangria', 'suprimento'], true) ? $p['tipo'] : '';
        if ($tipo === '') return $this->jsonOut(['ok' => false, 'error' => 'Tipo de movimentação inválido (sangria ou suprimento).']);
        $valorMov = $this->inteiroNaoNegativo($p['valor_centavos'] ?? 0);
        if ($valorMov === null || $valorMov <= 0) {
            return $this->erroValor('Valor da movimentação', 'informe um valor maior que zero, só com números');
        }
        return $this->repassar('pdv/movimentacao', 'POST', [
            'turno_id' => (int)($p['turno_id'] ?? 0),
            'tipo' => $tipo,
            'valor_centavos' => $valorMov,
            'motivo' => trim((string)($p['motivo'] ?? '')),
            'uuid' => (string)($p['uuid'] ?? ''),
            // Autorização pontual de admin no ato: só repassa p/
            // validação no Painel; NÃO troca a sessão do operador,
            // não guarda a senha em lugar nenhum.
            'autorizador_identificador' => trim((string)($p['autorizador_identificador'] ?? '')),
            'autorizador_senha' => (string)($p['autorizador_senha'] ?? ''),
        ]);
    }

    public function ajax_finalizar_venda()
    {
        $p = $this->payload();
        $itens = [];
        foreach ((array)($p['itens'] ?? []) as $item) {
            if (!is_array($item)) continue;
            $qtd = $this->quantidadeValida($item['quantidade'] ?? 1);
            if ($qtd === null) return $this->erroValor('Quantidade do item', 'informe só números, maior que zero');
            $preco = $this->inteiroNaoNegativo($item['preco_unitario_centavos'] ?? 0);
            if ($preco === null) return $this->erroValor('Preço do item');
            $descItem = $this->inteiroNaoNegativo($item['desconto_centavos'] ?? 0);
            if ($descItem === null) return $this->erroValor('Desconto do item');
            $itens[] = [
                'produto_id' => isset($item['produto_id']) && (int)$item['produto_id'] > 0 ? (int)$item['produto_id'] : null,
                'codigo' => mb_substr(trim((string)($item['codigo'] ?? '')), 0, 60),
                'descricao' => trim((string)($item['descricao'] ?? '')),
                'quantidade' => $qtd,
                'preco_unitario_centavos' => $preco,
                'desconto_centavos' => $descItem,
                'ja_na_base' => !empty($item['ja_na_base']),
                'servico_id' => isset($item['servico_id']) && (int)$item['servico_id'] > 0 ? (int)$item['servico_id'] : null,
            ];
        }
        $pagamentos = [];
        foreach ((array)($p['pagamentos'] ?? []) as $pag) {
            if (!is_array($pag) || empty($pag['forma'])) continue;
            $valorPag = $this->inteiroNaoNegativo($pag['valor_centavos'] ?? 0);
            if ($valorPag === null) return $this->erroValor('Valor do pagamento (' . (string)$pag['forma'] . ')');
            $recebido = null;
            if (isset($pag['recebido_centavos'])) {
                $recebido = $this->inteiroNaoNegativo($pag['recebido_centavos']);
                if ($recebido === null) return $this->erroValor('Valor recebido');
                if ($recebido < $valorPag) {
                    return $this->erroValor('Valor recebido', 'menor que o valor em dinheiro; confira o troco');
                }
            }
            $pagamentos[] = [
                'forma' => (string)$pag['forma'],
                'valor_centavos' => $valorPag,
                'recebido_centavos' => $recebido,
            ];
        }
        $descontoTotal = $this->inteiroNaoNegativo($p['desconto_total_centavos'] ?? 0);
        if ($descontoTotal === null) return $this->erroValor('Desconto no total');
        return $this->repassar('pdv/venda/finalizar', 'POST', [
            'uuid' => (string)($p['uuid'] ?? ''),
            'turno_id' => (int)($p['turno_id'] ?? 0),
            'cliente_id' => isset($p['cliente_id']) && (int)$p['cliente_id'] > 0 ? (int)$p['cliente_id'] : null,
            'cliente_nome' => trim((string)($p['cliente_nome'] ?? '')),
            'crediario_confirmado' => !empty($p['crediario_confirmado']),
            'vendedor_id' => isset($p['vendedor_id']) && (int)$p['vendedor_id'] > 0 ? (int)$p['vendedor_id'] : null,
            'itens' => $itens,
            'desconto_total_centavos' => $descontoTotal,
            'pagamentos' => $pagamentos,
            'origem_tipo' => in_array(($p['origem_tipo'] ?? ''), ['pedido', 'os'], true) ? $p['origem_tipo'] : null,
            'origem_id' => isset($p['origem_id']) && (int)$p['origem_id'] > 0 ? (int)$p['origem_id'] : null,
            'dispositivo' => (string)($p['dispositivo'] ?? ''),
            'criado_em_local' => (string)($p['criado_em_local'] ?? ''),
        ]);
    }

    public function ajax_cancelar_venda()
    {
        $p = $this->payload();
        return $this->repassar('pdv/venda/cancelar', 'POST', [
            'venda_pdv_id' => (int)($p['venda_pdv_id'] ?? 0),
            'motivo' => trim((string)($p['motivo'] ?? '')),
            'uuid' => (string)($p['uuid'] ?? ''),
        ]);
    }

    /** Importar Pedido/OS: GET lista importáveis, POST devolve a prévia (via Painel). */
    public function ajax_importar_pedido()
    {
        if ($this->input->method() === 'post') {
            $p = $this->payload();
            return $this->repassar('pdv/importar_pedido', 'POST', ['pedido_id' => (int)($p['pedido_id'] ?? 0)]);
        }
        return $this->repassar('pdv/importar_pedido', 'GET', null, ['busca' => trim((string)$this->input->get('busca'))]);
    }

    public function ajax_importar_os()
    {
        if ($this->input->method() === 'post') {
            $p = $this->payload();
            return $this->repassar('pdv/importar_os', 'POST', ['os_id' => (int)($p['os_id'] ?? 0), 'qr' => trim((string)($p['qr'] ?? ''))]); // qr: conteúdo do QR da OS, validado no Painel (docs/QR-OS.md)
        }
        return $this->repassar('pdv/importar_os', 'GET', null, ['busca' => trim((string)$this->input->get('busca'))]);
    }

    /** Cadastro rápido de cliente (rota existente via Painel, padrão Pedidos). */
    public function ajax_cadastrar_cliente()
    {
        $p = $this->payload();
        $nome = trim((string)($p['nome'] ?? ''));
        if ($nome === '') return $this->jsonOut(['ok' => false, 'error' => 'Informe o nome do cliente.']);
        $res = $this->painel('cadastros/cliente', 'POST', [
            'nome' => $nome,
            'documento' => (string)($p['documento'] ?? ''),
            'telefone' => (string)($p['telefone'] ?? ''),
            'email' => (string)($p['email'] ?? ''),
        ]);
        if (!$res['ok']) return $this->jsonOut(['ok' => false, 'error' => $res['error']]);
        $d = $res['data']['data'] ?? $res['data'] ?? [];
        $id = (int)($d['id'] ?? 0);
        if (!$id) {
            return $this->jsonOut(['ok' => false, 'error' => 'Cliente criado, mas a base não devolveu o id. Busque o cliente para selecioná-lo.']);
        }
        return $this->jsonOut(['ok' => true, 'data' => ['id' => $id, 'nome' => (string)($d['nome'] ?? $nome)]]);
    }

    /**
     * Caixas/terminais (admin, v1.6.10): ações declaradas na central
     * (Extras → Configurações do Painel → PDV → Instalador do caixa);
     * o POST volta para lá, com a mensagem no flash da central.
     */
    private function voltarAdmin(array $res, string $sucesso, string $aba = 'Instalador do caixa')
    {
        if ($res['ok']) {
            $aviso = $res['data']['aviso'] ?? null;
            $texto = $sucesso . ($aviso ? ' ' . $aviso : '');
            if (!empty($res['data']['terminal_token'])) {
                // Token puro só existe agora: fica na sessão para baixar o
                // instalador já vinculado (nunca em banco/log).
                $this->session->set_userdata('pm_pdv_instalador', [
                    'terminal_token' => $res['data']['terminal_token'],
                    'terminal_nome' => $res['data']['terminal']['nome'] ?? '',
                    'caixa_nome' => $res['data']['terminal']['caixa_nome'] ?? '',
                ]);
                $texto .= ' Agora clique em “Baixar instalador do terminal recém-vinculado” nesta seção.';
            }
            $this->session->set_flashdata('success', $texto);
            $this->session->set_flashdata('pm_cfg_msg', [
                'tipo' => $aviso ? 'aviso' : 'sucesso', 'texto' => $texto,
            ]);
        } else {
            $texto = $res['error'] ?? 'Falha via Painel.';
            $this->session->set_flashdata('error', $texto);
            $this->session->set_flashdata('pm_cfg_msg', ['tipo' => 'erro', 'texto' => $texto]);
        }
        redirect(site_url('painel_configuracoes')
            . '?modulo=mapos-pdv&aba=' . rawurlencode($aba));
    }

    public function salvar_caixa()
    {
        $res = $this->painel('pdv/admin/caixas', 'POST', [
            'id' => (int)$this->input->post('id'),
            'nome' => trim((string)$this->input->post('nome')),
            'numero' => trim((string)$this->input->post('numero')),
            'loja_setor' => trim((string)$this->input->post('loja_setor')),
            'ativo' => $this->input->post('ativo') !== null,
        ]);
        return $this->voltarAdmin($res, 'Caixa salvo.');
    }

    public function salvar_terminal()
    {
        $operadorBruto = trim((string)$this->input->post('operador_id'));
        if ($operadorBruto !== '' && !ctype_digit($operadorBruto)) {
            return $this->voltarAdmin(['ok' => false,
                'error' => 'Operador permitido (id): informe só números inteiros.'], '');
        }
        $res = $this->painel('pdv/admin/terminais/salvar', 'POST', [
            'id' => (int)$this->input->post('id'),
            'caixa_id' => (int)$this->input->post('caixa_id'),
            'nome' => trim((string)$this->input->post('nome')),
            'identificacao' => trim((string)$this->input->post('identificacao')),
            'operador_id' => $operadorBruto !== '' ? (int)$operadorBruto : null,
            'ativo' => $this->input->post('ativo') !== null,
        ]);
        return $this->voltarAdmin($res, 'Terminal salvo.');
    }

    public function novo_token_terminal()
    {
        $res = $this->painel('pdv/admin/terminais/token', 'POST', [
            'id' => (int)$this->input->post('id'),
        ]);
        if ($res['ok']) {
            $res['data']['terminal'] = ['nome' => trim((string)$this->input->post('nome')),
                'caixa_nome' => trim((string)$this->input->post('caixa_nome'))];
        }
        return $this->voltarAdmin($res, 'Token novo gerado para o terminal.');
    }

    /**
     * Operadores + senha de acesso do PDV (v1.6.27): alternativa
     * garantida ao login da base no caixa. A Retaguarda lista os
     * operadores (pmPdvCaixa/pmPdvAdmin) com o estado da senha e o
     * admin define/troca/remove aqui ou na central (ações
     * declaradas no manifesto, seção Operadores). Só apresentação:
     * quem grava (hash) e confere é o Painel
     * (pdv/admin/operadores*), com pmPdvAdmin reconferido contra a
     * base; a senha nunca volta ao navegador nem fica guardada.
     */
    public function ajax_operadores()
    {
        $u = $this->usuarioAtual();
        return $this->repassar('pdv/admin/operadores', 'GET', null,
            ['usuario_id' => $u['usuario_id'], 'usuario_admin' => $u['usuario_admin'] ? 1 : 0]);
    }

    public function ajax_senha_operador()
    {
        $p = $this->payload();
        $operadorId = $this->inteiroNaoNegativo($p['operador_id'] ?? null);
        if (!$operadorId) return $this->erroValor('Operador', 'selecione o operador na lista');
        if (($p['acao'] ?? '') === 'remover') {
            return $this->repassar('pdv/admin/operadores/senha/remover', 'POST',
                ['operador_id' => $operadorId]);
        }
        return $this->repassar('pdv/admin/operadores/senha', 'POST', [
            'operador_id' => $operadorId,
            'senha_pdv' => (string)($p['senha_pdv'] ?? ''),
            'senha_pdv_confirmacao' => (string)($p['senha_pdv_confirmacao'] ?? ''),
        ]);
    }

    /** Central de configurações (centralActions): definir/trocar. */
    public function salvar_senha_operador()
    {
        $res = $this->painel('pdv/admin/operadores/senha', 'POST', [
            'operador_id' => (int)$this->input->post('operador_id'),
            'senha_pdv' => (string)$this->input->post('senha_pdv'),
            'senha_pdv_confirmacao' => (string)$this->input->post('senha_pdv_confirmacao'),
        ]);
        return $this->voltarAdmin($res, 'Senha de acesso do PDV salva.', 'Operadores');
    }

    /** Central de configurações (centralActions): remover (com confirmação). */
    public function remover_senha_operador()
    {
        $res = $this->painel('pdv/admin/operadores/senha/remover', 'POST', [
            'operador_id' => (int)$this->input->post('operador_id'),
        ]);
        return $this->voltarAdmin($res, 'Senha de acesso do PDV removida.', 'Operadores');
    }

    /**
     * Pagina LOCAL de configuracoes do terminal, gravada no pacote
     * do instalador (dados/configuracoes-locais.html) e aberta por
     * dados/Configuracoes-Locais.bat SEM login, direto do disco
     * (file://): so configuracoes do PC (URL do caixa/login, nome,
     * impressora escolhida entre as detectadas no PC, impressao
     * silenciosa/automatica, iniciar com Windows, atalho, tela
     * cheia, cache, largura da bobina), diagnostico de rede/
     * internet, teste de impressao real (window.print, @page
     * 58/80 mm) e LOGS locais carregados automaticamente ao abrir
     * (ultimos eventos, atualizar e exportar .txt).
     *
     * Navegador em file:// nao enumera impressoras nem le o log:
     * quem detecta e o script local dados/instalar.ps1 (rodado pelo
     * Configuracoes-Locais.bat antes de abrir a pagina e pelo .exe
     * na primeira abertura), que grava dados/impressoras.js
     * (window.PDV_IMPRESSORAS) e dados/logs-locais.js
     * (window.PDV_LOGS) — <script src> de arquivo vizinho funciona
     * em file://, fetch nao. Contrato: docs/INSTALADOR.md.
     * Le/grava dados/pdv-caixa.json pela File System Access API do
     * Edge/Chrome (o operador escolhe o arquivo uma vez); sem ela,
     * baixa o json novo para substituir. Nenhum dado da base.
     */
    private function configuracoesLocaisHtml(array $padrao): string
    {
        $json = json_encode($padrao, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $html = <<<'HTML'
<!DOCTYPE html><html lang="pt-br"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>PDV Caixa — Configurações locais</title>
<style>
*{box-sizing:border-box}
body{font-family:system-ui,sans-serif;margin:0;background:#f6f5f9;color:#1f1633}
main{max-width:1240px;margin:0 auto;padding:10px 12px;display:grid;gap:10px;grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr)}
main>.card:first-child{grid-row:span 2}.rodape{grid-column:1/-1}
@media(min-width:900px){body{overflow:hidden}main{height:100dvh;grid-template-rows:minmax(0,1fr) minmax(0,1fr) auto}.card{overflow:auto;min-height:0}}
@media(max-width:899px){main{grid-template-columns:minmax(0,1fr)}}
.card{background:#fff;border:1px solid #F37338;border-radius:14px;padding:12px 14px;margin:0;min-width:0}
.rodape{font-size:12px;opacity:.65}
h1{font-size:20px;margin:0 0 6px}h2{font-size:15px;margin:0 0 8px}
p{color:#5b5470;line-height:1.5}label{display:block;font-weight:600;margin:12px 0 5px}
input[type=text],input[type=url],input[type=number],select{width:100%;padding:8px 10px;border:1px solid #8a849c;border-radius:10px;font:inherit;background:#fff}
.check{display:flex;gap:9px;align-items:center;font-weight:500;margin:10px 0}
.check input{width:19px;height:19px;flex:0 0 auto}
button{padding:9px 14px;border:0;border-radius:12px;background:#1b5e3f;color:#fff;font:inherit;font-weight:800;cursor:pointer;margin:6px 6px 0 0}
button.sec{background:#fff;color:#1f1633;border:2px solid #1b5e3f}
#aviso{border-radius:12px;padding:12px 14px;margin:12px 0;display:none;font-weight:600}
.ok{background:#dff3e4}.erro{background:#f8d2d2}
#teste{margin:0 auto;background:#fff;color:#000;font-family:"Courier New",monospace;border:1px dashed #999;padding:10px 8px}
#teste.largura-80{width:80mm;max-width:100%;page:pm-bobina-80}
#teste.largura-58{width:58mm;max-width:100%;page:pm-bobina-58}
@page pm-bobina-80{size:80mm auto;margin:0}
@page pm-bobina-58{size:58mm auto;margin:0}
#teste .c{text-align:center}#teste .linha{border-top:1px dashed #000;margin:7px 0}
#teste table{width:100%;border-collapse:collapse;font-size:12px}
#teste td:last-child{text-align:right}
.regua{height:14px;border-bottom:2px solid #000;background:repeating-linear-gradient(90deg,#000 0 1px,transparent 1px 10mm);margin:6px 0}
.qr{width:74px;height:74px;margin:8px auto;border:3px solid #000;background:repeating-conic-gradient(#000 0 25%,#fff 0 50%) 0 0/14px 14px}
#logs{background:#14101f;color:#e8e4f5;border-radius:12px;padding:10px;max-height:180px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;font:12px/1.55 "Courier New",monospace;margin:0}
.meta{font-size:13px;color:#5b5470;margin:8px 0 0}
@media (max-width:560px){main{padding:0 10px 32px}.card{padding:16px}button{width:100%;margin-right:0}}
@media print{body{background:#fff}main>*{display:none!important}#card-teste{display:block!important;border:0;padding:0;margin:0}
#card-teste h2,#card-teste p,#card-teste button{display:none!important}
#teste{border:0;width:100%!important;padding:2mm;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style></head><body><main>
<div class="card"><h1>Configurações locais do PDV</h1>
<p>Configurações <strong>deste computador/terminal</strong> — sem dados da base e sem operação de caixa.
Abra o arquivo <code>pdv-caixa.json</code> desta mesma pasta <code>dados</code>, ajuste, salve e feche:
o <code>Configuracoes-Locais.bat</code> reaplica atalhos, iniciar com o Windows e impressora padrão ao fechar.</p>
<p><strong>Como ver isto sem o arquivo:</strong> na tela de login do aplicativo, botão
<strong>“Configurações locais e diagnóstico”</strong>. Os logs do lançador neste PC ficam em
<code>dados/logs/pdv-caixa.log</code> e aparecem automaticamente no card <strong>Logs deste computador</strong> abaixo.</p>
<div id="aviso" role="alert"></div>
<button type="button" id="abrir">Abrir pdv-caixa.json desta pasta</button>
<button type="button" class="sec" id="abrir-caixa">Abrir o caixa (login)</button>
<label for="url">URL do caixa (login: ID/crachá, CPF ou e-mail + senha)</label><input id="url" type="url">
<label for="nome">Nome do terminal/caixa</label><input id="nome" type="text">
<label for="impressora">Impressora deste computador</label>
<select id="impressora"></select>
<input id="impressora-manual" type="text" placeholder="Nome exato da impressora no Windows (ex.: EPSON TM-T20)" style="display:none;margin-top:8px">
<p class="meta" id="impressora-meta">Detectando impressoras instaladas neste PC…</p>
<button type="button" class="sec" id="atualizar-impressoras">Atualizar impressoras e logs</button>
<label for="largura">Largura da bobina</label>
<select id="largura"><option value="58">58 mm</option><option value="80">80 mm</option></select>
<label for="cache">Atualização do banco local (minutos)</label><input id="cache" type="number" min="1" max="1440">
<label class="check"><input type="checkbox" id="silenciosa"> Impressão silenciosa (sem confirmação, na impressora padrão)</label>
<button type="button" id="ativar-silenciosa">Ativar impressão sem confirmação</button>
<p class="meta" id="silenciosa-estado" role="status"></p>
<label class="check"><input type="checkbox" id="automatica"> Imprimir comprovante automaticamente ao finalizar</label>
<label class="check"><input type="checkbox" id="iniciar"> Iniciar com o Windows</label>
<label class="check"><input type="checkbox" id="atalho"> Atalho na Área de Trabalho</label>
<label class="check"><input type="checkbox" id="telacheia"> Abrir em tela cheia</label>
<button type="button" id="salvar">Salvar configurações locais</button>
</div>
<div class="card" id="card-rede"><h2>Rede e internet</h2>
<p>Testa se <strong>este computador</strong> alcança a base do PDV (URL do caixa acima), com a latência.
Alcançar a base remota prova que há internet; base na mesma rede prova a rede local. </p>
<div id="rede-resultado" role="status">Ainda não testado.</div>
<button type="button" id="testar-rede">Testar rede e atualizar logs</button>
<p class="meta">O banco local do caixa atualiza no aplicativo ao testar a rede por lá (esta página de arquivo não acessa o banco do navegador do caixa); aqui o teste relê impressoras e logs locais e mostra o resultado.</p>
</div>
<div class="card" id="card-teste"><h2>Teste de impressão</h2>
<p>Imprime de verdade a página de teste no layout e na largura configurados acima, sem logar nem abrir turno.
Ela sai na <strong>impressora padrão do Windows</strong>: para testar a impressora escolhida acima, salve e feche
esta página (o script a torna padrão) ou escolha-a no diálogo de impressão. Confira alinhamento, corte e bordas.</p>
<div id="teste"></div>
<button type="button" id="imprimir">Imprimir página de teste</button>
</div>
<div class="card" id="card-logs"><h2>Logs deste computador</h2>
<p>Últimos eventos do caixa/instalador neste PC, carregados automaticamente ao abrir esta página
(<code>dados/logs/pdv-caixa.log</code>). Nenhuma senha é registrada.</p>
<pre id="logs" aria-live="polite">Carregando logs…</pre>
<p class="meta" id="logs-meta"></p>
<button type="button" id="atualizar-logs">Atualizar logs</button>
<button type="button" class="sec" id="exportar-logs">Exportar logs (.txt)</button>
</div>
<p class="rodape">Integração extra via Painel Master · © Edgar Meireles · GitHub ICCodeLib/-Map-OS---Painel-Extra</p>
</main>
<script src="impressoras.js"></script>
<script src="logs-locais.js"></script>
<script>
var padrao=__PADRAO_JSON__, arquivo=null, cfg=Object.assign({},padrao);
var $=function(id){return document.getElementById(id)};
function aviso(txt,ok){var a=$('aviso');a.textContent=txt;a.className=ok?'ok':'erro';a.style.display='block'}
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
function impressoraEscolhida(){ var s=$('impressora');
 if(s.value==='__manual') return $('impressora-manual').value.trim();
 return s.value; }
function montarImpressoras(selecionada){
 var lista=window.PDV_IMPRESSORAS||[], s=$('impressora'); s.innerHTML='';
 var o=document.createElement('option');o.value='';o.textContent='(padrão atual do Windows)';s.appendChild(o);
 lista.forEach(function(imp){ var nome=typeof imp==='string'?imp:(imp.nome||''); if(!nome)return;
  var op=document.createElement('option');op.value=nome;
  op.textContent=nome+((imp&&imp.padrao)?' (padrão do Windows)':'')+((imp&&imp.offline)?' — offline':'');
  s.appendChild(op); });
 if(selecionada&&!lista.some(function(i){return (typeof i==='string'?i:i.nome)===selecionada})){
  var oc=document.createElement('option');oc.value=selecionada;
  oc.textContent=selecionada+' (configurada; não detectada agora)';s.appendChild(oc); }
 var om=document.createElement('option');om.value='__manual';om.textContent='Outra impressora (digitar o nome exato)…';s.appendChild(om);
 s.value=selecionada||''; if(s.value!== (selecionada||'')) s.value='';
 $('impressora-manual').style.display=s.value==='__manual'?'block':'none';
 $('impressora-meta').textContent=lista.length
  ? lista.length+' impressora(s) detectada(s) neste PC'+(window.PDV_IMPRESSORAS_EM?' em '+window.PDV_IMPRESSORAS_EM:'')+'. Ao salvar e fechar, a escolhida vira a padrão do Windows.'
  : 'Nenhuma impressora detectada ainda: feche e abra pelo Configuracoes-Locais.bat (ele detecta antes de abrir) ou digite o nome exato em “Outra impressora”.';
}
function mostrarLogs(){
 var txt=(window.PDV_LOGS||'').replace(/\s+$/,'');
 $('logs').textContent=txt||'Nenhum log ainda neste computador. Abra o PDV-Caixa.exe uma vez (ou rode o Configuracoes-Locais.bat) e clique em Atualizar logs.';
 $('logs').scrollTop=$('logs').scrollHeight;
 $('logs-meta').textContent=txt?('Últimos eventos de dados/logs/pdv-caixa.log'+(window.PDV_LOGS_EM?' · lidos em '+window.PDV_LOGS_EM:'')):'';
}
function recarregarLocais(depois){
 // Rele impressoras.js/logs-locais.js gerados pelo script local.
 // Em file:// o navegador nao executa o .ps1: impressora nova so
 // aparece apos abrir pelo Configuracoes-Locais.bat (detecta antes).
 var pend=2, fim=function(){ if(--pend===0&&depois)depois(); };
 ['impressoras.js','logs-locais.js'].forEach(function(arq){
  var sc=document.createElement('script');sc.src=arq+'?t='+Date.now();
  sc.onload=fim;sc.onerror=fim;document.head.appendChild(sc); });
}
function estadoSilenciosa(){ var el=$('silenciosa-estado');
 el.textContent=$('silenciosa').checked
  ? 'Impressão sem confirmação: ATIVA (salve e feche para aplicar; vale na próxima abertura do caixa, na impressora padrão do Windows).'
  : 'Impressão sem confirmação: DESLIGADA — o navegador pode pedir confirmação.';
 $('ativar-silenciosa').textContent=$('silenciosa').checked?'Impressão sem confirmação ativa ✓ (reaplicar)':'Ativar impressão sem confirmação'; }
function preencher(){ $('url').value=cfg.url||'';$('nome').value=cfg.nome||'';
 montarImpressoras(cfg.impressora_padrao||'');
 $('largura').value=String(cfg.largura_bobina_mm||80);
 $('cache').value=cfg.cache_atualizacao_minutos||15;$('silenciosa').checked=!!cfg.impressao_silenciosa;
 $('automatica').checked=cfg.impressao_automatica!==false;$('iniciar').checked=!!cfg.iniciar_com_windows;
 $('atalho').checked=cfg.atalho_area_trabalho!==false;$('telacheia').checked=!!cfg.tela_cheia; estadoSilenciosa(); teste(); }
function coletar(){ cfg.url=$('url').value.trim();cfg.nome=$('nome').value.trim();
 cfg.impressora_padrao=impressoraEscolhida()||null;cfg.largura_bobina_mm=parseInt($('largura').value,10);
 cfg.cache_atualizacao_minutos=Math.max(1,Math.min(1440,parseInt($('cache').value,10)||15));
 cfg.impressao_silenciosa=$('silenciosa').checked;cfg.impressao_automatica=$('automatica').checked;
 cfg.iniciar_com_windows=$('iniciar').checked;cfg.atalho_area_trabalho=$('atalho').checked;
 cfg.tela_cheia=$('telacheia').checked;cfg.logs_pasta=cfg.logs_pasta||'dados/logs'; return cfg; }
function teste(){ var mm=parseInt($('largura').value,10)===58?58:80, t=$('teste');
 t.className='largura-'+mm; var agora=new Date().toLocaleString('pt-BR');
 var imp=impressoraEscolhida();
 t.innerHTML='<div class="c"><strong>TESTE DE IMPRESSÃO</strong><br>PDV Caixa — Painel Master<br>'
  +esc($('nome').value||'Terminal')+'<br>'+esc(agora)+'<br>Bobina '+mm+' mm'
  +(imp?'<br>Impressora: '+esc(imp):'')+'</div><div class="regua"></div>'
  +'<div class="linha"></div><table><tr><td>1x Produto de teste</td><td>R$ 10,00</td></tr>'
  +'<tr><td>2x Item de exemplo</td><td>R$ 5,00</td></tr><tr><td><strong>TOTAL</strong></td><td><strong>R$ 20,00</strong></td></tr></table>'
  +'<div class="linha"></div><div class="c">Pagamento: TESTE<br><div class="qr"></div>'
  +'QR de exemplo<br>Se leu até aqui sem corte,<br>a impressora está alinhada.<br><br>*** TESTE — SEM VALOR FISCAL ***</div>'; }
$('largura').addEventListener('change',teste);$('nome').addEventListener('input',teste);
$('silenciosa').addEventListener('change',estadoSilenciosa);
$('ativar-silenciosa').addEventListener('click',function(){ $('silenciosa').checked=true; coletar(); estadoSilenciosa();
 aviso('Impressão sem confirmação ativada: clique em Salvar e feche esta página para a impressora escolhida virar a padrão do Windows; o --kiosk-printing vale na próxima abertura do caixa.',true); });
$('impressora').addEventListener('change',function(){
 $('impressora-manual').style.display=this.value==='__manual'?'block':'none';
 if(this.value==='__manual')$('impressora-manual').focus(); teste(); });
$('impressora-manual').addEventListener('input',teste);
$('imprimir').addEventListener('click',function(){teste();aviso('Abrindo a impressão do teste na impressora padrão (bobina '+$('largura').value+' mm)…',true);window.print()});
$('abrir-caixa').addEventListener('click',function(){coletar();if(cfg.url)window.open(cfg.url,'_blank')});
$('atualizar-impressoras').addEventListener('click',function(){ var atual=impressoraEscolhida();
 recarregarLocais(function(){ montarImpressoras(atual); mostrarLogs(); teste();
  aviso('Impressoras e logs relidos dos arquivos locais. Impressora recém-instalada só aparece após abrir pelo Configuracoes-Locais.bat.',true); }); });
$('atualizar-logs').addEventListener('click',function(){
 recarregarLocais(function(){ mostrarLogs(); }); });
$('exportar-logs').addEventListener('click',function(){
 var txt=(window.PDV_LOGS||'').replace(/\s+$/,'');
 var cab='PDV Caixa — logs deste computador\r\nExportado em '+new Date().toLocaleString('pt-BR')
  +'\r\nTerminal: '+($('nome').value||cfg.nome||'')+'\r\nOrigem: dados/logs/pdv-caixa.log\r\n\r\n';
 var a=document.createElement('a');
 a.href=URL.createObjectURL(new Blob([cab+(txt||'(sem logs)')+'\r\n'],{type:'text/plain;charset=utf-8'}));
 var d=new Date(),p=function(n){return String(n).padStart(2,'0')};
 a.download='pdv-caixa-logs-'+d.getFullYear()+p(d.getMonth()+1)+p(d.getDate())+'-'+p(d.getHours())+p(d.getMinutes())+'.txt';
 a.click();setTimeout(function(){URL.revokeObjectURL(a.href)},2000); });
$('abrir').addEventListener('click',function(){
 if(!window.showOpenFilePicker){aviso('Este navegador não abre o arquivo direto: ajuste e use Salvar (baixa o pdv-caixa.json novo para substituir o da pasta dados).',false);return}
 showOpenFilePicker({types:[{description:'Configuração do PDV',accept:{'application/json':['.json']}}]})
 .then(function(h){arquivo=h[0];return arquivo.getFile()}).then(function(f){return f.text()})
 .then(function(txt){cfg=Object.assign({},padrao,JSON.parse(txt));preencher();aviso('Configuração atual carregada de '+arquivo.name+'.',true)})
 .catch(function(e){if(e&&e.name!=='AbortError')aviso('Não foi possível abrir o arquivo: '+e.message,false)});});
$('salvar').addEventListener('click',function(){ coletar();
 if(!/^https?:\/\//.test(cfg.url)){aviso('Informe a URL do caixa começando com http:// ou https://.',false);return}
 var txt=JSON.stringify(cfg,null,2)+'\n';
 if(arquivo&&arquivo.createWritable){ arquivo.createWritable().then(function(w){return w.write(txt).then(function(){return w.close()})})
  .then(function(){aviso('Configurações locais salvas em '+arquivo.name+'. Feche esta janela para aplicar atalhos/iniciar com Windows/impressora padrão.',true)})
  .catch(function(e){aviso('Falha ao salvar: '+e.message,false)}); return; }
 var a=document.createElement('a');a.href=URL.createObjectURL(new Blob([txt],{type:'application/json'}));
 a.download='pdv-caixa.json';a.click();setTimeout(function(){URL.revokeObjectURL(a.href)},2000);
 aviso('pdv-caixa.json baixado: substitua o arquivo da pasta dados por este e feche/reabra pelo Configuracoes-Locais.bat para aplicar.',true); });
function testarRede(){ coletar(); recarregarLocais(function(){ montarImpressoras(impressoraEscolhida()); mostrarLogs(); });
 var r=$('rede-resultado');
 var online=navigator.onLine?'online':'offline (sem rede neste computador)';
 var destino; try{ destino=new URL(cfg.url); }catch(e){ r.textContent='Aparelho: '+online+'. Informe a URL do caixa acima para testar a base.'; return; }
 r.textContent='Aparelho: '+online+'. Testando '+destino.host+'…';
 var t0=performance.now();
 // no-cors: a pagina local (file://) nao le a resposta, mas alcancar
 // o servidor ja prova rede/internet ate a base; latencia medida aqui.
 fetch(destino.origin+'/index.php/pdv_caixa/token',{mode:'no-cors',cache:'no-store'})
  .then(function(){ var ms=Math.round(performance.now()-t0);
    r.textContent='Aparelho: '+online+'. Base '+destino.host+': alcançou em '+ms+' ms (rede/internet OK até a base).'; })
  .catch(function(){ r.textContent='Aparelho: '+online+'. Base '+destino.host+': NÃO alcançou — confira cabo/Wi-Fi, internet e se a base está no ar.'; }); }
$('testar-rede').addEventListener('click',testarRede);
window.addEventListener('online',testarRede);window.addEventListener('offline',testarRede);
preencher(); mostrarLogs(); testarRede();
</script></body></html>
HTML;
        return str_replace('__PADRAO_JSON__', (string)$json, $html);
    }

    /**
     * Instalador do caixa para o terminal: ZIP limpo com só o
     * PDV-Caixa.exe solto + dados/ (pdv-caixa.json, instalar.ps1,
     * configuracoes-locais.html, Configuracoes-Locais.bat,
     * impressoras.js/logs-locais.js gerados no PC e logs/). Sem
     * nenhuma senha/credencial — só a URL de entrada direta/login
     * e, quando gerado logo após criar/renovar o terminal, o token
     * de identificação dele. Contrato: docs/INSTALADOR.md.
     */
    public function instalador()
    {
        $inst = $this->session->userdata('pm_pdv_instalador');
        $token = is_array($inst) ? (string)($inst['terminal_token'] ?? '') : '';
        $caixaNome = is_array($inst) ? (string)($inst['caixa_nome'] ?? '') : '';
        $terminalNome = is_array($inst) ? (string)($inst['terminal_nome'] ?? '') : '';
        // Download por caixa (v1.2.0): ?caixa_id= identifica o pacote
        // com o nome do caixa (resolvido via Painel, nunca do GET).
        $caixaId = (int)$this->input->get('caixa_id');
        if ($caixaId > 0) {
            $res = $this->painel('pdv/admin/terminais', 'GET', null,
                ['usuario_id' => $this->usuarioAtual()['usuario_id'],
                 'usuario_admin' => $this->usuarioAtual()['usuario_admin'] ? 1 : 0]);
            foreach ((array)($res['data']['caixas'] ?? []) as $cx) {
                if ((int)($cx['id'] ?? 0) === $caixaId) {
                    $caixaNome = trim((!empty($cx['numero']) ? $cx['numero'] . ' — ' : '') . (string)($cx['nome'] ?? ''));
                    $token = ''; $terminalNome = '';
                    break;
                }
            }
        }
        // Configuracoes locais do terminal: impressora padrao/
        // impressao silenciosa, frequencia do banco local e logs
        // locais vao no pacote (dados/pdv-caixa.json + parametros
        // na URL p/ o caixa gravar no aparelho). Sem senha/chave.
        $cfgLocal = [];
        $resCfg = $this->painel('pdv/admin/config', 'GET', null,
            ['usuario_id' => $this->usuarioAtual()['usuario_id'],
             'usuario_admin' => $this->usuarioAtual()['usuario_admin'] ? 1 : 0]);
        if ($resCfg['ok']) $cfgLocal = $this->mesclarConfigCentral((array)($resCfg['data']['config'] ?? []));
        $impressora = trim((string)($cfgLocal['impressora_padrao'] ?? ''));
        $silenciosa = !empty($cfgLocal['impressao_silenciosa']);
        $impAutomatica = !isset($cfgLocal['impressao_automatica']) || !empty($cfgLocal['impressao_automatica']);
        $iniciarWindows = !empty($cfgLocal['instalador_iniciar_windows']);
        $atalhoDesktop = !isset($cfgLocal['instalador_atalho_area_trabalho']) || !empty($cfgLocal['instalador_atalho_area_trabalho']);
        $telaCheiaInst = !empty($cfgLocal['instalador_tela_cheia']);
        $cacheMin = max(1, min(1440, (int)($cfgLocal['cache_atualizacao_minutos'] ?? 15)));
        $larguraBobina = in_array((int)($cfgLocal['comprovante_largura_mm'] ?? 80), [58, 80], true) ? (int)$cfgLocal['comprovante_largura_mm'] : 80;
        $paramsLocal = http_build_query(array_filter([
            // Marcador do aplicativo instalado (v1.6.17): splash de
            // abertura tambem no instalador generico, sem terminal.
            'pm_app' => '1',
            'terminal' => $token !== '' ? $token : null,
            'pm_impressora' => $impressora !== '' ? $impressora : null,
            'pm_impressao_silenciosa' => $silenciosa ? '1' : null,
            'pm_cache_minutos' => (string)$cacheMin,
        ]));
        $url = site_url('pdv_caixa') . ($paramsLocal !== '' ? '?' . $paramsLocal : '');
        $titulo = 'PDV Caixa' . ($caixaNome !== '' ? ' — ' . $caixaNome : '');
        // Pacote limpo (refeito): SO o PDV-Caixa.exe solto na pasta
        // instalada e a subpasta dados/ com o essencial —
        // pdv-caixa.json (URL do caixa/login + opcoes locais, sem
        // senha/chave), instalar.ps1 (aplica atalho/iniciar com
        // Windows/impressora padrao e detecta impressoras+logs),
        // configuracoes-locais.html (pagina local sem login),
        // Configuracoes-Locais.bat (detecta, abre a pagina, reaplica
        // ao fechar), impressoras.js/logs-locais.js (gerados pelo
        // script local no PC; vao vazios no pacote) e logs/.
        // Sem duplicatas (configuracao.json/pdv-local.json/.url/
        // .desktop/instalar.html/bats avulsos sairam). Contrato com
        // o .exe e com a tela de login: docs/INSTALADOR.md.
        $exeConfig = json_encode([
            'url' => $url,
            'login_url' => site_url('pdv_caixa'),
            'base_url' => base_url(),
            'nome' => $titulo,
            'caixa_nome' => $caixaNome ?: null,
            'terminal_nome' => $terminalNome ?: null,
            'terminal_vinculado' => $token !== '',
            'login' => 'ID/crachá (leitor), CPF ou e-mail + senha, na tela do PDV; este pacote não contém senha nem credencial',
            'tela_cheia' => $telaCheiaInst,
            'impressora_padrao' => $impressora !== '' ? $impressora : null,
            'impressao_silenciosa' => $silenciosa,
            'impressao_automatica' => $impAutomatica,
            'iniciar_com_windows' => $iniciarWindows,
            'atalho_area_trabalho' => $atalhoDesktop,
            'cache_atualizacao_minutos' => $cacheMin,
            'largura_bobina_mm' => $larguraBobina,
            'offline_ativo' => !isset($cfgLocal['offline_ativo']) || !empty($cfgLocal['offline_ativo']),
            // Impressão de etiquetas neste terminal (Gerenciador de
            // Impressões): opções da central que viram o
            // dados/pm-impressao.json inicial do PM-Impressao.exe.
            'impressao_etiquetas' => [
                'ativo' => !isset($cfgLocal['etiquetas_servidor_ativo']) || !empty($cfgLocal['etiquetas_servidor_ativo']),
                'porta' => max(1024, min(65535, (int)($cfgLocal['etiquetas_porta'] ?? 17890))),
                'situacao_padrao' => (string)($cfgLocal['etiquetas_situacao_padrao'] ?? 'produto_preco'),
                'perfil_padrao' => (string)($cfgLocal['etiquetas_perfil_padrao'] ?? 'argox_80'),
                'colunas' => max(1, min(3, (int)($cfgLocal['etiquetas_colunas'] ?? 2))),
                'impressora' => trim((string)($cfgLocal['etiquetas_impressora'] ?? '')) ?: null,
            ],
            'logs_pasta' => 'dados/logs',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $exeFile = FCPATH . 'assets/instalador/PDV-Caixa.exe';
        if (!is_file($exeFile)) {
            show_error('PDV-Caixa.exe não encontrado no servidor (assets/instalador). Reimplante o módulo PDV.', 500);
        }
        // Script local: sem admin, tudo no perfil do usuario.
        // -SomenteDetectar: so grava impressoras.js + logs-locais.js
        // (a pagina local le os dois em file:// via <script src>).
        // Sem o parametro: aplica atalho/iniciar com Windows/
        // impressora padrao do pdv-caixa.json, registra no log e
        // atualiza os dois arquivos gerados.
        $ps1Linhas = [
            '# PDV Caixa - opcoes locais, impressoras e logs (Painel Master, Edgar Meireles)',
            'param([switch]$SomenteDetectar)',
            "\$ErrorActionPreference='SilentlyContinue'",
            "\$dados=Split-Path -Parent \$MyInvocation.MyCommand.Path; \$raiz=Split-Path -Parent \$dados",
            "\$exe=Join-Path \$raiz 'PDV-Caixa.exe'",
            "\$logs=Join-Path \$dados 'logs'; New-Item -ItemType Directory -Force \$logs | Out-Null",
            'function JsonTexto($v){ return (ConvertTo-Json -InputObject ([string]$v) -Compress) }',
            'function GravarLocais {',
            '  $imps=@(); try { $imps=@(Get-CimInstance Win32_Printer | Sort-Object Name) } catch {}',
            '  if(-not $imps){ try { $imps=@(Get-Printer | ForEach-Object { [pscustomobject]@{Name=$_.Name;Default=$false;WorkOffline=$false} }) } catch {} }',
            '  $itens=@($imps | ForEach-Object { \'{"nome":\'+(JsonTexto $_.Name)+\' ,"padrao":\'+$(if($_.Default){\'true\'}else{\'false\'})+\',"offline":\'+$(if($_.WorkOffline){\'true\'}else{\'false\'})+\'}\' })',
            '  $agora=Get-Date -Format \'dd/MM/yyyy HH:mm:ss\'',
            '  Set-Content (Join-Path $dados \'impressoras.js\') (\'window.PDV_IMPRESSORAS=[\'+($itens -join \',\')+\'];window.PDV_IMPRESSORAS_EM=\'+(JsonTexto $agora)+\' ;\') -Encoding UTF8',
            '  $linhas=@(); $arq=Join-Path $logs \'pdv-caixa.log\'',
            '  if(Test-Path $arq){ $linhas=@(Get-Content $arq -Tail 200) }',
            '  if($linhas.Count -lt 200){ $antigo=Join-Path $logs \'pdv-caixa.1.log\'; if(Test-Path $antigo){ $linhas=@(Get-Content $antigo -Tail (200-$linhas.Count))+$linhas } }',
            '  Set-Content (Join-Path $dados \'logs-locais.js\') (\'window.PDV_LOGS=\'+(JsonTexto ($linhas -join "`r`n"))+\';window.PDV_LOGS_EM=\'+(JsonTexto $agora)+\' ;\') -Encoding UTF8',
            '}',
            'if($SomenteDetectar){ GravarLocais; exit 0 }',
            "\$cfg=Get-Content (Join-Path \$dados 'pdv-caixa.json') -Raw | ConvertFrom-Json",
            'function Atalho($destino){ $s=(New-Object -ComObject WScript.Shell).CreateShortcut($destino); $s.TargetPath=$exe; $s.WorkingDirectory=$raiz; $s.IconLocation=$exe; $s.Description=\'PDV Caixa\'; $s.Save() }',
            "\$atalho=Join-Path ([Environment]::GetFolderPath('Desktop')) 'PDV Caixa.lnk'",
            'if($cfg.atalho_area_trabalho){ Atalho $atalho } elseif(Test-Path $atalho){ Remove-Item $atalho -Force }',
            "\$startup=Join-Path ([Environment]::GetFolderPath('Startup')) 'PDV Caixa.lnk'",
            'if($cfg.iniciar_com_windows){ Atalho $startup } elseif(Test-Path $startup){ Remove-Item $startup -Force }',
            'if($cfg.impressora_padrao){ $imp=Get-CimInstance Win32_Printer -Filter ("Name=\'"+($cfg.impressora_padrao -replace "\'","\'\'")+"\'"); if($imp){ Invoke-CimMethod -InputObject $imp -MethodName SetDefaultPrinter | Out-Null } }',
            'Add-Content (Join-Path $logs \'pdv-caixa.log\') ((Get-Date -Format \'yyyy-MM-dd HH:mm:ss\')+\' opcoes locais aplicadas (atalho/iniciar com Windows/impressora padrao)\') -Encoding UTF8',
            'Set-Content (Join-Path $dados \'.instalado\') (Get-Date -Format o)',
            'GravarLocais',
        ];
        $ps1 = implode("\r\n", $ps1Linhas) . "\r\n";
        $tmp = tempnam(sys_get_temp_dir(), 'pdv_inst_');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            show_error('Não foi possível gerar o instalador (ZipArchive).', 500);
        }
        $zip->addFile($exeFile, 'PDV-Caixa.exe');
        $zip->addFromString('dados/pdv-caixa.json', $exeConfig);
        $zip->addFromString('dados/instalar.ps1', $ps1);
        $zip->addFromString('dados/configuracoes-locais.html',
            $this->configuracoesLocaisHtml(json_decode($exeConfig, true) ?: []));
        // Gerados pelo script local no PC (detecta antes de abrir);
        // no pacote vao vazios para a pagina abrir mesmo sem rodar.
        $zip->addFromString('dados/impressoras.js', "window.PDV_IMPRESSORAS=[];\r\n");
        $zip->addFromString('dados/logs-locais.js', "window.PDV_LOGS=\"\";\r\n");
        $zip->addEmptyDir('dados/logs');
        // Configuracoes locais: o .exe serve a pagina em 127.0.0.1
        // (--configuracoes) com impressoras do Windows, teste real,
        // diagnostico e LOGS carregados automaticamente ao abrir
        // (atualizar/exportar). O .html fica como reserva sem .exe.
        $zip->addFromString('dados/Configuracoes-Locais.bat',
            "@echo off\r\nrem PDV Caixa - configuracoes locais sem login (Painel Master)\r\n"
            . "cd /d %~dp0\r\n"
            . "\"%~dp0..\\PDV-Caixa.exe\" --configuracoes\r\n");
        $zip->addFromString('dados/Teste-Impressao.bat',
            "@echo off\r\nrem PDV Caixa - teste de impressao na impressora escolhida\r\n"
            . "\"%~dp0..\\PDV-Caixa.exe\" --teste-impressao\r\npause\r\n");
        $zip->addFromString('dados/Limpar-Fila-Impressao.bat',
            "@echo off\r\nrem PDV Caixa - excluir fila de impressao pendente (impressora do caixa/padrao)\r\n"
            . "\"%~dp0..\\PDV-Caixa.exe\" --limpar-fila\r\npause\r\n");
        $zip->addFromString('dados/Desinstalar-PDV.bat',
            "@echo off\r\nrem PDV Caixa - desinstalar deste computador (abre Manutencao/desinstalar;\r\nrem remove atalhos, iniciar com Windows e impressora padrao forcada,\r\nrem com opcao de preservar fila offline/logs; sem admin)\r\n"
            . "\"%~dp0..\\PDV-Caixa.exe\" --desinstalar\r\n");
        // Gerenciador de Impressões (etiquetas sem confirmação):
        // app da bandeja + configuração inicial deste terminal,
        // quando ativo na central e o .exe está implantado.
        $etqCfg = json_decode($exeConfig, true)['impressao_etiquetas'] ?? [];
        $exeImpressao = FCPATH . 'assets/instalador/PM-Impressao.exe';
        if (!empty($etqCfg['ativo']) && is_file($exeImpressao)) {
            $zip->addFile($exeImpressao, 'PM-Impressao.exe');
            $situacaoEtq = (string)($etqCfg['situacao_padrao'] ?? 'produto_preco');
            $pmImpressao = [
                'terminal_nome' => $terminalNome !== '' ? $terminalNome : $caixaNome,
                'porta' => (int)($etqCfg['porta'] ?? 17890),
                'situacoes' => [
                    $situacaoEtq => [
                        'impressora' => (string)($etqCfg['impressora'] ?? ''),
                        'perfil' => (string)($etqCfg['perfil_padrao'] ?? 'argox_80'),
                        'colunas' => (int)($etqCfg['colunas'] ?? 2),
                        'copias' => 1,
                    ],
                    'padrao' => [
                        'impressora' => (string)($etqCfg['impressora'] ?? ''),
                        'perfil' => (string)($etqCfg['perfil_padrao'] ?? 'argox_80'),
                        'colunas' => (int)($etqCfg['colunas'] ?? 2),
                        'copias' => 1,
                    ],
                ],
            ];
            $zip->addFromString('dados/pm-impressao.json',
                json_encode($pmImpressao, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $zip->addFromString('dados/Gerenciador-Impressoes.bat',
                "@echo off\r\nrem Gerenciador de Impressoes - bandeja do Windows (etiquetas sem confirmacao)\r\n"
                . "start \"\" \"%~dp0..\\PM-Impressao.exe\"\r\n");
            $zip->addFromString('dados/Configuracoes-Impressao.bat',
                "@echo off\r\nrem Impressora de etiquetas por situacao, teste e fila\r\n"
                . "\"%~dp0..\\PM-Impressao.exe\" --configuracoes\r\n");
        }
        $zip->addFromString('dados/Diagnostico.bat',
            "@echo off\r\nrem PDV Caixa - diagnostico de rede/internet/impressoras/logs\r\n"
            . "\"%~dp0..\\PDV-Caixa.exe\" --diagnostico\r\npause\r\n");
        $zip->close();
        $nomeArquivo = 'instalador-caixa' . ($terminalNome !== '' ? '-' . preg_replace('/[^A-Za-z0-9]+/', '-', $terminalNome) : '') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        unlink($tmp);
        exit;
    }

    // ------------------------------------------------------------------
    // PDV offline (v1.1.0): cache, fila de sincronização e conflitos.
    // O navegador nunca fala direto com o Painel: proxia por aqui, com
    // o usuário da sessão (operador original vai dentro de cada
    // operação da fila; usuario_admin é sempre o da sessão).
    // ------------------------------------------------------------------

    public function ajax_cache()
    {
        // v1.6.31: pdv/cache pagina produtos+clientes na APIv2 (ate
        // 2.000+2.000, 100/pagina = ate 40 chamadas no Painel): com o
        // timeout padrao de 30s base grande NUNCA baixava o banco
        // offline (e a tela engolia o erro). Timeout proprio de 120s;
        // erro volta com HTTP/codigo p/ a barra mostrar a causa exata.
        $u = $this->usuarioAtual();
        $query = ['usuario_id' => $u['usuario_id']];
        $token = (string)$this->session->userdata('pm_pdv_terminal_token');
        if ($token !== '') $query['terminal_token'] = $token;
        $this->output->set_header('Cache-Control: no-store');
        $res = $this->painel('pdv/cache', 'GET', null, $query, 120);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                'code' => $res['code'] ?? '', 'status' => (int)($res['status'] ?? 0)]);
        }
        $cache = (array)$res['data'];
        if (!isset($cache['produtos']) || !is_array($cache['produtos'])
            || !isset($cache['clientes']) || !is_array($cache['clientes'])) {
            return $this->jsonOut(['ok' => false, 'code' => 'CACHE_INCOMPLETO',
                'error' => 'Painel respondeu o cache sem as listas de produtos/clientes (Core desatualizado?). Atualize o Core e reimplante o PDV.']);
        }
        $cache['config'] = $this->mesclarConfigCentral((array)($cache['config'] ?? []));
        $cache['totais'] = ['produtos' => count($cache['produtos']),
            'clientes' => count($cache['clientes'])];
        return $this->jsonOut(['ok' => true, 'data' => $cache]);
    }

    public function ajax_sync()
    {
        $p = $this->payload();
        $operacoes = is_array($p['operacoes'] ?? null) ? array_slice($p['operacoes'], 0, 100) : [];
        return $this->repassar('pdv/sync', 'POST', [
            'operacoes' => $operacoes,
            'dispositivo' => mb_substr((string)($p['dispositivo'] ?? ''), 0, 160),
            'terminal_id' => isset($p['terminal_id']) && (int)$p['terminal_id'] > 0 ? (int)$p['terminal_id'] : null,
            'caixa_id' => isset($p['caixa_id']) && (int)$p['caixa_id'] > 0 ? (int)$p['caixa_id'] : null,
        ]);
    }

    public function ajax_sync_conflitos()
    {
        $u = $this->usuarioAtual();
        return $this->repassar('pdv/sync/conflitos', 'GET', null, [
            'usuario_admin' => $u['usuario_admin'] ? 1 : 0,
            'estado' => trim((string)$this->input->get('estado')) ?: 'conflito',
        ]);
    }

    public function ajax_sync_resolver()
    {
        $p = $this->payload();
        $ajustes = is_array($p['ajustes'] ?? null) ? $p['ajustes'] : [];
        foreach (['cliente_id' => 'Cliente (id, ajuste)', 'turno_id' => 'Turno (id, ajuste)'] as $chave => $rotulo) {
            if (isset($ajustes[$chave])) {
                $idAjuste = $this->inteiroNaoNegativo($ajustes[$chave]);
                if ($idAjuste === null || $idAjuste <= 0) {
                    return $this->erroValor($rotulo, 'informe só números inteiros a partir de 1');
                }
                $ajustes[$chave] = $idAjuste;
            }
        }
        if (isset($ajustes['desconto_total_centavos'])) {
            $descAjuste = $this->inteiroNaoNegativo($ajustes['desconto_total_centavos']);
            if ($descAjuste === null) return $this->erroValor('Desconto geral (ajuste)');
            $ajustes['desconto_total_centavos'] = $descAjuste;
        }
        return $this->repassar('pdv/sync/resolver', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'uuid' => trim((string)($p['uuid'] ?? '')),
            'acao' => (string)($p['acao'] ?? ''),
            'ajustes' => $ajustes,
            'motivo' => mb_substr(trim((string)($p['motivo'] ?? '')), 0, 255),
        ]);
    }

    public function ajax_sync_relatorio()
    {
        $u = $this->usuarioAtual();
        return $this->repassar('pdv/sync/relatorio', 'GET', null, [
            'usuario_admin' => $u['usuario_admin'] ? 1 : 0,
            'inicio' => trim((string)$this->input->get('inicio')),
            'fim' => trim((string)$this->input->get('fim')),
            'terminal_id' => (int)$this->input->get('terminal_id'),
        ]);
    }

    /**
     * Service worker do caixa direto (v1.1.0): servido por rota da
     * base p/ o escopo ser pdv/ (controla pdv/caixa). O arquivo
     * assets/js/pm_pdv_sw.js é o modelo; as URLs da instalação são
     * injetadas aqui. Sem dado/credencial no script. CSP da base:
     * worker-src cai em script-src 'self' — mesma origem, liberado.
     */
    public function sw()
    {
        $arquivo = FCPATH . 'assets/js/pm_pdv_sw.js';
        $js = is_file($arquivo) ? (string)file_get_contents($arquivo) : '';
        if ($js === '') {
            $js = "self.addEventListener('fetch',function(){});";
        }
        $js = str_replace(
            ['__PM_PDV_VERSAO__', '__PM_PDV_CAIXA_URL__', '__PM_PDV_JS_URL__', '__PM_PDV_CSS_URL__'],
            [self::MODULO_VERSAO, site_url('pdv/caixa'),
             base_url('assets/js/pm_pdv.js?v=3230'), base_url('assets/css/pm_pdv.css?v=3230')],
            $js);
        if (!headers_sent()) {
            header('Service-Worker-Allowed: ' . site_url('pdv/'));
            header('Cache-Control: no-cache');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_output($js);
    }

    // ------------------------------------------------------------------
    // Comunicação caixa ↔ TV/administrador (v1.4.0, docs/COMUNICACAO.md)
    // Contrato do Core (chave do módulo PDV, gravada no deploy):
    //   POST comunicacao/chamar    {caixa_id?,terminal_id?,caixa_nome?,
    //     terminal_nome?,usuario_id,usuario_nome,motivo?}
    //     -> {mensagem:{id,tipo:'chamada_caixa',origem,destino_tipo,
    //         expira_em,...}, aviso?} (anti-spam <10s: devolve a ativa
    //         com aviso)
    //   GET  comunicacao/pendentes?contexto=pdv&caixa_id=&terminal_id=
    //     -> {mensagens:[{id,tipo:'mensagem_admin',titulo,texto,
    //         remetente_nome,duracao_segundos,expira_em,criado_em}]}
    //   POST comunicacao/acao      {mensagem_id,
    //     acao:'confirmada'|'recusada'|'fechada',contexto:'pdv',
    //     caixa_id?,terminal_id?,usuario_id,usuario_nome}
    // usuario_id/usuario_nome vão SEMPRE da sessão (painel() sobrescreve
    // o corpo do navegador). Permissão: pmPdvCaixa, a mesma do caixa.
    // ------------------------------------------------------------------

    /** Id positivo do payload ou null (campo opcional do contrato). */
    private function idOpcional(array $p, string $chave): ?int
    {
        return isset($p[$chave]) && (int)$p[$chave] > 0 ? (int)$p[$chave] : null;
    }

    /** Chamada do caixa (botão Chamar/tecla configurável, F12 padrão): repassa ao Painel. */
    public function ajax_chamar()
    {
        $p = $this->payload();
        return $this->repassar('comunicacao/chamar', 'POST', [
            'caixa_id' => $this->idOpcional($p, 'caixa_id'),
            'terminal_id' => $this->idOpcional($p, 'terminal_id'),
            'caixa_nome' => mb_substr(trim((string)($p['caixa_nome'] ?? '')), 0, 120),
            'terminal_nome' => mb_substr(trim((string)($p['terminal_nome'] ?? '')), 0, 120),
            'motivo' => mb_substr(trim((string)($p['motivo'] ?? '')), 0, 255),
            // Duas situações: cliente (tela educada na TV de chamada)
            // x supervisor (discreta, destino próprio) + emergência.
            'situacao' => in_array(($p['situacao'] ?? ''), ['cliente', 'supervisor'], true)
                ? $p['situacao'] : null,
            'categoria_solicitacao' => in_array(($p['categoria_solicitacao'] ?? ''),
                ['troco', 'sangria', 'ajuda', 'gerente', 'cliente_situacao', 'emergencia', 'outro'], true)
                ? $p['categoria_solicitacao'] : null,
            'cliente_id' => $this->idOpcional($p, 'cliente_id'),
            'cliente_nome' => mb_substr(trim((string)($p['cliente_nome'] ?? '')), 0, 180),
            'os_id' => $this->idOpcional($p, 'os_id'),
            'emergencia' => !empty($p['emergencia']),
            'caixa_numero' => mb_substr(trim((string)($p['caixa_numero'] ?? '')), 0, 20),
            'turno_id' => $this->idOpcional($p, 'turno_id'),
            'malote_numero' => mb_substr(trim((string)($p['malote_numero'] ?? '')), 0, 60) ?: null,
        ]);
    }

    /**
     * Mensagens do administrador pendentes p/ este caixa (banner).
     * Polling silencioso: backend ainda sem comunicacao/* (404) ou
     * Painel inacessível devolve lista vazia com `indisponivel`, nunca
     * erro na tela do caixa (mesmo padrão de ajax_tv_terminal).
     */
    public function ajax_mensagens()
    {
        $query = ['contexto' => 'pdv'];
        // Retaguarda: fila do supervisor (solicitações de qualquer
        // caixa, mesmo com destino só-TV) junto das pendentes.
        if ((int)$this->input->get('fila_supervisor') === 1) {
            $query['fila_supervisor'] = 1;
        }
        $caixaId = (int)$this->input->get('caixa_id');
        $terminalId = (int)$this->input->get('terminal_id');
        if ($caixaId > 0) $query['caixa_id'] = $caixaId;
        if ($terminalId > 0) $query['terminal_id'] = $terminalId;
        $res = $this->painel('comunicacao/pendentes', 'GET', null, $query);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => true, 'data' => [
                'mensagens' => [], 'indisponivel' => true, 'erro' => $res['error'],
            ]]);
        }
        $d = (array)$res['data'];
        return $this->jsonOut(['ok' => true, 'data' => [
            'mensagens' => is_array($d['mensagens'] ?? null) ? $d['mensagens'] : [],
        ]]);
    }

    /** Diagnóstico de entrega das chamadas (Retaguarda): destino
     * resolvido, TVs online/offline, som/voz e última chamada com
     * estado/motivo — via Painel (comunicacao/diagnostico). */
    public function ajax_diagnostico_comunicacao()
    {
        return $this->repassar('comunicacao/diagnostico', 'GET', null,
            $this->usuarioAtual());
    }

    /**
     * Mensagens e chamadas na Retaguarda (só pmPdvAdmin na rota; o
     * Painel confere a permissão de novo): histórico completo
     * (chamadas do caixa cliente/supervisor/emergência + mensagens
     * do administrador, com entregas/confirmações), destinos p/
     * enviar e envio de mensagem aos caixas. Antes a Retaguarda só
     * lia comunicacao/pendentes sem caixa — chamada de supervisor
     * (destino TV) nunca aparecia e histórico/envio eram exclusivos
     * da chave da TV no Core.
     */
    public function ajax_mensagens_historico()
    {
        return $this->repassar('comunicacao/historico', 'GET', null, [
            'limite' => 50,
            'usuario_id' => $this->usuarioAtual()['usuario_id'],
            'retaguarda_admin' => 1,
        ]);
    }

    public function ajax_mensagens_destinos()
    {
        return $this->repassar('comunicacao/destinos', 'GET', null, [
            'usuario_id' => $this->usuarioAtual()['usuario_id'],
            'retaguarda_admin' => 1,
        ]);
    }

    public function ajax_mensagem_enviar()
    {
        $p = $this->payload();
        $texto = mb_substr(trim((string)($p['texto'] ?? '')), 0, 1000);
        if ($texto === '') {
            return $this->jsonOut(['ok' => false, 'error' => 'Informe o texto da mensagem.']);
        }
        $destino = (string)($p['destino'] ?? 'grupo_pdv');
        $destinoTipo = 'grupo_pdv'; $destinoId = null;
        if ($destino === 'todos' || $destino === 'todos_tv') {
            $destinoTipo = $destino;
        } elseif (preg_match('/^(caixa|terminal):(\d+)$/', $destino, $m)) {
            $destinoTipo = $m[1]; $destinoId = (int)$m[2];
        } elseif ($destino !== 'grupo_pdv') {
            return $this->jsonOut(['ok' => false, 'error' => 'Destino inválido.']);
        }
        return $this->repassar('comunicacao/mensagem', 'POST', [
            'titulo' => mb_substr(trim((string)($p['titulo'] ?? '')), 0, 180) ?: null,
            'texto' => $texto,
            'destino_tipo' => $destinoTipo,
            'destino_id' => $destinoId,
            'retaguarda_admin' => true,
        ]);
    }

    /** Confirmar ciência de chamada/mensagem na Retaguarda. */
    public function ajax_mensagem_confirmar()
    {
        $p = $this->payload();
        if ((int)($p['mensagem_id'] ?? 0) <= 0) {
            return $this->jsonOut(['ok' => false, 'error' => 'Mensagem inválida.']);
        }
        return $this->repassar('comunicacao/acao', 'POST', [
            'mensagem_id' => (int)$p['mensagem_id'],
            'acao' => 'confirmada',
            'contexto' => 'pdv',
            'retaguarda_admin' => true,
        ]);
    }

    /** Confirmar/Recusar/Fechar mensagem do banner, com o usuário logado. */
    public function ajax_mensagem_acao()
    {
        $p = $this->payload();
        $acao = in_array(($p['acao'] ?? ''), ['confirmada', 'recusada', 'fechada'], true) ? $p['acao'] : '';
        if ($acao === '' || (int)($p['mensagem_id'] ?? 0) <= 0) {
            return $this->jsonOut(['ok' => false, 'error' => 'Ação de mensagem inválida.']);
        }
        return $this->repassar('comunicacao/acao', 'POST', [
            'mensagem_id' => (int)$p['mensagem_id'],
            'acao' => $acao,
            'contexto' => 'pdv',
            'caixa_id' => $this->idOpcional($p, 'caixa_id'),
            'terminal_id' => $this->idOpcional($p, 'terminal_id'),
        ]);
    }

    /**
     * QR do comprovante (v1.6.6): PNG gerado na base com mpdf/qrcode
     * (mesmo padrão da TV Corporativa), só p/ os formatos documentados
     * PMOS1:os=<id>;base=<host> e PMVENDA1:venda=<id>;base=<host> com
     * o host DESTA base — não é gerador genérico. Sem biblioteca,
     * devolve erro JSON e o caixa imprime o código em texto.
     */
    public function ajax_qr_comprovante()
    {
        $p = $this->payload();
        $texto = trim((string)($p['texto'] ?? ''));
        $host = (string)parse_url(base_url(), PHP_URL_HOST);
        $porta = parse_url(base_url(), PHP_URL_PORT);
        if ($porta) $host .= ':' . $porta;
        $valido = (bool)preg_match('/^(PMOS1:os=\d+|PMVENDA1:venda=\d+)(;base=[^;\s]+)?$/', $texto);
        if ($valido && preg_match('/;base=([^;\s]+)$/', $texto, $m)) {
            $valido = strcasecmp($m[1], $host) === 0;
        }
        if (!$valido) {
            return $this->jsonOut(['ok' => false,
                'error' => 'QR do comprovante só é gerado para venda/OS desta base (PMOS1/PMVENDA1).'], 200);
        }
        if (!class_exists('Mpdf\\QrCode\\QrCode') || !class_exists('Mpdf\\QrCode\\Output\\Png')) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Biblioteca de QR (mpdf/qrcode) não encontrada nesta base; o comprovante sai com o código em texto.'], 200);
        }
        try {
            $png = (new Mpdf\QrCode\Output\Png())->output(
                new Mpdf\QrCode\QrCode($texto, 'M'), 320, [255, 255, 255], [0, 0, 0], 9);
        } catch (Throwable $e) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Falha ao gerar o QR: ' . $e->getMessage()], 200);
        }
        return $this->output->set_status_header(200)
            ->set_content_type('image/png')
            ->set_header('X-CSRF-Hash: ' . $this->security->get_csrf_hash())
            ->set_output($png);
    }


    // ------------------------------------------------------------------
    // Essenciais: suspender/orçamento, consultar/devolver, vale, Pix,
    // leitura X, balança e exportar (tudo via Painel).
    // ------------------------------------------------------------------

    public function ajax_suspender()
    {
        return $this->repassar('pdv/suspender', 'POST', $this->payload());
    }

    public function ajax_suspensas()
    {
        $query = [];
        $tipo = trim((string)$this->input->get('tipo'));
        if ($tipo !== '') $query['tipo'] = $tipo;
        return $this->repassar('pdv/suspensas', 'GET', null, $query);
    }

    public function ajax_recuperar_suspensa()
    {
        return $this->repassar('pdv/suspensa/recuperar', 'POST', $this->payload());
    }

    public function ajax_excluir_suspensa()
    {
        return $this->repassar('pdv/suspensa/excluir', 'POST', $this->payload());
    }

    public function ajax_consultar_venda()
    {
        $p = $this->payload();
        $query = [];
        if (!empty($p['busca'])) $query['busca'] = (string)$p['busca'];
        return $this->repassar('pdv/venda/consultar', 'GET', null, $query);
    }

    public function ajax_devolver()
    {
        return $this->repassar('pdv/venda/devolver', 'POST', $this->payload());
    }

    public function ajax_vale()
    {
        $p = $this->payload();
        return $this->repassar('pdv/vale/consultar', 'GET', null,
            ['codigo' => (string)($p['codigo'] ?? '')]);
    }

    /** Pix: acao qr|confirmar|status|cancelar (confirmação manual). */
    public function ajax_pix()
    {
        $p = $this->payload();
        $acao = (string)($p['acao'] ?? 'qr');
        if (!in_array($acao, ['qr', 'confirmar', 'status', 'cancelar'], true)) {
            return $this->jsonOut(['ok' => false, 'error' => 'Ação Pix inválida.']);
        }
        unset($p['acao']);
        return $this->repassar('pdv/pix/' . $acao, 'POST', $p);
    }

    /** QR do Pix (BR Code gerado pelo Painel; imagem pela base). */
    public function ajax_qr_pix()
    {
        $p = $this->payload();
        $texto = trim((string)($p['texto'] ?? ''));
        if (!preg_match('/^000201[0-9A-Za-z .\/@_+\-]{20,600}$/', $texto)
            || strpos($texto, 'br.gov.bcb.pix') === false) {
            return $this->jsonOut(['ok' => false,
                'error' => 'QR Pix só é gerado para o copia-e-cola criado pelo Painel.'], 200);
        }
        if (!class_exists('Mpdf\\QrCode\\QrCode') || !class_exists('Mpdf\\QrCode\\Output\\Png')) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Biblioteca de QR não encontrada nesta base; use o copia-e-cola.'], 200);
        }
        try {
            $png = (new Mpdf\QrCode\Output\Png())->output(
                new Mpdf\QrCode\QrCode($texto, 'M'), 360, [255, 255, 255], [0, 0, 0], 9);
        } catch (Throwable $e) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Falha ao gerar o QR Pix: ' . $e->getMessage()], 200);
        }
        return $this->output->set_status_header(200)
            ->set_content_type('image/png')
            ->set_header('X-CSRF-Hash: ' . $this->security->get_csrf_hash())
            ->set_output($png);
    }

    public function ajax_leitura_x()
    {
        return $this->repassar('pdv/leitura_x', 'GET');
    }

    public function ajax_balanca()
    {
        $p = $this->payload();
        return $this->repassar('pdv/balanca', 'GET', null,
            ['codigo' => (string)($p['codigo'] ?? '')]);
    }

    /** Exportar vendas (CSV/XLS) — download direto. */
    public function ajax_exportar()
    {
        $query = ['formato' => (string)($this->input->get('formato') ?: 'csv')];
        foreach (['inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $query[$k] = $v;
        }
        $r = $this->painel('pdv/exportar', 'GET', null, $query);
        if (empty($r['ok'])) {
            return $this->jsonOut(['ok' => false,
                'error' => $r['error'] ?? 'Falha ao exportar.']);
        }
        $d = (array)$r['data'];
        return $this->output
            ->set_content_type((string)($d['mime'] ?? 'text/csv; charset=utf-8'))
            ->set_header('Content-Disposition: attachment; filename="'
                . basename((string)($d['nome_arquivo'] ?? 'pdv-vendas.csv')) . '"')
            ->set_output((string)($d['conteudo'] ?? ''));
    }

    public function ajax_salvar_config()
    {
        $p = $this->payload();
        foreach (['desconto_max_pct', 'desconto_maximo_percentual'] as $chave) {
            if (isset($p[$chave])) {
                $v = $p[$chave];
                if ((!is_int($v) && !is_float($v)) || !is_finite((float)$v) || $v < 0 || $v > 100) {
                    return $this->erroValor('Desconto máximo (%)', 'informe só números entre 0 e 100');
                }
            }
        }
        $inteirosCfg = [
            'fiado_prazo_dias' => ['Prazo do fiado (dias)', 0, 3650],
            'comprovante_largura_mm' => ['Largura do papel (mm)', 1, 1000],
            'protetor_minutos' => ['Protetor de tela (minutos)', 1, 240],
        ];
        foreach ($inteirosCfg as $chave => $regra) {
            if (isset($p[$chave])) {
                $v = $this->inteiroNaoNegativo($p[$chave]);
                if ($v === null || $v < $regra[1] || $v > $regra[2]) {
                    return $this->erroValor($regra[0],
                        'informe só números inteiros entre ' . $regra[1] . ' e ' . $regra[2]);
                }
                $p[$chave] = $v;
            }
        }
        if (isset($p['consumidor_final_cliente_id']) && $p['consumidor_final_cliente_id'] !== null) {
            $idPadrao = $this->inteiroNaoNegativo($p['consumidor_final_cliente_id']);
            if ($idPadrao === null || $idPadrao <= 0) {
                return $this->erroValor('Cliente padrão (id na base)',
                    'informe só números inteiros a partir de 1, ou vazio');
            }
            $p['consumidor_final_cliente_id'] = $idPadrao;
        }
        return $this->repassar('pdv/admin/config', 'POST', $p);
    }
}
