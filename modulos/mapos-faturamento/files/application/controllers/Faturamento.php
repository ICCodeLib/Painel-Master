<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Faturamento — Módulo Faturamento v1.0.1 (MIT)
 * Menu: Extras -> Faturamento (rota "faturamento", sem prefixo)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo
 * transita pelo Painel Master (index.php?api=modulos&route=faturamento/...)
 * com a chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-faturamento_painel.json; a chave nunca
 * vai ao navegador). Faturar em lote vendas, OS e pedidos reaproveita
 * o faturamento nativo da base e a conversão única do Pedidos —
 * regras todas no backend do Painel (rotas faturamento/*; contrato
 * em docs/FLUXOS.md do módulo e docs/FATURAMENTO-BACKEND.md do Core).
 */
class Faturamento extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'faturamento';
        $file = APPPATH . 'cache/pm_mapos-faturamento_painel.json';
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
     * ao navegador). Usuário sempre da sessão da base; permissões
     * (pmFaturamento vê, pmFaturamentoFaturar fatura,
     * pmFaturamentoRelatorios vê relatórios) são reconferidas pelo
     * Painel no banco da base. Erro mostra a URL chamada (sem a chave).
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
            $this->usuarioAtual(), ['slug' => 'mapos-faturamento', 'timeout' => 120]);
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

    private function renderPage(string $pagina)
    {
        $cfg = $this->painel('faturamento/config', 'GET');
        $this->data['view'] = 'faturamento/faturamento';
        $this->data['pagina'] = $pagina;
        $this->data['estado'] = $cfg['ok'] ? (array)$cfg['data'] : [];
        $this->data['erroPainel'] = !$cfg['ok'] ? $cfg['error'] : null;
        $this->data['usuario'] = $this->usuarioAtual();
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
        $this->load->view($this->data['view'], $this->data);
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

    /** Tela única: faturar em lote (vendas/OS/pedidos) + últimos lotes. */
    public function index()
    {
        return $this->renderPage('faturar');
    }

    /** Faturas parciais: adiantamento + restante parcelado. */
    public function parciais()
    {
        return $this->renderPage('parciais');
    }

    /** Configurações financeiras dos módulos (fora da central). */
    public function financeiro()
    {
        return $this->renderPage('financeiro');
    }

    /** Holerites de funcionários (só financeiro/admin no Painel). */
    public function holerites()
    {
        return $this->renderPage('holerites');
    }

    /** Pagamentos de terceirizados (só financeiro/admin no Painel). */
    public function terceirizados()
    {
        return $this->renderPage('terceirizados');
    }

    /** Relatórios (rota do card da área central de relatórios). */
    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        return $this->renderPage('relatorios');
    }

    /**
     * JS do módulo servido pela rota do controller (guia item 102):
     * mesma origem (CSP script-src 'self'), sem depender de a
     * hospedagem servir assets/. Lê o arquivo implantado (fonte
     * única; a view também carrega o arquivo como reserva, com
     * guarda anti-dupla execução no JS).
     */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_faturamento.js';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* Faturamento: JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    // ---------------- Ajax (repassam ao Painel) ----------------

    /** Rota de estado p/ renovar CSRF após 403 sem JSON. */
    public function ajax_estado()
    {
        return $this->jsonOut(['ok' => true, 'data' => ['estado' => 'ok']]);
    }

    public function ajax_config()
    {
        return $this->repassar('faturamento/config', 'GET');
    }

    public function ajax_listar()
    {
        return $this->repassar('faturamento/listar', 'GET', null, [
            'tipo' => trim((string)$this->input->get('tipo')),
            'busca' => trim((string)$this->input->get('busca')),
            'cliente_id' => (int)$this->input->get('cliente_id') ?: null,
            'status' => trim((string)$this->input->get('status')),
            'de' => $this->dataGet('de'),
            'ate' => $this->dataGet('ate'),
            'limite' => (int)$this->input->get('limite') ?: null,
        ]);
    }

    public function ajax_clientes()
    {
        return $this->repassar('faturamento/clientes', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    /** Fatura o lote selecionado (resultado item a item no Painel). */
    public function ajax_faturar()
    {
        return $this->repassar('faturamento/faturar', 'POST', $this->payload());
    }

    public function ajax_historico()
    {
        return $this->repassar('faturamento/historico', 'GET', null, [
            'limite' => (int)$this->input->get('limite') ?: null,
        ]);
    }

    public function ajax_parciais()
    {
        return $this->repassar('faturamento/parciais', 'GET', null, [
            'status' => trim((string)$this->input->get('status')),
            'busca' => trim((string)$this->input->get('busca')),
            'offset' => (int)$this->input->get('offset'),
            'limite' => (int)$this->input->get('limite') ?: null,
        ]);
    }

    public function ajax_parcial_criar()
    {
        return $this->repassar('faturamento/parcial_criar', 'POST', $this->payload());
    }

    public function ajax_parcial_restante()
    {
        return $this->repassar('faturamento/parcial_restante', 'POST', $this->payload());
    }

    public function ajax_parcial_baixar()
    {
        return $this->repassar('faturamento/parcial_baixar', 'POST', $this->payload());
    }

    public function ajax_financeiro_config()
    {
        if (strtoupper((string)$this->input->method()) === 'POST') {
            return $this->repassar('faturamento/financeiro_config', 'POST', $this->payload());
        }
        return $this->repassar('faturamento/financeiro_config', 'GET');
    }

    public function ajax_relatorios()
    {
        return $this->repassar('faturamento/relatorios', 'GET', null, [
            'inicio' => $this->dataGet('inicio'),
            'fim' => $this->dataGet('fim'),
        ]);
    }

    // ---- Holerite + terceirizados (só financeiro/admin) ----

    public function ajax_funcionarios()
    {
        return $this->repassar('faturamento/funcionarios', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    public function ajax_funcionario_salvar()
    {
        return $this->repassar('faturamento/funcionario_salvar', 'POST', $this->payload());
    }

    public function ajax_usuarios_vinculo()
    {
        return $this->repassar('faturamento/usuarios_vinculo', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    public function ajax_funcionario_comissao()
    {
        return $this->repassar('faturamento/funcionario_comissao', 'GET', null, [
            'funcionario_id' => (int)$this->input->get('funcionario_id') ?: null,
            'competencia' => trim((string)$this->input->get('competencia')),
        ]);
    }

    public function ajax_holerites()
    {
        return $this->repassar('faturamento/holerites', 'GET', null, [
            'funcionario_id' => (int)$this->input->get('funcionario_id') ?: null,
            'competencia' => trim((string)$this->input->get('competencia')),
        ]);
    }

    public function ajax_holerite_detalhe()
    {
        return $this->repassar('faturamento/holerite_detalhe', 'GET', null, [
            'id' => (int)$this->input->get('id') ?: null,
        ]);
    }

    public function ajax_holerite_gerar()
    {
        return $this->repassar('faturamento/holerite_gerar', 'POST', $this->payload());
    }

    public function ajax_holerite_financeiro()
    {
        return $this->repassar('faturamento/holerite_financeiro_gerar', 'POST', $this->payload());
    }

    public function ajax_holerite_cancelar()
    {
        return $this->repassar('faturamento/holerite_cancelar', 'POST', $this->payload());
    }

    public function ajax_terceirizados()
    {
        return $this->repassar('faturamento/terceirizados', 'GET');
    }

    public function ajax_terceirizado_salvar()
    {
        return $this->repassar('faturamento/terceirizado_salvar', 'POST', $this->payload());
    }

    public function ajax_terceirizado_pagar()
    {
        return $this->repassar('faturamento/terceirizado_pagar', 'POST', $this->payload());
    }

    public function ajax_terceirizado_pagamentos()
    {
        return $this->repassar('faturamento/terceirizado_pagamentos', 'GET', null, [
            'terceirizado_id' => (int)$this->input->get('terceirizado_id') ?: null,
        ]);
    }

    public function ajax_terceirizado_financeiro()
    {
        return $this->repassar('faturamento/terceirizado_financeiro_gerar', 'POST', $this->payload());
    }

    // Essenciais 2026-12-12

    public function ajax_lote_detalhe()
    {
        $query = [];
        foreach (['id'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/lote_detalhe', 'GET', null, $query);
    }

    public function ajax_lote_desfazer()
    {
        return $this->repassar('faturamento/lote_desfazer', 'POST', $this->payload());
    }

    public function ajax_parcial_prorrogar()
    {
        return $this->repassar('faturamento/parcial_prorrogar', 'POST', $this->payload());
    }

    public function ajax_parcial_renegociar()
    {
        return $this->repassar('faturamento/parcial_renegociar', 'POST', $this->payload());
    }

    public function ajax_parcial_cancelar()
    {
        return $this->repassar('faturamento/parcial_cancelar', 'POST', $this->payload());
    }

    public function ajax_parcial_estornar_baixa()
    {
        return $this->repassar('faturamento/parcial_estornar_baixa', 'POST', $this->payload());
    }

    public function ajax_vencidos()
    {
        $query = [];
        foreach (['dias'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/vencidos', 'GET', null, $query);
    }

    public function ajax_cobranca_registrar()
    {
        return $this->repassar('faturamento/cobranca_registrar', 'POST', $this->payload());
    }

    public function ajax_cobrancas()
    {
        $query = [];
        foreach (['limite'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/cobrancas', 'GET', null, $query);
    }

    public function ajax_recibo()
    {
        $query = [];
        foreach (['tipo','id'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/recibo', 'GET', null, $query);
    }

    public function ajax_exportar()
    {
        $query = [];
        foreach (['formato','tipo','inicio','fim'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/exportar', 'GET', null, $query);
    }

    public function ajax_fornecedores()
    {
        $query = [];
        foreach (['busca'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/fornecedores', 'GET', null, $query);
    }

    public function ajax_anexo_salvar()
    {
        return $this->repassar('faturamento/anexo_salvar', 'POST', $this->payload());
    }

    public function ajax_anexo()
    {
        $query = [];
        foreach (['id'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/anexo', 'GET', null, $query);
    }

    public function ajax_holerite_gerar_todos()
    {
        return $this->repassar('faturamento/holerite_gerar_todos', 'POST', $this->payload());
    }

    public function ajax_recorrentes()
    {
        $query = [];
        foreach (['funcionario_id'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/recorrentes', 'GET', null, $query);
    }

    public function ajax_recorrente_salvar()
    {
        return $this->repassar('faturamento/recorrente_salvar', 'POST', $this->payload());
    }

    public function ajax_vales()
    {
        $query = [];
        foreach (['funcionario_id','competencia'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('faturamento/vales', 'GET', null, $query);
    }

    public function ajax_vale_registrar()
    {
        return $this->repassar('faturamento/vale_registrar', 'POST', $this->payload());
    }

    public function ajax_vale_cancelar()
    {
        return $this->repassar('faturamento/vale_cancelar', 'POST', $this->payload());
    }

    public function ajax_terceirizado_cancelar()
    {
        return $this->repassar('faturamento/terceirizado_cancelar', 'POST', $this->payload());
    }
}
