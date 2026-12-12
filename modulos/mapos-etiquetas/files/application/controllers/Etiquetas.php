<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Etiquetas — Gerenciador de Impressões v1.0.1 (MIT)
 * (evolui Etiquetas Personalizadas; slug/rotas mantidos)
 *
 * Acesso direto no menu Extras (Impressões: imprimir avulso em lote
 * com pmEtiquetas; Gerenciador com pmEtiquetasAdmin) e também como
 * subitem/aba dentro de Extras → Config. do Painel:
 * modelos pré-definidos p/ os demais módulos, impressora padrão por
 * tipo/situação (incl. PDV) com ícone configurável, perfis de
 * impressora, servidor de impressões Windows (ZIP) e log. Na central
 * ficam só ajustes declarativos e ações. Impressão acionada dos
 * contextos (produtos, OS) e pela rota reutilizável
 * etiquetas/imprimir (inventário, pedidos, trocas, equipamentos…).
 *
 * SOMENTE APRESENTAÇÃO: dados só pelo Painel Master
 * (index.php?api=modulos&route=etiquetas/...) com a chave da instalação
 * (application/cache/pm_mapos-etiquetas_painel.json; nunca vai ao
 * navegador). Código de barras/QR são desenhados na base com as
 * bibliotecas que ela já tem (mpdf/mpdf Barcode + mpdf/qrcode, mesmo
 * padrão do comprovante do PDV) — sem CDN (CSP da base).
 */
class Etiquetas extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'etiquetas';
        $file = APPPATH . 'cache/pm_mapos-etiquetas_painel.json';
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

    /** Chama a API de módulos do Painel (server-side, chave oculta). */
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
            $this->usuarioAtual(), ['slug' => 'mapos-etiquetas', 'timeout' => 60]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    private $ajudaCache = null;
    private $relatoriosOcultosCache = null;

    private function carregarConfigCentral(): void
    {
        if ($this->relatoriosOcultosCache !== null) return;
        $r = $this->painel('config');
        $this->relatoriosOcultosCache = !empty($r['ok'])
            && !empty($r['data']['relatorios']['ocultar_no_modulo']);
        $this->ajudaCache = (!empty($r['ok']) && is_array($r['data']['ajuda'] ?? null))
            ? $r['data']['ajuda'] : null;
    }

    private function renderPage($viewName)
    {
        $this->carregarConfigCentral();
        $this->data['view'] = $viewName;
        $this->data['relatoriosCentralizadosOcultar'] = $this->relatoriosOcultosCache;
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

    // ---------------- Entrada / assets ----------------

    /** Rota do módulo abre o Gerenciador de Impressões. */
    public function index()
    {
        redirect(site_url('etiquetas/gerenciador'));
    }

    /** Imprimir avulso em lote (remarcação): menu Extras, pmEtiquetas. */
    public function avulso()
    {
        $r = $this->painel('impressoes/estado', 'GET');
        $this->data['estado'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('etiquetas/etiquetas_avulso');
    }

    public function asset_js_avulso()
    {
        return $this->servirAsset('assets/js/pm_etiquetas_avulso.js', 'application/javascript', 'Etiquetas (avulso)');
    }

    /** Tela própria grande (menu Extras e subitem de Config. do Painel). */
    public function gerenciador()
    {
        $r = $this->painel('impressoes/estado', 'GET');
        $this->data['estado'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('etiquetas/etiquetas_gerenciador');
    }

    /**
     * JS servido pela rota do controller (guia itens 101/102): mesma
     * origem (CSP script-src 'self'), sem depender de a hospedagem
     * servir assets/; o arquivo direto é reserva, com guarda anti-dupla
     * execução no JS.
     */
    public function asset_js()
    {
        return $this->servirAsset('assets/js/pm_etiquetas.js', 'application/javascript', 'Etiquetas');
    }

    public function asset_js_contexto()
    {
        return $this->servirAsset('assets/js/pm_etiquetas_contexto.js', 'application/javascript', 'Etiquetas (contexto)');
    }

    public function asset_css()
    {
        return $this->servirAsset('assets/css/pm_etiquetas.css', 'text/css', 'Etiquetas');
    }

    public function asset_js_impressoes()
    {
        return $this->servirAsset('assets/js/pm_impressoes.js', 'application/javascript', 'Gerenciador de Impressões');
    }

    public function asset_css_impressoes()
    {
        return $this->servirAsset('assets/css/pm_impressoes.css', 'text/css', 'Gerenciador de Impressões');
    }

    /** Relay navegador → PM-Impressao.exe (impressão local + sync). */
    public function asset_js_impressao_local()
    {
        return $this->servirAsset('assets/js/pm_impressao_local.js', 'application/javascript', 'Impressão local');
    }

    private function servirAsset($relativo, $tipo, $nome)
    {
        $file = APPPATH . '../' . $relativo;
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type($tipo)
                ->set_output('/* ' . $nome . ': asset nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type($tipo)
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }

    // ---------------- Impressão (rota reutilizável) ----------------

    /**
     * Página de impressão standalone (folha A4 ou rolo, uma etiqueta por
     * página). Reutilizável por qualquer contexto:
     *   GET  etiquetas/imprimir?tipo=produto&ids=1,2,3&situacao=prateleira
     *        [&modelo_id=N][&copias=N][&formato=folha|rolo][&origem=inventario]
     *   POST payload JSON {situacao, modelo_id?, formato?, origem?,
     *        itens:[{tipo,id,quantidade}]} (lote com quantidades).
     * Os dados vêm do Painel (etiquetas/gerar); aqui só desenha.
     */
    public function imprimir()
    {
        $formato = (string)($this->input->get_post('formato') ?? '');
        if ($this->input->method() === 'post' && $this->input->post('payload')) {
            $p = $this->payload();
            $formato = (string)($p['formato'] ?? $formato);
            $body = [
                'situacao' => (string)($p['situacao'] ?? ''),
                'modelo_id' => (int)($p['modelo_id'] ?? 0) ?: null,
                'origem' => (string)($p['origem'] ?? ''),
                'itens' => (array)($p['itens'] ?? []),
            ];
        } else {
            $tipo = (string)($this->input->get('tipo') ?? 'produto');
            if (!in_array($tipo, ['produto', 'os', 'pedido', 'lote', 'troca', 'equipamento'], true)) $tipo = 'produto';
            $ids = array_filter(array_map('intval',
                explode(',', (string)($this->input->get('ids') ?? ''))));
            $copias = max(1, min(200, (int)($this->input->get('copias') ?? 1)));
            $body = [
                'situacao' => (string)($this->input->get('situacao') ?? ''),
                'modelo_id' => (int)($this->input->get('modelo_id') ?? 0) ?: null,
                'origem' => (string)($this->input->get('origem') ?? ''),
                'itens' => array_map(fn($id) => ['tipo' => $tipo, 'id' => $id,
                    'quantidade' => $copias], array_values($ids)),
            ];
        }
        if ($body['situacao'] === '') {
            $tipoItem = (string)($body['itens'][0]['tipo'] ?? 'produto');
            $body['situacao'] = ['os' => 'os_equipamento', 'pedido' => 'pedido',
                'lote' => 'lote_balanco', 'troca' => 'troca_devolucao',
                'equipamento' => 'equipamento'][$tipoItem] ?? 'produto_preco';
        }
        // Impressora selecionada (modal/contextos): só apresentação —
        // nome/tipo validados aqui e mostrados no topo da folha p/
        // conferir na janela de impressão do navegador.
        $impressoraIn = [];
        if ($this->input->method() === 'post' && $this->input->post('payload')) {
            $impressoraIn = (array)($this->payload()['impressora'] ?? []);
        } else {
            $impressoraIn = ['nome' => (string)($this->input->get('impressora') ?? ''),
                'tipo' => (string)($this->input->get('impressora_tipo') ?? '')];
        }
        $impressora = [
            'nome' => mb_substr(trim((string)($impressoraIn['nome'] ?? '')), 0, 80),
            'tipo' => in_array((string)($impressoraIn['tipo'] ?? ''),
                ['a4', 'termica', 'etiqueta', 'codigo_barras'], true)
                ? (string)$impressoraIn['tipo'] : '',
        ];
        $r = $this->painel('etiquetas/gerar', 'POST', $body);
        $dados = $r['ok'] ? (array)$r['data'] : [];
        if (!in_array($formato, ['folha', 'rolo'], true)) {
            $formato = (string)($dados['config']['formato_padrao'] ?? 'folha');
        }
        // CSP própria da página de impressão: QR/imagem do layout em
        // data URI ou https e CSS com nonce; script só o asset do
        // módulo (mesma origem).
        $nonce = function_exists('segurancaNonceAtual') ? (string)segurancaNonceAtual() : '';
        if ($nonce === '') $nonce = bin2hex(random_bytes(16));
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; "
            . "style-src 'self' 'nonce-{$nonce}'; script-src 'self'; object-src 'none'; base-uri 'self'");
        $this->data['dados'] = $dados;
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['formato'] = $formato;
        $this->data['impressora'] = $impressora;
        $this->data['nonce'] = $nonce;
        $this->data['codigos'] = $this->codigosDasEtiquetas($dados);
        return $this->load->view('etiquetas/etiquetas_imprimir', $this->data);
    }

    /** SVG/PNG de cada código distinto do lote (cache por valor+formato). */
    private function codigosDasEtiquetas(array $dados): array
    {
        $modelo = (array)($dados['modelo'] ?? []);
        $tipo = (string)($modelo['codigo_tipo'] ?? 'barras');
        // Layout com elemento de código desenha mesmo se o tipo legado
        // ficou "nenhum" (editor visual v2.1.0).
        $layout = $modelo['layout'] ?? null;
        if (is_string($layout) && $layout !== '') $layout = json_decode($layout, true);
        if ($tipo === 'nenhum' && is_array($layout)) {
            foreach ((array)($layout['elementos'] ?? []) as $el) {
                if (is_array($el) && ($el['tipo'] ?? '') === 'codigo') $tipo = 'barras';
            }
        }
        $out = [];
        foreach ((array)($dados['etiquetas'] ?? []) as $et) {
            $codigo = (array)($et['codigo'] ?? []);
            if (($tipo === 'barras' || $tipo === 'ambos') && !empty($codigo['valor'])) {
                $chave = 'barras|' . $codigo['formato'] . '|' . $codigo['valor'];
                if (!isset($out[$chave])) {
                    $out[$chave] = $this->barcodeSvg((string)$codigo['valor'], (string)$codigo['formato']);
                }
            }
            if (($tipo === 'qr' || $tipo === 'ambos') && !empty($codigo['qr'])) {
                $chave = 'qr|' . $codigo['qr'];
                if (!isset($out[$chave])) {
                    $png = $this->qrPng((string)$codigo['qr']);
                    $out[$chave] = $png !== null
                        ? 'data:image/png;base64,' . base64_encode($png) : null;
                }
            }
        }
        return $out;
    }

    /**
     * Código de barras em SVG com a biblioteca da base (mpdf/mpdf).
     * Sem biblioteca: EAN-13/8/UPC-A desenhado aqui; Code 128 vira null
     * (a etiqueta sai com o código em texto, nunca quebra).
     */
    private function barcodeSvg(string $valor, string $formato): ?string
    {
        try {
            $barcode = null;
            if ($formato === 'ean13' && class_exists('Mpdf\\Barcode\\EanUpc')) {
                $barcode = new Mpdf\Barcode\EanUpc($valor, 13, 0, 0, 1, 10);
            } elseif ($formato === 'ean8' && class_exists('Mpdf\\Barcode\\EanUpc')) {
                $barcode = new Mpdf\Barcode\EanUpc($valor, 8, 0, 0, 1, 10);
            } elseif ($formato === 'upca' && class_exists('Mpdf\\Barcode\\EanUpc')) {
                $barcode = new Mpdf\Barcode\EanUpc($valor, 12, 0, 0, 1, 10);
            } elseif (class_exists('Mpdf\\Barcode\\Code128')) {
                $barcode = new Mpdf\Barcode\Code128($valor, 'B');
            }
            if ($barcode !== null) {
                $data = $barcode->getData();
                $maxw = max(1, (float)($data['maxw'] ?? 1));
                $x = 0.0;
                $rects = '';
                foreach ((array)($data['bcode'] ?? []) as $barra) {
                    $w = (float)($barra['w'] ?? 0);
                    if (!empty($barra['t'])) {
                        $h = max(0.1, min(1.0, (float)($barra['h'] ?? 1)));
                        $rects .= '<rect x="' . round($x, 2) . '" y="' . round((1 - $h) * 100, 2)
                            . '" width="' . round($w, 2) . '" height="' . round($h * 100, 2) . '"/>';
                    }
                    $x += $w;
                }
                if ($rects !== '') {
                    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '
                        . round($maxw, 2) . ' 100" preserveAspectRatio="none" '
                        . 'role="img" aria-label="Código de barras">' . $rects . '</svg>';
                }
            }
        } catch (Throwable $e) {
            // cai para o desenho próprio abaixo
        }
        if (in_array($formato, ['ean13', 'ean8', 'upca'], true)) {
            return $this->eanSvg($valor, $formato);
        }
        return null;
    }

    /** EAN-13/EAN-8/UPC-A em SVG sem biblioteca (reserva). */
    private function eanSvg(string $valor, string $formato): ?string
    {
        $digitos = preg_replace('/\D/', '', $valor);
        if ($formato === 'upca') $digitos = '0' . $digitos;
        $n = strlen($digitos);
        if (($formato === 'ean8' && $n !== 8) || ($formato !== 'ean8' && $n !== 13)) return null;
        $L = ['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'];
        $G = ['0100111','0110011','0011011','0100001','0011101','0111001','0000101','0010001','0001001','0010111'];
        $R = ['1110010','1100110','1101100','1000010','1011100','1001110','1010000','1000100','1001000','1110100'];
        $paridade = ['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG','LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'];
        if ($n === 8) {
            $esquerda = substr($digitos, 0, 4);
            $direita = substr($digitos, 4, 4);
            $padrao = 'LLLL';
        } else {
            $esquerda = substr($digitos, 1, 6);
            $direita = substr($digitos, 7, 6);
            $padrao = $paridade[(int)$digitos[0]];
        }
        $bits = '101';
        for ($i = 0; $i < strlen($esquerda); $i++) {
            $bits .= $padrao[$i] === 'G' ? $G[(int)$esquerda[$i]] : $L[(int)$esquerda[$i]];
        }
        $bits .= '01010';
        for ($i = 0; $i < strlen($direita); $i++) $bits .= $R[(int)$direita[$i]];
        $bits .= '101';
        $rects = '';
        for ($i = 0; $i < strlen($bits); $i++) {
            if ($bits[$i] === '1') {
                $rects .= '<rect x="' . $i . '" y="0" width="1" height="100"/>';
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . strlen($bits)
            . ' 100" preserveAspectRatio="none" role="img" aria-label="Código de barras">'
            . $rects . '</svg>';
    }

    /** QR Code PNG com mpdf/qrcode da base (sem CDN); null sem biblioteca. */
    private function qrPng(string $texto): ?string
    {
        if (!class_exists('Mpdf\\QrCode\\QrCode') || !class_exists('Mpdf\\QrCode\\Output\\Png')) {
            return null;
        }
        try {
            return (new Mpdf\QrCode\Output\Png())->output(
                new Mpdf\QrCode\QrCode($texto, 'M'), 320, [255, 255, 255], [0, 0, 0], 9);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Leitor de QR em tela cheia (botão QR da barra de pesquisa): página
     * própria p/ liberar a câmera (Permissions-Policy da base bloqueia
     * nas telas nativas). Lê OS/pedido/lote e abre o registro; sem
     * câmera/BarcodeDetector, leitor de código ou digitar/colar.
     */
    public function leitor_qr()
    {
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=()');
        $nonce = function_exists('segurancaNonceAtual') ? (string)segurancaNonceAtual() : '';
        if ($nonce === '') $nonce = bin2hex(random_bytes(16));
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; "
            . "media-src 'self' blob:; style-src 'self' 'nonce-{$nonce}'; "
            . "script-src 'self'; object-src 'none'; base-uri 'self'");
        $this->data['nonce'] = $nonce;
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->load->view('etiquetas/etiquetas_leitor_qr', $this->data);
    }

    /** Resolve o QR lido na busca p/ a rota do registro (via Painel). */
    public function ajax_qr()
    {
        return $this->repassar('etiquetas/qr', 'POST', $this->payload());
    }

    // ---------------- Relatórios (área central / rota própria) ----------------

    public function relatorios()
    {
        $this->carregarConfigCentral();
        if (!empty($this->relatoriosOcultosCache)) redirect(site_url('relatorios_avancado'));
        $query = [];
        foreach (['inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $query[$k] = $v;
        }
        $r = $this->painel('etiquetas/relatorios', 'GET', null, $query);
        $this->data['relatorios'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('etiquetas/etiquetas_relatorios');
    }

    // ---------------- Ações da central (formulário clássico) ----------------

    private function voltarCentral(array $res, string $sucesso)
    {
        if ($res['ok']) {
            $texto = (string)($res['data']['mensagem'] ?? $sucesso);
            $this->session->set_flashdata('success', $texto);
            $this->session->set_flashdata('pm_cfg_msg', ['tipo' => 'sucesso', 'texto' => $texto]);
        } else {
            $texto = (string)($res['error'] ?? 'Falha via Painel.');
            $this->session->set_flashdata('error', $texto);
            $this->session->set_flashdata('pm_cfg_msg', ['tipo' => 'erro', 'texto' => $texto]);
        }
        redirect(site_url('painel_configuracoes')
            . '?modulo=mapos-etiquetas&aba=' . rawurlencode('Modelos de etiquetas'));
    }

    /** Novo modelo pela ação da central (funciona sem o editor JS). */
    public function modelo_salvar()
    {
        $campos = trim((string)$this->input->post('campos'));
        $res = $this->painel('etiquetas/modelos/salvar', 'POST', [
            'id' => (int)$this->input->post('id'),
            'nome' => trim((string)$this->input->post('nome')),
            'situacao' => (string)$this->input->post('situacao'),
            'largura_mm' => (float)str_replace(',', '.', (string)$this->input->post('largura_mm')),
            'altura_mm' => (float)str_replace(',', '.', (string)$this->input->post('altura_mm')),
            'fonte' => (string)$this->input->post('fonte'),
            'fonte_tamanho_pt' => (float)str_replace(',', '.', (string)$this->input->post('fonte_tamanho_pt')),
            'codigo_tipo' => (string)$this->input->post('codigo_tipo'),
            'codigo_fonte' => (string)$this->input->post('codigo_fonte'),
            'campos' => $campos,
            'texto_livre' => trim((string)$this->input->post('texto_livre')),
            'padrao' => $this->input->post('padrao') !== null,
        ]);
        return $this->voltarCentral($res, 'Modelo salvo.');
    }

    public function modelo_excluir()
    {
        $res = $this->painel('etiquetas/modelos/excluir', 'POST',
            ['id' => (int)$this->input->post('id')]);
        return $this->voltarCentral($res, 'Modelo excluído.');
    }

    public function modelo_padrao()
    {
        $res = $this->painel('etiquetas/modelos/padrao', 'POST',
            ['id' => (int)$this->input->post('id')]);
        return $this->voltarCentral($res, 'Modelo padrão definido.');
    }

    // ---------------- Ajax (editor da central + contextos) ----------------

    /** Rota de estado p/ renovar CSRF após 403 sem JSON. */
    public function ajax_estado()
    {
        return $this->jsonOut(['ok' => true, 'data' => ['estado' => 'ok']]);
    }

    public function ajax_config()
    {
        return $this->repassar('etiquetas/config', 'GET');
    }

    public function ajax_modelos()
    {
        return $this->repassar('etiquetas/modelos', 'GET');
    }

    public function ajax_modelo_salvar()
    {
        return $this->repassar('etiquetas/modelos/salvar', 'POST', $this->payload());
    }

    public function ajax_modelo_excluir()
    {
        return $this->repassar('etiquetas/modelos/excluir', 'POST', $this->payload());
    }

    public function ajax_modelo_padrao()
    {
        return $this->repassar('etiquetas/modelos/padrao', 'POST', $this->payload());
    }

    public function ajax_gerar()
    {
        return $this->repassar('etiquetas/gerar', 'POST', $this->payload());
    }

    public function ajax_produtos()
    {
        return $this->repassar('etiquetas/produtos', 'GET', null,
            ['busca' => trim((string)$this->input->get('busca'))]);
    }

    public function ajax_os()
    {
        return $this->repassar('etiquetas/os', 'GET', null,
            ['busca' => trim((string)$this->input->get('busca'))]);
    }

    public function ajax_relatorios()
    {
        $query = [];
        foreach (['inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $query[$k] = $v;
        }
        return $this->repassar('etiquetas/relatorios', 'GET', null, $query);
    }

    // ---------------- Gerenciador de Impressões (ajax) ----------------

    public function ajax_impressoes_estado()
    {
        return $this->repassar('impressoes/estado', 'GET');
    }

    public function ajax_impressora_salvar()
    {
        return $this->repassar('impressoes/impressoras/salvar', 'POST', $this->payload());
    }

    public function ajax_impressora_excluir()
    {
        return $this->repassar('impressoes/impressoras/excluir', 'POST', $this->payload());
    }

    public function ajax_padroes_salvar()
    {
        return $this->repassar('impressoes/padroes/salvar', 'POST', $this->payload());
    }

    public function ajax_impressoes_log()
    {
        return $this->repassar('impressoes/log', 'GET', null, [
            'limite' => max(1, min(200, (int)$this->input->get('limite'))),
            'status' => trim((string)$this->input->get('status')),
            'terminal' => trim((string)$this->input->get('terminal')),
        ]);
    }

    public function ajax_servidor_token()
    {
        return $this->repassar('impressoes/servidor/token', 'POST', $this->payload());
    }

    /**
     * Sincronização do app Windows pelo navegador logado (relay):
     * o JS lê estado + log pendente do PM-Impressao.exe (127.0.0.1)
     * e posta aqui; cada item é registrado no Painel pela rota
     * compartilhada impressoes/log/registrar (idempotente por uuid,
     * chave da instalação só server-side). Devolve os uuids aceitos
     * p/ o JS confirmar no app e tirar da fila local. O snapshot de
     * configuração do terminal volta na resposta p/ a tela conferir
     * (a configuração de cada terminal mora no próprio terminal).
     */
    public function ajax_impressao_local_sincronizar()
    {
        $p = $this->payload();
        $itens = is_array($p['itens'] ?? null) ? array_slice($p['itens'], 0, 500) : [];
        $uuids = [];
        foreach ($itens as $item) {
            if (!is_array($item) || trim((string)($item['uuid'] ?? '')) === '') continue;
            $res = $this->painel('impressoes/log/registrar', 'POST', [
                'uuid' => mb_substr(trim((string)$item['uuid']), 0, 64),
                'origem' => 'servidor_windows',
                'tipo_impressao' => mb_substr(trim((string)($item['tipo_impressao'] ?? '')), 0, 32),
                'documento_tipo' => mb_substr(trim((string)($item['documento_tipo'] ?? '')), 0, 32),
                'documento_ref' => mb_substr(trim((string)($item['documento_ref'] ?? '')), 0, 64),
                'modelo_nome' => mb_substr(trim((string)($item['modelo_nome'] ?? '')), 0, 120),
                'impressora_nome' => mb_substr(trim((string)($item['impressora_nome'] ?? '')), 0, 190),
                'quantidade' => max(1, min(10000, (int)($item['quantidade'] ?? 1))),
                'status' => in_array(($item['status'] ?? 'ok'), ['ok', 'erro', 'cancelada', 'fila'], true)
                    ? $item['status'] : 'ok',
                'terminal_id' => mb_substr(trim((string)($p['terminal_id'] ?? '')), 0, 64),
                'terminal_nome' => mb_substr(trim((string)($p['terminal_nome'] ?? '')), 0, 120),
                'detalhe' => mb_substr(trim((string)($item['detalhe'] ?? '')), 0, 500),
                'usuario_nome' => mb_substr(trim((string)($item['usuario_nome'] ?? '')), 0, 120),
                'impresso_em' => (string)($item['impresso_em'] ?? ''),
            ]);
            if ($res['ok']) $uuids[] = (string)$item['uuid'];
        }
        return $this->jsonOut(['ok' => true, 'data' => [
            'aceitos' => count($uuids), 'uuids' => $uuids,
            'terminal_id' => mb_substr(trim((string)($p['terminal_id'] ?? '')), 0, 64),
            'terminal_nome' => mb_substr(trim((string)($p['terminal_nome'] ?? '')), 0, 120),
            'versao_app' => mb_substr(trim((string)($p['versao_app'] ?? '')), 0, 32),
            'config_terminal' => is_array($p['config'] ?? null) ? $p['config'] : [],
            'mensagem' => count($uuids) . ' impressão(ões) do terminal sincronizada(s).',
        ]]);
    }

    /**
     * ZIP do servidor de impressões (Windows) com exemplo, baixado
     * pelas configurações/Gerenciador (só quem tem acesso às
     * configurações; rota no permissions_map). Sem credencial
     * embutida: config.exemplo.json + exemplos. O token é gerado no
     * Gerenciador; o app Windows sincroniza o log pelo navegador
     * logado (chave do módulo nunca vai ao PC). Sem ZipArchive na
     * hospedagem, erro amigável.
     */
    public function servidor_zip()
    {
        if (!class_exists('ZipArchive')) {
            show_error('Esta hospedagem não tem a extensão ZIP do PHP: não foi possível gerar o servidor de impressões. Peça a ativação do zip no cPanel e tente de novo.', 500, 'Servidor de impressões');
            return;
        }
        $estado = $this->painel('impressoes/estado', 'GET');
        $impressoras = [];
        foreach ((array)($estado['data']['impressoras'] ?? []) as $imp) {
            $impressoras[] = ['nome' => $imp['nome'] ?? '',
                'nome_windows' => $imp['nome_windows'] ?? '',
                'perfil' => $imp['perfil'] ?? '', 'tipo' => $imp['tipo'] ?? ''];
        }
        $config = [
            'painel_url' => rtrim((string)($this->painelCfg['painel_url'] ?? ''), '/'),
            'module_key' => '',
            'key_id' => 0,
            'servidor_token' => '',
            'impressora_padrao_windows' => '',
            'impressoras_cadastradas' => $impressoras,
            'log_local' => 'impressoes-log.jsonl',
        ];
        $tmp = tempnam(sys_get_temp_dir(), 'pm-servidor-impressoes-');
        $zip = new ZipArchive();
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            show_error('Não foi possível gerar o ZIP do servidor de impressões. Tente de novo.', 500, 'Servidor de impressões');
            return;
        }
        $dir = 'servidor-impressoes/';
        $zip->addFromString($dir . 'config.exemplo.json',
            json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString($dir . 'Servidor-Impressoes.ps1', $this->servidorPs1());
        $zip->addFromString($dir . 'Instalar.bat',
            "@echo off\r\npowershell -ExecutionPolicy Bypass -File \"%~dp0Servidor-Impressoes.ps1\" -Acao instalar\r\npause\r\n");
        $zip->addFromString($dir . 'exemplo-etiqueta.txt',
            "OS #123\r\nCliente: Exemplo\r\nDescricao: Troca de tela\r\n[QR PMOS1:os=123]\r\n");
        $zip->addFromString($dir . 'exemplo-comprovante.txt',
            "COMPROVANTE DE VENDA\r\nVenda #456  R\$ 99,90\r\nObrigado!\r\n");
        // App Windows (bandeja) + exemplo de uso pelo navegador:
        // implantados com o módulo em assets/impressao/. Sem o .exe
        // nesta base (módulo antigo), o ZIP sai só com o PowerShell.
        $exeLocal = FCPATH . 'assets/impressao/PM-Impressao.exe';
        if (is_file($exeLocal)) {
            $zip->addFile($exeLocal, $dir . 'PM-Impressao.exe');
            $zip->addFromString($dir . 'exemplo.html', $this->servidorExemploHtml());
            $zip->addFromString($dir . 'exemplo-payload.json',
                '{"situacao":"produto_preco","tipo":"etiqueta","origem":"exemplo",'
                . '"itens":[{"linhas":["Produto de exemplo","R$ 19,90"],'
                . '"codigo":{"valor":"7890000000017","tipo":"barras","formato":"ean13",'
                . '"texto":"7890000000017"},"quantidade":2}]}');
            $zip->addFromString($dir . 'Gerenciador-Impressoes.bat',
                "@echo off\r\nrem Gerenciador de Impressoes - bandeja do Windows (Painel Master)\r\n"
                . "start \"\" \"%~dp0PM-Impressao.exe\"\r\n");
            $zip->addFromString($dir . 'Configuracoes-Impressao.bat',
                "@echo off\r\nrem Configuracoes locais do Gerenciador de Impressoes\r\n"
                . "\"%~dp0PM-Impressao.exe\" --configuracoes\r\n");
        }
        $zip->addFromString($dir . 'LEIA-ME.txt', $this->servidorLeiaMe());
        $zip->close();
        $conteudo = (string)file_get_contents($tmp);
        @unlink($tmp);
        return $this->output
            ->set_content_type('application/zip')
            ->set_header('Content-Disposition: attachment; filename="servidor-impressoes.zip"')
            ->set_header('Content-Length: ' . strlen($conteudo))
            ->set_output($conteudo);
    }

    private function servidorLeiaMe(): string
    {
        return "SERVIDOR DE IMPRESSOES — Painel Master (Gerenciador de Impressoes)\r\n"
            . "================================================================\r\n\r\n"
            . "Este ZIP nao leva credencial: copie config.exemplo.json para\r\n"
            . "config.json e preencha. O token e gerado no Gerenciador de\r\n"
            . "Impressoes (aba Servidor); a sincronizacao direta do log e\r\n"
            . "opcional (o app Windows sincroniza pelo navegador logado).\r\n\r\n"
            . "1) Extraia numa pasta do PC Windows ligado as impressoras.\r\n"
            . "2) Rode Instalar.bat (mostra as impressoras do Windows).\r\n"
            . "3) Confira em config.json a impressora_padrao_windows (nome\r\n"
            . "   exato no Windows; vazio = padrao do Windows).\r\n"
            . "4) Teste:  powershell -ExecutionPolicy Bypass -File Servidor-Impressoes.ps1 -Acao teste\r\n"
            . "   Imprime o exemplo e registra no log local.\r\n"
            . "5) Uso: -Acao imprimir -Arquivo exemplo-etiqueta.txt\r\n"
            . "        -Acao sincronizar   (envia o log pendente, se configurado)\r\n"
            . "        -Acao impressoras   (lista as do Windows)\r\n\r\n"
            . "O log de cada impressao fica em impressoes-log.jsonl.\r\n\r\n"
            . "APP WINDOWS (recomendado): PM-Impressao.exe fica na bandeja\r\n"
            . "(ao lado do relogio) e imprime etiqueta/documento direto do\r\n"
            . "navegador, sem confirmacao, na impressora configurada por\r\n"
            . "situacao neste terminal. Abra o .exe, clique com o botao\r\n"
            . "direito no icone > Configuracoes, escolha impressora/perfil/\r\n"
            . "colunas por situacao e imprima o teste. exemplo.html mostra\r\n"
            . "a chamada do navegador (http://127.0.0.1:17890). O log\r\n"
            . "sincroniza com o modulo pelo navegador logado na base.\r\n";
    }

    private function servidorExemploHtml(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8">
<title>Exemplo — Gerenciador de Impressões (Painel Master)</title></head><body>
<h1>Exemplo de impressão local</h1>
<p>Com o <strong>PM-Impressao.exe</strong> aberto (ícone ao lado do relógio),
o botão imprime <strong>sem confirmação</strong> na impressora da situação
neste terminal. Configure em <a href="http://127.0.0.1:17890/">http://127.0.0.1:17890/</a>.</p>
<button id="etiqueta">Imprimir 2 etiquetas (produto/preço)</button>
<pre id="saida">…</pre>
<script>
document.getElementById('etiqueta').addEventListener('click', function () {
  fetch('http://127.0.0.1:17890/api/imprimir', { method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ situacao: 'produto_preco', tipo: 'etiqueta', origem: 'exemplo',
      itens: [{ linhas: ['Produto de exemplo', 'R$ 19,90'],
        codigo: { valor: '7890000000017', tipo: 'barras', formato: 'ean13', texto: '7890000000017' },
        quantidade: 2 }] }) })
    .then(function (r) { return r.json(); })
    .then(function (r) { document.getElementById('saida').textContent = JSON.stringify(r, null, 2); })
    .catch(function (e) { document.getElementById('saida').textContent =
      'Gerenciador não respondeu: abra o PM-Impressao.exe. ' + e.message; });
});
</script></body></html>
HTML;
    }

    private function servidorPs1(): string
    {
        return <<<'PS1'
# Servidor de Impressoes - Painel Master (Gerenciador de Impressoes)
# Exemplo em PowerShell: lista impressoras do Windows, imprime
# arquivo/texto e (opcional) sincroniza o log com o Painel pela rota
# impressoes/log/sincronizar (exige module_key + servidor_token no
# config.json; sem eles, o log fica so local e o app Windows
# sincroniza pelo navegador logado).
param(
  [ValidateSet('instalar','impressoras','teste','imprimir','sincronizar')]
  [string]$Acao = 'teste',
  [string]$Arquivo = '',
  [string]$Impressora = '',
  [string]$Tipo = 'termo',
  [string]$Documento = ''
)
$ErrorActionPreference = 'Stop'
$base = Split-Path -Parent $MyInvocation.MyCommand.Path
$configPath = Join-Path $base 'config.json'
if (-not (Test-Path $configPath)) {
  Copy-Item (Join-Path $base 'config.exemplo.json') $configPath
  Write-Host 'config.json criado do exemplo: confira antes de sincronizar.'
}
$config = Get-Content $configPath -Raw | ConvertFrom-Json
$logLocal = Join-Path $base ($config.log_local)

function Registrar-Log($status, $detalhe, $impressoraNome) {
  $item = [ordered]@{
    uuid = [guid]::NewGuid().ToString()
    tipo_impressao = $Tipo
    documento_tipo = 'arquivo'
    documento_ref = $Documento
    modelo_nome = ''
    impressora_nome = $impressoraNome
    quantidade = 1
    status = $status
    detalhe = $detalhe
    usuario_nome = $env:USERNAME
    impresso_em = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss')
    sincronizado = $false
  }
  ($item | ConvertTo-Json -Compress) | Add-Content -Path $logLocal -Encoding UTF8
  return $item
}

function Sincronizar {
  if (-not $config.module_key -or -not $config.servidor_token) {
    Write-Host 'Sincronizacao direta nao configurada (module_key/servidor_token vazios): log fica local.'
    return
  }
  if (-not (Test-Path $logLocal)) { Write-Host 'Sem log local pendente.'; return }
  $linhas = Get-Content $logLocal | Where-Object { $_.Trim() }
  $pendentes = @(); $todos = @()
  foreach ($linha in $linhas) {
    $item = $linha | ConvertFrom-Json
    $todos += $item
    if (-not $item.sincronizado) { $pendentes += $item }
  }
  if ($pendentes.Count -eq 0) { Write-Host 'Log ja sincronizado.'; return }
  $corpo = @{ servidor_token = $config.servidor_token; itens = $pendentes } |
    ConvertTo-Json -Depth 5
  $url = $config.painel_url.TrimEnd('/') +
    '/index.php?api=modulos&route=impressoes/log/sincronizar'
  # Assinatura HMAC v1 se key_id configurado (chave nao viaja);
  # sem key_id, legado X-Module-Key registrado pelo Painel.
  $headers = @{ 'X-Module-Key' = $config.module_key }
  if ($config.key_id) {
    $sha = [System.Security.Cryptography.SHA256]::Create()
    $corpoHash = ([BitConverter]::ToString($sha.ComputeHash(
      [Text.Encoding]::UTF8.GetBytes($corpo))) -replace '-','').ToLower()
    $derivada = [Text.Encoding]::UTF8.GetBytes('pm-hmac-v1')
    $hmacDeriv = New-Object System.Security.Cryptography.HMACSHA256(
      [Text.Encoding]::UTF8.GetBytes($config.module_key))
    $chaveAssinatura = ([BitConverter]::ToString(
      $hmacDeriv.ComputeHash($derivada)) -replace '-','').ToLower()
    $ts = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
    $nonce = [guid]::NewGuid().ToString('N')
    $canonica = "v1|POST|impressoes/log/sincronizar||$corpoHash|0|0|$ts|$nonce"
    $hmac = New-Object System.Security.Cryptography.HMACSHA256(
      [Text.Encoding]::UTF8.GetBytes($chaveAssinatura))
    $assinatura = ([BitConverter]::ToString($hmac.ComputeHash(
      [Text.Encoding]::UTF8.GetBytes($canonica))) -replace '-','').ToLower()
    $headers = @{ 'X-PM-Key-Id' = "$($config.key_id)"; 'X-PM-Timestamp' = "$ts";
      'X-PM-Nonce' = $nonce; 'X-PM-Signature' = $assinatura }
  }
  $resp = Invoke-RestMethod -Method Post -Uri $url -Body $corpo `
    -ContentType 'application/json' -Headers $headers
  if (-not $resp.ok) { throw "Painel recusou a sincronizacao: $($resp.error.message)" }
  foreach ($item in $todos) { $item.sincronizado = $true }
  $todos | ForEach-Object { $_ | ConvertTo-Json -Compress } |
    Set-Content -Path $logLocal -Encoding UTF8
  Write-Host "Sincronizadas $($resp.data.aceitos) impressao(oes) com o Painel."
}

function Imprimir-Arquivo($arquivo, $impressoraNome) {
  $nome = $impressoraNome
  if (-not $nome) { $nome = $config.impressora_padrao_windows }
  try {
    if ($nome) {
      Start-Process -FilePath $arquivo -Verb PrintTo -ArgumentList "`"$nome`"" -Wait
    } else {
      Start-Process -FilePath $arquivo -Verb Print -Wait
      $nome = '(padrao do Windows)'
    }
    Registrar-Log 'ok' "Arquivo $arquivo" $nome | Out-Null
    Write-Host "Impresso: $arquivo em $nome"
  } catch {
    Registrar-Log 'erro' $_.Exception.Message $nome | Out-Null
    throw
  }
}

switch ($Acao) {
  'impressoras' {
    Get-Printer | Select-Object Name, DriverName, PortName, Default |
      Format-Table -AutoSize
  }
  'instalar' {
    Write-Host 'Impressoras deste PC:'
    Get-Printer | Select-Object Name, Default | Format-Table -AutoSize
    Write-Host 'Confira config.json (impressora_padrao_windows) e rode -Acao teste.'
  }
  'teste' {
    Imprimir-Arquivo (Join-Path $base 'exemplo-etiqueta.txt') $Impressora
    Sincronizar
  }
  'imprimir' {
    if (-not $Arquivo) { throw 'Informe -Arquivo caminho-do-arquivo.txt' }
    Imprimir-Arquivo $Arquivo $Impressora
    Sincronizar
  }
  'sincronizar' { Sincronizar }
}
PS1;
    }

    /**
     * Desenho do código p/ prévia (editor/contextos): barras em SVG ou
     * QR em PNG base64, gerados na base sem CDN. Só apresentação: o
     * valor já veio do Painel (etiquetas/gerar).
     */
    public function ajax_codigo()
    {
        $p = $this->payload();
        $tipo = (string)($p['tipo'] ?? 'barras');
        $valor = mb_substr(trim((string)($p['valor'] ?? '')), 0, 200);
        if ($valor === '') {
            return $this->jsonOut(['ok' => false, 'error' => 'Código vazio.'], 200);
        }
        if ($tipo === 'qr') {
            $png = $this->qrPng($valor);
            if ($png === null) {
                return $this->jsonOut(['ok' => false,
                    'error' => 'Biblioteca de QR (mpdf/qrcode) não encontrada nesta base; a etiqueta sai com o código em texto.'], 200);
            }
            return $this->jsonOut(['ok' => true, 'data' => ['png_base64' => base64_encode($png)]]);
        }
        $formato = (string)($p['formato'] ?? 'code128');
        if (!in_array($formato, ['ean13', 'ean8', 'upca', 'code128'], true)) $formato = 'code128';
        $svg = $this->barcodeSvg($valor, $formato);
        if ($svg === null) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Biblioteca de código de barras não encontrada nesta base; a etiqueta sai com o código em texto.'], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => ['svg' => $svg]]);
    }
}
