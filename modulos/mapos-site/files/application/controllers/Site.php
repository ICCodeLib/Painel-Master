<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Site — Módulo Site v1.0.1 (MIT)
 * Menu: Extras -> Site (rota "site", sem prefixo, tela única)
 *
 * SOMENTE APRESENTAÇÃO: configuração, orçamentos e relatórios vêm do
 * Painel Master (index.php?api=modulos&route=site/...) com a chave da
 * instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-site_painel.json; a chave nunca vai ao
 * navegador). A página pública (files/site/index.php) é standalone e
 * fala com o Painel só com a chave pública do site — sem credencial
 * interna. Contrato das rotas em docs/FLUXOS.md.
 */
class Site extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'site';
        $file = APPPATH . 'cache/pm_mapos-site_painel.json';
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
            $this->usuarioAtual(), ['slug' => 'mapos-site', 'timeout' => 30]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    private $ajudaCache = null;

    private function ajudaDoModulo()
    {
        if ($this->ajudaCache !== null) return $this->ajudaCache;
        $r = $this->painel('config');
        $this->ajudaCache = (!empty($r['ok']) && is_array($r['data']['ajuda'] ?? null))
            ? $r['data']['ajuda'] : [];
        return $this->ajudaCache;
    }

    private function renderPage($viewName)
    {
        $this->data['view'] = $viewName;
        $this->data['pmAjuda'] = $this->ajudaDoModulo();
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

    /**
     * JS da tela servido pela rota do controller (mesma origem, CSP
     * script-src 'self'), sem depender de a hospedagem servir assets/.
     * Lê o arquivo implantado (fonte única; a view também carrega o
     * arquivo como reserva, com guarda anti-dupla execução no JS).
     */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_site.js';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* Site: JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    /** Tela única: assistente na primeira vez; depois as abas. */
    public function index()
    {
        $r = $this->painel('site/estado', 'GET');
        $this->data['estado'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('site/site');
    }

    // ---------------- Ajax (repassam ao Painel) ----------------

    /** Estado atual (também renova o CSRF após 403 sem JSON). */
    public function ajax_estado()
    {
        return $this->repassar('site/estado', 'GET');
    }

    /** Salvar/publicar a configuração do site. */
    public function ajax_configurar()
    {
        return $this->repassar('site/configurar', 'POST', $this->payload());
    }

    /** Mudar o status de um orçamento (novo/atendido/arquivado). */
    public function ajax_orcamento_status()
    {
        return $this->repassar('site/orcamento_status', 'POST', $this->payload());
    }

    /** Importar imagem p/ a biblioteca do site (base64, via Painel). */
    public function ajax_midia_upload()
    {
        return $this->repassar('site/midia/upload', 'POST', $this->payload());
    }

    /** Apagar imagem da biblioteca do site. */
    public function ajax_midia_excluir()
    {
        return $this->repassar('site/midia/excluir', 'POST', $this->payload());
    }

    /** Visitas e orçamentos resumidos. */
    public function ajax_relatorios()
    {
        return $this->repassar('site/relatorios', 'GET');
    }

    /** Orçamentos com busca/filtro (nome, telefone, status, período). */
    public function ajax_orcamentos()
    {
        return $this->repassar('site/orcamentos', 'GET', null, [
            'busca' => mb_substr(trim((string)$this->input->get('busca')), 0, 120),
            'status' => trim((string)$this->input->get('status')),
            'origem' => trim((string)$this->input->get('origem')),
            'inicio' => trim((string)$this->input->get('inicio')),
            'fim' => trim((string)$this->input->get('fim')),
            'limite' => (int)$this->input->get('limite'),
            'offset' => (int)$this->input->get('offset'),
        ]);
    }

    public function ajax_orcamentos_exportar()
    {
        $formato = strtolower(trim((string)$this->input->get('formato'))) === 'xls' ? 'xls' : 'csv';
        return $this->baixarArquivo('site/orcamentos/exportar', [
            'formato' => $formato,
            'busca' => mb_substr(trim((string)$this->input->get('busca')), 0, 120),
            'status' => trim((string)$this->input->get('status')),
            'inicio' => trim((string)$this->input->get('inicio')),
            'fim' => trim((string)$this->input->get('fim')),
        ], 'Não foi possível exportar os orçamentos.');
    }

    /** Virar cliente/OS/pedido (uma vez por destino, sem duplicar). */
    public function ajax_orcamento_converter()
    {
        return $this->repassar('site/orcamento_converter', 'POST', $this->payload());
    }

    /** Nova chave pública (invalida a anterior; aparece só agora). */
    public function ajax_chave_gerar()
    {
        return $this->repassar('site/chave/gerar', 'POST', $this->payload());
    }

    /** Conferir DNS/SSL do domínio público. */
    public function ajax_dominio_conferir()
    {
        return $this->repassar('site/dominio/conferir', 'POST', $this->payload());
    }

    /** Pacote pronto p/ hospedar em outro domínio (ZIP). */
    public function ajax_pacote()
    {
        return $this->baixarArquivo('site/pacote', [],
            'Não foi possível gerar o pacote para outro domínio.');
    }

    private function baixarArquivo(string $route, array $query, string $erro)
    {
        $r = $this->painel($route, 'GET', null, $query);
        $arq = $r['data']['arquivo'] ?? null;
        if (empty($r['ok']) || !$arq || empty($arq['conteudo_base64'])) {
            return $this->jsonOut(['ok' => false,
                'error' => $r['error'] ?? $erro], 200);
        }
        return $this->output->set_content_type($arq['mime'] ?? 'application/octet-stream')
            ->set_header('Content-Disposition: attachment; filename="'
                . ($arq['nome'] ?? 'arquivo') . '"')
            ->set_output(base64_decode((string)$arq['conteudo_base64']));
    }
}
