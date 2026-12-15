<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$standalone = !empty($standalone);
// Caixa fechado já no servidor (v1.6.15): sem turno aberto, a tela
// nasce só com as opções de caixa fechado (abrir, configurações
// locais no app local, sair) — operação nem pisca antes do JS.
// Turno local offline (só neste aparelho) o JS revela ao carregar.
$turnoAbertoServidor = !empty($estado['turno_aberto']);
// Caixa automático das configurações (3.2.4): número/nome vêm do
// terminal vinculado ou da configuração — sem campo editável na
// abertura. Sem vínculo e com vários caixas, quem resolve é o
// backend (estado.caixa/config); a tela só exibe.
$terminalEstado = is_array($estado['terminal'] ?? null) ? $estado['terminal'] : [];
$caixasEstado = is_array($estado['caixas'] ?? null) ? $estado['caixas'] : [];
$caixaAuto = is_array($estado['caixa'] ?? null) ? $estado['caixa'] : [];
if (empty($caixaAuto) && !empty($terminalEstado['caixa_id'])) {
    foreach ($caixasEstado as $cxAuto) {
        if ((int)($cxAuto['id'] ?? 0) === (int)$terminalEstado['caixa_id']) { $caixaAuto = $cxAuto; break; }
    }
}
if (empty($caixaAuto) && count($caixasEstado) === 1) $caixaAuto = $caixasEstado[0];
$caixaAutoId = (int)($caixaAuto['id'] ?? $terminalEstado['caixa_id'] ?? 0);
$caixaAutoNumero = trim((string)($caixaAuto['numero'] ?? $terminalEstado['caixa_numero']
    ?? $estado['config']['caixa_numero'] ?? $estado['caixa_numero'] ?? ''));
$caixaAutoNome = trim((string)($caixaAuto['nome'] ?? $terminalEstado['caixa_nome'] ?? ''));
$turnoEstado = is_array($estado['turno_aberto'] ?? null) ? $estado['turno_aberto'] : [];
$appLocal = !empty($appLocal);
$estadoJson = json_encode([
    'estado' => $estado ?? [],
    'vendas_turno' => $vendasTurno ?? [],
    'usuario' => $usuario ?? [],
    // Servidor não respondeu: o JS abre pelo cache offline (v1.1.0).
    'erro_painel' => $erroPainel ?? null,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<?php if ($standalone): ?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PDV / Frente de Caixa</title>
<link rel="shortcut icon" type="image/png" href="<?= base_url('assets/img/favicon.png') ?>" />
<?php /* Manifest do caixa direto (instalar/tela inicial abrindo em
         pdv/caixa). crossorigin="use-credentials": a rota exige a
         sessão da base; sem isso o navegador busca sem cookie. */ ?>
<link rel="manifest" href="<?= site_url('pdv/manifest') ?>" crossorigin="use-credentials" />
<link rel="apple-touch-icon" href="<?= base_url('assets/img/pwa/apple-touch-icon.png') ?>" />
<meta name="theme-color" content="#17102b" />
<meta name="mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-title" content="PDV Caixa" />
<script src="<?= base_url('assets/js/tema.js') ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/dist/layout.css') ?>" />
</head>
<body class="pm-pdv-standalone">
<?php endif; ?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_pdv.css?v=3230') ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* PAINEL Master — Módulo PDV / Frente de Caixa
 * Visual de PDV comercial moderno e colorido (pedido do Edgar):
 * faixa de status do caixa/operador em gradiente, itens grandes e
 * legíveis, TOTAL gigante em painel escuro, ações grandes coloridas
 * por função (finalizar verde, cancelar vermelho, desconto laranja,
 * sangria/suprimento azul, buscar azul), formas de pagamento como
 * cartões coloridos com ícone, grade de produtos favoritos e botões
 * de importar Pedido/OS em destaque. Retaguarda mais sóbria, na
 * mesma paleta de acentos.
 * CSS embutido nas views com nonce CSP + este arquivo externo idêntico
 * (assets/css/pm_pdv.css). Tema claro/escuro via variáveis --mapos-*
 * da base (acompanham tema e cor do sistema), com fallback; as cores
 * de função do caixa são fixas e legíveis nos dois temas.
 */
#pm-pdv-app {
  --pm-primary:var(--mapos-primary,#F37338); --pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-primary-pressed:var(--mapos-primary-pressed,#DB6230); --pm-on-primary:var(--mapos-on-primary,#1f1633);
  --pm-primary-tint:var(--mapos-primary-tint,#feeee7); --pm-primary-strong:var(--mapos-primary-strong,#B34D1D);
  --pm-card:var(--mapos-surface,#ffffff); --pm-subtle:var(--mapos-surface-subtle,#f6f5f9);
  --pm-border:var(--mapos-border,#e5e7eb); --pm-text:var(--mapos-text,#1f1633);
  --pm-muted:var(--mapos-muted,#5b5470); --pm-input-bg:var(--mapos-field,#ffffff);
  --pm-input-border:var(--mapos-input,#8a849c); --pm-ring:var(--mapos-ring,#3B82F6);
  --pm-danger:#dc2626; --pm-danger-ink:var(--mapos-danger-ink,#b31818); --pm-danger-soft:var(--mapos-danger-soft,#f8d2d2);
  --pm-success-ink:var(--mapos-success-ink,#136234); --pm-success-soft:var(--mapos-success-soft,#c9ecd5);
  --pm-warning-ink:var(--mapos-warning-ink,#8a5207); --pm-warning-soft:var(--mapos-warning-soft,#f6e3bf);
  --pm-info-ink:var(--mapos-info-ink,#0a5a86); --pm-info-soft:var(--mapos-info-soft,#cde4f6);
  --pm-neutral-ink:var(--mapos-neutral-ink,#4b4560); --pm-neutral-soft:var(--mapos-neutral-soft,#e4ddec);
  /* Cores de função do caixa (fixas, legíveis no claro e no escuro) */
  --pm-verde:#16a34a; --pm-verde-escuro:#14532d; --pm-verde-claro:#4ade80;
  --pm-vermelho:#dc2626; --pm-vermelho-escuro:#991b1b;
  --pm-laranja:#f59e0b; --pm-laranja-escuro:#b45309;
  --pm-azul:#2563eb; --pm-azul-claro:#0284c7;
  --pm-violeta:#7c3aed; --pm-teal:#0d9488; --pm-rosa:#db2777;
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  color:var(--pm-text); max-width:1400px; margin:0 auto !important; padding:8px 4px 40px !important; box-sizing:border-box;
}
html.dark #pm-pdv-app, body.dark #pm-pdv-app, body.dark-mode #pm-pdv-app, #pm-pdv-app.pm-theme-dark {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a);
  --pm-primary-tint:var(--mapos-primary-tint,#391f26); --pm-primary-strong:var(--mapos-primary-strong,#F37338);
}
#pm-pdv-app *, #pm-pdv-app *::before, #pm-pdv-app *::after { box-sizing:border-box; }

/* ---------- Faixa de status do caixa / operador ---------- */
#pm-pdv-app .pm-pdv-header { display:flex !important; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:flex-end; margin:8px 0 20px !important; }
#pm-pdv-app .pm-pdv-faixa { align-items:center; margin:4px 0 18px !important; padding:18px 22px !important; border-radius:18px !important; color:#fff;
  background:linear-gradient(115deg,#c2410c 0%,#9d174d 38%,#6d28d9 68%,#1d4ed8 100%) !important;
  box-shadow:0 10px 28px rgba(80,30,120,.35); }
#pm-pdv-app.pm-pdv-admin .pm-pdv-faixa { background:linear-gradient(115deg,#312e81 0%,#6d28d9 55%,#c2410c 115%) !important;
  box-shadow:0 8px 22px rgba(50,30,110,.30); }
#pm-pdv-app .pm-pdv-title { font-size:30px !important; font-weight:700 !important; line-height:1.15; margin:0 !important; letter-spacing:.2px; }
#pm-pdv-app .pm-pdv-sub { color:var(--pm-muted); font-size:15px; line-height:1.5; margin:6px 0 0; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-sub { color:rgba(255,255,255,.94); font-size:16px; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-sub strong { color:#fff; }
#pm-pdv-app .pm-pdv-status-pill { display:inline-flex; align-items:center; gap:8px; margin-top:8px; padding:5px 14px;
  border-radius:9999px; background:rgba(255,255,255,.16); border:1px solid rgba(255,255,255,.45);
  color:#fff; font-size:14px; font-weight:600; }
#pm-pdv-app .pm-pdv-status-dot { width:10px; height:10px; border-radius:50%; background:var(--pm-verde-claro);
  box-shadow:0 0 0 3px rgba(74,222,128,.35); flex:0 0 auto; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { border-color:rgba(255,255,255,.55) !important; color:#fff;
  background:rgba(255,255,255,.12) !important; font-weight:700; padding:13px 18px !important; font-size:14px; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn:hover { background:rgba(255,255,255,.26) !important; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-azul { background:var(--pm-azul-claro) !important; border-color:rgba(255,255,255,.6) !important; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-azul:hover { background:#0369a1 !important; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-fechar { background:var(--pm-vermelho) !important; border-color:rgba(255,255,255,.6) !important; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-fechar:hover { background:var(--pm-vermelho-escuro) !important; }

/* ---------- Cards e acentos por seção ---------- */
#pm-pdv-app .pm-pdv-card { background:var(--pm-card) !important; border:1px solid var(--pm-border) !important; border-radius:18px !important;
  padding:22px !important; margin:0 0 20px !important; box-shadow:0 3px 14px rgba(31,22,51,.07); }
#pm-pdv-app .pm-pdv-card h3 { font-size:20px !important; font-weight:700 !important; line-height:1.25; margin:0 0 16px !important;
  display:flex !important; align-items:center; gap:10px; flex-wrap:wrap; }
#pm-pdv-app .pm-pdv-card-busca { border-top:6px solid var(--pm-azul) !important; }
#pm-pdv-app .pm-pdv-card-itens { border-top:6px solid var(--pm-verde) !important; }
#pm-pdv-app .pm-pdv-card-cliente { border-top:6px solid var(--pm-teal) !important; }
#pm-pdv-app .pm-pdv-card-vendas { border-top:6px solid var(--pm-violeta) !important; }
#pm-pdv-app .pm-pdv-card-pagamento { border-top:6px solid var(--pm-laranja) !important; }
#pm-pdv-app .pm-pdv-card-atalhos { border-top:6px solid var(--pm-rosa) !important; }
#pm-pdv-app .pm-pdv-card-favoritos { border-top:6px solid var(--pm-rosa) !important; }
#pm-pdv-app .pm-pdv-card-relatorios { border-top:6px solid var(--pm-azul) !important; }
#pm-pdv-app .pm-pdv-card-turnos { border-top:6px solid var(--pm-violeta) !important; }

/* ---------- Botões por função ---------- */
#pm-pdv-app .pm-pdv-actions { display:flex !important; flex-wrap:wrap; gap:10px; align-items:center; }
#pm-pdv-app .pm-pdv-btn { display:inline-flex !important; align-items:center; justify-content:center; gap:8px; padding:13px 18px !important;
  border:1px solid var(--pm-input-border) !important; border-radius:12px !important; background:transparent !important; color:var(--pm-text);
  font:inherit; font-size:14px; font-weight:600; letter-spacing:.2px; text-transform:uppercase;
  cursor:pointer; text-decoration:none; line-height:1.14; transition:filter .12s ease, background .12s ease; }
#pm-pdv-app .pm-pdv-btn svg { width:20px !important; height:20px; flex:0 0 auto; }
#pm-pdv-app .pm-pdv-btn:hover { background:var(--pm-subtle) !important; }
#pm-pdv-app .pm-pdv-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-pdv-app .pm-pdv-btn-primary { background:var(--pm-primary) !important; border-color:var(--pm-primary) !important; color:var(--pm-on-primary); font-weight:800; }
#pm-pdv-app .pm-pdv-btn-primary:hover { background:var(--pm-primary-hover) !important; }
#pm-pdv-app .pm-pdv-btn-primary:active { background:var(--pm-primary-pressed) !important; }
#pm-pdv-app .pm-pdv-btn-success { background:linear-gradient(160deg,#22c55e,var(--pm-verde) 60%,#15803d) !important;
  border-color:#15803d !important; color:#fff; font-weight:800; box-shadow:0 6px 18px rgba(22,163,74,.38); }
#pm-pdv-app .pm-pdv-btn-success:hover { filter:brightness(1.07); background:linear-gradient(160deg,#22c55e,var(--pm-verde) 60%,#15803d) !important; }
#pm-pdv-app .pm-pdv-btn-danger { background:linear-gradient(160deg,#ef4444,var(--pm-vermelho) 60%,var(--pm-vermelho-escuro)) !important;
  border-color:var(--pm-vermelho-escuro) !important; color:#fff; font-weight:700; }
#pm-pdv-app .pm-pdv-btn-danger:hover { filter:brightness(1.07); background:linear-gradient(160deg,#ef4444,var(--pm-vermelho) 60%,var(--pm-vermelho-escuro)) !important; }
#pm-pdv-app .pm-pdv-btn-azul { background:linear-gradient(160deg,#0ea5e9,var(--pm-azul-claro) 60%,#075985) !important;
  border-color:#075985 !important; color:#fff; font-weight:700; }
#pm-pdv-app .pm-pdv-btn-azul:hover { filter:brightness(1.08); background:linear-gradient(160deg,#0ea5e9,var(--pm-azul-claro) 60%,#075985) !important; }
#pm-pdv-app .pm-pdv-btn-teal { background:linear-gradient(160deg,#14b8a6,var(--pm-teal) 60%,#0f766e) !important;
  border-color:#0f766e !important; color:#fff; font-weight:700; }
#pm-pdv-app .pm-pdv-btn-teal:hover { filter:brightness(1.08); background:linear-gradient(160deg,#14b8a6,var(--pm-teal) 60%,#0f766e) !important; }
#pm-pdv-app .pm-pdv-btn-outline { padding:9px 14px !important; font-size:13px; }
#pm-pdv-app .pm-pdv-btn-grande { width:100% !important; padding:20px 16px !important; font-size:19px; border-radius:14px !important; }
#pm-pdv-app .pm-pdv-badge { display:inline-flex; align-items:center; font-size:11px; font-weight:700; letter-spacing:.25px;
  text-transform:uppercase; border-radius:9999px; padding:3px 10px; vertical-align:middle;
  background:var(--pm-neutral-soft); color:var(--pm-neutral-ink); }
#pm-pdv-app .pm-pdv-badge-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-pdv-app .pm-pdv-badge-warn { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-pdv-app .pm-pdv-badge-err { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-pdv-app .pm-pdv-badge-tecla { background:var(--pm-azul); color:#fff; }
#pm-pdv-app .pm-pdv-badge-tecla-laranja { background:var(--pm-laranja); color:#451a03; }
#pm-pdv-app .pm-pdv-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; }
#pm-pdv-app .pm-pdv-alert { border-radius:12px !important; padding:14px 16px !important; margin:0 0 16px !important; font-size:15px; font-weight:600; }
#pm-pdv-app .pm-pdv-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink); }
#pm-pdv-app .pm-pdv-alert-warn { background:var(--pm-warning-soft) !important; color:var(--pm-warning-ink); }
#pm-pdv-app .pm-pdv-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink); }
#pm-pdv-app label { display:block !important; font-size:15px !important; font-weight:500 !important; margin:0 0 6px !important; }
#pm-pdv-app input, #pm-pdv-app select, #pm-pdv-app textarea { width:100% !important; padding:11px 13px !important; border:1px solid var(--pm-input-border) !important;
  border-radius:10px !important; background:var(--pm-input-bg) !important; color:var(--pm-text); font:inherit; font-size:16px; min-width:0; }
#pm-pdv-app input:focus, #pm-pdv-app select:focus, #pm-pdv-app textarea:focus { outline:3px solid var(--pm-ring); outline-offset:0; border-color:var(--pm-ring) !important; }
#pm-pdv-app input::placeholder, #pm-pdv-app textarea::placeholder { color:var(--pm-muted); }
#pm-pdv-app .pm-info-rodape { margin-top:18px; text-align:right; font-size:11px; opacity:.55; }
#pm-pdv-app .pm-pdv-grid { display:grid !important; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:16px; }
#pm-pdv-app .pm-pdv-form { display:grid !important; gap:16px; }
#pm-pdv-app .pm-pdv-check { display:flex !important; gap:10px; align-items:center; font-weight:500; }
#pm-pdv-app .pm-pdv-check input { width:20px !important; height:20px; accent-color:var(--pm-primary); flex:0 0 auto; }
#pm-pdv-app fieldset { border:1px solid var(--pm-border) !important; border-left:6px solid var(--pm-teal) !important; border-radius:12px !important; padding:16px !important; margin:0 !important; min-width:0; }
#pm-pdv-app fieldset:nth-of-type(2) { border-left-color:var(--pm-laranja) !important; }
#pm-pdv-app fieldset:nth-of-type(3) { border-left-color:var(--pm-violeta) !important; }
#pm-pdv-app fieldset:nth-of-type(4) { border-left-color:var(--pm-azul) !important; }
#pm-pdv-app legend { font-weight:700 !important; padding:0 6px !important; }

/* ---------- Importar Pedido / OS (destaque no caixa) ---------- */
#pm-pdv-app .pm-pdv-importar { grid-column:1 / -1; display:grid; grid-template-columns:1fr 1fr; gap:14px; margin:0 0 18px; }
#pm-pdv-app .pm-pdv-btn-importar { display:flex !important; align-items:center; gap:14px; width:100% !important; padding:18px 20px !important;
  border:0 !important; border-radius:16px !important; color:#fff; font:inherit; text-align:left; cursor:pointer;
  transition:filter .12s ease, transform .12s ease; }
#pm-pdv-app .pm-pdv-btn-importar:hover { filter:brightness(1.09); }
#pm-pdv-app .pm-pdv-btn-importar:active { transform:scale(.99); }
#pm-pdv-app .pm-pdv-btn-importar svg { width:34px !important; height:34px; flex:0 0 auto; }
#pm-pdv-app .pm-pdv-btn-importar .pm-pdv-importar-titulo { display:block !important; font-size:19px; font-weight:800; line-height:1.15; }
#pm-pdv-app .pm-pdv-btn-importar .pm-pdv-importar-sub { display:block !important; font-size:13px; font-weight:500; opacity:.92; margin-top:3px !important; }
#pm-pdv-importar-pedido { background:linear-gradient(135deg,#8b5cf6,var(--pm-violeta) 55%,#5b21b6);
  box-shadow:0 8px 22px rgba(124,58,237,.40); }
#pm-pdv-importar-os { background:linear-gradient(135deg,#14b8a6,var(--pm-teal) 55%,#115e59);
  box-shadow:0 8px 22px rgba(13,148,136,.40); }

/* Layout do caixa: itens à esquerda, pagamento à direita (PC);
   no celular empilha (busca/itens primeiro, pagamento depois). */
#pm-pdv-app .pm-pdv-layout { display:grid !important; grid-template-columns:minmax(0,1.65fr) minmax(320px,1fr); gap:20px; align-items:start; }
#pm-pdv-app .pm-pdv-col { display:grid !important; gap:20px; min-width:0; }
#pm-pdv-app .pm-pdv-col .pm-pdv-card { margin:0 !important; }
#pm-pdv-app .pm-pdv-col-pag { position:sticky; top:12px; }

/* ---------- Busca de produto ---------- */
#pm-pdv-app .pm-pdv-busca { position:relative; }
#pm-pdv-app .pm-pdv-busca-linha { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:10px; }
#pm-pdv-app .pm-pdv-busca input { font-size:20px; padding:16px 18px !important; border:2px solid var(--pm-azul) !important; border-radius:14px !important; font-weight:600; }
#pm-pdv-app .pm-pdv-btn-buscar { padding:0 24px !important; font-size:15px; border-radius:14px !important; }
#pm-pdv-app .pm-pdv-resultados { display:grid !important; gap:0; margin-top:10px !important; border:1px solid var(--pm-border) !important; border-radius:12px !important; overflow:hidden; }
#pm-pdv-app .pm-pdv-resultados[hidden] { display:none !important; }
#pm-pdv-app .pm-pdv-resultado { display:flex !important; flex-wrap:wrap; gap:8px; justify-content:space-between; align-items:center; width:100% !important;
  padding:14px 16px !important; border:0 !important; border-bottom:1px solid var(--pm-border) !important; background:var(--pm-card) !important; color:var(--pm-text);
  font:inherit; font-size:16px; text-align:left; cursor:pointer; }
#pm-pdv-app .pm-pdv-resultado:last-child { border-bottom:0 !important; }
#pm-pdv-app .pm-pdv-resultado:hover, #pm-pdv-app .pm-pdv-resultado:focus { background:var(--pm-primary-tint) !important; }
#pm-pdv-app .pm-pdv-resultado > strong { color:var(--pm-success-ink); font-size:19px; font-variant-numeric:tabular-nums; }

/* ---------- Grade de favoritos / atalhos de produto ---------- */
#pm-pdv-app .pm-pdv-favoritos { display:grid; grid-template-columns:repeat(auto-fill,minmax(150px,1fr)); gap:12px; }
#pm-pdv-app .pm-pdv-fav { display:flex; flex-direction:column; gap:6px; align-items:flex-start; padding:14px;
  border:1px solid var(--pm-border); border-top:6px solid var(--pm-azul); border-radius:14px;
  background:var(--pm-subtle); color:var(--pm-text); font:inherit; text-align:left; cursor:pointer;
  transition:filter .12s ease, transform .12s ease; min-height:104px; }
#pm-pdv-app .pm-pdv-fav:hover { filter:brightness(1.04); }
#pm-pdv-app .pm-pdv-fav:active { transform:scale(.98); }
#pm-pdv-app .pm-pdv-fav:nth-child(6n+2) { border-top-color:var(--pm-verde); }
#pm-pdv-app .pm-pdv-fav:nth-child(6n+3) { border-top-color:var(--pm-laranja); }
#pm-pdv-app .pm-pdv-fav:nth-child(6n+4) { border-top-color:var(--pm-rosa); }
#pm-pdv-app .pm-pdv-fav:nth-child(6n+5) { border-top-color:var(--pm-violeta); }
#pm-pdv-app .pm-pdv-fav:nth-child(6n+6) { border-top-color:var(--pm-teal); }
#pm-pdv-app .pm-pdv-fav-nome { font-size:15px; font-weight:700; line-height:1.25; }
#pm-pdv-app .pm-pdv-fav-cod { font-size:12px; color:var(--pm-muted); }
#pm-pdv-app .pm-pdv-fav-preco { margin-top:auto; font-size:19px; font-weight:800; color:var(--pm-success-ink);
  font-variant-numeric:tabular-nums; }

/* ---------- Itens da venda (grandes e legíveis) ---------- */
#pm-pdv-app .pm-pdv-table-wrap { overflow-x:auto; -webkit-overflow-scrolling:touch; }
#pm-pdv-app .pm-pdv-table { width:100% !important; border-collapse:collapse !important; font-size:16px; min-width:600px; }
#pm-pdv-app .pm-pdv-table th, #pm-pdv-app .pm-pdv-table td { text-align:left; padding:12px 10px !important; border-bottom:1px solid var(--pm-border) !important; vertical-align:middle; }
#pm-pdv-app .pm-pdv-table th { font-weight:700; color:var(--pm-muted); font-size:13px; text-transform:uppercase; letter-spacing:.4px; }
#pm-pdv-app .pm-pdv-table tbody tr:nth-child(even) { background:var(--pm-subtle) !important; }
#pm-pdv-app .pm-pdv-table tbody tr:hover { background:var(--pm-primary-tint) !important; }
#pm-pdv-app .pm-pdv-table td:first-child { font-weight:600; font-size:17px; }
#pm-pdv-app .pm-pdv-table input { padding:10px !important; font-size:17px; font-weight:600; text-align:center; }
#pm-pdv-app .pm-pdv-table .pm-pdv-num strong { font-size:19px; color:var(--pm-success-ink); }
#pm-pdv-app .pm-pdv-item-remover { white-space:nowrap; }
#pm-pdv-app .pm-pdv-num { text-align:right !important; font-variant-numeric:tabular-nums; white-space:nowrap; }
#pm-pdv-app .pm-pdv-total-linha { display:flex; justify-content:space-between; align-items:center; gap:12px; font-size:17px; padding:7px 0; }
#pm-pdv-app .pm-pdv-total-linha > span:last-child { font-weight:700; font-variant-numeric:tabular-nums; }
#pm-pdv-app .pm-pdv-desconto-row label { margin:0 !important; font-weight:700 !important; color:var(--pm-laranja-escuro); }
#pm-pdv-app .pm-pdv-desconto-row input { width:170px !important; flex:0 0 auto; font-size:19px; font-weight:800; text-align:right;
  border:2px solid var(--pm-laranja) !important; background:var(--pm-warning-soft) !important; color:var(--pm-warning-ink); border-radius:12px !important; }
/* TOTAL gigante em painel escuro */
#pm-pdv-app .pm-pdv-total-geral { display:flex !important; justify-content:space-between; align-items:center; gap:16px;
  margin-top:14px !important; padding:18px 22px !important; border-radius:16px !important; color:#fff;
  background:linear-gradient(135deg,#052e16 0%,var(--pm-verde-escuro) 55%,#166534 100%) !important;
  box-shadow:0 10px 26px rgba(20,83,45,.40); }
#pm-pdv-app .pm-pdv-total-geral .pm-pdv-total-rotulo { font-size:17px; font-weight:800; letter-spacing:2.5px; text-transform:uppercase; }
#pm-pdv-app .pm-pdv-total-geral .pm-pdv-total-rotulo small { display:block; letter-spacing:.4px; font-size:12px; font-weight:600; opacity:.8; text-transform:none; }
#pm-pdv-app #pm-pdv-total { font-size:clamp(38px,5.2vw,56px); font-weight:800; line-height:1; color:var(--pm-verde-claro);
  font-variant-numeric:tabular-nums; white-space:nowrap; text-shadow:0 2px 14px rgba(74,222,128,.35); }
#pm-pdv-app .pm-pdv-restante { font-size:21px; font-weight:800; }
#pm-pdv-app .pm-pdv-restante > span:last-child { color:var(--pm-laranja-escuro); font-size:26px; }
#pm-pdv-app .pm-pdv-troco { color:var(--pm-success-ink); font-weight:800; font-size:19px; }
#pm-pdv-app .pm-pdv-troco > span:last-child { font-size:24px; }

/* ---------- Formas de pagamento: cartões coloridos com ícone ---------- */
#pm-pdv-app #pm-pdv-pagamentos { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px; }
#pm-pdv-app .pm-pdv-pag-linha { display:grid; grid-template-columns:1fr 130px; gap:10px; align-items:end; margin:0 0 12px; }
#pm-pdv-app .pm-pdv-pag-linha .pm-pdv-recebido { grid-column:1 / -1; }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-pag-linha { display:flex; flex-direction:column; gap:8px; margin:0;
  padding:12px; border:2px solid var(--pm-border); border-radius:14px; background:var(--pm-subtle); }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-pag-dinheiro { border-color:var(--pm-verde); }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-pag-pix { border-color:var(--pm-teal); }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-pag-cartao_credito { border-color:var(--pm-violeta); }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-pag-cartao_debito { border-color:var(--pm-azul); }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-pag-fiado { border-color:var(--pm-laranja); }
#pm-pdv-app .pm-pdv-pag-cab { display:flex; align-items:center; gap:10px; width:100%; padding:10px 12px; border:0;
  border-radius:10px; color:#fff; font:inherit; font-size:15px; font-weight:800; text-align:left; cursor:pointer;
  background:var(--pm-primary); transition:filter .12s ease; }
#pm-pdv-app .pm-pdv-pag-cab:hover { filter:brightness(1.1); }
#pm-pdv-app .pm-pdv-pag-cab svg { width:24px; height:24px; flex:0 0 auto; }
#pm-pdv-app .pm-pdv-pag-cab .pm-pdv-badge { background:rgba(255,255,255,.28); color:#fff; margin-left:auto; }
#pm-pdv-app .pm-pdv-pag-dinheiro .pm-pdv-pag-cab { background:linear-gradient(140deg,#22c55e,#15803d); }
#pm-pdv-app .pm-pdv-pag-pix .pm-pdv-pag-cab { background:linear-gradient(140deg,#14b8a6,#0f766e); }
#pm-pdv-app .pm-pdv-pag-cartao_credito .pm-pdv-pag-cab { background:linear-gradient(140deg,#8b5cf6,#6d28d9); }
#pm-pdv-app .pm-pdv-pag-cartao_debito .pm-pdv-pag-cab { background:linear-gradient(140deg,#3b82f6,#1d4ed8); }
#pm-pdv-app .pm-pdv-pag-fiado .pm-pdv-pag-cab { background:linear-gradient(140deg,#f59e0b,#b45309); }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-pag-linha > input { font-size:20px; font-weight:800; text-align:right;
  padding:12px !important; font-variant-numeric:tabular-nums; }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-recebido { font-size:13px; font-weight:700; color:var(--pm-success-ink); margin:0; }
#pm-pdv-app #pm-pdv-pagamentos .pm-pdv-recebido input { margin-top:6px !important; font-size:18px; font-weight:700; text-align:right;
  border-color:var(--pm-verde) !important; }
#pm-pdv-app #pm-pdv-btn-finalizar { margin-bottom:12px !important; }
#pm-pdv-app .pm-pdv-pag-dica { font-size:12px; color:var(--pm-muted); margin:-4px 0 12px; }

/* ---------- Atalhos, vendas do turno, KPIs ---------- */
#pm-pdv-app .pm-pdv-atalhos { display:flex; flex-wrap:wrap; gap:10px 18px; font-size:14px; color:var(--pm-muted); }
#pm-pdv-app .pm-pdv-atalhos kbd { background:var(--pm-azul); border:0; border-bottom:3px solid #1e3a8a;
  border-radius:7px; padding:2px 9px; font:inherit; font-weight:800; color:#fff; }
#pm-pdv-app .pm-pdv-venda-linha { display:flex; flex-wrap:wrap; gap:10px; justify-content:space-between; align-items:center;
  padding:13px 6px; border-bottom:1px solid var(--pm-border); font-size:16px; }
#pm-pdv-app .pm-pdv-venda-linha:last-child { border-bottom:0; }
#pm-pdv-app .pm-pdv-kpis { display:grid !important; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:14px; margin:18px 0 !important; }
#pm-pdv-app .pm-pdv-kpi { background:var(--pm-subtle) !important; border:1px solid var(--pm-border) !important; border-top:6px solid var(--pm-azul) !important;
  border-radius:14px !important; padding:16px !important; }
#pm-pdv-app .pm-pdv-kpi:nth-child(2) { border-top-color:var(--pm-verde) !important; }
#pm-pdv-app .pm-pdv-kpi:nth-child(3) { border-top-color:var(--pm-laranja) !important; }
#pm-pdv-app .pm-pdv-kpi:nth-child(4) { border-top-color:var(--pm-rosa) !important; }
#pm-pdv-app .pm-pdv-kpi:nth-child(5) { border-top-color:var(--pm-violeta) !important; }
#pm-pdv-app .pm-pdv-kpi:nth-child(6) { border-top-color:var(--pm-teal) !important; }
#pm-pdv-app .pm-pdv-kpi .pm-pdv-kpi-valor { font-size:26px; font-weight:800; font-variant-numeric:tabular-nums; }
#pm-pdv-app .pm-pdv-kpi .pm-pdv-kpi-rotulo { color:var(--pm-muted); font-size:13px; text-transform:uppercase; letter-spacing:.4px; font-weight:700; }

/* ---------- Modais (genérico + importar Pedido/OS) ---------- */
#pm-pdv-app .pm-pdv-modal-overlay { position:fixed; inset:0; z-index:1050; display:flex; align-items:center;
  justify-content:center; padding:16px; background:rgba(15,10,30,.58); }
#pm-pdv-app .pm-pdv-modal-overlay[hidden] { display:none; }
#pm-pdv-app .pm-pdv-modal { background:var(--pm-card); color:var(--pm-text); border:1px solid var(--pm-border);
  border-radius:18px; padding:24px; width:100%; max-width:520px; max-height:calc(100dvh - 32px); overflow-y:auto;
  box-shadow:0 18px 48px rgba(0,0,0,.30); }
#pm-pdv-app .pm-pdv-modal h3 { font-size:21px !important; font-weight:700 !important; line-height:1.25; margin:0 0 16px !important; }
#pm-pdv-app .pm-pdv-modal .pm-pdv-actions .pm-pdv-btn { flex:1 1 auto; }
#pm-pdv-app .pm-pdv-import-modal { max-width:780px; border-top:8px solid var(--pm-violeta); }
#pm-pdv-app .pm-pdv-import-modal[data-tipo="os"] { border-top-color:var(--pm-teal); }
#pm-pdv-app .pm-pdv-import-abas { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin:0 0 16px; }
#pm-pdv-app .pm-pdv-import-aba { padding:14px; border:2px solid var(--pm-border); border-radius:12px;
  background:var(--pm-subtle); color:var(--pm-text); font:inherit; font-size:16px; font-weight:800; cursor:pointer; }
#pm-pdv-app .pm-pdv-import-aba[data-import-tipo="pedido"].pm-pdv-ativa { background:linear-gradient(140deg,#8b5cf6,#6d28d9); border-color:#6d28d9; color:#fff; }
#pm-pdv-app .pm-pdv-import-aba[data-import-tipo="os"].pm-pdv-ativa { background:linear-gradient(140deg,#14b8a6,#0f766e); border-color:#0f766e; color:#fff; }
#pm-pdv-app .pm-pdv-import-busca-linha { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:10px; }
#pm-pdv-app .pm-pdv-import-busca-linha input { font-size:18px; padding:14px 16px !important; border:2px solid var(--pm-violeta) !important; border-radius:12px !important; }
#pm-pdv-app .pm-pdv-import-modal[data-tipo="os"] .pm-pdv-import-busca-linha input { border-color:var(--pm-teal) !important; }
#pm-pdv-app .pm-pdv-import-resultados { display:grid !important; gap:10px; margin:14px 0 !important; }
#pm-pdv-app .pm-pdv-import-resultado { display:flex !important; flex-wrap:wrap; gap:8px 14px; justify-content:space-between; align-items:center;
  width:100% !important; padding:14px 16px !important; border:1px solid var(--pm-border) !important; border-left:6px solid var(--pm-violeta) !important;
  border-radius:12px !important; background:var(--pm-subtle) !important; color:var(--pm-text); font:inherit; font-size:15px; text-align:left; cursor:pointer; }
#pm-pdv-app .pm-pdv-import-modal[data-tipo="os"] .pm-pdv-import-resultado { border-left-color:var(--pm-teal) !important; }
#pm-pdv-app .pm-pdv-import-resultado:hover, #pm-pdv-app .pm-pdv-import-resultado.pm-pdv-selecionado { background:var(--pm-primary-tint) !important; }
#pm-pdv-app .pm-pdv-import-resultado .pm-pdv-import-valor { font-size:18px; font-weight:800; color:var(--pm-success-ink);
  font-variant-numeric:tabular-nums; }
#pm-pdv-app .pm-pdv-import-previa { border:2px dashed var(--pm-violeta); border-radius:14px; padding:16px; margin:0 0 16px;
  background:var(--pm-subtle); }
#pm-pdv-app .pm-pdv-import-modal[data-tipo="os"] .pm-pdv-import-previa { border-color:var(--pm-teal); }
#pm-pdv-app .pm-pdv-import-previa h4 { margin:0 0 10px; font-size:16px; font-weight:800; }
#pm-pdv-app .pm-pdv-import-previa .pm-pdv-total-linha { font-size:16px; }
#pm-pdv-app .pm-pdv-import-credito { color:var(--pm-success-ink); font-weight:800; }
#pm-pdv-app .pm-pdv-import-itens { margin:8px 0; padding:0; list-style:none; display:grid; gap:6px; font-size:15px; }
#pm-pdv-app .pm-pdv-import-itens li { display:flex; justify-content:space-between; gap:12px; }

@media (max-width:1020px) {
  #pm-pdv-app .pm-pdv-layout { grid-template-columns:1fr; }
  #pm-pdv-app .pm-pdv-col-pag { position:static; }
}
@media (max-width:640px) {
  #pm-pdv-app { padding:4px 0 32px; }
  #pm-pdv-app .pm-pdv-faixa { padding:16px !important; border-radius:16px !important; }
  #pm-pdv-app .pm-pdv-title { font-size:24px !important; }
  #pm-pdv-app .pm-pdv-faixa .pm-pdv-actions { width:100% !important; }
  #pm-pdv-app .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { flex:1 1 40%; }
  #pm-pdv-app .pm-pdv-card { padding:16px !important; border-radius:16px !important; }
  #pm-pdv-app .pm-pdv-actions .pm-pdv-btn { flex:1 1 auto; }
  #pm-pdv-app .pm-pdv-importar { gap:10px; }
  #pm-pdv-app .pm-pdv-btn-importar { padding:14px !important; gap:10px; }
  #pm-pdv-app .pm-pdv-btn-importar svg { width:26px !important; height:26px; }
  #pm-pdv-app .pm-pdv-btn-importar .pm-pdv-importar-titulo { font-size:16px; }
  #pm-pdv-app .pm-pdv-btn-importar .pm-pdv-importar-sub { display:none !important; }
  #pm-pdv-app .pm-pdv-busca input { font-size:17px; padding:14px !important; }
  #pm-pdv-app .pm-pdv-btn-buscar { padding:0 16px !important; }
  #pm-pdv-app .pm-pdv-favoritos { grid-template-columns:repeat(auto-fill,minmax(128px,1fr)); }
  #pm-pdv-app .pm-pdv-table { min-width:540px; font-size:15px; }
  #pm-pdv-app .pm-pdv-desconto-row input { width:140px !important; }
  #pm-pdv-app .pm-pdv-total-geral { padding:16px; }
  #pm-pdv-app #pm-pdv-total { font-size:40px; }
  #pm-pdv-app #pm-pdv-pagamentos { grid-template-columns:1fr 1fr; gap:10px; }
  #pm-pdv-app .pm-pdv-pag-cab { font-size:13px; padding:9px; }
  #pm-pdv-app .pm-pdv-pag-cab svg { width:20px; height:20px; }
  #pm-pdv-app .pm-pdv-pag-linha { grid-template-columns:1fr 120px; }
  #pm-pdv-app .pm-pdv-import-busca-linha { grid-template-columns:1fr; }
  #pm-pdv-app .pm-pdv-modal { padding:18px; }
}

/* Comprovante 80mm (impressão do navegador): só o cupom sai no papel. */
#pm-pdv-comprovante { display:none; }
@media print {
  body * { visibility:hidden !important; }
  #pm-pdv-comprovante, #pm-pdv-comprovante * { visibility:visible !important; }
  #pm-pdv-comprovante { display:block; position:absolute; top:0; left:0; width:76mm;
    font-family:'Courier New',monospace; font-size:12px; line-height:1.35; color:#000; background:#fff; padding:2mm;
    overflow-wrap:anywhere; }
  #pm-pdv-comprovante.pm-pdv-cupom-58 { width:54mm; font-size:11px; }
  #pm-pdv-comprovante.pm-pdv-cupom-fonte-compacto { font-size:10.5px; line-height:1.25; }
  #pm-pdv-comprovante.pm-pdv-cupom-58.pm-pdv-cupom-fonte-compacto { font-size:9.5px; }
  #pm-pdv-comprovante.pm-pdv-cupom-fonte-grande { font-size:14px; line-height:1.45; }
  #pm-pdv-comprovante.pm-pdv-cupom-58.pm-pdv-cupom-fonte-grande { font-size:12.5px; }
  #pm-pdv-comprovante .pm-pdv-cupom-centro { text-align:center; }
  #pm-pdv-comprovante .pm-pdv-cupom-linha { display:flex; justify-content:space-between; gap:8px; }
  #pm-pdv-comprovante .pm-pdv-cupom-logo { max-width:60%; max-height:18mm; }
  #pm-pdv-comprovante .pm-pdv-cupom-qr { width:28mm; height:28mm; }
  #pm-pdv-comprovante.pm-pdv-cupom-58 .pm-pdv-cupom-qr { width:26mm; height:26mm; }
  #pm-pdv-comprovante .pm-pdv-cupom-qr-bloco { display:flex; gap:3mm; align-items:center; }
  #pm-pdv-comprovante .pm-pdv-cupom-qr-img { flex:0 0 auto; text-align:center; }
  #pm-pdv-comprovante .pm-pdv-cupom-qr-sem { display:inline-flex; align-items:center; justify-content:center; width:28mm; height:28mm; border:1px dashed #000; font-weight:700; }
  #pm-pdv-comprovante .pm-pdv-cupom-qr-info { flex:1 1 auto; min-width:0; overflow-wrap:anywhere; line-height:1.4; }
  #pm-pdv-comprovante .pm-pdv-cupom-qr-codigo { font-size:9px; overflow-wrap:anywhere; }
  #pm-pdv-comprovante.pm-pdv-cupom-58 .pm-pdv-cupom-qr-bloco { flex-direction:column; gap:1.5mm; text-align:center; }
  #pm-pdv-comprovante.pm-pdv-cupom-58 .pm-pdv-cupom-qr-sem { width:26mm; height:26mm; }
  #pm-pdv-comprovante .pm-pdv-cupom-corte { text-align:center; margin:10px 0; }
  #pm-pdv-comprovante hr { border:0; border-top:1px dashed #000; margin:6px 0; }
  @page { size:80mm auto; margin:0; }
}
/* ---------- Tela cheia (Fullscreen API) e caixa direto (standalone) ----------
   v1.0.3: botão "Tela cheia" põe SÓ o #pm-pdv-app em tela cheia (sem
   sidebar/topbar da base); rota pdv/caixa abre a mesma tela sem o
   layout da base (body.pm-pdv-standalone), para atalho direto. */
body.pm-pdv-standalone { margin:0 !important; background:var(--mapos-bg,#f6f5f9) !important; }
html.dark body.pm-pdv-standalone { background:var(--mapos-bg,#100a1e); }
body.pm-pdv-standalone #pm-pdv-app { max-width:none; margin:0; padding:16px 16px 40px; min-height:100dvh; }
#pm-pdv-app:fullscreen { overflow-y:auto; background:var(--mapos-bg,#f6f5f9);
  max-width:none; width:100%; height:100%; padding:16px; }
html.dark #pm-pdv-app:fullscreen { background:var(--mapos-bg,#100a1e); }
#pm-pdv-app .pm-pdv-btn[aria-pressed="true"] { background:rgba(255,255,255,.34) !important; }
@media (max-width:640px) {
  body.pm-pdv-standalone #pm-pdv-app { padding:10px 10px 32px; }
  #pm-pdv-app:fullscreen { padding:10px; }
}
.pm-pdv-import-badge{display:inline-block;margin-left:6px;padding:1px 8px;border-radius:999px;background:#7c3aed;color:#fff;font-size:11px;font-weight:700;vertical-align:middle}

/* Correções de exibição (Edgar): nada sai do card. */
#pm-pdv-app { overflow-x:clip; }
#pm-pdv-app *, #pm-pdv-app *::before, #pm-pdv-app *::after { min-width:0; }
#pm-pdv-app h2,#pm-pdv-app h3,#pm-pdv-app p,#pm-pdv-app li,#pm-pdv-app td,#pm-pdv-app th,#pm-pdv-app label,#pm-pdv-app a,#pm-pdv-app span,#pm-pdv-app div { overflow-wrap:anywhere; }
#pm-pdv-app img,#pm-pdv-app video,#pm-pdv-app canvas,#pm-pdv-app svg { max-width:100%; }
#pm-pdv-app :focus-visible { outline:3px solid var(--pm-ring,#3B82F6); outline-offset:2px; }

/* ===== Caixa SEM rolagem de página (Edgar): PDV nem mouse usa.
   A tela do caixa (normal, standalone pdv/caixa e tela cheia) cabe
   inteira na viewport; SÓ a grade de itens rola internamente.
   Retaguarda (data-pagina=admin) é tela separada e rola normal. */
#pm-pdv-app[data-pagina="caixa"] {
  height:calc(100dvh - 132px); min-height:500px; max-width:none;
  display:flex; flex-direction:column; overflow:hidden; padding:6px 4px;
}
body.pm-pdv-standalone #pm-pdv-app[data-pagina="caixa"] { height:100dvh; min-height:0; padding:10px; }
#pm-pdv-app[data-pagina="caixa"]:fullscreen { height:100%; min-height:0; overflow:hidden; padding:10px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa { flex:0 0 auto; margin:0 0 10px !important; padding:12px 16px !important; border-radius:14px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-title { font-size:24px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-sub { font-size:14px; margin-top:2px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-status-pill { margin-top:4px; padding:3px 12px; font-size:13px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { padding:10px 14px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-alert { flex:0 0 auto; margin:0 0 10px !important; padding:10px 14px !important; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-abertura { flex:1 1 auto; min-height:0; overflow:hidden; margin:0; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout {
  flex:1 1 auto; min-height:0; display:grid !important; gap:12px;
  grid-template-columns:minmax(0,1.65fr) minmax(300px,.95fr);
  grid-template-rows:auto minmax(0,1fr); align-items:stretch;
}
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-importar { margin:0; gap:10px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar { padding:12px 16px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar svg { width:26px !important; height:26px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar .pm-pdv-importar-titulo { font-size:17px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-col { display:flex !important; flex-direction:column; gap:12px; min-height:0; overflow:hidden; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-col-pag { position:static; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card { padding:14px 16px !important; border-radius:14px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card h3 { font-size:17px !important; margin:0 0 10px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-busca,
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-cliente,
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-vendas,
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-atalhos { flex:0 0 auto; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-busca input { font-size:19px; padding:13px 16px !important; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-busca-info { margin:6px 0 0; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-resultados { position:absolute; left:0; right:0; top:100%; z-index:30;
  max-height:46dvh; overflow-y:auto; background:var(--pm-card) !important; box-shadow:0 16px 40px rgba(0,0,0,.28); }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-favoritos { flex:0 0 auto; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-favoritos { grid-template-columns:repeat(auto-fill,minmax(min(140px,100%),1fr)); }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-fav { min-height:0; padding:10px 12px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-itens { flex:1 1 auto; min-height:0; display:flex !important; flex-direction:column; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table-wrap { flex:1 1 auto; min-height:0; overflow:auto; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table { min-width:0; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table th, #pm-pdv-app[data-pagina="caixa"] .pm-pdv-table td { padding:8px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-total-geral { margin-top:8px; padding:12px 18px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-total { font-size:clamp(32px,4.4vw,48px); }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-cliente .pm-pdv-muted { display:none !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-vendas { padding:10px 16px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-vendas h3 { display:inline !important; font-size:14px !important; margin-right:10px !important; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-ultimas-vendas { display:inline; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-venda-linha { display:inline-flex; border:0; padding:2px 8px 2px 0; font-size:14px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-venda-linha:nth-of-type(n+3) { display:none; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento { flex:1 1 auto; min-height:0; display:flex !important; flex-direction:column; overflow:hidden; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos { gap:8px; margin-bottom:8px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-pag-linha { padding:8px; gap:6px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-pag-cab { padding:8px 10px; font-size:14px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-pag-linha > input { font-size:18px; padding:9px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-grande { padding:16px !important; font-size:18px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-atalhos { padding:10px 16px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-atalhos h3 { display:none !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-atalhos { font-size:13px; gap:6px 14px; }
#pm-pdv-app[data-pagina="caixa"] .pm-info-rodape { flex:0 0 auto; margin-top:6px; }
/* Telas baixas: secundário some, o essencial continua cabendo. */
@media (max-height:860px) {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-favoritos,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-vendas,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-pag-dica,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar .pm-pdv-importar-sub { display:none !important; }
}
@media (max-height:700px) {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-atalhos,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento > .pm-pdv-muted { display:none !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-title { font-size:20px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card { padding:10px 12px !important; }
}
/* Estreito/celular: continua lado a lado e cabendo na viewport. */
@media (max-width:1020px) {
  #pm-pdv-app[data-pagina="caixa"] { height:calc(100dvh - 110px); }
  body.pm-pdv-standalone #pm-pdv-app[data-pagina="caixa"] { height:100dvh; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout { grid-template-columns:minmax(0,1.25fr) minmax(230px,.85fr); }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-table th:nth-child(4),
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-table td:nth-child(4) { display:none !important; }
}
@media (max-width:640px) {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout { grid-template-columns:minmax(0,1.15fr) minmax(170px,.85fr); gap:8px; }
  #pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos { grid-template-columns:1fr; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { flex:0 1 auto; padding:8px 10px !important; font-size:12px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card { padding:10px !important; }
}

/* v1.0.8: busca de cliente para cima + barra de status */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-cliente .pm-pdv-cliente-info { display:block !important; margin:6px 0 0 !important; }
#pm-pdv-app .pm-pdv-cliente-linha { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:10px; align-items:end; }
#pm-pdv-app .pm-pdv-busca-cliente { position:relative; }
#pm-pdv-app .pm-pdv-busca-cliente input { width:100% !important; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-cliente-resultados { top:auto; bottom:calc(100% + 6px); }
#pm-pdv-app .pm-pdv-statusbar { flex:0 0 auto; display:flex; flex-wrap:wrap; gap:4px 16px; align-items:center; margin-top:8px; padding:6px 12px; border-radius:10px; font-size:13px; font-weight:600; background:var(--pm-card,#fff); border:1px solid var(--pm-border,#ddd); color:var(--pm-text,#222); }
#pm-pdv-app .pm-pdv-sb-item:empty { display:none; }
#pm-pdv-app .pm-pdv-sb-ok { color:#15803d; } #pm-pdv-app .pm-pdv-sb-warn { color:#b45309; } #pm-pdv-app .pm-pdv-sb-err { color:#dc2626; }
#pm-pdv-app .pm-pdv-sb-relogio { margin-left:auto; font-variant-numeric:tabular-nums; }

/* ===== v1.0.9: fundo amigável + protetor de tela / TV corporativa =====
   Camada de fundo atrás dos cards (cards opacos/legíveis, véu de
   contraste sobre a imagem); protetor é overlay de tela cheia dentro
   do #pm-pdv-app (visível também em fullscreen, cujo elemento é o
   próprio app). Estilos dinâmicos (cor/imagem) via CSSOM no JS —
   style-src da base não tem 'unsafe-inline', mas CSSOM é permitido. */
#pm-pdv-app { position:relative; isolation:isolate; }
#pm-pdv-app .pm-pdv-fundo { position:absolute; inset:0; z-index:0; pointer-events:none;
  border-radius:18px; overflow:hidden;
  background:linear-gradient(140deg,var(--mapos-primary-tint,#feeee7) 0%,var(--mapos-surface-subtle,#f6f5f9) 55%,var(--mapos-bg,#f6f5f9) 100%); }
html.dark #pm-pdv-app .pm-pdv-fundo, body.dark #pm-pdv-app .pm-pdv-fundo {
  background:linear-gradient(140deg,var(--mapos-primary-tint,#391f26) 0%,var(--mapos-surface-subtle,#1b1430) 55%,var(--mapos-bg,#100a1e) 100%); }
#pm-pdv-app .pm-pdv-fundo::after { content:""; position:absolute; inset:0;
  background:linear-gradient(180deg,rgba(255,255,255,.34),rgba(255,255,255,.10) 45%,rgba(255,255,255,.30)); }
html.dark #pm-pdv-app .pm-pdv-fundo::after, body.dark #pm-pdv-app .pm-pdv-fundo::after {
  background:linear-gradient(180deg,rgba(10,6,24,.42),rgba(10,6,24,.16) 45%,rgba(10,6,24,.40)); }
#pm-pdv-app.pm-pdv-fundo-imagem .pm-pdv-fundo::after {
  background:linear-gradient(180deg,rgba(12,8,28,.30),rgba(12,8,28,.14) 45%,rgba(12,8,28,.34)); }
#pm-pdv-app > *:not(.pm-pdv-fundo):not(.pm-pdv-protetor):not(.pm-pdv-modal-overlay) { position:relative; z-index:1; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card, #pm-pdv-app .pm-pdv-statusbar { background:var(--pm-card) !important; }
#pm-pdv-app .pm-pdv-protetor { position:fixed; inset:0; z-index:2000; overflow:hidden;
  background:linear-gradient(150deg,#052e16 0%,#14532d 48%,#1d4ed8 130%); color:#fff;
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif; cursor:pointer; }
#pm-pdv-app .pm-pdv-protetor[hidden] { display:none; }
#pm-pdv-app .pm-pdv-protetor-midia { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; }
#pm-pdv-app .pm-pdv-protetor-midia img, #pm-pdv-app .pm-pdv-protetor-midia video {
  width:100%; height:100%; object-fit:cover; display:block; }
#pm-pdv-app .pm-pdv-protetor-midia::after { content:""; position:absolute; inset:0;
  background:linear-gradient(180deg,rgba(5,10,24,.34),transparent 38%,transparent 62%,rgba(5,10,24,.48)); }
#pm-pdv-app .pm-pdv-protetor-texto { position:relative; z-index:1; max-width:min(920px,92vw); text-align:center;
  padding:32px; overflow-wrap:anywhere; }
#pm-pdv-app .pm-pdv-protetor-texto h2 { font-size:clamp(34px,6vw,72px); line-height:1.08; margin:0 0 16px; font-weight:800;
  text-shadow:0 4px 28px rgba(0,0,0,.45); }
#pm-pdv-app .pm-pdv-protetor-texto p { font-size:clamp(20px,3.2vw,36px); line-height:1.35; margin:0; font-weight:600;
  text-shadow:0 3px 20px rgba(0,0,0,.45); white-space:pre-line; }
#pm-pdv-app .pm-pdv-protetor-promo { background:linear-gradient(150deg,#b45309,#db2777 70%,#7c3aed); }
#pm-pdv-app .pm-pdv-protetor-info { position:absolute; left:0; right:0; bottom:0; z-index:2; text-align:center;
  padding:20px 16px calc(20px + env(safe-area-inset-bottom)); pointer-events:none; }
#pm-pdv-app .pm-pdv-protetor-empresa { font-size:clamp(20px,3vw,34px); font-weight:800; letter-spacing:.4px;
  text-shadow:0 3px 18px rgba(0,0,0,.55); overflow-wrap:anywhere; }
#pm-pdv-app .pm-pdv-protetor-relogio { font-size:clamp(52px,10vw,120px); font-weight:800; line-height:1.02;
  font-variant-numeric:tabular-nums; text-shadow:0 5px 32px rgba(0,0,0,.55); }
#pm-pdv-app .pm-pdv-protetor-data { font-size:clamp(16px,2.4vw,24px); font-weight:600; opacity:.94;
  text-shadow:0 2px 14px rgba(0,0,0,.55); }
#pm-pdv-app .pm-pdv-protetor-dica { margin:14px 0 0; font-size:15px; font-weight:600; opacity:.88;
  text-shadow:0 2px 12px rgba(0,0,0,.55); }
#pm-pdv-app .pm-pdv-fundo-previa { position:relative; min-height:150px; border:1px solid var(--pm-border);
  border-radius:14px; overflow:hidden; display:flex; align-items:flex-end; padding:12px;
  background:linear-gradient(140deg,var(--mapos-primary-tint,#feeee7),var(--mapos-surface-subtle,#f6f5f9)); }
#pm-pdv-app .pm-pdv-fundo-previa::after { content:""; position:absolute; inset:0;
  background:linear-gradient(180deg,rgba(255,255,255,.30),rgba(255,255,255,.08) 45%,rgba(255,255,255,.28)); }
#pm-pdv-app .pm-pdv-fundo-previa-card { position:relative; z-index:1; background:var(--pm-card); color:var(--pm-text);
  border:1px solid var(--pm-border); border-radius:12px; padding:12px 16px; font-weight:700;
  box-shadow:0 4px 16px rgba(31,22,51,.16); }
#pm-pdv-app .pm-pdv-cor-linha { display:grid; grid-template-columns:minmax(0,1fr) 54px; gap:10px; align-items:end; }
#pm-pdv-app .pm-pdv-cor-linha input[type="color"] { padding:4px !important; height:48px; cursor:pointer; }
@media (prefers-reduced-motion:reduce) { #pm-pdv-app .pm-pdv-protetor * { transition:none !important; animation:none !important; } }
@media print { #pm-pdv-app .pm-pdv-fundo, #pm-pdv-app .pm-pdv-protetor { display:none !important; } }

/* ===== v1.1.0: PDV offline (fila/sync na barra de status) ===== */
#pm-pdv-app .pm-pdv-sb-btn { padding:4px 12px !important; border:1px solid var(--pm-border,#ddd) !important; border-radius:999px !important;
  background:var(--pm-subtle,#f6f5f9) !important; color:var(--pm-text,#222); font:inherit; font-size:13px;
  font-weight:700; cursor:pointer; }
#pm-pdv-app .pm-pdv-sb-btn:hover { filter:brightness(1.05); }
#pm-pdv-app .pm-pdv-offline-info { font-size:13px; font-weight:600; color:var(--pm-warning-ink,#8a5207); margin:0 0 10px; }
#pm-pdv-app .pm-pdv-offline-info:empty { display:none; }

/* ===== v1.2.0: cliente só no pagamento + botão Inserir visível =====
   Resultado de busca (produto/cliente) é linha com botão de ação
   explícito ("Inserir"/"Selecionar") — antes a linha inteira era um
   botão sem rótulo de ação e o operador não via como inserir.
   Destaque .pm-pdv-selecionado = navegação por setas (sem mouse). */
#pm-pdv-app .pm-pdv-resultado { cursor:default; }
#pm-pdv-app .pm-pdv-resultado-info { flex:1 1 auto; min-width:0; }
#pm-pdv-app .pm-pdv-resultado-preco { color:var(--pm-success-ink); font-size:19px; font-weight:800;
  font-variant-numeric:tabular-nums; white-space:nowrap; }
#pm-pdv-app .pm-pdv-btn-inserir { flex:0 0 auto; padding:10px 18px !important; border:0 !important; border-radius:10px !important;
  background:linear-gradient(160deg,#22c55e,var(--pm-verde) 60%,#15803d) !important; color:#fff;
  font:inherit; font-size:15px; font-weight:800; text-transform:uppercase; letter-spacing:.3px;
  cursor:pointer; box-shadow:0 4px 12px rgba(22,163,74,.35); }
#pm-pdv-app .pm-pdv-btn-inserir:hover { filter:brightness(1.08); }
#pm-pdv-app .pm-pdv-btn-selecionar { background:linear-gradient(160deg,#14b8a6,var(--pm-teal) 60%,#0f766e) !important;
  box-shadow:0 4px 12px rgba(13,148,136,.35); }
#pm-pdv-app .pm-pdv-resultado.pm-pdv-selecionado { background:var(--pm-primary-tint) !important;
  box-shadow:inset 4px 0 0 var(--pm-azul); }
#pm-pdv-app .pm-pdv-btn-inserir:focus-visible, #pm-pdv-app .pm-pdv-pag-cab:focus-visible,
#pm-pdv-app .pm-pdv-btn:focus-visible, #pm-pdv-app .pm-pdv-fav:focus-visible,
#pm-pdv-app .pm-pdv-btn-importar:focus-visible {
  outline:3px solid var(--pm-ring,#3B82F6); outline-offset:2px; }
/* Cliente compacto dentro do card de pagamento (não ocupa a tela
   principal); resultados abrem PARA BAIXO sobre as formas. */
#pm-pdv-app .pm-pdv-cliente-pagamento { flex:0 0 auto; border:2px solid var(--pm-teal) !important;
  border-radius:14px !important; padding:10px 12px !important; margin:0 0 12px !important; background:var(--pm-subtle) !important; }
#pm-pdv-app .pm-pdv-cliente-pagamento label { font-size:14px !important; font-weight:700 !important; margin:0 0 6px !important; }
#pm-pdv-app .pm-pdv-cliente-pagamento .pm-pdv-cliente-info { margin:6px 0 0; font-size:13px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-cliente-resultados {
  top:calc(100% + 6px); bottom:auto; max-height:38dvh; z-index:40; }
@media (max-height:700px) {
  #pm-pdv-app .pm-pdv-cliente-pagamento { padding:8px 10px; margin-bottom:8px; }
}

/* ===== v1.2.0: admin compacto (sem rolagem excessiva) + instalador =====
   Nav de seções fixa no topo, seções recolhíveis (<details>) e card
   do instalador em destaque. Caixa continua 100dvh sem rolagem. */
#pm-pdv-app .pm-pdv-admin-nav { position:sticky; top:8px; z-index:20; display:flex !important; flex-wrap:wrap; gap:8px;
  margin:0 0 16px !important; padding:10px 12px !important; border-radius:14px !important; background:var(--pm-card) !important;
  border:1px solid var(--pm-border) !important; box-shadow:0 4px 16px rgba(31,22,51,.10); }
#pm-pdv-app .pm-pdv-admin-nav a { padding:8px 14px; border-radius:999px; background:var(--pm-subtle);
  color:var(--pm-text); font-size:14px; font-weight:700; text-decoration:none; }
#pm-pdv-app .pm-pdv-admin-nav a:hover { background:var(--pm-primary-tint); }
#pm-pdv-app details.pm-pdv-recolhivel > summary { cursor:pointer; list-style:none; }
#pm-pdv-app details.pm-pdv-recolhivel > summary::-webkit-details-marker { display:none; }
#pm-pdv-app details.pm-pdv-recolhivel > summary h3 { margin:0 !important; }
#pm-pdv-app details.pm-pdv-recolhivel > summary h3::after { content:"▸ abrir"; margin-left:auto !important;
  font-size:13px !important; font-weight:700 !important; color:var(--pm-muted); }
#pm-pdv-app details.pm-pdv-recolhivel[open] > summary { margin-bottom:14px; }
#pm-pdv-app details.pm-pdv-recolhivel[open] > summary h3::after { content:"▾ recolher"; }
#pm-pdv-app details.pm-pdv-recolhivel > summary:focus-visible { outline:3px solid var(--pm-ring,#3B82F6); outline-offset:2px; border-radius:8px; }

/* ===== v1.3.0: caixa sem cortes + cliente oculto + pagamento compacto =====
   Pedido do Edgar: campos ainda cortavam em resoluções comuns.
   Causas corrigidas: (1) min-height:500px do app + card de pagamento
   com overflow:hidden cortava Finalizar/Cancelar em tela baixa;
   (2) cliente sempre visível e formas em cartões grandes empurravam
   o rodapé do pagamento para fora da coluna. Agora: app encolhe de
   verdade (min-height:0, filhos flexíveis), cliente oculto por
   padrão (só F7/botão discreto ou quando necessário), pagamentos em
   linhas compactas (forma + valor lado a lado) e a grade de itens
   ganha a largura/altura liberadas — só ela rola internamente
   (pagamentos só rolam por dentro em altura extrema, nunca cortam). */
#pm-pdv-app[data-pagina="caixa"] { height:calc(100dvh - 118px); min-height:0; padding:4px !important; }
body.pm-pdv-standalone #pm-pdv-app[data-pagina="caixa"] { height:100dvh; padding:8px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa { margin:0 0 8px !important; padding:8px 14px !important; gap:8px 14px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-title { font-size:21px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-sub { display:inline !important; font-size:13px; margin:0 0 0 10px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-status-pill { margin:2px 0 0 10px; padding:2px 10px; font-size:12px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-actions { gap:6px; flex-wrap:nowrap; overflow-x:auto; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { padding:7px 11px !important; font-size:12px; white-space:nowrap; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout {
  grid-template-columns:minmax(0,1.95fr) minmax(272px,.72fr); gap:10px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-col { gap:10px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card { padding:10px 12px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card h3 { font-size:15px !important; margin:0 0 7px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar { padding:8px 14px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar svg { width:22px !important; height:22px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar .pm-pdv-importar-titulo { font-size:15px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar .pm-pdv-importar-sub { font-size:12px; margin-top:1px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-busca input { font-size:17px; padding:10px 14px !important; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-busca-info { margin:4px 0 0; font-size:13px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-busca-info:empty { display:none; }
/* Itens com mais espaço: linhas mais baixas = mais itens visíveis. */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table { font-size:15px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table th,
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table td { padding:5px 8px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table td:first-child { font-size:15px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table input { padding:5px 6px !important; font-size:15px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-table .pm-pdv-num strong { font-size:16px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-itens-vazio { margin:6px 0 0; font-size:13px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-total-linha { font-size:15px; padding:3px 0; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-desconto-row input { width:132px !important; padding:6px 10px !important; font-size:16px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-total-geral { margin-top:6px; padding:8px 16px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-total { font-size:clamp(28px,3.6vw,42px); }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-total-geral .pm-pdv-total-rotulo { font-size:14px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-desconto-info { margin:4px 0 0; font-size:12px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-desconto-info:empty { display:none; }
/* Pagamento compacto: uma linha por forma (botão da forma + valor). */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento > h3 { display:flex !important; align-items:center; gap:8px; }
#pm-pdv-app .pm-pdv-btn-cliente { margin-left:auto !important; padding:5px 12px !important; border:1px solid var(--pm-teal) !important;
  border-radius:999px !important; background:transparent !important; color:var(--pm-teal); font:inherit; font-size:12px;
  font-weight:800; text-transform:uppercase; letter-spacing:.3px; cursor:pointer; white-space:nowrap;
  max-width:62%; overflow:hidden; text-overflow:ellipsis; }
#pm-pdv-app .pm-pdv-btn-cliente:hover { background:var(--pm-primary-tint) !important; }
#pm-pdv-app .pm-pdv-cliente-pagamento[hidden] { display:none !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-cliente-pagamento { padding:8px 10px; margin:0 0 8px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-cliente-pagamento input { padding:8px 10px !important; font-size:15px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos {
  grid-template-columns:1fr; gap:6px; margin-bottom:6px;
  flex:0 1 auto; min-height:0; overflow-y:auto; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-pag-linha {
  display:grid; grid-template-columns:minmax(0,1fr) 118px; align-items:center;
  gap:6px 8px; padding:5px 6px; border-width:1px; border-radius:11px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-pag-cab { padding:7px 9px; font-size:13px; gap:7px; min-width:0; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-pag-cab svg { width:18px; height:18px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-pag-cab > span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-pag-linha > input {
  font-size:17px; padding:7px 9px !important; width:118px !important; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-recebido {
  grid-column:1 / -1; display:flex; align-items:center; gap:8px; font-size:12px; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-recebido input {
  margin:0 0 0 auto !important; width:118px !important; font-size:15px; padding:6px 9px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-pag-dica { display:none; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-offline-info { margin:0 0 4px; font-size:12px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-restante { font-size:17px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-restante > span:last-child { font-size:21px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-troco { font-size:16px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-troco > span:last-child { font-size:20px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento > .pm-pdv-muted { font-size:11px; line-height:1.35; margin:4px 0 8px !important; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-btn-finalizar { padding:13px 12px !important; font-size:17px; margin-bottom:8px !important; }
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-btn-cancelar-venda { padding:10px 12px !important; font-size:14px; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-statusbar { margin-top:6px; padding:4px 10px; font-size:12px; gap:2px 12px; }
#pm-pdv-app[data-pagina="caixa"] .pm-info-rodape { margin-top:4px; font-size:10px; }
/* Altura comum de notebook (768/720): secundário some antes de cortar. */
@media (max-height:900px) {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-favoritos,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-vendas { display:none !important; }
}
@media (max-height:780px) {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-atalhos,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar .pm-pdv-importar-sub,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento > .pm-pdv-muted { display:none !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-title { font-size:18px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-sub { display:none !important; }
}
@media (max-width:1020px) {
  #pm-pdv-app[data-pagina="caixa"] { height:calc(100dvh - 104px); }
  body.pm-pdv-standalone #pm-pdv-app[data-pagina="caixa"] { height:100dvh; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout { grid-template-columns:minmax(0,1.55fr) minmax(248px,.8fr); }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-table th:nth-child(4),
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-table td:nth-child(4) { display:none !important; }
}
/* Celular: empilha sem rolar a página — itens flexíveis no meio,
   pagamento compacto embaixo (formas em 2 colunas, totais em linha,
   finalizar/cancelar lado a lado). Só a grade de itens rola. */
@media (max-width:640px) {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout {
    grid-template-columns:minmax(0,1fr); grid-template-rows:auto minmax(0,1fr) auto; gap:8px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa { padding:7px 10px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-title { font-size:17px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-sub,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-status-pill { display:none !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-importar { gap:8px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar { padding:7px 10px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-busca h3,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-itens h3 { display:none !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-table th:nth-child(3),
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-table td:nth-child(3) { display:none !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento {
    display:grid !important; grid-template-columns:2fr 1fr; gap:4px 8px; align-content:start; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento > h3,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-cliente-pagamento,
  #pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-offline-info { grid-column:1 / -1; }
  #pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos { grid-template-columns:1fr 1fr; }
  #pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-pag-linha { grid-template-columns:minmax(0,1fr) 86px; }
  #pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-pag-linha > input { width:86px !important; font-size:15px; }
  #pm-pdv-app[data-pagina="caixa"] #pm-pdv-pagamentos .pm-pdv-recebido input { width:86px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento > .pm-pdv-muted { display:none !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-pagamento .pm-pdv-total-linha { font-size:13px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-restante > span:last-child { font-size:17px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-troco > span:last-child { font-size:16px; }
  #pm-pdv-app[data-pagina="caixa"] #pm-pdv-btn-finalizar { margin:0 !important; padding:11px 8px !important; font-size:15px; }
  #pm-pdv-app[data-pagina="caixa"] #pm-pdv-btn-cancelar-venda { padding:11px 6px !important; font-size:12px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-info-rodape { display:none; }
}

/* ===== v1.4.0: comunicação caixa ↔ TV/administrador =====
   Botão Chamar (F10) na faixa e banner de mensagem do administrador
   no fluxo, logo abaixo da faixa: empurra a grade (que encolhe,
   min-height:0) em vez de cobrir itens/pagamento, não rouba o foco
   e some ao expirar/confirmar/recusar/fechar. Tema da base. */
#pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-chamar { background:var(--pm-laranja) !important; border-color:rgba(255,255,255,.65) !important; color:#3b2403; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-chamar:hover { background:#fbbf24 !important; }
#pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-chamar:disabled { opacity:.55; cursor:wait; }
#pm-pdv-app .pm-pdv-msg-banner { flex:0 0 auto; display:flex; gap:12px; align-items:center;
  margin:0 0 10px; padding:9px 14px; border-radius:12px; border:1px solid var(--pm-laranja);
  border-left:8px solid var(--pm-laranja); background:var(--pm-warning-soft); color:var(--pm-text);
  box-shadow:0 4px 14px rgba(120,70,0,.18); }
#pm-pdv-app .pm-pdv-msg-banner[hidden] { display:none; }
#pm-pdv-app .pm-pdv-msg-texto { flex:1 1 auto; min-width:0; font-size:15px; line-height:1.35; }
#pm-pdv-app .pm-pdv-msg-texto strong { font-size:16px; }
#pm-pdv-app .pm-pdv-msg-meta { display:block; font-size:12px; font-weight:600; color:var(--pm-warning-ink); margin-top:2px; }
#pm-pdv-app .pm-pdv-msg-acoes { flex:0 0 auto; display:flex; gap:8px; flex-wrap:wrap; }
#pm-pdv-app .pm-pdv-msg-acoes .pm-pdv-btn { padding:9px 14px !important; font-size:13px; background:var(--pm-card) !important; }
#pm-pdv-app .pm-pdv-motivos-rapidos { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 12px; }
#pm-pdv-app .pm-pdv-motivos-rapidos .pm-pdv-btn { padding:9px 14px !important; font-size:13px; }
@media (max-width:640px) {
  #pm-pdv-app .pm-pdv-msg-banner { flex-wrap:wrap; padding:8px 10px; }
  #pm-pdv-app .pm-pdv-msg-texto { flex-basis:100%; font-size:14px; }
  #pm-pdv-app .pm-pdv-msg-acoes .pm-pdv-btn { flex:1 1 auto; padding:8px 10px !important; }
}

/* v1.4.1: campo de valor/quantidade recusado na validação de envio */
.pm-pdv-campo-invalido {
  outline: 2px solid #dc2626 !important;
  outline-offset: 1px;
  border-color: #dc2626 !important;
}

/* ===== v1.5.0: cobrança em modal amplo + avisos fora do pagamento =====
   O card de pagamento mora no modal de cobrança (mais espaço p/
   formas/valores/troco/cliente/crediário); na coluna fica só o
   resumo com o botão Cobrar. Avisos de cache/atualização/sincronização/
   offline vivem SÓ na barra de status e na área de mensagens
   (#pm-pdv-feedback, abaixo da faixa) — nunca sobre pagamento/itens,
   sem cobrir a operação nem roubar o foco. */
#pm-pdv-app .pm-pdv-cobranca-modal { width:min(980px,96vw) !important; max-width:980px; max-height:94dvh;
  overflow-y:auto; border-top:8px solid var(--pm-laranja) !important; padding:20px 22px !important; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-card-pagamento { flex:none; min-height:0;
  overflow:visible; margin:0 !important; box-shadow:none; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos { grid-template-columns:1fr 1fr; gap:14px; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos .pm-pdv-pag-linha { padding:14px; gap:10px; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos .pm-pdv-pag-linha > input { font-size:24px; padding:13px !important; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos .pm-pdv-recebido input { font-size:21px; padding:11px !important; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-cliente-resultados { top:calc(100% + 6px); bottom:auto; }
#pm-pdv-app .pm-pdv-cobranca-total { display:flex; justify-content:space-between; align-items:baseline;
  gap:16px; flex-wrap:wrap; margin:0 0 12px; }
#pm-pdv-app .pm-pdv-cobranca-total strong { font-size:clamp(30px,5vw,46px); font-weight:800; }
#pm-pdv-app .pm-pdv-cobranca-atalhos { display:flex; flex-wrap:wrap; gap:6px 16px; margin-top:12px;
  font-size:13px; color:var(--pm-muted); }
#pm-pdv-app .pm-pdv-card-cobranca-resumo { border-top:6px solid var(--pm-laranja) !important; }
#pm-pdv-app .pm-pdv-resumo-total { font-size:clamp(28px,3.6vw,40px); font-weight:800; line-height:1.1; }
#pm-pdv-app #pm-pdv-offline-info { color:var(--pm-warning-ink,#8a5207); }
#pm-pdv-app .pm-pdv-area-mensagens { flex:0 0 auto; }
@media (max-width:640px) {
  #pm-pdv-app .pm-pdv-cobranca-modal { width:100vw; max-height:100dvh; border-radius:0; padding:14px; }
  #pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos { grid-template-columns:1fr; }
}

/* ===== v1.6.3: solicitação discreta na barra de status, barra fina,
   cobrança compacta sem rolagem e PDV horizontal no móvel ===== */
/* Barra de status fina: uma linha só (rola na horizontal se faltar
   espaço), texto compacto; conexão/cache/logs/mensagens legíveis. */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-statusbar { flex-wrap:nowrap; overflow-x:auto; overflow-y:hidden;
  scrollbar-width:thin; margin-top:4px !important; padding:2px 8px !important; font-size:11px; line-height:1.3; gap:2px 10px;
  border-radius:8px !important; white-space:nowrap; }
#pm-pdv-app .pm-pdv-statusbar .pm-pdv-sb-item { white-space:nowrap; flex:0 0 auto; }
#pm-pdv-app .pm-pdv-statusbar .pm-pdv-sb-btn { flex:0 0 auto; padding:1px 8px !important; font-size:11px; line-height:1.5; }
#pm-pdv-app[data-pagina="caixa"] .pm-info-rodape { margin-top:2px; font-size:10px; line-height:1.3; }
/* Solicitar (ajuda/troco/gerente): botão discreto na barra de status,
   painel compacto logo acima dela — sem modal chamativo. */
#pm-pdv-app .pm-pdv-sb-chamar { font-weight:700; }
#pm-pdv-app .pm-pdv-sb-solicitacao { font-weight:700; }
#pm-pdv-app .pm-pdv-chamar-painel { flex:0 0 auto; display:flex !important; flex-wrap:wrap; align-items:center; gap:6px;
  margin-top:4px !important; padding:6px 10px !important; border:1px solid var(--pm-border) !important; border-radius:10px !important;
  background:var(--pm-card) !important; font-size:12px; }
#pm-pdv-app .pm-pdv-chamar-painel[hidden] { display:none !important; }
#pm-pdv-app .pm-pdv-chamar-painel .pm-pdv-chamar-rotulo { font-weight:700; color:var(--pm-muted); }
#pm-pdv-app .pm-pdv-chamar-painel .pm-pdv-chip { padding:4px 10px !important; border:1px solid var(--pm-border) !important;
  border-radius:999px !important; background:var(--pm-subtle) !important; color:var(--pm-text); font:inherit; font-size:12px;
  font-weight:600; cursor:pointer; }
#pm-pdv-app .pm-pdv-chamar-painel .pm-pdv-chip:hover { filter:brightness(1.05); border-color:var(--pm-laranja) !important; }
#pm-pdv-app .pm-pdv-chamar-painel input { flex:1 1 160px; min-width:120px; padding:5px 9px !important; font-size:13px; }
#pm-pdv-app .pm-pdv-chamar-painel .pm-pdv-btn { padding:5px 12px !important; font-size:12px; }
#pm-pdv-app .pm-pdv-chamar-erro { flex-basis:100%; color:var(--pm-danger-ink); font-weight:600; }
#pm-pdv-app .pm-pdv-chamar-erro:empty { display:none; }
/* Aviso de girar: só em retrato estreito; a operação continua. */
#pm-pdv-app .pm-pdv-girar { display:none; }
@media (orientation:portrait) and (max-width:900px) {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-girar { flex:0 0 auto; display:flex; align-items:center; gap:8px;
    margin:0 0 6px; padding:5px 10px; border-radius:8px; font-size:12px; font-weight:600;
    background:var(--pm-warning-soft); color:var(--pm-warning-ink); border:1px solid var(--pm-laranja); }
}
/* Cobrança compacta SEM rolagem: campos/espaçamentos menores e
   proporcionais à altura (dvh) p/ formas, valores e botões caberem
   inteiros no PC e no celular (horizontal). */
#pm-pdv-app .pm-pdv-modal-overlay { padding:8px !important; }
#pm-pdv-app .pm-pdv-cobranca-modal { width:min(920px,98vw); max-width:920px; max-height:97dvh;
  overflow:hidden; padding:clamp(8px,1.8dvh,16px) clamp(10px,2vw,18px); border-top-width:6px; }
#pm-pdv-app .pm-pdv-cobranca-total { margin:0 0 clamp(4px,1dvh,10px); gap:10px; }
#pm-pdv-app .pm-pdv-cobranca-total h3 { font-size:clamp(16px,2.6dvh,21px) !important; }
#pm-pdv-app .pm-pdv-cobranca-total strong { font-size:clamp(24px,5.2dvh,42px); line-height:1.05; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-card-pagamento { padding:clamp(7px,1.5dvh,13px) 13px !important; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-card-pagamento > h3 { font-size:16px !important; margin:0 0 clamp(4px,1dvh,9px) !important; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos { grid-template-columns:1fr 1fr;
  gap:clamp(5px,1.2dvh,10px); margin-bottom:clamp(4px,1dvh,9px); }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos .pm-pdv-pag-linha {
  padding:clamp(5px,1.2dvh,10px); gap:clamp(3px,.8dvh,7px); border-radius:11px; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-pag-cab { padding:clamp(4px,1dvh,8px) 9px; font-size:13px; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-pag-cab svg { width:17px; height:17px; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos .pm-pdv-pag-linha > input {
  font-size:clamp(16px,2.8dvh,21px); padding:clamp(4px,1.1dvh,9px) 10px !important; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos .pm-pdv-recebido { font-size:12px; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos .pm-pdv-recebido input {
  margin-top:3px !important; font-size:clamp(14px,2.4dvh,18px); padding:clamp(3px,.9dvh,7px) 9px !important; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-pag-dica { margin:0 0 clamp(3px,.8dvh,7px); font-size:11px; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-total-linha { font-size:14px; padding:clamp(1px,.5dvh,4px) 0; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-restante > span:last-child { font-size:clamp(18px,3.4dvh,25px); }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-troco > span:last-child { font-size:clamp(16px,3dvh,22px); }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-card-pagamento > .pm-pdv-muted { font-size:11px; margin:2px 0 clamp(4px,1dvh,8px) !important; }
#pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-btn-finalizar { margin-bottom:clamp(4px,1dvh,9px) !important; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-btn-grande { padding:clamp(7px,1.7dvh,14px) 14px !important;
  font-size:clamp(14px,2.4dvh,18px); border-radius:11px !important; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-cliente-pagamento { padding:7px 10px; margin:0 0 7px; }
#pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-cliente-pagamento input { padding:6px 9px !important; font-size:14px; }
#pm-pdv-app .pm-pdv-cobranca-atalhos { margin-top:clamp(4px,1dvh,9px); font-size:11px; gap:3px 12px; }
/* Importar OS por QR (v1.6.3): câmera quando houver + campo p/ leitor/
   digitar/colar o conteúdo; formato em docs/QR-OS.md. */
#pm-pdv-app .pm-pdv-qr-os { display:flex !important; flex-wrap:wrap; gap:8px; align-items:center; margin:0 0 12px !important;
  padding:9px 11px !important; border:1px dashed var(--pm-teal) !important; border-radius:12px !important; background:var(--pm-subtle) !important; }
#pm-pdv-app .pm-pdv-qr-os[hidden] { display:none; }
#pm-pdv-app .pm-pdv-qr-os .pm-pdv-qr-rotulo { font-weight:700; font-size:13px; }
#pm-pdv-app .pm-pdv-qr-os input { flex:1 1 200px; min-width:150px; padding:8px 10px !important; font-size:14px; }
#pm-pdv-app .pm-pdv-qr-os .pm-pdv-btn { padding:8px 12px !important; font-size:13px; }
#pm-pdv-app .pm-pdv-qr-video { flex-basis:100%; width:100%; max-height:42dvh; border-radius:10px; background:#000; }
#pm-pdv-app .pm-pdv-qr-video[hidden] { display:none; }
#pm-pdv-app .pm-pdv-qr-ajuda { flex-basis:100%; font-size:12px; color:var(--pm-muted); margin:0; }
/* Móvel na horizontal (landscape baixo): faixa e cards compactos,
   secundário some, cobrança em 3 colunas p/ caber sem rolagem. */
@media (orientation:landscape) and (max-height:560px) {
  body.pm-pdv-standalone #pm-pdv-app[data-pagina="caixa"],
  #pm-pdv-app[data-pagina="caixa"]:fullscreen { padding:6px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa { margin:0 0 6px !important; padding:6px 12px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-title { font-size:17px !important; display:inline !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-sub { display:inline !important; font-size:12px; margin:0 0 0 10px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-status-pill { margin:0 0 0 10px; padding:1px 9px; font-size:11px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { padding:6px 10px !important; font-size:12px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout { gap:8px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-col { gap:8px; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card { padding:8px 11px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card h3 { font-size:14px !important; margin:0 0 6px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-busca input { font-size:16px; padding:9px 12px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-btn-importar { padding:7px 11px !important; }
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-atalhos,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-favoritos,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-card-vendas,
  #pm-pdv-app[data-pagina="caixa"] .pm-info-rodape { display:none !important; }
  #pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos { grid-template-columns:repeat(3,1fr); }
  #pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-pag-dica,
  #pm-pdv-app .pm-pdv-cobranca-modal .pm-pdv-card-pagamento > .pm-pdv-muted,
  #pm-pdv-app .pm-pdv-cobranca-atalhos { display:none !important; }
}
@media (max-width:640px) {
  #pm-pdv-app .pm-pdv-cobranca-modal { width:98vw; max-height:97dvh; border-radius:14px; }
  #pm-pdv-app .pm-pdv-cobranca-modal #pm-pdv-pagamentos { grid-template-columns:1fr 1fr; }
}

/* ===== v1.6.4: Retaguarda/configurações compactas em abas =====
   Capturas do Edgar: campos enormes/cortados ("Buscar cliente po"),
   textos longos e rolagem sem fim. Admin agora é compacto no padrão
   da base: uma seção por vez (abas), configuração com sub-abas por
   fieldset, salvar sempre visível, busca de cliente em tamanho normal. */
#pm-pdv-app.pm-pdv-admin { padding:4px 2px 24px !important; font-size:14px; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-faixa { margin:2px 0 10px !important; padding:12px 16px !important; border-radius:14px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-title { font-size:22px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-faixa .pm-pdv-sub { font-size:13px; margin-top:3px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { padding:8px 12px !important; font-size:12px; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-card { padding:14px 16px !important; margin:0 0 12px !important; border-radius:14px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-card h3 { font-size:16px !important; margin:0 0 10px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-muted { font-size:12.5px; line-height:1.45; }
#pm-pdv-app.pm-pdv-admin label { font-size:13px !important; margin:0 0 4px !important; }
#pm-pdv-app.pm-pdv-admin input, #pm-pdv-app.pm-pdv-admin select, #pm-pdv-app.pm-pdv-admin textarea {
  padding:8px 10px !important; font-size:14px; border-radius:9px !important; }
#pm-pdv-app.pm-pdv-admin textarea { min-height:56px; resize:vertical; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-busca input { font-size:14px; padding:8px 10px !important; border-width:1px !important; font-weight:500; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-grid { grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:10px 14px; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-form { gap:10px; }
#pm-pdv-app.pm-pdv-admin fieldset { padding:12px 14px !important; }
#pm-pdv-app.pm-pdv-admin legend { font-size:14px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-btn { padding:8px 13px !important; font-size:12.5px; border-radius:10px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-check { gap:8px; align-self:center; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-check input { width:18px !important; height:18px; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-alert { padding:10px 12px !important; margin:0 0 10px !important; font-size:13.5px; }
#pm-pdv-app.pm-pdv-admin ul { margin:6px 0 10px; padding-left:18px; }
#pm-pdv-app.pm-pdv-admin li { margin:4px 0; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-fundo-previa { min-height:64px; margin-top:8px; }
/* Abas: faixa única rolável na horizontal, sem sobrepor nomes. */
#pm-pdv-app .pm-pdv-admin-nav { flex-wrap:nowrap; overflow-x:auto; overflow-y:hidden;
  scrollbar-width:thin; padding:7px 9px !important; margin:0 0 12px !important; top:4px; }
#pm-pdv-app .pm-pdv-admin-nav a { flex:0 0 auto; white-space:nowrap; padding:7px 13px; font-size:13px; }
#pm-pdv-app .pm-pdv-admin-nav a.pm-pdv-aba-ativa { background:var(--pm-primary) !important; color:var(--pm-on-primary); }
#pm-pdv-app .pm-pdv-aba-oculta { display:none !important; }
@media (max-width:640px) {
  #pm-pdv-app.pm-pdv-admin .pm-pdv-grid { grid-template-columns:1fr 1fr; gap:9px 10px; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-card { padding:12px !important; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-title { font-size:19px !important; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-faixa .pm-pdv-sub { display:none !important; }
}
@media (max-width:430px) { #pm-pdv-app.pm-pdv-admin .pm-pdv-grid { grid-template-columns:1fr; } }

/* ===== v1.6.5: barra de status em 2 partes (Edgar) =====
   1) FIXA: caixa/PDV, online/offline, usuário e turno — sempre
      visíveis, nunca deslizam.
   2) DESLIZANTE: demais informações (banco local, fila, sync, logs,
      mensagens/Solicitar, versão); se não couber, desliza em looping
      e pausa ao passar o mouse, tocar ou focar (botões clicáveis),
      sem roubar foco. Barra fina, uma linha, PC + celular horizontal.
   prefers-reduced-motion: sem deslize, rolagem manual na 2ª parte. */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-statusbar { overflow:hidden; }
#pm-pdv-app .pm-pdv-sb-fixa { flex:0 0 auto; display:inline-flex; align-items:center; gap:2px 10px;
  min-width:0; padding-right:10px; border-right:1px solid var(--pm-border); font-weight:700; }
#pm-pdv-app .pm-pdv-sb-fixa .pm-pdv-sb-item { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
#pm-pdv-app #pm-pdv-sb-caixa { max-width:20ch; }
#pm-pdv-app #pm-pdv-sb-usuario { max-width:22ch; }
#pm-pdv-app .pm-pdv-sb-deslizante { flex:1 1 auto; min-width:0; overflow:hidden; position:relative; }
#pm-pdv-app .pm-pdv-sb-trilha { display:inline-flex; align-items:center; gap:0; white-space:nowrap;
  will-change:transform; }
#pm-pdv-app .pm-pdv-sb-conteudo { display:inline-flex; align-items:center; gap:2px 10px; white-space:nowrap; padding-right:10px; }
#pm-pdv-app .pm-pdv-sb-deslizante.pm-pdv-sb-deslizando .pm-pdv-sb-trilha {
  animation:pm-pdv-sb-deslize var(--pm-sb-duracao,30s) linear infinite; }
#pm-pdv-app .pm-pdv-sb-deslizante:hover .pm-pdv-sb-trilha,
#pm-pdv-app .pm-pdv-sb-deslizante:focus-within .pm-pdv-sb-trilha,
#pm-pdv-app .pm-pdv-sb-deslizante.pm-pdv-sb-pausado .pm-pdv-sb-trilha { animation-play-state:paused; }
@keyframes pm-pdv-sb-deslize { from { transform:translateX(0); } to { transform:translateX(-50%); } }
#pm-pdv-app .pm-pdv-statusbar .pm-pdv-sb-relogio { flex:0 0 auto; margin-left:0; }
@media (prefers-reduced-motion: reduce) {
  #pm-pdv-app .pm-pdv-sb-deslizante { overflow-x:auto; overflow-y:hidden; scrollbar-width:thin; }
  #pm-pdv-app .pm-pdv-sb-deslizante .pm-pdv-sb-trilha { animation:none !important; transform:none !important; }
}

/* ===== v1.6.6: editor de layout do comprovante + prévia bobina ===== */
#pm-pdv-app .pm-pdv-comprovante-previa-wrap { position:sticky; top:8px; }
#pm-pdv-app .pm-pdv-bobina { width:76mm; max-width:100%; margin:0 auto; padding:3mm;
  background:#fff; color:#000; font-family:'Courier New',monospace; font-size:12px;
  line-height:1.35; overflow-wrap:anywhere; border:1px solid var(--mapos-border,#ccc);
  border-radius:2px; box-shadow:0 2px 10px rgba(0,0,0,.18); }
#pm-pdv-app .pm-pdv-bobina.pm-pdv-cupom-58 { width:54mm; font-size:11px; }
#pm-pdv-app .pm-pdv-bobina.pm-pdv-cupom-fonte-compacto { font-size:10.5px; line-height:1.25; }
#pm-pdv-app .pm-pdv-bobina.pm-pdv-cupom-58.pm-pdv-cupom-fonte-compacto { font-size:9.5px; }
#pm-pdv-app .pm-pdv-bobina.pm-pdv-cupom-fonte-grande { font-size:14px; line-height:1.45; }
#pm-pdv-app .pm-pdv-bobina.pm-pdv-cupom-58.pm-pdv-cupom-fonte-grande { font-size:12.5px; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-centro { text-align:center; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-linha { display:flex; justify-content:space-between; gap:8px; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-logo { max-width:60%; max-height:18mm; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-qr { width:28mm; height:28mm; }
#pm-pdv-app .pm-pdv-bobina.pm-pdv-cupom-58 .pm-pdv-cupom-qr { width:26mm; height:26mm; }
/* QR + informações ao lado (v1.6.10): 80 mm lado a lado; 58 mm empilha. */
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-qr-bloco { display:flex; gap:3mm; align-items:center; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-qr-img { flex:0 0 auto; text-align:center; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-qr-sem { display:inline-flex; align-items:center; justify-content:center;
  width:28mm; height:28mm; border:1px dashed #000; font-weight:700; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-qr-info { flex:1 1 auto; min-width:0; overflow-wrap:anywhere; line-height:1.4; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-qr-codigo { font-size:9px; overflow-wrap:anywhere; }
#pm-pdv-app .pm-pdv-bobina.pm-pdv-cupom-58 .pm-pdv-cupom-qr-bloco { flex-direction:column; gap:1.5mm; text-align:center; }
#pm-pdv-app .pm-pdv-bobina.pm-pdv-cupom-58 .pm-pdv-cupom-qr-sem { width:26mm; height:26mm; }
/* Prévia na central de configurações: raiz sem o respiro da tela. */
#pm-pdv-app[data-pagina="central-previa"] { padding:0; margin:0; max-width:none; }
#pm-pdv-app .pm-pdv-bobina .pm-pdv-cupom-corte { text-align:center; margin:10px 0; }
#pm-pdv-app .pm-pdv-bobina hr { border:0; border-top:1px dashed #000; margin:6px 0; }
@media (max-width:900px) {
  #pm-pdv-app .pm-pdv-comprovante-previa-wrap { position:static; }
}

/* ===== v1.6.7: chamadas cliente x supervisor + emergência, barra
   de status FIXA na viewport (rodapé do sistema do caixa, fora do
   layout: não rola, não é cortada por modal/protetor) e caixa SEM
   créditos/rodapé de integração (exceção do Edgar; Retaguarda mantém). */
#pm-pdv-app[data-pagina="caixa"] { padding-bottom:38px !important; }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-statusbar {
  position:fixed; left:0; right:0; bottom:0; z-index:3000; margin:0;
  border-radius:0; border-left:0; border-right:0; border-bottom:0;
  padding:3px 10px calc(3px + env(safe-area-inset-bottom));
  box-shadow:0 -4px 16px rgba(0,0,0,.18); }
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-chamar-painel {
  position:fixed; left:8px; right:8px; bottom:40px; z-index:3001; margin:0 !important;
  box-shadow:0 12px 34px rgba(0,0,0,.30); }
#pm-pdv-app .pm-pdv-chamar-grupo { display:inline-flex; flex-wrap:wrap; align-items:center; gap:6px; }
#pm-pdv-app .pm-pdv-chamar-cliente { background:var(--pm-verde); border-color:#15803d; color:#fff; font-weight:800; }
#pm-pdv-app .pm-pdv-chip-emergencia { background:var(--pm-vermelho); border-color:#991b1b; color:#fff; font-weight:800; }
#pm-pdv-app .pm-pdv-chip kbd { font:inherit; font-size:11px; opacity:.85; }
#pm-pdv-app .pm-pdv-chamar-confirmar { flex-basis:100%; display:flex; flex-wrap:wrap; align-items:center; gap:8px;
  padding:8px 10px; border-radius:10px; background:var(--pm-danger-soft); color:var(--pm-danger-ink); font-weight:700; }
#pm-pdv-app .pm-pdv-chamar-confirmar[hidden] { display:none; }
#pm-pdv-app .pm-pdv-msg-banner.pm-pdv-msg-emergencia {
  border-color:var(--pm-vermelho); border-left-color:var(--pm-vermelho);
  background:var(--pm-danger-soft); }

/* Caixa fechado (v1.6.15): SÓ opções de caixa fechado — abrir
   caixa, configurações locais (app local) e sair. Nada de
   operação/venda/itens/pagamento visível ou acessível (botões da
   faixa, Solicitar/Fila/Logs/Sincronizar da barra, modais de
   cobrança/importação/chamada e banner somem; atalhos de operação
   são barrados no JS). A barra de status continua só informando
   (caixa/conexão/usuário/turno), sem botões. */
#pm-pdv-app.pm-pdv-caixa-fechado .pm-pdv-header .pm-pdv-actions,
#pm-pdv-app.pm-pdv-caixa-fechado #pm-pdv-venda,
#pm-pdv-app.pm-pdv-caixa-fechado #pm-pdv-cobranca-modal,
#pm-pdv-app.pm-pdv-caixa-fechado #pm-pdv-import-modal,
#pm-pdv-app.pm-pdv-caixa-fechado #pm-pdv-chamar-painel,
#pm-pdv-app.pm-pdv-caixa-fechado #pm-pdv-msg-banner,
#pm-pdv-app.pm-pdv-caixa-fechado .pm-pdv-statusbar .pm-pdv-sb-btn { display:none !important; }
@media print {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-statusbar,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-chamar-painel { display:none !important; }
}

/* Conferência de fechamentos / Redução Z (v1.6.16) */
#pm-pdv-app .pm-pdv-fech-detalhe-box { margin-top:8px; padding:10px 12px; border:1px solid var(--pm-border); border-radius:10px; background:var(--pm-subtle); overflow-wrap:anywhere; }
#pm-pdv-app .pm-pdv-fech-detalhe-box h4 { margin:10px 0 4px; font-size:13px; }

/* Regras que só existiam no CSS embutido do caixa (auditoria de
   layout v1.6.19): unificadas no arquivo canônico. */
#pm-pdv-app .pm-pdv-card-config { border-top:6px solid var(--pm-teal) !important; }
#pm-pdv-app .pm-pdv-card-instalador { border-top:6px solid var(--pm-verde) !important; }
#pm-pdv-app .pm-pdv-btn-instalador { font-size:16px; padding:16px 22px !important; }
#pm-pdv-app .pm-pdv-instalador-lista { list-style:none; margin:0 0 8px; padding:0; display:grid; gap:8px; }
#pm-pdv-app .pm-pdv-instalador-lista li { display:flex; flex-wrap:wrap; gap:10px; align-items:center;
  justify-content:space-between; padding:10px 12px; border:1px solid var(--pm-border);
  border-radius:12px; background:var(--pm-subtle); min-width:0; overflow-wrap:anywhere; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-btn-instalador { font-size:14px; padding:11px 16px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-instalador-lista li { padding:8px 10px; gap:8px; }
#pm-pdv-app .pm-pdv-config-abas { display:flex; flex-wrap:nowrap; overflow-x:auto; gap:6px;
  margin:0 0 10px; padding-bottom:2px; scrollbar-width:thin; max-width:100%; }
#pm-pdv-app .pm-pdv-config-abas button { flex:0 0 auto; white-space:nowrap; padding:6px 12px !important;
  border:1px solid var(--pm-border) !important; border-radius:999px !important; background:var(--pm-subtle) !important;
  color:var(--pm-text); font:inherit; font-size:12.5px; font-weight:700; cursor:pointer; }
#pm-pdv-app .pm-pdv-config-abas button.pm-pdv-aba-ativa { background:var(--pm-teal) !important; border-color:var(--pm-teal) !important; color:#fff; }
#pm-pdv-app.pm-pdv-admin #pm-pdv-form-config > .pm-pdv-actions {
  position:sticky; bottom:0; padding:10px 0 2px !important; background:var(--pm-card) !important; z-index:5; }
/* Classes usadas e não definidas (auditoria v1.6.19) */
#pm-pdv-app .pm-pdv-item-qtd, #pm-pdv-app .pm-pdv-item-preco,
#pm-pdv-app .pm-pdv-item-desconto { min-width:0; }
#pm-pdv-app .pm-pdv-pag-card { min-width:0; }
#pm-pdv-app .pm-pdv-sb-clone { flex:0 0 auto; }
#pm-pdv-app .pm-pdv-cobranca-titulo { margin:0; }
#pm-pdv-app .pm-pdv-crediario-ponto { display:inline-block !important; width:9px !important; height:9px;
  border-radius:50% !important; vertical-align:middle; margin-right:6px !important; flex:0 0 auto; }
#pm-pdv-app .pm-pdv-crediario-ponto-verde { background:#16a34a !important; }
#pm-pdv-app .pm-pdv-crediario-ponto-amarelo { background:#eab308 !important; }
#pm-pdv-app .pm-pdv-crediario-ponto-vermelho { background:#dc2626 !important; }
@media screen {
  @layer shell {
/* Bordas na cor dos botões do tema (Retaguarda/admin; caixa mantém
     o visual próprio). */
  #pm-pdv-app.pm-pdv-admin .pm-pdv-card,
  #pm-pdv-app.pm-pdv-admin fieldset,
  #pm-pdv-app.pm-pdv-admin .pm-pdv-fech-detalhe-box,
  #pm-pdv-app.pm-pdv-admin .pm-pdv-instalador-lista li,
  #pm-pdv-app.pm-pdv-admin .pm-pdv-resultados {
    border-color:var(--mapos-border,#e5e7eb) !important; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-admin-nav a {
    border:1px solid var(--mapos-border,#e5e7eb) !important; }
  /* Reforço anti-reset da base (layout.css :where(.v5-shell) * com
     !important): propriedades críticas escopadas no wrapper. As
     regras especializadas acima também levam !important (auditoria
     v1.6.19), preservando a cascata/responsivo do caixa. */
  #pm-pdv-app label { display:block !important; margin:0 0 6px !important; }
  #pm-pdv-app .pm-pdv-check { display:flex !important; }
  #pm-pdv-app input, #pm-pdv-app select, #pm-pdv-app textarea {
    border:1px solid var(--pm-input-border) !important;
    border-radius:10px !important; background:var(--pm-input-bg) !important;
    appearance:auto !important; }
  #pm-pdv-app .pm-pdv-busca input { border:2px solid var(--pm-azul) !important; border-radius:14px !important; }
  #pm-pdv-app .pm-pdv-import-busca-linha input { border:2px solid var(--pm-violeta) !important; border-radius:12px !important; }
  #pm-pdv-app .pm-pdv-import-modal[data-tipo="os"] .pm-pdv-import-busca-linha input { border-color:var(--pm-teal) !important; }
  #pm-pdv-app.pm-pdv-admin input, #pm-pdv-app.pm-pdv-admin select,
  #pm-pdv-app.pm-pdv-admin textarea {
    display:block !important; width:100% !important; padding:8px 10px !important; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-check input,
  #pm-pdv-app input[type="checkbox"], #pm-pdv-app input[type="radio"] {
    display:inline-block !important; width:18px !important; padding:0 !important; }
  #pm-pdv-app .pm-pdv-check input { width:20px !important; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-busca input { padding:8px 10px !important; border-width:1px !important; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-cor-linha input[type="color"] { padding:4px !important; }
  /* padding/borda/fundo de cada botão já levam !important na regra
     própria acima (variantes do caixa intactas). */
  #pm-pdv-app .pm-pdv-btn { display:inline-flex !important; appearance:none !important; }
  #pm-pdv-app .pm-pdv-btn-primary { background:var(--pm-primary) !important; border-color:var(--pm-primary) !important; }
  #pm-pdv-app .pm-pdv-btn-success { background:linear-gradient(160deg,#22c55e,var(--pm-verde) 60%,#15803d) !important; border-color:#15803d !important; }
  #pm-pdv-app .pm-pdv-btn-danger { background:linear-gradient(160deg,#ef4444,var(--pm-vermelho) 60%,var(--pm-vermelho-escuro)) !important; }
  #pm-pdv-app .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { background:rgba(255,255,255,.12) !important;
    border-color:rgba(255,255,255,.55) !important; padding:13px 18px !important; }
  #pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-azul { background:var(--pm-azul-claro) !important; }
  #pm-pdv-app .pm-pdv-faixa .pm-pdv-btn-fechar { background:var(--pm-vermelho) !important; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-faixa .pm-pdv-actions .pm-pdv-btn { padding:8px 12px !important; }
  #pm-pdv-app .pm-pdv-grid, #pm-pdv-app .pm-pdv-form, #pm-pdv-app .pm-pdv-layout,
  #pm-pdv-app .pm-pdv-col { display:grid !important; }
  #pm-pdv-app .pm-pdv-actions { display:flex !important; }
  #pm-pdv-app .pm-pdv-card { background:var(--pm-card) !important; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-card { padding:14px 16px !important; margin:0 0 12px !important; border-radius:14px !important; }
  #pm-pdv-app .pm-pdv-config-abas button { padding:6px 12px !important; border-radius:999px !important; }
  #pm-pdv-app .pm-pdv-config-abas button.pm-pdv-aba-ativa { background:var(--pm-teal) !important; }
}
}

/* Mensagens na Retaguarda: histórico rola por dentro (anti-rolagem) */
#pm-pdv-app.pm-pdv-admin .pm-pdv-msg-historico { max-height:46dvh !important; overflow:auto !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important; padding:10px 12px !important; }

/* Linha recém-conferida em destaque (efeito visível da aprovação) */
#pm-pdv-app.pm-pdv-admin .pm-pdv-fech-destaque-linha { outline:3px solid var(--mapos-primary,#F37338) !important;
  outline-offset:2px !important; border-radius:12px !important; }

/* Operadores + senha de acesso do PDV (v1.6.28, Retaguarda):
   lista compacta, borda na cor dos botões do tema, grade que
   empilha no celular sem rolagem lateral. */
#pm-pdv-app.pm-pdv-admin .pm-pdv-operadores-lista { display:grid !important; gap:10px; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-operador { border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:12px !important; padding:12px !important; background:var(--pm-card) !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-operador-cab { display:flex !important; flex-wrap:wrap; gap:6px 10px;
  align-items:center; justify-content:space-between; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-operador-nome { font-weight:700; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-operador-selos { display:flex !important; flex-wrap:wrap; gap:6px; align-items:center; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-operador-form { display:grid !important;
  grid-template-columns:1fr 1fr auto auto; gap:8px; align-items:end; margin-top:10px !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-operador-form label { margin:0 !important; }
@media (max-width:760px) {
  #pm-pdv-app.pm-pdv-admin .pm-pdv-operador-form { grid-template-columns:1fr 1fr; }
  #pm-pdv-app.pm-pdv-admin .pm-pdv-operador-form .pm-pdv-btn { width:100% !important; }
}

/* Conferência: filtros no TOPO da seção (v1.6.31), caixa com
   borda na cor dos botões do tema; grade responsiva já existente
   empilha no celular sem rolagem lateral. */
#pm-pdv-app.pm-pdv-admin .pm-pdv-fech-filtros { border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:12px !important; padding:12px !important; margin:0 0 12px !important;
  background:var(--pm-subtle) !important; }
#pm-pdv-app.pm-pdv-admin .pm-pdv-fech-filtros .pm-pdv-actions { margin-top:10px !important; }

/* Banco local (v1.6.31): botao Baixar agora visivel tambem com caixa
   fechado (preparar offline antes de abrir o turno); borda na cor dos
   botoes do tema, sem style= inline. */
#pm-pdv-app .pm-pdv-statusbar .pm-pdv-sb-btn-banco { border-color:var(--mapos-border,#e5e7eb) !important; }
#pm-pdv-app.pm-pdv-caixa-fechado .pm-pdv-statusbar .pm-pdv-sb-btn-banco { display:inline-block !important; }
#pm-pdv-app .pm-pdv-statusbar .pm-pdv-sb-btn[disabled] { opacity:.55; cursor:wait; }

/* ===== v1.6.39: rodapé do caixa colado embaixo (Edgar) + sem botões
   de importar na tela =====
   Causa do espaço inútil: a barra de status era position:fixed e o
   app reservava padding-bottom:38px p/ ela — dentro do sistema a
   barra flutuava sobre o rodapé da base e a interface encolhia; no
   caixa direto sobrava faixa vazia abaixo/ao redor da barra.
   Agora o caixa é coluna flex de altura total: interface flexível
   (só a grade de itens rola por dentro) e a barra de status é o
   ÚLTIMO item do fluxo, colada na parte inferior, sem reserva de
   espaço e sem depender de fixed (vale no sistema, no caixa direto/
   app instalado, em tela cheia, PC e celular, claro e escuro). */
#pm-pdv-app[data-pagina="caixa"] {
  --pm-pdv-pad:8px;
  display:flex !important; flex-direction:column;
  height:calc(100dvh - 118px); min-height:0; overflow:hidden;
  padding:var(--pm-pdv-pad) var(--pm-pdv-pad) 0 !important;
}
body.pm-pdv-standalone { height:100dvh; overflow:hidden; }
body.pm-pdv-standalone #pm-pdv-app[data-pagina="caixa"] {
  height:100dvh; min-height:0; padding:var(--pm-pdv-pad) var(--pm-pdv-pad) 0 !important;
}
#pm-pdv-app[data-pagina="caixa"]:fullscreen {
  height:100%; min-height:0; overflow:hidden;
  padding:var(--pm-pdv-pad) var(--pm-pdv-pad) 0 !important;
}
/* Interface ocupa todo o espaço acima do rodapé. */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout {
  flex:1 1 auto; min-height:0; grid-template-rows:minmax(0,1fr);
}
#pm-pdv-app[data-pagina="caixa"] #pm-pdv-abertura {
  flex:1 1 auto; min-height:0; overflow-y:auto;
}
/* Rodapé: último item, largura total, colado embaixo (safe-area). */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-statusbar {
  position:static; flex:0 0 auto; margin:auto calc(-1 * var(--pm-pdv-pad)) 0;
  border-radius:0; border-left:0; border-right:0; border-bottom:0;
  padding:3px 10px calc(3px + env(safe-area-inset-bottom));
  box-shadow:0 -4px 16px rgba(0,0,0,.18);
}
/* Menu de chamada logo acima do rodapé, no fluxo (empurra a grade
   flexível, não cobre itens nem flutua sobre espaço vazio). */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-chamar-painel {
  position:static; flex:0 0 auto; margin:4px 0 0 !important;
}
@media (max-width:1020px) {
  #pm-pdv-app[data-pagina="caixa"] { height:calc(100dvh - 104px); }
  body.pm-pdv-standalone #pm-pdv-app[data-pagina="caixa"] { height:100dvh; }
}
@media (max-width:640px) {
  #pm-pdv-app[data-pagina="caixa"] { --pm-pdv-pad:6px; }
  /* Sem os botões de importar: itens flexíveis + cobrança embaixo. */
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-layout {
    grid-template-rows:minmax(0,1fr) auto; }
}
@media (orientation:landscape) and (max-height:560px) {
  #pm-pdv-app[data-pagina="caixa"] { --pm-pdv-pad:6px; }
  body.pm-pdv-standalone #pm-pdv-app[data-pagina="caixa"],
  #pm-pdv-app[data-pagina="caixa"]:fullscreen {
    padding:var(--pm-pdv-pad) var(--pm-pdv-pad) 0 !important; }
}
@media print {
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-statusbar,
  #pm-pdv-app[data-pagina="caixa"] .pm-pdv-chamar-painel { display:none !important; }
}
/* ===== 3.2.4: abertura (caixa automático/malote), leitor de
   código, linha de atalhos F12 e prévia de OS ===== */
#pm-pdv-app .pm-pdv-caixa-auto { display:grid; gap:4px; align-content:start; }
#pm-pdv-app .pm-pdv-caixa-auto-rotulo { font-weight:600; color:var(--pm-muted); font-size:13px; }
#pm-pdv-app .pm-pdv-caixa-auto strong { font-size:20px; padding:10px 12px; border:1px dashed var(--pm-border);
  border-radius:12px; background:var(--pm-subtle); overflow-wrap:anywhere; }
#pm-pdv-app .pm-pdv-leitor-modal { max-width:560px; }
#pm-pdv-app .pm-pdv-leitor-video { width:100%; max-height:46dvh; border-radius:12px; background:#000; object-fit:cover; }
#pm-pdv-app .pm-pdv-leitor-video[hidden] { display:none; }
#pm-pdv-app .pm-pdv-leitor-modal label { display:grid; gap:6px; font-weight:600; margin:10px 0; }
#pm-pdv-app .pm-pdv-leitor-modal input { font-size:18px; padding:13px 15px !important; border-radius:12px !important; }
#pm-pdv-app .pm-pdv-import-descricao { margin:8px 0; }
#pm-pdv-app .pm-pdv-import-descricao > span { color:var(--pm-muted); font-size:13px; font-weight:700; }
#pm-pdv-app .pm-pdv-import-descricao p { margin:4px 0 0; white-space:pre-wrap; overflow-wrap:anywhere; }
#pm-pdv-app .pm-pdv-item-garantia-fixa { font-size:12px; color:var(--pm-muted); font-weight:700; }
/* Linha discreta de atalhos: no fluxo, logo acima do rodapé
   (empurra a grade flexível; rodapé segue colado embaixo). */
#pm-pdv-app[data-pagina="caixa"] .pm-pdv-atalhos-linha {
  flex:0 0 auto; display:flex; flex-wrap:wrap; align-items:center; gap:5px;
  margin:4px 0 0; padding:5px 8px; border:1px solid var(--pm-border);
  border-radius:10px; background:var(--pm-card); font-size:12px; }
#pm-pdv-app .pm-pdv-atalhos-linha[hidden] { display:none !important; }
#pm-pdv-app .pm-pdv-atalhos-linha .pm-pdv-chip { padding:3px 9px !important; border:1px solid var(--pm-border) !important;
  border-radius:999px !important; background:var(--pm-subtle) !important; color:var(--pm-text) !important;
  font-size:12px; font-weight:700; cursor:pointer; }
#pm-pdv-app .pm-pdv-atalhos-linha .pm-pdv-chip:hover { filter:brightness(1.05); border-color:var(--pm-laranja) !important; }
#pm-pdv-app .pm-pdv-atalhos-linha .pm-pdv-chip-emergencia { background:var(--pm-vermelho) !important;
  border-color:#991b1b !important; color:#fff !important; }
#pm-pdv-app .pm-pdv-atalhos-linha .pm-pdv-chip kbd, #pm-pdv-app .pm-pdv-atalhos-dica kbd {
  font:inherit; font-size:11px; opacity:.85; }
#pm-pdv-app .pm-pdv-atalhos-dica { color:var(--pm-muted); margin-left:auto; white-space:nowrap; }
#pm-pdv-app.pm-pdv-caixa-fechado #pm-pdv-leitor-modal { display:none !important; }
@media (max-width:640px) {
  #pm-pdv-app .pm-pdv-atalhos-dica { margin-left:0; }
  #pm-pdv-app .pm-pdv-caixa-auto strong { font-size:17px; }
}
@media print { #pm-pdv-app .pm-pdv-atalhos-linha { display:none !important; } }
</style>
<script defer src="<?= base_url('assets/js/pm_pdv.js?v=3230') ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<div id="pm-pdv-app" data-pm-tutorial-tela="pdv-caixa" data-pm-tutorial-url="<?= site_url('tutorial') ?>" class="<?= $turnoAbertoServidor ? '' : 'pm-pdv-caixa-fechado' ?>" data-pagina="caixa" data-standalone="<?= $standalone ? '1' : '0' ?>"
     data-app-local="<?= $appLocal ? '1' : '0' ?>" data-url-sair="<?= site_url('pdv_caixa/sair') ?>"
     data-url-diagnostico="<?= site_url('pdv_caixa/diagnostico') ?>"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('pdv/ajax_estado') ?>"
     data-url-produtos="<?= site_url('pdv/ajax_produtos') ?>"
     data-url-clientes="<?= site_url('pdv/ajax_clientes') ?>"
     data-url-vendas="<?= site_url('pdv/ajax_vendas') ?>"
     data-url-qr-comprovante="<?= site_url('pdv/ajax_qr_comprovante') ?>"
     data-url-abrir="<?= site_url('pdv/ajax_abrir_caixa') ?>"
     data-url-fechar="<?= site_url('pdv/ajax_fechar_caixa') ?>"
     data-url-movimentacao="<?= site_url('pdv/ajax_movimentacao') ?>"
     data-url-finalizar="<?= site_url('pdv/ajax_finalizar_venda') ?>"
     data-url-cancelar="<?= site_url('pdv/ajax_cancelar_venda') ?>"
     data-url-cliente-rapido="<?= site_url('pdv/ajax_cadastrar_cliente') ?>"
     data-url-importar-pedido="<?= site_url('pdv/ajax_importar_pedido') ?>"
     data-url-importar-os="<?= site_url('pdv/ajax_importar_os') ?>"
     data-url-tv-terminal="<?= site_url('pdv/ajax_tv_terminal') ?>"
     data-url-tv-exibicao="<?= site_url('pdv/ajax_tv_exibicao') ?>"
     data-url-chamar="<?= site_url('pdv/ajax_chamar') ?>"
     data-url-mensagens="<?= site_url('pdv/ajax_mensagens') ?>"
     data-url-mensagem-acao="<?= site_url('pdv/ajax_mensagem_acao') ?>"
     data-url-cache="<?= site_url('pdv/ajax_cache') ?>"
     data-url-sync="<?= site_url('pdv/ajax_sync') ?>"
     data-url-sw="<?= site_url('pdv/sw') ?>"
     data-url-sw-scope="<?= site_url('pdv/') ?>"
     data-url-suspender="<?= site_url('pdv/ajax_suspender') ?>"
     data-url-suspensas="<?= site_url('pdv/ajax_suspensas') ?>"
     data-url-recuperar-suspensa="<?= site_url('pdv/ajax_recuperar_suspensa') ?>"
     data-url-excluir-suspensa="<?= site_url('pdv/ajax_excluir_suspensa') ?>"
     data-url-consultar-venda="<?= site_url('pdv/ajax_consultar_venda') ?>"
     data-url-devolver="<?= site_url('pdv/ajax_devolver') ?>"
     data-url-vale="<?= site_url('pdv/ajax_vale') ?>"
     data-url-pix="<?= site_url('pdv/ajax_pix') ?>"
     data-url-qr-pix="<?= site_url('pdv/ajax_qr_pix') ?>"
     data-url-leitura-x="<?= site_url('pdv/ajax_leitura_x') ?>"
     data-url-balanca="<?= site_url('pdv/ajax_balanca') ?>"
     data-url-exportar="<?= site_url('pdv/ajax_exportar') ?>"
     data-url-operadores="<?= site_url('pdv/ajax_operadores') ?>">
  <div class="pm-pdv-fundo" id="pm-pdv-fundo" aria-hidden="true"></div>
  <script type="application/json" id="pm-pdv-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $estadoJson ?></script>

  <div class="pm-pdv-header pm-pdv-faixa">
    <div>
      <h2 class="pm-pdv-title">PDV / Frente de Caixa</h2>
      <p class="pm-pdv-sub">Operador: <strong><?= $h($usuario['usuario_nome'] ?? '') ?></strong></p>
      <span class="pm-pdv-status-pill"><span class="pm-pdv-status-dot" aria-hidden="true"></span><span id="pm-pdv-turno-info">Verificando turno…</span></span>
    </div>
    <div class="pm-pdv-actions">
      <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-tela-cheia" aria-pressed="false"
              title="Tela cheia do caixa (F9); Esc ou o mesmo botão sai">⛶ Tela cheia</button>
      <?php /* v1.6.3 (Edgar): caixa só operação — sem botões de
               Retaguarda do PDV nem de Sistema; Retaguarda só
               pela tela própria (menu Extras). Solicitar ajuda/
               troco/gerente fica discreto na barra de status. */ ?>
      <button type="button" class="pm-pdv-btn pm-pdv-btn-azul" id="pm-pdv-btn-sangria">Sangria</button>
      <button type="button" class="pm-pdv-btn pm-pdv-btn-azul" id="pm-pdv-btn-suprimento">Suprimento</button>
      <button type="button" class="pm-pdv-btn pm-pdv-btn-fechar" id="pm-pdv-btn-fechar-caixa">Fechar caixa</button>
    </div>
  </div>

  <div class="pm-pdv-girar" role="note">↻ Gire o aparelho para a horizontal.</div>
  <?php if (!empty($erroPainel)): ?><div class="pm-pdv-alert pm-pdv-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <!-- Área de mensagens do caixa: avisos (cache/atualização/sincronização/offline) só aqui e na barra de status. -->
  <div class="pm-pdv-alert pm-pdv-area-mensagens" id="pm-pdv-feedback" role="status" aria-live="polite" hidden></div>

  <!-- Mensagem do administrador (v1.4.0): banner no fluxo abaixo da
       faixa — não cobre itens/pagamento nem rouba o foco de quem
       digita. Fila: uma por vez, com contador. Alt+C confirma,
       Alt+R recusa, Alt+X fecha; some sozinho ao expirar. -->
  <div class="pm-pdv-msg-banner" id="pm-pdv-msg-banner" hidden role="status" aria-live="polite">
    <div class="pm-pdv-msg-texto">
      <strong id="pm-pdv-msg-titulo">Mensagem do administrador</strong>
      <span id="pm-pdv-msg-corpo"></span>
      <span class="pm-pdv-msg-meta" id="pm-pdv-msg-meta"></span>
    </div>
    <div class="pm-pdv-msg-acoes">
      <button type="button" class="pm-pdv-btn pm-pdv-btn-success" data-msg-acao="confirmada"
              title="Confirmar a mensagem (Alt+C)">✓ Confirmar</button>
      <button type="button" class="pm-pdv-btn pm-pdv-btn-danger" data-msg-acao="recusada"
              title="Recusar a mensagem (Alt+R)">✕ Recusar</button>
      <button type="button" class="pm-pdv-btn" data-msg-acao="fechada"
              title="Fechar sem confirmar nem recusar (Alt+X)">Fechar</button>
    </div>
  </div>

  <!-- Abertura do caixa (3.2.4): após o login, sem turno a tela é
       só abertura/configurações — número do caixa automático das
       configurações (exibido, sem campo editável), malote opcional
       e fundo de troco. Atualizar mantém o registrado (estado do
       servidor + rascunho local); abrir de novo não duplica (UUID). -->
  <section class="pm-pdv-card" id="pm-pdv-abertura"<?= $turnoAbertoServidor ? ' hidden' : '' ?>>
    <h3>Abertura do caixa</h3>
    <form class="pm-pdv-form" id="pm-pdv-form-abrir">
      <?php if (!empty($estado['terminal_valido'])): ?>
      <p class="pm-pdv-muted">Terminal: <strong><?= $h($estado['terminal']['nome'] ?? '') ?></strong></p>
      <?php endif; ?>
      <div class="pm-pdv-grid">
        <div class="pm-pdv-caixa-auto" id="pm-pdv-caixa-auto"
             data-caixa-id="<?= $caixaAutoId ?>" data-caixa-numero="<?= $h($caixaAutoNumero) ?>"
             data-caixa-nome="<?= $h($caixaAutoNome) ?>">
          <span class="pm-pdv-caixa-auto-rotulo">Caixa (automático das configurações)</span>
          <strong id="pm-pdv-caixa-auto-texto"><?=
            $caixaAutoNumero !== '' || $caixaAutoNome !== ''
              ? $h(trim(($caixaAutoNumero !== '' ? 'Nº ' . $caixaAutoNumero : '') .
                  ($caixaAutoNome !== '' ? ($caixaAutoNumero !== '' ? ' — ' : '') . $caixaAutoNome : '')))
              : 'Definido nas configurações ao abrir' ?></strong>
        </div>
        <label>Número do malote (opcional)
          <input name="malote_numero" maxlength="60" autocomplete="off"
                 placeholder="Ex.: MAL-012" value="<?= $h($turnoEstado['malote_numero'] ?? '') ?>" />
        </label>
        <label>Fundo de troco (R$)
          <input name="fundo_troco" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" placeholder="0,00" autocomplete="off" />
        </label>
      </div>
      <div class="pm-pdv-actions">
        <button type="submit" class="pm-pdv-btn pm-pdv-btn-primary" id="pm-pdv-btn-abrir-caixa">Abrir caixa</button>
        <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-config-locais"<?= $appLocal ? '' : ' hidden' ?>>Configurações locais</button>
        <a class="pm-pdv-btn" id="pm-pdv-btn-sair" href="<?= site_url('pdv_caixa/sair') ?>"
           title="Sair do PDV e voltar ao login do caixa (não derruba a sessão do sistema)">Sair</a>
      </div>
    </form>
  </section>

  <div class="pm-pdv-layout" id="pm-pdv-venda" hidden>
    <?php /* v1.6.39 (Edgar): sem botões de importar na tela.
             Importar Pedido/OS é pela pesquisa de produtos (bipar/
             digitar QR/código de OS/pedido + Enter) ou pelo modal
             de importação (F3). */ ?>
    <div class="pm-pdv-col">
      <section class="pm-pdv-card pm-pdv-card-busca">
        <h3>Buscar produto <span class="pm-pdv-badge pm-pdv-badge-tecla">F2</span></h3>
        <div class="pm-pdv-busca">
          <div class="pm-pdv-busca-linha">
            <input id="pm-pdv-busca" data-pm-tour="pdv-busca" type="search" autocomplete="off" autofocus
                   placeholder="Código, nome, EAN ou QR de OS/pedido — Enter adiciona/importa (F3 importa)" />
            <button type="button" class="pm-pdv-btn pm-pdv-btn-buscar" id="pm-pdv-btn-leitor"
                    title="Ler código de barras/QR pela webcam ou leitor tradicional (F5)">▦ Ler código (F5)</button>
            <button type="button" class="pm-pdv-btn pm-pdv-btn-azul pm-pdv-btn-buscar" id="pm-pdv-btn-buscar">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
              Buscar
            </button>
          </div>
          <div class="pm-pdv-resultados" id="pm-pdv-resultados" hidden></div>
        </div>
        <p class="pm-pdv-muted" id="pm-pdv-busca-info"></p>
      </section>

      <!-- Favoritos: primeiros produtos do endpoint existente pdv/ajax_produtos;
           some da tela se a rota não devolver produtos (sem dados inventados). -->
      <section class="pm-pdv-card pm-pdv-card-favoritos" id="pm-pdv-favoritos-card" hidden>
        <h3>Produtos rápidos</h3>
        <div class="pm-pdv-favoritos" id="pm-pdv-favoritos"></div>
      </section>

      <section class="pm-pdv-card pm-pdv-card-itens">
        <h3>Itens da venda</h3>
        <div class="pm-pdv-table-wrap">
          <table class="pm-pdv-table">
            <thead>
              <tr><th>Produto</th><th>Qtd</th><th>Preço (R$)</th><th>Desc. item (R$)</th><th class="pm-pdv-num">Subtotal</th><th></th></tr>
            </thead>
            <tbody id="pm-pdv-itens" data-pm-tour="pdv-itens"></tbody>
          </table>
        </div>
        <p class="pm-pdv-muted" id="pm-pdv-itens-vazio">Nenhum item. (F2)</p>
        <div id="pm-pdv-itens-cancelados"></div>
        <div class="pm-pdv-total-linha"><span>Subtotal</span><span id="pm-pdv-subtotal">R$ 0,00</span></div>
        <div class="pm-pdv-total-linha pm-pdv-desconto-row">
          <label for="pm-pdv-desconto-total">Desconto no total (R$) <span class="pm-pdv-badge pm-pdv-badge-tecla-laranja">F6</span></label>
          <input id="pm-pdv-desconto-total" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" placeholder="0,00" autocomplete="off" />
        </div>
        <div class="pm-pdv-total-geral"><span class="pm-pdv-total-rotulo">Total<small>a receber do cliente</small></span><span id="pm-pdv-total" data-pm-tour="pdv-total">R$ 0,00</span></div>
        <p class="pm-pdv-muted" id="pm-pdv-desconto-info"></p>
      </section>

      <section class="pm-pdv-card pm-pdv-card-vendas">
        <h3>Últimas vendas do turno</h3>
        <div id="pm-pdv-ultimas-vendas"><p class="pm-pdv-muted">Nenhuma venda neste turno ainda.</p></div>
      </section>
    </div>

    <div class="pm-pdv-col pm-pdv-col-pag">
      <!-- Cobrança em modal (v1.5.0): na coluna fica só o resumo;
           formas/valores/troco/cliente/crediário abrem no modal
           amplo #pm-pdv-cobranca-modal (F4, sem mouse). -->
      <section class="pm-pdv-card pm-pdv-card-cobranca-resumo">
        <h3>Cobrança <span class="pm-pdv-badge pm-pdv-badge-tecla">F4</span></h3>
        <div class="pm-pdv-total-linha"><span>Total</span><span class="pm-pdv-resumo-total" id="pm-pdv-resumo-total">R$ 0,00</span></div>
        <div class="pm-pdv-total-linha"><span>Restante</span><span id="pm-pdv-resumo-restante">R$ 0,00</span></div>
        <p class="pm-pdv-muted" id="pm-pdv-resumo-cliente">Sem cliente identificado (venda rápida).</p>
        <button type="button" class="pm-pdv-btn pm-pdv-btn-success pm-pdv-btn-grande" id="pm-pdv-btn-abrir-cobranca" data-pm-tour="pdv-cobrar">
          Cobrar / finalizar pagamento (F4)
        </button>
      </section>

      <section class="pm-pdv-card">
        <h3>Venda e caixa</h3>
        <label>Vendedor (comissão)
          <select id="pm-pdv-vendedor"><option value="">Operador do caixa</option></select>
        </label>
        <div class="pm-pdv-actions">
          <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-suspender">Suspender venda</button>
          <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-orcamento">Salvar orçamento</button>
          <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-suspensas">Suspensas / orçamentos</button>
          <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-consultar">Consultar venda / devolver</button>
          <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-leitura-x">Leitura X</button>
          <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-gaveta" hidden>Abrir gaveta</button>
          <button type="button" class="pm-pdv-btn" id="pm-pdv-btn-trocar-operador">Trocar operador</button>
        </div>
      </section>

      <section class="pm-pdv-card pm-pdv-card-atalhos">
        <h3>Atalhos</h3>
        <div class="pm-pdv-atalhos">
          <span><kbd>F2</kbd> buscar produto</span>
          <span><kbd>F3</kbd> importar Pedido/OS (modal) · bipar QR/código de OS/pedido na busca importa</span>
          <span><kbd>F5</kbd> ler código de barras/QR (webcam ou leitor)</span>
          <span><kbd>F4</kbd> abrir cobrança/finalizar no modal</span>
          <span><kbd>F7</kbd> mostrar/identificar cliente</span>
          <span><kbd>↑</kbd><kbd>↓</kbd> navegar nos resultados · <kbd>Enter</kbd> inserir/selecionar</span>
          <span><kbd>F6</kbd> desconto no total</span>
          <span><kbd>F8</kbd> cancelar venda</span>
          <span><kbd>Esc</kbd> fechar modal/voltar à busca</span>
          <span><kbd>Enter</kbd> na busca adiciona o item (leitor)</span>
          <span><kbd>F9</kbd> tela cheia do caixa</span>
          <span id="pm-pdv-atalho-minimizar"><kbd>Alt</kbd>+<kbd>M</kbd> minimizar o caixa</span>
          <span id="pm-pdv-atalho-chamar"><kbd>F12</kbd> atalhos acima do rodapé · <kbd>F12</kbd> de novo = emergência · <kbd>F10</kbd> chamar cliente · <kbd>F11</kbd> supervisor</span>
          <span><kbd>Alt</kbd>+<kbd>C</kbd>/<kbd>R</kbd>/<kbd>X</kbd> confirmar/recusar/fechar mensagem do administrador</span>
        </div>
      </section>
    </div>
  </div>

  <!-- Modal de cobrança (v1.5.0): pagamento amplo, fluxo inteiro
       sem mouse, foco preso; Esc volta sem perder venda/valores. -->
  <div class="pm-pdv-modal-overlay" id="pm-pdv-cobranca-modal" hidden>
    <div class="pm-pdv-modal pm-pdv-cobranca-modal" role="dialog" aria-modal="true" aria-labelledby="pm-pdv-cobranca-titulo">
      <div class="pm-pdv-cobranca-total">
        <h3 id="pm-pdv-cobranca-titulo" class="pm-pdv-cobranca-titulo">Cobrança</h3>
        <strong id="pm-pdv-cobranca-total">R$ 0,00</strong>
      </div>
      <div class="pm-pdv-alert pm-pdv-alert-err" id="pm-pdv-cobranca-erro" role="alert" hidden></div>
      <section class="pm-pdv-card pm-pdv-card-pagamento">
        <h3><span>Pagamento <span class="pm-pdv-badge pm-pdv-badge-tecla">F4</span></span>
          <button type="button" class="pm-pdv-btn-cliente" id="pm-pdv-btn-cliente"
                  aria-expanded="false" aria-controls="pm-pdv-cliente-bloco"
                  title="Identificar o cliente (F7) — opcional na venda comum">Cliente (F7)</button></h3>
        <!-- Cliente OCULTO por padrão (v1.3.0, pedido do Edgar): na
             venda comum ele é irrelevante e o espaço fica p/ os itens.
             Aparece ao chamar (F7 ou botão discreto acima) ou quando
             necessário: cliente identificado, fiado/crediário com
             valor, configuração exigir_cliente ou cliente padrão
             configurado (p/ o operador saber onde a venda lança).
             Sem identificação, lança no padrão/genérico automático. -->
        <div class="pm-pdv-cliente-pagamento" id="pm-pdv-cliente-bloco" hidden>
          <div class="pm-pdv-cliente-linha">
            <div class="pm-pdv-busca pm-pdv-busca-cliente">
              <label for="pm-pdv-cliente-busca">Cliente <span class="pm-pdv-badge pm-pdv-badge-tecla">F7</span></label>
              <input id="pm-pdv-cliente-busca" type="search" autocomplete="off" placeholder="Buscar por nome, documento ou telefone…" />
              <div class="pm-pdv-resultados" id="pm-pdv-cliente-resultados" hidden></div>
            </div>
            <div class="pm-pdv-actions">
              <button type="button" class="pm-pdv-btn pm-pdv-btn-teal pm-pdv-btn-outline" id="pm-pdv-btn-cliente-rapido">+ Novo</button>
              <button type="button" class="pm-pdv-btn pm-pdv-btn-outline" id="pm-pdv-btn-cliente-limpar" hidden>Limpar</button>
            </div>
          </div>
          <p class="pm-pdv-muted pm-pdv-cliente-info" id="pm-pdv-cliente-info">Sem cliente identificado (venda rápida).</p>
        </div>
        <div id="pm-pdv-pagamentos"></div>
        <div class="pm-pdv-total-linha"><span>Recebido (formas)</span><span id="pm-pdv-pago">R$ 0,00</span></div>
        <div class="pm-pdv-total-linha pm-pdv-restante"><span>Restante</span><span id="pm-pdv-restante">R$ 0,00</span></div>
        <div class="pm-pdv-total-linha pm-pdv-troco"><span>Troco</span><span id="pm-pdv-troco">R$ 0,00</span></div>
        <p class="pm-pdv-muted">Cartão/PIX manual: confira o comprovante.</p>
        <button type="button" class="pm-pdv-btn pm-pdv-btn-success pm-pdv-btn-grande" id="pm-pdv-btn-finalizar">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
          Finalizar venda (F4)
        </button>
        <div class="pm-pdv-actions">
          <button type="button" class="pm-pdv-btn pm-pdv-btn-grande" id="pm-pdv-btn-cobranca-voltar"
                  title="Voltar aos itens sem perder a venda nem os valores digitados (Esc)">← Voltar (Esc)</button>
          <button type="button" class="pm-pdv-btn pm-pdv-btn-danger pm-pdv-btn-grande" id="pm-pdv-btn-cancelar-venda">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            Cancelar venda (F8)
          </button>
        </div>
      </section>

      <div class="pm-pdv-cobranca-atalhos" aria-label="Atalhos da cobrança">
        <span><kbd>Enter</kbd> avança forma → recebido → Finalizar</span>
        <span><kbd>Alt</kbd>+<kbd>1</kbd>…<kbd>5</kbd> preenche o restante na forma</span>
        <span><kbd>F7</kbd> cliente</span>
        <span><kbd>F4</kbd> finalizar</span>
        <span><kbd>Esc</kbd> voltar sem perder a venda</span>
      </div>
    </div>
  </div>

  <!-- Modal Importar Pedido/OS (v1.6.39: abre por F3 ou bipando/
       digitando QR/código de OS/pedido na pesquisa de produtos;
       sem botões de importar na tela do caixa).
       Hooks: F3 / pesquisa (abrem),
       #pm-pdv-import-modal (overlay, data-tipo=pedido|os), abas [data-import-tipo],
       #pm-pdv-import-busca + #pm-pdv-import-btn-buscar, #pm-pdv-import-resultados,
       prévia #pm-pdv-import-previa (cliente/itens/total/crédito),
       #pm-pdv-import-confirmar (começa desabilitado), [data-pm-fechar-import].
       URLs futuras em data-url-importar-pedido / data-url-importar-os no wrapper. -->
  <div class="pm-pdv-modal-overlay" id="pm-pdv-import-modal" data-tipo="pedido" hidden>
    <div class="pm-pdv-modal pm-pdv-import-modal" id="pm-pdv-import-caixa" data-tipo="pedido" role="dialog" aria-modal="true" aria-labelledby="pm-pdv-import-titulo">
      <h3 id="pm-pdv-import-titulo">Importar Pedido</h3>
      <div class="pm-pdv-alert pm-pdv-alert-err" id="pm-pdv-import-erro" hidden></div>
      <div class="pm-pdv-import-abas" role="tablist">
        <button type="button" class="pm-pdv-import-aba pm-pdv-ativa" data-import-tipo="pedido">Pedido</button>
        <button type="button" class="pm-pdv-import-aba" data-import-tipo="os">Ordem de serviço (OS)</button>
      </div>
      <div class="pm-pdv-qr-os" id="pm-pdv-qr-os" hidden>
        <span class="pm-pdv-qr-rotulo">Etiqueta pelo QR code (OS ou pedido)</span>
        <input id="pm-pdv-qr-conteudo" autocomplete="off" placeholder="Leia com o leitor, digite ou cole o QR (PMOS1:os=… ou PMPEDIDO1:pedido=…)" />
        <button type="button" class="pm-pdv-btn pm-pdv-btn-teal" id="pm-pdv-qr-importar">Importar do QR</button>
        <button type="button" class="pm-pdv-btn" id="pm-pdv-qr-camera" hidden>📷 Câmera</button>
        <video class="pm-pdv-qr-video" id="pm-pdv-qr-video" playsinline muted hidden></video>
      </div>
      <div class="pm-pdv-import-busca-linha">
        <input id="pm-pdv-import-busca" type="search" autocomplete="off"
               placeholder="Buscar por número, cliente, documento ou telefone…" />
        <button type="button" class="pm-pdv-btn pm-pdv-btn-azul" id="pm-pdv-import-btn-buscar">Buscar</button>
      </div>
      <div class="pm-pdv-import-resultados" id="pm-pdv-import-resultados">
        <p class="pm-pdv-muted" id="pm-pdv-import-vazio">Busque acima para ver os resultados aqui.</p>
      </div>
      <div class="pm-pdv-import-previa" id="pm-pdv-import-previa" hidden>
        <h4>Prévia da importação</h4>
        <div class="pm-pdv-total-linha"><span>Origem</span><span id="pm-pdv-import-origem">—</span></div>
        <div class="pm-pdv-total-linha"><span>Cliente</span><span id="pm-pdv-import-cliente">—</span></div>
        <div class="pm-pdv-import-descricao" id="pm-pdv-import-descricao" hidden>
          <span>Descrição do serviço</span><p id="pm-pdv-import-descricao-texto"></p>
        </div>
        <div class="pm-pdv-total-linha" id="pm-pdv-import-garantia-linha" hidden>
          <span>Garantia (só exibição)</span><span id="pm-pdv-import-garantia">—</span>
        </div>
        <ul class="pm-pdv-import-itens" id="pm-pdv-import-itens"></ul>
        <div class="pm-pdv-total-linha"><span>Total</span><span id="pm-pdv-import-total">R$ 0,00</span></div>
        <div class="pm-pdv-total-linha"><span>Crédito a aplicar</span><span class="pm-pdv-import-credito" id="pm-pdv-import-credito">R$ 0,00</span></div>
      </div>
      <div class="pm-pdv-actions">
        <button type="button" class="pm-pdv-btn" data-pm-fechar-import>Voltar</button>
        <button type="button" class="pm-pdv-btn pm-pdv-btn-success" id="pm-pdv-import-confirmar" disabled>Importar para a venda</button>
      </div>
    </div>
  </div>


  <!-- Leitor de código de barras/QR (3.2.4, F5): webcam
       (BarcodeDetector/getUserMedia) ou leitor tradicional no campo
       focado. O código lido entra no mesmo fluxo da busca: OS/pedido
       importa, produto/EAN/balança adiciona. -->
  <div class="pm-pdv-modal-overlay" id="pm-pdv-leitor-modal" hidden>
    <div class="pm-pdv-modal pm-pdv-leitor-modal" role="dialog" aria-modal="true" aria-labelledby="pm-pdv-leitor-titulo">
      <h3 id="pm-pdv-leitor-titulo">Ler código de barras / QR</h3>
      <div class="pm-pdv-alert pm-pdv-alert-err" id="pm-pdv-leitor-erro" role="alert" hidden></div>
      <video class="pm-pdv-leitor-video" id="pm-pdv-leitor-video" playsinline muted hidden></video>
      <p class="pm-pdv-muted" id="pm-pdv-leitor-info">Aponte a webcam ou bipe com o leitor tradicional.</p>
      <label>Código lido
        <input id="pm-pdv-leitor-codigo" autocomplete="off" autocapitalize="none" spellcheck="false"
               placeholder="Bipe aqui, digite ou cole o código/QR" />
      </label>
      <div class="pm-pdv-actions">
        <button type="button" class="pm-pdv-btn" id="pm-pdv-leitor-camera">📷 Usar webcam</button>
        <button type="button" class="pm-pdv-btn" data-pm-fechar-leitor>Voltar (Esc)</button>
        <button type="button" class="pm-pdv-btn pm-pdv-btn-success" id="pm-pdv-leitor-usar">Usar código (Enter)</button>
      </div>
    </div>
  </div>

  <!-- Protetor de tela (v1.0.9): overlay dentro do app (aparece em tela
       cheia e no caixa direto); conteúdo montado pelo JS (imagem/vídeo
       ou playlist da TV corporativa) + relógio/nome opcionais. Qualquer
       tecla/clique/toque volta ao caixa sem perder a venda em curso. -->
  <div class="pm-pdv-protetor" id="pm-pdv-protetor" hidden role="dialog" aria-modal="true" aria-label="Protetor de tela do caixa">
    <div class="pm-pdv-protetor-midia" id="pm-pdv-protetor-midia"></div>
    <div class="pm-pdv-protetor-info">
      <div class="pm-pdv-protetor-empresa" id="pm-pdv-protetor-empresa"></div>
      <div class="pm-pdv-protetor-relogio" id="pm-pdv-protetor-relogio"></div>
      <div class="pm-pdv-protetor-data" id="pm-pdv-protetor-data"></div>
      <p class="pm-pdv-protetor-dica">Toque ou pressione uma tecla para voltar ao caixa</p>
    </div>
  </div>

  <!-- Modal genérico (cliente rápido, sangria/suprimento, fechar caixa, motivos) -->
  <div class="pm-pdv-modal-overlay" id="pm-pdv-modal" hidden>
    <div class="pm-pdv-modal" role="dialog" aria-modal="true" aria-labelledby="pm-pdv-modal-titulo">
      <h3 id="pm-pdv-modal-titulo">—</h3>
      <div class="pm-pdv-alert pm-pdv-alert-err" id="pm-pdv-modal-erro" hidden></div>
      <div id="pm-pdv-modal-corpo"></div>
    </div>
  </div>

  <!-- Solicitação discreta (v1.6.3): painel compacto logo acima da
       barra de status, sem modal; retorno também na barra. -->
  <!-- Menu do supervisor (F11/Solicitar): 1-6 motivos discretos;
       E emergência com confirmação. Cliente é F10; F12 atalhos e
       F12 de novo emergência direta. Esc cancela. Sem mouse. -->
  <form class="pm-pdv-chamar-painel" id="pm-pdv-chamar-painel" hidden tabindex="-1"
        aria-label="Menu de chamada do caixa">
    <span class="pm-pdv-chamar-grupo">
      <button type="button" class="pm-pdv-chip pm-pdv-chamar-cliente" id="pm-pdv-btn-chamar-cliente"
              title="Chamar o cliente na TV de chamada (F10)">🔔 Chamar cliente <kbd>F10</kbd></button>
    </span>
    <span class="pm-pdv-chamar-rotulo">Supervisor:</span>
    <button type="button" class="pm-pdv-chip" data-motivo-rapido="troco" data-motivo-rotulo="Troco"><kbd>1</kbd> Troco</button>
    <button type="button" class="pm-pdv-chip" data-motivo-rapido="sangria" data-motivo-rotulo="Sangria"><kbd>2</kbd> Sangria</button>
    <button type="button" class="pm-pdv-chip" data-motivo-rapido="ajuda" data-motivo-rotulo="Preciso de ajuda"><kbd>3</kbd> Ajuda</button>
    <button type="button" class="pm-pdv-chip" data-motivo-rapido="gerente" data-motivo-rotulo="Falar com o gerente/supervisor"><kbd>4</kbd> Gerente/supervisor</button>
    <button type="button" class="pm-pdv-chip" data-motivo-rapido="cliente_situacao" data-motivo-rotulo="Situação com cliente"><kbd>5</kbd> Situação com cliente</button>
    <button type="button" class="pm-pdv-chip pm-pdv-chip-emergencia" id="pm-pdv-btn-emergencia"
            title="Emergência: supervisão + aviso aos caixas/Retaguarda (F12 de novo chama direto)"><kbd>E</kbd> 🚨 Emergência</button>
    <input name="motivo" maxlength="255" autocomplete="off" placeholder="6 = outro motivo do supervisor (opcional) — Enter envia" />
    <button type="submit" class="pm-pdv-btn pm-pdv-btn-success" id="pm-pdv-btn-enviar-chamada">Enviar</button>
    <button type="button" class="pm-pdv-btn" id="pm-pdv-chamar-fechar" title="Fechar (Esc)">✕</button>
    <span class="pm-pdv-chamar-confirmar" id="pm-pdv-emergencia-confirmar" hidden>
      <span>Confirmar EMERGÊNCIA? Avisa a supervisão e todos os caixas/Retaguarda.</span>
      <button type="button" class="pm-pdv-btn pm-pdv-btn-danger" id="pm-pdv-emergencia-sim">Sim, emergência (Enter)</button>
      <button type="button" class="pm-pdv-btn" id="pm-pdv-emergencia-nao">Cancelar (Esc)</button>
    </span>
    <span class="pm-pdv-chamar-erro" id="pm-pdv-chamar-erro" role="alert"></span>
  </form>
  <!-- Linha de atalhos (3.2.4): F12 mostra/esconde logo acima do
       rodapé; Fxx executa; F12 de novo = emergência identificando
       este PDV. Cliques nos chips fazem o mesmo. -->
  <div class="pm-pdv-atalhos-linha" id="pm-pdv-atalhos-linha" hidden tabindex="-1"
       role="toolbar" aria-label="Atalhos do caixa (F12 de novo: emergência)">
    <button type="button" class="pm-pdv-chip" data-atalho="F2"><kbd>F2</kbd> Buscar</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F3"><kbd>F3</kbd> Importar</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F4"><kbd>F4</kbd> Cobrar</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F5"><kbd>F5</kbd> Ler código</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F6"><kbd>F6</kbd> Desconto</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F7"><kbd>F7</kbd> Cliente</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F8"><kbd>F8</kbd> Cancelar venda</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F9"><kbd>F9</kbd> Tela cheia</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F10"><kbd>F10</kbd> Chamar cliente</button>
    <button type="button" class="pm-pdv-chip" data-atalho="F11"><kbd>F11</kbd> Supervisor</button>
    <button type="button" class="pm-pdv-chip pm-pdv-chip-emergencia" data-atalho="F12"
            title="Emergência: avisa supervisão e caixas/Retaguarda identificando este PDV"><kbd>F12</kbd> 🚨 Emergência</button>
    <span class="pm-pdv-atalhos-dica"><kbd>Alt</kbd>+<kbd>M</kbd> minimizar · <kbd>Esc</kbd> esconde</span>
  </div>
  <?php if (!empty($pmInfo)): ?>
  <!-- Barra de status em 2 partes (v1.6.5): fixa (caixa, conexão,
       usuário, turno) + deslizante em looping se não couber (pausa
       no mouse/toque/foco; sem deslize com prefers-reduced-motion). -->
  <div class="pm-pdv-statusbar" id="pm-pdv-statusbar" role="status" aria-label="Barra de status do caixa">
    <span class="pm-pdv-sb-fixa" aria-label="Caixa, conexão, usuário e turno">
      <span id="pm-pdv-sb-caixa" class="pm-pdv-sb-item"></span>
      <span id="pm-pdv-sb-conexao" class="pm-pdv-sb-item">● Verificando conexão…</span>
      <span id="pm-pdv-sb-usuario" class="pm-pdv-sb-item"></span>
      <span id="pm-pdv-sb-turno" class="pm-pdv-sb-item"></span>
    </span>
    <span class="pm-pdv-sb-deslizante" id="pm-pdv-sb-deslizante" title="Passe o mouse ou toque para pausar">
     <span class="pm-pdv-sb-trilha" id="pm-pdv-sb-trilha">
      <span class="pm-pdv-sb-conteudo" id="pm-pdv-sb-conteudo">
    <span id="pm-pdv-sb-base" class="pm-pdv-sb-item"></span>
    <span id="pm-pdv-sb-painel" class="pm-pdv-sb-item"></span>
    <span id="pm-pdv-sb-rede" class="pm-pdv-sb-item"></span>
    <span id="pm-pdv-sb-fila" class="pm-pdv-sb-item">Fila: —</span>
    <span id="pm-pdv-sb-sync" class="pm-pdv-sb-item"></span>
    <span id="pm-pdv-sb-banco-local" class="pm-pdv-sb-item" title="Banco local (produtos, preços, clientes e valores de OS em cache)"></span>
    <span id="pm-pdv-offline-info" class="pm-pdv-sb-item" role="status"></span>
    <button type="button" class="pm-pdv-sb-btn pm-pdv-sb-chamar" id="pm-pdv-btn-chamar" aria-expanded="false" aria-controls="pm-pdv-chamar-painel"
            title="Supervisor (F11); cliente F10; F12 atalhos, F12 de novo emergência">🔔 Solicitar (F11)</button>
    <span id="pm-pdv-sb-solicitacao" class="pm-pdv-sb-item pm-pdv-sb-solicitacao" role="status"></span>
    <button type="button" class="pm-pdv-sb-btn" id="pm-pdv-btn-fila" title="Ver operações offline aguardando sincronização">Fila offline</button>
    <button type="button" class="pm-pdv-sb-btn" id="pm-pdv-btn-logs" title="Logs locais deste aparelho (exportar)">Logs</button>
    <button type="button" class="pm-pdv-sb-btn pm-pdv-sb-btn-banco" id="pm-pdv-btn-banco" title="Baixar agora o banco local (produtos/clientes) para o IndexedDB deste aparelho">Baixar banco local</button>
    <button type="button" class="pm-pdv-sb-btn" id="pm-pdv-btn-sync" title="Enviar agora a fila offline ao Painel">Sincronizar</button>
      </span>
     </span>
    </span>
    <span id="pm-pdv-sb-relogio" class="pm-pdv-sb-item pm-pdv-sb-relogio"></span>
  </div>
  <?php endif; ?>
</div>

<!-- Comprovante 80mm: seção de impressão montada pelo JS -->
<?php $this->load->view('pdv/pdv_comprovante'); ?>
<?php if ($standalone): ?>
</body>
</html>
<?php endif; ?>
