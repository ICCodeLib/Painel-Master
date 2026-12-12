<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Tutorial — Módulo Tutorial v1.0.1 (MIT)
 * Menu: Extras -> Tutorial (rota "tutorial", sem prefixo)
 *
 * SOMENTE APRESENTAÇÃO: lista de tours, estado e andamento vêm do
 * Painel Master (index.php?api=modulos&route=tutorial/...) com a
 * chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-tutorial_painel.json; a chave nunca vai
 * ao navegador). O motor do tour (tela escurecida + destaque no
 * recurso de verdade) é do Core: assets/js/pm_tutorial.js +
 * assets/css/pm_tutorial.css, distribuídos no deploy da central e
 * também servidos aqui em tutorial/asset_js (mesma origem, CSP
 * script-src 'self'). Tours são declarativos no registro central do
 * Core (lib/tutorial.php); este módulo só lista, oferece e guarda o
 * andamento por usuário (via Painel).
 */
class Tutorial extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'tutorial';
        $file = APPPATH . 'cache/pm_mapos-tutorial_painel.json';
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
            $this->usuarioAtual(), ['slug' => 'mapos-tutorial', 'timeout' => 30, 'usuario_na_query' => true]);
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
     * Motor do tour servido pela rota do controller (padrão guia
     * item 102): mesma origem (CSP script-src 'self'), sem depender
     * de a hospedagem servir assets/ da base. Lê o arquivo que o
     * Core distribui no deploy (assets/js/pm_tutorial.js, fonte
     * única no registro central); a view também carrega o arquivo
     * direto como reserva, com guarda anti-dupla execução no JS.
     */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_tutorial.js';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* Tutorial: motor nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    /** Lista resumida dos tutoriais que o usuário pode ver. */
    public function index()
    {
        $r = $this->painel('tutorial/lista', 'GET');
        $this->data['tours'] = $r['ok'] ? ($r['data']['tours'] ?? []) : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        $this->data['ehAdmin'] = !empty($this->data['usuario']['usuario_admin']);
        // Admin vê o andamento da equipe e pode resetar (o Painel
        // reconfere admin no banco da base).
        $this->data['equipe'] = null;
        if ($this->data['ehAdmin']) {
            $equipe = $this->painel('tutorial/equipe', 'GET');
            if ($equipe['ok']) $this->data['equipe'] = $equipe['data'];
        }
        $this->data['feedbackEquipe'] = $this->session->flashdata('pm_tutorial_feedback');
        return $this->renderPage('tutorial/tutorial');
    }

    /** Resetar andamento (form clássico, só admin; Painel reconfere). */
    public function equipe_resetar()
    {
        if (empty($this->usuarioAtual()['usuario_admin'])) {
            show_error('Somente administrador da base pode resetar tutoriais da equipe.', 403);
        }
        $corpo = [];
        $alvo = (int)$this->input->post('usuario_id_alvo');
        if ($alvo > 0) $corpo['usuario_id_alvo'] = $alvo;
        $tour = trim((string)$this->input->post('tour'));
        if ($tour !== '') $corpo['tour'] = $tour;
        $r = $this->painel('tutorial/resetar', 'POST', $corpo);
        $this->session->set_flashdata('pm_tutorial_feedback', $r['ok']
            ? ($r['data']['mensagem'] ?? 'Andamento resetado.')
            : ('Não resetou: ' . $r['error']));
        redirect(site_url('tutorial'));
    }

    // ---------------- Ajax (repassam ao Painel) ----------------

    /** Estado do tour p/ a oferta da primeira vez (motor JS chama). */
    public function ajax_estado()
    {
        return $this->repassar('tutorial/estado', 'GET', null, [
            'tour' => trim((string)$this->input->get('tour')),
        ]);
    }

    /** Guarda concluído/pulado/ofertado do usuário. */
    public function ajax_marcar()
    {
        return $this->repassar('tutorial/marcar', 'POST', $this->payload());
    }

    public function ajax_lista()
    {
        return $this->repassar('tutorial/lista', 'GET');
    }

    /** Andamento da equipe (só admin; Painel reconfere). */
    public function ajax_equipe()
    {
        return $this->repassar('tutorial/equipe', 'GET');
    }
}
