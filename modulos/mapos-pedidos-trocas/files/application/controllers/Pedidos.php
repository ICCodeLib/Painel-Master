<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Pedidos — Módulo Pedidos, Insumos & Trocas v3.2.28 (MIT)
 * Menu: Extras -> Pedidos & Trocas (/index.php/pedidos)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base.
 * Tudo transita pelo Painel Master (api/modulos.php) com a chave da
 * instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-pedidos-trocas_painel.json).
 */
class Pedidos extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'pedidos';
        $file = APPPATH . 'cache/pm_mapos-pedidos-trocas_painel.json';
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

    /** Chama a API de módulos do Painel (server-side, chave nunca vai ao navegador). */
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
            $this->usuarioAtual(), ['slug' => 'mapos-pedidos-trocas', 'timeout' => 30]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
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
        // QR do pedido (PMPEDIDO1): busca abre o pedido; PDV importa
        // como venda. Sem biblioteca, sai só o código em texto.
        $qrTexto = $pedido ? 'PMPEDIDO1:pedido=' . (int)($pedido['id'] ?? $id) : '';
        $qrPng = null;
        if ($qrTexto !== '' && class_exists('Mpdf\\QrCode\\QrCode') && class_exists('Mpdf\\QrCode\\Output\\Png')) {
            try {
                $png = (new Mpdf\QrCode\Output\Png())->output(
                    new Mpdf\QrCode\QrCode($qrTexto, 'M'), 320, [255, 255, 255], [0, 0, 0], 9);
                $qrPng = 'data:image/png;base64,' . base64_encode($png);
            } catch (Throwable $e) { $qrPng = null; }
        }
        $this->data['qrTexto'] = $qrTexto;
        $this->data['qrPng'] = $qrPng;
        $this->data['pmInfo'] = ['painel_versao' => $this->painelVersao, 'modulo_versao' => '1.0.2', 'conectado' => $this->painelVersao !== null];
        if (method_exists($this, 'layout')) {
            return $this->layout();
        }
        $this->load->view($viewName, $this->data);
    }

    public function aba($aba = 'pedidos')
    {
        return $this->index($aba);
    }

    /**
     * JS do modulo servido pela rota do controller (v3.2.8, padrao TV
     * v2.1.1 / guia item 102): mesma origem (CSP script-src 'self'), sem
     * depender de a hospedagem servir a pasta assets/ da base — onde
     * assets/ falha, os botoes morriam em silencio. Le o arquivo
     * implantado em assets/js/pm_pedidos.js (fonte unica; a view tambem
     * carrega o arquivo direto como reserva, com guarda anti-dupla
     * execucao no JS).
     */
    public function asset_js()
    {
        return $this->servirAssetJs('pm_pedidos.js', 'Pedidos');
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

    public function index($abaSegment = '')
    {
        if ($abaSegment === 'nfe') { // v3.0.6: NF-e/XML saiu daqui (modulo Compras)
            $this->session->set_flashdata('success', 'Importação de NF-e/XML do fornecedor agora fica no módulo Compras.');
            redirect('pedidos/aba/pedidos');
        }
        $aba = in_array($abaSegment, ['pedidos', 'site', 'novo', 'importar', 'trocas', 'cadastros'], true)
            ? $abaSegment : 'pedidos';
        return $this->tela($aba);
    }

    private function tela(string $aba)
    {
        $this->data['aba'] = $aba;
        $this->data['usuario'] = $this->usuarioAtual();
        $this->data['erroPainel'] = null;

        $filtros = [];
        foreach (['tipo', 'status', 'inicio', 'fim', 'busca'] as $k) {
            $v = trim((string)$this->input->get($k));
            if ($v !== '') $filtros[$k] = $v;
        }
        foreach (['clientes_id', 'pagina', 'por_pagina'] as $k) {
            $v = (int)$this->input->get($k);
            if ($v > 0) $filtros[$k] = $v;
        }
        if ($this->input->get('atrasados')) $filtros['atrasados'] = 1;
        $this->data['filtros'] = $filtros;
        $ped = $this->painel('pedidos/listar', 'GET', null, $filtros);
        $this->data['pedidos'] = $ped['ok'] ? ($ped['data']['pedidos'] ?? []) : [];
        $this->data['pedidosTotal'] = $ped['ok'] ? (int)($ped['data']['total'] ?? count($this->data['pedidos'])) : 0;
        $this->data['pedidosPagina'] = $ped['ok'] ? (int)($ped['data']['pagina'] ?? 1) : 1;
        $this->data['pedidosPaginas'] = $ped['ok'] ? (int)($ped['data']['paginas'] ?? 1) : 1;
        // Botão de outro módulo só com ele instalado (ex.: Etiqueta QR).
        $this->data['modulosInstalados'] = $ped['ok'] ? ($ped['data']['modulos'] ?? []) : [];
        if (!$ped['ok']) $this->data['erroPainel'] = $ped['error'];
        $tro = $this->painel('trocas/listar');
        $this->data['trocas'] = $tro['ok'] ? ($tro['data']['trocas'] ?? []) : [];
        // Pedidos do site (Sites Pro): fila + contador de novos
        // p/ a aba. Core antigo sem a rota = aba avisa, resto segue.
        $filtrosSite = ['limite' => $aba === 'site' ? 100 : 1];
        foreach (['site_status' => 'status', 'site_busca' => 'busca'] as $get => $chave) {
            $v = trim((string)$this->input->get($get));
            if ($v !== '') $filtrosSite[$chave] = $v;
        }
        if ($this->input->get('site_com_anexo')) $filtrosSite['com_anexo'] = 1;
        $this->data['filtrosSite'] = $filtrosSite;
        $site = $this->painel('pedidos/site_listar', 'GET', null, $filtrosSite);
        $this->data['pedidosSite'] = $site['ok'] ? ($site['data']['pedidos_site'] ?? []) : [];
        $this->data['pedidosSiteNovos'] = $site['ok'] ? (int)($site['data']['novos'] ?? 0) : 0;
        $this->data['pedidosSiteTotal'] = $site['ok'] ? (int)($site['data']['total'] ?? 0) : 0;
        $this->data['erroSite'] = $site['ok'] ? null
            : 'Pedidos do site indisponíveis: atualize o Painel Master (Core) e recarregue. '
            . (string)($site['error'] ?? '');
        foreach (['clientes', 'produtos', 'usuarios', 'grupos', 'os', 'vendas'] as $recurso) {
            $r = $this->painel('mapos/' . $recurso, 'GET', null, ['por_pagina' => 100]);
            $this->data[$recurso] = $r['ok'] ? ($r['data']['data'] ?? []) : [];
        }
        return $this->renderPage('pedidos/pedidos');
    }

    private function redirecionarComResultado(array $res, string $sucesso, string $aba = 'pedidos')
    {
        if ($res['ok']) {
            $avisos = $res['data']['avisos'] ?? [];
            $this->session->set_flashdata('success', $sucesso . ($avisos ? ' Avisos: ' . implode(' ', (array)$avisos) : ''));
        } else {
            $this->session->set_flashdata('error', $res['error'] ?? 'Falha na operação via Painel.');
        }
        redirect('pedidos/aba/' . $aba);
    }

    private function moeda($v): string
    {
        return 'R$ ' . number_format((float)$v, 2, ',', '.');
    }

    /**
     * Mensagem financeira pos-conversao/importacao: o Painel cria a
     * venda/OS aberta, lanca itens e abate o credito; lancamento/
     * conta a receber so nasce ao FATURAR na base (a vista, a prazo
     * ou crediario). Nunca prometer lancamento que ainda nao existe.
     */
    private function msgConversao(array $res, string $destinoRotulo, int $destinoId): string
    {
        $d = $res['data'] ?? [];
        if (!empty($d['conversao_pendente'])) {
            return 'Conversão parcial para ' . $destinoRotulo . ' #' . $destinoId
                . ': retome no mesmo destino para concluir (sem duplicar itens/crédito).';
        }
        $msg = 'Pedido convertido para ' . $destinoRotulo . ' #' . $destinoId;
        if (isset($d['itens_adicionados'])) $msg .= ' (' . (int)$d['itens_adicionados'] . ' item(ns) lançado(s)';
        if ((float)($d['credito_abatido'] ?? 0) > 0) $msg .= ', crédito da troca abatido ' . $this->moeda($d['credito_abatido']);
        if (isset($d['itens_adicionados'])) $msg .= ')';
        return $msg . '. Fature a ' . strtolower($destinoRotulo)
            . ' na base para gerar o lançamento/conta a receber (ou use o crediário do cliente no faturamento, se for o caso) e depois confira em Verificar faturamento.';
    }

    /** Relatórios: tipo/status/período, trocas, aprovações pendentes (via Painel). */

    /**
     * Pedido do site -> pedido/OS/venda (conversão única) ou
     * cadastro de cliente/produto (idempotente; produto da arte
     * não impede abrir a OS depois). Tudo via Painel.
     */
    public function site_converter()
    {
        $destino = trim((string)$this->input->post('destino'));
        $body = [
            'id' => (int)$this->input->post('id'),
            'destino' => $destino,
        ];
        if ($destino === 'produto') {
            $num = static fn($v) => (float)str_replace(',', '.', (string)$v);
            $body['produto'] = [
                'descricao' => trim((string)$this->input->post('produto_descricao')),
                'unidade' => trim((string)($this->input->post('produto_unidade') ?: 'UN')),
                'preco_compra' => $num($this->input->post('produto_preco_compra')),
                'preco_venda' => $num($this->input->post('produto_preco_venda')),
                'estoque' => $num($this->input->post('produto_estoque')),
            ];
        }
        $res = $this->painel('pedidos/site_converter', 'POST', $body);
        if (!$res['ok']) {
            $this->session->set_flashdata('error', $res['error'] ?? 'Falha ao converter o pedido do site.');
            redirect('pedidos/aba/site');
        }
        $d = $res['data'] ?? [];
        $rotulos = ['cliente' => 'Cliente', 'produto' => 'Produto',
            'pedido' => 'Pedido', 'os' => 'OS', 'venda' => 'Venda'];
        $msg = ($rotulos[$destino] ?? 'Destino') . ' #' . (int)($d['destino_id'] ?? 0)
            . (!empty($d['ja_existia']) ? ' já existia (não duplicou).'
                : ($destino === 'produto' || $destino === 'cliente'
                    ? ' cadastrado a partir do pedido do site.'
                    : ' criado a partir do pedido do site.'));
        if ($destino === 'pedido') {
            $msg .= ' Ele está na aba Pedidos (origem: Site), aguardando aprovação/conversão.';
        }
        $avisos = $d['avisos'] ?? [];
        if ($avisos) $msg .= ' Avisos: ' . implode(' ', (array)$avisos);
        $this->session->set_flashdata('success', $msg);
        redirect('pedidos/aba/' . ($destino === 'pedido' ? 'pedidos' : 'site'));
    }

    /** Atender/arquivar pedido do site sem converter. */
    public function site_status()
    {
        $res = $this->painel('pedidos/site_status', 'POST', [
            'id' => (int)$this->input->post('id'),
            'status' => (string)$this->input->post('status'),
        ]);
        $this->redirecionarComResultado($res, 'Pedido do site atualizado.', 'site');
    }

    /**
     * Baixa/ver anexo do pedido do site: conteúdo vem do Painel
     * (base64, usuário logado) e sai daqui com nosniff. Ver=1 só
     * abre imagem/PDF no navegador; o resto sempre baixa.
     */
    public function site_anexo($id = 0)
    {
        $res = $this->painel('pedidos/site_anexo', 'GET', null,
            ['anexo_id' => (int)$id]);
        $anexo = $res['ok'] ? ($res['data']['anexo'] ?? null) : null;
        if (!$anexo || empty($anexo['conteudo_base64'])) {
            $this->session->set_flashdata('error',
                $res['error'] ?? 'Anexo não encontrado.');
            redirect('pedidos/aba/site');
        }
        $conteudo = base64_decode((string)$anexo['conteudo_base64'], true);
        if ($conteudo === false || $conteudo === '') {
            $this->session->set_flashdata('error', 'Anexo indisponível.');
            redirect('pedidos/aba/site');
        }
        $mime = (string)($anexo['mime'] ?? 'application/octet-stream');
        $ver = $this->input->get('ver')
            && (str_starts_with($mime, 'image/') || $mime === 'application/pdf');
        $nome = basename(str_replace('\\', '/', (string)($anexo['nome'] ?? 'anexo')));
        $nome = preg_replace('/[^\p{L}\p{N}._ -]+/u', '-', $nome) ?: 'anexo';
        $this->output
            ->set_content_type($mime)
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_header('Cache-Control: private, no-store')
            ->set_header('Content-Disposition: ' . ($ver ? 'inline' : 'attachment')
                . '; filename="' . str_replace('"', '', $nome) . '"')
            ->set_output($conteudo);
    }

    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        return $this->renderPage('pedidos/pedidos_relatorios');
    }

    /** Dados do relatório p/ o renderizador comum (casca fina). */
    public function ajax_relatorios()
    {
        $query = [];
        foreach (['inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $query[$k] = $v;
        }
        $r = $this->painel('pedidos/relatorios', 'GET', null, $query);
        if (empty($r['ok'])) {
            return $this->responderJson(['ok' => false, 'error' => $r['error'] ?? 'Falha via Painel.']);
        }
        return $this->responderJson(['ok' => true, 'data' => $r['data']]);
    }

    public function salvar_pedido()
    {
        $itens = [];
        $descricoes = (array)$this->input->post('item_descricao');
        foreach ($descricoes as $i => $desc) {
            if (trim((string)$desc) === '') continue;
            $itens[] = [
                'descricao' => trim((string)$desc),
                'produtos_id' => (int)(((array)$this->input->post('item_produto_id'))[$i] ?? 0) ?: null,
                'categoria_item' => (string)(((array)$this->input->post('item_categoria'))[$i] ?? 'produto'),
                'quantidade' => (float)(((array)$this->input->post('item_quantidade'))[$i] ?? 1),
                'preco_custo' => (float)(((array)$this->input->post('item_custo'))[$i] ?? 0),
                'preco_unitario' => (float)(((array)$this->input->post('item_preco'))[$i] ?? 0),
            ];
        }
        $tipo = (string)$this->input->post('tipo');
        if ($tipo === 'troca_fornecedor') { // v3.0.6: foi p/ Compras
            $this->session->set_flashdata('success', 'Troca/devolução com fornecedor agora fica no módulo Compras.');
            redirect('pedidos/aba/novo');
        }
        if (!in_array($tipo, ['cliente', 'troca_cliente', 'estoque'], true)) $tipo = 'cliente';
        $clienteId = (int)$this->input->post('clientes_id') ?: null;
        // Cliente obrigatorio onde o fluxo exige (pedido/troca do cliente);
        // estoque nao exige cliente.
        if (in_array($tipo, ['cliente', 'troca_cliente'], true) && !$clienteId) {
            $this->session->set_flashdata('error', 'Selecione o cliente (busque por nome, documento ou telefone) ou cadastre pelo botão + Novo cliente. Pedido/troca do cliente não salva sem cliente.');
            redirect('pedidos/aba/novo');
        }
        if (!$itens) {
            $this->session->set_flashdata('error', 'Informe ao menos um item (descrição, quantidade e preço).');
            redirect('pedidos/aba/novo');
        }
        // Origem venda/OS e OPCIONAL em todos os tipos.
        $origemTipo = (string)$this->input->post('origem_tipo');
        $origemId = (int)$this->input->post('origem_id') ?: null;
        if (!in_array($origemTipo, ['venda', 'os'], true) || !$origemId) { $origemTipo = null; $origemId = null; }
        // Destino do credito: so troca do cliente escolhe; padrao abater
        // na conversao (comportamento atual), alternativa crediario.
        $creditoDestino = (string)$this->input->post('credito_destino');
        if ($tipo !== 'troca_cliente' || !in_array($creditoDestino, ['crediario', 'abater_conversao'], true)) {
            $creditoDestino = 'abater_conversao';
        }
        $body = [
            'tipo' => $tipo,
            'clientes_id' => $clienteId,
            'origem_tipo' => $origemTipo,
            'origem_id' => $origemId,
            'credito_destino' => $creditoDestino,
            'observacoes' => (string)$this->input->post('observacoes'),
            'valor_abatido' => $tipo === 'troca_cliente'
                ? (float)$this->input->post('valor_abatido') : 0.0,
            'aprovar_agora' => (bool)$this->input->post('aprovar_agora'),
            'prazo_entrega' => (string)$this->input->post('prazo_entrega') ?: null,
            'validade_ate' => (string)$this->input->post('validade_ate') ?: null,
            'valor_desconto' => (float)$this->input->post('valor_desconto'),
            'valor_frete' => (float)$this->input->post('valor_frete'),
            'valor_sinal' => (float)$this->input->post('valor_sinal'),
            'sinal_forma' => (string)$this->input->post('sinal_forma') ?: null,
            'fornecedor_id' => (int)$this->input->post('fornecedor_id') ?: null,
            'previsao_chegada' => (string)$this->input->post('previsao_chegada') ?: null,
            'itens' => $itens,
        ];
        if ($tipo === 'troca_cliente') {
            $body['troca'] = [
                'item_devolvido' => (string)$this->input->post('troca_item_devolvido'),
                'produtos_id' => (int)$this->input->post('troca_produtos_id') ?: null,
                'retornar_estoque' => (bool)$this->input->post('troca_retornar_estoque'),
                'valor_credito' => (float)$this->input->post('valor_abatido'),
                'venda_origem_id' => (int)$this->input->post('troca_venda_origem_id') ?: null,
                'valor_pago_origem' => (float)$this->input->post('troca_valor_pago_origem'),
                'credito_destino' => $creditoDestino,
                'estado_item' => (string)$this->input->post('troca_estado_item'),
                'serial_item' => (string)$this->input->post('troca_serial_item'),
                'foto_base64' => (string)$this->input->post('troca_foto_base64'),
            ];
        }
        $res = $this->painel('pedidos/criar', 'POST', $body);
        $msg = '';
        if ($res['ok']) {
            $msg = 'Pedido ' . ($res['data']['codigo'] ?? '') . ' criado (' . ($res['data']['status'] ?? '')
                . '), líquido ' . $this->moeda($res['data']['valor_liquido'] ?? 0) . '.';
            if (($res['data']['troca_status'] ?? '') === 'creditada_crediario' || !empty($res['data']['crediario'])) {
                $msg .= ' Crédito da troca lançado como saldo a favor no crediário do cliente (não abate de novo na conversão).';
            } elseif ($tipo === 'estoque') {
                $msg .= ' Reposição interna: sem conta a receber de cliente.';
            } else {
                $msg .= ' Nenhum lançamento ainda: ele nasce ao converter e faturar a venda/OS na base.';
            }
        }
        $this->redirecionarComResultado($res, $msg);
    }

    public function aprovar_pedido($id = 0)
    {
        $res = $this->painel('pedidos/aprovar', 'POST', ['pedido_id' => (int)$id]);
        $this->redirecionarComResultado($res, 'Pedido aprovado.');
    }

    public function atualizar_status($id = 0)
    {
        $res = $this->painel('pedidos/status', 'POST', [
            'pedido_id' => (int)$id,
            'status' => (string)$this->input->post('status'),
        ]);
        $this->redirecionarComResultado($res, 'Status atualizado.');
    }

    public function excluir_pedido($id = 0)
    {
        $res = $this->painel('pedidos/excluir', 'POST', ['pedido_id' => (int)$id]);
        $this->redirecionarComResultado($res, 'Pedido excluído.');
    }

    public function editar_pedido($id = 0)
    {
        $body = ['pedido_id' => (int)$id];
        foreach (['observacoes', 'prazo_entrega', 'validade_ate', 'previsao_chegada', 'sinal_forma'] as $k) {
            if ($this->input->post($k) !== null) $body[$k] = (string)$this->input->post($k);
        }
        foreach (['valor_desconto', 'valor_frete', 'valor_sinal'] as $k) {
            if ($this->input->post($k) !== null && $this->input->post($k) !== '') {
                $body[$k] = (float)$this->input->post($k);
            }
        }
        if ($this->input->post('clientes_id')) $body['clientes_id'] = (int)$this->input->post('clientes_id');
        if ($this->input->post('fornecedor_id') !== null && $this->input->post('fornecedor_id') !== '') {
            $body['fornecedor_id'] = (int)$this->input->post('fornecedor_id') ?: null;
        }
        $res = $this->painel('pedidos/editar', 'POST', $body);
        $this->redirecionarComResultado($res, 'Pedido editado.');
    }

    public function duplicar_pedido($id = 0)
    {
        $res = $this->painel('pedidos/duplicar', 'POST', ['pedido_id' => (int)$id]);
        $msg = $res['ok'] ? 'Pedido duplicado: ' . ($res['data']['codigo'] ?? '') . ' (crédito de troca não foi duplicado).' : '';
        $this->redirecionarComResultado($res, $msg);
    }

    public function cancelar_pedido($id = 0)
    {
        $res = $this->painel('pedidos/cancelar', 'POST', [
            'pedido_id' => (int)$id,
            'motivo' => (string)$this->input->post('motivo'),
        ]);
        $this->redirecionarComResultado($res, 'Pedido cancelado (histórico mantido).');
    }

    public function receber_pedido($id = 0)
    {
        $itens = [];
        foreach ((array)$this->input->post('receber_item_id') as $i => $itemId) {
            $qtd = (float)(((array)$this->input->post('receber_quantidade'))[$i] ?? 0);
            if ((int)$itemId > 0 && $qtd > 0) {
                $itens[] = ['item_id' => (int)$itemId, 'quantidade' => $qtd];
            }
        }
        $res = $this->painel('pedidos/receber', 'POST', [
            'pedido_id' => (int)$id, 'itens' => $itens,
            'receber_tudo' => (bool)$this->input->post('receber_tudo'),
        ]);
        $msg = $res['ok'] ? 'Recebimento registrado: ' . ($res['data']['status'] ?? '') . '.' : '';
        $this->redirecionarComResultado($res, $msg);
    }

    public function exportar()
    {
        $query = ['formato' => (string)($this->input->get('formato') ?: 'csv')];
        foreach (['tipo', 'status', 'inicio', 'fim', 'busca'] as $k) {
            $v = trim((string)$this->input->get($k));
            if ($v !== '') $query[$k] = $v;
        }
        $r = $this->painel('pedidos/exportar', 'GET', null, $query);
        if (empty($r['ok'])) {
            $this->session->set_flashdata('error', $r['error'] ?? 'Falha ao exportar.');
            redirect('pedidos/aba/pedidos');
        }
        $d = $r['data'];
        return $this->output
            ->set_content_type((string)($d['mime'] ?? 'text/csv; charset=utf-8'))
            ->set_header('Content-Disposition: attachment; filename="'
                . basename((string)($d['nome_arquivo'] ?? 'pedidos.csv')) . '"')
            ->set_output((string)($d['conteudo'] ?? ''));
    }

    public function ajax_historico($id = 0)
    {
        $r = $this->painel('pedidos/historico', 'GET', null, ['pedido_id' => (int)$id]);
        return $this->responderJson($r['ok']
            ? ['ok' => true, 'data' => $r['data']]
            : ['ok' => false, 'error' => $r['error'] ?? 'Falha via Painel.']);
    }

    public function troca_foto($id = 0)
    {
        $r = $this->painel('trocas/foto', 'GET', null, ['troca_id' => (int)$id]);
        return $this->responderJson($r['ok']
            ? ['ok' => true, 'data' => $r['data']]
            : ['ok' => false, 'error' => $r['error'] ?? 'Sem foto.']);
    }

    public function importar_os()
    {
        $res = $this->painel('pedidos/importar_origem', 'POST', [
            'origem_tipo' => 'os',
            'origem_id' => (int)$this->input->post('os_id'),
            'tipo' => (string)($this->input->post('tipo') ?: 'cliente'),
            'aprovar_agora' => (bool)$this->input->post('aprovar_agora'),
        ]);
        $this->redirecionarComResultado($res, 'Pedido criado a partir da OS.', 'importar');
    }

    public function importar_venda()
    {
        $res = $this->painel('pedidos/importar_origem', 'POST', [
            'origem_tipo' => 'venda',
            'origem_id' => (int)$this->input->post('venda_id'),
            'tipo' => (string)($this->input->post('tipo') ?: 'cliente'),
            'aprovar_agora' => (bool)$this->input->post('aprovar_agora'),
        ]);
        $this->redirecionarComResultado($res, 'Pedido criado a partir da venda.', 'importar');
    }

    /** Importa pedido/troca para uma venda ou OS existente (rastreio no Painel). */
    public function importar_para()
    {
        $res = $this->painel('pedidos/importar_para', 'POST', [
            'pedido_id' => (int)$this->input->post('pedido_id'),
            'destino_tipo' => (string)$this->input->post('destino_tipo'),
            'destino_id' => (int)$this->input->post('destino_id'),
        ]);
        $rotulo = (string)$this->input->post('destino_tipo') === 'os' ? 'OS' : 'Venda';
        $msg = $res['ok'] ? $this->msgConversao($res, $rotulo, (int)$this->input->post('destino_id')) : '';
        $this->redirecionarComResultado($res, $msg);
    }

    public function converter_para_venda($id = 0)
    {
        $res = $this->painel('pedidos/converter_venda', 'POST', ['pedido_id' => (int)$id]);
        $msg = $res['ok'] ? $this->msgConversao($res, 'Venda', (int)($res['data']['venda_id'] ?? $res['data']['destino_id'] ?? 0)) : '';
        $this->redirecionarComResultado($res, $msg);
    }

    /** Converte em OS nova (conversao unica vale igual a venda). */
    public function converter_para_os($id = 0)
    {
        $res = $this->painel('pedidos/converter_os', 'POST', ['pedido_id' => (int)$id]);
        $msg = $res['ok'] ? $this->msgConversao($res, 'OS', (int)($res['data']['os_id'] ?? $res['data']['destino_id'] ?? 0)) : '';
        if (!$res['ok'] && in_array((int)($res['status'] ?? 0), [404, 405], true)) {
            $res['error'] = 'Converter em OS ainda não está disponível no Painel (rota pedidos/converter_os). Atualize o Core/backend e tente de novo; o pedido não foi alterado.';
        }
        $this->redirecionarComResultado($res, $msg);
    }

    /**
     * Imprimir pedido no padrao de documentos da base (imprimir.css:
     * doc-folha/doc-cabecalho/doc-titulo/doc-tabela). Dados pelo Painel:
     * rota pedidos/imprimir (pedido + cliente + empresa/emitente).
     * Sem essa rota no backend, cai para pedidos/listar (sem empresa) e
     * a folha avisa o que falta — nunca inventa dado da empresa.
     */
    public function imprimir($id = 0)
    {
        $id = (int)$id;
        $res = $this->painel('pedidos/imprimir', 'GET', null, ['pedido_id' => $id]);
        $pedido = null; $empresa = null; $cliente = null; $aviso = null;
        if ($res['ok']) {
            $d = (array)$res['data'];
            $pedido = $d['pedido'] ?? $d;
            $empresa = $d['empresa'] ?? $d['emitente'] ?? null;
            $cliente = $d['cliente'] ?? ($pedido['cliente'] ?? null);
        } else {
            $lista = $this->painel('pedidos/listar');
            foreach (($lista['data']['pedidos'] ?? []) as $p) {
                if ((int)($p['id'] ?? 0) === $id) { $pedido = $p; break; }
            }
            $aviso = 'Cabeçalho da empresa indisponível: o Painel ainda não devolve os dados do emitente nesta rota (pedidos/imprimir). Configure/atualize o backend para imprimir com a empresa.';
            if (!$pedido) $aviso = $res['error'] ?? 'Pedido não encontrado para imprimir.';
        }
        $this->data['pedido'] = $pedido;
        $this->data['empresa'] = $empresa;
        $this->data['cliente'] = $cliente;
        $this->data['avisoImprimir'] = $aviso;
        $this->data['usuario'] = $this->usuarioAtual();
        $this->data['pmInfo'] = ['painel_versao' => $this->painelVersao, 'modulo_versao' => '1.0.2', 'conectado' => $this->painelVersao !== null];
        // Folha standalone (como imprimirVenda/imprimirOs nativos), sem layout.
        $this->load->view('pedidos/pedidos_imprimir', $this->data);
    }

    public function verificar_faturamento($id = 0)
    {
        $res = $this->painel('pedidos/verificar_faturamento', 'POST', ['pedido_id' => (int)$id]);
        $msg = $res['ok']
            ? (!empty($res['data']['faturado'])
                ? 'Destino faturado na base: o lançamento/conta a receber é o desse faturamento (forma, vencimento e uso do crediário conferem na venda/OS e no Financeiro). Pedido de troca travado (edição só por admin).'
                : 'Destino ainda não faturado: nenhum lançamento/conta a receber do pedido existe ainda. Fature a venda/OS na base e verifique de novo.')
            : '';
        $this->redirecionarComResultado($res, $msg);
    }

    /**
     * Troca simples (v3.2.27): cliente + valor base; venda/OS de origem
     * opcional (modal de itens); finalizar como saldo de troca
     * (separado do limite) ou converter já em venda/OS nova com o
     * produto/serviço novo informado — abre a venda/OS gerada.
     */
    public function registrar_troca()
    {
        if ((string)$this->input->post('troca_tipo') === 'fornecedor') {
            $this->session->set_flashdata('success', 'Troca/devolução com fornecedor agora fica no módulo Compras.');
            redirect('pedidos/aba/trocas');
        }
        $clienteId = (int)$this->input->post('clientes_id') ?: null;
        if (!$clienteId) {
            $this->session->set_flashdata('error', 'Selecione o cliente da troca (busque por nome, documento ou telefone) ou cadastre pelo botão + Novo cliente.');
            redirect('pedidos/aba/trocas');
        }
        $finalizar = (string)$this->input->post('finalizar');
        if (!in_array($finalizar, ['saldo', 'converter_venda', 'converter_os'], true)) $finalizar = 'saldo';
        $valor = (float)$this->input->post('valor_credito');
        if ($valor <= 0) {
            $this->session->set_flashdata('error', 'Informe o valor base da troca (valor do produto devolvido).');
            redirect('pedidos/aba/trocas');
        }
        $itensOrigem = json_decode((string)$this->input->post('itens_origem_json'), true);
        $novoCategoria = (string)$this->input->post('novo_categoria') === 'servico' ? 'servico' : 'produto';
        $res = $this->painel('trocas/criar', 'POST', [
            'tipo' => 'cliente',
            'clientes_id' => $clienteId,
            'finalizar' => $finalizar,
            'uuid' => (string)$this->input->post('uuid'),
            'item_devolvido' => (string)$this->input->post('item_devolvido'),
            'produtos_id' => (int)$this->input->post('produtos_id') ?: null,
            'retornar_estoque' => (bool)$this->input->post('retornar_estoque'),
            'valor_credito' => $valor,
            'observacoes' => (string)$this->input->post('observacoes'),
            'origem_tipo' => (string)$this->input->post('origem_tipo') ?: null,
            'origem_id' => (int)$this->input->post('origem_id') ?: null,
            'venda_origem_id' => (int)$this->input->post('venda_origem_id') ?: null,
            'valor_pago_origem' => (float)$this->input->post('valor_pago_origem'),
            'estado_item' => (string)$this->input->post('estado_item'),
            'serial_item' => (string)$this->input->post('serial_item'),
            'foto_base64' => (string)$this->input->post('foto_base64'),
            'itens_origem' => is_array($itensOrigem) ? $itensOrigem : [],
            'novo_item' => [
                'categoria_item' => $novoCategoria,
                'produtos_id' => (int)$this->input->post('novo_produtos_id') ?: null,
                'servicos_id' => (int)$this->input->post('novo_servicos_id') ?: null,
                'descricao' => (string)$this->input->post('novo_descricao'),
                'quantidade' => (float)($this->input->post('novo_quantidade') ?: 1),
                'preco_unitario' => (float)$this->input->post('novo_preco'),
            ],
        ]);
        if ($res['ok'] && str_starts_with($finalizar, 'converter_')) {
            $destTipo = $finalizar === 'converter_os' ? 'os' : 'venda';
            $destId = (int)($res['data']['destino_id'] ?? 0);
            $avisos = $res['data']['avisos'] ?? [];
            if (!empty($res['data']['conversao_pendente'])) {
                $this->session->set_flashdata('error', 'Conversão parcial para '
                    . strtoupper($destTipo) . ' #' . $destId
                    . ': retome no pedido da troca (sem duplicar). '
                    . implode(' ', (array)$avisos));
                redirect('pedidos/aba/pedidos');
            }
            if ($destId) {
                $this->session->set_flashdata('success', 'Troca convertida: '
                    . ($destTipo === 'os' ? 'OS' : 'Venda') . ' #' . $destId
                    . ' aberta com o item novo e crédito de ' . $this->moeda($valor) . ' abatido.'
                    . ($avisos ? ' Avisos: ' . implode(' ', (array)$avisos) : ''));
                redirect(($destTipo === 'os' ? 'os' : 'vendas') . '/visualizar/' . $destId);
            }
        }
        $msg = 'Troca registrada, valor base ' . $this->moeda($valor) . '.';
        if (($res['data']['status'] ?? '') === 'creditada_crediario') {
            $resumo = $res['data']['crediario']['resumo'] ?? [];
            $msg .= ' Saldo de troca de '
                . $this->moeda(((int)($resumo['saldo_troca_centavos'] ?? 0)) / 100)
                . ' p/ uso futuro (separado do limite do crediário).';
        }
        $this->redirecionarComResultado($res, $msg, 'trocas');
    }

    /** Deixa o crédito de troca disponível como saldo de troca. */
    public function creditar_troca()
    {
        $res = $this->painel('trocas/creditar_crediario', 'POST', [
            'troca_id' => (int)$this->input->post('troca_id'),
        ]);
        $this->redirecionarComResultado($res, 'Crédito lançado como saldo de troca (separado do limite).', 'trocas');
    }

    /** v3.0.6: troca com fornecedor foi p/ Compras; rota antiga so avisa. */
    public function confirmar_troca_fornecedor($id = 0)
    {
        $this->session->set_flashdata('success', 'Troca/devolução com fornecedor agora fica no módulo Compras.');
        redirect('pedidos/aba/trocas');
    }

    public function aplicar_troca()
    {
        $res = $this->painel('trocas/aplicar', 'POST', [
            'troca_id' => (int)$this->input->post('troca_id'),
            'destino_tipo' => (string)$this->input->post('destino_tipo'),
            'destino_id' => (int)$this->input->post('destino_id'),
        ]);
        $this->redirecionarComResultado($res, 'Crédito da troca aplicado com rastreio.', 'trocas');
    }

    /** Extrai mensagens legíveis do erro devolvido pela base (base_error). */
    private function resumirErroBase($erro): string
    {
        if (is_string($erro)) return trim($erro);
        if (!is_array($erro)) return '';
        $partes = [];
        array_walk_recursive($erro, function ($v, $k) use (&$partes) {
            if (is_string($v) && trim($v) !== '' && !in_array($k, ['code', 'type'], true)) $partes[] = trim($v);
        });
        return implode(' ', array_slice(array_unique($partes), 0, 3));
    }

    /**
     * Resposta do cadastro rápido: com ajax=1 (modal do Novo Pedido)
     * devolve JSON {ok,id,nome,...} sem sair da tela; sem ajax mantém o
     * fluxo da aba Cadastro Rápido (redirect com flash). O csrf_hash novo
     * vai no JSON porque a base regenera o token a cada POST — sem isso o
     * formulário do pedido ficaria com token velho e levaria 403 ao salvar.
     */
    private function responderCadastroRapido(array $res, string $rotulo, string $nomeEnviado)
    {
        if (!$this->input->post('ajax')) {
            $this->redirecionarComResultado($res, $rotulo . ' cadastrado pela API via Painel.', 'cadastros');
            return;
        }
        $saida = ['csrf_hash' => $this->security->get_csrf_hash()];
        if (!$res['ok']) {
            $saida += ['ok' => false, 'error' => $res['error'] ?? 'Falha no cadastro via Painel.'];
        } else {
            $d = $res['data']['data'] ?? $res['data'] ?? [];
            $saida += [
                'ok' => true,
                'id' => (int)($d['id'] ?? 0),
                'nome' => (string)($d['nome'] ?? $d['descricao'] ?? $nomeEnviado),
                'preco_venda' => isset($d['preco_venda']) ? (float)$d['preco_venda'] : null,
                'documento' => (string)($d['documento'] ?? ''),
                'telefone' => (string)(($d['celular'] ?? '') !== '' ? $d['celular'] : ($d['telefone'] ?? '')),
                'avisos' => $res['data']['avisos'] ?? [],
            ];
            if (!$saida['id']) {
                $saida = ['ok' => false, 'csrf_hash' => $saida['csrf_hash'],
                          'error' => $rotulo . ' criado, mas a base não devolveu o id. Recarregue a tela para selecioná-lo.'];
            }
        }
        $this->output->set_content_type('application/json')->set_output(json_encode($saida));
    }

    /**
     * NF-e/XML (v3.0.6): saiu da tela de Pedidos e vai para o modulo
     * Compras. Estas rotas ficam so como redirecionamento amigavel p/
     * link/formulario antigo — nao chamam mais o Painel nem criam
     * pedido. As rotas do Core (pedidos/importar_nfe_*) ficam
     * dormentes p/ o Compras reaproveitar; nada foi removido de la.
     */
    public function importar_nfe_preview()
    {
        $this->session->set_flashdata('success', 'Importação de NF-e/XML do fornecedor agora fica no módulo Compras.');
        redirect('pedidos/aba/pedidos');
    }

    public function importar_nfe_confirmar()
    {
        $this->session->set_flashdata('success', 'Importação de NF-e/XML do fornecedor agora fica no módulo Compras.');
        redirect('pedidos/aba/pedidos');
    }

    public function cadastrar_cliente_rapido()
    {
        $nome = trim((string)$this->input->post('nome'));
        if ($nome === '') {
            $this->responderCadastroRapido(['ok' => false, 'error' => 'Informe o nome do cliente.'], 'Cliente', $nome);
            return;
        }
        $res = $this->painel('cadastros/cliente', 'POST', [
            'nome' => $nome,
            'documento' => (string)$this->input->post('documento'),
            'telefone' => (string)$this->input->post('telefone'),
            'celular' => (string)$this->input->post('celular'),
            'email' => (string)$this->input->post('email'),
            'endereco' => [
                'cep' => (string)$this->input->post('cep'),
                'rua' => (string)$this->input->post('rua'),
                'numero' => (string)$this->input->post('numero'),
                'complemento' => (string)$this->input->post('complemento'),
                'bairro' => (string)$this->input->post('bairro'),
                'cidade' => (string)$this->input->post('cidade'),
                'estado' => (string)$this->input->post('estado'),
            ],
            'observacoes' => (string)$this->input->post('observacoes'),
        ]);
        $this->responderCadastroRapido($res, 'Cliente', $nome);
    }

    public function cadastrar_produto_rapido()
    {
        $descricao = trim((string)$this->input->post('descricao'));
        if ($descricao === '') {
            $this->responderCadastroRapido(['ok' => false, 'error' => 'Informe a descrição do produto.'], 'Produto', $descricao);
            return;
        }
        $res = $this->painel('cadastros/produto', 'POST', [
            'descricao' => $descricao,
            'unidade' => (string)($this->input->post('unidade') ?: 'UN'),
            'preco_compra' => (float)$this->input->post('preco_compra'),
            'preco_venda' => (float)$this->input->post('preco_venda'),
            'estoque' => (float)$this->input->post('estoque'),
        ]);
        $this->responderCadastroRapido($res, 'Produto', $descricao);
    }


    /** JSON p/ a tela (busca/combobox): nunca HTML, csrf renovado junto. */
    private function responderJson(array $saida)
    {
        $saida['csrf_hash'] = $this->security->get_csrf_hash();
        $this->output->set_content_type('application/json')->set_output(json_encode($saida));
    }

    /** Renovação de token CSRF (item 60 do guia): GET leve p/ retentativa. */
    public function ajax_estado()
    {
        $this->responderJson(['ok' => true]);
    }

    /** Busca rápida de clientes (nome/documento/telefone) via Painel. */
    public function ajax_clientes()
    {
        $res = $this->painel('pedidos/clientes', 'GET', null, ['busca' => trim((string)$this->input->get('busca'))]);
        if (!$res['ok']) { $this->responderJson(['ok' => false, 'error' => $res['error']]); return; }
        $this->responderJson(['ok' => true, 'clientes' => $res['data']['clientes'] ?? []]);
    }

    /** Busca rápida de produtos via Painel. */
    public function ajax_produtos()
    {
        $res = $this->painel('pedidos/produtos', 'GET', null, ['busca' => trim((string)$this->input->get('busca'))]);
        if (!$res['ok']) { $this->responderJson(['ok' => false, 'error' => $res['error']]); return; }
        $this->responderJson(['ok' => true, 'produtos' => $res['data']['produtos'] ?? []]);
    }

    /** Busca rápida de serviços (item novo da troca p/ OS). */
    public function ajax_servicos()
    {
        $res = $this->painel('pedidos/servicos', 'GET', null, ['busca' => trim((string)$this->input->get('busca'))]);
        if (!$res['ok']) { $this->responderJson(['ok' => false, 'error' => $res['error']]); return; }
        $this->responderJson(['ok' => true, 'servicos' => $res['data']['servicos'] ?? []]);
    }

    /** Itens/serviços da venda/OS de origem (modal da troca). */
    public function ajax_origem_itens()
    {
        $res = $this->painel('trocas/origem_itens', 'GET', null, [
            'origem_tipo' => (string)$this->input->get('origem_tipo'),
            'origem_id' => (int)$this->input->get('origem_id'),
        ]);
        if (!$res['ok']) { $this->responderJson(['ok' => false, 'error' => $res['error']]); return; }
        $this->responderJson(['ok' => true] + (array)$res['data']);
    }

    /** Últimas vendas do produto (data, forma de pagamento, cliente). */
    public function ajax_ultimas_vendas()
    {
        $res = $this->painel('trocas/ultimas_vendas', 'GET', null, [
            'produto_id' => (int)$this->input->get('produto_id'),
            'limite' => 10,
        ]);
        if (!$res['ok']) { $this->responderJson(['ok' => false, 'error' => $res['error']]); return; }
        $this->responderJson(['ok' => true, 'vendas' => $res['data']['vendas'] ?? [],
                              'aviso' => $res['data']['aviso'] ?? null]);
    }

    /** Entregadores ativos p/ alertar a partir do pedido. */
    public function ajax_entregadores_alerta()
    {
        $res = $this->painel('entregas/entregadores', 'GET', null, ['ativo' => 1]);
        if (!$res['ok']) { $this->responderJson(['ok' => false, 'error' => $res['error']]); return; }
        $this->responderJson(['ok' => true,
            'entregadores' => $res['data']['entregadores'] ?? []]);
    }

    /** Envia alerta p/ o entregador no app (confirma/recusa/responde). */
    public function ajax_alerta_entregador()
    {
        $res = $this->painel('entregas/alerta_enviar', 'POST', [
            'entregador_id' => (int)$this->input->post('entregador_id'),
            'texto' => (string)$this->input->post('texto'),
            'pedido_id' => (int)$this->input->post('pedido_id'),
            'origem_tipo' => 'pedido',
            'origem_ref' => (string)$this->input->post('origem_ref'),
        ]);
        if (!$res['ok']) { $this->responderJson(['ok' => false, 'error' => $res['error']]); return; }
        $this->responderJson(['ok' => true] + (array)$res['data']);
    }

    /** Status/respostas dos alertas deste pedido. */
    public function ajax_alertas_pedido()
    {
        $res = $this->painel('entregas/alertas', 'GET', null,
            ['pedido_id' => (int)$this->input->get('pedido_id')]);
        if (!$res['ok']) { $this->responderJson(['ok' => false, 'error' => $res['error']]); return; }
        $this->responderJson(['ok' => true, 'alertas' => $res['data']['alertas'] ?? []]);
    }

    public function cadastrar_usuario_rapido()
    {
        $res = $this->painel('cadastros/usuario', 'POST', [
            'nome' => (string)$this->input->post('nome'),
            'email' => (string)$this->input->post('email'),
            'senha' => (string)$this->input->post('senha'),
            'cpf' => (string)$this->input->post('cpf'),
            'grupo_id' => (int)$this->input->post('grupo_id'),
        ]);
        $this->redirecionarComResultado($res, 'Usuário cadastrado pela API via Painel.', 'cadastros');
    }
}
