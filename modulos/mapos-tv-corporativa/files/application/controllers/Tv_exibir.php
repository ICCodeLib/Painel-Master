<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller PÚBLICO: Tv_exibir — página só-TV (v1.5.0, MIT)
 * Autor: Edgar Meireles.
 *
 * EXCEÇÃO DECLARADA (padrão Site público / Pdv_caixa): estende
 * CI_Controller, fora do permissions_map, sem sessão/login da base.
 * A página só exibe a TV Corporativa do dispositivo vinculado:
 * pede PIN numérico (código do dispositivo + PIN) ou código/QR de
 * vínculo gerado no admin, guarda o token de sessão do dispositivo
 * no navegador (localStorage) e mostra campanha/playlist resolvida
 * pelo Painel. Nenhum outro dado da base é acessível por aqui.
 *
 * Dados sempre pelo Painel Master nas rotas PÚBLICAS tv/vincular,
 * tv/exibir, tv/heartbeat e tv/exibir/registrar — SEM chave de
 * módulo (a chave nunca vai ao navegador). A autenticação é do
 * dispositivo (PIN/código/token), validada no Painel com limite de
 * tentativas e sessão revogável no admin. O IP/UA reais do aparelho
 * são declarados ao Painel (dispositivo_ip/dispositivo_ua), pois
 * quem chama o Painel é o servidor da base.
 *
 * v1.5.0: tv/exibir e tv/heartbeat trazem 'comunicacao' (chamada do
 * caixa e mensagem do administrador); a tela mostra em tela cheia
 * com som e o botão Confirmar/Recusar/Fechar chama ajax_acao, que
 * repassa a comunicacao/acao server-side com a chave do módulo
 * gravada no deploy (a rota pública do navegador não tem chave) e o
 * token da sessão do dispositivo para o Painel validar o aparelho.
 * A chave continua fora do navegador.
 *
 * NUNCA pede geolocalização ao aparelho (TV antiga perguntava e
 * travava em tela azul/vazia): clima vem do servidor/config pelo
 * Painel e Permissions-Policy fecha geolocation=(). Coordenadas
 * que algum cliente antigo mandar são descartadas aqui.
 * A leitura do QR é feita pela câmera do próprio dispositivo
 * (o QR abre esta página já com ?vinculo=TOKEN).
 *
 * Exibição em regiões (principal/lateral/rodapé) com HTML padrão
 * renderizado no servidor: associação (QR+código de 6 dígitos) e
 * clima já vêm no HTML inicial quando o Painel responde rápido;
 * sem JS, meta refresh recarrega. JS próprio ES5 da exibição
 * (assets/js/pm_tv_exibicao.js) servido por asset_js().
 */
class Tv_exibir extends CI_Controller
{
    private $painelUrl = '';
    private $moduleKey = '';
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $file = APPPATH . 'cache/pm_mapos-tv-corporativa_painel.json';
        if (is_file($file)) {
            $cfg = json_decode((string)file_get_contents($file), true) ?: [];
            $this->painelUrl = rtrim(trim((string)($cfg['painel_url'] ?? '')), '/');
            // Chave só server-side, só para comunicacao/acao (v1.5.0);
            // nunca é impressa na página nem volta ao navegador.
            $this->moduleKey = trim((string)($cfg['module_key'] ?? ''));
        }
    }

    /** Página só-TV: vínculo (PIN/código/QR) + exibição fullscreen. */
    public function index()
    {
        $this->liberarMidiaEGeo();
        $vinculo = trim((string)$this->input->get('vinculo'));
        if (!preg_match('/^tv1\.\d+\.[a-f0-9]{32,}$/', $vinculo)) $vinculo = '';
        $codigo = strtoupper(trim((string)$this->input->get('codigo')));
        if (!preg_match('/^\d+-[A-Z2-9]{4,12}$/', $codigo)) $codigo = '';
        $this->load->view('tv_corporativa/tv_corporativa_exibir', [
            'vinculo' => $vinculo,
            'codigo' => $codigo,
            'assoc' => $this->associacaoInicial($vinculo, $codigo),
            'climaTexto' => $this->climaTextoInicial(),
            'pmInfo' => [
                'painel_versao' => null,
                'modulo_versao' => self::MODULO_VERSAO,
                'conectado' => $this->painelUrl !== '',
            ],
        ]);
    }


    /**
     * JS da EXIBICAO servido pela rota do controller: mesma origem
     * (CSP script-src 'self'), sem depender de a hospedagem servir
     * a pasta assets/ da base. Arquivo proprio ES5 da tela da TV
     * (assets/js/pm_tv_exibicao.js, separado do JS do admin; a view
     * tambem carrega o arquivo direto como reserva, com guarda
     * anti-dupla execucao). Deploy antigo sem o arquivo cai no JS
     * compartilhado anterior. Cache curto + ?v=filemtime na view.
     */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_tv_exibicao.js';
        if (!is_file($file)) {
            $file = APPPATH . '../assets/js/pm_tv_corporativa.js';
        }
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* TV Corporativa: JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    // ------------------------------------------------------------------
    // Ajax públicos (repassam às rotas públicas do Painel, sem chave)
    // ------------------------------------------------------------------

    /** Clima da lateral/rodapé (localização configurada via Painel). */
    public function ajax_clima()
    {
        return $this->jsonOut(['ok' => true,
            'data' => ['clima' => $this->climaDoPainel(15)]]);
    }

    /** Clima cru do Painel (servidor/config; nunca do aparelho). */
    /** Clima cru do Painel (servidor/config; nunca do aparelho). */
    private function climaDoPainel(int $timeout): ?array
    {
        if ($this->painelUrl === '' || $this->moduleKey === '') return null;
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) return null;
        require_once $helper;
        $cfg = ['painel_url' => $this->painelUrl, 'module_key' => $this->moduleKey]
            + (array)(pm_painel_cfg('mapos-tv-corporativa') ?? []);
        $r = pm_painel_chamar($cfg, 'tv/clima', 'GET', null, [], [], [
            'slug' => 'mapos-tv-corporativa', 'timeout' => $timeout,
        ]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        $clima = $r['data']['clima'] ?? null;
        return !empty($r['ok']) && is_array($clima) ? $clima : null;
    }

    /** Texto curto do clima p/ o HTML inicial (lateral/rodapé). */
    private function climaTextoInicial(): string
    {
        $clima = $this->climaDoPainel(3);
        if (!$clima || !isset($clima['temp'])) return '';
        $codigo = (int)($clima['codigo'] ?? -1);
        $rotulo = $codigo === 0 ? 'Ensolarado'
            : ($codigo === 1 || $codigo === 2 ? 'Parcialmente nublado'
            : ($codigo === 3 ? 'Nublado'
            : ($codigo === 45 || $codigo === 48 ? 'Neblina'
            : ($codigo >= 51 && $codigo <= 57 ? 'Garoa'
            : ($codigo >= 61 && $codigo <= 67 ? 'Chuva'
            : ($codigo >= 71 && $codigo <= 77 ? 'Neve'
            : ($codigo >= 80 && $codigo <= 82 ? 'Pancadas de chuva'
            : ($codigo >= 95 ? 'Tempestade' : 'Tempo'))))))));
        $partes = [$rotulo . ' ' . (int)round((float)$clima['temp']) . '°C'];
        if (isset($clima['min'], $clima['max'])) {
            $partes[] = (int)round((float)$clima['min']) . '°/'
                . (int)round((float)$clima['max']) . '°';
        }
        if (isset($clima['chuva_chance'])) {
            $partes[] = 'chuva ' . (int)$clima['chuva_chance'] . '%';
        }
        if (!empty($clima['cidade'])) $partes[] = (string)$clima['cidade'];
        return implode(' · ', $partes);
    }

    /**
     * Associação já no HTML inicial (QR + código de 6 dígitos sem
     * login e mesmo sem JS): pede o código ao Painel server-side
     * com o identificador persistente do aparelho (cookie, sem geolocalização)
     * e embute o PNG do QR em data URI. TV já vinculada (cookie que
     * o JS grava ao vincular) ou com vínculo/código na URL não gera
     * código à toa. Falha/timeout curto: página abre igual, o JS
     * pede o código pelo ajax_associacao_iniciar.
     */
    private function associacaoInicial(string $vinculo, string $codigo): array
    {
        if ($vinculo !== '' || $codigo !== ''
            || !empty($_COOKIE['pm_tv_vinculada'])
            || $this->painelUrl === '' || $this->moduleKey === '') {
            return [];
        }
        // Reusa a associação guardada em cookie neste aparelho:
        // gerar código novo a cada abertura cancelava a pendente
        // anterior (mesmo fingerprint) e, se o admin já tinha
        // vinculado, a TV mostrava QR novo e nunca reconhecia o
        // vínculo. Com o token guardado, confere o status: pendente
        // mostra o MESMO código/QR; associada entra direto (o JS
        // busca a sessão com o token); expirada gera outra.
        $guardada = json_decode(base64_decode(
            (string)($_COOKIE['pm_tv_assoc'] ?? ''), true) ?: '', true);
        if (is_array($guardada)
            && preg_match('/^\d{6}$/', (string)($guardada['codigo'] ?? ''))
            && preg_match('/^tva1\.\d+\.[a-f0-9]{64}$/',
                (string)($guardada['token_associacao'] ?? ''))
            && (int)($guardada['expira_em_ms'] ?? 0) > time() * 1000 + 5000) {
            $st = $this->painelJson('tv/associacao/status', [
                'token_associacao' => (string)$guardada['token_associacao'],
                'codigo' => (string)$guardada['codigo'],
            ], true, 4);
            $statusAssoc = $st['ok']
                ? (string)($st['data']['status'] ?? '') : 'pendente';
            if ($statusAssoc === 'associada' || $statusAssoc === 'pendente') {
                $guardada['associada'] = $statusAssoc === 'associada';
                $guardada['qr_data_uri'] = $this->qrAssociacaoDataUri(
                    (string)($guardada['qr_token'] ?? ''));
                return $guardada;
            }
        }
        // Identificador persistente do aparelho (cookie): é ele que
        // diz ao Painel que é o mesmo equipamento ao reassociar.
        // Antes era srv- (IP+UA), que muda com o IP e repete em TVs
        // iguais na mesma rede — cada abertura podia cadastrar outra.
        $fingerprint = $this->identificadorAparelho();
        $res = $this->painelJson('tv/associacao/iniciar', [
            'fingerprint' => $fingerprint,
            'geo_status' => 'indisponivel',
        ], true, 4);
        if (!$res['ok']) return [];
        $dados = (array)$res['data'];
        $codigoAssoc = preg_replace('/\D/', '', (string)($dados['codigo'] ?? ''));
        if (!preg_match('/^\d{6}$/', (string)$codigoAssoc)) return [];
        $seg = (int)($dados['expira_segundos'] ?? $dados['expira'] ?? 0);
        $expiraMs = $seg > 0 && $seg < 86400
            ? (time() + $seg) * 1000
            : (int)(strtotime((string)($dados['expira_em'] ?? '')) ?: 0) * 1000;
        $qrToken = (string)($dados['qr_token'] ?? '');
        $assoc = [
            'codigo' => $codigoAssoc,
            'token_associacao' => (string)($dados['token_associacao'] ?? ''),
            'qr_token' => $qrToken,
            'expira_em_ms' => $expiraMs,
            'qr_data_uri' => $this->qrAssociacaoDataUri($qrToken),
        ];
        // Guarda neste aparelho p/ reabrir com o mesmo código/token
        // (ver reuso acima); some ao vincular/expirar.
        if (!headers_sent()) {
            setcookie('pm_tv_assoc', base64_encode(json_encode([
                'codigo' => $assoc['codigo'],
                'token_associacao' => $assoc['token_associacao'],
                'qr_token' => $assoc['qr_token'],
                'expira_em_ms' => $assoc['expira_em_ms'],
            ])), [
                'expires' => time() + 3600, 'path' => '/',
                'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        return $assoc;
    }

    private function qrAssociacaoDataUri(string $qrToken): string
    {
        if (!preg_match('/^tvaq1\.\d+\.[a-f0-9]{64}$/', $qrToken)
            || !class_exists('Mpdf\\QrCode\\QrCode')
            || !class_exists('Mpdf\\QrCode\\Output\\Png')) {
            return '';
        }
        try {
            $png = (new Mpdf\QrCode\Output\Png())->output(
                new Mpdf\QrCode\QrCode(
                    site_url('tv_corporativa') . '?associar=' . urlencode($qrToken),
                    'M'),
                360, [255, 255, 255], [0, 0, 0], 9);
            return 'data:image/png;base64,' . base64_encode($png);
        } catch (Throwable $e) {
            return '';
        }
    }

    public function ajax_vincular()
    {
        $p = $this->payload();
        return $this->repassarPublico('tv/vincular', [
            'codigo_dispositivo' => strtoupper(trim((string)($p['codigo_dispositivo'] ?? ''))),
            'pin' => trim((string)($p['pin'] ?? '')),
            'codigo_vinculo' => strtoupper(trim((string)($p['codigo_vinculo'] ?? ''))),
            'token_vinculo' => trim((string)($p['token_vinculo'] ?? '')),
            'fingerprint' => $this->fingerprint($p),
            'geo_status' => 'indisponivel',
        ]);
    }

    /**
     * Associação simples: a TV pede um código de 6 dígitos e aguarda
     * o admin associar (Inserir + nome/grupo/tipo/código) ou
     * escanear o QR de auto-associação (qr_url abre o admin com
     * ?associar=TOKEN). Contratos Painel (Parte A):
     *  POST tv/associacao/iniciar {fingerprint, geo_*}
     *       -> {codigo, codigo_formatado, token_associacao, qr_token,
     *           qr_url, expira_em, expira_segundos, poll_segundos}
     *  POST tv/associacao/status {codigo|token_associacao, fingerprint}
     *       -> {status, associado, token?, dispositivo?, config?}
     * Quem chama o Painel é este controller, com a chave do módulo
     * server-side (identifica a instalação; chave nunca vai ao
     * navegador). Sem associação, a tela mantém o caminho legado
     * (PIN/código do admin).
     */
    public function ajax_associacao_iniciar()
    {
        $p = $this->payload();
        $res = $this->painelJson('tv/associacao/iniciar', [
            'fingerprint' => $this->fingerprint($p),
            'geo_status' => 'indisponivel',
        ], true);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                'code' => $res['code'] ?? '', 'status' => $res['status'] ?? 200], 200);
        }
        $dados = (array)$res['data'];
        $dados['qr_url'] = site_url('tv_corporativa') . '?associar='
            . urlencode((string)($dados['qr_token'] ?? ''));
        $dados['url_tv'] = base_url('tv');
        return $this->jsonOut(['ok' => true, 'data' => $dados]);
    }

    public function ajax_associacao_status()
    {
        $p = $this->payload();
        return $this->repassarComChave('tv/associacao/status', [
            'token_associacao' => trim((string)($p['token_associacao'] ?? '')),
            'codigo' => preg_replace('/\D/', '', (string)($p['codigo'] ?? '')),
            'fingerprint' => $this->fingerprint($p),
            'geo_status' => 'indisponivel',
        ]);
    }

    /**
     * PNG do QR de auto-associação (qr_url do iniciar), gerado na
     * base. Aceita só o qr_token emitido pelo Painel.
     */
    public function ajax_qr_associacao()
    {
        $p = $this->payload();
        // GET ?qr_token= p/ <img src> direto (TV antiga sem blob);
        // POST com payload continua valendo.
        $qrToken = trim((string)($p['qr_token']
            ?? $this->input->get('qr_token') ?? ''));
        if (!preg_match('/^tvaq1\.\d+\.[a-f0-9]{64}$/', $qrToken)) {
            return $this->jsonOut(['ok' => false,
                'error' => 'QR de associação inválido: gere um código novo na TV.'], 200);
        }
        if (!class_exists('Mpdf\\QrCode\\QrCode') || !class_exists('Mpdf\\QrCode\\Output\\Png')) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Biblioteca de QR (mpdf/qrcode) não encontrada nesta base; use o código de 6 dígitos.'], 200);
        }
        $texto = site_url('tv_corporativa') . '?associar=' . urlencode($qrToken);
        try {
            $png = (new Mpdf\QrCode\Output\Png())->output(
                new Mpdf\QrCode\QrCode($texto, 'M'), 360, [255, 255, 255], [0, 0, 0], 9);
        } catch (Throwable $e) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Falha ao gerar o QR: ' . $e->getMessage()
                    . ' Use o código de 6 dígitos.'], 200);
        }
        return $this->output->set_status_header(200)
            ->set_content_type('image/png')
            ->set_header('X-CSRF-Hash: ' . $this->security->get_csrf_hash())
            ->set_output($png);
    }

    /** QR PNG publico SO da URL basica desta TV (sem segredo). */
    public function ajax_qr_publico()
    {
        $texto = base_url('tv');
        if (!class_exists('Mpdf\\QrCode\\QrCode') || !class_exists('Mpdf\\QrCode\\Output\\Png')) {
            return $this->jsonOut(['ok' => false,
                'error' => 'QR indisponível nesta base; use o código e o endereço.'], 200);
        }
        try {
            $png = (new Mpdf\QrCode\Output\Png())->output(
                new Mpdf\QrCode\QrCode($texto, 'M'), 320, [255, 255, 255], [0, 0, 0], 9);
        } catch (Throwable $ex) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Falha ao gerar o QR; use o código e o endereço.'], 200);
        }
        return $this->output->set_status_header(200)
            ->set_content_type('image/png')
            ->set_header('X-CSRF-Hash: ' . $this->security->get_csrf_hash())
            ->set_output($png);
    }

    public function ajax_exibir()
    {
        $p = $this->payload();
        return $this->repassarPublico('tv/exibir', [
            'token' => trim((string)($p['token'] ?? '')),
            'fingerprint' => $this->fingerprint($p),
            'geo_status' => 'indisponivel',
        ]);
    }

    public function ajax_heartbeat()
    {
        $p = $this->payload();
        return $this->repassarPublico('tv/heartbeat', [
            'token' => trim((string)($p['token'] ?? '')),
            'fingerprint' => $this->fingerprint($p),
            'geo_status' => 'indisponivel',
        ]);
    }

    public function ajax_registrar()
    {
        $p = $this->payload();
        $idOuNull = fn($v) => isset($v) && (int)$v > 0 ? (int)$v : null;
        return $this->repassarPublico('tv/exibir/registrar', [
            'token' => trim((string)($p['token'] ?? '')),
            'playlist_id' => $idOuNull($p['playlist_id'] ?? null),
            'item_id' => $idOuNull($p['item_id'] ?? null),
            'campanha_id' => $idOuNull($p['campanha_id'] ?? null),
            'campanha_item_id' => $idOuNull($p['campanha_item_id'] ?? null),
        ]);
    }

    /**
     * Ação na chamada/mensagem exibida (confirmada|recusada|fechada).
     * O navegador manda só o token da sessão do dispositivo (validado
     * no Painel, como em ajax_exibir); quem chama comunicacao/acao é
     * este controller, com a chave do módulo gravada no deploy.
     * dispositivo_id vai quando o token/resposta o revela; o token
     * acompanha para o Painel conferir o aparelho de qualquer forma.
     */
    public function ajax_acao()
    {
        $p = $this->payload();
        $token = trim((string)($p['token'] ?? ''));
        if ($token === '') {
            return $this->jsonOut(['ok' => false,
                'error' => 'Dispositivo não vinculado: vincule a TV para confirmar.'], 200);
        }
        $dispositivoId = isset($p['dispositivo_id']) && (int)$p['dispositivo_id'] > 0
            ? (int)$p['dispositivo_id'] : null;
        if ($dispositivoId === null
            && preg_match('/^tv1\.(\d+)\./', $token, $m)) {
            $dispositivoId = (int)$m[1];
        }
        return $this->repassarComChave('comunicacao/acao', [
            'mensagem_id' => (int)($p['mensagem_id'] ?? 0),
            'acao' => in_array(($p['acao'] ?? ''),
                ['confirmada', 'recusada', 'fechada', 'exibida'], true) ? $p['acao'] : 'fechada',
            'contexto' => 'tv',
            'dispositivo_id' => $dispositivoId,
            'token' => $token,
            'fingerprint' => $this->fingerprint($p),
        ]);
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    private function fingerprint(array $p): string
    {
        $fp = mb_substr(preg_replace('/[^A-Za-z0-9\-_]/', '',
            (string)($p['fingerprint'] ?? '')) ?? '', 0, 128);
        // Sem fingerprint do JS: o identificador do cookie do
        // aparelho (o mesmo da associação inicial no servidor).
        return $fp !== '' ? $fp : $this->identificadorAparelho(false);
    }

    /**
     * Identificador único e persistente deste aparelho (cookie de
     * 1 ano). Somente leitura p/ o usuário: aparece no card do
     * dispositivo no admin, junto do ID.
     */
    private function identificadorAparelho(bool $criar = true): string
    {
        $id = (string)($_COOKIE['pm_tv_identificador'] ?? '');
        if (preg_match('/^dev-[a-f0-9]{32}$/', $id)) return $id;
        if (!$criar) return '';
        $id = 'dev-' . bin2hex(random_bytes(16));
        if (!headers_sent()) {
            setcookie('pm_tv_identificador', $id, [
                'expires' => time() + 31536000, 'path' => '/',
                'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        $_COOKIE['pm_tv_identificador'] = $id;
        return $id;
    }

    /** Corpo JSON do POST (JS manda FormData: CSRF + campo payload). */
    private function payload(): array
    {
        $raw = (string)$this->input->post('payload');
        $json = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($json) ? $json : [];
    }

    private function jsonOut(array $payload, int $status = 200)
    {
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
        if ($this->painelVersao !== null) $payload['painel_versao'] = $this->painelVersao;
        return $this->output->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Chama a rota pública do Painel SEM chave de módulo, declarando
     * IP/UA reais do aparelho. Erro mostra a URL chamada (sem segredo:
     * PIN/token vão só no corpo, nunca na URL).
     */
    private function repassarComChave(string $route, array $body)
    {
        return $this->repassarPublico($route, $body, true);
    }

    private function repassarPublico(string $route, array $body, bool $comChave = false)
    {
        $res = $this->painelJson($route, $body, $comChave);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                'code' => $res['code'] ?? '', 'status' => $res['status'] ?? 200], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    /** Chamada ao Painel devolvendo array (p/ pós-processar, ex.: qr_url). */
    /** Chamada ao Painel pelo helper único (pública sem chave ou assinada). */
    private function painelJson(string $route, array $body, bool $comChave = false, int $timeout = 30): array
    {
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) {
            return ['ok' => false, 'code' => '', 'status' => 200,
                'error' => 'TV sem configuração do Painel. Reimplante o módulo TV Corporativa pelo Painel Master.'];
        }
        require_once $helper;
        $cfg = ['painel_url' => $this->painelUrl, 'module_key' => $this->moduleKey]
            + (array)(pm_painel_cfg('mapos-tv-corporativa') ?? []);
        $body['dispositivo_ip'] = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $body['dispositivo_ua'] = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $r = pm_painel_chamar($cfg, $route, 'POST', $body, [], [], [
            'slug' => 'mapos-tv-corporativa', 'timeout' => $timeout,
            'com_chave' => $comChave,
            'mensagem_sem_config' => 'TV sem configuração do Painel. Reimplante o módulo TV Corporativa pelo Painel Master.',
        ]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        if (empty($r['ok'])) {
            return ['ok' => false, 'status' => (int)($r['status'] ?? 200),
                'code' => (string)($r['code'] ?? ''),
                'error' => (string)($r['error'] ?? 'Painel inacessível agora.')];
        }
        return ['ok' => true, 'status' => (int)($r['status'] ?? 200), 'data' => $r['data'] ?? []];
    }

    /**
     * Só nesta página: vídeo/imagem externos (media-src/img-src,
     * padrão Bancada/TV). Geolocalização FECHADA (geolocation=()):
     * a TV nunca pergunta localização ao aparelho.
     */
    private function liberarMidiaEGeo(): void
    {
        if (headers_sent()) return;
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), '
            . 'payment=(), usb=(), accelerometer=(), gyroscope=(), magnetometer=()', true);
        foreach (headers_list() as $linha) {
            if (stripos($linha, 'Content-Security-Policy:') !== 0) continue;
            $csp = trim(substr($linha, strlen('Content-Security-Policy:')));
            // v1.6.4: imagem/vídeo de campanha pode vir por URL
            // externa http ou https (a base só liberava https em
            // img-src e nada em media-src): nas telas da TV libera
            // os dois, preservando o restante da CSP.
            if (preg_match('/(^|;)\s*media-src\s[^;]*/', $csp)) {
                $csp = preg_replace('/(^|;)\s*media-src\s[^;]*/', '$1 media-src \'self\' https: http: blob:', $csp);
            } else {
                $csp .= "; media-src 'self' https: http: blob:";
            }
            if (preg_match('/(^|;)\s*img-src\s[^;]*/', $csp)) {
                $csp = preg_replace('/(^|;)\s*img-src\s[^;]*/', '$1 img-src \'self\' data: blob: https: http:', $csp);
            } else {
                $csp .= "; img-src 'self' data: blob: https: http:";
            }
            header('Content-Security-Policy: ' . $csp, true);
            break;
        }
    }
}
