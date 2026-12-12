<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Compras — Módulo Compras v1.0.1 (MIT)
 * Menu: Extras -> Compras (rota "compras", sem prefixo)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo
 * transita pelo Painel Master (index.php?api=modulos&route=compras/...)
 * com a chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-compras_painel.json; a chave nunca vai
 * ao navegador). Separado dos Pedidos: importação de NF-e/XML (upload
 * ou colar texto; NF-e/NFC-e/CT-e/genérico), texto de comprovante/OCR
 * com prévia editável, compra manual, de/para de fornecedor e de cada
 * item, entrada no estoque, conta a pagar, troca/devolução ao
 * fornecedor com crédito/conta a receber/abatimento e relatórios.
 */
class Compras extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'compras';
        $file = APPPATH . 'cache/pm_mapos-compras_painel.json';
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
     * ao navegador). Usuário sempre da sessão da base. Erro mostra a
     * URL chamada (sem a chave).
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
            $this->usuarioAtual(), ['slug' => 'mapos-compras', 'timeout' => 60]);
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

    // ---------------- Telas ----------------

    /** Lista resumida (últimas compras) + importar/manual/texto. */
    /**
     * JS do modulo servido pela rota do controller (v1.0.1, padrao TV
     * v2.1.1 / guia item 102): mesma origem (CSP script-src 'self'), sem
     * depender de a hospedagem servir a pasta assets/ da base — onde
     * assets/ falha, os botoes morriam em silencio. Le o arquivo
     * implantado em assets/js/pm_compras.js (fonte unica; a view tambem
     * carrega o arquivo direto como reserva, com guarda anti-dupla
     * execucao no JS).
     */
    public function asset_js()
    {
        return $this->servirAssetJs('pm_compras.js', 'Compras');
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
        $r = $this->painel('compras/listar', 'GET');
        $cfg = $this->painel('compras/config', 'GET');
        $this->data['compras'] = $r['ok'] ? ($r['data']['compras'] ?? []) : [];
        $this->data['config'] = $cfg['ok'] ? (array)($cfg['data']['config'] ?? []) : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('compras/compras');
    }

    /** Detalhe completo de uma compra (só ao abrir o registro). */
    public function detalhe($id = 0)
    {
        $id = (int)$id;
        $r = $this->painel('compras/detalhe', 'GET', null, ['id' => $id]);
        $this->data['compra'] = $r['ok'] ? (array)($r['data']['compra'] ?? []) : [];
        $this->data['compraId'] = $id;
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('compras/compras_detalhe');
    }

    /** Troca/devolução ao fornecedor: lista resumida + nova + detalhe. */
    public function devolucoes()
    {
        $r = $this->painel('compras/devolucoes/listar', 'GET');
        $this->data['devolucoes'] = $r['ok'] ? ($r['data']['devolucoes'] ?? []) : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('compras/compras_devolucoes');
    }

    /** Relatórios de compras/devoluções/financeiro (só admin). */
    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        $inicio = trim((string)$this->input->get('inicio'));
        $fim = trim((string)$this->input->get('fim'));
        $query = [];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio)) $query['inicio'] = $inicio;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) $query['fim'] = $fim;
        $r = $this->painel('compras/relatorios', 'GET', null, $query);
        $this->data['relatorios'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('compras/compras_relatorios');
    }

    // ---------------- Ajax (repassam ao Painel) ----------------

    /** Rota de estado p/ renovar CSRF após 403 sem JSON. */
    public function ajax_estado()
    {
        return $this->jsonOut(['ok' => true, 'data' => ['estado' => 'ok']]);
    }

    public function ajax_listar()
    {
        return $this->repassar('compras/listar', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
            'status' => trim((string)$this->input->get('status')),
            'limite' => (int)$this->input->get('limite') ?: null,
        ]);
    }

    public function ajax_detalhe()
    {
        return $this->repassar('compras/detalhe', 'GET', null, ['id' => (int)$this->input->get('id')]);
    }

    public function ajax_nfe_previa()
    {
        return $this->repassar('compras/nfe_previa', 'POST', $this->payload());
    }

    public function ajax_texto_previa()
    {
        return $this->repassar('compras/texto_previa', 'POST', $this->payload());
    }

    public function ajax_confirmar()
    {
        return $this->repassar('compras/confirmar', 'POST', $this->payload());
    }

    public function ajax_manual()
    {
        return $this->repassar('compras/manual', 'POST', $this->payload());
    }

    public function ajax_aplicar_estoque()
    {
        return $this->repassar('compras/aplicar_estoque', 'POST', $this->payload());
    }

    public function ajax_financeiro_gerar()
    {
        return $this->repassar('compras/financeiro_gerar', 'POST', $this->payload());
    }

    public function ajax_financeiro()
    {
        return $this->repassar('compras/financeiro', 'GET');
    }

    public function ajax_creditos()
    {
        return $this->repassar('compras/creditos', 'GET', null, [
            'fornecedor_id' => (int)$this->input->get('fornecedor_id') ?: null,
        ]);
    }

    public function ajax_fornecedores()
    {
        return $this->repassar('compras/fornecedores', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    public function ajax_produtos()
    {
        return $this->repassar('compras/produtos', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    public function ajax_fornecedor_cadastrar()
    {
        return $this->repassar('compras/fornecedor_cadastrar', 'POST', $this->payload());
    }

    public function ajax_produto_cadastrar()
    {
        return $this->repassar('compras/produto_cadastrar', 'POST', $this->payload());
    }

    public function ajax_devolucoes_listar()
    {
        return $this->repassar('compras/devolucoes/listar', 'GET');
    }

    public function ajax_devolucoes_detalhe()
    {
        return $this->repassar('compras/devolucoes/detalhe', 'GET', null, [
            'id' => (int)$this->input->get('id'),
        ]);
    }

    public function ajax_devolucoes_criar()
    {
        return $this->repassar('compras/devolucoes/criar', 'POST', $this->payload());
    }

    public function ajax_devolucoes_confirmar()
    {
        return $this->repassar('compras/devolucoes/confirmar', 'POST', $this->payload());
    }

    public function ajax_devolucoes_cancelar()
    {
        return $this->repassar('compras/devolucoes/cancelar', 'POST', $this->payload());
    }

    public function ajax_relatorios()
    {
        $query = [];
        foreach (['inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $query[$k] = $v;
        }
        return $this->repassar('compras/relatorios', 'GET', null, $query);
    }

    // Essenciais 2026-12-12

    public function ajax_rascunho_salvar()
    {
        return $this->repassar('compras/rascunho_salvar', 'POST', $this->payload());
    }

    public function ajax_rascunhos()
    {
        $query = [];
        foreach ([] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('compras/rascunhos', 'GET', null, $query);
    }

    public function ajax_rascunho()
    {
        $query = [];
        foreach (['uuid'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('compras/rascunho', 'GET', null, $query);
    }

    public function ajax_rascunho_descartar()
    {
        return $this->repassar('compras/rascunho_descartar', 'POST', $this->payload());
    }

    public function ajax_anexo_salvar()
    {
        return $this->repassar('compras/anexo_salvar', 'POST', $this->payload());
    }

    public function ajax_anexos()
    {
        $query = [];
        foreach (['compra_id'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('compras/anexos', 'GET', null, $query);
    }

    public function ajax_anexo()
    {
        $query = [];
        foreach (['id'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('compras/anexo', 'GET', null, $query);
    }

    public function ajax_conferencia()
    {
        return $this->repassar('compras/conferencia', 'POST', $this->payload());
    }

    public function ajax_gerar_equipamentos()
    {
        return $this->repassar('compras/gerar_equipamentos', 'POST', $this->payload());
    }

    public function ajax_estornar()
    {
        return $this->repassar('compras/estornar', 'POST', $this->payload());
    }

    public function ajax_exportar()
    {
        $query = [];
        foreach (['formato','tipo','inicio','fim'] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('compras/exportar', 'GET', null, $query);
    }

    public function ajax_config()
    {
        $query = [];
        foreach ([] as $k) {
            $v = $this->input->get($k);
            if ($v !== null && $v !== '') $query[$k] = $v;
        }
        return $this->repassar('compras/config', 'GET', null, $query);
    }
}
