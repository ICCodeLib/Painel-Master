<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller público: Pdv_caixa — entrada direta do caixa (mapos-pdv, MIT)
 * Autor: Edgar Meireles.
 *
 * URL própria do PDV LOCAL (instalador/caixa direto, opcional
 * ?terminal=TOKEN). O PDV SEMPRE autentica o usuário ao abrir
 * (v1.6.8, regra do Edgar), mesmo já logado na base: abrir nunca
 * entra direto. Após autenticar: com turno aberto do operador,
 * entra direto no caixa; sem turno, confirma o destino —
 * PDV local: abrir o PDV (turno/caixa) ou somente acessar as
 * configurações (Retaguarda, conforme permissão); executado no
 * navegador (origem=navegador, vindo do menu): só questiona se
 * quer ABRIR O CAIXA, sem oferecer configurações nessa pergunta.
 * Destinos fixos e internos (sem open-redirect). O token só
 * identifica o terminal/caixa; não é senha. Sem logoff da base:
 * a sessão do operador é preservada (autenticar o mesmo usuário
 * não derruba nada; outro operador assume a sessão do caixa).
 * Com 2FA, a autenticação fica pendente e é concluída ao voltar
 * já logado, sem pedir a senha de novo.
 *
 * Login por ID/crachá (v1.2.0): a tela aceita e-mail OU ID numérico
 * do usuário (leitor de código de barras lê o crachá e preenche o
 * ID; Enter avança p/ a senha). Com ID, o POST vai a pdv_caixa/entrar:
 * o e-mail é resolvido pelo Painel (pdv/usuario_email, chave do
 * módulo, server-side — e-mail nunca vai ao navegador, sem enumeração
 * ID->e-mail) e o login é repassado à base com os cookies/CSRF do
 * próprio navegador, devolvendo Set-Cookie e o JSON da base. Senha
 * nunca é guardada nem registrada. Limite de tentativas é PRÓPRIO
 * do PDV, no Painel (v1.6.38: 10 falhas/operador e 100/IP em 15 min,
 * pausa curta com teto de 5 min) — NÃO usa o Limite_login nativo
 * da base, cujo escopo 'usuario' é o mesmo do login do sistema:
 * falha no caixa bloqueava o sistema (e o teste) por até 1h.
 */
class Pdv_caixa extends CI_Controller
{
    private const VERSAO = '1.0.1';
    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
    }

    /**
     * Comunicação caixa -> Painel (v1.6.29, robusta + diagnóstico).
     * Causas reais de "login indisponível" sem a senha estar errada:
     * URL gravada com /index.php no fim (virava /index.php/index.php),
     * redirecionamento http->https/www não seguido pelo cURL (301 sem
     * JSON), chave revogada (401 UNAUTHORIZED), módulo desconectado
     * (403), URL sem o caminho do Painel (404), WAF da hospedagem
     * bloqueando o User-Agent padrão do cURL e aviso PHP antes do
     * JSON quebrando o decode. Aqui: URL normalizada, redirect
     * seguido SÓ no mesmo host (outro host não recebe chave nem
     * senha), User-Agent próprio, JSON tolerante a prefixo e uma
     * nova tentativa em falha de conexão/DNS. Nunca expõe a chave.
     */
    private function painelCfgLer(): array
    {
        $cfgFile = APPPATH . 'cache/pm_mapos-pdv_painel.json';
        if (!is_file($cfgFile)) return [null, 'arquivo pm_mapos-pdv_painel.json ausente na base'];
        $cfg = json_decode((string)file_get_contents($cfgFile), true);
        if (!is_array($cfg)) return [null, 'arquivo pm_mapos-pdv_painel.json ilegível (JSON inválido)'];
        if (empty($cfg['painel_url'])) return [null, 'URL do Painel vazia na configuração do módulo'];
        if (empty($cfg['module_key'])) return [null, 'chave do módulo vazia na configuração do módulo'];
        return [$cfg, ''];
    }

    /** Ponte caixa->Painel: helper único do Core (HMAC + recuperação). */
    private function pmHelper(): bool
    {
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) return false;
        require_once $helper;
        return true;
    }

    private function painelChamar(array $cfg, string $route, string $method = 'GET', ?array $body = null, int $timeout = 15): array
    {
        if (!$this->pmHelper()) {
            return ['http' => 0, 'json' => [], 'url' => '', 'curl_errno' => 0,
                'curl_erro' => 'helper do Painel não implantado nesta base',
                'redirecionamentos' => 0, 'content_type' => '', 'json_valido' => false,
                'location_host' => '', 'transporte' => 'json', 'url_base' => ''];
        }
        $query = [];
        if (str_contains($route, '&')) {
            [$route, $qs] = explode('&', $route, 2);
            parse_str($qs, $query);
        }
        return pm_painel_chamar_com_recuperacao($cfg, $route, $method, $body, $query,
            $timeout, [
                'slug' => 'mapos-pdv', 'recuperacao' => true,
                'retry_conexao' => true, 'seguir_redirect_mesmo_host' => true,
                'user_agent' => 'PainelMaster-PDV/' . self::VERSAO,
            ]);
    }

    private function painelCausaProvavel(array $r, string $codigo): string
    {
        return $this->pmHelper() ? pm_painel_causa_provavel($r, $codigo)
            : 'helper do Painel não implantado nesta base; reimplante o PDV pelo Painel Master';
    }

    private function painelMensagemIndisponivel(array $r, string $codigo, string $prefixo = 'Não foi possível entrar agora'): string
    {
        if ($this->pmHelper()) return pm_painel_mensagem_indisponivel($r, $codigo, $prefixo);
        return $prefixo . '. Tente de novo; se repetir, avise o administrador. (SEM_HELPER)';
    }

    private function tokenTerminal(): string
    {
        $token = trim((string)$this->input->get('terminal'));
        return preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token) ? $token : '';
    }

    /** Origem da abertura: local (instalador/caixa direto) ou navegador (menu). */
    private function origem(): string
    {
        // Abertura direta (pdv_caixa, instalador) = local; só o
        // menu/navegador manda origem=navegador explicitamente.
        // Sem parâmetro NÃO herda a origem da abertura anterior.
        if ($this->input->get('origem') !== null) {
            $o = trim((string)$this->input->get('origem')) === 'navegador' ? 'navegador' : 'local';
            $this->session->set_userdata('pm_pdv_origem', $o);
            return $o;
        }
        $o = (string)($this->session->userdata('pm_pdv_origem') ?? '');
        return $o === 'navegador' ? 'navegador' : 'local';
    }

    /**
     * Caminho+query de uma URL da base, SEM esquema/host: no app
     * instalado a URL gravada no instalador pode divergir da
     * base_url atual (http x https, www x sem www); redirect ou
     * destino absoluto p/ outra origem perde os cookies de
     * sessao/CSRF da janela do app e o login "volta" sem entrar —
     * no navegador, com o endereco digitado, funcionava. Relativo
     * a origem atual funciona igual nos dois.
     */
    private function relativo(string $url): string
    {
        $caminho = (string)(parse_url($url, PHP_URL_PATH) ?: '/');
        $query = (string)(parse_url($url, PHP_URL_QUERY) ?: '');
        return $caminho . ($query !== '' ? '?' . $query : '');
    }

    private function redirecionar(string $url): void
    {
        header('Location: ' . $this->relativo($url), true, 302);
        exit;
    }

    private function destinoCaixa(string $token): string
    {
        return $this->relativo(site_url('pdv/caixa') . ($token !== '' ? '?terminal=' . urlencode($token) : ''));
    }

    /** Consulta turno aberto/permissões no Painel (fallback p/ Painel antigo). */
    private function estadoOperador(int $usuarioId, string $token): ?array
    {
        [$cfg] = $this->painelCfgLer();
        if (!$cfg) return null;
        $r = $this->painelChamar($cfg, 'pdv/estado&usuario_id=' . $usuarioId
            . ($token !== '' ? '&terminal_token=' . urlencode($token) : ''));
        return !empty($r['json']['ok']) ? (array)($r['json']['data'] ?? []) : null;
    }

    /**
     * Destino pós-autenticação: turno aberto -> caixa direto; sem
     * turno -> tela de confirmação (escolha). Grava a flag de
     * autenticação do PDV amarrada ao usuário.
     */
    private function concluirAutenticacao(int $usuarioId, bool $turnoAberto, bool $podeCaixa, bool $podeAdmin, string $token, string $metodoLogin = 'senha_base'): string
    {
        $this->session->set_userdata('pm_pdv_autenticado', [
            'usuario_id' => $usuarioId, 'em' => time(),
            'origem' => $this->origem(), 'pode_admin' => $podeAdmin,
            'escolha' => $turnoAberto ? 'caixa' : null,
            // Diagnóstico na tela de escolha (sem senha): entrou
            // pela senha da base ou pela senha de acesso do PDV.
            'metodo_login' => $metodoLogin === 'senha_pdv' ? 'senha_pdv' : 'senha_base',
        ]);
        return $turnoAberto ? $this->destinoCaixa($token)
            : $this->relativo(site_url('pdv_caixa/escolha') . ($token !== '' ? '?terminal=' . urlencode($token) : ''));
    }

    /** Abertura pelo aplicativo instalado (instalador pm_app=1). */
    private function appInstalado(): bool
    {
        if ((string)$this->input->get('pm_app') === '1') {
            $this->session->set_userdata('pm_pdv_app_instalado', 1);
            return true;
        }
        return !empty($this->session->userdata('pm_pdv_app_instalado'));
    }

    public function index()
    {
        $token = $this->tokenTerminal();
        if ($token !== '') {
            $this->session->set_userdata('pm_pdv_terminal_token', $token);
        }
        if ($this->input->get('origem') === null) $this->session->set_userdata('pm_pdv_origem', 'local');
        $this->origem();
        // Volta do 2FA: autenticação já feita, conclui sem senha nova.
        $pendente = $this->session->userdata('pm_pdv_autenticacao_pendente');
        if ($this->session->userdata('logado') && is_array($pendente)
            && (int)($pendente['usuario_id'] ?? 0) === (int)$this->session->userdata('id_admin')) {
            $this->session->unset_userdata('pm_pdv_autenticacao_pendente');
            $estado = $this->estadoOperador((int)$pendente['usuario_id'], $token);
            $turno = $estado !== null ? !empty($estado['turno_aberto']) : !empty($pendente['turno_aberto']);
            $this->redirecionar($this->concluirAutenticacao((int)$pendente['usuario_id'], $turno,
                !empty($pendente['pode_caixa']), !empty($pendente['pode_admin']), $token,
                (string)($pendente['metodo_login'] ?? 'senha_base')));
        }
        // SEMPRE autentica ao abrir (v1.6.8): mesmo logado na base,
        // a abertura do PDV pede ID/leitor + senha. A flag anterior
        // é limpa p/ não reaproveitar autenticação de outra abertura.
        $this->session->unset_userdata('pm_pdv_autenticado');
        $this->load->view('pdv/pdv_entrada', [
            'modo' => 'login',
            'erroLogin' => (string)($this->session->flashdata('pm_pdv_login_erro') ?? ''),
            'identificadorLogin' => (string)($this->session->flashdata('pm_pdv_login_identificador') ?? ''),
            'terminalToken' => $token,
            'appInstalado' => $this->appInstalado(),
            'destinoCaixa' => $this->destinoCaixa($token),
        ]);
    }

    /** Confirmação pós-login sem turno aberto (local x navegador). */
    public function escolha()
    {
        $token = $this->tokenTerminal();
        $auth = $this->session->userdata('pm_pdv_autenticado');
        if (!$this->session->userdata('logado') || !is_array($auth)
            || (int)($auth['usuario_id'] ?? 0) !== (int)$this->session->userdata('id_admin')) {
            $this->redirecionar(site_url('pdv_caixa') . ($token !== '' ? '?terminal=' . urlencode($token) : ''));
        }
        if (($auth['escolha'] ?? null) === 'caixa') {
            $this->redirecionar($this->destinoCaixa($token));
        }
        $this->load->view('pdv/pdv_entrada', [
            'modo' => 'escolha',
            'origem' => ($auth['origem'] ?? 'local') === 'navegador' ? 'navegador' : 'local',
            'podeAdmin' => !empty($auth['pode_admin']),
            'metodoLogin' => ($auth['metodo_login'] ?? '') === 'senha_pdv' ? 'senha_pdv' : 'senha_base',
            'nomeUsuario' => (string)$this->session->userdata('nome_admin'),
            'terminalToken' => $token,
            'appInstalado' => $this->appInstalado(),
            'destinoCaixa' => $this->destinoCaixa($token),
        ]);
    }

    /** Registra a escolha (POST): caixa | retaguarda (só local) | agora_nao (navegador). */
    public function escolher()
    {
        $token = trim((string)$this->input->post('terminal'));
        if (!preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token)) {
            $token = (string)($this->session->userdata('pm_pdv_terminal_token') ?? '');
            if (!preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token)) $token = '';
        }
        $auth = $this->session->userdata('pm_pdv_autenticado');
        if ($this->input->method() !== 'post' || !$this->session->userdata('logado')
            || !is_array($auth)
            || (int)($auth['usuario_id'] ?? 0) !== (int)$this->session->userdata('id_admin')) {
            $this->redirecionar(site_url('pdv_caixa') . ($token !== '' ? '?terminal=' . urlencode($token) : ''));
        }
        $escolha = trim((string)$this->input->post('escolha'));
        $origem = ($auth['origem'] ?? 'local') === 'navegador' ? 'navegador' : 'local';
        if ($escolha === 'caixa') {
            $auth['escolha'] = 'caixa';
            $this->session->set_userdata('pm_pdv_autenticado', $auth);
            $this->redirecionar($this->destinoCaixa($token));
        }
        if ($escolha === 'retaguarda' && $origem === 'local' && !empty($auth['pode_admin'])) {
            $auth['escolha'] = 'retaguarda';
            $this->session->set_userdata('pm_pdv_autenticado', $auth);
            $this->redirecionar(site_url('pdv/admin'));
        }
        if ($escolha === 'sair') {
            // Caixa fechado: sair volta ao login do PDV (limpa só a
            // autenticação do PDV; a sessão da base não é derrubada).
            $this->session->unset_userdata('pm_pdv_autenticado');
            $this->redirecionar(site_url('pdv_caixa') . '?origem=' . $origem
                . ($token !== '' ? '&terminal=' . urlencode($token) : ''));
        }
        if ($escolha === 'agora_nao' && $origem === 'navegador') {
            $this->session->unset_userdata('pm_pdv_autenticado');
            $this->redirecionar(site_url());
        }
        $this->redirecionar(site_url('pdv_caixa/escolha') . ($token !== '' ? '?terminal=' . urlencode($token) : ''));
    }

    /**
     * Login proprio do PDV isolado (v1.6.0): ID/cracha (leitor) ou
     * e-mail + senha validados server-side via Painel
     * (pdv/usuario_login). Nao repassa ao login nativo (que exige
     * e-mail no campo e era a origem do erro "pedindo o e-mail"):
     * o navegador nunca recebe e-mail/hash; aqui criamos a sessao
     * da base igual ao Login::iniciarSessao, com limite de
     * tentativas e 2FA preservados.
     */
    public function entrar()
    {
        // JSON só para chamada ajax de verdade (fetch da tela, que
        // manda X-Requested-With/Accept). Envio comum do formulário
        // (JS bloqueado/desligado, Enter antes do script) NUNCA pode
        // cair em JSON cru na tela: erro volta ao login com a
        // mensagem amigável e sucesso entra direto no caixa.
        $ajax = strtolower((string)$this->input->get_request_header('X-Requested-With', true)) === 'xmlhttprequest'
            || str_contains(strtolower((string)$this->input->get_request_header('Accept', true)), 'application/json');
        $token = $this->tokenTerminal();
        if ($token === '') {
            $tokenPost = trim((string)$this->input->post('terminal'));
            $token = preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $tokenPost) ? $tokenPost
                : (string)($this->session->userdata('pm_pdv_terminal_token') ?? '');
            if (!preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token)) $token = '';
        }
        $destinoCaixa = $this->destinoCaixa($token);
        $responder = function (array $dados, int $status = 200) use ($ajax, $token, $destinoCaixa) {
            if ($ajax) {
                $dados['MAPOS_TOKEN'] = $this->security->get_csrf_hash();
                return $this->output->set_status_header($status)
                    ->set_content_type('application/json')
                    ->set_output(json_encode($dados, JSON_UNESCAPED_UNICODE));
            }
            if (!empty($dados['result'])) {
                return $this->redirecionar(!empty($dados['destino']) ? (string)$dados['destino'] : $destinoCaixa);
            }
            $this->session->set_flashdata('pm_pdv_login_erro',
                (string)($dados['message'] ?? 'ID ou senha inválidos. Confira o crachá/ID e a senha.'));
            $this->session->set_flashdata('pm_pdv_login_identificador',
                mb_substr(trim((string)$this->input->post('identificador')), 0, 80));
            return $this->redirecionar(site_url('pdv_caixa') . ($token !== '' ? '?terminal=' . urlencode($token) : ''));
        };
        if ($this->input->method() !== 'post') {
            return $responder(['result' => false, 'message' => 'Informe ID/e-mail e a senha do operador.'], 405);
        }
        $identificador = trim((string)$this->input->post('identificador'));
        $senha = (string)$this->input->post('senha');
        // Diagnóstico do cliente (v1.6.15): aplicativo instalado x
        // terminal x navegador e se a senha veio do preenchimento
        // automático do navegador (senha salva, possivelmente
        // antiga — causa do senha_nao_confere só no app). Só vai
        // p/ log e p/ o Painel como contexto; nunca a senha, e o
        // comprimento recebido já é registrado no log do Painel
        // (senha_chars), sem aparecer na tela.
        $clienteApp = trim((string)$this->input->post('cliente_app'));
        if (!in_array($clienteApp, ['app_instalado', 'terminal', 'navegador'], true)) $clienteApp = 'desconhecido';
        $senhaAutomatica = (string)$this->input->post('senha_automatica') === '1';
        if ($identificador === '' || trim($senha) === '') {
            return $responder(['result' => false, 'message' => 'Informe ID/e-mail e a senha do operador.']);
        }
        // Sem Limite_login nativo aqui (v1.6.38): quem limita é o
        // Painel, com contador próprio do PDV (operador/IP, pausa
        // curta nomeada). Bloquear antes de chamar o Painel era o
        // que impedia testar: nem a senha certa era conferida.
        $ip = $this->input->ip_address();
        [$cfg, $cfgProblema] = $this->painelCfgLer();
        if (!$cfg) {
            log_message('error', 'PDV login sem configuracao: ' . $cfgProblema);
            return $responder(['result' => false,
                'message' => 'Não foi possível entrar agora. Avise o administrador. (SEM_CONFIGURACAO)']);
        }
        $chamada = $this->painelChamar($cfg, 'pdv/usuario_login', 'POST',
            ['identificador' => $identificador, 'senha' => $senha, 'ip' => $ip,
             'cliente_app' => $clienteApp, 'senha_automatica' => $senhaAutomatica]);
        $http = (int)$chamada['http'];
        $resposta = (array)$chamada['json'];
        $u = (array)($resposta['data']['usuario'] ?? []);
        if (empty($resposta['ok']) || empty($u['id'])) {
            // Painel desatualizado (rota inexistente), chave revogada
            // ou resposta quebrada NÃO é "senha inválida": avisa o
            // problema real sem expor detalhe técnico ao operador.
            $codigo = (string)($resposta['error']['code'] ?? '');
            if ($http === 429 && $codigo === 'LOGIN_BLOQUEADO') {
                // Pausa curta do PDV: mensagem já traz os segundos;
                // a tela conta regressivamente e reabilita o botão.
                $retry = max(1, (int)($resposta['error']['retry_after_segundos'] ?? 60));
                log_message('error', 'PDV login em pausa: '
                    . preg_replace('/[^a-z0-9_]/', '', (string)($resposta['error']['diagnostico'] ?? ''))
                    . ' restantes_seg=' . $retry . ' cliente=' . $clienteApp);
                return $responder(['result' => false, 'codigo' => 'LOGIN_BLOQUEADO',
                    'retry_after_segundos' => $retry,
                    'message' => (string)($resposta['error']['message']
                        ?? ('Muitas tentativas no caixa. Aguarde ' . $retry . ' s e tente de novo.'))], 429);
            }
            if ($http !== 401 || $codigo !== 'LOGIN_INVALIDO') {
                // Diagnóstico preciso na tela (HTTP, código, causa
                // provável, URL sem a chave) — nunca chave nem senha.
                log_message('error', 'PDV login: Painel respondeu HTTP ' . $http
                    . ' code=' . ($codigo !== '' ? $codigo : 'sem_codigo')
                    . ' curl=' . (int)$chamada['curl_errno']
                    . ' url=' . $chamada['url']
                    . ' — ' . $this->painelCausaProvavel($chamada, $codigo));
                return $responder(['result' => false,
                    'message' => $this->painelMensagemIndisponivel($chamada, $codigo)]);
            }
            $diag = (string)($resposta['error']['diagnostico'] ?? '');
            log_message('error', 'PDV login recusado: motivo=' . preg_replace('/[^a-z0-9_]/', '', $diag)
                . ' cliente=' . $clienteApp
                . ' senha_automatica=' . ($senhaAutomatica ? 'sim' : 'nao')
                . ' base=' . preg_replace('/[^A-Za-z0-9.:\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
            // Diagnóstico claro sem expor senha: código do motivo
            // na tela p/ o administrador conferir no log do Painel
            // ([pdv_login] motivo=...). Credencial inválida é
            // diferente de indisponibilidade (tratada acima).
            $msgLogin = (string)($resposta['error']['message'] ?? 'ID ou senha do operador inválidos.');
            return $responder(['result' => false, 'message' => $msgLogin,
                'codigo' => 'LOGIN_INVALIDO',
                'diagnostico' => preg_replace('/[^a-z0-9_]/', '', $diag),
                'retry_after_segundos' => max(0, (int)($resposta['error']['retry_after_segundos'] ?? 0))]);
        }
        if (!empty($u['expirada'])) {
            return $responder(['result' => false, 'message' => 'Conta expirada. Fale com o administrador.']);
        }
        if (empty($u['grupo_ativo'])) {
            return $responder(['result' => false, 'message' => 'Grupo de permissão desativado. Fale com o administrador.']);
        }
        // Sem permissão de caixa nem de Retaguarda: recusa amigável
        // ANTES de mexer na sessão (sem logoff da base).
        $podeCaixa = array_key_exists('pdv_caixa', $u) ? !empty($u['pdv_caixa'])
            : ((int)$u['id'] === 1 || (int)($u['permissoes_id'] ?? 0) === 1);
        $podeAdmin = array_key_exists('pdv_admin', $u) ? !empty($u['pdv_admin'])
            : ((int)$u['id'] === 1 || (int)($u['permissoes_id'] ?? 0) === 1);
        if (!$podeCaixa && !$podeAdmin) {
            return $responder(['result' => false,
                'message' => 'Sem permissão para o PDV. Fale com o administrador.']);
        }
        $turnoAberto = array_key_exists('turno_aberto', $u) ? !empty($u['turno_aberto']) : null;
        $metodoLogin = (($u['metodo_login'] ?? $resposta['data']['metodo_login'] ?? '') === 'senha_pdv')
            ? 'senha_pdv' : 'senha_base';
        if (!empty($u['totp_ativado'])) {
            $this->session->set_userdata('pm_pdv_autenticacao_pendente', [
                'usuario_id' => (int)$u['id'], 'pode_caixa' => $podeCaixa,
                'pode_admin' => $podeAdmin, 'turno_aberto' => (bool)$turnoAberto,
                'metodo_login' => $metodoLogin,
            ]);
            $this->session->sess_regenerate(true);
            $this->session->set_userdata('dois_fatores',
                ['email' => (string)$u['email'], 'expira' => time() + 300, 'tentativas' => 0]);
            return $responder(['result' => true, 'destino' => $this->relativo(site_url('login/doisFatores'))]);
        }
        $this->session->sess_regenerate(true);
        $this->session->set_userdata([
            'nome_admin' => (string)($u['nome'] ?? ''), 'email_admin' => (string)($u['email'] ?? ''),
            'url_image_user_admin' => $u['url_image_user'] ?? null, 'id_admin' => (int)$u['id'],
            'permissao' => (int)($u['permissoes_id'] ?? 0),
            'tema_modo_admin' => $u['tema_modo'] ?? null, 'tema_cor_admin' => $u['tema_cor'] ?? null,
            'sessao_versao' => (int)($u['sessao_versao'] ?? 0), 'logado' => true,
        ]);
        if (function_exists('log_info')) log_info('Efetuou login no sistema (PDV isolado, ID/crachá, metodo=' . $metodoLogin . ')');
        if ($turnoAberto === null) {
            $estado = $this->estadoOperador((int)$u['id'], $token);
            $turnoAberto = $estado !== null && !empty($estado['turno_aberto']);
        }
        // Sem permissão de caixa (só Retaguarda): destino é a
        // confirmação local; no navegador, mensagem clara.
        if (!$podeCaixa && $this->origem() === 'navegador') {
            return $responder(['result' => false,
                'message' => 'Seu usuário não tem permissão de caixa (pmPdvCaixa). As configurações ficam na Retaguarda do PDV local.']);
        }
        $destino = $this->concluirAutenticacao((int)$u['id'], $turnoAberto && $podeCaixa, $podeCaixa, $podeAdmin, $token, $metodoLogin);
        return $responder(['result' => true, 'destino' => $destino, 'metodo_login' => $metodoLogin]);
    }

    /**
     * Sair do PDV (v1.6.15, opção da tela de caixa fechado): limpa
     * só a autenticação do PDV desta abertura e volta ao login do
     * caixa, preservando terminal/origem. NÃO faz logoff da base
     * (a sessão do sistema continua; abrir o PDV pede senha de
     * novo, como sempre). GET é aceitável aqui: o efeito máximo de
     * um acesso indevido é pedir a senha do PDV outra vez.
     */
    public function sair()
    {
        $token = $this->tokenTerminal();
        if ($token === '') {
            $token = (string)($this->session->userdata('pm_pdv_terminal_token') ?? '');
            if (!preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token)) $token = '';
        }
        $origem = $this->origem();
        $this->session->unset_userdata('pm_pdv_autenticado');
        $this->session->unset_userdata('pm_pdv_autenticacao_pendente');
        $this->redirecionar(site_url('pdv_caixa') . '?origem=' . $origem
            . ($token !== '' ? '&terminal=' . urlencode($token) : ''));
    }

    /**
     * Token CSRF atual p/ a tela de login (v1.6.13): o token da
     * base regenera a cada POST — a página de login aberta há um
     * tempo (ou com outra aba/janela postando) fica com o token
     * velho e o POST de entrar caía em 403 HTML do CI antes de
     * chegar aqui. A tela lê o cookie, e num 403 renova por esta
     * rota pública (sem sessão/permissão: só devolve o token que
     * já está no cookie do próprio navegador) e repete uma vez.
     * Login nunca exige permissão de caixa antes de autenticar:
     * este controller é público (CI_Controller, fora do
     * permissions_map); permissão é conferida pós-autenticação.
     */
    public function token()
    {
        return $this->output
            ->set_content_type('application/json')
            ->set_header('Cache-Control: no-store')
            ->set_output(json_encode([
                'ok' => true,
                'MAPOS_TOKEN' => $this->security->get_csrf_hash(),
                'csrf_hash' => $this->security->get_csrf_hash(),
                'csrf_name' => $this->security->get_csrf_token_name(),
            ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Configurações locais + diagnóstico (v1.6.15; gate v1.6.25):
     * SÓ no PDV instalado — aplicativo (pm_app=1/sessão do app) ou
     * terminal do instalador. Na web comum a página não abre (nem
     * o ajax): devolve aviso curto com volta ao login, sem
     * configurações. PWA standalone chega com pm_app=1 no
     * start_url; atalho antigo sem pm_app é marcado pelo JS da
     * entrada antes de navegar.
     * Tela do terminal neste aparelho: configurações locais, teste
     * de rede/internet (aparelho, base com latência do navegador e
     * Painel testado a partir da base), impressora (lista quando o
     * lançador/.exe fornece; navegador não enumera o Windows —
     * fallback honesto na tela), impressão silenciosa e logs
     * locais. NENHUM dado da base/usuário: só host, versão do PDV,
     * terminal identificado (sim/não, nunca o token), o padrão de
     * sincronização da central (cache_atualizacao_minutos, p/
     * autopreencher) e o resultado do teste ao Painel (ok/HTTP/ms,
     * nunca URL nem chave do módulo).
     * ?ajax=1 devolve só o teste ao Painel em JSON (repetir teste).
     */
    public function diagnostico()
    {
        $token = $this->tokenTerminal();
        if ($token === '') {
            $token = (string)($this->session->userdata('pm_pdv_terminal_token') ?? '');
            if (!preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token)) $token = '';
        }
        $app = $this->appInstalado();
        $ajax = (string)$this->input->get('ajax') === '1'
            || str_contains(strtolower((string)$this->input->get_request_header('Accept', true)), 'application/json');
        if (!$app && $token === '') {
            // Web comum: configurações locais são do PDV instalado.
            if ($ajax) {
                return $this->output->set_status_header(403)
                    ->set_content_type('application/json')
                    ->set_header('Cache-Control: no-store')
                    ->set_output(json_encode([
                        'ok' => false, 'code' => 'SOMENTE_APP_INSTALADO',
                        'error' => 'Configurações locais disponíveis somente no PDV instalado.',
                    ], JSON_UNESCAPED_UNICODE));
            }
            $voltar = (string)(parse_url(site_url('pdv_caixa'), PHP_URL_PATH) ?: site_url('pdv_caixa'));
            return $this->output->set_status_header(403)
                ->set_content_type('text/html; charset=utf-8')
                ->set_header('Cache-Control: no-store')
                ->set_output('<!DOCTYPE html><html lang="pt-br"><head><meta charset="utf-8">'
                    . '<meta name="viewport" content="width=device-width,initial-scale=1">'
                    . '<title>PDV Caixa — Configurações locais</title></head><body>'
                    . '<main><h1>Configurações locais do PDV</h1>'
                    . '<p>Esta página aparece somente no <strong>PDV instalado</strong> '
                    . '(aplicativo do terminal). Abra o aplicativo do caixa neste aparelho '
                    . 'e use o botão de configurações locais na tela de entrada.</p>'
                    . '<p><a href="' . htmlspecialchars($voltar, ENT_QUOTES, 'UTF-8') . '">← Voltar ao caixa</a></p>'
                    . '</main></body></html>');
        }
        // Teste base -> Painel (health da API de módulos, com a
        // chave do módulo server-side; nada disso vai ao navegador)
        // + padrão de sincronização da central (config do módulo),
        // p/ autopreencher o tempo do banco local na tela.
        $painelOk = false; $painelHttp = 0; $painelMs = 0; $cachePadrao = 15;
        $painelCodigo = ''; $painelCausa = '';
        [$cfg, $cfgProblema] = $this->painelCfgLer();
        if (!$cfg) {
            $painelCodigo = 'SEM_CONFIGURACAO';
            $painelCausa = 'Módulo sem configuração válida do Painel (' . $cfgProblema
                . '). Reimplante/atualize o PDV pelo Painel Master.';
        } else {
            // pdv/login_teste (v1.6.32, gated): ping/health OK com
            // chave revogada ou módulo desconectado escondia o
            // problema real do login; esta rota prova chave +
            // deployment ativo + banco das senhas de operador.
            $inicio = microtime(true);
            $chamada = $this->painelChamar($cfg, 'pdv/login_teste', 'POST', [], 8);
            $painelMs = (int)round((microtime(true) - $inicio) * 1000);
            $painelHttp = (int)$chamada['http'];
            $painelCodigo = (string)($chamada['json']['error']['code'] ?? '');
            $painelOk = $painelHttp >= 200 && $painelHttp < 300 && !empty($chamada['json']['ok']);
            if (!$painelOk) $painelCausa = $this->painelCausaProvavel($chamada, $painelCodigo);
            if (!$ajax && $painelOk) {
                $chamadaCfg = $this->painelChamar($cfg, 'config', 'GET', null, 8);
                $jsonCfg = (array)$chamadaCfg['json'];
                $valores = $jsonCfg['data']['values'] ?? $jsonCfg['data']['config'] ?? $jsonCfg['values'] ?? $jsonCfg['config'] ?? null;
                if (is_array($valores) && isset($valores['cache_atualizacao_minutos'])) {
                    $cachePadrao = max(1, min(1440, (int)$valores['cache_atualizacao_minutos']));
                }
            }
        }
        if ($ajax) {
            return $this->output->set_content_type('application/json')
                ->set_header('Cache-Control: no-store')
                ->set_output(json_encode([
                    'ok' => true, 'painel_ok' => $painelOk,
                    'painel_http' => $painelHttp, 'painel_ms' => $painelMs,
                    'painel_codigo' => $painelCodigo, 'painel_causa' => $painelCausa,
                    'base' => (string)($_SERVER['HTTP_HOST'] ?? ''),
                    'terminal_identificado' => $token !== '',
                    'versao_pdv' => self::VERSAO,
                ], JSON_UNESCAPED_UNICODE));
        }
        $this->load->view('pdv/pdv_diagnostico', [
            'terminalToken' => $token,
            'appInstalado' => $app,
            'larguraBobina' => (int)$this->input->get('largura') === 58 ? 58 : 80,
            'versaoPdv' => self::VERSAO,
            'cachePadraoMinutos' => $cachePadrao,
        ]);
    }

    /** Manifest PWA do caixa por terminal (start_url = entrada direta). */
    public function manifest()
    {
        $token = $this->tokenTerminal();
        $nome = mb_substr(trim((string)$this->input->get('nome')), 0, 40);
        $manifest = [
            'name' => 'PDV Caixa' . ($nome !== '' ? ' — ' . $nome : ''),
            'short_name' => 'PDV Caixa',
            'description' => 'Frente de caixa direta, sem os menus do sistema.',
            'lang' => 'pt-BR',
            'start_url' => site_url('pdv_caixa') . '?pm_app=1' . ($token !== '' ? '&terminal=' . urlencode($token) : ''),
            'scope' => base_url(),
            'display' => 'standalone',
            'orientation' => 'landscape', // PDV pensado p/ horizontal no móvel (v1.6.3)
            'theme_color' => '#17102b',
            'background_color' => '#f6f5f9',
            'icons' => [
                ['src' => base_url('assets/img/pwa/icone-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => base_url('assets/img/pwa/icone-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => base_url('assets/img/pwa/icone-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];
        return $this->output
            ->set_content_type('application/manifest+json')
            ->set_output(json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
