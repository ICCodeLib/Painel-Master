<?php
declare(strict_types=1);
/**
 * PAINEL Master — Franquia (acesso próprio da franqueadora e dos franqueados)
 *
 * Link próprio, LOGIN SEPARADO: não é o login do Painel nem o do
 * MapOS. Usuários próprios da franquia (hash forte, sessão própria em
 * cookie HttpOnly pm_franquia_sessao, limite de tentativas,
 * recuperação por e-mail, auditoria). Rede → matrizes → filiais,
 * dashboard com gráficos, contratos, royalties/fundo, auditoria de
 * loja, treinamento, comunicados e expansão. Regras em
 * lib/franquia.php; dados só pelo Painel (ext_franquia_*).
 *
 * Criar a primeira rede exige admin do Painel logado (bootstrap
 * seguro); depois disso, o acesso é só o login da franquia.
 * A versão exibida vem da constante (fonte única: version.txt).
 */
require_once __DIR__ . '/lib.php';
if (!function_exists('franquiaLogin')) {
    require_once __DIR__ . '/lib/franquia.php';
}

$cfgPainel = loadConfig();
$db = $cfgPainel ? connectDb($cfgPainel) : null;
$nonce = bin2hex(random_bytes(16));

function franquiaPortalJson(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function franquiaPortalUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $caminho = (string)($_SERVER['SCRIPT_NAME'] ?? '/franquia.php');
    return ($https ? 'https' : 'http') . '://' . $host . $caminho;
}

function franquiaPortalHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** CSRF derivado do token de sessão (cookie HttpOnly: só o servidor e
 *  quem recebeu no login/estado conhecem o valor). */
function franquiaPortalCsrf(array $cfg, string $token): string
{
    return substr(hash_hmac('sha256', 'csrf|' . $token, (string)($cfg['app_key'] ?? 'franquia')), 0, 40);
}

if (!$db) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Franquia — PAINEL Master</title>'
        . '<body style="font-family:system-ui,sans-serif;padding:32px;max-width:560px;margin:auto">'
        . '<h1>Franquia indisponível agora</h1>'
        . '<p>O Painel Master ainda não está instalado ou o banco não respondeu. '
        . 'Instale/configure o Painel e volte aqui.</p></body></html>';
    exit;
}
try { ensurePainelSchema($db); } catch (Throwable $e) { /* tabelas sob demanda */ }
ensureFranquiaSchema($db);

$ip = function_exists('authIp') ? authIp() : substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$ua = function_exists('authUserAgent') ? authUserAgent()
    : substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
$tokenSessao = (string)($_COOKIE[FRANQUIA_SESSAO_COOKIE] ?? '');
$usuario = $tokenSessao !== '' ? franquiaSessaoUsuario($db, $tokenSessao) : null;

// ---------------- API JSON do portal ----------------
if (($_GET['api'] ?? '') === '1') {
    sendSecurityHeaders();
    header('X-Painel-Master-Version: ' . PAINEL_MASTER_VERSION);
    $acao = trim((string)($_GET['acao'] ?? ''));
    $metodo = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $corpo = [];
    if ($metodo === 'POST') {
        // Origem diferente não posta aqui (defesa além do SameSite).
        $origem = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        if ($origem !== ''
            && strtolower((string)parse_url($origem, PHP_URL_HOST))
                !== strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')))) {
            franquiaPortalJson(403, ['ok' => false, 'mensagem' => 'Origem não permitida.']);
        }
        $cru = (string)file_get_contents('php://input');
        $corpo = $cru !== '' ? (json_decode($cru, true) ?: []) : $_POST;
        if (!is_array($corpo)) $corpo = [];
    }
    $dados = array_merge($_GET, $corpo);
    unset($dados['api'], $dados['acao']);

    // Ações públicas (antes do login da franquia).
    if ($acao === 'publico') {
        $slug = franquiaSlug((string)($_GET['rede'] ?? ''));
        $rede = $slug !== '' ? franquiaDbOne($db,
            'SELECT nome, slug, cor FROM ext_franquia_redes WHERE slug = ? AND ativo = 1',
            's', [$slug]) : null;
        $total = franquiaDbOne($db, 'SELECT COUNT(*) AS c FROM ext_franquia_redes');
        // Bootstrap: só admin do Painel logado cria a primeira rede.
        startSecureSession();
        $painelUser = $_SESSION['user'] ?? null;
        $painelAdmin = $painelUser && function_exists('isAdminRole')
            && isAdminRole((string)($painelUser['role'] ?? ''));
        franquiaPortalJson(200, ['ok' => true,
            'tem_rede' => (int)($total['c'] ?? 0) > 0,
            'rede' => $rede, 'pode_criar_rede' => (bool)$painelAdmin,
            'logado' => $usuario !== null,
            'versao_painel' => PAINEL_MASTER_VERSION,
            'versao_modulo' => FRANQUIA_MODULO_VERSAO]);
    }
    if ($acao === 'criar_rede' && $metodo === 'POST') {
        startSecureSession();
        $painelUser = $_SESSION['user'] ?? null;
        if (!$painelUser || !function_exists('isAdminRole')
            || !isAdminRole((string)($painelUser['role'] ?? ''))) {
            franquiaPortalJson(403, ['ok' => false,
                'mensagem' => 'Para criar a rede, entre primeiro como administrador do Painel Master (neste mesmo navegador) e volte aqui. Depois, o acesso é só o login da franquia.']);
        }
        [$ok, $mensagem, $redeId] = franquiaCriarRedeComAdmin($db,
            (array)($corpo['rede'] ?? []), (array)($corpo['admin'] ?? []));
        if ($ok) {
            franquiaRegistrarRedeComoBase($db, $redeId, franquiaPortalUrl());
        }
        franquiaPortalJson($ok ? 200 : 422, ['ok' => $ok, 'mensagem' => $mensagem, 'rede_id' => $redeId]);
    }
    if ($acao === 'login' && $metodo === 'POST') {
        [$ok, $mensagem, $logado, $token] = franquiaLogin($db,
            (string)($corpo['email'] ?? ''), (string)($corpo['senha'] ?? ''), $ip, $ua);
        if (!$ok) franquiaPortalJson(401, ['ok' => false, 'mensagem' => $mensagem]);
        setcookie(FRANQUIA_SESSAO_COOKIE, (string)$token, [
            'expires' => time() + FRANQUIA_SESSAO_HORAS * 3600,
            'path' => '/', 'httponly' => true,
            'secure' => franquiaPortalHttps(), 'samesite' => 'Lax',
        ]);
        franquiaPortalJson(200, ['ok' => true, 'mensagem' => $mensagem,
            'csrf' => franquiaPortalCsrf($cfgPainel, (string)$token),
            'trocar_senha' => !empty($logado['trocar_senha'])]);
    }
    if ($acao === 'esqueci' && $metodo === 'POST') {
        franquiaResetSolicitar($db, (string)($corpo['email'] ?? ''), $ip, franquiaPortalUrl());
        franquiaPortalJson(200, ['ok' => true,
            'mensagem' => 'Se esse e-mail tiver acesso, o link p/ trocar a senha chega em alguns minutos (vale 1 hora).']);
    }
    if ($acao === 'redefinir' && $metodo === 'POST') {
        [$ok, $mensagem] = franquiaResetUsar($db, (string)($corpo['token'] ?? ''),
            (string)($corpo['senha'] ?? ''), $ip);
        franquiaPortalJson($ok ? 200 : 422, ['ok' => $ok, 'mensagem' => $mensagem]);
    }
    if ($acao === 'logout' && $metodo === 'POST') {
        if ($tokenSessao !== '') franquiaSessaoRevogar($db, $tokenSessao);
        setcookie(FRANQUIA_SESSAO_COOKIE, '', ['expires' => time() - 3600, 'path' => '/',
            'httponly' => true, 'secure' => franquiaPortalHttps(), 'samesite' => 'Lax']);
        franquiaPortalJson(200, ['ok' => true, 'mensagem' => 'Você saiu.']);
    }

    // Daqui em diante: login da franquia obrigatório.
    if (!$usuario) {
        franquiaPortalJson(401, ['ok' => false, 'mensagem' => 'Entre p/ continuar.', 'login' => true]);
    }
    if ($metodo === 'POST') {
        $csrf = (string)($_SERVER['HTTP_X_CSRF'] ?? ($corpo['csrf'] ?? ''));
        if (!hash_equals(franquiaPortalCsrf($cfgPainel, $tokenSessao), $csrf)) {
            franquiaPortalJson(403, ['ok' => false,
                'mensagem' => 'Sessão expirada. Recarregue a página e tente de novo.']);
        }
        unset($dados['csrf']);
    }
    if ($acao === 'exportar') {
        [$status, $tipoConteudo, $conteudo, $nomeArquivo] = array_pad(
            franquiaExportar($db, $usuario, (string)($_GET['tipo'] ?? 'ranking'),
                (string)($_GET['competencia'] ?? '')), 4, null);
        http_response_code($status);
        header('Content-Type: ' . $tipoConteudo);
        if ($nomeArquivo) {
            header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
        }
        echo $conteudo;
        exit;
    }
    if ($acao === 'estado') {
        $dados['url_portal'] = franquiaPortalUrl();
    }
    if ($acao === 'registrar_base') {
        $dados['url_portal'] = franquiaPortalUrl();
    }
    [$status, $payload] = franquiaPortalApi($db, $usuario, $acao, $dados, $ip);
    if ($acao === 'estado' && $status === 200) {
        $payload['csrf'] = franquiaPortalCsrf($cfgPainel, $tokenSessao);
        $payload['versao_painel'] = PAINEL_MASTER_VERSION;
    }
    franquiaPortalJson($status, $payload);
}

// ---------------- Página (SPA) ----------------
sendSecurityHeaders();
header('Content-Type: text/html; charset=utf-8');
header('X-Painel-Master-Version: ' . PAINEL_MASTER_VERSION);
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; "
    . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; "
    . "frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
$redeSlug = franquiaSlug((string)($_GET['rede'] ?? ''));
$redefinirToken = preg_match('/^[a-f0-9]{64}$/', (string)($_GET['redefinir'] ?? ''))
    ? (string)$_GET['redefinir'] : '';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Franquia — PAINEL Master</title>
<style>
:root{color-scheme:light dark;--bg:#f4f6f8;--surface:#fff;--text:#1f262d;--muted:#5b6672;--border:#d9dee4;--accent:#1b5e3f;--accent2:#2563eb;--warn:#b45309;--bad:#b91c1c;--ok:#15803d}
@media(prefers-color-scheme:dark){:root{--bg:#141a21;--surface:#1e2430;--text:#e8edf4;--muted:#9aa7b4;--border:#333d4a;--accent:#2f9e63;--accent2:#6ea8fe}}
*{box-sizing:border-box}body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;margin:0;background:var(--bg);color:var(--text)}
a{color:var(--accent2)}button{font:inherit;cursor:pointer}
.topo{position:sticky;top:0;z-index:20;background:var(--surface);border-bottom:1px solid var(--border);padding:10px 16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap}
.topo .marca{font-weight:800;font-size:18px}.topo .marca span{color:var(--accent)}
.topo .quem{margin-left:auto;font-size:13px;color:var(--muted);display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.nav{display:flex;gap:6px;flex-wrap:wrap;padding:10px 16px 0;max-width:1280px;margin:0 auto}
.nav button{border:1px solid var(--border);background:var(--surface);color:var(--text);border-radius:999px;padding:7px 14px;font-size:14px}
.nav button.ativo{background:var(--accent);border-color:var(--accent);color:#fff}
main{max-width:1280px;margin:0 auto;padding:16px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:14px}
.card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:16px;margin-bottom:14px}
.cards .card{margin:0}.card h2{font-size:16px;margin:0 0 10px}.card h3{font-size:14px;margin:0 0 8px}
.kpi{font-size:24px;font-weight:800}.rotulo{font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}
.sub{font-size:13px;color:var(--muted)}.pos{color:var(--ok)}.neg{color:var(--bad)}
.grade2{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:900px){.grade2{grid-template-columns:1fr}}
table{width:100%;border-collapse:collapse;font-size:14px}th,td{padding:8px 6px;border-bottom:1px solid var(--border);text-align:left;vertical-align:top}
th{font-size:12px;color:var(--muted);text-transform:uppercase;letter-spacing:.03em}
.num{text-align:right;white-space:nowrap}.rolagem{overflow-x:auto}
.btn{border:1px solid var(--accent);background:var(--accent);color:#fff;border-radius:10px;padding:8px 16px;font-size:14px}
.btn.sec{background:var(--surface);color:var(--text);border-color:var(--border)}
.btn.mini{padding:4px 10px;font-size:13px;border-radius:8px}
.btn.perigo{background:var(--bad);border-color:var(--bad)}
input,select,textarea{font:inherit;width:100%;padding:9px 10px;border:1px solid var(--border);border-radius:10px;background:var(--surface);color:var(--text)}
label{font-size:13px;color:var(--muted);display:block;margin:0 0 4px}
.campo{margin-bottom:12px}.linha{display:flex;gap:10px;flex-wrap:wrap;align-items:end}.linha>*{flex:1;min-width:140px}.linha>.fixo{flex:0 0 auto}
.selo{display:inline-block;border-radius:999px;padding:1px 9px;font-size:12px;border:1px solid var(--border)}
.selo.ok{color:var(--ok);border-color:var(--ok)}.selo.warn{color:var(--warn);border-color:var(--warn)}.selo.bad{color:var(--bad);border-color:var(--bad)}
.barra{height:8px;background:var(--bg);border:1px solid var(--border);border-radius:99px;overflow:hidden;min-width:90px}
.barra i{display:block;height:100%;background:var(--accent)}
.aviso{border-radius:12px;padding:12px 16px;margin-bottom:14px;font-size:14px;border:1px solid var(--border);background:var(--surface)}
.aviso.ok{border-color:var(--ok)}.aviso.erro{border-color:var(--bad)}.aviso.alerta{border-color:var(--warn)}
.login-caixa{max-width:460px;margin:6vh auto;padding:0 16px}
.modal-fundo{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:50;display:flex;align-items:flex-start;justify-content:center;padding:20px 12px;overflow:auto}
.modal{background:var(--surface);border-radius:16px;padding:20px;width:100%;max-width:640px}
.modal h2{margin:0 0 14px;font-size:18px}
canvas.grafico{width:100%;height:280px;display:block}
.legenda{display:flex;gap:8px;flex-wrap:wrap;font-size:13px;margin:6px 0}
.legenda button{border:1px solid var(--border);background:var(--surface);color:var(--text);border-radius:999px;padding:3px 10px}
.legenda button.off{opacity:.4;text-decoration:line-through}
.ponto{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:5px}
footer{text-align:center;font-size:12px;color:var(--muted);padding:18px}
details{margin-bottom:8px}summary{cursor:pointer;font-weight:600}
.funil div{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid var(--border);font-size:14px}
@media(max-width:640px){main{padding:10px}.kpi{font-size:20px}th,td{padding:6px 4px;font-size:13px}}
</style>
</head>
<body>
<div id="app"><main><p class="sub">Carregando…</p></main></div>
<footer id="rodape"></footer>
<script nonce="<?= h($nonce) ?>">
'use strict';
const REDE_SLUG = <?= json_encode($redeSlug) ?>;
const REDEFINIR = <?= json_encode($redefinirToken) ?>;
let CSRF = '', ESTADO = null, ABA = 'dashboard', COMPETENCIA = new Date().toISOString().slice(0,7);
const cache = {};
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const brl = c => 'R$ ' + (Number(c||0)/100).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
const num = v => Number(v||0).toLocaleString('pt-BR');
const dataBR = d => d ? String(d).slice(0,10).split('-').reverse().join('/') : '—';
const compBR = c => c ? c.slice(5,7) + '/' + c.slice(0,4) : '—';
const pode = p => ESTADO && ESTADO.usuario.permissoes.includes(p);
async function api(acao, dados, metodo) {
  const qs = new URLSearchParams({api:'1', acao});
  const opt = {method: metodo || (dados ? 'POST' : 'GET'), headers:{}};
  if (dados) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(dados); }
  if (CSRF) opt.headers['X-CSRF'] = CSRF;
  const r = await fetch('franquia.php?' + qs, opt);
  const j = await r.json().catch(() => ({ok:false, mensagem:'Resposta inesperada do servidor.'}));
  if (r.status === 401 && j.login) { mostrarLogin(); throw new Error(j.mensagem); }
  if (!j.ok) throw new Error(j.mensagem || 'Não deu certo. Tente de novo.');
  return j;
}
function aviso(msg, tipo) {
  const el = document.getElementById('aviso');
  if (el) { el.innerHTML = '<div class="aviso ' + (tipo||'ok') + '">' + esc(msg) + '</div>';
    el.scrollIntoView({behavior:'smooth', block:'nearest'}); }
}
async function agir(acao, dados, recarregar) {
  try { const j = await api(acao, dados || {}); aviso(j.mensagem || 'Pronto.'); fecharModal();
    if (recarregar !== false) await mostrarAba(ABA); return j;
  } catch (e) { aviso(e.message, 'erro'); throw e; }
}
// ---------- Login / criar rede / recuperar ----------
async function iniciar() {
  document.getElementById('rodape').textContent =
    'Integração extra via Painel Master · Franquia · © Edgar Meireles';
  if (REDEFINIR) return mostrarRedefinir();
  try {
    const est = await api('estado');
    CSRF = est.csrf || ''; ESTADO = est;
    if (est.rede && est.rede.cor) document.documentElement.style.setProperty('--accent', est.rede.cor);
    mostrarShell();
    if (est.usuario.trocar_senha) aviso('Troque a senha inicial em Configurações → Minha senha.', 'alerta');
  } catch (e) { mostrarLogin(); }
}
async function mostrarLogin() {
  ESTADO = null; CSRF = '';
  let pub = {tem_rede:true, pode_criar_rede:false, rede:null};
  try { pub = await (await fetch('franquia.php?api=1&acao=publico&rede=' + encodeURIComponent(REDE_SLUG))).json(); } catch(e) {}
  const titulo = pub.rede ? esc(pub.rede.nome) : 'Franquia';
  document.getElementById('app').innerHTML = '<div class="login-caixa"><div class="card">'
    + '<h1 style="margin:0 0 4px;font-size:22px">' + titulo + '</h1>'
    + '<p class="sub">Acesso da franqueadora e dos franqueados. Login próprio da franquia.</p>'
    + '<div id="aviso"></div>'
    + '<form id="form-login"><div class="campo"><label>E-mail</label><input name="email" type="email" required autocomplete="username"></div>'
    + '<div class="campo"><label>Senha</label><input name="senha" type="password" required autocomplete="current-password"></div>'
    + '<button class="btn" style="width:100%">Entrar</button></form>'
    + '<p class="sub" style="margin-top:12px"><a href="#" id="link-esqueci">Esqueci minha senha</a></p>'
    + (pub.pode_criar_rede ? '<hr><p class="sub">Você é administrador do Painel: pode criar uma rede nova.</p><button class="btn sec" id="btn-criar-rede">Criar rede de franquias</button>' : '')
    + (!pub.tem_rede && !pub.pode_criar_rede ? '<div class="aviso alerta">Nenhuma rede criada ainda. Entre como administrador do Painel Master neste navegador e volte aqui p/ criar a rede.</div>' : '')
    + '</div></div>';
  document.getElementById('form-login').onsubmit = async ev => {
    ev.preventDefault();
    const f = new FormData(ev.target);
    try {
      const j = await api('login', {email:f.get('email'), senha:f.get('senha')});
      CSRF = j.csrf || '';
      const est = await api('estado'); CSRF = est.csrf || CSRF; ESTADO = est;
      if (est.rede && est.rede.cor) document.documentElement.style.setProperty('--accent', est.rede.cor);
      mostrarShell();
      if (j.trocar_senha) aviso('Troque a senha inicial em Configurações → Minha senha.', 'alerta');
    } catch (e) { aviso(e.message, 'erro'); }
  };
  document.getElementById('link-esqueci').onclick = ev => { ev.preventDefault(); mostrarEsqueci(); };
  const bc = document.getElementById('btn-criar-rede');
  if (bc) bc.onclick = mostrarCriarRede;
}
function mostrarEsqueci() {
  document.getElementById('app').innerHTML = '<div class="login-caixa"><div class="card">'
    + '<h1 style="margin:0 0 4px;font-size:20px">Recuperar senha</h1>'
    + '<p class="sub">Enviamos um link p/ trocar a senha (vale 1 hora).</p><div id="aviso"></div>'
    + '<form id="form-esqueci"><div class="campo"><label>E-mail</label><input name="email" type="email" required></div>'
    + '<button class="btn" style="width:100%">Enviar link</button></form>'
    + '<p class="sub"><a href="#" onclick="mostrarLogin();return false">Voltar p/ entrar</a></p></div></div>';
  document.getElementById('form-esqueci').onsubmit = async ev => {
    ev.preventDefault();
    const f = new FormData(ev.target);
    try { const j = await api('esqueci', {email:f.get('email')}); aviso(j.mensagem); }
    catch (e) { aviso(e.message, 'erro'); }
  };
}
function mostrarRedefinir() {
  document.getElementById('app').innerHTML = '<div class="login-caixa"><div class="card">'
    + '<h1 style="margin:0 0 4px;font-size:20px">Nova senha da franquia</h1>'
    + '<p class="sub">Pelo menos 10 caracteres, com letras e números.</p><div id="aviso"></div>'
    + '<form id="form-redefinir"><div class="campo"><label>Nova senha</label><input name="senha" type="password" required autocomplete="new-password"></div>'
    + '<button class="btn" style="width:100%">Salvar e entrar</button></form></div></div>';
  document.getElementById('form-redefinir').onsubmit = async ev => {
    ev.preventDefault();
    const f = new FormData(ev.target);
    try { const j = await api('redefinir', {token:REDEFINIR, senha:f.get('senha')});
      aviso(j.mensagem); history.replaceState(null,'','franquia.php'); setTimeout(mostrarLogin, 900);
    } catch (e) { aviso(e.message, 'erro'); }
  };
}
function mostrarCriarRede() {
  document.getElementById('app').innerHTML = '<div class="login-caixa" style="max-width:560px"><div class="card">'
    + '<h1 style="margin:0 0 4px;font-size:20px">Criar rede de franquias</h1>'
    + '<p class="sub">A rede nasce com checklist padrão de loja. O administrador criado aqui entra pelo login da franquia.</p><div id="aviso"></div>'
    + '<form id="form-rede">'
    + '<div class="campo"><label>Nome da rede (franqueadora)</label><input name="nome" required></div>'
    + '<div class="linha"><div class="campo"><label>Cidade</label><input name="cidade"></div>'
    + '<div class="campo"><label>UF</label><input name="uf" maxlength="2"></div>'
    + '<div class="campo"><label>Cor da rede</label><input name="cor" type="color" value="#1b5e3f"></div></div>'
    + '<div class="linha"><div class="campo"><label>Royalties padrão %</label><input name="royalties_pct" inputmode="decimal" placeholder="5"></div>'
    + '<div class="campo"><label>Fundo propaganda %</label><input name="fundo_pct" inputmode="decimal" placeholder="2"></div>'
    + '<div class="campo"><label>Dia de vencimento</label><input name="dia_vencimento_padrao" type="number" min="1" max="28" value="10"></div></div>'
    + '<div class="campo"><label>Nome do administrador</label><input name="admin_nome" required></div>'
    + '<div class="campo"><label>E-mail do administrador</label><input name="admin_email" type="email" required></div>'
    + '<div class="campo"><label>Senha (10+ caracteres, letras e números)</label><input name="admin_senha" type="password" required autocomplete="new-password"></div>'
    + '<button class="btn" style="width:100%">Criar rede</button></form>'
    + '<p class="sub"><a href="#" onclick="mostrarLogin();return false">Voltar</a></p></div></div>';
  document.getElementById('form-rede').onsubmit = async ev => {
    ev.preventDefault();
    const f = Object.fromEntries(new FormData(ev.target));
    try {
      const j = await api('criar_rede', {
        rede:{nome:f.nome, cidade:f.cidade, uf:f.uf, cor:f.cor, royalties_pct:f.royalties_pct,
          fundo_pct:f.fundo_pct, dia_vencimento_padrao:f.dia_vencimento_padrao},
        admin:{nome:f.admin_nome, email:f.admin_email, senha:f.admin_senha}});
      aviso(j.mensagem); setTimeout(mostrarLogin, 900);
    } catch (e) { aviso(e.message, 'erro'); }
  };
}

// ---------- Estrutura / navegação ----------
const ABAS = [
  ['dashboard','Painel da rede','dashboard.ver'], ['unidades','Unidades','unidades.ver'],
  ['franqueados','Franqueados','franqueados.ver'], ['contratos','Contratos','contratos.ver'],
  ['faturamento','Faturamento','faturamento.ver'], ['cobrancas','Royalties e fundo','cobrancas.ver'],
  ['auditoria','Padrões e visitas','auditoria.ver'], ['treinamento','Treinamento','treinamento.ver'],
  ['comunicados','Comunicados','comunicados.ver'], ['expansao','Expansão','expansao.ver'],
  ['usuarios','Usuários','usuarios.editar'], ['relatorios','Relatórios','relatorios.ver'],
  ['config','Configurações', null],
];
function mostrarShell() {
  const u = ESTADO.usuario, rede = ESTADO.rede || {};
  document.getElementById('rodape').textContent =
    'Integração extra via Painel Master · Painel v' + (ESTADO.versao_painel || '')
    + ' · Franquia v' + (ESTADO.versao_modulo || '') + ' · © Edgar Meireles';
  document.getElementById('app').innerHTML =
    '<div class="topo"><div class="marca"><span>◆</span> ' + esc(rede.nome || 'Franquia') + '</div>'
    + '<div class="quem"><span>' + esc(u.nome) + ' · ' + esc(u.papel_label) + '</span>'
    + '<button class="btn sec mini" id="btn-sair">Sair</button></div></div>'
    + '<nav class="nav">' + ABAS.filter(a => !a[2] || pode(a[2]))
        .map(a => '<button data-aba="' + a[0] + '">' + a[1] + '</button>').join('') + '</nav>'
    + '<main><div id="aviso"></div><div id="conteudo"><p class="sub">Carregando…</p></div></main>';
  document.querySelectorAll('[data-aba]').forEach(b => b.onclick = () => mostrarAba(b.dataset.aba));
  document.getElementById('btn-sair').onclick = async () => {
    try { await api('logout', {}); } catch(e) {}
    mostrarLogin();
  };
  mostrarAba(pode('dashboard.ver') ? 'dashboard' : 'unidades');
}
async function mostrarAba(aba) {
  ABA = aba;
  document.querySelectorAll('[data-aba]').forEach(b => b.classList.toggle('ativo', b.dataset.aba === aba));
  const el = document.getElementById('conteudo');
  el.innerHTML = '<p class="sub">Carregando…</p>';
  try {
    const telas = {dashboard:telaDashboard, unidades:telaUnidades, franqueados:telaFranqueados,
      contratos:telaContratos, faturamento:telaFaturamento, cobrancas:telaCobrancas,
      auditoria:telaAuditoria, treinamento:telaTreinamento, comunicados:telaComunicados,
      expansao:telaExpansao, usuarios:telaUsuarios, relatorios:telaRelatorios, config:telaConfig};
    await (telas[aba] || telaDashboard)(el);
  } catch (e) { el.innerHTML = '<div class="aviso erro">' + esc(e.message) + '</div>'; }
}
function seletorCompetencia() {
  return '<div class="linha" style="margin-bottom:12px"><div class="campo" style="margin:0;max-width:220px">'
    + '<label>Mês</label><input type="month" id="competencia" value="' + COMPETENCIA + '"></div>'
    + '<div class="fixo"><button class="btn sec" id="btn-competencia">Ver mês</button></div></div>';
}
function ligarCompetencia() {
  const b = document.getElementById('btn-competencia');
  if (b) b.onclick = () => { COMPETENCIA = document.getElementById('competencia').value || COMPETENCIA; mostrarAba(ABA); };
}
async function carregarBase() {
  const [un, fr] = await Promise.all([api('unidades'), api('franqueados')]);
  cache.unidades = un.unidades; cache.unidades_lista = un.unidades_lista;
  cache.franqueados = fr.franqueados;
  return cache;
}
const opcoesUnidades = sel => (cache.unidades_lista || []).map(u =>
  '<option value="' + u.id + '"' + (String(u.id) === String(sel) ? ' selected' : '') + '>'
  + esc(u.nome) + (u.matriz_nome ? ' (filial de ' + esc(u.matriz_nome) + ')' : ' (' + esc(u.tipo) + ')') + '</option>').join('');
const opcoesFranqueados = sel => '<option value="">—</option>' + (cache.franqueados || []).map(f =>
  '<option value="' + f.id + '"' + (String(f.id) === String(sel) ? ' selected' : '') + '>' + esc(f.nome) + '</option>').join('');

// ---------- Modal de formulário genérico ----------
function abrirModal(titulo, campos, valores, aoSalvar) {
  fecharModal();
  const fundo = document.createElement('div');
  fundo.className = 'modal-fundo'; fundo.id = 'modal-fundo';
  fundo.innerHTML = '<div class="modal"><h2>' + esc(titulo) + '</h2><div id="aviso-modal"></div>'
    + '<form id="form-modal">' + campos.map(c => {
        const v = valores && valores[c.nome] !== undefined && valores[c.nome] !== null ? valores[c.nome] : (c.padrao ?? '');
        if (c.tipo === 'oculto') return '<input type="hidden" name="' + c.nome + '" value="' + esc(v) + '">';
        let campo;
        if (c.tipo === 'select') campo = '<select name="' + c.nome + '">' + (c.opcoes || '') + '</select>';
        else if (c.tipo === 'textarea') campo = '<textarea name="' + c.nome + '" rows="3">' + esc(v) + '</textarea>';
        else if (c.tipo === 'check') campo = '<input type="checkbox" name="' + c.nome + '" value="1"'
          + (v && v !== '0' ? ' checked' : '') + ' style="width:auto">';
        else campo = '<input name="' + c.nome + '" type="' + (c.tipo || 'text') + '" value="' + esc(v) + '"'
          + (c.placeholder ? ' placeholder="' + esc(c.placeholder) + '"' : '')
          + (c.obrigatorio ? ' required' : '') + '>';
        return '<div class="campo"><label>' + esc(c.rotulo) + '</label>' + campo
          + (c.ajuda ? '<div class="sub">' + esc(c.ajuda) + '</div>' : '') + '</div>';
      }).join('')
    + '<div class="linha"><button class="btn" type="submit">Salvar</button>'
    + '<button class="btn sec" type="button" id="modal-cancelar">Cancelar</button></div></form></div>';
  document.body.appendChild(fundo);
  fundo.onclick = ev => { if (ev.target === fundo) fecharModal(); };
  document.getElementById('modal-cancelar').onclick = fecharModal;
  document.getElementById('form-modal').onsubmit = async ev => {
    ev.preventDefault();
    const dados = {};
    new FormData(ev.target).forEach((v, k) => { dados[k] = v; });
    campos.filter(c => c.tipo === 'check').forEach(c => { if (!(c.nome in dados)) dados[c.nome] = ''; });
    try { await aoSalvar(dados); } catch (e) {
      document.getElementById('aviso-modal').innerHTML = '<div class="aviso erro">' + esc(e.message) + '</div>';
    }
  };
}
function fecharModal() { const m = document.getElementById('modal-fundo'); if (m) m.remove(); }
const dinheiroInput = cents => cents ? (Number(cents)/100).toLocaleString('pt-BR',{minimumFractionDigits:2}) : '';
const pctInput = bp => bp ? String(Number(bp)/100).replace('.', ',') : '';

// ---------- Gráficos interativos (canvas, sem biblioteca) ----------
const CORES = ['#1b5e3f','#2563eb','#b45309','#7c3aed','#b91c1c','#0891b2','#65a30d','#db2777'];
function desenharGrafico(canvas, series, rotulos, formato) {
  // series: [{nome, cor, valores:[], tipo:'barra'|'linha', visivel}]
  const dpr = window.devicePixelRatio || 1;
  const largura = canvas.clientWidth, altura = canvas.clientHeight || 280;
  canvas.width = largura * dpr; canvas.height = altura * dpr;
  const ctx = canvas.getContext('2d'); ctx.scale(dpr, dpr);
  const escuro = matchMedia('(prefers-color-scheme: dark)').matches;
  const corTexto = escuro ? '#9aa7b4' : '#5b6672', corGrade = escuro ? '#333d4a' : '#d9dee4';
  const margem = {e:8, d:8, t:14, b:34};
  const visiveis = series.filter(s => s.visivel !== false);
  const maximo = Math.max(1, ...visiveis.flatMap(s => s.valores)) * 1.12;
  const W = largura - margem.e - margem.d, H = altura - margem.t - margem.b;
  const fmt = v => formato === 'moeda' ? brl(v) : num(v);
  function desenhar(destaque) {
    ctx.clearRect(0, 0, largura, altura);
    ctx.font = '11px system-ui'; ctx.fillStyle = corTexto;
    for (let i = 0; i <= 4; i++) {
      const y = margem.t + H - H * i / 4;
      ctx.strokeStyle = corGrade; ctx.beginPath(); ctx.moveTo(margem.e, y); ctx.lineTo(margem.e + W, y); ctx.stroke();
      ctx.fillText(fmt(maximo * i / 4), margem.e + 2, y - 3);
    }
    const n = rotulos.length, passo = W / Math.max(1, n);
    rotulos.forEach((r, i) => {
      ctx.fillStyle = destaque === i ? (escuro ? '#e8edf4' : '#1f262d') : corTexto;
      ctx.textAlign = 'center';
      ctx.fillText(String(r), margem.e + passo * (i + .5), altura - 12);
      ctx.textAlign = 'left';
    });
    const barras = visiveis.filter(s => s.tipo !== 'linha');
    barras.forEach((s, si) => {
      const largBarra = Math.min(34, passo * .72 / Math.max(1, barras.length));
      s.valores.forEach((v, i) => {
        const h = H * v / maximo;
        const x = margem.e + passo * i + (passo - largBarra * barras.length) / 2 + si * largBarra;
        ctx.fillStyle = s.cor; ctx.globalAlpha = destaque === null || destaque === i ? 1 : .35;
        ctx.beginPath(); ctx.roundRect(x, margem.t + H - h, largBarra - 2, h, 4); ctx.fill();
        ctx.globalAlpha = 1;
      });
    });
    visiveis.filter(s => s.tipo === 'linha').forEach(s => {
      ctx.strokeStyle = s.cor; ctx.lineWidth = 2.5; ctx.beginPath();
      s.valores.forEach((v, i) => {
        const x = margem.e + passo * (i + .5), y = margem.t + H - H * v / maximo;
        i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y);
      });
      ctx.stroke();
      s.valores.forEach((v, i) => {
        const x = margem.e + passo * (i + .5), y = margem.t + H - H * v / maximo;
        ctx.fillStyle = s.cor; ctx.beginPath();
        ctx.arc(x, y, destaque === i ? 5 : 3.5, 0, Math.PI * 2); ctx.fill();
      });
    });
    if (destaque !== null && destaque !== undefined) {
      const linhas = [rotulos[destaque]].concat(visiveis.map(s => s.nome + ': ' + fmt(s.valores[destaque] || 0)));
      ctx.font = '12px system-ui';
      const tw = Math.max(...linhas.map(l => ctx.measureText(l).width)) + 18;
      const th = linhas.length * 17 + 12;
      let x = margem.e + passo * (destaque + .5) + 10;
      if (x + tw > largura) x -= tw + 20;
      ctx.fillStyle = escuro ? '#0f141b' : '#1f262d';
      ctx.beginPath(); ctx.roundRect(x, margem.t, tw, th, 8); ctx.fill();
      ctx.fillStyle = '#fff';
      linhas.forEach((l, i) => ctx.fillText(l, x + 9, margem.t + 20 + i * 17));
    }
  }
  desenhar(null);
  canvas.onmousemove = ev => {
    const rect = canvas.getBoundingClientRect();
    const i = Math.floor((ev.clientX - rect.left - margem.e) / (W / Math.max(1, rotulos.length)));
    desenhar(i >= 0 && i < rotulos.length ? i : null);
  };
  canvas.onmouseleave = () => desenhar(null);
  canvas.ontouchstart = canvas.onmousemove;
}
function legendaGrafico(series, redesenhar) {
  return '<div class="legenda">' + series.map((s, i) =>
    '<button data-serie="' + i + '" class="' + (s.visivel === false ? 'off' : '') + '">'
    + '<span class="ponto" style="background:' + s.cor + '"></span>' + esc(s.nome) + '</button>').join('')
    + '<span class="sub">clique p/ mostrar/esconder · passe o dedo/mouse p/ ver valores</span></div>';
}
function ligarLegenda(raiz, series, redesenhar) {
  raiz.querySelectorAll('[data-serie]').forEach(b => b.onclick = () => {
    const s = series[Number(b.dataset.serie)];
    s.visivel = s.visivel === false ? true : false;
    b.classList.toggle('off', s.visivel === false);
    redesenhar();
  });
}
function graficoBarrasHorizontais(itens, formato) {
  const maximo = Math.max(1, ...itens.map(i => i.valor_cents ?? i.valor ?? 0));
  if (!itens.length) return '<p class="sub">Sem dados no período.</p>';
  return itens.map((i, idx) => {
    const v = i.valor_cents ?? i.valor ?? 0;
    return '<div style="margin-bottom:8px"><div style="display:flex;justify-content:space-between;font-size:14px">'
      + '<span>' + esc(i.label) + '</span><strong>' + (formato === 'moeda' ? brl(v) : num(v)) + '</strong></div>'
      + '<div class="barra"><i style="width:' + Math.round(v / maximo * 100) + '%;background:'
      + CORES[idx % CORES.length] + '"></i></div></div>';
  }).join('');
}
const seloStatus = s => {
  const mapa = {ativa:'ok', vigente:'ok', paga:'ok', conferida:'ok', realizada:'ok', concluido:'ok',
    aberta:'warn', parcial:'warn', implantacao:'warn', renovacao:'warn', agendada:'warn',
    vencida:'bad', suspensa:'bad', encerrada:'bad', cancelada:'bad', divergente:'bad', rescindido:'bad'};
  return '<span class="selo ' + (mapa[s] || '') + '">' + esc(s) + '</span>';
};

// ---------- Painel da rede ----------
async function telaDashboard(el) {
  const j = await api('dashboard?competencia=' + COMPETENCIA);
  const d = j.dashboard, c = d.cards;
  const variacao = c.faturamento_variacao_pct === null ? ''
    : ' <span class="' + (c.faturamento_variacao_pct >= 0 ? 'pos' : 'neg') + '">'
      + (c.faturamento_variacao_pct >= 0 ? '▲' : '▼') + ' '
      + Math.abs(c.faturamento_variacao_pct).toLocaleString('pt-BR') + '% vs mês anterior</span>';
  el.innerHTML = seletorCompetencia()
    + '<div class="cards">'
    + cardKpi('Faturamento da rede · ' + compBR(d.competencia), brl(c.faturamento_cents),
        c.lojas_declararam + ' loja(s) declararam' + variacao)
    + cardKpi('Royalties do mês', brl(c.royalties_cents), 'Fundo de propaganda: ' + brl(c.fundo_cents))
    + cardKpi('A receber', brl(c.a_receber_cents), 'Recebido no mês: ' + brl(c.recebido_mes_cents))
    + cardKpi('Inadimplência', brl(c.vencido_cents),
        c.inadimplencia_pct.toLocaleString('pt-BR') + '% do a receber vencido')
    + cardKpi('Unidades', num(c.unidades_total),
        c.matrizes + ' matriz(es) · ' + c.filiais + ' filial(is)'
        + Object.entries(c.unidades_por_status).map(([s,n]) => ' · ' + n + ' ' + s).join(''))
    + cardKpi('Nota média das lojas', c.nota_media_auditoria === null ? '—' : c.nota_media_auditoria + '/100',
        c.treinamentos_pendentes + ' treinamento(s) pendente(s) · '
        + c.contratos_a_vencer + ' contrato(s) p/ renovar')
    + '</div>'
    + '<div class="card"><h2>Faturamento, royalties e fundo — últimos 12 meses</h2>'
    + '<div id="legenda-serie"></div><canvas class="grafico" id="grafico-serie"></canvas></div>'
    + '<div class="grade2"><div class="card"><h2>Faturamento por matriz (com filiais) · ' + compBR(d.competencia) + '</h2>'
    + graficoBarrasHorizontais(d.grafico_matrizes, 'moeda') + '</div>'
    + '<div class="card"><h2>Quem está devendo (vencido)</h2>'
    + graficoBarrasHorizontais(d.inadimplentes.map(i => ({label:i.unidade, valor_cents:i.valor_cents})), 'moeda')
    + '<h3 style="margin-top:16px">Expansão — candidatos por etapa</h3><div class="funil">'
    + Object.entries(d.funil_expansao).map(([etapa, n]) =>
        '<div><span>' + esc((ESTADO.etapas_expansao || {})[etapa] || etapa) + '</span><strong>' + n + '</strong></div>').join('')
    + '</div></div></div>'
    + '<div class="card"><h2>Ranking de lojas · ' + compBR(d.competencia) + '</h2><div class="rolagem"><table>'
    + '<tr><th>#</th><th>Loja</th><th>Matriz</th><th class="num">Faturamento</th><th>Meta do mês</th><th class="num">Ticket médio</th><th>Status</th></tr>'
    + d.ranking.map((r, i) => '<tr><td>' + (i+1) + '</td><td><strong>' + esc(r.nome) + '</strong>'
        + '<div class="sub">' + esc([r.cidade, r.uf].filter(Boolean).join('/')) + ' · ' + esc(r.tipo) + '</div></td>'
        + '<td>' + esc(r.matriz_nome || '—') + '</td>'
        + '<td class="num"><strong>' + brl(r.receita_bruta_cents) + '</strong></td>'
        + '<td>' + (r.meta_cents > 0
            ? '<div class="barra"><i style="width:' + Math.min(100, r.meta_pct || 0) + '%"></i></div>'
              + '<span class="sub">' + (r.meta_pct ?? 0).toLocaleString('pt-BR') + '% de ' + brl(r.meta_cents) + '</span>'
            : '<span class="sub">sem meta</span>') + '</td>'
        + '<td class="num">' + (r.ticket_medio_cents ? brl(r.ticket_medio_cents) : '—') + '</td>'
        + '<td>' + seloStatus(r.status) + '</td></tr>').join('')
    + '</table></div></div>'
    + (d.contratos_a_vencer.length
        ? '<div class="card"><h2>Contratos p/ renovar</h2>' + d.contratos_a_vencer.map(ct =>
            '<p style="margin:6px 0"><strong>' + esc(ct.unidade_nome) + '</strong> — vence '
            + dataBR(ct.fim) + ' (' + (ct.vence_em_dias < 0 ? 'vencido há ' + Math.abs(ct.vence_em_dias) + ' dias'
              : 'em ' + ct.vence_em_dias + ' dias') + ')</p>').join('') + '</div>' : '');
  ligarCompetencia();
  const series = [
    {nome:'Faturamento', cor:CORES[0], tipo:'barra', valores:d.serie_12_meses.map(m => m.faturamento_cents)},
    {nome:'Royalties', cor:CORES[1], tipo:'linha', valores:d.serie_12_meses.map(m => m.royalties_cents)},
    {nome:'Fundo', cor:CORES[2], tipo:'linha', valores:d.serie_12_meses.map(m => m.fundo_cents)},
    {nome:'Recebido', cor:CORES[3], tipo:'linha', valores:d.serie_12_meses.map(m => m.recebido_cents), visivel:false},
  ];
  const rotulos = d.serie_12_meses.map(m => compBR(m.competencia).slice(0,2) + '/' + m.competencia.slice(2,4));
  const canvas = document.getElementById('grafico-serie');
  const redesenhar = () => desenharGrafico(canvas, series, rotulos, 'moeda');
  document.getElementById('legenda-serie').innerHTML = legendaGrafico(series);
  ligarLegenda(document.getElementById('legenda-serie'), series, redesenhar);
  redesenhar();
  window.onresize = () => { if (ABA === 'dashboard') redesenhar(); };
}
const cardKpi = (rotulo, valor, sub) => '<div class="card"><div class="rotulo">' + esc(rotulo)
  + '</div><div class="kpi">' + esc(valor) + '</div><div class="sub">' + sub + '</div></div>';

// ---------- Unidades ----------
async function telaUnidades(el) {
  await carregarBase();
  const linha = u => '<tr><td><strong>' + esc(u.nome) + '</strong>'
    + (u.codigo ? ' <span class="sub">(' + esc(u.codigo) + ')</span>' : '')
    + '<div class="sub">' + esc([u.cidade, u.uf].filter(Boolean).join('/'))
    + (u.responsavel ? ' · ' + esc(u.responsavel) : '') + '</div></td>'
    + '<td>' + esc(u.tipo) + '</td><td>' + esc(u.franqueado_nome || '—') + '</td>'
    + '<td>' + esc(u.instalacao_nome || 'sem base ligada') + '</td>'
    + '<td class="num">' + (u.meta_mensal_cents ? brl(u.meta_mensal_cents) : '—') + '</td>'
    + '<td>' + seloStatus(u.status) + '</td>'
    + '<td class="num">' + (pode('unidades.editar')
        ? '<button class="btn sec mini" data-editar-unidade="' + u.id + '">Editar</button>' : '') + '</td></tr>';
  el.innerHTML = '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Matrizes e filiais</h2>'
    + '<div class="sub">Filiais agrupadas embaixo da matriz delas.</div></div>'
    + (pode('unidades.editar') ? '<div class="fixo"><button class="btn" id="nova-unidade">Nova unidade</button></div>' : '')
    + '</div>'
    + (cache.unidades.length ? cache.unidades.map(m =>
        '<div class="card"><h2>' + esc(m.nome) + ' <span class="sub">(' + esc(m.tipo) + ')</span></h2>'
        + '<div class="rolagem"><table><tr><th>Unidade</th><th>Tipo</th><th>Franqueado</th><th>Base ligada</th><th class="num">Meta mensal</th><th>Status</th><th></th></tr>'
        + linha(m) + (m.filiais || []).map(linha).join('') + '</table></div></div>').join('')
      : '<div class="card">Nenhuma unidade ainda.' + (pode('unidades.editar') ? ' Crie a primeira matriz.' : '') + '</div>');
  const nova = document.getElementById('nova-unidade');
  if (nova) nova.onclick = () => formUnidade(null);
  el.querySelectorAll('[data-editar-unidade]').forEach(b => b.onclick = () =>
    formUnidade(cache.unidades_lista.find(u => String(u.id) === b.dataset.editarUnidade)));
}
function formUnidade(u) {
  u = u || {};
  const matrizes = (cache.unidades_lista || []).filter(x => x.tipo === 'matriz' && String(x.id) !== String(u.id || ''));
  abrirModal(u.id ? 'Editar unidade' : 'Nova unidade', [
    {nome:'id', tipo:'oculto'}, {nome:'nome', rotulo:'Nome da unidade', obrigatorio:true},
    {nome:'tipo', rotulo:'Tipo', tipo:'select', opcoes:['matriz','filial','propria'].map(t =>
      '<option value="' + t + '"' + (u.tipo === t ? ' selected' : '') + '>'
      + ({matriz:'Matriz', filial:'Filial', propria:'Loja própria'}[t]) + '</option>').join('')},
    {nome:'matriz_id', rotulo:'Matriz (se for filial)', tipo:'select',
      opcoes:'<option value="">— nenhuma —</option>' + matrizes.map(m =>
        '<option value="' + m.id + '"' + (String(u.matriz_id) === String(m.id) ? ' selected' : '') + '>' + esc(m.nome) + '</option>').join('')},
    {nome:'franqueado_id', rotulo:'Franqueado', tipo:'select', opcoes:opcoesFranqueados(u.franqueado_id)},
    {nome:'installation_id', rotulo:'Base ligada (p/ coletar faturamento e tela na base)', tipo:'select',
      opcoes:'<option value="">— sem base —</option>' + (ESTADO.instalacoes || []).map(i =>
        '<option value="' + i.id + '"' + (String(u.installation_id) === String(i.id) ? ' selected' : '') + '>'
        + esc(i.name) + ' (' + esc(i.base_type || 'mapos') + ')</option>').join('')},
    {nome:'codigo', rotulo:'Código da loja'}, {nome:'cidade', rotulo:'Cidade'},
    {nome:'uf', rotulo:'UF'}, {nome:'endereco', rotulo:'Endereço'},
    {nome:'telefone', rotulo:'Telefone/WhatsApp'}, {nome:'email', rotulo:'E-mail', tipo:'email'},
    {nome:'responsavel', rotulo:'Responsável'},
    {nome:'status', rotulo:'Status', tipo:'select', opcoes:['ativa','implantacao','suspensa','encerrada'].map(s =>
      '<option value="' + s + '"' + (u.status === s ? ' selected' : '') + '>' + s + '</option>').join('')},
    {nome:'data_abertura', rotulo:'Data de abertura', tipo:'date'},
    {nome:'meta_mensal', rotulo:'Meta mensal de faturamento (R$)', placeholder:'50.000,00'},
    {nome:'observacoes', rotulo:'Observações', tipo:'textarea'},
  ], {...u, meta_mensal: dinheiroInput(u.meta_mensal_cents)},
  dados => agir('salvar_unidade', dados));
}

// ---------- Franqueados ----------
async function telaFranqueados(el) {
  await carregarBase();
  el.innerHTML = '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Franqueados</h2></div>'
    + (pode('franqueados.editar') ? '<div class="fixo"><button class="btn" id="novo-franqueado">Novo franqueado</button></div>' : '')
    + '</div><div class="card"><div class="rolagem"><table>'
    + '<tr><th>Nome</th><th>Documento</th><th>Contato</th><th class="num">Unidades</th><th>Status</th><th></th></tr>'
    + cache.franqueados.map(f => '<tr><td><strong>' + esc(f.nome) + '</strong>'
        + (f.socios ? '<div class="sub">Sócios: ' + esc(f.socios) + '</div>' : '') + '</td>'
        + '<td>' + esc(f.documento || '—') + '</td>'
        + '<td>' + esc(f.email || '') + '<div class="sub">' + esc(f.telefone || '') + '</div></td>'
        + '<td class="num">' + f.unidades + '</td><td>' + seloStatus(f.status) + '</td>'
        + '<td class="num">' + (pode('franqueados.editar')
            ? '<button class="btn sec mini" data-editar-franqueado="' + f.id + '">Editar</button>' : '') + '</td></tr>').join('')
    + '</table></div></div>';
  const novo = document.getElementById('novo-franqueado');
  if (novo) novo.onclick = () => formFranqueado(null);
  el.querySelectorAll('[data-editar-franqueado]').forEach(b => b.onclick = () =>
    formFranqueado(cache.franqueados.find(f => String(f.id) === b.dataset.editarFranqueado)));
}
function formFranqueado(f) {
  f = f || {};
  abrirModal(f.id ? 'Editar franqueado' : 'Novo franqueado', [
    {nome:'id', tipo:'oculto'}, {nome:'nome', rotulo:'Nome / razão social', obrigatorio:true},
    {nome:'documento', rotulo:'CPF/CNPJ'}, {nome:'email', rotulo:'E-mail', tipo:'email'},
    {nome:'telefone', rotulo:'Telefone/WhatsApp'}, {nome:'endereco', rotulo:'Endereço'},
    {nome:'socios', rotulo:'Sócios'}, 
    {nome:'status', rotulo:'Status', tipo:'select', opcoes:['ativo','prospecto','inativo'].map(s =>
      '<option value="' + s + '"' + (f.status === s ? ' selected' : '') + '>' + s + '</option>').join('')},
    {nome:'observacoes', rotulo:'Observações', tipo:'textarea'},
  ], f, dados => agir('salvar_franqueado', dados));
}

// ---------- Contratos ----------
async function telaContratos(el) {
  await carregarBase();
  const j = await api('contratos');
  cache.contratos = j.contratos;
  el.innerHTML = '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Contratos</h2>'
    + '<div class="sub">Vigência, taxa inicial, royalties, fundo e território de cada unidade.</div></div>'
    + (pode('contratos.editar') ? '<div class="fixo"><button class="btn" id="novo-contrato">Novo contrato</button></div>' : '')
    + '</div><div class="card"><div class="rolagem"><table>'
    + '<tr><th>Unidade</th><th>Franqueado</th><th>Vigência</th><th class="num">Taxa inicial</th>'
    + '<th class="num">Royalties</th><th class="num">Fundo</th><th>Território</th><th>Status</th><th></th></tr>'
    + j.contratos.map(c => '<tr><td><strong>' + esc(c.unidade_nome) + '</strong>'
        + (c.numero ? '<div class="sub">Contrato ' + esc(c.numero) + '</div>' : '') + '</td>'
        + '<td>' + esc(c.franqueado_nome || '—') + '</td>'
        + '<td>' + dataBR(c.inicio) + ' a ' + dataBR(c.fim)
        + (c.alerta ? '<div class="' + (c.alerta === 'vencido' ? 'neg' : '') + '"><strong>'
            + (c.alerta === 'vencido' ? 'Vencido' : 'Renovar em ' + c.vence_em_dias + ' dias') + '</strong></div>' : '')
        + (c.cof_entregue_em ? '<div class="sub">COF entregue ' + dataBR(c.cof_entregue_em) + '</div>' : '') + '</td>'
        + '<td class="num">' + brl(c.taxa_inicial_cents) + (c.taxa_parcelas > 1 ? '<div class="sub">' + c.taxa_parcelas + 'x</div>' : '') + '</td>'
        + '<td class="num">' + esc(c.royalties_pct) + (c.royalties_minimo_cents ? '<div class="sub">mín. ' + brl(c.royalties_minimo_cents) + '</div>' : '') + '</td>'
        + '<td class="num">' + esc(c.fundo_pct) + (c.fundo_minimo_cents ? '<div class="sub">mín. ' + brl(c.fundo_minimo_cents) + '</div>' : '') + '</td>'
        + '<td>' + esc(c.territorio || '—') + (Number(c.exclusividade) ? '<div class="sub">exclusivo</div>' : '') + '</td>'
        + '<td>' + seloStatus(c.status) + '</td>'
        + '<td class="num" style="white-space:nowrap">'
        + (pode('cobrancas.gerar') && c.taxa_inicial_cents > 0
            ? '<button class="btn sec mini" data-taxa="' + c.id + '">Gerar taxa</button> ' : '')
        + (pode('contratos.editar') ? '<button class="btn sec mini" data-editar-contrato="' + c.id + '">Editar</button>' : '')
        + '</td></tr>').join('')
    + '</table></div></div>';
  const novo = document.getElementById('novo-contrato');
  if (novo) novo.onclick = () => formContrato(null);
  el.querySelectorAll('[data-editar-contrato]').forEach(b => b.onclick = () =>
    formContrato(cache.contratos.find(c => String(c.id) === b.dataset.editarContrato)));
  el.querySelectorAll('[data-taxa]').forEach(b => b.onclick = () =>
    agir('gerar_taxa_inicial', {contrato_id:b.dataset.taxa}));
}
function formContrato(c) {
  c = c || {};
  const cfg = (ESTADO.rede || {}).config || {};
  abrirModal(c.id ? 'Editar contrato' : 'Novo contrato', [
    {nome:'id', tipo:'oculto'},
    {nome:'unidade_id', rotulo:'Unidade', tipo:'select', opcoes:opcoesUnidades(c.unidade_id)},
    {nome:'franqueado_id', rotulo:'Franqueado', tipo:'select', opcoes:opcoesFranqueados(c.franqueado_id)},
    {nome:'numero', rotulo:'Número do contrato'},
    {nome:'inicio', rotulo:'Início da vigência', tipo:'date'},
    {nome:'fim', rotulo:'Fim da vigência', tipo:'date'},
    {nome:'cof_entregue_em', rotulo:'COF entregue em', tipo:'date',
      ajuda:'Circular de Oferta de Franquia: a lei pede entrega 10 dias antes da assinatura.'},
    {nome:'assinado_em', rotulo:'Assinado em', tipo:'date'},
    {nome:'taxa_inicial', rotulo:'Taxa inicial (R$)', placeholder:'30.000,00'},
    {nome:'taxa_parcelas', rotulo:'Parcelas da taxa', tipo:'number', padrao:1},
    {nome:'royalties_pct', rotulo:'Royalties % sobre a receita bruta', placeholder:'5',
      padrao: pctInput(cfg.royalties_bp_padrao)},
    {nome:'royalties_minimo', rotulo:'Royalties mínimo mensal (R$)'},
    {nome:'fundo_pct', rotulo:'Fundo de propaganda %', placeholder:'2', padrao: pctInput(cfg.fundo_bp_padrao)},
    {nome:'fundo_minimo', rotulo:'Fundo mínimo mensal (R$)'},
    {nome:'territorio', rotulo:'Território'},
    {nome:'exclusividade', rotulo:'Território exclusivo', tipo:'check'},
    {nome:'dia_vencimento', rotulo:'Dia de vencimento (mês seguinte)', tipo:'number',
      padrao: cfg.dia_vencimento_padrao || 10},
    {nome:'multa_pct', rotulo:'Multa de atraso %', padrao:'2'},
    {nome:'juros_mes_pct', rotulo:'Juros de atraso % ao mês', padrao:'1'},
    {nome:'status', rotulo:'Status', tipo:'select',
      opcoes:['vigente','renovacao','minuta','encerrado','rescindido'].map(s =>
        '<option value="' + s + '"' + (c.status === s ? ' selected' : '') + '>' + s + '</option>').join('')},
    {nome:'observacoes', rotulo:'Observações', tipo:'textarea'},
  ], {...c, taxa_inicial: dinheiroInput(c.taxa_inicial_cents),
      royalties_pct: pctInput(c.royalties_bp), royalties_minimo: dinheiroInput(c.royalties_minimo_cents),
      fundo_pct: pctInput(c.fundo_bp), fundo_minimo: dinheiroInput(c.fundo_minimo_cents),
      multa_pct: c.multa_bp !== undefined ? pctInput(c.multa_bp) : '2',
      juros_mes_pct: c.juros_mes_bp !== undefined ? pctInput(c.juros_mes_bp) : '1'},
  dados => agir('salvar_contrato', dados));
}

// ---------- Faturamento ----------
async function telaFaturamento(el) {
  await carregarBase();
  const j = await api('faturamentos?competencia=' + COMPETENCIA);
  el.innerHTML = seletorCompetencia()
    + '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Faturamento das lojas · ' + compBR(COMPETENCIA) + '</h2>'
    + '<div class="sub">Declare manualmente ou colete da base ligada à unidade. É a base dos royalties e do fundo.</div></div>'
    + (pode('faturamento.declarar') ? '<div class="fixo"><button class="btn" id="declarar">Declarar faturamento</button></div>' : '')
    + '</div><div class="card"><div class="rolagem"><table>'
    + '<tr><th>Loja</th><th>Matriz</th><th class="num">Receita bruta</th><th class="num">Vendas/OS</th>'
    + '<th>Origem</th><th>Status</th><th></th></tr>'
    + (j.faturamentos.length ? j.faturamentos.map(f => '<tr><td><strong>' + esc(f.unidade_nome) + '</strong></td>'
        + '<td>' + esc(f.matriz_nome || '—') + '</td>'
        + '<td class="num"><strong>' + brl(f.receita_bruta_cents) + '</strong></td>'
        + '<td class="num">' + f.vendas_qtd + ' / ' + f.os_qtd + '</td>'
        + '<td>' + esc(f.origem) + '</td><td>' + seloStatus(f.status) + '</td>'
        + '<td class="num">' + (pode('faturamento.declarar')
            ? '<button class="btn sec mini" data-coletar="' + f.unidade_id + '">Coletar da base</button>' : '') + '</td></tr>').join('')
      : '<tr><td colspan="7" class="sub">Nada declarado neste mês ainda.</td></tr>')
    + '</table></div></div>'
    + (pode('metas.editar') ? '<div class="card"><h2>Meta do mês por loja</h2>'
        + '<form id="form-meta"><div class="linha"><div class="campo"><label>Unidade</label>'
        + '<select name="unidade_id">' + opcoesUnidades() + '</select></div>'
        + '<div class="campo"><label>Meta (R$)</label><input name="meta" placeholder="50.000,00" required></div>'
        + '<div class="fixo"><button class="btn sec">Salvar meta</button></div></div></form></div>' : '');
  ligarCompetencia();
  const dec = document.getElementById('declarar');
  if (dec) dec.onclick = () => abrirModal('Declarar faturamento · ' + compBR(COMPETENCIA), [
    {nome:'unidade_id', rotulo:'Unidade', tipo:'select', opcoes:opcoesUnidades()},
    {nome:'receita_bruta', rotulo:'Receita bruta do mês (R$)', placeholder:'85.400,00', obrigatorio:true},
    {nome:'receita_liquida', rotulo:'Receita líquida (R$, opcional)'},
    {nome:'vendas_qtd', rotulo:'Quantidade de vendas', tipo:'number'},
    {nome:'os_qtd', rotulo:'Quantidade de OS', tipo:'number'},
    {nome:'observacoes', rotulo:'Observações', tipo:'textarea'},
  ], {}, dados => agir('declarar_faturamento', {...dados, competencia:COMPETENCIA}));
  el.querySelectorAll('[data-coletar]').forEach(b => b.onclick = () =>
    agir('coletar_faturamento', {unidade_id:b.dataset.coletar, competencia:COMPETENCIA}));
  const fm = document.getElementById('form-meta');
  if (fm) fm.onsubmit = ev => { ev.preventDefault();
    agir('salvar_meta', {...Object.fromEntries(new FormData(fm)), competencia:COMPETENCIA}); };
}

// ---------- Royalties e fundo ----------
async function telaCobrancas(el) {
  await carregarBase();
  const j = await api('cobrancas?competencia=' + COMPETENCIA);
  cache.cobrancas = j.cobrancas;
  const total = j.cobrancas.reduce((s, c) => s + Number(c.total_devido_cents || 0), 0);
  el.innerHTML = seletorCompetencia()
    + '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Royalties e fundo · ' + compBR(COMPETENCIA) + '</h2>'
    + '<div class="sub">Saldo devido no mês: <strong>' + brl(total) + '</strong></div></div>'
    + (pode('cobrancas.gerar') ? '<div class="fixo"><button class="btn" id="gerar">Gerar cobranças do mês</button> '
        + '<button class="btn sec" id="avulsa">Cobrança avulsa</button></div>' : '')
    + '</div><div class="card"><div class="rolagem"><table>'
    + '<tr><th>Loja</th><th>Tipo</th><th>Descrição</th><th class="num">Valor</th><th class="num">Pago</th>'
    + '<th class="num">Devido</th><th>Vencimento</th><th>Status</th><th></th></tr>'
    + (j.cobrancas.length ? j.cobrancas.map(c => '<tr><td><strong>' + esc(c.unidade_nome) + '</strong>'
        + (c.matriz_nome ? '<div class="sub">filial de ' + esc(c.matriz_nome) + '</div>' : '') + '</td>'
        + '<td>' + esc(c.tipo) + '</td><td>' + esc(c.descricao)
        + (c.dias_atraso > 0 ? '<div class="neg">' + c.dias_atraso + ' dias de atraso · multa '
            + brl(c.multa_cents) + ' + juros ' + brl(c.juros_cents) + '</div>' : '') + '</td>'
        + '<td class="num">' + brl(c.valor_cents) + '</td>'
        + '<td class="num">' + brl(c.pago_cents) + '</td>'
        + '<td class="num"><strong>' + brl(c.total_devido_cents) + '</strong></td>'
        + '<td>' + dataBR(c.vencimento) + '</td><td>' + seloStatus(c.status_efetivo) + '</td>'
        + '<td class="num" style="white-space:nowrap">'
        + (pode('cobrancas.baixar') && ['aberta','parcial','vencida'].includes(c.status_efetivo)
            ? '<button class="btn mini" data-baixar="' + c.id + '">Receber</button> ' : '')
        + (pode('cobrancas.gerar') && ['aberta','parcial','vencida'].includes(c.status_efetivo)
            ? '<button class="btn sec mini" data-renegociar="' + c.id + '">Renegociar</button> ' : '')
        + (pode('cobrancas.estornar') && Number(c.pago_cents) === 0 && c.status_efetivo !== 'cancelada'
            ? '<button class="btn sec mini" data-cancelar="' + c.id + '">Cancelar</button>' : '')
        + '</td></tr>').join('')
      : '<tr><td colspan="9" class="sub">Nenhuma cobrança neste mês. Declare o faturamento e gere as cobranças.</td></tr>')
    + '</table></div></div>'
    + '<div class="card"><h2>Recebimentos recentes</h2><div class="rolagem"><table>'
    + '<tr><th>Data</th><th>Loja</th><th>Cobrança</th><th class="num">Valor</th><th>Forma</th><th>Status</th><th></th></tr>'
    + j.pagamentos.slice(0, 30).map(p => '<tr><td>' + dataBR(p.pago_em) + '</td>'
        + '<td>' + esc(p.unidade_nome) + '</td><td>' + esc(p.cobranca_descricao) + '</td>'
        + '<td class="num">' + brl(p.valor_cents) + '</td><td>' + esc(p.forma) + '</td>'
        + '<td>' + seloStatus(p.status) + '</td>'
        + '<td class="num">' + (pode('cobrancas.estornar') && p.status === 'confirmado'
            ? '<button class="btn sec mini" data-estornar="' + p.id + '">Estornar</button>' : '') + '</td></tr>').join('')
    + '</table></div></div>';
  ligarCompetencia();
  const gerar = document.getElementById('gerar');
  if (gerar) gerar.onclick = () => agir('gerar_cobrancas', {competencia:COMPETENCIA});
  const avulsa = document.getElementById('avulsa');
  if (avulsa) avulsa.onclick = () => abrirModal('Cobrança avulsa', [
    {nome:'unidade_id', rotulo:'Unidade', tipo:'select', opcoes:opcoesUnidades()},
    {nome:'tipo', rotulo:'Tipo', tipo:'select', opcoes:['multa','treinamento','material','outro'].map(t =>
      '<option value="' + t + '">' + t + '</option>').join('')},
    {nome:'descricao', rotulo:'Descrição', obrigatorio:true},
    {nome:'valor', rotulo:'Valor (R$)', obrigatorio:true},
    {nome:'vencimento', rotulo:'Vencimento', tipo:'date', obrigatorio:true},
  ], {}, dados => agir('cobranca_avulsa', dados));
  el.querySelectorAll('[data-baixar]').forEach(b => b.onclick = () => {
    const c = cache.cobrancas.find(x => String(x.id) === b.dataset.baixar);
    abrirModal('Receber — ' + c.unidade_nome, [
      {nome:'valor', rotulo:'Valor recebido (R$)', padrao: dinheiroInput(c.total_devido_cents),
        ajuda:'Devido: ' + brl(c.total_devido_cents) + '. Pode receber parcial.'},
      {nome:'forma', rotulo:'Forma', tipo:'select',
        opcoes:['Pix','Boleto','Transferência','Cartão','Dinheiro'].map(f => '<option>' + f + '</option>').join('')},
      {nome:'pago_em', rotulo:'Data do recebimento', tipo:'date', padrao:new Date().toISOString().slice(0,10)},
      {nome:'comprovante', rotulo:'Comprovante (referência/link)'},
      {nome:'observacoes', rotulo:'Observações', tipo:'textarea'},
    ], {}, dados => agir('baixar_cobranca', {...dados, cobranca_id:c.id}));
  });
  el.querySelectorAll('[data-renegociar]').forEach(b => b.onclick = () =>
    abrirModal('Renegociar cobrança', [
      {nome:'parcelas', rotulo:'Parcelas', tipo:'number', padrao:3},
      {nome:'primeiro_vencimento', rotulo:'Primeiro vencimento', tipo:'date'},
    ], {}, dados => agir('renegociar_cobranca', {...dados, cobranca_id:b.dataset.renegociar})));
  el.querySelectorAll('[data-cancelar]').forEach(b => b.onclick = () => {
    if (confirm('Cancelar esta cobrança?')) agir('cancelar_cobranca', {cobranca_id:b.dataset.cancelar});
  });
  el.querySelectorAll('[data-estornar]').forEach(b => b.onclick = () => {
    if (confirm('Estornar este recebimento? O saldo volta p/ a cobrança.'))
      agir('estornar_pagamento', {pagamento_id:b.dataset.estornar});
  });
}

// ---------- Padrões e visitas ----------
async function telaAuditoria(el) {
  await carregarBase();
  const j = await api('visitas');
  cache.visitas = j.visitas; cache.checklist = j.checklist;
  el.innerHTML = '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Padrões e visitas</h2>'
    + '<div class="sub">Checklist da rede, nota da loja e plano de ação.</div></div>'
    + (pode('auditoria.editar') ? '<div class="fixo"><button class="btn" id="nova-visita">Registrar visita</button> '
        + '<button class="btn sec" id="novo-item">Item do checklist</button></div>' : '')
    + '</div>'
    + '<div class="card"><h2>Checklist de padrões</h2>'
    + (j.checklist.length ? j.checklist.map(i => '<p style="margin:6px 0"><strong>' + esc(i.categoria)
        + '</strong> · ' + esc(i.item) + ' <span class="sub">(peso ' + i.peso
        + (Number(i.obrigatorio) ? ', obrigatório' : '') + ')</span></p>').join('')
      : '<p class="sub">Sem itens.</p>') + '</div>'
    + j.visitas.map(v => '<div class="card"><h2>' + esc(v.unidade_nome) + ' — nota ' + v.nota + '/100 '
        + seloStatus(v.status) + '</h2><p class="sub">' + esc(v.tipo) + ' em ' + dataBR(v.data_visita)
        + (v.auditor_nome ? ' por ' + esc(v.auditor_nome) : '') + '</p>'
        + (v.resumo ? '<p>' + esc(v.resumo) + '</p>' : '')
        + (v.plano_acao ? '<p><strong>Plano de ação</strong> (até ' + dataBR(v.plano_prazo) + '): ' + esc(v.plano_acao) + '</p>' : '')
        + '<details><summary>Itens conferidos (' + (v.itens || []).length + ')</summary>'
        + (v.itens || []).map(i => '<p style="margin:6px 0">'
            + (i.resultado === 'conforme' ? '✅' : i.resultado === 'na' ? '➖' : '❌')
            + ' <strong>' + esc(i.categoria) + '</strong> · ' + esc(i.item)
            + (i.observacoes ? '<span class="sub"> — ' + esc(i.observacoes) + '</span>' : '') + '</p>').join('')
        + '</details></div>').join('');
  const nv = document.getElementById('nova-visita');
  if (nv) nv.onclick = formVisita;
  const ni = document.getElementById('novo-item');
  if (ni) ni.onclick = () => abrirModal('Item do checklist', [
    {nome:'categoria', rotulo:'Categoria', placeholder:'Atendimento'},
    {nome:'item', rotulo:'Item conferido', obrigatorio:true},
    {nome:'peso', rotulo:'Peso na nota', tipo:'number', padrao:1},
    {nome:'obrigatorio', rotulo:'Obrigatório', tipo:'check'},
  ], {}, dados => agir('salvar_checklist_item', dados));
}
function formVisita() {
  const itensHtml = (cache.checklist || []).map(i =>
    '<div class="campo"><label>' + esc(i.categoria) + ' · ' + esc(i.item) + '</label>'
    + '<select data-checklist="' + i.id + '"><option value="conforme">Conforme</option>'
    + '<option value="nao_conforme">Não conforme</option><option value="na">Não se aplica</option></select></div>').join('');
  abrirModal('Registrar visita', [
    {nome:'unidade_id', rotulo:'Unidade', tipo:'select', opcoes:opcoesUnidades()},
    {nome:'tipo', rotulo:'Tipo', tipo:'select',
      opcoes:[['auditoria','Auditoria'],['visita','Visita'],['cliente_misterioso','Cliente misterioso'],['implantacao','Implantação']]
        .map(([v,l]) => '<option value="' + v + '">' + l + '</option>').join('')},
    {nome:'data_visita', rotulo:'Data', tipo:'date', padrao:new Date().toISOString().slice(0,10)},
    {nome:'status', rotulo:'Status', tipo:'select',
      opcoes:['realizada','agendada','cancelada'].map(s => '<option>' + s + '</option>').join('')},
    {nome:'resumo', rotulo:'Resumo', tipo:'textarea'},
    {nome:'plano_acao', rotulo:'Plano de ação', tipo:'textarea'},
    {nome:'plano_prazo', rotulo:'Prazo do plano', tipo:'date'},
  ], {}, async dados => {
    dados.itens = [...document.querySelectorAll('[data-checklist]')].map(s =>
      ({checklist_item_id:s.dataset.checklist, resultado:s.value}));
    await agir('registrar_visita', dados);
  });
  const form = document.getElementById('form-modal');
  const bloco = document.createElement('div');
  bloco.innerHTML = '<h3>Checklist</h3>' + itensHtml;
  form.insertBefore(bloco, form.lastElementChild);
}

// ---------- Treinamento ----------
async function telaTreinamento(el) {
  await carregarBase();
  const j = await api('treinamentos');
  cache.treinamentos = j.treinamentos;
  el.innerHTML = '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Treinamento</h2></div>'
    + (pode('treinamento.editar') ? '<div class="fixo"><button class="btn" id="novo-treinamento">Novo treinamento</button></div>' : '')
    + '</div>'
    + (j.treinamentos.length ? j.treinamentos.map(t => '<div class="card"><h2>' + esc(t.titulo)
        + (Number(t.obrigatorio) ? ' <span class="selo warn">obrigatório</span>' : '') + '</h2>'
        + '<p class="sub">Público: ' + esc(t.publico) + (t.carga_horas ? ' · ' + t.carga_horas + 'h' : '')
        + (t.prazo ? ' · prazo ' + dataBR(t.prazo) : '') + ' · ' + t.concluidos + ' concluído(s), '
        + t.pendentes + ' pendente(s)</p>'
        + (t.descricao ? '<p>' + esc(t.descricao) + '</p>' : '')
        + (t.material_url ? '<p><a href="' + esc(t.material_url) + '" target="_blank" rel="noopener">Material do treinamento</a></p>' : '')
        + '<div class="linha"><div class="fixo"><button class="btn sec mini" data-concluir="' + t.id + '">Registrar conclusão</button></div>'
        + (pode('treinamento.editar') ? '<div class="fixo"><button class="btn sec mini" data-editar-treinamento="' + t.id + '">Editar</button></div>' : '')
        + '</div>'
        + ((t.conclusoes || []).length ? '<details style="margin-top:10px"><summary>Participantes</summary>'
            + t.conclusoes.map(c => '<p style="margin:6px 0">' + esc(c.nome || c.usuario_nome || '')
                + (c.unidade_nome ? ' (' + esc(c.unidade_nome) + ')' : '') + ' — ' + seloStatus(c.status)
                + (c.nota ? ' · nota ' + c.nota : '') + '</p>').join('') + '</details>' : '')
        + '</div>').join('')
      : '<div class="card">Nenhum treinamento ainda.</div>');
  const novo = document.getElementById('novo-treinamento');
  if (novo) novo.onclick = () => formTreinamento(null);
  el.querySelectorAll('[data-editar-treinamento]').forEach(b => b.onclick = () =>
    formTreinamento(cache.treinamentos.find(t => String(t.id) === b.dataset.editarTreinamento)));
  el.querySelectorAll('[data-concluir]').forEach(b => b.onclick = () =>
    abrirModal('Registrar conclusão', [
      {nome:'nome', rotulo:'Nome da pessoa', padrao:ESTADO.usuario.nome},
      {nome:'unidade_id', rotulo:'Unidade', tipo:'select', opcoes:'<option value="">—</option>' + opcoesUnidades()},
      {nome:'status', rotulo:'Status', tipo:'select',
        opcoes:['concluido','em_andamento','inscrito','reprovado'].map(s => '<option>' + s + '</option>').join('')},
      {nome:'nota', rotulo:'Nota (0–100)', tipo:'number'},
    ], {}, dados => agir('registrar_conclusao', {...dados, treinamento_id:b.dataset.concluir})));
}
function formTreinamento(t) {
  t = t || {};
  abrirModal(t.id ? 'Editar treinamento' : 'Novo treinamento', [
    {nome:'id', tipo:'oculto'}, {nome:'titulo', rotulo:'Título', obrigatorio:true},
    {nome:'descricao', rotulo:'Descrição', tipo:'textarea'},
    {nome:'publico', rotulo:'Público', tipo:'select',
      opcoes:['todos','franqueados','gerentes','equipe','matrizes'].map(p =>
        '<option value="' + p + '"' + (t.publico === p ? ' selected' : '') + '>' + p + '</option>').join('')},
    {nome:'carga_horas', rotulo:'Carga horária (h)', tipo:'number'},
    {nome:'obrigatorio', rotulo:'Obrigatório', tipo:'check'},
    {nome:'prazo', rotulo:'Prazo', tipo:'date'},
    {nome:'material_url', rotulo:'Link do material'},
  ], t, dados => agir('salvar_treinamento', dados));
}

// ---------- Comunicados ----------
async function telaComunicados(el) {
  await carregarBase();
  const j = await api('comunicados');
  cache.comunicados = j.comunicados;
  el.innerHTML = '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Comunicados</h2></div>'
    + (pode('comunicados.editar') ? '<div class="fixo"><button class="btn" id="novo-comunicado">Novo comunicado</button></div>' : '')
    + '</div>'
    + (j.comunicados.length ? j.comunicados.map(c => '<div class="card"><h2>'
        + (Number(c.fixado) ? '📌 ' : '') + esc(c.titulo)
        + (Number(c.lido) ? '' : ' <span class="selo warn">novo</span>') + '</h2>'
        + '<p class="sub">' + esc(c.publico) + (c.unidade_nome ? ' · ' + esc(c.unidade_nome) : '')
        + (c.autor_nome ? ' · por ' + esc(c.autor_nome) : '') + ' · ' + dataBR(c.publicado_at) + '</p>'
        + '<p style="white-space:pre-wrap">' + esc(c.corpo) + '</p>'
        + (Number(c.lido) ? '' : '<button class="btn sec mini" data-lido="' + c.id + '">Marcar como lido</button>')
        + '</div>').join('')
      : '<div class="card">Nenhum comunicado.</div>');
  const novo = document.getElementById('novo-comunicado');
  if (novo) novo.onclick = () => abrirModal('Novo comunicado', [
    {nome:'titulo', rotulo:'Título', obrigatorio:true},
    {nome:'corpo', rotulo:'Mensagem', tipo:'textarea'},
    {nome:'publico', rotulo:'Para quem', tipo:'select',
      opcoes:[['todos','Toda a rede'],['franqueados','Franqueados'],['matrizes','Matrizes'],['equipe','Equipe da franqueadora'],['unidade','Uma unidade']]
        .map(([v,l]) => '<option value="' + v + '">' + l + '</option>').join('')},
    {nome:'unidade_id', rotulo:'Unidade (se for p/ uma só)', tipo:'select',
      opcoes:'<option value="">—</option>' + opcoesUnidades()},
    {nome:'fixado', rotulo:'Fixar no topo', tipo:'check'},
    {nome:'expira_em', rotulo:'Expira em', tipo:'date'},
  ], {}, dados => agir('salvar_comunicado', dados));
  el.querySelectorAll('[data-lido]').forEach(b => b.onclick = () =>
    agir('comunicado_lido', {comunicado_id:b.dataset.lido}));
}

// ---------- Expansão ----------
async function telaExpansao(el) {
  const j = await api('candidatos');
  cache.candidatos = j.candidatos;
  const etapas = ESTADO.etapas_expansao || {};
  el.innerHTML = '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Expansão — novas unidades</h2>'
    + '<div class="sub">Funil de candidatos, da primeira conversa à abertura.</div></div>'
    + (pode('expansao.editar') ? '<div class="fixo"><button class="btn" id="novo-candidato">Novo candidato</button></div>' : '')
    + '</div>'
    + Object.entries(etapas).map(([etapa, label]) => {
        const lista = j.candidatos.filter(c => c.etapa === etapa);
        if (!lista.length) return '';
        return '<div class="card"><h2>' + esc(label) + ' (' + lista.length + ')</h2>'
          + lista.map(c => '<p style="margin:8px 0"><strong>' + esc(c.nome) + '</strong>'
              + (c.cidade_interesse ? ' · ' + esc(c.cidade_interesse) + (c.uf ? '/' + esc(c.uf) : '') : '')
              + (c.capital_cents ? ' · capital ' + brl(c.capital_cents) : '')
              + '<div class="sub">' + esc([c.email, c.telefone].filter(Boolean).join(' · '))
              + (c.proxima_acao ? ' · Próxima ação: ' + esc(c.proxima_acao)
                  + (c.proxima_acao_em ? ' (' + dataBR(c.proxima_acao_em) + ')' : '') : '')
              + (c.responsavel_nome ? ' · resp. ' + esc(c.responsavel_nome) : '') + '</div>'
              + (pode('expansao.editar') ? '<button class="btn sec mini" data-editar-candidato="' + c.id + '">Editar / mover etapa</button>' : '')
              + '</p>').join('') + '</div>';
      }).join('');
  const novo = document.getElementById('novo-candidato');
  if (novo) novo.onclick = () => formCandidato(null);
  el.querySelectorAll('[data-editar-candidato]').forEach(b => b.onclick = () =>
    formCandidato(cache.candidatos.find(c => String(c.id) === b.dataset.editarCandidato)));
}
function formCandidato(c) {
  c = c || {};
  abrirModal(c.id ? 'Candidato' : 'Novo candidato', [
    {nome:'id', tipo:'oculto'}, {nome:'nome', rotulo:'Nome', obrigatorio:true},
    {nome:'email', rotulo:'E-mail', tipo:'email'}, {nome:'telefone', rotulo:'Telefone/WhatsApp'},
    {nome:'cidade_interesse', rotulo:'Cidade de interesse'}, {nome:'uf', rotulo:'UF'},
    {nome:'capital', rotulo:'Capital disponível (R$)'},
    {nome:'etapa', rotulo:'Etapa', tipo:'select',
      opcoes:Object.entries(ESTADO.etapas_expansao || {}).map(([v,l]) =>
        '<option value="' + v + '"' + (c.etapa === v ? ' selected' : '') + '>' + esc(l) + '</option>').join('')},
    {nome:'origem', rotulo:'Origem', placeholder:'Site, feira, indicação…'},
    {nome:'proxima_acao', rotulo:'Próxima ação'},
    {nome:'proxima_acao_em', rotulo:'Data da próxima ação', tipo:'date'},
    {nome:'observacoes', rotulo:'Observações', tipo:'textarea'},
  ], {...c, capital: dinheiroInput(c.capital_cents)},
  dados => agir('salvar_candidato', dados));
}

// ---------- Usuários ----------
async function telaUsuarios(el) {
  await carregarBase();
  const j = await api('usuarios');
  cache.usuarios = j.usuarios;
  el.innerHTML = '<div class="linha" style="margin-bottom:12px"><div><h2 style="margin:0">Usuários da franquia</h2>'
    + '<div class="sub">Login próprio da franquia, separado do Painel e do MapOS. Franqueado só vê as unidades dele.</div></div>'
    + '<div class="fixo"><button class="btn" id="novo-usuario">Novo usuário</button></div></div>'
    + '<div class="card"><div class="rolagem"><table>'
    + '<tr><th>Nome</th><th>E-mail (login)</th><th>Papel</th><th>Ligado a</th><th>Último acesso</th><th>Status</th><th></th></tr>'
    + j.usuarios.map(u => '<tr><td><strong>' + esc(u.nome) + '</strong></td><td>' + esc(u.email) + '</td>'
        + '<td>' + esc(u.papel_label) + '</td>'
        + '<td>' + esc(u.franqueado_nome || u.unidade_nome || 'rede toda') + '</td>'
        + '<td>' + dataBR(u.ultimo_login_at) + '</td>'
        + '<td>' + seloStatus(Number(u.ativo) ? 'ativa' : 'encerrada') + '</td>'
        + '<td class="num"><button class="btn sec mini" data-editar-usuario="' + u.id + '">Editar</button></td></tr>').join('')
    + '</table></div></div>';
  document.getElementById('novo-usuario').onclick = () => formUsuario(null);
  el.querySelectorAll('[data-editar-usuario]').forEach(b => b.onclick = () =>
    formUsuario(cache.usuarios.find(u => String(u.id) === b.dataset.editarUsuario)));
}
function formUsuario(u) {
  u = u || {};
  abrirModal(u.id ? 'Editar usuário' : 'Novo usuário', [
    {nome:'id', tipo:'oculto'}, {nome:'nome', rotulo:'Nome', obrigatorio:true},
    {nome:'email', rotulo:'E-mail (é o login)', tipo:'email', obrigatorio:true},
    {nome:'senha', rotulo:u.id ? 'Nova senha (vazio mantém)' : 'Senha inicial', tipo:'password',
      ajuda:'10+ caracteres, letras e números. A pessoa troca no primeiro acesso.'},
    {nome:'papel', rotulo:'Papel', tipo:'select',
      opcoes:Object.entries(ESTADO.papeis || {}).map(([v,l]) =>
        '<option value="' + v + '"' + (u.papel === v ? ' selected' : '') + '>' + esc(l) + '</option>').join('')},
    {nome:'franqueado_id', rotulo:'Franqueado ligado (papel franqueado)', tipo:'select',
      opcoes:opcoesFranqueados(u.franqueado_id)},
    {nome:'unidade_id', rotulo:'Unidade ligada (prende o acesso a ela)', tipo:'select',
      opcoes:'<option value="">— rede toda —</option>' + opcoesUnidades(u.unidade_id)},
    {nome:'ativo', rotulo:'Ativo', tipo:'check', padrao:1},
  ], {...u, ativo: u.id ? u.ativo : 1}, dados => agir('salvar_usuario', dados));
}

// ---------- Relatórios ----------
async function telaRelatorios(el) {
  const j = await api('relatorios?competencia=' + COMPETENCIA);
  const r = j.relatorios;
  el.innerHTML = seletorCompetencia()
    + '<div class="card"><h2>Relatórios · ' + compBR(r.competencia) + '</h2>'
    + '<p class="sub">Faturamento ' + brl(r.resumo.faturamento_cents)
    + ' · Royalties ' + brl(r.resumo.royalties_cents)
    + ' · Fundo ' + brl(r.resumo.fundo_cents)
    + ' · Vencido ' + brl(r.resumo.vencido_cents) + '</p>'
    + (pode('relatorios.exportar') ? '<div class="linha">'
        + ['ranking','faturamento','cobrancas'].map(t =>
            '<div class="fixo"><a class="btn sec" href="franquia.php?api=1&acao=exportar&tipo=' + t
            + '&competencia=' + COMPETENCIA + '">Exportar ' + t + ' (CSV)</a></div>').join('')
        + '</div>' : '')
    + '</div>'
    + '<div class="grade2"><div class="card"><h2>Cobranças por tipo</h2>'
    + (r.cobrancas_por_tipo.length ? '<table><tr><th>Tipo</th><th class="num">Qtd</th><th class="num">Valor</th><th class="num">Pago</th><th class="num">Saldo</th></tr>'
        + r.cobrancas_por_tipo.map(t => '<tr><td>' + esc(t.tipo) + '</td><td class="num">' + t.qtd
            + '</td><td class="num">' + brl(t.valor_cents) + '</td><td class="num">' + brl(t.pago_cents)
            + '</td><td class="num">' + brl(t.saldo_cents) + '</td></tr>').join('') + '</table>'
      : '<p class="sub">Sem cobranças no mês.</p>') + '</div>'
    + '<div class="card"><h2>Últimos 12 meses</h2><canvas class="grafico" id="grafico-rel"></canvas></div></div>';
  ligarCompetencia();
  const series = [
    {nome:'Faturamento', cor:CORES[0], tipo:'barra', valores:r.serie_12_meses.map(m => m.faturamento_cents)},
    {nome:'Recebido', cor:CORES[3], tipo:'linha', valores:r.serie_12_meses.map(m => m.recebido_cents)},
  ];
  desenharGrafico(document.getElementById('grafico-rel'), series,
    r.serie_12_meses.map(m => compBR(m.competencia).slice(0,2) + '/' + m.competencia.slice(2,4)), 'moeda');
}

// ---------- Configurações ----------
async function telaConfig(el) {
  const rede = ESTADO.rede || {}, cfg = rede.config || {};
  let auditoriaHtml = '';
  if (ESTADO.usuario.papel === 'admin') {
    try {
      const j = await api('auditoria');
      auditoriaHtml = '<div class="card"><h2>Auditoria da franquia</h2><div class="rolagem"><table>'
        + '<tr><th>Quando</th><th>Quem</th><th>Ação</th><th>Detalhe</th></tr>'
        + j.auditoria.slice(0, 50).map(a => '<tr><td>' + esc(String(a.created_at).slice(0,16)) + '</td>'
            + '<td>' + esc(a.usuario_nome) + '</td><td>' + esc(a.acao) + '</td>'
            + '<td>' + esc(a.detalhe) + '</td></tr>').join('') + '</table></div></div>';
    } catch (e) {}
  }
  el.innerHTML = (pode('rede.editar')
    ? '<div class="card"><h2>Rede (franqueadora)</h2><form id="form-config-rede">'
      + '<div class="linha"><div class="campo"><label>Nome</label><input name="nome" value="' + esc(rede.nome) + '"></div>'
      + '<div class="campo"><label>Documento</label><input name="documento" value="' + esc(rede.documento) + '"></div>'
      + '<div class="campo"><label>Cor</label><input name="cor" type="color" value="' + esc(rede.cor || '#1b5e3f') + '"></div></div>'
      + '<div class="linha"><div class="campo"><label>E-mail</label><input name="email" value="' + esc(rede.email) + '"></div>'
      + '<div class="campo"><label>Telefone</label><input name="telefone" value="' + esc(rede.telefone) + '"></div>'
      + '<div class="campo"><label>Cidade/UF</label><input name="cidade" value="' + esc(rede.cidade) + '"></div>'
      + '<div class="campo"><label>UF</label><input name="uf" maxlength="2" value="' + esc(rede.uf) + '"></div></div>'
      + '<div class="linha"><div class="campo"><label>Royalties padrão %</label><input name="royalties_pct" value="' + pctInput(cfg.royalties_bp_padrao) + '"></div>'
      + '<div class="campo"><label>Fundo padrão %</label><input name="fundo_pct" value="' + pctInput(cfg.fundo_bp_padrao) + '"></div>'
      + '<div class="campo"><label>Dia de vencimento</label><input name="dia_vencimento_padrao" type="number" min="1" max="28" value="' + (cfg.dia_vencimento_padrao || 10) + '"></div>'
      + '<div class="campo"><label>Multa atraso %</label><input name="multa_pct" value="' + pctInput(cfg.multa_bp ?? 200) + '"></div>'
      + '<div class="campo"><label>Juros atraso %/mês</label><input name="juros_mes_pct" value="' + pctInput(cfg.juros_mes_bp ?? 100) + '"></div></div>'
      + '<div class="linha"><div class="campo"><label>Chave Pix p/ cobrança</label><input name="pix_chave" value="' + esc(cfg.pix_chave || '') + '"></div>'
      + '<div class="campo"><label>E-mail de cobrança</label><input name="email_cobranca" value="' + esc(cfg.email_cobranca || '') + '"></div></div>'
      + '<button class="btn">Salvar rede</button></form>'
      + '<p class="sub" style="margin-top:12px">Endereço da franquia: <code>' + esc(location.origin + location.pathname)
      + '?rede=' + esc(rede.slug) + '</code></p>'
      + (rede.base_registrada
          ? '<p class="sub">Módulo base Franquia registrado no Painel'
            + (rede.installation_id ? ' (base #' + rede.installation_id + ')' : '')
            + '. <button class="btn sec mini" id="btn-registrar-base">Atualizar registro</button></p>'
          : '<p class="sub">Registro como módulo base aguardando o Core (baseIntegrationPlugins).</p>')
      + '</div>' : '')
    + '<div class="card"><h2>Minha senha</h2><form id="form-minha-senha">'
    + '<div class="linha"><div class="campo"><label>Senha atual</label><input name="senha_atual" type="password" required></div>'
    + '<div class="campo"><label>Nova senha (10+ caracteres, letras e números)</label><input name="senha_nova" type="password" required></div>'
    + '<div class="fixo"><button class="btn sec">Trocar senha</button></div></div></form></div>'
    + auditoriaHtml;
  const fr = document.getElementById('form-config-rede');
  if (fr) fr.onsubmit = async ev => { ev.preventDefault();
    await agir('salvar_rede', Object.fromEntries(new FormData(fr)), false);
    const est = await api('estado'); ESTADO = est; CSRF = est.csrf || CSRF; mostrarShell(); mostrarAba('config'); };
  const rb = document.getElementById('btn-registrar-base');
  if (rb) rb.onclick = () => agir('registrar_base', {});
  document.getElementById('form-minha-senha').onsubmit = ev => { ev.preventDefault();
    agir('trocar_senha', Object.fromEntries(new FormData(ev.target)), false); };
}
iniciar();

</script>
</body>
</html>
