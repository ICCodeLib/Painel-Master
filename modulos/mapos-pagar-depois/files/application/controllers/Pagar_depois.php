<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Pagar_depois — Módulo Crediário do Cliente v1.0.1 (MIT)
 * Menu: Extras -> Crediário do Cliente (rota "pagar_depois", sem prefixo;
 * nome próprio, sem colidir com controller nativo da base)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo
 * transita pelo Painel Master (index.php?api=modulos&route=crediario/...)
 * com a chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-pagar-depois_painel.json; a chave nunca
 * vai ao navegador). Valores monetários sempre em CENTAVOS.
 *
 * Crediário/fiado: limite por cliente (ou padrão da central),
 * saldo utilizado/disponível, termômetro (verde/amarelo/vermelho,
 * só admin altera; exibido como ponto discreto nos seletores dos
 * módulos nossos, nunca em comprovante), uso no faturamento
 * (PDV valida/registra sozinho; venda/OS nativas pelo bloco no
 * modal Faturar), recebimento posterior, histórico completo e
 * relatórios. Configurações em Extras → Configurações do Painel.
 * Integração às telas nativas (patches no manifesto): lista/ficha/
 * edição de clientes (limite/termômetro só admin na edição e na
 * ficha), seletor e cabeçalho de venda/OS e modal Faturar (uso
 * total/parcial idempotente + pagamento no ato do restante), via
 * assets/js/pm_pagar_depois_clientes.js chamando os ajax_* deste
 * controller. Sem permissão pmPagarDepois, nada aparece e a tela
 * nativa não muda. Nome de exibição desde a v1.0.3: Crediário do Cliente
 * (slug/rotas/tabelas/chaves mantidos).
 * Módulo INDEPENDENTE: sem requiresModules.
 */
class Pagar_depois extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'pagar_depois';
        $file = APPPATH . 'cache/pm_mapos-pagar-depois_painel.json';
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
     * do navegador NÃO pode forjar usuario_id/usuario_admin. Erro de
     * comunicação mostra a URL chamada (sem a chave).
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
            $this->usuarioAtual(), ['slug' => 'mapos-pagar-depois', 'timeout' => 30]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    private function jsonOut(array $payload, int $status = 200)
    {
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
        if ($this->painelVersao !== null) $payload['painel_versao'] = $this->painelVersao;
        return $this->output->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    private function repassar(string $route, string $method = 'GET', ?array $body = null, array $query = [])
    {
        $res = $this->painel($route, $method, $body, $query);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                                   'code' => $res['code'] ?? '',
                                   'crediario' => $res['crediario'] ?? null], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    /** Corpo JSON do POST (JS manda FormData: CSRF + campo payload). */
    private function payload(): array
    {
        $raw = (string)$this->input->post('payload');
        $json = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($json) ? $json : [];
    }


    private $relatoriosOcultosCache = null;
    private $ajudaCache = null; // ajuda embutida (botão "?")

    /**
     * Relatórios centralizados (regra do Edgar): com a opção ligada em
     * Extras → Configurações do Painel E o módulo Relatórios instalado
     * na base, o Painel devolve relatorios.ocultar_no_modulo=true na
     * rota `config` e esta tela esconde menu/abas/botões de relatório
     * (só a área central exibe). Desligado ou sem Relatórios, aparece
     * aqui. Falha de comunicação nunca esconde (não some com tudo).
     */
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

    // ------------------------------------------------------------------
    // Telas
    // ------------------------------------------------------------------

    /**
     * JS do modulo servido pela rota do controller (v1.0.1, padrao TV
     * v2.1.1 / guia item 102): mesma origem (CSP script-src 'self'), sem
     * depender de a hospedagem servir a pasta assets/ da base — onde
     * assets/ falha, os botoes morriam em silencio. Le o arquivo
     * implantado em assets/js/pm_pagar_depois.js (fonte unica; a view tambem
     * carrega o arquivo direto como reserva, com guarda anti-dupla
     * execucao no JS).
     */
    public function asset_js()
    {
        return $this->servirAssetJs('pm_pagar_depois.js', 'Crediário do Cliente');
    }

    /** JS das telas nativas (clientes/venda/OS), mesma rota/reserva. */
    public function asset_js_clientes()
    {
        return $this->servirAssetJs('pm_pagar_depois_clientes.js', 'Crediário do Cliente');
    }

    /** CSS das telas nativas pela rota do controller (assets/ pode nao servir). */
    public function asset_css_clientes()
    {
        $file = APPPATH . '../assets/css/pm_pagar_depois_clientes.css';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)->set_content_type('text/css')
                ->set_output('/* Crediário do Cliente: CSS nao implantado nesta base. */');
        }
        return $this->output->set_content_type('text/css')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    private function servirAssetJs($arquivo, $nome)
    {
        $file = APPPATH . '../assets/js/' . $arquivo;
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* ' . $nome . ': JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    public function index()
    {
        $estado = $this->painel('crediario/estado', 'GET', null, $this->usuarioAtual());
        $clientes = $this->painel('crediario/clientes', 'GET', null, $this->usuarioAtual());
        $this->data['estado'] = $estado['ok'] ? (array)$estado['data'] : [];
        $this->data['clientes'] = $clientes['ok'] ? (array)($clientes['data']['clientes'] ?? []) : [];
        $this->data['erroPainel'] = $estado['ok'] ? null : $estado['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('pagar_depois/pagar_depois');
    }

    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        $inicio = trim((string)$this->input->get('inicio')) ?: date('Y-m-d', strtotime('-29 days'));
        $fim = trim((string)$this->input->get('fim')) ?: date('Y-m-d');
        $r = $this->painel('crediario/relatorios', 'GET', null,
            array_merge($this->usuarioAtual(), ['inicio' => $inicio, 'fim' => $fim]));
        $this->data['relatorio'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['inicio'] = $inicio;
        $this->data['fim'] = $fim;
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('pagar_depois/pagar_depois_relatorios');
    }

    // ------------------------------------------------------------------
    // Ajax (repassam ao Painel; nunca SQL, nunca credencial)
    // ------------------------------------------------------------------

    public function ajax_estado()
    {
        return $this->repassar('crediario/estado', 'GET', null, $this->usuarioAtual());
    }

    public function ajax_clientes()
    {
        return $this->repassar('crediario/clientes', 'GET', null, array_merge($this->usuarioAtual(), [
            'busca' => trim((string)$this->input->get('busca')),
        ]));
    }

    /** Resumos em lote p/ a lista de clientes da base (ids=1,2,3). */
    public function ajax_resumos()
    {
        $ids = [];
        foreach (explode(',', (string)$this->input->get('ids')) as $parte) {
            $id = (int)trim($parte);
            if ($id > 0) $ids[$id] = $id;
            if (count($ids) >= 100) break;
        }
        return $this->repassar('crediario/resumos', 'GET', null, array_merge($this->usuarioAtual(), [
            'ids' => implode(',', $ids),
        ]));
    }

    public function ajax_cliente()
    {
        return $this->repassar('crediario/cliente', 'GET', null, array_merge($this->usuarioAtual(), [
            'cliente_id' => (int)$this->input->get('cliente_id'),
        ]));
    }

    public function ajax_salvar_cliente()
    {
        $p = $this->payload();
        return $this->repassar('crediario/cliente/salvar', 'POST', [
            'cliente_id' => (int)($p['cliente_id'] ?? 0),
            'prazo_dias' => $p['prazo_dias'] ?? null,
            'limite_centavos' => isset($p['limite_centavos']) && $p['limite_centavos'] !== null
                ? (int)$p['limite_centavos'] : null,
            'termometro' => in_array(($p['termometro'] ?? ''), ['verde', 'amarelo', 'vermelho'], true)
                ? $p['termometro'] : 'verde',
            'observacao' => trim((string)($p['observacao'] ?? '')),
        ]);
    }

    private function corpoMovimento(array $p): array
    {
        return [
            'cliente_id' => (int)($p['cliente_id'] ?? 0),
            'valor_centavos' => (int)($p['valor_centavos'] ?? 0),
            'forma' => trim((string)($p['forma'] ?? '')),
            'origem_tipo' => in_array(($p['origem_tipo'] ?? ''), ['os', 'venda', 'pedido', 'manual'], true)
                ? $p['origem_tipo'] : 'manual',
            'origem_id' => isset($p['origem_id']) && (int)$p['origem_id'] > 0 ? (int)$p['origem_id'] : null,
            'observacao' => trim((string)($p['observacao'] ?? '')),
            'confirmado' => !empty($p['confirmado']),
            'uuid' => trim((string)($p['uuid'] ?? '')),
        ];
    }

    public function ajax_uso()
    {
        return $this->repassar('crediario/uso', 'POST', $this->corpoMovimento($this->payload()));
    }

    public function ajax_pagamento()
    {
        return $this->repassar('crediario/pagamento', 'POST', $this->corpoMovimento($this->payload()));
    }

    public function ajax_pagamento_no_ato()
    {
        return $this->repassar('crediario/pagamento_no_ato', 'POST', $this->corpoMovimento($this->payload()));
    }

    public function ajax_ajuste()
    {
        return $this->repassar('crediario/ajuste', 'POST', $this->corpoMovimento($this->payload()));
    }

    public function ajax_estorno()
    {
        $p = $this->payload();
        return $this->repassar('crediario/estorno', 'POST', [
            'movimentacao_id' => (int)($p['movimentacao_id'] ?? 0),
            'observacao' => trim((string)($p['observacao'] ?? '')),
        ]);
    }

    public function ajax_movimentacoes()
    {
        return $this->repassar('crediario/movimentacoes', 'GET', null, array_merge($this->usuarioAtual(), [
            'cliente_id' => (int)$this->input->get('cliente_id'),
            'limite' => max(1, min(500, (int)($this->input->get('limite') ?: 100))),
        ]));
    }

    public function ajax_relatorios()
    {
        return $this->repassar('crediario/relatorios', 'GET', null, array_merge($this->usuarioAtual(), [
            'inicio' => trim((string)$this->input->get('inicio')),
            'fim' => trim((string)$this->input->get('fim')),
        ]));
    }

    // Essenciais 2026-12-12

    public function ajax_cobranca_fila()
    {
        $query = [];
        foreach (['dias'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('crediario/cobranca_fila', 'GET', null, array_merge($this->usuarioAtual(), $query));
    }

    public function ajax_cobranca_registrar()
    {
        return $this->repassar('crediario/cobranca_registrar', 'POST', $this->payload());
    }

    public function ajax_cobrancas()
    {
        $query = [];
        foreach (['cliente_id','limite'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('crediario/cobrancas', 'GET', null, array_merge($this->usuarioAtual(), $query));
    }

    public function ajax_extrato()
    {
        $query = [];
        foreach (['cliente_id','limite'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('crediario/extrato', 'GET', null, array_merge($this->usuarioAtual(), $query));
    }

    public function ajax_exportar()
    {
        $query = [];
        foreach (['formato','tipo','inicio','fim'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('crediario/exportar', 'GET', null, array_merge($this->usuarioAtual(), $query));
    }

    public function ajax_renegociar()
    {
        return $this->repassar('crediario/renegociar', 'POST', $this->payload());
    }

    public function ajax_estornar_origem()
    {
        return $this->repassar('crediario/estornar_origem', 'POST', $this->payload());
    }

    public function ajax_divergencias()
    {
        $query = [];
        foreach ([] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('crediario/divergencias', 'GET', null, array_merge($this->usuarioAtual(), $query));
    }
}
