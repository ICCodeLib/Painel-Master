<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Inventario — Módulo Inventário e Auditoria v1.0.1 (MIT)
 * Menu: Extras -> Inventário e Auditoria (rota "inventario", sem prefixo)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo
 * transita pelo Painel Master (index.php?api=modulos&route=inventario/...)
 * com a chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-inventario-auditoria_painel.json; a chave
 * nunca vai ao navegador). Contagem física (lista fotografada ou livre
 * por EAN/ID), verificação de divergências, ajuste de estoque só após
 * aprovação de admin (+ segunda aprovação de outro admin acima do
 * limite) e auditoria completa — regras todas no backend do Painel.
 */
class Inventario extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'inventario';
        $file = APPPATH . 'cache/pm_mapos-inventario-auditoria_painel.json';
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
     * ao navegador). Usuário sempre da sessão da base; aprovação é
     * reconferida pelo Painel no banco da base. Erro mostra a URL
     * chamada (sem a chave).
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
            $this->usuarioAtual(), ['slug' => 'mapos-inventario-auditoria', 'timeout' => 60]);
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

    /**
     * JS do modulo servido pela rota do controller (padrao TV v2.1.1 /
     * guia item 102): mesma origem (CSP script-src 'self'), sem
     * depender de a hospedagem servir a pasta assets/ da base. Le o
     * arquivo implantado em assets/js/pm_inventario.js (fonte unica; a
     * view tambem carrega o arquivo direto como reserva, com guarda
     * anti-dupla execucao no JS).
     */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_inventario.js';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* Inventario: JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    /**
     * A base envia Permissions-Policy: camera=() (seguranca_cabecalhos),
     * o que bloqueia o getUserMedia antes de o navegador pedir permissão
     * — era por isso (e pela falta do botão) que o leitor não abria no
     * celular. Na tela de contagem liberamos a câmera só p/ a própria
     * origem e media-src blob: na CSP, preservando o resto (padrão
     * Bancada/Etiquetas leitor_qr).
     */
    private function liberarCamera(): void
    {
        if (headers_sent()) return;
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=()', true);
        foreach (headers_list() as $linha) {
            if (stripos($linha, 'Content-Security-Policy:') !== 0) continue;
            $csp = trim(substr($linha, strlen('Content-Security-Policy:')));
            if (preg_match('/(^|;)\s*media-src\s[^;]*/', $csp)) {
                $csp = preg_replace('/(^|;)\s*media-src\s[^;]*/', '$1 media-src \'self\' blob:', $csp);
            } else {
                $csp .= "; media-src 'self' blob:";
            }
            header('Content-Security-Policy: ' . $csp, true);
            break;
        }
    }

    /** Lista resumida de balanços + novo balanço (lista ou livre). */
    public function index()
    {
        $r = $this->painel('inventario/listar', 'GET');
        $this->data['balancos'] = $r['ok'] ? ($r['data']['balancos'] ?? []) : [];
        $this->data['config'] = $r['ok'] ? (array)($r['data']['config'] ?? []) : [];
        $this->data['usuarioPainel'] = $r['ok'] ? (array)($r['data']['usuario'] ?? []) : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('inventario/inventario');
    }

    /** Balanço aberto: contagem, divergências, aprovação e auditoria. */
    public function detalhe($id = 0)
    {
        $this->liberarCamera();
        $id = (int)$id;
        $r = $this->painel('inventario/detalhe', 'GET', null, ['id' => $id]);
        $this->data['balanco'] = $r['ok'] ? (array)($r['data']['balanco'] ?? []) : [];
        $this->data['balancoId'] = $id;
        $this->data['config'] = $r['ok'] ? (array)($r['data']['config'] ?? []) : [];
        $this->data['usuarioPainel'] = $r['ok'] ? (array)($r['data']['usuario'] ?? []) : [];
        $this->data['etiquetasDisponivel'] = $r['ok'] && !empty($r['data']['etiquetas_disponivel']);
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('inventario/inventario_detalhe');
    }

    /** Relatórios de inventário/auditoria (só admin). */
    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        $inicio = trim((string)$this->input->get('inicio'));
        $fim = trim((string)$this->input->get('fim'));
        $query = [];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio)) $query['inicio'] = $inicio;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) $query['fim'] = $fim;
        $r = $this->painel('inventario/relatorios', 'GET', null, $query);
        $this->data['relatorios'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('inventario/inventario_relatorios');
    }

    // ---------------- Ajax (repassam ao Painel) ----------------

    /** Rota de estado p/ renovar CSRF após 403 sem JSON. */
    public function ajax_estado()
    {
        return $this->jsonOut(['ok' => true, 'data' => ['estado' => 'ok']]);
    }

    public function ajax_listar()
    {
        return $this->repassar('inventario/listar', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
            'status' => trim((string)$this->input->get('status')),
            'limite' => (int)$this->input->get('limite') ?: null,
        ]);
    }

    public function ajax_detalhe()
    {
        return $this->repassar('inventario/detalhe', 'GET', null, ['id' => (int)$this->input->get('id')]);
    }

    public function ajax_produtos()
    {
        return $this->repassar('inventario/produtos', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    public function ajax_criar()
    {
        return $this->repassar('inventario/criar', 'POST', $this->payload());
    }

    public function ajax_contar()
    {
        return $this->repassar('inventario/contar', 'POST', $this->payload());
    }

    public function ajax_item_remover()
    {
        return $this->repassar('inventario/item_remover', 'POST', $this->payload());
    }

    public function ajax_fechar_contagem()
    {
        return $this->repassar('inventario/fechar_contagem', 'POST', $this->payload());
    }

    public function ajax_reabrir()
    {
        return $this->repassar('inventario/reabrir', 'POST', $this->payload());
    }

    public function ajax_aprovar()
    {
        return $this->repassar('inventario/aprovar', 'POST', $this->payload());
    }

    public function ajax_recusar()
    {
        return $this->repassar('inventario/recusar', 'POST', $this->payload());
    }

    public function ajax_cancelar()
    {
        return $this->repassar('inventario/cancelar', 'POST', $this->payload());
    }

    public function ajax_aplicar()
    {
        return $this->repassar('inventario/aplicar', 'POST', $this->payload());
    }

    /** Exportar (csv/txt/edi/xls/pdf): Painel gera, aqui só baixa. */
    public function ajax_exportar()
    {
        $formato = strtolower(trim((string)$this->input->get('formato'))) ?: 'csv';
        $r = $this->painel('inventario/exportar', 'GET', null, [
            'id' => (int)$this->input->get('id'), 'formato' => $formato,
        ]);
        if (!$r['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $r['error']], 200);
        }
        $arquivo = (array)($r['data']['arquivo'] ?? []);
        $conteudo = base64_decode((string)($arquivo['conteudo_base64'] ?? ''), true);
        if ($conteudo === false) {
            return $this->jsonOut(['ok' => false, 'error' => 'Arquivo de exportação ilegível. Tente de novo.'], 200);
        }
        $nome = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($arquivo['nome'] ?? 'inventario.csv'));
        return $this->output
            ->set_content_type((string)($arquivo['mime'] ?? 'application/octet-stream'))
            ->set_header('Content-Disposition: attachment; filename="' . $nome . '"')
            ->set_header('Content-Length: ' . strlen($conteudo))
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output($conteudo);
    }

    public function ajax_importar_previa()
    {
        return $this->repassar('inventario/importar_previa', 'POST', $this->payload());
    }

    public function ajax_importar_aplicar()
    {
        return $this->repassar('inventario/importar_aplicar', 'POST', $this->payload());
    }

    public function ajax_desfazer()
    {
        return $this->repassar('inventario/desfazer', 'POST', $this->payload());
    }

    public function ajax_recontagem()
    {
        return $this->repassar('inventario/recontagem', 'POST', $this->payload());
    }

    public function ajax_equipamento_alerta()
    {
        return $this->repassar('inventario/equipamento_alerta', 'POST', $this->payload());
    }

    public function ajax_produto_cadastrar()
    {
        return $this->repassar('inventario/produto_cadastrar', 'POST', $this->payload());
    }

    public function ajax_relatorios()
    {
        $query = [];
        foreach (['inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $query[$k] = $v;
        }
        return $this->repassar('inventario/relatorios', 'GET', null, $query);
    }
}
