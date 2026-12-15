<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Entregas — Módulo Entregas e Delivery v1.0.2 (MIT)
 * Menu: Extras -> Entregas e Delivery (rota "entregas", sem prefixo)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo
 * transita pelo Painel Master (index.php?api=modulos&route=entregas/...)
 * com a chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-entregas_painel.json; a chave nunca vai
 * ao navegador). Kanban do dia, entregas de venda/OS/PDV/avulsa,
 * entregadores, rota do dia, comprovante (código/quem recebeu/foto),
 * acerto por entregador/dia e relatórios — regras todas no backend
 * do Painel (rotas entregas/*; contrato em docs/FLUXOS.md).
 */
class Entregas extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.2';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'entregas';
        $file = APPPATH . 'cache/pm_mapos-entregas_painel.json';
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
            'usuario_admin' => $id === 1 || $permissao === 1,
        ];
    }

    /**
     * Chama a API de módulos do Painel (server-side, chave nunca vai
     * ao navegador). Usuário sempre da sessão da base; permissão
     * (pmEntregas opera; pmEntregasAdmin cadastra entregador, fecha
     * acerto, vê relatórios e regera código) é reconferida pelo Painel no
     * banco da base. Erro mostra a URL chamada (sem a chave).
     */
    /** Ponte módulo->Painel: helper único do Core (HMAC, sessão vence). */
    private function painel(string $route, string $method = 'GET', ?array $body = null, array $query = []): array
    {
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) {
            $admin = !empty($this->usuarioAtual()['usuario_admin']);
            return ['ok' => false, 'error' => $admin
                ? 'Helper do Painel não implantado nesta base. Reimplante o módulo pelo Painel Master.'
                : 'Serviço indisponível agora. Tente de novo; se repetir, avise o administrador.'];
        }
        require_once $helper;
        $r = pm_painel_chamar($this->painelCfg, $route, $method, $body, $query,
            $this->usuarioAtual(), ['slug' => 'mapos-entregas', 'timeout' => 60]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    private $relatoriosOcultosCache = null;
    private $ajudaCache = null;

    private function relatoriosOcultosNoModulo(): bool
    {
        if ($this->relatoriosOcultosCache !== null) return $this->relatoriosOcultosCache;
        $r = $this->painel('config');
        $this->relatoriosOcultosCache = !empty($r['ok'])
            && !empty($r['data']['relatorios']['ocultar_no_modulo']);
        $this->ajudaCache = (!empty($r['ok']) && is_array($r['data']['ajuda'] ?? null))
            ? $r['data']['ajuda'] : null;
        return $this->relatoriosOcultosCache;
    }

    private function renderPage($viewName)
    {
        $this->data['view'] = $viewName;
        $this->data['relatoriosCentralizadosOcultar'] = $this->relatoriosOcultosNoModulo();
        $this->data['pmAjuda'] = $this->ajudaCache;
        $this->data['pmInfo'] = [
            'painel_versao' => $this->painelVersao,
            'modulo_versao' => self::MODULO_VERSAO,
            'conectado' => $this->painelVersao !== null,
        ];
        if (method_exists($this, 'layout')) {
            return $this->layout();
        }
        $this->load->view($viewName, $this->data);
    }

    /** Resposta ajax JSON; CSRF regenera a cada POST: devolve o novo. */
    private function jsonOut(array $payload, int $status = 200)
    {
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
        if ($this->painelVersao !== null) $payload['painel_versao'] = $this->painelVersao;
        return $this->output->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    private function payload(): array
    {
        $raw = (string)$this->input->post('payload');
        $json = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($json) ? $json : [];
    }

    private function repassar(string $route, string $method = 'POST', ?array $body = null, array $query = [])
    {
        $res = $this->painel($route, $method, $body, $query);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'], 'data' => $res['data'] ?? null], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    private function dataGet(string $k): ?string
    {
        $v = trim((string)$this->input->get($k));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    // ---------------- Telas ----------------

    /**
     * JS do modulo servido pela rota do controller (padrao TV v2.1.1 /
     * guia item 102): mesma origem (CSP script-src 'self'), sem
     * depender de a hospedagem servir a pasta assets/ da base. Le o
     * arquivo implantado em assets/js/pm_entregas.js (fonte unica; a
     * view tambem carrega o arquivo direto como reserva, com guarda
     * anti-dupla execucao no JS).
     */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_entregas.js';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* Entregas: JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    /**
     * Tela única com abas (Kanban, Entregas, Entregadores, Rota do
     * dia, Acerto, Relatórios; Viagens entre Entregas e
     * Entregadores). O backend não tem rota de "estado":
     * o estado inicial é montado aqui de entregas/config (config da
     * central + usuario{admin,pode_operar}) e entregas/entregadores
     * (lista resumida p/ selects/atribuição); cada aba busca o seu
     * dado ao abrir (lista enxuta, detalhe ao abrir).
     */
    /**
     * Download do APK já identificado com a loja: pelo Painel
     * (baixar_apk?base=), que injeta painel_url/base/empresa no
     * arquivo. Sem config do Painel nesta base, cai no arquivo
     * estático implantado (genérico).
     */
    private function apkUrl(): string
    {
        $cfg = is_array($this->painelCfg) ? $this->painelCfg : [];
        $painelUrl = rtrim(trim((string)($cfg['painel_url'] ?? '')), '/');
        $baseId = (int)($cfg['base_id'] ?? 0);
        if ($painelUrl !== '' && $baseId > 0) {
            return $painelUrl . '/index.php?api=entregador&route=baixar_apk&base=' . $baseId;
        }
        if ($painelUrl !== '') {
            return $painelUrl . '/index.php?api=entregador&route=baixar_apk';
        }
        return rtrim((string)base_url(), '/') . '/assets/instalador/Painel-Entregador.apk';
    }

    public function index()
    {
        $cfg = $this->painel('entregas/config', 'GET');
        $ents = $this->painel('entregas/entregadores', 'GET');
        $this->data['estado'] = [
            'config' => $cfg['ok'] ? (array)($cfg['data']['config'] ?? []) : [],
            'usuario' => $cfg['ok'] ? (array)($cfg['data']['usuario'] ?? []) : [],
            'entregadores' => $ents['ok'] ? (array)($ents['data']['entregadores'] ?? []) : [],
        ];
        $this->data['erroPainel'] = !$cfg['ok'] ? $cfg['error']
            : (!$ents['ok'] ? $ents['error'] : null);
        $this->data['usuario'] = $this->usuarioAtual();
        $this->data['apkUrl'] = $this->apkUrl();
        return $this->renderPage('entregas/entregas');
    }

    // ---------------- Ajax (repassam ao Painel) ----------------

    /** Rota de estado p/ renovar CSRF após 403 sem JSON. */
    public function ajax_estado()
    {
        return $this->jsonOut(['ok' => true, 'data' => ['estado' => 'ok']]);
    }

    public function ajax_quadro()
    {
        return $this->repassar('entregas/kanban', 'GET', null, [
            'data' => $this->dataGet('data'),
            'entregador_id' => (int)$this->input->get('entregador_id') ?: null,
        ]);
    }

    public function ajax_listar()
    {
        return $this->repassar('entregas/listar', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
            'status' => trim((string)$this->input->get('status')),
            'modalidade' => trim((string)$this->input->get('modalidade')),
            'viagem_id' => (int)$this->input->get('viagem_id') ?: null,
            'entregador_id' => (int)$this->input->get('entregador_id') ?: null,
            'data' => $this->dataGet('data'),
            'limite' => (int)$this->input->get('limite') ?: null,
        ]);
    }

    /** Viagens (entrega/OS/pedido/compra na mesma saída). */
    public function ajax_viagens()
    {
        return $this->repassar('entregas/viagens', 'GET', null, [
            'data' => $this->dataGet('data'),
            'status' => trim((string)$this->input->get('status')),
        ]);
    }

    public function ajax_viagem_criar()
    {
        return $this->repassar('entregas/viagens/criar', 'POST', $this->payload());
    }

    public function ajax_viagem_vincular()
    {
        return $this->repassar('entregas/viagens/vincular', 'POST', $this->payload());
    }

    public function ajax_viagem_atribuir()
    {
        return $this->repassar('entregas/viagens/atribuir', 'POST', $this->payload());
    }

    public function ajax_viagem_status()
    {
        return $this->repassar('entregas/viagens/status', 'POST', $this->payload());
    }

    public function ajax_detalhe()
    {
        return $this->repassar('entregas/detalhe', 'GET', null, ['id' => (int)$this->input->get('id')]);
    }

    /** Texto pronto da coleta/entrega p/ app externo (uso discreto). */
    public function ajax_resumo_externo()
    {
        return $this->repassar('entregas/resumo_externo', 'GET', null, ['id' => (int)$this->input->get('id')]);
    }

    public function ajax_entregadores()
    {
        return $this->repassar('entregas/entregadores', 'GET');
    }

    public function ajax_rota()
    {
        return $this->repassar('entregas/rota', 'GET', null, [
            'entregador_id' => (int)$this->input->get('entregador_id') ?: null,
            'data' => $this->dataGet('data'),
        ]);
    }


    public function ajax_relatorios()
    {
        return $this->repassar('entregas/relatorios', 'GET', null, [
            'inicio' => $this->dataGet('inicio'),
            'fim' => $this->dataGet('fim'),
        ]);
    }


    public function ajax_clientes()
    {
        return $this->repassar('entregas/clientes', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    /** Prévia da taxa (bairro/faixa de distância/padrão) p/ o formulário. */
    public function ajax_taxa()
    {
        return $this->repassar('entregas/taxa/simular', 'GET', null, [
            'bairro' => trim((string)$this->input->get('bairro')),
            'distancia_km' => trim((string)$this->input->get('distancia_km')),
            'valor_pedido' => trim((string)$this->input->get('valor_pedido')),
        ]);
    }

    /** Link wa.me com a mensagem pronta (template aplicado no Painel). */
    public function ajax_whatsapp()
    {
        return $this->repassar('entregas/whatsapp', 'GET', null, [
            'id' => (int)$this->input->get('id'),
            'tipo' => trim((string)$this->input->get('tipo')),
        ]);
    }

    public function ajax_criar()
    {
        return $this->repassar('entregas/criar', 'POST', $this->payload());
    }

    public function ajax_editar()
    {
        return $this->repassar('entregas/atualizar', 'POST', $this->payload());
    }

    public function ajax_atribuir()
    {
        return $this->repassar('entregas/atribuir', 'POST', $this->payload());
    }

    /** Mudança de status (a caminho/entregue/não entregue/cancelada). */
    public function ajax_status()
    {
        return $this->repassar('entregas/status', 'POST', $this->payload());
    }

    /** Comprovante da entrega (código, quem recebeu, foto, recebimento). */
    public function ajax_comprovante()
    {
        return $this->repassar('entregas/comprovante', 'GET', null, [
            'id' => (int)$this->input->get('id'),
        ]);
    }

    /** Confirmar entrega: código, assinatura, foto e recebimento. */
    public function ajax_confirmar()
    {
        return $this->repassar('entregas/confirmar', 'POST', $this->payload());
    }

    /** Regerar código de confirmação (admin; o anterior deixa de valer). */
    public function ajax_regerar_codigo()
    {
        return $this->repassar('entregas/regerar_codigo', 'POST', $this->payload());
    }

    /** Cancelar = status cancelada com motivo obrigatório no backend. */
    public function ajax_cancelar()
    {
        $body = $this->payload();
        $body['status'] = 'cancelada';
        return $this->repassar('entregas/status', 'POST', $body);
    }

    /** Criar ou atualizar entregador (admin no backend). */
    public function ajax_entregador_salvar()
    {
        $body = $this->payload();
        $route = !empty($body['id'])
            ? 'entregas/entregadores/atualizar' : 'entregas/entregadores/criar';
        return $this->repassar($route, 'POST', $body);
    }

    /** Disponibilidade do entregador (operação). */
    public function ajax_entregador_disponibilidade()
    {
        return $this->repassar('entregas/entregadores/disponibilidade', 'POST', $this->payload());
    }

    public function ajax_entregador_excluir()
    {
        return $this->repassar('entregas/entregadores/excluir', 'POST', $this->payload());
    }

    public function ajax_rota_ordenar()
    {
        return $this->repassar('entregas/rota/ordenar', 'POST', $this->payload());
    }

    /** Ordem sugerida das paradas selecionadas (vizinho mais próximo). */
    public function ajax_rota_sugerir()
    {
        return $this->repassar('entregas/rota/sugerir', 'POST', $this->payload());
    }

    /** Aceitar a sugestão (grava a ordem) ou manter a ordem atual. */
    public function ajax_rota_sugestao_decidir()
    {
        return $this->repassar('entregas/rota/sugestao/decidir', 'POST', $this->payload());
    }

    /** Registrar confirmação do troco a levar (entregador saiu com ele). */
    public function ajax_troco_confirmar()
    {
        return $this->repassar('entregas/troco/confirmar', 'POST', $this->payload());
    }



    /** CSS do módulo (contexto moto nas telas da base). */
    public function asset_css()
    {
        $file = APPPATH . '../assets/css/pm_entregas.css';
        return $this->output->set_content_type('text/css')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output(is_file($file) ? (string)file_get_contents($file) : '');
    }

    /** JS do botão moto (OS/venda/pedido), servido pela rota. */
    public function asset_js_contexto()
    {
        $file = APPPATH . '../assets/js/pm_entregas_contexto.js';
        return $this->output->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output(is_file($file) ? (string)file_get_contents($file)
                : '/* Entregas: contexto nao implantado. Reimplante pelo Painel Master. */');
    }

    /** Pré-preenchimento do botão moto (origem venda/OS/pedido/troca). */
    public function ajax_origem()
    {
        return $this->repassar('entregas/origem', 'GET', null, [
            'tipo' => trim((string)$this->input->get('tipo')),
            'id' => (int)$this->input->get('id') ?: null,
        ]);
    }

    public function ajax_vincular_origem()
    {
        return $this->repassar('entregas/vincular_origem', 'POST', $this->payload());
    }

    // Pagamento/conferência do entregador: tela no Financeiro
    // (módulo Faturamento), backend continua no Painel.








    // ---- Acesso do entregador ao app (admin) ----

    public function ajax_nova_tentativa()
    {
        return $this->repassar('entregas/nova_tentativa', 'POST', $this->payload());
    }

    public function ajax_geocodificar()
    {
        return $this->repassar('entregas/geocodificar', 'POST', $this->payload());
    }

    public function ajax_rastreio_gerar()
    {
        return $this->repassar('entregas/rastreio/gerar', 'POST', $this->payload());
    }

    /** Exportar entregas/acerto (csv/xls): Painel gera, aqui só baixa. */
    public function ajax_exportar()
    {
        $formato = strtolower(trim((string)$this->input->get('formato'))) ?: 'csv';
        $acertoId = (int)$this->input->get('acerto_id');
        $rota = $acertoId ? 'entregas/acerto/exportar' : 'entregas/exportar';
        $r = $this->painel($rota, 'GET', null, [
            'formato' => $formato, 'acerto_id' => $acertoId ?: null,
            'inicio' => $this->dataGet('inicio'), 'fim' => $this->dataGet('fim'),
        ]);
        if (!$r['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $r['error']], 200);
        }
        $arquivo = (array)($r['data']['arquivo'] ?? []);
        $conteudo = base64_decode((string)($arquivo['conteudo_base64'] ?? ''), true);
        if ($conteudo === false) {
            return $this->jsonOut(['ok' => false, 'error' => 'Arquivo de exportação ilegível.'], 200);
        }
        $nome = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($arquivo['nome'] ?? 'entregas.csv'));
        return $this->output
            ->set_content_type((string)($arquivo['mime'] ?? 'application/octet-stream'))
            ->set_header('Content-Disposition: attachment; filename="' . $nome . '"')
            ->set_header('Content-Length: ' . strlen($conteudo))
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output($conteudo);
    }

    public function ajax_acesso_status()
    {
        return $this->repassar('entregas/acesso/status', 'GET', null, [
            'entregador_id' => (int)$this->input->get('entregador_id') ?: null,
        ]);
    }

    public function ajax_acesso_definir()
    {
        return $this->repassar('entregas/acesso/definir', 'POST', $this->payload());
    }

    public function ajax_acesso_revogar()
    {
        return $this->repassar('entregas/acesso/revogar', 'POST', $this->payload());
    }

    /** Gera/regenera o código de acesso (aparece só na resposta). */
    public function ajax_acesso_codigo()
    {
        return $this->repassar('entregas/acesso/codigo', 'POST', $this->payload());
    }

    public function ajax_acesso_vincular()
    {
        return $this->repassar('entregas/acesso/vincular_usuario', 'POST', $this->payload());
    }

    /** Usuários ativos do sistema p/ vincular ao entregador. */
    public function ajax_usuarios()
    {
        return $this->repassar('entregas/usuarios', 'GET');
    }

    // ---- Mapa ao vivo (rastreamento em tempo real) ----

    /** Entregadores em rota + última posição (Painel decide sinal/alerta). */
    public function ajax_mapa()
    {
        return $this->repassar('entregas/mapa', 'GET');
    }

    /** Rua do mapa (tile OSM servido pela própria base: a CSP bloqueia fora). */
    public function ajax_mapa_tile()
    {
        $z = max(12, min(17, (int)$this->input->get('z')));
        $n = 1 << $z;
        $x = (int)$this->input->get('x'); $y = (int)$this->input->get('y');
        if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) {
            return $this->output->set_status_header(404);
        }
        $url = "https://tile.openstreetmap.org/{$z}/{$x}/{$y}.png";
        $ctx = stream_context_create(['http' => ['timeout' => 8,
            'header' => "User-Agent: PainelMaster-Entregas\r\n"]]);
        $png = @file_get_contents($url, false, $ctx);
        if ($png === false || $png === '') {
            return $this->output->set_status_header(502);
        }
        return $this->output->set_content_type('image/png')
            ->set_header('Cache-Control: public, max-age=86400')
            ->set_output($png);
    }

    /** Alerta p/ entregador no app (confirmar/recusar/responder). */
    public function ajax_alerta_enviar()
    {
        return $this->repassar('entregas/alerta_enviar', 'POST', $this->payload());
    }

    public function ajax_alertas()
    {
        return $this->repassar('entregas/alertas', 'GET');
    }

    // ---- Mensagens dos entregadores (lado da loja) ----

    /** Lista por entregador ou conversa de um (entregador_id). */
    public function ajax_mensagens()
    {
        return $this->repassar('entregas/mensagens', 'GET', null, [
            'entregador_id' => (int)$this->input->get('entregador_id') ?: null,
        ]);
    }

    /** Contador de atenção (mensagem nova + vale pedido). */
    public function ajax_mensagens_contador()
    {
        return $this->repassar('entregas/mensagens/contador', 'GET');
    }

    /** Responder ao entregador (aparece no app dele). */
    public function ajax_mensagens_responder()
    {
        return $this->repassar('entregas/mensagens/responder', 'POST', $this->payload());
    }

    /** Marcar lida: {id}, {entregador_id} ou todas. */
    public function ajax_mensagens_lida()
    {
        return $this->repassar('entregas/mensagens/lida', 'POST', $this->payload());
    }

    /** Pontos da rota do dia de um entregador (resumo no Painel). */
    public function ajax_rota_historico()
    {
        return $this->repassar('entregas/rota_historico', 'GET', null, [
            'entregador_id' => (int)$this->input->get('entregador_id') ?: null,
            'data' => $this->dataGet('data'),
        ]);
    }
}
