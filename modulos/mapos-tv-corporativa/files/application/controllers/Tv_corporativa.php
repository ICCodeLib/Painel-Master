<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Tv_corporativa — Módulo TV Corporativa v1.6.1 (MIT)
 * Menu: Extras -> TV Corporativa (rota "tv_corporativa", sem prefixo;
 * nome próprio, sem colidir com controller nativo da base)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo
 * transita pelo Painel Master (index.php?api=modulos&route=tv/...)
 * com a chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-tv-corporativa_painel.json; a chave
 * nunca vai ao navegador).
 *
 * Playlists (imagem/vídeo/texto/relógio/promoção) por destino
 * (todos|caixa|terminal) com agenda e fundo, campanhas com vigência/
 * prioridade vinculadas a dispositivos/grupos (vencem a playlist),
 * dispositivos de exibição com acesso só-TV por PIN ou QR/código
 * (controller público Tv_exibir, exceção declarada — sem sessão da
 * base e sem chave de módulo no navegador), tela de exibição
 * fullscreen sem menus para a TV da loja (tela), relatórios de
 * exibição e upload de mídia pelo Painel (uploads/pm-tv da base).
 * Módulo próprio reutilizável: a mesma playlist alimenta o protetor
 * de tela do PDV (tv/terminal + tv/exibicao) e futuros terminais.
 *
 * v1.5.0: aba Mensagens e Chamadas (mensagem do administrador para
 * todos/grupos de TV ou de PDV/grupo/dispositivo/caixa/terminal,
 * histórico com entregas e confirmações — comunicacao/* no Painel,
 * permissão pmTvMensagens), grupos/dispositivos com tipo tv|pdv e
 * chamada do caixa/mensagem em tela cheia com som na exibição
 * (pública e logada; ação confirmada/recusada/fechada volta pelo
 * Painel). Destino/som das chamadas do caixa ficam em Extras →
 * Configurações do Painel → TV Corporativa → Chamadas do caixa.
 * Configurações em Extras → Configurações do Painel.
 * Módulo INDEPENDENTE: sem requiresModules.
 */
class Tv_corporativa extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'tv_corporativa';
        $file = APPPATH . 'cache/pm_mapos-tv-corporativa_painel.json';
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
     * do navegador NÃO pode forjar usuario_id/usuario_admin. Erro de
     * comunicação mostra a URL chamada (sem a chave).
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
            $this->usuarioAtual(), ['slug' => 'mapos-tv-corporativa', 'timeout' => 60]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    private function jsonOut(array $payload, int $status = 200)
    {
        $payload['csrf_hash'] = $this->security->get_csrf_hash();
        if ($this->painelVersao !== null) $payload['painel_versao'] = $this->painelVersao;
        return $this->output->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    private function repassar(string $route, string $method = 'GET', ?array $body = null, array $query = [])
    {
        $res = $this->painel($route, $method, $body, $query);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                                   'code' => $res['code'] ?? ''], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    /** Corpo JSON do POST (JS manda FormData: CSRF + campo payload). */
    private function payload(): array
    {
        $raw = (string)$this->input->post('payload');
        $json = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($json) ? $json : [];
    }

    /**
     * A CSP da base não declara media-src (cai em default-src 'self'),
     * o que bloqueia vídeo externo na tela da TV. Nas telas deste
     * módulo acrescentamos media-src 'self' https: blob: à CSP
     * existente, preservando o restante (padrão Bancada/câmera).
     * Imagem externa já é liberada pelo img-src da base.
     */
    private function liberarMidia(): void
    {
        if (headers_sent()) return;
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


    private $relatoriosOcultosCache = null;
    private $ajudaCache = null; // ajuda embutida (botão "?") da administração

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
        $this->liberarMidia();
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

    // ------------------------------------------------------------------
    // Telas
    // ------------------------------------------------------------------


    /**
     * JS do modulo servido pela rota do controller (v2.1.5): mesma
     * origem (CSP script-src 'self'), sem depender de a hospedagem
     * servir a pasta assets/ da base — onde assets/ falha, os botoes
     * morriam em silencio. Le o arquivo implantado em
     * assets/js/pm_tv_corporativa.js (fonte unica; a view tambem
     * carrega o arquivo direto como reserva, com guarda anti-dupla
     * execucao no JS). Cache curto + ?v=filemtime na view.
     */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_tv_corporativa.js';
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

    /** Admin: playlists e itens (CRUD via ajax ao Painel). */
    public function index()
    {
        $estado = $this->painel('tv/estado', 'GET', null, $this->usuarioAtual());
        $this->data['estado'] = $estado['ok'] ? (array)$estado['data'] : [];
        // Destino/som atuais das chamadas do caixa (aba Mensagens e
        // Chamadas mostra; a edição é na central de configurações).
        $cfg = $this->painel('tv/config', 'GET', null, $this->usuarioAtual());
        if ($cfg['ok']) {
            $valores = (array)($cfg['data']['config'] ?? $cfg['data']);
            $atual = (array)($this->data['estado']['config'] ?? []);
            $this->data['estado']['config'] = array_merge($valores, $atual);
        }
        $this->data['erroPainel'] = $estado['ok'] ? null : $estado['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('tv_corporativa/tv_corporativa');
    }

    /**
     * Tela de exibição da TV: fullscreen standalone, sem menus da
     * base (documento próprio), playlist rotacionando + relógio,
     * polling de 60s e registro de exibição. Aceita
     * ?caixa_id=&terminal_id= para mirar um destino específico.
     * Login da base continua exigido (permissão pmTvExibir).
     */
    public function tela()
    {
        $this->liberarMidia();
        // Ping leve só para o rodapé saber a versão do Painel/conexão.
        $this->painel('tv/config', 'GET', null, $this->usuarioAtual());
        $this->data['caixaId'] = max(0, (int)$this->input->get('caixa_id'));
        $this->data['terminalId'] = max(0, (int)$this->input->get('terminal_id'));
        // Tela identificada: ?dispositivo_id=N recebe a comunicação
        // daquele dispositivo (chamada de cliente/supervisor/mensagem).
        // Sem ele, a tela só recebe o que é para todas as TVs.
        $this->data['dispositivoId'] = max(0, (int)$this->input->get('dispositivo_id'));
        $this->data['pmInfo'] = [
            'painel_versao' => $this->painelVersao,
            'modulo_versao' => self::MODULO_VERSAO,
            'conectado' => $this->painelVersao !== null,
        ];
        $this->load->view('tv_corporativa/tv_corporativa_tela', $this->data);
    }

    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        $inicio = trim((string)$this->input->get('inicio')) ?: date('Y-m-d', strtotime('-29 days'));
        $fim = trim((string)$this->input->get('fim')) ?: date('Y-m-d');
        $r = $this->painel('tv/relatorios', 'GET', null,
            array_merge($this->usuarioAtual(), ['inicio' => $inicio, 'fim' => $fim]));
        $this->data['relatorio'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        // Relatório Mensagens e Chamadas (área central): histórico com
        // entregas/confirmações. Sem o backend, vira aviso na seção.
        $hist = $this->painel('comunicacao/historico', 'GET', null,
            array_merge($this->usuarioAtual(), ['limite' => 200]));
        $this->data['mensagens'] = $hist['ok']
            ? (array)($hist['data']['mensagens'] ?? []) : [];
        $this->data['erroMensagens'] = $hist['ok'] ? null : $hist['error'];
        $this->data['inicio'] = $inicio;
        $this->data['fim'] = $fim;
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('tv_corporativa/tv_corporativa_relatorios');
    }

    // ------------------------------------------------------------------
    // Ajax (repassam ao Painel; nunca SQL, nunca credencial)
    // ------------------------------------------------------------------

    public function ajax_estado()
    {
        return $this->repassar('tv/estado', 'GET', null, $this->usuarioAtual());
    }

    public function ajax_playlist_salvar()
    {
        $p = $this->payload();
        $fundo = is_array($p['fundo'] ?? null) ? $p['fundo'] : [];
        return $this->repassar('tv/playlist/salvar', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'nome' => trim((string)($p['nome'] ?? '')),
            'ativa' => !empty($p['ativa']),
            'destino' => in_array(($p['destino'] ?? ''), ['todos', 'caixa', 'terminal'], true)
                ? $p['destino'] : 'todos',
            'caixa_id' => isset($p['caixa_id']) && (int)$p['caixa_id'] > 0 ? (int)$p['caixa_id'] : null,
            'terminal_id' => isset($p['terminal_id']) && (int)$p['terminal_id'] > 0 ? (int)$p['terminal_id'] : null,
            'fundo' => [
                'tipo' => in_array(($fundo['tipo'] ?? ''), ['padrao', 'cor', 'gradiente', 'imagem'], true)
                    ? $fundo['tipo'] : 'gradiente',
                'cor' => trim((string)($fundo['cor'] ?? '')),
                'cor2' => trim((string)($fundo['cor2'] ?? '')),
                'imagem_url' => trim((string)($fundo['imagem_url'] ?? '')),
            ],
            'dias' => is_array($p['dias'] ?? null)
                ? array_values(array_map('intval', $p['dias'])) : null,
            'hora_inicio' => trim((string)($p['hora_inicio'] ?? '')) ?: null,
            'hora_fim' => trim((string)($p['hora_fim'] ?? '')) ?: null,
        ]);
    }

    public function ajax_playlist_excluir()
    {
        $p = $this->payload();
        return $this->repassar('tv/playlist/excluir', 'POST', ['id' => (int)($p['id'] ?? 0)]);
    }

    public function ajax_item_salvar()
    {
        $p = $this->payload();
        return $this->repassar('tv/item/salvar', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'playlist_id' => (int)($p['playlist_id'] ?? 0),
            'tipo' => in_array(($p['tipo'] ?? ''), ['imagem', 'video', 'texto', 'relogio', 'promocao'], true)
                ? $p['tipo'] : 'texto',
            'titulo' => trim((string)($p['titulo'] ?? '')),
            'texto' => trim((string)($p['texto'] ?? '')),
            'midia_url' => trim((string)($p['midia_url'] ?? '')),
            'duracao_segundos' => (int)($p['duracao_segundos'] ?? 0),
            'ordem' => (int)($p['ordem'] ?? 0),
            'ativo' => !empty($p['ativo']),
        ]);
    }

    public function ajax_item_excluir()
    {
        $p = $this->payload();
        return $this->repassar('tv/item/excluir', 'POST', ['id' => (int)($p['id'] ?? 0)]);
    }

    /** Upload de mídia: arquivo em base64 -> Painel grava na base. */
    public function ajax_upload()
    {
        $p = $this->payload();
        return $this->repassar('tv/midia/upload', 'POST', [
            'nome' => trim((string)($p['nome'] ?? '')),
            'conteudo_base64' => (string)($p['conteudo_base64'] ?? ''),
            'origem' => in_array(($p['origem'] ?? ''), ['upload', 'editor'], true)
                ? $p['origem'] : 'upload',
            'titulo' => trim((string)($p['titulo'] ?? '')),
        ]);
    }

    // ------------------------------------------------------------------
    // Ajax v1.1.0: campanhas, grupos e dispositivos (admin, pmTvAdmin)
    // ------------------------------------------------------------------

    private function diasPayload(array $p)
    {
        return is_array($p['dias'] ?? null)
            ? array_values(array_map('intval', $p['dias'])) : null;
    }

    private function fundoPayload(array $p): array
    {
        $fundo = is_array($p['fundo'] ?? null) ? $p['fundo'] : [];
        return [
            'tipo' => in_array(($fundo['tipo'] ?? ''), ['padrao', 'cor', 'gradiente', 'imagem'], true)
                ? $fundo['tipo'] : 'gradiente',
            'cor' => trim((string)($fundo['cor'] ?? '')),
            'cor2' => trim((string)($fundo['cor2'] ?? '')),
            'imagem_url' => trim((string)($fundo['imagem_url'] ?? '')),
        ];
    }

    private function idsPayload(array $p, string $chave): array
    {
        return is_array($p[$chave] ?? null)
            ? array_values(array_filter(array_map('intval', $p[$chave]))) : [];
    }

    public function ajax_campanha_salvar()
    {
        $p = $this->payload();
        return $this->repassar('tv/campanha/salvar', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'nome' => trim((string)($p['nome'] ?? '')),
            'descricao' => trim((string)($p['descricao'] ?? '')),
            'ativa' => !empty($p['ativa']),
            'prioridade' => (int)($p['prioridade'] ?? 0),
            'inicio' => trim((string)($p['inicio'] ?? '')) ?: null,
            'fim' => trim((string)($p['fim'] ?? '')) ?: null,
            'dias' => $this->diasPayload($p),
            'hora_inicio' => trim((string)($p['hora_inicio'] ?? '')) ?: null,
            'hora_fim' => trim((string)($p['hora_fim'] ?? '')) ?: null,
            'fundo' => $this->fundoPayload($p),
            'destino_tipo' => in_array(($p['destino_tipo'] ?? ''), ['todos', 'grupo', 'dispositivo'], true)
                ? $p['destino_tipo'] : 'todos',
            'destino_id' => isset($p['destino_id']) && (int)$p['destino_id'] > 0
                ? (int)$p['destino_id'] : null,
            'dispositivo_ids' => $this->idsPayload($p, 'dispositivo_ids'),
            'grupo_ids' => $this->idsPayload($p, 'grupo_ids'),
            // Layout: caminho único = aba Layout (editor) + escolha
            // aqui. destino_site expõe a campanha também no site.
            'layout_id' => isset($p['layout_id']) && (int)$p['layout_id'] > 0
                ? (int)$p['layout_id'] : null,
            'destino_site' => !empty($p['destino_site']),
        ]);
    }

    public function ajax_campanha_excluir()
    {
        $p = $this->payload();
        return $this->repassar('tv/campanha/excluir', 'POST', ['id' => (int)($p['id'] ?? 0)]);
    }

    public function ajax_campanha_item_salvar()
    {
        $p = $this->payload();
        return $this->repassar('tv/campanha/item/salvar', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'campanha_id' => (int)($p['campanha_id'] ?? 0),
            'tipo' => in_array(($p['tipo'] ?? ''), ['imagem', 'video', 'texto', 'relogio', 'promocao'], true)
                ? $p['tipo'] : 'texto',
            'titulo' => trim((string)($p['titulo'] ?? '')),
            'texto' => trim((string)($p['texto'] ?? '')),
            'midia_url' => trim((string)($p['midia_url'] ?? '')),
            'duracao_segundos' => (int)($p['duracao_segundos'] ?? 0),
            'ordem' => (int)($p['ordem'] ?? 0),
            'ativo' => !empty($p['ativo']),
        ]);
    }

    public function ajax_campanha_item_excluir()
    {
        $p = $this->payload();
        return $this->repassar('tv/campanha/item/excluir', 'POST', ['id' => (int)($p['id'] ?? 0)]);
    }

    public function ajax_grupo_salvar()
    {
        $p = $this->payload();
        return $this->repassar('tv/grupo/salvar', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'nome' => trim((string)($p['nome'] ?? '')),
            'descricao' => trim((string)($p['descricao'] ?? '')),
            'tipo' => in_array(($p['tipo'] ?? ''), ['tv', 'pdv'], true) ? $p['tipo'] : 'tv',
            'ativo' => !empty($p['ativo']),
            'layout_id' => isset($p['layout_id']) && (int)$p['layout_id'] > 0
                ? (int)$p['layout_id'] : null,
        ]);
    }

    public function ajax_grupo_excluir()
    {
        $p = $this->payload();
        return $this->repassar('tv/grupo/excluir', 'POST', ['id' => (int)($p['id'] ?? 0)]);
    }

    public function ajax_dispositivo_salvar()
    {
        $p = $this->payload();
        $idOuNull = fn($v) => isset($v) && (int)$v > 0 ? (int)$v : null;
        return $this->repassar('tv/dispositivo/salvar', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'nome' => trim((string)($p['nome'] ?? '')),
            'local' => trim((string)($p['local'] ?? '')),
            'tipo' => in_array(($p['tipo'] ?? ''), ['tv', 'pdv'], true) ? $p['tipo'] : 'tv',
            'grupo_id' => $idOuNull($p['grupo_id'] ?? null),
            'playlist_id' => $idOuNull($p['playlist_id'] ?? null),
            'campanha_id' => $idOuNull($p['campanha_id'] ?? null),
            'layout_id' => $idOuNull($p['layout_id'] ?? null),
            'ativo' => !empty($p['ativo']),
        ]);
    }

    /**
     * Fluxo simples (Parte B): admin clica Inserir, preenche nome,
     * grupo, tipo e o codigo de 6 digitos mostrado na TV.
     * Contrato Painel: POST tv/dispositivo/associar_codigo
     * {codigo, nome, grupo_id, tipo} -> {dispositivo...} (Parte A).
     */
    public function ajax_dispositivo_associar_codigo()
    {
        $p = $this->payload();
        $codigo = preg_replace('/\D/', '', (string)($p['codigo'] ?? ''));
        if (!preg_match('/^\d{6}$/', $codigo)) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Digite o código de 6 dígitos mostrado na TV.'], 200);
        }
        $nome = trim((string)($p['nome'] ?? ''));
        if ($nome === '') {
            return $this->jsonOut(['ok' => false,
                'error' => 'Informe o nome do dispositivo.'], 200);
        }
        return $this->repassar('tv/dispositivo/associar_codigo', 'POST', [
            'codigo' => $codigo,
            'nome' => $nome,
            'grupo_id' => isset($p['grupo_id']) && (int)$p['grupo_id'] > 0 ? (int)$p['grupo_id'] : null,
            'tipo' => in_array(($p['tipo'] ?? ''), ['tv', 'pdv'], true) ? $p['tipo'] : 'tv',
        ]);
    }

    /**
     * Inserir (associação manual, alias de ajax_dispositivo_
     * associar_codigo): nome + grupo (vazio = padrão) + tipo +
     * chave de 6 dígitos da TV -> tv/dispositivo/associar.
     */
    public function ajax_associacao_inserir()
    {
        $p = $this->payload();
        return $this->repassar('tv/dispositivo/associar', 'POST', [
            'codigo' => preg_replace('/\D/', '',
                (string)($p['codigo'] ?? $p['chave'] ?? $p['codigo_associacao'] ?? '')),
            'nome' => trim((string)($p['nome'] ?? '')),
            'grupo_id' => isset($p['grupo_id']) && (int)$p['grupo_id'] > 0 ? (int)$p['grupo_id'] : null,
            'tipo' => strtolower(trim((string)($p['tipo'] ?? 'tv'))),
            'local' => trim((string)($p['local'] ?? '')),
        ]);
    }

    /**
     * Auto-associação pelo QR da TV (?associar=TOKEN no admin):
     * nome/grupo/tipo opcionais (padrões do Painel) ->
     * tv/dispositivo/associar_qr.
     */
    public function ajax_associacao_qr()
    {
        $p = $this->payload();
        return $this->repassar('tv/dispositivo/associar_qr', 'POST', [
            'qr_token' => trim((string)($p['qr_token'] ?? $p['associar'] ?? '')),
            'nome' => trim((string)($p['nome'] ?? '')),
            'grupo_id' => isset($p['grupo_id']) && (int)$p['grupo_id'] > 0 ? (int)$p['grupo_id'] : null,
            'tipo' => strtolower(trim((string)($p['tipo'] ?? 'tv'))),
            'local' => trim((string)($p['local'] ?? '')),
        ]);
    }

    public function ajax_dispositivo_excluir()
    {
        $p = $this->payload();
        return $this->repassar('tv/dispositivo/excluir', 'POST', ['id' => (int)($p['id'] ?? 0)]);
    }

    /** Gera/define/remove o PIN do dispositivo (PIN volta uma única vez). */
    public function ajax_dispositivo_pin()
    {
        $p = $this->payload();
        return $this->repassar('tv/dispositivo/pin', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'pin' => trim((string)($p['pin'] ?? '')),
            'remover' => !empty($p['remover']),
        ]);
    }

    /**
     * Gera código/QR de vínculo (uso único, 30 min) e já monta a URL
     * pública da TV nesta base para o QR/copiar.
     */
    public function ajax_dispositivo_vinculo()
    {
        $p = $this->payload();
        $res = $this->painel('tv/dispositivo/vinculo', 'POST', ['id' => (int)($p['id'] ?? 0)]);
        if (!$res['ok']) {
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                                   'code' => $res['code'] ?? ''], 200);
        }
        $dados = (array)$res['data'];
        $dados['url_vinculo'] = site_url('tv_exibir') . '?vinculo='
            . urlencode((string)($dados['token_vinculo'] ?? ''));
        $dados['url_tv'] = base_url('tv');
        $dados['url_tv_amigavel'] = base_url('tv');
        return $this->jsonOut(['ok' => true, 'data' => $dados]);
    }

    /** Revoga a sessão do dispositivo (desvincular invalida o token). */
    public function ajax_dispositivo_revogar()
    {
        $p = $this->payload();
        return $this->repassar('tv/dispositivo/revogar', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'remover_pin' => !empty($p['remover_pin']),
        ]);
    }

    /**
     * QR Code PNG da URL de vínculo, gerado na própria base com o
     * mpdf/qrcode que o MapOS já traz (sem serviço externo, sem violar
     * CSP: imagem same-origin via blob no JS). Só aceita URL da
     * própria página pública da TV — não é um gerador genérico de QR.
     */
    public function ajax_qr()
    {
        $p = $this->payload();
        $texto = trim((string)($p['texto'] ?? ''));
        $prefixos = [site_url('tv_exibir'), base_url('tv'), site_url('tv')];
        $okPrefixo = false;
        foreach ($prefixos as $prefixo) {
            if (strpos($texto, $prefixo) === 0) { $okPrefixo = true; break; }
        }
        if ($texto === '' || mb_strlen($texto) > 500 || !$okPrefixo) {
            return $this->jsonOut(['ok' => false,
                'error' => 'QR só é gerado para a URL pública da TV desta base.'], 200);
        }
        if (!class_exists('Mpdf\\QrCode\\QrCode') || !class_exists('Mpdf\\QrCode\\Output\\Png')) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Biblioteca de QR (mpdf/qrcode) não encontrada nesta base; use o código de vínculo ou copie a URL.'], 200);
        }
        try {
            $png = (new Mpdf\QrCode\Output\Png())->output(
                new Mpdf\QrCode\QrCode($texto, 'M'), 320, [255, 255, 255], [0, 0, 0], 9);
        } catch (Throwable $e) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Falha ao gerar o QR: ' . $e->getMessage()
                    . ' Use o código de vínculo ou copie a URL.'], 200);
        }
        return $this->output->set_status_header(200)
            ->set_content_type('image/png')
            ->set_header('X-CSRF-Hash: ' . $this->security->get_csrf_hash())
            ->set_output($png);
    }

    /** Prévia ao vivo (campanha/dispositivo/grupo) via Painel: tv/previa. */
    public function ajax_previa()
    {
        return $this->repassar('tv/previa', 'GET', null, array_merge($this->usuarioAtual(), [
            'tipo' => in_array($this->input->get('tipo'), ['campanha', 'dispositivo', 'grupo', 'layout'], true)
                ? $this->input->get('tipo') : '',
            'id' => max(0, (int)$this->input->get('id')),
        ]));
    }

    /** Biblioteca de mídia reutilizável (uploads, editor e URLs). */
    public function ajax_biblioteca()
    {
        return $this->repassar('tv/midia/biblioteca', 'GET', null, array_merge(
            $this->usuarioAtual(),
            ['busca' => mb_substr(trim((string)$this->input->get('busca')), 0, 120)]));
    }

    /** Adiciona URL externa à biblioteca (reaproveitável depois). */
    public function ajax_midia_url()
    {
        $p = $this->payload();
        return $this->repassar('tv/midia/url', 'POST', [
            'url' => trim((string)($p['url'] ?? '')),
            'titulo' => trim((string)($p['titulo'] ?? '')),
        ]);
    }

    /** Define/limpa a imagem padrão (sem mídia, a TV mostra ela). */
    public function ajax_midia_padrao()
    {
        $p = $this->payload();
        return $this->repassar('tv/midia/padrao', 'POST', [
            'url' => trim((string)($p['url'] ?? '')),
        ]);
    }

    /** Layout de exibição (blocos arrastáveis) via Painel: tv/layout/salvar. */
    public function ajax_layout_salvar()
    {
        $p = $this->payload();
        return $this->repassar('tv/layout/salvar', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'nome' => trim((string)($p['nome'] ?? '')),
            'descricao' => trim((string)($p['descricao'] ?? '')),
            'ativo' => !empty($p['ativo']),
            'padrao' => !empty($p['padrao']),
            'blocos' => is_array($p['blocos'] ?? null) ? $p['blocos'] : [],
        ]);
    }

    public function ajax_layout_excluir()
    {
        $p = $this->payload();
        return $this->repassar('tv/layout/excluir', 'POST', ['id' => (int)($p['id'] ?? 0)]);
    }

    /** Aplica/remove layout em campanha/grupo/dispositivo (tv/layout/aplicar). */
    public function ajax_layout_aplicar()
    {
        $p = $this->payload();
        return $this->repassar('tv/layout/aplicar', 'POST', [
            'alvo_tipo' => in_array(($p['alvo_tipo'] ?? ''), ['campanha', 'grupo', 'dispositivo'], true)
                ? $p['alvo_tipo'] : '',
            'alvo_id' => (int)($p['alvo_id'] ?? 0),
            'layout_id' => isset($p['layout_id']) && (int)$p['layout_id'] > 0
                ? (int)$p['layout_id'] : null,
        ]);
    }

    /** Clima via servidor do Painel (editor/prévia): tv/clima. */
    public function ajax_clima()
    {
        return $this->repassar('tv/clima', 'GET', null, $this->usuarioAtual());
    }

    // ------------------------------------------------------------------
    // Ajax v1.5.0: mensagens do administrador e chamadas do caixa
    // (comunicacao/* no Painel; permissão pmTvMensagens no mapa)
    // ------------------------------------------------------------------

    /**
     * Enviar mensagem exige pmTvMensagens (ou cSistema no mapa);
     * admin da base nunca fica trancado fora. Bases antigas sem
     * hasAnyPermission() caem só no permissions_map.
     */
    private function exigirMensagens(): bool
    {
        $u = $this->usuarioAtual();
        if (!empty($u['usuario_admin'])) return true;
        if (method_exists($this, 'hasAnyPermission')) {
            return $this->hasAnyPermission(['pmTvMensagens', 'cSistema']);
        }
        return true;
    }

    /** Destinos da mensagem: grupos/dispositivos/caixas/terminais. */
    public function ajax_destinos()
    {
        if (!$this->exigirMensagens()) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Sem permissão para mensagens (pmTvMensagens).'], 200);
        }
        return $this->repassar('comunicacao/destinos', 'GET', null, $this->usuarioAtual());
    }

    /** Mensagem do administrador (Painel exige usuario_admin). */
    public function ajax_mensagem_enviar()
    {
        if (!$this->exigirMensagens()) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Sem permissão para enviar mensagens (pmTvMensagens).'], 200);
        }
        $p = $this->payload();
        $texto = trim((string)($p['texto'] ?? ''));
        if ($texto === '') {
            return $this->jsonOut(['ok' => false,
                'error' => 'Escreva o texto da mensagem antes de enviar.'], 200);
        }
        $destinoTipo = in_array(($p['destino_tipo'] ?? ''),
            ['todos', 'grupo_tv', 'grupo_pdv', 'grupo', 'dispositivo', 'caixa', 'terminal'], true)
            ? $p['destino_tipo'] : 'todos';
        $segundos = fn($v, $max) => isset($v) && (int)$v > 0
            ? min($max, (int)$v) : null;
        return $this->repassar('comunicacao/mensagem', 'POST', [
            'texto' => mb_substr($texto, 0, 1000),
            'titulo' => mb_substr(trim((string)($p['titulo'] ?? '')), 0, 180) ?: null,
            'destino_tipo' => $destinoTipo,
            'destino_id' => in_array($destinoTipo, ['grupo', 'dispositivo', 'caixa', 'terminal'], true)
                && isset($p['destino_id']) && (int)$p['destino_id'] > 0
                ? (int)$p['destino_id'] : null,
            'duracao_segundos' => $segundos($p['duracao_segundos'] ?? null, 3600),
            'expira_segundos' => $segundos($p['expira_segundos'] ?? null, 86400),
            'som' => in_array(($p['som'] ?? ''),
                ['sino', 'campainha', 'alerta', 'suave', 'nenhum'], true) ? $p['som'] : null,
        ]);
    }

    /** Histórico consultável: destino, exibida, ação de quem/quando. */
    public function ajax_mensagens_historico()
    {
        if (!$this->exigirMensagens()) {
            return $this->jsonOut(['ok' => false,
                'error' => 'Sem permissão para o histórico de mensagens (pmTvMensagens).'], 200);
        }
        $limite = max(1, min(500, (int)$this->input->get('limite') ?: 100));
        return $this->repassar('comunicacao/historico', 'GET', null,
            array_merge($this->usuarioAtual(), ['limite' => $limite]));
    }

    /**
     * Ação na tela logada (confirmar/recusar/fechar chamada ou
     * mensagem): volta ao Painel com o usuário da sessão da base.
     */
    public function ajax_comunicacao_acao()
    {
        $p = $this->payload();
        return $this->repassar('comunicacao/acao', 'POST', [
            'mensagem_id' => (int)($p['mensagem_id'] ?? 0),
            'acao' => in_array(($p['acao'] ?? ''),
                ['confirmada', 'recusada', 'fechada', 'exibida'], true) ? $p['acao'] : 'fechada',
            'contexto' => 'tv',
            'dispositivo_id' => isset($p['dispositivo_id']) && (int)$p['dispositivo_id'] > 0
                ? (int)$p['dispositivo_id'] : null,
            'caixa_id' => isset($p['caixa_id']) && (int)$p['caixa_id'] > 0
                ? (int)$p['caixa_id'] : null,
            'terminal_id' => isset($p['terminal_id']) && (int)$p['terminal_id'] > 0
                ? (int)$p['terminal_id'] : null,
        ]);
    }

    /** Playlist do destino (tela TV; mesmo contrato do PDV). */
    public function ajax_terminal()
    {
        return $this->repassar('tv/terminal', 'GET', null, array_merge($this->usuarioAtual(), [
            'caixa_id' => max(0, (int)$this->input->get('caixa_id')),
            'terminal_id' => max(0, (int)$this->input->get('terminal_id')),
            'dispositivo_id' => max(0, (int)$this->input->get('dispositivo_id')),
            // Pede a fila de comunicação (chamada/mensagem) junto do
            // conteúdo: sem isto a tela logada nunca exibia a chamada.
            'comunicacao' => 1,
        ]));
    }

    public function ajax_exibicao()
    {
        $p = $this->payload();
        return $this->repassar('tv/exibicao', 'POST', [
            'playlist_id' => isset($p['playlist_id']) && (int)$p['playlist_id'] > 0 ? (int)$p['playlist_id'] : null,
            'item_id' => isset($p['item_id']) && (int)$p['item_id'] > 0 ? (int)$p['item_id'] : null,
            'caixa_id' => isset($p['caixa_id']) && (int)$p['caixa_id'] > 0 ? (int)$p['caixa_id'] : null,
            'terminal_id' => isset($p['terminal_id']) && (int)$p['terminal_id'] > 0 ? (int)$p['terminal_id'] : null,
            'origem' => 'tv',
        ]);
    }

    public function ajax_relatorios()
    {
        return $this->repassar('tv/relatorios', 'GET', null, array_merge($this->usuarioAtual(), [
            'inicio' => trim((string)$this->input->get('inicio')),
            'fim' => trim((string)$this->input->get('fim')),
        ]));
    }

    public function ajax_midia_excluir()
    {
        $p = $this->payload();
        return $this->repassar('tv/midia/excluir', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'url' => trim((string)($p['url'] ?? '')),
            'confirmar' => !empty($p['confirmar']),
        ]);
    }

    public function ajax_midia_renomear()
    {
        $p = $this->payload();
        return $this->repassar('tv/midia/renomear', 'POST', [
            'id' => (int)($p['id'] ?? 0),
            'nome' => trim((string)($p['nome'] ?? '')),
        ]);
    }

    public function ajax_midia_conferir()
    {
        $p = $this->payload();
        return $this->repassar('tv/midia/conferir', 'POST', [
            'url' => trim((string)($p['url'] ?? '')),
        ]);
    }

    public function ajax_midia_limpar_orfas()
    {
        return $this->repassar('tv/midia/limpar_orfas', 'POST', []);
    }

    public function ajax_relatorios_exportar()
    {
        $formato = strtolower(trim((string)$this->input->get('formato'))) === 'xls' ? 'xls' : 'csv';
        $r = $this->painel->request('tv/relatorios', 'GET', null,
            array_merge($this->usuarioAtual(), ['formato' => $formato,
                'inicio' => trim((string)$this->input->get('inicio')),
                'fim' => trim((string)$this->input->get('fim'))]));
        $arq = $r['data']['arquivo'] ?? null;
        if (empty($r['ok']) || !$arq || empty($arq['conteudo_base64'])) {
            return $this->jsonErro($r, 'Não foi possível exportar os relatórios da TV.');
        }
        $this->output->set_content_type($arq['mime'] ?? 'text/csv')
            ->set_header('Content-Disposition: attachment; filename="'
                . ($arq['nome'] ?? ('tv-relatorios.' . $formato)) . '"')
            ->set_output(base64_decode((string)$arq['conteudo_base64']));
    }
}
