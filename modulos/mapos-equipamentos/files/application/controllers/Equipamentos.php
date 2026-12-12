<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Equipamentos — Módulo Equipamentos v1.0.1 (MIT)
 * Menu: Extras -> Equipamentos (rota "equipamentos", sem prefixo)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo transita
 * pelo Painel Master (index.php?api=modulos&route=equipamentos/...) com
 * a chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-equipamentos_painel.json; a chave nunca
 * vai ao navegador). Valores monetários sempre em CENTAVOS (inteiros).
 *
 * Contrato do backend (Core): equipamentos/listar, equipamentos/detalhe,
 * equipamentos/criar, equipamentos/atualizar, equipamentos/associar_os,
 * equipamentos/desassociar_os, equipamentos/os_detalhe,
 * equipamentos/buscar, equipamentos/criar_e_associar_os,
 * equipamentos/criar_os, equipamentos/criar_venda,
 * equipamentos/associar_venda, equipamentos/clientes, equipamentos/os,
 * equipamentos/vendas, equipamentos/relatorios e equipamentos/config
 * (GET/POST).
 *
 * Aba Equipamentos dentro da OS (v1.0.3): a tela equipamentos/os/{id}
 * é a aba própria da OS (padrão Produtos/Serviços, depois de criar a
 * OS). O link da aba entra na tela da OS da base por patch mínimo do
 * manifesto (patch_aba_equipamentos_os em os/visualizar.php, com
 * backup; desativar/desinstalar remove) e o JS do módulo o move para
 * a faixa de abas. Nenhum arquivo da base é editado pelo módulo.
 *
 * Módulo INDEPENDENTE: sem requiresModules — cadastra equipamentos da
 * empresa e de clientes e os vincula a OS/vendas da base pelo Painel,
 * sem depender de Pedidos, Bancada ou PDV.
 */
class Equipamentos extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    /** Status aceitos (rótulos PT na view/JS). */
    private const STATUS = [
        'em_estoque', 'reservado', 'em_manutencao', 'aguardando_retirada',
        'vendido', 'entregue', 'inativo',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'equipamentos';
        $file = APPPATH . 'cache/pm_mapos-equipamentos_painel.json';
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
     * do navegador NÃO pode forjar usuario_id/usuario_admin.
     * Erro de comunicação mostra a URL chamada (sem a chave).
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
            $this->usuarioAtual(), ['slug' => 'mapos-equipamentos', 'timeout' => 30]);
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

    /** Resposta ajax JSON; CSRF da base regenera a cada POST: devolve o hash novo. */
    private function jsonOut(array $payload, int $status = 200)
    {
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
        if ($this->painelVersao !== null) $payload['painel_versao'] = $this->painelVersao;
        return $this->output->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    /** Corpo JSON enviado pelo JS no campo "payload" (FormData + CSRF). */
    private function payload(): array
    {
        $raw = (string)$this->input->post('payload');
        $json = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($json) ? $json : [];
    }

    /** Repassa ao Painel e devolve {ok, data|error, csrf_hash} ao JS. */
    private function repassar(string $route, string $method = 'POST', ?array $body = null, array $query = [])
    {
        $res = $this->painel($route, $method, $body, $query);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error']], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    /** Filtros da lista vindos da query (validados; vazio = sem filtro). */
    private function filtrosLista(): array
    {
        $status = trim((string)$this->input->get('status'));
        $proprietario = trim((string)$this->input->get('proprietario'));
        return [
            'busca' => trim((string)$this->input->get('busca')),
            'status' => in_array($status, self::STATUS, true) ? $status : '',
            'proprietario' => in_array($proprietario, ['empresa', 'cliente'], true) ? $proprietario : '',
            'tipo' => trim((string)$this->input->get('tipo')),
        ];
    }

    /**
     * Campos do equipamento aceitos de criar/atualizar (whitelist).
     * Preço em centavos; garantia como data (Y-m-d) ou null.
     */
    private function camposEquipamento(array $p): array
    {
        $texto = static fn(string $k): string => trim((string)($p[$k] ?? ''));
        $proprietario = $texto('proprietario_tipo');
        $status = $texto('status');
        $garantia = $texto('garantia_ate');
        return [
            'equipamento' => $texto('equipamento'),
            'tipo' => $texto('tipo'),
            'marca' => $texto('marca'),
            'modelo' => $texto('modelo'),
            'cor' => $texto('cor'),
            'imei' => preg_replace('/\D+/', '', $texto('imei')),
            'num_serie' => $texto('num_serie'),
            'capacidade' => $texto('capacidade'),
            'estado_conservacao' => $texto('estado_conservacao'),
            'acessorios' => $texto('acessorios'),
            'proprietario_tipo' => in_array($proprietario, ['empresa', 'cliente'], true) ? $proprietario : 'empresa',
            'cliente_id' => isset($p['cliente_id']) && (int)$p['cliente_id'] > 0 ? (int)$p['cliente_id'] : null,
            'status' => in_array($status, self::STATUS, true) ? $status : 'em_estoque',
            'preco_venda_centavos' => max(0, (int)($p['preco_venda_centavos'] ?? 0)),
            'custo_centavos' => max(0, (int)($p['custo_centavos'] ?? 0)),
            'produto_id' => isset($p['produto_id']) && (int)$p['produto_id'] > 0 ? (int)$p['produto_id'] : null,
            'garantia_ate' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $garantia) ? $garantia : null,
            'observacoes' => $texto('observacoes'),
        ];
    }

    // ------------------------------------------------------------------
    // Telas
    // ------------------------------------------------------------------

    /** Lista de equipamentos (busca/filtros) + config (tipos do formulário). */
    public function index()
    {
        $r = $this->painel('equipamentos/listar', 'GET', null, $this->filtrosLista());
        $cfg = $this->painel('equipamentos/config', 'GET');
        $this->data['equipamentos'] = $r['ok'] ? ($r['data']['equipamentos'] ?? []) : [];
        $this->data['config'] = $cfg['ok'] ? (array)$cfg['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('equipamentos/equipamentos');
    }

    /** Detalhe: dados, ações (OS/venda), vínculos e histórico. */
    public function detalhe($id = 0)
    {
        $id = (int)$id;
        $r = $this->painel('equipamentos/detalhe', 'GET', null, ['id' => $id]);
        $cfg = $this->painel('equipamentos/config', 'GET');
        $this->data['detalhe'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['equipamentoId'] = $id;
        $this->data['config'] = $cfg['ok'] ? (array)$cfg['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('equipamentos/equipamento_detalhe');
    }

    /**
     * Aba Equipamentos da OS (equipamentos/os/{id}): associados a esta
     * OS (destaque) + equipamentos do cliente da OS, com pesquisa,
     * novo equipamento já vinculado/associado, transferência de outro
     * cliente e desassociar — tudo via Painel (equipamentos/os_detalhe).
     */
    public function os($id = 0)
    {
        $id = (int)$id;
        $r = $this->painel('equipamentos/os_detalhe', 'GET', null, ['os_id' => $id]);
        $cfg = $this->painel('equipamentos/config', 'GET');
        $this->data['osDetalhe'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['osId'] = $id;
        $this->data['config'] = $cfg['ok'] ? (array)$cfg['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('equipamentos/equipamentos_os');
    }

    /** Relatórios (período em dias). */
    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        $dias = max(1, min(3650, (int)($this->input->get('dias') ?: 30)));
        $r = $this->painel('equipamentos/relatorios', 'GET', null, ['dias' => $dias]);
        $this->data['relatorios'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['dias'] = $dias;
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('equipamentos/equipamentos_relatorios');
    }

    /** Administração: tipos, garantia padrão e exigência de IMEI. */
    public function admin()
    {
        $cfg = $this->painel('equipamentos/config', 'GET');
        $this->data['config'] = $cfg['ok'] ? (array)$cfg['data'] : [];
        $this->data['erroPainel'] = $cfg['ok'] ? null : $cfg['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('equipamentos/equipamentos_admin');
    }

    // ------------------------------------------------------------------
    // Ajax (repassam ao Painel; nunca SQL, nunca credencial da base)
    // ------------------------------------------------------------------

    public function ajax_listar()
    {
        return $this->repassar('equipamentos/listar', 'GET', null, $this->filtrosLista());
    }

    public function ajax_detalhe()
    {
        return $this->repassar('equipamentos/detalhe', 'GET', null, [
            'id' => (int)$this->input->get('id'),
        ]);
    }

    public function ajax_criar()
    {
        $campos = $this->camposEquipamento($this->payload());
        if ($campos['equipamento'] === '') {
            return $this->jsonOut(['ok' => false, 'error' => 'Informe o nome do equipamento.']);
        }
        return $this->repassar('equipamentos/criar', 'POST', $campos);
    }

    public function ajax_atualizar()
    {
        $p = $this->payload();
        $id = (int)($p['id'] ?? $p['equipamento_id'] ?? 0);
        if ($id <= 0) return $this->jsonOut(['ok' => false, 'error' => 'Equipamento não identificado.']);
        $campos = $this->camposEquipamento($p);
        $campos['id'] = $id;
        return $this->repassar('equipamentos/atualizar', 'POST', $campos);
    }

    public function ajax_associar_os()
    {
        $p = $this->payload();
        return $this->repassar('equipamentos/associar_os', 'POST', [
            'equipamento_id' => (int)($p['equipamento_id'] ?? 0),
            'os_id' => (int)($p['os_id'] ?? 0),
            'defeito_declarado' => trim((string)($p['defeito_declarado'] ?? '')),
            'defeito_encontrado' => trim((string)($p['defeito_encontrado'] ?? '')),
            // Transferência de outro cliente só com confirmação na tela.
            'transferir' => !empty($p['transferir']),
        ]);
    }

    public function ajax_desassociar_os()
    {
        $p = $this->payload();
        return $this->repassar('equipamentos/desassociar_os', 'POST', [
            'equipamento_id' => (int)($p['equipamento_id'] ?? 0),
            'os_id' => (int)($p['os_id'] ?? 0),
        ]);
    }

    /** Aba da OS: OS + associados + equipamentos do cliente (via Painel). */
    public function ajax_os_detalhe()
    {
        return $this->repassar('equipamentos/os_detalhe', 'GET', null, [
            'os_id' => (int)$this->input->get('os_id'),
        ]);
    }

    /** Pesquisa da aba (IMEI/serial/modelo/cliente) com relação à OS. */
    public function ajax_buscar()
    {
        return $this->repassar('equipamentos/buscar', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
            'os_id' => (int)$this->input->get('os_id'),
        ]);
    }

    /** Novo equipamento a partir da aba: cliente da OS + associado a ela. */
    public function ajax_criar_e_associar_os()
    {
        $p = $this->payload();
        $campos = $this->camposEquipamento($p);
        if ($campos['equipamento'] === '') {
            return $this->jsonOut(['ok' => false, 'error' => 'Informe o nome do equipamento.']);
        }
        $campos['os_id'] = (int)($p['os_id'] ?? 0);
        $campos['defeito_declarado'] = trim((string)($p['defeito_declarado'] ?? ''));
        $campos['defeito_encontrado'] = trim((string)($p['defeito_encontrado'] ?? ''));
        return $this->repassar('equipamentos/criar_e_associar_os', 'POST', $campos);
    }

    public function ajax_criar_os()
    {
        $p = $this->payload();
        $dataFinal = trim((string)($p['data_final'] ?? ''));
        return $this->repassar('equipamentos/criar_os', 'POST', [
            'equipamento_id' => (int)($p['equipamento_id'] ?? 0),
            'cliente_id' => isset($p['cliente_id']) && (int)$p['cliente_id'] > 0 ? (int)$p['cliente_id'] : null,
            'defeito' => trim((string)($p['defeito'] ?? '')),
            'data_final' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFinal) ? $dataFinal : null,
        ]);
    }

    public function ajax_criar_venda()
    {
        $p = $this->payload();
        return $this->repassar('equipamentos/criar_venda', 'POST', [
            'equipamento_id' => (int)($p['equipamento_id'] ?? 0),
            'cliente_id' => isset($p['cliente_id']) && (int)$p['cliente_id'] > 0 ? (int)$p['cliente_id'] : null,
            'preco_centavos' => max(0, (int)($p['preco_centavos'] ?? 0)),
        ]);
    }

    public function ajax_associar_venda()
    {
        $p = $this->payload();
        return $this->repassar('equipamentos/associar_venda', 'POST', [
            'equipamento_id' => (int)($p['equipamento_id'] ?? 0),
            'venda_id' => (int)($p['venda_id'] ?? 0),
        ]);
    }

    /** Seletores com busca (cliente/OS/venda) via Painel. */
    public function ajax_clientes()
    {
        return $this->repassar('equipamentos/clientes', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    public function ajax_os()
    {
        return $this->repassar('equipamentos/os', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    public function ajax_vendas()
    {
        return $this->repassar('equipamentos/vendas', 'GET', null, [
            'busca' => trim((string)$this->input->get('busca')),
        ]);
    }

    public function ajax_relatorios()
    {
        $dias = max(1, min(3650, (int)($this->input->get('dias') ?: 30)));
        $ini = strtotime((string)$this->input->get('inicio'));
        $fim = strtotime((string)$this->input->get('fim'));
        if ($ini && $fim && $fim >= $ini) $dias = (int)(($fim - $ini) / 86400) + 1;
        return $this->repassar('equipamentos/relatorios', 'GET', null, ['dias' => $dias]);
    }

    /** Configuração do módulo: GET lê, POST salva (via Painel). */
    public function ajax_foto_adicionar()
    {
        return $this->repassar('equipamentos/foto_adicionar', 'POST', $this->payload());
    }

    public function ajax_foto_excluir()
    {
        return $this->repassar('equipamentos/foto_excluir', 'POST', $this->payload());
    }

    public function ajax_checklist_salvar()
    {
        return $this->repassar('equipamentos/checklist_salvar', 'POST', $this->payload());
    }

    public function ajax_inativar()
    {
        return $this->repassar('equipamentos/inativar', 'POST', $this->payload());
    }

    public function ajax_duplicar()
    {
        return $this->repassar('equipamentos/duplicar', 'POST', $this->payload());
    }

    public function ajax_excluir()
    {
        return $this->repassar('equipamentos/excluir', 'POST', $this->payload());
    }

    /** Exportar lista/relatório (csv/xls): Painel gera, aqui só baixa. */
    public function ajax_exportar()
    {
        $formato = strtolower(trim((string)$this->input->get('formato'))) ?: 'csv';
        $r = $this->painel('equipamentos/exportar', 'GET', null, ['formato' => $formato]);
        if (!$r['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $r['error']], 200);
        }
        $arquivo = (array)($r['data']['arquivo'] ?? []);
        $conteudo = base64_decode((string)($arquivo['conteudo_base64'] ?? ''), true);
        if ($conteudo === false) {
            return $this->jsonOut(['ok' => false, 'error' => 'Arquivo de exportação ilegível.'], 200);
        }
        $nome = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($arquivo['nome'] ?? 'equipamentos.csv'));
        return $this->output
            ->set_content_type((string)($arquivo['mime'] ?? 'application/octet-stream'))
            ->set_header('Content-Disposition: attachment; filename="' . $nome . '"')
            ->set_header('Content-Length: ' . strlen($conteudo))
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output($conteudo);
    }

    public function ajax_config()
    {
        if ($this->input->method() === 'post') {
            $p = $this->payload();
            $tipos = [];
            foreach ((array)($p['tipos'] ?? []) as $tipo) {
                $tipo = trim((string)(is_array($tipo) ? ($tipo['valor'] ?? $tipo['tipo'] ?? $tipo['nome'] ?? '') : $tipo));
                if ($tipo !== '') $tipos[] = $tipo;
            }
            $statusLista = [];
            foreach ((array)($p['status_lista'] ?? []) as $status) {
                $status = trim((string)(is_array($status) ? ($status['valor'] ?? $status['status'] ?? '') : $status));
                if (in_array($status, self::STATUS, true)) $statusLista[] = $status;
            }
            return $this->repassar('equipamentos/config', 'POST', [
                'tipos' => $tipos,
                'status_lista' => $statusLista ?: self::STATUS,
                'garantia_meses' => max(0, min(120, (int)($p['garantia_meses'] ?? 0))),
                'exigir_imei_celular' => !empty($p['exigir_imei_celular']),
            ]);
        }
        return $this->repassar('equipamentos/config', 'GET');
    }

    /** JS da tela pela rota do controller (hospedagem pode nao servir assets/). */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_equipamentos.js';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* Equipamentos: JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }
}
