<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['clientes' => $clientes ?? [], 'usuario' => $usuario ?? []],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$admin = !empty($usuario['usuario_admin']);
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_pagar_depois.css?v=1015') ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* PAINEL Master — Módulo Crediário do Cliente v1.0.1
 * CSS embutido na view com nonce CSP + este arquivo externo idêntico
 * (assets/css/pm_pagar_depois.css, ?v=1015). Tema claro/escuro via
 * variáveis --mapos-* da base, sempre com fallback. Escopo:
 * #pm-pagar-depois-app (o wrapper da view tem esse id).
 * Responsivo PC + celular, sem overflow. Autor: Edgar Meireles · MIT.
 */
#pm-pagar-depois-app {
  --pm-primary:var(--mapos-primary,#F37338); --pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-on-primary:var(--mapos-on-primary,#1f1633); --pm-primary-tint:var(--mapos-primary-tint,#feeee7);
  --pm-card:var(--mapos-surface,#ffffff); --pm-subtle:var(--mapos-surface-subtle,#f6f5f9);
  --pm-border:var(--mapos-border,#e5e7eb); --pm-text:var(--mapos-text,#1f1633);
  --pm-muted:var(--mapos-muted,#5b5470); --pm-input-bg:var(--mapos-field,#ffffff);
  --pm-input-border:var(--mapos-input,#8a849c); --pm-ring:var(--mapos-ring,#3B82F6);
  --pm-danger-ink:var(--mapos-danger-ink,#b31818); --pm-danger-soft:var(--mapos-danger-soft,#f8d2d2);
  --pm-success-ink:var(--mapos-success-ink,#136234); --pm-success-soft:var(--mapos-success-soft,#c9ecd5);
  --pm-warning-ink:var(--mapos-warning-ink,#8a5207); --pm-warning-soft:var(--mapos-warning-soft,#f6e3bf);
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  color:var(--pm-text); max-width:1200px; margin:0 auto; padding:8px 4px 40px; box-sizing:border-box;
}
html.dark #pm-pagar-depois-app, body.dark #pm-pagar-depois-app, body.dark-mode #pm-pagar-depois-app {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a); --pm-primary-tint:var(--mapos-primary-tint,#391f26);
}
#pm-pagar-depois-app *, #pm-pagar-depois-app *::before, #pm-pagar-depois-app *::after { box-sizing:border-box; }
#pm-pagar-depois-app :focus-visible { outline:3px solid var(--pm-ring); outline-offset:2px; }
#pm-pagar-depois-app .pm-pd-header { display:flex !important; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:center;
  padding:18px 22px !important; border-radius:18px !important; color:#fff; margin:8px 0 18px !important;
  background:linear-gradient(115deg,#065f46 0%,#0d9488 55%,#b45309 130%) !important;
  box-shadow:0 10px 28px rgba(6,95,70,.30); }
#pm-pagar-depois-app .pm-pd-title { font-size:30px !important; font-weight:700 !important; line-height:1.15; margin:0 !important; overflow-wrap:anywhere; }
#pm-pagar-depois-app .pm-pd-sub { color:rgba(255,255,255,.94); font-size:15px; line-height:1.5; margin:6px 0 0; overflow-wrap:anywhere; }
#pm-pagar-depois-app .pm-pd-card { background:var(--pm-card) !important; border:1px solid var(--pm-border) !important; border-radius:18px !important;
  padding:22px !important; margin:0 0 20px !important; box-shadow:0 3px 14px rgba(31,22,51,.07); min-width:0; }
#pm-pagar-depois-app .pm-pd-card h3 { font-size:20px !important; font-weight:700 !important; margin:0 0 6px !important; overflow-wrap:anywhere; }
#pm-pagar-depois-app .pm-pd-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; overflow-wrap:anywhere; }
#pm-pagar-depois-app .pm-pd-grid { display:grid !important; grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr)); gap:14px; align-items:end; }
#pm-pagar-depois-app label { display:block !important; font-size:14px !important; font-weight:500 !important; margin:0 0 6px !important; }
#pm-pagar-depois-app input, #pm-pagar-depois-app select, #pm-pagar-depois-app textarea { width:100% !important; padding:11px 13px !important; min-width:0;
  border:1px solid var(--pm-input-border) !important; border-radius:10px !important; background:var(--pm-input-bg) !important; color:var(--pm-text);
  font:inherit; font-size:16px; }
#pm-pagar-depois-app input:focus, #pm-pagar-depois-app select:focus, #pm-pagar-depois-app textarea:focus { outline:3px solid var(--pm-ring); outline-offset:0; border-color:var(--pm-ring) !important; }
#pm-pagar-depois-app .pm-pd-actions { display:flex !important; flex-wrap:wrap; gap:10px; align-items:center; margin-top:16px !important; }
#pm-pagar-depois-app .pm-pd-btn { display:inline-flex !important; align-items:center; justify-content:center; gap:8px; padding:12px 18px !important;
  border:1px solid var(--pm-input-border) !important; border-radius:12px !important; background:transparent !important; color:var(--pm-text);
  font:inherit; font-size:14px; font-weight:600; cursor:pointer; text-decoration:none; line-height:1.14; }
#pm-pagar-depois-app .pm-pd-btn:hover { background:var(--pm-subtle) !important; }
#pm-pagar-depois-app .pm-pd-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-pagar-depois-app .pm-pd-btn-primary { background:var(--pm-primary) !important; border-color:var(--pm-primary) !important; color:var(--pm-on-primary); font-weight:800; }
#pm-pagar-depois-app .pm-pd-btn-primary:hover { background:var(--pm-primary-hover) !important; }
#pm-pagar-depois-app .pm-pd-resultados { display:grid !important; gap:8px; margin-top:12px !important; }
#pm-pagar-depois-app .pm-pd-resultado { display:flex !important; flex-wrap:wrap; gap:8px; justify-content:space-between; align-items:center;
  text-align:left; width:100% !important; padding:12px 14px !important; border:1px solid var(--pm-border) !important; border-radius:12px !important;
  background:var(--pm-subtle) !important; color:var(--pm-text); font:inherit; cursor:pointer; min-width:0; overflow-wrap:anywhere; }
#pm-pagar-depois-app .pm-pd-resultado:hover { border-color:var(--mapos-border,#e5e7eb) !important; }
#pm-pagar-depois-app .pm-pd-kpis { display:grid !important; grid-template-columns:repeat(auto-fit,minmax(min(170px,100%),1fr)); gap:14px; margin:14px 0 !important; }
#pm-pagar-depois-app .pm-pd-kpi { background:var(--pm-subtle) !important; border:1px solid var(--pm-border) !important; border-radius:14px !important; padding:16px !important; min-width:0; }
#pm-pagar-depois-app .pm-pd-kpi-label { color:var(--pm-muted); font-size:13px !important; font-weight:600 !important; text-transform:uppercase; letter-spacing:.3px; overflow-wrap:anywhere; }
#pm-pagar-depois-app .pm-pd-kpi-valor { font-size:24px; font-weight:700; margin-top:6px !important; overflow-wrap:anywhere; }
#pm-pagar-depois-app .pm-pd-kpi-valor.negativo { color:var(--pm-danger-ink); }
#pm-pagar-depois-app .pm-pd-ponto { display:inline-block !important; width:10px !important; height:10px; border-radius:50% !important; flex:0 0 auto; vertical-align:middle; }
#pm-pagar-depois-app .pm-pd-ponto-verde { background:#16a34a !important; }
#pm-pagar-depois-app .pm-pd-ponto-amarelo { background:#eab308 !important; }
#pm-pagar-depois-app .pm-pd-ponto-vermelho { background:#dc2626 !important; }
#pm-pagar-depois-app .pm-pd-tabela-wrap { overflow-x:auto; border:1px solid var(--pm-border) !important; border-radius:14px !important; margin-top:12px !important; }
#pm-pagar-depois-app table { width:100% !important; border-collapse:collapse !important; font-size:14px; }
#pm-pagar-depois-app th, #pm-pagar-depois-app td { padding:10px 12px; text-align:left; border-bottom:1px solid var(--pm-border); overflow-wrap:anywhere; }
#pm-pagar-depois-app th { background:var(--pm-subtle); font-weight:700; white-space:nowrap; }
#pm-pagar-depois-app td.num, #pm-pagar-depois-app th.num { text-align:right; white-space:nowrap; }
#pm-pagar-depois-app tr:last-child td { border-bottom:0; }
#pm-pagar-depois-app .pm-pd-alert { border-radius:12px !important; padding:14px 16px !important; margin:0 0 16px !important; font-size:15px; font-weight:600; white-space:pre-wrap; overflow-wrap:anywhere; }
#pm-pagar-depois-app .pm-pd-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink); }
#pm-pagar-depois-app .pm-pd-alert-warn { background:var(--pm-warning-soft) !important; color:var(--pm-warning-ink); }
#pm-pagar-depois-app .pm-pd-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink); }
#pm-pagar-depois-app .pm-info-rodape { margin-top:18px; text-align:right; font-size:11px; opacity:.55; overflow-wrap:anywhere; }
@media (max-width:640px) {
  #pm-pagar-depois-app .pm-pd-title { font-size:24px !important; }
  #pm-pagar-depois-app .pm-pd-card { padding:16px !important; }
  #pm-pagar-depois-app .pm-pd-btn { flex:1 1 auto; }
}
@media print {
  body * { visibility:hidden !important; }
  #pm-pagar-depois-app, #pm-pagar-depois-app * { visibility:visible !important; }
  #pm-pagar-depois-app { position:absolute; inset:0 auto auto 0; width:100%; max-width:none; padding:0; color:#000; }
  #pm-pagar-depois-app .pm-pd-noprint { display:none !important; }
  #pm-pagar-depois-app .pm-pd-header { background:#fff !important; color:#000; box-shadow:none; border:1px solid #999 !important; }
  #pm-pagar-depois-app .pm-pd-sub { color:#333; }
  #pm-pagar-depois-app .pm-pd-card, #pm-pagar-depois-app .pm-pd-kpi { box-shadow:none; border-color:#999 !important; background:#fff !important; }
  #pm-pagar-depois-app .pm-pd-tabela-wrap { overflow:visible; }
  #pm-pagar-depois-app table { font-size:11px; }
  #pm-pagar-depois-app th { background:#eee !important; }
}
@media screen {
  @layer shell {
/* Bordas na cor dos botões do tema + reforço anti-reset da base. */
  #pm-pagar-depois-app .pm-pd-card, #pm-pagar-depois-app .pm-pd-kpi,
  #pm-pagar-depois-app .pm-pd-tabela-wrap, #pm-pagar-depois-app .pm-pd-header,
  #pm-pagar-depois-app .pm-pd-resultado {
    border:1px solid var(--mapos-border,#e5e7eb) !important; }
  #pm-pagar-depois-app .pm-pd-card { background:var(--pm-card) !important; padding:22px !important;
    margin:0 0 20px !important; border-radius:18px !important; }
  #pm-pagar-depois-app .pm-pd-kpi { background:var(--pm-subtle) !important; padding:16px !important; border-radius:14px !important; }
  #pm-pagar-depois-app .pm-pd-resultado { background:var(--pm-subtle) !important; padding:12px 14px !important;
    border-radius:12px !important; width:100% !important; appearance:none !important; }
  #pm-pagar-depois-app label { display:block !important; margin:0 0 6px !important; }
  #pm-pagar-depois-app input, #pm-pagar-depois-app select, #pm-pagar-depois-app textarea {
    display:block !important; width:100% !important; padding:11px 13px !important;
    border:1px solid var(--pm-input-border) !important; border-radius:10px !important;
    background:var(--pm-input-bg) !important; appearance:auto !important; }
  #pm-pagar-depois-app input[type="checkbox"], #pm-pagar-depois-app input[type="radio"] {
    display:inline-block !important; width:auto !important; padding:0 !important; }
  #pm-pagar-depois-app .pm-pd-btn { display:inline-flex !important; padding:12px 18px !important;
    border:1px solid var(--pm-input-border) !important; border-radius:12px !important;
    background:transparent !important; appearance:none !important; }
  #pm-pagar-depois-app .pm-pd-btn-primary { background:var(--pm-primary) !important; border-color:var(--pm-primary) !important; }
  #pm-pagar-depois-app .pm-pd-grid, #pm-pagar-depois-app .pm-pd-kpis,
  #pm-pagar-depois-app .pm-pd-resultados { display:grid !important; }
  #pm-pagar-depois-app .pm-pd-actions, #pm-pagar-depois-app .pm-pd-header { display:flex !important; }
  #pm-pagar-depois-app .pm-pd-header { padding:18px 22px !important; border-radius:18px !important; margin:8px 0 18px !important; }
  @media (max-width:640px) {
    #pm-pagar-depois-app .pm-pd-card { padding:16px !important; }
  }
}
}

/* v1.0.14: reforco anti-reset do que faltava (item 77/102): !important
 * FORA de camada perde para o reset @layer shell da base — titulo,
 * subtitulo, alertas, KPIs, tabela e rodape ficavam sem espacamento. */
@media screen {
@layer shell {
  #pm-pagar-depois-app { min-width:0 !important; overflow-x:clip !important; }
  #pm-pagar-depois-app .pm-pd-header { display:flex !important; flex-wrap:wrap !important; gap:16px !important; }
  #pm-pagar-depois-app .pm-pd-title { display:block !important; margin:0 !important; font-size:30px !important;
    font-weight:700 !important; line-height:1.15 !important; }
  #pm-pagar-depois-app .pm-pd-sub { display:block !important; margin:6px 0 0 !important; font-size:15px !important; line-height:1.5 !important; }
  #pm-pagar-depois-app .pm-pd-card h3 { display:block !important; margin:0 0 6px !important; font-size:20px !important; font-weight:700 !important; }
  #pm-pagar-depois-app .pm-pd-muted { font-size:14px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
  #pm-pagar-depois-app .pm-pd-grid, #pm-pagar-depois-app .pm-pd-kpis { gap:14px !important; }
  #pm-pagar-depois-app .pm-pd-kpis { margin:14px 0 !important; }
  #pm-pagar-depois-app .pm-pd-kpi-label { display:block !important; margin:0 !important; font-size:13px !important;
    font-weight:600 !important; color:var(--pm-muted) !important; }
  #pm-pagar-depois-app .pm-pd-kpi-valor { display:block !important; margin:6px 0 0 !important; font-size:24px !important; font-weight:700 !important; }
  #pm-pagar-depois-app .pm-pd-ponto { display:inline-block !important; width:10px !important; height:10px !important; border-radius:50% !important; }
  #pm-pagar-depois-app .pm-pd-ponto-verde { background:#16a34a !important; }
  #pm-pagar-depois-app .pm-pd-ponto-amarelo { background:#eab308 !important; }
  #pm-pagar-depois-app .pm-pd-ponto-vermelho { background:#dc2626 !important; }
  #pm-pagar-depois-app .pm-pd-resultados { gap:8px !important; margin:12px 0 0 !important; }
  #pm-pagar-depois-app .pm-pd-actions { display:flex !important; flex-wrap:wrap !important; gap:10px !important; margin:16px 0 0 !important; }
  #pm-pagar-depois-app .pm-pd-btn { color:var(--pm-text) !important; font-size:14px !important; font-weight:600 !important; margin:0 !important; }
  #pm-pagar-depois-app .pm-pd-btn-primary { color:var(--pm-on-primary) !important; font-weight:800 !important; }
  #pm-pagar-depois-app .pm-pd-tabela-wrap { overflow-x:auto !important; margin:12px 0 0 !important; border-radius:14px !important; }
  #pm-pagar-depois-app table { width:100% !important; border-collapse:collapse !important; margin:0 !important; }
  #pm-pagar-depois-app th, #pm-pagar-depois-app td { padding:10px 12px !important; margin:0 !important;
    border-bottom:1px solid var(--pm-border) !important; text-align:left !important; font-size:14px !important; }
  #pm-pagar-depois-app th { background:var(--pm-subtle) !important; font-weight:700 !important; }
  #pm-pagar-depois-app .pm-pd-alert { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
    border-radius:12px !important; font-size:15px !important; font-weight:600 !important; }
  #pm-pagar-depois-app .pm-pd-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink) !important; }
  #pm-pagar-depois-app .pm-pd-alert-warn { background:var(--pm-warning-soft) !important; color:var(--pm-warning-ink) !important; }
  #pm-pagar-depois-app .pm-pd-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink) !important; }
  #pm-pagar-depois-app .pm-info-rodape { display:block !important; margin:18px 0 0 !important; padding:0 !important;
    text-align:right !important; font-size:11px !important; }

  #pm-pagar-depois-app .pm-pd-js-alerta { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
    border:1.5px solid var(--pm-danger-ink,#b31818) !important; border-radius:12px !important;
    background:var(--pm-danger-soft,#f8d2d2) !important; color:var(--pm-danger-ink,#b31818) !important;
    font-size:15px !important; font-weight:600 !important; line-height:1.5 !important;
    opacity:0; visibility:hidden; animation:pm-pd-js-alerta 0s linear 5s forwards !important; }
  #pm-pagar-depois-app .pm-pd-js-alerta[hidden] { display:none !important; }
  @keyframes pm-pd-js-alerta { to { opacity:1; visibility:visible; } }
  #pm-pagar-depois-app .pm-ajuda-btn { display:inline-flex !important; align-items:center !important; justify-content:center !important;
    width:34px !important; height:34px !important; min-height:34px !important; margin:0 0 0 8px !important;
    padding:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
    background:var(--pm-card,#fff) !important; color:var(--pm-text,inherit) !important; font:inherit !important;
    font-weight:700 !important; cursor:pointer !important; vertical-align:middle !important; }

  @media (max-width:640px) { #pm-pagar-depois-app .pm-pd-title { font-size:24px !important; } }
}
}

/* Lista enxuta transversal: resumido primeiro, detalhe ao abrir;
 * celular primeiro, sem largura horizontal sobrando. */
@media screen {
@layer shell {
  [data-pm-enxuta-oculto="1"] { display:none !important; }
  .pm-enxuta-mais { display:block !important; width:100% !important; min-height:44px !important;
    margin:10px 0 !important; padding:10px 14px !important; border-radius:10px !important;
    border:1px solid var(--mapos-border, #cbd5e1) !important; cursor:pointer !important;
    background:var(--mapos-surface, transparent) !important; color:inherit !important; font:inherit !important; }
  .pm-enxuta-mais[hidden] { display:none !important; }
  #pm-pagar-depois-app { max-width:100% !important; overflow-x:clip !important; }
  #pm-pagar-depois-app table { max-width:100% !important; }
  #pm-pagar-depois-app td, #pm-pagar-depois-app th { overflow-wrap:anywhere !important; }
  @media (max-width:640px) {
    #pm-pagar-depois-app table { font-size:13px !important; }
    #pm-pagar-depois-app td, #pm-pagar-depois-app th { padding:6px 6px !important; }
    #pm-pagar-depois-app h2 { font-size:22px !important; }
  }
}
}
@media print {
  [data-pm-enxuta-oculto="1"] { display:revert !important; }
  .pm-enxuta-mais { display:none !important; }
}
</style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('pagar_depois/asset_js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_pagar_depois.js') ? (string)filemtime(APPPATH . '../assets/js/pm_pagar_depois.js') : '1.0.1' ?>"></script>
<script defer src="<?= base_url('assets/js/pm_pagar_depois.js?v=1015') ?>"></script>
<div id="pm-pagar-depois-app" data-pm-tutorial-tela="crediario" data-pm-tutorial-url="<?= site_url('tutorial') ?>"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('pagar_depois/ajax_estado') ?>"
     data-url-clientes="<?= site_url('pagar_depois/ajax_clientes') ?>"
     data-url-cliente="<?= site_url('pagar_depois/ajax_cliente') ?>"
     data-url-salvar-cliente="<?= site_url('pagar_depois/ajax_salvar_cliente') ?>"
     data-url-uso="<?= site_url('pagar_depois/ajax_uso') ?>"
     data-url-pagamento="<?= site_url('pagar_depois/ajax_pagamento') ?>"
     data-url-pagamento-no-ato="<?= site_url('pagar_depois/ajax_pagamento_no_ato') ?>"
     data-url-ajuste="<?= site_url('pagar_depois/ajax_ajuste') ?>"
     data-url-estorno="<?= site_url('pagar_depois/ajax_estorno') ?>"
     data-url-movimentacoes="<?= site_url('pagar_depois/ajax_movimentacoes') ?>">
  <div class="pm-pd-js-alerta" id="pm-pd-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. No Painel Master, importe Crediário do Cliente v1.0.1 e clique em "Aplicar nas bases marcadas" (não "Só no catálogo"); depois recarregue com Ctrl+F5.</div>
  <script type="application/json" id="pm-pd-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-pd-header">
    <div>
      <h2 class="pm-pd-title">Crediário do Cliente <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Crediário do Cliente" aria-label="Ajuda — como funciona Crediário do Cliente">?</button><?php endif; ?></h2>
    </div>
    <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-pd-btn" href="<?= site_url('pagar_depois/relatorios') ?>">Relatórios</a><?php endif; ?>
  </div>

  <?php if (!empty($erroPainel)): ?><div class="pm-pd-alert pm-pd-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-pd-alert" id="pm-pd-feedback" hidden></div>

  <section class="pm-pd-card">
    <h3>Cliente</h3>
    <label for="pm-pd-busca">Buscar cliente</label>
    <input id="pm-pd-busca" data-pm-tour="crd-busca" type="search" autocomplete="off" placeholder="Nome ou documento do cliente…" />
    <div class="pm-pd-resultados" id="pm-pd-resultados"></div>
  </section>

  <section class="pm-pd-card" id="pm-pd-cliente-card" hidden>
    <h3 id="pm-pd-cliente-nome">Cliente</h3>
    <div class="pm-pd-kpis" id="pm-pd-kpis"></div>
    <p class="pm-pd-muted" id="pm-pd-cliente-extra"></p>


    <h3>Registrar</h3>
    <div class="pm-pd-grid">
      <div><label for="pm-pd-valor">Valor (R$)</label>
        <input id="pm-pd-valor" inputmode="decimal" placeholder="Ex.: 150,00" /></div>
      <div><label for="pm-pd-forma">Forma</label>
        <select id="pm-pd-forma">
          <option value="dinheiro">Dinheiro</option>
          <option value="pix">Pix</option>
          <option value="cartao_credito">Cartão de crédito</option>
          <option value="cartao_debito">Cartão de débito</option>
          <option value="boleto">Boleto</option>
          <option value="transferencia">Transferência</option>
          <option value="outra">Outra</option>
        </select></div>
      <div><label for="pm-pd-origem-tipo">Origem</label>
        <select id="pm-pd-origem-tipo">
          <option value="manual">Manual</option>
          <option value="os">OS</option>
          <option value="venda">Venda</option>
          <option value="pedido">Pedido</option>
        </select></div>
      <div><label for="pm-pd-origem-id">Nº da origem</label>
        <input id="pm-pd-origem-id" inputmode="numeric" placeholder="Ex.: 123" /></div>
      <div><label for="pm-pd-obs-acao">Observação</label>
        <input id="pm-pd-obs-acao" maxlength="255" /></div>
    </div>
    <div class="pm-pd-actions">
      <button type="button" class="pm-pd-btn" id="pm-pd-btn-uso">Uso manual (exceção)</button>
      <button type="button" class="pm-pd-btn pm-pd-btn-primary" id="pm-pd-btn-pagamento" data-pm-tour="crd-receber">Registrar recebimento</button>
      <button type="button" class="pm-pd-btn" id="pm-pd-btn-ato">Pagamento no ato (sem usar limite)</button>
      <?php if ($admin): ?>
      <button type="button" class="pm-pd-btn" id="pm-pd-btn-ajuste">Ajuste de saldo (admin)</button>
      <?php endif; ?>
    </div>
    <?php if ($admin): ?><p class="pm-pd-muted">Ajuste: + aumenta a dívida, − diminui. Motivo obrigatório.</p><?php endif; ?>

    <h3>Histórico</h3>
    <div id="pm-pd-historico"><p class="pm-pd-muted">Selecione um cliente.</p></div>
  </section>


  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Crediário do Cliente v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
