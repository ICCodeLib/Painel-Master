<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Importar_exportar — Módulo Importar / Exportar v1.0.1 (MIT)
 * Menu: Extras -> Importar / Exportar (rota "importar_exportar", sem prefixo)
 *
 * SOMENTE APRESENTAÇÃO: nenhum dado é lido/gravado direto na base
 * (nunca SQL, nunca credencial da API da base no módulo). Tudo transita
 * pelo Painel Master (index.php?api=modulos&route=transferir/...) com a
 * chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_mapos-importar-exportar_painel.json; a chave
 * nunca vai ao navegador). Valores monetários sempre em CENTAVOS.
 *
 * O pacote .edg (ZIP com manifesto/checksums/dados/anexos — formato em
 * docs/FORMATO-EDG.md) é montado e validado pelo Painel; aqui ele só
 * viaja em base64 entre a tela e o Painel: exportar devolve o arquivo
 * para download, prévia/importar recebem o arquivo escolhido. A
 * prévia não grava nada; a importação só acontece após o usuário
 * confirmar o de/para item a item (incluir novo ou vincular existente).
 *
 * Telas SEPARADAS (abas distintas, sem fluxo misturado): Exportar
 * (importar_exportar/exportar — seleção múltipla de OS/vendas/pedidos,
 * lote .edg e, só depois de exportar, apagar com confirmação forte)
 * e Importar (importar_exportar/importar — prévia/de/para por objeto;
 * objeto idêntico já existente não mostra de/para e não duplica).
 *
 * Contrato do backend (Core): transferir/buscar, transferir/exportar
 * (senha/validade opcionais), transferir/previa, transferir/importar
 * (em pedaços: apenas_chaves + decisoes_por_chave),
 * transferir/excluir_apos_exportar, transferir/desfazer_importacao,
 * transferir/pacote_baixar, transferir/historico,
 * transferir/relatorios e transferir/config (permissões do usuário).
 * Permissões separadas: exportar/importar/apagar (geral = tudo).
 * (GET; ajustes vivem em Extras → Configurações do Painel, via
 * configSchema do manifesto).
 *
 * Módulo INDEPENDENTE: sem requiresModules — transfere OS/venda entre
 * instalações que tenham este módulo; quando o pacote traz
 * equipamento vinculado, o destino também precisa do módulo
 * Equipamentos ativo (o Painel recusa sem gravar nada e pede a
 * instalação pelo Painel/Extras).
 */
class Importar_exportar extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;
    private const MODULO_VERSAO = '1.0.1';

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'importar_exportar';
        $file = APPPATH . 'cache/pm_mapos-importar-exportar_painel.json';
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
            $this->usuarioAtual(), ['slug' => 'mapos-importar-exportar', 'timeout' => 120]);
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
            return $this->jsonOut(['ok' => false, 'error' => $res['error'],
                                   'code' => $res['code'] ?? '',
                                   'data' => $res['data'] ?? null], 200);
        }
        return $this->jsonOut(['ok' => true, 'data' => $res['data']]);
    }

    // ------------------------------------------------------------------
    // Telas
    // ------------------------------------------------------------------

    /** Entrada do menu Extras: abre na aba Exportar. */
    public function index()
    {
        return $this->exportar();
    }

    /** Aba EXPORTAR: buscar/selecionar objetos e gerar o .edg. */
    public function exportar()
    {
        return $this->paginaTransferencia('exportar');
    }

    /** Aba IMPORTAR: enviar .edg, prévia/de/para e importar. */
    public function importar()
    {
        return $this->paginaTransferencia('importar');
    }

    private function paginaTransferencia(string $pagina)
    {
        $cfg = $this->painel('transferir/config', 'GET');
        $hist = $this->painel('transferir/historico', 'GET', null, ['limite' => 20]);
        $this->data['pagina'] = $pagina;
        $this->data['config'] = $cfg['ok'] ? (array)($cfg['data']['config'] ?? []) : [];
        $this->data['permissoes'] = $cfg['ok']
            ? (array)($cfg['data']['permissoes'] ?? []) : [];
        $this->data['historico'] = $hist['ok'] ? ($hist['data']['pacotes'] ?? []) : [];
        $this->data['erroPainel'] = $cfg['ok'] ? null : $cfg['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('importar_exportar/importar_exportar');
    }

    /** Relatórios (período em dias). */
    public function relatorios()
    {
        // Centralizado: relatório só na tela de Relatórios.
        if ($this->relatoriosOcultosNoModulo()) redirect(site_url('relatorios_avancado'));
        $dias = max(1, min(3650, (int)($this->input->get('dias') ?: 30)));
        $r = $this->painel('transferir/relatorios', 'GET', null, ['dias' => $dias]);
        $this->data['relatorios'] = $r['ok'] ? (array)$r['data'] : [];
        $this->data['dias'] = $dias;
        $this->data['erroPainel'] = $r['ok'] ? null : $r['error'];
        $this->data['usuario'] = $this->usuarioAtual();
        return $this->renderPage('importar_exportar/importar_exportar_relatorios');
    }

    // ------------------------------------------------------------------
    // Ajax (repassam ao Painel; nunca SQL, nunca credencial da base)
    // ------------------------------------------------------------------

    public function ajax_buscar()
    {
        $tipo = trim((string)$this->input->get('tipo'));
        return $this->repassar('transferir/buscar', 'GET', null, [
            'tipo' => in_array($tipo, ['os', 'venda', 'pedido'], true) ? $tipo : 'os',
            'busca' => trim((string)$this->input->get('busca')),
            'status' => trim((string)$this->input->get('status')),
        ]);
    }

    public function ajax_exportar()
    {
        $p = $this->payload();
        $registros = [];
        if (is_array($p['registros'] ?? null)) {
            foreach ($p['registros'] as $item) {
                $item = (array)$item;
                $tipo = trim((string)($item['tipo'] ?? ''));
                $id = (int)($item['id'] ?? 0);
                if (in_array($tipo, ['os', 'venda', 'pedido'], true) && $id > 0) {
                    $registros[] = ['tipo' => $tipo, 'id' => $id];
                }
            }
        } else {
            $tipo = trim((string)($p['tipo'] ?? ''));
            $id = (int)($p['id'] ?? 0);
            if (in_array($tipo, ['os', 'venda', 'pedido'], true) && $id > 0) {
                $registros[] = ['tipo' => $tipo, 'id' => $id];
            }
        }
        if (!$registros) {
            return $this->jsonOut(['ok' => false, 'error' => 'Selecione ao menos uma OS, venda ou pedido para exportar.']);
        }
        $corpo = ['registros' => $registros];
        if ((string)($p['senha'] ?? '') !== '') $corpo['senha'] = (string)$p['senha'];
        if (isset($p['validade_dias']) && is_numeric($p['validade_dias'])) {
            $corpo['validade_dias'] = (int)$p['validade_dias'];
        }
        return $this->repassar('transferir/exportar', 'POST', $corpo);
    }

    /**
     * Apagar APÓS exportar: fluxo separado pós-exportação. O usuário
     * (admin ou não) vai sempre da sessão; o Painel recusa sem admin,
     * sem confirmação forte (EXCLUIR + ciência) ou sem exportação
     * registrada do objeto neste pacote.
     */
    public function ajax_excluir()
    {
        $p = $this->payload();
        $registros = [];
        foreach ((array)($p['registros'] ?? []) as $item) {
            $item = (array)$item;
            $tipo = trim((string)($item['tipo'] ?? ''));
            $id = (int)($item['id'] ?? 0);
            if (in_array($tipo, ['os', 'venda', 'pedido'], true) && $id > 0) {
                $registros[] = ['tipo' => $tipo, 'id' => $id];
            }
        }
        return $this->repassar('transferir/excluir_apos_exportar', 'POST', [
            'pacote_uuid' => trim((string)($p['pacote_uuid'] ?? '')),
            'registros' => $registros,
            'confirmacao' => (string)($p['confirmacao'] ?? ''),
            'ciente' => !empty($p['ciente']),
        ]);
    }

    /**
     * Arquivo .edg escolhido na tela: vem como upload (multipart) e
     * segue em base64 para o Painel validar/montar a prévia. O módulo
     * não abre o pacote: quem valida é o Painel.
     */
    private function pacoteEnviado(): ?string
    {
        $arquivo = $_FILES['pacote'] ?? null;
        if (is_array($arquivo) && (int)($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && is_uploaded_file((string)($arquivo['tmp_name'] ?? ''))) {
            $binario = file_get_contents((string)$arquivo['tmp_name']);
            return $binario === false || $binario === '' ? null : base64_encode($binario);
        }
        // Fallback: base64 no payload (testes/integrações).
        $p = $this->payload();
        $base64 = trim((string)($p['pacote_base64'] ?? ''));
        return $base64 !== '' ? $base64 : null;
    }

    public function ajax_previa()
    {
        $base64 = $this->pacoteEnviado();
        if ($base64 === null) {
            return $this->jsonOut(['ok' => false, 'error' => 'Escolha o arquivo .edg para ver a prévia.']);
        }
        $p = $this->payload();
        return $this->repassar('transferir/previa', 'POST', [
            'pacote_base64' => $base64,
            'senha' => (string)($p['senha'] ?? ''),
        ]);
    }

    public function ajax_importar()
    {
        $base64 = $this->pacoteEnviado();
        if ($base64 === null) {
            return $this->jsonOut(['ok' => false, 'error' => 'Escolha o arquivo .edg para importar.']);
        }
        $p = $this->payload();
        $decisoes = is_array($p['decisoes'] ?? null) ? $p['decisoes'] : [];
        $corpo = [
            'pacote_base64' => $base64,
            'decisoes' => $decisoes,
            'senha' => (string)($p['senha'] ?? ''),
        ];
        if (is_array($p['apenas_chaves'] ?? null)) $corpo['apenas_chaves'] = $p['apenas_chaves'];
        if (is_array($p['decisoes_por_chave'] ?? null)) {
            $corpo['decisoes_por_chave'] = $p['decisoes_por_chave'];
        }
        return $this->repassar('transferir/importar', 'POST', $corpo);
    }

    /** Desfazer importação (confirmação forte DESFAZER + ciência). */
    public function ajax_desfazer()
    {
        $p = $this->payload();
        return $this->repassar('transferir/desfazer_importacao', 'POST', [
            'pacote_uuid' => trim((string)($p['pacote_uuid'] ?? '')),
            'confirmacao' => (string)($p['confirmacao'] ?? ''),
            'ciente' => !empty($p['ciente']),
        ]);
    }

    /** Rebaixar a cópia do pacote guardada no Painel. */
    public function ajax_pacote_baixar()
    {
        $p = $this->payload();
        return $this->repassar('transferir/pacote_baixar', 'POST', [
            'pacote_uuid' => trim((string)($p['pacote_uuid'] ?? '')),
        ]);
    }

    public function ajax_historico()
    {
        $limite = max(1, min(200, (int)($this->input->get('limite') ?: 50)));
        return $this->repassar('transferir/historico', 'GET', null, ['limite' => $limite]);
    }

    public function ajax_relatorios()
    {
        $dias = max(1, min(3650, (int)($this->input->get('dias') ?: 30)));
        $ini = strtotime((string)$this->input->get('inicio'));
        $fim = strtotime((string)$this->input->get('fim'));
        if ($ini && $fim && $fim >= $ini) $dias = (int)(($fim - $ini) / 86400) + 1;
        return $this->repassar('transferir/relatorios', 'GET', null, ['dias' => $dias]);
    }

    /** JS da tela pela rota do controller (hospedagem pode nao servir assets/). */
    public function asset_js()
    {
        $file = APPPATH . '../assets/js/pm_importar_exportar.js';
        if (!is_file($file)) {
            return $this->output->set_status_header(404)
                ->set_content_type('application/javascript')
                ->set_output('/* Importar_exportar: JS nao implantado nesta base. Reimplante pelo Painel Master. */');
        }
        return $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: private, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output((string)file_get_contents($file));
    }
}
