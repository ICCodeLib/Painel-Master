<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Bancada — Módulo Bancada do Técnico v1.0.1 (MIT)
 * Menu: Extras -> Bancada (/index.php/bancada)
 *
 * SOMENTE APRESENTAÇÃO + captura de mídia no dispositivo. Dados da OS,
 * laudo, anotações, anexos e pedidos transitam pelo Painel Master
 * (api/modulos.php) com a chave gravada no deploy
 * (application/cache/pm_mapos-bancada_painel.json). Vídeo é gravado em
 * pacotes (chunks) enviados um a um e montados em arquivo temporário
 * dentro da base; ao finalizar, o arquivo vai ao Painel, que o anexa
 * à OS pela APIv2 (anexo dentro da base) e o temporário é apagado.
 */
class Bancada extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const VIDEO_MAX_SEGUNDOS = 120;

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'bancada';
        $file = APPPATH . 'cache/pm_mapos-bancada_painel.json';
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
            $this->usuarioAtual(), ['slug' => 'mapos-bancada', 'timeout' => 60]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    /** Avisos do Painel (ex.: busca achou OS encerrada, fora da Bancada). */
    private function avisoPainel(array $r): ?string
    {
        if (!$r['ok']) return null;
        if (!empty($r['data']['aviso'])) return (string)$r['data']['aviso'];
        $avisos = $r['data']['avisos'] ?? [];
        return $avisos ? implode(' ', array_map('strval', (array)$avisos)) : null;
    }

    private function jsonOut(array $payload, int $status = 200)
    {
        // CSRF da base regenera a cada envio: devolve o hash novo para o
        // próximo pacote do upload em chunks não ser recusado (403).
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
        return $this->output->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    /**
     * A base envia Permissions-Policy: camera=(), microphone=(), ...
     * (seguranca_cabecalhos_helper.php), o que bloqueia o getUserMedia
     * antes mesmo de o navegador pedir permissão. Nas telas da Bancada
     * (normal e tela cheia) liberamos câmera/microfone só para a própria
     * origem e acrescentamos media-src blob: à CSP existente (preview de
     * gravação), preservando o restante da política da base.
     */
    private function liberarCameraMicrofone(): void
    {
        if (headers_sent()) return;
        header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(), payment=(), usb=(), accelerometer=(), gyroscope=(), magnetometer=()', true);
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
        $this->liberarCameraMicrofone();
        $this->data['view'] = $viewName;
        $this->data['relatoriosCentralizadosOcultar'] = $this->relatoriosOcultosNoModulo();
        $this->data['pmAjuda'] = $this->ajudaCache;
        $this->data['pmInfo'] = ['painel_versao' => $this->painelVersao, 'modulo_versao' => '1.0.1', 'conectado' => $this->painelVersao !== null];
        if (method_exists($this, 'layout')) return $this->layout();
        $this->load->view($viewName, $this->data);
    }

    public function index()
    {
        $busca = trim((string)$this->input->get('busca'));
        $u = $this->usuarioAtual();
        $queryFila = ['usuario_id' => $u['usuario_id'], 'busca' => $busca];
        foreach (['prioridade', 'status'] as $k) {
            $v = trim((string)$this->input->get($k));
            if ($v !== '') $queryFila[$k] = $v;
        }
        if ($this->input->get('atrasadas')) $queryFila['atrasadas'] = 1;
        $this->data['filtrosFila'] = $queryFila;
        $r = $this->painel('bancada/os', 'GET', null, $queryFila);
        $this->data['minhas'] = $r['ok'] ? ($r['data']['minhas'] ?? []) : [];
        $this->data['resultados'] = $r['ok'] ? ($r['data']['resultados'] ?? []) : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['avisoBancada'] = $this->avisoPainel($r);
        $this->data['busca'] = $busca;
        $this->data['usuario'] = $u;
        $this->data['osDetalhe'] = null;
        return $this->renderPage('bancada/bancada');
    }

    /** Relatórios: OS por técnico/status, laudos, tempo de bancada (via Painel). */
    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        return $this->renderPage('bancada/bancada_relatorios');
    }

    /** Dados do relatório p/ o renderizador comum (casca fina). */
    public function ajax_relatorios()
    {
        $query = [];
        foreach (['inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $query[$k] = $v;
        }
        $r = $this->painel('bancada/relatorios', 'GET', null, $query);
        if (empty($r['ok'])) {
            return $this->jsonOut(['ok' => false, 'error' => $r['error'] ?? 'Falha via Painel.']);
        }
        return $this->jsonOut(['ok' => true, 'data' => $r['data']]);
    }

    public function os($id = 0)
    {
        $u = $this->usuarioAtual();
        $r = $this->painel('bancada/os_detalhe', 'GET', null, ['os_id' => (int)$id]);
        $this->data['osDetalhe'] = $r['ok'] ? ($r['data']['data'] ?? null) : null;
        $this->data['bancadaSessoes'] = $r['ok'] ? ($r['data']['bancada_sessoes'] ?? []) : [];
        $this->data['bancadaSessaoAberta'] = $r['ok'] ? ($r['data']['bancada_sessao_aberta'] ?? null) : null;
        $this->data['bancadaTempoTotal'] = $r['ok'] ? (int)($r['data']['bancada_tempo_total_segundos'] ?? 0) : 0;
        $this->data['bancadaFila'] = $r['ok'] ? ($r['data']['bancada_fila'] ?? null) : null;
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['avisoBancada'] = $this->avisoPainel($r);
        $this->data['minhas'] = [];
        $this->data['resultados'] = [];
        $this->data['busca'] = '';
        $this->data['usuario'] = $u;
        $prod = $this->painel('mapos/produtos', 'GET', null, ['por_pagina' => 100]);
        $this->data['produtos'] = $prod['ok'] ? ($prod['data']['data'] ?? []) : [];
        return $this->renderPage('bancada/bancada');
    }

    /**
     * Bancada em tela cheia: visão standalone, sem menu/topbar da base.
     * Câmera grande à esquerda; à direita OS (busca por nº), controle de
     * bancada (cronômetro) e laudo/anotações. Dados seguem só pelo Painel.
     */
    public function tela_cheia($id = 0)
    {
        $busca = trim((string)$this->input->get('busca'));
        if ($busca !== '' && ctype_digit($busca)) {
            redirect('bancada/tela_cheia/' . (int)$busca);
        }
        $u = $this->usuarioAtual();
        $this->data['usuario'] = $u;
        $this->data['busca'] = $busca;
        $this->data['osDetalhe'] = null;
        $this->data['minhas'] = [];
        $this->data['resultados'] = [];
        $this->data['erroPainel'] = null;
        $this->data['avisoBancada'] = null;
        if ((int)$id > 0) {
            $r = $this->painel('bancada/os_detalhe', 'GET', null, ['os_id' => (int)$id]);
            $this->data['osDetalhe'] = $r['ok'] ? ($r['data']['data'] ?? null) : null;
            $this->data['bancadaSessoes'] = $r['ok'] ? ($r['data']['bancada_sessoes'] ?? []) : [];
            $this->data['bancadaSessaoAberta'] = $r['ok'] ? ($r['data']['bancada_sessao_aberta'] ?? null) : null;
            $this->data['bancadaTempoTotal'] = $r['ok'] ? (int)($r['data']['bancada_tempo_total_segundos'] ?? 0) : 0;
            $this->data['bancadaFila'] = $r['ok'] ? ($r['data']['bancada_fila'] ?? null) : null;
            $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
            $this->data['avisoBancada'] = $this->avisoPainel($r);
        } else {
            $r = $this->painel('bancada/os', 'GET', null, ['usuario_id' => $u['usuario_id'], 'busca' => $busca]);
            $this->data['minhas'] = $r['ok'] ? ($r['data']['minhas'] ?? []) : [];
            $this->data['resultados'] = $r['ok'] ? ($r['data']['resultados'] ?? []) : [];
            $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
            $this->data['avisoBancada'] = $this->avisoPainel($r);
        }
        $this->liberarCameraMicrofone();
        $this->data['pmInfo'] = ['painel_versao' => $this->painelVersao, 'modulo_versao' => '1.0.1', 'conectado' => $this->painelVersao !== null];
        $this->load->view('bancada/bancada_tela_cheia', $this->data);
    }

    public function importar_os()
    {
        $osId = (int)$this->input->post('os_id');
        $res = $this->painel('bancada/importar_os', 'POST', ['os_id' => $osId]);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error',
            $res['ok'] ? 'OS #' . $osId . ' importada para a sua bancada.' : $res['error']);
        redirect($res['ok'] ? 'bancada/os/' . $osId : 'bancada');
    }

    public function salvar_laudo()
    {
        $osId = (int)$this->input->post('os_id');
        $autosave = (bool)$this->input->post('autosave');
        $res = $this->painel('bancada/laudo', 'POST', [
            'os_id' => $osId,
            'laudo' => (string)$this->input->post('laudo'),
            'autosave' => $autosave,
        ]);
        if ($autosave || $this->input->post('ajax')) {
            return $this->jsonOut($res['ok']
                ? ['ok' => true, 'data' => $res['data']]
                : ['ok' => false, 'error' => $res['error'] ?? 'Falha ao salvar laudo.']);
        }
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error',
            $res['ok'] ? 'Laudo salvo na OS.' : $res['error']);
        redirect($this->input->post('voltar') === 'tela_cheia' ? 'bancada/tela_cheia/' . $osId : 'bancada/os/' . $osId);
    }

    public function anotar()
    {
        $osId = (int)$this->input->post('os_id');
        $res = $this->painel('bancada/anotacao', 'POST', [
            'os_id' => $osId,
            'texto' => (string)$this->input->post('texto'),
        ]);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error',
            $res['ok'] ? 'Anotação registrada na OS.' : $res['error']);
        redirect($this->input->post('voltar') === 'tela_cheia' ? 'bancada/tela_cheia/' . $osId : 'bancada/os/' . $osId);
    }

    /** Pedido vinculado à OS (via rota de Pedidos do Painel), vários itens. */
    public function fazer_pedido()
    {
        $osId = (int)$this->input->post('os_id');
        $tipo = (string)($this->input->post('tipo') ?: 'cliente');
        if ($tipo === 'troca_fornecedor') {
            $this->session->set_flashdata('success', 'Troca/devolução com fornecedor fica no módulo Compras.');
            redirect('bancada/os/' . $osId);
        }
        if (!in_array($tipo, ['cliente', 'estoque', 'troca_cliente'], true)) $tipo = 'cliente';
        $itens = [];
        $descricoes = (array)$this->input->post('item_descricao');
        if ($descricoes && !isset($descricoes[0])) $descricoes = [$descricoes];
        foreach ($descricoes as $i => $desc) {
            if (is_array($desc)) continue;
            if (trim((string)$desc) === '') continue;
            $itens[] = [
                'descricao' => trim((string)$desc),
                'produtos_id' => (int)(((array)$this->input->post('item_produto_id'))[$i] ?? 0) ?: null,
                'quantidade' => (float)(((array)$this->input->post('item_quantidade'))[$i] ?? 1),
                'preco_custo' => (float)(((array)$this->input->post('item_custo'))[$i] ?? 0),
                'preco_unitario' => (float)(((array)$this->input->post('item_preco'))[$i] ?? 0),
            ];
        }
        if (!$itens) {
            $this->session->set_flashdata('error', 'Informe ao menos um item do pedido.');
            redirect('bancada/os/' . $osId);
        }
        $res = $this->painel('pedidos/criar', 'POST', [
            'tipo' => $tipo,
            'clientes_id' => (int)$this->input->post('clientes_id') ?: null,
            'origem_tipo' => 'os',
            'origem_id' => $osId,
            'observacoes' => (string)$this->input->post('observacoes'),
            'aprovar_agora' => (bool)$this->input->post('aprovar_agora'),
            'prazo_entrega' => (string)$this->input->post('prazo_entrega') ?: null,
            'itens' => $itens,
        ]);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error',
            $res['ok'] ? 'Pedido ' . ($res['data']['codigo'] ?? '') . ' criado para a OS #' . $osId . '.' : $res['error']);
        redirect('bancada/os/' . $osId);
    }


    /** Busca de produto p/ o pedido da OS (com estoque). */
    public function ajax_produtos()
    {
        $busca = trim((string)$this->input->get('busca'));
        $r = $this->painel('mapos/produtos', 'GET', null,
            ['por_pagina' => 20, 'busca' => $busca]);
        $produtos = [];
        foreach (($r['data']['data'] ?? []) as $pr) {
            $produtos[] = ['id' => (int)($pr['id'] ?? 0),
                'descricao' => (string)($pr['descricao'] ?? $pr['nome'] ?? ''),
                'preco_venda' => (float)($pr['preco_venda'] ?? 0),
                'preco_custo' => (float)($pr['preco_custo'] ?? $pr['preco_compra'] ?? 0),
                'estoque' => isset($pr['estoque']) ? (float)$pr['estoque'] : null];
        }
        return $this->jsonOut(['ok' => !empty($r['ok']), 'produtos' => $produtos,
            'error' => $r['error'] ?? null]);
    }

    /** Cronômetro gravado (sessões por OS/técnico). */
    public function ajax_cronometro()
    {
        $r = $this->painel('bancada/cronometro', 'POST', [
            'os_id' => (int)$this->input->post('os_id'),
            'acao' => (string)$this->input->post('acao'),
        ]);
        return $this->jsonOut($r['ok']
            ? ['ok' => true, 'data' => $r['data']]
            : ['ok' => false, 'error' => $r['error'] ?? 'Falha no cronômetro.']);
    }

    public function finalizar_servico()
    {
        $osId = (int)$this->input->post('os_id');
        $checklist = [];
        foreach ((array)$this->input->post('checklist_item') as $i => $item) {
            $checklist[] = ['item' => (string)$item,
                'ok' => !empty(((array)$this->input->post('checklist_ok'))[$i])];
        }
        $res = $this->painel('bancada/finalizar', 'POST', [
            'os_id' => $osId, 'checklist' => $checklist,
            'confirmar_pendentes' => (bool)$this->input->post('confirmar_pendentes'),
            'status' => (string)$this->input->post('status'),
        ]);
        $voltar = $this->input->post('voltar') === 'tela_cheia'
            ? 'bancada/tela_cheia/' . $osId : 'bancada/os/' . $osId;
        if ($res['ok']) {
            $avisos = $res['data']['avisos'] ?? [];
            $this->session->set_flashdata('success',
                'Serviço finalizado' . (!empty($res['data']['status_os'])
                    ? ' — OS agora está: ' . $res['data']['status_os'] . '.' : '.')
                . ($avisos ? ' Avisos: ' . implode(' ', (array)$avisos) : ''));
            redirect('bancada');
        }
        $this->session->set_flashdata('error', $res['error'] ?? 'Falha ao finalizar.');
        redirect($voltar);
    }

    public function fila_os()
    {
        $osId = (int)$this->input->post('os_id');
        $res = $this->painel('bancada/fila', 'POST', [
            'os_id' => $osId,
            'prioridade' => (string)$this->input->post('prioridade'),
            'prazo' => (string)$this->input->post('prazo'),
        ]);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error',
            $res['ok'] ? 'Fila atualizada (prioridade/prazo).' : ($res['error'] ?? 'Falha.'));
        redirect($osId ? 'bancada/os/' . $osId : 'bancada');
    }

    public function transferir_os()
    {
        $osId = (int)$this->input->post('os_id');
        $res = $this->painel('bancada/transferir', 'POST', [
            'os_id' => $osId,
            'acao' => (string)($this->input->post('acao') ?: 'transferir'),
            'tecnico_id' => (int)$this->input->post('tecnico_id'),
        ]);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error',
            $res['ok'] ? ($res['data']['message'] ?? 'OS transferida.') : ($res['error'] ?? 'Falha.'));
        redirect('bancada');
    }

    public function ajax_laudo_historico($id = 0)
    {
        $r = $this->painel('bancada/laudo_historico', 'GET', null, ['os_id' => (int)$id]);
        return $this->jsonOut($r['ok']
            ? ['ok' => true, 'data' => $r['data']]
            : ['ok' => false, 'error' => $r['error'] ?? 'Falha via Painel.']);
    }

    public function anexo_meta()
    {
        $osId = (int)$this->input->post('os_id');
        $res = $this->painel('bancada/anexo_meta', 'POST', [
            'os_id' => $osId,
            'anexo_id' => (int)$this->input->post('anexo_id'),
            'legenda' => (string)$this->input->post('legenda'),
            'momento' => (string)$this->input->post('momento'),
        ]);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error',
            $res['ok'] ? 'Legenda do anexo salva.' : ($res['error'] ?? 'Falha.'));
        redirect('bancada/os/' . $osId);
    }

    public function anexo_excluir()
    {
        $osId = (int)$this->input->post('os_id');
        $res = $this->painel('bancada/anexo_excluir', 'POST', [
            'os_id' => $osId,
            'anexo_id' => (int)$this->input->post('anexo_id'),
        ]);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error',
            $res['ok'] ? 'Anexo excluído.' : ($res['error'] ?? 'Falha.'));
        redirect('bancada/os/' . $osId);
    }

    public function exportar()
    {
        $query = ['formato' => (string)($this->input->get('formato') ?: 'csv')];
        foreach (['inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $query[$k] = $v;
        }
        $r = $this->painel('bancada/exportar', 'GET', null, $query);
        if (empty($r['ok'])) {
            $this->session->set_flashdata('error', $r['error'] ?? 'Falha ao exportar.');
            redirect('bancada/relatorios');
        }
        $d = $r['data'];
        return $this->output
            ->set_content_type((string)($d['mime'] ?? 'text/csv; charset=utf-8'))
            ->set_header('Content-Disposition: attachment; filename="'
                . basename((string)($d['nome_arquivo'] ?? 'bancada.csv')) . '"')
            ->set_output((string)($d['conteudo'] ?? ''));
    }

    /** Laudo imprimível (salvar como PDF pelo navegador). */
    public function imprimir_laudo($id = 0)
    {
        $r = $this->painel('bancada/os_detalhe', 'GET', null, ['os_id' => (int)$id]);
        $os = $r['ok'] ? ($r['data']['data'] ?? null) : null;
        if (!$os) show_404();
        $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $anexos = '';
        foreach (($os['anexos'] ?? []) as $an) {
            $anexos .= '<li>' . $h($an['nome'] ?? '')
                . (!empty($an['momento']) ? ' (' . $h($an['momento']) . ')' : '')
                . (!empty($an['legenda']) ? ' — ' . $h($an['legenda']) : '') . '</li>';
        }
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
            . '<title>Laudo OS #' . (int)$id . '</title>'
            . '<style>body{font-family:Arial,sans-serif;margin:32px;color:#111}h1{font-size:20px}'
            . '.muted{color:#555}pre{white-space:pre-wrap;font-family:inherit}'
            . '@media print{button{display:none}}</style></head><body>'
            . '<button onclick="window.print()">Imprimir / salvar PDF</button>'
            . '<h1>Laudo técnico — OS #' . (int)$id . '</h1>'
            . '<p class="muted">Cliente: ' . $h($os['cliente']['nome'] ?? '')
            . ' · Equipamento: ' . $h($os['descricao_produto'] ?? '')
            . ' · Status: ' . $h($os['status']['nome'] ?? $os['status'] ?? '') . '</p>'
            . (!empty($os['defeito']) ? '<p><strong>Defeito relatado:</strong> ' . $h($os['defeito']) . '</p>' : '')
            . '<h2>Laudo</h2><pre>' . $h($os['laudo_tecnico'] ?? '') . '</pre>'
            . ($anexos !== '' ? '<h2>Anexos</h2><ul>' . $anexos . '</ul>' : '')
            . '<p class="muted">Gerado pela Bancada via Painel Master em ' . date('d/m/Y H:i') . '.</p>'
            . '</body></html>';
        return $this->output->set_content_type('text/html; charset=utf-8')->set_output($html);
    }

    private function tmpDir(): string
    {
        $dir = APPPATH . 'cache/pm_bancada_uploads';
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        return $dir;
    }

    private function tmpFile(string $uploadId): ?string
    {
        if (!preg_match('/^[a-z0-9-]{8,64}$/', $uploadId)) return null;
        return $this->tmpDir() . DIRECTORY_SEPARATOR . $uploadId . '.part';
    }

    /**
     * Recebe um pacote (chunk) de vídeo/foto e anexa ao arquivo
     * temporário na base. O dispositivo nunca precisa segurar o vídeo
     * inteiro na memória: grava e envia em pacotes.
     */
    public function gravar_chunk()
    {
        $uploadId = (string)$this->input->post('upload_id');
        $file = $this->tmpFile($uploadId);
        if (!$file || empty($_FILES['chunk']['tmp_name'])) {
            return $this->jsonOut(['ok' => false, 'error' => 'Pacote inválido.'], 422);
        }
        $in = fopen($_FILES['chunk']['tmp_name'], 'rb');
        $out = fopen($file, 'ab');
        if (!$in || !$out) return $this->jsonOut(['ok' => false, 'error' => 'Falha ao gravar pacote.'], 500);
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        return $this->jsonOut(['ok' => true, 'bytes' => filesize($file)]);
    }

    /** Finaliza: envia o arquivo montado ao Painel, que anexa à OS. */
    public function finalizar_anexo()
    {
        $uploadId = (string)$this->input->post('upload_id');
        $osId = (int)$this->input->post('os_id');
        $nome = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($this->input->post('nome') ?: 'anexo-bancada'));
        $file = $this->tmpFile($uploadId);
        if (!$file || !$osId || !is_file($file) || filesize($file) === 0) {
            return $this->jsonOut(['ok' => false, 'error' => 'Arquivo temporário não encontrado.'], 422);
        }
        if (!$this->painelCfg) return $this->jsonOut(['ok' => false, 'error' => 'Sem configuração do Painel.'], 500);
        // Multipart pelo helper único (assinado; usuário da sessão).
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Helper do Painel não implantado nesta base. Reimplante o módulo pelo Painel Master.'], 500);
        }
        require_once $helper;
        $r = pm_painel_chamar($this->painelCfg, 'bancada/anexo', 'POST', null, [],
            $this->usuarioAtual(), [
                'slug' => 'mapos-bancada', 'timeout' => 180,
                'multipart' => [
                    'fields' => ['os_id' => $osId],
                    'arquivo_caminho' => $file,
                    'arquivo_nome' => $nome,
                ],
            ]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        if (!empty($r['ok'])) {
            @unlink($file);
            return $this->jsonOut(['ok' => true, 'anexo' => $r['data'] ?? null]);
        }
        return $this->jsonOut(['ok' => false, 'error' => (string)($r['error'] ?? 'Painel indisponível.')], 502);
    }

    /**
     * Arquivo de um anexo da OS (miniatura/visualização/download):
     * sessão + permissão pmBancada (permissions_map) e o binário vem
     * do Painel (rota bancada/anexo_arquivo), que busca na APIv2 da
     * base com a credencial da instalação. Navegador nunca vê chave
     * do módulo, credencial da base nem caminho interno do arquivo.
     */
    public function anexo($osId = 0, $anexoId = 0)
    {
        $osId = (int)$osId;
        $anexoId = (int)$anexoId;
        if (!$osId || !$anexoId || !$this->painelCfg
            || empty($this->painelCfg['painel_url']) || empty($this->painelCfg['module_key'])) {
            show_404();
        }
        $query = ['os_id' => $osId, 'anexo_id' => $anexoId];
        if ($this->input->get('miniatura')) $query['miniatura'] = 1;
        if ($this->input->get('download')) $query['download'] = 1;
        // Binário pelo helper único (assinado; usuário da sessão).
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) show_404();
        require_once $helper;
        $r = pm_painel_chamar($this->painelCfg, 'bancada/anexo_arquivo', 'GET',
            null, $query, $this->usuarioAtual(), [
                'slug' => 'mapos-bancada', 'timeout' => 180, 'binario' => true,
            ]);
        if (empty($r['ok'])) {
            show_404();
        }
        $headers = implode("\r\n", (array)($r['headers'] ?? []));
        $body = (string)($r['body'] ?? '');
        // Repassa só cabeçalhos seguros decididos pelo Painel.
        foreach (['Content-Type', 'Content-Disposition', 'X-Content-Type-Options',
                  'Content-Security-Policy', 'Cache-Control'] as $nomeHeader) {
            if (preg_match('/^' . $nomeHeader . ':\s*(.+)$/mi', $headers, $m)) {
                header($nomeHeader . ': ' . trim($m[1]));
            }
        }
        header('Content-Length: ' . strlen($body));
        echo $body;
        exit;
    }

    /** Anexo simples (foto da galeria/arquivo) pelo mesmo caminho em pacotes. */
    public function cancelar_upload()
    {
        $file = $this->tmpFile((string)$this->input->post('upload_id'));
        if ($file && is_file($file)) @unlink($file);
        return $this->jsonOut(['ok' => true]);
    }

    /** JS da tela pela rota do controller (hospedagem pode nao servir assets/). */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_bancada.js';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* Bancada: JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }
}
