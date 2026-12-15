<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller PÚBLICO: Entregador_app — app do entregador (v3.2.8, MIT)
 * Autor: Edgar Meireles.
 *
 * Acesso específico instalável (PWA identidade própria) só de
 * Entregas, em /entregador (pasta física, padrão TV): login próprio
 * do entregador (definido pelo admin em Entregas → Entregadores →
 * Acesso ao app), token revogável validado no Painel, só os dados
 * dele (fila do dia, rota, aceitar/iniciar/concluir, valores,
 * perfil, histórico). Fora do permissions_map, como o Tv_exibir:
 * a autenticação é do entregador, no Painel (rotas entregas/app/*);
 * a chave do módulo nunca vai ao navegador.
 */
class Entregador_app extends CI_Controller
{
    private $painelUrl = '';
    private $moduleKey = '';
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.2';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $file = APPPATH . 'cache/pm_mapos-entregas_painel.json';
        if (is_file($file)) {
            $cfg = json_decode((string)file_get_contents($file), true) ?: [];
            $this->painelUrl = rtrim(trim((string)($cfg['painel_url'] ?? '')), '/');
            $this->moduleKey = trim((string)($cfg['module_key'] ?? ''));
        }
    }

    /** /entregador/<metodo> e /entregador_app/<metodo> caem aqui. */
    public function _remap($method, $params = [])
    {
        $method = (string)$method;
        $mapa = [
            'index' => 'index', '' => 'index',
            'manifest' => 'manifest', 'manifest.webmanifest' => 'manifest',
            'sw' => 'sw', 'sw.js' => 'sw',
            'asset_js' => 'asset_js', 'asset_css' => 'asset_css',
            'ajax_login' => 'ajax_login', 'ajax_logout' => 'ajax_logout',
            'ajax_fila' => 'ajax_fila', 'ajax_aceitar' => 'ajax_aceitar',
            'ajax_iniciar' => 'ajax_iniciar', 'ajax_concluir' => 'ajax_concluir',
            'ajax_valores' => 'ajax_valores', 'ajax_perfil' => 'ajax_perfil',
            'ajax_historico' => 'ajax_historico', 'ajax_estado' => 'ajax_estado',
            'ajax_posicao' => 'ajax_posicao',
            'ajax_selecionar' => 'ajax_selecionar',
            'ajax_rota_sugerida' => 'ajax_rota_sugerida',
            'ajax_rota_sugestao_decidir' => 'ajax_rota_sugestao_decidir',
            'ajax_troco_confirmar' => 'ajax_troco_confirmar',
            'ajax_vale' => 'ajax_vale',
            'ajax_vale_aceitar' => 'ajax_vale_aceitar',
            'ajax_vale_recusar' => 'ajax_vale_recusar',
            'ajax_alertas' => 'ajax_alertas',
            'ajax_alerta_responder' => 'ajax_alerta_responder',
        ];
        if (!isset($mapa[$method])) {
            // Rota do app que não existe: JSON curto e claro p/ o
            // entregador, nunca a página 404 crua da base. Endereço
            // digitado errado (sem ajax_) abre o app normalmente.
            if (strpos($method, 'ajax_') === 0 || strpos($method, 'asset_') === 0) {
                return $this->jsonOut(['ok' => false,
                    'error' => 'Este endereço do app não existe (404). Feche e abra de novo pelo link /entregador/ da loja; se repetir, avise o administrador para reimplantar o módulo Entregas.'], 404);
            }
            return $this->index();
        }
        $destino = $mapa[$method];
        return $this->$destino(...$params);
    }

    /** Ponte app->Painel: helper único do Core (HMAC, erro genérico). */
    private function painel(string $route, string $method = 'GET', ?array $body = null, array $query = []): array
    {
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) {
            return ['ok' => false, 'error' => 'Serviço indisponível agora. Tente de novo; se repetir, avise o administrador.'];
        }
        require_once $helper;
        $cfg = ['painel_url' => $this->painelUrl, 'module_key' => $this->moduleKey]
            + (array)(pm_painel_cfg('mapos-entregas') ?? []);
        $r = pm_painel_chamar($cfg, $route, $method, $body, $query, [], [
            'slug' => 'mapos-entregas', 'timeout' => 60,
            'mensagem_sem_config' => 'App sem configuração do Painel. Peça ao administrador para reimplantar o módulo Entregas.',
        ]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    private function jsonOut(array $payload, int $status = 200)
    {
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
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
            return $this->jsonOut(['ok' => false, 'error' => $res['error']], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    private function token(): string
    {
        $t = trim((string)($this->payload()['token'] ?? $this->input->get('token') ?? ''));
        return preg_match('/^[a-f0-9]{64}$/', $t) ? $t : '';
    }

    public function index()
    {
        // Câmera p/ foto do comprovante + geolocalização opcional.
        if (method_exists($this, 'output')) {
            $this->output->set_header("Permissions-Policy: camera=(self), geolocation=(self)");
        }
        $this->load->view('entregas/entregador_app', [
            'pmInfo' => ['painel_versao' => null,
                'modulo_versao' => self::MODULO_VERSAO,
                'conectado' => $this->painelUrl !== ''],
        ]);
    }

    /** Manifest PWA identidade própria (ícone/nome do entregador). */
    public function manifest()
    {
        $base = rtrim((string)base_url(), '/');
        $manifest = [
            'name' => 'Entregador',
            'short_name' => 'Entregador',
            'description' => 'Fila de entregas, rota, valores e perfil do entregador.',
            'start_url' => $base . '/entregador/',
            'scope' => $base . '/entregador/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#1f1633',
            'theme_color' => '#1f1633',
            'icons' => [[
                'src' => $base . '/assets/img/favicon.png',
                'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any',
            ]],
        ];
        return $this->output->set_content_type('application/manifest+json')
            ->set_output(json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Service worker: só casca offline (nunca dados logados). */
    public function sw()
    {
        $js = "var C='pm-entregador-v1';"
            . "self.addEventListener('install',function(e){self.skipWaiting();});"
            . "self.addEventListener('activate',function(e){e.waitUntil(clients.claim());});"
            . "self.addEventListener('fetch',function(e){"
            . "if(e.request.method!=='GET')return;"
            . "e.respondWith(fetch(e.request).catch(function(){"
            . "return new Response('Sem internet. Confira a conexão e tente de novo.',"
            . "{headers:{'Content-Type':'text/plain; charset=utf-8'}});}));});";
        return $this->output->set_content_type('application/javascript')
            ->set_header('Cache-Control: no-cache')
            ->set_header('Service-Worker-Allowed: ' . rtrim((string)base_url(), '/') . '/entregador/')
            ->set_output($js);
    }

    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_entregador_app.js';
        return $this->output->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output(is_file($file) ? (string)file_get_contents($file)
                : '/* App do entregador: JS não implantado. Reimplante pelo Painel Master. */');
    }

    public function asset_css()
    {
        $file = APPPATH . '../assets/css/pm_entregador_app.css';
        return $this->output->set_content_type('text/css')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output(is_file($file) ? (string)file_get_contents($file) : '');
    }

    public function ajax_estado()
    {
        return $this->jsonOut(['ok' => true, 'data' => ['estado' => 'ok']]);
    }

    public function ajax_login()
    {
        $b = $this->payload();
        return $this->repassar('entregas/app/login', 'POST', [
            'login' => (string)($b['login'] ?? ''),
            'senha' => (string)($b['senha'] ?? ''),
        ]);
    }

    public function ajax_logout()
    {
        return $this->repassar('entregas/app/logout', 'POST', ['token' => $this->token()]);
    }

    public function ajax_fila()
    {
        return $this->repassar('entregas/app/fila', 'GET', null, ['token' => $this->token()]);
    }

    public function ajax_aceitar()
    {
        $b = $this->payload();
        return $this->repassar('entregas/app/aceitar', 'POST',
            ['token' => $this->token(), 'id' => (int)($b['id'] ?? 0)]);
    }

    public function ajax_iniciar()
    {
        $b = $this->payload();
        $body = ['token' => $this->token(), 'id' => (int)($b['id'] ?? 0)];
        if (isset($b['troco_confirmado'])) $body['troco_confirmado'] = $b['troco_confirmado'];
        if (isset($b['troco_confirmado_valor'])) $body['troco_confirmado_valor'] = $b['troco_confirmado_valor'];
        return $this->repassar('entregas/app/iniciar', 'POST', $body);
    }

    /** Ordem sugerida: GET pendente; POST {ids} gera nova. */
    public function ajax_rota_sugerida()
    {
        if (strtoupper((string)$this->input->method()) === 'POST') {
            $b = $this->payload();
            $b['token'] = $this->token();
            return $this->repassar('entregas/app/rota_sugerida', 'POST', $b);
        }
        return $this->repassar('entregas/app/rota_sugerida', 'GET', null,
            ['token' => $this->token()]);
    }

    public function ajax_rota_sugestao_decidir()
    {
        $b = $this->payload();
        $b['token'] = $this->token();
        return $this->repassar('entregas/app/rota_sugerida/decidir', 'POST', $b);
    }

    /** Entregador confirma que saiu com o troco a levar. */
    public function ajax_troco_confirmar()
    {
        $b = $this->payload();
        $b['token'] = $this->token();
        return $this->repassar('entregas/app/troco_confirmar', 'POST', $b);
    }

    /** Vale: ver saldo/vales (GET) e pedir pelas mensagens (POST). */
    public function ajax_vale()
    {
        if (strtoupper((string)$this->input->method()) === 'POST') {
            $b = $this->payload();
            $b['token'] = $this->token();
            return $this->repassar('entregas/app/vale', 'POST', $b);
        }
        return $this->repassar('entregas/app/vale', 'GET', null,
            ['token' => $this->token()]);
    }

    public function ajax_vale_aceitar()
    {
        $b = $this->payload();
        $b['token'] = $this->token();
        return $this->repassar('entregas/app/vale_aceitar', 'POST', $b);
    }

    public function ajax_vale_recusar()
    {
        $b = $this->payload();
        $b['token'] = $this->token();
        return $this->repassar('entregas/app/vale_recusar', 'POST', $b);
    }

    /** Trocar manualmente a entrega atual/próxima da rota. */
    public function ajax_selecionar()
    {
        $b = $this->payload();
        return $this->repassar('entregas/app/selecionar', 'POST',
            ['token' => $this->token(), 'id' => (int)($b['id'] ?? $b['entrega_id'] ?? 0)]);
    }

    public function ajax_concluir()
    {
        $b = $this->payload();
        $b['token'] = $this->token();
        return $this->repassar('entregas/app/concluir', 'POST', $b);
    }

    /** Alertas da loja p/ este entregador (confirmar/recusar/responder). */
    public function ajax_alertas()
    {
        return $this->repassar('entregas/app/alertas', 'GET', null,
            ['token' => $this->token()]);
    }

    public function ajax_alerta_responder()
    {
        $b = $this->payload();
        return $this->repassar('entregas/app/alerta_responder', 'POST', [
            'token' => $this->token(),
            'id' => (int)($b['id'] ?? 0),
            'acao' => (string)($b['acao'] ?? ''),
            'texto' => (string)($b['texto'] ?? ''),
        ]);
    }

    public function ajax_valores()
    {
        return $this->repassar('entregas/app/valores', 'GET', null, ['token' => $this->token()]);
    }

    public function ajax_perfil()
    {
        if (strtoupper((string)$this->input->method()) === 'POST') {
            $b = $this->payload();
            $b['token'] = $this->token();
            return $this->repassar('entregas/app/perfil', 'POST', $b);
        }
        return $this->repassar('entregas/app/perfil', 'GET', null, ['token' => $this->token()]);
    }

    public function ajax_historico()
    {
        return $this->repassar('entregas/app/historico', 'GET', null, ['token' => $this->token()]);
    }

    /**
     * Posição do GPS durante entrega a caminho (rastreamento em
     * tempo real). Só repassa números validados; quem decide se há
     * entrega ativa é o Painel: 409 = sem entrega ativa e o app para
     * de enviar (o status é propagado ao navegador, diferente dos
     * demais repasses, que respondem 200 com ok=false).
     */
    public function ajax_posicao()
    {
        $b = $this->payload();
        $num = static function ($v, float $min, float $max) {
            if ($v === null || $v === '' || !is_numeric($v)) return null;
            $n = (float)$v;
            return ($n < $min || $n > $max) ? null : $n;
        };
        $lat = $num($b['latitude'] ?? null, -90, 90);
        $lng = $num($b['longitude'] ?? null, -180, 180);
        if ($lat === null || $lng === null) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Posição inválida.'], 422);
        }
        $bateria = $num($b['bateria_pct'] ?? null, 0, 100);
        $res = $this->painel('entregas/app/posicao', 'POST', [
            'token' => $this->token(),
            'latitude' => $lat,
            'longitude' => $lng,
            'precisao_m' => $num($b['precisao_m'] ?? null, 0, 100000),
            'velocidade_kmh' => $num($b['velocidade_kmh'] ?? null, 0, 300),
            'direcao' => $num($b['direcao'] ?? null, 0, 360),
            'bateria_pct' => $bateria === null ? null : (int)round($bateria),
        ]);
        if (!$res['ok']) {
            $status = (int)($res['status'] ?? 0);
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                'code' => (string)($res['code'] ?? '')],
                $status === 409 ? 409 : 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }
}
