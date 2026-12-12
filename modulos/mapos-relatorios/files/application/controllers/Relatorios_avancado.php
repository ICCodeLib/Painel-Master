<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Relatorios_avancado — Módulo Relatórios Avançado v1.0.1 (MIT)
 * Menu: Extras -> Relatórios (rota "relatorios_avancado", sem prefixo;
 * "relatorios" é o controller nativo da base e não pode ser reusado)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo transita
 * pelo Painel Master (index.php?api=modulos&route=relatorios/...) com a
 * chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-relatorios_painel.json; a chave nunca vai
 * ao navegador). Valores monetários sempre em CENTAVOS nas respostas.
 *
 * A tela é declarativa: abas, filtros, colunas, gráfico, CSV e
 * impressão são montados a partir do registro de relatórios que o
 * Painel devolve em relatorios/catalogo (id/título/descrição/filtros/
 * colunas). Relatório novo no registro aparece aqui sem reescrever a
 * tela. Permissões por grupo (pmRelatorios = todos; Vendas/OS/
 * Estoque/Clientes/Financeiro = só o grupo; pmRelatoriosCusto =
 * custo/margem; pmRelatoriosExportar = CSV/XLS/PDF, com auditoria
 * no Painel). Padrão: só admin/gerente. Sem ela o
 * item some do Extras e as rotas respondem acesso negado da base.
 *
 * Contrato do backend (Core): relatorios/catalogo, relatorios/gerar e
 * relatorios/config (GET; ajustes vivem em Extras → Configurações do
 * Painel, via configSchema do manifesto). Módulo INDEPENDENTE: sem
 * requiresModules.
 */
class Relatorios_avancado extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'relatorios_avancado';
        $file = APPPATH . 'cache/pm_mapos-relatorios_painel.json';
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
     * navegador). Erro de comunicação mostra a URL chamada (sem a chave).
     */
    /** Ponte módulo->Painel: helper único do Core (HMAC, sessão vence). */
    private function painel(string $route, array $query = [], ?array $body = null): array
    {
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) {
            $admin = !empty($this->usuarioAtual()['usuario_admin']);
            return ['ok' => false, 'error' => $admin
                ? 'Helper do Painel não implantado nesta base. Reimplante o módulo pelo Painel Master.'
                : 'Serviço indisponível agora. Tente de novo; se repetir, avise o administrador.'];
        }
        require_once $helper;
        $r = pm_painel_chamar($this->painelCfg, $route,
            $body === null ? 'GET' : 'POST', $body, $query,
            $this->usuarioAtual(), [
                'slug' => 'mapos-relatorios', 'timeout' => 120,
                'usuario_na_query' => true,
            ]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    /** Filtros aceitos, vindos da query (o Painel valida de novo). */
    private function filtros(): array
    {
        $filtros = [];
        foreach (['id', 'inicio', 'fim', 'operador_id', 'tecnico_id', 'status_id',
                  'forma', 'agrupamento', 'dias_parado', 'dias_inativo', 'limite'] as $campo) {
            $valor = $this->input->get($campo);
            if ($valor !== null && trim((string)$valor) !== '') {
                $filtros[$campo] = trim((string)$valor);
            }
        }
        return $filtros;
    }

    private function jsonOut(array $payload, int $status = 200)
    {
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
        if ($this->painelVersao !== null) $payload['painel_versao'] = $this->painelVersao;
        return $this->output->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    private function repassar(string $route, array $query = [])
    {
        $res = $this->painel($route, $query);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                                   'code' => $res['code'] ?? ''], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    // ------------------------------------------------------------------
    // Tela e ajax (repassam ao Painel; nunca SQL, nunca credencial)
    // ------------------------------------------------------------------

    /** Tela única: catálogo declarativo + relatório gerado pelo JS. */
    /**
     * JS do modulo servido pela rota do controller (v1.0.1, padrao TV
     * v2.1.1 / guia item 102): mesma origem (CSP script-src 'self'), sem
     * depender de a hospedagem servir a pasta assets/ da base — onde
     * assets/ falha, os botoes morriam em silencio. Le o arquivo
     * implantado em assets/js/pm_relatorios.js (fonte unica; a view tambem
     * carrega o arquivo direto como reserva, com guarda anti-dupla
     * execucao no JS).
     */
    public function asset_js()
    {
        return $this->servirAssetJs('pm_relatorios.js', 'Relatórios');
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
        $catalogo = $this->painel('relatorios/catalogo');
        $cfgAjuda = $this->painel('config');
        $this->data['pmAjuda'] = (!empty($cfgAjuda['ok'])
            && is_array($cfgAjuda['data']['ajuda'] ?? null))
            ? $cfgAjuda['data']['ajuda'] : null;
        $this->data['catalogo'] = $catalogo['ok'] ? (array)$catalogo['data'] : [];
        $this->data['erroPainel'] = $catalogo['ok'] ? null : $catalogo['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        $this->data['ehAdmin'] = !empty($this->data['usuario']['usuario_admin']);
        $this->data['view'] = 'relatorios_avancado/relatorios_avancado';
        $this->data['pmInfo'] = [
            'painel_versao' => $this->painelVersao,
            'modulo_versao' => self::MODULO_VERSAO,
            'conectado' => $this->painelVersao !== null,
        ];
        if (method_exists($this, 'layout')) {
            return $this->layout();
        }
        $this->load->view('relatorios_avancado/relatorios_avancado', $this->data);
    }

    public function ajax_catalogo()
    {
        return $this->repassar('relatorios/catalogo');
    }

    public function ajax_gerar()
    {
        return $this->repassar('relatorios/gerar', $this->filtros());
    }

    /** Relatório de outro módulo, gerado na área central (1.0.1). */
    public function ajax_modulo()
    {
        $query = [];
        foreach (['slug', 'id', 'inicio', 'fim'] as $k) {
            $v = trim((string)$this->input->get($k));
            if ($v !== '') $query[$k] = $v;
        }
        return $this->repassar('relatorios/modulo', $query);
    }


    /**
     * Editor de layout: SOMENTE administrador pode visualizar ou
     * editar. Não-admin nem vê o botão (view) e aqui é recusado
     * (403 JSON) antes de falar com o Painel, que também recusa.
     */
    public function ajax_layout()
    {
        if (empty($this->usuarioAtual()['usuario_admin'])) {
            return $this->jsonOut(['ok' => false, 'code' => 'FORBIDDEN',
                'error' => 'Editor de layout dos relatórios é somente para administrador da base.'], 403);
        }
        if (strtoupper((string)$this->input->method()) === 'POST') {
            $raw = json_decode((string)$this->input->post('payload'), true);
            if (!is_array($raw)) {
                $raw = json_decode((string)$this->input->raw_input_stream, true);
            }
            $layout = is_array($raw['layout'] ?? null) ? $raw['layout'] : [];
            $res = $this->painel('relatorios/layout', [], ['layout' => $layout]);
        } else {
            $res = $this->painel('relatorios/layout');
        }
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                'code' => $res['code'] ?? ''], (int)($res['status'] ?? 200) ?: 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    /**
     * Registra a exportação no Painel (auditoria) e confere
     * pmRelatoriosExportar: sem permissão, CSV/XLS nem baixa.
     * Retorna erro (string) ou null.
     */
    private function registrarExportacao(string $formato, array $dados): ?string
    {
        $relatorio = (array)($dados['relatorio'] ?? []);
        $periodo = (array)($dados['periodo'] ?? []);
        $res = $this->painel('relatorios/exportacao', [], [
            'formato' => $formato,
            'relatorio_id' => (string)($relatorio['id'] ?? ''),
            'relatorio_titulo' => (string)($relatorio['titulo'] ?? ''),
            'periodo_inicio' => (string)($periodo['inicio'] ?? ''),
            'periodo_fim' => (string)($periodo['fim'] ?? ''),
            'linhas' => count((array)($dados['linhas'] ?? [])),
        ]);
        return $res['ok'] ? null : (string)$res['error'];
    }

    /** Auditoria de PDF/imprimir e de relatório de módulo (POST). */
    public function ajax_exportacao()
    {
        $raw = json_decode((string)$this->input->post('payload'), true);
        if (!is_array($raw)) {
            $raw = json_decode((string)$this->input->raw_input_stream, true);
        }
        $raw = is_array($raw) ? $raw : [];
        $res = $this->painel('relatorios/exportacao', [], [
            'formato' => (string)($raw['formato'] ?? 'pdf'),
            'relatorio_id' => mb_substr((string)($raw['relatorio_id'] ?? ''), 0, 120),
            'relatorio_titulo' => mb_substr((string)($raw['relatorio_titulo'] ?? ''), 0, 200),
            'periodo_inicio' => mb_substr((string)($raw['periodo_inicio'] ?? ''), 0, 10),
            'periodo_fim' => mb_substr((string)($raw['periodo_fim'] ?? ''), 0, 10),
            'linhas' => max(0, (int)($raw['linhas'] ?? 0)),
        ]);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                'code' => $res['code'] ?? ''], (int)($res['status'] ?? 200) ?: 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    /** Formata valor do relatório (centavos/pct/data) p/ exportação. */
    private function fmtExport($valor, string $tipo): string
    {
        if ($valor === null || $valor === '') return '';
        switch ($tipo) {
            case 'moeda': return number_format(((int)$valor) / 100, 2, ',', '.');
            case 'pct': return number_format((float)$valor, 1, ',', '.') . '%';
            case 'data':
                $t = strtotime((string)$valor);
                return $t ? date('d/m/Y', $t) : (string)$valor;
            case 'dias':
                return is_numeric($valor) ? str_replace('.', ',', (string)$valor) : (string)$valor;
            default: return (string)$valor;
        }
    }

    /**
     * Resolve placeholders {{...}} do cabeçalho/rodapé com os dados
     * que o Painel devolveu (empresa da base via Painel, relatório,
     * filtros, usuário, geração). {{pagina}}/{{paginas}} só existem
     * na impressão/XLS (códigos &P/&N); na exportação em arquivo
     * viram "—" quando não há paginação. {{logo}} vira a URL do logo
     * em CSV/XLS (na tela/impressão é imagem, pelo JS).
     */
    private function layoutTexto(string $modelo, array $dados, string $destino): string
    {
        $rel = (array)($dados['relatorio'] ?? []);
        $per = (array)($dados['periodo'] ?? []);
        $emp = (array)($dados['empresa'] ?? []);
        $usr = (array)($dados['usuario'] ?? []);
        $gerado = strtotime((string)($dados['gerado_em'] ?? '')) ?: time();
        $filtros = [];
        foreach ((array)($dados['filtros_aplicados'] ?? []) as $k => $v) {
            if ($v === '' || $v === null || $v === 0 || $v === '0') continue;
            if (in_array($k, ['inicio', 'fim'], true)) continue;
            $filtros[] = $k . ': ' . $v;
        }
        $resumoTxt = [];
        foreach ((array)($dados['resumo'] ?? []) as $item) {
            $resumoTxt[] = (string)($item['label'] ?? '') . ': '
                . $this->fmtExport($item['valor'] ?? null, (string)($item['tipo'] ?? 'texto'));
        }
        $totalLinhas = count((array)($dados['linhas'] ?? []));
        foreach ((array)($dados['extras'] ?? []) as $extra) {
            $totalLinhas += count((array)($extra['linhas'] ?? []));
        }
        $mapa = [
            'empresa' => (string)($emp['nome'] ?? ''),
            'documento' => (string)($emp['documento'] ?? ''),
            'inscricao_estadual' => (string)($emp['inscricao_estadual'] ?? ''),
            'endereco' => (string)($emp['endereco'] ?? ''),
            'rua' => (string)($emp['rua'] ?? ''), 'numero' => (string)($emp['numero'] ?? ''),
            'bairro' => (string)($emp['bairro'] ?? ''), 'cidade' => (string)($emp['cidade'] ?? ''),
            'uf' => (string)($emp['uf'] ?? ''), 'cep' => (string)($emp['cep'] ?? ''),
            'telefone' => (string)($emp['telefone'] ?? ''), 'email' => (string)($emp['email'] ?? ''),
            'logo' => (string)($emp['logo_url'] ?? ''),
            'relatorio' => (string)($rel['titulo'] ?? 'Relatório'),
            'descricao' => (string)($rel['descricao'] ?? ''),
            'periodo' => $this->fmtExport($per['inicio'] ?? null, 'data') . ' a '
                . $this->fmtExport($per['fim'] ?? null, 'data'),
            'inicio' => $this->fmtExport($per['inicio'] ?? null, 'data'),
            'fim' => $this->fmtExport($per['fim'] ?? null, 'data'),
            'filtros' => $filtros ? implode(' · ', $filtros) : 'sem filtros adicionais',
            'total_linhas' => (string)$totalLinhas,
            'resumo' => implode(' · ', $resumoTxt),
            'data' => date('d/m/Y', $gerado), 'hora' => date('H:i', $gerado),
            'data_hora' => date('d/m/Y H:i', $gerado),
            'usuario' => (string)($usr['nome'] ?? ''),
            'pagina' => $destino === 'xls-print' ? '&P' : '—',
            'paginas' => $destino === 'xls-print' ? '&N' : '—',
            'base' => (string)($dados['base_nome'] ?? ''),
            'painel_versao' => (string)($this->painelVersao ?? ''),
            'modulo_versao' => self::MODULO_VERSAO,
        ];
        if ($destino !== 'xls-print') {
            // Paginação só existe na impressão: fora dela o segmento
            // some (nada de "Página — de —" no corpo/CSV).
            $modelo = (string)preg_replace(
                '/P[áa]gina\s*\{\{\s*pagina\s*\}\}\s*de\s*\{\{\s*paginas\s*\}\}/iu',
                '', $modelo);
        }
        return (string)preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/',
            fn($m) => $mapa[$m[1]] ?? '', $modelo);
    }

    /** Linhas do cabeçalho/rodapé já resolvidas (sem linhas vazias). */
    private function layoutLinhas(array $dados, string $parte, string $destino): array
    {
        $modelo = (string)(($dados['layout'] ?? [])[$parte] ?? '');
        if (trim($modelo) === '') return [];
        $linhas = [];
        foreach (preg_split('/\r\n|\r|\n/', $modelo) as $linha) {
            $resolvida = trim($this->layoutTexto($linha, $dados, $destino));
            // Linha que era só placeholder vazio (ex.: logo sem logo) some.
            if ($resolvida !== '') $linhas[] = $resolvida;
        }
        return $linhas;
    }

    /** Resumo já está no cabeçalho/rodapé via {{resumo}}? Não duplicar. */
    private function resumoNoLayout(array $dados): bool
    {
        $layout = (array)($dados['layout'] ?? []);
        return str_contains((string)($layout['cabecalho'] ?? ''), '{{resumo}}')
            || str_contains((string)($layout['rodape'] ?? ''), '{{resumo}}');
    }

    /**
     * Download CSV do relatório (gerado pelo Painel; aqui só formata).
     * Separador ";" e decimal com vírgula, BOM UTF-8: abre direto no
     * Excel/LibreOffice em português. Cabeçalho/rodapé do layout + resumo (uma vez) + tabela
     * principal + tabelas extras declaradas pelo relatório.
     */
    public function csv()
    {
        $res = $this->painel('relatorios/gerar', $this->filtros());
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error']], 200);
        }
        $dados = (array)$res['data'];
        $erroExport = $this->registrarExportacao('csv', $dados);
        if ($erroExport !== null) {
            return $this->jsonOut(['ok' => false, 'error' => $erroExport], 403);
        }
        $relatorio = (array)($dados['relatorio'] ?? []);
        $periodo = (array)($dados['periodo'] ?? []);
        $fmt = fn($v, $t) => $this->fmtExport($v, (string)$t);
        $celula = fn(string $v): string => '"' . str_replace('"', '""', $v) . '"';
        $linhasCsv = [];
        // Cabeçalho do layout (sem repetir título/período fora dele).
        foreach ($this->layoutLinhas($dados, 'cabecalho', 'csv') as $linha) {
            $linhasCsv[] = $celula($linha);
        }
        if ($linhasCsv) $linhasCsv[] = '';
        // Resumo uma única vez: se {{resumo}} está no layout, não repete.
        if (!$this->resumoNoLayout($dados)) {
            foreach ((array)($dados['resumo'] ?? []) as $item) {
                $linhasCsv[] = $celula((string)($item['label'] ?? '')) . ';'
                    . $celula($fmt($item['valor'] ?? null, (string)($item['tipo'] ?? 'texto')));
            }
            if (!empty($dados['resumo'])) $linhasCsv[] = '';
        }
        $tabela = function (array $colunas, array $linhas) use (&$linhasCsv, $fmt, $celula) {
            $linhasCsv[] = implode(';', array_map(
                fn($c) => $celula((string)($c['label'] ?? '')), $colunas));
            foreach ($linhas as $linha) {
                $celulas = [];
                foreach ($colunas as $coluna) {
                    $celulas[] = $celula($fmt($linha[$coluna['key']] ?? null,
                        (string)($coluna['type'] ?? 'texto')));
                }
                $linhasCsv[] = implode(';', $celulas);
            }
        };
        $tabela((array)($relatorio['colunas'] ?? []), (array)($dados['linhas'] ?? []));
        foreach ((array)($dados['extras'] ?? []) as $extra) {
            $linhasCsv[] = '';
            $linhasCsv[] = $celula((string)($extra['titulo'] ?? ''));
            $tabela((array)($extra['colunas'] ?? []), (array)($extra['linhas'] ?? []));
        }
        foreach ((array)($dados['avisos'] ?? []) as $aviso) {
            $linhasCsv[] = '';
            $linhasCsv[] = $celula('Aviso: ' . (string)$aviso);
        }
        $rodape = $this->layoutLinhas($dados, 'rodape', 'csv');
        if ($rodape) {
            $linhasCsv[] = '';
            foreach ($rodape as $linha) $linhasCsv[] = $celula($linha);
        }
        $nome = 'relatorio-' . preg_replace('/[^a-z0-9-]/', '-', (string)($relatorio['id'] ?? 'relatorio'))
            . '-' . (string)($periodo['inicio'] ?? '') . '_' . (string)($periodo['fim'] ?? '') . '.csv';
        return $this->output
            ->set_header('Content-Disposition: attachment; filename="' . $nome . '"')
            ->set_content_type('text/csv; charset=utf-8')
            ->set_output("\xEF\xBB\xBF" . implode("\r\n", $linhasCsv) . "\r\n");
    }

    /**
     * Download XLS (SpreadsheetML 2003, sem biblioteca externa: abre
     * no Excel/LibreOffice). Cabeçalho/rodapé do layout, resumo uma
     * única vez, tabela(s) com células numéricas tipadas e paginação
     * de impressão (&P/&N no rodapé da página). Logo entra como URL
     * (SpreadsheetML não embute imagem de forma portável).
     */
    public function xls()
    {
        $res = $this->painel('relatorios/gerar', $this->filtros());
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error']], 200);
        }
        $dados = (array)$res['data'];
        $erroExport = $this->registrarExportacao('xls', $dados);
        if ($erroExport !== null) {
            return $this->jsonOut(['ok' => false, 'error' => $erroExport], 403);
        }
        $relatorio = (array)($dados['relatorio'] ?? []);
        $periodo = (array)($dados['periodo'] ?? []);
        $layout = (array)($dados['layout'] ?? []);
        $x = fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $alinha = ['esquerda' => 'Left', 'centro' => 'Center', 'direita' => 'Right'];
        $cabAlinha = $alinha[$layout['alinhamento_cabecalho'] ?? 'centro'] ?? 'Center';
        $rodAlinha = $alinha[$layout['alinhamento_rodape'] ?? 'centro'] ?? 'Center';
        $fonte = max(9, min(22, (int)($layout['fonte_tamanho'] ?? 13)));
        $nCols = max(1, count((array)($relatorio['colunas'] ?? [])));
        $rows = '';
        $linhaTexto = function (string $texto, string $estilo, int $merge) use ($x): string {
            $mergeAttr = $merge > 1 ? ' ss:MergeAcross="' . ($merge - 1) . '"' : '';
            return '<Row><Cell ss:StyleID="' . $estilo . '"' . $mergeAttr
                . '><Data ss:Type="String">' . $x($texto) . '</Data></Cell></Row>';
        };
        foreach ($this->layoutLinhas($dados, 'cabecalho', 'xls') as $linha) {
            $rows .= $linhaTexto($linha, 'cabecalho', $nCols);
        }
        if (!empty($layout['mostrar_logo']) && !empty($dados['empresa']['logo_url'])
                && !str_contains((string)($layout['cabecalho'] ?? ''), '{{logo}}')) {
            $rows .= $linhaTexto('Logo: ' . (string)$dados['empresa']['logo_url'], 'rodape', $nCols);
        }
        $rows .= '<Row/>';
        if (!$this->resumoNoLayout($dados)) {
            foreach ((array)($dados['resumo'] ?? []) as $item) {
                $rows .= '<Row><Cell ss:StyleID="resumoLabel"><Data ss:Type="String">'
                    . $x($item['label'] ?? '') . '</Data></Cell>'
                    . $this->xlsCelula($item['valor'] ?? null, (string)($item['tipo'] ?? 'texto'), $x)
                    . '</Row>';
            }
            if (!empty($dados['resumo'])) $rows .= '<Row/>';
        }
        $tabela = function (array $colunas, array $linhas) use (&$rows, $x) {
            $rows .= '<Row>';
            foreach ($colunas as $c) {
                $rows .= '<Cell ss:StyleID="th"><Data ss:Type="String">'
                    . $x($c['label'] ?? '') . '</Data></Cell>';
            }
            $rows .= '</Row>';
            foreach ($linhas as $linha) {
                $rows .= '<Row>';
                foreach ($colunas as $c) {
                    $rows .= $this->xlsCelula($linha[$c['key']] ?? null,
                        (string)($c['type'] ?? 'texto'), $x);
                }
                $rows .= '</Row>';
            }
        };
        $tabela((array)($relatorio['colunas'] ?? []), (array)($dados['linhas'] ?? []));
        foreach ((array)($dados['extras'] ?? []) as $extra) {
            $rows .= '<Row/>' . $linhaTexto((string)($extra['titulo'] ?? ''), 'extraTitulo', $nCols);
            $tabela((array)($extra['colunas'] ?? []), (array)($extra['linhas'] ?? []));
        }
        foreach ((array)($dados['avisos'] ?? []) as $aviso) {
            $rows .= '<Row/>' . $linhaTexto('Aviso: ' . (string)$aviso, 'rodape', $nCols);
        }
        $rodape = $this->layoutLinhas($dados, 'rodape', 'xls');
        if ($rodape) {
            $rows .= '<Row/>';
            foreach ($rodape as $linha) $rows .= $linhaTexto($linha, 'rodape', $nCols);
        }
        // Rodapé de impressão com paginação real do Excel (&P de &N).
        $rodPrint = $x(implode(' · ', $this->layoutLinhas($dados, 'rodape', 'xls-print')));
        $nome = 'relatorio-' . preg_replace('/[^a-z0-9-]/', '-', (string)($relatorio['id'] ?? 'relatorio'))
            . '-' . (string)($periodo['inicio'] ?? '') . '_' . (string)($periodo['fim'] ?? '') . '.xls';
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<?mso-application progid="Excel.Sheet"?>' . "\n"
            . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
            . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            . '<Styles>'
            . '<Style ss:ID="cabecalho"><Font ss:Bold="1" ss:Size="' . $fonte . '"/>'
            . '<Alignment ss:Horizontal="' . $cabAlinha . '" ss:WrapText="1"/></Style>'
            . '<Style ss:ID="rodape"><Font ss:Size="' . max(8, $fonte - 2) . '" ss:Color="#555555"/>'
            . '<Alignment ss:Horizontal="' . $rodAlinha . '" ss:WrapText="1"/></Style>'
            . '<Style ss:ID="resumoLabel"><Font ss:Bold="1"/></Style>'
            . '<Style ss:ID="extraTitulo"><Font ss:Bold="1" ss:Size="' . $fonte . '"/></Style>'
            . '<Style ss:ID="th"><Font ss:Bold="1"/><Interior ss:Color="#EDEDED" ss:Pattern="Solid"/></Style>'
            . '<Style ss:ID="moeda"><NumberFormat ss:Format="&quot;R$&quot; #,##0.00"/></Style>'
            . '<Style ss:ID="pct"><NumberFormat ss:Format="0.0&quot;%&quot;"/></Style>'
            . '<Style ss:ID="numero"><NumberFormat ss:Format="#,##0.##"/></Style>'
            . '</Styles>'
            . '<Worksheet ss:Name="' . $x(mb_substr((string)($relatorio['titulo'] ?? 'Relatório'), 0, 31)) . '">'
            . '<PageSetup><Layout ss:Orientation="Landscape" ss:FitToPage="1"/>'
            . '<Footer ss:Data="' . $rodPrint . '"/></PageSetup>'
            . '<Table>' . $rows . '</Table></Worksheet></Workbook>';
        return $this->output
            ->set_header('Content-Disposition: attachment; filename="' . $nome . '"')
            ->set_content_type('application/vnd.ms-excel; charset=utf-8')
            ->set_output($xml);
    }

    /** Célula XLS tipada: moeda/numero/pct viram Number de verdade. */
    private function xlsCelula($valor, string $tipo, callable $x): string
    {
        if ($valor === null || $valor === '') return '<Cell/>';
        if ($tipo === 'moeda') {
            return '<Cell ss:StyleID="moeda"><Data ss:Type="Number">'
                . number_format(((int)$valor) / 100, 2, '.', '') . '</Data></Cell>';
        }
        if ($tipo === 'pct') {
            return '<Cell ss:StyleID="pct"><Data ss:Type="Number">'
                . number_format((float)$valor, 1, '.', '') . '</Data></Cell>';
        }
        if (in_array($tipo, ['numero', 'dias'], true) && is_numeric($valor)) {
            return '<Cell ss:StyleID="numero"><Data ss:Type="Number">'
                . number_format((float)$valor, 2, '.', '') . '</Data></Cell>';
        }
        return '<Cell><Data ss:Type="String">'
            . $x($this->fmtExport($valor, $tipo)) . '</Data></Cell>';
    }
}
